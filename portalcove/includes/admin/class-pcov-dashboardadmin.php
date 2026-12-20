<?php
/**
 * Owner dashboard configuration through the existing Navigation writer.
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
 * Supplies protected owner listing, editing and finite browser transport.
 *
 * @since 0.1.0
 */
final class Pcov_DashboardAdmin {
	/**
	 * Current protected documents.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current request actor issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Fresh configured-owner policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Sole dashboard writer and identity validator.
	 *
	 * @since 0.1.0
	 * @var Pcov_Navigation
	 */
	private Pcov_Navigation $pcov_navigation;
	/**
	 * Actual finite native classifier, without frame allocation.
	 *
	 * @since 0.1.0
	 * @var Pcov_ScreenRegistry
	 */
	private Pcov_ScreenRegistry $pcov_registry;
	/**
	 * Presentation metadata for the same trusted renderer registrations.
	 *
	 * @since 0.1.0
	 * @var array<string,array{label:string,protected:bool}>
	 */
	private array $pcov_panels;
	/**
	 * Binds real services; presentation metadata contains no executable callbacks.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Protected current documents.
	 * @param Pcov_ActorResolver        $actors Same request actor issuer.
	 * @param Pcov_Policy               $policy Current configured-owner policy.
	 * @param Pcov_Navigation           $navigation Existing sole dashboard writer.
	 * @param Pcov_ScreenRegistry       $registry Actual finite native classifier.
	 * @param array                     $panels Same registered renderer keys with label and protected metadata.
	 * @throws \InvalidArgumentException When trusted presentation metadata is invalid.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_Navigation $navigation, Pcov_ScreenRegistry $registry, array $panels ) {
		foreach ( $panels as $key => $panel ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $key ) || ! is_array( $panel ) || array_diff( array_keys( $panel ), array( 'label', 'protected' ) ) || ! is_string( $panel['label'] ?? null ) || '' === trim( $panel['label'] ) || ! is_bool( $panel['protected'] ?? null ) ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove dashboard editor registration.' );
			}
		}
		$this->pcov_definitions = $definitions;
		$this->pcov_actors      = $actors;
		$this->pcov_policy      = $policy;
		$this->pcov_navigation  = $navigation;
		$this->pcov_registry    = $registry;
		$this->pcov_panels      = $panels;
	}
	/**
	 * Lists actual currently permitted dashboards, including disabled starters.
	 *
	 * @since 0.1.0
	 * @param int $page Positive collection page, default one.
	 * @return array|\WP_Error Current policy-scoped page or refusal.
	 */
	public function pcov_list( int $page = 1 ): array|\WP_Error {
		$authority = $this->pcov_authorize( 'pcov_definition_read', null, null );
		if ( is_wp_error( $authority ) ) {
			return $authority;
		}
		return $this->pcov_definitions->pcov_list_definitions(
			'dashboard',
			$authority['decision']['scope'] ?? array(),
			array(
				'page'     => $page,
				'per_page' => 20,
			)
		);
	}
	/**
	 * Opens an actual saved dashboard, or a private unsaved disabled candidate.
	 *
	 * @since 0.1.0
	 * @param int|null $id Actual saved identity, or null for new.
	 * @return array|\WP_Error Current definition or safe refusal.
	 */
	public function pcov_open( ?int $id = null ): array|\WP_Error {
		if ( null !== $id && ( $id < 1 || $id > 9007199254740991 ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$authority = $this->pcov_authorize( 'pcov_definition_read', $id, null );
		if ( is_wp_error( $authority ) ) {
			return $authority;
		}
		if ( null === $id ) {
			return array(
				'kind'           => 'dashboard',
				'id'             => null,
				'revision'       => null,
				'schema_version' => 1,
				'state'          => 'disabled',
				'payload'        => array(
					'title'      => __( 'New dashboard', 'portalcove' ),
					'layout'     => 'sidebar',
					'shell'      => 'contained',
					'home_panel' => null,
					'panels'     => array(),
					'access'     => array(
						'audience' => array(
							'authentication' => 'logged_in',
							'roles'          => array(),
							'user_ids'       => array( $authority['actor']['user_id'] ),
						),
						'plan_ids' => array(),
					),
				),
			);
		}
		$saved = $this->pcov_definitions->pcov_get_definition( 'dashboard', $id );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( null === $saved ) {
			return self::pcov_error( 'pcov_dashboard_missing', 404 );
		}
		if ( 1 !== ( $saved['schema_version'] ?? null ) || ! is_int( $saved['revision'] ?? null ) || ! is_array( $saved['payload'] ?? null ) ) {
			return self::pcov_error( 'pcov_storage_corrupt', 503 );
		}
		$checked = $this->pcov_navigation->pcov_validate( $saved['payload'] );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$authority = $this->pcov_authorize( 'pcov_definition_read', $id, $saved['revision'] );
		return is_wp_error( $authority ) ? $authority : $saved;
	}
	/**
	 * Saves exact identity/revision using Navigation, preserving unexposed state.
	 *
	 * @since 0.1.0
	 * @param array  $input Exact id, expected_revision, state, payload and action_nonce.
	 * @param string $rest_nonce Native current wp_rest nonce.
	 * @return array|\WP_Error Actual persisted envelope or truthful refusal.
	 */
	public function pcov_save( array $input, string $rest_nonce ): array|\WP_Error {
		if ( ! is_string( $input['action_nonce'] ?? null ) || ! wp_verify_nonce( $rest_nonce, 'wp_rest' ) || ! wp_verify_nonce( $input['action_nonce'], 'pcov_dashboard_save' ) ) {
			return self::pcov_error( 'pcov_dashboard_session', 403 );
		}
		if ( 5 !== count( $input ) || array_diff( array_keys( $input ), array( 'id', 'expected_revision', 'state', 'payload', 'action_nonce' ) ) || ! array_key_exists( 'id', $input ) || ! array_key_exists( 'expected_revision', $input ) || ( null !== $input['id'] && ( ! is_int( $input['id'] ) || $input['id'] < 1 || $input['id'] > 9007199254740991 ) ) || ( null === $input['id'] ? null !== $input['expected_revision'] : ( ! is_int( $input['expected_revision'] ) || $input['expected_revision'] < 1 ) ) || ! is_array( $input['payload'] ?? null ) || ! is_string( $input['action_nonce'] ) || ! in_array( $input['state'] ?? null, array( 'draft', 'enabled', 'disabled' ), true ) ) {
			return self::pcov_error( 'pcov_invalid_request', 422 );
		}
		$authority = $this->pcov_authorize( 'pcov_definition_save', $input['id'], $input['expected_revision'] );
		if ( is_wp_error( $authority ) ) {
			return $authority;
		}
		$previous = $this->pcov_open( $input['id'] );
		if ( is_wp_error( $previous ) ) {
			return $previous;
		}
		if ( $previous['revision'] !== $input['expected_revision'] ) {
			return self::pcov_error( 'pcov_revision_conflict', 409 );
		}
		$payload = $input['payload'];
		if ( array_diff( array_keys( $payload ), array( 'title', 'access', 'layout', 'shell', 'home_panel', 'panels' ) ) || ( isset( $payload['panels'] ) && ( ! is_array( $payload['panels'] ) || ! array_is_list( $payload['panels'] ) ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', 422 );
		}
		$payload = array_replace( $previous['payload'], $payload );
		$payload = $this->pcov_navigation->pcov_validate( $payload, $previous['payload'] );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}
		$access = $this->pcov_check_access( $payload['access'] );
		if ( is_wp_error( $access ) ) {
			return $access;
		}
		$old_panels = array_column( $previous['payload']['panels'], null, 'id' );
		foreach ( $payload['panels'] as $index => $panel ) {
			if ( ! is_array( $panel ) || ! is_array( $panel['destination'] ?? null ) || ! is_string( $panel['id'] ?? null ) ) {
				return self::pcov_error( 'pcov_invalid_request', 422 );
			}
			$access = $this->pcov_check_access( $panel['access'] ?? array() );
			if ( is_wp_error( $access ) ) {
				return $access;
			}
			$destination = $this->pcov_check_destination( $panel['destination'], $old_panels[ $panel['id'] ]['destination'] ?? array() );
			if ( is_wp_error( $destination ) ) {
				return $destination;
			}
			$payload['panels'][ $index ]['destination'] = $destination;
		}
		return $this->pcov_navigation->pcov_save( $input['id'], $payload, $input['expected_revision'], $input['state'], $input['action_nonce'] );
	}
	/**
	 * Provides actual labels and nonsecret finite choices after owner authorization.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Actual current choices or refusal.
	 */
	public function pcov_choices(): array|\WP_Error {
		$authority = $this->pcov_authorize( 'pcov_definition_read', null, null );
		if ( is_wp_error( $authority ) ) {
			return $authority;
		}
		$roles = array();
		foreach ( wp_roles()->roles as $key => $role ) {
			$roles[ $key ] = translate_user_role( $role['name'] );
		}
		$pages = array();
		foreach ( get_pages(
			array(
				'post_status' => 'publish',
				'sort_column' => 'post_title',
			)
		) as $page ) {
			if ( $page instanceof \WP_Post && '' === $page->post_password && current_user_can( 'edit_post', $page->ID ) ) {
				$pages[ $page->ID ] = $page->post_title;
			}
		}
		$forms = $this->pcov_related( 'form', $authority['actor'] );
		$plans = $this->pcov_related( 'plan', $authority['actor'] );
		if ( is_wp_error( $forms ) || is_wp_error( $plans ) ) {
			return is_wp_error( $forms ) ? $forms : $plans;
		}
		$types = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			if ( ! str_starts_with( $type->name, 'pcov_' ) && ! str_starts_with( $type->name, 'wp_' ) && ! in_array( $type->name, array( 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset' ), true ) ) {
				$types[ $type->name ] = $type->labels->name;
			}
		}
		$taxonomies = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $taxonomy ) {
			if ( ! str_starts_with( $taxonomy->name, 'pcov_' ) && ! str_starts_with( $taxonomy->name, 'wp_' ) ) {
				$taxonomies[ $taxonomy->name ] = $taxonomy->labels->name;
			}
		}
		return array(
			'panels'     => $this->pcov_panels,
			'roles'      => $roles,
			'pages'      => $pages,
			'forms'      => $forms,
			'plans'      => $plans,
			'post_types' => $types,
			'taxonomies' => $taxonomies,
			'native'     => self::pcov_native_choices(),
		);
	}
	/**
	 * Registers only the protected JSON save command.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		register_rest_route(
			'portalcove/v1',
			'/dashboards/save',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'pcov_permission' ),
				'callback'            => array( $this, 'pcov_handle' ),
			)
		);
	}
	/**
	 * Requires an actual native current session and wp_rest nonce.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current native request.
	 * @return true|\WP_Error Current session permission.
	 */
	public function pcov_permission( \WP_REST_Request $request ): true|\WP_Error {
		if ( ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_dashboard_session', 403 );
		}
		$authority = $this->pcov_authorize( 'pcov_definition_read', null, null );
		return is_wp_error( $authority ) ? $authority : true;
	}
	/**
	 * Decodes actual strict JSON and delegates to the same checked writer path.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current authenticated native request.
	 * @return \WP_REST_Response|\WP_Error Actual saved envelope or refusal.
	 */
	public function pcov_handle( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$permission = $this->pcov_permission( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( ! $request->is_json_content_type() ) {
			return self::pcov_error( 'pcov_json_required', 415 );
		}
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$result = $this->pcov_save( $body, $request->get_header( 'X-WP-Nonce' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = new \WP_REST_Response( $result, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}
	/**
	 * Renders the current list or real saved dashboard inside the existing frame.
	 *
	 * @since 0.1.0
	 * @param array $frame Current finite admin destination.
	 */
	public function pcov_screen( array $frame ): void {
		if ( 'dashboards' !== ( $frame['key'] ?? null ) ) {
			$this->pcov_notice( self::pcov_error( 'pcov_invalid_request', 400 ) );
			return;
		}
		$raw = filter_input( INPUT_GET, 'dashboard_id', FILTER_DEFAULT );
		if ( null === $raw ) {
			$page = filter_input( INPUT_GET, 'pcov_page', FILTER_VALIDATE_INT );
			$list = $this->pcov_list( null === $page ? 1 : ( is_int( $page ) ? $page : 0 ) );
			if ( is_wp_error( $list ) ) {
				$this->pcov_notice( $list );
				return;
			}
			require_once PCOV_PATH . 'admin/dashboards.php';
			pcov_render_dashboard_list( $list );
			return;
		}
		$id = 'new' === $raw ? null : $this->pcov_registry->pcov_id( $raw );
		if ( null === $id && 'new' !== $raw ) {
			$this->pcov_notice( self::pcov_error( 'pcov_invalid_request', 400 ) );
			return;
		}
		$definition = $this->pcov_open( $id );
		$choices    = is_wp_error( $definition ) ? $definition : $this->pcov_choices();
		if ( is_wp_error( $choices ) ) {
			$this->pcov_notice( $choices );
			return;
		}
		wp_enqueue_script( 'pcov-dashboard-editor', PCOV_URL . 'assets/js/pcov-dashboard-editor.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		wp_set_script_translations( 'pcov-dashboard-editor', 'portalcove' );
		wp_enqueue_style( 'pcov-dashboard-editor', PCOV_URL . 'assets/css/pcov-dashboard-editor.css', array(), PCOV_VERSION );
		require_once PCOV_PATH . 'admin/dashboard-editor.php';
		pcov_render_dashboard_editor(
			array(
				'definition'    => $definition,
				'choices'       => $choices,
				'url'           => rest_url( 'portalcove/v1/dashboards/save' ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'action_nonce'  => wp_create_nonce( 'pcov_dashboard_save' ),
				'owner_user_id' => get_current_user_id(),
			)
		);
	}
	/**
	 * Builds actual edit links for existing starters and saved identities.
	 *
	 * @since 0.1.0
	 * @param int|null $id Actual dashboard ID, or null for new.
	 * @return string Current owner editor URL.
	 */
	public static function pcov_edit_url( ?int $id = null ): string {
		return add_query_arg( 'dashboard_id', $id ?? 'new', Pcov_AdminNavigation::pcov_url( 'dashboards' ) );
	}
	/**
	 * Supplies the exact native surfaces and finite editable parameter names.
	 *
	 * @since 0.1.0
	 * @return array<string,array{label:string,params:array<string,string>}>
	 */
	public static function pcov_native_choices(): array {
		$labels     = array(
			'posts'          => __( 'Posts', 'portalcove' ),
			'post-editor'    => __( 'Post editor', 'portalcove' ),
			'new-post'       => __( 'Add post', 'portalcove' ),
			'revisions'      => __( 'Revisions', 'portalcove' ),
			'media'          => __( 'Media library', 'portalcove' ),
			'upload'         => __( 'Upload media', 'portalcove' ),
			'attachment'     => __( 'Attachment editor', 'portalcove' ),
			'terms'          => __( 'Terms', 'portalcove' ),
			'term'           => __( 'Term editor', 'portalcove' ),
			'comments'       => __( 'Comments', 'portalcove' ),
			'comment'        => __( 'Comment editor', 'portalcove' ),
			'users'          => __( 'Users', 'portalcove' ),
			'new-user'       => __( 'Add user', 'portalcove' ),
			'user'           => __( 'User editor', 'portalcove' ),
			'profile'        => __( 'My Profile', 'portalcove' ),
			'menus'          => __( 'Menus', 'portalcove' ),
			'widgets'        => __( 'Widgets', 'portalcove' ),
			'general'        => __( 'General settings', 'portalcove' ),
			'plugins'        => __( 'Plugins', 'portalcove' ),
			'plugin-install' => __( 'Install plugins', 'portalcove' ),
			'themes'         => __( 'Themes', 'portalcove' ),
			'theme-install'  => __( 'Install themes', 'portalcove' ),
			'import'         => __( 'Import', 'portalcove' ),
			'importers'      => __( 'Importers', 'portalcove' ),
			'export'         => __( 'Export', 'portalcove' ),
		);
		$parameters = array(
			'posts'       => array( 'post_type' => 'post_type' ),
			'new-post'    => array( 'post_type' => 'post_type' ),
			'post-editor' => array( 'post' => 'id' ),
			'revisions'   => array( 'revision' => 'id' ),
			'attachment'  => array( 'post' => 'id' ),
			'terms'       => array(
				'taxonomy'  => 'taxonomy',
				'post_type' => 'post_type',
			),
			'term'        => array(
				'tag_ID'   => 'id',
				'taxonomy' => 'taxonomy',
			),
			'comment'     => array( 'c' => 'id' ),
			'user'        => array( 'user_id' => 'id' ),
			'menus'       => array( 'menu' => 'id' ),
		);
		$result     = array();
		foreach ( $labels as $key => $label ) {
			$result[ $key ] = array(
				'label'  => $label,
				'params' => $parameters[ $key ] ?? array(),
			);
		}
		return $result;
	}
	/**
	 * Checks actual logged-in owner and current definition policy independently.
	 *
	 * @since 0.1.0
	 * @param string   $operation Current definition operation.
	 * @param int|null $id Actual identity, null for collection/new.
	 * @param int|null $revision Current expected revision, or null for read.
	 * @return array|\WP_Error Actual actor and decision or refusal.
	 */
	private function pcov_authorize( string $operation, ?int $id, ?int $revision ): array|\WP_Error {
		$user_id = get_current_user_id();
		if ( $user_id < 1 || wp_validate_auth_cookie( '', 'logged_in' ) !== $user_id || ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
			return self::pcov_error( 'pcov_dashboard_session', 403 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( ( $actor['user_id'] ?? null ) !== $user_id || ( $actor['key'] ?? null ) !== 'u:' . $user_id ) {
			return self::pcov_error( 'pcov_forbidden', 403 );
		}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => 'dashboard',
				'id'       => $id,
				'revision' => $revision,
			),
			array()
		);
		return is_wp_error( $decision ) ? $decision : array(
			'actor'    => $actor,
			'decision' => $decision,
		);
	}
	/**
	 * Validates selected user/plan references without granting access.
	 *
	 * @since 0.1.0
	 * @param array $access Current proposed finite audience.
	 * @return true|\WP_Error Actual reference validity or refusal.
	 */
	private function pcov_check_access( array $access ): true|\WP_Error {
		foreach ( $access['audience']['user_ids'] ?? array() as $user_id ) {
			if ( ! is_int( $user_id ) || ! get_userdata( $user_id ) ) {
				return self::pcov_error( 'pcov_invalid_audience', 422 );
			}
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		foreach ( $access['plan_ids'] ?? array() as $plan_id ) {
			$plan = is_int( $plan_id ) ? $this->pcov_definitions->pcov_get_definition( 'plan', $plan_id ) : null;
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
			if ( null === $plan ) {
				return self::pcov_error( 'pcov_invalid_audience', 422 );
			}
			$decision = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_definition_read',
				array(
					'kind'     => 'definition',
					'type'     => 'plan',
					'id'       => $plan_id,
					'revision' => $plan['revision'],
				),
				array()
			);
			if ( is_wp_error( $decision ) ) {
				return $decision;
			}
		}
		return true;
	}
	/**
	 * Checks editable destination data and retains unexposed native parameters.
	 *
	 * @since 0.1.0
	 * @param array $destination Submitted finite destination.
	 * @param array $previous Current same-panel destination, not posted authority.
	 * @return array|\WP_Error Checked destination or refusal.
	 */
	private function pcov_check_destination( array $destination, array $previous ): array|\WP_Error {
		if ( 'panel' === ( $destination['type'] ?? null ) && 'content' === ( $destination['key'] ?? null ) ) {
			$form = $this->pcov_definitions->pcov_get_definition( 'form', $destination['form_id'] );
			if ( is_wp_error( $form ) ) {
				return $form;
			}
			if ( null === $form || 'enabled' !== $form['state'] || 'post' !== ( $form['payload']['target']['kind'] ?? null ) ) {
				return self::pcov_error( 'pcov_invalid_destination', 422 );
			}
			$actor = $this->pcov_actors->pcov_current_user();
			if ( is_wp_error( $actor ) ) {
				return $actor;
			}
			$decision = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_definition_read',
				array(
					'kind'     => 'definition',
					'type'     => 'form',
					'id'       => $form['id'],
					'revision' => $form['revision'],
				),
				array()
			);
			return is_wp_error( $decision ) ? $decision : $destination;
		}
		if ( 'native' !== ( $destination['type'] ?? null ) ) {
			return $destination;
		}
		$catalog = self::pcov_native_choices();
		$surface = $destination['surface'] ?? null;
		$params  = $destination['params'] ?? null;
		if ( ! is_string( $surface ) || ! isset( $catalog[ $surface ] ) || ! is_array( $params ) ) {
			return self::pcov_error( 'pcov_invalid_destination', 422 );
		}
		$old = 'native' === ( $previous['type'] ?? null ) && ( $previous['surface'] ?? null ) === $surface ? $previous['params'] : array();
		foreach ( $params as $key => $value ) {
			$kind = $catalog[ $surface ]['params'][ $key ] ?? null;
			if ( null === $kind ) {
				if ( ! array_key_exists( $key, $old ) || $old[ $key ] !== $value ) {
					return self::pcov_error( 'pcov_invalid_destination', 422 );
				}
				continue;
			}
			if ( 'id' === $kind ? ( ! is_int( $value ) || $value < 1 || $value > 9007199254740991 ) : ( ! is_string( $value ) || ( 'post_type' === $kind ? ! post_type_exists( $value ) : ! taxonomy_exists( $value ) ) || str_starts_with( $value, 'pcov_' ) || str_starts_with( $value, 'wp_' ) ) ) {
				return self::pcov_error( 'pcov_invalid_destination', 422 );
			}
		}
		foreach ( $old as $key => $value ) {
			if ( ! isset( $catalog[ $surface ]['params'][ $key ] ) ) {
				$params[ $key ] = $value;
			}
		}
		$classified = $this->pcov_registry->pcov_surface( $surface, $params );
		if ( is_wp_error( $classified ) || ( 'import' !== $surface && true !== ( $classified['read_only'] ?? null ) ) ) {
			return self::pcov_error( 'pcov_invalid_destination', 422 );
		}
		$destination['params'] = $params;
		return $destination;
	}
	/**
	 * Retrieves safe related definition labels under actual current collection policy.
	 *
	 * @since 0.1.0
	 * @param string $kind Existing form or plan document kind.
	 * @param array  $actor Current issued owner actor.
	 * @return array|\WP_Error Actual identifier-to-label map or refusal.
	 */
	private function pcov_related( string $kind, array $actor ): array|\WP_Error {
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_definition_read',
			array(
				'kind'     => 'definition',
				'type'     => $kind,
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$result = array();
		$page   = 1;
		do {
			$list = $this->pcov_definitions->pcov_list_definitions(
				$kind,
				$decision['scope'] ?? array(),
				array(
					'page'     => $page,
					'per_page' => 100,
				)
			);
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list['items'] as $item ) {
				if ( 'form' === $kind && ( 'post' !== ( $item['payload']['target']['kind'] ?? null ) || 'enabled' !== $item['state'] ) ) {
					continue;
				}
				$result[ $item['id'] ] = $item['payload']['name'] ?? $item['payload']['title'] ?? (string) $item['id'];
			}
			++$page;
		} while ( ( $page - 1 ) * 100 < $list['total'] );
		return $result;
	}
	/**
	 * Prints a safe error in the already authorized admin frame.
	 *
	 * @since 0.1.0
	 * @param \WP_Error $error Actual domain failure.
	 */
	private function pcov_notice( \WP_Error $error ): void {
		echo '<div class="pcov-admin__notice pcov-admin__notice--error" role="alert"><p>' . esc_html( $error->get_error_message() ) . '</p></div>';
	}
	/**
	 * Returns safe finite recovery guidance without request or document data.
	 *
	 * @since 0.1.0
	 * @param string $code Stable failure code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Current refusal.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		$message = match ( $code ) {
			'pcov_revision_conflict' => __( 'This dashboard changed elsewhere. Your unsaved edits are preserved. Reload the saved dashboard before applying them again.', 'portalcove' ),
			'pcov_dashboard_session', 'pcov_forbidden' => __( 'Reload Dashboards in an authorized owner session.', 'portalcove' ),
			'pcov_dashboard_missing' => __( 'This dashboard no longer exists. Return to Dashboards to choose a saved item.', 'portalcove' ),
			'pcov_invalid_destination' => __( 'Choose a supported destination and its actual page, form or record. Saved extra options cannot be replaced here.', 'portalcove' ),
			'pcov_invalid_audience' => __( 'Choose existing users and plans for the audience. Empty selectors grant no access.', 'portalcove' ),
			default => __( 'The dashboard could not be loaded or saved. Review the selected values and reload if necessary.', 'portalcove' ),
		};
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
