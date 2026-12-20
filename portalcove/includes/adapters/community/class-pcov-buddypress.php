<?php
/**
 * Optional compatibility with explicitly selected existing BuddyPress xProfile fields.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Keeps existing native field APIs within current form and object authority.
 *
 * @since 0.1.0
 */
final class Pcov_BuddyPress implements Pcov_Adapter {
	/**
	 * Current definition and revision authority.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Shared actor issuer.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current field and object policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Existing typed form loader.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Current integrations setting reader.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_configuration;
	/**
	 * Actual command-entry and materialization guard.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_guard;
	/**
	 * Current listed-user and explicit public-field authority.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_public_guard;
	/**
	 * Request-private one-use plans.
	 *
	 * @var array
	 */
	private array $pcov_prepared = array();
	/**
	 * Baseline registration state.
	 *
	 * @var bool
	 */
	private bool $pcov_registered = false;
	/**
	 * Receives actual shared authority and fixed callbacks.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Existing repository.
	 * @param Pcov_ActorResolver        $actors Same current actor issuer.
	 * @param Pcov_Policy               $policy Current field policy.
	 * @param Pcov_FormService          $forms Existing current form service.
	 * @param callable|null             $configuration Reader():array|WP_Error, default unavailable.
	 * @param callable|null             $guard Guard(actor,operation,form,target,context):true|WP_Error, required for apply.
	 * @param callable|null             $public_output_guard Guard(actor,form,target,field,context):true|WP_Error, required for public output.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_FormService $forms, ?callable $configuration = null, ?callable $guard = null, ?callable $public_output_guard = null ) {
		$this->pcov_definitions   = $definitions;
		$this->pcov_actors        = $actors;
		$this->pcov_policy        = $policy;
		$this->pcov_forms         = $forms;
		$this->pcov_configuration = null === $configuration ? null : \Closure::fromCallable( $configuration );
		$this->pcov_guard         = null === $guard ? null : \Closure::fromCallable( $guard );
		$this->pcov_public_guard  = null === $public_output_guard ? null : \Closure::fromCallable( $public_output_guard );
	}
	/**
	 * Validates exact saved mapping decisions without native values.
	 *
	 * @since 0.1.0
	 * @param array $config Enabled flag and explicit existing field mappings.
	 * @return array|\WP_Error Validated configuration or refusal.
	 */
	public static function pcov_validate_config( array $config ): array|\WP_Error {
		if ( array_diff( array_keys( $config ), array( 'enabled', 'mappings' ) ) || ! is_bool( $config['enabled'] ?? null ) || ! is_array( $config['mappings'] ?? null ) || ! array_is_list( $config['mappings'] ) || count( $config['mappings'] ) > 200 ) {
			return self::pcov_error( 'pcov_buddypress_configuration', 422 );
		}
		$seen = array();
		foreach ( $config['mappings'] as $mapping ) {
			if ( ! is_array( $mapping ) || array_diff( array_keys( $mapping ), array( 'form_id', 'field_id', 'xprofile_id', 'definition_hash' ) ) || ! is_int( $mapping['form_id'] ?? null ) || $mapping['form_id'] < 1 || ! is_int( $mapping['xprofile_id'] ?? null ) || $mapping['xprofile_id'] < 1 || ! is_string( $mapping['field_id'] ?? null ) || ! preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $mapping['field_id'] ) || ! is_string( $mapping['definition_hash'] ?? null ) || ! preg_match( '/\A[a-f0-9]{64}\z/D', $mapping['definition_hash'] ) ) {
				return self::pcov_error( 'pcov_buddypress_configuration', 422 );
			}
			$slot   = $mapping['form_id'] . ':field:' . $mapping['field_id'];
			$native = $mapping['form_id'] . ':native:' . $mapping['xprofile_id'];
			if ( isset( $seen[ $slot ] ) || isset( $seen[ $native ] ) ) {
				return self::pcov_error( 'pcov_buddypress_configuration', 422 );
			}
			$seen[ $slot ]   = true;
			$seen[ $native ] = true;
		}
		return $config;
	}
	/**
	 * Reports current dependency availability without member values.
	 *
	 * @since 0.1.0
	 * @return array Safe owner-facing dependency status.
	 */
	public function pcov_status(): array {
		$config    = $this->pcov_config();
		$enabled   = ! is_wp_error( $config ) && $config['enabled'];
		$available = $this->pcov_available();
		return array(
			'key'             => 'pcov_buddypress',
			'enabled'         => $enabled,
			'available'       => $available,
			'version'         => defined( 'BP_VERSION' ) ? BP_VERSION : null,
			'supported_types' => array_keys( self::pcov_types() ),
			'warning'         => is_wp_error( $config ) || ( $enabled && ! $available ) ? __( 'Selected BuddyPress profile fields are unavailable. Check the integration settings and enable a supported local xProfile component.', 'portalcove' ) : '',
		);
	}
	/**
	 * Lists bounded supported native to PortalCove type mappings.
	 *
	 * @since 0.1.0
	 * @return array Native types and compatible form types.
	 */
	public static function pcov_types(): array {
		return array(
			'textbox'        => array( 'text' ),
			'textarea'       => array( 'textarea' ),
			'number'         => array( 'number' ),
			'url'            => array( 'url' ),
			'telephone'      => array( 'phone' ),
			'datebox'        => array( 'date', 'date_of_birth' ),
			'selectbox'      => array( 'select' ),
			'radio'          => array( 'radio' ),
			'multiselectbox' => array( 'multiselect' ),
			'checkbox'       => array( 'checkbox_group' ),
		);
	}
	/**
	 * Registers a baseline listener without adding another save handler.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register_hooks(): void {
		if ( ! $this->pcov_registered ) {
			add_filter( 'pcov_field_baseline', array( $this, 'pcov_baseline' ), 10, 7 );
			$this->pcov_registered = true;
		}
	}
	/**
	 * Resolves selected adapter baselines and preserves unrelated handlers.
	 *
	 * @since 0.1.0
	 * @param mixed  $previous Earlier result.
	 * @param string $adapter Current saved adapter identity.
	 * @param array  $field Current saved field.
	 * @param array  $actor Current issued actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Current user target.
	 * @param array  $context Trusted current service context, default empty.
	 * @return mixed Earlier result or actual typed value/refusal.
	 */
	public function pcov_baseline( mixed $previous, string $adapter, array $field, array $actor, array $form, array $target, array $context = array() ): mixed {
		return 'pcov_buddypress' === $adapter ? $this->pcov_read( $actor, $form, $target, $field, $context ) : $previous;
	}
	/**
	 * Implements the existing finite C17 binding adapter contract.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed read, prepare or apply.
	 * @param array  $actor Current issued actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Current native user.
	 * @param array  $data Saved field, validated entries or private prepared handle.
	 * @param array  $context Trusted service context.
	 * @return array|true|\WP_Error Observed result or refusal.
	 */
	public function pcov_binding( string $action, array $actor, array $form, array $target, array $data, array $context ): array|true|\WP_Error {
		return match ( $action ) {
			'read' => array( 'field' ) === array_keys( $data ) && is_array( $data['field'] ) ? $this->pcov_read( $actor, $form, $target, $data['field'], $context ) : self::pcov_error(),
			'prepare' => $this->pcov_prepare( $actor, $form, $target, $data, $context ),
			'apply' => $this->pcov_apply( $actor, $form, $target, $data, $context ),
			default => self::pcov_error(),
		};
	}
	/**
	 * Adapts the stable service ABI without caller-selected operations.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued actor.
	 * @param array $request Fixed action/form/target/data envelope.
	 * @param array $context Trusted service context.
	 * @return array|\WP_Error Observed adapter result.
	 */
	public function pcov_execute( array $actor, array $request, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $request ), array( 'action', 'form', 'target', 'data' ) ) || ! is_string( $request['action'] ?? null ) || ! is_array( $request['form'] ?? null ) || ! is_array( $request['target'] ?? null ) || ! is_array( $request['data'] ?? null ) ) {
			return self::pcov_error();
		}
		$result = $this->pcov_binding( $request['action'], $actor, $request['form'], $request['target'], $request['data'], $context );
		return is_wp_error( $result ) ? $result : ( true === $result ? array( 'applied' => true ) : $result );
	}
	/**
	 * Lists eligible definitions only for the actual current settings owner.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued owner actor.
	 * @return array|\WP_Error Value-free catalog or refusal.
	 */
	public function pcov_catalog( array $actor ): array|\WP_Error {
		if ( is_wp_error( $this->pcov_actor( $actor ) ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'pcov_manage' ) || ! $this->pcov_available() ) {
			return self::pcov_error();
		}
		$result = array();
		$groups = \BP_XProfile_Group::get(
			array(
				'fetch_fields'      => true,
				'fetch_field_data'  => false,
				'hide_empty_groups' => false,
				'hide_empty_fields' => false,
				'member_type'       => false,
			)
		);
		foreach ( $groups as $group ) {
			foreach ( $group->fields ?? array() as $field ) {
				$native = $this->pcov_native( (int) $field->id );
				if ( is_wp_error( $native ) ) {
					continue;
				}
				$result[] = array(
					'xprofile_id'             => $native['id'],
					'label'                   => sanitize_text_field( $native['name'] ),
					'type'                    => $native['type'],
					'group'                   => sanitize_text_field( $group->name ),
					'default_visibility'      => $native['default_visibility'],
					'allow_custom_visibility' => $native['allow_custom_visibility'],
					'choices'                 => $native['choices'],
					'compatible_types'        => self::pcov_types()[ $native['type'] ],
					'definition_hash'         => $native['hash'],
				);
			}
		}
		return $result;
	}
	/**
	 * Reads a currently authorized existing member field without a second store.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued member.
	 * @param array $form Current saved form.
	 * @param array $target Existing user identity and revision.
	 * @param array $field Exact saved field.
	 * @param array $context Trusted service context, default empty.
	 * @return array|\WP_Error Exists/value pair or refusal.
	 */
	public function pcov_read( array $actor, array $form, array $target, array $field, array $context = array() ): array|\WP_Error {
		$resolved = $this->pcov_resolve( $actor, $form, $target, $field, false, false, $context );
		return is_wp_error( $resolved ) ? $resolved : $this->pcov_value( $resolved, $target );
	}
	/**
	 * Reads only a freshly authorized explicitly public directory field.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued viewer, possibly public.
	 * @param array $form Current saved form.
	 * @param array $target Existing listed user identity.
	 * @param array $field Exact explicitly public selected field.
	 * @param array $context Trusted current directory identity and visibility facts.
	 * @return array|\WP_Error Safe typed pair or refusal.
	 */
	public function pcov_public_value( array $actor, array $form, array $target, array $field, array $context ): array|\WP_Error {
		$resolved = $this->pcov_resolve( $actor, $form, $target, $field, false, true, $context );
		return is_wp_error( $resolved ) ? $resolved : $this->pcov_value( $resolved, $target );
	}
	/**
	 * Validates all entries before issuing a private one-use plan.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued member.
	 * @param array $form Current saved form.
	 * @param array $target Current native user target.
	 * @param array $entries Typed entries keyed by exact selected field ID.
	 * @param array $context Trusted current command context.
	 * @return array|\WP_Error Private handle or refusal; no persistence.
	 */
	public function pcov_prepare( array $actor, array $form, array $target, array $entries, array $context ): array|\WP_Error {
		if ( ! $entries || count( $entries ) > 200 ) {
			return self::pcov_error();
		}
		$prepared = array();
		foreach ( $entries as $id => $entry ) {
			if ( ! is_array( $entry ) || array_diff( array_keys( $entry ), array( 'field', 'value', 'clear' ) ) || ! is_array( $entry['field'] ?? null ) || ! is_bool( $entry['clear'] ?? null ) || ! array_key_exists( 'value', $entry ) || ( $entry['field']['id'] ?? null ) !== $id ) {
				return self::pcov_error();
			}
			$resolved = $this->pcov_resolve( $actor, $form, $target, $entry['field'], true, false, $context );
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
			$value = $this->pcov_encode( $resolved, $entry['value'], $entry['clear'] );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$prepared[ $id ] = array(
				'resolved' => $resolved,
				'value'    => $value,
				'entry'    => $entry,
			);
		}
		$handle                         = wp_generate_password( 40, false, false );
		$this->pcov_prepared[ $handle ] = array(
			'actor'   => $actor,
			'form'    => $form,
			'target'  => $target,
			'context' => $context,
			'entries' => $prepared,
		);
		return array( 'handle' => $handle );
	}
	/**
	 * Applies once under the owning current user lock and durable receipt.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued member.
	 * @param array $form Current saved form.
	 * @param array $target Actual persisted native user and revision.
	 * @param array $prepared Same-instance private prepared handle.
	 * @param array $context Exact same trusted command context.
	 * @return true|\WP_Error True only after observed native persistence.
	 */
	public function pcov_apply( array $actor, array $form, array $target, array $prepared, array $context ): true|\WP_Error {
		$handle = $prepared['handle'] ?? null;
		if ( array( 'handle' ) !== array_keys( $prepared ) || ! is_string( $handle ) || ! isset( $this->pcov_prepared[ $handle ] ) || null === $this->pcov_guard ) {
			return self::pcov_error( 'pcov_buddypress_command_required' );
		}
		$saved = $this->pcov_prepared[ $handle ];
		unset( $this->pcov_prepared[ $handle ] );
		if ( $saved['actor'] !== $actor || $saved['form'] !== $form || $saved['context'] !== $context || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || array_diff( array( 'kind', 'type', 'id', 'revision' ), array_keys( $target ) ) || 'user' !== $target['kind'] || 'user' !== $target['type'] || ! is_int( $target['id'] ) || $target['id'] < 1 || ! is_int( $target['revision'] ) || $target['revision'] < 1 || ( null !== $saved['target']['id'] && $saved['target'] !== $target ) ) {
			return self::pcov_error();
		}
		$guard = ( $this->pcov_guard )( $actor, $context['operation'] ?? '', $form, $target, $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : self::pcov_error();
		}
		$current = array();
		foreach ( $saved['entries'] as $id => $entry ) {
			$resolved = $this->pcov_resolve( $actor, $form, $target, $entry['entry']['field'], true, false, $context );
			if ( is_wp_error( $resolved ) || ( null !== $saved['target']['id'] && $resolved !== $entry['resolved'] ) || $resolved['native'] !== $entry['resolved']['native'] ) {
				return is_wp_error( $resolved ) ? $resolved : self::pcov_error( 'pcov_buddypress_changed', 409 );
			}
			$value = $this->pcov_encode( $resolved, $entry['entry']['value'], $entry['entry']['clear'] );
			if ( is_wp_error( $value ) || $value !== $entry['value'] ) {
				return is_wp_error( $value ) ? $value : self::pcov_error();
			}
			$current[ $id ] = $resolved;
		}
		foreach ( $saved['entries'] as $id => $entry ) {
			$resolved   = $current[ $id ];
			$native     = $resolved['native'];
			$visibility = xprofile_get_field_visibility_level( $native['id'], $target['id'] );
			// Native text filters receive the escaped input used by the BuddyPress edit screen.
			$transport   = in_array( $native['type'], array( 'textbox', 'textarea', 'telephone' ), true ) ? wp_slash( $entry['value'] ) : $entry['value'];
			$saved_value = xprofile_set_field_data( $native['id'], $target['id'], $transport, $native['required'] );
			$actual      = $this->pcov_value( $resolved, $target );
			$expected    = $this->pcov_decode( $native, $resolved['field'], $entry['value'] );
			if ( ! $saved_value || is_wp_error( $actual ) || is_wp_error( $expected ) || $actual['value'] !== $expected || xprofile_get_field_visibility_level( $native['id'], $target['id'] ) !== $visibility ) {
				return self::pcov_error( 'pcov_buddypress_persistence', 503 );
			}
		}
		return true;
	}
	/**
	 * Resolves exact current native, saved, actor, privacy and field authority.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued actor.
	 * @param array $form Form identity to reload.
	 * @param array $target Exact native user target.
	 * @param array $field Exact saved root field.
	 * @param bool  $write Whether edit authority is needed.
	 * @param bool  $public_output Whether public directory output is requested.
	 * @param array $context Trusted service context.
	 * @return array|\WP_Error Current native and compiled field facts.
	 */
	private function pcov_resolve( array $actor, array $form, array $target, array $field, bool $write, bool $public_output, array $context ): array|\WP_Error {
		$config = $this->pcov_config();
		if ( is_wp_error( $config ) || ! $config['enabled'] || ! $this->pcov_available() ) {
			return self::pcov_error( 'pcov_buddypress_unavailable', 503 );
		}
		if ( is_wp_error( $this->pcov_actor( $actor, $public_output ) ) || ! is_int( $form['form_id'] ?? null ) || ! is_int( $form['revision'] ?? null ) || ! is_string( $field['id'] ?? null ) || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || array_diff( array( 'kind', 'type', 'id', 'revision' ), array_keys( $target ) ) || 'user' !== $target['kind'] || 'user' !== $target['type'] ) {
			return self::pcov_error();
		}
		$loaded = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $loaded ) || ! is_array( $loaded ) || $loaded['revision'] !== $form['revision'] || 'enabled' !== $loaded['status'] || ( $loaded['target']['kind'] ?? null ) !== 'user' || ( $loaded['target']['type'] ?? null ) !== 'user' ) {
			return self::pcov_error( 'pcov_buddypress_changed', 409 );
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $loaded['schema'] );
		if ( is_wp_error( $compiled ) || ! in_array( $field['id'], $compiled['roots'], true ) || ( $compiled['fields'][ $field['id'] ] ?? null ) !== $field || 'adapter' !== $field['binding']['kind'] || 'pcov_buddypress' !== ( $field['binding']['adapter'] ?? null ) || ( $write && ( $field['read_only'] || $field['hidden'] ) ) ) {
			return self::pcov_error();
		}
		$mapping = null;
		foreach ( $config['mappings'] as $candidate ) {
			if ( $candidate['form_id'] === $loaded['form_id'] && $candidate['field_id'] === $field['id'] && (string) $candidate['xprofile_id'] === $field['binding']['key'] ) {
				$mapping = $candidate;
			}
		}
		if ( null === $mapping ) {
			return self::pcov_error();
		}
		$native = $this->pcov_native( $mapping['xprofile_id'] );
		if ( is_wp_error( $native ) || $native['hash'] !== $mapping['definition_hash'] || ! in_array( $field['type'], self::pcov_types()[ $native['type'] ], true ) ) {
			return self::pcov_error( 'pcov_buddypress_changed', 409 );
		}
		if ( null === $target['id'] ) {
			if ( ! $write || null !== $target['revision'] || ! bp_current_user_can( 'bp_moderate' ) ) {
				return self::pcov_error();
			}
		} elseif ( ! is_int( $target['id'] ) || $target['id'] < 1 || ! is_int( $target['revision'] ) || $this->pcov_definitions->pcov_object_revision( 'user', $target['id'] ) !== $target['revision'] || ! get_userdata( $target['id'] ) ) {
			return self::pcov_error( 'pcov_buddypress_changed', 409 );
		}
		if ( null !== $target['id'] ) {
			$member_types = bp_get_member_type( $target['id'], false );
			$member_types = $member_types ? (array) $member_types : array( 'null' );
			if ( ! array_intersect( $member_types, $native['member_types'] ) ) {
				return self::pcov_error();
			}
		}
		if ( $public_output ) {
			if ( null === $this->pcov_public_guard || true !== ( $field['output']['public'] ?? false ) || $field['hidden'] || 'public' !== xprofile_get_field_visibility_level( $native['id'], $target['id'] ) ) {
				return self::pcov_error();
			}
			$guard = ( $this->pcov_public_guard )( $actor, $loaded, $target, $field, $context );
			if ( true !== $guard ) {
				return is_wp_error( $guard ) ? $guard : self::pcov_error();
			}
		} else {
			$operation = null === $target['id'] ? 'pcov_user_create' : ( $actor['user_id'] === $target['id'] ? ( $write ? 'pcov_profile_edit' : 'pcov_profile_read' ) : 'pcov_user_edit' );
			if ( null !== $target['id'] && $actor['user_id'] !== $target['id'] && ! bp_current_user_can( 'bp_moderate' ) ) {
				return self::pcov_error();
			}
			if ( ! $write && ! isset( $context['field_context'] ) ) {
				$context['field_context'] = 'profile_edit';
			}
			$decision = $this->pcov_policy->pcov_decide(
				$actor,
				$operation,
				$target,
				array_merge(
					$context,
					array(
						'form'      => $loaded,
						'field_ids' => array_keys( $compiled['fields'] ),
					)
				)
			);
			if ( is_wp_error( $decision ) || ( $decision['actor_key'] ?? null ) !== $actor['key'] || ( $decision['form_revision'] ?? null ) !== $loaded['revision'] || ! in_array( $field['id'], $decision['allowed_fields'] ?? array(), true ) ) {
				return is_wp_error( $decision ) ? $decision : self::pcov_error();
			}
		}
		$visibility = null === $target['id'] ? $native['default_visibility'] : xprofile_get_field_visibility_level( $native['id'], $target['id'] );
		if ( ! in_array( $visibility, array( 'public', 'loggedin', 'adminsonly', 'friends' ), true ) || ( null !== $target['id'] && in_array( $native['id'], bp_xprofile_get_hidden_fields_for_user( $target['id'], get_current_user_id() ), true ) ) ) {
			return self::pcov_error();
		}
		return array(
			'field'      => $field,
			'native'     => $native,
			'visibility' => $visibility,
		);
	}
	/**
	 * Reads one value through the native raw API after all access checks.
	 *
	 * @since 0.1.0
	 * @param array $resolved Current native and saved field.
	 * @param array $target Exact current user.
	 * @return array|\WP_Error Typed exists/value pair.
	 */
	private function pcov_value( array $resolved, array $target ): array|\WP_Error {
		$data = new \BP_XProfile_ProfileData( $resolved['native']['id'], $target['id'] );
		$raw  = maybe_unserialize( \BP_XProfile_ProfileData::get_value_byid( $resolved['native']['id'], $target['id'] ) );
		// Remove the native storage escaping without applying display/date formatting.
		$value = $this->pcov_decode( $resolved['native'], $resolved['field'], wp_unslash( $raw ) );
		return is_wp_error( $value ) ? $value : array(
			'exists' => ! empty( $data->id ),
			'value'  => $value,
		);
	}
	/**
	 * Loads current value-free native definition and all relevant mapping facts.
	 *
	 * @since 0.1.0
	 * @param int $id Exact existing native field ID.
	 * @return array|\WP_Error Safe current type, choices and fingerprint.
	 */
	private function pcov_native( int $id ): array|\WP_Error {
		$field = xprofile_get_field( $id, null, false );
		if ( ! $field instanceof \BP_XProfile_Field || $field->id !== $id || $field->parent_id || bp_xprofile_fullname_field_id() === $id || ! isset( self::pcov_types()[ $field->type ] ) ) {
			return self::pcov_error();
		}
		$choices = array();
		foreach ( $field->type_obj->supports_options ? $field->get_children() : array() as $choice ) {
			if ( ! is_string( $choice->name ) || '' === $choice->name || sanitize_text_field( $choice->name ) !== $choice->name || in_array( $choice->name, $choices, true ) ) {
				return self::pcov_error();
			}
			$choices[] = $choice->name;
		}
		$native         = array(
			'id'                      => $id,
			'name'                    => $field->name,
			'group_id'                => (int) $field->group_id,
			'type'                    => $field->type,
			'required'                => (bool) $field->is_required,
			'choices'                 => $choices,
			'default_visibility'      => $field->get_default_visibility(),
			'allow_custom_visibility' => $field->get_allow_custom_visibility(),
			'member_types'            => $field->get_member_types(),
			'meta'                    => bp_xprofile_get_meta( $id, 'field' ),
		);
		$native['hash'] = hash( 'sha256', (string) wp_json_encode( $native ) );
		return $native;
	}
	/**
	 * Converts only compatible typed values and repeats native validation.
	 *
	 * @since 0.1.0
	 * @param array $resolved Current native and compiled field.
	 * @param mixed $value Current typed form value.
	 * @param bool  $clear Explicit clear selection.
	 * @return mixed Native typed value or refusal.
	 */
	private function pcov_encode( array $resolved, mixed $value, bool $clear ): mixed {
		$native = $resolved['native'];
		$many   = in_array( $native['type'], array( 'checkbox', 'multiselectbox' ), true );
		if ( $clear ) {
			$value = $many ? array() : '';
		}
		if ( $native['required'] && ( '' === $value || array() === $value ) ) {
			return self::pcov_error( 'pcov_buddypress_validation', 422 );
		}
		if ( $many ) {
			if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 200 || count( array_unique( $value, SORT_REGULAR ) ) !== count( $value ) ) {
				return self::pcov_error( 'pcov_buddypress_validation', 422 );
			}
			foreach ( $value as $choice ) {
				if ( ! is_string( $choice ) || ! in_array( $choice, $native['choices'], true ) ) {
					return self::pcov_error( 'pcov_buddypress_validation', 422 );
				}
			}
		} elseif ( ! is_string( $value ) || strlen( $value ) > 100000 || str_contains( $value, "\0" ) ) {
			return self::pcov_error( 'pcov_buddypress_validation', 422 );
		} elseif ( '' !== $value ) {
			if ( in_array( $native['type'], array( 'selectbox', 'radio' ), true ) && ! in_array( $value, $native['choices'], true ) ) {
				return self::pcov_error( 'pcov_buddypress_validation', 422 );
			}
			if ( 'datebox' === $native['type'] ) {
				$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'UTC' ) );
				if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
					return self::pcov_error( 'pcov_buddypress_validation', 422 );
				}
				$value .= ' 00:00:00';
			} elseif ( 'number' === $native['type'] ) {
				$normalized = Pcov_Decimal::pcov_normalize( $value );
				if ( is_wp_error( $normalized ) || ! preg_match( '/\A-?(?:0|[1-9][0-9]*)\z/D', $value ) || $normalized !== $value ) {
					return self::pcov_error( 'pcov_buddypress_validation', 422 );
				}
			} elseif ( 'url' === $native['type'] ) {
				$parts = wp_parse_url( $value );
				if ( ! is_array( $parts ) || ! in_array( $parts['scheme'] ?? null, array( 'http', 'https' ), true ) || empty( $parts['host'] ) || esc_url_raw( $value, array( 'http', 'https' ) ) !== $value ) {
					return self::pcov_error( 'pcov_buddypress_validation', 422 );
				}
			} elseif ( ( 'textarea' === $native['type'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value ) ) !== $value ) {
				return self::pcov_error( 'pcov_buddypress_validation', 422 );
			}
		}
		$type = bp_xprofile_get_field_type( $native['id'] );
		if ( ! $type instanceof \BP_XProfile_Field_Type ) {
			return self::pcov_error();
		}
		if ( $type->supports_options ) {
			$type->set_allowed_values( $native['choices'] );
		}
		if ( '' !== $value && ! $type->is_valid( $value ) ) {
			return self::pcov_error( 'pcov_buddypress_validation', 422 );
		}
		return $value;
	}
	/**
	 * Decodes raw native storage rather than presentation-filtered markup.
	 *
	 * @since 0.1.0
	 * @param array $native Current native definition.
	 * @param array $field Current compatible saved field.
	 * @param mixed $value Native raw scalar or unserialized option list.
	 * @return mixed Safe typed form value or refusal.
	 */
	private function pcov_decode( array $native, array $field, mixed $value ): mixed {
		$many = in_array( $native['type'], array( 'checkbox', 'multiselectbox' ), true );
		if ( null === $value || false === $value || '' === $value ) {
			return $many ? array() : '';
		}
		if ( $many ) {
			if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 200 ) {
				return self::pcov_error( 'pcov_buddypress_value', 422 );
			}
			foreach ( $value as $item ) {
				if ( ! is_string( $item ) || ! in_array( $item, $native['choices'], true ) ) {
					return self::pcov_error( 'pcov_buddypress_value', 422 );
				}
			}
			return $value;
		}
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return self::pcov_error( 'pcov_buddypress_value', 422 );
		}
		$value = (string) $value;
		if ( strlen( $value ) > 100000 || str_contains( $value, "\0" ) ) {
			return self::pcov_error( 'pcov_buddypress_value', 422 );
		}
		if ( 'datebox' === $native['type'] ) {
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new \DateTimeZone( 'UTC' ) );
			return $date && $date->format( 'Y-m-d 00:00:00' ) === $value ? $date->format( 'Y-m-d' ) : self::pcov_error( 'pcov_buddypress_value', 422 );
		}
		if ( 'number' === $native['type'] ) {
			$normalized = Pcov_Decimal::pcov_normalize( $value );
			return ! is_wp_error( $normalized ) && preg_match( '/\A-?(?:0|[1-9][0-9]*)\z/D', $value ) && $normalized === $value ? $value : self::pcov_error( 'pcov_buddypress_value', 422 );
		}
		if ( in_array( $native['type'], array( 'selectbox', 'radio' ), true ) && ! in_array( $value, $native['choices'], true ) ) {
			return self::pcov_error( 'pcov_buddypress_value', 422 );
		}
		return 'textarea' === $field['type'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}
	/**
	 * Revalidates the actual issuer and current native session identity.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued actor.
	 * @param bool  $public_output Whether an actual public viewer may read, default false.
	 * @return true|\WP_Error Current native identity or refusal.
	 */
	private function pcov_actor( array $actor, bool $public_output = false ): true|\WP_Error {
		$facts = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $facts ) ) {
			return self::pcov_error();
		}
		if ( 'user' === ( $actor['kind'] ?? null ) && is_int( $actor['user_id'] ?? null ) && get_current_user_id() === $actor['user_id'] && $actor['user_id'] > 0 ) {
			return true;
		}
		return $public_output && 'public' === ( $actor['kind'] ?? null ) && 0 === get_current_user_id() ? true : self::pcov_error();
	}
	/**
	 * Loads finite current integration settings without a parallel profile store.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Validated current configuration.
	 */
	private function pcov_config(): array|\WP_Error {
		if ( null === $this->pcov_configuration ) {
			return self::pcov_error( 'pcov_buddypress_unavailable', 503 );
		}
		$config = ( $this->pcov_configuration )();
		return is_wp_error( $config ) ? $config : ( is_array( $config ) ? self::pcov_validate_config( $config ) : self::pcov_error( 'pcov_buddypress_configuration', 503 ) );
	}
	/**
	 * Requires the inspected public API generation and active xProfile component.
	 *
	 * @since 0.1.0
	 * @return bool Whether selected native APIs exist.
	 */
	private function pcov_available(): bool {
		return defined( 'BP_VERSION' ) && version_compare( BP_VERSION, '14.5.7', '>=' ) && function_exists( 'bp_is_active' ) && bp_is_active( 'xprofile' ) && function_exists( 'xprofile_get_field' ) && function_exists( 'xprofile_set_field_data' ) && function_exists( 'xprofile_get_field_visibility_level' ) && function_exists( 'bp_xprofile_get_hidden_fields_for_user' ) && function_exists( 'bp_xprofile_get_field_type' ) && class_exists( '\BP_XProfile_ProfileData' );
	}
	/**
	 * Returns neutral errors without member values or field metadata.
	 *
	 * @since 0.1.0
	 * @param string $code Stable error identifier, default denied.
	 * @param int    $status HTTP status, default forbidden.
	 * @return \WP_Error Safe refusal.
	 */
	private static function pcov_error( string $code = 'pcov_buddypress_denied', int $status = 403 ): \WP_Error {
		return new \WP_Error( $code, __( 'This selected profile integration field is unavailable or changed. Reload the form or contact the site owner.', 'portalcove' ), array( 'status' => $status ) );
	}
}
