<?php
/**
 * Complete field copies with distinct saved schema identities.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;}
/**
 * Clones one complete reusable post/profile field without sharing its value key.
 *
 * @since 0.1.0
 */
final class Pcov_Field_Cloning {
	/**
	 * Safe current configuration adapter.
	 *
	 * @since 0.1.0
	 * @var Pcov_Export
	 */
	private Pcov_Export $pcov_exporter;
	/**
	 * Receives the same current typed configuration adapter.
	 *
	 * @since 0.1.0
	 * @param Pcov_Export $exporter Current policy, compiler and CAS adapter.
	 */
	public function __construct( Pcov_Export $exporter ) {
		$this->pcov_exporter = $exporter;}
	/**
	 * Clones a root field and its children, options, presentation and internal references.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current issued owner actor.
	 * @param string $kind Form or field_set only.
	 * @param int    $id Actual saved protected definition ID.
	 * @param int    $revision Exact expected revision.
	 * @param string $field_id Actual selected root field ID.
	 * @param string $nonce Native current REST nonce.
	 * @return array|\WP_Error Actual CAS-saved definition or refusal.
	 */
	public function pcov_clone( array $actor, string $kind, int $id, int $revision, string $field_id, string $nonce ): array|\WP_Error {
		$check = $this->pcov_exporter->pcov_authorize( $actor, 'pcov_configuration_import' );
		if ( is_wp_error( $check ) ) {
			return $check;
		}if ( ! in_array( $kind, array( 'form', 'field_set' ), true ) || $id < 1 || $revision < 1 || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return Pcov_Export::pcov_error( 'pcov_forbidden', 403 );
		}$record = $this->pcov_exporter->pcov_current( $kind, $id );
		if ( is_wp_error( $record ) ) {
			return $record;
		}if ( null === $record ) {
			return Pcov_Export::pcov_error( 'pcov_portability_missing', 404 );
		}if ( $record['revision'] !== $revision ) {
			return Pcov_Export::pcov_error( 'pcov_revision_conflict', 409 );
		}$payload = $record['payload'];
		$schema   = $payload['schema'];
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $schema );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}$source = null;
		$at      = null;
		foreach ( $schema['fields'] as $index => $field ) {
			if ( $field['id'] === $field_id ) {
				$source = $field;
					$at = $index;
					break;
			}
		}if ( null === $source ) {
			return Pcov_Export::pcov_error( 'pcov_portability_missing', 404 );}
		$used_ids  = array_keys( $compiled['fields'] );
		$used_keys = array();
		foreach ( $compiled['fields'] as $field ) {
			$used_keys[] = $field['key'];
			if ( in_array( $field['binding']['kind'], array( 'post_meta', 'user_meta', 'term_meta' ), true ) ) {
				$used_keys[] = $field['binding']['key']; }
			if ( null !== $field['layout']['element_id'] ) {
				$used_ids[] = $field['layout']['element_id']; }
		}$mapping = array();
		$copy     = $this->pcov_copy( $source, $used_ids, $used_keys, $mapping );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}$copy = $this->pcov_references( $copy, $mapping );
		array_splice( $schema['fields'], $at + 1, 0, array( $copy ) );
		$schema['steps']   = $this->pcov_place( $schema['steps'], $field_id, $copy['id'] );
		$payload['schema'] = $schema;
		$validated         = $this->pcov_exporter->pcov_validate( $kind, '', $payload, $record['payload'] );
		if ( is_wp_error( $validated ) ) {
			return $validated;}
		return $this->pcov_exporter->pcov_write(
			$actor,
			array(
				'kind'  => $kind,
				'key'   => $payload['alias'],
				'state' => $record['state'],
				'data'  => $validated,
			),
			$id,
			$revision
		);
	}
	/**
	 * Assigns unique IDs and keys while preserving the complete typed subtree.
	 *
	 * @since 0.1.0
	 * @param array $field Complete source field.
	 * @param array $used_ids Existing and newly allocated IDs, updated in place.
	 * @param array $used_keys Existing and newly allocated keys, updated in place.
	 * @param array $mapping Old to new stable field identities, updated in place.
	 * @return array|\WP_Error Distinct complete field subtree or unsafe binding refusal.
	 */
	private function pcov_copy( array $field, array &$used_ids, array &$used_keys, array &$mapping ): array|\WP_Error {
		$binding = $field['binding']['kind'];
		if ( in_array( $binding, array( 'post_core', 'user_core', 'term_core', 'taxonomy', 'adapter' ), true ) ) {
			return Pcov_Export::pcov_error( 'pcov_field_clone_binding', 422 );
		}$old = $field['id'];
		$n    = 1;
		do {
			$id = mb_substr( $old, 0, 48 ) . '_copy_' . ( $n++ );
		} while ( in_array( $id, $used_ids, true ) || in_array( 'pcov_' . $id, $used_ids, true ) );
		$n = 1;
		do {
			$key = mb_substr( $field['key'], 0, 48 ) . '_copy_' . $n;
			++$n;
		} while ( in_array( $key, $used_keys, true ) );
		$used_ids[]      = $id;
		$used_keys[]     = $key;
		$mapping[ $old ] = $id;
		$field['id']     = $id;
		$field['key']    = $key;
		if ( null !== $field['layout']['element_id'] ) {
			$field['layout']['element_id'] = 'pcov_' . $id;
			$used_ids[]                    = $field['layout']['element_id']; }
		if ( in_array( $binding, array( 'post_meta', 'user_meta', 'term_meta' ), true ) ) {
			$field['binding']['key'] = $key;}
		foreach ( array(
			'repeat' => 'children',
			'table'  => 'columns',
		) as $type => $child_key ) {
			if ( isset( $field['options'][ $type ][ $child_key ] ) ) {
				foreach ( $field['options'][ $type ][ $child_key ] as &$child ) {
					$child = $this->pcov_copy( $child, $used_ids, $used_keys, $mapping );
					if ( is_wp_error( $child ) ) {
						return $child;
					}
				}unset( $child );}
		}
		return $field;
	}
	/**
	 * Remaps only declared field-reference properties inside the cloned subtree.
	 *
	 * @since 0.1.0
	 * @param array $value Cloned typed subtree.
	 * @param array $mapping Old to new field IDs.
	 * @return array Remapped complete subtree.
	 */
	private function pcov_references( array $value, array $mapping ): array {
		if ( null !== $value['condition'] ) {
			$value['condition'] = $this->pcov_condition_refs( $value['condition'], $mapping ); }
		$confirm = $value['options']['password']['confirm_field'] ?? null;
		if ( is_string( $confirm ) && isset( $mapping[ $confirm ] ) ) {
			$value['options']['password']['confirm_field'] = $mapping[ $confirm ]; }
		foreach ( array(
			'repeat' => 'children',
			'table'  => 'columns',
		) as $type => $child_key ) {
			if ( isset( $value['options'][ $type ][ $child_key ] ) ) {
				foreach ( $value['options'][ $type ][ $child_key ] as &$child ) {
					$child = $this->pcov_references( $child, $mapping );
				} unset( $child ); }
		}
		return $value;
	}
	/**
	 * Remaps only the declared reference of a typed condition; literal values are retained.
	 *
	 * @since 0.1.0
	 * @param array $condition Current typed rule or junction.
	 * @param array $mapping Old to new stable field identities.
	 * @return array Remapped condition with unchanged operator and values.
	 */
	private function pcov_condition_refs( array $condition, array $mapping ): array {
		if ( 'rule' === $condition['kind'] ) {
			$id = $condition['ref']['field_id'];
			if ( isset( $mapping[ $id ] ) ) {
				$condition['ref']['field_id'] = $mapping[ $id ]; }
		} else {
			foreach ( $condition['rules'] as &$rule ) {
				$rule = $this->pcov_condition_refs( $rule, $mapping );
			} unset( $rule ); }
		return $condition;
	}
	/**
	 * Inserts the new root immediately after the original layout node.
	 *
	 * @since 0.1.0
	 * @param array  $nodes Actual typed step/layout nodes.
	 * @param string $source Original root ID.
	 * @param string $copy New root ID.
	 * @return array Current layout with one new corresponding field node.
	 */
	private function pcov_place( array $nodes, string $source, string $copy ): array {
		$result = array();
		foreach ( $nodes as $node ) {
			if ( is_array( $node['children'] ?? null ) ) {
				$node['children'] = $this->pcov_place( $node['children'], $source, $copy );
			}if ( is_array( $node['columns'] ?? null ) ) {
				foreach ( $node['columns'] as &$column ) {
						$column['children'] = $this->pcov_place( $column['children'], $source, $copy );
				}unset( $column );
			}$result[] = $node;
			if ( 'field' === ( $node['kind'] ?? null ) && ( $node['field_id'] ?? null ) === $source ) {
				$new             = $node;
				$new['field_id'] = $copy;
				$result[]        = $new;
			}
		}return $result;}
}
