<?php
/**
 * Trusted form availability and site-time parsing.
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
 * Evaluates explicit acceptance windows without changing stored data.
 *
 * @since 0.1.0
 */
final class Pcov_WorkflowAvailability {
	/**
	 * Parses a complete site-local datetime without accepting normalized dates.
	 *
	 * @since 0.1.0
	 * @param mixed $value Site-local Y-m-d H:i:s value.
	 * @return int|\WP_Error UTC Unix timestamp or a validation error.
	 */
	public static function pcov_timestamp( mixed $value ): int|\WP_Error {
		if ( ! is_string( $value ) ) {
			return new \WP_Error( 'pcov_invalid_date', __( 'Choose a valid date and time.', 'portalcove' ), array( 'status' => 422 ) );
		}
		$date   = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, wp_timezone() );
		$errors = \DateTimeImmutable::getLastErrors();
		if ( false === $date || ( false !== $errors && ( 0 < $errors['warning_count'] || 0 < $errors['error_count'] ) ) || $date->format( 'Y-m-d H:i:s' ) !== $value ) {
			return new \WP_Error( 'pcov_invalid_date', __( 'Choose a valid date and time.', 'portalcove' ), array( 'status' => 422 ) );
		}
		return $date->getTimestamp();
	}

	/**
	 * Checks a half-open start/end acceptance window.
	 *
	 * @since 0.1.0
	 * @param array $settings Trusted optional starts_at/ends_at settings.
	 * @param int   $now Current UTC Unix timestamp.
	 * @return array|\WP_Error Open-window facts or a refusal.
	 */
	public function pcov_evaluate( array $settings, int $now ): array|\WP_Error {
		$start = null;
		$end   = null;
		foreach ( array( 'starts_at', 'ends_at' ) as $key ) {
			if ( ! array_key_exists( $key, $settings ) || null === $settings[ $key ] || '' === $settings[ $key ] ) {
				continue;
			}
			$parsed = self::pcov_timestamp( $settings[ $key ] );
			if ( is_wp_error( $parsed ) ) {
				return $parsed;
			}
			if ( 'starts_at' === $key ) {
				$start = $parsed;
			} else {
				$end = $parsed;
			}
		}
		if ( null !== $start && null !== $end && $end <= $start ) {
			return new \WP_Error( 'pcov_invalid_window', __( 'The closing time must follow the opening time.', 'portalcove' ), array( 'status' => 422 ) );
		}
		if ( null !== $start && $now < $start ) {
			return new \WP_Error(
				'pcov_form_pending',
				__( 'This form is not accepting submissions yet.', 'portalcove' ),
				array(
					'status'      => 403,
					'retry_after' => $start - $now,
				)
			);
		}
		if ( null !== $end && $now >= $end ) {
			return new \WP_Error( 'pcov_form_expired', __( 'This form is no longer accepting submissions.', 'portalcove' ), array( 'status' => 403 ) );
		}
		return array(
			'starts_at' => $start,
			'ends_at'   => $end,
		);
	}
}
