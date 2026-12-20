<?php
/**
 * ReportService boundary.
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
 * Defines the ReportService contract.
 *
 * @since 0.1.0
 */
interface Pcov_ReportService {

	/**
	 * Read.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $report_key Report key for this domain operation.
	 * @param array  $query Validated bounded query arguments.
	 * @return array|\WP_Error named period/unit scoped report DTO.
	 */
	public function pcov_read( array $actor, string $report_key, array $query ): array|\WP_Error;

	/**
	 * Record.
	 *
	 * @since 0.1.0
	 * @param array $event Event for this domain operation.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_record( array $event ): array|\WP_Error;
}
