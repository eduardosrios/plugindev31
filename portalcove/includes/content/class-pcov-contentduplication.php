<?php
/**
 * Safe configured-field duplication into a new native draft.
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
 * Selects only duplicable configured values and leaves the source untouched.
 *
 * @since 0.1.0
 */
final class Pcov_ContentDuplication {
	/**
	 * Reads explicitly duplicable field values without secrets or workflow state.
	 *
	 * @since 0.1.0
	 * @param \WP_Post $post Authorized source post.
	 * @param array    $form Trusted destination-compatible form.
	 * @param array    $allowed_fields Current duplicate policy field scope.
	 * @return array|\WP_Error Values to revalidate under create policy.
	 */
	public function pcov_values( \WP_Post $post, array $form, array $allowed_fields ): array|\WP_Error {
		$values = ( new Pcov_ContentBindings() )->pcov_read( $post, $form, $allowed_fields );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		foreach ( $form['schema']['fields'] ?? array() as $field ) {
			if ( in_array( $field['binding']['key'], array( 'post_password', 'post_author', 'post_status', 'post_date', 'post_name', 'post_parent' ), true ) || in_array( $field['type'], array( 'password', 'captcha', 'math_captcha', 'qr' ), true ) || true === $field['read_only'] || true === ( $field['hidden'] ?? false ) || 'hidden' === $field['type'] ) {
				unset( $values[ $field['id'] ] );
			} elseif ( isset( $values[ $field['id'] ] ) && in_array( $field['type'], array( 'repeat', 'table' ), true ) && is_array( $values[ $field['id'] ] ) ) {
				$values[ $field['id'] ] = $this->pcov_rows( $field, $values[ $field['id'] ] );
			}
		}
		return $values;
	}
	/**
	 * Removes source row identity while retaining configured row order and values.
	 *
	 * @since 0.1.0
	 * @param array $field Current trusted repeat or table field.
	 * @param array $rows Source structured values.
	 * @return array Rows requesting fresh server identities under create validation.
	 */
	private function pcov_rows( array $field, array $rows ): array {
		$children = $field['options'][ $field['type'] ][ 'repeat' === $field['type'] ? 'children' : 'columns' ] ?? array();
		foreach ( $rows as &$row ) {
			if ( ! is_array( $row ) || ! is_array( $row['values'] ?? null ) ) {
				continue;
			}
			$row['row_id'] = null;
			$values        = array();
			foreach ( $children as $child ) {
				$id = $child['id'];
				if ( ! array_key_exists( $id, $row['values'] ) || true === ( $child['read_only'] ?? false ) || true === ( $child['hidden'] ?? false ) || in_array( $child['type'], array( 'hidden', 'password', 'captcha', 'math_captcha', 'qr' ), true ) ) {
					continue;
				}
				$values[ $id ] = in_array( $child['type'], array( 'repeat', 'table' ), true ) && is_array( $row['values'][ $id ] ) ? $this->pcov_rows( $child, $row['values'][ $id ] ) : $row['values'][ $id ];
			}
			$row['values'] = $values;
			unset( $row['clear_fields'] );
		}
		unset( $row );
		return $rows;
	}
}
