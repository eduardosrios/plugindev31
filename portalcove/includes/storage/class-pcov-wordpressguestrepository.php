<?php
/**
 * Digest-only guest scopes and atomic purpose-bound verification storage.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Stores private guest records; callers must use the guest service for authorization.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressGuestRepository implements Pcov_GuestRepository {
	/**
	 * Current-site connection.
	 *
	 * @since 0.1.0
	 * @var \wpdb
	 */
	private \wpdb $pcov_db;
	/**
	 * Fixed scope table.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	private string $pcov_scopes;
	/**
	 * Fixed verification table.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	private string $pcov_grants;

	/**
	 * Binds the current site without installing or changing its schema.
	 *
	 * @since 0.1.0
	 * @param \wpdb $database Current-site database.
	 */
	public function __construct( \wpdb $database ) {
		$this->pcov_db     = $database;
		$this->pcov_scopes = $database->prefix . 'pcov_guest_scopes';
		$this->pcov_grants = $database->prefix . 'pcov_guest_grants';
	}

	/**
	 * Creates a new scope; a repeated operation cannot silently create another identity.
	 *
	 * @since 0.1.0
	 * @param array $record Validated digest, current form/owner and bounded retention.
	 * @return array|\WP_Error Public scope or refused/uncertain storage.
	 */
	public function pcov_create_scope( array $record ): array|\WP_Error {
		$keys = array( 'handle_digest', 'operation_key', 'form_id', 'form_revision', 'owner_user_id', 'verification_state', 'expires_at' );
		if ( array_diff( array_keys( $record ), $keys ) || count( $record ) !== count( $keys ) || ! $this->pcov_digest( $record['handle_digest'] ?? null ) || ! $this->pcov_digest( $record['operation_key'] ?? null ) || ! $this->pcov_id( $record['form_id'] ?? null ) || ! $this->pcov_id( $record['form_revision'] ?? null ) || ! $this->pcov_id( $record['owner_user_id'] ?? null ) || ! in_array( $record['verification_state'] ?? null, array( 'not_required', 'pending' ), true ) || ! $this->pcov_future( $record['expires_at'] ?? null, 604800 ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 );
		}
		$now     = gmdate( 'Y-m-d H:i:s' );
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "INSERT INTO %i (handle_digest,operation_key,form_id,form_revision,state,owner_user_id,draft_id,verification_state,identity_json,email_digest,progress_json,revision,expires_at,created_at,updated_at) VALUES (%s,%s,%d,%d,'open',%d,NULL,%s,'[]','',NULL,1,%s,%s,%s) ON DUPLICATE KEY UPDATE id=id", $this->pcov_scopes, $record['handle_digest'], $record['operation_key'], $record['form_id'], $record['form_revision'], $record['owner_user_id'], $record['verification_state'], $record['expires_at'], $now, $now ) );
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_guest_storage', 503 ); }
		$row = $this->pcov_db->get_row( $this->pcov_db->prepare( 'SELECT * FROM %i WHERE operation_key=%s', $this->pcov_scopes, $record['operation_key'] ), ARRAY_A );
		if ( '' !== $this->pcov_db->last_error || null === $row ) {
			return $this->pcov_error( 'pcov_guest_storage', 503 ); }
		if ( $record['handle_digest'] !== $row['handle_digest'] || $record['form_id'] !== (int) $row['form_id'] || $record['form_revision'] !== (int) $row['form_revision'] || $record['owner_user_id'] !== (int) $row['owner_user_id'] || $record['verification_state'] !== $row['verification_state'] || $record['expires_at'] !== $row['expires_at'] || 'open' !== $row['state'] ) {
			return $this->pcov_error( 'pcov_guest_conflict', 409 ); }
		$decoded = $this->pcov_decode( $row );
		return is_wp_error( $decoded ) ? $decoded : $this->pcov_public( $decoded );
	}

	/**
	 * Resolves a digest without exposing identity, retained values or any token digest.
	 *
	 * @since 0.1.0
	 * @param string $digest SHA256 of the ephemeral cookie handle.
	 * @return array|null|\WP_Error Scope, absent record or storage failure.
	 */
	public function pcov_find_scope_digest( string $digest ): array|null|\WP_Error {
		if ( ! $this->pcov_digest( $digest ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		$row = $this->pcov_db->get_row( $this->pcov_db->prepare( 'SELECT * FROM %i WHERE handle_digest=%s', $this->pcov_scopes, $digest ), ARRAY_A );
		if ( '' !== $this->pcov_db->last_error ) {
			return $this->pcov_error( 'pcov_guest_storage', 503 ); }
		if ( null === $row ) {
			return null; }
		$scope = $this->pcov_decode( $row );
		return is_wp_error( $scope ) ? $scope : $this->pcov_public( $scope );
	}

	/**
	 * Reads private facts only for trusted service composition, never a public route.
	 *
	 * @since 0.1.0
	 * @param int $scope_id Actual scope identifier.
	 * @return array|null|\WP_Error Private validated record or absent/error.
	 */
	public function pcov_read_private_scope( int $scope_id ): array|null|\WP_Error {
		if ( ! $this->pcov_id( $scope_id ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		$row = $this->pcov_db->get_row( $this->pcov_db->prepare( 'SELECT * FROM %i WHERE id=%d', $this->pcov_scopes, $scope_id ), ARRAY_A );
		if ( '' !== $this->pcov_db->last_error ) {
			return $this->pcov_error( 'pcov_guest_storage', 503 ); }
		return null === $row ? null : $this->pcov_decode( $row );
	}

	/**
	 * Binds only a previously unbound scope and invalidates the previous object grant.
	 *
	 * @since 0.1.0
	 * @param int $scope_id Current authorized scope.
	 * @param int $draft_id Genuine service-created nonpublic draft.
	 * @param int $expected_revision Exact scope revision.
	 * @return array|\WP_Error Updated public scope or conflict.
	 */
	public function pcov_bind_scope_draft( int $scope_id, int $draft_id, int $expected_revision ): array|\WP_Error {
		if ( ! $this->pcov_id( $scope_id ) || ! $this->pcov_id( $draft_id ) || ! $this->pcov_id( $expected_revision ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		$now     = gmdate( 'Y-m-d H:i:s' );
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "UPDATE %i SET draft_id=%d,verification_state=CASE WHEN verification_state='not_required' THEN 'not_required' ELSE 'pending' END,revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d AND state='open' AND draft_id IS NULL AND expires_at>%s", $this->pcov_scopes, $draft_id, $now, $scope_id, $expected_revision, $now ) );
		return $this->pcov_after_change( $changed, $scope_id );
	}

	/**
	 * Retains one typed nonsecret snapshot and identity atomically at the current revision.
	 *
	 * @since 0.1.0
	 * @param int   $scope_id Current scope.
	 * @param int   $expected_revision Exact scope revision.
	 * @param array $progress Bounded validated input, target, placement and step.
	 * @param array $identity Only optional name/email/url, already field-validated.
	 * @return array|\WP_Error Current public scope or conflict.
	 */
	public function pcov_save_progress( int $scope_id, int $expected_revision, array $progress, array $identity ): array|\WP_Error {
		if ( ! $this->pcov_id( $scope_id ) || ! $this->pcov_id( $expected_revision ) || ! $this->pcov_progress_shape( $progress ) || array_diff( array_keys( $identity ), array( 'name', 'email', 'url' ) ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		foreach ( $identity as $key => $value ) {
			if ( ! is_string( $value ) || strlen( $value ) > ( 'name' === $key ? 200 : 2048 ) || ( 'email' === $key && ( strlen( $value ) > 254 || ! is_email( $value ) ) ) || ( 'url' === $key && '' !== $value && ! wp_http_validate_url( $value ) ) ) {
				return $this->pcov_error( 'pcov_guest_input', 422 ); }
		}
		$json          = wp_json_encode( $progress );
		$identity_json = wp_json_encode( $identity );
		if ( false === $json || false === $identity_json || strlen( $json ) > 262144 || strlen( $identity_json ) > 4096 ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		$email_digest = isset( $identity['email'] ) ? hash( 'sha256', strtolower( $identity['email'] ) ) : '';
		$now          = gmdate( 'Y-m-d H:i:s' );
		$changed      = $this->pcov_db->query( $this->pcov_db->prepare( "UPDATE %i SET progress_json=%s,identity_json=%s,verification_state=CASE WHEN verification_state='not_required' THEN 'not_required' WHEN email_digest=%s THEN verification_state ELSE 'pending' END,email_digest=%s,revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d AND state='open' AND expires_at>%s", $this->pcov_scopes, $json, $identity_json, $email_digest, $email_digest, $now, $scope_id, $expected_revision, $now ) );
		return $this->pcov_after_change( $changed, $scope_id );
	}

	/**
	 * Persists only a digest for the exact current identity and draft snapshot.
	 *
	 * @since 0.1.0
	 * @param array $purpose_bound_record Finite guest email grant metadata.
	 * @return array|\WP_Error Safe metadata or conflict, never a raw token.
	 */
	public function pcov_issue_grant( array $purpose_bound_record ): array|\WP_Error {
		$r    = $purpose_bound_record;
		$keys = array( 'purpose', 'token_digest', 'scope_id', 'form_id', 'form_revision', 'draft_id', 'email_digest', 'expires_at' );
		if ( count( $r ) !== count( $keys ) || array_diff( array_keys( $r ), $keys ) || 'guest_submission_email' !== ( $r['purpose'] ?? null ) || ! $this->pcov_digest( $r['token_digest'] ?? null ) || ! $this->pcov_digest( $r['email_digest'] ?? null ) || ! $this->pcov_id( $r['scope_id'] ?? null ) || ! $this->pcov_id( $r['form_id'] ?? null ) || ! $this->pcov_id( $r['form_revision'] ?? null ) || ! array_key_exists( 'draft_id', $r ) || ( null !== $r['draft_id'] && ! $this->pcov_id( $r['draft_id'] ) ) || ! $this->pcov_future( $r['expires_at'] ?? null, 1200 ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		$draft = null === $r['draft_id'] ? 'draft_id IS NULL' : $this->pcov_db->prepare( 'draft_id=%d', $r['draft_id'] );
		// Only this finite NULL/integer predicate is assembled; all values remain prepared.
		$sql     = "INSERT INTO %i (purpose,token_digest,scope_id,form_id,form_revision,object_kind,object_id,draft_id,email_digest,expires_at,consumed_at,created_at) SELECT %s,%s,id,form_id,form_revision,'guest_scope',id,draft_id,email_digest,%s,NULL,%s FROM %i WHERE id=%d AND form_id=%d AND form_revision=%d AND email_digest=%s AND state='open' AND verification_state<>'not_required' AND expires_at>%s AND expires_at>=%s AND " . $draft;
		$now     = gmdate( 'Y-m-d H:i:s' );
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( $sql, $this->pcov_grants, $r['purpose'], $r['token_digest'], $r['expires_at'], $now, $this->pcov_scopes, $r['scope_id'], $r['form_id'], $r['form_revision'], $r['email_digest'], $now, $r['expires_at'] ) );
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_guest_storage', 503 ); }
		if ( 1 !== $changed ) {
			return $this->pcov_error( 'pcov_guest_conflict', 409 ); }
		return array(
			'purpose'    => $r['purpose'],
			'scope_id'   => $r['scope_id'],
			'expires_at' => $r['expires_at'],
		);
	}

	/**
	 * Reads a digest-bound grant internally so verification never trusts posted scope IDs.
	 *
	 * @since 0.1.0
	 * @param string $digest Actual token digest.
	 * @return array|null|\WP_Error Private grant metadata or absent/error.
	 */
	public function pcov_read_grant_digest( string $digest ): array|null|\WP_Error {
		if ( ! $this->pcov_digest( $digest ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		$row = $this->pcov_db->get_row( $this->pcov_db->prepare( "SELECT * FROM %i WHERE token_digest=%s AND purpose='guest_submission_email'", $this->pcov_grants, $digest ), ARRAY_A );
		if ( '' !== $this->pcov_db->last_error ) {
			return $this->pcov_error( 'pcov_guest_storage', 503 ); }
		if ( null === $row ) {
			return null; }
		foreach ( array( 'id', 'scope_id', 'form_id', 'form_revision', 'object_id' ) as $key ) {
			if ( ! isset( $row[ $key ] ) || ! ctype_digit( (string) $row[ $key ] ) || ! $this->pcov_id( (int) $row[ $key ] ) ) {
				return $this->pcov_error( 'pcov_guest_corrupt', 503 ); }
			$row[ $key ] = (int) $row[ $key ];
		}
		if ( 'guest_scope' !== $row['object_kind'] || $row['object_id'] !== $row['scope_id'] || ! $this->pcov_digest( $row['email_digest'] ) || ! $this->pcov_date( $row['expires_at'] ) || ( null !== $row['draft_id'] && ( ! ctype_digit( (string) $row['draft_id'] ) || ! $this->pcov_id( (int) $row['draft_id'] ) ) ) ) {
			return $this->pcov_error( 'pcov_guest_corrupt', 503 ); }
		$row['draft_id'] = null === $row['draft_id'] ? null : (int) $row['draft_id'];
		return $row;
	}

	/**
	 * Atomically consumes one grant and updates only the matching guest verification gate.
	 *
	 * @since 0.1.0
	 * @param string $purpose Fixed guest_submission_email purpose.
	 * @param string $digest Actual high-entropy token digest.
	 * @param array  $binding Fresh scope/form/identity/draft snapshot.
	 * @return array|\WP_Error Verified public scope or one-use/stale refusal.
	 */
	public function pcov_consume_grant( string $purpose, string $digest, array $binding ): array|\WP_Error {
		$keys = array( 'scope_id', 'form_id', 'form_revision', 'draft_id', 'email_digest' );
		if ( 'guest_submission_email' !== $purpose || ! $this->pcov_digest( $digest ) || count( $binding ) !== count( $keys ) || array_diff( array_keys( $binding ), $keys ) || ! $this->pcov_id( $binding['scope_id'] ?? null ) || ! $this->pcov_id( $binding['form_id'] ?? null ) || ! $this->pcov_id( $binding['form_revision'] ?? null ) || ! $this->pcov_digest( $binding['email_digest'] ?? null ) || ! array_key_exists( 'draft_id', $binding ) || ( null !== $binding['draft_id'] && ! $this->pcov_id( $binding['draft_id'] ) ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		$now   = gmdate( 'Y-m-d H:i:s' );
		$draft = null === $binding['draft_id'] ? 's.draft_id IS NULL AND g.draft_id IS NULL' : $this->pcov_db->prepare( 's.draft_id=%d AND g.draft_id=%d', $binding['draft_id'], $binding['draft_id'] );
		// A single InnoDB multi-table update changes both gates, with no network work.
		$sql     = "UPDATE %i g INNER JOIN %i s ON s.id=g.scope_id SET g.consumed_at=%s,s.verification_state='verified',s.revision=s.revision+1,s.updated_at=%s WHERE g.purpose=%s AND g.token_digest=%s AND g.consumed_at IS NULL AND g.expires_at>%s AND g.object_kind='guest_scope' AND g.object_id=s.id AND g.scope_id=%d AND g.form_id=%d AND g.form_revision=%d AND g.email_digest=%s AND s.form_id=g.form_id AND s.form_revision=g.form_revision AND s.email_digest=g.email_digest AND s.state='open' AND s.verification_state<>'not_required' AND s.expires_at>%s AND " . $draft;
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( $sql, $this->pcov_grants, $this->pcov_scopes, $now, $now, $purpose, $digest, $now, $binding['scope_id'], $binding['form_id'], $binding['form_revision'], $binding['email_digest'], $now ) );
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_guest_storage', 503 ); }
		if ( 2 !== $changed ) {
			return $this->pcov_error( 'pcov_guest_grant_unavailable', 409 ); }
		$scope = $this->pcov_read_private_scope( $binding['scope_id'] );
		return is_wp_error( $scope ) ? $scope : ( null === $scope ? $this->pcov_error( 'pcov_guest_storage', 503 ) : $this->pcov_public( $scope ) );
	}



	/**
	 * Discards only one authorized unfinished snapshot, retaining its identity and draft.
	 *
	 * @since 0.1.0
	 * @param int $scope_id Actual current scope.
	 * @param int $expected_revision Current scope revision.
	 * @return array|\WP_Error Updated public scope or conflict.
	 */
	public function pcov_clear_progress( int $scope_id, int $expected_revision ): array|\WP_Error {
		if ( ! $this->pcov_id( $scope_id ) || ! $this->pcov_id( $expected_revision ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		$now     = gmdate( 'Y-m-d H:i:s' );
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "UPDATE %i SET progress_json=NULL,revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d AND state='open' AND expires_at>%s", $this->pcov_scopes, $now, $scope_id, $expected_revision, $now ) );
		return $this->pcov_after_change( $changed, $scope_id );
	}

	/**
	 * Closes an accepted bound submission without changing its native content or gates.
	 *
	 * @since 0.1.0
	 * @param int $scope_id Exact accepted guest scope.
	 * @param int $expected_revision Current scope revision.
	 * @param int $draft_id Actual bound native submission ID.
	 * @return array|\WP_Error Terminal public scope or conflict.
	 */
	public function pcov_submit_scope( int $scope_id, int $expected_revision, int $draft_id ): array|\WP_Error {
		if ( ! $this->pcov_id( $scope_id ) || ! $this->pcov_id( $expected_revision ) || ! $this->pcov_id( $draft_id ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		$now     = gmdate( 'Y-m-d H:i:s' );
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "UPDATE %i SET state='submitted',progress_json=NULL,revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d AND draft_id=%d AND state='open' AND verification_state IN ('verified','not_required') AND expires_at>%s", $this->pcov_scopes, $now, $scope_id, $expected_revision, $draft_id, $now ) );
		return $this->pcov_after_change( $changed, $scope_id );
	}

	/**
	 * Expires only an elapsed open scope, retaining native content and bound assets.
	 *
	 * @since 0.1.0
	 * @param int $scope_id Actual expired scope.
	 * @param int $expected_revision Exact current scope revision.
	 * @return array|\WP_Error Expired public scope or conflict.
	 */
	public function pcov_expire_scope( int $scope_id, int $expected_revision ): array|\WP_Error {
		if ( ! $this->pcov_id( $scope_id ) || ! $this->pcov_id( $expected_revision ) ) {
			return $this->pcov_error( 'pcov_guest_input', 422 ); }
		$now     = gmdate( 'Y-m-d H:i:s' );
		$changed = $this->pcov_db->query( $this->pcov_db->prepare( "UPDATE %i SET state='expired',identity_json='[]',email_digest='',progress_json=NULL,revision=revision+1,updated_at=%s WHERE id=%d AND revision=%d AND state='open' AND expires_at<=%s", $this->pcov_scopes, $now, $scope_id, $expected_revision, $now ) );
		return $this->pcov_after_change( $changed, $scope_id );
	}

	/**
	 * Returns the exact public ABI without private identity or draft values.
	 *
	 * @since 0.1.0
	 * @param array $scope Validated private scope.
	 * @return array Public GuestScope.
	 */
	public function pcov_public( array $scope ): array {
		return array_intersect_key( $scope, array_flip( array( 'id', 'form_id', 'form_revision', 'draft_id', 'state', 'verification_state', 'revision', 'expires_at', 'owner_user_id' ) ) );
	}

	/**
	 * Decodes persisted finite records without silently accepting corrupt values.
	 *
	 * @since 0.1.0
	 * @param array $row Database record.
	 * @return array|\WP_Error Typed private scope or corruption error.
	 */
	private function pcov_decode( array $row ): array|\WP_Error {
		foreach ( array( 'id', 'form_id', 'form_revision', 'owner_user_id', 'revision' ) as $key ) {
			if ( ! isset( $row[ $key ] ) || ! ctype_digit( (string) $row[ $key ] ) || ! $this->pcov_id( (int) $row[ $key ] ) ) {
				return $this->pcov_error( 'pcov_guest_corrupt', 503 ); }
			$row[ $key ] = (int) $row[ $key ];
		}
		if ( ! array_key_exists( 'draft_id', $row ) || ( null !== $row['draft_id'] && ( ! ctype_digit( (string) $row['draft_id'] ) || ! $this->pcov_id( (int) $row['draft_id'] ) ) ) || ! in_array( $row['state'] ?? null, array( 'open', 'submitted', 'expired', 'revoked' ), true ) || ! in_array( $row['verification_state'] ?? null, array( 'not_required', 'pending', 'verified' ), true ) || ! $this->pcov_date( $row['expires_at'] ?? null ) || ! $this->pcov_digest( $row['handle_digest'] ?? null ) || ! $this->pcov_digest( $row['operation_key'] ?? null ) ) {
			return $this->pcov_error( 'pcov_guest_corrupt', 503 ); }
		$row['draft_id'] = null === $row['draft_id'] ? null : (int) $row['draft_id'];
		if ( ! is_string( $row['identity_json'] ?? null ) || strlen( $row['identity_json'] ) > 4096 || ! array_key_exists( 'progress_json', $row ) || ( null !== $row['progress_json'] && ( ! is_string( $row['progress_json'] ) || strlen( $row['progress_json'] ) > 262144 ) ) || ! is_string( $row['email_digest'] ?? null ) ) {
			return $this->pcov_error( 'pcov_guest_corrupt', 503 ); }
		$row['identity'] = json_decode( $row['identity_json'], true );
		$row['progress'] = null === $row['progress_json'] ? null : json_decode( $row['progress_json'], true );
		if ( ! is_array( $row['identity'] ) || array_diff( array_keys( $row['identity'] ), array( 'name', 'email', 'url' ) ) || ( null !== $row['progress_json'] && ! is_array( $row['progress'] ) ) || ( '' !== $row['email_digest'] && ! $this->pcov_digest( $row['email_digest'] ) ) ) {
			return $this->pcov_error( 'pcov_guest_corrupt', 503 ); }
		foreach ( $row['identity'] as $key => $value ) {
			if ( ! is_string( $value ) || strlen( $value ) > ( 'name' === $key ? 200 : 2048 ) || ( 'email' === $key && ( strlen( $value ) > 254 || ! is_email( $value ) ) ) || ( 'url' === $key && '' !== $value && ! wp_http_validate_url( $value ) ) ) {
				return $this->pcov_error( 'pcov_guest_corrupt', 503 ); }
		}
		$identity_digest = isset( $row['identity']['email'] ) ? hash( 'sha256', strtolower( $row['identity']['email'] ) ) : '';
		if ( $identity_digest !== $row['email_digest'] || ( null !== $row['progress'] && ! $this->pcov_progress_shape( $row['progress'] ) ) ) {
			return $this->pcov_error( 'pcov_guest_corrupt', 503 ); }
		unset( $row['identity_json'], $row['progress_json'] );
		return $row;
	}


	/**
	 * Checks finite nonauthoritative progress metadata before persistence or restoration.
	 *
	 * @since 0.1.0
	 * @param array $progress Candidate typed progress envelope.
	 * @return bool Whether the finite shape is valid.
	 */
	private function pcov_progress_shape( array $progress ): bool {
		if ( count( $progress ) !== 4 || array_diff( array_keys( $progress ), array( 'target', 'placement_key', 'step', 'input' ) ) || ! is_array( $progress['target'] ?? null ) || ! is_string( $progress['placement_key'] ?? null ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $progress['placement_key'] ) || ! is_int( $progress['step'] ?? null ) || $progress['step'] < 0 || $progress['step'] > 1000 || ! is_array( $progress['input'] ?? null ) || count( $progress['input'] ) !== 2 || array_diff( array_keys( $progress['input'] ), array( 'values', 'clear_fields' ) ) || ! is_array( $progress['input']['values'] ?? null ) || ! is_array( $progress['input']['clear_fields'] ?? null ) || ! array_is_list( $progress['input']['clear_fields'] ) ) {
			return false; }
		$target = $progress['target'];
		if ( count( $target ) !== 4 || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || 'post' !== ( $target['kind'] ?? null ) || ! is_string( $target['type'] ?? null ) || 1 !== preg_match( '/^[a-z0-9_-]{1,20}$/D', $target['type'] ) || ! array_key_exists( 'id', $target ) || ! array_key_exists( 'revision', $target ) || ( null === $target['id'] ? null !== $target['revision'] : ( ! $this->pcov_id( $target['id'] ) || ! $this->pcov_id( $target['revision'] ) ) ) ) {
			return false; }
		foreach ( $progress['input']['clear_fields'] as $id ) {
			if ( ! is_string( $id ) || strlen( $id ) > 100 ) {
				return false; }
		}
		return true;
	}

	/**
	 * Reads back a successful revision change without claiming an absent write.
	 *
	 * @since 0.1.0
	 * @param int|bool $changed Actual database result.
	 * @param int      $scope_id Updated scope.
	 * @return array|\WP_Error Public scope or conflict/storage error.
	 */
	private function pcov_after_change( int|bool $changed, int $scope_id ): array|\WP_Error {
		if ( false === $changed ) {
			return $this->pcov_error( 'pcov_guest_storage', 503 ); }
		if ( 1 !== $changed ) {
			return $this->pcov_error( 'pcov_guest_conflict', 409 ); }
		$scope = $this->pcov_read_private_scope( $scope_id );
		return is_wp_error( $scope ) ? $scope : ( null === $scope ? $this->pcov_error( 'pcov_guest_storage', 503 ) : $this->pcov_public( $scope ) );
	}

	/**
	 * Checks positive JSON-safe integer identity without coercion.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate integer.
	 * @return bool Whether the identifier is valid.
	 */
	private function pcov_id( mixed $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= 9007199254740991; }
	/**
	 * Checks a lowercase SHA256 digest, never a raw handle.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate digest.
	 * @return bool Whether the digest is valid.
	 */
	private function pcov_digest( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ); }
	/**
	 * Checks exact UTC SQL timestamps without normalization.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate timestamp.
	 * @return bool Whether the timestamp is canonical.
	 */
	private function pcov_date( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) && gmdate( 'Y-m-d H:i:s', (int) strtotime( $value . ' UTC' ) ) === $value; }
	/**
	 * Checks an actual future timestamp within a bounded retention window.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate timestamp.
	 * @param int   $maximum Maximum seconds from now.
	 * @return bool Whether the timestamp is eligible.
	 */
	private function pcov_future( mixed $value, int $maximum ): bool {
		return $this->pcov_date( $value ) && strtotime( $value . ' UTC' ) > time() && strtotime( $value . ' UTC' ) <= time() + $maximum; }
	/**
	 * Produces a safe error without SQL, identity or token disclosure.
	 *
	 * @since 0.1.0
	 * @param string $code Finite internal error code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe refusal.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This guest submission is unavailable or changed. Reload the form before continuing.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		); }
}
