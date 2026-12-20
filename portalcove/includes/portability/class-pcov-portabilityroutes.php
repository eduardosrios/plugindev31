<?php
/**
 * Finite protected portability transport.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;}
/**
 * Connects actual export, inspection, explicit import and field cloning callbacks.
 *
 * @since 0.1.0
 */
final class Pcov_PortabilityRoutes {
	/**
	 * Current resolver-issued actors.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Actual finite portability facade.
	 *
	 * @since 0.1.0
	 * @var Pcov_PortabilityService
	 */
	private Pcov_PortabilityService $pcov_service;
	/**
	 * Current complete field cloning service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Field_Cloning
	 */
	private Pcov_Field_Cloning $pcov_cloning;
	/**
	 * Receives actual current services without installing shared application hooks.
	 *
	 * @since 0.1.0
	 * @param Pcov_ActorResolver      $actors Actual actor issuer.
	 * @param Pcov_PortabilityService $service Actual finite facade.
	 * @param Pcov_Field_Cloning      $cloning Typed field copy service.
	 */
	public function __construct( Pcov_ActorResolver $actors, Pcov_PortabilityService $service, Pcov_Field_Cloning $cloning ) {
		$this->pcov_actors  = $actors;
		$this->pcov_service = $service;
		$this->pcov_cloning = $cloning;}
	/**
	 * Registers only the four selected protected POST operations.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		foreach ( array( 'export', 'inspect', 'import', 'clone-field' ) as $action ) {
			register_rest_route(
				'portalcove/v1',
				'/portability/' . $action,
				array(
					'methods'             => 'POST',
					'permission_callback' => array( $this, 'pcov_permission' ),
					'callback'            => array( $this, 'pcov_handle' ),
				)
			);}}
	/**
	 * Checks native owner capabilities and authenticated REST nonce before parsing input.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return true|\WP_Error Current browser permission.
	 */
	public function pcov_permission( \WP_REST_Request $request ): true|\WP_Error {
		return current_user_can( 'manage_options' ) && current_user_can( 'pcov_manage' ) && wp_verify_nonce( $request->get_header( 'x_wp_nonce' ), 'wp_rest' ) ? true : Pcov_Export::pcov_error( 'pcov_forbidden', 403 );}
	/**
	 * Dispatches finite typed input without posted actors, callbacks or raw download names.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return \WP_REST_Response|\WP_Error Actual source result.
	 */
	public function pcov_handle( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body;
		}if ( ! is_array( $body ) ) {
			return Pcov_Export::pcov_error( 'pcov_portability_schema', 400 );
		}$action = basename( $request->get_route() );
		switch ( $action ) {
			case 'export':
				if ( array_keys( $body ) !== array( 'selection' ) || ! is_array( $body['selection'] ) ) {
					return Pcov_Export::pcov_error( 'pcov_portability_selection', 400 );
				}$result = $this->pcov_service->pcov_export( $actor, $body['selection'] );
				break;
			case 'inspect':
				if ( array_keys( $body ) !== array( 'json' ) || ! is_string( $body['json'] ) ) {
					return Pcov_Export::pcov_error( 'pcov_portability_schema', 400 );
				}$result = $this->pcov_service->pcov_inspect( $actor, $body['json'] );
				break;
			case 'import':
				if ( array_diff( array_keys( $body ), array( 'selection', 'confirmed', 'confirmation_nonce', 'operation_id' ) ) || ! is_array( $body['selection'] ?? null ) || true !== ( $body['confirmed'] ?? null ) || ! is_string( $body['confirmation_nonce'] ?? null ) || ! is_string( $body['operation_id'] ?? null ) ) {
					return Pcov_Export::pcov_error( 'pcov_portability_confirmation', 400 );
				}$result = $this->pcov_service->pcov_import(
					$actor,
					$body['selection'],
					array(
						'confirmed'    => true,
						'nonce'        => $body['confirmation_nonce'],
						'operation_id' => $body['operation_id'],
						'operation'    => 'pcov_configuration_import',
					)
				);
				break;
			default:
				if ( array_diff( array_keys( $body ), array( 'kind', 'id', 'revision', 'field_id' ) ) || ! is_string( $body['kind'] ?? null ) || ! is_int( $body['id'] ?? null ) || ! is_int( $body['revision'] ?? null ) || ! is_string( $body['field_id'] ?? null ) ) {
					return Pcov_Export::pcov_error( 'pcov_portability_schema', 400 );
				}$result = $this->pcov_cloning->pcov_clone( $actor, $body['kind'], $body['id'], $body['revision'], $body['field_id'], $request->get_header( 'x_wp_nonce' ) );}
		if ( is_wp_error( $result ) ) {
			return $result;
		}$response = new \WP_REST_Response( $result, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		if ( 'export' === $action ) {
			$response->header( 'Content-Disposition', 'attachment; filename="portalcove-configuration.json"' );
			$response->header( 'X-Content-Type-Options', 'nosniff' );
		}return $response;
	}
}
