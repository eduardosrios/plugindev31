<?php
/**
 * Saved content-panel composition and bounded inline editing authority.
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
 * Connects current saved destinations to the released content and form services.
 *
 * @since 0.1.0
 */
final class Pcov_ContentModule {
	/**
	 * Fixed service dependencies in constructor order.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current request actor issuer.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current object policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current saved form compiler.
	 *
	 * @var Pcov_WordPressFormService
	 */
	private Pcov_WordPressFormService $pcov_forms;
	/**
	 * Actual native content commands and indexed reads.
	 *
	 * @var Pcov_WordPressContentService
	 */
	private Pcov_WordPressContentService $pcov_content;
	/**
	 * Actual workflow evaluator.
	 *
	 * @var Pcov_WorkflowRules
	 */
	private Pcov_WorkflowRules $pcov_workflow;
	/**
	 * Actual typed-control renderer.
	 *
	 * @var Pcov_FormRuntime
	 */
	private Pcov_FormRuntime $pcov_runtime;
	/**
	 * Shared durable command repository.
	 *
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Native connection used by the existing preference service.
	 *
	 * @var \wpdb
	 */
	private \wpdb $pcov_db;
	/**
	 * Actual containing portal URL reader.
	 *
	 * @var \Closure
	 */
	private \Closure $pcov_page_url;
	/**
	 * Optional authorized selected image/payment facts reader.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_details;
	/**
	 * Late-wired navigation avoids a renderer-registration constructor cycle.
	 *
	 * @var Pcov_Navigation|null
	 */
	private ?Pcov_Navigation $pcov_navigation = null;
	/**
	 * Fixed current content-edit protection adapter reader.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_challenge_adapter;

	/**
	 * Binds actual source services without registering routes or changing storage.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository    $definitions Protected saved definitions.
	 * @param Pcov_ActorResolver           $actors Current member actor issuer.
	 * @param Pcov_Policy                  $policy Fresh object authority.
	 * @param Pcov_WordPressFormService    $forms Actual saved schema compiler.
	 * @param Pcov_WordPressContentService $content Actual native content service.
	 * @param Pcov_WorkflowRules           $workflow Actual transition evaluator.
	 * @param Pcov_FormRuntime             $runtime Actual typed form renderer.
	 * @param Pcov_OperationRepository     $operations Shared durable operation repository.
	 * @param \wpdb                        $database Existing verified native connection.
	 * @param callable                     $page_url Reader(dashboard ID, panel ID) returning its real local portal URL.
	 * @param callable|null                $details Optional selected image/payment facts reader.
	 * @param callable|null                $challenge_adapter Current content_edit adapter reader; explicit null result means disabled.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_WordPressFormService $forms, Pcov_WordPressContentService $content, Pcov_WorkflowRules $workflow, Pcov_FormRuntime $runtime, Pcov_OperationRepository $operations, \wpdb $database, callable $page_url, ?callable $details = null, ?callable $challenge_adapter = null ) {
		$this->pcov_definitions       = $definitions;
		$this->pcov_actors            = $actors;
		$this->pcov_policy            = $policy;
		$this->pcov_forms             = $forms;
		$this->pcov_content           = $content;
		$this->pcov_workflow          = $workflow;
		$this->pcov_runtime           = $runtime;
		$this->pcov_operations        = $operations;
		$this->pcov_db                = $database;
		$this->pcov_page_url          = \Closure::fromCallable( $page_url );
		$this->pcov_details           = null === $details ? null : \Closure::fromCallable( $details );
		$this->pcov_challenge_adapter = null === $challenge_adapter ? null : \Closure::fromCallable( $challenge_adapter );
	}

	/**
	 * Completes the fixed Navigation renderer cycle once.
	 *
	 * @since 0.1.0
	 * @param Pcov_Navigation $navigation Actual registered portal navigation.
	 * @throws \LogicException When a different navigation instance is substituted.
	 */
	public function pcov_set_navigation( Pcov_Navigation $navigation ): void {
		if ( null !== $this->pcov_navigation && $navigation !== $this->pcov_navigation ) {
			throw new \LogicException( 'Content navigation is already bound.' );
		}
		$this->pcov_navigation = $navigation;
	}

