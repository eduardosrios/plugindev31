<?php
/**
 * ToolService boundary.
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
 * Defines the ToolService contract.
 *
 * @since 0.1.0
 */
interface Pcov_ToolService {

	/**
	 * Run.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $tool_key Tool key for this domain operation.
	 * @param array  $input Typed input from the authorized entry adapter.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_run( array $actor, string $tool_key, array $input, array $context ): array|\WP_Error;
}
