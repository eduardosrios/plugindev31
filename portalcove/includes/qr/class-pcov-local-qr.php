<?php
/**
 * Generates bounded local QR images with the bundled established encoder.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

use PortalCove\Vendor\Qr\chillerlan\QRCode\QRCode;
use PortalCove\Vendor\Qr\chillerlan\QRCode\QROptions;
use PortalCove\Vendor\Qr\chillerlan\QRCode\Output\QRGdImagePNG;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates QR bytes in memory without fetching or retaining any payload.
 *
 * @since 0.1.0
 */
final class Pcov_Local_Qr {
	/**
	 * Existing typed field validator.
	 *
	 * @since 0.1.0
	 * @var Pcov_Validation
	 */
	private Pcov_Validation $pcov_validation;

	/**
	 * Receives the existing pure field validator.
	 *
	 * @since 0.1.0
	 * @param Pcov_Validation $validation Actual selected field validation.
	 */
	public function __construct( Pcov_Validation $validation ) {
		$this->pcov_validation = $validation;
		spl_autoload_register( array( self::class, 'pcov_autoload' ) );
	}

	/**
	 * Loads only the two bundled, namespace-isolated library source trees.
	 *
	 * @since 0.1.0
	 * @param string $library_class Requested library class.
	 * @return void
	 */
	public static function pcov_autoload( string $library_class ): void {
		$prefix = 'PortalCove\\Vendor\\Qr\\chillerlan\\';
		if ( ! str_starts_with( $library_class, $prefix ) ) {
			return;
		}
		$relative = substr( $library_class, strlen( $prefix ) );
		if ( 1 !== preg_match( '/\A(QRCode|Settings)\\\\([A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*)\z/D', $relative, $match ) ) {
			return;
		}
		$package = 'QRCode' === $match[1] ? 'php-qrcode' : 'php-settings-container';
		$path    = dirname( __DIR__, 2 ) . '/vendor/qr/' . $package . '/src/' . str_replace( '\\', '/', $match[2] ) . '.php';
		if ( is_file( $path ) ) {
			require_once $path;
		}
	}

	/**
	 * Encodes the exact configured typed value as data, never as a fetch target.
	 *
	 * The returned string is internal sensitive data for WiFi payloads. It must
	 * never enter progress, journal results, logs or ordinary field attributes.
	 *
	 * @since 0.1.0
	 * @param array $field Actual saved QR field.
	 * @param array $value Current authorized typed value.
	 * @return string|\WP_Error Encoded payload or safe validation refusal.
	 */
	public function pcov_payload( array $field, #[\SensitiveParameter] array $value ): string|\WP_Error {
		$options = $field['options']['qr'] ?? null;
		if ( 'qr' !== ( $field['type'] ?? null ) || ! is_array( $options ) || ! Pcov_FieldShapes::pcov_options( 'qr', $options ) || ( $options['size'] ?? 256 ) < 64 || ( $options['size'] ?? 256 ) > 1024 ) {
			return self::pcov_error( 'pcov_qr_configuration', 422 );
		}
		$normalized = $this->pcov_validation->pcov_normalize( $field, $value, 'final', array() );
		if ( is_wp_error( $normalized ) ) {
			return self::pcov_error( 'pcov_qr_value', 422 );
		}
		$escape  = static fn( string $part ): string => str_replace( array( '\\', ';', ',', ':', "\r\n", "\r", "\n" ), array( '\\\\', '\\;', '\\,', '\\:', '\\n', '\\n', '\\n' ), $part );
		$payload = match ( $normalized['type'] ) {
			'text' => $normalized['text'],
			'url' => $normalized['url'],
			'sms' => 'SMSTO:' . $normalized['phone'] . ':' . $normalized['body'],
			'contact' => "BEGIN:VCARD\nVERSION:3.0\nFN:" . $escape( $normalized['name'] ) . "\nTEL:" . $escape( $normalized['phone'] ?? '' ) . "\nEMAIL:" . $escape( $normalized['email'] ?? '' ) . "\nORG:" . $escape( $normalized['organization'] ?? '' ) . "\nURL:" . $escape( $normalized['url'] ?? '' ) . "\nEND:VCARD",
			'calendar' => "BEGIN:VEVENT\nSUMMARY:" . $escape( $normalized['summary'] ) . "\nDTSTART;TZID=" . $normalized['timezone'] . ':' . str_replace( array( '-', ':' ), '', $normalized['start'] ) . "\nDTEND;TZID=" . $normalized['timezone'] . ':' . str_replace( array( '-', ':' ), '', $normalized['end'] ) . "\nEND:VEVENT",
			'wifi' => 'WIFI:T:' . $normalized['authentication'] . ';S:' . $escape( $normalized['ssid'] ) . ';P:' . $escape( $normalized['password'] ) . ';H:' . ( $normalized['hidden'] ? 'true' : 'false' ) . ';;',
			default => '',
		};
		return '' !== $payload && strlen( $payload ) <= 1024 ? $payload : self::pcov_error( 'pcov_qr_value', 422 );
	}

