<?php
/**
 * Concrete transactional notice composition and trusted domain boundaries.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Connects actual local repositories without exposing a request-selected event bus.
 *
 * @since 0.1.0
 */
final class Pcov_NotificationModule {

	/**
	 * Current protected settings and definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;

	/**
	 * Actual completed source-operation receipts.
	 *
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;

	/**
	 * Shared request authority issuer.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;

	/**
	 * Current configured-owner and native policy.
	 *
	 * @var Pcov_WordPressPolicy
	 */
	private Pcov_WordPressPolicy $pcov_policy;

	/**
	 * Actual private outbox.
	 *
	 * @var Pcov_WordPressNotificationRepository
	 */
	private Pcov_WordPressNotificationRepository $pcov_repository;

	/**
	 * Validated saved email templates.
	 *
	 * @var Pcov_NotificationTemplates
	 */
	private Pcov_NotificationTemplates $pcov_templates;

	/**
	 * Explicit native or configured SMTP transport.
	 *
	 * @var Pcov_NativeMail
	 */
	private Pcov_NativeMail $pcov_mail;

	/**
	 * Durable transactional notice service.
	 *
	 * @var Pcov_EventNotifications
	 */
	private Pcov_EventNotifications $pcov_events;

	/**
	 * Owner-authorized delivery management.
	 *
	 * @var Pcov_Queue
	 */
	private Pcov_Queue $pcov_queue;

	/**
	 * Bounded maintenance and delivery worker.
	 *
	 * @var Pcov_Queue_Worker
	 */
	private Pcov_Queue_Worker $pcov_worker;

	/**
	 * Root-issued exact operation context.
	 *
	 * @var \Closure
	 */
	private \Closure $pcov_context;

	/**
	 * Current real scheduled authority reader.
	 *
	 * @var \Closure
	 */
	private \Closure $pcov_worker_actor;

	/**
	 * Actual completed content source reader.
	 *
	 * @var ?\Closure
	 */
	private ?\Closure $pcov_content_reader = null;

	/**
	 * Current content field and recipient token authorizer.
	 *
	 * @var ?\Closure
	 */
	private ?\Closure $pcov_content_tokens = null;

	/**
	 * Actual accepted account source reader.
	 *
	 * @var ?\Closure
	 */
	private ?\Closure $pcov_account_reader = null;

	/**
	 * Ephemeral subject-only account action-link factory.
	 *
	 * @var ?\Closure
	 */
	private ?\Closure $pcov_account_link = null;

