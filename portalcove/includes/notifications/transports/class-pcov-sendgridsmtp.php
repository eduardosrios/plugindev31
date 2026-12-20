<?php
/**
 * Selected SendGrid SMTP preset with a fixed approved host.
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
 * Applies the approved SendGrid SMTP endpoint and authentication contract.
 *
 * @since 0.1.0
 */
final class Pcov_SendGridSmtp extends Pcov_LocalSmtp {
	/**
	 * Validates supported encrypted SMTP port choices without arbitrary hosts.
	 *
	 * @since 0.1.0
	 * @param array $configuration Exact integer port and encryption selection.
	 * @return array|\WP_Error Validated selected preset or safe refusal.
	 */
	public static function pcov_configuration( array $configuration ): array|\WP_Error {
		$ports = array(
			25   => 'starttls',
			587  => 'starttls',
			2525 => 'starttls',
			465  => 'smtps',
		);
		if ( array_diff( array_keys( $configuration ), array( 'port', 'encryption' ) ) || ! is_int( $configuration['port'] ?? null ) || ! isset( $ports[ $configuration['port'] ] ) || ( $configuration['encryption'] ?? null ) !== $ports[ $configuration['port'] ] ) {
			return Pcov_NativeMail::pcov_error( 'pcov_email_transport_configuration' ); }
		return $configuration;
	}

	/**
	 * Fixes the host and literal username while retaining the opaque API key.
	 *
	 * @since 0.1.0
	 * @param array $configuration Saved encrypted port selection.
	 * @param array $credentials Ephemeral password; username must be the documented literal apikey.
	 * @return array|\WP_Error Exact SendGrid SMTP profile or safe refusal.
	 */
	protected function pcov_profile( array $configuration, array $credentials ): array|\WP_Error {
		$configuration = self::pcov_configuration( $configuration );
		if ( is_wp_error( $configuration ) || ! self::pcov_credentials( $credentials ) || 'apikey' !== $credentials['username'] ) {
			return Pcov_NativeMail::pcov_error( 'pcov_email_transport_configuration' ); }
		return array_merge(
			$configuration,
			$credentials,
			array(
				'host' => 'smtp.sendgrid.net',
				'auth' => true,
			)
		);
	}
}
