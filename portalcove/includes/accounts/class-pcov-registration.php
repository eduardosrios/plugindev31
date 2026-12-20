<?php
/**
 * Saved-form registration and held account requests.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Coordinates native account creation without trusting posted roles or actions.
 *
 * @since 0.1.0
 */
final class Pcov_Registration {
	/**
	 * Saved form loader and validator.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Canonical requests.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Shared repeat protection.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Current account authority.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Canonical review and native identity adapter.
	 *
	 * @since 0.1.0
	 * @var Pcov_Admission
	 */
	private Pcov_Admission $pcov_admission;
	/**
	 * Current request/challenge/password/terms guard.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_guard;
	/**
	 * Actual nonpublic combined content coordinator.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_combined;

	/**
	 * Binds current services without installing routes or replacing sessions.
	 *
	 * @since 0.1.0
	 * @param Pcov_FormService          $forms Current saved-form service.
	 * @param Pcov_DefinitionRepository $definitions Protected request repository.
	 * @param Pcov_OperationRepository  $operations Shared command journal.
	 * @param Pcov_Policy               $policy Current policy.
	 * @param Pcov_Admission            $admission Current admission coordinator.
	 * @param callable                  $guard Callable(phase,actor,form,validatedPatch,context):true|WP_Error; entry checks current request; commit consumes selected challenge and validates terms/password.
	 * @param callable|null             $combined Callable(phase,actualRequest,patch,context):array|WP_Error; stage/commit actual nonpublic content reference, no invented atomicity.
	 */
	public function __construct( Pcov_FormService $forms, Pcov_DefinitionRepository $definitions, Pcov_OperationRepository $operations, Pcov_Policy $policy, Pcov_Admission $admission, callable $guard, ?callable $combined = null ) {
		$this->pcov_forms       = $forms;
		$this->pcov_definitions = $definitions;
		$this->pcov_operations  = $operations;
		$this->pcov_policy      = $policy;
		$this->pcov_admission   = $admission;
		$this->pcov_guard       = \Closure::fromCallable( $guard );
		$this->pcov_combined    = null === $combined ? null : \Closure::fromCallable( $combined );
	}

