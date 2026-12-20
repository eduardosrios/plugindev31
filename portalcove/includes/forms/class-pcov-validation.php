<?php
/**
 * Normalizes all selected field families without domain effects.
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
 * Normalizes all selected field families without domain effects.
 *
 * @since 0.1.0
 */
final class Pcov_Validation {
	/**
	 * Scoped taxonomy and static choice resolver.
	 *
	 * @since 0.1.0
	 * @var Pcov_TaxonomyFields
	 */
	private Pcov_TaxonomyFields $pcov_choices;

	/**
	 * Concrete asset service, wired after construction.
	 *
	 * @since 0.1.0
	 * @var Pcov_AssetService|null
	 */
	private ?Pcov_AssetService $pcov_assets = null;
	/**
	 * Strict saved-field rich media validation, wired with the actual asset service.
	 *
	 * @since 0.1.0
	 * @var Pcov_RichMedia|null
	 */
	private ?Pcov_RichMedia $pcov_rich_media = null;

	/**
	 * Receives the scoped choice resolver.
	 *
	 * @since 0.1.0
	 * @param Pcov_TaxonomyFields $choices Shared-policy choice resolver.
	 */
	public function __construct( Pcov_TaxonomyFields $choices ) {
		$this->pcov_choices = $choices;
	}

	/**
	 * Wires the concrete asset resolver after the real dependency cycle.
	 *
	 * @since 0.1.0
	 * @param Pcov_AssetService $assets Root-owned asset service.
	 */
	public function pcov_set_asset_service( Pcov_AssetService $assets ): void {
		$this->pcov_assets = $assets;
	}

	/**
	 * Wires exact saved-field marker validation without a generic service locator.
	 *
	 * @since 0.1.0
	 * @param Pcov_RichMedia $rich_media Actual current form and asset authority.
	 * @return void
	 */
	public function pcov_set_rich_media( Pcov_RichMedia $rich_media ): void {
		$this->pcov_rich_media = $rich_media;
	}

	/**
	 * Normalizes a selected field value without performing domain effects.
	 *
	 * @since 0.1.0
	 * @param array  $field Trusted compiled field.
	 * @param mixed  $value Already unslashed typed input.
	 * @param string $mode Draft or final mode.
	 * @param array  $context Internal actor/form/target/baseline maps.
	 * @return mixed Normalized value or WP_Error.
	 */
	public function pcov_normalize( array $field, mixed $value, string $mode, array $context ): mixed {
		$type    = $field['type'];
		$options = $field['options'][ $type ];
		$family  = Pcov_FieldTypes::pcov_catalog()[ $type ];
		if ( null === $value ) {
			return Pcov_FormErrors::pcov_field(); }
		if ( in_array( $family, array( 'choice_one', 'choice_many' ), true ) ) {
			return $this->pcov_choices->pcov_validate( $field, $value, $context, $mode ); }
		if ( in_array( $type, array( 'repeat', 'table' ), true ) ) {
			return $this->pcov_rows( $field, $value, $mode, $context ); }
		if ( 'assets' === $family || 'signature' === $type ) {
			return $this->pcov_asset_values( $field, $value, $context ); }
		if ( 'decimal' === $family ) {
			$result = Pcov_Decimal::pcov_normalize( $value );
			if ( is_wp_error( $result ) ) {
				return $result; }
			if ( strlen( explode( '.', $result, 2 )[1] ?? '' ) > ( $options['scale'] ?? 6 ) ) {
				return Pcov_FormErrors::pcov_field( 'step' ); }
			foreach ( array( 'min', 'max' ) as $bound ) {
				if ( array_key_exists( $bound, $options ) ) {
					$limit = Pcov_Decimal::pcov_normalize( $options[ $bound ] );
					if ( is_wp_error( $limit ) ) {
						return Pcov_FormErrors::pcov_field( 'configuration' );
					} $comparison = Pcov_Decimal::pcov_compare( $result, $limit );
					if ( ( 'min' === $bound && $comparison < 0 ) || ( 'max' === $bound && $comparison > 0 ) ) {
						return Pcov_FormErrors::pcov_field( 'range' ); }
				}
			}
			if ( isset( $options['step'] ) ) {
				$step = Pcov_Decimal::pcov_normalize( $options['step'] );
				$base = Pcov_Decimal::pcov_normalize( $options['min'] ?? '0' );
				if ( is_wp_error( $step ) || is_wp_error( $base ) || Pcov_Decimal::pcov_compare( $step, '0' ) <= 0 ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} if ( ! Pcov_Decimal::pcov_on_step( $result, $base, $step ) ) {
					return Pcov_FormErrors::pcov_field( 'step' ); }
			}
			return $result;
		}
		if ( 'rating' === $type || 'pricing_quantity' === $type ) {
			$maximum = 'rating' === $type ? 10 : 1000000;
			if ( ! is_int( $value ) || $value < ( $options['min'] ?? ( 'rating' === $type ? 1 : 0 ) ) || $value > min( $maximum, $options['max'] ?? ( 'rating' === $type ? 5 : $maximum ) ) ) {
				return Pcov_FormErrors::pcov_field( 'range' );
			} return $value; }
		if ( in_array( $type, array( 'checkbox', 'terms' ), true ) ) {
			if ( ! is_bool( $value ) ) {
				return Pcov_FormErrors::pcov_field();
			} return $value; }
		if ( 'address' === $type ) {
			return $this->pcov_address( $value, $options, $mode ); }
		if ( 'map' === $type || 'embed' === $type || 'qr' === $type || 'captcha' === $type || 'math_captcha' === $type || 'pricing_choice' === $type ) {
			return $this->pcov_special( $field, $value, $mode ); }
		if ( in_array( $type, array( 'hidden', 'pricing_total' ), true ) ) {
			return Pcov_FormErrors::pcov_field( 'read_only' ); }
		if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
			return Pcov_FormErrors::pcov_field(); }
		if ( 'password' === $type ) {
			if ( strlen( $value ) > min( 1024, $options['max_length'] ?? 1024 ) || ( 'final' === $mode && '' !== $value && mb_strlen( $value, 'UTF-8' ) < ( $options['min_length'] ?? 0 ) ) ) {
				return Pcov_FormErrors::pcov_field( 'length' );
			} return $value; }
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		if ( 'rich_html' === $family ) {
			$value = $this->pcov_rich_value( $field, $value, $context );
			if ( is_wp_error( $value ) ) {
				return $value; }
		}
		if ( true === ( $options['trim'] ?? false ) ) {
			$value = trim( $value ); }
		$length = mb_strlen( 'rich_html' === $family ? wp_strip_all_tags( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : $value, 'UTF-8' );
		$hard   = 'rich_html' === $family ? 1048576 : 262144;
		if ( strlen( $value ) > $hard || $length > min( 'rich_html' === $family ? 262144 : 65535, $options['max_length'] ?? ( 'rich_html' === $family ? 262144 : 65535 ) ) || ( 'final' === $mode && $length < ( $options['min_length'] ?? 0 ) ) ) {
			return Pcov_FormErrors::pcov_field( 'length' ); }
		if ( in_array( $family, array( 'date', 'time' ), true ) ) {
			return $this->pcov_temporal( $type, $value, $options ); }
		if ( in_array( $type, array( 'email', 'secondary_email' ), true ) ) {
			$value = trim( $value );
			if ( '' !== $value && ( 254 < strlen( $value ) || false === is_email( $value ) ) ) {
				return Pcov_FormErrors::pcov_field( 'pattern' ); }
		}
		if ( 'url' === $type ) {
			$value = $this->pcov_url( $value );
			if ( is_wp_error( $value ) ) {
				return $value; }
		}
		if ( 'country' === $type ) {
			return $this->pcov_country( $value, $options['allow'] ?? array(), $options['deny'] ?? array() ); }
		if ( 'color' === $type && '' !== $value ) {
			if ( 1 !== preg_match( '/\A#[0-9a-fA-F]{6}\z/D', $value ) || ( false === ( $options['allow_custom'] ?? true ) && ! in_array( strtolower( $value ), array_map( 'strtolower', $options['palette'] ?? array() ), true ) ) ) {
				return Pcov_FormErrors::pcov_field( 'pattern' );
			} $value = strtolower( $value ); }
		$pattern = $this->pcov_pattern( $value, $options );
		return is_wp_error( $pattern ) ? $pattern : $value;
	}

