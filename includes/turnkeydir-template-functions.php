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
 * The filters of a niche search page (modern-niche.php), from its address.
 *
 * Read here, not in the template, because the canonical address needs the
 * number of pages of the filtered list before the template runs.
 *
 * @since 3.1.12
 * @return array Filters for TURNKEYDIR_Dynamic_Routing::get_category_count() and
 *               get_category_businesses(), and 'location' as the visitor chose it.
 */
function turnkeydir_niche_filters() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only request parameters; sanitized/validated here; no state change.
	$location = isset( $_GET['location'] ) ? sanitize_text_field( wp_unslash( $_GET['location'] ) ) : '';

	// Rating: 0-5, at most 1 decimal place.
	$rating = 0;
	if ( isset( $_GET['rating'] ) && is_numeric( $_GET['rating'] ) && (float) $_GET['rating'] >= 0 && (float) $_GET['rating'] <= 5 ) {
		$rating = round( (float) $_GET['rating'], 1 );
	}

	$sort = isset( $_GET['sort'] ) ? sanitize_text_field( wp_unslash( $_GET['sort'] ) ) : '';
	if ( ! in_array( $sort, array( 'featured', 'rating', 'reviews', 'distance', 'name', 'newest' ), true ) ) {
		$sort = 'featured';
	}

	$filters = array(
		'search_term'    => isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '',
		'location'       => $location,
		'country_filter' => '',
		'state_filter'   => '',
		'city_filter'    => '',
		'rating_filter'  => $rating,
		'sort_by'        => $sort,
		'open_now'       => isset( $_GET['open_now'] ) ? intval( $_GET['open_now'] ) : 0,
		'verified'       => isset( $_GET['verified'] ) ? intval( $_GET['verified'] ) : 0,
		'min_reviews'    => isset( $_GET['min_reviews'] ) ? intval( $_GET['min_reviews'] ) : 0,
		'distance'       => isset( $_GET['distance'] ) ? intval( $_GET['distance'] ) : 0,
		'service_type'   => isset( $_GET['service_type'] ) ? sanitize_text_field( wp_unslash( $_GET['service_type'] ) ) : '',
		'user_lat'       => isset( $_GET['user_lat'] ) ? floatval( $_GET['user_lat'] ) : null,
		'user_lng'       => isset( $_GET['user_lng'] ) ? floatval( $_GET['user_lng'] ) : null,
	);
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	// "City, State, Country", "State, Country" or "Country".
	if ( ! empty( $location ) ) {
		$parts = array_map( 'trim', explode( ',', $location ) );
		if ( count( $parts ) >= 3 ) {
			list( $filters['city_filter'], $filters['state_filter'], $filters['country_filter'] ) = $parts;
		} elseif ( 2 === count( $parts ) ) {
			list( $filters['state_filter'], $filters['country_filter'] ) = $parts;
		} else {
			$filters['country_filter'] = $parts[0];
		}
	}

	return $filters;
}

/**
 * The filters of a city page (dynamic-city.php), from its address.
 *
 * @since 3.1.12
 * @return array Filters for TURNKEYDIR_Dynamic_Routing::get_route_businesses().
 */
function turnkeydir_city_filters() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only request parameters; sanitized/validated here; no state change.
	// Rating: 0-5, at most 1 decimal place.
	$rating = 0;
	if ( isset( $_GET['rating'] ) && is_numeric( $_GET['rating'] ) && (float) $_GET['rating'] >= 0 && (float) $_GET['rating'] <= 5 ) {
		$rating = round( (float) $_GET['rating'], 1 );
	}

	$sort = isset( $_GET['sort'] ) ? sanitize_text_field( wp_unslash( $_GET['sort'] ) ) : '';
	if ( ! in_array( $sort, array( 'sponsored', 'rating', 'reviews', 'name', 'newest', 'distance' ), true ) ) {
		$sort = 'sponsored';
	}

	return array(
		'rating_filter' => $rating,
		// At most 200 characters.
		'search_term'   => isset( $_GET['search'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['search'] ) ), 0, 200 ) : '',
		'sort_by'       => $sort,
	);
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}

