<?php
/**
 * Protected native definition and finite settings persistence.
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
 * Internal compare-and-swap repository; domain services authorize callers.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressDefinitionRepository implements Pcov_DefinitionRepository {

	/**
	 * Fixed supported settings groups, never arbitrary native options.
	 *
	 * @since 0.1.0
	 * @var string[]
	 */
	private const PCOV_GROUPS = array( 'general', 'access', 'appearance', 'forms', 'workflow', 'billing', 'notifications', 'integrations', 'advanced', 'privacy', 'content' );

	/**
	 * Native WordPress database connection used for atomic predicates.
	 *
	 * @since 0.1.0
	 * @var \wpdb
	 */
	private \wpdb $pcov_db;

	/**
	 * Server-registered secret keys per finite settings group.
	 *
	 * @since 0.1.0
	 * @var array<string,string[]>
	 */
	private array $pcov_secret_keys;

	/**
	 * Binds native persistence and a trusted finite secret registry.
	 *
	 * @since 0.1.0
	 * @param \wpdb|null $database Optional. Native connection; defaults to global wpdb.
	 * @param array      $secret_keys Optional. Group to selected secret-key lists; default denies all.
	 * @throws \InvalidArgumentException When the trusted secret registry is malformed.
	 */
	public function __construct( ?\wpdb $database = null, array $secret_keys = array() ) {
		global $wpdb;
		$this->pcov_db          = $database ?? $wpdb;
		$this->pcov_secret_keys = array();
		foreach ( $secret_keys as $group => $keys ) {
			if ( ! is_string( $group ) || ! in_array( $group, self::PCOV_GROUPS, true ) || ! is_array( $keys ) || ! array_is_list( $keys ) ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove secret registry.' );
			}
			foreach ( $keys as $key ) {
				if ( ! is_string( $key ) || ! $this->pcov_valid_key( $key ) ) {
					throw new \InvalidArgumentException( 'Invalid PortalCove secret key.' );
				}
			}
			$this->pcov_secret_keys[ $group ] = array_values( array_unique( $keys ) );
		}
	}

	/**
	 * Loads a protected document of the exact requested kind.
	 *
	 * @since 0.1.0
	 * @param string $kind Exact registered definition kind.
	 * @param int    $id Positive native post identifier.
	 * @return array|null|\WP_Error Definition, null if absent, or validation/storage error.
	 */
	public function pcov_get_definition( string $kind, int $id ): array|null|\WP_Error {
		$type = Pcov_DefinitionTypes::pcov_post_type( $kind );
		if ( null === $type || ! $this->pcov_valid_id( $id ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || $type !== $post->post_type ) {
			return null;
		}
		return $this->pcov_decode_definition( $post, $kind );
	}

	/**
	 * Applies the policy scope before native count and pagination.
	 *
	 * @since 0.1.0
	 * @param string $kind Exact registered definition kind.
	 * @param array  $scope Server-produced finite definition scope.
	 * @param array  $query Optional page/per_page only; defaults 1/20 and maximum 100 per page.
	 * @return array|\WP_Error Scoped page or rejected query/storage error.
	 */
	public function pcov_list_definitions( string $kind, array $scope, array $query ): array|\WP_Error {
		$type = Pcov_DefinitionTypes::pcov_post_type( $kind );
		$page = $query['page'] ?? 1;
		$size = $query['per_page'] ?? 20;
		if ( null === $type || ! is_int( $page ) || $page < 1 || $page > 1000000 || ! is_int( $size ) || $size < 1 || array_diff( array_keys( $query ), array( 'page', 'per_page' ) ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		$size  = min( 100, $size );
		$empty = array(
			'items'    => array(),
			'total'    => 0,
			'page'     => $page,
			'per_page' => $size,
		);
		if ( 'definition' !== ( $scope['resource_kind'] ?? null ) || ( null !== ( $scope['resource_type'] ?? null ) && $kind !== $scope['resource_type'] ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 );
		}
		$mode     = $scope['mode'] ?? null;
		$subjects = $scope['subject_ids'] ?? array();
		$excluded = $scope['excluded_ids'] ?? array();
		$states   = $scope['states'] ?? array();
		if ( ! $this->pcov_id_list( $subjects ) || ! $this->pcov_id_list( $excluded ) || ! is_array( $states ) || ! array_is_list( $states ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		$statuses = array();
		foreach ( $states as $state ) {
			if ( ! is_string( $state ) || null === Pcov_DefinitionTypes::pcov_status( $state ) ) {
				return $this->pcov_error( 'pcov_invalid_request', 400 );
			}
			$statuses[] = Pcov_DefinitionTypes::pcov_status( $state );
		}
		if ( 'none' === $mode || ( in_array( $mode, array( 'ids', 'own' ), true ) && array() === $subjects ) ) {
			return $empty;
		}
		if ( ! in_array( $mode, array( 'ids', 'own', 'policy' ), true ) || ( 'policy' === $mode && 'pcov_all_definitions' !== ( $scope['predicate_key'] ?? null ) ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 );
		}
		$args = array(
			'post_type'              => $type,
			'post_status'            => array() === $statuses ? Pcov_DefinitionTypes::pcov_statuses() : $statuses,
			'posts_per_page'         => $size,
			'paged'                  => $page,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'post__not_in'           => $excluded,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( 'ids' === $mode ) {
			$args['post__in'] = array_values( array_diff( $subjects, $excluded ) );
			unset( $args['post__not_in'] );
			if ( array() === $args['post__in'] ) {
				return $empty;
			}
		} elseif ( 'own' === $mode ) {
			$args['author__in'] = $subjects;
		}
		$results = new \WP_Query( $args );
		$items   = array();
		foreach ( $results->posts as $post ) {
			$item = $this->pcov_decode_definition( $post, $kind );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$items[] = $item;
		}
		return array(
			'items'    => $items,
			'total'    => (int) $results->found_posts,
			'page'     => $page,
			'per_page' => $size,
		);
	}

	/**
	 * Creates revision one or atomically replaces an expected document revision.
	 *
	 * @since 0.1.0
	 * @param array    $definition Validated complete definition draft/envelope.
	 * @param int|null $expected_revision Null only for a draft with null ID and revision.
	 * @return array|\WP_Error Persisted envelope or conflict/validation/storage error.
	 */
	public function pcov_cas_definition( array $definition, ?int $expected_revision ): array|\WP_Error {
		if ( ! $this->pcov_valid_definition( $definition, true ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		$id      = $definition['id'];
		$kind    = $definition['kind'];
		$type    = Pcov_DefinitionTypes::pcov_post_type( $kind );
		$status  = Pcov_DefinitionTypes::pcov_status( $definition['state'] );
		$current = null;
		if ( null === $id ) {
			if ( null !== $definition['revision'] || null !== $expected_revision ) {
				return $this->pcov_error( 'pcov_invalid_request', 400 );
			}
			$definition['revision'] = 1;
		} else {
			if ( null === $expected_revision || $expected_revision < 1 || $expected_revision >= PHP_INT_MAX || $definition['revision'] !== $expected_revision ) {
				return $this->pcov_error( 'pcov_revision_conflict', 409 );
			}
			$current = get_post( $id );
			if ( ! $current instanceof \WP_Post || $type !== $current->post_type ) {
				return $this->pcov_error( 'pcov_not_found', 404 );
			}
			$stored = $this->pcov_decode_definition( $current, $kind );
			if ( is_wp_error( $stored ) ) {
				return $stored;
			}
			if ( $stored['revision'] !== $expected_revision ) {
				return $this->pcov_error( 'pcov_revision_conflict', 409 );
			}
			$definition['revision'] = $expected_revision + 1;
		}
		$envelope = $definition;
		unset( $envelope['id'] );
		$json = $this->pcov_encode( $envelope );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		if ( null === $id ) {
			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'      => $type,
						'post_status'    => $status,
						'post_title'     => $kind,
						'post_content'   => $json,
						'comment_status' => 'closed',
						'ping_status'    => 'closed',
					)
				),
				true
			);
			if ( is_wp_error( $id ) || ! is_int( $id ) || $id < 1 ) {
				return $this->pcov_error( 'pcov_storage_failed', 500 );
			}
		} else {
			$changed = $this->pcov_db->query(
				$this->pcov_db->prepare(
					'UPDATE %i SET post_content = %s, post_status = %s, post_modified = %s, post_modified_gmt = %s WHERE ID = %d AND post_type = %s AND BINARY post_content = BINARY %s AND post_status = %s',
					$this->pcov_db->posts,
					$json,
					$status,
					current_time( 'mysql' ),
					current_time( 'mysql', true ),
					$id,
					$type,
					$current->post_content,
					$current->post_status
				)
			);
			clean_post_cache( $id );
			if ( false === $changed ) {
				return $this->pcov_error( 'pcov_storage_failed', 500 );
			}
			if ( 1 !== $changed ) {
				return $this->pcov_error( 'pcov_revision_conflict', 409 );
			}
			wp_save_post_revision( $id );
		}
		$persisted = $this->pcov_get_definition( $kind, $id );
		if ( ! is_array( $persisted ) ) {
			return $this->pcov_error( 'pcov_storage_corrupt', 503 );
		}
		if ( $persisted['revision'] < $definition['revision'] || ( $persisted['revision'] === $definition['revision'] && ( $persisted['payload'] !== $definition['payload'] || $persisted['state'] !== $definition['state'] || $persisted['schema_version'] !== $definition['schema_version'] ) ) ) {
			return $this->pcov_error( 'pcov_storage_corrupt', 503 );
		}
		$definition['id'] = $id;
		return $definition;
	}

	/**
	 * Reads an ordinary settings snapshot without returning secret values.
	 *
	 * @since 0.1.0
	 * @param string $group Exact finite settings group.
	 * @return array|\WP_Error Revisioned values and configured-secret flags, or error.
	 */
	public function pcov_get_settings( string $group ): array|\WP_Error {
		$stored = $this->pcov_settings_envelope( $group );
		return is_wp_error( $stored ) ? $stored : $this->pcov_settings_snapshot( $group, $stored );
	}

	/**
	 * Atomically merges validated values and explicit selected secret operations.
	 *
	 * @since 0.1.0
	 * @param string $group Exact finite settings group.
	 * @param array  $validated_patch Values, secret_updates and clear_secrets maps/lists.
	 * @param int    $expected_revision Zero for an absent option; positive for existing state.
	 * @return array|\WP_Error Redacted persisted snapshot or validation/conflict/storage error.
	 */
	public function pcov_cas_settings( string $group, array $validated_patch, int $expected_revision ): array|\WP_Error {
		if ( $expected_revision < 0 || $expected_revision >= PHP_INT_MAX || array_diff( array_keys( $validated_patch ), array( 'values', 'secret_updates', 'clear_secrets' ) ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		$stored = $this->pcov_settings_envelope( $group );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		if ( $stored['revision'] !== $expected_revision ) {
			return $this->pcov_error( 'pcov_revision_conflict', 409 );
		}
		$values  = $validated_patch['values'] ?? array();
		$updates = $validated_patch['secret_updates'] ?? array();
		$clears  = $validated_patch['clear_secrets'] ?? array();
		$allowed = $this->pcov_secret_keys[ $group ] ?? array();
		if ( ! is_array( $values ) || ! is_array( $updates ) || ! is_array( $clears ) || ! array_is_list( $clears ) || ! $this->pcov_json_value( $values ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		foreach ( $values as $key => $value ) {
			if ( ! is_string( $key ) || ! $this->pcov_valid_key( $key ) || in_array( $key, $allowed, true ) ) {
				return $this->pcov_error( 'pcov_invalid_request', 400 );
			}
			$stored['values'][ $key ] = $value;
		}
		foreach ( $updates as $key => $value ) {
			if ( ! is_string( $key ) || ! in_array( $key, $allowed, true ) || ! is_string( $value ) ) {
				return $this->pcov_error( 'pcov_invalid_request', 400 );
			}
			if ( '' !== $value ) {
				$stored['secrets'][ $key ] = $value;
			}
		}
		foreach ( $clears as $key ) {
			if ( ! is_string( $key ) || ! in_array( $key, $allowed, true ) || ( isset( $updates[ $key ] ) && '' !== $updates[ $key ] ) ) {
				return $this->pcov_error( 'pcov_invalid_request', 400 );
			}
			unset( $stored['secrets'][ $key ] );
		}
		$before             = $stored['_raw'];
		$stored['revision'] = $expected_revision + 1;
		unset( $stored['_raw'] );
		$encoded = $this->pcov_encode( $stored );
		if ( is_wp_error( $encoded ) ) {
			return $encoded;
		}
		$saved = $this->pcov_option_cas( 'pcov_settings_' . $group, $before, $encoded );
		return is_wp_error( $saved ) ? $saved : $this->pcov_settings_snapshot( $group, $stored );
	}

	/**
	 * Reads one explicitly registered credential for trusted internal adapters only.
	 *
	 * @since 0.1.0
	 * @param string $group Exact finite settings group.
	 * @param string $key Exact server-registered secret key.
	 * @return string|null|\WP_Error Secret, null when unconfigured, or rejected/corrupt storage.
	 */
	public function pcov_read_secret( string $group, string $key ): string|null|\WP_Error {
		if ( ! in_array( $key, $this->pcov_secret_keys[ $group ] ?? array(), true ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 );
		}
		$stored = $this->pcov_settings_envelope( $group );
		return is_wp_error( $stored ) ? $stored : ( $stored['secrets'][ $key ] ?? null );
	}

	/**
	 * Reads or initializes a real native object's logical revision.
	 *
	 * @since 0.1.0
	 * @param string $kind Native post, attachment, user, term or comment kind.
	 * @param int    $id Positive identifier of an existing native object.
	 * @return int|\WP_Error Monotonic logical revision or missing/invalid/storage error.
	 */
	public function pcov_object_revision( string $kind, int $id ): int|\WP_Error {
		return $this->pcov_native_revision( $kind, $id, false );
	}

	/**
	 * Atomically increments a real native object's logical revision.
	 *
	 * @since 0.1.0
	 * @param string $kind Native post, attachment, user, term or comment kind.
	 * @param int    $id Positive identifier of an existing native object.
	 * @return int|\WP_Error New monotonic revision or missing/invalid/storage error.
	 */
	public function pcov_bump_object_revision( string $kind, int $id ): int|\WP_Error {
		return $this->pcov_native_revision( $kind, $id, true );
	}

	/**
	 * Validates a bounded identifier without coercing zero or a missing value.
	 *
	 * @since 0.1.0
	 * @param int $id Native identifier.
	 * @return bool Whether the ID is positive and JSON-safe.
	 */
	private function pcov_valid_id( int $id ): bool {
		return $id > 0 && $id <= min( PHP_INT_MAX, 9007199254740991 );
	}

	/**
	 * Validates a finite list of positive native identifiers.
	 *
	 * @since 0.1.0
	 * @param mixed $ids Candidate list.
	 * @return bool Whether every entry is a valid integer identifier.
	 */
	private function pcov_id_list( mixed $ids ): bool {
		if ( ! is_array( $ids ) || ! array_is_list( $ids ) || count( $ids ) > 1000 ) {
			return false;
		}
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || ! $this->pcov_valid_id( $id ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Validates fixed-envelope types without changing valid false/zero/empty data.
	 *
	 * @since 0.1.0
	 * @param array $definition Complete decoded envelope.
	 * @param bool  $draft Whether null creation ID/revision are permitted.
	 * @return bool Whether the envelope belongs to this supported schema.
	 */
	private function pcov_valid_definition( array $definition, bool $draft ): bool {
		if ( array_diff( array_keys( $definition ), array( 'kind', 'id', 'revision', 'schema_version', 'state', 'payload' ) ) || count( $definition ) !== 6 ) {
			return false;
		}
		if ( ! is_string( $definition['kind'] ) || null === Pcov_DefinitionTypes::pcov_post_type( $definition['kind'] ) || 1 !== $definition['schema_version'] || ! is_string( $definition['state'] ) || null === Pcov_DefinitionTypes::pcov_status( $definition['state'] ) || ! is_array( $definition['payload'] ) || ! $this->pcov_json_value( $definition['payload'] ) ) {
			return false;
		}
		if ( $draft && null === $definition['id'] ) {
			return null === $definition['revision'];
		}
		return is_int( $definition['id'] ) && $this->pcov_valid_id( $definition['id'] ) && is_int( $definition['revision'] ) && $definition['revision'] > 0;
	}

	/**
	 * Decodes trusted storage while binding identity/type/state to native fields.
	 *
	 * @since 0.1.0
	 * @param \WP_Post $post Actual protected native record.
	 * @param string   $kind Expected definition kind.
	 * @return array|\WP_Error Server-bound envelope or distinct corrupt-storage error.
	 */
	private function pcov_decode_definition( \WP_Post $post, string $kind ): array|\WP_Error {
		$data = json_decode( $post->post_content, true, 64 );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) || array_key_exists( 'id', $data ) ) {
			return $this->pcov_error( 'pcov_storage_corrupt', 503 );
		}
		$data['id'] = (int) $post->ID;
		if ( ! $this->pcov_valid_definition( $data, false ) || $kind !== $data['kind'] || Pcov_DefinitionTypes::pcov_post_type( $kind ) !== $post->post_type || Pcov_DefinitionTypes::pcov_status( $data['state'] ) !== $post->post_status ) {
			return $this->pcov_error( 'pcov_storage_corrupt', 503 );
		}
		return $data;
	}

	/**
	 * Checks typed JSON recursively, rejecting objects/resources/nonfinite numbers.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate JSON value.
	 * @param int   $depth Optional. Current nesting depth; default zero, maximum 48.
	 * @return bool Whether JSON can represent the input without type conversion.
	 */
	private function pcov_json_value( mixed $value, int $depth = 0 ): bool {
		if ( $depth > 48 || is_object( $value ) || is_resource( $value ) ) {
			return false;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( ( is_string( $key ) && 1 !== preg_match( '//u', $key ) ) || ! $this->pcov_json_value( $item, $depth + 1 ) ) {
					return false;
				}
			}
			return true;
		}
		return null === $value || ( is_string( $value ) && 1 === preg_match( '//u', $value ) ) || is_int( $value ) || is_bool( $value ) || ( is_float( $value ) && is_finite( $value ) );
	}

	/**
	 * Encodes a bounded document without lossy fallback or output escaping.
	 *
	 * @since 0.1.0
	 * @param array $value Validated document.
	 * @return string|\WP_Error Exact JSON or invalid encoding/size error.
	 */
	private function pcov_encode( array $value ): string|\WP_Error {
		if ( ! $this->pcov_json_value( $value ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		$json = wp_json_encode( $value, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE, 64 );
		if ( ! is_string( $json ) || strlen( $json ) > 1048576 ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		return $json;
	}

	/**
	 * Loads one finite settings envelope; an absent group starts at revision zero.
	 *
	 * @since 0.1.0
	 * @param string $group Exact registered settings group.
	 * @return array|\WP_Error Internal envelope with original CAS bytes, or error.
	 */
	private function pcov_settings_envelope( string $group ): array|\WP_Error {
		if ( ! in_array( $group, self::PCOV_GROUPS, true ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		$raw = get_option( 'pcov_settings_' . $group, null );
		if ( null === $raw ) {
			return array(
				'schema_version' => 1,
				'revision'       => 0,
				'values'         => array(),
				'secrets'        => array(),
				'_raw'           => null,
			);
		}
		$data = is_string( $raw ) ? json_decode( $raw, true, 64 ) : null;
		if ( ! is_array( $data ) || count( $data ) !== 4 || 1 !== ( $data['schema_version'] ?? null ) || ! is_int( $data['revision'] ?? null ) || $data['revision'] < 1 || ! is_array( $data['values'] ?? null ) || ! is_array( $data['secrets'] ?? null ) || ! $this->pcov_json_value( $data['values'] ) ) {
			return $this->pcov_error( 'pcov_storage_corrupt', 503 );
		}
		foreach ( $data['values'] as $key => $value ) {
			if ( ! is_string( $key ) || ! $this->pcov_valid_key( $key ) || in_array( $key, $this->pcov_secret_keys[ $group ] ?? array(), true ) ) {
				return $this->pcov_error( 'pcov_storage_corrupt', 503 );
			}
		}
		foreach ( $data['secrets'] as $key => $value ) {
			if ( ! is_string( $key ) || ! $this->pcov_valid_key( $key ) || ! is_string( $value ) || '' === $value ) {
				return $this->pcov_error( 'pcov_storage_corrupt', 503 );
			}
		}
		$data['_raw'] = $raw;
		return $data;
	}

	/**
	 * Builds the public snapshot using configured flags instead of credentials.
	 *
	 * @since 0.1.0
	 * @param string $group Exact registered group.
	 * @param array  $stored Validated internal envelope.
	 * @return array Revision, ordinary values and registered configured booleans.
	 */
	private function pcov_settings_snapshot( string $group, array $stored ): array {
		$flags = array();
		foreach ( $this->pcov_secret_keys[ $group ] ?? array() as $key ) {
			$flags[ $key ] = isset( $stored['secrets'][ $key ] ) && '' !== $stored['secrets'][ $key ];
		}
		return array(
			'revision'          => $stored['revision'],
			'values'            => $stored['values'],
			'secret_configured' => $flags,
		);
	}

	/**
	 * Compares exact option bytes or creates a unique autoload-disabled option.
	 *
	 * @since 0.1.0
	 * @param string      $name Internally constructed finite settings/revision option.
	 * @param string|null $before Original bytes; null only when absent.
	 * @param string      $after New validated JSON bytes.
	 * @return true|\WP_Error Successful replacement or conflict/storage error.
	 */
	private function pcov_option_cas( string $name, ?string $before, string $after ): true|\WP_Error {
		if ( null === $before ) {
			$inserted = $this->pcov_db->query(
				$this->pcov_db->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $this->pcov_db->options, $name, $after, 'off' )
			);
			wp_cache_delete( $name, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			if ( 1 === $inserted ) {
				return true;
			}
			if ( false === $inserted || null === get_option( $name, null ) ) {
				return $this->pcov_error( 'pcov_storage_failed', 500 );
			}
			return $this->pcov_error( 'pcov_revision_conflict', 409 );
		}
		$changed = $this->pcov_db->query(
			$this->pcov_db->prepare( 'UPDATE %i SET option_value = %s, autoload = %s WHERE option_name = %s AND BINARY option_value = BINARY %s', $this->pcov_db->options, $after, 'off', $name, $before )
		);
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_storage_failed', 500 );
		}
		return 1 === $changed ? true : $this->pcov_error( 'pcov_revision_conflict', 409 );
	}

	/**
	 * Resolves real native existence before reading/incrementing a logical revision.
	 *
	 * @since 0.1.0
	 * @param string $kind Fixed supported native kind.
	 * @param int    $id Positive actual native identifier.
	 * @param bool   $bump Whether to atomically increment the current revision.
	 * @return int|\WP_Error Current/new revision or validation/concurrency/storage error.
	 */
	private function pcov_native_revision( string $kind, int $id, bool $bump ): int|\WP_Error {
		if ( ! $this->pcov_valid_id( $id ) || ! in_array( $kind, array( 'post', 'attachment', 'user', 'term', 'comment' ), true ) ) {
			return $this->pcov_error( 'pcov_invalid_request', 400 );
		}
		$exists = false;
		if ( 'post' === $kind || 'attachment' === $kind ) {
			$post   = get_post( $id );
			$exists = $post instanceof \WP_Post && ( 'post' === $kind || 'attachment' === $post->post_type );
			$kind   = 'post';
		} elseif ( 'user' === $kind ) {
			$exists = get_userdata( $id ) instanceof \WP_User;
		} elseif ( 'term' === $kind ) {
			$exists = get_term( $id ) instanceof \WP_Term;
		} elseif ( 'comment' === $kind ) {
			$exists = get_comment( $id ) instanceof \WP_Comment;
		}
		if ( ! $exists ) {
			return $this->pcov_error( 'pcov_not_found', 404 );
		}
		$name = 'pcov_revision_' . $kind . '_' . $id;
		for ( $attempt = 0; $attempt < 8; ++$attempt ) {
			$raw      = get_option( $name, null );
			$revision = 1;
			if ( null !== $raw ) {
				$data = is_string( $raw ) ? json_decode( $raw, true, 8 ) : null;
				if ( ! is_array( $data ) || count( $data ) !== 2 || 1 !== ( $data['schema_version'] ?? null ) || ! is_int( $data['revision'] ?? null ) || $data['revision'] < 1 || $data['revision'] >= PHP_INT_MAX ) {
					return $this->pcov_error( 'pcov_storage_corrupt', 503 );
				}
				$revision = $data['revision'];
				if ( ! $bump ) {
					return $revision;
				}
			}
			$revision += $bump ? 1 : 0;
			$after     = $this->pcov_encode(
				array(
					'schema_version' => 1,
					'revision'       => $revision,
				)
			);
			if ( is_wp_error( $after ) ) {
				return $after;
			}
			$saved = $this->pcov_option_cas( $name, $raw, $after );
			if ( ! is_wp_error( $saved ) ) {
				return $revision;
			}
			if ( 'pcov_revision_conflict' !== $saved->get_error_code() ) {
				return $saved;
			}
		}
		return $this->pcov_error( 'pcov_revision_conflict', 409 );
	}

	/**
	 * Checks an internal schema key without rewriting its identity.
	 *
	 * @since 0.1.0
	 * @param string $key Candidate field/secret key.
	 * @return bool Whether the bounded canonical key is valid.
	 */
	private function pcov_valid_key( string $key ): bool {
		return 1 === preg_match( '/^[a-z][a-z0-9_.-]{0,127}$/D', $key );
	}

	/**
	 * Produces a safe domain error without SQL, stored bytes or credentials.
	 *
	 * @since 0.1.0
	 * @param string $code Finite repository error code.
	 * @param int    $status Actual HTTP status for the domain error.
	 * @return \WP_Error Safe error with the shared error-data shape.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The requested configuration could not be stored or loaded.', 'portalcove' ),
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
