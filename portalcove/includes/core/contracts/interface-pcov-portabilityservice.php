<?php
/**
 * PortabilityService boundary.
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
 * Defines the PortabilityService contract.
 *
 * @since 0.1.0
 */
interface Pcov_PortabilityService {

	/**
	 * Export.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $selection Selection for this domain operation.
	 * @return array|\WP_Error protected versioned JSON document.
	 */
	public function pcov_export( array $actor, array $selection ): array|\WP_Error;

	/**
	 * Inspect.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $json Json for this domain operation.
	 * @return array|\WP_Error validated impact/conflict preview DTO.
	 */
	public function pcov_inspect( array $actor, string $json ): array|\WP_Error;

	/**
	 * Import.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $inspected_selection Inspected selection for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_import( array $actor, array $inspected_selection, array $context ): array|\WP_Error;
}
