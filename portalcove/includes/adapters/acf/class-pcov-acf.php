<?php
/**
 * Optional compatibility with explicitly selected existing ACF fields.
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
final class Pcov_Acf implements Pcov_Adapter {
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
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_FormService $forms, ?callable $configuration = null, ?callable $guard = null ) {
		$this->pcov_definitions   = $definitions;
		$this->pcov_actors        = $actors;
		$this->pcov_policy        = $policy;
		$this->pcov_forms         = $forms;
		$this->pcov_configuration = null === $configuration ? null : \Closure::fromCallable( $configuration );
		$this->pcov_guard         = null === $guard ? null : \Closure::fromCallable( $guard );
	}
	/**
	 * Validates finite existing integrations configuration.
	 *
	 * @since 0.1.0
	 * @param array $config Enabled flag and explicit mappings.
	 * @return array|\WP_Error Current configuration or a refusal.
	 */
	public static function pcov_validate_config( array $config ): array|\WP_Error {
		if ( array_diff( array_keys( $config ), array( 'enabled', 'mappings' ) ) || ! is_bool( $config['enabled'] ?? null ) || ! is_array( $config['mappings'] ?? null ) || ! array_is_list( $config['mappings'] ) || count( $config['mappings'] ) > 200 ) {
			return self::pcov_error( 'pcov_acf_configuration', 422 ); }
		$seen = array();
		foreach ( $config['mappings'] as $mapping ) {
			if ( ! is_array( $mapping ) || array_diff( array_keys( $mapping ), array( 'form_id', 'field_id', 'acf_key', 'definition_hash' ) ) || ! is_int( $mapping['form_id'] ?? null ) || $mapping['form_id'] < 1 || ! is_string( $mapping['field_id'] ?? null ) || ! preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $mapping['field_id'] ) || ! is_string( $mapping['acf_key'] ?? null ) || ! preg_match( '/\Afield_[A-Za-z0-9_]{1,120}\z/D', $mapping['acf_key'] ) || ! is_string( $mapping['definition_hash'] ?? null ) || ! preg_match( '/\A[a-f0-9]{64}\z/D', $mapping['definition_hash'] ) ) {
				return self::pcov_error( 'pcov_acf_configuration', 422 ); }
			$slot   = $mapping['form_id'] . ':' . $mapping['field_id'];
			$native = $mapping['form_id'] . ':' . $mapping['acf_key'];
			if ( isset( $seen[ $slot ] ) || isset( $seen[ $native ] ) ) {
				return self::pcov_error( 'pcov_acf_configuration', 422 ); }
			$seen[ $slot ]   = true;
			$seen[ $native ] = true;
		}
		return $config;
	}
	/**
	 * Reports dependency state without field values.
	 *
	 * @since 0.1.0
	 * @return array Safe owner dashboard status.
	 */
	public function pcov_status(): array {
		$config    = $this->pcov_config();
		$available = $this->pcov_available();
		$enabled   = ! is_wp_error( $config ) && $config['enabled'];
		return array(
			'key'             => 'pcov_acf',
			'enabled'         => $enabled,
			'available'       => $available,
			'version'         => defined( 'ACF_VERSION' ) ? ACF_VERSION : null,
			'supported_types' => array_keys( Pcov_AcfValues::pcov_types() ),
			'warning'         => is_wp_error( $config ) || ( $enabled && ! $available ) ? __( 'Selected ACF fields are unavailable. Check the integration settings and install a supported ACF version.', 'portalcove' ) : '',
		);
	}
	/**
	 * Registers one baseline handler and no native save handler.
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
	 * Leaves unrelated integration and native field reads intact.
	 *
	 * @since 0.1.0
	 * @param mixed  $previous Earlier handler result.
	 * @param string $adapter Saved adapter name.
	 * @param array  $field Current saved field.
	 * @param array  $actor Current issued actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Exact target.
	 * @param array  $context Optional trusted service context, default empty.
	 * @return mixed Earlier result or selected typed read/refusal.
	 */
	public function pcov_baseline( mixed $previous, string $adapter, array $field, array $actor, array $form, array $target, array $context = array() ): mixed {
		return 'pcov_acf' === $adapter ? $this->pcov_read( $actor, $form, $target, $field, $context ) : $previous;
	}
	/**
	 * Implements the existing profile binding callback.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed read, prepare or apply action.
	 * @param array  $actor Current issued actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Exact target.
	 * @param array  $data Field, validated entries or private handle.
	 * @param array  $context Trusted service context.
	 * @return array|true|\WP_Error Actual result or refusal.
	 */
	public function pcov_binding( string $action, array $actor, array $form, array $target, array $data, array $context ): array|true|\WP_Error {
		return match ( $action ) {
			'read' => is_array( $data['field'] ?? null ) && array( 'field' ) === array_keys( $data ) ? $this->pcov_read( $actor, $form, $target, $data['field'], $context ) : self::pcov_error(),
			'prepare' => $this->pcov_prepare( $actor, $form, $target, $data, $context ),
			'apply' => $this->pcov_apply( $actor, $form, $target, $data, $context ), default => self::pcov_error(),
		};
	}
	/**
	 * Executes fixed server callbacks without caller-selected operations.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued actor.
	 * @param array $request Fixed action, form, target and bounded data.
	 * @param array $context Trusted service context.
	 * @return array|\WP_Error Actual result under the shared adapter ABI.
	 */
	public function pcov_execute( array $actor, array $request, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $request ), array( 'action', 'form', 'target', 'data' ) ) || ! is_string( $request['action'] ?? null ) || ! is_array( $request['form'] ?? null ) || ! is_array( $request['target'] ?? null ) || ! is_array( $request['data'] ?? null ) ) {
			return self::pcov_error(); }
		$result = $this->pcov_binding( $request['action'], $actor, $request['form'], $request['target'], $request['data'], $context );
		return is_wp_error( $result ) ? $result : ( true === $result ? array( 'applied' => true ) : $result );
	}
	/**
	 * Lists value-free definitions for an actual settings owner.
	 *
	 * @since 0.1.0
	 * @param array $actor Current owner actor.
	 * @return array|\WP_Error Existing field catalog or refusal.
	 */
	public function pcov_catalog( array $actor ): array|\WP_Error {
		if ( is_wp_error( $this->pcov_actor( $actor ) ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'pcov_manage' ) || ! $this->pcov_available() ) {
			return self::pcov_error(); }
		$result = array();
		foreach ( acf_get_field_groups() as $group ) {
			if ( empty( $group['active'] ) ) {
				continue; }
			$fields = acf_get_fields( $group );
			foreach ( is_array( $fields ) ? $fields : array() as $field ) {
				if ( $this->pcov_safe_field( $field ) ) {
					$result[] = array(
						'acf_key'         => $field['key'],
						'label'           => sanitize_text_field( $field['label'] ),
						'name'            => $field['name'],
						'type'            => $field['type'],
						'group'           => sanitize_text_field( $group['title'] ),
						'definition_hash' => $this->pcov_fingerprint( $field, $group ),
					); }
			}
		}
		return $result;
	}
	/**
	 * Reads an exact selected existing field.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Existing native object and revision.
	 * @param array $field Saved selected field.
	 * @param array $context Optional trusted context, default empty.
	 * @return array|\WP_Error Exists/value pair or refusal.
	 */
	public function pcov_read( array $actor, array $form, array $target, array $field, array $context = array() ): array|\WP_Error {
		$resolved = $this->pcov_resolve( $actor, $form, $target, $field, false, $context );
		if ( is_wp_error( $resolved ) ) {
			return $resolved; }
		$native = $resolved['native'];
		$exists = metadata_exists( $target['kind'], $target['id'], $native['name'] ) || ( 'taxonomy' === $native['type'] && ! empty( $native['load_terms'] ) );
		$value  = Pcov_AcfValues::pcov_decode( $native, $resolved['field'], get_field( $native['key'], $resolved['object_id'], false ) );
		if ( is_wp_error( $value ) ) {
			return $value; }
		if ( 'taxonomy' === $native['type'] ) {
			$value = $this->pcov_taxonomy( $actor, $resolved, $target, $value, false ); }
		return is_wp_error( $value ) ? $value : array(
			'exists' => $exists,
			'value'  => $value,
		);
	}
	/**
	 * Validates every entry before issuing a private prepared handle.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Exact object or creation target.
	 * @param array $entries Current validated field entries keyed by stable ID.
	 * @param array $context Trusted command context.
	 * @return array|\WP_Error One-use handle or refusal, without effects.
	 */
	public function pcov_prepare( array $actor, array $form, array $target, array $entries, array $context ): array|\WP_Error {
		if ( ! $entries || count( $entries ) > 200 ) {
			return self::pcov_error(); }
		$prepared = array();
		foreach ( $entries as $id => $entry ) {
			if ( ! is_array( $entry ) || array_diff( array_keys( $entry ), array( 'field', 'value', 'clear' ) ) || ! is_array( $entry['field'] ?? null ) || ! is_bool( $entry['clear'] ?? null ) || ! array_key_exists( 'value', $entry ) || ( $entry['field']['id'] ?? null ) !== $id ) {
				return self::pcov_error(); }
			$resolved = $this->pcov_resolve( $actor, $form, $target, $entry['field'], true, $context );
			if ( is_wp_error( $resolved ) ) {
				return $resolved; }
			$value = Pcov_AcfValues::pcov_encode( $resolved['native'], $resolved['field'], $entry['value'], $entry['clear'] );
			if ( is_wp_error( $value ) ) {
				return $value; }
			if ( 'taxonomy' === $resolved['native']['type'] ) {
				$value = $this->pcov_taxonomy( $actor, $resolved, $target, $value, true );
				if ( is_wp_error( $value ) ) {
					return $value; }
			}
			if ( ! acf_validate_value( $value, $resolved['native'], 'pcov_acf[' . $id . ']' ) ) {
				return self::pcov_error( 'pcov_acf_validation', 422 ); }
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
	 * Applies once within the owning native lock and durable operation.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Actual native object after materialization.
	 * @param array $prepared Private handle issued by this exact instance.
	 * @param array $context Same trusted command context.
	 * @return true|\WP_Error True only after observed native values and references persist.
	 */
	public function pcov_apply( array $actor, array $form, array $target, array $prepared, array $context ): true|\WP_Error {
		$handle = $prepared['handle'] ?? null;
		if ( array( 'handle' ) !== array_keys( $prepared ) || ! is_string( $handle ) || ! isset( $this->pcov_prepared[ $handle ] ) || null === $this->pcov_guard ) {
			return self::pcov_error( 'pcov_acf_command_required', 403 ); }
		$saved = $this->pcov_prepared[ $handle ];
		unset( $this->pcov_prepared[ $handle ] );
		if ( $saved['actor'] !== $actor || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || array_diff( array( 'kind', 'type', 'id', 'revision' ), array_keys( $target ) ) || ! is_int( $target['revision'] ?? null ) || $target['revision'] < 1 || $saved['form'] !== $form || $saved['context'] !== $context || ! is_int( $target['id'] ?? null ) || $target['id'] < 1 || ( null !== $saved['target']['id'] && ( $saved['target']['id'] !== $target['id'] || ( $target['revision'] ?? null ) !== $saved['target']['revision'] ) ) || $saved['target']['kind'] !== $target['kind'] || $saved['target']['type'] !== $target['type'] ) {
			return self::pcov_error(); }
		$guard = ( $this->pcov_guard )( $actor, $context['operation'] ?? '', $form, $target, $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : self::pcov_error(); }
		$current = array();
		foreach ( $saved['entries'] as $id => $entry ) {
			$resolved = $this->pcov_resolve( $actor, $form, $saved['target'], $entry['entry']['field'], true, $context );
			if ( is_wp_error( $resolved ) || $resolved !== $entry['resolved'] ) {
				return is_wp_error( $resolved ) ? $resolved : self::pcov_error( 'pcov_acf_changed', 409 ); }
			if ( 'taxonomy' === $resolved['native']['type'] && is_wp_error( $this->pcov_taxonomy( $actor, $resolved, $target, $entry['value'], true ) ) ) {
				return self::pcov_error( 'pcov_acf_changed', 409 );
			}
			$current[ $id ] = $entry;
		}
		$needs_terms = false;
		foreach ( $current as $entry ) {
			$needs_terms = $needs_terms || ( 'taxonomy' === $entry['resolved']['native']['type'] && ! empty( $entry['resolved']['native']['save_terms'] ) );
		}
		if ( $needs_terms ) {
			$seeded = $this->pcov_seed_terms( $actor, $form, $target, $saved['target'], $context );
			if ( is_wp_error( $seeded ) ) {
				return $seeded;
			}
		}
		$changes                       = array();
		$term_form                     = $form;
		$term_form['schema']['fields'] = array();
		foreach ( $current as $id => $entry ) {
			$native    = $entry['resolved']['native'];
			$object_id = $this->pcov_object_id( $target );
			if ( 'taxonomy' === $native['type'] && ! empty( $native['save_terms'] ) ) {
				// Only this call disables broad replacement; the saved definition remains intact.
				$native['save_terms'] = 0;
				acf_update_value( wp_slash( $entry['value'] ), $object_id, $native );
				$ids            = is_array( $entry['value'] ) ? $entry['value'] : ( '' === $entry['value'] ? array() : array( $entry['value'] ) );
				$changes[ $id ] = array(
					'taxonomy' => $native['taxonomy'],
					'term_ids' => $ids,
				);
			} else {
				update_field( $native['key'], wp_slash( $entry['value'] ), $object_id ); }
			$actual    = get_metadata( $target['kind'], $target['id'], $native['name'], true );
			$reference = get_metadata( $target['kind'], $target['id'], '_' . $native['name'], true );
			$decoded   = Pcov_AcfValues::pcov_decode( $native, $entry['resolved']['field'], $actual );
			$expected  = Pcov_AcfValues::pcov_decode( $native, $entry['resolved']['field'], $entry['value'] );
			if ( ! metadata_exists( $target['kind'], $target['id'], $native['name'] ) || $reference !== $native['key'] || is_wp_error( $decoded ) || is_wp_error( $expected ) || $decoded !== $expected ) {
				return self::pcov_error( 'pcov_acf_persistence', 503 ); }
		}
		if ( $changes ) {
			foreach ( $form['schema']['fields'] as $field ) {
				$resolved = 'pcov_acf' === ( $field['binding']['adapter'] ?? null ) ? $this->pcov_resolve( $actor, $form, $saved['target'], $field, true, $context ) : null;
				if ( is_array( $resolved ) && 'taxonomy' === $resolved['native']['type'] && ! empty( $resolved['native']['save_terms'] ) ) {
					$field['binding']                = array(
						'kind' => 'taxonomy',
						'key'  => $resolved['native']['taxonomy'],
					);
					$term_form['schema']['fields'][] = $field; }
			}
			$assigned = ( new Pcov_ContentBindings() )->pcov_terms( $target['id'], $term_form, $changes );
			if ( is_wp_error( $assigned ) ) {
				return $assigned; }
			foreach ( $changes as $change ) {
				$ids = wp_get_object_terms( $target['id'], $change['taxonomy'], array( 'fields' => 'ids' ) );
				if ( is_wp_error( $ids ) || array_diff( $change['term_ids'], $ids ) ) {
					return self::pcov_error( 'pcov_acf_persistence', 503 ); }
			}
		}
		return true;
	}
	/**
	 * Seeds existing allocation ownership from native field metadata, never every assigned term.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current form.
	 * @param array $target Actual persisted target.
	 * @param array $original Original policy target.
	 * @param array $context Trusted command context.
	 * @return true|\WP_Error True after exact native allocation seed or a persistence refusal.
	 */
	private function pcov_seed_terms( array $actor, array $form, array $target, array $original, array $context ): true|\WP_Error {
		if ( 'post' !== $target['kind'] ) {
			return true; }
		$stored = get_post_meta( $target['id'], '_pcov_term_assignments', true );
		$stored = is_array( $stored ) ? $stored : array();
		$before = $stored;
		foreach ( $form['schema']['fields'] as $field ) {
			if ( 'pcov_acf' !== ( $field['binding']['adapter'] ?? null ) ) {
				continue; }
			$resolved = $this->pcov_resolve( $actor, $form, $original, $field, null === $original['id'], $context );
			if ( ! is_array( $resolved ) || 'taxonomy' !== $resolved['native']['type'] || empty( $resolved['native']['save_terms'] ) ) {
				continue; }
			$native  = $resolved['native'];
			$ids     = get_post_meta( $target['id'], $native['name'], true );
			$ids     = array_filter( array_map( 'intval', is_array( $ids ) ? $ids : array( $ids ) ), static fn( $id ) => $id > 0 );
			$current = wp_get_object_terms( $target['id'], $native['taxonomy'], array( 'fields' => 'ids' ) );
			if ( is_wp_error( $current ) ) {
				return $current; }
			$allocation                                 = array(
				'taxonomy' => $native['taxonomy'],
				'term_ids' => array_values( array_intersect( $current, $ids ) ),
			);
			$stored[ $form['form_id'] ][ $field['id'] ] = $allocation;
			$config                                     = $this->pcov_config();
			if ( is_wp_error( $config ) ) {
				return $config;
			}
			foreach ( $config['mappings'] as $mapping ) {
				if ( $mapping['acf_key'] === $native['key'] && ( $mapping['form_id'] !== $form['form_id'] || $mapping['field_id'] !== $field['id'] ) ) {
					// Two mappings of one native field share one current allocation, not competing ownership.
					unset( $stored[ $mapping['form_id'] ][ $mapping['field_id'] ] );
				}
			}
		}
		if ( $stored !== $before ) {
			update_post_meta( $target['id'], '_pcov_term_assignments', $stored );
			if ( get_post_meta( $target['id'], '_pcov_term_assignments', true ) !== $stored ) {
				return self::pcov_error( 'pcov_acf_persistence', 503 ); }
		}
		return true;
	}
	/**
	 * Resolves exact selected identity and repeats current object and field policy.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Saved form identity to reload.
	 * @param array $target Exact object or creation target.
	 * @param array $field Saved field to reload.
	 * @param bool  $write Whether edit authority is required.
	 * @param array $context Trusted service context.
	 * @return array|\WP_Error Exact current definition and typed native object selector.
	 */
	private function pcov_resolve( array $actor, array $form, array $target, array $field, bool $write, array $context ): array|\WP_Error {
		$config = $this->pcov_config();
		if ( is_wp_error( $config ) || ! $config['enabled'] || ! $this->pcov_available() ) {
			return self::pcov_error( 'pcov_acf_unavailable', 503 ); }
		if ( is_wp_error( $this->pcov_actor( $actor ) ) || ! is_int( $form['form_id'] ?? null ) || ! is_int( $form['revision'] ?? null ) || ! is_string( $field['id'] ?? null ) || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || ! in_array( $target['kind'] ?? null, array( 'post', 'user', 'term' ), true ) || ! is_string( $target['type'] ?? null ) || ! array_key_exists( 'id', $target ) || ! array_key_exists( 'revision', $target ) ) {
			return self::pcov_error(); }
		$loaded = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $loaded ) || ! is_array( $loaded ) || ( $loaded['revision'] ?? null ) !== $form['revision'] || 'enabled' !== ( $loaded['status'] ?? null ) || ( $loaded['target']['kind'] ?? null ) !== $target['kind'] || ( $loaded['target']['type'] ?? null ) !== $target['type'] ) {
			return self::pcov_error( 'pcov_acf_changed', 409 ); }
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $loaded['schema'] );
		if ( is_wp_error( $compiled ) || ! in_array( $field['id'], $compiled['roots'], true ) || ( $compiled['fields'][ $field['id'] ] ?? null ) !== $field ) {
			return self::pcov_error(); }
		if ( 'adapter' !== $field['binding']['kind'] || 'pcov_acf' !== ( $field['binding']['adapter'] ?? null ) || ( $write && ( $field['read_only'] || $field['hidden'] ) ) ) {
			return self::pcov_error(); }
		$mapping = null;
		foreach ( $config['mappings'] as $candidate ) {
			if ( $candidate['form_id'] === $loaded['form_id'] && $candidate['field_id'] === $field['id'] && $candidate['acf_key'] === $field['binding']['key'] ) {
				$mapping = $candidate; }
		}
		if ( null === $mapping ) {
			return self::pcov_error(); }
		$native = acf_get_field( $mapping['acf_key'] );
		$group  = is_array( $native ) ? acf_get_field_group( $native['parent'] ) : false;
		if ( ! is_array( $native ) || ! $this->pcov_safe_field( $native ) || ! is_array( $group ) || empty( $group['active'] ) || ! Pcov_AcfValues::pcov_compatible( $native, $field ) || $mapping['definition_hash'] !== $this->pcov_fingerprint( $native, $group ) ) {
			return self::pcov_error( 'pcov_acf_changed', 409 ); }
		if ( null === $target['id'] ) {
			if ( ! $write || null !== $target['revision'] ) {
				return self::pcov_error(); }
		} else {
			if ( ! is_int( $target['id'] ) || $target['id'] < 1 || ! is_int( $target['revision'] ) || $this->pcov_definitions->pcov_object_revision( $target['kind'], $target['id'] ) !== $target['revision'] ) {
				return self::pcov_error( 'pcov_acf_changed', 409 ); }
			$object = match ( $target['kind'] ) {
				'post' => get_post( $target['id'] ), 'user' => get_userdata( $target['id'] ), 'term' => get_term( $target['id'], $target['type'] ) };
			if ( ! is_object( $object ) || is_wp_error( $object ) || ( 'post' === $target['kind'] && $object->post_type !== $target['type'] ) || ( 'user' === $target['kind'] && 'user' !== $target['type'] ) ) {
				return self::pcov_error(); }
		}
		$operation = $this->pcov_operation( $actor, $target, $write );
		if ( ! $write && ! isset( $context['field_context'] ) ) {
			$context['field_context'] = 'post' === $target['kind'] ? 'post_edit' : ( 'term' === $target['kind'] ? 'term_edit' : 'profile_edit' );
		}
		$policy_context = array_merge(
			$context,
			array(
				'form'      => $loaded,
				'field_ids' => array_keys( $compiled['fields'] ),
			)
		);
		$decision       = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $policy_context );
		if ( is_wp_error( $decision ) || ( $decision['actor_key'] ?? null ) !== $actor['key'] || ( $decision['form_revision'] ?? null ) !== $loaded['revision'] || ! in_array( $field['id'], $decision['allowed_fields'] ?? array(), true ) ) {
			return is_wp_error( $decision ) ? $decision : self::pcov_error(); }
		$screen = match ( $target['kind'] ) {
			'post' => array(
				'post_id'   => $target['id'] ?? 0,
				'post_type' => $target['type'],
			), 'user' => array(
				'user_id'   => $target['id'] ?? 'new',
				'user_form' => null === $target['id'] ? 'add' : 'edit',
			), 'term' => array( 'taxonomy' => $target['type'] ) };
		if ( ! in_array( $group['key'], array_column( acf_get_field_groups( $screen ), 'key' ), true ) ) {
			return self::pcov_error(); }
		if ( 'taxonomy' === $native['type'] && ( 'post' !== $target['kind'] || ! taxonomy_exists( $native['taxonomy'] ) || ! is_object_in_taxonomy( $target['type'], $native['taxonomy'] ) || ( $write && ! empty( $native['load_terms'] ) && empty( $native['save_terms'] ) ) ) ) {
			return self::pcov_error(); }
		return array(
			'field'     => $field,
			'native'    => $native,
			'object_id' => $this->pcov_object_id( $target ),
		);
	}
	/**
	 * Intersects taxonomy IDs with the exact saved choice source.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $resolved Current native and form field.
	 * @param array $target Exact target.
	 * @param mixed $value Encoded ID or ID list.
	 * @param bool  $write Whether assignment authority and strict membership are required.
	 * @return mixed Safe selected IDs or refusal.
	 */
	private function pcov_taxonomy( array $actor, array $resolved, array $target, mixed $value, bool $write ): mixed {
		$field  = $resolved['field'];
		$native = $resolved['native'];
		$source = $field['options'][ $field['type'] ]['source'] ?? array();
		if ( 'taxonomy' !== ( $source['kind'] ?? null ) || ( $source['taxonomy'] ?? null ) !== $native['taxonomy'] ) {
			return self::pcov_error(); }
		$taxonomy = get_taxonomy( $native['taxonomy'] );
		if ( $write && ( ! $taxonomy || ! user_can( $actor['user_id'], $taxonomy->cap->assign_terms ) || ( null !== $target['id'] && ! user_can( $actor['user_id'], 'edit_post', $target['id'] ) ) ) ) {
			return self::pcov_error(); }
		$many      = in_array( $field['type'], array( 'multiselect', 'checkbox_group' ), true );
		$ids       = $many ? $value : ( '' === $value ? array() : array( $value ) );
		$permitted = array();
		foreach ( $ids as $id ) {
			$term    = get_term( $id, $native['taxonomy'] );
			$allowed = $term instanceof \WP_Term && ( ! isset( $source['allow_ids'] ) || in_array( $id, $source['allow_ids'], true ) ) && ! in_array( $id, $source['exclude_ids'] ?? array(), true );
			if ( ! $allowed && $write ) {
				return self::pcov_error(); }
			if ( $allowed ) {
				$permitted[] = $id; }
		}
		return $many ? $permitted : ( $permitted[0] ?? '' );
	}
	/**
	 * Revalidates exact issued current native identity.
	 *
	 * @since 0.1.0
	 * @param array $actor Previously issued actor.
	 * @return true|\WP_Error True for the same live native identity.
	 */
	private function pcov_actor( array $actor ): true|\WP_Error {
		$current = $this->pcov_actors->pcov_revalidate( $actor );
		return ! is_wp_error( $current ) && 'user' === ( $actor['kind'] ?? null ) && is_int( $actor['user_id'] ?? null ) && get_current_user_id() === $actor['user_id'] ? true : self::pcov_error();
	}
	/**
	 * Chooses only existing operations from trusted native facts.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $target Exact target.
	 * @param bool  $write Whether edit or create authority is required.
	 * @return string Fixed current policy operation.
	 */
	private function pcov_operation( array $actor, array $target, bool $write ): string {
		if ( 'user' === $target['kind'] ) {
			return null === $target['id'] ? 'pcov_user_create' : ( $actor['user_id'] === $target['id'] ? ( $write ? 'pcov_profile_edit' : 'pcov_profile_read' ) : 'pcov_user_edit' ); }
		$prefix = 'post' === $target['kind'] ? 'pcov_content_' : 'pcov_term_';
		return $prefix . ( $write ? ( null === $target['id'] ? 'create' : 'edit' ) : 'read' );
	}
	/**
	 * Encodes only the exact native object selector.
	 *
	 * @since 0.1.0
	 * @param array $target Trusted finite target.
	 * @return int|string Actual native post ID or user/term selector.
	 */
	private function pcov_object_id( array $target ): int|string {
		return 'post' === $target['kind'] ? ( $target['id'] ?? 0 ) : $target['kind'] . '_' . ( $target['id'] ?? 0 ); }
	/**
	 * Rejects nested, secret, system and unsupported fields.
	 *
	 * @since 0.1.0
	 * @param array $field Current native field definition.
	 * @return bool Whether an owner may explicitly select it.
	 */
	private function pcov_safe_field( array $field ): bool {
		return is_string( $field['key'] ?? null ) && 1 === preg_match( '/\Afield_[A-Za-z0-9_]{1,120}\z/D', $field['key'] ) && is_string( $field['name'] ?? null ) && Pcov_Profile::pcov_meta_key( $field['name'] ) && isset( Pcov_AcfValues::pcov_types()[ $field['type'] ?? '' ] ) && is_array( acf_get_field_group( $field['parent'] ?? 0 ) );
	}
	/**
	 * Fingerprints actual field and group rules without saved values.
	 *
	 * @since 0.1.0
	 * @param array $field Current native field.
	 * @param array $group Current parent group.
	 * @return string Stable current definition fingerprint.
	 */
	private function pcov_fingerprint( array $field, array $group ): string {
		unset( $field['value'], $field['prefix'] );
		return hash(
			'sha256',
			(string) wp_json_encode(
				array(
					'field'    => $field,
					'location' => $group['location'],
					'active'   => $group['active'],
				)
			)
		); }
	/**
	 * Reads current settings without an alternate authority store.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Validated current configuration.
	 */
	private function pcov_config(): array|\WP_Error {
		if ( null === $this->pcov_configuration ) {
			return self::pcov_error( 'pcov_acf_unavailable', 503 ); }
		$config = ( $this->pcov_configuration )();
		return is_wp_error( $config ) ? $config : ( is_array( $config ) ? self::pcov_validate_config( $config ) : self::pcov_error( 'pcov_acf_configuration', 503 ) );
	}
	/**
	 * Requires the inspected API generation without blanket type claims.
	 *
	 * @since 0.1.0
	 * @return bool Whether the selected native APIs are present.
	 */
	private function pcov_available(): bool {
		return defined( 'ACF_VERSION' ) && version_compare( ACF_VERSION, '6.8.13.1', '>=' ) && function_exists( 'acf_get_field' ) && function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_validate_value' ) && function_exists( 'acf_update_value' ) && function_exists( 'update_field' ) && function_exists( 'get_field' );
	}
	/**
	 * Returns a neutral error without native field values.
	 *
	 * @since 0.1.0
	 * @param string $code Stable identifier, default denied.
	 * @param int    $status HTTP status, default forbidden.
	 * @return \WP_Error Safe integration refusal.
	 */
	private static function pcov_error( string $code = 'pcov_acf_denied', int $status = 403 ): \WP_Error {
		return new \WP_Error( $code, __( 'This selected integration field is unavailable or changed. Reload the form or contact the site owner.', 'portalcove' ), array( 'status' => $status ) );
	}
}
