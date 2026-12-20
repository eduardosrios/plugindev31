<?php
/**
 * BillingService boundary.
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
 * Defines the BillingService contract.
 *
 * @since 0.1.0
 */
interface Pcov_BillingService {

	/**
	 * Quote.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $selection Selection for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error Quote.
	 */
	public function pcov_quote( array $actor, array $selection, array $context ): array|\WP_Error;

	/**
	 * Create order.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param string $quote_key Quote key for this domain operation.
	 * @param array  $target Server-resolved target and current revision.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult data.order=Order.
	 */
	public function pcov_create_order( array $actor, string $quote_key, array $target, array $context ): array|\WP_Error;

	/**
	 * Checkout.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param int    $order_id Order id for this domain operation.
	 * @param string $gateway_key Gateway key for this domain operation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_checkout( array $actor, int $order_id, string $gateway_key, array $context ): array|\WP_Error;

	/**
	 * Apply event.
	 *
	 * @since 0.1.0
	 * @param array $verified_event Minimum persisted verified event facts.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_apply_event( array $verified_event ): array|\WP_Error;

	/**
	 * Manual decision.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor and authority.
	 * @param int    $order_id Order id for this domain operation.
	 * @param string $decision Decision for this domain operation.
	 * @param array  $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_manual_decision( array $actor, int $order_id, string $decision, array $context ): array|\WP_Error;

	/**
	 * Read order.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $order_id Order id for this domain operation.
	 * @return array|\WP_Error Order.
	 */
	public function pcov_read_order( array $actor, int $order_id ): array|\WP_Error;
}
