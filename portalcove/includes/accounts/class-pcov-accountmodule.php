<?php
/**
 * Concrete account service composition and browser entry authority.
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
 * Connects account commands to current repositories and native WordPress gates.
 *
 * @since 0.1.0
 */
final class Pcov_AccountModule {
	/**
	 * Canonical definitions and settings.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Actual current site source journal connection.
	 *
	 * @since 0.1.0
	 * @var \wpdb
	 */
	private \wpdb $pcov_database;
	/**
	 * Whether verification dispatch waits for its durable source result.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private bool $pcov_defer_events = false;
	/**
	 * Deferred minimal verification event references, never raw handles.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_deferred_events = array();
	/**
	 * Shared request-private actors.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Fresh shared authorization.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current form compiler.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Durable source commands.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Native transaction and identity locks.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressUserWriter
	 */
	private Pcov_WordPressUserWriter $pcov_writer;
	/**
	 * Canonical current admission.
	 *
	 * @since 0.1.0
	 * @var Pcov_Admission
	 */
	private Pcov_Admission $pcov_admission;
	/**
	 * Native credential workflows.
	 *
	 * @since 0.1.0
	 * @var Pcov_Passwords
	 */
	private Pcov_Passwords $pcov_passwords;
	/**
	 * Concrete authentication service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Authentication
	 */
	private Pcov_Authentication $pcov_authentication;
	/**
	 * Request-first registration service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Registration
	 */
	private Pcov_Registration $pcov_registration;
	/**
	 * Separate purpose-bound verification.
	 *
	 * @since 0.1.0
	 * @var Pcov_Account_Verification
	 */
	private Pcov_Account_Verification $pcov_verification;
	/**
	 * Finite actual downstream adapters.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_dependencies = array();
	/**
	 * Request-private verified entry contexts.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_entries = array();
	/**
	 * Current request browser binding.
	 *
	 * @since 0.1.0
	 * @var ?string
	 */
	private ?string $pcov_browser = null;

	/**
	 * Composes released services with finite genuinely available downstream adapters.
	 *
	 * @throws \InvalidArgumentException When a dependency key or callback is invalid.
	 *
	 * @since 0.1.0
	 * @param \wpdb                     $database Current native site connection.
	 * @param Pcov_DefinitionRepository $definitions Canonical saved configuration.
	 * @param Pcov_ActorResolver        $actors Shared request-private actor issuer.
	 * @param Pcov_Policy               $policy Shared current policy.
	 * @param Pcov_FormService          $forms Current saved schema compiler.
	 * @param Pcov_OperationRepository  $operations Durable accepted command journal.
	 * @param array                     $dependencies Finite actual callbacks: roles, unmanaged, events, reset_notice, notification_actor, assets, combined, continuation, portal, warning, challenge_provider, recaptcha_settings, recaptcha_secret, turnstile_settings, turnstile_secret, form_renderer.
	 */
	public function __construct( \wpdb $database, Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_FormService $forms, Pcov_OperationRepository $operations, array $dependencies = array() ) {
		$keys = array( 'roles', 'unmanaged', 'events', 'reset_notice', 'notification_actor', 'assets', 'combined', 'continuation', 'portal', 'warning', 'challenge_provider', 'recaptcha_settings', 'recaptcha_secret', 'turnstile_settings', 'turnstile_secret', 'form_renderer', 'apply_user_bindings', 'guest_account_admission' );
		if ( array_diff( array_keys( $dependencies ), $keys ) ) {
			throw new \InvalidArgumentException( 'Unknown account dependency.' );
		}
		foreach ( $dependencies as $key => $callback ) {
			if ( ! is_callable( $callback ) ) {
				throw new \InvalidArgumentException( 'Account dependencies must be callable.' );
			}
			$this->pcov_dependencies[ $key ] = \Closure::fromCallable( $callback );
		}
		$this->pcov_database       = $database;
		$this->pcov_definitions    = $definitions;
		$this->pcov_actors         = $actors;
		$this->pcov_policy         = $policy;
		$this->pcov_forms          = $forms;
		$this->pcov_operations     = $operations;
		$this->pcov_writer         = new Pcov_WordPressUserWriter( $database, $definitions );
		$this->pcov_admission      = new Pcov_Admission( $definitions, $policy, $operations, array( $this->pcov_writer, 'pcov_create' ), array( $this->pcov_writer, 'pcov_locked' ), array( $this, 'pcov_role' ), array( $this, 'pcov_unmanaged' ), array( $this, 'pcov_event' ), $this->pcov_dependencies['continuation'] ?? null, $forms, $this->pcov_dependencies['assets'] ?? null );
		$this->pcov_passwords      = new Pcov_Passwords( $policy, array( $this, 'pcov_entry_guard' ), array( $this->pcov_admission, 'pcov_admit' ), array( $this, 'pcov_password' ), array( $this, 'pcov_destinations' ), isset( $this->pcov_dependencies['reset_notice'] ) ? array( $this, 'pcov_reset_notice' ) : null, array( $this, 'pcov_warning' ), array( $this->pcov_writer, 'pcov_user_locked' ) );
		$this->pcov_authentication = new Pcov_Authentication( $this->pcov_passwords, null, array( $this, 'pcov_challenge_render' ) );
		$this->pcov_registration   = new Pcov_Registration( $forms, $definitions, $operations, $policy, $this->pcov_admission, array( $this, 'pcov_registration_guard' ), $this->pcov_dependencies['combined'] ?? null );
		$this->pcov_verification   = new Pcov_Account_Verification( $definitions, $this->pcov_admission, array( $this, 'pcov_verification_link_guard' ), array( $this, 'pcov_verification_destination' ), array( $this, 'pcov_verification_guard' ) );
	}

