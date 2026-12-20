<?php
/**
 * Pre-output preparation for actual guest form placements and verification.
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
 * Issues browser cookies before native templates emit bytes; GET creates no draft.
 *
 * @since 0.1.0
 */
final class Pcov_GuestPages {
	/**
	 * Actual guest coordinator.
	 *
	 * @var Pcov_GuestModule
	 */
	private Pcov_GuestModule $pcov_guests;

	/**
	 * Actual public registration browser preparation.
	 *
	 * @var Pcov_AccountModule
	 */
	private Pcov_AccountModule $pcov_accounts;

	/**
	 * Current saved form loader.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;

	/**
	 * Read-only confirmation markup prepared before output.
	 *
	 * @var string|\WP_Error|null
	 */
	private string|\WP_Error|null $pcov_confirmation = null;

	/**
	 * Binds actual current services without changing native state.
	 *
	 * @since 0.1.0
	 * @param Pcov_GuestModule   $guests Actual guest coordinator.
	 * @param Pcov_AccountModule $accounts Actual account coordinator.
	 * @param Pcov_FormService   $forms Current form loader.
	 */
	public function __construct( Pcov_GuestModule $guests, Pcov_AccountModule $accounts, Pcov_FormService $forms ) {
		$this->pcov_guests   = $guests;
		$this->pcov_accounts = $accounts;
		$this->pcov_forms    = $forms;
	}

	/**
	 * Registers finite native preparation and the read-only local landing.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		add_action( 'template_redirect', array( $this, 'pcov_prepare' ), 4 );
		add_filter( 'query_vars', array( $this, 'pcov_query_vars' ) );
		add_filter( 'template_include', array( $this, 'pcov_template' ) );
	}

	/**
	 * Registers only the purpose-bound email landing parameter.
	 *
	 * @since 0.1.0
	 * @param array $variables Existing native variables.
	 * @return array Existing names plus the finite guest parameter.
	 */
	public function pcov_query_vars( array $variables ): array {
		return array_values( array_unique( array_merge( $variables, array( 'pcov_guest_verify' ) ) ) );
	}

	/**
	 * Prepares only actual singular placements or an explicit local verification link.
	 *
	 * @since 0.1.0
	 */
	public function pcov_prepare(): void {
		if ( 0 !== get_current_user_id() || is_feed() || is_preview() ) {
			return;
		}
		$raw = get_query_var( 'pcov_guest_verify', '' );
		if ( '' !== $raw ) {
			self::pcov_headers();
			$this->pcov_confirmation = is_string( $raw ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $raw ) ? $this->pcov_guests->pcov_render_verification( $raw ) : new \WP_Error( 'pcov_guest_verification_unavailable', __( 'This verification link is unavailable.', 'portalcove' ), array( 'status' => 400 ) );
			return;
		}
		$post = get_queried_object();
		if ( ! is_singular() || ! $post instanceof \WP_Post ) {
			return;
		}
		foreach ( Pcov_PlacementProviders::pcov_embedded_ids( $post->post_content, 'form' ) as $id ) {
			$form = $this->pcov_forms->pcov_load( $id );
			if ( is_wp_error( $form ) || 'enabled' !== $form['status'] ) {
				continue;
			}
			if ( 'post' === $form['target']['kind'] && true === ( $form['workflow']['guest_enabled'] ?? false ) ) {
				self::pcov_headers();
				$this->pcov_guests->pcov_ticket( $id, 'open', 'pcov_guest', true );
			} elseif ( 'user' === $form['target']['kind'] && true === ( $form['workflow']['registration_enabled'] ?? false ) ) {
				self::pcov_headers();
				$this->pcov_accounts->pcov_browser();
			}
		}
	}

	/**
	 * Selects the owned confirmation template only for the prepared local landing.
	 *
	 * @since 0.1.0
	 * @param string $template Current native theme template.
	 * @return string Exact owned template or unchanged native template.
	 */
	public function pcov_template( string $template ): string {
		if ( null === $this->pcov_confirmation ) {
			return $template;
		}
		$confirmation = $this->pcov_confirmation;
		$html         = is_wp_error( $confirmation ) ? '<p class="pcov-guest-notice" role="status">' . esc_html( $confirmation->get_error_message() ) . '</p>' : $confirmation;
		set_query_var( 'pcov_guest_confirmation_view', $html );
		return PCOV_PATH . 'public/forms/guest-verification.php';
	}

	/**
	 * Keeps browser-specific tickets and email purpose links out of shared caches.
	 *
	 * @since 0.1.0
	 */
	private static function pcov_headers(): void {
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: no-referrer' );
	}
}
