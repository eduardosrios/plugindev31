<?php
/**
 * DirectoryService boundary.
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
 * Defines the DirectoryService contract.
 *
 * @since 0.1.0
 */
interface Pcov_DirectoryService {

	/**
	 * List.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $query Validated bounded query arguments.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error Page<consented profile summary>.
	 */
	public function pcov_list( array $actor, array $query, array $context ): array|\WP_Error;

	/**
	 * Read.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $user_id User id for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error allowlisted public profile DTO.
	 */
	public function pcov_read( array $actor, int $user_id, array $context ): array|\WP_Error;
}
