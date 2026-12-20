<?php
/**
 * Compiles saved field schemas without executing workflow effects.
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
 * Compiles saved field schemas without executing workflow effects.
 *
 * @since 0.1.0
 */
final class Pcov_FormSchema {

	/**
	 * Compiles the trusted form into bounded field and dependency maps.
	 *
	 * @since 0.1.0
	 * @param array $schema Saved form schema.
	 * @return array|\WP_Error Compiled maps or a configuration error.
	 */
	public function pcov_compile( array $schema ): array|\WP_Error {
		$encoded = wp_json_encode( $schema );
		if ( false === $encoded ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( array_diff( array_keys( $schema ), array( 'fields', 'steps', 'ui' ) ) || ! isset( $schema['fields'], $schema['steps'], $schema['ui'] ) || ! is_array( $schema['fields'] ) || ! array_is_list( $schema['fields'] ) || ! is_array( $schema['steps'] ) || ! array_is_list( $schema['steps'] ) || ! is_array( $schema['ui'] ) || 500 < count( $schema['fields'] ) || 1 > count( $schema['steps'] ) || 32 < count( $schema['steps'] ) || 2097152 < strlen( $encoded ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( ! $this->pcov_ui( $schema['ui'] ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$map      = array();
		$parents  = array();
		$bindings = array();
		$roots    = array();
		foreach ( $schema['fields'] as $field ) {
			$result = $this->pcov_field( $field, null, $map, $parents, $bindings );
			if ( is_wp_error( $result ) ) {
				return $result;
			} $roots[] = $field['id']; }
		$ancestors = array();
		$seen      = array();
		$node_ids  = array_fill_keys( array_keys( $map ), true );
		foreach ( $map as $field ) {
			$dom_id = $field['layout']['element_id'];
			if ( null !== $dom_id ) {
				if ( isset( $node_ids[ $dom_id ] ) ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} $node_ids[ $dom_id ] = true; }
		}
		$budget = 0;
		foreach ( $schema['steps'] as $step ) {
			if ( ! is_array( $step ) || array_diff( array( 'id', 'label', 'condition', 'children' ), array_keys( $step ) ) || array_diff( array_keys( $step ), array( 'id', 'label', 'condition', 'children', 'next_label', 'previous_label' ) ) || ! isset( $step['id'], $step['label'], $step['children'] ) || ! is_string( $step['id'] ) || ! is_string( $step['label'] ) || ! is_array( $step['children'] ) || isset( $node_ids[ $step['id'] ] ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
			$node_ids[ $step['id'] ] = true;
			$result                  = $this->pcov_nodes( $step['children'], array( $step['condition'] ?? null ), $map, $parents, $ancestors, $seen, $node_ids, 0 );
			if ( is_wp_error( $result ) ) {
				return $result; }
		}
		if ( array_diff( $roots, array_keys( $seen ) ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$budget = 0;
		foreach ( $map as $field ) {
			$budget += $this->pcov_rule_count( $field['condition'] ); }
		foreach ( $schema['steps'] as $step ) {
			$budget += $this->pcov_rule_count( $step['condition'] );
			$budget += $this->pcov_layout_rule_count( $step['children'] ); }
		if ( $budget > 128 ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$dependencies = array();
		foreach ( $map as $id => $field ) {
			$dependencies[ $id ] = array();
			foreach ( array_merge( $ancestors[ $id ] ?? array(), array( $field['condition'] ?? null ) ) as $condition ) {
				$local_budget = 0;
				$result       = $this->pcov_condition( $condition, $map, $parents, $id, $local_budget, 0 );
				if ( is_wp_error( $result ) ) {
					return $result; }
				foreach ( $result as $ref ) {
					if ( ( $parents[ $id ] ?? null ) === ( $parents[ $ref ] ?? null ) ) {
								$dependencies[ $id ][] = $ref;
					} elseif ( null !== $parents[ $id ] && null === $parents[ $ref ] ) {
						$dependencies[ $parents[ $id ] ][] = $ref; }
				}
			}
		}
		$order    = array();
		$visiting = array();
		foreach ( array_keys( $map ) as $id ) {
			if ( ! $this->pcov_visit( $id, $dependencies, $visiting, $order ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
		}
		foreach ( $schema['fields'] as $index => $field ) {
			$schema['fields'][ $index ] = $this->pcov_clean_field( $field ); }
		foreach ( $schema['steps'] as $index => $step ) {
			$schema['steps'][ $index ]['children'] = $this->pcov_clean_nodes( $step['children'] ); }
		foreach ( $map as $id => $field ) {
			$map[ $id ] = $this->pcov_clean_field( $field ); }
		return array(
			'fields'    => $map,
			'parents'   => $parents,
			'roots'     => $roots,
			'order'     => $order,
			'ancestors' => $ancestors,
			'schema'    => $schema,
		);
	}

	/**
	 * Validates the selected presentation extensions without widening field shapes.
	 *
	 * @since 0.1.0
	 * @param array $ui Saved form presentation options.
	 * @return bool Whether base and selected success controls are valid.
	 */
	private function pcov_ui( array $ui ): bool {
		$base     = $ui;
		$extended = array( 'create_submit_label', 'update_submit_label', 'success_message', 'success_action', 'success_redirect_page_id' );
		foreach ( $extended as $key ) {
			unset( $base[ $key ] ); }
		if ( ! Pcov_FieldShapes::pcov_ui( $base ) ) {
			return false; }
		foreach ( array( 'create_submit_label', 'update_submit_label', 'success_message' ) as $key ) {
			if ( array_key_exists( $key, $ui ) && ( ! is_string( $ui[ $key ] ) || 1 !== preg_match( '//u', $ui[ $key ] ) || mb_strlen( $ui[ $key ], 'UTF-8' ) > ( 'success_message' === $key ? 4096 : 80 ) ) ) {
				return false; }
		}
		if ( array_key_exists( 'success_action', $ui ) && ! in_array( $ui['success_action'], array( 'retain', 'reset', 'hide', 'redirect' ), true ) ) {
			return false; }
		if ( array_key_exists( 'success_redirect_page_id', $ui ) && ( ! is_int( $ui['success_redirect_page_id'] ) || $ui['success_redirect_page_id'] < 0 || $ui['success_redirect_page_id'] > 9007199254740991 ) ) {
			return false; }
		if ( 'redirect' === ( $ui['success_action'] ?? 'retain' ) ) {
			$page = ( $ui['success_redirect_page_id'] ?? 0 ) > 0 ? get_post( $ui['success_redirect_page_id'] ) : null;
			if ( ! $page instanceof \WP_Post || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
				return false; }
		}
		return true;
	}

	/**
	 * Validates one field and its declared structured children.
	 *
	 * @since 0.1.0
	 * @param mixed       $field Saved field definition.
	 * @param string|null $parent_id Parent repeat/table ID, or null.
	 * @param array       $map Field map modified in place.
	 * @param array       $parents Parent map modified in place.
	 * @param array       $bindings Scalar binding identities modified in place.
	 * @return bool|\WP_Error True or configuration failure.
	 */
	private function pcov_field( mixed $field, ?string $parent_id, array &$map, array &$parents, array &$bindings ): bool|\WP_Error {
		$required = array( 'id', 'type', 'label', 'key', 'binding', 'required', 'read_only', 'hidden', 'default', 'visibility', 'condition', 'layout', 'options', 'placement', 'output' );
		if ( ! is_array( $field ) || array_diff( $required, array_keys( $field ) ) || array_diff( array_keys( $field ), array_merge( $required, array( 'help' ) ) ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( ! Pcov_FieldShapes::pcov_field( $field ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$id   = $field['id'];
		$type = $field['type'];
		if ( null !== $parent_id && in_array( $type, array( 'password', 'captcha', 'math_captcha', 'pricing_total' ), true ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$catalog = Pcov_FieldTypes::pcov_catalog();
		if ( ! is_string( $id ) || 1 !== preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $id ) || isset( $map[ $id ] ) || ! is_string( $type ) || ! isset( $catalog[ $type ] ) || ! is_string( $field['label'] ) || 255 < mb_strlen( $field['label'], 'UTF-8' ) || ! is_string( $field['key'] ) || 1 !== preg_match( '/\A[A-Za-z_][A-Za-z0-9_-]{0,63}\z/D', $field['key'] ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		foreach ( array( 'required', 'read_only', 'hidden' ) as $flag ) {
			if ( ! is_bool( $field[ $flag ] ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
		}
		foreach ( array( 'binding', 'default', 'visibility', 'layout', 'options', 'placement', 'output' ) as $key ) {
			if ( ! is_array( $field[ $key ] ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
		}
		$binding = $field['binding'];
		if ( ! isset( $binding['kind'], $binding['key'] ) || ! is_string( $binding['key'] ) || ! in_array( $binding['kind'], array( 'post_core', 'user_core', 'term_core', 'post_meta', 'user_meta', 'term_meta', 'taxonomy', 'adapter', 'none' ), true ) || ( null !== $parent_id && 'none' !== $binding['kind'] ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( in_array( $binding['kind'], array( 'post_meta', 'user_meta', 'term_meta' ), true ) && ( str_starts_with( $binding['key'], '_' ) || 1 === preg_match( '/(?:^|_)(?:capabilities|user_level|session_tokens|activation_key|reset_key)\z/D', $binding['key'] ) ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$core_keys = array(
			'post_core' => array( 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_status', 'post_password', 'comment_status', 'ping_status', 'menu_order', 'post_date', 'post_author', 'post_parent', '_thumbnail_id' ),
			'user_core' => array( 'user_login', 'user_email', 'user_url', 'display_name', 'first_name', 'last_name', 'nickname', 'description', 'user_pass' ),
			'term_core' => array( 'name', 'slug', 'description', 'parent' ),
		);
		if ( isset( $core_keys[ $binding['kind'] ] ) && ! in_array( $binding['key'], $core_keys[ $binding['kind'] ], true ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( in_array( $binding['key'], array( 'post_password', 'user_pass' ), true ) && ( ! in_array( $binding['kind'], array( 'post_core', 'user_core' ), true ) || 'password' !== $type ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( 'adapter' === $binding['kind'] && ( ! is_string( $binding['adapter'] ?? null ) || 1 !== preg_match( '/\Apcov_[a-z][a-z0-9_]{0,58}\z/D', $binding['adapter'] ) ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( 'none' !== $binding['kind'] && '' === $binding['key'] ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( 'literal' === $field['default']['source'] && ! array_key_exists( 'value', $field['default'] ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }

		$identity = $binding['kind'] . ':' . ( 'adapter' === $binding['kind'] ? $binding['adapter'] . ':' : '' ) . $binding['key'];
		if ( ! in_array( $binding['kind'], array( 'none', 'taxonomy' ), true ) && isset( $bindings[ $identity ] ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( 'none' !== $binding['kind'] ) {
			$bindings[ $identity ] = $id; }
		$allowed = Pcov_FieldTypes::pcov_options();
		if ( ! array_key_exists( $type, $field['options'] ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		foreach ( $field['options'] as $option_type => $options ) {
			if ( ! isset( $allowed[ $option_type ] ) || ! is_array( $options ) || array_diff( array_keys( $options ), $allowed[ $option_type ] ) || ! Pcov_FieldShapes::pcov_options( $option_type, $options ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
		}
		$options = $field['options'][ $type ];
		if ( ! Pcov_FormConstraints::pcov_field( $field ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		foreach ( array( 'min_length', 'max_length', 'min_items', 'max_items', 'exact_items', 'min_rows', 'max_rows', 'max_bytes', 'min_width', 'min_height', 'max_width', 'max_height' ) as $key ) {
			if ( isset( $options[ $key ] ) && ( ! is_int( $options[ $key ] ) || $options[ $key ] < 0 ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
		}
		foreach ( array( array( 'min_length', 'max_length' ), array( 'min_items', 'max_items' ), array( 'min_rows', 'max_rows' ) ) as $pair ) {
			if ( isset( $options[ $pair[0] ], $options[ $pair[1] ] ) && $options[ $pair[0] ] > $options[ $pair[1] ] ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
		}
		if ( ! in_array( $field['default']['source'] ?? null, array( 'none', 'literal', 'context' ), true ) || ( Pcov_FieldTypes::pcov_secret( $field ) && ( 'none' !== $field['default']['source'] || true === ( $field['output']['public'] ?? false ) ) ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( ! isset( $field['visibility']['contexts'] ) || ! is_array( $field['visibility']['contexts'] ) || ! in_array( $field['visibility']['authentication'] ?? null, array( 'any', 'guest', 'authenticated' ), true ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		foreach ( array( 'roles', 'plan_ids', 'user_ids' ) as $key ) {
			if ( ! isset( $field['visibility'][ $key ] ) || ! is_array( $field['visibility'][ $key ] ) || ! array_is_list( $field['visibility'][ $key ] ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
		}
		if ( ! in_array( $field['layout']['width'] ?? null, array( 100, 50, 33, 25 ), true ) || ! in_array( $field['placement']['post'] ?? null, array( 'above_content', 'below_content', 'sidebar' ), true ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$map[ $id ]     = $field;
		$parents[ $id ] = $parent_id;
		if ( 500 < count( $map ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( in_array( $type, array( 'repeat', 'table' ), true ) ) {
			$children = $options[ 'repeat' === $type ? 'children' : 'columns' ] ?? null;
			if ( null !== $parent_id || ! is_array( $children ) || ! array_is_list( $children ) || 1 > count( $children ) || 32 < count( $children ) || 100 < ( $options['max_rows'] ?? 100 ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
			foreach ( $children as $child ) {
				if ( 'table' === $type && ! in_array( $child['type'] ?? null, array( 'text', 'textarea', 'number', 'range', 'rating', 'date', 'time', 'select', 'radio', 'multiselect', 'checkbox', 'checkbox_group', 'color', 'email', 'url', 'phone', 'country' ), true ) ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} $result = $this->pcov_field( $child, $id, $map, $parents, $bindings );
				if ( is_wp_error( $result ) ) {
					return $result; }
			}
		}
		return true;
	}

	/**
	 * Checks layout references and collects inherited applicability.
	 *
	 * @since 0.1.0
	 * @param array $nodes Saved layout nodes.
	 * @param array $conditions Ancestor conditions.
	 * @param array $map Trusted fields.
	 * @param array $parents Structured field parents.
	 * @param array $ancestors Inherited conditions modified in place.
	 * @param array $seen Field occurrence map modified in place.
	 * @param array $ids Layout ID map modified in place.
	 * @param int   $depth Current layout depth.
	 * @return bool|\WP_Error True or configuration failure.
	 */
	private function pcov_nodes( array $nodes, array $conditions, array $map, array $parents, array &$ancestors, array &$seen, array &$ids, int $depth ): bool|\WP_Error {
		if ( 4 < $depth || ! array_is_list( $nodes ) || 500 < count( $nodes ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || ! isset( $node['kind'] ) || ! Pcov_FieldShapes::pcov_node( $node ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
			if ( 'field' === $node['kind'] ) {
				$id = $node['field_id'] ?? null;
				if ( ! is_string( $id ) || ! isset( $map[ $id ] ) || null !== $parents[ $id ] || isset( $seen[ $id ] ) ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} $seen[ $id ]    = true;
				$ancestors[ $id ] = $conditions;
				continue; }
			$id = $node['id'] ?? null;
			if ( ! is_string( $id ) || isset( $ids[ $id ] ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' );
			} $ids[ $id ] = true;
			if ( 'section' === $node['kind'] ) {
				if ( ! is_array( $node['children'] ?? null ) ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} $result = $this->pcov_nodes( $node['children'], array_merge( $conditions, array( $node['condition'] ?? null ) ), $map, $parents, $ancestors, $seen, $ids, $depth + 1 );
				if ( is_wp_error( $result ) ) {
					return $result; }
			} elseif ( 'columns' === $node['kind'] ) {
				if ( ! is_array( $node['columns'] ?? null ) || 4 < count( $node['columns'] ) ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} $width = 0;
				foreach ( $node['columns'] as $column ) {
					if ( ! is_array( $column ) || ! in_array( $column['width'] ?? null, array( 100, 50, 33, 25 ), true ) || ! is_array( $column['children'] ?? null ) ) {
						return Pcov_FormErrors::pcov_field( 'configuration' );
					} $width += $column['width'];
					$result   = $this->pcov_nodes( $column['children'], $conditions, $map, $parents, $ancestors, $seen, $ids, $depth + 1 );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
				} if ( 100 < $width ) {
					return Pcov_FormErrors::pcov_field( 'configuration' ); }
			} elseif ( ! in_array( $node['kind'], array( 'label', 'html', 'shortcode', 'hook' ), true ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); } elseif ( in_array( $node['kind'], array( 'shortcode', 'hook' ), true ) && ( ! is_string( $node['registry_key'] ?? null ) || 1 !== preg_match( '/\Apcov_[a-z][a-z0-9_]{0,58}\z/D', $node['registry_key'] ) || ! is_array( $node['attributes'] ?? null ) ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
		}
		return true;
	}

	/**
	 * Validates typed conditional references and bounded junctions.
	 *
	 * @since 0.1.0
	 * @param mixed  $condition Saved condition or null.
	 * @param array  $map Trusted field map.
	 * @param array  $parents Structured parent map.
	 * @param string $subject Condition owner ID.
	 * @param int    $budget Rule budget modified in place.
	 * @param int    $depth Current condition depth.
	 * @return array|\WP_Error Referenced field IDs or configuration error.
	 */
	private function pcov_condition( mixed $condition, array $map, array $parents, string $subject, int &$budget, int $depth ): array|\WP_Error {
		if ( null === $condition ) {
			return array(); }
		++$budget;
		if ( 128 < $budget || 4 < $depth || ! is_array( $condition ) || ! Pcov_FieldShapes::pcov_condition( $condition ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( in_array( $condition['kind'] ?? null, array( 'all', 'any' ), true ) ) {
			if ( ! is_array( $condition['rules'] ?? null ) || 1 > count( $condition['rules'] ) || 32 < count( $condition['rules'] ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' );
			} $refs = array();
			foreach ( $condition['rules'] as $rule ) {
				$result = $this->pcov_condition( $rule, $map, $parents, $subject, $budget, $depth + 1 );
				if ( is_wp_error( $result ) ) {
					return $result;
				} $refs = array_merge( $refs, $result );
			} return array_values( array_unique( $refs ) ); }
		$ref   = $condition['ref']['field_id'] ?? null;
		$scope = $condition['ref']['scope'] ?? null;
		if ( 'rule' !== ( $condition['kind'] ?? null ) || ! is_string( $ref ) || ! isset( $map[ $ref ] ) || $ref === $subject || ! in_array( $scope, array( 'root', 'row' ), true ) || ( 'root' === $scope && null !== $parents[ $ref ] ) || ( 'row' === $scope && ( null === $parents[ $subject ] || $parents[ $ref ] !== $parents[ $subject ] ) ) || Pcov_FieldTypes::pcov_secret( $map[ $ref ] ) || ! in_array( $condition['operator'] ?? null, array( 'eq', 'ne', 'in', 'not_in', 'contains', 'not_contains', 'starts_with', 'ends_with', 'gt', 'gte', 'lt', 'lte', 'before', 'after', 'on_or_before', 'on_or_after', 'is_empty', 'is_not_empty', 'count_eq', 'count_gte', 'count_lte' ), true ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( ! in_array( $condition['operator'], array( 'is_empty', 'is_not_empty' ), true ) && ! array_key_exists( 'value', $condition ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		if ( ! Pcov_FormConstraints::pcov_rule( $map[ $ref ], $condition ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		return array( $ref );
	}

	/**
	 * Produces dependency order and rejects cycles.
	 *
	 * @since 0.1.0
	 * @param string $id Field ID.
	 * @param array  $dependencies Reference map.
	 * @param array  $visiting Active/completed markers modified in place.
	 * @param array  $order Ordered IDs modified in place.
	 * @return bool Whether dependency graph is acyclic.
	 */
	private function pcov_visit( string $id, array $dependencies, array &$visiting, array &$order ): bool {
		if ( isset( $visiting[ $id ] ) ) {
			return 2 === $visiting[ $id ]; }
		$visiting[ $id ] = 1;
		foreach ( $dependencies[ $id ] ?? array() as $ref ) {
			if ( ! $this->pcov_visit( $ref, $dependencies, $visiting, $order ) ) {
				return false; }
		}
		$visiting[ $id ] = 2;
		$order[]         = $id;
		return true;
	}
	/**
	 * Filters bounded owner-authored help and display wrappers while retaining field identity.
	 *
	 * @since 0.1.0
	 * @param array $field Structurally valid field.
	 * @return array Safe field configuration.
	 */
	private function pcov_clean_field( array $field ): array {
		if ( isset( $field['help'] ) ) {
			$field['help'] = wp_kses_post( $field['help'] ); }
		foreach ( array( 'before_html', 'after_html' ) as $key ) {
			if ( isset( $field['output'][ $key ] ) ) {
				$field['output'][ $key ] = wp_kses_post( $field['output'][ $key ] ); }
		}
		if ( 'terms' === $field['type'] && isset( $field['options']['terms']['text'] ) ) {
			$field['options']['terms']['text'] = wp_kses_post( $field['options']['terms']['text'] ); }
		if ( in_array( $field['type'], array( 'repeat', 'table' ), true ) ) {
			$key = 'repeat' === $field['type'] ? 'children' : 'columns';
			foreach ( $field['options'][ $field['type'] ][ $key ] as $index => $child ) {
				$field['options'][ $field['type'] ][ $key ][ $index ] = $this->pcov_clean_field( $child ); }
		}
		return $field;
	}

	/**
	 * Filters static layout HTML without executing registered hooks or shortcodes.
	 *
	 * @since 0.1.0
	 * @param array $nodes Structurally valid layout nodes.
	 * @return array Safe static layout nodes.
	 */
	private function pcov_clean_nodes( array $nodes ): array {
		foreach ( $nodes as $index => $node ) {
			if ( 'html' === $node['kind'] ) {
				$node['html'] = wp_kses_post( $node['html'] );
			} if ( 'section' === $node['kind'] ) {
				if ( isset( $node['description'] ) ) {
					$node['description'] = wp_kses_post( $node['description'] );
				} $node['children'] = $this->pcov_clean_nodes( $node['children'] );
			} if ( 'columns' === $node['kind'] ) {
				foreach ( $node['columns'] as $column => $value ) {
					$node['columns'][ $column ]['children'] = $this->pcov_clean_nodes( $value['children'] );
				}
			} $nodes[ $index ] = $node; }
		return $nodes;
	}
	/**
	 * Counts physical condition nodes against the shared form resource bound.
	 *
	 * @since 0.1.0
	 * @param mixed $condition Saved rule, junction or null.
	 * @param int   $depth Current rule depth. Default zero.
	 * @return int Node count; invalid structures exceed the bound.
	 */
	private function pcov_rule_count( mixed $condition, int $depth = 0 ): int {
		if ( $depth > 4 ) {
			return 129;
		} if ( null === $condition ) {
			return 0;
		} if ( ! is_array( $condition ) ) {
			return 129; }
		if ( 'rule' === ( $condition['kind'] ?? null ) ) {
			return 1; }
		if ( ! in_array( $condition['kind'] ?? null, array( 'all', 'any' ), true ) || ! is_array( $condition['rules'] ?? null ) ) {
			return 129; }
		$count = 1;
		foreach ( $condition['rules'] as $rule ) {
			$count += $this->pcov_rule_count( $rule, $depth + 1 );
			if ( $count > 128 ) {
				return $count;
			}
		} return $count;
	}

	/**
	 * Counts section rules once at their physical layout location.
	 *
	 * @since 0.1.0
	 * @param array $nodes Structurally valid layout nodes.
	 * @return int Physical section rule count.
	 */
	private function pcov_layout_rule_count( array $nodes ): int {
		$count = 0;
		foreach ( $nodes as $node ) {
			if ( 'section' === $node['kind'] ) {
				$count += $this->pcov_rule_count( $node['condition'] );
				$count += $this->pcov_layout_rule_count( $node['children'] );
			} elseif ( 'columns' === $node['kind'] ) {
				foreach ( $node['columns'] as $column ) {
					$count += $this->pcov_layout_rule_count( $column['children'] );
				}
			} if ( $count > 128 ) {
				return $count;
			}
		} return $count;
	}
}
