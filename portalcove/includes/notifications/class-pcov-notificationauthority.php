<?php
/**
 * Durable, narrowly scoped authority for transactional notification jobs.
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
 * Revalidates source receipts and current owners without impersonating a session.
 *
 * @since 0.1.0
 */
final class Pcov_NotificationAuthority {
	/**
	 * Current site connection.
	 *
	 * @var \wpdb
	 */
	private \wpdb $pcov_database;
	/**
	 * Current protected configuration.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Same request authority issuer, attached once after construction.
	 *
	 * @var Pcov_WordPressActorResolver|null
	 */
	private ?Pcov_WordPressActorResolver $pcov_actors = null;

	/**
	 * Constructs the fixed durable job reader before the shared actor resolver.
	 *
	 * @since 0.1.0
	 * @param \wpdb                     $database Current site connection.
	 * @param Pcov_DefinitionRepository $definitions Protected configuration.
	 */
	public function __construct( \wpdb $database, Pcov_DefinitionRepository $definitions ) {
		$this->pcov_database    = $database;
		$this->pcov_definitions = $definitions;
	}

	/**
	 * Attaches exactly the resolver which consumes this instance's job reader.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressActorResolver $actors Shared request issuer.
	 * @throws \LogicException When a different issuer is attached.
	 */
	public function pcov_set_actors( Pcov_WordPressActorResolver $actors ): void {
		if ( null !== $this->pcov_actors && $this->pcov_actors !== $actors ) {
			throw new \LogicException( 'The notification authority issuer cannot change.' );
		}
		$this->pcov_actors = $actors;
	}

	/**
	 * Issues exact dispatch authority only for an actual completed source receipt.
	 *
	 * Source modules must also reload their current subject, form and recipient
	 * facts before handing off. This method is never an HTTP entry point.
	 *
	 * @since 0.1.0
	 * @param array $reference Minimal internally accepted event reference.
	 * @return array|\WP_Error Resolver-issued scheduled actor or refusal.
	 */
	public function pcov_dispatch_actor( array $reference ): array|\WP_Error {
		$source = $this->pcov_source( $reference );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$owner = $this->pcov_current_owner();
		if ( is_wp_error( $owner ) ) {
			return $owner;
		}
		$key    = 'pcov_notice_job_' . substr( hash( 'sha256', $reference['key'] ), 0, 52 );
		$target = array(
			'kind'     => 'notification',
			'id'       => $reference['key'],
			'type'     => 'email',
			'revision' => null,
		);
		$record = array(
			'version'    => 1,
			'operation'  => 'pcov_notification_dispatch',
			'target'     => $target,
			'user_id'    => $owner,
			'source'     => $reference,
			'created_at' => time(),
			'expires_at' => time() + 30 * DAY_IN_SECONDS,
		);
		return $this->pcov_issue( $key, $record );
	}

	/**
	 * Issues only the fixed maintenance/work operation and null target.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Resolver-issued scheduled actor or refusal.
	 */
	public function pcov_worker_actor(): array|\WP_Error {
		$owner = $this->pcov_current_owner();
		if ( is_wp_error( $owner ) ) {
			return $owner;
		}
		return $this->pcov_issue(
			'pcov_notice_worker_job',
			array(
				'version'    => 1,
				'operation'  => 'pcov_notification_work',
				'target'     => array(
					'kind'     => 'notification',
					'id'       => null,
					'type'     => 'email',
					'revision' => null,
				),
				'user_id'    => $owner,
				'source'     => null,
				'created_at' => time(),
				'expires_at' => 0,
			)
		);
	}

