<?php
/**
 * Adapter boundary.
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
 * Defines the Adapter contract.
 *
 * @since 0.1.0
 */
interface Pcov_Adapter {

	/**
	 * Status.
	 *
	 * @since 0.1.0
	 * @return array AdapterStatus.
	 */
	public function pcov_status(): array;

	/**
	 * Execute.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $request Request for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error AdapterResult.
	 */
	public function pcov_execute( array $actor, array $request, array $context ): array|\WP_Error;
}