	/**
	 * Validates private markers before sanitization and retains only canonical current references.
	 *
	 * @since 0.1.0
	 * @param array  $field Current saved rich field.
	 * @param string $value Original unslashed bounded rich HTML.
	 * @param array  $context Current actor, saved form and actual target.
	 * @return string|\WP_Error Safe rich HTML or an effect-free field refusal.
	 */
	private function pcov_rich_value( array $field, string $value, array $context ): string|\WP_Error {
		if ( strlen( $value ) > 1048576 ) {
			return Pcov_FormErrors::pcov_field( 'length' ); }
		$tokens = new \WP_HTML_Tag_Processor( $value );
		while ( $tokens->next_tag() ) {
			foreach ( array( 'src', 'srcset', 'href', 'poster', 'data' ) as $attribute ) {
				$url = $tokens->get_attribute( $attribute );
				if ( is_string( $url ) && ( 1 === preg_match( '/(?:\A|[\s,])(?:blob|data):/i', $url ) || str_contains( rawurldecode( $url ), '/portalcove/v1/media/preview' ) ) ) {
					return Pcov_FormErrors::pcov_field( 'asset' ); }
			}
		}
		if ( ! str_contains( $value, 'pcov-private-media' ) && ! str_contains( $value, 'data-pcov-asset-' ) && ! str_contains( $value, 'data-pcov-media-' ) ) {
			return wp_kses_post( $value ); }
		if ( null === $this->pcov_rich_media ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$parsed = $this->pcov_rich_media->pcov_parse( $value );
		if ( is_wp_error( $parsed ) ) {
			return $parsed; }
		if ( ! $parsed ) {
			return wp_kses_post( $value ); }
		if ( true !== ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) || ( ( $field['read_only'] ?? false ) && ! ( $context['baseline_validation'] ?? false ) ) ) {
			return Pcov_FormErrors::pcov_field( 'read_only' ); }
		$validated = $this->pcov_rich_media->pcov_validate( $context['actor'], $context['form'], $context['target'], $field['id'], $value, $context['native_context'] ?? array() );
		if ( is_wp_error( $validated ) ) {
			return $validated; }
		$result = '';
		$cursor = 0;
		foreach ( $validated['markers'] as $marker ) {
			$placeholder = $this->pcov_rich_media->pcov_placeholder( $marker['asset_ref'], $marker['kind'], $marker['alt'] );
			if ( is_wp_error( $placeholder ) ) {
				return $placeholder;
			} $result .= substr( $value, $cursor, $marker['offset'] - $cursor ) . $placeholder;
			$cursor    = $marker['offset'] + $marker['length']; }
		$result  = wp_kses_post( $result . substr( $value, $cursor ) );
		$checked = $this->pcov_rich_media->pcov_parse( $result );
		return is_wp_error( $checked ) ? $checked : $result;
	}

