<?php
/**
 * Exact native request classification, independent of frame presentation.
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
 * Resolves finite entrypoints and registered REST resources.
 *
 * @since 0.1.0
 */
final class Pcov_ScreenRegistry {
	/**
	 * Resolves a configured public surface name to a canonical admin entrypoint.
	 *
	 * @since 0.1.0
	 * @param string $key Fixed supported surface name.
	 * @param array  $params Already unslashed native parameters.
	 * @return array|\WP_Error Classified native request, or invalid surface.
	 */
	public function pcov_surface( string $key, array $params ): array|\WP_Error {
		$surfaces = array(
			'posts'          => 'edit.php',
			'post-editor'    => 'post.php',
			'new-post'       => 'post-new.php',
			'revisions'      => 'revision.php',
			'media'          => 'upload.php',
			'upload'         => 'media-new.php',
			'attachment'     => 'post.php',
			'terms'          => 'edit-tags.php',
			'term'           => 'term.php',
			'comments'       => 'edit-comments.php',
			'comment'        => 'comment.php',
			'users'          => 'users.php',
			'new-user'       => 'user-new.php',
			'user'           => 'user-edit.php',
			'profile'        => 'profile.php',
			'menus'          => 'nav-menus.php',
			'widgets'        => 'widgets.php',
			'general'        => 'options-general.php',
			'plugins'        => 'plugins.php',
			'plugin-install' => 'plugin-install.php',
			'themes'         => 'themes.php',
			'theme-install'  => 'theme-install.php',
			'import'         => 'admin.php',
			'importers'      => 'import.php',
			'export'         => 'export.php',
		);
		if ( ! isset( $surfaces[ $key ] ) ) {
			return $this->pcov_error();
		}
		$record_keys = array(
			'post-editor' => 'post',
			'attachment'  => 'post',
			'revisions'   => 'revision',
			'term'        => 'tag_ID',
			'comment'     => 'c',
			'user'        => 'user_id',
		);
		if ( isset( $record_keys[ $key ] ) ) {
			$id = $this->pcov_id( $params[ $record_keys[ $key ] ] ?? null );
			if ( null === $id ) {
				return $this->pcov_error(); }
			if ( in_array( $key, array( 'attachment', 'post-editor', 'revisions' ), true ) ) {
				$post = get_post( $id );
				if ( ! $post || ( 'attachment' === $key && 'attachment' !== $post->post_type ) || ( 'revisions' === $key && 'revision' !== $post->post_type ) || ( 'post-editor' === $key && in_array( $post->post_type, array( 'attachment', 'revision' ), true ) ) ) {
					return $this->pcov_error(); }
			}
		}
		if ( 'import' === $key ) {
			$params['import'] = Pcov_NativeSurfaces::PCOV_IMPORTER_ID;
		}
		return $this->pcov_match(
			array(
				'transport' => 'admin',
				'path'      => $surfaces[ $key ],
				'method'    => 'GET',
				'params'    => $params,
			)
		);
	}
	/**
	 * Classifies a native request without granting access or executing handlers.
	 *
	 * @since 0.1.0
	 * @param array $request Transport, exact path, method and unslashed parameters.
	 * @return array|\WP_Error Finite descriptor or a denied unknown request.
	 */
	public function pcov_match( array $request ): array|\WP_Error {
		foreach ( array( 'transport', 'path', 'method', 'params' ) as $required ) {
			if ( ! array_key_exists( $required, $request ) ) {
				return $this->pcov_error();
			}
		}
		if ( ! is_string( $request['transport'] ) || ! is_string( $request['path'] ) || ! is_string( $request['method'] ) || ! is_array( $request['params'] ) ) {
			return $this->pcov_error();
		}
		if ( ! in_array( $request['method'], array( 'GET', 'HEAD', 'OPTIONS', 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
			return $this->pcov_error();
		}
		if ( 'rest' === $request['transport'] ) {
			return $this->pcov_rest( $request );
		}
		$params = $request['params'];
		$action = $params['action'] ?? '';
		if ( ! is_string( $action ) || ( isset( $params['page'] ) && ! ( 'ajax' === $request['transport'] && in_array( $action, array( 'closed-postboxes', 'hidden-columns', 'meta-box-order' ), true ) ) ) || ( isset( $params['action2'] ) && ! is_string( $params['action2'] ) ) ) {
			return $this->pcov_error();
		}
		if ( ( '' === $action || '-1' === $action ) && isset( $params['action2'] ) && '-1' !== $params['action2'] ) {
			$action = $params['action2'];
		}
		if ( 'ajax' === $request['transport'] ) {
			return $this->pcov_ajax( $request, $action );
		}
		if ( 'admin' !== $request['transport'] || basename( $request['path'] ) !== $request['path'] || ! in_array( $request['method'], array( 'GET', 'POST' ), true ) ) {
			return $this->pcov_error();
		}
		foreach ( Pcov_NativeSurfaces::pcov_pages() as $family => $pages ) {
			if ( ! isset( $pages[ $request['path'] ] ) ) {
				continue;
			}
			if ( 'admin.php' === $request['path'] && ( ( $params['import'] ?? null ) !== Pcov_NativeSurfaces::PCOV_IMPORTER_ID || isset( $params['noheader'] ) ) ) {
				return $this->pcov_error();
			}
			if ( 'post.php' === $request['path'] ) {
				$id   = $this->pcov_id( $params['post'] ?? $params['post_ID'] ?? null );
				$post = null === $id ? null : get_post( $id );
				if ( $post && 'attachment' === $post->post_type ) {
					$family = 'N02';
				}
			}
			$actions = $pages[ $request['path'] ];
			if ( '' === $action || '-1' === $action ) {
				$action = $actions[0];
			}
			if ( 'export.php' === $request['path'] ) {
				$action = isset( $params['download'] ) ? 'download' : 'screen';
			}
			if ( 'admin.php' === $request['path'] ) {
				$action = 'importer';
			}
			if ( in_array( $request['path'], array( 'plugin-install.php', 'theme-install.php' ), true ) ) {
				$tab = $params['tab'] ?? '';
				if ( ! is_string( $tab ) || ! in_array( $tab, array( '', 'featured', 'popular', 'recommended', 'favorites', 'search', 'upload', 'plugin-information', 'theme-information' ), true ) ) {
					return $this->pcov_error();
				}
				$action = 'upload' === $tab ? 'upload-tab' : ( str_ends_with( $tab, '-information' ) ? $tab : 'browse' );
			}
			if ( ! in_array( $action, $actions, true ) || ( 'GET' === $request['method'] && in_array( $action, array( 'post', 'editpost', 'editattachment', 'update', 'createuser', 'editedtag', 'editedcomment', 'html-upload' ), true ) ) ) {
				if ( 'user-new.php' !== $request['path'] || 'GET' !== $request['method'] || 'createuser' !== $action ) {
					return $this->pcov_error();
				}
			}
			if ( ( 'options.php' === $request['path'] && 'POST' !== $request['method'] ) || ( in_array( $request['path'], array( 'options-general.php', 'export.php', 'import.php', 'post-new.php', 'term.php', 'revision.php', 'plugin-install.php', 'theme-install.php' ), true ) && 'GET' !== $request['method'] ) ) {
				return $this->pcov_error();
			}
			$request['family']        = $family;
			$request['action']        = $action;
			$request['response_kind'] = 'download' === $action ? 'download' : ( 'async-upload.php' === $request['path'] ? 'upload' : 'html' );
			$request['read_only']     = 'GET' === $request['method'] && in_array( $action, array( 'list', 'view', 'edit', 'edit-screen', 'editcomment', 'create-screen', 'createuser', 'upload-screen', 'browse', 'catalog', 'screen', 'plugin-information', 'theme-information', 'upload-tab' ), true );
			return $request;
		}
		return $this->pcov_error();
	}
	/**
	 * Classifies exact native AJAX names and response protocols.
	 *
	 * @since 0.1.0
	 * @param array  $request Validated request envelope.
	 * @param string $action Native action name.
	 * @return array|\WP_Error Finite AJAX descriptor.
	 */
	private function pcov_ajax( array $request, string $action ): array|\WP_Error {
		$families = array(
			'editor'      => 'N01',
			'media'       => 'N02',
			'terms'       => 'N03',
			'comments'    => 'N04',
			'users'       => 'N05',
			'menus'       => 'N06',
			'widgets'     => 'N07',
			'preferences' => 'N01',
			'maintenance' => 'N09',
		);
		foreach ( Pcov_NativeSurfaces::pcov_ajax() as $group => $actions ) {
			if ( ! in_array( $action, $actions, true ) ) {
				continue;
			}
			if ( 'admin-ajax.php' !== $request['path'] || ! in_array( $request['method'], array( 'GET', 'POST' ), true ) ) {
				return $this->pcov_error();
			}
			$request['family'] = $families[ $group ];
			if ( in_array( $action, array( 'delete-post', 'trash-post', 'untrash-post', 'delete-page' ), true ) ) {
				$id   = $this->pcov_id( $request['params']['id'] ?? null );
				$post = null === $id ? null : get_post( $id );
				if ( $post && 'attachment' !== $post->post_type ) {
					$request['family'] = 'N01'; }
			}
			if ( 'get-post-thumbnail-html' === $action ) {
				$request['family'] = 'N01'; }
			$request['group'] = $group;
			if ( in_array( $action, array( 'ajax-tag-search', 'get-tagcloud', 'add-tag', 'delete-tag', 'inline-save-tax' ), true ) ) {
				$request['family'] = 'N03';
				$request['group']  = 'terms'; }
			if ( 'preferences' === $group && 'rest-nonce' !== $action ) {
				$screen = $request['params']['page'] ?? null;
				if ( ! is_string( $screen ) || ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $screen ) ) {
					return $this->pcov_error(); }
				$request['preference_screen'] = $screen;
				$family_screens               = array(
					'upload'        => 'N02',
					'edit-comments' => 'N04',
					'users'         => 'N05',
					'nav-menus'     => 'N06',
					'widgets'       => 'N07',
				);
				if ( isset( $family_screens[ $screen ] ) ) {
					$request['family'] = $family_screens[ $screen ]; } elseif ( str_starts_with( $screen, 'edit-' ) && taxonomy_exists( substr( $screen, 5 ) ) ) {
					$request['family']   = 'N03';
					$request['taxonomy'] = substr( $screen, 5 ); } else {
						$type = str_starts_with( $screen, 'edit-' ) ? substr( $screen, 5 ) : $screen;
						if ( ! post_type_exists( $type ) ) {
							return $this->pcov_error();
						} $request['post_type'] = $type; }
			}
			$request['action']        = $action;
			$request['read_only']     = in_array( $action, array( 'ajax-tag-search', 'get-tagcloud', 'wp-link-ajax', 'get-permalink', 'sample-permalink', 'get-revision-diffs', 'get-attachment', 'query-attachments', 'find_posts', 'get-post-thumbnail-html', 'get-comments', 'generate-password', 'menu-get-metabox', 'menu-quick-search', 'query-themes', 'search-plugins', 'search-install-plugins', 'rest-nonce' ), true );
			$request['response_kind'] = in_array( $group, array( 'media', 'users', 'maintenance' ), true ) || in_array( $action, array( 'heartbeat', 'get-revision-diffs', 'parse-embed', 'parse-media-shortcode', 'meta-box-order' ), true ) ? 'json' : 'text';
			if ( 'imgedit-preview' === $action ) {
				$request['response_kind'] = 'image';
			}
			if ( 'upload-attachment' === $action ) {
				$request['response_kind'] = 'upload';
			}
			return $request;
		}
		return $this->pcov_error();
	}
	/**
	 * Resolves selected core REST controllers and exact read dependencies.
	 *
	 * @since 0.1.0
	 * @param array $request Validated request envelope.
	 * @return array|\WP_Error Finite REST resource descriptor.
	 */
	private function pcov_rest( array $request ): array|\WP_Error {
		$route = $request['path'];
		if ( '/' !== $route && ( ! str_starts_with( $route, '/' ) || str_contains( $route, '?' ) || str_contains( $route, '%' ) || str_contains( $route, '..' ) ) ) {
			return $this->pcov_error();
		}
		$request['read_only']     = in_array( $request['method'], array( 'GET', 'HEAD', 'OPTIONS' ), true );
		$request['response_kind'] = 'json';
		$request['action']        = $request['read_only'] ? 'read' : ( 'DELETE' === $request['method'] ? 'delete' : 'write' );
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
			$base = '/' . ( null === $type->rest_namespace || '' === $type->rest_namespace ? 'wp/v2' : $type->rest_namespace ) . '/' . ( null === $type->rest_base || '' === $type->rest_base ? $type->name : $type->rest_base );
			if ( ! preg_match( '#^' . preg_quote( $base, '#' ) . '(?:/([1-9][0-9]*)(?:/(revisions|autosaves)(?:/([1-9][0-9]*))?|/(post-process|edit|sideload|finalize))?)?/?$#D', $route, $matches ) ) {
				continue;
			}
			$controller = $type->get_rest_controller();
			if ( ! is_object( $controller ) || ! in_array( get_class( $controller ), array( 'WP_REST_Posts_Controller', 'WP_REST_Attachments_Controller', 'WP_REST_Menu_Items_Controller', 'WP_REST_Blocks_Controller' ), true ) ) {
				return $this->pcov_error();
			}
			$request['family']      = 'attachment' === $type->name ? 'N02' : ( 'nav_menu_item' === $type->name ? 'N06' : 'N01' );
			$request['resource']    = 'post';
			$request['post_type']   = $type->name;
			$request['object_id']   = isset( $matches[1] ) && '' !== $matches[1] ? $this->pcov_id( $matches[1] ) : null;
			$request['subresource'] = isset( $matches[2] ) && '' !== $matches[2] ? $matches[2] : ( $matches[4] ?? '' );
			if ( isset( $matches[4] ) && '' !== $matches[4] && 'attachment' !== $type->name ) {
				return $this->pcov_error();
			}
			$request['child_id'] = isset( $matches[3] ) && '' !== $matches[3] ? $this->pcov_id( $matches[3] ) : null;
			if ( 'wp_block' === $type->name && ! $request['read_only'] ) {
				return $this->pcov_error();
			}
			if ( null !== $request['child_id'] && 'autosaves' === $request['subresource'] && ! $request['read_only'] ) {
				return $this->pcov_error();
			}
			return $request;
		}
		foreach ( get_taxonomies( array( 'show_in_rest' => true ), 'objects' ) as $taxonomy ) {
			$base = '/' . ( null === $taxonomy->rest_namespace || '' === $taxonomy->rest_namespace ? 'wp/v2' : $taxonomy->rest_namespace ) . '/' . ( null === $taxonomy->rest_base || '' === $taxonomy->rest_base ? $taxonomy->name : $taxonomy->rest_base );
			if ( preg_match( '#^' . preg_quote( $base, '#' ) . '(?:/([1-9][0-9]*))?/?$#D', $route, $matches ) ) {
				$controller = $taxonomy->get_rest_controller();
				if ( ! is_object( $controller ) || ! in_array( get_class( $controller ), array( 'WP_REST_Terms_Controller', 'WP_REST_Menus_Controller' ), true ) ) {
					return $this->pcov_error();
				}
				$request['family']    = 'nav_menu' === $taxonomy->name ? 'N06' : 'N03';
				$request['resource']  = 'term';
				$request['taxonomy']  = $taxonomy->name;
				$request['object_id'] = isset( $matches[1] ) ? $this->pcov_id( $matches[1] ) : null;
				return $request;
			}
		}
		if ( '/wp/v2/users/me' === rtrim( $route, '/' ) && $request['read_only'] ) {
			$request['family']   = 'N01';
			$request['resource'] = 'dependency';
			return $request;
		}
		$routes = array(
			'N04' => '#^/wp/v2/comments(?:/([1-9][0-9]*))?/?$#D',
			'N05' => '#^/wp/v2/users(?:/(me|[1-9][0-9]*))?/?$#D',
			'N06' => '#^/wp/v2/menu-locations(?:/([a-zA-Z0-9_-]+))?/?$#D',
			'N07' => '#^/wp/v2/(widgets|sidebars|widget-types)(?:/([a-zA-Z0-9_-]+)(?:/(encode|render))?)?/?$#D',
			'N08' => '#^/wp/v2/settings/?$#D',
			'N09' => '#^/wp/v2/plugins(?:/([a-zA-Z0-9_./-]+))?/?$#D',
		);
		foreach ( $routes as $family => $pattern ) {
			if ( preg_match( $pattern, $route, $matches ) ) {
				$request['family']      = $family;
				$request['resource']    = array(
					'N04' => 'comment',
					'N05' => 'user',
					'N06' => 'location',
					'N07' => 'widget',
					'N08' => 'option',
					'N09' => 'plugin',
				)[ $family ];
				$request['route_parts'] = $matches;
				return $request;
			}
		}
		$dependencies = '#^/wp/v2/(types(?:/[a-zA-Z0-9_-]+)?|taxonomies(?:/[a-zA-Z0-9_-]+)?|statuses(?:/[a-zA-Z0-9_-]+)?|themes|global-styles/(?:[1-9][0-9]*|themes/[a-zA-Z0-9_-]+(?:/variations)?)|block-patterns/(?:categories|patterns)|templates/lookup|view-config|entity-fields|entity-actions|block-types(?:/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)?)?|block-renderer/[a-zA-Z0-9_-]+/[a-zA-Z0-9_-]+|search)/?$#D';
		if ( '/' === $route || preg_match( $dependencies, $route ) || ( 'OPTIONS' === $request['method'] && '/wp/v2/templates' === $route ) ) {
			if ( ! $request['read_only'] && ! ( 'POST' === $request['method'] && str_starts_with( $route, '/wp/v2/block-renderer/' ) ) ) {
				return $this->pcov_error();
			}
			$request['family']   = 'N01';
			$request['resource'] = 'dependency';
			return $request;
		}
		return $this->pcov_error();
	}

