<?php
/**
 * Bounded JSON request decoding with duplicate-key rejection.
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
 * Rejects ambiguous JSON before domain-specific validation.
 *
 * @since 0.1.0
 */
final class Pcov_RequestJson {
	/**
	 * Decodes one bounded object while preserving typed values.
	 *
	 * @since 0.1.0
	 * @param string $body Unslashed raw UTF-8 request body, at most 262144 bytes.
	 * @return array|\WP_Error Parsed object or a safe invalid-request error.
	 */
	public static function pcov_decode( string $body ): array|\WP_Error {
		if ( '' === $body || strlen( $body ) > 262144 || ! mb_check_encoding( $body, 'UTF-8' ) ) {
			return self::pcov_error();
		}
		try {
			$value = json_decode( $body, true, 48, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING );
		} catch ( \JsonException $error ) {
			return self::pcov_error();
		}
		$offset = 0;
		self::pcov_whitespace( $body, $offset );
		if ( '{' !== ( $body[ $offset ] ?? null ) || ! is_array( $value ) || ! self::pcov_value( $body, $offset ) ) {
			return self::pcov_error();
		}
		self::pcov_whitespace( $body, $offset );
		return strlen( $body ) === $offset ? $value : self::pcov_error();
	}

	/**
	 * Walks already syntax-validated JSON and rejects repeated decoded keys.
	 *
	 * @since 0.1.0
	 * @param string $body Complete validated JSON.
	 * @param int    $offset Current byte offset, advanced through one value.
	 * @return bool Whether this value contains no duplicate object keys.
	 */
	private static function pcov_value( string $body, int &$offset ): bool {
		self::pcov_whitespace( $body, $offset );
		$char = $body[ $offset ];
		if ( '{' === $char ) {
			++$offset;
			self::pcov_whitespace( $body, $offset );
			if ( '}' === $body[ $offset ] ) {
				++$offset;
				return true;
			}
			$seen = array();
			do {
				self::pcov_whitespace( $body, $offset );
				$start = $offset;
				self::pcov_string( $body, $offset );
				$key = json_decode( substr( $body, $start, $offset - $start ), true, 2, JSON_THROW_ON_ERROR );
				if ( array_key_exists( $key, $seen ) ) {
					return false;
				}
				$seen[ $key ] = true;
				self::pcov_whitespace( $body, $offset );
				++$offset;
				if ( ! self::pcov_value( $body, $offset ) ) {
					return false;
				}
				self::pcov_whitespace( $body, $offset );
				$char = $body[ $offset ];
				++$offset;
			} while ( ',' === $char );
			return true;
		}
		if ( '[' === $char ) {
			++$offset;
			self::pcov_whitespace( $body, $offset );
			if ( ']' === $body[ $offset ] ) {
				++$offset;
				return true;
			}
			do {
				if ( ! self::pcov_value( $body, $offset ) ) {
					return false;
				}
				self::pcov_whitespace( $body, $offset );
				$char = $body[ $offset ];
				++$offset;
			} while ( ',' === $char );
			return true;
		}
		if ( '"' === $char ) {
			self::pcov_string( $body, $offset );
			return true;
		}
		$length = strlen( $body );
		while ( $offset < $length && ! str_contains( ",]} \t\r\n", $body[ $offset ] ) ) {
			++$offset;
		}
		return true;
	}

	/**
	 * Advances over one valid quoted JSON token without decoding its contents.
	 *
	 * @since 0.1.0
	 * @param string $body Already validated JSON text.
	 * @param int    $offset Opening-quote position, advanced past its closing quote.
	 */
	private static function pcov_string( string $body, int &$offset ): void {
		++$offset;
		$length = strlen( $body );
		while ( $offset < $length ) {
			$char = $body[ $offset ];
			++$offset;
			if ( '\\' === $char ) {
				++$offset;
			} elseif ( '"' === $char ) {
				return;
			}
		}
	}

	/**
	 * Advances through the four whitespace bytes permitted by JSON.
	 *
	 * @since 0.1.0
	 * @param string $body JSON source.
	 * @param int    $offset Current offset, advanced past whitespace.
	 */
	private static function pcov_whitespace( string $body, int &$offset ): void {
		$length = strlen( $body );
		while ( $offset < $length && str_contains( " \t\r\n", $body[ $offset ] ) ) {
			++$offset;
		}
	}

	/**
	 * Returns a safe request-format failure without echoing submitted values.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Shared structured bad-request error.
	 */
	private static function pcov_error(): \WP_Error {
		return new \WP_Error(
			'pcov_invalid_json',
			__( 'Submit one valid JSON object without repeated field names.', 'portalcove' ),
			array(
				'status'       => 400,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
				'retry_after'  => null,
			)
		);
	}
}
