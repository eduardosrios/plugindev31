<?php
/**
 * Intent-bound durable command receipts.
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
 * Claims commands atomically without replaying uncertain native effects.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressOperationRepository implements Pcov_OperationRepository {
	/**
	 * Current site's database connection.
	 *
	 * @since 0.1.0
	 * @var \wpdb
	 */
	private \wpdb $pcov_database;
	/**
	 * Exact owned table name.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	private string $pcov_table;
	/**
	 * Receives the verified current-site connection.
	 *
	 * @since 0.1.0
	 * @param \wpdb $pcov_database Current-site connection.
	 */
	public function __construct( \wpdb $pcov_database ) {
		$this->pcov_database = $pcov_database;
		$this->pcov_table    = $pcov_database->prefix . 'pcov_operations';
	}
	/**
	 * Claims a new intent or returns its matching completed receipt.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor.
	 * @param array $context Server-issued operation context.
	 * @param array $target Server-resolved target.
	 * @param array $nonsecret_intent Explicitly selected nonsecret intent facts.
	 * @return array|\WP_Error Receipt or safe conflict/storage error.
	 */
	public function pcov_claim_operation( array $actor, array $context, array $target, array $nonsecret_intent ): array|\WP_Error {
		$pcov_key       = $context['operation_id'] ?? null;
		$pcov_operation = $context['operation'] ?? null;
		$pcov_actor     = $actor['key'] ?? null;
		$pcov_kind      = $target['kind'] ?? null;
		$pcov_target_id = $target['id'] ?? null;
		if (
			! $this->pcov_valid_key( $pcov_key ) ||
			! is_string( $pcov_operation ) || 1 !== preg_match( '/^pcov_[a-z0-9_]{1,90}$/D', $pcov_operation ) ||
			! is_string( $pcov_actor ) || '' === $pcov_actor || strlen( $pcov_actor ) > 191 ||
			! is_string( $pcov_kind ) || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,47}$/D', $pcov_kind ) ||
			( null !== $pcov_target_id && ! is_int( $pcov_target_id ) && ! is_string( $pcov_target_id ) ) ||
			( is_int( $pcov_target_id ) && ( $pcov_target_id < 1 || $pcov_target_id > 9007199254740991 ) ) ||
			( is_string( $pcov_target_id ) && ( '' === $pcov_target_id || strlen( $pcov_target_id ) > 191 || ! mb_check_encoding( $pcov_target_id, 'UTF-8' ) ) )
		) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		$pcov_facts = $this->pcov_canonicalize( array( $pcov_actor, $pcov_operation, $target, $nonsecret_intent ) );
		if ( is_wp_error( $pcov_facts ) ) {
			return $pcov_facts;
		}
		$pcov_json = wp_json_encode( $pcov_facts );
		if ( false === $pcov_json || strlen( $pcov_json ) > 16384 ) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		$pcov_digest   = hash( 'sha256', $pcov_json );
		$pcov_token    = wp_generate_uuid4();
		$pcov_now      = gmdate( 'Y-m-d H:i:s' );
		$pcov_inserted = $this->pcov_database->query(
			$this->pcov_database->prepare(
				"INSERT INTO %i (operation_id,actor_key,operation,target_kind,target_id,intent_digest,state,revision,claim_token,claim_until,created_at,updated_at) VALUES (%s,%s,%s,%s,%s,%s,'claimed',1,%s,%s,%s,%s) ON DUPLICATE KEY UPDATE operation_id=operation_id",
				$this->pcov_table,
				$pcov_key,
				$pcov_actor,
				$pcov_operation,
				$pcov_kind,
				null === $pcov_target_id ? '' : (string) $pcov_target_id,
				$pcov_digest,
				$pcov_token,
				gmdate( 'Y-m-d H:i:s', time() + 900 ),
				$pcov_now,
				$pcov_now
			)
		);
		if ( false === $pcov_inserted ) {
			return $this->pcov_error( 'pcov_operation_storage', 503 );
		}
		$pcov_row = $this->pcov_find_row( $pcov_key );
		if ( is_wp_error( $pcov_row ) || null === $pcov_row ) {
			return $this->pcov_error( 'pcov_operation_storage', 503 );
		}
		if (
			$pcov_row['actor_key'] !== $pcov_actor ||
			$pcov_row['operation'] !== $pcov_operation ||
			! hash_equals( $pcov_row['intent_digest'], $pcov_digest )
		) {
			return $this->pcov_error( 'pcov_operation_conflict', 409 );
		}
		if ( 'completed' === $pcov_row['state'] || ( 'claimed' === $pcov_row['state'] && hash_equals( $pcov_row['claim_token'], $pcov_token ) ) ) {
			return $this->pcov_receipt( $pcov_row );
		}
		return $this->pcov_error( 'pcov_operation_uncertain', 409 );
	}
	/**
	 * Records a small nonsecret checkpoint using the current claim revision.
	 *
	 * @since 0.1.0
	 * @param string $operation_id Bound operation key.
	 * @param int    $expected_revision Positive current receipt revision.
	 * @param array  $checkpoint Resource/phase/state facts only.
	 * @return array|\WP_Error Updated receipt or conflict.
	 */
	public function pcov_checkpoint_operation( string $operation_id, int $expected_revision, array $checkpoint ): array|\WP_Error {
		if ( array_diff( array_keys( $checkpoint ), array( 'resource', 'phase', 'state' ) ) ) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		$pcov_state = $checkpoint['state'] ?? 'claimed';
		$pcov_phase = $checkpoint['phase'] ?? 'persisted';
		if (
			! in_array( $pcov_state, array( 'claimed', 'failed', 'needs_reconciliation' ), true ) ||
			! in_array( $pcov_phase, array( 'validated', 'persisting', 'persisted', 'finalizing', 'needs_reconciliation' ), true )
		) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		$pcov_ref = $checkpoint['resource'] ?? null;
		if ( null !== $pcov_ref && ! $this->pcov_valid_resource( $pcov_ref ) ) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		return $this->pcov_update( $operation_id, $expected_revision, $pcov_state, $pcov_ref, null, array( 'phase' => $pcov_phase ) );
	}
	/**
	 * Completes the claimed operation with its safe durable result.
	 *
	 * @since 0.1.0
	 * @param string $operation_id Bound operation key.
	 * @param int    $expected_revision Positive current receipt revision.
	 * @param array  $result Allowlisted public operation result.
	 * @return array|\WP_Error Completed receipt or conflict.
	 */
	public function pcov_complete_operation( string $operation_id, int $expected_revision, array $result ): array|\WP_Error {
		if (
			array_diff( array_keys( $result ), array( 'operation_id', 'effect', 'resource', 'state', 'data', 'warnings' ) ) ||
			( $result['operation_id'] ?? null ) !== $operation_id ||
			! in_array( $result['effect'] ?? null, array( 'created', 'updated', 'unchanged', 'accepted', 'pending', 'deleted' ), true ) ||
			! $this->pcov_valid_resource( $result['resource'] ?? null ) ||
			! is_string( $result['state'] ?? null ) ||
			! is_array( $result['data'] ?? null ) ||
			! is_array( $result['warnings'] ?? null )
		) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		$pcov_safe = $this->pcov_canonicalize( $result );
		if ( is_wp_error( $pcov_safe ) ) {
			return $pcov_safe;
		}
		return $this->pcov_update( $operation_id, $expected_revision, 'completed', $result['resource'], $result, null );
	}
	/**
	 * Reads an internal receipt without granting resource access.
	 *
	 * @since 0.1.0
	 * @param string $operation_id Bound operation key.
	 * @return array|null|\WP_Error Receipt, absent row, or safe error.
	 */
	public function pcov_read_operation( string $operation_id ): array|null|\WP_Error {
		if ( ! $this->pcov_valid_key( $operation_id ) ) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		$pcov_row = $this->pcov_find_row( $operation_id );
		if ( null === $pcov_row || is_wp_error( $pcov_row ) ) {
			return $pcov_row;
		}
		return $this->pcov_receipt( $pcov_row );
	}
	/**
	 * Applies one conditional journal transition.
	 *
	 * @since 0.1.0
	 * @param string     $operation_id Bound operation key.
	 * @param int        $expected_revision Current claim revision.
	 * @param string     $state Registered next journal state.
	 * @param array|null $resource_ref Safe resource reference or null.
	 * @param array|null $result Public result or null.
	 * @param array|null $checkpoint Small checkpoint or null.
	 * @return array|\WP_Error Current receipt or error.
	 */
	private function pcov_update( string $operation_id, int $expected_revision, string $state, ?array $resource_ref, ?array $result, ?array $checkpoint ): array|\WP_Error {
		if ( ! $this->pcov_valid_key( $operation_id ) || $expected_revision < 1 || $expected_revision >= 9007199254740991 ) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		$pcov_resource_json   = wp_json_encode( $resource_ref );
		$pcov_result_json     = wp_json_encode( $result );
		$pcov_checkpoint_json = wp_json_encode( $checkpoint );
		if ( false === $pcov_resource_json || false === $pcov_result_json || false === $pcov_checkpoint_json || strlen( $pcov_result_json ) > 65536 ) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		$pcov_updated = $this->pcov_database->query(
			$this->pcov_database->prepare(
				"UPDATE %i SET state=%s,resource_json=%s,result_json=%s,checkpoint_json=%s,revision=revision+1,updated_at=%s WHERE operation_id=%s AND revision=%d AND state='claimed'",
				$this->pcov_table,
				$state,
				$pcov_resource_json,
				$pcov_result_json,
				$pcov_checkpoint_json,
				gmdate( 'Y-m-d H:i:s' ),
				$operation_id,
				$expected_revision
			)
		);
		if ( false === $pcov_updated ) {
			return $this->pcov_error( 'pcov_operation_storage', 503 );
		}
		if ( 1 !== $pcov_updated ) {
			return $this->pcov_error( 'pcov_operation_conflict', 409 );
		}
		return $this->pcov_read_operation( $operation_id );
	}
	/**
	 * Reads the exact owned row through a prepared key lookup.
	 *
	 * @since 0.1.0
	 * @param string $operation_id Bound operation key.
	 * @return array|null|\WP_Error Persisted row, absence, or safe error.
	 */
	private function pcov_find_row( string $operation_id ): array|null|\WP_Error {
		$pcov_row = $this->pcov_database->get_row(
			$this->pcov_database->prepare( 'SELECT * FROM %i WHERE operation_id=%s', $this->pcov_table, $operation_id ),
			ARRAY_A
		);
		if ( '' !== $this->pcov_database->last_error ) {
			return $this->pcov_error( 'pcov_operation_storage', 503 );
		}
		return $pcov_row;
	}
	/**
	 * Decodes safe database facts into the shared internal receipt.
	 *
	 * @since 0.1.0
	 * @param array $row Persisted owned journal row.
	 * @return array|\WP_Error Receipt or corrupt-data error.
	 */
	private function pcov_receipt( array $row ): array|\WP_Error {
		try {
			$pcov_ref    = json_decode( $row['resource_json'] ?? 'null', true, 32, JSON_THROW_ON_ERROR );
			$pcov_result = json_decode( $row['result_json'] ?? 'null', true, 32, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $pcov_error ) {
			return $this->pcov_error( 'pcov_operation_storage', 503 );
		}
		if (
			! is_string( $row['revision'] ?? null ) || 1 !== preg_match( '/^[1-9][0-9]{0,15}$/D', $row['revision'] ) ||
			(int) $row['revision'] > 9007199254740991 ||
			( null !== $pcov_ref && ! $this->pcov_valid_resource( $pcov_ref ) ) ||
			( 'completed' === ( $row['state'] ?? null ) && ( ! is_array( $pcov_result ) || ( $pcov_result['operation_id'] ?? null ) !== $row['operation_id'] ) ) ||
			! in_array( $row['state'], array( 'claimed', 'completed', 'failed', 'needs_reconciliation' ), true )
		) {
			return $this->pcov_error( 'pcov_operation_storage', 503 );
		}
		return array(
			'operation_id' => $row['operation_id'],
			'state'        => $row['state'],
			'resource'     => $pcov_ref,
			'result'       => $pcov_result,
			'revision'     => (int) $row['revision'],
		);
	}
	/**
	 * Normalizes bounded explicitly nonsecret command facts.
	 *
	 * @since 0.1.0
	 * @param mixed $value Domain-selected nonsecret facts.
	 * @param int   $depth Optional. Current nesting depth. Default0.
	 * @return mixed Normalized facts or a safe WP_Error.
	 */
	private function pcov_canonicalize( mixed $value, int $depth = 0 ): mixed {
		if ( $depth > 12 || is_object( $value ) || is_resource( $value ) || is_float( $value ) ) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		if ( is_array( $value ) ) {
			if ( count( $value ) > 1000 ) {
				return $this->pcov_error( 'pcov_operation_invalid', 400 );
			}
			if ( ! array_is_list( $value ) ) {
				ksort( $value, SORT_STRING );
			}
			foreach ( $value as $pcov_key => $pcov_member ) {
				if ( is_string( $pcov_key ) && ( strlen( $pcov_key ) > 191 || ! mb_check_encoding( $pcov_key, 'UTF-8' ) ) ) {
					return $this->pcov_error( 'pcov_operation_invalid', 400 );
				}
				if ( is_string( $pcov_key ) && preg_match( '/(?:^|_)(?:password|user_pass|secret|token|raw_handle|api_key|authorization)(?:_|$)/i', $pcov_key ) ) {
					return $this->pcov_error( 'pcov_operation_private_input', 400 );
				}
				$pcov_member = $this->pcov_canonicalize( $pcov_member, $depth + 1 );
				if ( is_wp_error( $pcov_member ) ) {
					return $pcov_member;
				}
				$value[ $pcov_key ] = $pcov_member;
			}
		} elseif ( is_string( $value ) && ( strlen( $value ) > 65536 || ! mb_check_encoding( $value, 'UTF-8' ) ) ) {
			return $this->pcov_error( 'pcov_operation_invalid', 400 );
		}
		return $value;
	}
	/**
	 * Validates an opaque server-issued operation key.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate key.
	 * @return bool Whether the exact representation is valid.
	 */
	private function pcov_valid_key( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $value );
	}
	/**
	 * Checks the exact safe resource-reference shape.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate resource reference.
	 * @return bool Whether its keys and typed values are valid.
	 */
	private function pcov_valid_resource( mixed $value ): bool {
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'kind', 'id', 'revision' ) ) ||
			! is_string( $value['kind'] ?? null ) || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,47}$/D', $value['kind'] ) ||
			! array_key_exists( 'id', $value ) || ! array_key_exists( 'revision', $value )
		) {
			return false;
		}
		$pcov_id       = $value['id'];
		$pcov_revision = $value['revision'];
		return (
			( is_int( $pcov_id ) && $pcov_id > 0 && $pcov_id <= 9007199254740991 ) ||
			( is_string( $pcov_id ) && '' !== $pcov_id && strlen( $pcov_id ) <= 191 && mb_check_encoding( $pcov_id, 'UTF-8' ) )
		) && ( null === $pcov_revision || ( is_int( $pcov_revision ) && $pcov_revision > 0 && $pcov_revision <= 9007199254740991 ) );
	}
	/**
	 * Returns a safe failure without database or rejected-input details.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed internal failure code.
	 * @param int    $status Actual later HTTP status.
	 * @return \WP_Error Safe domain error.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The operation could not be completed. Refresh its current status before trying again.', 'portalcove' ),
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
