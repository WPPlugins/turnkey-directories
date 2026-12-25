<?php
/**
 * Reads the stored address of a listing.
 *
 * Most imported listings store the whole address in the `address` column
 * ("315 Carrick Ave, Pittsburgh, PA 15210"), others only the street. The
 * city, state, postcode and country also have their own columns. This class
 * finds out which of them the stored address already ends with, so a page
 * adds only what is missing and structured data gets only the street.
 * Stored addresses are never changed.
 *
 * Templates use turnkeydir_full_address() and turnkeydir_street_address().
 *
 * @package TurnKey_Directories
 * @since   3.1.13
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Splits a stored address into the street and what follows it.
 */
class TURNKEYDIR_Address {

	/**
	 * Short names of Canadian and Australian states (US states:
	 * TURNKEYDIR_Timezone::US_STATE_NAMES).
	 */
	const STATE_CODES = array(
		'CA' => array(
			'ab' => 'alberta',
			'bc' => 'british columbia',
			'mb' => 'manitoba',
			'nb' => 'new brunswick',
			'nl' => 'newfoundland and labrador',
			'ns' => 'nova scotia',
			'nt' => 'northwest territories',
			'nu' => 'nunavut',
			'on' => 'ontario',
			'pe' => 'prince edward island',
			'qc' => 'quebec',
			'sk' => 'saskatchewan',
			'yt' => 'yukon',
		),
		'AU' => array(
			'act' => 'australian capital territory',
			'nsw' => 'new south wales',
			'nt'  => 'northern territory',
			'qld' => 'queensland',
			'sa'  => 'south australia',
			'tas' => 'tasmania',
			'vic' => 'victoria',
			'wa'  => 'western australia',
		),
	);

	/**
	 * Other names a country has in addresses.
	 */
	const COUNTRY_NAMES = array(
		'US' => array( 'us', 'usa', 'united states', 'united states of america' ),
		'GB' => array( 'uk', 'gb', 'united kingdom', 'great britain', 'england', 'scotland', 'wales', 'northern ireland' ),
		'DE' => array( 'deutschland' ),
		'AT' => array( 'osterreich', 'oesterreich' ),
		'CH' => array( 'schweiz', 'suisse', 'svizzera' ),
		'ES' => array( 'espana' ),
		'IT' => array( 'italia' ),
		'NL' => array( 'nederland', 'the netherlands' ),
		'BE' => array( 'belgie', 'belgique' ),
		'BR' => array( 'brasil' ),
	);

	/**
	 * Words written in different ways in the same place name.
	 */
	const SAME_WORDS = array(
		'st'  => 'saint',
		'ste' => 'sainte',
		'ft'  => 'fort',
		'mt'  => 'mount',
	);

	/**
	 * How a postcode looks (punctuation already replaced by spaces). Dutch
	 * ones ("1012 ab") are left out: Australia writes "6000 WA".
	 */
	const POSTCODE = '/^(?:(?:a|b|ch|d|f|i|l) )?(?:\d{4,7}|\d{5} \d{3,4}|\d{4} \d{3}|\d{3} \d{2}|\d{3} \d{4}|\d{2} \d{3}|[a-z]\d[a-z] ?\d[a-z]\d|[a-z]{1,2}\d[a-z\d]? ?\d[a-z]{2}|[a-z]\d[\da-z] ?[a-z\d]{4})$/';

	/**
	 * A second address line, not a town: "Suite B", "2nd Floor".
	 */
	const NOT_A_TOWN = '/\d|^#|\b(?:suite|ste|unit|floor|fl|building|bldg|apt|apartment|room|rm|level|shop|office|lot|box)\b/i';

	/**
	 * The street part of a listing's address: without the city, state,
	 * postcode and country it ends with.
	 *
	 * @param object|array $listing Listing row.
	 * @return string
	 */
	public static function street( $listing ) {
		$split = self::split( self::values( $listing ) );
		return $split['street'];
	}

