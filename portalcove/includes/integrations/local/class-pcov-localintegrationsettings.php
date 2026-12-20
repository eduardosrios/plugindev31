<?php
/**
 * Owner controls for four selected installed-plugin field integrations.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Reuses adapter validation and saves only one named integration value.
 *
 * @since 0.1.0
 */
final class Pcov_LocalIntegrationSettings {
	/**
	 * Protected configuration and saved definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Actual request actors.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current common policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current trusted form loader.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Fixed adapter instances selected only by this service.
	 *
	 * @var array
	 */
	private array $pcov_adapters;
	/**
	 * Binds the existing shared services and selected actual adapters.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Protected repository.
	 * @param Pcov_ActorResolver        $actors Same actual actor resolver.
	 * @param Pcov_Policy               $policy Current common policy.
	 * @param Pcov_FormService          $forms Actual form loader.
	 * @param Pcov_Acf                  $acf Existing ACF adapter.
	 * @param Pcov_Events               $events Existing event adapter.
	 * @param Pcov_BuddyPress           $buddypress Existing xProfile adapter.
	 * @param Pcov_Yoast                $yoast Existing SEO adapter.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_FormService $forms, Pcov_Acf $acf, Pcov_Events $events, Pcov_BuddyPress $buddypress, Pcov_Yoast $yoast ) {
		$this->pcov_definitions = $definitions;
		$this->pcov_actors      = $actors;
		$this->pcov_policy      = $policy;
		$this->pcov_forms       = $forms;
		$this->pcov_adapters    = array(
			'acf'        => $acf,
			'events'     => $events,
			'buddypress' => $buddypress,
			'yoast'      => $yoast,
		);
	}
	/**
	 * Lists only these deliberate local integrations.
	 *
	 * @since 0.1.0
	 * @return array Fixed customer labels.
	 */
	public static function pcov_labels(): array {
		return array(
			'acf'        => __( 'ACF', 'portalcove' ),
			'events'     => __( 'The Events Calendar', 'portalcove' ),
			'buddypress' => __( 'BuddyPress profile fields', 'portalcove' ),
			'yoast'      => __( 'Yoast SEO', 'portalcove' ),
		);
	}
	/**
	 * Opens safe selections and current value-free native/form catalogs.
	 *
	 * @since 0.1.0
	 * @param string $key One selected integration.
	 * @return array|\WP_Error Safe owner view or refusal.
	 */
	public function pcov_load( string $key ): array|\WP_Error {
		$actor = $this->pcov_authorize( $key, 'pcov_settings_read', null );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$snapshot = $this->pcov_definitions->pcov_get_settings( 'integrations' );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot; }
		$config = $this->pcov_config(
			$key,
			$snapshot['values'][ $key ] ?? array(
				'enabled'  => false,
				'mappings' => array(),
			)
		);
		if ( is_wp_error( $config ) ) {
			return $config; }
		$status  = $this->pcov_adapters[ $key ]->pcov_status();
		$catalog = $this->pcov_native_catalog( $key, $actor, $status );
		if ( is_wp_error( $catalog ) ) {
			return $catalog; }
		$warnings = array();
		$fields   = $this->pcov_fields( $key, $actor, $catalog, $warnings );
		if ( is_wp_error( $fields ) ) {
			return $fields; }
		if ( ! $status['available'] ) {
			$warnings[] = __( 'This installed-plugin connection is unavailable. Install and activate a supported dependency before enabling it. You can still switch it off or remove saved connections.', 'portalcove' ); }
		foreach ( $config['mappings'] as $mapping ) {
			$slot = $mapping['form_id'] . ':' . $mapping['field_id'];
			if ( ! isset( $fields[ $slot ] ) || ! $fields[ $slot ]['eligible'] || ( isset( $mapping['definition_hash'] ) && ( $fields[ $slot ]['definition_hash'] ?? null ) !== $mapping['definition_hash'] ) ) {
				$warnings[] = __( 'A saved connection changed or is unavailable. Remove it or reconnect its current saved form field before enabling.', 'portalcove' );
				break;
			}
		}
		return array(
			'key'      => $key,
			'label'    => self::pcov_labels()[ $key ],
			'revision' => $snapshot['revision'],
			'config'   => $config,
			'status'   => $status,
			'fields'   => array_values( $fields ),
			'catalog'  => $this->pcov_choices( $key, $catalog ),
			'warnings' => $warnings,
			'nonce'    => wp_create_nonce( 'pcov_local_integration_' . $key ),
		);
	}
	/**
	 * Rebuilds mappings from current facts and performs one named CAS write.
	 *
	 * @since 0.1.0
	 * @param string $key Fixed integration key.
	 * @param array  $input Exact typed enabled/mappings scope.
	 * @param int    $revision Expected integrations revision.
	 * @param string $nonce Current dedicated action nonce.
	 * @return array|\WP_Error Reopened view or refusal.
	 */
	public function pcov_save( string $key, array $input, int $revision, string $nonce ): array|\WP_Error {
		if ( ! isset( self::pcov_labels()[ $key ] ) || ! wp_verify_nonce( $nonce, 'pcov_local_integration_' . $key ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 ); }
		$actor = $this->pcov_authorize( $key, 'pcov_settings_save', $revision );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		if ( $revision < 0 || array_diff( array_keys( $input ), array( 'enabled', 'mappings' ) ) || ! is_bool( $input['enabled'] ?? null ) || ! is_array( $input['mappings'] ?? null ) || ! array_is_list( $input['mappings'] ) || count( $input['mappings'] ) > 200 ) {
			return self::pcov_error( 'pcov_local_mapping_invalid', 422 ); }
		$snapshot = $this->pcov_definitions->pcov_get_settings( 'integrations' );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot; }
		if ( $snapshot['revision'] !== $revision ) {
			return self::pcov_error( 'pcov_revision_conflict', 409 ); }
		$previous = $this->pcov_config(
			$key,
			$snapshot['values'][ $key ] ?? array(
				'enabled'  => false,
				'mappings' => array(),
			)
		);
		if ( is_wp_error( $previous ) ) {
			return $previous; }
		$status = $this->pcov_adapters[ $key ]->pcov_status();
		if ( $input['enabled'] && ! $status['available'] ) {
			return self::pcov_error( 'pcov_local_dependency_unavailable', 503 ); }
		$catalog = $this->pcov_native_catalog( $key, $actor, $status );
		if ( is_wp_error( $catalog ) ) {
			return $catalog; }
		$mappings = array();
		foreach ( $input['mappings'] as $selection ) {
			if ( ! is_array( $selection ) || array_diff( array_keys( $selection ), array( 'form_id', 'form_revision', 'field_id', 'native_key', 'definition_hash' ) ) || ! is_int( $selection['form_id'] ?? null ) || $selection['form_id'] < 1 || ! is_int( $selection['form_revision'] ?? null ) || $selection['form_revision'] < 1 || ! is_string( $selection['field_id'] ?? null ) || ! is_string( $selection['native_key'] ?? null ) || ! array_key_exists( 'definition_hash', $selection ) || ( null !== $selection['definition_hash'] && ( ! is_string( $selection['definition_hash'] ) || ! preg_match( '/\A[a-f0-9]{64}\z/D', $selection['definition_hash'] ) ) ) ) {
				return self::pcov_error( 'pcov_local_mapping_invalid', 422 ); }
			$old = $this->pcov_previous( $key, $previous['mappings'], $selection );
			if ( ! $input['enabled'] && null !== $old ) {
				$mappings[] = $old;
				continue;
			}
			if ( ! $status['available'] ) {
				return self::pcov_error( 'pcov_local_dependency_unavailable', 503 ); }
			$row = $this->pcov_field( $key, $actor, $selection['form_id'], $selection['form_revision'], $selection['field_id'], $catalog );
			if ( is_wp_error( $row ) ) {
				return $row; }
			if ( ! $row['eligible'] || $row['native_key'] !== $selection['native_key'] || ( $row['definition_hash'] ?? null ) !== $selection['definition_hash'] ) {
				return self::pcov_error( 'pcov_local_mapping_changed', 409 ); }
			$mapping = array(
				'form_id'  => $row['form_id'],
				'field_id' => $row['field_id'],
			);
			if ( 'acf' === $key ) {
				$mapping['acf_key']         = $row['native_key'];
				$mapping['definition_hash'] = $row['definition_hash']; } elseif ( 'buddypress' === $key ) {
				$mapping['xprofile_id']     = (int) $row['native_key'];
				$mapping['definition_hash'] = $row['definition_hash']; } else {
					$mapping['key'] = $row['native_key']; }
				$mappings[] = $mapping;
		}
		$config = $this->pcov_config(
			$key,
			array(
				'enabled'  => $input['enabled'],
				'mappings' => $mappings,
			)
		);
		if ( is_wp_error( $config ) ) {
			return $config; }
		// A final authority read precedes the repository's atomic revision check.
		$actor = $this->pcov_authorize( $key, 'pcov_settings_save', $revision );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$saved = $this->pcov_definitions->pcov_cas_settings( 'integrations', array( 'values' => array( $key => $config ) ), $revision );
		if ( is_wp_error( $saved ) ) {
			return $saved; }
		return $this->pcov_load( $key );
	}
	/**
	 * Renders the selected controls inside the existing owner settings frame.
	 *
	 * @since 0.1.0
	 * @param string $key Selected integration.
	 * @param string $endpoint Trusted actual local REST destination.
	 * @return string|\WP_Error Owner HTML or refusal.
	 */
	public function pcov_render( string $key, string $endpoint ): string|\WP_Error {
		if ( ! Pcov_Passwords::pcov_local_url( $endpoint ) ) {
			return self::pcov_error( 'pcov_local_configuration', 503 ); }
		$pcov_model = $this->pcov_load( $key );
		if ( is_wp_error( $pcov_model ) ) {
			return $pcov_model; }
		$pcov_endpoint = $endpoint;
		wp_enqueue_script( 'pcov-local-integrations', PCOV_URL . 'assets/js/pcov-local-integrations.js', array(), PCOV_VERSION, true );
		ob_start();
		require dirname( __DIR__, 3 ) . '/admin/local-integrations.php';
		$html = ob_get_clean();
		return is_string( $html ) ? $html : self::pcov_error( 'pcov_local_configuration', 503 );
	}
	/**
	 * Delegates the sole structural normalization to the existing adapter.
	 *
	 * @since 0.1.0
	 * @param string $key Fixed integration key.
	 * @param mixed  $config Saved or reconstructed configuration.
	 * @return array|\WP_Error Valid finite adapter configuration.
	 */
	private function pcov_config( string $key, mixed $config ): array|\WP_Error {
		return is_array( $config ) ? $this->pcov_adapters[ $key ]::pcov_validate_config( $config ) : self::pcov_error( 'pcov_storage_corrupt', 503 );
	}
	/**
	 * Reads only catalog facts from the actual local adapter.
	 *
	 * @since 0.1.0
	 * @param string $key Selected integration.
	 * @param array  $actor Current owner actor.
	 * @param array  $status Current dependency status.
	 * @return array|\WP_Error Value-free current native definitions.
	 */
	private function pcov_native_catalog( string $key, array $actor, array $status ): array|\WP_Error {
		return $status['available'] && in_array( $key, array( 'acf', 'buddypress' ), true ) ? $this->pcov_adapters[ $key ]->pcov_catalog( $actor ) : array();
	}
	/**
	 * Supplies value-free native keys needed for a first Builder connection.
	 *
	 * @since 0.1.0
	 * @param string $key Fixed integration.
	 * @param array  $catalog Current adapter-native definitions.
	 * @return array Read-only supported native keys and compatibility facts.
	 */
	private function pcov_choices( string $key, array $catalog ): array {
		$choices = array();
		if ( in_array( $key, array( 'acf', 'buddypress' ), true ) ) {
			foreach ( $catalog as $native ) {
				$choices[] = array(
					'native_key'        => 'acf' === $key ? $native['acf_key'] : (string) $native['xprofile_id'],
					'label'             => $native['group'] . ' — ' . $native['label'],
					'type'              => $native['type'],
					'compatible_types'  => 'acf' === $key ? Pcov_AcfValues::pcov_types()[ $native['type'] ] : $native['compatible_types'],
					'visibility'        => 'buddypress' === $key ? $this->pcov_visibility_label( $native['default_visibility'] ) : null,
					'custom_visibility' => 'buddypress' === $key ? 'allowed' === $native['allow_custom_visibility'] : null,
					'choices'           => $native['choices'] ?? array(),
				);
			}
			return $choices;
		}
		$groups = 'events' === $key ? Pcov_Events::pcov_fields() : array( 'post' => Pcov_Yoast::pcov_fields() );
		foreach ( $groups as $target => $fields ) {
			foreach ( $fields as $native_key => $types ) {
				$choices[] = array(
					'native_key'        => $native_key,
					'label'             => $this->pcov_key_label( $native_key ),
					'type'              => $target,
					'compatible_types'  => $types,
					'visibility'        => null,
					'custom_visibility' => null,
					'choices'           => array(),
				);
			}
		}
		return $choices;
	}

	/**
	 * Traverses every available definition page under the current owner scope.
	 *
	 * @since 0.1.0
	 * @param string $key Selected integration.
	 * @param array  $actor Current owner actor.
	 * @param array  $catalog Current adapter catalog.
	 * @param array  $warnings Value-free warnings for malformed selected forms.
	 * @return array|\WP_Error Saved eligible fields keyed by stable form/field slot.
	 */
	private function pcov_fields( string $key, array $actor, array $catalog, array &$warnings ): array|\WP_Error {
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_definition_read',
			array(
				'kind'     => 'definition',
				'type'     => 'form',
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$rows = array();
		$page = 1;
		do {
			$batch = $this->pcov_definitions->pcov_list_definitions(
				'form',
				$decision['scope'],
				array(
					'page'     => $page,
					'per_page' => 100,
				)
			);
			if ( is_wp_error( $batch ) ) {
				return $batch; }
			foreach ( $batch['items'] as $definition ) {
				if ( 'enabled' !== $definition['state'] ) {
					continue; }
				$declared = $definition['payload']['schema']['fields'] ?? array();
				$selected = false;
				foreach ( is_array( $declared ) ? $declared : array() as $field ) {
					if ( is_array( $field ) && is_array( $field['binding'] ?? null ) && 'adapter' === ( $field['binding']['kind'] ?? null ) && ( $field['binding']['adapter'] ?? null ) === 'pcov_' . $key ) {
						$selected = true;
						break;
					}
				}
				if ( ! $selected ) {
					continue;
				}
				$current = $this->pcov_definitions->pcov_get_definition( 'form', $definition['id'] );
				if ( is_wp_error( $current ) ) {
					return $current;
				}
				if ( ! is_array( $current ) || 'form' !== ( $current['kind'] ?? null ) || ( $current['id'] ?? null ) !== $definition['id'] || 1 !== ( $current['schema_version'] ?? null ) || ! is_array( $current['payload'] ?? null ) ) {
					return self::pcov_error( 'pcov_storage_corrupt', 503 );
				}
				if ( ( $current['revision'] ?? null ) !== $definition['revision'] || 'enabled' !== ( $current['state'] ?? null ) ) {
					return self::pcov_error( 'pcov_revision_conflict', 409 );
				}
				$allowed = $this->pcov_policy->pcov_decide(
					$actor,
					'pcov_definition_read',
					array(
						'kind'     => 'definition',
						'type'     => 'form',
						'id'       => $current['id'],
						'revision' => $current['revision'],
					),
					array()
				);
				if ( is_wp_error( $allowed ) ) {
					return $allowed;
				}
				$payload  = $current['payload'];
				$usable   = is_array( $payload['schema'] ?? null ) && is_array( $payload['target'] ?? null ) && is_string( $payload['target']['kind'] ?? null ) && array_key_exists( 'type', $payload['target'] ) && ( null === $payload['target']['type'] || is_string( $payload['target']['type'] ) ) && is_array( $payload['workflow'] ?? null );
				$compiled = $usable ? ( new Pcov_FormSchema() )->pcov_compile( $payload['schema'] ) : null;
				if ( ! $usable || is_wp_error( $compiled ) ) {
					/* translators: %d: saved form ID. */
					$warnings[] = sprintf( __( 'Form %d cannot provide field connections until its configuration is corrected.', 'portalcove' ), $current['id'] );
					continue;
				}
				$form = $this->pcov_forms->pcov_load( $current['id'], $current['revision'] );
				if ( is_wp_error( $form ) ) {
					return $form;
				}
				foreach ( $compiled['roots'] as $id ) {
					$field = $compiled['fields'][ $id ];
					if ( 'adapter' !== $field['binding']['kind'] || ( $field['binding']['adapter'] ?? null ) !== 'pcov_' . $key ) {
						continue; }
					$row = $this->pcov_field( $key, $actor, $form['form_id'], $form['revision'], $id, $catalog );
					if ( is_wp_error( $row ) ) {
						return $row; }
					$row['form_label']                    = $definition['payload']['name'] ?? __( 'Form', 'portalcove' ) . ' ' . $definition['id'];
					$rows[ $form['form_id'] . ':' . $id ] = $row;
				}
			}
			++$page;
		} while ( ( $page - 1 ) * 100 < $batch['total'] );
		return $rows;
	}
	/**
	 * Rechecks one actual enabled root and its fixed native binding.
	 *
	 * @since 0.1.0
	 * @param string $key Selected integration.
	 * @param array  $actor Current owner.
	 * @param int    $id Actual saved form ID.
	 * @param int    $revision Expected saved form revision.
	 * @param string $field_id Actual saved root field ID.
	 * @param array  $catalog Actual current native catalog.
	 * @return array|\WP_Error Current value-free connection descriptor.
	 */
	private function pcov_field( string $key, array $actor, int $id, int $revision, string $field_id, array $catalog ): array|\WP_Error {
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_definition_read',
			array(
				'kind'     => 'definition',
				'type'     => 'form',
				'id'       => $id,
				'revision' => $revision,
			),
			array()
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$form = $this->pcov_forms->pcov_load( $id, $revision );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled; }
		$field = $compiled['fields'][ $field_id ] ?? null;
		if ( 'enabled' !== $form['status'] || ! is_array( $field ) || ! in_array( $field_id, $compiled['roots'], true ) || 'adapter' !== $field['binding']['kind'] || ( $field['binding']['adapter'] ?? null ) !== 'pcov_' . $key || Pcov_FieldTypes::pcov_secret( $field ) ) {
			return self::pcov_error( 'pcov_local_mapping_changed', 409 ); }
		$native_key = $field['binding']['key'];
		$row        = array(
			'form_id'       => $id,
			'form_revision' => $form['revision'],
			'form_label'    => __( 'Form', 'portalcove' ) . ' ' . $id,
			'field_id'      => $field_id,
			'field_label'   => $field['label'],
			'field_type'    => $field['type'],
			'target'        => $form['target'],
			'native_key'    => $native_key,
			'native_label'  => $native_key,
			'native_type'   => '',
			'summary'       => '',
			'eligible'      => false,
		);
		if ( in_array( $key, array( 'events', 'yoast' ), true ) ) {
			$row['eligible']     = true === $this->pcov_adapters[ $key ]::pcov_field_configuration( $field, $form['target'] );
			$row['native_label'] = $this->pcov_key_label( $native_key );
		} else {
			foreach ( $catalog as $native ) {
				$match = 'acf' === $key ? ( $native['acf_key'] === $native_key ) : ( (string) $native['xprofile_id'] === $native_key );
				if ( ! $match ) {
					continue; }
				$row['native_label']    = $native['group'] . ' — ' . $native['label'];
				$row['native_type']     = $native['type'];
				$row['definition_hash'] = $native['definition_hash'];
				if ( 'acf' === $key ) {
					$actual        = acf_get_field( $native_key );
					$group         = is_array( $actual ) ? acf_get_field_group( $actual['parent'] ) : false;
					$target_exists = match ( $form['target']['kind'] ) {
						'post' => post_type_exists( $form['target']['type'] ),
						'user' => 'user' === $form['target']['type'],
						'term' => taxonomy_exists( $form['target']['type'] ),
						default => false,
					};
					$row['eligible'] = is_array( $actual ) && is_array( $group ) && $target_exists && Pcov_AcfValues::pcov_compatible( $actual, $field );
					$row['summary']  = __( 'Native field-group location rules are checked again for each actual record.', 'portalcove' );
					if ( is_array( $actual ) && 'taxonomy' === $actual['type'] && ( 'post' !== $form['target']['kind'] || ! taxonomy_exists( $actual['taxonomy'] ) || ! is_object_in_taxonomy( $form['target']['type'], $actual['taxonomy'] ) ) ) {
						$row['eligible'] = false; }
				} else {
					$row['eligible'] = 'user' === $form['target']['kind'] && 'user' === $form['target']['type'] && in_array( $field['type'], $native['compatible_types'], true );
					$row['summary']  = sprintf( /* translators: 1: native visibility; 2: whether native custom visibility is allowed. */ __( 'Visibility: %1$s. Custom visibility: %2$s.', 'portalcove' ), $this->pcov_visibility_label( $native['default_visibility'] ), 'allowed' === $native['allow_custom_visibility'] ? __( 'Allowed', 'portalcove' ) : __( 'Fixed', 'portalcove' ) );
					$row['choices']  = $native['choices'];
				}
				break;
			}
		}
		return $row;
	}
	/**
	 * Preserves only an exactly matching prior mapping while switching off.
	 *
	 * @since 0.1.0
	 * @param string $key Selected integration.
	 * @param array  $previous Valid prior mappings.
	 * @param array  $selection Typed browser selection.
	 * @return array|null Existing exact mapping or null.
	 */
	private function pcov_previous( string $key, array $previous, array $selection ): ?array {
		foreach ( $previous as $mapping ) {
			$native = 'acf' === $key ? $mapping['acf_key'] : ( 'buddypress' === $key ? (string) $mapping['xprofile_id'] : $mapping['key'] );
			if ( $mapping['form_id'] === $selection['form_id'] && $mapping['field_id'] === $selection['field_id'] && $native === $selection['native_key'] ) {
				return $mapping; }
		}
		return null;
	}
	/**
	 * Names the existing native visibility without changing its value.
	 *
	 * @since 0.1.0
	 * @param string $visibility Actual native visibility key.
	 * @return string Familiar customer label.
	 */
	private function pcov_visibility_label( string $visibility ): string {
		return match ( $visibility ) {
			'public' => __( 'Public', 'portalcove' ),
			'loggedin' => __( 'Site members', 'portalcove' ),
			'adminsonly' => __( 'Administrators', 'portalcove' ),
			'friends' => __( 'Friends', 'portalcove' ),
			default => __( 'Unavailable', 'portalcove' ),
		};
	}

	/**
	 * Uses familiar field labels for the finite native event and SEO keys.
	 *
	 * @since 0.1.0
	 * @param string $key Native fixed property.
	 * @return string Translated customer label.
	 */
	private function pcov_key_label( string $key ): string {
		$labels = array(
			'title'          => __( 'SEO title', 'portalcove' ),
			'metadesc'       => __( 'Meta description', 'portalcove' ),
			'start_date'     => __( 'Start date', 'portalcove' ),
			'start_time'     => __( 'Start time', 'portalcove' ),
			'end_date'       => __( 'End date', 'portalcove' ),
			'end_time'       => __( 'End time', 'portalcove' ),
			'timezone'       => __( 'Time zone', 'portalcove' ),
			'all_day'        => __( 'All day', 'portalcove' ),
			'venue_id'       => __( 'Venue', 'portalcove' ),
			'organizer_ids'  => __( 'Organizers', 'portalcove' ),
			'address'        => __( 'Address', 'portalcove' ),
			'city'           => __( 'City', 'portalcove' ),
			'state_province' => __( 'State or province', 'portalcove' ),
			'postal_code'    => __( 'Postal code', 'portalcove' ),
			'country'        => __( 'Country', 'portalcove' ),
			'phone'          => __( 'Phone', 'portalcove' ),
			'website'        => __( 'Website', 'portalcove' ),
			'email'          => __( 'Email', 'portalcove' ),
		);
		return $labels[ $key ] ?? $key;
	}
	/**
	 * Reissues actual configured-owner and native/common-policy authority.
	 *
	 * @since 0.1.0
	 * @param string   $key Selected integration.
	 * @param string   $operation Registered settings operation.
	 * @param int|null $revision Submitted revision on saves.
	 * @return array|\WP_Error Fresh actual owner actor or denial.
	 */
	private function pcov_authorize( string $key, string $operation, ?int $revision ): array|\WP_Error {
		if ( ! isset( self::pcov_labels()[ $key ] ) ) {
			return self::pcov_error( 'pcov_local_mapping_invalid', 400 ); }
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$access = $this->pcov_definitions->pcov_get_settings( 'access' );
		if ( is_wp_error( $access ) ) {
			return $access; }
		if ( ! is_user_logged_in() || get_current_user_id() !== $actor['user_id'] || ! current_user_can( 'manage_options' ) || ! current_user_can( 'pcov_manage' ) || ! in_array( $actor['user_id'], $access['values']['owner_user_ids'] ?? array(), true ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 ); }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => 'integrations',
				'id'       => null,
				'revision' => $revision,
			),
			array()
		);
		return is_wp_error( $decision ) ? $decision : $actor;
	}
	/**
	 * Returns a safe refusal without member values or private configuration.
	 *
	 * @since 0.1.0
	 * @param string $code Stable domain error.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe current refusal.
	 */
	public static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'Local integration settings were not saved. Reload the current forms and native fields, then review your selections.', 'portalcove' ), array( 'status' => $status ) );
	}
}
