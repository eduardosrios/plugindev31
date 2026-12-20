<?php
/**
 * Request-local native queries, true totals and subset preservation.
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
 * Applies selected scopes before native pagination and native writes.
 *
 * @since 0.1.0
 */
final class Pcov_NativeScope {
	/**
	 * Identifier validator.
	 *
	 * @since 0.1.0
	 * @var Pcov_ScreenRegistry
	 */
	private Pcov_ScreenRegistry $pcov_registry;
	/**
	 * Native object policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_BridgePolicy
	 */
	private Pcov_BridgePolicy $pcov_policy;
	/**
	 * Current authorized native descriptor.
	 *
	 * @since 0.1.0
	 * @var array|null
	 */
	private ?array $pcov_request = null;
	/**
	 * Current Actor.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_actor = array();
	/**
	 * Fresh current configuration.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_context = array();
	/**
	 * Avoids reentering scoped count construction.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private bool $pcov_counting = false;
	/**
	 * Request-local permitted attachment-parent IDs.
	 *
	 * @since 0.1.0
	 * @var array|null
	 */
	private ?array $pcov_parent_ids = null;
	/**
	 * Creates a request-local scope adapter.
	 *
	 * @since 0.1.0
	 * @param Pcov_ScreenRegistry $registry Strict ID validator.
	 * @param Pcov_BridgePolicy   $policy Native object policy.
	 */
	public function __construct( Pcov_ScreenRegistry $registry, Pcov_BridgePolicy $policy ) {
		$this->pcov_registry = $registry;
		$this->pcov_policy   = $policy;
	}
	/**
	 * Registers filters without changing an unselected request.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		add_action( 'pre_get_posts', array( $this, 'pcov_posts' ) );
		add_filter( 'ajax_query_attachments_args', array( $this, 'pcov_media_args' ) );
		add_action( 'pre_get_users', array( $this, 'pcov_users' ) );
		add_filter( 'get_terms_args', array( $this, 'pcov_terms' ), 10, 2 );
		add_action( 'pre_get_comments', array( $this, 'pcov_comments' ) );
		add_filter( 'wp_count_posts', array( $this, 'pcov_post_counts' ), 10, 3 );
		add_filter( 'wp_count_comments', array( $this, 'pcov_comment_counts' ), 10, 2 );
		add_filter( 'editable_roles', array( $this, 'pcov_roles' ) );
		add_filter( 'map_meta_cap', array( $this, 'pcov_caps' ), 99, 4 );
		add_filter( 'allowed_options', array( $this, 'pcov_options' ) );
		add_filter( 'pre_update_option', array( $this, 'pcov_option_write' ), 0, 2 );
		add_filter( 'sidebars_widgets', array( $this, 'pcov_sidebars' ) );
		add_filter( 'pre_update_option_sidebars_widgets', array( $this, 'pcov_save_sidebars' ), 10, 2 );
		add_filter( 'pre_set_theme_mod_nav_menu_locations', array( $this, 'pcov_menu_locations' ), 10, 2 );
		add_filter( 'wp_get_nav_menus', array( $this, 'pcov_menus' ) );
	}
	/**
	 * Replaces only current request-local authorization facts.
	 *
	 * @since 0.1.0
	 * @param array      $actor Fresh Actor.
	 * @param array|null $request Authorized descriptor, or null to restore inactive state.
	 * @param array      $context Current saved facts.
	 */
	public function pcov_activate( array $actor, ?array $request, array $context ): void {
		$this->pcov_actor      = $actor;
		$this->pcov_request    = $request;
		$this->pcov_context    = $context;
		$this->pcov_parent_ids = null;
	}
	/**
	 * Intersects post/media query scope before results and found-post totals.
	 *
	 * @since 0.1.0
	 * @param \WP_Query $query Actual native query.
	 */
	public function pcov_posts( \WP_Query $query ): void {
		if ( null === $this->pcov_request || in_array( $this->pcov_request['family'], array( 'N09', 'N10' ), true ) ) {
			return;
		}
		$type = $query->get( 'post_type' );
		if ( '' === $type ) {
			$type = 'post';
		}
		$types = is_array( $type ) ? $type : array( $type );
		if ( 'N06' === $this->pcov_request['family'] && array( 'nav_menu_item' ) === $types ) {
			$tax = $query->get( 'tax_query' );
			$tax = is_array( $tax ) ? $tax : array();
			$query->set(
				'tax_query',
				array(
					'relation' => 'AND',
					$tax,
					array(
						'taxonomy' => 'nav_menu',
						'field'    => 'term_id',
						'terms'    => $this->pcov_request['selection']['menu_ids'],
						'operator' => 'IN',
					),
				)
			);
			return;
		}
		if ( array() === array_diff( $types, array( 'wp_global_styles', 'wp_template', 'wp_template_part', 'wp_block' ) ) ) {
			return; }
		$allowed = $this->pcov_context['native_selections']['N01']['post_types'] ?? array();
		if ( in_array( 'attachment', $types, true ) ) {
			$allowed[] = 'attachment';
		}
		$types = in_array( 'any', $types, true ) ? $allowed : array_values( array_intersect( $types, $allowed ) );
		if ( array() === $types ) {
			$query->set( 'post__in', array( 0 ) );
			return;
		}
		$query->set( 'post_type', is_string( $type ) && 1 === count( $types ) ? $types[0] : $types );
		$selection = array( 'attachment' ) === $types ? $this->pcov_context['native_selections']['N02'] ?? array() : $this->pcov_context['native_selections']['N01'] ?? array();
		$authors   = $this->pcov_authors( $selection );
		if ( array( 'attachment' ) === $types ) {
			$query->set( 'post_parent__in', $this->pcov_intersect_ids( $query->get( 'post_parent__in' ), $this->pcov_attachment_parents() ) );
		}
		if ( isset( $selection['states'] ) && is_array( $selection['states'] ) && array() !== $selection['states'] ) {
			$state  = $query->get( 'post_status' );
			$states = '' === $state || 'any' === $state ? $selection['states'] : array_intersect( is_array( $state ) ? $state : array( $state ), $selection['states'] );
			if ( array() === $states ) {
				$query->set( 'post__in', array( 0 ) ); }
			$query->set( 'post_status', $states );
		}
		if ( null !== $authors ) {
			$existing = $query->get( 'author__in' );
			$query->set( 'author__in', $this->pcov_intersect_ids( $existing, $authors ) );
		}
		if ( 'ids' === ( $selection['ownership'] ?? null ) ) {
			$ids      = $selection['object_ids'] ?? array();
			$existing = $query->get( 'post__in' );
			$query->set( 'post__in', $this->pcov_intersect_ids( $existing, $ids ) );
		}
		$excluded = $this->pcov_context['protected_post_ids'] ?? array();
		$query->set( 'post__not_in', array_values( array_unique( array_merge( (array) $query->get( 'post__not_in' ), $excluded ) ) ) );
	}
	/**
	 * Applies the same own-media scope to the native media modal.
	 *
	 * @since 0.1.0
	 * @param array $args Native attachment query arguments.
	 * @return array Scoped native arguments.
	 */
	public function pcov_media_args( array $args ): array {
		if ( null === $this->pcov_request ) {
			return $args;
		}
		$selection = $this->pcov_context['native_selections']['N02'] ?? array();
		$authors   = $this->pcov_authors( $selection );
		if ( null !== $authors ) {
			$args['author__in'] = $this->pcov_intersect_ids( $args['author__in'] ?? array(), $authors );
		}
		if ( 'ids' === ( $selection['ownership'] ?? null ) ) {
			$args['post__in'] = $selection['object_ids'] ?? array( 0 );
			$args['post__in'] = array() !== $args['post__in'] ? $args['post__in'] : array( 0 );
		}
		$args['post__not_in'] = array_values( array_unique( array_merge( $args['post__not_in'] ?? array(), $this->pcov_context['protected_post_ids'] ?? array() ) ) );
		return $args;
	}
	/**
	 * Narrows user lists and editor author selectors before native totals.
	 *
	 * @since 0.1.0
	 * @param \WP_User_Query $query Actual native user query.
	 */
	public function pcov_users( \WP_User_Query $query ): void {
		if ( null === $this->pcov_request || in_array( $this->pcov_request['family'], array( 'N09', 'N10' ), true ) ) {
			return;
		}
		$selection = $this->pcov_context['native_selections']['N05'] ?? array();
		$ids       = 'N05' === $this->pcov_request['family'] ? $selection['user_ids'] ?? array() : $this->pcov_authors( $this->pcov_context['native_selections']['N01'] ?? array() );
		if ( null === $ids ) {
			$ids = $this->pcov_context['native_selections']['N01']['author_ids'] ?? array();
		}
		$ids = array_values( array_diff( $ids, $this->pcov_context['protected_user_ids'] ?? array() ) );
		if ( 'profile.php' === $this->pcov_request['path'] || str_ends_with( $this->pcov_request['path'], '/users/me' ) ) {
			$ids = array( $this->pcov_actor['user_id'] );
		}
		$existing                     = $query->query_vars['include'] ?? array();
		$query->query_vars['include'] = $this->pcov_intersect_ids( $existing, $ids );
	}
	/**
	 * Narrows taxonomy/term lists before counting and pagination.
	 *
	 * @since 0.1.0
	 * @param array $args Native term query arguments.
	 * @param array $taxonomies Requested registered taxonomy names.
	 * @return array Scoped native arguments.
	 */
	public function pcov_terms( array $args, array $taxonomies ): array {
		if ( null === $this->pcov_request || in_array( $this->pcov_request['family'], array( 'N09', 'N10' ), true ) ) {
			return $args;
		}
		$selection = $this->pcov_context['native_selections']['N03'] ?? array();
		if ( in_array( 'nav_menu', $taxonomies, true ) ) {
			$ids = $this->pcov_context['native_selections']['N06']['menu_ids'] ?? array();
		} elseif ( array() !== array_diff( $taxonomies, $selection['taxonomies'] ?? array() ) ) {
			$ids = array( 0 );
		} else {
			$ids = $selection['term_ids'] ?? null;
		}
		if ( is_array( $ids ) ) {
			$existing        = $args['include'] ?? array();
			$args['include'] = $this->pcov_intersect_ids( $existing, $ids );
		}
		return $args;
	}
	/**
	 * Restricts comments by their actual parent post, including true totals.
	 *
	 * @since 0.1.0
	 * @param \WP_Comment_Query $query Actual native comment query.
	 */
	public function pcov_comments( \WP_Comment_Query $query ): void {
		if ( null === $this->pcov_request || in_array( $this->pcov_request['family'], array( 'N09', 'N10' ), true ) ) {
			return;
		}
		$selection                      = $this->pcov_context['native_selections']['N01'] ?? array();
		$query->query_vars['post_type'] = ! empty( $selection['post_types'] ) ? $selection['post_types'] : array( '__pcov_denied' );
		$authors                        = $this->pcov_authors( $selection );
		if ( null !== $authors ) {
			$query->query_vars['post_author__in'] = $this->pcov_intersect_ids( $query->query_vars['post_author__in'] ?? array(), $authors );
		}
		if ( 'ids' === ( $selection['ownership'] ?? null ) ) {
			$query->query_vars['post__in'] = $this->pcov_intersect_ids( $query->query_vars['post__in'] ?? array(), $selection['object_ids'] ?? array() );
		}
		$query->query_vars['post__not_in'] = array_values( array_unique( array_merge( wp_parse_id_list( $query->query_vars['post__not_in'] ?? array() ), $this->pcov_context['protected_post_ids'] ?? array() ) ) );
	}
	/**
	 * Recomputes list-status totals through the same already scoped native query.
	 *
	 * @since 0.1.0
	 * @param object $counts Native unscoped counts.
	 * @param string $type Registered post type.
	 * @param string $permission Native count permission mode.
	 * @return object Scoped status counts without changing unrelated requests.
	 */
	public function pcov_post_counts( object $counts, string $type, string $permission ): object {
		if ( null === $this->pcov_request || $this->pcov_counting || in_array( $this->pcov_request['family'], array( 'N09', 'N10' ), true ) ) {
			return $counts;
		}
		$this->pcov_counting = true;
		$result              = new \stdClass();
		foreach ( get_post_stati() as $status ) {
			$query             = new \WP_Query(
				array(
					'post_type'        => $type,
					'post_status'      => $status,
					'posts_per_page'   => 1,
					'fields'           => 'ids',
					'no_found_rows'    => false,
					'suppress_filters' => false,
					'perm'             => $permission,
				)
			);
			$result->{$status} = (int) $query->found_posts;
		}
		$this->pcov_counting = false;
		return $result;
	}
	/**
	 * Computes native comment badges through the same scoped parent predicates.
	 *
	 * @since 0.1.0
	 * @param array|object $counts Existing native override, normally empty.
	 * @param int          $post_id Optional native post scope, zero for all.
	 * @return array|object Original override or scoped count object.
	 */
	public function pcov_comment_counts( array|object $counts, int $post_id ): array|object {
		if ( null === $this->pcov_request || in_array( $this->pcov_request['family'], array( 'N09', 'N10' ), true ) ) {
			return $counts;
		}
		$result = new \stdClass();
		foreach ( array(
			'approved'     => 'approve',
			'moderated'    => 'hold',
			'spam'         => 'spam',
			'trash'        => 'trash',
			'post-trashed' => 'post-trashed',
		) as $key => $status ) {
			$args = array(
				'status' => $status,
				'count'  => true,
			);
			if ( 0 < $post_id ) {
				$args['post_id'] = $post_id;
			}
			$result->{$key} = (int) get_comments( $args );
		}
		$result->total_comments = $result->approved + $result->moderated + $result->spam + $result->trash + $result->{'post-trashed'};
		$result->all            = $result->approved + $result->moderated;
		return $result;
	}
	/**
	 * Limits actual assignable role choices without granting role authority.
	 *
	 * @since 0.1.0
	 * @param array $roles Native editable role definitions.
	 * @return array Only explicitly selected role choices.
	 */
	public function pcov_roles( array $roles ): array {
		if ( null === $this->pcov_request || 'N05' !== $this->pcov_request['family'] ) {
			return $roles; }
		foreach ( array_keys( $roles ) as $role ) {
			if ( ! $this->pcov_policy->pcov_role_allowed( $this->pcov_actor, $role, $this->pcov_request['selection'], $this->pcov_context ) ) {
				unset( $roles[ $role ] ); }
		}
		return $roles;
	}
	/**
	 * Adds object-specific denials only, preserving every native required cap.
	 *
	 * @since 0.1.0
	 * @param array  $caps Native primitive capabilities.
	 * @param string $cap Native requested meta capability.
	 * @param int    $user_id Actual user evaluated by core.
	 * @param array  $args Native object capability arguments.
	 * @return array Original capabilities or a definitive additional denial.
	 */
	public function pcov_caps( array $caps, string $cap, int $user_id, array $args ): array {
		if ( null === $this->pcov_request || $user_id !== $this->pcov_actor['user_id'] || ! isset( $args[0] ) || in_array( $this->pcov_request['family'], array( 'N09', 'N10' ), true ) ) {
			return $caps;
		}
		$id = $this->pcov_registry->pcov_id( $args[0] );
		if ( null === $id ) {
			return $caps;
		}
		if ( in_array( $cap, array( 'edit_post', 'delete_post', 'read_post' ), true ) ) {
			$post = get_post( $id );
			if ( $post && 'revision' === $post->post_type ) {
				$post = get_post( $post->post_parent );
			}
			if ( $post && 'nav_menu_item' === $post->post_type && 'N06' === $this->pcov_request['family'] ) {
				$menus = wp_get_object_terms( (int) $post->ID, 'nav_menu', array( 'fields' => 'ids' ) );
				return ! is_wp_error( $menus ) && array() !== array_intersect( $menus, $this->pcov_request['selection']['menu_ids'] ) ? $caps : array( 'do_not_allow' );
			}
			$selection = $post && 'attachment' === $post->post_type ? $this->pcov_context['native_selections']['N02'] ?? array() : $this->pcov_context['native_selections']['N01'] ?? array();
			if ( ! $post || in_array( (int) $post->ID, $this->pcov_context['protected_post_ids'] ?? array(), true ) || str_starts_with( $post->post_type, 'pcov_' ) || ( 'attachment' !== $post->post_type && ! $this->pcov_policy->pcov_selected( $selection, 'post_types', $post->post_type ) ) || ( 'own' === ( $selection['ownership'] ?? null ) && (int) $post->post_author !== $user_id ) || ( 'ids' === ( $selection['ownership'] ?? null ) && ! $this->pcov_policy->pcov_selected( $selection, 'object_ids', (int) $post->ID ) ) ) {
				return array( 'do_not_allow' );
			}
		}
		if ( in_array( $cap, array( 'edit_user', 'delete_user', 'promote_user' ), true ) && $id !== $user_id && ( ! $this->pcov_policy->pcov_selected( $this->pcov_context['native_selections']['N05'] ?? array(), 'user_ids', $id ) || in_array( $id, $this->pcov_context['protected_user_ids'] ?? array(), true ) ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}
	/**
	 * Narrows General writes to submitted title/tagline keys before core's loop.
	 *
	 * @since 0.1.0
	 * @param array $options Native allowed option groups.
	 * @return array Exact request-local General keys; other requests unchanged.
	 */
	public function pcov_options( array $options ): array {
		if ( null !== $this->pcov_request && 'N08' === $this->pcov_request['family'] && 'options.php' === $this->pcov_request['path'] ) {
			$options['general'] = array_values( array_intersect( array( 'blogname', 'blogdescription' ), array_keys( $this->pcov_request['params'] ) ) );
		}
		return $options;
	}
	/**
	 * Rejects unsupported native settings writes before their persistence.
	 *
	 * @since 0.1.0
	 * @param mixed  $value Proposed native option value.
	 * @param string $option Actual option key.
	 * @return mixed Proposed permitted value, never an error-shaped stored value.
	 */
	public function pcov_option_write( mixed $value, string $option ): mixed {
		if ( null === $this->pcov_request || in_array( $this->pcov_request['family'], array( 'N09', 'N10' ), true ) ) {
			return $value;
		}
		$protected = array( 'blogname', 'blogdescription', 'siteurl', 'home', 'admin_email', 'new_admin_email', 'users_can_register', 'default_role', 'timezone_string', 'gmt_offset', 'date_format', 'time_format', 'start_of_week', 'WPLANG', 'show_on_front', 'page_on_front', 'page_for_posts', 'posts_per_page', 'posts_per_rss', 'rss_use_excerpt', 'blog_public', 'permalink_structure', 'category_base', 'tag_base' );
		if ( in_array( $option, $protected, true ) && ( 'N08' !== $this->pcov_request['family'] || 'options.php' !== $this->pcov_request['path'] || ! in_array( $option, array( 'blogname', 'blogdescription' ), true ) || ! array_key_exists( $option, $this->pcov_request['params'] ) ) ) {
			$this->pcov_reject();
		}
		return $value;
	}
	/**
	 * Limits displayed native sidebars without modifying stored unrelated state.
	 *
	 * @since 0.1.0
	 * @param array $sidebars Current native sidebar assignment map.
	 * @return array Visible selected subset during the native widget request.
	 */
	public function pcov_sidebars( array $sidebars ): array {
		if ( null === $this->pcov_request || 'N07' !== $this->pcov_request['family'] ) {
			return $sidebars; }
		$sidebars = array_intersect_key( $sidebars, array_flip( $this->pcov_request['selection']['sidebar_ids'] ) );
		foreach ( $sidebars as $sidebar => $widgets ) {
			$sidebars[ $sidebar ] = array_values( array_intersect( $widgets, $this->pcov_request['selection']['widget_ids'] ) ); }
		return $sidebars;
	}
	/**
	 * Preserves every unselected sidebar and its widget assignment on subset save.
	 *
	 * @since 0.1.0
	 * @param array $value Proposed native sidebar map.
	 * @param array $old_value Actual stored sidebar map.
	 * @return array Merged selected changes plus untouched outside state.
	 */
	public function pcov_save_sidebars( array $value, array $old_value ): array {
		if ( null === $this->pcov_request || 'N07' !== $this->pcov_request['family'] ) {
			return $value;
		}
		$allowed = $this->pcov_request['selection']['sidebar_ids'];
		foreach ( $value as $sidebar => $widgets ) {
			if ( 'array_version' === $sidebar ) {
				continue;
			}
			if ( ! in_array( $sidebar, $allowed, true ) ) {
				if ( ! array_key_exists( $sidebar, $old_value ) || $widgets !== $old_value[ $sidebar ] ) {
					$this->pcov_reject();
				}
				continue;
			}
			if ( ! is_array( $widgets ) || array() !== array_diff( $widgets, $this->pcov_request['selection']['widget_ids'] ) ) {
				$this->pcov_reject();
			}
			$preserved = array();
			foreach ( $old_value[ $sidebar ] ?? array() as $old_widget ) {
				if ( ! in_array( $old_widget, $this->pcov_request['selection']['widget_ids'], true ) ) {
					$preserved[] = $old_widget; } elseif ( array() !== $widgets ) {
					$preserved[] = array_shift( $widgets ); }
			}
			$old_value[ $sidebar ] = array_merge( $preserved, $widgets );
		}
		return $old_value;
	}
	/**
	 * Preserves unselected theme menu locations when a selected subset saves.
	 *
	 * @since 0.1.0
	 * @param array $value Proposed menu-location map.
	 * @param array $old_value Existing map.
	 * @return array Merged selected locations with outside assignments retained.
	 */
	public function pcov_menu_locations( array $value, array $old_value ): array {
		if ( null === $this->pcov_request || 'N06' !== $this->pcov_request['family'] ) {
			return $value;
		}
		$selection = $this->pcov_request['selection'];
		foreach ( $value as $location => $menu_id ) {
			if ( ! $this->pcov_policy->pcov_selected( $selection, 'menu_locations', $location ) ) {
				if ( ! array_key_exists( $location, $old_value ) || $menu_id !== $old_value[ $location ] ) {
					$this->pcov_reject();
				}
				continue;
			}
			if ( 0 !== $menu_id && ! $this->pcov_policy->pcov_selected( $selection, 'menu_ids', $menu_id ) ) {
				$this->pcov_reject();
			}
			$old_value[ $location ] = $menu_id;
		}
		return $old_value;
	}
	/**
	 * Restricts the native menu switcher to explicitly selected menus.
	 *
	 * @since 0.1.0
	 * @param array $menus Native menu term objects.
	 * @return array Selected menu objects with their original IDs.
	 */
	public function pcov_menus( array $menus ): array {
		if ( null === $this->pcov_request || 'N06' !== $this->pcov_request['family'] ) {
			return $menus;
		}
		return array_values(
			array_filter(
				$menus,
				function ( $menu ): bool {
					return is_object( $menu ) && $this->pcov_policy->pcov_selected( $this->pcov_request['selection'], 'menu_ids', (int) $menu->term_id );
				}
			)
		);
	}
	/**
	 * Resolves allowed real attachment parents using the same scoped post query.
	 *
	 * @since 0.1.0
	 * @return array Zero for unattached media plus every currently permitted parent ID.
	 */
	private function pcov_attachment_parents(): array {
		if ( null === $this->pcov_parent_ids ) {
			$this->pcov_parent_ids = array( 0 );
			$selection             = $this->pcov_context['native_selections']['N01'] ?? array();
			if ( isset( $selection['post_types'] ) && is_array( $selection['post_types'] ) && array() !== $selection['post_types'] ) {
				$ids                   = get_posts(
					array(
						'post_type'        => $selection['post_types'],
						'post_status'      => get_post_stati(),
						'posts_per_page'   => -1,
						'fields'           => 'ids',
						'suppress_filters' => false,
					)
				);
				$this->pcov_parent_ids = array_merge( array( 0 ), $ids );
			}
		}
		return $this->pcov_parent_ids;
	}

	/**
	 * Intersects an existing ID constraint without allowing an empty intersection.
	 *
	 * @since 0.1.0
	 * @param mixed $existing Existing native include constraint.
	 * @param array $allowed Explicit selected allowed IDs.
	 * @return array Positive IDs, or [0] to make the native query match no records.
	 */
	private function pcov_intersect_ids( mixed $existing, array $allowed ): array {
		$existing_ids = wp_parse_id_list( $existing );
		$ids          = array() !== $existing_ids ? array_values( array_intersect( $existing_ids, $allowed ) ) : $allowed;
		return array() === $ids ? array( 0 ) : $ids;
	}

	/**
	 * Resolves an explicit author intersection; null means selected all-author scope.
	 *
	 * @since 0.1.0
	 * @param array $selection Fresh selected post/media rule.
	 * @return array|null Positive author IDs, deny list [0], or selected all scope.
	 */
	private function pcov_authors( array $selection ): ?array {
		if ( 'own' === ( $selection['ownership'] ?? null ) ) {
			if ( isset( $selection['author_ids'] ) && is_array( $selection['author_ids'] ) && array() !== $selection['author_ids'] && ! in_array( $this->pcov_actor['user_id'], $selection['author_ids'], true ) ) {
				return array( 0 ); }
			return array( $this->pcov_actor['user_id'] );
		}
		if ( isset( $selection['author_ids'] ) && is_array( $selection['author_ids'] ) && array() !== $selection['author_ids'] ) {
			return $selection['author_ids'];
		}
		return in_array( $selection['ownership'] ?? null, array( 'all', 'ids' ), true ) ? null : array( 0 );
	}
	/**
	 * Stops a forbidden side effect with its native transport's failure response.
	 *
	 * @since 0.1.0
	 */
	private function pcov_reject(): never {
		$message = __( 'This change is outside the selected administration scope.', 'portalcove' );
		if ( null !== $this->pcov_request && in_array( $this->pcov_request['transport'], array( 'ajax', 'rest' ), true ) ) {
			wp_send_json_error(
				array(
					'code'    => 'pcov_native_write_denied',
					'message' => $message,
				),
				403
			);
		}
		wp_die( esc_html( $message ), '', array( 'response' => 403 ) );
	}
}
