<?php
/**
 * Authenticated finite previews of persisted native content.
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
 * Returns a safe preview document without generating a reusable public link.
 *
 * @since 0.1.0
 */
final class Pcov_ContentPreview {
	/**
	 * Builds sanitized preview HTML for the current authenticated context.
	 *
	 * @since 0.1.0
	 * @param array    $actor Server-resolved permitted actor.
	 * @param \WP_Post $post Current authorized persisted post.
	 * @return array|\WP_Error Finite private preview DTO or session refusal.
	 */
	public function pcov_build( array $actor, \WP_Post $post ): array|\WP_Error {
		if ( 'user' === ( $actor['kind'] ?? null ) && ( get_current_user_id() !== ( $actor['user_id'] ?? null ) || '' === wp_get_session_token() ) ) {
			return new \WP_Error( 'pcov_preview_session', __( 'Sign in again to preview this content.', 'portalcove' ), array( 'status' => 401 ) );
		}
		if ( ! in_array( $actor['kind'] ?? null, array( 'user', 'guest' ), true ) ) {
			return new \WP_Error( 'pcov_preview_denied', __( 'This preview is not available.', 'portalcove' ), array( 'status' => 403 ) );
		}
		return array(
			'post_id'                 => $post->ID,
			'title'                   => $post->post_title,
			'html'                    => wpautop( wp_kses_post( $post->post_content ) ),
			'expires_at'              => time() + 5 * MINUTE_IN_SECONDS,
			'cache_control'           => 'private, no-store',
			'revalidate_each_request' => true,
		);
	}
}
