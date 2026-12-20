<?php
/**
 * UsageService boundary.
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
 * Defines the UsageService contract.
 *
 * @since 0.1.0
 */
interface Pcov_UsageService {

	/**
	 * Reserve.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $buckets Buckets for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error UsageReservation.
	 */
	public function pcov_reserve( array $actor, array $target, array $buckets, array $context ): array|\WP_Error;

	/**
	 * Commit.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $reservation Reservation for this domain operation.
	 * @param array $resource_ref Resource for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error UsageReservation.
	 */
	public function pcov_commit( array $actor, array $reservation, array $resource_ref, array $context ): array|\WP_Error;

	/**
	 * Release.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $reservation Reservation for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error UsageReservation.
	 */
	public function pcov_release( array $actor, array $reservation, array $context ): array|\WP_Error;

	/**
	 * Restore on delete.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $resource_ref Resource for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_restore_on_delete( array $actor, array $resource_ref, array $context ): array|\WP_Error;
}
