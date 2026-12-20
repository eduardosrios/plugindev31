<?php
/**
 * SubmissionService boundary.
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
 * Defines the SubmissionService contract.
 *
 * @since 0.1.0
 */
interface Pcov_SubmissionService {

	/**
	 * Save draft.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $form_id Saved form identifier.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $input Typed input from the authorized entry adapter.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_save_draft( array $actor, int $form_id, array $target, array $input, array $context ): array|\WP_Error;

	/**
	 * Submit.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $form_id Saved form identifier.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $input Typed input from the authorized entry adapter.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_submit( array $actor, int $form_id, array $target, array $input, array $context ): array|\WP_Error;
}
