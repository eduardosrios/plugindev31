<?php
/**
 * Authenticated saved content-panel routes for the actual dashboard component.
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
 * Accepts finite selectors while rebuilding all saved placement and field authority.
 *
 * @since 0.1.0
 */
final class Pcov_ContentDashboardRoutes {
	/**
	 * Actual composed content module.
	 *
	 * @var Pcov_ContentModule
	 */
	private Pcov_ContentModule $pcov_module;

	/**
	 * Binds the actual module without registering global hooks.
	 *
	 * @since 0.1.0
	 * @param Pcov_ContentModule $module Actual saved panel coordinator.
	 */
	public function __construct( Pcov_ContentModule $module ) {
		$this->pcov_module = $module;
	}

	/**
	 * Registers six exact current-member component endpoints.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		$base = '/dashboards/(?P<dashboard_id>[1-9][0-9]*)/content/(?P<panel_id>[a-z][a-z0-9_-]{0,63})/';
		foreach ( array(
			'list'               => 'pcov_list',
			'editor'             => 'pcov_editor',
			'actions'            => 'pcov_actions',
			'preferences'        => 'pcov_preferences',
			'inline-ticket'      => 'pcov_inline_ticket',
			'inline-submissions' => 'pcov_inline_submit',
		) as $route => $method ) {
			register_rest_route(
				'portalcove/v1',
				$base . $route,
				array(
					'methods'             => 'inline-ticket' === $route ? \WP_REST_Server::READABLE : \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $method ),
					'permission_callback' => array( $this, 'pcov_authenticated' ),
				)
			);
		}
	}

	/**
	 * Requires an actual member session and native REST nonce.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current browser request.
	 * @return bool|\WP_Error True or an honest authentication refusal.
	 */
	public function pcov_authenticated( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return self::pcov_error( 'pcov_auth_required', 401 );
		}
		return wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ? true : self::pcov_error( 'pcov_invalid_nonce', 403 );
	}

	/**
	 * Refreshes only the current saved component with actual scoped native results.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Finite list/filter request.
	 * @return \WP_REST_Response|\WP_Error Matching component HTML or current refusal.
	 */
	public function pcov_list( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current = $this->pcov_current( $request );
		$body    = $this->pcov_body( $request, array( 'instance_id', 'form_id', 'filters' ) );
		if ( is_wp_error( $current ) || is_wp_error( $body ) ) {
			return is_wp_error( $current ) ? $current : $body;
		}
		if ( ! $this->pcov_component( $body, $current ) || ! is_array( $body['filters'] ) ) {
			return self::pcov_error( 'pcov_invalid_content_request', 422 );
		}
		$html = $this->pcov_module->pcov_render( $current, $body['filters'], $body['instance_id'] );
		return is_wp_error( $html ) ? $html : self::pcov_response(
			array(
				'instance_id' => $body['instance_id'],
				'html'        => $html,
			)
		);
	}

	/**
	 * Opens the actual current form after saved selected-form and object checks.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Finite editor selection.
	 * @return \WP_REST_Response|\WP_Error Actual editor HTML with its owning instance.
	 */
	public function pcov_editor( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current = $this->pcov_current( $request );
		$body    = $this->pcov_body( $request, array( 'instance_id', 'form_id', 'selected_form_id', 'post_id', 'inline_field_id' ) );
		if ( is_wp_error( $current ) || is_wp_error( $body ) ) {
			return is_wp_error( $current ) ? $current : $body;
		}
		if ( ! $this->pcov_component( $body, $current ) || ! is_int( $body['selected_form_id'] ) || is_wp_error( Pcov_ContentModule::pcov_id( $body['selected_form_id'] ) ) || ( null !== $body['post_id'] && ( ! is_int( $body['post_id'] ) || is_wp_error( Pcov_ContentModule::pcov_id( $body['post_id'] ) ) ) ) || ( null !== $body['inline_field_id'] && ( ! is_string( $body['inline_field_id'] ) || ! preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $body['inline_field_id'] ) ) ) ) {
			return self::pcov_error( 'pcov_invalid_content_request', 422 );
		}
		$html = $this->pcov_module->pcov_editor( $current, $body['instance_id'], $body['selected_form_id'], $body['post_id'], $body['inline_field_id'] );
		return is_wp_error( $html ) ? $html : self::pcov_response(
			array(
				'instance_id' => $body['instance_id'],
				'html'        => $html,
			)
		);
	}

	/**
	 * Runs exact per-record commands while preserving partial failures and journal replay.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Finite action and selected item references.
	 * @return \WP_REST_Response|\WP_Error Actual independent command results.
	 */
	public function pcov_actions( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current = $this->pcov_current( $request );
		$body    = $this->pcov_body( $request, array( 'instance_id', 'form_id', 'action', 'items', 'state' ) );
		if ( is_wp_error( $current ) || is_wp_error( $body ) ) {
			return is_wp_error( $current ) ? $current : $body;
		}
		if ( ! $this->pcov_component( $body, $current ) || ! is_string( $body['action'] ) || ! in_array( $body['action'], array( 'trash', 'untrash', 'duplicate', 'transition' ), true ) || ! is_array( $body['items'] ) || ( null !== $body['state'] && ( ! is_string( $body['state'] ) || 'transition' !== $body['action'] ) ) || ( 'transition' === $body['action'] && null === $body['state'] ) ) {
			return self::pcov_error( 'pcov_invalid_content_request', 422 );
		}
		$result = $this->pcov_module->pcov_execute( $current, $body['instance_id'], $body['action'], $body['items'], $body['state'] );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Saves exact personal screen values using existing native CAS and current scope.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Complete finite preference values and revision.
	 * @return \WP_REST_Response|\WP_Error Saved personal snapshot or conflict.
	 */
	public function pcov_preferences( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current = $this->pcov_current( $request );
		$body    = $this->pcov_body( $request, array( 'columns', 'expected_revision', 'per_page', 'orderby', 'order' ) );
		if ( is_wp_error( $current ) || is_wp_error( $body ) ) {
			return is_wp_error( $current ) ? $current : $body;
		}
		if ( ! is_int( $body['expected_revision'] ) || $body['expected_revision'] < 0 || $body['expected_revision'] >= PHP_INT_MAX ) {
			return self::pcov_error( 'pcov_invalid_preferences', 422 );
		}
		$revision = $body['expected_revision'];
		unset( $body['expected_revision'] );
		$result = $this->pcov_module->pcov_save_preferences( $current, $body, $revision );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Issues a final-only operation reference for one exact session-sealed field subset.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Sealed current inline field/target request.
	 * @return \WP_REST_Response|\WP_Error Exact original target ticket or refusal.
	 */
	public function pcov_inline_ticket( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current = $this->pcov_inline_current( $request, true );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$scope   = $current['scope'];
		$query   = $request->get_query_params();
		$post_id = isset( $query['post_id'] ) ? Pcov_ContentModule::pcov_id( $query['post_id'] ) : $scope['post_id'];
		if ( 'final' !== ( $query['mode'] ?? 'final' ) || is_wp_error( $post_id ) || $post_id !== $scope['post_id'] || $current['target']['revision'] !== $scope['expected_revision'] ) {
			return self::pcov_error( 'pcov_inline_conflict', 409 );
		}
		$ticket                    = array(
			'form_id'           => $scope['form_id'],
			'form_revision'     => $scope['form_revision'],
			'post_id'           => $scope['post_id'],
			'expected_revision' => $scope['expected_revision'],
			'mode'              => 'final',
			'operation_id'      => wp_generate_uuid4(),
		);
		$ticket['operation_nonce'] = wp_create_nonce( self::pcov_inline_action( $query['context_key'], $ticket['operation_id'] ) );
		return self::pcov_response( $ticket );
	}

	/**
	 * Applies only exact selected field input after current placement and nonce checks.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Exact original ticket and typed field input.
	 * @return \WP_REST_Response|\WP_Error Actual durable partial edit result.
	 */
	public function pcov_inline_submit( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current = $this->pcov_inline_current( $request, false );
		$body    = $this->pcov_body( $request, array( 'form_revision', 'post_id', 'expected_revision', 'mode', 'operation_id', 'operation_nonce', 'input' ), array( 'challenge' ) );
		if ( is_wp_error( $current ) || is_wp_error( $body ) ) {
			return is_wp_error( $current ) ? $current : $body;
		}
		$scope = $current['scope'];
		if ( $body['form_revision'] !== $scope['form_revision'] || $body['post_id'] !== $scope['post_id'] || $body['expected_revision'] !== $scope['expected_revision'] || 'final' !== $body['mode'] || ! is_string( $body['operation_id'] ) || ! preg_match( '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $body['operation_id'] ) || ! is_string( $body['operation_nonce'] ) || ! is_array( $body['input'] ) || ! wp_verify_nonce( $body['operation_nonce'], self::pcov_inline_action( $request->get_query_params()['context_key'], $body['operation_id'] ) ) ) {
			return self::pcov_error( 'pcov_inline_ticket', 403 );
		}
		if ( array_key_exists( 'challenge', $body ) && ! is_array( $body['challenge'] ) ) {
			return self::pcov_error( 'pcov_content_challenge_invalid', 422 );
		}
		$result = $this->pcov_module->pcov_inline_submit( $current, $body, $body['input'], $body['challenge'] ?? null );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Reloads the current member and exact containing saved dashboard revision.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current finite component request.
	 * @return array|\WP_Error Current saved binding.
	 */
	private function pcov_current( \WP_REST_Request $request ): array|\WP_Error {
		$allowed = $this->pcov_authenticated( $request );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$query     = $request->get_query_params();
		$route     = $request->get_url_params();
		$dashboard = Pcov_ContentModule::pcov_id( $route['dashboard_id'] ?? null );
		$revision  = Pcov_ContentModule::pcov_id( $query['dashboard_revision'] ?? null );
		if ( array_diff( array_keys( $query ), array( 'dashboard_revision', '_locale', 'rest_route' ) ) || is_wp_error( $dashboard ) || is_wp_error( $revision ) || ! is_string( $route['panel_id'] ?? null ) || ! preg_match( '/\A[a-z][a-z0-9_-]{0,63}\z/D', $route['panel_id'] ) ) {
			return self::pcov_error( 'pcov_invalid_content_request', 422 );
		}
		return $this->pcov_module->pcov_binding( $dashboard, $route['panel_id'], $revision );
	}

	/**
	 * Resolves current saved field authority from an exact native-session sealed context.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current inline request.
	 * @param bool             $ticket Whether finite mode/post query selections are allowed.
	 * @return array|\WP_Error Actual current binding and immutable original target.
	 */
	private function pcov_inline_current( \WP_REST_Request $request, bool $ticket ): array|\WP_Error {
		$allowed = $this->pcov_authenticated( $request );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$query     = $request->get_query_params();
		$route     = $request->get_url_params();
		$dashboard = Pcov_ContentModule::pcov_id( $route['dashboard_id'] ?? null );
		$keys      = $ticket ? array( 'context_key', 'mode', 'post_id', '_locale', 'rest_route' ) : array( 'context_key', '_locale', 'rest_route' );
		if ( array_diff( array_keys( $query ), $keys ) || ! is_string( $query['context_key'] ?? null ) || strlen( $query['context_key'] ) > 8192 || is_wp_error( $dashboard ) || ! is_string( $route['panel_id'] ?? null ) || ! preg_match( '/\A[a-z][a-z0-9_-]{0,63}\z/D', $route['panel_id'] ) ) {
			return self::pcov_error( 'pcov_inline_context', 403 );
		}
		return $this->pcov_module->pcov_inline_context( $query['context_key'], $dashboard, $route['panel_id'] );
	}

	/**
	 * Decodes exact JSON keys without merged query or form-encoded authority.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current JSON request.
	 * @param array            $keys Exact required body keys.
	 * @param array            $optional Finite optional non-authority input keys.
	 * @return array|\WP_Error Duplicate-safe decoded typed map.
	 */
	private function pcov_body( \WP_REST_Request $request, array $keys, array $optional = array() ): array|\WP_Error {
		if ( ! $request->is_json_content_type() ) {
			return self::pcov_error( 'pcov_json_required', 415 );
		}
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		return is_wp_error( $body ) ? $body : ( array_diff( array_keys( $body ), array_merge( $keys, $optional ) ) || array_diff( $keys, array_keys( $body ) ) ? self::pcov_error( 'pcov_invalid_content_request', 422 ) : $body );
	}

	/**
	 * Checks finite instance selection and the saved anchor without granting authority.
	 *
	 * @since 0.1.0
	 * @param array $body Typed request body.
	 * @param array $binding Actual server-loaded containing destination.
	 * @return bool Whether the request belongs to this saved anchor component.
	 */
	private function pcov_component( array $body, array $binding ): bool {
		return Pcov_ContentModule::pcov_instance( $body['instance_id'] ) && is_int( $body['form_id'] ) && $body['form_id'] === $binding['form']['form_id'];
	}

	/**
	 * Binds an operation to the sealed field/placement/original target and native session.
	 *
	 * @since 0.1.0
	 * @param string $key Exact verified context seal.
	 * @param string $operation_id Exact server-issued command identifier.
	 * @return string Native nonce action, containing no submitted field data.
	 */
	private static function pcov_inline_action( string $key, string $operation_id ): string {
		return 'pcov_dashboard_inline_submit|' . $key . '|' . $operation_id;
	}

	/**
	 * Marks every user-specific response as private and uncacheable.
	 *
	 * @since 0.1.0
	 * @param array $data Actual authorized result.
	 * @return \WP_REST_Response Current private response.
	 */
	private static function pcov_response( array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}

	/**
	 * Reports a safe current refusal without echoing private selectors or field values.
	 *
	 * @since 0.1.0
	 * @param string $code Stable finite domain code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe customer-facing error.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This content action could not be completed. Refresh the page and try again.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => 503 === $status,
			)
		);
	}
}
