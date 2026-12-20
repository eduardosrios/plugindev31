<?php
/**
 * Checks semantic constraints within the fixed selected field contract.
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
 * Checks semantic constraints within the fixed selected field contract.
 *
 * @since 0.1.0
 */
final class Pcov_FormConstraints {

	/**
	 * Checks selected cross-option and binding constraints after typed shape validation.
	 *
	 * @since 0.1.0
	 * @param array $field Typed saved field.
	 * @return bool Whether the field configuration is coherent.
	 */
	public static function pcov_field( array $field ): bool {
		$type    = $field['type'];
		$options = $field['options'][ $type ];
		if ( 'captcha' === $type && ( ! in_array( $options['provider'] ?? null, array( 'recaptcha', 'turnstile' ), true ) || ( 'turnstile' === $options['provider'] && 'turnstile' !== ( $options['variant'] ?? null ) ) || ( 'recaptcha' === $options['provider'] && ! in_array( $options['variant'] ?? null, array( 'v2', 'v3' ), true ) ) ) ) {
			return false; }
		if ( 'terms' === $type && 'none' !== $field['default']['source'] && ! ( 'literal' === $field['default']['source'] && false === $field['default']['value'] ) ) {
			return false; }
		if ( 'literal' === $field['default']['source'] && null === $field['default']['value'] ) {
			return false; }
		foreach ( array( array( 'min', 'max' ), array( 'min_width', 'max_width' ), array( 'min_height', 'max_height' ), array( 'min_length', 'max_length' ), array( 'min_items', 'max_items' ), array( 'min_rows', 'max_rows' ) ) as $pair ) {
			if ( isset( $options[ $pair[0] ], $options[ $pair[1] ] ) ) {
				if ( in_array( $type, array( 'number', 'range' ), true ) && 'min' === $pair[0] ) {
					$min = Pcov_Decimal::pcov_normalize( $options[ $pair[0] ] );
					$max = Pcov_Decimal::pcov_normalize( $options[ $pair[1] ] );
					if ( is_wp_error( $min ) || is_wp_error( $max ) || Pcov_Decimal::pcov_compare( $min, $max ) > 0 ) {
							return false;
					}
				} elseif ( $options[ $pair[0] ] > $options[ $pair[1] ] ) {
					return false; }
			}
		}
		if ( isset( $options['exact_items'] ) && ( $options['exact_items'] < ( $options['min_items'] ?? 0 ) || $options['exact_items'] > ( $options['max_items'] ?? 2000 ) ) ) {
			return false; }
		if ( isset( $options['step'] ) ) {
			$step = Pcov_Decimal::pcov_normalize( $options['step'] );
			if ( is_wp_error( $step ) || Pcov_Decimal::pcov_compare( $step, '0' ) <= 0 ) {
				return false; }
		}
		if ( isset( $options['scale'] ) && ( $options['scale'] < 0 || $options['scale'] > 6 ) ) {
			return false; }
		if ( isset( $options['source'] ) ) {
			$source = $options['source'];
			if ( array_intersect( $source['allow_ids'] ?? array(), $source['exclude_ids'] ?? array() ) ) {
				return false;
			} if ( 'taxonomy' === $source['kind'] && ( ! taxonomy_exists( $source['taxonomy'] ?? '' ) || ( 'taxonomy' === $field['binding']['kind'] && $source['taxonomy'] !== $field['binding']['key'] ) ) ) {
				return false;
			} if ( 'registered' === $source['kind'] && 1 !== preg_match( '/\Apcov_[a-z][a-z0-9_]{0,58}\z/D', $source['registry_key'] ?? '' ) ) {
				return false; }
		}
		if ( isset( $options['choices'] ) ) {
			$values = array_column( $options['choices'], 'value' );
			if ( count( $values ) !== count( array_unique( $values, SORT_STRING ) ) ) {
				return false; }
		}
		if ( isset( $options['price_options'] ) ) {
			$ids = array_column( $options['price_options'], 'id' );
			if ( in_array( '', $ids, true ) || count( $ids ) !== count( array_unique( $ids, SORT_STRING ) ) ) {
				return false; }
		}
		foreach ( array( array( 'allow', 'deny' ), array( 'country_allow', 'country_deny' ) ) as $pair ) {
			if ( array_intersect( $options[ $pair[0] ] ?? array(), $options[ $pair[1] ] ?? array() ) ) {
				return false; }
		}
		if ( 'address' === $type && array_diff( $options['required_parts'] ?? array(), $options['parts'] ?? array( 'line1', 'line2', 'city', 'state', 'postal_code', 'country' ) ) ) {
			return false; }
		if ( 'signature' === $type && ( ( $options['width'] ?? 600 ) < 1 || ( $options['width'] ?? 600 ) > 2048 || ( $options['height'] ?? 200 ) < 1 || ( $options['height'] ?? 200 ) > 2048 ) ) {
			return false; }
		if ( 'qr' === $type && ( ( $options['size'] ?? 256 ) < 64 || ( $options['size'] ?? 256 ) > 1024 ) ) {
			return false; }
		if ( 'map' === $type && ( ( $options['default_zoom'] ?? 12 ) < 0 || ( $options['default_zoom'] ?? 12 ) > 22 ) ) {
			return false; }
		if ( 'time' === $type && isset( $options['interval_minutes'] ) && ( $options['interval_minutes'] < 1 || $options['interval_minutes'] > 1440 ) ) {
			return false; }
		if ( in_array( $type, array( 'date', 'date_of_birth', 'time' ), true ) ) {
			$format = 'time' === $type ? ( true === ( $options['seconds'] ?? false ) ? 'H:i:s' : 'H:i' ) : 'Y-m-d';
			$limits = array();
			foreach ( array( 'min', 'max' ) as $bound ) {
				$key = $bound . ( 'time' === $type ? '_time' : '_date' );
				if ( isset( $options[ $key ] ) ) {
					$value  = 'today' === $options[ $key ] && 'time' !== $type ? current_datetime()->format( 'Y-m-d' ) : $options[ $key ];
					$parsed = \DateTimeImmutable::createFromFormat( '!' . $format, $value, wp_timezone() );
					if ( false === $parsed || $value !== $parsed->format( $format ) ) {
							return false;
					} $limits[ $bound ] = $value;
				}
			} if ( isset( $limits['min'], $limits['max'] ) && $limits['min'] > $limits['max'] ) {
				return false; }
		}
		return true;
	}

