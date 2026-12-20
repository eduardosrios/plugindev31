<?php
/**
 * Current role-specific self-profile and finite delegated profile persistence.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Reuses current saved form validation and preserves omitted user fields.
 *
 * @since 0.1.0
 */
final class Pcov_Profile {
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var Pcov_FormService Current saved form service.
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var Pcov_DefinitionRepository Shared settings and logical revisions.
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var Pcov_OperationRepository Durable nonsecret command receipts.
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var Pcov_Policy Current actor, object and field policy.
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var Pcov_ActorResolver Current native account actor resolver.
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var Pcov_Passwords Separate native password action service.
	 */
	private Pcov_Passwords $pcov_passwords;
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var \Closure Actual nonce, ticket and selected entry-gate check.
	 */
	private \Closure $pcov_guard;
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var \Closure Required actual exclusive native user action.
	 */
	private \Closure $pcov_lock;
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var \Closure|null Current actual C11 account form renderer.
	 */
	private ?\Closure $pcov_renderer;
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var \Closure|null Fixed C19 user-target read, prepare and apply adapter.
	 */
	private ?\Closure $pcov_assets;
	/**
	 * Current finite dependency or authorized view value.
	 *
	 * @var \Closure|null Fixed selected local-binding read, prepare and apply adapter.
	 */
	private ?\Closure $pcov_binding;
	/**
	 * Fixed root-owned native backend validator.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_backend_validator;
	/**
	 * Binds the fixed profile dependencies; registers no hooks or routes.
	 *
	 * @since 0.1.0
	 * @param Pcov_FormService          $forms Current saved form service.
	 * @param Pcov_DefinitionRepository $definitions Shared current configuration/revisions.
	 * @param Pcov_OperationRepository  $operations Shared durable command journal.
	 * @param Pcov_Policy               $policy Current object and field policy.
	 * @param Pcov_ActorResolver        $actors Current native account resolver.
	 * @param Pcov_Passwords            $passwords Separate actual password actions.
	 * @param callable                  $entry_guard Callable(actor,operation,context):true|WP_Error; idempotent recheck of actual entry gates.
	 * @param callable                  $with_user_lock Callable(userID,action):result|WP_Error; executes once under an actual exclusive lock.
	 * @param callable|null             $field_renderer Callable(actor,form,target,options):string|WP_Error; actual C11 user-target renderer.
	 * @param callable|null             $asset_adapter Callable(action,actor,form,target,data,context):array|true|WP_Error for user-target assets.
	 * @param callable|null             $binding_adapter Callable(action,actor,form,target,data,context):array|true|WP_Error for finite current local bindings.
	 * @param callable|null             $backend_validator Callable(actor,form,target,input,context):ValidatedPatch|WP_Error; actual native nonce/authority and trusted backend applicability.
	 */
	public function __construct( Pcov_FormService $forms, Pcov_DefinitionRepository $definitions, Pcov_OperationRepository $operations, Pcov_Policy $policy, Pcov_ActorResolver $actors, Pcov_Passwords $passwords, callable $entry_guard, callable $with_user_lock, ?callable $field_renderer = null, ?callable $asset_adapter = null, ?callable $binding_adapter = null, ?callable $backend_validator = null ) {
		$this->pcov_forms             = $forms;
		$this->pcov_definitions       = $definitions;
		$this->pcov_operations        = $operations;
		$this->pcov_policy            = $policy;
		$this->pcov_actors            = $actors;
		$this->pcov_passwords         = $passwords;
		$this->pcov_guard             = \Closure::fromCallable( $entry_guard );
		$this->pcov_lock              = \Closure::fromCallable( $with_user_lock );
		$this->pcov_renderer          = null === $field_renderer ? null : \Closure::fromCallable( $field_renderer );
		$this->pcov_assets            = null === $asset_adapter ? null : \Closure::fromCallable( $asset_adapter );
		$this->pcov_binding           = null === $binding_adapter ? null : \Closure::fromCallable( $binding_adapter );
		$this->pcov_backend_validator = null === $backend_validator ? null : \Closure::fromCallable( $backend_validator );
	}
	/**
	 * Returns only the current member's authorized prefilled profile DTO.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-issued account actor.
	 * @param array $target Exact native user and logical revision.
	 * @param array $context Current trusted read context.
	 * @return array|\WP_Error Private permitted profile DTO.
	 */
	public function pcov_profile( array $actor, array $target, array $context ): array|\WP_Error {
		return $this->pcov_read( $actor, $target, $context, false );}
	/**
	 * Reads a delegate's currently eligible target without public enumeration.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-issued account actor.
	 * @param array $target Exact user target and current revision.
	 * @param array $context Current trusted read context.
	 * @return array|\WP_Error Current delegated edit model.
	 */
	public function pcov_delegated_profile( array $actor, array $target, array $context ): array|\WP_Error {
		return $this->pcov_read( $actor, $target, $context, true );}
	/**
	 * Returns explicitly permitted fields for a private scoped CSV export.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native account manager.
	 * @param array $target Exact eligible user target.
	 * @param array $context Current trusted export facts.
	 * @return array|\WP_Error Current field-scoped profile DTO.
	 */
	public function pcov_export_profile( array $actor, array $target, array $context ): array|\WP_Error {
		return $this->pcov_read( $actor, $target, $context, true, 'pcov_user_export' );
	}
	/**
	 * Exposes only configured permitted backend-profile custom field prefill.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native actor.
	 * @param array $target Actual native profile target/revision.
	 * @param array $context Trusted backend read context.
	 * @return array|\WP_Error Current role-mapped backend field DTO.
	 */
	public function pcov_backend_profile( array $actor, array $target, array $context ): array|\WP_Error {
		if ( ! user_can( $actor['user_id'] ?? 0, 'edit_user', $target['id'] ?? 0 ) ) {
			return self::pcov_error();
		}return $this->pcov_read( $actor, $target, $context, ( $actor['user_id'] ?? null ) !== ( $target['id'] ?? null ), '', true );
	}

