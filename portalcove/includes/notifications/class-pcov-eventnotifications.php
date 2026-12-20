<?php
/**
 * Finite accepted-event notifications and honest transport handoff.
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
 * Dispatches transactional notices without replaying source content/account actions.
 *
 * @since 0.1.0
 */
final class Pcov_EventNotifications implements Pcov_NotificationService {
	/**
	 * Current notification settings.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Atomic delivery records.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressNotificationRepository
	 */
	private Pcov_WordPressNotificationRepository $pcov_deliveries;
	/**
	 * Durable source-event dispatch and management intents.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Current policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current safe templates.
	 *
	 * @since 0.1.0
	 * @var Pcov_NotificationTemplates
	 */
	private Pcov_NotificationTemplates $pcov_templates;
	/**
	 * Current recipient routing.
	 *
	 * @since 0.1.0
	 * @var Pcov_NotificationRecipients
	 */
	private Pcov_NotificationRecipients $pcov_recipients;
	/**
	 * Trusted accepted-event resolver.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_event_reader;
	/**
	 * Server context issuer.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_context_issuer;
	/**
	 * Explicit fixed native/selected mail transport.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_transport;
	/**
	 * Actionable safe dashboard warning sink.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_warning;
	/**
	 * Authorized local document attachment reader.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_attachments;
	/**
	 * Binds explicit finite dependencies; never installs hooks, routes, SMTP or a generic event bus.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository            $definitions Current settings.
	 * @param Pcov_WordPressNotificationRepository $deliveries Atomic current-site outbox.
	 * @param Pcov_OperationRepository             $operations Existing operation journal.
	 * @param Pcov_Policy                          $policy Current authorization.
	 * @param Pcov_NotificationTemplates           $templates Safe template service.
	 * @param Pcov_NotificationRecipients          $recipients Current finite recipient routing.
	 * @param callable                             $event_reader Callable(minimalEventRef):{event,actor,context}|WP_Error, verified against durable accepted source.
	 * @param callable                             $context_issuer Callable(actor,operation,target,serverFacts):OperationContext|WP_Error.
	 * @param callable|null                        $transport Fixed callable({to,subject,body,headers,attachments}):bool|{status,code}|WP_Error.
	 * @param callable                             $warning Safe callable(code) for root's branded dismissible dashboard warning.
	 * @param callable|null                        $attachments Optional actual authorized document service; absent refuses selected attachments.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_WordPressNotificationRepository $deliveries, Pcov_OperationRepository $operations, Pcov_Policy $policy, Pcov_NotificationTemplates $templates, Pcov_NotificationRecipients $recipients, callable $event_reader, callable $context_issuer, ?callable $transport, callable $warning, ?callable $attachments = null ) {
		$this->pcov_definitions    = $definitions;
		$this->pcov_deliveries     = $deliveries;
		$this->pcov_operations     = $operations;
		$this->pcov_policy         = $policy;
		$this->pcov_templates      = $templates;
		$this->pcov_recipients     = $recipients;
		$this->pcov_event_reader   = \Closure::fromCallable( $event_reader );
		$this->pcov_context_issuer = \Closure::fromCallable( $context_issuer );
		$this->pcov_transport      = null === $transport ? null : \Closure::fromCallable( $transport );
		$this->pcov_warning        = \Closure::fromCallable( $warning );
		$this->pcov_attachments    = null === $attachments ? null : \Closure::fromCallable( $attachments );
	}

	/**
	 * Accepts only a fresh verified source transition, durably freezes its deliveries once, then hands off.
	 *
	 * @since 0.1.0
	 * @param array $event Direct trusted AcceptedEvent, never browser authority.
	 * @return array|\WP_Error Safe operation result with delivery identifiers and status only.
	 */
	public function pcov_notify( array $event ): array|\WP_Error {
		$resolved = $this->pcov_event( $event );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		$event   = $resolved['event'];
		$target  = array(
			'kind'     => 'notification',
			'id'       => $event['key'],
			'type'     => 'email',
			'revision' => null,
		);
		$key     = 'pcov_notice_' . substr( hash( 'sha256', $event['key'] ), 0, 52 );
		$context = ( $this->pcov_context_issuer )(
			$resolved['actor'],
			'pcov_notification_dispatch',
			$target,
			array(
				'operation_id'   => $key,
				'event'          => $this->pcov_reference( $event ),
				'source_context' => $resolved['context'],
			)
		);
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		if ( ! is_array( $context ) || ( $context['operation_id'] ?? null ) !== $key ) {
			return $this->pcov_error( 'pcov_notification_context_invalid', 403 );
		}
		$allowed = $this->pcov_authorize( $resolved['actor'], 'pcov_notification_dispatch', $target, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$intent   = array(
			'event_key'        => $event['key'],
			'event_name'       => $event['name'],
			'source_operation' => $event['operation_id'],
		);
		$existing = $this->pcov_operations->pcov_read_operation( $key );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		if ( null !== $existing ) {
			$receipt = $this->pcov_operations->pcov_claim_operation( $resolved['actor'], $context, $target, $intent );
			if ( is_wp_error( $receipt ) ) {
				return $receipt;
			}
			if ( 'completed' === $receipt['state'] ) {
				return $this->pcov_result( $key, $receipt['result']['data']['notification_ids'] ?? array(), $receipt['result']['state'] );
			}
			return $this->pcov_error( 'pcov_notification_dispatch_uncertain', 409 );
		}
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$snapshots = $this->pcov_prepare( $event, $settings );
		if ( is_wp_error( $snapshots ) ) {
			return $snapshots;
		}
		$receipt = $this->pcov_operations->pcov_claim_operation( $resolved['actor'], $context, $target, $intent );
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( 'completed' === $receipt['state'] ) {
			return $this->pcov_result( $key, $receipt['result']['data']['notification_ids'] ?? array(), $receipt['result']['state'] );
		}
		$deliveries = $this->pcov_deliveries->pcov_insert_batch( $snapshots );
		if ( is_wp_error( $deliveries ) ) {
			return $deliveries;
		}
		$ids    = array_column( $deliveries, 'id' );
		$state  = array() === $ids ? 'disabled' : 'queued';
		$result = $this->pcov_result( $key, $ids, $state );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$completed = $this->pcov_operations->pcov_complete_operation( $key, $receipt['revision'], $result );
		if ( is_wp_error( $completed ) ) {
			return $completed;
		}

		if ( ! $settings['queue_enabled'] ) {
			foreach ( $ids as $id ) {
				$claimed = $this->pcov_deliveries->pcov_claim_one( $id, wp_generate_uuid4() );
				if ( is_wp_error( $claimed ) ) {
					if ( 'pcov_notification_claim_conflict' === $claimed->get_error_code() ) {
						continue;
					}
					return $claimed;
				}
				$sent = $this->pcov_send( $claimed );
				if ( is_wp_error( $sent ) ) {
					( $this->pcov_warning )( 'pcov_notification_delivery_unresolved' );
				}
			}
		} elseif ( null === $this->pcov_transport ) {
			( $this->pcov_warning )( 'pcov_notification_transport_unconfigured' );
		}

		return $this->pcov_result( $key, $ids, $state );
	}

	/**
	 * Lists fresh authorized delivery status without private message or secret fields.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server actor.
	 * @param array $query Bounded current collection query.
	 * @return array|\WP_Error Scoped Page of notifications.
	 */
	public function pcov_list( array $actor, array $query ): array|\WP_Error {
		$target  = array(
			'kind'     => 'notification',
			'id'       => null,
			'type'     => 'email',
			'revision' => null,
		);
		$context = ( $this->pcov_context_issuer )( $actor, 'pcov_notification_list', $target, array() );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$scope = $this->pcov_policy->pcov_scope( $actor, 'pcov_notification_list', $query, $context );
		return is_wp_error( $scope ) ? $scope : $this->pcov_deliveries->pcov_list_deliveries( $scope, $query );
	}

	/**
	 * Retries only known failed unsent work under a new authorized management intent.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server actor.
	 * @param int   $notification_id Actual delivery ID.
	 * @param array $context Server-issued retry context with current expected revision.
	 * @return array|\WP_Error Current honest operation result.
	 */
	public function pcov_retry( array $actor, int $notification_id, array $context ): array|\WP_Error {
		return $this->pcov_manage( $actor, $notification_id, $context, 'retry' );
	}

	/**
	 * Cancels only unsent work; never changes accepted or uncertain handoffs.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server actor.
	 * @param int   $notification_id Actual delivery ID.
	 * @param array $context Server-issued cancel context with current expected revision.
	 * @return array|\WP_Error Current honest operation result.
	 */
	public function pcov_cancel( array $actor, int $notification_id, array $context ): array|\WP_Error {
		return $this->pcov_manage( $actor, $notification_id, $context, 'cancel' );
	}

	/**
	 * Processes a bounded actual queued batch only when queue delivery is explicitly enabled.
	 *
	 * @since 0.1.0
	 * @param array $actor Current scheduled/authorized worker actor.
	 * @param int   $limit Bounded1..50 batch size.
	 * @return array|\WP_Error Delivery identifiers and statuses, never an inbox guarantee.
	 */
	public function pcov_work( array $actor, int $limit ): array|\WP_Error {
		if ( 1 > $limit || 50 < $limit ) {
			return $this->pcov_error( 'pcov_notification_invalid', 400 );
		}
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		if ( ! $settings['queue_enabled'] ) {
			return array(
				'state'         => 'disabled',
				'notifications' => array(),
			);
		}
		if ( null === $this->pcov_transport ) {
			( $this->pcov_warning )( 'pcov_notification_transport_unconfigured' );
			return $this->pcov_error( 'pcov_notification_transport_unconfigured', 503 );
		}
		$target  = array(
			'kind'     => 'notification',
			'id'       => null,
			'type'     => 'email',
			'revision' => null,
		);
		$context = ( $this->pcov_context_issuer )( $actor, 'pcov_notification_work', $target, array() );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$allowed = $this->pcov_authorize( $actor, 'pcov_notification_work', $target, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$rows = $this->pcov_deliveries->pcov_claim_deliveries( $limit, wp_generate_uuid4() );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$outcomes = array();
		foreach ( $rows as $row ) {
			$outcome    = $this->pcov_send( $row );
			$outcomes[] = array(
				'id'    => $row['id'],
				'state' => is_wp_error( $outcome ) ? 'uncertain' : $outcome['state'],
			);
		}
		return array(
			'state'         => 'processed',
			'notifications' => $outcomes,
		);
	}

	/**
	 * Recovers abandoned sending claims conservatively even while queued delivery is disabled.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-issued worker actor; maintenance never grants itself authority.
	 * @return true|\WP_Error Current work authorization and actual stale recovery result.
	 */
	public function pcov_recover_stale_deliveries( array $actor ): true|\WP_Error {
		$target  = array(
			'kind'     => 'notification',
			'id'       => null,
			'type'     => 'email',
			'revision' => null,
		);
		$context = ( $this->pcov_context_issuer )( $actor, 'pcov_notification_work', $target, array() );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$allowed = $this->pcov_authorize( $actor, 'pcov_notification_work', $target, $context );
		return is_wp_error( $allowed ) ? $allowed : $this->pcov_deliveries->pcov_recover_stale_deliveries();
	}

	/**
	 * Returns actionable transport dependency state without testing a remote service.
	 *
	 * @since 0.1.0
	 * @return array Safe setup state.
	 */
	public function pcov_status(): array {
		return array(
			'transport_configured'   => null !== $this->pcov_transport,
			'live_delivery_verified' => false,
			'warning_code'           => null === $this->pcov_transport ? 'pcov_notification_transport_unconfigured' : null,
		);
	}

	/**
	 * Sends one current claim after rereading event, switches, template and every recipient.
	 *
	 * @since 0.1.0
	 * @param array $delivery Actual atomic claimed internal delivery.
	 * @return array|\WP_Error Finished row or uncertainty; message bytes never persisted.
	 */
	private function pcov_send( array $delivery ): array|\WP_Error {
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$resolved = $this->pcov_event( $delivery['payload']['event'] );
		if ( is_wp_error( $resolved ) ) {
			return $this->pcov_finish( $delivery, 'cancelled', 'pcov_notification_source_unavailable', false );
		}
		$event   = $resolved['event'];
		$target  = array(
			'kind'     => 'notification',
			'id'       => $event['key'],
			'type'     => 'email',
			'revision' => null,
		);
		$context = ( $this->pcov_context_issuer )(
			$resolved['actor'],
			'pcov_notification_dispatch',
			$target,
			array(
				'operation_id'   => 'pcov_notice_' . substr( hash( 'sha256', $event['key'] ), 0, 52 ),
				'event'          => $this->pcov_reference( $event ),
				'source_context' => $resolved['context'],
			)
		);
		if ( is_wp_error( $context ) || ! is_array( $context ) ) {
			return $this->pcov_finish( $delivery, 'cancelled', 'pcov_notification_authority_revoked', false );
		}
		$authority = $this->pcov_authorize( $resolved['actor'], 'pcov_notification_dispatch', $target, $context );
		if ( is_wp_error( $authority ) ) {
			return $this->pcov_finish( $delivery, 'cancelled', 'pcov_notification_authority_revoked', false );
		}

		if ( true !== ( $settings['events'][ $event['name'] ]['enabled'] ?? false ) || ! in_array( $delivery['payload']['template_id'], $settings['events'][ $event['name'] ]['template_ids'] ?? array(), true ) ) {
			return $this->pcov_finish( $delivery, 'cancelled', 'pcov_notification_disabled', false );
		}

		$definition = $this->pcov_templates->pcov_load( $delivery['payload']['template_id'], $event );
		if ( is_wp_error( $definition ) ) {
			return $this->pcov_finish( $delivery, 'cancelled', 'pcov_notification_disabled', false );
		}
		$envelope = $this->pcov_recipients->pcov_resolve( $definition['payload']['recipients'], $event, $delivery['recipient_ref'] );
		if ( is_wp_error( $envelope ) ) {
			return $this->pcov_finish( $delivery, 'cancelled', 'pcov_notification_recipient_revoked', false );
		}

		if ( null === $this->pcov_transport ) {
			( $this->pcov_warning )( 'pcov_notification_transport_unconfigured' );
			return $this->pcov_finish( $delivery, 'failed', 'pcov_notification_transport_unconfigured', false );
		}

		$attachments = array();
		$selected    = $definition['payload']['attachments'] ?? array();
		if ( array() !== $selected ) {
			if ( null === $this->pcov_attachments ) {
				( $this->pcov_warning )( 'pcov_notification_attachment_unconfigured' );
					return $this->pcov_finish( $delivery, 'failed', 'pcov_notification_attachment_unconfigured', false );
			}
			$attachments = ( $this->pcov_attachments )( $event, $envelope['references'], $selected );
			if ( is_wp_error( $attachments ) || ! is_array( $attachments ) || ! array_is_list( $attachments ) || count( $selected ) !== count( $attachments ) ) {
				return $this->pcov_finish( $delivery, 'failed', 'pcov_notification_attachment_unavailable', false );
			}
			foreach ( $attachments as $path ) {
				if ( ! is_string( $path ) || '' === $path || preg_match( '/[\r\n\x00]/', $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
						return $this->pcov_finish( $delivery, 'failed', 'pcov_notification_attachment_unavailable', false );
				}
			}
		}

		$message = $this->pcov_templates->pcov_render( $definition, $event, $envelope['references'] );
		if ( is_wp_error( $message ) ) {
			return $this->pcov_finish( $delivery, 'failed', 'pcov_notification_context_unavailable', false );
		}
		$headers   = $envelope['headers'];
		$headers[] = 'Content-Type: ' . ( 'html' === $message['format'] ? 'text/html' : 'text/plain' ) . '; charset=UTF-8';
		try {
			$handoff = ( $this->pcov_transport )(
				array(
					'to'          => $envelope['to'],
					'subject'     => $message['subject'],
					'body'        => $message['body'],
					'headers'     => $headers,
					'attachments' => $attachments,
				)
			);
		} catch ( \Throwable $error ) {
			return $this->pcov_finish( $delivery, 'uncertain', 'pcov_notification_handoff_uncertain', false );
		}

		$outcome = true === $handoff ? 'accepted' : 'uncertain';
		$code    = 'accepted' === $outcome ? 'pcov_notification_transport_accepted' : ( 'failed' === $outcome ? 'pcov_notification_transport_failed' : 'pcov_notification_handoff_uncertain' );
		if ( is_array( $handoff ) && in_array( $handoff['status'] ?? null, array( 'accepted', 'failed', 'uncertain' ), true ) && is_string( $handoff['code'] ?? null ) && preg_match( '/^pcov_[a-z0-9_]{1,90}$/D', $handoff['code'] ) ) {
			$outcome = $handoff['status'];
			$code    = $handoff['code'];
		}
		return $this->pcov_finish( $delivery, $outcome, $code, $settings['queue_enabled'] );
	}

	/**
	 * Persists only safe attempt status after the actual handoff boundary.
	 *
	 * @since 0.1.0
	 * @param array  $delivery Exact current claim.
	 * @param string $outcome Finite actual outcome.
	 * @param string $code Safe fixed code.
	 * @param bool   $queue Whether finite automatic retries are enabled.
	 * @return array|\WP_Error Durable finished row or uncertainty.
	 */
	private function pcov_finish( array $delivery, string $outcome, string $code, bool $queue ): array|\WP_Error {
		$result = $this->pcov_deliveries->pcov_finish_delivery(
			$delivery['id'],
			$delivery['claim_key'],
			$delivery['revision'],
			array(
				'outcome'       => $outcome,
				'code'          => $code,
				'queue_enabled' => $queue,
			)
		);
		if ( is_wp_error( $result ) ) {
			( $this->pcov_warning )( 'pcov_notification_delivery_unresolved' );
		}
		return $result;
	}

	/**
	 * Performs revisioned authorized retry/cancel intents without replaying accepted sends.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current server actor.
	 * @param int    $id Delivery ID.
	 * @param array  $context Server management context.
	 * @param string $action Fixed retry/cancel.
	 * @return array|\WP_Error Safe durable operation result.
	 */
	private function pcov_manage( array $actor, int $id, array $context, string $action ): array|\WP_Error {
		$row = $this->pcov_deliveries->pcov_read_delivery( $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( null === $row ) {
			return $this->pcov_error( 'pcov_notification_not_found', 404 );
		}
		$target    = array(
			'kind'     => 'notification',
			'id'       => $id,
			'type'     => 'email',
			'revision' => $row['revision'],
		);
		$operation = 'pcov_notification_' . $action;
		$allowed   = $this->pcov_authorize( $actor, $operation, $target, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( ! is_int( $context['expected_revision'] ?? null ) || 1 > $context['expected_revision'] ) {
			return $this->pcov_error( 'pcov_notification_revision_conflict', 409 );
		}
		$journal_target             = $target;
		$journal_target['revision'] = $context['expected_revision'];
		$receipt                    = $this->pcov_operations->pcov_claim_operation(
			$actor,
			$context,
			$journal_target,
			array(
				'notification_id' => $id,
				'action'          => $action,
			)
		);
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( 'completed' === $receipt['state'] ) {
			return $this->pcov_result( $context['operation_id'], array( $id ), $receipt['result']['state'] );
		}
		if ( ( $context['expected_revision'] ?? null ) !== $row['revision'] ) {
			return $this->pcov_error( 'pcov_notification_revision_conflict', 409 );
		}
		$changed = 'retry' === $action ? $this->pcov_deliveries->pcov_retry_delivery( $id, $row['revision'] ) : $this->pcov_deliveries->pcov_cancel_delivery( $id, $row['revision'] );
		if ( is_wp_error( $changed ) ) {
			return $changed;
		}
		$result = $this->pcov_result( $context['operation_id'], array( $id ), $changed['state'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$completed = $this->pcov_operations->pcov_complete_operation( $context['operation_id'], $receipt['revision'], $result );
		if ( is_wp_error( $completed ) ) {
			return $completed;
		}
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		if ( 'retry' === $action && ! $settings['queue_enabled'] ) {
			$claim = $this->pcov_deliveries->pcov_claim_one( $id, wp_generate_uuid4() );
			if ( ! is_wp_error( $claim ) ) {
				$this->pcov_send( $claim );
			}
		}
		return $this->pcov_result( $context['operation_id'], array( $id ), $changed['state'] );
	}

	/**
	 * Resolves an accepted persisted transition through the root's fixed current source reader.
	 *
	 * @since 0.1.0
	 * @param array $candidate Minimal reference or direct accepted event.
	 * @return array|\WP_Error Fresh event/actor/context without trusting submitted facts.
	 */
	private function pcov_event( array $candidate ): array|\WP_Error {
		if ( ! is_string( $candidate['key'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $candidate['key'] ) ) {
			return $this->pcov_error( 'pcov_notification_event_invalid', 400 );
		}
		$resolved = ( $this->pcov_event_reader )( $this->pcov_reference( $candidate ) );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		if ( ! is_array( $resolved ) || ! is_array( $resolved['event'] ?? null ) || ! is_array( $resolved['actor'] ?? null ) || ! is_array( $resolved['context'] ?? null ) || ( $resolved['event']['key'] ?? null ) !== $candidate['key'] || ! is_string( $resolved['event']['name'] ?? null ) || ! isset( Pcov_NotificationTemplates::pcov_events()[ $resolved['event']['name'] ] ) || ! is_array( $resolved['event']['context'] ?? null ) ) {
			return $this->pcov_error( 'pcov_notification_event_invalid', 403 );
		}

		$event     = $resolved['event'];
		$reference = $this->pcov_reference( $event );
		if ( 8 !== count( $reference ) || ! is_string( $event['operation_id'] ) || ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $event['operation_id'] ) || ! is_string( $event['actor_key'] ) || ! preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $event['actor_key'] ) || ! is_array( $event['target'] ) || array_diff( array_keys( $event['target'] ), array( 'kind', 'id', 'revision' ) ) || ! is_string( $event['target']['kind'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_]{0,47}$/D', $event['target']['kind'] ) || ! isset( $event['target']['id'] ) || ( ! is_int( $event['target']['id'] ) && ! is_string( $event['target']['id'] ) ) || ( is_int( $event['target']['id'] ) && ( 1 > $event['target']['id'] || 9007199254740991 < $event['target']['id'] ) ) || ( is_string( $event['target']['id'] ) && ! preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $event['target']['id'] ) ) || ! array_key_exists( 'revision', $event['target'] ) || ( null !== $event['target']['revision'] && ( ! is_int( $event['target']['revision'] ) || 1 > $event['target']['revision'] ) ) || ! is_string( $event['occurred_at'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:Z|\+00:00)?$/D', $event['occurred_at'] ) || ( null !== $event['form_id'] && ( ! is_int( $event['form_id'] ) || 1 > $event['form_id'] ) ) || ( null !== $event['form_revision'] && ( ! is_int( $event['form_revision'] ) || 1 > $event['form_revision'] ) ) ) {
			return $this->pcov_error( 'pcov_notification_event_invalid', 403 );
		}
		$roles = $event['context']['subject_roles'] ?? array();
		if ( ! is_array( $roles ) || ! array_is_list( $roles ) || 50 < count( $roles ) ) {
			return $this->pcov_error( 'pcov_notification_event_invalid', 403 );
		}
		foreach ( $roles as $role ) {
			if ( ! is_string( $role ) || ! preg_match( '/^[a-z0-9_]{1,64}$/D', $role ) ) {
				return $this->pcov_error( 'pcov_notification_event_invalid', 403 );
			}
		}
		return $resolved;
	}

	/**
	 * Validates the entire intended event envelope before claiming a durable dispatch.
	 *
	 * @since 0.1.0
	 * @param array $event Fresh accepted source event.
	 * @param array $settings Current validated notification switches.
	 * @return array|\WP_Error Minimal reference snapshots, with no body or secret links.
	 */
	private function pcov_prepare( array $event, array $settings ): array|\WP_Error {
		$configuration = $settings['events'][ $event['name'] ] ?? array();
		if ( true !== ( $configuration['enabled'] ?? false ) ) {
			return array();
		}
		$ids = $configuration['template_ids'] ?? array();
		if ( ! is_array( $ids ) || ! array_is_list( $ids ) || 100 < count( $ids ) ) {
			return $this->pcov_error( 'pcov_notification_configuration_invalid', 503 );
		}
		$snapshots = array();
		foreach ( array_unique( $ids ) as $id ) {
			if ( ! is_int( $id ) || 1 > $id ) {
				return $this->pcov_error( 'pcov_notification_configuration_invalid', 503 );
			}
			$definition = $this->pcov_templates->pcov_load( $id, $event );
			if ( is_wp_error( $definition ) ) {
				if ( 'pcov_notification_disabled' === $definition->get_error_code() ) {
					continue;
				}
				return $definition;
			}
			$envelope = $this->pcov_recipients->pcov_resolve( $definition['payload']['recipients'], $event );
			if ( is_wp_error( $envelope ) ) {
				return $envelope;
			}
			$snapshots[] = array(
				'event_key'     => $event['key'],
				'delivery_key'  => hash( 'sha256', (string) wp_json_encode( array( $event['key'], 'email', $id, $envelope['references'] ) ) ),
				'channel'       => 'email',
				'recipient_ref' => $envelope['references'],
				'payload'       => array(
					'event'             => $this->pcov_reference( $event ),
					'template_id'       => $id,
					'template_revision' => $definition['revision'],
				),
			);
		}
		return $snapshots;
	}

	/**
	 * Projects only nonsecret immutable event reference fields for durable storage.
	 *
	 * @since 0.1.0
	 * @param array $event Trusted accepted event.
	 * @return array Minimal source reference, excluding all contextual values/URLs.
	 */
	private function pcov_reference( array $event ): array {
		return array_intersect_key( $event, array_flip( array( 'key', 'name', 'operation_id', 'actor_key', 'target', 'occurred_at', 'form_id', 'form_revision' ) ) );
	}

	/**
	 * Rereads actual event and queue switches, with safe native immediate defaults.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Current validated feature switches.
	 */
	private function pcov_settings(): array|\WP_Error {
		$record = $this->pcov_definitions->pcov_get_settings( 'notifications' );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		$values = $record['values'];
		$queue  = $values['queue_enabled'] ?? false;
		$events = $values['events'] ?? array();
		if ( ! is_bool( $queue ) || ! is_array( $events ) || array_diff( array_keys( $events ), array_keys( Pcov_NotificationTemplates::pcov_events() ) ) ) {
			return $this->pcov_error( 'pcov_notification_configuration_invalid', 503 );
		}
		return array(
			'queue_enabled' => $queue,
			'events'        => $events,
		);
	}

	/**
	 * Checks the shared successful policy decision identity, never a truthy denial substitute.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current server actor.
	 * @param string $operation Fixed registered operation.
	 * @param array  $target Fresh target.
	 * @param array  $context Server-issued context.
	 * @return true|\WP_Error Actual authorization.
	 */
	private function pcov_authorize( array $actor, string $operation, array $target, array $context ): true|\WP_Error {
		$decision = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		return ( $decision['operation'] ?? null ) === $operation && ( $decision['actor_key'] ?? null ) === ( $actor['key'] ?? null ) && ( $decision['target'] ?? null ) === $target ? true : $this->pcov_error( 'pcov_notification_forbidden', 403 );
	}

	/**
	 * Reads current safe delivery states rather than returning a stale handoff claim.
	 *
	 * @since 0.1.0
	 * @param string $operation_id Durable dispatch/management key.
	 * @param array  $ids Current delivery references.
	 * @param string $fallback Disabled/queued fallback when no deliveries exist.
	 * @return array|\WP_Error Safe OperationResult without addresses/message/context.
	 */
	private function pcov_result( string $operation_id, array $ids, string $fallback ): array|\WP_Error {
		$notifications = array();
		$states        = array();
		foreach ( $ids as $id ) {
			$row = $this->pcov_deliveries->pcov_read_delivery( $id );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			if ( null === $row ) {
				return $this->pcov_error( 'pcov_notification_not_found', 404 );
			}
			$notifications[] = array(
				'id'    => $id,
				'state' => $row['state'],
			);
			$states[]        = $row['state'];
		}
		$state = array() === $states ? $fallback : ( 1 === count( array_unique( $states ) ) ? $states[0] : 'mixed' );
		return array(
			'operation_id' => $operation_id,
			'effect'       => 'disabled' === $state ? 'unchanged' : ( 'accepted' === $state ? 'accepted' : ( in_array( $state, array( 'queued', 'sending', 'retrying' ), true ) ? 'pending' : 'updated' ) ),
			'resource'     => array(
				'kind'     => 'notification',
				'id'       => $operation_id,
				'revision' => null,
			),
			'state'        => $state,
			'data'         => array(
				'notification_ids'          => $ids,
				'notifications'             => $notifications,
				'transport_acceptance_only' => true,
			),
			'warnings'     => array(),
		);
	}

	/**
	 * Returns safe finite failures without transport responses or private event context.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed safe code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe failure.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The notification could not be completed. Its source action has not been repeated.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
