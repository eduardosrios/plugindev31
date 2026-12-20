<?php
/**
 * Current saved directories and consented public profile reads.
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
 * Restricts every collection, profile and preview to the same current saved directory.
 *
 * @since 0.1.0
 */
final class Pcov_Directory {
	/**
	 * Current General settings and native logical revisions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * The actual shared current actor issuer.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current enabled saved user form schemas.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Current operation and public field authority.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Actual read-only current account admission test.
	 *
	 * @var \Closure
	 */
	private \Closure $pcov_admission;
	/**
	 * Actual public user-bound asset descriptor reader.
	 *
	 * @var ?\Closure
	 */
	private ?\Closure $pcov_media;
	/**
	 * Current selected field and directory plan eligibility.
	 *
	 * @var ?\Closure
	 */
	private ?\Closure $pcov_plans;
	/**
	 * Fixed optional public reader for the selected native profile binding.
	 *
	 * @var ?\Closure
	 */
	private ?\Closure $pcov_public_binding;
	/**
	 * Exact request-private tuple active only during one synchronous native read.
	 *
	 * @var ?array
	 */
	private ?array $pcov_binding_read = null;
	/**
	 * Binds current services without registering hooks or accepting public authority.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository   $definitions Actual saved configuration.
	 * @param Pcov_WordPressActorResolver $actors Shared actor issuer.
	 * @param Pcov_FormService            $forms Current user form loader.
	 * @param Pcov_Policy                 $policy Current common policy.
	 * @param callable                    $admission Callable(WP_User):true|WP_Error; actual current read-only admission.
	 * @param callable|null               $media Callable(actor,form,target,field,typedValue):array|WP_Error; verified public asset descriptors.
	 * @param callable|null               $plans Callable(actor,planIDs):bool|WP_Error; actual current entitlement reader.
	 * @param callable|null               $public_binding Callable(actor,form,target,field,context):array|WP_Error; same native adapter public reader.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_WordPressActorResolver $actors, Pcov_FormService $forms, Pcov_Policy $policy, callable $admission, ?callable $media = null, ?callable $plans = null, ?callable $public_binding = null ) {
		$this->pcov_definitions    = $definitions;
		$this->pcov_actors         = $actors;
		$this->pcov_forms          = $forms;
		$this->pcov_policy         = $policy;
		$this->pcov_admission      = \Closure::fromCallable( $admission );
		$this->pcov_media          = null === $media ? null : \Closure::fromCallable( $media );
		$this->pcov_plans          = null === $plans ? null : \Closure::fromCallable( $plans );
		$this->pcov_public_binding = null === $public_binding ? null : \Closure::fromCallable( $public_binding );
	}
	/**
	 * Loads and validates one current saved directory without a new object store.
	 *
	 * @since 0.1.0
	 * @param int $id Exact saved positive directory identity.
	 * @return array|\WP_Error Current validated configuration.
	 */
	public function pcov_config( int $id ): array|\WP_Error {
		$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$config = $settings['values']['directories'][ $id ] ?? null;
		if ( $id < 1 || ! is_array( $config ) || ! is_int( $settings['revision'] ?? null ) || $settings['revision'] < 1 ) {
			return self::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		$valid = self::pcov_validate_config( $config );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$config['id']       = $id;
		$config['revision'] = $settings['revision'];
		return $config;
	}
	/**
	 * Validates the finite directory setting before configuration or runtime use.
	 *
	 * @since 0.1.0
	 * @param array $config Exact candidate setting without derived identity or revision.
	 * @return true|\WP_Error Valid configuration or explicit refusal.
	 */
	public static function pcov_validate_config( array $config ): true|\WP_Error {
		$keys = array( 'enabled', 'title', 'public', 'audience', 'plan_ids', 'roles', 'excluded_user_ids', 'listed_user_ids', 'form_id', 'field_ids', 'list_field_ids', 'email_link', 'layouts', 'default_layout', 'profile_layout', 'per_page', 'sorts', 'default_sort', 'filters', 'tabs', 'start_tab', 'post_types', 'seo', 'page_id', 'profile_base', 'profile_key', 'avatar_field_id', 'cover_field_id', 'avatar_size', 'avatar_shape', 'bio_length', 'allow_owner_images', 'actions' );
		if ( array_diff( $keys, array_keys( $config ) ) || array_diff( array_keys( $config ), $keys ) ) {
			return self::pcov_error( 'pcov_directory_configuration', 503 );
		}
		foreach ( array( 'enabled', 'public', 'email_link', 'seo', 'allow_owner_images' ) as $key ) {
			if ( ! is_bool( $config[ $key ] ) ) {
				return self::pcov_error( 'pcov_directory_configuration', 503 );
			}
		}
		if ( ! is_string( $config['title'] ) || '' === trim( $config['title'] ) || mb_strlen( $config['title'] ) > 150 || ! self::pcov_audience_valid( $config['audience'] ) || ! self::pcov_ids( $config['plan_ids'] ) || ! self::pcov_ids( $config['listed_user_ids'] ) || ! self::pcov_ids( $config['excluded_user_ids'] ) || ! is_int( $config['form_id'] ) || $config['form_id'] < 1 || ! is_int( $config['page_id'] ) || $config['page_id'] < 1 ) {
			return self::pcov_error( 'pcov_directory_configuration', 503 );
		}
		if ( ! is_array( $config['roles'] ) || ! array_is_list( $config['roles'] ) || array() === $config['roles'] ) {
			return self::pcov_error( 'pcov_directory_configuration', 503 );
		}
		foreach ( $config['roles'] as $role ) {
			if ( ! is_string( $role ) || ! get_role( $role ) ) {
				return self::pcov_error( 'pcov_directory_configuration', 503 );
			}
		}
		foreach ( array( 'field_ids', 'list_field_ids' ) as $key ) {
			if ( ! is_array( $config[ $key ] ) || ! array_is_list( $config[ $key ] ) || count( $config[ $key ] ) > 100 || count( $config[ $key ] ) !== count( array_unique( $config[ $key ], SORT_REGULAR ) ) ) {
				return self::pcov_error( 'pcov_directory_configuration', 503 );
			}
			foreach ( $config[ $key ] as $field_id ) {
				if ( ! is_string( $field_id ) || 1 !== preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $field_id ) ) {
					return self::pcov_error( 'pcov_directory_configuration', 503 );
				}
			}
		}
		if ( array_diff( $config['list_field_ids'], $config['field_ids'] ) || ! is_array( $config['layouts'] ) || array() === $config['layouts'] || array_diff( $config['layouts'], array( 'list', 'grid', 'table' ) ) || ! in_array( $config['default_layout'], $config['layouts'], true ) || ! in_array( $config['profile_layout'], array( 'stacked', 'columns' ), true ) || ! is_int( $config['per_page'] ) || $config['per_page'] < 1 || $config['per_page'] > 100 || ! is_array( $config['sorts'] ) || array() === $config['sorts'] || array_diff( $config['sorts'], array( 'name_asc', 'name_desc', 'newest', 'oldest' ) ) || ! in_array( $config['default_sort'], $config['sorts'], true ) ) {
			return self::pcov_error( 'pcov_directory_configuration', 503 );
		}
		if ( ! is_array( $config['filters'] ) || count( $config['filters'] ) > 20 || ! is_array( $config['tabs'] ) || ! array_is_list( $config['tabs'] ) || count( $config['tabs'] ) < 1 || count( $config['tabs'] ) > 20 || ! is_string( $config['start_tab'] ) ) {
			return self::pcov_error( 'pcov_directory_configuration', 503 );
		}
		foreach ( $config['filters'] as $field_id => $choices ) {
			if ( ! in_array( $field_id, $config['field_ids'], true ) || ! is_array( $choices ) || ! array_is_list( $choices ) || count( $choices ) > 100 ) {
				return self::pcov_error( 'pcov_directory_configuration', 503 );
			}
			foreach ( $choices as $choice ) {
				if ( ! is_string( $choice ) || mb_strlen( $choice ) > 150 ) {
					return self::pcov_error( 'pcov_directory_configuration', 503 );
				}
			}
		}
		$tab_ids = array();
		foreach ( $config['tabs'] as $tab ) {
			if ( ! is_array( $tab ) || array_diff( array_keys( $tab ), array( 'id', 'label', 'kind', 'field_ids', 'audience', 'profile_roles' ) ) || ! is_string( $tab['id'] ?? null ) || 1 !== preg_match( '/\A[a-z][a-z0-9_-]{0,39}\z/D', $tab['id'] ) || ! is_string( $tab['label'] ?? null ) || '' === trim( $tab['label'] ) || mb_strlen( $tab['label'] ) > 100 || ! in_array( $tab['kind'] ?? null, array( 'fields', 'posts', 'comments', 'files', 'activity' ), true ) || ! is_array( $tab['field_ids'] ?? null ) || array_diff( $tab['field_ids'], $config['field_ids'] ) || ! self::pcov_audience_valid( $tab['audience'] ?? null ) || ! is_array( $tab['profile_roles'] ?? null ) || array_diff( $tab['profile_roles'], $config['roles'] ) || in_array( $tab['id'], $tab_ids, true ) ) {
				return self::pcov_error( 'pcov_directory_configuration', 503 );
			}
			$tab_ids[] = $tab['id'];
		}
		if ( ! in_array( $config['start_tab'], $tab_ids, true ) || ! is_array( $config['post_types'] ) || ! array_is_list( $config['post_types'] ) ) {
			return self::pcov_error( 'pcov_directory_configuration', 503 );
		}
		foreach ( $config['post_types'] as $post_type ) {
			$type = is_string( $post_type ) ? get_post_type_object( $post_type ) : null;
			if ( ! $type || ! is_post_type_viewable( $type ) || 'attachment' === $post_type || 'revision' === $post_type ) {
				return self::pcov_error( 'pcov_directory_configuration', 503 );
			}
		}
		if ( ! is_string( $config['profile_base'] ) || 1 !== preg_match( '/\A[a-z][a-z0-9-]{0,49}\z/D', $config['profile_base'] ) || ! in_array( $config['profile_key'], array( 'id', 'username' ), true ) || ! is_int( $config['avatar_size'] ) || $config['avatar_size'] < 32 || $config['avatar_size'] > 256 || ! in_array( $config['avatar_shape'], array( 'square', 'rounded' ), true ) || ! is_int( $config['bio_length'] ) || $config['bio_length'] < 40 || $config['bio_length'] > 2000 || ! is_array( $config['actions'] ) || count( $config['actions'] ) > 10 ) {
			return self::pcov_error( 'pcov_directory_configuration', 503 );
		}
		foreach ( array( 'avatar_field_id', 'cover_field_id' ) as $key ) {
			if ( null !== $config[ $key ] && ( ! is_string( $config[ $key ] ) || ! in_array( $config[ $key ], $config['field_ids'], true ) ) ) {
				return self::pcov_error( 'pcov_directory_configuration', 503 );
			}
		}
		foreach ( $config['actions'] as $action ) {
			if ( ! is_array( $action ) || array_diff( array_keys( $action ), array( 'label', 'url', 'audience', 'owner_only' ) ) || ! is_string( $action['label'] ?? null ) || '' === trim( $action['label'] ) || mb_strlen( $action['label'] ) > 100 || ! is_string( $action['url'] ?? null ) || ! Pcov_Context::pcov_local_url( $action['url'] ) || ! self::pcov_audience_valid( $action['audience'] ?? null ) || ! is_bool( $action['owner_only'] ?? null ) ) {
				return self::pcov_error( 'pcov_directory_configuration', 503 );
			}
		}
		if ( $config['public'] && ( 'any' !== ( $config['audience']['authentication'] ?? null ) || ! empty( $config['audience']['roles'] ) || ! empty( $config['audience']['user_ids'] ) || ! empty( $config['plan_ids'] ) ) ) {
			return self::pcov_error( 'pcov_directory_configuration', 503 );
		}
		return true;
	}
	/**
	 * Recomputes finite policy facts from current saved configuration and native identity.
	 *
	 * @since 0.1.0
	 * @param array    $actor Resolver-issued viewer.
	 * @param int      $directory_id Exact saved directory identity.
	 * @param int|null $user_id Native member identity or null collection.
	 * @return array|\WP_Error Current nonsecret policy facts.
	 */
	public function pcov_policy_facts( array $actor, int $directory_id, ?int $user_id ): array|\WP_Error {
		$authority = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $authority ) ) {
			return $authority;
		}
		if ( ! in_array( $actor['kind'], array( 'user', 'public' ), true ) || ( 'public' === $actor['kind'] && 'directory' !== ( $actor['purpose'] ?? null ) ) ) {
			return self::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		$config = $this->pcov_config( $directory_id );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		if ( ! $config['enabled'] || ( ! $config['public'] && 'public' === $actor['kind'] ) || ! Pcov_AccessSettings::pcov_audience( $config['audience'], $actor ) ) {
			return self::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		$plans = $this->pcov_plan_check( $actor, $config['plan_ids'] );
		if ( true !== $plans ) {
			return is_wp_error( $plans ) ? $plans : self::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		$form = $this->pcov_forms->pcov_load( $config['form_id'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( 'enabled' !== $form['status'] || 'user' !== $form['target']['kind'] ) {
			return self::pcov_error( 'pcov_directory_configuration', 503 );
		}
		$compiler = new Pcov_FormSchema();
		$compiled = $compiler->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}
		$fields = array();
		foreach ( $config['field_ids'] as $id ) {
			$field = $compiled['fields'][ $id ] ?? null;
			if ( is_array( $field ) && ! $config['email_link'] && ( 'email' === $field['type'] || 'user_email' === $field['binding']['key'] ) ) {
				continue;
			}
			if ( ! is_array( $field ) || true !== ( $field['output']['public'] ?? false ) || true === $field['hidden'] || in_array( $field['type'], array( 'password', 'hidden', 'terms', 'captcha', 'math_captcha', 'pricing_total', 'pricing_quantity', 'qr', 'signature' ), true ) || ! Pcov_Applicability::pcov_visible( $field, $actor, 'public_profile' ) ) {
				continue;
			}
			$eligible = $this->pcov_plan_check( $actor, $field['visibility']['plan_ids'] );
			if ( is_wp_error( $eligible ) ) {
				return $eligible;
			}
			if ( $eligible && self::pcov_binding_allowed( $field ) ) {
				$fields[] = $id;
			}
		}
		if ( null !== $user_id ) {
			$user = get_userdata( $user_id );
			if ( ! $user instanceof \WP_User || ! $this->pcov_listed( $user, $config ) ) {
				return self::pcov_error( 'pcov_directory_unavailable', 404 );
			}
			$admitted = ( $this->pcov_admission )( $user );
			if ( true !== $admitted ) {
				return is_wp_error( $admitted ) && 503 === ( $admitted->get_error_data()['status'] ?? null ) ? $admitted : self::pcov_error( 'pcov_directory_unavailable', 404 );
			}
		}
		return array(
			'directory_id'   => $directory_id,
			'revision'       => $config['revision'],
			'user_id'        => $user_id,
			'public_read'    => $config['public'],
			'listed'         => null !== $user_id,
			'form_id'        => $form['form_id'],
			'form_revision'  => $form['revision'],
			'allowed_fields' => $fields,
			'access'         => array(
				'audience' => $config['audience'],
				'plan_ids' => $config['plan_ids'],
			),
		);
	}
	/**
	 * Returns the exact current public profile DTO after independent operation authorization.
	 *
	 * @since 0.1.0
	 * @param array $actor Current viewer.
	 * @param int   $directory_id Actual saved directory.
	 * @param int   $user_id Native listed user.
	 * @return array|\WP_Error Public fields and safe navigation metadata only.
	 */
	public function pcov_profile( array $actor, int $directory_id, int $user_id ): array|\WP_Error {
		$revision = $this->pcov_definitions->pcov_object_revision( 'user', $user_id );
		if ( is_wp_error( $revision ) ) {
			return $revision;
		}
		$target   = array(
			'kind'     => 'user',
			'type'     => 'user',
			'id'       => $user_id,
			'revision' => $revision,
		);
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_directory_read', $target, array( 'directory_id' => $directory_id ) );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$facts = $this->pcov_policy_facts( $actor, $directory_id, $user_id );
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		$config = $this->pcov_config( $directory_id );
		if ( is_wp_error( $config ) || $config['revision'] !== $facts['revision'] ) {
			return self::pcov_error( 'pcov_revision_conflict', 409 );
		}
		$form = $this->pcov_forms->pcov_load( $config['form_id'], $facts['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}
		$allowed = array_values( array_intersect( $facts['allowed_fields'], $decision['allowed_fields'] ?? array() ) );
		$user    = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User || ! $this->pcov_listed( $user, $config ) ) {
			return self::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		$values    = array();
		$available = array();
		$display   = array();
		foreach ( $compiled['order'] as $id ) {
			if ( null !== $compiled['parents'][ $id ] || ! in_array( $id, $allowed, true ) ) {
				continue;
			}
			$field   = $compiled['fields'][ $id ];
			$visible = true;
			foreach ( array_merge( $compiled['ancestors'][ $id ], array( $field['condition'] ) ) as $condition ) {
				if ( ! Pcov_Applicability::pcov_evaluate( $condition, $values, $available, $compiled['fields'] ) ) {
					$visible = false;
					break;
				}
			}
			if ( ! $visible ) {
				continue;
			}
			$value = $this->pcov_field_value( $actor, $form, $target, $field, $user, $config, $compiled, $allowed );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$values[ $id ]    = $value;
			$available[ $id ] = true;
			$display[ $id ]   = array(
				'id'       => $id,
				'label'    => $field['label'],
				'type'     => $field['type'],
				'value'    => $value,
				'semantic' => 'description' === $field['binding']['key'] ? 'biography' : ( 'display_name' === $field['binding']['key'] ? 'name' : '' ),
				'children' => array_column( array_filter( $compiled['fields'], static fn( array $child ): bool => in_array( $child['id'], $allowed, true ) && ( $compiled['parents'][ $child['id'] ] ?? null ) === $id ), 'label', 'id' ),
			);
		}
		$name = __( 'Member', 'portalcove' );
		foreach ( $display as $field ) {
			if ( 'name' === $field['semantic'] && is_string( $field['value'] ) && '' !== trim( $field['value'] ) ) {
				$name = $field['value'];
			}
		}
		$tabs = array_values( array_filter( $config['tabs'], static fn( array $tab ): bool => Pcov_AccessSettings::pcov_audience( $tab['audience'], $actor ) && ( array() === $tab['profile_roles'] || array_intersect( $user->roles, $tab['profile_roles'] ) ) ) );
		$tabs = array_map(
			static fn( array $tab ): array => array(
				'id'        => $tab['id'],
				'label'     => $tab['label'],
				'kind'      => $tab['kind'],
				'field_ids' => array_values( array_intersect( $tab['field_ids'], $allowed ) ),
			),
			$tabs
		);
		return array(
			'id'              => $user_id,
			'directory_id'    => $directory_id,
			'revision'        => $revision,
			'config_revision' => $config['revision'],
			'name'            => $name,
			'fields'          => $display,
			'tabs'            => $tabs,
			'owner'           => 'user' === $actor['kind'] && $actor['user_id'] === $user_id,
			'url'             => $this->pcov_url( $config, $user ),
		);
	}
	/**
	 * Lists only current eligible public profiles before searching, sorting or counting.
	 *
	 * @since 0.1.0
	 * @param array $actor Current viewer.
	 * @param int   $directory_id Saved directory.
	 * @param array $query Finite search, role, filters, sort, layout and page choices.
	 * @return array|\WP_Error Accurate scoped collection and pagination.
	 */
	public function pcov_list( array $actor, int $directory_id, array $query = array() ): array|\WP_Error {
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_directory_list',
			array(
				'kind'     => 'user',
				'type'     => 'user',
				'id'       => null,
				'revision' => null,
			),
			array( 'directory_id' => $directory_id )
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$config = $this->pcov_config( $directory_id );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$query = self::pcov_query( $config, $query );
		if ( is_wp_error( $query ) ) {
			return $query;
		}
		$items  = array();
		$offset = 0;
		do {
			$native = new \WP_User_Query(
				array(
					'include'     => array() === $config['listed_user_ids'] ? array( 0 ) : $config['listed_user_ids'],
					'role__in'    => $config['roles'],
					'exclude'     => $config['excluded_user_ids'],
					'number'      => 100,
					'offset'      => $offset,
					'fields'      => 'all',
					'orderby'     => 'ID',
					'order'       => 'ASC',
					'count_total' => false,
				)
			);
			$users  = $native->get_results();
			foreach ( $users as $user ) {
				if ( 'ids' === ( $decision['scope']['mode'] ?? null ) && ! in_array( (int) $user->ID, $decision['scope']['subject_ids'], true ) ) {
					continue;
				}
				if ( '' !== $query['role'] && ! in_array( $query['role'], $user->roles, true ) ) {
					continue;
				}
				$profile = $this->pcov_profile( $actor, $directory_id, (int) $user->ID );
				if ( is_wp_error( $profile ) ) {
					$status = $profile->get_error_data()['status'] ?? 503;
					if ( in_array( $status, array( 401, 403, 404 ), true ) ) {
						continue;
					}
					return $profile;
				}
				if ( $profile['config_revision'] !== $config['revision'] ) {
					return self::pcov_error( 'pcov_revision_conflict', 409 );
				}
				$profile['fields'] = array_intersect_key( $profile['fields'], array_flip( $decision['allowed_fields'] ) );
				if ( array() === array_filter( $profile['fields'], static fn( array $field ): bool => 'name' === $field['semantic'] ) ) {
					$profile['name'] = __( 'Member', 'portalcove' );
				}
				$search = '';
				foreach ( $config['list_field_ids'] as $field_id ) {
					$value = $profile['fields'][ $field_id ]['value'] ?? null;
					if ( is_scalar( $value ) ) {
						$search .= ' ' . wp_strip_all_tags( (string) $value );
					}
				}
				if ( '' !== $query['search'] && ! str_contains( mb_strtolower( $search ), mb_strtolower( $query['search'] ) ) ) {
					continue;
				}
				$matches = true;
				foreach ( $query['filters'] as $field_id => $value ) {
					$actual = $profile['fields'][ $field_id ]['value'] ?? null;
					if ( ! ( is_scalar( $actual ) && (string) $actual === $value ) && ! ( is_array( $actual ) && in_array( $value, $actual, true ) ) ) {
						$matches = false;
						break;
					}
				}
				if ( $matches ) {
					$profile['fields'] = array_intersect_key( $profile['fields'], array_flip( $config['list_field_ids'] ) );
					$items[]           = array(
						'id'           => $profile['id'],
						'directory_id' => $profile['directory_id'],
						'name'         => $profile['name'],
						'fields'       => $profile['fields'],
						'url'          => $profile['url'],
						'sort_date'    => $user->user_registered,
					);
				}
			}
			$batch_count = count( $users );
			$offset     += $batch_count;
		} while ( 100 === $batch_count );
		$sort = $query['sort'];
		usort(
			$items,
			static function ( array $left, array $right ) use ( $sort ): int {
				$value = in_array( $sort, array( 'newest', 'oldest' ), true ) ? strcmp( $left['sort_date'], $right['sort_date'] ) : strnatcasecmp( $left['name'], $right['name'] );
				if ( 0 === $value ) {
					$value = $left['id'] <=> $right['id'];
				}
				return in_array( $sort, array( 'name_desc', 'newest' ), true ) ? -$value : $value;
			}
		);
		$items = array_map(
			static function ( array $item ): array {
				unset( $item['sort_date'] );
				return $item;
			},
			$items
		);
		$total = count( $items );
		return array(
			'items'        => array_slice( $items, ( $query['page'] - 1 ) * $config['per_page'], $config['per_page'] ),
			'total'        => $total,
			'total_pages'  => (int) ceil( $total / $config['per_page'] ),
			'query'        => $query,
			'directory_id' => $directory_id,
			'revision'     => $config['revision'],
		);
	}
	/**
	 * Validates the fixed public query without arbitrary native query arguments.
	 *
	 * @since 0.1.0
	 * @param array $config Current saved directory.
	 * @param array $query Candidate choices.
	 * @return array|\WP_Error Bounded normalized choices.
	 */
	public static function pcov_query( array $config, array $query ): array|\WP_Error {
		if ( array_diff( array_keys( $query ), array( 'search', 'role', 'filters', 'sort', 'layout', 'page' ) ) ) {
			return self::pcov_error( 'pcov_directory_query', 400 );
		}
		$query = array_merge(
			array(
				'search'  => '',
				'role'    => '',
				'filters' => array(),
				'sort'    => $config['default_sort'],
				'layout'  => $config['default_layout'],
				'page'    => 1,
			),
			$query
		);
		if ( ! is_string( $query['search'] ) || mb_strlen( $query['search'] ) > 100 || ! is_string( $query['role'] ) || ( '' !== $query['role'] && ! in_array( $query['role'], $config['roles'], true ) ) || ! is_array( $query['filters'] ) || ! in_array( $query['sort'], $config['sorts'], true ) || ! in_array( $query['layout'], $config['layouts'], true ) || ! is_int( $query['page'] ) || $query['page'] < 1 || $query['page'] > 100000 ) {
			return self::pcov_error( 'pcov_directory_query', 400 );
		}
		foreach ( $query['filters'] as $id => $value ) {
			if ( ! is_string( $id ) || ! is_string( $value ) || ! isset( $config['filters'][ $id ] ) || ! in_array( $value, $config['filters'][ $id ], true ) ) {
				return self::pcov_error( 'pcov_directory_query', 400 );
			}
		}
		$query['search'] = sanitize_text_field( $query['search'] );
		return $query;
	}
	/**
	 * Reads one selected nonsecret saved field and omits all unselected nested children.
	 *
	 * @since 0.1.0
	 * @param array    $actor Current viewer.
	 * @param array    $form Current saved form.
	 * @param array    $target Actual native user target.
	 * @param array    $field Selected compiled field.
	 * @param \WP_User $user Actual eligible native member.
	 * @param array    $config Current directory setting.
	 * @param array    $compiled Current compiled field maps.
	 * @param array    $allowed Current allowed public field IDs.
	 * @return mixed Typed public value or explicit unavailable error.
	 */
	private function pcov_field_value( array $actor, array $form, array $target, array $field, \WP_User $user, array $config, array $compiled, array $allowed ): mixed {
		if ( 'adapter' === $field['binding']['kind'] ) {
			return $this->pcov_public_binding_value( $actor, $form, $target, $field, $config );
		}
		$key   = $field['binding']['key'];
		$value = 'user_core' === $field['binding']['kind'] ? (string) $user->$key : get_user_meta( (int) $user->ID, $key, true );
		if ( 'checkbox' === $field['type'] ) {
			return in_array( $value, array( true, 1, '1' ), true );
		}
		if ( in_array( $field['type'], array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo' ), true ) ) {
			if ( null === $this->pcov_media ) {
				return self::pcov_error( 'pcov_directory_media_unavailable', 503 );
			}
			$result = ( $this->pcov_media )( $actor, $form, $target, $field, $value );
			return is_array( $result ) || is_wp_error( $result ) ? $result : self::pcov_error( 'pcov_directory_media_unavailable', 503 );
		}
		if ( in_array( $field['type'], array( 'repeat', 'table' ), true ) ) {
			$children = $field['options'][ $field['type'] ][ 'repeat' === $field['type'] ? 'children' : 'columns' ];
			$rows     = array();
			foreach ( is_array( $value ) ? array_slice( $value, 0, 2000 ) : array() as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$public    = array();
				$available = array();
				foreach ( $children as $child ) {
					$id = $child['id'];
					if ( in_array( $id, $allowed, true ) && array_key_exists( $id, $row ) && Pcov_Applicability::pcov_evaluate( $child['condition'], array(), array(), $compiled['fields'], $public, $available ) ) {
						$public[ $id ]    = self::pcov_clean_value( $row[ $id ], $child['type'] );
						$available[ $id ] = true;
					}
				}
				if ( array() !== $public ) {
					$rows[] = $public;
				}
			}
			return $rows;
		}
		if ( ( 'user_email' === $key || 'email' === $field['type'] ) && ! $config['email_link'] ) {
			return null;
		}
		if ( 'address' === $field['type'] && is_array( $value ) ) {
			$value = array_intersect_key( $value, array_flip( $field['options']['address']['parts'] ?? array( 'line1', 'line2', 'city', 'state', 'postal_code', 'country' ) ) );
		}
		if ( 'map' === $field['type'] && is_array( $value ) ) {
			$value = array_intersect_key( $value, array_flip( array( 'lat', 'lng', 'address' ) ) );
		}
		return self::pcov_clean_value( $value, $field['type'] );
	}
	/**
	 * Resolves only one selected public native binding within a synchronous private grant.
	 *
	 * @since 0.1.0
	 * @param array $actor Current viewer.
	 * @param array $form Exact current saved form.
	 * @param array $target Actual listed user and revision.
	 * @param array $field Exact selected public field.
	 * @param array $config Current saved directory and revision.
	 * @return mixed Sanitized typed public value or explicit refusal.
	 */
	private function pcov_public_binding_value( array $actor, array $form, array $target, array $field, array $config ): mixed {
		if ( null === $this->pcov_public_binding || null !== $this->pcov_binding_read || ! self::pcov_binding_allowed( $field ) ) {
			return self::pcov_error( 'pcov_directory_binding_unavailable', 503 );
		}
		$context                 = array( 'directory_binding' => new \stdClass() );
		$this->pcov_binding_read = array(
			'actor'   => $actor,
			'form'    => $form,
			'target'  => $target,
			'field'   => $field,
			'config'  => $config,
			'context' => $context,
			'checked' => false,
		);
		try {
			$result = ( $this->pcov_public_binding )( $actor, $form, $target, $field, $context );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( true !== $this->pcov_binding_read['checked'] || ! is_array( $result ) || array_diff( array_keys( $result ), array( 'exists', 'value' ) ) || ! is_bool( $result['exists'] ?? null ) || ! array_key_exists( 'value', $result ) ) {
				return self::pcov_error( 'pcov_directory_binding_unavailable', 503 );
			}
			return $result['exists'] ? self::pcov_clean_value( $result['value'], $field['type'] ) : null;
		} finally {
			$this->pcov_binding_read = null;
		}
	}
	/**
	 * Rechecks the owning directory without recursively reading another profile.
	 *
	 * @since 0.1.0
	 * @param array $actor Exact issued viewer from the active private tuple.
	 * @param array $form Exact current form from the active private tuple.
	 * @param array $target Exact listed user target from the active private tuple.
	 * @param array $field Exact selected saved field from the active private tuple.
	 * @param array $context Unserialized request-private object identity.
	 * @return true|\WP_Error Current allowed public binding or neutral refusal.
	 */
	public function pcov_public_binding_guard( array $actor, array $form, array $target, array $field, array $context ): true|\WP_Error {
		$read = $this->pcov_binding_read;
		if ( null === $read || $read['checked'] || $read['actor'] !== $actor || $read['form'] !== $form || $read['target'] !== $target || $read['field'] !== $field || $read['context'] !== $context ) {
			return self::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		$config = $this->pcov_config( $read['config']['id'] );
		if ( is_wp_error( $config ) || $read['config'] !== $config || $this->pcov_definitions->pcov_object_revision( 'user', $target['id'] ) !== $target['revision'] ) {
			return self::pcov_error( 'pcov_revision_conflict', 409 );
		}
		$facts = $this->pcov_policy_facts( $actor, $config['id'], $target['id'] );
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		$loaded = $this->pcov_forms->pcov_load( $config['form_id'], $facts['form_revision'] );
		if ( is_wp_error( $loaded ) || $loaded !== $form || $facts['revision'] !== $config['revision'] || ! in_array( $field['id'], $facts['allowed_fields'], true ) ) {
			return self::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $loaded['schema'] );
		if ( is_wp_error( $compiled ) || ! in_array( $field['id'], $compiled['roots'], true ) || ( $compiled['fields'][ $field['id'] ] ?? null ) !== $field || ! self::pcov_binding_allowed( $field ) ) {
			return self::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_directory_read', $target, array( 'directory_id' => $config['id'] ) );
		if ( is_wp_error( $decision ) || ( $decision['actor_key'] ?? null ) !== $actor['key'] || ( $decision['form_revision'] ?? null ) !== $form['revision'] || ! in_array( $field['id'], $decision['allowed_fields'] ?? array(), true ) ) {
			return is_wp_error( $decision ) ? $decision : self::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		$this->pcov_binding_read['checked'] = true;
		return true;
	}
	/**
	 * Returns safe scalar and structured values without rendering rich embedded private URLs.
	 *
	 * @since 0.1.0
	 * @param mixed  $value Actual stored selected value.
	 * @param string $type Current field type.
	 * @return mixed Safe display value.
	 */
	private static function pcov_clean_value( mixed $value, string $type ): mixed {
		if ( is_string( $value ) ) {
			return in_array( $type, array( 'rich_text', 'teeny' ), true ) ? wp_strip_all_tags( $value ) : sanitize_textarea_field( $value );
		}
		if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) || null === $value ) {
			return $value;
		}
		if ( is_array( $value ) && in_array( $type, array( 'multiselect', 'checkboxes', 'checkbox_group', 'address', 'map' ), true ) ) {
			$clean = array();
			foreach ( array_slice( $value, 0, 100, true ) as $key => $item ) {
				if ( is_string( $item ) || is_int( $item ) || is_float( $item ) || is_bool( $item ) ) {
					$clean[ $key ] = is_string( $item ) ? sanitize_text_field( $item ) : $item;
				}
			}
			return $clean;
		}
		return null;
	}
	/**
	 * Builds a local profile link only for an already scoped actual member.
	 *
	 * @since 0.1.0
	 * @param array    $config Current saved directory.
	 * @param \WP_User $user Already authorized native member.
	 * @return string Local configured profile link.
	 */
	public function pcov_url( array $config, \WP_User $user ): string {
		$base = get_permalink( $config['page_id'] );
		if ( ! is_string( $base ) || ! Pcov_Context::pcov_local_url( $base ) ) {
			return '';
		}
		$key = 'username' === $config['profile_key'] ? $user->user_nicename : (string) $user->ID;
		if ( $config['seo'] && $config['public'] && '' !== get_option( 'permalink_structure' ) ) {
			return trailingslashit( $base ) . $config['profile_base'] . '/' . rawurlencode( $key ) . '/';
		}
		return add_query_arg(
			array(
				'pcov_directory' => $config['id'],
				'pcov_member'    => $key,
			),
			$base
		);
	}
	/**
	 * Resolves only a current listed native profile token instead of querying arbitrary users.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current viewer.
	 * @param int    $directory_id Saved directory.
	 * @param string $token Exact configured ID or public nicename.
	 * @return array|\WP_Error Authorized current public profile.
	 */
	public function pcov_resolve( array $actor, int $directory_id, string $token ): array|\WP_Error {
		$config = $this->pcov_config( $directory_id );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		if ( strlen( $token ) > 60 || '' === $token ) {
			return self::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		foreach ( $config['listed_user_ids'] as $id ) {
			$user = get_userdata( $id );
			if ( ! $user instanceof \WP_User ) {
				continue;
			}
			$expected = 'username' === $config['profile_key'] ? $user->user_nicename : (string) $user->ID;
			if ( hash_equals( $expected, $token ) ) {
				return $this->pcov_profile( $actor, $directory_id, $id );
			}
		}
		return self::pcov_error( 'pcov_directory_unavailable', 404 );
	}
	/**
	 * Checks the exact selected role and explicit directory listing consent.
	 *
	 * @since 0.1.0
	 * @param \WP_User $user Current native account.
	 * @param array    $config Current saved directory.
	 * @return bool Whether this account is explicitly listed and not excluded.
	 */
	private function pcov_listed( \WP_User $user, array $config ): bool {
		return in_array( (int) $user->ID, $config['listed_user_ids'], true ) && ! in_array( (int) $user->ID, $config['excluded_user_ids'], true ) && array() !== array_intersect( $config['roles'], $user->roles );
	}
	/**
	 * Checks current entitlement only when the actual directory or field selects it.
	 *
	 * @since 0.1.0
	 * @param array $actor Current viewer.
	 * @param array $ids Current selected plan IDs.
	 * @return bool|\WP_Error Actual current entitlement result.
	 */
	private function pcov_plan_check( array $actor, array $ids ): bool|\WP_Error {
		if ( array() === $ids ) {
			return true;
		}
		if ( null === $this->pcov_plans ) {
			return self::pcov_error( 'pcov_directory_membership_unavailable', 503 );
		}
		$result = ( $this->pcov_plans )( $actor, $ids );
		return is_bool( $result ) || is_wp_error( $result ) ? $result : self::pcov_error( 'pcov_directory_membership_unavailable', 503 );
	}
	/**
	 * Rejects all credential, role, internal and unrelated metadata bindings before reading.
	 *
	 * @since 0.1.0
	 * @param array $field Current compiled saved field.
	 * @return bool Whether the field can be considered for explicit public display.
	 */
	private static function pcov_binding_allowed( array $field ): bool {
		$binding = $field['binding'];
		if ( 'adapter' === $binding['kind'] ) {
			return 'pcov_buddypress' === ( $binding['adapter'] ?? null ) && is_string( $binding['key'] ) && 1 === preg_match( '/\A[1-9][0-9]{0,14}\z/D', $binding['key'] );
		}
		if ( 'user_core' === $binding['kind'] ) {
			return in_array( $binding['key'], array( 'display_name', 'first_name', 'last_name', 'nickname', 'description', 'user_url', 'user_email' ), true );
		}
		if ( 'none' === $binding['kind'] ) {
			return true;
		}
		return 'user_meta' === $binding['kind'] && is_string( $binding['key'] ) && 1 === preg_match( '/\A[a-zA-Z][a-zA-Z0-9_-]{0,63}\z/D', $binding['key'] ) && 0 === preg_match( '/(?:pass|secret|token|activation|reset|capabilit|user_level|session|pcov_account_request)/i', $binding['key'] );
	}
	/**
	 * Validates a finite saved audience without accepting arbitrary selectors.
	 *
	 * @since 0.1.0
	 * @param mixed $audience Candidate saved audience.
	 * @return bool Whether the exact selected native roles and users are valid.
	 */
	private static function pcov_audience_valid( mixed $audience ): bool {
		if ( ! is_array( $audience ) || array_diff( array_keys( $audience ), array( 'authentication', 'roles', 'user_ids' ) ) || ! in_array( $audience['authentication'] ?? null, array( 'any', 'logged_in', 'logged_out' ), true ) || ! is_array( $audience['roles'] ?? null ) || ! array_is_list( $audience['roles'] ) || ! self::pcov_ids( $audience['user_ids'] ?? null ) ) {
			return false;
		}
		foreach ( $audience['roles'] as $role ) {
			if ( ! is_string( $role ) || ! get_role( $role ) ) {
				return false;
			}
		}
		return true;
	}
	/**
	 * Validates an explicit unique positive identity list.
	 *
	 * @since 0.1.0
	 * @param mixed $ids Candidate list.
	 * @return bool Whether the list contains exact native identities.
	 */
	private static function pcov_ids( mixed $ids ): bool {
		if ( ! is_array( $ids ) || ! array_is_list( $ids ) || count( $ids ) !== count( array_unique( $ids, SORT_REGULAR ) ) ) {
			return false;
		}
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				return false;
			}
		}
		return true;
	}
	/**
	 * Creates a neutral public refusal without revealing hidden native identities.
	 *
	 * @since 0.1.0
	 * @param string $code Stable internal error code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe public refusal.
	 */
	public static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, 503 === $status ? __( 'This directory is temporarily unavailable.', 'portalcove' ) : __( 'This directory or profile is unavailable.', 'portalcove' ), array( 'status' => $status ) );
	}
	/**
	 * Returns only current authorized placement metadata and selected public field labels.
	 *
	 * @since 0.1.0
	 * @param array $actor Current viewer.
	 * @param int   $directory_id Actual saved directory.
	 * @return array|\WP_Error Current finite placement metadata.
	 */
	public function pcov_descriptor( array $actor, int $directory_id ): array|\WP_Error {
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_directory_list',
			array(
				'kind'     => 'user',
				'type'     => 'user',
				'id'       => null,
				'revision' => null,
			),
			array( 'directory_id' => $directory_id )
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$config = $this->pcov_config( $directory_id );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		$form = $this->pcov_forms->pcov_load( $config['form_id'], $decision['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}
		$labels = array();
		foreach ( $decision['allowed_fields'] as $id ) {
			if ( isset( $compiled['fields'][ $id ] ) ) {
				$labels[ $id ] = $compiled['fields'][ $id ]['label'];
			}
		}
		return array(
			'id'       => $directory_id,
			'enabled'  => true,
			'revision' => $config['revision'],
			'label'    => $config['title'],
			'labels'   => $labels,
		);
	}
	/**
	 * Creates private empty-list defaults only for explicitly selected saved form and page identities.
	 *
	 * @since 0.1.0
	 * @param int $form_id Root-selected saved user form identity.
	 * @param int $page_id Root-selected published native page identity.
	 * @return array Finite initial configuration; the protected save reloads and validates both objects.
	 */
	public static function pcov_defaults( int $form_id, int $page_id ): array {
		return array(
			'enabled'            => false,
			'title'              => __( 'Member directory', 'portalcove' ),
			'public'             => false,
			'audience'           => array(
				'authentication' => 'logged_in',
				'roles'          => array(),
				'user_ids'       => array(),
			),
			'plan_ids'           => array(),
			'roles'              => array( 'subscriber' ),
			'excluded_user_ids'  => array(),
			'listed_user_ids'    => array(),
			'form_id'            => $form_id,
			'field_ids'          => array(),
			'list_field_ids'     => array(),
			'email_link'         => false,
			'layouts'            => array( 'list', 'grid', 'table' ),
			'default_layout'     => 'grid',
			'profile_layout'     => 'stacked',
			'per_page'           => 12,
			'sorts'              => array( 'name_asc', 'name_desc', 'newest', 'oldest' ),
			'default_sort'       => 'name_asc',
			'filters'            => array(),
			'tabs'               => array(
				array(
					'id'            => 'about',
					'label'         => __( 'About', 'portalcove' ),
					'kind'          => 'fields',
					'field_ids'     => array(),
					'audience'      => array(
						'authentication' => 'any',
						'roles'          => array(),
						'user_ids'       => array(),
					),
					'profile_roles' => array(),
				),
			),
			'start_tab'          => 'about',
			'post_types'         => array( 'post' ),
			'seo'                => false,
			'page_id'            => $page_id,
			'profile_base'       => 'people',
			'profile_key'        => 'id',
			'avatar_field_id'    => null,
			'cover_field_id'     => null,
			'avatar_size'        => 96,
			'avatar_shape'       => 'square',
			'bio_length'         => 160,
			'allow_owner_images' => false,
			'actions'            => array(),
		);
	}
}
