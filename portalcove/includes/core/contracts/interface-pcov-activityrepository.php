<?php
/**
 * ActivityRepository boundary.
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
 * Defines the ActivityRepository contract.
 *
 * @since 0.1.0
 */
interface Pcov_ActivityRepository {

	/**
	 * Append activity.
	 *
	 * @since 0.1.0
	 * @param array $accepted_event Accepted event for this domain operation.
	 * @return array|\WP_Error deduplicated minimized activity record.
	 */
	public function pcov_append_activity( array $accepted_event ): array|\WP_Error;

	/**
	 * List activity.
	 *
	 * @since 0.1.0
	 * @param array $scope Policy-produced collection scope.
	 * @param array $query Validated bounded query arguments.
	 * @return array|\WP_Error Page<minimized activity DTO>.
	 */
	public function pcov_list_activity( array $scope, array $query ): array|\WP_Error;
}
