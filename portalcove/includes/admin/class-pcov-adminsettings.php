<?php
/**
 * Finite common admin settings with policy and revision checks.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Validates common routing and deliberate owned-data removal configuration.
 *
 * @since 0.1.0
 */
final class Pcov_AdminSettings {
	/**
	 * Internal revisioned configuration repository.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_repository;
	/**
	 * Shared request actor resolver.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current operation and object policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Binds the same actor and policy services used by the application.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $repository Protected configuration repository.
	 * @param Pcov_ActorResolver        $actors Shared request actor resolver.
	 * @param Pcov_Policy               $policy Current operation policy.
	 */
	public function __construct( Pcov_DefinitionRepository $repository, Pcov_ActorResolver $actors, Pcov_Policy $policy ) {
		$this->pcov_repository = $repository;
		$this->pcov_actors     = $actors;
		$this->pcov_policy     = $policy;
	}
	/**
	 * Returns only the owned field defaults for the requested finite group.
	 *
	 * @since 0.1.0
	 * @param string $group General or advanced settings group.
	 * @return array|null Exact field defaults, or null for an unsupported group.
	 */
	public static function pcov_defaults( string $group ): ?array {
		if ( 'general' === $group ) {
			return array(
				'portal_page_id'         => 0,
				'login_page_id'          => 0,
				'registration_page_id'   => 0,
				'password_reset_page_id' => 0,
			); }
		if ( 'advanced' === $group ) {
			return array( 'remove_data_on_uninstall' => false ); }
		return null;
	}
	/**
	 * Checks frame access without making recovery screens depend on General values.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Fresh owner configuration-read decision or denial.
	 */
	public function pcov_check_access(): array|\WP_Error {
		return $this->pcov_authorize( 'general', 'pcov_settings_read', null );
	}
	/**
	 * Loads only common owned values after fresh administrator policy checks.
	 *
	 * @since 0.1.0
	 * @param string $group General or advanced settings group.
	 * @return array|\WP_Error Revision and finite effective values, or failure.
	 */
	public function pcov_load( string $group ): array|\WP_Error {
		$check = $this->pcov_authorize( $group, 'pcov_settings_read', null );
		if ( is_wp_error( $check ) ) {
			return $check; }
		$snapshot = $this->pcov_repository->pcov_get_settings( $group );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot; }
		$values = self::pcov_defaults( $group );
		foreach ( $values as $key => $default ) {
			if ( array_key_exists( $key, $snapshot['values'] ) ) {
				$value = $snapshot['values'][ $key ];
				if ( ( is_int( $default ) && ( ! is_int( $value ) || $value < 0 || $value > min( PHP_INT_MAX, 9007199254740991 ) ) ) || ( is_bool( $default ) && ! is_bool( $value ) ) ) {
					return $this->pcov_error( 'pcov_storage_corrupt', 503 ); }
				$values[ $key ] = $value;
			}
		}
		return array(
			'revision' => $snapshot['revision'],
			'values'   => $values,
		);
	}
	/**
	 * Validates the entire submitted scope before its one atomic settings write.
	 *
	 * @since 0.1.0
	 * @param string $group General or advanced settings group.
	 * @param array  $input Unslashed finite HTML field values.
	 * @return array|\WP_Error Typed owned values or connected field errors.
	 */
	public function pcov_validate( string $group, array $input ): array|\WP_Error {
		$defaults = self::pcov_defaults( $group );
		if ( null === $defaults || array_diff( array_keys( $input ), array_keys( $defaults ) ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 ); }
		$values = array();
		$errors = array();
		foreach ( $defaults as $key => $default ) {
			if ( ! array_key_exists( $key, $input ) ) {
				$errors[ '/' . $key ] = array(
					array(
						'code'    => 'pcov_field_required',
						'message' => __( 'Submit every setting in this save scope.', 'portalcove' ),
					),
				);
				continue;
			}
			$value = $input[ $key ];
			if ( is_bool( $default ) ) {
				if ( in_array( $value, array( true, false, '1', '0' ), true ) ) {
					$values[ $key ] = true === $value || '1' === $value; } else {
								$errors[ '/' . $key ] = array(
									array(
										'code'    => 'pcov_field_invalid',
										'message' => __( 'Choose whether owned data is removed.', 'portalcove' ),
									),
								); }
					continue;
			}
			$id = null;
			if ( is_int( $value ) && $value >= 0 && $value <= min( PHP_INT_MAX, 9007199254740991 ) ) {
				$id = $value; } elseif ( is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]{0,15})$/D', $value ) && (float) $value <= min( PHP_INT_MAX, 9007199254740991 ) ) {
						$id = (int) $value; }
				$page = null === $id || 0 === $id ? null : get_post( $id );
				if ( null === $id || ( 0 !== $id && ( ! $page instanceof \WP_Post || 'page' !== $page->post_type || 'publish' !== $page->post_status || ! current_user_can( 'edit_post', $id ) ) ) ) {
					$errors[ '/' . $key ] = array(
						array(
							'code'    => 'pcov_field_invalid',
							'message' => __( 'Choose an existing published page you can manage, or Not assigned.', 'portalcove' ),
						),
					);
					continue;
				}
				$values[ $key ] = $id;
		}
		if ( array() !== $errors ) {
			return $this->pcov_error( 'pcov_invalid_field', 422, $errors ); }
		return $values;
	}
	/**
	 * Authorizes a nonce-bound browser save and preserves concurrent newer values.
	 *
	 * @since 0.1.0
	 * @param string $group General or advanced settings group.
	 * @param array  $input Unslashed finite form values.
	 * @param int    $expected_revision Zero for absent state, otherwise its current revision.
	 * @param string $nonce Browser token bound to this settings group.
	 * @return array|\WP_Error Redacted persisted snapshot or real save failure.
	 */
	public function pcov_save( string $group, array $input, int $expected_revision, string $nonce ): array|\WP_Error {
		if ( ! wp_verify_nonce( $nonce, 'pcov_settings_' . $group ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 ); }
		if ( $expected_revision < 0 ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 ); }
		$check = $this->pcov_authorize( $group, 'pcov_settings_save', $expected_revision );
		if ( is_wp_error( $check ) ) {
			return $check; }
		$values = $this->pcov_validate( $group, $input );
		if ( is_wp_error( $values ) ) {
			return $values; }
		return $this->pcov_repository->pcov_cas_settings(
			$group,
			array(
				'values'         => $values,
				'secret_updates' => array(),
				'clear_secrets'  => array(),
			),
			$expected_revision
		);
	}
	/**
	 * Intersects current native administration rights and the fresh shared policy.
	 *
	 * @since 0.1.0
	 * @param string   $group Exact supported owned group.
	 * @param string   $operation Registered read/save operation.
	 * @param int|null $revision Current browser revision or null on a read.
	 * @return array|\WP_Error Fresh decision or denial.
	 */
	private function pcov_authorize( string $group, string $operation, ?int $revision ): array|\WP_Error {
		if ( null === self::pcov_defaults( $group ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 ); }
		if ( ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 ); }
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		return $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => $group,
				'id'       => null,
				'revision' => $revision,
			),
			array()
		);
	}
	/**
	 * Builds a safe translated error without echoing submitted configuration.
	 *
	 * @since 0.1.0
	 * @param string $code Registered safe error code.
	 * @param int    $status Actual failure status.
	 * @param array  $fields Optional. Connected field errors; defaults empty.
	 * @return \WP_Error Shared error-data shape.
	 */
	private function pcov_error( string $code, int $status, array $fields = array() ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'Settings were not saved. Review the highlighted fields and try again.', 'portalcove' ),
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => $fields,
				'operation_id' => null,
				'retry_after'  => null,
			)
		);
	}
}