	/**
	 * Selects the current saved role-specific form without a posted schema.
	 *
	 * @since 0.1.0
	 * @param array $roles Actual native roles or a server-authorized creation role.
	 * @return array|\WP_Error Current enabled saved user form.
	 */
	public function pcov_form_for_roles( array $roles ): array|\WP_Error {
		$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}$values = $settings['values'] ?? array();
		$mapping = $values['profile_role_forms'] ?? array();
		if ( ! is_array( $mapping ) ) {
			return self::pcov_error( 'pcov_profile_configuration', 503 );
		}$id = $values['profile_form_id'] ?? null;
		foreach ( $roles as $role ) {
			if ( array_key_exists( $role, $mapping ) ) {
				$id = $mapping[ $role ];
					break;
			}
		}if ( ! is_int( $id ) || $id < 1 ) {
			return self::pcov_error( 'pcov_profile_form_unavailable', 503 );
		}$form = $this->pcov_forms->pcov_load( $id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}return 'enabled' === ( $form['status'] ?? null ) && 'user' === ( $form['target']['kind'] ?? null ) && 'user' === ( $form['target']['type'] ?? null ) ? $form : self::pcov_error( 'pcov_profile_form_unavailable', 503 );
	}
	/**
	 * Checks current native actor identity and exact object authority.
	 *
	 * @since 0.1.0
	 * @param array      $actor Current server-issued actor.
	 * @param string     $operation Fixed profile/user operation.
	 * @param array      $target Exact server-resolved user target.
	 * @param array      $context Trusted current context.
	 * @param array|null $form Current saved form when collecting fields.
	 * @param bool       $command Whether actual entry gates are required.
	 * @return array|\WP_Error Current policy decision.
	 */
	public function pcov_authorize( array $actor, string $operation, array $target, array $context, ?array $form = null, bool $command = false ): array|\WP_Error {
		$current = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $current ) ) {
			return $current;
		}if ( 'user' !== ( $actor['kind'] ?? null ) || ( $current['key'] ?? null ) !== ( $actor['key'] ?? null ) || ( $current['user_id'] ?? null ) !== ( $actor['user_id'] ?? null ) || ! is_int( $actor['user_id'] ?? null ) || get_current_user_id() !== $actor['user_id'] ) {
			return self::pcov_error();
		}if ( ! in_array( $operation, array( 'pcov_profile_read', 'pcov_profile_edit', 'pcov_user_list', 'pcov_user_create', 'pcov_user_edit', 'pcov_user_export' ), true ) || 'user' !== ( $target['kind'] ?? null ) || 'user' !== ( $target['type'] ?? null ) ) {
			return self::pcov_error();
		}if ( $command ) {
			if ( ( $context['expected_revision'] ?? null ) !== ( $target['revision'] ?? null ) || ( $context['operation'] ?? null ) !== $operation || ! is_string( $context['operation_id'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $context['operation_id'] ) ) {
				return self::pcov_error();
			}$guard = ( $this->pcov_guard )( $actor, $operation, $context );
			if ( true !== $guard ) {
				return is_wp_error( $guard ) ? $guard : self::pcov_error();}
		}
		if ( null !== $form ) {
			if ( $command && ( ( $context['form_id'] ?? null ) !== $form['form_id'] || ( $context['form_revision'] ?? null ) !== $form['revision'] ) ) {
				return self::pcov_error( 'pcov_profile_conflict', 409 );
			}
			$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
			if ( is_wp_error( $compiled ) ) {
				return $compiled;
			}$context['form']     = $form;
			$context['field_ids'] = array_keys( $compiled['fields'] );}
		$decision = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}return ( $decision['actor_key'] ?? null ) === $actor['key'] && ( $decision['operation'] ?? null ) === $operation && ( $decision['target'] ?? null ) === $target && is_array( $decision['allowed_fields'] ?? null ) && ( null === $form || ( $decision['form_revision'] ?? null ) === $form['revision'] ) ? $decision : self::pcov_error();
	}
	/**
	 * Enforces current explicit role/capability ceiling and protected identities.
	 *
	 * @since 0.1.0
	 * @param array         $actor Current native actor.
	 * @param \WP_User|null $user Actual target, null only for creation.
	 * @param string|null   $assigned_role Explicit server-authorized requested role.
	 * @return array|\WP_Error Current access values and eligible roles.
	 */
	public function pcov_delegation( array $actor, ?\WP_User $user, ?string $assigned_role = null ): array|\WP_Error {
		$record = $this->pcov_definitions->pcov_get_settings( 'access' );
		if ( is_wp_error( $record ) ) {
			return $record;
		}$config = $record['values'] ?? array();
		$limits  = $config['delegation'] ?? null;
		if ( ! is_array( $limits ) || ! is_array( $limits['assignable_roles'] ?? null ) || ! is_array( $limits['grantable_capabilities'] ?? null ) ) {
			return self::pcov_error( 'pcov_user_delegation_unconfigured', 503 );
		}$eligible = array();
		foreach ( $limits['assignable_roles'] as $role_key ) {
			$role = is_string( $role_key ) ? get_role( $role_key ) : null;
			if ( ! $role || in_array( $role_key, array_merge( array( 'administrator' ), $limits['protected_roles'] ?? array() ), true ) ) {
				continue;
			}$allowed = true;
			foreach ( $role->capabilities as $cap => $grant ) {
				if ( (bool) $grant && ( ! in_array( $cap, $limits['grantable_capabilities'], true ) || in_array( $cap, Pcov_AccessSettings::pcov_reserved_capabilities(), true ) || ! user_can( $actor['user_id'], $cap ) ) ) {
						$allowed = false;
						break;
				}
			}if ( $allowed ) {
				$eligible[] = $role_key;}
		}
		if ( null !== $assigned_role && ! in_array( $assigned_role, $eligible, true ) ) {
			return self::pcov_error();
		}if ( null !== $user ) {
			if ( (int) $user->ID === $actor['user_id'] || in_array( (int) $user->ID, array_merge( $config['owner_user_ids'] ?? array(), $limits['protected_user_ids'] ?? array() ), true ) || array() === $user->roles || array_diff( $user->roles, $eligible ) ) {
				return self::pcov_error();
			}foreach ( $user->allcaps as $cap => $grant ) {
				if ( (bool) $grant && ! in_array( $cap, $user->roles, true ) && ( ! user_can( $actor['user_id'], $cap ) || ! in_array( $cap, $limits['grantable_capabilities'], true ) || in_array( $cap, Pcov_AccessSettings::pcov_reserved_capabilities(), true ) ) ) {
						return self::pcov_error();}
			}
		}
		return array(
			'values'   => $config,
			'revision' => $record['revision'],
			'roles'    => $eligible,
		);
	}
	/**
	 * Applies a self-profile patch; passwords remain a separate native C15 action.
	 *
	 * @since 0.1.0
	 * @param array $actor Current account actor.
	 * @param array $form Current saved form identity only.
	 * @param array $target Exact native self target/revision.
	 * @param array $patch Internal patch; revalidated rather than trusted.
	 * @param array $context Trusted command context.
	 * @return array|\WP_Error Observed profile result.
	 */
	public function pcov_update_profile( array $actor, array $form, array $target, #[\SensitiveParameter] array $patch, array $context ): array|\WP_Error {
		return $this->pcov_apply( $actor, $form, $target, $patch, $context, false );}
	/**
	 * Applies an explicitly delegated target patch under the same current checks.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native delegate.
	 * @param array $form Current saved form identity.
	 * @param array $target Exact native target/revision.
	 * @param array $patch Internal values and clear fields.
	 * @param array $context Current user-edit command context.
	 * @return array|\WP_Error Observed delegated result.
	 */
	public function pcov_edit_user( array $actor, array $form, array $target, #[\SensitiveParameter] array $patch, array $context ): array|\WP_Error {
		return $this->pcov_apply( $actor, $form, $target, $patch, $context, true );}
	/**
	 * Persists configured backend profile fields only through the actual trusted native validator.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native actor.
	 * @param array $form Current role-mapped saved form identity.
	 * @param array $target Actual native user and logical revision.
	 * @param array $patch Typed native-hook field patch.
	 * @param array $context Root-issued native nonce and command context.
	 * @return array|\WP_Error Observed profile outcome or explicit unavailable dependency.
	 */
	public function pcov_update_backend( array $actor, array $form, array $target, #[\SensitiveParameter] array $patch, array $context ): array|\WP_Error {
		if ( null === $this->pcov_backend_validator || ! user_can( $actor['user_id'] ?? 0, 'edit_user', $target['id'] ?? 0 ) ) {
			return self::pcov_error( 'pcov_profile_backend_unavailable', 503 );
		}
		return $this->pcov_apply( $actor, $form, $target, $patch, $context, ( $actor['user_id'] ?? null ) !== ( $target['id'] ?? null ), true );
	}

	/**
	 * Delegates current-password change to actual C15 instead of a metadata writer.
	 *
	 * @since 0.1.0
	 * @param array $actor Current account actor.
	 * @param array $input Ephemeral current/new/confirm password only.
	 * @param array $context Actual separately issued password-change context.
	 * @return array|\WP_Error Native C15 outcome.
	 */
	public function pcov_change_password( array $actor, #[\SensitiveParameter] array $input, array $context ): array|\WP_Error {
		return $this->pcov_passwords->pcov_change_password( $actor, $input, $context );}
	/**
	 * Renders authorized profile context and the actual reusable C11 account form.
	 *
	 * @since 0.1.0
	 * @param array $actor Current account actor.
	 * @param array $target Exact native user target/revision.
	 * @param array $context Current read context.
	 * @param array $view Trusted local rendering options.
	 * @return string|\WP_Error Actual rendered profile or dependency refusal.
	 */
	public function pcov_render( array $actor, array $target, array $context, array $view = array() ): string|\WP_Error {
		$delegated = true === ( $view['delegated'] ?? false );
		$model     = $this->pcov_read( $actor, $target, $context, $delegated );
		if ( is_wp_error( $model ) ) {
			return $model;
		}if ( null === $this->pcov_renderer ) {
			return self::pcov_error( 'pcov_profile_renderer_unavailable', 503 );
		}if ( isset( $view['password_url'] ) && ( ! is_string( $view['password_url'] ) || ! Pcov_Passwords::pcov_local_url( $view['password_url'] ) ) ) {
			return self::pcov_error( 'pcov_profile_configuration', 503 );
		}$options = array(
			'post_id'       => $target['id'],
			'placement_key' => 'pcov_profile_' . $target['id'] . '_' . $model['form_id'],
			'preview_only'  => true === ( $view['preview_only'] ?? false ),
		);
		$form     = $this->pcov_forms->pcov_load( $model['form_id'], $model['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}$body = ( $this->pcov_renderer )( $actor, $form, $target, $options );
		if ( is_wp_error( $body ) ) {
			return $body;
		}if ( ! is_string( $body ) || '' === trim( $body ) ) {
			return self::pcov_error( 'pcov_profile_renderer_unavailable', 503 );
		}$view['role_options'] = array();
		if ( $delegated && ! $options['preview_only'] && isset( $view['role_endpoint'], $view['role_ticket'] ) ) {
			if ( ! is_string( $view['role_endpoint'] ) || ! Pcov_Passwords::pcov_local_url( $view['role_endpoint'] ) || ! is_string( $view['role_ticket'] ) || ! preg_match( '/^[A-Za-z0-9_.:-]{16,256}$/D', $view['role_ticket'] ) || ! user_can( $actor['user_id'], 'promote_user', $target['id'] ) ) {
				return self::pcov_error();
			}$limits = $this->pcov_delegation( $actor, get_userdata( $target['id'] ) );
			if ( is_wp_error( $limits ) ) {
				return $limits;
			}$view['role_options'] = $limits['roles'];
		}$pcov_profile_model = $model;
		$pcov_profile_view   = $view;
		ob_start();
		require dirname( __DIR__, 2 ) . '/public/accounts/profile.php';
		$head = ob_get_clean();
		return ( is_string( $head ) ? $head : '' ) . $body;
	}
	/**
	 * Reloads the permitted target, mapped form and applicable prefill fields.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current native actor.
	 * @param array  $target Exact user target/revision.
	 * @param array  $context Trusted current read facts.
	 * @param bool   $delegated Whether target must satisfy the delegation ceiling.
	 * @param string $read_operation Explicit fixed read/export operation.
	 * @param bool   $backend Whether current backend visibility is selected.
	 * @return array|\WP_Error Current profile DTO.
	 */
	private function pcov_read( array $actor, array $target, array $context, bool $delegated, string $read_operation = '', bool $backend = false ): array|\WP_Error {
		$operation = '' === $read_operation ? ( $delegated ? 'pcov_user_edit' : 'pcov_profile_read' ) : $read_operation;
		$initial   = $this->pcov_authorize( $actor, $operation, $target, $context );
		if ( is_wp_error( $initial ) ) {
			return $initial;
		}if ( ! is_int( $target['id'] ?? null ) || $target['id'] < 1 || ( ! $delegated && $target['id'] !== $actor['user_id'] ) ) {
			return self::pcov_error();
		}$user = get_userdata( $target['id'] );
		if ( ! $user instanceof \WP_User ) {
			return self::pcov_error( 'pcov_user_missing', 404 );
		}if ( $delegated ) {
			$limits = $this->pcov_delegation( $actor, $user );
			if ( is_wp_error( $limits ) || ( 'pcov_user_export' === $operation ? ! user_can( $actor['user_id'], 'list_users' ) : ! user_can( $actor['user_id'], 'edit_user', (int) $user->ID ) ) ) {
				return is_wp_error( $limits ) ? $limits : self::pcov_error();
			}
		}$revision = $this->pcov_definitions->pcov_object_revision( 'user', (int) $user->ID );
		if ( is_wp_error( $revision ) ) {
			return $revision;
		}if ( ( $target['revision'] ?? null ) !== $revision ) {
			return self::pcov_error( 'pcov_profile_conflict', 409 );
		}$form = $this->pcov_form_for_roles( $user->roles );
		if ( is_wp_error( $form ) ) {
			return $form;
		}$decision = $this->pcov_authorize( $actor, $operation, $target, $context, $form );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}$values    = array();
		$fields     = array();
		$available  = array();
		$collection = $backend ? 'backend_profile' : Pcov_Applicability::pcov_context( $actor, $target );
		foreach ( $compiled['order'] as $id ) {
			if ( ! in_array( $id, $compiled['roots'], true ) || ! in_array( $id, $decision['allowed_fields'], true ) ) {
				continue;
			}$field = $compiled['fields'][ $id ];
			if ( Pcov_FieldTypes::pcov_secret( $field ) || ! Pcov_Applicability::pcov_visible( $field, $actor, $collection ) ) {
				continue;
			}$applies = true;
			foreach ( array_merge( $compiled['ancestors'][ $id ] ?? array(), array( $field['condition'] ) ) as $condition ) {
				if ( ! Pcov_Applicability::pcov_evaluate( $condition, $values, $available, $compiled['fields'] ) ) {
					$applies = false;
					break;
				}
			}if ( ! $applies ) {
				continue;
			}$read = $this->pcov_read_field( $actor, $form, $target, $field, $user, $context );
			if ( is_wp_error( $read ) ) {
				return $read;
			}$fields[]        = $id;
			$available[ $id ] = true;
			if ( $read['exists'] ) {
				$values[ $id ] = $read['value'];}
		}
		return array(
			'id'            => (int) $user->ID,
			'revision'      => $revision,
			'form_id'       => $form['form_id'],
			'form_revision' => $form['revision'],
			'display_name'  => sanitize_text_field( $user->display_name ),
			'field_ids'     => $fields,
			'values'        => $values,
			'roles'         => array_values( $user->roles ),
		);
	}
	/**
	 * Reads one exact eligible current binding without exposing account internals.
	 *
	 * @since 0.1.0
	 * @param array    $actor Current actor.
	 * @param array    $form Current saved form.
	 * @param array    $target Actual native target.
	 * @param array    $field Exact current schema field.
	 * @param \WP_User $user Actual native user.
	 * @param array    $context Trusted current facts.
	 * @return array|\WP_Error Exists/value or an unavailable required adapter.
	 */
	private function pcov_read_field( array $actor, array $form, array $target, array $field, \WP_User $user, array $context ): array|\WP_Error {
		$kind = $field['binding']['kind'];
		$key  = $field['binding']['key'];
		if ( in_array( $field['type'], array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature' ), true ) || ( 'user_meta' === $kind && in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) && true === ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) ) || 'adapter' === $kind ) {
			$adapter = 'adapter' === $kind ? $this->pcov_binding : $this->pcov_assets;
			if ( null === $adapter ) {
				return self::pcov_error( 'pcov_profile_adapter_unavailable', 503 );
			}$result = $adapter( 'read', $actor, $form, $target, array( 'field' => $field ), $context );
			return is_wp_error( $result ) ? $result : ( is_array( $result ) && is_bool( $result['exists'] ?? null ) && ( ! $result['exists'] || array_key_exists( 'value', $result ) ) ? $result : self::pcov_error( 'pcov_profile_adapter_unavailable', 503 ) );}
		if ( 'user_core' === $kind && in_array( $key, array( 'user_login', 'user_email', 'user_url', 'display_name', 'first_name', 'last_name', 'nickname', 'description' ), true ) ) {
			return array(
				'exists' => true,
				'value'  => 'description' === $key ? wp_kses_post( (string) $user->$key ) : (string) $user->$key,
			);
		}if ( 'user_meta' === $kind && self::pcov_meta_key( $key ) ) {
			$exists = metadata_exists( 'user', (int) $user->ID, $key );
			$value  = $exists ? get_user_meta( (int) $user->ID, $key, true ) : null;
			if ( 'checkbox' === $field['type'] || 'terms' === $field['type'] ) {
				$value = in_array( $value, array( true, 1, '1' ), true );
			}return array(
				'exists' => $exists,
				'value'  => $value,
			);
		}if ( 'none' === $kind ) {
			return array( 'exists' => false );
		}return self::pcov_error( 'pcov_profile_binding_forbidden', 403 );
	}
	/**
	 * Maps a revalidated patch to finite nonsecret native/binding actions.
	 *
	 * @since 0.1.0
	 * @param array $form Current saved form.
	 * @param array $patch Fresh internal ValidatedPatch.
	 * @param bool  $create Whether native username is permitted for creation.
	 * @return array|\WP_Error Finite write plan, never a public DTO.
	 */
	public function pcov_plan( array $form, #[\SensitiveParameter] array $patch, bool $create = false ): array|\WP_Error {
		if ( ! is_array( $patch['values'] ?? null ) || ! is_array( $patch['clear_fields'] ?? null ) || ! is_array( $patch['present_fields'] ?? null ) ) {
			return self::pcov_error( 'pcov_profile_input', 400 );
		}$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}$plan = array(
			'core'      => array(),
			'meta'      => array(),
			'assets'    => array(),
			'bindings'  => array(),
			'field_ids' => array(),
		);
		$seen  = array();
		foreach ( $patch['present_fields'] as $id ) {
			if ( ! is_string( $id ) || ! isset( $compiled['fields'][ $id ] ) || ! in_array( $id, $compiled['roots'], true ) || ( ! array_key_exists( $id, $patch['values'] ) && ! in_array( $id, $patch['clear_fields'], true ) ) ) {
				return self::pcov_error( 'pcov_profile_input', 400 );
			}$field  = $compiled['fields'][ $id ];
			$binding = $field['binding'];
			$kind    = $binding['kind'];
			$key     = $binding['key'];
			if ( 'none' === $kind ) {
				continue;
			}if ( Pcov_FieldTypes::pcov_secret( $field ) ) {
				return self::pcov_error( 'pcov_profile_password_separate', 422 );
			}$clear = in_array( $id, $patch['clear_fields'], true );
			$value  = $clear ? '' : $patch['values'][ $id ];
			$slot   = $kind . ':' . $key;
			if ( isset( $seen[ $slot ] ) ) {
				return self::pcov_error( 'pcov_profile_binding_forbidden', 422 );
			}$seen[ $slot ]      = true;
			$plan['field_ids'][] = $id;
			$entry               = array(
				'field' => $field,
				'clear' => $clear,
				'value' => $value,
			);
			if ( in_array( $field['type'], array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature' ), true ) || ( 'user_meta' === $kind && in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) && true === ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) ) ) {
				$plan['assets'][ $id ] = $entry;
				continue;
			}if ( 'adapter' === $kind ) {
				$plan['bindings'][ $id ] = $entry;
				continue;
			}if ( 'user_core' === $kind ) {
				$allowed = array( 'user_email', 'user_url', 'display_name', 'first_name', 'last_name', 'nickname', 'description' );
				if ( $create ) {
						$allowed[] = 'user_login';
				}if ( ! in_array( $key, $allowed, true ) || ! is_string( $value ) || strlen( $value ) > 10000 || str_contains( $value, "\0" ) ) {
					return self::pcov_error( 'pcov_profile_binding_forbidden', 422 );
				}if ( 'user_email' === $key && ( ! is_email( $value ) || strlen( $value ) > 100 ) ) {
					return self::pcov_error( 'pcov_profile_input', 422 );
				}if ( 'user_login' === $key && ( ! validate_username( $value ) || sanitize_user( $value, true ) !== $value || strlen( $value ) > 60 || '' === $value ) ) {
					return self::pcov_error( 'pcov_profile_input', 422 );
				}$plan['core'][ $key ] = 'description' === $key ? wp_kses_post( $value ) : ( 'user_url' === $key ? esc_url_raw( $value ) : sanitize_text_field( $value ) );
			} elseif ( 'user_meta' === $kind && self::pcov_meta_key( $key ) ) {
				$json = wp_json_encode( $value );
				if ( false === $json || strlen( $json ) > 1048576 ) {
						return self::pcov_error( 'pcov_profile_input', 422 );
				}$plan['meta'][ $key ] = array(
					'clear' => $clear,
					'value' => $value,
				);
			} else {
				return self::pcov_error( 'pcov_profile_binding_forbidden', 422 );}
		}
		return $plan;
	}
	/**
	 * Builds a bound fingerprint only from declared nonsecret input.
	 *
	 * @since 0.1.0
	 * @param array $form Current saved form.
	 * @param array $patch Submitted internal values and explicit clears.
	 * @param array $context Trusted role assignment context.
	 * @return array|\WP_Error Nonsecret intent facts.
	 */
	private function pcov_intent( array $form, #[\SensitiveParameter] array $patch, array $context ): array|\WP_Error {
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}$values = $patch['values'] ?? array();
		$clears  = $patch['clear_fields'] ?? array();
		if ( ! is_array( $values ) || ! is_array( $clears ) || ! array_is_list( $clears ) ) {
			return self::pcov_error( 'pcov_profile_input', 400 );
		}$safe = array();
		foreach ( array_unique( array_merge( array_keys( $values ), $clears ) ) as $id ) {
			if ( ! is_string( $id ) || ! isset( $compiled['fields'][ $id ] ) || ! in_array( $id, $compiled['roots'], true ) ) {
				return self::pcov_error( 'pcov_profile_input', 400 );
			}$field = $compiled['fields'][ $id ];
			if ( Pcov_FieldTypes::pcov_secret( $field ) ) {
				if ( 'password' === $field['type'] && '' !== ( $values[ $id ] ?? '' ) ) {
						return self::pcov_error( 'pcov_profile_password_separate', 422 );
				}continue;
			}$safe[ $id ] = array(
				'set'   => array_key_exists( $id, $values ),
				'value' => $values[ $id ] ?? null,
				'clear' => in_array( $id, $clears, true ),
			);
		}ksort( $safe );
		return array(
			'form_id'       => $form['form_id'],
			'form_revision' => $form['revision'],
			'assigned_role' => $context['assigned_role'] ?? null,
			'intent_digest' => hash( 'sha256', (string) wp_json_encode( $safe ) ),
		);
	}

	/**
	 * Writes only a freshly validated current mapped form under the real user lock.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Saved form identity.
	 * @param array $target Exact native target/revision.
	 * @param array $patch Internal input; authority is revalidated.
	 * @param array $context Current issued operation.
	 * @param bool  $delegated Whether native delegation is required.
	 * @param bool  $backend Whether root-owned backend validation is required.
	 * @return array|\WP_Error Actual observed effect or unresolved refusal.
	 */
	private function pcov_apply( array $actor, array $form, array $target, #[\SensitiveParameter] array $patch, array $context, bool $delegated, bool $backend = false ): array|\WP_Error {
		$operation = $delegated ? 'pcov_user_edit' : 'pcov_profile_edit';
		$current   = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( 'user' !== ( $actor['kind'] ?? null ) || ( $current['key'] ?? null ) !== ( $actor['key'] ?? null ) ||
			( $current['user_id'] ?? null ) !== ( $actor['user_id'] ?? null ) || ! is_int( $actor['user_id'] ?? null ) ||
			get_current_user_id() !== $actor['user_id'] || 'user' !== ( $target['kind'] ?? null ) || 'user' !== ( $target['type'] ?? null ) ||
			( $context['target_id'] ?? null ) !== ( $target['id'] ?? null ) || ( $context['operation'] ?? null ) !== $operation ||
			( $context['expected_revision'] ?? null ) !== ( $target['revision'] ?? null ) ||
			( $context['form_id'] ?? null ) !== ( $form['form_id'] ?? null ) ||
			( $context['form_revision'] ?? null ) !== ( $form['revision'] ?? null ) ||
			! is_string( $context['operation_id'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $context['operation_id'] ) ) {
			return self::pcov_error();
		}
		$guard = ( $this->pcov_guard )( $actor, $operation, $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : self::pcov_error();
		}
		if ( ! is_int( $target['id'] ?? null ) || $target['id'] < 1 ) {
			return self::pcov_error();
		}$invoked = false;
		$result   = ( $this->pcov_lock )(
			$target['id'],
			function () use ( $actor, $form, $target, $patch, $context, $delegated, $operation, $backend, &$invoked ): array|\WP_Error {
				if ( $invoked ) {
					return self::pcov_error( 'pcov_profile_unresolved', 503 );
				}$invoked     = true;
				$current_form = $this->pcov_forms->pcov_load( $form['form_id'] ?? 0, $form['revision'] ?? null );
				if ( is_wp_error( $current_form ) ) {
					return $current_form;
				}$intent = $this->pcov_intent( $current_form, $patch, $context );
				if ( is_wp_error( $intent ) ) {
					return $intent;
				}$existing = $this->pcov_operations->pcov_read_operation( $context['operation_id'] );
				if ( is_wp_error( $existing ) ) {
					return $existing;
				}if ( is_array( $existing ) && 'completed' === ( $existing['state'] ?? null ) ) {
					$actual_user = get_userdata( $target['id'] );
					if ( ! $actual_user instanceof \WP_User || ( ! $delegated && $target['id'] !== $actor['user_id'] ) ) {
						return self::pcov_error();
					}if ( $delegated ) {
						$ceiling = $this->pcov_delegation( $actor, $actual_user, $context['assigned_role'] ?? null );
						if ( is_wp_error( $ceiling ) ) {
							return $ceiling;
						}
					}
					$mapped = $this->pcov_form_for_roles( $actual_user->roles );
					if ( is_wp_error( $mapped ) || $mapped['form_id'] !== $current_form['form_id'] || $mapped['revision'] !== $current_form['revision'] || ( $delegated && ( ! user_can( $actor['user_id'], 'edit_user', $target['id'] ) || ( isset( $context['assigned_role'] ) && ! user_can( $actor['user_id'], 'promote_user', $target['id'] ) ) ) ) ) {
						return self::pcov_error();
					}
					// The original target and immutable intent stay unchanged when binding the completed source.
					$bound = $this->pcov_operations->pcov_claim_operation( $actor, $context, $target, $intent );
					if ( is_wp_error( $bound ) ) {
						return $bound;
					}
					if ( 'completed' !== ( $bound['state'] ?? null ) || ! is_array( $bound['result'] ?? null ) ||
						( $bound['result']['operation_id'] ?? null ) !== $context['operation_id'] ||
						'user' !== ( $bound['result']['resource']['kind'] ?? null ) ||
						( $bound['result']['resource']['id'] ?? null ) !== $target['id'] ) {
						return self::pcov_error( 'pcov_profile_unresolved', 503 );
					}
					$current_revision = $this->pcov_definitions->pcov_object_revision( 'user', $target['id'] );
					if ( is_wp_error( $current_revision ) ) {
						return $current_revision;
					}
					// This distinct authority probe never replaces the original command target or receipt intent.
					$authority_target                       = $target;
					$authority_target['revision']           = $current_revision;
					$authority_context                      = $context;
					$authority_context['expected_revision'] = $current_revision;
					$current_decision                       = $this->pcov_authorize( $actor, $operation, $authority_target, $authority_context, $current_form );
					if ( is_wp_error( $current_decision ) ) {
						return $current_decision;
					}
					$requested_fields = array_unique( array_merge( array_keys( $patch['values'] ?? array() ), $patch['clear_fields'] ?? array() ) );
					if ( array_diff( $requested_fields, $current_decision['allowed_fields'] ) ) {
						return self::pcov_error();
					}
					return $bound['result'];
				}
				$decision = $this->pcov_authorize( $actor, $operation, $target, $context, null, true );
				if ( is_wp_error( $decision ) ) {
					return $decision;
				}
				$read = $this->pcov_read( $actor, $target, $context, $delegated, '', $backend );
				if ( is_wp_error( $read ) ) {
					return $read;
				}if ( ( $form['form_id'] ?? null ) !== $read['form_id'] || ( $form['revision'] ?? null ) !== $read['form_revision'] ) {
					return self::pcov_error( 'pcov_profile_conflict', 409 );
				}$loaded = $this->pcov_forms->pcov_load( $read['form_id'], $read['form_revision'] );
				if ( is_wp_error( $loaded ) ) {
					return $loaded;
				}$decision = $this->pcov_authorize( $actor, $operation, $target, $context, $loaded, true );
				if ( is_wp_error( $decision ) ) {
					return $decision;
				}$input_values = $patch['values'] ?? array();
				foreach ( $loaded['schema']['fields'] as $field ) {
					if ( 'user_core' === ( $field['binding']['kind'] ?? null ) && 'user_login' === ( $field['binding']['key'] ?? null ) && array_key_exists( $field['id'], $input_values ) ) {
						if ( get_userdata( $target['id'] )->user_login !== $input_values[ $field['id'] ] ) {
							return self::pcov_error( 'pcov_profile_binding_forbidden', 422 );
						}unset( $input_values[ $field['id'] ] );
					}
				}
				$input     = array(
					'values'       => $input_values,
					'clear_fields' => $patch['clear_fields'] ?? array(),
				);
				$validated = $backend ? ( null === $this->pcov_backend_validator ? self::pcov_error( 'pcov_profile_backend_unavailable', 503 ) : ( $this->pcov_backend_validator )( $actor, $loaded, $target, $input, $context ) ) : $this->pcov_forms->pcov_validate( $actor, $loaded, $target, $input, 'final' );
				if ( ! is_array( $validated ) && ! is_wp_error( $validated ) ) {
					return self::pcov_error( 'pcov_profile_unresolved', 503 );
				}
				if ( is_wp_error( $validated ) ) {
					return $validated;
				}$plan = $this->pcov_plan( $loaded, $validated );
				if ( ! is_wp_error( $plan ) && array_key_exists( 'assigned_role', $context ) ) {
					if ( ! $delegated || ! is_string( $context['assigned_role'] ) || ! user_can( $actor['user_id'], 'promote_user', $target['id'] ) ) {
						return self::pcov_error();
					}$ceiling = $this->pcov_delegation( $actor, get_userdata( $target['id'] ), $context['assigned_role'] );
					if ( is_wp_error( $ceiling ) ) {
						return $ceiling;
					}$plan['core']['role'] = $context['assigned_role'];
				}if ( is_wp_error( $plan ) ) {
					return $plan;
				}if ( array_diff( $plan['field_ids'], $decision['allowed_fields'] ) ) {
					return self::pcov_error();
				}$prepared = $this->pcov_prepare( $actor, $loaded, $target, $plan, $context );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;}
				$receipt = $this->pcov_operations->pcov_claim_operation( $actor, $context, $target, $intent );
				if ( is_wp_error( $receipt ) ) {
					return $receipt;
				}if ( 'completed' === ( $receipt['state'] ?? null ) ) {
					return is_array( $receipt['result'] ?? null ) ? $receipt['result'] : self::pcov_error(
						'pcov_profile_unresolved',
						503
					);
				}if ( 'claimed' !== ( $receipt['state'] ?? null ) || ! empty( $receipt['checkpoint'] ) ) {
					return self::pcov_error(
						'pcov_profile_unresolved',
						409
					);
				}$checkpoint = $this->pcov_operations->pcov_checkpoint_operation(
					$context['operation_id'],
					$receipt['revision'],
					array(
						'phase'    => 'persisting',
						'resource' => array(
							'kind'     => 'user',
							'id'       => $target['id'],
							'revision' => $target['revision'],
						),
					)
				);
				if ( is_wp_error( $checkpoint ) ) {
					return $checkpoint;
				}$written = $this->pcov_write(
					$actor,
					$loaded,
					$target,
					$plan,
					$prepared,
					$context
				);
				if ( is_wp_error( $written ) ) {
					return $written;
				}$revision = $this->pcov_definitions->pcov_bump_object_revision(
					'user',
					$target['id']
				);
				if ( is_wp_error( $revision ) ) {
					return self::pcov_error(
						'pcov_profile_unresolved',
						503
					);
				}$out     = self::pcov_result(
					$context,
					$target['id'],
					$revision,
					'profile_updated'
				);
				$complete = $this->pcov_operations->pcov_complete_operation(
					$context['operation_id'],
					$checkpoint['revision'],
					$out
				);
				return is_wp_error( $complete ) ? self::pcov_error(
					'pcov_profile_unresolved',
					503
				) : $out;
			}
		);
		return $invoked && ( is_array( $result ) || is_wp_error( $result ) ) ? $result : self::pcov_error( 'pcov_profile_unresolved', 503 );
	}
	/**
	 * Resolves selected non-native actions before any native profile write.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Exact native target.
	 * @param array $plan Finite validated write plan.
	 * @param array $context Trusted command facts.
	 * @return array|\WP_Error Prepared adapter plans without public serialization.
	 */
	public function pcov_prepare( array $actor, array $form, array $target, array $plan, array $context ): array|\WP_Error {
		$result = array();
		foreach ( array(
			'assets'   => $this->pcov_assets,
			'bindings' => $this->pcov_binding,
		) as $key => $adapter ) {
			if ( array() === ( $plan[ $key ] ?? array() ) ) {
				continue;
			}if ( null === $adapter ) {
				return self::pcov_error( 'pcov_profile_adapter_unavailable', 503 );
			}$prepared = $adapter( 'prepare', $actor, $form, $target, $plan[ $key ], $context );
			if ( is_wp_error( $prepared ) ) {
				return $prepared;
			}if ( ! is_array( $prepared ) ) {
				return self::pcov_error( 'pcov_profile_adapter_unavailable', 503 );
			}$result[ $key ] = $prepared;
		}return $result;
	}
	/**
	 * Applies the exact prepared allowed actions, preserving every omitted value.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Actual native user target.
	 * @param array $plan Finite validated write plan.
	 * @param array $prepared Fixed adapter plans.
	 * @param array $context Current trusted command.
	 * @return true|\WP_Error Actual observed native and adapter writes.
	 */
	private function pcov_write( array $actor, array $form, array $target, array $plan, array $prepared, array $context ): true|\WP_Error {
		if ( array() !== $plan['core'] ) {
			$native = wp_update_user( wp_slash( array_merge( array( 'ID' => $target['id'] ), $plan['core'] ) ) );
			if ( is_wp_error( $native ) || (int) $native !== $target['id'] ) {
				return self::pcov_error( 'pcov_profile_unresolved', 503 );
			}$actual = get_userdata( $target['id'] );
			foreach ( $plan['core'] as $key => $value ) {
				if ( ! $actual || ( 'role' === $key ? array( $value ) !== array_values( $actual->roles ) : ! self::pcov_same( $actual->$key, $value ) ) ) {
					return self::pcov_error( 'pcov_profile_unresolved', 503 );}
			}
		}
		foreach ( $plan['meta'] as $key => $entry ) {
			if ( $entry['clear'] ) {
				delete_user_meta( $target['id'], $key );
				if ( metadata_exists( 'user', $target['id'], $key ) ) {
					return self::pcov_error( 'pcov_profile_unresolved', 503 );
				}
			} else {
				update_user_meta( $target['id'], $key, wp_slash( $entry['value'] ) );
				if ( ! metadata_exists( 'user', $target['id'], $key ) || ! self::pcov_same( get_user_meta( $target['id'], $key, true ), $entry['value'] ) ) {
					return self::pcov_error( 'pcov_profile_unresolved', 503 );}
			}
		}
		foreach ( array(
			'assets'   => $this->pcov_assets,
			'bindings' => $this->pcov_binding,
		) as $key => $adapter ) {
			if ( isset( $prepared[ $key ] ) ) {
				if ( null === $adapter || true !== $adapter( 'apply', $actor, $form, $target, $prepared[ $key ], $context ) ) {
					return self::pcov_error( 'pcov_profile_unresolved', 503 );
				}
			}
		}return true;
	}
	/**
	 * Rejects secret, native privilege and plugin-private metadata keys.
	 *
	 * @since 0.1.0
	 * @param string $key Exact owner-declared saved metadata key.
	 * @return bool Whether this ordinary metadata binding is eligible.
	 */
	public static function pcov_meta_key( string $key ): bool {
		return (bool) preg_match( '/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $key ) && ! preg_match( '/^pcov_/i', $key ) && ! preg_match( '/(?:capabilities|user_level|session|activation|reset|password|secret|token|oauth|api_key)/i', $key );}
	/**
	 * Compares native scalar metadata storage without losing false or zero.
	 *
	 * @since 0.1.0
	 * @param mixed $actual Actual persisted value.
	 * @param mixed $expected Expected validated typed value.
	 * @return bool Whether the persisted value has the expected native meaning.
	 */
	private static function pcov_same( mixed $actual, mixed $expected ): bool {
		return $actual === $expected || ( is_scalar( $actual ) && is_scalar( $expected ) && (string) $actual === (string) $expected );}
	/**
	 * Builds a minimal nonsecret operation result.
	 *
	 * @since 0.1.0
	 * @param array  $context Actual issued operation context.
	 * @param int    $id Actual native user ID.
	 * @param int    $revision Actual logical revision after the observed write.
	 * @param string $state Fixed observed domain state.
	 * @return array Minimal shared OperationResult.
	 */
	public static function pcov_result( array $context, int $id, int $revision, string $state ): array {
		return array(
			'operation_id' => $context['operation_id'],
			'effect'       => 'user_created' === $state ? 'created' : 'updated',
			'resource'     => array(
				'kind'     => 'user',
				'id'       => $id,
				'revision' => $revision,
			),
			'state'        => $state,
			'data'         => array(
				'id'            => $id,
				'revision'      => $revision,
				'form_id'       => $context['form_id'] ?? null,
				'form_revision' => $context['form_revision'] ?? null,
				'message'       => 'user_created' === $state ? __( 'Account created.', 'portalcove' ) : __( 'Profile saved.', 'portalcove' ),
			),
			'warnings'     => array(),
		);}
	/**
	 * Returns a finite safe error without native diagnostics or private data.
	 *
	 * @since 0.1.0
	 * @param string $code Finite domain error.
	 * @param int    $status Actual response status.
	 * @return \WP_Error Customer-safe failure.
	 */
	public static function pcov_error( string $code = 'pcov_user_forbidden', int $status = 403 ): \WP_Error {
		$message = match ( $code ) {
			'pcov_profile_conflict'=>__( 'This profile or form changed. Reload it before continuing.', 'portalcove' ), 'pcov_profile_password_separate'=>__( 'Use Change password to update your password.', 'portalcove' ), 'pcov_profile_unresolved'=>__( 'The account result could not be confirmed. Reload its current state before trying again.', 'portalcove' ), 'pcov_profile_input'=>__( 'Check the profile fields and try again.', 'portalcove' ), 'pcov_user_missing'=>__( 'This account is not available.', 'portalcove' ), default=>$status >= 500 ? __( 'This account feature needs its configured service. Contact the site owner.', 'portalcove' ) : __( 'You cannot access this account or action.', 'portalcove' )};
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
