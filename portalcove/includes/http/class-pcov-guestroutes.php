<?php
/**
 * Finite anonymous guest form transport with cookie-bound server tickets.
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
 * Exposes only implemented guest actions, never a generic operation dispatcher.
 *
 * @since 0.1.0
 */
final class Pcov_GuestRoutes {
	/**
	 * Current scope and native command composition.
	 *
	 * @since 0.1.0
	 * @var Pcov_GuestModule
	 */
	private Pcov_GuestModule $pcov_module;

	/**
	 * Receives the exact current shared module without registering routes implicitly.
	 *
	 * @since 0.1.0
	 * @param Pcov_GuestModule $module Actual current guest composition.
	 */
	public function __construct( Pcov_GuestModule $module ) {
		$this->pcov_module = $module;
	}

	/**
	 * Registers finite implemented actions under the guest-only route namespace.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		$base   = '/guests/forms/(?P<form_id>[1-9][0-9]*)';
		$routes = array(
			'/ticket'               => array( \WP_REST_Server::READABLE, 'pcov_ticket' ),
			'/refresh'              => array( \WP_REST_Server::READABLE, 'pcov_refresh' ),
			'/open'                 => array( \WP_REST_Server::CREATABLE, 'pcov_open' ),
			'/submission-ticket'    => array( \WP_REST_Server::READABLE, 'pcov_submission_ticket' ),
			'/submissions'          => array( \WP_REST_Server::CREATABLE, 'pcov_submit' ),
			'/progress/clear'       => array( \WP_REST_Server::CREATABLE, 'pcov_clear' ),
			'/verification-request' => array( \WP_REST_Server::CREATABLE, 'pcov_verification_request' ),
			'/account'              => array( \WP_REST_Server::CREATABLE, 'pcov_account' ),
		);
		foreach ( $routes as $path => $route ) {
			register_rest_route(
				'portalcove/v1',
				$base . $path,
				array(
					'methods'             => $route[0],
					'callback'            => array( $this, $route[1] ),
					'permission_callback' => array( $this, 'pcov_anonymous' ),
				)
			);
		}
		register_rest_route(
			'portalcove/v1',
			$base . '/progress',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'pcov_restore' ),
					'permission_callback' => array( $this, 'pcov_anonymous' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'pcov_progress' ),
					'permission_callback' => array( $this, 'pcov_anonymous' ),
				),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/guests/verify',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'pcov_verify' ),
				'permission_callback' => array( $this, 'pcov_anonymous' ),
			)
		);
	}

	/**
	 * Requires anonymous native state and the actual native REST nonce.
	 *
	 * This is only the outer transport check. The module additionally checks its
	 * exact HttpOnly browser-bound ticket before resolving or modifying any scope.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current native request.
	 * @return true|\WP_Error Outer transport admission or safe refusal.
	 */
	public function pcov_anonymous( \WP_REST_Request $request ): true|\WP_Error {
		if ( 0 !== get_current_user_id() || ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_guest_entry_denied', 403 );
		}
		return true;
	}

	/**
	 * Issues a fresh fixed-action ticket for the current guest browser/form.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native GET request.
	 * @return \WP_REST_Response|\WP_Error Safe finite ticket presentation.
	 */
	public function pcov_ticket( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id    = self::pcov_id( $request );
		$query = $request->get_query_params();
		if ( is_wp_error( $id ) || array_diff( array_keys( $query ), array( 'action', 'placement_key', '_locale', 'rest_route' ) ) || ! is_string( $query['action'] ?? null ) || ! is_string( $query['placement_key'] ?? 'pcov_guest' ) ) {
			return self::pcov_error( 'pcov_guest_input', 422 );
		}
		$result = $this->pcov_module->pcov_ticket( $id, $query['action'], $query['placement_key'] ?? 'pcov_guest' );
		return is_wp_error( $result ) ? $result : self::pcov_response(
			array(
				'ticket' => $result['ticket'],
				'nonce'  => $result['nonce'],
			)
		);
	}

