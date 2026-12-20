<?php
/**
 * AccountService boundary.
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
 * Defines the AccountService contract.
 *
 * @since 0.1.0
 */
interface Pcov_AccountService {

	/**
	 * Register.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $form Trusted saved form and schema.
	 * @param array $patch Internal validated field patch.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_register( array $actor, array $form, array $patch, array $context ): array|\WP_Error;

	/**
	 * Profile.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error allowlisted profile DTO.
	 */
	public function pcov_profile( array $actor, array $target, array $context ): array|\WP_Error;

	/**
	 * Update profile.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $form Trusted saved form and schema.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $patch Internal validated field patch.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_update_profile( array $actor, array $form, array $target, array $patch, array $context ): array|\WP_Error;

	/**
	 * Review.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param array  $target Server-resolved target and current revision.
	 * @param string $decision Decision for this domain operation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_review( array $actor, array $target, string $decision, array $context ): array|\WP_Error;

	/**
	 * Verify.
	 *
	 * @since 0.1.0
	 * @param string $raw_purpose_handle Ephemeral purpose-bound verification handle.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_verify( string $raw_purpose_handle, array $context ): array|\WP_Error;

	/**
	 * Users.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $query Validated bounded query arguments.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error Page<permitted account DTO>.
	 */
	public function pcov_users( array $actor, array $query, array $context ): array|\WP_Error;

	/**
	 * Create user.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $form Trusted saved form and schema.
	 * @param array $patch Internal validated field patch.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_create_user( array $actor, array $form, array $patch, array $context ): array|\WP_Error;

	/**
	 * Edit user.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $form Trusted saved form and schema.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $patch Internal validated field patch.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_edit_user( array $actor, array $form, array $target, array $patch, array $context ): array|\WP_Error;
}
