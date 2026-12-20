<?php
/**
 * Loads trusted WordPress forms and returns pure authorized value patches.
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
 * Loads trusted WordPress forms and returns pure authorized value patches.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressFormService implements Pcov_FormService {
	/**
	 * Authoritative saved-definition repository.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;

	/**
	 * Shared actor and object policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;

	/**
	 * Saved schema compiler.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormSchema
	 */
	private Pcov_FormSchema $pcov_schema;

	/**
	 * Create-only default resolver.
	 *
	 * @since 0.1.0
	 * @var Pcov_Defaults
	 */
	private Pcov_Defaults $pcov_defaults;

	/**
	 * Typed field normalizer.
	 *
	 * @since 0.1.0
	 * @var Pcov_Validation
	 */
	private Pcov_Validation $pcov_validation;

	/**
	 * Untrusted request-scoped query defaults.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_query = array();

	/**
	 * Receives the saved-definition repository and shared policy service.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Shared definition repository.
	 * @param Pcov_Policy               $policy Authoritative actor and object policy.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_Policy $policy ) {
		$this->pcov_definitions = $definitions;
		$this->pcov_policy      = $policy;
		$this->pcov_schema      = new Pcov_FormSchema();
		$this->pcov_defaults    = new Pcov_Defaults();
		$this->pcov_validation  = new Pcov_Validation( new Pcov_TaxonomyFields( $policy ) );
	}

	/**
	 * Wires the concrete asset dependency after construction.
	 *
	 * @since 0.1.0
	 * @param Pcov_AssetService $assets Shared asset service.
	 */
	public function pcov_set_asset_service( Pcov_AssetService $assets ): void {
		$this->pcov_validation->pcov_set_asset_service( $assets );
		$this->pcov_validation->pcov_set_rich_media( new Pcov_RichMedia( $assets, $this, $this->pcov_policy ) );
	}

	/**
	 * Receives request-scoped untrusted query defaults from the route adapter.
	 *
	 * @since 0.1.0
	 * @param array $query Explicit query key/value map.
	 */
	public function pcov_set_query_defaults( array $query ): void {
		$this->pcov_query = $query;
	}

	/**
	 * Loads and compiles the current saved form instead of trusting a posted schema.
	 *
	 * @since 0.1.0
	 * @param int      $form_id Positive saved form ID.
	 * @param int|null $expected_revision Expected current revision.
	 * @return array|\WP_Error Trusted form envelope or load/configuration failure.
	 */
	public function pcov_load( int $form_id, ?int $expected_revision = null ): array|\WP_Error {
		if ( $form_id < 1 ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_missing', __( 'This form is not available.', 'portalcove' ), 404 ); }
		$definition = $this->pcov_definitions->pcov_get_definition( 'form', $form_id );
		if ( is_wp_error( $definition ) ) {
			return $definition; }
		if ( null === $definition || 'form' !== ( $definition['kind'] ?? null ) || ( $definition['id'] ?? null ) !== $form_id || ! is_int( $definition['revision'] ?? null ) || $definition['revision'] < 1 || 1 !== ( $definition['schema_version'] ?? null ) || ! in_array( $definition['state'] ?? null, array( 'draft', 'enabled', 'disabled' ), true ) || ! is_array( $definition['payload'] ?? null ) ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_missing', __( 'This form is not available.', 'portalcove' ), 404 ); }
		if ( null !== $expected_revision && $expected_revision !== $definition['revision'] ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_conflict', __( 'The form changed. Reload it before continuing.', 'portalcove' ), 409 ); }
		$payload = $definition['payload'];
		if ( ! is_array( $payload['schema'] ?? null ) || ! is_array( $payload['target'] ?? null ) || ! is_string( $payload['target']['kind'] ?? null ) || ! array_key_exists( 'type', $payload['target'] ) || ( null !== $payload['target']['type'] && ! is_string( $payload['target']['type'] ) ) || ! is_array( $payload['workflow'] ?? null ) ) {
			return Pcov_FormErrors::pcov_field( 'configuration' ); }
		$compiled = $this->pcov_schema->pcov_compile( $payload['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled; }
		return array(
			'form_id'        => $form_id,
			'revision'       => $definition['revision'],
			'schema_version' => 1,
			'status'         => $definition['state'],
			'target'         => $payload['target'],
			'schema'         => $compiled['schema'],
			'workflow'       => $payload['workflow'],
		);
	}

	/**
	 * Builds an internal authorized patch with explicit omission and clear semantics.
	 *
	 * @since 0.1.0
	 * @param array  $actor Actor issued by the shared resolver.
	 * @param array  $form Trusted form identity; saved schema is reloaded.
	 * @param array  $target Exact object/type/revision target.
	 * @param array  $input Typed values and explicit clear IDs.
	 * @param string $mode Draft or final.
	 * @return array|\WP_Error Internal validated patch or safe field/policy failure.
	 */
	public function pcov_validate( array $actor, array $form, array $target, array $input, string $mode ): array|\WP_Error {
		if ( ! in_array( $mode, array( 'draft', 'final' ), true ) || ! is_int( $form['form_id'] ?? null ) || ! is_int( $form['revision'] ?? null ) || array_diff( array_keys( $input ), array( 'values', 'clear_fields' ) ) || ! is_array( $input['values'] ?? array() ) || ! is_array( $input['clear_fields'] ?? array() ) || ! array_is_list( $input['clear_fields'] ?? array() ) || false === wp_json_encode( $input ) || strlen( wp_json_encode( $input ) ) > 2097152 ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_input', __( 'The submitted form data is invalid.', 'portalcove' ) ); }
		$loaded = $this->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		} $form = $loaded;
		if ( 'enabled' !== $form['status'] ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_disabled', __( 'This form is not available for submissions.', 'portalcove' ), 403 ); }
		if ( ! is_string( $target['kind'] ?? null ) || ! array_key_exists( 'id', $target ) || ! array_key_exists( 'type', $target ) || ! array_key_exists( 'revision', $target ) || $target['kind'] !== $form['target']['kind'] || $target['type'] !== $form['target']['type'] || ( null !== $target['id'] && ( ! is_int( $target['id'] ) || $target['id'] < 1 || $target['id'] > 9007199254740991 || ! is_int( $target['revision'] ) || $target['revision'] < 1 ) ) || ( null === $target['id'] && null !== $target['revision'] ) ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_target', __( 'This form cannot change that item.', 'portalcove' ), 403 ); }
		$compiled = $this->pcov_schema->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled; }
		$operation = $this->pcov_operation( $actor, $form, $target );
		if ( is_wp_error( $operation ) ) {
			return $operation; }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			$target,
			array(
				'form'      => $form,
				'mode'      => $mode,
				'field_ids' => array_keys( $compiled['fields'] ),
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		if ( ! is_array( $decision['allowed_fields'] ?? null ) || ( $decision['form_revision'] ?? null ) !== $form['revision'] ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_policy', __( 'You cannot submit this form.', 'portalcove' ), 403 ); }
		if ( null !== $target['id'] ) {
			$revision = $this->pcov_definitions->pcov_object_revision( $target['kind'], $target['id'] );
			if ( is_wp_error( $revision ) ) {
				return $revision;
			} if ( $revision !== $target['revision'] ) {
				return Pcov_FormErrors::pcov_error( 'pcov_object_conflict', __( 'This item changed. Reload it before continuing.', 'portalcove' ), 409 ); }
		}
		$values  = $input['values'] ?? array();
		$clears  = $input['clear_fields'] ?? array();
		$errors  = array();
		$allowed = array_values( array_intersect( array_keys( $compiled['fields'] ), $decision['allowed_fields'] ) );
		foreach ( array_merge( array_keys( $values ), $clears ) as $id ) {
			if ( ! is_string( $id ) || ! in_array( $id, $compiled['roots'], true ) ) {
				Pcov_FormErrors::pcov_append( $errors, '/values/' . ( is_string( $id ) && 1 === preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $id ) ? $id : 'unknown' ), Pcov_FormErrors::pcov_field( 'unknown' ) ); }
		}
		if ( array() !== $errors ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_invalid', __( 'Check the highlighted fields.', 'portalcove' ), 422, $errors ); }
		if ( count( $clears ) !== count( array_unique( $clears, SORT_REGULAR ) ) || array_intersect( array_keys( $values ), $clears ) ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_input', __( 'A field cannot be set and cleared together.', 'portalcove' ) ); }
		if ( array() !== $errors ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_invalid', __( 'Check the highlighted fields.', 'portalcove' ), 422, $errors ); }
		$baseline = $this->pcov_baseline( $actor, $form, $target, $compiled, $allowed );
		if ( is_wp_error( $baseline ) ) {
			return $baseline; }
		$effective          = $baseline;
		$available          = array();
		$patch              = array();
		$clear_fields       = array();
		$warnings           = array();
		$collection_context = Pcov_Applicability::pcov_context( $actor, $target );
		foreach ( $compiled['order'] as $id ) {
			if ( null !== $compiled['parents'][ $id ] ) {
				continue;
			} $field    = $compiled['fields'][ $id ];
			$present    = array_key_exists( $id, $values );
			$clear      = in_array( $id, $clears, true );
			$applicable = in_array( $id, $allowed, true ) && Pcov_Applicability::pcov_visible( $field, $actor, $collection_context );
			foreach ( array_merge( $compiled['ancestors'][ $id ] ?? array(), array( $field['condition'] ) ) as $condition ) {
				if ( $applicable && ! Pcov_Applicability::pcov_evaluate( $condition, $effective, $available, $compiled['fields'] ) ) {
					$applicable = false; }
			}
			if ( ! $applicable ) {
				unset( $effective[ $id ] );
				if ( $present || $clear ) {
					Pcov_FormErrors::pcov_append( $errors, '/values/' . $id, Pcov_FormErrors::pcov_field( 'inapplicable' ) );
				} continue; }
			$available[ $id ] = true;
			if ( ( $field['read_only'] || $field['hidden'] || in_array( $field['type'], array( 'hidden', 'pricing_total' ), true ) ) && ( $present || $clear ) ) {
				Pcov_FormErrors::pcov_append( $errors, '/values/' . $id, Pcov_FormErrors::pcov_field( 'read_only' ) );
				continue; }
			if ( 'pricing_total' === $field['type'] ) {
				continue; }
			if ( ! $present && ! $clear && array_key_exists( $id, $effective ) && ! Pcov_FieldTypes::pcov_secret( $field ) ) {
				$baseline_context = array(
					'actor'               => $actor,
					'form'                => $form,
					'target'              => $target,
					'compiled'            => $compiled,
					'allowed_fields'      => $allowed,
					'baseline'            => $baseline,
					'effective'           => $effective,
					'available'           => $available,
					'query'               => $this->pcov_query,
					'collection_context'  => $collection_context,
					'baseline_validation' => true,
				);
				$checked          = 'hidden' === $field['type'] ? $this->pcov_validation->pcov_server_value( $field, $effective[ $id ] ) : $this->pcov_validation->pcov_normalize( $field, $effective[ $id ], $mode, $baseline_context );
				if ( is_wp_error( $checked ) ) {
					unset( $effective[ $id ], $available[ $id ] );
					$nested = $checked->get_error_data()['field_errors'] ?? array();
					if ( array() !== $nested ) {
						foreach ( $nested as $path => $items ) {
							$errors[ $path ] = $items;
						}
					} else {
							Pcov_FormErrors::pcov_append( $errors, '/values/' . $id, $checked );
					} continue; }
				$effective[ $id ] = $checked;
			}

			if ( $clear ) {
				if ( 'user_core' === $field['binding']['kind'] && 'user_pass' === $field['binding']['key'] ) {
					Pcov_FormErrors::pcov_append( $errors, '/clear_fields/' . $id, Pcov_FormErrors::pcov_field( 'read_only' ) );
					continue;
				} unset( $effective[ $id ] );
				$clear_fields[] = $id; } else {
							$normalize = $present;
				$value                 = $present ? $values[ $id ] : null;
				if ( $present && 'password' === $field['type'] && null !== $target['id'] && '' === $value ) {
					$normalize = false; }
				if ( ! $present && null === $target['id'] && ( ! $field['read_only'] || 'hidden' === $field['type'] ) ) {
					$default = $this->pcov_defaults->pcov_resolve( $field, $actor, $target, $this->pcov_query );
					if ( is_wp_error( $default ) ) {
						Pcov_FormErrors::pcov_append( $errors, '/values/' . $id, $default );
						continue;
					} if ( $default['exists'] ) {
						$normalize = true;
						$value     = $default['value']; }
				}
				if ( $normalize ) {
					$context = array(
						'actor'              => $actor,
						'form'               => $form,
						'target'             => $target,
						'compiled'           => $compiled,
						'allowed_fields'     => $allowed,
						'baseline'           => $baseline,
						'effective'          => $effective,
						'available'          => $available,
						'query'              => $this->pcov_query,
						'collection_context' => $collection_context,
					);
					$checked = 'hidden' === $field['type'] ? $this->pcov_validation->pcov_server_value( $field, $value ) : $this->pcov_validation->pcov_normalize( $field, $value, $mode, $context );
					if ( is_wp_error( $checked ) ) {
						$nested = $checked->get_error_data()['field_errors'] ?? array();
						if ( array() !== $nested ) {
							foreach ( $nested as $path => $items ) {
											$errors[ $path ] = $items;
							}
						} else {
							Pcov_FormErrors::pcov_append( $errors, '/values/' . $id, $checked );
						} continue;
					} $effective[ $id ] = $checked;
					$patch[ $id ]       = $checked; }
				}
				if ( 'final' === $mode && ( $field['required'] || in_array( $field['type'], array( 'captcha', 'math_captcha' ), true ) ) && ( ! array_key_exists( $id, $effective ) || Pcov_FieldTypes::pcov_blank( $effective[ $id ] ) ) ) {
					Pcov_FormErrors::pcov_append( $errors, '/values/' . $id, Pcov_FormErrors::pcov_field( 'required' ) ); }
				if ( 'draft' === $mode && Pcov_FieldTypes::pcov_secret( $field ) ) {
					unset( $patch[ $id ] );
					$clear_fields = array_values( array_diff( $clear_fields, array( $id ) ) );
					if ( $present ) {
								$warnings[] = array(
									'code'    => 'pcov_field_not_retained',
									'message' => __( 'Passwords and verification answers are not saved in drafts.', 'portalcove' ),
								); }
				}
		}
		$cross = $this->pcov_cross_fields( $compiled, $effective, $available, $patch, $mode );
		if ( is_wp_error( $cross ) ) {
			foreach ( $cross->get_error_data()['field_errors'] ?? array() as $path => $items ) {
				$errors[ $path ] = $items; }
		}
		if ( array() !== $errors ) {
			return Pcov_FormErrors::pcov_error( 'pcov_form_invalid', __( 'Check the highlighted fields.', 'portalcove' ), 422, $errors ); }
		return array(
			'values'         => $patch,
			'present_fields' => array_values( array_unique( array_merge( array_keys( $patch ), $clear_fields ) ) ),
			'clear_fields'   => $clear_fields,
			'warnings'       => $warnings,
		);
	}

	/**
	 * Selects an allowlisted operation from trusted workflow and object context.
	 *
	 * @since 0.1.0
	 * @param array $actor Trusted actor.
	 * @param array $form Current saved form.
	 * @param array $target Exact target.
	 * @return string|\WP_Error Required policy operation or failure.
	 */
	private function pcov_operation( array $actor, array $form, array $target ): string|\WP_Error {
		$registered = $form['workflow']['validation_operation'] ?? null;
		$operations = array( 'pcov_content_create', 'pcov_content_edit', 'pcov_account_register', 'pcov_profile_edit', 'pcov_user_edit', 'pcov_term_create', 'pcov_term_edit', 'pcov_guest_submit' );
		if ( null !== $registered ) {
			return is_string( $registered ) && in_array( $registered, $operations, true ) ? $registered : Pcov_FormErrors::pcov_field( 'configuration' ); }
		return match ( $target['kind'] ) {
			'post' => null === $target['id'] ? 'pcov_content_create' : 'pcov_content_edit', 'user' => null === $target['id'] ? 'pcov_account_register' : ( ( $actor['user_id'] ?? null ) === $target['id'] ? 'pcov_profile_edit' : 'pcov_user_edit' ), 'term' => null === $target['id'] ? 'pcov_term_create' : 'pcov_term_edit', default => Pcov_FormErrors::pcov_field( 'configuration' ) };
	}

	/**
	 * Reads only authorized saved bindings for effective edit conditions and retention.
	 *
	 * @since 0.1.0
	 * @param array $actor Trusted actor.
	 * @param array $form Saved form.
	 * @param array $target Authorized target.
	 * @param array $compiled Compiled field maps.
	 * @param array $allowed Policy-approved field IDs.
	 * @return array|\WP_Error Scoped effective baseline or read failure.
	 */
	private function pcov_baseline( array $actor, array $form, array $target, array $compiled, array $allowed ): array|\WP_Error {
		$result = array();
		if ( null === $target['id'] ) {
			return $result; }
		$object = match ( $target['kind'] ) {
			'post' => get_post( $target['id'] ), 'user' => get_userdata( $target['id'] ), 'term' => get_term( $target['id'], $target['type'] ?? '' ), default => null };
		if ( is_wp_error( $object ) ) {
			return $object;
		} if ( ! is_object( $object ) ) {
			return Pcov_FormErrors::pcov_error( 'pcov_object_missing', __( 'This item is not available.', 'portalcove' ), 404 ); }
		foreach ( $compiled['roots'] as $id ) {
			if ( ! in_array( $id, $allowed, true ) ) {
				continue;
			} $field = $compiled['fields'][ $id ];
			$binding = $field['binding'];
			$kind    = $binding['kind'];
			$key     = $binding['key'];
			$exists  = false;
			$value   = null;
			if ( str_ends_with( $kind, '_core' ) ) {
				$core = array(
					'post_core' => array( 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_status', 'post_password', 'comment_status', 'ping_status', 'menu_order', 'post_date', 'post_author', 'post_parent', '_thumbnail_id' ),
					'user_core' => array( 'user_login', 'user_email', 'user_url', 'display_name', 'first_name', 'last_name', 'nickname', 'description', 'user_pass' ),
					'term_core' => array( 'name', 'slug', 'description', 'parent' ),
				);
				if ( $kind !== $target['kind'] . '_core' || ! in_array( $key, $core[ $kind ] ?? array(), true ) ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} $exists = true;
				if ( in_array( $key, array( 'post_password', 'user_pass' ), true ) ) {
					$value = '' !== $object->$key;
				} else {
					$value = $object->$key;
					if ( 'post_date' === $key && in_array( $field['type'], array( 'date', 'date_of_birth' ), true ) && is_string( $value ) ) {
						$value = substr( $value, 0, 10 ); }
					if ( '_thumbnail_id' === $key && 'assets' === Pcov_FieldTypes::pcov_catalog()[ $field['type'] ] ) {
						$thumbnail_id = get_post_thumbnail_id( $target['id'] );
						$value        = $thumbnail_id > 0 ? array(
							array(
								'asset_ref' => array(
									'kind'     => 'attachment',
									'id'       => $thumbnail_id,
									'revision' => null,
								),
								'featured'  => true,
							),
						) : array(); }
				}
			} elseif ( str_ends_with( $kind, '_meta' ) ) {
				$meta_type = substr( $kind, 0, -5 );
				if ( $meta_type !== $target['kind'] ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} $exists = metadata_exists( $meta_type, $target['id'], $key );
				if ( $exists ) {
					$value = get_metadata( $meta_type, $target['id'], $key, true ); }
			} elseif ( 'taxonomy' === $kind ) {
				if ( 'post' !== $target['kind'] || ! taxonomy_exists( $key ) || ! is_object_in_taxonomy( $target['type'], $key ) ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} $terms = wp_get_object_terms( $target['id'], $key, array( 'fields' => 'ids' ) );
				if ( is_wp_error( $terms ) ) {
					return $terms;
				} $terms = array_map( 'intval', $terms );
				$choices = ( new Pcov_TaxonomyFields( $this->pcov_policy ) )->pcov_choices(
					$field,
					array(
						'actor'  => $actor,
						'form'   => $form,
						'target' => $target,
					)
				);
				if ( is_wp_error( $choices ) ) {
					return $choices;
				} $permitted = array_column( $choices, 'value' );
				$allocations = get_post_meta( $target['id'], '_pcov_term_assignments', true );
				$allocation  = is_array( $allocations ) ? ( $allocations[ $form['form_id'] ][ $id ] ?? null ) : null;
				$claimed     = is_array( $allocation ) && ( $allocation['taxonomy'] ?? null ) === $key && is_array( $allocation['term_ids'] ?? null ) ? $allocation['term_ids'] : $terms;
				$picked      = array_values( array_intersect( $terms, $claimed, $permitted ) );
				$family      = Pcov_FieldTypes::pcov_catalog()[ $field['type'] ];
				$value       = 'choice_one' === $family ? ( $picked[0] ?? '' ) : $picked;
				$exists      = true; } elseif ( 'adapter' === $kind ) {
				$read = apply_filters( 'pcov_field_baseline', null, $binding['adapter'] ?? '', $field, $actor, $form, $target );
				if ( is_wp_error( $read ) ) {
					return $read;
				} if ( ! is_array( $read ) || ! is_bool( $read['exists'] ?? null ) || ( $read['exists'] && ! array_key_exists( 'value', $read ) ) ) {
					return Pcov_FormErrors::pcov_error( 'pcov_field_adapter_unavailable', __( 'This field needs an available integration.', 'portalcove' ), 503 );
				} $exists = $read['exists'];
				$value    = $read['value'] ?? null; }
				if ( $exists ) {
					$type = $field['type'];
					if ( in_array( $type, array( 'checkbox', 'terms' ), true ) && in_array( $value, array( '', '0', '1', 0, 1 ), true ) ) {
						$value = in_array( $value, array( '1', 1 ), true );
					} if ( in_array( $type, array( 'rating', 'pricing_quantity' ), true ) && is_string( $value ) && 1 === preg_match( '/\A[0-9]{1,7}\z/D', $value ) ) {
						$value = (int) $value;
					} $result[ $id ] = $value; }
		}
		return $result;
	}

	/**
	 * Checks selected cross-field confirmation and single featured-image constraints.
	 *
	 * @since 0.1.0
	 * @param array  $compiled Trusted field maps.
	 * @param array  $effective Applicable effective values.
	 * @param array  $available Applicable root IDs.
	 * @param array  $patch Actual changed values.
	 * @param string $mode Draft or final.
	 * @return bool|\WP_Error True or safe field errors.
	 */
	private function pcov_cross_fields( array $compiled, array $effective, array $available, array $patch, string $mode ): bool|\WP_Error {
		$errors   = array();
		$featured = 0;
		foreach ( $compiled['roots'] as $id ) {
			if ( ! isset( $available[ $id ] ) ) {
				continue;
			} $field = $compiled['fields'][ $id ];
			if ( 'final' === $mode && 'password' === $field['type'] && isset( $patch[ $id ] ) && '' !== $patch[ $id ] ) {
				$confirmation = $field['options']['password']['confirm_field'] ?? null;
				if ( null !== $confirmation && ( ! is_string( $confirmation ) || ! isset( $available[ $confirmation ], $patch[ $confirmation ] ) || 'password' !== ( $compiled['fields'][ $confirmation ]['type'] ?? null ) || $patch[ $confirmation ] !== $patch[ $id ] ) ) {
					Pcov_FormErrors::pcov_append( $errors, '/values/' . $id, Pcov_FormErrors::pcov_field( 'confirmation' ) ); }
			}
			if ( 'assets' === Pcov_FieldTypes::pcov_catalog()[ $field['type'] ] && isset( $effective[ $id ] ) && is_array( $effective[ $id ] ) ) {
				foreach ( $effective[ $id ] as $item ) {
					if ( is_array( $item ) && true === ( $item['featured'] ?? false ) ) {
						++$featured;
						if ( $featured > 1 ) {
									Pcov_FormErrors::pcov_append( $errors, '/values/' . $id, Pcov_FormErrors::pcov_field( 'count' ) );
						}
					}
				} $minimum = $field['options'][ $field['type'] ]['min_items'] ?? 0;
				if ( 'final' === $mode && count( $effective[ $id ] ) < $minimum ) {
					Pcov_FormErrors::pcov_append( $errors, '/values/' . $id, Pcov_FormErrors::pcov_field( 'count' ) ); }
			}
		}
		return array() === $errors ? true : Pcov_FormErrors::pcov_error( 'pcov_form_invalid', __( 'Check the highlighted fields.', 'portalcove' ), 422, $errors );
	}
}
