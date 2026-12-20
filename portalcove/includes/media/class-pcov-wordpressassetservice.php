<?php
/**
 * Authorizes private asset staging, streaming and deliberate native content promotion.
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
 * Authorizes private asset staging, streaming and deliberate native content promotion.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressAssetService implements Pcov_AssetService {
	/**
	 * Current request policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;

	/**
	 * Trusted saved forms.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;

	/**
	 * Private asset storage.
	 *
	 * @var Pcov_AssetRepository
	 */
	private Pcov_AssetRepository $pcov_assets;

	/**
	 * Durable mutation receipts.
	 *
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;

	/**
	 * Short-lived server-derived creation facts.
	 *
	 * @var ?array
	 */
	private ?array $pcov_begin_facts = null;

	/**
	 * Current domain resource facts reader.
	 *
	 * @var callable|null
	 */
	private $pcov_bound_reader = null;


	/**
	 * Receives explicit policy, saved-form, private-storage and operation-journal dependencies.
	 *
	 * @since 0.1.0
	 * @param Pcov_Policy              $policy Current-request policy authority.
	 * @param Pcov_FormService         $forms Saved form loader and validator.
	 * @param Pcov_AssetRepository     $assets Private metadata and chunk repository.
	 * @param Pcov_OperationRepository $operations Mutation receipt repository.
	 */
	public function __construct( Pcov_Policy $policy, Pcov_FormService $forms, Pcov_AssetRepository $assets, Pcov_OperationRepository $operations ) {
		$this->pcov_policy     = $policy;
		$this->pcov_forms      = $forms;
		$this->pcov_assets     = $assets;
		$this->pcov_operations = $operations;
	}

	/**
	 * Wires the finite current-domain facts reader for message, document and other bound resources.
	 *
	 * @since 0.1.0
	 * @param callable $reader Callback(operation,target,actor) returning persisted authorized domain facts or WP_Error.
	 * @return void No external effects.
	 */
	public function pcov_set_bound_resource_reader( callable $reader ): void {
		$this->pcov_bound_reader = $reader;
	}

	/**
	 * Provides only persisted asset ownership and freshly authorized bound-resource facts to policy.
	 *
	 * @since 0.1.0
	 * @param string $operation Registered asset operation.
	 * @param array  $target Current private asset target.
	 * @param array  $actor Current request-issued actor.
	 * @return array|\WP_Error Finite authorization facts without bytes or URLs.
	 */
	public function pcov_policy_facts( string $operation, array $target, array $actor ): array|\WP_Error {
		$allowed = array( 'pcov_asset_begin', 'pcov_asset_write_chunk', 'pcov_asset_complete', 'pcov_asset_resolve', 'pcov_asset_bind', 'pcov_asset_read', 'pcov_asset_remove', 'pcov_asset_promote' );
		if ( 'asset' !== ( $target['kind'] ?? null ) || ! in_array( $operation, $allowed, true ) ) {
			return $this->pcov_error( 'pcov_asset_forbidden', 403 ); }
		if ( null === ( $target['id'] ?? null ) ) {
			return null !== $this->pcov_begin_facts && in_array( $operation, $this->pcov_begin_facts['allowed_operations'], true ) && ( $this->pcov_begin_facts['owner_key'] ?? null ) === ( $actor['key'] ?? null ) ? $this->pcov_begin_facts : $this->pcov_error( 'pcov_asset_forbidden', 403 ); }
		if ( ! is_int( $target['id'] ) ) {
			return $this->pcov_error( 'pcov_asset_reference', 400 ); }
		$asset = $this->pcov_assets->pcov_read_asset( $target['id'] );
		if ( is_wp_error( $asset ) || null === $asset ) {
			return is_wp_error( $asset ) ? $asset : $this->pcov_error( 'pcov_asset_missing', 404 ); }
		$facts = array(
			'resource_id'        => $asset['asset']['id'],
			'revision'           => $asset['asset']['revision'],
			'allowed_operations' => $allowed,
			'owner_user_id'      => $asset['owner_user_id'],
			'guest_scope_id'     => $asset['guest_scope_id'],
			'form_id'            => $asset['form_id'],
			'form_revision'      => $asset['form_revision'],
			'field_id'           => $asset['field_id'],
			'intended_target'    => $asset['intended_target'],
			'bound_target'       => $asset['bound_target'],
		);
		if ( null !== $asset['bound_target'] ) {
			$bound = $this->pcov_bound_facts( $actor, $asset['bound_target'], false );
			if ( ! is_wp_error( $bound ) ) {
				if ( isset( $bound['participant_user_ids'] ) && is_array( $bound['participant_user_ids'] ) ) {
					$facts['participant_user_ids'] = $bound['participant_user_ids'];
				} if ( true === ( $bound['authorized'] ?? false ) && is_int( $actor['user_id'] ?? null ) ) {
					$facts['authorized_user_ids'] = array( $actor['user_id'] ); }
			}
		}
		return $facts;
	}

	/**
	 * Checks current concrete resource authority without treating an administrator as a private-file participant.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $target Bound resource.
	 * @param bool  $writing Whether this is an upload/binding action.
	 * @param array $context Current saved form context when required.
	 * @return array|\WP_Error Actual current domain authorization facts.
	 */
	private function pcov_bound_facts( array $actor, array $target, bool $writing, array $context = array() ): array|\WP_Error {
		if ( 'post' === ( $target['kind'] ?? null ) ) {
			$operation = $writing ? ( null === ( $target['id'] ?? null ) ? 'pcov_content_create' : 'pcov_content_edit' ) : 'pcov_content_read';
			$decision  = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
			return is_wp_error( $decision ) ? $decision : array( 'authorized' => true ); }
		if ( 'user' === ( $target['kind'] ?? null ) ) {
			if ( 'user' !== ( $target['type'] ?? null ) || ! array_key_exists( 'id', $target ) || ! array_key_exists( 'revision', $target ) ||
				( null === $target['id'] && null !== $target['revision'] ) ||
				( null !== $target['id'] && ( ! is_int( $target['id'] ) || $target['id'] < 1 || $target['id'] > 9007199254740991 || ! is_int( $target['revision'] ) || $target['revision'] < 1 || ! get_userdata( $target['id'] ) ) )
			) {
				return $this->pcov_error( 'pcov_asset_binding', 400 );
			}
			$operation = 'pcov_account_register';
			if ( null !== $target['id'] ) {
				$self      = ( $actor['user_id'] ?? null ) === $target['id'];
				$operation = $self ? ( $writing ? 'pcov_profile_edit' : 'pcov_profile_read' ) : 'pcov_user_edit';
			}
			$context['field_context'] = $this->pcov_field_context( $target, $context['form'] ?? array(), $actor, $context );
			$decision                 = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
			return is_wp_error( $decision ) ? $decision : array( 'authorized' => true );
		}
		if ( null === $this->pcov_bound_reader ) {
			return $this->pcov_error( 'pcov_asset_resource_unavailable', 503 ); }
		$facts = call_user_func( $this->pcov_bound_reader, $writing ? 'pcov_asset_bind' : 'pcov_asset_read', $target, $actor );
		return is_wp_error( $facts ) ? $facts : ( is_array( $facts ) && true === ( $facts['authorized'] ?? false ) ? $facts : $this->pcov_error( 'pcov_asset_forbidden', 403 ) );
	}

	/**
	 * Reloads the saved revision and locates one actual media or signature field.
	 *
	 * @since 0.1.0
	 * @param array  $form Claimed trusted envelope to reload.
	 * @param string $field_id Saved field ID.
	 * @return array|\WP_Error Current form and field.
	 */
	private function pcov_form_field( array $form, string $field_id ): array|\WP_Error {
		if ( ! is_int( $form['form_id'] ?? null ) || ! is_int( $form['revision'] ?? null ) ) {
			return $this->pcov_error( 'pcov_asset_form', 400 ); }
		$current = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$fields = $current['schema']['fields'] ?? array();
		while ( $fields ) {
			$field = array_shift( $fields );
			if ( ! is_array( $field ) ) {
				return $this->pcov_error( 'pcov_asset_form', 400 );
			} if ( ( $field['id'] ?? null ) === $field_id ) {
				if ( ! in_array( $field['type'] ?? null, array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'rich_text', 'teeny' ), true ) ) {
					return $this->pcov_error( 'pcov_asset_field', 400 );
				}
				if ( in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) && true !== ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) ) {
					return $this->pcov_error( 'pcov_asset_field', 403 ); }
				return array(
					'form'  => $current,
					'field' => $field,
				);
			} $children = $field['options']['repeat']['children'] ?? $field['options']['table']['columns'] ?? array();
			foreach ( $children as $child ) {
				$fields[] = $child; }
		}
		return $this->pcov_error( 'pcov_asset_field', 400 );
	}

	/**
	 * Rechecks asset permission using current persisted binding and current saved form revision.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param string $operation Fixed asset operation.
	 * @param array  $descriptor Current internal descriptor.
	 * @param array  $context Current server context.
	 * @return array|\WP_Error Policy decision or denial.
	 */
	private function pcov_decide( array $actor, string $operation, array $descriptor, array $context ): array|\WP_Error {
		$current_form = $this->pcov_forms->pcov_load( $descriptor['form_id'], null === $descriptor['bound_target'] ? $descriptor['form_revision'] : null );
		if ( is_wp_error( $current_form ) ) {
			return $current_form;
		} $loaded = $this->pcov_form_field( $current_form, $descriptor['field_id'] );
		if ( is_wp_error( $loaded ) ) {
			return $loaded; }
		$context['form']          = $loaded['form'];
		$context['field_ids']     = array( $descriptor['field_id'] );
		$context['field_context'] = $this->pcov_field_context( $descriptor['intended_target'], $loaded['form'], $actor, $context );
		$decision                 = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'asset',
				'id'       => $descriptor['asset']['id'],
				'type'     => null,
				'revision' => $descriptor['asset']['revision'],
			),
			$context
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		return in_array( $descriptor['field_id'], $decision['allowed_fields'] ?? array(), true ) ? $decision : $this->pcov_error( 'pcov_asset_forbidden', 403 );
	}

	/**
	 * Derives a finite saved field context from the actual target.
	 *
	 * @since 0.1.0
	 * @param array $target Actual intended or bound target.
	 * @param array $form Saved workflow.
	 * @param array $actor Current actor for self or delegated user field context.
	 * @param array $context Trusted native context or empty frontend context.
	 * @return string Existing finite visibility context.
	 */
	private function pcov_field_context( array $target, array $form, array $actor = array(), array $context = array() ): string {
		if ( $this->pcov_native_profile_context( $actor, $target, $context ) ) {
			return 'backend_profile'; }
		if ( 'post' === ( $target['kind'] ?? null ) ) {
			return null === ( $target['id'] ?? null ) ? 'post_create' : 'post_edit'; }
		if ( 'user' === ( $target['kind'] ?? null ) ) {
			return null === ( $target['id'] ?? null ) ? 'registration' : ( ( $actor['user_id'] ?? null ) === $target['id'] ? 'profile_edit' : 'delegated_user_edit' ); }
		if ( 'term' === ( $target['kind'] ?? null ) ) {
			return null === ( $target['id'] ?? null ) ? 'term_create' : 'term_edit'; }
		return $form['workflow']['field_context'] ?? '';
	}

	/**
	 * Begins a private upload only under a saved enabled media field and current resource authority.
	 *
	 * @since 0.1.0
	 * @param array $actor Current request actor.
	 * @param array $form Saved form identity.
	 * @param array $target Server-resolved intended resource.
	 * @param array $metadata Filename, exact byte count, declared MIME and saved field ID.
	 * @param array $context Server-issued mutation context.
	 * @return array|\WP_Error Private staging receipt.
	 */
	public function pcov_begin( array $actor, array $form, array $target, array $metadata, array $context ): array|\WP_Error {
		return $this->pcov_begin_upload( $actor, $form, $target, $metadata, $context, null );
	}

	/**
	 * Creates staging with server-derived limits; signature purpose is available only to rasterized capture.
	 *
	 * @since 0.1.0
	 * @param array      $actor Current actor.
	 * @param array      $form Saved form.
	 * @param array      $target Intended resource.
	 * @param array      $metadata Finite upload metadata.
	 * @param array      $context Mutation context.
	 * @param array|null $signature Internal trusted signature dimensions.
	 * @param array|null $crop_source Actual authorized unbound private crop source, never request metadata.
	 * @return array|\WP_Error Staging receipt or safe denial.
	 */
	private function pcov_begin_upload( array $actor, array $form, array $target, array $metadata, array $context, ?array $signature, ?array $crop_source = null ): array|\WP_Error {
		if ( array_diff( array_keys( $metadata ), array( 'field_id', 'filename', 'expected_bytes', 'mime' ) ) || ! is_string( $metadata['field_id'] ?? null ) || ! is_string( $metadata['filename'] ?? null ) || ! is_int( $metadata['expected_bytes'] ?? null ) || ! is_string( $metadata['mime'] ?? null ) || ! isset( $actor['key'] ) || ! is_string( $actor['key'] ) ) {
			return $this->pcov_error( 'pcov_asset_metadata', 400 ); }
		$loaded = $this->pcov_form_field( $form, $metadata['field_id'] );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		} $form = $loaded['form'];
		$field  = $loaded['field'];
		if ( true === ( $field['read_only'] ?? false ) || ( 'signature' === $field['type'] ) !== ( null !== $signature ) || ( $form['target']['kind'] ?? null ) !== ( $target['kind'] ?? null ) || ( null !== ( $form['target']['type'] ?? null ) && ( $target['type'] ?? null ) !== $form['target']['type'] ) ) {
			return $this->pcov_error( 'pcov_asset_field', 403 ); }
		$context['form']          = $form;
		$context['field_ids']     = array( $field['id'] );
		$context['field_context'] = $this->pcov_field_context( $target, $form, $actor, $context );
		$bound                    = $this->pcov_bound_facts( $actor, $target, true, $context );
		if ( is_wp_error( $bound ) ) {
			return $bound; }
		$this->pcov_begin_facts = array(
			'owner_key'          => $actor['key'],
			'owner_user_id'      => $actor['user_id'] ?? null,
			'guest_scope_id'     => 'guest' === ( $actor['kind'] ?? null ) ? ( $actor['authority_id'] ?? null ) : null,
			'form_id'            => $form['form_id'],
			'form_revision'      => $form['revision'],
			'allowed_operations' => array( 'pcov_asset_begin' ),
		);
		try {
			$decision = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_asset_begin',
				array(
					'kind'     => 'asset',
					'id'       => null,
					'type'     => null,
					'revision' => null,
				),
				$context
			);
		} finally {
			$this->pcov_begin_facts = null; }
		if ( is_wp_error( $decision ) ) {
			return $decision;
		} if ( ! in_array( $field['id'], $decision['allowed_fields'] ?? array(), true ) ) {
			return $this->pcov_error( 'pcov_asset_forbidden', 403 ); }
		$limits = $this->pcov_limits( $field, $signature );
		if ( is_wp_error( $limits ) ) {
			return $limits; }
		$filename = sanitize_file_name( $metadata['filename'] );
		if ( '' === $metadata['mime'] || 'application/octet-stream' === $metadata['mime'] ) {
			$extension        = wp_check_filetype( $filename, get_allowed_mime_types() );
			$metadata['mime'] = is_string( $extension['type'] ?? null ) ? $extension['type'] : ''; }
		if ( '' === $filename || strlen( $filename ) > 255 || $metadata['expected_bytes'] < 1 || $metadata['expected_bytes'] > $limits['max_bytes'] || ! in_array( $metadata['mime'], $limits['allowed_mimes'], true ) ) {
			return $this->pcov_error( 'pcov_asset_limits', 413 ); }
		if ( null !== $crop_source ) {
			$limits['crop_source'] = $crop_source; }
		$context['operation'] = 'pcov_asset_begin';
		$intent               = array(
			'form_id'        => $form['form_id'],
			'form_revision'  => $form['revision'],
			'field_id'       => $field['id'],
			'filename'       => $filename,
			'expected_bytes' => $metadata['expected_bytes'],
			'mime'           => $metadata['mime'],
			'purpose'        => null === $signature ? 'upload' : 'signature',
			'crop_source'    => $crop_source,
		);
		$claim                = $this->pcov_operations->pcov_claim_operation( $actor, $context, $target, $intent );
		if ( is_wp_error( $claim ) ) {
			return $claim;
		} if ( 'completed' === $claim['state'] ) {
			return $claim['result']; }
		$record  = array(
			'owner_key'      => $actor['key'],
			'owner_user_id'  => $actor['user_id'] ?? null,
			'guest_scope_id' => 'guest' === ( $actor['kind'] ?? null ) ? ( $actor['authority_id'] ?? null ) : null,
			'form_id'        => $form['form_id'],
			'form_revision'  => $form['revision'],
			'field_id'       => $field['id'],
			'purpose'        => $intent['purpose'],
			'target'         => $target,
			'filename'       => $filename,
			'expected_bytes' => $metadata['expected_bytes'],
			'mime'           => $metadata['mime'],
			'metadata'       => $limits,
			'operation_key'  => $claim['operation_id'],
			'expires_at'     => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
		);
		$created = $this->pcov_assets->pcov_insert_asset( $record );
		if ( is_wp_error( $created ) ) {
			return $this->pcov_fail_claim( $claim, $created ); }
		return $this->pcov_finish(
			$claim,
			'created',
			$created,
			array(
				'asset'  => $this->pcov_public_descriptor( $created ),
				'limits' => $created['metadata'],
			)
		);
	}

	/**
	 * Intersects saved field constraints with real site MIME and upload limits.
	 *
	 * @since 0.1.0
	 * @param array      $field Saved media or signature field.
	 * @param array|null $signature Trusted signature capture dimensions.
	 * @return array|\WP_Error Finite limits used again against actual completed bytes.
	 */
	private function pcov_limits( array $field, ?array $signature = null ): array|\WP_Error {
		$options = $field['options'][ $field['type'] ] ?? array();
		$allowed = $options['allowed_mime'] ?? array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf', 'text/plain', 'audio/mpeg', 'video/mp4' );
		$allowed = array_values( array_intersect( $allowed, array_values( get_allowed_mime_types() ) ) );
		$prefix  = in_array( $field['type'], array( 'image', 'avatar', 'profile_photo', 'cover_photo' ), true ) ? 'image/' : ( in_array( $field['type'], array( 'audio', 'video' ), true ) ? $field['type'] . '/' : null );
		$allowed = array_values(
			array_filter(
				$allowed,
				static function ( $mime ) use ( $prefix ): bool {
					return is_string( $mime ) && ! in_array( $mime, array( 'image/svg+xml', 'text/html', 'application/x-httpd-php', 'text/x-php', 'application/javascript', 'text/javascript' ), true ) && ( null === $prefix || str_starts_with( $mime, $prefix ) );
				}
			)
		);
		$site    = wp_max_upload_size();
		$maximum = min( 67108864, $site, $options['max_bytes'] ?? 67108864 );
		$items   = min( 100, $options['max_items'] ?? 100 );
		if ( in_array( $field['type'], array( 'image', 'avatar', 'profile_photo', 'cover_photo', 'signature' ), true ) ) {
			$items = 1; }
		if ( null !== $signature ) {
			$allowed = in_array( 'image/png', array_values( get_allowed_mime_types() ), true ) ? array( 'image/png' ) : array();
			$maximum = min( $site, 2097152 ); }
		if ( ! $allowed || $maximum < 1 || $items < 1 ) {
			return $this->pcov_error( 'pcov_asset_unavailable', 503 ); }
		$limits = array(
			'allowed_mimes' => $allowed,
			'max_bytes'     => $maximum,
			'max_items'     => $items,
			'max_width'     => min( 8192, $options['max_width'] ?? 8192 ),
			'max_height'    => min( 8192, $options['max_height'] ?? 8192 ),
			'min_width'     => $options['min_width'] ?? 0,
			'min_height'    => $options['min_height'] ?? 0,
			'max_pixels'    => 16777216,
			'chunk_bytes'   => 65536,
		);
		if ( null !== $signature ) {
			$limits['signature_width']  = $signature['width'];
			$limits['signature_height'] = $signature['height']; }
		return $limits;
	}

	/**
	 * Writes one decoded bounded chunk after current ownership, form and revision checks.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $chunk AssetRef, zero-based index and decoded bytes.
	 * @param array $context Server-issued operation context.
	 * @return array|\WP_Error Updated staging receipt.
	 */
	public function pcov_put_chunk( array $actor, array $chunk, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $chunk ), array( 'asset', 'index', 'bytes' ) ) || ! is_array( $chunk['asset'] ?? null ) || ! is_int( $chunk['index'] ?? null ) || ! is_string( $chunk['bytes'] ?? null ) || strlen( $chunk['bytes'] ) > 65536 || '' === $chunk['bytes'] ) {
			return $this->pcov_error( 'pcov_asset_chunk', 400 ); }
		$asset = $this->pcov_private( $chunk['asset'], false );
		if ( is_wp_error( $asset ) ) {
			return $asset;
		} $decision = $this->pcov_decide( $actor, 'pcov_asset_write_chunk', $asset, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$context['operation'] = 'pcov_asset_write_chunk';
		$target               = $this->pcov_asset_target( $asset );
		$target['revision']   = $chunk['asset']['revision'];
		$claim                = $this->pcov_operations->pcov_claim_operation(
			$actor,
			$context,
			$target,
			array(
				'asset_id' => $asset['asset']['id'],
				'revision' => $chunk['asset']['revision'],
				'index'    => $chunk['index'],
				'bytes'    => strlen( $chunk['bytes'] ),
				'digest'   => hash( 'sha256', $chunk['bytes'] ),
			)
		);
		if ( is_wp_error( $claim ) ) {
			return $claim;
		} if ( 'completed' === $claim['state'] ) {
			return $claim['result']; }
		$result = $this->pcov_assets->pcov_write_chunk( $asset['asset']['id'], $chunk['index'], $chunk['bytes'], $chunk['asset']['revision'] ?? 0 );
		if ( is_wp_error( $result ) ) {
			return $this->pcov_fail_claim( $claim, $result ); }
		return $this->pcov_finish( $claim, 'updated', $result, array( 'asset' => $this->pcov_public_descriptor( $result ) ) );
	}

	/**
	 * Completes staging only after all actual bytes, MIME and image constraints pass.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $asset Current exact private AssetRef.
	 * @param array $context Server-issued operation context.
	 * @return array|\WP_Error Complete private asset receipt.
	 */
	public function pcov_complete( array $actor, array $asset, array $context ): array|\WP_Error {
		$descriptor = $this->pcov_private( $asset, false );
		if ( is_wp_error( $descriptor ) ) {
			return $descriptor;
		} $decision = $this->pcov_decide( $actor, 'pcov_asset_complete', $descriptor, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$context['operation'] = 'pcov_asset_complete';
		$claim                = $this->pcov_operations->pcov_claim_operation(
			$actor,
			$context,
			array(
				'kind'     => 'asset',
				'id'       => $asset['id'],
				'type'     => null,
				'revision' => $asset['revision'],
			),
			array(
				'asset_id' => $asset['id'],
				'revision' => $asset['revision'],
			)
		);
		if ( is_wp_error( $claim ) ) {
			return $claim;
		} if ( 'completed' === $claim['state'] ) {
			return $claim['result']; }
		$result = $this->pcov_assets->pcov_finalize_asset( $asset['id'], $asset['revision'] ?? 0 );
		if ( is_wp_error( $result ) ) {
			return $this->pcov_fail_claim( $claim, $result ); }
		return $this->pcov_finish( $claim, 'updated', $result, array( 'asset' => $this->pcov_public_descriptor( $result ) ) );
	}

	/**
	 * Resolves actual allowed assets without exposing private storage locations.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form identity.
	 * @param array $target Current form destination.
	 * @param array $asset Finite AssetRef.
	 * @return array|\WP_Error Current authorized descriptor.
	 */
	public function pcov_resolve( array $actor, array $form, array $target, array $asset ): array|\WP_Error {
		return $this->pcov_resolve_context( $actor, $form, $target, $asset, array() );
	}
	/**
	 * Resolves a native profile asset after actual native authorization.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native actor.
	 * @param array $form Current saved form.
	 * @param array $target Current user target.
	 * @param array $asset Exact asset reference.
	 * @param array $context Actual native profile nonce context.
	 * @return array|\WP_Error Current authorized descriptor.
	 */
	public function pcov_resolve_backend( array $actor, array $form, array $target, array $asset, array $context ): array|\WP_Error {
		if ( ! $this->pcov_native_profile_context( $actor, $target, $context ) ) {
			return $this->pcov_error( 'pcov_asset_forbidden', 403 ); }
		return $this->pcov_resolve_context( $actor, $form, $target, $asset, $context );
	}

	/**
	 * Checks a native profile context without accepting a browser authority flag.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $target Actual user target.
	 * @param array $context Native nonce context.
	 * @return bool Whether native authority is current.
	 */
	private function pcov_native_profile_context( array $actor, array $target, array $context ): bool {
		return 'user' === ( $actor['kind'] ?? null ) && get_current_user_id() === ( $actor['user_id'] ?? null ) && 'user' === ( $target['kind'] ?? null ) && 'user' === ( $target['type'] ?? null ) && is_int( $target['id'] ?? null ) && $target['id'] > 0 && ( $context['native_profile'] ?? null ) === $target['id'] && is_string( $context['native_profile_nonce'] ?? null ) && user_can( $actor['user_id'], 'edit_user', $target['id'] ) && false !== wp_verify_nonce( $context['native_profile_nonce'], 'update-user_' . $target['id'] );
	}

	/**
	 * Resolves a reference using a current finite field context.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Exact target.
	 * @param array $asset Exact reference.
	 * @param array $context Trusted context.
	 * @return array|\WP_Error Current descriptor.
	 */
	private function pcov_resolve_context( array $actor, array $form, array $target, array $asset, array $context ): array|\WP_Error {

		if ( ! $this->pcov_reference( $asset ) ) {
			return $this->pcov_error( 'pcov_asset_reference', 400 ); }

		if ( 'user' === ( $target['kind'] ?? null ) ) {
			$current_form = $this->pcov_forms->pcov_load( $form['form_id'] ?? 0, $form['revision'] ?? null );
			if ( is_wp_error( $current_form ) ) {
				return $current_form;
			}
			if ( 'enabled' !== ( $current_form['status'] ?? null ) || 'user' !== ( $current_form['target']['kind'] ?? null ) || 'user' !== ( $current_form['target']['type'] ?? null ) ) {
				return $this->pcov_error( 'pcov_asset_form', 403 );
			}
			$form       = $current_form;
			$permission = $this->pcov_bound_facts( $actor, $target, false, array_merge( $context, array( 'form' => $form ) ) );
			if ( is_wp_error( $permission ) ) {
				return $permission;
			}
		}
		if ( 'attachment' === $asset['kind'] ) {
			return $this->pcov_attachment( $actor, $form, $target, $asset, $context ); }
		$descriptor = $this->pcov_private( $asset, false );
		if ( is_wp_error( $descriptor ) ) {
			return $descriptor; }
		if ( ( $form['form_id'] ?? null ) !== $descriptor['form_id'] || ( null === $descriptor['bound_target'] && ( $form['revision'] ?? null ) !== $descriptor['form_revision'] ) || ! in_array( $descriptor['state'], array( 'complete', 'bound', 'promoted' ), true ) || ( null !== $descriptor['expires_at'] && strtotime( $descriptor['expires_at'] ) <= time() ) ) {
			return $this->pcov_error( 'pcov_asset_scope', 403 ); }
		$bound    = $descriptor['bound_target'];
		$intended = $descriptor['intended_target'];
		if ( ( $target['kind'] ?? null ) !== $intended['kind'] || ( null !== $intended['type'] && ( $target['type'] ?? null ) !== $intended['type'] ) || ( null !== $intended['id'] && (string) ( $target['id'] ?? '' ) !== (string) $intended['id'] ) || ( null !== $asset['revision'] && $asset['revision'] !== $descriptor['asset']['revision'] && ( null === $bound || (string) ( $target['id'] ?? '' ) !== (string) $bound['id'] || $asset['revision'] > $descriptor['asset']['revision'] ) ) ) {
			return $this->pcov_error( 'pcov_asset_conflict', 409 ); }
		$decision = $this->pcov_decide( $actor, 'pcov_asset_resolve', $descriptor, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		if ( null !== $bound ) {
			$permission = $this->pcov_bound_facts( $actor, $bound, false, array_merge( $context, array( 'form' => $form ) ) );
			if ( is_wp_error( $permission ) && ( $actor['key'] ?? null ) !== $descriptor['owner_key'] ) {
				return $permission; }
		}
		return $this->pcov_public_descriptor( $descriptor );
	}

	/**
	 * Loads one finite private reference; mutation revisions are mandatory and exact.
	 *
	 * @since 0.1.0
	 * @param array $asset Candidate private reference.
	 * @param bool  $exact Whether the current positive revision is required.
	 * @return array|\WP_Error Internal persisted descriptor.
	 */
	private function pcov_private( array $asset, bool $exact ): array|\WP_Error {
		if ( ! $this->pcov_reference( $asset ) || 'private_asset' !== $asset['kind'] || ( $exact && null === $asset['revision'] ) ) {
			return $this->pcov_error( 'pcov_asset_reference', 400 ); }
		$descriptor = $this->pcov_assets->pcov_read_asset( $asset['id'] );
		if ( is_wp_error( $descriptor ) || null === $descriptor ) {
			return is_wp_error( $descriptor ) ? $descriptor : $this->pcov_error( 'pcov_asset_missing', 404 ); }
		return $exact && $descriptor['asset']['revision'] !== $asset['revision'] ? $this->pcov_error( 'pcov_asset_conflict', 409 ) : $descriptor;
	}

	/**
	 * Checks the exact shared AssetRef shape.
	 *
	 * @since 0.1.0
	 * @param array $asset Candidate reference.
	 * @return bool Whether the reference is structurally valid.
	 */
	private function pcov_reference( array $asset ): bool {
		return ! array_diff( array_keys( $asset ), array( 'kind', 'id', 'revision' ) ) && ! array_diff( array( 'kind', 'id', 'revision' ), array_keys( $asset ) ) && in_array( $asset['kind'], array( 'private_asset', 'attachment' ), true ) && is_int( $asset['id'] ) && $asset['id'] > 0 && $asset['id'] <= 9007199254740991 && ( null === $asset['revision'] || ( is_int( $asset['revision'] ) && $asset['revision'] > 0 && $asset['revision'] <= 9007199254740991 ) );
	}

	/**
	 * Builds the current policy target for a persisted asset.
	 *
	 * @since 0.1.0
	 * @param array $descriptor Current internal descriptor.
	 * @return array Shared target envelope.
	 */
	private function pcov_asset_target( array $descriptor ): array {
		return array(
			'kind'     => 'asset',
			'id'       => $descriptor['asset']['id'],
			'type'     => null,
			'revision' => $descriptor['asset']['revision'],
		);
	}

	/**
	 * Reads actual native attachment metadata after native object policy and saved library scope.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Current form destination.
	 * @param array $asset Native attachment reference.
	 * @param array $context Trusted native context or empty frontend context.
	 * @return array|\WP_Error Authorized native descriptor without a private URL.
	 */
	private function pcov_attachment( array $actor, array $form, array $target, array $asset, array $context = array() ): array|\WP_Error {
		$attachment = get_post( $asset['id'] );
		if ( ! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type ) {
			return $this->pcov_error( 'pcov_asset_missing', 404 ); }
		$current = $this->pcov_forms->pcov_load( $form['form_id'] ?? 0, $form['revision'] ?? null );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_content_read',
			array(
				'kind'     => 'post',
				'id'       => $asset['id'],
				'type'     => 'attachment',
				'revision' => $asset['revision'],
			),
			array(
				'form'                 => $current,
				'field_context'        => $this->pcov_field_context( $target, $current, $actor, $context ),
				'native_profile'       => $context['native_profile'] ?? null,
				'native_profile_nonce' => $context['native_profile_nonce'] ?? null,
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$eligible = false;
		$fields   = $current['schema']['fields'] ?? array();
		while ( $fields ) {
			$field = array_shift( $fields );
			if ( ! is_array( $field ) ) {
				continue;
			} if ( in_array( $field['id'] ?? null, $decision['allowed_fields'] ?? array(), true ) && in_array( $field['type'] ?? null, array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'rich_text', 'teeny' ), true ) && ( ! in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) || true === ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) ) && ( 'policy_selected' === ( $field['options'][ $field['type'] ]['library_scope'] ?? 'own' ) || ( $actor['user_id'] ?? null ) === (int) $attachment->post_author ) ) {
				$eligible = true;
			} foreach ( $field['options']['repeat']['children'] ?? $field['options']['table']['columns'] ?? array() as $child ) {
				$fields[] = $child; }
		}
		if ( ! $eligible ) {
			return $this->pcov_error( 'pcov_asset_forbidden', 403 ); }
		$path = get_attached_file( $asset['id'], true );
		if ( ! is_string( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return $this->pcov_error( 'pcov_asset_bytes_unavailable', 404 );
		} $bytes   = filesize( $path );
		$inspector = new \finfo( FILEINFO_MIME_TYPE );
		$mime      = $inspector->file( $path );
		if ( false === $bytes || ! is_string( $mime ) || $mime !== $attachment->post_mime_type ) {
			return $this->pcov_error( 'pcov_asset_integrity', 503 ); }
		$image = str_starts_with( $mime, 'image/' ) ? wp_getimagesize( $path ) : false;
		return array(
			'asset'                  => $asset,
			'owner_user_id'          => (int) $attachment->post_author,
			'state'                  => 'promoted',
			'filename'               => wp_basename( $path ),
			'mime'                   => $mime,
			'bytes'                  => $bytes,
			'received_bytes'         => $bytes,
			'bound_target'           => $attachment->post_parent > 0 ? array(
				'kind'     => 'post',
				'id'       => (int) $attachment->post_parent,
				'type'     => get_post_type( $attachment->post_parent ),
				'revision' => null,
			) : null,
			'expires_at'             => null,
			'purpose'                => 'upload',
			'width'                  => is_array( $image ) ? (int) $image[0] : null,
			'height'                 => is_array( $image ) ? (int) $image[1] : null,
			'promoted_attachment_id' => $asset['id'],
		);
	}

	/**
	 * Authorizes a private stream before the transport emits headers or bytes.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $asset Private AssetRef.
	 * @param array $context Server-resolved read context.
	 * @return array|\WP_Error Internal stream descriptor; never a filesystem or public upload URL.
	 */
	public function pcov_open_stream( array $actor, array $asset, array $context ): array|\WP_Error {
		$descriptor = $this->pcov_private( $asset, false );
		if ( is_wp_error( $descriptor ) ) {
			return $descriptor; }
		if ( ! in_array( $descriptor['state'], array( 'complete', 'bound', 'promoted' ), true ) || ( null !== $descriptor['expires_at'] && strtotime( $descriptor['expires_at'] ) <= time() ) || ( null !== $asset['revision'] && $asset['revision'] !== $descriptor['asset']['revision'] ) ) {
			return $this->pcov_error( 'pcov_asset_conflict', 409 ); }
		$decision = $this->pcov_decide( $actor, 'pcov_asset_read', $descriptor, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$inline = true === ( $context['inline'] ?? false ) && in_array( $descriptor['mime'], array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf' ), true );
		return array(
			'asset_id'    => $asset['id'],
			'filename'    => $descriptor['filename'],
			'mime'        => $descriptor['mime'],
			'length'      => $descriptor['bytes'],
			'disposition' => $inline ? 'inline' : 'attachment',
			'revision'    => $descriptor['asset']['revision'],
		);
	}

	/**
	 * Reauthorizes and returns verified private chunks for the root-owned binary transport.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $asset Private AssetRef.
	 * @param array $context Current read context.
	 * @return iterable|\WP_Error Ordered bytes; a yielded WP_Error requires immediate response termination.
	 */
	public function pcov_stream_chunks( array $actor, array $asset, array $context ): iterable|\WP_Error {
		$stream = $this->pcov_open_stream( $actor, $asset, $context );
		return is_wp_error( $stream ) ? $stream : $this->pcov_assets->pcov_chunks( $stream['asset_id'] );
	}

	/**
	 * Removes only the current owner's unbound staging or complete private upload.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $asset Exact private AssetRef.
	 * @param array $context Server-issued mutation context.
	 * @return array|\WP_Error Durable removal receipt or explicit retained-file refusal.
	 */
	public function pcov_remove( array $actor, array $asset, array $context ): array|\WP_Error {
		$descriptor = $this->pcov_private( $asset, false );
		if ( is_wp_error( $descriptor ) ) {
			return $descriptor;
		} $decision = $this->pcov_decide( $actor, 'pcov_asset_remove', $descriptor, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		if ( ( $actor['key'] ?? null ) !== $descriptor['owner_key'] || null !== $descriptor['bound_target'] || null !== $descriptor['promoted_attachment_id'] || 'private' !== $descriptor['visibility'] ) {
			return $this->pcov_error( 'pcov_asset_in_use', 409 ); }
		$context['operation'] = 'pcov_asset_remove';
		$claim                = $this->pcov_operations->pcov_claim_operation(
			$actor,
			$context,
			array(
				'kind'     => 'asset',
				'id'       => $asset['id'],
				'type'     => null,
				'revision' => $asset['revision'],
			),
			array(
				'asset_id' => $asset['id'],
				'revision' => $asset['revision'],
			)
		);
		if ( is_wp_error( $claim ) ) {
			return $claim;
		} if ( 'completed' === $claim['state'] ) {
			return $claim['result']; }
		if ( null === $asset['revision'] || $asset['revision'] !== $descriptor['asset']['revision'] ) {
			return $this->pcov_fail_claim( $claim, $this->pcov_error( 'pcov_asset_conflict', 409 ) ); }
		$removed = $this->pcov_assets->pcov_delete_asset( $asset['id'], $asset['revision'] );
		if ( is_wp_error( $removed ) ) {
			return $this->pcov_fail_claim( $claim, $removed ); }
		$descriptor['state'] = 'deleted';
		return $this->pcov_finish( $claim, 'updated', $descriptor, array( 'asset' => $this->pcov_public_descriptor( $descriptor ) ) );
	}

	/**
	 * Binds selected validated references and deliberately promotes eligible public post assets.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $assets Distinct validated AssetRef list.
	 * @param array  $target Actual persisted destination after domain permission.
	 * @param string $visibility Private or deliberate public visibility.
	 * @param array  $context Current saved form, validated field values and parent operation context.
	 * @return array|\WP_Error Binding receipt with current data.assets descriptors.
	 */
	public function pcov_bind( array $actor, array $assets, array $target, string $visibility, array $context ): array|\WP_Error {
		if ( ! array_is_list( $assets ) || count( $assets ) > 100 || ! in_array( $visibility, array( 'private', 'public' ), true ) || ! is_array( $context['form'] ?? null ) || null === ( $target['id'] ?? null ) ) {
			return $this->pcov_error( 'pcov_asset_binding', 400 ); }
		$form = $this->pcov_forms->pcov_load( $context['form']['form_id'] ?? 0, $context['form']['revision'] ?? null );
		if ( is_wp_error( $form ) ) {
			return $form;

		} $context['form'] = $form;
		if ( 'user' === ( $target['kind'] ?? null ) && ( 'enabled' !== ( $form['status'] ?? null ) || 'user' !== ( $form['target']['kind'] ?? null ) || 'user' !== ( $form['target']['type'] ?? null ) ) ) {
			return $this->pcov_error( 'pcov_asset_form', 403 );
		}
		$permission = $this->pcov_bound_facts( $actor, $target, true, $context );
		if ( is_wp_error( $permission ) ) {
			return $permission; }
		if ( 'public' === $visibility ) {
			$public = $this->pcov_public_target( $actor, $target, $context );
			if ( is_wp_error( $public ) ) {
				return $public; }
		}
		$descriptors = array();
		$private_ids = array();
		$revisions   = array();
		$seen        = array();
		foreach ( $assets as $reference ) {
			if ( ! is_array( $reference ) || ! $this->pcov_reference( $reference ) ) {
				return $this->pcov_error( 'pcov_asset_reference', 400 );
			} $key = $reference['kind'] . ':' . $reference['id'];
			if ( isset( $seen[ $key ] ) ) {
				return $this->pcov_error( 'pcov_asset_duplicate', 400 );
			} $seen[ $key ] = true;
			$descriptor     = $this->pcov_resolve_context( $actor, $form, $target, $reference, $context );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor; }
			if ( ! $this->pcov_selected_reference( $reference, $context['field_values'] ?? array(), $form, $actor, $target, $context ) ) {
				return $this->pcov_error( 'pcov_asset_field', 403 ); }

			if ( 'user' === $target['kind'] ) {
				$selected = $this->pcov_user_reference( $actor, $form, $target, $reference, $descriptor, $visibility, $context );
				if ( is_wp_error( $selected ) ) {
					return $selected;
				}
			}
			if ( 'private_asset' === $reference['kind'] ) {
				$internal = $this->pcov_assets->pcov_read_asset( $reference['id'] );
				if ( is_wp_error( $internal ) || null === $internal ) {
					return is_wp_error( $internal ) ? $internal : $this->pcov_error( 'pcov_asset_missing', 404 );
				} $decision = $this->pcov_decide( $actor, 'pcov_asset_bind', $internal, $context );
				if ( is_wp_error( $decision ) ) {
					return $decision;
				} if ( 'public' === $visibility ) {
					$decision = $this->pcov_decide( $actor, 'pcov_asset_promote', $internal, $context );
					if ( is_wp_error( $decision ) ) {
						return $decision;
					}
				} $private_ids[]               = $reference['id'];
				$revisions[ $reference['id'] ] = $internal['asset']['revision']; }
			$descriptors[] = $descriptor;
		}
		$operation_id = $context['operation_id'] ?? null;
		if ( isset( $context['parent_operation_id'] ) ) {
			if ( ! is_string( $context['parent_operation_id'] ) || $context['parent_operation_id'] !== $operation_id || 1 !== preg_match( '/\A[A-Za-z0-9_-]{16,64}\z/D', $operation_id ) ) {
				return $this->pcov_error( 'pcov_asset_operation', 400 );
			} $context['operation_id'] = hash( 'sha256', 'pcov_asset_bind|' . $operation_id . '|' . $target['kind'] . '|' . (string) $target['id'] ); }
		$metadata_digest = $this->pcov_metadata_intent( $context );
		if ( is_wp_error( $metadata_digest ) ) {
			return $metadata_digest; }
		$context['operation'] = 'pcov_asset_bind';
		$intent_refs          = array();
		foreach ( $assets as $reference ) {
			$intent_refs[] = array(
				'kind' => $reference['kind'],
				'id'   => $reference['id'],
			); }
		$claim = $this->pcov_operations->pcov_claim_operation(
			$actor,
			$context,
			$target,
			array(
				'form_id'         => $form['form_id'],
				'form_revision'   => $form['revision'],
				'visibility'      => $visibility,
				'assets'          => $intent_refs,
				'metadata_digest' => $metadata_digest,
			)
		);
		if ( is_wp_error( $claim ) ) {
			return $claim;
		} if ( 'completed' === $claim['state'] ) {
			return $claim['result']; }
		$checkpoint = $this->pcov_operations->pcov_checkpoint_operation( $claim['operation_id'], $claim['revision'], array( 'phase' => 'persisting' ) );
		if ( is_wp_error( $checkpoint ) ) {
			return $checkpoint;
		} $claim = $checkpoint;
		$bound   = $this->pcov_assets->pcov_bind_assets( $private_ids, $target, $visibility, $revisions );
		if ( is_wp_error( $bound ) ) {
			return $this->pcov_fail_claim( $claim, $bound ); }
		$bound_by_id = array();
		foreach ( $bound as $descriptor ) {
			$bound_by_id[ $descriptor['asset']['id'] ] = $descriptor; }
		$result_assets = array();
		foreach ( $descriptors as $descriptor ) {
			if ( 'private_asset' === $descriptor['asset']['kind'] ) {
				$descriptor = $bound_by_id[ $descriptor['asset']['id'] ];
				if ( 'public' === $visibility ) {
					$promoted = $this->pcov_promote( $actor, $descriptor, $target, $context );
					if ( is_wp_error( $promoted ) ) {
						return $this->pcov_fail_claim( $claim, $promoted, true );
					} $descriptor = $promoted;
				}
			} else {
				$metadata_result = $this->pcov_apply_metadata( $actor, $descriptor['asset']['id'], $descriptor['asset'], $context );
				if ( is_wp_error( $metadata_result ) ) {
					return $this->pcov_fail_claim( $claim, $metadata_result, true ); }
			} $result_assets[] = $this->pcov_public_descriptor( $descriptor ); }
		$result    = array(
			'operation_id' => $claim['operation_id'],
			'effect'       => $assets ? 'updated' : 'unchanged',
			'resource'     => array(
				'kind'     => $target['kind'],
				'id'       => $target['id'],
				'revision' => $target['revision'] ?? null,
			),
			'state'        => 'bound',
			'data'         => array( 'assets' => $result_assets ),
			'warnings'     => array(),
		);
		$completed = $this->pcov_operations->pcov_complete_operation( $claim['operation_id'], $claim['revision'], $result );
		return is_wp_error( $completed ) ? $completed : $result;
	}

	/**
	 * Requires the reference to occur in a current validated saved media field.
	 *
	 * @since 0.1.0
	 * @param array $reference Reference being bound.
	 * @param array $values Domain-validated present media values only.
	 * @param array $form Current saved form.
	 * @param array $actor Current actor.
	 * @param array $target Actual destination.
	 * @param array $context Actual native nonce context or empty frontend context.
	 * @return bool Whether the current field value authorizes binding this reference.
	 */
	private function pcov_selected_reference( array $reference, array $values, array $form, array $actor, array $target, array $context = array() ): bool {
		foreach ( $values as $field_id => $value ) {
			if ( ! is_string( $field_id ) ) {
				return false;
			} $loaded = $this->pcov_form_field( $form, $field_id );
			if ( is_wp_error( $loaded ) ) {
				continue;
			} if ( in_array( $loaded['field']['type'], array( 'rich_text', 'teeny' ), true ) ) {
				if ( ! is_string( $value ) ) {
					continue;
				} $rich    = new Pcov_RichMedia( $this, $this->pcov_forms, $this->pcov_policy );
				$validated = $rich->pcov_validate( $actor, $form, $target, $field_id, $value, $context );
				if ( is_wp_error( $validated ) ) {
					continue;
				} foreach ( $validated['assets'] as $candidate ) {
					if ( $candidate['kind'] === $reference['kind'] && $candidate['id'] === $reference['id'] ) {
						return true;
					}
				} continue; }
			$items = 'signature' === $loaded['field']['type'] ? array( $value ) : $value;
			if ( ! is_array( $items ) ) {
				continue;
			} foreach ( $items as $item ) {
				$candidate = is_array( $item ) ? ( $item['asset_ref'] ?? null ) : null;
				if ( is_array( $candidate ) && ( $candidate['kind'] ?? null ) === $reference['kind'] && ( $candidate['id'] ?? null ) === $reference['id'] ) {
					return true; }
			}
		}
		return false;
	}


	/**
	 * Checks one actual user-media reference against its saved field and current limits.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $form Current saved user form.
	 * @param array  $target Actual current user target.
	 * @param array  $reference Selected typed asset reference.
	 * @param array  $descriptor Actual resolved asset facts.
	 * @param string $visibility Explicit private or public command.
	 * @param array  $context Server-validated selected field values.
	 * @return array|\WP_Error Exact selected saved field or a safe refusal.
	 */
	private function pcov_user_reference( array $actor, array $form, array $target, array $reference, array $descriptor, string $visibility, array $context ): array|\WP_Error {
		foreach ( $context['field_values'] ?? array() as $field_id => $value ) {
			if ( ! is_string( $field_id ) || ( 'private_asset' === $reference['kind'] && ( $descriptor['field_id'] ?? null ) !== $field_id ) ) {
				continue;
			}
			$loaded = $this->pcov_form_field( $form, $field_id );
			if ( is_wp_error( $loaded ) ) {
				continue;
			}
			$field = $loaded['field'];
			if ( ! in_array( $field['type'], array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'rich_text', 'teeny' ), true ) ||
				'user_meta' !== ( $field['binding']['kind'] ?? null ) ||
				true === ( $field['read_only'] ?? false ) || true === ( $field['hidden'] ?? false ) ||
				( 'public' === $visibility && true !== ( $field['output']['public'] ?? false ) ) ||
				( 'signature' === $field['type'] ) !== ( 'signature' === ( $descriptor['purpose'] ?? null ) )
			) {
				continue;
			}
			$items = 'signature' === $field['type'] ? array( $value ) : $value;
			if ( in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) ) {
				if ( true !== ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) || ! is_string( $value ) ) {
					continue;
				}
				$rich      = new Pcov_RichMedia( $this, $this->pcov_forms, $this->pcov_policy );
				$validated = $rich->pcov_validate( $actor, $loaded['form'], $target, $field_id, $value, $context );
				if ( is_wp_error( $validated ) ) {
					return $validated;
				}
				$items = array_map( static fn( $asset ) => array( 'asset_ref' => $asset ), $validated['assets'] );
			}
			if ( ! is_array( $items ) || ! array_is_list( $items ) ) {
				continue;
			}
			$selected = false;
			foreach ( $items as $item ) {
				$candidate = is_array( $item ) ? ( $item['asset_ref'] ?? null ) : null;
				if ( is_array( $candidate ) && ( $candidate['kind'] ?? null ) === $reference['kind'] && ( $candidate['id'] ?? null ) === $reference['id'] ) {
					$selected = true;
				}
			}
			if ( ! $selected ) {
				continue;
			}
			$limits = $this->pcov_limits( $field );
			if ( is_wp_error( $limits ) ) {
				return $limits;
			}
			if ( count( $items ) > $limits['max_items'] || ! in_array( $descriptor['mime'] ?? null, $limits['allowed_mimes'], true ) ||
				! is_int( $descriptor['bytes'] ?? null ) || $descriptor['bytes'] < 1 || $descriptor['bytes'] > $limits['max_bytes']
			) {
				return $this->pcov_error( 'pcov_asset_limits', 413 );
			}
			if ( str_starts_with( $descriptor['mime'], 'image/' ) &&
				( ! is_int( $descriptor['width'] ?? null ) || ! is_int( $descriptor['height'] ?? null ) ||
					$descriptor['width'] < $limits['min_width'] || $descriptor['height'] < $limits['min_height'] ||
					$descriptor['width'] > $limits['max_width'] || $descriptor['height'] > $limits['max_height'] ||
					$descriptor['width'] * $descriptor['height'] > $limits['max_pixels'] )
			) {
				return $this->pcov_error( 'pcov_asset_limits', 413 );
			}
			$context['form']          = $loaded['form'];
			$context['field_ids']     = array( $field_id );
			$context['field_context'] = $this->pcov_field_context( $target, $loaded['form'], $actor, $context );
			$operation                = ( $actor['user_id'] ?? null ) === $target['id'] ? 'pcov_profile_edit' : 'pcov_user_edit';
			$decision                 = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
			if ( is_wp_error( $decision ) ) {
				return $decision;
			}
			return in_array( $field_id, $decision['allowed_fields'] ?? array(), true ) ? $field : $this->pcov_error( 'pcov_asset_forbidden', 403 );
		}
		return $this->pcov_error( 'pcov_asset_field', 403 );
	}


	/**
	 * Requires actual public post state and current native publication/upload authority.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $target Actual persisted target.
	 * @param array $context Current trusted workflow context.
	 * @return bool|\WP_Error True for an eligible native public post.
	 */
	private function pcov_public_target( array $actor, array $target, array $context ): bool|\WP_Error {

		if ( 'user' === ( $target['kind'] ?? null ) ) {
			$form = $this->pcov_forms->pcov_load( $context['form']['form_id'] ?? 0, $context['form']['revision'] ?? null );
			if ( is_wp_error( $form ) ) {
				return $form;
			}
			if ( 'enabled' !== ( $form['status'] ?? null ) || 'user' !== ( $form['target']['kind'] ?? null ) || 'user' !== ( $form['target']['type'] ?? null ) || ! is_int( $target['id'] ?? null ) || $target['id'] < 1 ) {
				return $this->pcov_error( 'pcov_asset_form', 403 );
			}
			$context['form'] = $form;
			$permission      = $this->pcov_bound_facts( $actor, $target, true, $context );
			if ( is_wp_error( $permission ) ) {
				return $permission;
			}
			$user_id = $actor['user_id'] ?? null;
			return 'user' === ( $actor['kind'] ?? null ) && is_int( $user_id ) && $user_id > 0 &&
				get_userdata( $user_id ) && user_can( $user_id, 'upload_files' ) && user_can( $user_id, 'edit_user', $target['id'] ) ?
				true : $this->pcov_error( 'pcov_asset_native_upload_forbidden', 403 );
		}
		if ( 'post' !== ( $target['kind'] ?? null ) || ! is_int( $target['id'] ?? null ) ) {
			return $this->pcov_error( 'pcov_asset_private_only', 403 ); }
		$post   = get_post( $target['id'] );
		$status = $post instanceof \WP_Post ? get_post_status_object( $post->post_status ) : null;
		if ( ! $post instanceof \WP_Post || 'attachment' === $post->post_type || ! is_object( $status ) || true !== $status->public ) {
			return $this->pcov_error( 'pcov_asset_not_public', 409 ); }
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_content_edit', $target, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$user_id = $actor['user_id'] ?? null;
		if ( 'guest' === ( $actor['kind'] ?? null ) ) {
			$user_id = (int) $post->post_author; }
		return is_int( $user_id ) && $user_id > 0 && user_can( $user_id, 'upload_files' ) && user_can( $user_id, 'edit_post', $post->ID ) ? true : $this->pcov_error( 'pcov_asset_native_upload_forbidden', 403 );
	}

	/**
	 * Creates one unique native attachment only after explicit checked public binding.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $descriptor Current public-bound private asset.
	 * @param array $target Actual public post.
	 * @param array $context Trusted validated media metadata context.
	 * @return array|\WP_Error Promoted descriptor or a reconciliation-required failure.
	 */
	private function pcov_promote( array $actor, array $descriptor, array $target, array $context ): array|\WP_Error {
		$permission = $this->pcov_public_target( $actor, $target, $context );
		if ( is_wp_error( $permission ) ) {
			return $permission; }

		$user_target = 'user' === $target['kind'];
		if ( $user_target ) {
			$selected = $this->pcov_user_reference( $actor, $context['form'], $target, $descriptor['asset'], $descriptor, 'public', $context );
			if ( is_wp_error( $selected ) ) {
				return $selected;
			}
		}
		if ( null !== $descriptor['promoted_attachment_id'] ) {
			$attachment = get_post( $descriptor['promoted_attachment_id'] );

			if ( ! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type ||
				( $user_target ? 0 : $target['id'] ) !== (int) $attachment->post_parent ||
				(int) get_post_meta( $attachment->ID, '_pcov_source_asset', true ) !== $descriptor['asset']['id'] ||
				( $user_target && ( (int) get_post_meta( $attachment->ID, '_pcov_target_user', true ) !== $target['id'] ||
					(int) get_post_meta( $attachment->ID, '_pcov_source_form', true ) !== $descriptor['form_id'] ||
					(int) get_post_meta( $attachment->ID, '_pcov_source_form_revision', true ) !== $descriptor['form_revision'] ||
					get_post_meta( $attachment->ID, '_pcov_source_field', true ) !== $descriptor['field_id'] ||
					( $descriptor['owner_user_id'] ?? null ) !== (int) $attachment->post_author ||
					$attachment->post_mime_type !== $descriptor['mime'] ) )
			) {
				return $this->pcov_error( 'pcov_asset_promotion_missing', 409 ); }
			$metadata_result = $this->pcov_apply_metadata( $actor, $attachment->ID, $descriptor['asset'], $context );
			return is_wp_error( $metadata_result ) ? $metadata_result : $descriptor; }

		$chunks = $this->pcov_assets->pcov_chunks( $descriptor['asset']['id'] );
		if ( is_wp_error( $chunks ) ) {
			return $chunks;
		} $temporary = tmpfile();
		if ( false === $temporary ) {
			return $this->pcov_error( 'pcov_asset_temporary', 503 ); }
		try {
			foreach ( $chunks as $bytes ) {
				if ( is_wp_error( $bytes ) ) {
					return $bytes;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Verified private bytes write only to this owned anonymous tmpfile handle.
				} if ( fwrite( $temporary, $bytes ) !== strlen( $bytes ) ) {
					return $this->pcov_error( 'pcov_asset_temporary', 503 ); }
			}
			if ( ! fflush( $temporary ) ) {
				return $this->pcov_error( 'pcov_asset_temporary', 503 ); }
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			$details  = stream_get_meta_data( $temporary );
			$file     = array(
				'name'     => $descriptor['filename'],
				'type'     => $descriptor['mime'],
				'tmp_name' => $details['uri'],
				'error'    => UPLOAD_ERR_OK,
				'size'     => $descriptor['bytes'],
			);
			$uploaded = wp_handle_sideload(
				$file,
				array(
					'test_form' => false,
					'mimes'     => array_filter(
						get_allowed_mime_types(),
						static function ( $mime ) use ( $descriptor ): bool {
							return $mime === $descriptor['mime'];
						}
					),
				)
			);
			if ( isset( $uploaded['error'] ) || ! is_string( $uploaded['file'] ?? null ) || ( $uploaded['type'] ?? null ) !== $descriptor['mime'] ) {
				return $this->pcov_error( 'pcov_asset_promotion_failed', 503 ); }
			$post       = $user_target ? null : get_post( $target['id'] );
			$author     = is_int( $actor['user_id'] ?? null ) ? $actor['user_id'] : (int) $post->post_author;
			$parent     = $user_target ? 0 : $target['id'];
			$provenance = array( '_pcov_source_asset' => $descriptor['asset']['id'] );
			if ( $user_target ) {
				$provenance['_pcov_target_user']          = $target['id'];
				$provenance['_pcov_source_form']          = $descriptor['form_id'];
				$provenance['_pcov_source_form_revision'] = $descriptor['form_revision'];
				$provenance['_pcov_source_field']         = $descriptor['field_id'];
			}
			$attachment_id = wp_insert_attachment(
				array(
					'post_mime_type' => $descriptor['mime'],
					'post_title'     => sanitize_text_field( pathinfo( $descriptor['filename'], PATHINFO_FILENAME ) ),
					'post_status'    => 'inherit',
					'post_author'    => $author,
					'post_parent'    => $parent,
					'meta_input'     => $provenance,
				),
				$uploaded['file'],
				$parent,
				true
			);
			if ( is_wp_error( $attachment_id ) || ! is_int( $attachment_id ) || $attachment_id < 1 ) {
				return $this->pcov_error( 'pcov_asset_promotion_reconciliation', 503 ); }
			$recorded = $this->pcov_assets->pcov_record_promotion( $descriptor['asset']['id'], $attachment_id, $descriptor['asset']['revision'] );
			if ( is_wp_error( $recorded ) ) {
				return $recorded; }
			$generated = wp_generate_attachment_metadata( $attachment_id, $uploaded['file'] );
			if ( is_array( $generated ) && $generated ) {
				wp_update_attachment_metadata( $attachment_id, $generated ); }
			$metadata = $this->pcov_apply_metadata( $actor, $attachment_id, $descriptor['asset'], $context );
			if ( is_wp_error( $metadata ) ) {
				return $metadata; }
			return $recorded;
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Finally releases this exact owned anonymous tmpfile handle.
			fclose( $temporary ); }
	}

	/**
	 * Applies only metadata explicitly selected by the saved field after native attachment edit permission.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param int   $attachment_id Actual native attachment.
	 * @param array $reference Original private reference.
	 * @param array $context Saved form and validated field values.
	 * @return bool|\WP_Error True after bounded metadata updates.
	 */
	private function pcov_apply_metadata( array $actor, int $attachment_id, array $reference, array $context ): bool|\WP_Error {
		foreach ( $context['field_values'] ?? array() as $field_id => $items ) {
			$loaded = $this->pcov_form_field( $context['form'], (string) $field_id );
			if ( is_wp_error( $loaded ) || ! is_array( $items ) ) {
				continue;
			} $field = $loaded['field'];
			$allowed = $field['options'][ $field['type'] ]['metadata'] ?? array();
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) || ! is_array( $item['asset_ref'] ?? null ) || ( $item['asset_ref']['kind'] ?? null ) !== $reference['kind'] || ( $item['asset_ref']['id'] ?? null ) !== $reference['id'] || ! is_array( $item['metadata'] ?? null ) ) {
					continue; }
				$values = $item['metadata'];
				if ( ! $values ) {
					continue; }
				if ( 'attachment' === $reference['kind'] ) {
					$decision = $this->pcov_policy->pcov_decide(
						$actor,
						'pcov_content_edit',
						array(
							'kind'     => 'post',
							'id'       => $attachment_id,
							'type'     => 'attachment',
							'revision' => null,
						),
						array()
					);
					if ( is_wp_error( $decision ) || ! is_int( $actor['user_id'] ?? null ) || ! user_can( $actor['user_id'], 'edit_post', $attachment_id ) ) {
						return is_wp_error( $decision ) ? $decision : $this->pcov_error( 'pcov_asset_forbidden', 403 ); }
				}
				if ( array_diff( array_keys( $values ), $allowed ) ) {
					return $this->pcov_error( 'pcov_asset_metadata', 400 );
				} $update = array( 'ID' => $attachment_id );
				$alt      = null;
				foreach ( $values as $key => $value ) {
					if ( ! is_string( $value ) || strlen( $value ) > 65536 ) {
						return $this->pcov_error( 'pcov_asset_metadata', 400 );
					} if ( 'alt' === $key ) {
						$alt = sanitize_text_field( $value );
					} elseif ( in_array( $key, array( 'title', 'caption', 'description' ), true ) ) {
						$native                    = array(
							'title'       => 'post_title',
							'caption'     => 'post_excerpt',
							'description' => 'post_content',
						);
						$update[ $native[ $key ] ] = 'description' === $key ? wp_kses_post( $value ) : sanitize_text_field( $value ); }
				}
				if ( null !== $alt && get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) !== $alt && false === update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt ) ) {
					return $this->pcov_error( 'pcov_asset_metadata_write', 503 ); }
				if ( count( $update ) > 1 ) {
					$updated = wp_update_post( $update, true );
					if ( is_wp_error( $updated ) ) {
								return $this->pcov_error( 'pcov_asset_metadata_write', 503 ); }
				}
			}
		}
		return true;
	}

	/**
	 * Selects safe response metadata without owner keys, internal limits or storage handles.
	 *
	 * @since 0.1.0
	 * @param array $descriptor Internal descriptor.
	 * @return array Allowlisted asset descriptor.
	 */
	private function pcov_public_descriptor( array $descriptor ): array {
		$keys = array( 'asset', 'state', 'filename', 'mime', 'bytes', 'received_bytes', 'bound_target', 'expires_at', 'field_id', 'purpose', 'width', 'height', 'promoted_attachment_id' );
		return array_intersect_key( $descriptor, array_fill_keys( $keys, true ) );
	}

	/**
	 * Persists the safe result only after the real asset effect succeeded.
	 *
	 * @since 0.1.0
	 * @param array  $claim Current operation claim.
	 * @param string $effect Actual effect.
	 * @param array  $descriptor Current affected descriptor.
	 * @param array  $data Allowlisted response metadata.
	 * @return array|\WP_Error Durable operation result or journal error.
	 */
	private function pcov_finish( array $claim, string $effect, array $descriptor, array $data ): array|\WP_Error {
		$result    = array(
			'operation_id' => $claim['operation_id'],
			'effect'       => $effect,
			'resource'     => array(
				'kind'     => 'asset',
				'id'       => $descriptor['asset']['id'],
				'revision' => $descriptor['asset']['revision'],
			),
			'state'        => $descriptor['state'],
			'data'         => $data,
			'warnings'     => array(),
		);
		$completed = $this->pcov_operations->pcov_complete_operation( $claim['operation_id'], $claim['revision'], $result );
		return is_wp_error( $completed ) ? $completed : $result;
	}

	/**
	 * Retains failure or uncertain-effect state without authorizing a blind retry.
	 *
	 * @since 0.1.0
	 * @param array     $claim Current claimed receipt.
	 * @param \WP_Error $error Actual safe failure.
	 * @param bool      $uncertain Whether an external/native effect may already exist.
	 * @return \WP_Error Original failure with operation identity or checkpoint failure.
	 */
	private function pcov_fail_claim( array $claim, \WP_Error $error, bool $uncertain = false ): \WP_Error {
		$checkpoint = $this->pcov_operations->pcov_checkpoint_operation(
			$claim['operation_id'],
			$claim['revision'],
			array(
				'state' => $uncertain ? 'needs_reconciliation' : 'failed',
				'phase' => $uncertain ? 'needs_reconciliation' : 'validated',
			)
		);
		if ( is_wp_error( $checkpoint ) ) {
			return $checkpoint;
		} $data               = $error->get_error_data();
		$data                 = is_array( $data ) ? $data : array();
		$data['operation_id'] = $claim['operation_id'];
		$data['retryable']    = false;
		$error->add_data( $data );
		return $error;
	}

	/**
	 * Returns a safe actionable file failure without bytes, SQL or filesystem paths.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed domain error.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Shared safe error envelope.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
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
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
				'retry_after'  => null,
			)
		);
	}

	/**
	 * Rasterizes bounded signature points into a private PNG with trusted capture purpose.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Actual form destination.
	 * @param string $field_id Saved signature field ID.
	 * @param array  $capture Finite strokes of normalized x/y points.
	 * @param array  $context Server-issued mutation context.
	 * @return array|\WP_Error Completed private signature asset receipt.
	 */
	public function pcov_capture_signature( array $actor, array $form, array $target, string $field_id, array $capture, array $context ): array|\WP_Error {
		$loaded = $this->pcov_form_field( $form, $field_id );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		} if ( 'signature' !== $loaded['field']['type'] || array_diff( array_keys( $capture ), array( 'strokes' ) ) || ! is_array( $capture['strokes'] ?? null ) || ! array_is_list( $capture['strokes'] ) || count( $capture['strokes'] ) < 1 || count( $capture['strokes'] ) > 64 || ! extension_loaded( 'gd' ) ) {
			return $this->pcov_error( 'pcov_asset_signature', 400 ); }
		$options    = $loaded['field']['options']['signature'] ?? array();
		$width      = $options['width'] ?? 600;
		$height     = $options['height'] ?? 200;
		$pen        = $options['pen_color'] ?? '#111827';
		$background = $options['background'] ?? 'transparent';
		if ( ! is_int( $width ) || ! is_int( $height ) || $width < 1 || $height < 1 || $width > 2048 || $height > 2048 || ! is_string( $pen ) || 1 !== preg_match( '/\A#[0-9A-Fa-f]{6}\z/D', $pen ) || ( 'transparent' !== $background && ( ! is_string( $background ) || 1 !== preg_match( '/\A#[0-9A-Fa-f]{6}\z/D', $background ) ) ) ) {
			return $this->pcov_error( 'pcov_asset_signature', 400 ); }
		$count = 0;
		foreach ( $capture['strokes'] as $stroke ) {
			if ( ! is_array( $stroke ) || ! array_is_list( $stroke ) || ! $stroke ) {
				return $this->pcov_error( 'pcov_asset_signature', 400 );
			} foreach ( $stroke as $point ) {
				++$count;
				if ( $count > 4096 || ! is_array( $point ) || array_diff( array_keys( $point ), array( 'x', 'y' ) ) || array_diff( array( 'x', 'y' ), array_keys( $point ) ) ) {
					return $this->pcov_error( 'pcov_asset_signature', 400 );
				} foreach ( array( 'x', 'y' ) as $axis ) {
					if ( ( ! is_int( $point[ $axis ] ) && ! is_float( $point[ $axis ] ) ) || ! is_finite( (float) $point[ $axis ] ) || $point[ $axis ] < 0 || $point[ $axis ] > 1 ) {
						return $this->pcov_error( 'pcov_asset_signature', 400 ); }
				}
			}
		}
		$image = imagecreatetruecolor( $width, $height );
		if ( false === $image ) {
			return $this->pcov_error( 'pcov_asset_signature_unavailable', 503 ); }
		try {
			imagealphablending( $image, false );
			imagesavealpha( $image, true );
			$fill = 'transparent' === $background ? imagecolorallocatealpha( $image, 255, 255, 255, 127 ) : imagecolorallocate( $image, hexdec( substr( $background, 1, 2 ) ), hexdec( substr( $background, 3, 2 ) ), hexdec( substr( $background, 5, 2 ) ) );
			imagefilledrectangle( $image, 0, 0, $width - 1, $height - 1, $fill );
			imagealphablending( $image, true );
			$color = imagecolorallocate( $image, hexdec( substr( $pen, 1, 2 ) ), hexdec( substr( $pen, 3, 2 ) ), hexdec( substr( $pen, 5, 2 ) ) );
			imagesetthickness( $image, 2 );
			foreach ( $capture['strokes'] as $stroke ) {
				$last = null;
				foreach ( $stroke as $point ) {
					$x = (int) round( $point['x'] * ( $width - 1 ) );
					$y = (int) round( $point['y'] * ( $height - 1 ) );
					if ( null === $last ) {
						imagefilledellipse( $image, $x, $y, 2, 2, $color );
					} else {
						imageline( $image, $last[0], $last[1], $x, $y, $color );
					} $last = array( $x, $y ); }
			}
			ob_start();
			$rendered = imagepng( $image );
			$bytes    = ob_get_clean();
			if ( ! $rendered || ! is_string( $bytes ) || strlen( $bytes ) > 2097152 ) {
				return $this->pcov_error( 'pcov_asset_signature', 400 ); }
			return $this->pcov_store_rendered(
				$actor,
				$loaded['form'],
				$target,
				$field_id,
				'signature.png',
				$bytes,
				$context,
				array(
					'width'  => $width,
					'height' => $height,
				)
			);
		} finally {
			imagedestroy( $image ); }
	}

	/**
	 * Stores locally rendered image bytes through the same real staging and validation path.
	 *
	 * @since 0.1.0
	 * @param array      $actor Current actor.
	 * @param array      $form Saved form.
	 * @param array      $target Actual destination.
	 * @param string     $field_id Saved field.
	 * @param string     $filename Generated safe PNG filename.
	 * @param string     $bytes Locally rendered PNG bytes.
	 * @param array      $context Parent command context.
	 * @param array|null $signature Trusted signature dimensions when applicable.
	 * @param array|null $crop_source Actual authorized private source for one replacement reservation.
	 * @return array|\WP_Error Actual complete asset receipt.
	 */
	private function pcov_store_rendered( array $actor, array $form, array $target, string $field_id, string $filename, string $bytes, array $context, ?array $signature = null, ?array $crop_source = null ): array|\WP_Error {
		$parent = $context['operation_id'] ?? null;
		if ( ! is_string( $parent ) || 1 !== preg_match( '/\A[A-Za-z0-9_-]{16,64}\z/D', $parent ) ) {
			return $this->pcov_error( 'pcov_asset_operation', 400 ); }
		$context['operation_id'] = hash( 'sha256', $parent . '|render_begin' );
		$begun                   = $this->pcov_begin_upload(
			$actor,
			$form,
			$target,
			array(
				'field_id'       => $field_id,
				'filename'       => $filename,
				'expected_bytes' => strlen( $bytes ),
				'mime'           => 'image/png',
			),
			$context,
			$signature,
			$crop_source
		);
		if ( is_wp_error( $begun ) ) {
			return $begun; }
		$reference  = $begun['data']['asset']['asset'];
		$size       = $begun['data']['limits']['chunk_bytes'];
		$index      = 0;
		$byte_count = strlen( $bytes );
		for ( $offset = 0; $offset < $byte_count; $offset += $size ) {
			$context['operation_id'] = hash( 'sha256', $parent . '|render_chunk|' . $index );
			$written                 = $this->pcov_put_chunk(
				$actor,
				array(
					'asset' => $reference,
					'index' => $index,
					'bytes' => substr( $bytes, $offset, $size ),
				),
				$context
			);
			if ( is_wp_error( $written ) ) {
				return $written;
			} $reference = $written['data']['asset']['asset'];
			++$index; }
		$context['operation_id'] = hash( 'sha256', $parent . '|render_complete' );
		return $this->pcov_complete( $actor, $reference, $context );
	}

	/**
	 * Creates a new private cropped PNG and leaves the existing source bytes unchanged.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $form Saved form.
	 * @param array  $target Actual destination.
	 * @param string $field_id Saved image field.
	 * @param array  $asset Authorized image reference.
	 * @param array  $rectangle Integer x, y, width and height rectangle.
	 * @param array  $context Server-issued command context.
	 * @return array|\WP_Error Newly validated complete image asset.
	 * @param int    $rotation Optional counterclockwise quarter-turn rotation; defaults to unchanged orientation.
	 */
	public function pcov_crop( array $actor, array $form, array $target, string $field_id, array $asset, array $rectangle, array $context, int $rotation = 0 ): array|\WP_Error {
		if ( ! in_array( $rotation, array( 0, 90, 180, 270 ), true ) ) {
			return $this->pcov_error( 'pcov_asset_crop', 400 );
		}
		$loaded = $this->pcov_form_field( $form, $field_id );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		} if ( ! in_array( $loaded['field']['type'], array( 'media', 'image', 'avatar', 'profile_photo', 'cover_photo' ), true ) || array_diff( array_keys( $rectangle ), array( 'x', 'y', 'width', 'height' ) ) || array_diff( array( 'x', 'y', 'width', 'height' ), array_keys( $rectangle ) ) ) {
			return $this->pcov_error( 'pcov_asset_crop', 400 ); }
		foreach ( $rectangle as $value ) {
			if ( ! is_int( $value ) || $value < 0 || $value > 8192 ) {
				return $this->pcov_error( 'pcov_asset_crop', 400 ); }
		}
		$descriptor = $this->pcov_resolve( $actor, $loaded['form'], $target, $asset );
		if ( is_wp_error( $descriptor ) ) {
			return $descriptor;
		} if ( ! str_starts_with( $descriptor['mime'], 'image/' ) || ! is_int( $descriptor['width'] ) || ! is_int( $descriptor['height'] ) || $descriptor['width'] > 8192 || $descriptor['height'] > 8192 || $descriptor['width'] * $descriptor['height'] > 16777216 || $rectangle['width'] < 1 || $rectangle['height'] < 1 ) {
			return $this->pcov_error( 'pcov_asset_crop', 400 ); }
		$crop_source = null;
		if ( 'private_asset' === $asset['kind'] ) {
			$source_record = $this->pcov_assets->pcov_read_asset( $descriptor['asset']['id'] );
			if ( is_wp_error( $source_record ) || null === $source_record ) {
				return is_wp_error( $source_record ) ? $source_record : $this->pcov_error( 'pcov_asset_missing', 404 ); }
			if ( $source_record['owner_key'] === $actor['key'] && $source_record['form_id'] === $loaded['form']['form_id'] && $source_record['form_revision'] === $loaded['form']['revision'] && $source_record['field_id'] === $field_id && 'complete' === $source_record['state'] && null === $source_record['bound_target'] && null === $source_record['promoted_attachment_id'] ) {
				$crop_source = $source_record['asset']; }
		}
		$temporary     = null;
		$output_handle = null;
		$output_path   = null;
		try {
			if ( 'private_asset' === $asset['kind'] ) {
				$temporary = tmpfile();
				if ( false === $temporary ) {
					return $this->pcov_error( 'pcov_asset_temporary', 503 );
				} $chunks = $this->pcov_stream_chunks( $actor, $descriptor['asset'], array( 'form' => $loaded['form'] ) );
				if ( is_wp_error( $chunks ) ) {
					return $chunks;
				} foreach ( $chunks as $bytes ) {
					if ( is_wp_error( $bytes ) ) {
						return $bytes;
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Verified private bytes write only to this owned anonymous tmpfile handle.
					} if ( fwrite( $temporary, $bytes ) !== strlen( $bytes ) ) {
						return $this->pcov_error( 'pcov_asset_temporary', 503 );
					}
				} fflush( $temporary );
				$details = stream_get_meta_data( $temporary );
				$path    = $details['uri'];
			} else {
				$path = get_attached_file( $asset['id'], true ); }
			$editor = wp_get_image_editor( $path );
			if ( is_wp_error( $editor ) ) {
				return $this->pcov_error( 'pcov_asset_crop_unavailable', 503 );
			} require_once ABSPATH . 'wp-admin/includes/image.php';
			$orientation = wp_read_image_metadata( $path );
			if ( is_array( $orientation ) && in_array( (int) ( $orientation['orientation'] ?? 1 ), array( 2, 3, 4, 5, 6, 7, 8 ), true ) ) {
				$rotated = $editor->maybe_exif_rotate();
				if ( is_wp_error( $rotated ) ) {
					return $this->pcov_error( 'pcov_asset_crop', 400 ); }
			}
			if ( 0 !== $rotation ) {
				$rotated = $editor->rotate( $rotation );
				if ( is_wp_error( $rotated ) || false === $rotated ) {
					return $this->pcov_error( 'pcov_asset_crop', 400 );
				}
			}
			$size = $editor->get_size();
			if ( ! is_array( $size ) || ! is_int( $size['width'] ?? null ) || ! is_int( $size['height'] ?? null ) || $rectangle['x'] + $rectangle['width'] > $size['width'] || $rectangle['y'] + $rectangle['height'] > $size['height'] ) {
				return $this->pcov_error( 'pcov_asset_crop', 400 );
			}
			$cropped = $editor->crop( $rectangle['x'], $rectangle['y'], $rectangle['width'], $rectangle['height'] );
			if ( is_wp_error( $cropped ) ) {
				return $this->pcov_error( 'pcov_asset_crop', 400 ); }
			$output_handle = tmpfile();
			if ( false === $output_handle ) {
				return $this->pcov_error( 'pcov_asset_temporary', 503 );
			} $output_details = stream_get_meta_data( $output_handle );
			$candidate        = $output_details['uri'] . '.png';
			if ( file_exists( $candidate ) ) {
				return $this->pcov_error( 'pcov_asset_temporary', 503 );
			} $output_path = $candidate;
			$saved         = $editor->save( $output_path, 'image/png' );
			if ( is_wp_error( $saved ) || wp_normalize_path( (string) ( $saved['path'] ?? '' ) ) !== wp_normalize_path( $output_path ) || ! is_file( $output_path ) || filesize( $output_path ) > 67108864 ) {
				return $this->pcov_error( 'pcov_asset_crop', 400 );
			} require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$filesystem = new \WP_Filesystem_Direct( null );
			$rendered   = $filesystem->get_contents( $output_path );
			if ( ! is_string( $rendered ) || '' === $rendered ) {
				return $this->pcov_error( 'pcov_asset_crop', 400 ); }
			return $this->pcov_store_rendered( $actor, $loaded['form'], $target, $field_id, 'cropped-image.png', $rendered, $context, null, $crop_source );
		} finally {
			if ( null !== $output_path && is_file( $output_path ) ) {
				wp_delete_file( $output_path );
			} if ( is_resource( $output_handle ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Finally releases this exact owned anonymous tmpfile handle.
				fclose( $output_handle );
			} if ( is_resource( $temporary ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Finally releases this exact owned anonymous tmpfile handle.
				fclose( $temporary ); }
		}
	}

	/**
	 * Lists current-owner private metadata with an exact saved field and resource authority.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Actual form resource.
	 * @param string $field_id Saved media field.
	 * @param array  $query Bounded search, MIME, state and page filters.
	 * @param array  $context Current read context.
	 * @return array|\WP_Error Scoped page with safe descriptors.
	 */
	public function pcov_list( array $actor, array $form, array $target, string $field_id, array $query, array $context = array() ): array|\WP_Error {
		$loaded = $this->pcov_form_field( $form, $field_id );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		} $context['form']        = $loaded['form'];
		$context['field_ids']     = array( $field_id );
		$context['field_context'] = $this->pcov_field_context( $target, $loaded['form'], $actor, $context );
		$bound                    = $this->pcov_bound_facts( $actor, $target, false, $context );
		if ( is_wp_error( $bound ) ) {
			return $bound; }
		$this->pcov_begin_facts = array(
			'owner_key'          => $actor['key'],
			'owner_user_id'      => $actor['user_id'] ?? null,
			'guest_scope_id'     => 'guest' === ( $actor['kind'] ?? null ) ? ( $actor['authority_id'] ?? null ) : null,
			'form_id'            => $loaded['form']['form_id'],
			'form_revision'      => $loaded['form']['revision'],
			'allowed_operations' => array( 'pcov_asset_resolve' ),
		);
		try {
			$decision = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_asset_resolve',
				array(
					'kind'     => 'asset',
					'id'       => null,
					'type'     => null,
					'revision' => null,
				),
				$context
			);
		} finally {
			$this->pcov_begin_facts = null; }
		if ( is_wp_error( $decision ) ) {
			return $decision;
		} if ( ! in_array( $field_id, $decision['allowed_fields'] ?? array(), true ) ) {
			return $this->pcov_error( 'pcov_asset_forbidden', 403 ); }
		$page = $this->pcov_assets->pcov_list_assets(
			array(
				'mode'      => 'own',
				'owner_key' => $actor['key'],
				'target'    => $target,
				'form_id'   => $loaded['form']['form_id'],
				'field_ids' => array( $field_id ),
				'states'    => array( 'complete', 'bound', 'promoted' ),
			),
			$query
		);
		if ( is_wp_error( $page ) ) {
			return $page;
		} foreach ( $page['items'] as $index => $descriptor ) {
			$page['items'][ $index ] = $this->pcov_public_descriptor( $descriptor );
		} return $page;
	}
	/**
	 * Lists actual native attachment metadata under a server-resolved ownership or finite policy scope.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $form Saved form identity.
	 * @param array  $target Actual form resource.
	 * @param string $field_id Saved media field.
	 * @param array  $query Bounded search, MIME and pagination.
	 * @param array  $context Trusted native context or empty frontend context.
	 * @return array|\WP_Error Scoped native attachment page.
	 */
	public function pcov_list_library( array $actor, array $form, array $target, string $field_id, array $query, array $context = array() ): array|\WP_Error {
		$loaded = $this->pcov_form_field( $form, $field_id );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		} $field = $loaded['field'];
		if ( 'signature' === $field['type'] || ! is_int( $actor['user_id'] ?? null ) || ! user_can( $actor['user_id'], 'upload_files' ) || array_diff( array_keys( $query ), array( 'page', 'per_page', 'search', 'mime' ) ) ) {
			return $this->pcov_error( 'pcov_asset_forbidden', 403 ); }
		$page     = $query['page'] ?? 1;
		$per_page = $query['per_page'] ?? 20;
		$search   = $query['search'] ?? '';
		$mime     = $query['mime'] ?? 'all';
		if ( ! is_int( $page ) || $page < 1 || $page > 100000 || ! is_int( $per_page ) || $per_page < 1 || $per_page > 100 || ! is_string( $search ) || mb_strlen( $search ) > 100 || ! in_array( $mime, array( 'all', 'image', 'audio', 'video', 'application/pdf' ), true ) ) {
			return $this->pcov_error( 'pcov_asset_query', 400 ); }
		$context = array_merge(
			$context,
			array(
				'form'          => $loaded['form'],
				'target'        => array(
					'kind'     => 'post',
					'id'       => null,
					'type'     => 'attachment',
					'revision' => null,
				),
				'field_context' => $this->pcov_field_context( $target, $loaded['form'], $actor, $context ),
				'field_ids'     => array( $field_id ),
			)
		);
		$scope   = $this->pcov_policy->pcov_scope(
			$actor,
			'pcov_content_list',
			array(
				'kind' => 'post',
				'type' => 'attachment',
			),
			$context
		);
		if ( is_wp_error( $scope ) ) {
			return $scope;
		} if ( ! in_array( $field_id, $scope['field_ids'] ?? array(), true ) ) {
			return $this->pcov_error( 'pcov_asset_forbidden', 403 ); }
		$arguments = array(
			'post_type'           => 'attachment',
			'post_status'         => array( 'inherit', 'private', 'publish' ),
			'posts_per_page'      => $per_page,
			'paged'               => $page,
			's'                   => $search,
			'orderby'             => 'ID',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
			'suppress_filters'    => false,
			'post__not_in'        => $scope['excluded_ids'] ?? array(),
		);
		$mode      = $scope['mode'] ?? 'none';
		$subjects  = $scope['subject_ids'] ?? array();
		if ( 'none' === $mode || ( in_array( $mode, array( 'own', 'ids' ), true ) && ! $subjects ) ) {
			return array(
				'items'    => array(),
				'total'    => 0,
				'page'     => $page,
				'per_page' => $per_page,
			); }
		if ( 'own' === ( $field['options'][ $field['type'] ]['library_scope'] ?? 'own' ) ) {
			$arguments['author__in'] = array( $actor['user_id'] ); }
		if ( 'own' === $mode ) {
			$arguments['author__in'] = isset( $arguments['author__in'] ) ? array_values( array_intersect( $arguments['author__in'], $subjects ) ) : $subjects;
			if ( ! $arguments['author__in'] ) {
				return array(
					'items'    => array(),
					'total'    => 0,
					'page'     => $page,
					'per_page' => $per_page,
				);
			}
		} elseif ( 'ids' === $mode ) {
			$arguments['post__in'] = $subjects;
		} elseif ( 'policy' === $mode && 'pcov_all_posts' === ( $scope['predicate_key'] ?? null ) ) {
			if ( $subjects ) {
				$arguments['author__in'] = isset( $arguments['author__in'] ) ? array_values( array_intersect( $arguments['author__in'], $subjects ) ) : $subjects;
				if ( ! $arguments['author__in'] ) {
					return array(
						'items'    => array(),
						'total'    => 0,
						'page'     => $page,
						'per_page' => $per_page,
					);
				}
			}
		} else {
			return $this->pcov_error( 'pcov_asset_scope', 403 ); }
		if ( ! empty( $scope['states'] ) ) {
			$arguments['post_status'] = array_values( array_intersect( $arguments['post_status'], $scope['states'] ) );
			if ( ! $arguments['post_status'] ) {
				return array(
					'items'    => array(),
					'total'    => 0,
					'page'     => $page,
					'per_page' => $per_page,
				); }
		}
		$limits = $this->pcov_limits( $field );
		if ( is_wp_error( $limits ) ) {
			return $limits;
		} $mimes = $limits['allowed_mimes'];
		if ( 'all' !== $mime ) {
			$mimes = array_values(
				array_filter(
					$mimes,
					static function ( $candidate ) use ( $mime ): bool {
						return str_contains( $mime, '/' ) ? $candidate === $mime : str_starts_with( $candidate, $mime . '/' );
					}
				)
			);
		} if ( ! $mimes ) {
			return array(
				'items'    => array(),
				'total'    => 0,
				'page'     => $page,
				'per_page' => $per_page,
			);
		} $arguments['post_mime_type'] = $mimes;
		$native                        = new \WP_Query( $arguments );
		$items                         = array();
		foreach ( $native->posts as $post ) {
			$reference  = array(
				'kind'     => 'attachment',
				'id'       => (int) $post->ID,
				'revision' => null,
			);
			$descriptor = $this->pcov_attachment( $actor, $loaded['form'], $target, $reference, $context );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor;
			} $items[] = $this->pcov_public_descriptor( $descriptor );
		} return array(
			'items'    => $items,
			'total'    => (int) $native->found_posts,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}
	/**
	 * Binds configured per-file metadata to the dependent operation without retaining its text.
	 *
	 * @since 0.1.0
	 * @param array $context Trusted saved form and validated field values.
	 * @return string|\WP_Error Stable digest independent of asset revision updates or a malformed metadata failure.
	 */
	private function pcov_metadata_intent( array $context ): string|\WP_Error {

		$intent = array();
		foreach ( $context['field_values'] ?? array() as $field_id => $value ) {
			$loaded = $this->pcov_form_field( $context['form'], (string) $field_id );
			if ( is_wp_error( $loaded ) || ! is_array( $value ) ) {
				continue; }
			$items   = 'signature' === $loaded['field']['type'] ? array( $value ) : $value;
			$allowed = $loaded['field']['options'][ $loaded['field']['type'] ]['metadata'] ?? array();
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) || ! is_array( $item['asset_ref'] ?? null ) || ! is_array( $item['metadata'] ?? null ) || ! $item['metadata'] ) {
					continue; }
				if ( ! $this->pcov_reference( $item['asset_ref'] ) ) {
					return $this->pcov_error( 'pcov_asset_reference', 400 ); }
				$values = $item['metadata'];
				if ( array_diff( array_keys( $values ), $allowed ) ) {
					return $this->pcov_error( 'pcov_asset_metadata', 400 ); }
				foreach ( $values as $text ) {
					if ( ! is_string( $text ) || strlen( $text ) > 65536 ) {
								return $this->pcov_error( 'pcov_asset_metadata', 400 ); }
				}
				ksort( $values );
				$key = $item['asset_ref']['kind'] . ':' . $item['asset_ref']['id'];
				if ( isset( $intent[ $key ] ) && $intent[ $key ] !== $values ) {
					return $this->pcov_error( 'pcov_asset_metadata', 400 ); }
				$intent[ $key ] = $values;
			}
		}
		ksort( $intent );
		$encoded = wp_json_encode( $intent );
		return false === $encoded ? $this->pcov_error( 'pcov_asset_metadata', 400 ) : hash( 'sha256', $encoded );
	}
}
