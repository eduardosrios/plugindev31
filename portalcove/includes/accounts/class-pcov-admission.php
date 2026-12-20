<?php
/**
 * Canonical account requests and current admission gates.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Keeps account review separate from email, payment and content approval.
 *
 * @since 0.1.0
 */
final class Pcov_Admission {
	/**
	 * Canonical protected request storage.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Fresh operation policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Durable command journal.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Atomic native user creation adapter.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_create;
	/**
	 * Actual identity/request lock adapter.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_lock;
	/**
	 * Current role and protected-user ceiling.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_roles;
	/**
	 * Explicit unmanaged-account admission reader.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_unmanaged;
	/**
	 * Accepted durable transition notification callback.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_events;
	/**
	 * Actual staged-content continuation after account gates.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_continuation;
	/**
	 * Current saved registration schemas.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService|null
	 */
	private ?Pcov_FormService $pcov_forms;
	/**
	 * Finite current user asset-field resolver.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_assets;

	/**
	 * Binds only existing repositories and actual finite authority adapters.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Canonical account_request definitions.
	 * @param Pcov_Policy               $policy Current policy.
	 * @param Pcov_OperationRepository  $operations Shared journal.
	 * @param callable                  $create Callable(nativeData,requestID,context):WP_User|WP_Error; native user and pointer commit atomically.
	 * @param callable                  $lock Callable(identityKey,action):mixed; exclusive actual lock, action once, release finally.
	 * @param callable                  $roles Callable(actor,role,user|null,context):true|WP_Error; current saved ceiling and protected targets.
	 * @param callable                  $unmanaged Callable(WP_User,purpose):true|WP_Error; explicit current unmanaged-account decision.
	 * @param callable                  $events Callable(minimalDurableEvent):array|WP_Error; after commit only, no raw secrets.
	 * @param callable|null             $continuation Callable(actualRequest,context):actual post ResourceRef|WP_Error; selected staged content only.
	 * @param Pcov_FormService|null     $forms Current saved loader; missing denies account creation.
	 * @param callable|null             $assets Callable(actor,currentForm,actualRequest,context):exact selected metadata map or WP_Error.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_Policy $policy, Pcov_OperationRepository $operations, callable $create, callable $lock, callable $roles, callable $unmanaged, callable $events, ?callable $continuation = null, ?Pcov_FormService $forms = null, ?callable $assets = null ) {
		$this->pcov_definitions  = $definitions;
		$this->pcov_policy       = $policy;
		$this->pcov_operations   = $operations;
		$this->pcov_create       = \Closure::fromCallable( $create );
		$this->pcov_lock         = \Closure::fromCallable( $lock );
		$this->pcov_roles        = \Closure::fromCallable( $roles );
		$this->pcov_unmanaged    = \Closure::fromCallable( $unmanaged );
		$this->pcov_events       = \Closure::fromCallable( $events );
		$this->pcov_continuation = null === $continuation ? null : \Closure::fromCallable( $continuation );
		$this->pcov_forms        = $forms;
		$this->pcov_assets       = null === $assets ? null : \Closure::fromCallable( $assets );
	}

	/**
	 * Loads a complete current canonical request, never posted approval state.
	 *
	 * @since 0.1.0
	 * @param int $id Actual protected request ID.
	 * @return array|\WP_Error Request definition.
	 */
	public function pcov_request( int $id ): array|\WP_Error {
		if ( ! self::pcov_id( $id ) ) {
			return self::pcov_error( 'pcov_account_request_invalid', 400 );}
		$r = $this->pcov_definitions->pcov_get_definition( 'account_request', $id );
		if ( is_wp_error( $r ) ) {
			return $r;}
		if ( ! is_array( $r ) || ! in_array( $r['state'] ?? null, array( 'pending', 'approved', 'rejected', 'cancelled' ), true ) || ! is_array( $r['payload'] ?? null ) ) {
			return self::pcov_error( 'pcov_account_unavailable', 503 );}
		$p = $r['payload'];
		if ( ! self::pcov_id( $p['form_id'] ?? null ) || ! self::pcov_id( $p['form_revision'] ?? null ) || ! in_array( $p['mode'] ?? null, array( 'none', 'pre_account', 'account' ), true ) || ! array_key_exists( 'user_id', $p ) || ( null !== $p['user_id'] && ! self::pcov_id( $p['user_id'] ) ) || ! is_array( $p['identity'] ?? null ) || ! is_string( $p['identity']['user_login'] ?? null ) || ! is_email( $p['identity']['user_email'] ?? '' ) || ! is_array( $p['core'] ?? null ) || ! is_array( $p['meta'] ?? null ) || ! is_string( $p['role'] ?? null ) || ! is_bool( $p['verification_required'] ?? null ) || ! is_bool( $p['email_verified'] ?? null ) ) {
			return self::pcov_error( 'pcov_account_unavailable', 503 );}
		return $r;
	}

