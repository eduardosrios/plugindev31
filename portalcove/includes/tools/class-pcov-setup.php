<?php
/**
 * Explicit guided setup and non-destructive missing-page repair.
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
 * Creates only missing system artifacts, preserving every existing page and setting.
 *
 * @since 0.1.0
 */
final class Pcov_Setup {
	/**
	 * Protected settings and definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_repository;
	/**
	 * Shared current actor issuer.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Fresh product authorization.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Durable setup receipts and actual artifact checkpoints.
	 *
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Actual dashboard validation and persistence.
	 *
	 * @var Pcov_Navigation
	 */
	private Pcov_Navigation $pcov_navigation;
	/**
	 * Fixed login, registration and password_reset content/readiness callbacks.
	 *
	 * @var array
	 */
	private array $pcov_pages;
	/**
	 * Current-site ownership lookup connection.
	 *
	 * @var \wpdb
	 */
	private \wpdb $pcov_database;
	/**
	 * Fixed role to existing General settings key.
	 *
	 * @var array
	 */
	private const PCOV_ROLES = array(
		'portal'         => 'portal_page_id',
		'login'          => 'login_page_id',
		'registration'   => 'registration_page_id',
		'password_reset' => 'password_reset_page_id',
	);

	/**
	 * Receives actual repositories and fixed root-owned dynamic authentication bindings.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $repository Protected configuration storage.
	 * @param Pcov_ActorResolver        $actors Shared current actor authority.
	 * @param Pcov_Policy               $policy Fresh native and saved product policy.
	 * @param Pcov_OperationRepository  $operations Durable intent-bound journal.
	 * @param Pcov_Navigation           $navigation Actual saved dashboard service.
	 * @param \wpdb                     $database Current-site ownership lookup connection.
	 * @param array                     $pages Finite role callbacks(array actor): {ready:bool,content:string,message:string}. No credential HTML or tokens.
	 * @throws \InvalidArgumentException When a trusted page adapter is invalid.
	 */
	public function __construct( Pcov_DefinitionRepository $repository, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_OperationRepository $operations, Pcov_Navigation $navigation, \wpdb $database, array $pages = array() ) {
		foreach ( $pages as $role => $callback ) {
			if ( ! in_array( $role, array( 'login', 'registration', 'password_reset' ), true ) || ! is_callable( $callback ) ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove setup page adapter.' );
			}
		}
		$this->pcov_repository = $repository;
		$this->pcov_actors     = $actors;
		$this->pcov_policy     = $policy;
		$this->pcov_operations = $operations;
		$this->pcov_navigation = $navigation;
		$this->pcov_pages      = $pages;
		$this->pcov_database   = $database;
	}

	/**
	 * Returns stable distinct management paths without occupying existing public routes.
	 *
	 * @since 0.1.0
	 * @return array Fixed public-to-management route names for actual module composition.
	 */
	public static function pcov_management_routes(): array {
		return array(
			'events'     => 'manage-events',
			'newsletter' => 'manage-newsletters',
		);
	}

