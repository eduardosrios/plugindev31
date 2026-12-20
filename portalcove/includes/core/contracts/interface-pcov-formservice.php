<?php
/**
 * FormService boundary.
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
 * Defines the FormService contract.
 *
 * @since 0.1.0
 */
interface Pcov_FormService {

	/**
	 * Load.
	 *
	 * @since 0.1.0
	 * @param int      $form_id Saved form identifier.
	 * @param int|null $expected_revision Expected current revision; null only for creation.
	 * @return array|\WP_Error TrustedForm.
	 */
	public function pcov_load( int $form_id, ?int $expected_revision = null ): array|\WP_Error;

	/**
	 * Validate.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param array  $form Trusted saved form and schema.
	 * @param array  $target Server-resolved target and current revision.
	 * @param array  $input Typed input from the authorized entry adapter.
	 * @param string $mode Validation mode: draft or final.
	 * @return array|\WP_Error ValidatedPatch.
	 */
	public function pcov_validate( array $actor, array $form, array $target, array $input, string $mode ): array|\WP_Error;
}
