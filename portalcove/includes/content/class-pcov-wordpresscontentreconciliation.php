<?php
/**
 * Reads and atomically releases one explicitly reconciled interrupted content writer.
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
 * Reads and atomically releases one explicitly reconciled interrupted content writer.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressContentReconciliation {
	/**
	 * Native connection shared by release and audit.
	 *
	 * @since 0.1.0
	 * @var \wpdb
	 */
	private \wpdb $pcov_db;
	/**
	 * Protected operation journal on the same connection.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;

	/**
	 * Binds the actual connection shared by row locks and protected audit.
	 *
	 * @since 0.1.0
	 * @param \wpdb $database Current native database connection.
	 */
	public function __construct( \wpdb $database ) {
		$this->pcov_db         = $database;
		$this->pcov_operations = new Pcov_WordPressOperationRepository( $database );
	}

	/**
	 * Reads an interrupted writer without initializing revisions or changing records.
	 *
	 * @since 0.1.0
	 * @param int    $post_id Existing content identifier.
	 * @param string $original_id Exact uncertain original operation identifier.
	 * @param bool   $locked Optional. True only within this adapter's release transaction.
	 * @return array|\WP_Error Internal snapshot or refusal.
	 */
	public function pcov_inspect( int $post_id, string $original_id, bool $locked = false ): array|\WP_Error {
		if ( $post_id < 1 || $post_id > 9007199254740991 || 1 !== preg_match( '/\A[A-Za-z0-9_-]{16,64}\z/D', $original_id ) ) {
			return self::pcov_error( 'pcov_reconciliation_invalid', 400 );
		}
		$original = $this->pcov_db->get_row(
			$this->pcov_db->prepare(
				'SELECT operation_id,actor_key,operation,target_kind,target_id,intent_digest,state,resource_json,result_json,checkpoint_json,revision,updated_at FROM %i WHERE operation_id=%s' . ( $locked ? ' FOR UPDATE' : '' ),
				$this->pcov_db->prefix . 'pcov_operations',
				$original_id
			),
			ARRAY_A
		);
		if ( '' !== $this->pcov_db->last_error ) {
			return self::pcov_error( 'pcov_reconciliation_storage', 503 );
		}
		$resource = is_array( $original ) ? json_decode( $original['resource_json'] ?? 'null', true ) : null;
		$phase    = is_array( $original ) ? json_decode( $original['checkpoint_json'] ?? 'null', true ) : null;
		if (
			! is_array( $original ) || $original['operation_id'] !== $original_id || 'needs_reconciliation' !== $original['state'] ||
			! in_array( $original['operation'], array( 'pcov_content_create', 'pcov_content_edit', 'pcov_content_transition' ), true ) ||
			'post' !== $original['target_kind'] || ! is_string( $original['actor_key'] ) || '' === $original['actor_key'] || strlen( $original['actor_key'] ) > 191 ||
			! in_array( $original['result_json'], array( null, 'null' ), true ) ||
			1 !== preg_match( '/\A[a-f0-9]{64}\z/D', $original['intent_digest'] ) || ! self::pcov_positive( $original['revision'] ) ||
			! is_array( $resource ) || 3 !== count( $resource ) || array_diff( array_keys( $resource ), array( 'kind', 'id', 'revision' ) ) || 'post' !== ( $resource['kind'] ?? null ) || ( $resource['id'] ?? null ) !== $post_id ||
			! array_key_exists( 'revision', $resource ) || ( null !== $resource['revision'] && ( ! is_int( $resource['revision'] ) || $resource['revision'] < 1 ) ) ||
			! is_array( $phase ) || 1 !== count( $phase ) || 'needs_reconciliation' !== ( $phase['phase'] ?? null ) ||
			( 'pcov_content_create' === $original['operation'] ? ! in_array( $original['target_id'], array( null, '' ), true ) : (string) $post_id !== $original['target_id'] )
		) {
			return self::pcov_error( 'pcov_reconciliation_original', 409 );
		}
		$post         = $this->pcov_post( $post_id, $locked );
		$lock         = $this->pcov_option( 'pcov_content_write_' . $post_id, $locked );
		$revision_row = $this->pcov_option( 'pcov_revision_post_' . $post_id, $locked );
		if ( is_wp_error( $post ) || is_wp_error( $lock ) || is_wp_error( $revision_row ) ) {
			return self::pcov_error( 'pcov_reconciliation_storage', 503 );
		}
		if ( null === $post || null === $lock || null === $revision_row || $lock['option_value'] !== $original_id ) {
			return self::pcov_error( 'pcov_reconciliation_lock', 409 );
		}
		$revision_data = null === $revision_row ? array(
			'schema_version' => 1,
			'revision'       => 1,
		) : json_decode( $revision_row['option_value'], true );
		if ( ! is_array( $revision_data ) || 2 !== count( $revision_data ) || 1 !== ( $revision_data['schema_version'] ?? null ) || ! is_int( $revision_data['revision'] ?? null ) || $revision_data['revision'] < 1 || $revision_data['revision'] >= PHP_INT_MAX || ( null !== $resource['revision'] && $resource['revision'] > $revision_data['revision'] ) ) {
			return self::pcov_error( 'pcov_reconciliation_revision', 409 );
		}
		$form_meta     = $this->pcov_meta( $post_id, '_pcov_form_id', $locked );
		$creation_meta = $this->pcov_meta( $post_id, '_pcov_operation_id', $locked );
		if ( is_wp_error( $form_meta ) || is_wp_error( $creation_meta ) || 1 !== count( $form_meta ) || ! self::pcov_positive( $form_meta[0]['meta_value'] ) || ( 'pcov_content_create' === $original['operation'] && ( 1 !== count( $creation_meta ) || $original_id !== $creation_meta[0]['meta_value'] ) ) ) {
			return self::pcov_error( 'pcov_reconciliation_binding', 409 );
		}
		$form_id   = (int) $form_meta[0]['meta_value'];
		$form_post = $this->pcov_post( $form_id, $locked );
		$form_data = is_array( $form_post ) ? json_decode( $form_post['post_content'], true ) : null;
		if (
			! is_array( $form_post ) || 'pcov_form' !== $form_post['post_type'] || ! is_array( $form_data ) ||
			'form' !== ( $form_data['kind'] ?? null ) || 1 !== ( $form_data['schema_version'] ?? null ) ||
			! is_int( $form_data['revision'] ?? null ) || $form_data['revision'] < 1 ||
			'pcov_' . ( $form_data['state'] ?? '' ) !== $form_post['post_status'] ||
			'post' !== ( $form_data['payload']['target']['kind'] ?? null ) || ( $form_data['payload']['target']['type'] ?? null ) !== $post['post_type'] ||
			! is_array( $form_data['payload']['schema']['fields'] ?? null )
		) {
			return self::pcov_error( 'pcov_reconciliation_form', 409 );
		}
		$indexed = $this->pcov_db->get_row(
			$this->pcov_db->prepare( 'SELECT post_id,form_id FROM %i WHERE post_id=%d' . ( $locked ? ' FOR UPDATE' : '' ), $this->pcov_db->prefix . 'pcov_content_forms', $post_id ),
			ARRAY_A
		);
		if ( '' !== $this->pcov_db->last_error || ( null !== $indexed && (string) $form_id !== $indexed['form_id'] ) ) {
			return self::pcov_error( 'pcov_reconciliation_binding', 409 );
		}
		$meta = array(
			'_pcov_form_id'      => $form_meta,
			'_pcov_operation_id' => $creation_meta,
		);
		$keys = array( '_pcov_term_assignments', '_thumbnail_id', '_pcov_pending_featured' );
		foreach ( $form_data['payload']['schema']['fields'] as $field ) {
			if ( is_array( $field ) && 'post_meta' === ( $field['binding']['kind'] ?? null ) && is_string( $field['binding']['key'] ?? null ) && '' !== $field['binding']['key'] && ! is_protected_meta( $field['binding']['key'], 'post' ) && ! in_array( $field['type'] ?? '', array( 'password', 'captcha', 'math_captcha' ), true ) ) {
				$keys[] = $field['binding']['key'];
			}
		}
		$keys = array_values( array_unique( $keys ) );
		sort( $keys, SORT_STRING );
		foreach ( $keys as $key ) {
			$rows = $this->pcov_meta( $post_id, $key, $locked );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$meta[ $key ] = hash( 'sha256', (string) wp_json_encode( $rows ) );
		}
		$terms = $this->pcov_db->get_results(
			$this->pcov_db->prepare( 'SELECT term_taxonomy_id,term_order FROM %i WHERE object_id=%d ORDER BY term_taxonomy_id' . ( $locked ? ' FOR UPDATE' : '' ), $this->pcov_db->term_relationships, $post_id ),
			ARRAY_A
		);
		if ( '' !== $this->pcov_db->last_error || ! is_array( $terms ) ) {
			return self::pcov_error( 'pcov_reconciliation_storage', 503 );
		}
		$assets = $this->pcov_assets( $post_id, $locked );
		if ( is_wp_error( $assets ) ) {
			return $assets;
		}
		$facts = array(
			'original'     => $original,
			'post_digest'  => hash( 'sha256', (string) wp_json_encode( $post ) ),
			'form_digest'  => hash( 'sha256', (string) wp_json_encode( $form_post ) ),
			'lock'         => $lock,
			'revision_row' => $revision_row,
			'indexed'      => $indexed,
			'meta'         => $meta,
			'terms'        => $terms,
			'assets'       => $assets['facts'],
		);
		$json  = wp_json_encode( $facts );
		if ( false === $json ) {
			return self::pcov_error( 'pcov_reconciliation_storage', 503 );
		}
		return array(
			'original_id'        => $original_id,
			'original_revision'  => (int) $original['revision'],
			'original_actor'     => $original['actor_key'],
			'original_operation' => $original['operation'],
			'target'             => array(
				'kind'     => 'post',
				'id'       => $post_id,
				'type'     => $post['post_type'],
				'revision' => $revision_data['revision'],
			),
			'form_id'            => $form_id,
			'form_revision'      => $form_data['revision'],
			'digest'             => hash( 'sha256', $json ),
			'summary'            => array(
				'title'        => $post['post_title'],
				'content'      => $post['post_content'],
				'excerpt'      => $post['post_excerpt'],
				'status'       => $post['post_status'],
				'modified_gmt' => $post['post_modified_gmt'],
				'assets'       => $assets['summary'],
			),
		);
	}

	/**
	 * Audits keep-current and releases only its matching lock in one InnoDB transaction.
	 *
	 * @since 0.1.0
	 * @param array    $actor Freshly authorized owner actor.
	 * @param array    $inspection Validated session-bound inspection reference.
	 * @param callable $authorize Fresh owner and object authorization accepting the locked snapshot or null for a completed audit.
	 * @return array|\WP_Error Durable result or refusal.
	 */
	public function pcov_keep_current( array $actor, array $inspection, callable $authorize ): array|\WP_Error {
		$post_id     = $inspection['post_id'];
		$original_id = $inspection['original_id'];
		if ( (string) $this->pcov_db->get_var( 'SELECT @@session.in_transaction' ) !== '0' || '' !== $this->pcov_db->last_error ) {
			return self::pcov_error( 'pcov_reconciliation_transaction', 503 );
		}
		foreach ( array( $this->pcov_db->posts, $this->pcov_db->postmeta, $this->pcov_db->options, $this->pcov_db->term_relationships, $this->pcov_db->prefix . 'pcov_assets', $this->pcov_db->prefix . 'pcov_operations', $this->pcov_db->prefix . 'pcov_content_forms' ) as $table ) {
			$engine = $this->pcov_db->get_var( $this->pcov_db->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
			if ( '' !== $this->pcov_db->last_error || 'INNODB' !== strtoupper( (string) $engine ) ) {
				return self::pcov_error( 'pcov_reconciliation_transaction', 503 );
			}
		}
		if ( false === $this->pcov_db->query( 'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE' ) || false === $this->pcov_db->query( 'START TRANSACTION' ) ) {
			return self::pcov_error( 'pcov_reconciliation_transaction', 503 );
		}
		$committed = false;
		try {
			$target       = array(
				'kind'     => 'post',
				'id'       => $post_id,
				'type'     => $inspection['post_type'],
				'revision' => $inspection['post_revision'],
			);
			$resource_ref = array(
				'kind'     => 'post',
				'id'       => $post_id,
				'revision' => $inspection['post_revision'],
			);
			$receipt      = $this->pcov_operations->pcov_claim_operation(
				$actor,
				array(
					'operation_id' => $inspection['operation_id'],
					'operation'    => 'pcov_content_keep_current',
				),
				$target,
				array(
					'original_id'       => $original_id,
					'original_revision' => $inspection['original_revision'],
					'form_id'           => $inspection['form_id'],
					'form_revision'     => $inspection['form_revision'],
					'snapshot_digest'   => $inspection['digest'],
					'decision'          => 'keep_current',
				)
			);
			if ( is_wp_error( $receipt ) ) {
				return $receipt;
			}
			if ( 'completed' === $receipt['state'] ) {
				$permission = call_user_func( $authorize, null );
				if (
					is_wp_error( $permission ) || true !== $permission || ! is_array( $receipt['result'] ) ||
					( $receipt['operation_id'] ?? null ) !== $inspection['operation_id'] ||
					( $receipt['resource'] ?? null ) !== $resource_ref ||
					( $receipt['result']['resource'] ?? null ) !== $resource_ref ||
					( $receipt['result']['operation_id'] ?? null ) !== $inspection['operation_id'] ||
					'accepted' !== ( $receipt['result']['effect'] ?? null ) ||
					'writer_lock_released' !== ( $receipt['result']['state'] ?? null ) ||
					'keep_current' !== ( $receipt['result']['data']['decision'] ?? null ) ||
					'needs_reconciliation' !== ( $receipt['result']['data']['original_state'] ?? null ) ||
					( $receipt['result']['data']['original_operation_id'] ?? null ) !== $original_id ||
					( $receipt['result']['data']['snapshot_digest'] ?? null ) !== $inspection['digest']
				) {
					return self::pcov_error( 'pcov_reconciliation_forbidden', 403 );
				}
				if ( false === $this->pcov_db->query( 'COMMIT' ) ) {
					return self::pcov_error( 'pcov_reconciliation_uncertain', 409 );
				}
				$committed = true;
				return $receipt['result'];
			}
			$current = $this->pcov_inspect( $post_id, $original_id, true );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			if ( ! hash_equals( $inspection['digest'], $current['digest'] ) || $inspection['post_revision'] !== $current['target']['revision'] || $inspection['original_revision'] !== $current['original_revision'] || $inspection['form_id'] !== $current['form_id'] || $inspection['form_revision'] !== $current['form_revision'] || $inspection['post_type'] !== $current['target']['type'] ) {
				return self::pcov_error( 'pcov_reconciliation_changed', 409 );
			}
			$permission = call_user_func( $authorize, $current );
			if ( is_wp_error( $permission ) || true !== $permission ) {
				return is_wp_error( $permission ) ? $permission : self::pcov_error( 'pcov_reconciliation_forbidden', 403 );
			}
			$checkpoint = $this->pcov_operations->pcov_checkpoint_operation(
				$inspection['operation_id'],
				$receipt['revision'],
				array(
					'phase'    => 'persisting',
					'resource' => $resource_ref,
				)
			);
			if ( is_wp_error( $checkpoint ) ) {
				return $checkpoint;
			}
			$deleted = $this->pcov_db->query(
				$this->pcov_db->prepare( 'DELETE FROM %i WHERE option_name=%s AND BINARY option_value=BINARY %s', $this->pcov_db->options, 'pcov_content_write_' . $post_id, $original_id )
			);
			if ( 1 !== $deleted ) {
				return self::pcov_error( 'pcov_reconciliation_changed', 409 );
			}
			$result    = array(
				'operation_id' => $inspection['operation_id'],
				'effect'       => 'accepted',
				'resource'     => $resource_ref,
				'state'        => 'writer_lock_released',
				'data'         => array(
					'decision'              => 'keep_current',
					'original_operation_id' => $original_id,
					'original_state'        => 'needs_reconciliation',
					'snapshot_digest'       => $inspection['digest'],
				),
				'warnings'     => array(),
			);
			$completed = $this->pcov_operations->pcov_complete_operation( $inspection['operation_id'], $checkpoint['revision'], $result );
			if ( is_wp_error( $completed ) ) {
				return $completed;
			}
			if ( false === $this->pcov_db->query( 'COMMIT' ) ) {
				return self::pcov_error( 'pcov_reconciliation_uncertain', 409 );
			}
			$committed = true;
			wp_cache_delete( 'pcov_content_write_' . $post_id, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			return $result;
		} finally {
			if ( ! $committed ) {
				$this->pcov_db->query( 'ROLLBACK' );
			}
		}
	}

	/**
	 * Reads a native row for internal snapshot hashing and required identity.
	 *
	 * @since 0.1.0
	 * @param int  $id Native identifier.
	 * @param bool $locked Whether to acquire a transaction row lock.
	 * @return array|null|\WP_Error Raw internal row, absence or refusal.
	 */
	private function pcov_post( int $id, bool $locked ): array|null|\WP_Error {
		$row = $this->pcov_db->get_row( $this->pcov_db->prepare( 'SELECT * FROM %i WHERE ID=%d' . ( $locked ? ' FOR UPDATE' : '' ), $this->pcov_db->posts, $id ), ARRAY_A );
		return '' !== $this->pcov_db->last_error ? self::pcov_error( 'pcov_reconciliation_storage', 503 ) : $row;
	}

	/**
	 * Reads a finite writer or revision option without creating it.
	 *
	 * @since 0.1.0
	 * @param string $name Server-constructed exact option name.
	 * @param bool   $locked Whether to acquire a transaction row lock.
	 * @return array|null|\WP_Error Raw option, absence or refusal.
	 */
	private function pcov_option( string $name, bool $locked ): array|null|\WP_Error {
		$row = $this->pcov_db->get_row( $this->pcov_db->prepare( 'SELECT option_id,option_name,option_value FROM %i WHERE option_name=%s' . ( $locked ? ' FOR UPDATE' : '' ), $this->pcov_db->options, $name ), ARRAY_A );
		return '' !== $this->pcov_db->last_error ? self::pcov_error( 'pcov_reconciliation_storage', 503 ) : $row;
	}

	/**
	 * Reads only an actual saved allowlisted binding, retaining duplicate rows.
	 *
	 * @since 0.1.0
	 * @param int    $id Native content identifier.
	 * @param string $key Server-selected exact metadata key.
	 * @param bool   $locked Whether to acquire transaction row locks.
	 * @return array|\WP_Error Ordered binding rows or refusal.
	 */
	private function pcov_meta( int $id, string $key, bool $locked ): array|\WP_Error {
		$rows = $this->pcov_db->get_results( $this->pcov_db->prepare( 'SELECT meta_id,meta_key,meta_value FROM %i WHERE post_id=%d AND meta_key=%s ORDER BY meta_id' . ( $locked ? ' FOR UPDATE' : '' ), $this->pcov_db->postmeta, $id, $key ), ARRAY_A );
		return '' !== $this->pcov_db->last_error || ! is_array( $rows ) ? self::pcov_error( 'pcov_reconciliation_storage', 503 ) : $rows;
	}

	/**
	 * Snapshots bound asset and native promotion facts without reading private bytes.
	 *
	 * @since 0.1.0
	 * @param int  $post_id Existing bound content identifier.
	 * @param bool $locked Whether to acquire transaction row locks.
	 * @return array|\WP_Error Internal facts and finite owner-facing asset summary.
	 */
	private function pcov_assets( int $post_id, bool $locked ): array|\WP_Error {
		$rows = $this->pcov_db->get_results(
			$this->pcov_db->prepare(
				"SELECT id,owner_user_id,guest_scope_id,form_id,form_revision,field_id,purpose,target_kind,target_id,target_type,target_revision,visibility,state,filename,mime,expected_bytes,received_bytes,chunk_count,width,height,metadata_json,content_digest,promoted_attachment_id,operation_key,revision,expires_at,updated_at FROM %i WHERE target_kind='post' AND target_id=%s ORDER BY id" . ( $locked ? ' FOR UPDATE' : '' ),
				$this->pcov_db->prefix . 'pcov_assets',
				(string) $post_id
			),
			ARRAY_A
		);
		if ( '' !== $this->pcov_db->last_error || ! is_array( $rows ) ) {
			return self::pcov_error( 'pcov_reconciliation_storage', 503 );
		}
		$facts   = array();
		$summary = array();
		foreach ( $rows as $row ) {
			if ( ! self::pcov_positive( $row['id'] ?? null ) || ! self::pcov_positive( $row['revision'] ?? null ) || (string) $post_id !== $row['target_id'] ) {
				return self::pcov_error( 'pcov_reconciliation_storage', 503 );
			}
			$attachment = null;
			if ( null !== $row['promoted_attachment_id'] ) {
				if ( ! self::pcov_positive( $row['promoted_attachment_id'] ) ) {
					return self::pcov_error( 'pcov_reconciliation_storage', 503 );
				}
				$attachment = $this->pcov_post( (int) $row['promoted_attachment_id'], $locked );
				if ( is_wp_error( $attachment ) || ! is_array( $attachment ) || 'attachment' !== $attachment['post_type'] ) {
					return self::pcov_error( 'pcov_reconciliation_storage', 503 );
				}
			}
			$facts[]   = array(
				'record'            => $row,
				'attachment_digest' => null === $attachment ? null : hash( 'sha256', (string) wp_json_encode( $attachment ) ),
			);
			$summary[] = array(
				'id'                     => (int) $row['id'],
				'revision'               => (int) $row['revision'],
				'form_id'                => (int) $row['form_id'],
				'form_revision'          => (int) $row['form_revision'],
				'field_id'               => $row['field_id'],
				'filename'               => $row['filename'],
				'mime'                   => $row['mime'],
				'bytes'                  => (int) $row['received_bytes'],
				'visibility'             => $row['visibility'],
				'state'                  => $row['state'],
				'promoted_attachment_id' => null === $row['promoted_attachment_id'] ? null : (int) $row['promoted_attachment_id'],
			);
		}
		return array(
			'facts'   => $facts,
			'summary' => $summary,
		);
	}

	/**
	 * Validates a positive native database identifier or revision without overflow.
	 *
	 * @since 0.1.0
	 * @param mixed $value Raw database scalar.
	 * @return bool Whether the decimal representation is positive and JSON-safe.
	 */
	private static function pcov_positive( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $value ) && (int) $value <= 9007199254740991;
	}

	/**
	 * Returns a safe refusal without native SQL or private record contents.
	 *
	 * @since 0.1.0
	 * @param string $code Finite reconciliation failure code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe domain error.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The interrupted save could not be reconciled. Inspect it again and confirm current access and unchanged records.', 'portalcove' ),
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
				'retry_after'  => null,
			)
		);
	}
}
