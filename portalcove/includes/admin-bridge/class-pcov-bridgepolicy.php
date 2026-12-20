<?php
/**
 * Native capability, object and finite selection policy.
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
 * Intersects the application policy with actual native object permissions.
 *
 * @since 0.1.0
 */
final class Pcov_BridgePolicy {
	/**
	 * Application authorization service.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Strict request classifier.
	 *
	 * @since 0.1.0
	 * @var Pcov_ScreenRegistry
	 */
	private Pcov_ScreenRegistry $pcov_registry;
	/**
	 * Creates a native authorization intersection.
	 *
	 * @since 0.1.0
	 * @param Pcov_Policy         $policy Application policy using current saved facts.
	 * @param Pcov_ScreenRegistry $registry Finite native registry.
	 */
	public function __construct( Pcov_Policy $policy, Pcov_ScreenRegistry $registry ) {
		$this->pcov_policy   = $policy;
		$this->pcov_registry = $registry;
	}
	/**
	 * Authorizes one fresh native request, including each mixed/bulk target.
	 *
	 * @since 0.1.0
	 * @param array $actor Fresh server-resolved current user.
	 * @param array $request Classified native descriptor.
	 * @param array $context Fresh server configuration and native selections.
	 * @return array|\WP_Error Authorized descriptor with decision/scope, or denial.
	 */
	public function pcov_authorize( array $actor, array $request, array $context ): array|\WP_Error {
		if ( 'user' !== ( $actor['kind'] ?? null ) || ! isset( $actor['user_id'], $actor['key'], $request['family'], $request['action'], $request['params'], $request['read_only'] ) || ! is_int( $actor['user_id'] ) || get_current_user_id() !== $actor['user_id'] || ! is_string( $actor['key'] ) || ! is_bool( $request['read_only'] ) ) {
			return $this->pcov_deny();
		}
		$family    = $request['family'];
		$selection = $context['native_selections'][ $family ] ?? null;
		if ( ! is_array( $selection ) || true !== ( $selection['enabled'] ?? null ) || ! isset( $selection['actions'] ) || ! is_array( $selection['actions'] ) || ! in_array( $request['action'], $selection['actions'], true ) ) {
			return $this->pcov_deny();
		}
		if ( in_array( $family, array( 'N09', 'N10' ), true ) && ! $this->pcov_owner( $actor, $context ) ) {
			return $this->pcov_deny();
		}
		$details = $this->pcov_details( $actor, $request, $selection, $context );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		$native                   = array(
			'family'        => $family,
			'surface'       => $request['path'],
			'action'        => $request['action'],
			'capabilities'  => $details['capabilities'],
			'object_ids'    => $details['object_ids'],
			'read_only'     => $request['read_only'],
			'trusted_code'  => 'N09' === $family,
			'post_type'     => $details['targets'][0]['type'],
			'resource_kind' => $details['targets'][0]['kind'],
		);
		$policy_context           = $context;
		$policy_context['native'] = $native;
		$decision                 = null;
		foreach ( $details['targets'] as $target ) {
			$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_native_authorize', $target, $policy_context );
			if ( is_wp_error( $decision ) ) {
				return $decision;
			}
			if ( ! isset( $decision['actor_key'], $decision['scope'] ) || $decision['actor_key'] !== $actor['key'] || ! is_array( $decision['scope'] ) ) {
				return $this->pcov_deny();
			}
		}
		if ( ! is_array( $decision ) ) {
			return $this->pcov_deny();
		}
		$request['decision'] = $decision;
		if ( isset( $details['widget_ids'] ) ) {
			$selection['widget_ids'] = $details['widget_ids']; }
		$request['selection'] = $selection;
		$request['native']    = $native;
		return $request;
	}
	/**
	 * Confirms the configured recovery owner using fresh native authority.
	 *
	 * @since 0.1.0
	 * @param array $actor Server current user.
	 * @param array $context Saved owner identities.
	 * @return bool Whether this exact user is a trusted configured owner.
	 */
	public function pcov_owner( array $actor, array $context ): bool {
		return isset( $actor['user_id'], $context['owner_user_ids'] ) && is_int( $actor['user_id'] ) && is_array( $context['owner_user_ids'] ) && in_array( $actor['user_id'], $context['owner_user_ids'], true ) && user_can( $actor['user_id'], 'manage_options' ) && user_can( $actor['user_id'], 'pcov_manage' );
	}
	/**
	 * Resolves actual targets and native capabilities for a selected family.
	 *
	 * @since 0.1.0
	 * @param array $actor Fresh current user.
	 * @param array $request Classified native request.
	 * @param array $selection Server-selected family values.
	 * @param array $context Protected-object and owner facts.
	 * @return array|\WP_Error Target/capability facts or denial.
	 */
	private function pcov_details( array $actor, array $request, array $selection, array $context ): array|\WP_Error {
		$family  = $request['family'];
		$params  = $request['params'];
		$caps    = array();
		$targets = array();
		$ids     = array();
		if ( 'dependency' === ( $request['resource'] ?? null ) ) {
			return $this->pcov_dependency( $actor, $request, $selection, $context ); }
		if ( in_array( $family, array( 'N01', 'N02' ), true ) ) {
			return $this->pcov_posts( $actor, $request, $selection, $context );
		}
		if ( 'N03' === $family ) {
			$taxonomy = $request['taxonomy'] ?? $params['taxonomy'] ?? null;
			if ( ! is_string( $taxonomy ) || ! $this->pcov_selected( $selection, 'taxonomies', $taxonomy ) ) {
				return $this->pcov_deny();
			}
			$tax = get_taxonomy( $taxonomy );
			if ( ! $tax ) {
				return $this->pcov_deny();
			}
			if ( array() === array_intersect( $tax->object_type, $context['native_selections']['N01']['post_types'] ?? array() ) ) {
				return $this->pcov_deny(); }
			$caps[] = $request['read_only'] ? ( 'ajax' === $request['transport'] ? $tax->cap->assign_terms : $tax->cap->manage_terms ) : ( str_contains( $request['action'], 'delete' ) ? $tax->cap->delete_terms : $tax->cap->edit_terms );
			$ids    = $this->pcov_ids( $params, array( 'tag_ID', 'tag_id', 'term_id', 'delete_tags' ), $request['object_id'] ?? null );
			if ( is_wp_error( $ids ) ) {
				return $ids;
			}
			foreach ( $ids as $id ) {
				$term = get_term( $id, $taxonomy );
				if ( ! $term || is_wp_error( $term ) || ( isset( $selection['term_ids'] ) && ! $this->pcov_selected( $selection, 'term_ids', $id ) ) || ! user_can( $actor['user_id'], str_contains( $request['action'], 'delete' ) ? 'delete_term' : 'edit_term', $id ) ) {
					return $this->pcov_deny();
				}
				$targets[] = $this->pcov_target( 'term', $id, $taxonomy );
			}
			if ( isset( $params['parent'] ) && '0' !== $params['parent'] && 0 !== $params['parent'] ) {
				$parent = $this->pcov_registry->pcov_id( $params['parent'] );
				$term   = null === $parent ? null : get_term( $parent, $taxonomy );
				if ( ! $term || is_wp_error( $term ) || ( isset( $selection['term_ids'] ) && ! $this->pcov_selected( $selection, 'term_ids', $parent ) ) ) {
					return $this->pcov_deny();
				}
			}
			$targets = array() !== $targets ? $targets : array( $this->pcov_target( 'term', null, $taxonomy ) );
		} elseif ( 'N04' === $family ) {
			$caps[] = 'edit_posts';
			$ids    = $this->pcov_ids( $params, array( 'c', 'id', 'comment_ID', 'comment_id', 'delete_comments' ), $this->pcov_rest_id( $request ) );
			if ( is_wp_error( $ids ) ) {
				return $ids;
			}
			foreach ( $ids as $id ) {
				$comment = get_comment( $id );
				if ( ! $comment || ! user_can( $actor['user_id'], 'edit_comment', $id ) ) {
					return $this->pcov_deny();
				}
				$parent = $this->pcov_post( (int) $comment->comment_post_ID, $actor, $context['native_selections']['N01'] ?? array(), $context, 'edit_post' );
				if ( is_wp_error( $parent ) ) {
					return $parent;
				}
				$targets[] = $this->pcov_target( 'comment', $id, 'comment' );
			}
			foreach ( array( 'comment_post_ID', 'comment_post_id', 'post_id', 'post', 'p' ) as $key ) {
				if ( isset( $params[ $key ] ) && 0 !== $params[ $key ] && '0' !== $params[ $key ] ) {
					$id = $this->pcov_registry->pcov_id( $params[ $key ] );
					if ( null === $id || is_wp_error( $this->pcov_post( $id, $actor, $context['native_selections']['N01'] ?? array(), $context, 'edit_post' ) ) ) {
						return $this->pcov_deny();
					}
				}
			}
			foreach ( array( 'parent', 'comment_parent' ) as $key ) {
				if ( ! isset( $params[ $key ] ) || in_array( $params[ $key ], array( 0, '0' ), true ) ) {
					continue; }
				$id      = $this->pcov_registry->pcov_id( $params[ $key ] );
				$comment = null === $id ? null : get_comment( $id );
				if ( ! $comment || ! user_can( $actor['user_id'], 'edit_comment', $id ) || is_wp_error( $this->pcov_post( (int) $comment->comment_post_ID, $actor, $context['native_selections']['N01'] ?? array(), $context, 'edit_post' ) ) ) {
					return $this->pcov_deny(); }
			}
			$targets = array() !== $targets ? $targets : array( $this->pcov_target( 'comment', null, 'comment' ) );
		} elseif ( 'N05' === $family ) {
			$details = $this->pcov_users( $actor, $request, $selection, $context );
			if ( is_wp_error( $details ) ) {
				return $details;
			}
			return $details;
		} elseif ( 'N06' === $family ) {
			return $this->pcov_menus( $actor, $request, $selection, $context );
		} elseif ( 'N07' === $family ) {
			return $this->pcov_widgets( $actor, $request, $selection );
		} elseif ( 'N08' === $family ) {
			$caps[] = 'manage_options';
			if ( 'rest' === $request['transport'] ) {
				if ( ! $request['read_only'] ) {
					return $this->pcov_deny();
				}
				$fields = $params['_fields'] ?? null;
				$fields = is_string( $fields ) ? explode( ',', $fields ) : $fields;
				if ( 'OPTIONS' !== $request['method'] && ( ! is_array( $fields ) || array() === $fields || array() !== array_diff( $fields, array( 'title', 'description' ) ) ) ) {
					return $this->pcov_deny();
				}
			} elseif ( 'options.php' === $request['path'] ) {
				if ( 'general' !== ( $params['option_page'] ?? null ) || 'update' !== ( $params['action'] ?? null ) || ! isset( $params['_wpnonce'] ) || ! is_string( $params['_wpnonce'] ) || ! wp_verify_nonce( $params['_wpnonce'], 'general-options' ) ) {
					return $this->pcov_deny();
				}
				$allowed = array( 'blogname', 'blogdescription', 'option_page', 'action', '_wpnonce', '_wp_http_referer', 'submit', 'pcov_frame', 'pcov_channel' );
				if ( array() !== array_diff( array_keys( $params ), $allowed ) || ( ! array_key_exists( 'blogname', $params ) && ! array_key_exists( 'blogdescription', $params ) ) ) {
					return $this->pcov_deny();
				}
				foreach ( array( 'blogname', 'blogdescription' ) as $key ) {
					if ( array_key_exists( $key, $params ) && ! is_string( $params[ $key ] ) ) {
						return $this->pcov_deny();
					}
				}
			}
			$targets[] = $this->pcov_target( 'option', 'general', 'general' );
		} elseif ( 'N09' === $family ) {
			return $this->pcov_maintenance( $actor, $request, $selection );
		} elseif ( 'N10' === $family ) {
			$caps[] = 'export.php' === $request['path'] ? 'export' : 'import';
			if ( true !== ( $selection['site_content_scope'] ?? null ) ) {
				return $this->pcov_deny();
			}
			if ( 'admin.php' === $request['path'] ) {
				$step = $params['step'] ?? '0';
				if ( ! in_array( $step, array( 0, 1, 2, '0', '1', '2' ), true ) || ( ( 0 === $step || '0' === $step ) ? 'GET' !== $request['method'] : 'POST' !== $request['method'] ) ) {
					return $this->pcov_deny();
				}
			}
			$targets[] = $this->pcov_target( 'native', 'site-content', Pcov_NativeSurfaces::PCOV_IMPORTER_ID );
		} else {
			return $this->pcov_deny();
		}
		foreach ( $caps as $cap ) {
			if ( ! user_can( $actor['user_id'], $cap ) ) {
				return $this->pcov_deny();
			}
		}
		return array(
			'targets'      => $targets,
			'capabilities' => $caps,
			'object_ids'   => $ids,
		);
	}
	/**
	 * Allows exact native editor read/render dependencies without entity writes.
	 *
	 * @since 0.1.0
	 * @param array $actor Current user.
	 * @param array $request Exact classified dependency request.
	 * @param array $selection Selected post type choices.
	 * @param array $context Companion selection and protected IDs.
	 * @return array|\WP_Error Native read/render facts or denial.
	 */
	private function pcov_dependency( array $actor, array $request, array $selection, array $context ): array|\WP_Error {
		$route  = $request['path'];
		$params = $request['params'];
		$types  = $selection['post_types'] ?? array();
		if ( ! is_array( $types ) || array() === $types ) {
			return $this->pcov_deny(); }
		if ( '/' === $route ) {
			$fields  = $params['_fields'] ?? null;
			$fields  = is_string( $fields ) ? explode( ',', $fields ) : $fields;
			$allowed = array( 'description', 'generate_animated_image_subsizes', 'gmt_offset', 'home', 'image_max_bit_depth', 'image_sizes', 'image_size_threshold', 'image_strip_meta', 'name', 'site_icon', 'site_icon_url', 'site_logo', 'timezone_string', 'url', 'page_for_posts', 'page_on_front', 'show_on_front' );
			if ( ! is_array( $fields ) || array() === $fields || array() !== array_diff( $fields, $allowed ) ) {
				return $this->pcov_deny(); }
		}
		if ( preg_match( '#^/wp/v2/types/([^/]+)$#D', $route, $matches ) && ! in_array( $matches[1], $types, true ) ) {
			return $this->pcov_deny(); }
		if ( preg_match( '#^/wp/v2/taxonomies/([^/]+)$#D', $route, $matches ) && ! $this->pcov_selected( $context['native_selections']['N03'] ?? array(), 'taxonomies', $matches[1] ) ) {
			return $this->pcov_deny(); }
		if ( '/wp/v2/search' === $route ) {
			$kind = $params['type'] ?? 'post';
			if ( ! in_array( $kind, array( 'post', 'term' ), true ) ) {
				return $this->pcov_deny(); }
			$subtypes = $params['subtype'] ?? 'any';
			$allowed  = 'post' === $kind ? $types : ( $context['native_selections']['N03']['taxonomies'] ?? array() );
			if ( 'any' !== $subtypes && ( ! is_array( $subtypes ) || array() !== array_diff( $subtypes, $allowed ) ) ) {
				return $this->pcov_deny(); }
		}
		if ( '/wp/v2/themes' === $route && ! in_array( $params['status'] ?? null, array( 'active', array( 'active' ) ), true ) ) {
			return $this->pcov_deny(); }
		if ( str_starts_with( $route, '/wp/v2/global-styles/themes/' ) ) {
			$prefix = '/wp/v2/global-styles/themes/' . get_stylesheet();
			if ( $route !== $prefix && $route !== $prefix . '/variations' ) {
				return $this->pcov_deny(); }
		}
		if ( preg_match( '#^/wp/v2/global-styles/([1-9][0-9]*)$#D', $route, $matches ) && \WP_Theme_JSON_Resolver::get_user_global_styles_post_id( false ) !== (int) $matches[1] ) {
			return $this->pcov_deny(); }
		if ( in_array( $route, array( '/wp/v2/entity-fields', '/wp/v2/entity-actions' ), true ) && ( 'postType' !== ( $params['kind'] ?? null ) || ! in_array( $params['name'] ?? null, $types, true ) ) ) {
			return $this->pcov_deny(); }
		if ( '/wp/v2/view-config' === $route && ( 'postType' !== ( $params['kind'] ?? null ) || ! in_array( $params['name'] ?? null, $types, true ) || 'form' !== ( $params['_fields'] ?? null ) ) ) {
			return $this->pcov_deny(); }
		if ( '/wp/v2/templates/lookup' === $route ) {
			$slug    = $params['slug'] ?? null;
			$allowed = array( 'front-page' );
			foreach ( $types as $type ) {
				$allowed[] = 'page' === $type ? 'page' : 'single-' . $type; }
			if ( ! is_string( $slug ) ) {
				return $this->pcov_deny(); }
			if ( ! in_array( $slug, $allowed, true ) ) {
				$valid = false;
				foreach ( $types as $type ) {
					$prefix = ( 'page' === $type ? 'page' : 'single-' . $type ) . '-';
					if ( str_starts_with( $slug, $prefix ) ) {
						$post = get_page_by_path( substr( $slug, strlen( $prefix ) ), OBJECT, $type );
						if ( $post && ! is_wp_error( $this->pcov_post( (int) $post->ID, $actor, $selection, $context, 'edit_post' ) ) ) {
							$valid = true; }
					}
				}
				if ( ! $valid ) {
					return $this->pcov_deny(); }
			}
		}
		if ( preg_match( '#^/wp/v2/(?:block-renderer|block-types)/([^/]+/[^/]+)$#D', $route, $matches ) && ! \WP_Block_Type_Registry::get_instance()->is_registered( $matches[1] ) ) {
			return $this->pcov_deny(); }
		if ( isset( $params['post_id'] ) ) {
			$id = $this->pcov_registry->pcov_id( $params['post_id'] );
			if ( null === $id || is_wp_error( $this->pcov_post( $id, $actor, $selection, $context, 'edit_post' ) ) ) {
				return $this->pcov_deny(); }
		}
		foreach ( $types as $type_name ) {
			$type = get_post_type_object( $type_name );
			if ( $type && user_can( $actor['user_id'], $type->cap->edit_posts ) ) {
				return array(
					'targets'      => array( $this->pcov_target( 'post', null, $type_name ) ),
					'capabilities' => array( $type->cap->edit_posts ),
					'object_ids'   => array(),
				);
			}
		}
		return $this->pcov_deny();
	}

