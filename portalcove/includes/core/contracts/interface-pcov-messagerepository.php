<?php
/**
 * MessageRepository boundary.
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
 * Defines the MessageRepository contract.
 *
 * @since 0.1.0
 */
interface Pcov_MessageRepository {

	/**
	 * Threads.
	 *
	 * @since 0.1.0
	 * @param array $scope Policy-produced collection scope.
	 * @param array $query Validated bounded query arguments.
	 * @return array|\WP_Error Page<Conversation>.
	 */
	public function pcov_threads( array $scope, array $query ): array|\WP_Error;

	/**
	 * Messages.
	 *
	 * @since 0.1.0
	 * @param int   $thread_id Thread id for this domain operation.
	 * @param array $scope Policy-produced collection scope.
	 * @param array $query Validated bounded query arguments.
	 * @return array|\WP_Error Page<Message>.
	 */
	public function pcov_messages( int $thread_id, array $scope, array $query ): array|\WP_Error;

	/**
	 * Write message.
	 *
	 * @since 0.1.0
	 * @param array    $actor Server-resolved actor and authority.
	 * @param int|null $thread_id Thread id for this domain operation.
	 * @param array    $validated_message Validated message for this domain operation.
	 * @param array    $asset_ids Asset ids for this domain operation.
	 * @param string   $operation_id Server-bound durable operation key.
	 * @return array|\WP_Error Message.
	 */
	public function pcov_write_message( array $actor, ?int $thread_id, array $validated_message, array $asset_ids, string $operation_id ): array|\WP_Error;

	/**
	 * Hide thread.
	 *
	 * @since 0.1.0
	 * @param int $thread_id Thread id for this domain operation.
	 * @param int $participant_user_id Participant user id for this domain operation.
	 * @param int $through_message_id Through message id for this domain operation.
	 * @return array|\WP_Error participant visibility state.
	 */
	public function pcov_hide_thread( int $thread_id, int $participant_user_id, int $through_message_id ): array|\WP_Error;
}
