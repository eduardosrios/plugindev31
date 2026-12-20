<?php
/**
 * Provides owner-only read-first reconciliation of an interrupted content writer.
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
 * Provides owner-only read-first reconciliation of an interrupted content writer.
 *
 * @since 0.1.0
 */
final class Pcov_Content_Reconciliation {
	/**
	 * Current same-request native actor issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;

	/**
	 * Authoritative current saved form compiler.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;

	/**
	 * Fresh object and field authorization.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;

	/**
	 * Actual native snapshot and atomic release adapter.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressContentReconciliation
	 */
	private Pcov_WordPressContentReconciliation $pcov_storage;

	/**
	 * Concrete current configured-owner policy callback.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_is_owner;

	/**
	 * Binds actual request authority, saved forms, current policy and native reconciliation.
	 *
	 * @since 0.1.0
	 * @param Pcov_ActorResolver                  $actors Same-request native actor issuer.
	 * @param Pcov_FormService                    $forms Authoritative saved form service.
	 * @param Pcov_Policy                         $policy Current object and field policy.
	 * @param Pcov_WordPressContentReconciliation $storage Actual native snapshot and transactional release adapter.
	 * @param callable                            $is_owner Concrete current policy owner check; receives the issued actor.
	 */
	public function __construct( Pcov_ActorResolver $actors, Pcov_FormService $forms, Pcov_Policy $policy, Pcov_WordPressContentReconciliation $storage, callable $is_owner ) {
		$this->pcov_actors   = $actors;
		$this->pcov_forms    = $forms;
		$this->pcov_policy   = $policy;
		$this->pcov_storage  = $storage;
		$this->pcov_is_owner = \Closure::fromCallable( $is_owner );
	}

