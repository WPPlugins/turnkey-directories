<?php

/**
 * Hooks registry: the actions and filters this plugin fires, for
 * developers extending it (and for the count on the Health page).
 *
 * Keep it in step with the code: adding or removing a
 * do_action( 'turnkeydir_*' ) / apply_filters( 'turnkeydir_*' ) call means
 * adding or removing its entry here. Hooks marked "Pro" are integration
 * points used by the TurnKey Directories Pro add-on.
 *
 * @package TurnkeyDir
 * @since   1.0.3
 */
// Exit if accessed directly (PR-19, audit Section 6 — WordPress.org Plugin Check requirement).
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TURNKEYDIR_Hooks {

	/**
	 * No-op kept for back-compat (the class is data-only).
	 */
	public static function init() {
	}

	/**
	 * Every action hook this plugin fires.
	 *
	 * @return array<string,array> hook => description, params, fires_in.
	 */
	public static function get_action_hooks() {
		return array(
			// Listing lifecycle.
			'turnkeydir_before_listing_update'  => self::hook( 'Before a listing is saved from the listing editor.', array( '$listing_id (int)', '$data (array)' ), 'includes/class-turnkeydir-listing-editor.php' ),
			'turnkeydir_after_listing_update'   => self::hook( 'After a listing was saved from the listing editor or its own image was set or removed (TURNKEYDIR_Listing_Image; the Pro customer portal fires it too). Clears the directory caches.', array( '$listing_id (int)', '$data (array)' ), 'includes/class-turnkeydir-listing-editor.php' ),
			'turnkeydir_listing_created'        => self::hook( 'After a listing was created with the "Add a Listing" form.', array( '$listing_id (int)', '$data (array)' ), 'includes/class-turnkeydir-listing-editor.php' ),
			'turnkeydir_listing_deleted'        => self::hook( 'Once per deleted listing (and once with 0 after "delete all").', array( '$listing_id (int)' ), 'admin/class-turnkeydir-admin.php' ),
			'turnkeydir_after_listing_delete'   => self::hook( 'Once per listing deleted from the Listings dashboard (Pro).', array( '$listing_id (int)' ), 'admin/class-turnkeydir-admin.php' ),
			'turnkeydir_before_listings_delete' => self::hook( 'Before listings are deleted from Manage Listings (Delete, or "Select all" + Delete with a search or filter), while their rows still exist. Protected listings (turnkeydir_deletable_listing_ids) are already left out.', array( '$listing_ids (int[])' ), 'admin/class-turnkeydir-admin.php' ),
			'turnkeydir_cache_flushed'          => self::hook( 'After the directory cache was invalidated (any listing change, settings save, import).', array( '$generation (int)' ), 'includes/class-turnkeydir-cache.php' ),
			'turnkeydir_plugin_activated'       => self::hook( 'At the end of plugin activation.', array(), 'includes/class-turnkeydir-activator.php' ),
			'turnkeydir_analytics_synced'       => self::hook( 'After the daily Search Console / Analytics sync.', array( '$results (array)' ), 'includes/class-turnkeydir-analytics-fetcher.php' ),
			'turnkeydir_image_tiers_ready'      => self::hook( 'When the one-time listing image update of 3.1.4 has finished: images kept in old places were moved and every listing\'s stored image tier is current (TURNKEYDIR_Listing_Image::tiers_ready() says whether the stored tier can be used). Fires at init or later. It can fire again when the update runs again (the database upgrade to 3.0 ran again, or the image_tier column was added later), so listeners must not mind a second call. The plugin starts the fast street-view search here when listings were never checked (TURNKEYDIR_Mapillary_API::on_tiers_ready()).', array(), 'includes/class-turnkeydir-image-migration.php' ),

			// Listing page.
			'turnkeydir_before_single_listing'  => self::hook( 'Before the listing page content.', array( '$listing_id (int)', '$listing (object)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_after_single_listing'   => self::hook( 'After the listing page content.', array( '$listing_id (int)', '$listing (object)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_listing_ad_zone'        => self::hook( 'Ad zones on the listing page (Pro).', array( '$zone (string)', '$listing_id (int)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_listing_claim_cta'      => self::hook( '"Claim this listing" button (Pro).', array( '$listing_id (int)', '$position (string)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_listing_claim_modal'    => self::hook( 'Claim form markup (Pro).', array( '$listing_id (int)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_listing_reviews'        => self::hook( 'On-site reviews section (Pro).', array( '$listing_id (int)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_listing_gallery'        => self::hook( 'Photo gallery slot after the description (Pro: the owner\'s gallery, when the listing\'s plan includes photos).', array( '$listing_id (int)', '$business (object) listing row' ), 'public/templates/single-listing.php' ),

			// Admin.
			'turnkeydir_render_admin_tab'       => self::hook( 'Renders a dashboard tab the plugin itself doesn\'t know (Pro tabs).', array( '$tab (string)' ), 'admin/partials/admin-tabs.php' ),
			'turnkeydir_listings_tab_header_actions' => self::hook( 'Extra buttons in the Listings tab header (Pro).', array(), 'admin/partials/tabs/listings.php' ),
			'turnkeydir_render_ad_banner_settings'   => self::hook( 'Ad banner settings panel (Pro).', array(), 'admin/partials/tabs/settings.php' ),
			'turnkeydir_health_report_cards'    => self::hook( 'Extra cards on the Health tab (Pro).', array( '$pill (callable)', '$format_ts (callable)' ), 'admin/partials/health.php' ),
			'turnkeydir_edit_listing_sections'  => self::hook( 'Extra admin-only sections on Edit Listing (Pro: private Contacts & details). Printed inside the edit form after the field sections; use the .tkd-el-section markup. Inputs here are posted with Save: never use listing field names. Keep wide content scrolling inside the panel.', array( '$listing_id (int)', '$listing (object) listing row (stdClass) with the admin\'s edits applied' ), 'admin/partials/edit-listing.php' ),

			// Setup wizard (Pro import / scraping steps).
			'turnkeydir_wizard_column_mapping_step'     => self::hook( 'Column-mapping wizard step (Pro).', array(), 'admin/class-turnkeydir-installation-wizard.php' ),
			'turnkeydir_wizard_scrape_reset'            => self::hook( 'Wizard reset: clear scraping state (Pro).', array(), 'admin/class-turnkeydir-installation-wizard.php' ),
			'turnkeydir_wizard_csv_import_option_card'  => self::hook( 'CSV import option on the data step (Pro).', array(), 'admin/partials/wizard-data-import.php' ),
			'turnkeydir_wizard_scrape_option_card'      => self::hook( 'Scraping option on the data step (Pro).', array(), 'admin/partials/wizard-data-import.php' ),
			'turnkeydir_wizard_scrape_job_status'       => self::hook( 'Status panels at the top of the data step (Pro: scraping job, bulk import).', array(), 'admin/partials/wizard-data-import.php' ),
			'turnkeydir_wizard_scrape_modal'            => self::hook( 'Scraping dialog markup (Pro).', array(), 'admin/partials/wizard-data-import.php' ),
			'turnkeydir_wizard_leave'                   => self::hook( 'The owner left the setup wizard with "Exit setup". Add-ons keep or stop their work as decided (Pro: import, scrape, uploaded file).', array( '$decisions (array) activity id => "keep"|"stop"', '$from (string) step slug left from', '$to (string) "dashboard" or a step slug' ), 'admin/class-turnkeydir-installation-wizard.php' ),
		);
	}

	/**
	 * Every filter hook this plugin applies.
	 *
	 * @return array<string,array> hook => description, params, fires_in.
	 */
	public static function get_filter_hooks() {
		return array(
			// Listings.
			'turnkeydir_listing_slug'           => self::hook( 'The address (slug) generated for a listing: "niche/country/state/city/name".', array( '$slug (string)', '$listing (array)' ), 'includes/class-turnkeydir-listing-core.php' ),
			'turnkeydir_listing_data'           => self::hook( 'The listing object before the listing page renders.', array( '$listing (object)', '$listing_id (int)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_listing_redirect_slug'  => self::hook( 'The listing an unknown listing address now belongs to, e.g. after the business owner renamed it (Pro); the visitor is redirected there.', array( '$listing_id (int|null) null when unknown', '$slug (string) requested slug' ), 'includes/class-turnkeydir-router.php' ),
			'turnkeydir_deletable_listing_ids'  => self::hook( 'Which of the selected listings Manage Listings may delete; remove the ones that must be kept (Pro: owners with an active paid subscription).', array( '$listing_ids (int[]) selected listing IDs' ), 'admin/class-turnkeydir-admin.php' ),
			'turnkeydir_protected_listing_ids'  => self::hook( 'Listings that "delete all" in Manage Listings must keep (Pro: owners with an active paid subscription).', array( '$listing_ids (int[]) default empty' ), 'admin/class-turnkeydir-admin.php' ),
			'turnkeydir_related_businesses'     => self::hook( 'Related businesses shown on a listing page.', array( '$related (array)', '$listing_id (int)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_show_listing_section'   => self::hook( 'Whether an optional listing-page section (e.g. "video") is shown.', array( '$show (bool)', '$listing_id (int)', '$section (string)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_listing_highlights_registry' => self::hook( 'Available listing highlight badges (Pro).', array( '$registry (array)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_highlights_note'        => self::hook( 'The small line under the "Business Highlights" of a listing ("Provided by the business. Not checked by ..."); return an empty text to show no line.', array( '$note (string)', '$listing_id (int)', '$business (object|null)' ), 'includes/turnkeydir-template-functions.php' ),
			'turnkeydir_listing_ad_config'      => self::hook( 'Ad banner configuration for the listing page (Pro).', array( '$config (array)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_listing_customer_reviews' => self::hook( 'On-site reviews for a listing (Pro).', array( '$reviews (array)', '$listing_id (int)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_listing_review_stats'   => self::hook( 'On-site review statistics for a listing (Pro).', array( '$stats (array|null)', '$listing_id (int)' ), 'public/templates/single-listing.php' ),
			'turnkeydir_listing_review_schema'  => self::hook( 'On-site Review / AggregateRating structured data; replaces the imported rating when reviews exist (Pro).', array( '$schema (array)', '$listing_id (int)' ), 'public/class-turnkeydir-listing.php' ),
			'turnkeydir_listing_image'          => self::hook( 'The image a listing shows on every page, card, feed and SEO tag: owner image, else street view, else imported photo, else none. url is always a picture (never a viewer page).', array( '$image (array) url, source (owner|mapillary|photo|none), tier (0-3), embed_url, image_key, badge', '$row (object|array) listing row', '$context (string) card|json|city|single|og|schema|admin|portal' ), 'includes/class-turnkeydir-listing-image.php' ),
			'turnkeydir_blocked_image_hosts'    => self::hook( 'Hosts whose listing images are never shown (sub-domains included; default google.com, googleapis.com).', array( '$hosts (string[])' ), 'includes/class-turnkeydir-utils.php' ),
			'turnkeydir_mapillary_api_base'     => self::hook( 'Base URL of the Mapillary Graph API, without a trailing slash (for tests: a local server).', array( '$base (string) default https://graph.mapillary.com' ), 'includes/class-turnkeydir-mapillary-api.php' ),
			'turnkeydir_mapillary_fast_concurrency' => self::hook( 'Street-view requests the fast street-view search (after an import, "Find street-view photos", Refresh Images) sends at the same time when it starts. It halves on rate limits or slow answers and climbs by one after clean rounds, up to 20 (the per-minute limit still applies).', array( '$concurrency (int) 1-20, default 8' ), 'includes/class-turnkeydir-mapillary-api.php' ),
			'turnkeydir_mapillary_fast_rpm'     => self::hook( 'Own limit of requests per minute of the fast street-view search.', array( '$rpm (int) default 2500, at least 60' ), 'includes/class-turnkeydir-mapillary-api.php' ),
			'turnkeydir_mapillary_viewer_center' => self::hook( 'Where the listing page\'s interactive street view looks first in an ordinary (not 360°) photo. The page fits it to the viewer box, so the photo always fills the box; an empty array keeps Mapillary\'s own view.', array( '$center (float[]) array( x, y ), each 0-1 across and down the photo, default array( 0.5, 0.62 )', '$embed_url (string)', '$thumbnail_url (string)' ), 'includes/class-turnkeydir-mapillary-api.php' ),
			'turnkeydir_mapillary_fast_purge_interval' => self::hook( 'Seconds between full page-cache purges while the fast street-view search finds new photos (it also purges once at the end).', array( '$seconds (int) default 600, at least 10' ), 'includes/class-turnkeydir-mapillary-api.php' ),
			'turnkeydir_listing_order_by'       => self::hook( 'The order of listings on directory pages, "load more", the shortcode, related listings and the default order of Manage Listings: an ORDER BY list without the keyword (default: paid placement, image tier, the chosen sort, listing ID). Added to the SQL as it is: escape what you add and keep a unique last key.', array( '$clause (string)', '$sort (string) the sort applied: featured|rating|reviews|newest|distance|name (the default order is always featured; distance only with $geo)', '$geo (bool) the query has a distance column', '$alias (string) table alias or \'\'', '$requested (string) the sort the caller asked for, lower-cased (e.g. sponsored, recommended)' ), 'includes/class-turnkeydir-listing-image.php' ),

			// SEO and sitemaps.
			'turnkeydir_seo_context'            => self::hook( 'Title, description, canonical URL and image of a directory page.', array( '$context (array)' ), 'includes/class-turnkeydir-seo.php' ),
			'turnkeydir_schema_include_imported_rating' => self::hook( 'Whether imported (e.g. Google) ratings go into structured data (Settings default: yes).', array( '$include (bool)', '$listing (object|null)' ), 'includes/class-turnkeydir-seo.php' ),
			'turnkeydir_serve_sitemap_xml'      => self::hook( 'Whether the plugin answers /sitemap.xml (off when an SEO plugin serves it).', array( '$serve (bool)' ), 'includes/class-turnkeydir-sitemap.php' ),

			// Front end.
			'turnkeydir_is_plugin_page'         => self::hook( 'Whether the current page is a directory page (loads the directory CSS/JS).', array( '$is_plugin_page (bool)' ), 'includes/turnkeydir-page-detection.php' ),
			'turnkeydir_reserved_slugs'         => self::hook( 'First URL segments the directory must never claim.', array( '$slugs (string[])' ), 'includes/class-turnkeydir-router.php' ),
			'turnkeydir_map_tiles'              => self::hook( 'Map tile server URL, attribution and max zoom for every map.', array( '$tiles (array)' ), 'includes/turnkeydir-helpers.php' ),
			'turnkeydir_combine_styles'         => self::hook( 'Whether directory pages load the combined stylesheets from public/css/dist/ (false = every file separately).', array( '$enabled (bool)' ), 'includes/class-turnkeydir-style-bundles.php' ),
			'turnkeydir_powered_by_footer_html' => self::hook( 'The optional "Pwrd by turnkey.directories" credit (first page of niche search pages only).', array( '$html (string)' ), 'public/class-turnkeydir-public.php' ),

			// Security.
			'turnkeydir_security_headers'       => self::hook( 'Response headers sent on directory pages.', array( '$headers (array)' ), 'includes/class-turnkeydir-security.php' ),
			'turnkeydir_trusted_proxies'        => self::hook( 'Extra reverse-proxy addresses / CIDR ranges whose forwarded client IP is trusted.', array( '$ranges (string[])' ), 'includes/class-turnkeydir-security.php' ),
			'turnkeydir_trust_proxy_ip_headers' => self::hook( 'Always trust CF-Connecting-IP / X-Forwarded-For (legacy opt-in).', array( '$trust (bool)' ), 'includes/class-turnkeydir-security.php' ),
			'turnkeydir_rest_public_endpoints'  => self::hook( 'turnkeydir/ REST routes reachable without login (self-authenticating webhooks, Pro).', array( '$endpoints (string[])' ), 'includes/class-turnkeydir-core.php' ),

			// Admin and integrations.
			'turnkeydir_admin_tabs'             => self::hook( 'Dashboard tabs (Pro adds its own).', array( '$tabs (array)' ), 'admin/partials/admin-tabs.php' ),
			'turnkeydir_show_upgrade_tab'       => self::hook( 'Whether the Upgrade tab is shown (Pro hides it).', array( '$show (bool)' ), 'admin/partials/admin-tabs.php' ),
			'turnkeydir_settings_subtabs'       => self::hook( 'Settings sub-tabs (Pro).', array( '$tabs (array)' ), 'admin/partials/tabs/settings.php' ),
			'turnkeydir_health_gsc_data'        => self::hook( 'Search Console data shown on the Health tab.', array( '$data (array)' ), 'admin/class-turnkeydir-health-page.php' ),
			'turnkeydir_google_oauth_scopes'    => self::hook( 'Google OAuth scopes requested when connecting Search Console / Analytics.', array( '$scopes (string[])' ), 'includes/class-turnkeydir-google-oauth.php' ),
			'turnkeydir_google_ended_email'     => self::hook( 'Whether to email the site admin (once) that Google ended the Search Console / Analytics connection (for example after the 7-day limit of Google Cloud apps in "Testing"). Return false to send no email; the admin notice still shows.', array( '$send (bool) default true', '$ended (array) time, code, description, connected_at, email, testing, notified, dismissed' ), 'includes/class-turnkeydir-google-oauth.php' ),
			'turnkeydir_upgrade_url'            => self::hook( 'Link to the Pro upgrade page.', array( '$url (string)', '$plan (string)' ), 'includes/turnkeydir-helpers.php' ),
			'turnkeydir_pricing_url'            => self::hook( 'Link to the pricing page.', array( '$url (string)' ), 'includes/turnkeydir-helpers.php' ),
			'turnkeydir_wizard_steps'           => self::hook( 'Setup wizard steps (Pro adds import steps).', array( '$steps (string[])' ), 'admin/class-turnkeydir-installation-wizard.php' ),
			'turnkeydir_wizard_step_titles'     => self::hook( 'Setup wizard step titles.', array( '$titles (array)' ), 'admin/class-turnkeydir-installation-wizard.php' ),
			'turnkeydir_wizard_scrape_in_progress'      => self::hook( 'Whether a scraping job is running (Pro).', array( '$running (bool)' ), 'admin/partials/wizard-data-import.php' ),
			'turnkeydir_wizard_csv_import_active_upload' => self::hook( 'Whether a CSV upload is in progress (Pro).', array( '$active (bool)' ), 'admin/partials/wizard-data-import.php' ),
			'turnkeydir_wizard_activities'      => self::hook( 'Work still going that the "Exit setup" dialog asks about. Each: id, label, detail, choices (keep / stop => label), default, running (Pro: import, scrape, uploaded file).', array( '$activities (array)', '$from (string) step slug' ), 'admin/class-turnkeydir-installation-wizard.php' ),
			'turnkeydir_wizard_sections'        => self::hook( 'The setup sections (google, mapillary, data-import) in the wizard toolbar, welcome step and dashboard Setup tab. Each: label, description, icon, state (done|partial|todo|running|attention), optional state_label (overrides the pill text, e.g. "Reconnect needed"), summary, url, action_label.', array( '$sections (array)' ), 'admin/class-turnkeydir-installation-wizard.php' ),
			'turnkeydir_wizard_substeps'        => self::hook( 'Wizard steps opened only by a direct link, mapped to their section; Next/Skip pass over them (default: column-mapping => data-import).', array( '$substeps (array) slug => parent slug' ), 'admin/class-turnkeydir-installation-wizard.php' ),
			'turnkeydir_wizard_exit_url'        => self::hook( 'Where "Exit setup" lands (default: the dashboard Setup tab, or Listings when a job was kept running).', array( '$url (string)', '$decisions (array)', '$from (string)' ), 'admin/class-turnkeydir-installation-wizard.php' ),
		);
	}

	/**
	 * Hooks fired by the Pro add-on that this plugin listens to.
	 *
	 * @return array<string,array>
	 */
	public static function get_listened_hooks() {
		return array(
			'turnkeydir_post_import_complete' => self::hook( 'Fired by Pro after a bulk import; clears the directory caches, refreshes the landing page, works out the image tier of imported listings still at 9 and purges page caches once (at most every 10 minutes), then starts the fast street-view search for the imported listings (without a Mapillary token the dashboard asks for one).', array( '$summary (array)' ), '(TurnKey Directories Pro)' ),
			'turnkeydir_listings_imported'    => self::hook( 'Fired by Pro after each chunk of imported rows is written; stores those listings\' image tier (no page purge: that happens once when the import ends).', array( '$ids (int[]) listing IDs', '$context (string) insert|update' ), '(TurnKey Directories Pro)' ),
		);
	}

	/**
	 * Registry entry.
	 *
	 * @param string   $description What it does.
	 * @param string[] $params      Parameters.
	 * @param string   $file        Where it fires.
	 * @return array
	 */
	private static function hook( $description, $params, $file ) {
		return array(
			'description' => $description,
			'params'      => $params,
			'fires_in'    => array( $file ),
		);
	}
}