/**
 * Listings per page: 20 to 50 on niche pages (?per_page=), 10 on city pages.
 *
 * @since 3.1.12
 * @param string $type Page type, see TURNKEYDIR_Router::route_type().
 * @return int
 */
function turnkeydir_list_per_page( $type ) {
	if ( 'city' === $type ) {
		return 10;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request parameter; limited here; no state change.
	return isset( $_GET['per_page'] ) ? max( 20, min( 50, intval( $_GET['per_page'] ) ) ) : 20;
}

/**
 * How many listings the list on the current page has, with its filters.
 * Counted once per page load, however often this is called.
 *
 * @since 3.1.12
 * @param string $type Page type, see TURNKEYDIR_Router::route_type().
 * @return int 0 for pages without a list of listings.
 */
function turnkeydir_list_total( $type ) {
	if ( 'city' === $type ) {
		$filters = turnkeydir_city_filters();
		unset( $filters['sort_by'] ); // The order doesn't change the number.
		return (int) TURNKEYDIR_Dynamic_Routing::get_route_count( $filters );
	}
	if ( ! in_array( $type, array( 'niche', 'niche_page' ), true ) ) {
		return 0;
	}
	$category = (string) get_query_var( 'turnkeydir_category' );
	if ( '' === $category ) {
		// The landing page before TURNKEYDIR_Router::template_redirect() has set
		// its niche (Rank Math asks for the canonical address on `wp`).
		$category = sanitize_title( (string) get_option( 'turnkeydir_niche_page_category' ) );
		if ( '' === $category ) {
			$category = (string) get_option( 'turnkeydir_niche_page_slug' );
		}
	}
	return (int) TURNKEYDIR_Dynamic_Routing::get_category_count( $category, turnkeydir_niche_filters() );
}

/**
 * The page number asked for in the address: a whole number from 1 (nothing,
 * 0, a negative number or text: 1). It may be higher than the list has
 * pages, so don't use it in a query or a cache key: use
 * turnkeydir_current_page().
 *
 * The niche landing page is a real WordPress page, where `?page=N` is
 * reserved by WordPress (it 404s without <!--nextpage-->), so niche pages
 * use `?tkd_page=N`; city pages use `?page=N`. Country, state and listing
 * pages show no page numbers.
 *
 * @since 3.1.12
 * @param string $type Page type, see TURNKEYDIR_Router::route_type().
 * @return int
 */
function turnkeydir_requested_page( $type ) {
	if ( in_array( $type, array( 'country', 'state', 'listing' ), true ) ) {
		return 1;
	}
	foreach ( 'city' === $type ? array( 'page' ) : array( 'tkd_page', 'page' ) as $name ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only pagination parameter.
		if ( isset( $_GET[ $name ] ) ) {
			return is_scalar( $_GET[ $name ] ) ? max( 1, (int) $_GET[ $name ] ) : 1;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}
	return 1;
}

/**
 * Current page number for directory pagination, limited to the pages the
 * list really has (a number that is too high: the last page).
 *
 * @since 3.1.4
 * @since 3.1.12 The limit is the number of pages of the list, with its
 *               filters and "per page" (it was always 1,000). Added $type.
 *
 * @param int|null $max  Upper bound; null = the number of pages of the list.
 * @param string   $type Page type; '' = TURNKEYDIR_Router::route_type().
 * @return int
 */
function turnkeydir_current_page( $max = null, $type = '' ) {
	if ( '' === $type ) {
		$type = TURNKEYDIR_Router::route_type();
	}
	$page = turnkeydir_requested_page( $type );
	if ( $page > 1 && null === $max ) {
		$max = (int) ceil( turnkeydir_list_total( $type ) / turnkeydir_list_per_page( $type ) );
	}
	return 1 === $page ? 1 : max( 1, min( (int) $max, $page ) );
}

/**
 * Open/closed data for the niche page cards.
 *
 * @param string                   $business_hours_string Stored working hours.
 * @param DateTimeZone|string|null $tz                    Since 3.1.9: the business's time zone
 *                                                        (IANA name); null or '' = the site's.
 * @return array{is_open: bool|null, closes_at: string, opens_at: string}
 */
function turnkeydir_parse_business_hours_status( $business_hours_string, $tz = null ) {
	$status = TURNKEYDIR_Hours::status( $business_hours_string, null, $tz );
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
 * @param string                   $hours_text Stored working hours.
 * @param DateTimeZone|string|null $tz         Since 3.1.9: the business's time zone
 *                                             (IANA name); null or '' = the site's.
 * @return array{is_open: bool, today_hours: string}|null
 */
function turnkeydir_city_parse_open_status( $hours_text, $tz = null ) {
	$status = TURNKEYDIR_Hours::status( $hours_text, null, $tz );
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
 * @param string                   $working_hours_raw Stored working hours.
 * @param DateTimeZone|string|null $tz                Since 3.1.9: the business's time zone
 *                                                    (IANA name); null or '' = the site's.
 * @return array{is_open: bool|null, label: string}
 */
function turnkeydir_state_business_hours_today( $working_hours_raw, $tz = null ) {
	$status = TURNKEYDIR_Hours::status( $working_hours_raw, null, $tz );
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
 * Address of a listing for display: the stored address, plus the wanted
 * parts it doesn't end with yet. Many listings store the whole address
 * ("315 Carrick Ave, Pittsburgh, PA 15210"), others only the street.
 *
 * @since 3.1.13
 * @param object|array $listing Listing row (address, city, state, postal_code, country).
 * @param string[]     $parts   Parts to show: city, state, postal_code, country.
 * @return string Not escaped.
 */
function turnkeydir_full_address( $listing, $parts = array( 'city', 'state' ) ) {
	return TURNKEYDIR_Address::full( $listing, $parts );
}

/**
 * Only the street part of a listing's address, for structured data
 * (streetAddress), where the city, state and postcode have their own fields.
 *
 * @since 3.1.13
 * @param object|array $listing Listing row (address, city, state, postal_code, country).
 * @return string Not escaped.
 */
function turnkeydir_street_address( $listing ) {
	return TURNKEYDIR_Address::street( $listing );
}

/**
 * The small line under a listing's highlights ("Family Owned", "Licensed"):
 * they come from the business itself.
 *
 * @since 3.1.13
 * @param int         $listing_id Listing id.
 * @param object|null $business   Listing row.
 * @return string Plain text, '' for no line. Not escaped.
 */
function turnkeydir_highlights_note( $listing_id, $business = null ) {
	$site = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	$site = '' !== $site ? $site : (string) wp_parse_url( home_url(), PHP_URL_HOST );
	/* translators: %s: name of the website */
	$note = sprintf( __( 'Provided by the business. Not checked by %s.', 'turnkey-directories' ), $site );

	/**
	 * Filters the small line under the "Business Highlights" of a listing.
	 *
	 * @since 3.1.13
	 * @param string      $note       Plain text. Return '' to show no line.
	 * @param int         $listing_id Listing id.
	 * @param object|null $business   Listing row.
	 */
	return trim( (string) apply_filters( 'turnkeydir_highlights_note', $note, (int) $listing_id, $business ) );
}

/**
 * White or dark text for a button in the given colour. The owner's button
 * runs from 90% to 70% of its colour, so the lighter end counts.
 *
 * @since 3.1.13
 * @param int $r Red, 0-255.
 * @param int $g Green, 0-255.
 * @param int $b Blue, 0-255.
 * @return string Hex colour.
 */
function turnkeydir_button_text_color( $r, $g, $b ) {
	$light = 0;
	foreach ( array( array( $r, 0.2126 ), array( $g, 0.7152 ), array( $b, 0.0722 ) ) as $part ) {
		$value  = ( 0.7 * $part[0] + 0.3 * 255 ) / 255;
		$light += $part[1] * ( $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 ) );
	}
	// Contrast with white (WCAG): at least 3 to 1.
	return 1.05 / ( $light + 0.05 ) >= 3 ? '#ffffff' : '#1a1a1a';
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
 * Several ranges separated by "," or ";" are formatted one by one
 * ("7:30 AM - 12:00 PM, 12:30 PM - 4:00 PM" → "7:30AM - 12:00PM,
 * 12:30PM - 4:00PM"); up to 3.1.8 one greedy match swallowed every range
 * but the last. Parts that are not a range are kept as they are.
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
	$parts = preg_split( '/\s*[,;]\s*/', trim( $hours_str ), -1, PREG_SPLIT_NO_EMPTY );
	if ( ! is_array( $parts ) ) {
		$parts = array();
	}
	$out     = array();
	$matched = false;
	foreach ( $parts as $part ) {
		// "a - b" with a hyphen, figure dash, en dash, em dash or minus sign
		// (UTF-8 byte sequences, so invalid UTF-8 can't make the match fail).
		if ( preg_match( '/^(.+?)\s*(?:-|\xE2\x80[\x92\x93\x94]|\xE2\x88\x92)\s*(.+)$/', $part, $m ) ) {
			$open  = turnkeydir_format_time_ampm( $m[1], $compact );
			$close = turnkeydir_format_time_ampm( $m[2], $compact );
			if ( '' !== $open && '' !== $close ) {
				$out[]   = $open . ' - ' . $close;
				$matched = true;
				continue;
			}
		}
		$out[] = $part;
	}
	if ( $matched ) {
		return implode( ', ', $out );
	}
	// No range at all: a single time ("14:00" → "2:00PM"), as before.
	$single = turnkeydir_format_time_ampm( $hours_str, $compact );
	return $single ? $single : $hours_str;
}

/**
 * Everything a template needs for a listing's hours and live Open/Closed
 * status, worked out in the business's own time zone.
 *
 * @since 3.1.9
 * @param object|array $row Listing row (working_hours, time_zone, country,
 *                          state, latitude, longitude; any may be missing).
 * @param string|null  $raw Hours to read instead of the row's working_hours
 *                          (for example the admin override); null = the row's.
 * @return array{has: bool, tz: string, status: array, live: string, week: array}
 *         has:    the hours could be read (print the badge and hours box);
 *         tz:     the listing's IANA time zone, '' = the site's;
 *         status: TURNKEYDIR_Hours::status_for_week() for now in that zone
 *                 (is_open true|false|null, today, opens_at, closes_at, day);
 *         live:   JSON for the data-tkd-live attribute, '' without hours;
 *         week:   the parsed week (TURNKEYDIR_Hours::parse()).
 */
function turnkeydir_listing_hours_state( $row, $raw = null ) {
	if ( null === $raw ) {
		if ( is_array( $row ) ) {
			$raw = isset( $row['working_hours'] ) ? $row['working_hours'] : '';
		} elseif ( is_object( $row ) ) {
			$raw = isset( $row->working_hours ) ? $row->working_hours : '';
		} else {
			$raw = '';
		}
	}
	if ( is_array( $raw ) || is_object( $raw ) ) {
		$raw = (string) wp_json_encode( $raw );
	} elseif ( ! is_scalar( $raw ) ) {
		$raw = '';
	}
	$raw = (string) $raw;

	$hours_class = class_exists( 'TURNKEYDIR_Hours' );
	$week        = $hours_class ? TURNKEYDIR_Hours::parse( $raw ) : array();
	if ( ! is_array( $week ) ) {
		$week = array();
	}

	$tz = '';
	if ( ( is_object( $row ) || is_array( $row ) ) && class_exists( 'TURNKEYDIR_Timezone' ) && method_exists( 'TURNKEYDIR_Timezone', 'for_listing' ) ) {
		$tz = (string) TURNKEYDIR_Timezone::for_listing( $row );
	}

	$status = array();
	if ( $hours_class && method_exists( 'TURNKEYDIR_Hours', 'status_for_week' ) ) {
		$status = TURNKEYDIR_Hours::status_for_week( $week, null, $tz );
	} elseif ( $hours_class ) {
		$status = TURNKEYDIR_Hours::status( $raw, null, $tz );
	}
	$status = array_merge(
		array(
			'is_open'   => null,
			'today'     => '',
			'opens_at'  => '',
			'closes_at' => '',
			'day'       => 0,
		),
		is_array( $status ) ? $status : array()
	);
	if ( empty( $status['day'] ) ) {
		$zone = null;
		if ( '' !== $tz && class_exists( 'TURNKEYDIR_Timezone' ) && method_exists( 'TURNKEYDIR_Timezone', 'zone' ) ) {
			$zone = TURNKEYDIR_Timezone::zone( $tz );
		}
		if ( ! $zone instanceof DateTimeZone ) {
			$zone = wp_timezone();
		}
		$local         = new DateTimeImmutable( 'now', $zone );
		$status['day'] = (int) $local->format( 'N' );
	}
	$status['day'] = (int) $status['day'];

	$live = '';
	if ( ! empty( $week ) && $hours_class && method_exists( 'TURNKEYDIR_Hours', 'client_data' ) ) {
		$data = TURNKEYDIR_Hours::client_data( $week, $tz );
		if ( is_array( $data ) ) {
			$json = wp_json_encode( $data );
			if ( is_string( $json ) ) {
				$live = $json;
			}
		}
	}

	return array(
		'has'    => ! empty( $week ),
		'tz'     => $tz,
		'status' => $status,
		'live'   => $live,
		'week'   => $week,
	);
}

/**
 * The extra data-tkd-* attributes of a live hours element, as name (without
 * "data-tkd-") => attribute value, not yet escaped. Only the names the
 * live-hours script reads are kept. Arrays are JSON-encoded as lists
 * ([open value, closed value]); true becomes "1"; null and false leave the
 * attribute out.
 *
 * @since 3.1.9
 * @param array $pairs classes|icons|labels|aria|bg|display|kind|today-class|rotate|hide => value.
 * @return array<string,string>
 */
function turnkeydir_live_hours_attr_values( array $pairs ) {
	$allowed = array( 'classes', 'icons', 'labels', 'aria', 'bg', 'display', 'kind', 'today-class', 'rotate', 'hide' );
	$out     = array();
	foreach ( $pairs as $key => $value ) {
		if ( ! in_array( $key, $allowed, true ) || null === $value || false === $value ) {
			continue;
		}
		if ( true === $value ) {
			$value = '1';
		} elseif ( is_array( $value ) ) {
			$value = wp_json_encode( array_values( $value ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		}
		if ( ! is_scalar( $value ) || false === $value ) {
			continue;
		}
		$out[ $key ] = (string) $value;
	}
	return $out;
}

/**
 * The attributes that make an element "live" (see
 * public/js/turnkeydir-live-hours.js): ' data-tkd-live="…"' plus one
 * ' data-tkd-{name}="…"' per entry of $pairs. Every value is escaped with
 * esc_attr(). Empty when $live is empty (no readable hours).
 *
 * To print them, use turnkeydir_live_hours_attrs().
 *
 * @since 3.1.9
 * @param string|array $live  The 'live' JSON from turnkeydir_listing_hours_state()
 *                            (or the TURNKEYDIR_Hours::client_data() array).
 * @param array        $pairs See turnkeydir_live_hours_attr_values().
 * @return string
 */
function turnkeydir_get_live_hours_attrs( $live, array $pairs = array() ) {
	if ( is_array( $live ) ) {
		$live = wp_json_encode( $live );
	}
	$live = is_string( $live ) ? $live : '';
	if ( '' === $live ) {
		return '';
	}
	$html = ' data-tkd-live="' . esc_attr( $live ) . '"';
	foreach ( turnkeydir_live_hours_attr_values( $pairs ) as $key => $value ) {
		$html .= ' data-tkd-' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
	}
	return $html;
}

/**
 * Print the live hours attributes inside an element's start tag, for
 * example turnkeydir_live_hours_attrs( $state['live'], array( 'classes' =>
 * array( 'status-open', 'status-closed' ), 'labels' => array( __( 'Open' ),
 * __( 'Closed' ) ) ) ) right after the class attribute of the badge.
 * Prints nothing when $live is empty. Each value is escaped here, so the
 * call needs no escaping of its own.
 *
 * @since 3.1.9
 * @param string|array $live  See turnkeydir_get_live_hours_attrs().
 * @param array        $pairs See turnkeydir_live_hours_attr_values().
 */
function turnkeydir_live_hours_attrs( $live, array $pairs = array() ) {
	if ( is_array( $live ) ) {
		$live = wp_json_encode( $live );
	}
	$live = is_string( $live ) ? $live : '';
	if ( '' === $live ) {
		return;
	}
	printf( ' data-tkd-live="%s"', esc_attr( $live ) );
	foreach ( turnkeydir_live_hours_attr_values( $pairs ) as $key => $value ) {
		printf( ' data-tkd-%1$s="%2$s"', esc_attr( $key ), esc_attr( $value ) );
	}
}

/**
 * Load public/js/turnkeydir-live-hours.js, which keeps the Open/Closed
 * badges right on cached pages. Safe to call more than once and from inside
 * a template body (the script prints in the footer).
 *
 * @since 3.1.9
 */
function turnkeydir_enqueue_live_hours() {
	if ( ! did_action( 'init' ) || ! defined( 'TURNKEYDIR_PLUGIN_URL' ) ) {
		return;
	}
	$handle = 'turnkeydir-live-hours';
	if ( ! wp_script_is( $handle, 'registered' ) ) {
		wp_register_script( $handle, TURNKEYDIR_PLUGIN_URL . 'public/js/turnkeydir-live-hours.js', array(), TURNKEYDIR_VERSION, true );
	}
	if ( ! wp_script_is( $handle, 'enqueued' ) ) {
		wp_enqueue_script( $handle );
	}
	if ( false === has_filter( 'script_loader_tag', 'turnkeydir_live_hours_script_tag' ) ) {
		add_filter( 'script_loader_tag', 'turnkeydir_live_hours_script_tag', 10, 2 );
	}
}

/**
 * script_loader_tag: ask page optimisers (LiteSpeed Cache and others that
 * honour these attributes) not to defer, delay or combine the live-hours
 * script, so badges on cached pages are corrected when the page loads, not
 * after the visitor's first click or scroll. Only this script's tag changes.
 *
 * @since 3.1.9
 * @param string $tag    Script HTML.
 * @param string $handle Script handle.
 * @return string
 */
function turnkeydir_live_hours_script_tag( $tag, $handle ) {
	if ( 'turnkeydir-live-hours' !== $handle || ! is_string( $tag ) || false !== strpos( $tag, 'data-no-defer=' ) ) {
		return $tag;
	}
	// The tag carries id="turnkeydir-live-hours-js" (WordPress 5.5+); match it
	// so text inside any inline script printed with it is never touched.
	$count  = 0;
	$tagged = preg_replace( '/<script(?=[^>]*\sid\s*=\s*["\']turnkeydir-live-hours-js["\'])(?=[^>]*\ssrc\s*=)/i', '<script data-no-defer="1" data-no-optimize="1"', $tag, 1, $count );
	if ( is_string( $tagged ) && 0 === $count ) {
		$tagged = preg_replace( '/<script(?=[^>]*\ssrc\s*=)/i', '<script data-no-defer="1" data-no-optimize="1"', $tag, 1 );
	}
	return is_string( $tagged ) ? $tagged : $tag;
}

/**
 * LiteSpeed Cache: keep an "Open now" results page in the cache for at most
 * 5 minutes, so its list of open businesses doesn't go stale for hours (the
 * badges on it correct themselves in the browser either way). Hooked on
 * wp_footer at priority 1000 by the niche template, after the street-view
 * TTL at 999 (TURNKEYDIR_Mapillary_API::apply_page_cache_ttl()); LiteSpeed
 * keeps the last value set.
 *
 * @since 3.1.9
 */
function turnkeydir_open_now_page_cache_ttl() {
	if ( is_admin() ) {
		return;
	}
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own API.
	$configured = (int) apply_filters( 'litespeed_conf', 'cache-ttl_pub' );
	if ( $configured <= 0 ) {
		return; // LiteSpeed Cache is not active.
	}
	$wanted = 5 * MINUTE_IN_SECONDS;
	if ( $wanted < $configured ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own API.
		do_action( 'litespeed_control_set_ttl', $wanted );
	}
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
