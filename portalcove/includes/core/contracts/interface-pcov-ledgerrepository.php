<?php
/**
 * LedgerRepository boundary.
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
 * Defines the LedgerRepository contract.
 *
 * @since 0.1.0
 */
interface Pcov_LedgerRepository {

	/**
	 * Insert order.
	 *
	 * @since 0.1.0
	 * @param array $server_order Server order for this domain operation.
	 * @return array|\WP_Error Order.
	 */
	public function pcov_insert_order( array $server_order ): array|\WP_Error;

	/**
	 * Get order.
	 *
	 * @since 0.1.0
	 * @param int $order_id Order id for this domain operation.
	 * @return array|null|\WP_Error Order|null.
	 */
	public function pcov_get_order( int $order_id ): array|null|\WP_Error;

	/**
	 * Transition order.
	 *
	 * @since 0.1.0
	 * @param int   $order_id Order id for this domain operation.
	 * @param int   $expected_revision Expected current revision; null only for creation.
	 * @param array $transition Transition for this domain operation.
	 * @return array|\WP_Error Order.
	 */
	public function pcov_transition_order( int $order_id, int $expected_revision, array $transition ): array|\WP_Error;

	/**
	 * Append ledger.
	 *
	 * @since 0.1.0
	 * @param array $immutable_entry Immutable entry for this domain operation.
	 * @return array|\WP_Error immutable ledger row.
	 */
	public function pcov_append_ledger( array $immutable_entry ): array|\WP_Error;

	/**
	 * Verified event.
	 *
	 * @since 0.1.0
	 * @param int $ledger_id Ledger id for this domain operation.
	 * @return array|null|\WP_Error VerifiedProviderEvent|null.
	 */
	public function pcov_verified_event( int $ledger_id ): array|null|\WP_Error;

	/**
	 * Get entitlement.
	 *
	 * @since 0.1.0
	 * @param int $id Positive resource identifier.
	 * @return array|null|\WP_Error Entitlement|null.
	 */
	public function pcov_get_entitlement( int $id ): array|null|\WP_Error;

	/**
	 * Transition entitlement.
	 *
	 * @since 0.1.0
	 * @param int   $id Positive resource identifier.
	 * @param int   $expected_revision Expected current revision; null only for creation.
	 * @param array $transition Transition for this domain operation.
	 * @return array|\WP_Error Entitlement.
	 */
	public function pcov_transition_entitlement( int $id, int $expected_revision, array $transition ): array|\WP_Error;
}
