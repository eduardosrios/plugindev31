<?php
/**
 * Minimal bounded PortalCove activity diagnostics.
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
 * Stores safe finite activity facts with exact-byte compare-and-swap.
 *
 * @since 0.1.0
 */
final class Pcov_ActivityLog {
	/**
	 * Current-site database connection.
	 *
	 * @var \wpdb
	 */
	private \wpdb $pcov_database;
	/**
	 * Shared actor authority.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current product authorization.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Fixed action => category registrations.
	 *
	 * @var array
	 */
	private array $pcov_actions;

	/**
	 * Binds a bounded finite action catalog; no arbitrary event payload can be stored.
	 *
	 * @since 0.1.0
	 * @param \wpdb              $database Current site's connection.
	 * @param Pcov_ActorResolver $actors Shared current actor issuer.
	 * @param Pcov_Policy        $policy Fresh operation policy.
	 * @param array              $actions Fixed pcov_ action => configuration|content|media|access|billing|integration category.
	 * @throws \InvalidArgumentException When a trusted action registration is invalid.
	 */
	public function __construct( \wpdb $database, Pcov_ActorResolver $actors, Pcov_Policy $policy, array $actions ) {
		foreach ( $actions as $action => $category ) {
			if ( ! is_string( $action ) || ! preg_match( '/^pcov_[a-z0-9_]{1,90}$/D', $action ) || ! in_array( $category, array( 'configuration', 'content', 'media', 'access', 'billing', 'integration' ), true ) ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove activity action.' );
			}
		}
		$this->pcov_database = $database;
		$this->pcov_actors   = $actors;
		$this->pcov_policy   = $policy;
		$this->pcov_actions  = $actions;
	}

	/**
	 * Records only an authorized administrator's fixed action and final safe status.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed trusted action key.
	 * @param string $status success|failure|pending status.
	 * @param string $nonce Native current-session nonce pcov_activity_record; trusted command integration only.
	 * @return array|\WP_Error Persisted revision or safe failure.
	 */
	public function pcov_record( string $action, string $status, string $nonce ): array|\WP_Error {
		$actor = $this->pcov_authorize( 'pcov_tool_run' );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( ! wp_verify_nonce( $nonce, 'pcov_activity_record' ) ) {
			return $this->pcov_error( 'pcov_invalid_nonce', 403 );
		}
		if ( ! isset( $this->pcov_actions[ $action ] ) || ! in_array( $status, array( 'success', 'failure', 'pending' ), true ) || ! is_int( $actor['user_id'] ?? null ) || $actor['user_id'] < 1 || $actor['user_id'] > 9007199254740991 ) {
			return $this->pcov_error( 'pcov_invalid_activity', 422 );
		}
		for ( $attempt = 0; $attempt < 3; ++$attempt ) {
			$current = $this->pcov_read();
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$next             = $current['value'];
			$next['events']   = $this->pcov_retained( $next );
			$next['events'][] = array(
				'actor_id' => $actor['user_id'],
				'action'   => $action,
				'category' => $this->pcov_actions[ $action ],
				'status'   => $status,
				'time'     => time(),
			);
			$next['events']   = array_slice( $next['events'], -500 );
			$saved            = $this->pcov_write( $current, $next );
			if ( ! is_wp_error( $saved ) || 'pcov_activity_conflict' !== $saved->get_error_code() ) {
				return $saved;
			}
		}
		return $this->pcov_error( 'pcov_activity_conflict', 409 );
	}

