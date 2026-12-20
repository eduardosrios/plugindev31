<?php
/**
 * Explicit current application providers for native placements.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Connects saved portals to actual authorization and shell rendering.
 *
 * @since 0.1.0
 */
final class Pcov_PlacementProviders {
	/**
	 * Current protected definitions.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Shared current actor issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current operation policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressPolicy
	 */
	private Pcov_WordPressPolicy $pcov_policy;
	/**
	 * Actual public portal shell.
	 *
	 * @since 0.1.0
	 * @var Pcov_Shell
	 */
	private Pcov_Shell $pcov_shell;
	/**
	 * Actual authorized member form renderer.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormRuntime
	 */
	private Pcov_FormRuntime $pcov_forms;
	/**
	 * Actual saved forms for anonymous guest entry authorization.
	 *
	 * @var Pcov_FormService|null
	 */
	private ?Pcov_FormService $pcov_form_service;

	/**
	 * Actual cookie-bound guest workflow, when composed.
	 *
	 * @var Pcov_GuestModule|null
	 */
	private ?Pcov_GuestModule $pcov_guests;

	/**
	 * Actual current directory authority.
	 *
	 * @var Pcov_Directory|null
	 */
	private ?Pcov_Directory $pcov_directory;

	/**
	 * Actual configured public profile renderer.
	 *
	 * @var Pcov_DirectoryModule|null
	 */
	private ?Pcov_DirectoryModule $pcov_directory_module;

