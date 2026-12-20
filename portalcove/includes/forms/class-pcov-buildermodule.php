<?php
/**
 * Connects the owner form designer to its actual protected commands.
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
 * Uses one configuration service for the admin editor and real JSON writes.
 *
 * @since 0.1.0
 */
final class Pcov_BuilderModule {
	/**
	 * Current complete form configuration service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Builder
	 */
	private Pcov_Builder $pcov_builder;
	/**
	 * Current authenticated actor issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Receives the same actual Builder used by configuration import.
	 *
	 * @since 0.1.0
	 * @param Pcov_Builder       $builder Current owner configuration service.
	 * @param Pcov_ActorResolver $actors Actual current request actors.
	 */
	public function __construct( Pcov_Builder $builder, Pcov_ActorResolver $actors ) {
		$this->pcov_builder = $builder;
		$this->pcov_actors  = $actors;
	}
	/**
	 * Registers only the two actual editor commands.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		foreach ( array( 'save', 'clone' ) as $action ) {
			register_rest_route(
				'portalcove/v1',
				'/builder/forms/' . $action,
				array(
					'methods'             => 'POST',
					'permission_callback' => array( $this, 'pcov_permission' ),
					'callback'            => array( $this, 'pcov_handle' ),
				)
			);
		}
	}
	/**
	 * Requires the native owner browser cookie, capabilities and REST nonce.
	 *
	 * The Builder independently applies current configured owner policy.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native browser request.
	 * @return true|\WP_Error Current native permission or refusal.
	 */
	public function pcov_permission( \WP_REST_Request $request ): true|\WP_Error {
		$id = get_current_user_id();
		if ( $id < 1 || wp_validate_auth_cookie( '', 'logged_in' ) !== $id || ! current_user_can( 'manage_options' ) || ! current_user_can( 'pcov_manage' ) || ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_forbidden', __( 'Reload the form designer before saving.', 'portalcove' ), 403 );
		}
		return true;
	}
	/**
	 * Dispatches strict typed commands without accepting posted actors.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual authenticated JSON request.
	 * @return \WP_REST_Response|\WP_Error Actual persisted definition or refusal.
	 */
	public function pcov_handle( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( ! $request->is_json_content_type() ) {
			return self::pcov_error( 'pcov_json_required', __( 'Send the form as JSON.', 'portalcove' ), 415 );
		}
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$action = basename( $request->get_route() );
		$nonce  = $request->get_header( 'X-WP-Nonce' );
		if ( 'save' === $action ) {
			$result = $this->pcov_builder->pcov_save( $body, $nonce );
		} elseif ( 'clone' === $action ) {
			if ( 2 !== count( $body ) || array_diff( array_keys( $body ), array( 'id', 'expected_revision' ) ) || ! is_int( $body['id'] ?? null ) || $body['id'] < 1 || ! is_int( $body['expected_revision'] ?? null ) || $body['expected_revision'] < 1 ) {
				return self::pcov_error( 'pcov_invalid_request', __( 'Choose the current saved form before duplicating it.', 'portalcove' ), 400 );
			}
			$result = $this->pcov_builder->pcov_clone( $body['id'], $body['expected_revision'], $nonce );
		} else {
			return self::pcov_error( 'pcov_invalid_request', __( 'This form action is unavailable.', 'portalcove' ), 404 );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = new \WP_REST_Response( $result, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		return $response;
	}
	/**
	 * Renders real saved forms or the authorized current editor inside the frame.
	 *
	 * @since 0.1.0
	 * @param array $frame Current finite admin destination.
	 */
	public function pcov_screen( array $frame ): void {
		if ( 'forms' !== ( $frame['key'] ?? null ) ) {
			$this->pcov_notice( self::pcov_error( 'pcov_invalid_request', __( 'This form screen is unavailable.', 'portalcove' ), 404 ) );
			return;
		}
		$raw = filter_input( INPUT_GET, 'form_id', FILTER_DEFAULT );
		if ( null === $raw ) {
			$this->pcov_list_screen();
			return;
		}
		if ( 'new' !== $raw && ( ! is_string( $raw ) || 1 !== preg_match( '/^[1-9][0-9]{0,15}$/D', $raw ) || (float) $raw > min( PHP_INT_MAX, 9007199254740991 ) ) ) {
			$this->pcov_notice( self::pcov_error( 'pcov_invalid_request', __( 'Choose a saved form from the Forms list.', 'portalcove' ), 400 ) );
			return;
		}
		$view = $this->pcov_builder->pcov_editor(
			'new' === $raw ? null : (int) $raw,
			array(
				'save'  => rest_url( 'portalcove/v1/builder/forms/save' ),
				'clone' => rest_url( 'portalcove/v1/builder/forms/clone' ),
			)
		);
		if ( is_wp_error( $view ) ) {
			$this->pcov_notice( $view );
			return;
		}
		echo '<p><a href="' . esc_url( Pcov_AdminNavigation::pcov_url( 'forms' ) ) . '">' . esc_html__( 'Back to forms', 'portalcove' ) . '</a></p>';
		require_once PCOV_PATH . 'admin/form-editor.php';
		pcov_render_form_editor( $view );
	}
	/**
	 * Lists current permitted definitions with real edit and pagination links.
	 *
	 * @since 0.1.0
	 */
	private function pcov_list_screen(): void {
		$raw  = filter_input( INPUT_GET, 'pcov_page', FILTER_DEFAULT );
		$page = null === $raw ? 1 : ( is_string( $raw ) && 1 === preg_match( '/^[1-9][0-9]{0,6}$/D', $raw ) && (int) $raw <= 1000000 ? (int) $raw : 0 );
		if ( $page < 1 ) {
			$this->pcov_notice( self::pcov_error( 'pcov_invalid_request', __( 'Choose a valid forms page.', 'portalcove' ), 400 ) );
			return;
		}
		$list = $this->pcov_builder->pcov_list(
			array(
				'page'     => $page,
				'per_page' => 20,
			)
		);
		if ( is_wp_error( $list ) ) {
			$this->pcov_notice( $list );
			return;
		}
		$url = Pcov_AdminNavigation::pcov_url( 'forms' );
		echo '<section class="pcov-admin__panel"><h2>' . esc_html__( 'Submission forms', 'portalcove' ) . '</h2><p>' . esc_html__( 'Configure the fields and rules for the work your members can submit.', 'portalcove' ) . '</p><p><a class="button button-primary" href="' . esc_url( add_query_arg( 'form_id', 'new', $url ) ) . '">' . esc_html__( 'Add form', 'portalcove' ) . '</a></p>';
		if ( array() === $list['items'] ) {
			echo '<p>' . esc_html__( 'No forms are available on this page.', 'portalcove' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Form', 'portalcove' ) . '</th><th scope="col">' . esc_html__( 'Status', 'portalcove' ) . '</th><th scope="col">' . esc_html__( 'Revision', 'portalcove' ) . '</th><th scope="col">' . esc_html__( 'Action', 'portalcove' ) . '</th></tr></thead><tbody>';
			foreach ( $list['items'] as $item ) {
				$label = $item['payload']['name'] ?? sprintf( /* translators: %d: Saved form identifier. */ __( 'Form %d', 'portalcove' ), $item['id'] );
				$state = array(
					'draft'    => __( 'Draft', 'portalcove' ),
					'enabled'  => __( 'Enabled', 'portalcove' ),
					'disabled' => __( 'Disabled', 'portalcove' ),
				)[ $item['state'] ] ?? $item['state'];
				echo '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( $state ) . '</td><td>' . esc_html( (string) $item['revision'] ) . '</td><td><a class="button" href="' . esc_url( add_query_arg( 'form_id', $item['id'], $url ) ) . '">' . esc_html__( 'Edit form', 'portalcove' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<nav aria-label="' . esc_attr__( 'Forms pages', 'portalcove' ) . '">';
		if ( $page > 1 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'pcov_page', $page - 1, $url ) ) . '">' . esc_html__( 'Previous page', 'portalcove' ) . '</a> ';
		}
		if ( $page * 20 < $list['total'] ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'pcov_page', $page + 1, $url ) ) . '">' . esc_html__( 'Next page', 'portalcove' ) . '</a>';
		}
		echo '</nav></section>';
	}
	/**
	 * Displays a safe domain error inside the already rendered admin frame.
	 *
	 * @since 0.1.0
	 * @param \WP_Error $error Actual domain or input failure.
	 */
	private function pcov_notice( \WP_Error $error ): void {
		echo '<div class="pcov-admin__notice pcov-admin__notice--error" role="alert"><p>' . esc_html( $error->get_error_message() ) . '</p></div>';
	}
	/**
	 * Returns a finite transport error without request data.
	 *
	 * @since 0.1.0
	 * @param string $code Stable domain error code.
	 * @param string $message Safe translated recovery guidance.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Typed refusal.
	 */
	private static function pcov_error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
