<?php
/**
 * Helpers for the directory page templates.
 *
 * The route (niche / country / state / city) arrives as URL slugs. These
 * helpers return the values actually stored in the listings table for the
 * current route, for both queries and display, instead of guessing them
 * with str_replace('-', ' ', $slug) — which broke every name containing
 * punctuation ("St. Louis", "Winston-Salem", "Heating & Air").
 *
 * @package TurnKey_Directories
 * @since   3.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Query var holding each route level's slug.
 *
 * @return array<string,string>
 */
function turnkeydir_route_query_vars() {
	return array(
		'niche'   => 'turnkeydir_category',
		'country' => 'turnkeydir_country',
		'state'   => 'turnkeydir_state',
		'city'    => 'turnkeydir_city',
	);
}

/**
 * Stored values for a level of the current route (empty when unknown).
 *
 * @param string $level niche|country|state|city.
 * @return string[]
 */
function turnkeydir_route_values( $level ) {
	static $memo = array();

	$vars = turnkeydir_route_query_vars();
	if ( ! isset( $vars[ $level ] ) ) {
		return array();
	}

	$scope = class_exists( 'TURNKEYDIR_Router' ) ? TURNKEYDIR_Router::scope() : array();
	if ( ! empty( $scope[ $level ] ) ) {
		return $scope[ $level ];
	}

	// Not resolved by the router (e.g. the niche landing page, a real WP
	// page): resolve level by level from the query vars.
	$key = '';
	foreach ( $vars as $var ) {
		$key .= '|' . (string) get_query_var( $var );
	}
	$key = $level . $key;
	if ( isset( $memo[ $key ] ) ) {
		return $memo[ $key ];
	}

	$scope  = array();
	$result = array();
	foreach ( $vars as $scope_level => $var ) {
		$slug = (string) get_query_var( $var );
		if ( '' === $slug ) {
			break;
		}
		$values = TURNKEYDIR_Route_Registry::values( $scope_level, $slug, $scope );
		if ( empty( $values ) ) {
			break;
		}
		$scope[ $scope_level ] = $values;
		if ( $scope_level === $level ) {
			$result = $values;
			break;
		}
	}

	$memo[ $key ] = $result;
	return $result;
}

/**
 * The stored value for a level of the current route, for `= %s` queries.
 * Falls back to the historic de-hyphenated slug when unknown.
 *
 * @param string $level niche|country|state|city.
 * @return string
 */
function turnkeydir_route_value( $level ) {
	$values = turnkeydir_route_values( $level );
	if ( ! empty( $values ) ) {
		return $values[0];
	}
	$vars = turnkeydir_route_query_vars();
	return isset( $vars[ $level ] ) ? str_replace( '-', ' ', (string) get_query_var( $vars[ $level ] ) ) : '';
}

/**
 * Display label for a level of the current route.
 *
 * Niches are shown in Title Case (as before); place names are shown exactly
 * as stored ("St. Louis", "Coeur d'Alene"). Countries stored as ISO codes
 * are shown by name ("US" → "United States").
 *
 * @param string $level niche|country|state|city.
 * @return string
 */
function turnkeydir_route_label( $level ) {
	$values = turnkeydir_route_values( $level );
	if ( ! empty( $values ) ) {
		$label = $values[0];
	} else {
		$vars  = turnkeydir_route_query_vars();
		$slug  = isset( $vars[ $level ] ) ? (string) get_query_var( $vars[ $level ] ) : '';
		$label = ucwords( str_replace( '-', ' ', $slug ) );
	}

	if ( 'niche' === $level ) {
		return ucwords( $label );
	}
	if ( 'country' === $level ) {
		return turnkeydir_country_display_name( $label );
	}
	return $label;
}

/**
 * Human name for a stored country value (ISO codes → names).
 *
 * @param string $country Stored value or code.
 * @return string
 */
