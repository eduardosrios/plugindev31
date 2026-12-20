<?php
/**
 * Exact conversions for the declared existing ACF field subset.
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
 * Keeps ACF storage types separate from authorized form control values.
 *
 * @since 0.1.0
 */
final class Pcov_AcfValues {
	/**
	 * Returns the finite native-to-form control mapping.
	 *
	 * @since 0.1.0
	 * @return array Supported existing native field types and form controls.
	 */
	public static function pcov_types(): array {
		return array(
			'text'         => array( 'text' ),
			'textarea'     => array( 'textarea' ),
			'wysiwyg'      => array( 'rich_text', 'teeny' ),
			'email'        => array( 'email', 'secondary_email' ),
			'url'          => array( 'url' ),
			'number'       => array( 'number' ),
			'range'        => array( 'range', 'number' ),
			'true_false'   => array( 'checkbox' ),
			'select'       => array( 'select', 'multiselect' ),
			'checkbox'     => array( 'checkbox_group', 'multiselect' ),
			'radio'        => array( 'radio', 'select' ),
			'button_group' => array( 'radio', 'select' ),
			'color_picker' => array( 'color' ),
			'date_picker'  => array( 'date', 'date_of_birth' ),
			'time_picker'  => array( 'time' ),
			'taxonomy'     => array( 'select', 'radio', 'multiselect', 'checkbox_group' ),
		);
	}