	/**
	 * Returns the finite saved panel renderer registration.
	 *
	 * @since 0.1.0
	 * @return array Fixed content registration with independent current authorization.
	 */
	public function pcov_registration(): array {
		return array(
			'authorize' => array( $this, 'pcov_authorize' ),
			'render'    => array( $this, 'pcov_panel_render' ),
		);
	}

	/**
	 * Authorizes a current saved content panel without recursively loading Navigation.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual current member actor.
	 * @param array $context Saved dashboard/panel identities supplied by Navigation.
	 * @return array|\WP_Error Current definition, panel and saved anchor form.
	 */
	public function pcov_authorize( array $actor, array $context ): array|\WP_Error {
		$current = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $current ) || $current !== $actor || 'user' !== ( $actor['kind'] ?? null ) || ! is_int( $context['dashboard_id'] ?? null ) || ! is_string( $context['panel_id'] ?? null ) ) {
			return self::pcov_error( 'pcov_content_panel_denied', 403 );
		}
		$definition = $this->pcov_definitions->pcov_get_definition( 'dashboard', $context['dashboard_id'] );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}
		if ( ! is_array( $definition ) || 'enabled' !== $definition['state'] || 1 !== $definition['schema_version'] || ! is_array( $definition['payload']['panels'] ?? null ) ) {
			return self::pcov_error( 'pcov_content_panel_missing', 404 );
		}
		if ( isset( $context['dashboard_revision'] ) && $definition['revision'] !== $context['dashboard_revision'] ) {
			return self::pcov_error( 'pcov_revision_conflict', 409 );
		}
		$panel = null;
		foreach ( $definition['payload']['panels'] as $candidate ) {
			if ( $candidate['id'] === $context['panel_id'] ) {
				$panel = $candidate;
				break;
			}
		}
		if ( ! is_array( $panel ) || 'panel' !== ( $panel['destination']['type'] ?? null ) || 'content' !== ( $panel['destination']['key'] ?? null ) || ! is_int( $panel['destination']['form_id'] ?? null ) || $panel['destination']['form_id'] < 1 ) {
			return self::pcov_error( 'pcov_content_panel_denied', 403 );
		}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_definition_read',
			array(
				'kind'     => 'definition',
				'type'     => 'dashboard',
				'id'       => $definition['id'],
				'revision' => $definition['revision'],
			),
			array(
				'portal'   => true,
				'panel_id' => $panel['id'],
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$form = $this->pcov_forms->pcov_load( $panel['destination']['form_id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( 'enabled' !== $form['status'] || 'post' !== $form['target']['kind'] ) {
			return self::pcov_error( 'pcov_content_form_unavailable', 403 );
		}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_content_list',
			array(
				'kind'     => 'post',
				'type'     => $form['target']['type'],
				'id'       => null,
				'revision' => null,
			),
			array(
				'form'          => $form,
				'field_context' => 'post_edit',
			)
		);
		return is_wp_error( $decision ) ? $decision : array(
			'definition' => $definition,
			'panel'      => $panel,
			'form'       => $form,
			'actor'      => $actor,
		);
	}

	/**
	 * Reloads containing navigation and its saved content destination for every route.
	 *
	 * @since 0.1.0
	 * @param int      $dashboard_id Requested saved dashboard selector.
	 * @param string   $panel_id Requested saved panel selector.
	 * @param int|null $revision Optional exact containing revision.
	 * @return array|\WP_Error Fresh authorized binding, never browser-provided authority.
	 */
	public function pcov_binding( int $dashboard_id, string $panel_id, ?int $revision = null ): array|\WP_Error {
		if ( null === $this->pcov_navigation ) {
			return self::pcov_error( 'pcov_content_navigation_unavailable', 503 );
		}
		$loaded = $this->pcov_navigation->pcov_load( $dashboard_id );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$context = array(
			'dashboard_id' => $dashboard_id,
			'panel_id'     => $panel_id,
		);
		if ( null !== $revision ) {
			$context['dashboard_revision'] = $revision;
		}
		$resolved = $this->pcov_navigation->pcov_panel( $loaded['definition'], $loaded['actor'], $panel_id, $context, true );
		return is_wp_error( $resolved ) ? $resolved : $this->pcov_authorize( $loaded['actor'], $context );
	}

	/**
	 * Renders a Navigation-authorized content panel or its finite full-page editor.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual current member actor.
	 * @param array $context Trusted containing dashboard/panel context.
	 * @return string|\WP_Error Escaped component or actual refusal.
	 */
	public function pcov_panel_render( array $actor, array $context ): string|\WP_Error {
		$binding = $this->pcov_authorize( $actor, $context );
		if ( is_wp_error( $binding ) ) {
			return $binding;
		}
		$query = array();
		if ( array_key_exists( 'content_edit', $context ) ) {
			$query = array(
				'pcov_content_form' => $context['content_form'],
				'pcov_content_edit' => $context['content_edit'],
			);
		}
		return $this->pcov_render( $binding, $query );
	}

	/**
	 * Renders one independently scoped component from an actual current binding.
	 *
	 * @since 0.1.0
	 * @param array       $binding Actual server-loaded binding; reauthorized below.
	 * @param array       $query Finite filter or full-page editor selection.
	 * @param string|null $instance Optional existing component identity for refresh.
	 * @return string|\WP_Error Current rendered component.
	 */
	public function pcov_render( array $binding, array $query = array(), ?string $instance = null ): string|\WP_Error {
		$binding = $this->pcov_recheck( $binding );
		if ( is_wp_error( $binding ) ) {
			return $binding;
		}
		$instance = null === $instance ? wp_unique_id( 'pcov-content-' ) : $instance;
		$context  = $this->pcov_transport( $binding, $instance );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$dashboard = $this->pcov_dashboard( $binding, $context );
		if ( array_key_exists( 'pcov_content_edit', $query ) ) {
			if ( array_diff( array_keys( $query ), array( 'pcov_content_form', 'pcov_content_edit' ) ) || ! isset( $query['pcov_content_form'] ) ) {
				return self::pcov_error( 'pcov_invalid_content_request', 422 );
			}
			$selected = self::pcov_id( $query['pcov_content_form'] );
			$post_id  = '0' === $query['pcov_content_edit'] || 0 === $query['pcov_content_edit'] ? null : self::pcov_id( $query['pcov_content_edit'] );
			if ( is_wp_error( $selected ) || is_wp_error( $post_id ) ) {
				return self::pcov_error( 'pcov_invalid_content_request', 422 );
			}
			return $dashboard->pcov_editor( $binding['actor'], $binding['form']['form_id'], $post_id, array_replace( $context, array( 'selected_form_id' => $selected ) ) );
		}
		$this->pcov_assets();
		return $dashboard->pcov_render( $binding['actor'], $binding['form']['form_id'], $query, $context );
	}


	/**
	 * Renders current permitted native state counts for a saved content destination.
	 *
	 * @since 0.1.0
	 * @param array $binding Current saved destination, reauthorized below.
	 * @param array $query Finite configured form and filter selectors.
	 * @return string|\WP_Error Existing summary component or current refusal.
	 */
	public function pcov_summary( array $binding, array $query = array() ): string|\WP_Error {
		$binding = $this->pcov_recheck( $binding );
		if ( is_wp_error( $binding ) ) {
			return $binding;
		}
		$context = $this->pcov_transport( $binding, wp_unique_id( 'pcov-content-summary-' ) );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$this->pcov_assets();
		return $this->pcov_dashboard( $binding, $context )->pcov_summary( $binding['actor'], $binding['form']['form_id'], $query, $context );
	}

	/**
	 * Opens an actual configured form after the current containing destination check.
	 *
	 * @since 0.1.0
	 * @param array       $binding Actual saved destination binding.
	 * @param string      $instance Exact owning component identity.
	 * @param int         $selected_form_id Finite selected saved form.
	 * @param int|null    $post_id Actual selected post, or null for create.
	 * @param string|null $inline_field_id Optional saved inline root field selection.
	 * @return string|\WP_Error Actual typed editor markup.
	 */
	public function pcov_editor( array $binding, string $instance, int $selected_form_id, ?int $post_id, ?string $inline_field_id = null ): string|\WP_Error {
		$binding = $this->pcov_recheck( $binding );
		if ( is_wp_error( $binding ) ) {
			return $binding;
		}
		$context = $this->pcov_transport( $binding, $instance );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$context['selected_form_id'] = $selected_form_id;
		if ( null !== $inline_field_id ) {
			if ( null === $post_id ) {
				return self::pcov_error( 'pcov_inline_denied', 403 );
			}
			$context['inline_field_id'] = $inline_field_id;
			$context['inline_bound']    = true;
		}
		$this->pcov_assets();
		return $this->pcov_dashboard( $binding, $context )->pcov_editor( $binding['actor'], $binding['form']['form_id'], $post_id, $context );
	}

	/**
	 * Executes the released per-record command coordinator with current placement authority.
	 *
	 * @since 0.1.0
	 * @param array       $binding Actual containing saved destination.
	 * @param string      $instance Owning component identity.
	 * @param string      $action Finite content action.
	 * @param array       $items Exact native IDs, revisions and unique operation IDs.
	 * @param string|null $state Explicit selected registered transition state.
	 * @return array|\WP_Error Honest independent per-item results.
	 */
	public function pcov_execute( array $binding, string $instance, string $action, array $items, ?string $state = null ): array|\WP_Error {
		$binding = $this->pcov_recheck( $binding );
		if ( is_wp_error( $binding ) ) {
			return $binding;
		}
		$context = $this->pcov_transport( $binding, $instance );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		if ( null !== $state ) {
			$context['state'] = $state;
		}
		return $this->pcov_dashboard( $binding, $context )->pcov_execute( $binding['actor'], $binding['form']['form_id'], $action, $items, $context );
	}

	/**
	 * Saves only current-user preferences for the actual saved content screen.
	 *
	 * @since 0.1.0
	 * @param array $binding Actual saved destination.
	 * @param array $values Complete typed content-screen preferences.
	 * @param int   $expected_revision Exact personal preference revision, including zero.
	 * @return array|\WP_Error Current personal snapshot or conflict.
	 */
	public function pcov_save_preferences( array $binding, array $values, int $expected_revision ): array|\WP_Error {
		$binding = $this->pcov_recheck( $binding );
		if ( is_wp_error( $binding ) ) {
			return $binding;
		}
		$columns = $binding['form']['workflow']['dashboard']['columns'] ?? array( 'title', 'status', 'modified', 'actions' );
		if ( ! is_array( $values['columns'] ?? null ) || array_diff( $values['columns'], $columns ) || ! in_array( 'title', $values['columns'], true ) ) {
			return self::pcov_error( 'pcov_invalid_preferences', 422 );
		}
		$preferences = $this->pcov_preferences( $binding );
		return is_wp_error( $preferences ) ? $preferences : $preferences->pcov_save( $binding['definition']['id'], 'content', $values, $expected_revision, wp_create_nonce( 'pcov_preferences_' . $binding['definition']['id'] ) );
	}

	/**
	 * Builds the released dashboard with actual renderer and personal preference adapters.
	 *
	 * @since 0.1.0
	 * @param array $binding Actual current saved destination.
	 * @param array $context Actual owning component transport.
	 * @return Pcov_ContentDashboard Concrete coordinator; adapters return truthful failures.
	 */
	private function pcov_dashboard( array $binding, array $context ): Pcov_ContentDashboard {
		$renderer = function ( int $form_id, array $options ) use ( $binding, $context ): string|\WP_Error {
			$options['placement_key'] = 'content-' . $binding['definition']['id'] . '-' . $binding['panel']['id'] . '-' . substr( hash( 'sha256', $context['instance_id'] ), 0, 12 );
			if ( isset( $options['inline_field_id'] ) ) {
				$inline = $this->pcov_inline( $binding, $form_id, $options['post_id'], $options['inline_field_id'], $context['instance_id'] );
				if ( is_wp_error( $inline ) ) {
					return $inline;
				}
				$options['inline_transport'] = $inline['transport'];
			}
			return $this->pcov_runtime->pcov_render( $form_id, $options );
		};
		$reader   = function ( int $dashboard_id, string $screen ) use ( $binding ): array|\WP_Error {
			if ( $dashboard_id !== $binding['definition']['id'] || 'content' !== $screen ) {
				return self::pcov_error( 'pcov_invalid_preferences', 403 );
			}
			$preferences = $this->pcov_preferences( $binding );
			return is_wp_error( $preferences ) ? $preferences : $preferences->pcov_read( $dashboard_id, $screen );
		};
		return new Pcov_ContentDashboard( $this->pcov_content, $this->pcov_forms, $this->pcov_policy, $this->pcov_workflow, $renderer, $reader, $this->pcov_details, $this->pcov_operations );
	}

	/**
	 * Registers only the currently configured finite screen columns and sort choices.
	 *
	 * @since 0.1.0
	 * @param array $binding Actual saved destination.
	 * @return Pcov_ScreenPreferences|\WP_Error Existing preference service or invalid configuration.
	 */
	private function pcov_preferences( array $binding ): Pcov_ScreenPreferences|\WP_Error {
		$settings = $binding['form']['workflow']['dashboard'] ?? array();
		$columns  = $settings['columns'] ?? array( 'title', 'status', 'modified', 'actions' );
		$size     = $settings['per_page'] ?? 20;
		if ( ! is_array( $columns ) || ! array_is_list( $columns ) || ! in_array( 'title', $columns, true ) || ! is_int( $size ) || $size < 1 || $size > 100 ) {
			return self::pcov_error( 'pcov_invalid_preferences', 422 );
		}
		return new Pcov_ScreenPreferences(
			$this->pcov_definitions,
			$this->pcov_actors,
			$this->pcov_policy,
			$this->pcov_db,
			array(
				'content' => array(
					'columns'  => $columns,
					'orderby'  => array( 'date', 'modified', 'title' ),
					'defaults' => array(
						'columns'  => $columns,
						'per_page' => $size,
						'orderby'  => 'date',
						'order'    => 'desc',
					),
				),
			)
		);
	}

	/**
	 * Rechecks the saved inline choice and seals its exact original target for this session.
	 *
	 * @since 0.1.0
	 * @param array  $binding Actual current saved dashboard binding.
	 * @param int    $form_id Actual associated form selector.
	 * @param int    $post_id Actual existing native post.
	 * @param string $field_id Saved selected root field.
	 * @param string $instance Owning component identity.
	 * @return array|\WP_Error Current form/target and real bounded transport.
	 */
	public function pcov_inline( array $binding, int $form_id, int $post_id, string $field_id, string $instance ): array|\WP_Error {
		$binding = $this->pcov_recheck( $binding );
		if ( is_wp_error( $binding ) ) {
			return $binding;
		}
		$settings        = $binding['form']['workflow']['dashboard'] ?? array();
		$selected_forms  = $settings['form_ids'] ?? array( $binding['form']['form_id'] );
		$selected_fields = $settings['inline_fields'] ?? array();
		if ( ! is_array( $selected_forms ) || ! in_array( $form_id, $selected_forms, true ) || ! is_array( $selected_fields ) || ! in_array( $field_id, $selected_fields, true ) || ! self::pcov_instance( $instance ) || ! preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $field_id ) ) {
			return self::pcov_error( 'pcov_inline_denied', 403 );
		}
		$form = $this->pcov_forms->pcov_load( $form_id );
		$post = get_post( $post_id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$stored_form = self::pcov_id( get_post_meta( $post_id, '_pcov_form_id', true ) );
		if ( ! $post instanceof \WP_Post || 'enabled' !== $form['status'] || 'post' !== $form['target']['kind'] || $post->post_type !== $form['target']['type'] || is_wp_error( $stored_form ) || $stored_form !== $form_id || ! in_array( $post->post_status, $settings['edit_states'] ?? array( 'draft', 'pending' ), true ) ) {
			return self::pcov_error( 'pcov_inline_denied', 403 );
		}
		$revision = $this->pcov_definitions->pcov_object_revision( 'post', $post_id );
		if ( is_wp_error( $revision ) ) {
			return $revision;
		}
		$target   = array(
			'kind'     => 'post',
			'type'     => $post->post_type,
			'id'       => $post_id,
			'revision' => $revision,
		);
		$decision = $this->pcov_policy->pcov_decide(
			$binding['actor'],
			'pcov_content_edit',
			$target,
			array(
				'form' => $form,
				'mode' => 'final',
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}
		$field = $compiled['fields'][ $field_id ] ?? null;
		if ( ! is_array( $field ) || ! in_array( $field_id, $compiled['roots'], true ) || ! in_array( $field_id, $decision['allowed_fields'] ?? array(), true ) || $field['read_only'] || $field['hidden'] || in_array( $field['type'], array( 'password', 'captcha', 'math_captcha', 'terms', 'hidden', 'pricing_total' ), true ) ) {
			return self::pcov_error( 'pcov_inline_denied', 403 );
		}
		$workflow = $this->pcov_workflow->pcov_evaluate(
			$binding['actor'],
			'pcov_content_edit',
			$target,
			$form,
			array(
				'mode'   => 'final',
				'status' => $post->post_status,
			)
		);
		if ( is_wp_error( $workflow ) ) {
			return $workflow;
		}
		$data    = array(
			'dashboard_id'       => $binding['definition']['id'],
			'dashboard_revision' => $binding['definition']['revision'],
			'panel_id'           => $binding['panel']['id'],
			'form_id'            => $form_id,
			'form_revision'      => $form['revision'],
			'post_id'            => $post_id,
			'expected_revision'  => $revision,
			'field_id'           => $field_id,
			'instance_id'        => $instance,
		);
		$encoded = rawurlencode( (string) wp_json_encode( $data ) );
		$key     = $encoded . '.' . wp_create_nonce( 'pcov_dashboard_inline|' . $encoded );
		$base    = 'portalcove/v1/dashboards/' . $data['dashboard_id'] . '/content/' . $data['panel_id'] . '/';
		return array(
			'binding'   => $binding,
			'form'      => $form,
			'target'    => $target,
			'scope'     => $data,
			'transport' => array(
				'ticket_url' => add_query_arg( 'context_key', rawurlencode( $key ), rest_url( $base . 'inline-ticket' ) ),
				'submit_url' => add_query_arg( 'context_key', rawurlencode( $key ), rest_url( $base . 'inline-submissions' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
			),
		);
	}

	/**
	 * Resolves an exact session-sealed inline target and rechecks its current saved authority.
	 *
	 * @since 0.1.0
	 * @param string $key Session-bound nonsecret target context.
	 * @param int    $dashboard_id Actual route dashboard selector.
	 * @param string $panel_id Actual route panel selector.
	 * @return array|\WP_Error Current binding plus immutable original scope.
	 */
	public function pcov_inline_context( string $key, int $dashboard_id, string $panel_id ): array|\WP_Error {
		$separator = strrpos( $key, '.' );
		if ( false === $separator || strlen( $key ) > 8192 ) {
			return self::pcov_error( 'pcov_inline_context', 403 );
		}
		$encoded = substr( $key, 0, $separator );
		if ( ! wp_verify_nonce( substr( $key, $separator + 1 ), 'pcov_dashboard_inline|' . $encoded ) ) {
			return self::pcov_error( 'pcov_inline_context', 403 );
		}
		$scope = Pcov_RequestJson::pcov_decode( rawurldecode( $encoded ) );
		$keys  = array( 'dashboard_id', 'dashboard_revision', 'panel_id', 'form_id', 'form_revision', 'post_id', 'expected_revision', 'field_id', 'instance_id' );
		if ( is_wp_error( $scope ) || array_diff( array_keys( $scope ), $keys ) || array_diff( $keys, array_keys( $scope ) ) || rawurlencode( (string) wp_json_encode( $scope ) ) !== $encoded || $scope['dashboard_id'] !== $dashboard_id || $scope['panel_id'] !== $panel_id || ! is_string( $scope['field_id'] ) || ! is_string( $scope['instance_id'] ) ) {
			return self::pcov_error( 'pcov_inline_context', 403 );
		}
		foreach ( array( 'dashboard_revision', 'form_id', 'form_revision', 'post_id', 'expected_revision' ) as $name ) {
			if ( ! is_int( $scope[ $name ] ) || $scope[ $name ] < 1 || $scope[ $name ] > 9007199254740991 ) {
				return self::pcov_error( 'pcov_inline_context', 403 );
			}
		}
		$binding = $this->pcov_binding( $dashboard_id, $panel_id, $scope['dashboard_revision'] );
		if ( is_wp_error( $binding ) ) {
			return $binding;
		}
		$current = $this->pcov_inline( $binding, $scope['form_id'], $scope['post_id'], $scope['field_id'], $scope['instance_id'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( $current['form']['revision'] !== $scope['form_revision'] ) {
			return self::pcov_error( 'pcov_revision_conflict', 409 );
		}
		$current['scope'] = $scope;
		return $current;
	}

	/**
	 * Applies only the sealed configured field using the actual saved typed validator.
	 *
	 * @since 0.1.0
	 * @param array      $current Current reauthorized inline binding and original scope.
	 * @param array      $ticket Exact verified server-issued command envelope.
	 * @param array      $input Typed values and explicit clears.
	 * @param array|null $challenge Ephemeral current-provider final challenge, never retained.
	 * @return array|\WP_Error Actual durable domain result, including uncertainty.
	 */
	public function pcov_inline_submit( array $current, array $ticket, array $input, #[\SensitiveParameter] ?array $challenge = null ): array|\WP_Error {
		$scope   = $current['scope'];
		$allowed = array( $scope['field_id'] );
		foreach ( $current['form']['schema']['fields'] as $field ) {
			if ( ( 'terms' === $field['type'] && $field['required'] ) || in_array( $field['type'], array( 'captcha', 'math_captcha' ), true ) ) {
				$allowed[] = $field['id'];
			}
		}
		if ( ! is_array( $input['values'] ?? null ) || ! is_array( $input['clear_fields'] ?? null ) || ! array_is_list( $input['clear_fields'] ) || array_diff( array_keys( $input ), array( 'values', 'clear_fields' ) ) || array_diff( array_keys( $input['values'] ), $allowed ) || array_diff( $input['clear_fields'], $allowed ) || ( ! array_key_exists( $scope['field_id'], $input['values'] ) && ! in_array( $scope['field_id'], $input['clear_fields'], true ) ) ) {
			return self::pcov_error( 'pcov_inline_fields', 403 );
		}
		$target             = $current['target'];
		$target['revision'] = $scope['expected_revision'];
		$existing           = $this->pcov_operations->pcov_read_operation( $ticket['operation_id'] );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		if ( null === $existing ) {
			$validated = $this->pcov_forms->pcov_validate_inline( $current['binding']['actor'], $current['form'], $target, $input, $scope['field_id'] );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
			$protected = $this->pcov_protection( $current['binding']['actor'], $challenge );
			if ( is_wp_error( $protected ) ) {
				return $protected;
			}
		}
		$result = $this->pcov_content->pcov_submit(
			$current['binding']['actor'],
			$scope['form_id'],
			$target,
			$input,
			array(
				'form_revision'     => $scope['form_revision'],
				'expected_revision' => $scope['expected_revision'],
				'operation_id'      => $ticket['operation_id'],
				'mode'              => 'final',
				'inline_field_id'   => $scope['field_id'],
			)
		);
		if ( ! is_wp_error( $result ) ) {
			$agreement = $this->pcov_runtime->pcov_record_agreements( $current['binding']['actor'], $scope['form_id'], $scope['form_revision'], $input, $result );
			if ( is_wp_error( $agreement ) ) {
				return $agreement;
			}
		}
		return $result;
	}

	/**
	 * Builds exact local routes for the existing shipped component JavaScript.
	 *
	 * @since 0.1.0
	 * @param array  $binding Current containing saved destination.
	 * @param string $instance Independent component identity.
	 * @return array|\WP_Error Real routes and current native nonce.
	 */
	private function pcov_transport( array $binding, string $instance ): array|\WP_Error {
		if ( ! self::pcov_instance( $instance ) ) {
			return self::pcov_error( 'pcov_invalid_instance', 422 );
		}
		$page = ( $this->pcov_page_url )( $binding['definition']['id'], $binding['panel']['id'] );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( ! is_string( $page ) || ! Pcov_Context::pcov_local_url( $page ) || preg_match( '~/(?:wp-admin|wp-login\.php)(?:/|$)~', wp_parse_url( $page, PHP_URL_PATH ) ?? '' ) ) {
			return self::pcov_error( 'pcov_content_page_unavailable', 503 );
		}
		$base   = 'portalcove/v1/dashboards/' . $binding['definition']['id'] . '/content/' . $binding['panel']['id'] . '/';
		$result = array(
			'instance_id'      => $instance,
			'dashboard_id'     => $binding['definition']['id'],
			'panel_id'         => $binding['panel']['id'],
			'nonce'            => wp_create_nonce( 'wp_rest' ),
			'page_url'         => add_query_arg( 'pcov_panel', $binding['panel']['id'], $page ),
			'inline_available' => true,
		);
		foreach ( array(
			'list_url'        => 'list',
			'editor_url'      => 'editor',
			'action_url'      => 'actions',
			'preferences_url' => 'preferences',
		) as $key => $suffix ) {
			$result[ $key ] = add_query_arg( 'dashboard_revision', $binding['definition']['revision'], rest_url( $base . $suffix ) );
		}
		return $result;
	}

	/**
	 * Reauthorizes an internal binding rather than trusting a stale caller snapshot.
	 *
	 * @since 0.1.0
	 * @param array $binding Previously server-loaded binding.
	 * @return array|\WP_Error Current equivalent binding or conflict.
	 */
	private function pcov_recheck( array $binding ): array|\WP_Error {
		return $this->pcov_authorize(
			$binding['actor'],
			array(
				'dashboard_id'       => $binding['definition']['id'],
				'dashboard_revision' => $binding['definition']['revision'],
				'panel_id'           => $binding['panel']['id'],
			)
		);
	}

	/**
	 * Enqueues the actual scoped component assets once an authorized surface is rendered.
	 *
	 * @since 0.1.0
	 */
	private function pcov_assets(): void {
		wp_enqueue_style( 'pcov-content', PCOV_URL . 'assets/css/pcov-content.css', array(), PCOV_VERSION );
		wp_enqueue_script( 'pcov-content', PCOV_URL . 'assets/js/pcov-content.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		wp_set_script_translations( 'pcov-content', 'portalcove', PCOV_PATH . 'languages' );
	}

	/**
	 * Parses a bounded native identifier without truncation or sign changes.
	 *
	 * @since 0.1.0
	 * @param mixed $value Native or route integer representation.
	 * @return int|\WP_Error Exact positive JSON-safe integer.
	 */
	public static function pcov_id( mixed $value ): int|\WP_Error {
		if ( is_string( $value ) && preg_match( '/\A[1-9][0-9]{0,15}\z/D', $value ) && (float) $value <= 9007199254740991 ) {
			$value = (int) $value;
		}
		return is_int( $value ) && $value > 0 && $value <= 9007199254740991 ? $value : self::pcov_error( 'pcov_invalid_content_request', 422 );
	}

	/**
	 * Checks an independent display identity which never grants object authority.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate component identity.
	 * @return bool Whether the finite display identity is valid.
	 */
	public static function pcov_instance( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/\A[A-Za-z][A-Za-z0-9_-]{0,100}\z/D', $value );
	}

	/**
	 * Produces safe finite customer feedback without private state.
	 *
	 * @since 0.1.0
	 * @param string $code Stable domain code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe current refusal.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This content view or action is unavailable. Refresh the page and try again.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => 503 === $status,
			)
		);
	}

	/**
	 * Checks current fixed content-edit protection before a new durable handoff.
	 *
	 * @since 0.1.0
	 * @param array      $actor Actual current actor.
	 * @param array|null $challenge Ephemeral exact provider/token pair.
	 * @return true|\WP_Error Verified protection or a truthful setup refusal.
	 */
	private function pcov_protection( array $actor, #[\SensitiveParameter] ?array $challenge ): true|\WP_Error {
		if ( null === $this->pcov_challenge_adapter ) {
			return self::pcov_error( 'pcov_content_protection_unavailable', 503 );
		}
		$adapter = ( $this->pcov_challenge_adapter )( 'content_edit' );
		if ( is_wp_error( $adapter ) ) {
			return $adapter;
		}
		if ( null === $adapter ) {
			return null === $challenge || array() === $challenge ? true : self::pcov_error( 'pcov_content_challenge_invalid', 422 );
		}
		$provider = $adapter instanceof Pcov_Recaptcha ? 'recaptcha' : ( $adapter instanceof Pcov_Turnstile ? 'turnstile' : null );
		if ( null === $provider || ! is_array( $challenge ) || array_diff( array_keys( $challenge ), array( 'provider', 'token' ) ) || array_diff( array( 'provider', 'token' ), array_keys( $challenge ) ) || $challenge['provider'] !== $provider || ! is_string( $challenge['token'] ) ) {
			return self::pcov_error( 'pcov_content_challenge_invalid', 422 );
		}
		$result = $adapter->pcov_execute(
			$actor,
			array( 'token' => $challenge['token'] ),
			array(
				'mode'   => 'final',
				'action' => 'content_edit',
			)
		);
		return is_wp_error( $result ) ? $result : ( true === ( $result['data']['verified'] ?? false ) ? true : self::pcov_error( 'pcov_content_challenge_invalid', 403 ) );
	}
}