function turnkeydir_country_display_name( $country ) {
	$country = (string) $country;
	$names   = array(
		'US'  => __( 'United States', 'turnkey-directories' ),
		'USA' => __( 'United States', 'turnkey-directories' ),
		'CA'  => __( 'Canada', 'turnkey-directories' ),
		'UK'  => __( 'United Kingdom', 'turnkey-directories' ),
		'GB'  => __( 'United Kingdom', 'turnkey-directories' ),
		'AU'  => __( 'Australia', 'turnkey-directories' ),
		'DE'  => __( 'Germany', 'turnkey-directories' ),
		'FR'  => __( 'France', 'turnkey-directories' ),
		'IT'  => __( 'Italy', 'turnkey-directories' ),
		'ES'  => __( 'Spain', 'turnkey-directories' ),
		'BR'  => __( 'Brazil', 'turnkey-directories' ),
		'MX'  => __( 'Mexico', 'turnkey-directories' ),
	);
	$upper = strtoupper( $country );
	return isset( $names[ $upper ] ) ? $names[ $upper ] : $country;
}

/**
 * Current page number for directory pagination.
 *
 * The niche landing page is a real WordPress page, where `?page=N` is
 * reserved by WordPress (it 404s without <!--nextpage-->), so it uses
 * `?tkd_page=N`; virtual country/state/city pages keep `?page=N`.
 *
 * @param int $max Upper bound.
 * @return int
 */
