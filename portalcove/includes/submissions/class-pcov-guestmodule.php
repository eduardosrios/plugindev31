<?php
/**
 * Cookie-bound guest scope, draft and accepted-command composition.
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
 * Composes fixed guest workflows without accepting browser authority.
 *
 * @since 0.1.0
 */
final class Pcov_GuestModule {
	/**
	 * Current owned guest records.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressGuestRepository
	 */
	private Pcov_WordPressGuestRepository $pcov_repository;
	/**
	 * Same request-private actor issuer as every other service.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current saved form compiler.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Current native logical revisions.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Real native content commands.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressContentService
	 */
	private Pcov_WordPressContentService $pcov_content;
	/**
	 * Durable completed command receipts.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Independent scope and progress coordinator.
	 *
	 * @since 0.1.0
	 * @var Pcov_GuestScopes
	 */
	private Pcov_GuestScopes $pcov_scopes;
	/**
	 * Purpose-bound email link service.
	 *
	 * @since 0.1.0
	 * @var Pcov_GuestVerification
	 */
	private Pcov_GuestVerification $pcov_verification;
	/**
	 * Finite genuine integration callbacks.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_dependencies = array();
	/**
	 * Actual admission contexts issued in this request only.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_entries = array();
	/**
	 * Current request browser cookie, never persisted by this service.
	 *
	 * @since 0.1.0
	 * @var string|null
	 */
	private ?string $pcov_browser = null;
	/**
	 * Actual renderer injected after finite module composition.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormRuntime|null
	 */
	private ?Pcov_FormRuntime $pcov_runtime = null;

	/**
	 * Composes the released services with narrowly named real adapters.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressGuestRepository $repository Guest records.
	 * @param Pcov_WordPressActorResolver   $actors Shared actor issuer.
	 * @param Pcov_FormService              $forms Current saved form compiler.
	 * @param Pcov_Policy                   $policy Shared current policy.
	 * @param Pcov_DefinitionRepository     $definitions Current revisions.
	 * @param Pcov_WordPressContentService  $content Actual native writer.
	 * @param Pcov_OperationRepository      $operations Durable command journal.
	 * @param string                        $verification_url Actual local confirmation landing URL.
	 * @param array                         $dependencies Finite locker/challenge_adapter/account/notice/dispatch_actor/cleanup callbacks.
	 * @throws \InvalidArgumentException When an integration key is unknown or not callable.
	 */
	public function __construct( Pcov_WordPressGuestRepository $repository, Pcov_WordPressActorResolver $actors, Pcov_FormService $forms, Pcov_Policy $policy, Pcov_DefinitionRepository $definitions, Pcov_WordPressContentService $content, Pcov_OperationRepository $operations, string $verification_url, array $dependencies = array() ) {
		$keys = array( 'locker', 'challenge_adapter', 'account', 'notice', 'dispatch_actor', 'cleanup' );
		if ( array_diff( array_keys( $dependencies ), $keys ) ) {
			throw new \InvalidArgumentException( 'Unknown guest integration.' );
		}
		foreach ( $dependencies as $key => $callback ) {
			if ( ! is_callable( $callback ) ) {
				throw new \InvalidArgumentException( 'Guest integrations must be callable.' );
			}
			$this->pcov_dependencies[ $key ] = \Closure::fromCallable( $callback );
		}
		$this->pcov_repository   = $repository;
		$this->pcov_actors       = $actors;
		$this->pcov_forms        = $forms;
		$this->pcov_definitions  = $definitions;
		$this->pcov_content      = $content;
		$this->pcov_operations   = $operations;
		$this->pcov_verification = new Pcov_GuestVerification( $repository, $forms, array( $this, 'pcov_verification_guard' ), $verification_url );
		$this->pcov_scopes       = new Pcov_GuestScopes( $repository, $forms, $actors, $policy, $this->pcov_verification, array( $this, 'pcov_guard' ), array( $this, 'pcov_association' ), $this->pcov_dependencies['cleanup'] ?? null, null, $operations );
	}

