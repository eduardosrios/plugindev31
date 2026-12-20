<?php
/**
 * Native account creation with a durable admission pointer.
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
 * Keeps native users and their admission pointer in one verified transaction.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressUserWriter {
	/**
	 * Current site database.
	 *
	 * @since 0.1.0
	 * @var \wpdb
	 */
	private \wpdb $pcov_database;
	/**
	 * Canonical request repository.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Tracks only this connection's nested owned locks.
	 *
	 * @since 0.1.0
	 * @var array<string,int>
	 */
	private array $pcov_locks = array();
	/**
	 * Binds the actual native connection and request authority.
	 *
	 * @since 0.1.0
	 * @param \wpdb                     $database Current site database.
	 * @param Pcov_DefinitionRepository $definitions Canonical definitions.
	 */
	public function __construct( \wpdb $database, Pcov_DefinitionRepository $definitions ) {
		$this->pcov_database    = $database;
		$this->pcov_definitions = $definitions;
	}
	/**
	 * Runs one synchronous action under an exclusive connection-owned lock.
	 *
	 * @since 0.1.0
	 * @param string   $identity Internal finite identity or user lock key.
	 * @param callable $action Action invoked exactly once after acquisition.
	 * @return mixed Actual action result or a safe lock refusal.
	 */
	public function pcov_locked( string $identity, callable $action ): mixed {
		if ( '' === $identity || 512 < strlen( $identity ) ) {
			return self::pcov_error( 'pcov_account_lock_invalid', 400 );
		}
		$name = 'pcov-account-' . substr( hash( 'sha256', $this->pcov_database->dbname . '|' . $this->pcov_database->prefix . '|' . $identity ), 0, 48 );
		if ( isset( $this->pcov_locks[ $name ] ) ) {
			++$this->pcov_locks[ $name ];
		} else {
			$locked = $this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT GET_LOCK(%s,5)', $name ) );
			if ( '1' !== (string) $locked ) {
				return self::pcov_error( 'pcov_account_busy', 409 );
			}
			$this->pcov_locks[ $name ] = 1;
		}
		try {
			return $action();
		} finally {
			--$this->pcov_locks[ $name ];
			if ( 0 === $this->pcov_locks[ $name ] ) {
				unset( $this->pcov_locks[ $name ] );
				$this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
			}
		}
	}
	/**
	 * Serializes native password changes independently of identity creation.
	 *
	 * @since 0.1.0
	 * @param int      $user_id Actual native user ID.
	 * @param callable $action Native credential action.
	 * @return mixed Actual native result or lock refusal.
	 */
	public function pcov_user_locked( int $user_id, callable $action ): mixed {
		return 0 < $user_id ? $this->pcov_locked( 'credential:' . $user_id, $action ) : self::pcov_error( 'pcov_account_invalid', 400 );
	}
	/**
	 * Creates or recovers only the exact pending request's native identity.
	 *
	 * Native user hooks may execute before commit. They are not accepted domain
	 * completion, publication or notification boundaries.
	 *
	 * @since 0.1.0
	 * @param array $data Finite current compiled native fields and ephemeral password.
	 * @param int   $request_id Actual pending canonical request.
	 * @param array $context Trusted command context; never persisted here.
	 * @return \WP_User|\WP_Error Actual committed native identity only.
	 */
	public function pcov_create( #[\SensitiveParameter] array $data, int $request_id, array $context ): \WP_User|\WP_Error {
		$request = $this->pcov_definitions->pcov_get_definition( 'account_request', $request_id );
		if ( is_wp_error( $request ) || ! is_array( $request ) || 'pending' !== ( $request['state'] ?? null ) || null !== ( $request['payload']['user_id'] ?? null ) || ( $data['user_login'] ?? null ) !== ( $request['payload']['identity']['user_login'] ?? null ) || ( $data['user_email'] ?? null ) !== ( $request['payload']['identity']['user_email'] ?? null ) || ( $data['role'] ?? null ) !== ( $request['payload']['role'] ?? null ) || ( $data['meta_input']['pcov_account_request_id'] ?? null ) !== $request_id || ! is_string( $context['operation_id'] ?? null ) ) {
			return self::pcov_error( 'pcov_account_request_invalid', 409 );
		}
		$allowed = array( 'user_login', 'user_email', 'user_pass', 'role', 'user_url', 'display_name', 'first_name', 'last_name', 'nickname', 'description', 'meta_input' );
		if ( array_diff( array_keys( $data ), $allowed ) || ! is_string( $data['user_pass'] ?? null ) || '' === $data['user_pass'] || 4096 < strlen( $data['user_pass'] ) || ! is_array( $data['meta_input'] ?? null ) || ! is_string( $data['role'] ?? null ) || ! is_string( $data['user_login'] ?? null ) || ! validate_username( $data['user_login'] ) || ! is_string( $data['user_email'] ?? null ) || ! is_email( $data['user_email'] ) ) {
			return self::pcov_error( 'pcov_account_fields_invalid', 422 );
		}
		$role = get_role( $data['role'] );
		if ( ! $role instanceof \WP_Role || 'administrator' === $data['role'] || array_intersect( array_keys( array_filter( $role->capabilities ) ), array( 'manage_options', 'pcov_manage', 'create_users', 'edit_users', 'promote_users', 'delete_users', 'install_plugins', 'activate_plugins', 'update_plugins', 'install_themes', 'switch_themes', 'update_themes', 'edit_plugins', 'edit_themes', 'update_core', 'import', 'export' ) ) ) {
			return self::pcov_error( 'pcov_account_role_forbidden', 403 );
		}
		foreach ( array_keys( $data['meta_input'] ) as $key ) {
			if ( 'pcov_account_request_id' !== $key && ( ! is_string( $key ) || ! preg_match( '/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/D', $key ) || str_starts_with( $key, 'pcov_' ) || preg_match( '/(?:capabilities|user_level|session_tokens|activation_key|reset_key)/i', $key ) ) ) {
				return self::pcov_error( 'pcov_account_fields_forbidden', 403 );
			}
		}
		$keys = array( 'identity-email:' . strtolower( trim( $data['user_email'] ) ), 'identity-login:' . strtolower( $data['user_login'] ) );
		sort( $keys, SORT_STRING );
		return $this->pcov_locked( $keys[0], fn() => $this->pcov_locked( $keys[1], fn() => $this->pcov_insert( $data, $request_id ) ) );
	}
	/**
	 * Performs the native write after both normalized identity locks are held.
	 *
	 * @since 0.1.0
	 * @param array $data Current allowlisted native input.
	 * @param int   $request_id Current canonical request ID.
	 * @return \WP_User|\WP_Error Actual committed or recovered user.
	 */
	private function pcov_insert( #[\SensitiveParameter] array $data, int $request_id ): \WP_User|\WP_Error {
		$request = $this->pcov_definitions->pcov_get_definition( 'account_request', $request_id );
		if ( is_wp_error( $request ) || ! is_array( $request ) || 'pending' !== ( $request['state'] ?? null ) || null !== ( $request['payload']['user_id'] ?? null ) || ( $request['payload']['identity']['user_login'] ?? null ) !== $data['user_login'] || ( $request['payload']['identity']['user_email'] ?? null ) !== $data['user_email'] ) {
			return self::pcov_error( 'pcov_account_request_invalid', 409 ); }
		foreach ( array( $this->pcov_database->users, $this->pcov_database->usermeta ) as $table ) {
			$engine = $this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
			if ( ! is_string( $engine ) || 'INNODB' !== strtoupper( $engine ) ) {
				return self::pcov_error( 'pcov_account_transaction_unavailable', 503 );
			}
		}
		$existing_login = get_user_by( 'login', $data['user_login'] );
		$existing_email = get_user_by( 'email', $data['user_email'] );
		if ( $existing_login instanceof \WP_User || $existing_email instanceof \WP_User ) {
			if ( $existing_login instanceof \WP_User && $existing_email instanceof \WP_User && (int) $existing_login->ID === (int) $existing_email->ID && $this->pcov_matches( $existing_login, $data, $request_id ) ) {
				return $existing_login;
			}
			return self::pcov_error( 'pcov_account_identity_exists', 409 );
		}
		if ( '0' !== (string) $this->pcov_database->get_var( 'SELECT @@in_transaction' ) || false === $this->pcov_database->query( 'START TRANSACTION' ) ) {
			return self::pcov_error( 'pcov_account_transaction_unavailable', 503 );
		}
		$id        = 0;
		$committed = false;
		try {
			$created = wp_insert_user( $data );
			if ( is_wp_error( $created ) || ! is_int( $created ) || 1 > $created ) {
				return self::pcov_error( 'pcov_account_creation_failed', 503 );
			}
			$id = $created;
			clean_user_cache( $id );
			$user = get_userdata( $id );
			if ( ! $user instanceof \WP_User || ! $this->pcov_matches( $user, $data, $request_id ) || ! wp_check_password( $data['user_pass'], $user->user_pass, $id ) ) {
				return self::pcov_error( 'pcov_account_creation_unresolved', 409 );
			}
			if ( false === $this->pcov_database->query( 'COMMIT' ) ) {
				return self::pcov_error( 'pcov_account_creation_unresolved', 409 );
			}
			$committed = true;
			clean_user_cache( $id );
			$user = get_userdata( $id );
			return $user instanceof \WP_User && $this->pcov_matches( $user, $data, $request_id ) ? $user : self::pcov_error( 'pcov_account_creation_unresolved', 409 );
		} catch ( \Throwable $error ) {
			return self::pcov_error( 'pcov_account_creation_unresolved', 409 );
		} finally {
			if ( ! $committed ) {
				$this->pcov_database->query( 'ROLLBACK' );
			}
			if ( 0 < $id ) {
				clean_user_cache( $id );
			}
			wp_cache_delete( $data['user_login'], 'userlogins' );
			wp_cache_delete( $data['user_email'], 'useremail' );
		}
	}
	/**
	 * Reads the actual pointer, identity and least-privilege role after each write.
	 *
	 * @since 0.1.0
	 * @param \WP_User $user Actual native identity.
	 * @param array    $data Current finite native data.
	 * @param int      $request_id Canonical admission request ID.
	 * @return bool Whether the committed identity matches exactly.
	 */
	private function pcov_matches( \WP_User $user, array $data, int $request_id ): bool {
		$pointers = get_user_meta( (int) $user->ID, 'pcov_account_request_id', false );
		return 1 === count( $pointers ) && (string) $pointers[0] === (string) $request_id && $user->user_login === $data['user_login'] && 0 === strcasecmp( $user->user_email, $data['user_email'] ) && array( $data['role'] ) === array_values( $user->roles );
	}
	/**
	 * Returns safe account failures without SQL, identity or password details.
	 *
	 * @since 0.1.0
	 * @param string $code Finite failure code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe refusal.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The account could not be created safely. Review its current request before trying again.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