	/**
	 * Evaluates current review and email gates for native sign-in and recovery.
	 *
	 * @since 0.1.0
	 * @param \WP_User $user Actual native user.
	 * @param string   $purpose Exact C15 purpose.
	 * @return true|\WP_Error Current admission result.
	 */
	public function pcov_admit( \WP_User $user, string $purpose ): true|\WP_Error {
		if ( ! in_array( $purpose, array( 'login', 'social_sign_in', 'request_reset', 'reset_password', 'change_password' ), true ) ) {
			return self::pcov_error( 'pcov_account_unavailable', 403 );}
		$pointer = get_user_meta( (int) $user->ID, 'pcov_account_request_id', true );
		if ( '' === $pointer ) {
			$v = ( $this->pcov_unmanaged )( $user, $purpose );
			return true === $v ? true : ( is_wp_error( $v ) ? $v : self::pcov_error( 'pcov_account_unavailable', 403 ) );}
		if ( is_string( $pointer ) && ctype_digit( $pointer ) ) {
			$pointer = (int) $pointer;}
		if ( ! self::pcov_id( $pointer ) ) {
			return self::pcov_error( 'pcov_account_unavailable', 403 );}
		$r = $this->pcov_request( $pointer );
		if ( is_wp_error( $r ) ) {
			return $r;
		}$p = $r['payload'];
		if ( $p['user_id'] !== (int) $user->ID || 0 !== strcasecmp( $p['identity']['user_email'], $user->user_email ) || $p['identity']['user_login'] !== $user->user_login ) {
			return self::pcov_error( 'pcov_account_unavailable', 403 );}
		if ( in_array( $r['state'], array( 'rejected', 'cancelled' ), true ) ) {
			return self::pcov_error( 'pcov_account_denied', 403 );}
		if ( 'pending' === $r['state'] ) {
			return self::pcov_error( 'pcov_account_pending', 403 );}
		if ( $p['verification_required'] && ! $p['email_verified'] ) {
			return self::pcov_error( 'pcov_account_unverified', 403 );}
		return true;
	}

	/**
	 * Applies the same admission gate to the actual native authenticate filter.
	 *
	 * @since 0.1.0
	 * @param mixed $user Existing native authentication result.
	 * @return mixed Existing failure or current admitted user.
	 */
	public function pcov_authenticate( mixed $user ): mixed {
		if ( ! $user instanceof \WP_User ) {
			return $user;
		}$allowed = $this->pcov_admit( $user, 'login' );
		return true === $allowed ? $user : $allowed;
	}

	/**
	 * Requests native password setup only after independent account gates permit it.
	 *
	 * @since 0.1.0
	 * @param array $request Actual persisted request.
	 * @param array $context Actual source operation context.
	 * @return array|null|\WP_Error Actual notification handoff or no eligible setup.
	 */
	public function pcov_setup_password( array $request, array $context ): array|null|\WP_Error {
		$p = $request['payload'];
		if ( true !== ( $p['password_setup_required'] ?? false ) || null === $p['user_id'] ) {
			return null;
		}$user = get_userdata( $p['user_id'] );
		if ( ! $user instanceof \WP_User || true !== $this->pcov_admit( $user, 'request_reset' ) ) {
			return null;
		}return $this->pcov_emit( $request, 'account.password_reset_requested', $context );
	}

