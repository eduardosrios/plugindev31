<?php
/**
 * Normalizes and compares bounded decimal field values exactly.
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
 * Normalizes and compares bounded decimal field values exactly.
 *
 * @since 0.1.0
 */
final class Pcov_Decimal {

	/**
	 * Normalizes at most eighteen digits and six fractional places.
	 *
	 * @since 0.1.0
	 * @param mixed $value Integer or decimal string.
	 * @return string|\WP_Error Canonical decimal or typed error.
	 */
	public static function pcov_normalize( mixed $value ): string|\WP_Error {
		if ( is_int( $value ) ) {
			$value = (string) $value; }
		if ( ! is_string( $value ) || 1 !== preg_match( '/\A-?[0-9]+(?:\.[0-9]{1,6})?\z/D', $value ) || 18 < strlen( str_replace( array( '-', '.' ), '', $value ) ) ) {
			return Pcov_FormErrors::pcov_field(); }
		$parts    = explode( '.', ltrim( $value, '-' ), 2 );
		$whole    = ltrim( $parts[0], '0' );
		$whole    = '' === $whole ? '0' : $whole;
		$fraction = rtrim( $parts[1] ?? '', '0' );
		$result   = $whole . ( '' === $fraction ? '' : '.' . $fraction );
		return str_starts_with( $value, '-' ) && '0' !== $result ? '-' . $result : $result;
	}

	/**
	 * Compares two canonical decimal values exactly.
	 *
	 * @since 0.1.0
	 * @param string $left Left canonical value.
	 * @param string $right Right canonical value.
	 * @return int Negative, zero or positive ordering.
	 */
	public static function pcov_compare( string $left, string $right ): int {
		$negative = str_starts_with( $left, '-' );
		if ( str_starts_with( $right, '-' ) !== $negative ) {
			return $negative ? -1 : 1; }
		$a      = explode( '.', ltrim( $left, '-' ), 2 );
		$b      = explode( '.', ltrim( $right, '-' ), 2 );
		$result = strlen( $a[0] ) <=> strlen( $b[0] );
		if ( 0 === $result ) {
			$result = strcmp( $a[0], $b[0] ); }
		if ( 0 === $result ) {
			$result = strcmp( str_pad( $a[1] ?? '', 6, '0' ), str_pad( $b[1] ?? '', 6, '0' ) ); }
		return $negative ? -$result : $result;
	}

	/**
	 * Checks an exact decimal step without overflowing native integers.
	 *
	 * @since 0.1.0
	 * @param string $value Canonical value.
	 * @param string $base Canonical lattice origin.
	 * @param string $step Positive canonical step.
	 * @return bool Whether both values share a modular remainder.
	 */
	public static function pcov_on_step( string $value, string $base, string $step ): bool {
		$scale   = max( strlen( explode( '.', $value, 2 )[1] ?? '' ), strlen( explode( '.', $base, 2 )[1] ?? '' ), strlen( explode( '.', $step, 2 )[1] ?? '' ) );
		$divisor = self::pcov_digits( $step, $scale );
		return '0' !== $divisor && self::pcov_remainder( self::pcov_digits( $value, $scale ), $divisor, str_starts_with( $value, '-' ) ) === self::pcov_remainder( self::pcov_digits( $base, $scale ), $divisor, str_starts_with( $base, '-' ) );
	}

	/**
	 * Produces unsigned fixed-scale integer digits.
	 *
	 * @since 0.1.0
	 * @param string $value Canonical decimal.
	 * @param int    $scale Fractional digit count.
	 * @return string Unsigned integer digits.
	 */
	private static function pcov_digits( string $value, int $scale ): string {
		$parts  = explode( '.', ltrim( $value, '-' ), 2 );
		$result = ltrim( $parts[0] . str_pad( $parts[1] ?? '', $scale, '0' ), '0' );
		return '' === $result ? '0' : $result;
	}

	/**
	 * Computes a bounded remainder using decimal digit subtraction.
	 *
	 * @since 0.1.0
	 * @param string $digits Unsigned dividend.
	 * @param string $divisor Positive divisor.
	 * @param bool   $negative Whether dividend is negative.
	 * @return string Nonnegative modular remainder.
	 */
	private static function pcov_remainder( string $digits, string $divisor, bool $negative ): string {
		$result = '0';
		foreach ( str_split( $digits ) as $digit ) {
			$result = ltrim( $result . $digit, '0' );
			$result = '' === $result ? '0' : $result;
			while ( self::pcov_unsigned_compare( $result, $divisor ) >= 0 ) {
				$result = self::pcov_subtract( $result, $divisor ); }
		}
		return $negative && '0' !== $result ? self::pcov_subtract( $divisor, $result ) : $result;
	}

	/**
	 * Subtracts bounded unsigned integer strings.
	 *
	 * @since 0.1.0
	 * @param string $left Greater or equal unsigned digits.
	 * @param string $right Lesser unsigned digits.
	 * @return string Nonnegative difference.
	 */
	private static function pcov_subtract( string $left, string $right ): string {
		$right  = str_pad( $right, strlen( $left ), '0', STR_PAD_LEFT );
		$borrow = 0;
		$result = '';
		for ( $index = strlen( $left ) - 1; $index >= 0; --$index ) {
			$digit  = (int) $left[ $index ] - (int) $right[ $index ] - $borrow;
			$borrow = $digit < 0 ? 1 : 0;
			$result = (string) ( $digit < 0 ? $digit + 10 : $digit ) . $result; }
		$result = ltrim( $result, '0' );
		return '' === $result ? '0' : $result;
	}
	/**
	 * Compares unsigned canonical integer strings without size calls in loops.
	 *
	 * @since 0.1.0
	 * @param string $left Left unsigned digits.
	 * @param string $right Right unsigned digits.
	 * @return int Negative, zero or positive ordering.
	 */
	private static function pcov_unsigned_compare( string $left, string $right ): int {
		$length = strlen( $left ) <=> strlen( $right );
		return 0 === $length ? strcmp( $left, $right ) : $length;
	}
}
