<?php
/**
 * ActorResolver boundary.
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
 * Defines the ActorResolver contract.
 *
 * @since 0.1.0
 */
interface Pcov_ActorResolver {

	/**
	 * Current user.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Actor.
	 */
	public function pcov_current_user(): array|\WP_Error;

	/**
	 * Public.
	 *
	 * @since 0.1.0
	 * @param string $purpose Purpose for this domain operation.
	 * @return array|\WP_Error Actor.
	 */
	public function pcov_public( string $purpose ): array|\WP_Error;

	/**
	 * Guest.
	 *
	 * @since 0.1.0
	 * @param string $raw_handle Ephemeral purpose-bound guest handle.
	 * @param int    $form_id Saved form identifier.
	 * @return array|\WP_Error Actor.
	 */
	public function pcov_guest( string $raw_handle, int $form_id ): array|\WP_Error;

	/**
	 * Provider.
	 *
	 * @since 0.1.0
	 * @param int $verified_event_ledger_id Verified event ledger id for this domain operation.
	 * @return array|\WP_Error Actor.
	 */
	public function pcov_provider( int $verified_event_ledger_id ): array|\WP_Error;

	/**
	 * Scheduled.
	 *
	 * @since 0.1.0
	 * @param string $owned_job_key Owned job key for this domain operation.
	 * @return array|\WP_Error Actor.
	 */
	public function pcov_scheduled( string $owned_job_key ): array|\WP_Error;
}
