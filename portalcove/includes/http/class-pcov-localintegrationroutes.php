<?php
/**
 * Native authenticated transport for finite local integration selections.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Keeps local integration commands separate from unrelated integration values.
 *
 * @since 0.1.0
 */
final class Pcov_LocalIntegrationRoutes {
	/**
	 * Current selected local integration service.
	 *
	 * @var Pcov_LocalIntegrationSettings
	 */
	private Pcov_LocalIntegrationSettings $pcov_settings;
	/**
	 * Binds the owner settings service.
	 *
	 * @since 0.1.0
	 * @param Pcov_LocalIntegrationSettings $settings Current local integration settings.
	 */
	public function __construct( Pcov_LocalIntegrationSettings $settings ) {
		$this->pcov_settings = $settings; }
	/**
	 * Registers the finite REST hook once during application composition.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_register(): void {
		add_action( 'rest_api_init', array( $this, 'pcov_routes' ) ); }
	/**
	 * Installs only current-read and exact-scope save routes.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_routes(): void {
		register_rest_route(
			'portalcove/v1',
			'/settings/local-integrations/(?P<key>acf|events|buddypress|yoast)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'pcov_read' ),
					'permission_callback' => array( $this, 'pcov_authenticated' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'pcov_save' ),
					'permission_callback' => array( $this, 'pcov_authenticated' ),
				),
			)
		);
	}
	/**
	 * Verifies the current native session and native REST nonce.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual browser request.
	 * @return bool|\WP_Error Native authenticated result.
	 */
	public function pcov_authenticated( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() || wp_validate_auth_cookie( '', 'logged_in' ) !== get_current_user_id() || ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return Pcov_LocalIntegrationSettings::pcov_error( 'pcov_forbidden', 403 ); }
		return true;
	}
	/**
	 * Opens only the current authorized owner mapping view.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual current request.
	 * @return array|\WP_Error Current view.
	 */
	public function pcov_read( \WP_REST_Request $request ): array|\WP_Error {
		$auth = $this->pcov_authenticated( $request );
		return is_wp_error( $auth ) ? $auth : $this->pcov_settings->pcov_load( (string) $request->get_param( 'key' ) );
	}
	/**
	 * Accepts only typed selections, revision and the dedicated action nonce.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual current request.
	 * @return array|\WP_Error Reopened view or refusal.
	 */
	public function pcov_save( \WP_REST_Request $request ): array|\WP_Error {
		$auth = $this->pcov_authenticated( $request );
		if ( is_wp_error( $auth ) ) {
			return $auth; }
		$input = $request->get_json_params();
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'revision', 'nonce', 'values' ) ) || ! is_int( $input['revision'] ?? null ) || ! is_string( $input['nonce'] ?? null ) || ! is_array( $input['values'] ?? null ) ) {
			return Pcov_LocalIntegrationSettings::pcov_error( 'pcov_local_mapping_invalid', 400 ); }
		return $this->pcov_settings->pcov_save( (string) $request->get_param( 'key' ), $input['values'], $input['revision'], $input['nonce'] );
	}
}
