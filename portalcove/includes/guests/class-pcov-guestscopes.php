<?php
/**
 * Explicitly configured guest identity and private unfinished submission scopes.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Coordinates trusted guest authority without creating users or content directly.
 *
 * @since 0.1.0
 */
final class Pcov_GuestScopes implements Pcov_GuestService {
	/**
	 * Actual dependency instances and finite root integration callbacks.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressGuestRepository
	 */
	private Pcov_WordPressGuestRepository $pcov_repository;
	/**
	 * Saved form validation.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Same request-private actor issuer used by policy and services.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current operation/object policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Independent submission email verification.
	 *
	 * @since 0.1.0
	 * @var Pcov_GuestVerification
	 */
	private Pcov_GuestVerification $pcov_verification;
	/**
	 * Actual public admission/CSRF/rate/challenge guard.
	 *
	 * @since 0.1.0
	 * @var callable
	 */
	private $pcov_guard;
	/**
	 * Optional genuine C12 draft-operation association reader.
	 *
	 * @since 0.1.0
	 * @var callable|null
	 */
	private $pcov_draft_reader;
	/**
	 * Optional expired unreferenced staging cleanup adapter.
	 *
	 * @since 0.1.0
	 * @var callable|null
	 */
	private $pcov_cleanup;
	/**
	 * Optional ordinary registration service, retaining all original admission gates.
	 *
	 * @since 0.1.0
	 * @var Pcov_Registration|null
	 */
	private ?Pcov_Registration $pcov_registration;


	/**
	 * Actual command journal for durable verification-request events.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository|null
	 */
	private ?Pcov_OperationRepository $pcov_operations;

	/**
	 * Binds real authorities; absent optional integrations refuse their selected operation.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressGuestRepository $repository Digest-only storage.
	 * @param Pcov_FormService              $forms Actual C09 validator.
	 * @param Pcov_WordPressActorResolver   $actors Shared request actor resolver.
	 * @param Pcov_Policy                   $policy Shared policy.
	 * @param Pcov_GuestVerification        $verification Separate guest email gate.
	 * @param callable                      $guard Guard(action,actor,form,context):true|WP_Error; actual transport/challenge admission.
	 * @param callable|null                 $draft_reader Optional reader(scope,form,result,context):true|WP_Error proving actual C12 operation association.
	 * @param callable|null                 $cleanup Optional cleanup(expiredScope):{removed:int,retained:int}|WP_Error for expired unbound unreferenced owned staging only.
	 * @param Pcov_Registration|null        $registration Optional actual C16 registration service.
	 * @param Pcov_OperationRepository|null $operations Optional durable request journal.
	 */
	public function __construct( Pcov_WordPressGuestRepository $repository, Pcov_FormService $forms, Pcov_WordPressActorResolver $actors, Pcov_Policy $policy, Pcov_GuestVerification $verification, callable $guard, ?callable $draft_reader = null, ?callable $cleanup = null, ?Pcov_Registration $registration = null, ?Pcov_OperationRepository $operations = null ) {
		$this->pcov_repository   = $repository;
		$this->pcov_forms        = $forms;
		$this->pcov_actors       = $actors;
		$this->pcov_policy       = $policy;
		$this->pcov_verification = $verification;
		$this->pcov_guard        = $guard;
		$this->pcov_draft_reader = $draft_reader;
		$this->pcov_cleanup      = $cleanup;
		$this->pcov_registration = $registration;
		$this->pcov_operations   = $operations;
	}

