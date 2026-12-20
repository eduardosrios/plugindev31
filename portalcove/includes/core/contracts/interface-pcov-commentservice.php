<?php
/**
 * CommentService boundary.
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
 * Defines the CommentService contract.
 *
 * @since 0.1.0
 */
interface Pcov_CommentService {

	/**
	 * List.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $query Validated bounded query arguments.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error Page<allowlisted comment DTO>.
	 */
	public function pcov_list( array $actor, array $query, array $context ): array|\WP_Error;

	/**
	 * Transition.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param array  $targets Targets for this domain operation.
	 * @param string $transition Transition for this domain operation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult with truthful per-item outcomes.
	 */
	public function pcov_transition( array $actor, array $targets, string $transition, array $context ): array|\WP_Error;

	/**
	 * Edit.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $input Typed input from the authorized entry adapter.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_edit( array $actor, array $target, array $input, array $context ): array|\WP_Error;
}
