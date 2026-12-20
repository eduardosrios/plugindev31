<?php
/**
 * Optional local editorial uniqueness and phrase checks.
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
 * Checks only explicitly selected editorial rules before persistence.
 *
 * @since 0.1.0
 */
final class Pcov_ContentEditorialChecks {
	/**
	 * Checks title/content uniqueness and configured prohibited phrases.
	 *
	 * @since 0.1.0
	 * @param array $settings Trusted unique_title/unique_content/forbidden_phrases settings.
	 * @param array $post_data Effective native title/content/type values.
	 * @param int   $exclude_id Existing edited object ID, or zero for creation.
	 * @return true|\WP_Error True when allowed, otherwise a non-disclosing error.
	 */
	public function pcov_check( array $settings, array $post_data, int $exclude_id ): true|\WP_Error {
		$phrases = $settings['forbidden_phrases'] ?? array();
		if ( ! is_array( $phrases ) || 100 < count( $phrases ) ) {
			return new \WP_Error( 'pcov_editorial_configuration', __( 'The editorial rules are invalid.', 'portalcove' ), array( 'status' => 422 ) );
		}
		$haystack = wp_strip_all_tags( ( $post_data['post_title'] ?? '' ) . "\n" . ( $post_data['post_content'] ?? '' ) );
		foreach ( $phrases as $phrase ) {
			if ( ! is_string( $phrase ) || 0 === strlen( $phrase ) || 200 < strlen( $phrase ) ) {
				return new \WP_Error( 'pcov_editorial_configuration', __( 'The editorial rules are invalid.', 'portalcove' ), array( 'status' => 422 ) );
			}
			if ( false !== mb_stripos( $haystack, $phrase, 0, 'UTF-8' ) ) {
				return new \WP_Error( 'pcov_editorial_phrase', __( 'Please revise the content to meet the configured editorial rules.', 'portalcove' ), array( 'status' => 422 ) );
			}
		}
		foreach ( array(
			'unique_title'   => 'post_title',
			'unique_content' => 'post_content',
		) as $setting => $column ) {
			if ( true !== ( $settings[ $setting ] ?? false ) ) {
				continue;
			}
			$value = $post_data[ $column ] ?? '';
			if ( '' === $value ) {
				continue;
			}
			global $wpdb;
			$query_key    = wp_generate_uuid4();
			$match_filter = static function ( string $where, \WP_Query $query ) use ( $column, $value, $query_key, $wpdb ): string {
				if ( $query_key !== $query->get( 'pcov_editorial_match' ) ) {
					return $where;
				}
				if ( 'post_title' === $column ) {
					return $where . $wpdb->prepare( " AND {$wpdb->posts}.post_title = %s", $value );
				}
				return $where . $wpdb->prepare( " AND {$wpdb->posts}.post_content = %s", $value );
			};
			add_filter( 'posts_where', $match_filter, 10, 2 );
			try {
				$matches = get_posts(
					array(
						'post_type'            => $post_data['post_type'],
						'post_status'          => array_keys( get_post_stati() ),
						'posts_per_page'       => 1,
						'fields'               => 'ids',
						'post__not_in'         => 0 < $exclude_id ? array( $exclude_id ) : array(),
						'pcov_editorial_match' => $query_key,
						'suppress_filters'     => false,
					)
				);
			} finally {
				remove_filter( 'posts_where', $match_filter, 10 );
			}
			if ( $matches ) {
				return new \WP_Error( 'pcov_editorial_duplicate', __( 'A contribution with this title or content already exists.', 'portalcove' ), array( 'status' => 422 ) );
			}
		}
		return true;
	}
}