	/**
	 * Registers or holds one actual saved-form request under a stable identity lock.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved public registration actor.
	 * @param array $form Saved form identity and expected revision.
	 * @param array $patch Internal typed field patch; never a request-selected schema.
	 * @param array $context Current source operation identity and entry facts.
	 * @return array|\WP_Error Actual account/request result without secrets.
	 */
	public function pcov_register( array $actor, array $form, array $patch, array $context ): array|\WP_Error {
		if ( 0 !== get_current_user_id() ) {
			return Pcov_Admission::pcov_error( 'pcov_account_session_active', 409 );}
		if ( ! Pcov_Admission::pcov_id( $form['form_id'] ?? null ) || ! Pcov_Admission::pcov_id( $form['revision'] ?? null ) || ! is_array( $patch['values'] ?? null ) || ! is_array( $patch['present_fields'] ?? null ) || ! is_array( $patch['clear_fields'] ?? null ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_input_invalid', 422 );}
		$loaded = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}$form = $loaded;
		if ( 'enabled' !== ( $form['status'] ?? null ) || 'user' !== ( $form['target']['kind'] ?? null ) || true !== ( $form['workflow']['registration_enabled'] ?? false ) || ! get_option( 'users_can_register' ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_registration_disabled', 403 );}
		$config = $this->pcov_configuration( $form );
		if ( is_wp_error( $config ) ) {
			return $config;}
		$target   = array(
			'kind'     => 'user',
			'type'     => $form['target']['type'],
			'id'       => null,
			'revision' => null,
		);
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_account_register',
			$target,
			array_merge(
				$context,
				array(
					'form' => $form,
					'mode' => 'final',
				)
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;}
		if ( ! is_array( $decision['allowed_fields'] ?? null ) || ( $decision['form_revision'] ?? null ) !== $form['revision'] || array_diff( $patch['present_fields'], $decision['allowed_fields'] ) || array_diff( array_keys( $patch['values'] ), $patch['present_fields'] ) || array_diff( $patch['clear_fields'], $patch['present_fields'] ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_fields_forbidden', 403 );}
		$mapped = $this->pcov_fields( $form, $patch );
		if ( is_wp_error( $mapped ) ) {
			return $mapped;}
		$guard = ( $this->pcov_guard )( 'entry', $actor, $form, $patch, $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : Pcov_Admission::pcov_error( 'pcov_account_entry_denied', 403 );}
		$role = $this->pcov_admission->pcov_role( $actor, $config['role'], null, array_merge( $context, array( 'form' => $form ) ) );
		if ( is_wp_error( $role ) ) {
			return $role;}
		if ( in_array( strtolower( $mapped['identity']['user_login'] ), $config['disallowed_usernames'], true ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_username_invalid', 422 );}
		$identity = 'identity:' . hash( 'sha256', strtolower( $mapped['identity']['user_email'] ) );
		return $this->pcov_admission->pcov_locked(
			$identity,
			function () use ( $actor, $form, $patch, $context, $config, $mapped, $target ) {
				if ( 0 !== get_current_user_id() ) {
					return Pcov_Admission::pcov_error( 'pcov_account_session_active', 409 );}
				$journal = $this->pcov_operations->pcov_claim_operation(
					$actor,
					array_merge( $context, array( 'operation' => 'pcov_account_register' ) ),
					$target,
					array(
						'form_id'               => $form['form_id'],
						'form_revision'         => $form['revision'],
						'identity_fingerprint'  => hash( 'sha256', wp_json_encode( $mapped['identity'] ) ),
						'nonsecret_fingerprint' => hash( 'sha256', wp_json_encode( array( $mapped['core'], $mapped['meta'], $mapped['assets'], $config ) ) ),
					)
				);
				if ( is_wp_error( $journal ) ) {
					return $journal;}
				if ( 'completed' === $journal['state'] ) {
					return $journal['result'];}
				$guard = ( $this->pcov_guard )( 'commit', $actor, $form, $patch, $context );
				if ( true !== $guard ) {
					return is_wp_error( $guard ) ? $guard : Pcov_Admission::pcov_error( 'pcov_account_entry_denied', 403 ); }
				if ( username_exists( $mapped['identity']['user_login'] ) || email_exists( $mapped['identity']['user_email'] ) ) {
					return Pcov_Admission::pcov_error( 'pcov_account_identity_unavailable', 409 );}
				$request = $this->pcov_definitions->pcov_cas_definition(
					array(
						'kind'           => 'account_request',
						'id'             => null,
						'revision'       => null,
						'schema_version' => 1,
						'state'          => 'pending',
						'payload'        => array(
							'form_id'                 => $form['form_id'],
							'form_revision'           => $form['revision'],
							'mode'                    => $config['review_mode'],
							'user_id'                 => null,
							'identity'                => $mapped['identity'],
							'core'                    => $mapped['core'],
							'meta'                    => $mapped['meta'],
							'assets'                  => $mapped['assets'],
							'role'                    => $config['role'],
							'verification_required'   => $config['email_verification'],
							'email_verified'          => false,
							'password_setup_required' => 'pre_account' === $config['review_mode'] || null === $mapped['password'],
							'verification'            => null,
							'operation_id'            => $context['operation_id'],
							'actor_key'               => $actor['key'],
							'created_at'              => time(),
							'combined'                => null,
						),
					),
					null
				);
				if ( is_wp_error( $request ) ) {
					return $request;}
				$checkpoint = $this->pcov_operations->pcov_checkpoint_operation(
					$journal['operation_id'],
					$journal['revision'],
					array(
						'phase'    => 'persisted',
						'resource' => array(
							'kind'     => 'definition',
							'id'       => $request['id'],
							'revision' => $request['revision'],
						),
					)
				);
				if ( is_wp_error( $checkpoint ) ) {
					return Pcov_Admission::pcov_error( 'pcov_account_registration_unresolved', 409 );
				}$journal = $checkpoint;
				if ( $config['combined'] ) {
					if ( null === $this->pcov_combined ) {
						return Pcov_Admission::pcov_error( 'pcov_account_combined_unavailable', 503 );}
					$staged = ( $this->pcov_combined )( 'stage', $request, $patch, $context );
					if ( is_wp_error( $staged ) || ! is_array( $staged ) || ! is_array( $staged['resource'] ?? null ) || 'post' !== ( $staged['resource']['kind'] ?? null ) || ! Pcov_Admission::pcov_id( $staged['resource']['id'] ?? null ) || ! Pcov_Admission::pcov_id( $staged['resource']['revision'] ?? null ) || true !== ( $staged['nonpublic'] ?? null ) ) {
						return is_wp_error( $staged ) ? $staged : Pcov_Admission::pcov_error( 'pcov_account_combined_unresolved', 409 );}
					$request['payload']['combined'] = $staged['resource'];
					$request                        = $this->pcov_definitions->pcov_cas_definition( $request, $request['revision'] );
					if ( is_wp_error( $request ) ) {
						return Pcov_Admission::pcov_error( 'pcov_account_combined_unresolved', 409 );}
				}
				if ( 'pre_account' !== $config['review_mode'] ) {
					$actual_password = null === $mapped['password'] ? wp_generate_password( 32, true, true ) : $mapped['password'];
					$request         = $this->pcov_admission->pcov_materialize( $actor, $request, $actual_password, $context );
					if ( is_wp_error( $request ) ) {
						return $request;}
					if ( 'none' === $config['review_mode'] ) {
						$request['state'] = 'approved';
						$request          = $this->pcov_definitions->pcov_cas_definition( $request, $request['revision'] );
						if ( is_wp_error( $request ) ) {
							return Pcov_Admission::pcov_error( 'pcov_account_registration_unresolved', 409 );}
					}
				}
				$result = Pcov_Admission::pcov_result( $context, 'created', $request );
				if ( $config['combined'] && 'approved' === $request['state'] && ! $request['payload']['verification_required'] ) {
					$accepted = ( $this->pcov_combined )( 'commit', $request, array(), $context );
					if ( is_wp_error( $accepted ) || ! is_array( $accepted ) || ! is_array( $accepted['resource'] ?? null ) ) {
						return Pcov_Admission::pcov_error( 'pcov_account_combined_unresolved', 409 );
					}$result['data']['content_resource'] = $accepted['resource'];
				}
				$done = $this->pcov_operations->pcov_complete_operation( $journal['operation_id'], $journal['revision'], $result );
				if ( is_wp_error( $done ) ) {
					return Pcov_Admission::pcov_error( 'pcov_account_registration_unresolved', 409 );}
				$notice = $this->pcov_admission->pcov_emit( $request, 'approved' === $request['state'] ? 'account.registered' : 'account.requested', $context );
				if ( $request['payload']['verification_required'] ) {
					$verify_notice = $this->pcov_admission->pcov_emit( $request, 'account.verification_requested', $context );
					if ( is_wp_error( $verify_notice ) ) {
						$result['warnings'][] = 'pcov_account_notification_unavailable';}
				}
				if ( is_wp_error( $notice ) ) {
					$result['warnings'][] = 'pcov_account_notification_unavailable';}
				$this->pcov_admission->pcov_setup_password( $request, $context );
				$result['data']['auto_login'] = false;
				if ( $config['auto_login'] && 'approved' === $request['state'] && ! $request['payload']['verification_required'] ) {
					$user = get_userdata( $request['payload']['user_id'] );
					$gate = $user instanceof \WP_User ? $this->pcov_admission->pcov_admit( $user, 'login' ) : Pcov_Admission::pcov_error( 'pcov_account_unavailable', 503 );
					if ( true === $gate && 0 === get_current_user_id() && ! headers_sent() ) {
						$filter = function ( $pcov_native_user ) use ( $user ) {
							if ( 0 !== get_current_user_id() ) {
								return Pcov_Admission::pcov_error( 'pcov_account_session_active', 409 );
							}if ( ! $pcov_native_user instanceof \WP_User || (int) $pcov_native_user->ID !== (int) $user->ID ) {
								return Pcov_Admission::pcov_error( 'pcov_account_unavailable', 403 );
							}$allowed = $this->pcov_admission->pcov_admit( $pcov_native_user, 'login' );
							return true === $allowed ? $pcov_native_user : $allowed;
						};
						add_filter( 'authenticate', $filter, PHP_INT_MAX, 1 );
						try {
							$signed = wp_signon(
								array(
									'user_login'    => $user->user_login,
									'user_password' => $actual_password,
									'remember'      => false,
								),
								is_ssl()
							);
						} finally {
							remove_filter( 'authenticate', $filter, PHP_INT_MAX );}
						if ( $signed instanceof \WP_User && (int) $signed->ID === (int) $user->ID && 0 === get_current_user_id() ) {
							wp_set_current_user( (int) $user->ID );
							$result['data']['auto_login'] = true;}
					}
				}
				$result['data']['redirect_url'] = $config['redirect_url'];
				return $result;
			}
		);
	}

	/**
	 * Compiles the finite server-owned registration options.
	 *
	 * @since 0.1.0
	 * @param array $form Current saved form.
	 * @return array|\WP_Error Current bounded configuration.
	 */
	private function pcov_configuration( array $form ): array|\WP_Error {
		$c = $form['workflow']['registration'] ?? array();
		if ( ! is_array( $c ) || array_diff( array_keys( $c ), array( 'role', 'allowed_roles', 'review_mode', 'email_verification', 'auto_login', 'redirect_url', 'disallowed_usernames', 'combined' ) ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_configuration_invalid', 503 );}
		$c = array_merge(
			array(
				'role'                 => 'subscriber',
				'allowed_roles'        => array( 'subscriber' ),
				'review_mode'          => 'none',
				'email_verification'   => false,
				'auto_login'           => false,
				'redirect_url'         => null,
				'disallowed_usernames' => array(),
				'combined'             => false,
			),
			$c
		);
		if ( ! is_string( $c['role'] ) || ! is_array( $c['allowed_roles'] ) || ! array_is_list( $c['allowed_roles'] ) || ! in_array( $c['role'], $c['allowed_roles'], true ) || ! in_array( $c['review_mode'], array( 'none', 'pre_account', 'account' ), true ) || ! is_bool( $c['email_verification'] ) || ! is_bool( $c['auto_login'] ) || ! is_bool( $c['combined'] ) || ! is_array( $c['disallowed_usernames'] ) || ! array_is_list( $c['disallowed_usernames'] ) || count( $c['disallowed_usernames'] ) > 100 ) {
			return Pcov_Admission::pcov_error( 'pcov_account_configuration_invalid', 503 );}
		foreach ( $c['disallowed_usernames'] as &$v ) {
			if ( ! is_string( $v ) || strlen( $v ) > 60 ) {
				return Pcov_Admission::pcov_error( 'pcov_account_configuration_invalid', 503 );
			}$v = strtolower( $v );
		}unset( $v );
		if ( null !== $c['redirect_url'] && ( ! is_string( $c['redirect_url'] ) || ! Pcov_Passwords::pcov_local_url( $c['redirect_url'] ) ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_configuration_invalid', 503 );}
		return $c;
	}

	/**
	 * Maps eligible compiled user bindings without copying hidden privilege claims.
	 *
	 * @since 0.1.0
	 * @param array $form Current saved compiled form.
	 * @param array $patch Internal validated values.
	 * @return array|\WP_Error Native data and ephemeral password.
	 */
	private function pcov_fields( array $form, array $patch ): array|\WP_Error {
		$core     = array();
		$meta     = array();
		$assets   = array();
		$password = null;
		$seen     = array();
		foreach ( $form['schema']['fields'] as $field ) {
			$id = $field['id'];
			if ( ! in_array( $id, $patch['present_fields'], true ) || ! array_key_exists( $id, $patch['values'] ) ) {
				continue;
			}$value = $patch['values'][ $id ];
			$kind   = $field['binding']['kind'];
			$key    = $field['binding']['key'];
			if ( 'none' === $kind ) {
				continue;}
			if ( isset( $seen[ $kind . ':' . $key ] ) ) {
				return Pcov_Admission::pcov_error( 'pcov_account_binding_invalid', 422 );
			}$seen[ $kind . ':' . $key ] = true;
			if ( 'user_core' === $kind ) {
				if ( ! in_array( $key, array( 'user_login', 'user_email', 'user_url', 'display_name', 'first_name', 'last_name', 'nickname', 'description', 'user_pass' ), true ) || ! is_string( $value ) || strlen( $value ) > ( 'user_pass' === $key ? 4096 : 10000 ) || str_contains( $value, "\0" ) ) {
						return Pcov_Admission::pcov_error( 'pcov_account_fields_invalid', 422 );}
				if ( 'user_pass' === $key ) {
					if ( 'password' !== $field['type'] || '' === $value ) {
						return Pcov_Admission::pcov_error( 'pcov_account_password_invalid', 422 );
					}$password = $value;
				} else {
					$core[ $key ] = 'description' === $key ? wp_kses_post( $value ) : ( 'user_url' === $key ? esc_url_raw( $value ) : sanitize_text_field( $value ) );}
			} elseif ( 'user_meta' === $kind ) {
				if ( in_array( $field['type'], array( 'file', 'image', 'media', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'audio', 'video' ), true ) ) {
					if ( ! is_string( $key ) || ! preg_match( '/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/D', $key ) || str_starts_with( $key, 'pcov_' ) || preg_match( '/(?:capabilities|user_level|session_tokens|activation_key|reset_key)/i', $key ) || ! is_array( $value ) || strlen( wp_json_encode( $value ) ) > 65536 ) {
						return Pcov_Admission::pcov_error( 'pcov_account_asset_invalid', 422 );}
					$items = 'signature' === $field['type'] ? array( $value ) : $value;
					if ( ! array_is_list( $items ) || count( $items ) > 100 ) {
						return Pcov_Admission::pcov_error( 'pcov_account_asset_invalid', 422 );}
					foreach ( $items as $item ) {
						$ref = $item['asset_ref'] ?? null;
						if ( ! is_array( $item ) || array_diff( array_keys( $item ), array( 'asset_ref', 'metadata', 'presentation', 'featured' ) ) || ! is_array( $ref ) || array_diff( array_keys( $ref ), array( 'kind', 'id', 'revision' ) ) || ! in_array( $ref['kind'] ?? null, array( 'attachment', 'private_asset' ), true ) || ! Pcov_Admission::pcov_id( $ref['id'] ?? null ) || ! array_key_exists( 'revision', $ref ) || ( null !== $ref['revision'] && ! Pcov_Admission::pcov_id( $ref['revision'] ) ) ) {
							return Pcov_Admission::pcov_error( 'pcov_account_asset_invalid', 422 );}
					}
					if ( $items ) {
						$assets[] = array(
							'field_id' => $id,
							'key'      => $key,
							'value'    => $value,
						);
					}continue;
				}
				if ( ! is_string( $key ) || ! preg_match( '/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/D', $key ) || str_starts_with( $key, 'pcov_' ) || preg_match( '/(?:capabilities|user_level|session_tokens|activation_key|reset_key)/i', $key ) || in_array( $field['type'], array( 'password', 'captcha', 'math_captcha', 'file', 'image', 'media', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'audio', 'video', 'map' ), true ) || ! is_string( wp_json_encode( $value ) ) || strlen( wp_json_encode( $value ) ) > 16384 ) {
						return Pcov_Admission::pcov_error( 'pcov_account_meta_forbidden', 422 );
				}$meta[ $key ] = $value;
			} else {
				return Pcov_Admission::pcov_error( 'pcov_account_binding_invalid', 422 );}
		}
		if ( ! is_string( $core['user_login'] ?? null ) || '' === $core['user_login'] || strlen( $core['user_login'] ) > 60 || ! validate_username( $core['user_login'] ) || sanitize_user( $core['user_login'], true ) !== $core['user_login'] || ! is_email( $core['user_email'] ?? '' ) || strlen( $core['user_email'] ) > 100 ) {
			return Pcov_Admission::pcov_error( 'pcov_account_identity_invalid', 422 );}
		$identity = array(
			'user_login' => $core['user_login'],
			'user_email' => $core['user_email'],
		);
		unset( $core['user_login'], $core['user_email'] );
		return array(
			'identity' => $identity,
			'core'     => $core,
			'meta'     => $meta,
			'assets'   => $assets,
			'password' => $password,
		);
	}
}
