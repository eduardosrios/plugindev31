<?php
/**
 * Finite portal appearance configuration and safe rendering values.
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
 * Keeps public appearance separate from authorization and administration colors.
 *
 * @since 0.1.0
 */
final class Pcov_Appearance {
	/**
	 * Protected configuration repository.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_repository;
	/**
	 * Shared request actor resolver.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current operation policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Binds public configuration reads and owner-only saves.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $repository Protected settings repository.
	 * @param Pcov_ActorResolver        $actors Shared actor resolver.
	 * @param Pcov_Policy               $policy Current operation policy.
	 */
	public function __construct( Pcov_DefinitionRepository $repository, Pcov_ActorResolver $actors, Pcov_Policy $policy ) {
		$this->pcov_repository = $repository;
		$this->pcov_actors     = $actors;
		$this->pcov_policy     = $policy;
	}
	/**
	 * Returns the finite public branding and dimension defaults.
	 *
	 * @since 0.1.0
	 * @return array Exact supported appearance fields and safe defaults.
	 */
	public static function pcov_defaults(): array {
		return array(
			'primary_color'          => '#1047DC',
			'secondary_color'        => '#173775',
			'use_gradient'           => false,
			'logo_id'                => 0,
			'logo_width'             => 144,
			'logo_height'            => 48,
			'sidebar_width'          => 248,
			'max_width'              => 1440,
			'min_height'             => 640,
			'identity_hidden_roles'  => array(),
			'admin_bar_hidden_roles' => array(),
		);
	}
	/**
	 * Validates a finite typed patch without discarding zero or false.
	 *
	 * @since 0.1.0
	 * @param array $input Already unslashed typed appearance patch.
	 * @param bool  $check_assets Optional. Require currently available selected images; default true for saves.
	 * @return array|\WP_Error Validated patch or safe invalid-field error.
	 */
	public function pcov_validate( array $input, bool $check_assets = true ): array|\WP_Error {
		if ( array_diff( array_keys( $input ), array_keys( self::pcov_defaults() ) ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		$ranges = array(
			'logo_id'       => array( 0, 9007199254740991 ),
			'logo_width'    => array( 24, 320 ),
			'logo_height'   => array( 24, 160 ),
			'sidebar_width' => array( 200, 360 ),
			'max_width'     => array( 720, 2400 ),
			'min_height'    => array( 320, 1600 ),
		);
		foreach ( $input as $key => $value ) {
			if ( in_array( $key, array( 'primary_color', 'secondary_color' ), true ) ) {
				if ( ! is_string( $value ) || ! preg_match( '/^#[a-fA-F0-9]{6}$/D', $value ) ) {
					return $this->pcov_error( 'pcov_invalid_field', 422 );
				}
				$input[ $key ] = strtoupper( $value );
			} elseif ( 'use_gradient' === $key ) {
				if ( ! is_bool( $value ) ) {
					return $this->pcov_error( 'pcov_invalid_field', 422 ); }
			} elseif ( isset( $ranges[ $key ] ) ) {
				if ( ! is_int( $value ) || $value < $ranges[ $key ][0] || $value > $ranges[ $key ][1] ) {
					return $this->pcov_error( 'pcov_invalid_field', 422 ); }
				if ( $check_assets && 'logo_id' === $key && 0 !== $value ) {
					$logo = get_post( $value );
					if ( ! $logo instanceof \WP_Post || 'attachment' !== $logo->post_type || ! wp_attachment_is_image( $value ) || ! wp_get_attachment_image_url( $value, 'full' ) ) {
						return $this->pcov_error( 'pcov_invalid_field', 422 ); }
				}
			} else {
				if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 100 ) {
					return $this->pcov_error( 'pcov_invalid_field', 422 ); }
				$roles = wp_roles()->roles;
				foreach ( $value as $role ) {
					if ( ! is_string( $role ) || ! isset( $roles[ $role ] ) ) {
						return $this->pcov_error( 'pcov_invalid_field', 422 ); }
				}
				$input[ $key ] = array_values( array_unique( $value ) );
			}
		}
		return $input;
	}
	/**
	 * Reads effective public values while keeping the revision available to owners.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Revision and finite values, or corrupt-storage failure.
	 */
	public function pcov_read(): array|\WP_Error {
		$snapshot = $this->pcov_repository->pcov_get_settings( 'appearance' );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot; }
		$values  = array_replace( self::pcov_defaults(), array_intersect_key( $snapshot['values'], self::pcov_defaults() ) );
		$checked = $this->pcov_validate( $values, false );
		if ( is_wp_error( $checked ) ) {
			return $this->pcov_error( 'pcov_storage_corrupt', 503 ); }
		return array(
			'revision' => $snapshot['revision'],
			'values'   => $checked,
		);
	}
	/**
	 * Saves only approved appearance keys through the revisioned repository.
	 *
	 * @since 0.1.0
	 * @param array  $input Typed appearance patch; omitted keys retain their values.
	 * @param int    $expected_revision Current settings revision, zero when absent.
	 * @param string $nonce Browser nonce for pcov_settings_appearance.
	 * @return array|\WP_Error Redacted settings snapshot or real denial/conflict.
	 */
	public function pcov_save( array $input, int $expected_revision, string $nonce ): array|\WP_Error {
		if ( $expected_revision < 0 || ! wp_verify_nonce( $nonce, 'pcov_settings_appearance' ) || ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 ); }
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$check = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_settings_save',
			array(
				'kind'     => 'definition',
				'type'     => 'appearance',
				'id'       => null,
				'revision' => $expected_revision,
			),
			array()
		);
		if ( is_wp_error( $check ) ) {
			return $check; }
		$values = $this->pcov_validate( $input );
		if ( is_wp_error( $values ) ) {
			return $values; }
		if ( isset( $values['logo_id'] ) && 0 !== $values['logo_id'] && ! current_user_can( 'edit_post', $values['logo_id'] ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 ); }
		return $this->pcov_repository->pcov_cas_settings(
			'appearance',
			array(
				'values'         => $values,
				'secret_updates' => array(),
				'clear_secrets'  => array(),
			),
			$expected_revision
		);
	}
	/**
	 * Produces scoped CSS variables from validated values only.
	 *
	 * @since 0.1.0
	 * @param array $values Validated effective appearance values.
	 * @return string Finite CSS custom properties, escaped by the attribute boundary.
	 */
	public function pcov_style( array $values ): string {
		return '--pcov-primary:' . $values['primary_color'] . ';--pcov-secondary:' . $values['secondary_color'] . ';--pcov-on-primary:' . $this->pcov_foreground( $values['primary_color'] ) . ';--pcov-sidebar-width:' . $values['sidebar_width'] . 'px;--pcov-max-width:' . $values['max_width'] . 'px;--pcov-min-height:' . $values['min_height'] . 'px;--pcov-logo-width:' . $values['logo_width'] . 'px;--pcov-logo-height:' . $values['logo_height'] . 'px;';
	}
	/**
	 * Chooses the higher-contrast black or white text for a solid accent.
	 *
	 * @since 0.1.0
	 * @param string $color Validated six-digit hex color.
	 * @return string Black or white foreground with readable solid-color contrast.
	 */
	private function pcov_foreground( string $color ): string {
		$linear = array();
		foreach ( array( 1, 3, 5 ) as $offset ) {
			$channel  = hexdec( substr( $color, $offset, 2 ) ) / 255;
			$linear[] = $channel <= 0.04045 ? $channel / 12.92 : pow( ( $channel + 0.055 ) / 1.055, 2.4 );
		}
		$luminance = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
		return ( $luminance + 0.05 ) / 0.05 >= 1.05 / ( $luminance + 0.05 ) ? '#000000' : '#FFFFFF';
	}
	/**
	 * Builds a translated error without echoing submitted settings.
	 *
	 * @since 0.1.0
	 * @param string $code Exact safe domain error code.
	 * @param int    $status HTTP error status.
	 * @return \WP_Error Safe error response.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'Portal appearance could not be loaded or saved. Review the selected values.', 'portalcove' ), array( 'status' => $status ) );
	}
}