	/**
	 * Requires owner access before reading and issuing an unchanged-facts confirmation.
	 *
	 * @since 0.1.0
	 * @param array  $actor Actual current request actor.
	 * @param int    $post_id Existing interrupted content identifier.
	 * @param string $original_id Original uncertain operation key.
	 * @return array|\WP_Error Owner-facing current facts and session-bound inspection reference.
	 */
	public function pcov_inspect( array $actor, int $post_id, string $original_id ): array|\WP_Error {
		$owner = $this->pcov_owner( $actor );
		if ( is_wp_error( $owner ) ) {
			return $owner;
		}
		$snapshot = $this->pcov_storage->pcov_inspect( $post_id, $original_id );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}
		$permission = $this->pcov_authorize( $actor, $snapshot['target'], $snapshot['form_id'], $snapshot['form_revision'] );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$inspection          = array(
			'post_id'           => $post_id,
			'post_type'         => $snapshot['target']['type'],
			'post_revision'     => $snapshot['target']['revision'],
			'form_id'           => $snapshot['form_id'],
			'form_revision'     => $snapshot['form_revision'],
			'original_id'       => $original_id,
			'original_revision' => $snapshot['original_revision'],
			'digest'            => $snapshot['digest'],
			'operation_id'      => wp_generate_uuid4(),
			'expires_at'        => time() + 900,
		);
		$inspection['proof'] = $this->pcov_proof( $actor, $inspection );
		return array(
			'inspection'    => $inspection,
			'original'      => array(
				'operation_id' => $original_id,
				'operation'    => $snapshot['original_operation'],
				'actor'        => $snapshot['original_actor'],
				'state'        => 'needs_reconciliation',
				'revision'     => $snapshot['original_revision'],
			),
			'resource'      => $snapshot['target'],
			'form_id'       => $snapshot['form_id'],
			'form_revision' => $snapshot['form_revision'],
			'current'       => $snapshot['summary'],
		);
	}

	/**
	 * Confirms inspected facts and keeps current records without replaying the interrupted command.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual current request actor.
	 * @param array $inspection Exact previously issued fixed inspection reference.
	 * @return array|\WP_Error Separate durable keep-current result or refusal.
	 */
	public function pcov_keep_current( array $actor, array $inspection ): array|\WP_Error {
		$owner = $this->pcov_owner( $actor );
		if ( is_wp_error( $owner ) ) {
			return $owner;
		}
		$keys = array( 'post_id', 'post_type', 'post_revision', 'form_id', 'form_revision', 'original_id', 'original_revision', 'digest', 'operation_id', 'expires_at', 'proof' );
		if ( array_diff( $keys, array_keys( $inspection ) ) || array_diff( array_keys( $inspection ), $keys ) ) {
			return self::pcov_error( 'pcov_reconciliation_invalid', 400 );
		}
		foreach ( array( 'post_id', 'post_revision', 'form_id', 'form_revision', 'original_revision', 'expires_at' ) as $key ) {
			if ( ! is_int( $inspection[ $key ] ) || $inspection[ $key ] < 1 || $inspection[ $key ] > 9007199254740991 ) {
				return self::pcov_error( 'pcov_reconciliation_invalid', 400 );
			}
		}
		if (
			! is_string( $inspection['post_type'] ) || 1 !== preg_match( '/\A[a-z0-9_-]{1,20}\z/D', $inspection['post_type'] ) ||
			! is_string( $inspection['original_id'] ) || 1 !== preg_match( '/\A[A-Za-z0-9_-]{16,64}\z/D', $inspection['original_id'] ) ||
			! is_string( $inspection['operation_id'] ) || 1 !== preg_match( '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $inspection['operation_id'] ) ||
			$inspection['operation_id'] === $inspection['original_id'] ||
			! is_string( $inspection['digest'] ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/D', $inspection['digest'] ) ||
			! is_string( $inspection['proof'] ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/D', $inspection['proof'] ) ||
			$inspection['expires_at'] < time() || $inspection['expires_at'] > time() + 900 ||
			! hash_equals( $this->pcov_proof( $actor, $inspection ), $inspection['proof'] )
		) {
			return self::pcov_error( 'pcov_reconciliation_confirmation', 403 );
		}
		$target     = array(
			'kind'     => 'post',
			'id'       => $inspection['post_id'],
			'type'     => $inspection['post_type'],
			'revision' => $inspection['post_revision'],
		);
		$permission = $this->pcov_authorize( $actor, $target, $inspection['form_id'], $inspection['form_revision'] );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return $this->pcov_storage->pcov_keep_current(
			$actor,
			$inspection,
			function ( ?array $snapshot ) use ( $actor, $target, $inspection ): true|\WP_Error {
				if ( null !== $snapshot && ( $snapshot['target'] !== $target || $snapshot['form_id'] !== $inspection['form_id'] || $snapshot['form_revision'] !== $inspection['form_revision'] ) ) {
					return self::pcov_error( 'pcov_reconciliation_changed', 409 );
				}
				return $this->pcov_authorize( $actor, $target, $inspection['form_id'], $inspection['form_revision'] );
			}
		);
	}

	/**
	 * Rechecks the real logged-in session and concrete configured owner policy.
	 *
	 * @since 0.1.0
	 * @param array $actor Same-request issued actor.
	 * @return true|\WP_Error Current owner authorization or refusal.
	 */
	private function pcov_owner( array $actor ): true|\WP_Error {
		$current = $this->pcov_actors->pcov_current_user();
		if (
			is_wp_error( $current ) || 'user' !== ( $actor['kind'] ?? null ) ||
			( $actor['key'] ?? null ) !== ( $current['key'] ?? null ) ||
			! is_int( $actor['user_id'] ?? null ) || get_current_user_id() !== $actor['user_id'] ||
			( $current['user_id'] ?? null ) !== $actor['user_id'] ||
			'' === wp_get_session_token()
		) {
			return self::pcov_error( 'pcov_reconciliation_forbidden', 403 );
		}
		clean_user_cache( $actor['user_id'] );
		wp_cache_delete( 'pcov_settings_access', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( true !== call_user_func( $this->pcov_is_owner, $actor ) ) {
			return self::pcov_error( 'pcov_reconciliation_forbidden', 403 );
		}
		return true;
	}

	/**
	 * Reloads current form and native object permissions before inspection or any release.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner actor.
	 * @param array $target Exact current native content target.
	 * @param int   $form_id Actual persisted form binding.
	 * @param int   $form_revision Exact current saved form revision.
	 * @return true|\WP_Error Current permission or refusal.
	 */
	private function pcov_authorize( array $actor, array $target, int $form_id, int $form_revision ): true|\WP_Error {
		$owner = $this->pcov_owner( $actor );
		if ( is_wp_error( $owner ) ) {
			return $owner;
		}
		clean_post_cache( $target['id'] );
		clean_post_cache( $form_id );
		wp_cache_delete( 'pcov_revision_post_' . $target['id'], 'options' );
		$post = get_post( $target['id'] );
		if ( ! $post instanceof \WP_Post || $post->post_type !== $target['type'] || ! user_can( $actor['user_id'], 'read_post', $target['id'] ) || ! user_can( $actor['user_id'], 'edit_post', $target['id'] ) ) {
			return self::pcov_error( 'pcov_reconciliation_forbidden', 403 );
		}
		$form = $this->pcov_forms->pcov_load( $form_id, $form_revision );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( 'enabled' !== $form['status'] || 'post' !== $form['target']['kind'] || $form['target']['type'] !== $target['type'] ) {
			return self::pcov_error( 'pcov_reconciliation_form', 409 );
		}
		$context = array(
			'form'      => $form,
			'mode'      => 'final',
			'field_ids' => array_column( $form['schema']['fields'], 'id' ),
		);
		foreach ( array( 'pcov_content_read', 'pcov_content_edit' ) as $operation ) {
			$decision = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
			if ( is_wp_error( $decision ) ) {
				return $decision;
			}
			if ( ( $decision['operation'] ?? null ) !== $operation || ( $decision['actor_key'] ?? null ) !== $actor['key'] || ( $decision['target'] ?? null ) !== $target || ( $decision['form_revision'] ?? null ) !== $form_revision || ! is_array( $decision['allowed_fields'] ?? null ) ) {
				return self::pcov_error( 'pcov_reconciliation_forbidden', 403 );
			}
		}
		return true;
	}

	/**
	 * Binds exact read-first facts to this owner, native session and audit operation.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued owner actor.
	 * @param array $inspection Fixed inspection scalars.
	 * @return string Nonpersistent inspection confirmation MAC.
	 */
	private function pcov_proof( array $actor, array $inspection ): string {
		$facts = array();
		foreach ( array( 'post_id', 'post_type', 'post_revision', 'form_id', 'form_revision', 'original_id', 'original_revision', 'digest', 'operation_id', 'expires_at' ) as $key ) {
			$facts[ $key ] = $inspection[ $key ];
		}
		return hash_hmac( 'sha256', (string) wp_json_encode( array( $actor['key'], $actor['user_id'], wp_get_session_token(), $facts ) ), wp_salt( 'nonce' ) );
	}

	/**
	 * Produces a finite safe authorization or confirmation refusal.
	 *
	 * @since 0.1.0
	 * @param string $code Finite domain error code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe domain error.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'Inspect the interrupted save again before keeping its current content. Current owner and content permissions are required.', 'portalcove' ),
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
