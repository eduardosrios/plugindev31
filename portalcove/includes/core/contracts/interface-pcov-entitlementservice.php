<?php
/**
 * EntitlementService boundary.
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
 * Defines the EntitlementService contract.
 *
 * @since 0.1.0
 */
interface Pcov_EntitlementService {

	/**
	 * Check.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error eligibility facts with Entitlement|null.
	 */
	public function pcov_check( array $actor, array $target, array $context ): array|\WP_Error;

	/**
	 * Assign.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $user_id User id for this domain operation.
	 * @param int   $plan_id Plan id for this domain operation.
	 * @param array $input Typed input from the authorized entry adapter.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_assign( array $actor, int $user_id, int $plan_id, array $input, array $context ): array|\WP_Error;

	/**
	 * Transition.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param int    $entitlement_id Entitlement id for this domain operation.
	 * @param string $transition Transition for this domain operation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_transition( array $actor, int $entitlement_id, string $transition, array $context ): array|\WP_Error;
}
