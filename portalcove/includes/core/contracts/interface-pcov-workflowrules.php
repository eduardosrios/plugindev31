<?php
/**
 * WorkflowRules boundary.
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
 * Defines the WorkflowRules contract.
 *
 * @since 0.1.0
 */
interface Pcov_WorkflowRules {

	/**
	 * Evaluate.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $operation Fixed registered operation name.
	 * @param array  $target Server-resolved target and current revision.
	 * @param array  $form Trusted saved form and schema.
	 * @param array  $proposed Proposed for this domain operation.
	 * @return array|\WP_Error allowed transition/gate/lock/expiry/required-bucket decision array.
	 */
	public function pcov_evaluate( array $actor, string $operation, array $target, array $form, array $proposed ): array|\WP_Error;
}
