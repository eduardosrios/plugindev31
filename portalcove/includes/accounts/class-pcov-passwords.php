<?php
/**
 * Native password recovery, reset and authenticated password changes.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Keeps native credentials ephemeral and account admission independent of recovery.
 *
 * @since 0.1.0
 */
final class Pcov_Passwords {
	/**
	 * Current shared policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Trusted entry validation without password logging.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_entry_guard;
	/**
	 * Current purpose-specific admission reader.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_admission;
	/**
	 * Current server password policy validator.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_password_validator;
	/**
	 * Actual saved local route reader.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_routes;
	/**
	 * Actual accepted-event/C28 reset handoff.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_reset_dispatcher;
	/**
	 * Safe owner warning sink.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_warning;
	/**
	 * Root-owned per-user exclusive native credential action.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_with_user_lock;
	/**
	 * Binds finite native-account dependencies without registering routes or global hooks.
	 *
	 * @since 0.1.0
	 * @param Pcov_Policy   $policy Fresh shared policy.
	 * @param callable      $entry_guard Callable(actor,operation,context):true|WP_Error; checks actual CSRF/selected challenge/rate gates.
	 * @param callable      $admission Callable(WP_User,purpose):true|WP_Error; current configured admission is never assumed.
	 * @param callable      $password_validator Callable(WP_User,newPassword,context):true|WP_Error; no persistence/logging of the password.
	 * @param callable      $routes Callable(WP_User|null,action,requestedURL|null): finite saved local route facts.
	 * @param callable|null $reset_dispatcher Callable(WP_User,context,ephemeralLinkFactory): actual C28 OperationResult|WP_Error; null refuses setup globally.
	 * @param callable      $warning Callable(finiteCode) for the owner dashboard warning.
	 * @param callable      $with_user_lock Callable(userID,actionClosure): action result|WP_Error; executes once under an actual exclusive user lock and releases finally.
	 */
	public function __construct( Pcov_Policy $policy, callable $entry_guard, callable $admission, callable $password_validator, callable $routes, ?callable $reset_dispatcher, callable $warning, callable $with_user_lock ) {
		$this->pcov_policy             = $policy;
		$this->pcov_entry_guard        = \Closure::fromCallable( $entry_guard );
		$this->pcov_admission          = \Closure::fromCallable( $admission );
		$this->pcov_password_validator = \Closure::fromCallable( $password_validator );
		$this->pcov_routes             = \Closure::fromCallable( $routes );
		$this->pcov_reset_dispatcher   = null === $reset_dispatcher ? null : \Closure::fromCallable( $reset_dispatcher );
		$this->pcov_warning            = \Closure::fromCallable( $warning );
		$this->pcov_with_user_lock     = \Closure::fromCallable( $with_user_lock );
	}

