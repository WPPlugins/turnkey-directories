<?php
/**
 * Shared helper functions for TurnKey Directories.
 *
 * A sanitized request-URI accessor, the outbound links to the plugin's
 * website (used by the informational Upgrade page), and the theme-aware
 * header/footer helpers used by the public directory templates. Add-ons
 * integrate with this plugin exclusively through the documented
 * action/filter hooks fired where they apply.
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
