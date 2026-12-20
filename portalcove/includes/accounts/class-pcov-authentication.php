<?php
/**
 * Native frontend sign-in, sign-out and password service facade.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Preserves native sessions and checks configured admission before issuing cookies.
 *
 * @since 0.1.0
 */
final class Pcov_Authentication implements Pcov_AuthenticationService {
	/**
	 * Finite password, entry and route rules.
	 *
	 * @since 0.1.0
	 * @var Pcov_Passwords
	 */
	private Pcov_Passwords $pcov_passwords;
	/**
	 * Optional genuinely verified social identity adapter.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_social_identity;
	/**
	 * Fixed selected protection widget renderer; never a browser-selected callable.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_challenge_renderer;
	/**
	 * Synchronous native authentication attempt; never contains passwords or reset keys.
	 *
	 * @since 0.1.0
	 * @var array|null
	 */
	private ?array $pcov_attempt = null;
	/**
	 * Binds the account rules and an optional actual C48 identity resolver.
	 *
	 * @since 0.1.0
	 * @param Pcov_Passwords $passwords Explicit native account dependencies.
	 * @param callable|null  $social_identity Optional callable(verifiedIdentity,context):WP_User|WP_Error; must never set cookies or replace sessions.
	 * @param callable|null  $challenge_renderer Callable(mode,instanceID):{provider,html}|WP_Error; returns only the current selected widget holder, not scripts.
	 */
	public function __construct( Pcov_Passwords $passwords, ?callable $social_identity = null, ?callable $challenge_renderer = null ) {
		$this->pcov_passwords          = $passwords;
		$this->pcov_social_identity    = null === $social_identity ? null : \Closure::fromCallable( $social_identity );
		$this->pcov_challenge_renderer = null === $challenge_renderer ? null : \Closure::fromCallable( $challenge_renderer );
	}

