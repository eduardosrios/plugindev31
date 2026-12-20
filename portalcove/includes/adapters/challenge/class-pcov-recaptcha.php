<?php
/**
 * Google reCAPTCHA v2 checkbox and v3 verification.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Verifies selected final actions through one approved endpoint.
 *
 * @since 0.1.0
 */
final class Pcov_Recaptcha implements Pcov_Adapter {
	/**
	 * Current public settings reader.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_settings;
	/**
	 * Private credential reader.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_secret;
	/**
	 * Finite dashboard warning sink.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_warning;
	/**
	 * Binds current root-owned facts; construction makes no remote requests.
	 *
	 * @since 0.1.0
	 * @param callable $settings Callable(action|null):array|WP_Error; saved public settings only.
	 * @param callable $secret Callable():string|WP_Error; server-only credential.
	 * @param callable $warning Callable(finiteCode):void; branded owner setup warning.
	 */
	public function __construct( callable $settings, callable $secret, callable $warning ) {
		$this->pcov_settings = \Closure::fromCallable( $settings );
		$this->pcov_secret   = \Closure::fromCallable( $secret );
		$this->pcov_warning  = \Closure::fromCallable( $warning );
	}
	/**
	 * Reports configuration without claiming a live provider test.
	 *
	 * @since 0.1.0
	 * @return array Existing AdapterStatus shape.
	 */
	public function pcov_status(): array {
		$c       = $this->pcov_configuration( null );
		$enabled = ! is_wp_error( $c ) && $c['enabled'];
		$state   = is_wp_error( $c ) ? 'setup_required' : ( $enabled ? 'configured_unverified' : 'disabled' );
		if ( $enabled && is_wp_error( $this->pcov_credential() ) ) {
			$state = 'setup_required';}
		return array(
			'key'            => 'recaptcha',
			'enabled'        => $enabled,
			'state'          => $state,
			'operations'     => array( 'verify' ),
			'reason'         => 'setup_required' === $state ? __( 'Complete this verification provider’s setup before using protected actions.', 'portalcove' ) : null,
			'settings_route' => null,
		);
	}
	/**
	 * Renders a unique public holder without credentials or executable markup.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed server-selected action.
	 * @param string $instance_id Unique root-issued instance ID.
	 * @return array|\WP_Error Provider and escaped C15/C11 markup.
	 */
	public function pcov_render( string $action, string $instance_id ): array|\WP_Error {
		$c = $this->pcov_configuration( $action );
		if ( is_wp_error( $c ) ) {
			return $c;}
		if ( ! $c['enabled'] || ! in_array( $action, $c['actions'], true ) ) {
			return $this->pcov_refuse( 'pcov_challenge_not_selected', 400 );}
		if ( ! preg_match( '/\A[A-Za-z][A-Za-z0-9_-]{0,119}\z/D', $instance_id ) ) {
			return $this->pcov_refuse( 'pcov_challenge_instance_invalid', 400 );}
		$secret = $this->pcov_credential();
		if ( is_wp_error( $secret ) ) {
			return $secret;}
		$public = array(
			'provider' => 'recaptcha',
			'version'  => $c['version'],
			'site_key' => $c['site_key'],
			'action'   => 'pcov_' . $action,
			'theme'    => $c['theme'],
			'size'     => $c['size'],
			'badge'    => $c['badge'],
		);
		$html   = '<div id="' . esc_attr( $instance_id . '-challenge' ) . '" class="pcov-challenge" data-pcov-challenge="' . esc_attr( wp_json_encode( $public ) ) . '" aria-label="' . esc_attr__( 'Verification challenge', 'portalcove' ) . '"><div class="pcov-challenge-widget"></div><input type="hidden" name="g-recaptcha-response" value=""><p class="pcov-challenge-status" role="status">' . esc_html__( 'Loading verification…', 'portalcove' ) . '</p></div>';
		return array(
			'provider' => 'recaptcha',
			'html'     => $html,
		);
	}
	/**
	 * Consumes a token only for the current selected final action.
	 *
	 * @since 0.1.0
	 * @param array $actor Root-resolved actor; verification grants no resource permission.
	 * @param array $request Exact ephemeral token input only.
	 * @param array $context Trusted mode and saved workflow action.
	 * @return array|\WP_Error Sanitized AdapterResult, never a raw response.
	 */
	public function pcov_execute( array $actor, array $request, array $context ): array|\WP_Error {
		$mode   = $context['mode'] ?? null;
		$action = $context['action'] ?? null;
		if ( ! is_string( $action ) || ! in_array( $action, self::pcov_actions(), true ) || ! in_array( $mode, array( 'final', 'draft', 'preview', 'progress' ), true ) ) {
			return $this->pcov_refuse( 'pcov_challenge_context_invalid', 400 );}
		if ( 'final' !== $mode ) {
			return array(
				'state'     => 'unchanged',
				'reference' => null,
				'data'      => array(
					'provider' => 'recaptcha',
					'verified' => false,
					'skipped'  => true,
				),
				'warnings'  => array(),
			);}
		$c = $this->pcov_configuration( $action );
		if ( is_wp_error( $c ) ) {
			return $c;}
		if ( ! $c['enabled'] || ! in_array( $action, $c['actions'], true ) ) {
			return $this->pcov_refuse( 'pcov_challenge_not_selected', 400 );}
		if ( array_keys( $request ) !== array( 'token' ) || ! is_string( $request['token'] ) || '' === $request['token'] || strlen( $request['token'] ) > 8192 || preg_match( '/[\x00-\x20\x7f]/', $request['token'] ) ) {
			return $this->pcov_refuse( 'pcov_challenge_required', 400 );}
		$secret = $this->pcov_credential();
		if ( is_wp_error( $secret ) ) {
			return $secret;}
		$response = wp_remote_post(
			'https://www.google.com/recaptcha/api/siteverify',
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'sslverify'           => true,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => 16384,
				'headers'             => array( 'Accept' => 'application/json' ),
				'body'                => array(
					'secret'   => $secret,
					'response' => $request['token'],
				),
			)
		);
		unset( $secret );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return $this->pcov_refuse( 'pcov_challenge_temporary', 503 );}
		$body = wp_remote_retrieve_body( $response );
		if ( ! is_string( $body ) || strlen( $body ) > 16384 ) {
			return $this->pcov_refuse( 'pcov_challenge_temporary', 503 );}
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || ! is_bool( $data['success'] ?? null ) ) {
			return $this->pcov_refuse( 'pcov_challenge_temporary', 503 );}
		$codes = $data['error-codes'] ?? array();
		if ( ! is_array( $codes ) || array_filter( $codes, static fn( $v )=> ! is_string( $v ) ) ) {
			return $this->pcov_refuse( 'pcov_challenge_temporary', 503 );}
		if ( array_intersect( $codes, array( 'missing-input-secret', 'invalid-input-secret', 'bad-request', 'Over free quota.' ) ) ) {
			return $this->pcov_refuse( 'pcov_challenge_setup_required', 503 );}
		if ( in_array( 'timeout-or-duplicate', $codes, true ) ) {
			return $this->pcov_refuse( 'pcov_challenge_expired', 400 );}
		if ( in_array( 'internal-error', $codes, true ) ) {
			return $this->pcov_refuse( 'pcov_challenge_temporary', 503 );}
		if ( ! $data['success'] || $codes ) {
			return $this->pcov_refuse( 'pcov_challenge_invalid', 403 );}
		if ( ! is_string( $data['hostname'] ?? null ) || strtolower( $data['hostname'] ) !== $c['hostname'] ) {
			return $this->pcov_refuse( 'pcov_challenge_invalid', 403 );}
		$timestamp = $data['challenge_ts'] ?? null;
		$stamp     = is_string( $timestamp ) && preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]+)?(?:Z|[+-][0-9]{2}:[0-9]{2})\z/D', $timestamp ) ? strtotime( $timestamp ) : false;
		if ( false === $stamp || $stamp > time() + 30 || ( 'v3' === $c['version'] && $stamp < time() - 120 ) ) {
			return $this->pcov_refuse( 'pcov_challenge_expired', 400 );}
		if ( 'v2' === $c['version'] && ( isset( $data['score'] ) || isset( $data['action'] ) ) ) {
			return $this->pcov_refuse( 'pcov_challenge_setup_required', 503 ); }
		if ( 'v3' === $c['version'] && ( ( $data['action'] ?? null ) !== 'pcov_' . $action || ! ( is_float( $data['score'] ?? null ) || is_int( $data['score'] ?? null ) ) || $data['score'] < $c['score'] || $data['score'] > 1 || $data['score'] < 0 ) ) {
			return $this->pcov_refuse( 'pcov_challenge_invalid', 403 );}
		return array(
			'state'     => 'accepted',
			'reference' => null,
			'data'      => array(
				'provider' => 'recaptcha',
				'verified' => true,
				'action'   => $action,
			),
			'warnings'  => array(),
		);
	}
	/**
	 * Validates finite saved settings with protection off by default.
	 *
	 * @since 0.1.0
	 * @param string|null $action Current action or null for owner status.
	 * @return array|\WP_Error Validated settings without credentials.
	 */
	private function pcov_configuration( ?string $action ): array|\WP_Error {
		$raw = ( $this->pcov_settings )( $action );
		if ( is_wp_error( $raw ) || ! is_array( $raw ) || array_diff( array_keys( $raw ), array( 'enabled', 'actions', 'site_key', 'hostname', 'version', 'score', 'badge', 'theme', 'size' ) ) ) {
			return $this->pcov_refuse( 'pcov_challenge_setup_required', 503 );}
		$c = array_merge(
			array(
				'enabled'  => false,
				'actions'  => array(),
				'site_key' => '',
				'hostname' => '',
				'version'  => 'v2',
				'score'    => 0.5,
				'badge'    => 'bottomright',
				'theme'    => 'light',
				'size'     => 'normal',
			),
			$raw
		);
		if ( ! is_bool( $c['enabled'] ) ) {
			return $this->pcov_refuse( 'pcov_challenge_setup_required', 503 );}
		if ( ! $c['enabled'] ) {
			return $c;}
		if ( ! is_array( $c['actions'] ) || ! array_is_list( $c['actions'] ) || ! $c['actions'] || array_filter( $c['actions'], static fn( $v )=> ! is_string( $v ) ) || array_diff( $c['actions'], self::pcov_actions() ) || count( array_unique( $c['actions'] ) ) !== count( $c['actions'] ) || ! is_string( $c['site_key'] ) || ! preg_match( '/\A[A-Za-z0-9_-]{10,200}\z/D', $c['site_key'] ) || ! is_string( $c['hostname'] ) || strlen( $c['hostname'] ) > 253 || ! preg_match( '/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/D', $c['hostname'] ) || str_contains( $c['hostname'], '..' ) || ! in_array( $c['version'], array( 'v2', 'v3' ), true ) || ! in_array( $c['theme'], array( 'light', 'dark' ), true ) || ! in_array( $c['size'], array( 'normal', 'compact' ), true ) || ! in_array( $c['badge'], array( 'bottomright', 'bottomleft', 'inline' ), true ) || ! ( is_int( $c['score'] ) || is_float( $c['score'] ) ) || ! is_finite( (float) $c['score'] ) || $c['score'] < 0 || $c['score'] > 1 ) {
			return $this->pcov_refuse( 'pcov_challenge_setup_required', 503 );}
		if ( null !== $action && ! in_array( $action, self::pcov_actions(), true ) ) {
			return $this->pcov_refuse( 'pcov_challenge_context_invalid', 400 );}
		return $c;
	}
	/**
	 * Retrieves a bounded credential without exposing provider diagnostics.
	 *
	 * @since 0.1.0
	 * @return string|\WP_Error Ephemeral server credential.
	 */
	private function pcov_credential(): string|\WP_Error {
		$v = ( $this->pcov_secret )();
		if ( ! is_string( $v ) || ! preg_match( '/\A[A-Za-z0-9_-]{10,512}\z/D', $v ) ) {
			return $this->pcov_refuse( 'pcov_challenge_setup_required', 503 );
		}return $v;
	}
	/**
	 * Provides only selected product entry points.
	 *
	 * @since 0.1.0
	 * @return array Fixed action list.
	 */
	private static function pcov_actions(): array {
		return array( 'login', 'recovery', 'reset', 'change', 'registration', 'submission', 'content_create', 'content_edit', 'guest_open', 'guest_submit' );
	}
	/**
	 * Maps actionable failures without raw tokens, secrets or responses.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed local code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe refusal.
	 */
	private function pcov_refuse( string $code, int $status ): \WP_Error {
		if ( 'pcov_challenge_setup_required' === $code ) {
			( $this->pcov_warning )( 'pcov_recaptcha_setup_required' );}
		$message = match ( $code ) {
			'pcov_challenge_setup_required'=>__( 'Verification is not configured. The site owner needs to finish setup.', 'portalcove' ),
			'pcov_challenge_temporary'=>__( 'Verification is temporarily unavailable. Refresh the challenge and try again.', 'portalcove' ),
			'pcov_challenge_expired'=>__( 'Verification expired or was already used. Complete a fresh challenge.', 'portalcove' ),
			'pcov_challenge_required'=>__( 'Complete the verification challenge before continuing.', 'portalcove' ),
			default=>__( 'Verification could not be accepted. Complete a fresh challenge.', 'portalcove' ),
		};
		return new \WP_Error(
			$code,
			$message,
			array(
				'status'          => $status,
				'retryable'       => false,
				'challenge_reset' => true,
			)
		);
	}
}
