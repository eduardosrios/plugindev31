<?php
/**
 * Least-privilege native role management.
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
 * Applies explicit capability and assignment ceilings before native role writes.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressRoleService implements Pcov_RoleService {
	/**
	 * Shared policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current settings.
	 *
	 * @var Pcov_AccessSettings
	 */
	private Pcov_AccessSettings $pcov_settings;

	/**
	 * Revisioned delegation metadata.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Construct the native role service.
	 *
	 * @since 0.1.0
	 * @param Pcov_Policy               $policy Shared policy.
	 * @param Pcov_DefinitionRepository $definitions Current configuration repository.
	 */
	public function __construct( Pcov_Policy $policy, Pcov_DefinitionRepository $definitions ) {
		$this->pcov_policy      = $policy;
		$this->pcov_definitions = $definitions;
		$this->pcov_settings    = new Pcov_AccessSettings( $definitions );
	}
	/**
	 * List permitted role names and their effective grantable capabilities.
	 *
	 * @since 0.1.0
	 * @param array $actor Trusted request actor.
	 * @return array|\WP_Error Safe bounded role DTOs.
	 */
	public function pcov_list( array $actor ): array|\WP_Error {
		$config = $this->pcov_guard( $actor, 'pcov_role_list', '', array() );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$items = array();
		foreach ( wp_roles()->roles as $key => $role ) {

			$caps    = array_keys( array_filter( $role['capabilities'], static fn( $grant ) => true === $grant ) );
			$items[] = array(
				'id'           => $key,
				'name'         => $role['name'],
				'capabilities' => array_values( array_intersect( $caps, $config['delegation']['grantable_capabilities'] ?? array() ) ),
				'protected'    => $this->pcov_protected_role( $key, $config ),
				'assignable'   => in_array( $key, $config['delegation']['assignable_roles'] ?? array(), true ),
				'manageable'   => in_array( $key, $config['delegation']['manageable_roles'] ?? array(), true ) && ! $this->pcov_protected_role( $key, $config ) && ! $this->pcov_has_owner( $key, $config ),
			);
		}
		return array(
			'items'    => $items,
			'total'    => count( $items ),
			'revision' => $config['revision'],
		);
	}
	/**
	 * Create or edit an explicitly manageable role without exceeding the ceiling.
	 *
	 * @since 0.1.0
	 * @param array  $actor Trusted request actor.
	 * @param string $role_key Unique lowercase role identifier.
	 * @param array  $input Name, capability booleans and optional clone_from.
	 * @param array  $context Trusted operation ID and expected settings revision.
	 * @return array|\WP_Error Actual native mutation result.
	 */
	public function pcov_save( array $actor, string $role_key, array $input, array $context ): array|\WP_Error {
		if ( ! preg_match( get_role( $role_key ) ? '/\A[a-z][a-z0-9_-]{0,63}\z/D' : '/\Apcov_[a-z0-9_]{1,58}\z/D', $role_key ) ) {
			return $this->pcov_error( 'pcov_invalid_request', __( 'Use a unique role identifier beginning with pcov_.', 'portalcove' ), 400 );
		}
		$existing = get_role( $role_key );
		$config   = $this->pcov_guard( $actor, $existing ? 'pcov_role_edit' : 'pcov_role_create', $role_key, $context );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		if ( $this->pcov_protected_role( $role_key, $config ) || ( $existing && ! in_array( $role_key, $config['delegation']['manageable_roles'] ?? array(), true ) ) ) {
			return $this->pcov_error();
		}
		$name = $input['name'] ?? null;
		if ( ! is_string( $name ) || '' === trim( $name ) || mb_strlen( $name ) > 100 || sanitize_text_field( $name ) !== $name ) {
			return $this->pcov_error( 'pcov_invalid_request', __( 'Enter a plain role name of up to 100 characters.', 'portalcove' ), 400 );
		}
		$caps = $input['capabilities'] ?? null;
		if ( isset( $input['clone_from'] ) ) {
			$source = is_string( $input['clone_from'] ) ? get_role( $input['clone_from'] ) : null;
			if ( $existing || ! $source || ! in_array( $input['clone_from'], $config['delegation']['assignable_roles'] ?? array(), true ) || $this->pcov_protected_role( $input['clone_from'], $config ) ) {
				return $this->pcov_error();
			}
			$caps = $source->capabilities;
			if ( isset( $input['capabilities'] ) ) {
				$caps = array_replace( $caps, $input['capabilities'] );
			}
		}
		if ( ! is_array( $caps ) || count( $caps ) > 500 ) {
			return $this->pcov_error( 'pcov_invalid_request', __( 'The role capabilities are invalid.', 'portalcove' ), 400 );
		}
		foreach ( $caps as $capability => $grant ) {
			if ( ! is_string( $capability ) || ! is_bool( $grant ) || ! in_array( $capability, $config['delegation']['grantable_capabilities'] ?? array(), true ) || in_array( $capability, $this->pcov_reserved_capabilities(), true ) || ( true === $grant && ! user_can( $actor['user_id'], $capability ) ) ) {
				return $this->pcov_error( 'pcov_forbidden', __( 'A selected capability exceeds your delegation limit.', 'portalcove' ) );
			}
		}
		if ( $existing ) {
			$current = get_userdata( $actor['user_id'] );
			if ( in_array( $role_key, $current->roles, true ) || $this->pcov_has_owner( $role_key, $config ) ) {
				return $this->pcov_error();
			}
			$reserved = $this->pcov_definitions->pcov_cas_settings( 'access', array( 'values' => array( 'delegation' => $config['delegation'] ) ), $config['revision'] );
			if ( is_wp_error( $reserved ) ) {
				return $reserved; }
			$config['revision'] = $reserved['revision'];
			foreach ( array_keys( $existing->capabilities ) as $capability ) {
				if ( ! array_key_exists( $capability, $caps ) ) {
					$existing->remove_cap( $capability );
				}
			}
			foreach ( $caps as $capability => $grant ) {
				$existing->add_cap( $capability, $grant );
			}
			$roles                             = wp_roles();
			$roles->roles[ $role_key ]['name'] = $name;
			$roles->role_names[ $role_key ]    = $name;
			update_option( $roles->role_key, $roles->roles );
		} else {
			$delegation                     = $config['delegation'];
			$delegation['manageable_roles'] = array_values( array_unique( array_merge( $delegation['manageable_roles'] ?? array(), array( $role_key ) ) ) );
			$delegation['assignable_roles'] = array_values( array_unique( array_merge( $delegation['assignable_roles'] ?? array(), array( $role_key ) ) ) );
			$reserved                       = $this->pcov_definitions->pcov_cas_settings( 'access', array( 'values' => array( 'delegation' => $delegation ) ), $config['revision'] );
			if ( is_wp_error( $reserved ) ) {
				return $reserved; }
			$config['revision'] = $reserved['revision'];
			if ( null === add_role( $role_key, $name, $caps ) ) {
				return $this->pcov_error( 'pcov_storage_failed', __( 'The role could not be created. Reload its current state before retrying.', 'portalcove' ), 500 ); }
		}
		$actual = get_role( $role_key );
		if ( ! $actual || $actual->capabilities !== $caps || ( wp_roles()->role_names[ $role_key ] ?? null ) !== $name ) {
			return $this->pcov_error( 'pcov_storage_failed', __( 'The role could not be saved completely. Reload its current state.', 'portalcove' ), 500 );
		}
		return $this->pcov_result(
			$context,
			$existing ? 'updated' : 'created',
			$role_key,
			array(
				'name'            => $name,
				'access_revision' => $config['revision'],
			)
		);
	}
	/**
	 * Assign only a selected safe role to a nonprotected other user.
	 *
	 * @since 0.1.0
	 * @param array  $actor Trusted request actor.
	 * @param int    $user_id Existing target user.
	 * @param string $role_key Selected assignable role.
	 * @param array  $context Trusted operation context.
	 * @return array|\WP_Error Actual native mutation result.
	 */
	public function pcov_assign( array $actor, int $user_id, string $role_key, array $context ): array|\WP_Error {
		$config = $this->pcov_guard( $actor, 'pcov_role_assign', $role_key, $context );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$user = get_userdata( $user_id );
		$role = get_role( $role_key );
		if ( ! $user || ! $role || $user_id === $actor['user_id'] || in_array( $user_id, array_merge( $config['owner_user_ids'] ?? array(), $config['delegation']['protected_user_ids'] ?? array() ), true ) || ! user_can( $actor['user_id'], 'edit_user', $user_id ) || ! user_can( $actor['user_id'], 'promote_user', $user_id ) || ! in_array( $role_key, $config['delegation']['assignable_roles'] ?? array(), true ) || $this->pcov_protected_role( $role_key, $config ) ) {
			return $this->pcov_error();
		}
		foreach ( $user->roles as $current_role ) {
			if ( $this->pcov_protected_role( $current_role, $config ) ) {
				return $this->pcov_error();
			}
		}
		foreach ( $role->capabilities as $capability => $grant ) {
			if ( true === $grant && ( ! in_array( $capability, $config['delegation']['grantable_capabilities'] ?? array(), true ) || in_array( $capability, $this->pcov_reserved_capabilities(), true ) || ! user_can( $actor['user_id'], $capability ) ) ) {
				return $this->pcov_error();
			}
		}
		if ( array( $role_key ) === $user->roles ) {
			return $this->pcov_result(
				$context,
				'unchanged',
				$role_key,
				array(
					'user_id'         => $user_id,
					'access_revision' => $config['revision'],
				)
			);
		}
		$reserved = $this->pcov_definitions->pcov_cas_settings( 'access', array( 'values' => array( 'delegation' => $config['delegation'] ) ), $config['revision'] );
		if ( is_wp_error( $reserved ) ) {
			return $reserved; }
		$config['revision'] = $reserved['revision'];
		$user->set_role( $role_key );
		$actual = get_userdata( $user_id );
		return $actual && array( $role_key ) === $actual->roles ? $this->pcov_result(
			$context,
			'updated',
			$role_key,
			array(
				'user_id'         => $user_id,
				'access_revision' => $config['revision'],
			)
		) : $this->pcov_error( 'pcov_storage_failed', __( 'The role assignment could not be saved.', 'portalcove' ), 500 );
	}
	/**
	 * Delete an unused manageable role; assigned users require reassignment first.
	 *
	 * @since 0.1.0
	 * @param array  $actor Trusted request actor.
	 * @param string $role_key Managed role identifier.
	 * @param array  $context Trusted operation context.
	 * @return array|\WP_Error Actual deletion result or reassignment conflict.
	 */
	public function pcov_delete( array $actor, string $role_key, array $context ): array|\WP_Error {
		$config = $this->pcov_guard( $actor, 'pcov_role_delete', $role_key, $context );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		if ( ! get_role( $role_key ) || ! in_array( $role_key, $config['delegation']['manageable_roles'] ?? array(), true ) || $this->pcov_protected_role( $role_key, $config ) || get_option( 'default_role' ) === $role_key ) {
			return $this->pcov_error();
		}
		$users = get_users(
			array(
				'role'   => $role_key,
				'number' => 1,
				'fields' => 'ID',
			)
		);
		if ( array() !== $users ) {
			return $this->pcov_error( 'pcov_state_conflict', __( 'Reassign every user of this role before deleting it.', 'portalcove' ), 409 );
		}
		$delegation                     = $config['delegation'];
		$delegation['manageable_roles'] = array_values( array_diff( $delegation['manageable_roles'] ?? array(), array( $role_key ) ) );
		$delegation['assignable_roles'] = array_values( array_diff( $delegation['assignable_roles'] ?? array(), array( $role_key ) ) );
		$reserved                       = $this->pcov_definitions->pcov_cas_settings( 'access', array( 'values' => array( 'delegation' => $delegation ) ), $config['revision'] );
		if ( is_wp_error( $reserved ) ) {
			return $reserved; }
		$config['revision'] = $reserved['revision'];
		remove_role( $role_key );
		return null === get_role( $role_key ) ? $this->pcov_result( $context, 'deleted', $role_key, array( 'access_revision' => $config['revision'] ) ) : $this->pcov_error( 'pcov_storage_failed', __( 'The role could not be deleted.', 'portalcove' ), 500 );
	}
	/**
	 * Apply policy and a fresh configuration revision before mutation.
	 *
	 * @since 0.1.0
	 * @param array  $actor Trusted actor.
	 * @param string $operation Fixed action.
	 * @param string $role_key Native role key.
	 * @param array  $context Trusted command context.
	 * @return array|\WP_Error Current values and revision.
	 */
	private function pcov_guard( array $actor, string $operation, string $role_key, array $context ): array|\WP_Error {
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'role',
				'id'       => '' === $role_key ? null : $role_key,
				'type'     => null,
				'revision' => null,
			),
			$context
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$record = $this->pcov_settings->pcov_read();
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( 'pcov_role_list' !== $operation && ( ! is_int( $context['expected_revision'] ?? null ) || $context['expected_revision'] !== $record['revision'] || ! is_string( $context['operation_id'] ?? null ) || '' === $context['operation_id'] ) ) {
			return $this->pcov_error( 'pcov_revision_conflict', __( 'Access settings changed. Reload before changing roles.', 'portalcove' ), 409 );
		}
		if ( ! is_array( $record['values']['delegation'] ?? null ) ) {
			if ( 'pcov_role_list' !== $operation ) {
				return $this->pcov_error( 'pcov_setup_required', __( 'Configure role delegation limits first.', 'portalcove' ), 503 ); }
			$record['values']['delegation'] = array();
		}
		return array_merge( $record['values'], array( 'revision' => $record['revision'] ) );
	}
	/**
	 * Identify immutable privileged and selected protected roles.
	 *
	 * @since 0.1.0
	 * @param string $role_key Native role key.
	 * @param array  $config Current configuration.
	 * @return bool Whether mutation is forbidden.
	 */
	private function pcov_protected_role( string $role_key, array $config ): bool {
		return in_array( $role_key, array_merge( array( 'administrator' ), $config['delegation']['protected_roles'] ?? array() ), true );
	}
	/**
	 * Protect any role currently assigned to a configured recovery owner.
	 *
	 * @since 0.1.0
	 * @param string $role_key Native role key.
	 * @param array  $config Current configuration.
	 * @return bool Whether an owner currently holds this role.
	 */
	private function pcov_has_owner( string $role_key, array $config ): bool {
		foreach ( $config['owner_user_ids'] ?? array() as $owner_id ) {
			$owner = get_userdata( $owner_id );
			if ( $owner && in_array( $role_key, $owner->roles, true ) ) {
				return true;
			}
		}
		return false;
	}
	/**
	 * List administrative capabilities unavailable to delegated member roles.
	 *
	 * @since 0.1.0
	 * @return array Exact protected capability names.
	 */
	private function pcov_reserved_capabilities(): array {
		return Pcov_AccessSettings::pcov_reserved_capabilities();
	}
	/**
	 * Return the domain envelope after observing the native effect.
	 *
	 * @since 0.1.0
	 * @param array  $context Trusted command context.
	 * @param string $effect Observed effect.
	 * @param string $role_key Native role key.
	 * @param array  $data Safe result data.
	 * @return array OperationResult.
	 */
	private function pcov_result( array $context, string $effect, string $role_key, array $data ): array {
		return array(
			'operation_id' => $context['operation_id'],
			'effect'       => $effect,
			'resource'     => array(
				'kind'     => 'role',
				'id'       => $role_key,
				'revision' => null,
			),
			'state'        => 'active',
			'data'         => $data,
			'warnings'     => array(),
		);
	}
	/**
	 * Create a safe role error.
	 *
	 * @since 0.1.0
	 * @param string $code Stable error code.
	 * @param string $message Customer-safe message.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Domain error.
	 */
	private function pcov_error( string $code = 'pcov_forbidden', string $message = '', int $status = 403 ): \WP_Error {
		return Pcov_AccessSettings::pcov_error( $code, '' === $message ? __( 'This role change exceeds your permissions.', 'portalcove' ) : $message, $status );
	}
}