	/**
	 * The whole address: as stored, plus the wanted parts it doesn't have yet.
	 *
	 * @param object|array $listing Listing row.
	 * @param string[]     $wanted  Parts to show: city, state, postal_code, country.
	 * @return string
	 */
	public static function full( $listing, $wanted ) {
		$values = self::values( $listing );
		$split  = self::split( $values );
		$out    = $split['pieces'];

		$missing = array();
		foreach ( array( 'city', 'state', 'postal_code', 'country' ) as $part ) {
			if ( in_array( $part, $wanted, true ) && '' !== $values[ $part ] && empty( $split['found'][ $part ] ) ) {
				$missing[ $part ] = $values[ $part ];
			}
		}
		// "12 Hill Rd, Ross Township, PA 15237" listed under Pittsburgh: the
		// address is complete and names its own town.
		if ( isset( $missing['city'] ) && $split['at'] > 1 && isset( $split['found']['state'], $split['found']['postal_code'] ) && ! preg_match( self::NOT_A_TOWN, $out[ $split['at'] - 1 ] ) ) {
			unset( $missing['city'] );
		}
		// "Hauptstr. 5, 10115 Berlin" in Berlin, Berlin: not a second time.
		if ( isset( $missing['state'], $split['found']['city'] ) && self::words( $values['state'] ) === self::words( $values['city'] ) ) {
			unset( $missing['state'] );
		}
		if ( ! $missing ) {
			return $values['address'];
		}
		if ( ! $split['found'] ) {
			return implode( ', ', array_filter( array_merge( array( $values['address'] ), array_values( $missing ) ), 'strlen' ) );
		}

		// A missing city goes right after the street, a missing state before
		// the postcode, a missing postcode before the country, a missing
		// country to the end. Counted from the end, where nothing moves.
		$last = $split['country_last'] ? 1 : 0;
		if ( isset( $missing['city'] ) ) {
			array_splice( $out, $split['at'], 0, array( $missing['city'] ) );
		}
		if ( isset( $missing['state'] ) ) {
			array_splice( $out, count( $out ) - $last - ( $split['postcode_last'] ? 1 : 0 ), 0, array( $missing['state'] ) );
		}
		if ( isset( $missing['postal_code'] ) ) {
			array_splice( $out, count( $out ) - $last, 0, array( $missing['postal_code'] ) );
		}
		if ( isset( $missing['country'] ) ) {
			$out[] = $missing['country'];
		}
		return implode( ', ', $out );
	}

	/**
	 * The address columns of a listing row.
	 *
	 * @param object|array $listing Listing row.
	 * @return array<string,string>
	 */
	private static function values( $listing ) {
		$values = array(
			'address'     => turnkeydir_get_field( $listing, 'address', turnkeydir_get_field( $listing, 'street', '' ) ),
			'city'        => turnkeydir_get_field( $listing, 'city' ),
			'state'       => turnkeydir_get_field( $listing, 'state' ),
			'postal_code' => turnkeydir_get_field( $listing, 'postal_code', turnkeydir_get_field( $listing, 'zipcode', '' ) ),
			'country'     => turnkeydir_get_field( $listing, 'country' ),
		);
		foreach ( $values as $key => $value ) {
			$values[ $key ] = is_scalar( $value ) ? trim( (string) $value ) : '';
		}
		return $values;
	}

