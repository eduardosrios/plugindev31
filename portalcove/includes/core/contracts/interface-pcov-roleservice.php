<?php
/**
 * RoleService boundary.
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
 * Defines the RoleService contract.
 *
 * @since 0.1.0
 */
interface Pcov_RoleService {

	/**
	 * List.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @return array|\WP_Error bounded permitted role DTO list.
	 */
	public function pcov_list( array $actor ): array|\WP_Error;

	/**
	 * Save.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $role_key Role key for this domain operation.
	 * @param array  $input Typed input from the authorized entry adapter.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_save( array $actor, string $role_key, array $input, array $context ): array|\WP_Error;

	/**
	 * Assign.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param int    $user_id User id for this domain operation.
	 * @param string $role_key Role key for this domain operation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_assign( array $actor, int $user_id, string $role_key, array $context ): array|\WP_Error;

	/**
	 * Delete.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $role_key Role key for this domain operation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_delete( array $actor, string $role_key, array $context ): array|\WP_Error;
}
