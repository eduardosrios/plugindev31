<?php
/**
 * Explicit construction of the implemented application surfaces.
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
 * Wires concrete services without accepting request-selected dependencies.
 *
 * @since 0.1.0
 */
final class Pcov_Application {
	/**
	 * Current protected configuration repository.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressDefinitionRepository
	 */
	private Pcov_WordPressDefinitionRepository $pcov_definitions;

	/**
	 * One authority issuer shared by all request services.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;

	/**
	 * Common native-capability and saved-access policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressPolicy
	 */
	private Pcov_WordPressPolicy $pcov_policy;

	/**
	 * Durable finite authority shared with the actual notification module.
	 *
	 * @since 0.1.0
	 * @var Pcov_NotificationAuthority
	 */
	private Pcov_NotificationAuthority $pcov_notification_authority;

	/**
	 * Current configured notification services and owner transports.
	 *
	 * @since 0.1.0
	 * @var Pcov_NotificationModule|null
	 */
	private ?Pcov_NotificationModule $pcov_notifications = null;

	/**
	 * Prevents repeated application hook registration.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private bool $pcov_registered = false;

	/**
	 * Actual request-scoped private asset authority.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressAssetService|null
	 */
	private ?Pcov_WordPressAssetService $pcov_assets = null;

	/**
	 * Fixed authenticated media transport.
	 *
	 * @since 0.1.0
	 * @var Pcov_MediaRoutes
	 */
	private Pcov_MediaRoutes $pcov_media_routes;

	/**
	 * Current authenticated member progress and rendering transport.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormRoutes
	 */
	private Pcov_FormRoutes $pcov_form_routes;

	/**
	 * Explicit authenticated content transport.
	 *
	 * @since 0.1.0
	 * @var Pcov_ContentRoutes
	 */
	private Pcov_ContentRoutes $pcov_content_routes;

	/**
	 * Actual finite native administration bridge.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressNativeBridge
	 */
	private Pcov_WordPressNativeBridge $pcov_native;

	/**
	 * Fresh saved portal navigation.
	 *
	 * @since 0.1.0
	 * @var Pcov_Navigation
	 */
	private Pcov_Navigation $pcov_navigation;

	/**
	 * Actual scoped portal shell.
	 *
	 * @since 0.1.0
	 * @var Pcov_Shell
	 */
	private Pcov_Shell $pcov_shell;

	/**
	 * Actual fixed native placement service.
	 *
	 * @since 0.1.0
	 * @var Pcov_PlacementService
	 */
	private Pcov_PlacementService $pcov_placements;

	/**
	 * Ordinary backend navigation and recovery.
	 *
	 * @since 0.1.0
	 * @var Pcov_BackendRestriction
	 */
	private Pcov_BackendRestriction $pcov_backend;


