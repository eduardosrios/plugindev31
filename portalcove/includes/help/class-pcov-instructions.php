<?php
/**
 * Current-product quick reference in the existing Instructions destination.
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
 * Uses actual navigation and a supplied delivered-guide destination.
 *
 * @since 0.1.0
 */
final class Pcov_Instructions {
	/**
	 * Existing owner-authorized original starter service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Starters
	 */
	private Pcov_Starters $pcov_starters;
	/**
	 * Actual delivered guide destination, absent until available.
	 *
	 * @since 0.1.0
	 * @var string|null
	 */
	private ?string $pcov_guide;

	/**
	 * Receives a trusted guide URL only after the product guide is delivered.
	 *
	 * @since 0.1.0
	 * @param Pcov_Starters $starters Owner-authorized original starters.
	 * @param string|null   $guide_url Actual verified guide URL, null while unavailable.
	 * @throws \InvalidArgumentException When the supplied URL is malformed.
	 */
	public function __construct( Pcov_Starters $starters, ?string $guide_url = null ) {
		if ( null !== $guide_url ) {
			$parts = wp_parse_url( $guide_url );
			if ( ! is_array( $parts ) || ! in_array( $parts['scheme'] ?? null, array( 'https', 'http' ), true ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || strlen( $guide_url ) > 2048 || esc_url_raw( $guide_url, array( 'https', 'http' ) ) !== $guide_url ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove guide destination.' );
			}
		}
		$this->pcov_starters = $starters;
		$this->pcov_guide    = $guide_url;
	}

	/**
	 * Builds authorized local guidance without creating or changing anything.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Current guide/catalog model or actual current denial.
	 */
	public function pcov_model(): array|\WP_Error {
		$catalog = $this->pcov_starters->pcov_catalog();
		if ( is_wp_error( $catalog ) ) {
			return $catalog;
		}
		return array(
			'navigation' => Pcov_AdminNavigation::pcov_items(),
			'guide_url'  => $this->pcov_guide,
			'starters'   => $catalog,
			'action_url' => admin_url( 'admin-post.php' ),
		);
	}

	/**
	 * Renders inside the existing blue header and horizontal navigation frame.
	 *
	 * @since 0.1.0
	 * @param array $frame Current trusted Instructions frame.
	 */
	public function pcov_screen( array $frame ): void {
		if ( 'instructions' !== ( $frame['key'] ?? null ) ) {
			return;
		}
		$model = $this->pcov_model();
		if ( is_wp_error( $model ) ) {
			echo '<div class="pcov-admin__notice pcov-admin__notice--error" role="alert"><p>' . esc_html( $model->get_error_message() ) . '</p></div>';
			return;
		}
		require_once PCOV_PATH . 'admin/instructions.php';
		pcov_render_instructions( $model );
	}
}
