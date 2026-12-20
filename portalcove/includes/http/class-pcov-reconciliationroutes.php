<?php
/**
 * Transports read-first owner reconciliation with native session protection.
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
 * Transports read-first owner reconciliation with native session protection.
 *
 * @since 0.1.0
 */
final class Pcov_ReconciliationRoutes {
	/**
	 * Current same-request actor issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;

	/**
	 * Owner-only actual reconciliation service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Content_Reconciliation
	 */
	private Pcov_Content_Reconciliation $pcov_reconciliation;

	/**
	 * Binds current native actors and the actual owner reconciliation service.
	 *
	 * @since 0.1.0
	 * @param Pcov_ActorResolver          $actors Same-request actor issuer.
	 * @param Pcov_Content_Reconciliation $reconciliation Owner-only reconciliation service.
	 */
	public function __construct( Pcov_ActorResolver $actors, Pcov_Content_Reconciliation $reconciliation ) {
		$this->pcov_actors         = $actors;
		$this->pcov_reconciliation = $reconciliation;
	}

	/**
	 * Registers only owner inspection and explicit keep-current transport.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		register_rest_route(
			'portalcove/v1',
			'/content-reconciliation/(?P<post_id>[1-9][0-9]*)/(?P<operation_id>[A-Za-z0-9_-]{16,64})',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'pcov_inspect' ),
				'permission_callback' => array( $this, 'pcov_authenticated' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/content-reconciliation/(?P<post_id>[1-9][0-9]*)/keep-current',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'pcov_keep_current' ),
				'permission_callback' => array( $this, 'pcov_authenticated' ),
			)
		);
	}

	/**
	 * Requires a current cookie session and native REST nonce for both routes.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current native REST request.
	 * @return bool|\WP_Error Authentication result.
	 */
	public function pcov_authenticated( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_reconciliation_auth', 403 );
		}
		return true;
	}

	/**
	 * Reads exact owner-authorized interrupted-save facts before offering a decision.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Authenticated current request.
	 * @return \WP_REST_Response|\WP_Error No-store inspection or refusal.
	 */
	public function pcov_inspect( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$params      = $request->get_url_params();
		$post_id     = self::pcov_id( $params['post_id'] ?? null );
		$original_id = $params['operation_id'] ?? null;
		if ( is_wp_error( $post_id ) || ! is_string( $original_id ) || array_diff( array_keys( $request->get_query_params() ), array( '_locale', 'rest_route' ) ) ) {
			return self::pcov_error( 'pcov_reconciliation_invalid', 400 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$result = $this->pcov_reconciliation->pcov_inspect( $actor, $post_id, $original_id );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Accepts only the explicit decision and previously issued inspection reference.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Authenticated current JSON request.
	 * @return \WP_REST_Response|\WP_Error Durable separate audit result or refusal.
	 */
	public function pcov_keep_current( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! $request->is_json_content_type() ) {
			return self::pcov_error( 'pcov_reconciliation_json', 415 );
		}
		$body    = Pcov_RequestJson::pcov_decode( $request->get_body() );
		$post_id = self::pcov_id( $request->get_url_params()['post_id'] ?? null );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( is_wp_error( $post_id ) || count( $body ) !== 2 || array_diff( array_keys( $body ), array( 'decision', 'inspection' ) ) || 'keep_current' !== ( $body['decision'] ?? null ) || ! is_array( $body['inspection'] ?? null ) || ( $body['inspection']['post_id'] ?? null ) !== $post_id ) {
			return self::pcov_error( 'pcov_reconciliation_invalid', 400 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$result = $this->pcov_reconciliation->pcov_keep_current( $actor, $body['inspection'] );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Parses a positive route identifier without overflow or zero coercion.
	 *
	 * @since 0.1.0
	 * @param mixed $value Exact route scalar.
	 * @return int|\WP_Error Positive native identifier or refusal.
	 */
	private static function pcov_id( mixed $value ): int|\WP_Error {
		if ( is_string( $value ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $value ) && (int) $value <= 9007199254740991 ) {
			return (int) $value;
		}
		return self::pcov_error( 'pcov_reconciliation_invalid', 400 );
	}

	/**
	 * Prevents caching of owner-only content facts and confirmations.
	 *
	 * @since 0.1.0
	 * @param array $data Explicit safe service DTO.
	 * @return \WP_REST_Response Native no-store response.
	 */
	private static function pcov_response( array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Returns a safe route refusal without exposing internal records.
	 *
	 * @since 0.1.0
	 * @param string $code Finite route error code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe domain error.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The interrupted-save review request is invalid or your session has expired.', 'portalcove' ),
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
				'retry_after'  => null,
			)
		);
	}
}