	/**
	 * Creates a browser-bound, short-lived ticket after current form/scope reads.
	 *
	 * @since 0.1.0
	 * @param int    $form_id Current saved form.
	 * @param string $action Fixed action.
	 * @param string $placement Current trusted placement.
	 * @param bool   $create_browser Whether rendering may issue the opaque browser cookie.
	 * @return array|\WP_Error Fixed ticket presentation, never an actor or raw handle.
	 */
	public function pcov_ticket( int $form_id, string $action, string $placement = 'pcov_guest', bool $create_browser = false ): array|\WP_Error {
		$actions = array( 'open', 'draft', 'submit', 'progress', 'clear', 'request_verification', 'account', 'media' );
		if ( 0 !== get_current_user_id() || ! in_array( $action, $actions, true ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $placement ) ) {
			return self::pcov_error( 'pcov_guest_entry_denied', 403 );
		}
		$browser = $this->pcov_browser( $create_browser );
		if ( is_wp_error( $browser ) ) {
			return $browser;
		}
		$form = $this->pcov_forms->pcov_load( $form_id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$config = Pcov_GuestScopes::pcov_configuration( $form );
		if ( is_wp_error( $config ) || 'enabled' !== $form['status'] ) {
			return is_wp_error( $config ) ? $config : self::pcov_error( 'pcov_guest_unavailable', 403 );
		}
		$current = $this->pcov_current( $form_id );
		if ( is_wp_error( $current ) && 'open' !== $action ) {
			return $current;
		}
		if ( is_wp_error( $current ) && ! in_array( $current->get_error_code(), array( 'pcov_guest_cookie_missing', 'pcov_not_found', 'pcov_guest_changed' ), true ) ) {
			return $current;
		}
		$scope  = is_array( $current ) ? $current['scope'] : null;
		$target = is_array( $current ) ? $current['target'] : array(
			'kind'     => 'post',
			'type'     => $form['target']['type'],
			'id'       => null,
			'revision' => null,
		);
		if ( 'open' !== $action && null === $target['id'] ) {
			return self::pcov_error( 'pcov_guest_draft_unavailable', 409 );
		}
		$ticket = array(
			'version'        => 1,
			'action'         => $action,
			'form_id'        => $form_id,
			'form_revision'  => $form['revision'],
			'scope_id'       => $scope['id'] ?? null,
			'scope_revision' => $scope['revision'] ?? null,
			'target'         => $target,
			'operation_id'   => wp_generate_uuid4(),
			'placement_key'  => $placement,
			'expires_at'     => in_array( $action, array( 'progress', 'clear', 'media' ), true ) ? min( time() + 86400, (int) strtotime( $scope['expires_at'] . ' UTC' ) ) : time() + 600,
			'purpose_digest' => null,
		);
		return $this->pcov_seal( $ticket, $browser );
	}

	/**
	 * Resolves a current scope and its real native target from the HttpOnly cookie.
	 *
	 * @since 0.1.0
	 * @param int $form_id Actual saved form.
	 * @return array|\WP_Error Internal current actor/form/scope/target, never public JSON.
	 */
	public function pcov_current( int $form_id ): array|\WP_Error {
		if ( 0 !== get_current_user_id() ) {
			return self::pcov_error( 'pcov_guest_entry_denied', 403 );
		}
		$handle = self::pcov_cookie( 'pcov_guest_' . $form_id );
		if ( null === $handle ) {
			return self::pcov_error( 'pcov_guest_cookie_missing', 401 );
		}
		$actor = $this->pcov_actors->pcov_guest( $handle, $form_id );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$facts = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		$scope = $this->pcov_repository->pcov_read_private_scope( $facts['scope']['id'] );
		$form  = $this->pcov_forms->pcov_load( $form_id );
		if ( is_wp_error( $scope ) || is_wp_error( $form ) ) {
			return is_wp_error( $scope ) ? $scope : $form;
		}
		$config = Pcov_GuestScopes::pcov_configuration( $form );
		if ( is_wp_error( $config ) || ! is_array( $scope ) || 'enabled' !== $form['status'] || $scope['form_revision'] !== $form['revision'] || ( $config['owner_user_id'] ?? null ) !== $scope['owner_user_id'] ) {
			return is_wp_error( $config ) ? $config : self::pcov_error( 'pcov_guest_changed', 409 );
		}
		$revision = null === $scope['draft_id'] ? null : $this->pcov_definitions->pcov_object_revision( 'post', $scope['draft_id'] );
		if ( is_wp_error( $revision ) ) {
			return $revision;
		}
		return array(
			'actor'  => $actor,
			'scope'  => $scope,
			'form'   => $form,
			'config' => $config,
			'target' => array(
				'kind'     => 'post',
				'type'     => $form['target']['type'],
				'id'       => $scope['draft_id'],
				'revision' => $revision,
			),
		);
	}

	/**
	 * Opens/resumes a guest only after a genuine browser-bound final entry gate.
	 *
	 * @since 0.1.0
	 * @param string     $sealed Server-issued action ticket.
	 * @param array|null $challenge Ephemeral provider response only.
	 * @param bool       $remember Explicit seven-day cookie/scope opt-in.
	 * @return array|\WP_Error Safe opened state; raw cookie handle never leaves this service.
	 */
	public function pcov_open( string $sealed, #[\SensitiveParameter] ?array $challenge = null, bool $remember = false ): array|\WP_Error {
		$entry = $this->pcov_admit( $sealed, 'open', $challenge );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		if ( null === $entry['ticket']['scope_id'] ) {
			$context             = $entry['context'];
			$context['remember'] = $remember;
			$this->pcov_entries[ $context['operation_id'] ]['context'] = $context;
			$opened = $this->pcov_scopes->pcov_open( $entry['actor'], $entry['form']['form_id'], $context );
			if ( is_wp_error( $opened ) ) {
				return $opened;
			}
			$cookie = $this->pcov_set_cookie( 'pcov_guest_' . $entry['form']['form_id'], $opened['raw_handle'], strtotime( $opened['scope']['expires_at'] . ' UTC' ) );
			if ( is_wp_error( $cookie ) ) {
				return $cookie;
			}
		}
		$current = $this->pcov_current( $entry['form']['form_id'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$held = $this->pcov_hold( $current );
		return is_wp_error( $held ) ? $held : array(
			'state'   => 'open',
			'message' => __( 'Your private guest draft is ready.', 'portalcove' ),
		);
	}

	/**
	 * Exposes the exact C11 guest adapter after current native scope authorization.
	 *
	 * @since 0.1.0
	 * @param array $form Actual current TrustedForm from C11.
	 * @param array $options Trusted placement options.
	 * @return array|\WP_Error Internal trusted adapter model, never posted authority.
	 */
	public function pcov_form_actor( array $form, array $options ): array|\WP_Error {
		$current = $this->pcov_current( $form['form_id'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( $current['form'] !== $form || ( isset( $options['post_id'] ) && $options['post_id'] !== $current['target']['id'] ) || null === $current['target']['id'] ) {
			return self::pcov_error( 'pcov_guest_changed', 409 );
		}
		$placement = $options['placement_key'] ?? 'pcov_guest';
		$progress  = $this->pcov_scopes->pcov_load_progress( $current['actor'], $current['target'], $placement );
		if ( is_wp_error( $progress ) ) {
			return $progress;
		}
		return array(
			'actor'     => $current['actor'],
			'target'    => $current['target'],
			'operation' => 'pcov_guest_save_draft',
			'values'    => $progress['input']['values'] ?? array(),
			'transport' => array(
				'ticket_url' => rest_url( 'portalcove/v1/guests/forms/' . $form['form_id'] . '/submission-ticket' ),
				'submit_url' => rest_url( 'portalcove/v1/guests/forms/' . $form['form_id'] . '/submissions' ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
			),
		);
	}

	/**
	 * Issues or verifies only the current browser's held-draft media authority.
	 *
	 * @since 0.1.0
	 * @param int         $form_id Current saved form identity.
	 * @param string|null $sealed Existing purpose-bound media context, or null at trusted rendering.
	 * @return array|\WP_Error Fresh actor/form/target and opaque context; never a native-library grant.
	 */
	public function pcov_media_context( int $form_id, ?string $sealed = null ): array|\WP_Error {
		$current = $this->pcov_current( $form_id );
		if ( 0 !== get_current_user_id() || is_wp_error( $current ) ) {
			return is_wp_error( $current ) ? $current : self::pcov_error( 'pcov_guest_entry_denied', 403 );
		}
		if ( null === $current['target']['id'] ) {
			return self::pcov_error( 'pcov_guest_draft_required', 409 );
		}
		if ( null !== $sealed ) {
			$ticket = $this->pcov_unseal( $sealed );
			if ( is_wp_error( $ticket ) ) {
				return $ticket;
			}
			if ( 'media' !== $ticket['action'] || $ticket['form_id'] !== $form_id || $ticket['form_revision'] !== $current['form']['revision'] || $ticket['scope_id'] !== $current['scope']['id'] || $ticket['target'] !== $current['target'] ) {
				return self::pcov_error( 'pcov_guest_changed', 409 );
			}
		} else {
			$issued = $this->pcov_ticket( $form_id, 'media' );
			if ( is_wp_error( $issued ) ) {
				return $issued;
			}
			$sealed = $issued['ticket'];
		}
		return array(
			'actor'       => $current['actor'],
			'form'        => $current['form'],
			'target'      => $current['target'],
			'context_key' => $sealed,
		);
	}

	/**
	 * Executes only one exact draft/final command and safely recovers terminal receipts.
	 *
	 * @since 0.1.0
	 * @param string     $sealed Exact server-issued operation ticket.
	 * @param array      $input Current typed input, never actor/schema/target declarations.
	 * @param array|null $challenge Ephemeral final response, never retained.
	 * @return array|\WP_Error Genuine native operation result or refusal.
	 */
	public function pcov_submit( string $sealed, array $input, #[\SensitiveParameter] ?array $challenge = null ): array|\WP_Error {
		$ticket = $this->pcov_unseal( $sealed );
		if ( 0 !== get_current_user_id() || is_wp_error( $ticket ) || ! in_array( $ticket['action'], array( 'draft', 'submit' ), true ) ) {
			return is_wp_error( $ticket ) ? $ticket : self::pcov_error( 'pcov_guest_entry_denied', 403 );
		}
		$recovered = $this->pcov_recover( $ticket );
		if ( null !== $recovered ) {
			return $recovered;
		}
		$entry = $this->pcov_admit( $sealed, $ticket['action'], $challenge );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$current = $entry['current'];
		$context = $entry['context'];
		if ( 'submit' === $ticket['action'] ) {
			if ( null === $this->pcov_runtime ) {
				return self::pcov_error( 'pcov_guest_runtime_unavailable', 503 );
			}
			$prepared = $this->pcov_scopes->pcov_prepare_submission( $current['actor'], $current['target'], $input, $context );
			if ( is_wp_error( $prepared ) ) {
				return $prepared;
			}
		}
		$result = $this->pcov_content->pcov_submit( $current['actor'], $entry['form']['form_id'], $current['target'], $input, $context );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'submit' === $ticket['action'] ) {
			$agreement = $this->pcov_runtime->pcov_record_agreements( $current['actor'], $entry['form']['form_id'], $entry['form']['revision'], $input, $result );
			if ( is_wp_error( $agreement ) ) {
				return $agreement;
			}
			$closed = $this->pcov_scopes->pcov_finish_submission( $current['actor'], $result, $context );
			if ( is_wp_error( $closed ) ) {
				return $closed;
			}
		}
		return $result;
	}

	/**
	 * Saves or explicitly discards only this scope's bounded unfinished snapshot.
	 *
	 * @since 0.1.0
	 * @param string $sealed Exact progress/clear ticket.
	 * @param array  $input Nonsecret typed input.
	 * @param int    $step Current zero-based step.
	 * @param bool   $clear Whether the deliberate action is discard.
	 * @return array|\WP_Error Current actual scope receipt.
	 */
	public function pcov_progress( string $sealed, array $input, int $step, bool $clear = false ): array|\WP_Error {
		$entry = $this->pcov_admit( $sealed, $clear ? 'clear' : 'progress' );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$current         = $entry['current'];
		$context         = $entry['context'];
		$context['step'] = $step;
		$this->pcov_entries[ $context['operation_id'] ]['context'] = $context;
		return $clear ? $this->pcov_scopes->pcov_clear_progress( $current['actor'], $current['target'], $context ) : $this->pcov_scopes->pcov_save_progress( $current['actor'], $current['target'], $input, $context );
	}

	/**
	 * Accepts a verification notice only after its real source journal is completed.
	 *
	 * @since 0.1.0
	 * @param string $sealed Exact request-verification ticket.
	 * @return array|\WP_Error Safe pending state; no sent-mail claim or raw link.
	 */
	public function pcov_request_verification( string $sealed ): array|\WP_Error {
		$entry = $this->pcov_admit( $sealed, 'request_verification' );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		if ( ! isset( $this->pcov_dependencies['notice'] ) ) {
			return self::pcov_error( 'pcov_guest_notice_unavailable', 503 );
		}
		$current = $entry['current'];
		$result  = $this->pcov_scopes->pcov_request_verification( $current['actor'], $current['target'], $entry['context'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$accepted = ( $this->pcov_dependencies['notice'] )( $result['event'] );
		return is_wp_error( $accepted ) ? $accepted : ( is_array( $accepted ) ? array(
			'state'   => 'pending',
			'message' => __( 'Your verification request was accepted. Check your email when delivery completes.', 'portalcove' ),
		) : self::pcov_error( 'pcov_guest_notice_unavailable', 503 ) );
	}

	/**
	 * Verifies the original post provenance and exact durable C12 receipt.
	 *
	 * @since 0.1.0
	 * @param array $scope Actual current safe scope.
	 * @param array $form Actual current TrustedForm.
	 * @param array $result Actual C12 receipt, never posted.
	 * @param array $context Fixed draft/final association phase.
	 * @return true|\WP_Error Genuine exact scope/object association.
	 */
	public function pcov_association( array $scope, array $form, array $result, array $context ): true|\WP_Error {
		$operation = $this->pcov_operations->pcov_read_operation( $result['operation_id'] ?? '' );
		if ( is_wp_error( $operation ) ) {
			return $operation;
		}
		$post = get_post( $result['resource']['id'] ?? 0 );
		if ( ! is_array( $operation ) || 'completed' !== $operation['state'] || $operation['result'] !== $result || ! $post instanceof \WP_Post || 'post' !== ( $result['resource']['kind'] ?? null ) || ( $result['data']['form_id'] ?? null ) !== $form['form_id'] || $post->post_type !== $form['target']['type'] || (int) $post->post_author !== $scope['owner_user_id'] || (int) get_post_meta( $post->ID, '_pcov_guest_scope_id', true ) !== $scope['id'] || (int) get_post_meta( $post->ID, '_pcov_form_id', true ) !== $form['form_id'] || (int) get_post_meta( $post->ID, '_pcov_guest_form_revision', true ) !== $form['revision'] ) {
			return self::pcov_error( 'pcov_guest_association_denied', 403 );
		}
		$hold  = $this->pcov_hold_key( $scope );
		$phase = $context['phase'] ?? 'held';
		if ( get_post_meta( $post->ID, '_pcov_operation_id', true ) !== $hold || ( 'final' === ( $context['phase'] ?? null ) ? ( $scope['draft_id'] !== $post->ID || '1' !== get_post_meta( $post->ID, '_pcov_accepted', true ) ) : ( ( 'held' === $phase && $result['operation_id'] !== $hold ) || ! in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ) ) ) {
			return self::pcov_error( 'pcov_guest_association_denied', 403 );
		}
		return true;
	}

	/**
	 * Accepts only contexts admitted by this instance for the exact current guest.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed C18 entry action.
	 * @param array  $actor Actual issued actor.
	 * @param array  $form Actual current saved form.
	 * @param array  $context Request-private admitted context.
	 * @return true|\WP_Error Actual gate result.
	 */
	public function pcov_guard( string $action, array $actor, array $form, array $context ): true|\WP_Error {
		$entry = $this->pcov_entries[ $context['operation_id'] ?? '' ] ?? null;
		$names = array(
			'open'                 => 'guest_open',
			'progress'             => 'guest_progress',
			'clear'                => 'guest_progress',
			'submit'               => 'guest_submit',
			'request_verification' => 'guest_verification_request',
		);
		$fresh = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		return is_array( $entry ) && $entry['context'] === $context && ( $names[ $entry['ticket']['action'] ] ?? null ) === $action && $entry['actor'] === $actor && $entry['form'] === $form ? true : self::pcov_error( 'pcov_guest_entry_denied', 403 );
	}

	/**
	 * Checks a deliberate browser-admitted verification POST without issuing guest access.
	 *
	 * @since 0.1.0
	 * @param array $scope Actual public scope from the token-bound lookup.
	 * @param array $form Current saved form.
	 * @param array $context Request-private verification context.
	 * @return true|\WP_Error Exact admitted purpose/object proof.
	 */
	public function pcov_verification_guard( array $scope, array $form, array $context ): true|\WP_Error {
		$entry = $this->pcov_entries[ $context['operation_id'] ?? '' ] ?? null;
		return is_array( $entry ) && 'verify' === $entry['ticket']['action'] && $entry['context'] === $context && $entry['form'] === $form && $entry['ticket']['scope_id'] === $scope['id'] && $entry['ticket']['scope_revision'] === $scope['revision'] ? true : self::pcov_error( 'pcov_guest_entry_denied', 403 );
	}

	/**
	 * Materializes the mandatory held object once, never replaying an uncertain command.
	 *
	 * @since 0.1.0
	 * @param array $current Actual current scope/form/actor/target.
	 * @return array|\WP_Error Current bound scope or safe refusal.
	 */
	private function pcov_hold( array $current ): array|\WP_Error {
		if ( null !== $current['scope']['draft_id'] ) {
			return $this->pcov_repository->pcov_public( $current['scope'] );
		}
		$key     = $this->pcov_hold_key( $current['scope'] );
		$receipt = $this->pcov_operations->pcov_read_operation( $key );
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( is_array( $receipt ) && 'completed' !== $receipt['state'] ) {
			return self::pcov_error( 'pcov_guest_uncertain', 409 );
		}
		$context = array(
			'form_revision'           => $current['form']['revision'],
			'expected_revision'       => null,
			'expected_scope_revision' => $current['scope']['revision'],
			'operation_id'            => $key,
			'mode'                    => 'draft',
		);
		$result  = is_array( $receipt ) ? $receipt['result'] : $this->pcov_content->pcov_submit(
			$current['actor'],
			$current['form']['form_id'],
			$current['target'],
			array(
				'values'       => array(),
				'clear_fields' => array(),
			),
			$context
		);
		return is_wp_error( $result ) ? $result : $this->pcov_scopes->pcov_bind_draft( $current['actor'], $result, $context );
	}

	/**
	 * Derives the single held-create command from immutable nonsecret scope identity.
	 *
	 * @since 0.1.0
	 * @param array $scope Actual scope reference.
	 * @return string Stable finite operation key.
	 */
	private function pcov_hold_key( array $scope ): string {
		return 'pcov_guest_hold_' . substr( hash( 'sha256', implode( '|', array( $scope['id'], $scope['form_id'], $scope['form_revision'] ) ) ), 0, 44 );
	}

	/**
	 * Reconciles only a completed exact command, including lost terminal acknowledgements.
	 *
	 * @since 0.1.0
	 * @param array $ticket Validated browser-bound original operation ticket.
	 * @return array|null|\WP_Error Existing genuine result, absent command or safe refusal.
	 */
	private function pcov_recover( array $ticket ): array|null|\WP_Error {
		$receipt = $this->pcov_operations->pcov_read_operation( $ticket['operation_id'] );
		if ( is_wp_error( $receipt ) || null === $receipt ) {
			return $receipt;
		}
		if ( 'completed' !== $receipt['state'] ) {
			return self::pcov_error( 'pcov_guest_uncertain', 409 );
		}
		$handle = self::pcov_cookie( 'pcov_guest_' . $ticket['form_id'] );
		$scope  = null === $handle ? null : $this->pcov_repository->pcov_find_scope_digest( hash( 'sha256', $handle ) );
		$form   = $this->pcov_forms->pcov_load( $ticket['form_id'], $ticket['form_revision'] );
		if ( is_wp_error( $scope ) || is_wp_error( $form ) ) {
			return is_wp_error( $scope ) ? $scope : $form;
		}
		if ( ! is_array( $scope ) || ! in_array( $scope['state'], array( 'open', 'submitted' ), true ) || $scope['id'] !== $ticket['scope_id'] || $scope['form_revision'] !== $ticket['form_revision'] || $scope['draft_id'] !== $ticket['target']['id'] || 'enabled' !== $form['status'] || ( $receipt['result']['resource']['id'] ?? null ) !== $scope['draft_id'] ) {
			return self::pcov_error( 'pcov_guest_recovery_denied', 403 );
		}
		$proof = $this->pcov_association( $scope, $form, $receipt['result'], array( 'phase' => 'submit' === $ticket['action'] ? 'final' : 'draft' ) );
		if ( true !== $proof ) {
			return $proof;
		}
		if ( 'submit' === $ticket['action'] && null === $this->pcov_runtime ) {
			return self::pcov_error( 'pcov_guest_runtime_unavailable', 503 );
		}
		if ( 'submit' === $ticket['action'] && 'submitted' === $scope['state'] ) {
			$agreement = $this->pcov_runtime->pcov_read_guest_agreements( $receipt['result'] );
			if ( is_wp_error( $agreement ) ) {
				return $agreement;
			}
		}
		if ( 'submit' === $ticket['action'] && 'open' === $scope['state'] ) {
			$actor = $this->pcov_actors->pcov_guest( $handle, $form['form_id'] );
			if ( is_wp_error( $actor ) ) {
				return $actor;
			}
			$agreement = $this->pcov_runtime->pcov_record_agreements( $actor, $form['form_id'], $form['revision'], array(), $receipt['result'] );
			if ( is_wp_error( $agreement ) ) {
				return $agreement;
			}
			$closed = $this->pcov_scopes->pcov_finish_submission( $actor, $receipt['result'], array( 'operation_id' => $ticket['operation_id'] ) );
			if ( is_wp_error( $closed ) ) {
				return $closed;
			}
		}
		return $receipt['result'];
	}

	/**
	 * Admits a fixed action after cookie-bound CSRF, current binding, rate and protection.
	 *
	 * @since 0.1.0
	 * @param string     $sealed Exact server ticket.
	 * @param string     $action Expected fixed action.
	 * @param array|null $challenge Ephemeral final provider response.
	 * @return array|\WP_Error Internal actor/form/context, never public JSON.
	 */
	private function pcov_admit( string $sealed, string $action, #[\SensitiveParameter] ?array $challenge = null ): array|\WP_Error {
		$ticket = $this->pcov_unseal( $sealed );
		if ( is_wp_error( $ticket ) || $ticket['action'] !== $action || 0 !== get_current_user_id() ) {
			return is_wp_error( $ticket ) ? $ticket : self::pcov_error( 'pcov_guest_entry_denied', 403 );
		}
		$form = $this->pcov_forms->pcov_load( $ticket['form_id'], $ticket['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$config = Pcov_GuestScopes::pcov_configuration( $form );
		if ( is_wp_error( $config ) || 'enabled' !== $form['status'] ) {
			return is_wp_error( $config ) ? $config : self::pcov_error( 'pcov_guest_entry_denied', 403 );
		}
		$current = null;
		if ( 'verify' === $action ) {
			$scope = $this->pcov_repository->pcov_read_private_scope( $ticket['scope_id'] );
			if ( is_wp_error( $scope ) || ! is_array( $scope ) || 'open' !== $scope['state'] || $scope['form_id'] !== $form['form_id'] || $scope['form_revision'] !== $form['revision'] || $scope['revision'] !== $ticket['scope_revision'] || $scope['draft_id'] !== $ticket['target']['id'] || strtotime( $scope['expires_at'] . ' UTC' ) <= time() ) {
				return is_wp_error( $scope ) ? $scope : self::pcov_error( 'pcov_guest_changed', 409 );
			}
			$actor = $this->pcov_actors->pcov_public( 'form' );
		} elseif ( null !== $ticket['scope_id'] ) {
			$current = $this->pcov_current( $form['form_id'] );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$comparison = $current['target'];
			if ( 'clear' === $action ) {
				$comparison['revision'] = $ticket['target']['revision'];
			}
			if ( $current['scope']['id'] !== $ticket['scope_id'] || ( ! in_array( $action, array( 'progress', 'clear', 'request_verification' ), true ) && $current['scope']['revision'] !== $ticket['scope_revision'] ) || $comparison !== $ticket['target'] ) {
				return self::pcov_error( 'pcov_guest_changed', 409 );
			}
			$actor = $current['actor'];
		} elseif ( 'open' === $action ) {
			$existing = $this->pcov_current( $form['form_id'] );
			if ( is_array( $existing ) ) {
				return self::pcov_error( 'pcov_guest_changed', 409 );
			}
			if ( ! in_array( $existing->get_error_code(), array( 'pcov_guest_cookie_missing', 'pcov_not_found', 'pcov_guest_changed' ), true ) ) {
				return $existing;
			}
			$actor = $this->pcov_actors->pcov_public( 'form' );
		} else {
			return self::pcov_error( 'pcov_guest_entry_denied', 403 );
		}
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$rate = $this->pcov_rate( $action );
		if ( true !== $rate ) {
			return $rate;
		}
		$fixed = array(
			'open'    => 'guest_open',
			'submit'  => 'guest_submit',
			'account' => 'registration',
		);
		if ( isset( $fixed[ $action ] ) ) {
			$protected = $this->pcov_protection( $actor, $fixed[ $action ], $challenge );
			if ( true !== $protected ) {
				return $protected;
			}
		}
		$context = array(
			'operation_id'            => $ticket['operation_id'],
			'operation'               => 'account' === $action ? 'pcov_account_register' : ( 'open' === $action ? 'pcov_guest_open' : ( 'submit' === $action ? 'pcov_content_edit' : 'pcov_guest_save_draft' ) ),
			'form_revision'           => $form['revision'],
			'expected_revision'       => is_array( $current ) ? $current['target']['revision'] : $ticket['target']['revision'],
			'expected_scope_revision' => is_array( $current ) ? $current['scope']['revision'] : $ticket['scope_revision'],
			'placement_key'           => $ticket['placement_key'],
			'mode'                    => in_array( $action, array( 'submit', 'account', 'verify' ), true ) ? 'final' : 'draft',
		);
		$entry   = array(
			'ticket'  => $ticket,
			'actor'   => $actor,
			'form'    => $form,
			'current' => $current,
			'context' => $context,
		);
		$this->pcov_entries[ $context['operation_id'] ] = $entry;
		return $entry;
	}

	/**
	 * Runs the actual selected C47 adapter once, never trusting browser success flags.
	 *
	 * @since 0.1.0
	 * @param array      $actor Actual current server actor.
	 * @param string     $action Fixed actual final action.
	 * @param array|null $challenge Ephemeral provider/token envelope.
	 * @return true|\WP_Error Actual verified result or configured-off branch.
	 */
	private function pcov_protection( array $actor, string $action, #[\SensitiveParameter] ?array $challenge ): true|\WP_Error {
		if ( ! isset( $this->pcov_dependencies['challenge_adapter'] ) ) {
			return self::pcov_error( 'pcov_guest_protection_unavailable', 503 );
		}
		$adapter = ( $this->pcov_dependencies['challenge_adapter'] )( $action );
		if ( is_wp_error( $adapter ) ) {
			return $adapter;
		}
		if ( null === $adapter ) {
			return null === $challenge || array() === $challenge ? true : self::pcov_error( 'pcov_guest_challenge_invalid', 422 );
		}
		$provider = $adapter instanceof Pcov_Recaptcha ? 'recaptcha' : ( $adapter instanceof Pcov_Turnstile ? 'turnstile' : null );
		if ( null === $provider || ! is_array( $challenge ) || array_diff( array_keys( $challenge ), array( 'provider', 'token' ) ) || ( $challenge['provider'] ?? null ) !== $provider || ! is_string( $challenge['token'] ?? null ) ) {
			return self::pcov_error( 'pcov_guest_challenge_invalid', 422 );
		}
		$result = $adapter->pcov_execute(
			$actor,
			array( 'token' => $challenge['token'] ),
			array(
				'mode'   => 'final',
				'action' => $action,
			)
		);
		return is_wp_error( $result ) ? $result : ( true === ( $result['data']['verified'] ?? false ) ? true : self::pcov_error( 'pcov_guest_challenge_invalid', 403 ) );
	}

	/**
	 * Enforces atomic finite browser/peer rate windows using the genuine injected lock.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed admitted action.
	 * @return true|\WP_Error Current rate allowance or explicit unavailable/refused state.
	 */
	private function pcov_rate( string $action ): true|\WP_Error {
		if ( ! isset( $this->pcov_dependencies['locker'] ) ) {
			return self::pcov_error( 'pcov_guest_rate_unavailable', 503 );
		}
		$browser = $this->pcov_browser();
		if ( is_wp_error( $browser ) ) {
			return $browser;
		}
		$peer = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		foreach ( array( 'browser:' . $browser, 'peer:' . $peer ) as $identity ) {
			$key    = 'pcov_guest_rate_' . substr( hash( 'sha256', $identity . '|' . $action ), 0, 40 );
			$result = ( $this->pcov_dependencies['locker'] )(
				$key,
				static function () use ( $key, $action ) {
					$count = get_transient( $key );
					$limit = in_array( $action, array( 'progress', 'clear', 'media' ), true ) ? 120 : 20;
					if ( false !== $count && ( ! is_array( $count ) || ! is_int( $count['count'] ?? null ) || $count['count'] >= $limit ) ) {
						return self::pcov_error( 'pcov_guest_rate_limited', 429 );
					}
					return set_transient( $key, array( 'count' => false === $count ? 1 : $count['count'] + 1 ), 10 * MINUTE_IN_SECONDS ) ? true : self::pcov_error( 'pcov_guest_rate_unavailable', 503 );
				}
			);
			if ( true !== $result ) {
				return is_wp_error( $result ) ? $result : self::pcov_error( 'pcov_guest_rate_unavailable', 503 );
			}
		}
		return true;
	}

	/**
	 * Seals exact finite ticket bytes with a native nonce bound to the opaque browser.
	 *
	 * @since 0.1.0
	 * @param array  $ticket Actual server-resolved facts.
	 * @param string $browser Actual opaque HttpOnly browser cookie.
	 * @return array|\WP_Error Presentation ticket and native REST nonce.
	 */
	private function pcov_seal( array $ticket, #[\SensitiveParameter] string $browser ): array|\WP_Error {
		$json = wp_json_encode( $ticket );
		if ( false === $json ) {
			return self::pcov_error( 'pcov_guest_ticket_unavailable', 503 );
		}
		$encoded = rawurlencode( $json );
		return array(
			'ticket'    => $encoded . '.' . wp_create_nonce( 'pcov_guest_ticket|' . hash( 'sha256', $browser . '|' . $encoded ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'reference' => $ticket,
		);
	}

	/**
	 * Validates exact bytes, browser binding, finite fields and a bounded UTC lifetime.
	 *
	 * @since 0.1.0
	 * @param string $sealed Actual request ticket, never a claimed authority envelope.
	 * @return array|\WP_Error Authenticated finite ticket facts or refusal.
	 */
	private function pcov_unseal( string $sealed ): array|\WP_Error {
		$browser = $this->pcov_browser();
		$parts   = explode( '.', $sealed );
		if ( is_wp_error( $browser ) || 2 !== count( $parts ) || strlen( $sealed ) > 8192 || ! wp_verify_nonce( $parts[1], 'pcov_guest_ticket|' . hash( 'sha256', $browser . '|' . $parts[0] ) ) ) {
			return self::pcov_error( 'pcov_guest_ticket_invalid', 403 );
		}
		$json = rawurldecode( $parts[0] );
		if ( rawurlencode( $json ) !== $parts[0] ) {
			return self::pcov_error( 'pcov_guest_ticket_invalid', 403 );
		}
		$ticket = Pcov_RequestJson::pcov_decode( $json );
		$keys   = array( 'version', 'action', 'form_id', 'form_revision', 'scope_id', 'scope_revision', 'target', 'operation_id', 'placement_key', 'expires_at', 'purpose_digest' );
		if ( is_wp_error( $ticket ) || array_diff( array_keys( $ticket ), $keys ) || array_diff( $keys, array_keys( $ticket ) ) || 1 !== $ticket['version'] || ! in_array( $ticket['action'], array( 'open', 'draft', 'submit', 'progress', 'clear', 'request_verification', 'account', 'verify', 'media' ), true ) || ! self::pcov_id( $ticket['form_id'] ) || ! self::pcov_id( $ticket['form_revision'] ) || ! is_string( $ticket['operation_id'] ) || 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $ticket['operation_id'] ) || ! is_string( $ticket['placement_key'] ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $ticket['placement_key'] ) || ! is_int( $ticket['expires_at'] ) || $ticket['expires_at'] < time() || $ticket['expires_at'] > time() + ( in_array( $ticket['action'], array( 'progress', 'clear', 'media' ), true ) ? 86400 : 600 ) || ( null !== $ticket['scope_id'] && ( ! self::pcov_id( $ticket['scope_id'] ) || ! self::pcov_id( $ticket['scope_revision'] ) ) ) || ( null === $ticket['scope_id'] && null !== $ticket['scope_revision'] ) || ( null !== $ticket['purpose_digest'] && ( ! is_string( $ticket['purpose_digest'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $ticket['purpose_digest'] ) ) ) ) {
			return self::pcov_error( 'pcov_guest_ticket_invalid', 403 );
		}
		$target = $ticket['target'];
		if ( ! is_array( $target ) || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || 4 !== count( $target ) || 'post' !== $target['kind'] || ! is_string( $target['type'] ) || ( null === $target['id'] ? null !== $target['revision'] : ( ! self::pcov_id( $target['id'] ) || ! self::pcov_id( $target['revision'] ) ) ) || ( 'open' !== $ticket['action'] && ! self::pcov_id( $ticket['scope_id'] ) ) ) {
			return self::pcov_error( 'pcov_guest_ticket_invalid', 403 );
		}
		return $ticket;
	}

	/**
	 * Reads or deliberately creates one opaque browser CSRF-binding cookie.
	 *
	 * @since 0.1.0
	 * @param bool $create Whether the current rendering step may create a cookie.
	 * @return string|\WP_Error Ephemeral browser value, never a public response.
	 */
	private function pcov_browser( bool $create = false ): string|\WP_Error {
		if ( null !== $this->pcov_browser ) {
			return $this->pcov_browser;
		}
		$browser = self::pcov_cookie( 'pcov_guest_browser' );
		if ( null === $browser && $create ) {
			try {
				$browser = bin2hex( random_bytes( 32 ) );
			} catch ( \Throwable $error ) {
				return self::pcov_error( 'pcov_guest_random_unavailable', 503 );
			}
			$set = $this->pcov_set_cookie( 'pcov_guest_browser', $browser, time() + 604800 );
			if ( is_wp_error( $set ) ) {
				return $set;
			}
		}
		if ( null === $browser ) {
			return self::pcov_error( 'pcov_guest_cookie_missing', 401 );
		}
		$this->pcov_browser = $browser;
		return $browser;
	}

	/**
	 * Delivers an opaque value only through a host-only HttpOnly SameSite cookie.
	 *
	 * @since 0.1.0
	 * @param string $name Exact finite module cookie name.
	 * @param string $value Ephemeral random hexadecimal value.
	 * @param int    $expires Actual bounded scope lifetime.
	 * @return true|\WP_Error Actual native header result.
	 */
	private function pcov_set_cookie( string $name, #[\SensitiveParameter] string $value, int $expires ): true|\WP_Error {
		$path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( headers_sent() || 1 !== preg_match( '/^pcov_guest_(?:browser|[1-9][0-9]*)$/D', $name ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $value ) || ! is_string( $path ) || ! str_starts_with( $path, '/' ) || $expires <= time() || $expires > time() + 604800 ) {
			return self::pcov_error( 'pcov_guest_cookie_unavailable', 503 );
		}
		if ( ! setcookie(
			$name,
			$value,
			array(
				'expires'  => $expires,
				'path'     => $path,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		) ) {
			return self::pcov_error( 'pcov_guest_cookie_unavailable', 503 );
		}
		$_COOKIE[ $name ] = $value;
		return true;
	}

	/**
	 * Reads only a validated opaque module cookie, never a browser actor or scope ID.
	 *
	 * @since 0.1.0
	 * @param string $name Finite module cookie name.
	 * @return string|null Exact valid hexadecimal cookie or absence.
	 */
	private static function pcov_cookie( string $name ): ?string {
		$value = isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) : null;
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ) ? $value : null;
	}

	/**
	 * Validates positive JSON-safe identifiers without coercion.
	 *
	 * @since 0.1.0
	 * @param mixed $value Actual decoded JSON member.
	 * @return bool Whether the value is a positive safe integer.
	 */
	private static function pcov_id( mixed $value ): bool {
		return is_int( $value ) && 0 < $value && $value <= 9007199254740991;
	}

	/**
	 * Returns a safe refusal without identity, cookie, link or private progress values.
	 *
	 * @since 0.1.0
	 * @param string $code Stable bounded domain error.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe public refusal.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This guest action could not be completed. Keep your input and refresh the form before trying again.', 'portalcove' ),
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
				'retry_after'  => 429 === $status ? 600 : null,
			)
		);
	}

	/**
	 * Reads an accepted guest event and its current intended subject without retaining a mailbox.
	 *
	 * @since 0.1.0
	 * @param array $reference Exact eight-key immutable accepted-event reference.
	 * @return array|\WP_Error Current event/dispatch actor/context or stale-source refusal.
	 */
	public function pcov_notification_source( array $reference ): array|\WP_Error {
		$keys = array( 'key', 'name', 'operation_id', 'actor_key', 'target', 'occurred_at', 'form_id', 'form_revision' );
		if ( array_diff( array_keys( $reference ), $keys ) || array_diff( $keys, array_keys( $reference ) ) || 'guest.verification_requested' !== $reference['name'] || ! is_string( $reference['operation_id'] ) || ! isset( $this->pcov_dependencies['dispatch_actor'] ) ) {
			return self::pcov_error( 'pcov_guest_notice_source_unavailable', 503 );
		}
		$receipt = $this->pcov_operations->pcov_read_operation( $reference['operation_id'] );
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( ! is_array( $receipt ) || 'completed' !== $receipt['state'] || ( $receipt['result']['data']['event'] ?? null ) !== $reference || ( $receipt['resource'] ?? null ) !== $reference['target'] || 'guest_scope' !== ( $reference['target']['kind'] ?? null ) || ! self::pcov_id( $reference['target']['id'] ?? null ) ) {
			return self::pcov_error( 'pcov_guest_notice_source_denied', 403 );
		}
		$scope = $this->pcov_repository->pcov_read_private_scope( $reference['target']['id'] );
		$form  = $this->pcov_forms->pcov_load( $reference['form_id'], $reference['form_revision'] );
		if ( is_wp_error( $scope ) || is_wp_error( $form ) ) {
			return is_wp_error( $scope ) ? $scope : $form;
		}
		$config  = Pcov_GuestScopes::pcov_configuration( $form );
		$binding = $receipt['result']['data']['binding'] ?? null;
		if ( is_wp_error( $config ) || ! is_array( $scope ) || 'open' !== $scope['state'] || strtotime( $scope['expires_at'] . ' UTC' ) <= time() || 'enabled' !== $form['status'] || ! $config['verification_required'] || $config['owner_user_id'] !== $scope['owner_user_id'] || $scope['form_id'] !== $form['form_id'] || $scope['form_revision'] !== $form['revision'] || 'g:' . $scope['id'] !== $reference['actor_key'] || ! is_array( $binding ) || ( $binding['scope_id'] ?? null ) !== $scope['id'] || ( $binding['form_id'] ?? null ) !== $form['form_id'] || ( $binding['form_revision'] ?? null ) !== $form['revision'] || ! array_key_exists( 'draft_id', $binding ) || $binding['draft_id'] !== $scope['draft_id'] || '' === $scope['email_digest'] || ( $binding['email_digest'] ?? null ) !== $scope['email_digest'] || ! is_email( $scope['identity']['email'] ?? '' ) || hash( 'sha256', strtolower( $scope['identity']['email'] ) ) !== $scope['email_digest'] ) {
			return self::pcov_error( 'pcov_guest_notice_source_changed', 409 );
		}
		$actor = ( $this->pcov_dependencies['dispatch_actor'] )( $reference );
		if ( is_wp_error( $actor ) || ! is_array( $actor ) || is_wp_error( $this->pcov_actors->pcov_revalidate( $actor ) ) ) {
			return self::pcov_error( 'pcov_guest_dispatch_unavailable', 503 );
		}
		$event            = $reference;
		$event['context'] = array(
			'subject_user_id' => null,
			'subject_roles'   => array(),
			'subject_email'   => $scope['identity']['email'],
			'recipient_name'  => $scope['identity']['name'] ?? '',
		);
		return array(
			'event'   => $event,
			'actor'   => $actor,
			'context' => array( 'accepted_guest_event' => $reference ),
		);
	}

	/**
	 * Issues a fresh link only at the exact current subject-only C28 handoff.
	 *
	 * @since 0.1.0
	 * @param array $event Current accepted event with ephemeral context.
	 * @param array $recipients Actual concrete to/cc/bcc subject references.
	 * @return string|\WP_Error Ephemeral same-origin action URL; never persist or log.
	 */
	public function pcov_notification_link( array $event, array $recipients ): string|\WP_Error {
		$reference = array_intersect_key( $event, array_flip( array( 'key', 'name', 'operation_id', 'actor_key', 'target', 'occurred_at', 'form_id', 'form_revision' ) ) );
		$fresh     = $this->pcov_notification_source( $reference );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		if ( array(
			array(
				'kind' => 'subject',
				'id'   => $event['key'],
			),
		) !== ( $recipients['to'] ?? null ) || array() !== ( $recipients['cc'] ?? null ) || array() !== ( $recipients['bcc'] ?? null ) ) {
			return self::pcov_error( 'pcov_guest_action_recipient_denied', 403 );
		}
		return $this->pcov_verification->pcov_issue_link( $fresh['event']['target']['id'], $fresh['event']['context']['subject_email'] );
	}

	/**
	 * Prepares a read-only confirmation ticket without consuming an email token on GET.
	 *
	 * @since 0.1.0
	 * @param string $raw Ephemeral purpose token from the local email landing URL.
	 * @return array|\WP_Error Deliberate POST ticket and finite presentation only.
	 */
	public function pcov_verification_ticket( #[\SensitiveParameter] string $raw ): array|\WP_Error {
		if ( 0 !== get_current_user_id() || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $raw ) ) {
			return self::pcov_error( 'pcov_guest_verification_unavailable', 403 );
		}
		$grant = $this->pcov_repository->pcov_read_grant_digest( hash( 'sha256', $raw ) );
		if ( is_wp_error( $grant ) ) {
			return $grant;
		}
		if ( ! is_array( $grant ) || null !== $grant['consumed_at'] || strtotime( $grant['expires_at'] . ' UTC' ) <= time() ) {
			return self::pcov_error( 'pcov_guest_verification_unavailable', 409 );
		}
		$scope = $this->pcov_repository->pcov_read_private_scope( $grant['scope_id'] );
		$form  = $this->pcov_forms->pcov_load( $grant['form_id'], $grant['form_revision'] );
		if ( is_wp_error( $scope ) || is_wp_error( $form ) ) {
			return is_wp_error( $scope ) ? $scope : $form;
		}
		$config = Pcov_GuestScopes::pcov_configuration( $form );
		if ( is_wp_error( $config ) || ! is_array( $scope ) || 'open' !== $scope['state'] || 'enabled' !== $form['status'] || ! $config['verification_required'] || $scope['owner_user_id'] !== $config['owner_user_id'] || $scope['form_id'] !== $form['form_id'] || $scope['form_revision'] !== $form['revision'] || $scope['draft_id'] !== $grant['draft_id'] || $scope['email_digest'] !== $grant['email_digest'] || strtotime( $scope['expires_at'] . ' UTC' ) <= time() ) {
			return self::pcov_error( 'pcov_guest_verification_changed', 409 );
		}
		$browser  = $this->pcov_browser( true );
		$revision = null === $scope['draft_id'] ? null : $this->pcov_definitions->pcov_object_revision( 'post', $scope['draft_id'] );
		if ( is_wp_error( $browser ) || is_wp_error( $revision ) ) {
			return is_wp_error( $browser ) ? $browser : $revision;
		}
		$ticket = array(
			'version'        => 1,
			'action'         => 'verify',
			'form_id'        => $form['form_id'],
			'form_revision'  => $form['revision'],
			'scope_id'       => $scope['id'],
			'scope_revision' => $scope['revision'],
			'target'         => array(
				'kind'     => 'post',
				'type'     => $form['target']['type'],
				'id'       => $scope['draft_id'],
				'revision' => $revision,
			),
			'operation_id'   => wp_generate_uuid4(),
			'placement_key'  => 'pcov_guest_verification',
			'expires_at'     => min( time() + 600, (int) strtotime( $grant['expires_at'] . ' UTC' ) ),
			'purpose_digest' => hash( 'sha256', $raw ),
		);
		return $this->pcov_seal( $ticket, $browser );
	}

	/**
	 * Renders a read-only purpose confirmation; only its deliberate POST consumes the link.
	 *
	 * @since 0.1.0
	 * @param string $raw Ephemeral email purpose token, never retained in storage or a journal.
	 * @return string|\WP_Error Safe owned confirmation controls or a stale-link refusal.
	 */
	public function pcov_render_verification( #[\SensitiveParameter] string $raw ): string|\WP_Error {
		$ticket = $this->pcov_verification_ticket( $raw );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$view = array(
			'instance_id'           => 'pcov_guest_verify_' . wp_generate_uuid4(),
			'state'                 => 'pending',
			'verification_required' => true,
			'actions'               => array(
				'verify' => array(
					'url'    => add_query_arg( 'pcov_guest_verify', $raw, rest_url( 'portalcove/v1/guests/verify' ) ),
					'ticket' => $ticket['ticket'],
					'nonce'  => $ticket['nonce'],
				),
			),
		);
		wp_enqueue_script( 'pcov-guest', PCOV_URL . 'assets/js/pcov-guest.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		ob_start();
		pcov_render_guest_identity( $view );
		return (string) ob_get_clean();
	}

	/**
	 * Consumes an exact purpose token only after the deliberate admitted POST.
	 *
	 * @since 0.1.0
	 * @param string $sealed Browser-bound confirmation ticket.
	 * @param string $raw Ephemeral purpose token; never guest-cookie authority.
	 * @return array|\WP_Error Safe verified state only, without object or identity values.
	 */
	public function pcov_verify( string $sealed, #[\SensitiveParameter] string $raw ): array|\WP_Error {
		$ticket = $this->pcov_unseal( $sealed );
		if ( is_wp_error( $ticket ) || 'verify' !== $ticket['action'] || ! is_string( $ticket['purpose_digest'] ) || ! hash_equals( $ticket['purpose_digest'], hash( 'sha256', $raw ) ) ) {
			return self::pcov_error( 'pcov_guest_verification_unavailable', 403 );
		}
		$entry = $this->pcov_admit( $sealed, 'verify' );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$result = $this->pcov_scopes->pcov_verify( $raw, $entry['context'] );
		return is_wp_error( $result ) ? $result : array(
			'state'   => 'verified',
			'message' => __( 'Your submission email is verified. Return to the original guest form to continue.', 'portalcove' ),
		);
	}

	/**
	 * Registers through the actual separate configured C16 user form and admission bridge.
	 *
	 * @since 0.1.0
	 * @param string     $sealed Separate account command ticket.
	 * @param array      $input Dedicated typed user-form input.
	 * @param array|null $challenge Ephemeral registration response, verified once here.
	 * @return array|\WP_Error Genuine account request; never automatic login.
	 */
	public function pcov_register_account( string $sealed, array $input, #[\SensitiveParameter] ?array $challenge = null ): array|\WP_Error {
		$entry = $this->pcov_admit( $sealed, 'account', $challenge );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$current = $entry['current'];
		if ( ! $current['config']['create_account'] || ! isset( $this->pcov_dependencies['account'] ) || ! in_array( $current['scope']['verification_state'], array( 'verified', 'not_required' ), true ) ) {
			return self::pcov_error( 'pcov_guest_account_unavailable', 503 );
		}
		$form = $this->pcov_forms->pcov_load( $current['config']['registration_form_id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( 'enabled' !== $form['status'] || 'user' !== $form['target']['kind'] || true !== ( $form['workflow']['registration_enabled'] ?? false ) ) {
			return self::pcov_error( 'pcov_guest_account_unavailable', 403 );
		}
		$actor = $this->pcov_actors->pcov_public( 'registration' );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$patch = $this->pcov_forms->pcov_validate(
			$actor,
			$form,
			array(
				'kind'     => 'user',
				'type'     => $form['target']['type'],
				'id'       => null,
				'revision' => null,
			),
			$input,
			'final'
		);
		if ( is_wp_error( $patch ) ) {
			return $patch;
		}
		$context                      = $entry['context'];
		$context['form_revision']     = $form['revision'];
		$context['expected_revision'] = null;
		$context['form']              = $form;
		$this->pcov_entries[ $context['operation_id'] ]['context']      = $context;
		$this->pcov_entries[ $context['operation_id'] ]['account_form'] = $form;
		return ( $this->pcov_dependencies['account'] )( $current['actor'], $form, $patch, $context );
	}

	/**
	 * Rechecks this instance's exact guest/account entry before the real account bridge.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual same-resolver guest.
	 * @param array $form Actual current configured user form.
	 * @param array $context Exact request-private account context.
	 * @return true|\WP_Error Fresh scope/identity/form-bound proof.
	 */
	public function pcov_account_admission( array $actor, array $form, array $context ): true|\WP_Error {
		$entry = $this->pcov_entries[ $context['operation_id'] ?? '' ] ?? null;
		if ( ! is_array( $entry ) || 'account' !== $entry['ticket']['action'] || $entry['actor'] !== $actor || $entry['context'] !== $context || ( $entry['account_form'] ?? null ) !== $form || 'pcov_account_register' !== ( $context['operation'] ?? null ) ) {
			return self::pcov_error( 'pcov_guest_account_denied', 403 );
		}
		$current = $this->pcov_current( $entry['ticket']['form_id'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		return $current['actor'] === $actor && $current['config']['create_account'] && $current['config']['registration_form_id'] === $form['form_id'] && $current['scope']['revision'] === $entry['ticket']['scope_revision'] && $current['scope']['email_digest'] === $entry['current']['scope']['email_digest'] && $current['target'] === $entry['ticket']['target'] ? true : self::pcov_error( 'pcov_guest_account_denied', 403 );
	}

	/**
	 * Renders only the actual selected final-action C47 holder.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed guest_open/guest_submit/registration action.
	 * @param string $instance Unique actual form instance.
	 * @return array|\WP_Error Actual provider/html or explicit configured-off representation.
	 */
	public function pcov_challenge( string $action, string $instance ): array|\WP_Error {
		if ( ! in_array( $action, array( 'guest_open', 'guest_submit', 'registration' ), true ) || ! isset( $this->pcov_dependencies['challenge_adapter'] ) ) {
			return self::pcov_error( 'pcov_guest_protection_unavailable', 503 );
		}
		$adapter = ( $this->pcov_dependencies['challenge_adapter'] )( $action );
		if ( is_wp_error( $adapter ) ) {
			return $adapter;
		}
		if ( null === $adapter ) {
			return array(
				'provider' => 'off',
				'html'     => '',
			);
		}
		return $adapter instanceof Pcov_Recaptcha || $adapter instanceof Pcov_Turnstile ? $adapter->pcov_render( $action, $instance ) : self::pcov_error( 'pcov_guest_protection_unavailable', 503 );
	}

	/**
	 * Builds finite guest identity controls inside the actual trusted C11 form.
	 *
	 * @since 0.1.0
	 * @param array  $form Actual current TrustedForm.
	 * @param string $instance Actual unique form instance.
	 * @return array|\WP_Error Trusted identity view and separately owned protection markup.
	 */
	public function pcov_identity( array $form, string $instance ): array|\WP_Error {
		$current = $this->pcov_current( $form['form_id'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$actions = array();
		if ( $current['config']['verification_required'] && 'verified' !== $current['scope']['verification_state'] ) {
			$ticket = $this->pcov_ticket( $form['form_id'], 'request_verification' );
			if ( is_wp_error( $ticket ) ) {
				return $ticket;
			}
			$actions['request_verification'] = array(
				'url'        => rest_url( 'portalcove/v1/guests/forms/' . $form['form_id'] . '/verification-request' ),
				'ticket'     => $ticket['ticket'],
				'nonce'      => $ticket['nonce'],
				'ticket_url' => add_query_arg( 'action', 'request_verification', rest_url( 'portalcove/v1/guests/forms/' . $form['form_id'] . '/ticket' ) ),
			);
		}
		$challenge = $this->pcov_challenge( 'guest_submit', $instance );
		return is_wp_error( $challenge ) ? $challenge : array(
			'view'      => array(
				'instance_id'           => 'pcov_guest_' . substr( hash( 'sha256', $instance ), 0, 32 ),
				'state'                 => 'not_required' === $current['scope']['verification_state'] ? 'open' : $current['scope']['verification_state'],
				'verification_required' => $current['config']['verification_required'],
				'actions'               => $actions,
			),
			'challenge' => $challenge,
		);
	}

	/**
	 * Renders a deliberate guest entry form before a scope exists, without native draft writes.
	 *
	 * @since 0.1.0
	 * @param int $form_id Actual chosen enabled guest form.
	 * @return string|\WP_Error Escaped owned entry form or unavailable configuration.
	 */
	public function pcov_render_entry( int $form_id ): string|\WP_Error {
		$ticket = $this->pcov_ticket( $form_id, 'open', 'pcov_guest', true );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$instance  = 'pcov_guest_' . wp_generate_uuid4();
		$challenge = $this->pcov_challenge( 'guest_open', $instance );
		if ( is_wp_error( $challenge ) ) {
			return $challenge;
		}
		$view = array(
			'instance_id'           => $instance,
			'state'                 => 'unopened',
			'verification_required' => false,
			'actions'               => array(
				'open' => array(
					'url'                => rest_url( 'portalcove/v1/guests/forms/' . $form_id . '/open' ),
					'ticket'             => $ticket['ticket'],
					'nonce'              => $ticket['nonce'],
					'challenge_required' => 'off' !== $challenge['provider'],
				),
			),
		);
		wp_enqueue_script( 'pcov-guest', PCOV_URL . 'assets/js/pcov-guest.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		ob_start();
		echo '<form class="pcov-form pcov-guest-entry" data-pcov-guest-entry="true">';
		pcov_render_guest_identity( $view );
		echo wp_kses( $challenge['html'], Pcov_FormRuntime::pcov_allowed_html() );
		echo '</form>';
		return (string) ob_get_clean();
	}

	/**
	 * Issues the exact C11 native content submission DTO for a current guest draft.
	 *
	 * @since 0.1.0
	 * @param int    $form_id Actual form ID.
	 * @param string $mode Actual draft/final selection.
	 * @return array|\WP_Error Browser-bound fixed operation reference.
	 */
	public function pcov_submission_ticket( int $form_id, string $mode ): array|\WP_Error {
		if ( ! in_array( $mode, array( 'draft', 'final' ), true ) ) {
			return self::pcov_error( 'pcov_guest_input', 422 );
		}
		$issued = $this->pcov_ticket( $form_id, 'draft' === $mode ? 'draft' : 'submit' );
		if ( is_wp_error( $issued ) ) {
			return $issued;
		}
		$ticket = $issued['reference'];
		return array(
			'form_id'           => $form_id,
			'form_revision'     => $ticket['form_revision'],
			'post_id'           => $ticket['target']['id'],
			'expected_revision' => $ticket['target']['revision'],
			'mode'              => $mode,
			'operation_id'      => $ticket['operation_id'],
			'operation_nonce'   => $issued['ticket'],
		);
	}

	/**
	 * Compares every ordinary C11 declaration with the exact sealed server ticket.
	 *
	 * @since 0.1.0
	 * @param int   $form_id Actual route form ID.
	 * @param array $body Strict decoded request JSON.
	 * @return array|\WP_Error Genuine completed native command.
	 */
	public function pcov_submission( int $form_id, array $body ): array|\WP_Error {
		$keys = array( 'form_revision', 'post_id', 'expected_revision', 'mode', 'operation_id', 'operation_nonce', 'input' );
		if ( array_diff( array_keys( $body ), array_merge( $keys, array( 'challenge' ) ) ) || array_diff( $keys, array_keys( $body ) ) || ! is_string( $body['operation_nonce'] ) || ! is_array( $body['input'] ) || ! in_array( $body['mode'], array( 'draft', 'final' ), true ) || ( isset( $body['challenge'] ) && ! is_array( $body['challenge'] ) ) ) {
			return self::pcov_error( 'pcov_guest_input', 422 );
		}
		$ticket = $this->pcov_unseal( $body['operation_nonce'] );
		if ( is_wp_error( $ticket ) || $ticket['form_id'] !== $form_id || $ticket['form_revision'] !== $body['form_revision'] || $ticket['target']['id'] !== $body['post_id'] || $ticket['target']['revision'] !== $body['expected_revision'] || $ticket['operation_id'] !== $body['operation_id'] || ( 'draft' === $body['mode'] ? 'draft' : 'submit' ) !== $ticket['action'] || ( 'draft' === $body['mode'] && isset( $body['challenge'] ) ) ) {
			return self::pcov_error( 'pcov_guest_ticket_invalid', 403 );
		}
		return $this->pcov_submit( $body['operation_nonce'], $body['input'], $body['challenge'] ?? null );
	}

	/**
	 * Builds the ordinary C11 progress transport using browser-sealed guest context.
	 *
	 * @since 0.1.0
	 * @param array  $actor Actual guest actor.
	 * @param array  $form Actual current saved form.
	 * @param array  $target Actual current held native target.
	 * @param string $placement Trusted placement key.
	 * @return array|\WP_Error Finite local endpoints and native nonce.
	 */
	public function pcov_progress_transport( array $actor, array $form, array $target, string $placement ): array|\WP_Error {
		$current = $this->pcov_current( $form['form_id'] );
		if ( is_wp_error( $current ) || $current['actor'] !== $actor || $current['form'] !== $form || $current['target'] !== $target ) {
			return is_wp_error( $current ) ? $current : self::pcov_error( 'pcov_guest_changed', 409 );
		}
		$save  = $this->pcov_ticket( $form['form_id'], 'progress', $placement );
		$clear = $this->pcov_ticket( $form['form_id'], 'clear', $placement );
		if ( is_wp_error( $save ) || is_wp_error( $clear ) ) {
			return is_wp_error( $save ) ? $save : $clear;
		}
		$base = rest_url( 'portalcove/v1/guests/forms/' . $form['form_id'] . '/progress' );
		return array(
			'load_url'  => add_query_arg( 'context_key', rawurlencode( $save['ticket'] ), $base ),
			'save_url'  => add_query_arg( 'context_key', rawurlencode( $save['ticket'] ), $base ),
			'clear_url' => add_query_arg( 'context_key', rawurlencode( $clear['ticket'] ), $base . '/clear' ),
			'nonce'     => $save['nonce'],
		);
	}

	/**
	 * Restores only the current authorized guest's own nonsecret saved snapshot.
	 *
	 * @since 0.1.0
	 * @param string $sealed Browser-sealed actual guest context.
	 * @return array|null|\WP_Error Revalidated snapshot or absence/refusal.
	 */
	public function pcov_restore( string $sealed ): array|null|\WP_Error {
		$entry = $this->pcov_admit( $sealed, 'progress' );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		return $this->pcov_scopes->pcov_load_progress( $entry['actor'], $entry['current']['target'], $entry['ticket']['placement_key'] );
	}

	/**
	 * Matches the C11 progress declarations to sealed context before any write.
	 *
	 * @since 0.1.0
	 * @param int    $form_id Actual route form ID.
	 * @param string $sealed Exact context from this actual form's transport URL.
	 * @param array  $body Strict decoded request body.
	 * @param bool   $clear Whether this is the explicit clear endpoint.
	 * @return array|\WP_Error Actual scope receipt.
	 */
	public function pcov_progress_request( int $form_id, string $sealed, array $body, bool $clear = false ): array|\WP_Error {
		$keys = array( 'form_revision', 'post_id', 'expected_revision', 'placement_key' );
		$keys = $clear ? $keys : array_merge( $keys, array( 'input', 'step', 'remember' ) );
		if ( array_diff( array_keys( $body ), $keys ) || array_diff( $keys, array_keys( $body ) ) || ( ! $clear && ( ! is_array( $body['input'] ) || ! is_int( $body['step'] ) || ! is_bool( $body['remember'] ) ) ) ) {
			return self::pcov_error( 'pcov_guest_input', 422 );
		}
		$ticket = $this->pcov_unseal( $sealed );
		if ( is_wp_error( $ticket ) || $ticket['form_id'] !== $form_id || $ticket['form_revision'] !== $body['form_revision'] || $ticket['target']['id'] !== $body['post_id'] || $ticket['target']['revision'] !== $body['expected_revision'] || $ticket['placement_key'] !== $body['placement_key'] ) {
			return self::pcov_error( 'pcov_guest_ticket_invalid', 403 );
		}
		if ( $clear ) {
			$terminal = $this->pcov_terminal_clear( $ticket );
			if ( null !== $terminal ) {
				return $terminal;
			}
		}
		return $this->pcov_progress( $sealed, $clear ? array() : $body['input'], $clear ? 0 : $body['step'], $clear );
	}

	/**
	 * Binds the actual renderer after root completes the dependency graph.
	 *
	 * @since 0.1.0
	 * @param Pcov_FormRuntime $runtime Shared current authorized renderer.
	 */
	public function pcov_set_runtime( Pcov_FormRuntime $runtime ): void {
		$this->pcov_runtime = $runtime;
	}

	/**
	 * Matches an authenticated ticket to the exact route form without granting an action.
	 *
	 * @since 0.1.0
	 * @param string $sealed Actual browser-bound ticket.
	 * @param int    $form_id Actual native route form.
	 * @return true|\WP_Error Exact form equality or refusal.
	 */
	public function pcov_matches_form( string $sealed, int $form_id ): true|\WP_Error {
		$ticket = $this->pcov_unseal( $sealed );
		return is_wp_error( $ticket ) ? $ticket : ( $ticket['form_id'] === $form_id ? true : self::pcov_error( 'pcov_guest_ticket_invalid', 403 ) );
	}

	/**
	 * Creates a finite same-scope refresh transport, never a posted resource grant.
	 *
	 * @since 0.1.0
	 * @param array  $actor Actual current guest.
	 * @param array  $form Actual current form.
	 * @param array  $target Actual current held target.
	 * @param string $placement Actual trusted placement.
	 * @return array|\WP_Error Finite refresh URL and native nonce.
	 */
	public function pcov_refresh_transport( array $actor, array $form, array $target, string $placement ): array|\WP_Error {
		$current = $this->pcov_current( $form['form_id'] );
		if ( is_wp_error( $current ) || $current['actor'] !== $actor || $current['form'] !== $form || $current['target'] !== $target ) {
			return is_wp_error( $current ) ? $current : self::pcov_error( 'pcov_guest_changed', 409 );
		}
		$ticket = $this->pcov_ticket( $form['form_id'], 'progress', $placement );
		return is_wp_error( $ticket ) ? $ticket : array(
			'url'   => add_query_arg( 'context_key', rawurlencode( $ticket['ticket'] ), rest_url( 'portalcove/v1/guests/forms/' . $form['form_id'] . '/refresh' ) ),
			'nonce' => $ticket['nonce'],
		);
	}

	/**
	 * Re-renders the current held draft or an explicit new-entry prompt after terminal success.
	 *
	 * @since 0.1.0
	 * @param string $sealed Original browser-bound same-scope presentation context.
	 * @return array|\WP_Error Fresh authorized owned markup only.
	 */
	public function pcov_refresh( string $sealed ): array|\WP_Error {
		$ticket = $this->pcov_unseal( $sealed );
		if ( is_wp_error( $ticket ) || 'progress' !== $ticket['action'] || 0 !== get_current_user_id() || null === $this->pcov_runtime ) {
			return is_wp_error( $ticket ) ? $ticket : self::pcov_error( 'pcov_guest_refresh_unavailable', 503 );
		}
		$handle = self::pcov_cookie( 'pcov_guest_' . $ticket['form_id'] );
		$scope  = null === $handle ? null : $this->pcov_repository->pcov_find_scope_digest( hash( 'sha256', $handle ) );
		if ( is_wp_error( $scope ) || ! is_array( $scope ) || $scope['id'] !== $ticket['scope_id'] || $scope['form_id'] !== $ticket['form_id'] || $scope['form_revision'] !== $ticket['form_revision'] || $scope['draft_id'] !== $ticket['target']['id'] ) {
			return is_wp_error( $scope ) ? $scope : self::pcov_error( 'pcov_guest_refresh_denied', 403 );
		}
		if ( 'submitted' === $scope['state'] ) {
			$html = $this->pcov_render_entry( $ticket['form_id'] );
		} else {
			$current = $this->pcov_current( $ticket['form_id'] );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$html = $this->pcov_runtime->pcov_render(
				$ticket['form_id'],
				array(
					'post_id'       => $current['target']['id'],
					'placement_key' => $ticket['placement_key'],
				)
			);
		}
		return is_wp_error( $html ) ? $html : array( 'html' => $html );
	}

	/**
	 * Recognizes already-cleared terminal progress without reopening guest authority.
	 *
	 * @since 0.1.0
	 * @param array $ticket Exact browser-bound original scope context.
	 * @return array|null|\WP_Error Genuine terminal scope, nonterminal absence or refusal.
	 */
	private function pcov_terminal_clear( array $ticket ): array|null|\WP_Error {
		$handle = self::pcov_cookie( 'pcov_guest_' . $ticket['form_id'] );
		$scope  = null === $handle ? null : $this->pcov_repository->pcov_find_scope_digest( hash( 'sha256', $handle ) );
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		if ( ! is_array( $scope ) || $scope['id'] !== $ticket['scope_id'] || $scope['form_revision'] !== $ticket['form_revision'] || $scope['draft_id'] !== $ticket['target']['id'] ) {
			return self::pcov_error( 'pcov_guest_entry_denied', 403 );
		}
		if ( 'submitted' !== $scope['state'] ) {
			return null;
		}
		$private = $this->pcov_repository->pcov_read_private_scope( $scope['id'] );
		return is_wp_error( $private ) ? $private : ( is_array( $private ) && null === $private['progress'] ? $scope : self::pcov_error( 'pcov_guest_uncertain', 409 ) );
	}
}