	/**
	 * Constructs only available self-hosted services with fixed dependencies.
	 *
	 * @since 0.1.0
	 * @param \wpdb $database Current site's verified native connection.
	 */
	public function __construct( \wpdb $database ) {
		$this->pcov_definitions            = new Pcov_WordPressDefinitionRepository( $database, array( 'notifications' => Pcov_NativeMail::pcov_secret_keys() ) );
		$this->pcov_notification_authority = new Pcov_NotificationAuthority( $database, $this->pcov_definitions );
		$this->pcov_actors                 = new Pcov_WordPressActorResolver( null, null, array( $this->pcov_notification_authority, 'pcov_job' ) );
		$this->pcov_notification_authority->pcov_set_actors( $this->pcov_actors );
		$this->pcov_policy        = new Pcov_WordPressPolicy(
			$this->pcov_actors,
			$this->pcov_definitions,
			Pcov_Operations::pcov_keys(),
			array( $this, 'pcov_resource_facts' ),
			null,
			array( $this, 'pcov_protected_posts' )
		);
		$pcov_forms               = new Pcov_WordPressFormService( $this->pcov_definitions, $this->pcov_policy );
		$pcov_operations          = new Pcov_WordPressOperationRepository( $database );
		$this->pcov_notifications = new Pcov_NotificationModule(
			$database,
			$this->pcov_definitions,
			$pcov_operations,
			$this->pcov_actors,
			$this->pcov_policy,
			array( $this->pcov_notification_authority, 'pcov_context' ),
			array( $this->pcov_notification_authority, 'pcov_worker_actor' )
		);
		$this->pcov_assets        = new Pcov_WordPressAssetService( $this->pcov_policy, $pcov_forms, new Pcov_WordPressAssetRepository( $database ), $pcov_operations );
		$pcov_forms->pcov_set_asset_service( $this->pcov_assets );
		$pcov_rich_media         = new Pcov_RichMedia( $this->pcov_assets, $pcov_forms, $this->pcov_policy );
		$this->pcov_media_routes = new Pcov_MediaRoutes( $this->pcov_actors, $pcov_forms, $this->pcov_definitions, $this->pcov_policy, $this->pcov_assets, $pcov_rich_media );
		$pcov_media_picker       = new Pcov_MediaPicker( $this->pcov_assets, $pcov_forms, $this->pcov_policy, array( $this->pcov_media_routes, 'pcov_config' ) );
		$pcov_workflow           = new Pcov_WordPressWorkflowRules( $this->pcov_policy );
		$pcov_content            = new Pcov_WordPressContentService( $this->pcov_policy, $pcov_forms, $this->pcov_definitions, $pcov_operations, $pcov_workflow, $this->pcov_assets, null, null, new Pcov_ContentIndex( $database ) );
		$pcov_progress           = new Pcov_FormProgress( $pcov_forms );
		$pcov_preview            = new Pcov_FormPreview( $pcov_forms );
		$this->pcov_form_routes  = new Pcov_FormRoutes( $this->pcov_actors, $pcov_forms, $this->pcov_definitions, $this->pcov_policy, $pcov_progress, $pcov_preview );
		$pcov_runtime            = new Pcov_FormRuntime(
			$this->pcov_actors,
			$this->pcov_policy,
			$pcov_forms,
			$this->pcov_definitions,
			$pcov_content,
			$pcov_progress,
			$pcov_preview,
			array(
				'media'              => array( $pcov_media_picker, 'pcov_render' ),
				'rich_media'         => array( $pcov_media_picker, 'pcov_render_rich' ),
				'progress_transport' => array( $this->pcov_form_routes, 'pcov_progress_config' ),
				'preview_transport'  => array( $this->pcov_form_routes, 'pcov_preview_config' ),
				'refresh_transport'  => array( $this->pcov_form_routes, 'pcov_refresh_config' ),
			),
			$pcov_operations
		);
		$this->pcov_form_routes->pcov_set_runtime( $pcov_runtime );
		$this->pcov_content_routes = new Pcov_ContentRoutes( $this->pcov_actors, $pcov_forms, $this->pcov_definitions, $this->pcov_policy, $pcov_content, $pcov_runtime );
		$this->pcov_backend        = new Pcov_BackendRestriction( $this->pcov_actors, $this->pcov_policy, $this->pcov_definitions, array( $this, 'pcov_portal_destination' ), array( $this, 'pcov_native_continuation' ) );
		$pcov_registry             = new Pcov_ScreenRegistry();
		$pcov_native_context       = new Pcov_NativeContext( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, array( $this, 'pcov_protected_posts' ) );
		$this->pcov_native         = new Pcov_WordPressNativeBridge(
			$pcov_registry,
			new Pcov_BridgePolicy( $this->pcov_policy, $pcov_registry ),
			array( $this->pcov_actors, 'pcov_current_user' ),
			array( $pcov_native_context, 'pcov_read' ),
			array(
				'child_script' => PCOV_URL . 'assets/js/pcov-admin-child.js',
				'child_style'  => PCOV_URL . 'assets/css/pcov-admin-child.css',
				'version'      => PCOV_VERSION,
			),
			array( $this->pcov_backend, 'pcov_evaluate' )
		);
		$this->pcov_navigation     = new Pcov_Navigation( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, array(), $this->pcov_native, array( $this->pcov_native, 'pcov_can_resolve' ) );
		$this->pcov_shell          = new Pcov_Shell( $this->pcov_navigation, new Pcov_Appearance( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy ), new Pcov_Context() );
		$pcov_placement_providers  = new Pcov_PlacementProviders( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, $this->pcov_shell, $pcov_runtime );
		$this->pcov_placements     = new Pcov_PlacementService(
			array( $pcov_placement_providers, 'pcov_actor' ),
			array( $pcov_placement_providers, 'pcov_selection' ),
			array( $pcov_placement_providers, 'pcov_catalog' ),
			array( $pcov_placement_providers, 'pcov_editor_authorize' ),
			array(
				'portal' => array( $pcov_placement_providers, 'pcov_render_portal' ),
				'form'   => array( $pcov_placement_providers, 'pcov_render_form' ),
			),
			array(
				'portal' => array( $pcov_placement_providers, 'pcov_preview_portal' ),
				'form'   => array( $pcov_placement_providers, 'pcov_preview_form' ),
			)
		);
	}

