<?php
/**
 * Plugin-owned admin frame, finite settings screens and view integration.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Registers real owned destinations and delegates domain screens explicitly.
 *
 * @since 0.1.0
 */
final class Pcov_Admin {
	/**
	 * Finite settings domain service.
	 *
	 * @since 0.1.0
	 * @var Pcov_AdminSettings
	 */
	private Pcov_AdminSettings $pcov_settings;
	/**
	 * Explicit render callbacks for independently implemented domain destinations.
	 *
	 * @since 0.1.0
	 * @var array<string,callable>
	 */
	private array $pcov_views;
	/**
	 * Verified delivered full guide, or null for the real Instructions fallback.
	 *
	 * @since 0.1.0
	 * @var string|null
	 */
	private ?string $pcov_guide_url;
	/**
	 * Request-local recoverable save failure, never persisted as a receipt.
	 *
	 * @since 0.1.0
	 * @var array|null
	 */
	private ?array $pcov_submission = null;
	/**
	 * Prevents duplicate hook registration for this instance.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private bool $pcov_registered = false;
	/**
	 * Binds common settings and finite, trusted domain view callbacks.
	 *
	 * @since 0.1.0
	 * @param Pcov_AdminSettings $settings Authorizing common settings service.
	 * @param array              $views Optional. Callbacks for finite product, notification and tool destinations; default empty.
	 * @param string|null        $guide_url Optional. Verified delivered guide URL; default null uses Instructions.
	 * @throws \InvalidArgumentException When a renderer key, callable or supplied guide URL is invalid.
	 */
	public function __construct( Pcov_AdminSettings $settings, array $views = array(), ?string $guide_url = null ) {
		if ( null !== $guide_url ) {
			$parts = wp_parse_url( $guide_url );
			if ( ! is_array( $parts ) || ! in_array( $parts['scheme'] ?? null, array( 'https', 'http' ), true ) || ! is_string( $parts['host'] ?? null ) || '' === $parts['host'] || isset( $parts['user'] ) || isset( $parts['pass'] ) || strlen( $guide_url ) > 2048 || esc_url_raw( $guide_url, array( 'https', 'http' ) ) !== $guide_url ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove guide destination.' );
			}
		}
		$allowed = array( 'overview', 'dashboards', 'forms', 'directories', 'settings', 'access', 'billing', 'notifications', 'email-transport', 'delivery', 'advanced', 'tools', 'export-import', 'instructions' );
		foreach ( $views as $key => $view ) {
			if ( ! in_array( $key, $allowed, true ) || ! is_callable( $view ) ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove admin renderer.' ); }
		}
		$this->pcov_settings  = $settings;
		$this->pcov_views     = $views;
		$this->pcov_guide_url = $guide_url;
	}
	/**
	 * Registers the finite menus and scoped admin enhancement hooks once.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		if ( $this->pcov_registered ) {
			return; }
		$this->pcov_registered = true;
		add_action( 'admin_menu', array( $this, 'pcov_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'pcov_assets' ) );
	}
	/**
	 * Registers PortalCove as its own parent and keeps both menus ordered.
	 *
	 * @since 0.1.0
	 */
	public function pcov_menu(): void {
		if ( ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		add_menu_page(
			__( 'PortalCove', 'portalcove' ),
			__( 'PortalCove', 'portalcove' ),
			'pcov_manage',
			'pcov-overview',
			function (): void {
				$this->pcov_render( 'overview' );
			},
			'dashicons-screenoptions',
			58
		);
		foreach ( Pcov_AdminNavigation::pcov_items() as $key => $item ) {
			if ( $item['external'] ) {
				add_submenu_page( 'pcov-overview', $item['label'], $item['label'], 'pcov_manage', $item['url'] );
				continue; }
			$hook = add_submenu_page(
				'pcov-overview',
				$item['label'],
				$item['label'],
				'pcov_manage',
				'pcov-' . $key,
				'overview' === $key ? '' : function () use ( $key ): void {
					$this->pcov_render( $key );
				}
			);
			if ( is_string( $hook ) ) {
				add_action(
					'load-' . $hook,
					function () use ( $key ): void {
							$this->pcov_prepare( $key );
					}
				); }
		}
	}
	/**
	 * Loads frame assets only where their owned UI component is rendered.
	 *
	 * @since 0.1.0
	 * @param string $hook Current WordPress screen hook suffix.
	 */
	public function pcov_assets( string $hook ): void {
		if ( ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
			return; }
		$owned = 'toplevel_page_pcov-overview' === $hook || 0 === strpos( $hook, 'portalcove_page_pcov-' );
		if ( $owned ) {
			wp_enqueue_style( 'pcov-admin', plugins_url( 'assets/css/pcov-admin.css', PCOV_FILE ), array(), PCOV_VERSION ); }
		// The owned Support submenu is present throughout wp-admin for this audience.
		wp_enqueue_script( 'pcov-admin', plugins_url( 'assets/js/pcov-admin.js', PCOV_FILE ), array(), PCOV_VERSION, true );
	}
	/**
	 * Handles only the loaded settings screen's nonce-bound complete form scope.
	 *
	 * @since 0.1.0
	 * @param string $key Exact loaded local destination.
	 */
	public function pcov_prepare( string $key ): void {
		if ( ! in_array( $key, array( 'settings', 'advanced' ), true ) || 'POST' !== filter_input( INPUT_SERVER, 'REQUEST_METHOD', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) {
			return; }
		$group = 'settings' === $key ? 'general' : 'advanced';
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'pcov_settings_' . $group ) ) {
			$this->pcov_submission = array(
				'key'      => $key,
				'input'    => array(),
				'revision' => null,
				'error'    => new \WP_Error( 'pcov_forbidden', __( 'Your session could not be verified. Reload this page before saving.', 'portalcove' ), array( 'status' => 403 ) ),
			);
			status_header( 403 );
			return;
		}
		// Read original SAPI form values; the typed service rejects malformed IDs before normalization.
		$submitted = filter_input( INPUT_POST, 'pcov_values', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
		$input     = is_array( $submitted ) ? $submitted : array();
		$raw       = filter_input( INPUT_POST, 'pcov_revision' );
		$revision  = is_string( $raw ) && 1 === preg_match( '/^(0|[1-9][0-9]{0,15})$/D', $raw ) && (float) $raw <= min( PHP_INT_MAX, 9007199254740991 ) ? (int) $raw : null;
		$result    = null === $revision ? new \WP_Error( 'pcov_invalid_request', __( 'Reload this page before saving its settings.', 'portalcove' ), array( 'status' => 400 ) ) : $this->pcov_settings->pcov_save( $group, $input, $revision, $nonce );
		if ( is_wp_error( $result ) ) {
			$this->pcov_submission = array(
				'key'      => $key,
				'input'    => $input,
				'revision' => $revision,
				'error'    => $result,
			);
			$data                  = $result->get_error_data();
			status_header( is_array( $data ) && isset( $data['status'] ) ? $data['status'] : 400 );
			return;
		}
		wp_safe_redirect( add_query_arg( 'pcov-saved', '1', Pcov_AdminNavigation::pcov_url( $key ) ) );
		exit;
	}
	/**
	 * Renders an authorized real destination inside the shared owned frame.
	 *
	 * @since 0.1.0
	 * @param string $key Exact destination key selected by a registered callback.
	 */
	public function pcov_render( string $key ): void {
		$items = Pcov_AdminNavigation::pcov_items();
		if ( ! isset( $items[ $key ] ) || $items[ $key ]['external'] ) {
			wp_die( esc_html__( 'The requested page is unavailable.', 'portalcove' ), '', array( 'response' => 404 ) ); }
		$permission = $this->pcov_settings->pcov_check_access();
		if ( is_wp_error( $permission ) ) {
			$error_data = $permission->get_error_data();
			$response   = is_array( $error_data ) && is_int( $error_data['status'] ?? null ) ? $error_data['status'] : 403;
			status_header( $response );
			wp_die( esc_html( $permission->get_error_message() ), '', array( 'response' => null ) ); }
		$pcov_view = array(
			'key'               => $key,
			'title'             => $items[ $key ]['label'],
			'navigation'        => $items,
			'docs_url'          => $this->pcov_guide_url ?? Pcov_AdminNavigation::pcov_url( 'instructions' ),
			'support_url'       => Pcov_AdminNavigation::pcov_url( 'support' ),
			'logo_url'          => plugins_url( 'assets/images/pcov-settings-logo.png', PCOV_FILE ),
			'submission'        => $this->pcov_submission,
			'settings'          => null,
			'advanced_renderer' => 'advanced' === $key ? ( $this->pcov_views['advanced'] ?? null ) : null,
			'saved'             => 1 === filter_input( INPUT_GET, 'pcov-saved', FILTER_VALIDATE_INT ),
		);
		if ( in_array( $key, array( 'settings', 'advanced' ), true ) ) {
			$snapshot              = $this->pcov_settings->pcov_load( 'settings' === $key ? 'general' : 'advanced' );
			$pcov_view['settings'] = $snapshot;
			if ( is_array( $snapshot ) ) {
				$pcov_view['revision'] = $snapshot['revision'];
				$pcov_view['values']   = $snapshot['values'];
				if ( null !== $this->pcov_submission && $key === $this->pcov_submission['key'] ) {
					$pcov_view['values'] = array_replace( $snapshot['values'], array_intersect_key( $this->pcov_submission['input'], $snapshot['values'] ) );
					if ( null !== $this->pcov_submission['revision'] ) {
						$pcov_view['revision'] = $this->pcov_submission['revision']; }
				}
			}
		}
		$pcov_render = function () use ( $key, $pcov_view ): void {
			if ( 'settings' === $key || 'advanced' === $key ) {
				require PCOV_PATH . 'admin/' . ( 'settings' === $key ? 'settings.php' : 'advanced.php' );
				if ( 'settings' === $key && isset( $this->pcov_views['settings'] ) ) {
					( $this->pcov_views['settings'] )( $pcov_view );
				}
			} elseif ( 'instructions' === $key && ! isset( $this->pcov_views['instructions'] ) ) {
							$this->pcov_instructions( $pcov_view ); } elseif ( isset( $this->pcov_views[ $key ] ) ) {
							( $this->pcov_views[ $key ] )( $pcov_view ); } else {
								echo '<div class="pcov-admin__notice pcov-admin__notice--error" role="alert"><p>' . esc_html__( 'This screen is unavailable. Contact your site administrator to finish configuring it.', 'portalcove' ) . '</p></div>'; }
		};
		require PCOV_PATH . 'admin/frame.php';
	}
	/**
	 * Provides the current product's concise task and recovery quick reference.
	 *
	 * @since 0.1.0
	 * @param array $view Safe frame data and actual navigation links.
	 */
	private function pcov_instructions( array $view ): void {
		echo '<section class="pcov-admin__panel"><h2>' . esc_html__( 'Build a controlled frontend workspace', 'portalcove' ) . '</h2><p>' . esc_html__( 'PortalCove lets you configure dashboards and forms for the work your members are allowed to perform. Permissions apply to saved records and submitted actions.', 'portalcove' ) . '</p><p><a href="' . esc_url( $view['docs_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Full Documentation', 'portalcove' ) . '</a></p><ol>';
		foreach ( array(
			'settings'   => __( 'Choose published pages for the portal, sign-in, registration and password reset routes in Settings.', 'portalcove' ),
			'dashboards' => __( 'Create a dashboard and arrange its permitted panels and navigation.', 'portalcove' ),
			'forms'      => __( 'Configure a form, its target and its fields before enabling member submissions.', 'portalcove' ),
			'access'     => __( 'Set the audience and allowed operations in Access. Audience visibility does not grant permission to edit a record.', 'portalcove' ),
		) as $key => $text ) {
			echo '<li><a href="' . esc_url( Pcov_AdminNavigation::pcov_url( $key ) ) . '">' . esc_html( $view['navigation'][ $key ]['label'] ) . '</a> — ' . esc_html( $text ) . '</li>';
		}
		echo '</ol></section><section class="pcov-admin__panel"><h2>' . esc_html__( 'Save settings and resolve conflicts', 'portalcove' ) . '</h2><p>' . esc_html__( 'Save Settings changes only the four page routes. Save Advanced Settings changes the displayed Advanced options. Switching an Advanced category does not save or run an operation.', 'portalcove' ) . '</p><p>' . esc_html__( 'If another window saved newer settings, your save is refused. Keep your intended values, reload the current settings and review the differences before saving again.', 'portalcove' ) . '</p><p>' . esc_html__( 'A missing integration affects its own workflow. Read the relevant setup notice; other configured portal work remains available.', 'portalcove' ) . '</p></section><section class="pcov-admin__panel"><h2>' . esc_html__( 'Data retention', 'portalcove' ) . '</h2><p>' . esc_html__( 'Deactivating PortalCove retains its data. Uninstall also retains data by default. The explicit removal option in Advanced applies only when the plugin is deleted; user-owned WordPress content is retained.', 'portalcove' ) . '</p><p><a href="' . esc_url( Pcov_AdminNavigation::pcov_url( 'advanced' ) ) . '">' . esc_html__( 'Review Advanced Settings', 'portalcove' ) . '</a></p></section>';
	}
}
