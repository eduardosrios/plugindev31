<?php
/**
 * Composes current account profile services without a second admission authority.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Composes current account profile services without a second admission authority.
 *
 * @since 0.1.0
 */
final class Pcov_ProfileModule {
	/**
	 * Shared current definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Shared current field policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Shared current actor resolver.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Shared saved form compiler.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Durable command receipts.
	 *
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Actual admission and password module.
	 *
	 * @var Pcov_AccountModule
	 */
	private Pcov_AccountModule $pcov_account;
	/**
	 * Actual user-target asset service.
	 *
	 * @var Pcov_WordPressAssetService
	 */
	private Pcov_WordPressAssetService $pcov_assets;
	/**
	 * Current profile domain service.
	 *
	 * @var Pcov_Profile
	 */
	private Pcov_Profile $pcov_profile;
	/**
	 * Current bounded user administration.
	 *
	 * @var Pcov_User_Administration
	 */
	private Pcov_User_Administration $pcov_users;
	/**
	 * Actual reusable typed form controls.
	 *
	 * @var Pcov_FormRuntime
	 */
	private Pcov_FormRuntime $pcov_runtime;
	/**
	 * Finite actual profile HTTP routes.
	 *
	 * @var Pcov_ProfileRoutes
	 */
	private Pcov_ProfileRoutes $pcov_routes;
	/**
	 * Native profile page hooks.
	 *
	 * @var Pcov_NativeProfile
	 */
	private Pcov_NativeProfile $pcov_native;
	/**
	 * Request-private issued command authority.
	 *
	 * @var array
	 */
	private array $pcov_entries;
	/**
	 * Current synchronous native rendering context.
	 *
	 * @var array
	 */
	private array $pcov_native_context;
	/**
	 * Current synchronous selected creation role.
	 *
	 * @var string|null
	 */
	private ?string $pcov_creation_role;
	/**
	 * Fixed optional integration dependencies.
	 *
	 * @var array
	 */
	private array $pcov_adapters;
	/**
	 * Binds the actual shared services and finite adapters.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository  $definitions Shared definitions.
	 * @param Pcov_ActorResolver         $actors Shared actors.
	 * @param Pcov_Policy                $policy Shared current policy.
	 * @param Pcov_FormService           $forms Current compiler.
	 * @param Pcov_OperationRepository   $operations Current operation repository.
	 * @param Pcov_ContentService        $content Current content service for the shared renderer.
	 * @param Pcov_AccountModule         $account Actual account admission module.
	 * @param Pcov_WordPressAssetService $assets Current user assets.
	 * @param Pcov_MediaRoutes           $media Actual signed media transport.
	 * @param array                      $adapters Fixed optional binding, protection and renderer adapters.
	 * @return void
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_FormService $forms, Pcov_OperationRepository $operations, Pcov_ContentService $content, Pcov_AccountModule $account, Pcov_WordPressAssetService $assets, Pcov_MediaRoutes $media, array $adapters = array() ) {
		$this->pcov_definitions         = $definitions;
		$this->pcov_policy              = $policy;
		$this->pcov_actors              = $actors;
		$this->pcov_forms               = $forms;
		$this->pcov_operations          = $operations;
		$this->pcov_account             = $account;
		$this->pcov_assets              = $assets;
		$this->pcov_entries             = array();
		$this->pcov_native_context      = array();
		$this->pcov_creation_role       = null;
		$this->pcov_adapters            = array_intersect_key( $adapters, array_fill_keys( array( 'binding', 'protection', 'captcha', 'rich_text', 'rich_media', 'icon', 'qr', 'location' ), true ) );
		$lock                           = function ( ?int $user_id, callable $action ) use ( $account ): mixed {
			return null === $user_id ? $account->pcov_writer()->pcov_locked( 'pcov_profile_create', $action ) : $account->pcov_writer()->pcov_user_locked( $user_id, $action );
		};
		$this->pcov_profile             = new Pcov_Profile(
			$forms,
			$definitions,
			$operations,
			$policy,
			$actors,
			$account->pcov_passwords(),
			array( $this, 'pcov_guard' ),
			$lock,
			function ( array $actor, array $form, array $target, array $options ): string|\WP_Error {
				return $this->pcov_runtime->pcov_render( $form['form_id'], $options );
			},
			array( $this, 'pcov_asset_adapter' ),
			isset( $this->pcov_adapters['binding'] ) && is_callable( $this->pcov_adapters['binding'] ) ? $this->pcov_adapters['binding'] : null,
			function ( array $actor, array $form, array $target, array $input, array $context ): array|\WP_Error {
				return $this->pcov_forms instanceof Pcov_WordPressFormService ? $this->pcov_forms->pcov_validate_backend( $actor, $form, $target, $input, $context ) : Pcov_Profile::pcov_error( 'pcov_profile_backend_unavailable', 503 );
			}
		);
		$this->pcov_users               = new Pcov_User_Administration( $this->pcov_profile, $forms, $definitions, $operations, $policy, $lock, array( $account, 'pcov_create_admitted' ) );
		$picker                         = new Pcov_MediaPicker( $assets, $forms, $policy, array( $media, 'pcov_config' ) );
		$runtime_adapters               = $this->pcov_adapters;
		$runtime_adapters['account']    = array( $this, 'pcov_account_model' );
		$runtime_adapters['media']      = function ( array $field, mixed $value, array $form, array $target, array $actor, string $instance ) use ( $picker ): string|\WP_Error {
			return $picker->pcov_render( $field, $value, $form, $target, $actor, $instance, $this->pcov_native_context );
		};
		$runtime_adapters['rich_media'] = function ( array $field, array $model, string $path ) use ( $picker ): string|\WP_Error {
			return $picker->pcov_render_rich( $field, $model, $path, $this->pcov_native_context );
		};
		$this->pcov_runtime             = new Pcov_FormRuntime( $actors, $policy, $forms, $definitions, $content, null, null, $runtime_adapters, $operations );
		$this->pcov_routes              = new Pcov_ProfileRoutes( $this, $actors, $forms, $definitions );
		$this->pcov_native              = new Pcov_NativeProfile( $this, $actors, $definitions );
	}
	/**
	 * Registers only the finite routes and actual native page hooks.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_register(): void {
		$this->pcov_routes->pcov_register();
		$this->pcov_native->pcov_register();
	}
	/**
	 * Returns the shared current profile domain service.
	 *
	 * @since 0.1.0
	 * @return Pcov_Profile Actual service.
	 */
	public function pcov_profiles(): Pcov_Profile {
		return $this->pcov_profile;
	}
	/**
	 * Returns the shared delegated user service.
	 *
	 * @since 0.1.0
	 * @return Pcov_User_Administration Actual service.
	 */
	public function pcov_users(): Pcov_User_Administration {
		return $this->pcov_users;
	}
	/**
	 * Returns the finite profile route configuration.
	 *
	 * @since 0.1.0
	 * @return Pcov_ProfileRoutes Actual routes.
	 */
	public function pcov_routes(): Pcov_ProfileRoutes {
		return $this->pcov_routes;
	}
	/**
	 * Checks an already issued request-private command tuple.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param string $operation Fixed operation.
	 * @param array  $context Current command context.
	 * @return true|\WP_Error Current gate result.
	 */
	public function pcov_guard( array $actor, string $operation, array $context ): true|\WP_Error {
		$entry    = $this->pcov_entries[ $context['operation_id'] ?? '' ] ?? null;
		$expected = array(
			'actor_key'         => $actor['key'] ?? null,
			'operation'         => $operation,
			'form_id'           => $context['form_id'] ?? null,
			'form_revision'     => $context['form_revision'] ?? null,
			'target_id'         => $context['target_id'] ?? null,
			'expected_revision' => $context['expected_revision'] ?? null,
			'native_profile'    => $context['native_profile'] ?? null,
		);
		return is_array( $entry ) && $entry === $expected ? true : Pcov_Profile::pcov_error();
	}
	/**
	 * Issues request-private authority after actual route nonce validation.
	 *
	 * @since 0.1.0
	 * @param array            $actor Current native actor.
	 * @param array            $context Verified finite context.
	 * @param \WP_REST_Request $request Actual current HTTP request.
	 * @return array|\WP_Error Current private command context.
	 */
	public function pcov_entry( array $actor, array $context, \WP_REST_Request $request ): array|\WP_Error {
		$current = $this->pcov_actors->pcov_current_user();
		$nonce   = $request->get_header( 'X-WP-Nonce' );
		if ( '' === $nonce ) {
			$nonce = $request->get_param( '_wpnonce' ); }
		if ( is_wp_error( $current ) || $current !== $actor || ! is_user_logged_in() || ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) || ! is_string( $context['operation_id'] ?? null ) || ! wp_is_uuid( $context['operation_id'], 4 ) || ! $this->pcov_routes->pcov_verify_context( $context, $request ) ) {
			return Pcov_Profile::pcov_error(); }
		if ( isset( $this->pcov_adapters['protection'] ) ) {
			if ( ! is_callable( $this->pcov_adapters['protection'] ) ) {
				return Pcov_Profile::pcov_error( 'pcov_profile_protection_unavailable', 503 ); }
			$checked = ( $this->pcov_adapters['protection'] )( $actor, $context, $request );
			if ( true !== $checked ) {
				return is_wp_error( $checked ) ? $checked : Pcov_Profile::pcov_error(); }
		}
		$this->pcov_entries[ $context['operation_id'] ] = array(
			'actor_key'         => $actor['key'],
			'operation'         => $context['operation'],
			'form_id'           => $context['form_id'] ?? null,
			'form_revision'     => $context['form_revision'] ?? null,
			'target_id'         => $context['target_id'] ?? null,
			'expected_revision' => $context['expected_revision'] ?? null,
			'native_profile'    => $context['native_profile'] ?? null,
		);
		return $context;
	}
	/**
	 * Builds authorized prefill and the actual finite frontend transport.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Actual user target.
	 * @param array $options Trusted renderer options.
	 * @return array|\WP_Error Current account model.
	 */
	public function pcov_account_model( array $actor, array $form, array $target, array $options ): array|\WP_Error {
		if ( ( $options['post_id'] ?? null ) !== ( $target['id'] ?? null ) || 'user' !== ( $target['kind'] ?? null ) || 'user' !== ( $target['type'] ?? null ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_target', 403 ); }
		if ( null === $target['id'] ) {
			if ( null === $this->pcov_creation_role ) {
				return Pcov_Profile::pcov_error(); }
			$ceiling = $this->pcov_profile->pcov_delegation( $actor, null, $this->pcov_creation_role );
			$mapped  = $this->pcov_profile->pcov_form_for_roles( array( $this->pcov_creation_role ) );
			if ( is_wp_error( $ceiling ) || is_wp_error( $mapped ) ) {
				return is_wp_error( $ceiling ) ? $ceiling : $mapped; }
			if ( $mapped['form_id'] !== $form['form_id'] || $mapped['revision'] !== $form['revision'] ) {
				return Pcov_Profile::pcov_error( 'pcov_profile_conflict', 409 ); }
			return array(
				'operation' => 'pcov_user_create',
				'values'    => array(),
				'transport' => $this->pcov_routes->pcov_transport( $form, $target, array(), $this->pcov_creation_role ),
			);
		}
		$self  = $actor['user_id'] === $target['id'];
		$model = $self ? $this->pcov_profile->pcov_profile( $actor, $target, array() ) : $this->pcov_profile->pcov_delegated_profile( $actor, $target, array() );
		if ( is_wp_error( $model ) ) {
			return $model; }
		if ( $model['form_id'] !== $form['form_id'] || $model['form_revision'] !== $form['revision'] ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_conflict', 409 ); }
		return array(
			'operation' => $self ? 'pcov_profile_edit' : 'pcov_user_edit',
			'values'    => $model['values'],
			'transport' => $this->pcov_routes->pcov_transport( $form, $target ),
		);
	}
	/**
	 * Applies prepared user bindings after an actual native identity exists.
	 *
	 * @since 0.1.0
	 * @param int   $user_id Actual persisted user.
	 * @param array $form Current saved form.
	 * @param array $prepared Prepared nonsecret field plans.
	 * @param array $context Current admission command context.
	 * @return true|\WP_Error Actual binding result.
	 */
	public function pcov_apply_prepared( int $user_id, array $form, array $prepared, array $context ): true|\WP_Error {
		$actor    = $this->pcov_actors->pcov_current_user();
		$revision = $this->pcov_definitions->pcov_object_revision( 'user', $user_id );
		if ( is_wp_error( $actor ) || is_wp_error( $revision ) || ! get_userdata( $user_id ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 ); }
		$target = array(
			'kind'     => 'user',
			'type'     => 'user',
			'id'       => $user_id,
			'revision' => $revision,
		);
		foreach ( $prepared as $kind => $data ) {
			if ( 'assets' === $kind ) {
				$result = $this->pcov_asset_adapter( 'apply', $actor, $form, $target, $data, $context ); } elseif ( 'bindings' === $kind && isset( $this->pcov_adapters['binding'] ) && is_callable( $this->pcov_adapters['binding'] ) ) {
					$result = ( $this->pcov_adapters['binding'] )( 'apply', $actor, $form, $target, $data, $context ); } else {
					return Pcov_Profile::pcov_error( 'pcov_profile_adapter_unavailable', 503 ); }
					if ( true !== $result ) {
						return is_wp_error( $result ) ? $result : Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 ); }
		}
		return true;
	}
	/**
	 * Reuses current authorized asset references and real user-target binding.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed read, prepare or apply action.
	 * @param array  $actor Current actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Actual user target.
	 * @param array  $data Finite selected field data.
	 * @param array  $context Current trusted command context.
	 * @return array|true|\WP_Error Current field value, prepared plan or applied result.
	 */
	public function pcov_asset_adapter( string $action, array $actor, array $form, array $target, array $data, array $context ): array|true|\WP_Error {
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled; }
		if ( 'read' === $action ) {
			$field       = $data['field'] ?? null;
			$saved_field = is_array( $field ) ? ( $compiled['fields'][ $field['id'] ] ?? null ) : null;
			if ( ! is_array( $field ) || $field !== $saved_field || 'user_meta' !== $field['binding']['kind'] ) {
				return Pcov_Profile::pcov_error(); }
			$rich_field = in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) && true === ( $field['options'][ $field['type'] ]['media_controls'] ?? false );
			$exists     = metadata_exists( 'user', $target['id'], $field['binding']['key'] );
			$value      = $exists ? get_user_meta( $target['id'], $field['binding']['key'], true ) : null;
			if ( ! $exists || array() === $value || '' === $value || null === $value ) {
				return array(
					'exists' => $exists,
					'value'  => $rich_field ? '' : ( 'signature' === $field['type'] ? null : array() ),
				); }
			if ( $rich_field ) {
				if ( ! is_string( $value ) ) {
					return Pcov_Profile::pcov_error(); }
				$rich    = new Pcov_RichMedia( $this->pcov_assets, $this->pcov_forms, $this->pcov_policy );
				$markers = $rich->pcov_parse( $value );
				if ( is_wp_error( $markers ) ) {
					return $markers; }
				foreach ( $markers as $marker ) {
					$descriptor = isset( $context['native_profile'] ) ? $this->pcov_assets->pcov_resolve_backend( $actor, $form, $target, $marker['asset_ref'], $context ) : $this->pcov_assets->pcov_resolve( $actor, $form, $target, $marker['asset_ref'] );
					if ( is_wp_error( $descriptor ) || $descriptor['field_id'] !== $field['id'] ) {
						return is_wp_error( $descriptor ) ? $descriptor : Pcov_Profile::pcov_error(); }
				}
				return array(
					'exists' => true,
					'value'  => $value,
				);
			}
			$checked = $this->pcov_asset_value( $actor, $form, $target, $field, $value, $context );
			return is_wp_error( $checked ) ? $checked : array(
				'exists' => true,
				'value'  => $checked,
			);
		}
		if ( ! in_array( $action, array( 'prepare', 'apply' ), true ) ) {
			return Pcov_Profile::pcov_error(); }
		$result = array();
		foreach ( $data as $id => $entry ) {
			$field = $compiled['fields'][ $id ] ?? null;
			if ( ! is_array( $field ) || ! is_array( $entry ) || ( $entry['field'] ?? null ) !== $field || ! is_bool( $entry['clear'] ?? null ) || 'user_meta' !== $field['binding']['kind'] || ! Pcov_Profile::pcov_meta_key( $field['binding']['key'] ) || ! in_array( $field['type'], array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'rich_text', 'teeny' ), true ) ) {
				return Pcov_Profile::pcov_error(); }
			$rich_field = in_array( $field['type'], array( 'rich_text', 'teeny' ), true );
			$rich       = null;
			$rich_value = null;
			if ( $rich_field ) {
				if ( true !== ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) || ! is_string( $entry['value'] ) ) {
					return Pcov_Profile::pcov_error(); }
				$rich       = new Pcov_RichMedia( $this->pcov_assets, $this->pcov_forms, $this->pcov_policy );
				$rich_value = $rich->pcov_validate( $actor, $form, $target, $id, $entry['clear'] ? '' : $entry['value'], $context );
				$value      = is_wp_error( $rich_value ) ? $rich_value : $rich_value['html'];
			} else {
				$value = $entry['clear'] ? ( 'signature' === $field['type'] ? null : array() ) : $this->pcov_asset_value( $actor, $form, $target, $field, $entry['value'], $context );
			}
			if ( is_wp_error( $value ) ) {
				return $value; }
			if ( 'prepare' === $action ) {
				$result[ $id ] = array(
					'field' => $field,
					'clear' => $entry['clear'],
					'value' => $value,
				);
				continue; }
			if ( null === $target['id'] ) {
				return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 ); }
			$items = $rich_field ? array_map( static fn( $asset ) => array( 'asset_ref' => $asset ), $rich_value['assets'] ) : ( 'signature' === $field['type'] ? ( null === $value ? array() : array( $value ) ) : $value );
			$refs  = array_column( $items, 'asset_ref' );
			if ( $refs ) {
				$child        = hash( 'sha256', 'pcov_profile_field|' . ( $context['operation_id'] ?? '' ) . '|' . $id );
				$bind_context = array_merge(
					$context,
					array(
						'form'                => $form,
						'field_values'        => array( $id => $value ),
						'field_ids'           => array( $id ),
						'operation_id'        => $child,
						'parent_operation_id' => $child,
					)
				);
				$is_public    = $field['output']['public'] ?? false;
				$visibility   = true === $is_public ? 'public' : 'private';
				$bound        = $this->pcov_assets->pcov_bind( $actor, $refs, $target, $visibility, $bind_context );
				if ( is_wp_error( $bound ) ) {
					return $bound; }
				$actual = array();
				foreach ( $bound['data']['assets'] ?? array() as $descriptor ) {
					$actual[ $descriptor['asset']['kind'] . ':' . $descriptor['asset']['id'] ] = $descriptor['asset']; }
				foreach ( $items as $index => $item ) {
					$key = $item['asset_ref']['kind'] . ':' . $item['asset_ref']['id'];
					if ( ! isset( $actual[ $key ] ) ) {
						return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
					} $items[ $index ]['asset_ref'] = $actual[ $key ]; }
				$value = $rich_field ? $rich->pcov_rewrite_user( $actor, $form, $target, $id, $value, $bound['data']['assets'], $context ) : ( 'signature' === $field['type'] ? $items[0] : $items );
				if ( is_wp_error( $value ) ) {
					return $value; }
			}
			$key = $field['binding']['key'];
			if ( $entry['clear'] ) {
				delete_user_meta( $target['id'], $key );
				if ( metadata_exists( 'user', $target['id'], $key ) ) {
						return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 ); }
			} else {
				update_user_meta( $target['id'], $key, wp_slash( $value ) );
				if ( get_user_meta( $target['id'], $key, true ) !== $value ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 ); }
			}
		}
		return 'prepare' === $action ? $result : true;
	}
	/**
	 * Resolves each current typed media reference without raw upload shortcuts.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Current user target.
	 * @param array $field Exact media field.
	 * @param mixed $value Current typed field value.
	 * @param array $context Trusted native context or ordinary frontend context.
	 * @return array|\WP_Error Current typed value.
	 */
	private function pcov_asset_value( array $actor, array $form, array $target, array $field, mixed $value, array $context ): array|\WP_Error {
		$signature = 'signature' === $field['type'];
		$items     = $signature ? array( $value ) : $value;
		if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) > 100 ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 422 ); }
		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) || ! is_array( $item['asset_ref'] ?? null ) ) {
				return Pcov_Profile::pcov_error( 'pcov_profile_input', 422 ); }
			$descriptor = isset( $context['native_profile'] ) ? $this->pcov_assets->pcov_resolve_backend( $actor, $form, $target, $item['asset_ref'], $context ) : $this->pcov_assets->pcov_resolve( $actor, $form, $target, $item['asset_ref'] );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor; }
			if ( 'private_asset' === $item['asset_ref']['kind'] && ( $descriptor['field_id'] ?? null ) !== $field['id'] ) {
				return Pcov_Profile::pcov_error(); }
			$items[ $index ]['asset_ref'] = $descriptor['asset'];
		}
		return $signature ? $items[0] : $items;
	}
	/**
	 * Renders current profile placement using the shared domain and typed controls.
	 *
	 * @since 0.1.0
	 * @param array $options Trusted finite placement options.
	 * @return string|\WP_Error Actual profile HTML.
	 */
	public function pcov_render( array $options = array() ): string|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$id       = $options['user_id'] ?? $actor['user_id'];
		$revision = is_int( $id ) ? $this->pcov_definitions->pcov_object_revision( 'user', $id ) : Pcov_Profile::pcov_error();
		if ( is_wp_error( $revision ) ) {
			return $revision; }
		$target = array(
			'kind'     => 'user',
			'type'     => 'user',
			'id'       => $id,
			'revision' => $revision,
		);
		$view   = array(
			'delegated'    => $id !== $actor['user_id'],
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'preview_only' => true === ( $options['preview_only'] ?? false ),
		);
		if ( $view['delegated'] && ! $view['preview_only'] ) {
			$user = get_userdata( $id );
			$form = $user instanceof \WP_User ? $this->pcov_profile->pcov_form_for_roles( $user->roles ) : Pcov_Profile::pcov_error();
			if ( is_wp_error( $form ) ) {
				return $form; }
			$view['role_endpoint'] = rest_url( 'portalcove/v1/profiles/users/' . $id . '/role' );
			$view['role_ticket']   = $this->pcov_routes->pcov_action_ticket( 'pcov_user_edit', $form, $target );
		}
		wp_enqueue_script( 'pcov-profile', PCOV_URL . 'assets/js/pcov-profile.js', array(), PCOV_VERSION, true );
		return $this->pcov_profile->pcov_render( $actor, $target, array(), $view );
	}
	/**
	 * Uses only the actual account module password authority for this request.
	 *
	 * @since 0.1.0
	 * @param array            $actor Current native actor.
	 * @param array            $input Ephemeral password input.
	 * @param \WP_REST_Request $request Current authenticated request.
	 * @return array|\WP_Error Actual native password outcome.
	 */
	public function pcov_change_password( array $actor, #[\SensitiveParameter] array $input, \WP_REST_Request $request ): array|\WP_Error {
		$context = $this->pcov_account->pcov_member_context(
			$actor,
			array(
				'operation_id' => wp_generate_uuid4(),
				'operation'    => 'pcov_auth_change_password',
				'mode'         => 'final',
			),
			$request
		);
		return is_wp_error( $context ) ? $context : $this->pcov_profile->pcov_change_password( $actor, $input, $context );
	}
	/**
	 * Renders actual backend-profile fields through current typed controls.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $target Actual user target.
	 * @param array $context Verified native profile nonce context.
	 * @return string|\WP_Error Actual separately submitted backend form.
	 */
	public function pcov_render_backend( array $actor, array $target, array $context ): string|\WP_Error {
		if ( ! is_int( $target['id'] ?? null ) || ( $context['native_profile'] ?? null ) !== $target['id'] || ! user_can( $actor['user_id'], 'edit_user', $target['id'] ) || ! is_string( $context['native_profile_nonce'] ?? null ) || ! wp_verify_nonce( $context['native_profile_nonce'], 'update-user_' . $target['id'] ) ) {
			return Pcov_Profile::pcov_error(); }
		$dto = $this->pcov_profile->pcov_backend_profile( $actor, $target, $context );
		if ( is_wp_error( $dto ) ) {
			return $dto; }
		$form = $this->pcov_forms->pcov_load( $dto['form_id'], $dto['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled; }
		$operation = $target['id'] === $actor['user_id'] ? 'pcov_profile_edit' : 'pcov_user_edit';
		$decision  = $this->pcov_profile->pcov_authorize( $actor, $operation, $target, $context, $form );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$fields    = array();
		$available = array();
		foreach ( $compiled['order'] as $id ) {
			$field = $compiled['fields'][ $id ];
			if ( ! in_array( $id, $decision['allowed_fields'], true ) || Pcov_FieldTypes::pcov_secret( $field ) || ! Pcov_Applicability::pcov_visible( $field, $actor, 'backend_profile' ) ) {
				continue; }
			if ( in_array( $field['type'], array( 'select', 'radio', 'multiselect', 'checkbox_group' ), true ) ) {
				$choices = ( new Pcov_TaxonomyFields( $this->pcov_policy ) )->pcov_choices(
					$field,
					array_merge(
						$context,
						array(
							'actor'  => $actor,
							'form'   => $form,
							'target' => $target,
						)
					)
				);
				if ( is_wp_error( $choices ) ) {
					return $choices; }
				$field['options'][ $field['type'] ]['choices'] = $choices;
				unset( $field['options'][ $field['type'] ]['source'] );
			}
			$fields[ $id ] = $field;
			if ( null === $compiled['parents'][ $id ] ) {
				$applies = true;
				foreach ( array_merge( $compiled['ancestors'][ $id ] ?? array(), array( $field['condition'] ) ) as $condition ) {
					$applies = $applies && Pcov_Applicability::pcov_evaluate( $condition, $dto['values'], $available, $compiled['fields'] ); }
				if ( $applies ) {
					$available[ $id ] = true; }
			}
		}
		$form['schema']['ui']['update_submit_label'] = __( 'Save PortalCove profile fields', 'portalcove' );
		$form['schema']['ui']['success_action']      = 'retain';
		$instance                                    = 'pcov-native-profile-' . wp_generate_uuid4();
		$pcov_form_model                             = array(
			'instance'             => $instance,
			'instance_id'          => $instance,
			'placement_key'        => 'pcov_native_profile_' . $target['id'] . '_' . $form['form_id'],
			'actor'                => $actor,
			'form'                 => $form,
			'target'               => $target,
			'compiled'             => $compiled,
			'fields'               => $fields,
			'values'               => array_intersect_key( $dto['values'], $fields ),
			'available'            => $available,
			'transport'            => $this->pcov_routes->pcov_transport( $form, $target, $context ),
			'progress_transport'   => array(),
			'preview_transport'    => array(),
			'refresh_transport'    => array(),
			'success_redirect_url' => null,
			'preview_only'         => false,
			'title'                => __( 'PortalCove profile fields', 'portalcove' ),
			'description'          => __( 'Save these fields separately. The WordPress Update User button does not save this form.', 'portalcove' ),
			'blocked'              => array(),
		);
		$pcov_form_runtime                           = $this->pcov_runtime;
		$this->pcov_enqueue( $fields );
		$this->pcov_native_context = $context;
		ob_start();
		try {
			require PCOV_PATH . 'public/forms/form.php';
			return (string) ob_get_contents(); } finally {
				ob_end_clean();
				$this->pcov_native_context = array();
			$this->pcov_creation_role      = null; }
	}
	/**
	 * Delegates node traversal to the actual shared typed renderer.
	 *
	 * @since 0.1.0
	 * @param array      $nodes Current saved nodes.
	 * @param array      $model Authorized backend model.
	 * @param string     $path Current structured path.
	 * @param array|null $row Current structured row.
	 * @return void
	 */
	public function pcov_nodes( array $nodes, array $model, string $path = '', ?array $row = null ): void {
		$this->pcov_runtime->pcov_nodes( $nodes, $model, $path, $row );
	}
	/**
	 * Enqueues actual shared form assets for current permitted fields.
	 *
	 * @since 0.1.0
	 * @param array $fields Actual permitted fields.
	 * @return void
	 */
	private function pcov_enqueue( array $fields ): void {
		wp_enqueue_style( 'pcov-form-runtime', PCOV_URL . 'assets/css/pcov-form-runtime.css', array(), PCOV_VERSION );
		$media = false;
		foreach ( $fields as $field ) {
			if ( true === ( $field['layout']['icon']['enabled'] ?? false ) ) {
				wp_enqueue_style( 'dashicons' ); }
			if ( in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) ) {
				wp_enqueue_editor(); }
			if ( in_array( $field['type'], array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature' ), true ) || true === ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) ) {
				$media = true; }
		}
		if ( $media ) {
			wp_enqueue_style( 'pcov-media', PCOV_URL . 'assets/css/pcov-media.css', array(), PCOV_VERSION );
			wp_enqueue_script( 'pcov-media', PCOV_URL . 'assets/js/pcov-media.js', array( 'wp-i18n' ), PCOV_VERSION, true );
			wp_set_script_translations( 'pcov-media', 'portalcove', PCOV_PATH . 'languages' );
		}
		wp_enqueue_script( 'pcov-form-runtime', PCOV_URL . 'assets/js/pcov-form-runtime.js', $media ? array( 'pcov-media' ) : array(), PCOV_VERSION, true );
	}
	/**
	 * Renders an explicit currently assignable native creation role.
	 *
	 * @since 0.1.0
	 * @param string $role Selected role from the trusted current ceiling.
	 * @param bool   $preview_only Whether commands remain disabled.
	 * @return string|\WP_Error Actual typed creation form.
	 */
	public function pcov_render_create( string $role, bool $preview_only = false ): string|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$ceiling = $this->pcov_profile->pcov_delegation( $actor, null, $role );
		$form    = $this->pcov_profile->pcov_form_for_roles( array( $role ) );
		if ( is_wp_error( $ceiling ) || is_wp_error( $form ) ) {
			return is_wp_error( $ceiling ) ? $ceiling : $form; }
		$this->pcov_creation_role = $role;
		try {
			return $this->pcov_runtime->pcov_render(
				$form['form_id'],
				array(
					'preview_only'  => $preview_only,
					'placement_key' => 'pcov_user_create_' . $form['form_id'] . '_' . $role,
					'title'         => __( 'Create account', 'portalcove' ),
				)
			); } finally {
			$this->pcov_creation_role = null; }
	}
	/**
	 * Renders current scoped administration using actual configured local destinations.
	 *
	 * @since 0.1.0
	 * @param array $query Finite domain filters.
	 * @param array $view Trusted actual local page destinations.
	 * @return string|\WP_Error Current authorized user list.
	 */
	public function pcov_render_users( array $query, array $view ): string|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$view['endpoint']      = rest_url( 'portalcove/v1/profiles/users' );
		$view['nonce']         = wp_create_nonce( 'wp_rest' );
		$view['export_url']    = add_query_arg( '_wpnonce', $view['nonce'], rest_url( 'portalcove/v1/profiles/users/export' ) );
		$view['export_ticket'] = $this->pcov_routes->pcov_action_ticket(
			'pcov_user_export',
			null,
			array(
				'id'       => null,
				'revision' => null,
			)
		);
		wp_enqueue_script( 'pcov-profile', PCOV_URL . 'assets/js/pcov-profile.js', array(), PCOV_VERSION, true );
		return $this->pcov_users->pcov_render( $actor, $query, array(), $view );
	}
}
