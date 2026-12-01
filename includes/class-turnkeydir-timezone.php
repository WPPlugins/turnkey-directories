<?php
/**
 * The business's own time zone, for "open now" and the Open/Closed badges.
 *
 * A listing's hours are read on the business's clock, not on the site's:
 * a US-wide directory spans six time zones. for_listing() works out the
 * zone of a listing, in this order:
 *
 *  1 Stored    the time_zone column (an IANA name such as America/Chicago,
 *              imported from Outscraper's time_zone; DB 3.1).
 *  2 US state  the state's zone, with latitude/longitude cut-offs for the
 *              states that span two zones (fitted on real Outscraper data).
 *  3 Country   a country whose zones all keep the same offset all year.
 *  4 Site      '' — callers then use the site's time zone.
 *
 * The column is added by the 3.1 step of the upgrade ladder; until then
 * has_column() is false and nothing reads or writes it.
 *
 * @package TurnKey_Directories
 * @since   3.1.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Queries on the plugin's own listings table: the table name comes from
// $wpdb->prefix and a constant, everything else goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Timezone {

	/** Option: whether the listings table has the time_zone column ('1' / '0'). */
	const COLUMN_OPTION = 'turnkeydir_time_zone_column';

	/** Entries kept by each per-request memo before it starts again. */
	const MEMO_MAX = 1000;

	/**
	 * Old names (still accepted by PHP) → the current names every browser's
	 * Intl knows. Keys are lowercase.
	 */
	const ALIASES = array(
		'america/indianapolis' => 'America/Indiana/Indianapolis',
		'america/fort_wayne'   => 'America/Indiana/Indianapolis',
		'us/east-indiana'      => 'America/Indiana/Indianapolis',
		'america/knox_in'      => 'America/Indiana/Knox',
		'us/indiana-starke'    => 'America/Indiana/Knox',
		'america/louisville'   => 'America/Kentucky/Louisville',
		'us/eastern'           => 'America/New_York',
		'us/central'           => 'America/Chicago',
		'us/mountain'          => 'America/Denver',
		'us/pacific'           => 'America/Los_Angeles',
		'us/pacific-new'       => 'America/Los_Angeles',
		'us/arizona'           => 'America/Phoenix',
		'us/alaska'            => 'America/Anchorage',
		'us/hawaii'            => 'Pacific/Honolulu',
		'us/michigan'          => 'America/Detroit',
		'us/aleutian'          => 'America/Adak',
		'us/samoa'             => 'Pacific/Pago_Pago',
		'canada/atlantic'      => 'America/Halifax',
		'canada/central'       => 'America/Winnipeg',
		'canada/eastern'       => 'America/Toronto',
		'canada/mountain'      => 'America/Edmonton',
		'canada/newfoundland'  => 'America/St_Johns',
		'canada/pacific'       => 'America/Vancouver',
		'canada/saskatchewan'  => 'America/Regina',
		'canada/yukon'         => 'America/Whitehorse',
	);

	/**
	 * US state (and territory) → the zone most of it uses.
	 */
	const US_STATES = array(
		'AL' => 'America/Chicago',
		'AR' => 'America/Chicago',
		'IA' => 'America/Chicago',
		'IL' => 'America/Chicago',
		'KS' => 'America/Chicago',
		'LA' => 'America/Chicago',
		'MN' => 'America/Chicago',
		'MO' => 'America/Chicago',
		'MS' => 'America/Chicago',
		'ND' => 'America/Chicago',
		'NE' => 'America/Chicago',
		'OK' => 'America/Chicago',
		'SD' => 'America/Chicago',
		'TN' => 'America/Chicago',
		'TX' => 'America/Chicago',
		'WI' => 'America/Chicago',
		'CT' => 'America/New_York',
		'DC' => 'America/New_York',
		'DE' => 'America/New_York',
		'FL' => 'America/New_York',
		'GA' => 'America/New_York',
		'KY' => 'America/New_York',
		'MA' => 'America/New_York',
		'MD' => 'America/New_York',
		'ME' => 'America/New_York',
		'NC' => 'America/New_York',
		'NH' => 'America/New_York',
		'NJ' => 'America/New_York',
		'NY' => 'America/New_York',
		'OH' => 'America/New_York',
		'PA' => 'America/New_York',
		'RI' => 'America/New_York',
		'SC' => 'America/New_York',
		'VA' => 'America/New_York',
		'VT' => 'America/New_York',
		'WV' => 'America/New_York',
		'CO' => 'America/Denver',
		'MT' => 'America/Denver',
		'NM' => 'America/Denver',
		'UT' => 'America/Denver',
		'WY' => 'America/Denver',
		'CA' => 'America/Los_Angeles',
		'NV' => 'America/Los_Angeles',
		'OR' => 'America/Los_Angeles',
		'WA' => 'America/Los_Angeles',
		'AZ' => 'America/Phoenix',
		'AK' => 'America/Anchorage',
		'HI' => 'Pacific/Honolulu',
		'ID' => 'America/Boise',
		'IN' => 'America/Indiana/Indianapolis',
		'MI' => 'America/Detroit',
		'PR' => 'America/Puerto_Rico',
		'GU' => 'Pacific/Guam',
		'VI' => 'America/St_Thomas',
		'AS' => 'Pacific/Pago_Pago',
		'MP' => 'Pacific/Saipan',
	);

	/**
	 * States that span two zones: split_zone() places a listing by its
	 * latitude/longitude.
	 */
	const SPLIT_STATES = array(
		'FL' => true,
		'TN' => true,
		'KY' => true,
		'IN' => true,
		'MI' => true,
		'ND' => true,
		'SD' => true,
		'NE' => true,
		'KS' => true,
		'TX' => true,
		'ID' => true,
		'OR' => true,
		'AK' => true,
	);

	/**
	 * Full state names (as slugs) → state codes.
	 */
	const US_STATE_NAMES = array(
		'alabama'                      => 'AL',
		'alaska'                       => 'AK',
		'arizona'                      => 'AZ',
		'arkansas'                     => 'AR',
		'california'                   => 'CA',
		'colorado'                     => 'CO',
		'connecticut'                  => 'CT',
		'delaware'                     => 'DE',
		'district-of-columbia'         => 'DC',
		'washington-dc'                => 'DC',
		'washington-d-c'               => 'DC',
		'd-c'                          => 'DC',
		'florida'                      => 'FL',
		'georgia'                      => 'GA',
		'hawaii'                       => 'HI',
		'idaho'                        => 'ID',
		'illinois'                     => 'IL',
		'indiana'                      => 'IN',
		'iowa'                         => 'IA',
		'kansas'                       => 'KS',
		'kentucky'                     => 'KY',
		'louisiana'                    => 'LA',
		'maine'                        => 'ME',
		'maryland'                     => 'MD',
		'massachusetts'                => 'MA',
		'michigan'                     => 'MI',
		'minnesota'                    => 'MN',
		'mississippi'                  => 'MS',
		'missouri'                     => 'MO',
		'montana'                      => 'MT',
		'nebraska'                     => 'NE',
		'nevada'                       => 'NV',
		'new-hampshire'                => 'NH',
		'new-jersey'                   => 'NJ',
		'new-mexico'                   => 'NM',
		'new-york'                     => 'NY',
		'north-carolina'               => 'NC',
		'north-dakota'                 => 'ND',
		'ohio'                         => 'OH',
		'oklahoma'                     => 'OK',
		'oregon'                       => 'OR',
		'pennsylvania'                 => 'PA',
		'rhode-island'                 => 'RI',
		'south-carolina'               => 'SC',
		'south-dakota'                 => 'SD',
		'tennessee'                    => 'TN',
		'texas'                        => 'TX',
		'utah'                         => 'UT',
		'vermont'                      => 'VT',
		'virginia'                     => 'VA',
		'washington'                   => 'WA',
		'west-virginia'                => 'WV',
		'wisconsin'                    => 'WI',
		'wyoming'                      => 'WY',
		'puerto-rico'                  => 'PR',
		'guam'                         => 'GU',
		'virgin-islands'               => 'VI',
		'us-virgin-islands'            => 'VI',
		'u-s-virgin-islands'           => 'VI',
		'united-states-virgin-islands' => 'VI',
		'american-samoa'               => 'AS',
		'northern-mariana-islands'     => 'MP',
	);

	/**
	 * Country values (as slugs) that mean the United States.
	 */
	const US_NAMES = array(
		'us'                           => true,
		'usa'                          => true,
		'u-s'                          => true,
		'u-s-a'                        => true,
		'america'                      => true,
		'united-states'                => true,
		'united-states-of-america'     => true,
		'the-united-states'            => true,
		'the-united-states-of-america' => true,
	);

	/**
	 * A few country names (as slugs) → ISO 3166-1 alpha-2, for names
	 * TURNKEYDIR_Utils::get_country_iso_from_slug() doesn't know.
	 */
	const COUNTRY_NAMES = array(
		'u-k'                  => 'GB',
		'united-kingdom'       => 'GB',
		'great-britain'        => 'GB',
		'britain'              => 'GB',
		'england'              => 'GB',
		'scotland'             => 'GB',
		'wales'                => 'GB',
		'northern-ireland'     => 'GB',
		'ireland'              => 'IE',
		'republic-of-ireland'  => 'IE',
		'eire'                 => 'IE',
		'germany'              => 'DE',
		'deutschland'          => 'DE',
		'austria'              => 'AT',
		'osterreich'           => 'AT',
		'oesterreich'          => 'AT',
		'switzerland'          => 'CH',
		'schweiz'              => 'CH',
		'suisse'               => 'CH',
		'france'               => 'FR',
		'italy'                => 'IT',
		'italia'               => 'IT',
		'netherlands'          => 'NL',
		'the-netherlands'      => 'NL',
		'holland'              => 'NL',
		'nederland'            => 'NL',
		'belgium'              => 'BE',
		'belgique'             => 'BE',
		'belgie'               => 'BE',
		'poland'               => 'PL',
		'polska'               => 'PL',
		'czech-republic'       => 'CZ',
		'czechia'              => 'CZ',
		'puerto-rico'          => 'PR',
		'united-arab-emirates' => 'AE',
	);

	/**
	 * Memo for has_column(), per site (multisite switches sites).
	 *
	 * @var array<int,bool>
	 */
	private static $column = array();

	/**
	 * Lowercase identifier → canonical identifier, built once per request.
	 *
	 * @var array<string,string>|null
	 */
	private static $identifiers = null;

	/**
	 * DateTimeZone objects by name (false: not a valid zone).
	 *
	 * @var array<string,DateTimeZone|false>
	 */
	private static $zones = array();

	/**
	 * Raw "country|state" → array( zone, split state code or '' ).
	 *
	 * @var array<string,array>
	 */
	private static $regions = array();

	/**
	 * ISO country code → its single zone, or ''.
	 *
	 * @var array<string,string>
	 */
	private static $countries = array();

	/*
	 * ─── The time_zone column ────────────────────────────────────────────
	 */

	/**
	 * Whether the listings table has the time_zone column. When the flag
	 * is missing (an option cleanup, a partial restore) it is worked out
	 * again once.
	 *
	 * @return bool
	 */
	public static function has_column() {
		$site = self::site_id();
		if ( ! isset( self::$column[ $site ] ) ) {
			$flag = get_option( self::COLUMN_OPTION, null );
			if ( null === $flag ) {
				return self::detect_column( true );
			}
			self::$column[ $site ] = '1' === (string) $flag;
		}
		return self::$column[ $site ];
	}

	/**
	 * Record whether the time_zone column exists (activation, the 3.1
	 * upgrade, and has_column() when the flag is missing).
	 *
	 * A lazy check (front-end request, flag missing) never overwrites a
	 * stored flag with "missing": the 3.1 upgrade may add the column and
	 * store '1' between this request's SHOW COLUMNS and its write, and a
	 * late '0' would then stick until the next upgrade.
	 *
	 * @param bool $lazy True when called because the flag is missing.
	 * @return bool
	 */
	public static function detect_column( $lazy = false ) {
		global $wpdb;
		$table  = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$exists = false;
		// Case-insensitive: with lower_case_table_names=1 (Windows) MySQL
		// returns the name in lowercase even for an uppercase prefix.
		if ( 0 === strcasecmp( (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ), $table ) ) {
			$exists = (bool) $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'time_zone' ) );
		}
		if ( $exists || ! $lazy ) {
			update_option( self::COLUMN_OPTION, $exists ? '1' : '0', true );
		} else {
			add_option( self::COLUMN_OPTION, '0', '', true ); // No-op when the upgrade already stored a flag.
		}
		self::$column[ self::site_id() ] = $exists;
		return $exists;
	}

	/*
	 * ─── Names ───────────────────────────────────────────────────────────
	 */

	/**
	 * A time zone name → its canonical IANA name, or '' when it isn't one.
	 *
	 * Case and spaces don't matter ("america/new york"). Old names are
	 * mapped to current ones (America/Indianapolis → America/Indiana/
	 * Indianapolis, US/Eastern → America/New_York). Only region names
	 * (with a "/") and UTC are accepted: "EST", "+05:00" and "CST6CDT"
	 * are not.
	 *
	 * @param mixed $value Time zone name.
	 * @return string
	 */
	public static function normalize( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$name = trim( (string) $value );
		if ( '' === $name || strlen( $name ) > 64 ) {
			return '';
		}
		$key         = strtolower( str_replace( ' ', '_', $name ) );
		$identifiers = self::identifiers();

		if ( isset( self::ALIASES[ $key ] ) ) {
			$current = strtolower( self::ALIASES[ $key ] );
			if ( isset( $identifiers[ $current ] ) ) {
				return $identifiers[ $current ];
			}
		}
		if ( ! isset( $identifiers[ $key ] ) ) {
			return '';
		}
		$canonical = $identifiers[ $key ];
		if ( 'UTC' !== $canonical && false === strpos( $canonical, '/' ) ) {
			return '';
		}
		return $canonical;
	}

	/**
	 * Lowercase → canonical spelling of every identifier PHP knows,
	 * including the old ones (Outscraper still writes America/Indianapolis).
	 *
	 * @return array<string,string>
	 */
	private static function identifiers() {
		if ( null === self::$identifiers ) {
			self::$identifiers = array();
			$list              = array();
			try {
				$list = timezone_identifiers_list( DateTimeZone::ALL_WITH_BC );
			} catch ( \Exception $e ) {
				$list = array();
			} catch ( \Throwable $e ) {
				$list = array();
			}
			if ( ! is_array( $list ) || ! $list ) {
				$list = timezone_identifiers_list();
			}
			foreach ( (array) $list as $identifier ) {
				self::$identifiers[ strtolower( $identifier ) ] = $identifier;
			}
		}
		return self::$identifiers;
	}

	/**
	 * A DateTimeZone for a zone name, cached; '' or an invalid name gives
	 * the site's time zone.
	 *
	 * @param string|DateTimeZone $name Zone name ('' = the site's).
	 * @return DateTimeZone
	 */
	public static function zone( $name = '' ) {
		if ( $name instanceof DateTimeZone ) {
			return $name;
		}
		$name = is_scalar( $name ) ? trim( (string) $name ) : '';
		if ( '' !== $name ) {
			if ( ! array_key_exists( $name, self::$zones ) ) {
				if ( count( self::$zones ) >= self::MEMO_MAX ) {
					self::$zones = array();
				}
				self::$zones[ $name ] = self::make_zone( $name );
			}
			if ( self::$zones[ $name ] ) {
				return self::$zones[ $name ];
			}
		}
		return self::site_zone();
	}

	/**
	 * The site's time zone (Settings → General), cached by its name.
	 *
	 * @return DateTimeZone
	 */
	private static function site_zone() {
		$name = function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : 'UTC';
		$key  = "\0site:" . $name;
		if ( ! isset( self::$zones[ $key ] ) ) {
			$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : self::make_zone( $name );
			if ( ! $zone instanceof DateTimeZone ) {
				$zone = new DateTimeZone( 'UTC' );
			}
			self::$zones[ $key ] = $zone;
		}
		return self::$zones[ $key ];
	}

	/**
	 * new DateTimeZone() that never throws.
	 *
	 * @param string $name Zone name.
	 * @return DateTimeZone|false
	 */
	private static function make_zone( $name ) {
		$zone = false;
		try {
			$zone = new DateTimeZone( $name );
		} catch ( \Exception $e ) {
			$zone = false;
		} catch ( \Throwable $e ) {
			$zone = false;
		}
		return $zone;
	}

	/*
	 * ─── A listing's zone ────────────────────────────────────────────────
	 */

	/**
	 * The IANA time zone of a listing, or '' for "use the site's time zone".
	 *
	 * @param object|array $row Listing row: time_zone, country, state,
	 *                          latitude, longitude (any may be missing).
	 * @return string
	 */
	public static function for_listing( $row ) {
		$stored = self::field( $row, 'time_zone' );
		if ( '' !== $stored ) {
			$zone = self::normalize( $stored );
			if ( '' !== $zone ) {
				return $zone;
			}
		}

		$country = self::field( $row, 'country' );
		if ( '' === $country ) {
			return '';
		}
		$state = self::field( $row, 'state' );
		$key   = $country . '|' . $state;
		if ( ! isset( self::$regions[ $key ] ) ) {
			if ( count( self::$regions ) >= self::MEMO_MAX ) {
				self::$regions = array();
			}
			self::$regions[ $key ] = self::region( $country, $state );
		}
		list( $zone, $split ) = self::$regions[ $key ];

		if ( '' !== $split ) {
			$lat = self::field( $row, 'latitude' );
			$lon = self::field( $row, 'longitude' );
			if ( is_numeric( $lat ) && is_numeric( $lon ) && 0.0 !== (float) $lat && 0.0 !== (float) $lon ) {
				return self::split_zone( $split, (float) $lat, (float) $lon, $zone );
			}
		}
		return $zone;
	}

	/**
	 * Country and state → array( zone or '', state code when the state
	 * spans two zones, else '' ).
	 *
	 * @param string $country Country as stored.
	 * @param string $state   State as stored.
	 * @return array
	 */
	private static function region( $country, $state ) {
		$country = self::slug( $country );
		if ( '' === $country ) {
			return array( '', '' );
		}
		if ( isset( self::US_NAMES[ $country ] ) ) {
			$code = self::us_state_code( $state );
			if ( '' === $code ) {
				return array( '', '' );
			}
			return array( self::US_STATES[ $code ], isset( self::SPLIT_STATES[ $code ] ) ? $code : '' );
		}
		return array( self::country_zone( $country ), '' );
	}

	/**
	 * A US state as stored ("TX", "Texas", "new-york", "Washington, D.C.")
	 * → its 2-letter code, or ''.
	 *
	 * @param string $state State.
	 * @return string
	 */
	private static function us_state_code( $state ) {
		$slug = self::slug( $state );
		if ( '' === $slug ) {
			return '';
		}
		if ( 2 === strlen( $slug ) ) {
			$code = strtoupper( $slug );
			return isset( self::US_STATES[ $code ] ) ? $code : '';
		}
		return isset( self::US_STATE_NAMES[ $slug ] ) ? self::US_STATE_NAMES[ $slug ] : '';
	}

	/**
	 * The zone of a listing in a state that spans two zones, from its
	 * latitude/longitude (cut-offs fitted on 24,542 Outscraper rows).
	 *
	 * @param string $code    State code.
	 * @param float  $lat     Latitude.
	 * @param float  $lon     Longitude.
	 * @param string $default The state's main zone.
	 * @return string
	 */
	private static function split_zone( $code, $lat, $lon, $default ) {
		switch ( $code ) {
			case 'FL':
				return ( $lon < -85.0 && ! ( $lat < 29.92 && $lon > -85.39 ) ) ? 'America/Chicago' : 'America/New_York';
			case 'TN':
				return ( $lon > -84.97 || ( $lat < 35.3 && $lon > -85.47 ) ) ? 'America/New_York' : 'America/Chicago';
			case 'KY':
				return $lon < -85.9 ? 'America/Chicago' : 'America/New_York';
			case 'IN':
				return ( ( $lat > 40.85 && $lon < -86.55 ) || ( $lat < 38.45 && $lon < -86.6 && ! ( $lat > 38.2 && $lon > -87.1 ) ) ) ? 'America/Chicago' : 'America/Indiana/Indianapolis';
			case 'MI':
				return ( ( $lon < -87.36 && $lat > 45.0 && $lat < 46.15 ) || ( $lon < -89.45 && $lat < 46.7 ) ) ? 'America/Menominee' : 'America/Detroit';
			case 'ND':
				return ( $lon < -101.3 && $lat < 47.4 ) ? 'America/Denver' : 'America/Chicago';
			case 'SD':
				return $lon < -100.4 ? 'America/Denver' : 'America/Chicago';
			case 'NE':
				return $lon < -101.4 ? 'America/Denver' : 'America/Chicago';
			case 'KS':
				return $lon < -101.45 ? 'America/Denver' : 'America/Chicago';
			case 'TX':
				return $lon < -104.9 ? 'America/Denver' : 'America/Chicago';
			case 'ID':
				return $lat > 45.5 ? 'America/Los_Angeles' : 'America/Boise';
			case 'OR':
				return ( $lon > -117.6 && $lat < 44.5 ) ? 'America/Boise' : 'America/Los_Angeles';
			case 'AK':
				return $lon < -169.5 ? 'America/Adak' : 'America/Anchorage';
		}
		return $default;
	}

	/**
	 * The zone of a country whose zones all keep the same offset in January
	 * and July (Germany yes; Spain and the US no), or ''.
	 *
	 * @param string $slug Country as a slug.
	 * @return string
	 */
	private static function country_zone( $slug ) {
		$iso = '';
		if ( 2 === strlen( $slug ) ) {
			$iso = strtoupper( $slug );
		} elseif ( isset( self::COUNTRY_NAMES[ $slug ] ) ) {
			$iso = self::COUNTRY_NAMES[ $slug ];
		} elseif ( class_exists( 'TURNKEYDIR_Utils' ) && method_exists( 'TURNKEYDIR_Utils', 'get_country_iso_from_slug' ) ) {
			$guess = strtoupper( (string) TURNKEYDIR_Utils::get_country_iso_from_slug( $slug ) );
			if ( 2 === strlen( $guess ) ) {
				$iso = $guess;
			}
		}
		if ( 'UK' === $iso ) {
			$iso = 'GB';
		}
		if ( ! preg_match( '/^[A-Z]{2}$/', $iso ) ) {
			return '';
		}
		if ( ! isset( self::$countries[ $iso ] ) ) {
			self::$countries[ $iso ] = self::single_zone( $iso );
		}
		return self::$countries[ $iso ];
	}

	/**
	 * The first zone of a country when every zone it has keeps the same
	 * offsets, else ''.
	 *
	 * @param string $iso ISO 3166-1 alpha-2 code (checked by the caller).
	 * @return string
	 */
	private static function single_zone( $iso ) {
		$ids = array();
		try {
			$ids = DateTimeZone::listIdentifiers( DateTimeZone::PER_COUNTRY, $iso );
		} catch ( \Exception $e ) {
			$ids = array();
		} catch ( \Throwable $e ) {
			$ids = array();
		}
		if ( ! is_array( $ids ) || ! $ids ) {
			return '';
		}

		$utc  = new DateTimeZone( 'UTC' );
		$year = (int) gmdate( 'Y' );
		$jan  = new DateTimeImmutable( $year . '-01-15 12:00:00', $utc );
		$jul  = new DateTimeImmutable( $year . '-07-15 12:00:00', $utc );
		$base = null;
		foreach ( $ids as $id ) {
			$zone = self::make_zone( (string) $id );
			if ( ! $zone ) {
				return '';
			}
			$offsets = array( $zone->getOffset( $jan ), $zone->getOffset( $jul ) );
			if ( null === $base ) {
				$base = $offsets;
			} elseif ( $offsets !== $base ) {
				return '';
			}
		}
		return (string) $ids[0];
	}

	/*
	 * ─── Helpers ─────────────────────────────────────────────────────────
	 */

	/**
	 * One field of a row (object or array) as a trimmed string.
	 *
	 * @param object|array $row Row.
	 * @param string       $key Field.
	 * @return string
	 */
	private static function field( $row, $key ) {
		$value = null;
		if ( is_object( $row ) ) {
			$value = isset( $row->$key ) ? $row->$key : null;
		} elseif ( is_array( $row ) ) {
			$value = isset( $row[ $key ] ) ? $row[ $key ] : null;
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Lowercase letters joined by "-" ("U.S.A." → "u-s-a", "New York" →
	 * "new-york", "TX 75001" → "tx").
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function slug( $text ) {
		$text = (string) $text;
		if ( function_exists( 'remove_accents' ) ) {
			$text = remove_accents( $text );
		}
		return trim( (string) preg_replace( '/[^a-z]+/', '-', strtolower( $text ) ), '-' );
	}

	/**
	 * @return int
	 */
	private static function site_id() {
		return function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
	}
}
