<?php
/**
 * GuestService boundary.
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
 * Defines the GuestService contract.
 *
 * @since 0.1.0
 */
interface Pcov_GuestService {

	/**
	 * Open.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $form_id Saved form identifier.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error GuestOpenResult (internal root delivery only).
	 */
	public function pcov_open( array $actor, int $form_id, array $context ): array|\WP_Error;

	/**
	 * Resolve scope.
	 *
	 * @since 0.1.0
	 * @param string $raw_handle Ephemeral purpose-bound guest handle.
	 * @param int    $form_id Saved form identifier.
	 * @return array|\WP_Error GuestScope.
	 */
	public function pcov_resolve_scope( string $raw_handle, int $form_id ): array|\WP_Error;

	/**
	 * Verify.
	 *
	 * @since 0.1.0
	 * @param string $raw_purpose_handle Ephemeral purpose-bound verification handle.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_verify( string $raw_purpose_handle, array $context ): array|\WP_Error;

	/**
	 * Expire.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $scope_id Scope id for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_expire( array $actor, int $scope_id, array $context ): array|\WP_Error;
}