	/**
	 * Applies finite presets and a bounded regular subset for owner patterns.
	 *
	 * @since 0.1.0
	 * @param string $value Text value.
	 * @param array  $options Trusted validation options.
	 * @return bool|\WP_Error True or safe format/configuration failure.
	 */
	private function pcov_pattern( string $value, array $options ): bool|\WP_Error {
		$presets = array(
			'none'                => '',
			'letters'             => '[\p{L}\p{M}]+',
			'alphanumeric'        => '[\p{L}\p{M}\p{N}]+',
			'digits'              => '[0-9]+',
			'international_phone' => '\+[1-9][0-9]{6,14}',
			'hex_color'           => '#[0-9A-Fa-f]{6}',
			'postal_code'         => '[\p{L}\p{N} -]{1,20}',
			'slug'                => '[a-z0-9]+(?:[-_][a-z0-9]+)*',
		);
		$preset  = $options['pattern_preset'] ?? 'none';
		if ( ! is_string( $preset ) || ! array_key_exists( $preset, $presets ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$custom = $options['custom_pattern'] ?? '';
		if ( ! is_string( $custom ) || ! $this->pcov_pattern_valid( $custom ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$patterns = array_filter( array( $presets[ $preset ], $custom ), static fn( $pattern ) => '' !== $pattern );
		foreach ( $patterns as $pattern ) {
			if ( 8192 < mb_strlen( $value, 'UTF-8' ) ) {
				return Pcov_FormErrors::pcov_field( 'length' ); }
			$matched = preg_match( '~(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=100)\A(?:' . $pattern . ')\z~uD', $value );
			if ( false === $matched ) {
				return Pcov_FormErrors::pcov_field( 'configuration' ); }
			if ( '' !== $value && 1 !== $matched ) {
				$message = wp_strip_all_tags( $options['custom_message'] ?? '' );
				return '' !== trim( $message ) ? Pcov_FormErrors::pcov_error( 'pcov_field_pattern', $message ) : Pcov_FormErrors::pcov_field( 'pattern' ); }
		}
		return true;
	}

	/**
	 * Validates a safe absolute link without fetching it.
	 *
	 * @since 0.1.0
	 * @param string $value Submitted URL.
	 * @return string|\WP_Error Safe URL or failure.
	 */
	private function pcov_url( string $value ): string|\WP_Error {
		if ( '' === $value ) {
			return ''; }
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'https', 'http' ), true ) || ! isset( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || 2048 < strlen( $value ) || 1 === preg_match( '/[\x00-\x20\x7f]/', $value ) ) {
			return Pcov_FormErrors::pcov_field( 'pattern' ); }
		$result = esc_url_raw( $value, array( 'http', 'https' ) );
		return '' !== $result ? $result : Pcov_FormErrors::pcov_field( 'pattern' );
	}

	/**
	 * Validates exact dates and times in the site timezone.
	 *
	 * @since 0.1.0
	 * @param string $type Declared temporal type.
	 * @param string $value Input string.
	 * @param array  $options Trusted range/format options.
	 * @return string|\WP_Error Canonical date/time or failure.
	 */
	private function pcov_temporal( string $type, string $value, array $options ): string|\WP_Error {
		if ( '' === $value ) {
			return ''; }
		$time   = 'time' === $type;
		$format = $time ? ( true === ( $options['seconds'] ?? false ) ? 'H:i:s' : 'H:i' ) : 'Y-m-d';
		$date   = \DateTimeImmutable::createFromFormat( '!' . $format, $value, wp_timezone() );
		if ( false === $date || $date->format( $format ) !== $value ) {
			return Pcov_FormErrors::pcov_field( $time ? 'time' : 'date' ); }
		if ( 'date_of_birth' === $type && $value > current_datetime()->format( 'Y-m-d' ) ) {
			return Pcov_FormErrors::pcov_field( 'date' ); }
		foreach ( array( 'min', 'max' ) as $bound ) {
			$key = $bound . ( $time ? '_time' : '_date' );
			if ( isset( $options[ $key ] ) ) {
				$limit = $options[ $key ];
				if ( 'today' === $limit && ! $time ) {
					$limit = current_datetime()->format( 'Y-m-d' );
				} $parsed = is_string( $limit ) ? \DateTimeImmutable::createFromFormat( '!' . $format, $limit, wp_timezone() ) : false;
				if ( false === $parsed || $parsed->format( $format ) !== $limit ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} if ( ( 'min' === $bound && $value < $limit ) || ( 'max' === $bound && $value > $limit ) ) {
					return Pcov_FormErrors::pcov_field( $time ? 'time' : 'date' ); }
			}
		}
		if ( $time && isset( $options['interval_minutes'] ) ) {
			$interval = $options['interval_minutes'];
			if ( ! is_int( $interval ) || $interval < 1 || $interval > 1440 ) {
				return Pcov_FormErrors::pcov_field( 'configuration' );
			} $seconds = (int) $date->format( 'H' ) * 3600 + (int) $date->format( 'i' ) * 60 + (int) $date->format( 's' );
			if ( 0 !== $seconds % ( $interval * 60 ) ) {
				return Pcov_FormErrors::pcov_field( 'step' ); }
		}
		return $value;
	}

	/**
	 * Validates an ISO country using local ICU region data.
	 *
	 * @since 0.1.0
	 * @param string $value Country code or empty.
	 * @param array  $allow Configured include codes.
	 * @param array  $deny Configured excluded codes.
	 * @return string|\WP_Error Uppercase country or failure.
	 */
	private function pcov_country( string $value, array $allow, array $deny ): string|\WP_Error {
		if ( '' === $value ) {
			return '';
		} $value = strtoupper( $value );
		if ( 1 !== preg_match( '/\A[A-Z]{2}\z/D', $value ) || ( array() !== $allow && ! in_array( $value, $allow, true ) ) || in_array( $value, $deny, true ) ) {
			return Pcov_FormErrors::pcov_field( 'option' ); }
		if ( ! class_exists( '\ResourceBundle' ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$bundle    = \ResourceBundle::create( 'en', 'ICUDATA-region' );
		$countries = null === $bundle ? null : $bundle->get( 'Countries' );
		return null !== $countries && is_string( $countries->get( $value ) ) ? $value : Pcov_FormErrors::pcov_field( 'option' );
	}

	/**
	 * Normalizes declared address parts without accepting arbitrary members.
	 *
	 * @since 0.1.0
	 * @param mixed  $value Structured address.
	 * @param array  $options Trusted address options.
	 * @param string $mode Draft or final.
	 * @return array|\WP_Error Address or field failure.
	 */
	private function pcov_address( mixed $value, array $options, string $mode ): array|\WP_Error {
		$keys = array( 'line1', 'line2', 'city', 'state', 'postal_code', 'country' );
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), $keys ) || 4096 < strlen( wp_json_encode( $value ) ) ) {
			return Pcov_FormErrors::pcov_field(); }
		$result = array();
		foreach ( $keys as $key ) {
			$part = $value[ $key ] ?? '';
			if ( ! is_string( $part ) || 255 < mb_strlen( $part, 'UTF-8' ) || 1 !== preg_match( '//u', $part ) ) {
				return Pcov_FormErrors::pcov_field();
			} $result[ $key ] = trim( $part );
			if ( 'final' === $mode && in_array( $key, $options['required_parts'] ?? array(), true ) && '' === $result[ $key ] ) {
				return Pcov_FormErrors::pcov_field( 'required' ); }
		}
		$country = $this->pcov_country( $result['country'], $options['country_allow'] ?? array(), $options['country_deny'] ?? array() );
		if ( is_wp_error( $country ) ) {
			return $country;
		} $result['country'] = $country;
		return $result;
	}

	/**
	 * Validates typed rows and retains omitted existing cells.
	 *
	 * @since 0.1.0
	 * @param array  $field Repeat/table field.
	 * @param mixed  $value Complete intended row list.
	 * @param string $mode Draft or final.
	 * @param array  $context Authorized baseline and compiled schema.
	 * @return array|\WP_Error Normalized rows or indexed field errors.
	 */
	private function pcov_rows( array $field, mixed $value, string $mode, array $context ): array|\WP_Error {
		$options = $field['options'][ $field['type'] ];
		if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > min( 100, $options['max_rows'] ?? 100 ) || ( 'final' === $mode && count( $value ) < ( $options['min_rows'] ?? 0 ) ) ) {
			return Pcov_FormErrors::pcov_field( 'count' ); }
		$baseline_only = true === ( $context['baseline_validation'] ?? false );
		$baseline      = array();
		foreach ( $context['baseline'][ $field['id'] ] ?? array() as $row ) {
			if ( is_array( $row ) && is_string( $row['row_id'] ?? null ) ) {
				$baseline[ $row['row_id'] ] = $row['values'] ?? array(); }
		}
		$children = $options[ 'repeat' === $field['type'] ? 'children' : 'columns' ];
		$map      = array();
		foreach ( $children as $child ) {
			$map[ $child['id'] ] = $child; }
		$result = array();
		$seen   = array();
		$errors = array();
		foreach ( $value as $index => $row ) {
			$path = '/values/' . $field['id'] . '/' . $index;
			if ( ! is_array( $row ) || ! array_key_exists( 'row_id', $row ) || ! is_array( $row['values'] ?? null ) || array_diff( array_keys( $row ), array( 'row_id', 'values', 'clear_fields' ) ) || ! is_array( $row['clear_fields'] ?? array() ) || ! array_is_list( $row['clear_fields'] ?? array() ) || count( $row['clear_fields'] ?? array() ) !== count( array_filter( $row['clear_fields'] ?? array(), 'is_string' ) ) || count( $row['clear_fields'] ?? array() ) !== count( array_unique( $row['clear_fields'] ?? array(), SORT_REGULAR ) ) || array_diff( array_keys( $row['values'] ), array_keys( $map ) ) || array_diff( $row['clear_fields'] ?? array(), array_keys( $map ) ) || array_intersect( array_keys( $row['values'] ), $row['clear_fields'] ?? array() ) ) {
				Pcov_FormErrors::pcov_append( $errors, $path, Pcov_FormErrors::pcov_field() );
				continue; }
			$id = $row['row_id'];
			if ( null !== $id && ( ! is_string( $id ) || ! array_key_exists( $id, $baseline ) || isset( $seen[ $id ] ) ) ) {
				Pcov_FormErrors::pcov_append( $errors, $path, Pcov_FormErrors::pcov_field( 'conflict' ) );
				continue; }
			if ( null === $id ) {
				$id = wp_generate_uuid4();
			} $seen[ $id ] = true;
			$effective     = $baseline[ $id ] ?? array();
			$available     = array();
			$normalized    = array();
			foreach ( $context['compiled']['order'] as $child_id ) {
				if ( ! isset( $map[ $child_id ] ) ) {
					continue;
				} $child    = $map[ $child_id ];
				$present    = array_key_exists( $child_id, $row['values'] );
				$clear      = in_array( $child_id, $row['clear_fields'] ?? array(), true );
				$allowed    = in_array( $child_id, $context['allowed_fields'], true ) && Pcov_Applicability::pcov_visible( $child, $context['actor'], $context['collection_context'] );
				$applicable = $allowed && Pcov_Applicability::pcov_evaluate( $child['condition'], $context['effective'], $context['available'], $context['compiled']['fields'], $effective, $available );
				if ( ! $applicable ) {
					unset( $effective[ $child_id ] );
					if ( ( $present || $clear ) && ! $baseline_only ) {
								Pcov_FormErrors::pcov_append( $errors, $path . '/values/' . $child_id, Pcov_FormErrors::pcov_field( 'inapplicable' ) );
					} continue; }
				$available[ $child_id ] = true;
				if ( ( $child['read_only'] || $child['hidden'] || 'hidden' === $child['type'] ) && ( $present || $clear ) && ! $baseline_only ) {
					Pcov_FormErrors::pcov_append( $errors, $path . '/values/' . $child_id, Pcov_FormErrors::pcov_field( 'read_only' ) );
					continue; }
				if ( $clear ) {
					unset( $effective[ $child_id ] ); } elseif ( $present ) {
								$child_context             = $context;
								$child_context['baseline'] = $baseline[ $id ] ?? array();
								$checked                   = $this->pcov_normalize( $child, $row['values'][ $child_id ], $mode, $child_context );
					if ( is_wp_error( $checked ) ) {
						Pcov_FormErrors::pcov_append( $errors, $path . '/values/' . $child_id, $checked );
						continue;
					} $effective[ $child_id ] = $checked; } elseif ( null === $row['row_id'] ) {
						$default = ( new Pcov_Defaults() )->pcov_resolve( $child, $context['actor'], $context['target'], $context['query'] ?? array() );
						if ( is_wp_error( $default ) ) {
							Pcov_FormErrors::pcov_append( $errors, $path . '/values/' . $child_id, $default );
							continue;
						} if ( $default['exists'] ) {
							$checked = 'hidden' === $child['type'] ? $this->pcov_server_value( $child, $default['value'] ) : $this->pcov_normalize( $child, $default['value'], $mode, $context );
							if ( is_wp_error( $checked ) ) {
								Pcov_FormErrors::pcov_append( $errors, $path . '/values/' . $child_id, $checked );
								continue;
							} $effective[ $child_id ] = $checked; }
					}
					if ( 'final' === $mode && $child['required'] && ( ! array_key_exists( $child_id, $effective ) || Pcov_FieldTypes::pcov_blank( $effective[ $child_id ] ) ) ) {
						Pcov_FormErrors::pcov_append( $errors, $path . '/values/' . $child_id, Pcov_FormErrors::pcov_field( 'required' ) ); }
					if ( array_key_exists( $child_id, $effective ) && ! ( 'draft' === $mode && Pcov_FieldTypes::pcov_secret( $child ) ) ) {
						$normalized[ $child_id ] = $effective[ $child_id ]; }
			}
			$result[] = array(
				'row_id' => $id,
				'values' => $normalized,
			);
		}
		return array() === $errors ? $result : Pcov_FormErrors::pcov_error( 'pcov_form_invalid', __( 'Check the highlighted fields.', 'portalcove' ), 422, $errors );
	}

