<?php
/**
 * Safe ordinary-backend restriction with independent native transport checks.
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
 * Redirects ordinary backend navigation only after a usable portal is available.
 *
 * @since 0.1.0
 */
final class Pcov_BackendRestriction {
	/**
	 * Current session authority.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Owner recovery policy.
	 *
	 * @var Pcov_WordPressPolicy
	 */
	private Pcov_WordPressPolicy $pcov_policy;
	/**
	 * Current access settings.
	 *
	 * @var Pcov_AccessSettings
	 */
	private Pcov_AccessSettings $pcov_settings;
	/**
	 * Authorized portal destination reader.
	 *
	 * @var callable|null
	 */
	private $pcov_portal;
	/**
	 * Finite native continuation verifier.
	 *
	 * @var callable|null
	 */
	private $pcov_native;
	/**
	 * Construct without registering global hooks prematurely.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressActorResolver $actors Shared actor resolver.
	 * @param Pcov_WordPressPolicy        $policy Shared current policy.
	 * @param Pcov_DefinitionRepository   $definitions Configuration storage.
	 * @param callable|null               $portal Return {url:string,usable:bool} for the actor.
	 * @param callable|null               $native Verify actual authorized selected native continuation.
	 */
	public function __construct( Pcov_WordPressActorResolver $actors, Pcov_WordPressPolicy $policy, Pcov_DefinitionRepository $definitions, ?callable $portal = null, ?callable $native = null ) {
		$this->pcov_actors   = $actors;
		$this->pcov_policy   = $policy;
		$this->pcov_settings = new Pcov_AccessSettings( $definitions );
		$this->pcov_portal   = $portal;
		$this->pcov_native   = $native;
	}
	/**
	 * Register only this service's backend-navigation hooks.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_register(): void {
		add_action( 'admin_init', array( $this, 'pcov_enforce' ), 1 );
	}
	/**
	 * Decide response semantics without mutating or emitting an HTTP response.
	 *
	 * @since 0.1.0
	 * @param array $actor Current trusted session actor.
	 * @param array $request Server-derived script, method and protocol classification.
	 * @return array|\WP_Error Allow, redirect or nonredirecting denial.
	 */
	public function pcov_evaluate( array $actor, array $request ): array|\WP_Error {
		$authority = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $authority ) ) {
			return $authority; }
		if ( 'user' !== $actor['kind'] ) {
			return Pcov_AccessSettings::pcov_error( 'pcov_auth_required', __( 'Please sign in to continue.', 'portalcove' ), 401 ); }
		if ( $this->pcov_policy->pcov_is_owner( $actor ) ) {
			return array(
				'action' => 'allow',
				'reason' => 'owner_recovery',
			);
		}
		$record = $this->pcov_settings->pcov_read();
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		$rule = $record['values']['backend'] ?? array();
		if ( true !== ( $rule['enabled'] ?? false ) || ! Pcov_AccessSettings::pcov_audience( $rule['audience'] ?? array(), $actor ) ) {
			return array(
				'action' => 'allow',
				'reason' => 'not_restricted',
			);
		}
		$script = $request['script'] ?? '';
		if ( ! empty( $request['doing_ajax'] ) || ! empty( $request['rest'] ) || in_array( $script, array( 'admin-ajax.php', 'admin-post.php', 'async-upload.php' ), true ) ) {
			return array(
				'action' => 'allow',
				'reason' => 'protocol_policy_required',
			);
		}
		if ( null !== $this->pcov_native && true === call_user_func( $this->pcov_native, $actor, $request ) ) {
			return array(
				'action' => 'allow',
				'reason' => 'verified_native_continuation',
			);
		}
		if ( 'profile.php' === $script && in_array( 'profile.php', $rule['allowed_scripts'] ?? array(), true ) ) {
			return array(
				'action' => 'allow',
				'reason' => 'selected_profile_exception',
			);
		}
		$destination = null === $this->pcov_portal ? null : call_user_func( $this->pcov_portal, $actor );
		if ( is_wp_error( $destination ) || ! is_array( $destination ) || true !== ( $destination['usable'] ?? false ) || ! is_string( $destination['url'] ?? null ) || ! $this->pcov_local_portal( $destination['url'] ) ) {
			return array(
				'action'  => 'allow',
				'reason'  => 'portal_unavailable',
				'warning' => 'pcov_setup_required',
			);
		}
		if ( ! in_array( $request['method'] ?? '', array( 'GET', 'HEAD' ), true ) ) {
			return Pcov_AccessSettings::pcov_error( 'pcov_forbidden', __( 'Open this action from your portal.', 'portalcove' ), 403 );
		}
		return array(
			'action' => 'redirect',
			'url'    => $destination['url'],
			'status' => 302,
		);
	}
	/**
	 * Apply the ordinary backend decision without redirecting protocol endpoints.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_enforce(): void {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return;
		}
		$script = isset( $GLOBALS['pagenow'] ) && is_string( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$result = $this->pcov_evaluate(
			$actor,
			array(
				'script'     => $script,
				'method'     => strtoupper( $method ),
				'doing_ajax' => wp_doing_ajax(),
				'rest'       => defined( 'REST_REQUEST' ) && REST_REQUEST,
			)
		);
		if ( is_wp_error( $result ) ) {
			if ( wp_doing_ajax() || in_array( $script, array( 'admin-post.php', 'async-upload.php' ), true ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
				return;
			}
			wp_die( esc_html( $result->get_error_message() ), esc_html__( 'Access denied', 'portalcove' ), array( 'response' => (int) ( $result->get_error_data()['status'] ?? 403 ) ) );
		}
		if ( 'redirect' === ( $result['action'] ?? null ) && wp_safe_redirect( $result['url'], 302, 'PortalCove' ) ) {
			exit;
		}
	}
	/**
	 * Require a same-origin public destination and reject backend redirect loops.
	 *
	 * @since 0.1.0
	 * @param string $url Saved and authorized portal URL.
	 * @return bool Whether the destination is a safe local portal.
	 */
	private function pcov_local_portal( string $url ): bool {
		$home   = wp_parse_url( home_url( '/' ) );
		$target = wp_parse_url( $url );
		if ( ! is_array( $home ) || ! is_array( $target ) || ! in_array( $target['scheme'] ?? '', array( 'http', 'https' ), true ) || ( $home['host'] ?? null ) !== ( $target['host'] ?? null ) || ( $home['port'] ?? null ) !== ( $target['port'] ?? null ) || ( $home['scheme'] ?? null ) !== ( $target['scheme'] ?? null ) || isset( $target['user'] ) || isset( $target['pass'] ) ) {
			return false;
		}
		$path = $target['path'] ?? '/';
		return ! str_contains( $path, '/wp-admin' ) && ! str_ends_with( $path, '/wp-login.php' ) && '' !== wp_validate_redirect( $url, '' );
	}
}
