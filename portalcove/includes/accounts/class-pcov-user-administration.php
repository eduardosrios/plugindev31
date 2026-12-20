<?php
/**
 * Finite delegated account management and scoped CSV export.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;}
/**
 * Keeps account collection and mutation authority separate.
 *
 * @since 0.1.0
 */
final class Pcov_User_Administration {
	/**
	 * Fixed profiles dependency.
	 *
	 * @var Pcov_Profile
	 */
	private Pcov_Profile $pcov_profiles;
	/**
	 * Fixed forms dependency.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Fixed definitions dependency.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Fixed operations dependency.
	 *
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Fixed policy dependency.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Fixed lock dependency.
	 *
	 * @var \Closure
	 */
	private \Closure $pcov_lock;
	/**
	 * Fixed create dependency.
	 *
	 * @var ?\Closure
	 */
	private ?\Closure $pcov_create;
	/**
	 * Binds fixed services without registering routes.
	 *
	 * @since 0.1.0
	 * @param Pcov_Profile              $profiles Current mapped profile actions.
	 * @param Pcov_FormService          $forms Current saved form validator.
	 * @param Pcov_DefinitionRepository $definitions Shared current configuration.
	 * @param Pcov_OperationRepository  $operations Durable command receipts.
	 * @param Pcov_Policy               $policy Current collection policy.
	 * @param callable                  $with_user_lock Callable(userID|null,action):result|WP_Error; null locks creation.
	 * @param callable|null             $native_create_with_admission Callable(nativeData,form,context,preparedBindings):positiveUserID|WP_Error; actual native creation and admission before commit.
	 * @return void
	 */
	public function __construct( Pcov_Profile $profiles, Pcov_FormService $forms, Pcov_DefinitionRepository $definitions, Pcov_OperationRepository $operations, Pcov_Policy $policy, callable $with_user_lock, ?callable $native_create_with_admission = null ) {
		$this->pcov_profiles    = $profiles;
		$this->pcov_forms       = $forms;
		$this->pcov_definitions = $definitions;
		$this->pcov_operations  = $operations;
		$this->pcov_policy      = $policy;
		$this->pcov_lock        = \Closure::fromCallable( $with_user_lock );
		$this->pcov_create      = null === $native_create_with_admission ? null : \Closure::fromCallable( $native_create_with_admission );
	}

