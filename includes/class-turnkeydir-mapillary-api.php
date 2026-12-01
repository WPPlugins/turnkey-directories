<?php
/**
 * Handles communication with the Mapillary API.
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Mapillary_API {

    /** Kept for add-ons; requests are built from api_base() (filter turnkeydir_mapillary_api_base). */
    const API_ENDPOINT = 'https://graph.mapillary.com/images';
    const WARM_HOOK    = 'turnkeydir_mapillary_warm';
    const WARM_QUEUE   = 'turnkeydir_mapillary_warm_queue';

    /*
     * Street-view photo links are signed Facebook-CDN URLs that stop working
     * about 30 days after the API hands them out (the expiry is the hex Unix
     * time in their oe= parameter). The plugin stores the photo's permanent
     * Mapillary image ID next to the link and renews the link in the
     * background long before it expires; pages never print a link that is
     * about to die. See refresh_stored_images().
     */
    const REFRESH_HOOK      = 'turnkeydir_mapillary_refresh';
    const REFRESH_MORE_HOOK = 'turnkeydir_mapillary_refresh_more';
    const REFRESH_STATE     = 'turnkeydir_mapillary_refresh_state';
    const REFRESH_LOCK      = 'turnkeydir_mapillary_refresh_lock';
    const REFRESH_PAUSE     = 'turnkeydir_mapillary_refresh_pause';
    const KEY_COLUMN_OPTION = 'turnkeydir_mapillary_key_column';

    /** Option (not autoloaded): "Look up now" waits for the renewal job's lock (time asked). */
    const LOOKUP_WAIT_OPTION = 'turnkeydir_mapillary_lookup_wait';

    /*
     * The fast street-view search ("burst mode", see start_fast_pass()):
     * the renewal job's search pass at full speed right after an import.
     */

    /** Option (not autoloaded): progress of the fast search (fast_defaults()). */
    const FAST_OPTION = 'turnkeydir_mapillary_fast';

    /** Option (not autoloaded): when a loopback request was last sent and last arrived. */
    const FAST_LOOPBACK_OPTION = 'turnkeydir_mapillary_fast_loopback';

    /** Option (not autoloaded): an import finished while Mapillary had no token (time). */
    const FAST_NO_TOKEN_OPTION = 'turnkeydir_mapillary_fast_no_token';

    /** admin-ajax action of the loopback worker (authenticated by the pass's token). */
    const FAST_TICK_ACTION = 'turnkeydir_mapillary_fast_tick';

    /** WP-Cron single event, every minute while a fast search runs. */
    const FAST_WATCHDOG_HOOK = 'turnkeydir_mapillary_fast_watchdog';

    /** Nonce action of the progress script's AJAX requests. */
    const FAST_NONCE = 'turnkeydir_mapillary_fast';

    /** Listings read per query. */
    const FAST_BATCH = 50;

    /** Seconds per request. */
    const FAST_TIMEOUT = 6;

    /**
     * Seconds of work per loopback or watchdog request. A round already
     * under way finishes (up to FAST_TIMEOUT), followed by the outage check
     * when all of it failed (fast_probe()) or by found photos' thumbnails
     * (one more request each): within a 30-second PHP limit.
     */
    const FAST_SLICE = 12;

    /** Seconds of work when the admin's status poll keeps a stalled search going. */
    const FAST_POLL_SLICE = 8;

    /** Seconds of work from the dashboard heartbeat. */
    const FAST_HEARTBEAT_SLICE = 5;

    /** A status poll (or heartbeat) works itself when no slice ran for this long. */
    const FAST_STALL_POLL = 45;

    /** The watchdog works itself when no slice ran for this long. */
    const FAST_STALL_WATCHDOG = 90;

    /** Requests at the same time when a search starts (filter turnkeydir_mapillary_fast_concurrency). */
    const FAST_CONCURRENCY = 8;

    /** Most requests at the same time (it grows up to this after clean rounds). */
    const FAST_MAX_CONCURRENCY = 20;

    /** Own limit of requests per minute (filter turnkeydir_mapillary_fast_rpm). */
    const FAST_RPM = 2500;

    /** A round where most answers took longer than this (seconds) halves the concurrency. */
    const FAST_SLOW_ROUND = 3.0;

    /** Clean rounds in a row before one more request at a time. */
    const FAST_GROW_AFTER = 3;

    /** Tries per request that fails (then the hourly job takes the listing). */
    const FAST_RETRIES = 3;

    /** Seconds between page-cache purges while new photos turn up (filter turnkeydir_mapillary_fast_purge_interval). */
    const FAST_PURGE_INTERVAL = 600;

    /** A finished search stays in the Settings panel this long (seconds). */
    const FAST_SHOW_DONE = 3600;

    /** Pause after repeated rate limits or errors (seconds; it carries on by itself). */
    const FAST_AUTO_PAUSE = 120;

    /** Rate-limited rounds in a row (each followed by a longer wait) before that pause. */
    const FAST_PAUSE_RATE_ROUNDS = 10;

    /**
     * Half sizes (degrees) of the box searches after the radius search,
     * nearest first: small boxes answer quickly where photos are dense, and
     * the large ones (as before 3.1.6) still find a photo in sparse areas.
     */
    const SEARCH_BOXES = array(0.002, 0.005, 0.01, 0.02, 0.049);

    /** Never print a signed link with less than this left (8 days; page caches keep pages 7 days by default). */
    const MIN_VALIDITY = 691200;

    /** Renew a link when it has less than this left (14 days, plus 0-6 days spread by listing ID). */
    const REFRESH_AHEAD = 1209600;

    /** Rows per renewal run. */
    const REFRESH_BATCH = 50;

    /** Listings marked "no coverage" are looked at again after this long (90 days). */
    const NO_COVERAGE_RECHECK = 7776000;

    /** Image radius search maximum (metres), per the Mapillary API. */
    const SEARCH_RADIUS = 50;

    /**
     * Lookups requested during this visitor request (queued on shutdown).
     *
     * @var array
     */
    private static $pending_warm = array();

    /**
     * Outcome of the last find_closest_image_key() call: 'found',
     * 'no_coverage' (the API answered, no imagery nearby) or 'error'.
     *
     * @var string
     */
    private static $last_lookup = '';

    /**
     * HTTP timeout (seconds) for API requests.
     *
     * @var int
     */
    private static $request_timeout = 5;

    /**
     * True while the background worker runs.
     *
     * @var bool
     */
    private static $in_worker = false;

    /** Whether this request is a token-authenticated fast-search worker. */
    private static $in_tick = false;

    /** Only one successor worker may be sent by each PHP request. */
    private static $fast_spawned = false;

    /**
     * Earliest expiry among the signed links printed on this page (0 = none).
     *
     * @var int
     */
    private static $min_expiry = 0;

    /**
     * Whether this page left out a stored photo because its link expired.
     *
     * @var bool
     */
    private static $dropped_expired = false;

    /**
     * Memo for has_key_column().
     *
     * @var bool|null
     */
    private static $key_column = null;

    /**
     * The fast search's state as last read or written by this request (for
     * compare-and-swap saves, see fast_save()).
     *
     * @var string|null
     */
    private static $fast_raw = null;

    /**
     * Whether this admin screen loads the progress script (see
     * enqueue_fast_assets()).
     *
     * @var bool
     */
    private static $fast_assets = false;

    /**
     * When lookup_waiting() last asked the database (microtime).
     *
     * @var float
     */
    private static $wait_checked = 0.0;

    /**
     * lookup_waiting()'s last answer.
     *
     * @var bool
     */
    private static $wait_seen = false;

    /**
     * Whether a URL is a signed Facebook-CDN photo link (these expire).
     *
     * @param string $url URL.
     * @return bool
     */
    public static function is_signed_cdn_url($url) {
        $url = (string) $url;
        return '' !== $url && (false !== strpos($url, 'fbcdn.net') || false !== strpos($url, 'scontent'));
    }

    /**
     * Expiry (Unix time) of a signed CDN link, read from its oe= parameter.
     *
     * @param string $url URL (raw or HTML-encoded ampersands).
     * @return int 0 when the link carries no expiry.
     */
    public static function signed_url_expiry($url) {
        $url = str_replace(array('&#038;', '&#38;', '&amp;'), '&', (string) $url);
        if (preg_match('/[?&]oe=([0-9a-f]{6,16})(?:&|#|$)/i', $url, $m)) {
            return (int) hexdec($m[1]);
        }
        return 0;
    }

    /**
     * The stored image value as it may be printed, or '' when it must not
     * be: empty, the refresh tool's markers ('0' no coverage, 'err'/'err2'
     * pending retry) and signed links that expire within MIN_VALIDITY.
     *
     * Every place that prints mapillary_image_url or photo goes through
     * this, so an expired street-view link never reaches a page.
     *
     * @param string $url Stored value.
     * @return string
     */
    public static function displayable_url($url, $renewable = false) {
        return self::usable_url($url, true, $renewable);
    }

    /**
     * displayable_url() without recording anything for this page.
     *
     * @param string $url       Stored value.
     * @param bool   $track     Record printed links for the page-cache TTL.
     * @param bool   $renewable The renewal job will replace this value when
     *                          it expires (a listing's street-view photo):
     *                          a dropped one shortens the page-cache TTL.
     * @return string
     */
    private static function usable_url($url, $track = false, $renewable = false) {
        $url = trim((string) $url);
        if ('' === $url || '0' === $url || 'err' === $url || 'err2' === $url) {
            return '';
        }
        if (self::is_signed_cdn_url($url)) {
            $expires = self::signed_url_expiry($url);
            if ($expires > 0) {
                if ($expires < time() + self::MIN_VALIDITY) {
                    if ($track && $renewable) {
                        self::$dropped_expired = true;
                    }
                    return '';
                }
                if ($track && (0 === self::$min_expiry || $expires < self::$min_expiry)) {
                    self::$min_expiry = $expires;
                }
            }
        }
        return $url;
    }

    /**
     * A URL made safe for a CSS url('…') value inside a style attribute
     * (the attribute itself is escaped with esc_attr()).
     *
     * @param string $url URL.
     * @return string
     */
    public static function css_url($url) {
        $url = esc_url_raw((string) $url);
        return str_replace(array('\\', '"', "'", '(', ')', ' '), array('%5C', '%22', '%27', '%28', '%29', '%20'), $url);
    }

    /**
     * Valid Mapillary image ID or ''.
     *
     * @param mixed $key Candidate.
     * @return string
     */
    public static function clean_image_key($key) {
        $key = trim((string) $key);
        return preg_match('/^\d{1,30}$/', $key) ? $key : '';
    }

    /**
     * Mapillary image ID stored for a listing row (the dedicated column, or
     * the image_key of a stored embed URL).
     *
     * @param object $business Listing row.
     * @return string
     */
    public static function stored_image_key($business) {
        if (!is_object($business)) {
            return '';
        }
        $key = isset($business->mapillary_image_key) ? self::clean_image_key($business->mapillary_image_key) : '';
        if ('' === $key && !empty($business->mapillary_image_url)) {
            $url = str_replace(array('&#038;', '&#38;', '&amp;'), '&', (string) $business->mapillary_image_url);
            if (preg_match('/mapillary\.com.*[?&]image_key=(\d+)/', $url, $m)) {
                $key = $m[1];
            }
        }
        return $key;
    }

    /**
     * Link to the photo's page on Mapillary (shows the photographer and the
     * CC BY-SA 4.0 licence).
     *
     * @param string $key Mapillary image ID ('' = Mapillary home page).
     * @return string
     */
    public static function attribution_url($key = '') {
        $key = self::clean_image_key($key);
        return '' !== $key ? 'https://www.mapillary.com/app/?pKey=' . rawurlencode($key) : 'https://www.mapillary.com/';
    }

    /**
     * Whether the listings table has the mapillary_image_key column.
     *
     * @return bool
     */
    public static function has_key_column() {
        if (null === self::$key_column) {
            self::$key_column = '1' === (string) get_option(self::KEY_COLUMN_OPTION, '');
        }
        return self::$key_column;
    }

    /**
     * Record whether the key column exists (activation and the 2.9 upgrade).
     *
     * @return bool
     */
    public static function detect_key_column() {
        global $wpdb;
        $table  = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $exists = (bool) $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", 'mapillary_image_key'));
        update_option(self::KEY_COLUMN_OPTION, $exists ? '1' : '0', true);
        self::$key_column = $exists;
        return $exists;
    }

    /**
     * Client token when Mapillary is switched on, else ''.
     *
     * @return string
     */
    private static function token() {
        if (!get_option('turnkeydir_mapillary_enable', false)) {
            return '';
        }
        return (string) turnkeydir_get_secret('turnkeydir_mapillary_client_token', '');
    }

    /**
     * Whether Mapillary is switched on and has a client token, so street-view
     * photos can be found and their pictures fetched.
     *
     * @since 3.1.4
     * @return bool
     */
    public static function has_token() {
        return '' !== self::token();
    }

    /**
     * Base URL of the Mapillary Graph API, without a trailing slash.
     *
     * @return string
     */
    private static function api_base() {
        /**
         * Filters the base URL of the Mapillary Graph API (for tests: point
         * it at a local server). Without a trailing slash.
         *
         * @since 3.1.4
         * @param string $base Default https://graph.mapillary.com.
         */
        $base = untrailingslashit(esc_url_raw((string) apply_filters('turnkeydir_mapillary_api_base', 'https://graph.mapillary.com')));
        return '' !== $base ? $base : 'https://graph.mapillary.com';
    }

    /**
     * URL of one step of a location search: step 0 is the radius search
     * (best photo within 50 m), steps 1-5 the box searches of SEARCH_BOXES
     * (each under the API's 0.01 square-degree limit). The boxes ask for no
     * photo links (Mapillary signs one per photo, which makes a box of up to
     * 50 photos slow): the found photo's link is fetched on its own.
     *
     * @param float  $lat   Latitude.
     * @param float  $lng   Longitude.
     * @param string $token Client token.
     * @param int    $step  0-5.
     * @return string
     */
    private static function lookup_url($lat, $lng, $token, $step) {
        $lat = (float) $lat;
        $lng = (float) $lng;
        if ($step <= 0) {
            return add_query_arg(array(
                'access_token' => $token,
                'fields'       => 'id,is_pano,thumb_1024_url',
                'lat'          => sprintf('%.7F', $lat),
                'lng'          => sprintf('%.7F', $lng),
                'radius'       => self::SEARCH_RADIUS,
                'limit'        => 1,
            ), self::api_base() . '/images');
        }
        $boxes = self::SEARCH_BOXES;
        $half  = $boxes[min(count($boxes), (int) $step) - 1];
        return add_query_arg(array(
            'access_token' => $token,
            'fields'       => 'id,is_pano,geometry',
            // Kept inside valid coordinates (a box past ±180/±90 is rejected).
            'bbox'         => sprintf('%.7F,%.7F,%.7F,%.7F', max(-180.0, $lng - $half), max(-90.0, $lat - $half), min(180.0, $lng + $half), min(90.0, $lat + $half)),
            'limit'        => 50,
        ), self::api_base() . '/images');
    }

    /**
     * URL of one image entity (its photo links).
     *
     * @param string $key   Mapillary image ID.
     * @param string $token Client token.
     * @return string
     */
    private static function entity_url($key, $token) {
        return add_query_arg(array(
            'access_token' => $token,
            'fields'       => 'id,thumb_256_url,thumb_1024_url,thumb_2048_url,thumb_original_url',
        ), self::api_base() . '/' . rawurlencode((string) $key));
    }

    /**
     * URL of many image entities at once (Mapillary's ?ids= request).
     *
     * @param string[] $keys  Mapillary image IDs.
     * @param string   $token Client token.
     * @return string
     */
    private static function entities_url($keys, $token) {
        return add_query_arg(array(
            'access_token' => $token,
            'ids'          => implode(',', $keys),
            'fields'       => 'id,thumb_256_url,thumb_1024_url,thumb_2048_url,thumb_original_url',
        ), self::api_base() . '/');
    }

    /**
     * One GET to the Mapillary Graph API, classified.
     *
     * @param string $url     Request URL (with access_token).
     * @param int    $timeout Seconds.
     * @return array { status: ok|none|gone|bad|auth|rate|error, data: array }
     */
    private static function api_get($url, $timeout) {
        return self::classify_response(wp_remote_get($url, array('timeout' => $timeout, 'redirection' => 0)));
    }

    /**
     * classify() for a WordPress HTTP response.
     *
     * @param array|WP_Error $response Response.
     * @return array See classify().
     */
    private static function classify_response($response) {
        if (is_wp_error($response)) {
            return self::classify(0, '', $response->get_error_message());
        }
        if (!is_array($response)) {
            return self::classify(0, '', 'no response');
        }
        return self::classify((int) wp_remote_retrieve_response_code($response), (string) wp_remote_retrieve_body($response));
    }

    /**
     * What a Graph API answer means.
     *
     * ok: a 200 with JSON. rate: rate-limited (HTTP 429, Graph error codes
     * 4, 17, 32, 613; before 3.1.6 also any "transient" error, which let one
     * listing Mapillary keeps failing for hold a search back: such an error
     * is now that request's, and when Mapillary is down altogether the fast
     * search's fast_probe() tells). auth: the token was refused
     * (401, 403, Graph code 190). gone: no such image (a 404 with a Graph
     * error, code 100; since 3.1.6 a bare 404 is an error). bad:
     * the request was refused (400). error: anything else, including a
     * transport error and a 200 without JSON (a proxy or firewall page, a
     * cut-off body: never read as "no photo"). Every answer but ok carries
     * a short detail (Mapillary's message, the HTTP status or the transport
     * error, never the URL: it has the token) for the panel and the log.
     *
     * @param int    $code  HTTP status (0 = no answer).
     * @param string $body  Response body.
     * @param string $error Transport error ('' = none).
     * @return array { status: ok|gone|bad|auth|rate|error, data: array, detail: string }
     */
    private static function classify($code, $body, $error = '') {
        if ('' !== (string) $error) {
            $detail = trim((string) preg_replace('#\s*\S*https?://\S*#i', '', (string) $error));
            turnkeydir_debug_log('[Mapillary] API request error', $detail);
            return array('status' => 'error', 'data' => array(), 'detail' => $detail);
        }
        $code = (int) $code;
        $data = json_decode((string) $body, true);
        if (200 === $code) {
            if (!is_array($data)) {
                turnkeydir_debug_log('[Mapillary] API answered 200 without JSON');
                return array('status' => 'error', 'data' => array(), 'detail' => 'HTTP 200 without JSON');
            }
            return array('status' => 'ok', 'data' => $data);
        }
        $data = is_array($data) ? $data : array();

        $error   = isset($data['error']) && is_array($data['error']) ? $data['error'] : array();
        $err_no  = isset($error['code']) ? (int) $error['code'] : 0;
        $status  = 'error';
        if (429 === $code || in_array($err_no, array(4, 17, 32, 613), true)) {
            $status = 'rate';
        } elseif (401 === $code || 403 === $code || 190 === $err_no) {
            $status = 'auth';
        } elseif ((404 === $code && $error) || 100 === $err_no) {
            // A 404 without a Graph error (a proxy or edge page) is no
            // "no such image": an error, so a known photo isn't dropped.
            $status = 'gone';
        } elseif (400 === $code) {
            $status = 'bad';
        }
        $detail = isset($error['message']) && is_scalar($error['message']) ? trim((string) $error['message']) : '';
        $detail = ('' !== $detail ? $detail . ' ' : '') . '(HTTP ' . $code . ($err_no ? ', code ' . $err_no : '') . ')';
        turnkeydir_debug_log('[Mapillary] API answered ' . $code, $status . ': ' . $detail);
        return array('status' => $status, 'data' => $data, 'detail' => $detail);
    }

    /**
     * What the answer to one search step (lookup_url()) means.
     *
     * @param array $answer classify() result.
     * @param float $lat    Latitude.
     * @param float $lng    Longitude.
     * @param int   $step   0-5.
     * @return array { status: found|next|none|auth|rate|error, id, is_pano, thumb }
     *               next = go on with the next step.
     */
    private static function lookup_step($answer, $lat, $lng, $step) {
        $status = isset($answer['status']) ? (string) $answer['status'] : 'error';
        $list   = isset($answer['data']['data']) && is_array($answer['data']['data']) ? $answer['data']['data'] : null;
        if ($step <= 0) {
            if (in_array($status, array('auth', 'rate', 'error'), true)) {
                return array('status' => $status);
            }
            if ('ok' === $status && null === $list) {
                return array('status' => 'error'); // Malformed answer: an error, not "no photo".
            }
            if ('ok' === $status && !empty($list[0]['id'])) {
                return self::image_result($list[0]);
            }
            // No photo within 50 m, or 'bad'/'gone' (the radius search is
            // unavailable): the box searches.
            return array('status' => 'next');
        }

        if (in_array($status, array('bad', 'gone'), true)) {
            // A larger box refused (its size): the next one, or none after
            // the last. Reaching it means the first box was answered; the
            // first box refused means every box is (a changed API, a proxy):
            // an error, so nothing is stored as "no street view nearby".
            return array('status' => $step <= 1 ? 'error' : ($step >= count(self::SEARCH_BOXES) ? 'none' : 'next'));
        }
        if ('ok' !== $status || null === $list) {
            return array('status' => in_array($status, array('auth', 'rate'), true) ? $status : 'error');
        }
        $lat  = (float) $lat;
        $lng  = (float) $lng;
        $best = null;
        $dist = INF;
        foreach ($list as $item) {
            if (!is_array($item) || empty($item['id'])) {
                continue;
            }
            $d = INF;
            if (isset($item['geometry']['coordinates'][0], $item['geometry']['coordinates'][1])) {
                $dx = ((float) $item['geometry']['coordinates'][0] - $lng) * cos(deg2rad($lat));
                $dy = (float) $item['geometry']['coordinates'][1] - $lat;
                $d  = $dx * $dx + $dy * $dy;
            }
            if (null === $best || $d < $dist) {
                $best = $item;
                $dist = $d;
            }
        }
        if (null !== $best) {
            return self::image_result($best);
        }
        return array('status' => $step >= count(self::SEARCH_BOXES) ? 'none' : 'next');
    }

    /**
     * Find the street-view photo for a location.
     *
     * First asks Mapillary's radius search for the best photo within 50 m
     * (it weighs distance, recency and 360°); when there is none, searches
     * growing boxes (each under the API's 0.01 square-degree limit) and
     * takes the photo nearest to the point (its link is then fetched by the
     * caller: box answers carry none). One request after the other;
     * the fast search (fast_run()) takes the same steps for many listings
     * at once.
     *
     * @param float  $lat     Latitude.
     * @param float  $lng     Longitude.
     * @param string $token   Client token.
     * @param int    $timeout Seconds per request.
     * @return array { status: found|none|auth|rate|error, id, is_pano, thumb }
     */
    public static function lookup_image($lat, $lng, $token, $timeout = 5) {
        $result = array('status' => 'error', 'id' => '', 'is_pano' => false, 'thumb' => '');
        if ('' === (string) $token || !is_numeric($lat) || !is_numeric($lng) || 0.0 === (float) $lat || 0.0 === (float) $lng) {
            return $result;
        }
        for ($step = 0; $step <= count(self::SEARCH_BOXES); $step++) {
            $outcome = self::lookup_step(self::api_get(self::lookup_url($lat, $lng, $token, $step), $timeout), $lat, $lng, $step);
            if ('next' !== $outcome['status']) {
                return array_merge($result, $outcome);
            }
        }
        $result['status'] = 'none';
        return $result;
    }

    /**
     * Normalise an image entity from a search answer.
     *
     * @param array $item Entity.
     * @return array
     */
    private static function image_result($item) {
        return array(
            'status'  => 'found',
            'id'      => (string) $item['id'],
            'is_pano' => !empty($item['is_pano']),
            'thumb'   => isset($item['thumb_1024_url']) ? (string) $item['thumb_1024_url'] : '',
        );
    }

    /**
     * Fresh photo link for a known image ID.
     *
     * @param string $key     Mapillary image ID.
     * @param string $token   Client token.
     * @param int    $timeout Seconds.
     * @param int    $width   Wanted width (256, 1024 or 2048).
     * @return array { status: ok|gone|auth|rate|error, url }
     */
    public static function fetch_thumb($key, $token, $timeout = 5, $width = 1024) {
        $key = self::clean_image_key($key);
        if ('' === $key || '' === (string) $token) {
            return array('status' => 'error', 'url' => '');
        }
        $answer = self::api_get(self::entity_url($key, $token), $timeout);
        if ('ok' !== $answer['status']) {
            return array('status' => 'bad' === $answer['status'] ? 'error' : $answer['status'], 'url' => '');
        }
        return self::thumb_from_entity($answer['data'], $width);
    }

    /**
     * Pick the thumbnail link from an image entity.
     *
     * @param array $entity Entity fields.
     * @param int   $width  Wanted width.
     * @return array { status: ok|gone|error, url }
     */
    private static function thumb_from_entity($entity, $width = 1024) {
        if (!is_array($entity) || empty($entity['id'])) {
            return array('status' => 'error', 'url' => ''); // Not an image entity.
        }
        $order   = $width <= 256 ? array('thumb_256_url', 'thumb_1024_url') : ($width <= 1024 ? array('thumb_1024_url', 'thumb_2048_url', 'thumb_256_url') : array('thumb_2048_url', 'thumb_original_url', 'thumb_1024_url'));
        $order[] = 'thumb_original_url';
        foreach ($order as $field) {
            if (!empty($entity[$field])) {
                return array('status' => 'ok', 'url' => (string) $entity[$field]);
            }
        }
        // The image exists but has no thumbnail (still processing, or removed).
        return array('status' => 'gone', 'url' => '');
    }

    /**
     * Fresh photo links for up to 50 image IDs in one request (Mapillary's
     * multiple-entities endpoint). IDs missing from the answer are left out;
     * the caller fetches those one by one.
     *
     * @param string[] $keys    Mapillary image IDs.
     * @param string   $token   Client token.
     * @param int      $timeout Seconds.
     * @return array { status: ok|auth|rate|error, urls: key => URL }
     */
    private static function fetch_thumbs_bulk($keys, $token, $timeout) {
        $keys = array_values(array_unique(array_filter(array_map(array(__CLASS__, 'clean_image_key'), (array) $keys))));
        if (!$keys || '' === (string) $token) {
            return array('status' => 'ok', 'urls' => array());
        }
        $answer = self::api_get(self::entities_url($keys, $token), $timeout);
        if ('ok' !== $answer['status']) {
            return array('status' => in_array($answer['status'], array('auth', 'rate'), true) ? $answer['status'] : 'error', 'urls' => array(), 'detail' => isset($answer['detail']) ? $answer['detail'] : '');
        }
        // Either { "ID": {entity}, ... } or { "data": [ {entity}, ... ] }.
        $entities = isset($answer['data']['data']) && is_array($answer['data']['data']) ? $answer['data']['data'] : $answer['data'];
        $urls     = array();
        foreach ($entities as $entity) {
            if (!is_array($entity) || empty($entity['id'])) {
                continue;
            }
            $id    = self::clean_image_key($entity['id']);
            $thumb = self::thumb_from_entity($entity);
            if ('' !== $id && in_array($id, $keys, true) && 'ok' === $thumb['status']) {
                $urls[$id] = $thumb['url'];
            }
        }
        return array('status' => 'ok', 'urls' => $urls);
    }

    /**
     * Finds the closest Mapillary image near given coordinates.
     *
     * @param float  $latitude     The latitude.
     * @param float  $longitude    The longitude.
     * @param string $client_token The Mapillary Client Token.
     * @param int    $max_retries  Unused (kept for compatibility): failed
     *                             lookups are retried by the background
     *                             jobs instead of sleeping in a request.
     * @return array|null Image data (id, is_pano, thumb_1024_url) or null
     *                    when nothing was found or the API failed.
     */
    public static function find_closest_image_key($latitude, $longitude, $client_token, $max_retries = 0) {
        unset($max_retries);
        $found = self::lookup_image($latitude, $longitude, $client_token, self::$request_timeout);
        if ('found' === $found['status']) {
            self::$last_lookup = 'found';
            return array('id' => $found['id'], 'is_pano' => $found['is_pano'], 'thumb_1024_url' => $found['thumb']);
        }
        self::$last_lookup = 'none' === $found['status'] ? 'no_coverage' : 'error';
        return null;
    }

    /**
     * Generates the embeddable image URL for a Mapillary image.
     *
     * @param string $image_key The Mapillary image key (ID).
     * @param bool $is_pano Whether the image is a 360° panoramic image.
     * @return string The embeddable image URL.
     */
    public static function get_image_embed_url($image_key, $is_pano = false) {
        if (empty($image_key)) {
            return '';
        }
        
        // Use the working legacy method for interactive street view
        return self::get_legacy_embed_url($image_key, $is_pano);
    }

    /**
     * Point the interactive viewer at the street for ordinary photos.
     *
     * Mapillary opens a photo at its centre. Most phone photos in the
     * listings' street view are taken with the camera tilted up, and the
     * listing page shows them in a wide, short box, so that centre is
     * mostly sky and the street is cut off below. The embed accepts the
     * viewer's centre as x/y (0-1 across and down the image, as in
     * mapillary.com links), so ordinary photos open a little below their
     * centre. 360° panoramas are level already and keep Mapillary's view.
     *
     * Which kind a photo is comes from its thumbnail link, which names
     * the thumbnail's size ("stp=s1024x768"): a 360° panorama's is 2:1.
     * Without a size the link is left as it is, and so is a split view
     * (its photo pane already shows the whole photo height). The listing
     * page's script then fits the centre to the viewer's box.
     *
     * @since 3.1.10
     *
     * @param string $embed_url     mapillary.com/embed link.
     * @param string $thumbnail_url The photo's thumbnail link.
     * @return string
     */
    public static function aim_viewer($embed_url, $thumbnail_url) {
        $embed_url = (string) $embed_url;
        if (!self::is_mapillary_embed_url($embed_url) || preg_match('/[?&](?:x|y)=/', $embed_url)) {
            return $embed_url;
        }
        // Split view: the photo pane next to the map shows the photo's whole
        // height, so a lower centre would only leave a black band below it.
        if (preg_match('/[?&]style=split(?:&|$)/', $embed_url)) {
            return $embed_url;
        }
        if (!preg_match('/[?&;]stp=[^&]*?(\d{2,4})x(\d{2,4})/', (string) $thumbnail_url, $m) || (int) $m[2] <= 0) {
            return $embed_url;
        }
        if ((int) $m[1] / (int) $m[2] >= 1.9) {
            return $embed_url; // 360° panorama (2:1): Mapillary's own view is level.
        }

        /**
         * Filters where the interactive street view looks first for an
         * ordinary (not 360°) photo: array( x, y ), each 0-1 across and down
         * the photo. Return an empty array to keep Mapillary's own view.
         *
         * @since 3.1.10
         * @param float[] $center        Default array( 0.5, 0.62 ).
         * @param string  $embed_url     The viewer link.
         * @param string  $thumbnail_url The photo's thumbnail link.
         */
        $center = apply_filters('turnkeydir_mapillary_viewer_center', array(0.5, 0.62), $embed_url, $thumbnail_url);
        if (!is_array($center) || 2 !== count($center)) {
            return $embed_url;
        }
        $center = array_values($center);
        if (!is_numeric($center[0]) || !is_numeric($center[1])) {
            return $embed_url;
        }
        $x = max(0.0, min(1.0, (float) $center[0]));
        $y = max(0.0, min(1.0, (float) $center[1]));
        return $embed_url . (false === strpos($embed_url, '?') ? '?' : '&') . 'x=' . rtrim(rtrim(sprintf('%.4F', $x), '0'), '.') . '&y=' . rtrim(rtrim(sprintf('%.4F', $y), '0'), '.');
    }

    /**
     * Get the legacy embed URL (keeping for backwards compatibility)
     * NOTE: This may fail due to iframe restrictions
     * 
     * @param string $image_key The Mapillary image key (ID).
     * @param bool $is_pano Whether the image is a 360° panoramic image.
     * @param string|null $view_mode Optional view mode override ('classic', 'split', 'full-image', 'photo'). If null, uses settings.
     * @return string The embeddable image URL.
     */
    public static function get_legacy_embed_url($image_key, $is_pano = false, $view_mode = null) {
        if (empty($image_key)) {
            return '';
        }
        
        // Use provided view mode or get from settings
        if ($view_mode === null) {
            $view_mode = get_option('turnkeydir_mapillary_view_mode', 'classic');
        }
        
        // Map view mode to embed URL style parameter
        // Mapillary embed URL supports: 'classic', 'photo', and 'split'
        // According to Mapillary docs, split view shows map and image side by side
        switch ($view_mode) {
            case 'split':
                // Split view - shows map and image side by side
                // This is the correct parameter for split view according to Mapillary documentation
                $style = 'split';
                break;
            case 'full-image':
            case 'photo':
                // Full-image view - use 'photo' style (image only, no map overlay)
                $style = 'photo';
                break;
            case 'classic':
            default:
                // Classic view - use 'classic' style (image with toggleable map at bottom)
                // Note: This applies to both panoramas and regular images when classic mode is selected
                $style = 'classic';
                break;
        }
        
        // Generate the embed URL with the selected style
        $embed_url = sprintf(
            'https://www.mapillary.com/embed?image_key=%s&style=%s',
            esc_attr($image_key), // Use esc_attr for safety in HTML attributes
            esc_attr($style)
        );
        
        return $embed_url;
    }


     /**
     * Generates the direct thumbnail URL for a Mapillary image key.
     * This is more reliable than iframe embeds which may be blocked.
     * Uses caching to avoid repeated API calls and includes retry logic.
     *
     * @param string $image_key The Mapillary image key (ID).
     * @param int $width The desired thumbnail width (e.g., 256, 1024, 2048).
     * @param int $max_retries Maximum retry attempts for rate limit errors (default: 2).
     * @return string The direct thumbnail image URL.
     */
    public static function get_image_thumbnail_url($image_key, $width = 1024, $max_retries = 0) {
        unset($max_retries);
        return self::thumbnail_url($image_key, $width, self::remote_allowed());
    }

    /**
     * The cached thumbnail for a Mapillary image key, never waiting on the
     * API (not even on admin screens): '' while it is fetched in the
     * background. Used wherever listing images are shown.
     *
     * @since 3.1.4
     * @param string $image_key The Mapillary image key (ID).
     * @param int    $width     The thumbnail width.
     * @return string
     */
    public static function cached_thumbnail_url($image_key, $width = 1024) {
        return self::thumbnail_url($image_key, $width, false);
    }

    /**
     * Thumbnail for an image key: from the cache, else fetched now ($remote)
     * or queued for the background worker.
     *
     * @param string $image_key The Mapillary image key (ID).
     * @param int    $width     The thumbnail width.
     * @param bool   $remote    Whether this request may call the API.
     * @return string
     */
    private static function thumbnail_url($image_key, $width, $remote) {
        $image_key = self::clean_image_key($image_key);
        if ('' === $image_key) {
            return '';
        }

        // Cached for at most 7 days, and never past the point where the
        // signed link gets too close to its expiry to be printed.
        $cache_key  = 'turnkeydir_thumb_' . md5($image_key . '_' . $width);
        $cached_url = get_transient($cache_key);
        if (false !== $cached_url) {
            if ('' === $cached_url) {
                return ''; // Recent API failure; retried by the background worker.
            }
            $usable = self::displayable_url($cached_url);
            if ('' !== $usable) {
                return $usable;
            }
        }

        // Visitor requests never wait on the API: fetch in the background.
        if (!$remote) {
            self::queue_warm('thumb', array('key' => $image_key, 'width' => (int) $width));
            return '';
        }

        $token = self::token();
        if ('' === $token) {
            return '';
        }

        $answer = self::fetch_thumb($image_key, $token, self::$request_timeout, (int) $width);
        if ('ok' !== $answer['status'] || '' === $answer['url']) {
            set_transient($cache_key, '', HOUR_IN_SECONDS);
            return '';
        }

        $expires = self::signed_url_expiry($answer['url']);
        $ttl     = 7 * DAY_IN_SECONDS;
        if ($expires > 0) {
            $ttl = min($ttl, $expires - time() - self::MIN_VALIDITY);
        }
        if ($ttl > 0) {
            set_transient($cache_key, $answer['url'], $ttl);
        }
        return $answer['url'];
    }
    
    /**
     * Check if a URL is a valid Mapillary embed URL
     */
    public static function is_mapillary_embed_url($url) {
        return !empty($url) && strpos($url, 'mapillary.com/embed') !== false;
    }
    
    
    /**
     * Get Mapillary URL with appropriate view mode based on page context
     * This ensures stored embed URLs are regenerated with the correct view mode
     * 
     * @param string $stored_url The stored Mapillary URL from database
     * @param string $context Page context: 'single-listing' (uses settings), 'city-page' (force split), 'search-page' (force thumbnail)
     * @param object|null $business Optional business object with latitude/longitude (for looking up image_key when needed)
     * @return string The URL with appropriate view mode applied
     */
    public static function get_mapillary_url_with_view_mode($stored_url, $context = 'single-listing', $business = null) {
        if (empty($stored_url)) {
            return '';
        }
        
        $is_thumbnail = (strpos($stored_url, 'fbcdn.net') !== false || 
                         strpos($stored_url, 'scontent') !== false);
        // Check for various Mapillary embed/app URL formats
        $is_embed = (strpos($stored_url, 'mapillary.com/embed') !== false ||
                     strpos($stored_url, 'mapillary.com/app') !== false ||
                     (strpos($stored_url, 'mapillary.com') !== false && strpos($stored_url, 'image_key=') !== false));
        
        $image_key = null;
        
        // Extract image_key from embed URL - try multiple patterns
        if ($is_embed) {
            // Try image_key parameter first (most common)
            if (preg_match('/[?&]image_key=([^&]+)/', $stored_url, $matches)) {
                $image_key = $matches[1];
            }
            // Try image_id parameter (alternative format)
            elseif (preg_match('/[?&]image_id=([^&]+)/', $stored_url, $matches)) {
                $image_key = $matches[1];
            }
            // Try path-based format: /embed/IMAGE_ID
            elseif (preg_match('/\/embed\/([a-zA-Z0-9]+)/', $stored_url, $matches)) {
                $image_key = $matches[1];
            }
        }
        
        // Handle different page contexts
        switch ($context) {
            case 'search-page':
                // Search pages: always use full-image (photo) view - image only, no map overlay
                if ($is_thumbnail) {
                    return $stored_url; // Thumbnails are fine for search pages (static images)
                }
                // If it's an embed, regenerate with full-image/photo style
                if ($is_embed && !empty($image_key)) {
                    return self::get_legacy_embed_url($image_key, false, 'photo');
                }
                return $stored_url;
                
            case 'city-page':
                // City pages: always use split view (convert thumbnails to embeds if possible)
                if ($is_embed && !empty($image_key)) {
                    // Already an embed, regenerate with split view
                    $is_pano = (strpos($stored_url, 'style=classic') !== false && 
                               strpos($stored_url, 'style=photo') === false);
                    $split_url = self::get_legacy_embed_url($image_key, $is_pano, 'split');
                    // Verify the URL was generated correctly
                    if (strpos($split_url, 'style=split') !== false) {
                        return $split_url;
                    }
                    // Fallback: if split didn't work, try classic (should always work)
                    return self::get_legacy_embed_url($image_key, $is_pano, 'classic');
                } elseif ($is_thumbnail) {
                    // Thumbnail - use the image key cached for the business location
                    if (empty($image_key)) {
                        $image_key = self::image_key_for_business($business);
                    }
                    
                    // If we now have image_key, convert to split view embed
                    if (!empty($image_key)) {
                        // Default to non-pano for thumbnails (we can't tell from thumbnail URL)
                        $split_url = self::get_legacy_embed_url($image_key, false, 'split');
                        // Verify the URL was generated correctly
                        if (strpos($split_url, 'style=split') !== false) {
                            return $split_url;
                        }
                        // Fallback: if split didn't work, try classic
                        return self::get_legacy_embed_url($image_key, false, 'classic');
                    }
                    // If we can't get image_key, return thumbnail as-is (better than nothing)
                    return $stored_url;
                }
                return $stored_url;
                
            case 'single-listing':
            default:
                // Single listing pages: use dashboard settings for view mode
                $view_mode = get_option('turnkeydir_mapillary_view_mode', 'classic');
                
                // If we have an embed URL with image_key, regenerate with current view mode
                if ($is_embed && !empty($image_key)) {
                    return self::get_legacy_embed_url($image_key, false, $view_mode);
                }
                
                // If we have a thumbnail, try to convert to embed with user's preferred view mode
                if ($is_thumbnail) {
                    $image_key = self::image_key_for_business($business, true);
                    if (!empty($image_key)) {
                        return self::get_legacy_embed_url($image_key, false, $view_mode);
                    }
                }
                
                // Return original URL if we can't convert
                return $stored_url;
        }
    }
    
    
    /**
     * Get featured image for business listing with caching
     * Optimized for search/niche pages with multiple businesses
     * PERFORMANCE OPTIMIZED: Extends cache and stores results permanently
     * 
     * @param object $business Business data object with latitude/longitude
     * @param int $cache_hours Cache duration in hours (default: 720 = 30 days)
     * @param bool $update_database Whether to permanently store the result in the database (default: true)
     * @param string $context Page context: 'single-listing' (uses settings), 'city-page' (force split), 'search-page' (force thumbnail)
     * @return array Array with 'url', 'is_mapillary', 'is_embed', and 'image_id' keys
     */
    public static function get_business_featured_image($business, $cache_hours = 720, $update_database = true, $context = 'single-listing') {
        $result = array(
            'url' => '',
            'is_mapillary' => false,
            'is_embed' => false,
            'image_id' => ''
        );
        
        if (!$business || !is_object($business)) {
            return $result;
        }
        
        // Check if business already has stored Mapillary image
        $stored_url = !empty($business->mapillary_image_url) ? trim($business->mapillary_image_url) : '';
        $is_mapillary_stored = !empty($stored_url) && (
            strpos($stored_url, 'mapillary.com') !== false ||
            strpos($stored_url, 'scontent') !== false ||
            strpos($stored_url, 'fbcdn.net') !== false ||
            strpos($stored_url, 'lookaside') !== false
        );
        
        if ($is_mapillary_stored) {
            $is_embed_url = (strpos($stored_url, 'mapillary.com/embed') !== false);
            $is_cdn_thumbnail = (
                strpos($stored_url, 'fbcdn.net') !== false || 
                strpos($stored_url, 'scontent') !== false ||
                strpos($stored_url, 'lookaside') !== false
            );
            
            // If it's an embed URL, regenerate it with context-appropriate view mode
            if ($is_embed_url && preg_match('/image_key=([^&]+)/', $stored_url, $matches)) {
                $image_key = $matches[1];
                
                $new_url = self::get_mapillary_url_with_view_mode($stored_url, $context);
                
                if (!empty($new_url) && $new_url !== $stored_url) {
                    $result['url'] = $new_url;
                    $result['is_mapillary'] = true;
                    $result['is_embed'] = (strpos($new_url, 'mapillary.com/embed') !== false);
                    $result['image_id'] = $image_key;
                    
                    if ($context === 'single-listing' && $update_database && isset($business->id)) {
                        self::update_business_mapillary_url($business->id, $new_url);
                    }
                    
                    return $result;
                }
            }
            
            // For CDN thumbnails, use stored URL directly (it's a direct image URL)
            $result['url'] = $stored_url;
            $result['is_mapillary'] = true;
            $result['is_embed'] = $is_embed_url;
            
            if (preg_match('/image_key=([^&]+)/', $stored_url, $matches)) {
                $result['image_id'] = $matches[1];
            }
            
            return $result;
        }
        
        // Check if we have usable coordinates and Mapillary is enabled.
        // Reject missing/non-numeric coords AND the (0,0) "not geocoded"
        // sentinel. We test the numeric value (not empty()) on purpose: $wpdb
        // returns coordinates as strings, and empty("0.00000000") is FALSE, so
        // an ungeocoded listing coming from a DB query (e.g. the Mapillary
        // batch processor) would otherwise slip through and fire a doomed API
        // lookup for (0,0). A real business is never at exactly lat/lng 0.
        if (!isset($business->latitude) || !isset($business->longitude) ||
            !is_numeric($business->latitude) || !is_numeric($business->longitude) ||
            (float) $business->latitude === 0.0 || (float) $business->longitude === 0.0) {
            // Fallback to existing photo if available
            if (!empty($business->photo)) {
                $result['url'] = $business->photo;
            }
            return $result;
        }
        
        $mapillary_enabled = get_option('turnkeydir_mapillary_enable', false);
        $mapillary_client_token = turnkeydir_get_secret('turnkeydir_mapillary_client_token', '');
        
        if (!$mapillary_enabled || empty($mapillary_client_token)) {
            // Fallback to existing photo if available
            if (!empty($business->photo)) {
                $result['url'] = $business->photo;
            }
            return $result;
        }
        
        // Check cache first for performance - using extended cache
        $cache_key = 'turnkeydir_mapillary_biz_v2_' . md5($business->id . '_' . $business->latitude . '_' . $business->longitude);
        $cached_data = get_transient($cache_key);
        
        if ($cached_data !== false && is_array($cached_data)) {
            return $cached_data;
        }
        
        // Fetch from Mapillary API
        $image_data = self::find_closest_image_key(
            floatval($business->latitude), 
            floatval($business->longitude), 
            $mapillary_client_token
        );
        
        if ($image_data && isset($image_data['id'])) {
            $result['image_id'] = $image_data['id'];
            $is_pano = !empty($image_data['is_pano']);

            // ALWAYS prefer thumbnail over iframe for faster loading (the
            // search usually returns it already).
            $thumbnail_url = !empty($image_data['thumb_1024_url']) ? $image_data['thumb_1024_url'] : self::get_image_thumbnail_url($image_data['id'], 1024);

            if (!empty($thumbnail_url)) {
                $result['url'] = $thumbnail_url;
                $result['is_mapillary'] = true;
                $result['is_embed'] = false;

                // Store it with the image ID; the link is renewed in the
                // background before it expires.
                if ($update_database && isset($business->id)) {
                    self::update_business_mapillary_url($business->id, $thumbnail_url, $image_data['id']);
                }
            } else {
                // Only use embed URL as last resort (slower loading)
                $embed_url = self::get_image_embed_url($image_data['id'], $is_pano);
                if (!empty($embed_url)) {
                    $result['url'] = $embed_url;
                    $result['is_mapillary'] = true;
                    $result['is_embed'] = true;

                    // Store embed URL if no thumbnail available
                    if ($update_database && isset($business->id)) {
                        self::update_business_mapillary_url($business->id, $embed_url, $image_data['id']);
                    }
                }
            }
        }
        
        // If no Mapillary image found, fallback to existing photo
        if (empty($result['url']) && !empty($business->photo)) {
            $result['url'] = $business->photo;
        }
        
        // Cache the result (7 days max since CDN thumbnail URLs have expiring signatures)
        $max_cache = 7 * 24; // 7 days in hours
        $effective_hours = min($cache_hours, $max_cache);
        $cache_duration = $effective_hours * HOUR_IN_SECONDS;
        set_transient($cache_key, $result, $cache_duration);

        return $result;
    }

    /**
     * Update business Mapillary URL in database
     * This stores the URL permanently to avoid repeated API calls
     *
     * @param int         $business_id   Business ID
     * @param string      $mapillary_url Mapillary URL to store
     * @param string|null $image_key     Mapillary image ID (null = leave as is)
     * @return bool Success status
     */
    private static function update_business_mapillary_url($business_id, $mapillary_url, $image_key = null) {
        global $wpdb;
        $table_name = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;

        $data = array('mapillary_image_url' => $mapillary_url);
        if (null !== $image_key && self::has_key_column()) {
            $key                         = self::clean_image_key($image_key);
            $data['mapillary_image_key'] = '' !== $key ? $key : null;
        }

        $updated = $wpdb->update(
            $table_name,
            $data,
            array('id' => $business_id),
            null,
            array('%d')
        );

        if ($updated !== false) {
            // The listing's stored image tier (the caller purges pages).
            TURNKEYDIR_Listing_Image::touch(array((int) $business_id), false);
            turnkeydir_debug_log("[Mapillary] Permanently stored Mapillary URL for business ID", $business_id);
            return true;
        }
        
        return false;
    }

    /**
     * Whether the last lookup got a definite "no imagery near here" answer
     * (as opposed to an API error worth retrying later).
     *
     * @return bool
     */
    public static function last_lookup_was_no_coverage() {
        return 'no_coverage' === self::$last_lookup;
    }

    /**
     * Whether this request may call the Mapillary API and wait for it.
     *
     * Visitor requests (front end, front-end AJAX) never do: a slow or
     * rate-limited API used to stall directory pages for many seconds per
     * business (5 s timeouts plus sleep() between retries). They use cached
     * results and queue a background lookup instead.
     *
     * @return bool
     */
    private static function remote_allowed() {
        return (is_admin() && !wp_doing_ajax()) || wp_doing_cron() || (defined('WP_CLI') && WP_CLI);
    }

    /**
     * Mapillary image key for a business (null when unknown or there is no
     * coverage).
     *
     * The ID stored with the listing comes first. Without one, results of
     * earlier coordinate lookups are used (cached 30 days when found, a day
     * when there is no imagery nearby, 10 minutes after an API error).
     * Visitor requests never call the API: the background renewal job
     * (refresh_stored_images()) gives every stored photo its ID, and on
     * sites without the ID column the lookup is queued for the background
     * worker, which purges the page once the image is found.
     *
     * @param object|null $business Listing with id/latitude/longitude.
     * @param bool        $quick    Unused (kept for compatibility).
     * @return string|null
     */
    private static function image_key_for_business($business, $quick = false) {
        unset($quick);
        $stored = self::stored_image_key($business);
        if ('' !== $stored) {
            return $stored;
        }
        if (!$business || !isset($business->latitude, $business->longitude)
            || !is_numeric($business->latitude) || !is_numeric($business->longitude)
            || 0.0 === (float) $business->latitude || 0.0 === (float) $business->longitude) {
            return null;
        }
        $lat = (float) $business->latitude;
        $lng = (float) $business->longitude;
        $id  = isset($business->id) ? (int) $business->id : 0;

        // Written by get_business_featured_image() when the image was fetched.
        $featured = get_transient('turnkeydir_mapillary_biz_v2_' . md5($id . '_' . $business->latitude . '_' . $business->longitude));
        if (is_array($featured) && !empty($featured['image_id'])) {
            return (string) $featured['image_id'];
        }

        $cache_key = 'turnkeydir_mapillary_key_' . md5(round($lat, 6) . ',' . round($lng, 6));
        $cached    = get_transient($cache_key);
        if (false !== $cached) {
            return '' !== $cached ? (string) $cached : null;
        }

        $client_token = self::token();
        if ('' === $client_token) {
            return null;
        }

        if (!self::remote_allowed()) {
            // The renewal job attaches IDs to stored photos; only sites
            // without the ID column need a per-page background lookup.
            if (!self::has_key_column()) {
                self::queue_warm('business', array('latitude' => $lat, 'longitude' => $lng));
            }
            return null;
        }

        $image_data = self::find_closest_image_key($lat, $lng, $client_token);
        $image_key  = ($image_data && isset($image_data['id'])) ? (string) $image_data['id'] : '';
        if ('' === $image_key && 'error' === self::$last_lookup) {
            if (!self::$in_worker) {
                set_transient($cache_key, '', 10 * MINUTE_IN_SECONDS);
            }
            return null; // The worker re-queues failed lookups itself.
        }
        // Found: 30 days. No imagery nearby: a day.
        set_transient($cache_key, $image_key, '' !== $image_key ? 30 * DAY_IN_SECONDS : DAY_IN_SECONDS);
        return '' !== $image_key ? $image_key : null;
    }

    /**
     * Remember a lookup to run in the background (saved once per request),
     * together with the page that needed it.
     *
     * @param string $type 'thumb' or 'business'.
     * @param array  $args Lookup arguments.
     */
    private static function queue_warm($type, $args) {
        if ('' === self::token()) {
            return;
        }
        if (empty(self::$pending_warm)) {
            add_action('shutdown', array(__CLASS__, 'save_warm_queue'));
        }
        $page = '';
        if (!is_admin() && !wp_doing_ajax() && !wp_doing_cron() && isset($_SERVER['REQUEST_URI'])) {
            $page = esc_url_raw(home_url(wp_unslash($_SERVER['REQUEST_URI']))); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by esc_url_raw().
        }
        self::$pending_warm[md5($type . wp_json_encode($args))] = array(
            'type'     => $type,
            'args'     => $args,
            'pages'    => $page ? array($page) : array(),
            'attempts' => 0,
        );
    }

    /**
     * Merge this request's lookups into the background queue (bounded) and
     * make sure the worker is scheduled.
     */
    public static function save_warm_queue() {
        if (empty(self::$pending_warm)) {
            return;
        }
        $queue   = get_option(self::WARM_QUEUE, array());
        $queue   = is_array($queue) ? $queue : array();
        $changed = false;
        foreach (self::$pending_warm as $key => $item) {
            if (!isset($queue[$key]) || !is_array($queue[$key]) || !isset($queue[$key]['type'])) {
                if (count($queue) >= 200) {
                    continue;
                }
                $queue[$key] = $item;
                $changed     = true;
                continue;
            }
            $pages = array_slice(array_values(array_unique(array_merge($queue[$key]['pages'], $item['pages']))), 0, 5);
            if ($pages !== $queue[$key]['pages']) {
                $queue[$key]['pages'] = $pages;
                $changed              = true;
            }
        }
        self::$pending_warm = array();

        if ($changed) {
            update_option(self::WARM_QUEUE, $queue, false);
        }
        if (!wp_next_scheduled(self::WARM_HOOK)) {
            wp_schedule_single_event(time() + 60, self::WARM_HOOK);
        }
    }

    /**
     * Background worker (WP-Cron): run up to 20 queued lookups, reschedule
     * while more remain. When a street-view image is found, the pages that
     * asked for it are purged from page caches so they show it; lookups that
     * hit an API error are retried up to three times.
     */
    public static function process_warm_queue() {
        $queue = get_option(self::WARM_QUEUE, array());
        if (empty($queue) || !is_array($queue)) {
            delete_option(self::WARM_QUEUE);
            return;
        }

        $batch = array_slice($queue, 0, 20, true);
        $rest  = array_slice($queue, 20, null, true);

        $retry = array();
        $purge = array();
        if ('' !== self::token()) {
            self::$in_worker = true;
            foreach ($batch as $key => $item) {
                if (!is_array($item) || !isset($item['type'], $item['args'])) {
                    continue; // Entry from an older version.
                }
                $args = $item['args'];
                if ('thumb' === $item['type'] && !empty($args['key'])) {
                    // Pages that showed no preview get rebuilt with the photo.
                    if ('' !== self::get_image_thumbnail_url($args['key'], isset($args['width']) ? (int) $args['width'] : 1024)) {
                        $purge = array_merge($purge, (array) $item['pages']);
                    }
                } elseif ('business' === $item['type'] && isset($args['latitude'], $args['longitude'])) {
                    self::$last_lookup = '';
                    $found = self::image_key_for_business((object) array('id' => 0, 'latitude' => $args['latitude'], 'longitude' => $args['longitude']));
                    if (null !== $found) {
                        // Fetch the preview first, so the rebuilt page has it.
                        self::get_image_thumbnail_url($found, 1024);
                        $purge = array_merge($purge, (array) $item['pages']);
                    } elseif ('error' === self::$last_lookup && (int) $item['attempts'] < 3) {
                        $item['attempts'] = (int) $item['attempts'] + 1;
                        $retry[$key]      = $item;
                    }
                }
            }
            self::$in_worker = false;
        }

        $remaining = $rest + $retry;
        if ($remaining) {
            update_option(self::WARM_QUEUE, $remaining, false);
            wp_schedule_single_event(time() + ($rest ? 60 : 5 * MINUTE_IN_SECONDS), self::WARM_HOOK);
        } else {
            delete_option(self::WARM_QUEUE);
        }

        $purge = array_values(array_unique(array_filter($purge)));
        if ($purge && class_exists('TURNKEYDIR_Cache')) {
            TURNKEYDIR_Cache::queue_purge($purge);
        }
    }

    /*
     * ─── Automatic renewal of stored street-view photo links ────────────
     */

    /**
     * Make sure the hourly renewal job is scheduled; with $soon, also run it
     * in about 30 seconds.
     *
     * @param bool $soon Run soon.
     */
    public static function schedule_refresh($soon = false) {
        if (!wp_next_scheduled(self::REFRESH_HOOK)) {
            wp_schedule_event(time() + ($soon ? 60 : HOUR_IN_SECONDS), 'hourly', self::REFRESH_HOOK);
            // (Re)scheduled now: the "WP-Cron doesn't run" check counts from here.
            $state                 = self::refresh_state();
            $state['scheduled_at'] = time();
            self::save_refresh_state($state);
        }
        if ($soon && !wp_next_scheduled(self::REFRESH_MORE_HOOK)) {
            wp_schedule_single_event(time() + 30, self::REFRESH_MORE_HOOK);
        }
    }

    /**
     * Renewal job state.
     *
     * @return array
     */
    public static function refresh_state() {
        $state = get_option(self::REFRESH_STATE, array());
        return array_merge(
            array(
                'at'             => 0,  // Last run (any trigger).
                'cron_at'        => 0,  // Last run started by WP-Cron.
                'hb_at'          => 0,  // Last run started from the admin heartbeat.
                'scheduled_at'   => 0,  // When the hourly event was last (re)scheduled.
                'status'         => '', // ok | no_token | auth_error | paused.
                'renew_cursor'   => 0,  // Last listing ID handled in the renewal pass.
                'cursor'         => 0,  // Same, for the search pass.
                'zero_cursor'    => 0,  // Same, for the "no coverage" re-check.
                'zero_next'      => 0,  // When the next "no coverage" re-check pass may start.
                'renewed'        => 0,  // Links renewed in the last run.
                'total_renewed'  => 0,
                'pending_purge'  => 0,  // Listings whose visible photo changed since the last page-cache purge.
                'pending_since'  => 0,  // When the first of those was noted.
                'purge_all'      => 0,  // A listing gained or lost its photo: its cards on other pages changed too.
                'purge_urls'     => array(),
                'last_purge'     => 0,
                'bulk_off_until' => 0,  // The multiple-photos request failed: one request per photo until then.
                'failed_ids'     => array(), // Listing ID => retry time, for listings whose lookup keeps failing.
            ),
            is_array($state) ? $state : array()
        );
    }

    /**
     * @param array $state State.
     */
    private static function save_refresh_state($state) {
        update_option(self::REFRESH_STATE, $state, false);
    }

    /**
     * WP-Cron entry point (hourly, plus follow-up runs while work remains).
     *
     * Starts with a short catch-up of the listings' stored image tiers
     * (TURNKEYDIR_Listing_Image::sweep(): rows added by older add-ons,
     * photo links that expired since), within the run's 20 seconds. The
     * hourly run also starts a new check of every listing's tier; follow-up
     * runs only carry on with one that is under way.
     */
    public static function cron_refresh() {
        $started          = microtime(true);
        $state            = self::refresh_state();
        $state['cron_at'] = time();
        self::save_refresh_state($state);
        if (class_exists('TURNKEYDIR_Listing_Image')) {
            TURNKEYDIR_Listing_Image::sweep(3, true, doing_action(self::REFRESH_HOOK));
        }
        self::refresh_stored_images(max(3, 20 - (int) ceil(microtime(true) - $started)));
    }

    /**
     * Fallback for sites where WP-Cron does not run: while an administrator
     * has wp-admin open, every heartbeat (heartbeat_send runs on each one)
     * runs a short renewal slice, at most once a minute. While a fast
     * street-view search runs and has stalled (blocked loopback requests,
     * no WP-Cron), the heartbeat works on it for 5 seconds instead.
     *
     * @param array $response Heartbeat response.
     * @return array
     */
    public static function heartbeat_refresh($response) {
        if (!current_user_can('manage_options') || '' === self::token()) {
            return $response;
        }
        $fast = self::fast_load();
        if ('running' === $fast['status']) {
            if (time() - (int) $fast['last_tick'] > self::FAST_STALL_POLL && self::fast_slice(self::FAST_HEARTBEAT_SLICE)) {
                self::fast_continue();
            }
            return $response;
        }
        $state = self::refresh_state();
        $now   = time();
        if (self::cron_stalled($state, 2 * DAY_IN_SECONDS) && (int) $state['hb_at'] < $now - MINUTE_IN_SECONDS) {
            $state['hb_at'] = $now;
            self::save_refresh_state($state);
            self::refresh_stored_images(3);
        }
        return $response;
    }

    /**
     * Whether WP-Cron has not run the renewal job for $age seconds.
     *
     * @param array $state State.
     * @param int   $age   Seconds.
     * @return bool
     */
    private static function cron_stalled($state, $age) {
        $since = max((int) $state['cron_at'], (int) $state['scheduled_at']);
        return $since > 0 && $since < time() - $age;
    }

    /**
     * Whether the Settings > Mapillary "Refresh Images" run is in progress
     * (it uses 'err'/'err2' markers of its own).
     *
     * @return bool
     */
    private static function admin_refresh_running() {
        $queue = get_option('turnkeydir_mapillary_queue', array());
        return is_array($queue) && isset($queue['status']) && 'running' === $queue['status']
            && (int) (isset($queue['updated']) ? $queue['updated'] : 0) > time() - 10 * MINUTE_IN_SECONDS;
    }

    /**
     * Renew stored street-view photo links before they expire.
     *
     * Each run works for at most $budget seconds, in three passes. Each
     * pass walks the listings in ID order from where the previous run
     * stopped, so a listing that keeps failing never blocks the others:
     *  1. Renewals: photos whose image ID is known and whose link expires
     *     within REFRESH_AHEAD (+0-6 days by listing ID, so renewals spread
     *     out) get a fresh link - 50 per request. This pass goes first, so a
     *     long search backlog (bulk import, the 3.1.4 upgrade) never holds
     *     renewals back.
     *  2. Searches: listings never checked (new or imported), 'err'/'err2'
     *     left by a stopped "Refresh Images" run, photos stored without their
     *     ID and photos removed from Mapillary.
     *  3. Listings marked "no coverage" are searched again every 90 days.
     * After repairs, page caches are purged once (the listing URLs, or the
     * whole cache when photos appeared or disappeared, since cards on other
     * pages change too); routine renewals need no purge because the
     * replaced link stays valid longer than pages are cached.
     *
     * @param int $budget Seconds.
     */
    public static function refresh_stored_images($budget = 20) {
        $state = self::refresh_state();
        $token = self::token();
        if ('' === $token) {
            if ('no_token' !== $state['status']) {
                $state['status'] = 'no_token';
                self::save_refresh_state($state);
            }
            return;
        }
        // A "Look up now" in Edit Listing waiting for the lock goes first.
        if (get_transient(self::REFRESH_PAUSE) || self::admin_refresh_running() || self::lookup_waiting(true)) {
            return;
        }
        if (!self::take_lock(5 * MINUTE_IN_SECONDS)) {
            return;
        }

        $previous_worker = self::$in_worker;
        self::$in_worker = true;
        try {
            self::run_refresh($token, max(3, (int) $budget));
        } finally {
            self::$in_worker = $previous_worker;
            delete_option(self::REFRESH_LOCK);
        }
        // A fast search's next slice found the lock taken and stopped:
        // carry it on.
        self::fast_continue();
    }

    /**
     * SQL: the oe= expiry of the stored link.
     *
     * @return string
     */
    private static function expiry_sql() {
        return "CAST(CONV(SUBSTRING_INDEX(SUBSTRING_INDEX(mapillary_image_url, 'oe=', -1), '&', 1), 16, 10) AS UNSIGNED)";
    }

    /**
     * SQL: links due for renewal (expiring within REFRESH_AHEAD + 0-6 days).
     *
     * @param int $now Unix time.
     * @return string
     */
    private static function expiring_sql($now) {
        return "(mapillary_image_url LIKE '%fbcdn.net%oe=%' AND " . self::expiry_sql() . ' < ' . ((int) $now + self::REFRESH_AHEAD) . ' + (id % 7) * 86400)';
    }

    /**
     * SQL: coordinates usable for a search.
     *
     * @return string
     */
    private static function coords_sql() {
        return '(latitude IS NOT NULL AND longitude IS NOT NULL AND latitude != 0 AND longitude != 0)';
    }

    /**
     * SQL: leave out listings whose lookup failed recently until their
     * retry time (see record_result()).
     *
     * @param array $state State.
     * @return string
     */
    private static function retry_later_sql($state) {
        $now = time();
        $ids = array();
        foreach ((array) $state['failed_ids'] as $id => $until) {
            if ((int) $until > $now) {
                $ids[] = (int) $id;
            }
        }
        return $ids ? ' AND id NOT IN (' . implode(',', $ids) . ')' : '';
    }

    /**
     * SQL: pass 1 - photos with a known ID whose link is due for renewal.
     *
     * @param int $now Unix time.
     * @return string
     */
    private static function renew_due_sql($now) {
        if (!self::has_key_column()) {
            return '0';
        }
        return "(mapillary_image_key IS NOT NULL AND mapillary_image_key != '' AND " . self::expiring_sql($now) . ')';
    }

    /**
     * SQL: pass 2 - listings that need a search.
     *
     * @param int $now Unix time.
     * @return string
     */
    private static function search_due_sql($now) {
        // Without the ID column every renewal is a search at the listing's location.
        $signed = self::has_key_column()
            ? "(mapillary_image_url LIKE '%fbcdn.net%' AND (mapillary_image_key IS NULL OR mapillary_image_key = ''))"
            : self::expiring_sql($now);
        return '(' . self::coords_sql() . " AND (mapillary_image_url IS NULL OR mapillary_image_url IN ('', 'err', 'err2') OR {$signed}))";
    }

    /**
     * Columns the renewal passes read.
     *
     * @return string
     */
    private static function refresh_columns() {
        return 'id, slug, latitude, longitude, mapillary_image_url' . (self::has_key_column() ? ', mapillary_image_key' : '');
    }

    /**
     * One renewal run (see refresh_stored_images()).
     *
     * @param string $token  Client token.
     * @param int    $budget Seconds.
     */
    private static function run_refresh($token, $budget) {
        global $wpdb;
        $table    = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $now      = time();
        $deadline = microtime(true) + $budget;
        $state    = self::refresh_state();
        $timeout  = max(2, min(6, $budget));
        $run      = array(
            'handled'   => 0,
            'renewed'   => 0,
            'errors'    => 0,     // Consecutive failures.
            'api_ok'    => false, // Mapillary accepted the token at least once.
            'paused'    => false,
            'auth'      => false,
            'pause_for' => 0,
        );

        $more = self::refresh_pass($state, 'renew_cursor', self::renew_due_sql($now), $token, $timeout, $deadline, $run, true);
        // While the fast street-view search runs, it does the searches.
        if (!$run['paused'] && !self::fast_running()) {
            $more = self::refresh_pass($state, 'cursor', self::search_due_sql($now), $token, $timeout, $deadline, $run, false) || $more;
        }

        // Listings marked "no coverage" are searched again now and then:
        // coverage grows, and older versions also wrote '0' after API errors.
        if (0 === (int) $state['zero_next']) {
            // First re-check a week from now: listings the search pass marks
            // '0' today needn't be searched again straight away.
            $state['zero_next'] = $now + WEEK_IN_SECONDS;
        }
        if (!$run['paused'] && !$more && $now >= (int) $state['zero_next'] && microtime(true) < $deadline - 2) {
            $columns     = self::refresh_columns();
            $zero_cursor = max(0, (int) $state['zero_cursor']);
            $zero_rows   = $wpdb->get_results(
                "SELECT {$columns} FROM {$table}
                  WHERE id > {$zero_cursor} AND mapillary_image_url = '0' AND " . self::coords_sql() . self::retry_later_sql($state) . '
                  ORDER BY id ASC LIMIT 25'
            );
            $zero_rows = is_array($zero_rows) ? $zero_rows : array();
            $complete  = true;
            foreach ($zero_rows as $row) {
                if (microtime(true) > $deadline || self::lookup_waiting()) {
                    $complete = false;
                    break;
                }
                $before  = self::visible_photo($row);
                $pending = (int) $state['pending_purge'];
                $result  = self::refresh_one($row, $token, $timeout);
                if ('auth' !== $result && 'rate' !== $result) {
                    // A listing whose search keeps failing must not block the
                    // others; it is looked at again in the next pass.
                    $zero_cursor = (int) $row->id;
                }
                if (!self::record_result($state, $run, $row, $before, $result) || 'rate' === $result) {
                    $complete = false; // Resume here next time.
                    break;
                }
                if ((int) $state['pending_purge'] !== $pending) {
                    // A photo found: keep its purge if the host stops this
                    // request before the run ends (as in refresh_pass()).
                    $state['zero_cursor'] = $zero_cursor;
                    self::save_refresh_state($state);
                }
            }
            if ($complete && count($zero_rows) < 25) {
                $state['zero_cursor'] = 0;
                $state['zero_next']   = $now + self::NO_COVERAGE_RECHECK;
            } else {
                $state['zero_cursor'] = $zero_cursor;
            }
        }

        $state['at']            = $now;
        $state['renewed']       = $run['renewed'];
        $state['total_renewed'] = (int) $state['total_renewed'] + $run['renewed'];
        if ($run['auth']) {
            $state['status'] = 'auth_error';
        } elseif ($run['paused']) {
            $state['status'] = 'paused';
        } elseif ($run['api_ok'] || in_array($state['status'], array('', 'no_token', 'paused'), true)
            || ('auth_error' === $state['status'] && self::token_works($token, $timeout))) {
            $state['status'] = 'ok';
        }

        // Purge page caches once after repairs: when the work is done (or the
        // job stops on a token error), or at least daily during a long backlog.
        if ((int) $state['pending_purge'] > 0
            && ((!$run['paused'] && !$more) || $run['auth'] || (int) $state['pending_since'] < $now - DAY_IN_SECONDS)) {
            if (class_exists('TURNKEYDIR_Cache')) {
                TURNKEYDIR_Cache::flush();
                $urls = (array) $state['purge_urls'];
                $all  = !empty($state['purge_all']) || (int) $state['pending_purge'] > 20 || count($urls) !== (int) $state['pending_purge'];
                TURNKEYDIR_Cache::queue_purge($all ? array() : $urls);
            }
            $state['pending_purge'] = 0;
            $state['pending_since'] = 0;
            $state['purge_all']     = 0;
            $state['purge_urls']    = array();
            $state['last_purge']    = $now;
        }
        self::save_refresh_state($state);

        if ($run['paused'] && $run['pause_for'] > 0) {
            // Carry on when the pause ends instead of waiting for the hourly run.
            wp_clear_scheduled_hook(self::REFRESH_MORE_HOOK);
            wp_schedule_single_event(time() + $run['pause_for'] + 30, self::REFRESH_MORE_HOOK);
        } elseif ($more && !$run['paused'] && !wp_next_scheduled(self::REFRESH_MORE_HOOK)) {
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::REFRESH_MORE_HOOK);
        }
    }

    /**
     * Work through the listings matching $where in ID order, from the
     * cursor saved in $state[$cursor_key], wrapping round once to where it
     * started, until done or out of time.
     *
     * @param array  $state      State (by reference).
     * @param string $cursor_key State key of this pass's cursor.
     * @param string $where      SQL condition.
     * @param string $token      Client token.
     * @param int    $timeout    Seconds per request.
     * @param float  $deadline   microtime() deadline.
     * @param array  $run        Run counters (by reference).
     * @param bool   $bulk       Fetch the links of known photos 50 at a time.
     * @return bool Whether work remains.
     */
    private static function refresh_pass(&$state, $cursor_key, $where, $token, $timeout, $deadline, &$run, $bulk) {
        global $wpdb;
        if ('0' === $where) {
            return false;
        }
        $table   = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $columns = self::refresh_columns();
        $limit   = (int) self::REFRESH_BATCH;
        $start   = max(0, (int) $state[$cursor_key]);
        $cursor  = $start;
        $upto    = 0; // After wrapping round: stop where this pass started.

        while (!$run['paused']) {
            if ($run['handled'] > 0 && (microtime(true) > $deadline || self::lookup_waiting())) {
                $state[$cursor_key] = $cursor;
                return true;
            }
            $bound = ($upto > 0 ? " AND id <= {$upto}" : '') . self::retry_later_sql($state);
            $rows  = $wpdb->get_results("SELECT {$columns} FROM {$table} WHERE id > {$cursor}{$bound} AND {$where} ORDER BY id ASC LIMIT {$limit}");
            $rows  = is_array($rows) ? $rows : array();

            $fresh = array();
            if ($bulk && $rows && (int) $state['bulk_off_until'] < time()) {
                $keys = array();
                foreach ($rows as $row) {
                    $key = self::stored_image_key($row);
                    if ('' !== $key && self::is_signed_cdn_url((string) $row->mapillary_image_url)) {
                        $keys[] = $key;
                    }
                }
                $answer = self::fetch_thumbs_bulk($keys, $token, $timeout);
                if ('ok' === $answer['status']) {
                    $fresh = $answer['urls'];
                    if ($fresh) {
                        $run['api_ok'] = true;
                    }
                } elseif ('auth' === $answer['status'] || 'rate' === $answer['status']) {
                    self::record_result($state, $run, null, '', $answer['status'], true);
                    $state[$cursor_key] = $cursor;
                    return true;
                } else {
                    // Fall back to one request per photo for a day.
                    $state['bulk_off_until'] = time() + DAY_IN_SECONDS;
                }
            }

            foreach ($rows as $row) {
                if ($run['handled'] > 0 && (microtime(true) > $deadline || self::lookup_waiting())) {
                    $state[$cursor_key] = $cursor;
                    return true;
                }
                $key     = self::stored_image_key($row);
                $before  = self::visible_photo($row);
                $pending = (int) $state['pending_purge'];
                $result  = self::refresh_one($row, $token, $timeout, '' !== $key && isset($fresh[$key]) ? $fresh[$key] : '');
                $cursor  = (int) $row->id;
                $run['handled']++;
                if (!self::record_result($state, $run, $row, $before, $result)) {
                    $state[$cursor_key] = $cursor;
                    return true;
                }
                if ((int) $state['pending_purge'] !== $pending) {
                    // This photo changed: keep the purge it needs (and the
                    // progress) even if the host stops this request before
                    // the run ends (the next row may wait seconds for
                    // Mapillary); the next run purges then.
                    $state[$cursor_key] = $cursor;
                    self::save_refresh_state($state);
                }
            }

            if (count($rows) < $limit) {
                if ($start > 0 && 0 === $upto) {
                    $upto   = $start;
                    $cursor = 0;
                    continue;
                }
                $state[$cursor_key] = 0; // Pass complete.
                return false;
            }
        }
        $state[$cursor_key] = $cursor;
        return true;
    }

    /**
     * Book one listing's outcome.
     *
     * @param array       $state  State (by reference).
     * @param array       $run    Run counters (by reference).
     * @param object|null $row    Listing row (null for a whole-batch failure).
     * @param string      $before visible_photo() before.
     * @param string      $result refresh_one() result.
     * @param bool        $batch  The failure covered a whole batch.
     * @return bool False when the run must stop (paused).
     */
    private static function record_result(&$state, &$run, $row, $before, $result, $batch = false) {
        if ('renewed' === $result || 'none' === $result || 'skipped' === $result) {
            $run['errors'] = 0;
            if (null !== $row) {
                unset($state['failed_ids'][(int) $row->id]);
            }
            if ('skipped' !== $result) {
                $run['api_ok'] = true;
            }
            if ('renewed' === $result) {
                $run['renewed']++;
            }
            $after = self::visible_photo($row);
            if ($before !== $after) {
                self::note_purge($state, $row, (0 === strpos($before, 'photo')) !== (0 === strpos($after, 'photo')));
            }
            return true;
        }
        if ('auth' === $result) {
            $run['auth']   = true;
            $run['paused'] = true;
            set_transient(self::REFRESH_PAUSE, 1, 6 * HOUR_IN_SECONDS);
            return false;
        }
        // A listing whose lookup failed before (bad coordinates, a request
        // Mapillary always rejects) is retried daily and never pauses the job;
        // a new failure counts towards the pause and is retried in an hour.
        if ('error' === $result && null !== $row && !$batch) {
            $id    = (int) $row->id;
            $known = isset($state['failed_ids'][$id]);
            $state['failed_ids'][$id] = time() + ($known ? DAY_IN_SECONDS : HOUR_IN_SECONDS);
            if (count($state['failed_ids']) > 200) {
                // Listings that still fail are re-stamped at least daily; older
                // entries belong to listings that are no longer due.
                $stale = time() - 2 * DAY_IN_SECONDS;
                foreach ($state['failed_ids'] as $failed_id => $until) {
                    if ((int) $until < $stale) {
                        unset($state['failed_ids'][$failed_id]);
                    }
                }
                if (count($state['failed_ids']) > 2000) {
                    $state['failed_ids'] = array_slice($state['failed_ids'], -2000, null, true);
                }
            }
            if ($known) {
                return true;
            }
        }
        // 'rate' or 'error': three in a row (or a rate limit on a whole batch) pause the job.
        $run['errors'] += $batch ? 3 : 1;
        if ($run['errors'] >= 3) {
            $run['paused']    = true;
            $run['pause_for'] = ('rate' === $result ? 30 : 15) * MINUTE_IN_SECONDS;
            set_transient(self::REFRESH_PAUSE, 1, $run['pause_for']);
            return false;
        }
        return true;
    }

    /**
     * Whether Mapillary accepts the token (one small request), to clear a
     * "token rejected" status when nothing else needed the API.
     *
     * @param string $token   Client token.
     * @param int    $timeout Seconds.
     * @return bool
     */
    private static function token_works($token, $timeout) {
        global $wpdb;
        $table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        if (self::has_key_column()) {
            $key = $wpdb->get_var("SELECT mapillary_image_key FROM {$table} WHERE mapillary_image_key IS NOT NULL AND mapillary_image_key != '' LIMIT 1");
            if ($key) {
                $answer = self::fetch_thumb($key, $token, $timeout);
                return in_array($answer['status'], array('ok', 'gone'), true);
            }
        }
        $row = $wpdb->get_row("SELECT latitude, longitude FROM {$table} WHERE " . self::coords_sql() . ' LIMIT 1');
        if ($row) {
            $found = self::lookup_image($row->latitude, $row->longitude, $token, $timeout);
            return in_array($found['status'], array('found', 'none'), true);
        }
        return false;
    }

    /**
     * What a listing row currently shows (photo link validity + viewer).
     *
     * @param object $row Listing row.
     * @return string
     */
    private static function visible_photo($row) {
        $shown = '' !== self::usable_url(isset($row->mapillary_image_url) ? $row->mapillary_image_url : '') ? 'photo' : 'none';
        return $shown . ('' !== self::stored_image_key($row) ? '+viewer' : '');
    }

    /**
     * Remember a listing whose page must be purged from page caches.
     *
     * @param array  $state    State (by reference).
     * @param object $row      Listing row.
     * @param bool   $presence The listing gained or lost its photo, so its
     *                         cards on directory pages changed too.
     */
    private static function note_purge(&$state, $row, $presence) {
        if ((int) $state['pending_purge'] <= 0) {
            $state['pending_since'] = time();
        }
        $state['pending_purge'] = (int) $state['pending_purge'] + 1;
        if ($presence) {
            $state['purge_all'] = 1;
        }
        if (!empty($row->slug) && count((array) $state['purge_urls']) < 20 && class_exists('TURNKEYDIR_Listing')) {
            $state['purge_urls'][] = TURNKEYDIR_Listing::get_listing_permalink($row);
        }
    }

    /**
     * Renew one listing's stored photo. Updates $row in place.
     *
     * @param object $row     Listing row (id, latitude, longitude, mapillary_image_url[, mapillary_image_key]).
     * @param string $token   Client token.
     * @param int    $timeout Seconds per request.
     * @param string $fresh   Fresh link for the stored photo ID, already fetched.
     * @return string renewed | none | skipped | auth | rate | error
     */
    private static function refresh_one($row, $token, $timeout, $fresh = '') {
        $old    = isset($row->mapillary_image_url) ? $row->mapillary_image_url : null;
        $key    = self::stored_image_key($row);
        $coords = isset($row->latitude, $row->longitude) && is_numeric($row->latitude) && is_numeric($row->longitude)
            && 0.0 !== (float) $row->latitude && 0.0 !== (float) $row->longitude;
        $url    = '';

        // Known photo: a fresh link for the same photo.
        if ('' !== $key && self::is_signed_cdn_url((string) $old)) {
            if ('' !== $fresh) {
                $url = $fresh;
            } else {
                $thumb = self::fetch_thumb($key, $token, $timeout);
                if ('ok' === $thumb['status']) {
                    $url = $thumb['url'];
                } elseif ('gone' === $thumb['status']) {
                    $key = ''; // Removed from Mapillary: look for another photo.
                } else {
                    return $thumb['status'];
                }
            }
        } else {
            $key = '';
        }

        if ('' === $url) {
            if (!$coords) {
                $url = '0';
            } else {
                $found = self::lookup_image($row->latitude, $row->longitude, $token, $timeout);
                if ('found' === $found['status']) {
                    $key = $found['id'];
                    $url = $found['thumb'];
                    if ('' === $url) {
                        $thumb = self::fetch_thumb($key, $token, $timeout);
                        if ('ok' === $thumb['status']) {
                            $url = $thumb['url'];
                        } elseif ('gone' !== $thumb['status']) {
                            return $thumb['status'];
                        }
                    }
                    if ('' === $url) {
                        $url = self::get_legacy_embed_url($key, $found['is_pano'], 'photo');
                    }
                } elseif ('none' === $found['status']) {
                    $url = '0';
                    $key = '';
                } else {
                    return $found['status'];
                }
            }
        }

        if (!self::write_refreshed((int) $row->id, $old, $url, $key)) {
            return 'skipped'; // Changed meanwhile (editor, Refresh Images) - theirs wins.
        }
        $row->mapillary_image_url = $url;
        if (self::has_key_column()) {
            $row->mapillary_image_key = '0' === $url ? null : $key;
        }
        return '0' === $url ? 'none' : 'renewed';
    }

    /**
     * Store a renewed photo unless the row changed since it was read.
     *
     * @param int         $id  Listing ID.
     * @param string|null $old Value read before the API calls.
     * @param string      $url New value.
     * @param string      $key Mapillary image ID ('' = none).
     * @return bool
     */
    private static function write_refreshed($id, $old, $url, $key) {
        global $wpdb;
        $table    = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $set      = $wpdb->prepare('mapillary_image_url = %s', $url);
        $keymatch = '';
        if (self::has_key_column()) {
            $key       = '0' === $url ? '' : self::clean_image_key($key);
            $set      .= '' !== $key ? $wpdb->prepare(', mapillary_image_key = %s', $key) : ', mapillary_image_key = NULL';
            $keymatch  = '' !== $key ? $wpdb->prepare(' AND mapillary_image_key = %s', $key) : ' AND mapillary_image_key IS NULL';
        }
        $where = null === $old ? 'mapillary_image_url IS NULL' : $wpdb->prepare('mapillary_image_url = %s', $old);
        $done  = $wpdb->query("UPDATE {$table} SET {$set} WHERE id = " . (int) $id . " AND {$where}");
        if (false === $done) {
            return false;
        }
        if (0 === (int) $done) {
            // MySQL counts only changed rows: the same answer as before (still
            // no street view nearby, the same photo link) changes nothing and
            // is no conflict. Only a row that changed meanwhile is one.
            $same = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE id = " . (int) $id . ' AND ' . $wpdb->prepare('mapillary_image_url = %s', $url) . $keymatch);
            if ($same <= 0) {
                return false;
            }
        }
        // The listing's stored image tier; the renewal run purges pages
        // once at its end (note_purge()).
        TURNKEYDIR_Listing_Image::touch(array((int) $id), false);
        return true;
    }

    /**
     * Settings changed (token saved, Mapillary switched on): forget an old
     * token error and renew soon. With a token, listings that were never
     * checked get the fast street-view search now, and a fast search that
     * stopped on the old token carries on.
     */
    public static function settings_changed() {
        delete_transient(self::REFRESH_PAUSE);
        delete_transient('turnkeydir_mapillary_signed_count');
        $state = self::refresh_state();
        if ('auth_error' === $state['status'] || 'no_token' === $state['status'] || 'paused' === $state['status']) {
            $state['status'] = '';
            self::save_refresh_state($state);
        }
        self::schedule_refresh(true);

        if ('' === self::token()) {
            return;
        }
        delete_option(self::FAST_NO_TOKEN_OPTION);
        $fast = self::fast_load();
        if ('paused' === $fast['status']) {
            // A search the owner paused waits for Resume; one paused for the
            // old token (or by Mapillary's limits) carries on now.
            if ('user' !== $fast['pause_reason']) {
                self::fast_resume_state($fast);
                self::fast_put($fast);
                self::fast_loopback_reset();
                self::schedule_fast_watchdog();
                self::fast_spawn($fast);
            }
            return;
        }
        self::start_fast_pass('settings', 'missing');
    }

    /**
     * Admin check (admin_init, throttled by the caller): keep the job
     * scheduled and kick WP-Cron when it has stalled; keep a fast search
     * going (deactivating the plugin removes its WP-Cron event).
     */
    public static function admin_check() {
        if ('' === self::token()) {
            return;
        }
        self::schedule_refresh();
        if (self::cron_stalled(self::refresh_state(), 2 * DAY_IN_SECONDS)) {
            spawn_cron();
        }

        $fast = self::fast_load();
        if ('queued' === $fast['status']) {
            self::start_queued_pass($fast);
        } elseif ('running' === $fast['status'] && time() - (int) $fast['last_tick'] > self::FAST_STALL_WATCHDOG) {
            self::schedule_fast_watchdog();
            self::fast_spawn($fast);
        } elseif ('paused' === $fast['status'] && (int) $fast['pause_until'] > 0) {
            if ((int) $fast['pause_until'] <= time()) {
                // The pause is over (sites where WP-Cron doesn't run).
                self::fast_resume_state($fast);
                self::fast_put($fast);
                self::fast_loopback_reset();
                self::fast_spawn($fast);
            }
            self::schedule_fast_watchdog((int) $fast['pause_until']);
        }
    }

    /*
     * ─── One listing ("Look up now") ─────────────────────────────────────
     */

    /**
     * Look for (or renew) one listing's street-view photo now, the way the
     * renewal job does (refresh_one() under its lock): a known photo gets a
     * fresh link, otherwise its location is searched. The result is stored
     * with its Mapillary image ID and the listing's image tier (touch());
     * when the photo shown changed, the listing's own, niche and city
     * pages are purged.
     *
     * Used by Edit Listing's "Look up now" and the per-listing WP-Cron task
     * of a new listing.
     *
     * @since 3.1.4
     * @param int $id   Listing ID.
     * @param int $wait Seconds to wait for the renewal job's lock (a running
     *                  search pass stops after its current round to make
     *                  way); 0 = don't wait.
     * @return array {
     *     @type string $result  renewed (photo found or renewed) | none (no
     *                           street view nearby) | skipped (the listing
     *                           changed meanwhile) | no_location | no_token |
     *                           busy | missing | updating (an older version's
     *                           image waits in the street-view column for the
     *                           one-time image update) | auth | rate | error.
     *     @type bool   $changed Whether the photo shown changed.
     * }
     */
    public static function refresh_listing($id, $wait = 0) {
        global $wpdb;
        $id  = (int) $id;
        $out = array('result' => 'error', 'changed' => false);
        if ($id <= 0) {
            $out['result'] = 'missing';
            return $out;
        }
        $token = self::token();
        if ('' === $token) {
            $out['result'] = 'no_token';
            return $out;
        }
        if (!self::wait_for_lock((int) $wait)) {
            $out['result'] = 'busy';
            self::fast_continue();
            return $out;
        }

        $table           = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $previous_worker = self::$in_worker;
        self::$in_worker = true;
        try {
            $row = $wpdb->get_row($wpdb->prepare('SELECT ' . self::refresh_columns() . " FROM {$table} WHERE id = %d", $id));
            if (!$row) {
                $out['result'] = 'missing';
            } elseif (!self::street_column_own($row)) {
                // An image of an older version still waits in the street-view
                // column for the one-time image update to move it.
                $out['result'] = 'updating';
            } elseif (!self::has_coords($row) && !self::renewable_link($row)) {
                // Nothing to search with: left as it is (not marked "no coverage").
                $out['result'] = 'no_location';
            } else {
                $before         = self::visible_photo($row);
                $out['result']  = self::refresh_one($row, $token, 5);
                $out['changed'] = $before !== self::visible_photo($row);
                if ('auth' === $out['result']) {
                    set_transient(self::REFRESH_PAUSE, 1, 6 * HOUR_IN_SECONDS);
                    $state           = self::refresh_state();
                    $state['status'] = 'auth_error';
                    self::save_refresh_state($state);
                } elseif (in_array($out['result'], array('renewed', 'none'), true)) {
                    self::token_accepted();
                }
            }
        } finally {
            self::$in_worker = $previous_worker;
            delete_option(self::REFRESH_LOCK);
            delete_option(self::LOOKUP_WAIT_OPTION);
        }

        if ($out['changed'] && class_exists('TURNKEYDIR_Listing_Image')) {
            TURNKEYDIR_Listing_Image::purge_listings(array($id));
        }
        // A fast search that made way carries on.
        self::fast_continue();
        return $out;
    }

    /**
     * What Edit Listing says about a listing's street-view photo.
     *
     * @since 3.1.4
     * @param object|array $row Listing row.
     * @return array {
     *     @type string $state      found | none | unchecked | no_location | not_configured.
     *     @type string $text       One plain sentence.
     *     @type bool   $can_lookup Whether "Look up now" can do anything.
     *     @type string $link       Settings page to switch Mapillary on ('' when not needed).
     * }
     */
    public static function listing_street_status($row) {
        $row    = is_object($row) ? $row : (object) (array) $row;
        $stored = isset($row->mapillary_image_url) ? trim((string) $row->mapillary_image_url) : '';
        $key    = self::stored_image_key($row);
        $coords = self::has_coords($row);
        $status = array('state' => 'unchecked', 'text' => '', 'can_lookup' => $coords, 'link' => '');

        if ('' === self::token()) {
            $status['state']      = 'not_configured';
            $status['text']       = get_option('turnkeydir_mapillary_enable', false) || '' === (string) turnkeydir_get_secret('turnkeydir_mapillary_client_token', '')
                ? __('Street view is off: there is no Mapillary token yet. Add one in Settings to find street-view photos.', 'turnkey-directories')
                : __('Street view is switched off in Settings.', 'turnkey-directories');
            $status['can_lookup'] = false;
            $status['link']       = admin_url('admin.php?page=turnkeydir-dashboard&tab=settings&subtab=integrations');
            return $status;
        }
        if (self::is_signed_cdn_url($stored) || ('' !== $key && false !== stripos($stored, 'mapillary.com'))) {
            $status['state']      = 'found';
            $status['text']       = !self::is_signed_cdn_url($stored) || '' !== self::usable_url($stored)
                ? __('Street-view photo found.', 'turnkey-directories')
                : __('Street-view photo found. Its link has run out and is renewed automatically.', 'turnkey-directories');
            $status['can_lookup'] = $coords || self::renewable_link($row);
            return $status;
        }
        if (!$coords) {
            $status['state'] = 'no_location';
            $status['text']  = __('This listing has no map location, so no street-view photo can be found. Set it in the Location section and save; the photo is then looked for automatically.', 'turnkey-directories');
            return $status;
        }
        if ('0' === $stored) {
            $status['state'] = 'none';
            $status['text']  = __('No street-view photo near this location. It is checked again every few months.', 'turnkey-directories');
            return $status;
        }
        $status['text'] = ('err' === $stored || 'err2' === $stored)
            ? __('Not checked yet. The last try failed; it is tried again automatically.', 'turnkey-directories')
            : __('Not checked yet. It is checked automatically in the background.', 'turnkey-directories');
        return $status;
    }

    /**
     * Whether a row has a location to search at.
     *
     * @param object $row Listing row.
     * @return bool
     */
    private static function has_coords($row) {
        return isset($row->latitude, $row->longitude) && is_numeric($row->latitude) && is_numeric($row->longitude)
            && 0.0 !== (float) $row->latitude && 0.0 !== (float) $row->longitude;
    }

    /**
     * Whether the street-view column holds the photo job's own value (empty,
     * a marker, a street-view photo or viewer link). Until the one-time
     * image update of 3.1.4 has moved them, older versions kept the
     * owner's uploads and other images there: those are never overwritten.
     *
     * @param object $row Listing row.
     * @return bool
     */
    private static function street_column_own($row) {
        return 'street' === TURNKEYDIR_Listing_Image::street_column_kind(isset($row->mapillary_image_url) ? $row->mapillary_image_url : '');
    }

    /**
     * Whether a row's photo link can be renewed without a location (a
     * signed link whose Mapillary image ID is known, see refresh_one()).
     *
     * @param object $row Listing row.
     * @return bool
     */
    private static function renewable_link($row) {
        return '' !== self::stored_image_key($row) && self::is_signed_cdn_url(isset($row->mapillary_image_url) ? (string) $row->mapillary_image_url : '');
    }

    /**
     * Take the renewal job's lock (REFRESH_LOCK). A lock older than $stale
     * seconds belongs to a request that died and is taken over. Straight
     * database writes, so requests waiting for it in a loop see it go.
     *
     * @param int $stale Seconds.
     * @return bool
     */
    private static function take_lock($stale) {
        global $wpdb;
        $now = time();
        $got = (int) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::REFRESH_LOCK, (string) $now));
        if (1 !== $got) {
            $since = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::REFRESH_LOCK));
            if (null === $since || (int) $since > $now - (int) $stale) {
                return false;
            }
            // Only one of two requests that found it stale takes it over.
            $got = (int) $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, self::REFRESH_LOCK, $since));
            if (1 !== $got) {
                return false;
            }
        }
        wp_cache_delete(self::REFRESH_LOCK, 'options');
        $notoptions = wp_cache_get('notoptions', 'options');
        if (is_array($notoptions) && isset($notoptions[self::REFRESH_LOCK])) {
            unset($notoptions[self::REFRESH_LOCK]);
            wp_cache_set('notoptions', $notoptions, 'options');
        }
        return true;
    }

    /**
     * Mark the lock as still in use (long fast-search slices).
     */
    private static function touch_lock() {
        global $wpdb;
        $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", (string) time(), self::REFRESH_LOCK));
        wp_cache_delete(self::REFRESH_LOCK, 'options');
    }

    /**
     * Take the lock for one listing, waiting up to $wait seconds. While it
     * waits, running searches stop after their current round
     * (lookup_waiting()).
     *
     * @param int $wait Seconds.
     * @return bool
     */
    private static function wait_for_lock($wait) {
        if (self::take_lock(5 * MINUTE_IN_SECONDS)) {
            return true;
        }
        if ($wait <= 0) {
            return false;
        }
        update_option(self::LOOKUP_WAIT_OPTION, time(), false);
        $until = microtime(true) + $wait;
        while (microtime(true) < $until) {
            usleep(250000);
            if (self::take_lock(5 * MINUTE_IN_SECONDS)) {
                return true;
            }
        }
        delete_option(self::LOOKUP_WAIT_OPTION);
        return false;
    }

    /**
     * Whether a "Look up now" waits for the lock (asked in the last 30
     * seconds). Reads the database at most once a second.
     *
     * @param bool $fresh Read now.
     * @return bool
     */
    private static function lookup_waiting($fresh = false) {
        $now = microtime(true);
        if ($fresh || $now - self::$wait_checked >= 1.0) {
            global $wpdb;
            $asked              = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOOKUP_WAIT_OPTION));
            self::$wait_seen    = null !== $asked && (int) $asked > time() - 30;
            self::$wait_checked = $now;
        }
        return self::$wait_seen;
    }

    /*
     * ─── Fast street-view search ("burst mode") ──────────────────────────
     *
     * After an import (or when the owner asks), the renewal job's search
     * pass runs at full speed instead of 20 seconds an hour. Each slice of
     * work takes the renewal job's lock, reads the listings due for a
     * search 50 at a time in ID order and keeps several requests in flight
     * at once (http_multi()): every listing takes the same steps as
     * lookup_image() (radius search, then the boxes), one request per
     * listing per round. Found photos without a thumbnail link get one bulk
     * request per batch. Results are written like the renewal job's
     * (compare-and-swap, then the image tier). The number of requests at a
     * time halves when Mapillary rate-limits or most of its answers are
     * slow (a listing whose own request fails or times out doesn't count)
     * and grows again after rounds without either; requests stay under an
     * own per-minute cap.
     *
     * The search keeps going by itself, with nobody logged in: after each
     * slice a loopback POST to admin-ajax.php (authenticated by the pass's
     * token, see fast_spawn()) runs the next one. Where PHP can end a
     * response early (PHP-FPM, LiteSpeed, as wp-cron.php does), the worker
     * answers before it works and the caller waits for that answer, so a
     * host that kills PHP when the caller hangs up (LiteSpeed) can't end the
     * chain; elsewhere a non-blocking request is sent. When every request
     * of a round failed, one radius search at a place that answered before
     * (fast_probe()) tells an outage from listings Mapillary can't answer
     * (a dense area, a refused request): those use a try each, and after
     * FAST_RETRIES are left to the hourly job, without slowing the search.
     * When Mapillary is down or keeps rate-limiting, the search backs off
     * (2, 4, 8, then 15 minutes) while it stays running and the listings
     * keep their tries: each slice waits under the renewal lock and hands
     * on to the next, so the chain never breaks and extra callers stop at
     * the lock. After an hour of failures it pauses for 30 minutes and the
     * watchdog carries it on. When loopbacks are blocked,
     * a WP-Cron watchdog (every minute), the Settings status polls and the
     * dashboard heartbeat take over. Caches are purged every 10 minutes
     * while new photos turn up and once at the end.
     *
     * Modes: missing (listings never checked, failed checks, photos stored
     * without their ID: search_due_sql()) and recheck (every listing with a
     * location, for Settings > Refresh Images; a photo that is shown is
     * only ever replaced by another one, never removed).
     */

    /**
     * Progress of a fast search, with every key.
     *
     * @return array
     */
    private static function fast_defaults() {
        return array(
            'status'            => 'idle',    // idle | queued | running | paused | done | stopped.
            'reason'            => '',        // import | settings | tiers_ready | manual | refresh | listing.
            'mode'              => 'missing', // missing | recheck.
            'pause_reason'      => '',        // user | auth | rate | errors.
            'pause_until'       => 0,         // Carries on by itself then (rate, errors).
            'paused_at'         => 0,
            'paused_seconds'    => 0,         // Time spent paused (for the time left).
            'stop_reason'       => '',        // no_token.
            'token'             => '',        // Authenticates the loopback requests.
            'total'             => 0,         // Listings to check.
            'checked'           => 0,
            'found'             => 0,
            'none'              => 0,
            'failed'            => 0,         // Left to the hourly job after FAST_RETRIES errors.
            'cursor'            => 0,         // Highest listing ID read.
            'upto'              => 0,         // Highest listing ID of this pass.
            'pending'           => array(),   // Listings read but not finished: [id, step, attempts].
            'concurrency'       => self::FAST_CONCURRENCY,
            'clean_rounds'      => 0,
            'rate_rounds'       => 0,         // Rate-limited rounds in a row.
            'backoff_until'     => 0,         // Wait under the lock without ending the worker chain.
            'backoff_level'     => 0,
            'backoff_since'     => 0,
            'last_error'        => '',        // Mapillary's last failed answer (kept for the panel).
            'probe'             => array(),   // [lat, lng] where the radius search last answered (fast_probe()).
            'probes'            => 0,         // Rounds that failed entirely, checked with fast_probe().
            'window_start'      => 0,         // Own per-minute limit: window start (microtime) ...
            'window_count'      => 0,         // ... and requests sent in it.
            'rate_wait'         => 0,         // Seconds waited because of rate limits.
            'rate_limited'      => 0,         // Answers that were rate-limited.
            'requests'          => 0,
            'last_tick'         => 0,         // Last time a slice worked.
            'last_purge'        => 0,
            'found_since_purge' => 0,         // Listings whose photo changed since the last purge.
            'purges'            => 0,
            'started_at'        => 0,
            'done_at'           => 0,
            'dismissed'         => 0,
        );
    }

    /**
     * The fast search's state, read from the database (remembered for
     * fast_save()).
     *
     * @return array
     */
    private static function fast_load() {
        global $wpdb;
        $raw            = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::FAST_OPTION));
        self::$fast_raw = $raw;
        $state          = null === $raw ? array() : maybe_unserialize($raw);
        return array_merge(self::fast_defaults(), is_array($state) ? $state : array());
    }

    /**
     * Store the state whatever is stored now (new passes, Pause, Resume).
     *
     * @param array $state State.
     */
    private static function fast_put($state) {
        update_option(self::FAST_OPTION, $state, false);
        self::$fast_raw = maybe_serialize($state);
    }

    /**
     * Save a slice's progress (compare-and-swap). When Pause, Resume or a
     * new import changed the state meanwhile, their fields win and the
     * progress is added to them; when a new pass replaced this one, nothing
     * is saved.
     *
     * @param array $state State (by reference; updated with what won).
     * @return bool Whether the pass is still running.
     */
    private static function fast_save(&$state) {
        global $wpdb;
        $state['last_tick'] = time();
        for ($try = 0; $try < 3; $try++) {
            $raw = maybe_serialize($state);
            if (null === self::$fast_raw) {
                $ok = (bool) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::FAST_OPTION, $raw));
            } else {
                $ok = $raw === self::$fast_raw || 1 === (int) $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $raw, self::FAST_OPTION, self::$fast_raw));
            }
            wp_cache_delete(self::FAST_OPTION, 'options');
            if ($ok) {
                self::$fast_raw = $raw;
                return 'running' === $state['status'];
            }
            $stored = self::fast_load();
            if ((string) $stored['token'] !== (string) $state['token']) {
                $state = $stored;
                return false;
            }
            // Slices only work on a running search, so a pause here is this
            // slice's own (token refused, rate limits, errors): it stands
            // when another request only widened the search meanwhile.
            $fields = array('status', 'reason', 'pause_reason', 'pause_until', 'paused_at', 'paused_seconds', 'stop_reason', 'total', 'upto', 'done_at', 'dismissed');
            if ('paused' === $state['status'] && 'running' === $stored['status']) {
                $fields = array('reason', 'paused_seconds', 'total', 'upto');
            }
            foreach ($fields as $field) {
                $state[$field] = $stored[$field];
            }
            // Resumed meanwhile (only fast_resume_state() clears last_tick):
            // its cleared back-off stands, so Resume tries again at once.
            if ('running' === $state['status'] && 0 === (int) $stored['last_tick']) {
                foreach (array('backoff_until', 'backoff_level', 'backoff_since', 'last_error', 'rate_rounds') as $field) {
                    $state[$field] = $stored[$field];
                }
            }
        }
        return false;
    }

    /**
     * The state as this request already read it (admin screens).
     *
     * @return array
     */
    private static function fast_peek() {
        $state = get_option(self::FAST_OPTION, array());
        return array_merge(self::fast_defaults(), is_array($state) ? $state : array());
    }

    /**
     * Whether a fast street-view search is running (not paused or done).
     *
     * @since 3.1.4
     * @return bool
     */
    public static function fast_running() {
        $state = self::fast_load();
        return 'running' === $state['status'];
    }

    /**
     * Requests at the same time when a search starts.
     *
     * @return int 1-20.
     */
    private static function fast_concurrency_start() {
        /**
         * Filters how many street-view requests the fast search sends at the
         * same time when it starts. It halves when Mapillary rate-limits or
         * answers slowly, and climbs by one after clean rounds, up to 20
         * (the per-minute limit, filter turnkeydir_mapillary_fast_rpm, still
         * applies).
         *
         * @since 3.1.4
         * @param int $concurrency 1-20. Default 8.
         */
        return max(1, min(self::FAST_MAX_CONCURRENCY, (int) apply_filters('turnkeydir_mapillary_fast_concurrency', self::FAST_CONCURRENCY)));
    }

    /**
     * Own limit of requests per minute.
     *
     * @return int
     */
    private static function fast_rpm() {
        /**
         * Filters the fast street-view search's own limit of requests per
         * minute (Mapillary allows 10,000 searches a minute).
         *
         * @since 3.1.4
         * @param int $rpm Default 2,500.
         */
        return max(60, (int) apply_filters('turnkeydir_mapillary_fast_rpm', self::FAST_RPM));
    }

    /**
     * Seconds between page-cache purges while new photos turn up.
     *
     * @return int
     */
    private static function fast_purge_interval() {
        /**
         * Filters how often (seconds) the fast street-view search purges the
         * page cache while it finds new photos. It also purges once at the
         * end.
         *
         * @since 3.1.4
         * @param int $seconds Default 600.
         */
        return max(10, (int) apply_filters('turnkeydir_mapillary_fast_purge_interval', self::FAST_PURGE_INTERVAL));
    }

    /**
     * Start the fast street-view search, or widen the one under way to
     * listings added since it started.
     *
     * Started after a Pro import, when the Mapillary token is saved, when
     * the one-time image update of 3.1.4 has finished, by Manage Listings'
     * "Find street-view photos" and by Settings > Refresh Images (mode
     * recheck: every listing with a location is searched again in place; a
     * photo that is shown is never removed). Nothing happens without a
     * token, or when no listing needs a search.
     *
     * @since 3.1.4
     * @param string $reason import | settings | tiers_ready | manual | refresh | listing (a new listing while a search runs).
     * @param string $mode   missing | recheck.
     * @return string|WP_Error started | extended | nothing, or an error when
     *                         Mapillary is off or has no token.
     */
    public static function start_fast_pass($reason = 'manual', $mode = 'missing') {
        global $wpdb;
        $mode   = 'recheck' === $mode ? 'recheck' : 'missing';
        $reason = sanitize_key((string) $reason);
        if ('' === self::token()) {
            return new WP_Error('turnkeydir_mapillary_off', __('Street view is off: add a Mapillary token in Settings first, then try again.', 'turnkey-directories'));
        }
        // Asked for by the owner: a pause after errors doesn't hold it back.
        $asked = in_array($reason, array('manual', 'refresh', 'settings'), true);
        if ($asked) {
            delete_transient(self::REFRESH_PAUSE);
        }

        $table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $max   = (int) $wpdb->get_var("SELECT MAX(id) FROM {$table}");
        $state = self::fast_load();

        if (in_array($state['status'], array('running', 'paused'), true) && ('missing' === $mode || 'recheck' === $state['mode'])) {
            // A search is under way (a recheck covers every listing): it also
            // takes the listings added since it started.
            if ($max > (int) $state['upto']) {
                $state['total'] = (int) $state['total'] + self::fast_count($state['mode'], (int) $state['upto'], $max);
                $state['upto']  = $max;
            }
            if ('paused' === $state['status'] && $asked) {
                self::fast_resume_state($state);
                self::fast_loopback_reset();
            }
            $state['dismissed'] = 0;
            self::fast_put($state);
            if ('running' === $state['status']) {
                self::schedule_fast_watchdog();
                self::fast_spawn($state);
            }
            return 'extended';
        }

        $total = self::fast_count($mode, 0, $max);
        if ($total <= 0) {
            if ('queued' === $state['status']) {
                self::fast_put(self::fast_defaults());
            }
            return 'nothing';
        }

        $now   = time();
        $state = array_merge(self::fast_defaults(), array(
            'status'      => 'running',
            'reason'      => $reason,
            'mode'        => $mode,
            'token'       => wp_generate_password(32, false, false),
            'total'       => $total,
            'upto'        => $max,
            'concurrency' => self::fast_concurrency_start(),
            'started_at'  => $now,
            'last_tick'   => $now,
            'last_purge'  => $now,
            'probe'       => $state['probe'], // Where Mapillary last answered (fast_probe()).
        ));
        self::fast_put($state);
        // Loopbacks of an earlier search don't count for this one.
        self::fast_loopback_reset();

        // The Settings "Refresh Images" run of 3.1.3 (its own markers in the
        // street-view column) stops: this search takes over.
        $queue = get_option('turnkeydir_mapillary_queue', array());
        if (is_array($queue) && isset($queue['status']) && 'running' === $queue['status']) {
            $queue['status']  = 'stopped';
            $queue['updated'] = $now;
            update_option('turnkeydir_mapillary_queue', $queue, false);
        }

        turnkeydir_debug_log(sprintf('[Mapillary] Fast search started (%s, %s): %d listings', $reason, $mode, $total));
        self::schedule_fast_watchdog();
        self::fast_spawn($state);
        return 'started';
    }

    /**
     * Pause the fast street-view search (the owner pressed Pause). It waits
     * for Resume; meanwhile the hourly job checks new listings again.
     *
     * @since 3.1.4
     * @return bool Whether a search was paused.
     */
    public static function pause_fast_pass() {
        $state = self::fast_load();
        if ('running' !== $state['status']) {
            return false;
        }
        self::fast_pause_state($state, 'user');
        self::fast_put($state);
        wp_clear_scheduled_hook(self::FAST_WATCHDOG_HOOK);
        return true;
    }

    /**
     * Start a search that was queued because it was asked for during a
     * visitor's page view (see on_tiers_ready()).
     *
     * @param array $state Queued state.
     */
    private static function start_queued_pass($state) {
        $started = self::start_fast_pass('' !== (string) $state['reason'] ? $state['reason'] : 'tiers_ready', $state['mode']);
        if (is_wp_error($started)) {
            self::fast_put(self::fast_defaults());
        }
    }

    /**
     * Listings a search covers among IDs ($after, $upto].
     *
     * @param string $mode  missing | recheck.
     * @param int    $after Exclusive lower bound.
     * @param int    $upto  Inclusive upper bound.
     * @return int
     */
    private static function fast_count($mode, $after, $upto) {
        global $wpdb;
        $table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE id > " . (int) $after . ' AND id <= ' . (int) $upto . ' AND ' . self::fast_where($mode));
    }

    /**
     * SQL: the listings a search covers.
     *
     * @param string $mode missing | recheck.
     * @return string
     */
    private static function fast_where($mode) {
        return 'recheck' === $mode ? self::coords_sql() : self::search_due_sql(time());
    }

    /**
     * Pause a state.
     *
     * @param array  $state  State (by reference).
     * @param string $reason user | auth | rate | errors.
     * @param int    $for    Seconds until it carries on by itself (0 = it waits for Resume).
     */
    private static function fast_pause_state(&$state, $reason, $for = 0) {
        $state['status']       = 'paused';
        $state['pause_reason'] = $reason;
        $state['paused_at']    = time();
        $state['pause_until']  = $for > 0 ? time() + (int) $for : 0;
    }

    /**
     * Resume a paused state.
     *
     * @param array $state State (by reference).
     */
    private static function fast_resume_state(&$state) {
        if ((int) $state['paused_at'] > 0) {
            $state['paused_seconds'] = (int) $state['paused_seconds'] + max(0, time() - (int) $state['paused_at']);
        }
        $state['status']       = 'running';
        $state['pause_reason'] = '';
        $state['pause_until']  = 0;
        $state['paused_at']    = 0;
        $state['rate_rounds']  = 0;
        $state['backoff_until'] = 0;
        $state['backoff_level'] = 0;
        $state['backoff_since'] = 0;
        $state['last_error']    = '';
        $state['dismissed']    = 0;
        $state['last_tick']    = 0; // Lets a status poll work at once if loopbacks are blocked.
    }

    /**
     * Make sure the watchdog runs: in about a minute, or at $at when that
     * is later (the end of a pause).
     *
     * @param int $at Unix time (0 = in a minute).
     */
    private static function schedule_fast_watchdog($at = 0) {
        if (!wp_next_scheduled(self::FAST_WATCHDOG_HOOK)) {
            wp_schedule_single_event(max(time() + MINUTE_IN_SECONDS, (int) $at), self::FAST_WATCHDOG_HOOK);
        }
    }

    /**
     * When the oldest loopback request still unanswered was sent (or the
     * last one, when every one arrived) and when one last arrived.
     *
     * @return array { sent: int, got: int }
     */
    private static function fast_loopback() {
        $loop = get_option(self::FAST_LOOPBACK_OPTION, array());
        return array_merge(array('sent' => 0, 'got' => 0, 'failed' => 0, 'error' => ''), is_array($loop) ? $loop : array());
    }

    /**
     * Forget earlier loopback requests (a new or resumed search): the
     * "keep this tab open" note only counts this search's own.
     */
    private static function fast_loopback_reset() {
        update_option(self::FAST_LOOPBACK_OPTION, array('sent' => 0, 'got' => 0, 'failed' => 0, 'error' => ''), false);
    }

    /**
     * Run the next slice in a new request: a loopback POST to admin-ajax.php
     * with the pass's token, at most one per PHP request. Where the worker
     * can end its response early, and from WP-CLI, the POST waits for its
     * answer (at most 15 seconds from background requests, 5 inside an
     * administrator's own request); elsewhere it doesn't wait.
     * Only real delivery failures (connection, DNS or SSL errors, redirects,
     * 401/403/407/429/5xx) are recorded; timeouts and 400s are not.
     *
     * @param array $state State.
     */
    private static function fast_spawn($state) {
        if (self::$fast_spawned || 'running' !== $state['status'] || '' === (string) $state['token']) {
            return;
        }
        self::$fast_spawned = true;
        // While a loopback is unanswered its send time stays: on a server
        // that blocks them, the slices of the status poll, heartbeat and
        // watchdog send new ones, and the progress notice must keep saying
        // so (fast_payload(), 'blocked').
        $loop = self::fast_loopback();
        if ((int) $loop['sent'] <= 0 || (int) $loop['got'] >= (int) $loop['sent']) {
            $loop['sent'] = time();
            update_option(self::FAST_LOOPBACK_OPTION, $loop, false);
        }
        $early = 'cli' === PHP_SAPI || function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
        $background = self::$in_tick || wp_doing_cron() || (defined('WP_CLI') && WP_CLI) || !function_exists('is_user_logged_in') || !is_user_logged_in();
        $response = wp_remote_post(admin_url('admin-ajax.php'), array(
            'timeout'     => $early ? ($background ? 15 : 5) : 0.01,
            'blocking'    => $early,
            'redirection' => 0,
            /** This filter is documented in wp-includes/class-wp-http-streams.php */
            'sslverify' => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
            'body'      => array(
                'action' => self::FAST_TICK_ACTION,
                'token'  => (string) $state['token'],
            ),
        ));
        // Timeouts are inconclusive: a worker may already be running. Only
        // connection failures and explicit refusals establish failed delivery.
        $error = '';
        if (is_wp_error($response)) {
            $detail = $response->get_error_message();
            if (!preg_match('/(?:cURL error 28\b|timed?\s*out|timeout)/i', $detail)
                && preg_match('/(?:cURL error (?:5|6|7|35|51|58|60|77)\b|could not resolve|failed to connect|connection refused|SSL|certificate)/i', $detail)) {
                $error = substr(sanitize_text_field($detail), 0, 200);
            }
        } else {
            $code = (int) wp_remote_retrieve_response_code($response);
            if (($code >= 300 && $code < 400) || in_array($code, array(401, 403, 407, 429), true) || $code >= 500) {
                $error = 'HTTP ' . $code;
            }
        }
        if ('' !== $error) {
            wp_cache_delete(self::FAST_LOOPBACK_OPTION, 'options');
            $loop = self::fast_loopback();
            $loop['failed'] = time();
            $loop['error']  = $error;
            update_option(self::FAST_LOOPBACK_OPTION, $loop, false);
        }
    }

    /**
     * After a slice: start the next one when the search still runs.
     */
    private static function fast_continue() {
        $state = self::fast_load();
        if ('running' === $state['status']) {
            self::fast_spawn($state);
        }
    }

    /**
     * Loopback worker (admin-ajax, usually without login cookies). Only the
     * running pass's random token, compared in constant time, gets work
     * done; the token is never sent to a browser. It keeps running when the
     * caller hangs up and, where PHP can, ends its response before it works
     * (as wp-cron.php does), so nothing is printed before that.
     */
    public static function ajax_fast_tick() {
        ignore_user_abort(true);
        $token = isset($_POST['token']) ? sanitize_text_field(wp_unslash($_POST['token'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- token-authenticated internal worker, see the docblock.
        $state = self::fast_load();
        if ('' === $token || 'running' !== $state['status'] || '' === (string) $state['token'] || !hash_equals((string) $state['token'], $token)) {
            wp_die('', '', array('response' => 400));
        }
        // Acknowledge before work, as WordPress does in wp-cron.php.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        $loop           = self::fast_loopback();
        $loop['got']    = time();
        $loop['failed'] = 0;
        $loop['error']  = '';
        update_option(self::FAST_LOOPBACK_OPTION, $loop, false);
        self::$in_tick = true;
        if (self::fast_slice(self::FAST_SLICE)) {
            self::fast_continue();
        }
        wp_die();
    }

    /**
     * WP-Cron watchdog (every minute while a search runs or waits to carry
     * on): starts a queued search, resumes one whose pause is over, and
     * works on one whose loopback chain stalled.
     */
    public static function fast_watchdog() {
        $state = self::fast_load();
        if ('queued' === $state['status']) {
            self::start_queued_pass($state);
            return;
        }
        if ('paused' === $state['status'] && (int) $state['pause_until'] > 0) {
            if ((int) $state['pause_until'] > time()) {
                self::schedule_fast_watchdog((int) $state['pause_until']);
                return;
            }
            self::fast_resume_state($state);
            self::fast_put($state);
            self::fast_loopback_reset();
        }
        if ('running' !== $state['status']) {
            return;
        }
        self::schedule_fast_watchdog();
        if (time() - (int) $state['last_tick'] > self::FAST_STALL_WATCHDOG) {
            // WP-Cron runs every due task in one request: leave room for the
            // round in flight and the tasks after this one.
            $limit  = (int) ini_get('max_execution_time');
            $budget = $limit > 0 && function_exists('timer_float') ? (int) min(self::FAST_SLICE, floor($limit - timer_float() - 2 * self::FAST_TIMEOUT - 3)) : self::FAST_SLICE;
            if ($budget >= 3 && self::fast_slice($budget)) {
                self::fast_continue();
            }
        }
    }

    /**
     * One slice of the fast search: at most $budget seconds of work under
     * the renewal job's lock.
     *
     * @param int $budget Seconds.
     * @return bool Whether it worked (false: not running, the lock is busy
     *              or a "Look up now" waits).
     */
    private static function fast_slice($budget) {
        $state = self::fast_load();
        if ('running' !== $state['status']) {
            return false;
        }
        $token = self::token();
        if ('' === $token) {
            $state['status']      = 'stopped';
            $state['stop_reason'] = 'no_token';
            $state['done_at']     = time();
            self::fast_save($state);
            wp_clear_scheduled_hook(self::FAST_WATCHDOG_HOOK);
            return false;
        }
        if (self::lookup_waiting(true) || !self::take_lock(2 * MINUTE_IN_SECONDS)) {
            return false;
        }

        $previous_worker = self::$in_worker;
        self::$in_worker = true;
        try {
            $state = self::fast_load(); // Fresh, under the lock.
            if ('running' !== $state['status']) {
                return false;
            }
            if (function_exists('wp_raise_memory_limit')) {
                wp_raise_memory_limit('admin');
            }
            if (function_exists('set_time_limit')) {
                @set_time_limit((int) $budget + 60); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- bounded worker slice; best effort on restricted hosts.
            }
            self::fast_run($state, $token, microtime(true) + max(1, (int) $budget));
        } finally {
            self::$in_worker = $previous_worker;
            delete_option(self::REFRESH_LOCK);
        }
        return true;
    }

    /**
     * The work of one slice (see the section comment).
     *
     * @param array  $state    State (by reference).
     * @param string $token    Client token.
     * @param float  $deadline microtime() deadline.
     */
    private static function fast_run(&$state, $token, $deadline) {
        $state['concurrency'] = max(1, min(self::FAST_MAX_CONCURRENCY, (int) $state['concurrency']));
        $thumbs = array();                            // Found without a thumbnail link: ID => item.
        $queue  = self::fast_reload($state, $thumbs); // Listings left unfinished by the last slice first.
        $active = array();                            // Listing ID => item, one request each per round.
        $more   = true;                               // Listings may be left past the cursor.
        $tried  = false;                              // The last round asked for thumbnails.
        $heard  = false;                              // Mapillary answered a request of this slice.

        while (microtime(true) < $deadline && !self::lookup_waiting()) {
            // Keep temporary outages inside the running worker chain. The
            // renewal lock prevents extra callers from piling up sleepers.
            if ((int) $state['backoff_until'] > time()) {
                $wait = min((int) $state['backoff_until'] - time(), $deadline - microtime(true) - 1);
                if ($wait <= 0) {
                    break;
                }
                self::fast_sleep($wait);
                $state['pending'] = self::fast_pending($active, $queue, $thumbs);
                if (!self::fast_save($state)) {
                    return;
                }
                self::touch_lock();
                if (self::lookup_waiting() || (int) $state['backoff_until'] > time()) {
                    break;
                }
            }
            while (count($active) < (int) $state['concurrency'] && ($queue || $more)) {
                if (!$queue) {
                    $queue = self::fast_read($state);
                    if (!$queue) {
                        $more = false;
                        break;
                    }
                }
                $item                = array_shift($queue);
                $active[$item['id']] = $item;
            }
            if (!$active && !$thumbs) {
                break;
            }

            $rate     = 0;
            $auth     = false;
            $slow     = false;  // Most answers of the round were slow.
            $outage   = false;  // Every request failed and Mapillary doesn't answer at all.
            $answered = 0;      // Listings Mapillary answered (found, next step, none).
            $failed   = false;  // The thumbnail request failed.
            if ($active) {
                // After the concurrency was halved, the listings past it wait.
                $allowed = self::fast_allowance($state, min(count($active), (int) $state['concurrency']), $deadline);
                if ($allowed <= 0) {
                    break;
                }
                $round = array_slice($active, 0, $allowed, true);
                $urls  = array();
                foreach ($round as $id => $item) {
                    $urls[$id] = self::lookup_url($item['lat'], $item['lng'], $token, $item['step']);
                }
                $times                  = array();
                $answers                = self::http_multi($urls, self::FAST_TIMEOUT, $times);
                $sent                   = count($urls);
                $state['requests']     += $sent;
                $state['window_count'] += $sent;

                $errored = array();
                $quick   = 0;
                $slowed  = 0;
                foreach ($round as $id => $item) {
                    $answer  = isset($answers[$id]) ? $answers[$id] : array('status' => 'error', 'data' => array());
                    $outcome = self::lookup_step($answer, $item['lat'], $item['lng'], $item['step']);
                    if (in_array($outcome['status'], array('rate', 'error'), true)) {
                        $state['last_error'] = self::answer_text($answer, $outcome['status']);
                    } elseif (isset($times[$id]) && $times[$id] > self::FAST_SLOW_ROUND) {
                        $slowed++;
                    } else {
                        $quick++;
                    }
                    if (0 === (int) $item['step'] && in_array($outcome['status'], array('found', 'next'), true)) {
                        $state['probe'] = array(round($item['lat'], 7), round($item['lng'], 7));
                    }
                    switch ($outcome['status']) {
                        case 'next':
                            $answered++;
                            $active[$id]['step']++;
                            break;
                        case 'found':
                            $answered++;
                            unset($active[$id]);
                            if ('' !== $outcome['thumb']) {
                                self::fast_store($state, $item, $outcome['thumb'], $outcome['id']);
                            } else {
                                $thumbs[$id] = $item + array('found' => $outcome, 'thumb_tries' => 0);
                            }
                            break;
                        case 'none':
                            $answered++;
                            unset($active[$id]);
                            self::fast_store($state, $item, '0', '');
                            break;
                        case 'auth':
                            $auth = true;
                            break;
                        case 'rate':
                            $rate++; // Asked again in a later round.
                            break;
                        default:
                            $errored[] = $id;
                    }
                }
                // A slow request is that listing's own (a dense area, a
                // timeout): only a round where most answers were slow means
                // Mapillary is slowing down.
                $slow = $slowed > $quick;

                // Failed requests use a try when Mapillary answered other
                // requests: those listings fail on their own. When the whole
                // round failed, one request at a place that answered before
                // tells an outage (the listings keep their tries and the
                // search backs off) from listings that fail on their own.
                // After an hour of failures all tries count.
                $count = $answered > 0;
                if ($errored && !$count && !$auth) {
                    $probe = self::fast_probe($state, $token, $round);
                    if ('auth' === $probe) {
                        $auth = true;
                    } elseif ('ok' === $probe) {
                        $count = true;
                    } else {
                        $outage = true;
                        $rate  += 'rate' === $probe ? 1 : 0;
                    }
                }
                $outage_hour = (int) $state['backoff_since'] > 0 && time() - (int) $state['backoff_since'] > HOUR_IN_SECONDS;
                if (($count || $outage_hour) && !$auth) {
                    foreach ($errored as $id) {
                        if (++$active[$id]['attempts'] >= self::FAST_RETRIES) {
                            turnkeydir_debug_log(sprintf('[Mapillary] Listing %d left to the hourly job after %d failed tries (search step %d): %s', $id, self::FAST_RETRIES, $active[$id]['step'], $state['last_error']));
                            unset($active[$id]);
                            $state['failed']++;
                            $state['checked']++;
                        }
                    }
                }
                $state['rate_limited'] += $rate;
                if (!$heard && !$auth && $answered > 0) {
                    // Mapillary takes the token (again, after a token
                    // error): the dashboard stops saying it was refused.
                    $heard = true;
                    self::token_accepted();
                }
            }

            // Thumbnail links: one request per 50 found photos, and for the
            // last ones when nothing else is left. A failed request is
            // asked again in a later round (see fast_thumbs()).
            $tried = false;
            if ($auth) {
                self::fast_auth_error($state);
            } elseif ($thumbs && !$outage && microtime(true) < $deadline + self::FAST_TIMEOUT && (count($thumbs) >= self::FAST_BATCH || (!$active && !$queue))) {
                $tried  = true;
                $answer = self::fast_thumbs($state, $thumbs, $token);
                if ('rate' === $answer) {
                    $rate++;
                } elseif ('error' === $answer) {
                    $failed = true; // Asked again (fast_thumbs() counts the tries).
                }
            }
            if ('running' === $state['status']) {
                // No back-off or pause when this round finished the pass.
                self::fast_adapt($state, $rate > 0, $slow, $outage, $answered, $active || $queue || $thumbs || $more);
            }
            if ($state['found_since_purge'] > 0 && time() - (int) $state['last_purge'] >= self::fast_purge_interval()) {
                self::fast_purge($state);
            }

            // Saved every round: a request that dies loses one round at most.
            $state['pending'] = self::fast_pending($active, $queue, $thumbs);
            if (!self::fast_save($state)) {
                return; // Paused, stopped or replaced meanwhile.
            }
            self::touch_lock();

            // Mapillary asks to slow down: wait a little longer each time.
            // Only thumbnails left and their request failed: a short wait.
            $wait = $rate > 0 ? min(10, 2 * max(1, (int) $state['rate_rounds'])) : (($failed && !$active) ? 2 : 0);
            if ($wait > 0) {
                if (microtime(true) + $wait >= $deadline) {
                    break;
                }
                $slept = self::fast_sleep($wait);
                if ($rate > 0) {
                    $state['rate_wait'] = (float) $state['rate_wait'] + $slept;
                }
            }
        }

        // The last thumbnails, unless the last round just asked for them, was
        // rate-limited or ran long past the slice, or a "Look up now" waits
        // (the next slice fetches them).
        if ($thumbs && !$tried && 'running' === $state['status'] && (int) $state['backoff_until'] <= time() && (int) $state['rate_rounds'] <= 0
            && microtime(true) < $deadline + self::FAST_TIMEOUT && !self::lookup_waiting()) {
            self::fast_thumbs($state, $thumbs, $token);
        }
        $state['pending'] = self::fast_pending($active, $queue, $thumbs);
        if ('running' === $state['status'] && !$more && !$state['pending']) {
            self::fast_finish($state);
        }
        self::fast_save($state);
    }

    /**
     * The listings the last slice left unfinished (state 'pending'), read
     * again with their step; found photos still waiting for their thumbnail
     * link go back to $thumbs. Those that no longer need a search (edited,
     * renewed meanwhile) count as checked.
     *
     * @param array $state  State (by reference).
     * @param array $thumbs Found items waiting for their thumbnail (by reference).
     * @return array[] Items to search.
     */
    private static function fast_reload(&$state, &$thumbs) {
        global $wpdb;
        $saved = array();
        $found = array();
        foreach ((array) $state['pending'] as $entry) {
            if (!is_array($entry) || !isset($entry[0]) || (int) $entry[0] <= 0) {
                continue;
            }
            $id         = (int) $entry[0];
            $saved[$id] = array(isset($entry[1]) ? (int) $entry[1] : 0, isset($entry[2]) ? (int) $entry[2] : 0);
            $key        = isset($entry[3]) ? self::clean_image_key($entry[3]) : '';
            if ($saved[$id][0] < 0 && '' !== $key) {
                $found[$id] = array('status' => 'found', 'id' => $key, 'is_pano' => !empty($entry[4]), 'thumb' => '');
            }
        }
        $state['pending'] = array();
        if (!$saved) {
            return array();
        }
        $table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $rows  = $wpdb->get_results('SELECT ' . self::refresh_columns() . " FROM {$table} WHERE id IN (" . implode(',', array_keys($saved)) . ') AND ' . self::fast_where($state['mode']) . ' ORDER BY id ASC');
        $items = array();
        $kept  = 0;
        foreach ((array) $rows as $row) {
            $id = (int) $row->id;
            if (isset($found[$id])) {
                $thumbs[$id] = self::fast_item($row) + array('found' => $found[$id], 'thumb_tries' => max(0, $saved[$id][1]));
                $kept++;
                continue;
            }
            $items[] = self::fast_item($row, min(count(self::SEARCH_BOXES), max(0, $saved[$id][0])), $saved[$id][1]);
        }
        $state['checked'] = (int) $state['checked'] + count($saved) - count($items) - $kept;
        return $items;
    }

    /**
     * The next listings of the pass after the cursor (up to 50 per query).
     * Listings whose street-view column still holds an older version's
     * image (see street_column_own()) are counted as checked and left out.
     *
     * @param array $state State (by reference: the cursor moves on).
     * @return array[] Items ([] = none left).
     */
    private static function fast_read(&$state) {
        global $wpdb;
        $table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
        $items = array();
        do {
            $rows = $wpdb->get_results(
                'SELECT ' . self::refresh_columns() . " FROM {$table}
                  WHERE id > " . (int) $state['cursor'] . ' AND id <= ' . (int) $state['upto'] . ' AND ' . self::fast_where($state['mode']) . '
                  ORDER BY id ASC LIMIT ' . self::FAST_BATCH
            );
            $rows = is_array($rows) ? $rows : array();
            foreach ($rows as $row) {
                $state['cursor'] = (int) $row->id;
                if (!self::street_column_own($row)) {
                    $state['checked']++;
                    continue;
                }
                $items[] = self::fast_item($row);
            }
        } while (!$items && count($rows) >= self::FAST_BATCH);
        return $items;
    }

    /**
     * One listing of the search.
     *
     * @param object $row      Listing row (refresh_columns()).
     * @param int    $step     Next search step (0-5).
     * @param int    $attempts Failed tries of that step.
     * @return array
     */
    private static function fast_item($row, $step = 0, $attempts = 0) {
        return array(
            'id'       => (int) $row->id,
            'lat'      => (float) $row->latitude,
            'lng'      => (float) $row->longitude,
            'step'     => (int) $step,
            'attempts' => (int) $attempts,
            'row'      => $row,
        );
    }

    /**
     * The unfinished listings, as saved in the state.
     *
     * @param array $active Items in flight.
     * @param array $queue  Items waiting.
     * @param array $thumbs Found items waiting for their thumbnail.
     * @return array[] [id, step, attempts] to search; [id, -1, thumbnail
     *                 tries, image ID, is_pano] found, waiting for the thumbnail.
     */
    private static function fast_pending($active, $queue, $thumbs) {
        $pending = array();
        foreach ($active as $item) {
            $pending[] = array($item['id'], $item['step'], $item['attempts']);
        }
        foreach ($queue as $item) {
            $pending[] = array($item['id'], $item['step'], $item['attempts']);
        }
        foreach ($thumbs as $item) {
            $pending[] = array($item['id'], -1, (int) $item['thumb_tries'], (string) $item['found']['id'], !empty($item['found']['is_pano']) ? 1 : 0);
        }
        return $pending;
    }

    /**
     * Store one listing's result (compare-and-swap, then its image tier,
     * see write_refreshed()).
     *
     * @param array  $state State (by reference).
     * @param array  $item  Item.
     * @param string $url   Photo link, viewer link, or '0' (no street view nearby).
     * @param string $key   Mapillary image ID ('' = none).
     */
    private static function fast_store(&$state, $item, $url, $key) {
        $row    = $item['row'];
        $before = self::visible_photo($row);
        $state['checked']++;
        if ('0' === $url && 'recheck' === $state['mode'] && (0 === strpos($before, 'photo') || self::renewable_link($row))) {
            // A recheck never takes away a photo that is shown, nor one the
            // renewal job renews by its Mapillary image ID.
            $state['found']++;
            return;
        }
        $old_key = self::stored_image_key($row);
        $old     = isset($row->mapillary_image_url) ? $row->mapillary_image_url : null;
        if (!self::write_refreshed((int) $row->id, $old, $url, $key)) {
            return; // Changed meanwhile (editor, renewal): theirs wins.
        }
        $row->mapillary_image_url = $url;
        if (self::has_key_column()) {
            $row->mapillary_image_key = '0' === $url ? null : self::clean_image_key($key);
        }
        if ('0' === $url) {
            $state['none']++;
        } else {
            $state['found']++;
        }
        if ($before !== self::visible_photo($row) || ('0' !== $url && self::clean_image_key($key) !== $old_key)) {
            $state['found_since_purge']++;
        }
    }

    /**
     * Thumbnail links for found photos that came without one: one request
     * per 50 photos (photos found by a box search come without one). When
     * the request fails, the photos wait for a later round: a rate limit
     * uses no try, an error one of FAST_RETRIES; after those the listing is
     * left as it was for the hourly job (counted as failed). A photo the
     * answer has no thumbnail for is stored as its viewer link (its picture
     * is then fetched in the background, see thumbnail_url()); a recheck
     * keeps the photo shown instead.
     *
     * @param array  $state  State (by reference).
     * @param array  $thumbs Items (by reference; emptied when stored).
     * @param string $token  Client token.
     * @return string ok, or the failed request's answer: rate | error | auth.
     */
    private static function fast_thumbs(&$state, &$thumbs, $token) {
        $result = 'ok';
        foreach (array_chunk($thumbs, self::FAST_BATCH, true) as $chunk) {
            $keys = array();
            foreach ($chunk as $item) {
                $keys[] = (string) $item['found']['id'];
            }
            $state['requests']++;
            $state['window_count']++;
            $answer = self::fetch_thumbs_bulk($keys, $token, self::FAST_TIMEOUT);
            if ('auth' === $answer['status']) {
                self::fast_auth_error($state); // Asked again after the pause.
                return 'auth';
            }
            $failed = 'ok' !== $answer['status'];
            if ($failed) {
                $result              = 'rate' === $answer['status'] ? 'rate' : 'error';
                $state['last_error'] = self::answer_text($answer, $result);
                if ('rate' === $result) {
                    $state['rate_limited']++;
                }
            }
            foreach ($chunk as $id => $item) {
                // A rate limit is never the photos' fault: no try is used
                // (the search's own rate back-off bounds it).
                if ($failed && ('rate' === $result || ++$thumbs[$id]['thumb_tries'] < self::FAST_RETRIES)) {
                    continue;
                }
                $key = (string) $item['found']['id'];
                unset($thumbs[$id]);
                if (!$failed && isset($answer['urls'][$key])) {
                    self::fast_store($state, $item, $answer['urls'][$key], $key);
                } elseif ('recheck' === $state['mode'] && 0 === strpos(self::visible_photo($item['row']), 'photo')) {
                    // A recheck keeps the photo shown rather than swap it
                    // for a viewer link.
                    $state['checked']++;
                    $state['found']++;
                } elseif ($failed) {
                    // Still no answer after the tries: the listing is left
                    // as it was, for the hourly job (no lasting viewer link).
                    $state['failed']++;
                    $state['checked']++;
                } else {
                    // Mapillary has no thumbnail for this photo: its viewer.
                    self::fast_store($state, $item, self::get_legacy_embed_url($key, $item['found']['is_pano'], 'photo'), $key);
                }
            }
            if ($failed) {
                break; // The other photos wait for a later round too.
            }
        }
        return $result;
    }

    /**
     * Own per-minute limit: how many of $wanted requests may go now. Waits
     * for the next minute when the limit is reached, until the deadline.
     *
     * @param array $state    State (by reference).
     * @param int   $wanted   Requests wanted.
     * @param float $deadline microtime() deadline.
     * @return int 0 = none before the deadline.
     */
    private static function fast_allowance(&$state, $wanted, $deadline) {
        $rpm = self::fast_rpm();
        $now = microtime(true);
        if ($now - (float) $state['window_start'] >= 60) {
            $state['window_start'] = $now;
            $state['window_count'] = 0;
        }
        $left = $rpm - (int) $state['window_count'];
        if ($left > 0) {
            return min($wanted, $left);
        }
        // Wait for the next minute (at most until the deadline: the next
        // slice waits for the rest, so the loopback chain never spins; a
        // "Look up now" ends the wait at once).
        $wait  = (float) $state['window_start'] + 60 - $now;
        $sleep = min($wait, max(0, $deadline - $now - 1));
        $slept = $sleep > 0 ? self::fast_sleep($sleep) : 0.0;
        $state['rate_wait'] = (float) $state['rate_wait'] + $slept;
        if ($slept < $wait) {
            return 0;
        }
        $state['window_start'] = microtime(true);
        $state['window_count'] = 0;
        return min($wanted, $rpm);
    }

    /**
     * Wait (holding the lock) in short steps; a "Look up now" waiting for
     * the lock ends the wait early.
     *
     * @param float $seconds Seconds.
     * @return float Seconds waited.
     */
    private static function fast_sleep($seconds) {
        $start = microtime(true);
        $until = $start + (float) $seconds;
        while (($left = $until - microtime(true)) > 0) {
            usleep((int) (min(0.25, $left) * 1000000));
            if (self::lookup_waiting()) {
                break;
            }
        }
        return microtime(true) - $start;
    }

    /**
     * Requests at a time after a round: halved when Mapillary rate-limited,
     * most of its answers were slow or it didn't answer at all; one more
     * after FAST_GROW_AFTER rounds without any of that (listings whose own
     * requests failed don't hold it back), up to FAST_MAX_CONCURRENCY. When
     * Mapillary keeps rate-limiting (10 rounds in a row, with growing waits
     * between them) or doesn't answer at all (fast_probe()), the search
     * backs off without ending its chain. An outage lasting over an hour
     * uses the watchdog's longer pause. Neither happens when the round left
     * nothing to search: the pass ends.
     *
     * @param array $state    State (by reference).
     * @param bool  $rate     The round was rate-limited.
     * @param bool  $slow     Most answers of the round were slow.
     * @param bool  $outage   Every request failed and Mapillary doesn't answer.
     * @param int   $answered Listings Mapillary answered.
     * @param bool  $left     Listings are left to search.
     */
    private static function fast_adapt(&$state, $rate, $slow, $outage, $answered, $left = true) {
        if ($rate || $slow || $outage) {
            $state['concurrency']  = max(1, (int) floor((int) $state['concurrency'] / 2));
            $state['clean_rounds'] = 0;
        } else {
            $state['clean_rounds'] = (int) $state['clean_rounds'] + 1;
            if ($state['clean_rounds'] >= self::FAST_GROW_AFTER) {
                $state['clean_rounds'] = 0;
                $state['concurrency']  = min(self::FAST_MAX_CONCURRENCY, (int) $state['concurrency'] + 1);
            }
        }
        if (!$rate && !$outage && $answered > 0) {
            // Mapillary answers again. last_error stays for the panel.
            $state['backoff_until'] = 0;
            $state['backoff_level'] = 0;
            $state['backoff_since'] = 0;
        }
        $state['rate_rounds'] = $rate ? (int) $state['rate_rounds'] + 1 : 0;
        $limited              = $state['rate_rounds'] >= self::FAST_PAUSE_RATE_ROUNDS;
        if ($left && ($limited || $outage)) {
            $now = time();
            if ((int) $state['backoff_since'] <= 0) {
                $state['backoff_since'] = $now;
            }
            if ($now - (int) $state['backoff_since'] > HOUR_IN_SECONDS) {
                self::fast_pause_state($state, $limited ? 'rate' : 'errors', 30 * MINUTE_IN_SECONDS);
                wp_clear_scheduled_hook(self::FAST_WATCHDOG_HOOK);
                self::schedule_fast_watchdog((int) $state['pause_until']);
                turnkeydir_debug_log('[Mapillary] Fast search paused after a prolonged outage: ' . $state['last_error']);
            } else {
                $delays = array(120, 240, 480, 900);
                $delay = $delays[min(3, max(0, (int) $state['backoff_level']))];
                $state['backoff_until'] = $now + $delay;
                $state['backoff_level']++;
                $state['rate_rounds'] = 0;
                turnkeydir_debug_log('[Mapillary] Fast search backing off for ' . $delay . ' s: ' . $state['last_error']);
            }
        }
    }

    /**
     * Whether Mapillary answers at all, asked when every request of a round
     * failed: one radius search at the place where it last answered one
     * (kept from pass to pass), else where a listing of the round got past
     * its radius search, else at a listing with a photo found earlier, else
     * (a new site's first pass) at a fixed place. When it answers, the
     * round's listings failed on their own (a dense area, a request it
     * always refuses) and use a try each; when it doesn't, it is down and
     * they keep their tries while the search backs off.
     *
     * @param array   $state State (by reference).
     * @param string  $token Client token.
     * @param array[] $round The round's items.
     * @return string ok | rate | auth | error.
     */
    private static function fast_probe(&$state, $token, $round) {
        $at = is_array($state['probe']) && 2 === count($state['probe']) ? array_values($state['probe']) : array();
        if (!$at) {
            foreach ($round as $item) {
                if ((int) $item['step'] > 0) {
                    $at = array($item['lat'], $item['lng']);
                    break;
                }
            }
        }
        if (!$at && self::has_key_column()) {
            global $wpdb;
            $table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            $row   = $wpdb->get_row("SELECT latitude, longitude FROM {$table} WHERE mapillary_image_key IS NOT NULL AND mapillary_image_key != '' AND " . self::coords_sql() . ' LIMIT 1');
            if ($row) {
                $at             = array(round((float) $row->latitude, 7), round((float) $row->longitude, 7));
                $state['probe'] = $at;
            }
        }
        if (!$at) {
            // Any answer to a search at a fixed place shows that Mapillary
            // answers (a radius search with nothing nearby answers quickly).
            $at = array(0.0, 0.0);
        }
        $state['requests']++;
        $state['window_count']++;
        $state['probes'] = (int) $state['probes'] + 1;
        $answer = self::api_get(self::lookup_url($at[0], $at[1], $token, 0), self::FAST_TIMEOUT);
        $result = in_array($answer['status'], array('ok', 'bad', 'gone'), true) ? 'ok' : $answer['status'];
        if ('ok' !== $result && 'auth' !== $result) {
            $state['last_error'] = self::answer_text($answer, $result);
        }
        turnkeydir_debug_log('[Mapillary] Every request of a round failed; Mapillary ' . ('ok' === $result ? 'answers: the listings failed on their own' : 'does not answer (' . $result . ')'));
        return $result;
    }

    /**
     * Short text of a failed answer (Mapillary's message, the HTTP status or
     * the transport error) for the panel and the debug log.
     *
     * @param array  $answer classify() result.
     * @param string $status rate | error.
     * @return string
     */
    private static function answer_text($answer, $status) {
        $text = isset($answer['detail']) && is_scalar($answer['detail']) ? trim((string) $answer['detail']) : '';
        if ('' === $text) {
            $text = 'Mapillary request failed (' . $status . ')';
        }
        return substr(sanitize_text_field($text), 0, 200);
    }

    /**
     * Mapillary refused the token: the search and the renewal job pause
     * for 6 hours (or until the token is saved again, or Resume) and the
     * dashboard says so. Then the watchdog tries again by itself; a token
     * that is still refused costs one round.
     *
     * @param array $state State (by reference).
     */
    private static function fast_auth_error(&$state) {
        self::fast_pause_state($state, 'auth', 6 * HOUR_IN_SECONDS + MINUTE_IN_SECONDS);
        set_transient(self::REFRESH_PAUSE, 1, 6 * HOUR_IN_SECONDS);
        $refresh           = self::refresh_state();
        $refresh['status'] = 'auth_error';
        self::save_refresh_state($refresh);
        wp_clear_scheduled_hook(self::FAST_WATCHDOG_HOOK);
        self::schedule_fast_watchdog((int) $state['pause_until']);
        turnkeydir_debug_log('[Mapillary] Fast search paused for 6 hours: Mapillary refused the token');
    }

    /**
     * Mapillary answered with the token: a "token rejected" status of the
     * renewal job (and its dashboard notice) is cleared.
     */
    private static function token_accepted() {
        $refresh = self::refresh_state();
        if ('auth_error' === $refresh['status']) {
            $refresh['status'] = 'ok';
            self::save_refresh_state($refresh);
        }
    }

    /**
     * Refresh the plugin's caches and purge the whole page cache (pages
     * show the new photos and the new order of listings).
     *
     * @param array $state State (by reference).
     */
    private static function fast_purge(&$state) {
        if (class_exists('TURNKEYDIR_Cache')) {
            TURNKEYDIR_Cache::flush();
            TURNKEYDIR_Cache::queue_purge();
        }
        if (class_exists('TURNKEYDIR_Listing')) {
            TURNKEYDIR_Listing::clear_related_cache();
        }
        if (class_exists('TURNKEYDIR_Listing_Image')) {
            // Counts as the whole-cache purge of the last 10 minutes.
            update_option(TURNKEYDIR_Listing_Image::PURGE_OPTION, array('last' => time(), 'pending' => 0), false);
        }
        $state['last_purge']        = time();
        $state['found_since_purge'] = 0;
        $state['purges']            = (int) $state['purges'] + 1;
    }

    /**
     * Every listing of the pass is checked.
     *
     * @param array $state State (by reference).
     */
    private static function fast_finish(&$state) {
        $state['status']  = 'done';
        $state['done_at'] = time();
        $state['total']   = (int) $state['checked'];
        if ($state['found_since_purge'] > 0) {
            self::fast_purge($state);
        }
        wp_clear_scheduled_hook(self::FAST_WATCHDOG_HOOK);
        delete_transient('turnkeydir_mapillary_signed_count');
        $refresh = self::refresh_state();
        if (in_array($refresh['status'], array('', 'no_token', 'paused', 'auth_error'), true)) {
            $refresh['status'] = 'ok';
            self::save_refresh_state($refresh);
        }
        turnkeydir_debug_log(sprintf(
            '[Mapillary] Fast search done in %d s: %d checked, %d found, %d without coverage, %d failed, %d requests, %d rate-limited, %d s waited, %d purges',
            time() - (int) $state['started_at'] - (int) $state['paused_seconds'],
            (int) $state['checked'],
            (int) $state['found'],
            (int) $state['none'],
            (int) $state['failed'],
            (int) $state['requests'],
            (int) $state['rate_limited'],
            (int) $state['rate_wait'],
            (int) $state['purges']
        ));
    }

    /**
     * Several GET requests to the Mapillary API at the same time, each
     * classified (see classify()).
     *
     * Every URL first goes through the pre_http_request filter and
     * WP_Http::block_request() like any WordPress request (so mocks,
     * blockers and WP_HTTP_BLOCK_EXTERNAL keep working); the rest are sent
     * together with the Requests library bundled with WordPress
     * (\WpOrg\Requests\Requests on 6.2+, \Requests on 5.9-6.1), checking
     * certificates against WordPress's CA bundle and never following
     * redirects. They go one after the other through wp_remote_get() when
     * a proxy is configured or the library is missing.
     *
     * @param string[] $urls    Key => URL.
     * @param int      $timeout Seconds per request.
     * @param array    $times   Set to key => seconds each request took
     *                          (0 for one answered by a filter).
     * @return array Key => classify() result.
     */
    private static function http_multi($urls, $timeout, &$times = null) {
        $answers = array();
        $times   = array();
        if (!$urls) {
            return $answers;
        }
        $http     = _wp_http_get_object();
        $requests = '';
        if (class_exists('WpOrg\Requests\Requests')) {
            $requests = 'WpOrg\Requests\Requests';
        } elseif (class_exists('Requests', false)) {
            $requests = 'Requests';
        }
        $proxy = class_exists('WP_HTTP_Proxy') ? new WP_HTTP_Proxy() : null;
        if (count($urls) < 2 || '' === $requests || !method_exists($requests, 'request_multiple') || ($proxy && $proxy->is_enabled())) {
            foreach ($urls as $k => $url) {
                $start       = microtime(true);
                $answers[$k] = self::api_get($url, $timeout);
                $times[$k]   = microtime(true) - $start;
            }
            return $answers;
        }

        $send = array();
        $args = array();
        foreach ($urls as $k => $url) {
            $parsed = self::http_args($url, $timeout);
            /** This filter is documented in wp-includes/class-wp-http.php */
            $pre = apply_filters('pre_http_request', false, $parsed, $url); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
            if (false !== $pre) {
                $answers[$k] = self::classify_response($pre);
                $times[$k]   = 0.0;
                continue;
            }
            if ($http->block_request($url)) {
                // Only logged (WP_HTTP_BLOCK_EXTERNAL / WP_ACCESSIBLE_HOSTS);
                // never with the URL, which carries the token.
                $blocked = new WP_Error('http_request_not_executed', 'Requests to this host are blocked (WP_HTTP_BLOCK_EXTERNAL).');
                /** This action is documented in wp-includes/class-wp-http.php */
                do_action('http_api_debug', $blocked, 'response', $requests, $parsed, $url); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core action.
                $answers[$k] = self::classify_response($blocked);
                $times[$k]   = 0.0;
                continue;
            }
            $verify = $parsed['sslverify'] ? $parsed['sslcertificates'] : false;
            /** This filter is documented in wp-includes/class-wp-http.php */
            $verify   = apply_filters('https_ssl_verify', $verify, $url); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
            $send[$k] = array(
                'url'     => $url,
                'headers' => is_array($parsed['headers']) ? $parsed['headers'] : array(),
                'data'    => array(),
                'type'    => 'GET',
                'options' => array(
                    'timeout'          => (float) $parsed['timeout'],
                    'connect_timeout'  => (float) $parsed['timeout'],
                    'useragent'        => (string) $parsed['user-agent'],
                    'follow_redirects' => false,
                    'verify'           => $verify,
                    'verifyname'       => false !== $verify,
                ),
            );
            $args[$k] = $parsed;
        }
        if (!$send) {
            return $answers;
        }

        $responses = array();
        $ended     = array();
        $start     = microtime(true);
        mbstring_binary_safe_encoding();
        try {
            $responses = call_user_func(array($requests, 'request_multiple'), $send, array(
                // Called as each request ends: its own time, so one slow
                // request doesn't make the others look slow.
                'complete' => static function ($response, $id) use (&$ended) {
                    $ended[$id] = microtime(true);
                },
            ));
        } catch (Exception $e) {
            turnkeydir_debug_log('[Mapillary] Parallel requests failed', $e->getMessage());
        }
        reset_mbstring_encoding();
        $end = microtime(true);

        foreach ($send as $k => $request) {
            $times[$k] = (isset($ended[$k]) ? $ended[$k] : $end) - $start;
            $raw = is_array($responses) && isset($responses[$k]) ? $responses[$k] : null;
            if (is_object($raw) && !($raw instanceof Exception) && isset($raw->status_code)) {
                $http_response             = new WP_HTTP_Requests_Response($raw, '');
                $response                  = $http_response->to_array();
                $response['http_response'] = $http_response;
            } else {
                $response = new WP_Error('http_request_failed', $raw instanceof Exception ? $raw->getMessage() : 'No response');
            }
            /** This action is documented in wp-includes/class-wp-http.php */
            do_action('http_api_debug', $response, 'response', $requests, $args[$k], $request['url']); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core action.
            if (!is_wp_error($response)) {
                /** This filter is documented in wp-includes/class-wp-http.php */
                $response = apply_filters('http_response', $response, $args[$k], $request['url']); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
            }
            $answers[$k] = self::classify_response($response);
        }
        return $answers;
    }

    /**
     * Arguments of a GET request as WP_Http::request() builds them
     * (defaults, then the http_request_args filter).
     *
     * @param string $url     URL.
     * @param int    $timeout Seconds.
     * @return array
     */
    private static function http_args($url, $timeout) {
        // WordPress core filters, applied as WP_Http::request() does.
        $defaults = array(
            'method'              => 'GET',
            'timeout'             => apply_filters('http_request_timeout', 5, $url), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
            'redirection'         => apply_filters('http_request_redirection_count', 5, $url), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
            'httpversion'         => apply_filters('http_request_version', '1.0', $url), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
            'user-agent'          => apply_filters('http_headers_useragent', 'WordPress/' . get_bloginfo('version') . '; ' . get_bloginfo('url'), $url), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
            'reject_unsafe_urls'  => apply_filters('http_request_reject_unsafe_urls', false, $url), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
            'blocking'            => true,
            'headers'             => array(),
            'cookies'             => array(),
            'body'                => null,
            'compress'            => false,
            'decompress'          => true,
            'sslverify'           => true,
            'sslcertificates'     => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
            'stream'              => false,
            'filename'            => null,
            'limit_response_size' => null,
        );
        $parsed = apply_filters('http_request_args', wp_parse_args(array('timeout' => $timeout, 'redirection' => 0), $defaults), $url); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
        if (!isset($parsed['_redirection'])) {
            $parsed['_redirection'] = $parsed['redirection'];
        }
        return $parsed;
    }

    /**
     * turnkeydir_post_import_complete (after the image tiers are worked
     * out): imported listings get the fast street-view search. Without a
     * token the dashboard asks for one instead.
     */
    public static function on_import_complete() {
        if ('' === self::token()) {
            update_option(self::FAST_NO_TOKEN_OPTION, time(), false);
            return;
        }
        delete_option(self::FAST_NO_TOKEN_OPTION);
        self::start_fast_pass('import', 'missing');
    }

    /**
     * turnkeydir_image_tiers_ready (the one-time image update of 3.1.4 has
     * finished): listings that were never checked get the fast street-view
     * search. Runs at init or later; during a visitor's page view the
     * search is only queued (the watchdog starts it a minute later).
     */
    public static function on_tiers_ready() {
        if (!did_action('init')) {
            add_action('init', array(__CLASS__, 'on_tiers_ready'), 30, 0);
            return;
        }
        if ('' === self::token()) {
            return;
        }
        if (!is_admin() && !wp_doing_cron() && !(defined('WP_CLI') && WP_CLI)) {
            $state = self::fast_load();
            if (!in_array($state['status'], array('running', 'paused', 'queued'), true)) {
                self::fast_put(array_merge(self::fast_defaults(), array('status' => 'queued', 'reason' => 'tiers_ready')));
            }
            self::schedule_fast_watchdog();
            return;
        }
        self::start_fast_pass('tiers_ready', 'missing');
    }

    /**
     * The fast search for the Settings progress panel and its script.
     *
     * @since 3.1.4
     * @param bool $with_stats Add the street-view numbers of the Settings
     *                         card (TURNKEYDIR_Admin::get_mapillary_stats()).
     * @return array status, mode, pause_reason, visible, type (the panel's
     *               colour: info|success|warning|error), total, checked,
     *               found, none, failed, percent, eta (seconds, 0 = not
     *               known), concurrency, blocked (loopbacks look blocked),
     *               no_token (the "add a token" notice is due), text
     *               (title, counts, eta, note, link, link_label), stats.
     */
    public static function fast_payload($with_stats = false) {
        $state   = self::fast_load();
        $status  = (string) $state['status'];
        $total   = max((int) $state['total'], (int) $state['checked']);
        $percent = $total > 0 ? (int) floor(100 * (int) $state['checked'] / $total) : 0;
        if ('done' === $status) {
            $percent = 100;
        }
        $loop    = self::fast_loopback();
        $blocked = 'running' === $status && (
            (int) $loop['failed'] > time() - 5 * MINUTE_IN_SECONDS
            || ((int) $loop['sent'] > 0 && (int) $loop['got'] < (int) $loop['sent'] && time() - (int) $loop['sent'] > 30)
        );
        $eta     = self::fast_eta($state);

        return array(
            'status'       => $status,
            'mode'         => (string) $state['mode'],
            'pause_reason' => (string) $state['pause_reason'],
            'visible'      => self::fast_panel_visible($state),
            'type'         => self::fast_notice_type($state),
            'total'        => $total,
            'checked'      => (int) $state['checked'],
            'found'        => (int) $state['found'],
            'none'         => (int) $state['none'],
            'failed'       => (int) $state['failed'],
            'percent'      => $percent,
            'eta'          => $eta,
            'concurrency'  => (int) $state['concurrency'],
            'blocked'      => $blocked,
            'backoff_until' => (int) $state['backoff_until'],
            'no_token'     => self::fast_no_token_visible(),
            'text'         => self::fast_texts($state, $total, $eta, $blocked),
            'stats'        => $with_stats && class_exists('TURNKEYDIR_Admin') ? TURNKEYDIR_Admin::get_mapillary_stats() : null,
        );
    }

    /**
     * Seconds left (0 = not known yet).
     *
     * @param array $state State.
     * @return int
     */
    private static function fast_eta($state) {
        if ('running' !== $state['status']) {
            return 0;
        }
        $done    = (int) $state['checked'];
        $elapsed = time() - (int) $state['started_at'] - (int) $state['paused_seconds'];
        if ($done < 20 || $elapsed < 15) {
            return 0;
        }
        return (int) ceil(max(0, (int) $state['total'] - $done) * $elapsed / $done);
    }

    /**
     * Whether the Settings panel shows: running and paused searches always
     * remain reachable, including paused searches dismissed before 3.1.5.
     * Finished/stopped searches show for an hour unless dismissed.
     *
     * @param array $state State.
     * @return bool
     */
    private static function fast_panel_visible($state) {
        if ('running' === $state['status']) {
            return true;
        }
        if ('paused' === $state['status']) {
            return true;
        }
        return in_array($state['status'], array('done', 'stopped'), true) && empty($state['dismissed'])
            && (int) $state['done_at'] > time() - self::FAST_SHOW_DONE;
    }

    /**
     * The progress panel's colour: error when Mapillary refused the
     * token, warning while paused or stopped, success when finished.
     *
     * @param array $state State.
     * @return string info | success | warning | error.
     */
    private static function fast_notice_type($state) {
        switch ((string) $state['status']) {
            case 'paused':
                return 'auth' === $state['pause_reason'] ? 'error' : 'warning';
            case 'stopped':
                return 'warning';
            case 'done':
                return 'success';
            default:
                return 'info';
        }
    }

    /**
     * Whether the "add a token" notice of an import without one is due.
     *
     * @return bool
     */
    private static function fast_no_token_visible() {
        return (int) get_option(self::FAST_NO_TOKEN_OPTION, 0) > 0 && '' === self::token();
    }

    /**
     * The panel's text (plain).
     *
     * @param array $state   State.
     * @param int   $total   Listings of the pass.
     * @param int   $eta     Seconds left.
     * @param bool  $blocked Loopback requests look blocked.
     * @return array title, counts, eta, note, link, link_label.
     */
    private static function fast_texts($state, $total, $eta, $blocked) {
        $status   = (string) $state['status'];
        $checked  = (int) $state['checked'];
        $found    = (int) $state['found'];
        $none     = (int) $state['none'];
        $failed   = (int) $state['failed'];
        $settings = admin_url('admin.php?page=turnkeydir-dashboard&tab=settings&subtab=integrations');
        $text     = array('title' => '', 'counts' => '', 'eta' => '', 'note' => '', 'link' => '', 'link_label' => '');
        if (!in_array($status, array('running', 'paused', 'done', 'stopped'), true)) {
            return $text;
        }

        $counts = array(
            'done' === $status || 'stopped' === $status
                /* translators: %s: number of listings */
                ? sprintf(_n('%s listing checked', '%s listings checked', $checked, 'turnkey-directories'), number_format_i18n($checked))
                /* translators: 1: number of listings checked, 2: number of listings to check */
                : sprintf(_n('%1$s of %2$s listing checked', '%1$s of %2$s listings checked', $total, 'turnkey-directories'), number_format_i18n($checked), number_format_i18n($total)),
            /* translators: %s: number of street-view photos */
            sprintf(_n('%s street-view photo found', '%s street-view photos found', $found, 'turnkey-directories'), number_format_i18n($found)),
            /* translators: %s: number of listings */
            sprintf(_n('%s with no street view nearby', '%s with no street view nearby', $none, 'turnkey-directories'), number_format_i18n($none)),
        );
        if ($failed > 0 && in_array($status, array('running', 'paused'), true)) {
            /* translators: %s: number of listings Mapillary couldn't answer for; the hourly job tries them again */
            $counts[] = sprintf(_n('%s to try again later', '%s to try again later', $failed, 'turnkey-directories'), number_format_i18n($failed));
        }
        $text['counts'] = wp_sprintf('%l', $counts) . '.';
        $answer         = '' !== (string) $state['last_error']
            /* translators: %s: the street-view search's last error (in English): Mapillary's message, e.g. "Service Unavailable (HTTP 503, code 2)", or a connection error */
            ? ' ' . sprintf(__('Last error: %s', 'turnkey-directories'), (string) $state['last_error'])
            : '';

        if ('running' === $status) {
            $text['title'] = 'recheck' === $state['mode']
                ? __('Checking street-view photos again', 'turnkey-directories')
                : __('Finding street-view photos', 'turnkey-directories');
            if ($eta > 0 && $eta < MINUTE_IN_SECONDS) {
                $text['eta'] = __('Less than a minute left.', 'turnkey-directories');
            } elseif ($eta > 0) {
                /* translators: %s: time left, e.g. "35 mins" */
                $text['eta'] = sprintf(__('About %s left.', 'turnkey-directories'), human_time_diff(0, $eta));
            }
            $text['note'] = $blocked
                ? __('Your server blocks the background requests this search uses, so it only moves on when WordPress runs its scheduled tasks (on site visits) or while a TurnKey Directories page is open.', 'turnkey-directories')
                : __('This runs in the background, also when you leave this page or log out.', 'turnkey-directories');
            if (!$blocked && (int) $state['backoff_until'] > time()) {
                /* translators: %s: time until the next attempt, e.g. "2 mins" */
                $text['note'] = sprintf(__('Mapillary is busy or can\'t be reached. Trying again in about %s — this carries on by itself.', 'turnkey-directories'), human_time_diff(time(), (int) $state['backoff_until'])) . $answer;
            }
        } elseif ('paused' === $status) {
            if ('auth' === $state['pause_reason']) {
                $text['title']      = __('Street-view search paused: Mapillary refused the token', 'turnkey-directories');
                $text['note']       = __('Check the Mapillary token in Settings, then press Resume. Otherwise the search tries again by itself in a few hours.', 'turnkey-directories');
                $text['link']       = $settings;
                $text['link_label'] = __('Open Mapillary settings', 'turnkey-directories');
            } elseif (in_array($state['pause_reason'], array('rate', 'errors'), true)) {
                $text['title'] = __('Street-view search paused', 'turnkey-directories');
                $text['note']  = __('Mapillary is busy or can\'t be reached. The search carries on by itself.', 'turnkey-directories');
                if ((int) $state['pause_until'] > time()) {
                    /* translators: %s: time until the search carries on, e.g. "25 mins" */
                    $text['note'] = sprintf(__('Mapillary is busy or can\'t be reached. The search carries on by itself in about %s.', 'turnkey-directories'), human_time_diff(time(), (int) $state['pause_until']));
                }
                $text['note'] .= $answer;
            } else {
                $text['title'] = __('Street-view search paused', 'turnkey-directories');
                $text['note']  = __('Press Resume to carry on. Until then new listings are still checked in the background, more slowly.', 'turnkey-directories');
            }
        } elseif ('done' === $status) {
            $text['title'] = __('Street-view search finished', 'turnkey-directories');
            if ($failed > 0) {
                /* translators: %s: number of listings */
                $text['note'] = sprintf(_n('%s listing could not be checked; it is tried again automatically later.', '%s listings could not be checked; they are tried again automatically later.', $failed, 'turnkey-directories'), number_format_i18n($failed));
            }
        } else {
            $text['title']      = __('Street-view search stopped', 'turnkey-directories');
            $text['note']       = __('Mapillary was switched off or its token was removed.', 'turnkey-directories');
            $text['link']       = $settings;
            $text['link_label'] = __('Open Mapillary settings', 'turnkey-directories');
        }
        return $text;
    }

    /**
     * AJAX turnkeydir_mapillary_fast_status (nonce turnkeydir_mapillary_fast,
     * manage_options): the search's progress (fast_payload()). When the
     * search has stalled (no slice for 45 seconds: loopbacks blocked, no
     * WP-Cron), this request works on it for 8 seconds first, so it keeps
     * going while an admin page is open.
     */
    public static function ajax_fast_status() {
        if (!check_ajax_referer(self::FAST_NONCE, 'nonce', false)) {
            wp_send_json_error(array('message' => __('Your session has expired. Reload the page.', 'turnkey-directories')), 403);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'turnkey-directories')), 403);
        }
        $state = self::fast_load();
        if ('queued' === $state['status']) {
            self::start_queued_pass($state);
        } elseif ('paused' === $state['status'] && (int) $state['pause_until'] > 0 && (int) $state['pause_until'] <= time()) {
            self::fast_resume_state($state);
            self::fast_put($state);
            self::fast_loopback_reset();
        }
        if ('running' === $state['status'] && time() - (int) $state['last_tick'] > self::FAST_STALL_POLL && self::fast_slice(self::FAST_POLL_SLICE)) {
            self::fast_continue();
        }
        wp_send_json_success(self::fast_payload(!empty($_POST['with_stats']))); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
    }

    /**
     * AJAX turnkeydir_mapillary_fast_control (nonce turnkeydir_mapillary_fast,
     * manage_options): op = start (mode missing|recheck), pause, resume,
     * dismiss (the finished or stopped search's panel) or dismiss_no_token.
     * Answers with fast_payload() plus message / message_type for the panel
     * (or, on Manage Listings, its notice).
     */
    public static function ajax_fast_control() {
        if (!check_ajax_referer(self::FAST_NONCE, 'nonce', false)) {
            wp_send_json_error(array('message' => __('Your session has expired. Reload the page.', 'turnkey-directories')), 403);
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'turnkey-directories')), 403);
        }
        $op      = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';
        $message = '';
        $type    = 'info';
        $state   = self::fast_load();

        switch ($op) {
            case 'start':
                $mode    = isset($_POST['mode']) && 'recheck' === sanitize_key(wp_unslash($_POST['mode'])) ? 'recheck' : 'missing';
                $started = self::start_fast_pass('recheck' === $mode ? 'refresh' : 'manual', $mode);
                if (is_wp_error($started)) {
                    $message = $started->get_error_message();
                    $type    = 'error';
                } elseif ('nothing' === $started) {
                    $message = 'recheck' === $mode
                        ? __('No listing has a map location yet, so there is nothing to check.', 'turnkey-directories')
                        : __('Every listing with a map location has already been checked for a street-view photo. New and imported listings are checked automatically.', 'turnkey-directories');
                }
                break;
            case 'pause':
                self::pause_fast_pass();
                break;
            case 'resume':
                if ('paused' === $state['status']) {
                    if ('' === self::token()) {
                        $message = __('Street view is off: add a Mapillary token in Settings first, then try again.', 'turnkey-directories');
                        $type    = 'error';
                        break;
                    }
                    delete_transient(self::REFRESH_PAUSE);
                    self::fast_resume_state($state);
                    self::fast_put($state);
                    self::fast_loopback_reset();
                    wp_clear_scheduled_hook(self::FAST_WATCHDOG_HOOK); // It may wait for the end of a pause.
                    self::schedule_fast_watchdog();
                    self::fast_spawn($state);
                }
                break;
            case 'dismiss':
                // Pause/Resume must remain reachable in Settings.
                if (in_array($state['status'], array('done', 'stopped'), true)) {
                    $state['dismissed'] = 1;
                    self::fast_put($state);
                }
                break;
            case 'dismiss_no_token':
                delete_option(self::FAST_NO_TOKEN_OPTION);
                break;
            default:
                wp_send_json_error(array('message' => __('Unknown request.', 'turnkey-directories')), 400);
        }

        $payload                 = self::fast_payload(false);
        $payload['message']      = $message;
        $payload['message_type'] = $type;
        if ('error' === $type && '' === $payload['text']['link'] && '' === self::token()) {
            // Street view is off: the notice links to where it is switched on.
            $payload['text']['link']       = admin_url('admin.php?page=turnkeydir-dashboard&tab=settings&subtab=integrations');
            $payload['text']['link_label'] = __('Open Mapillary settings', 'turnkey-directories');
        }
        wp_send_json_success($payload);
    }

    /**
     * Load the progress script and style on the plugin's admin screens
     * (never on the full-screen setup wizard): while the Settings panel has
     * something to show (fast_panel_visible()), when the "add a token"
     * notice is due, and on the Listings and Settings tabs (their buttons
     * start a search). Only Settings > Integrations shows the panel; on the
     * other screens the script polls slowly, which nudges a stalled search.
     * Registered on every plugin screen.
     */
    public static function enqueue_fast_assets() {
        if (!current_user_can('manage_options') || !function_exists('get_current_screen')) {
            return;
        }
        $screen = get_current_screen();
        if (!$screen || false === strpos((string) $screen->id, 'turnkeydir') || 'admin_page_turnkeydir-wizard' === $screen->id) {
            return;
        }
        $handle = 'turnkeydir-mapillary-progress';
        $js     = 'admin/js/turnkeydir-mapillary-progress.js';
        $css    = 'admin/css/turnkeydir-mapillary-progress.css';
        wp_register_script($handle, TURNKEYDIR_PLUGIN_URL . $js, array('jquery'), turnkeydir_asset_version($js), true);
        wp_register_style($handle, TURNKEYDIR_PLUGIN_URL . $css, array(), turnkeydir_asset_version($css));

        $state = self::fast_peek();
        $tab   = function_exists('turnkeydir_admin_current_tab') ? turnkeydir_admin_current_tab() : '';
        $need  = self::fast_panel_visible($state) || self::fast_no_token_visible() || 'queued' === $state['status']
            || in_array($tab, array('listings', 'settings'), true);
        if (!$need) {
            return;
        }
        wp_localize_script($handle, 'turnkeydirMapillaryFast', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'settings_url' => admin_url('admin.php?page=turnkeydir-dashboard&tab=settings&subtab=integrations'),
            'nonce'    => wp_create_nonce(self::FAST_NONCE),
            'state'    => self::fast_payload(false),
            'i18n'     => array(
                'error' => __('That didn\'t work. Please try again.', 'turnkey-directories'),
            ),
        ));
        wp_enqueue_script($handle);
        wp_enqueue_style($handle);
        self::$fast_assets = true;
    }

    /**
     * The progress panel inside Settings > Integrations. Every control is
     * a plain button because this card is inside the settings form.
     *
     * @since 3.1.5
     */
    public static function render_fast_panel() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $p      = self::fast_payload(false);
        $t      = $p['text'];
        $status = $p['status'];
        ?>
        <div id="tkd-mapillary-fast" class="tkd-fast-panel tkd-fast-notice is-<?php echo esc_attr($p['type']); ?><?php echo $p['visible'] ? '' : ' tkd-fast-idle'; ?>" data-status="<?php echo esc_attr($status); ?>"<?php echo $p['visible'] ? '' : ' hidden'; ?>>
            <p class="tkd-fast-head">
                <strong class="tkd-fast-title" role="status"><?php echo esc_html($t['title']); ?></strong>
                <span class="tkd-fast-percent"><?php echo $p['visible'] && 'stopped' !== $status ? esc_html($p['percent'] . '%') : ''; ?></span>
            </p>
            <progress class="tkd-fast-progress" max="100" value="<?php echo esc_attr($p['percent']); ?>" aria-label="<?php esc_attr_e('Street-view search progress', 'turnkey-directories'); ?>"></progress>
            <p class="tkd-fast-counts"<?php echo '' === $t['counts'] ? ' hidden' : ''; ?>><?php echo esc_html($t['counts']); ?></p>
            <p class="tkd-fast-eta"<?php echo '' === $t['eta'] ? ' hidden' : ''; ?>><?php echo esc_html($t['eta']); ?></p>
            <p class="tkd-fast-note"<?php echo '' === $t['note'] ? ' hidden' : ''; ?>><?php echo esc_html($t['note']); ?></p>
            <p class="tkd-fast-message" aria-live="polite" hidden></p>
            <p class="tkd-fast-actions">
                <button type="button" class="button" data-tkd-fast-op="pause"<?php echo 'running' === $status ? '' : ' hidden'; ?>><?php esc_html_e('Pause', 'turnkey-directories'); ?></button>
                <button type="button" class="button button-primary" data-tkd-fast-op="resume"<?php echo 'paused' === $status ? '' : ' hidden'; ?>><?php esc_html_e('Resume', 'turnkey-directories'); ?></button>
                <button type="button" class="button" data-tkd-fast-op="dismiss"<?php echo in_array($status, array('done', 'stopped'), true) ? '' : ' hidden'; ?>><?php esc_html_e('Dismiss', 'turnkey-directories'); ?></button>
            </p>
        </div>
        <?php
    }

    /**
     * The dismissible "add a token" notice after an import without one, on
     * the screens enqueue_fast_assets() chose. The search's progress shows
     * only in Settings > Integrations (render_fast_panel()), never at the
     * top of a screen.
     */
    public static function fast_admin_notices() {
        if (!self::$fast_assets || !current_user_can('manage_options')) {
            return;
        }
        if (self::fast_no_token_visible()) {
            $enabled = (bool) get_option('turnkeydir_mapillary_enable', false);
            $saved   = '' !== (string) turnkeydir_get_secret('turnkeydir_mapillary_client_token', '');
            ?>
            <div id="tkd-mapillary-no-token" class="notice notice-warning inline tkd-fast-no-token">
                <p>
                    <strong><?php esc_html_e('TurnKey Directories:', 'turnkey-directories'); ?></strong>
                    <?php
                    echo esc_html($saved && !$enabled
                        ? __('Switch Mapillary on to show street-view listings first.', 'turnkey-directories')
                        : __('Add a Mapillary token to show street-view listings first.', 'turnkey-directories'));
                    ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=turnkeydir-dashboard&tab=settings&subtab=integrations')); ?>"><?php esc_html_e('Open Mapillary settings', 'turnkey-directories'); ?></a>
                    <button type="button" class="button" data-tkd-fast-op="dismiss_no_token"><?php esc_html_e('Dismiss', 'turnkey-directories'); ?></button>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Problems that stop photo links from being renewed, shown on the
     * plugin's own admin screens until they are fixed (not on the
     * full-screen setup wizard, which has its own Mapillary step).
     */
    public static function admin_notices() {
        if (!current_user_can('manage_options') || !function_exists('get_current_screen')) {
            return;
        }
        $screen = get_current_screen();
        if (!$screen || false === strpos((string) $screen->id, 'turnkeydir') || 'admin_page_turnkeydir-wizard' === $screen->id) {
            return;
        }

        $settings = esc_url(admin_url('admin.php?page=turnkeydir-dashboard&tab=settings&subtab=integrations'));
        $state    = self::refresh_state();
        $message  = '';
        $type     = 'warning';
        $fast     = self::fast_peek();
        // The panel says it on Settings > Integrations (settings.php opens
        // that sub-tab only from ?subtab=integrations; Settings without a
        // sub-tab opens Appearance, where the panel is hidden).
        $subtab   = isset($_GET['subtab']) && is_scalar($_GET['subtab']) ? sanitize_key(wp_unslash($_GET['subtab'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check (which Settings sub-tab opens); no state change.
        $settings_auth = function_exists('turnkeydir_admin_current_tab') && 'settings' === turnkeydir_admin_current_tab()
            && 'integrations' === $subtab
            && 'paused' === $fast['status'] && 'auth' === $fast['pause_reason'];

        if ('' === self::token()) {
            // One box about the missing token: while the shorter "add a
            // token" notice after an import shows on this screen, this one
            // waits until it is dismissed.
            $count = self::$fast_assets && self::fast_no_token_visible() ? 0 : self::live_signed_link_count();
            if ($count > 0) {
                $message = sprintf(
                    /* translators: 1: number of listings, 2: settings URL */
                    _n(
                        'Street-view photo links expire about 30 days after Mapillary hands them out, and Mapillary is switched off or has no client token, so they can\'t be renewed. The photo on %1$s listing will disappear (without a broken image) when its link expires. <a href="%2$s">Add a Mapillary client token</a> to keep it.',
                        'Street-view photo links expire about 30 days after Mapillary hands them out, and Mapillary is switched off or has no client token, so they can\'t be renewed. The photos on %1$s listings will disappear (without broken images) as their links expire. <a href="%2$s">Add a Mapillary client token</a> to keep them.',
                        $count,
                        'turnkey-directories'
                    ),
                    number_format_i18n($count),
                    $settings
                );
            }
        } elseif ('auth_error' === $state['status'] && !$settings_auth) {
            $type    = 'error';
            $message = sprintf(
                /* translators: %s: settings URL */
                __('Mapillary rejected the client token, so street-view photo links can\'t be renewed and photos will disappear as their links expire. <a href="%s">Check the Mapillary client token</a>.', 'turnkey-directories'),
                $settings
            );
        } elseif (self::cron_stalled($state, 3 * DAY_IN_SECONDS)) {
            $message = __('WordPress background tasks (WP-Cron) don\'t seem to run on this site, so street-view photo links are only renewed while an administrator has the dashboard open. Photos can disappear when their links expire. Ask your host to enable WP-Cron or to run it from a system cron job.', 'turnkey-directories');
        }

        if ('' !== $message) {
            printf(
                '<div class="notice notice-%1$s"><p><strong>%2$s</strong> %3$s</p></div>',
                esc_attr($type),
                esc_html__('TurnKey Directories:', 'turnkey-directories'),
                wp_kses($message, array('a' => array('href' => array())))
            );
        }
    }

    /**
     * Listings showing a street-view photo whose link is still valid
     * (cached for 12 hours).
     *
     * @return int
     */
    private static function live_signed_link_count() {
        $count = get_transient('turnkeydir_mapillary_signed_count');
        if (false === $count) {
            global $wpdb;
            $table  = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
            $expiry = "CAST(CONV(SUBSTRING_INDEX(SUBSTRING_INDEX(mapillary_image_url, 'oe=', -1), '&', 1), 16, 10) AS UNSIGNED)";
            $count  = (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$table} WHERE mapillary_image_url LIKE '%fbcdn.net%oe=%' AND {$expiry} > " . (time() + self::MIN_VALIDITY)
            );
            set_transient('turnkeydir_mapillary_signed_count', $count, 12 * HOUR_IN_SECONDS);
        }
        return (int) $count;
    }

    /**
     * One line for the Settings > Mapillary card.
     *
     * @return string Plain text.
     */
    public static function refresh_status_text() {
        if ('' === self::token()) {
            return '';
        }
        $state = self::refresh_state();
        if ('auth_error' === $state['status']) {
            return __('Automatic renewal of street-view photo links is paused: Mapillary rejected the client token.', 'turnkey-directories');
        }
        if (empty($state['at'])) {
            return __('Street-view photo links are renewed automatically in the background before they expire.', 'turnkey-directories');
        }
        $total = (int) $state['total_renewed'];
        return sprintf(
            /* translators: 1: time since the last run, e.g. "5 mins", 2: number of links renewed in total */
            _n(
                'Street-view photo links are renewed automatically before they expire. Last check: %1$s ago; %2$s link renewed so far.',
                'Street-view photo links are renewed automatically before they expire. Last check: %1$s ago; %2$s links renewed so far.',
                $total,
                'turnkey-directories'
            ),
            human_time_diff((int) $state['at']),
            number_format_i18n($total)
        );
    }

    /**
     * LiteSpeed Cache: keep a page in the cache no longer than its photo
     * links stay valid (sites can raise the default TTL above our margin),
     * and only 6 hours when a photo was left out because its link had
     * expired, so the page picks up the renewed photo soon.
     */
    public static function apply_page_cache_ttl() {
        // A left-out photo only comes back if the renewal job can run.
        $renewing = self::$dropped_expired && '' !== self::token();
        if (is_admin() || (!$renewing && 0 === self::$min_expiry)) {
            return;
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own API.
        $configured = (int) apply_filters('litespeed_conf', 'cache-ttl_pub');
        if ($configured <= 0) {
            return; // LiteSpeed Cache is not active.
        }
        $wanted = $renewing ? 6 * HOUR_IN_SECONDS : self::$min_expiry - time() - DAY_IN_SECONDS;
        $wanted = max(HOUR_IN_SECONDS, (int) $wanted);
        if ($wanted < $configured) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own API.
            do_action('litespeed_control_set_ttl', $wanted);
        }
    }

} // End class TURNKEYDIR_Mapillary_API

add_action(TURNKEYDIR_Mapillary_API::WARM_HOOK, array('TURNKEYDIR_Mapillary_API', 'process_warm_queue'));
add_action(TURNKEYDIR_Mapillary_API::REFRESH_HOOK, array('TURNKEYDIR_Mapillary_API', 'cron_refresh'), 10, 0);
add_action(TURNKEYDIR_Mapillary_API::REFRESH_MORE_HOOK, array('TURNKEYDIR_Mapillary_API', 'cron_refresh'), 10, 0);
add_filter('heartbeat_send', array('TURNKEYDIR_Mapillary_API', 'heartbeat_refresh'), 10, 1);
add_action('admin_notices', array('TURNKEYDIR_Mapillary_API', 'admin_notices'));
add_action('wp_footer', array('TURNKEYDIR_Mapillary_API', 'apply_page_cache_ttl'), 999);
add_action('add_option_turnkeydir_mapillary_client_token', array('TURNKEYDIR_Mapillary_API', 'settings_changed'), 10, 0);
add_action('update_option_turnkeydir_mapillary_client_token', array('TURNKEYDIR_Mapillary_API', 'settings_changed'), 10, 0);
add_action('update_option_turnkeydir_mapillary_enable', array('TURNKEYDIR_Mapillary_API', 'settings_changed'), 10, 0);
// The first save of Settings (or the wizard) adds the switch after the token:
// only then does the token count.
add_action('add_option_turnkeydir_mapillary_enable', array('TURNKEYDIR_Mapillary_API', 'settings_changed'), 10, 0);

// Fast street-view search: start after imports (after the image tiers are
// worked out at priority 20) and after the one-time image update, keep it
// going (loopback worker, watchdog), progress panel and its AJAX.
add_action('turnkeydir_post_import_complete', array('TURNKEYDIR_Mapillary_API', 'on_import_complete'), 30, 0);
add_action('turnkeydir_image_tiers_ready', array('TURNKEYDIR_Mapillary_API', 'on_tiers_ready'), 10, 0);
add_action('wp_ajax_' . TURNKEYDIR_Mapillary_API::FAST_TICK_ACTION, array('TURNKEYDIR_Mapillary_API', 'ajax_fast_tick'));
add_action('wp_ajax_nopriv_' . TURNKEYDIR_Mapillary_API::FAST_TICK_ACTION, array('TURNKEYDIR_Mapillary_API', 'ajax_fast_tick'));
add_action(TURNKEYDIR_Mapillary_API::FAST_WATCHDOG_HOOK, array('TURNKEYDIR_Mapillary_API', 'fast_watchdog'), 10, 0);
add_action('wp_ajax_turnkeydir_mapillary_fast_status', array('TURNKEYDIR_Mapillary_API', 'ajax_fast_status'));
add_action('wp_ajax_turnkeydir_mapillary_fast_control', array('TURNKEYDIR_Mapillary_API', 'ajax_fast_control'));
add_action('admin_enqueue_scripts', array('TURNKEYDIR_Mapillary_API', 'enqueue_fast_assets'), 10, 0);
add_action('admin_notices', array('TURNKEYDIR_Mapillary_API', 'fast_admin_notices'));
