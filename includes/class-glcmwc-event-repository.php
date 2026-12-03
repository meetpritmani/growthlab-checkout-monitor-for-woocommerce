<?php
/**
 * Every database query the plugin runs.
 *
 * Custom tables are used because the dashboard aggregates thousands of rows;
 * the direct-query sniffs are expected here and nowhere else.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Data access for events and issues.
 *
 * @since 1.0.0
 */
final class GLCMWC_Event_Repository {

	/**
	 * Transient prefix for cached dashboard data.
	 */
	const CACHE_PREFIX = 'glcmwc_dash_';

	/**
	 * Allowed sources.
	 *
	 * @var string[]
	 */
	const SOURCES = array( 'validation', 'payment', 'store_api', 'order_failed', 'js', 'notice' );

	/**
	 * Allowed issue statuses.
	 *
	 * @var string[]
	 */
	const STATUSES = array( 'open', 'resolved', 'ignored' );


	/**
	 * Insert one event and update its issue.
	 *
	 * @param array $event Event fields; see the events table.
	 * @return int Inserted ID, 0 on failure.
	 */
	public static function insert( array $event ) {
		global $wpdb;

		$now     = gmdate( 'Y-m-d H:i:s' );
		$data    = array(
			'created_at'    => $now,
			'attempt_id'    => substr( (string) $event['attempt_id'], 0, 32 ),
			'session_hash'  => substr( (string) $event['session_hash'], 0, 64 ),
			'fingerprint'   => (string) $event['fingerprint'],
			'source'        => (string) $event['source'],
			'checkout_type' => substr( (string) $event['checkout_type'], 0, 10 ),
			'gateway'       => substr( (string) $event['gateway'], 0, 100 ),
			'error_code'    => substr( (string) $event['error_code'], 0, 100 ),
			'message'       => (string) $event['message'],
			'cart_total'    => (float) $event['cart_total'],
			'currency'      => substr( (string) $event['currency'], 0, 3 ),
			'items_count'   => min( 65535, absint( $event['items_count'] ) ),
			'customer_type' => 'registered' === $event['customer_type'] ? 'registered' : 'guest',
			'page_path'     => substr( (string) $event['page_path'], 0, 255 ),
			'browser'       => substr( (string) $event['browser'], 0, 50 ),
		);
		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%s', '%d', '%s', '%s', '%s' );

		if ( ! empty( $event['order_id'] ) ) {
			$data['order_id'] = absint( $event['order_id'] );
			$formats[]        = '%d';
		}

		if ( ! empty( $event['user_id'] ) ) {
			$data['user_id'] = absint( $event['user_id'] );
			$formats[]       = '%d';
		}

		$ok = $wpdb->insert( GLCMWC_Install::events_table(), $data, $formats );

		if ( false === $ok ) {
			return 0;
		}

		$id = (int) $wpdb->insert_id;

		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (fingerprint, source, error_code, sample_message, first_seen, last_seen, event_count, status)
				VALUES (%s, %s, %s, %s, %s, %s, 1, %s)
				ON DUPLICATE KEY UPDATE
					sample_message = VALUES(sample_message),
					last_seen = VALUES(last_seen),
					event_count = event_count + 1,
					status = IF(status = %s, %s, status)',
				GLCMWC_Install::issues_table(),
				$data['fingerprint'],
				$data['source'],
				$data['error_code'],
				$data['message'],
				$now,
				$now,
				'open',
				'resolved',
				'open'
			)
		);

		self::flush_cache();

		return $id;
	}

	/**
	 * Whether the same session logged the same message recently.
	 *
	 * @param string $session_hash Session hash.
	 * @param string $message      Cleaned message.
	 * @param int    $seconds      Look-back window.
	 * @return bool
	 */
	public static function has_recent_duplicate( $session_hash, $message, $seconds ) {
		global $wpdb;

		$since = gmdate( 'Y-m-d H:i:s', time() - absint( $seconds ) );

		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE session_hash = %s AND created_at >= %s AND message = %s LIMIT 1',
				GLCMWC_Install::events_table(),
				$session_hash,
				$since,
				$message
			)
		);

		return null !== $found;
	}

	/**
	 * Whether an event already exists for an order in this request window.
	 *
	 * @param int $order_id Order ID.
	 * @param int $seconds  Look-back window.
	 * @return bool
	 */
	public static function has_recent_order_event( $order_id, $seconds ) {
		global $wpdb;

		$since = gmdate( 'Y-m-d H:i:s', time() - absint( $seconds ) );

		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE order_id = %d AND created_at >= %s LIMIT 1',
				GLCMWC_Install::events_table(),
				$order_id,
				$since
			)
		);

		return null !== $found;
	}

	/**
	 * Mark a session's open failures, and any failures on the order itself, as recovered.
	 *
	 * @param string $session_hash Session hash, may be empty.
	 * @param int    $order_id     The successful order.
	 * @param int    $window       Seconds to look back.
	 * @return int Rows updated.
	 */
	public static function mark_recovered( $session_hash, $order_id, $window ) {
		global $wpdb;

		$since = gmdate( 'Y-m-d H:i:s', time() - absint( $window ) );

		$rows = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET recovered_order_id = %d
				WHERE recovered_order_id IS NULL AND created_at >= %s AND ( ( session_hash = %s AND session_hash <> %s ) OR order_id = %d )',
				GLCMWC_Install::events_table(),
				$order_id,
				$since,
				(string) $session_hash,
				'',
				$order_id
			)
		);

		if ( $rows ) {
			self::flush_cache();
		}

		return (int) $rows;
	}

	/**
	 * Headline numbers for the dashboard.
	 *
	 * @param int $days Range in days (1 = last 24 hours).
	 * @return array
	 */
	public static function summary( $days ) {
		global $wpdb;

		$key    = self::CACHE_PREFIX . 'summary_' . absint( $days );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$since  = self::since( $days );
		$events = GLCMWC_Install::events_table();
		$issues = GLCMWC_Install::issues_table();

		$by_currency = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT a.currency, COUNT(*) AS attempts, SUM(a.rec) AS recovered_attempts,
					SUM(CASE WHEN a.rec = 0 THEN a.total ELSE 0 END) AS lost,
					SUM(CASE WHEN a.rec = 1 THEN a.total ELSE 0 END) AS recovered
				FROM (
					SELECT e.attempt_id, MAX(e.currency) AS currency, MAX(e.cart_total) AS total,
						MAX(CASE WHEN e.recovered_order_id IS NULL THEN 0 ELSE 1 END) AS rec
					FROM %i e
					WHERE e.created_at >= %s AND e.source <> %s
						AND e.fingerprint NOT IN ( SELECT i.fingerprint FROM %i i WHERE i.status = %s )
					GROUP BY e.attempt_id
				) a
				GROUP BY a.currency',
				$events,
				$since,
				'js',
				$issues,
				'ignored'
			),
			ARRAY_A
		);

		$by_source = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT source, COUNT(DISTINCT attempt_id) AS attempts FROM %i
				WHERE created_at >= %s AND fingerprint NOT IN ( SELECT fingerprint FROM %i WHERE status = %s )
				GROUP BY source ORDER BY attempts DESC',
				$events,
				$since,
				$issues,
				'ignored'
			),
			ARRAY_A
		);

		$by_gateway = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT gateway, COUNT(DISTINCT attempt_id) AS attempts FROM %i
				WHERE created_at >= %s AND source <> %s AND gateway <> %s
					AND fingerprint NOT IN ( SELECT fingerprint FROM %i WHERE status = %s )
				GROUP BY gateway ORDER BY attempts DESC LIMIT 6',
				$events,
				$since,
				'js',
				'',
				$issues,
				'ignored'
			),
			ARRAY_A
		);

		$result = array(
			'attempts'           => 0,
			'recovered_attempts' => 0,
			'lost'               => array(),
			'recovered'          => array(),
			'by_source'          => is_array( $by_source ) ? $by_source : array(),
			'by_gateway'         => is_array( $by_gateway ) ? $by_gateway : array(),
		);

		foreach ( (array) $by_currency as $row ) {
			$currency                         = '' !== $row['currency'] ? $row['currency'] : get_woocommerce_currency();
			$result['attempts']              += (int) $row['attempts'];
			$result['recovered_attempts']    += (int) $row['recovered_attempts'];
			$result['lost'][ $currency ]      = ( isset( $result['lost'][ $currency ] ) ? $result['lost'][ $currency ] : 0 ) + (float) $row['lost'];
			$result['recovered'][ $currency ] = ( isset( $result['recovered'][ $currency ] ) ? $result['recovered'][ $currency ] : 0 ) + (float) $row['recovered'];
		}

		set_transient( $key, $result, 5 * MINUTE_IN_SECONDS );

		return $result;
	}

	/**
	 * Failed and recovered attempts per bucket, in the site's time zone.
	 *
	 * @param int $days Range in days; 1 gives hourly buckets, more gives daily.
	 * @return array<string, array{failed:int, recovered:int}> Keyed by bucket label (Y-m-d or Y-m-d H).
	 */
	public static function series( $days ) {
		global $wpdb;

		$key    = self::CACHE_PREFIX . 'series_' . absint( $days );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$offset = (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
		$hourly = 1 === absint( $days );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT b.bucket, COUNT(*) AS failed, SUM(b.rec) AS recovered FROM (
					SELECT e.attempt_id,
						IF( %d = 1, DATE_FORMAT( DATE_ADD( MIN(e.created_at), INTERVAL %d SECOND ), %s ), DATE( DATE_ADD( MIN(e.created_at), INTERVAL %d SECOND ) ) ) AS bucket,
						MAX(CASE WHEN e.recovered_order_id IS NULL THEN 0 ELSE 1 END) AS rec
					FROM %i e
					WHERE e.created_at >= %s AND e.source <> %s
						AND e.fingerprint NOT IN ( SELECT i.fingerprint FROM %i i WHERE i.status = %s )
					GROUP BY e.attempt_id
				) b GROUP BY b.bucket',
				$hourly ? 1 : 0,
				$offset,
				'%Y-%m-%d %H',
				$offset,
				GLCMWC_Install::events_table(),
				self::since( $days ),
				'js',
				GLCMWC_Install::issues_table(),
				'ignored'
			),
			ARRAY_A
		);

		$found = array();
		foreach ( (array) $rows as $row ) {
			$found[ $row['bucket'] ] = array(
				'failed'    => (int) $row['failed'],
				'recovered' => (int) $row['recovered'],
			);
		}

		// Fill empty buckets so the chart has a continuous axis.
		$series = array();
		$now    = time() + $offset;
		$steps  = $hourly ? 24 : absint( $days );
		$step   = $hourly ? HOUR_IN_SECONDS : DAY_IN_SECONDS;
		$format = $hourly ? 'Y-m-d H' : 'Y-m-d';

		for ( $i = $steps - 1; $i >= 0; $i-- ) {
			$label            = gmdate( $format, $now - $i * $step );
			$series[ $label ] = isset( $found[ $label ] ) ? $found[ $label ] : array(
				'failed'    => 0,
				'recovered' => 0,
			);
		}

		set_transient( $key, $series, 5 * MINUTE_IN_SECONDS );

		return $series;
	}

	/**
	 * Count failed checkout attempts (not JS errors) since a time.
	 *
	 * @param string $since_gmt MySQL datetime, UTC.
	 * @return int
	 */
	public static function attempts_since( $since_gmt ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(DISTINCT attempt_id) FROM %i
				WHERE created_at >= %s AND source <> %s
					AND fingerprint NOT IN ( SELECT fingerprint FROM %i WHERE status = %s )',
				GLCMWC_Install::events_table(),
				$since_gmt,
				'js',
				GLCMWC_Install::issues_table(),
				'ignored'
			)
		);
	}

	/**
	 * Issues first seen after a time, still open.
	 *
	 * @param string $since_gmt MySQL datetime, UTC.
	 * @return array[]
	 */
	public static function new_issues_since( $since_gmt ) {
		global $wpdb;

		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE first_seen > %s AND status = %s ORDER BY first_seen ASC LIMIT 20',
				GLCMWC_Install::issues_table(),
				$since_gmt,
				'open'
			),
			ARRAY_A
		);
	}

	/**
	 * Issues with counts and lost revenue, for the Issues table and the dashboard.
	 *
	 * @param array $args status, per_page, page, orderby, order.
	 * @return array{rows: array[], total: int}
	 */
	public static function query_issues( array $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status'   => 'open',
				'per_page' => 20,
				'page'     => 1,
				'orderby'  => 'last_seen',
				'order'    => 'DESC',
			)
		);

		$orderby = in_array( $args['orderby'], array( 'last_seen', 'first_seen', 'event_count', 'lost' ), true ) ? $args['orderby'] : 'last_seen';
		$order   = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';
		$status  = in_array( $args['status'], self::STATUSES, true ) ? $args['status'] : '';
		$limit   = max( 1, absint( $args['per_page'] ) );
		$offset  = ( max( 1, absint( $args['page'] ) ) - 1 ) * $limit;

		$issues = GLCMWC_Install::issues_table();
		$events = GLCMWC_Install::events_table();

		// Sorting goes through placeholders so the SQL stays static: one CASE per column and direction.
		$sort = $orderby . '_' . strtolower( $order );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.*, COALESCE(l.lost, 0) AS lost, COALESCE(l.currency, '') AS currency
				FROM %i i
				LEFT JOIN (
					SELECT a.fingerprint, SUM(a.total) AS lost, MAX(a.currency) AS currency FROM (
						SELECT fingerprint, attempt_id, MAX(cart_total) AS total, MAX(currency) AS currency
						FROM %i WHERE recovered_order_id IS NULL AND source <> %s
						GROUP BY fingerprint, attempt_id
					) a GROUP BY a.fingerprint
				) l ON l.fingerprint = i.fingerprint
				WHERE ( %s = '' OR i.status = %s )
				ORDER BY
					CASE WHEN %s = 'last_seen_asc' THEN i.last_seen END ASC,
					CASE WHEN %s = 'last_seen_desc' THEN i.last_seen END DESC,
					CASE WHEN %s = 'first_seen_asc' THEN i.first_seen END ASC,
					CASE WHEN %s = 'first_seen_desc' THEN i.first_seen END DESC,
					CASE WHEN %s = 'event_count_asc' THEN i.event_count END ASC,
					CASE WHEN %s = 'event_count_desc' THEN i.event_count END DESC,
					CASE WHEN %s = 'lost_asc' THEN COALESCE(l.lost, 0) END ASC,
					CASE WHEN %s = 'lost_desc' THEN COALESCE(l.lost, 0) END DESC,
					i.last_seen DESC
				LIMIT %d OFFSET %d",
				$issues,
				$events,
				'js',
				$status,
				$status,
				$sort,
				$sort,
				$sort,
				$sort,
				$sort,
				$sort,
				$sort,
				$sort,
				$limit,
				$offset
			),
			ARRAY_A
		);

		$total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM %i i WHERE ( %s = '' OR i.status = %s )", $issues, $status, $status )
		);

		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * One issue by fingerprint.
	 *
	 * @param string $fingerprint Fingerprint.
	 * @return array|null
	 */
	public static function get_issue( $fingerprint ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE fingerprint = %s', GLCMWC_Install::issues_table(), $fingerprint ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Count issues per status.
	 *
	 * @return array<string, int>
	 */
	public static function issue_status_counts() {
		global $wpdb;

		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', GLCMWC_Install::issues_table() ),
			ARRAY_A
		);
		$counts = array_fill_keys( self::STATUSES, 0 );

		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] = (int) $row['n'];
			}
		}

		return $counts;
	}

	/**
	 * Change the status of several issues.
	 *
	 * @param string[] $fingerprints Fingerprints.
	 * @param string   $status       New status.
	 * @return int Rows changed.
	 */
	public static function set_issue_status( array $fingerprints, $status ) {
		global $wpdb;

		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return 0;
		}

		$fingerprints = array_values( array_filter( $fingerprints, array( __CLASS__, 'is_fingerprint' ) ) );

		if ( empty( $fingerprints ) ) {
			return 0;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $fingerprints ), '%s' ) );

		// $placeholders is a run of %s built above; every value is passed to prepare().
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$rows = $wpdb->query(
			$wpdb->prepare( "UPDATE %i SET status = %s WHERE fingerprint IN ( {$placeholders} )", array_merge( array( GLCMWC_Install::issues_table(), $status ), $fingerprints ) )
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		self::flush_cache();

		return (int) $rows;
	}

	/**
	 * Events for the log, filtered and paginated.
	 *
	 * @param array $args days, source, gateway, checkout_type, status, fingerprint, session, per_page, page, order.
	 * @return array{rows: array[], total: int}
	 */
	public static function query_events( array $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'days'          => 7,
				'source'        => '',
				'gateway'       => '',
				'checkout_type' => '',
				'status'        => '',
				'fingerprint'   => '',
				'session'       => '',
				'per_page'      => 25,
				'page'          => 1,
				'order'         => 'DESC',
			)
		);

		$values = self::event_values( $args );
		$order  = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';
		$limit  = max( 1, absint( $args['per_page'] ) );
		$offset = ( max( 1, absint( $args['page'] ) ) - 1 ) * $limit;
		$table  = GLCMWC_Install::events_table();

		// Values are passed as one array, which the placeholder counter cannot read.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE created_at >= %s
					AND ( %s = '' OR source = %s )
					AND ( %s = '' OR gateway = %s )
					AND ( %s = '' OR checkout_type = %s )
					AND ( %s = '' OR ( %s = 'recovered' AND recovered_order_id IS NOT NULL ) OR ( %s = 'lost' AND recovered_order_id IS NULL ) )
					AND ( %s = '' OR fingerprint = %s )
					AND ( %s = '' OR session_hash = %s )
				ORDER BY
					CASE WHEN %s = 'ASC' THEN created_at END ASC,
					CASE WHEN %s = 'ASC' THEN id END ASC,
					created_at DESC,
					id DESC
				LIMIT %d OFFSET %d",
				array_merge( array( $table ), $values, array( $order, $order, $limit, $offset ) )
			),
			ARRAY_A
		);
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE created_at >= %s
					AND ( %s = '' OR source = %s )
					AND ( %s = '' OR gateway = %s )
					AND ( %s = '' OR checkout_type = %s )
					AND ( %s = '' OR ( %s = 'recovered' AND recovered_order_id IS NOT NULL ) OR ( %s = 'lost' AND recovered_order_id IS NULL ) )
					AND ( %s = '' OR fingerprint = %s )
					AND ( %s = '' OR session_hash = %s )",
				array_merge( array( $table ), $values )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Every event matching the filters, for CSV export, in batches.
	 *
	 * @param array    $args     Same filters as query_events().
	 * @param callable $callback Receives each batch of rows.
	 * @return void
	 */
	public static function each_event( array $args, $callback ) {
		$page = 1;

		do {
			$args['page']     = $page;
			$args['per_page'] = 500;
			$result           = self::query_events( $args );

			if ( ! empty( $result['rows'] ) ) {
				call_user_func( $callback, $result['rows'] );
			}

			++$page;
			$fetched = count( $result['rows'] );
		} while ( 500 === $fetched && $page <= 200 );
	}

	/**
	 * Distinct gateways seen, for the filter dropdown.
	 *
	 * @return string[]
	 */
	public static function gateways() {
		global $wpdb;

		return (array) $wpdb->get_col(
			$wpdb->prepare( 'SELECT DISTINCT gateway FROM %i WHERE gateway <> %s ORDER BY gateway LIMIT 50', GLCMWC_Install::events_table(), '' )
		);
	}

	/**
	 * Events for one personal-data request.
	 *
	 * @param int $user_id User ID.
	 * @param int $page    1-based page.
	 * @param int $limit   Rows per page.
	 * @return array[]
	 */
	public static function events_for_user( $user_id, $page, $limit ) {
		global $wpdb;

		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d',
				GLCMWC_Install::events_table(),
				$user_id,
				$limit,
				( max( 1, $page ) - 1 ) * $limit
			),
			ARRAY_A
		);
	}

	/**
	 * Delete a batch of a user's events.
	 *
	 * @param int $user_id User ID.
	 * @param int $limit   Batch size.
	 * @return int Rows deleted.
	 */
	public static function delete_for_user( $user_id, $limit ) {
		global $wpdb;

		$rows = $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d LIMIT %d', GLCMWC_Install::events_table(), $user_id, $limit )
		);

		self::flush_cache();

		return (int) $rows;
	}

	/**
	 * Delete events older than the cutoff, in batches, then orphaned issues.
	 *
	 * @param string $cutoff_gmt  MySQL datetime, UTC.
	 * @param int    $batch       Rows per DELETE.
	 * @param int    $max_batches Safety cap per run.
	 * @return int Events deleted.
	 */
	public static function purge( $cutoff_gmt, $batch = 1000, $max_batches = 50 ) {
		global $wpdb;

		$deleted = 0;

		for ( $i = 0; $i < $max_batches; $i++ ) {
			$rows = (int) $wpdb->query(
				$wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT %d', GLCMWC_Install::events_table(), $cutoff_gmt, $batch )
			);

			$deleted += $rows;

			if ( $rows < $batch ) {
				break;
			}
		}

		$wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', GLCMWC_Install::issues_table(), $cutoff_gmt )
		);

		self::flush_cache();

		return $deleted;
	}

	/**
	 * Drop both tables. Used by uninstall only.
	 *
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', GLCMWC_Install::events_table() ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', GLCMWC_Install::issues_table() ) );
	}

	/**
	 * Clear every cached dashboard result.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		foreach ( array( 1, 7, 30 ) as $days ) {
			delete_transient( self::CACHE_PREFIX . 'summary_' . $days );
			delete_transient( self::CACHE_PREFIX . 'series_' . $days );
		}
	}

	/**
	 * Start of a range as a UTC MySQL datetime.
	 *
	 * @param int $days Days back.
	 * @return string
	 */
	public static function since( $days ) {
		return gmdate( 'Y-m-d H:i:s', time() - max( 1, absint( $days ) ) * DAY_IN_SECONDS );
	}

	/**
	 * Whether a string looks like a fingerprint.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_fingerprint( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $value );
	}

	/**
	 * Values for the event log WHERE clause, in placeholder order. An empty string switches a filter off.
	 *
	 * @param array $args Filters.
	 * @return array
	 */
	private static function event_values( array $args ) {
		$source  = in_array( $args['source'], self::SOURCES, true ) ? $args['source'] : '';
		$gateway = sanitize_key( (string) $args['gateway'] );
		$type    = in_array( $args['checkout_type'], array( 'classic', 'block' ), true ) ? $args['checkout_type'] : '';
		$status  = in_array( $args['status'], array( 'recovered', 'lost' ), true ) ? $args['status'] : '';
		$finger  = self::is_fingerprint( $args['fingerprint'] ) ? $args['fingerprint'] : '';
		$session = is_string( $args['session'] ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $args['session'] ) ? $args['session'] : '';

		return array(
			self::since( $args['days'] ),
			$source,
			$source,
			$gateway,
			$gateway,
			$type,
			$type,
			$status,
			$status,
			$status,
			$finger,
			$finger,
			$session,
			$session,
		);
	}
}