	/**
	 * Take the known parts off the end of an address, piece by piece
	 * (pieces are what is between commas). Whole pieces only: in
	 * "12 Houston St" nothing is the city Houston.
	 *
	 * @param array<string,string> $values Address columns, see values().
	 * @return array street (string), pieces (string[]) the stored address,
	 *               at (int) first piece after the street, found (true by
	 *               part), country_last (bool) the last piece is the country,
	 *               postcode_last (bool) the last piece before it is the postcode.
	 */
	private static function split( $values ) {
		$pieces = array_values( array_filter( (array) preg_split( '/\s*[,\r\n]+\s*/', $values['address'] ), 'strlen' ) );
		$out    = array(
			'street'        => $values['address'],
			'pieces'        => $pieces,
			'at'            => count( $pieces ),
			'found'         => array(),
			'country_last'  => false,
			'postcode_last' => false,
		);
		$known  = self::known( $values );
		$texts  = array(); // Part => the words that were recognised as it.
		$guess  = -1;      // Piece that only looks like a postcode.

		for ( $i = count( $pieces ) - 1; $i >= 0; $i-- ) {
			$parts = self::match( self::words( $pieces[ $i ] ), $known, $texts, 0 === $i );
			if ( null === $parts ) {
				break;
			}
			$texts    += $parts;
			$out['at'] = $i;
			$guess     = array( 'postal_code' ) === array_keys( $parts ) && ! in_array( str_replace( ' ', '', $parts['postal_code'] ), $known['postal_code'], true ) ? $i : -1;
			if ( count( $pieces ) - 1 === $i && array( 'country' ) === array_keys( $parts ) ) {
				$out['country_last'] = true;
			} elseif ( count( $pieces ) - ( $out['country_last'] ? 2 : 1 ) === $i && array( 'postal_code' ) === array_keys( $parts ) ) {
				$out['postcode_last'] = true;
			}
		}
		// "Hauptstr., 1205" - a number right after the street is not a
		// postcode unless the listing says so.
		if ( $guess === $out['at'] && $guess >= 0 ) {
			++$out['at'];
			unset( $texts['postal_code'] );
			$out['postcode_last'] = false;
		}
		$street = array_slice( $pieces, 0, $out['at'] );

		// No comma before the city: "315 Carrick Ave Pittsburgh, PA 15210".
		if ( $street && ! isset( $texts['city'] ) ) {
			$last = count( $street ) - 1;
			$raw  = preg_split( '/\s+/', $street[ $last ] );
			for ( $k = 1, $n = count( $raw ); $k < $n; $k++ ) {
				if ( ! preg_match( '/[^\W\d_]{2}/u', implode( ' ', array_slice( $raw, 0, $k ) ) ) ) {
					continue; // "1010 Houston" is a street.
				}
				$parts = self::match( self::words( implode( ' ', array_slice( $raw, $k ) ) ), $known, $texts, true );
				if ( null !== $parts && isset( $parts['city'] ) && ( isset( $texts['state'] ) || isset( $texts['postal_code'] ) || count( $parts ) > 1 ) ) {
					$texts          += $parts;
					$street[ $last ] = implode( ' ', array_slice( $raw, 0, $k ) );
					break;
				}
			}
		}

		// "12 Broadway, New York" in New York, New York: that is the city.
		// "10 High St, London, England" with England as the state: the state.
		foreach ( array( 'country' => 'state', 'state' => 'city' ) as $part => $other ) {
			if ( isset( $texts[ $part ] ) && ! isset( $texts[ $other ] ) && in_array( $texts[ $part ], $known[ $other ], true ) ) {
				$texts[ $other ] = $texts[ $part ];
				unset( $texts[ $part ] );
				$out['country_last'] = $out['country_last'] && 'country' !== $part;
			}
		}

		if ( $texts ) {
			$out['street'] = implode( ', ', $street );
			$out['found']  = array_fill_keys( array_keys( $texts ), true );
		}
		return $out;
	}

	/**
	 * Read words as nothing but known parts, from the end to the start.
	 *
	 * @param string[]                $words  Words, see words().
	 * @param array<string,string[]>  $known  Names of each part, see known().
	 * @param array<string,string>    $used   Parts found further right.
	 * @param bool                    $strict Don't take a number at the start for
	 *                                        a postcode only because it looks like one.
	 * @return array<string,string>|null Part => its words; null when something else is in between.
	 */
	private static function match( $words, $known, $used, $strict ) {
		if ( ! $words ) {
			return null;
		}
		$count = count( $words );
		foreach ( array( 'country', 'postal_code', 'state', 'city' ) as $part ) {
			if ( isset( $used[ $part ] ) ) {
				continue;
			}
			for ( $n = min( 6, $count ); $n > 0; $n-- ) {
				$text = implode( ' ', array_slice( $words, -$n ) );
				if ( 'postal_code' === $part ) {
					$is_it = in_array( str_replace( ' ', '', $text ), $known[ $part ], true ) || ( ! ( $strict && $n === $count ) && 1 === preg_match( self::POSTCODE, $text ) );
				} else {
					$is_it = in_array( $text, $known[ $part ], true );
				}
				if ( ! $is_it ) {
					continue;
				}
				$found = array( $part => $text );
				if ( $n === $count ) {
					return $found;
				}
				$rest = self::match( array_slice( $words, 0, $count - $n ), $known, $used + $found, $strict );
				if ( null !== $rest ) {
					return $rest + $found;
				}
			}
		}
		return null;
	}

