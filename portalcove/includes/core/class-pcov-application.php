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
	 * Finite owner controls sharing the actual public appearance service.
	 *
	 * @since 0.1.0
	 * @var Pcov_AppearanceSettings
	 */
	private Pcov_AppearanceSettings $pcov_appearance_settings;

	/**
	 * Finite native field integrations under the existing command authority.
	 *
	 * @since 0.1.0
	 * @var Pcov_LocalBindings
	 */
	private Pcov_LocalBindings $pcov_local_bindings;

	/**
	 * Owner controls using the same finite native adapter instances.
	 *
	 * @since 0.1.0
	 * @var Pcov_LocalIntegrationSettings
	 */
	private Pcov_LocalIntegrationSettings $pcov_local_settings;

	/**
	 * Native authenticated transport for selected local field connections.
	 *
	 * @since 0.1.0
	 * @var Pcov_LocalIntegrationRoutes
	 */
	private Pcov_LocalIntegrationRoutes $pcov_local_routes;

	/**
	 * Native comment workflows using the shared current authority.
	 *
	 * @since 0.1.0
	 * @var Pcov_Comments
	 */
	private Pcov_Comments $pcov_comments;

	/**
	 * Actual cookie-bound comment transport.
	 *
	 * @since 0.1.0
	 * @var Pcov_CommentRoutes
	 */
	private Pcov_CommentRoutes $pcov_comment_routes;

	/**
	 * Current finite owner profile mappings.
	 *
	 * @var Pcov_ProfileSettings
	 */
	private Pcov_ProfileSettings $pcov_profile_settings;

	/**
	 * Native protected profile mapping transport.
	 *
	 * @var Pcov_ProfileSettingsRoutes
	 */
	private Pcov_ProfileSettingsRoutes $pcov_profile_settings_routes;

	/**
	 * Current dashboard-bound self and delegated profile navigation.
	 *
	 * @var Pcov_ProfilePortal
	 */
	private Pcov_ProfilePortal $pcov_profile_portal;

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
	 * Owner inspection and separately audited interrupted-save decisions.
	 *
	 * @since 0.1.0
	 * @var Pcov_ReconciliationRoutes
	 */
	private Pcov_ReconciliationRoutes $pcov_reconciliation_routes;

	/**
	 * Actual finite setup, health and administrator diagnostics.
	 *
	 * @since 0.1.0
	 * @var Pcov_ToolsModule
	 */
	private Pcov_ToolsModule $pcov_tools;

	/**
	 * Current safe configuration export and inspection authority.
	 *
	 * @since 0.1.0
	 * @var Pcov_Export
	 */
	private Pcov_Export $pcov_exporter;

	/**
	 * Explicit authenticated configuration portability transport.
	 *
	 * @since 0.1.0
	 * @var Pcov_PortabilityRoutes
	 */
	private Pcov_PortabilityRoutes $pcov_portability_routes;

	/**
	 * Actual owner form editor and protected save transport.
	 *
	 * @since 0.1.0
	 * @var Pcov_BuilderModule
	 */
	private Pcov_BuilderModule $pcov_builder_module;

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
	 * Actual owner dashboard editor, using the existing Navigation writer.
	 *
	 * @since 0.1.0
	 * @var Pcov_DashboardAdmin
	 */
	private Pcov_DashboardAdmin $pcov_dashboard_admin;
	/**
	 * Current-product Instructions and original starter controls.
	 *
	 * @since 0.1.0
	 * @var Pcov_Instructions
	 */
	private Pcov_Instructions $pcov_instructions;
	/**
	 * Authenticated explicit original starter command transport.
	 *
	 * @since 0.1.0
	 * @var Pcov_StarterRoutes
	 */
	private Pcov_StarterRoutes $pcov_starter_routes;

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
	 * Actual account admission and native credential workflows.
	 *
	 * @var Pcov_AccountModule
	 */
	private Pcov_AccountModule $pcov_accounts;

	/**
	 * Actual self and delegated profile composition.
	 *
	 * @var Pcov_ProfileModule
	 */
	private Pcov_ProfileModule $pcov_profiles;
	/**
	 * Current saved public viewing rules.
	 *
	 * @since 0.1.0
	 * @var Pcov_ContentVisibility
	 */
	private Pcov_ContentVisibility $pcov_visibility;
	/**
	 * Actual read-only public field composition.
	 *
	 * @since 0.1.0
	 * @var Pcov_OutputModule
	 */
	private Pcov_OutputModule $pcov_output_module;
	/**
	 * Current saved directory service.
	 *
	 * @var Pcov_Directory
	 */
	private Pcov_Directory $pcov_directory;
	/**
	 * Actual public directory and profile components.
	 *
	 * @var Pcov_DirectoryModule
	 */
	private Pcov_DirectoryModule $pcov_directory_module;
	/**
	 * Actual owner directory settings inside the standard frame.
	 *
	 * @var Pcov_DirectoryAdmin
	 */
	private Pcov_DirectoryAdmin $pcov_directory_admin;

	/**
	 * Actual cookie-bound guest scope coordinator.
	 *
	 * @var Pcov_GuestModule
	 */
	private Pcov_GuestModule $pcov_guests;

	/**
	 * Actual saved content panel coordinator.
	 *
	 * @var Pcov_ContentModule
	 */
	private Pcov_ContentModule $pcov_content_module;

	/**
	 * Actual finite guest and content transport registrations.
	 *
	 * @var array
	 */
	private array $pcov_member_routes = array();

	/**
	 * Pre-output guest placement and local verification preparation.
	 *
	 * @var Pcov_GuestPages
	 */
	private Pcov_GuestPages $pcov_guest_pages;

	/**
	 * Actual public and authenticated form renderer.
	 *
	 * @var Pcov_FormRuntime
	 */
	private Pcov_FormRuntime $pcov_runtime;

	/**
	 * Finite request-local integration setup warnings.
	 *
	 * @var array
	 */
	private array $pcov_warnings = array();

	/**
	 * Constructs only available self-hosted services with fixed dependencies.
	 *
	 * @since 0.1.0
	 * @param \wpdb $database Current site's verified native connection.
	 */
	public function __construct( \wpdb $database ) {
		$this->pcov_definitions            = new Pcov_WordPressDefinitionRepository(
			$database,
			array(
				'notifications' => Pcov_NativeMail::pcov_secret_keys(),
				'integrations'  => array( 'recaptcha_secret', 'turnstile_secret' ),
			)
		);
		$this->pcov_notification_authority = new Pcov_NotificationAuthority( $database, $this->pcov_definitions );
		$pcov_guest_repository             = new Pcov_WordPressGuestRepository( $database );
		$this->pcov_actors                 = new Pcov_WordPressActorResolver( $pcov_guest_repository, null, array( $this->pcov_notification_authority, 'pcov_job' ) );
		$this->pcov_notification_authority->pcov_set_actors( $this->pcov_actors );
		$this->pcov_policy         = new Pcov_WordPressPolicy(
			$this->pcov_actors,
			$this->pcov_definitions,
			Pcov_Operations::pcov_keys(),
			array( $this, 'pcov_resource_facts' ),
			null,
			array( $this, 'pcov_protected_posts' )
		);
		$pcov_forms                = new Pcov_WordPressFormService( $this->pcov_definitions, $this->pcov_policy );
		$pcov_operations           = new Pcov_WordPressOperationRepository( $database );
		$this->pcov_local_bindings = new Pcov_LocalBindings(
			$database,
			$this->pcov_definitions,
			$this->pcov_actors,
			$this->pcov_policy,
			$pcov_forms,
			$pcov_operations,
			fn( array $actor, string $operation, array $context ): true|\WP_Error => isset( $this->pcov_profiles ) ? $this->pcov_profiles->pcov_guard( $actor, $operation, $context ) : new \WP_Error( 'pcov_profile_unavailable', __( 'Open the current profile form before saving.', 'portalcove' ), array( 'status' => 503 ) ),
			fn( array $actor, array $form, array $target, array $field, array $context ): true|\WP_Error => isset( $this->pcov_directory ) ? $this->pcov_directory->pcov_public_binding_guard( $actor, $form, $target, $field, $context ) : new \WP_Error( 'pcov_directory_unavailable', __( 'This profile field is temporarily unavailable.', 'portalcove' ), array( 'status' => 503 ) )
		);
		$pcov_local_adapters       = $this->pcov_local_bindings->pcov_adapters();
		$this->pcov_local_settings = new Pcov_LocalIntegrationSettings( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, $pcov_forms, $pcov_local_adapters['acf'], $pcov_local_adapters['events'], $pcov_local_adapters['buddypress'], $pcov_local_adapters['yoast'] );
		$this->pcov_local_routes   = new Pcov_LocalIntegrationRoutes( $this->pcov_local_settings );
		$this->pcov_comments       = new Pcov_Comments( $this->pcov_actors, $this->pcov_policy, $this->pcov_definitions, $pcov_operations );
		$this->pcov_comment_routes = new Pcov_CommentRoutes( $this->pcov_actors, $this->pcov_comments );
		$this->pcov_notifications  = new Pcov_NotificationModule(
			$database,
			$this->pcov_definitions,
			$pcov_operations,
			$this->pcov_actors,
			$this->pcov_policy,
			array( $this->pcov_notification_authority, 'pcov_context' ),
			array( $this->pcov_notification_authority, 'pcov_worker_actor' )
		);
		$this->pcov_assets         = new Pcov_WordPressAssetService( $this->pcov_policy, $pcov_forms, new Pcov_WordPressAssetRepository( $database ), $pcov_operations );
		$pcov_forms->pcov_set_asset_service( $this->pcov_assets );
		$pcov_rich_media                  = new Pcov_RichMedia( $this->pcov_assets, $pcov_forms, $this->pcov_policy );
		$this->pcov_media_routes          = new Pcov_MediaRoutes( $this->pcov_actors, $pcov_forms, $this->pcov_definitions, $this->pcov_policy, $this->pcov_assets, $pcov_rich_media );
		$pcov_media_picker                = new Pcov_MediaPicker( $this->pcov_assets, $pcov_forms, $this->pcov_policy, array( $this->pcov_media_routes, 'pcov_config' ) );
		$pcov_workflow                    = new Pcov_WordPressWorkflowRules( $this->pcov_policy );
		$pcov_content                     = new Pcov_WordPressContentService( $this->pcov_policy, $pcov_forms, $this->pcov_definitions, $pcov_operations, $pcov_workflow, $this->pcov_assets, null, null, new Pcov_ContentIndex( $database ), array( $this->pcov_local_bindings, 'pcov_binding' ) );
		$pcov_reconciliation              = new Pcov_Content_Reconciliation( $this->pcov_actors, $pcov_forms, $this->pcov_policy, new Pcov_WordPressContentReconciliation( $database ), array( $this->pcov_policy, 'pcov_is_owner' ) );
		$this->pcov_reconciliation_routes = new Pcov_ReconciliationRoutes( $this->pcov_actors, $pcov_reconciliation );
		$pcov_progress                    = new Pcov_FormProgress( $pcov_forms );
		$pcov_preview                     = new Pcov_FormPreview( $pcov_forms );
		$this->pcov_form_routes           = new Pcov_FormRoutes( $this->pcov_actors, $pcov_forms, $this->pcov_definitions, $this->pcov_policy, $pcov_progress, $pcov_preview );
		$this->pcov_accounts              = new Pcov_AccountModule(
			$database,
			$this->pcov_definitions,
			$this->pcov_actors,
			$this->pcov_policy,
			$pcov_forms,
			$pcov_operations,
			array(
				'events'                  => array( $this->pcov_notifications, 'pcov_account_accepted' ),
				'reset_notice'            => function ( array $reference ): array|\WP_Error {
					return $this->pcov_notifications->pcov_account_accepted( $reference );
				},
				'notification_actor'      => array( $this->pcov_notification_authority, 'pcov_dispatch_actor' ),
				'warning'                 => array( $this, 'pcov_member_warning' ),
				'portal'                  => function ( \WP_User $user ): array|\WP_Error {
					$actor = $this->pcov_actors->pcov_current_user();
					return is_wp_error( $actor ) || $actor['user_id'] !== (int) $user->ID ? new \WP_Error( 'pcov_account_portal_unavailable', __( 'Open your portal after signing in.', 'portalcove' ), array( 'status' => 403 ) ) : $this->pcov_portal_destination( $actor );
				},
				'recaptcha_settings'      => fn(): array|\WP_Error => $this->pcov_challenge_settings( 'recaptcha' ),
				'recaptcha_secret'        => fn(): string|null|\WP_Error => $this->pcov_definitions->pcov_read_secret( 'integrations', 'recaptcha_secret' ),
				'turnstile_settings'      => fn(): array|\WP_Error => $this->pcov_challenge_settings( 'turnstile' ),
				'turnstile_secret'        => fn(): string|null|\WP_Error => $this->pcov_definitions->pcov_read_secret( 'integrations', 'turnstile_secret' ),
				'form_renderer'           => fn( int $id, array $options ): string|\WP_Error => $this->pcov_runtime->pcov_render( $id, $options ),
				'apply_user_bindings'     => fn( int $id, array $form, array $prepared, array $context ): true|\WP_Error => $this->pcov_profiles->pcov_apply_prepared( $id, $form, $prepared, $context ),
				'guest_account_admission' => fn( array $actor, array $form, array $context ): true|\WP_Error => $this->pcov_guests->pcov_account_admission( $actor, $form, $context ),
			)
		);
		$this->pcov_profiles              = new Pcov_ProfileModule( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, $pcov_forms, $pcov_operations, $pcov_content, $this->pcov_accounts, $this->pcov_assets, $this->pcov_media_routes, array( 'binding' => array( $this->pcov_local_bindings, 'pcov_binding' ) ) );
		$this->pcov_guests                = new Pcov_GuestModule(
			$pcov_guest_repository,
			$this->pcov_actors,
			$pcov_forms,
			$this->pcov_policy,
			$this->pcov_definitions,
			$pcov_content,
			$pcov_operations,
			home_url( '/' ),
			array(
				'locker'            => array( $this->pcov_accounts->pcov_writer(), 'pcov_locked' ),
				'challenge_adapter' => array( $this, 'pcov_challenge_adapter' ),
				'account'           => array( $this->pcov_accounts, 'pcov_register_guest_account' ),
				'notice'            => array( $this->pcov_notifications, 'pcov_guest_accepted' ),
				'dispatch_actor'    => array( $this->pcov_notification_authority, 'pcov_dispatch_actor' ),
			)
		);
		$this->pcov_notifications->pcov_set_account_source( array( $this->pcov_accounts, 'pcov_notification_source' ), array( $this->pcov_accounts, 'pcov_notification_link' ) );
		$this->pcov_notifications->pcov_set_guest_source( array( $this->pcov_guests, 'pcov_notification_source' ), array( $this->pcov_guests, 'pcov_notification_link' ) );
		$this->pcov_media_routes->pcov_set_guest_context( array( $this->pcov_guests, 'pcov_media_context' ) );
		$pcov_qr               = new Pcov_Qr( $this->pcov_actors, $pcov_forms, $pcov_content, $this->pcov_policy, new Pcov_Local_Qr( new Pcov_Validation( new Pcov_TaxonomyFields( $this->pcov_policy ) ) ) );
		$this->pcov_visibility = new Pcov_ContentVisibility( $this->pcov_actors, $this->pcov_policy, $this->pcov_definitions );
		$pcov_collected        = new Pcov_Collected_Fields( $this->pcov_policy, $pcov_forms, $pcov_content, new Pcov_Media_Output( $this->pcov_assets, null, $pcov_rich_media ) );
		$pcov_collected->pcov_set_qr_renderer( array( $pcov_qr, 'pcov_output' ) );
		$this->pcov_output_module    = new Pcov_OutputModule( $this->pcov_actors, $this->pcov_definitions, $pcov_forms, $this->pcov_visibility, $pcov_collected );
		$pcov_directory_display      = null;
		$this->pcov_directory        = new Pcov_Directory(
			$this->pcov_definitions,
			$this->pcov_actors,
			$pcov_forms,
			$this->pcov_policy,
			fn( \WP_User $user ): true|\WP_Error => $this->pcov_accounts->pcov_admission()->pcov_admit( $user, 'login' ),
			static function ( array $actor, array $form, array $target, array $field, mixed $value ) use ( &$pcov_directory_display ): array|\WP_Error {
				return $pcov_directory_display instanceof Pcov_ProfileDisplay ? $pcov_directory_display->pcov_media( $actor, $form, $target, $field, $value ) : new \WP_Error( 'pcov_directory_media_unavailable', __( 'Profile images are temporarily unavailable.', 'portalcove' ), array( 'status' => 503 ) );
			},
			null,
			fn( array $actor, array $form, array $target, array $field, array $context ): array|\WP_Error => $this->pcov_local_bindings->pcov_adapters()['buddypress']->pcov_public_value( $actor, $form, $target, $field, $context )
		);
		$pcov_directory_display      = new Pcov_ProfileDisplay( $this->pcov_directory, $this->pcov_visibility, new Pcov_WordPressAssetRepository( $database ) );
		$pcov_directory_seo          = new Pcov_ProfileSeo( $this->pcov_directory, $this->pcov_actors, $this->pcov_definitions );
		$pcov_directory_routes       = new Pcov_DirectoryRoutes( $this->pcov_directory, $pcov_directory_display, $this->pcov_actors, $this->pcov_definitions, $this->pcov_policy, $this->pcov_profiles->pcov_profiles(), $pcov_forms, $this->pcov_assets, array( $this, 'pcov_directory_image_guard' ), array( $pcov_directory_seo, 'pcov_activate' ) );
		$this->pcov_directory_module = new Pcov_DirectoryModule( $this->pcov_directory, $pcov_directory_display, $pcov_directory_seo, $pcov_directory_routes, $this->pcov_actors, $this->pcov_definitions, $this->pcov_profiles );
		$this->pcov_directory_admin  = new Pcov_DirectoryAdmin( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, $pcov_directory_routes );
		$pcov_runtime                = new Pcov_FormRuntime(
			$this->pcov_actors,
			$this->pcov_policy,
			$pcov_forms,
			$this->pcov_definitions,
			$pcov_content,
			$pcov_progress,
			$pcov_preview,
			array(
				'account'            => array( $this->pcov_accounts, 'pcov_form_account' ),
				'qr'                 => array( $pcov_qr, 'pcov_render' ),
				'guest'              => function ( array $form, array $options ): array|null|\WP_Error {
					return 'user' === $form['target']['kind'] ? $this->pcov_accounts->pcov_form_actor( $form, $options ) : $this->pcov_guests->pcov_form_actor( $form, $options );
				},
				'guest_identity'     => array( $this->pcov_guests, 'pcov_identity' ),
				'media'              => array( $pcov_media_picker, 'pcov_render' ),
				'rich_media'         => array( $pcov_media_picker, 'pcov_render_rich' ),
				'progress_transport' => fn( array $actor, array $form, array $target, string $placement ): array|\WP_Error => 'guest' === $actor['kind'] ? $this->pcov_guests->pcov_progress_transport( $actor, $form, $target, $placement ) : ( 'user' === $actor['kind'] && 'post' === $target['kind'] ? $this->pcov_form_routes->pcov_progress_config( $actor, $form, $target, $placement ) : array() ),
				'preview_transport'  => fn( array $actor, array $form, array $target, string $placement ): array|\WP_Error => 'user' === $actor['kind'] && 'post' === $target['kind'] ? $this->pcov_form_routes->pcov_preview_config( $actor, $form, $target, $placement ) : array(),
				'refresh_transport'  => fn( array $actor, array $form, array $target, string $placement ): array|\WP_Error => 'guest' === $actor['kind'] ? $this->pcov_guests->pcov_refresh_transport( $actor, $form, $target, $placement ) : ( 'user' === $actor['kind'] && 'post' === $target['kind'] ? $this->pcov_form_routes->pcov_refresh_config( $actor, $form, $target, $placement ) : array() ),
			),
			$pcov_operations
		);
		$this->pcov_runtime          = $pcov_runtime;
		$this->pcov_guests->pcov_set_runtime( $pcov_runtime );
		$this->pcov_guest_pages    = new Pcov_GuestPages( $this->pcov_guests, $this->pcov_accounts, $pcov_forms );
		$this->pcov_content_module = new Pcov_ContentModule( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, $pcov_forms, $pcov_content, $pcov_workflow, $pcov_runtime, $pcov_operations, $database, array( $this, 'pcov_dashboard_url' ), null, array( $this, 'pcov_challenge_adapter' ) );
		$this->pcov_member_routes  = array( new Pcov_GuestRoutes( $this->pcov_guests ), new Pcov_ContentDashboardRoutes( $this->pcov_content_module ) );
		$this->pcov_form_routes->pcov_set_runtime( $pcov_runtime );
		$this->pcov_content_routes                     = new Pcov_ContentRoutes( $this->pcov_actors, $pcov_forms, $this->pcov_definitions, $this->pcov_policy, $pcov_content, $pcov_runtime );
		$this->pcov_backend                            = new Pcov_BackendRestriction( $this->pcov_actors, $this->pcov_policy, $this->pcov_definitions, array( $this, 'pcov_portal_destination' ), array( $this, 'pcov_native_continuation' ) );
		$pcov_registry                                 = new Pcov_ScreenRegistry();
		$pcov_native_context                           = new Pcov_NativeContext( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, array( $this, 'pcov_protected_posts' ) );
		$this->pcov_native                             = new Pcov_WordPressNativeBridge(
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
		$this->pcov_profile_settings                   = new Pcov_ProfileSettings( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, $pcov_forms );
		$this->pcov_profile_settings_routes            = new Pcov_ProfileSettingsRoutes( $this->pcov_profile_settings );
		$this->pcov_profile_portal                     = new Pcov_ProfilePortal(
			$this->pcov_definitions,
			$this->pcov_actors,
			$this->pcov_policy,
			$this->pcov_profiles,
			array( $this, 'pcov_dashboard_url' ),
			static function (): array {
				$query = filter_input_array( INPUT_GET, FILTER_UNSAFE_RAW );
				return is_array( $query ) ? $query : array();
			}
		);
		$pcov_profile_descriptors                      = $this->pcov_profile_portal->pcov_descriptors();
		$pcov_profile_render                           = $pcov_profile_descriptors['profile']['render'];
		$pcov_profile_descriptors['profile']['render'] = function ( array $actor, array $context ) use ( $pcov_profile_render ): string|\WP_Error {
			$html = $pcov_profile_render( $actor, $context );
			if ( is_wp_error( $html ) ) {
				return $html;
			}
			$password_form = $this->pcov_profile_password();
			return $html . ( is_wp_error( $password_form ) ? '<p role="status">' . esc_html( $password_form->get_error_message() ) . '</p>' : $password_form );
		};
		$this->pcov_navigation                         = new Pcov_Navigation(
			$this->pcov_definitions,
			$this->pcov_actors,
			$this->pcov_policy,
			array_merge(
				array(
					'content'  => $this->pcov_content_module->pcov_registration(),
					'comments' => array(
						'protected' => true,
						'authorize' => fn( array $actor, array $context ): array|\WP_Error => is_int( $context['dashboard_id'] ?? null ) && is_string( $context['panel_id'] ?? null ) ? $this->pcov_comments->pcov_list( $actor, array() ) : new \WP_Error( 'pcov_forbidden', __( 'Open a permitted Comments section in your portal.', 'portalcove' ), array( 'status' => 403 ) ),
						'render'    => array( $this, 'pcov_comment_panel' ),
					),
				),
				$pcov_profile_descriptors
			),
			$this->pcov_native,
			array( $this->pcov_native, 'pcov_can_resolve' )
		);
		$this->pcov_content_module->pcov_set_navigation( $this->pcov_navigation );
		$this->pcov_dashboard_admin     = new Pcov_DashboardAdmin(
			$this->pcov_definitions,
			$this->pcov_actors,
			$this->pcov_policy,
			$this->pcov_navigation,
			$pcov_registry,
			array(
				'content'  => array(
					'label'     => __( 'Content', 'portalcove' ),
					'protected' => false,
				),
				'comments' => array(
					'label'     => __( 'Comments', 'portalcove' ),
					'protected' => true,
				),
				'profile'  => array(
					'label'     => __( 'My Profile', 'portalcove' ),
					'protected' => $pcov_profile_descriptors['profile']['protected'],
				),
				'users'    => array(
					'label'     => __( 'Users', 'portalcove' ),
					'protected' => $pcov_profile_descriptors['users']['protected'],
				),
			)
		);
		$this->pcov_tools               = new Pcov_ToolsModule(
			$database,
			$this->pcov_definitions,
			$this->pcov_actors,
			$this->pcov_policy,
			$pcov_operations,
			$this->pcov_navigation,
			array(
				'login'          => static fn(): array => array(
					'ready'   => true,
					'content' => '',
					'message' => __( 'The configured page renders the native account sign-in or sign-out form.', 'portalcove' ),
				),
				'registration'   => static fn(): array => array(
					'ready'   => true,
					'content' => '',
					'message' => __( 'The configured page displays the selected registration form. Registration still requires its saved form and admission settings.', 'portalcove' ),
				),
				'password_reset' => static fn(): array => array(
					'ready'   => true,
					'content' => '',
					'message' => __( 'The configured page renders native password recovery and purpose-bound password reset controls.', 'portalcove' ),
				),
			)
		);
		$pcov_appearance                = new Pcov_Appearance( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy );
		$this->pcov_appearance_settings = new Pcov_AppearanceSettings(
			$pcov_appearance,
			$this->pcov_actors,
			$this->pcov_policy,
			function ( int $user_id ): bool {
				$access = $this->pcov_definitions->pcov_get_settings( 'access' );
				return is_array( $access ) && in_array( $user_id, $access['values']['owner_user_ids'] ?? array(), true );
			}
		);
		$pcov_pricing                   = new Pcov_Pricing();
		$pcov_form_configuration        = new Pcov_FormConfiguration( $this->pcov_definitions, array( $pcov_pricing, 'pcov_currencies' ), array( Pcov_ProductFields::class, 'pcov_configuration' ), array( $pcov_collected, 'pcov_validate_configuration' ) );
		$pcov_builder                   = new Pcov_Builder( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, array( $pcov_form_configuration, 'pcov_validate' ) );
		$this->pcov_builder_module      = new Pcov_BuilderModule( $pcov_builder, $this->pcov_actors );
		$pcov_starters                  = new Pcov_Starters( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, $pcov_operations, $pcov_builder, $this->pcov_navigation );
		$this->pcov_instructions        = new Pcov_Instructions( $pcov_starters, null );
		$this->pcov_starter_routes      = new Pcov_StarterRoutes( $pcov_starters );
		$pcov_settings                  = new Pcov_AdminSettings( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy );
		$this->pcov_exporter            = new Pcov_Export( $this->pcov_definitions, $this->pcov_policy, $pcov_builder, $this->pcov_navigation, $pcov_settings, $pcov_appearance );
		$this->pcov_portability_routes  = new Pcov_PortabilityRoutes( $this->pcov_actors, new Pcov_Import( $this->pcov_exporter, $pcov_operations, $database ), new Pcov_Field_Cloning( $this->pcov_exporter ) );
		$this->pcov_shell               = new Pcov_Shell( $this->pcov_navigation, $pcov_appearance, new Pcov_Context() );
		$pcov_placement_providers       = new Pcov_PlacementProviders( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy, $this->pcov_shell, $pcov_runtime, $pcov_forms, $this->pcov_guests, $this->pcov_directory, $this->pcov_directory_module );
		$this->pcov_placements          = new Pcov_PlacementService(
			array( $pcov_placement_providers, 'pcov_actor' ),
			array( $pcov_placement_providers, 'pcov_selection' ),
			array( $pcov_placement_providers, 'pcov_catalog' ),
			array( $pcov_placement_providers, 'pcov_editor_authorize' ),
			array(
				'portal'    => array( $pcov_placement_providers, 'pcov_render_portal' ),
				'form'      => array( $pcov_placement_providers, 'pcov_render_form' ),
				'directory' => array( $pcov_placement_providers, 'pcov_render_directory' ),
				'profile'   => array( $pcov_placement_providers, 'pcov_render_profile' ),
			),
			array(
				'portal'    => array( $pcov_placement_providers, 'pcov_preview_portal' ),
				'form'      => array( $pcov_placement_providers, 'pcov_preview_form' ),
				'directory' => array( $pcov_placement_providers, 'pcov_preview_directory' ),
				'profile'   => array( $pcov_placement_providers, 'pcov_preview_profile' ),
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
		$this->pcov_local_bindings->pcov_register();
		$this->pcov_local_routes->pcov_register();
		$pcov_settings = new Pcov_AdminSettings( $this->pcov_definitions, $this->pcov_actors, $this->pcov_policy );
		$pcov_admin    = new Pcov_Admin(
			$pcov_settings,
			array(
				'overview'        => array( $this->pcov_tools, 'pcov_screen' ),
				'advanced'        => array( $this, 'pcov_local_integrations_screen' ),
				'dashboards'      => array( $this->pcov_dashboard_admin, 'pcov_screen' ),
				'forms'           => array( $this->pcov_builder_module, 'pcov_screen' ),
				'directories'     => array( $this->pcov_directory_admin, 'pcov_screen' ),
				'settings'        => array( $this, 'pcov_settings_screen' ),
				'notifications'   => array( $this, 'pcov_notification_screen' ),
				'email-transport' => array( $this, 'pcov_notification_screen' ),
				'delivery'        => array( $this, 'pcov_notification_screen' ),
				'tools'           => array( $this, 'pcov_tools_screen' ),
				'export-import'   => array( $this, 'pcov_portability_screen' ),
				'instructions'    => array( $this->pcov_instructions, 'pcov_screen' ),
			),
			null
		);
		$pcov_admin->pcov_register();
		add_action( 'admin_enqueue_scripts', array( $this, 'pcov_appearance_assets' ) );
		add_action( 'rest_api_init', array( $this->pcov_appearance_settings, 'pcov_register' ) );
		$this->pcov_tools->pcov_register();
		$this->pcov_notifications->pcov_register();
		if ( is_wp_error( Pcov_Lifecycle::pcov_schedule_notifications() ) ) {
			$this->pcov_notifications->pcov_warning( 'pcov_notification_worker_unconfigured' );
		}
		add_action( 'rest_api_init', array( $this->pcov_content_routes, 'pcov_register' ) );
		add_action( 'rest_api_init', array( $this->pcov_comment_routes, 'pcov_register' ) );
		add_action( 'rest_api_init', array( $this->pcov_media_routes, 'pcov_register' ) );
		add_action( 'rest_api_init', array( $this->pcov_form_routes, 'pcov_register' ) );
		add_action( 'rest_api_init', array( $this->pcov_reconciliation_routes, 'pcov_register' ) );
		add_action( 'rest_api_init', array( $this->pcov_portability_routes, 'pcov_register' ) );
		add_action( 'rest_api_init', array( $this->pcov_builder_module, 'pcov_register' ) );
		add_action( 'rest_api_init', array( $this->pcov_dashboard_admin, 'pcov_register' ) );
		$this->pcov_starter_routes->pcov_register();
		$this->pcov_accounts->pcov_register();
		$this->pcov_profiles->pcov_register();
		$this->pcov_profile_settings_routes->pcov_register();
		add_action( 'template_redirect', array( $this, 'pcov_prepare_profile_request' ), 4 );
		$this->pcov_guest_pages->pcov_register();
		foreach ( $this->pcov_member_routes as $route ) {
			add_action( 'rest_api_init', array( $route, 'pcov_register' ) );
		}
		add_action( 'admin_notices', array( $this, 'pcov_member_notices' ) );
		$this->pcov_native->pcov_register();
		$this->pcov_backend->pcov_register();
		$this->pcov_visibility->pcov_register();
		$this->pcov_output_module->pcov_register();
		$this->pcov_directory_module->pcov_register();
		add_action( 'wp_enqueue_scripts', array( $this, 'pcov_register_portal_assets' ) );
		( new Pcov_Shortcodes( $this->pcov_placements ) )->pcov_register();
		( new Pcov_Blocks( $this->pcov_placements, PCOV_PATH, PCOV_URL, PCOV_VERSION ) )->pcov_register();
	}

	/**
	 * Renders native comment controls after current saved-panel authorization.
	 *
	 * @since 0.1.0
	 * @param array $actor Current Navigation-issued actor.
	 * @param array $context Current authorized dashboard and panel context.
	 * @return string|\WP_Error Scoped native comments or a current refusal.
	 */
	public function pcov_comment_panel( array $actor, array $context ): string|\WP_Error {
		if ( ! is_int( $context['dashboard_id'] ?? null ) || ! is_string( $context['panel_id'] ?? null ) ) {
			return new \WP_Error( 'pcov_forbidden', __( 'Open a permitted Comments section in your portal.', 'portalcove' ), array( 'status' => 403 ) );
		}
		$html = $this->pcov_comments->pcov_render( $actor, array(), $this->pcov_comment_routes->pcov_transport(), wp_unique_id( 'pcov-comments-' ) );
		if ( is_wp_error( $html ) ) {
			return $html;
		}
		wp_enqueue_style( 'pcov-content', PCOV_URL . 'assets/css/pcov-content.css', array(), PCOV_VERSION );
		wp_enqueue_style( 'pcov-comments', PCOV_URL . 'assets/css/pcov-comments.css', array( 'pcov-content' ), PCOV_VERSION );
		wp_enqueue_script( 'pcov-comments', PCOV_URL . 'assets/js/pcov-comments.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		wp_set_script_translations( 'pcov-comments', 'portalcove', PCOV_PATH . 'languages' );
		return $html;
	}


	/**
	 * Loads local owner controls and native media only on the actual Settings screen.
	 *
	 * @since 0.1.0
	 * @param string $hook Current native admin screen hook.
	 */
	public function pcov_appearance_assets( string $hook ): void {
		if ( 'portalcove_page_pcov-settings' !== $hook ) {
			return;
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) || true !== $this->pcov_appearance_settings->pcov_authorize( $actor ) ) {
			return;
		}
		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_style( 'pcov-appearance-settings', PCOV_URL . 'assets/css/pcov-appearance-settings.css', array( 'pcov-admin' ), PCOV_VERSION );
		wp_enqueue_script( 'pcov-appearance-settings', PCOV_URL . 'assets/js/pcov-appearance-settings.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		wp_set_script_translations( 'pcov-appearance-settings', 'portalcove', PCOV_PATH . 'languages' );
	}

	/**
	 * Appends separately saved profile and appearance controls after General routes.
	 *
	 * @since 0.1.0
	 * @param array $view Current fixed Settings destination.
	 */
	public function pcov_settings_screen( array $view ): void {
		if ( 'settings' !== ( $view['key'] ?? null ) ) {
			return;
		}
		$this->pcov_profile_settings_screen( $view );
		$actor = $this->pcov_actors->pcov_current_user();
		$model = is_wp_error( $actor ) ? $actor : $this->pcov_appearance_settings->pcov_view( $actor );
		if ( is_wp_error( $model ) ) {
			echo '<p role="alert">' . esc_html( $model->get_error_message() ) . '</p>';
			return;
		}
		pcov_render_appearance( $model );
	}

	/**
	 * Appends actual profile-form choices after the ordinary General route form.
	 *
	 * @since 0.1.0
	 * @param array $view Current fixed General destination.
	 */
	public function pcov_profile_settings_screen( array $view ): void {
		if ( 'settings' !== ( $view['key'] ?? null ) ) {
			return;
		}
		$html = $this->pcov_profile_settings->pcov_render( rest_url( 'portalcove/v1/settings/profile-forms' ) );
		if ( is_wp_error( $html ) ) {
			echo '<p role="alert">' . esc_html( $html->get_error_message() ) . '</p>';
			return;
		}
		echo wp_kses( $html, Pcov_Shell::pcov_allowed_html() );
	}

	/**
	 * Prepares the existing password entry before an authorized portal emits bytes.
	 *
	 * @since 0.1.0
	 */
	public function pcov_prepare_profile_request(): void {
		if ( ! is_user_logged_in() || ! is_singular( 'page' ) || is_feed() || is_preview() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return;
		}
		foreach ( Pcov_PlacementProviders::pcov_embedded_ids( $post->post_content, 'portal' ) as $id ) {
			$dashboard = $this->pcov_definitions->pcov_get_definition( 'dashboard', $id );
			if ( ! is_array( $dashboard ) || 'enabled' !== $dashboard['state'] ) {
				continue;
			}
			foreach ( $dashboard['payload']['panels'] as $panel ) {
				if ( ( $panel['destination']['type'] ?? null ) !== 'panel' || ( $panel['destination']['key'] ?? null ) !== 'profile' ) {
					continue;
				}
				$allowed = $this->pcov_profile_portal->pcov_authorize(
					'profile',
					$actor,
					array(
						'dashboard_id'       => $id,
						'dashboard_revision' => $dashboard['revision'],
						'panel_id'           => $panel['id'],
					)
				);
				if ( is_wp_error( $allowed ) ) {
					continue;
				}
				nocache_headers();
				$this->pcov_accounts->pcov_browser();
				wp_enqueue_style( 'pcov-form-runtime', PCOV_URL . 'assets/css/pcov-form-runtime.css', array(), PCOV_VERSION );
				wp_enqueue_script( 'pcov-authentication', PCOV_URL . 'assets/js/pcov-authentication.js', array( 'wp-i18n', 'password-strength-meter' ), PCOV_VERSION, true );
				wp_enqueue_script( 'pcov-challenge', PCOV_URL . 'assets/js/pcov-challenge.js', array( 'wp-i18n' ), PCOV_VERSION, true );
				wp_set_script_translations( 'pcov-authentication', 'portalcove', PCOV_PATH . 'languages' );
				wp_set_script_translations( 'pcov-challenge', 'portalcove', PCOV_PATH . 'languages' );
				return;
			}
		}
	}

	/**
	 * Reuses the actual native self password workflow and its browser-bound ticket.
	 *
	 * @since 0.1.0
	 * @return string|\WP_Error Existing protected change form or current refusal.
	 */
	public function pcov_profile_password(): string|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$ticket   = $this->pcov_accounts->pcov_ticket( 'change' );
		$provider = $this->pcov_accounts->pcov_provider( 'change' );
		if ( is_wp_error( $ticket ) || is_wp_error( $provider ) ) {
			return is_wp_error( $ticket ) ? $ticket : $provider;
		}
		return $this->pcov_accounts->pcov_authentication()->pcov_render(
			'change',
			array(
				'endpoint'           => rest_url( 'portalcove/v1/auth/change-password' ),
				'ticket'             => $ticket,
				'nonce'              => wp_create_nonce( 'wp_rest' ),
				'challenge_required' => 'off' !== $provider,
			)
		);
	}

	/**
	 * Renders the selected native field connections inside Advanced settings.
	 *
	 * @since 0.1.0
	 * @param array $view Current server-selected owner settings destination.
	 */
	public function pcov_local_integrations_screen( array $view ): void {
		if ( 'advanced' !== ( $view['key'] ?? null ) ) {
			return;
		}
		foreach ( array_keys( Pcov_LocalIntegrationSettings::pcov_labels() ) as $key ) {
			$html = $this->pcov_local_settings->pcov_render( $key, rest_url( 'portalcove/v1/settings/local-integrations/' . $key ) );
			if ( is_wp_error( $html ) ) {
				echo '<div role="alert"><p>' . esc_html( $html->get_error_message() ) . '</p></div>';
				continue;
			}
			echo wp_kses( $html, Pcov_Shell::pcov_allowed_html() );
		}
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
	 * Renders the owner's explicit read-first interrupted-save decision.
	 *
	 * @since 0.1.0
	 * @param array $view Current server-selected admin frame.
	 */
	public function pcov_tools_screen( array $view ): void {
		if ( 'tools' !== ( $view['key'] ?? null ) ) {
			return;
		}
		$this->pcov_tools->pcov_screen( $view );
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) || ! $this->pcov_policy->pcov_is_owner( $actor ) ) {
			echo '<div role="alert"><p>' . esc_html__( 'This recovery tool is available to the current site owner.', 'portalcove' ) . '</p></div>';
			return;
		}
		wp_enqueue_script( 'pcov-content-reconciliation', PCOV_URL . 'assets/js/pcov-content-reconciliation.js', array(), PCOV_VERSION, true );
		require_once PCOV_PATH . 'admin/content-reconciliation.php';
		pcov_render_content_reconciliation(
			array(
				'is_owner' => true,
				'endpoint' => rest_url( 'portalcove/v1/content-reconciliation/' ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Renders current safe configuration controls inside the owned admin frame.
	 *
	 * @since 0.1.0
	 * @param array $view Current server-selected admin destination.
	 */
	public function pcov_portability_screen( array $view ): void {
		if ( 'export-import' !== ( $view['key'] ?? null ) ) {
			return;
		}
		$actor = $this->pcov_actors->pcov_current_user();
		$model = is_wp_error( $actor ) ? $actor : $this->pcov_exporter->pcov_view( $actor );
		if ( is_wp_error( $model ) ) {
			echo '<div role="alert"><p>' . esc_html( $model->get_error_message() ) . '</p></div>';
			return;
		}
		require_once PCOV_PATH . 'admin/portability.php';
		echo wp_kses( pcov_render_portability( $model ), Pcov_Shell::pcov_allowed_html() );
	}

	/**
	 * Resolves only the currently selected established challenge adapter.
	 *
	 * @since 0.1.0
	 * @param string $action Actual fixed final action.
	 * @return Pcov_Recaptcha|Pcov_Turnstile|null|\WP_Error Actual adapter, explicit off, or setup refusal.
	 */
	public function pcov_challenge_adapter( string $action ): Pcov_Recaptcha|Pcov_Turnstile|null|\WP_Error {
		$provider = $this->pcov_accounts->pcov_provider( $action );
		if ( is_wp_error( $provider ) || 'off' === $provider ) {
			return is_wp_error( $provider ) ? $provider : null;
		}
		$settings = fn(): array|\WP_Error => $this->pcov_challenge_settings( $provider );
		$secret   = fn(): string|null|\WP_Error => $this->pcov_definitions->pcov_read_secret( 'integrations', $provider . '_secret' );
		return 'recaptcha' === $provider ? new Pcov_Recaptcha( $settings, $secret, array( $this, 'pcov_member_warning' ) ) : new Pcov_Turnstile( $settings, $secret, array( $this, 'pcov_member_warning' ) );
	}

	/**
	 * Reads the selected provider's finite public configuration without secrets.
	 *
	 * @since 0.1.0
	 * @param string $provider Fixed recaptcha or turnstile key.
	 * @return array|\WP_Error Actual selected configuration or setup failure.
	 */
	public function pcov_challenge_settings( string $provider ): array|\WP_Error {
		if ( ! in_array( $provider, array( 'recaptcha', 'turnstile' ), true ) ) {
			return new \WP_Error( 'pcov_challenge_setup', __( 'Review verification provider setup.', 'portalcove' ), array( 'status' => 503 ) );
		}
		$settings = $this->pcov_definitions->pcov_get_settings( 'integrations' );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$value = $settings['values'][ $provider ] ?? null;
		if ( ! is_array( $value ) ) {
			$this->pcov_member_warning( 'pcov_challenge_setup_required' );
			return new \WP_Error( 'pcov_challenge_setup', __( 'Complete the selected verification provider setup before using this protected action.', 'portalcove' ), array( 'status' => 503 ) );
		}
		return $value;
	}

	/**
	 * Retains only finite actionable integration warning categories.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed internal warning code.
	 */
	public function pcov_member_warning( string $code ): void {
		if ( in_array( $code, array( 'pcov_challenge_setup_required', 'pcov_recaptcha_setup_required', 'pcov_turnstile_setup_required', 'pcov_auth_reset_notice_unavailable', 'pcov_account_notification_unavailable', 'pcov_challenge_setup' ), true ) ) {
			$this->pcov_warnings['setup'] = true;
		}
	}

	/**
	 * Shows setup guidance to the current owner without claiming live verification.
	 *
	 * @since 0.1.0
	 */
	public function pcov_member_notices(): void {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) || ! $this->pcov_policy->pcov_is_owner( $actor ) ) {
			return;
		}
		$settings = $this->pcov_definitions->pcov_get_settings( 'integrations' );
		foreach ( $this->pcov_local_bindings->pcov_adapters() as $adapter ) {
			$status = $adapter->pcov_status();
			if ( '' !== $status['warning'] ) {
				echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'PortalCove', 'portalcove' ) . '</strong> ' . esc_html( $status['warning'] ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=pcov-advanced' ) ) . '">' . esc_html__( 'Review Advanced settings', 'portalcove' ) . '</a></p></div>';
			}
		}
		$provider = is_array( $settings ) ? ( $settings['values']['challenge_provider'] ?? 'off' ) : 'off';
		if ( in_array( $provider, array( 'recaptcha', 'turnstile' ), true ) ) {
			$adapter = $this->pcov_challenge_adapter( 'submission' );
			if ( is_wp_error( $adapter ) || ( null !== $adapter && 'setup_required' === $adapter->pcov_status()['state'] ) ) {
				$this->pcov_warnings['setup'] = true;
			}
		}
		if ( ! $this->pcov_warnings ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'PortalCove', 'portalcove' ) . '</strong> ' . esc_html__( 'Complete the selected verification or email service setup. Local account and submission workflows remain available where that service is not selected. Live provider validation requires the configured service.', 'portalcove' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=pcov-advanced' ) ) . '">' . esc_html__( 'Review Advanced settings', 'portalcove' ) . '</a></p></div>';
	}

	/**
	 * Resolves a saved dashboard only on its actual assigned native portal page.
	 *
	 * @since 0.1.0
	 * @param int    $dashboard_id Actual saved dashboard identity.
	 * @param string $panel_id Current saved content panel.
	 * @return string|\WP_Error Actual embedding URL or unavailable destination.
	 */
	public function pcov_dashboard_url( int $dashboard_id, string $panel_id ): string|\WP_Error {
		$general = $this->pcov_definitions->pcov_get_settings( 'general' );
		$id      = is_array( $general ) ? ( $general['values']['portal_page_id'] ?? 0 ) : 0;
		$page    = is_int( $id ) && $id > 0 ? get_post( $id ) : null;
		$url     = $page instanceof \WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password && in_array( $dashboard_id, Pcov_PlacementProviders::pcov_embedded_ids( $page->post_content, 'portal' ), true ) ? get_permalink( $page ) : false;
		if ( ! is_string( $url ) || ! Pcov_Context::pcov_local_url( $url ) ) {
			return new \WP_Error( 'pcov_content_portal_unavailable', __( 'Assign this dashboard to the portal page before opening its content panel.', 'portalcove' ), array( 'status' => 503 ) );
		}
		return ( new Pcov_Context() )->pcov_url( $url, array( 'panel' => $panel_id ) );
	}

	/**
	 * Rechecks actual native entry before staging a selected self-profile image.
	 *
	 * The crop does not publish a profile change; final saving retains C17 authority.
	 *
	 * @since 0.1.0
	 * @param array            $actor Actual current member actor.
	 * @param array            $form Actual mapped current user form.
	 * @param array            $target Actual current self-profile identity.
	 * @param \WP_REST_Request $request Actual native cookie and nonce request.
	 * @return true|\WP_Error Current independent profile authority or refusal.
	 */
	public function pcov_directory_image_guard( array $actor, array $form, array $target, \WP_REST_Request $request ): true|\WP_Error {
		$current = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $current ) || $current !== $actor || 'user' !== $actor['kind'] || wp_validate_auth_cookie( '', 'logged_in' ) !== $actor['user_id'] || ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) || 'user' !== ( $target['kind'] ?? null ) || $target['id'] !== $actor['user_id'] ) {
			return new \WP_Error( 'pcov_directory_image_denied', __( 'Reload your profile before editing its image.', 'portalcove' ), array( 'status' => 403 ) );
		}
		$user      = get_userdata( $actor['user_id'] );
		$admission = $user instanceof \WP_User ? $this->pcov_accounts->pcov_admission()->pcov_admit( $user, 'login' ) : false;
		if ( true !== $admission ) {
			return is_wp_error( $admission ) ? $admission : new \WP_Error( 'pcov_directory_image_denied', __( 'This profile is unavailable.', 'portalcove' ), array( 'status' => 403 ) );
		}
		$decision = $this->pcov_profiles->pcov_profiles()->pcov_authorize( $actor, 'pcov_profile_edit', $target, array(), $form );
		return is_wp_error( $decision ) ? $decision : true;
	}

	/**
	 * Reads finite persisted domain facts through the actual owning service.
	 *
	 * @since 0.1.0
	 * @param string $operation Registered operation.
	 * @param array  $target Trusted exact resource envelope.
	 * @param array  $actor Request-resolved current actor.
	 * @param array  $context Finite trusted display context, absent for ordinary resources.
	 * @return array|\WP_Error Current authorized domain facts or unavailable failure.
	 */
	public function pcov_resource_facts( string $operation, array $target, array $actor, array $context = array() ): array|\WP_Error {
		if ( 'comment' === ( $target['kind'] ?? null ) && isset( $this->pcov_comments ) ) {
			return $this->pcov_comments->pcov_policy_facts( $operation, $target, $actor );
		}
		if ( 'pcov_content_read' === $operation && true === ( $context['public_output'] ?? false ) && isset( $this->pcov_output_module ) && is_array( $context['form'] ?? null ) ) {
			$protected = $this->pcov_protected_posts();
			if ( is_wp_error( $protected ) ) {
				return $protected;
			}
			if ( in_array( $target['id'] ?? null, $protected, true ) ) {
				return new \WP_Error( 'pcov_public_output_denied', __( 'These public details are unavailable.', 'portalcove' ), array( 'status' => 403 ) );
			}
			return $this->pcov_output_module->pcov_read_facts( $actor, $target, $context['form'], $context['rule'] ?? array() );
		}
		if ( in_array( $operation, array( 'pcov_directory_list', 'pcov_directory_read' ), true ) && isset( $this->pcov_directory ) && is_int( $context['directory_id'] ?? null ) ) {
			return $this->pcov_directory->pcov_policy_facts( $actor, $context['directory_id'], $target['id'] ?? null );
		}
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