	/**
	 * Lists matching permitted rows before accurate totals and pagination.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native actor.
	 * @param array $query Finite page/per_page/search/role/order filters.
	 * @param array $context Current trusted read context.
	 * @return array|\WP_Error Accurate permitted account Page.
	 */
	public function pcov_users( array $actor, array $query, array $context ): array|\WP_Error {
		$valid = $this->pcov_query( $query );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}$all = $this->pcov_collection( $actor, $valid, $context );
		if ( is_wp_error( $all ) ) {
			return $all;
		}return array(
			'items'    => array_slice( $all, ( $valid['page'] - 1 ) * $valid['per_page'], $valid['per_page'] ),
			'total'    => count( $all ),
			'page'     => $valid['page'],
			'per_page' => $valid['per_page'],
		);
	}

	/**
	 * Creates one account within fresh role, native and admission ceilings.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native delegate.
	 * @param array $form Saved form identity, reloaded by configured role.
	 * @param array $patch Internal fields, freshly revalidated.
	 * @param array $context Issued command with server-authorized assigned_role.
	 * @return array|\WP_Error Observed native result.
	 */
	public function pcov_create_user( array $actor, array $form, #[\SensitiveParameter] array $patch, array $context ): array|\WP_Error {

		$target  = array(
			'kind'     => 'user',
			'id'       => null,
			'type'     => 'user',
			'revision' => null,
		);
		$allowed = $this->pcov_profiles->pcov_authorize( $actor, 'pcov_user_create', $target, $context, null, true );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}if ( ! user_can( $actor['user_id'], 'create_users' ) ) {
			return Pcov_Profile::pcov_error();
		}if ( null === $this->pcov_create ) {
			return Pcov_Profile::pcov_error( 'pcov_user_create_unavailable', 503 );
		}$role = $context['assigned_role'] ?? null;
		if ( ! is_string( $role ) ) {
			return Pcov_Profile::pcov_error();
		}$ceiling = $this->pcov_profiles->pcov_delegation( $actor, null, $role );
		if ( is_wp_error( $ceiling ) ) {
			return $ceiling;
		}$invoked = false;
		$result   = ( $this->pcov_lock )(
			null,
			function () use ( $actor, $form, $patch, $context, $target, $role, &$invoked ): array|\WP_Error {
				if ( $invoked ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
				}$invoked = true;
				$ceiling  = $this->pcov_profiles->pcov_delegation( $actor, null, $role );
				if ( is_wp_error( $ceiling ) ) {
					return $ceiling;
				}$loaded = $this->pcov_profiles->pcov_form_for_roles( array( $role ) );
				if ( is_wp_error( $loaded ) ) {
					return $loaded;
				}if ( ( $form['form_id'] ?? null ) !== $loaded['form_id'] || ( $form['revision'] ?? null ) !== $loaded['revision'] ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_conflict', 409 );
				}$decision = $this->pcov_profiles->pcov_authorize( $actor, 'pcov_user_create', $target, $context, $loaded, true );
				if ( is_wp_error( $decision ) || ! user_can( $actor['user_id'], 'create_users' ) ) {
					return is_wp_error( $decision ) ? $decision : Pcov_Profile::pcov_error();}
				if ( ! $this->pcov_forms instanceof Pcov_WordPressFormService ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_compiler_unavailable', 503 ); }
				$validated = $this->pcov_forms->pcov_validate_user_create(
					$actor,
					$loaded,
					$target,
					array(
						'values'       => $patch['values'] ?? array(),
						'clear_fields' => $patch['clear_fields'] ?? array(),
					)
				);
				if ( is_wp_error( $validated ) ) {
					return $validated;
				}$plan = $this->pcov_profiles->pcov_plan( $loaded, $validated, true );
				if ( is_wp_error( $plan ) ) {
					return $plan;
				}if ( array_diff( $plan['field_ids'], $decision['allowed_fields'] ) || ! is_string( $plan['core']['user_login'] ?? null ) || ! is_string( $plan['core']['user_email'] ?? null ) ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_input', 422 );
				}$prepared = $this->pcov_profiles->pcov_prepare( $actor, $loaded, $target, $plan, $context );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;}
				$intent  = array(
					'form_id'       => $loaded['form_id'],
					'form_revision' => $loaded['revision'],
					'role'          => $role,
					'fields'        => $plan['field_ids'],
					'intent_digest' => hash( 'sha256', (string) wp_json_encode( $plan ) ),
				);
				$receipt = $this->pcov_operations->pcov_claim_operation( $actor, $context, $target, $intent );
				if ( is_wp_error( $receipt ) ) {
					return $receipt;
				}if ( 'completed' === ( $receipt['state'] ?? null ) ) {
					return is_array( $receipt['result'] ?? null ) ? $receipt['result'] : Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
				}if ( 'claimed' !== ( $receipt['state'] ?? null ) ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 409 );
				}if ( username_exists( $plan['core']['user_login'] ) || email_exists( $plan['core']['user_email'] ) ) {
					return Pcov_Profile::pcov_error( 'pcov_user_identity_unavailable', 409 );}
				$checkpoint = $this->pcov_operations->pcov_checkpoint_operation(
					$context['operation_id'],
					$receipt['revision'],
					array(
						'phase'    => 'persisting',
						'resource' => null,
					)
				);
				if ( is_wp_error( $checkpoint ) ) {
					return $checkpoint;
				}$meta = array();
				foreach ( $plan['meta'] as $key => $entry ) {
					if ( ! $entry['clear'] ) {
						$meta[ $key ] = $entry['value'];
					}
				}$data = array_merge(
					$plan['core'],
					array(
						'role'       => $role,
						'user_pass'  => wp_generate_password( 32, true, true ),
						'meta_input' => $meta,
					)
				);
				try {
					$created = ( $this->pcov_create )( $data, $loaded, $context, $prepared );
				} catch ( \Throwable $error ) {
					$created = Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
				}unset( $data['user_pass'] );
				if ( is_wp_error( $created ) ) {
					return $created;
				}if ( ! is_int( $created ) || $created < 1 ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
				}$user = get_userdata( $created );
				if ( ! $user instanceof \WP_User || $user->user_login !== $plan['core']['user_login'] || strtolower( $user->user_email ) !== strtolower( $plan['core']['user_email'] ) || array( $role ) !== array_values( $user->roles ) ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
				}foreach ( $plan['core'] as $key => $value ) {
					if ( ! isset( $user->$key ) || (string) $user->$key !== (string) $value ) {
						return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
					}
				}
				$ceiling = $this->pcov_profiles->pcov_delegation( $actor, $user, $role );
				if ( is_wp_error( $ceiling ) ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
				}foreach ( $meta as $key => $value ) {
					$actual = get_user_meta( $created, $key, true );
					if ( $actual !== $value && ! ( is_scalar( $actual ) && is_scalar( $value ) && (string) $actual === (string) $value ) ) {
						return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );}
				}
				$revision = $this->pcov_definitions->pcov_bump_object_revision( 'user', $created );
				if ( is_wp_error( $revision ) ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
				}$out   = Pcov_Profile::pcov_result( $context, $created, $revision, 'user_created' );
				$latest = $this->pcov_operations->pcov_read_operation( $context['operation_id'] );
				if ( is_wp_error( $latest ) || ! is_array( $latest ) || 'claimed' !== $latest['state'] || $latest['operation_id'] !== $context['operation_id'] || $latest['revision'] < $checkpoint['revision'] ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 ); }
				$done = $this->pcov_operations->pcov_complete_operation( $context['operation_id'], $latest['revision'], $out );
				return is_wp_error( $done ) ? Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 ) : $out;
			}
		);
		return $invoked && ( is_array( $result ) || is_wp_error( $result ) ) ? $result : Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
	}

	/**
	 * Edits another eligible user through current profile authority.
	 *
	 * @since 0.1.0
	 * @param array $actor Current delegate.
	 * @param array $form Current saved form identity.
	 * @param array $target Exact target and revision.
	 * @param array $patch Internal values and clear fields.
	 * @param array $context Current user-edit command.
	 * @return array|\WP_Error Observed native result.
	 */
	public function pcov_edit_user( array $actor, array $form, array $target, #[\SensitiveParameter] array $patch, array $context ): array|\WP_Error {
		return $this->pcov_profiles->pcov_edit_user( $actor, $form, $target, $patch, $context );
	}

	/**
	 * Resolves every matching permitted row before counts and pagination.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native delegate.
	 * @param array $query Finite normalized filters.
	 * @param array $context Current trusted read facts.
	 * @return array|\WP_Error Ordered minimal permitted rows.
	 */
	private function pcov_collection( array $actor, array $query, array $context ): array|\WP_Error {

		$target  = array(
			'kind'     => 'user',
			'id'       => null,
			'type'     => 'user',
			'revision' => null,
		);
		$allowed = $this->pcov_profiles->pcov_authorize( $actor, 'pcov_user_list', $target, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}if ( ! user_can( $actor['user_id'], 'list_users' ) ) {
			return Pcov_Profile::pcov_error();
		}$limits = $this->pcov_profiles->pcov_delegation( $actor, null );
		if ( is_wp_error( $limits ) ) {
			return $limits;
		}$scope = $this->pcov_policy->pcov_scope(
			$actor,
			'pcov_user_list',
			array(
				'kind' => 'user',
				'type' => 'user',
			),
			array_merge( $context, array( 'target' => $target ) )
		);
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}if ( 'user' !== ( $scope['resource_kind'] ?? null ) || 'user' !== ( $scope['resource_type'] ?? null ) || ! in_array( $scope['mode'] ?? null, array( 'none', 'ids', 'own', 'policy' ), true ) || 'pcov_user_list' !== ( $scope['predicate_key'] ?? null ) || ! is_array( $scope['subject_ids'] ?? null ) || ! is_array( $scope['excluded_ids'] ?? null ) ) {
			return Pcov_Profile::pcov_error();
		}if ( 'none' === $scope['mode'] || 'own' === $scope['mode'] || array() === $limits['roles'] || ( 'ids' === $scope['mode'] && array() === $scope['subject_ids'] ) ) {
			return array();}
		$roles = $limits['roles'];
		if ( '' !== $query['role'] ) {
			if ( ! in_array( $query['role'], $roles, true ) ) {
				return array();
			}$roles = array( $query['role'] );
		}$args = array(
			'number'      => 200,
			'offset'      => 0,
			'fields'      => 'all_with_meta',
			'count_total' => false,
			'role__in'    => $roles,
			'orderby'     => 'ID',
			'order'       => 'ASC',
			'exclude'     => array_values( array_unique( array_merge( $scope['excluded_ids'], array( $actor['user_id'] ) ) ) ),
		);
		if ( 'ids' === $scope['mode'] ) {
			$args['include'] = $scope['subject_ids'];
		}if ( '' !== $query['search'] ) {
			$args['search']         = '*' . $query['search'] . '*';
			$args['search_columns'] = array( 'user_login', 'display_name' );
		}$result = array();
		$scanned = 0;
		do {
			$native = new \WP_User_Query( $args );
			$users  = $native->get_results();
			if ( ! is_array( $users ) ) {
				return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
			}foreach ( $users as $user ) {
				++$scanned;
				if ( $scanned > 100000 ) {
					return Pcov_Profile::pcov_error( 'pcov_user_scope_too_large', 503 );
				}if ( ! $user instanceof \WP_User ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_unresolved', 503 );
				}$ceiling = $this->pcov_profiles->pcov_delegation( $actor, $user );
				if ( is_wp_error( $ceiling ) ) {
					if ( $ceiling->get_error_code() === 'pcov_user_forbidden' ) {
						continue;
					}return $ceiling;
				}$revision = $this->pcov_definitions->pcov_object_revision( 'user', (int) $user->ID );
				if ( is_wp_error( $revision ) ) {
					return $revision;
				}$object  = array(
					'kind'     => 'user',
					'id'       => (int) $user->ID,
					'type'     => 'user',
					'revision' => $revision,
				);
				$decision = $this->pcov_profiles->pcov_authorize( $actor, 'pcov_user_list', $object, $context );
				if ( is_wp_error( $decision ) ) {
					if ( ( $decision->get_error_data()['status'] ?? 403 ) === 403 ) {
						continue;
					}return $decision;
				}$edit    = $this->pcov_profiles->pcov_authorize( $actor, 'pcov_user_edit', $object, $context );
				$result[] = array(
					'id'           => (int) $user->ID,
					'revision'     => $revision,
					'user_login'   => sanitize_text_field( $user->user_login ),
					'display_name' => sanitize_text_field( $user->display_name ),
					'roles'        => array_values( $user->roles ),
					'can_edit'     => ! is_wp_error( $edit ) && user_can( $actor['user_id'], 'edit_user', (int) $user->ID ),
				);
			}$args['offset'] += 200;
			$batch_count      = count( $users );
		} while ( 200 === $batch_count );
		$key = $query['orderby'];
		usort(
			$result,
			static function ( array $a, array $b ) use ( $key, $query ): int {
				$comparison = 'id' === $key ? $a['id'] <=> $b['id'] : strnatcasecmp( (string) $a[ $key ], (string) $b[ $key ] );
				if ( 0 === $comparison ) {
					$comparison = $a['id'] <=> $b['id'];
				}return 'desc' === $query['order'] ? -$comparison : $comparison;
			}
		);
		return $result;
	}

	/**
	 * Allows only bounded account filters, never caller native query arguments.
	 *
	 * @since 0.1.0
	 * @param array $query Finite untrusted query envelope.
	 * @return array|\WP_Error Normalized filters.
	 */
	private function pcov_query( array $query ): array|\WP_Error {
		if ( array_diff( array_keys( $query ), array( 'page', 'per_page', 'search', 'role', 'orderby', 'order' ) ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 );
		}$query = array_merge(
			array(
				'page'     => 1,
				'per_page' => 20,
				'search'   => '',
				'role'     => '',
				'orderby'  => 'id',
				'order'    => 'asc',
			),
			$query
		);
		if ( ! is_int( $query['page'] ) || $query['page'] < 1 || $query['page'] > 100000 || ! is_int( $query['per_page'] ) || $query['per_page'] < 1 || $query['per_page'] > 100 || ! is_string( $query['search'] ) || strlen( $query['search'] ) > 100 || preg_match( '/[\x00-\x1f*?%]/', $query['search'] ) || ! is_string( $query['role'] ) || ( '' !== $query['role'] && ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $query['role'] ) ) || ! in_array( $query['orderby'], array( 'id', 'user_login', 'display_name' ), true ) || ! in_array( $query['order'], array( 'asc', 'desc' ), true ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 );
		}return $query;
	}

	/**
	 * Exports current permitted rows and explicitly selected safe columns.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native account manager.
	 * @param array $query Finite current filters.
	 * @param array $context Actual authenticated export command.
	 * @return array|\WP_Error Private CSV stream descriptor.
	 */
	public function pcov_export( array $actor, array $query, array $context ): array|\WP_Error {

		$target     = array(
			'kind'     => 'user',
			'id'       => null,
			'type'     => 'user',
			'revision' => null,
		);
		$authorized = $this->pcov_profiles->pcov_authorize( $actor, 'pcov_user_export', $target, $context, null, true );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}if ( ! user_can( $actor['user_id'], 'list_users' ) ) {
			return Pcov_Profile::pcov_error();
		}$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}$columns = $settings['values']['user_export_fields'] ?? null;
		if ( ! is_array( $columns ) || ! array_is_list( $columns ) || array() === $columns || count( $columns ) > 50 || count( array_unique( $columns, SORT_REGULAR ) ) !== count( $columns ) ) {
			return Pcov_Profile::pcov_error( 'pcov_user_export_unconfigured', 503 );
		}foreach ( $columns as $column ) {
			if ( ! is_string( $column ) || ( ! in_array( $column, array( 'id', 'user_login', 'display_name', 'roles' ), true ) && ! preg_match( '/^field\.f_[a-z][a-z0-9_]{0,58}$/D', $column ) ) ) {
				return Pcov_Profile::pcov_error( 'pcov_user_export_unconfigured', 503 );
			}
		}$valid = $this->pcov_query( $query );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}$rows = $this->pcov_collection( $actor, $valid, $context );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}$csv   = self::pcov_csv_row( $columns );
		$custom = (bool) array_filter( $columns, static fn( $column )=>str_starts_with( $column, 'field.' ) );
		foreach ( $rows as $row ) {
			$object   = array(
				'kind'     => 'user',
				'id'       => $row['id'],
				'type'     => 'user',
				'revision' => $row['revision'],
			);
			$decision = $this->pcov_profiles->pcov_authorize( $actor, 'pcov_user_export', $object, $context );
			if ( is_wp_error( $decision ) ) {
				return $decision;
			}$details = $custom ? $this->pcov_profiles->pcov_export_profile( $actor, $object, $context ) : array();
			if ( is_wp_error( $details ) ) {
				return $details;
			}$cells = array();
			foreach ( $columns as $key ) {
				if ( str_starts_with( $key, 'field.' ) ) {
					$id = substr( $key, 6 );
					if ( ! in_array( $id, $details['field_ids'], true ) ) {
						return Pcov_Profile::pcov_error();
					}$value  = $details['values'][ $id ] ?? '';
					$cells[] = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
				} else {
					$cells[] = is_array( $row[ $key ] ) ? implode( '|', $row[ $key ] ) : (string) $row[ $key ];
				}
			}$csv .= self::pcov_csv_row( $cells );
		}return array(
			'filename'     => 'portalcove-users.csv',
			'content_type' => 'text/csv; charset=UTF-8',
			'body'         => $csv,
			'total'        => count( $rows ),
		);
	}

	/**
	 * Renders an actual scoped account table and local navigation.
	 *
	 * @since 0.1.0
	 * @param array $actor Current manager.
	 * @param array $query Finite current filters.
	 * @param array $context Current trusted read context.
	 * @param array $view Trusted local destinations and nonce.
	 * @return string|\WP_Error Actual scoped table.
	 */
	public function pcov_render( array $actor, array $query, array $context, array $view ): string|\WP_Error {
		$page = $this->pcov_users( $actor, $query, $context );
		if ( is_wp_error( $page ) ) {
			return $page;
		}if ( ! isset( $view['base_url'] ) || ! is_string( $view['base_url'] ) || ! Pcov_Passwords::pcov_local_url( $view['base_url'] ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_configuration', 503 );
		}foreach ( array( 'base_url', 'create_url', 'edit_url', 'export_url', 'endpoint' ) as $key ) {
			if ( isset( $view[ $key ] ) && ( ! is_string( $view[ $key ] ) || ! Pcov_Passwords::pcov_local_url( $view[ $key ] ) ) ) {
				return Pcov_Profile::pcov_error( 'pcov_profile_configuration', 503 );
			}
		}$create = $this->pcov_profiles->pcov_authorize(
			$actor,
			'pcov_user_create',
			array(
				'kind'     => 'user',
				'id'       => null,
				'type'     => 'user',
				'revision' => null,
			),
			$context
		);
		if ( is_wp_error( $create ) || ! user_can( $actor['user_id'], 'create_users' ) ) {
			unset( $view['create_url'] );
		}$export = $this->pcov_profiles->pcov_authorize(
			$actor,
			'pcov_user_export',
			array(
				'kind'     => 'user',
				'id'       => null,
				'type'     => 'user',
				'revision' => null,
			),
			$context
		);
		if ( is_wp_error( $export ) ) {
			unset( $view['export_url'] );
		} elseif ( isset( $view['export_url'] ) && ( ! is_string( $view['export_ticket'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_.:-]{16,256}$/D', $view['export_ticket'] ) ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_configuration', 503 );
		}$pcov_users_page = $page;
		$pcov_users_view  = $view;
		$pcov_users_query = $this->pcov_query( $query );
		$pcov_users_id    = wp_unique_id( 'pcov-users-' );
		ob_start();
		require dirname( __DIR__, 2 ) . '/public/accounts/users.php';
		$html = ob_get_clean();
		return is_string( $html ) ? $html : Pcov_Profile::pcov_error( 'pcov_profile_renderer_unavailable', 503 );
	}

	/**
	 * Quotes CSV and neutralizes spreadsheet formula prefixes.
	 *
	 * @since 0.1.0
	 * @param array $cells Explicit permitted scalar column values.
	 * @return string One CRLF-terminated record.
	 */
	public static function pcov_csv_row( array $cells ): string {
		$quoted = array();
		foreach ( $cells as $cell ) {
			$value = (string) $cell;
			if ( preg_match( '/^[\s\p{Z}\p{Cf}\x00-\x20\x7f]*[=+@-]/u', $value ) || preg_match( '/^[\t\r\n]/', $value ) ) {
				$value = "'" . $value;
			}$quoted[] = '"' . str_replace( '"', '""', $value ) . '"';
		}return implode( ',', $quoted ) . "\r\n";
	}
}