	/**
	 * Reads an actual durable job and its unique native row identity.
	 *
	 * @since 0.1.0
	 * @param string $key Fixed owned job option name.
	 * @return array|\WP_Error Actual job facts or refusal.
	 */
	public function pcov_job( string $key ): array|\WP_Error {
		if ( 'pcov_notice_worker_job' !== $key && 1 !== preg_match( '/^pcov_notice_job_[a-f0-9]{52}$/D', $key ) ) {
			return self::pcov_error();
		}
		$row = $this->pcov_database->get_row(
			$this->pcov_database->prepare( 'SELECT option_id,option_value FROM %i WHERE option_name=%s', $this->pcov_database->options, $key ),
			ARRAY_A
		);
		if ( '' !== $this->pcov_database->last_error || ! is_array( $row ) || 1 !== preg_match( '/^[1-9][0-9]{0,15}$/D', $row['option_id'] ?? '' ) || (float) $row['option_id'] > 9007199254740991 ) {
			return self::pcov_error();
		}
		$record = json_decode( $row['option_value'], true, 24 );
		if ( ! is_array( $record ) || array_diff( array_keys( $record ), array( 'version', 'operation', 'target', 'user_id', 'source', 'created_at', 'expires_at' ) ) || 1 !== ( $record['version'] ?? null ) || ! is_int( $record['created_at'] ?? null ) || ! is_int( $record['expires_at'] ?? null ) || ( 'pcov_notice_worker_job' !== $key && $record['expires_at'] <= time() ) || $record['created_at'] > time() || ! $this->pcov_owner_active( $record['user_id'] ?? null ) ) {
			return self::pcov_error();
		}
		if ( 'pcov_notice_worker_job' === $key ) {
			$target = array(
				'kind'     => 'notification',
				'id'       => null,
				'type'     => 'email',
				'revision' => null,
			);
			if ( 0 !== $record['expires_at'] || 'pcov_notification_work' !== ( $record['operation'] ?? null ) || ( $record['target'] ?? null ) !== $target || null !== ( $record['source'] ?? null ) ) {
				return self::pcov_error();
			}
		} else {
			$reference = $record['source'] ?? null;
			if ( ! is_array( $reference ) || is_wp_error( $this->pcov_source( $reference ) ) || 'pcov_notice_job_' . substr( hash( 'sha256', $reference['key'] ), 0, 52 ) !== $key || 'pcov_notification_dispatch' !== ( $record['operation'] ?? null ) || array(
				'kind'     => 'notification',
				'id'       => $reference['key'],
				'type'     => 'email',
				'revision' => null,
			) !== ( $record['target'] ?? null ) ) {
				return self::pcov_error();
			}
		}
		return array(
			'id'        => (int) $row['option_id'],
			'operation' => $record['operation'],
			'target'    => $record['target'],
			'user_id'   => $record['user_id'],
			'revoked'   => false,
		);
	}

	/**
	 * Builds metadata for fixed notification operations after actor revalidation.
	 *
	 * @since 0.1.0
	 * @param array  $actor Same-resolver current actor.
	 * @param string $operation Fixed notification operation.
	 * @param array  $target Actual notification target.
	 * @param array  $facts Server-selected nonsecret context facts.
	 * @return array|\WP_Error Internal operation context or refusal.
	 */
	public function pcov_context( array $actor, string $operation, array $target, array $facts = array() ): array|\WP_Error {
		if ( null === $this->pcov_actors || is_wp_error( $this->pcov_actors->pcov_revalidate( $actor ) ) || array_diff( array_keys( $facts ), array( 'operation_id', 'event', 'source_context', 'delivery_management_action', 'expected_revision' ) ) ) {
			return self::pcov_error();
		}
		$notification  = in_array( $operation, array( 'pcov_notification_dispatch', 'pcov_notification_list', 'pcov_notification_retry', 'pcov_notification_cancel', 'pcov_notification_work' ), true ) && 'notification' === ( $target['kind'] ?? null ) && 'email' === ( $target['type'] ?? null );
		$configuration = 'user' === $actor['kind'] && $this->pcov_owner_active( $actor['user_id'] ) && 'definition' === ( $target['kind'] ?? null ) && (
			( in_array( $operation, array( 'pcov_settings_read', 'pcov_settings_save' ), true ) && 'notifications' === ( $target['type'] ?? null ) ) ||
			( 'pcov_definition_read' === $operation && in_array( $target['type'] ?? null, array( 'notification_template', 'form' ), true ) ) ||
			( 'pcov_definition_save' === $operation && 'notification_template' === ( $target['type'] ?? null ) )
		);
		if ( ! $notification && ! $configuration ) {
			return self::pcov_error();
		}
		if ( isset( $facts['delivery_management_action'] ) && ! in_array( $facts['delivery_management_action'], array( 'retry', 'cancel', 'delete', 'clear', 'retention' ), true ) ) {
			return self::pcov_error();
		}
		if ( array_key_exists( 'expected_revision', $facts ) && ( $target['revision'] ?? null ) !== $facts['expected_revision'] ) {
			return self::pcov_error();
		}
		$operation_id = $facts['operation_id'] ?? wp_generate_uuid4();
		if ( ! is_string( $operation_id ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $operation_id ) ) {
			return self::pcov_error();
		}
		$context = array(
			'operation_id'      => $operation_id,
			'operation'         => $operation,
			'target'            => $target,
			'expected_revision' => $target['revision'] ?? null,
		);
		foreach ( array( 'event', 'source_context', 'delivery_management_action' ) as $name ) {
			if ( isset( $facts[ $name ] ) ) {
				$context[ $name ] = $facts[ $name ];
			}
		}
		return $context;
	}