	/**
	 * Binds actual current application services.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository   $definitions Protected definitions.
	 * @param Pcov_WordPressActorResolver $actors Same authority issuer.
	 * @param Pcov_WordPressPolicy        $policy Current common policy.
	 * @param Pcov_Shell                  $shell Actual portal runtime.
	 * @param Pcov_FormRuntime            $forms Actual member forms.
	 * @param Pcov_FormService|null       $form_service Actual saved form loader.
	 * @param Pcov_GuestModule|null       $guests Actual guest coordinator.
	 * @param Pcov_Directory|null         $directory Current directory authority.
	 * @param Pcov_DirectoryModule|null   $directory_module Actual directory renderer.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_WordPressActorResolver $actors, Pcov_WordPressPolicy $policy, Pcov_Shell $shell, Pcov_FormRuntime $forms, ?Pcov_FormService $form_service = null, ?Pcov_GuestModule $guests = null, ?Pcov_Directory $directory = null, ?Pcov_DirectoryModule $directory_module = null ) {
		$this->pcov_definitions      = $definitions;
		$this->pcov_actors           = $actors;
		$this->pcov_policy           = $policy;
		$this->pcov_shell            = $shell;
		$this->pcov_forms            = $forms;
		$this->pcov_form_service     = $form_service;
		$this->pcov_guests           = $guests;
		$this->pcov_directory        = $directory;
		$this->pcov_directory_module = $directory_module;
	}
	/**
	 * Resolves current session authority for the implemented portal component.
	 *
	 * @since 0.1.0
	 * @param string $component Fixed placement component.
	 * @return array|\WP_Error Fresh actor or dependency refusal.
	 */
	public function pcov_actor( string $component ): array|\WP_Error {
		if ( in_array( $component, array( 'directory', 'profile' ), true ) && 0 === get_current_user_id() ) {
			return $this->pcov_actors->pcov_public( 'directory' );
		}
		if ( 'form' === $component && 0 === get_current_user_id() ) {
			return $this->pcov_actors->pcov_public( 'form' );
		}
		return in_array( $component, array( 'portal', 'form', 'directory', 'profile' ), true ) ? $this->pcov_actors->pcov_current_user() : $this->pcov_unavailable();
	}
	/**
	 * Reads current enabled portal metadata after saved audience authorization.
	 *
	 * @since 0.1.0
	 * @param string $component Fixed placement component.
	 * @param int    $id Actual saved object ID.
	 * @param array  $actor Same resolver-issued actor.
	 * @param array  $context Trusted placement context.
	 * @return array|\WP_Error Safe current metadata or refusal.
	 */
	public function pcov_selection( string $component, int $id, array $actor, array $context ): array|\WP_Error {
		if ( in_array( $component, array( 'directory', 'profile' ), true ) ) {
			if ( null === $this->pcov_directory ) {
				return $this->pcov_unavailable();
			}
			$selection = $this->pcov_directory->pcov_descriptor( $actor, $id );
			if ( is_wp_error( $selection ) ) {
				return $selection;
			}
			unset( $selection['labels'] );
			$selection['component'] = $component;
			return $selection;
		}
		if ( 'form' === $component ) {
			if ( 0 === get_current_user_id() && false === ( $context['preview_only'] ?? true ) && null !== $this->pcov_form_service && null !== $this->pcov_guests ) {
				$form = $this->pcov_form_service->pcov_load( $id );
				if ( ! is_wp_error( $form ) && 'enabled' === $form['status'] && 'post' === $form['target']['kind'] && true === ( $form['workflow']['guest_enabled'] ?? false ) ) {
					$config   = Pcov_GuestScopes::pcov_configuration( $form );
					$decision = is_wp_error( $config ) ? $config : $this->pcov_policy->pcov_decide(
						$actor,
						'pcov_guest_open',
						array(
							'kind'     => 'post',
							'type'     => $form['target']['type'],
							'id'       => null,
							'revision' => null,
						),
						array( 'form' => $form )
					);
					if ( is_wp_error( $decision ) ) {
						return $decision;
					}
					$model = array( 'form' => $form );
				}
			}
			if ( ! isset( $model ) ) {
				$model = $this->pcov_forms->pcov_model( $id, array( 'preview_only' => true === ( $context['preview_only'] ?? false ) ) );
			}
			if ( is_wp_error( $model ) ) {
				return $model; }
			if ( 'enabled' !== $model['form']['status'] ) {
				return $this->pcov_unavailable(); }
			$definition = $this->pcov_definitions->pcov_get_definition( 'form', $id );
			if ( is_wp_error( $definition ) || ! is_array( $definition ) ) {
				return $this->pcov_unavailable(); }
			return array(
				'component' => 'form',
				'id'        => $id,
				'revision'  => $model['form']['revision'],
				'enabled'   => true,
				'label'     => $definition['payload']['name'] ?? $definition['payload']['title'] ?? __( 'Submission form', 'portalcove' ),
			);
		}
		if ( 'portal' !== $component || ! isset( $context['preview_only'] ) || ! is_bool( $context['preview_only'] ) ) {
			return $this->pcov_unavailable(); }
		$definition = $this->pcov_definitions->pcov_get_definition( 'dashboard', $id );
		if ( is_wp_error( $definition ) ) {
			return $definition; }
		if ( ! is_array( $definition ) || 'enabled' !== $definition['state'] ) {
			return new \WP_Error( 'pcov_not_found', __( 'This portal is unavailable.', 'portalcove' ), array( 'status' => 404 ) ); }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_definition_read',
			array(
				'kind'     => 'definition',
				'type'     => 'dashboard',
				'id'       => $id,
				'revision' => $definition['revision'],
			),
			array( 'portal' => true )
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		return array(
			'component' => $component,
			'id'        => $id,
			'revision'  => $definition['revision'],
			'enabled'   => true,
			'label'     => $definition['payload']['title'],
		);
	}
	/**
	 * Requires current configuration-owner authority and native editor rights.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param int    $post_id Actual edited native post.
	 * @param string $component Fixed component.
	 * @param string $action Fixed catalog or preview read.
	 * @return bool|\WP_Error True or genuine denial.
	 */
	public function pcov_editor_authorize( array $actor, int $post_id, string $component, string $action ): bool|\WP_Error {
		if ( ! in_array( $action, array( 'catalog', 'preview' ), true ) || ! user_can( $actor['user_id'], 'edit_post', $post_id ) ) {
			return false; }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_settings_read',
			array(
				'kind'     => 'definition',
				'type'     => 'general',
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		return is_wp_error( $decision ) ? $decision : true;
	}
	/**
	 * Lists actual enabled portal definitions within the authorized editor catalog.
	 *
	 * @since 0.1.0
	 * @param string $component Fixed component.
	 * @param array  $actor Current actor.
	 * @param array  $query Already bounded editor query.
	 * @return array|\WP_Error Scoped objects and actual page count.
	 */
	public function pcov_catalog( string $component, array $actor, array $query ): array|\WP_Error {
		if ( ! in_array( $component, array( 'portal', 'form', 'directory', 'profile' ), true ) ) {
			return $this->pcov_unavailable(); }
		$allowed = $this->pcov_editor_authorize( $actor, $query['editor_post_id'], $component, 'catalog' );
		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : new \WP_Error( 'pcov_forbidden', __( 'This catalog is unavailable.', 'portalcove' ), array( 'status' => 403 ) ); }
		if ( in_array( $component, array( 'directory', 'profile' ), true ) ) {
			$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
			if ( is_wp_error( $settings ) || null === $this->pcov_directory ) {
				return is_wp_error( $settings ) ? $settings : $this->pcov_unavailable();
			}
			$items = array();
			foreach ( array_keys( $settings['values']['directories'] ?? array() ) as $directory_id ) {
				if ( ! is_int( $directory_id ) || 1 > $directory_id ) {
					continue;
				}
				$selection = $this->pcov_directory->pcov_descriptor( $actor, $directory_id );
				if ( is_wp_error( $selection ) || ( '' !== $query['search'] && false === stripos( $selection['label'], $query['search'] ) ) ) {
					continue;
				}
				$items[] = array( 'id' => $directory_id );
			}
			return array(
				'items'       => array_slice( $items, ( $query['page'] - 1 ) * 20, 20 ),
				'total_pages' => (int) ceil( count( $items ) / 20 ),
			);
		}
		$scope = $this->pcov_policy->pcov_scope(
			$actor,
			'pcov_definition_read',
			array(
				'kind' => 'definition',
				'type' => 'form' === $component ? 'form' : 'dashboard',
			),
			array()
		);
		if ( is_wp_error( $scope ) ) {
			return $scope; }
		if ( 'none' === $scope['mode'] || ( 'ids' === $scope['mode'] && array() === $scope['subject_ids'] ) || ( array() !== $scope['states'] && ! in_array( 'enabled', $scope['states'], true ) ) ) {
			return array(
				'items'       => array(),
				'total_pages' => 0,
			); }
		if ( array() !== $scope['excluded_ids'] || ! in_array( $scope['mode'], array( 'ids', 'policy' ), true ) || ( 'policy' === $scope['mode'] && 'pcov_all_definitions' !== $scope['predicate_key'] ) ) {
			return $this->pcov_unavailable(); }
		$args = array(
			'post_type'              => Pcov_DefinitionTypes::pcov_post_type( 'form' === $component ? 'form' : 'dashboard' ),
			'post_status'            => Pcov_DefinitionTypes::pcov_status( 'enabled' ),
			'posts_per_page'         => 20,
			'paged'                  => $query['page'],
			's'                      => $query['search'],
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'fields'                 => 'ids',
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( 'ids' === $scope['mode'] ) {
			$args['post__in'] = $scope['subject_ids']; }
		$results = new \WP_Query( $args );
		return array(
			'items'       => array_map( static fn( $id ): array => array( 'id' => (int) $id ), $results->posts ),
			'total_pages' => (int) $results->max_num_pages,
		);
	}
	/**
	 * Renders the actual current portal on its native embedding page.
	 *
	 * @since 0.1.0
	 * @param int   $id Current saved portal dashboard.
	 * @param array $options Trusted placement options.
	 * @return string|\WP_Error Actual scoped HTML or refusal.
	 */
	public function pcov_render_portal( int $id, array $options ): string|\WP_Error {
		$url = get_permalink( $options['embedding_post_id'] );
		if ( ! is_string( $url ) || ! Pcov_Context::pcov_local_url( $url ) ) {
			return $this->pcov_unavailable(); }
		$query = filter_input_array( INPUT_GET, FILTER_UNSAFE_RAW );
		return $this->pcov_shell->pcov_render( $id, $url, is_array( $query ) ? $query : array() );
	}
	/**
	 * Previews authorized portal structure without resolving native frames or flows.
	 *
	 * @since 0.1.0
	 * @param int   $id Current saved dashboard.
	 * @param array $options Trusted read-only preview options.
	 * @return string|\WP_Error Inert actual saved structure or refusal.
	 */
	public function pcov_preview_portal( int $id, array $options ): string|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$selection = $this->pcov_selection( 'portal', $id, $actor, $options );
		if ( is_wp_error( $selection ) ) {
			return $selection; }
		$definition = $this->pcov_definitions->pcov_get_definition( 'dashboard', $id );
		if ( is_wp_error( $definition ) || ! is_array( $definition ) ) {
			return $this->pcov_unavailable(); }
		$html = '<section><h2>' . esc_html( $selection['label'] ) . '</h2><p>' . esc_html__( 'Portal navigation preview', 'portalcove' ) . '</p><ul>';
		foreach ( $definition['payload']['panels'] as $panel ) {
			$allowed = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_definition_read',
				array(
					'kind'     => 'definition',
					'type'     => 'dashboard',
					'id'       => $id,
					'revision' => $definition['revision'],
				),
				array(
					'portal'   => true,
					'panel_id' => $panel['id'],
				)
			);
			if ( ! is_wp_error( $allowed ) ) {
				$html .= '<li>' . esc_html( $panel['label'] ) . '</li>'; }
		}
		return $html . '</ul></section>';
	}
	/**
	 * Renders the current member form without a second portal shell.
	 *
	 * @since 0.1.0
	 * @param int   $id Saved form ID.
	 * @param array $options Trusted placement identity.
	 * @return string|\WP_Error Actual authorized form or refusal.
	 */
	public function pcov_render_form( int $id, array $options ): string|\WP_Error {
		if ( 0 === get_current_user_id() && null !== $this->pcov_form_service && null !== $this->pcov_guests ) {
			$form = $this->pcov_form_service->pcov_load( $id );
			if ( is_wp_error( $form ) ) {
				return $form;
			}
			if ( 'post' === $form['target']['kind'] && true === ( $form['workflow']['guest_enabled'] ?? false ) ) {
				$current = $this->pcov_guests->pcov_current( $id );
				if ( is_wp_error( $current ) ) {
					return in_array( $current->get_error_code(), array( 'pcov_guest_cookie_missing', 'pcov_not_found', 'pcov_guest_changed' ), true ) ? $this->pcov_guests->pcov_render_entry( $id ) : $current;
				}
			}
		}
		return $this->pcov_forms->pcov_render( $id, array( 'placement_key' => $options['placement_key'] ) );
	}
	/**
	 * Renders an inert saved form preview with no mutation transport.
	 *
	 * @since 0.1.0
	 * @param int   $id Saved form ID.
	 * @param array $options Trusted preview identity.
	 * @return string|\WP_Error Read-only form or refusal.
	 */
	public function pcov_preview_form( int $id, array $options ): string|\WP_Error {
		return $this->pcov_forms->pcov_render(
			$id,
			array(
				'preview_only'  => true,
				'placement_key' => $options['placement_key'],
			)
		);
	}
	/**
	 * Renders the actual current directory on its native embedding page.
	 *
	 * @since 0.1.0
	 * @param int   $id Saved directory identity.
	 * @param array $options Trusted placement context.
	 * @return string|\WP_Error Actual currently authorized directory.
	 */
	public function pcov_render_directory( int $id, array $options ): string|\WP_Error {
		return $this->pcov_directory_placement( $id, $options, false, false );
	}

	/**
	 * Renders only the selected public profile component.
	 *
	 * @since 0.1.0
	 * @param int   $id Saved directory identity.
	 * @param array $options Trusted placement context.
	 * @return string|\WP_Error Actual currently authorized public profile.
	 */
	public function pcov_render_profile( int $id, array $options ): string|\WP_Error {
		return $this->pcov_directory_placement( $id, $options, true, false );
	}

	/**
	 * Previews the actual directory without image commands or the private editor.
	 *
	 * @since 0.1.0
	 * @param int   $id Saved directory identity.
	 * @param array $options Trusted read-only editor context.
	 * @return string|\WP_Error Actual authorized read-only directory.
	 */
	public function pcov_preview_directory( int $id, array $options ): string|\WP_Error {
		return $this->pcov_directory_placement( $id, $options, false, true );
	}

	/**
	 * Previews a public profile through its current directory authority.
	 *
	 * @since 0.1.0
	 * @param int   $id Saved directory identity.
	 * @param array $options Trusted read-only editor context.
	 * @return string|\WP_Error Actual authorized read-only profile.
	 */
	public function pcov_preview_profile( int $id, array $options ): string|\WP_Error {
		return $this->pcov_directory_placement( $id, $options, true, true );
	}

	/**
	 * Preserves native query selectors as untrusted input to the actual directory parser.
	 *
	 * @since 0.1.0
	 * @param int   $id Saved directory identity.
	 * @param array $options Trusted native embedding context.
	 * @param bool  $profile_only Whether the finite profile placement is selected.
	 * @param bool  $preview_only Whether rendering must remain read-only.
	 * @return string|\WP_Error Current domain markup or truthful refusal.
	 */
	private function pcov_directory_placement( int $id, array $options, bool $profile_only, bool $preview_only ): string|\WP_Error {
		if ( null === $this->pcov_directory_module ) {
			return $this->pcov_unavailable();
		}
		$url = get_permalink( $options['embedding_post_id'] );
		if ( ! is_string( $url ) || ! Pcov_Context::pcov_local_url( $url ) ) {
			return $this->pcov_unavailable();
		}
		$query  = $preview_only ? array() : filter_input_array( INPUT_GET, FILTER_UNSAFE_RAW );
		$query  = is_array( $query ) ? $query : array();
		$member = get_query_var( 'pcov_member' );
		if ( ! $preview_only && is_string( $member ) && '' !== $member ) {
			$query['pcov_member'] = $member;
		}
		return $this->pcov_directory_module->pcov_render( $id, $query, $url, $profile_only, $preview_only );
	}

	/**
	 * Extracts positive selectors from actual saved native content without executing it.
	 *
	 * @since 0.1.0
	 * @param string $content Actual native post content.
	 * @param string $component Fixed form or portal component.
	 * @return array<int> Unique saved positive selectors.
	 */
	public static function pcov_embedded_ids( string $content, string $component ): array {
		if ( ! in_array( $component, array( 'form', 'portal' ), true ) ) {
			return array();
		}
		$ids       = array();
		$shortcode = 'pcov_' . $component;
		if ( preg_match_all( '/' . get_shortcode_regex( array( $shortcode ) ) . '/s', $content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				if ( '[' === $match[1] || ']' === $match[6] ) {
					continue;
				}
				$attributes = shortcode_parse_atts( $match[3] );
				$id         = is_array( $attributes ) ? ( $attributes['id'] ?? null ) : null;
				if ( is_string( $id ) && 1 === preg_match( '/^[1-9][0-9]{0,15}$/D', $id ) && (float) $id <= 9007199254740991 ) {
					$ids[] = (int) $id;
				}
			}
		}
		$blocks     = parse_blocks( $content );
		$block_name = 'portalcove/' . $component;
		while ( $blocks ) {
			$block = array_pop( $blocks );
			$id    = $block['attrs']['id'] ?? null;
			if ( ( $block['blockName'] ?? null ) === $block_name && is_int( $id ) && $id > 0 && $id <= 9007199254740991 ) {
				$ids[] = $id;
			}
			foreach ( $block['innerBlocks'] ?? array() as $inner ) {
				$blocks[] = $inner;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Refuses a component whose actual domain service has not been connected.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Safe dependency refusal.
	 */
	private function pcov_unavailable(): \WP_Error {
		return new \WP_Error( 'pcov_placement_unavailable', __( 'This component is not available yet.', 'portalcove' ), array( 'status' => 503 ) );
	}
}
