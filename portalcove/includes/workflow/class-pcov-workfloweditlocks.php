<?php
/**
 * Independent manual and elapsed-time edit locks.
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
 * Checks current post/user locks without treating them as authorization.
 *
 * @since 0.1.0
 */
final class Pcov_WorkflowEditLocks {
	/**
	 * Evaluates configured locks against server-resolved facts.
	 *
	 * @since 0.1.0
	 * @param array $settings Trusted enabled/users/posts/after_hours settings.
	 * @param array $facts Actual user ID, post ID, creation time and unlock facts.
	 * @param int   $now Current UTC Unix timestamp.
	 * @return array|\WP_Error Unlocked facts or a lock refusal.
	 */
	public function pcov_evaluate( array $settings, array $facts, int $now ): array|\WP_Error {
		if ( false === ( $settings['enabled'] ?? false ) ) {
			return array( 'locked' => false );
		}
		if ( true !== $settings['enabled'] ) {
			return new \WP_Error( 'pcov_invalid_lock', __( 'The edit lock configuration is invalid.', 'portalcove' ), array( 'status' => 422 ) );
		}
		if ( true === ( $facts['administrator_unlocked'] ?? false ) ) {
			return array( 'locked' => false );
		}
		$locked = false;
		foreach ( array(
			'users' => 'user_id',
			'posts' => 'post_id',
		) as $key => $fact_key ) {
			$ids = $settings[ $key ] ?? array();
			if ( ! is_array( $ids ) || array_filter( $ids, static fn( $id ) => ! is_int( $id ) || 1 > $id ) ) {
				return new \WP_Error( 'pcov_invalid_lock', __( 'The edit lock configuration is invalid.', 'portalcove' ), array( 'status' => 422 ) );
			}
			$locked = $locked || in_array( $facts[ $fact_key ] ?? null, $ids, true );
		}
		$hours = $settings['after_hours'] ?? 0;
		if ( ! is_int( $hours ) || 0 > $hours || 876000 < $hours ) {
			return new \WP_Error( 'pcov_invalid_lock', __( 'The edit lock duration is invalid.', 'portalcove' ), array( 'status' => 422 ) );
		}
		if ( 0 < $hours ) {
			if ( ! isset( $facts['created_at'] ) || ! is_int( $facts['created_at'] ) ) {
				return new \WP_Error( 'pcov_lock_unavailable', __( 'The edit window could not be checked.', 'portalcove' ), array( 'status' => 503 ) );
			}
			$locked = $locked || $now >= $facts['created_at'] + $hours * HOUR_IN_SECONDS;
		}
		if ( $locked ) {
			return new \WP_Error( 'pcov_edit_locked', __( 'Editing is locked for this content. An administrator can release the lock.', 'portalcove' ), array( 'status' => 403 ) );
		}
		return array( 'locked' => false );
	}
}