	/**
	 * Opens a scope and genuine private held native draft after actual final gates.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Strict JSON action request.
	 * @return \WP_REST_Response|\WP_Error Actual safe opened state.
	 */
	public function pcov_open( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = $this->pcov_body( $request, array( 'ticket' ), array( 'challenge', 'remember' ) );
		if ( is_wp_error( $body ) || ( isset( $body['remember'] ) && ! is_bool( $body['remember'] ) ) ) {
			return is_wp_error( $body ) ? $body : self::pcov_error( 'pcov_guest_input', 422 );
		}
		$result = $this->pcov_module->pcov_open( $body['ticket'], $body['challenge'] ?? null, $body['remember'] ?? false );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Issues the exact ordinary C11 submission DTO from the current held guest target.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native ticket GET.
	 * @return \WP_REST_Response|\WP_Error Fixed signed operation reference.
	 */
	public function pcov_submission_ticket( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id    = self::pcov_id( $request );
		$query = $request->get_query_params();
		if ( is_wp_error( $id ) || array_diff( array_keys( $query ), array( 'mode', 'post_id', '_locale', 'rest_route' ) ) || ! is_string( $query['mode'] ?? 'final' ) ) {
			return self::pcov_error( 'pcov_guest_input', 422 );
		}
		$current = $this->pcov_module->pcov_current( $id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( isset( $query['post_id'] ) && ( ! is_string( $query['post_id'] ) || (string) $current['target']['id'] !== $query['post_id'] ) ) {
			return self::pcov_error( 'pcov_guest_entry_denied', 403 );
		}
		$result = $this->pcov_module->pcov_submission_ticket( $id, $query['mode'] ?? 'final' );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Executes the actual C12 draft/final path after exact sealed-envelope matching.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual strict JSON request.
	 * @return \WP_REST_Response|\WP_Error Actual durable native operation result.
	 */
	public function pcov_submit( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id   = self::pcov_id( $request );
		$body = self::pcov_json( $request );
		if ( is_wp_error( $id ) || is_wp_error( $body ) ) {
			return is_wp_error( $id ) ? $id : $body;
		}
		$result = $this->pcov_module->pcov_submission( $id, $body );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Loads only the scope's revalidated nonsecret current progress.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual signed-context GET.
	 * @return \WP_REST_Response|\WP_Error Saved progress or absence/refusal.
	 */
	public function pcov_restore( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$context = $this->pcov_context( $request );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$result = $this->pcov_module->pcov_restore( $context );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Saves incomplete guest progress without CAPTCHA or native publication.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual strict JSON request.
	 * @return \WP_REST_Response|\WP_Error Actual scope CAS receipt.
	 */
	public function pcov_progress( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->pcov_progress_action( $request, false );
	}

	/**
	 * Clears only the authorized snapshot, never native posts or referenced files.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual strict JSON request.
	 * @return \WP_REST_Response|\WP_Error Actual scope receipt.
	 */
	public function pcov_clear( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		return $this->pcov_progress_action( $request, true );
	}

	/**
	 * Records and dispatches only a durable current submission-verification request.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual strict JSON request.
	 * @return \WP_REST_Response|\WP_Error Safe accepted pending state.
	 */
	public function pcov_verification_request( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = $this->pcov_body( $request, array( 'ticket' ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$result = $this->pcov_module->pcov_request_verification( $body['ticket'] );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Delegates only a separate real configured registration command.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual strict JSON request.
	 * @return \WP_REST_Response|\WP_Error Real account-request receipt.
	 */
	public function pcov_account( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = $this->pcov_body( $request, array( 'ticket', 'input' ), array( 'challenge' ) );
		if ( is_wp_error( $body ) || ! is_array( $body['input'] ) ) {
			return is_wp_error( $body ) ? $body : self::pcov_error( 'pcov_guest_input', 422 );
		}
		$result = $this->pcov_module->pcov_register_account( $body['ticket'], $body['input'], $body['challenge'] ?? null );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Consumes a purpose token only on deliberate protected POST, never on GET.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual JSON ticket and ephemeral purpose query.
	 * @return \WP_REST_Response|\WP_Error Safe verified state.
	 */
	public function pcov_verify( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body  = self::pcov_json( $request );
		$query = $request->get_query_params();
		if ( is_wp_error( $body ) || array_diff( array_keys( $body ), array( 'ticket' ) ) || ! is_string( $body['ticket'] ?? null ) || array_diff( array_keys( $query ), array( 'pcov_guest_verify', '_locale', 'rest_route' ) ) || ! is_string( $query['pcov_guest_verify'] ?? null ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $query['pcov_guest_verify'] ) ) {
			return is_wp_error( $body ) ? $body : self::pcov_error( 'pcov_guest_input', 422 );
		}
		$result = $this->pcov_module->pcov_verify( $body['ticket'], $query['pcov_guest_verify'] );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Shares only strict finite body validation, never domain action dispatch.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual JSON request.
	 * @param array            $required Exact required keys.
	 * @param array            $optional Exact optional keys.
	 * @return array|\WP_Error Validated body with route/form-matched sealed ticket.
	 */
	private function pcov_body( \WP_REST_Request $request, array $required, array $optional = array() ): array|\WP_Error {
		$body = self::pcov_json( $request );
		$id   = self::pcov_id( $request );
		if ( is_wp_error( $body ) || is_wp_error( $id ) || array_diff( array_keys( $body ), array_merge( $required, $optional ) ) || array_diff( $required, array_keys( $body ) ) || ! is_string( $body['ticket'] ?? null ) || ( isset( $body['challenge'] ) && ! is_array( $body['challenge'] ) ) ) {
			return self::pcov_error( 'pcov_guest_input', 422 );
		}
		$match = $this->pcov_module->pcov_matches_form( $body['ticket'], $id );
		return true === $match ? $body : $match;
	}

	/**
	 * Accepts only the exact form's cookie-bound progress context.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return string|\WP_Error Authenticated exact route context.
	 */
	private function pcov_context( \WP_REST_Request $request ): string|\WP_Error {
		$id    = self::pcov_id( $request );
		$query = $request->get_query_params();
		if ( is_wp_error( $id ) || array_diff( array_keys( $query ), array( 'context_key', '_locale', 'rest_route' ) ) || ! is_string( $query['context_key'] ?? null ) ) {
			return self::pcov_error( 'pcov_guest_input', 422 );
		}
		$match = $this->pcov_module->pcov_matches_form( $query['context_key'], $id );
		return true === $match ? $query['context_key'] : $match;
	}

	/**
	 * Applies the fixed save/clear helper to the exact current scope.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @param bool             $clear Exact endpoint's clear selection.
	 * @return \WP_REST_Response|\WP_Error Actual scope receipt.
	 */
	private function pcov_progress_action( \WP_REST_Request $request, bool $clear ): \WP_REST_Response|\WP_Error {
		$id      = self::pcov_id( $request );
		$context = $this->pcov_context( $request );
		$body    = self::pcov_json( $request );
		if ( is_wp_error( $id ) || is_wp_error( $context ) || is_wp_error( $body ) ) {
			return is_wp_error( $context ) ? $context : ( is_wp_error( $body ) ? $body : $id );
		}
		$result = $this->pcov_module->pcov_progress_request( $id, $context, $body, $clear );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Decodes bounded duplicate-key-refusing JSON through the actual shared parser.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native request.
	 * @return array|\WP_Error Strict object input or refusal.
	 */
	private static function pcov_json( \WP_REST_Request $request ): array|\WP_Error {
		return $request->is_json_content_type() ? Pcov_RequestJson::pcov_decode( $request->get_body() ) : self::pcov_error( 'pcov_json_required', 415 );
	}

	/**
	 * Parses one positive JSON-safe native route identifier without loose casts.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native route request.
	 * @return int|\WP_Error Exact saved form ID or refusal.
	 */
	private static function pcov_id( \WP_REST_Request $request ): int|\WP_Error {
		$value = $request->get_url_params()['form_id'] ?? null;
		return is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]{0,15}$/D', $value ) && (float) $value <= 9007199254740991 ? (int) $value : self::pcov_error( 'pcov_guest_input', 422 );
	}

	/**
	 * Disables shared caching and cross-origin referrers for all guest responses.
	 *
	 * @since 0.1.0
	 * @param array|null $data Authorized finite public data.
	 * @return \WP_REST_Response Native private response.
	 */
	private static function pcov_response( ?array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( null === $data ? array() : $data, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Referrer-Policy', 'no-referrer' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		return $response;
	}

	/**
	 * Returns safe transport errors without scope/identity/token values.
	 *
	 * @since 0.1.0
	 * @param string $code Stable finite error code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe native error.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This guest request is unavailable or has changed. Keep your input and refresh the form.', 'portalcove' ),
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
				'retry_after'  => null,
			)
		);
	}

	/**
	 * Refreshes only the original exact scope/form placement after current authorization.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual browser-bound refresh GET.
	 * @return \WP_REST_Response|\WP_Error Fresh authorized owned markup.
	 */
	public function pcov_refresh( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id    = self::pcov_id( $request );
		$query = $request->get_query_params();
		if ( is_wp_error( $id ) || array_diff( array_keys( $query ), array( 'context_key', 'post_id', 'placement_key', 'form_revision', '_locale', 'rest_route' ) ) || ! is_string( $query['context_key'] ?? null ) ) {
			return self::pcov_error( 'pcov_guest_input', 422 );
		}
		$match = $this->pcov_module->pcov_matches_form( $query['context_key'], $id );
		if ( true !== $match ) {
			return $match;
		}
		$result = $this->pcov_module->pcov_refresh( $query['context_key'] );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}
}
