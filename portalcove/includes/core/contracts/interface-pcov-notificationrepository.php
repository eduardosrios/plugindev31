<?php
/**
 * NotificationRepository boundary.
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
 * Defines the NotificationRepository contract.
 *
 * @since 0.1.0
 */
interface Pcov_NotificationRepository {

	/**
	 * Insert delivery.
	 *
	 * @since 0.1.0
	 * @param array $validated_snapshot Validated snapshot for this domain operation.
	 * @return array|\WP_Error Notification.
	 */
	public function pcov_insert_delivery( array $validated_snapshot ): array|\WP_Error;

	/**
	 * Claim deliveries.
	 *
	 * @since 0.1.0
	 * @param int    $limit Limit for this domain operation.
	 * @param string $worker_key Worker key for this domain operation.
	 * @return array|\WP_Error bounded claimed Notification list.
	 */
	public function pcov_claim_deliveries( int $limit, string $worker_key ): array|\WP_Error;

	/**
	 * Finish delivery.
	 *
	 * @since 0.1.0
	 * @param int    $id Positive resource identifier.
	 * @param string $claim_key Claim key for this domain operation.
	 * @param int    $expected_revision Expected current revision; null only for creation.
	 * @param array  $attempt Attempt for this domain operation.
	 * @return array|\WP_Error Notification.
	 */
	public function pcov_finish_delivery( int $id, string $claim_key, int $expected_revision, array $attempt ): array|\WP_Error;

	/**
	 * Read delivery.
	 *
	 * @since 0.1.0
	 * @param int $id Positive resource identifier.
	 * @return array|null|\WP_Error Notification|null.
	 */
	public function pcov_read_delivery( int $id ): array|null|\WP_Error;

	/**
	 * List deliveries.
	 *
	 * @since 0.1.0
	 * @param array $scope Policy-produced collection scope.
	 * @param array $query Validated bounded query arguments.
	 * @return array|\WP_Error Page<Notification>.
	 */
	public function pcov_list_deliveries( array $scope, array $query ): array|\WP_Error;

	/**
	 * Cancel delivery.
	 *
	 * @since 0.1.0
	 * @param int $id Positive resource identifier.
	 * @param int $expected_revision Expected current revision; null only for creation.
	 * @return array|\WP_Error Notification.
	 */
	public function pcov_cancel_delivery( int $id, int $expected_revision ): array|\WP_Error;
}
