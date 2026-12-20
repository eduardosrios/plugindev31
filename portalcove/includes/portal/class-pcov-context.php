<?php
/**
 * Bounded bookmarkable portal context and same-origin route URLs.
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
 * Keeps route state useful without storing private submission values in URLs.
 *
 * @since 0.1.0
 */
final class Pcov_Context {
	/**
	 * Parses only the finite nonsecret portal query parameters.
	 *
	 * @since 0.1.0
	 * @param array $query Already unslashed query values; unrelated host keys are ignored.
	 * @return array|\WP_Error Typed route context or invalid-input error.
	 */
	public function pcov_parse( array $query ): array|\WP_Error {
		$result = array(
			'panel'   => null,
			'record'  => null,
			'paged'   => 1,
			'orderby' => 'date',
			'order'   => 'desc',
		);
		if ( array_key_exists( 'pcov_panel', $query ) ) {
			if ( ! is_string( $query['pcov_panel'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $query['pcov_panel'] ) ) {
				return $this->pcov_error(); }
			$result['panel'] = $query['pcov_panel'];
		}
		foreach ( array(
			'record' => 9007199254740991,
			'paged'  => 100000,
		) as $name => $maximum ) {
			$key = 'pcov_' . $name;
			if ( ! array_key_exists( $key, $query ) ) {
				continue; }
			$value = $query[ $key ];
			if ( is_string( $value ) && preg_match( '/^[1-9][0-9]{0,15}$/D', $value ) && (float) $value <= $maximum ) {
				$value = (int) $value; }
			if ( ! is_int( $value ) || $value < 1 || $value > $maximum ) {
				return $this->pcov_error(); }
			$result[ $name ] = $value;
		}
		foreach ( array(
			'orderby' => array( 'date', 'modified', 'title' ),
			'order'   => array( 'asc', 'desc' ),
		) as $name => $allowed ) {
			$key = 'pcov_' . $name;
			if ( array_key_exists( $key, $query ) ) {
				if ( ! is_string( $query[ $key ] ) || ! in_array( $query[ $key ], $allowed, true ) ) {
					return $this->pcov_error(); }
				$result[ $name ] = $query[ $key ];
			}
		}
		if ( array_key_exists( 'pcov_content_edit', $query ) || array_key_exists( 'pcov_content_form', $query ) ) {
			$form = Pcov_ContentModule::pcov_id( $query['pcov_content_form'] ?? null );
			$post = '0' === ( $query['pcov_content_edit'] ?? null ) || 0 === ( $query['pcov_content_edit'] ?? null ) ? 0 : Pcov_ContentModule::pcov_id( $query['pcov_content_edit'] ?? null );
			if ( is_wp_error( $form ) || is_wp_error( $post ) ) {
				return $this->pcov_error();
			}
			$result['content_form'] = $form;
			$result['content_edit'] = $post;
		}
		return $result;
	}
	/**
	 * Builds a local bookmark after validating the entire managed context.
	 *
	 * @since 0.1.0
	 * @param string $base Local portal permalink supplied by placement wiring.
	 * @param array  $context Typed context from pcov_parse; panel must be selected.
	 * @return string|\WP_Error Local URL or invalid context error.
	 */
	public function pcov_url( string $base, array $context ): string|\WP_Error {
		if ( ! self::pcov_local_url( $base ) || ! is_string( $context['panel'] ?? null ) ) {
			return $this->pcov_error(); }
		$query = array();
		foreach ( array( 'panel', 'record', 'paged', 'orderby', 'order', 'content_form', 'content_edit' ) as $key ) {
			if ( array_key_exists( $key, $context ) && null !== $context[ $key ] ) {
				$query[ 'pcov_' . $key ] = $context[ $key ]; }
		}
		$check = $this->pcov_parse( $query );
		if ( is_wp_error( $check ) ) {
			return $check; }
		return add_query_arg( $query, remove_query_arg( array( 'pcov_panel', 'pcov_record', 'pcov_paged', 'pcov_orderby', 'pcov_order', 'pcov_content_form', 'pcov_content_edit' ), $base ) );
	}
	/**
	 * Accepts only absolute HTTP URLs at the actual site origin, without credentials.
	 *
	 * @since 0.1.0
	 * @param string $url Candidate already unslashed URL.
	 * @return bool Whether the URL has the same scheme, host and effective port.
	 */
	public static function pcov_local_url( string $url ): bool {
		$candidate = wp_parse_url( $url );
		$home      = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $candidate ) || ! is_array( $home ) || isset( $candidate['user'] ) || isset( $candidate['pass'] ) || ! in_array( $candidate['scheme'] ?? null, array( 'http', 'https' ), true ) ) {
			return false; }
		$port      = 'https' === $candidate['scheme'] ? 443 : 80;
		$home_port = 'https' === ( $home['scheme'] ?? '' ) ? 443 : 80;
		return ( $candidate['scheme'] ?? '' ) === ( $home['scheme'] ?? '' ) && strtolower( $candidate['host'] ?? '' ) === strtolower( $home['host'] ?? '' ) && ( $candidate['port'] ?? $port ) === ( $home['port'] ?? $home_port );
	}
	/**
	 * Reports an invalid route without echoing URL or query data.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Safe invalid-context error.
	 */
	private function pcov_error(): \WP_Error {
		return new \WP_Error( 'pcov_invalid_context', __( 'This portal destination is invalid.', 'portalcove' ), array( 'status' => 400 ) );
	}
}
