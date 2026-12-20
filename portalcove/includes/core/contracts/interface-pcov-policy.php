<?php
/**
 * Policy boundary.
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
 * Defines the Policy contract.
 *
 * @since 0.1.0
 */
interface Pcov_Policy {

	/**
	 * Decide.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $operation Fixed registered operation name.
	 * @param array  $target Server-resolved target and current revision.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error PolicyDecision.
	 */
	public function pcov_decide( array $actor, string $operation, array $target, array $context ): array|\WP_Error;

	/**
	 * Scope.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $operation Fixed registered operation name.
	 * @param array  $query Validated bounded query arguments.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error Scope.
	 */
	public function pcov_scope( array $actor, string $operation, array $query, array $context ): array|\WP_Error;
}