	/**
	 * Refuses unsafe native roles even if a saved role selector is tampered with.
	 *
	 * @since 0.1.0
	 * @param array         $actor Current actor.
	 * @param string        $role Server-selected role.
	 * @param \WP_User|null $user Actual review target when it exists.
	 * @param array         $context Trusted current facts.
	 * @return true|\WP_Error Role ceiling decision.
	 */
	public function pcov_role( array $actor, string $role, ?\WP_User $user, array $context ): true|\WP_Error {
		$r = get_role( $role );
		if ( ! $r || 'administrator' === $role ) {
			return self::pcov_error( 'pcov_account_role_forbidden', 403 );}
		foreach ( array( 'manage_options', 'pcov_manage', 'promote_users', 'create_users', 'edit_users', 'delete_users', 'install_plugins', 'activate_plugins', 'edit_plugins', 'update_plugins', 'install_themes', 'switch_themes', 'edit_themes', 'update_themes', 'import', 'export' ) as $cap ) {
			if ( ! empty( $r->capabilities[ $cap ] ) ) {
				return self::pcov_error( 'pcov_account_role_forbidden', 403 );}
		}
		$v = ( $this->pcov_roles )( $actor, $role, $user, $context );
		return true === $v ? true : ( is_wp_error( $v ) ? $v : self::pcov_error( 'pcov_account_role_forbidden', 403 ) );
	}

	/**
	 * Runs one bounded action under the actual identity lock.
	 *
	 * @since 0.1.0
	 * @param string   $identity Stable nonsecret lock key.
	 * @param callable $action Exactly once action.
	 * @return mixed Actual adapter result.
	 */
	public function pcov_locked( string $identity, callable $action ): mixed {
		$called = false;
		return ( $this->pcov_lock )(
			$identity,
			function () use ( $action, &$called ) {
				if ( $called ) {
					return self::pcov_error( 'pcov_account_action_repeated', 409 );
				}$called = true;
				return $action();
			}
		);
	}