	/**
	 * Creates one immutable job grant or reuses the identical existing source.
	 *
	 * @since 0.1.0
	 * @param string $key Exact owned native option.
	 * @param array  $record Finite nonsecret durable job.
	 * @return array|\WP_Error Same-resolver actor or refusal.
	 */
	private function pcov_issue( string $key, array $record ): array|\WP_Error {
		if ( null === $this->pcov_actors ) {
			return self::pcov_error();
		}
		$encoded = wp_json_encode( $record );
		if ( false === $encoded || strlen( $encoded ) > 8192 ) {
			return self::pcov_error();
		}
		$existing = get_option( $key, null );
		if ( null === $existing && ! add_option( $key, $encoded, '', false ) ) {
			$existing = get_option( $key, null );
		}
		if ( null !== $existing ) {
			$saved = is_string( $existing ) ? json_decode( $existing, true, 24 ) : null;
			if ( ! is_array( $saved ) || ( $saved['operation'] ?? null ) !== $record['operation'] || ( $saved['target'] ?? null ) !== $record['target'] || ( null === $record['source'] ? null !== ( $saved['source'] ?? null ) : ( ! is_array( $saved['source'] ?? null ) || ! $this->pcov_same_reference( $saved['source'], $record['source'] ) ) ) || ( $saved['user_id'] ?? null ) !== $record['user_id'] ) {
				return self::pcov_error();
			}
		}
		return $this->pcov_actors->pcov_scheduled( $key );
	}

	/**
	 * Revalidates only a finite completed source identity, never posted authority.
	 *
	 * @since 0.1.0
	 * @param array $reference Minimal accepted event reference.
	 * @return true|\WP_Error Verified immutable receipt identity or refusal.
	 */
	private function pcov_source( array $reference ): true|\WP_Error {
		$keys = array( 'key', 'name', 'operation_id', 'actor_key', 'target', 'occurred_at', 'form_id', 'form_revision' );
		if ( array_diff( array_keys( $reference ), $keys ) || array_diff( $keys, array_keys( $reference ) ) || ! is_string( $reference['key'] ) || 1 !== preg_match( '/^[A-Za-z0-9_.:-]{1,191}$/D', $reference['key'] ) || ! is_string( $reference['name'] ) || ! isset( Pcov_NotificationTemplates::pcov_events()[ $reference['name'] ] ) || ! is_string( $reference['operation_id'] ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $reference['operation_id'] ) || ! is_string( $reference['actor_key'] ) || ! is_array( $reference['target'] ) || ! is_string( $reference['occurred_at'] ) ) {
			return self::pcov_error();
		}
		$row = $this->pcov_database->get_row(
			$this->pcov_database->prepare( 'SELECT actor_key,operation,state,resource_json,result_json,updated_at FROM %i WHERE operation_id=%s', $this->pcov_database->prefix . 'pcov_operations', $reference['operation_id'] ),
			ARRAY_A
		);
		if ( '' !== $this->pcov_database->last_error || ! is_array( $row ) || 'completed' !== $row['state'] || $row['actor_key'] !== $reference['actor_key'] ) {
			return self::pcov_error();
		}
		$resource = json_decode( $row['resource_json'], true, 24 );
		$result   = json_decode( $row['result_json'], true, 24 );
		if ( ! is_array( $resource ) || ! $this->pcov_same_array( $resource, $reference['target'] ) || ! is_array( $result ) || ( $result['operation_id'] ?? null ) !== $reference['operation_id'] || ! is_array( $result['resource'] ?? null ) || ! $this->pcov_same_array( $result['resource'], $resource ) ) {
			return self::pcov_error();
		}
		$persisted_event = $result['data']['event'] ?? null;
		if ( is_array( $persisted_event ) ) {
			if ( ! $this->pcov_same_reference( $persisted_event, $reference ) ) {
				return self::pcov_error();
			}
		} elseif ( strtotime( $reference['occurred_at'] ) !== strtotime( $row['updated_at'] . ' UTC' ) ) {
			return self::pcov_error();
		}
		$families = array(
			'content' => array( 'pcov_content_create', 'pcov_content_edit', 'pcov_content_transition', 'pcov_content_trash', 'pcov_content_expire' ),
			'account' => array( 'pcov_account_register', 'pcov_account_approve', 'pcov_account_deny', 'pcov_account_verify', 'pcov_auth_request_reset', 'pcov_auth_reset_password', 'pcov_profile_change_password', 'pcov_user_create' ),
			'guest'   => array( 'pcov_guest_save_draft' ),
		);
		$family   = strstr( $reference['name'], '.', true );
		if ( ! is_string( $family ) || ! in_array( $row['operation'], $families[ $family ] ?? array(), true ) ) {
			return self::pcov_error();
		}
		if ( 'content' === $family ) {
			$states = array(
				'content.submitted' => 'pending',
				'content.published' => 'publish',
				'content.approved'  => 'publish',
				'content.trashed'   => 'trash',
				'content.scheduled' => 'future',
			);
			if ( 'post' !== ( $resource['kind'] ?? null ) || ( isset( $states[ $reference['name'] ] ) && ( $result['state'] ?? null ) !== $states[ $reference['name'] ] ) || ( 'content.created' === $reference['name'] && 'created' !== ( $result['effect'] ?? null ) ) || ( 'content.updated' === $reference['name'] && 'updated' !== ( $result['effect'] ?? null ) ) || ( $result['data']['form_id'] ?? null ) !== $reference['form_id'] ) {
				return self::pcov_error();
			}
		}
		return true;
	}

