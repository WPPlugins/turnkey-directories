<?php
/**
 * Shared helper functions for TurnKey Directories.
 *
 * A sanitized request-URI accessor, small admin helpers (current dashboard
 * tab, asset versions, no-cache headers), the outbound links to the
 * plugin's website (used by the informational Upgrade page), and the
 * theme-aware header/footer helpers used by the public directory
 * templates. Add-ons integrate with this plugin exclusively through the
 * documented action/filter hooks fired where they apply.
 *
 * Load order: required from the plugin bootstrap before any admin partial
 * or template that uses these helpers.
 *
 * @package TurnKey_Directories
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'turnkeydir_request_uri' ) ) {
	/**
	 * The current request URI, unslashed + sanitized for safe use.
	 * wp.org requires $_SERVER inputs to be sanitized (not merely escaped).
	 */
	function turnkeydir_request_uri() {
		return isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';
	}
}

if ( ! function_exists( 'turnkeydir_admin_current_tab' ) ) {
	/**
	 * The dashboard tab this request renders; '' when not on
	 * page=turnkeydir-dashboard.
	 *
	 * Same rule admin/partials/admin-tabs.php renders by: a missing (or empty)
	 * `tab` means Settings once the setup wizard is completed, the Setup
	 * Wizard tab before that. sanitize_key() lowercases, so `&tab=Settings`
	 * resolves to 'settings'. Asset loaders (Free and add-ons) use this so
	 * they load on exactly the tab that is shown.
	 *
	 * @since 3.1.4
	 * @return string Tab slug, or '' on any other admin page.
	 */
	function turnkeydir_admin_current_tab() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view routing.
		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'turnkeydir-dashboard' !== $page ) {
			return '';
		}
		$tab = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' === $tab ) {
			$tab = get_option( 'turnkeydir_wizard_completed', false ) ? 'settings' : 'setup-wizard';
		}
		return $tab;
	}
}

if ( ! function_exists( 'turnkeydir_asset_version' ) ) {
	/**
	 * Version string for one of this plugin's own CSS/JS files: the plugin
	 * version plus the file's last-modified time, so browsers and caches
	 * fetch a changed file even when the version number stays the same.
	 * Falls back to the plain plugin version when the file can't be read.
	 *
	 * @since 3.1.4
	 * @param string $rel Path relative to the plugin folder, e.g. 'admin/css/turnkeydir-admin.css'.
	 * @return string
	 */
	function turnkeydir_asset_version( $rel ) {
		$path  = TURNKEYDIR_PLUGIN_DIR . ltrim( (string) $rel, '/\\' );
		$mtime = is_file( $path ) ? filemtime( $path ) : false;
		return $mtime ? TURNKEYDIR_VERSION . '.' . $mtime : TURNKEYDIR_VERSION;
	}
}