	/**
	 * Creates only a native user linked to an already durable pending request.
	 *
	 * @since 0.1.0
	 * @param array       $actor Current requester/reviewer.
	 * @param array       $request Actual pending request.
	 * @param string|null $password Ephemeral validated password, null generates a native random password.
	 * @param array       $context Current role/operation facts.
	 * @return array|\WP_Error Updated request after actual identity commit.
	 */
	public function pcov_materialize( array $actor, array $request, ?string $password, array $context ): array|\WP_Error {
		$r = $this->pcov_request( $request['id'] );
		if ( is_wp_error( $r ) ) {
			return $r;
		}if ( $r['revision'] !== $request['revision'] || 'pending' !== $r['state'] || null !== $r['payload']['user_id'] ) {
			return self::pcov_error( 'pcov_account_conflict', 409 );}
		$p = $r['payload'];
		if ( null === $this->pcov_forms ) {
			return self::pcov_error( 'pcov_account_schema_unavailable', 503 ); }
		$form = $this->pcov_forms->pcov_load( $p['form_id'], $p['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form;}
		if ( 'enabled' !== ( $form['status'] ?? null ) || 'user' !== ( $form['target']['kind'] ?? null ) || true !== ( $form['workflow']['registration_enabled'] ?? false ) || ( $form['workflow']['registration']['role'] ?? 'subscriber' ) !== $p['role'] ) {
			return self::pcov_error( 'pcov_account_schema_changed', 409 );}
		$core_keys = array();
		$meta_keys = array();
		foreach ( $form['schema']['fields'] as $field ) {
			$binding = $field['binding'];
			if ( 'user_core' === $binding['kind'] && in_array( $binding['key'], array( 'user_url', 'display_name', 'first_name', 'last_name', 'nickname', 'description' ), true ) ) {
				$core_keys[] = $binding['key'];
			} elseif ( 'user_meta' === $binding['kind'] && ! str_starts_with( $binding['key'], 'pcov_' ) && preg_match( '/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/D', $binding['key'] ) && ! preg_match( '/(?:capabilities|user_level|session_tokens|activation_key|reset_key)/i', $binding['key'] ) && ! in_array( $field['type'], array( 'password', 'captcha', 'math_captcha', 'file', 'image', 'media', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'audio', 'video', 'map' ), true ) ) {
				$meta_keys[] = $binding['key'];}
		}
		if ( array_diff( array_keys( $p['core'] ), $core_keys ) || array_diff( array_keys( $p['meta'] ), $meta_keys ) ) {
			return self::pcov_error( 'pcov_account_fields_forbidden', 403 );}
		$allowed = $this->pcov_role( $actor, $p['role'], null, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;}
		$asset_values  = array();
		$stored_assets = $p['assets'] ?? array();
		if ( ! is_array( $stored_assets ) || ! array_is_list( $stored_assets ) ) {
			return self::pcov_error( 'pcov_account_asset_invalid', 503 );}
		if ( $stored_assets ) {
			if ( null === $this->pcov_assets ) {
				return self::pcov_error( 'pcov_account_asset_unavailable', 503 );}
			$asset_keys = array();
			foreach ( $stored_assets as $selected ) {
				$selected_id  = $selected['field_id'] ?? null;
				$selected_key = $selected['key'] ?? null;
				$matching     = array_filter( $form['schema']['fields'], static fn( $f )=>$selected_id === $f['id'] && 'user_meta' === $f['binding']['kind'] && $selected_key === $f['binding']['key'] && in_array( $f['type'], array( 'file', 'image', 'media', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'audio', 'video' ), true ) );
				if ( 1 !== count( $matching ) ) {
					return self::pcov_error( 'pcov_account_asset_invalid', 403 );
				}$asset_keys[] = $selected['key'];}
			$asset_values = ( $this->pcov_assets )( $actor, $form, $r, $context );
			if ( is_wp_error( $asset_values ) ) {
				return $asset_values;}
			if ( ! is_array( $asset_values ) || array_diff( array_keys( $asset_values ), $asset_keys ) || array_diff( $asset_keys, array_keys( $asset_values ) ) || ! is_string( wp_json_encode( $asset_values ) ) || strlen( wp_json_encode( $asset_values ) ) > 65536 ) {
				return self::pcov_error( 'pcov_account_asset_invalid', 503 );}
		}
		$data = array_merge(
			$p['core'],
			$p['identity'],
			array(
				'role'       => $p['role'],
				'user_pass'  => null === $password ? wp_generate_password( 32, true, true ) : $password,
				'meta_input' => array_merge( $p['meta'], $asset_values, array( 'pcov_account_request_id' => $r['id'] ) ),
			)
		);
		$user = ( $this->pcov_create )( $data, $r['id'], $context );
		unset( $data['user_pass'] );
		if ( is_wp_error( $user ) ) {
			return $user;}
		if ( ! $user instanceof \WP_User || ! self::pcov_id( (int) $user->ID ) || (string) get_user_meta( (int) $user->ID, 'pcov_account_request_id', true ) !== (string) $r['id'] || 0 !== strcasecmp( $user->user_email, $p['identity']['user_email'] ) || $user->user_login !== $p['identity']['user_login'] || ! in_array( $p['role'], $user->roles, true ) ) {
			return self::pcov_error( 'pcov_account_creation_unresolved', 409 );}
		$r['payload']['user_id'] = (int) $user->ID;
		$saved                   = $this->pcov_definitions->pcov_cas_definition( $r, $r['revision'] );
		return is_wp_error( $saved ) ? self::pcov_error( 'pcov_account_creation_unresolved', 409 ) : $saved;
	}

	/**
	 * Reviews one current request with native and configured per-object authority.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current authenticated reviewer.
	 * @param array  $target Exact definition/account_request ID/revision.
	 * @param string $decision approve or deny.
	 * @param array  $context Current operation UUID and policy context.
	 * @return array|\WP_Error Actual durable review result.
	 */
	public function pcov_review( array $actor, array $target, string $decision, array $context ): array|\WP_Error {
		if ( ! in_array( $decision, array( 'approve', 'deny' ), true ) || 'definition' !== ( $target['kind'] ?? null ) || 'account_request' !== ( $target['type'] ?? null ) || ! self::pcov_id( $target['id'] ?? null ) || ! self::pcov_id( $target['revision'] ?? null ) ) {
			return self::pcov_error( 'pcov_account_request_invalid', 400 );}
		return $this->pcov_locked(
			'request:' . $target['id'],
			function () use ( $actor, $target, $decision, $context ) {
				$r = $this->pcov_request( $target['id'] );
				if ( is_wp_error( $r ) ) {
					return $r;}
				$user = null;
				if ( null !== $r['payload']['user_id'] ) {
					$user = get_userdata( $r['payload']['user_id'] );
					if ( ! $user instanceof \WP_User ) {
						return self::pcov_error( 'pcov_account_unavailable', 503 );}
				}
				$op = 'approve' === $decision ? 'pcov_account_approve' : 'pcov_account_deny';
				if ( 'user' !== ( $actor['kind'] ?? null ) || ! self::pcov_id( $actor['user_id'] ?? null ) || ! user_can( $actor['user_id'], 'promote_users' ) || ( 'approve' === $decision && null === $user && ! user_can( $actor['user_id'], 'create_users' ) ) ) {
					return self::pcov_error( 'pcov_account_forbidden', 403 );}
				$allowed = $this->pcov_role( $actor, $r['payload']['role'], $user, $context );
				if ( is_wp_error( $allowed ) ) {
					return $allowed;}
				$native  = array(
					'kind'     => 'user',
					'type'     => null,
					'id'       => $user ? (int) $user->ID : null,
					'revision' => null,
				);
				$allowed = $this->pcov_policy->pcov_decide( $actor, $op, $native, $context );
				if ( is_wp_error( $allowed ) ) {
					return $allowed;}
				$journal = $this->pcov_operations->pcov_claim_operation(
					$actor,
					array_merge( $context, array( 'operation' => $op ) ),
					$target,
					array(
						'decision'   => $decision,
						'request_id' => $r['id'],
					)
				);
				if ( is_wp_error( $journal ) ) {
					return $journal;}
				if ( 'completed' === ( $journal['state'] ?? null ) ) {
					return $journal['result'];}
				if ( $r['revision'] !== $target['revision'] || 'pending' !== $r['state'] ) {
					return self::pcov_error( 'pcov_account_conflict', 409 );}
				if ( 'approve' === $decision && null === $user ) {
					$r = $this->pcov_materialize( $actor, $r, null, $context );
					if ( is_wp_error( $r ) ) {
						return $r;}
				}
				$r['state'] = 'approve' === $decision ? 'approved' : 'rejected';
				$saved      = $this->pcov_definitions->pcov_cas_definition( $r, $r['revision'] );
				if ( is_wp_error( $saved ) ) {
					return $saved;}
				if ( 'rejected' === $saved['state'] && null !== $saved['payload']['user_id'] ) {
					\WP_Session_Tokens::get_instance( $saved['payload']['user_id'] )->destroy_all();}
				$result = self::pcov_result( $context, 'updated', $saved );
				$done   = $this->pcov_operations->pcov_complete_operation( $journal['operation_id'], $journal['revision'], $result );
				if ( is_wp_error( $done ) ) {
					return self::pcov_error( 'pcov_account_review_unresolved', 409 );}
				$this->pcov_emit( $saved, 'approve' === $decision ? 'account.approved' : 'account.denied', $context );
				$this->pcov_setup_password( $saved, $context );
				$continued = $this->pcov_continue( $saved, $context );
				if ( is_wp_error( $continued ) ) {
					return $continued;
				}if ( is_array( $continued ) ) {
					$result['data']['content_resource'] = $continued;}
				return $result;
			}
		);
	}

	/**
	 * Lists authorized requests with state filtering before counts and pagination.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner/reviewer.
	 * @param array $query Page, per_page and optional exact state.
	 * @param array $context Current policy context.
	 * @return array|\WP_Error Page of safe request DTOs.
	 */
	public function pcov_list( array $actor, array $query, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $query ), array( 'page', 'per_page', 'state' ) ) || ! in_array( $query['state'] ?? 'pending', array( 'pending', 'approved', 'rejected', 'cancelled', 'all' ), true ) ) {
			return self::pcov_error( 'pcov_account_request_invalid', 400 );}
		$scope = $this->pcov_policy->pcov_scope(
			$actor,
			'pcov_definition_read',
			array(
				'kind' => 'definition',
				'type' => 'account_request',
			),
			$context
		);
		if ( is_wp_error( $scope ) ) {
			return $scope;}
		if ( 'all' !== ( $query['state'] ?? 'pending' ) ) {
			$selected        = array( $query['state'] ?? 'pending' );
			$scope['states'] = empty( $scope['states'] ) ? $selected : array_values( array_intersect( $scope['states'], $selected ) );
			if ( array() === $scope['states'] ) {
				$scope['mode'] = 'none';}
		}
		$page = $this->pcov_definitions->pcov_list_definitions(
			'account_request',
			$scope,
			array(
				'page'     => $query['page'] ?? 1,
				'per_page' => $query['per_page'] ?? 20,
			)
		);
		if ( is_wp_error( $page ) ) {
			return $page;}
		foreach ( $page['items'] as &$item ) {
			$item = self::pcov_dto( $item );
		}unset( $item );
		return $page;
	}

	/**
	 * Emits only an actual committed request reference.
	 *
	 * @since 0.1.0
	 * @param array  $request Actual saved definition.
	 * @param string $name Fixed source event name.
	 * @param array  $context Source operation identity.
	 * @return array|\WP_Error Actual dispatch status, independent of source acceptance.
	 */
	public function pcov_emit( array $request, string $name, array $context ): array|\WP_Error {
		$r = ( $this->pcov_events )(
			array(
				'name'         => $name,
				'request_id'   => $request['id'],
				'revision'     => $request['revision'],
				'operation_id' => $context['operation_id'] ?? null,
			)
		);
		return is_array( $r ) || is_wp_error( $r ) ? $r : self::pcov_error( 'pcov_account_notification_unavailable', 503 );
	}

	/**
	 * Continues only an actual staged contribution after independent account gates.
	 *
	 * @since 0.1.0
	 * @param array $request Current persisted request.
	 * @param array $context Actual source operation context.
	 * @return array|null|\WP_Error Actual post reference, null when still held, or reconciliation error.
	 */
	public function pcov_continue( array $request, array $context ): array|null|\WP_Error {
		$r = $this->pcov_request( $request['id'] );
		if ( is_wp_error( $r ) ) {
			return $r;
		}$p = $r['payload'];
		if ( null === ( $p['combined'] ?? null ) || 'approved' !== $r['state'] || null === $p['user_id'] || ( $p['verification_required'] && ! $p['email_verified'] ) ) {
			return null;}
		$user = get_userdata( $p['user_id'] );
		if ( ! $user instanceof \WP_User || true !== $this->pcov_admit( $user, 'login' ) || null === $this->pcov_continuation ) {
			return self::pcov_error( 'pcov_account_combined_unresolved', 409 );}
		$v = ( $this->pcov_continuation )( $r, $context );
		if ( is_wp_error( $v ) ) {
			return $v;
		}if ( ! is_array( $v ) || 'post' !== ( $v['kind'] ?? null ) || ! self::pcov_id( $v['id'] ?? null ) || ! self::pcov_id( $v['revision'] ?? null ) ) {
			return self::pcov_error( 'pcov_account_combined_unresolved', 409 );
		}return $v;
	}

	/**
	 * Builds a safe current account-request result.
	 *
	 * @since 0.1.0
	 * @param array  $context Source operation context.
	 * @param string $effect Actual effect.
	 * @param array  $request Persisted request.
	 * @return array Domain result without credentials or verification handles.
	 */
	public static function pcov_result( array $context, string $effect, array $request ): array {
		return array(
			'operation_id' => $context['operation_id'] ?? null,
			'effect'       => $effect,
			'resource'     => array(
				'kind'     => 'definition',
				'id'       => $request['id'],
				'revision' => $request['revision'],
			),
			'state'        => $request['state'],
			'data'         => self::pcov_dto( $request ),
			'warnings'     => array(),
		);
	}
	/**
	 * Removes private collected fields and verification digests from customer DTOs.
	 *
	 * @since 0.1.0
	 * @param array $request Actual request.
	 * @return array Allowlisted DTO.
	 */
	public static function pcov_dto( array $request ): array {
		$p = $request['payload'];
		return array(
			'id'                    => $request['id'],
			'revision'              => $request['revision'],
			'state'                 => $request['state'],
			'mode'                  => $p['mode'],
			'user_id'               => $p['user_id'],
			'name'                  => $p['core']['display_name'] ?? $p['identity']['user_login'],
			'email'                 => $p['identity']['user_email'],
			'role'                  => $p['role'],
			'verification_required' => $p['verification_required'],
			'email_verified'        => $p['email_verified'],
			'form_id'               => $p['form_id'],
		);
	}
	/**
	 * Checks interoperable positive native identifiers.
	 *
	 * @since 0.1.0
	 * @param mixed $id Candidate ID.
	 * @return bool Whether the ID is a bounded integer.
	 */
	public static function pcov_id( mixed $id ): bool {
		return is_int( $id ) && $id > 0 && $id <= min( PHP_INT_MAX, 9007199254740991 );}
	/**
	 * Returns a finite safe domain error.
	 *
	 * @since 0.1.0
	 * @param string $code Finite authored code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe error.
	 */
	public static function pcov_error( string $code, int $status = 403 ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This account action could not be completed. Reload the current status before trying again.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);}
}