	/**
	 * Opens an explicit guest form; only the root may deliver the ephemeral cookie handle.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual server-issued public form actor.
	 * @param int   $form_id Saved form ID.
	 * @param array $context Trusted operation_id and explicit remember boolean, plus admission facts.
	 * @return array|\WP_Error Internal GuestOpenResult; never serialize raw_handle publicly.
	 */
	public function pcov_open( array $actor, int $form_id, array $context ): array|\WP_Error {
		$form = $this->pcov_forms->pcov_load( $form_id );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$config = self::pcov_configuration( $form );
		if ( is_wp_error( $config ) ) {
			return $config; }
		if ( 0 !== get_current_user_id() || 'enabled' !== $form['status'] || 'public' !== ( $actor['kind'] ?? null ) || 'form' !== ( $actor['purpose'] ?? null ) || ! self::pcov_operation_key( $context['operation_id'] ?? null ) || ! is_bool( $context['remember'] ?? false ) ) {
			return self::pcov_error( 'pcov_guest_unavailable', 403 ); }
		$facts = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $facts ) ) {
			return $facts; }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_guest_open',
			array(
				'kind'     => 'post',
				'type'     => $form['target']['type'],
				'id'       => null,
				'revision' => null,
			),
			array_merge(
				$context,
				array(
					'form' => $form,
					'mode' => 'draft',
				)
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$admitted = call_user_func( $this->pcov_guard, 'guest_open', $actor, $form, $context );
		if ( true !== $admitted ) {
			return is_wp_error( $admitted ) ? $admitted : self::pcov_error( 'pcov_guest_forbidden', 403 ); }
		try {
			$raw = bin2hex( random_bytes( 32 ) );
		} catch ( \Throwable $error ) {
			return self::pcov_error( 'pcov_guest_random', 503 ); }
		$scope = $this->pcov_repository->pcov_create_scope(
			array(
				'handle_digest'      => hash( 'sha256', $raw ),
				'operation_key'      => hash( 'sha256', $context['operation_id'] ),
				'form_id'            => $form['form_id'],
				'form_revision'      => $form['revision'],
				'owner_user_id'      => $config['owner_user_id'],
				'verification_state' => $config['verification_required'] ? 'pending' : 'not_required',
				'expires_at'         => gmdate( 'Y-m-d H:i:s', time() + ( ( $context['remember'] ?? false ) ? 604800 : 1200 ) ),
			)
		);
		return is_wp_error( $scope ) ? $scope : array(
			'scope'      => $scope,
			'raw_handle' => $raw,
		);
	}

	/**
	 * Resolves a cookie handle against both current scope and current saved form revision.
	 *
	 * @since 0.1.0
	 * @param string $raw_handle Ephemeral HttpOnly cookie value.
	 * @param int    $form_id Actual placement form.
	 * @return array|\WP_Error Safe GuestScope; no raw handle or identity returned.
	 */
	public function pcov_resolve_scope( string $raw_handle, int $form_id ): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_guest( $raw_handle, $form_id );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$current = $this->pcov_current( $actor );
		return is_wp_error( $current ) ? $current : $this->pcov_repository->pcov_public( $current['scope'] );
	}

	/**
	 * Saves incomplete nonsecret values in this scope without publishing a native object.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual cookie-resolved guest actor.
	 * @param array $target Current root-resolved native target; null or this scope's draft only.
	 * @param array $input Actual typed values/clear_fields.
	 * @param array $context Trusted expected_scope_revision, placement_key and zero-based step.
	 * @return array|\WP_Error Current scope receipt with no retained values or identity.
	 */
	public function pcov_save_progress( array $actor, array $target, array $input, array $context ): array|\WP_Error {
		$current = $this->pcov_current( $actor );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$scope = $current['scope'];
		$form  = $current['form'];
		if ( ! $this->pcov_target( $scope, $form, $target ) || ( $context['expected_scope_revision'] ?? null ) !== $scope['revision'] || ! is_string( $context['placement_key'] ?? null ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $context['placement_key'] ) || ! is_int( $context['step'] ?? null ) || $context['step'] < 0 || $context['step'] >= count( $form['schema']['steps'] ) ) {
			return self::pcov_error( 'pcov_guest_conflict', 409 ); }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_guest_save_draft',
			$target,
			array_merge(
				$context,
				array(
					'form' => $form,
					'mode' => 'draft',
				)
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$admitted = call_user_func( $this->pcov_guard, 'guest_progress', $actor, $form, $context );
		if ( true !== $admitted ) {
			return is_wp_error( $admitted ) ? $admitted : self::pcov_error( 'pcov_guest_forbidden', 403 ); }
		$input = Pcov_FormProgress::pcov_nonsecret_input( $form['schema']['fields'], $input );
		$patch = $this->pcov_forms->pcov_validate( $actor, $form, $target, $input, 'draft' );
		if ( is_wp_error( $patch ) ) {
			return $patch; }
		$clean    = Pcov_FormProgress::pcov_nonsecret_input(
			$form['schema']['fields'],
			array(
				'values'       => self::pcov_row_origins( $form['schema']['fields'], $patch['values'], $input['values'] ),
				'clear_fields' => $patch['clear_fields'],
			)
		);
		$identity = $this->pcov_identity( $current['config'], $clean['values'] );
		if ( is_wp_error( $identity ) ) {
			return $identity; }
		return $this->pcov_repository->pcov_save_progress(
			$scope['id'],
			$scope['revision'],
			array(
				'target'        => $target,
				'placement_key' => $context['placement_key'],
				'step'          => $context['step'],
				'input'         => $clean,
			),
			$identity
		);
	}

	/**
	 * Revalidates retained fields and exact target before restoring this guest's progress.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current cookie-resolved guest.
	 * @param array  $target Actual current native target.
	 * @param string $placement_key Actual placement.
	 * @return array|null|\WP_Error Authorized nonsecret snapshot or absent/error.
	 */
	public function pcov_load_progress( array $actor, array $target, string $placement_key ): array|null|\WP_Error {
		$current = $this->pcov_current( $actor );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$scope    = $current['scope'];
		$form     = $current['form'];
		$progress = $scope['progress'];
		if ( ! $this->pcov_target( $scope, $form, $target ) ) {
			return self::pcov_error( 'pcov_guest_forbidden', 403 ); }
		if ( null === $progress ) {
			return null; }
		if ( ( $progress['target'] ?? null ) !== $target || ( $progress['placement_key'] ?? null ) !== $placement_key || ! is_array( $progress['input'] ?? null ) ) {
			return self::pcov_error( 'pcov_guest_conflict', 409 ); }
		$patch = $this->pcov_forms->pcov_validate( $actor, $form, $target, $progress['input'], 'draft' );
		if ( is_wp_error( $patch ) ) {
			return $patch; }
		$progress['input'] = Pcov_FormProgress::pcov_nonsecret_input(
			$form['schema']['fields'],
			array(
				'values'       => self::pcov_row_origins( $form['schema']['fields'], $patch['values'], $progress['input']['values'] ),
				'clear_fields' => $patch['clear_fields'],
			)
		);
		return $progress;
	}



	/**
	 * Discards this current guest's unfinished snapshot without deleting content or uploads.
	 *
	 * @since 0.1.0
	 * @param array $actor Current cookie-resolved guest.
	 * @param array $target Actual current native target.
	 * @param array $context Trusted discard admission and expected scope revision.
	 * @return array|\WP_Error Actual cleared scope or refusal.
	 */
	public function pcov_clear_progress( array $actor, array $target, array $context ): array|\WP_Error {
		$current = $this->pcov_current( $actor );
		if ( is_wp_error( $current ) ) {
			return $current; }
		if ( ! $this->pcov_target( $current['scope'], $current['form'], $target ) || ( $context['expected_scope_revision'] ?? null ) !== $current['scope']['revision'] ) {
			return self::pcov_error( 'pcov_guest_conflict', 409 ); }
		$guard = call_user_func( $this->pcov_guard, 'guest_progress', $actor, $current['form'], $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : self::pcov_error( 'pcov_guest_forbidden', 403 ); }
		$patch = $this->pcov_forms->pcov_validate(
			$actor,
			$current['form'],
			$target,
			array(
				'values'       => array(),
				'clear_fields' => array(),
			),
			'draft'
		);
		return is_wp_error( $patch ) ? $patch : $this->pcov_repository->pcov_clear_progress( $current['scope']['id'], $current['scope']['revision'] );
	}

	/**
	 * Compiles the final guest input and checks identity without granting publication.
	 *
	 * The caller still executes the actual C12 command with its independent payment,
	 * moderation, owner, quota and operation gates. This result is internal only.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual cookie-resolved guest actor.
	 * @param array $target Actual current native target.
	 * @param array $input Actual typed final input, including current agreement answers.
	 * @param array $context Root-bound final submission ticket and challenge facts.
	 * @return array|\WP_Error Current internal patch/identity/scope, never an accepted content result.
	 */
	public function pcov_prepare_submission( array $actor, array $target, array $input, array $context ): array|\WP_Error {
		$current = $this->pcov_current( $actor );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$scope = $current['scope'];
		$form  = $current['form'];
		if ( ! $this->pcov_target( $scope, $form, $target ) || ! in_array( $scope['verification_state'], array( 'verified', 'not_required' ), true ) ) {
			return self::pcov_error( 'pcov_guest_verification_required', 403 ); }
		$admitted = call_user_func( $this->pcov_guard, 'guest_submit', $actor, $form, $context );
		if ( true !== $admitted ) {
			return is_wp_error( $admitted ) ? $admitted : self::pcov_error( 'pcov_guest_forbidden', 403 ); }
		$patch = $this->pcov_forms->pcov_validate( $actor, $form, $target, $input, 'final' );
		if ( is_wp_error( $patch ) ) {
			return $patch; }
		$identity = $this->pcov_identity( $current['config'], $patch['values'] );
		if ( is_wp_error( $identity ) ) {
			return $identity; }
		if ( 'fields' === $current['config']['identity'] && ( '' === ( $identity['name'] ?? '' ) || '' === ( $identity['email'] ?? '' ) ) ) {
			return self::pcov_error( 'pcov_guest_identity_required', 422 ); }
		if ( $current['config']['verification_required'] && hash( 'sha256', strtolower( $identity['email'] ?? '' ) ) !== $scope['email_digest'] ) {
			return self::pcov_error( 'pcov_guest_verification_required', 403 ); }
		return array(
			'scope'         => $this->pcov_repository->pcov_public( $scope ),
			'form'          => $form,
			'target'        => $target,
			'patch'         => $patch,
			'identity'      => $identity,
			'owner_user_id' => $scope['owner_user_id'],
		);
	}

	/**
	 * Binds a genuine held C12 draft only after operation ownership is freshly proven.
	 *
	 * @since 0.1.0
	 * @param array $actor Current scope actor.
	 * @param array $result Actual C12 operation result, never a posted post ID.
	 * @param array $context Trusted current operation association and expected scope revision.
	 * @return array|\WP_Error Bound public scope or unavailable proof/conflict.
	 */
	public function pcov_bind_draft( array $actor, array $result, array $context ): array|\WP_Error {
		$current = $this->pcov_current( $actor );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$scope = $current['scope'];
		$form  = $current['form'];
		$ref   = $result['resource'] ?? null;
		if ( null === $this->pcov_draft_reader ) {
			return self::pcov_error( 'pcov_guest_draft_unavailable', 503 ); }
		if ( ! is_array( $ref ) || 'post' !== ( $ref['kind'] ?? null ) || ! self::pcov_id( $ref['id'] ?? null ) || ( $context['expected_scope_revision'] ?? null ) !== $scope['revision'] || ! self::pcov_operation_key( $result['operation_id'] ?? null ) ) {
			return self::pcov_error( 'pcov_guest_conflict', 409 ); }
		$proof = call_user_func( $this->pcov_draft_reader, $this->pcov_repository->pcov_public( $scope ), $form, $result, $context );
		if ( true !== $proof ) {
			return is_wp_error( $proof ) ? $proof : self::pcov_error( 'pcov_guest_forbidden', 403 ); }
		$post = get_post( $ref['id'] );
		if ( ! $post instanceof \WP_Post || $post->post_type !== $form['target']['type'] || (int) $post->post_author !== $scope['owner_user_id'] || ! in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
			return self::pcov_error( 'pcov_guest_forbidden', 403 ); }
		return $this->pcov_repository->pcov_bind_scope_draft( $scope['id'], $ref['id'], $scope['revision'] );
	}


	/**
	 * Closes the exact bound scope after a proven final C12 command, preventing reuse.
	 *
	 * @since 0.1.0
	 * @param array $actor Current guest actor before terminal closure.
	 * @param array $result Actual accepted final C12 receipt, never a posted object reference.
	 * @param array $context Trusted final operation association facts.
	 * @return array|\WP_Error Terminal scope or missing proof/conflict.
	 */
	public function pcov_finish_submission( array $actor, array $result, array $context ): array|\WP_Error {
		$current = $this->pcov_current( $actor );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$scope = $current['scope'];
		if ( null === $this->pcov_draft_reader || null === $scope['draft_id'] || ( $result['resource']['kind'] ?? null ) !== 'post' || ( $result['resource']['id'] ?? null ) !== $scope['draft_id'] || ! in_array( $result['effect'] ?? null, array( 'created', 'updated', 'pending' ), true ) ) {
			return self::pcov_error( 'pcov_guest_final_unavailable', 409 ); }
		$proof = call_user_func( $this->pcov_draft_reader, $this->pcov_repository->pcov_public( $scope ), $current['form'], $result, array_merge( $context, array( 'phase' => 'final' ) ) );
		if ( true !== $proof ) {
			return is_wp_error( $proof ) ? $proof : self::pcov_error( 'pcov_guest_forbidden', 403 ); }
		return $this->pcov_repository->pcov_submit_scope( $scope['id'], $scope['revision'], $scope['draft_id'] );
	}

	/**
	 * Delegates optional account creation to the independently configured real user form.
	 *
	 * @since 0.1.0
	 * @param array $actor Current guest actor.
	 * @param array $input Dedicated typed input for the actual configured user form.
	 * @param array $context Root-issued separate account command and its admission facts.
	 * @return array|\WP_Error Actual C16 pending/created receipt, never automatic guest-account approval.
	 */
	public function pcov_register_account( array $actor, array $input, array $context ): array|\WP_Error {
		$current = $this->pcov_current( $actor );
		if ( is_wp_error( $current ) ) {
			return $current; }
		if ( ! $current['config']['create_account'] || null === $this->pcov_registration || ! self::pcov_operation_key( $context['operation_id'] ?? null ) || hash( 'sha256', $context['operation_id'] ) === $current['scope']['operation_key'] ) {
			return self::pcov_error( 'pcov_guest_account_unavailable', 503 ); }
		$form = $this->pcov_forms->pcov_load( $current['config']['registration_form_id'] );
		if ( is_wp_error( $form ) ) {
			return $form; }
		if ( 'enabled' !== $form['status'] || 'user' !== $form['target']['kind'] || true !== ( $form['workflow']['registration_enabled'] ?? false ) ) {
			return self::pcov_error( 'pcov_guest_account_unavailable', 422 ); }
		$public_actor = $this->pcov_actors->pcov_public( 'registration' );
		if ( is_wp_error( $public_actor ) ) {
			return $public_actor; }
		$patch = $this->pcov_forms->pcov_validate(
			$public_actor,
			$form,
			array(
				'kind'     => 'user',
				'id'       => null,
				'type'     => $form['target']['type'],
				'revision' => null,
			),
			$input,
			'final'
		);
		return is_wp_error( $patch ) ? $patch : $this->pcov_registration->pcov_register( $public_actor, $form, $patch, $context );
	}


	/**
	 * Records a real verification request for subsequent C28 dispatch after journal commit.
	 *
	 * The returned operation/binding is internal. Public routes expose only a safe
	 * pending notice. C28 rereads the accepted reference and compares the frozen
	 * identity digest before resolving its actual subject and issuing a fresh URL.
	 *
	 * @since 0.1.0
	 * @param array $actor Current guest actor.
	 * @param array $target Actual scope-bound current native target.
	 * @param array $context Root-issued guest_save_draft request context, CSRF and rate facts.
	 * @return array|\WP_Error Internal durable operation and minimal accepted event, never a sent-mail claim.
	 */
	public function pcov_request_verification( array $actor, array $target, array $context ): array|\WP_Error {
		$current = $this->pcov_current( $actor );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$scope = $current['scope'];
		$form  = $current['form'];
		if ( null === $this->pcov_operations ) {
			return self::pcov_error( 'pcov_guest_notice_unavailable', 503 ); }
		if ( ! $current['config']['verification_required'] || ! $this->pcov_target( $scope, $form, $target ) || '' === ( $scope['identity']['name'] ?? '' ) || '' === $scope['email_digest'] || ! self::pcov_operation_key( $context['operation_id'] ?? null ) ) {
			return self::pcov_error( 'pcov_guest_identity_required', 422 ); }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_guest_save_draft',
			$target,
			array_merge(
				$context,
				array(
					'form' => $form,
					'mode' => 'draft',
				)
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$guard = call_user_func( $this->pcov_guard, 'guest_verification_request', $actor, $form, $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : self::pcov_error( 'pcov_guest_forbidden', 403 ); }
		$binding = array(
			'scope_id'      => $scope['id'],
			'form_id'       => $form['form_id'],
			'form_revision' => $form['revision'],
			'draft_id'      => $scope['draft_id'],
			'email_digest'  => $scope['email_digest'],
		);
		$claim   = $this->pcov_operations->pcov_claim_operation(
			$actor,
			$context,
			$target,
			array(
				'guest_action' => 'verification_requested',
				'binding'      => $binding,
			)
		);
		if ( is_wp_error( $claim ) ) {
			return $claim; }
		if ( 'completed' === $claim['state'] ) {
			if ( ( $claim['result']['data']['binding'] ?? null ) !== $binding || 'guest.verification_requested' !== ( $claim['result']['data']['event']['name'] ?? null ) ) {
				return self::pcov_error( 'pcov_guest_conflict', 409 ); }
			return array(
				'operation' => $claim['result'],
				'event'     => $claim['result']['data']['event'],
			); }
		if ( 'claimed' !== $claim['state'] ) {
			return self::pcov_error( 'pcov_guest_conflict', 409 ); }
		$resource  = array(
			'kind'     => 'guest_scope',
			'id'       => $scope['id'],
			'revision' => $scope['revision'],
		);
		$event     = array(
			'key'           => 'pcov_guest_' . substr( hash( 'sha256', $context['operation_id'] ), 0, 52 ),
			'name'          => 'guest.verification_requested',
			'operation_id'  => $context['operation_id'],
			'actor_key'     => $actor['key'],
			'target'        => $resource,
			'occurred_at'   => gmdate( 'Y-m-d H:i:s' ),
			'form_id'       => $form['form_id'],
			'form_revision' => $form['revision'],
		);
		$result    = array(
			'operation_id' => $context['operation_id'],
			'effect'       => 'accepted',
			'resource'     => $resource,
			'state'        => 'verification_requested',
			'data'         => array(
				'event'   => $event,
				'binding' => $binding,
			),
			'warnings'     => array(),
		);
		$completed = $this->pcov_operations->pcov_complete_operation( $claim['operation_id'], $claim['revision'], $result );
		if ( is_wp_error( $completed ) ) {
			return $completed; }
		return array(
			'operation' => $completed['result'],
			'event'     => $completed['result']['data']['event'],
		);
	}

	/**
	 * Delegates deliberate one-use verification without touching account or content state.
	 *
	 * @since 0.1.0
	 * @param string $raw_purpose_handle Ephemeral email link token.
	 * @param array  $context Root-resolved verification POST admission.
	 * @return array|\WP_Error Actual verified receipt or refusal.
	 */
	public function pcov_verify( string $raw_purpose_handle, array $context ): array|\WP_Error {
		return $this->pcov_verification->pcov_verify( $raw_purpose_handle, $context ); }

	/**
	 * Expires elapsed scope data and invokes only the bounded owned staging cleanup adapter.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual root-issued maintenance/owner actor.
	 * @param int   $scope_id Actual expired scope identifier.
	 * @param array $context Current policy context and operation ID.
	 * @return array|\WP_Error Actual expiration receipt; missing cleanup remains visible.
	 */
	public function pcov_expire( array $actor, int $scope_id, array $context ): array|\WP_Error {
		if ( ! self::pcov_operation_key( $context['operation_id'] ?? null ) ) {
			return self::pcov_error( 'pcov_guest_input', 422 ); }
		$scope = $this->pcov_repository->pcov_read_private_scope( $scope_id );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		if ( null === $scope ) {
			return self::pcov_error( 'pcov_guest_unavailable', 404 ); }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_guest_expire',
			array(
				'kind'     => 'guest_scope',
				'id'       => $scope_id,
				'type'     => null,
				'revision' => $scope['revision'],
			),
			$context
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		if ( ! in_array( $scope['state'], array( 'open', 'expired' ), true ) || strtotime( $scope['expires_at'] . ' UTC' ) > time() ) {
			return self::pcov_error( 'pcov_guest_conflict', 409 ); }
		$result = 'expired' === $scope['state'] ? $this->pcov_repository->pcov_public( $scope ) : $this->pcov_repository->pcov_expire_scope( $scope_id, $scope['revision'] );
		if ( is_wp_error( $result ) ) {
			return $result; }
		$warnings = array();
		$data     = array( 'scope' => $result );
		$cleanup  = null === $this->pcov_cleanup ? null : call_user_func( $this->pcov_cleanup, $result );
		if ( ! is_array( $cleanup ) || ! is_int( $cleanup['removed'] ?? null ) || $cleanup['removed'] < 0 || ! is_int( $cleanup['retained'] ?? null ) || $cleanup['retained'] < 0 || array_diff( array_keys( $cleanup ), array( 'removed', 'retained' ) ) ) {
			$warnings[] = array(
				'code'    => 'pcov_guest_cleanup_unavailable',
				'message' => __( 'The guest session expired. Unreferenced upload cleanup still needs attention.', 'portalcove' ),
			);
		} else {
			$data['cleanup'] = $cleanup; }
		return array(
			'operation_id' => $context['operation_id'],
			'effect'       => 'updated',
			'resource'     => array(
				'kind'     => 'guest_scope',
				'id'       => $scope_id,
				'revision' => $result['revision'],
			),
			'state'        => 'expired',
			'data'         => $data,
			'warnings'     => $warnings,
		);
	}

	/**
	 * Validates only the finite selected guest workflow and real top-level identity fields.
	 *
	 * @since 0.1.0
	 * @param array $form Actual freshly loaded TrustedForm.
	 * @return array|\WP_Error Safe defaults/current selected settings or actionable refusal.
	 */
	public static function pcov_configuration( array $form ): array|\WP_Error {
		if ( true !== ( $form['workflow']['guest_enabled'] ?? false ) || 'post' !== ( $form['target']['kind'] ?? null ) || ! self::pcov_id( $form['workflow']['owner_user_id'] ?? null ) || ! get_userdata( $form['workflow']['owner_user_id'] ) ) {
			return self::pcov_error( 'pcov_guest_unavailable', 422 ); }
		$defaults = array(
			'identity'              => 'none',
			'name_field_id'         => null,
			'email_field_id'        => null,
			'url_field_id'          => null,
			'verification_required' => false,
			'create_account'        => false,
			'registration_form_id'  => null,
		);
		$saved    = $form['workflow']['guest'] ?? array();
		if ( ! is_array( $saved ) || array_diff( array_keys( $saved ), array_keys( $defaults ) ) ) {
			return self::pcov_error( 'pcov_guest_configuration', 422 ); }
		$config = array_merge( $defaults, $saved );
		if ( ! in_array( $config['identity'], array( 'none', 'fields' ), true ) || ! is_bool( $config['verification_required'] ) || ! is_bool( $config['create_account'] ) || ( null !== $config['registration_form_id'] && ! self::pcov_id( $config['registration_form_id'] ) ) || ( $config['create_account'] && null === $config['registration_form_id'] ) ) {
			return self::pcov_error( 'pcov_guest_configuration', 422 ); }
		$fields = array();
		foreach ( $form['schema']['fields'] as $field ) {
			$fields[ $field['id'] ] = $field; }
		foreach ( array(
			'name'  => array( 'text' ),
			'email' => array( 'email', 'secondary_email' ),
			'url'   => array( 'url' ),
		) as $name => $types ) {
			$id = $config[ $name . '_field_id' ];
			if ( null !== $id && ( ! is_string( $id ) || ! isset( $fields[ $id ] ) || ! in_array( $fields[ $id ]['type'], $types, true ) || Pcov_FieldTypes::pcov_secret( $fields[ $id ] ) ) ) {
				return self::pcov_error( 'pcov_guest_configuration', 422 ); }
		}
		if ( ( 'fields' === $config['identity'] || $config['verification_required'] || $config['create_account'] ) && ( 'fields' !== $config['identity'] || null === $config['name_field_id'] || null === $config['email_field_id'] ) ) {
			return self::pcov_error( 'pcov_guest_identity_configuration', 422 ); }
		$type = get_post_type_object( $form['target']['type'] ?? '' );
		if ( ! $type || str_starts_with( $form['target']['type'], 'pcov_' ) || ! user_can( $form['workflow']['owner_user_id'], $type->cap->create_posts ) ) {
			return self::pcov_error( 'pcov_guest_owner', 422 ); }
		$config['owner_user_id'] = $form['workflow']['owner_user_id'];
		return $config;
	}

	/**
	 * Reloads the actual issued actor, scope, form revision and eventual native owner.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual request-private guest actor.
	 * @return array|\WP_Error Private current facts or concealed refusal.
	 */
	private function pcov_current( array $actor ): array|\WP_Error {
		$facts = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $facts ) ) {
			return $facts; }
		if ( 0 !== get_current_user_id() || 'guest' !== ( $actor['kind'] ?? null ) || ! is_array( $facts['scope'] ?? null ) || ( $actor['authority_id'] ?? null ) !== $facts['scope']['id'] ) {
			return self::pcov_error( 'pcov_guest_forbidden', 403 ); }
		$scope = $this->pcov_repository->pcov_read_private_scope( $facts['scope']['id'] );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		if ( null === $scope || 'open' !== $scope['state'] || strtotime( $scope['expires_at'] . ' UTC' ) <= time() ) {
			return self::pcov_error( 'pcov_guest_unavailable', 404 ); }
		$form = $this->pcov_forms->pcov_load( $scope['form_id'], $scope['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$config = self::pcov_configuration( $form );
		if ( is_wp_error( $config ) ) {
			return $config; }
		if ( 'enabled' !== $form['status'] || $scope['owner_user_id'] !== $config['owner_user_id'] ) {
			return self::pcov_error( 'pcov_guest_conflict', 409 ); }
		return array(
			'scope'  => $scope,
			'form'   => $form,
			'config' => $config,
		);
	}

	/**
	 * Matches the real form's native target and only this scope's bound draft.
	 *
	 * @since 0.1.0
	 * @param array $scope Current private scope.
	 * @param array $form Current form.
	 * @param array $target Current native object envelope.
	 * @return bool Whether the complete target matches.
	 */
	private function pcov_target( array $scope, array $form, array $target ): bool {
		return count( $target ) === 4 && ! array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) && 'post' === ( $target['kind'] ?? null ) && ( $target['type'] ?? null ) === $form['target']['type'] && array_key_exists( 'id', $target ) && $target['id'] === $scope['draft_id'] && array_key_exists( 'revision', $target ) && ( null === $target['id'] ? null === $target['revision'] : self::pcov_id( $target['revision'] ) );
	}

	/**
	 * Extracts optional byline identity only from actual draft-validated mapped fields.
	 *
	 * @since 0.1.0
	 * @param array $config Current finite configuration.
	 * @param array $values Actual C09 typed patch values.
	 * @return array|\WP_Error Bounded identity; missing incomplete values remain missing.
	 */
	private function pcov_identity( array $config, array $values ): array|\WP_Error {
		$identity = array();
		if ( 'none' === $config['identity'] ) {
			return $identity; }
		foreach ( array( 'name', 'email', 'url' ) as $key ) {
			$id = $config[ $key . '_field_id' ];
			if ( null === $id || ! array_key_exists( $id, $values ) || '' === $values[ $id ] || null === $values[ $id ] ) {
				continue; }
			$value = $values[ $id ];
			if ( ! is_string( $value ) || strlen( $value ) > ( 'name' === $key ? 200 : 2048 ) || ( 'email' === $key && ( strlen( $value ) > 254 || ! is_email( $value ) ) ) ) {
				return self::pcov_error( 'pcov_guest_identity', 422 ); }
			$identity[ $key ] = 'name' === $key ? sanitize_text_field( $value ) : $value;
		}
		return $identity;
	}

	/**
	 * Keeps existing row identities while leaving unsaved new rows explicitly new.
	 *
	 * @since 0.1.0
	 * @param array $fields Trusted fields.
	 * @param array $values Draft-validated values.
	 * @param array $original Original typed values before validator-issued new IDs.
	 * @return array Values with only genuinely new row IDs reset to null.
	 */
	private static function pcov_row_origins( array $fields, array $values, array $original ): array {
		foreach ( $fields as $field ) {
			$id = $field['id'];
			if ( ! in_array( $field['type'], array( 'repeat', 'table' ), true ) || ! is_array( $values[ $id ] ?? null ) ) {
				continue;
			}
			$options  = $field['options'][ $field['type'] ];
			$children = $options[ 'repeat' === $field['type'] ? 'children' : 'columns' ];
			foreach ( $values[ $id ] as $index => &$row ) {
				if ( null === ( $original[ $id ][ $index ]['row_id'] ?? null ) ) {
					$row['row_id'] = null;
				}
				$row['values'] = self::pcov_row_origins( $children, $row['values'], $original[ $id ][ $index ]['values'] ?? array() );
			}
			unset( $row );
		}
		return $values;
	}


	/**
	 * Checks positive integer identity without casting.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate identifier.
	 * @return bool Whether the ID is valid.
	 */
	private static function pcov_id( mixed $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= 9007199254740991; }
	/**
	 * Checks the exact shared operation key bounds.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate server key.
	 * @return bool Whether the key is valid.
	 */
	private static function pcov_operation_key( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $value ); }
	/**
	 * Returns an actionable safe refusal without exposing private scope contents.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed error code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe error.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		$message = 'pcov_guest_identity_configuration' === $code ? __( 'Guest identity needs configured name and email fields. Ask the site owner to complete this form setup.', 'portalcove' ) : __( 'This guest submission is unavailable or changed. Reload the form before continuing.', 'portalcove' );
		return new \WP_Error(
			$code,
			$message,
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
