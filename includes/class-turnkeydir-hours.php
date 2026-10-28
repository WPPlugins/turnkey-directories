<?php
/**
 * Opening-hours parsing and "open now" checks.
 *
 * One implementation for every template, the "Open now" search filter and
 * the listing page. It replaces four separate parsers that disagreed with
 * each other: some used UTC instead of the site's timezone, some ignored the
 * JSON format imports store, and none handled overnight hours
 * ("6 PM - 2 AM"), hours past midnight ("… - 12 AM") or ranges written
 * without AM/PM ("8-6").
 *
 * Supported input (the `working_hours` column):
 *  - JSON: {"Monday":"8AM-5PM", …}, {"Monday":["9AM-12PM","1PM-5PM"]},
 *          {"Monday":{"open":"09:00","close":"17:00"}}
 *  - Text: "Monday: 9:00 AM - 6:00 PM" lines, "Mon-Fri: 8AM-6PM",
 *          "Mon, Wed: 9-5", "Sunday: Closed", "Open 24 hours".
 *
 * @package TurnKey_Directories
 * @since   3.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TURNKEYDIR_Hours {

	/**
	 * Day tokens → ISO day number (1 = Monday).
	 */
	const DAYS = array(
		'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7,
	);

	/**
	 * Parse hours into day => spec, where spec is 'closed', 'open24', or a
	 * list of [open_minutes, close_minutes] (close may be ≤ open for ranges
	 * that end after midnight). Days not mentioned are absent (unknown).
	 *
	 * @param string $raw Stored working hours.
	 * @return array<int, string|array>
	 */
	public static function parse( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw || '0' === $raw ) {
			return array();
		}

		$entries = array(); // list of [day tokens string, hours value]

		$json = json_decode( $raw, true );
		if ( ! is_array( $json ) ) {
			// Imports sometimes store JSON with escaped quotes.
			$json = json_decode( stripslashes( $raw ), true );
		}
		if ( ! is_array( $json ) && '{' === $raw[0] ) {
			// JSON-ish text with broken quoting: {Monday:"9AM-5PM", …}.
			$json = array();
			if ( preg_match_all( '/"?([A-Za-z]+)\\\\?"?\s*:\s*\\\\?"?([^",}\\\\]+)/', $raw, $pairs, PREG_SET_ORDER ) ) {
				foreach ( $pairs as $pair ) {
					$json[ $pair[1] ] = trim( $pair[2] );
				}
			}
		}

		if ( is_array( $json ) ) {
			foreach ( $json as $day => $value ) {
				$entries[] = array( (string) $day, $value );
			}
		} else {
			// "Day(s): hours" entries, one per line or several on one line
			// ("Monday: 9 AM - 5 PM Tuesday: …", "… | Tuesday: …"). The
			// colon may be missing when hours follow directly ("Mon 9-5").
			$day_word = '(?:(?:mon|tue|wed|thu|fri|sat|sun)[a-z]*\.?|daily|every\s*day|weekdays?|weekends?)';
			$day_list = $day_word . '(?:\s*(?:-|–|to|,|&|and|\/)\s*' . $day_word . ')*';
			if ( preg_match_all( '/\b(' . $day_list . ')(?:\s*[:\-–]|\s+(?=\d|closed|open))/iu', $raw, $m, PREG_OFFSET_CAPTURE ) ) {
				$count = count( $m[0] );
				for ( $i = 0; $i < $count; $i++ ) {
					$start     = $m[0][ $i ][1] + strlen( $m[0][ $i ][0] );
					$end       = $i + 1 < $count ? $m[0][ $i + 1 ][1] : strlen( $raw );
					$entries[] = array( $m[1][ $i ][0], trim( substr( $raw, $start, $end - $start ), " \t\r\n,;|" ) );
				}
			} elseif ( preg_match( '/open\s*24|24\s*hours|24\/7/i', $raw ) ) {
				// "Open 24 hours" with no day names applies to every day.
				$entries[] = array( 'daily', $raw );
			}
		}

		$week = array();
		foreach ( $entries as $entry ) {
			$days = self::parse_days( $entry[0] );
			if ( empty( $days ) ) {
				continue;
			}
			$spec = self::parse_value( $entry[1] );
			if ( null === $spec ) {
				continue;
			}
			foreach ( $days as $day ) {
				$week[ $day ] = $spec;
			}
		}

		ksort( $week );
		return $week;
	}

	/**
	 * Open/closed status right now (site timezone).
	 *
	 * @param string   $raw       Stored working hours.
	 * @param int|null $timestamp Unix time (defaults to now).
	 * @return array{is_open: bool|null, today: string, opens_at: string, closes_at: string}
	 */
	public static function status( $raw, $timestamp = null ) {
		$unknown = array( 'is_open' => null, 'today' => '', 'opens_at' => '', 'closes_at' => '' );
		$week    = self::parse( $raw );
		if ( empty( $week ) ) {
			return $unknown;
		}

		$now       = self::local_time( $timestamp );
		$day       = (int) $now->format( 'N' );
		$minutes   = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
		$yesterday = 1 === $day ? 7 : $day - 1;

		// Still inside yesterday's range that runs past midnight?
		if ( isset( $week[ $yesterday ] ) && is_array( $week[ $yesterday ] ) ) {
			foreach ( $week[ $yesterday ] as $range ) {
				if ( $range[1] <= $range[0] && $minutes < $range[1] ) {
					return array(
						'is_open'   => true,
						'today'     => isset( $week[ $day ] ) ? self::describe( $week[ $day ] ) : '',
						'opens_at'  => self::format_minutes( $range[0] ),
						'closes_at' => self::format_minutes( $range[1] ),
					);
				}
			}
		}

		if ( ! isset( $week[ $day ] ) ) {
			return $unknown;
		}

		$spec = $week[ $day ];
		if ( 'open24' === $spec ) {
			return array( 'is_open' => true, 'today' => self::describe( $spec ), 'opens_at' => '', 'closes_at' => '' );
		}
		if ( 'closed' === $spec ) {
			return array( 'is_open' => false, 'today' => self::describe( $spec ), 'opens_at' => '', 'closes_at' => '' );
		}

		$next_open = null;
		foreach ( $spec as $range ) {
			list( $open, $close ) = $range;
			$overnight = $close <= $open;
			if ( $minutes >= $open && ( $overnight || $minutes < $close ) ) {
				return array(
					'is_open'   => true,
					'today'     => self::describe( $spec ),
					'opens_at'  => self::format_minutes( $open ),
					'closes_at' => self::format_minutes( $close ),
				);
			}
			if ( $open > $minutes && ( null === $next_open || $open < $next_open[0] ) ) {
				$next_open = $range;
			}
		}

		$first = $next_open ? $next_open : $spec[0];
		return array(
			'is_open'   => false,
			'today'     => self::describe( $spec ),
			'opens_at'  => self::format_minutes( $first[0] ),
			'closes_at' => self::format_minutes( $first[1] ),
		);
	}

	/**
	 * Whether the business is open right now (unknown hours → false).
	 *
	 * @param string   $raw       Stored working hours.
	 * @param int|null $timestamp Unix time (defaults to now).
	 * @return bool
	 */
	public static function is_open_now( $raw, $timestamp = null ) {
		$status = self::status( $raw, $timestamp );
		return true === $status['is_open'];
	}

	/**
	 * Human text for a day's spec ("9:00 AM - 5:00 PM", "Closed", …).
	 *
	 * @param string|array $spec Day spec.
	 * @return string
	 */
	public static function describe( $spec ) {
		if ( 'open24' === $spec ) {
			return __( 'Open 24 hours', 'turnkey-directories' );
		}
		if ( 'closed' === $spec || empty( $spec ) ) {
			return __( 'Closed', 'turnkey-directories' );
		}
		$parts = array();
		foreach ( $spec as $range ) {
			$parts[] = self::format_minutes( $range[0] ) . ' - ' . self::format_minutes( $range[1] );
		}
		return implode( ', ', $parts );
	}

	/**
	 * "13:30" style minutes → site time format ("1:30 PM").
	 *
	 * @param int $minutes Minutes after midnight.
	 * @return string
	 */
	public static function format_minutes( $minutes ) {
		$minutes = ( (int) $minutes ) % 1440;
		$hour    = intdiv( $minutes, 60 );
		$minute  = $minutes % 60;
		$period  = $hour >= 12 ? 'PM' : 'AM';
		$hour12  = $hour % 12;
		if ( 0 === $hour12 ) {
			$hour12 = 12;
		}
		return sprintf( '%d:%02d %s', $hour12, $minute, $period );
	}

	/**
	 * Day tokens ("Monday", "Mon-Fri", "Mon, Wed", "Weekdays") → day numbers.
	 *
	 * @param string $text Day text.
	 * @return int[]
	 */
	private static function parse_days( $text ) {
		$text = strtolower( trim( (string) $text ) );
		if ( '' === $text ) {
			return array();
		}
		if ( false !== strpos( $text, 'daily' ) || false !== strpos( $text, 'every day' ) ) {
			return array( 1, 2, 3, 4, 5, 6, 7 );
		}
		if ( false !== strpos( $text, 'weekday' ) ) {
			return array( 1, 2, 3, 4, 5 );
		}
		if ( false !== strpos( $text, 'weekend' ) ) {
			return array( 6, 7 );
		}

		$days = array();
		foreach ( preg_split( '/\s*[,&\/]\s*|\s+and\s+/', $text ) as $part ) {
			$range = preg_split( '/\s*(?:-|–|to)\s*/u', $part );
			$start = self::day_number( $range[0] );
			if ( null === $start ) {
				continue;
			}
			$end = isset( $range[1] ) ? self::day_number( $range[1] ) : $start;
			if ( null === $end ) {
				$end = $start;
			}
			$d = $start;
			for ( $i = 0; $i < 7; $i++ ) {
				$days[] = $d;
				if ( $d === $end ) {
					break;
				}
				$d = 7 === $d ? 1 : $d + 1;
			}
		}
		return array_values( array_unique( $days ) );
	}

	/**
	 * Day word → ISO number.
	 *
	 * @param string $word Day word.
	 * @return int|null
	 */
	private static function day_number( $word ) {
		$word = strtolower( preg_replace( '/[^a-z]/i', '', (string) $word ) );
		$key  = substr( $word, 0, 3 );
		return isset( self::DAYS[ $key ] ) ? self::DAYS[ $key ] : null;
	}

	/**
	 * A day's hours value → 'closed' | 'open24' | list of ranges | null.
	 *
	 * @param mixed $value Value from JSON or text.
	 * @return string|array|null
	 */
	private static function parse_value( $value ) {
		if ( is_array( $value ) ) {
			// {"open":"09:00","close":"17:00"}
			if ( array_key_exists( 'open', $value ) || array_key_exists( 'close', $value ) ) {
				$open  = isset( $value['open'] ) ? trim( (string) $value['open'] ) : '';
				$close = isset( $value['close'] ) ? trim( (string) $value['close'] ) : '';
				if ( '' === $open || '' === $close ) {
					return 'closed';
				}
				return self::parse_value( $open . ' - ' . $close );
			}
			// ["9AM-12PM", "1PM-5PM"]
			$ranges = array();
			foreach ( $value as $item ) {
				$spec = self::parse_value( $item );
				if ( 'open24' === $spec ) {
					return 'open24';
				}
				if ( is_array( $spec ) ) {
					$ranges = array_merge( $ranges, $spec );
				}
			}
			return $ranges ? $ranges : 'closed';
		}

		$text = trim( (string) $value );
		if ( '' === $text ) {
			return null;
		}
		if ( preg_match( '/open\s*24|24\s*hours|24\/7|^24$/i', $text ) ) {
			return 'open24';
		}
		if ( preg_match( '/closed/i', $text ) ) {
			return 'closed';
		}

		$ranges = array();
		$time   = '(\d{1,2}(?::\d{2})?\s*(?:[ap]\.?m\.?)?|noon|midnight)';
		if ( preg_match_all( '/' . $time . '\s*(?:-|–|—|to)\s*' . $time . '/iu', $text, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$range = self::parse_range( $m[1], $m[2] );
				if ( $range ) {
					$ranges[] = $range;
				}
			}
		}
		return $ranges ? $ranges : null;
	}

	/**
	 * One "open - close" pair → [open_minutes, close_minutes].
	 *
	 * AM/PM inference for times written without a period:
	 *  - "9-11 AM" / "7-11 PM": the close's period applies to the open when
	 *    that keeps the range in order; "9-5 PM" → 9 AM - 5 PM.
	 *  - "8-6" / "9 AM - 5": a close without a period that would land before
	 *    the open is read as PM (6 PM, 5 PM) — unless the range is clearly
	 *    overnight ("10 PM - 2" stays 10 PM - 2 AM).
	 *
	 * @param string $open  Open time text.
	 * @param string $close Close time text.
	 * @return array|null
	 */
	private static function parse_range( $open, $close ) {
		$a = self::parse_time( $open );
		$b = self::parse_time( $close );
		if ( ! $a || ! $b ) {
			return null;
		}
		list( $a_min, $a_p ) = $a;
		list( $b_min, $b_p ) = $b;

		$b_explicit = ( 'am' === $b_p || 'pm' === $b_p );

		if ( 'am' === $a_p || 'pm' === $a_p ) {
			$open_min = self::apply_period( $a_min, $a_p );
		} elseif ( null === $a_p && $b_explicit ) {
			$candidate = self::apply_period( $a_min, $b_p );
			$open_min  = ( $candidate <= self::apply_period( $b_min, $b_p ) ) ? $candidate : self::apply_period( $a_min, 'am' );
		} else {
			$open_min = $a_min; // 24-hour clock, or a bare hour read as written
		}

		if ( $b_explicit ) {
			$close_min = self::apply_period( $b_min, $b_p );
		} else {
			$close_min = $b_min;
			if ( null === $b_p && $close_min <= $open_min && $close_min < 720 && $close_min + 720 > $open_min ) {
				$close_min += 720;
			}
		}

		return array( $open_min % 1440, $close_min % 1440 );
	}

	/**
	 * Time text → [minutes as written, period] where period is 'am', 'pm',
	 * '24' (24-hour clock / noon / midnight) or null (bare hour).
	 *
	 * @param string $text Time text.
	 * @return array|null
	 */
	private static function parse_time( $text ) {
		$text = strtolower( trim( (string) $text ) );
		if ( 'noon' === $text ) {
			return array( 720, '24' );
		}
		if ( 'midnight' === $text ) {
			return array( 0, '24' );
		}
		if ( ! preg_match( '/^(\d{1,2})(?::(\d{2}))?\s*([ap])?\.?m?\.?$/', $text, $m ) ) {
			return null;
		}
		$hour   = (int) $m[1];
		$minute = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
		if ( $hour > 24 || $minute > 59 ) {
			return null;
		}
		if ( isset( $m[3] ) && '' !== $m[3] ) {
			return array( ( $hour % 12 ) * 60 + $minute + ( 12 === $hour ? 720 : 0 ), $m[3] . 'm' );
		}
		if ( 24 === $hour ) {
			return array( 0, '24' );
		}
		if ( $hour > 12 || 0 === $hour ) {
			return array( $hour * 60 + $minute, '24' );
		}
		return array( $hour * 60 + $minute, null );
	}

	/**
	 * Apply AM/PM to minutes written on a 12-hour clock.
	 *
	 * @param int    $minutes Minutes as written (12:30 → 750).
	 * @param string $period  'am'|'pm'.
	 * @return int
	 */
	private static function apply_period( $minutes, $period ) {
		$hour   = intdiv( $minutes, 60 ) % 12; // 12 → 0
		$minute = $minutes % 60;
		if ( 'pm' === $period ) {
			$hour += 12;
		}
		return $hour * 60 + $minute;
	}

	/**
	 * DateTime in the site's timezone.
	 *
	 * @param int|null $timestamp Unix time.
	 * @return DateTimeImmutable
	 */
	private static function local_time( $timestamp = null ) {
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		return ( new DateTimeImmutable( '@' . ( null === $timestamp ? time() : (int) $timestamp ) ) )->setTimezone( $tz );
	}
}
