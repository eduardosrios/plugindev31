<?php
/**
 * TermService boundary.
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
 * Defines the TermService contract.
 *
 * @since 0.1.0
 */
interface Pcov_TermService {

	/**
	 * List.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $query Validated bounded query arguments.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error Page.
	 */
	public function pcov_list( array $actor, array $query, array $context ): array|\WP_Error;

	/**
	 * Read.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error allowlisted term DTO.
	 */
	public function pcov_read( array $actor, array $target, array $context ): array|\WP_Error;

	/**
	 * Save.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $form Trusted saved form and schema.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $input Typed input from the authorized entry adapter.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_save( array $actor, array $form, array $target, array $input, array $context ): array|\WP_Error;

	/**
	 * Delete.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_delete( array $actor, array $target, array $context ): array|\WP_Error;
}