if ( ! function_exists( 'turnkeydir_admin_send_nocache' ) ) {
	/**
	 * Tell every caching layer not to store the current admin page. Hooked
	 * on the load-{hook} action of the dashboard, the setup wizard and the
	 * Add Listing page, which runs before any output.
	 *
	 * A caching layer (LiteSpeed on some hosts, an upstream proxy, or the
	 * browser) was observed serving a stale/truncated copy of a dashboard tab
	 * — a blank body with a stray character — until a hard refresh, and the
	 * Back button could restore a frozen "Uploading…" wizard screen.
	 * WordPress already no-caches admin pages; this reasserts it and adds
	 * LiteSpeed Cache's own signal (a no-op without that plugin).
	 *
	 * Moved here from TURNKEYDIR_Admin::dashboard_no_cache() (which still
	 * calls it) in 3.1.4.
	 *
	 * @since 3.1.4
	 */
	function turnkeydir_admin_send_nocache() {
		// Reassert the strongest directives explicitly across every caching
		// layer. The Upgrade tab renders the largest body of any tab (a full
		// pricing table), so it is the one a stale/truncated cached copy shows
		// up on first. WordPress's own nocache_headers() alone was not enough
		// because:
		//   - it does not guarantee "no-store" on every WP version, and
		//     "no-store" is what stops the BROWSER from ever keeping a copy
		//     (hence a hard refresh was the only thing that fixed it); and
		//   - Hostinger and similar hosts run LiteSpeed at the WEB-SERVER level,
		//     which honours the X-LiteSpeed-Cache-Control RESPONSE HEADER but
		//     never sees the litespeed_control_set_nocache PLUGIN action below.
		if ( ! headers_sent() ) {
			// WordPress's standard admin no-cache headers (Expires /
			// Cache-Control / Pragma), then the explicit overrides.
			nocache_headers();
			header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0', true );
			header( 'Pragma: no-cache', true );
			header( 'Expires: 0', true );
			// Server-level LiteSpeed (LSCache in the web server) obeys this even
			// when the LiteSpeed Cache plugin is not the caching layer.
			header( 'X-LiteSpeed-Cache-Control: no-cache, no-store', true );
		}

		// LiteSpeed Cache PLUGIN signal (a no-op when that plugin isn't active).
		do_action( 'litespeed_control_set_nocache', 'TurnkeyDir admin page is dynamic' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- invoking LiteSpeed Cache's own integration hook.
	}
}

/**
 * Checkout URL on turnkeydirectories.com for a paid plan of the separate
 * Pro add-on (an optional, separately distributed plugin). Used only by the
 * informational Upgrade page.
 *
 * @param string $plan 'starter' | 'growth' | 'pro' | 'agency'. Any other
 *                     value returns the general pricing page.
 * @return string Absolute URL.
 */
function turnkeydir_upgrade_url( $plan = '' ) {
	$plan = strtolower( (string) $plan );

	// Hosted checkout URLs; override via the turnkeydir_upgrade_url filter.
	$checkout = array(
		'starter' => 'https://shop.turnkeydirectories.com/checkout/buy/2da04f46-6671-44cd-a609-725f5c258648',
		'growth'  => 'https://shop.turnkeydirectories.com/checkout/buy/79cb3eac-1f13-402b-97df-0b10da69bf79',
		'pro'     => 'https://shop.turnkeydirectories.com/checkout/buy/138f9da1-d096-423b-bd6e-804964cdd247',
		'agency'  => 'https://shop.turnkeydirectories.com/checkout/buy/441a05eb-f4f7-4925-84c7-1df67cd57ff2',
	);

	$default = isset( $checkout[ $plan ] ) ? $checkout[ $plan ] : turnkeydir_pricing_url();

	/**
	 * Filter the per-plan checkout URL.
	 *
	 * @param string $default Hosted checkout URL.
	 * @param string $plan    Requested plan slug.
	 */
	return (string) apply_filters( 'turnkeydir_upgrade_url', $default, $plan );
}

/**
 * The hosted pricing / comparison page URL ("See full pricing").
 *
 * @return string Absolute URL.
 */
function turnkeydir_pricing_url() {
	$default = 'https://turnkeydirectories.com/';

	/**
	 * Filter the hosted pricing-page URL.
	 *
	 * @param string $default Default pricing-page URL.
	 */
	return (string) apply_filters( 'turnkeydir_pricing_url', $default );
}

/**
 * Theme-aware replacement for get_header() in the plugin's directory
 * templates.
 *
 * Classic themes render header.php via get_header() exactly as before.
 * Block themes (WP 5.9+ — our floor — e.g. Twenty Twenty-Five) ship no
 * header.php, so get_header() there falls back to core's deprecated compat
 * stub and logs "Theme without header.php is deprecated" on every plugin
 * page with WP_DEBUG on. For block themes we emit the document head
 * ourselves (core's template canvas is bypassed for plugin-rendered
 * templates, so its viewport meta hook never runs — hence the explicit
 * meta) and render the theme's 'header' template part, which is a graceful
 * no-op when the theme defines none.
 *
 * @since 3.0.7
 */
function turnkeydir_get_header() {
	if ( ! ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ) {
		get_header();
		return;
	}
	?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php
	wp_body_open();
	block_template_part( 'header' );
}

/**
 * Theme-aware replacement for get_footer() — the closing counterpart of
 * turnkeydir_get_header(). Classic themes render footer.php (which closes the
 * document); block themes render the 'footer' template part, fire
 * wp_footer(), and close the document turnkeydir_get_header() opened.
 *
 * @since 3.0.7
 */
function turnkeydir_get_footer() {
	if ( ! ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ) {
		get_footer();
		return;
	}
	block_template_part( 'footer' );
	wp_footer();
	echo '</body></html>';
}

/**
 * Map tile server used by every map (front end and listing editor).
 *
 * The default is OpenStreetMap's public tile server, whose usage policy
 * requires visible attribution (maps showed none before 3.1.4, and OSM
 * blocks non-compliant sites) and is meant for light use. Busy directories
 * should switch to a commercial tile provider with this filter, e.g.:
 *
 *   add_filter( 'turnkeydir_map_tiles', function ( $tiles ) {
 *       $tiles['url']         = 'https://tiles.example.com/{z}/{x}/{y}.png?key=...';
 *       $tiles['attribution'] = '&copy; Example Maps &copy; OpenStreetMap contributors';
 *       return $tiles;
 *   } );
 *
 * @since 3.1.4
 * @return array{url: string, attribution: string, maxZoom: int}
 */
function turnkeydir_map_tiles() {
	$defaults = array(
		'url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
		'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
		'maxZoom'     => 19,
	);
	$tiles    = wp_parse_args( (array) apply_filters( 'turnkeydir_map_tiles', $defaults ), $defaults );
	return array(
		'url'         => esc_url_raw( (string) $tiles['url'] ) ? (string) $tiles['url'] : 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
		'attribution' => wp_kses( (string) $tiles['attribution'], array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ),
		'maxZoom'     => (int) $tiles['maxZoom'],
	);
}

/**
 * Print window.turnkeydirMapTiles (plugin pages and the listing editor).
 */
function turnkeydir_print_map_tiles() {
	if ( is_admin() ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'turnkeydir' ) ) {
			return;
		}
	} elseif ( ! turnkeydir_is_plugin_page() ) {
		return;
	}
	wp_print_inline_script_tag( 'window.turnkeydirMapTiles = ' . wp_json_encode( turnkeydir_map_tiles(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';' );
}
add_action( 'wp_head', 'turnkeydir_print_map_tiles', 5 );
add_action( 'admin_head', 'turnkeydir_print_map_tiles', 5 );
