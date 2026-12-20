<?php
/**
 * Single-use account email verification, separate from password reset.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Persists only a purpose-bound established digest and consumes it by CAS.
 *
 * @since 0.1.0
 */
final class Pcov_Account_Verification {
	/**
	 * Canonical request repository.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current request and admission reader.
	 *
	 * @since 0.1.0
	 * @var Pcov_Admission
	 */
	private Pcov_Admission $pcov_admission;
	/**
	 * Authorizes actual accepted verification-notification link rendering.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_authorize_link;
	/**
	 * Current same-origin configured verification page.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_destination;
	/**
	 * Current verification entry/rate guard.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_guard;

	/**
	 * Binds actual request persistence and finite URL/entry authority.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Canonical request storage.
	 * @param Pcov_Admission            $admission Current admission reader.
	 * @param callable                  $authorize_link Callable(request,context):true|WP_Error; actual subject-only C28 event, never browser flags.
	 * @param callable                  $destination Callable(request):same-origin configured URL|WP_Error.
	 * @param callable                  $guard Callable(context):true|WP_Error; actual verification entry/rate limits.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_Admission $admission, callable $authorize_link, callable $destination, callable $guard ) {
		$this->pcov_definitions    = $definitions;
		$this->pcov_admission      = $admission;
		$this->pcov_authorize_link = \Closure::fromCallable( $authorize_link );
		$this->pcov_destination    = \Closure::fromCallable( $destination );
		$this->pcov_guard          = \Closure::fromCallable( $guard );
	}

	/**
	 * Generates an ephemeral link only at authorized subject notification rendering.
	 *
	 * @since 0.1.0
	 * @param int   $request_id Actual persisted accepted source request.
	 * @param array $context Actual notification/event context; optional bounded ttl.
	 * @return string|\WP_Error Ephemeral URL; never persist/log this return value.
	 */
	public function pcov_link( int $request_id, array $context ): string|\WP_Error {
		$r = $this->pcov_admission->pcov_request( $request_id );
		if ( is_wp_error( $r ) ) {
			return $r;}
		$allowed = ( $this->pcov_authorize_link )( $r, $context );
		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : Pcov_Admission::pcov_error( 'pcov_account_verification_forbidden', 403 );}
		if ( ! in_array( $r['state'], array( 'pending', 'approved' ), true ) || ! $r['payload']['verification_required'] || $r['payload']['email_verified'] ) {
			return Pcov_Admission::pcov_error( 'pcov_account_verification_unavailable', 409 );}
		$ttl = $context['ttl'] ?? 86400;
		if ( ! is_int( $ttl ) || $ttl < 300 || $ttl > 604800 ) {
			return Pcov_Admission::pcov_error( 'pcov_account_verification_invalid', 400 );}
		$url = ( $this->pcov_destination )( $r );
		if ( is_wp_error( $url ) ) {
			return $url;
		}if ( ! is_string( $url ) || ! Pcov_Passwords::pcov_local_url( $url ) || str_contains( $url, 'wp-admin' ) || str_contains( $url, 'wp-login.php' ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_verification_unconfigured', 503 );}
		try {
			$token = bin2hex( random_bytes( 32 ) );
		} catch ( \Throwable ) {
			return Pcov_Admission::pcov_error( 'pcov_account_verification_unavailable', 503 );}
		$r['payload']['verification'] = array(
			'purpose'      => 'account_email',
			'digest'       => wp_hash( $token, 'auth' ),
			'email_digest' => hash( 'sha256', strtolower( $r['payload']['identity']['user_email'] ) ),
			'expires_at'   => time() + $ttl,
			'consumed_at'  => null,
		);
		$saved                        = $this->pcov_definitions->pcov_cas_definition( $r, $r['revision'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;}
		return add_query_arg( 'pcov_verify', $r['id'] . '.' . $token, $url );
	}

	/**
	 * Consumes one exact current email-bound handle without changing a session.
	 *
	 * @since 0.1.0
	 * @param string $raw_purpose_handle Ephemeral requestID.token handle.
	 * @param array  $context Actual root verification entry context.
	 * @return array|\WP_Error Current request result; never auto-login.
	 */
	public function pcov_verify( string $raw_purpose_handle, array $context ): array|\WP_Error {
		$guard = ( $this->pcov_guard )( $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : Pcov_Admission::pcov_error( 'pcov_account_verification_invalid', 400 );}
		if ( strlen( $raw_purpose_handle ) > 100 || ! preg_match( '/\A([1-9][0-9]{0,15})\.([a-f0-9]{64})\z/D', $raw_purpose_handle, $parts ) || ! Pcov_Admission::pcov_id( (int) $parts[1] ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_verification_invalid', 400 );}
		$r = $this->pcov_admission->pcov_request( (int) $parts[1] );
		if ( is_wp_error( $r ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_verification_invalid', 400 );}
		$p = $r['payload'];
		$v = $p['verification'] ?? null;
		if ( ! in_array( $r['state'], array( 'pending', 'approved' ), true ) || ! $p['verification_required'] || $p['email_verified'] || ! is_array( $v ) || 'account_email' !== ( $v['purpose'] ?? null ) || ! is_string( $v['digest'] ?? null ) || ! is_int( $v['expires_at'] ?? null ) || $v['expires_at'] <= time() || null !== ( $v['consumed_at'] ?? null ) || ( $v['email_digest'] ?? null ) !== hash( 'sha256', strtolower( $p['identity']['user_email'] ) ) || ! hash_equals( $v['digest'], wp_hash( $parts[2], 'auth' ) ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_verification_invalid', 400 );}
		if ( null !== $p['user_id'] ) {
			$user = get_userdata( $p['user_id'] );
			if ( ! $user instanceof \WP_User || 0 !== strcasecmp( $user->user_email, $p['identity']['user_email'] ) || (string) get_user_meta( $p['user_id'], 'pcov_account_request_id', true ) !== (string) $r['id'] ) {
				return Pcov_Admission::pcov_error( 'pcov_account_verification_invalid', 400 );}
		}
		$r['payload']['email_verified']              = true;
		$r['payload']['verification']['digest']      = null;
		$r['payload']['verification']['consumed_at'] = time();
		$saved                                       = $this->pcov_definitions->pcov_cas_definition( $r, $r['revision'] );
		if ( is_wp_error( $saved ) ) {
			return Pcov_Admission::pcov_error( 'pcov_account_verification_invalid', 400 );}
		$result                       = Pcov_Admission::pcov_result( $context, 'updated', $saved );
		$result['data']['auto_login'] = false;
		$this->pcov_admission->pcov_emit( $saved, 'account.verified', $context );
		$this->pcov_admission->pcov_setup_password( $saved, $context );
		$continued = $this->pcov_admission->pcov_continue( $saved, $context );
		if ( is_wp_error( $continued ) ) {
			return $continued;
		}if ( is_array( $continued ) ) {
			$result['data']['content_resource'] = $continued;}
		return $result;
	}
}
