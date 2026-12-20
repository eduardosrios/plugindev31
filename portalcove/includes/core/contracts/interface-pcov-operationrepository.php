<?php
/**
 * OperationRepository boundary.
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
 * Defines the OperationRepository contract.
 *
 * @since 0.1.0
 */
interface Pcov_OperationRepository {

	/**
	 * Claim operation.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $context Server-resolved operation or read context.
	 * @param array $target Server-resolved target and current revision.
	 * @param array $nonsecret_intent Nonsecret intent for this domain operation.
	 * @return array|\WP_Error OperationReceipt.
	 */
	public function pcov_claim_operation( array $actor, array $context, array $target, array $nonsecret_intent ): array|\WP_Error;

	/**
	 * Checkpoint operation.
	 *
	 * @since 0.1.0
	 * @param string $operation_id Server-bound durable operation key.
	 * @param int    $expected_revision Expected current revision; null only for creation.
	 * @param array  $checkpoint Checkpoint for this domain operation.
	 * @return array|\WP_Error OperationReceipt.
	 */
	public function pcov_checkpoint_operation( string $operation_id, int $expected_revision, array $checkpoint ): array|\WP_Error;

	/**
	 * Complete operation.
	 *
	 * @since 0.1.0
	 * @param string $operation_id Server-bound durable operation key.
	 * @param int    $expected_revision Expected current revision; null only for creation.
	 * @param array  $result Result for this domain operation.
	 * @return array|\WP_Error OperationReceipt.
	 */
	public function pcov_complete_operation( string $operation_id, int $expected_revision, array $result ): array|\WP_Error;

	/**
	 * Read operation.
	 *
	 * @since 0.1.0
	 * @param string $operation_id Server-bound durable operation key.
	 * @return array|null|\WP_Error OperationReceipt|null.
	 */
	public function pcov_read_operation( string $operation_id ): array|null|\WP_Error;
}
