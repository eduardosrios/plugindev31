<?php
/**
 * Atomic private notification delivery records and claims.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Keeps delivery deduplication separate from source content/account persistence.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressNotificationRepository implements Pcov_NotificationRepository {
	/**
	 * Current-site database.
	 *
	 * @since 0.1.0
	 * @var \wpdb
	 */
	private \wpdb $pcov_db;
	/**
	 * Exact owned table.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	private string $pcov_table;
	/**
	 * Binds only the verified current-site connection.
	 *
	 * @since 0.1.0
	 * @param \wpdb $database Current connection.
	 */
	public function __construct( \wpdb $database ) {
		$this->pcov_db    = $database;
		$this->pcov_table = $database->prefix . 'pcov_notifications';
	}

	/**
	 * Inserts one immutable minimal envelope, or returns its existing exact delivery.
	 *
	 * @since 0.1.0
	 * @param array $validated_snapshot Minimal event/template/recipient references, never message bytes or links.
	 * @return array|\WP_Error Current notification with private dispatch references.
	 */
	public function pcov_insert_delivery( array $validated_snapshot ): array|\WP_Error {
		$valid = $this->pcov_validate_snapshot( $validated_snapshot );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$payload = wp_json_encode( $validated_snapshot['payload'] );
		$refs    = wp_json_encode( $validated_snapshot['recipient_ref'] );
		$now     = gmdate( 'Y-m-d H:i:s' );
		if ( false === $payload || false === $refs ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 );
		}

		$inserted = $this->pcov_db->query( $this->pcov_db->prepare( "INSERT INTO %i (event_key,delivery_key,channel,recipient_ref,payload_json,state,attempt_count,attempts_json,next_attempt_at,revision,created_at,updated_at) VALUES (%s,%s,'email',%s,%s,'queued',0,'[]',%s,1,%s,%s) ON DUPLICATE KEY UPDATE delivery_key=delivery_key", $this->pcov_table, $validated_snapshot['event_key'], $validated_snapshot['delivery_key'], $refs, $payload, $now, $now, $now ) );
		if ( false === $inserted ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}

		$row = $this->pcov_db->get_row( $this->pcov_db->prepare( 'SELECT * FROM %i WHERE delivery_key=%s', $this->pcov_table, $validated_snapshot['delivery_key'] ), ARRAY_A );
		if ( '' !== $this->pcov_db->last_error || null === $row ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		$notification = $this->pcov_decode( $row );
		if ( is_wp_error( $notification ) ) {
			return $notification;
		}
		if ( $notification['event_key'] !== $validated_snapshot['event_key'] || $notification['payload'] !== $validated_snapshot['payload'] || $notification['recipient_ref'] !== $validated_snapshot['recipient_ref'] ) {
			return $this->pcov_error( 'pcov_notification_delivery_conflict', 409 );
		}
		return $notification;
	}

	/**
	 * Publishes one event's validated intended envelopes atomically, without any transport calls.
	 *
	 * @since 0.1.0
	 * @param array $snapshots Bounded list of minimal reference snapshots.
	 * @return array|\WP_Error All current delivery records or a rolled-back failure.
	 */
	public function pcov_insert_batch( array $snapshots ): array|\WP_Error {
		if ( ! array_is_list( $snapshots ) || 100 < count( $snapshots ) ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 );
		}
		foreach ( $snapshots as $snapshot ) {
			if ( ! is_array( $snapshot ) ) {
				return $this->pcov_error( 'pcov_notification_invalid', 400 );
			}
			$valid = $this->pcov_validate_snapshot( $snapshot );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
		}
		if ( array() === $snapshots ) {
			return array();
		}
		if ( false === $this->pcov_db->query( 'START TRANSACTION' ) ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		$deliveries = array();
		foreach ( $snapshots as $snapshot ) {
			$delivery = $this->pcov_insert_delivery( $snapshot );
			if ( is_wp_error( $delivery ) ) {
				$this->pcov_db->query( 'ROLLBACK' );
				return $delivery;
			}
			$deliveries[] = $delivery;
		}
		if ( false === $this->pcov_db->query( 'COMMIT' ) ) {
			$this->pcov_db->query( 'ROLLBACK' );
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		return $deliveries;
	}

	/**
	 * Claims due rows atomically; expired sending claims become uncertain, never blind retries.
	 *
	 * @since 0.1.0
	 * @param int    $limit Bounded1..50 batch.
	 * @param string $worker_key Opaque server worker key.
	 * @return array|\WP_Error Claimed internal notification list.
	 */
	public function pcov_claim_deliveries( int $limit, string $worker_key ): array|\WP_Error {
		if ( 1 > $limit || 50 < $limit || ! $this->pcov_key( $worker_key ) ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 );
		}
		$recovered = $this->pcov_recover_stale();
		if ( is_wp_error( $recovered ) ) {
			return $recovered;
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		$ids = $this->pcov_db->get_col( $this->pcov_db->prepare( "SELECT id FROM %i WHERE state IN ('queued','retrying') AND next_attempt_at<=%s ORDER BY id ASC LIMIT %d", $this->pcov_table, $now, $limit ) );
		if ( '' !== $this->pcov_db->last_error ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		$claimed = array();
		foreach ( $ids as $id ) {
			$row = $this->pcov_claim_one( (int) $id, $worker_key );
			if ( is_wp_error( $row ) ) {
				if ( 'pcov_notification_claim_conflict' === $row->get_error_code() ) {
					continue;
				}
				return $row;
			}
			$claimed[] = $row;
		}
		return $claimed;
	}

	/**
	 * Claims one exact immediate/retry delivery without flushing unrelated queue work.
	 *
	 * @since 0.1.0
	 * @param int    $id Delivery ID.
	 * @param string $worker_key Fresh server worker identity.
	 * @return array|\WP_Error Exact claimed row or conflict.
	 */
	public function pcov_claim_one( int $id, string $worker_key ): array|\WP_Error {
		if ( 1 > $id || ! $this->pcov_key( $worker_key ) ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 );
		}
		$now     = gmdate( 'Y-m-d H:i:s' );
		$key     = wp_generate_uuid4();
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "UPDATE %i SET state='sending',claim_key=%s,claim_until=%s,revision=revision+1,updated_at=%s WHERE id=%d AND state IN ('queued','retrying') AND next_attempt_at<=%s", $this->pcov_table, $key, gmdate( 'Y-m-d H:i:s', time() + 900 ), $now, $id, $now ) );
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		if ( 1 !== $changed ) {
			return $this->pcov_error( 'pcov_notification_claim_conflict', 409 );
		}
		$row = $this->pcov_read_delivery( $id );
		if ( is_wp_error( $row ) || null === $row || $key !== $row['claim_key'] ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		return $row;
	}

	/**
	 * Finishes only the actual current claim and revision, with bounded safe attempt facts.
	 *
	 * @since 0.1.0
	 * @param int    $id Delivery ID.
	 * @param string $claim_key Exact persisted claim key.
	 * @param int    $expected_revision Current claimed revision.
	 * @param array  $attempt Safe outcome plus queue-enabled flag.
	 * @return array|\WP_Error Current delivery or conflict.
	 */
	public function pcov_finish_delivery( int $id, string $claim_key, int $expected_revision, array $attempt ): array|\WP_Error {
		if ( array_diff( array_keys( $attempt ), array( 'outcome', 'code', 'queue_enabled' ) ) || ! in_array( $attempt['outcome'] ?? null, array( 'accepted', 'failed', 'uncertain', 'cancelled' ), true ) || ! is_string( $attempt['code'] ?? null ) || ! preg_match( '/^pcov_[a-z0-9_]{1,90}$/D', $attempt['code'] ) || ! is_bool( $attempt['queue_enabled'] ?? null ) ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 );
		}
		$row = $this->pcov_read_delivery( $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( null === $row || 'sending' !== $row['state'] || $claim_key !== $row['claim_key'] || $row['revision'] !== $expected_revision ) {
			return $this->pcov_error( 'pcov_notification_claim_conflict', 409 );
		}
		$number = $row['attempt_count'] + ( 'cancelled' === $attempt['outcome'] ? 0 : 1 );
		if ( 4 < $number ) {
			return $this->pcov_error( 'pcov_notification_attempt_limit', 409 );
		}

		$state  = $attempt['outcome'];
		$next   = null;
		$delays = array( 120, 600, 1800 );
		if ( 'failed' === $state && $attempt['queue_enabled'] && 4 > $number ) {
			$state = 'retrying';
			$next  = gmdate( 'Y-m-d H:i:s', time() + $delays[ $number - 1 ] );
		}
		$attempts = $row['attempts'];
		if ( 'cancelled' !== $attempt['outcome'] ) {
			$attempts[] = array(
				'number'      => $number,
				'started_at'  => $row['updated_at'],
				'finished_at' => gmdate( 'Y-m-d H:i:s' ),
				'outcome'     => $attempt['outcome'],
				'code'        => $attempt['code'],
			);
		}
		$json = wp_json_encode( $attempts );
		if ( false === $json ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}

		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "UPDATE %i SET state=%s,attempt_count=%d,attempts_json=%s,next_attempt_at=NULLIF(%s,''),claim_key=NULL,claim_until=NULL,revision=revision+1,updated_at=%s WHERE id=%d AND state='sending' AND claim_key=%s AND revision=%d", $this->pcov_table, $state, $number, $json, $next ?? '', gmdate( 'Y-m-d H:i:s' ), $id, $claim_key, $expected_revision ) );
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		return 1 === $changed ? $this->pcov_read_delivery( $id ) : $this->pcov_error( 'pcov_notification_claim_conflict', 409 );
	}

	/**
	 * Reads internal dispatch references without granting caller authorization.
	 *
	 * @since 0.1.0
	 * @param int $id Delivery ID.
	 * @return array|null|\WP_Error Current internal row, absence or error.
	 */
	public function pcov_read_delivery( int $id ): array|null|\WP_Error {
		if ( 1 > $id || 9007199254740991 < $id ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 );
		}
		$row = $this->pcov_db->get_row( $this->pcov_db->prepare( 'SELECT * FROM %i WHERE id=%d', $this->pcov_table, $id ), ARRAY_A );
		if ( '' !== $this->pcov_db->last_error ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		return null === $row ? null : $this->pcov_decode( $row );
	}

	/**
	 * Lists only policy-scoped delivery DTOs, excluding private payloads and claims.
	 *
	 * @since 0.1.0
	 * @param array $scope Fresh policy scope.
	 * @param array $query Bounded page/per_page/state/event query.
	 * @return array|\WP_Error Page of minimized notification DTOs.
	 */
	public function pcov_list_deliveries( array $scope, array $query ): array|\WP_Error {
		$page     = array_key_exists( 'page', $query ) ? $query['page'] : 1;
		$size     = array_key_exists( 'per_page', $query ) ? $query['per_page'] : 20;
		$state    = array_key_exists( 'state', $query ) ? $query['state'] : '';
		$event    = array_key_exists( 'event_key', $query ) ? $query['event_key'] : '';
		$mode     = $scope['mode'] ?? 'none';
		$ids      = array_key_exists( 'subject_ids', $scope ) ? $scope['subject_ids'] : array();
		$excluded = array_key_exists( 'excluded_ids', $scope ) ? $scope['excluded_ids'] : array();
		$filtered = array_key_exists( 'recipient_refs', $query );
		$refs     = $filtered ? $query['recipient_refs'] : array();
		if ( 'notification' !== ( $scope['resource_kind'] ?? null ) || ! in_array( $mode, array( 'none', 'ids', 'policy' ), true ) || ( 'policy' === $mode && 'pcov_all_notifications' !== ( $scope['predicate_key'] ?? null ) ) || ! is_int( $page ) || 1 > $page || 100000 < $page || ! is_int( $size ) || 1 > $size || 100 < $size || array_diff( array_keys( $query ), array( 'page', 'per_page', 'state', 'event_key', 'recipient_refs' ) ) || ! is_string( $state ) || ( '' !== $state && ! in_array( $state, self::pcov_states(), true ) ) || ! is_string( $event ) || 191 < strlen( $event ) || ! $this->pcov_ids( $ids ) || ! $this->pcov_ids( $excluded ) || ! is_array( $refs ) || ! array_is_list( $refs ) || 1000 < count( $refs ) ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 ); }
		foreach ( $refs as $ref ) {
			if ( ! is_array( $ref ) || array_diff( array_keys( $ref ), array( 'kind', 'id' ) ) || ! in_array( $ref['kind'] ?? null, array( 'user', 'subject', 'configured' ), true ) || ( 'user' === $ref['kind'] && ( ! is_int( $ref['id'] ?? null ) || 1 > $ref['id'] || 9007199254740991 < $ref['id'] ) ) || ( 'user' !== $ref['kind'] && ( ! is_string( $ref['id'] ?? null ) || 1 !== preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $ref['id'] ) ) ) ) {
				return $this->pcov_error( 'pcov_notification_invalid', 400 ); }
		}
		$empty = array(
			'items'    => array(),
			'total'    => 0,
			'page'     => $page,
			'per_page' => $size,
		);
		if ( 'none' === $mode || ( 'ids' === $mode && array() === $ids ) || ( $filtered && array() === $refs ) ) {
			return $empty; }
		$recipient_json = wp_json_encode( $refs );
		if ( false === $recipient_json ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 ); }
		// The stored envelope has at most fifty references across To, CC and BCC.
		// A fixed bounded SQL relation compares complete kind/id objects before both count and pagination.
		$args  = array( $this->pcov_table, 'policy' === $mode ? 1 : 0, implode( ',', $ids ), implode( ',', $excluded ), $state, $state, $event, $event, $filtered ? 'filter' : '', $recipient_json, $recipient_json, $recipient_json );
		$count = $this->pcov_db->get_var( $this->pcov_db->prepare( "SELECT COUNT(*) FROM %i AS pcov_delivery WHERE (%d=1 OR FIND_IN_SET(CAST(id AS CHAR),%s)>0) AND FIND_IN_SET(CAST(id AS CHAR),%s)=0 AND (%s='' OR state=%s) AND (%s='' OR event_key=%s) AND (%s='' OR EXISTS (SELECT 1 FROM (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) AS pcov_units CROSS JOIN (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4) AS pcov_tens WHERE JSON_CONTAINS(%s,JSON_EXTRACT(pcov_delivery.recipient_ref,CONCAT('$.to[',pcov_units.n+10*pcov_tens.n,']'))) OR JSON_CONTAINS(%s,JSON_EXTRACT(pcov_delivery.recipient_ref,CONCAT('$.cc[',pcov_units.n+10*pcov_tens.n,']'))) OR JSON_CONTAINS(%s,JSON_EXTRACT(pcov_delivery.recipient_ref,CONCAT('$.bcc[',pcov_units.n+10*pcov_tens.n,']')))))", $args ) );
		if ( '' !== $this->pcov_db->last_error ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 ); }
		$rows = $this->pcov_db->get_results( $this->pcov_db->prepare( "SELECT pcov_delivery.* FROM %i AS pcov_delivery WHERE (%d=1 OR FIND_IN_SET(CAST(id AS CHAR),%s)>0) AND FIND_IN_SET(CAST(id AS CHAR),%s)=0 AND (%s='' OR state=%s) AND (%s='' OR event_key=%s) AND (%s='' OR EXISTS (SELECT 1 FROM (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) AS pcov_units CROSS JOIN (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4) AS pcov_tens WHERE JSON_CONTAINS(%s,JSON_EXTRACT(pcov_delivery.recipient_ref,CONCAT('$.to[',pcov_units.n+10*pcov_tens.n,']'))) OR JSON_CONTAINS(%s,JSON_EXTRACT(pcov_delivery.recipient_ref,CONCAT('$.cc[',pcov_units.n+10*pcov_tens.n,']'))) OR JSON_CONTAINS(%s,JSON_EXTRACT(pcov_delivery.recipient_ref,CONCAT('$.bcc[',pcov_units.n+10*pcov_tens.n,']'))))) ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $size, ( $page - 1 ) * $size ) ) ), ARRAY_A );
		if ( '' !== $this->pcov_db->last_error ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 ); }
		$items = array();
		foreach ( $rows as $row ) {
			$item = $this->pcov_decode( $row );
			if ( is_wp_error( $item ) ) {
				return $item;
			} unset( $item['payload'], $item['claim_key'], $item['updated_at'] );
			$items[] = $item; }
		return array(
			'items'    => $items,
			'total'    => (int) $count,
			'page'     => $page,
			'per_page' => $size,
		);
	}

	/**
	 * Deletes one exact authorized terminal delivery without changing its source operation journal.
	 *
	 * @since 0.1.0
	 * @param int   $id Exact selected delivery ID.
	 * @param int   $expected_revision Current positive revision.
	 * @param array $scope Current notification list scope, rechecked by the management service.
	 * @return array|\WP_Error Minimal deletion receipt or current scope/state/revision refusal.
	 */
	public function pcov_delete_delivery( int $id, int $expected_revision, array $scope ): array|\WP_Error {
		$mode     = $scope['mode'] ?? 'none';
		$ids      = array_key_exists( 'subject_ids', $scope ) ? $scope['subject_ids'] : array();
		$excluded = array_key_exists( 'excluded_ids', $scope ) ? $scope['excluded_ids'] : array();
		if ( 1 > $id || 9007199254740991 < $id || 1 > $expected_revision || 9007199254740991 < $expected_revision || 'notification' !== ( $scope['resource_kind'] ?? null ) || ! in_array( $mode, array( 'none', 'ids', 'policy' ), true ) || ( 'policy' === $mode && 'pcov_all_notifications' !== ( $scope['predicate_key'] ?? null ) ) || ! $this->pcov_ids( $ids ) || ! $this->pcov_ids( $excluded ) ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 ); }
		if ( 'none' === $mode || in_array( $id, $excluded, true ) || ( 'ids' === $mode && ! in_array( $id, $ids, true ) ) ) {
			return $this->pcov_error( 'pcov_notification_forbidden', 403 ); }
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "DELETE FROM %i WHERE id=%d AND revision=%d AND state IN ('accepted','failed','cancelled') AND (%d=1 OR FIND_IN_SET(CAST(id AS CHAR),%s)>0) AND FIND_IN_SET(CAST(id AS CHAR),%s)=0", $this->pcov_table, $id, $expected_revision, 'policy' === $mode ? 1 : 0, implode( ',', $ids ), implode( ',', $excluded ) ) );
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 ); }
		return 1 === $changed ? array(
			'id'       => $id,
			'revision' => $expected_revision,
			'state'    => 'deleted',
		) : $this->pcov_error( 'pcov_notification_claim_conflict', 409 );
	}

	/**
	 * Removes at most one bounded batch of exact terminal rows older than thirty days.
	 *
	 * @since 0.1.0
	 * @param array  $scope Currently authorized notification scope.
	 * @param string $cutoff Exact UTC cutoff, never later than the thirty-day retention boundary.
	 * @param int    $limit Bounded1..100 batch size.
	 * @return array|\WP_Error Exact deleted IDs and conflicts; no source operation is removed.
	 */
	public function pcov_cleanup_deliveries( array $scope, string $cutoff, int $limit ): array|\WP_Error {
		$date     = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $cutoff, new \DateTimeZone( 'UTC' ) );
		$mode     = $scope['mode'] ?? 'none';
		$ids      = array_key_exists( 'subject_ids', $scope ) ? $scope['subject_ids'] : array();
		$excluded = array_key_exists( 'excluded_ids', $scope ) ? $scope['excluded_ids'] : array();
		if ( false === $date || $date->format( 'Y-m-d H:i:s' ) !== $cutoff || $cutoff > gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) || 1 > $limit || 100 < $limit || 'notification' !== ( $scope['resource_kind'] ?? null ) || ! in_array( $mode, array( 'none', 'ids', 'policy' ), true ) || ( 'policy' === $mode && 'pcov_all_notifications' !== ( $scope['predicate_key'] ?? null ) ) || ! $this->pcov_ids( $ids ) || ! $this->pcov_ids( $excluded ) ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 ); }
		$result = array(
			'deleted'   => array(),
			'conflicts' => array(),
			'selected'  => 0,
		);
		if ( 'none' === $mode || ( 'ids' === $mode && array() === $ids ) ) {
			return $result; }
		$rows = $this->pcov_db->get_results( $this->pcov_db->prepare( "SELECT id,revision FROM %i WHERE state IN ('accepted','failed','cancelled') AND updated_at<%s AND (%d=1 OR FIND_IN_SET(CAST(id AS CHAR),%s)>0) AND FIND_IN_SET(CAST(id AS CHAR),%s)=0 ORDER BY id ASC LIMIT %d", $this->pcov_table, $cutoff, 'policy' === $mode ? 1 : 0, implode( ',', $ids ), implode( ',', $excluded ), $limit ), ARRAY_A );
		if ( '' !== $this->pcov_db->last_error ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 ); }
		$result['selected'] = count( $rows );
		foreach ( $rows as $row ) {
			$deleted = $this->pcov_delete_delivery( (int) $row['id'], (int) $row['revision'], $scope );
			if ( is_wp_error( $deleted ) ) {
				if ( 'pcov_notification_claim_conflict' !== $deleted->get_error_code() ) {
					return $deleted;
				} $result['conflicts'][] = (int) $row['id'];
			} else {
				$result['deleted'][] = $deleted; }
		}
		return $result;
	}

	/**
	 * Exposes conservative stale-claim maintenance without duplicating recovery SQL.
	 *
	 * @since 0.1.0
	 * @return true|\WP_Error Recovery result; every expired sending claim remains non-replayable uncertainty.
	 */
	public function pcov_recover_stale_deliveries(): true|\WP_Error {
		return $this->pcov_recover_stale();
	}

	/**
	 * Cancels only unsent finite states at the current revision.
	 *
	 * @since 0.1.0
	 * @param int $id Delivery ID.
	 * @param int $expected_revision Current revision.
	 * @return array|\WP_Error Cancelled row or conflict; accepted/sending/uncertain never overwritten.
	 */
	public function pcov_cancel_delivery( int $id, int $expected_revision ): array|\WP_Error {
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "UPDATE %i SET state='cancelled',next_attempt_at=NULL,revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d AND state IN ('queued','retrying','failed')", $this->pcov_table, gmdate( 'Y-m-d H:i:s' ), $id, $expected_revision ) );
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		return 1 === $changed ? $this->pcov_read_delivery( $id ) : $this->pcov_error( 'pcov_notification_claim_conflict', 409 );
	}

	/**
	 * Makes an explicitly failed delivery due once, without resetting its attempt ceiling.
	 *
	 * @since 0.1.0
	 * @param int $id Delivery ID.
	 * @param int $expected_revision Fresh failed revision.
	 * @return array|\WP_Error Retry-ready row or conflict.
	 */
	public function pcov_retry_delivery( int $id, int $expected_revision ): array|\WP_Error {
		$now     = gmdate( 'Y-m-d H:i:s' );
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "UPDATE %i SET state='retrying',next_attempt_at=%s,revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d AND state='failed' AND attempt_count<4", $this->pcov_table, $now, $now, $id, $expected_revision ) );
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		return 1 === $changed ? $this->pcov_read_delivery( $id ) : $this->pcov_error( 'pcov_notification_claim_conflict', 409 );
	}

	/**
	 * Marks expired possible handoffs uncertain without automatic replay.
	 *
	 * @since 0.1.0
	 * @return true|\WP_Error Actual recovery outcome.
	 */
	private function pcov_recover_stale(): true|\WP_Error {
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "UPDATE %i SET state='uncertain',claim_key=NULL,claim_until=NULL,next_attempt_at=NULL,revision=revision+1,updated_at=%s WHERE state='sending' AND claim_until<=%s", $this->pcov_table, gmdate( 'Y-m-d H:i:s' ), gmdate( 'Y-m-d H:i:s' ) ) );
		return false === $changed ? $this->pcov_error( 'pcov_notification_storage', 503 ) : true;
	}

	/**
	 * Verifies that private outbox storage contains references only, never message/secret bytes.
	 *
	 * @since 0.1.0
	 * @param array $snapshot Candidate internal snapshot.
	 * @return true|\WP_Error Valid shape or refusal.
	 */
	private function pcov_validate_snapshot( array $snapshot ): true|\WP_Error {
		if ( array_diff( array_keys( $snapshot ), array( 'event_key', 'delivery_key', 'channel', 'recipient_ref', 'payload' ) ) || 'email' !== ( $snapshot['channel'] ?? null ) || ! is_string( $snapshot['event_key'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $snapshot['event_key'] ) || ! is_string( $snapshot['delivery_key'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $snapshot['delivery_key'] ) || ! is_array( $snapshot['recipient_ref'] ?? null ) || ! is_array( $snapshot['payload'] ?? null ) ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 );
		}
		$payload = $snapshot['payload'];
		if ( array_diff( array_keys( $payload ), array( 'event', 'template_id', 'template_revision' ) ) || ! is_array( $payload['event'] ?? null ) || ! is_int( $payload['template_id'] ?? null ) || 1 > $payload['template_id'] || ! is_int( $payload['template_revision'] ?? null ) || 1 > $payload['template_revision'] ) {
			return $this->pcov_error( 'pcov_notification_private_payload', 400 );
		}
		$event      = $payload['event'];
		$event_keys = array( 'key', 'name', 'operation_id', 'actor_key', 'target', 'occurred_at', 'form_id', 'form_revision' );
		if ( array_diff( array_keys( $event ), $event_keys ) || array_diff( $event_keys, array_keys( $event ) ) || $event['key'] !== $snapshot['event_key'] || ! is_string( $event['name'] ) || ! preg_match( '/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]{0,63}$/D', $event['name'] ) || ! $this->pcov_key( $event['operation_id'] ) || ! is_string( $event['actor_key'] ) || ! preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $event['actor_key'] ) || ! is_array( $event['target'] ) || array_diff( array_keys( $event['target'] ), array( 'kind', 'id', 'revision' ) ) || ! is_string( $event['target']['kind'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_]{0,47}$/D', $event['target']['kind'] ) || ( ! is_int( $event['target']['id'] ?? null ) && ! is_string( $event['target']['id'] ?? null ) ) || ( is_int( $event['target']['id'] ) && 1 > $event['target']['id'] ) || ( is_string( $event['target']['id'] ) && ! preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $event['target']['id'] ) ) || ! array_key_exists( 'revision', $event['target'] ) || ( null !== $event['target']['revision'] && ( ! is_int( $event['target']['revision'] ) || 1 > $event['target']['revision'] ) ) || ! is_string( $event['occurred_at'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:Z|\+00:00)?$/D', $event['occurred_at'] ) || ( null !== $event['form_id'] && ( ! is_int( $event['form_id'] ) || 1 > $event['form_id'] ) ) || ( null !== $event['form_revision'] && ( ! is_int( $event['form_revision'] ) || 1 > $event['form_revision'] ) ) ) {
			return $this->pcov_error( 'pcov_notification_private_payload', 400 );
		}

		$refs = $snapshot['recipient_ref'];
		if ( array_diff( array_keys( $refs ), array( 'to', 'cc', 'bcc' ) ) || ! isset( $refs['to'], $refs['cc'], $refs['bcc'] ) ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 );
		}
		$total = 0;
		foreach ( $refs as $list ) {
			if ( ! is_array( $list ) || ! array_is_list( $list ) ) {
				return $this->pcov_error( 'pcov_notification_invalid', 400 );
			}
			foreach ( $list as $ref ) {
				if ( ! is_array( $ref ) || array_diff( array_keys( $ref ), array( 'kind', 'id' ) ) || ! in_array( $ref['kind'] ?? null, array( 'user', 'subject', 'configured' ), true ) || ! isset( $ref['id'] ) || ( 'user' === $ref['kind'] && ( ! is_int( $ref['id'] ) || 1 > $ref['id'] ) ) || ( 'user' !== $ref['kind'] && ( ! is_string( $ref['id'] ) || ! preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $ref['id'] ) ) ) ) {
						return $this->pcov_error( 'pcov_notification_private_payload', 400 );
				}
				++$total;
			}
		}
		return 0 < $total && 50 >= $total && array() !== $refs['to'] ? true : $this->pcov_error( 'pcov_notification_invalid', 400 );
	}

	/**
	 * Decodes only a valid stored minimal envelope and bounded attempt history.
	 *
	 * @since 0.1.0
	 * @param array $row Native database row.
	 * @return array|\WP_Error Internal notification DTO or corrupt-storage error.
	 */
	private function pcov_decode( array $row ): array|\WP_Error {
		foreach ( array( 'recipient_ref', 'payload_json', 'attempts_json' ) as $key ) {
			if ( ! is_string( $row[ $key ] ?? null ) || 65536 < strlen( $row[ $key ] ) ) {
				return $this->pcov_error( 'pcov_notification_storage', 503 );
			}
		}
		foreach ( array( 'id', 'revision', 'attempt_count' ) as $key ) {
			if ( ! isset( $row[ $key ] ) || ( ! is_string( $row[ $key ] ) && ! is_int( $row[ $key ] ) ) || ! preg_match( '/^(?:0|[1-9][0-9]{0,15})$/D', (string) $row[ $key ] ) || 9007199254740991 < (int) $row[ $key ] ) {
				return $this->pcov_error( 'pcov_notification_storage', 503 );
			}
		}

		try {
			$refs     = json_decode( $row['recipient_ref'], true, 16, JSON_THROW_ON_ERROR );
			$payload  = json_decode( $row['payload_json'], true, 16, JSON_THROW_ON_ERROR );
			$attempts = json_decode( $row['attempts_json'], true, 16, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $error ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		if ( ! is_array( $refs ) || ! is_array( $payload ) || ! is_array( $attempts ) || ! array_is_list( $attempts ) || 4 < count( $attempts ) || ! in_array( $row['state'] ?? null, self::pcov_states(), true ) || ! isset( $row['id'], $row['revision'], $row['attempt_count'] ) || 1 > (int) $row['id'] || 1 > (int) $row['revision'] || count( $attempts ) !== (int) $row['attempt_count'] ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}

		foreach ( $attempts as $index => $attempt ) {
			if ( ! is_array( $attempt ) || array_diff( array_keys( $attempt ), array( 'number', 'started_at', 'finished_at', 'outcome', 'code' ) ) || ( $attempt['number'] ?? null ) !== $index + 1 || ! in_array( $attempt['outcome'] ?? null, array( 'accepted', 'failed', 'uncertain' ), true ) || ! is_string( $attempt['code'] ?? null ) || ! preg_match( '/^pcov_[a-z0-9_]{1,90}$/D', $attempt['code'] ) || ! is_string( $attempt['started_at'] ?? null ) || ! is_string( $attempt['finished_at'] ?? null ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $attempt['started_at'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $attempt['finished_at'] ) ) {
				return $this->pcov_error( 'pcov_notification_storage', 503 );
			}
		}
		$snapshot = array(
			'event_key'     => $row['event_key'],
			'delivery_key'  => $row['delivery_key'],
			'channel'       => $row['channel'],
			'recipient_ref' => $refs,
			'payload'       => $payload,
		);
		$valid    = $this->pcov_validate_snapshot( $snapshot );
		if ( is_wp_error( $valid ) ) {
			return $this->pcov_error( 'pcov_notification_storage', 503 );
		}
		return array_merge(
			$snapshot,
			array(
				'id'              => (int) $row['id'],
				'state'           => $row['state'],
				'attempt_count'   => (int) $row['attempt_count'],
				'attempts'        => $attempts,
				'next_attempt_at' => $row['next_attempt_at'],
				'revision'        => (int) $row['revision'],
				'claim_key'       => $row['claim_key'],
				'updated_at'      => $row['updated_at'],
			)
		);
	}

	/**
	 * Checks bounded native identifier collections.
	 *
	 * @since 0.1.0
	 * @param mixed $ids Policy IDs.
	 * @return bool Whether every exact identifier is positive.
	 */
	private function pcov_ids( mixed $ids ): bool {
		if ( ! is_array( $ids ) || ! array_is_list( $ids ) || 1000 < count( $ids ) ) {
			return false;
		}
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || 1 > $id || 9007199254740991 < $id ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Checks opaque server-issued operation/worker keys.
	 *
	 * @since 0.1.0
	 * @param mixed $key Candidate key.
	 * @return bool Whether its exact representation is valid.
	 */
	private function pcov_key( mixed $key ): bool {
		return is_string( $key ) && 1 === preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $key );
	}

	/**
	 * Returns the finite shared delivery states.
	 *
	 * @since 0.1.0
	 * @return string[] Actual delivery states.
	 */
	private static function pcov_states(): array {
		return array( 'queued', 'sending', 'retrying', 'accepted', 'failed', 'cancelled', 'uncertain' );
	}

	/**
	 * Returns a safe failure without SQL, addresses or payload bytes.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed safe code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe error.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The notification delivery record is unavailable.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
