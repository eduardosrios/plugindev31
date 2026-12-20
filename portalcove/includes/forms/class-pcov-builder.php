<?php
/**
 * Owner-only visual form configuration and atomic persistence.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Compiles complete form candidates before one protected repository write.
 *
 * @since 0.1.0
 */
final class Pcov_Builder {
	/**
	 * Protected definition repository.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_repository;
	/**
	 * Shared request actor issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current configuration policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Additional selected workflow and adapter validation, never a request callback.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_validator;
	/**
	 * Receives explicit trusted application dependencies.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $repository Protected repository.
	 * @param Pcov_ActorResolver        $actors Shared actor issuer.
	 * @param Pcov_Policy               $policy Current owner policy.
	 * @param callable|null             $validator Optional selected-domain configuration validator.
	 */
	public function __construct( Pcov_DefinitionRepository $repository, Pcov_ActorResolver $actors, Pcov_Policy $policy, ?callable $validator = null ) {
		$this->pcov_repository = $repository;
		$this->pcov_actors     = $actors;
		$this->pcov_policy     = $policy;
		$this->pcov_validator  = null === $validator ? null : \Closure::fromCallable( $validator );
	}
	/**
	 * Lists actual saved forms within the fresh policy scope before pagination.
	 *
	 * @since 0.1.0
	 * @param array $query Page and per_page only.
	 * @return array|\WP_Error Current form page or refusal.
	 */
	public function pcov_list( array $query = array() ): array|\WP_Error {
		$decision = $this->pcov_authorize( 'pcov_definition_read', null, null );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		return $this->pcov_repository->pcov_list_definitions( 'form', $decision['scope'] ?? array(), $query );
	}
	/**
	 * Opens a saved definition or a harmless unsaved draft starter.
	 *
	 * @since 0.1.0
	 * @param int|null $id Positive saved ID, or null for a new draft.
	 * @return array|\WP_Error Definition with server identity or refusal.
	 */
	public function pcov_open( ?int $id = null ): array|\WP_Error {
		if ( null !== $id && $id < 1 ) {
			return self::pcov_error( 'pcov_invalid_request', 422 ); }
		$decision = $this->pcov_authorize( 'pcov_definition_read', $id, null );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		if ( null === $id ) {
			return self::pcov_starter(); }
		$saved = $this->pcov_repository->pcov_get_definition( 'form', $id );
		if ( null === $saved ) {
			return self::pcov_error( 'pcov_form_missing', 404 ); }
		if ( is_wp_error( $saved ) ) {
			return $saved; }
		if ( ! is_array( $saved['payload']['schema'] ?? null ) || ! is_array( $saved['payload']['target'] ?? null ) || ! is_array( $saved['payload']['workflow'] ?? null ) ) {
			return self::pcov_error( 'pcov_storage_corrupt', 503 ); }
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $saved['payload']['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled; }
		$saved['payload']['schema']        = $compiled['schema'];
		$saved['payload']['name']        ??= __( 'Form', 'portalcove' ) . ' ' . $id;
		$saved['payload']['alias']       ??= 'form_' . $id;
		$saved['payload']['description'] ??= '';
		return $saved;
	}
	/**
	 * Builds the authorized editor view with actual local published page choices.
	 *
	 * @since 0.1.0
	 * @param int|null $id Existing form ID, or null for a new draft.
	 * @param array    $actions Trusted same-origin save and clone route URLs.
	 * @return array|\WP_Error Current editor view or permission/load failure.
	 */
	public function pcov_editor( ?int $id = null, array $actions = array() ): array|\WP_Error {
		$definition = $this->pcov_open( $id );
		if ( is_wp_error( $definition ) ) {
			return $definition; }
		$pages = array();
		foreach ( get_pages(
			array(
				'post_status' => 'publish',
				'sort_column' => 'post_title',
				'sort_order'  => 'ASC',
			)
		) as $page ) {
			if ( $page instanceof \WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status ) {
				$pages[] = array(
					'id'    => $page->ID,
					'label' => $page->post_title,
				); }
		}
		return array(
			'definition' => $definition,
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'actions'    => array_intersect_key( $actions, array_flip( array( 'save', 'clone' ) ) ),
			'pages'      => $pages,
		);
	}

	/**
	 * Saves a nonce-bound complete candidate after compilation and current policy.
	 *
	 * @since 0.1.0
	 * @param array  $input Exact id, expected_revision, state and payload candidate.
	 * @param string $nonce Native wp_rest browser nonce.
	 * @return array|\WP_Error Actual persisted definition or refusal/conflict.
	 */
	public function pcov_save( array $input, string $nonce ): array|\WP_Error {
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 ); }
		if ( array_diff( array_keys( $input ), array( 'id', 'expected_revision', 'state', 'payload' ) ) || 4 !== count( $input ) || ! array_key_exists( 'id', $input ) || ! array_key_exists( 'expected_revision', $input ) || ( null !== $input['id'] && ( ! is_int( $input['id'] ) || $input['id'] < 1 ) ) || ( null === $input['id'] && null !== $input['expected_revision'] ) || ( null !== $input['id'] && ( ! is_int( $input['expected_revision'] ) || $input['expected_revision'] < 1 ) ) || ! in_array( $input['state'], array( 'draft', 'enabled', 'disabled' ), true ) || ! is_array( $input['payload'] ) ) {
			return self::pcov_error( 'pcov_invalid_request', 422 ); }
		$decision = $this->pcov_authorize( 'pcov_definition_save', $input['id'], $input['expected_revision'] );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$previous = null;
		if ( null !== $input['id'] ) {
			$previous = $this->pcov_repository->pcov_get_definition( 'form', $input['id'] );
			if ( is_wp_error( $previous ) ) {
				return $previous; }
			if ( null === $previous ) {
				return self::pcov_error( 'pcov_form_missing', 404 ); }
			if ( $previous['revision'] !== $input['expected_revision'] ) {
				return self::pcov_error( 'pcov_revision_conflict', 409 ); }
		}
		$payload = $this->pcov_validate( $input['payload'], $previous['payload'] ?? array() );
		if ( is_wp_error( $payload ) ) {
			return $payload; }
		return $this->pcov_repository->pcov_cas_definition(
			array(
				'kind'           => 'form',
				'id'             => $input['id'],
				'revision'       => $input['expected_revision'],
				'schema_version' => 1,
				'state'          => $input['state'],
				'payload'        => $payload,
			),
			$input['expected_revision']
		);
	}
	/**
	 * Copies a current form into an independent draft without enabling it.
	 *
	 * @since 0.1.0
	 * @param int    $id Source definition ID.
	 * @param int    $expected_revision Current source revision.
	 * @param string $nonce Native wp_rest browser nonce.
	 * @return array|\WP_Error New saved draft or a real failure.
	 */
	public function pcov_clone( int $id, int $expected_revision, string $nonce ): array|\WP_Error {
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 ); }
		$source = $this->pcov_open( $id );
		if ( is_wp_error( $source ) ) {
			return $source; }
		if ( $source['revision'] !== $expected_revision ) {
			return self::pcov_error( 'pcov_revision_conflict', 409 ); }
		$payload          = $source['payload'];
		$payload['name']  = mb_substr( ( $payload['name'] ?? __( 'Form', 'portalcove' ) ) . ' ' . __( 'copy', 'portalcove' ), 0, 255 );
		$payload['alias'] = 'form_' . str_replace( '-', '', wp_generate_uuid4() );
		$decision         = $this->pcov_authorize( 'pcov_definition_save', null, null );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$payload = $this->pcov_validate( $payload, $source['payload'] );
		if ( is_wp_error( $payload ) ) {
			return $payload; }
		return $this->pcov_repository->pcov_cas_definition(
			array(
				'kind'           => 'form',
				'id'             => null,
				'revision'       => null,
				'schema_version' => 1,
				'state'          => 'draft',
				'payload'        => $payload,
			),
			null
		);
	}
	/**
	 * Validates the fixed schema and exact selected target without mutating content.
	 *
	 * @since 0.1.0
	 * @param array $payload Complete proposed form payload.
	 * @param array $previous Current trusted payload; defaults empty on create.
	 * @return array|\WP_Error Compiled safe payload or configuration refusal.
	 */
	public function pcov_validate( array $payload, array $previous = array() ): array|\WP_Error {
		if ( array_diff( array_keys( $payload ), array( 'name', 'alias', 'description', 'target', 'schema', 'workflow', 'workflow_reset' ) ) || ! is_array( $payload['schema'] ?? null ) || ! is_array( $payload['workflow'] ?? null ) || ! is_array( $payload['target'] ?? null ) || ! is_string( $payload['name'] ?? null ) || '' === trim( $payload['name'] ) || mb_strlen( $payload['name'] ) > 255 || ! is_string( $payload['alias'] ?? null ) || 1 !== preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $payload['alias'] ) || ! is_string( $payload['description'] ?? '' ) || mb_strlen( $payload['description'] ?? '' ) > 8192 ) {
			return self::pcov_error( 'pcov_form_configuration', 422 ); }
		$target = $payload['target'];
		if ( 2 !== count( $target ) || ! isset( $target['kind'] ) || ! array_key_exists( 'type', $target ) || ! in_array( $target['kind'], array( 'post', 'user', 'term' ), true ) || ( 'post' === $target['kind'] && ( ! is_string( $target['type'] ) || ! post_type_exists( $target['type'] ) || in_array( $target['type'], array( 'attachment', 'revision', 'nav_menu_item' ), true ) || str_starts_with( $target['type'], 'pcov_' ) ) ) || ( 'term' === $target['kind'] && ( ! is_string( $target['type'] ) || ! taxonomy_exists( $target['type'] ) ) ) || ( 'user' === $target['kind'] && ! in_array( $target['type'], array( null, 'user' ), true ) ) ) {
			return self::pcov_error( 'pcov_form_target', 422 ); }
		if ( 'user' === $target['kind'] ) {
			$target['type']    = 'user';
			$payload['target'] = $target;
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $payload['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled; }
		foreach ( $compiled['fields'] as $field ) {
			if ( 'literal' === $field['default']['source'] ) {
				$shape = self::pcov_metadata()[ 'value_' . $field['type'] ];
				if ( 'hidden' === $field['type'] ) {
					$hidden_type = $field['options']['hidden']['value_type'] ?? 'string';
					$shape       = match ( $hidden_type ) {
						'boolean' => array( 'type' => 'boolean' ), 'integer' => array(
							'type'    => 'integer',
							'minimum' => -9007199254740991,
						), 'choice_many' => array(
							'type'  => 'array',
							'items' => self::pcov_metadata()['value_select'],
						), 'choice_one' => self::pcov_metadata()['value_select'], 'decimal' => self::pcov_metadata()['value_number'], default => array( 'type' => 'string' ) };
				}
				if ( ! self::pcov_shape( $field['default']['value'], $shape ) ) {
					return self::pcov_error( 'pcov_form_default', 422 ); }
			}
			$kind = $field['binding']['kind'];
			if ( ( str_ends_with( $kind, '_core' ) || str_ends_with( $kind, '_meta' ) ) && ! str_starts_with( $kind, $target['kind'] . '_' ) ) {
				return self::pcov_error( 'pcov_form_binding', 422 ); }
			if ( 'taxonomy' === $kind && ( 'post' !== $target['kind'] || ! is_object_in_taxonomy( $target['type'], $field['binding']['key'] ) ) ) {
				return self::pcov_error( 'pcov_form_binding', 422 ); }
		}
		$payload['schema'] = $compiled['schema'];
		if ( null !== $this->pcov_validator ) {
			$validated = ( $this->pcov_validator )( $payload, $previous );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
			if ( is_array( $validated ) ) {
				foreach ( array( 'name', 'alias', 'description', 'target', 'schema' ) as $key ) {
					if ( ( $validated[ $key ] ?? null ) !== ( $payload[ $key ] ?? null ) ) {
						return self::pcov_error( 'pcov_form_configuration', 422 );
					}
				}
				if ( ! is_array( $validated['workflow'] ?? null ) || array_diff( array_keys( $validated ), array( 'name', 'alias', 'description', 'target', 'schema', 'workflow' ) ) ) {
					return self::pcov_error( 'pcov_form_configuration', 422 );
				}
				$payload = $validated;
			} elseif ( true !== $validated || array_key_exists( 'workflow_reset', $payload ) ) {
				return self::pcov_error( 'pcov_form_configuration', 422 );
			}
		} elseif ( array_key_exists( 'workflow_reset', $payload ) ) {
			return self::pcov_error( 'pcov_form_configuration', 422 );
		}
		$workflow = $this->pcov_workflow( $payload['workflow'], $previous['workflow'] ?? array() );
		if ( is_wp_error( $workflow ) ) {
			return $workflow; }
		$payload['schema']      = $compiled['schema'];
		$payload['workflow']    = $workflow;
		$payload['name']        = sanitize_text_field( $payload['name'] );
		$payload['description'] = wp_kses_post( $payload['description'] ?? '' );
		return $payload;
	}
	/**
	 * Validates owned workflow keys while preserving unchanged domain configuration.
	 *
	 * @since 0.1.0
	 * @param array $workflow Proposed workflow configuration.
	 * @param array $previous Trusted saved workflow.
	 * @return array|\WP_Error Validated workflow or exact refusal.
	 */
	private function pcov_workflow( array $workflow, array $previous ): array|\WP_Error {
		$known = self::pcov_metadata()['workflow']['properties'];
		foreach ( $workflow as $key => $value ) {
			if ( ! isset( $known[ $key ] ) ) {
				if ( null === $this->pcov_validator && ( ! array_key_exists( $key, $previous ) || $previous[ $key ] !== $value ) ) {
					return self::pcov_error( 'pcov_form_workflow', 422 ); }
				continue;
			}
			if ( ! $this->pcov_workflow_shape( $value, $previous[ $key ] ?? null, $known[ $key ] ) ) {
				return self::pcov_error( 'pcov_form_workflow', 422 ); }
		}
		foreach ( $previous as $key => $value ) {
			if ( null === $this->pcov_validator && ! isset( $known[ $key ] ) && ! array_key_exists( $key, $workflow ) ) {
				return self::pcov_error( 'pcov_form_workflow', 422 ); }
		}
		$statuses = $workflow['allowed_statuses'] ?? array( 'draft', 'pending' );
		foreach ( $statuses as $status ) {
			if ( ! get_post_status_object( $status ) ) {
					return self::pcov_error( 'pcov_form_workflow', 422 ); }
		}
		if ( ! in_array( $workflow['create_status'] ?? 'pending', $statuses, true ) || ( 'preserve' !== ( $workflow['update_status'] ?? 'preserve' ) && ! in_array( $workflow['update_status'], $statuses, true ) ) ) {
			return self::pcov_error( 'pcov_form_workflow', 422 ); }
		return $workflow;
	}
	/**
	 * Keeps unchanged domain extensions nested inside an owned settings group.
	 *
	 * @since 0.1.0
	 * @param mixed $value Proposed value.
	 * @param mixed $previous Trusted previous value or null.
	 * @param array $shape Fixed owned settings structure.
	 * @return bool Whether owned values are valid and other values retained.
	 */
	private function pcov_workflow_shape( mixed $value, mixed $previous, array $shape ): bool {
		if ( 'object' !== ( $shape['type'] ?? null ) ) {
			return self::pcov_shape( $value, $shape ); }
		if ( ! is_array( $value ) ) {
			return false; }
		$previous = is_array( $previous ) ? $previous : array();
		foreach ( $value as $key => $item ) {
			if ( isset( $shape['properties'][ $key ] ) ) {
				if ( ! $this->pcov_workflow_shape( $item, $previous[ $key ] ?? null, $shape['properties'][ $key ] ) ) {
							return false;
				}
			} elseif ( null === $this->pcov_validator && ( ! array_key_exists( $key, $previous ) || $previous[ $key ] !== $item ) ) {
				return false; }
		}
		foreach ( $previous as $key => $item ) {
			if ( null === $this->pcov_validator && ! isset( $shape['properties'][ $key ] ) && ! array_key_exists( $key, $value ) ) {
					return false; }
		}
		return array() === array_diff( $shape['required'] ?? array(), array_keys( $value ) );
	}

	/**
	 * Checks only the baked finite workflow settings structure.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate typed value.
	 * @param array $shape Fixed internal property shape.
	 * @return bool Whether the value has the selected shape.
	 */
	private static function pcov_shape( mixed $value, array $shape ): bool {
		if ( isset( $shape['$ref'] ) ) {
			$metadata = self::pcov_metadata();
			$key      = basename( $shape['$ref'] );
			return isset( $metadata[ $key ] ) && self::pcov_shape( $value, $metadata[ $key ] ); }
		if ( isset( $shape['oneOf'] ) || isset( $shape['anyOf'] ) ) {
			$matches = 0;
			foreach ( $shape['oneOf'] ?? $shape['anyOf'] as $variant ) {
				if ( self::pcov_shape( $value, $variant ) ) {
					++$matches;
				}
			} return isset( $shape['oneOf'] ) ? 1 === $matches : $matches > 0; }
		if ( array_key_exists( 'const', $shape ) ) {
			return $value === $shape['const']; }
		if ( 'null' === ( $shape['type'] ?? null ) ) {
			return null === $value; }
		if ( isset( $shape['enum'] ) ) {
			return in_array( $value, $shape['enum'], true ); }
		if ( ! isset( $shape['type'] ) ) {
			return false; }
		if ( 'boolean' === $shape['type'] ) {
			return is_bool( $value ); }
		if ( 'integer' === $shape['type'] ) {
			return is_int( $value ) && $value >= ( $shape['minimum'] ?? 0 ) && $value <= ( $shape['maximum'] ?? 9007199254740991 ); }
		if ( 'string' === $shape['type'] ) {
			return is_string( $value ) && mb_strlen( $value ) >= ( $shape['minLength'] ?? 0 ) && mb_strlen( $value ) <= ( $shape['maxLength'] ?? 8192 ) && ( ! isset( $shape['pattern'] ) || 1 === preg_match( '~' . str_replace( '~', '\\~', $shape['pattern'] ) . '~uD', $value ) ); }
		if ( 'array' === $shape['type'] ) {
			if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > ( $shape['maxItems'] ?? 2000 ) ) {
				return false; }
			foreach ( $value as $item ) {
				if ( ! self::pcov_shape( $item, $shape['items'] ) ) {
						return false; }
			}
			return count( $value ) === count( array_unique( $value, SORT_REGULAR ) );
		}
		if ( 'object' === $shape['type'] ) {
			if ( ! is_array( $value ) || count( $value ) > ( $shape['maxProperties'] ?? 500 ) ) {
				return false; }
			$properties = $shape['properties'] ?? array();
			foreach ( $value as $key => $item ) {
				if ( isset( $properties[ $key ] ) ) {
					if ( ! self::pcov_shape( $item, $properties[ $key ] ) ) {
						return false;
					}
				} elseif ( isset( $shape['additionalProperties']['not'] ) ) {
					if ( null === $item || ( isset( $shape['propertyNames']['pattern'] ) && 1 !== preg_match( '~' . $shape['propertyNames']['pattern'] . '~uD', (string) $key ) ) ) {
						return false;
					}
				} else {
					return false; }
			}
			return array() === array_diff( $shape['required'] ?? array(), array_keys( $value ) );
		}
		return false;
	}
	/**
	 * Creates one explicit unsaved post form without generating site content.
	 *
	 * @since 0.1.0
	 * @return array Draft envelope with no persisted identity.
	 */
	public static function pcov_starter(): array {
		return array(
			'kind'           => 'form',
			'id'             => null,
			'revision'       => null,
			'schema_version' => 1,
			'state'          => 'draft',
			'payload'        => array(
				'name'        => __( 'Untitled form', 'portalcove' ),
				'alias'       => 'form_' . str_replace( '-', '', wp_generate_uuid4() ),
				'description' => '',
				'target'      => array(
					'kind' => 'post',
					'type' => 'post',
				),
				'workflow'    => array(
					'create_status'    => 'pending',
					'update_status'    => 'preserve',
					'allowed_statuses' => array( 'draft', 'pending' ),
					'comments'         => 'inherit',
				),
				'schema'      => array(
					'fields' => array(),
					'steps'  => array(
						array(
							'id'        => 'step_main',
							'label'     => __( 'Details', 'portalcove' ),
							'condition' => null,
							'children'  => array(),
						),
					),
					'ui'     => array(
						'multi_step'     => false,
						'progress'       => array(
							'kind'           => 'steps',
							'show_titles'    => true,
							'active_color'   => '#2563eb',
							'complete_color' => '#16856b',
						),
						'previous_label' => __( 'Previous', 'portalcove' ),
						'next_label'     => __( 'Next', 'portalcove' ),
						'submit_label'   => __( 'Submit', 'portalcove' ),
						'theme_style'    => 'plugin',
					),
				),
			),
		);
	}
	/**
	 * Rechecks native capabilities and the same current policy used by routes.
	 *
	 * @since 0.1.0
	 * @param string   $operation Fixed definition read/save operation.
	 * @param int|null $id Actual saved definition ID.
	 * @param int|null $revision Expected saved revision.
	 * @return array|\WP_Error Fresh policy decision or refusal.
	 */
	private function pcov_authorize( string $operation, ?int $id, ?int $revision ): array|\WP_Error {
		if ( ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 ); }
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		return $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => 'form',
				'id'       => $id,
				'revision' => $revision,
			),
			array()
		);
	}
	/**
	 * Builds a safe error without reflecting submitted configuration.
	 *
	 * @since 0.1.0
	 * @param string $code Stable machine code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe configuration error.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The form was not saved. Review its settings, or reload after a revision conflict. Your draft remains open.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
	/**
	 * Returns baked selected control metadata for real bounded visual inputs.
	 *
	 * @since 0.1.0
	 * @return array Fixed schema and translated customer labels.
	 */
	public static function pcov_metadata(): array {
		$metadata                           = json_decode(
			<<<'PCOV_BUILDER_METADATA'
		{"typeOptions":{"type":"object","additionalProperties":false,"properties":{"text":{"type":"object","additionalProperties":false,"properties":{"min_length":{"type":"integer","minimum":0,"maximum":104857600},"max_length":{"type":"integer","minimum":0,"maximum":104857600},"placeholder":{"type":"string","maxLength":255},"autocomplete":{"type":"string","maxLength":255},"pattern_preset":{"enum":["none","letters","alphanumeric","digits","international_phone","hex_color","postal_code","slug"]},"custom_pattern":{"type":"string","maxLength":255},"custom_message":{"type":"string","maxLength":1024},"trim":{"type":"boolean"},"rows":{"type":"integer","minimum":0,"maximum":104857600}}},"textarea":{"type":"object","additionalProperties":false,"properties":{"min_length":{"type":"integer","minimum":0,"maximum":104857600},"max_length":{"type":"integer","minimum":0,"maximum":104857600},"placeholder":{"type":"string","maxLength":255},"autocomplete":{"type":"string","maxLength":255},"pattern_preset":{"enum":["none","letters","alphanumeric","digits","international_phone","hex_color","postal_code","slug"]},"custom_pattern":{"type":"string","maxLength":255},"custom_message":{"type":"string","maxLength":1024},"trim":{"type":"boolean"},"rows":{"type":"integer","minimum":0,"maximum":104857600}}},"rich_text":{"type":"object","additionalProperties":false,"properties":{"min_length":{"type":"integer","minimum":0,"maximum":104857600},"max_length":{"type":"integer","minimum":0,"maximum":104857600},"editor_mode":{"enum":["plain","visual","html","combined","teeny"]},"media_controls":{"type":"boolean"},"rows":{"type":"integer","minimum":0,"maximum":104857600}}},"teeny":{"type":"object","additionalProperties":false,"properties":{"min_length":{"type":"integer","minimum":0,"maximum":104857600},"max_length":{"type":"integer","minimum":0,"maximum":104857600},"editor_mode":{"enum":["plain","visual","html","combined","teeny"]},"media_controls":{"type":"boolean"},"rows":{"type":"integer","minimum":0,"maximum":104857600}}},"email":{"type":"object","additionalProperties":false,"properties":{"placeholder":{"type":"string","maxLength":255},"max_length":{"type":"integer","minimum":0,"maximum":104857600},"autocomplete":{"type":"string","maxLength":255}}},"secondary_email":{"type":"object","additionalProperties":false,"properties":{"placeholder":{"type":"string","maxLength":255},"max_length":{"type":"integer","minimum":0,"maximum":104857600},"autocomplete":{"type":"string","maxLength":255}}},"url":{"type":"object","additionalProperties":false,"properties":{"placeholder":{"type":"string","maxLength":255},"max_length":{"type":"integer","minimum":0,"maximum":104857600},"allow_empty":{"type":"boolean"}}},"phone":{"type":"object","additionalProperties":false,"properties":{"placeholder":{"type":"string","maxLength":255},"pattern_preset":{"enum":["none","letters","alphanumeric","digits","international_phone","hex_color","postal_code","slug"]},"custom_pattern":{"type":"string","maxLength":255},"custom_message":{"type":"string","maxLength":1024},"max_length":{"type":"integer","minimum":0,"maximum":104857600}}},"password":{"type":"object","additionalProperties":false,"properties":{"min_length":{"type":"integer","minimum":0,"maximum":104857600},"max_length":{"type":"integer","minimum":0,"maximum":104857600},"confirm_field":{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$"},"strength_hint":{"type":"boolean"}}},"number":{"type":"object","additionalProperties":false,"properties":{"min":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"max":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"step":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"scale":{"type":"integer","minimum":0,"maximum":6},"placeholder":{"type":"string","maxLength":255}}},"range":{"type":"object","additionalProperties":false,"properties":{"min":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"max":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"step":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"scale":{"type":"integer","minimum":0,"maximum":6},"placeholder":{"type":"string","maxLength":255}}},"rating":{"type":"object","additionalProperties":false,"properties":{"min":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"max":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"icon_label":{"type":"string","maxLength":255}}},"date":{"type":"object","additionalProperties":false,"properties":{"min_date":{"type":"string","maxLength":255},"max_date":{"type":"string","maxLength":255},"display_format":{"type":"string","maxLength":255}}},"date_of_birth":{"type":"object","additionalProperties":false,"properties":{"min_date":{"type":"string","maxLength":255},"max_date":{"type":"string","maxLength":255},"display_format":{"type":"string","maxLength":255}}},"time":{"type":"object","additionalProperties":false,"properties":{"min_time":{"type":"string","maxLength":255},"max_time":{"type":"string","maxLength":255},"interval_minutes":{"type":"integer","minimum":0,"maximum":104857600},"display_format":{"type":"string","maxLength":255},"seconds":{"type":"boolean"}}},"address":{"type":"object","additionalProperties":false,"properties":{"parts":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"required_parts":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"country_allow":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"country_deny":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"country_default":{"type":"string","maxLength":2}}},"country":{"type":"object","additionalProperties":false,"properties":{"allow":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"deny":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"default_country":{"type":"string","maxLength":255},"placeholder":{"type":"string","maxLength":255}}},"select":{"type":"object","additionalProperties":false,"properties":{"choices":{"type":"array","items":{"type":"object","additionalProperties":false,"required":["value","label"],"properties":{"value":{"type":"string","minLength":1,"maxLength":255},"label":{"type":"string","maxLength":255}}},"maxItems":2000},"source":{"type":"object","additionalProperties":false,"required":["kind"],"properties":{"kind":{"enum":["static","taxonomy","users","registered"]},"taxonomy":{"type":"string","maxLength":64},"allow_ids":{"type":"array","items":{"type":"integer","minimum":1,"maximum":9007199254740991},"maxItems":2000,"uniqueItems":true},"exclude_ids":{"type":"array","items":{"type":"integer","minimum":1,"maximum":9007199254740991},"maxItems":2000,"uniqueItems":true},"allow_new":{"type":"boolean"},"registry_key":{"type":"string","maxLength":64}}},"placeholder":{"type":"string","maxLength":255},"enhanced":{"type":"boolean"},"value_display":{"enum":["stored_label","underscores_as_spaces"]}}},"radio":{"type":"object","additionalProperties":false,"properties":{"choices":{"type":"array","items":{"type":"object","additionalProperties":false,"required":["value","label"],"properties":{"value":{"type":"string","minLength":1,"maxLength":255},"label":{"type":"string","maxLength":255}}},"maxItems":2000},"source":{"type":"object","additionalProperties":false,"required":["kind"],"properties":{"kind":{"enum":["static","taxonomy","users","registered"]},"taxonomy":{"type":"string","maxLength":64},"allow_ids":{"type":"array","items":{"type":"integer","minimum":1,"maximum":9007199254740991},"maxItems":2000,"uniqueItems":true},"exclude_ids":{"type":"array","items":{"type":"integer","minimum":1,"maximum":9007199254740991},"maxItems":2000,"uniqueItems":true},"allow_new":{"type":"boolean"},"registry_key":{"type":"string","maxLength":64}}},"placeholder":{"type":"string","maxLength":255},"enhanced":{"type":"boolean"},"value_display":{"enum":["stored_label","underscores_as_spaces"]}}},"multiselect":{"type":"object","additionalProperties":false,"properties":{"choices":{"type":"array","items":{"type":"object","additionalProperties":false,"required":["value","label"],"properties":{"value":{"type":"string","minLength":1,"maxLength":255},"label":{"type":"string","maxLength":255}}},"maxItems":2000},"source":{"type":"object","additionalProperties":false,"required":["kind"],"properties":{"kind":{"enum":["static","taxonomy","users","registered"]},"taxonomy":{"type":"string","maxLength":64},"allow_ids":{"type":"array","items":{"type":"integer","minimum":1,"maximum":9007199254740991},"maxItems":2000,"uniqueItems":true},"exclude_ids":{"type":"array","items":{"type":"integer","minimum":1,"maximum":9007199254740991},"maxItems":2000,"uniqueItems":true},"allow_new":{"type":"boolean"},"registry_key":{"type":"string","maxLength":64}}},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600},"exact_items":{"type":"integer","minimum":0,"maximum":104857600},"enhanced":{"type":"boolean"},"value_display":{"enum":["stored_label","underscores_as_spaces"]}}},"checkbox_group":{"type":"object","additionalProperties":false,"properties":{"choices":{"type":"array","items":{"type":"object","additionalProperties":false,"required":["value","label"],"properties":{"value":{"type":"string","minLength":1,"maxLength":255},"label":{"type":"string","maxLength":255}}},"maxItems":2000},"source":{"type":"object","additionalProperties":false,"required":["kind"],"properties":{"kind":{"enum":["static","taxonomy","users","registered"]},"taxonomy":{"type":"string","maxLength":64},"allow_ids":{"type":"array","items":{"type":"integer","minimum":1,"maximum":9007199254740991},"maxItems":2000,"uniqueItems":true},"exclude_ids":{"type":"array","items":{"type":"integer","minimum":1,"maximum":9007199254740991},"maxItems":2000,"uniqueItems":true},"allow_new":{"type":"boolean"},"registry_key":{"type":"string","maxLength":64}}},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600},"exact_items":{"type":"integer","minimum":0,"maximum":104857600},"enhanced":{"type":"boolean"},"value_display":{"enum":["stored_label","underscores_as_spaces"]}}},"checkbox":{"type":"object","additionalProperties":false,"properties":{"checked_label":{"type":"string","maxLength":255}}},"color":{"type":"object","additionalProperties":false,"properties":{"palette":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"allow_custom":{"type":"boolean"}}},"hidden":{"type":"object","additionalProperties":false,"properties":{"value_type":{"enum":["string","boolean","integer","decimal","date","time","choice_one","choice_many"]}}},"terms":{"type":"object","additionalProperties":false,"properties":{"text":{"type":"string","maxLength":8192},"link_url":{"type":"string","maxLength":2048},"revision":{"type":"string","maxLength":128}}},"repeat":{"type":"object","additionalProperties":false,"properties":{"children":{"type":"array","items":{"$ref":"#/$defs/field"},"minItems":1,"maxItems":32},"min_rows":{"type":"integer","minimum":0,"maximum":104857600},"max_rows":{"type":"integer","minimum":0,"maximum":104857600},"add_label":{"type":"string","maxLength":255},"remove_label":{"type":"string","maxLength":255}}},"table":{"type":"object","additionalProperties":false,"properties":{"columns":{"type":"array","items":{"$ref":"#/$defs/field"},"minItems":1,"maxItems":32},"min_rows":{"type":"integer","minimum":0,"maximum":104857600},"max_rows":{"type":"integer","minimum":0,"maximum":104857600},"add_label":{"type":"string","maxLength":255},"remove_label":{"type":"string","maxLength":255}}},"media":{"type":"object","additionalProperties":false,"properties":{"allowed_mime":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"max_bytes":{"type":"integer","minimum":0,"maximum":104857600},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600},"min_width":{"type":"integer","minimum":0,"maximum":104857600},"min_height":{"type":"integer","minimum":0,"maximum":104857600},"max_width":{"type":"integer","minimum":0,"maximum":104857600},"max_height":{"type":"integer","minimum":0,"maximum":104857600},"library_scope":{"enum":["own","policy_selected"]},"capture":{"type":"boolean"},"metadata":{"type":"array","items":{"enum":["title","alt","caption","description"]},"uniqueItems":true,"maxItems":4},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"enum":["none","first","explicit_choice"]},"fallback_attachment_id":{"type":"integer","minimum":1,"maximum":9007199254740991}}},"file":{"type":"object","additionalProperties":false,"properties":{"allowed_mime":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"max_bytes":{"type":"integer","minimum":0,"maximum":104857600},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600},"min_width":{"type":"integer","minimum":0,"maximum":104857600},"min_height":{"type":"integer","minimum":0,"maximum":104857600},"max_width":{"type":"integer","minimum":0,"maximum":104857600},"max_height":{"type":"integer","minimum":0,"maximum":104857600},"library_scope":{"enum":["own","policy_selected"]},"capture":{"type":"boolean"},"metadata":{"type":"array","items":{"enum":["title","alt","caption","description"]},"uniqueItems":true,"maxItems":4},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"enum":["none","first","explicit_choice"]},"fallback_attachment_id":{"type":"integer","minimum":1,"maximum":9007199254740991}}},"image":{"type":"object","additionalProperties":false,"properties":{"allowed_mime":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"max_bytes":{"type":"integer","minimum":0,"maximum":104857600},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600},"min_width":{"type":"integer","minimum":0,"maximum":104857600},"min_height":{"type":"integer","minimum":0,"maximum":104857600},"max_width":{"type":"integer","minimum":0,"maximum":104857600},"max_height":{"type":"integer","minimum":0,"maximum":104857600},"library_scope":{"enum":["own","policy_selected"]},"capture":{"type":"boolean"},"metadata":{"type":"array","items":{"enum":["title","alt","caption","description"]},"uniqueItems":true,"maxItems":4},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"enum":["none","first","explicit_choice"]},"fallback_attachment_id":{"type":"integer","minimum":1,"maximum":9007199254740991}}},"audio":{"type":"object","additionalProperties":false,"properties":{"allowed_mime":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"max_bytes":{"type":"integer","minimum":0,"maximum":104857600},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600},"min_width":{"type":"integer","minimum":0,"maximum":104857600},"min_height":{"type":"integer","minimum":0,"maximum":104857600},"max_width":{"type":"integer","minimum":0,"maximum":104857600},"max_height":{"type":"integer","minimum":0,"maximum":104857600},"library_scope":{"enum":["own","policy_selected"]},"capture":{"type":"boolean"},"metadata":{"type":"array","items":{"enum":["title","alt","caption","description"]},"uniqueItems":true,"maxItems":4},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"enum":["none","first","explicit_choice"]},"fallback_attachment_id":{"type":"integer","minimum":1,"maximum":9007199254740991}}},"video":{"type":"object","additionalProperties":false,"properties":{"allowed_mime":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"max_bytes":{"type":"integer","minimum":0,"maximum":104857600},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600},"min_width":{"type":"integer","minimum":0,"maximum":104857600},"min_height":{"type":"integer","minimum":0,"maximum":104857600},"max_width":{"type":"integer","minimum":0,"maximum":104857600},"max_height":{"type":"integer","minimum":0,"maximum":104857600},"library_scope":{"enum":["own","policy_selected"]},"capture":{"type":"boolean"},"metadata":{"type":"array","items":{"enum":["title","alt","caption","description"]},"uniqueItems":true,"maxItems":4},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"enum":["none","first","explicit_choice"]},"fallback_attachment_id":{"type":"integer","minimum":1,"maximum":9007199254740991}}},"avatar":{"type":"object","additionalProperties":false,"properties":{"allowed_mime":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"max_bytes":{"type":"integer","minimum":0,"maximum":104857600},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600},"min_width":{"type":"integer","minimum":0,"maximum":104857600},"min_height":{"type":"integer","minimum":0,"maximum":104857600},"max_width":{"type":"integer","minimum":0,"maximum":104857600},"max_height":{"type":"integer","minimum":0,"maximum":104857600},"library_scope":{"enum":["own","policy_selected"]},"capture":{"type":"boolean"},"metadata":{"type":"array","items":{"enum":["title","alt","caption","description"]},"uniqueItems":true,"maxItems":4},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"enum":["none","first","explicit_choice"]},"fallback_attachment_id":{"type":"integer","minimum":1,"maximum":9007199254740991}}},"profile_photo":{"type":"object","additionalProperties":false,"properties":{"allowed_mime":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"max_bytes":{"type":"integer","minimum":0,"maximum":104857600},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600},"min_width":{"type":"integer","minimum":0,"maximum":104857600},"min_height":{"type":"integer","minimum":0,"maximum":104857600},"max_width":{"type":"integer","minimum":0,"maximum":104857600},"max_height":{"type":"integer","minimum":0,"maximum":104857600},"library_scope":{"enum":["own","policy_selected"]},"capture":{"type":"boolean"},"metadata":{"type":"array","items":{"enum":["title","alt","caption","description"]},"uniqueItems":true,"maxItems":4},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"enum":["none","first","explicit_choice"]},"fallback_attachment_id":{"type":"integer","minimum":1,"maximum":9007199254740991}}},"cover_photo":{"type":"object","additionalProperties":false,"properties":{"allowed_mime":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"max_bytes":{"type":"integer","minimum":0,"maximum":104857600},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600},"min_width":{"type":"integer","minimum":0,"maximum":104857600},"min_height":{"type":"integer","minimum":0,"maximum":104857600},"max_width":{"type":"integer","minimum":0,"maximum":104857600},"max_height":{"type":"integer","minimum":0,"maximum":104857600},"library_scope":{"enum":["own","policy_selected"]},"capture":{"type":"boolean"},"metadata":{"type":"array","items":{"enum":["title","alt","caption","description"]},"uniqueItems":true,"maxItems":4},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"enum":["none","first","explicit_choice"]},"fallback_attachment_id":{"type":"integer","minimum":1,"maximum":9007199254740991}}},"signature":{"type":"object","additionalProperties":false,"properties":{"width":{"type":"integer","minimum":0,"maximum":104857600},"height":{"type":"integer","minimum":0,"maximum":104857600},"pen_color":{"type":"string","pattern":"^#[0-9A-Fa-f]{6}$"},"background":{"type":"string","pattern":"^(?:transparent|#[0-9A-Fa-f]{6})$"}}},"qr":{"type":"object","additionalProperties":false,"properties":{"payload_type":{"enum":["text","url","contact","sms","calendar","wifi"]},"size":{"type":"integer","minimum":0,"maximum":104857600},"error_correction":{"enum":["L","M","Q","H"]},"show_payload":{"type":"boolean"}}},"map":{"type":"object","additionalProperties":false,"properties":{"manual_allowed":{"type":"boolean"},"default_zoom":{"type":"integer","minimum":0,"maximum":104857600},"display_map":{"type":"boolean"},"required_location":{"type":"boolean"}}},"embed":{"type":"object","additionalProperties":false,"properties":{"allowed_hosts":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":250,"uniqueItems":true},"mode":{"enum":["link","registered_embed"]},"max_width":{"type":"integer","minimum":0,"maximum":104857600}}},"pricing_choice":{"type":"object","additionalProperties":false,"properties":{"selection":{"enum":["one","many"]},"price_options":{"type":"array","maxItems":2000,"items":{"type":"object","additionalProperties":false,"required":["id","label","price_ref"],"properties":{"id":{"type":"string","maxLength":64},"label":{"type":"string","maxLength":255},"price_ref":{"type":"string","maxLength":128}}}},"min_items":{"type":"integer","minimum":0,"maximum":104857600},"max_items":{"type":"integer","minimum":0,"maximum":104857600}}},"pricing_quantity":{"type":"object","additionalProperties":false,"properties":{"min":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"max":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"price_item_ref":{"type":"string","maxLength":128}}},"pricing_total":{"type":"object","additionalProperties":false,"properties":{"label_style":{"type":"string","maxLength":255}}},"math_captcha":{"type":"object","additionalProperties":false,"properties":{}},"captcha":{"type":"object","additionalProperties":false,"properties":{"provider":{"enum":["recaptcha","turnstile"]},"variant":{"enum":["v2","v3","turnstile"]},"action":{"type":"string","maxLength":255},"score_threshold":{"type":"number","minimum":0,"maximum":1}}}}},"fieldID":{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$"},"default":{"oneOf":[{"type":"object","additionalProperties":false,"required":["source"],"properties":{"source":{"const":"none"}}},{"type":"object","additionalProperties":false,"required":["source","value"],"properties":{"source":{"const":"literal"},"value":{"not":{"type":"null"}}}},{"type":"object","additionalProperties":false,"required":["source","tag"],"properties":{"source":{"const":"context"},"tag":{"enum":["user.id","user.display_name","user.email","date.today","time.now","site.title","site.url","post.id","post.title","query"]},"query_key":{"type":"string","pattern":"^[A-Za-z][A-Za-z0-9_-]{0,63}$"}}}]},"condition":{"oneOf":[{"type":"object","additionalProperties":false,"required":["kind","ref","operator"],"properties":{"kind":{"const":"rule"},"ref":{"type":"object","additionalProperties":false,"required":["field_id","scope"],"properties":{"field_id":{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$"},"scope":{"enum":["root","row"]},"part":{"enum":["line1","line2","city","state","postal_code","country"]}}},"operator":{"enum":["eq","ne","in","not_in","contains","not_contains","starts_with","ends_with","gt","gte","lt","lte","before","after","on_or_before","on_or_after","is_empty","is_not_empty","count_eq","count_gte","count_lte"]},"value":{},"case_sensitive":{"type":"boolean"}}},{"type":"object","additionalProperties":false,"required":["kind","rules"],"properties":{"kind":{"enum":["all","any"]},"rules":{"type":"array","items":{"$ref":"#/$defs/condition"},"minItems":1,"maxItems":32}}}]},"visibility":{"type":"object","additionalProperties":false,"required":["contexts","authentication","roles","plan_ids","user_ids"],"properties":{"contexts":{"type":"array","minItems":1,"maxItems":10,"uniqueItems":true,"items":{"enum":["post_create","post_edit","registration","profile_edit","delegated_user_edit","term_create","term_edit","backend_profile","public_profile","content_display"]}},"authentication":{"enum":["any","authenticated","guest"]},"roles":{"type":"array","items":{"type":"string","maxLength":255},"maxItems":100,"uniqueItems":true},"plan_ids":{"type":"array","items":{"type":"integer","minimum":1,"maximum":9007199254740991},"maxItems":2000,"uniqueItems":true},"user_ids":{"type":"array","items":{"type":"integer","minimum":1,"maximum":9007199254740991},"maxItems":2000,"uniqueItems":true}}},"field":{"type":"object","additionalProperties":false,"required":["id","type","label","key","binding","required","read_only","hidden","default","visibility","condition","layout","options","output","placement"],"properties":{"id":{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$"},"type":{"enum":["text","textarea","rich_text","teeny","email","secondary_email","url","phone","password","number","range","rating","date","date_of_birth","time","address","country","select","radio","multiselect","checkbox_group","checkbox","color","hidden","terms","repeat","table","media","file","image","audio","video","avatar","profile_photo","cover_photo","signature","qr","map","embed","pricing_choice","pricing_quantity","pricing_total","math_captcha","captcha"]},"label":{"type":"string","maxLength":255},"key":{"type":"string","pattern":"^[A-Za-z_][A-Za-z0-9_-]{0,63}$"},"help":{"type":"string","maxLength":8192},"binding":{"type":"object","additionalProperties":false,"required":["kind","key"],"properties":{"kind":{"enum":["post_core","user_core","term_core","post_meta","user_meta","term_meta","taxonomy","adapter","none"]},"key":{"type":"string","maxLength":128},"adapter":{"type":"string","maxLength":64}}},"required":{"type":"boolean"},"read_only":{"type":"boolean"},"hidden":{"type":"boolean"},"default":{"$ref":"#/$defs/default"},"visibility":{"$ref":"#/$defs/visibility"},"condition":{"anyOf":[{"$ref":"#/$defs/condition"},{"type":"null"}]},"layout":{"type":"object","additionalProperties":false,"required":["width","class_tokens","element_id","icon"],"properties":{"width":{"enum":[100,50,33,25]},"class_tokens":{"type":"array","maxItems":8,"uniqueItems":true,"items":{"type":"string","pattern":"^[A-Za-z][A-Za-z0-9_-]{0,63}$"}},"element_id":{"anyOf":[{"type":"string","pattern":"^[A-Za-z][A-Za-z0-9_-]{0,63}$"},{"type":"null"}]},"icon":{"type":"object","additionalProperties":false,"required":["enabled","name","position"],"properties":{"enabled":{"type":"boolean"},"name":{"type":"string","maxLength":64},"position":{"enum":["before","after"]}}}}},"options":{"$ref":"#/$defs/typeOptions"},"output":{"type":"object","additionalProperties":false,"required":["public","email_link","locations","show_label"],"properties":{"public":{"type":"boolean"},"email_link":{"type":"boolean"},"locations":{"type":"array","maxItems":5,"uniqueItems":true,"items":{"enum":["content_before","content_after","profile","directory","receipt"]}},"show_label":{"type":"boolean"},"before_html":{"type":"string","maxLength":1024},"after_html":{"type":"string","maxLength":1024}}},"placement":{"type":"object","additionalProperties":false,"required":["post","profile_menu_id"],"properties":{"post":{"enum":["above_content","below_content","sidebar"]},"profile_menu_id":{"anyOf":[{"type":"integer","minimum":1,"maximum":9007199254740991},{"type":"null"}]}}}}},"node":{"oneOf":[{"type":"object","additionalProperties":false,"required":["kind","field_id"],"properties":{"kind":{"const":"field"},"field_id":{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$"}}},{"type":"object","additionalProperties":false,"required":["kind","id","label","condition","children"],"properties":{"kind":{"const":"section"},"id":{"type":"string","pattern":"^[a-z][a-z0-9_]{0,63}$"},"label":{"type":"string","maxLength":255},"description":{"type":"string","maxLength":8192},"condition":{"anyOf":[{"$ref":"#/$defs/condition"},{"type":"null"}]},"children":{"type":"array","items":{"$ref":"#/$defs/node"},"maxItems":500}}},{"type":"object","additionalProperties":false,"required":["kind","id","columns"],"properties":{"kind":{"const":"columns"},"id":{"type":"string","pattern":"^[a-z][a-z0-9_]{0,63}$"},"columns":{"type":"array","minItems":1,"maxItems":4,"items":{"type":"object","additionalProperties":false,"required":["width","children"],"properties":{"width":{"enum":[100,50,33,25]},"children":{"type":"array","items":{"$ref":"#/$defs/node"},"maxItems":500}}}}}},{"type":"object","additionalProperties":false,"required":["kind","id","text"],"properties":{"kind":{"const":"label"},"id":{"type":"string","pattern":"^[a-z][a-z0-9_]{0,63}$"},"text":{"type":"string","maxLength":8192}}},{"type":"object","additionalProperties":false,"required":["kind","id","html"],"properties":{"kind":{"const":"html"},"id":{"type":"string","pattern":"^[a-z][a-z0-9_]{0,63}$"},"html":{"type":"string","maxLength":16384}}},{"type":"object","additionalProperties":false,"required":["kind","id","registry_key","attributes"],"properties":{"kind":{"enum":["shortcode","hook"]},"id":{"type":"string","pattern":"^[a-z][a-z0-9_]{0,63}$"},"registry_key":{"type":"string","pattern":"^pcov_[a-z][a-z0-9_]{0,58}$"},"attributes":{"type":"object","maxProperties":16,"additionalProperties":{"anyOf":[{"type":"string","maxLength":1024},{"type":"boolean"},{"type":"integer"}]}}}}]},"form":{"type":"object","additionalProperties":false,"required":["fields","steps","ui"],"properties":{"fields":{"type":"array","maxItems":500,"items":{"$ref":"#/$defs/field"}},"steps":{"type":"array","minItems":1,"maxItems":32,"items":{"type":"object","additionalProperties":false,"required":["id","label","condition","children"],"properties":{"id":{"type":"string","pattern":"^[a-z][a-z0-9_]{0,63}$"},"label":{"type":"string","maxLength":255},"condition":{"anyOf":[{"$ref":"#/$defs/condition"},{"type":"null"}]},"next_label":{"type":"string","maxLength":80},"previous_label":{"type":"string","maxLength":80},"children":{"type":"array","maxItems":500,"items":{"$ref":"#/$defs/node"}}}}},"ui":{"type":"object","additionalProperties":false,"required":["multi_step","progress","previous_label","next_label","submit_label","theme_style"],"properties":{"multi_step":{"type":"boolean"},"progress":{"type":"object","additionalProperties":false,"required":["kind","show_titles","active_color","complete_color"],"properties":{"kind":{"enum":["none","bar","steps","tabs"]},"show_titles":{"type":"boolean"},"active_color":{"type":"string","pattern":"^#[0-9A-Fa-f]{6}$"},"complete_color":{"type":"string","pattern":"^#[0-9A-Fa-f]{6}$"}}},"previous_label":{"type":"string","maxLength":80},"next_label":{"type":"string","maxLength":80},"submit_label":{"type":"string","maxLength":80},"theme_style":{"enum":["plugin","theme"]},"create_submit_label":{"type":"string","maxLength":80},"update_submit_label":{"type":"string","maxLength":80},"success_message":{"type":"string","maxLength":4096},"success_action":{"enum":["retain","reset","hide","redirect"]},"success_redirect_page_id":{"type":"integer","minimum":0,"maximum":9007199254740991}}}}},"workflow":{"type":"object","properties":{"create_status":{"enum":["draft","pending","publish","private","future"]},"update_status":{"enum":["preserve","draft","pending","publish","private","future"]},"allowed_statuses":{"type":"array","maxItems":6,"items":{"enum":["draft","pending","publish","private","future"]}},"comments":{"enum":["inherit","open","closed","user"]},"review_required":{"type":"boolean"},"trusted_after_approved":{"type":"integer","minimum":0,"maximum":1000000},"restore_quota_on_permanent_delete":{"type":"boolean"},"gates":{"type":"object","properties":{"payment":{"type":"boolean"},"account_approval":{"type":"boolean"},"email_verification":{"type":"boolean"}}},"locks":{"type":"object","properties":{"enabled":{"type":"boolean"},"after_hours":{"type":"integer","minimum":0,"maximum":87600}}},"schedule":{"type":"object","properties":{"mode":{"enum":["ordinary","fixed","user"]},"at":{"type":"string","maxLength":255},"allow_backdate":{"type":"boolean"}}},"expiry":{"type":"object","properties":{"enabled":{"type":"boolean"},"mode":{"enum":["duration","fixed","user","plan"]},"seconds":{"type":"integer","minimum":0,"maximum":315360000},"at":{"type":"string","maxLength":255},"status":{"enum":["draft","pending","private","trash"]},"keep_published":{"type":"boolean"},"notify_author":{"type":"boolean"}}},"validation_operation":{"enum":["pcov_content_create","pcov_content_edit","pcov_account_register","pcov_profile_edit","pcov_user_edit","pcov_term_create","pcov_term_edit","pcov_guest_submit"]}}},"value_text":{"type":"string","maxLength":65535},"value_textarea":{"type":"string","maxLength":65535},"value_rich_text":{"type":"string","maxLength":1048576},"value_teeny":{"type":"string","maxLength":1048576},"value_email":{"type":"string","maxLength":254},"value_secondary_email":{"type":"string","maxLength":254},"value_url":{"type":"string","maxLength":2048},"value_phone":{"type":"string","maxLength":64},"value_password":{"type":"string","maxLength":1024},"value_number":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"value_range":{"anyOf":[{"type":"integer"},{"type":"string","pattern":"^-?(?:0|[1-9][0-9]{0,17})(?:\\.[0-9]{1,6})?$"}]},"value_rating":{"type":"integer","minimum":0,"maximum":10},"value_date":{"type":"string","pattern":"^(?:[0-9]{4}-[0-9]{2}-[0-9]{2})?$"},"value_date_of_birth":{"type":"string","pattern":"^(?:[0-9]{4}-[0-9]{2}-[0-9]{2})?$"},"value_time":{"type":"string","pattern":"^(?:[0-9]{2}:[0-9]{2}(?::[0-9]{2})?)?$"},"value_address":{"type":"object","additionalProperties":false,"properties":{"line1":{"type":"string","maxLength":255},"line2":{"type":"string","maxLength":255},"city":{"type":"string","maxLength":255},"state":{"type":"string","maxLength":255},"postal_code":{"type":"string","maxLength":255},"country":{"type":"string","pattern":"^(?:[A-Z]{2})?$"}}},"value_country":{"type":"string","pattern":"^(?:[A-Z]{2})?$"},"value_select":{"anyOf":[{"type":"string","maxLength":255},{"type":"integer","minimum":1,"maximum":9007199254740991}]},"value_radio":{"anyOf":[{"type":"string","maxLength":255},{"type":"integer","minimum":1,"maximum":9007199254740991}]},"value_multiselect":{"type":"array","maxItems":2000,"uniqueItems":true,"items":{"anyOf":[{"type":"string","maxLength":255},{"type":"integer","minimum":1,"maximum":9007199254740991}]}},"value_checkbox_group":{"type":"array","maxItems":2000,"uniqueItems":true,"items":{"anyOf":[{"type":"string","maxLength":255},{"type":"integer","minimum":1,"maximum":9007199254740991}]}},"value_checkbox":{"type":"boolean"},"value_color":{"type":"string","pattern":"^(?:#[0-9A-Fa-f]{6})?$"},"value_hidden":{"not":{}},"value_terms":{"type":"boolean"},"value_repeat":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"required":["row_id","values"],"properties":{"row_id":{"anyOf":[{"type":"string","pattern":"^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$"},{"type":"null"}]},"values":{"type":"object","maxProperties":32,"propertyNames":{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$"},"additionalProperties":{"not":{"type":"null"}}},"clear_fields":{"type":"array","maxItems":32,"uniqueItems":true,"items":{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$"}}}}},"value_table":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"required":["row_id","values"],"properties":{"row_id":{"anyOf":[{"type":"string","pattern":"^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$"},{"type":"null"}]},"values":{"type":"object","maxProperties":32,"propertyNames":{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$"},"additionalProperties":{"not":{"type":"null"}}},"clear_fields":{"type":"array","maxItems":32,"uniqueItems":true,"items":{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$"}}}}},"value_media":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"required":["asset_ref"],"properties":{"asset_ref":{"$ref":"#/$defs/assetRef"},"metadata":{"type":"object","additionalProperties":false,"properties":{"title":{"type":"string","maxLength":255},"alt":{"type":"string","maxLength":2048},"caption":{"type":"string","maxLength":65535},"description":{"type":"string","maxLength":65535}}},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"type":"boolean"}}}},"value_file":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"required":["asset_ref"],"properties":{"asset_ref":{"$ref":"#/$defs/assetRef"},"metadata":{"type":"object","additionalProperties":false,"properties":{"title":{"type":"string","maxLength":255},"alt":{"type":"string","maxLength":2048},"caption":{"type":"string","maxLength":65535},"description":{"type":"string","maxLength":65535}}},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"type":"boolean"}}}},"value_image":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"required":["asset_ref"],"properties":{"asset_ref":{"$ref":"#/$defs/assetRef"},"metadata":{"type":"object","additionalProperties":false,"properties":{"title":{"type":"string","maxLength":255},"alt":{"type":"string","maxLength":2048},"caption":{"type":"string","maxLength":65535},"description":{"type":"string","maxLength":65535}}},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"type":"boolean"}}}},"value_audio":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"required":["asset_ref"],"properties":{"asset_ref":{"$ref":"#/$defs/assetRef"},"metadata":{"type":"object","additionalProperties":false,"properties":{"title":{"type":"string","maxLength":255},"alt":{"type":"string","maxLength":2048},"caption":{"type":"string","maxLength":65535},"description":{"type":"string","maxLength":65535}}},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"type":"boolean"}}}},"value_video":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"required":["asset_ref"],"properties":{"asset_ref":{"$ref":"#/$defs/assetRef"},"metadata":{"type":"object","additionalProperties":false,"properties":{"title":{"type":"string","maxLength":255},"alt":{"type":"string","maxLength":2048},"caption":{"type":"string","maxLength":65535},"description":{"type":"string","maxLength":65535}}},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"type":"boolean"}}}},"value_avatar":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"required":["asset_ref"],"properties":{"asset_ref":{"$ref":"#/$defs/assetRef"},"metadata":{"type":"object","additionalProperties":false,"properties":{"title":{"type":"string","maxLength":255},"alt":{"type":"string","maxLength":2048},"caption":{"type":"string","maxLength":65535},"description":{"type":"string","maxLength":65535}}},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"type":"boolean"}}}},"value_profile_photo":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"required":["asset_ref"],"properties":{"asset_ref":{"$ref":"#/$defs/assetRef"},"metadata":{"type":"object","additionalProperties":false,"properties":{"title":{"type":"string","maxLength":255},"alt":{"type":"string","maxLength":2048},"caption":{"type":"string","maxLength":65535},"description":{"type":"string","maxLength":65535}}},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"type":"boolean"}}}},"value_cover_photo":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"required":["asset_ref"],"properties":{"asset_ref":{"$ref":"#/$defs/assetRef"},"metadata":{"type":"object","additionalProperties":false,"properties":{"title":{"type":"string","maxLength":255},"alt":{"type":"string","maxLength":2048},"caption":{"type":"string","maxLength":65535},"description":{"type":"string","maxLength":65535}}},"presentation":{"type":"object","additionalProperties":false,"properties":{"alignment":{"enum":["none","left","center","right"]},"link":{"enum":["none","media","attachment","custom_url"]},"custom_url":{"type":"string","maxLength":2048},"size":{"enum":["full","large","medium","thumbnail"]}}},"featured":{"type":"boolean"}}}},"value_signature":{"type":"object","additionalProperties":false,"required":["asset_ref"],"properties":{"asset_ref":{"$ref":"#/$defs/assetRef"}}},"value_qr":{"oneOf":[{"type":"object","additionalProperties":false,"required":["type","text"],"properties":{"type":{"const":"text"},"text":{"type":"string","maxLength":1024}}},{"type":"object","additionalProperties":false,"required":["type","url"],"properties":{"type":{"const":"url"},"url":{"type":"string","maxLength":2048}}},{"type":"object","additionalProperties":false,"required":["type","name"],"properties":{"type":{"const":"contact"},"name":{"type":"string","maxLength":255},"phone":{"type":"string","maxLength":64},"email":{"type":"string","maxLength":254},"organization":{"type":"string","maxLength":255},"url":{"type":"string","maxLength":2048}}},{"type":"object","additionalProperties":false,"required":["type","phone","body"],"properties":{"type":{"const":"sms"},"phone":{"type":"string","maxLength":64},"body":{"type":"string","maxLength":1024}}},{"type":"object","additionalProperties":false,"required":["type","summary","start","end","timezone"],"properties":{"type":{"const":"calendar"},"summary":{"type":"string","maxLength":255},"start":{"type":"string","maxLength":40},"end":{"type":"string","maxLength":40},"timezone":{"type":"string","maxLength":64}}},{"type":"object","additionalProperties":false,"required":["type","ssid","authentication","password","hidden"],"properties":{"type":{"const":"wifi"},"ssid":{"type":"string","maxLength":32},"authentication":{"enum":["WPA","WEP","nopass"]},"password":{"type":"string","maxLength":128},"hidden":{"type":"boolean"}}}]},"value_map":{"type":"object","additionalProperties":false,"required":["address","place_id","manual"],"properties":{"address":{"type":"string","maxLength":1024},"place_id":{"anyOf":[{"type":"string","maxLength":255},{"type":"null"}]},"manual":{"type":"boolean"}}},"value_embed":{"type":"object","additionalProperties":false,"required":["url","mode"],"properties":{"url":{"type":"string","maxLength":2048},"mode":{"enum":["link","registered_embed"]}}},"value_pricing_choice":{"anyOf":[{"type":"string","maxLength":64},{"type":"array","maxItems":2000,"uniqueItems":true,"items":{"type":"string","maxLength":64}}]},"value_pricing_quantity":{"type":"integer","minimum":0,"maximum":1000000},"value_pricing_total":{"not":{}},"value_math_captcha":{"type":"object","additionalProperties":false,"required":["challenge_id","answer"],"properties":{"challenge_id":{"type":"string","minLength":1,"maxLength":128},"answer":{"type":"string","pattern":"^-?[0-9]{1,11}$"}}},"value_captcha":{"type":"object","additionalProperties":false,"required":["token"],"properties":{"token":{"type":"string","minLength":1,"maxLength":8192}}},"assetRef":{"type":"object","additionalProperties":false,"required":["kind","id","revision"],"properties":{"kind":{"enum":["private_asset","attachment"]},"id":{"type":"integer","minimum":1,"maximum":9007199254740991},"revision":{"anyOf":[{"type":"integer","minimum":1,"maximum":9007199254740991},{"type":"null"}]}}},"icon_names":["dashicons-before","dashicons-admin-appearance","dashicons-admin-collapse","dashicons-admin-comments","dashicons-admin-customizer","dashicons-admin-generic","dashicons-admin-home","dashicons-admin-links","dashicons-admin-media","dashicons-admin-multisite","dashicons-admin-network","dashicons-admin-page","dashicons-admin-plugins","dashicons-admin-post","dashicons-admin-settings","dashicons-admin-site-alt","dashicons-admin-site-alt2","dashicons-admin-site-alt3","dashicons-admin-site","dashicons-admin-tools","dashicons-admin-users","dashicons-airplane","dashicons-album","dashicons-align-center","dashicons-align-full-width","dashicons-align-left","dashicons-align-none","dashicons-align-pull-left","dashicons-align-pull-right","dashicons-align-right","dashicons-align-wide","dashicons-amazon","dashicons-analytics","dashicons-archive","dashicons-arrow-down-alt","dashicons-arrow-down-alt2","dashicons-arrow-down","dashicons-arrow-left-alt","dashicons-arrow-left-alt2","dashicons-arrow-left","dashicons-arrow-right-alt","dashicons-arrow-right-alt2","dashicons-arrow-right","dashicons-arrow-up-alt","dashicons-arrow-up-alt2","dashicons-arrow-up-duplicate","dashicons-arrow-up","dashicons-art","dashicons-awards","dashicons-backup","dashicons-bank","dashicons-beer","dashicons-bell","dashicons-block-default","dashicons-book-alt","dashicons-book","dashicons-buddicons-activity","dashicons-buddicons-bbpress-logo","dashicons-buddicons-buddypress-logo","dashicons-buddicons-community","dashicons-buddicons-forums","dashicons-buddicons-friends","dashicons-buddicons-groups","dashicons-buddicons-pm","dashicons-buddicons-replies","dashicons-buddicons-topics","dashicons-buddicons-tracking","dashicons-building","dashicons-businessman","dashicons-businessperson","dashicons-businesswoman","dashicons-button","dashicons-calculator","dashicons-calendar-alt","dashicons-calendar","dashicons-camera-alt","dashicons-camera","dashicons-car","dashicons-carrot","dashicons-cart","dashicons-category","dashicons-chart-area","dashicons-chart-bar","dashicons-chart-line","dashicons-chart-pie","dashicons-clipboard","dashicons-clock","dashicons-cloud-saved","dashicons-cloud-upload","dashicons-cloud","dashicons-code-standards","dashicons-coffee","dashicons-color-picker","dashicons-columns","dashicons-controls-back","dashicons-controls-forward","dashicons-controls-pause","dashicons-controls-play","dashicons-controls-repeat","dashicons-controls-skipback","dashicons-controls-skipforward","dashicons-controls-volumeoff","dashicons-controls-volumeon","dashicons-cover-image","dashicons-dashboard","dashicons-database-add","dashicons-database-export","dashicons-database-import","dashicons-database-remove","dashicons-database-view","dashicons-database","dashicons-desktop","dashicons-dismiss","dashicons-download","dashicons-drumstick","dashicons-edit-large","dashicons-edit-page","dashicons-edit","dashicons-editor-aligncenter","dashicons-editor-alignleft","dashicons-editor-alignright","dashicons-editor-bold","dashicons-editor-break","dashicons-editor-code-duplicate","dashicons-editor-code","dashicons-editor-contract","dashicons-editor-customchar","dashicons-editor-expand","dashicons-editor-help","dashicons-editor-indent","dashicons-editor-insertmore","dashicons-editor-italic","dashicons-editor-justify","dashicons-editor-kitchensink","dashicons-editor-ltr","dashicons-editor-ol-rtl","dashicons-editor-ol","dashicons-editor-outdent","dashicons-editor-paragraph","dashicons-editor-paste-text","dashicons-editor-paste-word","dashicons-editor-quote","dashicons-editor-removeformatting","dashicons-editor-rtl","dashicons-editor-spellcheck","dashicons-editor-strikethrough","dashicons-editor-table","dashicons-editor-textcolor","dashicons-editor-ul","dashicons-editor-underline","dashicons-editor-unlink","dashicons-editor-video","dashicons-ellipsis","dashicons-email-alt","dashicons-email-alt2","dashicons-email","dashicons-embed-audio","dashicons-embed-generic","dashicons-embed-photo","dashicons-embed-post","dashicons-embed-video","dashicons-excerpt-view","dashicons-exit","dashicons-external","dashicons-facebook-alt","dashicons-facebook","dashicons-feedback","dashicons-filter","dashicons-flag","dashicons-food","dashicons-format-aside","dashicons-format-audio","dashicons-format-chat","dashicons-format-gallery","dashicons-format-image","dashicons-format-quote","dashicons-format-status","dashicons-format-video","dashicons-forms","dashicons-fullscreen-alt","dashicons-fullscreen-exit-alt","dashicons-games","dashicons-google","dashicons-googleplus","dashicons-grid-view","dashicons-groups","dashicons-hammer","dashicons-heading","dashicons-heart","dashicons-hidden","dashicons-hourglass","dashicons-html","dashicons-id-alt","dashicons-id","dashicons-image-crop","dashicons-image-filter","dashicons-image-flip-horizontal","dashicons-image-flip-vertical","dashicons-image-rotate-left","dashicons-image-rotate-right","dashicons-image-rotate","dashicons-images-alt","dashicons-images-alt2","dashicons-index-card","dashicons-info-outline","dashicons-info","dashicons-insert-after","dashicons-insert-before","dashicons-insert","dashicons-instagram","dashicons-laptop","dashicons-layout","dashicons-leftright","dashicons-lightbulb","dashicons-linkedin","dashicons-list-view","dashicons-location-alt","dashicons-location","dashicons-lock-duplicate","dashicons-lock","dashicons-marker","dashicons-media-archive","dashicons-media-audio","dashicons-media-code","dashicons-media-default","dashicons-media-document","dashicons-media-interactive","dashicons-media-spreadsheet","dashicons-media-text","dashicons-media-video","dashicons-megaphone","dashicons-menu-alt","dashicons-menu-alt2","dashicons-menu-alt3","dashicons-menu","dashicons-microphone","dashicons-migrate","dashicons-minus","dashicons-money-alt","dashicons-money","dashicons-move","dashicons-nametag","dashicons-networking","dashicons-no-alt","dashicons-no","dashicons-open-folder","dashicons-palmtree","dashicons-paperclip","dashicons-pdf","dashicons-performance","dashicons-pets","dashicons-phone","dashicons-pinterest","dashicons-playlist-audio","dashicons-playlist-video","dashicons-plugins-checked","dashicons-plus-alt","dashicons-plus-alt2","dashicons-plus","dashicons-podio","dashicons-portfolio","dashicons-post-status","dashicons-pressthis","dashicons-printer","dashicons-privacy","dashicons-products","dashicons-randomize","dashicons-reddit","dashicons-redo","dashicons-remove","dashicons-rest-api","dashicons-rss","dashicons-saved","dashicons-schedule","dashicons-screenoptions","dashicons-search","dashicons-share-alt","dashicons-share-alt2","dashicons-share","dashicons-shield-alt","dashicons-shield","dashicons-shortcode","dashicons-slides","dashicons-smartphone","dashicons-smiley","dashicons-sort","dashicons-sos","dashicons-spotify","dashicons-star-empty","dashicons-star-filled","dashicons-star-half","dashicons-sticky","dashicons-store","dashicons-superhero-alt","dashicons-superhero","dashicons-table-col-after","dashicons-table-col-before","dashicons-table-col-delete","dashicons-table-row-after","dashicons-table-row-before","dashicons-table-row-delete","dashicons-tablet","dashicons-tag","dashicons-tagcloud","dashicons-testimonial","dashicons-text-page","dashicons-text","dashicons-thumbs-down","dashicons-thumbs-up","dashicons-tickets-alt","dashicons-tickets","dashicons-tide","dashicons-translation","dashicons-trash","dashicons-twitch","dashicons-twitter-alt","dashicons-twitter","dashicons-undo","dashicons-universal-access-alt","dashicons-universal-access","dashicons-unlock","dashicons-update-alt","dashicons-update","dashicons-upload","dashicons-vault","dashicons-video-alt","dashicons-video-alt2","dashicons-video-alt3","dashicons-visibility","dashicons-warning","dashicons-welcome-add-page","dashicons-welcome-comments","dashicons-welcome-learn-more","dashicons-welcome-view-site","dashicons-welcome-widgets-menus","dashicons-welcome-write-blog","dashicons-whatsapp","dashicons-wordpress-alt","dashicons-wordpress","dashicons-xing","dashicons-yes-alt","dashicons-yes","dashicons-youtube","dashicons-editor-distractionfree","dashicons-exerpt-view","dashicons-format-links","dashicons-format-standard","dashicons-post-trash","dashicons-share1","dashicons-welcome-edit-page"]}
		PCOV_BUILDER_METADATA
			,
			true,
			64,
			JSON_THROW_ON_ERROR
		);
		$metadata['workflow']['properties'] = array_replace( $metadata['workflow']['properties'], Pcov_FormConfiguration::pcov_metadata() );
		$metadata['workflow']['properties']['expiry']['properties']['field_id']                = array(
			'type'      => 'string',
			'pattern'   => '^f_[a-z][a-z0-9_]{0,58}$',
			'maxLength' => 61,
		);
		$metadata['workflow']['properties']['guest']['title']                                  = __( 'Guest submission options', 'portalcove' );
		$metadata['workflow']['properties']['registration']['title']                           = __( 'Registration options', 'portalcove' );
		$metadata['workflow']['properties']['registration']['properties']['combined']['title'] = __( 'Combine account and content admission', 'portalcove' );
		$metadata['workflow']['properties']['limits']['items']['properties']['scope']['title'] = __( 'Allowance scope', 'portalcove' );
		$metadata['labels'] = array(
			'access'                            => __( 'Form access restrictions', 'portalcove' ),
			'transitions'                       => __( 'Permitted status changes', 'portalcove' ),
			'states'                            => __( 'Permitted current states', 'portalcove' ),
			'post_types'                        => __( 'Permitted content types', 'portalcove' ),
			'taxonomies'                        => __( 'Permitted taxonomies', 'portalcove' ),
			'allowed_fields'                    => __( 'Permitted field IDs', 'portalcove' ),
			'target_user_ids'                   => __( 'Permitted target user IDs', 'portalcove' ),
			'guest_enabled'                     => __( 'Allow guest submissions', 'portalcove' ),
			'owner_user_id'                     => __( 'Guest content owner user ID', 'portalcove' ),
			'identity'                          => __( 'Guest identity collection', 'portalcove' ),
			'name_field_id'                     => __( 'Guest name field', 'portalcove' ),
			'email_field_id'                    => __( 'Guest email field', 'portalcove' ),
			'url_field_id'                      => __( 'Guest website field', 'portalcove' ),
			'verification_required'             => __( 'Verify guest email', 'portalcove' ),
			'create_account'                    => __( 'Create an account after verification', 'portalcove' ),
			'registration_form_id'              => __( 'Registration form ID', 'portalcove' ),
			'registration_enabled'              => __( 'Allow registration', 'portalcove' ),
			'role'                              => __( 'New account role', 'portalcove' ),
			'allowed_roles'                     => __( 'Allowed new account roles', 'portalcove' ),
			'review_mode'                       => __( 'Account review', 'portalcove' ),
			'pre_account'                       => __( 'Review before creating an account', 'portalcove' ),
			'account'                           => __( 'Review the created account', 'portalcove' ),
			'auto_login'                        => __( 'Sign in when all admission gates pass', 'portalcove' ),
			'redirect_url'                      => __( 'Local destination after registration', 'portalcove' ),
			'disallowed_usernames'              => __( 'Disallowed usernames', 'portalcove' ),
			'billing'                           => __( 'Publishing payment', 'portalcove' ),
			'amount_minor'                      => __( 'Price in minor currency units', 'portalcove' ),
			'currency'                          => __( 'Currency code', 'portalcove' ),
			'overage'                           => __( 'Additional submission price', 'portalcove' ),
			'availability'                      => __( 'Submission window', 'portalcove' ),
			'starts_at'                         => __( 'Opens at (site time)', 'portalcove' ),
			'ends_at'                           => __( 'Closes at (site time)', 'portalcove' ),
			'limits'                            => __( 'Posting allowance rules', 'portalcove' ),
			'limit'                             => __( 'Allowance (null means unlimited)', 'portalcove' ),
			'window'                            => __( 'Allowance window', 'portalcove' ),
			'editorial'                         => __( 'Editorial checks', 'portalcove' ),
			'unique_title'                      => __( 'Require unique title', 'portalcove' ),
			'unique_content'                    => __( 'Require unique content', 'portalcove' ),
			'forbidden_phrases'                 => __( 'Disallowed phrases', 'portalcove' ),
			'create_submit_label'               => __( 'Create button label', 'portalcove' ),
			'update_submit_label'               => __( 'Update button label', 'portalcove' ),
			'success_message'                   => __( 'Success message', 'portalcove' ),
			'success_action'                    => __( 'After successful submission', 'portalcove' ),
			'success_redirect_page_id'          => __( 'Success redirect page ID', 'portalcove' ),
			'retain'                            => __( 'Keep form', 'portalcove' ),
			'reset'                             => __( 'Reset form', 'portalcove' ),
			'hide'                              => __( 'Hide form', 'portalcove' ),
			'redirect'                          => __( 'Redirect to local page', 'portalcove' ),
			'text'                              => __( 'Text', 'portalcove' ),
			'textarea'                          => __( 'Textarea', 'portalcove' ),
			'rich_text'                         => __( 'Rich Text', 'portalcove' ),
			'teeny'                             => __( 'Teeny', 'portalcove' ),
			'email'                             => __( 'Email', 'portalcove' ),
			'secondary_email'                   => __( 'Secondary Email', 'portalcove' ),
			'url'                               => __( 'Url', 'portalcove' ),
			'phone'                             => __( 'Phone', 'portalcove' ),
			'password'                          => __( 'Password', 'portalcove' ),
			'number'                            => __( 'Number', 'portalcove' ),
			'range'                             => __( 'Range', 'portalcove' ),
			'rating'                            => __( 'Rating', 'portalcove' ),
			'date'                              => __( 'Date', 'portalcove' ),
			'date_of_birth'                     => __( 'Date Of Birth', 'portalcove' ),
			'time'                              => __( 'Time', 'portalcove' ),
			'address'                           => __( 'Address', 'portalcove' ),
			'country'                           => __( 'Country', 'portalcove' ),
			'select'                            => __( 'Select', 'portalcove' ),
			'radio'                             => __( 'Radio', 'portalcove' ),
			'multiselect'                       => __( 'Multiselect', 'portalcove' ),
			'checkbox_group'                    => __( 'Checkbox Group', 'portalcove' ),
			'checkbox'                          => __( 'Checkbox', 'portalcove' ),
			'color'                             => __( 'Color', 'portalcove' ),
			'hidden'                            => __( 'Hidden', 'portalcove' ),
			'terms'                             => __( 'Terms', 'portalcove' ),
			'repeat'                            => __( 'Repeat', 'portalcove' ),
			'table'                             => __( 'Table', 'portalcove' ),
			'media'                             => __( 'Media', 'portalcove' ),
			'file'                              => __( 'File', 'portalcove' ),
			'image'                             => __( 'Image', 'portalcove' ),
			'audio'                             => __( 'Audio', 'portalcove' ),
			'video'                             => __( 'Video', 'portalcove' ),
			'avatar'                            => __( 'Avatar', 'portalcove' ),
			'profile_photo'                     => __( 'Profile Photo', 'portalcove' ),
			'cover_photo'                       => __( 'Cover Photo', 'portalcove' ),
			'signature'                         => __( 'Signature', 'portalcove' ),
			'qr'                                => __( 'Qr', 'portalcove' ),
			'map'                               => __( 'Map', 'portalcove' ),
			'embed'                             => __( 'Embed', 'portalcove' ),
			'pricing_choice'                    => __( 'Pricing Choice', 'portalcove' ),
			'pricing_quantity'                  => __( 'Pricing Quantity', 'portalcove' ),
			'pricing_total'                     => __( 'Pricing Total', 'portalcove' ),
			'math_captcha'                      => __( 'Math Captcha', 'portalcove' ),
			'captcha'                           => __( 'Captcha', 'portalcove' ),
			'min_length'                        => __( 'Min Length', 'portalcove' ),
			'max_length'                        => __( 'Max Length', 'portalcove' ),
			'placeholder'                       => __( 'Placeholder', 'portalcove' ),
			'autocomplete'                      => __( 'Autocomplete', 'portalcove' ),
			'pattern_preset'                    => __( 'Pattern Preset', 'portalcove' ),
			'custom_pattern'                    => __( 'Custom Pattern', 'portalcove' ),
			'custom_message'                    => __( 'Custom Message', 'portalcove' ),
			'trim'                              => __( 'Trim', 'portalcove' ),
			'rows'                              => __( 'Rows', 'portalcove' ),
			'none'                              => __( 'None', 'portalcove' ),
			'letters'                           => __( 'Letters', 'portalcove' ),
			'alphanumeric'                      => __( 'Alphanumeric', 'portalcove' ),
			'digits'                            => __( 'Digits', 'portalcove' ),
			'international_phone'               => __( 'International Phone', 'portalcove' ),
			'hex_color'                         => __( 'Hex Color', 'portalcove' ),
			'postal_code'                       => __( 'Postal Code', 'portalcove' ),
			'slug'                              => __( 'Slug', 'portalcove' ),
			'editor_mode'                       => __( 'Editor Mode', 'portalcove' ),
			'media_controls'                    => __( 'Media Controls', 'portalcove' ),
			'plain'                             => __( 'Plain', 'portalcove' ),
			'visual'                            => __( 'Visual', 'portalcove' ),
			'html'                              => __( 'Html', 'portalcove' ),
			'combined'                          => __( 'Combined', 'portalcove' ),
			'allow_empty'                       => __( 'Allow Empty', 'portalcove' ),
			'confirm_field'                     => __( 'Confirm Field', 'portalcove' ),
			'strength_hint'                     => __( 'Strength Hint', 'portalcove' ),
			'min'                               => __( 'Min', 'portalcove' ),
			'max'                               => __( 'Max', 'portalcove' ),
			'step'                              => __( 'Step', 'portalcove' ),
			'scale'                             => __( 'Scale', 'portalcove' ),
			'icon_label'                        => __( 'Icon Label', 'portalcove' ),
			'min_date'                          => __( 'Min Date', 'portalcove' ),
			'max_date'                          => __( 'Max Date', 'portalcove' ),
			'display_format'                    => __( 'Display Format', 'portalcove' ),
			'min_time'                          => __( 'Min Time', 'portalcove' ),
			'max_time'                          => __( 'Max Time', 'portalcove' ),
			'interval_minutes'                  => __( 'Interval Minutes', 'portalcove' ),
			'seconds'                           => __( 'Seconds', 'portalcove' ),
			'parts'                             => __( 'Parts', 'portalcove' ),
			'required_parts'                    => __( 'Required Parts', 'portalcove' ),
			'country_allow'                     => __( 'Country Allow', 'portalcove' ),
			'country_deny'                      => __( 'Country Deny', 'portalcove' ),
			'country_default'                   => __( 'Country Default', 'portalcove' ),
			'allow'                             => __( 'Allow', 'portalcove' ),
			'deny'                              => __( 'Deny', 'portalcove' ),
			'default_country'                   => __( 'Default Country', 'portalcove' ),
			'choices'                           => __( 'Choices', 'portalcove' ),
			'source'                            => __( 'Source', 'portalcove' ),
			'enhanced'                          => __( 'Enhanced', 'portalcove' ),
			'value_display'                     => __( 'Value Display', 'portalcove' ),
			'value'                             => __( 'Value', 'portalcove' ),
			'label'                             => __( 'Label', 'portalcove' ),
			'kind'                              => __( 'Kind', 'portalcove' ),
			'taxonomy'                          => __( 'Taxonomy', 'portalcove' ),
			'allow_ids'                         => __( 'Allow Ids', 'portalcove' ),
			'exclude_ids'                       => __( 'Exclude Ids', 'portalcove' ),
			'allow_new'                         => __( 'Allow New', 'portalcove' ),
			'registry_key'                      => __( 'Registry Key', 'portalcove' ),
			'static'                            => __( 'Static', 'portalcove' ),
			'users'                             => __( 'Users', 'portalcove' ),
			'registered'                        => __( 'Registered', 'portalcove' ),
			'stored_label'                      => __( 'Stored Label', 'portalcove' ),
			'underscores_as_spaces'             => __( 'Underscores As Spaces', 'portalcove' ),
			'min_items'                         => __( 'Min Items', 'portalcove' ),
			'max_items'                         => __( 'Max Items', 'portalcove' ),
			'exact_items'                       => __( 'Exact Items', 'portalcove' ),
			'checked_label'                     => __( 'Checked Label', 'portalcove' ),
			'palette'                           => __( 'Palette', 'portalcove' ),
			'allow_custom'                      => __( 'Allow Custom', 'portalcove' ),
			'value_type'                        => __( 'Value Type', 'portalcove' ),
			'string'                            => __( 'String', 'portalcove' ),
			'boolean'                           => __( 'Boolean', 'portalcove' ),
			'integer'                           => __( 'Integer', 'portalcove' ),
			'decimal'                           => __( 'Decimal', 'portalcove' ),
			'choice_one'                        => __( 'Choice One', 'portalcove' ),
			'choice_many'                       => __( 'Choice Many', 'portalcove' ),
			'link_url'                          => __( 'Link Url', 'portalcove' ),
			'revision'                          => __( 'Revision', 'portalcove' ),
			'children'                          => __( 'Children', 'portalcove' ),
			'min_rows'                          => __( 'Min Rows', 'portalcove' ),
			'max_rows'                          => __( 'Max Rows', 'portalcove' ),
			'add_label'                         => __( 'Add Label', 'portalcove' ),
			'remove_label'                      => __( 'Remove Label', 'portalcove' ),
			'columns'                           => __( 'Columns', 'portalcove' ),
			'allowed_mime'                      => __( 'Allowed Mime', 'portalcove' ),
			'max_bytes'                         => __( 'Max Bytes', 'portalcove' ),
			'min_width'                         => __( 'Min Width', 'portalcove' ),
			'min_height'                        => __( 'Min Height', 'portalcove' ),
			'max_width'                         => __( 'Max Width', 'portalcove' ),
			'max_height'                        => __( 'Max Height', 'portalcove' ),
			'library_scope'                     => __( 'Library Scope', 'portalcove' ),
			'capture'                           => __( 'Capture', 'portalcove' ),
			'metadata'                          => __( 'Metadata', 'portalcove' ),
			'presentation'                      => __( 'Presentation', 'portalcove' ),
			'featured'                          => __( 'Featured', 'portalcove' ),
			'fallback_attachment_id'            => __( 'Fallback Attachment Id', 'portalcove' ),
			'own'                               => __( 'Own', 'portalcove' ),
			'policy_selected'                   => __( 'Policy Selected', 'portalcove' ),
			'title'                             => __( 'Title', 'portalcove' ),
			'alt'                               => __( 'Alt', 'portalcove' ),
			'caption'                           => __( 'Caption', 'portalcove' ),
			'description'                       => __( 'Description', 'portalcove' ),
			'alignment'                         => __( 'Alignment', 'portalcove' ),
			'link'                              => __( 'Link', 'portalcove' ),
			'custom_url'                        => __( 'Custom Url', 'portalcove' ),
			'size'                              => __( 'Size', 'portalcove' ),
			'left'                              => __( 'Left', 'portalcove' ),
			'center'                            => __( 'Center', 'portalcove' ),
			'right'                             => __( 'Right', 'portalcove' ),
			'attachment'                        => __( 'Attachment', 'portalcove' ),
			'full'                              => __( 'Full', 'portalcove' ),
			'large'                             => __( 'Large', 'portalcove' ),
			'medium'                            => __( 'Medium', 'portalcove' ),
			'thumbnail'                         => __( 'Thumbnail', 'portalcove' ),
			'first'                             => __( 'First', 'portalcove' ),
			'explicit_choice'                   => __( 'Explicit Choice', 'portalcove' ),
			'width'                             => __( 'Width', 'portalcove' ),
			'height'                            => __( 'Height', 'portalcove' ),
			'pen_color'                         => __( 'Pen Color', 'portalcove' ),
			'background'                        => __( 'Background', 'portalcove' ),
			'payload_type'                      => __( 'Payload Type', 'portalcove' ),
			'error_correction'                  => __( 'Error Correction', 'portalcove' ),
			'show_payload'                      => __( 'Show Payload', 'portalcove' ),
			'contact'                           => __( 'Contact', 'portalcove' ),
			'sms'                               => __( 'Sms', 'portalcove' ),
			'calendar'                          => __( 'Calendar', 'portalcove' ),
			'wifi'                              => __( 'Wifi', 'portalcove' ),
			'L'                                 => __( 'L', 'portalcove' ),
			'M'                                 => __( 'M', 'portalcove' ),
			'Q'                                 => __( 'Q', 'portalcove' ),
			'H'                                 => __( 'H', 'portalcove' ),
			'manual_allowed'                    => __( 'Manual Allowed', 'portalcove' ),
			'default_zoom'                      => __( 'Default Zoom', 'portalcove' ),
			'display_map'                       => __( 'Display Map', 'portalcove' ),
			'required_location'                 => __( 'Required Location', 'portalcove' ),
			'allowed_hosts'                     => __( 'Allowed Hosts', 'portalcove' ),
			'mode'                              => __( 'Mode', 'portalcove' ),
			'registered_embed'                  => __( 'Registered Embed', 'portalcove' ),
			'selection'                         => __( 'Selection', 'portalcove' ),
			'price_options'                     => __( 'Price Options', 'portalcove' ),
			'one'                               => __( 'One', 'portalcove' ),
			'many'                              => __( 'Many', 'portalcove' ),
			'id'                                => __( 'Id', 'portalcove' ),
			'price_ref'                         => __( 'Price Ref', 'portalcove' ),
			'price_item_ref'                    => __( 'Price Item Ref', 'portalcove' ),
			'label_style'                       => __( 'Label Style', 'portalcove' ),
			'provider'                          => __( 'Provider', 'portalcove' ),
			'variant'                           => __( 'Variant', 'portalcove' ),
			'action'                            => __( 'Action', 'portalcove' ),
			'score_threshold'                   => __( 'Score Threshold', 'portalcove' ),
			'recaptcha'                         => __( 'Recaptcha', 'portalcove' ),
			'turnstile'                         => __( 'Turnstile', 'portalcove' ),
			'v2'                                => __( 'V2', 'portalcove' ),
			'v3'                                => __( 'V3', 'portalcove' ),
			'tag'                               => __( 'Tag', 'portalcove' ),
			'query_key'                         => __( 'Query Key', 'portalcove' ),
			'user.id'                           => __( 'User.Id', 'portalcove' ),
			'user.display_name'                 => __( 'User.Display Name', 'portalcove' ),
			'user.email'                        => __( 'User.Email', 'portalcove' ),
			'date.today'                        => __( 'Date.Today', 'portalcove' ),
			'time.now'                          => __( 'Time.Now', 'portalcove' ),
			'site.title'                        => __( 'Site.Title', 'portalcove' ),
			'site.url'                          => __( 'Site.Url', 'portalcove' ),
			'post.id'                           => __( 'Post.Id', 'portalcove' ),
			'post.title'                        => __( 'Post.Title', 'portalcove' ),
			'query'                             => __( 'Query', 'portalcove' ),
			'ref'                               => __( 'Ref', 'portalcove' ),
			'operator'                          => __( 'Operator', 'portalcove' ),
			'case_sensitive'                    => __( 'Case Sensitive', 'portalcove' ),
			'field_id'                          => __( 'Field Id', 'portalcove' ),
			'scope'                             => __( 'Scope', 'portalcove' ),
			'part'                              => __( 'Part', 'portalcove' ),
			'root'                              => __( 'Root', 'portalcove' ),
			'row'                               => __( 'Row', 'portalcove' ),
			'line1'                             => __( 'Line1', 'portalcove' ),
			'line2'                             => __( 'Line2', 'portalcove' ),
			'city'                              => __( 'City', 'portalcove' ),
			'state'                             => __( 'State', 'portalcove' ),
			'eq'                                => __( 'Eq', 'portalcove' ),
			'ne'                                => __( 'Ne', 'portalcove' ),
			'in'                                => __( 'In', 'portalcove' ),
			'not_in'                            => __( 'Not In', 'portalcove' ),
			'contains'                          => __( 'Contains', 'portalcove' ),
			'not_contains'                      => __( 'Not Contains', 'portalcove' ),
			'starts_with'                       => __( 'Starts With', 'portalcove' ),
			'ends_with'                         => __( 'Ends With', 'portalcove' ),
			'gt'                                => __( 'Gt', 'portalcove' ),
			'gte'                               => __( 'Gte', 'portalcove' ),
			'lt'                                => __( 'Lt', 'portalcove' ),
			'lte'                               => __( 'Lte', 'portalcove' ),
			'before'                            => __( 'Before', 'portalcove' ),
			'after'                             => __( 'After', 'portalcove' ),
			'on_or_before'                      => __( 'On Or Before', 'portalcove' ),
			'on_or_after'                       => __( 'On Or After', 'portalcove' ),
			'is_empty'                          => __( 'Is Empty', 'portalcove' ),
			'is_not_empty'                      => __( 'Is Not Empty', 'portalcove' ),
			'count_eq'                          => __( 'Count Eq', 'portalcove' ),
			'count_gte'                         => __( 'Count Gte', 'portalcove' ),
			'count_lte'                         => __( 'Count Lte', 'portalcove' ),
			'rules'                             => __( 'Rules', 'portalcove' ),
			'all'                               => __( 'All', 'portalcove' ),
			'any'                               => __( 'Any', 'portalcove' ),
			'contexts'                          => __( 'Contexts', 'portalcove' ),
			'authentication'                    => __( 'Authentication', 'portalcove' ),
			'roles'                             => __( 'Roles', 'portalcove' ),
			'plan_ids'                          => __( 'Plan Ids', 'portalcove' ),
			'user_ids'                          => __( 'User Ids', 'portalcove' ),
			'post_create'                       => __( 'Post Create', 'portalcove' ),
			'post_edit'                         => __( 'Post Edit', 'portalcove' ),
			'registration'                      => __( 'Registration', 'portalcove' ),
			'profile_edit'                      => __( 'Profile Edit', 'portalcove' ),
			'delegated_user_edit'               => __( 'Delegated User Edit', 'portalcove' ),
			'term_create'                       => __( 'Term Create', 'portalcove' ),
			'term_edit'                         => __( 'Term Edit', 'portalcove' ),
			'backend_profile'                   => __( 'Backend Profile', 'portalcove' ),
			'public_profile'                    => __( 'Public Profile', 'portalcove' ),
			'content_display'                   => __( 'Content Display', 'portalcove' ),
			'authenticated'                     => __( 'Authenticated', 'portalcove' ),
			'guest'                             => __( 'Guest', 'portalcove' ),
			'type'                              => __( 'Type', 'portalcove' ),
			'key'                               => __( 'Key', 'portalcove' ),
			'help'                              => __( 'Help', 'portalcove' ),
			'binding'                           => __( 'Binding', 'portalcove' ),
			'required'                          => __( 'Required', 'portalcove' ),
			'read_only'                         => __( 'Read Only', 'portalcove' ),
			'default'                           => __( 'Default', 'portalcove' ),
			'visibility'                        => __( 'Visibility', 'portalcove' ),
			'condition'                         => __( 'Condition', 'portalcove' ),
			'layout'                            => __( 'Layout', 'portalcove' ),
			'options'                           => __( 'Options', 'portalcove' ),
			'output'                            => __( 'Output', 'portalcove' ),
			'placement'                         => __( 'Placement', 'portalcove' ),
			'adapter'                           => __( 'Adapter', 'portalcove' ),
			'post_core'                         => __( 'Post Core', 'portalcove' ),
			'user_core'                         => __( 'User Core', 'portalcove' ),
			'term_core'                         => __( 'Term Core', 'portalcove' ),
			'post_meta'                         => __( 'Post Meta', 'portalcove' ),
			'user_meta'                         => __( 'User Meta', 'portalcove' ),
			'term_meta'                         => __( 'Term Meta', 'portalcove' ),
			'class_tokens'                      => __( 'Class Tokens', 'portalcove' ),
			'element_id'                        => __( 'Element Id', 'portalcove' ),
			'icon'                              => __( 'Icon', 'portalcove' ),
			'100'                               => __( '100', 'portalcove' ),
			'50'                                => __( '50', 'portalcove' ),
			'33'                                => __( '33', 'portalcove' ),
			'25'                                => __( '25', 'portalcove' ),
			'enabled'                           => __( 'Enabled', 'portalcove' ),
			'name'                              => __( 'Name', 'portalcove' ),
			'position'                          => __( 'Position', 'portalcove' ),
			'public'                            => __( 'Public', 'portalcove' ),
			'email_link'                        => __( 'Email Link', 'portalcove' ),
			'locations'                         => __( 'Locations', 'portalcove' ),
			'show_label'                        => __( 'Show Label', 'portalcove' ),
			'before_html'                       => __( 'Before Html', 'portalcove' ),
			'after_html'                        => __( 'After Html', 'portalcove' ),
			'content_before'                    => __( 'Content Before', 'portalcove' ),
			'content_after'                     => __( 'Content After', 'portalcove' ),
			'profile'                           => __( 'Profile', 'portalcove' ),
			'directory'                         => __( 'Directory', 'portalcove' ),
			'receipt'                           => __( 'Receipt', 'portalcove' ),
			'post'                              => __( 'Post', 'portalcove' ),
			'profile_menu_id'                   => __( 'Profile Menu Id', 'portalcove' ),
			'above_content'                     => __( 'Above Content', 'portalcove' ),
			'below_content'                     => __( 'Below Content', 'portalcove' ),
			'sidebar'                           => __( 'Sidebar', 'portalcove' ),
			'attributes'                        => __( 'Attributes', 'portalcove' ),
			'shortcode'                         => __( 'Shortcode', 'portalcove' ),
			'hook'                              => __( 'Hook', 'portalcove' ),
			'fields'                            => __( 'Fields', 'portalcove' ),
			'steps'                             => __( 'Steps', 'portalcove' ),
			'ui'                                => __( 'Ui', 'portalcove' ),
			'next_label'                        => __( 'Next Label', 'portalcove' ),
			'previous_label'                    => __( 'Previous Label', 'portalcove' ),
			'multi_step'                        => __( 'Multi Step', 'portalcove' ),
			'progress'                          => __( 'Progress', 'portalcove' ),
			'submit_label'                      => __( 'Submit Label', 'portalcove' ),
			'theme_style'                       => __( 'Theme Style', 'portalcove' ),
			'show_titles'                       => __( 'Show Titles', 'portalcove' ),
			'active_color'                      => __( 'Active Color', 'portalcove' ),
			'complete_color'                    => __( 'Complete Color', 'portalcove' ),
			'bar'                               => __( 'Bar', 'portalcove' ),
			'tabs'                              => __( 'Tabs', 'portalcove' ),
			'plugin'                            => __( 'Plugin', 'portalcove' ),
			'theme'                             => __( 'Theme', 'portalcove' ),
			'create_status'                     => __( 'Create Status', 'portalcove' ),
			'update_status'                     => __( 'Update Status', 'portalcove' ),
			'allowed_statuses'                  => __( 'Allowed Statuses', 'portalcove' ),
			'comments'                          => __( 'Comments', 'portalcove' ),
			'review_required'                   => __( 'Review Required', 'portalcove' ),
			'trusted_after_approved'            => __( 'Trusted After Approved', 'portalcove' ),
			'restore_quota_on_permanent_delete' => __( 'Restore Quota On Permanent Delete', 'portalcove' ),
			'gates'                             => __( 'Gates', 'portalcove' ),
			'locks'                             => __( 'Locks', 'portalcove' ),
			'schedule'                          => __( 'Schedule', 'portalcove' ),
			'expiry'                            => __( 'Expiry', 'portalcove' ),
			'draft'                             => __( 'Draft', 'portalcove' ),
			'pending'                           => __( 'Pending', 'portalcove' ),
			'publish'                           => __( 'Publish', 'portalcove' ),
			'private'                           => __( 'Private', 'portalcove' ),
			'future'                            => __( 'Future', 'portalcove' ),
			'preserve'                          => __( 'Preserve', 'portalcove' ),
			'inherit'                           => __( 'Inherit', 'portalcove' ),
			'open'                              => __( 'Open', 'portalcove' ),
			'closed'                            => __( 'Closed', 'portalcove' ),
			'user'                              => __( 'User', 'portalcove' ),
			'payment'                           => __( 'Payment', 'portalcove' ),
			'account_approval'                  => __( 'Account Approval', 'portalcove' ),
			'email_verification'                => __( 'Email Verification', 'portalcove' ),
			'after_hours'                       => __( 'After Hours', 'portalcove' ),
			'at'                                => __( 'At', 'portalcove' ),
			'allow_backdate'                    => __( 'Allow Backdate', 'portalcove' ),
			'ordinary'                          => __( 'Ordinary', 'portalcove' ),
			'fixed'                             => __( 'Fixed', 'portalcove' ),
			'status'                            => __( 'Status', 'portalcove' ),
			'keep_published'                    => __( 'Keep Published', 'portalcove' ),
			'notify_author'                     => __( 'Notify Author', 'portalcove' ),
			'duration'                          => __( 'Duration', 'portalcove' ),
			'plan'                              => __( 'Plan', 'portalcove' ),
			'trash'                             => __( 'Trash', 'portalcove' ),
		);
		return $metadata;
	}
}
