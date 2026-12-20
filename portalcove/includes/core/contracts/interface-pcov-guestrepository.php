<?php
/**
 * GuestRepository boundary.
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
 * Defines the GuestRepository contract.
 *
 * @since 0.1.0
 */
interface Pcov_GuestRepository {

	/**
	 * Create scope.
	 *
	 * @since 0.1.0
	 * @param array $record Record for this domain operation.
	 * @return array|\WP_Error GuestScope.
	 */
	public function pcov_create_scope( array $record ): array|\WP_Error;

	/**
	 * Find scope digest.
	 *
	 * @since 0.1.0
	 * @param string $digest Digest for this domain operation.
	 * @return array|null|\WP_Error GuestScope|null.
	 */
	public function pcov_find_scope_digest( string $digest ): array|null|\WP_Error;

	/**
	 * Bind scope draft.
	 *
	 * @since 0.1.0
	 * @param int $scope_id Scope id for this domain operation.
	 * @param int $draft_id Draft id for this domain operation.
	 * @param int $expected_revision Expected current revision; null only for creation.
	 * @return array|\WP_Error GuestScope.
	 */
	public function pcov_bind_scope_draft( int $scope_id, int $draft_id, int $expected_revision ): array|\WP_Error;

	/**
	 * Issue grant.
	 *
	 * @since 0.1.0
	 * @param array $purpose_bound_record Purpose bound record for this domain operation.
	 * @return array|\WP_Error grant metadata without raw token.
	 */
	public function pcov_issue_grant( array $purpose_bound_record ): array|\WP_Error;

	/**
	 * Consume grant.
	 *
	 * @since 0.1.0
	 * @param string $purpose Purpose for this domain operation.
	 * @param string $digest Digest for this domain operation.
	 * @param array  $binding Binding for this domain operation.
	 * @return array|\WP_Error one consumed purpose/object binding.
	 */
	public function pcov_consume_grant( string $purpose, string $digest, array $binding ): array|\WP_Error;

	/**
	 * Expire scope.
	 *
	 * @since 0.1.0
	 * @param int $scope_id Scope id for this domain operation.
	 * @param int $expected_revision Expected current revision; null only for creation.
	 * @return array|\WP_Error GuestScope.
	 */
	public function pcov_expire_scope( int $scope_id, int $expected_revision ): array|\WP_Error;
}
