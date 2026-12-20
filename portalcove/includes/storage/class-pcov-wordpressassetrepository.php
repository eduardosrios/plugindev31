<?php
/**
 * Stores private bytes only in bounded current-site database chunks.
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
 * Stores private bytes only in bounded current-site database chunks.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressAssetRepository implements Pcov_AssetRepository {
	/**
	 * Current-site database connection.
	 *
	 * @var \wpdb
	 */
	private \wpdb $pcov_database;

	/**
	 * Finite asset metadata table.
	 *
	 * @var string
	 */
	private string $pcov_assets;

	/**
	 * Finite private chunk table.
	 *
	 * @var string
	 */
	private string $pcov_chunks;

	/**
	 * Receives the current-site connection without installing or changing storage.
	 *
	 * @since 0.1.0
	 * @param \wpdb $database WordPress database connection.
	 */
	public function __construct( \wpdb $database ) {
		$this->pcov_database = $database;
		$this->pcov_assets   = $database->prefix . 'pcov_assets';
		$this->pcov_chunks   = $database->prefix . 'pcov_asset_chunks';
	}

	/**
	 * Reads one internal descriptor without authorizing access or exposing file bytes.
	 *
	 * @since 0.1.0
	 * @param int $asset_id Positive private asset ID.
	 * @return array|null|\WP_Error Internal descriptor, missing record or storage error.
	 */
	public function pcov_read_asset( int $asset_id ): array|null|\WP_Error {
		$row = $this->pcov_row( $asset_id );
		return null === $row || is_wp_error( $row ) ? $row : $this->pcov_descriptor( $row );
	}

	/**
	 * Creates private staging bound to the exact owner, form, field and begin operation.
	 *
	 * @since 0.1.0
	 * @param array $metadata Server-validated upload metadata and finite limits.
	 * @return array|\WP_Error New/current matching staging descriptor or failure.
	 */
	public function pcov_insert_asset( array $metadata ): array|\WP_Error {
		$required = array( 'owner_key', 'owner_user_id', 'guest_scope_id', 'form_id', 'form_revision', 'field_id', 'purpose', 'target', 'filename', 'expected_bytes', 'mime', 'metadata', 'operation_key', 'expires_at' );
		if ( array_diff( $required, array_keys( $metadata ) ) || array_diff( array_keys( $metadata ), $required ) || ! is_string( $metadata['owner_key'] ) || '' === $metadata['owner_key'] || strlen( $metadata['owner_key'] ) > 191 || ! is_int( $metadata['form_id'] ) || $metadata['form_id'] < 1 || ! is_int( $metadata['form_revision'] ) || $metadata['form_revision'] < 1 || ! is_string( $metadata['field_id'] ) || 1 !== preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $metadata['field_id'] ) || ! in_array( $metadata['purpose'], array( 'upload', 'signature' ), true ) || ! is_array( $metadata['target'] ) || ! $this->pcov_target_valid( $metadata['target'], true ) || ! is_string( $metadata['filename'] ) || '' === $metadata['filename'] || strlen( $metadata['filename'] ) > 255 || sanitize_file_name( $metadata['filename'] ) !== $metadata['filename'] || ! is_int( $metadata['expected_bytes'] ) || $metadata['expected_bytes'] < 1 || $metadata['expected_bytes'] > 67108864 || ! is_string( $metadata['mime'] ) || strlen( $metadata['mime'] ) > 127 || ! is_array( $metadata['metadata'] ) || ! is_string( $metadata['operation_key'] ) || 1 !== preg_match( '/\A[A-Za-z0-9_-]{16,64}\z/D', $metadata['operation_key'] ) ) {
			return $this->pcov_error( 'pcov_asset_metadata', 400 ); }
		foreach ( array( 'owner_user_id', 'guest_scope_id' ) as $key ) {
			if ( null !== $metadata[ $key ] && ( ! is_int( $metadata[ $key ] ) || $metadata[ $key ] < 1 || $metadata[ $key ] > 9007199254740991 ) ) {
				return $this->pcov_error( 'pcov_asset_metadata', 400 ); }
		}
		$chunk_limit = $this->pcov_chunk_limit();
		if ( is_wp_error( $chunk_limit ) ) {
			return $chunk_limit;
		} $metadata['metadata']['chunk_bytes'] = $chunk_limit;
		$json                                  = wp_json_encode( $metadata['metadata'] );
		if ( false === $json || strlen( $json ) > 16384 || ! is_string( $metadata['expires_at'] ) || false === \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $metadata['expires_at'], new \DateTimeZone( 'UTC' ) ) ) {
			return $this->pcov_error( 'pcov_asset_metadata', 400 ); }
		$maximum = $metadata['metadata']['max_items'] ?? null;
		if ( ! is_int( $maximum ) || $maximum < 1 || $maximum > 100 ) {
			return $this->pcov_error( 'pcov_asset_metadata', 400 ); }
		$lock_name = 'pcov_asset_' . substr( hash( 'sha256', $metadata['owner_key'] . ':' . $metadata['form_id'] . ':' . $metadata['field_id'] ), 0, 48 );
		if ( '1' !== (string) $this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT GET_LOCK(%s,0)', $lock_name ) ) ) {
			return $this->pcov_error( 'pcov_asset_conflict', 409 ); }
		try {
			return $this->pcov_transaction(
				function () use ( $metadata, $json, $maximum ): array|\WP_Error {
					$existing = $this->pcov_database->get_row( $this->pcov_database->prepare( 'SELECT * FROM %i WHERE operation_key=%s', $this->pcov_assets, $metadata['operation_key'] ), ARRAY_A );
					if ( '' !== $this->pcov_database->last_error ) {
							return $this->pcov_error(); }
					if ( null === $existing ) {
						$now       = gmdate( 'Y-m-d H:i:s' );
						$allowance = $this->pcov_crop_allowance( $metadata, $now );
						if ( is_wp_error( $allowance ) ) {
							return $allowance; }
						$count = $this->pcov_database->get_var( $this->pcov_database->prepare( "SELECT COUNT(*) FROM %i AS pcov_candidate WHERE pcov_candidate.owner_key=%s AND pcov_candidate.form_id=%d AND pcov_candidate.field_id=%s AND pcov_candidate.state IN ('staging','complete') AND pcov_candidate.expires_at>%s AND NOT EXISTS (SELECT 1 FROM %i AS pcov_child WHERE pcov_child.owner_key=pcov_candidate.owner_key AND pcov_child.form_id=pcov_candidate.form_id AND pcov_child.field_id=pcov_candidate.field_id AND pcov_child.state IN ('staging','complete') AND pcov_child.expires_at>%s AND JSON_UNQUOTE(JSON_EXTRACT(pcov_child.metadata_json,'$.crop_source.kind'))='private_asset' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(pcov_child.metadata_json,'$.crop_source.id')) AS UNSIGNED)=pcov_candidate.id)", $this->pcov_assets, $metadata['owner_key'], $metadata['form_id'], $metadata['field_id'], $now, $this->pcov_assets, $now ) );
						if ( '' !== $this->pcov_database->last_error || ! is_numeric( $count ) ) {
							return $this->pcov_error(); }
						if ( (int) $count - $allowance >= $maximum ) {
							return $this->pcov_error( 'pcov_asset_count', 400 ); }
					}
					$now      = gmdate( 'Y-m-d H:i:s' );
					$target   = $metadata['target'];
					$inserted = $this->pcov_database->query( $this->pcov_database->prepare( "INSERT INTO %i (owner_key,owner_user_id,guest_scope_id,form_id,form_revision,field_id,purpose,target_kind,target_id,target_type,target_revision,visibility,state,filename,mime,expected_bytes,received_bytes,chunk_count,metadata_json,operation_key,revision,expires_at,created_at,updated_at) VALUES (%s,NULLIF(%d,0),NULLIF(%d,0),%d,%d,%s,%s,%s,NULLIF(%s,''),NULLIF(%s,''),NULLIF(%d,0),'private','staging',%s,%s,%d,0,0,%s,%s,1,%s,%s,%s) ON DUPLICATE KEY UPDATE operation_key=operation_key", $this->pcov_assets, $metadata['owner_key'], $metadata['owner_user_id'] ?? 0, $metadata['guest_scope_id'] ?? 0, $metadata['form_id'], $metadata['form_revision'], $metadata['field_id'], $metadata['purpose'], $target['kind'], null === $target['id'] ? '' : (string) $target['id'], $target['type'] ?? '', $target['revision'] ?? 0, $metadata['filename'], $metadata['mime'], $metadata['expected_bytes'], $json, $metadata['operation_key'], $metadata['expires_at'], $now, $now ) );
					if ( false === $inserted ) {
						return $this->pcov_error(); }
					$row = $this->pcov_database->get_row( $this->pcov_database->prepare( 'SELECT * FROM %i WHERE operation_key=%s', $this->pcov_assets, $metadata['operation_key'] ), ARRAY_A );
					if ( ! is_array( $row ) || '' !== $this->pcov_database->last_error ) {
						return $this->pcov_error(); }
					if ( $row['owner_key'] !== $metadata['owner_key'] || ( null === $row['owner_user_id'] ? null : (int) $row['owner_user_id'] ) !== $metadata['owner_user_id'] || ( null === $row['guest_scope_id'] ? null : (int) $row['guest_scope_id'] ) !== $metadata['guest_scope_id'] || $row['purpose'] !== $metadata['purpose'] || $row['mime'] !== $metadata['mime'] || $row['target_kind'] !== $target['kind'] || ( null === $row['target_id'] ? null : (string) $row['target_id'] ) !== ( null === $target['id'] ? null : (string) $target['id'] ) || $row['target_type'] !== $target['type'] || ( null === $row['target_revision'] ? null : (int) $row['target_revision'] ) !== $target['revision'] || (int) $row['form_id'] !== $metadata['form_id'] || (int) $row['form_revision'] !== $metadata['form_revision'] || $row['field_id'] !== $metadata['field_id'] || $row['filename'] !== $metadata['filename'] || (int) $row['expected_bytes'] !== $metadata['expected_bytes'] || $row['metadata_json'] !== $json ) {
						return $this->pcov_error( 'pcov_asset_conflict', 409 ); }
					return $this->pcov_descriptor( $row );
				}
			);
		} finally {
			$this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	/**
	 * Writes one bounded chunk atomically; identical duplicate chunks are harmless.
	 *
	 * @since 0.1.0
	 * @param int    $asset_id Private staging ID.
	 * @param int    $index Zero-based chunk index.
	 * @param string $bytes Decoded raw bytes from the bounded transport adapter.
	 * @param int    $expected_revision Exact current asset revision.
	 * @return array|\WP_Error Updated descriptor or an ownership-independent storage conflict.
	 */
	public function pcov_write_chunk( int $asset_id, int $index, string $bytes, int $expected_revision ): array|\WP_Error {
		$length = strlen( $bytes );
		$limit  = $this->pcov_chunk_limit();
		if ( is_wp_error( $limit ) ) {
			return $limit; }
		if ( $asset_id < 1 || $index < 0 || $index > 65535 || $length < 1 || $length > $limit || $expected_revision < 1 ) {
			return $this->pcov_error( 'pcov_asset_chunk', 400 ); }
		return $this->pcov_transaction(
			function () use ( $asset_id, $index, $bytes, $length, $expected_revision ): array|\WP_Error {
				$row = $this->pcov_row( $asset_id, true );
				if ( is_wp_error( $row ) || null === $row ) {
								return is_wp_error( $row ) ? $row : $this->pcov_error( 'pcov_asset_missing', 404 ); }
				if ( 'staging' !== $row['state'] || strtotime( $row['expires_at'] . ' UTC' ) <= time() ) {
					return $this->pcov_error( 'pcov_asset_state', 409 ); }
				$digest   = hash( 'sha256', $bytes );
				$existing = $this->pcov_database->get_row( $this->pcov_database->prepare( 'SELECT byte_count,content_digest,bytes FROM %i WHERE asset_id=%d AND chunk_index=%d', $this->pcov_chunks, $asset_id, $index ), ARRAY_A );
				if ( '' !== $this->pcov_database->last_error ) {
					return $this->pcov_error(); }
				if ( is_array( $existing ) ) {
					return (int) $existing['byte_count'] === $length && hash_equals( $existing['content_digest'], $digest ) && $existing['bytes'] === $bytes ? $this->pcov_descriptor( $row ) : $this->pcov_error( 'pcov_asset_chunk_conflict', 409 ); }
				if ( (int) $row['revision'] !== $expected_revision || $index !== (int) $row['chunk_count'] || (int) $row['received_bytes'] + $length > (int) $row['expected_bytes'] ) {
					return $this->pcov_error( 'pcov_asset_conflict', 409 ); }
				$inserted = $this->pcov_database->query( $this->pcov_database->prepare( 'INSERT INTO %i (asset_id,chunk_index,byte_count,content_digest,bytes) VALUES (%d,%d,%d,%s,%s)', $this->pcov_chunks, $asset_id, $index, $length, $digest, $bytes ) );
				if ( 1 !== $inserted ) {
					return $this->pcov_error(); }
				$updated = $this->pcov_database->query( $this->pcov_database->prepare( "UPDATE %i SET received_bytes=received_bytes+%d,chunk_count=chunk_count+1,revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d AND state='staging'", $this->pcov_assets, $length, gmdate( 'Y-m-d H:i:s' ), $asset_id, $expected_revision ) );
				return 1 === $updated ? $this->pcov_read_asset( $asset_id ) : $this->pcov_error( 'pcov_asset_conflict', 409 );
			}
		);
	}

	/**
	 * Finalizes exact contiguous bytes only after actual MIME and image checks.
	 *
	 * @since 0.1.0
	 * @param int $asset_id Staging asset identifier.
	 * @param int $expected_revision Exact current revision.
	 * @return array|\WP_Error Complete descriptor or a recoverable validation/storage failure.
	 */
	public function pcov_finalize_asset( int $asset_id, int $expected_revision ): array|\WP_Error {
		return $this->pcov_transaction(
			function () use ( $asset_id, $expected_revision ): array|\WP_Error {
				$row = $this->pcov_row( $asset_id, true );
				if ( is_wp_error( $row ) || null === $row ) {
								return is_wp_error( $row ) ? $row : $this->pcov_error( 'pcov_asset_missing', 404 ); }
				if ( (int) $row['revision'] !== $expected_revision || 'staging' !== $row['state'] || (int) $row['received_bytes'] !== (int) $row['expected_bytes'] || (int) $row['chunk_count'] < 1 || strtotime( $row['expires_at'] . ' UTC' ) <= time() ) {
					return $this->pcov_error( 'pcov_asset_incomplete', 409 ); }
				$checked = $this->pcov_inspect_bytes( $row );
				if ( is_wp_error( $checked ) ) {
							return $checked; }
				$changed = $this->pcov_database->query( $this->pcov_database->prepare( "UPDATE %i SET state='complete',mime=%s,content_digest=%s,width=NULLIF(%d,0),height=NULLIF(%d,0),revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d AND state='staging'", $this->pcov_assets, $checked['mime'], $checked['digest'], $checked['width'], $checked['height'], gmdate( 'Y-m-d H:i:s' ), $asset_id, $expected_revision ) );
				return 1 === $changed ? $this->pcov_read_asset( $asset_id ) : $this->pcov_error( 'pcov_asset_conflict', 409 );
			}
		);
	}

	/**
	 * Atomically binds complete assets to one authorized concrete resource.
	 *
	 * @since 0.1.0
	 * @param array  $asset_ids Distinct private asset identifiers.
	 * @param array  $target Concrete server-resolved destination.
	 * @param string $visibility Selected private or public destination.
	 * @param array  $expected_revisions Exact revision indexed by asset ID.
	 * @return array|\WP_Error Bound internal descriptors or a conflict.
	 */
	public function pcov_bind_assets( array $asset_ids, array $target, string $visibility, array $expected_revisions ): array|\WP_Error {
		if ( ! $this->pcov_target_valid( $target, false ) || ! in_array( $visibility, array( 'private', 'public' ), true ) || count( $asset_ids ) > 100 || count( array_unique( $asset_ids, SORT_REGULAR ) ) !== count( $asset_ids ) ) {
			return $this->pcov_error( 'pcov_asset_binding', 400 ); }
		foreach ( $asset_ids as $asset_id ) {
			if ( ! is_int( $asset_id ) || $asset_id < 1 || ! isset( $expected_revisions[ $asset_id ] ) || ! is_int( $expected_revisions[ $asset_id ] ) || $expected_revisions[ $asset_id ] < 1 ) {
				return $this->pcov_error( 'pcov_asset_binding', 400 ); }
		}
		sort( $asset_ids, SORT_NUMERIC );
		return $this->pcov_transaction(
			function () use ( $asset_ids, $target, $visibility, $expected_revisions ): array|\WP_Error {
				$bound = array(); foreach ( $asset_ids as $asset_id ) {
					$row = $this->pcov_row( $asset_id, true );
					if ( is_wp_error( $row ) || null === $row ) {
							return is_wp_error( $row ) ? $row : $this->pcov_error( 'pcov_asset_missing', 404 ); }
					$already_bound = in_array( $row['state'], array( 'bound', 'promoted' ), true );
					if ( (int) $row['revision'] !== $expected_revisions[ $asset_id ] || ! in_array( $row['state'], array( 'complete', 'bound', 'promoted' ), true ) || ( ! $already_bound && null !== $row['expires_at'] && strtotime( $row['expires_at'] . ' UTC' ) <= time() ) || $row['target_kind'] !== $target['kind'] || ( null !== $row['target_type'] && $row['target_type'] !== $target['type'] ) || ( null !== $row['target_id'] && (string) $row['target_id'] !== (string) $target['id'] ) || ( 'public' === $row['visibility'] && 'private' === $visibility ) ) {
						return $this->pcov_error( 'pcov_asset_conflict', 409 ); }
					if ( $already_bound && $row['visibility'] === $visibility ) {
							$bound[] = $this->pcov_descriptor( $row );
							continue; }
					$changed = $this->pcov_database->query( $this->pcov_database->prepare( "UPDATE %i SET target_kind=%s,target_id=%s,target_type=NULLIF(%s,''),target_revision=NULLIF(%d,0),visibility=%s,state='bound',expires_at=NULL,revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d", $this->pcov_assets, $target['kind'], (string) $target['id'], $target['type'] ?? '', $target['revision'] ?? 0, $visibility, gmdate( 'Y-m-d H:i:s' ), $asset_id, $expected_revisions[ $asset_id ] ) );
					if ( 1 !== $changed ) {
						return $this->pcov_error( 'pcov_asset_conflict', 409 ); }
					$descriptor = $this->pcov_read_asset( $asset_id );
					if ( is_wp_error( $descriptor ) || null === $descriptor ) {
						return is_wp_error( $descriptor ) ? $descriptor : $this->pcov_error();
					} $bound[] = $descriptor;
				} return $bound;
			}
		);
	}

	/**
	 * Records the existing native attachment after checked publication, without creating files.
	 *
	 * @since 0.1.0
	 * @param int $asset_id Private asset identifier.
	 * @param int $attachment_id Actual native attachment identifier.
	 * @param int $expected_revision Exact current asset revision.
	 * @return array|\WP_Error Promoted descriptor or conflict.
	 */
	public function pcov_record_promotion( int $asset_id, int $attachment_id, int $expected_revision ): array|\WP_Error {
		$attachment = get_post( $attachment_id );
		if ( $asset_id < 1 || $expected_revision < 1 || ! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type || (int) get_post_meta( $attachment_id, '_pcov_source_asset', true ) !== $asset_id ) {
			return $this->pcov_error( 'pcov_asset_promotion', 409 ); }
		return $this->pcov_transaction(
			function () use ( $asset_id, $attachment_id, $expected_revision, $attachment ): array|\WP_Error {
				$row = $this->pcov_row( $asset_id, true );
				if ( is_wp_error( $row ) || null === $row ) {
								return is_wp_error( $row ) ? $row : $this->pcov_error( 'pcov_asset_missing', 404 ); }

				$user_target  = 'user' === $row['target_kind'];
				$user_matches = $user_target && 'user' === $row['target_type'] &&
					0 === (int) $attachment->post_parent && (int) $row['target_id'] > 0 && get_userdata( (int) $row['target_id'] ) &&
					(int) get_post_meta( $attachment_id, '_pcov_target_user', true ) === (int) $row['target_id'] &&
					(int) get_post_meta( $attachment_id, '_pcov_source_form', true ) === (int) $row['form_id'] &&
					(int) get_post_meta( $attachment_id, '_pcov_source_form_revision', true ) === (int) $row['form_revision'] &&
					get_post_meta( $attachment_id, '_pcov_source_field', true ) === $row['field_id'] &&
					null !== $row['owner_user_id'] && (int) $attachment->post_author === (int) $row['owner_user_id'] && $attachment->post_mime_type === $row['mime'];
				if ( $user_target && ! $user_matches ) {
					return $this->pcov_error( 'pcov_asset_promotion', 409 );
				}
				if ( 'promoted' === $row['state'] && (int) $row['promoted_attachment_id'] === $attachment_id ) {
					return $this->pcov_descriptor( $row ); }
				if ( (int) $row['revision'] !== $expected_revision || 'bound' !== $row['state'] || 'public' !== $row['visibility'] || ! ( ( 'post' === $row['target_kind'] && (int) $row['target_id'] === (int) $attachment->post_parent ) || $user_matches ) || $attachment->post_mime_type !== $row['mime'] || null !== $row['promoted_attachment_id'] ) {
					return $this->pcov_error( 'pcov_asset_promotion', 409 ); }
				$changed = $this->pcov_database->query( $this->pcov_database->prepare( "UPDATE %i SET promoted_attachment_id=%d,state='promoted',revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d AND promoted_attachment_id IS NULL", $this->pcov_assets, $attachment_id, gmdate( 'Y-m-d H:i:s' ), $asset_id, $expected_revision ) );
				return 1 === $changed ? $this->pcov_read_asset( $asset_id ) : $this->pcov_error( 'pcov_asset_conflict', 409 );
			}
		);
	}

	/**
	 * Removes authorized private bytes and metadata atomically; public promotions remain native resources.
	 *
	 * @since 0.1.0
	 * @param int $asset_id Private asset identifier.
	 * @param int $expected_revision Exact current asset revision.
	 * @return bool|\WP_Error True after removal or an explicit conflict.
	 */
	public function pcov_delete_asset( int $asset_id, int $expected_revision ): bool|\WP_Error {
		return $this->pcov_transaction(
			function () use ( $asset_id, $expected_revision ): bool|\WP_Error {
				$row = $this->pcov_row( $asset_id, true );
				if ( is_wp_error( $row ) || null === $row ) {
								return is_wp_error( $row ) ? $row : $this->pcov_error( 'pcov_asset_missing', 404 ); }
				if ( $expected_revision < 1 || (int) $row['revision'] !== $expected_revision || 'private' !== $row['visibility'] || null !== $row['promoted_attachment_id'] ) {
					return $this->pcov_error( 'pcov_asset_conflict', 409 ); }
				$deleted_chunks = $this->pcov_database->query( $this->pcov_database->prepare( 'DELETE FROM %i WHERE asset_id=%d', $this->pcov_chunks, $asset_id ) );
				if ( false === $deleted_chunks ) {
					return $this->pcov_error(); }
				$deleted = $this->pcov_database->query( $this->pcov_database->prepare( 'DELETE FROM %i WHERE id=%d AND revision=%d', $this->pcov_assets, $asset_id, $expected_revision ) );
				return 1 === $deleted ? true : $this->pcov_error( 'pcov_asset_conflict', 409 );
			}
		);
	}

	/**
	 * Lists metadata with the identical bounded owner or concrete-resource scope for rows and count.
	 *
	 * @since 0.1.0
	 * @param array $scope Trusted finite owner or bound-resource scope.
	 * @param array $query Finite MIME, search, states and pagination filters.
	 * @return array|\WP_Error Scoped page without byte contents.
	 */
	public function pcov_list_assets( array $scope, array $query ): array|\WP_Error {
		$scope_keys = array( 'mode', 'owner_key', 'form_id', 'field_ids', 'target', 'states' );
		$query_keys = array( 'page', 'per_page', 'search', 'mime', 'state' );
		if ( array_diff( array_keys( $scope ), $scope_keys ) || array_diff( array_keys( $query ), $query_keys ) || ! isset( $scope['mode'] ) || ! in_array( $scope['mode'], array( 'none', 'own', 'bound' ), true ) ) {
			return $this->pcov_error( 'pcov_asset_scope', 403 ); }
		$page     = $query['page'] ?? 1;
		$per_page = $query['per_page'] ?? 20;
		if ( ! is_int( $page ) || $page < 1 || $page > 100000 || ! is_int( $per_page ) || $per_page < 1 || $per_page > 100 ) {
			return $this->pcov_error( 'pcov_asset_query', 400 ); }
		if ( 'none' === $scope['mode'] ) {
			return array(
				'items'    => array(),
				'total'    => 0,
				'page'     => $page,
				'per_page' => $per_page,
			); }
		$where     = array();
		$arguments = array( $this->pcov_assets );
		if ( 'own' === $scope['mode'] ) {
			if ( ! isset( $scope['owner_key'] ) || ! is_string( $scope['owner_key'] ) || '' === $scope['owner_key'] ) {
				return $this->pcov_error( 'pcov_asset_scope', 403 );
			} $where[]   = 'owner_key=%s';
			$arguments[] = $scope['owner_key']; }
		if ( 'own' === $scope['mode'] && array_key_exists( 'target', $scope ) ) {
			if ( ! is_array( $scope['target'] ) || ! $this->pcov_target_valid( $scope['target'], true ) || ( null === $scope['target']['id'] && null !== $scope['target']['revision'] ) || ( null !== $scope['target']['id'] && null === $scope['target']['revision'] ) ) {
				return $this->pcov_error( 'pcov_asset_scope', 403 );
			}
			$target      = $scope['target'];
			$where[]     = 'target_kind=%s';
			$arguments[] = $target['kind'];
			if ( null === $target['id'] ) {
				$where[] = 'target_id IS NULL';
			} else {
				$where[]     = 'BINARY target_id=BINARY %s';
				$arguments[] = (string) $target['id'];
			}
			if ( null === $target['type'] ) {
				$where[] = 'target_type IS NULL';
			} else {
				$where[]     = 'target_type=%s';
				$arguments[] = $target['type'];
			}
			if ( null === $target['revision'] ) {
				$where[] = "(state IN ('bound','promoted') OR target_revision IS NULL)";
			} else {
				$where[]     = "(state IN ('bound','promoted') OR target_revision=%d)";
				$arguments[] = $target['revision'];
			}
		}
		if ( 'bound' === $scope['mode'] ) {
			if ( ! isset( $scope['target'] ) || ! is_array( $scope['target'] ) || ! $this->pcov_target_valid( $scope['target'], false ) ) {
				return $this->pcov_error( 'pcov_asset_scope', 403 );
			} $where[]   = 'target_kind=%s AND target_id=%s';
			$arguments[] = $scope['target']['kind'];
			$arguments[] = (string) $scope['target']['id'];
			$where[]     = "state IN ('bound','promoted')"; }
		if ( isset( $scope['form_id'] ) ) {
			if ( ! is_int( $scope['form_id'] ) || $scope['form_id'] < 1 ) {
				return $this->pcov_error( 'pcov_asset_scope', 403 );
			} $where[]   = 'form_id=%d';
			$arguments[] = $scope['form_id']; }
		if ( isset( $scope['field_ids'] ) ) {
			if ( ! is_array( $scope['field_ids'] ) || count( $scope['field_ids'] ) > 512 ) {
				return $this->pcov_error( 'pcov_asset_scope', 403 );
			} if ( ! $scope['field_ids'] ) {
				return array(
					'items'    => array(),
					'total'    => 0,
					'page'     => $page,
					'per_page' => $per_page,
				);
			} foreach ( $scope['field_ids'] as $field_id ) {
				if ( ! is_string( $field_id ) || 1 !== preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $field_id ) ) {
					return $this->pcov_error( 'pcov_asset_scope', 403 );
				}
			} $where[] = 'field_id IN (' . implode( ',', array_fill( 0, count( $scope['field_ids'] ), '%s' ) ) . ')';
			array_push( $arguments, ...$scope['field_ids'] ); }
		$states = $scope['states'] ?? array( 'complete', 'bound', 'promoted' );
		if ( ! is_array( $states ) || ! $states || array_diff( $states, array( 'staging', 'complete', 'bound', 'promoted' ) ) ) {
			return $this->pcov_error( 'pcov_asset_scope', 403 ); }
		if ( isset( $query['state'] ) ) {
			if ( ! is_string( $query['state'] ) || ! in_array( $query['state'], $states, true ) ) {
				return $this->pcov_error( 'pcov_asset_query', 400 );
			} $states = array( $query['state'] ); }
		$where[] = 'state IN (' . implode( ',', array_fill( 0, count( $states ), '%s' ) ) . ')';
		array_push( $arguments, ...$states );
		$where[] = '(expires_at IS NULL OR expires_at>UTC_TIMESTAMP())';
		if ( isset( $query['search'] ) ) {
			if ( ! is_string( $query['search'] ) || mb_strlen( $query['search'] ) > 100 ) {
				return $this->pcov_error( 'pcov_asset_query', 400 );
			} $where[]   = 'filename LIKE %s';
			$arguments[] = '%' . $this->pcov_database->esc_like( $query['search'] ) . '%'; }
		if ( isset( $query['mime'] ) ) {
			if ( ! is_string( $query['mime'] ) || ! in_array( $query['mime'], array( 'image', 'audio', 'video', 'application/pdf', 'all' ), true ) ) {
				return $this->pcov_error( 'pcov_asset_query', 400 );
			} if ( 'all' !== $query['mime'] ) {
				$where[]     = 'mime LIKE %s';
				$arguments[] = str_contains( $query['mime'], '/' ) ? $query['mime'] : $query['mime'] . '/%'; }
		}
		$clause = implode( ' AND ', $where );
		$total  = $this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT COUNT(*) FROM %i WHERE ' . $clause, $arguments ) );
		if ( null === $total || '' !== $this->pcov_database->last_error ) {
			return $this->pcov_error(); }
		$row_arguments = array_merge( $arguments, array( $per_page, ( $page - 1 ) * $per_page ) );
		$rows          = $this->pcov_database->get_results( $this->pcov_database->prepare( 'SELECT * FROM %i WHERE ' . $clause . ' ORDER BY id DESC LIMIT %d OFFSET %d', $row_arguments ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== $this->pcov_database->last_error ) {
			return $this->pcov_error(); }
		$items = array();
		foreach ( $rows as $row ) {
			$descriptor = $this->pcov_descriptor( $row );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor;
			} $items[] = $descriptor; }
		return array(
			'items'    => $items,
			'total'    => (int) $total,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Returns ordered verified chunks; a late storage failure is yielded explicitly.
	 *
	 * @since 0.1.0
	 * @param int $asset_id Authorized complete private asset ID.
	 * @return iterable|\WP_Error Ordered bytes or an explicit storage failure.
	 */
	public function pcov_chunks( int $asset_id ): iterable|\WP_Error {
		$row = $this->pcov_row( $asset_id );
		if ( is_wp_error( $row ) || null === $row ) {
			return is_wp_error( $row ) ? $row : $this->pcov_error( 'pcov_asset_missing', 404 ); }
		if ( ! in_array( $row['state'], array( 'complete', 'bound', 'promoted' ), true ) ) {
			return $this->pcov_error( 'pcov_asset_incomplete', 409 ); }
		return $this->pcov_verified_chunks( $row );
	}

	/**
	 * Checks each physical chunk and the final aggregate without buffering a whole asset.
	 *
	 * @since 0.1.0
	 * @param array $row Stable expected asset metadata.
	 * @return \Generator<int,string|\WP_Error> Verified bytes followed by a failure if integrity changes.
	 */
	private function pcov_verified_chunks( array $row ): \Generator {
		$total    = 0;
		$digest   = hash_init( 'sha256' );
		$asset_id = (int) $row['id'];
		for ( $index = 0; $index < (int) $row['chunk_count']; ++$index ) {
			$chunk = $this->pcov_database->get_row( $this->pcov_database->prepare( 'SELECT byte_count,content_digest,bytes FROM %i WHERE asset_id=%d AND chunk_index=%d', $this->pcov_chunks, $asset_id, $index ), ARRAY_A );
			if ( ! is_array( $chunk ) || '' !== $this->pcov_database->last_error || ! is_string( $chunk['bytes'] ) || strlen( $chunk['bytes'] ) !== (int) $chunk['byte_count'] || ! hash_equals( $chunk['content_digest'], hash( 'sha256', $chunk['bytes'] ) ) ) {
				yield $this->pcov_error( 'pcov_asset_integrity', 503 );
				return; }
			$total += strlen( $chunk['bytes'] );
			if ( $total > (int) $row['expected_bytes'] ) {
				yield $this->pcov_error( 'pcov_asset_integrity', 503 );
				return;
			} hash_update( $digest, $chunk['bytes'] );
			yield $chunk['bytes'];
		}
		$current       = $this->pcov_row( $asset_id );
		$actual_digest = hash_final( $digest );
		if ( is_wp_error( $current ) || null === $current || (int) $current['revision'] !== (int) $row['revision'] || $total !== (int) $row['expected_bytes'] || ( null !== $row['content_digest'] && ! hash_equals( $row['content_digest'], $actual_digest ) ) ) {
			yield $this->pcov_error( 'pcov_asset_integrity', 503 ); }
	}

	/**
	 * Reads one row with optional transaction-owned row locking.
	 *
	 * @since 0.1.0
	 * @param int  $asset_id Positive asset ID.
	 * @param bool $lock Whether to lock the row in the active transaction.
	 * @return array|null|\WP_Error Raw persisted row or storage failure.
	 */
	private function pcov_row( int $asset_id, bool $lock = false ): array|null|\WP_Error {
		if ( $asset_id < 1 || $asset_id > 9007199254740991 ) {
			return $this->pcov_error( 'pcov_asset_reference', 400 ); }
		$sql = $lock ? 'SELECT * FROM %i WHERE id=%d FOR UPDATE' : 'SELECT * FROM %i WHERE id=%d';
		$row = $this->pcov_database->get_row( $this->pcov_database->prepare( $sql, $this->pcov_assets, $asset_id ), ARRAY_A );
		return '' === $this->pcov_database->last_error ? $row : $this->pcov_error();
	}

	/**
	 * Normalizes persisted metadata into the internal asset descriptor and finite authorization facts.
	 *
	 * @since 0.1.0
	 * @param array $row Persisted asset record.
	 * @return array|\WP_Error Internal descriptor without byte handles or public URLs.
	 */
	private function pcov_descriptor( array $row ): array|\WP_Error {
		$metadata = json_decode( (string) $row['metadata_json'], true );
		if ( ! is_array( $metadata ) || ! in_array( $row['state'], array( 'staging', 'complete', 'bound', 'promoted' ), true ) || (int) $row['revision'] < 1 ) {
			return $this->pcov_error( 'pcov_asset_integrity', 503 ); }
		$target_id = $row['target_id'];
		if ( is_string( $target_id ) && ctype_digit( $target_id ) && strlen( $target_id ) <= 16 && (float) $target_id <= 9007199254740991 ) {
			$target_id = (int) $target_id; }
		$target = array(
			'kind'     => $row['target_kind'],
			'id'       => $target_id,
			'type'     => $row['target_type'],
			'revision' => null === $row['target_revision'] ? null : (int) $row['target_revision'],
		);
		return array(
			'asset'                  => array(
				'kind'     => 'private_asset',
				'id'       => (int) $row['id'],
				'revision' => (int) $row['revision'],
			),
			'state'                  => $row['state'],
			'filename'               => $row['filename'],
			'mime'                   => $row['mime'],
			'bytes'                  => (int) $row['expected_bytes'],
			'received_bytes'         => (int) $row['received_bytes'],
			'owner_key'              => $row['owner_key'],
			'owner_user_id'          => null === $row['owner_user_id'] ? null : (int) $row['owner_user_id'],
			'guest_scope_id'         => null === $row['guest_scope_id'] ? null : (int) $row['guest_scope_id'],
			'form_id'                => (int) $row['form_id'],
			'form_revision'          => (int) $row['form_revision'],
			'field_id'               => $row['field_id'],
			'purpose'                => $row['purpose'],
			'visibility'             => $row['visibility'],
			'bound_target'           => in_array( $row['state'], array( 'bound', 'promoted' ), true ) ? $target : null,
			'intended_target'        => $target,
			'expires_at'             => null === $row['expires_at'] ? null : str_replace( ' ', 'T', $row['expires_at'] ) . 'Z',
			'width'                  => null === $row['width'] ? null : (int) $row['width'],
			'height'                 => null === $row['height'] ? null : (int) $row['height'],
			'promoted_attachment_id' => null === $row['promoted_attachment_id'] ? null : (int) $row['promoted_attachment_id'],
			'metadata'               => $metadata,
			'chunk_count'            => (int) $row['chunk_count'],
		);
	}

	/**
	 * Checks the finite shared target envelope without granting resource permission.
	 *
	 * @since 0.1.0
	 * @param array $target Candidate target envelope.
	 * @param bool  $creating Whether a null creation identifier is allowed.
	 * @return bool Whether the envelope is structurally valid.
	 */
	private function pcov_target_valid( array $target, bool $creating ): bool {
		if ( array_diff( array_keys( $target ), array( 'kind', 'id', 'type', 'revision' ) ) || array_diff( array( 'kind', 'id', 'type', 'revision' ), array_keys( $target ) ) || ! is_string( $target['kind'] ) || 1 !== preg_match( '/\A[a-z][a-z0-9_]{0,63}\z/D', $target['kind'] ) || ( null !== $target['type'] && ( ! is_string( $target['type'] ) || 1 !== preg_match( '/\A[a-z][a-z0-9_-]{0,63}\z/D', $target['type'] ) ) ) || ( null !== $target['revision'] && ( ! is_int( $target['revision'] ) || $target['revision'] < 1 || $target['revision'] > 9007199254740991 ) ) ) {
			return false; }
		return ( $creating && null === $target['id'] ) || ( is_int( $target['id'] ) && $target['id'] > 0 && $target['id'] <= 9007199254740991 ) || ( is_string( $target['id'] ) && 1 === preg_match( '/\A[A-Za-z0-9_-]{1,191}\z/D', $target['id'] ) );
	}

	/**
	 * Owns a transaction or a nested savepoint without committing the caller transaction.
	 *
	 * @since 0.1.0
	 * @param callable $callback One finite repository operation.
	 * @return mixed Committed result or explicit rollback failure.
	 */
	private function pcov_transaction( callable $callback ): mixed {
		$active = $this->pcov_database->get_var( 'SELECT @@in_transaction' );
		if ( null === $active || '' !== $this->pcov_database->last_error ) {
			return $this->pcov_error(); }
		$nested    = '1' === (string) $active;
		$savepoint = 'pcov_asset_' . str_replace( '-', '', wp_generate_uuid4() );
		$started   = $nested ? $this->pcov_database->query( $this->pcov_database->prepare( 'SAVEPOINT %i', $savepoint ) ) : $this->pcov_database->query( 'START TRANSACTION' );
		if ( false === $started ) {
			return $this->pcov_error(); }
		try {
			$result = $callback();
		} catch ( \Throwable $exception ) {
			$result = $this->pcov_error(); }
		if ( is_wp_error( $result ) ) {
			$rolled_back = $nested ? $this->pcov_database->query( $this->pcov_database->prepare( 'ROLLBACK TO SAVEPOINT %i', $savepoint ) ) : $this->pcov_database->query( 'ROLLBACK' );
			if ( $nested ) {
				$this->pcov_database->query( $this->pcov_database->prepare( 'RELEASE SAVEPOINT %i', $savepoint ) );
			} return false === $rolled_back ? $this->pcov_error( 'pcov_asset_reconciliation', 503 ) : $result; }
		$committed = $nested ? $this->pcov_database->query( $this->pcov_database->prepare( 'RELEASE SAVEPOINT %i', $savepoint ) ) : $this->pcov_database->query( 'COMMIT' );
		return false === $committed ? $this->pcov_error( 'pcov_asset_reconciliation', 503 ) : $result;
	}

	/**
	 * Computes a safe decoded chunk size from the actual packet and PHP request limits.
	 *
	 * @since 0.1.0
	 * @return int|\WP_Error Effective positive decoded-byte limit.
	 */
	public function pcov_chunk_limit(): int|\WP_Error {
		$packet = $this->pcov_database->get_var( 'SELECT @@max_allowed_packet' );
		if ( null === $packet || '' !== $this->pcov_database->last_error || ! is_numeric( $packet ) ) {
			return $this->pcov_error(); }
		$limit = min( 65536, (int) floor( ( (int) $packet - 8192 ) / 2 ) );
		$post  = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
		if ( $post > 0 ) {
			$limit = min( $limit, (int) floor( ( $post - 16384 ) * 3 / 4 ) ); }
		return $limit >= 1024 ? $limit : $this->pcov_error( 'pcov_asset_transport_limit', 503 );
	}

	/**
	 * Builds a safe storage failure without SQL, paths or file bytes.
	 *
	 * @since 0.1.0
	 * @param string $code Finite domain error code.
	 * @param int    $status HTTP status for the transport owner.
	 * @return \WP_Error Safe failure envelope.
	 */
	private function pcov_error( string $code = 'pcov_asset_storage', int $status = 503 ): \WP_Error {
		$message = __( 'The file operation could not be completed. Refresh the form and check its file requirements.', 'portalcove' );
		switch ( $code ) {
			case 'pcov_asset_limits':
				$message = __( 'The file exceeds the allowed size or uses a file type this field does not accept.', 'portalcove' );
				break;
			case 'pcov_asset_mime':
				$message = __( 'The actual file type is not allowed for this field.', 'portalcove' );
				break;
			case 'pcov_asset_extension':
				$message = __( 'The filename extension does not match an allowed file type.', 'portalcove' );
				break;
			case 'pcov_asset_dimensions':
				$message = __( 'The image does not meet the required width and height.', 'portalcove' );
				break;
			case 'pcov_asset_image_memory':
				$message = __( 'The image is too large to process safely. Choose an image with smaller dimensions.', 'portalcove' );
				break;
			case 'pcov_asset_image_decode':
				$message = __( 'This image cannot be read. Choose an undamaged supported image.', 'portalcove' );
				break;
			case 'pcov_asset_count':
				$message = __( 'The maximum number of files has been reached. Remove an unused upload before adding another.', 'portalcove' );
				break;
			case 'pcov_asset_incomplete':
				$message = __( 'The upload is incomplete. Finish uploading the file before submitting.', 'portalcove' );
				break;
			case 'pcov_asset_conflict':
				$message = __( 'This file has changed. Refresh its current state before trying again.', 'portalcove' );
				break;
			case 'pcov_asset_chunk_conflict':
				$message = __( 'This upload chunk conflicts with bytes already received. Restart with a new upload.', 'portalcove' );
				break;
			case 'pcov_asset_signature':
				$message = __( 'The signature could not be captured. Clear the drawing and try again within the drawing area.', 'portalcove' );
				break;
			case 'pcov_asset_crop':
				$message = __( 'The crop must remain within the current image and have a positive width and height.', 'portalcove' );
				break;
			case 'pcov_asset_in_use':
				$message = __( 'This file is already in use. Removing a selection does not delete the existing file.', 'portalcove' );
				break;
			case 'pcov_asset_transport_limit':
				$message = __( 'File uploads are unavailable because the server request limit is too small.', 'portalcove' );
				break;
			case 'pcov_asset_forbidden':
				$message = __( 'You cannot access this file or perform this file action.', 'portalcove' );
				break;
			case 'pcov_asset_private_only':
				$message = __( 'These files must remain private and cannot be published to the media library.', 'portalcove' );
				break;
		}

		return new \WP_Error(
			$code,
			$message,
			array(
				'status'       => $status,
				'retryable'    => 503 === $status,
				'field_errors' => array(),
				'operation_id' => null,
			)
		);
	}

	/**
	 * Checks actual bytes in an anonymous temporary file before any private asset becomes complete.
	 *
	 * @since 0.1.0
	 * @param array $row Locked staging metadata and trusted field limits.
	 * @return array|\WP_Error Actual MIME, digest and dimensions or validation failure.
	 */
	private function pcov_inspect_bytes( array $row ): array|\WP_Error {
		$limits = json_decode( (string) $row['metadata_json'], true );
		if ( ! is_array( $limits ) || ! isset( $limits['allowed_mimes'], $limits['max_bytes'] ) || ! is_array( $limits['allowed_mimes'] ) || ! is_int( $limits['max_bytes'] ) || (int) $row['expected_bytes'] > $limits['max_bytes'] ) {
			return $this->pcov_error( 'pcov_asset_limits', 400 ); }
		$temporary = tmpfile();
		if ( false === $temporary ) {
			return $this->pcov_error(); }
		try {
			$digest = hash_init( 'sha256' );
			$total  = 0;
			$chunks = $this->pcov_verified_chunks( $row );
			foreach ( $chunks as $bytes ) {
				if ( is_wp_error( $bytes ) ) {
					return $bytes;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Verified private bytes write only to this owned anonymous tmpfile handle.
				} $written = fwrite( $temporary, $bytes );
				if ( false === $written || strlen( $bytes ) !== $written ) {
					return $this->pcov_error();
				} hash_update( $digest, $bytes );
				$total += $written; }
			if ( $total !== (int) $row['expected_bytes'] || ! fflush( $temporary ) ) {
				return $this->pcov_error( 'pcov_asset_integrity', 503 ); }
			$details   = stream_get_meta_data( $temporary );
			$path      = $details['uri'];
			$inspector = new \finfo( FILEINFO_MIME_TYPE );
			$mime      = $inspector->file( $path );
			if ( ! is_string( $mime ) || ! in_array( $mime, $limits['allowed_mimes'], true ) || in_array( $mime, array( 'image/svg+xml', 'text/html', 'application/x-httpd-php', 'text/x-php', 'application/javascript', 'text/javascript' ), true ) ) {
				return $this->pcov_error( 'pcov_asset_mime', 400 ); }
			$extension = wp_check_filetype( $row['filename'], get_allowed_mime_types() );
			if ( empty( $extension['ext'] ) || empty( $extension['type'] ) || $extension['type'] !== $mime ) {
				return $this->pcov_error( 'pcov_asset_extension', 400 ); }
			$width  = 0;
			$height = 0;
			if ( str_starts_with( $mime, 'image/' ) ) {
				$image = wp_getimagesize( $path );
				if ( ! is_array( $image ) || ! isset( $image[0], $image[1], $image['mime'] ) || $image['mime'] !== $mime || $image[0] < 1 || $image[1] < 1 || $image[0] > 8192 || $image[1] > 8192 || $image[0] * $image[1] > 16777216 ) {
					return $this->pcov_error( 'pcov_asset_dimensions', 400 ); }
				$width  = (int) $image[0];
				$height = (int) $image[1];
				$memory = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
				if ( $memory > 0 && $width * $height * 8 + memory_get_usage( true ) + 16777216 > $memory ) {
					return $this->pcov_error( 'pcov_asset_image_memory', 413 ); }
				$editor = wp_get_image_editor( $path );
				if ( is_wp_error( $editor ) ) {
					return $this->pcov_error( 'pcov_asset_image_decode', 400 );
				} require_once ABSPATH . 'wp-admin/includes/image.php';
				$orientation = wp_read_image_metadata( $path );
				if ( is_array( $orientation ) && in_array( (int) ( $orientation['orientation'] ?? 1 ), array( 2, 3, 4, 5, 6, 7, 8 ), true ) ) {
					$rotated = $editor->maybe_exif_rotate();
					if ( is_wp_error( $rotated ) ) {
						return $this->pcov_error( 'pcov_asset_image_decode', 400 );
					} $display_size = $editor->get_size();
					$width          = (int) $display_size['width'];
					$height         = (int) $display_size['height']; }
				unset( $editor );
				foreach ( array(
					'min_width'  => $width,
					'min_height' => $height,
				) as $key => $actual ) {
					if ( isset( $limits[ $key ] ) && $actual < $limits[ $key ] ) {
								return $this->pcov_error( 'pcov_asset_dimensions', 400 ); }
				}
				foreach ( array(
					'max_width'  => $width,
					'max_height' => $height,
				) as $key => $actual ) {
					if ( isset( $limits[ $key ] ) && $actual > $limits[ $key ] ) {
								return $this->pcov_error( 'pcov_asset_dimensions', 400 ); }
				}
			}
			if ( 'signature' === $row['purpose'] && ( 'image/png' !== $mime || $total > 2097152 || ! isset( $limits['signature_width'], $limits['signature_height'] ) || $width !== $limits['signature_width'] || $height !== $limits['signature_height'] || $width > 2048 || $height > 2048 ) ) {
				return $this->pcov_error( 'pcov_asset_signature', 400 ); }
			return array(
				'mime'   => $mime,
				'digest' => hash_final( $digest ),
				'width'  => $width,
				'height' => $height,
			);
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Finally releases this exact owned anonymous tmpfile handle.
			fclose( $temporary ); }
	}
	/**
	 * Credits only one locked exact private source while preserving its original bytes and reference.
	 *
	 * @since 0.1.0
	 * @param array  $metadata Trusted derivative metadata with an optional internal source reference.
	 * @param string $now Single UTC reservation cutoff shared with the active-leaf count.
	 * @return int|\WP_Error Zero for normal uploads, one for a current leaf replacement or a closed refusal.
	 */
	private function pcov_crop_allowance( array $metadata, string $now ): int|\WP_Error {

		$reference = $metadata['metadata']['crop_source'] ?? null;
		if ( null === $reference ) {
			return 0; }
		if ( ! is_array( $reference ) || array_diff( array_keys( $reference ), array( 'kind', 'id', 'revision' ) ) || 'private_asset' !== ( $reference['kind'] ?? null ) || ! is_int( $reference['id'] ?? null ) || $reference['id'] < 1 || ! is_int( $reference['revision'] ?? null ) || $reference['revision'] < 1 || 'upload' !== $metadata['purpose'] || 'image/png' !== $metadata['mime'] ) {
			return $this->pcov_error( 'pcov_asset_metadata', 400 ); }
		$source = $this->pcov_row( $reference['id'], true );
		if ( is_wp_error( $source ) || null === $source ) {
			return is_wp_error( $source ) ? $source : $this->pcov_error( 'pcov_asset_missing', 404 ); }
		$target = $metadata['target'];
		if ( (int) $source['revision'] !== $reference['revision'] || $source['owner_key'] !== $metadata['owner_key'] || (int) $source['form_id'] !== $metadata['form_id'] || (int) $source['form_revision'] !== $metadata['form_revision'] || $source['field_id'] !== $metadata['field_id'] || 'complete' !== $source['state'] || 'private' !== $source['visibility'] || 'upload' !== $source['purpose'] || null !== $source['promoted_attachment_id'] || ! str_starts_with( $source['mime'], 'image/' ) || null === $source['expires_at'] || strtotime( $source['expires_at'] . ' UTC' ) <= strtotime( $now . ' UTC' ) || $source['target_kind'] !== $target['kind'] || ( null === $source['target_id'] ? null : (string) $source['target_id'] ) !== ( null === $target['id'] ? null : (string) $target['id'] ) || $source['target_type'] !== $target['type'] ) {
			return $this->pcov_error( 'pcov_asset_conflict', 409 ); }
		$child = $this->pcov_database->get_var( $this->pcov_database->prepare( "SELECT id FROM %i WHERE owner_key=%s AND form_id=%d AND field_id=%s AND state IN ('staging','complete') AND expires_at>%s AND JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.crop_source.kind'))='private_asset' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata_json,'$.crop_source.id')) AS UNSIGNED)=%d LIMIT 1", $this->pcov_assets, $metadata['owner_key'], $metadata['form_id'], $metadata['field_id'], $now, $reference['id'] ) );
		if ( '' !== $this->pcov_database->last_error ) {
			return $this->pcov_error(); }
		return null === $child ? 1 : $this->pcov_error( 'pcov_asset_conflict', 409 );
	}
}
