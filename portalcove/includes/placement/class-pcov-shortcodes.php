<?php
/**
 * Stable builder-independent native shortcodes.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Registers only the five selected placement tags.
 *
 * @since 0.1.0
 */
final class Pcov_Shortcodes {
	/**
	 * Permission-bound current placement service.
	 *
	 * @since 0.1.0
	 * @var Pcov_PlacementService
	 */
	private Pcov_PlacementService $pcov_placements;
	/**
	 * Whether shortcode registration already occurred.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private bool $pcov_registered = false;
	/**
	 * Binds the actual shared placement service.
	 *
	 * @since 0.1.0
	 * @param Pcov_PlacementService $placements Current authorized component rendering.
	 */
	public function __construct( Pcov_PlacementService $placements ) {
		$this->pcov_placements = $placements; }
	/**
	 * Registers stable native tags independently of all optional builders.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		if ( $this->pcov_registered ) {
			return; }
		$this->pcov_registered = true;
		foreach ( array_keys( Pcov_PlacementService::pcov_components() ) as $component ) {
			add_shortcode( 'pcov_' . $component, array( $this, 'pcov_shortcode' ) ); }
	}
	/**
	 * Renders the fixed shortcode tag through current domain authorization.
	 *
	 * @since 0.1.0
	 * @param array|string $attributes Native shortcode attributes.
	 * @param string|null  $content Optional enclosed content, unsupported by these tags.
	 * @param string       $tag Actual registered native tag.
	 * @return string Actual component markup or escaped neutral refusal.
	 */
	public function pcov_shortcode( array|string $attributes, ?string $content = null, string $tag = '' ): string {
		$components = array_combine(
			array_map(
				static function ( string $component ): string {
					return 'pcov_' . $component;
				},
				array_keys( Pcov_PlacementService::pcov_components() )
			),
			array_keys( Pcov_PlacementService::pcov_components() )
		);
		if ( ! isset( $components[ $tag ] ) || ( is_string( $attributes ) && '' !== $attributes ) || ( null !== $content && '' !== trim( $content ) ) ) {
			return $this->pcov_placements->pcov_feedback( new \WP_Error( 'pcov_invalid_placement' ) ); }
		$attributes = is_array( $attributes ) ? $attributes : array();
		if ( array() !== array_diff( array_keys( $attributes ), array( 'id', 'revision' ) ) ) {
			return $this->pcov_placements->pcov_feedback( new \WP_Error( 'pcov_invalid_placement' ) ); }
		$html = $this->pcov_placements->pcov_render( $components[ $tag ], $attributes );
		return is_wp_error( $html ) ? $this->pcov_placements->pcov_feedback( $html ) : $html;
	}
}
