<?php
/**
 * PaymentVerifier boundary.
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
 * Defines the PaymentVerifier contract.
 *
 * @since 0.1.0
 */
interface Pcov_PaymentVerifier {

	/**
	 * Verify event.
	 *
	 * @since 0.1.0
	 * @param array  $headers Headers for this domain operation.
	 * @param string $raw_body Raw body for this domain operation.
	 * @return array|\WP_Error VerifiedProviderEvent.
	 */
	public function pcov_verify_event( array $headers, string $raw_body ): array|\WP_Error;
}
