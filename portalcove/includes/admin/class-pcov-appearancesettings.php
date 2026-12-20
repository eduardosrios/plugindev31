<?php
/**
 * Owner controls for the existing public portal appearance service.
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
 * Delegates every appearance write to its existing domain service.
 *
 * @since 0.1.0
 */
final class Pcov_AppearanceSettings {
	/**
	 * Sole appearance writer.
	 *
	 * @var Pcov_Appearance
	 */
	private Pcov_Appearance $pcov_appearance;
	/**
	 * Shared native actor issuer.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current common settings policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current configured-owner predicate.
	 *
	 * @var \Closure
	 */
	private \Closure $pcov_owner;
	/**
	 * Binds current services without changing settings or public rendering.
	 *
	 * @since 0.1.0
	 * @param Pcov_Appearance             $appearance Existing sole appearance writer.
	 * @param Pcov_WordPressActorResolver $actors Same issuer used by the public shell.
	 * @param Pcov_Policy                 $policy Current common policy.
	 * @param callable                    $owner Current configured-owner predicate accepting native user ID.
	 */
	public function __construct( Pcov_Appearance $appearance, Pcov_WordPressActorResolver $actors, Pcov_Policy $policy, callable $owner ) {
		$this->pcov_appearance = $appearance;
		$this->pcov_actors     = $actors;
		$this->pcov_policy     = $policy;
		$this->pcov_owner      = \Closure::fromCallable( $owner );
	}
	/**
	 * Requires the current configured owner and existing native/common permissions.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual current resolver-created native actor.
	 * @return true|\WP_Error Current owner authorization or refusal.
	 */
	public function pcov_authorize( array $actor ): true|\WP_Error {
		$current = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $current ) || $current !== $actor || is_wp_error( $this->pcov_actors->pcov_revalidate( $actor ) ) || ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) || true !== ( $this->pcov_owner )( $actor['user_id'] ) ) {
			return $this->pcov_error( 'pcov_appearance_forbidden', 403 );
		}
		$allowed = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_settings_read',
			array(
				'kind'     => 'definition',
				'type'     => 'appearance',
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		return is_wp_error( $allowed ) ? $allowed : true;
	}
	/**
	 * Builds the exact owner view from the current validated appearance values.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual current native owner actor.
	 * @return array|\WP_Error Current values, roles, nonces and selected logo, or refusal.
	 */
	public function pcov_view( array $actor ): array|\WP_Error {
		$allowed = $this->pcov_authorize( $actor );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$stored = $this->pcov_appearance->pcov_read();
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$roles = array();
		foreach ( wp_roles()->roles as $key => $role ) {
			$roles[] = array(
				'id'   => $key,
				'name' => translate_user_role( $role['name'] ),
			);
		}
		$logo = 0 === $stored['values']['logo_id'] ? false : wp_get_attachment_image_url( $stored['values']['logo_id'], 'full' );
		return $stored + array(
			'roles'           => $roles,
			'logo_url'        => is_string( $logo ) ? $logo : '',
			'can_choose_logo' => current_user_can( 'upload_files' ),
			'endpoint'        => rest_url( 'portalcove/v1/appearance' ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'action_nonce'    => wp_create_nonce( 'pcov_settings_appearance' ),
			'dashboards_url'  => Pcov_AdminNavigation::pcov_url( 'dashboards' ),
		);
	}
	/**
	 * Delegates a typed patch and exact current revision to the sole domain writer.
	 *
	 * @since 0.1.0
	 * @param array  $actor Actual current native owner actor.
	 * @param array  $values Existing appearance keys only; omitted keys retain their values.
	 * @param int    $expected_revision Exact appearance revision, zero when absent.
	 * @param string $action_nonce Native pcov_settings_appearance nonce.
	 * @return array|\WP_Error Actual current view after save, or original domain refusal.
	 */
	public function pcov_save( array $actor, array $values, int $expected_revision, string $action_nonce ): array|\WP_Error {
		$allowed = $this->pcov_authorize( $actor );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$saved = $this->pcov_appearance->pcov_save( $values, $expected_revision, $action_nonce );
		return is_wp_error( $saved ) ? $saved : $this->pcov_view( $actor );
	}
	/**
	 * Registers only native-cookie owner appearance read and save transport.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		register_rest_route(
			'portalcove/v1',
			'/appearance',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( $this, 'pcov_permission' ),
					'callback'            => array( $this, 'pcov_request_read' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( $this, 'pcov_permission' ),
					'callback'            => array( $this, 'pcov_request_save' ),
				),
			)
		);
	}
	/**
	 * Requires an actual current native browser cookie, REST nonce and owner.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual owner request.
	 * @return true|\WP_Error Current browser permission or refusal.
	 */
	public function pcov_permission( \WP_REST_Request $request ): true|\WP_Error {
		if ( ! is_user_logged_in() || (int) wp_validate_auth_cookie( '', 'logged_in' ) !== get_current_user_id() || ! wp_verify_nonce( $request->get_header( 'x_wp_nonce' ), 'wp_rest' ) ) {
			return $this->pcov_error( 'pcov_appearance_nonce', 403 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		return is_wp_error( $actor ) ? $actor : $this->pcov_authorize( $actor );
	}
	/**
	 * Reads current values for an explicitly authorized reload.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual owner GET request with no query controls.
	 * @return array|\WP_Error Current owner view or refusal.
	 */
	public function pcov_request_read( \WP_REST_Request $request ): array|\WP_Error {
		$allowed = $this->pcov_permission( $request );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( $request->get_query_params() ) {
			return $this->pcov_error( 'pcov_appearance_invalid', 422 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		return is_wp_error( $actor ) ? $actor : $this->pcov_view( $actor );
	}
	/**
	 * Parses a finite typed JSON patch without accepting posted actor authority.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual owner POST request.
	 * @return array|\WP_Error Actual saved owner view or safe refusal.
	 */
	public function pcov_request_save( \WP_REST_Request $request ): array|\WP_Error {
		$allowed = $this->pcov_permission( $request );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$input = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $input ) ) {
			return $input;
		}
		if ( count( $input ) !== 3 || array_diff( array_keys( $input ), array( 'values', 'expected_revision', 'action_nonce' ) ) || ! is_array( $input['values'] ?? null ) || ! is_int( $input['expected_revision'] ?? null ) || ! is_string( $input['action_nonce'] ?? null ) ) {
			return $this->pcov_error( 'pcov_appearance_invalid', 422 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		return is_wp_error( $actor ) ? $actor : $this->pcov_save( $actor, $input['values'], $input['expected_revision'], $input['action_nonce'] );
	}
	/**
	 * Returns a safe translated owner error without submitted values.
	 *
	 * @since 0.1.0
	 * @param string $code Exact failure code.
	 * @param int    $status HTTP error status.
	 * @return \WP_Error Safe native error.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'Portal appearance is unavailable. Refresh the settings and check your current access.', 'portalcove' ), array( 'status' => $status ) );
	}
}