	/**
	 * Registers the implemented owner settings surface once.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		if ( $this->pcov_registered ) {
			return;
		}
		$this->pcov_registered = true;
		$pcov_settings         = new Pcov_AdminSettings( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy );
		$pcov_admin            = new Pcov_Admin(
			$pcov_settings,
			array(
				'notifications'   => array( $this, 'pcov_notification_screen' ),
				'email-transport' => array( $this, 'pcov_notification_screen' ),
				'delivery'        => array( $this, 'pcov_notification_screen' ),
			)
		);
		$pcov_admin->pcov_register();
		$this->pcov_notifications->pcov_register();
		if ( is_wp_error( Pcov_Lifecycle::pcov_schedule_notifications() ) ) {
			$this->pcov_notifications->pcov_warning( 'pcov_notification_worker_unconfigured' );
		}
		add_action( 'rest_api_init', array( $this->pcov_content_routes, 'pcov_register' ) );
		add_action( 'rest_api_init', array( $this->pcov_media_routes, 'pcov_register' ) );
		add_action( 'rest_api_init', array( $this->pcov_form_routes, 'pcov_register' ) );
		$this->pcov_native->pcov_register();
		$this->pcov_backend->pcov_register();
		add_action( 'wp_enqueue_scripts', array( $this, 'pcov_register_portal_assets' ) );
		( new Pcov_Shortcodes( $this->pcov_placements ) )->pcov_register();
		( new Pcov_Blocks( $this->pcov_placements, PCOV_PATH, PCOV_URL, PCOV_VERSION ) )->pcov_register();
	}

	/**
	 * Renders fixed current notification destinations inside the owned admin frame.
	 *
	 * @since 0.1.0
	 * @param array $view Current server-selected frame destination.
	 */
	public function pcov_notification_screen( array $view ): void {
		$surfaces = array(
			'notifications'   => 'templates',
			'email-transport' => 'transport',
			'delivery'        => 'delivery',
		);
		$key      = $view['key'] ?? null;
		if ( ! is_string( $key ) || ! isset( $surfaces[ $key ] ) || null === $this->pcov_notifications ) {
			return;
		}
		$selected    = filter_input( INPUT_GET, 'template_id', FILTER_UNSAFE_RAW );
		$template_id = null;
		if ( 'notifications' === $key && null !== $selected ) {
			if ( ! is_string( $selected ) || 1 !== preg_match( '/^[1-9][0-9]{0,15}$/D', $selected ) || (float) $selected > 9007199254740991 ) {
				echo '<div role="alert"><p>' . esc_html__( 'Choose a current saved notification template.', 'portalcove' ) . '</p></div>';
				return;
			}
			$template_id = (int) $selected;
		}
		$html = $this->pcov_notifications->pcov_render( $surfaces[ $key ], $template_id );
		if ( is_wp_error( $html ) ) {
			echo '<div role="alert"><p>' . esc_html( $html->get_error_message() ) . '</p></div>';
			return;
		}
		echo wp_kses( $html, Pcov_Shell::pcov_allowed_html() );
	}

	/**
	 * Reads finite persisted domain facts through the actual owning service.
	 *
	 * @since 0.1.0
	 * @param string $operation Registered operation.
	 * @param array  $target Trusted exact resource envelope.
	 * @param array  $actor Request-resolved current actor.
	 * @return array|\WP_Error Current authorized domain facts or unavailable failure.
	 */
	public function pcov_resource_facts( string $operation, array $target, array $actor ): array|\WP_Error {
		if ( 'notification' === ( $target['kind'] ?? null ) && 'email' === ( $target['type'] ?? null ) && null !== $this->pcov_notifications ) {
			return $this->pcov_notifications->pcov_policy_facts( $operation, $target, $actor );
		}
		if ( 'asset' === ( $target['kind'] ?? null ) && null !== $this->pcov_assets ) {
			return $this->pcov_assets->pcov_policy_facts( $operation, $target, $actor );
		}
		return new \WP_Error( 'pcov_dependency_unavailable', __( 'This operation is waiting for its current resource connection.', 'portalcove' ), array( 'status' => 503 ) );
	}

