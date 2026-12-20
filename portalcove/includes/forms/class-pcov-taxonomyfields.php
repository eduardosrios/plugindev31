<?php
/**
 * Resolves typed choices without widening taxonomy or account access.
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
 * Resolves typed choices without widening taxonomy or account access.
 *
 * @since 0.1.0
 */
final class Pcov_TaxonomyFields {
	/**
	 * Current shared policy service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;

	/**
	 * Receives the shared policy authority.
	 *
	 * @since 0.1.0
	 * @param Pcov_Policy $policy Server policy service.
	 */
	public function __construct( Pcov_Policy $policy ) {
		$this->pcov_policy = $policy;
	}

	/**
	 * Resolves only configured static or permitted dynamic choices.
	 *
	 * @since 0.1.0
	 * @param array $field Trusted field definition.
	 * @param array $context Internal actor/form/target context.
	 * @return array|\WP_Error Value/label records or permission/configuration failure.
	 */
	public function pcov_choices( array $field, array $context ): array|\WP_Error {
		$options = $field['options'][ $field['type'] ];
		$source  = $options['source'] ?? array( 'kind' => 'static' );
		if ( 'static' === ( $source['kind'] ?? null ) ) {
			return $options['choices'] ?? array(); }
		if ( 'taxonomy' === $source['kind'] ) {
			$taxonomy = $source['taxonomy'] ?? '';
			$object   = is_string( $taxonomy ) ? get_taxonomy( $taxonomy ) : false;
			if ( false === $object || ( isset( $context['target']['type'] ) && ! in_array( $context['target']['type'], $object->object_type, true ) ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
			$scope = $this->pcov_policy->pcov_scope(
				$context['actor'],
				'pcov_term_list',
				array(),
				array(
					'form'   => $context['form'],
					'target' => array(
						'kind'     => 'term',
						'id'       => null,
						'type'     => $taxonomy,
						'revision' => null,
					),
				)
			);
			if ( is_wp_error( $scope ) ) {
				return $scope; }
			if ( 'none' === ( $scope['mode'] ?? null ) ) {
				return array(); }
			if ( ! in_array( $scope['mode'] ?? null, array( 'ids', 'policy' ), true ) || 'term' !== ( $scope['resource_kind'] ?? null ) || ( $scope['resource_type'] ?? null ) !== $taxonomy || ( 'policy' === $scope['mode'] && 'pcov_term_list' !== ( $scope['predicate_key'] ?? null ) ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
			if ( 'ids' === $scope['mode'] ) {
				$source['allow_ids'] = isset( $source['allow_ids'] ) ? array_values( array_intersect( $source['allow_ids'], $scope['subject_ids'] ) ) : $scope['subject_ids']; }
			$source['exclude_ids'] = array_values( array_unique( array_merge( $source['exclude_ids'] ?? array(), $scope['excluded_ids'] ?? array() ) ) );
			$args                  = array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => 2000,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
			);
			if ( isset( $source['allow_ids'] ) ) {
				if ( array() === $source['allow_ids'] ) {
					return array();
				} $args['include'] = $source['allow_ids']; }
			if ( isset( $source['exclude_ids'] ) ) {
				$args['exclude'] = $source['exclude_ids']; }
			$terms = get_terms( $args );
			if ( is_wp_error( $terms ) ) {
				return $terms; }
			$result = array();
			foreach ( $terms as $term ) {
				$result[] = array(
					'value' => $term->term_id,
					'label' => $term->name,
				);
			} return $result;
		}
		if ( 'users' === $source['kind'] ) {
			$scope = $this->pcov_policy->pcov_scope(
				$context['actor'],
				'pcov_user_list',
				array(),
				array(
					'form'   => $context['form'],
					'target' => array(
						'kind'     => 'user',
						'id'       => null,
						'type'     => null,
						'revision' => null,
					),
				)
			);
			if ( is_wp_error( $scope ) ) {
				return $scope; }
			if ( 'none' === ( $scope['mode'] ?? null ) ) {
				return array(); }
			$ids = $scope['subject_ids'] ?? array();
			if ( 'policy' === ( $scope['mode'] ?? null ) && 'user' === ( $scope['resource_kind'] ?? null ) && 'pcov_user_list' === ( $scope['predicate_key'] ?? null ) ) {
				$query = array(
					'fields'  => 'ID',
					'number'  => 2000,
					'orderby' => 'ID',
					'order'   => 'ASC',
				);
				if ( isset( $source['allow_ids'] ) ) {
					if ( array() === $source['allow_ids'] ) {
						return array();
					} $query['include'] = $source['allow_ids'];
				} $query['exclude'] = array_values( array_unique( array_merge( $source['exclude_ids'] ?? array(), $scope['excluded_ids'] ?? array() ) ) );
				$ids                = array_map( 'intval', get_users( $query ) ); }

			if ( 'own' === ( $scope['mode'] ?? null ) && is_int( $context['actor']['user_id'] ?? null ) ) {
				$ids = array( $context['actor']['user_id'] ); }
			if ( ! in_array( $scope['mode'] ?? null, array( 'ids', 'own' ), true ) && ! ( 'policy' === ( $scope['mode'] ?? null ) && 'user' === ( $scope['resource_kind'] ?? null ) && 'pcov_user_list' === ( $scope['predicate_key'] ?? null ) ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
			if ( isset( $source['allow_ids'] ) ) {
				$ids = array_intersect( $ids, $source['allow_ids'] ); }
			$ids    = array_diff( $ids, $source['exclude_ids'] ?? array() );
			$result = array();
			foreach ( array_slice( $ids, 0, 2000 ) as $id ) {
				$user = get_userdata( $id );
				if ( false !== $user ) {
					$result[] = array(
						'value' => (string) $user->ID,
						'label' => $user->display_name,
					);
				}
			} return $result;
		}
		if ( 'registered' === $source['kind'] ) {
			/**
			 * Resolves a configured local choice registration without arbitrary queries.
			 *
			 * @since 0.1.0
			 * @param array|null $choices Registered value/label records, or null when unavailable.
			 * @param string $registry_key Trusted registration key.
			 * @param array $field Trusted field.
			 * @param array $context Authorized actor/form/target context.
			 */
			$result = apply_filters( 'pcov_field_choices', null, $source['registry_key'] ?? '', $field, $context );
			return is_array( $result ) && array_is_list( $result ) && 2000 >= count( $result ) ? $result : Pcov_FormErrors::pcov_field( 'configuration' );
		}
		return Pcov_FormErrors::pcov_field( 'configuration' );
	}

	/**
	 * Normalizes choices while preserving stored values and taxonomy IDs.
	 *
	 * @since 0.1.0
	 * @param array  $field Trusted field.
	 * @param mixed  $value Submitted choice or choice list.
	 * @param array  $context Authorized internal context.
	 * @param string $mode Draft or final validation.
	 * @return mixed Normalized choice value or WP_Error.
	 */
	public function pcov_validate( array $field, mixed $value, array $context, string $mode ): mixed {
		$options  = $field['options'][ $field['type'] ];
		$multiple = in_array( $field['type'], array( 'multiselect', 'checkbox_group' ), true );
		$taxonomy = 'taxonomy' === ( $options['source']['kind'] ?? null );
		if ( $multiple ) {
			if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
				return Pcov_FormErrors::pcov_field();
			} $values = $value; } else {
			$values = '' === $value ? array() : array( $value ); }
			$choices = $this->pcov_choices( $field, $context );
			if ( is_wp_error( $choices ) ) {
				return $choices; }
			$allowed = array();
			foreach ( $choices as $choice ) {
				if ( ! is_array( $choice ) || ! array_key_exists( 'value', $choice ) || ! is_string( $choice['label'] ?? null ) ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} $allowed[] = $choice['value']; }
			$result = array();
			foreach ( $values as $item ) {
				if ( ( $taxonomy && ( ! is_int( $item ) || $item < 1 ) ) || ( ! $taxonomy && ! is_string( $item ) ) || ! in_array( $item, $allowed, true ) || in_array( $item, $result, true ) ) {
					return Pcov_FormErrors::pcov_field( 'option' ); }
				if ( $taxonomy ) {
					$decision = $this->pcov_policy->pcov_decide(
						$context['actor'],
						'pcov_term_assign',
						array(
							'kind'     => 'term',
							'id'       => $item,
							'type'     => $options['source']['taxonomy'],
							'revision' => null,
						),
						array(
							'form'           => $context['form'],
							'content_target' => $context['target'],
							'field_id'       => $field['id'],
						)
					);
					if ( is_wp_error( $decision ) ) {
									return $decision; }
				}
				$result[] = $item;
			}
			if ( $multiple ) {
				if ( count( $result ) > min( 2000, $options['max_items'] ?? 2000 ) || ( 'final' === $mode && ( count( $result ) < ( $options['min_items'] ?? 0 ) || ( isset( $options['exact_items'] ) && count( $result ) !== $options['exact_items'] ) ) ) ) {
						return Pcov_FormErrors::pcov_field( 'count' );
				} $ordered = array();
				foreach ( $allowed as $item ) {
					if ( in_array( $item, $result, true ) ) {
						$ordered[] = $item;
					}
				} return $ordered; }
			return $result[0] ?? '';
	}
}
