<?php
/**
 * Data-preserving plugin lifecycle.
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
 * Initializes only missing owned configuration and clears owned schedules.
 *
 * @since 0.1.0
 */
final class Pcov_Lifecycle {

	/**
	 * Initializes missing configuration without resetting existing values.
	 *
	 * @since 0.1.0
	 */
	public static function pcov_activate(): void {
		$pcov_schema = Pcov_Schema::pcov_install();
		if ( is_wp_error( $pcov_schema ) ) {
			wp_die( esc_html( $pcov_schema->get_error_message() ) );
		}

		add_option( 'pcov_version', PCOV_VERSION, '', false );
		add_option( 'pcov_remove_data_on_uninstall', false, '', false );

		$pcov_administrator = get_role( 'administrator' );
		if ( null !== $pcov_administrator ) {
			$pcov_administrator->add_cap( 'pcov_manage' );
		}
	}

	/**
	 * Records the first current configuration owner only for an absent access group.
	 *
	 * @since 0.1.0
	 * @return bool|\WP_Error True after initialization, false when unnecessary, or storage error.
	 */
	public static function pcov_initialize_owner(): bool|\WP_Error {
		$pcov_user_id = get_current_user_id();
		if ( $pcov_user_id < 1 || ! current_user_can( 'manage_options' ) || ! current_user_can( 'pcov_manage' ) ) {
			return false;
		}
		$pcov_repository = new Pcov_WordPressDefinitionRepository();
		$pcov_current    = $pcov_repository->pcov_get_settings( 'access' );
		if ( is_wp_error( $pcov_current ) ) {
			return $pcov_current;
		}
		if ( 0 !== $pcov_current['revision'] ) {
			return false;
		}
		$pcov_created = $pcov_repository->pcov_cas_settings(
			'access',
			array( 'values' => array( 'owner_user_ids' => array( $pcov_user_id ) ) ),
			0
		);
		if ( is_wp_error( $pcov_created ) && 'pcov_revision_conflict' === $pcov_created->get_error_code() ) {
			$pcov_current = $pcov_repository->pcov_get_settings( 'access' );
			return is_wp_error( $pcov_current ) ? $pcov_current : false;
		}
		return is_wp_error( $pcov_created ) ? $pcov_created : true;
	}

	/**
	 * Reconciles owned schema and one bounded content-index batch.
	 *
	 * @since 0.1.0
	 * @return bool|\WP_Error True when ready or a truthful storage refusal.
	 */
	public static function pcov_reconcile_storage(): bool|\WP_Error {
		global $wpdb;
		$state = get_option( 'pcov_content_index_state' );
		if ( in_array( get_option( 'pcov_schema_version' ), array( 3, '3' ), true ) && is_array( $state ) && true === ( $state['ready'] ?? false ) ) {
			return true; }
		if ( ! class_exists( '\WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		// Native expiring upgrade locks serialize this bounded migration and recover abandoned work.
		$lock = 'pcov_schema_' . substr( hash( 'sha256', $wpdb->prefix ), 0, 40 );
		if ( ! \WP_Upgrader::create_lock( $lock, HOUR_IN_SECONDS ) ) {
			return new \WP_Error( 'pcov_schema_busy', __( 'PortalCove storage is being prepared.', 'portalcove' ), array( 'status' => 409 ) ); }
		try {
			if ( ! in_array( get_option( 'pcov_schema_version' ), array( 3, '3' ), true ) ) {
				$installed = Pcov_Schema::pcov_install();
				if ( is_wp_error( $installed ) ) {
					return $installed; }
			}
			$state = get_option( 'pcov_content_index_state' );
			if ( ! is_array( $state ) || 1 !== ( $state['schema_version'] ?? null ) || ! is_int( $state['cursor'] ?? null ) || $state['cursor'] < 0 ) {
				return new \WP_Error( 'pcov_index_state', __( 'The content form index needs repair.', 'portalcove' ), array( 'status' => 503 ) ); }
			if ( true !== ( $state['ready'] ?? false ) ) {
				$batch = ( new Pcov_ContentIndex( $wpdb ) )->pcov_backfill( $state['cursor'], 100 );
				if ( is_wp_error( $batch ) ) {
					return $batch; }
				$state = array(
					'schema_version' => 1,
					'cursor'         => $batch['cursor'],
					'ready'          => $batch['complete'],
				);
				update_option( 'pcov_content_index_state', $state, false );
				if ( get_option( 'pcov_content_index_state' ) !== $state ) {
					return new \WP_Error( 'pcov_index_storage', __( 'The content form index progress could not be saved.', 'portalcove' ), array( 'status' => 503 ) ); }
			}
			if ( ! $state['ready'] && ! wp_next_scheduled( 'pcov_continue_content_index' ) ) {
				wp_schedule_single_event( time() + 5, 'pcov_continue_content_index' ); }
			return true;
		} finally {
			\WP_Upgrader::release_lock( $lock ); }
	}

	/**
	 * Maintains one finite hourly notification delivery and retention callback.
	 *
	 * @since 0.1.0
	 * @return true|\WP_Error True when scheduled or the actual native scheduling failure.
	 */
	public static function pcov_schedule_notifications(): true|\WP_Error {
		if ( false !== wp_next_scheduled( 'pcov_notification_tick' ) ) {
			return true;
		}
		$result = wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', 'pcov_notification_tick', array(), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return true === $result ? true : new \WP_Error( 'pcov_notification_schedule_unavailable', __( 'Scheduled email delivery needs attention. Review Delivery settings.', 'portalcove' ), array( 'status' => 503 ) );
	}

	/**
	 * Stops only plugin-owned scheduled work while retaining data.
	 *
	 * @since 0.1.0
	 */
	public static function pcov_deactivate(): void {
		foreach ( self::pcov_scheduled_hooks() as $pcov_hook ) {
			wp_clear_scheduled_hook( $pcov_hook );
		}
	}

	/**
	 * Lists the finite owned scheduling hooks.
	 *
	 * @since 0.1.0
	 * @return string[] Plugin-owned hook names.
	 */
	public static function pcov_scheduled_hooks(): array {
		return array(
			'pcov_process_notifications',
			'pcov_notification_tick',
			'pcov_expire_guest_scopes',
			'pcov_cleanup_staged_assets',
			'pcov_continue_content_index',
			'pcov_apply_scheduled_transition',
		);
	}
}
