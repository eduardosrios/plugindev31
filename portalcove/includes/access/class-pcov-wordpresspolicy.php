<?php
/**
 * Server-authoritative operation, audience and native-object policy.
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
 * Intersects native capabilities with saved product restrictions.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressPolicy implements Pcov_Policy {
	/**
	 * Request authority issuer.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Access settings.
	 *
	 * @var Pcov_AccessSettings
	 */
	private Pcov_AccessSettings $pcov_settings;
	/**
	 * Fixed root operation registry.
	 *
	 * @var array<string,bool>
	 */
	private array $pcov_operations = array();
	/**
	 * Current domain facts: operation, target, actor.
	 *
	 * @var callable|null
	 */
	private $pcov_resources;
	/**
	 * Current plan test: actor, required plan IDs.
	 *
	 * @var callable|null
	 */
	private $pcov_plans;
	/**
	 * Current protected native post IDs.
	 *
	 * @var callable|null
	 */
	private $pcov_protected;
	/**
	 * Inject immutable registrations and read-only current authority readers.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressActorResolver $actors Shared request actor resolver.
	 * @param Pcov_DefinitionRepository   $definitions Saved definitions.
	 * @param array                       $operations Fixed registered operation names or registry rows.
	 * @param callable|null               $resources Read current resource policy facts, never request flags.
	 * @param callable|null               $plans Return bool or WP_Error for actor and required plan IDs.
	 * @param callable|null               $protected_posts Return current protected native post IDs or WP_Error.
	 */
	public function __construct( Pcov_WordPressActorResolver $actors, Pcov_DefinitionRepository $definitions, array $operations, ?callable $resources = null, ?callable $plans = null, ?callable $protected_posts = null ) {
		$this->pcov_actors      = $actors;
		$this->pcov_definitions = $definitions;
		$this->pcov_settings    = new Pcov_AccessSettings( $definitions );
		$this->pcov_resources   = $resources;
		$this->pcov_plans       = $plans;
		$this->pcov_protected   = $protected_posts;
		foreach ( $operations as $key => $entry ) {
			$name = is_string( $entry ) ? $entry : ( is_array( $entry ) ? ( $entry['key'] ?? null ) : ( is_string( $key ) ? $key : null ) );
			if ( is_string( $name ) && preg_match( '/\Apcov_[a-z0-9_]+\z/D', $name ) ) {
				$this->pcov_operations[ $name ] = true;
			}
		}
	}
	/**
	 * Authorize an exact operation against current actor, form and native state.
	 *
	 * @since 0.1.0
	 * @param array  $actor Resolver-issued actor.
	 * @param string $operation Fixed registered operation.
	 * @param array  $target Trusted target, never raw posted ownership.
	 * @param array  $context Trusted coordinator context.
	 * @return array|\WP_Error PolicyDecision or safe denial.
	 */
	public function pcov_decide( array $actor, string $operation, array $target, array $context ): array|\WP_Error {
		if ( ! isset( $this->pcov_operations[ $operation ] ) ) {
			return $this->pcov_deny( 'pcov_unknown_operation', 400 );
		}
		$facts = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		if ( ! isset( $target['kind'] ) || ! is_string( $target['kind'] ) ) {
			return $this->pcov_deny( 'pcov_invalid_request', 400 );
		}
		$record = $this->pcov_settings->pcov_read();
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		$settings = $record['values'];
		$rule     = $settings['operations'][ $operation ] ?? array();
		if ( ! is_array( $rule ) ) {
			return $this->pcov_deny();
		}
		if ( 'pcov_asset_begin' === $operation && true !== ( $rule['enabled'] ?? false ) ) {
			return $this->pcov_deny(); }
		if ( 'definition' === $target['kind'] && null !== ( $target['id'] ?? null ) && isset( $rule['definition_ids'] ) && ! in_array( $target['id'], $rule['definition_ids'], true ) ) {
			return $this->pcov_deny(); }
		$check = $this->pcov_rule( $actor, $rule );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$form = $this->pcov_form( $context );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( null !== $form ) {
			$check = $this->pcov_rule( $actor, $form['workflow']['access'] ?? array() );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
			if ( isset( $form['workflow']['validation_operation'] ) && in_array( $operation, array( 'pcov_content_create', 'pcov_content_edit', 'pcov_account_register', 'pcov_profile_edit', 'pcov_user_edit', 'pcov_term_create', 'pcov_term_edit' ), true ) && $form['workflow']['validation_operation'] !== $operation ) {
				return $this->pcov_deny();
			}
		}
		$rule = $this->pcov_intersect_rules( $rule, null === $form ? array() : ( $form['workflow']['access'] ?? array() ) );
		if ( in_array( $operation, array( 'pcov_directory_list', 'pcov_directory_read' ), true ) ) {
			return $this->pcov_directory( $actor, $operation, $target, $context, $rule );
		}
		$dashboard  = null;
		$is_manager = 'user' === $actor['kind'] && user_can( $actor['user_id'], 'pcov_manage' ) && user_can( $actor['user_id'], 'manage_options' );
		if ( 'pcov_definition_read' === $operation && 'definition' === $target['kind'] && 'dashboard' === ( $target['type'] ?? null ) && ( ! $is_manager || isset( $context['panel_id'] ) || true === ( $context['portal'] ?? false ) ) ) {
			$dashboard = $this->pcov_dashboard( $actor, $target, $context, $settings );
			if ( is_wp_error( $dashboard ) ) {
				return $dashboard; }
		}
		if ( in_array( $operation, array( 'pcov_preferences_read', 'pcov_preferences_save' ), true ) && isset( $context['dashboard_id'] ) ) {
			$dashboard_check = $this->pcov_dashboard(
				$actor,
				array(
					'kind'     => 'definition',
					'type'     => 'dashboard',
					'id'       => $context['dashboard_id'],
					'revision' => null,
				),
				array(),
				$settings
			);
			if ( is_wp_error( $dashboard_check ) ) {
				return $dashboard_check; }
		}
		if ( 'pcov_settings_save' === $operation && 'appearance' === ( $target['type'] ?? null ) && true === ( $context['master'] ?? false ) && ! $this->pcov_owner( $actor, $settings ) ) {
			return $this->pcov_deny(); }
		$public_fields = null;
		if ( 'pcov_content_read' === $operation && 'content_display' === ( $context['field_context'] ?? null ) && true === ( $context['public_output'] ?? false ) ) {
			$display = null === $this->pcov_resources || null === $form ? null : call_user_func(
				$this->pcov_resources,
				$operation,
				$target,
				$actor,
				array(
					'public_output' => true,
					'form'          => $form,
					'rule'          => $rule,
				)
			);
			if ( is_wp_error( $display ) ) {
				return $display;
			}
			if ( ! is_array( $display ) || ! is_array( $display['field_ids'] ?? null ) || ! array_is_list( $display['field_ids'] ) ) {
				return $this->pcov_deny();
			}
			$public_fields = $display['field_ids'];
		} elseif ( 'provider' === $actor['kind'] ) {
			if ( 'pcov_billing_apply_event' !== $operation || 'order' !== $target['kind'] || ( $target['id'] ?? null ) !== ( $facts['event']['order_id'] ?? null ) ) {
				return $this->pcov_deny();
			}
		} elseif ( 'scheduled' === $actor['kind'] ) {
			if ( ( $facts['job']['operation'] ?? null ) !== $operation || ( $facts['job']['target'] ?? null ) !== $target || ! is_int( $actor['user_id'] ) ) {
				return $this->pcov_deny();
			}
			$check = $this->pcov_native_object( $actor, $operation, $target, $rule );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		} elseif ( 'guest' === $actor['kind'] || 'public' === $actor['kind'] ) {
			$check = $this->pcov_nonuser( $actor, $operation, $target, $form, $facts );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		} elseif ( null === $dashboard ) {
			$check = $this->pcov_native_object( $actor, $operation, $target, $rule );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		}
		$native_rule = array();
		if ( in_array( $operation, array( 'pcov_native_resolve', 'pcov_native_authorize' ), true ) ) {
			$native = $context['native'] ?? null;
			if ( ! is_array( $native ) || ! in_array( $native['family'] ?? null, array( 'N01', 'N02', 'N03', 'N04', 'N05', 'N06', 'N07', 'N08', 'N09', 'N10' ), true ) ) {
				return $this->pcov_deny();
			}
			$native_rule = $settings['native_families'][ $native['family'] ] ?? array();
			if ( true !== ( $native_rule['enabled'] ?? false ) ) {
				return $this->pcov_deny();
			}
			$check = $this->pcov_rule( $actor, $native_rule );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
			if ( empty( $native['capabilities'] ) || ! is_array( $native['capabilities'] ) ) {
				return $this->pcov_deny();
			}
			foreach ( $native['capabilities'] as $capability ) {
				if ( ! is_string( $capability ) || ! user_can( $actor['user_id'], $capability ) ) {
					return $this->pcov_deny();
				}
			}
			if ( ( in_array( $native['family'], array( 'N09', 'N10' ), true ) && ! $this->pcov_owner( $actor, $settings ) ) || ( 'N09' === $native['family'] && ( true !== ( $native_rule['trusted_code'] ?? false ) || true !== ( $native['trusted_code'] ?? false ) ) ) ) {
				return $this->pcov_deny();
			}
			if ( in_array( $native['family'], array( 'N01', 'N02' ), true ) ) {
				foreach ( $native['object_ids'] ?? array() as $object_id ) {
					$action           = $native['action'] ?? '';
					$object_operation = in_array( $action, array( 'delete', 'trash', 'untrash' ), true ) ? 'pcov_content_' . $action : ( in_array( $action, array( 'read', 'view', 'list' ), true ) ? 'pcov_content_read' : 'pcov_content_edit' );
					$check            = $this->pcov_native_object(
						$actor,
						$object_operation,
						array(
							'kind' => 'post',
							'id'   => $object_id,
							'type' => null,
						),
						$this->pcov_intersect_rules( $rule, $native_rule )
					);
					if ( is_wp_error( $check ) ) {
						return $check;
					}
				}
			}
		}
		$field_contexts = array(
			'pcov_guest_save_draft' => null === ( $target['id'] ?? null ) ? 'post_create' : 'post_edit',
			'pcov_guest_submit'     => null === ( $target['id'] ?? null ) ? 'post_create' : 'post_edit',
			'pcov_content_create'   => 'post_create',
			'pcov_content_edit'     => 'post_edit',
			'pcov_profile_read'     => 'profile_edit',
			'pcov_profile_edit'     => 'profile_edit',
			'pcov_user_create'      => 'registration',
			'pcov_user_export'      => 'delegated_user_edit',
			'pcov_user_edit'        => 'delegated_user_edit',
			'pcov_account_register' => 'registration',
			'pcov_term_create'      => 'term_create',
			'pcov_term_edit'        => 'term_edit',
		);
		$field_context  = $field_contexts[ $operation ] ?? ( $context['field_context'] ?? ( $form['workflow']['field_context'] ?? null ) );
		$native_profile = $context['native_profile'] ?? null;
		if ( is_int( $native_profile ) && $native_profile > 0 && is_string( $context['native_profile_nonce'] ?? null ) && 'user' === $actor['kind'] && user_can( $actor['user_id'], 'edit_user', $native_profile ) && wp_verify_nonce( $context['native_profile_nonce'], 'update-user_' . $native_profile ) && ( 'asset' === $target['kind'] || ( 'user' === $target['kind'] && ( $target['id'] ?? null ) === $native_profile ) || ( 'post' === $target['kind'] && 'attachment' === ( $target['type'] ?? null ) && 'user' === ( $form['target']['kind'] ?? null ) ) ) ) {
			$field_context = 'backend_profile';
		}
		$fields = null === $form ? array() : ( is_string( $field_context ) ? $this->pcov_fields( $actor, $form['schema']['fields'] ?? array(), $field_context ) : array() );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		if ( null !== $public_fields ) {
			$fields = array_values( array_intersect( $fields, $public_fields ) );
		}
		if ( isset( $context['field_ids'] ) ) {
			$fields = array_values( array_intersect( $fields, $context['field_ids'] ) );
		}
		foreach ( array( $rule, $native_rule, null === $form ? array() : ( $form['workflow']['access'] ?? array() ) ) as $field_rule ) {
			if ( isset( $field_rule['allowed_fields'] ) ) {
				$fields = array_values( array_intersect( $fields, $field_rule['allowed_fields'] ) );
			}
		}
		$scope_target = $target;
		if ( isset( $native ) && in_array( $native['family'], array( 'N01', 'N02' ), true ) ) {
			$scope_target['kind'] = 'post';
			$scope_target['type'] = 'N02' === $native['family'] ? 'attachment' : ( $native['post_type'] ?? null );
		}
		$scope = $this->pcov_build_scope( $actor, $operation, $scope_target, $this->pcov_intersect_rules( $rule, $native_rule ), $fields );
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		if ( null !== $public_fields ) {
			$scope['mode']          = 'ids';
			$scope['subject_ids']   = array( $target['id'] );
			$scope['predicate_key'] = 'pcov_content_read';
		}
		if ( null !== $dashboard && ! $is_manager ) {
			$scope['mode']          = 'ids';
			$scope['subject_ids']   = array( $dashboard['id'] );
			$scope['predicate_key'] = 'pcov_definition_read'; }
		if ( is_int( $target['id'] ?? null ) && $target['id'] > 0 && null !== ( $target['revision'] ?? null ) && in_array( $target['kind'], array( 'post', 'term', 'user', 'comment' ), true ) ) {
			$revision = $this->pcov_definitions->pcov_object_revision( $target['kind'], $target['id'] );
			if ( is_wp_error( $revision ) ) {
				return $revision; }
			if ( $revision !== $target['revision'] ) {
				return $this->pcov_deny( 'pcov_revision_conflict', 409 ); }
		}
		return array(
			'operation'           => $operation,
			'actor_key'           => $actor['key'],
			'target'              => $target,
			'form_revision'       => $form['revision'] ?? null,
			'allowed_fields'      => $fields,
			'allowed_transitions' => $rule['transitions'] ?? array(),
			'scope'               => $scope,
		);
	}
	/**
	 * Return server scope for rows and counts before any domain query executes.
	 *
	 * @since 0.1.0
	 * @param array  $actor Resolver-issued actor.
	 * @param string $operation Fixed registered read operation.
	 * @param array  $query Validated bounded query.
	 * @param array  $context Trusted context containing target kind/type.
	 * @return array|\WP_Error Scope or denial.
	 */
	public function pcov_scope( array $actor, string $operation, array $query, array $context ): array|\WP_Error {
		$target   = $context['target'] ?? array(
			'kind'     => $query['kind'] ?? 'post',
			'type'     => $query['type'] ?? null,
			'id'       => null,
			'revision' => null,
		);
		$decision = $this->pcov_decide( $actor, $operation, $target, $context );
		return is_wp_error( $decision ) ? $decision : $decision['scope'];
	}
	/**
	 * Check configured recovery ownership against current native capability.
	 *
	 * @since 0.1.0
	 * @param array $actor Resolver-issued actor.
	 * @return bool Whether this actor is a protected configuration owner.
	 */
	public function pcov_is_owner( array $actor ): bool {
		if ( is_wp_error( $this->pcov_actors->pcov_revalidate( $actor ) ) ) {
			return false;
		}
		$record = $this->pcov_settings->pcov_read();
		return ! is_wp_error( $record ) && $this->pcov_owner( $actor, $record['values'] );
	}
	/**
	 * Intersect current native rights and object-specific restrictions.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param string $operation Fixed action.
	 * @param array  $target Current target identity.
	 * @param array  $rule Saved restrictions.
	 * @return bool|\WP_Error True or denial.
	 */
	private function pcov_native_object( array $actor, string $operation, array $target, array $rule ): bool|\WP_Error {
		$user_id = $actor['user_id'] ?? null;
		if ( ! is_int( $user_id ) || ! get_userdata( $user_id ) ) {
			return $this->pcov_deny( 'pcov_auth_required', 401 );
		}
		$id   = $target['id'] ?? null;
		$kind = $target['kind'];

		if ( in_array( $operation, array( 'pcov_preferences_read', 'pcov_preferences_save' ), true ) ) {
			return 'definition' === $kind && 'user_preferences' === ( $target['type'] ?? null ) && $id === $user_id && user_can( $user_id, 'read' ) ? true : $this->pcov_deny();
		}
		if ( 'post' === $kind ) {
			if ( null === $this->pcov_protected ) {
				return $this->pcov_deny( 'pcov_dependency_unavailable', 503 );
			}
			$protected = call_user_func( $this->pcov_protected );
			if ( is_wp_error( $protected ) ) {
				return $protected;
			}
			if ( ! is_array( $protected ) ) {
				return $this->pcov_deny( 'pcov_dependency_unavailable', 503 );
			}
			$post = null === $id ? null : ( is_int( $id ) && $id > 0 ? get_post( $id ) : null );
			if ( null !== $id && ! $post ) {
				return $this->pcov_deny( 'pcov_not_found', 404 );
			}
			$type        = $post ? $post->post_type : ( $target['type'] ?? null );
			$type_object = is_string( $type ) ? get_post_type_object( $type ) : null;
			if ( ! $type_object || str_starts_with( $type, 'pcov_' ) || ( null !== $id && in_array( $id, $protected, true ) ) ) {
				return $this->pcov_deny();
			}
			if ( isset( $rule['post_types'] ) && ! in_array( $type, $rule['post_types'], true ) ) {
				return $this->pcov_deny();
			}
			$is_read    = in_array( $operation, array( 'pcov_content_list', 'pcov_content_read', 'pcov_content_preview' ), true );
			$is_delete  = in_array( $operation, array( 'pcov_content_trash', 'pcov_content_delete', 'pcov_content_untrash' ), true );
			$capability = $is_read ? ( $post ? 'read_post' : $type_object->cap->edit_posts ) : ( $is_delete ? 'delete_post' : ( $post ? 'edit_post' : $type_object->cap->create_posts ) );
			if ( ! user_can( $user_id, $capability, $id ) ) {
				return $this->pcov_deny();
			}
			if ( $post ) {
				if ( isset( $target['type'] ) && null !== $target['type'] && $target['type'] !== $type ) {
					return $this->pcov_deny();
				}
				if ( isset( $rule['states'] ) && ! in_array( $post->post_status, $rule['states'], true ) ) {
					return $this->pcov_deny();
				}
				$ownership = $rule['ownership'] ?? 'own';
				if ( ( 'own' === $ownership && (int) $post->post_author !== $user_id ) || ( isset( $rule['author_ids'] ) && ! in_array( (int) $post->post_author, $rule['author_ids'], true ) ) ) {
					return $this->pcov_deny();
				}
			}
			return true;
		}
		if ( 'term' === $kind ) {
			$taxonomy = $target['type'] ?? null;
			$term     = null !== $id && is_int( $id ) ? get_term( $id, is_string( $taxonomy ) ? $taxonomy : '' ) : null;
			if ( is_wp_error( $term ) || ( null !== $id && ! $term ) ) {
				return $this->pcov_deny( 'pcov_not_found', 404 );
			}
			$taxonomy = $term ? $term->taxonomy : $taxonomy;
			$tax      = is_string( $taxonomy ) ? get_taxonomy( $taxonomy ) : null;
			if ( ! $tax || ( isset( $rule['taxonomies'] ) && ! in_array( $taxonomy, $rule['taxonomies'], true ) ) || ( null !== $id && isset( $rule['term_ids'] ) && ! in_array( $id, $rule['term_ids'], true ) ) ) {
				return $this->pcov_deny();
			}
			$map = array(
				'pcov_term_create' => 'manage_terms',
				'pcov_term_edit'   => 'edit_terms',
				'pcov_term_delete' => 'delete_terms',
				'pcov_term_assign' => 'assign_terms',
				'pcov_term_list'   => 'assign_terms',
				'pcov_term_read'   => 'assign_terms',
			);
			return isset( $map[ $operation ] ) && user_can( $user_id, $tax->cap->{$map[ $operation ]} ) ? true : $this->pcov_deny();
		}
		if ( 'user' === $kind ) {
			if ( null !== $id && ( ! is_int( $id ) || $id < 1 || ! get_userdata( $id ) ) ) {
				return $this->pcov_deny( 'pcov_not_found', 404 );
			}
			if ( isset( $rule['target_user_ids'] ) && null !== $id && ! in_array( $id, $rule['target_user_ids'], true ) ) {
				return $this->pcov_deny();
			}
			if ( in_array( $operation, array( 'pcov_profile_read', 'pcov_profile_edit', 'pcov_auth_logout', 'pcov_auth_change_password' ), true ) ) {
				return $id === $user_id && user_can( $user_id, 'read' ) ? true : $this->pcov_deny();
			}
			$map = array(
				'pcov_user_list'        => 'list_users',
				'pcov_user_export'      => 'list_users',
				'pcov_user_create'      => 'create_users',
				'pcov_user_edit'        => 'edit_user',
				'pcov_account_register' => 'create_users',
				'pcov_account_approve'  => 'promote_users',
				'pcov_account_deny'     => 'promote_users',
			);
			if ( isset( $map[ $operation ] ) ) {
				return user_can( $user_id, $map[ $operation ], $id ) ? true : $this->pcov_deny();
			}
		}
		if ( 'role' === $kind || str_starts_with( $operation, 'pcov_role_' ) ) {
			return user_can( $user_id, 'promote_users' ) && user_can( $user_id, 'pcov_manage' ) ? true : $this->pcov_deny();
		}
		if ( 'native_screen' === $kind ) {
			return user_can( $user_id, 'read' ) ? true : $this->pcov_deny();
		}
		if ( in_array( $operation, array( 'pcov_definition_read', 'pcov_definition_save', 'pcov_settings_read', 'pcov_settings_save', 'pcov_configuration_export', 'pcov_configuration_inspect', 'pcov_configuration_import', 'pcov_tool_run', 'pcov_report_read' ), true ) ) {
			return user_can( $user_id, 'pcov_manage' ) && user_can( $user_id, 'manage_options' ) ? true : $this->pcov_deny();
		}
		if ( null === $this->pcov_resources ) {
			return $this->pcov_deny( 'pcov_dependency_unavailable', 503 );
		}
		$resource = call_user_func( $this->pcov_resources, $operation, $target, $actor );
		if ( is_wp_error( $resource ) ) {
			return $resource;
		}
		if ( ! is_array( $resource ) || ! isset( $resource['allowed_operations'] ) || ! in_array( $operation, $resource['allowed_operations'], true ) ) {
			return $this->pcov_deny();
		}
		$is_asset_read = in_array( $operation, array( 'pcov_asset_read', 'pcov_asset_resolve' ), true );
		if ( $is_asset_read ) {
			$is_owner       = ( $resource['owner_user_id'] ?? null ) === $user_id;
			$is_participant = in_array( $user_id, $resource['participant_user_ids'] ?? array(), true );
			$is_authorized  = in_array( $user_id, $resource['authorized_user_ids'] ?? array(), true );
			if ( ! $is_owner && ! $is_participant && ! $is_authorized ) {
				return $this->pcov_deny(); }
		} else {
			if ( isset( $resource['owner_user_id'] ) && $resource['owner_user_id'] !== $user_id ) {
				return $this->pcov_deny(); }
			if ( isset( $resource['participant_user_ids'] ) && ! in_array( $user_id, $resource['participant_user_ids'], true ) ) {
				return $this->pcov_deny(); }
		}
		$access = $this->pcov_rule( $actor, $resource['access'] ?? array() );
		if ( is_wp_error( $access ) ) {
			return $access; }
		return 'asset' === $target['kind'] && null !== ( $target['id'] ?? null ) ? $this->pcov_resource_binding( $resource, $target ) : true;
	}
	/**
	 * Authorize public and guest paths only through their saved form contract.
	 *
	 * @since 0.1.0
	 * @param array      $actor Current actor.
	 * @param string     $operation Fixed action.
	 * @param array      $target Bound target.
	 * @param array|null $form Reloaded form.
	 * @param array      $facts Request-private authority facts.
	 * @return bool|\WP_Error True or denial.
	 */
	private function pcov_nonuser( array $actor, string $operation, array $target, ?array $form, array $facts ): bool|\WP_Error {
		$authentication = array( 'pcov_auth_login', 'pcov_auth_request_reset', 'pcov_auth_reset_password', 'pcov_auth_social_sign_in' );
		if ( 'public' === $actor['kind'] && 'authentication' === $actor['purpose'] && in_array( $operation, $authentication, true ) ) {
			return true;
		}
		if ( 'public' === $actor['kind'] && in_array( $actor['purpose'], array( 'directory', 'content_view' ), true ) && in_array( $operation, array( 'pcov_asset_read', 'pcov_asset_resolve' ), true ) && 'asset' === $target['kind'] && is_int( $target['id'] ?? null ) && $target['id'] > 0 ) {
			$asset = null === $this->pcov_resources ? null : call_user_func( $this->pcov_resources, $operation, $target, $actor );
			if ( is_wp_error( $asset ) ) {
				return $asset; }
			if ( ! is_array( $asset ) || true !== ( $asset['public_read'] ?? false ) || ! in_array( $operation, $asset['allowed_operations'] ?? array(), true ) ) {
				return $this->pcov_deny(); }
			return $this->pcov_resource_binding( $asset, $target );
		}
		if ( null === $form ) {
			return $this->pcov_deny( 'pcov_auth_required', 401 );
		}
		$workflow = $form['workflow'];
		if ( 'guest' === $actor['kind'] ) {
			$scope = $facts['scope'];
			if ( $scope['form_id'] !== $form['form_id'] || $scope['form_revision'] !== $form['revision'] || true !== ( $workflow['guest_enabled'] ?? false ) || 'post' !== ( $form['target']['kind'] ?? null ) || ( $workflow['owner_user_id'] ?? null ) !== $scope['owner_user_id'] ) {
				return $this->pcov_deny();
			}
			$allowed = array( 'pcov_guest_save_draft', 'pcov_guest_submit', 'pcov_submission_save_draft', 'pcov_submission_submit', 'pcov_content_create', 'pcov_content_edit', 'pcov_content_read', 'pcov_asset_begin', 'pcov_asset_write_chunk', 'pcov_asset_complete', 'pcov_asset_read', 'pcov_asset_resolve', 'pcov_asset_bind', 'pcov_asset_remove', 'pcov_asset_promote' );
			if ( ! in_array( $operation, $allowed, true ) ) {
				return $this->pcov_deny();
			}
			if ( in_array( $operation, array( 'pcov_guest_submit', 'pcov_submission_submit', 'pcov_content_create', 'pcov_content_edit', 'pcov_asset_promote' ), true ) && ! in_array( $scope['verification_state'] ?? null, array( 'verified', 'not_required' ), true ) ) {
				return $this->pcov_deny();
			}
			$owner = $scope['owner_user_id'];
			$type  = get_post_type_object( $form['target']['type'] ?? '' );
			if ( ! is_int( $owner ) || ! get_userdata( $owner ) || ! $type || str_starts_with( $type->name, 'pcov_' ) || ! user_can( $owner, $type->cap->create_posts ) ) {
				return $this->pcov_deny();
			}
			if ( 'post' === $target['kind'] ) {
				if ( ( $target['type'] ?? null ) !== $type->name || ( $scope['draft_id'] ?? null ) !== ( $target['id'] ?? null ) ) {
					return $this->pcov_deny();
				}
				if ( null !== ( $target['id'] ?? null ) ) {
					$post      = get_post( $target['id'] );
					$protected = null === $this->pcov_protected ? null : call_user_func( $this->pcov_protected );
					if ( is_wp_error( $protected ) ) {
						return $protected;
					}
					if ( ! is_array( $protected ) ) {
						return $this->pcov_deny( 'pcov_dependency_unavailable', 503 );
					}
					if ( ! $post instanceof \WP_Post || $post->post_type !== $type->name || (int) $post->post_author !== $owner || ! in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) || in_array( $post->ID, $protected, true ) || (int) get_post_meta( $post->ID, '_pcov_guest_scope_id', true ) !== $scope['id'] || (int) get_post_meta( $post->ID, '_pcov_form_id', true ) !== $form['form_id'] || (int) get_post_meta( $post->ID, '_pcov_guest_form_revision', true ) !== $form['revision'] || ! user_can( $owner, 'edit_post', $post->ID ) ) {
						return $this->pcov_deny();
					}
					$revision = $this->pcov_definitions->pcov_object_revision( 'post', $post->ID );
					if ( is_wp_error( $revision ) ) {
						return $revision;
					}
					if ( ( $target['revision'] ?? null ) !== $revision ) {
						return $this->pcov_deny( 'pcov_revision_conflict', 409 );
					}
				} elseif ( null !== ( $target['revision'] ?? null ) || in_array( $operation, array( 'pcov_content_edit', 'pcov_content_read' ), true ) ) {
					return $this->pcov_deny();
				}
			} elseif ( 'asset' === $target['kind'] && ( ( is_int( $target['id'] ?? null ) && $target['id'] > 0 ) || ( null === ( $target['id'] ?? null ) && null === ( $target['revision'] ?? null ) && in_array( $operation, array( 'pcov_asset_begin', 'pcov_asset_resolve' ), true ) ) ) ) {
				$asset = null === $this->pcov_resources ? null : call_user_func( $this->pcov_resources, $operation, $target, $actor );
				if ( is_wp_error( $asset ) ) {
					return $asset;
				}
				if ( ! is_array( $asset ) || ( $asset['guest_scope_id'] ?? null ) !== $scope['id'] || ( $asset['form_id'] ?? null ) !== $form['form_id'] || ( $asset['form_revision'] ?? null ) !== $form['revision'] || ! in_array( $operation, $asset['allowed_operations'] ?? array(), true ) ) {
					return $this->pcov_deny();
				}
				$binding = $this->pcov_resource_binding( $asset, $target );
				if ( is_wp_error( $binding ) ) {
					return $binding;
				}
			} else {
				return $this->pcov_deny();
			}
			if ( 'pcov_asset_promote' === $operation && ! user_can( $owner, 'upload_files' ) ) {
				return $this->pcov_deny();
			}
			return true;
		}
		if ( 'pcov_account_register' === $operation && true === ( $workflow['registration_enabled'] ?? false ) && 'user' === $target['kind'] && null === ( $target['id'] ?? null ) ) {
			return true;
		}
		if ( 'pcov_guest_open' === $operation && true === ( $workflow['guest_enabled'] ?? false ) ) {
			return true;
		}
		return $this->pcov_deny();
	}
	/**
	 * Reload and compare the exact saved form revision.
	 *
	 * @since 0.1.0
	 * @param array $context Trusted invocation context.
	 * @return array|null|\WP_Error Reloaded TrustedForm or no form.
	 */
	private function pcov_form( array $context ): array|null|\WP_Error {
		if ( ! isset( $context['form'] ) ) {
			return null;
		}
		$claimed = $context['form'];
		if ( ! is_array( $claimed ) || ! is_int( $claimed['form_id'] ?? null ) || ! is_int( $claimed['revision'] ?? null ) ) {
			return $this->pcov_deny( 'pcov_invalid_request', 400 );
		}
		$stored = $this->pcov_definitions->pcov_get_definition( 'form', $claimed['form_id'] );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		if ( ! is_array( $stored ) ) {
			return $this->pcov_deny( 'pcov_not_found', 404 );
		}
		if ( ( $stored['revision'] ?? null ) !== $claimed['revision'] ) {
			return $this->pcov_deny( 'pcov_revision_conflict', 409 );
		}
		$payload = $stored['payload'] ?? null;
		if ( ! is_array( $payload ) || 'enabled' !== ( $stored['state'] ?? null ) || ! is_array( $payload['schema'] ?? null ) || ! is_array( $payload['workflow'] ?? null ) ) {
			return $this->pcov_deny();
		}
		return array(
			'form_id'        => $stored['id'],
			'revision'       => $stored['revision'],
			'schema_version' => $stored['schema_version'],
			'status'         => $stored['state'],
			'target'         => $payload['target'] ?? array(),
			'schema'         => $payload['schema'],
			'workflow'       => $payload['workflow'],
		);
	}
	/**
	 * Select eligible fields without evaluating client-controlled value conditions.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $fields Saved ordered field objects.
	 * @param string $mode Draft or final collection context.
	 * @return array|\WP_Error Stable eligible IDs.
	 */
	private function pcov_fields( array $actor, array $fields, string $mode ): array|\WP_Error {
		$result = array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || ! is_string( $field['id'] ?? null ) ) {
				return $this->pcov_deny( 'pcov_invalid_request', 400 );
			}
			$visibility                   = $field['visibility'] ?? array();
			$visibility['authentication'] = array(
				'authenticated' => 'logged_in',
				'guest'         => 'logged_out',
				'any'           => 'any',
			)[ $visibility['authentication'] ?? 'any' ] ?? 'invalid';
			unset( $visibility['contexts'], $visibility['plan_ids'] );
			$check = $this->pcov_rule(
				$actor,
				array(
					'audience' => $visibility,
					'plan_ids' => $field['visibility']['plan_ids'] ?? array(),
				)
			);
			if ( is_wp_error( $check ) ) {
				if ( 'pcov_forbidden' === $check->get_error_code() ) {
					continue;
				}
				return $check;
			}
			if ( ! empty( $field['visibility']['contexts'] ) && ! in_array( $mode, $field['visibility']['contexts'], true ) ) {
				continue;
			}
			$result[] = $field['id'];
			$children = $field['options']['repeat']['children'] ?? $field['options']['table']['columns'] ?? array();
			$nested   = $this->pcov_fields( $actor, $children, $mode );
			if ( is_wp_error( $nested ) ) {
				return $nested;
			}
			$result = array_merge( $result, $nested );
		}
		return array_values( array_unique( $result ) );
	}
	/**
	 * Apply saved audience and current plan eligibility.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $rule Saved restrictions.
	 * @return bool|\WP_Error True or denial.
	 */
	private function pcov_rule( array $actor, array $rule ): bool|\WP_Error {
		if ( false === ( $rule['enabled'] ?? true ) || ! Pcov_AccessSettings::pcov_audience( $rule['audience'] ?? array(), $actor ) ) {
			return $this->pcov_deny();
		}
		if ( ! empty( $rule['plan_ids'] ) ) {
			if ( ! is_array( $rule['plan_ids'] ) || null === $this->pcov_plans ) {
				return $this->pcov_deny( 'pcov_dependency_unavailable', 503 );
			}
			$eligible = call_user_func( $this->pcov_plans, $actor, $rule['plan_ids'] );
			if ( is_wp_error( $eligible ) ) {
				return $eligible;
			}
			if ( true !== $eligible ) {
				return $this->pcov_deny();
			}
		}
		return true;
	}
	/**
	 * Build a bounded domain query scope.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param string $operation Fixed action.
	 * @param array  $target Target identity.
	 * @param array  $rule Saved restrictions.
	 * @param array  $fields Eligible field IDs.
	 * @return array|\WP_Error Scope or unavailable protection facts.
	 */
	private function pcov_build_scope( array $actor, string $operation, array $target, array $rule, array $fields ): array|\WP_Error {
		$kind     = $target['kind'];
		$mode     = 'policy';
		$subjects = array();
		$excluded = array();
		if ( 'post' === $kind || ( 'native_screen' === $kind && in_array( $rule['resource_kind'] ?? null, array( 'post', 'attachment' ), true ) ) ) {
			$mode     = 'all' === ( $rule['ownership'] ?? 'own' ) ? 'policy' : 'own';
			$subjects = 'own' === $mode ? array( $actor['user_id'] ) : ( $rule['author_ids'] ?? array() );
			if ( null === $this->pcov_protected ) {
				return $this->pcov_deny( 'pcov_dependency_unavailable', 503 );
			}
			$excluded = call_user_func( $this->pcov_protected );
			if ( is_wp_error( $excluded ) ) {
				return $excluded;
			}
			if ( ! is_array( $excluded ) ) {
				return $this->pcov_deny( 'pcov_dependency_unavailable', 503 );
			}
		}
		if ( 'post' === $kind && isset( $rule['author_ids'] ) ) {
			if ( 'own' === $mode ) {
				$subjects = array_values( array_intersect( $subjects, $rule['author_ids'] ) ); }
			if ( array() === $subjects ) {
				$mode = 'none'; }
		}
		if ( 'definition' === $kind && in_array( $operation, array( 'pcov_preferences_read', 'pcov_preferences_save' ), true ) ) {
			$mode     = 'ids';
			$subjects = array( $actor['user_id'] ); }
		if ( 'user' === $kind && isset( $rule['target_user_ids'] ) ) {
			$mode     = 'ids';
			$subjects = $rule['target_user_ids']; }
		if ( 'term' === $kind && isset( $rule['term_ids'] ) ) {
			$mode     = 'ids';
			$subjects = $rule['term_ids']; }
		if ( 'definition' === $kind && isset( $rule['definition_ids'] ) ) {
			$mode     = 'ids';
			$subjects = $rule['definition_ids'];
		}
		if ( 'thread' === $kind ) {
			$mode     = 'participant';
			$subjects = array( $actor['user_id'] );
		}
		if ( 'notification' === $kind ) {
			$mode     = 'ids';
			$subjects = is_int( $target['id'] ?? null ) ? array( $target['id'] ) : array();
			if ( in_array( $operation, array( 'pcov_notification_list', 'pcov_notification_retry', 'pcov_notification_cancel', 'pcov_notification_work' ), true ) ) {
				$owners = $this->pcov_settings->pcov_read();
				if ( is_wp_error( $owners ) ) {
					return $owners;
				}
				$user_id = $actor['user_id'] ?? null;
				if ( ! in_array( $actor['kind'], array( 'user', 'scheduled' ), true ) || ! is_int( $user_id ) || ! in_array( $user_id, $owners['values']['owner_user_ids'] ?? array(), true ) || ! user_can( $user_id, 'manage_options' ) || ! user_can( $user_id, 'pcov_manage' ) ) {
					return $this->pcov_deny();
				}
				$mode     = 'policy';
				$subjects = array();
			}
		}
		if ( 'guest' === $actor['kind'] ) {
			$mode     = 'ids';
			$subjects = is_int( $target['id'] ?? null ) ? array( $target['id'] ) : array();
		}
		if ( 'asset' === $kind && is_int( $target['id'] ?? null ) ) {
			$mode     = 'ids';
			$subjects = array( $target['id'] ); }
		if ( isset( $rule['states'] ) && array() === $rule['states'] ) {
			$mode = 'none'; }
		return array(
			'resource_kind' => $kind,
			'resource_type' => $target['type'] ?? null,
			'mode'          => $mode,
			'subject_ids'   => $subjects,
			'excluded_ids'  => $excluded,
			'field_ids'     => $fields,
			'states'        => $rule['states'] ?? array(),
			'predicate_key' => 'definition' === $kind && 'policy' === $mode ? 'pcov_all_definitions' : ( 'post' === $kind && 'policy' === $mode ? 'pcov_all_posts' : ( 'notification' === $kind && 'policy' === $mode ? 'pcov_all_notifications' : $operation ) ),
		);
	}
	/**
	 * Resolve a protected owner without using role names as capabilities.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $settings Current settings values.
	 * @return bool Whether this is a configured owner.
	 */
	private function pcov_owner( array $actor, array $settings ): bool {
		return 'user' === $actor['kind'] && in_array( $actor['user_id'], $settings['owner_user_ids'] ?? array(), true ) && user_can( $actor['user_id'], 'manage_options' ) && user_can( $actor['user_id'], 'pcov_manage' );
	}
	/**
	 * Authorizes only the owning directory service current saved public resource facts.
	 *
	 * @since 0.1.0
	 * @param array  $actor Actual resolver-issued viewer.
	 * @param string $operation Exact registered directory read operation.
	 * @param array  $target Exact native user target or collection.
	 * @param array  $context Trusted coordinator directory identity only.
	 * @param array  $rule Current operation restrictions.
	 * @return array|\WP_Error Finite current directory decision.
	 */
	private function pcov_directory( array $actor, string $operation, array $target, array $context, array $rule ): array|\WP_Error {
		$id = $context['directory_id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || ! in_array( $actor['kind'], array( 'user', 'public' ), true ) || ( 'public' === $actor['kind'] && 'directory' !== $actor['purpose'] ) || 'user' !== $target['kind'] || 'user' !== ( $target['type'] ?? null ) || null === $this->pcov_resources || ( 'pcov_directory_list' === $operation && null !== ( $target['id'] ?? null ) ) || ( 'pcov_directory_read' === $operation && ( ! is_int( $target['id'] ?? null ) || $target['id'] < 1 ) ) ) {
			return $this->pcov_deny( 'pcov_not_found', 404 );
		}
		$resource = call_user_func( $this->pcov_resources, $operation, $target, $actor, array( 'directory_id' => $id ) );
		if ( is_wp_error( $resource ) ) {
			return $resource;
		}
		if ( ! is_array( $resource ) || ( $resource['directory_id'] ?? null ) !== $id || ! is_int( $resource['revision'] ?? null ) || $resource['revision'] < 1 || ( $resource['user_id'] ?? null ) !== ( $target['id'] ?? null ) || ! is_int( $resource['form_revision'] ?? null ) || $resource['form_revision'] < 1 || ! is_array( $resource['allowed_fields'] ?? null ) || ! is_array( $resource['access'] ?? null ) || ( 'public' === $actor['kind'] && true !== ( $resource['public_read'] ?? false ) ) || ( 'pcov_directory_read' === $operation && true !== ( $resource['listed'] ?? false ) ) ) {
			return $this->pcov_deny( 'pcov_not_found', 404 );
		}
		$check = $this->pcov_rule( $actor, $resource['access'] );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$fields = $resource['allowed_fields'];
		if ( isset( $rule['allowed_fields'] ) ) {
			$fields = array_values( array_intersect( $fields, $rule['allowed_fields'] ) );
		}
		if ( isset( $rule['target_user_ids'] ) && null !== $target['id'] && ! in_array( $target['id'], $rule['target_user_ids'], true ) ) {
			return $this->pcov_deny( 'pcov_not_found', 404 );
		}
		if ( null !== $target['id'] && null !== ( $target['revision'] ?? null ) ) {
			$revision = $this->pcov_definitions->pcov_object_revision( 'user', $target['id'] );
			if ( is_wp_error( $revision ) || $revision !== $target['revision'] ) {
				return is_wp_error( $revision ) ? $revision : $this->pcov_deny( 'pcov_revision_conflict', 409 );
			}
		}
		return array(
			'operation'           => $operation,
			'actor_key'           => $actor['key'],
			'target'              => $target,
			'form_revision'       => $resource['form_revision'],
			'allowed_fields'      => $fields,
			'allowed_transitions' => array(),
			'scope'               => array(
				'resource_kind' => 'user',
				'resource_type' => 'user',
				'mode'          => null === $target['id'] && ! isset( $rule['target_user_ids'] ) ? 'policy' : 'ids',
				'subject_ids'   => null === $target['id'] ? ( $rule['target_user_ids'] ?? array() ) : array( $target['id'] ),
				'excluded_ids'  => array(),
				'field_ids'     => $fields,
				'states'        => array(),
				'predicate_key' => 'pcov_directory_selected',
			),
		);
	}

	/**
	 * Return a safe error without object or entitlement disclosure.
	 *
	 * @since 0.1.0
	 * @param string $code Stable error code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Denial.
	 */
	private function pcov_deny( string $code = 'pcov_forbidden', int $status = 403 ): \WP_Error {
		return Pcov_AccessSettings::pcov_error( $code, __( 'You cannot access this item or action.', 'portalcove' ), $status );
	}
	/**
	 * Intersect populated restrictions; a later family or form cannot widen them.
	 *
	 * @since 0.1.0
	 * @param array $base Saved operation restrictions.
	 * @param array $extra Saved form or family restrictions.
	 * @return array Combined restrictions.
	 */
	private function pcov_intersect_rules( array $base, array $extra ): array {
		$result = array_replace( $base, $extra );
		if ( 'own' === ( $base['ownership'] ?? null ) || 'own' === ( $extra['ownership'] ?? null ) ) {
			$result['ownership'] = 'own';
		}
		foreach ( array( 'author_ids', 'states', 'post_types', 'taxonomies', 'term_ids', 'definition_ids', 'target_user_ids', 'allowed_fields', 'transitions' ) as $key ) {
			if ( isset( $base[ $key ], $extra[ $key ] ) ) {
				$result[ $key ] = array_values( array_intersect( $base[ $key ], $extra[ $key ] ) );
			}
		}
		return $result;
	}
	/**
	 * Reload an enabled dashboard and its selected panel before member disclosure.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued actor.
	 * @param array $target Exact dashboard definition target.
	 * @param array $context Server-selected panel identifier when applicable.
	 * @param array $settings Current access configuration.
	 * @return array|\WP_Error Saved dashboard or a concealed access error.
	 */
	private function pcov_dashboard( array $actor, array $target, array $context, array $settings ): array|\WP_Error {
		if ( 'user' !== $actor['kind'] || ! is_int( $target['id'] ?? null ) || $target['id'] < 1 ) {
			return $this->pcov_deny( 'pcov_auth_required', 401 ); }
		$dashboard = $this->pcov_definitions->pcov_get_definition( 'dashboard', $target['id'] );
		if ( is_wp_error( $dashboard ) ) {
			return $dashboard; }
		if ( ! is_array( $dashboard ) || 'enabled' !== ( $dashboard['state'] ?? null ) || ! is_array( $dashboard['payload'] ?? null ) ) {
			return $this->pcov_deny( 'pcov_not_found', 404 ); }
		if ( null !== ( $target['revision'] ?? null ) && $target['revision'] !== $dashboard['revision'] ) {
			return $this->pcov_deny( 'pcov_revision_conflict', 409 ); }
		$rules = array( $dashboard['payload']['access'] ?? array() );
		if ( isset( $context['panel_id'] ) ) {
			$panel = null;
			foreach ( $dashboard['payload']['panels'] ?? array() as $candidate ) {
				if ( is_array( $candidate ) && ( $candidate['id'] ?? null ) === $context['panel_id'] ) {
					$panel = $candidate;
					break; }
			}
			if ( null === $panel ) {
				return $this->pcov_deny( 'pcov_not_found', 404 ); }
			$rules[] = $panel['access'] ?? array();
		}
		if ( ! $this->pcov_owner( $actor, $settings ) ) {
			foreach ( $rules as $rule ) {
				if ( ! is_array( $rule ) || ( empty( $rule['audience']['roles'] ) && empty( $rule['audience']['user_ids'] ) && empty( $rule['plan_ids'] ) ) ) {
					return $this->pcov_deny(); }
				$check = $this->pcov_rule( $actor, $rule );
				if ( is_wp_error( $check ) ) {
					return $check; }
			}
		}
		return $dashboard;
	}

	/**
	 * Bind persisted private-asset facts to the exact authorized object version.
	 *
	 * @since 0.1.0
	 * @param array $resource_ref Fresh persisted facts after access authorization.
	 * @param array $target Exact requested asset identity and optional version.
	 * @return bool|\WP_Error True or a safe binding/version error.
	 */
	private function pcov_resource_binding( array $resource_ref, array $target ): bool|\WP_Error {
		if ( ( $resource_ref['resource_id'] ?? null ) !== ( $target['id'] ?? null ) ) {
			return $this->pcov_deny(); }
		if ( null !== ( $target['revision'] ?? null ) ) {
			if ( ! is_int( $resource_ref['revision'] ?? null ) ) {
				return $this->pcov_deny( 'pcov_dependency_unavailable', 503 ); }
			if ( $target['revision'] !== $resource_ref['revision'] ) {
				return $this->pcov_deny( 'pcov_revision_conflict', 409 ); }
		}
		return true;
	}
}
