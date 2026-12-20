<?php
/**
 * NotificationService boundary.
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
 * Defines the NotificationService contract.
 *
 * @since 0.1.0
 */
interface Pcov_NotificationService {

	/**
	 * Notify.
	 *
	 * @since 0.1.0
	 * @param array $event Event for this domain operation.
	 * @return array|\WP_Error OperationResult data contains delivery identifiers and status only.
	 */
	public function pcov_notify( array $event ): array|\WP_Error;

	/**
	 * List.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $query Validated bounded query arguments.
	 * @return array|\WP_Error Page<Notification>.
	 */
	public function pcov_list( array $actor, array $query ): array|\WP_Error;

	/**
	 * Retry.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $notification_id Notification id for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_retry( array $actor, int $notification_id, array $context ): array|\WP_Error;

	/**
	 * Cancel.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $notification_id Notification id for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_cancel( array $actor, int $notification_id, array $context ): array|\WP_Error;

	/**
	 * Work.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $limit Limit for this domain operation.
	 * @return array|\WP_Error bounded worker outcome.
	 */
	public function pcov_work( array $actor, int $limit ): array|\WP_Error;
}
