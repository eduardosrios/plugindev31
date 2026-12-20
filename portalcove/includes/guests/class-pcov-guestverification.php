<?php
/**
 * One-use email confirmation for a guest submission, separate from account gates.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Issues links only at the actual intended-subject notification boundary.
 *
 * @since 0.1.0
 */
final class Pcov_GuestVerification {
	/**
	 * Digest-only persistence.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressGuestRepository
	 */
	private Pcov_WordPressGuestRepository $pcov_repository;
	/**
	 * Current saved form loader.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Fixed verification POST admission, never a posted authority flag.
	 *
	 * @since 0.1.0
	 * @var callable
	 */
	private $pcov_guard;
	/**
	 * Root-owned local verification landing URL.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	private string $pcov_url;

	/**
	 * Binds real persistence, saved forms and the root's verified public transport.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressGuestRepository $repository Guest persistence.
	 * @param Pcov_FormService              $forms Current forms.
	 * @param callable                      $guard Fixed guard(scope,form,context):true|WP_Error, checking actual POST admission.
	 * @param string                        $verification_url Same-origin root-owned confirmation landing page.
	 */
	public function __construct( Pcov_WordPressGuestRepository $repository, Pcov_FormService $forms, callable $guard, string $verification_url ) {
		$this->pcov_repository = $repository;
		$this->pcov_forms      = $forms;
		$this->pcov_guard      = $guard;
		$this->pcov_url        = $verification_url;
	}

	/**
	 * Generates a short-lived URL for the actual currently intended subject only.
	 *
	 * Call only from C28 tokenContextReader after subject-only recipient authorization.
	 * Neither this returned URL nor its raw token may enter an event, outbox or log.
	 *
	 * @since 0.1.0
	 * @param int    $scope_id Server-resolved accepted-event scope reference.
	 * @param string $recipient Actual authorized subject mailbox, never a browser recipient.
	 * @return string|\WP_Error Ephemeral local URL or unavailable identity/configuration.
	 */
	public function pcov_issue_link( int $scope_id, string $recipient ): string|\WP_Error {
		$scope = $this->pcov_repository->pcov_read_private_scope( $scope_id );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		$form = $this->pcov_current( $scope );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$email = $scope['identity']['email'] ?? null;
		$local = wp_parse_url( home_url( '/' ) );
		$url   = wp_parse_url( $this->pcov_url );
		if ( ! is_string( $email ) || ! is_email( $email ) || ! is_email( $recipient ) || strtolower( $email ) !== strtolower( $recipient ) || ! is_array( $url ) || ( isset( $url['user'] ) || isset( $url['pass'] ) ) || isset( $url['fragment'] ) || ( $url['scheme'] ?? null ) !== ( $local['scheme'] ?? null ) || ( $url['host'] ?? null ) !== ( $local['host'] ?? null ) || ( $url['port'] ?? null ) !== ( $local['port'] ?? null ) ) {
			return $this->pcov_error( 'pcov_guest_identity', 422 ); }
		try {
			$raw = bin2hex( random_bytes( 32 ) );
		} catch ( \Throwable $error ) {
			return $this->pcov_error( 'pcov_guest_random', 503 ); }
		$expires = min( time() + 1200, (int) strtotime( $scope['expires_at'] . ' UTC' ) );
		$grant   = $this->pcov_repository->pcov_issue_grant(
			array(
				'purpose'       => 'guest_submission_email',
				'token_digest'  => hash( 'sha256', $raw ),
				'scope_id'      => $scope['id'],
				'form_id'       => $form['form_id'],
				'form_revision' => $form['revision'],
				'draft_id'      => $scope['draft_id'],
				'email_digest'  => $scope['email_digest'],
				'expires_at'    => gmdate( 'Y-m-d H:i:s', $expires ),
			)
		);
		return is_wp_error( $grant ) ? $grant : add_query_arg( 'pcov_guest_verify', $raw, $this->pcov_url );
	}

	/**
	 * Consumes the token after a deliberate admitted verification POST.
	 *
	 * @since 0.1.0
	 * @param string $raw Ephemeral purpose-bound handle, never a guest cookie handle.
	 * @param array  $context Root-resolved transport admission and operation ID.
	 * @return array|\WP_Error Actual operation receipt; no account/payment/moderation mutation.
	 */
	public function pcov_verify( string $raw, array $context ): array|\WP_Error {
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $raw ) || ! is_string( $context['operation_id'] ?? null ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $context['operation_id'] ) ) {
			return $this->pcov_error( 'pcov_guest_grant_unavailable', 422 ); }
		$digest = hash( 'sha256', $raw );
		$grant  = $this->pcov_repository->pcov_read_grant_digest( $digest );
		if ( is_wp_error( $grant ) ) {
			return $grant; }
		if ( null === $grant || null !== $grant['consumed_at'] || strtotime( $grant['expires_at'] . ' UTC' ) <= time() ) {
			return $this->pcov_error( 'pcov_guest_grant_unavailable', 409 ); }
		$scope = $this->pcov_repository->pcov_read_private_scope( $grant['scope_id'] );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		$form = $this->pcov_current( $scope );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$admitted = call_user_func( $this->pcov_guard, $this->pcov_repository->pcov_public( $scope ), $form, $context );
		if ( true !== $admitted ) {
			return is_wp_error( $admitted ) ? $admitted : $this->pcov_error( 'pcov_guest_forbidden', 403 ); }
		$result = $this->pcov_repository->pcov_consume_grant(
			'guest_submission_email',
			$digest,
			array(
				'scope_id'      => $scope['id'],
				'form_id'       => $form['form_id'],
				'form_revision' => $form['revision'],
				'draft_id'      => $scope['draft_id'],
				'email_digest'  => $scope['email_digest'],
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result; }
		return array(
			'operation_id' => $context['operation_id'],
			'effect'       => 'updated',
			'resource'     => array(
				'kind'     => 'guest_scope',
				'id'       => $result['id'],
				'revision' => $result['revision'],
			),
			'state'        => 'verified',
			'data'         => array( 'scope' => $result ),
			'warnings'     => array(),
		);
	}

	/**
	 * Reloads current enabled configuration and refuses stale scope/identity bindings.
	 *
	 * @since 0.1.0
	 * @param array|null $scope Current private scope or missing record.
	 * @return array|\WP_Error Actual enabled form or safe refusal.
	 */
	private function pcov_current( ?array $scope ): array|\WP_Error {
		if ( null === $scope || 'open' !== $scope['state'] || 'not_required' === $scope['verification_state'] || strtotime( $scope['expires_at'] . ' UTC' ) <= time() ) {
			return $this->pcov_error( 'pcov_guest_grant_unavailable', 409 ); }
		$form = $this->pcov_forms->pcov_load( $scope['form_id'], $scope['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$config = Pcov_GuestScopes::pcov_configuration( $form );
		if ( is_wp_error( $config ) ) {
			return $config; }
		if ( ! $config['verification_required'] || $config['owner_user_id'] !== $scope['owner_user_id'] || 'enabled' !== $form['status'] || '' === $scope['email_digest'] || hash( 'sha256', strtolower( $scope['identity']['email'] ?? '' ) ) !== $scope['email_digest'] ) {
			return $this->pcov_error( 'pcov_guest_grant_unavailable', 409 ); }
		return $form;
	}

	/**
	 * Returns a safe error without any mailbox, token or action URL.
	 *
	 * @since 0.1.0
	 * @param string $code Finite error code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe error.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This verification link is unavailable or has changed. Request a new link from the form.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		); }
}