	/**
	 * Produces a square opaque PNG using integral modules and a four-module margin.
	 *
	 * No payload is written to disk, remote URL, cache, transient or operation.
	 * Dense values that cannot fit the configured size fail visibly.
	 *
	 * @since 0.1.0
	 * @param array $field Actual saved field and bounded image choices.
	 * @param array $value Current authorized typed value.
	 * @return array|\WP_Error Internal PNG bytes, size and nonsecret display text.
	 */
	public function pcov_generate( array $field, #[\SensitiveParameter] array $value ): array|\WP_Error {
		$payload = $this->pcov_payload( $field, $value );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}
		if ( ! extension_loaded( 'gd' ) || ! extension_loaded( 'mbstring' ) ) {
			return self::pcov_error( 'pcov_qr_unavailable', 503 );
		}
		$options = $field['options']['qr'];
		$size    = $options['size'] ?? 256;
		$level   = ob_get_level();
		try {
			$settings = new QROptions(
				array(
					'outputInterface'  => QRGdImagePNG::class,
					'outputBase64'     => false,
					'returnResource'   => true,
					'addQuietzone'     => true,
					'quietzoneSize'    => 4,
					'imageTransparent' => false,
					'eccLevel'         => $options['error_correction'] ?? 'M',
					'scale'            => 1,
				)
			);
			$encoder  = ( new QRCode( $settings ) )->addByteSegment( $payload );
			$matrix   = $encoder->getQRMatrix();
			$modules  = $matrix->getSize();
			if ( $modules > $size ) {
				return self::pcov_error( 'pcov_qr_size', 422 );
			}
			$settings->scale = max( 1, intdiv( $size, $modules ) );
			$image           = $encoder->renderMatrix( $matrix );
			if ( ! $image instanceof \GdImage ) {
				return self::pcov_error( 'pcov_qr_unavailable', 503 );
			}
			$square = imagecreatetruecolor( $size, $size );
			if ( false === $square ) {
				return self::pcov_error( 'pcov_qr_unavailable', 503 );
			}
			$white  = imagecolorallocate( $square, 255, 255, 255 );
			$width  = imagesx( $image );
			$offset = intdiv( $size - $width, 2 );
			if ( false === $white || ! imagefill( $square, 0, 0, $white ) || ! imagecopy( $square, $image, $offset, $offset, 0, 0, $width, $width ) ) {
				return self::pcov_error( 'pcov_qr_unavailable', 503 );
			}
			ob_start();
			$written = imagepng( $square );
			$png     = ob_get_clean();
			if ( ! $written || ! is_string( $png ) || strlen( $png ) > 262144 || ! str_starts_with( $png, "\x89PNG\r\n\x1a\n" ) ) {
				return self::pcov_error( 'pcov_qr_unavailable', 503 );
			}
			return array(
				'png'     => $png,
				'size'    => $size,
				'display' => 'wifi' === $value['type'] ? $value['ssid'] : $payload,
			);
		} catch ( \Throwable $exception ) {
			return self::pcov_error( 'pcov_qr_unavailable', 503 );
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	/**
	 * Creates a safe error without payload bytes or exception details.
	 *
	 * @since 0.1.0
	 * @param string $code Finite QR error.
	 * @param int    $status Actual failure status.
	 * @return \WP_Error Safe customer refusal.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This QR code could not be displayed. Check its selected value and image size.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => 503 === $status,
			)
		);
	}
}
