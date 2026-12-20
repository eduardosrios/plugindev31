<?php
/**
 * AuthenticationService boundary.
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
 * Defines the AuthenticationService contract.
 *
 * @since 0.1.0
 */
interface Pcov_AuthenticationService {

	/**
	 * Login.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $input Typed input from the authorized entry adapter.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_login( array $actor, array $input, array $context ): array|\WP_Error;

	/**
	 * Logout.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_logout( array $actor, array $context ): array|\WP_Error;

	/**
	 * Request reset.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $input Typed input from the authorized entry adapter.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error neutral OperationResult.
	 */
	public function pcov_request_reset( array $actor, array $input, array $context ): array|\WP_Error;

	/**
	 * Reset password.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $input Typed input from the authorized entry adapter.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_reset_password( array $actor, array $input, array $context ): array|\WP_Error;

	/**
	 * Social sign in.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $verified_identity Verified provider identity facts.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_social_sign_in( array $actor, array $verified_identity, array $context ): array|\WP_Error;
}
