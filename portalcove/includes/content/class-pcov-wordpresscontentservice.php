<?php
/**
 * Policy-bound native content commands with durable recovery checkpoints.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pcov-contentbindings.php';
require_once __DIR__ . '/class-pcov-contentindex.php';
require_once __DIR__ . '/class-pcov-contentqueries.php';
require_once __DIR__ . '/class-pcov-contentpreview.php';
require_once __DIR__ . '/class-pcov-contenteditorialchecks.php';
require_once __DIR__ . '/class-pcov-contentduplication.php';

/**
 * Writes configured native content without accepting request-owned authority.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressContentService implements Pcov_ContentService {
	/**
	 * Current native and configured authorization.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Trusted schema loading and validation.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Current native revision repository.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Durable command journal.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Current lifecycle and publication decisions.
	 *
	 * @since 0.1.0
	 * @var Pcov_WorkflowRules
	 */
	private Pcov_WorkflowRules $pcov_workflow;
	/**
	 * Authorized asset resolution and binding.
	 *
	 * @since 0.1.0
	 * @var Pcov_AssetService|null
	 */
	private ?Pcov_AssetService $pcov_assets;
	/**
	 * Atomic posting allowance service.
	 *
	 * @since 0.1.0
	 * @var Pcov_UsageService|null
	 */
	private ?Pcov_UsageService $pcov_usage;
	/**
	 * Direct post-persistence lifecycle handoff.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_lifecycle;
	/**
	 * Optional installed native content form relation.
	 *
	 * @since 0.1.0
	 * @var Pcov_ContentIndex|null
	 */
	private ?Pcov_ContentIndex $pcov_index;
	/**
	 * Fixed selected-field integration dispatcher.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_binding_adapter;


	/**
	 * Constructs explicit content dependencies without registering global hooks.
	 *
	 * @since 0.1.0
	 * @param Pcov_Policy               $policy Current policy.
	 * @param Pcov_FormService          $forms Trusted forms and validator.
	 * @param Pcov_DefinitionRepository $definitions Native revision facts.
	 * @param Pcov_OperationRepository  $operations Durable operation journal.
	 * @param Pcov_WorkflowRules        $workflow Publication and lifecycle rules.
	 * @param Pcov_AssetService|null    $assets Optional asset service; affected writes fail closed without it.
	 * @param Pcov_UsageService|null    $usage Optional atomic allowance service; limited writes require it.
	 * @param callable|null             $lifecycle Optional direct lifecycle persistence callback.
	 * @param Pcov_ContentIndex|null    $index Optional installed indexed content-form relation.
	 * @param callable|null             $binding_adapter Fixed read/prepare/apply dispatcher for selected integrations.
	 */
	public function __construct( Pcov_Policy $policy, Pcov_FormService $forms, Pcov_DefinitionRepository $definitions, Pcov_OperationRepository $operations, Pcov_WorkflowRules $workflow, ?Pcov_AssetService $assets = null, ?Pcov_UsageService $usage = null, ?callable $lifecycle = null, ?Pcov_ContentIndex $index = null, ?callable $binding_adapter = null ) {
		$this->pcov_policy          = $policy;
		$this->pcov_forms           = $forms;
		$this->pcov_definitions     = $definitions;
		$this->pcov_operations      = $operations;
		$this->pcov_workflow        = $workflow;
		$this->pcov_assets          = $assets;
		$this->pcov_usage           = $usage;
		$this->pcov_lifecycle       = null === $lifecycle ? null : \Closure::fromCallable( $lifecycle );
		$this->pcov_index           = $index;
		$this->pcov_binding_adapter = null === $binding_adapter ? null : \Closure::fromCallable( $binding_adapter );
	}

	/**
	 * Lists native records under current policy before totals and pagination.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor.
	 * @param array $query Bounded collection filters.
	 * @param array $context Server-resolved form placement.
	 * @return array|\WP_Error Scoped page of content summaries.
	 */
	public function pcov_list( array $actor, array $query, array $context ): array|\WP_Error {
		$form = $this->pcov_form( $context );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$context['form'] = $form;
		$scope           = $this->pcov_policy->pcov_scope( $actor, 'pcov_content_list', $query, $context );
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		if ( ( $scope['resource_type'] ?? null ) !== $form['target']['type'] ) {
			return $this->pcov_error( 'pcov_scope_mismatch', __( 'This content collection is not available.', 'portalcove' ), 403 );
		}
		$page = ( new Pcov_ContentQueries( $this->pcov_index ) )->pcov_query( $actor, $scope, $query );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$items = array();
		foreach ( $page['items'] as $post ) {
			$target = $this->pcov_target(
				array(
					'kind' => 'post',
					'id'   => $post->ID,
					'type' => $post->post_type,
				),
				$form
			);
			if ( is_wp_error( $target ) ) {
				return $target;
			}
			$context['form'] = $form;
			$decision        = $this->pcov_policy->pcov_decide( $actor, 'pcov_content_read', $target, $context );
			if ( is_wp_error( $decision ) ) {
				return $this->pcov_error( 'pcov_scope_changed', __( 'Content permissions changed. Refresh the list.', 'portalcove' ), 409 );
			}
			$items[] = array(
				'id'          => $post->ID,
				'type'        => $post->post_type,
				'title'       => $post->post_title,
				'state'       => $post->post_status,
				'revision'    => $target['revision'],
				'modified_at' => $post->post_modified_gmt,
			);
		}
		$page['items'] = $items;
		return $page;
	}

	/**
	 * Reads only configured authorized fields, never existing secrets.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor.
	 * @param array $target Requested server-resolved native target.
	 * @param array $context Trusted placement context.
	 * @return array|\WP_Error Allowlisted current content DTO.
	 */
	public function pcov_read( array $actor, array $target, array $context ): array|\WP_Error {
		$form = $this->pcov_form( $context, $target );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$context['form']          = $form;
		$context['field_context'] = $context['field_context'] ?? 'post_edit';
		$current                  = $this->pcov_target( $target, $form );
		if ( is_wp_error( $current ) || null === $current['id'] ) {
			return is_wp_error( $current ) ? $current : $this->pcov_error( 'pcov_content_missing', __( 'The content could not be found.', 'portalcove' ), 404 );
		}
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_content_read', $current, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$post = get_post( $current['id'] );
		if ( ! $this->pcov_forms instanceof Pcov_WordPressFormService ) {
			return $this->pcov_error( 'pcov_content_read_unavailable', __( 'This form cannot be read yet.', 'portalcove' ), 503 );
		}
		$values = $this->pcov_forms->pcov_read_post_values( $actor, $form, $current, $context );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		return array(
			'resource'      => array(
				'kind'     => 'post',
				'id'       => $post->ID,
				'revision' => $current['revision'],
			),
			'type'          => $post->post_type,
			'state'         => $post->post_status,
			'values'        => $values,
			'form_id'       => $form['form_id'],
			'form_revision' => $form['revision'],
		);
	}


	/**
	 * Validates authorized FieldInput once before crossing the internal patch boundary.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor, never request JSON.
	 * @param int   $form_id Server-resolved saved content form ID.
	 * @param array $target Server-resolved native target.
	 * @param array $input Typed public values/clear_fields only.
	 * @param array $context Server-issued operation, action mode and expected revisions.
	 * @return array|\WP_Error Durable authorized content result.
	 */
	public function pcov_submit( array $actor, int $form_id, array $target, array $input, array $context ): array|\WP_Error {
		$context['form_id'] = $form_id;
		$form               = $this->pcov_form( $context );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$context['form'] = $form;
		$current         = $this->pcov_target( $target, $form );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$mode          = $context['mode'] ?? 'final';
		$inline_fields = isset( $context['inline_field_id'] ) ? array( $context['inline_field_id'] ) : array();
		foreach ( $form['schema']['fields'] as $field ) {
			if ( isset( $context['inline_field_id'] ) && ( ( 'terms' === $field['type'] && $field['required'] ) || in_array( $field['type'], array( 'captcha', 'math_captcha' ), true ) ) ) {
				$inline_fields[] = $field['id'];
			}
		}
		if ( isset( $context['inline_field_id'] ) && ( ! is_string( $context['inline_field_id'] ) || 'final' !== $mode || 'user' !== ( $actor['kind'] ?? null ) || null === $current['id'] || ! is_array( $input['values'] ?? null ) || ! is_array( $input['clear_fields'] ?? null ) || array_diff( array_keys( $input['values'] ), $inline_fields ) || array_diff( $input['clear_fields'], $inline_fields ) ) ) {
			return $this->pcov_error( 'pcov_inline_fields', __( 'Open the full form to edit these fields.', 'portalcove' ), 403 );
		}
		$intent = $this->pcov_submission_intent( $actor, $form, $current, $target, $input, $context );
		if ( is_wp_error( $intent ) ) {
			return $intent;
		}
		$recovered = $this->pcov_recover_submission( $actor, $form, $target, $intent, $context );
		if ( null !== $recovered ) {
			return $recovered;
		}
		if ( isset( $context['inline_field_id'] ) && ! $this->pcov_forms instanceof Pcov_WordPressFormService ) {
			return $this->pcov_error( 'pcov_inline_unavailable', __( 'Open the full form to edit this field.', 'portalcove' ), 503 );
		}
		$patch = isset( $context['inline_field_id'] ) ? $this->pcov_forms->pcov_validate_inline( $actor, $form, $current, $input, $context['inline_field_id'] ) : $this->pcov_forms->pcov_validate( $actor, $form, $current, $input, $mode );
		if ( is_wp_error( $patch ) ) {
			return $patch;
		}
		return $this->pcov_apply_validated( $actor, $form, $current, $patch, $context, $this->pcov_row_paths( $form, $input['values'] ?? array(), $current ), $intent );
	}
	/**
	 * Binds the original typed request without persisting its secret or transient values.
	 *
	 * @since 0.1.0
	 * @param array $actor Fresh server-issued actor.
	 * @param array $form Current saved form.
	 * @param array $current Current policy target, with its actual revision.
	 * @param array $original Original ticket target, including its expected revision.
	 * @param array $input Original typed field input.
	 * @param array $context Verified operation context.
	 * @return array|\WP_Error Immutable nonsecret intent or current authorization failure.
	 */
	private function pcov_submission_intent( array $actor, array $form, array $current, array $original, array $input, array $context ): array|\WP_Error {
		$mode     = $context['mode'] ?? 'final';
		$expected = $context['expected_revision'] ?? null;
		if ( ! in_array( $mode, array( 'draft', 'final' ), true ) ||
			array_diff( array_keys( $original ), array( 'kind', 'id', 'type', 'revision' ) ) ||
			( $original['type'] ?? null ) !== $form['target']['type'] ||
			! array_key_exists( 'revision', $original ) || $original['revision'] !== $expected ||
			( null === $original['id'] && null !== $expected ) ||
			( null !== $original['id'] && ( ! is_int( $expected ) || $expected < 1 || $expected > 9007199254740991 ) ) ||
			array_diff( array_keys( $input ), array( 'values', 'clear_fields' ) ) ||
			! is_array( $input['values'] ?? array() ) || ! is_array( $input['clear_fields'] ?? array() ) ||
			! array_is_list( $input['clear_fields'] ?? array() )
		) {
			return $this->pcov_error( 'pcov_form_input', __( 'The submitted form data is invalid.', 'portalcove' ), 422 );
		}
		$operation = 'guest' === ( $actor['kind'] ?? null ) && 'draft' === $mode ? 'pcov_guest_save_draft' : ( null === $original['id'] ? 'pcov_content_create' : 'pcov_content_edit' );
		$decision  = $this->pcov_policy->pcov_decide( $actor, $operation, $current, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		if ( ( $decision['form_revision'] ?? null ) !== $form['revision'] || ! is_array( $decision['allowed_fields'] ?? null ) ) {
			return $this->pcov_error( 'pcov_form_policy', __( 'You cannot submit this form.', 'portalcove' ), 403 );
		}
		$fields = $decision['allowed_fields'];
		foreach ( $fields as $field_id ) {
			if ( ! is_string( $field_id ) ) {
				return $this->pcov_error( 'pcov_form_policy', __( 'You cannot submit this form.', 'portalcove' ), 403 );
			}
		}
		sort( $fields, SORT_STRING );
		$canonical = $this->pcov_submission_value(
			array(
				'values'       => $input['values'] ?? array(),
				'clear_fields' => $input['clear_fields'] ?? array(),
			)
		);
		if ( is_wp_error( $canonical ) ) {
			return $canonical;
		}
		$json = wp_json_encode( $canonical, JSON_PRESERVE_ZERO_FRACTION );
		if ( false === $json || strlen( $json ) > 2097152 ) {
			return $this->pcov_error( 'pcov_form_input', __( 'The submitted form data is invalid.', 'portalcove' ), 422 );
		}
		$intent = array(
			'form_id'             => $form['form_id'],
			'form_revision'       => $form['revision'],
			'mode'                => $mode,
			'duplicate_source_id' => $context['duplicate_source_id'] ?? null,
			'allowed_fields'      => $fields,
			'request_digest'      => hash_hmac( 'sha256', $json, wp_salt( 'nonce' ) ),
		);
		if ( isset( $context['inline_field_id'] ) ) {
			$intent['inline_field_id'] = $context['inline_field_id'];
		}
		return $intent;
	}

	/**
	 * Canonicalizes typed JSON maps while preserving lists, zero and explicit null.
	 *
	 * @since 0.1.0
	 * @param mixed $value Untrusted typed input member.
	 * @param int   $depth Current bounded JSON depth.
	 * @return mixed Canonical typed value or a safe input error.
	 */
	private function pcov_submission_value( mixed $value, int $depth = 0 ): mixed {
		if ( $depth > 32 || is_object( $value ) || is_resource( $value ) || ( is_float( $value ) && ! is_finite( $value ) ) ) {
			return $this->pcov_error( 'pcov_form_input', __( 'The submitted form data is invalid.', 'portalcove' ), 422 );
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( ! array_is_list( $value ) ) {
			ksort( $value, SORT_STRING );
		}
		foreach ( $value as $key => $member ) {
			$normalized = $this->pcov_submission_value( $member, $depth + 1 );
			if ( is_wp_error( $normalized ) ) {
				return $normalized;
			}
			$value[ $key ] = $normalized;
		}
		return $value;
	}

	/**
	 * Recovers only a protected matching completed receipt under current resource access.
	 *
	 * @since 0.1.0
	 * @param array $actor Fresh policy-checked actor.
	 * @param array $form Current enabled saved form.
	 * @param array $original Exact original ticket target.
	 * @param array $intent Original typed request digest and current field grant.
	 * @param array $context Verified parent operation context.
	 * @return array|null|\WP_Error Saved result, absent operation, or a safe refusal.
	 */
	private function pcov_recover_submission( array $actor, array $form, array $original, array $intent, array $context ): array|null|\WP_Error {
		$operation_id = $context['operation_id'] ?? null;
		if ( ! is_string( $operation_id ) ) {
			return $this->pcov_error( 'pcov_operation_invalid', __( 'Refresh the form before submitting.', 'portalcove' ), 400 );
		}
		$existing = $this->pcov_operations->pcov_read_operation( $operation_id );
		if ( is_wp_error( $existing ) || null === $existing ) {
			return $existing;
		}
		$context['operation'] = 'guest' === ( $actor['kind'] ?? null ) && 'draft' === ( $context['mode'] ?? 'final' ) ? 'pcov_guest_save_draft' : ( null === $original['id'] ? 'pcov_content_create' : 'pcov_content_edit' );
		$receipt              = $this->pcov_operations->pcov_claim_operation( $actor, $context, $original, $intent );
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		$result = $receipt['result'] ?? null;
		if ( 'completed' !== ( $receipt['state'] ?? null ) || ! is_array( $result ) ||
			( $receipt['operation_id'] ?? null ) !== $operation_id || ( $result['operation_id'] ?? null ) !== $operation_id ||
			( $result['resource']['kind'] ?? null ) !== 'post' || ! is_int( $result['resource']['id'] ?? null ) ||
			$result['resource']['id'] < 1 || $result['resource']['id'] > 9007199254740991 ||
			( $receipt['resource'] ?? null ) !== $result['resource'] ||
			( $result['data']['form_id'] ?? null ) !== $form['form_id'] ||
			( null !== $original['id'] && $original['id'] !== $result['resource']['id'] )
		) {
			return $this->pcov_error( 'pcov_operation_uncertain', __( 'This submission needs reconciliation before continuing.', 'portalcove' ), 409 );
		}
		$current = $this->pcov_target(
			array(
				'kind' => 'post',
				'id'   => $result['resource']['id'],
			),
			$form
		);
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_content_read', $current, $context );
		return is_wp_error( $decision ) ? $decision : $result;
	}

	/**
	 * Applies an internal validated create or partial-edit command.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor.
	 * @param array $form Internal trusted form reference; reloaded before use.
	 * @param array $target Server-resolved target reference.
	 * @param array $patch Internal FormService result only; HTTP routes use pcov_submit.
	 * @param array $context Server-issued operation and expected revisions.
	 * @return array|\WP_Error Durable content result or safe refusal/reconciliation error.
	 */
	public function pcov_apply_patch( array $actor, array $form, array $target, array $patch, array $context ): array|\WP_Error {
		return $this->pcov_apply_validated( $actor, $form, $target, $patch, $context );
	}

	/**
	 * Executes one validated patch with internally derived new-row provenance.
	 *
	 * @since 0.1.0
	 * @param array      $actor Current actor.
	 * @param array      $form Internal form identity, reloaded below.
	 * @param array      $target Current post identity.
	 * @param array      $patch FormService-validated patch.
	 * @param array      $context Server command context.
	 * @param array|null $new_row_paths Original null-row paths derived inside pcov_submit.
	 * @param array|null $submission_intent Immutable original HTTP input intent, derived only inside pcov_submit.
	 * @return array|\WP_Error Durable write result.
	 */
	private function pcov_apply_validated( array $actor, array $form, array $target, array $patch, array $context, ?array $new_row_paths = null, ?array $submission_intent = null ): array|\WP_Error {
		$context['form_id']       = $form['form_id'] ?? null;
		$context['form_revision'] = $form['revision'] ?? null;
		$trusted                  = $this->pcov_form( $context );
		if ( is_wp_error( $trusted ) ) {
			return $trusted;
		}
		$current = $this->pcov_target( $target, $trusted );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$context['form'] = $trusted;
		$mode            = $context['mode'] ?? 'final';
		$operation       = 'guest' === ( $actor['kind'] ?? null ) && 'draft' === $mode ? 'pcov_guest_save_draft' : ( null === $current['id'] ? 'pcov_content_create' : 'pcov_content_edit' );
		if ( ! in_array( $mode, array( 'draft', 'final' ), true ) ) {
			return $this->pcov_error( 'pcov_invalid_mode', __( 'Choose a valid submission action.', 'portalcove' ), 422 );
		}
		$decision = $this->pcov_policy->pcov_decide( $actor, $operation, $current, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		if ( ! isset( $patch['values'], $patch['present_fields'], $patch['clear_fields'] ) || ! is_array( $patch['values'] ) || ! is_array( $patch['present_fields'] ) || ! is_array( $patch['clear_fields'] ) || ! array_is_list( $patch['present_fields'] ) || ! array_is_list( $patch['clear_fields'] ) || array_diff( array_keys( $patch['values'] ), $patch['present_fields'] ) || array_diff( $patch['clear_fields'], $patch['present_fields'] ) ) {
			return $this->pcov_error( 'pcov_internal_patch', __( 'The validated content change is invalid.', 'portalcove' ), 422 );
		}
		if ( isset( $context['inline_field_id'] ) && ( array_diff( array_keys( $patch['values'] ), array( $context['inline_field_id'] ) ) || array_diff( $patch['clear_fields'], array( $context['inline_field_id'] ) ) ) ) {
			return $this->pcov_error( 'pcov_inline_fields', __( 'Open the full form to edit these fields.', 'portalcove' ), 403 );
		}
		$validated     = $patch;
		$new_row_paths = array_values( array_unique( array_merge( $new_row_paths ?? array(), $this->pcov_row_paths( $trusted, $validated['values'], $current ) ) ) );
		$plan          = ( new Pcov_ContentBindings() )->pcov_plan( $trusted, $validated, $decision['allowed_fields'] ?? array() );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$proposed     = array(
			'mode'               => $mode,
			'initial_submission' => null === $current['id'] || '1' !== get_post_meta( $current['id'], '_pcov_accepted', true ),
		);
		$expiry_field = $trusted['workflow']['expiry']['field_id'] ?? null;
		if ( 'user' === ( $trusted['workflow']['expiry']['mode'] ?? null ) && null !== $expiry_field ) {
			$expiry_schema = null;
			foreach ( $trusted['schema']['fields'] as $field ) {
				if ( $field['id'] === $expiry_field && 'date' === $field['type'] && 'none' === $field['binding']['kind'] ) {
					$expiry_schema = $field;
				}
			}
			if ( null === $expiry_schema || ! in_array( $expiry_field, $decision['allowed_fields'] ?? array(), true ) ) {
				return $this->pcov_error( 'pcov_expiry_field', __( 'The configured expiry date field is not available.', 'portalcove' ), 422 );
			}
			if ( array_key_exists( $expiry_field, $validated['values'] ) ) {
				$proposed['expiry_at'] = '' === $validated['values'][ $expiry_field ] ? '' : $validated['values'][ $expiry_field ] . ' 00:00:00';
			}
			if ( in_array( $expiry_field, $validated['clear_fields'], true ) ) {
				$proposed['expiry_at'] = '';
			}
		}
		foreach ( array(
			'post_status'    => 'status',
			'post_date'      => 'post_date',
			'comment_status' => 'comment_status',
		) as $native => $key ) {
			if ( array_key_exists( $native, $plan['native'] ) ) {
				$proposed[ $key ] = $plan['native'][ $native ];
				if ( 'post_date' === $key && is_string( $proposed[ $key ] ) && 10 === strlen( $proposed[ $key ] ) ) {
					$proposed[ $key ] .= ' 00:00:00';
				}
			}
		}
		$context['operation']       = $operation;
		$journal_target             = $current;
		$journal_target['revision'] = $context['expected_revision'] ?? null;
		$intent_state               = array(
			'status'      => $proposed['status'] ?? 'default',
			'schedule_at' => $proposed['post_date'] ?? null,
			'mode'        => $mode,
		);
		$receipt                    = $this->pcov_operations->pcov_claim_operation( $actor, $context, $journal_target, $submission_intent ?? $this->pcov_intent( $trusted, $validated, $intent_state, $context, $new_row_paths ) );
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( 'completed' === ( $receipt['state'] ?? null ) && is_array( $receipt['result'] ?? null ) ) {
			if ( null !== $submission_intent ) {
				return $this->pcov_recover_submission( $actor, $trusted, $journal_target, $submission_intent, $context ) ?? $this->pcov_error( 'pcov_operation_uncertain', __( 'This submission needs reconciliation before continuing.', 'portalcove' ), 409 );
			}
			return $receipt['result'];
		}
		$workflow = $this->pcov_workflow->pcov_evaluate( $actor, $operation, $current, $trusted, $proposed );
		if ( is_wp_error( $workflow ) ) {
			$this->pcov_operations->pcov_checkpoint_operation(
				$receipt['operation_id'],
				$receipt['revision'],
				array(
					'phase' => 'validated',
					'state' => 'failed',
				)
			);
			return $workflow;
		}
		return $this->pcov_write( $actor, $trusted, $current, $plan, $workflow, $validated, $context, $operation, $receipt );
	}

	/**
	 * Executes an explicitly permitted status, trash, restore or delete command.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor.
	 * @param array  $target Current native target.
	 * @param string $state Exact registered destination or delete/untrash/unlock action.
	 * @param array  $context Server-issued command context.
	 * @return array|\WP_Error Durable transition result.
	 */
	public function pcov_transition( array $actor, array $target, string $state, array $context ): array|\WP_Error {
		$form = $this->pcov_form( $context, $target );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$context['form'] = $form;
		if ( 'post' !== ( $target['kind'] ?? null ) || ! is_int( $target['id'] ?? null ) || 1 > $target['id'] ) {
			return $this->pcov_error( 'pcov_invalid_target', __( 'Choose valid content.', 'portalcove' ), 422 );
		}
		$operations           = array(
			'trash'   => 'pcov_content_trash',
			'untrash' => 'pcov_content_untrash',
			'delete'  => 'pcov_content_delete',
			'unlock'  => 'pcov_content_transition',
		);
		$operation            = $operations[ $state ] ?? 'pcov_content_transition';
		$context['operation'] = $operation;
		$journal_target       = array(
			'kind'     => 'post',
			'id'       => $target['id'],
			'type'     => $form['target']['type'],
			'revision' => $context['expected_revision'] ?? null,
		);
		$receipt              = $this->pcov_operations->pcov_claim_operation(
			$actor,
			$context,
			$journal_target,
			array(
				'action'         => $state,
				'form_id'        => $form['form_id'],
				'form_revision'  => $form['revision'],
				'clear_schedule' => true === ( $context['clear_schedule'] ?? false ),
			)
		);
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( 'completed' === ( $receipt['state'] ?? null ) && is_array( $receipt['result'] ?? null ) ) {
			return $receipt['result'];
		}
		$context['form'] = $form;
		$current         = $this->pcov_target( $target, $form );
		if ( is_wp_error( $current ) ) {
			return $this->pcov_prewrite_failure( $receipt, $current );
		}
		$decision = $this->pcov_policy->pcov_decide( $actor, $operation, $current, $context );
		if ( is_wp_error( $decision ) ) {
			return $this->pcov_prewrite_failure( $receipt, $decision );
		}
		if ( in_array( $state, array( 'trash', 'untrash', 'delete', 'unlock' ), true ) ) {
			return $this->pcov_special_transition( $actor, $form, $current, $state, $context, $receipt );
		}
		$validated = $this->pcov_forms->pcov_validate(
			$actor,
			$form,
			$current,
			array(
				'values'       => array(),
				'clear_fields' => array(),
			),
			'final'
		);
		if ( is_wp_error( $validated ) ) {
			return $this->pcov_prewrite_failure( $receipt, $validated );
		}
		$workflow = $this->pcov_workflow->pcov_evaluate(
			$actor,
			$operation,
			$current,
			$form,
			array(
				'status'             => $state,
				'mode'               => 'final',
				'initial_submission' => '1' !== get_post_meta( $current['id'], '_pcov_accepted', true ),
				'clear_schedule'     => true === ( $context['clear_schedule'] ?? false ),
			)
		);
		if ( is_wp_error( $workflow ) ) {
			return $this->pcov_prewrite_failure( $receipt, $workflow );
		}
		$plan = array(
			'native'    => array(),
			'meta'      => array(),
			'taxonomy'  => array(),
			'assets'    => array(),
			'field_ids' => array(),
			'secrets'   => array(),
		);
		return $this->pcov_write(
			$actor,
			$form,
			$current,
			$plan,
			$workflow,
			array(
				'values'         => array(),
				'present_fields' => array(),
				'clear_fields'   => array(),
			),
			$context,
			$operation,
			$receipt
		);
	}

	/**
	 * Duplicates only supported configured fields into a safe new draft.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor.
	 * @param array $target Authorized source object.
	 * @param array $context New server-issued duplicate command.
	 * @return array|\WP_Error New draft result without source changes.
	 */
	public function pcov_duplicate( array $actor, array $target, array $context ): array|\WP_Error {
		$form = $this->pcov_form( $context, $target );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$context['form'] = $form;
		$context['form'] = $form;
		$current         = $this->pcov_target( $target, $form );
		if ( is_wp_error( $current ) || null === $current['id'] ) {
			return is_wp_error( $current ) ? $current : $this->pcov_error( 'pcov_content_missing', __( 'The source content could not be found.', 'portalcove' ), 404 );
		}
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_content_duplicate', $current, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$values = ( new Pcov_ContentDuplication() )->pcov_values( get_post( $current['id'] ), $form, $decision['allowed_fields'] ?? array() );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		$context['mode']                = 'draft';
		$context['duplicate_source_id'] = $current['id'];
		$context['expected_revision']   = null;
		return $this->pcov_submit(
			$actor,
			$form['form_id'],
			array(
				'kind'     => 'post',
				'id'       => null,
				'type'     => $current['type'],
				'revision' => null,
			),
			array(
				'values'       => $values,
				'clear_fields' => array(),
			),
			$context
		);
	}

	/**
	 * Rechecks private preview authority without creating a public preview URL.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor/session.
	 * @param array $target Authorized persisted object.
	 * @param array $context Current placement context.
	 * @return array|\WP_Error Finite preview document.
	 */
	public function pcov_preview( array $actor, array $target, array $context ): array|\WP_Error {
		$form = $this->pcov_form( $context, $target );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$context['form'] = $form;
		$context['form'] = $form;
		$current         = $this->pcov_target( $target, $form );
		if ( is_wp_error( $current ) || null === $current['id'] ) {
			return is_wp_error( $current ) ? $current : $this->pcov_error( 'pcov_content_missing', __( 'The content could not be found.', 'portalcove' ), 404 );
		}
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_content_preview', $current, $context );
		return is_wp_error( $decision ) ? $decision : ( new Pcov_ContentPreview() )->pcov_build( $actor, get_post( $current['id'] ) );
	}

	/**
	 * Applies one prevalidated write with checkpoints before native side effects.
	 *
	 * @since 0.1.0
	 * @param array      $actor Server actor.
	 * @param array      $form Trusted form.
	 * @param array      $target Current post target.
	 * @param array      $plan Bounded field write plan.
	 * @param array      $workflow Current workflow decision.
	 * @param array      $patch Internal validated values, never journaled wholesale.
	 * @param array      $context Server-issued command and revision context.
	 * @param string     $operation Fixed content command.
	 * @param array|null $claimed Optional already claimed internal operation receipt.
	 * @return array|\WP_Error Durable result or a reconciliation refusal.
	 */
	private function pcov_write( array $actor, array $form, array $target, array $plan, array $workflow, array $patch, array $context, string $operation, ?array $claimed = null ): array|\WP_Error {
		$plan      += array(
			'rich'       => array(),
			'rich_roots' => array(),
			'bindings'   => array(),
		);
		$visibility = get_post_status_object( $workflow['status'] )->public ? 'public' : 'private';
		if ( 'public' === $visibility && null !== $target['id'] ) {
			$expanded = $this->pcov_public_assets( $actor, $form, $target, $plan, $context, $operation );
			if ( is_wp_error( $expanded ) ) {
				return $this->pcov_prewrite_failure( $claimed, $expanded );
			}
			$plan = $expanded;
		}
		$plan = $this->pcov_prepare_rich( $actor, $form, $target, $plan );
		if ( is_wp_error( $plan ) ) {
			return $this->pcov_prewrite_failure( $claimed, $plan ); }
		$native = $this->pcov_native_plan( $actor, $form, $target, $plan['native'], $workflow );
		if ( is_wp_error( $native ) ) {
			return $this->pcov_prewrite_failure( $claimed, $native );
		}
		$assets = $this->pcov_asset_refs( $actor, $form, $target, $plan['assets'] );
		if ( is_wp_error( $assets ) ) {
			return $this->pcov_prewrite_failure( $claimed, $assets );
		}
		$all_assets = array();
		foreach ( $assets as $reference ) {
			$all_assets[ $reference['kind'] . ':' . $reference['id'] ] = $reference;
		} foreach ( $plan['rich'] as $entry ) {
			foreach ( $entry['markers'] as $marker ) {
				$reference = $marker['asset_ref'];
				$all_assets[ $reference['kind'] . ':' . $reference['id'] ] = $reference;
			}
		} $assets = array_values( $all_assets );
		if ( ( null !== $workflow['schedule_at'] || null !== $workflow['expiry'] || true === ( $workflow['clear_schedule'] ?? false ) ) && null === $this->pcov_lifecycle ) {
			return $this->pcov_prewrite_failure( $claimed, $this->pcov_error( 'pcov_lifecycle_unavailable', __( 'The scheduled content workflow is not available yet.', 'portalcove' ), 503 ) );
		}
		if ( $workflow['required_buckets'] && null === $this->pcov_usage ) {
			return $this->pcov_prewrite_failure( $claimed, $this->pcov_error( 'pcov_usage_unavailable', __( 'The posting allowance service is not available yet.', 'portalcove' ), 503 ) );
		}
		$existing  = null === $target['id'] ? null : get_post( $target['id'] );
		$effective = array(
			'post_type'    => $target['type'],
			'post_title'   => $native['post_title'] ?? ( $existing instanceof \WP_Post ? $existing->post_title : '' ),
			'post_content' => $native['post_content'] ?? ( $existing instanceof \WP_Post ? $existing->post_content : '' ),
		);
		$editorial = ( new Pcov_ContentEditorialChecks() )->pcov_check( $form['workflow']['editorial'] ?? array(), $effective, $target['id'] ?? 0 );
		if ( is_wp_error( $editorial ) ) {
			return $this->pcov_prewrite_failure( $claimed, $editorial );
		}
		$context['operation']       = $operation;
		$intent                     = $this->pcov_intent( $form, $patch, $workflow, $context );
		$journal_target             = $target;
		$journal_target['revision'] = $context['expected_revision'] ?? null;
		$receipt                    = $claimed ?? $this->pcov_operations->pcov_claim_operation( $actor, $context, $journal_target, $intent );
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( 'completed' === ( $receipt['state'] ?? null ) && is_array( $receipt['result'] ?? null ) ) {
			return $receipt['result'];
		}
		$lock_key   = null === $target['id'] ? null : 'pcov_content_write_' . $target['id'];
		$lock_value = $receipt['operation_id'];
		if ( null !== $lock_key && ! add_option( $lock_key, $lock_value, '', false ) ) {
			$this->pcov_operations->pcov_checkpoint_operation(
				$receipt['operation_id'],
				$receipt['revision'],
				array(
					'phase' => 'validated',
					'state' => 'failed',
				)
			);
			return $this->pcov_error( 'pcov_content_busy', __( 'This content is being saved or needs reconciliation. Refresh before trying again.', 'portalcove' ), 409 );
		}
		$reservation = null;
		$uncertain   = false;
		$resource    = null;
		try {
			$revision = null === $target['id'] ? null : $this->pcov_definitions->pcov_object_revision( 'post', $target['id'] );
			if ( is_wp_error( $revision ) || ( $context['expected_revision'] ?? null ) !== $revision ) {
				$this->pcov_operations->pcov_checkpoint_operation(
					$receipt['operation_id'],
					$receipt['revision'],
					array(
						'phase' => 'validated',
						'state' => 'failed',
					)
				);
				return is_wp_error( $revision ) ? $revision : $this->pcov_error( 'pcov_revision_conflict', __( 'This content changed. Reload it before saving.', 'portalcove' ), 409 );
			}
			$native_lock = $this->pcov_native_lock( $actor, $target );
			if ( is_wp_error( $native_lock ) ) {
				return $this->pcov_prewrite_failure( $receipt, $native_lock );
			}
			$recheck = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
			if ( is_wp_error( $recheck ) ) {
				$this->pcov_operations->pcov_checkpoint_operation(
					$receipt['operation_id'],
					$receipt['revision'],
					array(
						'phase' => 'validated',
						'state' => 'failed',
					)
				);
				return $recheck;
			}
			$binding_prepared = null;
			if ( $plan['bindings'] ) {
				if ( null === $this->pcov_binding_adapter ) {
					return $this->pcov_prewrite_failure( $receipt, $this->pcov_error( 'pcov_adapter_required', __( 'The selected field integration is unavailable.', 'portalcove' ), 503 ) );
				}
				$binding_prepared = ( $this->pcov_binding_adapter )( 'prepare', $actor, $form, $target, $plan['bindings'], $context );
				if ( is_wp_error( $binding_prepared ) || ! is_array( $binding_prepared ) ) {
					return $this->pcov_prewrite_failure( $receipt, is_wp_error( $binding_prepared ) ? $binding_prepared : $this->pcov_error( 'pcov_adapter_required', __( 'The selected field integration is unavailable.', 'portalcove' ), 503 ) );
				}
			}
			$guest_agreements = null;
			if ( 'guest' === ( $actor['kind'] ?? null ) && 'final' === $workflow['mode'] ) {
				$guest_agreements = $this->pcov_guest_agreements( $form['schema']['fields'], $patch['values'], $recheck['allowed_fields'] ?? array() );
				if ( ! is_wp_error( $guest_agreements ) && strlen( (string) wp_json_encode( $guest_agreements ) ) > 49152 ) {
					$guest_agreements = $this->pcov_error( 'pcov_agreement_size', __( 'This form agreement record is too large. Contact the site owner.', 'portalcove' ), 422 );
				}
				if ( is_wp_error( $guest_agreements ) ) {
					return $this->pcov_prewrite_failure( $receipt, $guest_agreements );
				}
			}
			if ( $workflow['required_buckets'] ) {
				$reservation = $this->pcov_usage->pcov_reserve( $actor, $target, $workflow['required_buckets'], $context );
				if ( is_wp_error( $reservation ) ) {
					$this->pcov_operations->pcov_checkpoint_operation(
						$receipt['operation_id'],
						$receipt['revision'],
						array(
							'phase' => 'validated',
							'state' => 'failed',
						)
					);
					return $reservation;
				}
			}
			$next = $this->pcov_operations->pcov_checkpoint_operation( $receipt['operation_id'], $receipt['revision'], array( 'phase' => 'persisting' ) );
			if ( is_wp_error( $next ) ) {
				if ( is_array( $reservation ) ) {
					$this->pcov_usage->pcov_release( $actor, $reservation, $context );
				}
				return $next;
			}
			$receipt   = $next;
			$uncertain = true;
			if ( null === $target['id'] ) {
				$native['post_type']   = $target['type'];
				$native['post_status'] = 'draft';
				$native['meta_input']  = array(
					'_pcov_operation_id' => $receipt['operation_id'],
					'_pcov_form_id'      => $form['form_id'],
				);
				if ( 'guest' === ( $actor['kind'] ?? null ) ) {
					$native['meta_input']['_pcov_guest_scope_id']      = $actor['authority_id'];
					$native['meta_input']['_pcov_guest_form_revision'] = $form['revision'];
				}
				$post_id = wp_insert_post( wp_slash( $native ), true );
			} else {
				$native['ID'] = $target['id'];
				$post_id      = wp_update_post( wp_slash( $native ), true );
			}
			if ( is_wp_error( $post_id ) || ! is_int( $post_id ) || 1 > $post_id ) {
				return $this->pcov_uncertain( $receipt, null );
			}
			$resource = array(
				'kind'     => 'post',
				'id'       => $post_id,
				'revision' => null,
			);
			if ( null === $lock_key ) {
				$lock_key = 'pcov_content_write_' . $post_id;
				if ( ! add_option( $lock_key, $lock_value, '', false ) ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
			}
			$next = $this->pcov_operations->pcov_checkpoint_operation(
				$receipt['operation_id'],
				$receipt['revision'],
				array(
					'phase'    => 'persisted',
					'resource' => $resource,
				)
			);
			if ( is_wp_error( $next ) ) {
				return $this->pcov_uncertain( $receipt, $resource );
			}
			$receipt = $next;
			if ( null !== $this->pcov_index ) {
				$origin = get_post_meta( $post_id, '_pcov_form_id', true );
				if ( '' === $origin ) {
					update_post_meta( $post_id, '_pcov_form_id', $form['form_id'] );
					$origin = get_post_meta( $post_id, '_pcov_form_id', true );
				}
				if ( ! is_string( $origin ) || 1 !== preg_match( '/^[1-9][0-9]{0,15}$/D', $origin ) || is_wp_error( $this->pcov_index->pcov_bind( $post_id, (int) $origin ) ) ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
			}
			foreach ( $plan['meta'] as $key => $change ) {
				if ( $change['clear'] ) {
					delete_post_meta( $post_id, $key );
					if ( metadata_exists( 'post', $post_id, $key ) ) {
						return $this->pcov_uncertain( $receipt, $resource );
					}
				} else {
					$result = update_post_meta( $post_id, $key, wp_slash( $change['value'] ) );
					if ( false === $result && ! $this->pcov_meta_equal( get_post_meta( $post_id, $key, true ), $change['value'] ) ) {
						return $this->pcov_uncertain( $receipt, $resource );
					}
				}
			}
			if ( is_array( $binding_prepared ) ) {
				$binding_target = array(
					'kind'     => 'post',
					'type'     => $target['type'],
					'id'       => $post_id,
					'revision' => $this->pcov_definitions->pcov_object_revision( 'post', $post_id ),
				);
				$binding_saved  = is_wp_error( $binding_target['revision'] ) ? $binding_target['revision'] : ( $this->pcov_binding_adapter )( 'apply', $actor, $form, $binding_target, $binding_prepared, $context );
				if ( true !== $binding_saved ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
			}
			if ( null !== ( $workflow['post_format'] ?? null ) ) {
				$format          = set_post_format( $post_id, $workflow['post_format'] );
				$expected_format = 'standard' === $workflow['post_format'] ? false : $workflow['post_format'];
				if ( is_wp_error( $format ) || get_post_format( $post_id ) !== $expected_format ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
			}
			$terms = ( new Pcov_ContentBindings() )->pcov_terms( $post_id, $form, $plan['taxonomy'] );
			if ( is_wp_error( $terms ) ) {
				return $this->pcov_uncertain( $receipt, $resource );
			}
			$next = $this->pcov_operations->pcov_checkpoint_operation(
				$receipt['operation_id'],
				$receipt['revision'],
				array(
					'phase'    => 'finalizing',
					'resource' => $resource,
				)
			);
			if ( is_wp_error( $next ) ) {
				return $this->pcov_uncertain( $receipt, $resource );
			}
			$receipt = $next;
			$final   = wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => $workflow['persist_status'],
				),
				true
			);
			if ( is_wp_error( $final ) || 0 === $final ) {
				return $this->pcov_uncertain( $receipt, $resource );
			}
			$bound_descriptors = array();
			if ( $assets ) {
				$asset_context                        = $context;
				$asset_context['parent_operation_id'] = $receipt['operation_id'];
				$asset_context['form']                = $form;
				$asset_context['field_values']        = array();
				foreach ( $plan['assets'] as $field_id => $asset_change ) {
					if ( ! str_contains( $field_id, ':' ) && ! $asset_change['clear'] ) {
						$asset_context['field_values'][ $field_id ] = isset( $asset_change['value']['kind'] ) ? array( array( 'asset_ref' => $asset_change['value'] ) ) : $asset_change['value'];
					}
				}
				$rich_seen   = array();
				$rich_helper = new Pcov_RichMedia( $this->pcov_assets, $this->pcov_forms, $this->pcov_policy );
				foreach ( $plan['rich'] as $entry ) {
					foreach ( $entry['markers'] as $marker ) {
						$key = $entry['field_id'] . ':' . $marker['asset_ref']['id'];
						if ( isset( $rich_seen[ $key ] ) ) {
							continue;
						} $placeholder = $rich_helper->pcov_placeholder( $marker['asset_ref'], $marker['kind'], $marker['alt'] );
						if ( is_wp_error( $placeholder ) ) {
							return $this->pcov_uncertain( $receipt, $resource );
						} $rich_seen[ $key ]                                 = true;
						$asset_context['field_values'][ $entry['field_id'] ] = ( $asset_context['field_values'][ $entry['field_id'] ] ?? '' ) . $placeholder; }
				}
				$bound = $this->pcov_assets->pcov_bind(
					$actor,
					$assets,
					array(
						'kind'     => 'post',
						'id'       => $post_id,
						'type'     => $target['type'],
						'revision' => $target['revision'],
					),
					$visibility,
					$asset_context
				);
				if ( is_wp_error( $bound ) ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
				foreach ( $bound['data']['assets'] ?? array() as $descriptor ) {
					if ( isset( $descriptor['asset']['kind'], $descriptor['asset']['id'] ) ) {
						$bound_descriptors[ $descriptor['asset']['kind'] . ':' . $descriptor['asset']['id'] ] = $descriptor;
					}
				}
			}
			$bound_target = array(
				'kind'     => 'post',
				'id'       => $post_id,
				'type'     => $target['type'],
				'revision' => $target['revision'],
			);
			$refreshed    = $this->pcov_finish_rich( $actor, $form, $bound_target, $plan, $bound_descriptors, $visibility );
			if ( is_wp_error( $refreshed ) || is_wp_error( $this->pcov_persist_rich( $post_id, $plan, $refreshed ) ) ) {
				return $this->pcov_uncertain( $receipt, $resource ); }
			$plan = $refreshed;
			foreach ( $plan['assets'] as $field_id => $asset_change ) {
				if ( ! $asset_change['featured'] ) {
					continue;
				}
				if ( $asset_change['clear'] ) {
					delete_post_thumbnail( $post_id );
					delete_post_meta( $post_id, '_pcov_pending_featured' );
					$expected_thumbnail = 0;
				} else {
					$ref = $asset_change['value'];
					if ( 'private_asset' === $ref['kind'] && 'private' === $visibility ) {
						$pending = array(
							'form_id'       => $form['form_id'],
							'form_revision' => $form['revision'],
							'field_id'      => explode( ':', $field_id )[0],
							'asset_ref'     => $ref,
						);
						update_post_meta( $post_id, '_pcov_pending_featured', $pending );
						if ( get_post_meta( $post_id, '_pcov_pending_featured', true ) !== $pending ) {
							return $this->pcov_uncertain( $receipt, $resource );
						}
						continue;
					}
					$attachment_id = 'attachment' === $ref['kind'] ? $ref['id'] : null;
					if ( null === $attachment_id ) {
						$descriptor    = $bound_descriptors[ $ref['kind'] . ':' . $ref['id'] ] ?? array();
						$attachment_id = $descriptor['promoted_attachment_id'] ?? null;
					}
					if ( ! is_int( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
						return $this->pcov_uncertain( $receipt, $resource );
					}
					set_post_thumbnail( $post_id, $attachment_id );
					delete_post_meta( $post_id, '_pcov_pending_featured' );
					$expected_thumbnail = $attachment_id;
				}
				if ( (int) get_post_thumbnail_id( $post_id ) !== $expected_thumbnail ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
			}
			if ( null !== $this->pcov_lifecycle ) {
				$lifecycle = ( $this->pcov_lifecycle )( $post_id, $form, $workflow, $context, null === $target['id'] );
				if ( is_wp_error( $lifecycle ) ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
			}
			$revision = $this->pcov_definitions->pcov_bump_object_revision( 'post', $post_id );
			if ( is_wp_error( $revision ) ) {
				return $this->pcov_uncertain( $receipt, $resource );
			}
			$resource['revision'] = $revision;
			if ( is_array( $reservation ) ) {
				$committed = $this->pcov_usage->pcov_commit( $actor, $reservation, $resource, $context );
				if ( is_wp_error( $committed ) ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
			}
			if ( 'final' === $workflow['mode'] ) {
				update_post_meta( $post_id, '_pcov_accepted', '1' );
				if ( '1' !== get_post_meta( $post_id, '_pcov_accepted', true ) ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
			}
			$result = array(
				'operation_id' => $receipt['operation_id'],
				'effect'       => null === $target['id'] ? 'created' : 'updated',
				'resource'     => $resource,
				'state'        => get_post_status( $post_id ),
				'data'         => array(
					'form_id'        => $form['form_id'],
					'workflow_state' => null !== $workflow['schedule_at'] ? 'scheduled' : get_post_status( $post_id ),
					'schedule_at'    => $workflow['schedule_at'],
				),
				'warnings'     => array(),
			);
			if ( is_array( $guest_agreements ) ) {
				$result['data']['guest_agreement'] = array(
					'version'       => 1,
					'actor_key'     => $actor['key'],
					'scope_id'      => $actor['authority_id'],
					'form_id'       => $form['form_id'],
					'form_revision' => $form['revision'],
					'operation_id'  => $receipt['operation_id'],
					'resource'      => $resource,
					'agreements'    => $guest_agreements,
				);
			}
			$completed = $this->pcov_operations->pcov_complete_operation( $receipt['operation_id'], $receipt['revision'], $result );
			if ( is_wp_error( $completed ) ) {
				return $this->pcov_uncertain( $receipt, $resource );
			}
			$uncertain = false;
			return $result;
		} catch ( \Throwable $exception ) {
			if ( $uncertain ) {
				return $this->pcov_uncertain( $receipt, $resource );
			}
			$this->pcov_operations->pcov_checkpoint_operation(
				$receipt['operation_id'],
				$receipt['revision'],
				array(
					'phase' => 'validated',
					'state' => 'failed',
				)
			);
			return $this->pcov_error( 'pcov_content_unavailable', __( 'The content could not be saved. Please try again later.', 'portalcove' ), 503 );
		} finally {
			if ( ! $uncertain && null !== $lock_key && get_option( $lock_key ) === $lock_value ) {
				delete_option( $lock_key );
			}
		}
	}

	/**
	 * Captures only selected required Terms from the actual final validated patch.
	 *
	 * @since 0.1.0
	 * @param array  $fields Current saved field definitions.
	 * @param array  $values Actual C09 validated values, never raw browser declarations.
	 * @param array  $allowed Fresh policy-approved field IDs.
	 * @param string $path Stable nested row path.
	 * @return array|\WP_Error Nonsecret immutable agreement facts or a changed-field refusal.
	 */
	private function pcov_guest_agreements( array $fields, array $values, array $allowed, string $path = '' ): array|\WP_Error {
		$records = array();
		foreach ( $fields as $field ) {
			$id = $field['id'];
			if ( ! array_key_exists( $id, $values ) ) {
				continue;
			}
			if ( 'terms' === $field['type'] && true === $field['required'] ) {
				if ( true !== $values[ $id ] || ! in_array( $id, $allowed, true ) || $field['hidden'] || $field['read_only'] ) {
					return $this->pcov_error( 'pcov_agreement_changed', __( 'The required terms changed. Reload before confirming them.', 'portalcove' ), 409 );
				}
				$options   = $field['options']['terms'];
				$records[] = array(
					'field_id'       => $id,
					'path'           => $path . '/values/' . $id,
					'terms_revision' => $options['revision'],
					'text_digest'    => hash( 'sha256', $options['text'] ),
					'link_url'       => $options['link_url'],
				);
			} elseif ( in_array( $field['type'], array( 'repeat', 'table' ), true ) && is_array( $values[ $id ] ) ) {
				$options = $field['options'][ $field['type'] ];
				foreach ( $values[ $id ] as $index => $row ) {
					$nested = $this->pcov_guest_agreements( $options[ 'repeat' === $field['type'] ? 'children' : 'columns' ], $row['values'] ?? array(), $allowed, $path . '/values/' . $id . '/' . $index );
					if ( is_wp_error( $nested ) ) {
						return $nested;
					}
					$records = array_merge( $records, $nested );
				}
			}
		}
		return $records;
	}

	/**
	 * Reloads the saved form using only its server-resolved identity/revision.
	 *
	 * @since 0.1.0
	 * @param array $context Trusted placement or operation context.
	 * @param array $target Optional persisted native target for its saved form relation.
	 * @return array|\WP_Error Current enabled trusted form.
	 */
	private function pcov_form( array $context, array $target = array() ): array|\WP_Error {
		$id = $context['form_id'] ?? null;
		if ( null === $id && isset( $target['id'] ) && is_int( $target['id'] ) && 0 < $target['id'] ) {
			$stored = get_post_meta( $target['id'], '_pcov_form_id', true );
			$id     = is_numeric( $stored ) ? (int) $stored : null;
		}
		if ( ! is_int( $id ) || 1 > $id ) {
			return $this->pcov_error( 'pcov_form_required', __( 'Choose a configured content form.', 'portalcove' ), 422 );
		}
		$form = $this->pcov_forms->pcov_load( $id, $context['form_revision'] ?? null );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( 'enabled' !== ( $form['status'] ?? null ) || 'post' !== ( $form['target']['kind'] ?? null ) || ! isset( $form['target']['type'] ) || ! is_string( $form['target']['type'] ) ) {
			return $this->pcov_error( 'pcov_form_unavailable', __( 'This content form is not available.', 'portalcove' ), 403 );
		}
		return $form;
	}

	/**
	 * Resolves the actual native subtype and current logical revision.
	 *
	 * @since 0.1.0
	 * @param array $target Server target reference.
	 * @param array $form Reloaded form.
	 * @return array|\WP_Error Current native target, with null ID only for explicit creation.
	 */
	private function pcov_target( array $target, array $form ): array|\WP_Error {
		if ( 'post' !== ( $target['kind'] ?? null ) || ! array_key_exists( 'id', $target ) ) {
			return $this->pcov_error( 'pcov_invalid_target', __( 'Choose valid content.', 'portalcove' ), 422 );
		}
		$type = $form['target']['type'];
		if ( ! post_type_exists( $type ) || in_array( $type, array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset' ), true ) || str_starts_with( $type, 'pcov_' ) || str_starts_with( $type, 'wp_' ) ) {
			return $this->pcov_error( 'pcov_type_denied', __( 'This content type is not available here.', 'portalcove' ), 403 );
		}
		if ( null === $target['id'] ) {
			return array(
				'kind'     => 'post',
				'id'       => null,
				'type'     => $type,
				'revision' => null,
			);
		}
		if ( ! is_int( $target['id'] ) || 1 > $target['id'] ) {
			return $this->pcov_error( 'pcov_invalid_target', __( 'Choose valid content.', 'portalcove' ), 422 );
		}
		$post = get_post( $target['id'] );
		if ( ! $post instanceof \WP_Post || $type !== $post->post_type ) {
			return $this->pcov_error( 'pcov_content_missing', __( 'The content could not be found.', 'portalcove' ), 404 );
		}
		$revision = $this->pcov_definitions->pcov_object_revision( 'post', $post->ID );
		return is_wp_error( $revision ) ? $revision : array(
			'kind'     => 'post',
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'revision' => $revision,
		);
	}

	/**
	 * Enforces actual native write capabilities and protected core properties.
	 *
	 * @since 0.1.0
	 * @param array $actor Server actor.
	 * @param array $form Reloaded form settings.
	 * @param array $target Current native target.
	 * @param array $native Planned supplied native fields only.
	 * @param array $workflow Current allowed state and discussion/date decision.
	 * @return array|\WP_Error Native partial write, preserving omitted properties.
	 */
	private function pcov_native_plan( array $actor, array $form, array $target, array $native, array $workflow ): array|\WP_Error {
		$type    = get_post_type_object( $target['type'] );
		$user_id = $actor['user_id'] ?? null;
		if ( 'guest' === ( $actor['kind'] ?? null ) ) {
			$user_id = $form['workflow']['owner_user_id'] ?? null;
			if ( isset( $native['post_author'] ) && $native['post_author'] !== $user_id ) {
				return $this->pcov_error( 'pcov_author_denied', __( 'This author cannot be assigned here.', 'portalcove' ), 403 );
			}
			$native['post_author'] = $user_id;
			if ( null === $target['id'] && 'draft' === $workflow['status'] && empty( $native['post_title'] ) && empty( $native['post_content'] ) && empty( $native['post_excerpt'] ) ) {
				$native['post_title'] = __( 'Guest draft', 'portalcove' );
			}
		}
		if ( ! is_int( $user_id ) || 1 > $user_id || ! $type || ! get_userdata( $user_id ) ) {
			return $this->pcov_error( 'pcov_actor_denied', __( 'This content action is not available.', 'portalcove' ), 403 );
		}
		if ( null === $target['id'] ) {
			if ( ! user_can( $user_id, $type->cap->create_posts ) ) {
				return $this->pcov_error( 'pcov_create_denied', __( 'You cannot create this content type.', 'portalcove' ), 403 );
			}
			$native['post_author'] = $native['post_author'] ?? $user_id;
		} elseif ( 'guest' !== ( $actor['kind'] ?? null ) && ! user_can( $user_id, 'edit_post', $target['id'] ) ) {
			return $this->pcov_error( 'pcov_edit_denied', __( 'You cannot edit this content.', 'portalcove' ), 403 );
		}
		$status_object = get_post_status_object( $workflow['status'] );
		if ( $status_object && ( $status_object->public || 'private' === $workflow['status'] || 'future' === $workflow['status'] ) && ! user_can( $user_id, $type->cap->publish_posts ) ) {
			return $this->pcov_error( 'pcov_publish_denied', __( 'You cannot publish this content type.', 'portalcove' ), 403 );
		}
		if ( isset( $native['post_author'] ) ) {
			$owner = $native['post_author'];
			if ( ! is_int( $owner ) || 1 > $owner || ! get_userdata( $owner ) || ( $owner !== $user_id && ( ! user_can( $user_id, $type->cap->edit_others_posts ) || ! in_array( $owner, $form['workflow']['author_ids'] ?? array(), true ) ) ) ) {
				return $this->pcov_error( 'pcov_author_denied', __( 'This author cannot be assigned here.', 'portalcove' ), 403 );
			}
		}
		if ( isset( $native['post_parent'] ) ) {
			$parent = $native['post_parent'];
			if ( ! is_int( $parent ) || 0 > $parent || ( 0 < $parent && ( get_post_type( $parent ) !== $target['type'] || ! user_can( $user_id, 'edit_post', $parent ) || $parent === $target['id'] || in_array( $target['id'], get_post_ancestors( $parent ), true ) ) ) ) {
				return $this->pcov_error( 'pcov_parent_denied', __( 'Choose a permitted parent for this content.', 'portalcove' ), 403 );
			}
		}
		foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_password' ) as $key ) {
			if ( array_key_exists( $key, $native ) && ! is_string( $native[ $key ] ) ) {
				return $this->pcov_error( 'pcov_invalid_content', __( 'A content field has an invalid value.', 'portalcove' ), 422 );
			}
		}
		foreach ( array( 'post_content', 'post_excerpt' ) as $key ) {
			if ( isset( $native[ $key ] ) ) {
				$native[ $key ] = wp_kses_post( $native[ $key ] );
			}
		}
		if ( isset( $native['ping_status'] ) && ! in_array( $native['ping_status'], array( 'open', 'closed' ), true ) ) {
			return $this->pcov_error( 'pcov_invalid_discussion', __( 'The discussion setting is invalid.', 'portalcove' ), 422 );
		}
		if ( isset( $native['menu_order'] ) && ! is_int( $native['menu_order'] ) ) {
			return $this->pcov_error( 'pcov_invalid_content', __( 'A content field has an invalid value.', 'portalcove' ), 422 );
		}
		$native['post_status'] = $workflow['persist_status'];
		unset( $native['post_date'] );
		if ( null !== $workflow['post_date'] && null === $workflow['schedule_at'] ) {
			$native['post_date']     = $workflow['post_date'];
			$native['post_date_gmt'] = get_gmt_from_date( $workflow['post_date'] );
		}
		if ( 'inherit' !== $workflow['comment_status'] ) {
			$native['comment_status'] = $workflow['comment_status'];
		} else {
			unset( $native['comment_status'] );
		}
		return $native;
	}

	/**
	 * Adds current allowed stored media when a transition makes content public.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current server actor.
	 * @param array  $form Current trusted form.
	 * @param array  $target Current native post.
	 * @param array  $plan Supplied partial write plan.
	 * @param array  $context Server operation context.
	 * @param string $operation Fixed content operation.
	 * @return array|\WP_Error Authorized media plan including omitted existing assets.
	 */
	private function pcov_public_assets( array $actor, array $form, array $target, array $plan, array $context, string $operation ): array|\WP_Error {
		$policy = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
		if ( is_wp_error( $policy ) ) {
			return $policy;
		}
		$values  = array();
		$pending = get_post_meta( $target['id'], '_pcov_pending_featured', true );
		foreach ( $form['schema']['fields'] ?? array() as $field ) {
			$id = $field['id'];
			if ( ! in_array( $id, $policy['allowed_fields'] ?? array(), true ) || ! in_array( $field['type'], array( 'media', 'file', 'image', 'audio', 'video', 'signature', 'rich_text', 'teeny', 'repeat', 'table' ), true ) || in_array( $id, $plan['field_ids'], true ) ) {
				continue;
			}
			if ( 'post_core' === $field['binding']['kind'] && in_array( $field['binding']['key'], array( 'post_content', 'post_excerpt' ), true ) && in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) ) {
				$post = get_post( $target['id'] );
				if ( ! $post instanceof \WP_Post ) {
					return $this->pcov_error( 'pcov_content_missing', __( 'The content could not be found.', 'portalcove' ), 404 );
				} $values[ $id ] = $post->{$field['binding']['key']};
			} elseif ( 'post_meta' === $field['binding']['kind'] && metadata_exists( 'post', $target['id'], $field['binding']['key'] ) ) {
				$values[ $id ] = get_post_meta( $target['id'], $field['binding']['key'], true );
			} elseif ( '_thumbnail_id' === $field['binding']['key'] && ( $pending['form_id'] ?? null ) === $form['form_id'] && ( $pending['form_revision'] ?? null ) === $form['revision'] && ( $pending['field_id'] ?? null ) === $id ) {
				$values[ $id ] = array( array( 'asset_ref' => $pending['asset_ref'] ) );
			}
		}
		if ( ! $values ) {
			return $plan;
		}
		$existing = ( new Pcov_ContentBindings() )->pcov_plan(
			$form,
			array(
				'values'         => $values,
				'present_fields' => array_keys( $values ),
				'clear_fields'   => array(),
			),
			$policy['allowed_fields'] ?? array()
		);
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		$plan['assets']     = array_merge( $existing['assets'], $plan['assets'] );
		$plan['rich']       = array_merge( $existing['rich'], $plan['rich'] ?? array() );
		$plan['rich_roots'] = array_merge( $existing['rich_roots'], $plan['rich_roots'] ?? array() );
		return $plan;
	}

	/**
	 * Resolves every selected asset before any native write or promotion.
	 *
	 * @since 0.1.0
	 * @param array $actor Server actor.
	 * @param array $form Reloaded form.
	 * @param array $target Current native target.
	 * @param array $changes Planned asset field changes.
	 * @return array|\WP_Error Unique eligible AssetRefs or a refusal.
	 */
	private function pcov_asset_refs( array $actor, array $form, array $target, array $changes ): array|\WP_Error {
		$refs = array();
		foreach ( $changes as $change ) {
			if ( $change['clear'] ) {
				continue;
			}
			$items = isset( $change['value']['kind'] ) || isset( $change['value']['asset_ref'] ) ? array( $change['value'] ) : $change['value'];
			if ( ! is_array( $items ) ) {
				return $this->pcov_error( 'pcov_invalid_asset', __( 'Choose a valid uploaded file.', 'portalcove' ), 422 );
			}
			foreach ( $items as $item ) {
				$ref = is_array( $item ) && isset( $item['asset_ref'] ) ? $item['asset_ref'] : $item;
				if ( ! is_array( $ref ) || null === $this->pcov_assets ) {
					return $this->pcov_error( 'pcov_assets_unavailable', __( 'The selected file cannot be checked yet.', 'portalcove' ), 503 );
				}
				$asset = $this->pcov_assets->pcov_resolve( $actor, $form, $target, $ref );
				if ( is_wp_error( $asset ) ) {
					return $asset;
				}
				if ( ! in_array( $asset['state'] ?? null, array( 'complete', 'bound', 'promoted' ), true ) ) {
					return $this->pcov_error( 'pcov_asset_incomplete', __( 'Wait for every selected upload to finish.', 'portalcove' ), 422 );
				}
				if ( $change['featured'] && ( ( 'attachment' === ( $ref['kind'] ?? null ) && ! wp_attachment_is_image( $ref['id'] ) ) || ( 'private_asset' === ( $ref['kind'] ?? null ) && ( ! is_string( $asset['mime'] ?? null ) || ! str_starts_with( $asset['mime'], 'image/' ) ) ) ) ) {
					return $this->pcov_error( 'pcov_featured_invalid', __( 'Choose a permitted image for the featured image.', 'portalcove' ), 422 );
				}
				$refs[ $ref['kind'] . ':' . $ref['id'] ] = $ref;
			}
		}
		return array_values( $refs );
	}

	/**
	 * Revalidates every planned rich marker before native effects and refreshes only its references.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Reloaded saved form.
	 * @param array $target Actual current destination.
	 * @param array $plan Exact partial write plan.
	 * @return array|\WP_Error Scoped canonical rich plan or an effect-free refusal.
	 */
	private function pcov_prepare_rich( array $actor, array $form, array $target, array $plan ): array|\WP_Error {
		$plan += array(
			'rich'       => array(),
			'rich_roots' => array(),
		);
		if ( ! $plan['rich'] ) {
			return $plan; }
		if ( null === $this->pcov_assets ) {
			return $this->pcov_error( 'pcov_assets_unavailable', __( 'The inserted files cannot be checked yet.', 'portalcove' ), 503 ); }
		$rich = new Pcov_RichMedia( $this->pcov_assets, $this->pcov_forms, $this->pcov_policy );
		foreach ( $plan['rich'] as $index => $entry ) {
			$root = $plan['rich_roots'][ $entry['root_id'] ];
			if ( 'post_core' === $root['kind'] && ! in_array( $root['key'], array( 'post_content', 'post_excerpt' ), true ) ) {
				return $this->pcov_error( 'pcov_rich_binding', __( 'Inserted files require a content, excerpt or configured metadata field.', 'portalcove' ), 422 ); }
			$parsed = $rich->pcov_parse( $entry['html'] );
			if ( is_wp_error( $parsed ) ) {
				return $parsed; }
			if ( ! $parsed ) {
				$plan['rich'][ $index ]['markers'] = array();
				continue; }
			if ( ! $entry['media_controls'] ) {
				return $this->pcov_error( 'pcov_rich_denied', __( 'Inserted files are not enabled for this field.', 'portalcove' ), 403 ); }
			$readonly_baseline = null;
			if ( $entry['read_only'] ) {
				$post              = null === $target['id'] ? null : get_post( $target['id'] );
				$readonly_baseline = 'post_core' === $root['kind'] && $post instanceof \WP_Post ? $post->{$root['key']} : ( null !== $target['id'] ? get_post_meta( $target['id'], $root['key'], true ) : null );
				foreach ( $entry['path'] as $part ) {
					$readonly_baseline = is_array( $readonly_baseline ) && array_key_exists( $part, $readonly_baseline ) ? $readonly_baseline[ $part ] : null;
				} if ( ! is_string( $readonly_baseline ) ) {
					return $this->pcov_error( 'pcov_rich_read_only', __( 'This rich media field cannot be changed.', 'portalcove' ), 403 ); }
			}
			$validated = $rich->pcov_validate( $actor, $form, $target, $entry['field_id'], $entry['html'] );
			if ( is_wp_error( $validated ) ) {
				return $validated; }
			$html = $this->pcov_rich_marker_html( $rich, $entry['html'], $validated['markers'] );
			if ( is_wp_error( $html ) ) {
				return $html; }
			if ( null !== $readonly_baseline ) {
				$baseline_validated = $rich->pcov_validate( $actor, $form, $target, $entry['field_id'], $readonly_baseline );
				if ( is_wp_error( $baseline_validated ) ) {
					return $baseline_validated;
				} $baseline_html = $this->pcov_rich_marker_html( $rich, $readonly_baseline, $baseline_validated['markers'] );
				if ( is_wp_error( $baseline_html ) || $baseline_html !== $html ) {
					return $this->pcov_error( 'pcov_rich_read_only', __( 'This rich media field cannot be changed.', 'portalcove' ), 403 ); }
			}
			$markers = $rich->pcov_parse( $html );
			if ( is_wp_error( $markers ) ) {
				return $markers; }
			$plan['rich'][ $index ]['html']    = $html;
			$plan['rich'][ $index ]['markers'] = $markers;
			if ( ! $this->pcov_rich_root( $plan, $entry['root_id'], $entry['path'], $html ) ) {
				return $this->pcov_error( 'pcov_rich_path', __( 'The rich media field changed. Reload it before saving.', 'portalcove' ), 409 ); }
		}
		return $plan;
	}

	/**
	 * Rebuilds only strict parsed marker offsets with authorized current references.
	 *
	 * @since 0.1.0
	 * @param Pcov_RichMedia $rich Existing strict marker helper.
	 * @param string         $html Original rich bytes.
	 * @param array          $markers Parsed markers carrying actual current references.
	 * @return string|\WP_Error Exact surrounding HTML and canonical markers or refusal.
	 */
	private function pcov_rich_marker_html( Pcov_RichMedia $rich, string $html, array $markers ): string|\WP_Error {
		$result = '';
		$cursor = 0;
		foreach ( $markers as $marker ) {
			$replacement = $rich->pcov_placeholder( $marker['asset_ref'], $marker['kind'], $marker['alt'] );
			if ( is_wp_error( $replacement ) ) {
				return $replacement;
			} $result .= substr( $html, $cursor, $marker['offset'] - $cursor ) . $replacement;
			$cursor    = $marker['offset'] + $marker['length']; }
		return $result . substr( $html, $cursor );
	}

	/**
	 * Updates only a selected typed rich path while retaining every other root value.
	 *
	 * @since 0.1.0
	 * @param array  $plan Internal exact rich write plan.
	 * @param string $root_id Saved persisted root field.
	 * @param array  $path Compiled finite row path.
	 * @param string $html Canonical checked replacement.
	 * @return bool Whether the actual selected path existed.
	 */
	private function pcov_rich_root( array &$plan, string $root_id, array $path, string $html ): bool {
		if ( ! isset( $plan['rich_roots'][ $root_id ] ) ) {
			return false; }
		$value = &$plan['rich_roots'][ $root_id ]['value'];
		foreach ( $path as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				return false;
			} $value = &$value[ $part ]; }
		if ( ! is_string( $value ) ) {
			return false;
		} $value = $html;
		unset( $value );
		$root = $plan['rich_roots'][ $root_id ];
		if ( 'post_core' === $root['kind'] ) {
			$plan['native'][ $root['key'] ] = $root['value'];
		} elseif ( 'post_meta' === $root['kind'] ) {
			$plan['meta'][ $root['key'] ] = array(
				'value' => $root['value'],
				'clear' => false,
			);
		} else {
			return false; }
		return true;
	}

	/**
	 * Refreshes bound private markers or rewrites actual promoted native media within the parent journal.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Actual persisted post and revision.
	 * @param array  $plan Prevalidated rich plan.
	 * @param array  $descriptors Actual bind result indexed by kind and ID.
	 * @param string $visibility Actual private or public publication path.
	 * @return array|\WP_Error Exact refreshed rich root values or reconciliation-required refusal.
	 */
	private function pcov_finish_rich( array $actor, array $form, array $target, array $plan, array $descriptors, string $visibility ): array|\WP_Error {
		if ( ! ( $plan['rich'] ?? array() ) ) {
			return $plan; }
		if ( null === $this->pcov_assets ) {
			return $this->pcov_error( 'pcov_assets_unavailable', __( 'The inserted files cannot be saved yet.', 'portalcove' ), 503 ); }
		$rich = new Pcov_RichMedia( $this->pcov_assets, $this->pcov_forms, $this->pcov_policy );
		foreach ( $plan['rich'] as $entry ) {
			$markers  = $entry['markers'];
			$promoted = array();
			foreach ( $markers as $index => $marker ) {
				$key        = $marker['asset_ref']['kind'] . ':' . $marker['asset_ref']['id'];
				$descriptor = $descriptors[ $key ] ?? null;
				if ( ! is_array( $descriptor ) || ( $descriptor['field_id'] ?? null ) !== $entry['field_id'] || 'upload' !== ( $descriptor['purpose'] ?? null ) || ( $descriptor['asset']['kind'] ?? null ) !== $marker['asset_ref']['kind'] || ( $descriptor['asset']['id'] ?? null ) !== $marker['asset_ref']['id'] ) {
					return $this->pcov_error( 'pcov_rich_binding', __( 'An inserted file could not be saved.', 'portalcove' ), 503 );
				} $markers[ $index ]['asset_ref'] = $descriptor['asset'];
				$promoted[ $key ]                 = $descriptor; }
			$html = $this->pcov_rich_marker_html( $rich, $entry['html'], $markers );
			if ( is_wp_error( $html ) ) {
				return $html; }
			if ( 'public' === $visibility && $markers ) {
				$html = $rich->pcov_rewrite( $actor, $form, $target, $entry['field_id'], $html, array_values( $promoted ) );
				if ( is_wp_error( $html ) ) {
					return $html; }
			}
			if ( ! $this->pcov_rich_root( $plan, $entry['root_id'], $entry['path'], $html ) ) {
				return $this->pcov_error( 'pcov_rich_path', __( 'The rich media field could not be saved.', 'portalcove' ), 503 ); }
		}
		return $plan;
	}

	/**
	 * Persists only changed checked rich roots and verifies original values before their dependent write.
	 *
	 * @since 0.1.0
	 * @param int   $post_id Actual persisted post.
	 * @param array $before Exact already persisted pre-bind rich plan.
	 * @param array $after Actual refreshed or promoted rich plan.
	 * @return true|\WP_Error True after verified bounded persistence, otherwise reconciliation required.
	 */
	private function pcov_persist_rich( int $post_id, array $before, array $after ): true|\WP_Error {
		$native = array( 'ID' => $post_id );
		foreach ( $after['rich_roots'] ?? array() as $id => $root ) {
			$previous = $before['rich_roots'][ $id ] ?? null;
			if ( ! is_array( $previous ) || $root['kind'] !== $previous['kind'] || $root['key'] !== $previous['key'] ) {
				return $this->pcov_error( 'pcov_rich_binding', __( 'The rich media field could not be saved.', 'portalcove' ), 503 );
			} if ( $root['value'] === $previous['value'] ) {
				continue; }
			if ( 'post_core' === $root['kind'] ) {
				$post = get_post( $post_id );
				if ( ! $post instanceof \WP_Post || $post->{$root['key']} !== $previous['value'] ) {
					return $this->pcov_error( 'pcov_rich_conflict', __( 'The content changed while its files were being saved.', 'portalcove' ), 409 );
				} $native[ $root['key'] ] = $root['value']; } elseif ( 'post_meta' === $root['kind'] ) {
				if ( ! $this->pcov_meta_equal( get_post_meta( $post_id, $root['key'], true ), $previous['value'] ) ) {
					return $this->pcov_error( 'pcov_rich_conflict', __( 'The details changed while their files were being saved.', 'portalcove' ), 409 );
				} update_post_meta( $post_id, $root['key'], wp_slash( $root['value'] ) );
				if ( ! $this->pcov_meta_equal( get_post_meta( $post_id, $root['key'], true ), $root['value'] ) ) {
					return $this->pcov_error( 'pcov_rich_persistence', __( 'The inserted files could not be saved.', 'portalcove' ), 503 ); }
				}
		}
		if ( count( $native ) > 1 ) {
			$saved = wp_update_post( wp_slash( $native ), true );
			if ( is_wp_error( $saved ) || $saved !== $post_id ) {
				return $this->pcov_error( 'pcov_rich_persistence', __( 'The inserted files could not be saved.', 'portalcove' ), 503 );
			} $post = get_post( $post_id );
			foreach ( $native as $key => $value ) {
				if ( ! $post instanceof \WP_Post || $post->{$key} !== $value ) {
					return $this->pcov_error( 'pcov_rich_persistence', __( 'The inserted files could not be saved.', 'portalcove' ), 503 ); }
			}
		}
		return true;
	}

	/**
	 * Derives new-row paths from original typed input, never request context.
	 *
	 * @since 0.1.0
	 * @param array $form Current trusted schema.
	 * @param array $values Original input or internal normalized values.
	 * @param array $target Current native target for existing-row comparison.
	 * @return array New-row paths retaining collection order.
	 */
	private function pcov_row_paths( array $form, array $values, array $target ): array {
		$paths = array();
		$visit = null;
		$visit = static function ( array $field, mixed $value, string $path, array $existing ) use ( &$visit, &$paths ): void {
			if ( ! in_array( $field['type'], array( 'repeat', 'table' ), true ) || ! is_array( $value ) ) {
				return;
			}
			$children = $field['options'][ $field['type'] ][ 'repeat' === $field['type'] ? 'children' : 'columns' ] ?? array();
			foreach ( $value as $position => $row ) {
				if ( ! is_array( $row ) || ! is_array( $row['values'] ?? null ) ) {
					continue;
				}
				$row_path = $path . '.' . $position;
				if ( null === ( $row['row_id'] ?? null ) || ! in_array( $row['row_id'], array_column( $existing, 'row_id' ), true ) ) {
					$paths[] = $row_path;
				}
				$baseline = array();
				foreach ( $existing as $stored ) {
					if ( ( $stored['row_id'] ?? null ) === ( $row['row_id'] ?? null ) ) {
						$baseline = $stored['values'] ?? array();
					}
				}
				foreach ( $children as $child ) {
					if ( array_key_exists( $child['id'], $row['values'] ) ) {
						$visit( $child, $row['values'][ $child['id'] ], $row_path . '.' . $child['id'], is_array( $baseline[ $child['id'] ] ?? null ) ? $baseline[ $child['id'] ] : array() );
					}
				}
			}
		};
		foreach ( $form['schema']['fields'] ?? array() as $field ) {
			if ( ! array_key_exists( $field['id'], $values ) ) {
				continue;
			}
			$baseline = null !== $target['id'] && 'post_meta' === $field['binding']['kind'] ? get_post_meta( $target['id'], $field['binding']['key'], true ) : array();
			$visit( $field, $values[ $field['id'] ], $field['id'], is_array( $baseline ) ? $baseline : array() );
		}
		return $paths;
	}

	/**
	 * Canonicalizes only server-generated new-row identities in safe intent.
	 *
	 * @since 0.1.0
	 * @param array  $field Current schema field.
	 * @param mixed  $value Typed normalized value.
	 * @param string $path Current schema/row path.
	 * @param array  $new_paths Internally derived original new-row paths.
	 * @return mixed Nonsecret value preserving existing row IDs and order.
	 */
	private function pcov_row_intent( array $field, mixed $value, string $path, array $new_paths ): mixed {
		if ( 'qr' === $field['type'] && is_array( $value ) ) {
			$intent = $value;
			unset( $intent['password'] );
			if ( 'wifi' === ( $value['type'] ?? null ) && array_key_exists( 'password', $value ) ) {
				// Bind a secret change with the same keyed commitment used for original submissions.
				$canonical                = $this->pcov_submission_value( $value );
				$intent['request_digest'] = hash_hmac( 'sha256', (string) wp_json_encode( $canonical, JSON_PRESERVE_ZERO_FRACTION ), wp_salt( 'nonce' ) );
			}
			return $intent;
		}
		if ( in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) && is_string( $value ) && null !== $this->pcov_assets ) {
			$helper  = new Pcov_RichMedia( $this->pcov_assets, $this->pcov_forms, $this->pcov_policy );
			$markers = $helper->pcov_parse( $value );
			if ( ! is_wp_error( $markers ) && $markers ) {
				$parts  = array();
				$cursor = 0;
				foreach ( $markers as $marker ) {
					$parts[] = substr( $value, $cursor, $marker['offset'] - $cursor );
					$parts[] = array(
						'kind'         => $marker['asset_ref']['kind'],
						'id'           => $marker['asset_ref']['id'],
						'presentation' => $marker['kind'],
						'alt'          => $marker['alt'],
					);
					$cursor  = $marker['offset'] + $marker['length'];
				} $parts[] = substr( $value, $cursor );
				return array( 'pcov_rich_parts' => $parts ); }
		}

		if ( ! in_array( $field['type'], array( 'repeat', 'table' ), true ) || ! is_array( $value ) ) {
			return $value;
		}
		$children = $field['options'][ $field['type'] ][ 'repeat' === $field['type'] ? 'children' : 'columns' ] ?? array();
		foreach ( $value as $position => &$row ) {
			$row_path = $path . '.' . $position;
			if ( in_array( $row_path, $new_paths, true ) ) {
				$row['row_id'] = null;
			}
			foreach ( $children as $child ) {
				if ( array_key_exists( $child['id'], $row['values'] ) ) {
					if ( in_array( $child['type'], array( 'password', 'captcha', 'math_captcha' ), true ) ) {
						unset( $row['values'][ $child['id'] ] );
					} else {
						$row['values'][ $child['id'] ] = $this->pcov_row_intent( $child, $row['values'][ $child['id'] ], $row_path . '.' . $child['id'], $new_paths );
					}
				}
			}
		}
		unset( $row );
		return $value;
	}

	/**
	 * Removes secret/transient values before the repository computes its digest.
	 *
	 * @since 0.1.0
	 * @param array $form Trusted classification schema.
	 * @param array $patch Internal validated patch.
	 * @param array $workflow Resolved nonsecret workflow intent.
	 * @param array $context Server command context.
	 * @return array Nonsecret operation intent only.
	 * @param array $new_row_paths Internally derived originally new structured rows.
	 */
	private function pcov_intent( array $form, array $patch, array $workflow, array $context, array $new_row_paths = array() ): array {
		$values = array();
		foreach ( $form['schema']['fields'] ?? array() as $field ) {
			if ( ! array_key_exists( $field['id'], $patch['values'] ?? array() ) || in_array( $field['type'], array( 'password', 'captcha', 'math_captcha' ), true ) || 'post_password' === $field['binding']['key'] ) {
				continue;
			}
			$values[ $field['id'] ] = $this->pcov_row_intent( $field, $patch['values'][ $field['id'] ], $field['id'], $new_row_paths );
		}
		return array(
			'form_id'             => $form['form_id'],
			'form_revision'       => $form['revision'],
			'fields'              => $patch['present_fields'] ?? array(),
			'clear_fields'        => $patch['clear_fields'] ?? array(),
			'values'              => $values,
			'status'              => $workflow['status'],
			'schedule_at'         => $workflow['schedule_at'],
			'mode'                => $workflow['mode'],
			'duplicate_source_id' => $context['duplicate_source_id'] ?? null,
		);
	}

	/**
	 * Compares WordPress scalar metadata storage without conflating omissions.
	 *
	 * @since 0.1.0
	 * @param mixed $stored Actual value returned by WordPress metadata APIs.
	 * @param mixed $intended Validated intended value.
	 * @return bool Whether persistence retained the intended native representation.
	 */
	private function pcov_meta_equal( mixed $stored, mixed $intended ): bool {
		return is_scalar( $intended ) ? $stored === (string) $intended : $stored === $intended;
	}

	/**
	 * Respects a recent canonical editor lock before starting native effects.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $target Current native post target.
	 * @return true|\WP_Error True when no other active editor holds the lock.
	 */
	private function pcov_native_lock( array $actor, array $target ): true|\WP_Error {
		if ( null === $target['id'] ) {
			return true;
		}
		if ( 'user' === ( $actor['kind'] ?? null ) && get_current_user_id() !== ( $actor['user_id'] ?? null ) ) {
			return $this->pcov_error( 'pcov_actor_context', __( 'The current editor session could not be verified.', 'portalcove' ), 403 );
		}
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		$editor_id = wp_check_post_lock( $target['id'] );
		if ( false !== $editor_id ) {
			return $this->pcov_error( 'pcov_native_edit_lock', __( 'Another editor is editing this content. Wait before saving.', 'portalcove' ), 409 );
		}
		return true;
	}

	/**
	 * Releases a claimed command that failed before native effects began.
	 *
	 * @since 0.1.0
	 * @param array|null $receipt Current optional operation claim.
	 * @param \WP_Error  $error Original safe refusal.
	 * @return \WP_Error Original refusal after recording a failed preflight.
	 */
	private function pcov_prewrite_failure( ?array $receipt, \WP_Error $error ): \WP_Error {
		if ( null !== $receipt ) {
			$this->pcov_operations->pcov_checkpoint_operation(
				$receipt['operation_id'],
				$receipt['revision'],
				array(
					'phase' => 'validated',
					'state' => 'failed',
				)
			);
		}
		return $error;
	}

	/**
	 * Marks uncertain native effects without replaying or leaking exception data.
	 *
	 * @since 0.1.0
	 * @param array      $receipt Last durable operation checkpoint.
	 * @param array|null $resource_ref Known saved resource, when available.
	 * @return \WP_Error Explicit reconciliation-required response.
	 */
	private function pcov_uncertain( array $receipt, ?array $resource_ref ): \WP_Error {
		$this->pcov_operations->pcov_checkpoint_operation(
			$receipt['operation_id'],
			$receipt['revision'],
			array(
				'phase'    => 'needs_reconciliation',
				'state'    => 'needs_reconciliation',
				'resource' => $resource_ref,
			)
		);
		return new \WP_Error(
			'pcov_needs_reconciliation',
			__( 'This save may have completed partly. An administrator must check its result before it can be retried.', 'portalcove' ),
			array(
				'status'       => 409,
				'retryable'    => false,
				'operation_id' => $receipt['operation_id'],
			)
		);
	}

	/**
	 * Creates a safe domain error without including input or internal paths.
	 *
	 * @since 0.1.0
	 * @param string $code Stable domain error code.
	 * @param string $message Translated safe message.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Domain refusal.
	 */
	private function pcov_error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			array(
				'status'    => $status,
				'retryable' => 503 === $status,
			)
		);
	}

	/**
	 * Executes native trash/deletion or a configured-owner lock release.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server actor.
	 * @param array  $form Reloaded form.
	 * @param array  $target Current authorized post.
	 * @param string $state Exact trash/untrash/delete/unlock action.
	 * @param array  $context Server-issued operation context.
	 * @param array  $receipt Current durable operation claim.
	 * @return array|\WP_Error Actual durable lifecycle result.
	 */
	private function pcov_special_transition( array $actor, array $form, array $target, string $state, array $context, array $receipt ): array|\WP_Error {
		$user_id = $actor['user_id'] ?? null;
		if ( ! is_int( $user_id ) || ! user_can( $user_id, 'unlock' === $state ? 'edit_post' : 'delete_post', $target['id'] ) ) {
			return $this->pcov_prewrite_failure( $receipt, $this->pcov_error( 'pcov_transition_denied', __( 'This content action is not available.', 'portalcove' ), 403 ) );
		}
		if ( 'unlock' === $state ) {
			$settings = $this->pcov_definitions->pcov_get_settings( 'access' );
			if ( is_wp_error( $settings ) || ! user_can( $user_id, 'manage_options' ) || ! user_can( $user_id, 'pcov_manage' ) || ! in_array( $user_id, $settings['values']['owner_user_ids'] ?? array(), true ) ) {
				return $this->pcov_prewrite_failure( $receipt, $this->pcov_error( 'pcov_unlock_denied', __( 'Only a configured administrator can release this lock.', 'portalcove' ), 403 ) );
			}
		}
		if ( 'delete' === $state && 'trash' !== get_post_status( $target['id'] ) ) {
			return $this->pcov_prewrite_failure( $receipt, $this->pcov_error( 'pcov_trash_first', __( 'Move this content to trash before deleting it permanently.', 'portalcove' ), 422 ) );
		}
		if ( 'untrash' === $state && 'trash' !== get_post_status( $target['id'] ) ) {
			return $this->pcov_prewrite_failure( $receipt, $this->pcov_error( 'pcov_not_trashed', __( 'This content is not in trash.', 'portalcove' ), 422 ) );
		}
		if ( 'delete' === $state && true === ( $form['workflow']['restore_quota_on_permanent_delete'] ?? false ) && null === $this->pcov_usage ) {
			return $this->pcov_prewrite_failure( $receipt, $this->pcov_error( 'pcov_usage_unavailable', __( 'The deletion allowance rule could not be checked.', 'portalcove' ), 503 ) );
		}
		$lifecycle = get_post_meta( $target['id'], '_pcov_lifecycle', true );
		if ( in_array( $state, array( 'trash', 'untrash' ), true ) && isset( $lifecycle['events']['publish'] ) && null === $this->pcov_lifecycle ) {
			return $this->pcov_prewrite_failure( $receipt, $this->pcov_error( 'pcov_lifecycle_unavailable', __( 'The pending publication schedule could not be cancelled.', 'portalcove' ), 503 ) );
		}
		$key = 'pcov_content_write_' . $target['id'];
		if ( ! add_option( $key, $receipt['operation_id'], '', false ) ) {
			return $this->pcov_prewrite_failure( $receipt, $this->pcov_error( 'pcov_content_busy', __( 'This content is being saved or needs reconciliation.', 'portalcove' ), 409 ) );
		}
		$uncertain = false;
		$resource  = array(
			'kind'     => 'post',
			'id'       => $target['id'],
			'revision' => $target['revision'],
		);
		try {
			$current_revision = $this->pcov_definitions->pcov_object_revision( 'post', $target['id'] );
			if ( is_wp_error( $current_revision ) || ( $context['expected_revision'] ?? null ) !== $current_revision ) {
				return $this->pcov_prewrite_failure( $receipt, $this->pcov_error( 'pcov_revision_conflict', __( 'This content changed. Reload it before continuing.', 'portalcove' ), 409 ) );
			}
			$recheck     = $this->pcov_policy->pcov_decide( $actor, $context['operation'], $target, $context );
			$native_lock = $this->pcov_native_lock( $actor, $target );
			if ( is_wp_error( $recheck ) || is_wp_error( $native_lock ) ) {
				return $this->pcov_prewrite_failure( $receipt, is_wp_error( $recheck ) ? $recheck : $native_lock );
			}
			$next = $this->pcov_operations->pcov_checkpoint_operation(
				$receipt['operation_id'],
				$receipt['revision'],
				array(
					'phase'    => 'persisting',
					'resource' => $resource,
				)
			);
			if ( is_wp_error( $next ) ) {
				return $next;
			}
			$receipt   = $next;
			$uncertain = true;
			if ( 'unlock' === $state ) {
				$unlock = array(
					'form_revision'    => $form['revision'],
					'administrator_id' => $user_id,
				);
				update_post_meta( $target['id'], '_pcov_edit_unlock', $unlock );
				$changed = get_post_meta( $target['id'], '_pcov_edit_unlock', true ) === $unlock;
			} elseif ( 'trash' === $state ) {
				$changed = wp_trash_post( $target['id'] );
			} elseif ( 'untrash' === $state ) {
				$status_filter = static fn( $status, $post_id ) => $post_id === $target['id'] ? 'draft' : $status;
				add_filter( 'wp_untrash_post_status', $status_filter, PHP_INT_MAX, 2 );
				try {
					$changed = wp_untrash_post( $target['id'] );
				} finally {
					remove_filter( 'wp_untrash_post_status', $status_filter, PHP_INT_MAX );
				}
			} else {
				$changed = wp_delete_post( $target['id'], true );
			}
			if ( ! $changed || ( 'delete' === $state && null !== get_post( $target['id'] ) ) || ( 'trash' === $state && 'trash' !== get_post_status( $target['id'] ) ) || ( 'untrash' === $state && 'draft' !== get_post_status( $target['id'] ) ) ) {
				return $this->pcov_uncertain( $receipt, $resource );
			}
			if ( in_array( $state, array( 'trash', 'untrash' ), true ) && null !== $this->pcov_lifecycle ) {
				$cancelled = ( $this->pcov_lifecycle )(
					$target['id'],
					$form,
					array(
						'clear_schedule'     => true,
						'preserve_lifecycle' => true,
					),
					$context,
					false
				);
				if ( is_wp_error( $cancelled ) ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
			}
			if ( 'delete' === $state ) {
				if ( null !== $this->pcov_index && is_wp_error( $this->pcov_index->pcov_unbind( $target['id'] ) ) ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
				if ( true === ( $form['workflow']['restore_quota_on_permanent_delete'] ?? false ) && null !== $this->pcov_usage ) {
					$restored = $this->pcov_usage->pcov_restore_on_delete( $actor, $resource, $context );
					if ( is_wp_error( $restored ) ) {
						return $this->pcov_uncertain( $receipt, $resource );
					}
				}
			} else {
				$revision = $this->pcov_definitions->pcov_bump_object_revision( 'post', $target['id'] );
				if ( is_wp_error( $revision ) ) {
					return $this->pcov_uncertain( $receipt, $resource );
				}
				$resource['revision'] = $revision;
			}
			$result   = array(
				'operation_id' => $receipt['operation_id'],
				'effect'       => 'delete' === $state ? 'deleted' : 'updated',
				'resource'     => $resource,
				'state'        => 'delete' === $state ? 'deleted' : get_post_status( $target['id'] ),
				'data'         => array( 'action' => $state ),
				'warnings'     => array(),
			);
			$complete = $this->pcov_operations->pcov_complete_operation( $receipt['operation_id'], $receipt['revision'], $result );
			if ( is_wp_error( $complete ) ) {
				return $this->pcov_uncertain( $receipt, $resource );
			}
			$uncertain = false;
			return $result;
		} catch ( \Throwable $exception ) {
			return $this->pcov_uncertain( $receipt, $resource );
		} finally {
			if ( ! $uncertain && get_option( $key ) === $receipt['operation_id'] ) {
				delete_option( $key );
			}
		}
	}
}
