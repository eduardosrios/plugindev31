<?php
/**
 * MessageService boundary.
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
 * Defines the MessageService contract.
 *
 * @since 0.1.0
 */
interface Pcov_MessageService {

	/**
	 * Threads.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param array $query Validated bounded query arguments.
	 * @return array|\WP_Error Page<Conversation>.
	 */
	public function pcov_threads( array $actor, array $query ): array|\WP_Error;

	/**
	 * Read.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $thread_id Thread id for this domain operation.
	 * @param array $query Validated bounded query arguments.
	 * @return array|\WP_Error Page<Message>.
	 */
	public function pcov_read( array $actor, int $thread_id, array $query ): array|\WP_Error;

	/**
	 * Send.
	 *
	 * @since 0.1.0
	 * @param array    $actor Server-resolved actor and authority.
	 * @param int|null $thread_id Thread id for this domain operation.
	 * @param array    $input Typed input from the authorized entry adapter.
	 * @param array    $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult data.message=Message.
	 */
	public function pcov_send( array $actor, ?int $thread_id, array $input, array $context ): array|\WP_Error;

	/**
	 * Hide for me.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor and authority.
	 * @param int   $thread_id Thread id for this domain operation.
	 * @param array $context Server-resolved operation or read context.
	 * @return array|\WP_Error OperationResult.
	 */
	public function pcov_hide_for_me( array $actor, int $thread_id, array $context ): array|\WP_Error;
}
