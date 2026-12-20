<?php
/**
 * Owner-scoped notification queue settings and bounded delivery management.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Reuses the actual event dispatcher and durable outbox without storing message content.
 *
 * @since 0.1.0
 */
final class Pcov_Queue {
	/**
	 * Shared revisioned notifications settings.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Actual notification outbox.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressNotificationRepository
	 */
	private Pcov_WordPressNotificationRepository $pcov_deliveries;
	/**
	 * Existing unique dispatch/management service.
	 *
	 * @since 0.1.0
	 * @var Pcov_NotificationService
	 */
	private Pcov_NotificationService $pcov_notifications;
	/**
	 * Current saved policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Actual management journal.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Finite trusted operation context issuer.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_context;
	/**
	 * Current authorized recipient search resolver.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_recipient_finder;
	/**
	 * Current authorized human recipient labels.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_recipient_labels;

	/**
	 * Binds actual durable services and finite read-only recipient callbacks.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository            $definitions Existing notifications settings.
	 * @param Pcov_WordPressNotificationRepository $deliveries Actual outbox repository.
	 * @param Pcov_NotificationService             $notifications Existing event dispatcher.
	 * @param Pcov_Policy                          $policy Current policy.
	 * @param Pcov_OperationRepository             $operations Actual management journal.
	 * @param callable                             $context_issuer Trusted actor/operation/target/facts context issuer.
	 * @param callable|null                        $recipient_finder Optional. Current actor/search to exact reference list; no truncated result.
	 * @param callable|null                        $recipient_labels Optional. Current actor/references to authorized plain label list.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_WordPressNotificationRepository $deliveries, Pcov_NotificationService $notifications, Pcov_Policy $policy, Pcov_OperationRepository $operations, callable $context_issuer, ?callable $recipient_finder = null, ?callable $recipient_labels = null ) {
		$this->pcov_definitions      = $definitions;
		$this->pcov_deliveries       = $deliveries;
		$this->pcov_notifications    = $notifications;
		$this->pcov_policy           = $policy;
		$this->pcov_operations       = $operations;
		$this->pcov_context          = \Closure::fromCallable( $context_issuer );
		$this->pcov_recipient_finder = null === $recipient_finder ? null : \Closure::fromCallable( $recipient_finder );
		$this->pcov_recipient_labels = null === $recipient_labels ? null : \Closure::fromCallable( $recipient_labels );
	}

	/**
	 * Returns honest finite customer delivery labels, including ambiguous work.
	 *
	 * @since 0.1.0
	 * @return array<string,string> Actual outbox status labels.
	 */
	public static function pcov_states(): array {
		return array(
			'queued'    => __( 'Queued', 'portalcove' ),
			'sending'   => __( 'Sending', 'portalcove' ),
			'retrying'  => __( 'Retrying', 'portalcove' ),
			'accepted'  => __( 'Accepted', 'portalcove' ),
			'failed'    => __( 'Failed', 'portalcove' ),
			'uncertain' => __( 'Uncertain', 'portalcove' ),
			'cancelled' => __( 'Cancelled', 'portalcove' ),
		);
	}

