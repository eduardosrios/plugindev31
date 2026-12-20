<?php
/**
 * Renders account controls only on the configured native pages.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Preserves native page content and adds the actual selected account workflow.
 *
 * @since 0.1.0
 */
final class Pcov_AccountPages {
	/**
	 * Actual account composition.
	 *
	 * @since 0.1.0
	 * @var Pcov_AccountModule
	 */
	private Pcov_AccountModule $pcov_module;
	/**
	 * Current actual General page assignments.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current selected account page kind.
	 *
	 * @since 0.1.0
	 * @var string|null
	 */
	private ?string $pcov_kind = null;
	/**
	 * Actual browser-bound verification command result.
	 *
	 * @since 0.1.0
	 * @var array|\WP_Error|null
	 */
	private array|\WP_Error|null $pcov_verification = null;
	/**
	 * Binds current page assignments and actual account services.
	 *
	 * @since 0.1.0
	 * @param Pcov_AccountModule        $module Actual account services.
	 * @param Pcov_DefinitionRepository $definitions Current General settings.
	 */
	public function __construct( Pcov_AccountModule $module, Pcov_DefinitionRepository $definitions ) {
		$this->pcov_module      = $module;
		$this->pcov_definitions = $definitions;
	}
	/**
	 * Installs native page preparation and content rendering without a new shortcode.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		add_action( 'template_redirect', array( $this, 'pcov_prepare' ), 5 );
		add_filter( 'the_content', array( $this, 'pcov_content' ), 20 );
		add_filter( 'query_vars', array( $this, 'pcov_query_vars' ) );
	}
	/**
	 * Prepares cookies and no-store headers before the configured page emits bytes.
	 *
	 * @since 0.1.0
	 */
	public function pcov_prepare(): void {
		if ( ! is_singular( 'page' ) || is_feed() || is_preview() ) {
			return; }
		$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $settings ) ) {
			return; }
		$id = get_queried_object_id();
		foreach ( array( 'login', 'registration', 'password_reset' ) as $kind ) {
			if ( ( $settings['values'][ $kind . '_page_id' ] ?? 0 ) === $id ) {
				$this->pcov_kind = $kind;
				break; }
		}
		if ( null === $this->pcov_kind ) {
			return; }
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		$this->pcov_module->pcov_browser();
		wp_enqueue_style( 'pcov-form-runtime', PCOV_URL . 'assets/css/pcov-form-runtime.css', array(), PCOV_VERSION );
		wp_enqueue_script( 'pcov-authentication', PCOV_URL . 'assets/js/pcov-authentication.js', array( 'wp-i18n', 'password-strength-meter' ), PCOV_VERSION, true );
		wp_enqueue_script( 'pcov-challenge', PCOV_URL . 'assets/js/pcov-challenge.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		wp_set_script_translations( 'pcov-authentication', 'portalcove', PCOV_PATH . 'languages' );
		wp_set_script_translations( 'pcov-challenge', 'portalcove', PCOV_PATH . 'languages' );
		if ( 'login' === $this->pcov_kind && isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) && isset( $_POST['pcov_verify_handle'], $_POST['pcov_verify_ticket'], $_POST['_wpnonce'] ) ) {
			if ( ! is_string( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'pcov_account_email_confirm' ) || ! is_string( $_POST['pcov_verify_handle'] ) || ! is_string( $_POST['pcov_verify_ticket'] ) ) {
				$this->pcov_verification = Pcov_AccountModule::pcov_error( 'pcov_account_nonce_invalid', 403 );
				return;
			}
			$this->pcov_verification = $this->pcov_module->pcov_confirm_email( sanitize_text_field( wp_unslash( $_POST['pcov_verify_handle'] ) ), sanitize_text_field( wp_unslash( $_POST['pcov_verify_ticket'] ) ) );
		}
	}
	/**
	 * Adds actual controls to the main configured page loop only.
	 *
	 * @since 0.1.0
	 * @param string $content Original native page content.
	 * @return string Original content plus escaped actual account workflow.
	 */
	public function pcov_content( string $content ): string {
		if ( null === $this->pcov_kind || ! is_main_query() || ! in_the_loop() || get_the_ID() !== get_queried_object_id() ) {
			return $content; }
		if ( 'registration' === $this->pcov_kind ) {
			$rendered = $this->pcov_module->pcov_render_registration();
		} elseif ( 'login' === $this->pcov_kind && ( null !== $this->pcov_verification || '' !== get_query_var( 'pcov_verify', '' ) ) ) {
			$rendered = $this->pcov_email_confirmation();
		} else {
			$mode   = 'login' === $this->pcov_kind ? ( 0 < get_current_user_id() ? 'logout' : 'login' ) : ( ( '' !== get_query_var( 'pcov_login', '' ) && '' !== get_query_var( 'pcov_key', '' ) ) ? 'reset' : 'recovery' );
			$ticket = $this->pcov_module->pcov_ticket( $mode );
			if ( is_wp_error( $ticket ) ) {
				$rendered = $ticket; } else {
				$paths    = array(
					'login'    => 'login',
					'logout'   => 'logout',
					'recovery' => 'request-reset',
					'reset'    => 'reset-password',
				);
				$provider = $this->pcov_module->pcov_provider( $mode );
				if ( is_wp_error( $provider ) ) {
					$rendered = $provider; } else {
					$view = array(
						'endpoint'           => rest_url( 'portalcove/v1/auth/' . $paths[ $mode ] ),
						'ticket'             => $ticket,
						'nonce'              => wp_create_nonce( 'wp_rest' ),
						'challenge_required' => 'off' !== $provider,
					);
					foreach ( array(
						'login'          => 'login_url',
						'password_reset' => 'recovery_url',
						'registration'   => 'registration_url',
					) as $kind => $key ) {
						$url = $this->pcov_module->pcov_page_url( $kind );
						if ( is_string( $url ) ) {
							$view[ $key ] = $url; }
					}
					if ( 'reset' === $mode ) {
						$view['login'] = is_string( get_query_var( 'pcov_login', '' ) ) ? sanitize_text_field( get_query_var( 'pcov_login', '' ) ) : '';
						$view['key']   = is_string( get_query_var( 'pcov_key', '' ) ) ? sanitize_text_field( get_query_var( 'pcov_key', '' ) ) : '';
					}
					$rendered = $this->pcov_module->pcov_authentication()->pcov_render( $mode, $view );
					}
				}
		}
		return $content . ( is_wp_error( $rendered ) ? '<p class="pcov-account-notice" role="status">' . esc_html( $rendered->get_error_message() ) . '</p>' : $rendered );
	}
	/**
	 * Renders explicit email confirmation so link inspection never consumes a handle.
	 *
	 * @since 0.1.0
	 * @return string|\WP_Error Escaped confirmation or actual result.
	 */
	private function pcov_email_confirmation(): string|\WP_Error {
		if ( is_wp_error( $this->pcov_verification ) ) {
			return $this->pcov_verification; }
		if ( is_array( $this->pcov_verification ) ) {
			return '<p class="pcov-account-notice" role="status">' . esc_html__( 'Your email address is verified. Any required account approval still applies.', 'portalcove' ) . '</p>'; }
		$handle = is_string( get_query_var( 'pcov_verify', '' ) ) ? sanitize_text_field( get_query_var( 'pcov_verify', '' ) ) : '';
		if ( ! preg_match( '/^[1-9][0-9]{0,15}\.[a-f0-9]{64}$/D', $handle ) ) {
			return Pcov_AccountModule::pcov_error( 'pcov_account_verification_invalid', 400 ); }
		$ticket = $this->pcov_module->pcov_ticket( 'verification' );
		if ( is_wp_error( $ticket ) ) {
			return $ticket; }
		return '<form class="pcov-account-confirmation" method="post"><p>' . esc_html__( 'Confirm your email address. This action does not sign you in or approve a pending account.', 'portalcove' ) . '</p><input type="hidden" name="pcov_verify_handle" value="' . esc_attr( $handle ) . '"><input type="hidden" name="pcov_verify_ticket" value="' . esc_attr( $ticket ) . '">' . wp_nonce_field( 'pcov_account_email_confirm', '_wpnonce', false, false ) . '<button type="submit">' . esc_html__( 'Verify email address', 'portalcove' ) . '</button></form>';
	}
	/**
	 * Registers read-only native page query variables; inspection never consumes a link.
	 *
	 * @since 0.1.0
	 * @param array $variables Current native public query variable names.
	 * @return array Existing names plus the finite account link parameters.
	 */
	public function pcov_query_vars( array $variables ): array {
		return array_values( array_unique( array_merge( $variables, array( 'pcov_login', 'pcov_key', 'pcov_verify' ) ) ) );
	}
}