	/**
	 * Actual completed guest verification source reader.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_guest_reader = null;
	/**
	 * Send-time subject-only guest verification link factory.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_guest_link = null;
	/**
	 * Request-local safe warning codes; no diagnostic payload is retained.
	 *
	 * @var string[]
	 */
	private array $pcov_warnings = array();
	/**
	 * Prevents duplicate request hook registration.
	 *
	 * @var bool
	 */
	private bool $pcov_registered = false;
	/**
	 * Constructs the released notification services using exact shared dependencies.
	 *
	 * @since 0.1.0
	 * @param \wpdb                       $database Actual current-site connection.
	 * @param Pcov_DefinitionRepository   $definitions Protected settings with the five SMTP secret keys registered.
	 * @param Pcov_OperationRepository    $operations Durable source and management receipts.
	 * @param Pcov_WordPressActorResolver $actors Shared authority issuer.
	 * @param Pcov_WordPressPolicy        $policy Current native and saved-access policy.
	 * @param callable                    $context_issuer Callable(actor,operation,target,facts):OperationContext|WP_Error.
	 * @param callable                    $worker_actor Callable():Actor|WP_Error for the real current scheduled job.
	 * @param callable|null               $content_reader Optional. Actual accepted content reference reader. Default null.
	 * @param callable|null               $content_tokens Optional. Current authorized content token reader. Default null.
	 * @param callable|null               $attachments Optional. Actual authorized local PDF reader. Default null.
	 */
	public function __construct( \wpdb $database, Pcov_DefinitionRepository $definitions, Pcov_OperationRepository $operations, Pcov_WordPressActorResolver $actors, Pcov_WordPressPolicy $policy, callable $context_issuer, callable $worker_actor, ?callable $content_reader = null, ?callable $content_tokens = null, ?callable $attachments = null ) {
		$this->pcov_definitions    = $definitions;
		$this->pcov_operations     = $operations;
		$this->pcov_actors         = $actors;
		$this->pcov_policy         = $policy;
		$this->pcov_context        = \Closure::fromCallable( $context_issuer );
		$this->pcov_worker_actor   = \Closure::fromCallable( $worker_actor );
		$this->pcov_content_reader = null === $content_reader ? null : \Closure::fromCallable( $content_reader );
		$this->pcov_content_tokens = null === $content_tokens ? null : \Closure::fromCallable( $content_tokens );
		$this->pcov_repository     = new Pcov_WordPressNotificationRepository( $database );
		$this->pcov_templates      = new Pcov_NotificationTemplates( $definitions, $policy, array( $this, 'pcov_tokens' ), array( $this, 'pcov_public_image' ) );
		$this->pcov_mail           = new Pcov_NativeMail( $definitions, $policy, array( $definitions, 'pcov_read_secret' ), array( $this, 'pcov_warning' ), $operations );
		$this->pcov_events         = new Pcov_EventNotifications( $definitions, $this->pcov_repository, $operations, $policy, $this->pcov_templates, new Pcov_NotificationRecipients( $definitions, array( $this, 'pcov_recipient' ) ), array( $this, 'pcov_read_event' ), array( $this, 'pcov_context' ), array( $this->pcov_mail, 'pcov_send' ), array( $this, 'pcov_warning' ), $attachments );
		$this->pcov_queue          = new Pcov_Queue( $definitions, $this->pcov_repository, $this->pcov_events, $policy, $operations, array( $this, 'pcov_context' ), array( $this, 'pcov_find_recipients' ), array( $this, 'pcov_recipient_labels' ) );
		$this->pcov_worker         = new Pcov_Queue_Worker( $this->pcov_events, $this->pcov_queue );
	}
	/**
	 * Binds the finite actual account service after construction.
	 *
	 * @since 0.1.0
	 * @param callable      $accepted_reader Short source or eight-key minimal reference to fresh event/actor/context.
	 * @param callable|null $action_link_factory Optional. Send-time subject-only local action URL factory. Default null.
	 */
	public function pcov_set_account_source( callable $accepted_reader, ?callable $action_link_factory = null ): void {
		$this->pcov_account_reader = \Closure::fromCallable( $accepted_reader );
		$this->pcov_account_link   = null === $action_link_factory ? null : \Closure::fromCallable( $action_link_factory );
	}
	/**
	 * Binds only the actual guest verification source and ephemeral link factory.
	 *
	 * @since 0.1.0
	 * @param callable $accepted_reader Completed guest source reference to fresh event/actor/context.
	 * @param callable $action_link_factory Send-time exact subject-only local verification URL factory.
	 */
	public function pcov_set_guest_source( callable $accepted_reader, callable $action_link_factory ): void {
		$this->pcov_guest_reader = \Closure::fromCallable( $accepted_reader );
		$this->pcov_guest_link   = \Closure::fromCallable( $action_link_factory );
	}
	/**
	 * Emits only a durable accepted guest verification request.
	 *
	 * @since 0.1.0
	 * @param array $reference Actual eight-key minimal guest verification event reference.
	 * @return array|\WP_Error Actual notice result or source refusal.
	 */
	public function pcov_guest_accepted( array $reference ): array|\WP_Error {
		if ( 'guest.verification_requested' !== ( $reference['name'] ?? null ) ) {
			return self::pcov_error( 'pcov_notification_source_unavailable', 403 ); }
		return $this->pcov_events->pcov_notify( $reference );
	}
	/**
	 * Registers only the finite routes, owner warning and actual worker callback.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		if ( $this->pcov_registered ) {
			return; }
		$this->pcov_registered = true;
		$routes                = new Pcov_NotificationRoutes( $this, $this->pcov_actors, $this->pcov_policy );
		add_action( 'rest_api_init', array( $routes, 'pcov_register' ) );
		add_action( 'admin_post_pcov_email_transport_save', array( $routes, 'pcov_admin_save' ) );
		add_action( 'admin_post_pcov_email_transport_test', array( $routes, 'pcov_admin_test' ) );
		add_action( 'pcov_notification_tick', array( $this, 'pcov_tick' ) );
		add_action( 'admin_notices', array( $this, 'pcov_notices' ) );
	}
	/**
	 * Runs bounded work with a real scheduled actor, never a substituted user.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Actual worker outcomes or unavailable/revoked authority.
	 */
	public function pcov_tick(): array|\WP_Error {
		$actor = ( $this->pcov_worker_actor )();
		if ( is_wp_error( $actor ) ) {
			$this->pcov_warning( 'pcov_notification_worker_unconfigured' );
			return $actor; }
		if ( ! is_array( $actor ) || 'scheduled' !== ( $actor['kind'] ?? null ) || is_wp_error( $this->pcov_actors->pcov_revalidate( $actor ) ) ) {
			return self::pcov_error( 'pcov_notification_worker_unconfigured', 503 ); }
		return $this->pcov_worker->pcov_run( $actor, 10 );
	}
	/**
	 * Emits a finite trusted content reference only after its source is committed.
	 *
	 * @since 0.1.0
	 * @param array $reference Root-derived accepted content reference, never request data.
	 * @return array|\WP_Error Actual notice result or source refusal.
	 */
	public function pcov_content_accepted( array $reference ): array|\WP_Error {
		if ( ! is_string( $reference['name'] ?? null ) || ! str_starts_with( $reference['name'], 'content.' ) ) {
			return self::pcov_error( 'pcov_notification_source_unavailable', 403 ); }
		return $this->pcov_events->pcov_notify( $reference );
	}
	/**
	 * Resolves a finite actual account transition before requesting its notice.
	 *
	 * @since 0.1.0
	 * @param array $reference Actual account service source reference.
	 * @return array|\WP_Error Notice result or missing/different source refusal.
	 */
	public function pcov_account_accepted( array $reference ): array|\WP_Error {
		if ( null === $this->pcov_account_reader || ! is_string( $reference['name'] ?? null ) || ! str_starts_with( $reference['name'], 'account.' ) || ! isset( Pcov_NotificationTemplates::pcov_events()[ $reference['name'] ] ) ) {
			return self::pcov_error( 'pcov_notification_source_unavailable', 503 ); }
		$resolved = ( $this->pcov_account_reader )( $reference );
		if ( is_wp_error( $resolved ) ) {
			return $resolved; }
		return is_array( $resolved ) && is_array( $resolved['event'] ?? null ) ? $this->pcov_events->pcov_notify( $resolved['event'] ) : self::pcov_error( 'pcov_notification_source_unavailable', 403 );
	}
	/**
	 * Reconstructs accepted source facts and checks the actual completed journal.
	 *
	 * @since 0.1.0
	 * @param array $reference Exact eight-key nonsecret event reference.
	 * @return array|\WP_Error Fresh event/dispatch actor/context or refusal.
	 */
	public function pcov_read_event( array $reference ): array|\WP_Error {
		$keys = array( 'key', 'name', 'operation_id', 'actor_key', 'target', 'occurred_at', 'form_id', 'form_revision' );
		if ( array_diff( array_keys( $reference ), $keys ) || array_diff( $keys, array_keys( $reference ) ) || ! is_string( $reference['name'] ) || ! is_string( $reference['operation_id'] ) ) {
			return self::pcov_error( 'pcov_notification_source_unavailable', 403 ); }
		$reader = str_starts_with( $reference['name'], 'content.' ) ? $this->pcov_content_reader : ( str_starts_with( $reference['name'], 'account.' ) ? $this->pcov_account_reader : ( 'guest.verification_requested' === $reference['name'] ? $this->pcov_guest_reader : null ) );
		if ( null === $reader ) {
			return self::pcov_error( 'pcov_notification_source_unavailable', 503 ); }
		$receipt = $this->pcov_operations->pcov_read_operation( $reference['operation_id'] );
		if ( is_wp_error( $receipt ) ) {
			return $receipt; }
		if ( ! is_array( $receipt ) || 'completed' !== ( $receipt['state'] ?? null ) || ! is_array( $receipt['result'] ?? null ) || ( $receipt['result']['operation_id'] ?? null ) !== $reference['operation_id'] || ! is_array( $reference['target'] ) || ( $receipt['resource']['kind'] ?? null ) !== ( $reference['target']['kind'] ?? null ) || ( $receipt['resource']['id'] ?? null ) !== ( $reference['target']['id'] ?? null ) ) {
			return self::pcov_error( 'pcov_notification_source_unavailable', 409 ); }
		$resolved = $reader( $reference );
		if ( is_wp_error( $resolved ) ) {
			return $resolved; }
		if ( ! is_array( $resolved ) || ! is_array( $resolved['event'] ?? null ) || ! is_array( $resolved['actor'] ?? null ) || ! is_array( $resolved['context'] ?? null ) || array_intersect_key( $resolved['event'], array_flip( $keys ) ) !== $reference || ! is_array( $resolved['event']['context'] ?? null ) || is_wp_error( $this->pcov_actors->pcov_revalidate( $resolved['actor'] ) ) ) {
			return self::pcov_error( 'pcov_notification_source_unavailable', 403 ); }
		return $resolved;
	}
	/**
	 * Issues finite context while preserving the coordinator's stable operation key.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current resolver-issued actor.
	 * @param string $operation Registered internal operation.
	 * @param array  $target Exact server-resolved target.
	 * @param array  $facts Nonsecret coordinator facts.
	 * @return array|\WP_Error Root-issued context or refusal.
	 */
	public function pcov_context( array $actor, string $operation, array $target, array $facts ): array|\WP_Error {
		if ( ! in_array( $operation, array( 'pcov_notification_dispatch', 'pcov_notification_list', 'pcov_notification_retry', 'pcov_notification_cancel', 'pcov_notification_work', 'pcov_settings_read', 'pcov_settings_save', 'pcov_definition_read', 'pcov_definition_save' ), true ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		$context = ( $this->pcov_context )( $actor, $operation, $target, $facts );
		if ( is_wp_error( $context ) ) {
			return $context; }
		if ( ! is_array( $context ) || ( $context['operation'] ?? null ) !== $operation || ( $context['target'] ?? null ) !== $target || ( isset( $facts['operation_id'] ) && ( $context['operation_id'] ?? null ) !== $facts['operation_id'] ) ) {
			return self::pcov_error( 'pcov_notification_context_invalid', 403 ); }
		return $context;
	}

	/**
	 * Returns the actual saved template service.
	 *
	 * @since 0.1.0
	 * @return Pcov_NotificationTemplates Actual template service.
	 */
	public function pcov_templates(): Pcov_NotificationTemplates {
		return $this->pcov_templates; }
	/**
	 * Returns the actual owner-authorized delivery coordinator.
	 *
	 * @since 0.1.0
	 * @return Pcov_Queue Actual delivery management service.
	 */
	public function pcov_queue(): Pcov_Queue {
		return $this->pcov_queue; }
	/**
	 * Returns the actual private transport and owner test service.
	 *
	 * @since 0.1.0
	 * @return Pcov_NativeMail Actual native/SMTP service.
	 */
	public function pcov_mail(): Pcov_NativeMail {
		return $this->pcov_mail; }
	/**
	 * Reads current masked notification settings without secret bytes.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Safe snapshot or storage refusal.
	 */
	public function pcov_settings(): array|\WP_Error {
		return $this->pcov_definitions->pcov_get_settings( 'notifications' ); }
	/**
	 * Supplies exact current resource facts to the root-owned common policy.
	 *
	 * @since 0.1.0
	 * @param string $operation Fixed notification operation.
	 * @param array  $target Exact resource resolved by the owning coordinator.
	 * @param array  $actor Shared resolver-issued user or scheduled actor.
	 * @return array|\WP_Error Narrow current notification authority or refusal.
	 */
	public function pcov_policy_facts( string $operation, array $target, array $actor ): array|\WP_Error {
		$allowed = array( 'pcov_notification_list', 'pcov_notification_dispatch', 'pcov_notification_retry', 'pcov_notification_cancel', 'pcov_notification_work' );
		if ( 'notification' !== ( $target['kind'] ?? null ) || 'email' !== ( $target['type'] ?? null ) || ! in_array( $operation, $allowed, true ) || is_wp_error( $this->pcov_actors->pcov_revalidate( $actor ) ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		$access = $this->pcov_definitions->pcov_get_settings( 'access' );
		if ( is_wp_error( $access ) ) {
			return $access; }
		$id = $actor['user_id'] ?? null;
		if ( ! is_int( $id ) || ! in_array( $id, $access['values']['owner_user_ids'] ?? array(), true ) || ! user_can( $id, 'manage_options' ) || ! user_can( $id, 'pcov_manage' ) || ! in_array( $actor['kind'] ?? null, array( 'user', 'scheduled' ), true ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		if ( is_int( $target['id'] ?? null ) ) {
			$row = $this->pcov_repository->pcov_read_delivery( $target['id'] );
			if ( is_wp_error( $row ) ) {
				return $row; }
			if ( null === $row || ( null !== ( $target['revision'] ?? null ) && $target['revision'] !== $row['revision'] ) ) {
				return self::pcov_error( 'pcov_revision_conflict', 409 ); }
		} elseif ( null !== ( $target['id'] ?? null ) && ! is_string( $target['id'] ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		return array(
			'allowed_operations' => array( $operation ),
			'owner_user_id'      => $id,
		);
	}
	/**
	 * Reauthorizes a concrete recipient against source privacy and membership.
	 *
	 * @since 0.1.0
	 * @param array $reference Concrete saved recipient reference.
	 * @param array $event Fresh durable event and current source facts.
	 * @return true|\WP_Error Current recipient permission or refusal.
	 */
	public function pcov_recipient( array $reference, array $event ): true|\WP_Error {
		$subject = $event['context']['subject_user_id'] ?? null;
		if ( 'user' === ( $reference['kind'] ?? null ) && is_int( $reference['id'] ?? null ) ) {
			$user = get_userdata( $reference['id'] );
			if ( ! $user instanceof \WP_User ) {
				return self::pcov_error( 'pcov_notification_recipient_denied', 403 ); }
			if ( $reference['id'] === $subject ) {
				return true; }
			if ( 'post' === ( $event['target']['kind'] ?? null ) && is_int( $event['target']['id'] ?? null ) && user_can( $user, 'read_post', $event['target']['id'] ) ) {
				return true; }
			if ( str_starts_with( $event['name'] ?? '', 'account.' ) && user_can( $user, 'manage_options' ) && user_can( $user, 'pcov_manage' ) ) {
				return true; }
		} elseif ( 'subject' === ( $reference['kind'] ?? null ) && ( $reference['id'] ?? null ) === ( $event['key'] ?? null ) && is_email( $event['context']['subject_email'] ?? '' ) ) {
			return true;
		} elseif ( 'configured' === ( $reference['kind'] ?? null ) && is_string( $reference['id'] ?? null ) ) {
			$settings = $this->pcov_settings();
			if ( is_wp_error( $settings ) ) {
				return $settings; }
			if ( ! is_email( $settings['values']['approved_addresses'][ $reference['id'] ] ?? '' ) ) {
				return self::pcov_error( 'pcov_notification_recipient_denied', 403 ); }
			if ( 'post' === ( $event['target']['kind'] ?? null ) ) {
				$post = get_post( $event['target']['id'] );
				if ( $post instanceof \WP_Post && is_post_publicly_viewable( $post ) && '' === $post->post_password ) {
					return true; }
			}
			if ( in_array( $reference, $event['context']['allowed_recipient_refs'] ?? array(), true ) ) {
				return true; }
		}
		return self::pcov_error( 'pcov_notification_recipient_denied', 403 );
	}
	/**
	 * Resolves authorized tokens and issues action links only at actual rendering.
	 *
	 * @since 0.1.0
	 * @param array $event Fresh event with current source facts.
	 * @param array $recipients Frozen To/CC/BCC references.
	 * @param array $fields Selected stable nonsecret field IDs.
	 * @param array $requested_tokens Optional. Actual current subject/body placeholder names. Default empty.
	 * @return array|\WP_Error Current tokens or private-data refusal.
	 */
	public function pcov_tokens( array $event, array $recipients, array $fields, array $requested_tokens = array() ): array|\WP_Error {
		foreach ( array( 'to', 'cc', 'bcc' ) as $channel ) {
			if ( ! is_array( $recipients[ $channel ] ?? null ) ) {
				return self::pcov_error( 'pcov_notification_context_invalid', 403 ); }
			foreach ( $recipients[ $channel ] as $reference ) {
				$allowed = $this->pcov_recipient( $reference, $event );
				if ( is_wp_error( $allowed ) ) {
					return $allowed; }
			}
		}
		$tokens  = array(
			'site_name' => get_bloginfo( 'name' ),
			'site_url'  => home_url( '/' ),
			'record_id' => $event['target']['id'],
		);
		$subject = isset( $event['context']['subject_user_id'] ) ? get_userdata( $event['context']['subject_user_id'] ) : false;
		if ( $subject instanceof \WP_User ) {
			$tokens['author_name'] = $subject->display_name; }
		$to = $recipients['to'][0] ?? null;
		if ( is_array( $to ) && 'user' === ( $to['kind'] ?? null ) ) {
			$user = get_userdata( $to['id'] );
			if ( $user instanceof \WP_User ) {
				$tokens['recipient_name'] = $user->display_name; }
		}
		foreach ( array( 'record_title', 'record_url', 'status', 'previous_status', 'form_title', 'decision_reason', 'scheduled_at', 'expires_at' ) as $key ) {
			if ( isset( $event['context'][ $key ] ) && is_scalar( $event['context'][ $key ] ) && ! is_float( $event['context'][ $key ] ) ) {
				$tokens[ $key ] = $event['context'][ $key ]; }
		}
		if ( str_starts_with( $event['name'], 'content.' ) && null !== $this->pcov_content_tokens ) {
			$extra = ( $this->pcov_content_tokens )( $event, $recipients, $fields );
			if ( is_wp_error( $extra ) ) {
				return $extra; }
			if ( ! is_array( $extra ) ) {
				return self::pcov_error( 'pcov_notification_context_invalid', 403 ); }
			$tokens = array_replace( $tokens, $extra );
		} elseif ( array() !== $fields ) {
			return self::pcov_error( 'pcov_notification_context_unavailable', 503 ); }
		if ( in_array( 'action_url', $requested_tokens, true ) && in_array( $event['name'], array( 'account.verification_requested', 'account.password_reset_requested', 'guest.verification_requested' ), true ) ) {
			$factory  = 'guest.verification_requested' === $event['name'] ? $this->pcov_guest_link : $this->pcov_account_link;
			$expected = $subject instanceof \WP_User ? array(
				'kind' => 'user',
				'id'   => (int) $subject->ID,
			) : array(
				'kind' => 'subject',
				'id'   => $event['key'],
			);
			if ( array( $expected ) !== $recipients['to'] || array() !== $recipients['cc'] || array() !== $recipients['bcc'] || null === $factory ) {
				return self::pcov_error( 'pcov_notification_action_unavailable', 503 ); }
			$url = $factory( $event, $recipients );
			if ( is_wp_error( $url ) ) {
				return $url; }
			if ( ! is_string( $url ) || ! Pcov_Context::pcov_local_url( $url ) ) {
				return self::pcov_error( 'pcov_notification_action_unavailable', 503 ); }
			$tokens['action_url'] = $url;
		}
		return array_intersect_key( $tokens, array_flip( Pcov_NotificationTemplates::pcov_tokens( $event['name'], $fields ) ) );
	}
	/**
	 * Resolves an actual same-site public image for saved email branding.
	 *
	 * @since 0.1.0
	 * @param int $id Saved native attachment identifier.
	 * @return string|\WP_Error Actual public image URL or refusal.
	 */
	public function pcov_public_image( int $id ): string|\WP_Error {
		$post   = get_post( $id );
		$parent = $post instanceof \WP_Post && $post->post_parent > 0 ? get_post( $post->post_parent ) : null;
		$url    = wp_get_attachment_url( $id );
		if ( ! $post instanceof \WP_Post || 'attachment' !== $post->post_type || ! wp_attachment_is_image( $id ) || ! is_post_publicly_viewable( $post ) || '' !== $post->post_password || ( $parent instanceof \WP_Post && '' !== $parent->post_password ) || ! is_string( $url ) || ! Pcov_Context::pcov_local_url( $url ) ) {
			return self::pcov_error( 'pcov_notification_image_invalid', 403 ); }
		return $url;
	}

	/**
	 * Builds complete bounded recipient matches before delivery counts and pagination.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current authorized owner actor.
	 * @param string $search Plain recipient search, at most 200 bytes.
	 * @return array|\WP_Error Complete concrete references or explicit search-limit refusal.
	 */
	public function pcov_find_recipients( array $actor, string $search ): array|\WP_Error {
		if ( ! $this->pcov_policy->pcov_is_owner( $actor ) || 200 < strlen( $search ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		$users = get_users(
			array(
				'search'         => '*' . $search . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
				'number'         => 1001,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ID',
			)
		);
		$refs  = array();
		foreach ( $users as $id ) {
			$refs[] = array(
				'kind' => 'user',
				'id'   => (int) $id,
			); }
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return $settings; }
		foreach ( $settings['values']['approved_addresses'] ?? array() as $key => $email ) {
			if ( is_string( $email ) && ( false !== stripos( $email, $search ) || false !== stripos( $key, $search ) ) ) {
				$refs[] = array(
					'kind' => 'configured',
					'id'   => $key,
				); }
		}
		$scope = array(
			'resource_kind' => 'notification',
			'mode'          => 'policy',
			'predicate_key' => 'pcov_all_notifications',
			'subject_ids'   => array(),
			'excluded_ids'  => array(),
		);
		$seen  = array();
		for ( $page = 1; $page <= 10; ++$page ) {
			$rows = $this->pcov_repository->pcov_list_deliveries(
				$scope,
				array(
					'page'     => $page,
					'per_page' => 100,
				)
			);
			if ( is_wp_error( $rows ) ) {
				return $rows; }
			if ( 1000 < $rows['total'] ) {
				return self::pcov_error( 'pcov_notification_search_limit', 503 ); }
			foreach ( $rows['items'] as $item ) {
				$row = $this->pcov_repository->pcov_read_delivery( $item['id'] );
				if ( is_wp_error( $row ) ) {
					return $row; }
				if ( ! is_array( $row ) ) {
					return self::pcov_error( 'pcov_notification_search_changed', 409 ); }
				foreach ( array( 'to', 'cc', 'bcc' ) as $channel ) {
					foreach ( $row['recipient_ref'][ $channel ] as $ref ) {
						if ( 'subject' !== $ref['kind'] || isset( $seen[ $ref['id'] ] ) ) {
							continue; }
						$seen[ $ref['id'] ] = true;
						$source             = $this->pcov_read_event( $row['payload']['event'] );
						if ( is_wp_error( $source ) ) {
							return self::pcov_error( 'pcov_notification_search_unavailable', 503 ); }
						$email = $source['event']['context']['subject_email'] ?? null;
						if ( is_string( $email ) && false !== stripos( $email, $search ) ) {
							$refs[] = $ref; }
					}
				}
			}
			if ( $page * 100 >= $rows['total'] ) {
				break; }
		}
		return 1000 < count( $refs ) ? self::pcov_error( 'pcov_notification_search_limit', 503 ) : $refs;
	}
	/**
	 * Projects current recipient labels only for an authorized configured owner.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner actor.
	 * @param array $references Frozen To/CC/BCC references.
	 * @return array|\WP_Error Plain current labels or owner refusal.
	 */
	public function pcov_recipient_labels( array $actor, array $references ): array|\WP_Error {
		if ( ! $this->pcov_policy->pcov_is_owner( $actor ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return $settings; }
		$labels = array();
		foreach ( array( 'to', 'cc', 'bcc' ) as $channel ) {
			foreach ( $references[ $channel ] ?? array() as $reference ) {
				if ( 'user' === $reference['kind'] ) {
					$user  = get_userdata( $reference['id'] );
					$label = $user instanceof \WP_User ? $user->display_name . ' <' . $user->user_email . '>' : __( 'Unavailable user', 'portalcove' );
				} elseif ( 'configured' === $reference['kind'] ) {
					$label = $settings['values']['approved_addresses'][ $reference['id'] ] ?? __( 'Unavailable approved address', 'portalcove' );
				} else {
					$label = __( 'Account request recipient', 'portalcove' ); }
				$labels[] = sanitize_text_field( $label );
			}
		}
		return $labels;
	}
	/**
	 * Lists a policy-scoped bounded catalog and refuses silent truncation.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current owner actor.
	 * @param string $kind Notification template or saved form.
	 * @return array|\WP_Error Complete at-most-1000 saved definitions or refusal.
	 */
	public function pcov_catalog( array $actor, string $kind ): array|\WP_Error {
		if ( ! $this->pcov_policy->pcov_is_owner( $actor ) || ! in_array( $kind, array( 'notification_template', 'form' ), true ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		$target  = array(
			'kind'     => 'definition',
			'id'       => null,
			'type'     => $kind,
			'revision' => null,
		);
		$context = $this->pcov_context( $actor, 'pcov_definition_read', $target, array() );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$scope = $this->pcov_policy->pcov_scope( $actor, 'pcov_definition_read', array(), $context );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		$items = array();
		for ( $page = 1; $page <= 10; ++$page ) {
			$result = $this->pcov_definitions->pcov_list_definitions(
				$kind,
				$scope,
				array(
					'page'     => $page,
					'per_page' => 100,
				)
			);
			if ( is_wp_error( $result ) ) {
				return $result; }
			if ( 1000 < $result['total'] ) {
				return self::pcov_error( 'pcov_notification_catalog_limit', 503 ); }
			array_push( $items, ...$result['items'] );
			if ( count( $items ) >= $result['total'] ) {
				break; }
		}
		return $items;
	}
	/**
	 * Checks current saved referenced forms, fields, users and approved addresses.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner actor.
	 * @param array $payload Typed current template payload.
	 * @return true|\WP_Error Current finite dependencies or missing/private-field refusal.
	 */
	public function pcov_template_dependencies( array $actor, array $payload ): true|\WP_Error {
		if ( ! $this->pcov_policy->pcov_is_owner( $actor ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return $settings; }
		$eligible      = null;
		$route_choices = null;
		foreach ( $payload['form_ids'] as $id ) {
			$form = $this->pcov_definitions->pcov_get_definition( 'form', $id );
			if ( is_wp_error( $form ) ) {
				return $form; }
			if ( ! is_array( $form ) || 'enabled' !== $form['state'] ) {
				return self::pcov_error( 'pcov_notification_form_unavailable', 409 ); }
			$fields = array();
			$nodes  = $form['payload']['schema']['fields'] ?? array();
			while ( $nodes ) {
				$field = array_shift( $nodes );
				if ( ! is_array( $field ) ) {
					return self::pcov_error( 'pcov_notification_form_unavailable', 409 ); }
				if ( is_string( $field['id'] ?? null ) && ! in_array( $field['type'] ?? null, array( 'password', 'captcha', 'math_captcha' ), true ) && ! in_array( $field['binding']['key'] ?? null, array( 'post_password', 'user_pass' ), true ) ) {
					$fields[] = $field['id']; }
				foreach ( array_merge( $field['options']['children'] ?? array(), $field['options']['columns'] ?? array() ) as $child ) {
					$nodes[] = $child; }
			}
			$eligible = null === $eligible ? $fields : array_intersect( $eligible, $fields );
			if ( null !== $payload['route'] ) {
				$current_choices = array();
				foreach ( $form['payload']['schema']['fields'] ?? array() as $field ) {
					if ( ( $field['id'] ?? null ) === $payload['route']['field_id'] && in_array( $field['type'] ?? null, array( 'select', 'radio', 'multiselect', 'checkbox_group' ), true ) && null === ( $field['parent_id'] ?? null ) ) {
						foreach ( $field['options']['choices'] ?? array() as $choice ) {
							if ( is_string( $choice['value'] ?? null ) ) {
								$current_choices[] = $choice['value']; }
						}
					}
				}
				$route_choices = null === $route_choices ? $current_choices : array_intersect( $route_choices, $current_choices );
			}
		}
		if ( array() !== $payload['field_ids'] && ( null === $eligible || array_diff( $payload['field_ids'], $eligible ) ) ) {
			return self::pcov_error( 'pcov_notification_field_unavailable', 403 ); }
		if ( null !== $payload['route'] && ( null === $route_choices || array_diff( $payload['route']['choice_values'], $route_choices ) ) ) {
			return self::pcov_error( 'pcov_notification_route_unavailable', 409 ); }
		foreach ( array( 'to', 'cc', 'bcc' ) as $channel ) {
			foreach ( $payload['recipients'][ $channel ] as $ref ) {
				if ( ( 'user' === $ref['kind'] && ! get_userdata( $ref['id'] ) ) || ( 'configured' === $ref['kind'] && ! is_email( $settings['values']['approved_addresses'][ $ref['id'] ] ?? '' ) ) ) {
					return self::pcov_error( 'pcov_notification_recipient_unavailable', 409 ); }
			}
		}
		return true;
	}
	/**
	 * Records only finite request-local warning codes.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed internal setup/outcome code.
	 */
	public function pcov_warning( string $code ): void {
		if ( in_array( $code, array( 'pcov_email_transport_setup', 'pcov_email_transport_unverified', 'pcov_notification_transport_unconfigured', 'pcov_notification_attachment_unconfigured', 'pcov_notification_delivery_unresolved', 'pcov_notification_worker_unconfigured' ), true ) ) {
			$this->pcov_warnings[ $code ] = $code; }
	}
	/**
	 * Displays actionable owner-only setup warnings with the actual settings link.
	 *
	 * @since 0.1.0
	 */
	public function pcov_notices(): void {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) || ! $this->pcov_policy->pcov_is_owner( $actor ) ) {
			return; }
		$this->pcov_mail->pcov_status();
		foreach ( $this->pcov_warnings as $code ) {
			$message = 'pcov_notification_worker_unconfigured' === $code ? __( 'Queued notices need the scheduled delivery connection. Review Delivery settings.', 'portalcove' ) : __( 'Review email delivery settings. Provider setup and inbox delivery must be verified separately.', 'portalcove' );
			echo '<div class="notice notice-warning is-dismissible"><p><strong>' . esc_html__( 'PortalCove', 'portalcove' ) . '</strong> ' . esc_html( $message ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=pcov-notifications' ) ) . '">' . esc_html__( 'Email settings', 'portalcove' ) . '</a></p></div>';
		}
	}

	/**
	 * Renders one authorized existing settings view inside the root-owned admin frame.
	 *
	 * @since 0.1.0
	 * @param string   $surface Templates, transport, or delivery.
	 * @param int|null $template_id Optional. Actual selected saved template. Default null.
	 * @param array    $query Optional. Delivery list page/per_page/state/recipient. Default empty.
	 * @return string|\WP_Error Real controls with working endpoints or safe refusal.
	 */
	public function pcov_render( string $surface, ?int $template_id = null, array $query = array() ): string|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		if ( ! $this->pcov_policy->pcov_is_owner( $actor ) || ! in_array( $surface, array( 'templates', 'transport', 'delivery' ), true ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return $settings; }
		$target  = array(
			'kind'     => 'definition',
			'type'     => 'notifications',
			'id'       => null,
			'revision' => $settings['revision'],
		);
		$context = $this->pcov_context( $actor, 'pcov_settings_save', $target, array() );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$permission = $this->pcov_policy->pcov_decide( $actor, 'pcov_settings_save', $target, $context );
		if ( is_wp_error( $permission ) ) {
			return $permission; }
		if ( 'transport' === $surface ) {
			$pcov_email_transport_view = $this->pcov_mail->pcov_view( $actor, $context );
			if ( is_wp_error( $pcov_email_transport_view ) ) {
				return $pcov_email_transport_view; }
			$id       = wp_generate_uuid4();
			$feedback = filter_input( INPUT_GET, 'pcov_email_feedback', FILTER_UNSAFE_RAW );
			if ( in_array( $feedback, array( 'saved', 'check_delivery', 'review' ), true ) ) {
				$pcov_email_transport_view['feedback'] = match ( $feedback ) {
					'saved' => __( 'Email delivery settings saved.', 'portalcove' ),
					'check_delivery' => __( 'Test handoff recorded. Review its delivery status and check the recipient inbox separately.', 'portalcove' ),
					'review' => __( 'This change was not confirmed. Reload the current settings before trying again.', 'portalcove' ),
				};
			}
			$pcov_email_transport_view = array_merge(
				$pcov_email_transport_view,
				array(
					'save_url'          => admin_url( 'admin-post.php' ),
					'save_nonce'        => wp_create_nonce( 'pcov_email_transport_save' ),
					'test_url'          => admin_url( 'admin-post.php' ),
					'test_nonce'        => wp_create_nonce( 'pcov_email_test|' . $id ),
					'test_operation_id' => $id,
					'notifications_url' => admin_url( 'admin.php?page=pcov-notifications' ),
				)
			);
			ob_start();
			include PCOV_PATH . 'admin/email-transport.php';
			return (string) ob_get_clean();
		}
		if ( 'delivery' === $surface ) {
			$configuration = $this->pcov_queue->pcov_settings( $actor, $context );
			$records       = $this->pcov_queue->pcov_list( $actor, $query );
			foreach ( array( $configuration, $records ) as $result ) {
				if ( is_wp_error( $result ) ) {
					return $result; }
			}
			$pcov_delivery_view = array(
				'settings'          => $configuration,
				'records'           => $records,
				'query'             => $query,
				'nonce'             => wp_create_nonce( 'wp_rest' ),
				'list_endpoint'     => rest_url( 'portalcove/v1/notifications/delivery' ),
				'settings_endpoint' => rest_url( 'portalcove/v1/notifications/queue' ),
				'ticket_endpoint'   => rest_url( 'portalcove/v1/notifications/delivery/ticket' ),
				'action_endpoint'   => rest_url( 'portalcove/v1/notifications/delivery/actions' ),
			);
			wp_enqueue_script( 'pcov-delivery', PCOV_URL . 'assets/js/pcov-delivery.js', array( 'wp-i18n' ), PCOV_VERSION, true );
			wp_set_script_translations( 'pcov-delivery', 'portalcove', PCOV_PATH . 'languages' );
			ob_start();
			include PCOV_PATH . 'admin/delivery.php';
			return (string) ob_get_clean();
		}
		$templates = $this->pcov_catalog( $actor, 'notification_template' );
		$forms     = $this->pcov_catalog( $actor, 'form' );
		foreach ( array( $templates, $forms ) as $result ) {
			if ( is_wp_error( $result ) ) {
				return $result; }
		}
		if ( ! current_user_can( 'list_users' ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		$users = get_users(
			array(
				'number'  => 1001,
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);
		if ( 1000 < count( $users ) ) {
			return self::pcov_error( 'pcov_notification_catalog_limit', 503 ); }
		$pcov_notifications_view = array(
			'routing'           => $settings,
			'nonce'             => wp_create_nonce( 'wp_rest' ),
			'template_endpoint' => rest_url( 'portalcove/v1/notification-templates' ),
			'routing_endpoint'  => rest_url( 'portalcove/v1/notification-routing' ),
			'roles'             => wp_roles()->get_names(),
			'users'             => array(),
			'forms'             => array(),
			'fields'            => array(),
			'route_fields'      => array(),
			'templates'         => array(),
			'public_images'     => array(),
		);
		foreach ( $users as $user ) {
			$pcov_notifications_view['users'][] = array(
				'id'    => (int) $user->ID,
				'label' => $user->display_name . ' <' . $user->user_email . '>',
			); }
		foreach ( $templates as $template ) {
			$pcov_notifications_view['templates'][] = array(
				'id'    => $template['id'],
				'event' => $template['payload']['event'],
				'label' => $template['payload']['label'],
			);
			if ( $template_id === $template['id'] ) {
				$pcov_notifications_view['template'] = $template; }
		}
		if ( null !== $template_id && ! isset( $pcov_notifications_view['template'] ) ) {
			return self::pcov_error( 'pcov_not_found', 404 ); }
		$seen = array();
		foreach ( $forms as $form ) {
			/* translators: %d: Saved form identifier. */
			$pcov_notifications_view['forms'][] = array(
				'id'    => $form['id'],
				/* translators: %d: Saved form identifier. */
				'label' => $form['payload']['schema']['ui']['title'] ?? sprintf( __( 'Form %d', 'portalcove' ), $form['id'] ),
			);
			$nodes                              = $form['payload']['schema']['fields'] ?? array();
			$nested                             = array();
			while ( $nodes ) {
				$field = array_shift( $nodes );
				foreach ( array_merge( $field['options']['children'] ?? array(), $field['options']['columns'] ?? array() ) as $child ) {
					if ( is_array( $child ) && is_string( $child['id'] ?? null ) ) {
						$nested[ $child['id'] ] = true;
						$nodes[]                = $child; }
				}
				if ( ! is_array( $field ) || ! is_string( $field['id'] ?? null ) || isset( $seen[ $field['id'] ] ) || in_array( $field['type'] ?? null, array( 'password', 'captcha', 'math_captcha' ), true ) || in_array( $field['binding']['key'] ?? null, array( 'post_password', 'user_pass' ), true ) ) {
					continue; }
				$seen[ $field['id'] ]                = true;
				$option                              = array(
					'id'    => $field['id'],
					'label' => $field['label'] ?? $field['id'],
				);
				$pcov_notifications_view['fields'][] = $option;
				if ( ! isset( $nested[ $field['id'] ] ) && in_array( $field['type'] ?? null, array( 'select', 'radio', 'checkbox_group', 'multiselect' ), true ) && is_array( $field['options']['choices'] ?? null ) ) {
					$option['choices']                         = $field['options']['choices'];
					$pcov_notifications_view['route_fields'][] = $option; }
			}
		}
		$images = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'numberposts'    => 100,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		foreach ( $images as $image ) {
			if ( ! is_wp_error( $this->pcov_public_image( $image->ID ) ) ) {
				$pcov_notifications_view['public_images'][] = array(
					'id'    => $image->ID,
					'label' => get_the_title( $image ),
				); }
		}
		wp_enqueue_script( 'pcov-notifications', PCOV_URL . 'assets/js/pcov-notifications.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		wp_set_script_translations( 'pcov-notifications', 'portalcove', PCOV_PATH . 'languages' );
		ob_start();
		echo '<nav aria-label="' . esc_attr__( 'Notification templates', 'portalcove' ) . '"><a href="' . esc_url( admin_url( 'admin.php?page=pcov-notifications' ) ) . '">' . esc_html__( 'New template', 'portalcove' ) . '</a>';
		foreach ( $templates as $template ) {
			echo ' <a href="' . esc_url( add_query_arg( 'template_id', $template['id'], admin_url( 'admin.php?page=pcov-notifications' ) ) ) . '"' . ( $template_id === $template['id'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $template['payload']['label'] ) . '</a>'; }
		echo '</nav>';
		include PCOV_PATH . 'admin/notifications.php';
		return (string) ob_get_clean();
	}

	/**
	 * Returns a fixed safe refusal without source, recipient or transport details.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed internal error key.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe actionable failure.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'Review the current notification settings and try this action again.', 'portalcove' ), array( 'status' => $status ) );
	}
}