	/**
	 * Lists only retained safe facts, filtering before totals and pagination.
	 *
	 * @since 0.1.0
	 * @param array $query Optional search, category, page and per_page controls.
	 * @return array|\WP_Error Safe bounded page, current revision and retention.
	 */
	public function pcov_list( array $query = array() ): array|\WP_Error {
		$actor = $this->pcov_authorize( 'pcov_report_read' );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$search   = $query['search'] ?? '';
		$category = $query['category'] ?? '';
		$page     = $query['page'] ?? 1;
		$per_page = $query['per_page'] ?? 25;
		if ( array_diff( array_keys( $query ), array( 'search', 'category', 'page', 'per_page' ) ) || ! is_string( $search ) || strlen( $search ) > 96 || ! mb_check_encoding( $search, 'UTF-8' ) || ( '' !== $category && ! in_array( $category, array( 'configuration', 'content', 'media', 'access', 'billing', 'integration' ), true ) ) || ! is_int( $page ) || $page < 1 || $page > 500 || ! is_int( $per_page ) || $per_page < 1 || $per_page > 100 ) {
			return $this->pcov_error( 'pcov_invalid_activity_query', 422 );
		}
		$current = $this->pcov_read();
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$events = array();
		foreach ( array_reverse( $this->pcov_retained( $current['value'] ) ) as $event ) {
			if ( ( '' === $category || $category === $event['category'] ) && ( '' === $search || str_contains( strtolower( $event['action'] . ' ' . $event['actor_id'] ), strtolower( $search ) ) ) ) {
				$events[] = $event;
			}
		}
		return array(
			'revision'       => $current['value']['revision'],
			'retention_days' => $current['value']['retention_days'],
			'items'          => array_slice( $events, ( $page - 1 ) * $per_page, $per_page ),
			'total'          => count( $events ),
			'page'           => $page,
			'per_page'       => $per_page,
		);
	}

	/**
	 * Applies explicit retention or clears only this plugin's bounded diagnostic events.
	 *
	 * @since 0.1.0
	 * @param string $command retention|clear action.
	 * @param int    $expected_revision Exact displayed revision.
	 * @param int    $retention_days Explicit 7, 30 or 90 day retention.
	 * @param string $nonce Native session nonce pcov_activity_<command>.
	 * @return array|\WP_Error Persisted current revision.
	 */
	public function pcov_update( string $command, int $expected_revision, int $retention_days, string $nonce ): array|\WP_Error {
		$actor = $this->pcov_authorize( 'pcov_tool_run' );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( ! in_array( $command, array( 'retention', 'clear' ), true ) || ! wp_verify_nonce( $nonce, 'pcov_activity_' . $command ) ) {
			return $this->pcov_error( 'pcov_invalid_nonce', 403 );
		}
		if ( ! in_array( $retention_days, array( 7, 30, 90 ), true ) ) {
			return $this->pcov_error( 'pcov_invalid_retention', 422 );
		}
		$current = $this->pcov_read();
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( $expected_revision !== $current['value']['revision'] ) {
			return $this->pcov_error( 'pcov_activity_conflict', 409 );
		}
		$next = $current['value'];
		if ( 'retention' === $command ) {
			$next['retention_days'] = $retention_days;
		}
		$next['events'] = 'clear' === $command ? array() : $this->pcov_retained( $next );
		return $this->pcov_write( $current, $next );
	}