	/**
	 * Confirms the matched callback is an inspected core controller for this family.
	 *
	 * @since 0.1.0
	 * @param array $request Finite registry descriptor.
	 * @param array $handler Actually matched native REST handler.
	 * @return bool Whether the native callback retains the selected controller boundary.
	 */
	public function pcov_handler( array $request, array $handler ): bool {
		$callback = $handler['callback'] ?? null;
		if ( ! is_array( $callback ) || 2 !== count( $callback ) || ! is_object( $callback[0] ) || ! is_callable( $callback ) || ! is_callable( $handler['permission_callback'] ?? null ) ) {
			return false; }
		$classes = array(
			'N01' => array( 'WP_REST_Posts_Controller', 'WP_REST_Revisions_Controller', 'WP_REST_Autosaves_Controller', 'WP_REST_Blocks_Controller' ),
			'N02' => array( 'WP_REST_Attachments_Controller' ),
			'N03' => array( 'WP_REST_Terms_Controller' ),
			'N04' => array( 'WP_REST_Comments_Controller' ),
			'N05' => array( 'WP_REST_Users_Controller' ),
			'N06' => array( 'WP_REST_Menus_Controller', 'WP_REST_Menu_Items_Controller', 'WP_REST_Menu_Locations_Controller' ),
			'N07' => array( 'WP_REST_Widgets_Controller', 'WP_REST_Sidebars_Controller', 'WP_REST_Widget_Types_Controller' ),
			'N08' => array( 'WP_REST_Settings_Controller' ),
			'N09' => array( 'WP_REST_Plugins_Controller' ),
		);
		if ( 'dependency' === ( $request['resource'] ?? null ) ) {
			if ( '/wp/v2/users/me' === rtrim( $request['path'], '/' ) ) {
				return $request['read_only'] && 'WP_REST_Users_Controller' === get_class( $callback[0] ) && 'get_current_item' === $callback[1];
			}
			$entity_controllers = array(
				'/wp/v2/entity-fields'  => 'WP_REST_Entity_Fields_Controller',
				'/wp/v2/entity-actions' => 'WP_REST_Entity_Actions_Controller',
			);
			if ( isset( $entity_controllers[ rtrim( $request['path'], '/' ) ] ) ) {
				return $request['read_only'] && get_class( $callback[0] ) === $entity_controllers[ rtrim( $request['path'], '/' ) ] && 'get_items' === $callback[1];
			}
			return in_array( get_class( $callback[0] ), array( 'WP_REST_Server', 'WP_REST_Post_Types_Controller', 'WP_REST_Taxonomies_Controller', 'WP_REST_Post_Statuses_Controller', 'WP_REST_Themes_Controller', 'WP_REST_Global_Styles_Controller', 'WP_REST_Block_Patterns_Controller', 'WP_REST_Block_Pattern_Categories_Controller', 'WP_REST_Templates_Controller', 'WP_REST_View_Config_Controller', 'WP_REST_Block_Types_Controller', 'WP_REST_Block_Renderer_Controller', 'WP_REST_Search_Controller' ), true );
		}
		return in_array( get_class( $callback[0] ), $classes[ $request['family'] ] ?? array(), true );
	}

	/**
	 * Validates an identifier without accepting negative or lossy numeric aliases.
	 *
	 * @since 0.1.0
	 * @param mixed $value Native integer or positive decimal representation.
	 * @return int|null Positive identifier, or null for malformed/missing input.
	 */
	public function pcov_id( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return 0 < $value ? $value : null;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]*$/D', $value ) || strlen( $value ) > strlen( (string) PHP_INT_MAX ) || ( strlen( $value ) === strlen( (string) PHP_INT_MAX ) && strcmp( $value, (string) PHP_INT_MAX ) > 0 ) ) {
			return null;
		}
		return (int) $value;
	}
	/**
	 * Returns a safe finite-route denial.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Unsupported native route error.
	 */
	private function pcov_error(): \WP_Error {
		return new \WP_Error(
			'pcov_native_route_denied',
			__( 'This administration workflow is not available.', 'portalcove' ),
			array(
				'status'    => 403,
				'retryable' => false,
			)
		);
	}
}