	/**
	 * Installs only account routes, page rendering and terminal native admission.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		add_filter( 'authenticate', array( $this->pcov_admission, 'pcov_authenticate' ), PHP_INT_MAX, 1 );
		add_filter( 'wp_authenticate_user', array( $this->pcov_admission, 'pcov_authenticate' ), PHP_INT_MAX, 1 );
		add_filter( 'determine_current_user', array( $this, 'pcov_current_admission' ), PHP_INT_MAX, 1 );
		$routes = new Pcov_AccountRoutes( $this, $this->pcov_actors, $this->pcov_forms );
		add_action( 'rest_api_init', array( $routes, 'pcov_register' ) );
		$pages = new Pcov_AccountPages( $this, $this->pcov_definitions );
		$pages->pcov_register();
	}
	/**
	 * Rejects a revoked managed session on the next native authentication read.
	 *
	 * @since 0.1.0
	 * @param mixed $user_id Native candidate identity.
	 * @return mixed Native identity or zero after an actual admission refusal.
	 */
	public function pcov_current_admission( mixed $user_id ): mixed {
		if ( ! is_int( $user_id ) || 1 > $user_id ) {
			return $user_id;
		}
		$user = get_userdata( $user_id );
		return $user instanceof \WP_User && true === $this->pcov_admission->pcov_admit( $user, 'login' ) ? $user_id : 0;
	}
	/**
	 * Returns the concrete native authentication facade.
	 *
	 * @since 0.1.0
	 * @return Pcov_Authentication Actual composed service.
	 */
	public function pcov_authentication(): Pcov_Authentication {
		return $this->pcov_authentication; }
	/**
	 * Returns the request-first registration service.
	 *
	 * @since 0.1.0
	 * @return Pcov_Registration Actual composed service.
	 */
	public function pcov_registration(): Pcov_Registration {
		return $this->pcov_registration; }
	/**
	 * Returns the fresh canonical admission service.
	 *
	 * @since 0.1.0
	 * @return Pcov_Admission Actual composed service.
	 */
	public function pcov_admission(): Pcov_Admission {
		return $this->pcov_admission; }
	/**
	 * Returns the separate account-purpose verification service.
	 *
	 * @since 0.1.0
	 * @return Pcov_Account_Verification Actual composed service.
	 */
	public function pcov_verification(): Pcov_Account_Verification {
		return $this->pcov_verification; }
	/**
	 * Returns the native transaction writer for C17's admitted creation path.
	 *
	 * @since 0.1.0
	 * @return Pcov_WordPressUserWriter Actual native writer.
	 */
	public function pcov_writer(): Pcov_WordPressUserWriter {
		return $this->pcov_writer; }
	/**
	 * Reads a genuinely assigned published account page without inventing a route.
	 *
	 * @since 0.1.0
	 * @param string $kind login, registration, or password_reset.
	 * @return string|\WP_Error Actual same-origin URL.
	 */
	public function pcov_page_url( string $kind ): string|\WP_Error {
		if ( ! in_array( $kind, array( 'login', 'registration', 'password_reset' ), true ) ) {
			return self::pcov_error( 'pcov_account_route_invalid', 400 ); }
		$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $settings ) ) {
			return $settings; }
		$id   = $settings['values'][ $kind . '_page_id' ] ?? 0;
		$post = is_int( $id ) && 0 < $id ? get_post( $id ) : null;
		$url  = $post instanceof \WP_Post && 'page' === $post->post_type && 'publish' === $post->post_status ? get_permalink( $id ) : false;
		return is_string( $url ) && Pcov_Passwords::pcov_local_url( $url ) ? $url : self::pcov_error( 'pcov_account_page_unassigned', 503 );
	}
	/**
	 * Resolves only actual saved account destinations and current portal usability.
	 *
	 * @since 0.1.0
	 * @param \WP_User|null $user Actual current subject.
	 * @param string        $action Fixed native account action.
	 * @param string|null   $requested Optional browser destination, never automatically granted.
	 * @return array Current finite local route facts.
	 */
	public function pcov_destinations( ?\WP_User $user, string $action, ?string $requested ): array {
		$login  = $this->pcov_page_url( 'login' );
		$reset  = $this->pcov_page_url( 'password_reset' );
		$routes = array(
			'login_url'         => is_string( $login ) ? $login : null,
			'recovery_url'      => is_string( $reset ) ? $reset : null,
			'reset_url'         => is_string( $reset ) ? $reset : null,
			'fallback_url'      => home_url( '/' ),
			'requested_allowed' => false,
		);
		if ( isset( $this->pcov_dependencies['portal'] ) && $user instanceof \WP_User && 'login' === $action ) {
			$portal = ( $this->pcov_dependencies['portal'] )( $user, $requested );
			if ( is_array( $portal ) && true === ( $portal['usable'] ?? false ) && is_string( $portal['url'] ?? null ) && Pcov_Passwords::pcov_local_url( $portal['url'] ) ) {
				$routes['portal_url']        = $portal['url'];
				$routes['portal_usable']     = true;
				$routes['requested_allowed'] = $requested === $portal['url'];
			}
		}
		if ( 'reset' === $action && is_string( $login ) ) {
			$routes['reset_redirect'] = $login; }
		if ( 'change' === $action && is_string( $login ) ) {
			$routes['change_redirect'] = $login; }
		return $routes;
	}
	/**
	 * Applies the current saved form role to public registration, or the actual reviewer ceiling.
	 *
	 * @since 0.1.0
	 * @param array         $actor Issued current actor.
	 * @param string        $role Fixed server-selected role.
	 * @param \WP_User|null $user Actual existing target, where applicable.
	 * @param array         $context Current trusted form and command facts.
	 * @return true|\WP_Error Current bounded role authority.
	 */
	public function pcov_role( array $actor, string $role, ?\WP_User $user, array $context ): true|\WP_Error {
		if ( isset( $this->pcov_dependencies['roles'] ) ) {
			return ( $this->pcov_dependencies['roles'] )( $actor, $role, $user, $context ); }
		$config = ( new Pcov_AccessSettings( $this->pcov_definitions ) )->pcov_read();
		if ( is_wp_error( $config ) ) {
			return $config; }
		$protected_roles = $config['values']['delegation']['protected_roles'] ?? array();
		$protected_users = $config['values']['delegation']['protected_user_ids'] ?? array();
		if ( ! is_array( $protected_roles ) || ! is_array( $protected_users ) || in_array( $role, $protected_roles, true ) || ( $user instanceof \WP_User && in_array( (int) $user->ID, $protected_users, true ) ) ) {
			return self::pcov_error( 'pcov_account_role_forbidden', 403 ); }
		$form = $context['form'] ?? null;
		if ( is_array( $form ) ) {
			$actual = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
			if ( is_wp_error( $actual ) ) {
				return $actual; }
			$selected = $actual['workflow']['registration'] ?? array();
			$target   = array(
				'kind'     => 'user',
				'type'     => $actual['target']['type'],
				'id'       => null,
				'revision' => null,
			);
			$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_account_register', $target, array( 'form' => $actual ) );
			if ( ! is_wp_error( $decision ) && ( $selected['role'] ?? 'subscriber' ) === $role && in_array( $role, $selected['allowed_roles'] ?? array( 'subscriber' ), true ) && null === $user ) {
				return true; }
		}

		$id = get_current_user_id();
		if ( ! is_wp_error( $config ) && 'user' === ( $actor['kind'] ?? null ) && ( $actor['user_id'] ?? null ) === $id && in_array( $id, ( $config['values']['owner_user_ids'] ?? array() ), true ) && current_user_can( 'manage_options' ) && current_user_can( 'pcov_manage' ) && current_user_can( 'promote_users' ) && ( null === $user || ( (int) $user->ID !== $id && ! in_array( (int) $user->ID, ( $config['values']['owner_user_ids'] ?? array() ), true ) && ! in_array( 'administrator', $user->roles, true ) && current_user_can( 'edit_user', (int) $user->ID ) ) ) ) {
			return true; }
		return self::pcov_error( 'pcov_account_role_forbidden', 403 );
	}
	/**
	 * Preserves ordinary native accounts while rejecting unknown managed admission.
	 *
	 * @since 0.1.0
	 * @param \WP_User $user Actual pointer-free native user supplied by Admission.
	 * @param string   $purpose Finite account purpose.
	 * @return true|\WP_Error Explicit current native-account admission.
	 */
	public function pcov_unmanaged( \WP_User $user, string $purpose ): true|\WP_Error {
		if ( isset( $this->pcov_dependencies['unmanaged'] ) ) {
			return ( $this->pcov_dependencies['unmanaged'] )( $user, $purpose ); }
		$fresh = get_userdata( (int) $user->ID );
		return $fresh instanceof \WP_User && '' === get_user_meta( (int) $fresh->ID, 'pcov_account_request_id', true ) && in_array( $purpose, array( 'login', 'social_sign_in', 'request_reset', 'reset_password', 'change_password' ), true ) ? true : self::pcov_error( 'pcov_account_unavailable', 403 );
	}
	/**
	 * Applies a concrete native server password-strength requirement without retention.
	 *
	 * @since 0.1.0
	 * @param \WP_User $user Current native subject.
	 * @param string   $password Ephemeral candidate.
	 * @param array    $context Current native command context.
	 * @return true|\WP_Error Strength decision.
	 */
	public function pcov_password( \WP_User $user, #[\SensitiveParameter] string $password, array $context ): true|\WP_Error {
		$login = strtolower( $user->user_login );
		return strlen( $password ) >= 12 && strlen( $password ) <= 4096 && false === stripos( $password, $login ) && isset( $context['operation_id'] ) ? true : self::pcov_error( 'pcov_auth_password_policy', 422 );
	}
	/**
	 * Establishes an HttpOnly browser binding before account page output.
	 *
	 * @since 0.1.0
	 * @return string|\WP_Error Browser binding, private to this request and cookie.
	 */
	public function pcov_browser(): string|\WP_Error {
		if ( null !== $this->pcov_browser ) {
			return $this->pcov_browser; }
		$raw = isset( $_COOKIE['pcov_account_browser'] ) && is_string( $_COOKIE['pcov_account_browser'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['pcov_account_browser'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $raw ) ) {
			if ( headers_sent() ) {
				return self::pcov_error( 'pcov_account_browser_unavailable', 503 ); }
			try {
				$raw = bin2hex( random_bytes( 32 ) );
			} catch ( \Throwable ) {
				return self::pcov_error( 'pcov_account_browser_unavailable', 503 ); }
			if ( ! setcookie(
				'pcov_account_browser',
				$raw,
				array(
					'expires'  => time() + DAY_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			) ) {
				return self::pcov_error( 'pcov_account_browser_unavailable', 503 ); }
		}
		$this->pcov_browser = $raw;
		return $raw;
	}
	/**
	 * Issues a native nonce bound to browser, user, fixed action and saved form revision.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed transport action.
	 * @param int    $form_id Saved form ID or zero for authentication.
	 * @param int    $revision Saved form revision or zero.
	 * @return string|\WP_Error Server-issued UUID and native nonce.
	 */
	public function pcov_ticket( string $action, int $form_id = 0, int $revision = 0 ): string|\WP_Error {
		$browser = $this->pcov_browser();
		if ( is_wp_error( $browser ) ) {
			return $browser; }
		$id = wp_generate_uuid4();
		return $id . '.' . wp_create_nonce( $this->pcov_nonce_action( $action, $id, $browser, $form_id, $revision ) );
	}
	/**
	 * Builds a finite native nonce action without storing a raw browser identity.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed account action.
	 * @param string $id Server-issued command UUID.
	 * @param string $browser HttpOnly browser identity.
	 * @param int    $form_id Saved form identity.
	 * @param int    $revision Saved form revision.
	 * @return string Native nonce action.
	 */
	private function pcov_nonce_action( string $action, string $id, string $browser, int $form_id, int $revision ): string {
		return 'pcov_account|' . $action . '|' . $id . '|' . hash( 'sha256', $browser ) . '|' . $form_id . '|' . $revision;
	}
	/**
	 * Revalidates actual transport proof and consumes selected protection once per request.
	 *
	 * @since 0.1.0
	 * @param array      $actor Issued current actor.
	 * @param string     $operation Fixed registered operation.
	 * @param string     $action Fixed protection action.
	 * @param string     $ticket Browser-posted native ticket, never authority alone.
	 * @param array|null $challenge Ephemeral selected token only.
	 * @param array|null $form Current reloaded registration form.
	 * @return array|\WP_Error Request-private authorized context.
	 */
	public function pcov_context( array $actor, string $operation, string $action, string $ticket, #[\SensitiveParameter] ?array $challenge = null, ?array $form = null ): array|\WP_Error {
		$browser = $this->pcov_browser();
		if ( is_wp_error( $browser ) ) {
			return $browser; }
		$parts = explode( '.', $ticket );
		if ( 2 !== count( $parts ) || ! wp_is_uuid( $parts[0], 4 ) || ! wp_verify_nonce( $parts[1], $this->pcov_nonce_action( $action, $parts[0], $browser, $form['form_id'] ?? 0, $form['revision'] ?? 0 ) ) ) {
			return self::pcov_error( 'pcov_account_nonce_invalid', 403 ); }
		$rate = $this->pcov_rate( $browser, $action );
		if ( is_wp_error( $rate ) ) {
			return $rate; }
		$provider = $this->pcov_provider( $action );
		if ( is_wp_error( $provider ) ) {
			return $provider; }
		if ( 'off' === $provider ) {
			if ( null !== $challenge ) {
				return self::pcov_error( 'pcov_challenge_setup', 503 ); }
		} else {
			if ( ! is_array( $challenge ) || array_diff( array_keys( $challenge ), array( 'provider', 'token' ) ) || ( $challenge['provider'] ?? null ) !== $provider || ! is_string( $challenge['token'] ?? null ) ) {
				return self::pcov_error( 'pcov_challenge_required', 400 ); }
			$adapter = $this->pcov_challenge_adapter( $provider );
			if ( is_wp_error( $adapter ) ) {
				return $adapter; }
			$verified = $adapter->pcov_execute(
				$actor,
				array( 'token' => $challenge['token'] ),
				array(
					'mode'   => 'final',
					'action' => $action,
				)
			);
			if ( is_wp_error( $verified ) ) {
				return $verified; }
			if ( true !== ( $verified['data']['verified'] ?? false ) ) {
				return self::pcov_error( 'pcov_challenge_invalid', 403 ); }
		}
		$context = array(
			'operation_id' => $parts[0],
			'operation'    => $operation,
			'mode'         => 'final',
		);
		if ( null !== $form ) {
			$context['form'] = $form; }
		$this->pcov_entries[ $parts[0] ] = array(
			'actor_key'     => $actor['key'],
			'operation'     => $operation,
			'form_id'       => $form['form_id'] ?? null,
			'form_revision' => $form['revision'] ?? null,
		);
		return $context;
	}
	/**
	 * Bounds attempts by both private browser identity and hashed actual peer address.
	 *
	 * @since 0.1.0
	 * @param string $browser Current private browser identity.
	 * @param string $action Fixed action.
	 * @return true|\WP_Error Actual rate decision.
	 */
	private function pcov_rate( string $browser, string $action ): true|\WP_Error {
		$peer = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		foreach ( array( 'browser:' . $browser, 'peer:' . $peer ) as $identity ) {
			$key    = 'pcov_account_rate_' . substr( hash( 'sha256', $identity . '|' . $action ), 0, 40 );
			$result = $this->pcov_writer->pcov_locked(
				$key,
				static function () use ( $key ) {
					$count = get_transient( $key );
					if ( false !== $count && ( ! is_array( $count ) || ! is_int( $count['count'] ?? null ) || 20 <= $count['count'] ) ) {
						return self::pcov_error( 'pcov_account_rate_limited', 429 ); }
					return set_transient( $key, array( 'count' => false === $count ? 1 : $count['count'] + 1 ), 10 * MINUTE_IN_SECONDS ) ? true : self::pcov_error( 'pcov_account_rate_unavailable', 503 );
				}
			);
			if ( true !== $result ) {
				return $result; }
		}
		return true;
	}
	/**
	 * Checks only contexts issued after this request's actual browser and protection gates.
	 *
	 * @since 0.1.0
	 * @param array  $actor Issued current actor.
	 * @param string $operation Fixed registered operation.
	 * @param array  $context Trusted module-issued context.
	 * @return true|\WP_Error Current entry proof.
	 */
	public function pcov_entry_guard( array $actor, string $operation, array $context ): true|\WP_Error {
		$entry = $this->pcov_entries[ $context['operation_id'] ?? '' ] ?? null;
		return is_array( $entry ) && ( $actor['key'] ?? null ) === $entry['actor_key'] && $entry['operation'] === $operation && ( $context['operation'] ?? null ) === $operation ? true : self::pcov_error( 'pcov_account_entry_denied', 403 );
	}
	/**
	 * Reuses one verified final gate at registration entry and commit without reusing a token.
	 *
	 * @since 0.1.0
	 * @param string $phase Fixed entry or commit phase.
	 * @param array  $actor Issued current actor.
	 * @param array  $form Current saved form.
	 * @param array  $patch Internal validated fields, never retained here.
	 * @param array  $context Current request-private operation.
	 * @return true|\WP_Error Current form-bound proof.
	 */
	public function pcov_registration_guard( string $phase, array $actor, array $form, array $patch, array $context ): true|\WP_Error {
		$allowed = $this->pcov_entry_guard( $actor, 'pcov_account_register', $context );
		$entry   = $this->pcov_entries[ $context['operation_id'] ?? '' ] ?? array();
		return true === $allowed && in_array( $phase, array( 'entry', 'commit' ), true ) && ( $entry['form_id'] ?? null ) === $form['form_id'] && ( $entry['form_revision'] ?? null ) === $form['revision'] && is_array( $patch['values'] ?? null ) ? true : self::pcov_error( 'pcov_account_entry_denied', 403 );
	}
	/**
	 * Applies an actual verification transport context without changing native auth state.
	 *
	 * @since 0.1.0
	 * @param array $context Request-private verification context.
	 * @return true|\WP_Error Actual entry proof.
	 */
	public function pcov_verification_guard( array $context ): true|\WP_Error {
		$entry = $this->pcov_entries[ $context['operation_id'] ?? '' ] ?? null;
		return is_array( $entry ) && 'pcov_account_verify' === $entry['operation'] ? true : self::pcov_error( 'pcov_account_entry_denied', 403 );
	}
	/**
	 * Renders only a genuinely selected finite provider widget.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed action.
	 * @param string $instance Unique actual form instance.
	 * @return array|\WP_Error Actual selected provider holder.
	 */
	public function pcov_challenge_render( string $action, string $instance ): array|\WP_Error {
		$provider = $this->pcov_provider( $action );
		if ( is_wp_error( $provider ) ) {
			return $provider; }
		$adapter = $this->pcov_challenge_adapter( $provider );
		return is_wp_error( $adapter ) ? $adapter : $adapter->pcov_render( $action, $instance );
	}
	/**
	 * Reads current selected protection without treating unavailable setup as disabled.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed selected action.
	 * @return string|\WP_Error off, recaptcha, or turnstile.
	 */
	public function pcov_provider( string $action ): string|\WP_Error {
		if ( in_array( $action, array( 'logout', 'verification' ), true ) ) {
			return 'off'; }
		if ( isset( $this->pcov_dependencies['challenge_provider'] ) ) {
			$value = ( $this->pcov_dependencies['challenge_provider'] )( $action );
		} else {
			$record = $this->pcov_definitions->pcov_get_settings( 'integrations' );
			if ( is_wp_error( $record ) ) {
				return $record; }
			$value = $record['values']['challenge_provider'] ?? 'off';
			if ( ! in_array( $value, array( 'off', 'recaptcha', 'turnstile' ), true ) ) {
				return self::pcov_error( 'pcov_challenge_setup', 503 ); }
			$actions = $record['values']['challenge_actions'] ?? array();
			if ( ! is_array( $actions ) || ! array_is_list( $actions ) ) {
				return self::pcov_error( 'pcov_challenge_setup', 503 ); }
			if ( 'off' !== $value && ! in_array( $action, $actions, true ) ) {
				$value = 'off'; }
		}
		return in_array( $value, array( 'off', 'recaptcha', 'turnstile' ), true ) ? $value : self::pcov_error( 'pcov_challenge_setup', 503 );
	}
	/**
	 * Constructs only approved established provider adapters with actual private readers.
	 *
	 * @since 0.1.0
	 * @param string $provider Fixed selected provider.
	 * @return Pcov_Adapter|\WP_Error Actual adapter or explicit setup refusal.
	 */
	private function pcov_challenge_adapter( string $provider ): Pcov_Adapter|\WP_Error {
		if ( ! in_array( $provider, array( 'recaptcha', 'turnstile' ), true ) || ! isset( $this->pcov_dependencies[ $provider . '_settings' ], $this->pcov_dependencies[ $provider . '_secret' ] ) ) {
			$this->pcov_warning( 'pcov_challenge_setup_required' );
			return self::pcov_error( 'pcov_challenge_setup', 503 );
		}
		return 'recaptcha' === $provider ? new Pcov_Recaptcha( $this->pcov_dependencies['recaptcha_settings'], $this->pcov_dependencies['recaptcha_secret'], array( $this, 'pcov_warning' ) ) : new Pcov_Turnstile( $this->pcov_dependencies['turnstile_settings'], $this->pcov_dependencies['turnstile_secret'], array( $this, 'pcov_warning' ) );
	}
	/**
	 * Sends accepted request references only through the actual notification module.
	 *
	 * @since 0.1.0
	 * @param array $reference Minimal accepted domain event reference.
	 * @return array|\WP_Error Actual notification handoff.
	 */
	public function pcov_event( array $reference ): array|\WP_Error {
		if ( $this->pcov_defer_events ) {
			$this->pcov_deferred_events[] = $reference;
			return array( 'state' => 'pending_source_commit' ); }
		if ( ! isset( $this->pcov_dependencies['events'] ) ) {
			$this->pcov_warning( 'pcov_account_notification_unavailable' );
			return self::pcov_error( 'pcov_account_notification_unavailable', 503 );
		}
		return ( $this->pcov_dependencies['events'] )( $reference );
	}
	/**
	 * Authorizes an ephemeral account verification URL only inside subject-only dispatch.
	 *
	 * @since 0.1.0
	 * @param array $request Current canonical request.
	 * @param array $context Private send-time event/recipient facts.
	 * @return true|\WP_Error Actual send-time permission.
	 */
	public function pcov_verification_link_guard( array $request, array $context ): true|\WP_Error {
		$event      = $context['event'] ?? null;
		$recipients = $context['recipients'] ?? null;
		$subject    = null === $request['payload']['user_id'] ? array(
			'kind' => 'subject',
			'id'   => $event['key'] ?? '',
		) : array(
			'kind' => 'user',
			'id'   => $request['payload']['user_id'],
		);
		return is_array( $event ) && 'account.verification_requested' === ( $event['name'] ?? null ) && ( $event['target']['id'] ?? null ) === $request['id'] && is_array( $recipients ) && array( $subject ) === ( $recipients['to'] ?? null ) && array() === ( $recipients['cc'] ?? null ) && array() === ( $recipients['bcc'] ?? null ) ? true : self::pcov_error( 'pcov_account_verification_forbidden', 403 );
	}
	/**
	 * Uses the actual configured login page for the distinct email verification action.
	 *
	 * @since 0.1.0
	 * @param array $request Current canonical request.
	 * @return string|\WP_Error Configured local page URL.
	 */
	public function pcov_verification_destination( array $request ): string|\WP_Error {
		return 0 < ( $request['id'] ?? 0 ) ? $this->pcov_page_url( 'login' ) : self::pcov_error( 'pcov_account_verification_invalid', 400 );
	}
	/**
	 * Emits only a finite safe dashboard warning through the installed owner sink.
	 *
	 * @since 0.1.0
	 * @param string $code Safe fixed diagnostic code.
	 */
	public function pcov_warning( string $code ): void {
		if ( isset( $this->pcov_dependencies['warning'] ) ) {
			( $this->pcov_dependencies['warning'] )( $code ); }
	}
	/**
	 * Returns safe integration failures without private account input.
	 *
	 * @since 0.1.0
	 * @param string $code Finite safe code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe domain refusal.
	 */
	public static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This account action is unavailable. Reload its current page before trying again.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}

	/**
	 * Exposes the same credential service to the concrete profile coordinator.
	 *
	 * @since 0.1.0
	 * @return Pcov_Passwords Existing composed credential service.
	 */
	public function pcov_passwords(): Pcov_Passwords {
		return $this->pcov_passwords; }
	/**
	 * Accepts an actual current-user native REST entry for profile password changes.
	 *
	 * @since 0.1.0
	 * @param array            $actor Shared issued current user actor.
	 * @param array            $context Current trusted profile command context.
	 * @param \WP_REST_Request $request Actual native request after profile validation.
	 * @return array|\WP_Error Request-private credential context.
	 */
	public function pcov_member_context( array $actor, array $context, \WP_REST_Request $request ): array|\WP_Error {
		$id = get_current_user_id();
		if ( 1 > $id || 'user' !== ( $actor['kind'] ?? null ) || ( $actor['user_id'] ?? null ) !== $id || ! wp_verify_nonce( $request->get_header( 'x_wp_nonce' ), 'wp_rest' ) || 'pcov_auth_change_password' !== ( $context['operation'] ?? null ) || ! is_string( $context['operation_id'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $context['operation_id'] ) ) {
			return self::pcov_error( 'pcov_account_entry_denied', 403 ); }
		$this->pcov_entries[ $context['operation_id'] ] = array(
			'actor_key'     => $actor['key'],
			'operation'     => 'pcov_auth_change_password',
			'form_id'       => null,
			'form_revision' => null,
		);
		return $context;
	}
	/**
	 * Supplies C11's public actor seam only for an enabled actual registration form.
	 *
	 * @since 0.1.0
	 * @param array $form Current loaded saved form.
	 * @param array $options Trusted renderer options.
	 * @return array|null|\WP_Error Registration actor facts or no matching adapter.
	 */
	public function pcov_form_actor( array $form, array $options ): array|null|\WP_Error {
		if ( 'user' !== ( $form['target']['kind'] ?? null ) || true !== ( $form['workflow']['registration_enabled'] ?? false ) ) {
			return null; }
		if ( 0 !== get_current_user_id() || 'enabled' !== ( $form['status'] ?? null ) || isset( $options['post_id'] ) || ! get_option( 'users_can_register' ) ) {
			return self::pcov_error( 'pcov_account_registration_disabled', 403 ); }
		$actor = $this->pcov_actors->pcov_public( 'registration' );
		return is_wp_error( $actor ) ? $actor : array( 'actor' => $actor );
	}
	/**
	 * Supplies C11's finite registration operation and actual controller transport.
	 *
	 * @since 0.1.0
	 * @param array $actor Shared issued registration actor.
	 * @param array $form Current saved enabled user form.
	 * @param array $target Actual uncreated native user target.
	 * @param array $options Trusted renderer options.
	 * @return array|\WP_Error Real account adapter model.
	 */
	public function pcov_form_account( array $actor, array $form, array $target, array $options ): array|\WP_Error {
		if ( 'user' !== ( $target['kind'] ?? null ) || null !== ( $target['id'] ?? null ) || 'enabled' !== ( $form['status'] ?? null ) || true !== ( $form['workflow']['registration_enabled'] ?? false ) || ! get_option( 'users_can_register' ) || 'registration' !== ( $actor['purpose'] ?? null ) || 0 !== get_current_user_id() || true === ( $options['preview_only'] ?? false ) ) {
			return self::pcov_error( 'pcov_account_registration_disabled', 403 ); }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_account_register',
			$target,
			array(
				'form' => $form,
				'mode' => 'final',
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$browser = $this->pcov_browser();
		if ( is_wp_error( $browser ) ) {
			return $browser; }
		return array(
			'operation' => 'pcov_account_register',
			'values'    => array(),
			'transport' => array(
				'ticket_url' => rest_url( 'portalcove/v1/accounts/forms/' . $form['form_id'] . '/submission-ticket' ),
				'submit_url' => rest_url( 'portalcove/v1/accounts/forms/' . $form['form_id'] . '/submissions' ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
			),
		);
	}
	/**
	 * Renders fresh scoped review records with the released finite browser transport.
	 *
	 * @since 0.1.0
	 * @param array $query Selected state and bounded pagination only.
	 * @return string|\WP_Error Actual escaped review controls under the root admin frame.
	 */
	public function pcov_render_requests( array $query = array() ): string|\WP_Error {
		if ( array_diff( array_keys( $query ), array( 'state', 'page', 'per_page' ) ) ) {
			return self::pcov_error( 'pcov_account_query_invalid', 400 ); }
		foreach ( array( 'page', 'per_page' ) as $key ) {
			if ( isset( $query[ $key ] ) && ( ! is_int( $query[ $key ] ) || 1 > $query[ $key ] || ( 'per_page' === $key && 100 < $query[ $key ] ) ) ) {
				return self::pcov_error( 'pcov_account_query_invalid', 400 ); }
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$page = $this->pcov_admission->pcov_list( $actor, $query, array() );
		if ( is_wp_error( $page ) ) {
			return $page; }
		if ( ! function_exists( __NAMESPACE__ . '\\pcov_render_account_requests' ) ) {
			return self::pcov_error( 'pcov_account_review_unavailable', 503 ); }
		wp_enqueue_script( 'pcov-registration', PCOV_URL . 'assets/js/pcov-registration.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		wp_set_script_translations( 'pcov-registration', 'portalcove', PCOV_PATH . 'languages' );
		return pcov_render_account_requests(
			array(
				'page'       => $page,
				'state'      => $query['state'] ?? 'pending',
				'list_url'   => rest_url( 'portalcove/v1/accounts/requests' ),
				'review_url' => rest_url( 'portalcove/v1/accounts/requests/review' ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
			)
		);
	}
	/**
	 * Renders the actual configured saved registration form through C11.
	 *
	 * @since 0.1.0
	 * @return string|\WP_Error Actual compiled form HTML.
	 */
	public function pcov_render_registration(): string|\WP_Error {
		$record = $this->pcov_definitions->pcov_get_settings( 'forms' );
		if ( is_wp_error( $record ) ) {
			return $record; }
		$id = $record['values']['registration_form_id'] ?? null;
		if ( ! is_int( $id ) || 1 > $id || ! isset( $this->pcov_dependencies['form_renderer'] ) ) {
			return self::pcov_error( 'pcov_account_registration_unconfigured', 503 ); }
		$html = ( $this->pcov_dependencies['form_renderer'] )(
			$id,
			array(
				'save_progress' => false,
				'title'         => __( 'Create an account', 'portalcove' ),
				'placement_key' => 'pcov-registration-page',
			)
		);
		if ( is_wp_error( $html ) ) {
			return $html; }
		if ( ! is_string( $html ) ) {
			return self::pcov_error( 'pcov_account_registration_unconfigured', 503 ); }
		$provider = $this->pcov_provider( 'registration' );
		if ( is_wp_error( $provider ) ) {
			return $provider; }
		if ( 'off' !== $provider ) {
			$holder = $this->pcov_challenge_render( 'registration', wp_unique_id( 'pcov-registration-challenge-' ) );
			if ( is_wp_error( $holder ) ) {
				return $holder; }
			$closing = strrpos( $html, '</form>' );
			if ( false === $closing ) {
				return self::pcov_error( 'pcov_account_registration_unconfigured', 503 ); }
			$html = substr_replace( $html, $holder['html'], $closing, 0 );
		}
		return pcov_render_registration(
			array(
				'form_id'   => $id,
				'form_html' => $html,
				'notice'    => '',
			)
		);
	}
	/**
	 * Creates a C17-selected native user while admission remains pending through real bindings.
	 *
	 * @since 0.1.0
	 * @param array $data Current compiled allowlisted native user data.
	 * @param array $form Current saved user form.
	 * @param array $context Trusted current administrator command.
	 * @param array $prepared Private actual prepared asset/binding plans.
	 * @return int|\WP_Error Actual approved user or pending reconciliation refusal.
	 */
	public function pcov_create_admitted( #[\SensitiveParameter] array $data, array $form, array $context, array $prepared ): int|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$actual = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $actual ) ) {
			return $actual; }
		$target   = array(
			'kind'     => 'user',
			'type'     => $actual['target']['type'],
			'id'       => null,
			'revision' => null,
		);
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_user_create', $target, array_merge( $context, array( 'form' => $actual ) ) );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		if ( 'enabled' !== $actual['status'] || 'user' !== $actual['target']['kind'] || 'pcov_user_create' !== ( $context['operation'] ?? null ) || ! is_string( $context['operation_id'] ?? null ) || array_diff( array_keys( $prepared ), array( 'assets', 'bindings' ) ) || ( $prepared && ! isset( $this->pcov_dependencies['apply_user_bindings'] ) ) ) {
			return self::pcov_error( 'pcov_account_bindings_unavailable', 503 ); }
		$allowed_core = array( 'user_login', 'user_email', 'user_pass', 'role', 'meta_input' );
		$allowed_meta = array();
		foreach ( $actual['schema']['fields'] as $field ) {
			if ( ! in_array( $field['id'], $decision['allowed_fields'] ?? array(), true ) ) {
				continue; }
			if ( 'user_core' === $field['binding']['kind'] ) {
				$allowed_core[] = $field['binding']['key']; }
			if ( 'user_meta' === $field['binding']['kind'] ) {
				$allowed_meta[] = $field['binding']['key']; }
		}
		if ( array_diff( array_keys( $data ), $allowed_core ) || ! is_array( $data['meta_input'] ?? null ) || array_diff( array_keys( $data['meta_input'] ), $allowed_meta ) || ! is_string( $data['user_login'] ?? null ) || ! is_string( $data['user_email'] ?? null ) || ! is_string( $data['role'] ?? null ) ) {
			return self::pcov_error( 'pcov_account_fields_forbidden', 403 ); }
		return $this->pcov_writer->pcov_locked(
			'admin-create:' . $context['operation_id'],
			function () use ( $actor, $actual, $context, $data, $prepared ) {
				$journal = $this->pcov_operations->pcov_read_operation( $context['operation_id'] );
				if ( is_wp_error( $journal ) || ! is_array( $journal ) || 'claimed' !== $journal['state'] ) {
					return self::pcov_error( 'pcov_account_source_unavailable', 409 ); }
				$request = null;
				if ( 'definition' === ( $journal['resource']['kind'] ?? null ) ) {
					$request = $this->pcov_admission->pcov_request( $journal['resource']['id'] ); }
				if ( null === $request ) {
					$core    = array_diff_key( $data, array_flip( array( 'user_login', 'user_email', 'user_pass', 'role', 'meta_input' ) ) );
					$request = $this->pcov_definitions->pcov_cas_definition(
						array(
							'kind'           => 'account_request',
							'id'             => null,
							'revision'       => null,
							'schema_version' => 1,
							'state'          => 'pending',
							'payload'        => array(
								'form_id'                 => $actual['form_id'],
								'form_revision'           => $actual['revision'],
								'mode'                    => 'account',
								'user_id'                 => null,
								'identity'                => array(
									'user_login' => $data['user_login'],
									'user_email' => $data['user_email'],
								),
								'core'                    => $core,
								'meta'                    => $data['meta_input'],
								'assets'                  => array(),
								'role'                    => $data['role'],
								'verification_required'   => false,
								'email_verified'          => false,
								'password_setup_required' => true,
								'verification'            => null,
								'operation_id'            => $context['operation_id'],
								'actor_key'               => $actor['key'],
								'created_at'              => time(),
								'combined'                => null,
							),
						),
						null
					);
					if ( is_wp_error( $request ) ) {
						return $request; }
					$journal = $this->pcov_operations->pcov_checkpoint_operation(
						$context['operation_id'],
						$journal['revision'],
						array(
							'phase'    => 'persisted',
							'resource' => array(
								'kind'     => 'definition',
								'id'       => $request['id'],
								'revision' => $request['revision'],
							),
						)
					);
					if ( is_wp_error( $journal ) ) {
						return self::pcov_error( 'pcov_account_creation_unresolved', 409 ); }
				}
				if ( is_wp_error( $request ) || 'pending' !== $request['state'] || $request['payload']['operation_id'] !== $context['operation_id'] || $request['payload']['actor_key'] !== $actor['key'] ) {
					return self::pcov_error( 'pcov_account_creation_unresolved', 409 ); }
				$native = $data;
				$native['meta_input']['pcov_account_request_id'] = $request['id'];
				if ( null === $request['payload']['user_id'] ) {
					$user = $this->pcov_writer->pcov_create( $native, $request['id'], $context );
					if ( is_wp_error( $user ) ) {
						return $user; }
					$request['payload']['user_id'] = (int) $user->ID;
					$request                       = $this->pcov_definitions->pcov_cas_definition( $request, $request['revision'] );
					if ( is_wp_error( $request ) ) {
						return self::pcov_error( 'pcov_account_creation_unresolved', 409 ); }
				}
				$id = $request['payload']['user_id'];
				if ( $prepared ) {
					$applied = ( $this->pcov_dependencies['apply_user_bindings'] )( $id, $actual, $prepared, $context );
					if ( true !== $applied ) {
						return self::pcov_error( 'pcov_account_bindings_reconciliation', 409 ); }
				}
				$request['state'] = 'approved';
				$request          = $this->pcov_definitions->pcov_cas_definition( $request, $request['revision'] );
				return is_wp_error( $request ) ? self::pcov_error( 'pcov_account_creation_unresolved', 409 ) : $id;
			}
		);
	}

	/**
	 * Records a native recovery request before handing its ephemeral factory to notifications.
	 *
	 * @since 0.1.0
	 * @param \WP_User $user Actual admitted native subject.
	 * @param array    $context Actual authorized source command.
	 * @param callable $factory Ephemeral native reset-link factory; never retained.
	 * @return array|\WP_Error Actual notification handoff.
	 */
	public function pcov_reset_notice( \WP_User $user, array $context, callable $factory ): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_public( 'authentication' );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$revision = $this->pcov_definitions->pcov_object_revision( 'user', (int) $user->ID );
		if ( is_wp_error( $revision ) ) {
			return $revision; }
		$target  = array(
			'kind'     => 'user',
			'type'     => 'user',
			'id'       => (int) $user->ID,
			'revision' => $revision,
		);
		$journal = $this->pcov_operations->pcov_claim_operation( $actor, $context, $target, array( 'subject_user_id' => (int) $user->ID ) );
		if ( is_wp_error( $journal ) ) {
			return $journal; }
		if ( 'completed' !== $journal['state'] ) {
			$result                         = Pcov_Passwords::pcov_result(
				$context,
				'accepted',
				'recovery_requested',
				(int) $user->ID,
				array(
					'subject_user_id' => (int) $user->ID,
					'occurred_at'     => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			$result['resource']['revision'] = $revision;
			$journal                        = $this->pcov_operations->pcov_complete_operation( $context['operation_id'], $journal['revision'], $result );
			if ( is_wp_error( $journal ) ) {
				return $journal; }
		}
		$reference = array(
			'name'         => 'account.password_reset_requested',
			'request_id'   => null,
			'user_id'      => (int) $user->ID,
			'revision'     => $revision,
			'operation_id' => $context['operation_id'],
		);
		return ( $this->pcov_dependencies['reset_notice'] )( $reference, $factory );
	}
	/**
	 * Commits the one-use verification result before accepted event dispatch.
	 *
	 * @since 0.1.0
	 * @param string $handle Ephemeral distinct account-purpose handle.
	 * @param array  $context Authorized browser verification command.
	 * @param array  $actor Issued actual authentication actor.
	 * @return array|\WP_Error Actual durable verification result.
	 */
	public function pcov_verify( #[\SensitiveParameter] string $handle, array $context, array $actor ): array|\WP_Error {
		if ( ! preg_match( '/^([1-9][0-9]{0,15})\.[a-f0-9]{64}$/D', $handle, $parts ) ) {
			return self::pcov_error( 'pcov_account_verification_invalid', 400 ); }
		$request = $this->pcov_admission->pcov_request( (int) $parts[1] );
		if ( is_wp_error( $request ) ) {
			return $request; }
		$target  = array(
			'kind'     => 'definition',
			'type'     => 'account_request',
			'id'       => $request['id'],
			'revision' => null,
		);
		$journal = $this->pcov_operations->pcov_claim_operation(
			$actor,
			$context,
			$target,
			array(
				'request_id'  => $request['id'],
				'purpose'     => 'account_email',
				'fingerprint' => wp_hash( $handle, 'auth' ),
			)
		);
		if ( is_wp_error( $journal ) ) {
			return $journal; }
		if ( 'completed' === $journal['state'] ) {
			return $journal['result']; }
		$this->pcov_deferred_events = array();
		$this->pcov_defer_events    = true;
		try {
			$result = $this->pcov_verification->pcov_verify( $handle, $context ); } finally {
			$this->pcov_defer_events = false; }
			if ( is_wp_error( $result ) ) {
				$this->pcov_deferred_events = array();
				return $result; }
			$completed = $this->pcov_operations->pcov_complete_operation( $context['operation_id'], $journal['revision'], $result );
			if ( is_wp_error( $completed ) ) {
				$this->pcov_deferred_events = array();
				return self::pcov_error( 'pcov_account_verification_unresolved', 409 ); }
			foreach ( $this->pcov_deferred_events as $reference ) {
				$this->pcov_event( $reference ); }
			$this->pcov_deferred_events = array();
			return $result;
	}
	/**
	 * Confirms the purpose handle from the configured native page without a JavaScript dependency.
	 *
	 * @since 0.1.0
	 * @param string $handle Ephemeral account-purpose handle.
	 * @param string $ticket Browser-bound native ticket.
	 * @return array|\WP_Error Actual durable verification result.
	 */
	public function pcov_confirm_email( #[\SensitiveParameter] string $handle, string $ticket ): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_public( 'authentication' );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$context = $this->pcov_context( $actor, 'pcov_account_verify', 'verification', $ticket );
		return is_wp_error( $context ) ? $context : $this->pcov_verify( $handle, $context, $actor );
	}
	/**
	 * Reloads the exact completed account source and fresh subject for C28.
	 *
	 * @since 0.1.0
	 * @param array $reference Initial finite account reference or full immutable eight-key event reference.
	 * @return array|\WP_Error Accepted event, actual dispatch actor and fresh source context.
	 */
	public function pcov_notification_source( array $reference ): array|\WP_Error {
		$names = array( 'account.requested', 'account.registered', 'account.approved', 'account.denied', 'account.verification_requested', 'account.verified', 'account.password_reset_requested' );
		if ( ! in_array( $reference['name'] ?? null, $names, true ) || ! is_string( $reference['operation_id'] ?? null ) ) {
			return self::pcov_error( 'pcov_account_event_invalid', 403 ); }
		$receipt = $this->pcov_operations->pcov_read_operation( $reference['operation_id'] );
		if ( is_wp_error( $receipt ) || ! is_array( $receipt ) || 'completed' !== $receipt['state'] || ! is_array( $receipt['result'] ?? null ) ) {
			return self::pcov_error( 'pcov_account_event_unaccepted', 409 ); }
		$resource = $receipt['result']['resource'];
		$full     = isset( $reference['key'] );
		if ( $full && ( $reference['target'] ?? null ) !== $resource ) {
			return self::pcov_error( 'pcov_account_event_invalid', 403 ); }
		$subject = null;
		$request = null;
		if ( 'definition' === ( $resource['kind'] ?? null ) ) {
			$id = $full ? $resource['id'] : ( $reference['request_id'] ?? null );
			if ( $id !== $resource['id'] || ( ! $full && ( $reference['revision'] ?? null ) !== $resource['revision'] ) ) {
				return self::pcov_error( 'pcov_account_event_invalid', 403 ); }
			$request = $this->pcov_admission->pcov_request( $id );
			if ( is_wp_error( $request ) || $request['revision'] < $resource['revision'] ) {
				return self::pcov_error( 'pcov_account_event_unavailable', 409 ); }
			$name = $reference['name'];
			if ( ( in_array( $name, array( 'account.registered', 'account.approved' ), true ) && 'approved' !== $request['state'] ) || ( 'account.requested' === $name && 'pending' !== $request['state'] ) || ( 'account.denied' === $name && 'rejected' !== $request['state'] ) || ( 'account.verification_requested' === $name && ( ! $request['payload']['verification_required'] || $request['payload']['email_verified'] || ! in_array( $request['state'], array( 'pending', 'approved' ), true ) ) ) || ( 'account.verified' === $name && ! $request['payload']['email_verified'] ) ) {
				return self::pcov_error( 'pcov_account_event_stale', 409 ); }
			$subject       = null === $request['payload']['user_id'] ? null : get_userdata( $request['payload']['user_id'] );
			$actor_key     = $request['payload']['actor_key'];
			$form_id       = $request['payload']['form_id'];
			$form_revision = $request['payload']['form_revision'];
		} elseif ( 'user' === ( $resource['kind'] ?? null ) && 'account.password_reset_requested' === $reference['name'] ) {
			$id = $full ? $resource['id'] : ( $reference['user_id'] ?? null );
			if ( $id !== $resource['id'] || ( $receipt['result']['data']['subject_user_id'] ?? null ) !== $id ) {
				return self::pcov_error( 'pcov_account_event_invalid', 403 ); }
			$subject       = get_userdata( $id );
			$actor_key     = 'public:authentication';
			$form_id       = null;
			$form_revision = null;
		} else {
			return self::pcov_error( 'pcov_account_event_invalid', 403 ); }
		if ( null !== $subject && ! $subject instanceof \WP_User ) {
			return self::pcov_error( 'pcov_account_event_unavailable', 409 ); }
		$source     = $this->pcov_database->get_row( $this->pcov_database->prepare( "SELECT actor_key,operation,updated_at FROM %i WHERE operation_id=%s AND state='completed'", $this->pcov_database->prefix . 'pcov_operations', $reference['operation_id'] ), ARRAY_A );
		$occurred   = is_array( $source ) ? $source['updated_at'] : null;
		$operations = array(
			'account.requested'                => array( 'pcov_account_register' ),
			'account.registered'               => array( 'pcov_account_register', 'pcov_user_create' ),
			'account.approved'                 => array( 'pcov_account_approve' ),
			'account.denied'                   => array( 'pcov_account_deny' ),
			'account.verification_requested'   => array( 'pcov_account_register', 'pcov_account_approve' ),
			'account.verified'                 => array( 'pcov_account_verify' ),
			'account.password_reset_requested' => array( 'pcov_auth_request_reset', 'pcov_account_register', 'pcov_account_approve', 'pcov_account_verify', 'pcov_user_create' ),
		);
		if ( ! is_array( $source ) || ! in_array( $source['operation'], $operations[ $reference['name'] ], true ) ) {
			return self::pcov_error( 'pcov_account_event_invalid', 403 ); }
		$actor_key = is_array( $source ) ? $source['actor_key'] : $actor_key;
		if ( ! is_string( $occurred ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $occurred ) ) {
			return self::pcov_error( 'pcov_account_event_unavailable', 503 ); }
		$event = array(
			'key'           => 'pcov.account.' . $reference['name'] . '.' . $reference['operation_id'],
			'name'          => $reference['name'],
			'operation_id'  => $reference['operation_id'],
			'actor_key'     => $actor_key,
			'target'        => $resource,
			'occurred_at'   => $occurred,
			'form_id'       => $form_id,
			'form_revision' => $form_revision,
		);
		if ( $full && $event !== $reference ) {
			return self::pcov_error( 'pcov_account_event_invalid', 403 ); }
		$event['context'] = array(
			'subject_user_id' => $subject instanceof \WP_User ? (int) $subject->ID : null,
			'subject_roles'   => $subject instanceof \WP_User ? array_values( $subject->roles ) : array( $request['payload']['role'] ),
			'recipient_name'  => $subject instanceof \WP_User ? $subject->display_name : $request['payload']['identity']['user_login'],
		);
		if ( null === $subject ) {
			$event['context']['subject_email'] = $request['payload']['identity']['user_email']; }
		if ( ! isset( $this->pcov_dependencies['notification_actor'] ) ) {
			return self::pcov_error( 'pcov_account_notification_actor_unavailable', 503 ); }
		$actor = ( $this->pcov_dependencies['notification_actor'] )( array_diff_key( $event, array( 'context' => true ) ) );
		return is_wp_error( $actor ) || ! is_array( $actor ) ? self::pcov_error( 'pcov_account_notification_actor_unavailable', 503 ) : array(
			'event'   => $event,
			'actor'   => $actor,
			'context' => array( 'accepted_account_event' => array_intersect_key( $event, array_flip( array( 'key', 'name', 'operation_id', 'actor_key', 'target', 'occurred_at', 'form_id', 'form_revision' ) ) ) ),
		);
	}
	/**
	 * Generates account action links only for an exact current subject-only envelope.
	 *
	 * @since 0.1.0
	 * @param array $event Current accepted event reloaded by C28.
	 * @param array $recipients Actual concrete to/cc/bcc references.
	 * @return string|\WP_Error Ephemeral action URL, never persisted.
	 */
	public function pcov_notification_link( array $event, array $recipients ): string|\WP_Error {
		$minimal = array_intersect_key( $event, array_flip( array( 'key', 'name', 'operation_id', 'actor_key', 'target', 'occurred_at', 'form_id', 'form_revision' ) ) );
		$fresh   = $this->pcov_notification_source( $minimal );
		if ( is_wp_error( $fresh ) ) {
			return $fresh; }
		$event   = $fresh['event'];
		$id      = $event['context']['subject_user_id'];
		$subject = null === $id ? array(
			'kind' => 'subject',
			'id'   => $event['key'],
		) : array(
			'kind' => 'user',
			'id'   => $id,
		);
		if ( array( $subject ) !== ( $recipients['to'] ?? null ) || array() !== ( $recipients['cc'] ?? null ) || array() !== ( $recipients['bcc'] ?? null ) ) {
			return self::pcov_error( 'pcov_account_action_recipient_forbidden', 403 ); }
		if ( 'account.verification_requested' === $event['name'] ) {
			return $this->pcov_verification->pcov_link(
				$event['target']['id'],
				array(
					'event'      => $event,
					'recipients' => $recipients,
				)
			); }
		if ( 'account.password_reset_requested' !== $event['name'] || ! is_int( $id ) ) {
			return self::pcov_error( 'pcov_account_action_unavailable', 409 ); }
		return $this->pcov_writer->pcov_user_locked(
			$id,
			function () use ( $id ) {
				$user = get_userdata( $id );
				if ( ! $user instanceof \WP_User || true !== $this->pcov_admission->pcov_admit( $user, 'request_reset' ) ) {
					return self::pcov_error( 'pcov_account_action_unavailable', 409 ); }
				$url = $this->pcov_page_url( 'password_reset' );
				if ( is_wp_error( $url ) ) {
					return $url; }
				$key = get_password_reset_key( $user );
				return is_wp_error( $key ) ? $key : add_query_arg(
					array(
						'pcov_login' => $user->user_login,
						'pcov_key'   => $key,
					),
					$url
				);
			}
		);
	}
	/**
	 * Enters registration only after the actual guest coordinator's private final gate.
	 *
	 * @since 0.1.0
	 * @param array $guest Shared issued current guest actor.
	 * @param array $form Current actual selected registration form.
	 * @param array $patch Internal C09 validated user fields.
	 * @param array $context GuestModule-issued distinct account command context.
	 * @return array|\WP_Error Actual C16 registration result.
	 */
	public function pcov_register_guest_account( array $guest, array $form, array $patch, array $context ): array|\WP_Error {
		if ( 'guest' !== ( $guest['kind'] ?? null ) || ! isset( $this->pcov_dependencies['guest_account_admission'] ) || 'pcov_account_register' !== ( $context['operation'] ?? null ) || ! is_string( $context['operation_id'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $context['operation_id'] ) ) {
			return self::pcov_error( 'pcov_guest_account_unavailable', 503 ); }
		$fresh = $this->pcov_actors->pcov_revalidate( $guest );
		if ( is_wp_error( $fresh ) ) {
			return $fresh; }
		$actual = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $actual ) ) {
			return $actual; }
		$allowed = ( $this->pcov_dependencies['guest_account_admission'] )( $guest, $actual, $context );
		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : self::pcov_error( 'pcov_guest_account_denied', 403 ); }
		$actor = $this->pcov_actors->pcov_public( 'registration' );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$context['form']                                = $actual;
		$context['mode']                                = 'final';
		$this->pcov_entries[ $context['operation_id'] ] = array(
			'actor_key'     => $actor['key'],
			'operation'     => 'pcov_account_register',
			'form_id'       => $actual['form_id'],
			'form_revision' => $actual['revision'],
		);
		return $this->pcov_registration->pcov_register( $actor, $actual, $patch, $context );
	}
}