function turnkeydir_current_page( $max = 1000 ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only pagination parameter.
	$page = 1;
	if ( isset( $_GET['tkd_page'] ) ) {
		$page = absint( $_GET['tkd_page'] );
	} elseif ( isset( $_GET['page'] ) ) {
		$page = absint( $_GET['page'] );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	return max( 1, min( (int) $max, $page ) );
}

/**
 * Open/closed data for the niche page cards.
 *
 * @param string $business_hours_string Stored working hours.
 * @return array{is_open: bool|null, closes_at: string, opens_at: string}
 */
function turnkeydir_parse_business_hours_status( $business_hours_string ) {
	$status = TURNKEYDIR_Hours::status( $business_hours_string );
	return array(
		'is_open'   => $status['is_open'],
		'closes_at' => $status['closes_at'],
		'opens_at'  => $status['opens_at'],
	);
}

/**
 * Open/closed data for the city page cards; null when today's hours are
 * unknown, so the card shows no status.
 *
 * @param string $hours_text Stored working hours.
 * @return array{is_open: bool, today_hours: string}|null
 */
function turnkeydir_city_parse_open_status( $hours_text ) {
	$status = TURNKEYDIR_Hours::status( $hours_text );
	if ( null === $status['is_open'] ) {
		return null;
	}
	return array(
		'is_open'     => $status['is_open'],
		'today_hours' => $status['today'],
	);
}

/**
 * Open/closed data and today's label for the state page cards.
 *
 * @param string $working_hours_raw Stored working hours.
 * @return array{is_open: bool|null, label: string}
 */
function turnkeydir_state_business_hours_today( $working_hours_raw ) {
	$status = TURNKEYDIR_Hours::status( $working_hours_raw );
	if ( null === $status['is_open'] ) {
		return array( 'is_open' => null, 'label' => '' );
	}
	$label = $status['today'];
	if ( '' === $status['opens_at'] ) {
		$label = $status['is_open'] ? __( 'Open 24 hours', 'turnkey-directories' ) : __( 'Closed today', 'turnkey-directories' );
	}
	return array( 'is_open' => $status['is_open'], 'label' => $label );
}

/**
 * Specialties shown for a niche (see turnkeydir_get_specialties_for_niche()).
 *
 * @param string $category Niche name.
 * @return array
 */
function turnkeydir_get_business_specialties( $category ) {
	return turnkeydir_get_specialties_for_niche( $category );
}

/**
 * Average position of the businesses that have coordinates.
 *
 * @param object[] $businesses Listing rows.
 * @return array{lat: float, lon: float}|null
 */
function turnkeydir_get_city_center_coordinates( $businesses ) {
	$lat_sum = 0.0;
	$lon_sum = 0.0;
	$count   = 0;
	foreach ( (array) $businesses as $business ) {
		$lat = floatval( isset( $business->latitude ) ? $business->latitude : 0 );
		$lon = floatval( isset( $business->longitude ) ? $business->longitude : 0 );
		if ( 0.0 !== $lat && 0.0 !== $lon ) {
			$lat_sum += $lat;
			$lon_sum += $lon;
			++$count;
		}
	}
	if ( 0 === $count ) {
		return null;
	}
	return array(
		'lat' => $lat_sum / $count,
		'lon' => $lon_sum / $count,
	);
}

/**
 * Non-empty field value from a listing object or array.
 *
 * @param object|array $data    Listing.
 * @param string       $key     Field name.
 * @param mixed        $default Fallback.
 * @return mixed
 */
function turnkeydir_get_field( $data, $key, $default = '' ) {
	if ( $data instanceof stdClass ) {
		return isset( $data->$key ) && '' !== $data->$key && null !== $data->$key ? $data->$key : $default;
	}
	if ( is_array( $data ) ) {
		return isset( $data[ $key ] ) && '' !== $data[ $key ] && null !== $data[ $key ] ? $data[ $key ] : $default;
	}
	return $default;
}

/**
 * 24h time ("14:00") → "2:00PM", or "2PM" when $compact and on the hour.
 *
 * @param string $time_str Time.
 * @param bool   $compact  Drop ":00".
 * @return string
 */
function turnkeydir_format_time_ampm( $time_str, $compact = false ) {
	$time_str = trim( (string) $time_str );
	if ( '' === $time_str ) {
		return '';
	}
	$ts = strtotime( $time_str );
	if ( false === $ts ) {
		return $time_str;
	}
	if ( $compact && 0 === (int) gmdate( 'i', $ts ) ) {
		return gmdate( 'gA', $ts );
	}
	return gmdate( 'g:iA', $ts );
}

/**
 * Hours string ("14:00 - 21:00") → "2:00PM - 9:00PM" (compact: "2PM - 9PM").
 *
 * @param string $hours_str Hours.
 * @param bool   $compact   Drop ":00".
 * @return string
 */
function turnkeydir_format_hours_ampm( $hours_str, $compact = false ) {
	$hours_str = (string) $hours_str;
	if ( in_array( strtolower( trim( $hours_str ) ), array( 'closed', '24/7', '' ), true ) ) {
		return $hours_str;
	}
	if ( preg_match( '/(.+)\s*-\s*(.+)/', $hours_str, $m ) ) {
		$open  = turnkeydir_format_time_ampm( $m[1], $compact );
		$close = turnkeydir_format_time_ampm( $m[2], $compact );
		if ( $open && $close ) {
			return $open . ' - ' . $close;
		}
	}
	$single = turnkeydir_format_time_ampm( $hours_str, $compact );
	return $single ? $single : $hours_str;
}

if ( ! function_exists( 'turnkeydir_listing_image' ) ) {
	/**
	 * The image a listing shows: the owner's image, else the street-view
	 * photo, else the photo from imported data, else none (see
	 * TURNKEYDIR_Listing_Image::resolve()).
	 *
	 * @since 3.1.4
	 * @param object|array $row     Listing row.
	 * @param string       $context card|json|city|single|og|schema|admin|portal.
	 * @return array{url: string, source: string, tier: int, embed_url: string, image_key: string, badge: bool}
	 */
	function turnkeydir_listing_image( $row, $context = 'card' ) {
		if ( ! class_exists( 'TURNKEYDIR_Listing_Image' ) ) {
			return array(
				'url'       => '',
				'source'    => 'none',
				'tier'      => 3,
				'embed_url' => '',
				'image_key' => '',
				'badge'     => false,
			);
		}
		return TURNKEYDIR_Listing_Image::resolve( $row, $context );
	}
}

/**
 * Whether an image URL is a listing photo uploaded in wp-admin
 * (uploads/turnkeydir-listings/).
 *
 * @param string $url Image URL.
 * @return bool
 */
function turnkeydir_is_manual_upload( $url ) {
	if ( empty( $url ) ) {
		return false;
	}
	$uploads = wp_upload_dir( null, false );
	$path    = wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
	return false !== strpos( $url, rtrim( (string) $path, '/' ) . '/turnkeydir-listings/' );
}

/**
 * Whether an image URL points at Facebook's CDN.
 *
 * @param string $url Image URL.
 * @return bool
 */
function turnkeydir_is_facebook_image( $url ) {
	return ! empty( $url ) && (
		false !== strpos( $url, 'fbcdn.net' ) ||
		false !== strpos( $url, 'facebook.com' ) ||
		false !== strpos( $url, 'scontent' )
	);
}

/**
 * Whether an image URL is on a host the plugin refuses to hot-link
 * (see turnkeydir_blocked_image_hosts()).
 *
 * @param string $url Image URL.
 * @return bool
 */
function turnkeydir_is_google_image_url( $url ) {
	return ! empty( $url ) && turnkeydir_is_blocked_image_host( $url );
}

/**
 * Whether an image URL came from imported data (not Mapillary, not an
 * upload, not a blocked host, not Facebook).
 *
 * @param string $url Image URL.
 * @return bool
 */
function turnkeydir_is_scraper_image( $url ) {
	return ! empty( $url ) &&
		! turnkeydir_is_mapillary_url( $url ) &&
		! turnkeydir_is_manual_upload( $url ) &&
		! turnkeydir_is_google_image_url( $url ) &&
		! turnkeydir_is_facebook_image( $url );
}

/**
 * Cached $wpdb->get_results() for the directory templates' aggregate
 * queries (popular cities, insights, ratings). The SQL is built from the
 * resolved route only, never from visitor input, so the key space is
 * bounded; entries clear with every listing change.
 *
 * @param string $sql Prepared SQL.
 * @param int    $ttl Seconds.
 * @return array
 */
function turnkeydir_cached_db_results( $sql, $ttl = HOUR_IN_SECONDS ) {
	return (array) TURNKEYDIR_Cache::remember(
		'tq_r_' . md5( $sql ),
		function () use ( $sql ) {
			global $wpdb;
			return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is prepared by the caller; result cached.
		},
		$ttl
	);
}

/**
 * Cached $wpdb->get_var() counterpart of turnkeydir_cached_db_results().
 *
 * @param string $sql Prepared SQL.
 * @param int    $ttl Seconds.
 * @return string|null
 */
function turnkeydir_cached_db_var( $sql, $ttl = HOUR_IN_SECONDS ) {
	return TURNKEYDIR_Cache::remember(
		'tq_v_' . md5( $sql ),
		function () use ( $sql ) {
			global $wpdb;
			return $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is prepared by the caller; result cached.
		},
		$ttl
	);
}

/**
 * Canonical URL of the current directory page (no filter/sort query
 * arguments; page number kept). Used for structured data and share links.
 *
 * home_url( REQUEST_URI ), used before 3.1.4, kept every query argument and
 * doubled the folder on sites installed in a subdirectory.
 *
 * @return string
 */
function turnkeydir_canonical_url() {
	if ( class_exists( 'TURNKEYDIR_SEO' ) ) {
		$context = TURNKEYDIR_SEO::context();
		if ( $context && ! empty( $context['canonical'] ) ) {
			return $context['canonical'];
		}
	}
	global $wp;
	$path = ( $wp instanceof WP ) ? (string) $wp->request : '';
	return home_url( user_trailingslashit( $path ) );
}