	/**
	 * Reports actual page/configuration state and an exact, reviewable setup plan.
	 *
	 * @since 0.1.0
	 * @param array $input Optional pages role => keep|create|positive page ID, dashboard_id, layout and shell.
	 * @return array|\WP_Error Current safe plan with exact-report nonce and settings revision.
	 */
	public function pcov_report( array $input = array() ): array|\WP_Error {
		$actor = $this->pcov_authorize( 'pcov_report_read' );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( array_diff( array_keys( $input ), array( 'pages', 'dashboard_id', 'layout', 'shell' ) ) || ( isset( $input['pages'] ) && ( ! is_array( $input['pages'] ) || array_diff( array_keys( $input['pages'] ), array_keys( self::PCOV_ROLES ) ) ) ) ) {
			return $this->pcov_error( 'pcov_invalid_setup', 422 );
		}
		$general = $this->pcov_repository->pcov_get_settings( 'general' );
		if ( is_wp_error( $general ) ) {
			return $general;
		}
		$selection = array(
			'pages'        => array(),
			'dashboard_id' => $input['dashboard_id'] ?? 0,
			'layout'       => $input['layout'] ?? 'sidebar',
			'shell'        => $input['shell'] ?? 'contained',
		);
		if ( ! is_int( $selection['dashboard_id'] ) || $selection['dashboard_id'] < 0 || $selection['dashboard_id'] > 9007199254740991 || ! in_array( $selection['layout'], array( 'sidebar', 'horizontal' ), true ) || ! in_array( $selection['shell'], array( 'contained', 'canvas' ), true ) ) {
			return $this->pcov_error( 'pcov_invalid_setup', 422 );
		}
		if ( $selection['dashboard_id'] > 0 ) {
			$dashboard = $this->pcov_navigation->pcov_load( $selection['dashboard_id'] );
			if ( is_wp_error( $dashboard ) ) {
				return $dashboard;
			}
		}
		$items    = array();
		$assigned = array();
		foreach ( self::PCOV_ROLES as $role => $key ) {
			$id = $general['values'][ $key ] ?? 0;
			if ( ! is_int( $id ) || $id < 0 || $id > 9007199254740991 ) {
				return $this->pcov_error( 'pcov_invalid_configuration', 503 );
			}
			$page  = $id > 0 ? get_post( $id ) : null;
			$valid = $this->pcov_valid_page( $page );
			if ( $valid && 'portal' === $role ) {
				$valid = ! is_wp_error( $this->pcov_portal_dashboard( $page ) );
			}
			$choice = $input['pages'][ $role ] ?? ( $valid ? 'keep' : 'create' );
			if ( ! in_array( $choice, array( 'keep', 'create' ), true ) && ( ! is_int( $choice ) || $choice < 1 || $choice > 9007199254740991 || ! $this->pcov_valid_page( get_post( $choice ) ) || ! current_user_can( 'edit_post', $choice ) ) ) {
				return $this->pcov_error( 'pcov_invalid_setup_page', 422 );
			}
			if ( is_int( $choice ) && 'portal' === $role && is_wp_error( $this->pcov_portal_dashboard( get_post( $choice ) ) ) ) {
				return $this->pcov_error( 'pcov_setup_invalid_portal', 422 );
			}
			if ( 'create' === $choice && $valid ) {
				return $this->pcov_error( 'pcov_page_already_configured', 409 );
			}
			$assigned_id = is_int( $choice ) ? $choice : ( 'keep' === $choice ? $id : 0 );
			if ( $assigned_id > 0 && isset( $assigned[ $assigned_id ] ) ) {
				return $this->pcov_error( 'pcov_setup_page_conflict', 422 );
			}
			if ( $assigned_id > 0 ) {
				$assigned[ $assigned_id ] = $role;
			}
			$selection['pages'][ $role ] = $choice;
			$binding                     = $this->pcov_binding( $role, $actor );
			$items[]                     = array(
				'role'      => $role,
				'page_id'   => $id,
				'status'    => $valid ? 'ok' : 'warning',
				'url'       => $valid ? get_permalink( $page ) : '',
				'edit_url'  => $page instanceof \WP_Post && current_user_can( 'edit_post', $page->ID ) ? get_edit_post_link( $page->ID, 'raw' ) : '',
				'ready'     => ! is_wp_error( $binding ),
				'message'   => is_wp_error( $binding ) ? $binding->get_error_message() : $binding['message'],
				'selection' => $choice,
			);
		}
		$key = hash(
			'sha256',
			(string) wp_json_encode(
				array(
					'revision'  => $general['revision'],
					'selection' => $selection,
					'items'     => $items,
				)
			)
		);
		return array(
			'revision'     => $general['revision'],
			'selection'    => $selection,
			'items'        => $items,
			'report_key'   => $key,
			'nonce'        => wp_create_nonce( 'pcov_setup_' . $key ),
			'operation_id' => wp_generate_uuid4(),
			'site_url'     => home_url( '/' ),
			'logout_url'   => wp_logout_url( home_url( '/' ) ),
		);
	}

