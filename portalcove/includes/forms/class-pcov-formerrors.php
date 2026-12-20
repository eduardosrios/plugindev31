<?php
/**
 * Builds bounded field errors without exposing rejected values.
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
 * Builds bounded field errors without exposing rejected values.
 *
 * @since 0.1.0
 */
final class Pcov_FormErrors {

	/**
	 * Creates the shared safe error envelope.
	 *
	 * @since 0.1.0
	 * @param string $code Machine code.
	 * @param string $message Translated explanation.
	 * @param int    $status Optional HTTP status. Default 422.
	 * @param array  $fields Optional JSON-Pointer error map. Default empty.
	 * @return \WP_Error Safe validation failure.
	 */
	public static function pcov_error( string $code, string $message, int $status = 422, array $fields = array() ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => $fields,
				'operation_id' => null,
				'retry_after'  => null,
			)
		);
	}

	/**
	 * Creates a field failure without echoing input.
	 *
	 * @since 0.1.0
	 * @param string $code Optional error suffix. Default type.
	 * @return \WP_Error Field failure.
	 */
	public static function pcov_field( string $code = 'type' ): \WP_Error {
		$messages = array(
			'required'        => __( 'A value is required.', 'portalcove' ),
			'type'            => __( 'Use the expected value type.', 'portalcove' ),
			'unknown'         => __( 'This field is not available.', 'portalcove' ),
			'read_only'       => __( 'This field cannot be changed here.', 'portalcove' ),
			'inapplicable'    => __( 'This field is not available for this submission.', 'portalcove' ),
			'clear_forbidden' => __( 'This value cannot be cleared here.', 'portalcove' ),
			'option'          => __( 'Choose an available option.', 'portalcove' ),
			'length'          => __( 'Use the allowed number of characters.', 'portalcove' ),
			'range'           => __( 'Use a value within the allowed range.', 'portalcove' ),
			'step'            => __( 'Use an allowed increment.', 'portalcove' ),
			'count'           => __( 'Choose the allowed number of items.', 'portalcove' ),
			'pattern'         => __( 'Use the required format.', 'portalcove' ),
			'date'            => __( 'Use a valid date in the allowed range.', 'portalcove' ),
			'time'            => __( 'Use an allowed time.', 'portalcove' ),
			'asset'           => __( 'Choose an available file.', 'portalcove' ),
			'file_type'       => __( 'Use an allowed file type.', 'portalcove' ),
			'file_size'       => __( 'Use a file within the allowed size.', 'portalcove' ),
			'dimensions'      => __( 'Use an image with the allowed dimensions.', 'portalcove' ),
			'consent'         => __( 'Accept the required terms to continue.', 'portalcove' ),
			'conflict'        => __( 'This item changed. Reload it and try again.', 'portalcove' ),
			'payload_limit'   => __( 'Reduce this input to the allowed size.', 'portalcove' ),
			'confirmation'    => __( 'The confirmation must match.', 'portalcove' ),
			'unavailable'     => __( 'This field is temporarily unavailable. Check its setup and try again.', 'portalcove' ),
			'configuration'   => __( 'This form needs an administrator configuration update.', 'portalcove' ),
		);
		return self::pcov_error( 'pcov_field_' . $code, $messages[ $code ] ?? $messages['type'] );
	}

	/**
	 * Appends a bounded safe field error.
	 *
	 * @since 0.1.0
	 * @param array     $errors Error map modified in place.
	 * @param string    $path Server-generated JSON Pointer.
	 * @param \WP_Error $error Safe field failure.
	 */
	public static function pcov_append( array &$errors, string $path, \WP_Error $error ): void {
		if ( 100 <= count( $errors ) && ! array_key_exists( $path, $errors ) ) {
			return; }
		if ( ! str_starts_with( $error->get_error_code(), 'pcov_field_' ) ) {
			$error = self::pcov_field( 'unavailable' ); }
		$errors[ $path ] ??= array();
		if ( 3 > count( $errors[ $path ] ) ) {
			$errors[ $path ][] = array(
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
			); }
	}
}
