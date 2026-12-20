<?php
/**
 * Finite directory reads, saved configuration and current-owner image transport.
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
 * Connects current directory services to exact native REST routes.
 *
 * @since 0.1.0
 */
final class Pcov_DirectoryRoutes {
	/**
	 * Current directory service.
	 *
	 * @var Pcov_Directory
	 */
	private Pcov_Directory $pcov_directory;
	/**
	 * Current public tab and native media reader.
	 *
	 * @var Pcov_ProfileDisplay
	 */
	private Pcov_ProfileDisplay $pcov_display;
	/**
	 * Current request actor issuer.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Actual current saved General settings.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current configuration and profile authority.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Actual current C17 self-profile service.
	 *
	 * @var Pcov_Profile
	 */
	private Pcov_Profile $pcov_profiles;
	/**
	 * Current enabled saved user form reader.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Actual bounded image renderer and durable staging.
	 *
	 * @var Pcov_WordPressAssetService
	 */
	private Pcov_WordPressAssetService $pcov_assets;
	/**
	 * Fixed selected protection and image entry validator.
	 *
	 * @var \Closure
	 */
	private \Closure $pcov_image_guard;
	/**
	 * Fixed read-only native mini component renderer.
	 *
	 * @var ?\Closure
	 */
	private ?\Closure $pcov_preview_renderer;


