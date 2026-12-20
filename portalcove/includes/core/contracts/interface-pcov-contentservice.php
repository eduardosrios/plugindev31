<?php
/**
 * ContentService boundary.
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
 * Defines the ContentService contract.
 *
 * @since 0.1.0
 */
interface Pcov_ContentService {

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
	 * @return array|\WP_Error allowlisted content DTO.
	 */
	public function pcov_read( array $actor, array $target, array $context ): array|\WP_Error;

	/**
	 * Apply patch.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $form Trusted saved form and schema.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $patch Internal validated field patch.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_apply_patch( array $actor, array $form, array $target, array $patch, array $context ): array|\WP_Error;

	/**
	 * Transition.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param array  $target Server-resolved target and current revision.
	 * @param string $state State for this domain operation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_transition( array $actor, array $target, string $state, array $context ): array|\WP_Error;

	/**
	 * Duplicate.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_duplicate( array $actor, array $target, array $context ): array|\WP_Error;

	/**
	 * Preview.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error authorized finite preview DTO.
	 */
	public function pcov_preview( array $actor, array $target, array $context ): array|\WP_Error;
}
