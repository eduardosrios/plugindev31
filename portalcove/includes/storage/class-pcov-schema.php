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
	 * Returns exact implemented storage definitions for installation and scoped repair.
	 *
	 * @since 0.1.0
	 * @param \wpdb $wpdb Current-site connection.
	 * @return array<string,string> Exact owned table names and CREATE statements.
	 */
	public static function pcov_definitions( \wpdb $wpdb ): array {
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
		$index_table  = $wpdb->prefix . 'pcov_content_forms';
		$index_sql    = "CREATE TABLE {$index_table} (
			post_id bigint(20) unsigned NOT NULL,
			form_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (post_id),
			KEY form_id (form_id)
		) ENGINE=InnoDB {$pcov_collate};";
		return array(
			$pcov_table  => $pcov_sql,
			$index_table => $index_sql,
		) + Pcov_AssetSchema::pcov_definitions( $wpdb ) + Pcov_NotificationSchema::pcov_definitions( $wpdb );
	}

	/**
	 * Reconciles only explicit known table suffixes without deleting records.
	 *
	 * @since 0.1.0
	 * @param \wpdb $database Same verified connection used for inspection.
	 * @param array $suffixes Exact selected owned table suffixes.
	 * @return true|\WP_Error Verified schema or safe refusal.
	 */
	public static function pcov_repair( \wpdb $database, array $suffixes ): true|\WP_Error {
		$definitions = self::pcov_definitions( $database );
		if ( ! array_is_list( $suffixes ) || array() === $suffixes ) {
			return self::pcov_error();
		}
		$selected = array();
		foreach ( $suffixes as $suffix ) {
			if ( ! is_string( $suffix ) || ! isset( $definitions[ $database->prefix . $suffix ] ) || isset( $selected[ $suffix ] ) ) {
				return self::pcov_error();
			}
			$selected[ $suffix ] = $definitions[ $database->prefix . $suffix ];
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( $selected as $suffix => $sql ) {
			dbDelta( $sql );
			if ( '' !== $database->last_error || array() !== dbDelta( $sql, false ) ) {
				return self::pcov_error();
			}
			$engine = $database->get_var( $database->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $database->prefix . $suffix ) );
			if ( '' !== $database->last_error || 'INNODB' !== strtoupper( (string) $engine ) ) {
				return self::pcov_error();
			}
		}
		return true;
	}

	/**
	 * Installs implemented owned tables while preserving all existing data.
	 *
	 * @since 0.1.0
	 * @return bool|\WP_Error True after the complete finite schema is verified.
	 */
	public static function pcov_install(): bool|\WP_Error {
		global $wpdb;
		$suffixes = array();
		foreach ( array_keys( self::pcov_definitions( $wpdb ) ) as $table ) {
			$suffixes[] = substr( $table, strlen( $wpdb->prefix ) );
		}
		$result = self::pcov_repair( $wpdb, $suffixes );
		if ( is_wp_error( $result ) ) {
			return $result;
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
		update_option( 'pcov_schema_version', 3, false );
		return true;
	}

	/**
	 * Returns a safe storage failure without exposing database details.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Scoped storage failure.
	 */
	private static function pcov_error(): \WP_Error {
		return new \WP_Error( 'pcov_schema_unavailable', __( 'PortalCove could not prepare its selected storage.', 'portalcove' ), array( 'status' => 503 ) );
	}
}
