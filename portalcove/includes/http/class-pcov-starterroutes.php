<?php
/**
 * Explicit native owner command for the finite original starter catalog.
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
 * Keeps starter creation behind a native authenticated POST action.
 *
 * @since 0.1.0
 */
final class Pcov_StarterRoutes {
	/**
	 * Current nonce-, actor- and policy-bound command service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Starters
	 */
	private Pcov_Starters $pcov_starters;

	/**
	 * Receives the actual existing-writer service.
	 *
	 * @since 0.1.0
	 * @param Pcov_Starters $starters Current original starter service.
	 */
	public function __construct( Pcov_Starters $starters ) {
		$this->pcov_starters = $starters;
	}

	/**
	 * Registers only the authenticated native command, never an activation hook.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		add_action( 'admin_post_pcov_create_starter', array( $this, 'pcov_create' ) );
	}

	/**
	 * Validates the exact finite transport payload before the domain command.
	 *
	 * @since 0.1.0
	 * @param array  $input Exact posted action and catalog identifier.
	 * @param string $nonce Native command nonce.
	 * @return array|\WP_Error Safe created/original result or real refusal.
	 */
	public function pcov_handle( array $input, string $nonce ): array|\WP_Error {
		if ( 2 !== count( $input ) || array_diff( array_keys( $input ), array( 'action', 'starter_id' ) ) || 'pcov_create_starter' !== ( $input['action'] ?? null ) || ! is_string( $input['starter_id'] ?? null ) || strlen( $input['starter_id'] ) > 64 ) {
			return new \WP_Error( 'pcov_starter_invalid', __( 'Choose an example from Instructions and try again.', 'portalcove' ), array( 'status' => 400 ) );
		}
		return $this->pcov_starters->pcov_create( $input['starter_id'], $nonce );
	}

	/**
	 * Runs only a genuine native POST and redirects to the actual saved screen.
	 *
	 * @since 0.1.0
	 */
	public function pcov_create(): void {
		if ( 'POST' !== filter_input( INPUT_SERVER, 'REQUEST_METHOD', FILTER_DEFAULT ) ) {
			wp_die( esc_html__( 'Create a starter from Instructions using its action button.', 'portalcove' ), '', array( 'response' => 405 ) );
		}
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'pcov_starter_' . ( isset( $_POST['starter_id'] ) && is_string( $_POST['starter_id'] ) ? sanitize_key( wp_unslash( $_POST['starter_id'] ) ) : '' ) ) ) {
			wp_die( esc_html__( 'Your session could not be verified. Reload Instructions.', 'portalcove' ), '', array( 'response' => 403 ) );
		}
		$input = wp_unslash( $_POST );
		unset( $input['_wpnonce'] );
		$result = $this->pcov_handle( $input, $nonce );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				array(
					'response'  => is_array( $data ) && is_int( $data['status'] ?? null ) ? absint( $data['status'] ) : 400,
					'back_link' => true,
				)
			);
		}
		$url = 'form' === $result['data']['definition_kind']
			? add_query_arg( 'form_id', $result['resource']['id'], Pcov_AdminNavigation::pcov_url( 'forms' ) )
			: Pcov_DashboardAdmin::pcov_edit_url( $result['resource']['id'] );
		wp_safe_redirect( $url );
		exit;
	}
}
