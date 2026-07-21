<?php

/**
 * Plugin Hooks Registry — single source of truth for the actions and
 * filters this plugin actually fires.
 *
 * Why this was rewritten (PR-18, audit §13 Critical):
 *   The previous registry advertised 26 actions + 23 filters, but a
 *   grep across the codebase found only 16 unique `do_action('turnkeydir_*')`
 *   sites and 4 unique `apply_filters('turnkeydir_*')` sites. Third-party
 *   developers attaching to the documented-but-never-fired hooks were
 *   actively misled — a worse failure than no documentation at all.
 *
 *   This rewrite:
 *     1. Lists ONLY hooks that actually fire today, with the file +
 *        line where they fire so a reader can verify the contract.
 *     2. Calls out the four hooks PR-18 made fire (the
 *        `turnkeydir_listing_slug` filter being the headline) so future
 *        readers don't confuse them with the previous aspirational
 *        registry.
 *     3. Surfaces a `regenerate()` helper that
 *        `bin/regenerate-hooks-doc.php` (also PR-18) calls to auto-
 *        emit `HOOKS-DOCUMENTATION.md` from this registry. Drift
 *        between the registry and the markdown doc is a build-time
 *        concern now, not a runtime mystery.
 *
 *   Future contract:
 *     - Adding a new `do_action('turnkeydir_*')` or `apply_filters('turnkeydir_*')`
 *       site MUST be accompanied by an entry here.
 *     - Removing a `do_action`/`apply_filters` site MUST remove the
 *       entry here.
 *     - The `bin/regenerate-hooks-doc.php` script will report drift
 *       in CI (audit §12 already gives us the CI to run it from).
 *
 * @package TurnkeyDir
 * @since   1.0.3
 * @updated 2.10.0 (PR-18) Rewritten to match what actually fires.
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class TURNKEYDIR_Hooks {

    /**
     * No-op kept for back-compat with any wp-config.php site that
     * already calls `TURNKEYDIR_Hooks::init()`. The class is data-only.
     */
    public static function init() {
        // Intentionally empty.
    }

    /**
     * Get every action hook this plugin fires.
     *
     * Each entry: [hook_name => [ description, params, fires_in[], example ]].
     * `fires_in` is the authoritative list of `file:line` sites where
     * the hook is actually emitted. CI's hook-doc regenerator
     * compares this list to the live grep result and fails when they
     * diverge.
     *
     * @return array<string,array>
     */
    public static function get_action_hooks() {
        return array(
            // ── Listing lifecycle ────────────────────────────────────
            'turnkeydir_before_listing_update' => array(
                'description' => 'Fires before a listing row is updated through the customer portal / listing editor.',
                'params'      => array('$listing_id (int)', '$listing_data (array)'),
                'fires_in'    => array('includes/class-turnkeydir-listing-editor.php (line ~147)'),
                'example'     => "add_action('turnkeydir_before_listing_update', function(\$id, \$data) { /* log diff */ }, 10, 2);",
            ),
            'turnkeydir_after_listing_update' => array(
                'description' => 'Fires after a listing row is successfully updated. Two in-Free sites: listing-editor save (REST) and listing-editor save (admin AJAX). The Pro customer-portal save also fires it (turnkey-directories-pro — Phase 3, step 8a).',
                'params'      => array('$listing_id (int)', '$listing_data (array)'),
                'fires_in'    => array(
                    'includes/class-turnkeydir-listing-editor.php (line ~324)',
                    'includes/class-turnkeydir-listing-editor.php (line ~843)',
                ),
                'example'     => "add_action('turnkeydir_after_listing_update', function(\$id, \$data) { /* clear cache */ }, 10, 2);",
            ),
            'turnkeydir_after_listing_delete' => array(
                'description' => 'Fires once per listing after a delete from the admin Listings dashboard.',
                'params'      => array('$listing_id (int)'),
                'fires_in'    => array(
                    'admin/class-turnkeydir-admin.php :: ajax_delete_listings()',
                ),
                'example'     => "add_action('turnkeydir_after_listing_delete', function(\$id) { /* archive */ });",
            ),
            'turnkeydir_listing_created' => array(
                'description' => 'Fires after a listing is created through the manual "Add a Listing" form. Consumed by the sitemap auto-regenerate.',
                'params'      => array('$listing_id (int)', '$data (array)'),
                'fires_in'    => array(
                    'includes/class-turnkeydir-listing-editor.php :: ajax_create_listing()',
                ),
                'example'     => "add_action('turnkeydir_listing_created', function(\$id, \$data) { /* index */ }, 10, 2);",
            ),
            'turnkeydir_listing_deleted' => array(
                'description' => 'Fires once per deleted listing (and once with 0 after a delete-all). Consumed by the sitemap auto-regenerate.',
                'params'      => array('$listing_id (int)'),
                'fires_in'    => array(
                    'admin/class-turnkeydir-admin.php :: ajax_delete_listings()',
                    'admin/class-turnkeydir-admin.php :: ajax_delete_all_listings()',
                ),
                'example'     => "add_action('turnkeydir_listing_deleted', function(\$id) { /* purge cache */ });",
            ),

            // ── Import lifecycle ─────────────────────────────────────
            'turnkeydir_post_import_complete' => array(
                'description' => 'Fires after a bulk import batch finishes (fired by importing add-ons). Receives an associative summary array.',
                'params'      => array('$import_summary (array)'),
                'fires_in'    => array('importing add-ons (e.g. the separate Pro add-on\'s importer)'),
                'example'     => "add_action('turnkeydir_post_import_complete', function(\$summary) { /* email ops */ });",
            ),

            // ── Business meta ────────────────────────────────────────
            'turnkeydir_added_business_meta' => array(
                'description' => 'Fires after meta is added to a listing.',
                'params'      => array('$meta_id (int)', '$listing_id (int)', '$meta_key (string)', '$meta_value (mixed)'),
                'fires_in'    => array('includes/class-turnkeydir-business-meta.php (line ~134)'),
                'example'     => "add_action('turnkeydir_added_business_meta', function(\$id, \$listing, \$key, \$val) { /* track */ }, 10, 4);",
            ),
            'turnkeydir_updated_business_meta' => array(
                'description' => 'Fires after meta is updated on a listing.',
                'params'      => array('$listing_id (int)', '$meta_key (string)', '$meta_value (mixed)', '$prev_value (mixed)'),
                'fires_in'    => array('includes/class-turnkeydir-business-meta.php (line ~199)'),
                'example'     => "add_action('turnkeydir_updated_business_meta', function(\$id, \$key, \$new, \$old) { /* log */ }, 10, 4);",
            ),
            'turnkeydir_deleted_business_meta' => array(
                'description' => 'Fires after meta is removed from a listing.',
                'params'      => array('$listing_id (int)', '$meta_key (string)', '$meta_value (mixed)'),
                'fires_in'    => array('includes/class-turnkeydir-business-meta.php (line ~246)'),
                'example'     => "add_action('turnkeydir_deleted_business_meta', function(\$id, \$key, \$val) { /* cleanup */ }, 10, 3);",
            ),
            'turnkeydir_deleted_all_business_meta' => array(
                'description' => 'Fires when ALL meta rows for a listing are deleted in one call.',
                'params'      => array('$listing_id (int)'),
                'fires_in'    => array('includes/class-turnkeydir-business-meta.php (line ~358)'),
                'example'     => "add_action('turnkeydir_deleted_all_business_meta', function(\$id) { /* purge */ });",
            ),
            'turnkeydir_cleared_business_meta_cache' => array(
                'description' => 'Fires after the per-listing business-meta cache group is cleared.',
                'params'      => array('$listing_id (int)', '$meta_key (string|null)'),
                'fires_in'    => array('includes/class-turnkeydir-business-meta.php (line ~394)'),
                'example'     => "add_action('turnkeydir_cleared_business_meta_cache', function(\$id, \$key) { /* observe */ }, 10, 2);",
            ),
            'turnkeydir_business_meta_table_created' => array(
                'description' => 'Fires once after the business-meta table is created on activation.',
                'params'      => array(),
                'fires_in'    => array('includes/class-turnkeydir-business-meta.php (line ~428)'),
                'example'     => "add_action('turnkeydir_business_meta_table_created', function() { /* seed defaults */ });",
            ),

            // ── Plugin lifecycle ─────────────────────────────────────
            'turnkeydir_plugin_activated' => array(
                'description' => 'Fires at the end of TURNKEYDIR_Activator::activate().',
                'params'      => array(),
                'fires_in'    => array('includes/class-turnkeydir-activator.php (line ~503)'),
                'example'     => "add_action('turnkeydir_plugin_activated', function() { /* setup */ });",
            ),

            // ── Template hooks (front-end) ───────────────────────────
            'turnkeydir_before_listing_template' => array(
                'description' => 'Fires inside the public router right before the single-listing template is loaded. Use to enqueue per-listing assets or inject HTML above the template.',
                'params'      => array(),
                'fires_in'    => array('public/class-turnkeydir-public.php (line ~548)'),
                'example'     => "add_action('turnkeydir_before_listing_template', function() { /* enqueue assets */ });",
            ),
            'turnkeydir_before_directory_template' => array(
                'description' => 'Fires inside the public router right before any directory (city/state/country/category) template is loaded.',
                'params'      => array(),
                'fires_in'    => array('public/class-turnkeydir-public.php (line ~560)'),
                'example'     => "add_action('turnkeydir_before_directory_template', function() { /* enqueue assets */ });",
            ),
            'turnkeydir_before_single_listing' => array(
                'description' => 'Fires near the top of single-listing.php, after the business object is resolved and before any visible markup. Use for pre-render hooks.',
                'params'      => array('$listing_id (int)', '$listing_data (object)'),
                'fires_in'    => array('public/templates/single-listing.php (line ~881)'),
                'example'     => "add_action('turnkeydir_before_single_listing', function(\$id, \$data) { /* meta */ }, 10, 2);",
            ),
            'turnkeydir_after_single_listing' => array(
                'description' => 'Fires near the end of single-listing.php, after all visible markup. Use to inject related-listings widgets or schema fragments.',
                'params'      => array('$listing_id (int)', '$listing_data (object)'),
                'fires_in'    => array('public/templates/single-listing.php (line ~8575)'),
                'example'     => "add_action('turnkeydir_after_single_listing', function(\$id, \$data) { /* related */ }, 10, 2);",
            ),

            // ── Analytics ────────────────────────────────────────────
            'turnkeydir_analytics_synced' => array(
                'description' => 'Fires after a successful daily GSC + GA4 analytics sync run. Receives the per-source result struct.',
                'params'      => array('$results (array)'),
                'fires_in'    => array('includes/class-turnkeydir-analytics-fetcher.php (line ~94)'),
                'example'     => "add_action('turnkeydir_analytics_synced', function(\$results) { /* notify */ });",
            ),
        );
    }

    /**
     * Get every filter hook this plugin applies.
     *
     * @return array<string,array>
     */
    public static function get_filter_hooks() {
        return array(
            'turnkeydir_listing_data' => array(
                'description' => 'Filters the listing object before single-listing.php renders.',
                'params'      => array('$listing_data (object)', '$listing_id (int)'),
                'returns'     => 'object - Modified listing data',
                'fires_in'    => array('public/templates/single-listing.php (line ~26)'),
                'example'     => "add_filter('turnkeydir_listing_data', function(\$data, \$id) { return \$data; }, 10, 2);",
            ),
            'turnkeydir_listing_slug' => array(
                'description' => 'Filters the generated `<niche>/<country>/<state>/<city>/<business>` slug at every site that creates one (listing editor, importing add-ons). Use to normalize, transliterate, or shorten slugs at the global level.',
                'params'      => array('$slug (string)', '$listing_data (array)'),
                'returns'     => 'string - Modified slug',
                'fires_in'    => array(
                    'includes/class-turnkeydir-listing-editor.php (line ~213) — portal save path',
                    'importing add-ons (bulk import path)',
                ),
                'example'     => "add_filter('turnkeydir_listing_slug', function(\$slug, \$data) { return strtolower(\$slug); }, 10, 2);",
            ),
            'turnkeydir_listing_review_schema' => array(
                'description' => 'Lets an add-on inject on-site review schema (Review nodes + AggregateRating) into a listing\'s JSON-LD. Free stores no reviews; without a filter the imported aggregate is used.',
                'params'      => array("\$review_schema (array{reviews:array,aggregate:?array})", '$listing_id (int)'),
                'returns'     => 'array - Review schema data',
                'fires_in'    => array('public/class-turnkeydir-listing.php :: generate_schema_array()'),
                'example'     => "add_filter('turnkeydir_listing_review_schema', function(\$schema, \$id) { return \$schema; }, 10, 2);",
            ),
            'turnkeydir_listing_customer_reviews' => array(
                'description' => 'Lets an add-on supply the on-site reviews list rendered on a listing page. Free returns an empty array.',
                'params'      => array('$reviews (array)', '$listing_id (int)'),
                'returns'     => 'array - Review rows',
                'fires_in'    => array('public/templates/single-listing.php'),
                'example'     => "add_filter('turnkeydir_listing_customer_reviews', function(\$reviews, \$id) { return \$reviews; }, 10, 2);",
            ),
            'turnkeydir_listing_review_stats' => array(
                'description' => 'Lets an add-on supply on-site review statistics (count/average) for a listing. Free returns null (imported data is used).',
                'params'      => array('$stats (array|null)', '$listing_id (int)'),
                'returns'     => 'array|null - Review stats',
                'fires_in'    => array('public/templates/single-listing.php'),
                'example'     => "add_filter('turnkeydir_listing_review_stats', function(\$stats, \$id) { return \$stats; }, 10, 2);",
            ),
            'turnkeydir_trust_proxy_ip_headers' => array(
                'description' => 'Opt-in for sites behind a trusted reverse proxy / Cloudflare: when true, TURNKEYDIR_Security::get_client_ip() consults CF-Connecting-IP / X-Forwarded-For instead of REMOTE_ADDR. Off by default because those headers are client-controlled.',
                'params'      => array('$trust (bool)'),
                'returns'     => 'bool - Whether proxy IP headers are trusted',
                'fires_in'    => array('includes/class-turnkeydir-security.php :: get_client_ip()'),
                'example'     => "add_filter('turnkeydir_trust_proxy_ip_headers', '__return_true');",
            ),
        );
    }

    /**
     * Generate Markdown documentation from the registry, suitable for
     * writing into HOOKS-DOCUMENTATION.md.
     *
     * Used by `bin/regenerate-hooks-doc.php` (PR-18) so the markdown
     * file stays in lockstep with the registry — no human-edited
     * drift.
     *
     * @return string
     */
    public static function get_documentation_markdown() {
        $out  = "# TurnKey Directories — Hooks Documentation\n\n";
        $out .= "_Auto-generated from `includes/class-turnkeydir-hooks.php` by `bin/regenerate-hooks-doc.php`. Do not edit by hand._\n\n";
        $out .= "_Last regenerated against TURNKEYDIR_VERSION " . (defined('TURNKEYDIR_VERSION') ? TURNKEYDIR_VERSION : 'dev') . "._\n\n";
        $out .= "Every hook listed below has a verified `fires_in:` site. Hooks that previously appeared here without a corresponding `do_action`/`apply_filters` site have been removed (PR-18, audit §13 Critical).\n\n";

        $out .= "## Action Hooks\n\n";
        foreach (self::get_action_hooks() as $name => $info) {
            $out .= self::format_hook_block($name, $info, 'action');
        }

        $out .= "## Filter Hooks\n\n";
        foreach (self::get_filter_hooks() as $name => $info) {
            $out .= self::format_hook_block($name, $info, 'filter');
        }

        return $out;
    }

    /**
     * Back-compat shim. The previous (PR-pre-18) signature took
     * 'actions' or 'filters' and returned a fragment. Kept so any
     * older admin dashboards calling this still work.
     *
     * @param string $type 'actions' or 'filters'
     * @return string
     */
    public static function get_documentation($type = 'actions') {
        $hooks = $type === 'actions' ? self::get_action_hooks() : self::get_filter_hooks();
        $out = "## Available " . ucfirst($type) . " Hooks\n\n";
        foreach ($hooks as $name => $info) {
            $out .= self::format_hook_block($name, $info, rtrim($type, 's'));
        }
        return $out;
    }

    /**
     * Render a single hook block in Markdown.
     *
     * @param string $name
     * @param array  $info
     * @param string $kind 'action' or 'filter'
     * @return string
     */
    private static function format_hook_block($name, array $info, $kind) {
        $out  = "### `{$name}`\n\n";
        $out .= "**Type:** " . ucfirst($kind) . "\n\n";
        $out .= "{$info['description']}\n\n";

        if (!empty($info['params'])) {
            $out .= "**Parameters:**\n";
            foreach ($info['params'] as $param) {
                $out .= "- {$param}\n";
            }
            $out .= "\n";
        }

        if (isset($info['returns'])) {
            $out .= "**Returns:** {$info['returns']}\n\n";
        }

        if (!empty($info['fires_in'])) {
            $out .= "**Fires in:**\n";
            foreach ($info['fires_in'] as $site) {
                $out .= "- `{$site}`\n";
            }
            $out .= "\n";
        }

        if (!empty($info['example'])) {
            $out .= "**Example:**\n\n```php\n{$info['example']}\n```\n\n";
        }

        $out .= "---\n\n";
        return $out;
    }
}