	/**
	 * Allows only the selected typed operators and literal operand families.
	 *
	 * @since 0.1.0
	 * @param array $field Referenced saved field.
	 * @param array $rule Typed condition rule.
	 * @return bool Whether the operator and operand match the declared value family.
	 */
	public static function pcov_rule( array $field, array $rule ): bool {
		$type   = $field['type'];
		$family = Pcov_FieldTypes::pcov_catalog()[ $type ];
		$op     = $rule['operator'];
		if ( isset( $rule['ref']['part'] ) ) {
			if ( 'address' !== $type || ! in_array( $rule['ref']['part'], array( 'line1', 'line2', 'city', 'state', 'postal_code', 'country' ), true ) ) {
				return false;
			} $family = 'text'; }
		if ( in_array( $op, array( 'is_empty', 'is_not_empty' ), true ) ) {
			return true; }
		$value = $rule['value'] ?? null;
		if ( str_starts_with( $op, 'count_' ) ) {
			return in_array( $family, array( 'choice_many', 'assets', 'rows', 'table' ), true ) && is_int( $value ) && $value >= 0 && $value <= 2000; }
		if ( in_array( $family, array( 'choice_many', 'assets', 'rows', 'table', 'address', 'location', 'qr', 'signature', 'server_derived' ), true ) ) {
			return 'choice_many' === $family && in_array( $op, array( 'contains', 'not_contains' ), true ) && ( 'taxonomy' === ( $field['options'][ $type ]['source']['kind'] ?? null ) ? is_int( $value ) && $value > 0 : is_string( $value ) ); }
		if ( in_array( $op, array( 'gt', 'gte', 'lt', 'lte' ), true ) && ! in_array( $type, array( 'number', 'range', 'rating', 'pricing_quantity' ), true ) ) {
			return false; }
		if ( in_array( $op, array( 'before', 'after', 'on_or_before', 'on_or_after' ), true ) && ! in_array( $family, array( 'date', 'time' ), true ) ) {
			return false; }
		if ( in_array( $op, array( 'contains', 'not_contains', 'starts_with', 'ends_with' ), true ) && ! in_array( $family, array( 'text', 'rich_html', 'email', 'url', 'phone', 'country', 'color', 'choice_one' ), true ) ) {
			return false; }
		$items = in_array( $op, array( 'in', 'not_in' ), true ) ? $value : array( $value );
		if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) < 1 || count( $items ) > 2000 ) {
			return false; }
		foreach ( $items as $item ) {
			if ( 'decimal' === $family ) {
				if ( is_wp_error( Pcov_Decimal::pcov_normalize( $item ) ) ) {
					return false;
				}
			} elseif ( in_array( $type, array( 'rating', 'pricing_quantity' ), true ) ) {
				if ( ! is_int( $item ) ) {
					return false;
				}
			} elseif ( in_array( $family, array( 'boolean', 'acknowledgement' ), true ) ) {
				if ( ! is_bool( $item ) ) {
					return false;
				}
			} elseif ( 'choice_one' === $family && 'taxonomy' === ( $field['options'][ $type ]['source']['kind'] ?? null ) ) {
				if ( ! is_int( $item ) || $item < 1 ) {
					return false;
				}
			} elseif ( ! is_string( $item ) || strlen( $item ) > 8192 || 1 !== preg_match( '//u', $item ) ) {
				return false;
			} if ( in_array( $family, array( 'date', 'time' ), true ) ) {
				$format = 'date' === $family ? 'Y-m-d' : ( true === ( $field['options'][ $type ]['seconds'] ?? false ) ? 'H:i:s' : 'H:i' );
				$parsed = \DateTimeImmutable::createFromFormat( '!' . $format, $item, wp_timezone() );
				if ( false === $parsed || $parsed->format( $format ) !== $item ) {
					return false; }
			}
		}
		return true;
	}
}