	/**
	 * Authenticates native username/email credentials before admission and cookie creation.
	 *
	 * @since 0.1.0
	 * @param array $actor Current public authentication actor.
	 * @param array $input Unslashed login/password/remember and optional redirect_to.
	 * @param array $context Server-issued login context with actual entry validation.
	 * @return array|\WP_Error Actual session result or neutral credential refusal.
	 */
	public function pcov_login( array $actor, #[\SensitiveParameter] array $input, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $input ), array( 'login', 'password', 'remember', 'redirect_to' ) ) || ! is_string( $input['login'] ?? null ) || '' === trim( $input['login'] ) || 320 < strlen( $input['login'] ) || preg_match( '/[\r\n\x00]/', $input['login'] ) || ! is_string( $input['password'] ?? null ) || '' === $input['password'] || 4096 < strlen( $input['password'] ) || str_contains( $input['password'], "\x00" ) || ! is_bool( $input['remember'] ?? null ) || ( isset( $input['redirect_to'] ) && ( ! is_string( $input['redirect_to'] ) || 4096 < strlen( $input['redirect_to'] ) ) ) ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_input_invalid', 400 ); }
		$allowed = $this->pcov_passwords->pcov_authorize_entry( $actor, 'pcov_auth_login', Pcov_Passwords::pcov_target(), $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		if ( 0 !== get_current_user_id() ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_session_active', 409 ); }
		return $this->pcov_start_session(
			array(
				'user_login'    => $input['login'],
				'user_password' => $input['password'],
				'remember'      => $input['remember'],
			),
			$input['redirect_to'] ?? null,
			$context,
			'login',
			null
		);
	}

	/**
	 * Signs out only the actual current authenticated session.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-resolved user actor.
	 * @param array $context Server-issued logout context; root validates CSRF before dispatch.
	 * @return array|\WP_Error Actual sign-out result and safe local destination.
	 */
	public function pcov_logout( array $actor, array $context ): array|\WP_Error {
		$id = get_current_user_id();
		if ( 1 > $id || 'user' !== ( $actor['kind'] ?? null ) || ( $actor['user_id'] ?? null ) !== $id ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_required', 401 ); }
		$allowed = $this->pcov_passwords->pcov_authorize_entry( $actor, 'pcov_auth_logout', Pcov_Passwords::pcov_target( $id ), $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		$user = get_userdata( $id );
		if ( ! $user instanceof \WP_User ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_required', 401 ); }
		$redirect = $this->pcov_passwords->pcov_destination( $user, 'logout' );
		if ( is_wp_error( $redirect ) ) {
			return $redirect; }
		if ( headers_sent() ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_session_unavailable', 503 ); }
		wp_logout();
		if ( 0 !== get_current_user_id() ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_session_unavailable', 503 ); }
		return Pcov_Passwords::pcov_result(
			$context,
			'updated',
			'signed_out',
			null,
			array(
				'message'      => __( 'You have signed out.', 'portalcove' ),
				'redirect_url' => $redirect,
			)
		);
	}

	/**
	 * Delegates recovery to the finite native password service.
	 *
	 * @since 0.1.0
	 * @param array $actor Current authentication actor.
	 * @param array $input Unslashed login only.
	 * @param array $context Trusted request context.
	 * @return array|\WP_Error Neutral conditional recovery result.
	 */
	public function pcov_request_reset( array $actor, #[\SensitiveParameter] array $input, array $context ): array|\WP_Error {
		return $this->pcov_passwords->pcov_request_reset( $actor, $input, $context );
	}

	/**
	 * Delegates native key consumption without automatic sign-in.
	 *
	 * @since 0.1.0
	 * @param array $actor Current authentication actor.
	 * @param array $input Ephemeral native reset credentials and new-password pair.
	 * @param array $context Trusted reset context.
	 * @return array|\WP_Error Actual reset completion or refusal.
	 */
	public function pcov_reset_password( array $actor, #[\SensitiveParameter] array $input, array $context ): array|\WP_Error {
		return $this->pcov_passwords->pcov_reset_password( $actor, $input, $context );
	}

	/**
	 * Changes only the authenticated account through the same finite rules.
	 *
	 * @since 0.1.0
	 * @param array $actor Current user actor.
	 * @param array $input Ephemeral password values.
	 * @param array $context Trusted change context.
	 * @return array|\WP_Error Actual current-account password result.
	 */
	public function pcov_change_password( array $actor, #[\SensitiveParameter] array $input, array $context ): array|\WP_Error {
		return $this->pcov_passwords->pcov_change_password( $actor, $input, $context );
	}

	/**
	 * Accepts only an actual installed adapter's verified identity before native session creation.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server actor, never provider-posted authority.
	 * @param array $verified_identity Trusted C48 identity facts; raw browser data is not accepted by the root adapter.
	 * @param array $context Current server-issued social-authentication context.
	 * @return array|\WP_Error Actual signed-in result, or unavailable adapter refusal.
	 */
	public function pcov_social_sign_in( array $actor, array $verified_identity, array $context ): array|\WP_Error {
		$allowed = $this->pcov_passwords->pcov_authorize_entry( $actor, 'pcov_auth_social_sign_in', Pcov_Passwords::pcov_target(), $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		if ( 0 !== get_current_user_id() ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_session_active', 409 ); }
		if ( null === $this->pcov_social_identity ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_social_unavailable', 503 ); }
		$user = ( $this->pcov_social_identity )( $verified_identity, $context );
		if ( ! $user instanceof \WP_User || 0 !== get_current_user_id() ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_social_unavailable', 503 ); }
		return $this->pcov_start_session(
			array(
				'user_login'    => $user->user_login,
				'user_password' => '',
				'remember'      => false,
			),
			null,
			$context,
			'social_sign_in',
			$user
		);
	}

	/**
	 * Renders one independent frontend account form from trusted root-owned entry facts.
	 *
	 * @since 0.1.0
	 * @param string $mode login, recovery, logout, reset, or change.
	 * @param array  $view Trusted endpoint/ticket/nonce/links and ephemeral reset form facts, never saved credentials.
	 * @return string|\WP_Error Independent escaped form; rendering never performs an account command.
	 */
	public function pcov_render( string $mode, array $view ): string|\WP_Error {
		if ( ! in_array( $mode, array( 'login', 'recovery', 'logout', 'reset', 'change' ), true ) || ! is_string( $view['endpoint'] ?? null ) || ! Pcov_Passwords::pcov_local_url( $view['endpoint'] ) || ! is_string( $view['ticket'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_.:-]{16,256}$/D', $view['ticket'] ) || ( isset( $view['nonce'] ) && ! is_string( $view['nonce'] ) ) ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_entry_unconfigured', 503 ); }
		if ( 'reset' === $mode ) {
			if ( ! is_string( $view['login'] ?? null ) || ! is_string( $view['key'] ?? null ) ) {
				return $this->pcov_passwords->pcov_error( 'pcov_auth_reset_invalid', 400 ); }
			$valid = $this->pcov_passwords->pcov_inspect_reset( $view['login'], $view['key'] );
			if ( is_wp_error( $valid ) ) {
				return $valid; }
		}
		if ( in_array( $mode, array( 'logout', 'change' ), true ) && 1 > get_current_user_id() ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_required', 401 ); }
		if ( in_array( $mode, array( 'login', 'recovery' ), true ) && 0 !== get_current_user_id() ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_session_active', 409 ); }
		$view['mode']        = $mode;
		$view['instance_id'] = wp_unique_id( 'pcov-auth-' );
		$view['nonce']       = $view['nonce'] ?? '';
		foreach ( array( 'login_url', 'recovery_url', 'registration_url' ) as $key ) {
			if ( isset( $view[ $key ] ) && ( ! is_string( $view[ $key ] ) || ! Pcov_Passwords::pcov_local_url( $view[ $key ] ) ) ) {
				return $this->pcov_passwords->pcov_error( 'pcov_auth_routes_unavailable', 503 ); }
		}
		$view['minimum_length'] = $view['minimum_length'] ?? 12;
		if ( ! is_int( $view['minimum_length'] ) || 1 > $view['minimum_length'] || 4096 < $view['minimum_length'] ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_entry_unconfigured', 503 ); }
		if ( isset( $view['challenge_required'] ) && ! is_bool( $view['challenge_required'] ) ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_entry_unconfigured', 503 );
		}
		$view['challenge_provider'] = '';
		$view['challenge_html']     = '';
		if ( true === ( $view['challenge_required'] ?? false ) ) {
			if ( null === $this->pcov_challenge_renderer ) {
				return $this->pcov_passwords->pcov_error( 'pcov_auth_entry_unconfigured', 503 );
			}
			$challenge = ( $this->pcov_challenge_renderer )( $mode, $view['instance_id'] );
			if ( is_wp_error( $challenge ) ) {
				return $challenge;
			}
			if ( ! is_array( $challenge ) || array_diff( array_keys( $challenge ), array( 'provider', 'html' ) ) || ! in_array( $challenge['provider'] ?? null, array( 'recaptcha', 'turnstile' ), true ) || ! is_string( $challenge['html'] ?? null ) || '' === trim( $challenge['html'] ) || 16384 < strlen( $challenge['html'] ) ) {
				return $this->pcov_passwords->pcov_error( 'pcov_auth_entry_unconfigured', 503 );
			}
			$view['challenge_provider'] = $challenge['provider'];
			$view['challenge_html']     = $challenge['html'];
		}
		$pcov_auth_view = $view;
		ob_start();
		require dirname( __DIR__, 2 ) . '/public/accounts/' . ( in_array( $mode, array( 'reset', 'change' ), true ) ? 'reset.php' : 'login.php' );
		$html = ob_get_clean();
		return is_string( $html ) ? $html : $this->pcov_passwords->pcov_error( 'pcov_auth_entry_unconfigured', 503 );
	}

	/**
	 * Applies current admission at the end of this synchronous native authentication attempt.
	 *
	 * @since 0.1.0
	 * @param mixed  $user Native authentication result from preceding filters.
	 * @param string $username Native candidate username; never retained as authority.
	 * @param string $password Ephemeral native password, never retained or returned.
	 * @return mixed Native user/error with this attempt's current admission applied.
	 */
	public function pcov_native_admission( mixed $user, string $username, #[\SensitiveParameter] string $password ): mixed {
		if ( null === $this->pcov_attempt ) {
			return $user; }
		$expected = $this->pcov_attempt['user'];
		if ( $expected instanceof \WP_User && is_wp_error( $user ) && 'empty_password' === $user->get_error_code() && $username === $expected->user_login && '' === $password ) {
			$user = $expected; }
		if ( ! $user instanceof \WP_User ) {
			return $user; }
		if ( 0 !== get_current_user_id() || ( $expected instanceof \WP_User && (int) $expected->ID !== (int) $user->ID ) ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_session_active', 409 ); }
		$admission = $this->pcov_passwords->pcov_admit( $user, $this->pcov_attempt['purpose'] );
		if ( is_wp_error( $admission ) ) {
			return $admission; }
		$redirect = $this->pcov_passwords->pcov_destination( $user, 'login', $this->pcov_attempt['requested'] );
		if ( is_wp_error( $redirect ) ) {
			return $redirect; }
		$this->pcov_attempt['destination'] = $redirect;
		return $user;
	}

	/**
	 * Uses native sign-on and its original hooks with scoped admission before cookie creation.
	 *
	 * @since 0.1.0
	 * @param array         $credentials Ephemeral finite native credential array.
	 * @param string|null   $requested Optional return destination requiring current authorization.
	 * @param array         $context Trusted operation context.
	 * @param string        $purpose Native login or verified social sign-in.
	 * @param \WP_User|null $verified_user Trusted C48 identity only; never a posted user.
	 * @return array|\WP_Error Actual current session result.
	 */
	private function pcov_start_session( #[\SensitiveParameter] array $credentials, ?string $requested, array $context, string $purpose, ?\WP_User $verified_user ): array|\WP_Error {
		if ( null !== $this->pcov_attempt || 0 !== get_current_user_id() ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_session_active', 409 ); }
		if ( headers_sent() ) {
			return $this->pcov_passwords->pcov_error( 'pcov_auth_session_unavailable', 503 ); }
		$this->pcov_attempt = array(
			'purpose'     => $purpose,
			'requested'   => $requested,
			'user'        => $verified_user,
			'destination' => null,
		);
		add_filter( 'authenticate', array( $this, 'pcov_native_admission' ), PHP_INT_MAX, 3 );
		$redirect = null;
		try {
			$user     = wp_signon( $credentials, is_ssl() );
			$redirect = $this->pcov_attempt['destination']; } finally {
				remove_filter( 'authenticate', array( $this, 'pcov_native_admission' ), PHP_INT_MAX );
				$this->pcov_attempt = null; }
			if ( is_wp_error( $user ) && in_array( $user->get_error_code(), array( 'pcov_account_pending', 'pcov_account_unverified', 'pcov_account_denied', 'pcov_account_unavailable', 'pcov_auth_routes_unavailable', 'pcov_auth_session_active' ), true ) ) {
				return $user; }
			if ( ! $user instanceof \WP_User || ! is_string( $redirect ) || 1 > (int) $user->ID ) {
				return new \WP_Error(
					'pcov_auth_credentials_invalid',
					__( 'The sign-in details could not be confirmed.', 'portalcove' ),
					array(
						'status'    => 401,
						'retryable' => false,
					)
				); }
			if ( 0 !== get_current_user_id() && get_current_user_id() !== (int) $user->ID ) {
				return $this->pcov_passwords->pcov_error( 'pcov_auth_session_active', 409 ); }
			wp_set_current_user( (int) $user->ID );
			if ( get_current_user_id() !== (int) $user->ID ) {
				return $this->pcov_passwords->pcov_error( 'pcov_auth_session_unavailable', 503 ); }
			return Pcov_Passwords::pcov_result(
				$context,
				'updated',
				'signed_in',
				(int) $user->ID,
				array(
					'message'      => __( 'You have signed in.', 'portalcove' ),
					'redirect_url' => $redirect,
				)
			);
	}
}