	/**
	 * The names each part of this listing can have in an address.
	 *
	 * @param array<string,string> $values Address columns.
	 * @return array<string,string[]>
	 */
	private static function known( $values ) {
		$city     = implode( ' ', self::words( $values['city'] ) );
		$state    = implode( ' ', self::words( $values['state'] ) );
		$postcode = implode( '', self::words( $values['postal_code'] ) );
		$country  = implode( ' ', self::words( $values['country'] ) );
		$iso      = '' === $country ? '' : TURNKEYDIR_Utils::get_country_iso_from_slug( str_replace( ' ', '-', $country ) );
		$iso      = in_array( $country, self::COUNTRY_NAMES['US'], true ) ? 'US' : ( in_array( $country, self::COUNTRY_NAMES['GB'], true ) ? 'GB' : $iso );

		$countries = array( $country );
		if ( '' !== $iso ) {
			$countries[] = strtolower( $iso );
			$countries[] = implode( ' ', self::words( TURNKEYDIR_Utils::get_country_name_from_slug( $iso ) ) );
		}
		$names     = '' === $iso ? 'US' : $iso;
		$countries = array_merge( $countries, isset( self::COUNTRY_NAMES[ $names ] ) ? self::COUNTRY_NAMES[ $names ] : array() );

		return array(
			'city'        => array_filter( array( $city ), 'strlen' ),
			'state'       => '' === $state ? array() : self::state_names( $state, $iso ),
			'postal_code' => array_filter( array( $postcode ), 'strlen' ),
			'country'     => array_values( array_unique( array_filter( $countries, 'strlen' ) ) ),
		);
	}

	/**
	 * Long and short name of a state ("texas", "tx").
	 *
	 * @param string $state State, as from words().
	 * @param string $iso   Country code, '' when unknown.
	 * @return string[]
	 */
	private static function state_names( $state, $iso ) {
		$names = array( $state );
		if ( '' === $iso || 'US' === $iso ) {
			static $codes = array();
			if ( ! $codes ) {
				foreach ( TURNKEYDIR_Timezone::US_STATE_NAMES as $slug => $code ) {
					$codes[ implode( ' ', self::words( $slug ) ) ] = implode( ' ', self::words( $code ) );
				}
			}
			$code = isset( $codes[ $state ] ) ? $codes[ $state ] : $state;
			if ( in_array( $code, $codes, true ) ) {
				$names = array_merge( $names, array( $code ), array_keys( $codes, $code, true ) );
			}
		}
		foreach ( self::STATE_CODES as $country => $states ) {
			if ( '' !== $iso && $country !== $iso ) {
				continue;
			}
			$code = isset( $states[ $state ] ) ? $state : array_search( $state, $states, true );
			if ( false !== $code ) {
				$names[] = (string) $code;
				$names[] = $states[ $code ];
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Words of a text for comparing: lower case, without accents and
	 * punctuation, "St." and "Saint" the same.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function words( $text ) {
		$text = remove_accents( (string) $text );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = str_replace( array( '.', "'", '’', '`' ), '', $text );
		$text = trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text ) );
		if ( '' === $text ) {
			return array();
		}
		$words = explode( ' ', $text );
		foreach ( $words as $i => $word ) {
			if ( isset( self::SAME_WORDS[ $word ] ) ) {
				$words[ $i ] = self::SAME_WORDS[ $word ];
			}
		}
		return $words;
	}
}