	/**
	 * Resolves post, media, revision, autosave and consequential payload objects.
	 *
	 * @since 0.1.0
	 * @param array $actor Current user.
	 * @param array $request Classified request.
	 * @param array $selection Selected post/media boundaries.
	 * @param array $context Protected objects and companion selections.
	 * @return array|\WP_Error Resolved target facts or denial.
	 */
	private function pcov_posts( array $actor, array $request, array $selection, array $context ): array|\WP_Error {
		$params    = $request['params'];
		$media     = 'N02' === $request['family'];
		$type_name = $media ? 'attachment' : ( $request['post_type'] ?? $params['post_type'] ?? 'post' );
		$id_keys   = array( 'post', 'post_ID', 'post_id', 'postid', 'post_IDs', 'attachment_id', 'id', 'media', 'ids' );
		if ( $media ) {
			$id_keys = array( 'attachment_id', 'id', 'media', 'ids', 'postid' );
			if ( in_array( $request['path'], array( 'post.php', 'media.php' ), true ) ) {
				$id_keys[] = 'post';
				$id_keys[] = 'post_ID'; }
		}
		$ids = $this->pcov_ids( $params, $id_keys, $request['object_id'] ?? null );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		if ( 'get-revision-diffs' === $request['action'] ) {
			foreach ( array( 'from', 'to' ) as $key ) {
				if ( ! isset( $params[ $key ] ) || in_array( $params[ $key ], array( 0, '0' ), true ) ) {
					continue;
				} $id     = $this->pcov_registry->pcov_id( $params[ $key ] );
				$revision = null === $id ? null : get_post( $id );
				if ( ! $revision || 'revision' !== $revision->post_type || array() === $ids || ! in_array( (int) $revision->post_parent, $ids, true ) ) {
					return $this->pcov_deny();
				} $ids[] = $id; }
		}
		if ( isset( $params['revision'] ) ) {
			$revision = $this->pcov_registry->pcov_id( $params['revision'] );
			if ( null === $revision ) {
				return $this->pcov_deny();
			}
			$ids[] = $revision;
		}
		if ( isset( $request['child_id'] ) ) {
			$child = get_post( $request['child_id'] );
			if ( ! $child || 'revision' !== $child->post_type || (int) $child->post_parent !== $request['object_id'] ) {
				return $this->pcov_deny();
			}
			$ids[] = $request['child_id'];
		}
		if ( 'delete-meta' === $request['action'] && isset( $params['id'] ) ) {
			$meta = get_metadata_by_mid( 'post', $this->pcov_registry->pcov_id( $params['id'] ) ?? 0 );
			if ( ! $meta ) {
				return $this->pcov_deny();
			}
			$ids = array( (int) $meta->post_id );
		}
		$targets = array();
		$cap     = str_contains( $request['action'], 'delete' ) || in_array( $request['action'], array( 'trash', 'untrash', 'trash-post', 'untrash-post' ), true ) ? 'delete_post' : 'edit_post';
		foreach ( array_unique( $ids ) as $id ) {
			$post = $this->pcov_post( $id, $actor, $selection, $context, $cap );
			if ( is_wp_error( $post ) ) {
				return $post;
			}
			$type_name = $post->post_type;
			$targets[] = $this->pcov_target( 'post', (int) $post->ID, $post->post_type );
		}
		if ( ! is_string( $type_name ) || ( ! $media && ! $this->pcov_selected( $selection, 'post_types', $type_name ) ) ) {
			return $this->pcov_deny();
		}
		$type = get_post_type_object( $type_name );
		if ( ! $type ) {
			return $this->pcov_deny();
		}
		$caps = array( $media ? 'upload_files' : $type->cap->edit_posts );
		if ( array() === $targets && ! $request['read_only'] ) {
			$caps[] = $media ? 'upload_files' : $type->cap->create_posts;
		}
		foreach ( $caps as $required ) {
			if ( ! user_can( $actor['user_id'], $required ) ) {
				return $this->pcov_deny();
			}
		}
		$payload = $this->pcov_post_payload( $actor, $request, $selection, $context, $type );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}
		if ( 'heartbeat' === $request['action'] ) {
			$data = $params['data'] ?? array();
			if ( ! is_array( $data ) || array() !== array_diff( array_keys( $data ), array( 'wp-refresh-post-lock', 'wp-refresh-post-nonces', 'wp-autosave' ) ) ) {
				return $this->pcov_deny();
			}
			foreach ( $data as $message_key => $message ) {
				if ( ! is_array( $message ) ) {
					return $this->pcov_deny();
				}
				$post_id = $this->pcov_registry->pcov_id( $message['post_id'] ?? $message['post_ID'] ?? null );
				$post    = null === $post_id ? $this->pcov_deny() : $this->pcov_post( $post_id, $actor, $selection, $context, 'edit_post' );
				if ( is_wp_error( $post ) ) {
					return $this->pcov_deny(); }
				$targets[] = $this->pcov_target( 'post', $post_id, $post->post_type );
				$ids[]     = $post_id;
				if ( 'wp-autosave' === $message_key ) {
					$autosave              = $request;
					$autosave['params']    = $message;
					$autosave['read_only'] = false;
					$checked               = $this->pcov_post_payload( $actor, $autosave, $selection, $context, get_post_type_object( $post->post_type ) );
					if ( is_wp_error( $checked ) ) {
						return $checked; }
				}
			}
		}
		return array(
			'targets'      => array() !== $targets ? $targets : array( $this->pcov_target( 'post', null, $type_name ) ),
			'capabilities' => $caps,
			'object_ids'   => $ids,
		);
	}
	/**
	 * Checks a stored post and its real revision/attachment parent.
	 *
	 * @since 0.1.0
	 * @param int    $id Existing object identifier.
	 * @param array  $actor Current user.
	 * @param array  $selection Server-selected type/ownership scope.
	 * @param array  $context Explicit protected-post identities.
	 * @param string $cap Actual native object capability.
	 * @return \WP_Post|\WP_Error Resolved parent post or denial.
	 */
	public function pcov_post( int $id, array $actor, array $selection, array $context, string $cap ): \WP_Post|\WP_Error {
		if ( ! isset( $context['protected_post_ids'] ) || ! is_array( $context['protected_post_ids'] ) ) {
			return $this->pcov_deny();
		}
		$post = get_post( $id );
		if ( ! $post || in_array( $id, $context['protected_post_ids'], true ) || str_starts_with( $post->post_type, 'pcov_' ) || ! user_can( $actor['user_id'], $cap, $id ) ) {
			return $this->pcov_deny();
		}
		if ( 'revision' === $post->post_type ) {
			return $this->pcov_post( (int) $post->post_parent, $actor, $selection, $context, 'edit_post' );
		}
		if ( 'attachment' !== $post->post_type && ! $this->pcov_selected( $selection, 'post_types', $post->post_type ) ) {
			return $this->pcov_deny();
		}
		if ( ! isset( $selection['ownership'] ) || ! in_array( $selection['ownership'], array( 'own', 'all', 'ids' ), true ) || ( 'own' === $selection['ownership'] && (int) $post->post_author !== $actor['user_id'] ) || ( 'ids' === $selection['ownership'] && ! $this->pcov_selected( $selection, 'object_ids', $id ) ) ) {
			return $this->pcov_deny();
		}
		if ( isset( $selection['author_ids'] ) && array() !== $selection['author_ids'] && ! $this->pcov_selected( $selection, 'author_ids', (int) $post->post_author ) ) {
			return $this->pcov_deny();
		}
		if ( isset( $selection['states'] ) && is_array( $selection['states'] ) && array() !== $selection['states'] && ! in_array( $post->post_status, $selection['states'], true ) ) {
			return $this->pcov_deny(); }
		if ( 'attachment' === $post->post_type && 0 < (int) $post->post_parent ) {
			$parent = $this->pcov_post( (int) $post->post_parent, $actor, $context['native_selections']['N01'] ?? array(), $context, 'edit_post' );
			if ( is_wp_error( $parent ) ) {
				return $parent;
			}
		}
		return $post;
	}
	/**
	 * Checks consequential author, parent, taxonomy, media and heartbeat inputs.
	 *
	 * @since 0.1.0
	 * @param array         $actor Current user.
	 * @param array         $request Classified native request.
	 * @param array         $selection Current selected scope.
	 * @param array         $context Companion selected scopes.
	 * @param \WP_Post_Type $type Resolved registered type.
	 * @return true|\WP_Error True after every supplied reference is permitted.
	 */
	private function pcov_post_payload( array $actor, array $request, array $selection, array $context, \WP_Post_Type $type ): true|\WP_Error {
		$params = $request['params'];
		foreach ( array( 'post_author', 'post_author_override', 'author' ) as $key ) {
			if ( ! $request['read_only'] && isset( $params[ $key ] ) ) {
				$id = $this->pcov_registry->pcov_id( $params[ $key ] );
				if ( null === $id || ! get_userdata( $id ) || ( $id !== $actor['user_id'] && ( ! user_can( $actor['user_id'], $type->cap->edit_others_posts ) || 'own' === ( $selection['ownership'] ?? null ) || ! $this->pcov_selected( $selection, 'author_ids', $id ) ) ) ) {
					return $this->pcov_deny();
				}
			}
		}
		foreach ( array( 'post_status', 'status' ) as $key ) {
			if ( ! $request['read_only'] && isset( $params[ $key ] ) && ( ! is_string( $params[ $key ] ) || ( ! empty( $selection['states'] ) && ! in_array( $params[ $key ], $selection['states'], true ) ) ) ) {
				return $this->pcov_deny(); }
			if ( ! $request['read_only'] && isset( $params[ $key ] ) && in_array( $params[ $key ], array( 'publish', 'future', 'private' ), true ) && ! user_can( $actor['user_id'], $type->cap->publish_posts ) ) {
				return $this->pcov_deny();
			}
		}
		$parent_keys = array( 'parent', 'parent_id', 'post_parent', 'found_post_id' );
		if ( 'N02' === $request['family'] ) {
			$parent_keys[] = 'post_id';
			if ( 'rest' === $request['transport'] ) {
				$parent_keys[] = 'post'; }
		}
		foreach ( $parent_keys as $key ) {
			if ( isset( $params[ $key ] ) && 0 !== $params[ $key ] && '0' !== $params[ $key ] && '' !== $params[ $key ] ) {
				$id = $this->pcov_registry->pcov_id( $params[ $key ] );
				if ( null === $id || is_wp_error( $this->pcov_post( $id, $actor, $context['native_selections']['N01'] ?? array(), $context, 'edit_post' ) ) ) {
					return $this->pcov_deny();
				}
			}
		}
		foreach ( array( 'thumbnail_id', '_thumbnail_id', 'featured_media' ) as $key ) {
			if ( isset( $params[ $key ] ) && ! in_array( $params[ $key ], array( 0, '0', -1, '-1', '' ), true ) ) {
				$id         = $this->pcov_registry->pcov_id( $params[ $key ] );
				$attachment = null === $id ? null : get_post( $id );
				if ( ! $attachment || 'attachment' !== $attachment->post_type || is_wp_error( $this->pcov_post( $id, $actor, $context['native_selections']['N02'] ?? array(), $context, 'edit_post' ) ) ) {
					return $this->pcov_deny();
				}
			}
		}
		$attachment_ids = array();
		if ( isset( $params['attachment']['id'] ) ) {
			$attachment_ids[] = $params['attachment']['id']; }
		if ( isset( $params['attachments'] ) ) {
			if ( ! is_array( $params['attachments'] ) || 100 < count( $params['attachments'] ) ) {
				return $this->pcov_deny(); }
			$attachment_ids = array_merge( $attachment_ids, array_keys( $params['attachments'] ) );
		}
		foreach ( $attachment_ids as $value ) {
			$id   = $this->pcov_registry->pcov_id( $value );
			$post = null === $id ? null : get_post( $id );
			if ( ! $post || 'attachment' !== $post->post_type || is_wp_error( $this->pcov_post( $id, $actor, $context['native_selections']['N02'] ?? array(), $context, 'edit_post' ) ) ) {
				return $this->pcov_deny(); }
		}
		$taxonomies = get_object_taxonomies( $type->name, 'objects' );
		foreach ( $taxonomies as $taxonomy ) {
			$key    = null === $taxonomy->rest_base || '' === $taxonomy->rest_base ? $taxonomy->name : $taxonomy->rest_base;
			$values = $params[ $key ] ?? $params['tax_input'][ $taxonomy->name ] ?? null;
			if ( 'category' === $taxonomy->name && array_key_exists( 'post_category', $params ) ) {
				$values = $params['post_category']; }
			if ( 'post_tag' === $taxonomy->name && array_key_exists( 'tags_input', $params ) ) {
				$values = $params['tags_input']; }
			if ( null === $values ) {
				continue;
			}
			if ( ! $this->pcov_selected( $context['native_selections']['N03'] ?? array(), 'taxonomies', $taxonomy->name ) || ! user_can( $actor['user_id'], $taxonomy->cap->assign_terms ) ) {
				return $this->pcov_deny();
			}
			if ( is_array( $values ) ) {
				foreach ( $values as $value ) {
					if ( in_array( $value, array( 0, '0', '' ), true ) ) {
						continue;
					}
					$id   = $this->pcov_registry->pcov_id( $value );
					$term = null === $id ? null : get_term( $id, $taxonomy->name );
					if ( ! $term || is_wp_error( $term ) || ( isset( $context['native_selections']['N03']['term_ids'] ) && ! $this->pcov_selected( $context['native_selections']['N03'], 'term_ids', $id ) ) ) {
						return $this->pcov_deny();
					}
				}
			} elseif ( ! is_string( $values ) || isset( $context['native_selections']['N03']['term_ids'] ) ) {
				return $this->pcov_deny();
			}
		}
		return true;
	}
	/**
	 * Checks native user targets, protected identities and role assignments.
	 *
	 * @since 0.1.0
	 * @param array $actor Current user.
	 * @param array $request Classified user request.
	 * @param array $selection Selected account actions and role ceiling.
	 * @param array $context Configured owners/protected identities.
	 * @return array|\WP_Error Checked user facts.
	 */
	private function pcov_users( array $actor, array $request, array $selection, array $context ): array|\WP_Error {
		$params  = $request['params'];
		$rest_id = $this->pcov_rest_id( $request );
		$self    = 'profile.php' === $request['path'] || str_ends_with( $request['path'], '/users/me' );
		$ids     = $this->pcov_ids( $params, array( 'user_id', 'users', 'user' ), $self ? $actor['user_id'] : $rest_id );
		if ( is_wp_error( $ids ) || ! isset( $context['protected_user_ids'] ) || ! is_array( $context['protected_user_ids'] ) ) {
			return $this->pcov_deny();
		}
		$targets = array();
		$delete  = str_contains( $request['action'], 'delete' );
		$create  = 'user-new.php' === $request['path'] || ( 'rest' === $request['transport'] && ! $request['read_only'] && array() === $ids );
		$caps    = array( $create ? 'create_users' : ( $delete ? 'delete_users' : ( $self ? 'read' : 'list_users' ) ) );
		foreach ( $ids as $id ) {
			if ( ! get_userdata( $id ) || ( $self && $id !== $actor['user_id'] ) || ( ! $self && ( ! $this->pcov_selected( $selection, 'user_ids', $id ) || in_array( $id, $context['protected_user_ids'], true ) || in_array( $id, $context['owner_user_ids'] ?? array(), true ) ) ) || ! user_can( $actor['user_id'], $delete ? 'delete_user' : 'edit_user', $id ) ) {
				return $this->pcov_deny();
			}
			if ( ! $self && ( in_array( $id, $context['delegation']['protected_user_ids'] ?? array(), true ) || array() !== array_intersect( get_userdata( $id )->roles, array_merge( array( 'administrator' ), $context['delegation']['protected_roles'] ?? array() ) ) ) ) {
				return $this->pcov_deny(); }
			$targets[] = $this->pcov_target( 'user', $id, 'user' );
		}
		$roles = $request['read_only'] ? array() : ( $params['roles'] ?? ( isset( $params['role'] ) ? array( $params['role'] ) : array() ) );
		if ( ! is_array( $roles ) ) {
			return $this->pcov_deny(); }
		if ( ! $request['read_only'] ) {
			foreach ( array( 'new_role', 'new_role2' ) as $key ) {
				if ( ! isset( $params[ $key ] ) || in_array( $params[ $key ], array( '', '-1' ), true ) ) {
					continue;
				} if ( ! is_string( $params[ $key ] ) ) {
					return $this->pcov_deny();
				} $roles[] = $params[ $key ]; }
		}
		if ( $create && ! $request['read_only'] && array() === $roles ) {
			$roles = array( get_option( 'default_role' ) ); }
		foreach ( $roles as $role ) {
			if ( ! is_string( $role ) || ! $this->pcov_role_allowed( $actor, $role, $selection, $context ) || ! user_can( $actor['user_id'], 'promote_users' ) ) {
				return $this->pcov_deny();
			}
			foreach ( $ids as $id ) {
				if ( $id === $actor['user_id'] || ! user_can( $actor['user_id'], 'promote_user', $id ) ) {
					return $this->pcov_deny();
				}
			}
		}
		if ( $delete && ( isset( $params['reassign_user'] ) || isset( $params['reassign'] ) ) ) {
			$id = $this->pcov_registry->pcov_id( $params['reassign_user'] ?? $params['reassign'] );
			if ( null === $id || ! $this->pcov_selected( $selection, 'user_ids', $id ) || in_array( $id, $ids, true ) || ! get_userdata( $id ) ) {
				return $this->pcov_deny();
			}
		}
		foreach ( $caps as $cap ) {
			if ( ! user_can( $actor['user_id'], $cap ) ) {
				return $this->pcov_deny();
			}
		}
		return array(
			'targets'      => array() !== $targets ? $targets : array( $this->pcov_target( 'user', null, 'user' ) ),
			'capabilities' => $caps,
			'object_ids'   => $ids,
		);
	}

	/**
	 * Applies the same current capability ceiling as delegated role assignment.
	 *
	 * @since 0.1.0
	 * @param array  $actor Fresh acting user.
	 * @param string $role_key Native role slug.
	 * @param array  $selection Current native user role selection.
	 * @param array  $context Current access delegation facts.
	 * @return bool Whether this complete role can be granted.
	 */
	public function pcov_role_allowed( array $actor, string $role_key, array $selection, array $context ): bool {
		$delegation = $context['delegation'] ?? null;
		$role       = get_role( $role_key );
		if ( ! is_array( $delegation ) || ! $role || ! $this->pcov_selected( $selection, 'assignable_roles', $role_key ) || ! in_array( $role_key, $delegation['assignable_roles'] ?? array(), true ) || in_array( $role_key, array_merge( array( 'administrator' ), $delegation['protected_roles'] ?? array() ), true ) ) {
			return false; }
		$reserved = array( 'manage_options', 'pcov_manage', 'promote_users', 'create_users', 'edit_users', 'delete_users', 'unfiltered_html', 'unfiltered_upload', 'edit_plugins', 'edit_themes', 'install_plugins', 'install_themes', 'update_plugins', 'update_themes', 'delete_plugins', 'delete_themes', 'activate_plugins', 'switch_themes', 'update_core' );
		foreach ( $role->capabilities as $capability => $grant ) {
			if ( true === $grant && ( ! in_array( $capability, $delegation['grantable_capabilities'] ?? array(), true ) || in_array( $capability, $reserved, true ) || ! user_can( $actor['user_id'], $capability ) ) ) {
				return false; }
		}
		return true;
	}

	/**
	 * Checks registered widget/sidebar/type selections before native mutations.
	 *
	 * @since 0.1.0
	 * @param array $actor Current user.
	 * @param array $request Classified widget request.
	 * @param array $selection Explicit sidebar/widget choices.
	 * @return array|\WP_Error Widget facts or denial.
	 */
	private function pcov_widgets( array $actor, array $request, array $selection ): array|\WP_Error {
		global $wp_registered_sidebars, $wp_registered_widgets, $wp_widget_factory;
		if ( ! user_can( $actor['user_id'], 'edit_theme_options' ) || ! current_theme_supports( 'widgets' ) || ! isset( $selection['sidebar_ids'], $selection['widget_types'], $selection['widget_ids'] ) || ! is_array( $selection['sidebar_ids'] ) || ! is_array( $selection['widget_types'] ) || ! is_array( $selection['widget_ids'] ) ) {
			return $this->pcov_deny(); }
		$params = $request['params'];
		foreach ( array( 'sidebar', 'sidebar_id' ) as $key ) {
			if ( isset( $params[ $key ] ) && ( ! is_string( $params[ $key ] ) || ! $this->pcov_selected( $selection, 'sidebar_ids', $params[ $key ] ) || ! isset( $wp_registered_sidebars[ $params[ $key ] ] ) ) ) {
				return $this->pcov_deny(); }
		}
		$widget_ids = $selection['widget_ids'];
		$route_kind = $request['route_parts'][1] ?? null;
		$route_id   = $request['route_parts'][2] ?? null;
		if ( 'sidebars' === $route_kind && null !== $route_id && ( ! $this->pcov_selected( $selection, 'sidebar_ids', $route_id ) || ! isset( $wp_registered_sidebars[ $route_id ] ) ) ) {
			return $this->pcov_deny(); }
		if ( 'widget-types' === $route_kind && null !== $route_id && ! $this->pcov_selected( $selection, 'widget_types', $route_id ) ) {
			return $this->pcov_deny(); }
		$id_base = $params['id_base'] ?? null;
		if ( null !== $id_base && ( ! is_string( $id_base ) || ! $this->pcov_selected( $selection, 'widget_types', $id_base ) ) ) {
			return $this->pcov_deny(); }
		if ( true === ( $selection['allow_create'] ?? null ) ) {
			$stored = get_option( 'sidebars_widgets', array() );
			foreach ( $selection['sidebar_ids'] as $sidebar ) {
				foreach ( $stored[ $sidebar ] ?? array() as $id ) {
					if ( isset( $wp_registered_widgets[ $id ] ) && $this->pcov_widget_type( $id, $selection ) ) {
						$widget_ids[] = $id; }
				}
			}
		}
		$candidates = array();
		foreach ( array( 'widget-id', 'widget_id', 'editwidget' ) as $key ) {
			if ( isset( $params[ $key ] ) ) {
				if ( ! is_string( $params[ $key ] ) ) {
					return $this->pcov_deny();
				} $candidates[] = $params[ $key ]; }
		}
		if ( 'widgets' === $route_kind && null !== $route_id ) {
			$candidates[] = $route_id; }
		if ( 'rest' === $request['transport'] && ! $request['read_only'] && 'widgets' === $route_kind && null === $route_id && is_string( $id_base ) ) {
			$next = 1;
			foreach ( array_keys( $wp_registered_widgets ) as $known_id ) {
				if ( preg_match( '/^' . preg_quote( $id_base, '/' ) . '-([0-9]+)$/D', $known_id, $known ) ) {
					$next = max( $next, (int) $known[1] ); }
			}
			$candidates[] = $id_base . '-' . ( $next + 1 );
		}
		foreach ( $candidates as $id ) {
			if ( in_array( $id, $widget_ids, true ) && isset( $wp_registered_widgets[ $id ] ) && $this->pcov_widget_type( $id, $selection ) ) {
				continue; }
			if ( true !== ( $selection['allow_create'] ?? null ) || ! is_string( $id_base ) || ! preg_match( '/^' . preg_quote( $id_base, '/' ) . '-([1-9][0-9]*)$/D', $id, $matches ) || isset( $wp_registered_widgets[ $id ] ) || ! isset( $params['sidebar'] ) ) {
				return $this->pcov_deny(); }
			$next       = 1;
			$registered = false;
			foreach ( $wp_widget_factory->widgets ?? array() as $widget ) {
				if ( $widget instanceof \WP_Widget && $widget->id_base === $id_base ) {
					$registered = true; }
			}
			foreach ( array_keys( $wp_registered_widgets ) as $known_id ) {
				if ( preg_match( '/^' . preg_quote( $id_base, '/' ) . '-([0-9]+)$/D', $known_id, $known ) ) {
					$next = max( $next, (int) $known[1] ); }
			}
			if ( ! $registered || (int) $matches[1] !== $next + 1 ) {
				return $this->pcov_deny(); }
			$widget_ids[] = $id;
		}
		if ( 'rest' === $request['transport'] && ! $request['read_only'] && 'widgets' === $route_kind && null === $route_id && ( true !== ( $selection['allow_create'] ?? null ) || null === $id_base || ! isset( $params['sidebar'] ) ) ) {
			return $this->pcov_deny(); }
		$payloads = array( $params );
		if ( isset( $params['form_data'] ) ) {
			if ( ! is_array( $params['form_data'] ) || ! is_string( $id_base ) || array() !== array_diff( array_keys( $params['form_data'] ), array( 'widget-' . $id_base, 'sidebar' ) ) || ( isset( $params['form_data']['sidebar'] ) && ( ( $params['sidebar'] ?? null ) !== $params['form_data']['sidebar'] ) ) ) {
				return $this->pcov_deny(); }
			$payloads[] = $params['form_data'];
		}
		foreach ( $payloads as $payload ) {
			foreach ( $payload as $key => $instances ) {
				if ( ! str_starts_with( (string) $key, 'widget-' ) || in_array( $key, array( 'widget-id', 'widget-width', 'widget-height' ), true ) ) {
					continue;
				} $base = substr( $key, 7 );
				if ( ! $this->pcov_selected( $selection, 'widget_types', $base ) || ! is_array( $instances ) ) {
					return $this->pcov_deny();
				} foreach ( array_keys( $instances ) as $number ) {
					if ( ! in_array( $base . '-' . $number, $widget_ids, true ) ) {
								return $this->pcov_deny(); }
				}
			}
		}
		foreach ( array( 'sidebars', 'widgets' ) as $key ) {
			if ( ! isset( $params[ $key ] ) ) {
				continue; }
			if ( ! is_array( $params[ $key ] ) ) {
				return $this->pcov_deny(); }
			$maps = 'widgets' === $key ? array( $params['sidebar'] ?? $route_id ?? ( 'delete-inactive-widgets' === $request['action'] ? 'wp_inactive_widgets' : '' ) => $params[ $key ] ) : $params[ $key ];
			foreach ( $maps as $sidebar => $widgets ) {
				if ( ! $this->pcov_selected( $selection, 'sidebar_ids', $sidebar ) ) {
					return $this->pcov_deny();
				} $widgets = is_string( $widgets ) ? array_filter( explode( ',', $widgets ), 'strlen' ) : $widgets;
				if ( ! is_array( $widgets ) || array() !== array_diff( $widgets, $widget_ids ) ) {
					return $this->pcov_deny(); }
			}
		}
		return array(
			'targets'      => array( $this->pcov_target( 'native', 'widgets', 'widgets' ) ),
			'capabilities' => array( 'edit_theme_options' ),
			'object_ids'   => array(),
			'widget_ids'   => array_values( array_unique( $widget_ids ) ),
		);
	}
	/**
	 * Resolves an instance to a currently registered selected widget type.
	 *
	 * @since 0.1.0
	 * @param string $id Exact native instance ID.
	 * @param array  $selection Current widget type selection.
	 * @return bool Whether the registered callback belongs to a selected real widget.
	 */
	private function pcov_widget_type( string $id, array $selection ): bool {
		global $wp_registered_widgets;
		$callback = $wp_registered_widgets[ $id ]['callback'] ?? null;
		return is_array( $callback ) && isset( $callback[0] ) && $callback[0] instanceof \WP_Widget && $this->pcov_selected( $selection, 'widget_types', $callback[0]->id_base );
	}
	/**
	 * Resolves selected native menus and every existing or newly linked menu item.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native user.
	 * @param array $request Finite menu request.
	 * @param array $selection Explicit menu and location selection.
	 * @param array $context Companion post/taxonomy rules.
	 * @return array|\WP_Error Authorized real menu facts or denial.
	 */
	private function pcov_menus( array $actor, array $request, array $selection, array $context ): array|\WP_Error {
		if ( ! user_can( $actor['user_id'], 'edit_theme_options' ) || ( ! current_theme_supports( 'menus' ) && ! current_theme_supports( 'widgets' ) ) || empty( $selection['menu_ids'] ) || ! is_array( $selection['menu_ids'] ) ) {
			return $this->pcov_deny(); }
		$params      = $request['params'];
		$menu_params = $params;
		foreach ( array( 'menu', 'menu_id', 'nav-menu' ) as $key ) {
			if ( isset( $menu_params[ $key ] ) && in_array( $menu_params[ $key ], array( 0, '0', '' ), true ) ) {
				unset( $menu_params[ $key ] ); }
		}
		$ids = $this->pcov_ids( $menu_params, array( 'menu', 'menu_id', 'nav-menu', 'menus' ), 'term' === ( $request['resource'] ?? '' ) ? $request['object_id'] ?? null : null );
		if ( is_wp_error( $ids ) ) {
			return $ids; }
		$item_ids = array();
		foreach ( array( 'menu-item-db-id', 'menu-item-parent-id' ) as $key ) {
			if ( isset( $params[ $key ] ) ) {
				foreach ( (array) $params[ $key ] as $value ) {
					if ( in_array( $value, array( 0, '0', '' ), true ) ) {
						continue;
					} $id = $this->pcov_registry->pcov_id( $value );
					if ( null === $id ) {
						return $this->pcov_deny();
					} $item_ids[] = $id; }
			}
		}
		if ( 'post' === ( $request['resource'] ?? '' ) && isset( $request['object_id'] ) ) {
			$item_ids[] = $request['object_id']; }
		if ( isset( $params['menu-item'] ) && ! is_array( $params['menu-item'] ) ) {
			$id = $this->pcov_registry->pcov_id( $params['menu-item'] );
			if ( null === $id ) {
				return $this->pcov_deny();
			} $item_ids[] = $id; }
		foreach ( array_unique( $item_ids ) as $id ) {
			$item  = get_post( $id );
			$menus = wp_get_object_terms( $id, 'nav_menu', array( 'fields' => 'ids' ) );
			if ( ! $item || 'nav_menu_item' !== $item->post_type || is_wp_error( $menus ) || array() === array_intersect( $menus, $selection['menu_ids'] ) || ! user_can( $actor['user_id'], 'edit_post', $id ) || ( array() !== $ids && array() === array_intersect( $menus, $ids ) ) ) {
				return $this->pcov_deny(); }
			if ( array() === $ids ) {
				$ids = array_values( array_intersect( $menus, $selection['menu_ids'] ) ); }
		}
		if ( array() === $ids ) {
			$ids = $selection['menu_ids']; }
		$targets = array();
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || ! $this->pcov_selected( $selection, 'menu_ids', $id ) || ! wp_get_nav_menu_object( $id ) ) {
				return $this->pcov_deny();
			} $targets[] = $this->pcov_target( 'term', $id, 'nav_menu' ); }
		$items = array();
		if ( isset( $params['menu-item'] ) && is_array( $params['menu-item'] ) ) {
			$items = $params['menu-item']; }
		if ( isset( $params['menu-item-type'] ) && is_array( $params['menu-item-type'] ) ) {
			foreach ( $params['menu-item-type'] as $key => $type ) {
				$items[] = array(
					'menu-item-type'      => $type,
					'menu-item-object'    => $params['menu-item-object'][ $key ] ?? null,
					'menu-item-object-id' => $params['menu-item-object-id'][ $key ] ?? null,
				); }
		}
		if ( isset( $params['type'] ) && 'rest' === $request['transport'] ) {
			$items[] = array(
				'menu-item-type'      => $params['type'],
				'menu-item-object'    => $params['object'] ?? null,
				'menu-item-object-id' => $params['object_id'] ?? null,
			); }
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				return $this->pcov_deny(); }
			$type   = $item['menu-item-type'] ?? null;
			$object = $item['menu-item-object'] ?? null;
			if ( 'custom' === $type ) {
				continue; }
			$id = $this->pcov_registry->pcov_id( $item['menu-item-object-id'] ?? null );
			if ( null === $id || ! is_string( $object ) ) {
				return $this->pcov_deny(); }
			if ( 'post_type' === $type ) {
				$post = get_post( $id );
				if ( ! $post || $post->post_type !== $object || is_wp_error( $this->pcov_post( $id, $actor, $context['native_selections']['N01'] ?? array(), $context, 'read_post' ) ) ) {
					return $this->pcov_deny(); }
			} elseif ( 'taxonomy' === $type ) {
				$term = get_term( $id, $object );
				if ( ! $term || is_wp_error( $term ) || ! $this->pcov_selected( $context['native_selections']['N03'] ?? array(), 'taxonomies', $object ) || ( isset( $context['native_selections']['N03']['term_ids'] ) && ! $this->pcov_selected( $context['native_selections']['N03'], 'term_ids', $id ) ) ) {
					return $this->pcov_deny(); }
			} elseif ( 'post_type_archive' !== $type || ! $this->pcov_selected( $context['native_selections']['N01'] ?? array(), 'post_types', $object ) ) {
				return $this->pcov_deny(); }
		}
		foreach ( array( 'menu-locations', 'menu_locations', 'locations' ) as $key ) {
			if ( ! isset( $params[ $key ] ) ) {
				continue; }
			if ( ! is_array( $params[ $key ] ) ) {
				return $this->pcov_deny(); }
			foreach ( $params[ $key ] as $location => $menu ) {
				if ( ! $this->pcov_selected( $selection, 'menu_locations', $location ) || ! isset( get_registered_nav_menus()[ $location ] ) || ( ! in_array( $menu, array( 0, '0' ), true ) && ! $this->pcov_selected( $selection, 'menu_ids', $this->pcov_registry->pcov_id( $menu ) ) ) ) {
					return $this->pcov_deny(); }
			}
		}
		if ( 'location' === ( $request['resource'] ?? '' ) && isset( $request['route_parts'][1] ) && ! $this->pcov_selected( $selection, 'menu_locations', $request['route_parts'][1] ) ) {
			return $this->pcov_deny(); }
		return array(
			'targets'      => $targets,
			'capabilities' => array( 'edit_theme_options' ),
			'object_ids'   => $ids,
		);
	}

	/**
	 * Checks exact native maintenance actions and installed/repository identities.
	 *
	 * @since 0.1.0
	 * @param array $actor Trusted current owner.
	 * @param array $request Classified maintenance request.
	 * @param array $selection Explicit selected packages/actions.
	 * @return array|\WP_Error Native maintenance facts or denial.
	 */
	private function pcov_maintenance( array $actor, array $request, array $selection ): array|\WP_Error {
		$params  = $request['params'];
		$action  = $request['action'];
		$theme   = str_contains( $request['path'], 'theme' ) || str_contains( $action, 'theme' );
		$upload  = str_starts_with( $action, 'upload-' );
		$install = str_contains( $action, 'install' ) || str_contains( $request['path'], '-install.php' ) || 'query-themes' === $action;
		$update  = str_contains( $action, 'upgrade' ) || str_contains( $action, 'update' );
		$cap     = $theme ? 'switch_themes' : 'activate_plugins';
		if ( $upload ) {
			$cap = $theme ? 'upload_themes' : 'upload_plugins'; } elseif ( $update ) {
			$cap = $theme ? 'update_themes' : 'update_plugins'; } elseif ( $install ) {
				$cap = $theme ? 'install_themes' : 'install_plugins'; }
			if ( ! user_can( $actor['user_id'], $cap ) || ( $upload && true !== ( $selection['native_uploads'] ?? null ) ) ) {
				return $this->pcov_deny(); }
			foreach ( array( 'url', 'package', 'package_url', 'path' ) as $key ) {
				if ( isset( $params[ $key ] ) ) {
						return $this->pcov_deny(); }
			}
			$identity_count = 0;
			$keys           = $theme ? array( 'theme', 'themes', 'stylesheet', 'slug', 'checked' ) : array( 'plugin', 'plugins', 'slug', 'checked' );
			foreach ( $keys as $key ) {
				if ( ! isset( $params[ $key ] ) ) {
					continue; }
				if ( ! is_array( $params[ $key ] ) && ! is_string( $params[ $key ] ) ) {
					return $this->pcov_deny(); }
				$identities = is_array( $params[ $key ] ) ? $params[ $key ] : explode( ',', $params[ $key ] );
				if ( array() === $identities || 100 < count( $identities ) ) {
					return $this->pcov_deny(); }
				foreach ( $identities as $identity ) {
					if ( ! is_string( $identity ) || '' === $identity || 0 !== validate_file( $identity ) ) {
						return $this->pcov_deny(); }
					$repository    = $install || in_array( $action, array( 'plugin-information', 'theme-information' ), true );
					$selection_key = $theme ? ( $repository ? 'theme_slugs' : 'themes' ) : ( $repository ? 'plugin_slugs' : 'plugins' );
					if ( ! $this->pcov_selected( $selection, $selection_key, $identity ) || ( ! $repository && ( $theme ? ! wp_get_theme( $identity )->exists() : ! isset( get_plugins()[ $identity ] ) ) ) ) {
						return $this->pcov_deny(); }
					if ( ! $theme && str_starts_with( $action, 'activate' ) && ! user_can( $actor['user_id'], 'activate_plugin', $identity ) ) {
						return $this->pcov_deny(); }
					if ( ! $theme && str_starts_with( $action, 'deactivate' ) && ! user_can( $actor['user_id'], 'deactivate_plugin', $identity ) ) {
						return $this->pcov_deny(); }
					++$identity_count;
				}
			}
			if ( ! $request['read_only'] && ! $upload && 0 === $identity_count ) {
				return $this->pcov_deny(); }
			return array(
				'targets'      => array( $this->pcov_target( 'native', 'maintenance', $theme ? 'theme' : 'plugin' ) ),
				'capabilities' => array( $cap ),
				'object_ids'   => array(),
			);
	}
	/**
	 * Extracts positive IDs atomically, rejecting malformed or oversized lists.
	 *
	 * @since 0.1.0
	 * @param array    $params Uns lashed native fields.
	 * @param array    $keys Exact accepted ID-bearing fields.
	 * @param int|null $initial Optional route-resolved ID. Default null.
	 * @return array|\WP_Error Distinct IDs or denial.
	 */
	private function pcov_ids( array $params, array $keys, ?int $initial = null ): array|\WP_Error {
		$ids = null === $initial ? array() : array( $initial );
		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $params ) ) {
				continue;
			}
			$values = is_array( $params[ $key ] ) ? $params[ $key ] : array( $params[ $key ] );
			if ( 100 < count( $values ) ) {
				return $this->pcov_deny();
			}
			foreach ( $values as $value ) {
				$id = $this->pcov_registry->pcov_id( $value );
				if ( null === $id ) {
					return $this->pcov_deny();
				}
				$ids[] = $id;
			}
		}
		return array_values( array_unique( $ids ) );
	}
	/**
	 * Resolves an exact numeric REST item segment.
	 *
	 * @since 0.1.0
	 * @param array $request Classified descriptor.
	 * @return int|null Route ID, or null for collection/non-numeric item.
	 */
	private function pcov_rest_id( array $request ): ?int {
		return isset( $request['route_parts'][1] ) ? $this->pcov_registry->pcov_id( $request['route_parts'][1] ) : null;
	}
	/**
	 * Checks explicit membership without treating an empty list as unrestricted.
	 *
	 * @since 0.1.0
	 * @param array  $selection Trusted family configuration.
	 * @param string $key Exact selected list name.
	 * @param mixed  $value Resolved identifier/key.
	 * @return bool Whether an explicit configured list contains this value.
	 */
	public function pcov_selected( array $selection, string $key, mixed $value ): bool {
		return isset( $selection[ $key ] ) && is_array( $selection[ $key ] ) && in_array( $value, $selection[ $key ], true );
	}
	/**
	 * Builds a server-resolved target in the shared ABI shape.
	 *
	 * @since 0.1.0
	 * @param string          $kind Actual entity kind.
	 * @param int|string|null $id Existing ID or null for collection/create.
	 * @param string          $type Registered subtype.
	 * @return array Shared target DTO.
	 */
	private function pcov_target( string $kind, int|string|null $id, string $type ): array {
		return array(
			'kind'     => $kind,
			'id'       => $id,
			'type'     => $type,
			'revision' => null,
		);
	}
	/**
	 * Returns a safe authorization error without disclosing target data.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Native scope denial.
	 */
	private function pcov_deny(): \WP_Error {
		return new \WP_Error(
			'pcov_native_scope_denied',
			__( 'You cannot use this administration operation.', 'portalcove' ),
			array(
				'status'    => 403,
				'retryable' => false,
			)
		);
	}
}