	/**
	 * Binds the exact directory and current owner services without registering routes.
	 *
	 * @since 0.1.0
	 * @param Pcov_Directory              $directory Actual saved directory service.
	 * @param Pcov_ProfileDisplay         $display Current public profile model.
	 * @param Pcov_WordPressActorResolver $actors Actual authority issuer.
	 * @param Pcov_DefinitionRepository   $definitions Current General store.
	 * @param Pcov_Policy                 $policy Current shared policy.
	 * @param Pcov_Profile                $profiles Actual self-profile authorization.
	 * @param Pcov_FormService            $forms Current saved user form.
	 * @param Pcov_WordPressAssetService  $assets Current actual image staging.
	 * @param callable                    $image_guard Callable(actor,form,target,request):true|WP_Error; actual selected transport protection.
	 * @param callable|null               $permalink_activation Explicit owner-save native rewrite activation.
	 */
	public function __construct( Pcov_Directory $directory, Pcov_ProfileDisplay $display, Pcov_WordPressActorResolver $actors, Pcov_DefinitionRepository $definitions, Pcov_Policy $policy, Pcov_Profile $profiles, Pcov_FormService $forms, Pcov_WordPressAssetService $assets, callable $image_guard, ?callable $permalink_activation = null ) {
		$this->pcov_directory            = $directory;
		$this->pcov_display              = $display;
		$this->pcov_actors               = $actors;
		$this->pcov_definitions          = $definitions;
		$this->pcov_policy               = $policy;
		$this->pcov_profiles             = $profiles;
		$this->pcov_forms                = $forms;
		$this->pcov_assets               = $assets;
		$this->pcov_image_guard          = \Closure::fromCallable( $image_guard );
		$this->pcov_preview_renderer     = null;
		$this->pcov_permalink_activation = null === $permalink_activation ? null : \Closure::fromCallable( $permalink_activation );
	}
	/**
	 * Activates current native rules only after a protected routing change.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_permalink_activation;

	/**
	 * Renders the actual owner-authorized directory settings form without mutating settings.
	 *
	 * @since 0.1.0
	 * @param int        $directory_id Exact positive saved or new General directory key.
	 * @param array|null $initial Explicit trusted initial configuration for a new directory only.
	 * @return string|\WP_Error Current complete native controls or refusal.
	 */
	public function pcov_settings_html( int $directory_id, ?array $initial = null ): string|\WP_Error {
		$request = new \WP_REST_Request( 'GET' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$entry = $this->pcov_settings_entry( $request );
		if ( is_wp_error( $entry ) || $directory_id < 1 ) {
			return is_wp_error( $entry ) ? $entry : Pcov_Directory::pcov_error( 'pcov_directory_configuration', 400 ); }
		$config = $this->pcov_directory->pcov_config( $directory_id );
		if ( is_wp_error( $config ) && null !== $initial ) {
			$config = $initial; }
		if ( is_wp_error( $config ) ) {
			return $config; }
		unset( $config['id'], $config['revision'] );
		$valid = Pcov_Directory::pcov_validate_config( $config );
		if ( is_wp_error( $valid ) ) {
			return $valid; }
		$form     = $this->pcov_forms->pcov_load( $config['form_id'] );
		$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $form ) || is_wp_error( $settings ) || 'enabled' !== $form['status'] || 'user' !== $form['target']['kind'] ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_configuration', 503 ); }
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled; }
		$labels = array();
		foreach ( $compiled['fields'] as $id => $field ) {
			if ( true === ( $field['output']['public'] ?? false ) ) {
				$labels[ $id ] = $field['label']; }
		}
		foreach ( $config['field_ids'] as $id ) {
			if ( ! isset( $labels[ $id ] ) ) { /* translators: %s: Stable saved field identifier. */
				$labels[ $id ] = sprintf( __( 'Unavailable selected field (%s)', 'portalcove' ), $id ); }
		}
		wp_enqueue_script( 'pcov-directory', plugins_url( 'assets/js/pcov-directory.js', PCOV_FILE ), array( 'wp-i18n' ), PCOV_VERSION, true );
		wp_enqueue_style( 'pcov-directory', plugins_url( 'assets/css/pcov-directory.css', PCOV_FILE ), array(), PCOV_VERSION );
		return pcov_directory_configuration_view(
			$config,
			array(
				'endpoint' => rest_url( 'portalcove/v1/directories/' . $directory_id . '/configuration' ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'revision' => $settings['revision'],
				'fields'   => $labels,
			)
		);
	}
	/**
	 * Binds only the fixed server-owned read-only mini component renderer.
	 *
	 * @since 0.1.0
	 * @param callable $renderer Callable(actor,directoryID,userID,component,fieldID):string|WP_Error.
	 */
	public function pcov_set_preview( callable $renderer ): void {
		$this->pcov_preview_renderer = \Closure::fromCallable( $renderer );
	}
	/**
	 * Returns actual authorized mini markup without profile commands or import effects.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current native editor request.
	 * @return \WP_REST_Response|\WP_Error Actual current safe preview or refusal.
	 */
	public function pcov_preview( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$entry     = $this->pcov_settings_entry( $request );
		$actor     = $this->pcov_actors->pcov_current_user();
		$query     = $request->get_query_params();
		$post_id   = self::pcov_positive( $query['editor_post_id'] ?? null );
		$user_id   = self::pcov_positive( $query['user_id'] ?? null );
		$component = $query['component'] ?? null;
		$field_id  = $query['field_id'] ?? '';
		if ( is_wp_error( $entry ) || is_wp_error( $actor ) || array_diff( array_keys( $query ), array( 'editor_post_id', 'user_id', 'component', 'field_id' ) ) || null === $post_id || null === $user_id || ! user_can( $actor['user_id'], 'edit_post', $post_id ) || ! in_array( $component, array( 'card', 'avatar', 'cover', 'field' ), true ) || ! is_string( $field_id ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_forbidden', 403 );
		}
		if ( null === $this->pcov_preview_renderer ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_preview_unavailable', 503 );
		}
		$html = ( $this->pcov_preview_renderer )( $actor, (int) $request['directory_id'], $user_id, $component, $field_id );
		return is_wp_error( $html ) ? $html : self::pcov_response( array( 'html' => $html ) );
	}
	/**
	 * Registers exact public read and protected settings and owner image routes.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		register_rest_route(
			'portalcove/v1',
			'/directories/catalog',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'pcov_settings_entry' ),
				'callback'            => array( $this, 'pcov_catalog' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/directories/(?P<directory_id>[1-9][0-9]*)/preview',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'pcov_settings_entry' ),
				'callback'            => array( $this, 'pcov_preview' ),
			)
		);
		$base   = '/directories/(?P<directory_id>[1-9][0-9]*)';
		$public = array( $this, 'pcov_public_entry' );
		$member = array( $this, 'pcov_member_entry' );
		register_rest_route(
			'portalcove/v1',
			$base,
			array(
				'methods'             => 'GET',
				'permission_callback' => $public,
				'callback'            => array( $this, 'pcov_list' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			$base . '/profiles/(?P<member>[A-Za-z0-9_%.-]{1,180})',
			array(
				'methods'             => 'GET',
				'permission_callback' => $public,
				'callback'            => array( $this, 'pcov_profile' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			$base . '/configuration',
			array(
				'methods'             => array( 'GET', 'PUT' ),
				'permission_callback' => array( $this, 'pcov_settings_entry' ),
				'callback'            => array( $this, 'pcov_configuration' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			$base . '/catalog-members',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'pcov_settings_entry' ),
				'callback'            => array( $this, 'pcov_catalog_members' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			$base . '/images',
			array(
				'methods'             => 'POST',
				'permission_callback' => $member,
				'callback'            => array( $this, 'pcov_image' ),
			)
		);
	}
	/**
	 * Allows public transport only; every callback independently checks saved directory policy.
	 *
	 * @since 0.1.0
	 * @return bool Whether the read transport may invoke current resource authorization.
	 */
	public function pcov_public_entry(): bool {
		return true;
	}
	/**
	 * Requires actual native cookie identity and REST nonce for every protected entry.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return true|\WP_Error Actual current native session and nonce result.
	 */
	public function pcov_member_entry( \WP_REST_Request $request ): true|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		$nonce = $request->get_header( 'X-WP-Nonce' );
		return ! is_wp_error( $actor ) && is_user_logged_in() && is_string( $nonce ) && wp_verify_nonce( $nonce, 'wp_rest' ) ? true : Pcov_Directory::pcov_error( 'pcov_directory_forbidden', 403 );
	}
	/**
	 * Requires actual current settings capabilities and common saved owner policy.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return true|\WP_Error Current configuration entry authority.
	 */
	public function pcov_settings_entry( \WP_REST_Request $request ): true|\WP_Error {
		$entry = $this->pcov_member_entry( $request );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) || ! user_can( $actor['user_id'], 'manage_options' ) || ! user_can( $actor['user_id'], 'pcov_manage' ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_forbidden', 403 );
		}
		$access = $this->pcov_definitions->pcov_get_settings( 'access' );
		if ( is_wp_error( $access ) || ! is_array( $access['values']['owner_user_ids'] ?? null ) || ! in_array( $actor['user_id'], $access['values']['owner_user_ids'], true ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_forbidden', 403 );
		}
		$operation = 'GET' === $request->get_method() ? 'pcov_settings_read' : 'pcov_settings_save';
		$decision  = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => 'general',
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		return is_wp_error( $decision ) ? $decision : true;
	}
	/**
	 * Returns only scoped rows and counts, with no raw saved configuration or native user object.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual finite native request.
	 * @return \WP_REST_Response|\WP_Error Current scoped public collection.
	 */
	public function pcov_list( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_viewer();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$query = $request->get_query_params();
		if ( isset( $query['page'] ) ) {
			$query['page'] = self::pcov_positive( $query['page'] );
		}
		$result = $this->pcov_directory->pcov_list( $actor, (int) $request['directory_id'], $query );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}
	/**
	 * Resolves only a listed public token and its current authorized tab.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual finite native request.
	 * @return \WP_REST_Response|\WP_Error Current public profile tab model.
	 */
	public function pcov_profile( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_viewer();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$profile = $this->pcov_directory->pcov_resolve( $actor, (int) $request['directory_id'], rawurldecode( (string) $request['member'] ) );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		$query = $request->get_query_params();
		if ( isset( $query['page'] ) ) {
			$query['page'] = self::pcov_positive( $query['page'] );
		}
		$model = $this->pcov_display->pcov_model( $actor, $profile['directory_id'], $profile['id'], $query );
		return is_wp_error( $model ) ? $model : self::pcov_response( $model );
	}
	/**
	 * Reads or CAS-saves one exact configured directory while preserving other General values.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual protected configuration request.
	 * @return \WP_REST_Response|\WP_Error Current saved directory configuration.
	 */
	public function pcov_configuration( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$entry = $this->pcov_settings_entry( $request );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$id = (int) $request['directory_id'];
		if ( 'GET' === $request->get_method() ) {
			$config = $this->pcov_directory->pcov_config( $id );
			return is_wp_error( $config ) ? $config : self::pcov_response( $config );
		}
		$body = self::pcov_body( $request );
		if ( is_wp_error( $body ) || array_diff( array_keys( $body ), array( 'expected_revision', 'configuration' ) ) || ! is_int( $body['expected_revision'] ?? null ) || $body['expected_revision'] < 0 || ! is_array( $body['configuration'] ?? null ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_configuration', 400 );
		}
		$valid = Pcov_Directory::pcov_validate_config( $body['configuration'] );
		if ( is_wp_error( $valid ) ) {
			return new \WP_Error( 'pcov_directory_configuration', __( 'Review the directory settings. Public directories require Anyone without viewer restrictions. Confirm the form, fields, section keys and page selections.', 'portalcove' ), array( 'status' => 400 ) );
		}
		$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		if ( $settings['revision'] !== $body['expected_revision'] ) {
			return Pcov_Directory::pcov_error( 'pcov_revision_conflict', 409 );
		}
		$config = $body['configuration'];
		$form   = $this->pcov_forms->pcov_load( $config['form_id'] );
		if ( is_wp_error( $form ) || 'enabled' !== $form['status'] || 'user' !== $form['target']['kind'] || 'publish' !== get_post_status( $config['page_id'] ) || 'page' !== get_post_type( $config['page_id'] ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_configuration', 400 );
		}
		$directories     = $settings['values']['directories'] ?? array();
		$previous        = $directories[ $id ] ?? null;
		$routing_keys    = array_flip( array( 'enabled', 'public', 'seo', 'page_id', 'profile_base', 'profile_key' ) );
		$routing_changed = ! is_array( $previous ) || array_intersect_key( $previous, $routing_keys ) !== array_intersect_key( $config, $routing_keys );
		$activate        = ( $config['enabled'] && $config['public'] && $config['seo'] ) || ( $routing_changed && is_array( $previous ) && $previous['seo'] );
		if ( $activate && null === $this->pcov_permalink_activation ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_permalinks', 503 );
		}
		foreach ( $directories as $other_id => $other ) {
			if ( $other_id !== $id && ( $other['page_id'] ?? null ) === $config['page_id'] && ( $other['profile_base'] ?? null ) === $config['profile_base'] ) {
				return Pcov_Directory::pcov_error( 'pcov_directory_configuration', 409 );
			}
		}
		$directories[ $id ] = $config;
		$saved              = $this->pcov_definitions->pcov_cas_settings( 'general', array( 'values' => array( 'directories' => $directories ) ), $settings['revision'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$activated = $activate ? ( $this->pcov_permalink_activation )( $id, $previous ) : true;
		return self::pcov_response(
			array(
				'id'                   => $id,
				'revision'             => $saved['revision'],
				'configuration'        => $config,
				'permalinks_changed'   => $routing_changed,
				'permalinks_activated' => true === $activated,
			)
		);
	}
	/**
	 * Stages a current owner avatar or cover crop or rotation for the actual profile Save action.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native nonce-protected request.
	 * @return \WP_REST_Response|\WP_Error Actual durable staged image result, never a fabricated profile save.
	 */
	public function pcov_image( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$entry = $this->pcov_member_entry( $request );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$body = self::pcov_body( $request );
		if ( is_wp_error( $body ) || array_diff( array_keys( $body ), array( 'slot', 'asset', 'operation_id', 'expected_revision', 'rotation', 'rectangle' ) ) || ! in_array( $body['slot'] ?? null, array( 'avatar', 'cover' ), true ) || ! is_array( $body['asset'] ?? null ) || ! is_string( $body['operation_id'] ?? null ) || 1 !== preg_match( '/\A[A-Za-z0-9_-]{16,64}\z/D', $body['operation_id'] ) || ! is_int( $body['expected_revision'] ?? null ) || ! is_int( $body['rotation'] ?? null ) || ! in_array( $body['rotation'], array( 0, 90, 180, 270 ), true ) || ( isset( $body['rectangle'] ) && ! is_array( $body['rectangle'] ) ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_image', 400 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$id      = (int) $request['directory_id'];
		$profile = $this->pcov_directory->pcov_profile( $actor, $id, $actor['user_id'] );
		$config  = $this->pcov_directory->pcov_config( $id );
		if ( is_wp_error( $profile ) || is_wp_error( $config ) ) {
			return is_wp_error( $profile ) ? $profile : $config;
		}
		if ( ! $config['allow_owner_images'] || $profile['revision'] !== $body['expected_revision'] ) {
			return Pcov_Directory::pcov_error( 'pcov_revision_conflict', 409 );
		}
		$target = array(
			'kind'     => 'user',
			'type'     => 'user',
			'id'       => $actor['user_id'],
			'revision' => $profile['revision'],
		);
		$model  = $this->pcov_profiles->pcov_profile( $actor, $target, array() );
		if ( is_wp_error( $model ) ) {
			return $model;
		}
		if ( $model['form_id'] !== $config['form_id'] ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_image', 409 );
		}
		$form = $this->pcov_forms->pcov_load( $model['form_id'], $model['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$field_id = $config[ $body['slot'] . '_field_id' ];
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) || ! is_string( $field_id ) || ! in_array( $field_id, $model['field_ids'], true ) || ! in_array( $compiled['fields'][ $field_id ]['type'] ?? null, array( 'avatar', 'profile_photo', 'cover_photo', 'image' ), true ) || true === ( $compiled['fields'][ $field_id ]['read_only'] ?? true ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_image', 403 );
		}
		$decision = $this->pcov_profiles->pcov_authorize( $actor, 'pcov_profile_edit', $target, array(), $form );
		if ( is_wp_error( $decision ) || ! in_array( $field_id, $decision['allowed_fields'] ?? array(), true ) ) {
			return is_wp_error( $decision ) ? $decision : Pcov_Directory::pcov_error( 'pcov_directory_image', 403 );
		}
		$guard = ( $this->pcov_image_guard )( $actor, $form, $target, $request );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : Pcov_Directory::pcov_error( 'pcov_directory_image', 403 );
		}
		$descriptor = $this->pcov_assets->pcov_resolve( $actor, $form, $target, $body['asset'] );
		if ( is_wp_error( $descriptor ) ) {
			return $descriptor;
		}
		$quarter_turn = in_array( $body['rotation'], array( 90, 270 ), true );
		$rectangle    = $body['rectangle'] ?? array(
			'x'      => 0,
			'y'      => 0,
			'width'  => $quarter_turn ? $descriptor['height'] : $descriptor['width'],
			'height' => $quarter_turn ? $descriptor['width'] : $descriptor['height'],
		);
		$context      = array(
			'operation_id' => $body['operation_id'],
			'form'         => $form,
			'field_ids'    => array( $field_id ),
		);
		$result       = $this->pcov_assets->pcov_crop( $actor, $form, $target, $field_id, $body['asset'], $rectangle, $context, $body['rotation'] );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}
	/**
	 * Resolves a genuine member or the fixed public directory purpose.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Actual current request actor.
	 */
	private function pcov_viewer(): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		return is_wp_error( $actor ) && ! is_user_logged_in() ? $this->pcov_actors->pcov_public( 'directory' ) : $actor;
	}
	/**
	 * Parses a bounded exact JSON object with the shared duplicate-key refusing parser.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual request body.
	 * @return array|\WP_Error Exact decoded object.
	 */
	private static function pcov_body( \WP_REST_Request $request ): array|\WP_Error {
		$bytes = $request->get_body();
		if ( ! is_string( $bytes ) || strlen( $bytes ) > 65536 ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_query', 400 );
		}
		return Pcov_RequestJson::pcov_decode( $bytes );
	}
	/**
	 * Parses an exact bounded public decimal page selector.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate native query value.
	 * @return int|null Positive bounded page or null invalid marker.
	 */
	private static function pcov_positive( mixed $value ): ?int {
		return is_string( $value ) && 1 === preg_match( '/\A[1-9][0-9]{0,5}\z/D', $value ) && (int) $value <= 100000 ? (int) $value : null;
	}
	/**
	 * Prevents viewer-specific directory and owner responses from entering shared caches.
	 *
	 * @since 0.1.0
	 * @param array $data Actual authorized public or protected DTO.
	 * @return \WP_REST_Response Current no-store response.
	 */
	private static function pcov_response( array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'X-Robots-Tag', 'noindex, nofollow' );
		return $response;
	}
	/**
	 * Lists current saved directory identities and permitted field labels for an authorized native editor.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual owner editor request.
	 * @return \WP_REST_Response|\WP_Error Current saved directory choices only.
	 */
	public function pcov_catalog( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$entry   = $this->pcov_settings_entry( $request );
		$actor   = $this->pcov_actors->pcov_current_user();
		$query   = $request->get_query_params();
		$post_id = self::pcov_positive( $query['editor_post_id'] ?? null );
		if ( is_wp_error( $entry ) || is_wp_error( $actor ) || array_diff( array_keys( $query ), array( 'editor_post_id' ) ) || null === $post_id || ! user_can( $actor['user_id'], 'edit_post', $post_id ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_forbidden', 403 );
		}
		$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$items = array();
		foreach ( array_keys( $settings['values']['directories'] ?? array() ) as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				continue;
			}
			$descriptor = $this->pcov_directory->pcov_descriptor( $actor, $id );
			if ( ! is_wp_error( $descriptor ) ) {
				$items[] = $descriptor;
			}
		}
		return self::pcov_response( array( 'items' => $items ) );
	}
	/**
	 * Offers only currently listed scoped members instead of an arbitrary native user selector.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual owner editor request.
	 * @return \WP_REST_Response|\WP_Error Scoped public member choices and accurate pages.
	 */
	public function pcov_catalog_members( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$entry   = $this->pcov_settings_entry( $request );
		$actor   = $this->pcov_actors->pcov_current_user();
		$query   = $request->get_query_params();
		$post_id = self::pcov_positive( $query['editor_post_id'] ?? null );
		if ( is_wp_error( $entry ) || is_wp_error( $actor ) || array_diff( array_keys( $query ), array( 'editor_post_id', 'page', 'search' ) ) || null === $post_id || ! user_can( $actor['user_id'], 'edit_post', $post_id ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_forbidden', 403 );
		}
		$page   = isset( $query['page'] ) ? self::pcov_positive( $query['page'] ) : 1;
		$result = $this->pcov_directory->pcov_list(
			$actor,
			(int) $request['directory_id'],
			array(
				'page'   => $page,
				'search' => $query['search'] ?? '',
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::pcov_response(
			array(
				'items'       => array_map(
					static fn( array $row ): array => array(
						'id'    => $row['id'],
						'label' => $row['name'],
					),
					$result['items']
				),
				'total_pages' => $result['total_pages'],
				'page'        => $page,
			)
		);
	}
}
