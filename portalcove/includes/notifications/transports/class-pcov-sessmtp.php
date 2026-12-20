<?php
/**
 * Selected Amazon SES regional SMTP preset with issued SMTP credentials.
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
 * Uses only evidenced Amazon SES SMTP regions and issued region credentials.
 *
 * @since 0.1.0
 */
final class Pcov_SesSmtp extends Pcov_LocalSmtp {
	/**
	 * Returns the finite standard SES SMTP region list used by this release.
	 *
	 * @since 0.1.0
	 * @return string[] Current evidenced region identifiers; no arbitrary endpoint expansion.
	 */
	public static function pcov_regions(): array {
		return array( 'us-east-2', 'us-east-1', 'us-west-1', 'us-west-2', 'ap-south-1', 'ap-northeast-3', 'ap-northeast-2', 'ap-southeast-1', 'ap-southeast-2', 'ap-northeast-1', 'ca-central-1', 'eu-central-1', 'eu-west-1', 'eu-west-2', 'eu-west-3', 'eu-north-1', 'sa-east-1', 'us-gov-west-1', 'us-gov-east-1' );
	}

	/**
	 * Validates an actual regional SMTP destination and matching encrypted port.
	 *
	 * @since 0.1.0
	 * @param array $configuration Exact region, integer port and encryption selection.
	 * @return array|\WP_Error Validated regional selection or safe refusal.
	 */
	public static function pcov_configuration( array $configuration ): array|\WP_Error {
		$ports = array(
			25   => 'starttls',
			587  => 'starttls',
			2587 => 'starttls',
			465  => 'smtps',
			2465 => 'smtps',
		);
		if ( array_diff( array_keys( $configuration ), array( 'region', 'port', 'encryption' ) ) || ! is_string( $configuration['region'] ?? null ) || ! in_array( $configuration['region'], self::pcov_regions(), true ) || ! is_int( $configuration['port'] ?? null ) || ! isset( $ports[ $configuration['port'] ] ) || ( $configuration['encryption'] ?? null ) !== $ports[ $configuration['port'] ] ) {
			return Pcov_NativeMail::pcov_error( 'pcov_email_transport_configuration' ); }
		return $configuration;
	}

	/**
	 * Constructs the selected regional host using supplied SMTP credentials.
	 *
	 * @since 0.1.0
	 * @param array $configuration Saved region and encrypted port selection.
	 * @param array $credentials Ephemeral issued SES SMTP username/password, never AWS key derivation.
	 * @return array|\WP_Error Exact regional SMTP profile or safe refusal.
	 */
	protected function pcov_profile( array $configuration, array $credentials ): array|\WP_Error {
		$configuration = self::pcov_configuration( $configuration );
		if ( is_wp_error( $configuration ) || ! self::pcov_credentials( $credentials ) ) {
			return Pcov_NativeMail::pcov_error( 'pcov_email_transport_configuration' ); }
		return array_merge(
			$configuration,
			$credentials,
			array(
				'host' => 'email-smtp.' . $configuration['region'] . '.amazonaws.com',
				'auth' => true,
			)
		);
	}
}
