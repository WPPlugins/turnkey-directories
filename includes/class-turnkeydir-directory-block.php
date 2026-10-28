<?php
/**
 * TurnkeyDir Directory anchor block.
 *
 * A lightweight dynamic block (`turnkeydir/directory`) used purely as a POSITIONAL
 * MARKER inside the editable directory page. Its front-end render is empty —
 * the directory search/listings UI is produced by the page template
 * (public/templates/modern-niche.php), which splits the page's blocks around
 * this anchor so the owner can add their own blocks above or below it.
 *
 * Using a real block (whose delimiters survive Gutenberg saves) replaces the
 * former bare-HTML-comment marker, which the block editor stripped on save —
 * the root cause of "I edit the page but my changes don't show."
 *
 * @package TurnkeyDir
 * @since 2.16.29
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TURNKEYDIR_Directory_Block {

	/**
	 * Hook registration onto init.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the block + its enqueued editor script.
	 *
	 * The editor script is registered via wp_register_script (NOT inline) so
	 * the block respects the WordPress.org "enqueue, don't inline" guideline.
	 */
	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return; // Pre-5.0 sites fall back to the legacy marker path in the template.
		}

		wp_register_script(
			'turnkeydir-directory-block',
			TURNKEYDIR_PLUGIN_URL . 'admin/js/turnkeydir-directory-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ),
			turnkeydir_asset_version( 'admin/js/turnkeydir-directory-block.js' ),
			true
		);
		wp_set_script_translations( 'turnkeydir-directory-block', 'turnkey-directories' );

		register_block_type(
			'turnkeydir/directory',
			array(
				// Matches apiVersion in the editor script (iframed editor in WP 6.3+).
				'api_version'     => 3,
				'editor_script'   => 'turnkeydir-directory-block',
				'render_callback' => array( __CLASS__, 'render' ),
				'supports'        => array(
					'html'     => false,
					'multiple' => false,
					'reusable' => false,
				),
			)
		);
	}

	/**
	 * Front-end render: intentionally empty.
	 *
	 * The directory page template (modern-niche.php) renders the real
	 * search/listings UI in this anchor's place; anywhere else the anchor is
	 * simply invisible. It exists only so the editor has a stable, drag-able
	 * marker the owner can position content around.
	 *
	 * @return string
	 */
	public static function render() {
		return '';
	}
}
