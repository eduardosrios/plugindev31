<?php
/**
 * Authorized frontend form models, rendering and explicit agreement receipts.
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
 * Renders isolated saved forms using current policy and typed services.
 *
 * @since 0.1.0
 */
final class Pcov_FormRuntime {
	/**
	 * Current server actor issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current object and field policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current saved schema loader.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Native logical revisions.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Native content read service.
	 *
	 * @since 0.1.0
	 * @var Pcov_ContentService
	 */
	private Pcov_ContentService $pcov_content;
	/**
	 * Optional bounded server progress.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormProgress|null
	 */
	private ?Pcov_FormProgress $pcov_progress;
	/**
	 * Optional pure sanitized preview.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormPreview|null
	 */
	private ?Pcov_FormPreview $pcov_preview;
	/**
	 * Fixed explicit downstream adapters.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_adapters;
	/**
	 * Actual completed command receipt reader.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository|null
	 */
	private ?Pcov_OperationRepository $pcov_operations;

	/**
	 * Constructs explicit form dependencies without registering public routes.
	 *
	 * @since 0.1.0
	 * @param Pcov_ActorResolver            $actors Current server actor resolver.
	 * @param Pcov_Policy                   $policy Current permission service.
	 * @param Pcov_FormService              $forms Saved schema compiler/validator.
	 * @param Pcov_DefinitionRepository     $definitions Current object revisions.
	 * @param Pcov_ContentService           $content Current authorized content reads.
	 * @param Pcov_FormProgress|null        $progress Optional bounded progress service.
	 * @param Pcov_FormPreview|null         $preview Optional sanitized preview service.
	 * @param array                         $adapters Fixed account/term/guest/media/captcha/map/QR/pricing/layout/transport callbacks.
	 * @param Pcov_OperationRepository|null $operations Optional actual receipt reader for agreement recording.
	 */
	public function __construct( Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_FormService $forms, Pcov_DefinitionRepository $definitions, Pcov_ContentService $content, ?Pcov_FormProgress $progress = null, ?Pcov_FormPreview $preview = null, array $adapters = array(), ?Pcov_OperationRepository $operations = null ) {
		$this->pcov_actors      = $actors;
		$this->pcov_policy      = $policy;
		$this->pcov_forms       = $forms;
		$this->pcov_definitions = $definitions;
		$this->pcov_content     = $content;
		$this->pcov_progress    = $progress;
		$this->pcov_preview     = $preview;
		$this->pcov_operations  = $operations;
		$this->pcov_adapters    = array();
		foreach ( array( 'account', 'term', 'guest', 'guest_identity', 'media', 'captcha', 'map', 'qr', 'pricing', 'layout', 'rich_media', 'progress_transport', 'preview_transport', 'refresh_transport' ) as $name ) {
			if ( isset( $adapters[ $name ] ) && is_callable( $adapters[ $name ] ) ) {
				$this->pcov_adapters[ $name ] = \Closure::fromCallable( $adapters[ $name ] );
			}
		}
	}

	/**
	 * Renders one current authorized form using only trusted placement options.
	 *
	 * @since 0.1.0
	 * @param int   $form_id Saved form ID.
	 * @param array $server_options Trusted post_id/placement_key/title/description/preview_only options.
	 * @return string|\WP_Error Owned form markup or a safe refusal.
	 */
	public function pcov_render( int $form_id, array $server_options = array() ): string|\WP_Error {
		$model = $this->pcov_model( $form_id, $server_options );
		if ( is_wp_error( $model ) ) {
			return $model;
		}
		$redirect = $this->pcov_success_redirect( $model['form']['schema']['ui'] );
		if ( is_wp_error( $redirect ) ) {
			return $redirect; }
		$model['success_redirect_url'] = $redirect;
		$this->pcov_assets( $model );
		$pcov_form_model   = $model;
		$pcov_form_runtime = $this;
		ob_start();
		require PCOV_PATH . 'public/forms/form.php';
		return (string) ob_get_clean();
	}

