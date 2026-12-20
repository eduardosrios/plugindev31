<?php
/**
 * Protected, finite configuration portability.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Projects only supported customer configuration into versioned JSON.
 *
 * @since 0.1.0
 */
final class Pcov_Export {
	/**
	 * Current protected repository.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_repository;
	/**
	 * Current operation policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Actual form validator.
	 *
	 * @since 0.1.0
	 * @var Pcov_Builder
	 */
	private Pcov_Builder $pcov_builder;
	/**
	 * Actual dashboard validator.
	 *
	 * @since 0.1.0
	 * @var Pcov_Navigation
	 */
	private Pcov_Navigation $pcov_navigation;
	/**
	 * Current common settings validator.
	 *
	 * @since 0.1.0
	 * @var Pcov_AdminSettings
	 */
	private Pcov_AdminSettings $pcov_settings;
	/**
	 * Current appearance validator.
	 *
	 * @since 0.1.0
	 * @var Pcov_Appearance
	 */
	private Pcov_Appearance $pcov_appearance;
	/**
	 * Actual optional typed screen preference validator.
	 *
	 * @since 0.1.0
	 * @var Pcov_ScreenPreferences|null
	 */
	private ?Pcov_ScreenPreferences $pcov_preferences;
	/**
	 * Receives actual finite configuration services.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository   $repository Current repository.
	 * @param Pcov_Policy                 $policy Current policy.
	 * @param Pcov_Builder                $builder Actual form builder validator.
	 * @param Pcov_Navigation             $navigation Actual dashboard validator.
	 * @param Pcov_AdminSettings          $settings Actual General validator.
	 * @param Pcov_Appearance             $appearance Actual appearance validator.
	 * @param Pcov_ScreenPreferences|null $preferences Optional actual finite screen validator.
	 */
	public function __construct( Pcov_DefinitionRepository $repository, Pcov_Policy $policy, Pcov_Builder $builder, Pcov_Navigation $navigation, Pcov_AdminSettings $settings, Pcov_Appearance $appearance, ?Pcov_ScreenPreferences $preferences = null ) {
		$this->pcov_repository  = $repository;
		$this->pcov_policy      = $policy;
		$this->pcov_builder     = $builder;
		$this->pcov_navigation  = $navigation;
		$this->pcov_settings    = $settings;
		$this->pcov_appearance  = $appearance;
		$this->pcov_preferences = $preferences;
	}
	/**
	 * Requires a fresh actual owner decision for this finite configuration path.
	 *
	 * @since 0.1.0
	 * @param array  $actor Resolver-issued current actor.
	 * @param string $operation Fixed registered configuration operation.
	 * @return true|\WP_Error Current authority or refusal.
	 */
	public function pcov_authorize( array $actor, string $operation ): true|\WP_Error {
		if ( 'user' !== ( $actor['kind'] ?? null ) || ( $actor['user_id'] ?? 0 ) !== get_current_user_id() || ! current_user_can( 'manage_options' ) || ! current_user_can( 'pcov_manage' ) || ! in_array( $operation, array( 'pcov_configuration_export', 'pcov_configuration_inspect', 'pcov_configuration_import' ), true ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 ); }
		$r = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => 'portability',
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		return is_wp_error( $r ) ? $r : true;
	}
	/**
	 * Exports all or explicitly selected supported records without internal identities.
	 *
	 * @since 0.1.0
	 * @param array $actor Resolver-issued current actor.
	 * @param array $selection Settings groups and per-kind all or positive ID lists.
	 * @return array|\WP_Error Versioned safe document or refusal.
	 */
	public function pcov_export( array $actor, array $selection ): array|\WP_Error {
		$check = $this->pcov_authorize( $actor, 'pcov_configuration_export' );
		if ( is_wp_error( $check ) ) {
			return $check;}
		if ( array_diff( array_keys( $selection ), array( 'settings', 'definitions' ) ) || ! is_array( $selection['settings'] ?? array() ) || ! array_is_list( $selection['settings'] ?? array() ) || ! is_array( $selection['definitions'] ?? array() ) ) {
			return self::pcov_error( 'pcov_portability_selection', 400 );}
		$entries         = array();
		$selected_groups = array();
		foreach ( $selection['settings'] ?? array() as $group ) {
			if ( ! in_array( $group, array( 'general', 'appearance' ), true ) ) {
				return self::pcov_error( 'pcov_portability_selection', 400 );
			} if ( isset( $selected_groups[ $group ] ) ) {
				return self::pcov_error( 'pcov_portability_duplicate', 422 ); }
			$selected_groups[ $group ] = true;
			$snapshot                  = $this->pcov_repository->pcov_get_settings( $group );
			if ( is_wp_error( $snapshot ) ) {
				return $snapshot;
			}$keys     = 'general' === $group ? Pcov_AdminSettings::pcov_defaults( 'general' ) : Pcov_Appearance::pcov_defaults();
			$data      = array_intersect_key( $snapshot['values'], $keys );
			$data      = array_replace( $keys, $data );
			$validated = $this->pcov_validate( 'settings', $group, $data );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}$entries[] = array(
				'kind'  => 'settings',
				'key'   => $group,
				'state' => null,
				'data'  => $validated,
			);}
		foreach ( $selection['definitions'] ?? array() as $kind => $ids ) {
			if ( ! in_array( $kind, array( 'form', 'dashboard', 'field_set' ), true ) || ( 'all' !== $ids && ( ! $this->pcov_ids( $ids ) || ! $ids ) ) ) {
				return self::pcov_error( 'pcov_portability_selection', 400 );
			} $records = $this->pcov_records( $actor, $kind );
			if ( is_wp_error( $records ) ) {
				return $records;
			} $found = array();
			foreach ( $records as $record ) {
				if ( 'all' !== $ids && ! in_array( $record['id'], $ids, true ) ) {
					continue;
				}$found[] = $record['id'];
				if ( ! in_array( $record['state'], array( 'draft', 'enabled', 'disabled' ), true ) ) {
					return self::pcov_error( 'pcov_portability_schema', 422 ); }
				$validated = $this->pcov_validate( $kind, '', $record['payload'], $record['payload'] );
				if ( is_wp_error( $validated ) ) {
					return $validated;
				}$entries[] = array(
					'kind'  => $kind,
					'key'   => 'dashboard' === $kind ? $validated['title'] : $validated['alias'],
					'state' => $record['state'],
					'data'  => $validated,
				);
			}if ( 'all' !== $ids && array_diff( $ids, $found ) ) {
				return self::pcov_error( 'pcov_portability_missing', 404 );}
		}
		if ( ! $entries || count( $entries ) > 100 ) {
			return self::pcov_error( 'pcov_portability_limit', 422 );
		}
		$document = array(
			'format'  => 'portalcove.configuration',
			'version' => 1,
			'entries' => $entries,
		);
		if ( strlen( (string) wp_json_encode( $document, JSON_PRETTY_PRINT ) ) > 120000 ) {
			return self::pcov_error( 'pcov_portability_limit', 413 ); }
		return $document;
	}
	/**
	 * Returns all currently scoped configuration records before selecting conflicts.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current issued actor.
	 * @param string $kind Exact supported definition kind.
	 * @return array|\WP_Error Complete bounded collection or explicit size refusal.
	 */
	public function pcov_records( array $actor, string $kind ): array|\WP_Error {
		if ( ! in_array( $kind, array( 'form', 'dashboard', 'field_set' ), true ) ) {
			return self::pcov_error( 'pcov_portability_selection', 400 );
		}$scope = $this->pcov_policy->pcov_scope(
			$actor,
			'pcov_definition_read',
			array(
				'kind' => 'definition',
				'type' => $kind,
			),
			array()
		);
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}$records = array();
		$page     = 1;
		do {
			$r = $this->pcov_repository->pcov_list_definitions(
				$kind,
				$scope,
				array(
					'page'     => $page,
					'per_page' => 100,
				)
			);
			if ( is_wp_error( $r ) ) {
				return $r;
			}if ( $r['total'] > 1000 ) {
				return self::pcov_error( 'pcov_portability_limit', 422 );
			}$records  = array_merge( $records, $r['items'] );
			$retrieved = count( $records );
			++$page;
		} while ( $retrieved < $r['total'] && $r['items'] );
		return $records;
	}
	/**
	 * Validates current typed configuration using its real domain compiler.
	 *
	 * @since 0.1.0
	 * @param string $kind Exact supported item kind.
	 * @param string $key Settings group when applicable.
	 * @param array  $data Candidate safe configuration.
	 * @param array  $previous Current trusted payload; default empty.
	 * @return array|\WP_Error Validated payload or refusal.
	 */
	public function pcov_validate( string $kind, string $key, array $data, array $previous = array() ): array|\WP_Error {
		if ( ! $this->pcov_nonsecret( $data ) ) {
			return self::pcov_error( 'pcov_portability_private_value', 422 ); }
		if ( 'settings' === $kind ) {
			return match ( $key ) {
				'general'=>$this->pcov_settings->pcov_validate( 'general', $data ), 'appearance'=>$this->pcov_appearance->pcov_validate( $data ), default=>self::pcov_error( 'pcov_portability_selection', 422 )};
		}
		if ( 'form' === $kind ) {
			$validated_form = $this->pcov_builder->pcov_validate( $data, $previous );
			if ( is_wp_error( $validated_form ) ) {
				return $validated_form; }
			$bindings = $this->pcov_bindings( $validated_form['schema'] );
			return is_wp_error( $bindings ) ? $bindings : $validated_form;
		}
		if ( 'dashboard' === $kind ) {
			$r = $this->pcov_navigation->pcov_validate( $data, $previous );
			if ( is_wp_error( $r ) ) {
				return $r;
			}foreach ( $r['panels'] as $panel ) {
				if ( in_array( $panel['destination']['type'], array( 'local_page', 'internal' ), true ) ) {
					$page = get_post( $panel['destination']['page_id'] );
					if ( ! $page instanceof \WP_Post || 'page' !== $page->post_type || 'publish' !== $page->post_status || '' !== $page->post_password || ! current_user_can( 'edit_post', $page->ID ) ) {
						return self::pcov_error( 'pcov_portability_location', 422 );
					}
				}
			}if ( isset( $r['screen_defaults'] ) && ( $previous['screen_defaults'] ?? array() ) !== $r['screen_defaults'] ) {
				if ( null === $this->pcov_preferences ) {
					return self::pcov_error( 'pcov_portability_preferences_unavailable', 503 ); }
				foreach ( $r['screen_defaults'] as $screen => $values ) {
					if ( ! is_string( $screen ) || ! is_array( $values ) ) {
						return self::pcov_error( 'pcov_portability_preferences', 422 );
					} $validated_preferences = $this->pcov_preferences->pcov_validate( $screen, $values );
					if ( is_wp_error( $validated_preferences ) ) {
						return $validated_preferences;
					} $r['screen_defaults'][ $screen ] = $validated_preferences; }
			}return $r;}
		if ( 'field_set' !== $kind || array_diff( array_keys( $data ), array( 'name', 'alias', 'target', 'schema', 'locations' ) ) || ! is_array( $data['target'] ?? null ) || ! is_array( $data['schema'] ?? null ) || ! is_array( $data['locations'] ?? null ) || ! array_is_list( $data['locations'] ) || count( $data['locations'] ) > 100 ) {
			return self::pcov_error( 'pcov_portability_schema', 422 );}
		$check = $this->pcov_builder->pcov_validate(
			array(
				'name'        => $data['name'] ?? null,
				'alias'       => $data['alias'] ?? null,
				'description' => '',
				'target'      => $data['target'],
				'schema'      => $data['schema'],
				'workflow'    => array(),
			)
		);
		if ( is_wp_error( $check ) ) {
			return $check;}
		foreach ( $data['locations'] as $location ) {
			if ( ! is_array( $location ) || array_diff( array_keys( $location ), array( 'kind', 'key' ) ) || ! is_string( $location['key'] ?? null ) ) {
				return self::pcov_error( 'pcov_portability_location', 422 );
			}if ( 'post_type' === ( $location['kind'] ?? null ) ) {
				$type = get_post_type_object( $location['key'] );
				if ( ! $type || str_starts_with( $location['key'], 'pcov_' ) || ! current_user_can( $type->cap->edit_posts ) || 'post' !== $data['target']['kind'] || $data['target']['type'] !== $location['key'] ) {
					return self::pcov_error( 'pcov_portability_location', 403 );
				}
			} elseif ( 'menu' === ( $location['kind'] ?? null ) ) {
				if ( ! current_user_can( 'edit_theme_options' ) || ! array_key_exists( $location['key'], get_registered_nav_menus() ) ) {
					return self::pcov_error( 'pcov_portability_location', 403 );
				}
			} else {
				return self::pcov_error( 'pcov_portability_location', 422 );}
		}
		$data['name']   = $check['name'];
		$data['schema'] = $check['schema'];
		$bindings       = $this->pcov_bindings( $data['schema'] );
		if ( is_wp_error( $bindings ) ) {
			return $bindings; }
		return $data;
	}
	/**
	 * Reads an exact current safe item for CAS preparation.
	 *
	 * @since 0.1.0
	 * @param string     $kind Supported item kind.
	 * @param int|string $id Current ID or settings group.
	 * @return array|null|\WP_Error Current snapshot.
	 */
	public function pcov_current( string $kind, int|string $id ): array|null|\WP_Error {
		return 'settings' === $kind && is_string( $id ) ? $this->pcov_repository->pcov_get_settings( $id ) : ( is_int( $id ) ? $this->pcov_repository->pcov_get_definition( $kind, $id ) : self::pcov_error( 'pcov_portability_schema', 422 ) );}
	/**
	 * Saves only already validated safe configuration through the real CAS primitive.
	 *
	 * @since 0.1.0
	 * @param array    $actor Current issued actor.
	 * @param array    $entry Validated selected document entry.
	 * @param int|null $id Existing definition ID, or null on creation.
	 * @param int|null $revision Exact expected revision.
	 * @return array|\WP_Error Actual persisted snapshot or refusal.
	 */
	public function pcov_write( array $actor, array $entry, ?int $id, ?int $revision ): array|\WP_Error {
		$target   = array(
			'kind'     => 'definition',
			'type'     => 'settings' === $entry['kind'] ? $entry['key'] : $entry['kind'],
			'id'       => $id,
			'revision' => $revision,
		);
		$decision = $this->pcov_policy->pcov_decide( $actor, 'settings' === $entry['kind'] ? 'pcov_settings_save' : 'pcov_definition_save', $target, array() );
		if ( is_wp_error( $decision ) ) {
			return $decision;}
		return 'settings' === $entry['kind'] ? $this->pcov_repository->pcov_cas_settings( $entry['key'], array( 'values' => $entry['data'] ), $revision ?? 0 ) : $this->pcov_repository->pcov_cas_definition(
			array(
				'kind'           => $entry['kind'],
				'id'             => $id,
				'revision'       => $revision,
				'schema_version' => 1,
				'state'          => $entry['state'],
				'payload'        => $entry['data'],
			),
			$revision
		);
	}
	/**
	 * Builds actual authorized saved choices for the existing admin frame.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued owner actor.
	 * @return array|\WP_Error Fresh scoped view and native browser nonces.
	 */
	public function pcov_view( array $actor ): array|\WP_Error {
		$check = $this->pcov_authorize( $actor, 'pcov_configuration_export' );
		if ( is_wp_error( $check ) ) {
			return $check;
		}$definitions = array();
		$clones       = array();
		foreach ( array( 'form', 'dashboard', 'field_set' ) as $kind ) {
			$records = $this->pcov_records( $actor, $kind );
			if ( is_wp_error( $records ) ) {
				return $records;
			}$definitions[ $kind ] = array();
			foreach ( $records as $record ) {
				$name                   = 'dashboard' === $kind ? $record['payload']['title'] ?? '' : $record['payload']['name'] ?? '';
				$definitions[ $kind ][] = array(
					'id'   => $record['id'],
					'name' => $name,
				);
				if ( 'dashboard' !== $kind ) {
					foreach ( $record['payload']['schema']['fields'] ?? array() as $field ) {
						if ( in_array( $field['binding']['kind'] ?? null, array( 'none', 'post_meta', 'user_meta', 'term_meta' ), true ) ) {
							$clones[] = array(
								'kind'     => $kind,
								'id'       => $record['id'],
								'revision' => $record['revision'],
								'field_id' => $field['id'],
								'label'    => $name . ' — ' . $field['label'],
							);}
					}
				}
			}
		}
		$locations = array();
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			if ( ! str_starts_with( $type->name, 'pcov_' ) && ! in_array( $type->name, array( 'attachment', 'revision', 'nav_menu_item' ), true ) && current_user_can( $type->cap->edit_posts ) ) {
				$locations[] = array(
					'kind'  => 'post_type',
					'key'   => $type->name,
					'label' => $type->label,
				);
			}
		}if ( current_user_can( 'edit_theme_options' ) ) {
			foreach ( get_registered_nav_menus() as $key => $label ) {
				$locations[] = array(
					'kind'  => 'menu',
					'key'   => $key,
					'label' => $label,
				);}
		}
		wp_enqueue_script( 'pcov-portability', PCOV_URL . 'assets/js/pcov-portability.js', array( 'wp-i18n' ), PCOV_VERSION, true );
		wp_set_script_translations( 'pcov-portability', 'portalcove', PCOV_PATH . 'languages' );
		return array(
			'definitions'        => $definitions,
			'clone_fields'       => $clones,
			'locations'          => $locations,
			'nonce'              => wp_create_nonce( 'wp_rest' ),
			'confirmation_nonce' => wp_create_nonce( 'pcov_configuration_import' ),
			'base_url'           => rest_url( 'portalcove/v1/portability/' ),
		);
	}
	/**
	 * Refuses plugin-owned admission and private metadata bindings in imported schemas.
	 *
	 * @since 0.1.0
	 * @param array $schema Current typed field schema.
	 * @return true|\WP_Error Safe bindings or explicit privileged-field refusal.
	 */
	private function pcov_bindings( array $schema ): true|\WP_Error {
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $schema );
		if ( is_wp_error( $compiled ) ) {
			return $compiled; }
		foreach ( $compiled['fields'] as $field ) {
			if ( in_array( $field['binding']['kind'], array( 'post_meta', 'user_meta', 'term_meta' ), true ) && str_starts_with( $field['binding']['key'], 'pcov_' ) ) {
				return self::pcov_error( 'pcov_portability_privileged_field', 422 ); }
		}
		return true;
	}
	/**
	 * Refuses actual credential values while retaining password-field configuration.
	 *
	 * @since 0.1.0
	 * @param array $data Typed configuration subtree.
	 * @return bool Whether no reserved credential property carries a value.
	 */
	private function pcov_nonsecret( array $data ): bool {
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				if ( ! $this->pcov_nonsecret( $value ) ) {
					return false; }
			} elseif ( is_string( $key ) && in_array( $key, array( 'password', 'user_pass', 'secret', 'access_token', 'refresh_token', 'api_key', 'client_secret', 'license_key', 'smtp_password', 'smtp_username' ), true ) && null !== $value && '' !== $value ) {
				return false; }
		}
		return true;
	}
	/**
	 * Checks bounded positive record selections without coercion.
	 *
	 * @since 0.1.0
	 * @param mixed $ids Candidate selection.
	 * @return bool Whether every ID is unique and positive.
	 */
	private function pcov_ids( mixed $ids ): bool {
		if ( ! is_array( $ids ) || ! array_is_list( $ids ) || count( $ids ) > 100 || count( $ids ) !== count( array_unique( $ids, SORT_REGULAR ) ) ) {
			return false;
		}foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || $id < 1 || $id > min( PHP_INT_MAX, 9007199254740991 ) ) {
				return false;
			}
		}return true;}
	/**
	 * Builds a safe actionable error without reflecting imported values.
	 *
	 * @since 0.1.0
	 * @param string $code Stable machine code.
	 * @param int    $status Actual failure status.
	 * @return \WP_Error Safe refusal.
	 */
	public static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			'pcov_portability_limit' === $code ? __( 'Choose fewer configurations or a JSON file no larger than 120 KB (120,000 bytes).', 'portalcove' ) : __( 'Configuration was not applied. Check the file and selected locations, or inspect again after a conflict.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);}
}
