<?php
/**
 * Implemented owned storage schema.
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
 * Preserves existing journal records during schema reconciliation.
 *
 * @since 0.1.0
 */
final class Pcov_Schema {
	/**
	 * Installs the finite durable operation journal.
	 *
	 * @since 0.1.0
	 * @return bool|\WP_Error True when the required columns exist, or an error.
	 */
	public static function pcov_install(): bool|\WP_Error {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$pcov_table   = $wpdb->prefix . 'pcov_operations';
		$pcov_collate = $wpdb->get_charset_collate();
		$pcov_sql     = "CREATE TABLE {$pcov_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			operation_id varchar(64) NOT NULL,
			actor_key varchar(191) NOT NULL,
			operation varchar(96) NOT NULL,
			target_kind varchar(48) NOT NULL,
			target_id varchar(191) DEFAULT NULL,
			intent_digest char(64) NOT NULL,
			state varchar(32) NOT NULL,
			resource_json longtext DEFAULT NULL,
			result_json longtext DEFAULT NULL,
			checkpoint_json longtext DEFAULT NULL,
			revision bigint(20) unsigned NOT NULL,
			claim_token char(36) NOT NULL,
			claim_until datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY operation_id (operation_id),
			KEY actor_created (actor_key,created_at),
			KEY state_claim (state,claim_until)
		) ENGINE=InnoDB {$pcov_collate};";
		dbDelta( $pcov_sql );
		// Reinspect through WordPress's schema API without executing a second migration.
		$pcov_pending = dbDelta( $pcov_sql, false );
		if ( count( $pcov_pending ) > 0 || '' !== $wpdb->last_error ) {
			return new \WP_Error( 'pcov_schema_unavailable', __( 'PortalCove could not prepare its operation storage.', 'portalcove' ), array( 'status' => 503 ) );
		}
		$asset_schema = Pcov_AssetSchema::pcov_install();
		if ( is_wp_error( $asset_schema ) ) {
			return $asset_schema; }
		$index_table = $wpdb->prefix . 'pcov_content_forms';
		$index_sql   = "CREATE TABLE {$index_table} (
			post_id bigint(20) unsigned NOT NULL,
			form_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (post_id),
			KEY form_id (form_id)
		) ENGINE=InnoDB {$pcov_collate};";
		dbDelta( $index_sql );
		if ( '' !== $wpdb->last_error || array() !== dbDelta( $index_sql, false ) ) {
			return new \WP_Error( 'pcov_schema_unavailable', __( 'PortalCove could not prepare its content form index.', 'portalcove' ), array( 'status' => 503 ) );
		}
		add_option(
			'pcov_content_index_state',
			array(
				'schema_version' => 1,
				'cursor'         => 0,
				'ready'          => false,
			),
			'',
			false
		);
		foreach ( Pcov_NotificationSchema::pcov_definitions( $wpdb ) as $notification_sql ) {
			dbDelta( $notification_sql );
			if ( '' !== $wpdb->last_error || array() !== dbDelta( $notification_sql, false ) ) {
				return new \WP_Error( 'pcov_schema_unavailable', __( 'PortalCove could not prepare its notification storage.', 'portalcove' ), array( 'status' => 503 ) );
			}
		}
		update_option( 'pcov_schema_version', 3, false );
		return true;
	}
}
