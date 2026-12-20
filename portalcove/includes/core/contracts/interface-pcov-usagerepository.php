<?php
/**
 * UsageRepository boundary.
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
 * Defines the UsageRepository contract.
 *
 * @since 0.1.0
 */
interface Pcov_UsageRepository {

	/**
	 * Reserve usage.
	 *
	 * @since 0.1.0
	 * @param array  $bucket_specs Bucket specs for this domain operation.
	 * @param string $operation_id Server-bound durable operation key.
	 * @param array  $target Server-resolved target and current revision.
	 * @return array|\WP_Error UsageReservation.
	 */
	public function pcov_reserve_usage( array $bucket_specs, string $operation_id, array $target ): array|\WP_Error;

	/**
	 * Commit usage.
	 *
	 * @since 0.1.0
	 * @param array $reservation_ids Reservation ids for this domain operation.
	 * @param array $resource_ref Resource for this domain operation.
	 * @return array|\WP_Error UsageReservation.
	 */
	public function pcov_commit_usage( array $reservation_ids, array $resource_ref ): array|\WP_Error;

	/**
	 * Release usage.
	 *
	 * @since 0.1.0
	 * @param array $reservation_ids Reservation ids for this domain operation.
	 * @return array|\WP_Error UsageReservation.
	 */
	public function pcov_release_usage( array $reservation_ids ): array|\WP_Error;

	/**
	 * Restore usage.
	 *
	 * @since 0.1.0
	 * @param array  $resource_ref Resource for this domain operation.
	 * @param string $eligible_period_key Eligible period key for this domain operation.
	 * @param string $operation_id Server-bound durable operation key.
	 * @return array|\WP_Error once-only restoration outcome.
	 */
	public function pcov_restore_usage( array $resource_ref, string $eligible_period_key, string $operation_id ): array|\WP_Error;
}
