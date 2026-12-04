<?php

/**
 * Authenticated encryption for secrets at rest.
 *
 * Why this exists (audit Section 2, PR-3):
 *   The previous design stored Mapillary, Google, and other third-party
 *   OAuth / REST API keys as plaintext in `wp_options`. Database dumps,
 *   hosting-panel exports, and any read-DB exfiltration immediately
 *   exposed full credentials. WordPress.org distribution will not accept
 *   plaintext storage of third-party API credentials for a free version.
 *
 * Design:
 *   - Cipher: XSalsa20-Poly1305 via `sodium_crypto_secretbox` (PHP >=7.2
 *     bundles libsodium). Authenticated, modern, and fast.
 *   - Key: derived from `wp_salt('auth')` plus a plugin-specific salt
 *     using `sodium_crypto_generichash` (BLAKE2b) to a 32-byte
 *     SODIUM_CRYPTO_SECRETBOX_KEYBYTES key. Tying to wp_salt('auth')
 *     means a stolen DB without wp-config.php cannot decrypt.
 *   - On-disk format: `turnkeydir_enc_v1:` + base64(nonce || ciphertext). The
 *     `v1` byte allows a cipher rotation later without breaking old
 *     blobs.
 *   - Detection: callers read via `turnkeydir_get_secret()` which transparently
 *     decrypts encrypted blobs and migrates legacy plaintext on first
 *     read.
 *   - Fallback: if `sodium_crypto_secretbox` is unavailable (extremely
 *     rare on supported PHP versions), encryption is a no-op. The
 *     plugin keeps working but logs a warning so the admin knows
 *     encryption is not active. The wp.org-disqualifying plaintext
 *     still has a future remedy: install/enable libsodium.
 *
 * @since 2.0.9
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TURNKEYDIR_Encryption {

    /** Versioned prefix; bump if cipher or key derivation changes. */
    const PREFIX = 'turnkeydir_enc_v1:';

    /** Plugin-specific salt mixed with wp_salt('auth') for key derivation. */
    const KEY_CONTEXT = 'TurnKey Directories v2 secrets';

    /** Cached derived key per-request. */
    private static $cached_key = null;

    /** True once the missing-libsodium warning has been logged this request. */
    private static $warned_missing_sodium = false;

    /** True once the no-key-material-yet warning has been logged this request. */
    private static $warned_no_key_material = false;

    /** Set when the last successful decrypt needed the legacy early-context key. */
    private static $last_decrypt_used_legacy = false;

    /**
     * Set when the last decrypt() could not open a blob for good: the key
     * did not match (AUTH_KEY/AUTH_SALT changed) or the blob is damaged.
     * Not set when no key material is derivable yet (early load), which is
     * temporary.
     */
    private static $last_decrypt_failed = false;

    /**
     * Option holding when a stored secret last failed to decrypt (Unix
     * time; the Health page warns while it is set).
     */
    const DECRYPT_FAILED_OPTION = 'turnkeydir_secret_decrypt_failed';

    /**
     * Is libsodium-based authenticated encryption available?
     *
     * @return bool
     */
    public static function is_available() {
        return function_exists('sodium_crypto_secretbox')
            && function_exists('sodium_crypto_secretbox_open')
            && function_exists('sodium_crypto_generichash')
            && function_exists('random_bytes')
            && defined('SODIUM_CRYPTO_SECRETBOX_KEYBYTES')
            && defined('SODIUM_CRYPTO_SECRETBOX_NONCEBYTES');
    }

    /**
     * Does the given string look like a value we previously encrypted?
     *
     * @param mixed $value
     * @return bool
     */
    public static function is_encrypted($value) {
        return is_string($value) && strncmp($value, self::PREFIX, strlen(self::PREFIX)) === 0;
    }

    /**
     * Encrypt a plaintext string for at-rest storage.
     *
     * @param string $plaintext
     * @return string Encrypted blob (with PREFIX) on success, raw plaintext if libsodium unavailable.
     */
    public static function encrypt($plaintext) {
        if (!is_string($plaintext) || $plaintext === '') {
            return $plaintext;
        }
        if (self::is_encrypted($plaintext)) {
            // Already encrypted; do not double-wrap.
            return $plaintext;
        }
        if (!self::is_available()) {
            self::warn_missing_sodium();
            return $plaintext;
        }

        $key = self::get_key();
        if (null === $key) {
            // No canonical key material derivable in this call (see
            // canonical_salt()). NEVER encrypt under a guessed key — that
            // is exactly the split-brain bug this class is recovering
            // from. Store plaintext; the next fully-loaded read migrates
            // it to encrypted transparently.
            self::warn_no_key_material();
            return $plaintext;
        }

        try {
            $nonce      = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $key);
            $blob       = self::PREFIX . base64_encode($nonce . $ciphertext);
            // No success-path logging: forensics() fingerprints are only
            // written on the failure/recovery paths below, so a WP_DEBUG
            // debug.log stays quiet during normal operation.
            return $blob;
        } catch (Exception $e) {
            turnkeydir_debug_log('TURNKEYDIR_Encryption::encrypt failed: ' . $e->getMessage());
            return $plaintext;
        }
    }

    /**
     * Decrypt a value produced by ::encrypt(). Pass-through for plaintext.
     *
     * @param mixed $value
     * @return string|mixed Plaintext on success; original value if not
     *                      recognized as encrypted; empty string if a
     *                      tampered blob fails authentication.
     */
    public static function decrypt($value) {
        if (!self::is_encrypted($value)) {
            return $value;
        }
        self::$last_decrypt_failed = false;
        if (!self::is_available()) {
            self::warn_missing_sodium();
            return $value; // Cannot decrypt; leave as-is.
        }

        $blob = base64_decode(substr($value, strlen(self::PREFIX)), true);
        if ($blob === false || strlen($blob) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            turnkeydir_debug_log('TURNKEYDIR_Encryption::decrypt malformed blob');
            self::$last_decrypt_failed = true;
            return '';
        }

        $nonce      = substr($blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = substr($blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        $key = self::get_key();
        if (null === $key) {
            // Cannot derive the canonical key in this call. Report the
            // secret as unreadable-for-now (callers see "missing"); a
            // later read in a fully-loaded context succeeds. Never
            // destructive.
            self::warn_no_key_material();
            return '';
        }

        try {
            $plain = sodium_crypto_secretbox_open($ciphertext, $nonce, $key);
            if ($plain === false) {
                // Retry with the legacy early-context key: secrets saved
                // by 2.16.16/2.16.17 requests whose first secret-touch ran
                // before pluggable.php loaded were encrypted under
                // AUTH_KEY-alone. Recover them and flag for transparent
                // re-encryption under the canonical key.
                $legacy = self::legacy_early_key();
                if (null !== $legacy && !hash_equals($legacy, $key)) {
                    $plain = sodium_crypto_secretbox_open($ciphertext, $nonce, $legacy);
                    if ($plain !== false) {
                        self::$last_decrypt_used_legacy = true;
                        if (defined('WP_DEBUG') && WP_DEBUG) {
                            error_log('[TurnkeyDir enc] decrypt recovered via legacy early-context key; re-encrypting under canonical key'); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
                        }
                        return $plain;
                    }
                }
                // Authentication failed: the key derived in THIS request does
                // not match the key the blob was encrypted under (or the blob
                // bytes changed at rest). The forensic fingerprints below are
                // non-reversing (8 hex chars of SHA-256) — comparing them
                // against the matching '[TurnkeyDir enc] encrypt:' line tells apart
                // a changed key / changed salt / changed AUTH_* constants /
                // changed blob without exposing any secret material.
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('[TurnkeyDir enc] decrypt FAILED auth: ' . self::forensics($value)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic only
                }
                turnkeydir_debug_log('TURNKEYDIR_Encryption::decrypt authentication failed (wp_salt rotated?)');
                self::$last_decrypt_failed = true;
                return '';
            }
            return $plain;
        } catch (Exception $e) {
            turnkeydir_debug_log('TURNKEYDIR_Encryption::decrypt failed: ' . $e->getMessage());
            self::$last_decrypt_failed = true;
            return '';
        }
    }

    /**
     * True when the LAST decrypt() could not open its blob for good (see
     * $last_decrypt_failed). Reading the flag clears it.
     *
     * @return bool
     */
    public static function consume_decrypt_failed_flag() {
        $was = self::$last_decrypt_failed;
        self::$last_decrypt_failed = false;
        return $was;
    }

    /**
     * Remember that a stored secret could not be decrypted, for the Health
     * page. Written at most once a day, so a site whose keys changed does
     * not write the option on every request.
     */
    public static function note_decrypt_failure() {
        $last = (int) get_option(self::DECRYPT_FAILED_OPTION, 0);
        if ($last > 0 && $last <= time() && time() - $last < DAY_IN_SECONDS) {
            return;
        }
        update_option(self::DECRYPT_FAILED_OPTION, time(), false);
    }

    /**
     * A secret was saved again: forget an earlier decryption failure (a
     * secret that still can't be read sets it again when it is read).
     */
    public static function clear_decrypt_failure() {
        if (false !== get_option(self::DECRYPT_FAILED_OPTION, false)) {
            delete_option(self::DECRYPT_FAILED_OPTION);
        }
    }

    /**
     * Canonical key-material salt — MUST be load-order-independent.
     *
     * Plugin code reads secrets as early as plugin-file load, BEFORE
     * wp-includes/pluggable.php defines wp_salt(), and as late as
     * shutdown. The previous implementation used wp_salt('auth') when
     * available but silently fell back to AUTH_KEY alone when called
     * early — and the per-request key cache then locked the wrong key in
     * for the whole request. Whether a request used the real key or the
     * fallback key depended on WHICH code path touched a secret first:
     * the wizard's AJAX save derived the real key, the wizard PAGE render
     * derived the fallback key — so credentials verified on save and
     * failed authentication on the very next load, deterministically
     * (the §14 Google-credentials lockout, proven by key/salt
     * fingerprint logs on the founder's site, 2026-06-11).
     *
     * AUTH_KEY/AUTH_SALT come straight from wp-config.php and exist from
     * the first line of every request type (web/ajax/cron/cli), so the
     * derivation below is identical at any load stage. For valid configs
     * this equals wp_salt('auth') exactly, so blobs written under the
     * old code by fully-loaded requests decrypt unchanged.
     *
     * @return string Salt bytes, or '' when none are derivable yet
     *                (placeholder/duplicated constants AND wp_salt not
     *                loaded — callers must treat encryption as
     *                unavailable for that call, never guess a key).
     */
    private static function canonical_salt() {
        $key  = (defined('AUTH_KEY') && is_string(AUTH_KEY)) ? AUTH_KEY : '';
        $salt = (defined('AUTH_SALT') && is_string(AUTH_SALT)) ? AUTH_SALT : '';
        if ($key !== '' && $salt !== '' && $key !== $salt
            && false === strpos($key, 'put your unique phrase here')
            && false === strpos($salt, 'put your unique phrase here')) {
            return $key . $salt;
        }
        // Rare: missing/placeholder/duplicated constants. wp_salt('auth')
        // resolves the DB-backed generated salts WordPress uses in that
        // case — stable across requests, but only callable once
        // pluggable.php has loaded. Before that: no key material.
        return function_exists('wp_salt') ? (string) wp_salt('auth') : '';
    }

    /**
     * Derive the symmetric encryption key.
     *
     * Returns SODIUM_CRYPTO_SECRETBOX_KEYBYTES (32) bytes of key
     * material, or NULL when no canonical key material is derivable in
     * this call (see canonical_salt()). The null case is deliberately
     * NOT cached: a later call in the same request (after pluggable.php
     * loads) may succeed, and callers degrade safely in the meantime.
     */
    private static function get_key() {
        if (self::$cached_key !== null) {
            return self::$cached_key;
        }

        $salt = self::canonical_salt();
        if ($salt === '') {
            return null;
        }

        // Compress the salt to a fixed 32-byte BLAKE2b digest before it is
        // used as the keyed-hash KEY below. The salt is typically
        // AUTH_KEY . AUTH_SALT = 64 + 64 = 128 bytes — longer than
        // crypto_generichash's key cap of 64 bytes
        // (SODIUM_CRYPTO_GENERICHASH_KEYBYTES_MAX). Passing the raw salt as
        // the key made the keyed hash below throw "unsupported key length",
        // which the encrypt()/decrypt() catch blocks swallowed — silently
        // degrading every secret write to plaintext and erroring on every
        // encrypted read (fixed in 2.16.16). Pre-hashing keeps the
        // derivation deterministic while guaranteeing a valid key length.
        $salt_key = sodium_crypto_generichash($salt, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);

        // BLAKE2b keyed hash → 32 bytes deterministically tied to the
        // site's auth salt and the plugin context string.
        self::$cached_key = sodium_crypto_generichash(
            self::KEY_CONTEXT,
            $salt_key,
            SODIUM_CRYPTO_SECRETBOX_KEYBYTES
        );

        return self::$cached_key;
    }

    /**
     * The key the OLD code derived in early-load contexts (AUTH_KEY
     * alone, pre-hashed). Secrets saved by a request whose first
     * secret-touch happened before pluggable.php loaded were encrypted
     * under THIS key. decrypt() retries with it so those blobs are
     * recovered and transparently re-encrypted under the canonical key
     * instead of being lost.
     *
     * @return string|null 32 key bytes, or null if AUTH_KEY is unusable.
     */
    private static function legacy_early_key() {
        if (!defined('AUTH_KEY') || !is_string(AUTH_KEY) || AUTH_KEY === '') {
            return null;
        }
        $salt_key = sodium_crypto_generichash(AUTH_KEY, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        return sodium_crypto_generichash(self::KEY_CONTEXT, $salt_key, SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    /**
     * True when the LAST successful decrypt() needed the legacy
     * early-context key. Reading the flag clears it. turnkeydir_get_secret()
     * uses this to re-encrypt such blobs under the canonical key.
     *
     * @return bool
     */
    public static function consume_legacy_key_flag() {
        $was = self::$last_decrypt_used_legacy;
        self::$last_decrypt_used_legacy = false;
        return $was;
    }

    /**
     * Short non-reversing fingerprint of arbitrary (possibly binary) data.
     *
     * 8 hex chars of SHA-256: enough to compare equality across log lines,
     * far too little to reconstruct or meaningfully attack the input
     * (the fingerprinted inputs are 64+ char random keys / 32-byte keys).
     *
     * @param string $data
     * @return string
     */
    private static function fp($data) {
        return substr(hash('sha256', (string) $data), 0, 8);
    }

    /**
     * One-line forensic state for the encrypt/decrypt diagnostic logs:
     * fingerprints of the derived key and every input it depends on, plus
     * the blob and the kind of request running. Comparing an 'encrypt:'
     * line with a later 'decrypt FAILED auth:' line pinpoints WHICH input
     * changed between the two requests. No secret material is logged.
     *
     * @param string $blob The stored/encrypted value involved.
     * @return string
     */
    private static function forensics($blob) {
        $salt  = function_exists('wp_salt') ? wp_salt('auth') : '';
        $key   = self::get_key();
        $parts = array(
            'key_fp=' . (null === $key ? 'none' : self::fp($key)),
            'salt_fp=' . self::fp($salt) . '/len' . strlen($salt),
            'authkey_fp=' . (defined('AUTH_KEY') ? self::fp((string) AUTH_KEY) : 'undef'),
            'authsalt_fp=' . (defined('AUTH_SALT') ? self::fp((string) AUTH_SALT) : 'undef'),
            'blob_fp=' . self::fp((string) $blob) . '/len' . strlen((string) $blob),
            'req=' . self::request_context(),
        );
        return implode(', ', $parts);
    }

    /**
     * Which kind of request is executing (web page, admin-ajax, cron, cli)
     * plus the entry script name — so cross-request log comparisons show
     * whether the two sides ran in different execution contexts.
     *
     * @return string
     */
    private static function request_context() {
        if (defined('DOING_CRON') && DOING_CRON) {
            $kind = 'cron';
        } elseif (defined('DOING_AJAX') && DOING_AJAX) {
            $kind = 'ajax';
        } elseif (defined('WP_CLI') && WP_CLI) {
            $kind = 'cli';
        } else {
            $kind = 'web';
        }
        $script = '';
        if (isset($_SERVER['SCRIPT_NAME'])) {
            $script = basename(sanitize_text_field(wp_unslash($_SERVER['SCRIPT_NAME'])));
        }
        return $kind . ':' . $script;
    }

    /**
     * Log a one-shot warning that no canonical key material is derivable
     * yet in this request (placeholder/duplicated wp-config keys AND
     * wp_salt() not loaded). Encrypt degrades to plaintext-with-later-
     * migration; decrypt reports unreadable-for-now.
     */
    private static function warn_no_key_material() {
        if (self::$warned_no_key_material) {
            return;
        }
        self::$warned_no_key_material = true;
        if (function_exists('turnkeydir_debug_log')) {
            turnkeydir_debug_log('TURNKEYDIR_Encryption: no canonical key material derivable this early (invalid AUTH_KEY/AUTH_SALT constants and wp_salt() not loaded yet); degraded safely for this call.');
        }
    }

    /**
     * Log a one-shot warning that libsodium is unavailable. Called from
     * encrypt/decrypt paths instead of failing loudly so the plugin
     * remains functional during the upgrade window.
     */
    /**
     * wp-admin notice (plugin screens, administrators) when API keys can't
     * be encrypted on this server and are stored as plain text.
     */
    public static function maybe_show_plaintext_notice() {
        if (self::is_available() || !current_user_can('manage_options')) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || false === strpos((string) $screen->id, 'turnkeydir')) {
            return;
        }
        echo '<div class="notice notice-warning"><p>'
            . esc_html__('TurnKey Directories: this server\'s PHP has no sodium extension, so API keys and tokens you save are stored unencrypted in the database. Ask your host to enable the PHP "sodium" extension.', 'turnkey-directories')
            . '</p></div>';
    }

    private static function warn_missing_sodium() {
        if (self::$warned_missing_sodium) {
            return;
        }
        self::$warned_missing_sodium = true;
        if (function_exists('turnkeydir_debug_log')) {
            turnkeydir_debug_log('TURNKEYDIR_Encryption: libsodium not available; secrets are stored in plaintext. Enable the PHP sodium extension to remediate.');
        }
    }
}

add_action('admin_notices', array('TURNKEYDIR_Encryption', 'maybe_show_plaintext_notice'));

/**
 * Transparent secret-option helpers.
 *
 * These wrap get_option / update_option / delete_option for the small
 * set of options that hold third-party API credentials. Call sites
 * across the plugin should use these rather than the bare WordPress
 * functions so secrets are encrypted at rest.
 *
 * Migration semantics:
 *   - On read, if the stored value is plaintext (no PREFIX), the helper
 *     transparently encrypts and rewrites the option, then returns the
 *     plaintext to the caller. This means the first read after upgrade
 *     migrates legacy data with no operator action required.
 *   - On write, the value is always encrypted before storage.
 *   - On delete, the option is simply removed.
 *
 * @since 2.0.9
 */

if (!function_exists('turnkeydir_get_secret')) {
    /**
     * Read a secret option. Decrypts on the fly; auto-migrates legacy
     * plaintext blobs to encrypted form on first call.
     *
     * @param string $option_name  WordPress option key.
     * @param string $default      Returned when the option is missing/empty.
     * @return string              Decrypted plaintext (or $default).
     */
    function turnkeydir_get_secret($option_name, $default = '') {
        $stored = get_option($option_name, null);
        if ($stored === null || $stored === false || $stored === '') {
            return $default;
        }

        if (TURNKEYDIR_Encryption::is_encrypted($stored)) {
            $plain = TURNKEYDIR_Encryption::decrypt($stored);
            if ($plain !== '' && TURNKEYDIR_Encryption::consume_legacy_key_flag()) {
                // Blob was recovered via the legacy early-context key:
                // rewrite it under the canonical key so the retry is a
                // one-time migration, not a permanent crutch.
                turnkeydir_set_secret($option_name, $plain);
            }
            if ($plain === '') {
                // Encrypted blob this request cannot open: failed
                // authentication, malformed, or the derivation key differs
                // from the one it was written under. The blob is DELIBERATELY
                // LEFT IN PLACE: on hosts where the key inputs are unstable
                // across requests (stale-opcache wp-config copies, flapping
                // salts, cache cross-talk), deleting here permanently
                // destroys a recoverable secret — a later request deriving
                // the original key (or the operator fixing the environment)
                // reads it back fine with no re-entry. Callers receive
                // $default, so behavior is "missing", never an error. A
                // re-save through any settings/wizard surface simply
                // overwrites the dead blob. A blob that can't be opened for
                // good is noted for the Health page (changed AUTH_KEY/AUTH_SALT).
                if (TURNKEYDIR_Encryption::consume_decrypt_failed_flag()) {
                    TURNKEYDIR_Encryption::note_decrypt_failure();
                }
                return $default;
            }
            return $plain;
        }

        // Legacy plaintext: encrypt and rewrite in place. We do this on
        // a best-effort basis; if encryption is unavailable, the option
        // stays plaintext and we just return what we read.
        if (TURNKEYDIR_Encryption::is_available()) {
            $encrypted = TURNKEYDIR_Encryption::encrypt($stored);
            if (TURNKEYDIR_Encryption::is_encrypted($encrypted)) {
                update_option($option_name, $encrypted, false);
                turnkeydir_secret_evict_option_caches($option_name);
            }
        }
        return $stored;
    }
}

if (!function_exists('turnkeydir_secret_evict_option_caches')) {
    /**
     * Drop a secret option (and the aggregate option caches) from any
     * persistent object cache after a write.
     *
     * Why: on hosts with a persistent object cache (Memcached/Redis/APCu),
     * a stale or per-worker cache can keep serving the PREVIOUS value of
     * an option to other requests after a successful DB write — observed
     * in production as "saved + verified in the AJAX request, gone on the
     * very next page load". Evicting forces the next read on every worker
     * to rebuild from the database. No-ops harmlessly when no persistent
     * cache is installed. A bonus on every host: the same-request
     * read-back verification after a save becomes a true DB round-trip
     * instead of a cache echo.
     *
     * @param string $option_name WordPress option key just written.
     * @return void
     */
    function turnkeydir_secret_evict_option_caches($option_name) {
        wp_cache_delete($option_name, 'options');
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
    }
}

if (!function_exists('turnkeydir_set_secret')) {
    /**
     * Write a secret option. Encrypts before storage.
     *
     * @param string $option_name  WordPress option key.
     * @param string $value        Plaintext to store. Empty string clears
     *                             the option (delegates to delete_option).
     * @return bool                Whether the option was updated.
     */
    function turnkeydir_set_secret($option_name, $value) {
        // Keys pasted from a dashboard often carry a trailing newline/space.
        $value = is_string($value) ? trim($value) : $value;
        if (!is_string($value) || $value === '') {
            $deleted = delete_option($option_name);
            turnkeydir_secret_evict_option_caches($option_name);
            return $deleted;
        }
        // autoload=false: secrets do not need to be on every page load.
        $encrypted = TURNKEYDIR_Encryption::encrypt($value);
        $updated   = update_option($option_name, $encrypted, false);
        turnkeydir_secret_evict_option_caches($option_name);
        if ($updated) {
            TURNKEYDIR_Encryption::clear_decrypt_failure();
        }
        return $updated;
    }
}

if (!function_exists('turnkeydir_delete_secret')) {
    /**
     * Remove a secret option entirely.
     *
     * @param string $option_name
     * @return bool
     */
    function turnkeydir_delete_secret($option_name) {
        return delete_option($option_name);
    }
}
