<?php
/**
 * Serves pre-built combined stylesheets on directory pages.
 *
 * The plugin enqueues its CSS as many small files (the enqueue code decides
 * which files a page type needs and in which order). Printing them as they
 * are costs a request per file. tools/build-assets.mjs concatenates and
 * minifies each run of consecutive plugin stylesheets that a page prints
 * into one file under public/css/dist/, and records it in manifest.json.
 *
 * Just before WordPress prints the styles, this class looks at the order
 * they will be printed in, and for every run of plugin stylesheets that has
 * a pre-built bundle it prints the bundle in place of the run. Because a
 * run never spans a theme stylesheet or an inline <style> block, the rules
 * reach the browser in exactly the same order as before. A run without a
 * pre-built bundle (an unusual combination of settings, or a file added
 * without rebuilding) is printed as separate files, as it always was.
 *
 * Handles stay registered, so anything that depends on them (Pro, themes)
 * keeps working. Set SCRIPT_DEBUG to load the individual source files.
 *
 * @package TurnKey_Directories
 * @since   3.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Swaps runs of plugin stylesheets for their pre-built bundles.
 */
class TURNKEYDIR_Style_Bundles {

	/**
	 * Manifest location, relative to the plugin directory.
	 */
	const MANIFEST = 'public/css/dist/manifest.json';

	/**
	 * Decoded manifest (null = not loaded yet).
	 *
	 * @var array|null
	 */
	private static $manifest = null;

	/**
	 * Hook in.
	 */
	public static function init() {
		// wp_print_styles fires right before the head stylesheets are printed.
		add_action( 'wp_print_styles', array( __CLASS__, 'combine' ), 0 );
	}

