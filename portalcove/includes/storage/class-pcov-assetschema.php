<?php
/**
 * Defines and verifies only the selected private asset/chunk storage.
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
 * Defines and verifies only the selected private asset/chunk storage.
 *
 * @since 0.1.0
 */
final class Pcov_AssetSchema {

	/**
	 * Returns only the selected private asset and bounded chunk DDL.
	 *
	 * @since 0.1.0
	 * @param \wpdb $database Current-site WordPress connection.
	 * @return array Exact owned table names and CREATE statements.
	 */
	public static function pcov_definitions( \wpdb $database ): array {
		$assets  = $database->prefix . 'pcov_assets';
		$chunks  = $database->prefix . 'pcov_asset_chunks';
		$collate = $database->get_charset_collate();
		return array(
			$assets => "CREATE TABLE {$assets} (
		 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		 owner_key varchar(191) NOT NULL,
		 owner_user_id bigint(20) unsigned DEFAULT NULL,
		 guest_scope_id bigint(20) unsigned DEFAULT NULL,
		 form_id bigint(20) unsigned NOT NULL,
		 form_revision bigint(20) unsigned NOT NULL,
		 field_id varchar(64) NOT NULL,
		 purpose varchar(24) NOT NULL,
		 target_kind varchar(48) DEFAULT NULL,
		 target_id varchar(191) DEFAULT NULL,
		 target_type varchar(64) DEFAULT NULL,
		 target_revision bigint(20) unsigned DEFAULT NULL,
		 visibility varchar(16) NOT NULL,
		 state varchar(24) NOT NULL,
		 filename varchar(255) NOT NULL,
		 mime varchar(127) NOT NULL,
		 expected_bytes bigint(20) unsigned NOT NULL,
		 received_bytes bigint(20) unsigned NOT NULL,
		 chunk_count int(10) unsigned NOT NULL,
		 width int(10) unsigned DEFAULT NULL,
		 height int(10) unsigned DEFAULT NULL,
		 metadata_json longtext DEFAULT NULL,
		 content_digest char(64) DEFAULT NULL,
		 promoted_attachment_id bigint(20) unsigned DEFAULT NULL,
		 operation_key varchar(64) NOT NULL,
		 revision bigint(20) unsigned NOT NULL,
		 expires_at datetime DEFAULT NULL,
		 created_at datetime NOT NULL,
		 updated_at datetime NOT NULL,
		 PRIMARY KEY  (id),
		 UNIQUE KEY operation_key (operation_key),
		 KEY owner_state (owner_key,state),
		 KEY owner_form_field (owner_key,form_id,field_id,state),
		 KEY target_record (target_kind,target_id),
		 KEY guest_state (guest_scope_id,state),
		 KEY state_expiry (state,expires_at)
		) ENGINE=InnoDB {$collate};",
			$chunks => "CREATE TABLE {$chunks} (
		 asset_id bigint(20) unsigned NOT NULL,
		 chunk_index int(10) unsigned NOT NULL,
		 byte_count int(10) unsigned NOT NULL,
		 content_digest char(64) NOT NULL,
		 bytes mediumblob NOT NULL,
		 PRIMARY KEY  (asset_id,chunk_index)
		) ENGINE=InnoDB {$collate};",
		);
	}

	/**
	 * Reconciles only the two owned private asset tables without dropping data.
	 *
	 * @since 0.1.0
	 * @return bool|\WP_Error True after schema/engine verification or a safe failure.
	 */
	public static function pcov_install(): bool|\WP_Error {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( self::pcov_definitions( $wpdb ) as $table => $sql ) {
			dbDelta( $sql );
			if ( '' !== $wpdb->last_error || array() !== dbDelta( $sql, false ) ) {
				return self::pcov_error(); }
			$verified = self::pcov_verify_engine( $wpdb, $table );
			if ( ! $verified ) {
				return self::pcov_error(); }
		}
		return true;
	}

	/**
	 * Returns a safe missing/unsupported private storage error.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Storage setup failure.
	 */
	private static function pcov_error(): \WP_Error {
		return new \WP_Error(
			'pcov_asset_schema_unavailable',
			__( 'Private file storage could not be prepared.', 'portalcove' ),
			array(
				'status'       => 503,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
				'retry_after'  => null,
			)
		);
	}
	/**
	 * Inspects the exact current-site table engine using an injected read-only schema adapter.
	 *
	 * @since 0.1.0
	 * @param \wpdb  $database Current connection already used by dbDelta.
	 * @param string $table Exact owned table name from the finite definitions.
	 * @return bool Whether the actual current table uses transactional storage.
	 */
	private static function pcov_verify_engine( \wpdb $database, string $table ): bool {
		$engine = $database->get_var( $database->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
		return '' === $database->last_error && 'InnoDB' === $engine;
	}
}
