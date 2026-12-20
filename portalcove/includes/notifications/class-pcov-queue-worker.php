<?php
/**
 * Bounded scheduled notification work and terminal retention.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Runs existing authorized dispatch and maintenance without installing scheduler hooks.
 *
 * @since 0.1.0
 */
final class Pcov_Queue_Worker {
	/**
	 * Existing actual dispatcher and conservative recovery wrapper.
	 *
	 * @since 0.1.0
	 * @var Pcov_EventNotifications
	 */
	private Pcov_EventNotifications $pcov_notifications;
	/**
	 * Current-policy terminal retention service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Queue
	 */
	private Pcov_Queue $pcov_queue;

	/**
	 * Binds the actual dispatcher and scoped retention service.
	 *
	 * @since 0.1.0
	 * @param Pcov_EventNotifications $notifications Actual event service; no parallel dispatch implementation.
	 * @param Pcov_Queue              $queue Current-policy queue management service.
	 */
	public function __construct( Pcov_EventNotifications $notifications, Pcov_Queue $queue ) {
		$this->pcov_notifications = $notifications;
		$this->pcov_queue         = $queue;
	}

	/**
	 * Runs one bounded invocation under an actual server-issued worker actor.
	 *
	 * @since 0.1.0
	 * @param array $actor Current authorized worker actor from the root issuer.
	 * @param int   $limit Optional. Bounded1..10 due messages; default10 avoids a fifty-message lease backlog.
	 * @return array|\WP_Error Safe work/maintenance outcomes; no inbox-delivery guarantee.
	 */
	public function pcov_run( array $actor, int $limit = 10 ): array|\WP_Error {
		if ( 1 > $limit || 10 < $limit ) {
			return new \WP_Error( 'pcov_delivery_limit', __( 'Choose a supported delivery batch size.', 'portalcove' ), array( 'status' => 400 ) ); }
		$recovered = $this->pcov_notifications->pcov_recover_stale_deliveries( $actor );
		if ( is_wp_error( $recovered ) ) {
			return $recovered; }
		$worked = $this->pcov_notifications->pcov_work( $actor, $limit );
		// Maintenance continues when delivery is disabled or an external transport needs setup.
		$cleanup = $this->pcov_queue->pcov_cleanup( $actor, 100 );
		return array(
			'state'          => is_wp_error( $worked ) || is_wp_error( $cleanup ) ? 'partial' : 'processed',
			'stale_recovery' => 'complete',
			'delivery'       => is_wp_error( $worked ) ? array(
				'state' => 'unavailable',
				'code'  => 'pcov_delivery_work_unavailable',
			) : $worked,
			'retention'      => is_wp_error( $cleanup ) ? array(
				'state' => 'unavailable',
				'code'  => 'pcov_delivery_retention_unavailable',
			) : $cleanup,
		);
	}
}
