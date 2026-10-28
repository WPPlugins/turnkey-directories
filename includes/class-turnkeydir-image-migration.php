<?php
/**
 * One-time update of listing images for 3.1.4 (database step 3.0).
 *
 * Up to 3.1.3 some images were kept where directory cards and the order of
 * listings never looked: images uploaded or pasted in Edit Listing went into
 * the street-view column (mapillary_image_url) or into editor overrides.
 * This update, in order:
 *
 *  1. Overrides: custom_featured_image overrides replace the main-table
 *     value (they were shown instead of it); an image URL in a
 *     mapillary_image_url override becomes the listing's own image when it
 *     has none; street-view links and markers kept as overrides are
 *     dropped; a photo override that can be shown replaces the imported
 *     photo (others, such as expired links, are dropped). Processed
 *     overrides are deleted and the "edited" flag of those listings is
 *     worked out again. Done first, so step 2 sees the values older
 *     versions showed (an emptied image field didn't hide an image kept
 *     in the street-view column).
 *  2. Street-view column: images that older versions kept there move to
 *     their own column, only when that column is empty (uploads made with
 *     the plugin → custom_featured_image, marking the listing as edited;
 *     other image URLs → photo). The street-view column of those listings
 *     is then emptied (with its image ID), so the photo job looks for a
 *     street-view photo.
 *  3. Every listing's stored tier (image_tier) is worked out.
 *  4. The tiers are marked ready, caches are refreshed and page caches
 *     purged once, a "Refresh Images" run left over from 3.1.3 is stopped
 *     and turnkeydir_image_tiers_ready fires.
 *
 * Data first, then tiers, each in separate UPDATEs. Chunked, resumable and
 * safe to run again: 5 seconds in the request that runs the upgrade (at
 * init), then every minute from WP-Cron (TURNKEYDIR_Listing_Image::WORKER_HOOK),
 * with a fallback while an administrator has wp-admin open. Progress (phase,
 * cursor, counts) is kept in an option that is not autoloaded.
 *
 * @package TurnKey_Directories
 * @since   3.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Queries on the plugin's own tables: table names come from $wpdb->prefix
// and constants, IDs are cast to int, values go through $wpdb->prepare().
// LIKE patterns with % are fixed literals and never pass through prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching

class TURNKEYDIR_Image_Migration {

	/** Option (not autoloaded): phase, cursor and counts. */
	const OPTION = 'turnkeydir_image_migration';

	/** Option (not autoloaded): one run at a time. */
	const LOCK = 'turnkeydir_image_migration_lock';

	/** Listing IDs per step of phases 2 and 3. */
	const RANGE = 5000;

	/** Overrides per step of phase 1. */
	const OVERRIDES_CHUNK = 500;

	/**
	 * Start the update (the 3.0 upgrade step): 5 seconds now, or at init
	 * when the upgrade runs earlier; WP-Cron carries on.
	 *
	 * A run that had finished starts again: the 3.0 step only runs again
	 * when the database was set back (for example a restored backup of the
	 * listings table, whose stored tiers are then unknown), and nothing
	 * reads the stored tiers until the new run has finished. During a
	 * network activation (every site in one request) WP-Cron does the work.
	 *
	 * @return string 'started' (a new run) or 'continued' (a run already
	 *                under way).
	 */
	public static function start() {
		$state  = get_option( self::OPTION, false );
		$status = 'continued';
		if ( ! is_array( $state ) || ( isset( $state['phase'] ) && 'done' === $state['phase'] ) ) {
			update_option( self::OPTION, self::new_state(), false );
			delete_option( TURNKEYDIR_Listing_Image::READY_OPTION );
			$status = 'started';
		}
		if ( function_exists( 'ms_is_switched' ) && ms_is_switched() ) {
			// 5 seconds per site could pass PHP's time limit.
			TURNKEYDIR_Listing_Image::schedule_worker( MINUTE_IN_SECONDS );
		} elseif ( did_action( 'init' ) ) {
			self::run( 5 );
		} else {
			// Upgrades run on plugins_loaded; scheduling reads cron
			// schedules, which other plugins translate.
			add_action( 'init', array( __CLASS__, 'run_after_upgrade' ), 20 );
		}
		return $status;
	}

	/**
	 * The upgrade request's 5 seconds (init).
	 */
	public static function run_after_upgrade() {
		self::run( 5 );
	}

	/**
	 * Whether the update has started and not finished.
	 *
	 * @return bool
	 */
	public static function pending() {
		$state = get_option( self::OPTION, false );
		return is_array( $state ) && isset( $state['phase'] ) && 'done' !== $state['phase'];
	}

	/**
	 * Work on the update for at most $budget seconds.
	 *
	 * @param int $budget Seconds.
	 * @return bool Whether it has finished.
	 */
	public static function run( $budget = 20 ) {
		$state = get_option( self::OPTION, false );
		if ( ! is_array( $state ) || ( isset( $state['phase'] ) && 'done' === $state['phase'] ) ) {
			return true;
		}
		$fresh           = self::new_state();
		$state           = array_merge( $fresh, $state );
		$state['counts'] = array_merge( $fresh['counts'], (array) $state['counts'] );

		if ( ! self::lock() ) {
			TURNKEYDIR_Listing_Image::schedule_worker( MINUTE_IN_SECONDS );
			return false;
		}
		$deadline = microtime( true ) + max( 1, (float) $budget );
		$done     = false;
		try {
			while ( ! $done && microtime( true ) < $deadline ) {
				switch ( (int) $state['phase'] ) {
					case 1:
						self::move_overrides( $state );
						break;
					case 2:
						self::move_street_column_images( $state );
						break;
					case 3:
						self::store_tiers( $state );
						break;
					default:
						self::finish( $state );
						$done = true;
				}
				// Saved after every step: a request cut short loses at most one step.
				$state['updated'] = time();
				update_option( self::OPTION, $state, false );
			}
		} finally {
			delete_option( self::LOCK );
		}

		if ( ! $done ) {
			TURNKEYDIR_Listing_Image::schedule_worker( MINUTE_IN_SECONDS );
			return false;
		}

		/**
		 * Fires when the one-time listing image update of 3.1.4 has
		 * finished: images kept in old places were moved and (when the
		 * column exists, see TURNKEYDIR_Listing_Image::tiers_ready()) every
		 * listing's stored image tier is current. Street-view lookups for
		 * listings without a photo start from here. It can fire again when
		 * the update runs again (the database upgrade to 3.0 ran again, or
		 * the image_tier column was added after a finish without it), so
		 * listeners must not mind a second call.
		 *
		 * @since 3.1.4
		 */
		do_action( 'turnkeydir_image_tiers_ready' );
		return true;
	}

	/**
	 * Fallback for sites where WP-Cron doesn't run (admin_init): while an
	 * administrator has wp-admin open, work on the update for 5 seconds
	 * when WP-Cron hasn't for 2 minutes. Also starts it again when its
	 * progress was lost, or when the tier column was added after the update
	 * finished without it.
	 */
	public static function admin_check() {
		$ready = (string) get_option( TURNKEYDIR_Listing_Image::READY_OPTION, '' );
		if ( '1' === $ready || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( version_compare( (string) get_option( 'turnkeydir_db_version', '1.0' ), '3.0', '<' ) ) {
			return; // The 3.0 upgrade step hasn't run yet; it starts the update.
		}
		$state = get_option( self::OPTION, false );
		if ( '0' === $ready ) {
			// Finished without the column, which could not be added then.
			if ( ! TURNKEYDIR_Listing_Image::has_tier_column() ) {
				return;
			}
			delete_option( TURNKEYDIR_Listing_Image::READY_OPTION );
			$state = false;
		}
		if ( ! is_array( $state ) ) {
			// Every phase is safe to repeat.
			$state = self::new_state();
			update_option( self::OPTION, $state, false );
		} elseif ( isset( $state['phase'] ) && 'done' === $state['phase'] ) {
			return;
		}
		if ( isset( $state['updated'] ) && (int) $state['updated'] > time() - 2 * MINUTE_IN_SECONDS ) {
			TURNKEYDIR_Listing_Image::schedule_worker( MINUTE_IN_SECONDS );
			return;
		}
		self::run( 5 );
	}

	/**
	 * Progress of a new run.
	 *
	 * @return array
	 */
	private static function new_state() {
		return array(
			'phase'   => 1,
			'step'    => 0,  // Phase 1: 0 = custom_featured_image overrides, 1 = mapillary_image_url overrides, 2 = photo overrides.
			'cursor'  => 0,  // Last override ID (phase 1) or listing ID (phases 2 and 3) handled.
			'max_id'  => -1, // Highest listing ID when the phase started (-1 = not read yet).
			'started' => time(),
			'updated' => 0,
			'counts'  => array(
				'owner_from_street'    => 0, // Uploads moved from the street-view column to custom_featured_image.
				'photo_from_street'    => 0, // Other image URLs moved from the street-view column to photo.
				'street_cleared'       => 0, // Listings whose street-view column was emptied.
				'owner_overrides'      => 0, // custom_featured_image overrides moved to the main table.
				'owner_from_overrides' => 0, // Images in street-view overrides that became the listing's own image.
				'photo_overrides'      => 0, // photo overrides moved to the main table.
				'overrides_dropped'    => 0, // Street-view and photo overrides with nothing to keep.
				'overrides_deleted'    => 0,
				'tiers'                => 0, // Stored tiers written.
			),
		);
	}

	/**
	 * Phase 2, one step: 5,000 listing IDs of the street-view column.
	 *
	 * @param array $state Progress (by reference).
	 */
	private static function move_street_column_images( &$state ) {
		global $wpdb;
		$table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		if ( (int) $state['max_id'] < 0 ) {
			$state['max_id'] = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
		}
		$from = (int) $state['cursor'];
		if ( $from >= (int) $state['max_id'] ) {
			self::log_counts( $state, 'street-view column done' );
			self::next_phase( $state, 3 );
			return;
		}

		$upto  = $from + self::RANGE;
		$rows  = $wpdb->get_results( "SELECT id, mapillary_image_url FROM {$table} WHERE id > {$from} AND id <= {$upto} AND " . self::legacy_sql() );
		$found = array(
			'upload' => array(),
			'image'  => array(),
			'other'  => array(),
		);
		foreach ( (array) $rows as $row ) {
			$kind = TURNKEYDIR_Listing_Image::street_column_kind( $row->mapillary_image_url );
			if ( isset( $found[ $kind ] ) ) {
				$found[ $kind ][] = (int) $row->id;
			}
		}

		if ( $found['upload'] ) {
			// The listing's own image now: it counts as edited, like an
			// image set in Edit Listing.
			// image-tier: phase 3 works out every listing's tier.
			$state['counts']['owner_from_street'] += (int) $wpdb->query(
				"UPDATE {$table} SET custom_featured_image = TRIM(mapillary_image_url), is_edited = 1
				  WHERE id IN (" . implode( ',', $found['upload'] ) . ") AND (custom_featured_image IS NULL OR custom_featured_image = '')"
			);
		}
		if ( $found['image'] ) {
			// image-tier: phase 3 works out every listing's tier.
			$state['counts']['photo_from_street'] += (int) $wpdb->query(
				"UPDATE {$table} SET photo = TRIM(mapillary_image_url)
				  WHERE id IN (" . implode( ',', $found['image'] ) . ") AND (photo IS NULL OR photo = '')"
			);
		}
		$ids = array_merge( $found['upload'], $found['image'], $found['other'] );
		if ( $ids ) {
			$key = TURNKEYDIR_Mapillary_API::has_key_column() ? ', mapillary_image_key = NULL' : '';
			// image-tier: phase 3 works out every listing's tier.
			$state['counts']['street_cleared'] += (int) $wpdb->query(
				"UPDATE {$table} SET mapillary_image_url = NULL{$key}
				  WHERE id IN (" . implode( ',', $ids ) . ') AND ' . self::legacy_sql()
			);
		}
		$state['cursor'] = $upto;
	}

	/**
	 * Phase 1, one step: 500 image overrides (custom_featured_image
	 * overrides first, then mapillary_image_url overrides, so an admin's
	 * image in the second kind survives an emptied first kind, then photo
	 * overrides).
	 *
	 * @param array $state Progress (by reference).
	 */
	private static function move_overrides( &$state ) {
		global $wpdb;
		$table     = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$overrides = $wpdb->prefix . 'turnkeydir_listing_overrides';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $overrides ) ) !== $overrides ) {
			self::next_phase( $state, 2 );
			return;
		}

		$fields = array( 'custom_featured_image', 'mapillary_image_url', 'photo' );
		$step   = min( max( 0, (int) $state['step'] ), count( $fields ) - 1 );
		$field  = $fields[ $step ];
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, listing_id, field_value FROM {$overrides} WHERE id > %d AND field_name = %s ORDER BY id ASC LIMIT %d",
				(int) $state['cursor'],
				$field,
				self::OVERRIDES_CHUNK
			)
		);
		if ( ! $rows ) {
			if ( $step < count( $fields ) - 1 ) {
				$state['step']   = $step + 1;
				$state['cursor'] = 0;
			} else {
				self::log_counts( $state, 'overrides done' );
				self::next_phase( $state, 2 );
			}
			return;
		}

		$listings = array();
		$handled  = array();
		foreach ( $rows as $row ) {
			$listing_id = (int) $row->listing_id;
			$value      = trim( (string) $row->field_value );
			if ( 'custom_featured_image' === $field ) {
				// It was shown instead of the main-table value: it replaces
				// it (an emptied field removed the business owner's image).
				$url = 1 === preg_match( '#^https?://#i', $value ) ? $value : null;
				// image-tier: phase 3 works out every listing's tier.
				$wpdb->update( $table, array( 'custom_featured_image' => $url ), array( 'id' => $listing_id ), array( '%s' ), array( '%d' ) );
				++$state['counts']['owner_overrides'];
			} elseif ( 'photo' === $field ) {
				// An imported photo replaced in an older version: it replaces
				// the main-table photo when it can be shown; an expired link
				// or a blocked host leaves the imported photo as it is.
				if ( TURNKEYDIR_Listing_Image::TIER_PHOTO === TURNKEYDIR_Listing_Image::tier_for_row( array( 'photo' => $value ) ) ) {
					// image-tier: phase 3 works out every listing's tier.
					$wpdb->update( $table, array( 'photo' => $value ), array( 'id' => $listing_id ), array( '%s' ), array( '%d' ) );
					++$state['counts']['photo_overrides'];
				} else {
					++$state['counts']['overrides_dropped'];
				}
			} elseif ( in_array( TURNKEYDIR_Listing_Image::street_column_kind( $value ), array( 'upload', 'image' ), true ) ) {
				// An image uploaded or pasted in Edit Listing: the listing's
				// own image, unless it has one.
				// image-tier: phase 3 works out every listing's tier.
				$moved = (int) $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET custom_featured_image = %s WHERE id = %d AND (custom_featured_image IS NULL OR custom_featured_image = '')",
						$value,
						$listing_id
					)
				);
				++$state['counts'][ $moved > 0 ? 'owner_from_overrides' : 'overrides_dropped' ];
			} else {
				// A street-view link or a marker of the photo job: the
				// main-table value is kept current by the photo job.
				++$state['counts']['overrides_dropped'];
			}
			$listings[ $listing_id ] = $listing_id;
			$handled[]               = (int) $row->id;
			$state['cursor']         = (int) $row->id;
		}

		$state['counts']['overrides_deleted'] += (int) $wpdb->query( "DELETE FROM {$overrides} WHERE id IN (" . implode( ',', $handled ) . ')' );
		self::recompute_is_edited( array_values( $listings ) );
	}

	/**
	 * Mark listings as edited when they still have overrides or an own
	 * image, and as not edited otherwise.
	 *
	 * @param int[] $ids Listing IDs.
	 */
	private static function recompute_is_edited( $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
		if ( ! $ids ) {
			return;
		}
		$table     = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		$overrides = $wpdb->prefix . 'turnkeydir_listing_overrides';
		$list      = implode( ',', $ids );
		$edited    = array_map(
			'intval',
			array_merge(
				(array) $wpdb->get_col( "SELECT DISTINCT listing_id FROM {$overrides} WHERE listing_id IN ({$list})" ),
				(array) $wpdb->get_col( "SELECT id FROM {$table} WHERE id IN ({$list}) AND custom_featured_image IS NOT NULL AND custom_featured_image != ''" )
			)
		);
		$edited = array_values( array_unique( $edited ) );
		$plain  = array_values( array_diff( $ids, $edited ) );
		if ( $edited ) {
			$wpdb->query( "UPDATE {$table} SET is_edited = 1 WHERE id IN (" . implode( ',', $edited ) . ')' );
		}
		if ( $plain ) {
			$wpdb->query( "UPDATE {$table} SET is_edited = 0 WHERE id IN (" . implode( ',', $plain ) . ')' );
		}
	}

	/**
	 * Phase 3, one step: the stored tiers of 5,000 listing IDs, then
	 * listings added meanwhile and any still at 9.
	 *
	 * @param array $state Progress (by reference).
	 */
	private static function store_tiers( &$state ) {
		global $wpdb;
		if ( ! TURNKEYDIR_Listing_Image::has_tier_column() ) {
			self::next_phase( $state, 4 );
			return;
		}
		$table = $wpdb->prefix . TURNKEYDIR_TABLE_NAME;
		if ( (int) $state['max_id'] < 0 ) {
			$state['max_id'] = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
		}

		$from = (int) $state['cursor'];
		if ( $from >= (int) $state['max_id'] ) {
			$max = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
			if ( $max > (int) $state['max_id'] ) {
				$state['max_id'] = $max; // Listings added meanwhile.
				return;
			}
			$unknown = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$table} WHERE image_tier = " . TURNKEYDIR_Listing_Image::TIER_UNKNOWN . ' LIMIT ' . TURNKEYDIR_Listing_Image::UNKNOWN_BATCH ) );
			if ( $unknown ) {
				$changed                   = TURNKEYDIR_Listing_Image::touch( $unknown, false );
				$state['counts']['tiers'] += count( $changed );
				if ( $changed && count( $unknown ) >= TURNKEYDIR_Listing_Image::UNKNOWN_BATCH ) {
					return; // More may be left.
				}
			}
			self::log_counts( $state, 'tiers done' );
			self::next_phase( $state, 4 );
			return;
		}

		$upto = $from + self::RANGE;
		// 1,000 rows per query keeps memory low on small hosting plans.
		for ( $sub = $from; $sub < $upto; $sub += 1000 ) {
			$state['counts']['tiers'] += count( TURNKEYDIR_Listing_Image::fix_range( $sub, min( $sub + 1000, $upto ) ) );
		}
		$state['cursor'] = $upto;
	}

	/**
	 * Phase 4: mark the tiers ready, refresh caches, purge page caches once,
	 * stop a "Refresh Images" run left over from 3.1.3, log the counts.
	 *
	 * @param array $state Progress (by reference).
	 */
	private static function finish( &$state ) {
		update_option( TURNKEYDIR_Listing_Image::READY_OPTION, TURNKEYDIR_Listing_Image::has_tier_column() ? '1' : '0', true );

		// Images and the order of cards changed on many pages.
		if ( class_exists( 'TURNKEYDIR_Listing' ) ) {
			TURNKEYDIR_Listing::clear_related_cache();
		}
		TURNKEYDIR_Listing_Image::purge_all_pages();

		// The Settings > Mapillary "Refresh Images" run of 3.1.3 kept its
		// own markers in the street-view column; the background photo job
		// takes over.
		$queue = get_option( 'turnkeydir_mapillary_queue', array() );
		if ( is_array( $queue ) && isset( $queue['status'] ) && 'running' === $queue['status'] ) {
			$queue['status']  = 'stopped';
			$queue['updated'] = time();
			update_option( 'turnkeydir_mapillary_queue', $queue, false );
		}

		$state['phase']    = 'done';
		$state['finished'] = time();
		self::log_counts( $state, 'finished' );
		if ( class_exists( 'TURNKEYDIR_Migrator' ) ) {
			TURNKEYDIR_Migrator::log( '2.9', '3.0', 'success', self::summary_text( $state ) );
		}
	}

	/**
	 * What the update did, in one plain sentence for Health > Recent
	 * migrations (the detailed counts go to debug.log, see log_counts()).
	 *
	 * @param array $state Progress.
	 * @return string
	 */
	private static function summary_text( $state ) {
		$counts = wp_parse_args(
			(array) $state['counts'],
			array(
				'owner_from_street'    => 0,
				'photo_from_street'    => 0,
				'street_cleared'       => 0,
				'owner_overrides'      => 0,
				'owner_from_overrides' => 0,
				'photo_overrides'      => 0,
			)
		);
		$edits = (int) $counts['owner_overrides'] + (int) $counts['owner_from_overrides'] + (int) $counts['photo_overrides'];
		return sprintf(
			/* translators: 1: uploaded images, 2: other images, 3: links removed, 4: image edits, 5: seconds. Numbers stand alone after a colon, so no plural forms are needed. */
			__( 'Listing images sorted. Uploaded images moved to the listing\'s own image: %1$s. Other images moved to the imported photo: %2$s. Old links removed from the street-view column: %3$s. Image edits moved into the listing: %4$s. Seconds taken: %5$s.', 'turnkey-directories' ),
			number_format_i18n( (int) $counts['owner_from_street'] ),
			number_format_i18n( (int) $counts['photo_from_street'] ),
			number_format_i18n( (int) $counts['street_cleared'] ),
			number_format_i18n( $edits ),
			number_format_i18n( max( 0, time() - (int) $state['started'] ) )
		);
	}

	/**
	 * Go to the next phase.
	 *
	 * @param array $state Progress (by reference).
	 * @param int   $phase Phase.
	 */
	private static function next_phase( &$state, $phase ) {
		$state['phase']  = (int) $phase;
		$state['step']   = 0;
		$state['cursor'] = 0;
		$state['max_id'] = -1;
	}

	/**
	 * SQL: the street-view column holds something that is not the photo
	 * job's (not empty, not a marker, not a Mapillary or signed photo link).
	 * TURNKEYDIR_Listing_Image::street_column_kind() has the last word.
	 *
	 * @return string
	 */
	private static function legacy_sql() {
		return "mapillary_image_url IS NOT NULL AND mapillary_image_url NOT IN ('', '0', 'err', 'err2')"
			. " AND mapillary_image_url NOT LIKE '%mapillary.com%' AND mapillary_image_url NOT LIKE '%fbcdn.net%' AND mapillary_image_url NOT LIKE '%scontent%'";
	}

	/**
	 * Counts as one line.
	 *
	 * @param array $state Progress.
	 * @return string
	 */
	private static function counts_text( $state ) {
		$parts = array();
		foreach ( (array) $state['counts'] as $name => $count ) {
			$parts[] = $name . '=' . (int) $count;
		}
		$seconds = max( 0, time() - (int) $state['started'] );
		return implode( ', ', $parts ) . '; ' . $seconds . ' s since the start';
	}

	/**
	 * Log progress to debug.log (with TURNKEYDIR_DEBUG).
	 *
	 * @param array  $state Progress.
	 * @param string $what  What just happened.
	 */
	private static function log_counts( $state, $what ) {
		turnkeydir_debug_log( '[Images] One-time update, ' . $what . ': ' . self::counts_text( $state ) );
	}

	/**
	 * Take the lock (stale after 2 minutes).
	 *
	 * @return bool
	 */
	private static function lock() {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		if ( (int) get_option( self::LOCK ) > time() - 2 * MINUTE_IN_SECONDS ) {
			return false;
		}
		update_option( self::LOCK, time(), false );
		return true;
	}
}

add_action( 'admin_init', array( 'TURNKEYDIR_Image_Migration', 'admin_check' ) );
