<?php
/**
 * Posting-limit requirements resolved from trusted usage facts.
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
 * Preserves independent quota buckets for the shared atomic usage service.
 *
 * @since 0.1.0
 */
final class Pcov_WorkflowLimits {
	/**
	 * Checks configured quota limits and returns the required native buckets.
	 *
	 * This read does not reserve allowance; the coordinator must reserve all
	 * returned buckets atomically before the first accepted submission effect.
	 *
	 * @since 0.1.0
	 * @param array $rules Trusted scope/window/limit rules.
	 * @param array $facts Server-resolved usage facts keyed by configured rule ID.
	 * @return array|\WP_Error Required buckets or a precise limit/setup error.
	 */
	public function pcov_evaluate( array $rules, array $facts ): array|\WP_Error {
		$buckets = array();
		$seen    = array();
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || ! isset( $rule['id'], $rule['scope'], $rule['window'] ) || ! is_string( $rule['id'] ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $rule['id'] ) || isset( $seen[ $rule['id'] ] ) || ! array_key_exists( 'limit', $rule ) || ! in_array( $rule['scope'], array( 'user', 'role', 'form', 'plan' ), true ) || ! in_array( $rule['window'], array( 'hour', 'day', 'lifetime', 'period' ), true ) ) {
				return new \WP_Error( 'pcov_invalid_limit', __( 'The posting limit configuration is invalid.', 'portalcove' ), array( 'status' => 422 ) );
			}
			$seen[ $rule['id'] ] = true;
			if ( null === $rule['limit'] ) {
				continue;
			}
			if ( ! is_int( $rule['limit'] ) || 0 > $rule['limit'] ) {
				return new \WP_Error( 'pcov_invalid_limit', __( 'The posting limit configuration is invalid.', 'portalcove' ), array( 'status' => 422 ) );
			}
			$fact = $facts[ $rule['id'] ] ?? null;
			if ( ! is_array( $fact ) || ! isset( $fact['bucket_key'], $fact['used'], $fact['reserved'], $fact['eligible'] ) || ! is_string( $fact['bucket_key'] ) || '' === $fact['bucket_key'] || ! is_int( $fact['used'] ) || ! is_int( $fact['reserved'] ) || 0 > $fact['used'] || 0 > $fact['reserved'] || ! is_bool( $fact['eligible'] ) ) {
				return new \WP_Error(
					'pcov_usage_unavailable',
					__( 'The posting allowance could not be checked. Please try again later.', 'portalcove' ),
					array(
						'status'    => 503,
						'retryable' => true,
					)
				);
			}
			if ( false === $fact['eligible'] ) {
				continue;
			}
			if ( $fact['used'] >= $rule['limit'] || $fact['reserved'] >= $rule['limit'] - $fact['used'] ) {
				return new \WP_Error(
					'pcov_submission_limit',
					__( 'The posting allowance has been reached.', 'portalcove' ),
					array(
						'status'    => 429,
						'retryable' => false,
					)
				);
			}
			$buckets[] = array(
				'rule_id'    => $rule['id'],
				'bucket_key' => $fact['bucket_key'],
				'limit'      => $rule['limit'],
				'scope'      => $rule['scope'],
				'window'     => $rule['window'],
			);
		}
		return $buckets;
	}
}