	/**
	 * Compares typed finite resource maps independently of JSON member order.
	 *
	 * @since 0.1.0
	 * @param array $left Stored resource map.
	 * @param array $right Expected resource map.
	 * @return bool Whether keys, types and values are identical.
	 */
	private function pcov_same_array( array $left, array $right ): bool {
		ksort( $left, SORT_STRING );
		ksort( $right, SORT_STRING );
		return $left === $right;
	}

	/**
	 * Compares immutable event references while preserving every scalar type.
	 *
	 * @since 0.1.0
	 * @param array $left Stored reference.
	 * @param array $right Expected reference.
	 * @return bool Whether exact finite identities match.
	 */
	private function pcov_same_reference( array $left, array $right ): bool {
		if ( ! is_array( $left['target'] ?? null ) || ! is_array( $right['target'] ?? null ) || ! $this->pcov_same_array( $left['target'], $right['target'] ) ) {
			return false;
		}
		unset( $left['target'], $right['target'] );
		return $this->pcov_same_array( $left, $right );
	}

	/**
	 * Selects a current configured owner without synthesizing a signed-in actor.
	 *
	 * @since 0.1.0
	 * @return int|\WP_Error Actual owner native user ID or refusal.
	 */
	private function pcov_current_owner(): int|\WP_Error {
		$access = $this->pcov_definitions->pcov_get_settings( 'access' );
		if ( is_wp_error( $access ) ) {
			return $access;
		}
		foreach ( $access['values']['owner_user_ids'] ?? array() as $user_id ) {
			if ( $this->pcov_owner_active( $user_id ) ) {
				return $user_id;
			}
		}
		return self::pcov_error();
	}

	/**
	 * Requires the retained grant's owner to remain configured and capable.
	 *
	 * @since 0.1.0
	 * @param mixed $user_id Stored native owner identity.
	 * @return bool Whether the current grant remains authorized.
	 */
	private function pcov_owner_active( mixed $user_id ): bool {
		if ( ! is_int( $user_id ) || $user_id < 1 || ! get_userdata( $user_id ) || ! user_can( $user_id, 'manage_options' ) || ! user_can( $user_id, 'pcov_manage' ) ) {
			return false;
		}
		$access = $this->pcov_definitions->pcov_get_settings( 'access' );
		return ! is_wp_error( $access ) && in_array( $user_id, $access['values']['owner_user_ids'] ?? array(), true );
	}

	/**
	 * Returns a finite refusal without source, mailbox or job metadata.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Current authority refusal.
	 */
	private static function pcov_error(): \WP_Error {
		return new \WP_Error( 'pcov_notification_authority_unavailable', __( 'This notice is waiting for its verified source and current owner authority.', 'portalcove' ), array( 'status' => 403 ) );
	}
}