	/**
	 * Builds a current server-only rendering model without accepting a schema.
	 *
	 * @since 0.1.0
	 * @param int   $form_id Saved form ID.
	 * @param array $options Trusted placement options.
	 * @return array|\WP_Error Current authorized model.
	 */
	public function pcov_model( int $form_id, array $options = array() ): array|\WP_Error {
		if ( array_diff( array_keys( $options ), array( 'post_id', 'placement_key', 'title', 'description', 'preview_only', 'save_progress', 'inline_field_id', 'inline_transport' ) ) || ( isset( $options['post_id'] ) && ( ! is_int( $options['post_id'] ) || 1 > $options['post_id'] ) ) || ( isset( $options['preview_only'] ) && ! is_bool( $options['preview_only'] ) ) || ( isset( $options['save_progress'] ) && ! is_bool( $options['save_progress'] ) ) ) {
			return self::pcov_error( 'pcov_form_options', __( 'This form could not be opened.', 'portalcove' ), 422 );
		}
		$form = $this->pcov_forms->pcov_load( $form_id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( 'enabled' !== $form['status'] && true !== ( $options['preview_only'] ?? false ) ) {
			return self::pcov_error( 'pcov_form_disabled', __( 'This form is not available.', 'portalcove' ), 403 );
		}
		$actor      = $this->pcov_actors->pcov_current_user();
		$target     = array(
			'kind'     => $form['target']['kind'],
			'id'       => $options['post_id'] ?? null,
			'type'     => $form['target']['type'],
			'revision' => null,
		);
		$downstream = null;
		if ( is_wp_error( $actor ) && isset( $this->pcov_adapters['guest'] ) ) {
			$downstream = ( $this->pcov_adapters['guest'] )( $form, $options );
			if ( is_array( $downstream ) ) {
				$actor = $downstream['actor'] ?? $actor;
				if ( is_array( $actor ) && 'guest' === ( $actor['kind'] ?? null ) ) {
					$fresh        = $this->pcov_actors->pcov_revalidate( $actor );
					$guest_target = $downstream['target'] ?? null;
					if ( is_wp_error( $fresh ) || ! is_array( $guest_target ) || 'post' !== ( $guest_target['kind'] ?? null ) || $guest_target['type'] !== $form['target']['type'] || ! is_int( $guest_target['id'] ?? null ) || 'pcov_guest_save_draft' !== ( $downstream['operation'] ?? null ) ) {
						return self::pcov_error( 'pcov_guest_changed', __( 'Reload this guest form before continuing.', 'portalcove' ), 409 );
					}
					$target = $guest_target;
				}
			}
		}
		if ( is_wp_error( $actor ) || ! is_array( $actor ) ) {
			return self::pcov_error( 'pcov_sign_in', __( 'Sign in to complete this form.', 'portalcove' ), 401 );
		}
		if ( null !== $target['id'] ) {
			$target['revision'] = $this->pcov_definitions->pcov_object_revision( $target['kind'], $target['id'] );
			if ( is_wp_error( $target['revision'] ) ) {
				return $target['revision'];
			}
		}
		if ( 'post' !== $target['kind'] ) {
			$adapter = 'user' === $target['kind'] ? 'account' : ( 'term' === $target['kind'] ? 'term' : '' );
			if ( ! isset( $this->pcov_adapters[ $adapter ] ) ) {
				return self::pcov_error( 'pcov_form_unavailable', __( 'This form is waiting for its account or category connection.', 'portalcove' ), 503 );
			}
			$downstream = ( $this->pcov_adapters[ $adapter ] )( $actor, $form, $target, $options );
			if ( is_wp_error( $downstream ) || ! is_array( $downstream ) ) {
				return is_wp_error( $downstream ) ? $downstream : self::pcov_error( 'pcov_form_unavailable', __( 'This form cannot be opened yet.', 'portalcove' ), 503 );
			}
		}
		$operation = 'guest' === $actor['kind'] ? 'pcov_guest_save_draft' : ( 'post' === $target['kind'] ? ( null === $target['id'] ? 'pcov_content_create' : 'pcov_content_edit' ) : ( $downstream['operation'] ?? '' ) );
		$decision  = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			$target,
			array(
				'form' => $form,
				'mode' => 'guest' === $actor['kind'] ? 'draft' : 'final',
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		if ( ( $decision['form_revision'] ?? null ) !== $form['revision'] || ! is_array( $decision['allowed_fields'] ?? null ) ) {
			return self::pcov_error( 'pcov_form_policy', __( 'This form cannot be opened with your current access.', 'portalcove' ), 403 );
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}
		$values = $downstream['values'] ?? array();
		if ( null !== $target['id'] && 'post' === $target['kind'] ) {
			$read = $this->pcov_content->pcov_read(
				$actor,
				$target,
				array(
					'form_id'       => $form_id,
					'form_revision' => $form['revision'],
					'form'          => $form,
					'field_context' => 'post_edit',
				)
			);
			if ( is_wp_error( $read ) ) {
				return $read;
			}
			$values = 'guest' === $actor['kind'] ? array_replace( $read['values'], $values ) : $read['values'];
		}
		$fields    = array();
		$available = array();
		$choices   = new Pcov_TaxonomyFields( $this->pcov_policy );
		foreach ( $compiled['order'] as $id ) {
			$field = $compiled['fields'][ $id ];
			if ( ! in_array( $id, $decision['allowed_fields'] ?? array(), true ) || ! Pcov_Applicability::pcov_visible( $field, $actor, Pcov_Applicability::pcov_context( $actor, $target ) ) ) {
				continue;
			}
			if ( null === $target['id'] && ! array_key_exists( $id, $values ) ) {
				$default = ( new Pcov_Defaults() )->pcov_resolve( $field, $actor, $target );
				if ( is_wp_error( $default ) ) {
					return $default;
				}
				if ( $default['exists'] ) {
					$values[ $id ] = $default['value'];
				}
			}
			if ( Pcov_FieldTypes::pcov_secret( $field ) || 'terms' === $field['type'] ) {
				unset( $values[ $id ] );
			}
			if ( 'qr' === $field['type'] && 'wifi' === ( $values[ $id ]['type'] ?? null ) ) {
				$values[ $id ]['password'] = '';
			}
			if ( in_array( $field['type'], array( 'select', 'radio', 'multiselect', 'checkbox_group' ), true ) ) {
				$resolved = $choices->pcov_choices(
					$field,
					array(
						'actor'  => $actor,
						'form'   => $form,
						'target' => $target,
					)
				);
				if ( is_wp_error( $resolved ) ) {
					return $resolved;
				}
				$field['options'][ $field['type'] ]['choices'] = $resolved;
				unset( $field['options'][ $field['type'] ]['source'] );
			}
			$fields[ $id ] = $field;
			if ( null === $compiled['parents'][ $id ] ) {
				$applicable = true;
				foreach ( array_merge( $compiled['ancestors'][ $id ] ?? array(), array( $field['condition'] ) ) as $condition ) {
					$applicable = $applicable && Pcov_Applicability::pcov_evaluate( $condition, $values, $available, $compiled['fields'] );
				}
				if ( $applicable ) {
					$available[ $id ] = true;
				}
			}
		}
		$values    = Pcov_FormProgress::pcov_nonsecret_input(
			$form['schema']['fields'],
			array(
				'values'       => $values,
				'clear_fields' => array(),
			)
		)['values'];
		$instance  = 'pcov-form-' . wp_generate_uuid4();
		$placement = $options['placement_key'] ?? ( 'guest' === $actor['kind'] ? 'pcov_guest' : $instance );
		if ( ! is_string( $placement ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $placement ) ) {
			return self::pcov_error( 'pcov_form_options', __( 'This form could not be opened.', 'portalcove' ), 422 );
		}
		$preview_only = true === ( $options['preview_only'] ?? false );
		$transport    = 'post' === $target['kind'] && 'user' === $actor['kind'] ? array(
			'ticket_url' => rest_url( 'portalcove/v1/forms/' . $form_id . '/submission-ticket' ),
			'submit_url' => rest_url( 'portalcove/v1/forms/' . $form_id . '/submissions' ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
		) : ( $downstream['transport'] ?? array() );
		if ( $preview_only ) {
			$transport = array();
		}
		$model = array(
			'instance'      => $instance,
			'instance_id'   => $instance,
			'placement_key' => $placement,
			'actor'         => $actor,
			'form'          => $form,
			'target'        => $target,
			'fields'        => $fields,
			'values'        => array_intersect_key( $values, $fields ),
			'available'     => $available,
			'compiled'      => $compiled,
			'transport'     => $transport,
			'preview_only'  => $preview_only,
			'title'         => is_string( $options['title'] ?? null ) ? $options['title'] : __( 'Your submission', 'portalcove' ),
			'description'   => is_string( $options['description'] ?? null ) ? $options['description'] : '',
			'blocked'       => array(),
		);
		foreach ( array( 'progress_transport', 'preview_transport', 'refresh_transport' ) as $name ) {
			$model[ $name ] = ! $preview_only && ( 'progress_transport' !== $name || false !== ( $options['save_progress'] ?? true ) ) && isset( $this->pcov_adapters[ $name ] ) ? ( $this->pcov_adapters[ $name ] )( $actor, $form, $target, $placement ) : array();
		}
		if ( 'guest' === $actor['kind'] && ! $preview_only ) {
			if ( ! isset( $this->pcov_adapters['guest_identity'] ) ) {
				return self::pcov_error( 'pcov_guest_unavailable', __( 'Guest session controls are unavailable.', 'portalcove' ), 503 );
			}
			$identity = ( $this->pcov_adapters['guest_identity'] )( $form, $instance );
			if ( is_wp_error( $identity ) || ! is_array( $identity['view'] ?? null ) || ! is_string( $identity['challenge']['html'] ?? null ) ) {
				return is_wp_error( $identity ) ? $identity : self::pcov_error( 'pcov_guest_unavailable', __( 'Guest session controls are unavailable.', 'portalcove' ), 503 );
			}
			$model['guest_identity'] = $identity;
			wp_enqueue_script( 'pcov-guest', PCOV_URL . 'assets/js/pcov-guest.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		}
		if ( isset( $options['inline_field_id'] ) || isset( $options['inline_transport'] ) ) {
			return $this->pcov_inline_model( $model, $options );
		}
		return $model;
	}

	/**
	 * Projects one current authorized root into a final-only bound inline editor.
	 *
	 * @since 0.1.0
	 * @param array $model Current full server-authorized model and baseline.
	 * @param array $options Trusted saved-panel inline selection and actual bound transport.
	 * @return array|\WP_Error Projected model or a safe inline refusal.
	 */
	private function pcov_inline_model( array $model, array $options ): array|\WP_Error {
		$id        = $options['inline_field_id'] ?? null;
		$transport = $options['inline_transport'] ?? null;
		$field     = is_string( $id ) ? ( $model['fields'][ $id ] ?? null ) : null;
		if ( ! is_array( $field ) || null === $model['target']['id'] || 'post' !== $model['target']['kind'] || ! in_array( $id, $model['compiled']['roots'], true ) || ! isset( $model['available'][ $id ] ) || $field['read_only'] || $field['hidden'] || in_array( $field['type'], array( 'password', 'captcha', 'math_captcha', 'terms', 'hidden', 'pricing_total' ), true ) || ! is_array( $transport ) || array_diff( array_keys( $transport ), array( 'ticket_url', 'submit_url', 'nonce' ) ) || ! is_string( $transport['nonce'] ?? null ) || ! wp_verify_nonce( $transport['nonce'], 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_inline_denied', __( 'Open the full form to edit this field.', 'portalcove' ), 403 );
		}
		foreach ( array( 'ticket_url', 'submit_url' ) as $key ) {
			if ( ! is_string( $transport[ $key ] ?? null ) || ! Pcov_Context::pcov_local_url( $transport[ $key ] ) || ! str_starts_with( $transport[ $key ], rest_url( 'portalcove/v1/dashboards/' ) ) ) {
				return self::pcov_error( 'pcov_inline_denied', __( 'Open the full form to edit this field.', 'portalcove' ), 403 );
			}
		}
		$roots = array( $id );
		foreach ( $model['compiled']['roots'] as $root_id ) {
			$guard = $model['fields'][ $root_id ] ?? null;
			if ( is_array( $guard ) && ( ( 'terms' === $guard['type'] && $guard['required'] ) || in_array( $guard['type'], array( 'captcha', 'math_captcha' ), true ) ) ) {
				$roots[] = $root_id;
			}
		}
		$selected = array();
		foreach ( $model['compiled']['order'] as $field_id ) {
			$root = $field_id;
			while ( null !== $model['compiled']['parents'][ $root ] ) {
				$root = $model['compiled']['parents'][ $root ];
			}
			if ( in_array( $root, $roots, true ) && isset( $model['fields'][ $field_id ] ) ) {
				$selected[ $field_id ] = $model['fields'][ $field_id ];
			}
		}
		foreach ( $selected as $field_id => $definition ) {
			$rules                              = array_merge( $model['compiled']['ancestors'][ $field_id ] ?? array(), array( $definition['condition'] ) );
			$selected[ $field_id ]['condition'] = $this->pcov_inline_condition(
				array(
					'kind'  => 'all',
					'rules' => $rules,
				),
				array_keys( $selected ),
				$model
			);
		}
		$model['inline_field_id']                        = $id;
		$model['fields']                                 = $selected;
		$model['values']                                 = array_intersect_key( $model['values'], $selected );
		$model['available']                              = array_intersect_key( $model['available'], $selected );
		$model['compiled']['order']                      = array_values( array_intersect( $model['compiled']['order'], array_keys( $selected ) ) );
		$model['compiled']['parents']                    = array_intersect_key( $model['compiled']['parents'], $selected );
		$model['compiled']['ancestors']                  = array_fill_keys( array_keys( $selected ), array() );
		$model['form']['schema']['steps']                = array(
			array(
				'id'        => 'inline',
				'label'     => $field['label'],
				'condition' => null,
				'children'  => array_map(
					static fn( $root_id ) => array(
						'kind'     => 'field',
						'field_id' => $root_id,
					),
					$roots
				),
			),
		);
		$model['form']['schema']['ui']['multi_step']     = false;
		$model['form']['schema']['ui']['success_action'] = 'retain';
		$model['transport']                              = $transport;
		$model['progress_transport']                     = array();
		$model['preview_transport']                      = array();
		$model['refresh_transport']                      = array();
		return $model;
	}


	/**
	 * Keeps selected-field and same-row conditions dynamic while fixing other facts.
	 *
	 * The server validator independently rereads all authorized native baseline
	 * values. Only boolean results, never unrelated values or controls, enter
	 * this client projection.
	 *
	 * @since 0.1.0
	 * @param array|null $condition Actual compiled condition.
	 * @param string[]   $selected Selected root/descendant and transient guard IDs.
	 * @param array      $model Actual full authorized baseline model.
	 * @return array|null Existing condition grammar with fixed external leaves.
	 */
	private function pcov_inline_condition( ?array $condition, array $selected, array $model ): ?array {
		if ( null === $condition ) {
			return null;
		}
		if ( in_array( $condition['kind'], array( 'all', 'any' ), true ) ) {
			$condition['rules'] = array_map( fn( $rule ) => $this->pcov_inline_condition( $rule, $selected, $model ), $condition['rules'] );
			return $condition;
		}
		if ( 'row' === $condition['ref']['scope'] || in_array( $condition['ref']['field_id'], $selected, true ) ) {
			return $condition;
		}
		$matches = Pcov_Applicability::pcov_evaluate( $condition, $model['values'], $model['available'], $model['compiled']['fields'] );
		return array(
			'kind'  => $matches ? 'all' : 'any',
			'rules' => array(),
		);
	}

	/**
	 * Prints saved layout nodes using only the current authorized model.
	 *
	 * @since 0.1.0
	 * @param array      $nodes Compiled saved layout nodes.
	 * @param array      $model Authorized model.
	 * @param string     $path Instance-relative row/layout identity.
	 * @param array|null $row Current structured row value.
	 */
	public function pcov_nodes( array $nodes, array $model, string $path = '', ?array $row = null ): void {
		foreach ( $nodes as $node ) {
			if ( 'field' === $node['kind'] ) {
				if ( isset( $model['fields'][ $node['field_id'] ] ) ) {
					$this->pcov_field( $model['fields'][ $node['field_id'] ], $model, $path, $row );
				}
			} elseif ( 'columns' === $node['kind'] ) {
				echo '<div class="pcov-form-columns">';
				foreach ( $node['columns'] as $column ) {
					echo '<div class="pcov-form-column pcov-form-width-' . esc_attr( (string) $column['width'] ) . '">';
					$this->pcov_nodes( $column['children'], $model, $path, $row );
					echo '</div>';
				}
				echo '</div>';
			} elseif ( 'section' === $node['kind'] ) {
				echo '<fieldset class="pcov-form-section" data-pcov-condition="' . esc_attr( (string) wp_json_encode( $node['condition'] ) ) . '"><legend>' . esc_html( $node['label'] ) . '</legend>';
				if ( '' !== ( $node['description'] ?? '' ) ) {
					echo '<p>' . esc_html( $node['description'] ) . '</p>';
				}
				$this->pcov_nodes( $node['children'], $model, $path, $row );
				echo '</fieldset>';
			} elseif ( 'label' === $node['kind'] ) {
				echo '<p class="pcov-form-label">' . esc_html( $node['text'] ) . '</p>';
			} elseif ( 'html' === $node['kind'] ) {
				echo '<div class="pcov-form-copy">' . wp_kses_post( $node['html'] ) . '</div>';
			} elseif ( isset( $this->pcov_adapters['layout'] ) ) {
				$this->pcov_adapter( 'layout', $node, $model, $path );
			} else {
				$this->pcov_unavailable( __( 'This form section is not available yet.', 'portalcove' ) );
			}
		}
	}

	/**
	 * Prints one real typed control through the owned escaped template.
	 *
	 * @since 0.1.0
	 * @param array      $field Current authorized field.
	 * @param array      $model Current model.
	 * @param string     $path Current row path.
	 * @param array|null $row Current row value.
	 */
	public function pcov_field( array $field, array $model, string $path = '', ?array $row = null ): void {
		$pcov_field = $field;
		$pcov_model = $model;
		$pcov_path  = $path;
		$pcov_value = null === $row ? ( $model['values'][ $field['id'] ] ?? null ) : ( $row['values'][ $field['id'] ] ?? null );
		if ( null !== $row && null === ( $row['row_id'] ?? null ) && ! array_key_exists( $field['id'], $row['values'] ?? array() ) && ! Pcov_FieldTypes::pcov_secret( $field ) && 'terms' !== $field['type'] ) {
			$default = ( new Pcov_Defaults() )->pcov_resolve( $field, $model['actor'], $model['target'] );
			if ( ! is_wp_error( $default ) && $default['exists'] ) {
				$pcov_value = $default['value']; }
		}
		$pcov_runtime = $this;
		require PCOV_PATH . 'public/forms/fields.php';
	}

	/**
	 * Prints an explicitly injected downstream control after its own authorization.
	 *
	 * @since 0.1.0
	 * @param string $name Fixed adapter name.
	 * @param array  $field Current field or allowlisted layout node.
	 * @param array  $model Current trusted model.
	 * @param string $path Current row path.
	 */
	public function pcov_adapter( string $name, array $field, array $model, string $path = '' ): void {
		if ( $model['preview_only'] || ! isset( $this->pcov_adapters[ $name ] ) ) {
			$this->pcov_unavailable( $model['preview_only'] ? __( 'This control is read-only in the preview.', 'portalcove' ) : __( 'This control is not available yet. Please try again after setup.', 'portalcove' ) );
			return;
		}
		$html = 'media' === $name ? ( $this->pcov_adapters[ $name ] )( $field, $model['values'][ $field['id'] ] ?? null, $model['form'], $model['target'], $model['actor'], $model['instance'] . $path ) : ( $this->pcov_adapters[ $name ] )( $field, $model, $path );
		if ( is_wp_error( $html ) || ! is_string( $html ) ) {
			$this->pcov_unavailable( __( 'This control cannot be used yet. Please try again after setup.', 'portalcove' ) );
			return;
		}
		echo wp_kses( $html, self::pcov_allowed_html() );
	}

	/**
	 * Prints a visible dependency refusal, never a fabricated completed control.
	 *
	 * @since 0.1.0
	 * @param string $message Safe translated customer message.
	 */
	public function pcov_unavailable( string $message ): void {
		echo '<p class="pcov-form-unavailable" data-pcov-unavailable="true" role="status">' . esc_html( $message ) . '</p>';
	}

	/**
	 * Returns safe markup accepted from finite owned renderer adapters.
	 *
	 * @since 0.1.0
	 * @return array Native KSES allowlist including actual form/media controls.
	 */
	public static function pcov_allowed_html(): array {
		$allowed    = wp_kses_allowed_html( 'post' );
		$attributes = array_fill_keys( array( 'id', 'class', 'name', 'type', 'value', 'title', 'disabled', 'readonly', 'required', 'checked', 'selected', 'multiple', 'accept', 'capture', 'min', 'max', 'step', 'rows', 'cols', 'width', 'height', 'role', 'tabindex', 'hidden', 'for', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-live', 'aria-invalid', 'aria-expanded', 'aria-controls', 'data-*' ), true );
		foreach ( array( 'div', 'span', 'p', 'section', 'label', 'fieldset', 'legend', 'input', 'button', 'select', 'option', 'textarea', 'canvas', 'output', 'progress' ) as $tag ) {
			$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? array(), $attributes );
		}
		return $allowed;
	}

	/**
	 * Enqueues only when an owned form is actually rendered.
	 *
	 * @since 0.1.0
	 * @param array $model Current authorized fields for editor asset selection.
	 */
	private function pcov_assets( array $model ): void {
		wp_enqueue_style( 'pcov-form-runtime', PCOV_URL . 'assets/css/pcov-form-runtime.css', array(), PCOV_VERSION );
		$editor = false;
		$media  = false;
		$qr     = false;
		foreach ( $model['fields'] as $field ) {
			if ( 'qr' === $field['type'] ) {
				$qr = true;
			}
			if ( true === $field['layout']['icon']['enabled'] ) {
				wp_enqueue_style( 'dashicons' ); }
			if ( in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) ) {
				$editor = true; }
			if ( in_array( $field['type'], array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature' ), true ) || ( in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) && true === ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) ) ) {
				$media = true;
			}
		}
		if ( $qr ) {
			wp_enqueue_script( 'pcov-qr', PCOV_URL . 'assets/js/pcov-qr.js', array(), PCOV_VERSION, true );
		}
		if ( $media && ! $model['preview_only'] ) {
			wp_enqueue_style( 'pcov-media', PCOV_URL . 'assets/css/pcov-media.css', array(), PCOV_VERSION );
			wp_enqueue_script( 'pcov-media', PCOV_URL . 'assets/js/pcov-media.js', array( 'wp-i18n' ), PCOV_VERSION, true );
			wp_set_script_translations( 'pcov-media', 'portalcove', PCOV_PATH . 'languages' );
		}
		wp_enqueue_script( 'pcov-form-runtime', PCOV_URL . 'assets/js/pcov-form-runtime.js', $media && ! $model['preview_only'] ? array( 'pcov-media' ) : array(), PCOV_VERSION, true );
		if ( $editor ) {
			wp_enqueue_editor(); }
	}

	/**
	 * Resolves a redirect only from the saved actual published local page.
	 *
	 * @since 0.1.0
	 * @param array $ui Current trusted UI settings.
	 * @return string|\WP_Error Actual local public URL, empty when not selected.
	 */
	public function pcov_success_redirect( array $ui ): string|\WP_Error {
		if ( 'redirect' !== ( $ui['success_action'] ?? 'retain' ) ) {
			return ''; }
		$id   = $ui['success_redirect_page_id'] ?? null;
		$page = is_int( $id ) && 0 < $id ? get_post( $id ) : null;
		if ( ! $page instanceof \WP_Post || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
			return self::pcov_error( 'pcov_form_redirect', __( 'This form needs a valid confirmation page before it can be used.', 'portalcove' ), 503 ); }
		$url   = get_permalink( $id );
		$home  = wp_parse_url( home_url( '/' ) );
		$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
		if ( ! is_array( $parts ) || ! is_array( $home ) || array_intersect( array_keys( $parts ), array( 'user', 'pass' ) ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || ( $parts['scheme'] ?? null ) !== ( $home['scheme'] ?? null ) || ( $parts['host'] ?? null ) !== ( $home['host'] ?? null ) || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) ) {
			return self::pcov_error( 'pcov_form_redirect', __( 'This form needs a valid local confirmation page.', 'portalcove' ), 503 ); }
		return $url;
	}

	/**
	 * Prints the saved ordinary field label and optional local WordPress icon.
	 *
	 * @since 0.1.0
	 * @param array $field Current saved field.
	 */
	public function pcov_label( array $field ): void {
		$icon = $field['layout']['icon'];
		$show = true === $icon['enabled'] && 1 === preg_match( '/^dashicons-[a-z0-9-]+$/D', $icon['name'] );
		if ( $show && 'before' === $icon['position'] ) {
			echo '<span class="pcov-form-icon dashicons ' . esc_attr( $icon['name'] ) . '" aria-hidden="true"></span> '; }
		echo esc_html( $field['label'] );
		if ( $show && 'after' === $icon['position'] ) {
			echo ' <span class="pcov-form-icon dashicons ' . esc_attr( $icon['name'] ) . '" aria-hidden="true"></span>'; }
		if ( $field['required'] ) {
			echo ' <span class="pcov-form-required" aria-hidden="true">*</span><span class="screen-reader-text">' . esc_html__( 'Required', 'portalcove' ) . '</span>'; }
	}

	/**
	 * Delegates actual server progress saving through the configured dependency.
	 *
	 * @since 0.1.0
	 * @param array  $actor Root-resolved current actor.
	 * @param int    $form_id Current saved form ID.
	 * @param int    $form_revision Expected current form revision.
	 * @param array  $target Current server-resolved target.
	 * @param array  $input Typed unfinished FieldInput.
	 * @param string $placement Trusted placement identity.
	 * @param int    $step Current zero-based step.
	 * @param bool   $remember Explicit longer-retention opt-in.
	 * @return array|\WP_Error Actual stored receipt or safe unavailable result.
	 */
	public function pcov_save_progress( array $actor, int $form_id, int $form_revision, array $target, array $input, string $placement, int $step = 0, bool $remember = false ): array|\WP_Error {
		return null === $this->pcov_progress ? self::pcov_error( 'pcov_progress_unavailable', __( 'Unfinished progress is not available yet.', 'portalcove' ), 503 ) : $this->pcov_progress->pcov_save( $actor, $form_id, $form_revision, $target, $input, $placement, $step, $remember );
	}

	/**
	 * Delegates actual current-policy progress loading.
	 *
	 * @since 0.1.0
	 * @param array  $actor Root-resolved current actor.
	 * @param int    $form_id Current saved form ID.
	 * @param int    $form_revision Expected current saved revision.
	 * @param array  $target Current server target.
	 * @param string $placement Trusted placement identity.
	 * @return array|null|\WP_Error Current stored snapshot, absence or safe refusal.
	 */
	public function pcov_load_progress( array $actor, int $form_id, int $form_revision, array $target, string $placement ): array|null|\WP_Error {
		return null === $this->pcov_progress ? self::pcov_error( 'pcov_progress_unavailable', __( 'Unfinished progress is not available yet.', 'portalcove' ), 503 ) : $this->pcov_progress->pcov_load( $actor, $form_id, $form_revision, $target, $placement );
	}

	/**
	 * Delegates pure server preview through the current validator.
	 *
	 * @since 0.1.0
	 * @param array $actor Root-resolved current actor.
	 * @param int   $form_id Current saved form ID.
	 * @param int   $form_revision Expected current saved revision.
	 * @param array $target Current server target.
	 * @param array $input Typed unsaved FieldInput.
	 * @return array|\WP_Error Safe sanitized preview or precise refusal.
	 */
	public function pcov_preview_input( array $actor, int $form_id, int $form_revision, array $target, array $input ): array|\WP_Error {
		return null === $this->pcov_preview ? self::pcov_error( 'pcov_preview_unavailable', __( 'Preview is not available yet.', 'portalcove' ), 503 ) : $this->pcov_preview->pcov_preview( $actor, $form_id, $form_revision, $target, $input );
	}

	/**
	 * Resolves bounded presentation defaults already used by typed validation.
	 *
	 * @since 0.1.0
	 * @param array $field Current trusted field.
	 * @return array Current type options with harmless control defaults.
	 */
	public function pcov_control_options( array $field ): array {
		$defaults = array(
			'repeat'         => array(
				'min_rows' => 0,
				'max_rows' => 100,
			),
			'table'          => array(
				'min_rows' => 0,
				'max_rows' => 100,
			),
			'terms'          => array(
				'text'     => '',
				'link_url' => '',
				'revision' => '',
			),
			'address'        => array(
				'parts'           => array( 'line1', 'line2', 'city', 'state', 'postal_code', 'country' ),
				'required_parts'  => array(),
				'country_allow'   => array(),
				'country_deny'    => array(),
				'default_country' => '',
			),
			'map'            => array(
				'manual_allowed' => true,
				'display_map'    => true,
			),
			'qr'             => array( 'payload_type' => 'text' ),
			'embed'          => array( 'mode' => 'link' ),
			'pricing_choice' => array(
				'price_options' => array(),
				'selection'     => 'one',
			),
			'time'           => array(
				'seconds'          => false,
				'interval_minutes' => 1,
			),
			'rich_text'      => array(
				'editor_mode'    => 'plain',
				'media_controls' => false,
			),
			'teeny'          => array(
				'editor_mode'    => 'teeny',
				'media_controls' => false,
			),
			'color'          => array(
				'palette'      => array(),
				'allow_custom' => true,
			),
		);
		return array_replace( $defaults[ $field['type'] ] ?? array(), $field['options'][ $field['type'] ] ?? array() );
	}

	/**
	 * Exposes only nonsecret control configuration required by the owned client.
	 *
	 * @since 0.1.0
	 * @param array $field Current authorized field.
	 * @return array Finite presentation and validation hints; never authority.
	 */
	public function pcov_client_field( array $field ): array {
		$options = $this->pcov_control_options( $field );
		if ( in_array( $field['type'], array( 'repeat', 'table' ), true ) ) {
			$options['child_ids'] = array_column( $options[ 'repeat' === $field['type'] ? 'children' : 'columns' ], 'id' );
			unset( $options['children'], $options['columns'] );
		}
		return array(
			'id'        => $field['id'],
			'type'      => $field['type'],
			'required'  => $field['required'],
			'read_only' => $field['read_only'],
			'condition' => $field['condition'],
			'options'   => $options,
		);
	}

	/**
	 * Prints bounded native input constraints without raw attribute fragments.
	 *
	 * @since 0.1.0
	 * @param string $type Control type.
	 * @param array  $options Trusted type options.
	 */
	public function pcov_constraints( string $type, array $options ): void {
		foreach ( array(
			'min_length' => 'minlength',
			'max_length' => 'maxlength',
			'min'        => 'min',
			'max'        => 'max',
			'step'       => 'step',
			'min_date'   => 'min',
			'max_date'   => 'max',
			'min_time'   => 'min',
			'max_time'   => 'max',
		) as $key => $attribute ) {
			if ( isset( $options[ $key ] ) && ( is_string( $options[ $key ] ) || is_int( $options[ $key ] ) ) ) {
				echo ' ' . esc_attr( $attribute ) . '="' . esc_attr( (string) $options[ $key ] ) . '"';
			}
		}
		if ( 'rating' === $type || 'pricing_quantity' === $type ) {
			echo ' step="1"';
		} elseif ( 'time' === $type ) {
			echo ' step="' . esc_attr( (string) ( $options['seconds'] ? 1 : 60 * $options['interval_minutes'] ) ) . '"';
		}
	}

	/**
	 * Returns a familiar label for one finite structured input member.
	 *
	 * @since 0.1.0
	 * @param string $part Finite typed member name.
	 * @return string Translated label.
	 */
	public function pcov_part_label( string $part ): string {
		$labels = array(
			'line1'          => __( 'Address line 1', 'portalcove' ),
			'line2'          => __( 'Address line 2', 'portalcove' ),
			'city'           => __( 'City', 'portalcove' ),
			'state'          => __( 'State or province', 'portalcove' ),
			'postal_code'    => __( 'Postal code', 'portalcove' ),
			'country'        => __( 'Country', 'portalcove' ),
			'text'           => __( 'Text', 'portalcove' ),
			'url'            => __( 'URL', 'portalcove' ),
			'name'           => __( 'Name', 'portalcove' ),
			'phone'          => __( 'Phone', 'portalcove' ),
			'email'          => __( 'Email', 'portalcove' ),
			'organization'   => __( 'Organization', 'portalcove' ),
			'body'           => __( 'Message', 'portalcove' ),
			'summary'        => __( 'Event title', 'portalcove' ),
			'start'          => __( 'Start', 'portalcove' ),
			'end'            => __( 'End', 'portalcove' ),
			'timezone'       => __( 'Time zone', 'portalcove' ),
			'ssid'           => __( 'Network name', 'portalcove' ),
			'authentication' => __( 'Security', 'portalcove' ),
			'password'       => __( 'Network password', 'portalcove' ),
			'hidden'         => __( 'Hidden network', 'portalcove' ),
		);
		return $labels[ $part ] ?? __( 'Value', 'portalcove' );
	}

	/**
	 * Prints real locally available ICU country choices with saved restrictions.
	 *
	 * @since 0.1.0
	 * @param string $id Unique control ID.
	 * @param mixed  $value Current typed country.
	 * @param array  $options Current allowed/denied countries.
	 * @param bool   $disabled Read-only context.
	 * @param string $part Optional address member.
	 */
	public function pcov_country( string $id, mixed $value, array $options, bool $disabled, string $part = '' ): void {
		$bundle    = class_exists( '\ResourceBundle' ) ? \ResourceBundle::create( 'en', 'ICUDATA-region' ) : null;
		$countries = null === $bundle ? null : $bundle->get( 'Countries' );
		if ( null === $countries ) {
			$this->pcov_unavailable( __( 'Country choices are temporarily unavailable.', 'portalcove' ) );
			return;
		}
		echo '<select id="' . esc_attr( $id ) . '" data-pcov-input="true" data-pcov-part="' . esc_attr( $part ) . '" ' . disabled( $disabled, true, false ) . '><option value="">' . esc_html__( 'Choose a country', 'portalcove' ) . '</option>';
		foreach ( $countries as $code => $label ) {
			if ( 1 !== preg_match( '/^[A-Z]{2}$/D', (string) $code ) || ! is_string( $label ) || ( array() !== ( $options['country_allow'] ?? $options['allow'] ?? array() ) && ! in_array( $code, $options['country_allow'] ?? $options['allow'], true ) ) || in_array( $code, $options['country_deny'] ?? $options['deny'] ?? array(), true ) ) {
				continue;
			}
			echo '<option value="' . esc_attr( $code ) . '" ' . selected( $value, $code, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Prints selected typed QR payload members without generating an algorithm.
	 *
	 * @since 0.1.0
	 * @param array  $field Current trusted QR field.
	 * @param array  $value Current authorized value with secret password removed.
	 * @param string $id Unique control ID.
	 * @param bool   $disabled Read-only context.
	 */
	public function pcov_qr_inputs( array $field, array $value, string $id, bool $disabled ): void {
		$type    = $field['options']['qr']['payload_type'] ?? 'text';
		$members = array(
			'text'     => array( 'text' ),
			'url'      => array( 'url' ),
			'contact'  => array( 'name', 'phone', 'email', 'organization', 'url' ),
			'sms'      => array( 'phone', 'body' ),
			'calendar' => array( 'summary', 'start', 'end', 'timezone' ),
			'wifi'     => array( 'ssid', 'authentication', 'password', 'hidden' ),
		);
		foreach ( $members[ $type ] as $member ) {
			echo '<label for="' . esc_attr( $id . '-' . $member ) . '">' . esc_html( $this->pcov_part_label( $member ) ) . '</label>';
			if ( 'authentication' === $member ) {
				echo '<select id="' . esc_attr( $id . '-' . $member ) . '" data-pcov-part="authentication" ' . disabled( $disabled, true, false ) . '>';
				foreach ( array( 'WPA', 'WEP', 'nopass' ) as $security ) {
					echo '<option value="' . esc_attr( $security ) . '" ' . selected( $value[ $member ] ?? 'WPA', $security, false ) . '>' . esc_html( 'nopass' === $security ? __( 'No password', 'portalcove' ) : $security ) . '</option>';
				}
				echo '</select>';
			} else {
				$input_type = 'hidden' === $member ? 'checkbox' : ( 'password' === $member ? 'password' : ( in_array( $member, array( 'start', 'end' ), true ) ? 'datetime-local' : ( in_array( $member, array( 'email', 'url' ), true ) ? $member : 'text' ) ) );
				echo '<input id="' . esc_attr( $id . '-' . $member ) . '" type="' . esc_attr( $input_type ) . '" data-pcov-part="' . esc_attr( $member ) . '" value="' . esc_attr( 'password' === $member || is_bool( $value[ $member ] ?? null ) ? '' : ( $value[ $member ] ?? '' ) ) . '" ' . checked( 'hidden' === $member && true === ( $value[ $member ] ?? false ), true, false ) . ' ' . disabled( $disabled, true, false ) . ' autocomplete="off">';
			}
		}
	}

	/**
	 * Records explicit final agreements after the root's actor-bound content call.
	 *
	 * This internal method accepts the actual server result, never request data as
	 * a result or actor. The root retains the same authenticated actor and original
	 * final input across content retries. A completed content retry can repair a
	 * missing agreement without replaying the content mutation.
	 *
	 * @since 0.1.0
	 * @param array $actor Root-resolved current member actor used for the command.
	 * @param int   $form_id Actual submitted form ID.
	 * @param int   $form_revision Actual submitted saved revision.
	 * @param array $input Original final FieldInput; only explicit true is recorded.
	 * @param array $result Actual successful server content OperationResult.
	 * @return array|\WP_Error Verified agreement receipt or truthful retryable failure.
	 */
	public function pcov_record_agreements( array $actor, int $form_id, int $form_revision, array $input, array $result ): array|\WP_Error {
		if ( 'guest' === ( $actor['kind'] ?? null ) ) {
			return $this->pcov_record_guest_agreements( $actor, $form_id, $form_revision, $result );
		}
		$form = $this->pcov_forms->pcov_load( $form_id, $form_revision );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$agreements = array();
		$compiled   = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}
		$agreements = $this->pcov_agreements( $form['schema']['fields'], $input['values'] ?? array() );
		if ( is_wp_error( $agreements ) ) {
			return $agreements; }
		if ( array() === $agreements ) {
			return array( 'recorded' => false );
		}
		$current = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $current ) || 'user' !== ( $actor['kind'] ?? null ) || ( $current['key'] ?? null ) !== ( $actor['key'] ?? null ) || ( $current['user_id'] ?? null ) !== ( $actor['user_id'] ?? null ) || null === $this->pcov_operations || ! is_string( $result['operation_id'] ?? null ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $result['operation_id'] ) || ( $result['data']['form_id'] ?? null ) !== $form_id || ! is_array( $result['resource'] ?? null ) ) {
			return self::pcov_error( 'pcov_agreement_context', __( 'Your agreement could not be recorded. Keep this page open and try again.', 'portalcove' ), 409 );
		}
		$receipt = $this->pcov_operations->pcov_read_operation( $result['operation_id'] );
		if ( is_wp_error( $receipt ) || ! is_array( $receipt ) || 'completed' !== $receipt['state'] || ( $receipt['result'] ?? null ) !== $result || ( $receipt['resource'] ?? null ) !== $result['resource'] ) {
			return self::pcov_error( 'pcov_agreement_pending', __( 'Your submission needs confirmation before the agreement can be recorded. Try again.', 'portalcove' ), 409 );
		}
		$agreement_context = $this->pcov_agreement_context( $actor, $form, $compiled, $input, $result );
		if ( is_wp_error( $agreement_context ) ) {
			return $agreement_context; }
		$agreements = $this->pcov_agreements( $form['schema']['fields'], $input['values'] ?? array(), '', $agreement_context );
		if ( is_wp_error( $agreements ) ) {
			return $agreements; }
		$record   = array(
			'operation_id'  => $result['operation_id'],
			'actor_key'     => $actor['key'],
			'user_id'       => $actor['user_id'],
			'form_id'       => $form_id,
			'form_revision' => $form_revision,
			'resource'      => $result['resource'],
			'agreements'    => $agreements,
		);
		$key      = 'pcov_agreement_' . $result['operation_id'];
		$existing = get_option( $key, null );
		if ( null !== $existing ) {
			$compare = is_array( $existing ) ? $existing : array();
			unset( $compare['accepted_at'] );
			return $compare === $record ? $existing : self::pcov_error( 'pcov_agreement_conflict', __( 'This agreement does not match the completed submission.', 'portalcove' ), 409 );
		}
		$record['accepted_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
		add_option( $key, $record, '', false );
		$stored = get_option( $key, null );
		if ( $record === $stored ) {
			return $record;
		}
		if ( is_array( $stored ) ) {
			$compare = $stored;
			unset( $compare['accepted_at'] );
			$expected = $record;
			unset( $expected['accepted_at'] );
			if ( $compare === $expected ) {
				return $stored;
			}
		}
		return new \WP_Error(
			'pcov_agreement_storage',
			__( 'Your submission was saved, but your agreement was not confirmed. Try again without closing this page.', 'portalcove' ),
			array(
				'status'       => 503,
				'retryable'    => true,
				'operation_id' => $result['operation_id'],
			)
		);
	}


	/**
	 * Reads the original accepted guest agreement without reopening a submitted scope.
	 *
	 * @since 0.1.0
	 * @param array $result Actual completed native command result, never raw posted consent.
	 * @return array|\WP_Error Original receipt, no-selected-terms acknowledgement, or refusal.
	 */
	public function pcov_read_guest_agreements( array $result ): array|\WP_Error {
		$record = $this->pcov_guest_agreement_record( $result );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( array() === $record['agreements'] ) {
			return array( 'recorded' => false );
		}
		$stored  = get_option( 'pcov_agreement_' . $record['operation_id'], null );
		$compare = is_array( $stored ) ? $stored : array();
		unset( $compare['accepted_at'] );
		return $compare === $record && is_string( $stored['accepted_at'] ?? null ) ? $stored : self::pcov_error( 'pcov_agreement_pending', __( 'The original agreement receipt needs confirmation. Keep this page open.', 'portalcove' ), 409 );
	}

	/**
	 * Persists only immutable validated Terms facts before the current scope closes.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual currently issued guest actor.
	 * @param int   $form_id Current saved form ID.
	 * @param int   $form_revision Current saved form revision.
	 * @param array $result Exact completed command result.
	 * @return array|\WP_Error Accepted receipt or safe refusal.
	 */
	private function pcov_record_guest_agreements( array $actor, int $form_id, int $form_revision, array $result ): array|\WP_Error {
		$record = $this->pcov_guest_agreement_record( $result );
		$fresh  = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $record ) || is_wp_error( $fresh ) ) {
			return is_wp_error( $record ) ? $record : $fresh;
		}
		$scope = $fresh['scope'] ?? null;
		if ( 0 !== get_current_user_id() || 'guest' !== ( $actor['kind'] ?? null ) || ( $actor['key'] ?? null ) !== $record['actor_key'] || ( $actor['authority_id'] ?? null ) !== $record['guest_scope_id'] || $form_id !== $record['form_id'] || $form_revision !== $record['form_revision'] || ! is_array( $scope ) || 'open' !== $scope['state'] || $scope['id'] !== $record['guest_scope_id'] || $scope['form_id'] !== $form_id || $scope['form_revision'] !== $form_revision || $scope['draft_id'] !== $record['resource']['id'] ) {
			return self::pcov_error( 'pcov_agreement_context', __( 'This agreement does not belong to your current guest submission.', 'portalcove' ), 403 );
		}
		if ( array() === $record['agreements'] ) {
			return array( 'recorded' => false );
		}
		$key    = 'pcov_agreement_' . $record['operation_id'];
		$stored = get_option( $key, null );
		if ( null !== $stored ) {
			return $this->pcov_read_guest_agreements( $result );
		}
		$accepted                = $record;
		$accepted['accepted_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
		add_option( $key, $accepted, '', false );
		$stored = $this->pcov_read_guest_agreements( $result );
		if ( ! is_wp_error( $stored ) ) {
			return $stored;
		}
		return new \WP_Error(
			'pcov_agreement_storage',
			__( 'Your submission was saved, but its agreement receipt needs confirmation. Retry without closing this page.', 'portalcove' ),
			array(
				'status'       => 503,
				'retryable'    => true,
				'operation_id' => $record['operation_id'],
			)
		);
	}

	/**
	 * Verifies the exact completed immutable source and its current native provenance.
	 *
	 * @since 0.1.0
	 * @param array $result Actual completed command result.
	 * @return array|\WP_Error Canonical nonsecret receipt facts without an acceptance time.
	 */
	private function pcov_guest_agreement_record( array $result ): array|\WP_Error {
		$facts = $result['data']['guest_agreement'] ?? null;
		$keys  = array( 'version', 'actor_key', 'scope_id', 'form_id', 'form_revision', 'operation_id', 'resource', 'agreements' );
		if ( null === $this->pcov_operations || ! is_array( $facts ) || array_diff( array_keys( $facts ), $keys ) || array_diff( $keys, array_keys( $facts ) ) || 1 !== $facts['version'] || ! is_int( $facts['scope_id'] ) || 1 > $facts['scope_id'] || 'g:' . $facts['scope_id'] !== $facts['actor_key'] || ! is_int( $facts['form_id'] ) || 1 > $facts['form_id'] || ! is_int( $facts['form_revision'] ) || 1 > $facts['form_revision'] || ! is_string( $facts['operation_id'] ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $facts['operation_id'] ) || ( $result['operation_id'] ?? null ) !== $facts['operation_id'] || ( $result['data']['form_id'] ?? null ) !== $facts['form_id'] || ! is_array( $facts['resource'] ) || ( $result['resource'] ?? null ) !== $facts['resource'] || 'post' !== ( $facts['resource']['kind'] ?? null ) || ! is_int( $facts['resource']['id'] ?? null ) || 1 > $facts['resource']['id'] || ! is_array( $facts['agreements'] ) || ! array_is_list( $facts['agreements'] ) || ! in_array( $result['effect'] ?? null, array( 'created', 'updated', 'pending' ), true ) ) {
			return self::pcov_error( 'pcov_agreement_context', __( 'The guest agreement source could not be confirmed.', 'portalcove' ), 403 );
		}
		$receipt = $this->pcov_operations->pcov_read_operation( $facts['operation_id'] );
		if ( is_wp_error( $receipt ) || ! is_array( $receipt ) || 'completed' !== $receipt['state'] || ( $receipt['result'] ?? null ) !== $result || ( $receipt['resource'] ?? null ) !== $facts['resource'] ) {
			return self::pcov_error( 'pcov_agreement_pending', __( 'The original submission must be confirmed before its agreement can be recorded.', 'portalcove' ), 409 );
		}
		$form = $this->pcov_forms->pcov_load( $facts['form_id'], $facts['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$post = get_post( $facts['resource']['id'] );
		if ( 'enabled' !== $form['status'] || true !== ( $form['workflow']['guest_enabled'] ?? false ) || 'post' !== $form['target']['kind'] || ! $post instanceof \WP_Post || $post->post_type !== $form['target']['type'] || ( $form['workflow']['owner_user_id'] ?? null ) !== (int) $post->post_author || (int) get_post_meta( $post->ID, '_pcov_guest_scope_id', true ) !== $facts['scope_id'] || (int) get_post_meta( $post->ID, '_pcov_form_id', true ) !== $facts['form_id'] || (int) get_post_meta( $post->ID, '_pcov_guest_form_revision', true ) !== $facts['form_revision'] || '1' !== get_post_meta( $post->ID, '_pcov_accepted', true ) ) {
			return self::pcov_error( 'pcov_agreement_context', __( 'The agreement does not match this guest submission.', 'portalcove' ), 403 );
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}
		$seen = array();
		foreach ( $facts['agreements'] as $agreement ) {
			$agreement_keys = array( 'field_id', 'path', 'terms_revision', 'text_digest', 'link_url' );
			$field          = is_array( $agreement ) && is_string( $agreement['field_id'] ?? null ) ? ( $compiled['fields'][ $agreement['field_id'] ] ?? null ) : null;
			if ( ! is_array( $agreement ) || array_diff( array_keys( $agreement ), $agreement_keys ) || array_diff( $agreement_keys, array_keys( $agreement ) ) || ! is_array( $field ) || 'terms' !== $field['type'] || true !== $field['required'] || $field['hidden'] || $field['read_only'] || ! is_string( $agreement['path'] ) || strlen( $agreement['path'] ) > 4096 || 1 !== preg_match( '~^/values/f_[a-z][a-z0-9_]{0,58}(?:/[0-9]{1,5}/values/f_[a-z][a-z0-9_]{0,58})*$~D', $agreement['path'] ) || isset( $seen[ $agreement['path'] ] ) || $agreement['terms_revision'] !== $field['options']['terms']['revision'] || hash( 'sha256', $field['options']['terms']['text'] ) !== $agreement['text_digest'] || $agreement['link_url'] !== $field['options']['terms']['link_url'] ) {
				return self::pcov_error( 'pcov_agreement_changed', __( 'The original terms could not be matched to this submission.', 'portalcove' ), 409 );
			}
			$seen[ $agreement['path'] ] = true;
		}
		return array(
			'operation_id'   => $facts['operation_id'],
			'actor_key'      => $facts['actor_key'],
			'user_id'        => null,
			'guest_scope_id' => $facts['scope_id'],
			'form_id'        => $facts['form_id'],
			'form_revision'  => $facts['form_revision'],
			'resource'       => $facts['resource'],
			'agreements'     => $facts['agreements'],
		);
	}

	/**
	 * Rechecks current original-action permission and conditional agreement scope.
	 *
	 * @since 0.1.0
	 * @param array $actor Current command actor.
	 * @param array $form Current saved revision.
	 * @param array $compiled Current dependency map.
	 * @param array $input Original successful final input.
	 * @param array $result Exact completed content result.
	 * @return array|\WP_Error Fresh allowed/applicable field facts.
	 */
	private function pcov_agreement_context( array $actor, array $form, array $compiled, array $input, array $result ): array|\WP_Error {
		$resource = $result['resource'];
		if ( 'enabled' !== $form['status'] || 'post' !== $form['target']['kind'] || 'post' !== ( $resource['kind'] ?? null ) || ! is_int( $resource['id'] ?? null ) || 1 > $resource['id'] || ! in_array( $result['effect'] ?? null, array( 'created', 'updated' ), true ) ) {
			return self::pcov_error( 'pcov_agreement_context', __( 'This agreement cannot be recorded for this submission.', 'portalcove' ), 403 );
		}
		$created = 'created' === $result['effect'];
		$target  = array(
			'kind'     => 'post',
			'id'       => $created ? null : $resource['id'],
			'type'     => $form['target']['type'],
			'revision' => null,
		);
		if ( ! $created ) {
			$revision = $this->pcov_definitions->pcov_object_revision( 'post', $resource['id'] );
			if ( is_wp_error( $revision ) ) {
				return $revision; }
			$target['revision'] = $revision;
		}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$created ? 'pcov_content_create' : 'pcov_content_edit',
			$target,
			array(
				'form'      => $form,
				'mode'      => 'final',
				'field_ids' => array_keys( $compiled['fields'] ),
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		if ( ( $decision['form_revision'] ?? null ) !== $form['revision'] || ! is_array( $decision['allowed_fields'] ?? null ) ) {
			return self::pcov_error( 'pcov_agreement_scope', __( 'Your access to these terms changed. Reload before continuing.', 'portalcove' ), 409 );
		}
		$baseline = array();
		if ( ! $created ) {
			$read = $this->pcov_content->pcov_read(
				$actor,
				$target,
				array(
					'form'          => $form,
					'form_id'       => $form['form_id'],
					'form_revision' => $form['revision'],
					'field_context' => 'post_edit',
				)
			);
			if ( ! is_wp_error( $read ) ) {
				$baseline = $read['values']; }
		} else {
			foreach ( $compiled['roots'] as $id ) {
				$default = ( new Pcov_Defaults() )->pcov_resolve( $compiled['fields'][ $id ], $actor, $target );
				if ( is_wp_error( $default ) ) {
					return $default; }
				if ( $default['exists'] ) {
					$baseline[ $id ] = $default['value']; }
			}
		}
		$effective = array_replace( $baseline, $input['values'] ?? array() );
		foreach ( $input['clear_fields'] ?? array() as $id ) {
			unset( $effective[ $id ] ); }
		$available = array();
		foreach ( $compiled['order'] as $id ) {
			if ( null !== $compiled['parents'][ $id ] ) {
				continue; }
			$field = $compiled['fields'][ $id ];
			if ( is_string( $effective[ $id ] ?? null ) && true === ( $field['options'][ $field['type'] ]['trim'] ?? false ) ) {
				$effective[ $id ] = trim( $effective[ $id ] ); }
			$eligible = in_array( $id, $decision['allowed_fields'], true ) && Pcov_Applicability::pcov_visible( $field, $actor, Pcov_Applicability::pcov_context( $actor, $target ) );
			foreach ( array_merge( $compiled['ancestors'][ $id ] ?? array(), array( $field['condition'] ) ) as $condition ) {
				$eligible = $eligible && Pcov_Applicability::pcov_evaluate( $condition, $effective, $available, $compiled['fields'] ); }
			if ( $eligible ) {
				$available[ $id ] = true;
			} else {
				unset( $effective[ $id ] ); }
		}
		return array(
			'actor'     => $actor,
			'target'    => $target,
			'compiled'  => $compiled,
			'allowed'   => $decision['allowed_fields'],
			'effective' => $effective,
			'available' => $available,
			'baseline'  => $baseline,
		);
	}
	/**
	 * Collects explicit terms snapshots only within fresh authorized applicability.
	 *
	 * @since 0.1.0
	 * @param array  $fields Current trusted fields in this root or row.
	 * @param array  $values Original successful final values.
	 * @param string $path Original typed row path.
	 * @param array  $context Optional current internal policy/condition facts.
	 * @return array|\WP_Error Immutable snapshots or a current-access conflict.
	 */
	private function pcov_agreements( array $fields, array $values, string $path = '', array $context = array() ): array|\WP_Error {
		$records       = array();
		$map           = array_column( $fields, null, 'id' );
		$order         = isset( $context['compiled'] ) ? array_values( array_intersect( $context['compiled']['order'], array_keys( $map ) ) ) : array_keys( $map );
		$row_available = array();
		foreach ( $order as $id ) {
			$field    = $map[ $id ];
			$eligible = true;
			if ( isset( $context['actor'] ) ) {
				$eligible = '' === $path ? isset( $context['available'][ $id ] ) : ( ( $context['parent_eligible'] ?? false ) && in_array( $id, $context['allowed'], true ) && Pcov_Applicability::pcov_visible( $field, $context['actor'], Pcov_Applicability::pcov_context( $context['actor'], $context['target'] ) ) && Pcov_Applicability::pcov_evaluate( $field['condition'], $context['effective'], $context['available'], $context['compiled']['fields'], $context['row_values'], $row_available ) );
				if ( $eligible ) {
					$row_available[ $id ] = true; }
			}
			if ( 'terms' === $field['type'] && true === ( $values[ $id ] ?? null ) ) {
				if ( ! $eligible || $field['read_only'] || $field['hidden'] ) {
					return self::pcov_error( 'pcov_agreement_changed', __( 'The terms available to you changed. Reload before confirming your agreement.', 'portalcove' ), 409 ); }
				$options   = $this->pcov_control_options( $field );
				$records[] = array(
					'field_id'       => $id,
					'path'           => $path . '/values/' . $id,
					'terms_revision' => $options['revision'],
					'text_digest'    => hash( 'sha256', $options['text'] ),
					'link_url'       => $options['link_url'],
				);
			} elseif ( in_array( $field['type'], array( 'repeat', 'table' ), true ) && is_array( $values[ $id ] ?? null ) ) {
				$options = $field['options'][ $field['type'] ];
				foreach ( $values[ $id ] as $index => $row ) {
					$next = $context;
					if ( isset( $context['actor'] ) ) {
						$next['parent_eligible'] = $eligible;
						$row_baseline            = array();
						if ( null !== ( $row['row_id'] ?? null ) ) {
							foreach ( $context['baseline'][ $id ] ?? array() as $saved_row ) {
								if ( isset( $saved_row['row_id'] ) && $saved_row['row_id'] === $row['row_id'] ) {
									$row_baseline = $saved_row['values'] ?? array();
									break; }
							}
						} else {
							foreach ( $options[ 'repeat' === $field['type'] ? 'children' : 'columns' ] as $child ) {
								$default = ( new Pcov_Defaults() )->pcov_resolve( $child, $context['actor'], $context['target'] );
								if ( is_wp_error( $default ) ) {
									return $default; }
								if ( $default['exists'] ) {
									$row_baseline[ $child['id'] ] = $default['value']; }
							}
						}
						$next['row_values'] = array_replace( $row_baseline, $row['values'] ?? array() );
						foreach ( $row['clear_fields'] ?? array() as $clear ) {
							unset( $next['row_values'][ $clear ] ); }
					}
					$nested = $this->pcov_agreements( $options[ 'repeat' === $field['type'] ? 'children' : 'columns' ], $row['values'] ?? array(), $path . '/values/' . $id . '/' . $index, $next );
					if ( is_wp_error( $nested ) ) {
						return $nested; }
					$records = array_merge( $records, $nested );
				}
			}
		}
		return $records;
	}

	/**
	 * Creates a safe fixed form error.
	 *
	 * @since 0.1.0
	 * @param string $code Stable code.
	 * @param string $message Customer message.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe refusal.
	 */
	private static function pcov_error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
