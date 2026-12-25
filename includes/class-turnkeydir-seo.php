<?php
/**
 * Title, meta description, canonical URL and social tags for directory
 * pages — computed in one place and printed once.
 *
 * Up to 3.1.3 these were printed from the routing class, the listing class
 * and each template (some of them inside <body>), so pages carried two or
 * three descriptions, conflicting robots tags and no canonical URL, and
 * listing pages were titled with their city instead of the business name.
 *
 * With Yoast SEO, Rank Math, All in One SEO or SEOPress active, nothing is
 * printed here: the values are passed to that plugin through its filters,
 * so each page keeps exactly one set of tags.
 *
 * @package TurnKey_Directories
 * @since   3.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TURNKEYDIR_SEO {

	/**
	 * Values for the current request (false = not a directory page).
	 *
	 * @var array|false|null
	 */
	private static $context = null;

	/**
	 * Register hooks. The filters all check context() first, so they are
	 * no-ops outside directory pages. They are added up front because SEO
	 * plugins compute their values early (Rank Math on `wp`).
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'register_filters' ), 20 );
		// After TURNKEYDIR_Router::template_redirect() (priority 1).
		add_action( 'template_redirect', array( __CLASS__, 'setup' ), 5 );
	}

	/**
	 * Hook our values into the active SEO plugin, or into WordPress.
	 */
	public static function register_filters() {
		// Canonical pagination for the landing page (a real WordPress page).
		add_filter( 'get_canonical_url', array( __CLASS__, 'filter_canonical' ), 20 );

		$plugin = self::seo_plugin();
		if ( 'yoast' === $plugin ) {
			add_filter( 'wpseo_title', array( __CLASS__, 'filter_title' ), 20 );
			add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'filter_title' ), 20 );
			add_filter( 'wpseo_twitter_title', array( __CLASS__, 'filter_title' ), 20 );
			add_filter( 'wpseo_metadesc', array( __CLASS__, 'filter_description' ), 20 );
			add_filter( 'wpseo_opengraph_desc', array( __CLASS__, 'filter_description' ), 20 );
			add_filter( 'wpseo_twitter_description', array( __CLASS__, 'filter_description' ), 20 );
			add_filter( 'wpseo_canonical', array( __CLASS__, 'filter_canonical' ), 20 );
			add_filter( 'wpseo_opengraph_url', array( __CLASS__, 'filter_canonical' ), 20 );
			add_filter( 'wpseo_opengraph_type', array( __CLASS__, 'filter_og_type' ), 20 );
			add_filter( 'wpseo_opengraph_image', array( __CLASS__, 'filter_image' ), 20 );
			add_filter( 'wpseo_robots', array( __CLASS__, 'filter_robots_string' ), 20 );
		} elseif ( 'rank_math' === $plugin ) {
			add_filter( 'rank_math/frontend/title', array( __CLASS__, 'filter_title' ), 20 );
			add_filter( 'rank_math/frontend/description', array( __CLASS__, 'filter_description' ), 20 );
			add_filter( 'rank_math/frontend/canonical', array( __CLASS__, 'filter_canonical' ), 20 );
			add_filter( 'rank_math/frontend/robots', array( __CLASS__, 'filter_robots_array' ), 20 );
			add_filter( 'rank_math/opengraph/facebook/og_title', array( __CLASS__, 'filter_title' ), 20 );
			add_filter( 'rank_math/opengraph/facebook/og_description', array( __CLASS__, 'filter_description' ), 20 );
			add_filter( 'rank_math/opengraph/facebook/og_url', array( __CLASS__, 'filter_canonical' ), 20 );
			add_filter( 'rank_math/opengraph/twitter/twitter_title', array( __CLASS__, 'filter_title' ), 20 );
			add_filter( 'rank_math/opengraph/twitter/twitter_description', array( __CLASS__, 'filter_description' ), 20 );
		} elseif ( 'aioseo' === $plugin ) {
			add_filter( 'aioseo_title', array( __CLASS__, 'filter_title' ), 20 );
			add_filter( 'aioseo_description', array( __CLASS__, 'filter_description' ), 20 );
			add_filter( 'aioseo_canonical_url', array( __CLASS__, 'filter_canonical' ), 20 );
		} elseif ( 'seopress' === $plugin ) {
			add_filter( 'seopress_titles_title', array( __CLASS__, 'filter_title' ), 20 );
			add_filter( 'seopress_titles_desc', array( __CLASS__, 'filter_description' ), 20 );
			add_filter( 'seopress_titles_canonical', array( __CLASS__, 'filter_canonical_tag' ), 20 );
		} else {
			add_filter( 'document_title_parts', array( __CLASS__, 'filter_title_parts' ), 99 );
			add_filter( 'wp_robots', array( __CLASS__, 'filter_wp_robots' ), 20 );
			add_action( 'wp_head', array( __CLASS__, 'print_head' ), 1 );
		}
	}

	/**
	 * Per-request adjustments once the route is known.
	 */
	public static function setup() {
		$context = self::context();
		if ( ! $context ) {
			return;
		}
		if ( '' === self::seo_plugin() && 'niche_page' !== $context['type'] ) {
			// We print the canonical ourselves (core only knows real posts).
			remove_action( 'wp_head', 'rel_canonical' );
		}
		// Browser UI colour on phones (not an SEO tag, printed in every case).
		add_action( 'wp_head', array( __CLASS__, 'print_theme_color' ), 2 );
	}

	/**
	 * The active SEO plugin, if any.
	 *
	 * @return string 'yoast', 'rank_math', 'aioseo', 'seopress' or ''.
	 */
	public static function seo_plugin() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			return 'rank_math';
		}
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			return 'aioseo';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		return '';
	}

	/**
	 * SEO values for the current directory page.
	 *
	 * @return array|false type, title, description, canonical, og_type, image, page.
	 */
	public static function context() {
		if ( null !== self::$context ) {
			return self::$context;
		}
		if ( ! did_action( 'wp' ) ) {
			return false; // the main query isn't known yet: decide later
		}
		self::$context = false;

		if ( is_admin() || is_404() || is_feed() || ! class_exists( 'TURNKEYDIR_Router' ) ) {
			return false;
		}
		$type = TURNKEYDIR_Router::route_type();
		if ( '' === $type && self::is_landing_page() ) {
			$type = 'niche_page'; // before the router has flagged it (Rank Math runs on `wp`)
		}
		if ( '' === $type ) {
			return false;
		}

		$page     = turnkeydir_current_page( null, $type ); // the page the visitor sees
		$niche    = turnkeydir_route_label( 'niche' );
		if ( '' === $niche && 'niche_page' === $type ) {
			$niche = (string) get_option( 'turnkeydir_niche_page_category', '' );
		}
		$country  = turnkeydir_route_label( 'country' );
		$state    = turnkeydir_route_label( 'state' );
		$city     = turnkeydir_route_label( 'city' );
		$route    = TURNKEYDIR_Router::current();
		$segments = ( is_array( $route ) && ! empty( $route['segments'] ) ) ? $route['segments'] : array();
		$image    = '';
		$og_type  = 'website';

		switch ( $type ) {
			case 'listing':
				$listing = TURNKEYDIR_Router::current_listing();
				if ( ! $listing ) {
					return false;
				}
				if ( class_exists( 'TURNKEYDIR_Listing' ) ) {
					$listing = TURNKEYDIR_Listing::apply_overrides( $listing );
				}
				$where       = implode( ', ', array_filter( array( $listing->city, $listing->state ) ) );
				$title       = $where
					/* translators: 1: business name, 2: business category, 3: city and state. */
					? sprintf( __( '%1$s - %2$s in %3$s', 'turnkey-directories' ), $listing->business_name, $listing->business_niche, $where )
					: $listing->business_name;
				$about       = isset( $listing->about ) ? trim( wp_strip_all_tags( (string) $listing->about ) ) : '';
				$description = '' !== $about
					? wp_trim_words( $about, 30, '…' )
					/* translators: 1: business name, 2: business category, 3: location. */
					: sprintf( __( '%1$s - %2$s in %3$s.', 'turnkey-directories' ), $listing->business_name, $listing->business_niche, implode( ', ', array_filter( array( $listing->city, $listing->state, $listing->country ) ) ) );
				$canonical   = TURNKEYDIR_Listing::get_listing_permalink( $listing );
				$og_type     = 'business.business';
				// The image the listing page shows (never a marker, an expired
				// photo link or a street-view viewer page).
				$image = TURNKEYDIR_Listing_Image::resolve( $listing, 'og' )['url'];
				$page = 1;
				break;

			case 'city':
				/* translators: 1: business category, 2: city, 3: state. */
				$title       = sprintf( __( 'Best %1$s in %2$s, %3$s - Local Directory', 'turnkey-directories' ), $niche, $city, $state );
				/* translators: 1: business category (lower case), 2: city, 3: state. */
				$description = sprintf( __( 'Find top-rated %1$s in %2$s, %3$s. Compare local businesses with reviews, ratings, and contact information.', 'turnkey-directories' ), strtolower( $niche ), $city, $state );
				break;

			case 'state':
				/* translators: 1: business category, 2: state. */
				$title       = sprintf( __( 'Best %1$s in %2$s - State Directory', 'turnkey-directories' ), $niche, $state );
				/* translators: 1: business category (lower case), 2: state. */
				$description = sprintf( __( 'Find top-rated %1$s across %2$s. Browse businesses in major cities with customer reviews and ratings.', 'turnkey-directories' ), strtolower( $niche ), $state );
				break;

			case 'country':
				$country_name = turnkeydir_country_display_name( $country );
				/* translators: 1: business category, 2: country. */
				$title        = sprintf( __( 'Best %1$s in %2$s - National Directory', 'turnkey-directories' ), $niche, $country_name );
				/* translators: 1: business category (lower case), 2: country. */
				$description  = sprintf( __( 'Find top-rated %1$s across %2$s. Browse businesses in all states and cities with customer reviews and ratings.', 'turnkey-directories' ), strtolower( $niche ), $country_name );
				break;

			case 'niche_page':
				$post_id     = (int) get_queried_object_id();
				$title       = $post_id ? get_the_title( $post_id ) : $niche;
				$excerpt     = $post_id ? trim( (string) get_post_field( 'post_excerpt', $post_id ) ) : '';
				$description = '' !== $excerpt ? $excerpt : self::niche_description( $niche );
				$canonical   = $post_id ? get_permalink( $post_id ) : TURNKEYDIR_Router::landing_page_url();
				break;

			case 'niche':
			default:
				$stats       = class_exists( 'TURNKEYDIR_Performance_Cache' ) ? TURNKEYDIR_Performance_Cache::get_cached_category_stats( get_query_var( 'turnkeydir_category' ) ) : array();
				$title       = class_exists( 'TURNKEYDIR_SEO_Content_Generator' ) ? TURNKEYDIR_SEO_Content_Generator::generate_dynamic_title( $niche, (array) $stats ) : $niche;
				$description = self::niche_description( $niche, (array) $stats );
				break;
		}

		if ( empty( $canonical ) ) {
			$canonical = home_url( user_trailingslashit( implode( '/', $segments ) ) );
		}
		if ( $page > 1 ) {
			// Both niche templates link their pages as ?tkd_page=N, so the
			// canonical must use the same parameter.
			$canonical = add_query_arg( in_array( $type, array( 'niche', 'niche_page' ), true ) ? 'tkd_page' : 'page', $page, $canonical );
			/* translators: 1: page title, 2: page number. */
			$title = sprintf( __( '%1$s - Page %2$d', 'turnkey-directories' ), $title, $page );
		}

		$context = array(
			'type'        => $type,
			'title'       => wp_strip_all_tags( (string) $title ),
			'description' => wp_strip_all_tags( (string) $description ),
			'canonical'   => (string) $canonical,
			'og_type'     => $og_type,
			'image'       => (string) $image,
			'page'        => $page,
		);

		/**
		 * Filters the title, description, canonical URL and image used for
		 * a directory page.
		 *
		 * @since 3.1.4
		 * @param array $context type, title, description, canonical, og_type, image, page.
		 */
		self::$context = (array) apply_filters( 'turnkeydir_seo_context', $context );
		return self::$context;
	}

	/**
	 * Whether the main query is the niche landing page.
	 *
	 * @return bool
	 */
	private static function is_landing_page() {
		$page_id = (int) get_option( 'turnkeydir_niche_page_id' );
		if ( ! $page_id ) {
			return false;
		}
		if ( is_page( $page_id ) ) {
			return true;
		}
		return is_front_page() && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $page_id;
	}

	/**
	 * Description for a niche root page.
	 *
	 * @param string $niche Niche label.
	 * @param array  $stats Category statistics.
	 * @return string
	 */
	private static function niche_description( $niche, $stats = array() ) {
		if ( class_exists( 'TURNKEYDIR_SEO_Content_Generator' ) ) {
			return TURNKEYDIR_SEO_Content_Generator::generate_dynamic_description( $niche, $stats );
		}
		/* translators: %s: business category. */
		return sprintf( __( 'Browse our directory of %s businesses.', 'turnkey-directories' ), $niche );
	}

	/**
	 * Title (SEO plugin filters).
	 *
	 * @param string $title Title.
	 * @return string
	 */
	public static function filter_title( $title ) {
		$context = self::context();
		if ( ! $context || 'niche_page' === $context['type'] ) {
			return $title; // the landing page's own (editable) SEO title
		}
		return $context['title'] . ( self::seo_plugin() ? ' - ' . get_bloginfo( 'name' ) : '' );
	}

	/**
	 * Title (WordPress document title, no SEO plugin).
	 *
	 * @param array $parts Title parts.
	 * @return array
	 */
	public static function filter_title_parts( $parts ) {
		$context = self::context();
		if ( $context && 'niche_page' !== $context['type'] ) {
			$parts['title'] = $context['title'];
			unset( $parts['page'] );
		}
		return $parts;
	}

	/**
	 * Meta description (SEO plugin filters).
	 *
	 * @param string $description Description.
	 * @return string
	 */
	public static function filter_description( $description ) {
		$context = self::context();
		if ( ! $context ) {
			return $description;
		}
		if ( 'niche_page' === $context['type'] && '' !== trim( (string) $description ) ) {
			return $description; // keep what the owner set for the landing page
		}
		return $context['description'];
	}

	/**
	 * Canonical URL.
	 *
	 * @param string $url Canonical URL.
	 * @return string
	 */
	public static function filter_canonical( $url ) {
		$context = self::context();
		return $context ? $context['canonical'] : $url;
	}

	/**
	 * SEOPress passes the whole <link> tag.
	 *
	 * @param string $html Canonical tag.
	 * @return string
	 */
	public static function filter_canonical_tag( $html ) {
		$context = self::context();
		return $context ? '<link rel="canonical" href="' . esc_url( $context['canonical'] ) . '" />' : $html;
	}

	/**
	 * Open Graph type.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function filter_og_type( $type ) {
		$context = self::context();
		return $context ? $context['og_type'] : $type;
	}

	/**
	 * Open Graph image (listing pages).
	 *
	 * @param string $image Image URL.
	 * @return string
	 */
	public static function filter_image( $image ) {
		$context = self::context();
		return ( $context && '' !== $context['image'] ) ? $context['image'] : $image;
	}

	/**
	 * Directory pages are indexable (Yoast may treat a virtual page as an
	 * archive or search result).
	 *
	 * @param string $robots Robots value.
	 * @return string
	 */
	public static function filter_robots_string( $robots ) {
		return self::context() ? 'index, follow' : $robots;
	}

	/**
	 * Rank Math robots.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function filter_robots_array( $robots ) {
		if ( self::context() ) {
			$robots['index']  = 'index';
			$robots['follow'] = 'follow';
		}
		return $robots;
	}

	/**
	 * Core wp_robots: allow large image previews on directory pages.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function filter_wp_robots( $robots ) {
		if ( self::context() ) {
			$robots['max-image-preview'] = 'large';
		}
		return $robots;
	}

	/**
	 * Print description, canonical and social tags (no SEO plugin active).
	 */
	public static function print_head() {
		$context = self::context();
		if ( ! $context ) {
			return;
		}

		$tags = array();
		if ( '' !== $context['description'] ) {
			$tags[] = '<meta name="description" content="' . esc_attr( $context['description'] ) . '" />';
		}
		if ( 'niche_page' !== $context['type'] ) {
			$tags[] = '<link rel="canonical" href="' . esc_url( $context['canonical'] ) . '" />';
		}

		$title = 'niche_page' === $context['type'] ? wp_get_document_title() : $context['title'];
		$og    = array(
			'og:locale'      => get_locale(),
			'og:type'        => $context['og_type'],
			'og:title'       => $title,
			'og:description' => $context['description'],
			'og:url'         => $context['canonical'],
			'og:site_name'   => get_bloginfo( 'name' ),
		);
		if ( '' !== $context['image'] ) {
			$og['og:image'] = $context['image'];
		}
		foreach ( $og as $property => $value ) {
			if ( '' !== (string) $value ) {
				$value  = ( 'og:url' === $property || 'og:image' === $property ) ? esc_url( $value ) : esc_attr( $value );
				$tags[] = '<meta property="' . esc_attr( $property ) . '" content="' . $value . '" />';
			}
		}

		$tags[] = '<meta name="twitter:card" content="' . ( '' !== $context['image'] ? 'summary_large_image' : 'summary' ) . '" />';
		$tags[] = '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />';
		if ( '' !== $context['description'] ) {
			$tags[] = '<meta name="twitter:description" content="' . esc_attr( $context['description'] ) . '" />';
		}
		if ( '' !== $context['image'] ) {
			$tags[] = '<meta name="twitter:image" content="' . esc_url( $context['image'] ) . '" />';
		}

		echo implode( "\n", $tags ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value escaped above.
	}

	/**
	 * <meta name="theme-color"> in the directory accent colour.
	 */
	public static function print_theme_color() {
		$accent = sanitize_hex_color( get_option( 'turnkeydir_accent_color', '#1A5BFA' ) );
		if ( $accent ) {
			echo '<meta name="theme-color" content="' . esc_attr( $accent ) . '" />' . "\n";
		}
	}

	/**
	 * Whether imported (e.g. Google) ratings may appear in structured data.
	 *
	 * Setting: Settings → "Include imported ratings in structured data"
	 * (on by default). Ratings collected on the site (Pro reviews) are not
	 * affected.
	 *
	 * @param object|null $listing Listing (for the filter).
	 * @return bool
	 */
	public static function include_imported_rating( $listing = null ) {
		$enabled = (bool) get_option( 'turnkeydir_schema_imported_ratings', 1 );

		/**
		 * Filters whether imported ratings are included in structured data.
		 *
		 * @since 3.1.4
		 * @param bool        $enabled Setting value.
		 * @param object|null $listing Listing, when known.
		 */
		return (bool) apply_filters( 'turnkeydir_schema_include_imported_rating', $enabled, $listing );
	}
}
