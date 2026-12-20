<?php
/**
 * Configured content collections, editor launch and per-record commands.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
require_once PCOV_PATH . 'public/content/list.php';
require_once PCOV_PATH . 'public/content/editor.php';
require_once PCOV_PATH . 'public/content/review.php';
require_once PCOV_PATH . 'public/widgets/content-summary.php';
/**
 * Reuses actual content, form and workflow services without owning HTTP authority.
 *
 * @since 0.1.0
 */
final class Pcov_ContentDashboard {
	/**
	 * Current scoped content service.
	 *
	 * @since 0.1.0
	 * @var Pcov_ContentService
	 */
	private Pcov_ContentService $pcov_content;
	/**
	 * Saved form loader.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Current object authority.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Read-only workflow evaluator.
	 *
	 * @since 0.1.0
	 * @var Pcov_WorkflowRules
	 */
	private Pcov_WorkflowRules $pcov_workflow;
	/**
	 * Actual C11 form renderer.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_renderer;
	/**
	 * Current user's screen preference reader.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_preferences;
	/**
	 * Actual optional image/payment/column facts reader.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_details;
	/**
	 * Existing durable command journal used only to identify completed replay candidates.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository|null
	 */
	private ?Pcov_OperationRepository $pcov_operations;
	/**
	 * Binds actual services and finite read-only adapters.
	 *
	 * @since 0.1.0
	 * @param Pcov_ContentService           $content Current content service.
	 * @param Pcov_FormService              $forms Saved form loader.
	 * @param Pcov_Policy                   $policy Current authority.
	 * @param Pcov_WorkflowRules            $workflow Read-only workflow rules.
	 * @param callable|null                 $renderer Actual renderer(form ID, server options).
	 * @param callable|null                 $preferences Read current screen preferences(dashboard ID, screen).
	 * @param callable|null                 $details Read current optional facts(actor, authorized row, saved form, columns).
	 * @param Pcov_OperationRepository|null $operations Existing command journal for authenticated domain replay.
	 */
	public function __construct( Pcov_ContentService $content, Pcov_FormService $forms, Pcov_Policy $policy, Pcov_WorkflowRules $workflow, ?callable $renderer = null, ?callable $preferences = null, ?callable $details = null, ?Pcov_OperationRepository $operations = null ) {
		$this->pcov_content     = $content;
		$this->pcov_forms       = $forms;
		$this->pcov_policy      = $policy;
		$this->pcov_workflow    = $workflow;
		$this->pcov_renderer    = null === $renderer ? null : \Closure::fromCallable( $renderer );
		$this->pcov_preferences = null === $preferences ? null : \Closure::fromCallable( $preferences );
		$this->pcov_details     = null === $details ? null : \Closure::fromCallable( $details );
		$this->pcov_operations  = $operations;
	}
	/**
	 * Renders a scoped content component without an outer portal shell.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved current actor.
	 * @param int   $form_id Server-bound saved dashboard form ID.
	 * @param array $request Finite untrusted search/filter/page input.
	 * @param array $context Root transport URLs, nonce and saved dashboard identity.
	 * @return string|\WP_Error Component markup or safe refusal.
	 */
	public function pcov_render( array $actor, int $form_id, array $request = array(), array $context = array() ): string|\WP_Error {
		$view = $this->pcov_view( $actor, $form_id, $request, $context );
		if ( is_wp_error( $view ) ) {
			return $view; }
		return pcov_render_content_list( $view );
	}
	/**
	 * Resolves actual row data and independently permitted actions before rendering.
	 *
	 * @since 0.1.0
	 * @param array $actor Server actor.
	 * @param int   $form_id Bound saved form.
	 * @param array $request Finite filter input.
	 * @param array $context Trusted display/transport context.
	 * @return array|\WP_Error Allowlisted view model.
	 */
	public function pcov_view( array $actor, int $form_id, array $request = array(), array $context = array() ): array|\WP_Error {
		$loaded = $this->pcov_configuration( $actor, $form_id, $request );
		if ( is_wp_error( $loaded ) ) {
			return $loaded; }
		$form     = $loaded['form'];
		$settings = $loaded['settings'];
		$filters  = $this->pcov_filters( $request, $form, $settings );
		if ( is_wp_error( $filters ) ) {
			return $filters; }
		$columns     = $settings['columns'];
		$preferences = null;
		if ( isset( $context['dashboard_id'] ) && null !== $this->pcov_preferences ) {
			$preferences = ( $this->pcov_preferences )( $context['dashboard_id'], 'content' );
			if ( is_wp_error( $preferences ) ) {
				return $preferences; }
			if ( ! is_array( $preferences['values'] ?? null ) ) {
				return $this->pcov_error( 'pcov_preferences_unavailable', 503 ); }
			$columns = array_values( array_intersect( $preferences['values']['columns'] ?? array(), $columns ) );
			foreach ( array( 'per_page', 'orderby', 'order' ) as $key ) {
				if ( ! isset( $request[ $key ] ) ) {
					$filters[ $key ] = $preferences['values'][ $key ]; }
			}
		}
		if ( ! in_array( 'title', $columns, true ) ) {
			array_unshift( $columns, 'title' ); }
		$page = $this->pcov_content->pcov_list(
			$actor,
			$filters,
			array(
				'form_id'       => $form['form_id'],
				'form_revision' => $form['revision'],
			)
		);
		if ( is_wp_error( $page ) ) {
			return $page; }
		$last_page = max( 1, (int) ceil( $page['total'] / $page['per_page'] ) );
		if ( $page['page'] > $last_page ) {
			$filters['page'] = $last_page;
			$page            = $this->pcov_content->pcov_list(
				$actor,
				$filters,
				array(
					'form_id'       => $form['form_id'],
					'form_revision' => $form['revision'],
				)
			);
			if ( is_wp_error( $page ) ) {
				return $page; }
		}
		$rows = array();
		foreach ( $page['items'] as $row ) {
			$row_form          = $this->pcov_row_form( $row['id'], $loaded );
			$row['form_id']    = is_wp_error( $row_form ) ? null : $row_form['form_id'];
			$row['form_error'] = is_wp_error( $row_form ) ? $row_form->get_error_message() : null;
			$row['actions']    = is_wp_error( $row_form ) ? array() : $this->pcov_actions( $actor, $row, $row_form, $settings );
			$row['view_url']   = $this->pcov_public_link( $row );
			$row['details']    = $this->pcov_native_details( $actor, $row, is_wp_error( $row_form ) ? $form : $row_form, $columns );
			if ( is_wp_error( $row['details'] ) ) {
				return $row['details']; }
			if ( null !== $this->pcov_details ) {
				$facts = ( $this->pcov_details )( $actor, $row, is_wp_error( $row_form ) ? $form : $row_form, $columns );
				if ( is_wp_error( $facts ) ) {
					return $facts; }
				if ( ! is_array( $facts ) ) {
					return $this->pcov_error( 'pcov_content_details_unavailable', 503 ); }
				$row['details'] = array_replace( $row['details'], $facts );
			} elseif ( array_intersect( $columns, array( 'image', 'payment' ) ) ) {
				return $this->pcov_error( 'pcov_content_details_unavailable', 503 ); }
			if ( ! is_wp_error( $row_form ) && array_filter( $columns, static fn( $column ) => str_starts_with( $column, 'field:' ) ) ) {
				$record = $this->pcov_content->pcov_read(
					$actor,
					$this->pcov_target( $row ),
					array(
						'form_id'       => $row_form['form_id'],
						'form_revision' => $row_form['revision'],
					)
				);
				if ( is_wp_error( $record ) ) {
					return $record; }
				$row['field_values'] = $record['values'];
			}
			$rows[] = $row;
		}
		$target   = array(
			'kind'     => 'post',
			'type'     => $form['target']['type'],
			'id'       => null,
			'revision' => null,
		);
		$create   = $this->pcov_policy->pcov_decide( $actor, 'pcov_content_create', $target, array( 'form' => $form ) );
		$instance = $context['instance_id'] ?? wp_unique_id( 'pcov-content-' );
		if ( ! is_string( $instance ) || ! preg_match( '/\A[A-Za-z][A-Za-z0-9_-]{0,100}\z/D', $instance ) ) {
			return $this->pcov_error( 'pcov_invalid_instance', 422 ); }
		return array(
			'instance_id'      => $instance,
			'form'             => $form,
			'anchor_form_id'   => $form_id,
			'forms'            => $loaded['forms'],
			'settings'         => $settings,
			'filters'          => $filters,
			'columns'          => $columns,
			'preferences'      => $preferences,
			'author_bio'       => true === $settings['show_bio'] && 'user' === $actor['kind'] ? wp_strip_all_tags( (string) ( get_userdata( $actor['user_id'] )->description ?? '' ) ) : '',
			'items'            => $rows,
			'total'            => $page['total'],
			'page'             => $page['page'],
			'per_page'         => $page['per_page'],
			'pages'            => max( 1, (int) ceil( $page['total'] / $page['per_page'] ) ),
			'can_create'       => ! is_wp_error( $create ),
			'inline_available' => true === ( $context['inline_available'] ?? false ),
			'tag_options'      => $this->pcov_tag_options( $settings, $form ),
			'transport'        => $this->pcov_transport( $context ),
		);
	}
	/**
	 * Opens a real configured editor after launch and object authorization.
	 *
	 * @since 0.1.0
	 * @param array    $actor Server actor.
	 * @param int      $form_id Bound dashboard form.
	 * @param int|null $post_id Selected native record, or null for create.
	 * @param array    $context Trusted placement and optional server-bound inline field ID.
	 * @return string|\WP_Error Actual editor component or refusal.
	 */
	public function pcov_editor( array $actor, int $form_id, ?int $post_id, array $context = array() ): string|\WP_Error {
		$selection = isset( $context['selected_form_id'] ) ? array( 'form_id' => $context['selected_form_id'] ) : array();
		$loaded    = $this->pcov_configuration( $actor, $form_id, $selection );
		if ( is_wp_error( $loaded ) ) {
			return $loaded; }
		$form = null === $post_id ? $loaded['form'] : $this->pcov_row_form( $post_id, $loaded );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$target = array(
			'kind'     => 'post',
			'type'     => $form['target']['type'],
			'id'       => $post_id,
			'revision' => null,
		);
		if ( null !== $post_id ) {
			$read = $this->pcov_content->pcov_read( $actor, $target, array( 'form_id' => $form['form_id'] ) );
			if ( is_wp_error( $read ) ) {
				return $read; }
			$target['revision'] = $read['resource']['revision'];
			$post               = get_post( $post_id );
			$actions            = $this->pcov_actions(
				$actor,
				array(
					'id'       => $post_id,
					'type'     => $form['target']['type'],
					'revision' => $target['revision'],
					'state'    => $read['state'],
				),
				$form,
				$loaded['settings']
			);
			if ( ! in_array( 'edit', $actions, true ) || ! $post instanceof \WP_Post ) {
				return $this->pcov_error( 'pcov_editor_denied', 403 ); }
		}
		$decision = $this->pcov_policy->pcov_decide( $actor, null === $post_id ? 'pcov_content_create' : 'pcov_content_edit', $target, array( 'form' => $form ) );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		if ( null === $this->pcov_renderer ) {
			return $this->pcov_error( 'pcov_editor_unavailable', 503 ); }
		$options = array(
			'post_id'       => $post_id,
			'placement_key' => 'content-' . $form_id,
			'preview_only'  => false,
		);
		if ( isset( $context['inline_field_id'] ) ) {
			$field_id = $context['inline_field_id'];
			if ( ! is_string( $field_id ) || ! in_array( $field_id, $loaded['settings']['inline_fields'], true ) || ! in_array( $field_id, $decision['allowed_fields'], true ) || true !== ( $context['inline_bound'] ?? false ) ) {
				return $this->pcov_error( 'pcov_inline_denied', 403 ); }
			$options['inline_field_id'] = $field_id;
		}
		$options['save_progress'] = false;
		$html                     = ( $this->pcov_renderer )( $form['form_id'], $options );
		if ( is_wp_error( $html ) ) {
			return $html; }
		if ( ! is_string( $html ) || '' === trim( $html ) ) {
			return $this->pcov_error( 'pcov_editor_unavailable', 503 ); }
		return pcov_render_content_editor(
			array(
				'html'    => $html,
				'post_id' => $post_id,
				'title'   => null === $post_id ? __( 'Add Content', 'portalcove' ) : __( 'Edit Content', 'portalcove' ),
			)
		);
	}
	/**
	 * Executes each selected record with independent current authority and journal identity.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server actor.
	 * @param int    $form_id Server-bound dashboard form.
	 * @param string $action Finite trash/untrash/duplicate/transition action.
	 * @param array  $items Selected id/revision/operation_id records.
	 * @param array  $context Trusted command context and optional configured transition state.
	 * @return array|\WP_Error Explicit outcomes, including partial failures.
	 */
	public function pcov_execute( array $actor, int $form_id, string $action, array $items, array $context ): array|\WP_Error {
		if ( ! in_array( $action, array( 'trash', 'untrash', 'duplicate', 'transition' ), true ) || ! array_is_list( $items ) || ! $items || count( $items ) > 50 ) {
			return $this->pcov_error( 'pcov_invalid_content_action', 422 ); }
		if ( 'transition' === $action && ( ! is_string( $context['state'] ?? null ) || ! get_post_status_object( $context['state'] ) ) ) {
			return $this->pcov_error( 'pcov_invalid_content_action', 422 ); }
		$loaded = $this->pcov_configuration( $actor, $form_id, array() );
		if ( is_wp_error( $loaded ) ) {
			return $loaded; }
		$seen = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || array_diff( array_keys( $item ), array( 'id', 'revision', 'operation_id' ) ) || ! is_int( $item['id'] ?? null ) || $item['id'] < 1 || $item['id'] > 9007199254740991 || ! is_int( $item['revision'] ?? null ) || $item['revision'] < 1 || $item['revision'] > 9007199254740991 || ! is_string( $item['operation_id'] ?? null ) || ! preg_match( '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/iD', $item['operation_id'] ) || isset( $seen[ $item['id'] ] ) ) {
				return $this->pcov_error( 'pcov_invalid_content_action', 422 ); }
			$seen[ $item['id'] ] = true;
		}
		$outcomes = array();
		foreach ( $items as $item ) {
			$form   = $this->pcov_row_form( $item['id'], $loaded );
			$result = $form;
			if ( ! is_wp_error( $form ) ) {
				$receipt = null === $this->pcov_operations ? null : $this->pcov_operations->pcov_read_operation( $item['operation_id'] );
				if ( is_wp_error( $receipt ) ) {
					$result = $receipt; } elseif ( is_array( $receipt ) && 'completed' === ( $receipt['state'] ?? null ) ) {
					$result = $this->pcov_dispatch( $actor, $form, $item, $action, $context );
					} else {
						$read   = $this->pcov_content->pcov_read(
							$actor,
							array(
								'kind'     => 'post',
								'type'     => $form['target']['type'],
								'id'       => $item['id'],
								'revision' => $item['revision'],
							),
							array( 'form_id' => $form['form_id'] )
						);
						$result = $read;
						if ( ! is_wp_error( $read ) && $read['resource']['revision'] !== $item['revision'] ) {
							$result = $this->pcov_error( 'pcov_revision_conflict', 409 ); } elseif ( ! is_wp_error( $read ) ) {
												$row      = array(
													'id'   => $item['id'],
													'revision' => $item['revision'],
													'type' => $read['type'],
													'state' => $read['state'],
												);
												$required = 'transition' === $action ? 'state:' . ( $context['state'] ?? '' ) : $action;
												$result   = in_array( $required, $this->pcov_actions( $actor, $row, $form, $loaded['settings'] ), true ) ? $this->pcov_dispatch( $actor, $form, $item, $action, $context ) : $this->pcov_error( 'pcov_content_action_denied', 403 );
							}
					}
			}
			$outcomes[] = is_wp_error( $result ) ? array(
				'id'    => $item['id'],
				'ok'    => false,
				'error' => array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				),
			) : array(
				'id'     => $item['id'],
				'ok'     => true,
				'result' => $result,
			);
		}
		$success = count( array_filter( $outcomes, static fn( $item ) => $item['ok'] ) );
		return array(
			'items'         => $outcomes,
			'success_count' => $success,
			'failure_count' => count( $outcomes ) - $success,
		);
	}
	/**
	 * Re-enters the actual domain command, including its full durable intent verification.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $form Actual associated form.
	 * @param array  $item Exact ID/revision/operation identity.
	 * @param string $action Finite action.
	 * @param array  $context Root command facts.
	 * @return array|\WP_Error Domain result, never an unverified bare receipt.
	 */
	private function pcov_dispatch( array $actor, array $form, array $item, string $action, array $context ): array|\WP_Error {
		$command = array_replace(
			$context,
			array(
				'form_id'           => $form['form_id'],
				'form_revision'     => $form['revision'],
				'operation_id'      => $item['operation_id'],
				'expected_revision' => $item['revision'],
			)
		);
		$target  = array(
			'kind'     => 'post',
			'type'     => $form['target']['type'],
			'id'       => $item['id'],
			'revision' => $item['revision'],
		);
		return 'duplicate' === $action ? $this->pcov_content->pcov_duplicate( $actor, $target, $command ) : $this->pcov_content->pcov_transition( $actor, $target, 'transition' === $action ? ( $context['state'] ?? '' ) : $action, $command );
	}
	/**
	 * Renders real permitted totals under the same filters, never fabricated metrics.
	 *
	 * @since 0.1.0
	 * @param array $actor Server actor.
	 * @param int   $form_id Bound saved form.
	 * @param array $request Finite optional filters.
	 * @param array $context Trusted transport context.
	 * @return string|\WP_Error Summary widget or current query refusal.
	 */
	public function pcov_summary( array $actor, int $form_id, array $request = array(), array $context = array() ): string|\WP_Error {
		$loaded = $this->pcov_configuration( $actor, $form_id, $request );
		if ( is_wp_error( $loaded ) ) {
			return $loaded; }
		$filters = $this->pcov_filters( $request, $loaded['form'], $loaded['settings'] );
		if ( is_wp_error( $filters ) ) {
			return $filters; }
		$filters['per_page'] = 1;
		$filters['page']     = 1;
		$counts              = array();
		foreach ( $loaded['settings']['summary_states'] as $state ) {
			$query = array_replace( $filters, array( 'status' => $state ) );
			$page  = $this->pcov_content->pcov_list(
				$actor,
				$query,
				array(
					'form_id'       => $loaded['form']['form_id'],
					'form_revision' => $loaded['form']['revision'],
				)
			);
			if ( is_wp_error( $page ) ) {
				return $page; }
			$status   = get_post_status_object( $state );
			$counts[] = array(
				'state' => $state,
				'label' => $status ? $status->label : $state,
				'count' => $page['total'],
			);
		}
		return pcov_render_content_summary(
			array(
				'counts' => $counts,
				'title'  => __( 'Content Summary', 'portalcove' ),
				'url'    => $this->pcov_transport( $context )['page_url'],
			)
		);
	}
	/**
	 * Loads only enabled post forms and finite persisted dashboard settings.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param int   $form_id Bound anchor form ID.
	 * @param array $request Requested selected form only.
	 * @return array|\WP_Error Current saved configuration.
	 */
	private function pcov_configuration( array $actor, int $form_id, array $request ): array|\WP_Error {
		$anchor = $this->pcov_forms->pcov_load( $form_id );
		if ( is_wp_error( $anchor ) ) {
			return $anchor; }
		if ( 'enabled' !== ( $anchor['status'] ?? null ) || 'post' !== ( $anchor['target']['kind'] ?? null ) ) {
			return $this->pcov_error( 'pcov_content_form_unavailable', 403 ); }
		$settings = $anchor['workflow']['dashboard'] ?? array();
		if ( ! is_array( $settings ) ) {
			return $this->pcov_error( 'pcov_invalid_content_dashboard', 422 ); }
		$settings = array_replace(
			array(
				'title'          => __( 'My Content', 'portalcove' ),
				'scope'          => 'form',
				'form_ids'       => array( $form_id ),
				'columns'        => array( 'title', 'status', 'modified', 'actions' ),
				'per_page'       => 20,
				'show_count'     => true,
				'show_bio'       => false,
				'presentation'   => 'page',
				'edit_states'    => array( 'draft', 'pending' ),
				'trash_states'   => array( 'draft', 'pending' ),
				'inline_fields'  => array(),
				'duplicate'      => false,
				'allow_legacy'   => false,
				'summary_states' => array( 'draft', 'pending' ),
				'filter_tag_ids' => array(),
				'empty_text'     => __( 'No content matches these filters.', 'portalcove' ),
			),
			$settings
		);
		if ( ! in_array( $settings['scope'], array( 'form', 'type' ), true ) || ! in_array( $settings['presentation'], array( 'page', 'modal', 'drawer' ), true ) || ! is_int( $settings['per_page'] ) || $settings['per_page'] < 1 || $settings['per_page'] > 100 || ! is_array( $settings['form_ids'] ) || ! array_is_list( $settings['form_ids'] ) || count( array_unique( $settings['form_ids'], SORT_REGULAR ) ) !== count( $settings['form_ids'] ) || count( $settings['form_ids'] ) > 50 || ! in_array( $form_id, $settings['form_ids'], true ) || ! is_array( $settings['columns'] ) || count( $settings['columns'] ) > 30 ) {
			return $this->pcov_error( 'pcov_invalid_content_dashboard', 422 ); }
		foreach ( array( 'show_count', 'show_bio', 'duplicate', 'allow_legacy' ) as $key ) {
			if ( ! is_bool( $settings[ $key ] ) ) {
				return $this->pcov_error( 'pcov_invalid_content_dashboard', 422 ); }
		}
		foreach ( array( 'title', 'empty_text' ) as $key ) {
			if ( ! is_string( $settings[ $key ] ) || strlen( $settings[ $key ] ) > 1000 ) {
				return $this->pcov_error( 'pcov_invalid_content_dashboard', 422 ); }
		}
		foreach ( array( 'edit_states', 'trash_states', 'inline_fields', 'summary_states', 'filter_tag_ids' ) as $key ) {
			if ( ! is_array( $settings[ $key ] ) || count( $settings[ $key ] ) > 50 ) {
				return $this->pcov_error( 'pcov_invalid_content_dashboard', 422 ); }
		}
		foreach ( array( 'edit_states', 'trash_states', 'summary_states' ) as $key ) {
			foreach ( $settings[ $key ] as $state ) {
				if ( ! is_string( $state ) || ! get_post_status_object( $state ) ) {
					return $this->pcov_error( 'pcov_invalid_content_dashboard', 422 ); }
			}
		}
		foreach ( $settings['inline_fields'] as $field_id ) {
			if ( ! is_string( $field_id ) || ! preg_match( '/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D', $field_id ) ) {
				return $this->pcov_error( 'pcov_invalid_content_dashboard', 422 ); }
		}
		foreach ( $settings['filter_tag_ids'] as $tag_id ) {
			if ( ! is_int( $tag_id ) || $tag_id < 1 || $tag_id > 9007199254740991 ) {
				return $this->pcov_error( 'pcov_invalid_content_dashboard', 422 ); }
		}
		foreach ( $settings['columns'] as $column ) {
			if ( ! is_string( $column ) || ! preg_match( '/\A(?:title|status|modified|date|author|category|excerpt|image|payment|actions|field:[A-Za-z][A-Za-z0-9_-]{0,63})\z/D', $column ) ) {
				return $this->pcov_error( 'pcov_invalid_content_dashboard', 422 ); }
		}
		$forms = array();
		foreach ( $settings['form_ids'] as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				return $this->pcov_error( 'pcov_invalid_content_dashboard', 422 ); }
			$form = $this->pcov_forms->pcov_load( $id );
			if ( is_wp_error( $form ) || 'enabled' !== ( $form['status'] ?? null ) || 'post' !== ( $form['target']['kind'] ?? null ) ) {
				continue; }
			$decision = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_content_list',
				array(
					'kind'     => 'post',
					'type'     => $form['target']['type'],
					'id'       => null,
					'revision' => null,
				),
				array( 'form' => $form )
			);
			if ( ! is_wp_error( $decision ) ) {
				$forms[ $id ] = $form; }
		}
		$selected = isset( $request['form_id'] ) ? $this->pcov_positive( $request['form_id'] ) : $form_id;
		if ( null === $selected || ! isset( $forms[ $selected ] ) ) {
			return $this->pcov_error( 'pcov_content_form_denied', 403 ); }
		return array(
			'form'     => $forms[ $selected ],
			'forms'    => $forms,
			'settings' => $settings,
		);
	}
	/**
	 * Validates finite native query filters without allowing arbitrary author/meta arguments.
	 *
	 * @since 0.1.0
	 * @param array $request Untrusted input.
	 * @param array $form Current selected form.
	 * @param array $settings Saved dashboard settings.
	 * @return array|\WP_Error Actual bounded query.
	 */
	private function pcov_filters( array $request, array $form, array $settings ): array|\WP_Error {
		if ( array_diff( array_keys( $request ), array( 'form_id', 'post_type', 'status', 'search', 'date_from', 'date_to', 'tag_ids', 'page', 'per_page', 'orderby', 'order' ) ) ) {
			return $this->pcov_error( 'pcov_invalid_content_filter', 422 ); }
		$query = array(
			'kind'      => 'post',
			'type'      => $form['target']['type'],
			'post_type' => $form['target']['type'],
			'page'      => 1,
			'per_page'  => $settings['per_page'],
		);
		foreach ( array( 'page', 'per_page' ) as $key ) {
			if ( isset( $request[ $key ] ) ) {
				$number = $this->pcov_positive( $request[ $key ] );
				if ( null === $number || ( 'per_page' === $key && $number > 100 ) ) {
					return $this->pcov_error( 'pcov_invalid_page', 422 );
				} $query[ $key ] = $number; }
		}
		foreach ( array( 'status', 'search', 'date_from', 'date_to', 'orderby', 'order', 'post_type' ) as $key ) {
			if ( isset( $request[ $key ] ) && '' !== $request[ $key ] ) {
				if ( ! is_string( $request[ $key ] ) || strlen( $request[ $key ] ) > 200 ) {
					return $this->pcov_error( 'pcov_invalid_content_filter', 422 );
				} $query[ $key ] = $request[ $key ]; }
		}
		if ( $query['post_type'] !== $form['target']['type'] ) {
			return $this->pcov_error( 'pcov_type_denied', 403 ); }
		if ( isset( $request['tag_ids'] ) ) {
			if ( ! is_array( $request['tag_ids'] ) || count( $request['tag_ids'] ) > 50 ) {
				return $this->pcov_error( 'pcov_invalid_tags', 422 );
			} $query['tag_ids'] = array();
			foreach ( $request['tag_ids'] as $tag ) {
				$id = $this->pcov_positive( $tag );
				if ( null === $id ) {
					return $this->pcov_error( 'pcov_invalid_tags', 422 );
				} if ( $settings['filter_tag_ids'] && ! in_array( $id, $settings['filter_tag_ids'], true ) ) {
					return $this->pcov_error( 'pcov_tags_denied', 403 );
				} $query['tag_ids'][] = $id; }
		}
		if ( 'form' === $settings['scope'] ) {
			$query['form_id'] = $form['form_id']; }
		return $query;
	}
	/**
	 * Resolves the persisted originating form, with explicit legacy fallback only.
	 *
	 * @since 0.1.0
	 * @param int   $post_id Native record ID.
	 * @param array $loaded Current saved configuration.
	 * @return array|\WP_Error Configured matching form.
	 */
	private function pcov_row_form( int $post_id, array $loaded ): array|\WP_Error {
		$stored = get_post_meta( $post_id, '_pcov_form_id', true );
		$id     = $this->pcov_positive( $stored );
		if ( null === $id && true === $loaded['settings']['allow_legacy'] ) {
			$id = $loaded['form']['form_id']; }
		if ( null === $id || ! isset( $loaded['forms'][ $id ] ) ) {
			return $this->pcov_error( 'pcov_associated_form_unavailable', 403 ); }
		$post = get_post( $post_id );
		return $post instanceof \WP_Post && $post->post_type === $loaded['forms'][ $id ]['target']['type'] ? $loaded['forms'][ $id ] : $this->pcov_error( 'pcov_associated_form_unavailable', 403 );
	}
	/**
	 * Intersects separate edit/delete state choices with current native/workflow rights.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $row Authorized current summary.
	 * @param array $form Actual associated form.
	 * @param array $settings Saved dashboard controls.
	 * @return string[] Finite permitted actions.
	 */
	private function pcov_actions( array $actor, array $row, array $form, array $settings ): array {
		$target  = $this->pcov_target( $row );
		$context = array(
			'form'          => $form,
			'form_id'       => $form['form_id'],
			'form_revision' => $form['revision'],
		);
		$actions = array();
		if ( in_array( $row['state'], $settings['edit_states'], true ) && ! is_wp_error(
			$this->pcov_workflow->pcov_evaluate(
				$actor,
				'pcov_content_edit',
				$target,
				$form,
				array(
					'mode'   => 'draft' === $row['state'] ? 'draft' : 'final',
					'status' => $row['state'],
				)
			)
		) ) {
			$actions[] = 'edit'; }
		if ( in_array( $row['state'], $settings['trash_states'], true ) && ! is_wp_error( $this->pcov_policy->pcov_decide( $actor, 'pcov_content_trash', $target, $context ) ) ) {
			$actions[] = 'trash'; }
		if ( 'trash' === $row['state'] && ! is_wp_error( $this->pcov_policy->pcov_decide( $actor, 'pcov_content_untrash', $target, $context ) ) ) {
			$actions[] = 'untrash'; }
		if ( true === $settings['duplicate'] && ! is_wp_error( $this->pcov_policy->pcov_decide( $actor, 'pcov_content_duplicate', $target, $context ) ) && ! is_wp_error(
			$this->pcov_policy->pcov_decide(
				$actor,
				'pcov_content_create',
				array_replace(
					$target,
					array(
						'id'       => null,
						'revision' => null,
					)
				),
				$context
			)
		) ) {
			$actions[] = 'duplicate'; }
		foreach ( $form['workflow']['allowed_statuses'] ?? array() as $state ) {
			if ( $state !== $row['state'] && ! is_wp_error(
				$this->pcov_workflow->pcov_evaluate(
					$actor,
					'pcov_content_transition',
					$target,
					$form,
					array(
						'mode'   => 'final',
						'status' => $state,
					)
				)
			) ) {
				$actions[] = 'state:' . $state; }
		}
		return $actions;
	}
	/**
	 * Reads selected summary columns while respecting saved field eligibility.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $row Authorized summary.
	 * @param array $form Actual associated form.
	 * @param array $columns Selected finite columns.
	 * @return array|\WP_Error Current permitted display facts.
	 */
	private function pcov_native_details( array $actor, array $row, array $form, array $columns ): array|\WP_Error {
		$post = get_post( $row['id'] );
		if ( ! $post instanceof \WP_Post ) {
			return $this->pcov_error( 'pcov_content_missing', 404 ); }
		$details = array();
		if ( in_array( 'date', $columns, true ) ) {
			$details['date'] = $post->post_date; }
		if ( in_array( 'author', $columns, true ) ) {
			$author            = get_userdata( (int) $post->post_author );
			$details['author'] = $author ? $author->display_name : ''; }
		if ( array_intersect( $columns, array( 'excerpt', 'category' ) ) ) {
			$record = $this->pcov_content->pcov_read(
				$actor,
				$this->pcov_target( $row ),
				array(
					'form_id'       => $form['form_id'],
					'form_revision' => $form['revision'],
				)
			);
			if ( is_wp_error( $record ) ) {
				return $record; }
			foreach ( $form['schema']['fields'] ?? array() as $field ) {
				if ( ! array_key_exists( $field['id'], $record['values'] ) ) {
					continue; }
				if ( 'post_core' === $field['binding']['kind'] && 'post_excerpt' === $field['binding']['key'] && in_array( 'excerpt', $columns, true ) ) {
					$details['excerpt'] = wp_strip_all_tags( (string) $record['values'][ $field['id'] ] ); }
				if ( 'taxonomy' === $field['binding']['kind'] && 'category' === $field['binding']['key'] && in_array( 'category', $columns, true ) ) {
					$names = array();
					foreach ( $record['values'][ $field['id'] ] as $term_id ) {
						$term = get_term( $term_id, 'category' );
						if ( $term instanceof \WP_Term ) {
							$names[] = $term->name; }
					}
					$details['category'] = implode( ', ', $names );
				}
			}
		}
		return $details;
	}
	/**
	 * Enumerates only the owner's finite configured tag choices for this content type.
	 *
	 * @since 0.1.0
	 * @param array $settings Saved dashboard choices.
	 * @param array $form Current enabled form.
	 * @return array Finite existing tag labels without global counts.
	 */
	private function pcov_tag_options( array $settings, array $form ): array {
		if ( ! $settings['filter_tag_ids'] || ! is_object_in_taxonomy( $form['target']['type'], 'post_tag' ) ) {
			return array(); }
		$result = array();
		foreach ( $settings['filter_tag_ids'] as $id ) {
			$term = is_int( $id ) && $id > 0 ? get_term( $id, 'post_tag' ) : null;
			if ( $term instanceof \WP_Term && 'post_tag' === $term->taxonomy ) {
				$result[] = array(
					'id'    => $term->term_id,
					'label' => $term->name,
				); }
		}
		return $result;
	}
	/**
	 * Produces an exact native target identity.
	 *
	 * @since 0.1.0
	 * @param array $row Current summary.
	 * @return array Native target.
	 */
	private function pcov_target( array $row ): array {
		return array(
			'kind'     => 'post',
			'type'     => $row['type'],
			'id'       => $row['id'],
			'revision' => $row['revision'],
		); }
	/**
	 * Exposes public links only for actually public readable content.
	 *
	 * @since 0.1.0
	 * @param array $row Authorized summary.
	 * @return string|null Safe public URL or no link.
	 */
	private function pcov_public_link( array $row ): ?string {
		$post = get_post( $row['id'] );
		if ( ! $post instanceof \WP_Post || ! is_post_publicly_viewable( $post ) || '' !== $post->post_password ) {
			return null; }
		$url = get_permalink( $post );
		return is_string( $url ) ? $this->pcov_local_url( $url ) : null;
	}
	/**
	 * Validates positive native integers without truncation or coercion.
	 *
	 * @since 0.1.0
	 * @param mixed $value Typed JSON or native query integer.
	 * @return int|null Positive bounded integer.
	 */
	private function pcov_positive( mixed $value ): ?int {
		if ( is_string( $value ) && preg_match( '/\A[1-9][0-9]{0,15}\z/D', $value ) && strlen( $value ) <= strlen( (string) PHP_INT_MAX ) && ( strlen( $value ) < strlen( (string) PHP_INT_MAX ) || strcmp( $value, (string) PHP_INT_MAX ) <= 0 ) ) {
			$value = (int) $value; }
		return is_int( $value ) && $value > 0 && $value <= 9007199254740991 ? $value : null;
	}
	/**
	 * Keeps browser destinations on the verified public origin.
	 *
	 * @since 0.1.0
	 * @param string $url Candidate root-generated URL.
	 * @return string|null Valid local URL.
	 */
	private function pcov_local_url( string $url ): ?string {
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $parts ) || ! is_array( $home ) || ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) || ( $parts['scheme'] ?? '' ) !== ( $home['scheme'] ?? '' ) || ( $parts['host'] ?? '' ) !== ( $home['host'] ?? '' ) || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) || preg_match( '~/(?:wp-admin|wp-login\.php)(?:/|$)~', $parts['path'] ?? '' ) ) {
			return null; }
		return $url;
	}
	/**
	 * Filters actual root transport URLs; missing routes remain unavailable.
	 *
	 * @since 0.1.0
	 * @param array $context Root-owned request context.
	 * @return array Finite safe browser transport configuration.
	 */
	private function pcov_transport( array $context ): array {
		$result = array( 'nonce' => is_string( $context['nonce'] ?? null ) ? $context['nonce'] : '' );
		foreach ( array( 'list_url', 'editor_url', 'action_url', 'preferences_url', 'page_url' ) as $key ) {
			$result[ $key ] = is_string( $context[ $key ] ?? null ) ? $this->pcov_local_url( $context[ $key ] ) : null; }
		if ( '' === $result['nonce'] ) {
			foreach ( array( 'list_url', 'editor_url', 'action_url', 'preferences_url' ) as $key ) {
				$result[ $key ] = null; }
		}
		return $result;
	}
	/**
	 * Returns safe customer feedback without private records or request values.
	 *
	 * @since 0.1.0
	 * @param string $code Stable error identity.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe denial.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			'pcov_associated_form_unavailable' === $code ? __( 'The original content form is unavailable or is not allowed in this dashboard. Ask the site owner to restore its form association.', 'portalcove' ) : __( 'This content view or action is unavailable. Refresh the page or ask the site owner to check its configuration.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => 503 === $status,
			)
		); }
}
