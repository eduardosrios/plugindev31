<?php
/**
 * Exact trusted field-to-native-content binding.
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
 * Converts validated field presence to a bounded native write plan.
 *
 * @since 0.1.0
 */
final class Pcov_ContentBindings {
	/**
	 * Builds native, meta, taxonomy and asset changes from the saved schema.
	 *
	 * @since 0.1.0
	 * @param array $form Reloaded trusted form.
	 * @param array $patch Server-validated field patch.
	 * @param array $allowed_fields Current policy's allowed field IDs.
	 * @return array|\WP_Error Write plan without effects or public serialization.
	 */
	public function pcov_plan( array $form, array $patch, array $allowed_fields ): array|\WP_Error {
		$fields = array();
		foreach ( $form['schema']['fields'] ?? array() as $field ) {
			$fields[ $field['id'] ] = $field;
		}
		$plan = array(
			'native'     => array(),
			'meta'       => array(),
			'bindings'   => array(),
			'taxonomy'   => array(),
			'assets'     => array(),
			'rich'       => array(),
			'rich_roots' => array(),
			'field_ids'  => array(),
			'secrets'    => array(),
		);
		foreach ( $patch['present_fields'] ?? array() as $id ) {
			if ( ! is_string( $id ) || ! isset( $fields[ $id ] ) || ! in_array( $id, $allowed_fields, true ) ) {
				return new \WP_Error( 'pcov_field_denied', __( 'A field is not available for this operation.', 'portalcove' ), array( 'status' => 403 ) );
			}
			$field = $fields[ $id ];
			$clear = in_array( $id, $patch['clear_fields'] ?? array(), true );
			if ( ! $clear && ! array_key_exists( $id, $patch['values'] ?? array() ) ) {
				continue;
			}
			$value = $clear ? null : $patch['values'][ $id ];
			$kind  = $field['binding']['kind'];
			$key   = $field['binding']['key'];
			if ( 'none' === $kind ) {
				continue;
			}
			if ( ! $clear && in_array( $kind, array( 'post_core', 'post_meta' ), true ) ) {
				$rich = $this->pcov_rich_fields( $field, $value, $allowed_fields, $id );
				if ( is_wp_error( $rich ) ) {
					return $rich;
				} if ( $rich ) {
					$plan['rich']              = array_merge( $plan['rich'], $rich );
					$plan['rich_roots'][ $id ] = array(
						'kind'  => $kind,
						'key'   => $key,
						'value' => $value,
					); }
			}
			$plan['field_ids'][] = $id;
			if ( 'post_core' === $kind ) {
				if ( ! in_array( $key, array( 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_password', 'post_status', 'post_date', 'post_author', 'comment_status', 'ping_status', 'menu_order', 'post_parent', '_thumbnail_id' ), true ) ) {
					return new \WP_Error( 'pcov_binding_denied', __( 'This content field requires its supported adapter.', 'portalcove' ), array( 'status' => 422 ) );
				}
				if ( 'post_password' === $key ) {
					$plan['secrets'][] = $id;
					if ( ! $clear && '' === $value ) {
						continue;
					}
				}
				if ( '_thumbnail_id' === $key ) {
					$featured_ref = is_array( $value ) && isset( $value[0]['asset_ref'] ) ? $value[0]['asset_ref'] : $value;
					if ( ! $clear && is_array( $value ) && array_is_list( $value ) && 1 !== count( $value ) ) {
						return new \WP_Error( 'pcov_featured_invalid', __( 'Choose one featured image.', 'portalcove' ), array( 'status' => 422 ) );
					}
					$plan['assets'][ $id ] = array(
						'value'    => $featured_ref,
						'clear'    => $clear,
						'featured' => true,
					);
				} else {
					$plan['native'][ $key ] = $clear ? ( in_array( $key, array( 'menu_order', 'post_parent' ), true ) ? 0 : '' ) : $value;
				}
			} elseif ( 'post_meta' === $kind ) {
				if ( '' === $key || is_protected_meta( $key, 'post' ) || 'password' === $field['type'] || in_array( $field['type'], array( 'math_captcha', 'captcha' ), true ) ) {
					return new \WP_Error( 'pcov_meta_denied', __( 'This protected field requires its supported adapter.', 'portalcove' ), array( 'status' => 403 ) );
				}
				$plan['meta'][ $key ] = array(
					'value' => $value,
					'clear' => $clear,
				);
				if ( in_array( $field['type'], array( 'media', 'file', 'image', 'audio', 'video', 'signature' ), true ) ) {
					$plan['assets'][ $id ] = array(
						'value'    => $value,
						'clear'    => $clear,
						'featured' => false,
					);
					$options               = $field['options'][ $field['type'] ] ?? array();
					if ( 'none' !== ( $options['featured'] ?? 'none' ) ) {
						$selected = null;
						foreach ( is_array( $value ) ? $value : array() as $item ) {
							if ( true === ( $item['featured'] ?? false ) ) {
								if ( null !== $selected ) {
									return new \WP_Error( 'pcov_featured_invalid', __( 'Choose one featured image.', 'portalcove' ), array( 'status' => 422 ) );
								}
								$selected = $item['asset_ref'];
							}
						}
						if ( null === $selected && isset( $options['fallback_attachment_id'] ) ) {
							$selected = array(
								'kind'     => 'attachment',
								'id'       => $options['fallback_attachment_id'],
								'revision' => null,
							);
						}
						$plan['assets'][ $id . ':featured' ] = array(
							'value'    => $selected,
							'clear'    => null === $selected,
							'featured' => true,
						);
					}
				}
			} elseif ( 'taxonomy' === $kind ) {
				$ids = $clear ? array() : ( is_array( $value ) ? $value : array( $value ) );
				if ( ! taxonomy_exists( $key ) || ! is_object_in_taxonomy( $form['target']['type'], $key ) || array_filter( $ids, static fn( $term_id ) => ! is_int( $term_id ) || 1 > $term_id ) ) {
					return new \WP_Error( 'pcov_taxonomy_denied', __( 'Choose valid terms for this content type.', 'portalcove' ), array( 'status' => 422 ) );
				}
				$plan['taxonomy'][ $id ] = array(
					'taxonomy' => $key,
					'term_ids' => array_values( array_unique( $ids ) ),
				);
			} elseif ( 'adapter' === $kind && in_array( $field['binding']['adapter'] ?? null, array( 'pcov_acf', 'pcov_events', 'pcov_yoast' ), true ) ) {
				$plan['bindings'][ $id ] = array(
					'field' => $field,
					'value' => $value,
					'clear' => $clear,
				);
			} else {
				return new \WP_Error( 'pcov_adapter_required', __( 'This field requires its supported content adapter.', 'portalcove' ), array( 'status' => 503 ) );
			}
		}
		return $plan;
	}

	/**
	 * Collects only configured rich marker locations in actual persisted root bindings.
	 *
	 * @since 0.1.0
	 * @param array  $field Current trusted root or row-child field.
	 * @param mixed  $value Validated typed field value.
	 * @param array  $allowed Current policy allowed field IDs.
	 * @param string $root_id Actual configured persisted root field.
	 * @param array  $path Exact typed row path within that root value.
	 * @return array|\WP_Error Bounded marker-bearing rich paths or a field refusal.
	 */
	private function pcov_rich_fields( array $field, mixed $value, array $allowed, string $root_id, array $path = array() ): array|\WP_Error {
		if ( count( $path ) > 12 ) {
			return new \WP_Error( 'pcov_rich_path', __( 'The rich media field is invalid.', 'portalcove' ), array( 'status' => 422 ) ); }
		if ( in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) ) {
			if ( ! is_string( $value ) ) {
				return new \WP_Error( 'pcov_rich_value', __( 'The rich media field is invalid.', 'portalcove' ), array( 'status' => 422 ) ); }
			if ( ! str_contains( $value, 'pcov-private-media' ) && ! str_contains( $value, 'data-pcov-asset-' ) && ! str_contains( $value, 'data-pcov-media-' ) ) {
				return array(); }
			if ( ! in_array( $field['id'], $allowed, true ) ) {
				return new \WP_Error( 'pcov_rich_denied', __( 'An inserted file is not available for this field.', 'portalcove' ), array( 'status' => 403 ) ); }
			return array(
				$root_id . '/' . implode( '/', $path ) => array(
					'root_id'        => $root_id,
					'field_id'       => $field['id'],
					'path'           => $path,
					'html'           => $value,
					'read_only'      => ( $field['read_only'] ?? false ) || ( $field['hidden'] ?? false ),
					'media_controls' => true === ( $field['options'][ $field['type'] ]['media_controls'] ?? false ),
				),
			);
		}
		if ( ! in_array( $field['type'], array( 'repeat', 'table' ), true ) ) {
			return array(); }
		if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 100 ) {
			return new \WP_Error( 'pcov_rich_rows', __( 'The rich media rows are invalid.', 'portalcove' ), array( 'status' => 422 ) ); }
		$result   = array();
		$children = $field['options'][ $field['type'] ][ 'repeat' === $field['type'] ? 'children' : 'columns' ];
		foreach ( $value as $index => $row ) {
			if ( ! is_array( $row['values'] ?? null ) ) {
				return new \WP_Error( 'pcov_rich_rows', __( 'The rich media rows are invalid.', 'portalcove' ), array( 'status' => 422 ) );
			} foreach ( $children as $child ) {
				if ( ! array_key_exists( $child['id'], $row['values'] ) ) {
					continue;
				} $entries = $this->pcov_rich_fields( $child, $row['values'][ $child['id'] ], $allowed, $root_id, array_merge( $path, array( $index, 'values', $child['id'] ) ) );
				if ( is_wp_error( $entries ) ) {
					return $entries;
				} $result = array_merge( $result, $entries ); }
		}
		return $result;
	}

