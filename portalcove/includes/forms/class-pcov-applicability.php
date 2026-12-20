<?php
/**
 * Evaluates field context and typed conditional applicability.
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
 * Evaluates field context and typed conditional applicability.
 *
 * @since 0.1.0
 */
final class Pcov_Applicability {

	/**
	 * Resolves collection context from trusted actor and target.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor.
	 * @param array $target Authorized target.
	 * @return string Registered field context.
	 */
	public static function pcov_context( array $actor, array $target ): string {
		$creating = null === ( $target['id'] ?? null );
		if ( 'user' === ( $target['kind'] ?? null ) ) {
			return $creating ? 'registration' : ( ( $target['id'] ?? null ) === ( $actor['user_id'] ?? null ) ? 'profile_edit' : 'delegated_user_edit' ); }
		if ( 'term' === ( $target['kind'] ?? null ) ) {
			return $creating ? 'term_create' : 'term_edit'; }
		return $creating ? 'post_create' : 'post_edit';
	}

	/**
	 * Intersects field context and identity with the outer policy decision.
	 *
	 * @since 0.1.0
	 * @param array  $field Trusted field.
	 * @param array  $actor Trusted actor.
	 * @param string $context Resolved collection context.
	 * @return bool Whether local context permits collection.
	 */
	public static function pcov_visible( array $field, array $actor, string $context ): bool {
		$visibility = $field['visibility'];
		if ( ! in_array( $context, $visibility['contexts'], true ) ) {
			return false; }
		$user_id = $actor['user_id'] ?? null;
		if ( 'authenticated' === $visibility['authentication'] && null === $user_id ) {
			return false; }
		if ( 'guest' === $visibility['authentication'] && null !== $user_id ) {
			return false; }
		if ( array() !== $visibility['user_ids'] && ! in_array( $user_id, $visibility['user_ids'], true ) ) {
			return false; }
		if ( array() !== $visibility['roles'] ) {
			$user = is_int( $user_id ) ? get_userdata( $user_id ) : false;
			if ( false === $user || ! array_intersect( $visibility['roles'], $user->roles ) ) {
				return false; }
		}
		return true;
	}

	/**
	 * Evaluates only typed readable values and treats unknown as false.
	 *
	 * @since 0.1.0
	 * @param mixed $condition Saved validated condition or null.
	 * @param array $values Authorized effective root values.
	 * @param array $available Applicable root ID set.
	 * @param array $fields Compiled field definitions.
	 * @param array $row Optional same-row values. Default empty.
	 * @param array $row_available Optional applicable row ID set. Default empty.
	 * @return bool Condition result.
	 */
	public static function pcov_evaluate( mixed $condition, array $values, array $available, array $fields, array $row = array(), array $row_available = array() ): bool {
		if ( null === $condition ) {
			return true; }
		if ( in_array( $condition['kind'], array( 'all', 'any' ), true ) ) {
			foreach ( $condition['rules'] as $rule ) {
				$result = self::pcov_evaluate( $rule, $values, $available, $fields, $row, $row_available );
				if ( 'all' === $condition['kind'] && ! $result ) {
					return false;
				} if ( 'any' === $condition['kind'] && $result ) {
					return true;
				}
			} return 'all' === $condition['kind']; }
		$ref    = $condition['ref']['field_id'];
		$source = 'row' === $condition['ref']['scope'] ? $row : $values;
		$scope  = 'row' === $condition['ref']['scope'] ? $row_available : $available;
		if ( ! isset( $scope[ $ref ] ) || ! array_key_exists( $ref, $source ) ) {
			return false; }
		$actual = $source[ $ref ];
		if ( isset( $condition['ref']['part'] ) ) {
			if ( ! is_array( $actual ) || ! array_key_exists( $condition['ref']['part'], $actual ) ) {
				return false;
			} $actual = $actual[ $condition['ref']['part'] ]; }
		$operator = $condition['operator'];
		$expected = $condition['value'] ?? null;
		if ( 'is_empty' === $operator ) {
			return Pcov_FieldTypes::pcov_blank( $actual ); }
		if ( 'is_not_empty' === $operator ) {
			return ! Pcov_FieldTypes::pcov_blank( $actual ); }
		if ( str_starts_with( $operator, 'count_' ) ) {
			if ( ! is_array( $actual ) || ! is_int( $expected ) ) {
				return false;
			} return match ( $operator ) {
				'count_eq' => count( $actual ) === $expected, 'count_gte' => count( $actual ) >= $expected, 'count_lte' => count( $actual ) <= $expected, default => false };
		}
		$family = Pcov_FieldTypes::pcov_catalog()[ $fields[ $ref ]['type'] ] ?? '';
		if ( in_array( $operator, array( 'in', 'not_in' ), true ) ) {
			if ( ! is_array( $expected ) || ! array_is_list( $expected ) ) {
				return false;
			} if ( 'decimal' === $family ) {
				$actual = Pcov_Decimal::pcov_normalize( $actual );
				foreach ( $expected as $index => $item ) {
					$expected[ $index ] = Pcov_Decimal::pcov_normalize( $item );
					if ( is_wp_error( $expected[ $index ] ) ) {
						return false;
					}
				} if ( is_wp_error( $actual ) ) {
					return false; }
			}
			$found = in_array( $actual, $expected, true );
			return 'in' === $operator ? $found : ! $found; }
		if ( in_array( $operator, array( 'contains', 'not_contains' ), true ) && is_array( $actual ) ) {
			$found = in_array( $expected, $actual, true );
			return 'contains' === $operator ? $found : ! $found; }
		if ( 'decimal' === $family ) {
			$a = Pcov_Decimal::pcov_normalize( $actual );
			$b = Pcov_Decimal::pcov_normalize( $expected );
			if ( is_wp_error( $a ) || is_wp_error( $b ) ) {
				return false;
			} $comparison = Pcov_Decimal::pcov_compare( $a, $b ); } elseif ( is_int( $actual ) && is_int( $expected ) ) {
			$comparison = $actual <=> $expected; } elseif ( is_string( $actual ) && is_string( $expected ) ) {
				if ( false === ( $condition['case_sensitive'] ?? true ) ) {
					$actual   = mb_strtolower( $actual, 'UTF-8' );
					$expected = mb_strtolower( $expected, 'UTF-8' );
				} $comparison = strcmp( $actual, $expected ); } elseif ( is_bool( $actual ) && is_bool( $expected ) ) {
				$comparison = $actual <=> $expected; } else {
					return false; }
				return match ( $operator ) {
					'eq' => 0 === $comparison, 'ne' => 0 !== $comparison, 'gt', 'after' => $comparison > 0, 'gte', 'on_or_after' => $comparison >= 0, 'lt', 'before' => $comparison < 0, 'lte', 'on_or_before' => $comparison <= 0, 'contains' => is_string( $actual ) && is_string( $expected ) && str_contains( $actual, $expected ), 'not_contains' => is_string( $actual ) && is_string( $expected ) && ! str_contains( $actual, $expected ), 'starts_with' => is_string( $actual ) && is_string( $expected ) && str_starts_with( $actual, $expected ), 'ends_with' => is_string( $actual ) && is_string( $expected ) && str_ends_with( $actual, $expected ), default => false };
	}
}
