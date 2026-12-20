<?php
/**
 * NativeBridge boundary.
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
 * Defines the NativeBridge contract.
 *
 * @since 0.1.0
 */
interface Pcov_NativeBridge {

	/**
	 * Resolve.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $surface_key Surface key for this domain operation.
	 * @param array  $params Params for this domain operation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error finite authorized child URL and public frame descriptor.
	 */
	public function pcov_resolve( array $actor, string $surface_key, array $params, array $context ): array|\WP_Error;

	/**
	 * Authorize request.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $native_request Native request for this domain operation.
	 * @return array|\WP_Error PolicyDecision plus exact native response kind.
	 */
	public function pcov_authorize_request( array $actor, array $native_request ): array|\WP_Error;
}