	/**
	 * Reads allowed configured values while excluding secret inputs.
	 *
	 * @since 0.1.0
	 * @param \WP_Post $post Current persisted post.
	 * @param array    $form Trusted form schema.
	 * @param array    $allowed_fields Current policy's allowed field IDs.
	 * @return array|\WP_Error Allowed field values, never an existing password.
	 */
	public function pcov_read( \WP_Post $post, array $form, array $allowed_fields ): array|\WP_Error {
		$values = array();
		foreach ( $form['schema']['fields'] ?? array() as $field ) {
			$id   = $field['id'];
			$key  = $field['binding']['key'];
			$kind = $field['binding']['kind'];
			if ( ! in_array( $id, $allowed_fields, true ) || 'password' === $field['type'] || 'post_password' === $key || in_array( $field['type'], array( 'math_captcha', 'captcha' ), true ) ) {
				continue;
			}
			if ( 'post_core' === $kind && in_array( $key, array( 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_status', 'post_date', 'post_author', 'comment_status', 'ping_status', 'menu_order', 'post_parent' ), true ) ) {
				$values[ $id ] = $post->{$key};
			} elseif ( 'post_meta' === $kind && ! is_protected_meta( $key, 'post' ) ) {
				$values[ $id ] = get_post_meta( $post->ID, $key, true );
			} elseif ( 'taxonomy' === $kind ) {
				$ids = wp_get_object_terms( $post->ID, $key, array( 'fields' => 'ids' ) );
				if ( is_wp_error( $ids ) ) {
					return $ids;
				}
				$allocations   = get_post_meta( $post->ID, '_pcov_term_assignments', true );
				$stored        = $allocations[ $form['form_id'] ][ $id ]['term_ids'] ?? $ids;
				$values[ $id ] = array_values( array_intersect( $ids, $stored ) );
			}
		}
		return $values;
	}

	/**
	 * Combines touched allocations without dropping untouched or external terms.
	 *
	 * @since 0.1.0
	 * @param int   $post_id Saved post ID.
	 * @param array $form Trusted form and field scopes.
	 * @param array $changes Validated per-field taxonomy assignments.
	 * @return true|\WP_Error True after native assignment and allocation persistence.
	 */
	public function pcov_terms( int $post_id, array $form, array $changes ): true|\WP_Error {
		if ( ! $changes ) {
			return true;
		}
		$stored = get_post_meta( $post_id, '_pcov_term_assignments', true );
		$stored = is_array( $stored ) ? $stored : array();
		$old    = $stored;
		foreach ( $form['schema']['fields'] ?? array() as $field ) {
			if ( 'taxonomy' !== $field['binding']['kind'] || isset( $old[ $form['form_id'] ][ $field['id'] ] ) ) {
				continue;
			}
			$taxonomy = $field['binding']['key'];
			$current  = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$options                                 = $field['options'][ $field['type'] ] ?? array();
			$source                                  = $options['source'] ?? array();
			$eligible                                = $source['allow_ids'] ?? $current;
			$eligible                                = array_diff( $eligible, $source['exclude_ids'] ?? array() );
			$old[ $form['form_id'] ][ $field['id'] ] = array(
				'taxonomy' => $taxonomy,
				'term_ids' => array_values( array_intersect( $current, $eligible ) ),
			);
		}
		$stored = $old;
		foreach ( $changes as $field_id => $assignment ) {
			$stored[ $form['form_id'] ][ $field_id ] = $assignment;
		}
		foreach ( array_unique( array_column( $changes, 'taxonomy' ) ) as $taxonomy ) {
			$current = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$old_owned = array();
			$new_owned = array();
			foreach ( $old as $allocations ) {
				foreach ( $allocations as $allocation ) {
					if ( $taxonomy === $allocation['taxonomy'] ) {
						$old_owned = array_merge( $old_owned, $allocation['term_ids'] );
					}
				}
			}
			foreach ( $stored as $allocations ) {
				foreach ( $allocations as $allocation ) {
					if ( $taxonomy === $allocation['taxonomy'] ) {
						$new_owned = array_merge( $new_owned, $allocation['term_ids'] );
					}
				}
			}
			$ids    = array_values( array_unique( array_merge( array_diff( $current, $old_owned ), $new_owned ) ) );
			$result = wp_set_object_terms( $post_id, $ids, $taxonomy, false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		update_post_meta( $post_id, '_pcov_term_assignments', $stored );
		if ( get_post_meta( $post_id, '_pcov_term_assignments', true ) !== $stored ) {
			return new \WP_Error( 'pcov_taxonomy_persistence', __( 'The term assignments could not be saved.', 'portalcove' ), array( 'status' => 503 ) );
		}
		return true;
	}
}