	/**
	 * Checks the actual entry guard and shared policy before a native side effect.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current server-resolved actor.
	 * @param string $operation Exact finite authentication operation.
	 * @param array  $target Fresh account target; null ID only for public entry.
	 * @param array  $context Server-issued operation context, never posted authority.
	 * @return true|\WP_Error Current authorization or refusal.
	 */
	public function pcov_authorize_entry( array $actor, string $operation, array $target, array $context ): true|\WP_Error {
		if ( ! in_array( $operation, array( 'pcov_auth_login', 'pcov_auth_logout', 'pcov_auth_request_reset', 'pcov_auth_reset_password', 'pcov_auth_change_password', 'pcov_auth_social_sign_in' ), true ) || ! is_string( $context['operation_id'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $context['operation_id'] ) || ( $context['operation'] ?? null ) !== $operation ) {
			return $this->pcov_error( 'pcov_auth_context_invalid', 403 ); }
		$guard = ( $this->pcov_entry_guard )( $actor, $operation, $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : $this->pcov_error( 'pcov_auth_entry_denied', 403 ); }
		$decision = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		if ( ! is_string( $actor['key'] ?? null ) || ( $decision['actor_key'] ?? null ) !== $actor['key'] || ( $decision['operation'] ?? null ) !== $operation || ( $decision['target'] ?? null ) !== $target ) {
			return $this->pcov_error( 'pcov_auth_context_invalid', 403 ); }
		return true;
	}

	/**
	 * Checks fresh configured admission before the selected account action.
	 *
	 * @since 0.1.0
	 * @param \WP_User $user Actual native user.
	 * @param string   $purpose login, social_sign_in, request_reset, reset_password, or change_password.
	 * @return true|\WP_Error Current purpose-specific result with neutral safe messages.
	 */
	public function pcov_admit( \WP_User $user, string $purpose ): true|\WP_Error {
		$allowed = ( $this->pcov_admission )( $user, $purpose );
		if ( true === $allowed ) {
			return true; }
		$code     = is_wp_error( $allowed ) ? $allowed->get_error_code() : 'pcov_account_unavailable';
		$messages = array(
			'pcov_account_pending'    => __( 'Your account is awaiting approval.', 'portalcove' ),
			'pcov_account_unverified' => __( 'Verify your email address before signing in.', 'portalcove' ),
			'pcov_account_denied'     => __( 'This account cannot sign in.', 'portalcove' ),
		);
		return new \WP_Error(
			isset( $messages[ $code ] ) ? $code : 'pcov_account_unavailable',
			$messages[ $code ] ?? __( 'This account action is currently unavailable.', 'portalcove' ),
			array(
				'status'    => 403,
				'retryable' => false,
			)
		);
	}

	/**
	 * Returns a local permitted completion URL with an actual safe fallback.
	 *
	 * @since 0.1.0
	 * @param \WP_User|null $user Authenticated/target user where applicable.
	 * @param string        $action login, logout, reset, or change.
	 * @param string|null   $requested Optional user request, requiring explicit reader authorization.
	 * @return string|\WP_Error Valid local completion destination.
	 */
	public function pcov_destination( ?\WP_User $user, string $action, ?string $requested = null ): string|\WP_Error {
		$routes = ( $this->pcov_routes )( $user, $action, $requested );
		if ( is_wp_error( $routes ) ) {
			return $routes; }
		if ( ! is_array( $routes ) ) {
			return $this->pcov_error( 'pcov_auth_routes_unavailable', 503 ); }
		$candidates = array();
		if ( null !== $requested && true === ( $routes['requested_allowed'] ?? false ) ) {
			$candidates[] = $requested; }
		if ( 'login' === $action && null !== $user && is_array( $routes['role_login_redirects'] ?? null ) ) {
			foreach ( $user->roles as $role ) {
				if ( isset( $routes['role_login_redirects'][ $role ] ) ) {
					$candidates[] = $routes['role_login_redirects'][ $role ];
					break; }
			}
		}
		$candidates[] = $routes[ $action . '_redirect' ] ?? null;
		if ( 'login' === $action && true === ( $routes['portal_usable'] ?? false ) ) {
			$candidates[] = $routes['portal_url'] ?? null; }
		$candidates[] = $routes['fallback_url'] ?? null;
		$candidates[] = home_url( '/' );
		foreach ( $candidates as $url ) {
			if ( ! is_string( $url ) || ! self::pcov_local_url( $url ) ) {
				continue; }
			$loop = false;
			if ( 'login' === $action ) {
				foreach ( array( 'login_url', 'recovery_url', 'reset_url' ) as $key ) {
					if ( is_string( $routes[ $key ] ?? null ) && $this->pcov_same_route( $url, $routes[ $key ] ) ) {
						$loop = true; }
				}
			}
			if ( ! $loop ) {
				return $url; }
		}
		return $this->pcov_error( 'pcov_auth_routes_unavailable', 503 );
	}

	/**
	 * Requests recovery without revealing account existence or transport outcome.
	 *
	 * @since 0.1.0
	 * @param array $actor Current public authentication actor.
	 * @param array $input Unslashed finite login input only.
	 * @param array $context Server-issued recovery context.
	 * @return array|\WP_Error Neutral request result, never a claim of email receipt.
	 */
	public function pcov_request_reset( array $actor, #[\SensitiveParameter] array $input, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $input ), array( 'login' ) ) || ! is_string( $input['login'] ?? null ) || '' === trim( $input['login'] ) || 320 < strlen( $input['login'] ) || preg_match( '/[\r\n\x00]/', $input['login'] ) ) {
			return $this->pcov_error( 'pcov_auth_input_invalid', 400 ); }
		$allowed = $this->pcov_authorize_entry( $actor, 'pcov_auth_request_reset', self::pcov_target(), $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		if ( null === $this->pcov_reset_dispatcher ) {
			( $this->pcov_warning )( 'pcov_auth_reset_notice_unconfigured' );
			return $this->pcov_error( 'pcov_auth_reset_notice_unconfigured', 503 ); }
		$login = trim( $input['login'] );
		$user  = get_user_by( str_contains( $login, '@' ) ? 'email' : 'login', $login );
		if ( $user instanceof \WP_User && true === $this->pcov_admit( $user, 'request_reset' ) ) {
			$link    = null;
			$factory = function () use ( $user, &$link ): string|\WP_Error {
				if ( null === $link ) {
					$link = $this->pcov_reset_link( $user ); }
				return $link;
			};
			try {
				$notice = ( $this->pcov_reset_dispatcher )( $user, $context, $factory ); } catch ( \Throwable $error ) {
				$notice = $this->pcov_error( 'pcov_auth_reset_notice_unresolved', 503 ); }
				if ( is_wp_error( $notice ) || ! is_array( $notice ) || ! in_array( $notice['state'] ?? null, array( 'accepted', 'queued', 'retrying', 'failed', 'uncertain', 'cancelled', 'sending', 'disabled', 'mixed' ), true ) ) {
					( $this->pcov_warning )( 'pcov_auth_reset_notice_unresolved' ); } elseif ( ! in_array( $notice['state'], array( 'accepted', 'queued', 'retrying' ), true ) ) {
						( $this->pcov_warning )( 'pcov_auth_reset_notice_unavailable' ); }
		}
		return self::pcov_result(
			$context,
			'accepted',
			'recovery_requested',
			null,
			array(
				'message'      => __( 'If an eligible account matches, recovery instructions will be sent.', 'portalcove' ),
				'redirect_url' => null,
			)
		);
	}

	/**
	 * Completes a native one-use reset under the actual per-user exclusive guard.
	 *
	 * @since 0.1.0
	 * @param array $actor Current public authentication actor.
	 * @param array $input Ephemeral login/key/new_password/confirm_password only.
	 * @param array $context Server-issued reset context.
	 * @return array|\WP_Error Actual reset result or invalid/expired-key refusal.
	 */
	public function pcov_reset_password( array $actor, #[\SensitiveParameter] array $input, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $input ), array( 'login', 'key', 'new_password', 'confirm_password' ) ) || ! $this->pcov_reset_input( $input ) ) {
			return $this->pcov_error( 'pcov_auth_reset_invalid', 400 ); }
		$allowed = $this->pcov_authorize_entry( $actor, 'pcov_auth_reset_password', self::pcov_target(), $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		$initial = check_password_reset_key( $input['key'], $input['login'] );
		if ( ! $initial instanceof \WP_User ) {
			return $this->pcov_error( 'pcov_auth_reset_invalid', 400 ); }
		$current_id = get_current_user_id();
		if ( 0 !== $current_id && $current_id !== (int) $initial->ID ) {
			return $this->pcov_error( 'pcov_auth_session_active', 409 ); }
		$done   = false;
		$result = ( $this->pcov_with_user_lock )(
			(int) $initial->ID,
			function () use ( $input, $actor, $context, &$done ): array|\WP_Error {
				if ( $done ) {
					return $this->pcov_error( 'pcov_auth_action_repeated', 409 );
				} $done = true;
				$user   = check_password_reset_key( $input['key'], $input['login'] );
				if ( ! $user instanceof \WP_User ) {
					return $this->pcov_error( 'pcov_auth_reset_invalid', 400 ); }
				$allowed = $this->pcov_authorize_entry( $actor, 'pcov_auth_reset_password', self::pcov_target(), $context );
				if ( is_wp_error( $allowed ) ) {
					return $allowed; }
				$admission = $this->pcov_admit( $user, 'reset_password' );
				if ( is_wp_error( $admission ) ) {
					return $admission; }
				$validated = $this->pcov_validate_password( $user, $input, $context );
				if ( is_wp_error( $validated ) ) {
					return $validated; }
				$redirect = $this->pcov_destination( $user, 'reset' );
				if ( is_wp_error( $redirect ) ) {
					return $redirect; }
				reset_password( $user, $input['new_password'] );
				$fresh = get_userdata( (int) $user->ID );
				if ( ! $fresh instanceof \WP_User || ! wp_check_password( $input['new_password'], $fresh->user_pass, (int) $fresh->ID ) || ! is_wp_error( check_password_reset_key( $input['key'], $input['login'] ) ) ) {
					return $this->pcov_error( 'pcov_auth_password_unresolved', 503 ); }
				\WP_Session_Tokens::get_instance( (int) $user->ID )->destroy_all();
				if ( get_current_user_id() === (int) $user->ID ) {
					wp_clear_auth_cookie();
					wp_set_current_user( 0 ); }
				return self::pcov_result(
					$context,
					'updated',
					'password_reset',
					null,
					array(
						'message'      => __( 'Your password has been reset. Sign in with the new password.', 'portalcove' ),
						'redirect_url' => $redirect,
					)
				);
			}
		);
		return is_wp_error( $result ) || ( $done && is_array( $result ) ) ? $result : $this->pcov_error( 'pcov_auth_password_unresolved', 503 );
	}

	/**
	 * Changes only the current user's password after confirming the current password.
	 *
	 * @since 0.1.0
	 * @param array $actor Current authenticated user actor.
	 * @param array $input Ephemeral current_password/new_password/confirm_password only.
	 * @param array $context Server-issued current-user change context.
	 * @return array|\WP_Error Actual change result; no replacement login session is created.
	 */
	public function pcov_change_password( array $actor, #[\SensitiveParameter] array $input, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $input ), array( 'current_password', 'new_password', 'confirm_password' ) ) || ! is_string( $input['current_password'] ?? null ) || '' === $input['current_password'] || 4096 < strlen( $input['current_password'] ) || str_contains( $input['current_password'], "\x00" ) || ! is_string( $input['new_password'] ?? null ) || ! is_string( $input['confirm_password'] ?? null ) ) {
			return $this->pcov_error( 'pcov_auth_input_invalid', 400 ); }
		$id = get_current_user_id();
		if ( 1 > $id || 'user' !== ( $actor['kind'] ?? null ) || ( $actor['user_id'] ?? null ) !== $id ) {
			return $this->pcov_error( 'pcov_auth_required', 401 ); }
		$allowed = $this->pcov_authorize_entry( $actor, 'pcov_auth_change_password', self::pcov_target( $id ), $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		$done   = false;
		$result = ( $this->pcov_with_user_lock )(
			$id,
			function () use ( $actor, $input, $context, $id, &$done ): array|\WP_Error {
				if ( $done ) {
					return $this->pcov_error( 'pcov_auth_action_repeated', 409 );
				} $done = true;
				$user   = get_userdata( $id );
				if ( get_current_user_id() !== $id || ! $user instanceof \WP_User || ! wp_check_password( $input['current_password'], $user->user_pass, $id ) ) {
					return $this->pcov_error( 'pcov_auth_password_invalid', 403 ); }
				$allowed = $this->pcov_authorize_entry( $actor, 'pcov_auth_change_password', self::pcov_target( $id ), $context );
				if ( is_wp_error( $allowed ) ) {
					return $allowed; }
				$admission = $this->pcov_admit( $user, 'change_password' );
				if ( is_wp_error( $admission ) ) {
					return $admission; }
				if ( '' === $input['new_password'] && '' === $input['confirm_password'] ) {
					return self::pcov_result(
						$context,
						'unchanged',
						'password_unchanged',
						$id,
						array(
							'message'      => __( 'Your existing password is unchanged.', 'portalcove' ),
							'redirect_url' => null,
						)
					); }
				$validated = $this->pcov_validate_password( $user, $input, $context );
				if ( is_wp_error( $validated ) ) {
					return $validated; }
				$redirect = $this->pcov_destination( $user, 'change' );
				if ( is_wp_error( $redirect ) ) {
					return $redirect; }
				reset_password( $user, $input['new_password'] );
				$fresh = get_userdata( $id );
				if ( ! $fresh instanceof \WP_User || ! wp_check_password( $input['new_password'], $fresh->user_pass, $id ) || '' !== $fresh->user_activation_key ) {
					return $this->pcov_error( 'pcov_auth_password_unresolved', 503 ); }
				\WP_Session_Tokens::get_instance( $id )->destroy_all();
				wp_clear_auth_cookie();
				wp_set_current_user( 0 );
				return self::pcov_result(
					$context,
					'updated',
					'password_changed',
					null,
					array(
						'message'      => __( 'Your password has changed. Sign in again with the new password.', 'portalcove' ),
						'redirect_url' => $redirect,
					)
				);
			}
		);
		return is_wp_error( $result ) || ( $done && is_array( $result ) ) ? $result : $this->pcov_error( 'pcov_auth_password_unresolved', 503 );
	}

	/**
	 * Provides current reset-key validity without consuming or exposing account data.
	 *
	 * @since 0.1.0
	 * @param string $login Ephemeral native login from the reset request.
	 * @param string $key Ephemeral native key from the reset request.
	 * @return true|\WP_Error Whether the reset form may be rendered.
	 */
	public function pcov_inspect_reset( string $login, #[\SensitiveParameter] string $key ): true|\WP_Error {
		if ( ! $this->pcov_reset_input(
			array(
				'login'            => $login,
				'key'              => $key,
				'new_password'     => 'inspection-only',
				'confirm_password' => 'inspection-only',
			)
		) ) {
			return $this->pcov_error( 'pcov_auth_reset_invalid', 400 ); }
		$user = check_password_reset_key( $key, $login );
		return $user instanceof \WP_User ? true : $this->pcov_error( 'pcov_auth_reset_invalid', 400 );
	}

	/**
	 * Builds one ephemeral native reset URL only when an actual notice renders.
	 *
	 * @since 0.1.0
	 * @param \WP_User $selected Actual accepted request's subject.
	 * @return string|\WP_Error Native key URL, never persist or log this result.
	 */
	private function pcov_reset_link( \WP_User $selected ): string|\WP_Error {
		$done   = false;
		$result = ( $this->pcov_with_user_lock )(
			(int) $selected->ID,
			function () use ( $selected, &$done ): string|\WP_Error {
				if ( $done ) {
					return $this->pcov_error( 'pcov_auth_action_repeated', 409 );
				} $done = true;
				$user   = get_userdata( (int) $selected->ID );
				if ( ! $user instanceof \WP_User ) {
					return $this->pcov_error( 'pcov_auth_reset_invalid', 400 ); }
				$admission = $this->pcov_admit( $user, 'request_reset' );
				if ( is_wp_error( $admission ) ) {
					return $admission; }
				$routes = ( $this->pcov_routes )( $user, 'reset_link', null );
				if ( ! is_array( $routes ) || ! is_string( $routes['reset_url'] ?? null ) || ! self::pcov_local_url( $routes['reset_url'] ) ) {
					return $this->pcov_error( 'pcov_auth_routes_unavailable', 503 ); }
				$key = get_password_reset_key( $user );
				if ( is_wp_error( $key ) ) {
					return $key; }
				if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9]{1,256}$/D', $key ) ) {
					return $this->pcov_error( 'pcov_auth_password_unresolved', 503 ); }
				return add_query_arg(
					array(
						'pcov_login' => $user->user_login,
						'pcov_key'   => $key,
					),
					$routes['reset_url']
				);
			}
		);
		return is_wp_error( $result ) || ( $done && is_string( $result ) ) ? $result : $this->pcov_error( 'pcov_auth_password_unresolved', 503 );
	}

	/**
	 * Checks password confirmation and the actual configured server strength policy.
	 *
	 * @since 0.1.0
	 * @param \WP_User $user Current target.
	 * @param array    $input Ephemeral password pair.
	 * @param array    $context Trusted operation facts.
	 * @return true|\WP_Error Validation result without persistence.
	 */
	private function pcov_validate_password( \WP_User $user, #[\SensitiveParameter] array $input, array $context ): true|\WP_Error {
		if ( ! is_string( $input['new_password'] ?? null ) || '' === $input['new_password'] || 4096 < strlen( $input['new_password'] ) || str_contains( $input['new_password'], "\x00" ) || ! is_string( $input['confirm_password'] ?? null ) || $input['new_password'] !== $input['confirm_password'] ) {
			return $this->pcov_error( 'pcov_auth_password_confirmation', 422 ); }
		$valid = ( $this->pcov_password_validator )( $user, $input['new_password'], $context );
		return true === $valid ? true : $this->pcov_error( 'pcov_auth_password_policy', 422 );
	}

	/**
	 * Validates native reset input types without coercing malformed credentials.
	 *
	 * @since 0.1.0
	 * @param array $input Ephemeral reset values.
	 * @return bool Whether the native lookup can safely receive the values.
	 */
	private function pcov_reset_input( array $input ): bool {
		return is_string( $input['login'] ?? null ) && '' !== $input['login'] && 320 >= strlen( $input['login'] ) && ! preg_match( '/[\r\n\x00]/', $input['login'] ) && is_string( $input['key'] ?? null ) && (bool) preg_match( '/^[A-Za-z0-9]{1,256}$/D', $input['key'] ) && is_string( $input['new_password'] ?? null ) && 4096 >= strlen( $input['new_password'] ) && is_string( $input['confirm_password'] ?? null ) && 4096 >= strlen( $input['confirm_password'] );
	}

	/**
	 * Validates same-origin absolute browser destinations independently of redirect filters.
	 *
	 * @since 0.1.0
	 * @param string $url Candidate configured browser URL.
	 * @return bool Whether its exact scheme, host and port are local and safe.
	 */
	public static function pcov_local_url( string $url ): bool {
		if ( '' === $url || 4096 < strlen( $url ) || preg_match( '/[\x00-\x20\\\\]/', $url ) ) {
			return false; }
		$parts = wp_parse_url( $url );
		$site  = wp_parse_url( home_url( '/' ) );
		return is_array( $parts ) && is_array( $site ) && in_array( $parts['scheme'] ?? null, array( 'http', 'https' ), true ) && ( $parts['scheme'] ?? null ) === ( $site['scheme'] ?? null ) && strtolower( $parts['host'] ?? '' ) === strtolower( $site['host'] ?? '' ) && ( $parts['port'] ?? null ) === ( $site['port'] ?? null ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] );
	}

	/**
	 * Detects a configured authentication route even when extra query arguments are present.
	 *
	 * @since 0.1.0
	 * @param string $candidate Validated local destination.
	 * @param string $route Configured authentication route.
	 * @return bool Whether this destination would return to that same route.
	 */
	private function pcov_same_route( string $candidate, string $route ): bool {
		if ( ! self::pcov_local_url( $route ) ) {
			return false; }
		$a = wp_parse_url( $candidate );
		$b = wp_parse_url( $route );
		if ( rtrim( $a['path'] ?? '/', '/' ) !== rtrim( $b['path'] ?? '/', '/' ) ) {
			return false; }
		parse_str( $a['query'] ?? '', $aq );
		parse_str( $b['query'] ?? '', $bq );
		foreach ( $bq as $key => $value ) {
			if ( ! array_key_exists( $key, $aq ) || $aq[ $key ] !== $value ) {
				return false; }
		}
		return true;
	}

	/**
	 * Creates the finite account target used by shared policy.
	 *
	 * @since 0.1.0
	 * @param int|null $id Current actual user ID; null for public authentication entry.
	 * @return array Current account ResourceRef and type.
	 */
	public static function pcov_target( ?int $id = null ): array {
		return array(
			'kind'     => 'user',
			'id'       => $id,
			'type'     => 'user',
			'revision' => null,
		);
	}

	/**
	 * Returns only nonsecret public authentication result fields.
	 *
	 * @since 0.1.0
	 * @param array    $context Trusted operation context.
	 * @param string   $effect Actual effect.
	 * @param string   $state Actual finite domain state.
	 * @param int|null $id Current public session user only where appropriate.
	 * @param array    $data Safe message/redirect details, never credentials.
	 * @return array OperationResult without credential or key data.
	 */
	public static function pcov_result( array $context, string $effect, string $state, ?int $id, array $data ): array {
		return array(
			'operation_id' => $context['operation_id'],
			'effect'       => $effect,
			'resource'     => array(
				'kind'     => 'user',
				'id'       => $id,
				'revision' => null,
			),
			'state'        => $state,
			'data'         => $data,
			'warnings'     => array(),
		);
	}

	/**
	 * Returns neutral finite account errors without native diagnostic details.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed safe code.
	 * @param int    $status Appropriate HTTP status.
	 * @return \WP_Error Customer-safe refusal.
	 */
	public function pcov_error( string $code, int $status ): \WP_Error {
		$message = match ( $code ) {
			'pcov_auth_session_active' => __( 'Sign out of the current account before using this action.', 'portalcove' ),
			'pcov_auth_reset_invalid' => __( 'This recovery link is invalid or expired. Request a new link.', 'portalcove' ),
			'pcov_auth_password_confirmation' => __( 'Enter matching new passwords.', 'portalcove' ),
			'pcov_auth_password_policy' => __( 'Choose a password that meets the displayed password requirements.', 'portalcove' ),
			'pcov_auth_password_invalid' => __( 'The current password could not be confirmed.', 'portalcove' ),
			'pcov_auth_required' => __( 'Sign in to continue.', 'portalcove' ),
			default => __( 'This account action could not be completed. Review the form or try again later.', 'portalcove' ),
		};
		return new \WP_Error(
			$code,
			$message,
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
