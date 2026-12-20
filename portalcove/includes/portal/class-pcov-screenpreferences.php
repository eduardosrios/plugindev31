<?php
/**
 * Isolated per-user screen preferences and explicit revisioned master defaults.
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
 * Keeps personal overrides separate from owner-controlled starting defaults.
 *
 * @since 0.1.0
 */
final class Pcov_ScreenPreferences {
	/**
	 * Protected dashboard definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_repository;
	/**
	 * Shared actor resolver.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Fresh operation policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Native database connection for exact option compare-and-swap only.
	 *
	 * @var \wpdb
	 */
	private \wpdb $pcov_db;
	/**
	 * Finite actual screen columns and sort keys.
	 *
	 * @var array
	 */
	private array $pcov_screens;
	/**
	 * Injects actual screen schemas instead of exposing arbitrary user options.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $repository Protected definitions.
	 * @param Pcov_ActorResolver        $actors Shared request authority.
	 * @param Pcov_Policy               $policy Current policy.
	 * @param \wpdb                     $database Native connection; no query runs at construction.
	 * @param array                     $screens Fixed key => {columns:string[],orderby:string[],defaults:array} registrations.
	 * @throws \InvalidArgumentException When a trusted registration is malformed.
	 */
	public function __construct( Pcov_DefinitionRepository $repository, Pcov_ActorResolver $actors, Pcov_Policy $policy, \wpdb $database, array $screens ) {
		$this->pcov_repository = $repository;
		$this->pcov_actors     = $actors;
		$this->pcov_policy     = $policy;
		$this->pcov_db         = $database;
		$this->pcov_screens    = $screens;
		foreach ( $screens as $key => $schema ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $key ) || ! is_array( $schema ) || ! is_array( $schema['columns'] ?? null ) || ! is_array( $schema['orderby'] ?? null ) || ! is_array( $schema['defaults'] ?? null ) || is_wp_error( $this->pcov_validate( $key, $schema['defaults'] ) ) ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove screen registration.' ); }
		}
	}
	/**
	 * Validates one complete screen scope against actual registered columns.
	 *
	 * @since 0.1.0
	 * @param string $screen Fixed registered screen key.
	 * @param array  $values Typed columns, per_page, orderby and order values.
	 * @return array|\WP_Error Exact screen preferences or validation failure.
	 */
	public function pcov_validate( string $screen, array $values ): array|\WP_Error {
		if ( isset( $values['columns'] ) && is_array( $values['columns'] ) ) {
			foreach ( $values['columns'] as $column ) {
				if ( ! is_string( $column ) ) {
					return $this->pcov_error( 'pcov_invalid_preferences', 422 ); }
			}
		}
		$schema = $this->pcov_screens[ $screen ] ?? null;
		$keys   = array( 'columns', 'per_page', 'orderby', 'order' );
		if ( null === $schema || count( $values ) !== 4 || array_diff( array_keys( $values ), $keys ) || ! is_array( $values['columns'] ?? null ) || ! array_is_list( $values['columns'] ) || count( $values['columns'] ) > 50 || array_diff( $values['columns'], $schema['columns'] ) || count( array_unique( $values['columns'] ) ) !== count( $values['columns'] ) || ! is_int( $values['per_page'] ?? null ) || $values['per_page'] < 1 || $values['per_page'] > 100 || ! is_string( $values['orderby'] ?? null ) || ! in_array( $values['orderby'], $schema['orderby'], true ) || ! in_array( $values['order'] ?? null, array( 'asc', 'desc' ), true ) ) {
			return $this->pcov_error( 'pcov_invalid_preferences', 422 ); }
		foreach ( $values['columns'] as $column ) {
			if ( ! is_string( $column ) ) {
				return $this->pcov_error( 'pcov_invalid_preferences', 422 ); }
		}
		return $values;
	}
	/**
	 * Reads personal overrides, then explicit master defaults, then actual screen defaults.
	 *
	 * @since 0.1.0
	 * @param int    $dashboard_id Saved enabled dashboard ID.
	 * @param string $screen Exact registered screen key.
	 * @return array|\WP_Error {revision,values,source} without another user's data.
	 */
	public function pcov_read( int $dashboard_id, string $screen ): array|\WP_Error {
		$authority = $this->pcov_authorize( $dashboard_id, 'pcov_preferences_read', null );
		if ( is_wp_error( $authority ) ) {
			return $authority; }
		if ( ! isset( $this->pcov_screens[ $screen ] ) ) {
			return $this->pcov_error( 'pcov_invalid_preferences', 400 ); }
		$stored = $this->pcov_stored( $authority['user_id'], $dashboard_id );
		if ( is_wp_error( $stored ) ) {
			return $stored; }
		$definition = $this->pcov_repository->pcov_get_definition( 'dashboard', $dashboard_id );
		if ( is_wp_error( $definition ) ) {
			return $definition; }
		if ( null === $definition ) {
			return $this->pcov_error( 'pcov_not_found', 404 ); }
		$source = isset( $stored['values'][ $screen ] ) ? 'personal' : ( isset( $definition['payload']['screen_defaults'][ $screen ] ) ? 'master' : 'default' );
		$values = $stored['values'][ $screen ] ?? $definition['payload']['screen_defaults'][ $screen ] ?? $this->pcov_screens[ $screen ]['defaults'];
		if ( ! is_array( $values ) || is_wp_error( $this->pcov_validate( $screen, $values ) ) ) {
			return $this->pcov_error( 'pcov_storage_corrupt', 503 ); }
		return array(
			'revision' => $stored['revision'],
			'values'   => $values,
			'source'   => $source,
		);
	}
	/**
	 * Saves only the current user's named screen scope with an atomic option CAS.
	 *
	 * @since 0.1.0
	 * @param int    $dashboard_id Saved dashboard ID.
	 * @param string $screen Fixed screen key.
	 * @param array  $values Typed complete screen values.
	 * @param int    $expected_revision Current personal revision, zero if absent.
	 * @param string $nonce Browser nonce for pcov_preferences_<dashboard ID>.
	 * @return array|\WP_Error Personal revision/values or denial/conflict/storage error.
	 */
	public function pcov_save( int $dashboard_id, string $screen, array $values, int $expected_revision, string $nonce ): array|\WP_Error {
		if ( $expected_revision < 0 || $expected_revision >= PHP_INT_MAX || ! wp_verify_nonce( $nonce, 'pcov_preferences_' . $dashboard_id ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 ); }
		$authority = $this->pcov_authorize( $dashboard_id, 'pcov_preferences_save', $expected_revision );
		if ( is_wp_error( $authority ) ) {
			return $authority; }
		$checked = $this->pcov_validate( $screen, $values );
		if ( is_wp_error( $checked ) ) {
			return $checked; }
		$stored = $this->pcov_stored( $authority['user_id'], $dashboard_id );
		if ( is_wp_error( $stored ) ) {
			return $stored; }
		if ( $stored['revision'] !== $expected_revision ) {
			return $this->pcov_error( 'pcov_revision_conflict', 409 ); }
		$stored['values'][ $screen ] = $checked;
		$after                       = wp_json_encode(
			array(
				'schema_version' => 1,
				'revision'       => $expected_revision + 1,
				'values'         => $stored['values'],
			)
		);
		if ( ! is_string( $after ) || strlen( $after ) > 65536 ) {
			return $this->pcov_error( 'pcov_invalid_preferences', 422 ); }
		$name  = 'pcov_preferences_' . $authority['user_id'] . '_' . $dashboard_id;
		$saved = $this->pcov_cas( $name, $stored['_raw'], $after );
		return is_wp_error( $saved ) ? $saved : array(
			'revision' => $expected_revision + 1,
			'values'   => $checked,
			'source'   => 'personal',
		);
	}
	/**
	 * Updates one explicit master starting template without changing personal overrides.
	 *
	 * @since 0.1.0
	 * @param int    $dashboard_id Saved dashboard ID.
	 * @param string $screen Fixed registered screen key.
	 * @param array  $values Complete typed screen preferences.
	 * @param int    $expected_revision Exact dashboard definition revision.
	 * @param string $nonce Browser nonce for pcov_preferences_master_<dashboard ID>.
	 * @return array|\WP_Error Saved dashboard envelope or actual error.
	 */
	public function pcov_save_master( int $dashboard_id, string $screen, array $values, int $expected_revision, string $nonce ): array|\WP_Error {
		if ( $dashboard_id < 1 || $expected_revision < 1 || ! wp_verify_nonce( $nonce, 'pcov_preferences_master_' . $dashboard_id ) || ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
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
				'revision' => null,
			),
			array( 'master' => true )
		);
		if ( is_wp_error( $check ) ) {
			return $check; }
		$check = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_definition_save',
			array(
				'kind'     => 'definition',
				'type'     => 'dashboard',
				'id'       => $dashboard_id,
				'revision' => $expected_revision,
			),
			array()
		);
		if ( is_wp_error( $check ) ) {
			return $check; }
		$values = $this->pcov_validate( $screen, $values );
		if ( is_wp_error( $values ) ) {
			return $values; }
		$definition = $this->pcov_repository->pcov_get_definition( 'dashboard', $dashboard_id );
		if ( is_wp_error( $definition ) ) {
			return $definition; }
		if ( null === $definition ) {
			return $this->pcov_error( 'pcov_not_found', 404 ); }
		$definition['payload']['screen_defaults'][ $screen ] = $values;
		return $this->pcov_repository->pcov_cas_definition( $definition, $expected_revision );
	}
	/**
	 * Rechecks a self-only preference operation against its actual enabled dashboard.
	 *
	 * @param int      $dashboard_id Positive saved dashboard ID.
	 * @param string   $operation Fixed preferences read/save operation.
	 * @param int|null $revision Expected personal revision or null for reads.
	 * @return array|\WP_Error Fresh current actor or denial.
	 */
	private function pcov_authorize( int $dashboard_id, string $operation, ?int $revision ): array|\WP_Error {
		if ( $dashboard_id < 1 ) {
			return $this->pcov_error( 'pcov_invalid_dashboard', 400 ); }
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		if ( ! is_int( $actor['user_id'] ?? null ) || $actor['user_id'] < 1 || ! get_userdata( $actor['user_id'] ) ) {
			return $this->pcov_error( 'pcov_auth_required', 401 ); }
		$check = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => 'user_preferences',
				'id'       => $actor['user_id'],
				'revision' => $revision,
			),
			array( 'dashboard_id' => $dashboard_id )
		);
		return is_wp_error( $check ) ? $check : $actor;
	}
	/**
	 * Reads only the current authorized user/dashboard private option envelope.
	 *
	 * @param int $user_id Actual authenticated user ID.
	 * @param int $dashboard_id Actual authorized dashboard ID.
	 * @return array|\WP_Error Revision, values and private old bytes for CAS.
	 */
	private function pcov_stored( int $user_id, int $dashboard_id ): array|\WP_Error {
		$raw = get_option( 'pcov_preferences_' . $user_id . '_' . $dashboard_id, null );
		if ( null === $raw ) {
			return array(
				'revision' => 0,
				'values'   => array(),
				'_raw'     => null,
			); }
		$data = is_string( $raw ) && strlen( $raw ) <= 65536 ? json_decode( $raw, true, 16 ) : null;
		if ( ! is_array( $data ) || count( $data ) !== 3 || 1 !== ( $data['schema_version'] ?? null ) || ! is_int( $data['revision'] ?? null ) || $data['revision'] < 1 || $data['revision'] >= PHP_INT_MAX || ! is_array( $data['values'] ?? null ) ) {
			return $this->pcov_error( 'pcov_storage_corrupt', 503 ); }
		$data['_raw'] = $raw;
		return $data;
	}
	/**
	 * Preserves newer personal values with exact byte CAS and native cache invalidation.
	 *
	 * @param string      $name Server-composed bounded personal preference option name.
	 * @param string|null $before Exact stored bytes, or null only for creation.
	 * @param string      $after Validated encoded revisioned envelope.
	 * @return true|\WP_Error Accepted atomic update or real conflict/storage failure.
	 */
	private function pcov_cas( string $name, ?string $before, string $after ): true|\WP_Error {
		if ( null === $before ) {
			$changed = $this->pcov_db->query( $this->pcov_db->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $this->pcov_db->options, $name, $after, 'off' ) );
		} else {
			$changed = $this->pcov_db->query( $this->pcov_db->prepare( 'UPDATE %i SET option_value = %s, autoload = %s WHERE option_name = %s AND BINARY option_value = BINARY %s', $this->pcov_db->options, $after, 'off', $name, $before ) );
		}
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_storage_failed', 500 ); }
		return 1 === $changed ? true : $this->pcov_error( 'pcov_revision_conflict', 409 );
	}
	/**
	 * Produces a safe translated preference error.
	 *
	 * @param string $code Safe domain code.
	 * @param int    $status Actual HTTP error status.
	 * @return \WP_Error Safe error without private user option bytes.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'Screen preferences could not be loaded or saved.', 'portalcove' ), array( 'status' => $status ) );
	}
}