	/**
	 * Resolves real scoped assets without binding or promoting them.
	 *
	 * @since 0.1.0
	 * @param array $field Media/signature field.
	 * @param mixed $value Typed asset references.
	 * @param array $context Trusted actor/form/target.
	 * @return array|\WP_Error Normalized references or real resolver failure.
	 */
	private function pcov_asset_values( array $field, mixed $value, array $context ): array|\WP_Error {
		$signature = 'signature' === $field['type'];
		$options   = $field['options'][ $field['type'] ];
		$items     = $signature ? array( $value ) : $value;
		$maximum   = in_array( $field['type'], array( 'signature', 'image', 'avatar', 'profile_photo', 'cover_photo' ), true ) ? 1 : min( 100, $options['max_items'] ?? 100 );
		if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) > $maximum ) {
			return Pcov_FormErrors::pcov_field( 'count' ); }
		if ( array() === $items ) {
			return array(); }
		if ( null === $this->pcov_assets ) {
			return Pcov_FormErrors::pcov_error( 'pcov_asset_unavailable', __( 'File processing is not available yet. Try again after setup.', 'portalcove' ), 503 ); }
		$result = array();
		$seen   = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! is_array( $item['asset_ref'] ?? null ) || array_diff( array_keys( $item ), array( 'asset_ref', 'metadata', 'presentation', 'featured' ) ) ) {
				return Pcov_FormErrors::pcov_field( 'asset' ); }
			$ref = $item['asset_ref'];
			if ( array_diff( array_keys( $ref ), array( 'kind', 'id', 'revision' ) ) || ! in_array( $ref['kind'] ?? null, array( 'attachment', 'private_asset' ), true ) || ! is_int( $ref['id'] ?? null ) || $ref['id'] < 1 || $ref['id'] > 9007199254740991 || ! array_key_exists( 'revision', $ref ) || ( null !== $ref['revision'] && ( ! is_int( $ref['revision'] ) || $ref['revision'] < 1 || $ref['revision'] > 9007199254740991 ) ) || isset( $seen[ $ref['kind'] . ':' . $ref['id'] ] ) ) {
				return Pcov_FormErrors::pcov_field( 'asset' ); }
			$seen[ $ref['kind'] . ':' . $ref['id'] ] = true;
			$descriptor                              = ( array() !== ( $context['native_context'] ?? array() ) && $this->pcov_assets instanceof Pcov_WordPressAssetService ? $this->pcov_assets->pcov_resolve_backend( $context['actor'], $context['form'], $context['target'], $ref, $context['native_context'] ) : $this->pcov_assets->pcov_resolve( $context['actor'], $context['form'], $context['target'], $ref ) );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor; }
			if ( 'attachment' === $ref['kind'] && 'own' === ( $options['library_scope'] ?? 'own' ) && ( ! is_int( $context['actor']['user_id'] ?? null ) || ( $descriptor['owner_user_id'] ?? null ) !== $context['actor']['user_id'] ) ) {
				return Pcov_FormErrors::pcov_field( 'asset' );
			}
			$mime  = $descriptor['mime'] ?? null;
			$bytes = $descriptor['bytes'] ?? null;
			if ( ! is_string( $mime ) || ! is_int( $bytes ) || $bytes < 0 || ! in_array( $descriptor['state'] ?? null, array( 'complete', 'bound', 'promoted' ), true ) ) {
				return Pcov_FormErrors::pcov_field( 'asset' ); }
			$allowed = $options['allowed_mime'] ?? array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf', 'text/plain', 'audio/mpeg', 'video/mp4' );
			if ( ! in_array( $mime, $allowed, true ) || ! in_array( $mime, array_values( get_allowed_mime_types() ), true ) || ( in_array( $field['type'], array( 'image', 'avatar', 'profile_photo', 'cover_photo', 'signature' ), true ) && ( ! str_starts_with( $mime, 'image/' ) || 'image/svg+xml' === $mime ) ) || ( 'audio' === $field['type'] && ! str_starts_with( $mime, 'audio/' ) ) || ( 'video' === $field['type'] && ! str_starts_with( $mime, 'video/' ) ) ) {
				return Pcov_FormErrors::pcov_field( 'file_type' ); }
			if ( $bytes > min( 67108864, wp_max_upload_size(), $options['max_bytes'] ?? 67108864 ) ) {
				return Pcov_FormErrors::pcov_field( 'file_size' ); }
			$dimensions = 'attachment' === $ref['kind'] ? wp_get_attachment_metadata( $ref['id'] ) : $descriptor;
			foreach ( array( 'width', 'height' ) as $dimension ) {
				foreach ( array( 'min', 'max' ) as $bound ) {
					$key = $bound . '_' . $dimension;
					if ( isset( $options[ $key ] ) && ( ! is_array( $dimensions ) || ! is_int( $dimensions[ $dimension ] ?? null ) || ( 'min' === $bound && $dimensions[ $dimension ] < $options[ $key ] ) || ( 'max' === $bound && $dimensions[ $dimension ] > $options[ $key ] ) ) ) {
						return Pcov_FormErrors::pcov_field( 'dimensions' ); }
				}
			}
			if ( $signature && ( 'private_asset' !== $ref['kind'] || 'image/png' !== $mime || 'signature' !== ( $descriptor['purpose'] ?? null ) || $bytes > 2097152 ) ) {
				return Pcov_FormErrors::pcov_field( 'asset' ); }
			$normalized = array( 'asset_ref' => $descriptor['asset'] ?? $ref );
			if ( isset( $item['metadata'] ) ) {
				if ( ! is_array( $item['metadata'] ) || array_diff( array_keys( $item['metadata'] ), $options['metadata'] ?? array() ) ) {
					return Pcov_FormErrors::pcov_field();
				} foreach ( $item['metadata'] as $key => $text ) {
					if ( ! is_string( $text ) || 1 !== preg_match( '//u', $text ) || mb_strlen( $text, 'UTF-8' ) > ( 'title' === $key ? 255 : ( 'alt' === $key ? 2048 : 65535 ) ) ) {
						return Pcov_FormErrors::pcov_field( 'length' );
					}
				} $normalized['metadata'] = $item['metadata']; }
			if ( isset( $item['presentation'] ) ) {
				$presentation = $item['presentation'];
				if ( ! is_array( $presentation ) || array_diff( array_keys( $presentation ), array( 'alignment', 'link', 'size', 'custom_url' ) ) || ! in_array( $presentation['alignment'] ?? 'none', array( 'none', 'left', 'center', 'right' ), true ) || ! in_array( $presentation['link'] ?? 'none', array( 'none', 'media', 'attachment', 'custom_url' ), true ) || ! in_array( $presentation['size'] ?? 'medium', array( 'full', 'large', 'medium', 'thumbnail' ), true ) ) {
					return Pcov_FormErrors::pcov_field();
				} if ( isset( $presentation['custom_url'] ) || 'custom_url' === ( $presentation['link'] ?? null ) ) {
					$url = is_string( $presentation['custom_url'] ?? null ) ? $this->pcov_url( $presentation['custom_url'] ) : Pcov_FormErrors::pcov_field();
					if ( is_wp_error( $url ) ) {
						return $url;
					} $presentation['custom_url'] = $url;
				} $normalized['presentation'] = $presentation; }
			if ( array_key_exists( 'featured', $item ) ) {
				if ( ! is_bool( $item['featured'] ) || 'explicit_choice' !== ( $options['featured'] ?? 'none' ) || ( $item['featured'] && ! str_starts_with( $mime, 'image/' ) ) ) {
					return Pcov_FormErrors::pcov_field();
				} $normalized['featured'] = $item['featured']; }
			$result[] = $normalized;
		}
		if ( ! $signature && 'first' === ( $options['featured'] ?? 'none' ) && isset( $result[0] ) ) {
			$result[0]['featured'] = true; }
		return $signature ? $result[0] : $result;
	}

	/**
	 * Validates structured location, pricing, QR and transient guard values.
	 *
	 * @since 0.1.0
	 * @param array  $field Trusted selected field.
	 * @param mixed  $value Typed submitted value.
	 * @param string $mode Draft or final.
	 * @return mixed Validated structured value or WP_Error.
	 */
	private function pcov_special( array $field, mixed $value, string $mode ): mixed {
		$type    = $field['type'];
		$options = $field['options'][ $type ];
		if ( 'pricing_choice' === $type ) {
			$many  = 'many' === ( $options['selection'] ?? 'one' );
			$items = $many ? $value : array( $value );
			if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) > min( 2000, $options['max_items'] ?? 2000 ) || ( 'final' === $mode && count( $items ) < ( $options['min_items'] ?? 0 ) ) ) {
				return Pcov_FormErrors::pcov_field( 'count' );
			} $ids = array_column( $options['price_options'] ?? array(), 'id' );
			$seen  = array();
			foreach ( $items as $item ) {
				if ( ! is_string( $item ) || ( '' !== $item && ! in_array( $item, $ids, true ) ) || isset( $seen[ $item ] ) ) {
					return Pcov_FormErrors::pcov_field( 'option' );
				} $seen[ $item ] = true;
			} return $many ? array_values( array_filter( $ids, static fn( $id ) => isset( $seen[ $id ] ) ) ) : $value; }
		if ( ! is_array( $value ) ) {
			return Pcov_FormErrors::pcov_field(); }
		if ( 'qr' === $type ) {
			return $this->pcov_qr( $value, $options ); }
		if ( 'map' === $type ) {
			if ( array_diff( array_keys( $value ), array( 'address', 'place_id', 'manual' ) ) || ! is_string( $value['address'] ?? null ) || ! array_key_exists( 'place_id', $value ) || ( null !== $value['place_id'] && ! is_string( $value['place_id'] ) ) || ! is_bool( $value['manual'] ?? null ) || mb_strlen( $value['address'], 'UTF-8' ) > 1024 || strlen( $value['place_id'] ?? '' ) > 255 || ( $value['manual'] && ! ( $options['manual_allowed'] ?? true ) ) ) {
				return Pcov_FormErrors::pcov_field();
			} if ( 'final' === $mode && ( $options['required_location'] ?? false ) && '' === trim( $value['address'] ) && '' === ( $value['place_id'] ?? '' ) ) {
				return Pcov_FormErrors::pcov_field( 'required' );
			} return array(
				'address'  => trim( $value['address'] ),
				'place_id' => $value['place_id'],
				'manual'   => $value['manual'],
			); }
		if ( 'embed' === $type ) {
			if ( array_diff( array_keys( $value ), array( 'url', 'mode' ) ) || ! is_string( $value['url'] ?? null ) || ! in_array( $value['mode'] ?? null, array( 'link', 'registered_embed' ), true ) || ( $options['mode'] ?? 'link' ) !== $value['mode'] ) {
				return Pcov_FormErrors::pcov_field();
			} $url = $this->pcov_url( $value['url'] );
			if ( is_wp_error( $url ) ) {
				return $url;
			} if ( 'registered_embed' === $value['mode'] && ! in_array( strtolower( wp_parse_url( $url, PHP_URL_HOST ) ?? '' ), array_map( 'strtolower', $options['allowed_hosts'] ?? array() ), true ) ) {
				return Pcov_FormErrors::pcov_field( 'option' );
			} return array(
				'url'  => $url,
				'mode' => $value['mode'],
			); }
		if ( 'math_captcha' === $type ) {
			if ( array_diff( array_keys( $value ), array( 'challenge_id', 'answer' ) ) || ! is_string( $value['challenge_id'] ?? null ) || ! is_string( $value['answer'] ?? null ) || 1 !== preg_match( '/\A[A-Za-z0-9_-]{1,128}\z/D', $value['challenge_id'] ) || 1 !== preg_match( '/\A-?[0-9]{1,12}\z/D', $value['answer'] ) ) {
				return Pcov_FormErrors::pcov_field();
			} return $value; }
		if ( 'captcha' === $type ) {
			if ( array_diff( array_keys( $value ), array( 'token' ) ) || ! is_string( $value['token'] ?? null ) || '' === $value['token'] || strlen( $value['token'] ) > ( 'turnstile' === ( $options['provider'] ?? '' ) ? 2048 : 8192 ) || 1 !== preg_match( '//u', $value['token'] ) ) {
				return Pcov_FormErrors::pcov_field();
			} if ( ( 'turnstile' === ( $options['provider'] ?? '' ) && 'turnstile' !== ( $options['variant'] ?? '' ) ) || ( 'recaptcha' === ( $options['provider'] ?? '' ) && ! in_array( $options['variant'] ?? '', array( 'v2', 'v3' ), true ) ) ) {
				return Pcov_FormErrors::pcov_field( 'configuration' );
			} return $value; }
		return Pcov_FormErrors::pcov_field( 'configuration' );
	}

	/**
	 * Checks the exact selected local QR payload and encoded byte budget.
	 *
	 * @since 0.1.0
	 * @param array $value Typed QR payload.
	 * @param array $options Trusted QR options.
	 * @return array|\WP_Error Valid payload or field failure.
	 */
	private function pcov_qr( array $value, array $options ): array|\WP_Error {
		$type     = $value['type'] ?? null;
		$keys     = array(
			'text'     => array( 'type', 'text' ),
			'url'      => array( 'type', 'url' ),
			'contact'  => array( 'type', 'name', 'phone', 'email', 'organization', 'url' ),
			'sms'      => array( 'type', 'phone', 'body' ),
			'calendar' => array( 'type', 'summary', 'start', 'end', 'timezone' ),
			'wifi'     => array( 'type', 'ssid', 'authentication', 'password', 'hidden' ),
		);
		$required = array(
			'text'     => array( 'text' ),
			'url'      => array( 'url' ),
			'contact'  => array( 'name' ),
			'sms'      => array( 'phone', 'body' ),
			'calendar' => array( 'summary', 'start', 'end', 'timezone' ),
			'wifi'     => array( 'ssid', 'authentication', 'password', 'hidden' ),
		);
		if ( ! is_string( $type ) || ( $options['payload_type'] ?? 'text' ) !== $type || ! isset( $keys[ $type ] ) || array_diff( array_keys( $value ), $keys[ $type ] ) || array_diff( $required[ $type ], array_keys( $value ) ) ) {
			return Pcov_FormErrors::pcov_field(); }
		$limits = array(
			'text'           => 1024,
			'url'            => 2048,
			'name'           => 255,
			'phone'          => 64,
			'email'          => 254,
			'organization'   => 255,
			'body'           => 1024,
			'summary'        => 255,
			'start'          => 40,
			'end'            => 40,
			'timezone'       => 64,
			'ssid'           => 32,
			'authentication' => 6,
			'password'       => 128,
		);
		foreach ( $value as $key => $part ) {
			if ( 'type' === $key ) {
				continue;
			} if ( 'hidden' === $key ) {
				if ( ! is_bool( $part ) ) {
					return Pcov_FormErrors::pcov_field();
				} continue;
			} if ( ! is_string( $part ) || 1 !== preg_match( '//u', $part ) || mb_strlen( $part, 'UTF-8' ) > $limits[ $key ] || ( ! in_array( $key, array( 'text', 'body' ), true ) && 1 === preg_match( '/[\r\n\x00]/', $part ) ) ) {
				return Pcov_FormErrors::pcov_field(); }
		}
		if ( isset( $value['url'] ) && '' !== $value['url'] ) {
			$url = $this->pcov_url( $value['url'] );
			if ( is_wp_error( $url ) ) {
				return $url;
			} $value['url'] = $url; }
		if ( isset( $value['email'] ) && '' !== $value['email'] && false === is_email( $value['email'] ) ) {
			return Pcov_FormErrors::pcov_field( 'pattern' ); }
		if ( isset( $value['phone'] ) && '' !== $value['phone'] && 1 !== preg_match( '/\A\+?[0-9 ()-]{1,64}\z/D', $value['phone'] ) ) {
			return Pcov_FormErrors::pcov_field( 'pattern' ); }
		if ( 'wifi' === $type && ( ! in_array( $value['authentication'], array( 'WPA', 'WEP', 'nopass' ), true ) || strlen( $value['ssid'] ) > 32 || ( 'nopass' === $value['authentication'] && '' !== $value['password'] ) ) ) {
			return Pcov_FormErrors::pcov_field( 'option' ); }
		if ( 'calendar' === $type ) {
			if ( ! in_array( $value['timezone'], timezone_identifiers_list(), true ) && 'UTC' !== $value['timezone'] ) {
				return Pcov_FormErrors::pcov_field( 'date' );
			} $zone = new \DateTimeZone( $value['timezone'] );
			foreach ( array( 'start', 'end' ) as $key ) {
				$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:s', $value[ $key ], $zone );
				if ( false === $parsed || $parsed->format( 'Y-m-d\TH:i:s' ) !== $value[ $key ] ) {
					return Pcov_FormErrors::pcov_field( 'date' );
				}
			} if ( $value['end'] < $value['start'] ) {
				return Pcov_FormErrors::pcov_field( 'date' ); }
		}
		$escape  = static fn( string $text ): string => str_replace( array( '\\', ';', ',', ':', "\r\n", "\r", "\n" ), array( '\\\\', '\\;', '\\,', '\\:', '\\n', '\\n', '\\n' ), $text );
		$encoded = match ( $type ) {
			'text' => $value['text'], 'url' => $value['url'], 'sms' => 'SMSTO:' . $value['phone'] . ':' . $value['body'], 'wifi' => 'WIFI:T:' . $value['authentication'] . ';S:' . $escape( $value['ssid'] ) . ';P:' . $escape( $value['password'] ) . ';H:' . ( $value['hidden'] ? 'true' : 'false' ) . ';;', 'contact' => "BEGIN:VCARD\nVERSION:3.0\nFN:" . $escape( $value['name'] ) . "\nTEL:" . $escape( $value['phone'] ?? '' ) . "\nEMAIL:" . $escape( $value['email'] ?? '' ) . "\nORG:" . $escape( $value['organization'] ?? '' ) . "\nURL:" . $escape( $value['url'] ?? '' ) . "\nEND:VCARD", 'calendar' => "BEGIN:VEVENT\nSUMMARY:" . $escape( $value['summary'] ) . "\nDTSTART;TZID=" . $value['timezone'] . ':' . str_replace( array( '-', ':' ), '', $value['start'] ) . "\nDTEND;TZID=" . $value['timezone'] . ':' . str_replace( array( '-', ':' ), '', $value['end'] ) . "\nEND:VEVENT" };
		return strlen( $encoded ) <= 1024 ? $value : Pcov_FormErrors::pcov_field( 'length' );
	}
	/**
	 * Parses the finite custom regular subset before compiling it with PCRE.
	 *
	 * @since 0.1.0
	 * @param string $pattern Owner-supplied bounded pattern.
	 * @return bool Whether syntax is safe and complete without groups or backreferences.
	 */
	private function pcov_pattern_valid( string $pattern ): bool {
		if ( strlen( $pattern ) > 256 || 1 !== preg_match( '//u', $pattern ) ) {
			return false; }
		$length     = strlen( $pattern );
		$atom       = false;
		$quantified = false;
		for ( $index = 0; $index < $length; ++$index ) {
			$char = $pattern[ $index ];
			if ( '^' === $char && 0 === $index ) {
				continue;
			} if ( '$' === $char && $index === $length - 1 && $atom ) {
				continue; }
			if ( '|' === $char ) {
				if ( ! $atom || $index === $length - 1 ) {
					return false;
				} $atom     = false;
				$quantified = false;
				continue; }
			if ( in_array( $char, array( '*', '+', '?' ), true ) ) {
				if ( ! $atom || $quantified ) {
					return false;
				} $quantified = true;
				continue; }
			if ( '{' === $char ) {
				if ( ! $atom || $quantified || 1 !== preg_match( '/\A\{([0-9]{1,4})(?:,([0-9]{1,4}))?\}/D', substr( $pattern, $index ), $match ) ) {
					return false;
				} $minimum = (int) $match[1];
				$maximum   = isset( $match[2] ) ? (int) $match[2] : $minimum;
				if ( $minimum > $maximum || $maximum > 8192 ) {
					return false;
				} $index   += strlen( $match[0] ) - 1;
				$quantified = true;
				continue; }
			if ( '[' === $char ) {
				$end = strpos( $pattern, ']', $index + 1 );
				if ( false === $end ) {
					return false;
				} $class = substr( $pattern, $index + 1, $end - $index - 1 );
				if ( str_starts_with( $class, '^' ) ) {
					$class = substr( $class, 1 );
				} if ( '' === $class || 1 !== preg_match( '/\A[A-Za-z0-9 _-]+\z/D', $class ) || str_contains( $class, '--' ) ) {
					return false;
				} $class_length = strlen( $class ); for ( $part = 1; $part < $class_length - 1; ++$part ) {
					if ( '-' === $class[ $part ] && ord( $class[ $part - 1 ] ) > ord( $class[ $part + 1 ] ) ) {
						return false;
					}
				} $index = $end; } elseif ( '\\' === $char ) {
				++$index;
				if ( $index >= $length ) {
					return false;
				} $escape = $pattern[ $index ];
				if ( 'p' === $escape ) {
					$property = substr( $pattern, $index, 4 );
					if ( ! in_array( $property, array( 'p{L}', 'p{M}', 'p{N}' ), true ) ) {
						return false;
					} $index += 3;
				} elseif ( ! str_contains( 'dDsSwWtnr.[]{}*+?^$|\\/-', $escape ) ) {
					return false; }
				} elseif ( str_contains( '()]}^$~', $char ) || ord( $char ) < 32 ) {
					return false; }
				$atom       = true;
				$quantified = false;
		}
		return '' === $pattern || $atom;
	}
	/**
	 * Validates an authorized server default for a non-postable hidden field.
	 *
	 * @since 0.1.0
	 * @param array $field Trusted hidden field.
	 * @param mixed $value Server-resolved default.
	 * @return mixed Typed hidden value or failure.
	 */
	public function pcov_server_value( array $field, mixed $value ): mixed {
		$type = $field['options']['hidden']['value_type'] ?? 'string';
		if ( 'string' === $type ) {
			return is_string( $value ) && strlen( $value ) <= 65535 && 1 === preg_match( '//u', $value ) ? $value : Pcov_FormErrors::pcov_field(); }
		if ( 'boolean' === $type ) {
			return is_bool( $value ) ? $value : Pcov_FormErrors::pcov_field(); }
		if ( 'integer' === $type ) {
			return is_int( $value ) && abs( $value ) <= 9007199254740991 ? $value : Pcov_FormErrors::pcov_field(); }
		if ( 'decimal' === $type ) {
			return Pcov_Decimal::pcov_normalize( $value ); }
		if ( 'date' === $type || 'time' === $type ) {
			$format = 'date' === $type ? 'Y-m-d' : 'H:i';
			$parsed = is_string( $value ) ? \DateTimeImmutable::createFromFormat( '!' . $format, $value, wp_timezone() ) : false;
			return false !== $parsed && $parsed->format( $format ) === $value ? $value : Pcov_FormErrors::pcov_field(); }
		if ( 'choice_one' === $type ) {
			return is_string( $value ) || is_int( $value ) ? $value : Pcov_FormErrors::pcov_field(); }
		if ( 'choice_many' === $type && is_array( $value ) && array_is_list( $value ) && count( $value ) <= 2000 ) {
			foreach ( $value as $item ) {
				if ( ! is_string( $item ) && ! is_int( $item ) ) {
					return Pcov_FormErrors::pcov_field();
				}
			} return $value; }
		return Pcov_FormErrors::pcov_field( 'configuration' );
	}
}