	/**
	 * Whether combining is active for this request.
	 *
	 * @return bool
	 */
	public static function enabled() {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) {
			return false;
		}
		/**
		 * Filters whether TurnKey Directories serves its combined stylesheets.
		 *
		 * @since 3.1.4
		 *
		 * @param bool $enabled True to combine (default), false to print every file separately.
		 */
		return (bool) apply_filters( 'turnkeydir_combine_styles', true );
	}

	/**
	 * Swap runs of plugin stylesheets for their pre-built bundles.
	 */
	public static function combine() {
		if ( is_admin() || ! self::enabled() ) {
			return;
		}
		if ( ! function_exists( 'turnkeydir_is_plugin_page' ) || ! turnkeydir_is_plugin_page() ) {
			return;
		}
		$manifest = self::manifest();
		$record   = defined( 'TURNKEYDIR_RECORD_STYLE_RUNS' ) && TURNKEYDIR_RECORD_STYLE_RUNS;
		if ( empty( $manifest ) && ! $record ) {
			return;
		}

		$styles = wp_styles();
		foreach ( self::runs( $styles ) as $run ) {
			$key = self::run_key( $run );
			if ( isset( $manifest[ $key ] ) ) {
				self::apply( $styles, $run, $manifest[ $key ] );
			} elseif ( $record ) {
				self::record( $run );
			}
		}
	}

	/**
	 * Runs of two or more consecutive combinable plugin stylesheets, in the
	 * order WordPress is about to print them.
	 *
	 * @param WP_Styles $styles Styles registry.
	 * @return array[] Each run is a list of [ handle, source path, media ].
	 */
	private static function runs( $styles ) {
		// Resolve the print order the same way do_items() will.
		$saved         = $styles->to_do;
		$styles->to_do = array();
		$styles->all_deps( $styles->queue );
		$order         = $styles->to_do;
		$styles->to_do = $saved;

		$runs    = array();
		$current = array();
		foreach ( $order as $handle ) {
			$item = self::combinable( $styles, $handle );
			if ( ! $item ) {
				$runs[]  = $current;
				$current = array();
				continue;
			}
			$current[] = $item;
			// An inline <style> block is printed straight after its handle,
			// so the run has to end here to keep it in place.
			if ( ! empty( $styles->registered[ $handle ]->extra['after'] ) ) {
				$runs[]  = $current;
				$current = array();
			}
		}
		$runs[] = $current;

		return array_values(
			array_filter(
				$runs,
				function ( $run ) {
					return count( $run ) > 1;
				}
			)
		);
	}

	/**
	 * Describe a handle if it can go into a bundle.
	 *
	 * @param WP_Styles $styles Styles registry.
	 * @param string    $handle Style handle.
	 * @return array|false [ handle, source path relative to public/css/, media ] or false.
	 */
	private static function combinable( $styles, $handle ) {
		if ( in_array( $handle, $styles->done, true ) || empty( $styles->registered[ $handle ] ) ) {
			return false;
		}
		$item = $styles->registered[ $handle ];
		$base = TURNKEYDIR_PLUGIN_URL . 'public/css/';
		if ( ! is_string( $item->src ) || 0 !== strpos( $item->src, $base ) ) {
			return false;
		}
		// Anything WordPress would print differently from a plain <link>.
		foreach ( array( 'conditional', 'alt', 'title', 'rtl', 'path', 'before' ) as $extra ) {
			if ( ! empty( $item->extra[ $extra ] ) ) {
				return false;
			}
		}
		$path = substr( $item->src, strlen( $base ) );
		$path = preg_replace( '/\?.*$/', '', $path );
		// The minified bundle and its source are the same stylesheet.
		$path  = preg_replace( '/\.min\.css$/', '.css', $path );
		$media = $item->args ? $item->args : 'all';
		if ( false !== strpos( $path, '/' ) || ! preg_match( '/^[a-z0-9-]+\.css$/', $path ) ) {
			return false;
		}
		return array( $handle, $path, $media );
	}

	/**
	 * Manifest key for a run: its files and media, in order.
	 *
	 * @param array $run Run from runs().
	 * @return string
	 */
	private static function run_key( $run ) {
		$parts = array();
		foreach ( $run as $item ) {
			$parts[] = $item[1] . '|' . $item[2];
		}
		return md5( implode( "\n", $parts ) );
	}

	/**
	 * Print the bundle at the position of the run's last stylesheet and
	 * nothing for the others.
	 *
	 * @param WP_Styles $styles Styles registry.
	 * @param array     $run    Run from runs().
	 * @param string    $file   Bundle file name inside public/css/dist/.
	 */
	private static function apply( $styles, $run, $file ) {
		if ( ! preg_match( '/^[a-z0-9-]+\.css$/', $file ) || ! file_exists( TURNKEYDIR_PLUGIN_DIR . 'public/css/dist/' . $file ) ) {
			return;
		}
		$last = array_pop( $run );
		foreach ( $run as $item ) {
			// A handle without a source prints nothing but still satisfies
			// dependencies.
			$styles->registered[ $item[0] ]->src = false;
		}
		$target       = $styles->registered[ $last[0] ];
		$target->src  = TURNKEYDIR_PLUGIN_URL . 'public/css/dist/' . $file;
		$target->ver  = TURNKEYDIR_VERSION;
		$target->args = 'all'; // Media-specific files are wrapped in @media inside the bundle.
	}

	/**
	 * Load public/css/dist/manifest.json.
	 *
	 * @return array Map of run key => bundle file name.
	 */
	private static function manifest() {
		if ( null === self::$manifest ) {
			self::$manifest = array();
			$file           = TURNKEYDIR_PLUGIN_DIR . self::MANIFEST;
			if ( is_readable( $file ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
				$data = json_decode( (string) file_get_contents( $file ), true );
				if ( is_array( $data ) && isset( $data['bundles'] ) && is_array( $data['bundles'] ) ) {
					foreach ( $data['bundles'] as $bundle ) {
						if ( isset( $bundle['key'], $bundle['file'] ) ) {
							self::$manifest[ $bundle['key'] ] = $bundle['file'];
						}
					}
				}
			}
		}
		return self::$manifest;
	}

	/**
	 * Development helper: remember runs that have no bundle yet so they can
	 * be added to tools/css-runs.json (see tools/README.md). Only active when
	 * TURNKEYDIR_RECORD_STYLE_RUNS is defined as true in wp-config.php.
	 *
	 * @param array $run Run from runs().
	 */
	private static function record( $run ) {
		$uploads = wp_upload_dir( null, false );
		if ( empty( $uploads['basedir'] ) ) {
			return;
		}
		$file = trailingslashit( $uploads['basedir'] ) . 'turnkeydir-style-runs.json';
		$runs = array();
		if ( is_readable( $file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			$runs = json_decode( (string) file_get_contents( $file ), true );
			$runs = is_array( $runs ) ? $runs : array();
		}
		$files = array();
		foreach ( $run as $item ) {
			$files[] = array(
				'file'  => $item[1],
				'media' => $item[2],
			);
		}
		$runs[ self::run_key( $run ) ] = $files;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- developer-only recorder.
		file_put_contents( $file, wp_json_encode( $runs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}
}