	/**
	 * Executes only an explicit unchanged report under a native serialized setup lock.
	 *
	 * @since 0.1.0
	 * @param array  $input Exact reviewed typed selection.
	 * @param int    $expected_revision Exact General settings revision.
	 * @param string $report_key Reviewed report digest.
	 * @param string $nonce Native nonce bound to that report.
	 * @param string $operation_id Stable request operation key, reused after uncertainty.
	 * @return array|\WP_Error Durable actual result or safe non-destructive failure.
	 */
	public function pcov_apply( array $input, int $expected_revision, string $report_key, string $nonce, string $operation_id ): array|\WP_Error {
		$actor = $this->pcov_authorize( 'pcov_tool_run' );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $report_key ) || ! wp_verify_nonce( $nonce, 'pcov_setup_' . $report_key ) || ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $operation_id ) ) {
			return $this->pcov_error( 'pcov_invalid_nonce', 403 );
		}
		if ( ! class_exists( '\WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! \WP_Upgrader::create_lock( 'pcov_setup', HOUR_IN_SECONDS ) ) {
			return $this->pcov_error( 'pcov_setup_busy', 409 );
		}
		try {
			$receipt = $this->pcov_operations->pcov_claim_operation(
				$actor,
				array(
					'operation_id' => $operation_id,
					'operation'    => 'pcov_tool_run',
				),
				array(
					'kind'     => 'definition',
					'id'       => 'general',
					'revision' => null,
				),
				array(
					'selection'         => self::pcov_journal_selection( $input ),
					'expected_revision' => $expected_revision,
					'report_key'        => $report_key,
				)
			);
			if ( is_wp_error( $receipt ) && 'pcov_operation_uncertain' === $receipt->get_error_code() ) {
				$receipt = $this->pcov_operations->pcov_read_operation( $operation_id );
			}
			if ( is_wp_error( $receipt ) || ! is_array( $receipt ) || ( 'claimed' !== ( $receipt['state'] ?? null ) && 'completed' !== ( $receipt['state'] ?? null ) ) ) {
				return is_wp_error( $receipt ) ? $receipt : $this->pcov_error( 'pcov_setup_uncertain', 409 );
			}
			if ( 'completed' === $receipt['state'] ) {
				return $receipt['result'];
			}
			$report = $this->pcov_report( $input );
			if ( is_wp_error( $report ) ) {
				return $report;
			}
			if ( $expected_revision !== $report['revision'] || ! hash_equals( $report_key, $report['report_key'] ) ) {
				return $this->pcov_error( 'pcov_setup_changed', 409 );
			}
			$policy = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_settings_save',
				array(
					'kind'     => 'definition',
					'type'     => 'general',
					'id'       => null,
					'revision' => $expected_revision,
				),
				array()
			);
			if ( is_wp_error( $policy ) ) {
				return $policy;
			}
			foreach ( self::PCOV_ROLES as $role => $key ) {
				if ( 'keep' !== $report['selection']['pages'][ $role ] ) {
					$binding = $this->pcov_binding( $role, $actor );
					if ( is_wp_error( $binding ) ) {
						return $binding;
					}
				}
			}
			$dashboard_id = $report['selection']['dashboard_id'];
			if ( 'create' === $report['selection']['pages']['portal'] && 0 === $dashboard_id ) {
				$dashboard = $this->pcov_starter( $actor, $report['selection'], $operation_id );
				if ( is_wp_error( $dashboard ) ) {
					return $dashboard;
				}
				$dashboard_id = $dashboard['id'];
			}
			$values  = array();
			$created = array();
			foreach ( self::PCOV_ROLES as $role => $key ) {
				$choice = $report['selection']['pages'][ $role ];
				if ( 'keep' === $choice ) {
					continue;
				}
				if ( is_int( $choice ) ) {
					$values[ $key ] = $choice;
					continue;
				}
				$binding = $this->pcov_binding( $role, $actor );
				if ( is_wp_error( $binding ) ) {
					return $binding;
				}
				$content = 'portal' === $role ? '[pcov_portal id="' . $dashboard_id . '"]' : $binding['content'];
				$page    = $this->pcov_page( $actor, $role, $content, $operation_id );
				if ( is_wp_error( $page ) ) {
					return $page;
				}
				$values[ $key ]   = $page['id'];
				$created[ $role ] = $page['id'];
				$receipt          = $this->pcov_operations->pcov_checkpoint_operation(
					$operation_id,
					$receipt['revision'],
					array(
						'phase'    => 'persisted',
						'resource' => array(
							'kind'     => 'post',
							'id'       => $page['id'],
							'revision' => null,
						),
					)
				);
				if ( is_wp_error( $receipt ) ) {
					return $receipt;
				}
			}
			$saved = array() === $values ? array( 'revision' => $expected_revision ) : $this->pcov_repository->pcov_cas_settings(
				'general',
				array(
					'values'         => $values,
					'secret_updates' => array(),
					'clear_secrets'  => array(),
				),
				$expected_revision
			);
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$result    = array(
				'operation_id' => $operation_id,
				'effect'       => array() === $values ? 'unchanged' : 'updated',
				'resource'     => array(
					'kind'     => 'definition',
					'id'       => 'general',
					'revision' => $saved['revision'] > 0 ? $saved['revision'] : null,
				),
				'state'        => 'completed',
				'data'         => array(
					'page_ids'          => self::pcov_page_ids( $created ),
					'assigned_page_ids' => self::pcov_page_ids( $values ),
					'dashboard_id'      => $dashboard_id,
					'settings_revision' => $saved['revision'],
				),
				'warnings'     => array(),
			);
			$completed = $this->pcov_operations->pcov_complete_operation( $operation_id, $receipt['revision'], $result );
			return is_wp_error( $completed ) ? $completed : $completed['result'];
		} finally {
			\WP_Upgrader::release_lock( 'pcov_setup' );
		}
	}

	/**
	 * Encodes static page-role selectors without sensitive-looking map keys.
	 *
	 * @since 0.1.0
	 * @param array $selection Validated exact setup selection.
	 * @return array Nonsecret deterministic journal intent.
	 */
	private static function pcov_journal_selection( array $selection ): array {
		$pages = array();
		foreach ( array_keys( self::PCOV_ROLES ) as $role ) {
			$pages[] = array(
				'role'   => $role,
				'choice' => $selection['pages'][ $role ],
			);
		}
		return array(
			'pages'        => $pages,
			'dashboard_id' => $selection['dashboard_id'],
			'layout'       => $selection['layout'],
			'shell'        => $selection['shell'],
		);
	}
	/**
	 * Returns actual page references with explicit role values.
	 *
	 * @since 0.1.0
	 * @param array $ids Exact role or General page-setting key to native page identifier.
	 * @return array<array{role:string,page_id:int}> Finite nonsecret references.
	 */
	private static function pcov_page_ids( array $ids ): array {
		$result = array();
		foreach ( self::PCOV_ROLES as $role => $key ) {
			if ( array_key_exists( $role, $ids ) ) {
				$result[] = array(
					'role'    => $role,
					'page_id' => $ids[ $role ],
				); } elseif ( array_key_exists( $key, $ids ) ) {
					$result[] = array(
						'role'    => $role,
						'page_id' => $ids[ $key ],
					); }
		}
		return $result;
	}

	/**
	 * Creates an original owner-only starter using the real native Content destination.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current setup administrator.
	 * @param array  $selection Validated layout and shell choices.
	 * @param string $operation_id Parent journal key.
	 * @return array|\WP_Error Actual dashboard reference.
	 */
	private function pcov_starter( array $actor, array $selection, string $operation_id ): array|\WP_Error {
		$owned = $this->pcov_owned( 'starter_dashboard', Pcov_DefinitionTypes::pcov_post_type( 'dashboard' ) );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		if ( count( $owned ) > 1 ) {
			return $this->pcov_error( 'pcov_setup_ambiguous_dashboard', 409 );
		}
		if ( 1 === count( $owned ) ) {
			$association = get_post_meta( $owned[0]->ID, '_pcov_setup_operation', true );
			$prior       = is_string( $association ) ? $this->pcov_operations->pcov_read_operation( $association ) : null;
			$loaded      = $this->pcov_navigation->pcov_load( $owned[0]->ID );
			if ( is_array( $prior ) && 'claimed' === ( $prior['state'] ?? null ) && null === ( $prior['resource'] ?? null ) && is_array( $loaded ) ) {
				$prior = $this->pcov_operations->pcov_checkpoint_operation(
					$association,
					$prior['revision'],
					array(
						'phase'    => 'persisted',
						'resource' => array(
							'kind'     => 'dashboard',
							'id'       => $owned[0]->ID,
							'revision' => $loaded['definition']['revision'],
						),
					)
				);
			}
			if ( is_array( $prior ) && ( $prior['resource']['id'] ?? null ) === $owned[0]->ID && ! is_wp_error( $loaded ) ) {
				return array( 'id' => $owned[0]->ID );
			}
			return $this->pcov_error( 'pcov_setup_unverified_dashboard', 409 );
		}
		$key     = hash( 'sha256', $operation_id . ':dashboard' );
		$receipt = $this->pcov_operations->pcov_claim_operation(
			$actor,
			array(
				'operation_id' => $key,
				'operation'    => 'pcov_tool_run',
			),
			array(
				'kind'     => 'dashboard',
				'id'       => null,
				'revision' => null,
			),
			array(
				'layout' => $selection['layout'],
				'shell'  => $selection['shell'],
			)
		);
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( 'completed' === $receipt['state'] ) {
			return $receipt['resource'];
		}
		$access     = array(
			'audience' => array(
				'authentication' => 'logged_in',
				'roles'          => array(),
				'user_ids'       => array( $actor['user_id'] ),
			),
			'plan_ids' => array(),
		);
		$definition = $this->pcov_navigation->pcov_save(
			null,
			array(
				'title'      => __( 'My portal', 'portalcove' ),
				'access'     => $access,
				'layout'     => $selection['layout'],
				'shell'      => $selection['shell'],
				'home_panel' => 'content',
				'panels'     => array(
					array(
						'id'          => 'content',
						'label'       => __( 'Content', 'portalcove' ),
						'access'      => $access,
						'destination' => array(
							'type'    => 'native',
							'surface' => 'posts',
							'params'  => array( 'post_type' => 'post' ),
						),
					),
				),
			),
			null,
			'enabled',
			wp_create_nonce( 'pcov_dashboard_save' )
		);
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}
		update_post_meta( $definition['id'], '_pcov_system_page', 'starter_dashboard' );
		update_post_meta( $definition['id'], '_pcov_setup_operation', $key );
		$resource = array(
			'kind'     => 'dashboard',
			'id'       => $definition['id'],
			'revision' => $definition['revision'],
		);
		$next     = $this->pcov_operations->pcov_checkpoint_operation(
			$key,
			$receipt['revision'],
			array(
				'phase'    => 'persisted',
				'resource' => $resource,
			)
		);
		if ( is_wp_error( $next ) ) {
			return $next;
		}
		if ( 'starter_dashboard' !== get_post_meta( $definition['id'], '_pcov_system_page', true ) || get_post_meta( $definition['id'], '_pcov_setup_operation', true ) !== $key ) {
			return $this->pcov_error( 'pcov_setup_uncertain', 409 );
		}
		$result    = array(
			'operation_id' => $key,
			'effect'       => 'created',
			'resource'     => $resource,
			'state'        => 'completed',
			'data'         => array(),
			'warnings'     => array(),
		);
		$completed = $this->pcov_operations->pcov_complete_operation( $key, $next['revision'], $result );
		return is_wp_error( $completed ) ? $completed : $resource;
	}

	/**
	 * Reuses a proven owned role page or creates one without touching an occupied route.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current setup administrator.
	 * @param string $role Exact system role.
	 * @param string $content Newly created static content only.
	 * @param string $operation_id Parent operation key.
	 * @return array|\WP_Error Actual native page reference.
	 */
	private function pcov_page( array $actor, string $role, string $content, string $operation_id ): array|\WP_Error {
		$owned = $this->pcov_owned( $role, 'page' );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		if ( count( $owned ) > 1 ) {
			return $this->pcov_error( 'pcov_setup_ambiguous_page', 409 );
		}
		if ( 1 === count( $owned ) ) {
			$page        = $owned[0];
			$association = get_post_meta( $page->ID, '_pcov_setup_operation', true );
			$receipt     = is_string( $association ) ? $this->pcov_operations->pcov_read_operation( $association ) : null;
			if ( is_array( $receipt ) && 'claimed' === ( $receipt['state'] ?? null ) && null === ( $receipt['resource'] ?? null ) ) {
				$receipt = $this->pcov_operations->pcov_checkpoint_operation(
					$association,
					$receipt['revision'],
					array(
						'phase'    => 'persisted',
						'resource' => array(
							'kind'     => 'post',
							'id'       => $page->ID,
							'revision' => null,
						),
					)
				);
			}
			if ( is_array( $receipt ) && ( $receipt['resource']['id'] ?? null ) === $page->ID && 'post' === ( $receipt['resource']['kind'] ?? null ) && $this->pcov_valid_page( $page ) && current_user_can( 'edit_post', $page->ID ) ) {
				if ( 'portal' === $role && is_wp_error( $this->pcov_portal_dashboard( $page ) ) ) {
					return $this->pcov_error( 'pcov_setup_invalid_portal', 409 );
				}
				return array( 'id' => $page->ID );
			}
			return $this->pcov_error( 'pcov_setup_unverified_page', 409 );
		}
		$slug = 'portalcove-' . str_replace( '_', '-', $role );
		if ( get_page_by_path( $slug, OBJECT, 'page' ) ) {
			return $this->pcov_error( 'pcov_setup_route_occupied', 409 );
		}
		$key     = hash( 'sha256', $operation_id . ':page:' . $role );
		$receipt = $this->pcov_operations->pcov_claim_operation(
			$actor,
			array(
				'operation_id' => $key,
				'operation'    => 'pcov_tool_run',
			),
			array(
				'kind'     => 'post',
				'id'       => null,
				'revision' => null,
			),
			array(
				'role'           => $role,
				'content_digest' => hash( 'sha256', $content ),
			)
		);
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( 'completed' === $receipt['state'] ) {
			$page = get_post( $receipt['resource']['id'] );
			return $this->pcov_valid_page( $page ) ? array( 'id' => $page->ID ) : $this->pcov_error( 'pcov_setup_changed', 409 );
		}
		$titles = array(
			'portal'         => __( 'Portal', 'portalcove' ),
			'login'          => __( 'Sign in', 'portalcove' ),
			'registration'   => __( 'Create account', 'portalcove' ),
			'password_reset' => __( 'Reset password', 'portalcove' ),
		);
		$id     = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_title'     => $titles[ $role ],
					'post_name'      => $slug,
					'post_content'   => wp_kses_post( $content ),
					'post_author'    => $actor['user_id'],
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
					'meta_input'     => array(
						'_pcov_system_page'     => $role,
						'_pcov_setup_operation' => $key,
					),
				)
			),
			true
		);
		if ( is_wp_error( $id ) || ! is_int( $id ) || $id < 1 ) {
			return is_wp_error( $id ) ? $id : $this->pcov_error( 'pcov_setup_failed', 503 );
		}
		$resource = array(
			'kind'     => 'post',
			'id'       => $id,
			'revision' => null,
		);
		$next     = $this->pcov_operations->pcov_checkpoint_operation(
			$key,
			$receipt['revision'],
			array(
				'phase'    => 'persisted',
				'resource' => $resource,
			)
		);
		if ( is_wp_error( $next ) ) {
			return $next;
		}
		$actual = get_post( $id );
		if ( ! $this->pcov_valid_page( $actual ) || get_post_meta( $id, '_pcov_system_page', true ) !== $role || get_post_meta( $id, '_pcov_setup_operation', true ) !== $key || ( 'portal' === $role && is_wp_error( $this->pcov_portal_dashboard( $actual ) ) ) ) {
			return $this->pcov_error( 'pcov_setup_uncertain', 409 );
		}
		$completed = $this->pcov_operations->pcov_complete_operation(
			$key,
			$next['revision'],
			array(
				'operation_id' => $key,
				'effect'       => 'created',
				'resource'     => $resource,
				'state'        => 'completed',
				'data'         => array( 'role' => $role ),
				'warnings'     => array(),
			)
		);
		return is_wp_error( $completed ) ? $completed : array( 'id' => $id );
	}

	/**
	 * Finds at most two owned IDs by the indexed native metadata key, then loads native objects.
	 *
	 * @since 0.1.0
	 * @param string $role Fixed system role or starter_dashboard.
	 * @param string $post_type Fixed page or protected dashboard type.
	 * @return array|\WP_Error Native objects or a safe ownership inspection failure.
	 */
	private function pcov_owned( string $role, string $post_type ): array|\WP_Error {
		$ids = $this->pcov_database->get_col( $this->pcov_database->prepare( 'SELECT DISTINCT p.ID FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = %s AND p.post_status NOT IN (%s, %s) ORDER BY p.ID ASC LIMIT 2', $this->pcov_database->postmeta, $this->pcov_database->posts, '_pcov_system_page', $role, $post_type, 'trash', 'auto-draft' ) );
		if ( '' !== $this->pcov_database->last_error || ! is_array( $ids ) ) {
			return $this->pcov_error( 'pcov_setup_unavailable', 503 );
		}
		$pages = array();
		foreach ( $ids as $id ) {
			$page = get_post( (int) $id );
			if ( ! $page instanceof \WP_Post ) {
				return $this->pcov_error( 'pcov_setup_changed', 409 );
			}
			$pages[] = $page;
		}
		return $pages;
	}

	/**
	 * Reads a real role renderer's readiness; unavailable auth never becomes a working page.
	 *
	 * @since 0.1.0
	 * @param string $role Fixed system page role.
	 * @param array  $actor Current trusted actor.
	 * @return array|\WP_Error Safe static content/readiness descriptor.
	 */
	private function pcov_binding( string $role, array $actor ): array|\WP_Error {
		if ( 'portal' === $role ) {
			return array(
				'ready'   => true,
				'content' => '',
				'message' => __( 'The saved dashboard supplies the portal, site link and sign-out action.', 'portalcove' ),
			);
		}
		$result = isset( $this->pcov_pages[ $role ] ) ? call_user_func( $this->pcov_pages[ $role ], $actor ) : null;
		if ( ! is_array( $result ) || true !== ( $result['ready'] ?? false ) || ! is_string( $result['content'] ?? null ) || strlen( $result['content'] ) > 10000 || ! is_string( $result['message'] ?? null ) ) {
			return $this->pcov_error( 'pcov_setup_renderer_unavailable', 503 );
		}
		return $result;
	}

	/**
	 * Verifies that an existing portal page contains an actual enabled authorized dashboard.
	 *
	 * @since 0.1.0
	 * @param \WP_Post $page Existing selected native page.
	 * @return int|\WP_Error Actual saved dashboard ID or an unusable-page error.
	 */
	private function pcov_portal_dashboard( \WP_Post $page ): int|\WP_Error {
		$ids = array();
		if ( preg_match_all( '/' . get_shortcode_regex( array( 'pcov_portal' ) ) . '/s', $page->post_content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				if ( '[' === $match[1] || ']' === $match[6] ) {
					continue;
				}
				$attributes = shortcode_parse_atts( $match[3] );
				$value      = is_array( $attributes ) ? ( $attributes['id'] ?? null ) : null;
				if ( is_string( $value ) && preg_match( '/^[1-9][0-9]{0,15}$/D', $value ) && (float) $value <= 9007199254740991 ) {
					$ids[] = (int) $value;
				}
			}
		}
		$blocks = parse_blocks( $page->post_content );
		while ( $blocks ) {
			$block = array_pop( $blocks );
			if ( 'portalcove/portal' === ( $block['blockName'] ?? null ) && is_int( $block['attrs']['id'] ?? null ) && $block['attrs']['id'] > 0 ) {
				$ids[] = $block['attrs']['id'];
			}
			foreach ( $block['innerBlocks'] ?? array() as $inner ) {
				$blocks[] = $inner;
			}
		}
		foreach ( array_unique( $ids ) as $id ) {
			if ( ! is_wp_error( $this->pcov_navigation->pcov_load( $id ) ) ) {
				return $id;
			}
		}
		return $this->pcov_error( 'pcov_setup_invalid_portal', 422 );
	}

	/**
	 * Checks an actual unprotected published same-site page without changing it.
	 *
	 * @since 0.1.0
	 * @param mixed $page Current native post object or absence.
	 * @return bool Whether the page is an eligible public route.
	 */
	private function pcov_valid_page( mixed $page ): bool {
		return $page instanceof \WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password && Pcov_Context::pcov_local_url( (string) get_permalink( $page ) );
	}

	/**
	 * Rechecks native capabilities and current operation policy for every public entry.
	 *
	 * @since 0.1.0
	 * @param string $operation Fixed report or tool operation.
	 * @return array|\WP_Error Fresh actor or denial.
	 */
	private function pcov_authorize( string $operation ): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) || ! current_user_can( 'edit_pages' ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 );
		}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => 'general',
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		return is_wp_error( $decision ) ? $decision : $actor;
	}

	/**
	 * Returns a safe failure without credentials, raw input or native database details.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed failure identifier.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Customer-safe error.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		$messages = array(
			'pcov_setup_page_conflict'        => __( 'Choose a different page for each system role so sign-in, registration, password reset and the portal have distinct working routes.', 'portalcove' ),
			'pcov_setup_renderer_unavailable' => __( 'This system page is waiting for its configured authentication or registration handler.', 'portalcove' ),
			'pcov_setup_route_occupied'       => __( 'A system page path is already in use. Select an existing eligible page in the setup plan; its content will be preserved.', 'portalcove' ),
			'pcov_setup_ambiguous_page'       => __( 'More than one owned page has this system role. Select the intended existing page before continuing.', 'portalcove' ),
			'pcov_setup_ambiguous_dashboard'  => __( 'More than one starter dashboard exists. Select the intended saved dashboard before continuing.', 'portalcove' ),
			'pcov_setup_invalid_portal'       => __( 'The portal page needs an enabled PortalCove portal placement. Edit that page or select another configured portal page.', 'portalcove' ),
			'pcov_setup_unverified_page'      => __( 'This owned page has an incomplete operation association. Review it and explicitly select the existing page; its content will be preserved.', 'portalcove' ),
			'pcov_setup_unverified_dashboard' => __( 'The existing starter needs review. Select an enabled saved dashboard instead of creating a duplicate.', 'portalcove' ),
			'pcov_setup_changed'              => __( 'Setup state changed. Review a fresh plan before applying changes.', 'portalcove' ),
			'pcov_setup_busy'                 => __( 'Another setup operation is in progress. Refresh its current status before trying again.', 'portalcove' ),
			'pcov_setup_uncertain'            => __( 'The previous setup outcome needs review. Refresh the current report before creating anything else.', 'portalcove' ),
		);
		$message  = $messages[ $code ] ?? __( 'Setup could not continue safely. Review the current report and existing pages before trying again.', 'portalcove' );
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
