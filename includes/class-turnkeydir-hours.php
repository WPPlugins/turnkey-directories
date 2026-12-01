<?php
/**
 * Opening-hours parsing, "open now" checks and the hours shown on pages.
 *
 * One implementation for every template, the "Open now" search filter, the
 * listing page, the structured data, the admin hours editor and the live
 * Open/Closed badges (public/js/turnkeydir-live-hours.js is a port of
 * status_for_week()). It replaces four separate parsers that disagreed with
 * each other: some used UTC instead of the site's timezone, some ignored the
 * JSON format imports store, and none handled overnight hours
 * ("6 PM - 2 AM"), hours past midnight ("… - 12 AM") or ranges written
 * without AM/PM ("8-6").
 *
 * Supported input (the `working_hours` column):
 *  - JSON: {"Monday":"8AM-5PM", …}, {"Monday":["9AM-12PM","1PM-5PM"]},
 *          {"Sunday":["Closed"]}, {"Saturday":["Open 24 hours"]} (Outscraper),
 *          {"Monday":{"open":"09:00","close":"17:00"}} (admin editor, owner
 *          portal: zero-padded HH:MM on both sides is a 24-hour clock; an
 *          empty open or close means unknown). A holiday key such as
 *          "Thursday (Thanksgiving)" is ignored when "Thursday" is there too.
 *  - Outscraper's working_hours_csv_compatible: "Monday,7:30AM,5:30PM|
 *          Monday,6,8PM|Sunday,Closed|Saturday,12:00 AM,12:00 AM|Friday,"
 *          (3-letter day names too; a repeated day adds a range; open equal
 *          to close is open 24 hours; days left out are closed when at least
 *          two days are named).
 *  - Text: "Monday: 9:00 AM - 6:00 PM" lines, "Mon-Fri: 8AM-6PM",
 *          "Mon, Wed: 9-5", "Sunday: Closed", "Open 24 hours".
 * No-break and thin spaces count as spaces; en/em dashes and minus signs as
 * "-".
 *
 * A parsed week maps ISO day numbers (1 = Monday … 7 = Sunday) to 'closed',
 * 'open24' or a list of [open, close] minutes after midnight, in order of
 * opening (close ≤ open for a range that ends after midnight). Days not
 * present are unknown.
 * Statuses are worked out on the business's own clock: pass its time zone
 * (TURNKEYDIR_Timezone::for_listing()); without one the site's is used.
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
	 * ISO day number → English day name (JSON keys, the admin editor).
	 */
	const DAY_NAMES = array(
		1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
	);

	/**
	 * A full or 3-letter English day name (csv segments, holiday keys).
	 */
	const DAY_PATTERN = '(monday|mon|tuesday|tue|wednesday|wed|thursday|thu|friday|fri|saturday|sat|sunday|sun)';

	/**
	 * Entries kept by the per-request memos before they start again.
	 */
	const MEMO_MAX = 1000;

	/**
	 * read() results by raw string, for this request.
	 *
	 * @var array<string,array>
	 */
	private static $memo = array();

	/**
	 * [ISO day, minutes after midnight] by "timestamp|zone name".
	 *
	 * @var array<string,int[]>
	 */
	private static $clocks = array();

	/**
	 * Parse hours into day => spec, where spec is 'closed', 'open24', or a
	 * list of [open_minutes, close_minutes] (close may be ≤ open for ranges
	 * that end after midnight). Days not mentioned are absent (unknown).
	 *
	 * @param string $raw Stored working hours.
	 * @return array<int, string|array>
	 */
	public static function parse( $raw ) {
		$read = self::read( $raw );
		return $read['week'];
	}

	/**
	 * Open/closed status right now (or at $timestamp) on the business's clock.
	 *
	 * @since 3.1.4
	 * @since 3.1.9 Added $tz and the 'day' key.
	 *
	 * @param string                   $raw       Stored working hours.
	 * @param int|null                 $timestamp Unix time (defaults to now).
	 * @param DateTimeZone|string|null $tz        The business's time zone (IANA
	 *                                            name); null, '' or invalid =
	 *                                            the site's.
	 * @return array{is_open: bool|null, today: string, opens_at: string, closes_at: string, day: int}
	 */
	public static function status( $raw, $timestamp = null, $tz = null ) {
		return self::status_for_week( self::parse( $raw ), $timestamp, $tz );
	}

	/**
	 * Open/closed status of a parsed week (parse()) right now (or at
	 * $timestamp) in a time zone. public/js/turnkeydir-live-hours.js
	 * repeats this line for line.
	 *
	 * @since 3.1.9
	 *
	 * @param array                    $week      Parsed week.
	 * @param int|null                 $timestamp Unix time (defaults to now).
	 * @param DateTimeZone|string|null $tz        Time zone; null, '' or invalid =
	 *                                            the site's.
	 * @return array{is_open: bool|null, today: string, opens_at: string, closes_at: string, day: int}
	 *         is_open null = unknown; day = ISO day (1 = Monday) in that zone.
	 */
	public static function status_for_week( array $week, $timestamp = null, $tz = null ) {
		list( $day, $minutes ) = self::clock( $timestamp, $tz );

		$unknown = array( 'is_open' => null, 'today' => '', 'opens_at' => '', 'closes_at' => '', 'day' => $day );
		if ( empty( $week ) ) {
			return $unknown;
		}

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
						'day'       => $day,
					);
				}
			}
		}

		if ( ! isset( $week[ $day ] ) ) {
			return $unknown;
		}

		$spec = $week[ $day ];
		if ( 'open24' === $spec ) {
			return array( 'is_open' => true, 'today' => self::describe( $spec ), 'opens_at' => '', 'closes_at' => '', 'day' => $day );
		}
		if ( 'closed' === $spec ) {
			return array( 'is_open' => false, 'today' => self::describe( $spec ), 'opens_at' => '', 'closes_at' => '', 'day' => $day );
		}
		if ( ! is_array( $spec ) || empty( $spec ) ) {
			return $unknown;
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
					'day'       => $day,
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
			'day'       => $day,
		);
	}

	/**
	 * Whether the business is open right now (unknown hours → false).
	 *
	 * @since 3.1.4
	 * @since 3.1.9 Added $tz.
	 *
	 * @param string                   $raw       Stored working hours.
	 * @param int|null                 $timestamp Unix time (defaults to now).
	 * @param DateTimeZone|string|null $tz        Time zone; null = the site's.
	 * @return bool
	 */
	public static function is_open_now( $raw, $timestamp = null, $tz = null ) {
		$status = self::status( $raw, $timestamp, $tz );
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
	 * The week as rows for an hours table, Monday → Sunday.
	 *
	 * text is 'Closed' or '24/7' (English markers: the template translates
	 * or formats them), the day's ranges ("9:00 AM - 5:00 PM, …"), or — with
	 * raw = true — the stored text of a day whose hours couldn't be read
	 * (at most 100 characters; print it escaped, as written). Days with no
	 * hours at all are left out.
	 *
	 * @since 3.1.9
	 *
	 * @param string $raw Stored working hours.
	 * @return array<int, array{day: int, key: string, text: string, raw: bool}>
	 */
	public static function display_rows( $raw ) {
		$read = self::read( $raw );
		$rows = array();
		foreach ( self::DAY_NAMES as $day => $name ) {
			if ( isset( $read['week'][ $day ] ) ) {
				$spec = $read['week'][ $day ];
				if ( 'closed' === $spec ) {
					$text = 'Closed';
				} elseif ( 'open24' === $spec ) {
					$text = '24/7';
				} else {
					$text = self::describe( $spec );
				}
				$rows[] = array( 'day' => $day, 'key' => strtolower( $name ), 'text' => $text, 'raw' => false );
			} elseif ( isset( $read['unread'][ $day ] ) && '' !== $read['unread'][ $day ] ) {
				$rows[] = array( 'day' => $day, 'key' => strtolower( $name ), 'text' => $read['unread'][ $day ], 'raw' => true );
			}
		}
		return $rows;
	}

	/**
	 * The week and time zone for the live badges in the browser
	 * (data-tkd-live; JSON-encode it with wp_json_encode()).
	 *
	 * tz is the business's IANA zone, else the site's when that is a region
	 * name. Only a site set to a fixed offset ("UTC+5:30") gets tz '' and
	 * o = that offset in minutes.
	 *
	 * @since 3.1.9
	 *
	 * @param string|array             $raw_or_week Stored hours, or a parsed week.
	 * @param DateTimeZone|string|null $tz          The business's time zone.
	 * @return array|null array( 'tz' => string, ['o' => int,] 'w' => week ), null without hours.
	 */
	public static function client_data( $raw_or_week, $tz = '' ) {
		$week = is_array( $raw_or_week ) ? $raw_or_week : self::parse( $raw_or_week );

		$w = array();
		foreach ( $week as $day => $spec ) {
			$day = (int) $day;
			if ( $day < 1 || $day > 7 ) {
				continue;
			}
			if ( 'closed' === $spec || 'open24' === $spec ) {
				$w[ $day ] = $spec;
				continue;
			}
			if ( ! is_array( $spec ) ) {
				continue;
			}
			$ranges = array();
			foreach ( $spec as $range ) {
				if ( is_array( $range ) && count( $range ) >= 2 ) {
					$range    = array_values( $range );
					$ranges[] = array( (int) $range[0], (int) $range[1] );
				}
			}
			if ( $ranges ) {
				$w[ $day ] = $ranges;
			}
		}
		if ( empty( $w ) ) {
			return null;
		}
		ksort( $w );

		$name = self::iana_name( $tz );
		if ( '' === $name && function_exists( 'wp_timezone_string' ) ) {
			$name = self::iana_name( wp_timezone_string() );
		}
		$data = array( 'tz' => $name );
		if ( '' === $name ) {
			$site      = self::resolve_zone( null );
			$data['o'] = (int) round( $site->getOffset( new DateTimeImmutable( '@' . time() ) ) / 60 );
		}
		$data['w'] = $w;
		return $data;
	}

	/**
	 * schema.org openingHours values: "Mo 08:00-17:00", one per range.
	 * Open 24 hours is 00:00-23:59; a range past midnight is split into
	 * "Mo 20:00-23:59" and "Tu 00:00-02:00"; closed days are left out.
	 *
	 * @since 3.1.9
	 *
	 * @param string $raw Stored working hours.
	 * @return string[]
	 */
	public static function schema_opening_hours( $raw ) {
		$codes = array( 1 => 'Mo', 2 => 'Tu', 3 => 'We', 4 => 'Th', 5 => 'Fr', 6 => 'Sa', 7 => 'Su' );
		$out   = array();
		foreach ( self::parse( $raw ) as $day => $spec ) {
			if ( ! isset( $codes[ $day ] ) ) {
				continue;
			}
			$code = $codes[ $day ];
			if ( 'open24' === $spec ) {
				$out[] = $code . ' 00:00-23:59';
				continue;
			}
			if ( ! is_array( $spec ) ) {
				continue;
			}
			$next = $codes[ 7 === $day ? 1 : $day + 1 ];
			foreach ( $spec as $range ) {
				$open  = (int) $range[0];
				$close = (int) $range[1];
				if ( $close <= $open ) {
					// A range opening at 23:59 has no time left before midnight.
					if ( $open < 1439 ) {
						$out[] = $code . ' ' . self::hhmm( $open ) . '-23:59';
					}
					if ( $close > 0 ) {
						$out[] = $next . ' 00:00-' . self::hhmm( $close );
					}
				} else {
					$out[] = $code . ' ' . self::hhmm( $open ) . '-' . self::hhmm( $close );
				}
			}
		}
		return $out;
	}

	/**
	 * What the admin hours editor shows: 'Monday' … 'Sunday' => 'Closed' or
	 * array( 'open' => 'HH:MM', 'close' => 'HH:MM' ) (24-hour clock; the
	 * first opening and last closing of the day; open 24 hours is
	 * 00:00-23:59). A day the stored hours give but that can't be read has
	 * an empty open and close; a day they leave out is Closed when other
	 * days could be read, else empty too (nothing says it is closed). Empty
	 * when there are no hours at all.
	 *
	 * @since 3.1.9
	 *
	 * @param string $raw Stored working hours.
	 * @return array<string, string|array>
	 */
	public static function editor_week( $raw ) {
		$read = self::read( $raw );
		if ( empty( $read['week'] ) && empty( $read['unread'] ) && empty( $read['seen'] ) ) {
			return array();
		}
		$missing = empty( $read['week'] ) ? array( 'open' => '', 'close' => '' ) : 'Closed';
		$out     = array();
		foreach ( self::DAY_NAMES as $day => $name ) {
			if ( isset( $read['week'][ $day ] ) ) {
				$spec = $read['week'][ $day ];
				if ( 'closed' === $spec ) {
					$out[ $name ] = 'Closed';
				} elseif ( 'open24' === $spec ) {
					$out[ $name ] = array( 'open' => '00:00', 'close' => '23:59' );
				} elseif ( is_array( $spec ) && $spec ) {
					$first        = reset( $spec );
					$last         = end( $spec );
					$out[ $name ] = array( 'open' => self::hhmm( $first[0] ), 'close' => self::hhmm( $last[1] ) );
				} else {
					$out[ $name ] = array( 'open' => '', 'close' => '' );
				}
			} elseif ( isset( $read['unread'][ $day ] ) || isset( $read['seen'][ $day ] ) ) {
				$out[ $name ] = array( 'open' => '', 'close' => '' );
			} else {
				$out[ $name ] = $missing;
			}
		}
		return $out;
	}

	/**
	 * A parsed week as JSON that keeps every range (Outscraper's format):
	 * {"Monday":["7:30 AM-12:00 PM","12:30 PM-4:00 PM"],"Saturday":["Open 24 hours"],"Sunday":["Closed"]}.
	 * parse() reads it back as the same week.
	 *
	 * $texts (day => text, as unread_texts() returns) keeps days whose
	 * stored text couldn't be read ("By appointment") for days the week
	 * doesn't have, so saving an edit of another day doesn't drop them.
	 *
	 * @since 3.1.9
	 *
	 * @param array $week  Parsed week.
	 * @param array $texts Optional. ISO day => unread text to keep.
	 * @return string
	 */
	public static function to_json( array $week, array $texts = array() ) {
		$out = array();
		foreach ( self::DAY_NAMES as $day => $name ) {
			if ( ! isset( $week[ $day ] ) ) {
				if ( isset( $texts[ $day ] ) && is_string( $texts[ $day ] ) && '' !== trim( $texts[ $day ] ) ) {
					$out[ $name ] = array( trim( $texts[ $day ] ) );
				}
				continue;
			}
			$spec = $week[ $day ];
			if ( 'closed' === $spec ) {
				$out[ $name ] = array( 'Closed' );
			} elseif ( 'open24' === $spec ) {
				$out[ $name ] = array( 'Open 24 hours' );
			} elseif ( is_array( $spec ) && $spec ) {
				$items = array();
				foreach ( $spec as $range ) {
					$items[] = self::format_minutes( $range[0] ) . '-' . self::format_minutes( $range[1] );
				}
				$out[ $name ] = $items;
			}
		}
		if ( function_exists( 'wp_json_encode' ) ) {
			$json = wp_json_encode( (object) $out );
		} else {
			$json = json_encode( (object) $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- only outside WordPress (tests).
		}
		return is_string( $json ) ? $json : '';
	}

	/**
	 * The stored text of days whose hours couldn't be read ("By
	 * appointment"), ISO day => text (at most 100 characters).
	 *
	 * @since 3.1.9
	 *
	 * @param string $raw Stored working hours.
	 * @return array<int, string>
	 */
	public static function unread_texts( $raw ) {
		$read = self::read( $raw );
		return $read['unread'];
	}

	/**
	 * Read stored hours: array( 'week' => parsed week, 'unread' => day =>
	 * the text of a day whose hours couldn't be read, 'seen' => day => true
	 * for every day that is there but couldn't be read ).
	 *
	 * @param string $raw Stored working hours.
	 * @return array
	 */
	private static function read( $raw ) {
		$raw = is_scalar( $raw ) ? (string) $raw : '';
		if ( isset( self::$memo[ $raw ] ) ) {
			return self::$memo[ $raw ];
		}
		$read = self::read_raw( $raw );
		if ( count( self::$memo ) >= self::MEMO_MAX ) {
			self::$memo = array();
		}
		self::$memo[ $raw ] = $read;
		return $read;
	}

	/**
	 * read() without the memo.
	 *
	 * @param string $raw Stored working hours.
	 * @return array
	 */
	private static function read_raw( $raw ) {
		$raw = trim( self::normalize( trim( $raw ) ) );
		if ( '' === $raw || '0' === $raw ) {
			return self::result( array(), array(), array() );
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
			// Holiday hours ("Thursday (Thanksgiving)") give way to the day's
			// regular hours when those are there too.
			$holidays = array();
			foreach ( $json as $key => $value ) {
				$holiday = self::holiday_day( (string) $key );
				if ( null !== $holiday ) {
					$holidays[ (string) $key ] = $holiday;
				}
			}
			$regular = array();
			if ( $holidays ) {
				foreach ( $json as $key => $value ) {
					if ( ! isset( $holidays[ (string) $key ] ) ) {
						foreach ( self::parse_days( (string) $key ) as $regular_day ) {
							$regular[ $regular_day ] = true;
						}
					}
				}
			}
			foreach ( $json as $day => $value ) {
				$day = (string) $day;
				if ( isset( $holidays[ $day ] ) && isset( $regular[ $holidays[ $day ] ] ) ) {
					continue;
				}
				$entries[] = array( $day, $value );
			}
		} else {
			// Outscraper's working_hours_csv_compatible ("Monday,9AM,5PM|…").
			$csv = self::parse_csv( $raw );
			if ( null !== $csv ) {
				return $csv;
			}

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

		$week   = array();
		$unread = array();
		$seen   = array();
		foreach ( $entries as $entry ) {
			$days = self::parse_days( $entry[0] );
			if ( empty( $days ) ) {
				continue;
			}
			$spec = self::parse_value( $entry[1] );
			if ( null === $spec ) {
				// The day is there but its hours can't be read: keep its text
				// to show as written (only text, never an array or object).
				$text = self::unread_text( $entry[1] );
				foreach ( $days as $day ) {
					$seen[ $day ] = true;
					if ( '' !== $text ) {
						$unread[ $day ] = $text;
					}
				}
				continue;
			}
			foreach ( $days as $day ) {
				$week[ $day ] = $spec;
			}
		}

		return self::result( $week, $unread, $seen );
	}

	/**
	 * Outscraper's working_hours_csv_compatible → read() result, or null
	 * when the text is not in that format.
	 *
	 * Every "|" segment must start with "Day," or "Day (holiday)," and be
	 * one of "Day,TIME,TIME", "Day,", "Day,Closed" or "Day,Open 24 hours";
	 * a segment starting with "Day," that is none of these is kept as that
	 * day's unread text. It counts as this format with at least one
	 * "Day,TIME,TIME" segment or at least two readable segments, so text
	 * such as "Monday, Tuesday: 9AM-5PM" stays with the text reader.
	 *
	 * @param string $raw Normalised hours text.
	 * @return array|null
	 */
	private static function parse_csv( $raw ) {
		if ( false === strpos( $raw, ',' ) ) {
			return null;
		}

		$time     = '(\d{1,2}(?::\d{2})?\s*(?:[ap]\.?m\.?)?)';
		$segments = array(); // list of [day, holiday?, spec|null, text]
		$times    = 0;
		$readable = 0;
		foreach ( explode( '|', $raw ) as $segment ) {
			$segment = trim( $segment );
			if ( '' === $segment ) {
				continue;
			}
			if ( ! preg_match( '/^' . self::DAY_PATTERN . '(\s*\([^)]*\))?\s*,(.*)$/iu', $segment, $m ) ) {
				return null;
			}
			$day  = self::day_number( $m[1] );
			$rest = trim( $m[3] );
			$spec = null;
			if ( preg_match( '/^' . $time . '\s*,\s*' . $time . '$/iu', $rest, $t ) ) {
				// "4,8PM" → 4 PM - 8 PM, "12,6AM" → 12 AM - 6 AM (parse_range()).
				$range = self::parse_range( $t[1], $t[2] );
				if ( $range ) {
					$spec = self::finish_ranges( array( $range ) );
					$times++;
				}
			} elseif ( '' === $rest || preg_match( '/^closed$/i', $rest ) ) {
				$spec = 'closed';
			} elseif ( preg_match( '/^open\s*24\s*hours?$/i', $rest ) ) {
				$spec = 'open24';
			}
			if ( null !== $spec ) {
				$readable++;
			}
			$segments[] = array( $day, '' !== $m[2], $spec, $rest );
		}
		if ( 0 === $times && $readable < 2 ) {
			return null;
		}

		$named   = array();
		$regular = array();
		foreach ( $segments as $segment ) {
			$named[ $segment[0] ] = true;
			if ( ! $segment[1] ) {
				$regular[ $segment[0] ] = true;
			}
		}

		$week   = array();
		$texts  = array();
		$seen   = array();
		foreach ( $segments as $segment ) {
			list( $day, $holiday, $spec, $text ) = $segment;
			// Holiday hours give way to the day's regular hours.
			if ( $holiday && isset( $regular[ $day ] ) ) {
				continue;
			}
			if ( null === $spec ) {
				$seen[ $day ] = true;
				if ( '' !== $text ) {
					$texts[ $day ][] = $text;
				}
				continue;
			}
			// A repeated day adds its ranges (split shifts).
			$week[ $day ] = isset( $week[ $day ] ) ? self::merge_spec( $week[ $day ], $spec ) : $spec;
		}

		// The format leaves closed days out; a single day says nothing
		// about the others.
		if ( count( $named ) >= 2 ) {
			for ( $day = 1; $day <= 7; $day++ ) {
				if ( ! isset( $named[ $day ] ) ) {
					$week[ $day ] = 'closed';
				}
			}
		}

		$unread = array();
		foreach ( $texts as $day => $parts ) {
			$unread[ $day ] = self::excerpt( implode( ', ', $parts ) );
		}

		return self::result( $week, $unread, $seen );
	}

	/**
	 * Two specs of the same day → one: open 24 hours wins, closed gives
	 * way to ranges, ranges are combined in order of opening.
	 *
	 * @param string|array $a Spec.
	 * @param string|array $b Spec.
	 * @return string|array
	 */
	private static function merge_spec( $a, $b ) {
		if ( 'open24' === $a || 'open24' === $b ) {
			return 'open24';
		}
		if ( ! is_array( $a ) ) {
			return $b;
		}
		if ( ! is_array( $b ) ) {
			return $a;
		}
		$ranges = self::sort_ranges( array_merge( $a, $b ) );
		$merged = array();
		$last   = null;
		foreach ( $ranges as $range ) {
			if ( $range !== $last ) {
				$merged[] = $range;
			}
			$last = $range;
		}
		return array_values( $merged );
	}

	/**
	 * A day's ranges → 'open24' when one of them covers the whole day
	 * (open equal to close, or 00:00-23:59), else the ranges in order of
	 * opening.
	 *
	 * @param array $ranges List of [open, close].
	 * @return string|array
	 */
	private static function finish_ranges( array $ranges ) {
		foreach ( $ranges as $range ) {
			if ( $range[0] === $range[1] || ( 0 === $range[0] && 1439 === $range[1] ) ) {
				return 'open24';
			}
		}
		return self::sort_ranges( $ranges );
	}

	/**
	 * Ranges in order of opening (then closing), re-indexed.
	 *
	 * @param array $ranges List of [open, close].
	 * @return array
	 */
	private static function sort_ranges( array $ranges ) {
		usort(
			$ranges,
			function ( $x, $y ) {
				if ( $x[0] !== $y[0] ) {
					return $x[0] < $y[0] ? -1 : 1;
				}
				if ( $x[1] !== $y[1] ) {
					return $x[1] < $y[1] ? -1 : 1;
				}
				return 0;
			}
		);
		return array_values( $ranges );
	}

	/**
	 * Package a read() result: days that were read lose their unread text.
	 *
	 * @param array $week   Parsed week.
	 * @param array $unread Day => unread text.
	 * @param array $seen   Day => true for days there but unreadable.
	 * @return array
	 */
	private static function result( array $week, array $unread, array $seen ) {
		foreach ( array_keys( $week ) as $day ) {
			unset( $unread[ $day ], $seen[ $day ] );
		}
		ksort( $week );
		ksort( $unread );
		ksort( $seen );
		return array( 'week' => $week, 'unread' => $unread, 'seen' => $seen );
	}

	/**
	 * The text of a value that couldn't be read, to show as written: a
	 * string, or a list's strings joined with ", " (never an {open, close}
	 * object), at most 100 characters.
	 *
	 * @param mixed $value Hours value.
	 * @return string
	 */
	private static function unread_text( $value ) {
		if ( is_string( $value ) ) {
			return self::excerpt( trim( self::normalize( $value ) ) );
		}
		if ( ! is_array( $value ) || array_key_exists( 'open', $value ) || array_key_exists( 'close', $value ) ) {
			return '';
		}
		if ( array_values( $value ) !== $value ) {
			return '';
		}
		$parts = array();
		foreach ( $value as $item ) {
			if ( is_string( $item ) ) {
				$item = trim( self::normalize( $item ) );
				if ( '' !== $item ) {
					$parts[] = $item;
				}
			}
		}
		return self::excerpt( implode( ', ', $parts ) );
	}

	/**
	 * Cut text to 100 characters (UTF-8 safe).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function excerpt( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		if ( function_exists( 'wp_html_excerpt' ) ) {
			return (string) wp_html_excerpt( $text, 100, '…' );
		}
		if ( function_exists( 'mb_substr' ) ) {
			return (string) mb_substr( $text, 0, 100, 'UTF-8' );
		}
		return substr( $text, 0, 100 );
	}

	/**
	 * No-break and thin spaces → " ", dashes and minus signs → "-" (byte
	 * replacements, so text that isn't valid UTF-8 is left as it is).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function normalize( $text ) {
		return str_replace(
			array(
				"\xC2\xA0",     // U+00A0 no-break space.
				"\xE2\x80\xAF", // U+202F narrow no-break space ("9:00 AM" from Google).
				"\xE2\x80\x89", // U+2009 thin space.
				"\xE2\x80\x87", // U+2007 figure space.
				"\xE2\x80\x8A", // U+200A hair space.
				"\xE2\x80\x92", // U+2012 figure dash.
				"\xE2\x80\x93", // U+2013 en dash.
				"\xE2\x80\x94", // U+2014 em dash.
				"\xE2\x88\x92", // U+2212 minus sign.
				"\xEF\xBB\xBF", // U+FEFF byte order mark (files saved by Excel / Notepad).
				"\xE2\x80\x8B", // U+200B zero-width space.
				"\xE2\x80\x8C", // U+200C zero-width non-joiner.
				"\xE2\x80\x8D", // U+200D zero-width joiner.
			),
			array( ' ', ' ', ' ', ' ', ' ', '-', '-', '-', '-', '', '', '', '' ),
			(string) $text
		);
	}

	/**
	 * The day of a holiday key ("Thursday (Thanksgiving)" → 4), else null.
	 *
	 * @param string $text Key.
	 * @return int|null
	 */
	private static function holiday_day( $text ) {
		if ( false === strpos( $text, '(' ) ) {
			return null;
		}
		if ( ! preg_match( '/^\s*' . self::DAY_PATTERN . '\.?\s*\([^)]*\)\s*$/iu', $text, $m ) ) {
			return null;
		}
		return self::day_number( $m[1] );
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
	 * A day's hours value → 'closed' | 'open24' | list of ranges | null
	 * (unknown).
	 *
	 * @param mixed $value Value from JSON or text.
	 * @return string|array|null
	 */
	private static function parse_value( $value ) {
		if ( is_array( $value ) ) {
			// {"open":"09:00","close":"17:00"}
			if ( array_key_exists( 'open', $value ) || array_key_exists( 'close', $value ) ) {
				$open  = isset( $value['open'] ) && is_scalar( $value['open'] ) ? trim( self::normalize( (string) $value['open'] ) ) : '';
				$close = isset( $value['close'] ) && is_scalar( $value['close'] ) ? trim( self::normalize( (string) $value['close'] ) ) : '';
				if ( '' === $open || '' === $close ) {
					// Unknown, not closed: owner-portal saves before Pro
					// 2.1.4 wrote empty times for every day.
					return null;
				}
				// Zero-padded "HH:MM" on both sides (<input type="time">) is a
				// 24-hour clock: 10:00-02:00 ends at 2 AM, not 2 PM.
				if ( preg_match( '/^(\d{2}):(\d{2})$/', $open, $a ) && preg_match( '/^(\d{2}):(\d{2})$/', $close, $b ) ) {
					$open_min  = self::clock_minutes( (int) $a[1], (int) $a[2] );
					$close_min = self::clock_minutes( (int) $b[1], (int) $b[2] );
					if ( null !== $open_min && null !== $close_min ) {
						return self::finish_ranges( array( array( $open_min, $close_min ) ) );
					}
				}
				return self::parse_value( $open . ' - ' . $close );
			}
			// ["9AM-12PM", "1PM-5PM"]
			$ranges = array();
			$closed = false;
			foreach ( $value as $item ) {
				$spec = self::parse_value( $item );
				if ( 'open24' === $spec ) {
					return 'open24';
				}
				if ( 'closed' === $spec ) {
					$closed = true;
				} elseif ( is_array( $spec ) ) {
					$ranges = array_merge( $ranges, $spec );
				}
			}
			if ( $ranges ) {
				return self::sort_ranges( $ranges );
			}
			// Nothing readable ("Hours might differ") is unknown, not closed.
			return $closed ? 'closed' : null;
		}

		$text = trim( self::normalize( (string) $value ) );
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
		return $ranges ? self::finish_ranges( $ranges ) : null;
	}

	/**
	 * Hours and minutes on a 24-hour clock → minutes after midnight
	 * (24:00 → 0), or null when out of range.
	 *
	 * @param int $hour   Hour.
	 * @param int $minute Minute.
	 * @return int|null
	 */
	private static function clock_minutes( $hour, $minute ) {
		if ( $hour <= 23 && $minute <= 59 ) {
			return $hour * 60 + $minute;
		}
		if ( 24 === $hour && 0 === $minute ) {
			return 0;
		}
		return null;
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
		if ( ! preg_match( '/^(\d{1,2})(?::(\d{2}))?\s*([ap])?\.?m?\.?$/u', $text, $m ) ) {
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
	 * Minutes after midnight → "HH:MM" (24-hour clock).
	 *
	 * @param int $minutes Minutes after midnight.
	 * @return string
	 */
	private static function hhmm( $minutes ) {
		$minutes = ( (int) $minutes ) % 1440;
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * A time zone argument → DateTimeZone (null, '' or invalid → the site's).
	 *
	 * @param DateTimeZone|string|null $tz Time zone.
	 * @return DateTimeZone
	 */
	private static function resolve_zone( $tz ) {
		if ( $tz instanceof DateTimeZone ) {
			return $tz;
		}
		$name = is_string( $tz ) ? trim( $tz ) : '';
		if ( class_exists( 'TURNKEYDIR_Timezone' ) ) {
			return TURNKEYDIR_Timezone::zone( $name );
		}
		$zone = null;
		if ( '' !== $name ) {
			try {
				$zone = new DateTimeZone( $name );
			} catch ( \Exception $e ) {
				$zone = null;
			} catch ( \Throwable $e ) {
				$zone = null;
			}
		}
		if ( ! $zone instanceof DateTimeZone ) {
			$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		}
		return $zone;
	}

	/**
	 * A time zone as an IANA region name for the browser's Intl, or ''.
	 *
	 * @param DateTimeZone|string|null $tz Time zone.
	 * @return string
	 */
	private static function iana_name( $tz ) {
		if ( $tz instanceof DateTimeZone ) {
			$tz = $tz->getName();
		}
		if ( ! is_string( $tz ) ) {
			return '';
		}
		$tz = trim( $tz );
		if ( 'UTC' !== $tz && false === strpos( $tz, '/' ) ) {
			return '';
		}
		if ( class_exists( 'TURNKEYDIR_Timezone' ) ) {
			return TURNKEYDIR_Timezone::normalize( $tz );
		}
		return $tz;
	}

	/**
	 * [ISO day, minutes after midnight] at a time in a zone (memoised: the
	 * "Open now" filter asks for the same moment for thousands of rows).
	 *
	 * @param int|null                 $timestamp Unix time (defaults to now).
	 * @param DateTimeZone|string|null $tz        Time zone.
	 * @return int[]
	 */
	private static function clock( $timestamp = null, $tz = null ) {
		$zone = self::resolve_zone( $tz );
		$time = null === $timestamp ? time() : (int) $timestamp;
		$key  = $time . '|' . $zone->getName();
		if ( ! isset( self::$clocks[ $key ] ) ) {
			if ( count( self::$clocks ) >= self::MEMO_MAX ) {
				self::$clocks = array();
			}
			$now                  = self::local_time( $time, $zone );
			self::$clocks[ $key ] = array( (int) $now->format( 'N' ), (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' ) );
		}
		return self::$clocks[ $key ];
	}

	/**
	 * DateTime in a time zone (the site's by default).
	 *
	 * @param int|null                 $timestamp Unix time.
	 * @param DateTimeZone|string|null $tz        Time zone.
	 * @return DateTimeImmutable
	 */
	private static function local_time( $timestamp = null, $tz = null ) {
		return ( new DateTimeImmutable( '@' . ( null === $timestamp ? time() : (int) $timestamp ) ) )->setTimezone( self::resolve_zone( $tz ) );
	}
}