	/**
	 * Resolves actual assigned portal and native system pages before content access.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Positive protected page IDs or a configuration failure.
	 */
	public function pcov_protected_posts(): array|\WP_Error {
		$pcov_general = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $pcov_general ) ) {
			return $pcov_general;
		}
		$pcov_ids = array();
		foreach ( array( 'portal_page_id', 'login_page_id', 'registration_page_id', 'password_reset_page_id' ) as $pcov_key ) {
			$pcov_id = $pcov_general['values'][ $pcov_key ] ?? 0;
			if ( ! is_int( $pcov_id ) || $pcov_id < 0 || $pcov_id > 9007199254740991 ) {
				return new \WP_Error( 'pcov_configuration_unavailable', __( 'Review the configured portal pages before continuing.', 'portalcove' ), array( 'status' => 503 ) );
			}
			if ( $pcov_id > 0 ) {
				$pcov_ids[] = $pcov_id;
			}
		}
		foreach ( array( 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy' ) as $pcov_option ) {
			$pcov_value = get_option( $pcov_option, 0 );
			if ( is_int( $pcov_value ) && $pcov_value > 0 && $pcov_value <= 9007199254740991 ) {
				$pcov_ids[] = $pcov_value;
			} elseif ( is_string( $pcov_value ) && 1 === preg_match( '/^[1-9][0-9]{0,15}$/D', $pcov_value ) && (float) $pcov_value <= 9007199254740991 ) {
				$pcov_ids[] = (int) $pcov_value;
			}
		}
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $pcov_name ) {
				$pcov_id = wc_get_page_id( $pcov_name );
				if ( is_int( $pcov_id ) && $pcov_id > 0 ) {
					$pcov_ids[] = $pcov_id;
				}
			}
		}
		return array_values( array_unique( $pcov_ids ) );
	}

	/**
	 * Registers local portal assets without enqueuing them on unrelated pages.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register_portal_assets(): void {
		wp_register_script( 'pcov-admin-parent', PCOV_URL . 'assets/js/pcov-admin-parent.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		wp_set_script_translations( 'pcov-admin-parent', 'portalcove', PCOV_PATH . 'languages' );
	}

	/**
	 * Returns an actually accessible configured portal for backend recovery.
	 *
	 * @since 0.1.0
	 * @param array $actor Fresh current server actor.
	 * @return array|\WP_Error Actual local destination and usable state.
	 */
	public function pcov_portal_destination( array $actor ): array|\WP_Error {
		$general = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $general ) ) {
			return $general; }
		$id   = $general['values']['portal_page_id'] ?? 0;
		$page = is_int( $id ) && $id > 0 ? get_post( $id ) : null;
		$url  = $page instanceof \WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password ? get_permalink( $page ) : false;
		if ( ! is_string( $url ) || ! Pcov_Context::pcov_local_url( $url ) ) {
			return array(
				'url'    => home_url( '/' ),
				'usable' => false,
			);
		}
		$ids = array();
		if ( preg_match_all( '/' . get_shortcode_regex( array( 'pcov_portal' ) ) . '/s', $page->post_content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				if ( '[' === $match[1] || ']' === $match[6] ) {
					continue; }
				$attributes = shortcode_parse_atts( $match[3] );
				$value      = is_array( $attributes ) ? ( $attributes['id'] ?? null ) : null;
				if ( is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]{0,15}$/D', $value ) && (float) $value <= 9007199254740991 ) {
					$ids[] = (int) $value; }
			}
		}
		$blocks = parse_blocks( $page->post_content );
		while ( $blocks ) {
			$block = array_pop( $blocks );
			if ( 'portalcove/portal' === ( $block['blockName'] ?? null ) && is_int( $block['attrs']['id'] ?? null ) && $block['attrs']['id'] > 0 ) {
				$ids[] = $block['attrs']['id']; }
			foreach ( $block['innerBlocks'] ?? array() as $inner ) {
				$blocks[] = $inner; }
		}
		foreach ( array_unique( $ids ) as $dashboard_id ) {
			$definition = $this->pcov_definitions->pcov_get_definition( 'dashboard', $dashboard_id );
			if ( is_wp_error( $definition ) ) {
				return $definition; }
			if ( ! is_array( $definition ) || 'enabled' !== $definition['state'] ) {
				continue; }
			$decision = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_definition_read',
				array(
					'kind'     => 'definition',
					'type'     => 'dashboard',
					'id'       => $dashboard_id,
					'revision' => $definition['revision'],
				),
				array( 'portal' => true )
			);
			if ( ! is_wp_error( $decision ) ) {
				return array(
					'url'    => $url,
					'usable' => true,
				); }
		}
		return array(
			'url'    => $url,
			'usable' => false,
		);
	}

	/**
	 * Verifies actual native continuation through current bridge policy.
	 *
	 * @since 0.1.0
	 * @param array $actor Shared resolver-issued actor.
	 * @param array $request Trusted script/method classification.
	 * @return bool Whether this exact native request is presently authorized.
	 */
	public function pcov_native_continuation( array $actor, array $request ): bool {
		$query = filter_input_array( INPUT_GET, FILTER_UNSAFE_RAW );
		$body  = filter_input_array( INPUT_POST, FILTER_UNSAFE_RAW );
		$query = is_array( $query ) ? map_deep( $query, 'sanitize_text_field' ) : array();
		$body  = is_array( $body ) ? map_deep( $body, 'sanitize_text_field' ) : array();
		foreach ( array_intersect( array_keys( $query ), array_keys( $body ) ) as $key ) {
			if ( $query[ $key ] !== $body[ $key ] ) {
				return false; }
		}
		$result = $this->pcov_native->pcov_authorize_request(
			$actor,
			array(
				'transport' => 'admin',
				'path'      => $request['script'] ?? '',
				'method'    => $request['method'] ?? '',
				'params'    => array_replace( $query, $body ),
			)
		);
		return ! is_wp_error( $result );
	}
}
