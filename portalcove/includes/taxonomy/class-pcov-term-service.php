<?php
/**
 * Authorized native taxonomy commands and reusable frontend management.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
require_once dirname( __DIR__, 2 ) . '/public/taxonomy/list.php';
require_once dirname( __DIR__, 2 ) . '/public/taxonomy/editor.php';
/**
 * Manages existing taxonomies without creating schemas or invented ownership.
 *
 * @since 0.1.0
 */
final class Pcov_Term_Service implements Pcov_TermService {
	/**
	 * Fresh authorization service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Logical native revision storage.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Intent-bound durable command journal.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Optional actual saved-form validator.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService|null
	 */
	private ?Pcov_FormService $pcov_forms;
	/**
	 * Current-site database for bounded mutation serialization.
	 *
	 * @since 0.1.0
	 * @var \wpdb|null
	 */
	private ?\wpdb $pcov_database;
	/**
	 * Trusted persisted configuration reader.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_configuration;
	/**
	 * Actual authorized native image resolver.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_images;
	/**
	 * Receives concrete services; ordinary CRUD needs no saved form.
	 *
	 * @since 0.1.0
	 * @param Pcov_Policy               $policy Current native/configured authorization.
	 * @param Pcov_DefinitionRepository $definitions Native revision repository.
	 * @param Pcov_OperationRepository  $operations Durable command journal.
	 * @param \wpdb|null                $database Actual current-site connection; writes require it.
	 * @param Pcov_FormService|null     $forms Actual optional saved-form validator.
	 * @param callable|null             $configuration Reader(actor,taxonomy,context) of persisted finite settings.
	 * @param callable|null             $images Resolver(actor,target,reference,phase,context) of permitted native images.
	 */
	public function __construct( Pcov_Policy $policy, Pcov_DefinitionRepository $definitions, Pcov_OperationRepository $operations, ?\wpdb $database = null, ?Pcov_FormService $forms = null, ?callable $configuration = null, ?callable $images = null ) {
		$this->pcov_policy        = $policy;
		$this->pcov_definitions   = $definitions;
		$this->pcov_operations    = $operations;
		$this->pcov_database      = $database;
		$this->pcov_forms         = $forms;
		$this->pcov_configuration = null === $configuration ? null : \Closure::fromCallable( $configuration );
		$this->pcov_images        = null === $images ? null : \Closure::fromCallable( $images );
	}
	/**
	 * Lists terms under actual taxonomy policy before counts and pagination.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor.
	 * @param array $query Finite taxonomy/search/parent/page/sort choices.
	 * @param array $context Bound taxonomy and containing-destination context.
	 * @return array|\WP_Error Scoped page.
	 */
	public function pcov_list( array $actor, array $query, array $context ): array|\WP_Error {
		$taxonomy = $context['taxonomy'] ?? null;
		$config   = $this->pcov_config( $actor, $taxonomy, $context );
		if ( is_wp_error( $config ) ) {
			return $config; }
		if ( array_diff( array_keys( $query ), array( 'taxonomy', 'search', 'parent', 'page', 'per_page', 'orderby', 'order' ) ) || ( isset( $query['taxonomy'] ) && $query['taxonomy'] !== $taxonomy ) ) {
			return $this->pcov_error( 'pcov_term_query', 422 ); }
		$page  = $query['page'] ?? 1;
		$size  = $query['per_page'] ?? 20;
		$order = $query['order'] ?? 'ASC';
		if ( ! is_string( $order ) ) {
			return $this->pcov_error( 'pcov_term_query', 422 ); }
		$order   = strtoupper( $order );
		$orderby = $query['orderby'] ?? 'name';
		if ( ! is_int( $page ) || $page < 1 || $page > 1000000 || ! is_int( $size ) || $size < 1 || $size > 100 || ! is_string( $orderby ) || ! in_array( $orderby, array( 'name', 'slug', 'term_id' ), true ) || ! in_array( $order, array( 'ASC', 'DESC' ), true ) || ( isset( $query['search'] ) && ( ! is_string( $query['search'] ) || strlen( $query['search'] ) > 200 ) ) ) {
			return $this->pcov_error( 'pcov_term_query', 422 ); }
		$scope = $this->pcov_scope( $actor, $taxonomy, $config, $context );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		$result = array(
			'items'       => array(),
			'total'       => 0,
			'page'        => $page,
			'per_page'    => $size,
			'taxonomy'    => $taxonomy,
			'default_ids' => array(),
		);
		if ( 'none' === $scope['mode'] ) {
			return $result; }
		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'orderby'    => $orderby,
			'order'      => $order,
			'search'     => $query['search'] ?? '',
		);
		if ( null !== $scope['include'] ) {
			$args['include'] = $scope['include']; }
		if ( $scope['exclude'] ) {
			$args['exclude'] = $scope['exclude']; }
		if ( isset( $query['parent'] ) ) {
			if ( ! is_int( $query['parent'] ) || $query['parent'] < 0 ) {
				return $this->pcov_error( 'pcov_term_parent', 422 ); }
			if ( $query['parent'] > 0 ) {
				$parent = $this->pcov_allowed_term( $actor, $taxonomy, $query['parent'], $config, $context );
				if ( is_wp_error( $parent ) ) {
					return $parent; }
			}
			$args['parent'] = $query['parent'];
		}
		$total = wp_count_terms( $args );
		if ( is_wp_error( $total ) ) {
			return $total; }
		$page           = min( $page, max( 1, (int) ceil( (int) $total / $size ) ) );
		$result['page'] = $page;
		$terms          = get_terms(
			array_merge(
				$args,
				array(
					'number' => $size,
					'offset' => ( $page - 1 ) * $size,
				)
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms; }
		foreach ( $terms as $term ) {
			$row = $this->pcov_read(
				$actor,
				array(
					'kind'     => 'term',
					'type'     => $taxonomy,
					'id'       => (int) $term->term_id,
					'revision' => null,
				),
				$context
			);
			if ( is_wp_error( $row ) ) {
				return $this->pcov_error( 'pcov_term_scope_changed', 409 ); }
			$result['items'][] = $row;
		}
		$result['total'] = (int) $total;
		foreach ( $config['default_ids'] as $id ) {
			if ( ! is_wp_error( $this->pcov_allowed_term( $actor, $taxonomy, $id, $config, $context ) ) ) {
				$result['default_ids'][] = $id; }
		}
		return $result;
	}
	/**
	 * Reads an allowlisted native term with current actions and revision.
	 *
	 * @since 0.1.0
	 * @param array $actor Server actor.
	 * @param array $target Exact term/taxonomy identity.
	 * @param array $context Trusted containing destination.
	 * @return array|\WP_Error Native term DTO.
	 */
	public function pcov_read( array $actor, array $target, array $context ): array|\WP_Error {
		$taxonomy = $target['type'] ?? null;
		$config   = $this->pcov_config( $actor, $taxonomy, $context );
		if ( is_wp_error( $config ) ) {
			return $config; }
		if ( 'term' !== ( $target['kind'] ?? null ) || ! $this->pcov_id( $target['id'] ?? null ) ) {
			return $this->pcov_error( 'pcov_term_target', 422 ); }
		$term = $this->pcov_allowed_term( $actor, $taxonomy, $target['id'], $config, $context );
		if ( is_wp_error( $term ) ) {
			return $term; }
		$revision = $this->pcov_definitions->pcov_object_revision( 'term', $term->term_id );
		if ( is_wp_error( $revision ) ) {
			return $revision; }
		if ( null !== ( $target['revision'] ?? null ) && $target['revision'] !== $revision ) {
			return $this->pcov_error( 'pcov_revision_conflict', 409 ); }
		$target  = array(
			'kind'     => 'term',
			'type'     => $taxonomy,
			'id'       => (int) $term->term_id,
			'revision' => $revision,
		);
		$actions = array();
		foreach ( array( 'edit', 'delete' ) as $action ) {
			if ( $config[ $action ] && ! is_wp_error( $this->pcov_authorize( $actor, 'pcov_term_' . $action, $target, $context ) ) ) {
				$actions[] = $action; }
		}
		$image = null;
		if ( null !== $config['image_meta_key'] ) {
			$id = get_term_meta( $term->term_id, $config['image_meta_key'], true );
			if ( '' !== $id && 0 !== $id ) {
				if ( ! is_numeric( $id ) || ! $this->pcov_id( (int) $id ) ) {
					return $this->pcov_error( 'pcov_term_image', 503 ); }
				$image = $this->pcov_image(
					$actor,
					$target,
					array(
						'kind'     => 'attachment',
						'id'       => (int) $id,
						'revision' => null,
					),
					'read',
					$context
				);
				if ( is_wp_error( $image ) ) {
					return $image; }
			}
		}
		return array(
			'resource'    => array(
				'kind'     => 'term',
				'id'       => (int) $term->term_id,
				'revision' => $revision,
			),
			'taxonomy'    => $taxonomy,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'description' => $term->description,
			'parent'      => (int) $term->parent,
			'actions'     => $actions,
			'image'       => $image,
		);
	}
	/**
	 * Saves ordinary native fields or an actual saved term form through native APIs.
	 *
	 * @since 0.1.0
	 * @param array $actor Server actor.
	 * @param array $form Actual saved form identity, or empty for ordinary CRUD.
	 * @param array $target Exact taxonomy, ID and expected logical revision.
	 * @param array $input Typed values and explicit clear_fields.
	 * @param array $context Server-issued operation identity and destination.
	 * @return array|\WP_Error Durable OperationResult.
	 */
	public function pcov_save( array $actor, array $form, array $target, array $input, array $context ): array|\WP_Error {
		return $this->pcov_command( $actor, $form, $target, $input, $context, false );
	}
	/**
	 * Permanently deletes an explicitly permitted nondefault native term.
	 *
	 * @since 0.1.0
	 * @param array $actor Server actor.
	 * @param array $target Exact taxonomy, ID and expected revision.
	 * @param array $context Server-issued operation identity and destination.
	 * @return array|\WP_Error Durable deletion result.
	 */
	public function pcov_delete( array $actor, array $target, array $context ): array|\WP_Error {
		return $this->pcov_command( $actor, array(), $target, array(), $context, true );
	}
	/**
	 * Executes a serialized intent-bound command without retrying uncertain effects.
	 *
	 * @since 0.1.0
	 * @param array $actor Server actor.
	 * @param array $form Optional actual saved form identity.
	 * @param array $target Exact requested identity/version.
	 * @param array $input Typed command input.
	 * @param array $context Trusted route context.
	 * @param bool  $deleting Whether this is irreversible term deletion.
	 * @return array|\WP_Error Actual durable result or safe refusal.
	 */
	private function pcov_command( array $actor, array $form, array $target, array $input, array $context, bool $deleting ): array|\WP_Error {
		$taxonomy = $target['type'] ?? null;
		$config   = $this->pcov_config( $actor, $taxonomy, $context );
		if ( is_wp_error( $config ) ) {
			return $config; }
		if ( $form ) {
			if ( null === $this->pcov_forms || ! $this->pcov_id( $form['form_id'] ?? null ) || ! $this->pcov_id( $form['revision'] ?? null ) ) {
				return $this->pcov_error( 'pcov_term_form', 503 ); }
			$form = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
			if ( is_wp_error( $form ) ) {
				return $form; }
			if ( 'enabled' !== $form['status'] || 'term' !== $form['target']['kind'] || $taxonomy !== $form['target']['type'] ) {
				return $this->pcov_error( 'pcov_term_form', 403 ); }
			$context['form'] = $form;
		}
		$id       = $target['id'] ?? null;
		$creating = null === $id;
		$action   = $deleting ? 'delete' : ( $creating ? 'create' : 'edit' );
		if ( 'term' !== ( $target['kind'] ?? null ) || ( null !== $id && ! $this->pcov_id( $id ) ) || ( $creating && ( $deleting || null !== ( $target['revision'] ?? null ) ) ) || ( ! $creating && ! $this->pcov_id( $target['revision'] ?? null ) ) || ! $config[ $action ] ) {
			return $this->pcov_error( 'pcov_term_denied', 403 ); }
		if ( null !== $id && ! $this->pcov_in_subset( $id, $config ) ) {
			return $this->pcov_error( 'pcov_term_denied', 403 ); }
		$operation  = 'pcov_term_' . $action;
		$capability = $this->pcov_capability( $actor, $taxonomy, $operation );
		if ( is_wp_error( $capability ) ) {
			return $capability; }
		$scope_context           = $context;
		$scope_context['target'] = array(
			'kind'     => 'term',
			'type'     => $taxonomy,
			'id'       => null,
			'revision' => null,
		);
		$command_scope           = $this->pcov_policy->pcov_scope( $actor, $operation, array(), $scope_context );
		if ( is_wp_error( $command_scope ) ) {
			return $command_scope; }
		$valid_scope     = 'term' === ( $command_scope['resource_kind'] ?? null ) && ( $command_scope['resource_type'] ?? null ) === $taxonomy && in_array( $command_scope['mode'] ?? null, array( 'ids', 'policy' ), true );
		$valid_predicate = 'ids' === ( $command_scope['mode'] ?? null ) || ( $command_scope['predicate_key'] ?? null ) === $operation;
		$valid_subject   = null === $id || ( ! in_array( $id, $command_scope['excluded_ids'] ?? array(), true ) && ( 'ids' !== ( $command_scope['mode'] ?? null ) || in_array( $id, $command_scope['subject_ids'] ?? array(), true ) ) );
		if ( ! $valid_scope || ! $valid_predicate || ! $valid_subject ) {
			return $this->pcov_error( 'pcov_term_denied', 403 ); }
		if ( null === $this->pcov_database ) {
			return $this->pcov_error( 'pcov_term_storage', 503 ); }
		$lock   = 'pcov_term_' . substr( hash( 'sha256', $this->pcov_database->prefix . ':' . $taxonomy ), 0, 40 );
		$locked = $this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
		if ( '1' !== (string) $locked ) {
			return $this->pcov_error( 'pcov_term_busy', 409 ); }
		try {
			$context['operation'] = $operation;
			$intent_json          = wp_json_encode( $input );
			if ( ! is_string( $intent_json ) || strlen( $intent_json ) > 65536 ) {
				return $this->pcov_error( 'pcov_term_input', 422 ); }
			$receipt = $this->pcov_operations->pcov_claim_operation(
				$actor,
				$context,
				$target,
				array(
					'taxonomy'          => $taxonomy,
					'form_id'           => $form['form_id'] ?? null,
					'form_revision'     => $form['revision'] ?? null,
					'input_fingerprint' => hash( 'sha256', $intent_json ),
				)
			);
			if ( is_wp_error( $receipt ) ) {
				return $receipt; }
			if ( 'completed' === $receipt['state'] ) {
				return $receipt['result']; }
			$current = null;
			if ( ! $creating ) {
				$current = $this->pcov_read( $actor, $target, $context );
				if ( is_wp_error( $current ) ) {
					return $this->pcov_failure( $receipt, $current, false ); }
			}
			$decision = $this->pcov_authorize( $actor, $operation, $target, $context );
			if ( is_wp_error( $decision ) ) {
				return $this->pcov_failure( $receipt, $decision, false ); }
			if ( $deleting ) {
				$guard = $this->pcov_delete_guard( $actor, $target, $config, $context );
				if ( is_wp_error( $guard ) ) {
					return $this->pcov_failure( $receipt, $guard, false ); }
				$plan = array(
					'native'      => array(),
					'meta'        => array(),
					'image'       => null,
					'clear_image' => false,
				);
			} else {
				$plan = $this->pcov_plan( $actor, $form, $target, $input, $config, $context );
				if ( is_wp_error( $plan ) ) {
					return $this->pcov_failure( $receipt, $plan, false ); }
				$parent = $plan['native']['parent'] ?? ( $current['parent'] ?? 0 );
				$guard  = $creating || array_key_exists( 'parent', $plan['native'] ) ? $this->pcov_parent( $actor, $taxonomy, $id, $parent, $config, $context ) : true;
				if ( is_wp_error( $guard ) ) {
					return $this->pcov_failure( $receipt, $guard, false ); }
				if ( $creating ) {
					$match = $this->pcov_match( $taxonomy, $plan['native']['name'], $parent );
					if ( is_wp_error( $match ) ) {
						return $this->pcov_failure( $receipt, $match, false ); }
					if ( $match instanceof \WP_Term ) {
						$existing = $this->pcov_read(
							$actor,
							array(
								'kind'     => 'term',
								'type'     => $taxonomy,
								'id'       => (int) $match->term_id,
								'revision' => null,
							),
							$context
						);
						if ( is_wp_error( $existing ) ) {
							return $this->pcov_failure( $receipt, $existing, false ); }
						return $this->pcov_finish(
							$receipt,
							$existing['resource'],
							'unchanged',
							array(
								'reused'   => true,
								'taxonomy' => $taxonomy,
							)
						);
					}
				}
			}
			$checkpoint = $this->pcov_operations->pcov_checkpoint_operation( $receipt['operation_id'], $receipt['revision'], array( 'phase' => 'persisting' ) );
			if ( is_wp_error( $checkpoint ) ) {
				return $checkpoint; }
			$receipt = $checkpoint;
			if ( $deleting ) {
				$result = wp_delete_term( $id, $taxonomy );
				if ( true !== $result ) {
					return $this->pcov_failure( $receipt, is_wp_error( $result ) ? $result : $this->pcov_error( 'pcov_term_not_deleted', 409 ), true ); }
				return $this->pcov_finish(
					$receipt,
					array(
						'kind'     => 'term',
						'id'       => $id,
						'revision' => $target['revision'],
					),
					'deleted',
					array( 'taxonomy' => $taxonomy )
				);
			}
			$native = wp_slash( $plan['native'] );
			$result = $creating ? wp_insert_term( $native['name'], $taxonomy, $native ) : wp_update_term( $id, $taxonomy, $native );
			if ( is_wp_error( $result ) ) {
				return $this->pcov_failure( $receipt, $result, true ); }
			$id                = (int) $result['term_id'];
			$native_checkpoint = $this->pcov_operations->pcov_checkpoint_operation(
				$receipt['operation_id'],
				$receipt['revision'],
				array(
					'phase'    => 'persisted',
					'resource' => array(
						'kind'     => 'term',
						'id'       => $id,
						'revision' => null,
					),
				)
			);
			if ( is_wp_error( $native_checkpoint ) ) {
				return $this->pcov_error( 'pcov_term_reconciliation', 409 ); }
			$receipt = $native_checkpoint;
			foreach ( $plan['meta'] as $key => $value ) {
				$before  = get_term_meta( $id, $key, true );
				$changed = update_term_meta( $id, $key, wp_slash( $value ) );
				if ( is_wp_error( $changed ) || ( false === $changed && $before !== $value ) ) {
					return $this->pcov_failure( $receipt, $this->pcov_error( 'pcov_term_meta', 503 ), true ); }
			}
			if ( null !== $plan['image'] || $plan['clear_image'] ) {
				$value   = $plan['clear_image'] ? null : $plan['image']['attachment_id'];
				$changed = null === $value ? delete_term_meta( $id, $config['image_meta_key'] ) : update_term_meta( $id, $config['image_meta_key'], $value );
				$stored  = get_term_meta( $id, $config['image_meta_key'], true );
				if ( is_wp_error( $changed ) || ( null !== $value && (int) $stored !== $value ) || ( null === $value && '' !== $stored ) ) {
					return $this->pcov_failure( $receipt, $this->pcov_error( 'pcov_term_image', 503 ), true ); }
			}
			$revision = $creating ? $this->pcov_definitions->pcov_object_revision( 'term', $id ) : $this->pcov_definitions->pcov_bump_object_revision( 'term', $id );
			if ( is_wp_error( $revision ) ) {
				return $this->pcov_failure( $receipt, $revision, true ); }
			return $this->pcov_finish(
				$receipt,
				array(
					'kind'     => 'term',
					'id'       => $id,
					'revision' => $revision,
				),
				$creating ? 'created' : 'updated',
				array(
					'taxonomy' => $taxonomy,
					'reused'   => false,
				)
			);
		} finally {
			$this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}
	/**
	 * Converts only authorized saved bindings or ordinary fixed native fields.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Optional saved form reference.
	 * @param array $target Exact native target.
	 * @param array $input Public typed values/clear_fields.
	 * @param array $config Trusted term configuration.
	 * @param array $context Trusted image/policy context.
	 * @return array|\WP_Error Native/meta/image plan.
	 */
	private function pcov_plan( array $actor, array $form, array $target, array $input, array $config, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $input ), array( 'values', 'clear_fields' ) ) || ! is_array( $input['values'] ?? null ) || ! is_array( $input['clear_fields'] ?? array() ) || ! array_is_list( $input['clear_fields'] ?? array() ) ) {
			return $this->pcov_error( 'pcov_term_input', 422 ); }
		$values = $input['values'];
		$clear  = $input['clear_fields'] ?? array();
		$meta   = array();
		if ( $form ) {
			if ( null === $this->pcov_forms || ! $this->pcov_id( $form['form_id'] ?? null ) || ! $this->pcov_id( $form['revision'] ?? null ) ) {
				return $this->pcov_error( 'pcov_term_form', 503 ); }
			$trusted = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
			if ( is_wp_error( $trusted ) ) {
				return $trusted; }
			if ( 'enabled' !== $trusted['status'] || 'term' !== $trusted['target']['kind'] || $trusted['target']['type'] !== $target['type'] ) {
				return $this->pcov_error( 'pcov_term_form', 403 ); }
			$patch = $this->pcov_forms->pcov_validate( $actor, $trusted, $target, $input, 'final' );
			if ( is_wp_error( $patch ) ) {
				return $patch; }
			$values = array();
			$clear  = array();
			foreach ( $trusted['schema']['fields'] as $field ) {
				$id      = $field['id'];
				$binding = $field['binding'];
				if ( ! in_array( $id, $patch['present_fields'], true ) ) {
					continue; }
				$is_clear = in_array( $id, $patch['clear_fields'], true );
				$value    = $patch['values'][ $id ] ?? null;
				if ( 'term_core' === $binding['kind'] ) {
					if ( $is_clear ) {
						$clear[] = $binding['key'];
					} else {
						$values[ $binding['key'] ] = $value; }
				} elseif ( 'term_meta' === $binding['kind'] && $binding['key'] === $config['image_meta_key'] && 'image' === $field['type'] ) {
					if ( $is_clear || array() === $value ) {
						$clear[] = 'image';
					} elseif ( is_array( $value ) && 1 === count( $value ) && isset( $value[0]['asset_ref'] ) ) {
						$values['image'] = $value[0]['asset_ref'];
					} else {
						return $this->pcov_error( 'pcov_term_image', 422 ); }
				} elseif ( 'term_meta' === $binding['kind'] ) {
					if ( str_starts_with( $binding['key'], '_' ) || $binding['key'] === $config['image_meta_key'] || in_array( $field['type'], array( 'password', 'file', 'image', 'signature', 'captcha' ), true ) ) {
						return $this->pcov_error( 'pcov_term_binding', 422 ); }
					$meta[ $binding['key'] ] = $is_clear ? '' : $value;
				} elseif ( 'none' !== $binding['kind'] ) {
					return $this->pcov_error( 'pcov_term_binding', 422 ); }
			}
		}
		if ( array_diff( array_keys( $values ), array( 'name', 'slug', 'description', 'parent', 'image' ) ) || array_diff( $clear, array( 'slug', 'description', 'parent', 'image' ) ) || array_intersect( array_keys( $values ), $clear ) ) {
			return $this->pcov_error( 'pcov_term_input', 422 ); }
		foreach ( $clear as $key ) {
			if ( 'image' !== $key ) {
				$values[ $key ] = 'parent' === $key ? 0 : ''; }
		}
		$native = array();
		foreach ( array( 'name', 'slug', 'description' ) as $key ) {
			if ( ! array_key_exists( $key, $values ) ) {
				continue; }
			if ( ! is_string( $values[ $key ] ) || strlen( $values[ $key ] ) > ( 'description' === $key ? 10000 : 200 ) || ! mb_check_encoding( $values[ $key ], 'UTF-8' ) ) {
				return $this->pcov_error( 'pcov_term_input', 422 ); }
			if ( 'slug' === $key && ! $config['slug_edit'] ) {
				return $this->pcov_error( 'pcov_term_slug_readonly', 403 ); }
			$native[ $key ] = 'description' === $key ? wp_kses_post( $values[ $key ] ) : sanitize_text_field( $values[ $key ] );
		}
		if ( ( null === $target['id'] && ! isset( $native['name'] ) ) || ( isset( $native['name'] ) && '' === trim( $native['name'] ) ) ) {
			return $this->pcov_error( 'pcov_term_name', 422 ); }
		if ( array_key_exists( 'parent', $values ) ) {
			if ( ! is_int( $values['parent'] ) || $values['parent'] < 0 || $values['parent'] > 9007199254740991 ) {
				return $this->pcov_error( 'pcov_term_parent', 422 );
			} $native['parent'] = $values['parent']; }
		$image       = null;
		$clear_image = in_array( 'image', $clear, true );
		if ( array_key_exists( 'image', $values ) || $clear_image ) {
			if ( null === $config['image_meta_key'] ) {
				return $this->pcov_error( 'pcov_term_image_disabled', 403 ); }
			if ( ! $clear_image ) {
				$image = $this->pcov_image( $actor, $target, $values['image'], 'resolve', $context );
				if ( is_wp_error( $image ) ) {
					return $image; }
			}
		}
		return array(
			'native'      => $native,
			'meta'        => $meta,
			'image'       => $image,
			'clear_image' => $clear_image,
		);
	}
	/**
	 * Reads finite server-owned settings without accepting a request config.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param mixed $taxonomy Requested bound taxonomy.
	 * @param array $context Containing destination context.
	 * @return array|\WP_Error Safe configuration.
	 */
	private function pcov_config( array $actor, mixed $taxonomy, array $context ): array|\WP_Error {
		if ( ! is_string( $taxonomy ) || ! get_taxonomy( $taxonomy ) || ( isset( $context['taxonomy'] ) && $context['taxonomy'] !== $taxonomy ) ) {
			return $this->pcov_error( 'pcov_term_taxonomy', 403 ); }
		$config = null === $this->pcov_configuration ? array() : ( $this->pcov_configuration )( $actor, $taxonomy, $context );
		if ( is_wp_error( $config ) ) {
			return $config; }
		if ( ! is_array( $config ) || array_diff( array_keys( $config ), array( 'allow_ids', 'exclude_ids', 'default_ids', 'parent_ids', 'create', 'edit', 'delete', 'slug_edit', 'image_meta_key' ) ) ) {
			return $this->pcov_error( 'pcov_term_configuration', 503 ); }
		$config = array_replace(
			array(
				'allow_ids'      => null,
				'exclude_ids'    => array(),
				'default_ids'    => array(),
				'parent_ids'     => null,
				'create'         => false,
				'edit'           => true,
				'delete'         => false,
				'slug_edit'      => false,
				'image_meta_key' => null,
			),
			$config
		);
		foreach ( array( 'allow_ids', 'exclude_ids', 'default_ids', 'parent_ids' ) as $key ) {
			if ( null === $config[ $key ] && in_array( $key, array( 'allow_ids', 'parent_ids' ), true ) ) {
				continue; }
			if ( ! is_array( $config[ $key ] ) || ! array_is_list( $config[ $key ] ) || count( $config[ $key ] ) > 2000 ) {
				return $this->pcov_error( 'pcov_term_configuration', 503 ); }
			foreach ( $config[ $key ] as $id ) {
				if ( ! $this->pcov_id( $id ) ) {
					return $this->pcov_error( 'pcov_term_configuration', 503 ); }
			}
		}
		foreach ( array( 'create', 'edit', 'delete', 'slug_edit' ) as $key ) {
			if ( ! is_bool( $config[ $key ] ) ) {
				return $this->pcov_error( 'pcov_term_configuration', 503 ); }
		}
		if ( null !== $config['image_meta_key'] && ( ! is_string( $config['image_meta_key'] ) || ! preg_match( '/\A[a-zA-Z][a-zA-Z0-9_]{0,63}\z/D', $config['image_meta_key'] ) ) ) {
			return $this->pcov_error( 'pcov_term_configuration', 503 ); }
		return $config;
	}
	/**
	 * Intersects actual native taxonomy scope with configured inclusions/exclusions.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param string $taxonomy Bound taxonomy.
	 * @param array  $config Saved settings.
	 * @param array  $context Trusted placement context.
	 * @return array|\WP_Error Fixed effective scope.
	 */
	private function pcov_scope( array $actor, string $taxonomy, array $config, array $context ): array|\WP_Error {
		$native = $this->pcov_capability( $actor, $taxonomy, 'pcov_term_list' );
		if ( is_wp_error( $native ) ) {
			return $native; }
		$context['target'] = array(
			'kind'     => 'term',
			'type'     => $taxonomy,
			'id'       => null,
			'revision' => null,
		);
		$scope             = $this->pcov_policy->pcov_scope( $actor, 'pcov_term_list', array(), $context );
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		if ( 'none' === ( $scope['mode'] ?? null ) ) {
			return array(
				'mode'    => 'none',
				'include' => array(),
				'exclude' => array(),
			); }
		if ( 'term' !== ( $scope['resource_kind'] ?? null ) || ( $scope['resource_type'] ?? null ) !== $taxonomy || ! in_array( $scope['mode'] ?? null, array( 'ids', 'policy' ), true ) || ( 'policy' === $scope['mode'] && 'pcov_term_list' !== ( $scope['predicate_key'] ?? null ) ) ) {
			return $this->pcov_error( 'pcov_term_scope', 403 ); }
		$include = 'ids' === $scope['mode'] ? ( $scope['subject_ids'] ?? array() ) : null;
		if ( null !== $config['allow_ids'] ) {
			$include = null === $include ? $config['allow_ids'] : array_values( array_intersect( $include, $config['allow_ids'] ) ); }
		$exclude = array_values( array_unique( array_merge( $scope['excluded_ids'] ?? array(), $config['exclude_ids'] ) ) );
		if ( null !== $include ) {
			$include = array_values( array_diff( $include, $exclude ) ); }
		return array(
			'mode'    => array() === $include ? 'none' : 'allowed',
			'include' => $include,
			'exclude' => $exclude,
		);
	}
	/**
	 * Checks current native object and both configured and policy subsets.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param string $taxonomy Exact taxonomy.
	 * @param int    $id Native term ID, never a numeric name.
	 * @param array  $config Saved restrictions.
	 * @param array  $context Trusted destination.
	 * @return \WP_Term|\WP_Error Actual permitted term.
	 */
	private function pcov_allowed_term( array $actor, string $taxonomy, int $id, array $config, array $context ): \WP_Term|\WP_Error {
		if ( ! $this->pcov_in_subset( $id, $config ) ) {
			return $this->pcov_error( 'pcov_term_denied', 403 ); }
		$term = get_term( $id, $taxonomy );
		if ( ! $term instanceof \WP_Term || $term->taxonomy !== $taxonomy ) {
			return $this->pcov_error( 'pcov_term_missing', 404 ); }
		$decision = $this->pcov_authorize(
			$actor,
			'pcov_term_read',
			array(
				'kind'     => 'term',
				'type'     => $taxonomy,
				'id'       => $id,
				'revision' => null,
			),
			$context
		);
		return is_wp_error( $decision ) ? $decision : $term;
	}
	/**
	 * Checks configuration membership without making an ownership claim.
	 *
	 * @since 0.1.0
	 * @param int   $id Native term ID.
	 * @param array $config Saved restrictions.
	 * @return bool Membership result.
	 */
	private function pcov_in_subset( int $id, array $config ): bool {
		return ! in_array( $id, $config['exclude_ids'], true ) && ( null === $config['allow_ids'] || in_array( $id, $config['allow_ids'], true ) ); }
	/**
	 * Requires fresh native capability in addition to configured policy.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server actor.
	 * @param string $operation Fixed term operation.
	 * @param array  $target Exact target.
	 * @param array  $context Trusted context.
	 * @return array|\WP_Error Actual policy decision.
	 */
	private function pcov_authorize( array $actor, string $operation, array $target, array $context ): array|\WP_Error {
		$native = $this->pcov_capability( $actor, $target['type'], $operation );
		return is_wp_error( $native ) ? $native : $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
	}
	/**
	 * Resolves the actual taxonomy capability for the current user.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server actor.
	 * @param string $taxonomy Exact taxonomy.
	 * @param string $operation Fixed operation.
	 * @return true|\WP_Error Current native authority.
	 */
	private function pcov_capability( array $actor, string $taxonomy, string $operation ): bool|\WP_Error {
		$tax = get_taxonomy( $taxonomy );
		$map = array(
			'pcov_term_create' => 'manage_terms',
			'pcov_term_edit'   => 'edit_terms',
			'pcov_term_delete' => 'delete_terms',
			'pcov_term_read'   => 'assign_terms',
			'pcov_term_list'   => 'assign_terms',
		);
		return $tax && 'user' === ( $actor['kind'] ?? null ) && $this->pcov_id( $actor['user_id'] ?? null ) && isset( $map[ $operation ] ) && user_can( $actor['user_id'], $tax->cap->{$map[ $operation ]} ) ? true : $this->pcov_error( 'pcov_term_denied', 403 );
	}
	/**
	 * Rejects missing, wrong-taxonomy, excluded or cyclic hierarchy changes.
	 *
	 * @since 0.1.0
	 * @param array    $actor Current actor.
	 * @param string   $taxonomy Exact taxonomy.
	 * @param int|null $id Current term or creation.
	 * @param int      $parent_id Proposed parent, zero for root.
	 * @param array    $config Trusted parent restrictions.
	 * @param array    $context Trusted destination.
	 * @return true|\WP_Error Hierarchy validity.
	 */
	private function pcov_parent( array $actor, string $taxonomy, ?int $id, int $parent_id, array $config, array $context ): bool|\WP_Error {
		if ( 0 === $parent_id ) {
			return true; }
		if ( ! is_taxonomy_hierarchical( $taxonomy ) || ( null !== $config['parent_ids'] && ! in_array( $parent_id, $config['parent_ids'], true ) ) || $parent_id === $id ) {
			return $this->pcov_error( 'pcov_term_parent', 403 ); }
		$term = $this->pcov_allowed_term( $actor, $taxonomy, $parent_id, $config, $context );
		if ( is_wp_error( $term ) ) {
			return $term; }
		if ( null !== $id && in_array( $id, array_map( 'intval', get_ancestors( $parent_id, $taxonomy, 'taxonomy' ) ), true ) ) {
			return $this->pcov_error( 'pcov_term_cycle', 422 ); }
		return true;
	}
	/**
	 * Finds an exact name at the selected hierarchy level, preserving numeric names.
	 *
	 * @since 0.1.0
	 * @param string $taxonomy Exact taxonomy.
	 * @param string $name String name, never cast to an integer.
	 * @param int    $parent_id Bound parent.
	 * @return \WP_Term|null|\WP_Error Matching existing term or absence.
	 */
	private function pcov_match( string $taxonomy, string $name, int $parent_id ): \WP_Term|null|\WP_Error {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'name'       => $name,
				'parent'     => $parent_id,
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms; }
		foreach ( $terms as $term ) {
			if ( strtolower( $name ) === strtolower( $term->name ) ) {
				return $term; }
		}
		return null;
	}
	/**
	 * Protects native default terms and consequences outside the selected subset.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $target Exact term.
	 * @param array $config Saved restrictions.
	 * @param array $context Trusted context.
	 * @return true|\WP_Error Safe deletion authorization.
	 */
	private function pcov_delete_guard( array $actor, array $target, array $config, array $context ): bool|\WP_Error {
		$taxonomy = $target['type'];
		$tax      = get_taxonomy( $taxonomy );
		$default  = 'category' === $taxonomy ? (int) get_option( 'default_category' ) : ( ! empty( $tax->default_term ) ? (int) get_option( 'default_term_' . $taxonomy ) : 0 );
		if ( $target['id'] === $default || in_array( $target['id'], $config['default_ids'], true ) ) {
			return $this->pcov_error( 'pcov_term_default', 409 ); }
		$children = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'parent'     => $target['id'],
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $children ) ) {
			return $children; }
		if ( $children ) {
			$term         = get_term( $target['id'], $taxonomy );
			$parent_check = $this->pcov_parent( $actor, $taxonomy, $target['id'], (int) $term->parent, $config, $context );
			if ( is_wp_error( $parent_check ) ) {
				return $parent_check; }
		}
		foreach ( $children as $child ) {
			if ( ! $this->pcov_in_subset( (int) $child->term_id, $config ) ) {
				return $this->pcov_error( 'pcov_term_children', 403 ); }
			$check = $this->pcov_authorize(
				$actor,
				'pcov_term_edit',
				array(
					'kind'     => 'term',
					'type'     => $taxonomy,
					'id'       => (int) $child->term_id,
					'revision' => null,
				),
				$context
			);
			if ( is_wp_error( $check ) ) {
				return $check; }
		}
		return true;
	}
	/**
	 * Resolves genuine image policy without exposing private assets or raw IDs.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $target Exact term target.
	 * @param mixed  $reference Explicit native AssetRef.
	 * @param string $phase Resolve for writing or read for display.
	 * @param array  $context Trusted media context.
	 * @return array|\WP_Error Actual safe image descriptor.
	 */
	private function pcov_image( array $actor, array $target, mixed $reference, string $phase, array $context ): array|\WP_Error {
		if ( ! is_array( $reference ) || array_diff( array_keys( $reference ), array( 'kind', 'id', 'revision' ) ) || 'attachment' !== ( $reference['kind'] ?? null ) || ! $this->pcov_id( $reference['id'] ?? null ) || ( null !== ( $reference['revision'] ?? null ) && ! $this->pcov_id( $reference['revision'] ) ) || null === $this->pcov_images ) {
			return $this->pcov_error( 'pcov_term_image_unavailable', 503 ); }
		$image = ( $this->pcov_images )( $actor, $target, $reference, $phase, $context );
		if ( is_wp_error( $image ) ) {
			return $image; }
		if ( ! is_array( $image ) || ( $image['attachment_id'] ?? null ) !== $reference['id'] || ! wp_attachment_is_image( $reference['id'] ) || ! is_string( $image['url'] ?? null ) || ! is_string( $image['alt'] ?? null ) ) {
			return $this->pcov_error( 'pcov_term_image', 403 ); }
		return array(
			'attachment_id' => $reference['id'],
			'url'           => $image['url'],
			'alt'           => $image['alt'],
		);
	}
	/**
	 * Completes the exact claimed operation after a native outcome.
	 *
	 * @since 0.1.0
	 * @param array  $receipt Current claim.
	 * @param array  $resource_ref Actual result identity.
	 * @param string $effect Actual created/updated/unchanged/deleted effect.
	 * @param array  $data Safe result detail.
	 * @return array|\WP_Error Completed result or reconciliation failure.
	 */
	private function pcov_finish( array $receipt, array $resource_ref, string $effect, array $data ): array|\WP_Error {
		$result     = array(
			'operation_id' => $receipt['operation_id'],
			'effect'       => $effect,
			'resource'     => $resource_ref,
			'state'        => 'deleted' === $effect ? 'deleted' : 'active',
			'data'         => $data,
			'warnings'     => array(),
		);
		$checkpoint = $this->pcov_operations->pcov_checkpoint_operation(
			$receipt['operation_id'],
			$receipt['revision'],
			array(
				'phase'    => 'persisted',
				'resource' => $resource_ref,
			)
		);
		if ( is_wp_error( $checkpoint ) ) {
			return $this->pcov_error( 'pcov_term_reconciliation', 409 ); }
		$stored = $this->pcov_operations->pcov_complete_operation( $receipt['operation_id'], $checkpoint['revision'], $result );
		return is_wp_error( $stored ) ? $this->pcov_failure( $checkpoint, $this->pcov_error( 'pcov_term_reconciliation', 409 ), true ) : $result;
	}
	/**
	 * Records uncertainty rather than falsely retrying or reporting success.
	 *
	 * @since 0.1.0
	 * @param array     $receipt Current claim.
	 * @param \WP_Error $error Actual operation failure.
	 * @param bool      $started Whether native persistence may have occurred.
	 * @return \WP_Error Honest error.
	 */
	private function pcov_failure( array $receipt, \WP_Error $error, bool $started ): \WP_Error {
		$this->pcov_operations->pcov_checkpoint_operation(
			$receipt['operation_id'],
			$receipt['revision'],
			array(
				'phase' => $started ? 'needs_reconciliation' : 'validated',
				'state' => $started ? 'needs_reconciliation' : 'failed',
			)
		);
		return $started ? $this->pcov_error( 'pcov_term_reconciliation', 409 ) : $error;
	}
	/**
	 * Validates exact native/JSON-safe positive integers.
	 *
	 * @since 0.1.0
	 * @param mixed $id Candidate ID or revision.
	 * @return bool Exact bounded integer result.
	 */
	private function pcov_id( mixed $id ): bool {
		return is_int( $id ) && $id > 0 && $id <= min( PHP_INT_MAX, 9007199254740991 ); }
	/**
	 * Returns safe actionable feedback without private data.
	 *
	 * @since 0.1.0
	 * @param string $code Stable error identity.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe refusal.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The category or tag action could not be completed. Check its values and permissions, then refresh before trying again.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => 503 === $status,
			)
		); }

	/**
	 * Renders one scoped management component without an outer portal shell.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current server actor.
	 * @param string $taxonomy Bound existing taxonomy.
	 * @param array  $query Finite list filters.
	 * @param array  $context Actual root routes, nonce and instance identity.
	 * @return string|\WP_Error Escaped component or denial.
	 */
	public function pcov_render( array $actor, string $taxonomy, array $query = array(), array $context = array() ): string|\WP_Error {
		$context['taxonomy'] = $taxonomy;
		$page                = $this->pcov_list( $actor, $query, $context );
		if ( is_wp_error( $page ) ) {
			return $page; }
		$config = $this->pcov_config( $actor, $taxonomy, $context );
		if ( is_wp_error( $config ) ) {
			return $config; }
		$instance = $context['instance_id'] ?? wp_unique_id( 'pcov-taxonomy-' );
		if ( ! is_string( $instance ) || ! preg_match( '/\A[A-Za-z][A-Za-z0-9_-]{0,100}\z/D', $instance ) ) {
			return $this->pcov_error( 'pcov_term_instance', 422 ); }
		$target = array(
			'kind'     => 'term',
			'type'     => $taxonomy,
			'id'       => null,
			'revision' => null,
		);
		return pcov_render_taxonomy_list(
			array(
				'instance_id' => $instance,
				'page'        => $page,
				'query'       => $query,
				'title'       => get_taxonomy( $taxonomy )->labels->name,
				'can_create'  => $config['create'] && ! is_wp_error( $this->pcov_authorize( $actor, 'pcov_term_create', $target, $context ) ),
				'transport'   => $this->pcov_transport( $context ),
			)
		);
	}
	/**
	 * Opens ordinary native CRUD without requiring a saved form schema.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $target Bound taxonomy and existing ID or null.
	 * @param array $context Actual root routes, nonce and instance identity.
	 * @return string|\WP_Error Actual native editor component.
	 */
	public function pcov_render_editor( array $actor, array $target, array $context = array() ): string|\WP_Error {
		$taxonomy = $target['type'] ?? null;
		$config   = $this->pcov_config( $actor, $taxonomy, $context );
		if ( is_wp_error( $config ) ) {
			return $config; }
		$id = $target['id'] ?? null;
		if ( 'term' !== ( $target['kind'] ?? null ) || ( null !== $id && ! $this->pcov_id( $id ) ) ) {
			return $this->pcov_error( 'pcov_term_target', 422 ); }
		$row = array(
			'resource'    => array(
				'kind'     => 'term',
				'id'       => null,
				'revision' => null,
			),
			'taxonomy'    => $taxonomy,
			'name'        => '',
			'slug'        => '',
			'description' => '',
			'parent'      => 0,
			'image'       => null,
		);
		if ( null !== $id ) {
			$row = $this->pcov_read( $actor, $target, $context );
			if ( is_wp_error( $row ) ) {
				return $row; }
			if ( ! in_array( 'edit', $row['actions'], true ) ) {
				return $this->pcov_error( 'pcov_term_denied', 403 ); }
		} elseif ( ! $config['create'] || is_wp_error( $this->pcov_authorize( $actor, 'pcov_term_create', $target, $context ) ) ) {
			return $this->pcov_error( 'pcov_term_denied', 403 ); }
		$parents = array();
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$context['taxonomy'] = $taxonomy;
			$parent_page         = $this->pcov_list( $actor, array( 'per_page' => 100 ), $context );
			if ( is_wp_error( $parent_page ) ) {
				return $parent_page; }
			foreach ( $parent_page['items'] as $parent ) {
				$parent_id = $parent['resource']['id'];
				if ( $parent_id !== $id && ( null === $config['parent_ids'] || in_array( $parent_id, $config['parent_ids'], true ) ) && ( null === $id || ! in_array( $id, array_map( 'intval', get_ancestors( $parent_id, $taxonomy, 'taxonomy' ) ), true ) ) ) {
					$parents[ $parent_id ] = $parent['name']; }
			}
			if ( $row['parent'] > 0 && ! isset( $parents[ $row['parent'] ] ) ) {
				$parent = $this->pcov_allowed_term( $actor, $taxonomy, $row['parent'], $config, $context );
				if ( ! is_wp_error( $parent ) ) {
					$parents[ $row['parent'] ] = $parent->name; }
			}
		}
		return pcov_render_taxonomy_editor(
			array(
				'row'          => $row,
				'config'       => $config,
				'parents'      => $parents,
				'hierarchical' => is_taxonomy_hierarchical( $taxonomy ),
				'transport'    => $this->pcov_transport( $context ),
			)
		);
	}
	/**
	 * Filters actual same-origin portal routes and disables missing-nonce commands.
	 *
	 * @since 0.1.0
	 * @param array $context Root-supplied transport context.
	 * @return array Safe finite browser configuration.
	 */
	private function pcov_transport( array $context ): array {
		$result = array( 'nonce' => is_string( $context['nonce'] ?? null ) ? $context['nonce'] : '' );
		$site   = wp_parse_url( home_url( '/' ) );
		foreach ( array( 'list_url', 'editor_url', 'save_url', 'delete_url', 'choices_url', 'page_url' ) as $key ) {
			$url            = $context[ $key ] ?? null;
			$parts          = is_string( $url ) ? wp_parse_url( $url ) : false;
			$result[ $key ] = is_array( $parts ) && in_array( $parts['scheme'] ?? null, array( 'http', 'https' ), true ) && ( $parts['scheme'] ?? null ) === ( $site['scheme'] ?? null ) && ( $parts['host'] ?? null ) === ( $site['host'] ?? null ) && ( $parts['port'] ?? null ) === ( $site['port'] ?? null ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && ! preg_match( '~/(?:wp-admin|wp-login\.php)(?:/|$)~', $parts['path'] ?? '' ) ? $url : null;
			if ( 'page_url' !== $key && '' === $result['nonce'] ) {
				$result[ $key ] = null; }
		}
		return $result;
	}

	/**
	 * Returns searched authorized noncyclic parent choices for the actual editor.
	 *
	 * @since 0.1.0
	 * @param array    $actor Current actor.
	 * @param string   $taxonomy Bound taxonomy.
	 * @param string   $search Bounded customer search.
	 * @param int|null $editing_id Current term or new term.
	 * @param array    $context Trusted destination context.
	 * @return array|\WP_Error Finite safe parent choice records.
	 */
	public function pcov_parent_choices( array $actor, string $taxonomy, string $search, ?int $editing_id, array $context ): array|\WP_Error {
		$context['taxonomy'] = $taxonomy;
		$config              = $this->pcov_config( $actor, $taxonomy, $context );
		if ( is_wp_error( $config ) ) {
			return $config; }
		if ( ! is_taxonomy_hierarchical( $taxonomy ) ) {
			return array( 'items' => array() ); }
		if ( null !== $editing_id ) {
			$read = $this->pcov_read(
				$actor,
				array(
					'kind'     => 'term',
					'type'     => $taxonomy,
					'id'       => $editing_id,
					'revision' => null,
				),
				$context
			);
			if ( is_wp_error( $read ) || ! in_array( 'edit', $read['actions'] ?? array(), true ) ) {
				return $this->pcov_error( 'pcov_term_denied', 403 ); }
		}
		$page = $this->pcov_list(
			$actor,
			array(
				'search'   => $search,
				'per_page' => 100,
			),
			$context
		);
		if ( is_wp_error( $page ) ) {
			return $page; }
		$items = array();
		foreach ( $page['items'] as $term ) {
			$id = $term['resource']['id'];
			if ( ! is_wp_error( $this->pcov_parent( $actor, $taxonomy, $editing_id, $id, $config, $context ) ) ) {
				$items[] = array(
					'id'   => $id,
					'name' => $term['name'],
				); }
		}
		return array( 'items' => $items );
	}
	/**
	 * Supplies current allowed values to the actual C11 saved-term form adapter.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Actual saved term form identity.
	 * @param array $target Bound native target.
	 * @param array $context Root transport and placement context.
	 * @return array|\WP_Error Operation, permitted field values and actual root transport.
	 */
	public function pcov_form_context( array $actor, array $form, array $target, array $context ): array|\WP_Error {
		if ( null === $this->pcov_forms || ! $this->pcov_id( $form['form_id'] ?? null ) ) {
			return $this->pcov_error( 'pcov_term_form', 503 ); }
		$form = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] ?? null );
		if ( is_wp_error( $form ) ) {
			return $form; }
		if ( 'enabled' !== $form['status'] || 'term' !== $form['target']['kind'] || ( $target['type'] ?? null ) !== $form['target']['type'] ) {
			return $this->pcov_error( 'pcov_term_form', 403 ); }
		$config = $this->pcov_config( $actor, $target['type'], $context );
		if ( is_wp_error( $config ) ) {
			return $config; }
		$operation = null === $target['id'] ? 'pcov_term_create' : 'pcov_term_edit';
		if ( ! $config[ null === $target['id'] ? 'create' : 'edit' ] ) {
			return $this->pcov_error( 'pcov_term_denied', 403 ); }
		$context['form'] = $form;
		$decision        = $this->pcov_authorize( $actor, $operation, $target, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$values = array();
		if ( null !== $target['id'] ) {
			$read = $this->pcov_read( $actor, $target, $context );
			if ( is_wp_error( $read ) ) {
				return $read; }
			foreach ( $form['schema']['fields'] as $field ) {
				if ( ! in_array( $field['id'], $decision['allowed_fields'] ?? array(), true ) ) {
					continue; }
				$binding = $field['binding'];
				if ( 'term_core' === $binding['kind'] && array_key_exists( $binding['key'], $read ) ) {
					$values[ $field['id'] ] = $read[ $binding['key'] ]; }
				if ( 'term_meta' === $binding['kind'] && ! str_starts_with( $binding['key'], '_' ) && ! in_array( $field['type'], array( 'password', 'signature', 'captcha' ), true ) ) {
					if ( 'image' === $field['type'] && $binding['key'] === $config['image_meta_key'] ) {
						$values[ $field['id'] ] = $read['image'] ? array(
							array(
								'asset_ref' => array(
									'kind'     => 'attachment',
									'id'       => $read['image']['attachment_id'],
									'revision' => null,
								),
							),
						) : array(); } elseif ( ! in_array( $field['type'], array( 'image', 'file' ), true ) ) {
						$values[ $field['id'] ] = get_term_meta( $target['id'], $binding['key'], true ); }
				}
			}
		}
		return array(
			'operation' => $operation,
			'values'    => $values,
			'transport' => $context['form_transport'] ?? array(),
		);
	}
}
