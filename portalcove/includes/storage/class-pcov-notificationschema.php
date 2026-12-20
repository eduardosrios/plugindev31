<?php
/**
 * Private transactional notification outbox schema.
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
 * Defines only the selected bounded notification delivery journal.
 *
 * @since 0.1.0
 */
final class Pcov_NotificationSchema {
	/**
	 * Returns DDL for root-controlled installation; this method never changes the database.
	 *
	 * @since 0.1.0
	 * @param \wpdb $database Current-site connection.
	 * @return array<string,string> Exact owned table and CREATE statement.
	 */
	public static function pcov_definitions( \wpdb $database ): array {
		$table   = $database->prefix . 'pcov_notifications';
		$collate = $database->get_charset_collate();return array(
			$table => "CREATE TABLE {$table} (
 id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
 event_key varchar(191) NOT NULL,
 delivery_key char(64) NOT NULL,
 channel varchar(16) NOT NULL,
 recipient_ref longtext NOT NULL,
 payload_json longtext NOT NULL,
 state varchar(16) NOT NULL,
 attempt_count int(10) unsigned NOT NULL DEFAULT 0,
 attempts_json longtext NOT NULL,
 next_attempt_at datetime DEFAULT NULL,
 claim_key varchar(64) DEFAULT NULL,
 claim_until datetime DEFAULT NULL,
 revision bigint(20) unsigned NOT NULL,
 created_at datetime NOT NULL,
 updated_at datetime NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY delivery_key (delivery_key),
 KEY event_channel (event_key,channel),
 KEY due_delivery (state,next_attempt_at),
 KEY stale_claim (state,claim_until)
 ) ENGINE=InnoDB {$collate};",
		);
	}
}
