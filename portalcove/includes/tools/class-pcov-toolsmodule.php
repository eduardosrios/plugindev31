<?php
/**
 * Connects explicit setup and scoped tools to their owned admin destinations.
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
 * Composes real services and handles only finite nonce-protected native forms.
 *
 * @since 0.1.0
 */
final class Pcov_ToolsModule {
	/**
	 * Current shared actor issuer.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current native and product policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current protected definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current saved navigation authority.
	 *
	 * @var Pcov_Navigation
	 */
	private Pcov_Navigation $pcov_navigation;
	/**
	 * Explicit page setup service.
	 *
	 * @var Pcov_Setup
	 */
	private Pcov_Setup $pcov_setup;
	/**
	 * Scoped read-first health service.
	 *
	 * @var Pcov_Health
	 */
	private Pcov_Health $pcov_health;
	/**
	 * Minimal administrator diagnostics.
	 *
	 * @var Pcov_ActivityLog
	 */
	private Pcov_ActivityLog $pcov_activity;
	/**
	 * Request-local actual command feedback.
	 *
	 * @var array|null
	 */
	private ?array $pcov_notice = null;
	/**
	 * Explicitly reviewed setup report, never persisted as authority.
	 *
	 * @var array|null
	 */
	private ?array $pcov_review = null;
	/**
	 * Current request selection for recoverable input.
	 *
	 * @var array
	 */
	private array $pcov_selection = array();
	/**
	 * Prevents duplicate hooks.
	 *
	 * @var bool
	 */
	private bool $pcov_registered = false;
	/**
	 * Binds actual current services and finite authentication-page readiness callbacks.
	 *
	 * @since 0.1.0
	 * @param \wpdb                     $database Current-site connection.
	 * @param Pcov_DefinitionRepository $definitions Protected settings and definitions.
	 * @param Pcov_ActorResolver        $actors Shared actor issuer.
	 * @param Pcov_Policy               $policy Fresh authorization service.
	 * @param Pcov_OperationRepository  $operations Durable operations.
	 * @param Pcov_Navigation           $navigation Current dashboard service.
	 * @param array                     $page_callbacks Actual login, registration and password_reset readiness callbacks.
	 */
	public function __construct( \wpdb $database, Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_OperationRepository $operations, Pcov_Navigation $navigation, array $page_callbacks = array() ) {
		$this->pcov_actors      = $actors;
		$this->pcov_policy      = $policy;
		$this->pcov_definitions = $definitions;
		$this->pcov_navigation  = $navigation;
		$this->pcov_setup       = new Pcov_Setup( $definitions, $actors, $policy, $operations, $navigation, $database, $page_callbacks );
		$this->pcov_health      = new Pcov_Health(
			$actors,
			$policy,
			Pcov_Health::pcov_schema(),
			static fn( string $suffix ) => Pcov_Health::pcov_inspect( $database, $suffix ),
			static fn( array $suffixes ) => Pcov_Schema::pcov_repair( $database, $suffixes ),
			array(
				'system_pages' => array(
					'label' => __( 'System pages and handlers', 'portalcove' ),
					'read'  => array( $this, 'pcov_page_health' ),
					'url'   => Pcov_AdminNavigation::pcov_url( 'overview' ),
				),
			)
		);
		$this->pcov_activity    = new Pcov_ActivityLog(
			$database,
			$actors,
			$policy,
			array(
				'pcov_setup_apply'   => 'configuration',
				'pcov_health_repair' => 'configuration',
			)
		);
	}
	/**
	 * Registers current-screen processing and scoped enhancement once.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		if ( $this->pcov_registered ) {
			return; }
		$this->pcov_registered = true;
		add_action( 'admin_init', array( $this, 'pcov_prepare' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'pcov_assets' ) );
	}
	/**
	 * Enqueues enhancements only on the actual Overview and Tools screens.
	 *
	 * @since 0.1.0
	 * @param string $hook Current native screen suffix.
	 */
	public function pcov_assets( string $hook ): void {
		if ( in_array( $hook, array( 'toplevel_page_pcov-overview', 'portalcove_page_pcov-overview', 'portalcove_page_pcov-tools' ), true ) && current_user_can( 'pcov_manage' ) && current_user_can( 'manage_options' ) ) {
			wp_enqueue_script( 'pcov-tools', PCOV_URL . 'assets/js/pcov-tools.js', array(), PCOV_VERSION, true );
		}
	}
	/**
	 * Handles only an owned page's finite normal POST command.
	 *
	 * @since 0.1.0
	 */
	public function pcov_prepare(): void {
		$page = filter_input( INPUT_GET, 'page', FILTER_UNSAFE_RAW );
		if ( ! in_array( $page, array( 'pcov-overview', 'pcov-tools' ), true ) || 'POST' !== filter_input( INPUT_SERVER, 'REQUEST_METHOD', FILTER_UNSAFE_RAW ) ) {
			return; }
		$actor = $this->pcov_current();
		if ( is_wp_error( $actor ) ) {
			$this->pcov_feedback( $actor );
			return; }
		$input = filter_input_array( INPUT_POST, FILTER_UNSAFE_RAW );
		if ( ! is_array( $input ) || strlen( (string) wp_json_encode( $input ) ) > 262144 || ! is_string( $input['pcov_tool'] ?? null ) || ! is_string( $input['nonce'] ?? null ) ) {
			$this->pcov_feedback( self::pcov_error( 400 ) );
			return;
		}
		$command  = $input['pcov_tool'];
		$overview = 'pcov-overview' === $page;
		$keys     = array(
			'setup_report'       => array( 'pcov_tool', 'nonce', 'pages', 'dashboard_id', 'layout', 'shell' ),
			'setup_apply'        => array( 'pcov_tool', 'nonce', 'selection', 'expected_revision', 'report_key', 'operation_id' ),
			'health_repair'      => array( 'pcov_tool', 'nonce', 'report_key' ),
			'activity_retention' => array( 'pcov_tool', 'nonce', 'expected_revision', 'retention_days' ),
			'activity_clear'     => array( 'pcov_tool', 'nonce', 'expected_revision', 'retention_days', 'confirm_clear' ),
		);
		if ( ! isset( $keys[ $command ] ) || in_array( $command, array( 'setup_report', 'setup_apply' ), true ) !== $overview || array_diff( array_keys( $input ), $keys[ $command ] ) || array_diff( $keys[ $command ], array_keys( $input ) ) ) {
			$this->pcov_feedback( self::pcov_error( 400 ) );
			return;
		}
		$result = self::pcov_error( 400 );
		if ( 'setup_report' === $command ) {
			if ( ! wp_verify_nonce( $input['nonce'], 'pcov_setup_report' ) ) {
				$this->pcov_feedback( self::pcov_error( 403 ) );
				return; }
			$selection = self::pcov_selection( $input );
			$result    = is_wp_error( $selection ) ? $selection : $this->pcov_setup->pcov_report( $selection );
			if ( ! is_wp_error( $result ) ) {
				$this->pcov_selection = $selection;
				$this->pcov_review    = $result; }
		} elseif ( 'setup_apply' === $command ) {
			$selection = is_string( $input['selection'] ) ? Pcov_RequestJson::pcov_decode( $input['selection'] ) : self::pcov_error( 400 );
			$revision  = self::pcov_integer( $input['expected_revision'], 0 );
			if ( is_wp_error( $selection ) || null === $revision || ! is_string( $input['report_key'] ) || ! is_string( $input['operation_id'] ) ) {
				$this->pcov_feedback( self::pcov_error( 400 ) );
				return; }
			$this->pcov_selection = $selection;
			$result               = $this->pcov_setup->pcov_apply( $selection, $revision, $input['report_key'], $input['nonce'], $input['operation_id'] );
			if ( is_wp_error( $result ) ) {
				$review = $this->pcov_setup->pcov_report( $selection );
				if ( is_array( $review ) && $review['report_key'] === $input['report_key'] && $review['revision'] === $revision ) {
					$review['operation_id'] = $input['operation_id'];
					$review['nonce']        = $input['nonce'];
					$this->pcov_review      = $review;
				}
			} else {
				$this->pcov_selection = array();
				$this->pcov_review    = null;
			}
		} elseif ( 'health_repair' === $command ) {
			$result = is_string( $input['report_key'] ) ? $this->pcov_health->pcov_repair( $input['report_key'], $input['nonce'] ) : self::pcov_error( 400 );
		} else {
			$revision = self::pcov_integer( $input['expected_revision'], 0 );
			$days     = self::pcov_integer( $input['retention_days'], 1 );
			if ( null !== $revision && null !== $days && ( 'activity_clear' !== $command || '1' === $input['confirm_clear'] ) ) {
				$result = $this->pcov_activity->pcov_update( 'activity_clear' === $command ? 'clear' : 'retention', $revision, $days, $input['nonce'] );
			}
		}
		if ( ! is_wp_error( $result ) && in_array( $command, array( 'setup_apply', 'health_repair' ), true ) ) {
			$recorded = $this->pcov_activity->pcov_record( 'pcov_' . $command, 'success', wp_create_nonce( 'pcov_activity_record' ) );
			if ( is_wp_error( $recorded ) ) {
				$this->pcov_notice = array(
					'status'  => 'error',
					'message' => __( 'The action completed, but its activity record could not be saved.', 'portalcove' ),
				);
				return;
			}
		}
		$this->pcov_feedback( $result );
	}
	/**
	 * Renders actual reports and authorized choices inside the existing frame.
	 *
	 * @since 0.1.0
	 * @param array $view Current finite admin frame.
	 */
	public function pcov_screen( array $view ): void {
		$actor = $this->pcov_current();
		if ( is_wp_error( $actor ) ) {
			echo '<p role="alert">' . esc_html( $actor->get_error_message() ) . '</p>';
			return; }
		$key            = $view['key'] ?? '';
		$view['notice'] = $this->pcov_notice;
		if ( 'overview' === $key ) {
			$view['setup']          = $this->pcov_review ?? $this->pcov_setup->pcov_report( $this->pcov_selection );
			$view['setup_reviewed'] = null !== $this->pcov_review;
			$view['setup_action']   = Pcov_AdminNavigation::pcov_url( 'overview' );
			$view['pages']          = array();
			$pages                  = get_posts(
				array(
					'post_type'        => 'page',
					'post_status'      => 'publish',
					'posts_per_page'   => 100,
					'orderby'          => 'title',
					'order'            => 'ASC',
					'has_password'     => false,
					'suppress_filters' => false,
				)
			);
			foreach ( $pages as $page ) {
				if ( current_user_can( 'edit_post', $page->ID ) && Pcov_Context::pcov_local_url( (string) get_permalink( $page ) ) ) {
					$view['pages'][] = array(
						'id'    => $page->ID,
						'title' => $page->post_title,
					);
				}
			}
			$view['dashboards'] = $this->pcov_dashboards( $actor );
			require_once PCOV_PATH . 'admin/overview.php';
			pcov_render_overview( $view );
		} elseif ( 'tools' === $key ) {
			$query                  = $this->pcov_activity_query();
			$view['health']         = $this->pcov_health->pcov_report();
			$view['activity']       = is_wp_error( $query ) ? $query : $this->pcov_activity->pcov_list( $query );
			$view['activity_query'] = is_array( $query ) ? $query : array();
			$view['tool_action']    = Pcov_AdminNavigation::pcov_url( 'tools' );
			$view['filter_url']     = admin_url( 'admin.php' );
			$view['links']          = array(
				array(
					'url'   => Pcov_AdminNavigation::pcov_url( 'overview' ),
					'label' => __( 'Review setup', 'portalcove' ),
				),
				array(
					'url'   => Pcov_AdminNavigation::pcov_url( 'export-import' ),
					'label' => __( 'Export/Import', 'portalcove' ),
				),
				array(
					'url'   => Pcov_AdminNavigation::pcov_url( 'settings' ),
					'label' => __( 'Page settings', 'portalcove' ),
				),
			);
			require_once PCOV_PATH . 'admin/tools.php';
			pcov_render_tools( $view );
		}
	}
	/**
	 * Reports actual assigned pages and handler availability without pretending setup is complete.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Actual safe configuration status.
	 */
	public function pcov_page_health(): array|\WP_Error {
		$report = $this->pcov_setup->pcov_report();
		if ( is_wp_error( $report ) ) {
			return $report; }
		foreach ( $report['items'] as $item ) {
			if ( 'ok' !== $item['status'] || true !== $item['ready'] ) {
				return array(
					'status'  => 'warning',
					'message' => __( 'Review missing system pages or unavailable account handlers in Overview.', 'portalcove' ),
				);
			}
		}
		return array(
			'status'  => 'ok',
			'message' => __( 'The four system pages and their current handlers are configured.', 'portalcove' ),
		);
	}
	/**
	 * Resolves fresh native and saved access before exposing any tools.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Current actor or refusal.
	 */
	private function pcov_current(): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'pcov_manage' ) ) {
			return self::pcov_error( 403 ); }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_report_read',
			array(
				'kind'     => 'definition',
				'type'     => 'tools',
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		return is_wp_error( $decision ) ? $decision : $actor;
	}
	/**
	 * Reads a bounded collection through current definition and navigation policy.
	 *
	 * @since 0.1.0
	 * @param array $actor Current authorized actor.
	 * @return array Authorized enabled dashboard choices.
	 */
	private function pcov_dashboards( array $actor ): array {
		$scope = $this->pcov_policy->pcov_scope(
			$actor,
			'pcov_definition_read',
			array(
				'kind' => 'definition',
				'type' => 'dashboard',
			),
			array()
		);
		if ( is_wp_error( $scope ) ) {
			return array(); }
		$page = $this->pcov_definitions->pcov_list_definitions(
			'dashboard',
			$scope,
			array(
				'page'     => 1,
				'per_page' => 100,
			)
		);
		if ( is_wp_error( $page ) ) {
			return array(); }
		$items = array();
		foreach ( $page['items'] as $definition ) {
			if ( 'enabled' === $definition['state'] && ! is_wp_error( $this->pcov_navigation->pcov_load( $definition['id'] ) ) ) {
				$items[] = array(
					'id'    => $definition['id'],
					'title' => $definition['payload']['title'] ?? __( 'Dashboard', 'portalcove' ),
				);
			}
		}
		return $items;
	}
	/**
	 * Normalizes only the actual setup selectors without coercing malformed identifiers.
	 *
	 * @since 0.1.0
	 * @param array $input Native form fields.
	 * @return array|\WP_Error Typed selection or refusal.
	 */
	private static function pcov_selection( array $input ): array|\WP_Error {
		if ( ! is_array( $input['pages'] ) || count( $input['pages'] ) !== 4 || array_diff( array_keys( $input['pages'] ), array( 'portal', 'login', 'registration', 'password_reset' ) ) ) {
			return self::pcov_error( 400 ); }
		$pages = array();
		foreach ( $input['pages'] as $role => $value ) {
			if ( in_array( $value, array( 'keep', 'create' ), true ) ) {
				$pages[ $role ] = $value; } else {
							$id = self::pcov_integer( $value, 1 );
				if ( null === $id ) {
					return self::pcov_error( 400 );
				} $pages[ $role ] = $id; }
		}
		$dashboard = self::pcov_integer( $input['dashboard_id'], 0 );
		if ( null === $dashboard || ! in_array( $input['layout'], array( 'sidebar', 'horizontal' ), true ) || ! in_array( $input['shell'], array( 'contained', 'canvas' ), true ) ) {
			return self::pcov_error( 400 ); }
		return array(
			'pages'        => $pages,
			'dashboard_id' => $dashboard,
			'layout'       => $input['layout'],
			'shell'        => $input['shell'],
		);
	}
	/**
	 * Reads only the finite activity filters; malformed pages remain visible failures.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Typed current query.
	 */
	private function pcov_activity_query(): array|\WP_Error {
		$search   = filter_input( INPUT_GET, 'activity_search', FILTER_UNSAFE_RAW );
		$category = filter_input( INPUT_GET, 'activity_category', FILTER_UNSAFE_RAW );
		$raw      = filter_input( INPUT_GET, 'activity_page', FILTER_UNSAFE_RAW );
		$page     = null === $raw ? 1 : self::pcov_integer( $raw, 1 );
		if ( ( null !== $search && ! is_string( $search ) ) || ( null !== $category && ! is_string( $category ) ) || null === $page ) {
			return self::pcov_error( 400 ); }
		return array(
			'search'   => $search ?? '',
			'category' => $category ?? '',
			'page'     => $page,
			'per_page' => 25,
		);
	}
	/**
	 * Parses a finite native form identifier or revision without overflow.
	 *
	 * @since 0.1.0
	 * @param mixed $value Native field scalar.
	 * @param int   $minimum Lowest accepted integer.
	 * @return int|null Exact integer or refusal.
	 */
	private static function pcov_integer( mixed $value, int $minimum ): ?int {
		return is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]{0,15})$/D', $value ) && (float) $value <= 9007199254740991 && (int) $value >= $minimum ? (int) $value : null;
	}
	/**
	 * Keeps actual failures and successful commands visible on the same request.
	 *
	 * @since 0.1.0
	 * @param array|\WP_Error $result Actual service outcome.
	 */
	private function pcov_feedback( array|\WP_Error $result ): void {
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			status_header( is_array( $data ) && is_int( $data['status'] ?? null ) ? $data['status'] : 400 );
			$this->pcov_notice = array(
				'status'  => 'error',
				'message' => $result->get_error_message(),
			);
		} else {
			$this->pcov_notice = array(
				'status'  => 'success',
				'message' => __( 'The requested action completed.', 'portalcove' ),
			); }
	}
	/**
	 * Returns a safe finite transport refusal.
	 *
	 * @since 0.1.0
	 * @param int $status Actual HTTP status.
	 * @return \WP_Error Safe request failure.
	 */
	private static function pcov_error( int $status ): \WP_Error {
		return new \WP_Error( 'pcov_tools_request_invalid', __( 'This tool request is invalid or your session has expired. Reload the current page and review its values.', 'portalcove' ), array( 'status' => $status ) );
	}
}
