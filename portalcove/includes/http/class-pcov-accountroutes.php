<?php
/**
 * Finite native account REST endpoints.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Converts browser input into current compiled account commands.
 *
 * @since 0.1.0
 */
final class Pcov_AccountRoutes {
	/**
	 * Actual composed account module.
	 *
	 * @since 0.1.0
	 * @var Pcov_AccountModule
	 */
	private Pcov_AccountModule $pcov_module;
	/**
	 * Shared issued actors.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current saved form compiler.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Receives concrete source services without registering them twice.
	 *
	 * @since 0.1.0
	 * @param Pcov_AccountModule $module Actual account composition.
	 * @param Pcov_ActorResolver $actors Shared actor issuer.
	 * @param Pcov_FormService   $forms Current form compiler.
	 */
	public function __construct( Pcov_AccountModule $module, Pcov_ActorResolver $actors, Pcov_FormService $forms ) {
		$this->pcov_module = $module;
		$this->pcov_actors = $actors;
		$this->pcov_forms  = $forms;
	}
	/**
	 * Registers the finite authentication, registration, review and verification routes.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		foreach ( array( 'login', 'logout', 'request-reset', 'reset-password', 'change-password' ) as $action ) {
			register_rest_route(
				'portalcove/v1',
				'/auth/' . $action,
				array(
					'methods'             => 'POST',
					'permission_callback' => array( $this, 'pcov_permission' ),
					'callback'            => array( $this, 'pcov_authenticate' ),
				)
			);
		}
		register_rest_route(
			'portalcove/v1',
			'/accounts/forms/(?P<form_id>[1-9][0-9]*)/submission-ticket',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'pcov_permission' ),
				'callback'            => array( $this, 'pcov_ticket' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/accounts/forms/(?P<form_id>[1-9][0-9]*)/submissions',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'pcov_permission' ),
				'callback'            => array( $this, 'pcov_submit' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/accounts/verify',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'pcov_permission' ),
				'callback'            => array( $this, 'pcov_verify' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/accounts/requests',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'pcov_member_permission' ),
				'callback'            => array( $this, 'pcov_list' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/accounts/requests/review',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'pcov_member_permission' ),
				'callback'            => array( $this, 'pcov_review' ),
			)
		);
	}
	/**
	 * Checks actual same-origin browser requests before any command or challenge consumption.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return true|\WP_Error Current transport permission only.
	 */
	public function pcov_permission( \WP_REST_Request $request ): true|\WP_Error {
		if ( 0 < get_current_user_id() ) {
			return $this->pcov_member_permission( $request );
		}
		if ( 'GET' !== $request->get_method() ) {
			$origin = $request->get_header( 'origin' );
			if ( ! is_string( $origin ) || '' === $origin || ! Pcov_Passwords::pcov_local_url( trailingslashit( $origin ) ) ) {
				return Pcov_AccountModule::pcov_error( 'pcov_account_origin_invalid', 403 ); }
		}
		$browser = $this->pcov_module->pcov_browser();
		return is_wp_error( $browser ) ? $browser : true;
	}
	/**
	 * Preserves native authenticated cookie/REST CSRF checks.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return true|\WP_Error Native authenticated permission.
	 */
	public function pcov_member_permission( \WP_REST_Request $request ): true|\WP_Error {
		return 0 < get_current_user_id() && wp_verify_nonce( $request->get_header( 'x_wp_nonce' ), 'wp_rest' ) ? true : Pcov_AccountModule::pcov_error( 'pcov_auth_required', 403 );
	}
	/**
	 * Dispatches only a fixed native authentication operation.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return \WP_REST_Response|\WP_Error Actual source result.
	 */
	public function pcov_authenticate( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$input = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $input ) ) {
			return $input; }
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'ticket', 'input', 'challenge' ) ) || ! is_string( $input['ticket'] ?? null ) || ! is_array( $input['input'] ?? null ) || ( isset( $input['challenge'] ) && ! is_array( $input['challenge'] ) ) ) {
			return Pcov_AccountModule::pcov_error( 'pcov_auth_input_invalid', 400 ); }
		$route   = basename( $request->get_route() );
		$actions = array(
			'login'           => array( 'pcov_auth_login', 'login' ),
			'logout'          => array( 'pcov_auth_logout', 'logout' ),
			'request-reset'   => array( 'pcov_auth_request_reset', 'recovery' ),
			'reset-password'  => array( 'pcov_auth_reset_password', 'reset' ),
			'change-password' => array( 'pcov_auth_change_password', 'change' ),
		);
		if ( ! isset( $actions[ $route ] ) ) {
			return Pcov_AccountModule::pcov_error( 'pcov_auth_input_invalid', 400 ); }
		$actor = in_array( $route, array( 'logout', 'change-password' ), true ) ? $this->pcov_actors->pcov_current_user() : $this->pcov_actors->pcov_public( 'authentication' );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$context = $this->pcov_module->pcov_context( $actor, $actions[ $route ][0], $actions[ $route ][1], $input['ticket'], $input['challenge'] ?? null );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$service = $this->pcov_module->pcov_authentication();
		switch ( $route ) {
			case 'login':
				$result = $service->pcov_login( $actor, $input['input'], $context );
				break;
			case 'logout':
				$result = array() === $input['input'] ? $service->pcov_logout( $actor, $context ) : Pcov_AccountModule::pcov_error( 'pcov_auth_input_invalid', 400 );
				break;
			case 'request-reset':
				$result = $service->pcov_request_reset( $actor, $input['input'], $context );
				break;
			case 'reset-password':
				$result = $service->pcov_reset_password( $actor, $input['input'], $context );
				break;
			default:
				$result = $service->pcov_change_password( $actor, $input['input'], $context );
		}
		return $this->pcov_response( $result );
	}
	/**
	 * Issues only a current enabled registration form's final command ticket.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return \WP_REST_Response|\WP_Error Current saved form ticket.
	 */
	public function pcov_ticket( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( 0 !== get_current_user_id() || array_diff( array_keys( $request->get_query_params() ), array( 'mode', '_locale', 'rest_route' ) ) || 'final' !== ( $request->get_param( 'mode' ) ?? 'final' ) ) {
			return Pcov_AccountModule::pcov_error( 'pcov_account_registration_invalid', 400 ); }
		$form = $this->pcov_forms->pcov_load( (int) $request['form_id'] );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$actor = $this->pcov_actors->pcov_public( 'registration' );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$entry = $this->pcov_module->pcov_form_account(
			$actor,
			$form,
			array(
				'kind'     => 'user',
				'type'     => $form['target']['type'],
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		if ( is_wp_error( $entry ) ) {
			return $entry; }
		$ticket = $this->pcov_module->pcov_ticket( 'registration', $form['form_id'], $form['revision'] );
		if ( is_wp_error( $ticket ) ) {
			return $ticket; }
		return $this->pcov_response(
			array(
				'form_revision'     => $form['revision'],
				'post_id'           => null,
				'expected_revision' => null,
				'mode'              => 'final',
				'operation_id'      => explode( '.', $ticket )[0],
				'operation_nonce'   => $ticket,
			)
		);
	}
	/**
	 * Compiles user input against the actual saved form before final challenge and creation.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return \WP_REST_Response|\WP_Error Actual registration result.
	 */
	public function pcov_submit( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body; }
		if ( ! is_array( $body ) || array_diff( array_keys( $body ), array( 'form_revision', 'post_id', 'expected_revision', 'mode', 'operation_id', 'operation_nonce', 'input', 'challenge' ) ) || ! is_int( $body['form_revision'] ?? null ) || null !== ( $body['post_id'] ?? null ) || null !== ( $body['expected_revision'] ?? null ) || 'final' !== ( $body['mode'] ?? null ) || ! is_string( $body['operation_id'] ?? null ) || ! wp_is_uuid( $body['operation_id'], 4 ) || ! is_string( $body['operation_nonce'] ?? null ) || ! str_starts_with( $body['operation_nonce'], $body['operation_id'] . '.' ) || ! is_array( $body['input'] ?? null ) || ( isset( $body['challenge'] ) && ! is_array( $body['challenge'] ) ) ) {
			return Pcov_AccountModule::pcov_error( 'pcov_account_registration_invalid', 400 ); }
		$form = $this->pcov_forms->pcov_load( (int) $request['form_id'], $body['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$actor = $this->pcov_actors->pcov_public( 'registration' );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$target = array(
			'kind'     => 'user',
			'type'     => $form['target']['type'],
			'id'       => null,
			'revision' => null,
		);
		$patch  = $this->pcov_forms->pcov_validate( $actor, $form, $target, $body['input'], 'final' );
		if ( is_wp_error( $patch ) ) {
			return $patch; }
		$context = $this->pcov_module->pcov_context( $actor, 'pcov_account_register', 'registration', $body['operation_nonce'], $body['challenge'] ?? null, $form );
		if ( is_wp_error( $context ) ) {
			return $context; }
		return $this->pcov_response( $this->pcov_module->pcov_registration()->pcov_register( $actor, $form, $patch, $context ) );
	}
	/**
	 * Consumes a distinct account-purpose handle only through a browser-bound POST.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return \WP_REST_Response|\WP_Error Actual one-use verification result.
	 */
	public function pcov_verify( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body; }
		if ( ! is_array( $body ) || array_diff( array_keys( $body ), array( 'ticket', 'handle' ) ) || ! is_string( $body['ticket'] ?? null ) || ! is_string( $body['handle'] ?? null ) ) {
			return Pcov_AccountModule::pcov_error( 'pcov_account_verification_invalid', 400 ); }
		$actor = $this->pcov_actors->pcov_public( 'authentication' );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$context = $this->pcov_module->pcov_context( $actor, 'pcov_account_verify', 'verification', $body['ticket'] );
		return is_wp_error( $context ) ? $context : $this->pcov_response( $this->pcov_module->pcov_verify( $body['handle'], $context, $actor ) );
	}
	/**
	 * Returns the actual scoped account request page.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return \WP_REST_Response|\WP_Error Scoped source records.
	 */
	public function pcov_list( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body; }
		if ( ! is_array( $body ) || array_keys( $body ) !== array( 'query' ) || ! is_array( $body['query'] ) ) {
			return Pcov_AccountModule::pcov_error( 'pcov_account_query_invalid', 400 ); }
		$html = $this->pcov_module->pcov_render_requests( $body['query'] );
		return is_wp_error( $html ) ? $html : $this->pcov_response( array( 'html' => $html ) );
	}
	/**
	 * Reviews one current request with native nonce, fresh policy and durable operation identity.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return \WP_REST_Response|\WP_Error Actual review result.
	 */
	public function pcov_review( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body; }
		if ( ! is_array( $body ) || array_diff( array_keys( $body ), array( 'request_id', 'revision', 'decision', 'operation_id' ) ) || ! is_int( $body['request_id'] ?? null ) || 1 > $body['request_id'] || ! is_int( $body['revision'] ?? null ) || 1 > $body['revision'] || ! in_array( $body['decision'] ?? null, array( 'approve', 'deny' ), true ) || ! is_string( $body['operation_id'] ?? null ) || ! wp_is_uuid( $body['operation_id'], 4 ) ) {
			return Pcov_AccountModule::pcov_error( 'pcov_account_review_invalid', 400 ); }
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$target  = array(
			'kind'     => 'definition',
			'type'     => 'account_request',
			'id'       => $body['request_id'],
			'revision' => $body['revision'],
		);
		$context = array(
			'operation_id' => $body['operation_id'],
			'operation'    => 'approve' === $body['decision'] ? 'pcov_account_approve' : 'pcov_account_deny',
		);
		return $this->pcov_response( $this->pcov_module->pcov_admission()->pcov_review( $actor, $target, $body['decision'], $context ) );
	}
	/**
	 * Adds explicit no-store semantics to actual source results.
	 *
	 * @since 0.1.0
	 * @param array|\WP_Error $result Actual service result.
	 * @return \WP_REST_Response|\WP_Error Safe response.
	 */
	private function pcov_response( array|\WP_Error $result ): \WP_REST_Response|\WP_Error {
		if ( is_wp_error( $result ) ) {
			return $result; }
		$response = new \WP_REST_Response( $result, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}
}