	/**
	 * Returns current authorized queue settings and fixed delivery safety limits.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-issued owner actor.
	 * @param array $context Current root-issued settings context.
	 * @return array|\WP_Error Safe current settings or access/storage refusal.
	 */
	public function pcov_settings( array $actor, array $context ): array|\WP_Error {
		$owner = $this->pcov_owner( $actor );
		if ( is_wp_error( $owner ) ) {
			return $owner; }
		$snapshot = $this->pcov_definitions->pcov_get_settings( 'notifications' );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot; }
		if ( ! is_int( $snapshot['revision'] ?? null ) || 0 > $snapshot['revision'] || ! is_array( $snapshot['values'] ?? null ) || ( array_key_exists( 'queue_enabled', $snapshot['values'] ) && ! is_bool( $snapshot['values']['queue_enabled'] ) ) ) {
			return self::pcov_error( 'pcov_delivery_settings', 503 ); }
		$target  = array(
			'kind'     => 'definition',
			'id'       => null,
			'type'     => 'notifications',
			'revision' => $snapshot['revision'],
		);
		$allowed = $this->pcov_decision( $actor, 'pcov_settings_save', $target, $context );
		return is_wp_error( $allowed ) ? $allowed : array(
			'revision'       => $snapshot['revision'],
			'enabled'        => true === ( $snapshot['values']['queue_enabled'] ?? false ),
			'max_attempts'   => 4,
			'retry_minutes'  => array( 2, 10, 30 ),
			'stale_minutes'  => 15,
			'retention_days' => 30,
		);
	}

	/**
	 * Saves only the explicit queue opt-in using the actual protected CAS envelope.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner actor.
	 * @param bool  $enabled Explicit queue opt-in; false preserves immediate new-notice delivery.
	 * @param int   $expected_revision Current shown notifications revision.
	 * @param array $context Root-issued settings context after nonce verification.
	 * @return array|\WP_Error Safe saved state or unchanged refusal.
	 */
	public function pcov_save( array $actor, bool $enabled, int $expected_revision, array $context ): array|\WP_Error {
		$owner = $this->pcov_owner( $actor );
		if ( is_wp_error( $owner ) ) {
			return $owner; }
		if ( 0 > $expected_revision ) {
			return self::pcov_error( 'pcov_delivery_revision', 409 ); }
		$target  = array(
			'kind'     => 'definition',
			'id'       => null,
			'type'     => 'notifications',
			'revision' => $expected_revision,
		);
		$allowed = $this->pcov_decision( $actor, 'pcov_settings_save', $target, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		$saved = $this->pcov_definitions->pcov_cas_settings(
			'notifications',
			array(
				'values'         => array( 'queue_enabled' => $enabled ),
				'secret_updates' => array(),
				'clear_secrets'  => array(),
			),
			$expected_revision
		);
		return is_wp_error( $saved ) ? $saved : array(
			'revision' => $saved['revision'],
			'enabled'  => $enabled,
		);
	}

	/**
	 * Lists accurately filtered current delivery rows without exposing internal payload or claims.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner actor.
	 * @param array $query Exact page/per_page/state/recipient query.
	 * @return array|\WP_Error Safe current page or explicit unavailable dependency/error.
	 */
	public function pcov_list( array $actor, array $query ): array|\WP_Error {
		$owner = $this->pcov_owner( $actor );
		if ( is_wp_error( $owner ) ) {
			return $owner; }
		$page   = array_key_exists( 'page', $query ) ? $query['page'] : 1;
		$size   = array_key_exists( 'per_page', $query ) ? $query['per_page'] : 20;
		$state  = array_key_exists( 'state', $query ) ? $query['state'] : '';
		$search = array_key_exists( 'recipient', $query ) ? $query['recipient'] : '';
		if ( array_diff( array_keys( $query ), array( 'page', 'per_page', 'state', 'recipient' ) ) || ! is_int( $page ) || 1 > $page || 100000 < $page || ! is_int( $size ) || 1 > $size || 100 < $size || ! is_string( $state ) || ( '' !== $state && ! array_key_exists( $state, self::pcov_states() ) ) || ! is_string( $search ) || 200 < strlen( $search ) || 1 !== preg_match( '//u', $search ) || preg_match( '/[\r\n\x00]/', $search ) ) {
			return self::pcov_error( 'pcov_delivery_query', 400 ); }
		$scope = $this->pcov_scope( $actor );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		if ( 'none' === $scope['mode'] || ( 'ids' === $scope['mode'] && array() === $scope['subject_ids'] ) ) {
			return array(
				'items'    => array(),
				'total'    => 0,
				'page'     => $page,
				'per_page' => $size,
			); }
		if ( null === $this->pcov_recipient_labels ) {
			return self::pcov_error( 'pcov_delivery_recipients_unavailable', 503 ); }
		$native = array(
			'page'     => $page,
			'per_page' => $size,
			'state'    => $state,
		);
		if ( '' !== trim( $search ) ) {
			if ( null === $this->pcov_recipient_finder ) {
				return self::pcov_error( 'pcov_delivery_recipients_unavailable', 503 ); }
			$refs = ( $this->pcov_recipient_finder )( $actor, trim( $search ) );
			if ( is_wp_error( $refs ) ) {
				return $refs; }
			if ( ! is_array( $refs ) || ! array_is_list( $refs ) || 1000 < count( $refs ) ) {
				return self::pcov_error( 'pcov_delivery_recipients_unavailable', 503 ); }
			$native['recipient_refs'] = $refs;
		}
		$result = $this->pcov_notifications->pcov_list( $actor, $native );
		if ( is_wp_error( $result ) ) {
			return $result; }
		$items = array(); foreach ( $result['items'] as $row ) {
			$labels = ( $this->pcov_recipient_labels )( $actor, $row['recipient_ref'] );
			if ( is_wp_error( $labels ) ) {
				return $labels; }
			if ( ! is_array( $labels ) || ! array_is_list( $labels ) || 50 < count( $labels ) ) {
				return self::pcov_error( 'pcov_delivery_recipients_unavailable', 503 ); }
			foreach ( $labels as $label ) {
				if ( ! is_string( $label ) || 320 < strlen( $label ) || 1 !== preg_match( '//u', $label ) || preg_match( '/[\r\n\x00]/', $label ) ) {
					return self::pcov_error( 'pcov_delivery_recipients_unavailable', 503 ); }
			}
			$attempts = array();
			foreach ( $row['attempts'] as $attempt ) {
				$attempts[] = array(
					'number'      => $attempt['number'],
					'started_at'  => $attempt['started_at'],
					'finished_at' => $attempt['finished_at'],
					'outcome'     => $attempt['outcome'],
					'message'     => self::pcov_diagnostic( $attempt['code'] ),
				); }
			$items[] = array(
				'id'              => $row['id'],
				'revision'        => $row['revision'],
				'state'           => $row['state'],
				'recipients'      => $labels,
				'attempt_count'   => $row['attempt_count'],
				'attempts'        => $attempts,
				'next_attempt_at' => $row['next_attempt_at'],
				'can_retry'       => 'failed' === $row['state'] && 4 > $row['attempt_count'],
				'can_cancel'      => in_array( $row['state'], array( 'queued', 'retrying', 'failed' ), true ),
				'can_delete'      => in_array( $row['state'], array( 'accepted', 'failed', 'cancelled' ), true ),
			);
		}
		return array(
			'items'    => $items,
			'total'    => $result['total'],
			'page'     => $result['page'],
			'per_page' => $result['per_page'],
		);
	}

	/**
	 * Requests one existing definite-failure retry without resetting the four-attempt ceiling.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner actor.
	 * @param int   $id Exact selected notification.
	 * @param array $context Root-issued recipient/record-bound retry context and expected revision.
	 * @return array|\WP_Error Actual current result; accepted/uncertain/in-flight cannot retry.
	 */
	public function pcov_retry( array $actor, int $id, array $context ): array|\WP_Error {
		$owner = $this->pcov_owner( $actor );
		return is_wp_error( $owner ) ? $owner : $this->pcov_notifications->pcov_retry( $actor, $id, $context );
	}

	/**
	 * Cancels an exact unsent record through the existing current-policy service.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner actor.
	 * @param int   $id Exact selected notification.
	 * @param array $context Root-issued cancellation context and expected revision.
	 * @return array|\WP_Error Actual cancellation result or safe refusal.
	 */
	public function pcov_cancel( array $actor, int $id, array $context ): array|\WP_Error {
		$owner = $this->pcov_owner( $actor );
		return is_wp_error( $owner ) ? $owner : $this->pcov_notifications->pcov_cancel( $actor, $id, $context );
	}

	/**
	 * Deletes one exact selected terminal record without deleting its source journal.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner actor.
	 * @param int   $id Exact notification ID.
	 * @param array $context Root-issued cancellation authority and current expected revision.
	 * @return array|\WP_Error Cached or new safe deletion receipt.
	 */
	public function pcov_delete( array $actor, int $id, array $context ): array|\WP_Error {
		return $this->pcov_remove(
			$actor,
			array(
				array(
					'id'       => $id,
					'revision' => $context['expected_revision'] ?? null,
				),
			),
			$context,
			'delete'
		);
	}

	/**
	 * Clears only an explicit bounded selection, never an implicit whole log.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner actor.
	 * @param array $selection Exact selected id/revision pairs, at most one hundred.
	 * @param array $context Root-issued cancellation authority and unique management key.
	 * @return array|\WP_Error Cached or new exact deletion/conflict receipt.
	 */
	public function pcov_clear( array $actor, array $selection, array $context ): array|\WP_Error {
		return $this->pcov_remove( $actor, $selection, $context, 'clear' );
	}

	/**
	 * Runs one thirty-day retention batch only under actual worker authority.
	 *
	 * @since 0.1.0
	 * @param array $actor Current trusted worker actor.
	 * @param int   $limit Optional. Exact bounded batch, default100.
	 * @return array|\WP_Error Terminal cleanup result without deleting uncertain or source records.
	 */
	public function pcov_cleanup( array $actor, int $limit = 100 ): array|\WP_Error {
		if ( 1 > $limit || 100 < $limit ) {
			return self::pcov_error( 'pcov_delivery_limit', 400 ); }
		$target  = array(
			'kind'     => 'notification',
			'id'       => null,
			'type'     => 'email',
			'revision' => null,
		);
		$context = ( $this->pcov_context )( $actor, 'pcov_notification_work', $target, array( 'delivery_management_action' => 'retention' ) );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$allowed = $this->pcov_decision( $actor, 'pcov_notification_work', $target, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		$scope = array(
			'resource_kind' => 'notification',
			'mode'          => 'policy',
			'predicate_key' => 'pcov_all_notifications',
			'subject_ids'   => array(),
			'excluded_ids'  => array(),
		);
		return $this->pcov_deliveries->pcov_cleanup_deliveries( $scope, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), $limit );
	}

	/**
	 * Projects fixed safe diagnostic text without printing arbitrary transport output.
	 *
	 * @since 0.1.0
	 * @param string $code Stored finite internal outcome code.
	 * @return string Plain translatable customer guidance.
	 */
	public static function pcov_diagnostic( string $code ): string {
		return match ( $code ) {
			'pcov_email_transport_accepted', 'pcov_notification_transport_accepted' => __( 'Accepted by the mail transport. Check the recipient inbox separately.', 'portalcove' ),
			'pcov_email_transport_disabled', 'pcov_notification_disabled' => __( 'Email delivery or this notification was disabled.', 'portalcove' ),
			'pcov_email_transport_setup', 'pcov_notification_transport_unconfigured' => __( 'Email delivery needs configuration. Review Email delivery settings.', 'portalcove' ),
			'pcov_email_transport_uncertain', 'pcov_notification_handoff_uncertain' => __( 'Handoff is uncertain. Review the transport and inbox before taking another action.', 'portalcove' ),
			'pcov_notification_source_unavailable', 'pcov_notification_recipient_revoked', 'pcov_notification_authority_revoked' => __( 'The source, recipient or permission is no longer available. The notice was cancelled.', 'portalcove' ),
			default => __( 'A delivery outcome was recorded. Review email settings and the current delivery state.', 'portalcove' ),
		};
	}

	/**
	 * Applies an exact authorized terminal selection with a durable management receipt.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current owner actor.
	 * @param array  $selection Exact bounded id/revision list.
	 * @param array  $context Root-issued cancellation operation context.
	 * @param string $action Fixed internal delete or clear action; never taken from a request.
	 * @return array|\WP_Error Durable exact result or safe unreconciled failure.
	 */
	private function pcov_remove( array $actor, array $selection, array $context, string $action ): array|\WP_Error {
		$owner = $this->pcov_owner( $actor );
		if ( is_wp_error( $owner ) ) {
			return $owner; }
		if ( ! array_is_list( $selection ) || array() === $selection || 100 < count( $selection ) || 'pcov_notification_cancel' !== ( $context['operation'] ?? null ) ) {
			return self::pcov_error( 'pcov_delivery_selection', 400 ); }
		$ids = array(); foreach ( $selection as $item ) {
			if ( ! is_array( $item ) || array_diff( array_keys( $item ), array( 'id', 'revision' ) ) || ! is_int( $item['id'] ?? null ) || 1 > $item['id'] || 9007199254740991 < $item['id'] || ! is_int( $item['revision'] ?? null ) || 1 > $item['revision'] || 9007199254740991 < $item['revision'] || in_array( $item['id'], $ids, true ) ) {
				return self::pcov_error( 'pcov_delivery_selection', 400 ); }
			$ids[] = $item['id'];
		}
		$scope = $this->pcov_scope( $actor );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		foreach ( $ids as $id ) {
			if ( ! $this->pcov_in_scope( $scope, $id ) ) {
				return self::pcov_error( 'pcov_delivery_forbidden', 403 ); }
		}
		$journal_target = array(
			'kind'     => 'notification',
			'id'       => 'selection',
			'type'     => 'email',
			'revision' => null,
		);
		$receipt        = $this->pcov_operations->pcov_claim_operation(
			$actor,
			$context,
			$journal_target,
			array(
				'action'    => $action,
				'selection' => $selection,
			)
		);
		if ( is_wp_error( $receipt ) ) {
			return $receipt; }
		if ( 'completed' === $receipt['state'] ) {
			return $receipt['result']; }
		$deleted   = array();
		$conflicts = array();
		foreach ( $selection as $item ) {
			$row = $this->pcov_deliveries->pcov_read_delivery( $item['id'] );
			if ( is_wp_error( $row ) ) {
				return $row; }
			if ( null === $row || $row['revision'] !== $item['revision'] || ! in_array( $row['state'], array( 'accepted', 'failed', 'cancelled' ), true ) ) {
				$conflicts[] = array(
					'id'   => $item['id'],
					'code' => 'pcov_delivery_changed',
				);
				continue; }
			$target       = array(
				'kind'     => 'notification',
				'id'       => $row['id'],
				'type'     => 'email',
				'revision' => $row['revision'],
			);
			$facts        = array(
				'delivery_management_action' => $action,
				'source_context'             => $context,
				'expected_revision'          => $row['revision'],
			);
			$item_context = ( $this->pcov_context )( $actor, 'pcov_notification_cancel', $target, $facts );
			if ( is_wp_error( $item_context ) ) {
				return $item_context; }
			$allowed = $this->pcov_decision( $actor, 'pcov_notification_cancel', $target, $item_context );
			if ( is_wp_error( $allowed ) ) {
				return $allowed; }
			$removed = $this->pcov_deliveries->pcov_delete_delivery( $row['id'], $row['revision'], $scope );
			if ( is_wp_error( $removed ) ) {
				if ( 'pcov_notification_claim_conflict' !== $removed->get_error_code() ) {
					return $removed;
				} $conflicts[] = array(
					'id'   => $row['id'],
					'code' => 'pcov_delivery_changed',
				);
			} else {
				$deleted[] = $removed; }
		}
		$result = array(
			'operation_id' => $receipt['operation_id'],
			'effect'       => array() === $deleted ? 'unchanged' : 'deleted',
			'resource'     => $journal_target,
			'state'        => array() === $conflicts ? 'completed' : 'partial',
			'data'         => array(
				'deleted'   => $deleted,
				'conflicts' => $conflicts,
			),
			'warnings'     => array(),
		);
		unset( $result['resource']['type'] );
		$completed = $this->pcov_operations->pcov_complete_operation( $receipt['operation_id'], $receipt['revision'], $result );
		return is_wp_error( $completed ) ? self::pcov_error( 'pcov_delivery_management_unresolved', 503 ) : $completed['result'];
	}

	/**
	 * Resolves and validates current list scope before recipient lookup or record management.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-issued actor.
	 * @return array|\WP_Error Exact current scope or safe refusal.
	 */
	private function pcov_scope( array $actor ): array|\WP_Error {
		$target  = array(
			'kind'     => 'notification',
			'id'       => null,
			'type'     => 'email',
			'revision' => null,
		);
		$context = ( $this->pcov_context )( $actor, 'pcov_notification_list', $target, array() );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$scope = $this->pcov_policy->pcov_scope( $actor, 'pcov_notification_list', array(), $context );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		if ( 'notification' !== ( $scope['resource_kind'] ?? null ) || ! in_array( $scope['mode'] ?? null, array( 'none', 'ids', 'policy' ), true ) || ( 'policy' === $scope['mode'] && 'pcov_all_notifications' !== ( $scope['predicate_key'] ?? null ) ) ) {
			return self::pcov_error( 'pcov_delivery_forbidden', 403 ); }
		foreach ( array( 'subject_ids', 'excluded_ids' ) as $key ) {
			if ( ! is_array( $scope[ $key ] ?? null ) || ! array_is_list( $scope[ $key ] ) || 1000 < count( $scope[ $key ] ) ) {
				return self::pcov_error( 'pcov_delivery_forbidden', 403 ); }
			foreach ( $scope[ $key ] as $id ) {
				if ( ! is_int( $id ) || 1 > $id || 9007199254740991 < $id ) {
					return self::pcov_error( 'pcov_delivery_forbidden', 403 ); }
			}
		}
		return $scope;
	}

	/**
	 * Checks exact policy scope without broadening an unknown predicate.
	 *
	 * @since 0.1.0
	 * @param array $scope Current policy scope.
	 * @param int   $id Exact selected record.
	 * @return bool Whether that current scope explicitly includes this record.
	 */
	private function pcov_in_scope( array $scope, int $id ): bool {
		if ( 'notification' !== ( $scope['resource_kind'] ?? null ) || ! is_array( $scope['excluded_ids'] ?? null ) || in_array( $id, $scope['excluded_ids'], true ) ) {
			return false; }
		return ( 'policy' === ( $scope['mode'] ?? null ) && 'pcov_all_notifications' === ( $scope['predicate_key'] ?? null ) ) || ( 'ids' === ( $scope['mode'] ?? null ) && is_array( $scope['subject_ids'] ?? null ) && in_array( $id, $scope['subject_ids'], true ) );
	}

	/**
	 * Checks exact native owner identity for every ordinary management request.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-issued actor.
	 * @return true|\WP_Error Current owner or safe refusal.
	 */
	private function pcov_owner( array $actor ): true|\WP_Error {
		return 'user' === ( $actor['kind'] ?? null ) && is_int( $actor['user_id'] ?? null ) && get_current_user_id() === $actor['user_id'] && current_user_can( 'manage_options' ) ? true : self::pcov_error( 'pcov_delivery_forbidden', 403 );
	}

	/**
	 * Requires the actual operation, actor and target in the current policy decision.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param string $operation Fixed operation.
	 * @param array  $target Server-resolved current target.
	 * @param array  $context Trusted context.
	 * @return true|\WP_Error Exact decision or safe refusal.
	 */
	private function pcov_decision( array $actor, string $operation, array $target, array $context ): true|\WP_Error {
		$decision = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		return ( $decision['operation'] ?? null ) === $operation && ( $decision['actor_key'] ?? null ) === ( $actor['key'] ?? null ) && ( $decision['target'] ?? null ) === $target ? true : self::pcov_error( 'pcov_delivery_forbidden', 403 );
	}

	/**
	 * Returns only safe fixed management errors without query/message/provider bytes.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed internal code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe non-replay error.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'Reload the current delivery records and review their status before taking another action.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
