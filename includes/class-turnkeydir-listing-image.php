<?php
/**
 * The one place that decides which image a listing shows.
 *
 * Every page, card, feed and SEO tag asks resolve() for a listing's image,
 * so they all show the same one, and the directory order (the image tier)
 * matches what visitors see. In order:
 *
 *  0 Owner image  custom_featured_image, chosen by the directory owner
 *                 (Edit Listing) or the business owner (Pro portal).
 *  1 Street view  mapillary_image_url: a signed Mapillary photo link that is
 *                 still valid, or a Mapillary viewer link whose image ID is
 *                 known.
 *  2 Photo        photo: the "Image URL" from imported data. An image URL
 *                 kept in mapillary_image_url (pasted in Edit Listing, or
 *                 stored there by older versions) is shown before it.
 *  3 None         the placeholder.
 *  9 Unknown      (a stored sort key that hasn't been worked out yet).
 *
 * Images on blocked hosts (turnkeydir_blocked_image_hosts(): Google API
 * hosts, whose URLs can carry API keys) are never shown. Showing an image
 * never calls the Mapillary API: a viewer link whose photo isn't cached yet
 * only queues the fetch (TURNKEYDIR_Mapillary_API::cached_thumbnail_url()).
 *
 * The tier is also stored with each listing (column image_tier, DB 3.0), so
 * directory pages of 50,000 listings can sort on it: every list of listings
 * takes its ORDER BY from order_by() (paid placement first, then the image
 * tier, then the visitor's sort). Every piece of code
 * that writes an image column calls touch() afterwards; sweep() catches up
 * with rows written by older add-ons and with photo links that expired.
 * The stored value may only be used once tiers_ready() says so (the
 * one-time update of 3.1.4, TURNKEYDIR_Image_Migration, has finished).
 *
 * @package TurnKey_Directories
 * @since   3.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Queries on the plugin's own listings table: the table name comes from
// $wpdb->prefix and a constant, IDs and tiers are cast to int, everything
// else goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Listing_Image {

	const TIER_OWNER   = 0;
	const TIER_STREET  = 1;
	const TIER_PHOTO   = 2;
	const TIER_NONE    = 3;
	const TIER_UNKNOWN = 9;

	/** Option: '1' once every stored tier is worked out, '0' when the column could not be added. */
	const READY_OPTION = 'turnkeydir_image_tier_ready';

	/** Option: whether the listings table has the image_tier column ('1' / '0'). */
	const COLUMN_OPTION = 'turnkeydir_image_tier_column';

	/** Option (not autoloaded): where the background check of stored tiers is. */
	const SWEEP_OPTION = 'turnkeydir_image_tier_sweep';

	/** Option (not autoloaded): when the whole page cache was last purged. */
	const PURGE_OPTION = 'turnkeydir_image_tier_purge';

	/** WP-Cron single event: the one-time update, catch-up checks, delayed purges. */
	const WORKER_HOOK = 'turnkeydir_image_tiers';

	/** Listings per query and per UPDATE when tiers are worked out. */
	const CHUNK = 500;

	/** Rows still at 9 handled per query by sweep(). */
	const UNKNOWN_BATCH = 2000;

	/** Listing IDs per step of sweep()'s walk through the table. */
	const WALK_RANGE = 5000;

	/** Up to this many changed listings only their own pages are purged. */
	const PURGE_EACH_MAX = 10;

	/** At most one purge of the whole page cache per this many seconds. */
	const PURGE_ALL_INTERVAL = 600;

	/**
	 * Memo for has_tier_column(), per site (multisite switches sites).
	 *
	 * @var array<int,bool>
	 */
	private static $tier_column = array();

	/**
	 * Where an image is shown: card (directory cards), json (data for the
	 * directory scripts and AJAX), city (city page cards), single (listing
	 * page), og (social share image), schema (structured data), admin
	 * (wp-admin) and portal (Pro customer portal).
	 *
	 * @var string[]
	 */
	private static $contexts = array( 'card', 'json', 'city', 'single', 'og', 'schema', 'admin', 'portal' );

	/**
	 * Contexts that need an image file. When a street-view photo is only
	 * known as a viewer link and its picture isn't cached yet, they get the
	 * next image in line instead (the tier stays "street view").
	 *
	 * @var string[]
	 */
	private static $image_only = array( 'og', 'schema', 'json', 'admin', 'portal' );

	/**
	 * Blocked hosts, lower case (memo for host_allowed()).
	 *
	 * @var string[]|null
	 */
	private static $blocked = null;

	/**
	 * Path of the plugin's upload folder per site (memo for is_upload()).
	 *
	 * @var array<int,string>
	 */
	private static $upload_paths = array();

	/**
	 * Street-view picture per Mapillary image ID during this request.
	 *
	 * @var array<string,string>
	 */
	private static $thumbs = array();

	/**
	 * The image a listing shows.
	 *
	 * @param object|array $row     Listing row (main-table columns, with or
	 *                              without the admin's edits applied).
	 * @param string       $context card|json|city|single|og|schema|admin|portal.
	 * @return array {
	 *     @type string $url       Image file to show ('' = none). Never a
	 *                             viewer page.
	 *     @type string $source    owner|mapillary|photo|none: where $url
	 *                             comes from.
	 *     @type int    $tier      0 owner image, 1 street view, 2 photo,
	 *                             3 none.
	 *     @type string $embed_url Mapillary viewer for this context, when
	 *                             the street-view image ID is known.
	 *     @type string $image_key Mapillary image ID ('' = unknown).
	 *     @type bool   $badge     Show the "Street View" badge (only when
	 *                             $source is mapillary).
	 * }
	 */
	public static function resolve( $row, $context = 'card' ) {
		$context = in_array( $context, self::$contexts, true ) ? $context : 'card';
		$result  = ( is_object( $row ) || is_array( $row ) ) ? self::pick( $row, $context ) : self::empty_result();
		// On listing pages, ordinary street photos open aimed at the street, not
		// their (often sky-filled) centre; the page's script fits the aim to the
		// viewer's box. Other viewers (the city pages' split view) keep
		// Mapillary's own view: their photo pane shows the whole photo height.
		// The photo's kind is read from its preview, so the viewer must show
		// the listing's own stored image (not one looked up for the location).
		if ( 'single' === $context && '' !== $result['embed_url'] && '' !== $result['url'] && 'mapillary' === $result['source']
			&& '' !== $result['image_key'] && self::image_key( $row ) === $result['image_key']
			&& method_exists( 'TURNKEYDIR_Mapillary_API', 'aim_viewer' ) ) {
			$result['embed_url'] = TURNKEYDIR_Mapillary_API::aim_viewer( $result['embed_url'], $result['url'] );
		}

		/**
		 * Filters the image a listing shows.
		 *
		 * @since 3.1.4
		 * @param array        $result  url, source (owner|mapillary|photo|none), tier (0-3), embed_url, image_key, badge.
		 * @param object|array $row     Listing row.
		 * @param string       $context card|json|city|single|og|schema|admin|portal.
		 */
		$filtered = apply_filters( 'turnkeydir_listing_image', $result, $row, $context );

		return self::normalise( $filtered, $result );
	}

	/**
	 * The image tier of a listing row: the same rules as resolve(), without
	 * a context, filters, caches or database/API access (it runs on every
	 * row when the stored sort key is worked out).
	 *
	 * @param object|array $row Listing row.
	 * @return int TIER_OWNER, TIER_STREET, TIER_PHOTO or TIER_NONE.
	 */
	public static function tier_for_row( $row ) {
		if ( ! is_object( $row ) && ! is_array( $row ) ) {
			return self::TIER_NONE;
		}
		if ( self::usable( self::field( $row, 'custom_featured_image' ) ) ) {
			return self::TIER_OWNER;
		}

		$stored = self::field( $row, 'mapillary_image_url' );
		$kind   = self::stored_kind( $stored );
		if ( 'signed' === $kind && self::still_valid( $stored ) ) {
			return self::TIER_STREET;
		}
		if ( 'mapillary' === $kind && '' !== self::image_key( $row ) ) {
			return self::TIER_STREET;
		}
		$legacy = 'other' === $kind && self::usable( $stored );
		if ( $legacy && self::is_upload( $stored ) ) {
			return self::TIER_OWNER;
		}
		if ( $legacy || self::usable( self::field( $row, 'photo' ) ) ) {
			return self::TIER_PHOTO;
		}
		return self::TIER_NONE;
	}

	/**
	 * Whether an image URL is on a host the plugin shows images from (not on
	 * the turnkeydir_blocked_image_hosts() list, sub-domains included). The
	 * list is read once per request, so add the turnkeydir_blocked_image_hosts
	 * filter when your plugin or theme loads.
	 *
	 * @param string $url Image URL.
	 * @return bool False for blocked hosts and URLs without a host.
	 */
	public static function host_allowed( $url ) {
		$host = wp_parse_url( trim( (string) $url ), PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}
		$host = strtolower( rtrim( $host, '.' ) );
		foreach ( self::blocked_hosts() as $blocked ) {
			if ( $host === $blocked || substr( $host, -strlen( $blocked ) - 1 ) === '.' . $blocked ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The listing's photo from imported data as it may be shown (an
	 * imported photo stored in the street-view column by older versions
	 * counts too), whichever image wins; '' when there is none.
	 *
	 * @param object|array $row Listing row.
	 * @return string
	 */
	public static function imported_photo_url( $row ) {
		if ( ! is_object( $row ) && ! is_array( $row ) ) {
			return '';
		}
		$stored = self::field( $row, 'mapillary_image_url' );
		return self::imported( $row, $stored, self::stored_kind( $stored ) );
	}

	/**
	 * What a value in the street-view column (mapillary_image_url) is:
	 * 'street' (empty, a marker of the photo job or a street-view photo or
	 * viewer link: the column's own), 'upload' (an image uploaded with the
	 * plugin, stored there up to 3.1.3), 'image' (another http(s) image URL
	 * on a host images are shown from, stored there by an older version or
	 * pasted in Edit Listing) or 'other' (anything else, such as a Google
	 * API link, which is never shown).
	 *
	 * @param string $value Stored value.
	 * @return string
	 */
	public static function street_column_kind( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( 'other' !== self::stored_kind( $value ) ) {
			return 'street';
		}
		if ( ! self::is_web_url( $value ) || ! self::host_allowed( $value ) ) {
			return 'other';
		}
		return self::is_upload( $value ) ? 'upload' : 'image';
	}

	/*
	 * ─── The order of listings ──────────────────────────────────────────
	 */

	/**
	 * The ORDER BY list every list of listings uses (directory pages,
	 * "load more", the shortcode, related listings, Manage Listings), without
	 * the ORDER BY keyword:
	 *
	 *   GREATEST(sponsored, priority_boost) DESC, <tier> ASC,
	 *   sponsored DESC, priority_boost DESC, <sort key>, id
	 *
	 * Paid placement (Pro "sponsored" or "priority boost") comes first; inside
	 * the paid group and inside the free group listings go by image tier
	 * (owner image, street view, imported photo, placeholder), then by the
	 * chosen sort. The listing ID last makes the order unique, so pages read
	 * with LIMIT/OFFSET never repeat or skip a listing.
	 *
	 * Sort keys ($sort):
	 *  - featured (also sponsored, recommended, default, '' and anything
	 *    unknown): claimed DESC, rating DESC, reviews DESC, business_name
	 *  - rating:  rating DESC, reviews DESC, business_name
	 *  - reviews: reviews DESC, rating DESC, business_name
	 *  - newest:  created_at DESC (the newer ID first on ties)
	 *  - distance: the query's own `distance` column (see $geo), nearest
	 *    first, listings without a location last; without $geo: featured
	 *  - name:    business_name
	 *
	 * <tier> is the stored image_tier once tiers_ready(), else an expression
	 * with tier_for_row()'s rules (see tier_sql()).
	 *
	 * The result never contains a % sign. Still, add it to the query after
	 * $wpdb->prepare() (the turnkeydir_listing_order_by filter may change it).
	 *
	 * @param string $sort  Sort chosen by the visitor (see above).
	 * @param bool   $geo   Whether the query selects a `distance` column (the
	 *                      visitor's location is known).
	 * @param string $alias Table alias for the listings table in the query
	 *                      ('' = none).
	 * @return string ORDER BY list without the ORDER BY keyword.
	 */
	public static function order_by( $sort = 'featured', $geo = false, $alias = '' ) {
		$requested = is_string( $sort ) ? strtolower( trim( $sort ) ) : '';
		$geo       = (bool) $geo;
		$q         = self::qualifier( $alias );
		$id        = $q . 'id ASC';
		// The sort that is applied (what the filter below receives).
		$key = $requested;

		switch ( $requested ) {
			case 'rating':
				$keys = "{$q}rating DESC, {$q}reviews DESC, {$q}business_name ASC";
				break;
			case 'reviews':
				$keys = "{$q}reviews DESC, {$q}rating DESC, {$q}business_name ASC";
				break;
			case 'newest':
				$keys = "{$q}created_at DESC";
				$id   = $q . 'id DESC';
				break;
			case 'name':
				$keys = "{$q}business_name ASC";
				break;
			case 'distance':
				if ( $geo ) {
					// `distance` is the query's own column (no table alias).
					$keys = 'distance IS NULL ASC, distance ASC';
					break;
				}
				// No location known: the default order.
				// Falls through.
			default:
				$key  = 'featured';
				$keys = "{$q}claimed DESC, {$q}rating DESC, {$q}reviews DESC, {$q}business_name ASC";
		}
		$clause = self::order_prefix( $q, 'ASC' ) . ', ' . $keys . ', ' . $id;

		/**
		 * Filters the order of listings on directory pages, "load more", the
		 * shortcode, related listings and Manage Listings (its default order).
		 * Return an ORDER BY list without the ORDER BY keyword; it is added to
		 * the query as it is (never through $wpdb->prepare()), so escape any
		 * value you add. Keep a unique last key (the listing ID): pages are
		 * read with LIMIT/OFFSET.
		 *
		 * @since 3.1.4
		 * @param string $clause    The ORDER BY list.
		 * @param string $sort      The sort applied: featured|rating|reviews|
		 *                          newest|distance|name. The default order is
		 *                          always 'featured' (whatever the page calls
		 *                          it), and 'distance' only comes with $geo.
		 * @param bool   $geo       Whether the query has a `distance` column.
		 * @param string $alias     Table alias of the listings table ('' = none).
		 * @param string $requested The sort the caller asked for, lower-cased
		 *                          (e.g. 'sponsored', 'recommended', '').
		 */
		$filtered = apply_filters( 'turnkeydir_listing_order_by', $clause, $key, $geo, $q ? rtrim( $q, '.' ) : '', $requested );

		return ( is_string( $filtered ) && '' !== trim( $filtered ) ) ? $filtered : $clause;
	}

	/**
	 * The ORDER BY list of a Manage Listings column: paid placement and image
	 * tier first, as on directory pages (order_by()), then the column, then
	 * the listing ID. The image column ('has_image') sorts by the image tier
	 * itself, so DESC lists listings without an image first.
	 *
	 * @param string $column    business_name|business_niche|city|state|
	 *                          country|is_edited|has_image (anything else:
	 *                          business_name).
	 * @param string $direction ASC|DESC.
	 * @param string $alias     Table alias ('' = none).
	 * @return string ORDER BY list without the ORDER BY keyword (no % sign).
	 */
	public static function column_order_by( $column, $direction = 'ASC', $alias = '' ) {
		$q         = self::qualifier( $alias );
		$direction = 'DESC' === strtoupper( (string) $direction ) ? 'DESC' : 'ASC';
		$columns   = array( 'business_name', 'business_niche', 'city', 'state', 'country', 'is_edited' );

		if ( 'has_image' === $column ) {
			return self::order_prefix( $q, $direction ) . ", {$q}id {$direction}";
		}
		$column = in_array( $column, $columns, true ) ? $column : 'business_name';
		return self::order_prefix( $q, 'ASC' ) . ", {$q}{$column} {$direction}, {$q}id {$direction}";
	}

	/**
	 * SQL for a listing's image tier: the stored image_tier once
	 * tiers_ready(), else a CASE with tier_for_row()'s rules (while the
	 * one-time update of 3.1.4 runs, or for good when the column could not
	 * be added).
	 *
	 * The CASE follows tier_for_row() closely, with these simplifications:
	 * values are trimmed of spaces only; text is compared without regard to
	 * case; the host is the text after "://" (and any "user@") up to the
	 * first / ? # or port; blocked hosts other than plain ASCII host names
	 * are left out; a signed link's expiry is the hex number after the last
	 * "oe=" (any "oe=", not only a query parameter); a Mapillary viewer
	 * link counts as street view when it has "image_key=" followed by a
	 * digit or the image-ID column holds digits; an old upload in the
	 * street-view column is recognised by the path of the plugin's upload
	 * folder (not when that path has a % sign). On the seed of 50,000
	 * listings it gives the same tier as tier_for_row() for every row,
	 * before and after the one-time update. It contains no % sign.
	 *
	 * @param string $alias      Table alias ('' = none).
	 * @param bool   $expression Always return the CASE (tests, timing).
	 * @return string
	 */
	public static function tier_sql( $alias = '', $expression = false ) {
		$q = self::qualifier( $alias );
		if ( ! $expression && self::tiers_ready() ) {
			return $q . 'image_tier';
		}

		$owner  = $q . 'custom_featured_image';
		$street = $q . 'mapillary_image_url';
		$photo  = '(CASE WHEN ' . self::usable_sql( $q . 'photo' ) . ' THEN ' . self::TIER_PHOTO . ' ELSE ' . self::TIER_NONE . ' END)';

		// "&amp;image_key=" too: stored_image_key() decodes HTML entities first.
		$key = $street . " REGEXP '[?&;]image_key=[0-9]'";
		if ( TURNKEYDIR_Mapillary_API::has_key_column() ) {
			$key = '(' . $q . 'mapillary_image_key REGEXP ' . "'^[0-9]+\$'" . ' OR ' . $key . ')';
		}

		// What the street-view column holds decides (stored_kind()): nothing
		// or a marker, a signed photo link, a Mapillary viewer link, or an
		// image kept there by an older version.
		return '(CASE'
			. ' WHEN ' . self::usable_sql( $owner ) . ' THEN ' . self::TIER_OWNER
			. " WHEN {$street} IS NULL OR TRIM({$street}) IN ('', '0', 'err', 'err2') THEN {$photo}"
			. " WHEN (INSTR({$street}, 'fbcdn.net') > 0 OR INSTR({$street}, 'scontent') > 0) AND " . self::image_url_sql( $street )
			. ' THEN (CASE WHEN ' . self::valid_sql( $street ) . ' THEN ' . self::TIER_STREET . " ELSE {$photo} END)"
			. " WHEN INSTR({$street}, 'mapillary.com') > 0 THEN (CASE WHEN {$key} THEN " . self::TIER_STREET . " ELSE {$photo} END)"
			. ' WHEN ' . self::usable_sql( $street )
			. ' THEN (CASE WHEN ' . self::upload_sql( $street ) . ' THEN ' . self::TIER_OWNER . ' ELSE ' . self::TIER_PHOTO . ' END)'
			. " ELSE {$photo} END)";
	}

	/**
	 * The start of every order: paid placement, image tier, then sponsored
	 * before priority boost.
	 *
	 * @param string $q    Column qualifier ('' or "alias.").
	 * @param string $tier ASC|DESC for the image tier.
	 * @return string
	 */
	private static function order_prefix( $q, $tier ) {
		// GREATEST() is NULL when one value is NULL: count NULL as 0.
		return "GREATEST(COALESCE({$q}sponsored, 0), COALESCE({$q}priority_boost, 0)) DESC, "
			. self::tier_sql( rtrim( $q, '.' ) ) . " {$tier}, {$q}sponsored DESC, {$q}priority_boost DESC";
	}

	/**
	 * "alias." for a valid table alias, else ''.
	 *
	 * @param string $alias Table alias.
	 * @return string
	 */
	private static function qualifier( $alias ) {
		$alias = is_string( $alias ) ? trim( $alias ) : '';
		return 1 === preg_match( '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $alias ) ? $alias . '.' : '';
	}

	/**
	 * SQL: an image column holds an image that may be shown (usable()).
	 *
	 * @param string $col Column.
	 * @return string
	 */
	private static function usable_sql( $col ) {
		return "({$col} IS NOT NULL AND TRIM({$col}) NOT IN ('', '0', 'err', 'err2') AND " . self::image_url_sql( $col ) . ' AND ' . self::valid_sql( $col ) . ')';
	}

	/**
	 * SQL: an http(s) URL on a host images are shown from, not a Mapillary
	 * page (is_image_url()).
	 *
	 * @param string $col Column.
	 * @return string
	 */
	private static function image_url_sql( $col ) {
		// Hosts never shown: blocked hosts with their sub-domains, and the
		// Mapillary viewer (a web page). Plain host names only, written with
		// [.] for a dot: nothing in them needs quoting or escaping in SQL.
		$hosts = array( '(www[.])?mapillary[.]com' );
		$subs  = array();
		foreach ( self::blocked_hosts() as $blocked ) {
			if ( 1 === preg_match( '/^[a-z0-9.-]+$/', $blocked ) ) {
				$subs[] = str_replace( '.', '[.]', $blocked );
			}
		}
		if ( $subs ) {
			$hosts[] = '([^/?#:]*[.])?(' . implode( '|', $subs ) . ')';
		}
		// scheme :// [user@] host [.] [:port] then / ? # or the end.
		$start = '^https?://([^/?#@]*@)?';
		return "(TRIM({$col}) REGEXP '{$start}[^/?#:]'"
			. " AND TRIM({$col}) NOT REGEXP '{$start}(" . implode( '|', $hosts ) . ")[.]?(:[0-9]*)?([/?#]|\$)')";
	}

	/**
	 * SQL: not a signed link that expires within MIN_VALIDITY
	 * (still_valid()).
	 *
	 * @param string $col Column.
	 * @return string
	 */
	private static function valid_sql( $col ) {
		$expiry = "CAST(CONV(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX({$col}, 'oe=', -1), '&', 1), '#', 1), 16, 10) AS UNSIGNED)";
		$until  = time() + TURNKEYDIR_Mapillary_API::MIN_VALIDITY;
		return "((INSTR({$col}, 'fbcdn.net') = 0 AND INSTR({$col}, 'scontent') = 0) OR INSTR({$col}, 'oe=') = 0"
			. " OR {$expiry} = 0 OR {$expiry} >= " . (int) $until . ')';
	}

	/**
	 * SQL: an image uploaded with the plugin (is_upload()).
	 *
	 * @param string $col Column.
	 * @return string
	 */
	private static function upload_sql( $col ) {
		self::is_upload( '' ); // Works out the folder path for this site.
		$path = self::$upload_paths[ self::site_id() ];
		if ( '' === $path || false !== strpos( $path, '%' ) ) {
			return '0';
		}
		return "INSTR({$col}, '" . esc_sql( $path ) . "') > 0";
	}

	/*
	 * ─── The stored tier (image_tier) ───────────────────────────────────
	 */

	/**
	 * Whether the stored tier (image_tier) may be used: the column exists
	 * and the one-time update of 3.1.4 has worked out every listing's tier.
	 * Until then, sort with a CASE built from tier_for_row()'s rules.
	 *
	 * @return bool
	 */
	public static function tiers_ready() {
		return '1' === (string) get_option( self::READY_OPTION, '' ) && self::has_tier_column();
	}

	/**
	 * Whether the listings table has the image_tier column.
	 *
	 * @return bool
	 */
	public static function has_tier_column() {
		$site = self::site_id();
		if ( ! isset( self::$tier_column[ $site ] ) ) {
			self::$tier_column[ $site ] = '1' === (string) get_option( self::COLUMN_OPTION, '' );
		}
		return self::$tier_column[ $site ];
	}

	/**
	 * Record whether the image_tier column exists (activation and the 3.0
	 * upgrade).
	 *
	 * @return bool
	 */
	public static function detect_tier_column() {
		global $wpdb;
		$table  = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$exists = (bool) $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'image_tier' ) );
		update_option( self::COLUMN_OPTION, $exists ? '1' : '0', true );
		self::$tier_column[ self::site_id() ] = $exists;
		return $exists;
	}

	/**
	 * Work out and store the tier of these listings again, from their
	 * current values. Call it after every write to custom_featured_image,
	 * mapillary_image_url (or its image ID) or photo.
	 *
	 * The tier is computed here in PHP (tier_for_row()) and written as a
	 * number, in 500-listing chunks.
	 *
	 * @param int[] $ids   Listing IDs.
	 * @param bool  $purge Also refresh the plugin's caches and purge the
	 *                     pages of the listings whose tier changed (their
	 *                     own page, niche and city pages; the whole page
	 *                     cache, at most every 10 minutes, for more than 10
	 *                     listings). Pass false during bulk work and purge
	 *                     once at the end.
	 * @return int[] IDs whose stored tier changed.
	 */
	public static function touch( $ids, $purge = true ) {
		$ids = self::clean_ids( $ids );
		if ( ! $ids || ! self::has_tier_column() ) {
			return array();
		}
		global $wpdb;
		$table   = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$changed = array();
		foreach ( array_chunk( $ids, self::CHUNK ) as $chunk ) {
			$rows    = $wpdb->get_results( 'SELECT ' . self::tier_columns() . " FROM {$table} WHERE id IN (" . implode( ',', $chunk ) . ')' );
			$changed = array_merge( $changed, self::store_tiers( is_array( $rows ) ? $rows : array() ) );
		}
		if ( $purge && $changed ) {
			self::purge_listings( $changed );
		}
		return $changed;
	}

	/**
	 * Work out and store the tier of every listing with an ID in
	 * ($after_id, $upto_id] (no purge).
	 *
	 * @param int $after_id Exclusive lower bound.
	 * @param int $upto_id  Inclusive upper bound.
	 * @return int[] IDs whose stored tier changed.
	 */
	public static function fix_range( $after_id, $upto_id ) {
		if ( ! self::has_tier_column() ) {
			return array();
		}
		global $wpdb;
		$table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$rows  = $wpdb->get_results( 'SELECT ' . self::tier_columns() . " FROM {$table} WHERE id > " . (int) $after_id . ' AND id <= ' . (int) $upto_id );
		return self::store_tiers( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Catch up with stored tiers that are missing or out of date: first the
	 * listings still at 9 (added by an add-on that doesn't report its rows,
	 * or marked by a bulk change), 2,000 per query, then a walk through the
	 * whole table in 5,000-ID steps for tiers that no longer match: rows
	 * written by older add-ons, street-view links that expired since. A walk
	 * that stopped part-way carries on; a new one starts when $walk is true
	 * (the hourly street-view run, the end of an import) or the last one
	 * ended more than 55 minutes ago. Runs for at most $budget seconds and
	 * continues where it stopped; listings still at 9 get a follow-up run in
	 * a minute, and a delayed page-cache purge whose WP-Cron event was lost
	 * is scheduled again (resume_worker()). Does nothing until tiers_ready().
	 *
	 * @param int  $budget Seconds.
	 * @param bool $purge  Purge the pages of changed listings (see touch()).
	 * @param bool $walk   Start a new walk through the table now.
	 * @return int Number of listings whose stored tier changed.
	 */
	public static function sweep( $budget = 3, $purge = true, $walk = false ) {
		if ( ! self::tiers_ready() ) {
			return 0;
		}
		global $wpdb;
		$table    = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$deadline = microtime( true ) + max( 1, (float) $budget );
		$count    = 0;
		$sample   = array(); // Enough changed IDs to choose between a narrow and a full purge.
		$backlog  = false;

		while ( true ) {
			$ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$table} WHERE image_tier = " . self::TIER_UNKNOWN . ' LIMIT ' . self::UNKNOWN_BATCH ) );
			if ( ! $ids ) {
				break;
			}
			$done    = self::touch( $ids, false );
			$count  += count( $done );
			$sample  = array_slice( array_merge( $sample, $done ), 0, self::PURGE_EACH_MAX + 1 );
			if ( ! $done || count( $ids ) < self::UNKNOWN_BATCH ) {
				break; // All done (or a write failed: don't spin on it).
			}
			if ( microtime( true ) >= $deadline ) {
				$backlog = true;
				break;
			}
		}

		$state = wp_parse_args(
			(array) get_option( self::SWEEP_OPTION, array() ),
			array(
				'cursor'    => 0,
				'walked_at' => 0,
				'backlog'   => 0,
			)
		);
		$cursor = max( 0, (int) $state['cursor'] );
		if ( ! $backlog && microtime( true ) < $deadline
			&& ( $cursor > 0 || $walk || (int) $state['walked_at'] < time() - 55 * MINUTE_IN_SECONDS ) ) {
			$max = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
			while ( microtime( true ) < $deadline ) {
				$upto = $cursor + self::WALK_RANGE;
				// 1,000 rows per query keeps memory low on small hosting plans.
				for ( $from = $cursor; $from < $upto; $from += 1000 ) {
					$done   = self::fix_range( $from, min( $from + 1000, $upto ) );
					$count += count( $done );
					$sample = array_slice( array_merge( $sample, $done ), 0, self::PURGE_EACH_MAX + 1 );
				}
				$cursor = $upto;
				if ( $cursor >= $max ) {
					$cursor             = 0;
					$state['walked_at'] = time();
					break;
				}
			}
		}
		$state['cursor']  = $cursor;
		$state['backlog'] = $backlog ? 1 : 0;
		update_option( self::SWEEP_OPTION, $state, false );

		if ( $backlog ) {
			self::schedule_worker( MINUTE_IN_SECONDS );
		}
		if ( $purge && $count > 0 ) {
			self::purge_listings( $sample );
		}
		// A delayed purge whose WP-Cron event was lost (plugin deactivated).
		self::resume_worker();
		return $count;
	}

	/**
	 * Give a listing its own featured image (tier 0), chosen by the
	 * directory owner (Edit Listing) or the business owner (Pro portal).
	 *
	 * Stored in the main table, where directory cards, the order of
	 * listings and Manage Listings read it; image overrides kept by older
	 * versions are removed. The image it replaces is deleted when it was
	 * uploaded in Edit Listing (uploads/turnkeydir-listings/) and no other
	 * listing uses it. Refreshes the plugin's caches, purges the listing's
	 * page and its niche and city pages, and fires
	 * turnkeydir_after_listing_update.
	 *
	 * Refused (WP_Error, nothing changes) when the address isn't an http(s)
	 * web address, or when images from it are never shown (a blocked host
	 * such as a Google search or Maps link, a Mapillary viewer page).
	 *
	 * @param int    $id  Listing ID.
	 * @param string $url Image URL (http or https).
	 * @param string $by  Who chose it: admin | owner.
	 * @return true|WP_Error
	 */
	public static function set_custom_image( $id, $url, $by = 'admin' ) {
		global $wpdb;
		$id  = (int) $id;
		$url = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			return new WP_Error( 'turnkeydir_invalid_image', __( 'That isn\'t a web address of a picture. Paste a link that starts with https://, or upload the picture instead.', 'turnkey-directories' ) );
		}
		if ( self::TIER_OWNER !== self::tier_for_row( array( 'custom_featured_image' => $url ) ) ) {
			return new WP_Error( 'turnkeydir_image_not_shown', __( 'Images from this address can\'t be shown. Please use another image address or upload the image.', 'turnkey-directories' ) );
		}
		$row = self::listing_for_change( $id );
		if ( ! $row ) {
			return new WP_Error( 'invalid_listing', __( 'The specified listing does not exist.', 'turnkey-directories' ) );
		}
		$replaced = self::own_images( $row );

		$table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		// updated_at: the sitemap's "last changed" date for the listing page.
		if ( false === $wpdb->update( $table, array( 'custom_featured_image' => $url, 'is_edited' => 1, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ), array( '%s', '%d', '%s' ), array( '%d' ) ) ) {
			return new WP_Error( 'turnkeydir_image_not_saved', __( 'The image could not be saved.', 'turnkey-directories' ) );
		}
		self::delete_image_overrides( $id );
		self::touch( array( $id ), false );

		foreach ( $replaced as $file ) {
			if ( self::file_key( $file ) !== self::file_key( $url ) ) {
				self::delete_upload( $file );
			}
		}
		self::after_image_change( $row, $url, $by );
		return true;
	}

	/**
	 * Remove a listing's own featured image: it shows its street-view photo,
	 * imported photo or the placeholder again.
	 *
	 * Clears custom_featured_image in the main table and removes image
	 * overrides kept by older versions; the listing stays marked as edited
	 * only when other edits remain. The image file is deleted when it was
	 * uploaded in Edit Listing (uploads/turnkeydir-listings/) and no other
	 * listing uses it. Caches and pages as set_custom_image().
	 *
	 * @param int    $id Listing ID.
	 * @param string $by Who removed it: admin | owner.
	 * @return true|WP_Error
	 */
	public static function clear_custom_image( $id, $by = 'admin' ) {
		global $wpdb;
		$id  = (int) $id;
		$row = self::listing_for_change( $id );
		if ( ! $row ) {
			return new WP_Error( 'invalid_listing', __( 'The specified listing does not exist.', 'turnkey-directories' ) );
		}

		$table     = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$overrides = $wpdb->prefix . 'turnkeydir_listing_overrides';
		$files     = self::own_images( $row );

		if ( false === $wpdb->update( $table, array( 'custom_featured_image' => null, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) ) ) {
			return new WP_Error( 'turnkeydir_image_not_saved', __( 'The image could not be removed.', 'turnkey-directories' ) );
		}
		self::delete_image_overrides( $id );
		$remaining = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$overrides} WHERE listing_id = %d", $id ) );
		$wpdb->update( $table, array( 'is_edited' => $remaining > 0 ? 1 : 0 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
		self::touch( array( $id ), false );

		foreach ( $files as $file ) {
			self::delete_upload( $file );
		}
		self::after_image_change( $row, '', $by );
		return true;
	}

	/**
	 * Refresh the plugin's caches and purge these listings' pages from page
	 * caches: each listing's own page and its niche and city pages. For
	 * more than 10 listings the whole page cache is purged instead, at most
	 * once every 10 minutes (a later request is carried out when the 10
	 * minutes are up).
	 *
	 * @param int[] $ids Listing IDs.
	 */
	public static function purge_listings( $ids ) {
		$ids = self::clean_ids( $ids );
		if ( ! $ids || ! class_exists( 'TURNKEYDIR_Cache' ) ) {
			return;
		}
		if ( count( $ids ) > self::PURGE_EACH_MAX ) {
			self::purge_all_pages();
			return;
		}
		global $wpdb;
		$table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$rows  = $wpdb->get_results( "SELECT id, slug, business_name, business_niche, country, state, city FROM {$table} WHERE id IN (" . implode( ',', $ids ) . ')' );
		self::purge_rows( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Refresh the plugin's caches and purge the whole page cache, at most
	 * once every 10 minutes (bulk changes: imports, the one-time update,
	 * many tiers corrected at once). A purge asked for sooner is carried
	 * out by WP-Cron when the 10 minutes are up.
	 */
	public static function purge_all_pages() {
		if ( ! class_exists( 'TURNKEYDIR_Cache' ) ) {
			return;
		}
		TURNKEYDIR_Cache::flush();
		$state = self::purge_state();
		$wait  = (int) $state['last'] + self::PURGE_ALL_INTERVAL - time();
		if ( $wait <= 0 ) {
			TURNKEYDIR_Cache::queue_purge();
			$state = array(
				'last'    => time(),
				'pending' => 0,
			);
		} else {
			$state['pending'] = 1;
			self::schedule_worker( $wait + 5 );
		}
		update_option( self::PURGE_OPTION, $state, false );
	}

	/**
	 * Make sure the background worker (WORKER_HOOK) runs in about $delay
	 * seconds (an earlier run that is already scheduled is kept).
	 *
	 * @param int $delay Seconds.
	 */
	public static function schedule_worker( $delay = 60 ) {
		$when = time() + max( 1, (int) $delay );
		$next = wp_next_scheduled( self::WORKER_HOOK );
		if ( $next && $next <= $when + MINUTE_IN_SECONDS ) {
			return;
		}
		if ( $next ) {
			wp_unschedule_event( $next, self::WORKER_HOOK );
		}
		wp_schedule_single_event( $when, self::WORKER_HOOK );
	}

	/**
	 * Schedule the background worker again when work waits for it and its
	 * WP-Cron event is gone (deactivating the plugin removes it): a delayed
	 * purge of the whole page cache, listings still at 9, or the one-time
	 * update of 3.1.4. Runs on activation and from sweep().
	 */
	public static function resume_worker() {
		if ( wp_next_scheduled( self::WORKER_HOOK ) ) {
			return;
		}
		$purge = self::purge_state();
		if ( ! empty( $purge['pending'] ) ) {
			self::schedule_worker( max( 5, (int) $purge['last'] + self::PURGE_ALL_INTERVAL - time() + 5 ) );
			return;
		}
		$sweep = (array) get_option( self::SWEEP_OPTION, array() );
		if ( ! empty( $sweep['backlog'] ) || ( class_exists( 'TURNKEYDIR_Image_Migration' ) && TURNKEYDIR_Image_Migration::pending() ) ) {
			self::schedule_worker( MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Background worker (WP-Cron, WORKER_HOOK): the one-time update of
	 * 3.1.4 while it runs; afterwards listings still at 9 and a delayed
	 * purge of the whole page cache.
	 */
	public static function run_worker() {
		if ( class_exists( 'TURNKEYDIR_Image_Migration' ) && TURNKEYDIR_Image_Migration::pending() ) {
			TURNKEYDIR_Image_Migration::run( self::cron_budget( 20 ) );
			return;
		}
		$sweep = (array) get_option( self::SWEEP_OPTION, array() );
		if ( ! empty( $sweep['backlog'] ) ) {
			self::sweep( self::cron_budget( 15 ) );
		}
		$state = self::purge_state();
		if ( ! empty( $state['pending'] ) ) {
			$wait = (int) $state['last'] + self::PURGE_ALL_INTERVAL - time();
			if ( $wait > 0 ) {
				self::schedule_worker( $wait + 5 );
			} elseif ( class_exists( 'TURNKEYDIR_Cache' ) ) {
				TURNKEYDIR_Cache::flush();
				TURNKEYDIR_Cache::queue_purge();
				update_option(
					self::PURGE_OPTION,
					array(
						'last'    => time(),
						'pending' => 0,
					),
					false
				);
			}
		}
	}

	/**
	 * turnkeydir_listings_imported (fired by Pro after each chunk of
	 * imported rows): work out those listings' tiers. Pages are purged once,
	 * when the import ends (on_import_complete()).
	 *
	 * @param int[]  $ids     Listing IDs.
	 * @param string $context insert | update.
	 */
	public static function on_listings_imported( $ids, $context = '' ) {
		unset( $context );
		self::touch( is_array( $ids ) ? $ids : array( $ids ), false );
	}

	/**
	 * turnkeydir_post_import_complete: catch up with imported listings whose
	 * tier isn't known yet or changed (add-ons that don't report their
	 * rows), then purge page caches once. An import that added and changed
	 * nothing (every row a duplicate, or only private details filled) purges
	 * nothing, unless the catch-up corrected tiers. Without the counts
	 * (older add-ons) the page cache is always purged.
	 *
	 * @param array $summary Import summary from the add-on (inserted, updated, …).
	 */
	public static function on_import_complete( $summary = array() ) {
		$corrected = self::sweep( 5, false, true );
		$unchanged = is_array( $summary ) && isset( $summary['inserted'], $summary['updated'] )
			&& 0 === (int) $summary['inserted'] + (int) $summary['updated'];
		if ( $corrected > 0 || ! $unchanged ) {
			self::purge_all_pages();
		}
	}

	/**
	 * Seconds a WP-Cron task may work: $max, less when other tasks of the
	 * same request already used part of PHP's time limit (WP-Cron runs every
	 * due task in one request; shared hosting stops it after 30 seconds).
	 *
	 * @param int $max Seconds.
	 * @return int
	 */
	private static function cron_budget( $max ) {
		$limit = (int) ini_get( 'max_execution_time' );
		if ( $limit <= 0 || ! function_exists( 'timer_float' ) ) {
			return (int) $max;
		}
		// Five seconds to spare for saving progress and the next task.
		return (int) max( 1, min( (int) $max, floor( $limit - timer_float() - 5 ) ) );
	}

	/**
	 * Current site ID (0 outside multisite helpers).
	 *
	 * @return int
	 */
	private static function site_id() {
		return function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
	}

	/**
	 * Store tiers worked out from rows (tier_columns()).
	 *
	 * @param object[] $rows Rows.
	 * @return int[] IDs whose stored tier changed.
	 */
	private static function store_tiers( $rows ) {
		global $wpdb;
		$table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$moves = array();
		foreach ( $rows as $row ) {
			$tier = self::tier_for_row( $row );
			if ( ! isset( $row->image_tier ) || (int) $row->image_tier !== $tier ) {
				$moves[ $tier ][] = (int) $row->id;
			}
		}

		$changed = array();
		foreach ( $moves as $tier => $ids ) {
			foreach ( array_chunk( $ids, self::CHUNK ) as $chunk ) {
				// One number per statement, worked out above: never an SQL
				// expression over the other columns.
				if ( false !== $wpdb->query( "UPDATE {$table} SET image_tier = " . (int) $tier . ' WHERE id IN (' . implode( ',', $chunk ) . ')' ) ) {
					$changed = array_merge( $changed, $chunk );
				}
			}
		}
		return $changed;
	}

	/**
	 * Columns tier_for_row() reads, plus id and the stored tier.
	 *
	 * @return string
	 */
	private static function tier_columns() {
		$columns = 'id, image_tier, custom_featured_image, mapillary_image_url, photo';
		if ( TURNKEYDIR_Mapillary_API::has_key_column() ) {
			$columns .= ', mapillary_image_key';
		}
		return $columns;
	}

	/**
	 * Positive, unique listing IDs.
	 *
	 * @param mixed $ids IDs.
	 * @return int[]
	 */
	private static function clean_ids( $ids ) {
		$clean = array();
		foreach ( (array) $ids as $id ) {
			$id = is_numeric( $id ) ? (int) $id : 0;
			if ( $id > 0 ) {
				$clean[ $id ] = $id;
			}
		}
		return array_values( $clean );
	}

	/**
	 * The listing columns an image change needs (pages to purge, the old
	 * image).
	 *
	 * @param int $id Listing ID.
	 * @return object|null
	 */
	private static function listing_for_change( $id ) {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, slug, business_name, business_niche, country, state, city, custom_featured_image FROM {$table} WHERE id = %d", $id ) );
		return $row ? $row : null;
	}

	/**
	 * Every image a listing may show as its own: the main value and image
	 * overrides saved by older versions (trimmed, unique, no empty values).
	 *
	 * @param object $row Listing row (listing_for_change()).
	 * @return string[]
	 */
	private static function own_images( $row ) {
		global $wpdb;
		$overrides = $wpdb->prefix . 'turnkeydir_listing_overrides';
		$images    = array_merge(
			array( (string) $row->custom_featured_image ),
			(array) $wpdb->get_col( $wpdb->prepare( "SELECT field_value FROM {$overrides} WHERE listing_id = %d AND field_name IN ('custom_featured_image', 'mapillary_image_url')", (int) $row->id ) )
		);
		return array_values( array_unique( array_filter( array_map( 'trim', array_map( 'strval', $images ) ) ) ) );
	}

	/**
	 * Remove a listing's image overrides (older versions stored images
	 * chosen in Edit Listing as overrides, which directory cards and the
	 * order of listings never saw).
	 *
	 * @param int $id Listing ID.
	 */
	private static function delete_image_overrides( $id ) {
		global $wpdb;
		$overrides = $wpdb->prefix . 'turnkeydir_listing_overrides';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$overrides} WHERE listing_id = %d AND field_name IN ('custom_featured_image', 'mapillary_image_url')", (int) $id ) );
	}

	/**
	 * Caches, pages and the update hook after a listing's own image changed.
	 *
	 * @param object $row Listing row (listing_for_change()).
	 * @param string $url New image ('' = removed).
	 * @param string $by  admin | owner.
	 */
	private static function after_image_change( $row, $url, $by ) {
		$id = (int) $row->id;
		self::purge_rows( array( $row ) );
		if ( class_exists( 'TURNKEYDIR_Listing' ) ) {
			TURNKEYDIR_Listing::clear_related_cache( $id );
		}
		turnkeydir_debug_log( sprintf( '[Images] Listing %d: own image %s by the %s', $id, '' === $url ? 'removed' : 'set', 'owner' === $by ? 'business owner' : 'directory owner' ) );

		/** This action is documented in includes/class-turnkeydir-listing-editor.php */
		do_action( 'turnkeydir_after_listing_update', $id, array( 'custom_featured_image' => $url ) );
	}

	/**
	 * Refresh the plugin's caches and purge these listings' own, niche and
	 * city pages from page caches (once, at the end of the request).
	 *
	 * @param object[] $rows Rows with id, slug, business_name,
	 *                       business_niche, country, state, city.
	 */
	private static function purge_rows( $rows ) {
		if ( ! class_exists( 'TURNKEYDIR_Cache' ) ) {
			return;
		}
		$urls = array();
		foreach ( $rows as $row ) {
			$urls = array_merge( $urls, self::page_urls( $row ) );
		}
		TURNKEYDIR_Cache::flush();
		if ( $urls ) {
			// Never empty here: an empty list means "purge everything".
			TURNKEYDIR_Cache::queue_purge( array_values( array_unique( $urls ) ) );
		}
	}

	/**
	 * The pages that show a listing's image: its own page, its niche page
	 * (and the landing page standing in for it) and its city page. The
	 * same addresses as the sitemap's.
	 *
	 * @param object $row Listing row.
	 * @return string[]
	 */
	private static function page_urls( $row ) {
		$urls = array();
		if ( class_exists( 'TURNKEYDIR_Listing' ) ) {
			$urls[] = (string) TURNKEYDIR_Listing::get_listing_permalink( $row );
		}
		$path = array();
		foreach ( array( 'business_niche', 'country', 'state', 'city' ) as $column ) {
			$segment = sanitize_title( self::field( $row, $column ) );
			if ( '' === $segment ) {
				break;
			}
			$path[] = $segment;
		}
		if ( $path ) {
			$urls[] = home_url( user_trailingslashit( $path[0] ) );
			if ( class_exists( 'TURNKEYDIR_Router' ) && sanitize_title( (string) get_option( 'turnkeydir_niche_page_category', '' ) ) === $path[0] ) {
				$urls[] = TURNKEYDIR_Router::landing_page_url();
			}
			if ( 4 === count( $path ) ) {
				$urls[] = home_url( user_trailingslashit( implode( '/', $path ) ) );
			}
		}
		return array_values( array_filter( $urls ) );
	}

	/**
	 * Delete an image file uploaded in Edit Listing (only inside
	 * uploads/turnkeydir-listings/, and only when no listing uses it).
	 *
	 * @param string $url Image URL.
	 */
	private static function delete_upload( $url ) {
		if ( '' === $url || ! self::is_upload( $url ) ) {
			return;
		}
		$uploads = wp_upload_dir( null, false );
		if ( empty( $uploads['baseurl'] ) || empty( $uploads['basedir'] ) ) {
			return;
		}
		// Compare without the scheme: the site may have moved to https.
		$base = preg_replace( '#^https?:#i', '', trailingslashit( $uploads['baseurl'] ) );
		$file = self::file_key( $url );
		if ( 0 !== strpos( $file, $base ) || self::upload_in_use( $file ) ) {
			return;
		}
		$path   = realpath( trailingslashit( $uploads['basedir'] ) . rawurldecode( substr( $file, strlen( $base ) ) ) );
		$folder = realpath( trailingslashit( $uploads['basedir'] ) . 'turnkeydir-listings' );
		if ( false === $path || false === $folder || ! is_file( $path )
			|| 0 !== strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $folder ) ) ) ) {
			return;
		}
		wp_delete_file( $path );
	}

	/**
	 * An image URL as a file: without the scheme, query string and
	 * fragment, '&' written plainly (the same file can be stored as http
	 * and https, or with a different query string).
	 *
	 * @param string $url Image URL.
	 * @return string
	 */
	private static function file_key( $url ) {
		$url  = str_replace( array( '&#038;', '&#38;', '&amp;' ), '&', trim( (string) $url ) );
		$path = strtok( $url, '?#' );
		return preg_replace( '#^https?:#i', '', false === $path ? '' : $path );
	}

	/**
	 * Whether any listing (or listing edit) still uses an image file, with
	 * any scheme or query string. A failed query counts as "in use": the
	 * file is kept.
	 *
	 * @param string $file The file's URL as file_key() gives it.
	 * @return bool
	 */
	private static function upload_in_use( $file ) {
		global $wpdb;
		$table     = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$overrides = $wpdb->prefix . 'turnkeydir_listing_overrides';
		$like      = '%' . $wpdb->esc_like( $file ) . '%';
		$queries   = array(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE custom_featured_image LIKE %s OR mapillary_image_url LIKE %s OR photo LIKE %s OR cta_image_url LIKE %s LIMIT 1", $like, $like, $like, $like ),
			$wpdb->prepare( "SELECT id FROM {$overrides} WHERE field_value LIKE %s LIMIT 1", $like ),
		);
		foreach ( $queries as $sql ) {
			if ( $wpdb->get_var( $sql ) || '' !== (string) $wpdb->last_error ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * When the whole page cache was last purged, and whether a purge waits.
	 *
	 * @return array { last: int, pending: int }
	 */
	private static function purge_state() {
		return wp_parse_args(
			(array) get_option( self::PURGE_OPTION, array() ),
			array(
				'last'    => 0,
				'pending' => 0,
			)
		);
	}

	/**
	 * resolve() without the filter.
	 *
	 * @param object|array $row     Listing row.
	 * @param string       $context Context.
	 * @return array
	 */
	private static function pick( $row, $context ) {
		$result = self::empty_result();

		// 0: the owner's image.
		$owner = self::shown_url( self::field( $row, 'custom_featured_image' ) );
		if ( '' !== $owner ) {
			return self::with( $result, $owner, 'owner', self::TIER_OWNER );
		}

		// 1: the street-view photo.
		$stored = self::field( $row, 'mapillary_image_url' );
		$kind   = self::stored_kind( $stored );
		$key    = ( 'signed' === $kind || 'mapillary' === $kind ) ? self::image_key( $row ) : '';

		if ( 'signed' === $kind ) {
			// A listing page that leaves out an expired link is cached only
			// briefly when the renewal job will bring the photo back.
			$link = TURNKEYDIR_Mapillary_API::displayable_url( $stored, 'single' === $context && self::renewable( $row, $key ) );
			if ( '' !== $link ) {
				return self::add_viewer( self::with( $result, $link, 'mapillary', self::TIER_STREET ), $row, $stored, $key, $context );
			}
		} elseif ( 'mapillary' === $kind && '' !== $key ) {
			// Stored as a viewer link: its picture comes from the cache (a
			// miss only queues the fetch). City cards show the viewer itself.
			$result = self::add_viewer( self::with( $result, '', 'mapillary', self::TIER_STREET ), $row, $stored, $key, $context );
			if ( 'city' !== $context || '' === $result['embed_url'] ) {
				$result['url'] = self::thumbnail( $key );
			}
			if ( '' === $result['url'] && in_array( $context, self::$image_only, true ) ) {
				$next = self::imported( $row, $stored, $kind );
				if ( '' !== $next ) {
					$result['url']    = $next;
					$result['source'] = 'photo';
					$result['badge']  = false;
				}
			}
			return $result;
		} elseif ( 'other' === $kind ) {
			// Up to 3.1.3 an image uploaded in Edit Listing was stored in the
			// street-view column: it counts as the owner's image.
			$legacy = self::shown_url( $stored );
			if ( '' !== $legacy && self::is_upload( $legacy ) ) {
				return self::with( $result, $legacy, 'owner', self::TIER_OWNER );
			}
			// Any other image there (a URL pasted in Edit Listing, or one
			// stored by an older version) is shown before the imported photo,
			// as in 3.1.3. It sorts with the imported photos.
			if ( '' !== $legacy ) {
				return self::with( $result, $legacy, 'photo', self::TIER_PHOTO );
			}
		}

		// 2: the photo from imported data.
		$photo = self::imported( $row, $stored, $kind );
		if ( '' !== $photo ) {
			return self::with( $result, $photo, 'photo', self::TIER_PHOTO );
		}

		// 3: the placeholder.
		return $result;
	}

	/**
	 * The imported photo: the photo column, else an image that an older
	 * version stored in the street-view column. (pick() shows such an image
	 * before the photo column; here it only matters for the "photo" data key
	 * and for viewer links, which never hold one.)
	 *
	 * @param object|array $row    Listing row.
	 * @param string       $stored mapillary_image_url value.
	 * @param string       $kind   stored_kind() of it.
	 * @return string
	 */
	private static function imported( $row, $stored, $kind ) {
		$photo = self::shown_url( self::field( $row, 'photo' ) );
		if ( '' !== $photo ) {
			return $photo;
		}
		if ( 'other' === $kind ) {
			$legacy = self::shown_url( $stored );
			if ( '' !== $legacy && ! self::is_upload( $legacy ) ) {
				return $legacy;
			}
		}
		return '';
	}

	/**
	 * Add the Mapillary viewer link for the context (single-listing view
	 * mode from Settings, split view on city pages, photo view elsewhere).
	 *
	 * @param array        $result  Result so far.
	 * @param object|array $row     Listing row.
	 * @param string       $stored  mapillary_image_url value.
	 * @param string       $key     Mapillary image ID ('' = not stored).
	 * @param string       $context Context.
	 * @return array
	 */
	private static function add_viewer( $result, $row, $stored, $key, $context ) {
		$modes = array(
			'single' => 'single-listing',
			'city'   => 'city-page',
		);
		$mode  = isset( $modes[ $context ] ) ? $modes[ $context ] : 'search-page';

		// Without a stored image ID, listing and city pages look for one
		// cached for the location (no API call during a page view).
		$input  = '' !== $key ? TURNKEYDIR_Mapillary_API::get_legacy_embed_url( $key, false, 'photo' ) : $stored;
		$viewer = (string) TURNKEYDIR_Mapillary_API::get_mapillary_url_with_view_mode( $input, $mode, is_object( $row ) ? $row : (object) $row );
		if ( TURNKEYDIR_Mapillary_API::is_mapillary_embed_url( $viewer ) ) {
			$result['embed_url'] = $viewer;
			if ( '' === $key && preg_match( '/[?&]image_key=(\d+)/', $viewer, $m ) ) {
				$key = $m[1];
			}
		}
		$result['image_key'] = $key;
		return $result;
	}

	/**
	 * Cached street-view picture for an image ID ('' while it is fetched in
	 * the background). Never waits on the Mapillary API, not even in
	 * wp-admin, so no page or screen stalls when the API is slow.
	 *
	 * @param string $key Mapillary image ID.
	 * @return string
	 */
	private static function thumbnail( $key ) {
		if ( ! array_key_exists( $key, self::$thumbs ) ) {
			self::$thumbs[ $key ] = (string) TURNKEYDIR_Mapillary_API::cached_thumbnail_url( $key, 1024 );
		}
		return self::$thumbs[ $key ];
	}

	/**
	 * A stored image URL as it may be shown (see usable()), recording signed
	 * links printed on this page for the page-cache lifetime.
	 *
	 * @param string $url Stored value.
	 * @return string '' when it must not be shown.
	 */
	private static function shown_url( $url ) {
		$url = TURNKEYDIR_Mapillary_API::displayable_url( $url );
		return ( '' !== $url && self::is_image_url( $url ) ) ? $url : '';
	}

	/**
	 * Whether a stored image URL may be shown: not a marker of the photo
	 * job, not a signed link about to expire, see is_image_url(). No side
	 * effects.
	 *
	 * @param string $url Stored value.
	 * @return bool
	 */
	private static function usable( $url ) {
		return '' !== $url && ! self::is_marker( $url ) && self::still_valid( $url ) && self::is_image_url( $url );
	}

	/**
	 * Whether a URL can be an image file: an http(s) URL, not on a blocked
	 * host and not a Mapillary viewer or app page (those are web pages).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_image_url( $url ) {
		return self::is_web_url( $url ) && self::host_allowed( $url ) && ! self::is_viewer_page( $url );
	}

	/**
	 * Whether a URL is a page on mapillary.com (the viewer or the app).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_viewer_page( $url ) {
		if ( false === stripos( $url, 'mapillary.com' ) ) {
			return false;
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) && in_array( strtolower( rtrim( $host, '.' ) ), array( 'mapillary.com', 'www.mapillary.com' ), true );
	}

	/**
	 * Whether a signed link is valid long enough to be printed (other URLs
	 * always are). Same rule as TURNKEYDIR_Mapillary_API::displayable_url().
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function still_valid( $url ) {
		if ( ! TURNKEYDIR_Mapillary_API::is_signed_cdn_url( $url ) ) {
			return true;
		}
		$expires = TURNKEYDIR_Mapillary_API::signed_url_expiry( $url );
		return $expires <= 0 || $expires >= time() + TURNKEYDIR_Mapillary_API::MIN_VALIDITY;
	}

	/**
	 * What the street-view column holds: none (empty or a marker of the
	 * photo job), signed (a signed photo link), mapillary (a Mapillary
	 * viewer link) or other (an image stored there by an older version or
	 * pasted in Edit Listing).
	 *
	 * @param string $stored mapillary_image_url value.
	 * @return string
	 */
	private static function stored_kind( $stored ) {
		if ( '' === $stored || self::is_marker( $stored ) ) {
			return 'none';
		}
		// The signed-link test only looks for "fbcdn.net"/"scontent", so the
		// URL must also pass the checks every other image gets.
		if ( TURNKEYDIR_Mapillary_API::is_signed_cdn_url( $stored ) && self::is_image_url( $stored ) ) {
			return 'signed';
		}
		return false !== stripos( $stored, 'mapillary.com' ) ? 'mapillary' : 'other';
	}

	/**
	 * Whether a value is a marker of the photo job ('0' no coverage,
	 * 'err'/'err2' retry).
	 *
	 * @param string $value Stored value.
	 * @return bool
	 */
	private static function is_marker( $value ) {
		return in_array( $value, array( '0', 'err', 'err2' ), true );
	}

	/**
	 * Whether a URL is an absolute http(s) URL.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_web_url( $url ) {
		return 1 === preg_match( '#^https?://#i', $url );
	}

	/**
	 * Whether a URL is an image uploaded with the plugin
	 * (uploads/turnkeydir-listings/, see turnkeydir_is_manual_upload()).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_upload( $url ) {
		$site = self::site_id();
		if ( ! isset( self::$upload_paths[ $site ] ) ) {
			$uploads                     = wp_upload_dir( null, false );
			$path                        = isset( $uploads['baseurl'] ) ? wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ) : '';
			self::$upload_paths[ $site ] = rtrim( (string) $path, '/' ) . '/turnkeydir-listings/';
		}
		return false !== strpos( $url, self::$upload_paths[ $site ] );
	}

	/**
	 * Mapillary image ID stored for a row ('' = unknown).
	 *
	 * @param object|array $row Listing row.
	 * @return string
	 */
	private static function image_key( $row ) {
		return (string) TURNKEYDIR_Mapillary_API::stored_image_key( is_object( $row ) ? $row : (object) $row );
	}

	/**
	 * Whether the renewal job can bring back an expired street-view photo
	 * (it needs the image ID or the location).
	 *
	 * @param object|array $row Listing row.
	 * @param string       $key Mapillary image ID.
	 * @return bool
	 */
	private static function renewable( $row, $key ) {
		if ( '' !== $key ) {
			return true;
		}
		$lat = self::field( $row, 'latitude' );
		$lng = self::field( $row, 'longitude' );
		return is_numeric( $lat ) && is_numeric( $lng ) && 0.0 !== (float) $lat && 0.0 !== (float) $lng;
	}

	/**
	 * Blocked image hosts, lower case, without leading dots (read once per
	 * request: host_allowed() runs for every row when tiers are worked out).
	 *
	 * @return string[]
	 */
	private static function blocked_hosts() {
		if ( null === self::$blocked ) {
			$hosts         = function_exists( 'turnkeydir_blocked_image_hosts' ) ? turnkeydir_blocked_image_hosts() : array( 'google.com', 'googleapis.com' );
			self::$blocked = array();
			foreach ( (array) $hosts as $host ) {
				$host = is_string( $host ) ? strtolower( trim( $host, " \t\n\r\0\x0B." ) ) : '';
				if ( '' !== $host ) {
					self::$blocked[] = $host;
				}
			}
		}
		return self::$blocked;
	}

	/**
	 * A column of a row (object or array), trimmed; '' when missing.
	 *
	 * @param object|array $row  Listing row.
	 * @param string       $name Column.
	 * @return string
	 */
	private static function field( $row, $name ) {
		if ( is_object( $row ) ) {
			$value = isset( $row->$name ) ? $row->$name : '';
		} else {
			$value = isset( $row[ $name ] ) ? $row[ $name ] : '';
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Set the winning image.
	 *
	 * @param array  $result Result.
	 * @param string $url    Image URL ('' = only a viewer for now).
	 * @param string $source owner|mapillary|photo.
	 * @param int    $tier   Tier.
	 * @return array
	 */
	private static function with( $result, $url, $source, $tier ) {
		$result['url']    = $url;
		$result['source'] = $source;
		$result['tier']   = $tier;
		$result['badge']  = 'mapillary' === $source;
		return $result;
	}

	/**
	 * Result for a listing without an image.
	 *
	 * @return array
	 */
	private static function empty_result() {
		return array(
			'url'       => '',
			'source'    => 'none',
			'tier'      => self::TIER_NONE,
			'embed_url' => '',
			'image_key' => '',
			'badge'     => false,
		);
	}

	/**
	 * A filtered result with every key and the right types.
	 *
	 * @param mixed $filtered Filter result.
	 * @param array $result   Result before the filter.
	 * @return array
	 */
	private static function normalise( $filtered, $result ) {
		if ( is_array( $filtered ) ) {
			$result = array_merge( $result, array_intersect_key( $filtered, $result ) );
		}
		$sources = array( 'owner', 'mapillary', 'photo', 'none' );
		$tiers   = array( self::TIER_OWNER, self::TIER_STREET, self::TIER_PHOTO, self::TIER_NONE );
		return array(
			'url'       => is_scalar( $result['url'] ) ? (string) $result['url'] : '',
			'source'    => in_array( $result['source'], $sources, true ) ? $result['source'] : 'none',
			'tier'      => is_numeric( $result['tier'] ) && in_array( (int) $result['tier'], $tiers, true ) ? (int) $result['tier'] : self::TIER_NONE,
			'embed_url' => is_scalar( $result['embed_url'] ) ? (string) $result['embed_url'] : '',
			'image_key' => is_scalar( $result['image_key'] ) ? (string) $result['image_key'] : '',
			'badge'     => (bool) $result['badge'],
		);
	}
}

// Keep stored tiers current after Pro imports (each chunk, then once at the
// end, after the plugin's own cache refresh), and run the background worker.
add_action( 'turnkeydir_listings_imported', array( 'TURNKEYDIR_Listing_Image', 'on_listings_imported' ), 10, 2 );
add_action( 'turnkeydir_post_import_complete', array( 'TURNKEYDIR_Listing_Image', 'on_import_complete' ), 20, 1 );
add_action( TURNKEYDIR_Listing_Image::WORKER_HOOK, array( 'TURNKEYDIR_Listing_Image', 'run_worker' ), 10, 0 );
