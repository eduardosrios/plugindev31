<?php
/**
 * Access configuration and safe domain errors.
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
 * Reads revisioned access settings without converting missing facts into grants.
 *
 * @since 0.1.0
 */
final class Pcov_AccessSettings {
	/**
	 * Definition repository.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_repository;

	/**
	 * Optional write policy, required for the settings command.
	 *
	 * @var Pcov_Policy|null
	 */
	private ?Pcov_Policy $pcov_policy;
	/**
	 * Construct the settings reader.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $repository Current saved definitions.
	 * @param Pcov_Policy|null          $policy Policy required for configuration writes.
	 */
	public function __construct( Pcov_DefinitionRepository $repository, ?Pcov_Policy $policy = null ) {
		$this->pcov_repository = $repository;
		$this->pcov_policy     = $policy;
	}
	/**
	 * Read the current revision and values.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Saved settings or a storage error.
	 */
	public function pcov_read(): array|\WP_Error {
		$record = $this->pcov_repository->pcov_get_settings( 'access' );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( ! isset( $record['revision'], $record['values'] ) || ! is_int( $record['revision'] ) || ! is_array( $record['values'] ) ) {
			return self::pcov_error( 'pcov_storage_failed', __( 'Access settings could not be read.', 'portalcove' ), 500 );
		}
		return $record;
	}
	/**
	 * Construct a safe domain error.
	 *
	 * @since 0.1.0
	 * @param string $code Stable code.
	 * @param string $message Customer-safe message.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Domain error.
	 */
	public static function pcov_error( string $code, string $message, int $status = 403 ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
				'retry_after'  => null,
			)
		);
	}
	/**
	 * Intersect saved authentication, role and exact-user constraints.
	 *
	 * @since 0.1.0
	 * @param array $audience Saved constraints, never request parameters.
	 * @param array $actor Revalidated actor.
	 * @return bool Whether all populated constraints match.
	 */
	public static function pcov_audience( array $audience, array $actor ): bool {
		$is_user        = in_array( $actor['kind'] ?? null, array( 'user', 'scheduled' ), true ) && is_int( $actor['user_id'] ?? null );
		$authentication = $audience['authentication'] ?? 'any';
		if ( ! in_array( $authentication, array( 'any', 'logged_in', 'logged_out' ), true ) || ( 'logged_in' === $authentication && ! $is_user ) || ( 'logged_out' === $authentication && $is_user ) ) {
			return false;
		}
		if ( isset( $audience['user_ids'] ) && ( ! is_array( $audience['user_ids'] ) || ( array() !== $audience['user_ids'] && ! in_array( $actor['user_id'] ?? null, $audience['user_ids'], true ) ) ) ) {
			return false;
		}
		if ( isset( $audience['roles'] ) ) {
			if ( ! is_array( $audience['roles'] ) ) {
				return false;
			}
			if ( array() !== $audience['roles'] ) {
				$user = $is_user ? get_userdata( $actor['user_id'] ) : false;
				if ( ! $user || ! array_intersect( $user->roles, $audience['roles'] ) ) {
					return false;
				}
			}
		}
		return true;
	}
	/**
	 * Save only the access screen's narrow patch, retaining omitted restrictions.
	 *
	 * @since 0.1.0
	 * @param array $actor Trusted configuration actor.
	 * @param array $input Typed operations, backend and delegation patch from the access screen.
	 * @param array $context Expected settings revision and operation ID.
	 * @return array|\WP_Error Actual revisioned settings snapshot.
	 */
	public function pcov_save( array $actor, array $input, array $context ): array|\WP_Error {
		if ( null === $this->pcov_policy ) {
			return self::pcov_error( 'pcov_dependency_unavailable', __( 'Access saving is unavailable.', 'portalcove' ), 503 ); }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_settings_save',
			array(
				'kind'     => 'definition',
				'type'     => 'access',
				'id'       => null,
				'revision' => $context['expected_revision'] ?? null,
			),
			array()
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$record = $this->pcov_read();
		if ( is_wp_error( $record ) ) {
			return $record; }
		if ( ! is_int( $context['expected_revision'] ?? null ) || $record['revision'] !== $context['expected_revision'] ) {
			return self::pcov_error( 'pcov_revision_conflict', __( 'Access settings changed. Reload before saving.', 'portalcove' ), 409 ); }
		if ( array_diff( array_keys( $input ), array( 'operations', 'backend', 'delegation' ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', __( 'This access settings patch is invalid.', 'portalcove' ), 400 ); }
		foreach ( $input as $section ) {
			if ( ! is_array( $section ) ) {
				return self::pcov_error( 'pcov_invalid_request', __( 'An access settings section is invalid.', 'portalcove' ), 400 ); }
		}
		$values     = $record['values'];
		$patch      = array();
		$operations = array( 'pcov_content_list', 'pcov_content_read', 'pcov_content_create', 'pcov_content_edit', 'pcov_content_trash', 'pcov_content_delete', 'pcov_asset_begin' );
		if ( isset( $input['operations'] ) ) {
			if ( ! is_array( $input['operations'] ) || array_diff( array_keys( $input['operations'] ), $operations ) ) {
				return self::pcov_error( 'pcov_invalid_request', __( 'A workflow permission is invalid.', 'portalcove' ), 400 ); }
			$patch['operations'] = $values['operations'] ?? array();
			foreach ( $input['operations'] as $operation => $rule ) {
				if ( ! is_array( $rule ) || array_diff( array_keys( $rule ), array( 'audience', 'ownership', 'enabled' ) ) || ( array_key_exists( 'ownership', $rule ) && ! in_array( $rule['ownership'], array( 'own', 'all' ), true ) ) ) {
					return self::pcov_error( 'pcov_invalid_request', __( 'A content scope is invalid.', 'portalcove' ), 400 ); }
				if ( ( array_key_exists( 'enabled', $rule ) && ! is_bool( $rule['enabled'] ) ) || ( 'pcov_asset_begin' === $operation && array_key_exists( 'ownership', $rule ) ) ) {
					return self::pcov_error( 'pcov_invalid_request', __( 'The upload or workflow permission is invalid.', 'portalcove' ), 400 ); }
				$existing = $patch['operations'][ $operation ] ?? array();
				if ( array_key_exists( 'enabled', $rule ) ) {
					$existing['enabled'] = $rule['enabled']; }
				if ( array_key_exists( 'audience', $rule ) ) {
					$audience = $this->pcov_validate_audience_patch( $rule['audience'] );
					if ( is_wp_error( $audience ) ) {
						return $audience; }
					$existing['audience'] = array_replace( $existing['audience'] ?? array(), $audience );
				}
				if ( isset( $rule['ownership'] ) ) {
					$existing['ownership'] = $rule['ownership']; }
				$patch['operations'][ $operation ] = $existing;
			}
		}
		if ( isset( $input['backend'] ) ) {
			$backend = $input['backend'];
			if ( ! is_array( $backend ) || array_diff( array_keys( $backend ), array( 'enabled', 'audience', 'allowed_scripts' ) ) || ( array_key_exists( 'enabled', $backend ) && ! is_bool( $backend['enabled'] ) ) || ( array_key_exists( 'allowed_scripts', $backend ) && ( ! is_array( $backend['allowed_scripts'] ) || array_diff( $backend['allowed_scripts'], array( 'profile.php' ) ) ) ) ) {
				return self::pcov_error( 'pcov_invalid_request', __( 'A backend access setting is invalid.', 'portalcove' ), 400 ); }
			$existing = $values['backend'] ?? array();
			if ( array_key_exists( 'audience', $backend ) ) {
				$audience = $this->pcov_validate_audience_patch( $backend['audience'] );
				if ( is_wp_error( $audience ) ) {
					return $audience; }
				$backend['audience'] = array_replace( $existing['audience'] ?? array(), $audience );
			}
			if ( true === ( $backend['enabled'] ?? false ) ) {
				$owner_available = false;
				foreach ( $values['owner_user_ids'] ?? array() as $owner_id ) {
					if ( is_int( $owner_id ) && get_userdata( $owner_id ) && user_can( $owner_id, 'manage_options' ) && user_can( $owner_id, 'pcov_manage' ) ) {
						$owner_available = true; }
				}
				if ( ! $owner_available ) {
					return self::pcov_error( 'pcov_setup_required', __( 'Configure a recovery owner before restricting backend access.', 'portalcove' ), 503 ); }
			}
			$patch['backend'] = array_replace( $existing, $backend );
		}
		if ( isset( $input['delegation'] ) ) {
			if ( ! in_array( $actor['user_id'], $values['owner_user_ids'] ?? array(), true ) || ! user_can( $actor['user_id'], 'promote_users' ) ) {
				return self::pcov_error( 'pcov_forbidden', __( 'Only a recovery owner can change role delegation limits.', 'portalcove' ) ); }
			$limits = $input['delegation'];
			if ( array_diff( array_keys( $limits ), array( 'grantable_capabilities', 'assignable_roles', 'protected_roles', 'protected_user_ids' ) ) ) {
				return self::pcov_error( 'pcov_invalid_request', __( 'The role delegation limits are invalid.', 'portalcove' ), 400 ); }
			$allowed_caps = self::pcov_capability_options( $actor['user_id'] );
			foreach ( $limits as $key => $list ) {
				if ( ! is_array( $list ) || ! array_is_list( $list ) || count( $list ) > 1000 ) {
					return self::pcov_error( 'pcov_invalid_request', __( 'A delegation selection is invalid.', 'portalcove' ), 400 ); }
				foreach ( $list as $entry ) {
					if ( 'grantable_capabilities' === $key ) {
						$valid = is_string( $entry ) && in_array( $entry, $allowed_caps, true ); } elseif ( 'protected_user_ids' === $key ) {
						$valid = is_int( $entry ) && $entry > 0 && (bool) get_userdata( $entry ); } else {
							$valid = is_string( $entry ) && null !== get_role( $entry ); }
						if ( ! $valid ) {
							return self::pcov_error( 'pcov_invalid_request', __( 'A delegation capability, role or user is invalid.', 'portalcove' ), 400 ); }
				}
			}
			$limits = array_replace( $values['delegation'] ?? array(), $limits );
			foreach ( $limits['assignable_roles'] ?? array() as $role_key ) {
				$role = get_role( $role_key );
				if ( null === $role ) {
					return self::pcov_error( 'pcov_state_conflict', __( 'A delegated role no longer exists. Reload before saving.', 'portalcove' ), 409 ); }
				if ( 'administrator' === $role_key || in_array( $role_key, $limits['protected_roles'] ?? array(), true ) ) {
					return self::pcov_error( 'pcov_forbidden', __( 'A protected role cannot be delegated.', 'portalcove' ) ); }
				foreach ( $role->capabilities as $capability => $grant ) {
					if ( true === $grant && ! in_array( $capability, $limits['grantable_capabilities'] ?? array(), true ) ) {
						return self::pcov_error( 'pcov_forbidden', __( 'Every assigned role capability must fit within the delegation limit.', 'portalcove' ) ); }
				}
			}
			$patch['delegation'] = $limits;
		}
		return $this->pcov_repository->pcov_cas_settings( 'access', array( 'values' => $patch ), $record['revision'] );
	}
	/**
	 * Validate only roles and exact users while retaining all omitted selectors.
	 *
	 * @since 0.1.0
	 * @param mixed $audience Candidate narrow audience patch.
	 * @return array|\WP_Error Validated patch or error.
	 */
	private function pcov_validate_audience_patch( mixed $audience ): array|\WP_Error {
		if ( ! is_array( $audience ) || array_diff( array_keys( $audience ), array( 'roles', 'user_ids' ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', __( 'The audience is invalid.', 'portalcove' ), 400 ); }
		foreach ( $audience as $key => $ids ) {
			if ( ! is_array( $ids ) || count( $ids ) > 2000 || ! array_is_list( $ids ) ) {
				return self::pcov_error( 'pcov_invalid_request', __( 'The audience selection is invalid.', 'portalcove' ), 400 ); }
			foreach ( $ids as $id ) {
				if ( ( 'roles' === $key && ( ! is_string( $id ) || ! get_role( $id ) ) ) || ( 'user_ids' === $key && ( ! is_int( $id ) || $id < 1 || ! get_userdata( $id ) ) ) ) {
					return self::pcov_error( 'pcov_invalid_request', __( 'An audience role or user no longer exists.', 'portalcove' ), 400 ); }
			}
		}
		return $audience;
	}
	/**
	 * List native capabilities that an owner may explicitly delegate.
	 *
	 * @since 0.1.0
	 * @param int $user_id Current native owner identity.
	 * @return array Sorted exact capability keys; nothing is granted by this list.
	 */
	public static function pcov_capability_options( int $user_id ): array {
		$options = array();
		$roles   = wp_roles()->roles;
		foreach ( $roles as $role ) {
			foreach ( $role['capabilities'] as $capability => $grant ) {
				if ( true === $grant && is_string( $capability ) && ! isset( $roles[ $capability ] ) && ! in_array( $capability, self::pcov_reserved_capabilities(), true ) && user_can( $user_id, $capability ) ) {
					$options[ $capability ] = true; }
			}
		}
		$user = get_userdata( $user_id );
		foreach ( $user ? $user->caps : array() as $capability => $grant ) {
			if ( true === $grant && is_string( $capability ) && ! isset( $roles[ $capability ] ) && ! in_array( $capability, self::pcov_reserved_capabilities(), true ) && user_can( $user_id, $capability ) ) {
				$options[ $capability ] = true; }
		}
		$keys = array_keys( $options );
		sort( $keys, SORT_STRING );
		return $keys;
	}
	/**
	 * Protect recovery, executable-code and owner-only maintenance authority.
	 *
	 * @since 0.1.0
	 * @return array Exact capabilities never granted to delegated member roles.
	 */
	public static function pcov_reserved_capabilities(): array {
		return array( 'manage_options', 'pcov_manage', 'delete_users', 'unfiltered_html', 'unfiltered_upload', 'edit_plugins', 'edit_themes', 'install_plugins', 'install_themes', 'update_plugins', 'update_themes', 'delete_plugins', 'delete_themes', 'activate_plugins', 'switch_themes', 'update_core', 'import', 'export' );
	}
}