	/**
	 * Reads authoritative option bytes and rejects malformed or private extra keys.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Exact raw bytes and validated finite envelope.
	 */
	private function pcov_read(): array|\WP_Error {
		$raw = $this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $this->pcov_database->options, 'pcov_activity_log' ) );
		if ( '' !== $this->pcov_database->last_error ) {
			return $this->pcov_error( 'pcov_activity_unavailable', 503 );
		}
		if ( null === $raw ) {
			return array(
				'raw'   => null,
				'value' => array(
					'revision'       => 0,
					'retention_days' => 30,
					'events'         => array(),
				),
			);
		}
		$value = is_string( $raw ) ? json_decode( $raw, true, 8 ) : null;
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'revision', 'retention_days', 'events' ) ) || ! is_int( $value['revision'] ?? null ) || $value['revision'] < 1 || $value['revision'] >= 9007199254740991 || ! in_array( $value['retention_days'] ?? null, array( 7, 30, 90 ), true ) || ! is_array( $value['events'] ?? null ) || ! array_is_list( $value['events'] ) || count( $value['events'] ) > 500 ) {
			return $this->pcov_error( 'pcov_activity_unavailable', 503 );
		}
		foreach ( $value['events'] as $event ) {
			if ( ! is_array( $event ) || count( $event ) !== 5 || array_diff( array_keys( $event ), array( 'actor_id', 'action', 'category', 'status', 'time' ) ) || ! is_int( $event['actor_id'] ?? null ) || $event['actor_id'] < 1 || $event['actor_id'] > 9007199254740991 || ! is_string( $event['action'] ?? null ) || ! preg_match( '/^pcov_[a-z0-9_]{1,90}$/D', $event['action'] ) || ! in_array( $event['category'] ?? null, array( 'configuration', 'content', 'media', 'access', 'billing', 'integration' ), true ) || ! in_array( $event['status'] ?? null, array( 'success', 'failure', 'pending' ), true ) || ! is_int( $event['time'] ?? null ) || $event['time'] < 1 || $event['time'] > time() + 60 ) {
				return $this->pcov_error( 'pcov_activity_unavailable', 503 );
			}
		}
		return array(
			'raw'   => $raw,
			'value' => $value,
		);
	}

	/**
	 * Atomically persists exact prior bytes and invalidates native option caches.
	 *
	 * @since 0.1.0
	 * @param array $current Prior raw bytes and validated value.
	 * @param array $next Next validated service-produced envelope.
	 * @return array|\WP_Error Actual persisted revision.
	 */
	private function pcov_write( array $current, array $next ): array|\WP_Error {
		$next['revision'] = $current['value']['revision'] + 1;
		$encoded          = wp_json_encode( $next );
		if ( false === $encoded ) {
			return $this->pcov_error( 'pcov_activity_unavailable', 503 );
		}
		if ( null === $current['raw'] ) {
			$saved = $this->pcov_database->query( $this->pcov_database->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $this->pcov_database->options, 'pcov_activity_log', $encoded, 'off' ) );
		} else {
			$saved = $this->pcov_database->query( $this->pcov_database->prepare( 'UPDATE %i SET option_value = %s, autoload = %s WHERE option_name = %s AND BINARY option_value = BINARY %s', $this->pcov_database->options, $encoded, 'off', 'pcov_activity_log', $current['raw'] ) );
		}
		if ( false === $saved ) {
			return $this->pcov_error( 'pcov_activity_unavailable', 503 );
		}
		if ( 1 !== $saved ) {
			return $this->pcov_error( 'pcov_activity_conflict', 409 );
		}
		wp_cache_delete( 'pcov_activity_log', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return array(
			'revision'       => $next['revision'],
			'retention_days' => $next['retention_days'],
		);
	}

	/**
	 * Excludes expired entries before display or future persistence.
	 *
	 * @since 0.1.0
	 * @param array $value Validated stored envelope.
	 * @return array Retained safe events.
	 */
	private function pcov_retained( array $value ): array {
		$cutoff = time() - $value['retention_days'] * DAY_IN_SECONDS;
		return array_values( array_filter( $value['events'], static fn( array $event ): bool => $event['time'] >= $cutoff ) );
	}

	/**
	 * Rechecks both native capabilities and common product policy on every public entry.
	 *
	 * @since 0.1.0
	 * @param string $operation Fixed read or tool operation.
	 * @return array|\WP_Error Issuer-resolved actor or denial.
	 */
	private function pcov_authorize( string $operation ): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 );
		}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => 'activity',
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		return is_wp_error( $decision ) ? $decision : $actor;
	}

	/**
	 * Returns a safe failure without stored bytes or database information.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed diagnostic code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe error.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'Activity diagnostics could not be updated. Refresh and try again.', 'portalcove' ), array( 'status' => $status ) );
	}
}
