<?php
/**
 * Transports explicit current native comment actions.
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
 * Transports explicit current native comment actions.
 *
 * @since 0.1.0
 */
final class Pcov_CommentRoutes {

	/**
	 * Current native member issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Native scoped comment service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Comments
	 */
	private Pcov_Comments $pcov_comments;

	/**
	 * Receives explicit current actor and native comment services.
	 *
	 * @since 0.1.0
	 * @param Pcov_ActorResolver $actors Current request actor issuer.
	 * @param Pcov_Comments      $comments Actual scoped native comment operations.
	 */
	public function __construct( Pcov_ActorResolver $actors, Pcov_Comments $comments ) {
		$this->pcov_actors   = $actors;
		$this->pcov_comments = $comments;
	}

	/**
	 * Registers only the selected authenticated native comment routes.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		foreach ( array(
			'/comments'         => array( 'GET', 'pcov_list' ),
			'/comments/editor'  => array( 'GET', 'pcov_editor' ),
			'/comments/ticket'  => array( 'POST', 'pcov_ticket' ),
			'/comments/actions' => array( 'POST', 'pcov_action' ),
		) as $path => $route ) {
			register_rest_route(
				'portalcove/v1',
				$path,
				array(
					'methods'             => $route[0],
					'callback'            => array( $this, $route[1] ),
					'permission_callback' => array( $this, 'pcov_authenticated' ),
				)
			);
		}
	}

	/**
	 * Requires a current native session and the native REST nonce.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current native request.
	 * @return bool|\WP_Error True or safe denial.
	 */
	public function pcov_authenticated( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() || ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_auth_required', 403 );
		}
		return true;
	}

	/**
	 * Builds finite same-origin URLs and translated interaction messages.
	 *
	 * @since 0.1.0
	 * @return array Server-owned transport suitable for component rendering.
	 */
	public function pcov_transport(): array {
		return array(
			'list'    => rest_url( 'portalcove/v1/comments' ),
			'editor'  => rest_url( 'portalcove/v1/comments/editor' ),
			'ticket'  => rest_url( 'portalcove/v1/comments/ticket' ),
			'actions' => rest_url( 'portalcove/v1/comments/actions' ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'strings' => array(
				'refresh_failed'       => __( 'Current comments could not be refreshed. The confirmed action result is retained.', 'portalcove' ),
				'loaded'               => __( 'Current comments loaded.', 'portalcove' ),
				'loading'              => __( 'Loading current comments…', 'portalcove' ),
				'working'              => __( 'Checking and applying the selected action…', 'portalcove' ),
				'failed'               => __( 'The request could not be confirmed. Refresh the current comments before another action. Your quick-edit input is retained.', 'portalcove' ),
				'empty'                => __( 'Select at least one permitted comment on this page.', 'portalcove' ),
				/* translators: 1: Native action label. 2: Selected count. 3: Exact selected comment IDs. */
				'confirm'              => __( '%1$s: %2$d selected comments (IDs: %3$s). Continue?', 'portalcove' ),
				/* translators: 1: Persisted change count. 2: Failed or unattempted count. */
				'result'               => __( '%1$d comments changed; %2$d failed or were not attempted.', 'portalcove' ),

				'effect_failed'        => __( 'Failed', 'portalcove' ),
				'effect_uncertain'     => __( 'Unconfirmed', 'portalcove' ),
				'effect_not_attempted' => __( 'Not attempted', 'portalcove' ),
				'uncertain'            => __( 'The result is unconfirmed. This operation will not be retried. Refresh and review current comments before a new action.', 'portalcove' ),
			),
		);
	}

	/**
	 * Renders an authorized scoped comment page without accepting query authority.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Authenticated native request.
	 * @return \WP_REST_Response|\WP_Error Actual escaped component or refusal.
	 */
	public function pcov_list( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$params = $request->get_query_params();
		if ( array_diff( array_keys( $params ), array( 'post_type', 'status', 'search', 'page', 'per_page', 'instance_id', '_locale', 'rest_route' ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$query = array_intersect_key( $params, array_flip( array( 'post_type', 'status', 'search', 'page', 'per_page' ) ) );
		foreach ( array( 'page', 'per_page' ) as $key ) {
			if ( isset( $query[ $key ] ) ) {
				$query[ $key ] = self::pcov_id( $query[ $key ] );
				if ( is_wp_error( $query[ $key ] ) ) {
					return $query[ $key ];
				}
			}
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$instance = $params['instance_id'] ?? 'pcov-comments';
		if ( ! is_string( $instance ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$html = $this->pcov_comments->pcov_render( $actor, $query, $this->pcov_transport(), $instance );
		return is_wp_error( $html ) ? $html : self::pcov_response( array( 'html' => $html ) );
	}

	/**
	 * Loads native author details only after actual quick-edit permission.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Authenticated current request.
	 * @return \WP_REST_Response|\WP_Error Authorized editor or refusal.
	 */
	public function pcov_editor( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$params = $request->get_query_params();
		if ( array_diff( array_keys( $params ), array( 'comment_id', 'instance_id', '_locale', 'rest_route' ) ) || ! is_string( $params['instance_id'] ?? null ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$id = self::pcov_id( $params['comment_id'] ?? null );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$html = $this->pcov_comments->pcov_render_editor( $actor, $id, $params['instance_id'] );
		return is_wp_error( $html ) ? $html : self::pcov_response( array( 'html' => $html ) );
	}

	/**
	 * Binds one fresh operation nonce to the complete preauthorized selection and patch.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Authenticated JSON command.
	 * @return \WP_REST_Response|\WP_Error Exact session ticket or refusal.
	 */
	public function pcov_ticket( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = $this->pcov_body( $request, array( 'command' ) );
		if ( is_wp_error( $body ) || ! is_array( $body['command'] ?? null ) ) {
			return is_wp_error( $body ) ? $body : self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$command = $this->pcov_comments->pcov_prepare( $actor, $body['command'] );
		if ( is_wp_error( $command ) ) {
			return $command;
		}
		$id = wp_generate_uuid4();
		return self::pcov_response(
			array(
				'operation_id'    => $id,
				'operation_nonce' => wp_create_nonce( self::pcov_nonce_action( $id, $command ) ),
			)
		);
	}

	/**
	 * Invokes one protected action without accepting parent ownership or a posted actor.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current authenticated original command and ticket.
	 * @return \WP_REST_Response|\WP_Error Actual durable result or refusal.
	 */
	public function pcov_action( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = $this->pcov_body( $request, array( 'command', 'operation_id', 'operation_nonce' ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( ! is_array( $body['command'] ) || ! is_string( $body['operation_id'] ) || 1 !== preg_match( '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $body['operation_id'] ) || ! is_string( $body['operation_nonce'] ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$command = $this->pcov_comments->pcov_command( $body['command'] );
		if ( is_wp_error( $command ) ) {
			return $command;
		}
		if ( ! wp_verify_nonce( $body['operation_nonce'], self::pcov_nonce_action( $body['operation_id'], $command ) ) ) {
			return self::pcov_error( 'pcov_invalid_operation', 403 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$result = $this->pcov_comments->pcov_execute( $actor, $command, array( 'operation_id' => $body['operation_id'] ) );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Rejects unknown, missing or duplicate JSON request keys.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current native JSON request.
	 * @param array            $keys Exact selected request keys.
	 * @return array|\WP_Error Typed body or safe refusal.
	 */
	private function pcov_body( \WP_REST_Request $request, array $keys ): array|\WP_Error {
		if ( ! $request->is_json_content_type() ) {
			return self::pcov_error( 'pcov_json_required', 415 );
		}
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( array_diff( array_keys( $body ), $keys ) || array_diff( $keys, array_keys( $body ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		return $body;
	}

	/**
	 * Binds exact original versions and private patch without persisting patch values.
	 *
	 * @since 0.1.0
	 * @param string $operation_id Server-issued unique command identifier.
	 * @param array  $command Normalized immutable command.
	 * @return string Exact session nonce action.
	 */
	private static function pcov_nonce_action( string $operation_id, array $command ): string {
		return 'pcov_comment_action|' . $operation_id . '|' . hash_hmac( 'sha256', (string) wp_json_encode( $command ), wp_salt( 'nonce' ) );
	}

	/**
	 * Parses an exact positive query identifier without coercion or overflow.
	 *
	 * @since 0.1.0
	 * @param mixed $value Native query scalar.
	 * @return int|\WP_Error Positive identifier or refusal.
	 */
	private static function pcov_id( mixed $value ): int|\WP_Error {
		if ( is_int( $value ) && $value > 0 && $value <= 9007199254740991 ) {
			return $value;
		}
		if ( is_string( $value ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $value ) && (float) $value <= 9007199254740991 ) {
			return (int) $value;
		}
		return self::pcov_error( 'pcov_invalid_request', 400 );
	}

	/**
	 * Prevents caching of member comment data and command results.
	 *
	 * @since 0.1.0
	 * @param array $data Actual authorized public DTO.
	 * @return \WP_REST_Response Private native response.
	 */
	private static function pcov_response( array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}

	/**
	 * Returns a safe native REST error without rejected private values.
	 *
	 * @since 0.1.0
	 * @param string $code Stable failure code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe nonretryable refusal.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'Refresh the comments and sign in before continuing with a permitted action.', 'portalcove' ),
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