	/**
	 * Checks native cardinality and the actual saved control type.
	 *
	 * @since 0.1.0
	 * @param array $native Current existing ACF field definition.
	 * @param array $field Current saved PortalCove field.
	 * @return bool Whether this exact pair is supported.
	 */
	public static function pcov_compatible( array $native, array $field ): bool {
		if ( ! in_array( $field['type'] ?? '', self::pcov_types()[ $native['type'] ?? '' ] ?? array(), true ) || ! empty( $native['bidirectional'] ) || ! empty( $native['allow_custom'] ) || ! empty( $native['save_custom'] ) || ! empty( $native['create_options'] ) || ! empty( $native['save_options'] ) ) {
			return false;
		}
		if ( 'wysiwyg' === $native['type'] && true === ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) ) {
			return false;
		}
		if ( in_array( $native['type'], array( 'select', 'checkbox', 'radio', 'button_group', 'taxonomy' ), true ) ) {
			$many = 'checkbox' === $native['type'] || ( 'select' === $native['type'] && ! empty( $native['multiple'] ) ) || ( 'taxonomy' === $native['type'] && in_array( $native['field_type'], array( 'checkbox', 'multi_select' ), true ) );
			if ( in_array( $field['type'], array( 'multiselect', 'checkbox_group' ), true ) !== $many ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Converts one already authorized control value to native storage input.
	 *
	 * @since 0.1.0
	 * @param array $native Current existing field definition.
	 * @param array $field Current saved form control.
	 * @param mixed $value Submitted typed value after current form validation.
	 * @param bool  $clear Whether this is an explicit clear, default false.
	 * @return mixed Native value or a typed refusal.
	 */
	public static function pcov_encode( array $native, array $field, mixed $value, bool $clear = false ): mixed {
		if ( ! self::pcov_compatible( $native, $field ) ) {
			return self::pcov_error();
		}
		$type = $native['type'];
		$many = in_array( $field['type'], array( 'multiselect', 'checkbox_group' ), true );
		if ( $clear ) {
			$value = $many ? array() : ( 'true_false' === $type ? false : '' );
		}
		if ( 'true_false' === $type ) {
			return is_bool( $value ) ? (int) $value : self::pcov_error();
		}
		if ( 'taxonomy' === $type ) {
			$ids = $many ? $value : ( '' === $value ? array() : array( $value ) );
			if ( ! is_array( $ids ) || ! array_is_list( $ids ) || count( $ids ) > 100 || count( $ids ) !== count( array_unique( $ids, SORT_REGULAR ) ) || array_filter( $ids, static fn( $id ) => ! is_int( $id ) || $id < 1 ) ) {
				return self::pcov_error();
			}
			return $many ? $ids : ( $ids[0] ?? '' );
		}
		if ( in_array( $type, array( 'select', 'checkbox', 'radio', 'button_group' ), true ) ) {
			$choices = array_map( 'strval', array_keys( $native['choices'] ?? array() ) );
			$values  = $many ? $value : ( '' === $value ? array() : array( $value ) );
			if ( ! is_array( $values ) || ! array_is_list( $values ) || count( $values ) > 100 || array_filter( $values, static fn( $item ) => ! is_string( $item ) ) || count( $values ) !== count( array_unique( $values ) ) || array_diff( $values, $choices ) ) {
				return self::pcov_error();
			}
			return $many ? $values : ( $values[0] ?? '' );
		}
		if ( ! is_string( $value ) || strlen( $value ) > 1048576 || str_contains( $value, "\0" ) ) {
			return self::pcov_error();
		}
		if ( '' === $value ) {
			return '';
		}
		if ( in_array( $type, array( 'number', 'range' ), true ) ) {
			$value = Pcov_Decimal::pcov_normalize( $value );
			if ( is_wp_error( $value ) ) {
				return self::pcov_error();
			}
			$bounds = array();
			foreach ( array( 'min', 'max', 'step' ) as $bound ) {
				if ( ! isset( $native[ $bound ] ) || '' === $native[ $bound ] || ( 'step' === $bound && 'any' === $native[ $bound ] ) ) {
					continue;
				}
				$limit = is_scalar( $native[ $bound ] ) ? Pcov_Decimal::pcov_normalize( (string) $native[ $bound ] ) : self::pcov_error();
				if ( is_wp_error( $limit ) || ( 'min' === $bound && Pcov_Decimal::pcov_compare( $value, $limit ) < 0 ) || ( 'max' === $bound && Pcov_Decimal::pcov_compare( $value, $limit ) > 0 ) || ( 'step' === $bound && Pcov_Decimal::pcov_compare( $limit, '0' ) <= 0 ) ) {
					return self::pcov_error();
				}
				$bounds[ $bound ] = $limit;
			}
			if ( isset( $bounds['step'] ) && ! Pcov_Decimal::pcov_on_step( $value, $bounds['min'] ?? '0', $bounds['step'] ) ) {
				return self::pcov_error();
			}
		} elseif ( 'date_picker' === $type ) {
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
			return $date && $date->format( 'Y-m-d' ) === $value ? $date->format( 'Ymd' ) : self::pcov_error();
		} elseif ( 'time_picker' === $type ) {
			$format = strlen( $value ) === 5 ? 'H:i' : 'H:i:s';
			$time   = \DateTimeImmutable::createFromFormat( '!' . $format, $value );
			return $time && $time->format( $format ) === $value ? $time->format( 'H:i:s' ) : self::pcov_error();
		} elseif ( 'color_picker' === $type ) {
			return 1 === preg_match( '/\A#[a-fA-F0-9]{6}\z/D', $value ) ? strtolower( $value ) : self::pcov_error();
		} elseif ( 'email' === $type && ! is_email( $value ) ) {
			return self::pcov_error();
		} elseif ( 'url' === $type && ( ! in_array( wp_parse_url( $value, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || ! wp_parse_url( $value, PHP_URL_HOST ) || esc_url_raw( $value ) !== $value ) ) {
			return self::pcov_error();
		} elseif ( 'wysiwyg' === $type ) {
			if ( str_contains( $value, 'pcov-private-media' ) || str_contains( $value, 'data-pcov-asset-' ) || str_contains( $value, 'data-pcov-media-' ) ) {
				return self::pcov_error();
			}
			$value = wp_kses_post( $value );
		} elseif ( in_array( $type, array( 'text', 'textarea' ), true ) ) {
			if ( ! empty( $native['maxlength'] ) && mb_strlen( $value, 'UTF-8' ) > (int) $native['maxlength'] ) {
				return self::pcov_error();
			}
			$value = 'text' === $type ? sanitize_text_field( $value ) : sanitize_textarea_field( $value );
		}
		return $value;
	}

	/**
	 * Converts unformatted native values back to the saved control type.
	 *
	 * @since 0.1.0
	 * @param array $native Current existing ACF definition.
	 * @param array $field Current saved control definition.
	 * @param mixed $value Unformatted native value.
	 * @return mixed Typed control value or a refusal for corrupt native storage.
	 */
	public static function pcov_decode( array $native, array $field, mixed $value ): mixed {
		$type = $native['type'];
		$many = in_array( $field['type'], array( 'multiselect', 'checkbox_group' ), true );
		if ( null === $value || false === $value ) {
			$value = $many ? array() : ( 'true_false' === $type ? false : '' );
		}
		if ( 'true_false' === $type ) {
			return in_array( $value, array( true, false, 0, 1, '0', '1', '' ), true ) ? in_array( $value, array( true, 1, '1' ), true ) : self::pcov_error();
		}
		if ( 'taxonomy' === $type ) {
			$ids = $many ? ( is_array( $value ) ? $value : array( $value ) ) : ( '' === $value ? array() : array( $value ) );
			foreach ( $ids as &$id ) {
				if ( is_string( $id ) && 1 === preg_match( '/\A[1-9][0-9]{0,14}\z/D', $id ) ) {
					$id = (int) $id;
				}
			}
			unset( $id );
			return self::pcov_encode( $native, $field, $many ? $ids : ( $ids[0] ?? '' ) );
		}
		if ( 'date_picker' === $type && is_string( $value ) && '' !== $value ) {
			$date = \DateTimeImmutable::createFromFormat( '!Ymd', $value );
			return $date && $date->format( 'Ymd' ) === $value ? $date->format( 'Y-m-d' ) : self::pcov_error();
		}
		if ( 'time_picker' === $type && is_string( $value ) && '' !== $value && ! ( $field['options']['time']['seconds'] ?? false ) ) {
			$time = \DateTimeImmutable::createFromFormat( '!H:i:s', $value );
			return $time && $time->format( 'H:i:s' ) === $value && '00' === $time->format( 's' ) ? $time->format( 'H:i' ) : self::pcov_error();
		}
		if ( in_array( $type, array( 'number', 'range' ), true ) && ( is_int( $value ) || is_float( $value ) ) ) {
			$value = (string) $value;
		}
		return self::pcov_encode( $native, $field, $value );
	}

	/**
	 * Returns a neutral field error without native value disclosure.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Safe input refusal.
	 */
	private static function pcov_error(): \WP_Error {
		return new \WP_Error( 'pcov_acf_value', __( 'This integration field has an unsupported or invalid value.', 'portalcove' ), array( 'status' => 422 ) );
	}
}
