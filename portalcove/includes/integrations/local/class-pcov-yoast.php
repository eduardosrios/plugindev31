<?php
/**
 * Selected native Yoast SEO title and description compatibility.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keeps two selected SEO fields inside current form and native object authority. */
final class Pcov_Yoast implements Pcov_Adapter {
	/**
	 * Current native revisions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Same trusted actor issuer.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current native and field policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current saved form loader.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Protected configuration reader.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_configuration;
	/**
	 * Actual parent command and materialization guard.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_guard;
	/**
	 * Request-private one-use prepared plans.
	 *
	 * @var array
	 */
	private array $pcov_prepared = array();
	/**
	 * Whether this instance registered its baseline filter.
	 *
	 * @var bool
	 */
	private bool $pcov_registered = false;

	/**
	 * Receives real shared authority and finite server callbacks.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Native revision repository.
	 * @param Pcov_ActorResolver        $actors Same actor issuer.
	 * @param Pcov_Policy               $policy Current policy.
	 * @param Pcov_FormService          $forms Saved form service.
	 * @param callable|null             $configuration Reader():array|WP_Error; absent means disabled.
	 * @param callable|null             $guard Guard(actor,operation,form,target,context):true|WP_Error; required for effects.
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
	 * Lists only supported native properties and compatible typed controls.
	 *
	 * @since 0.1.0
	 * @return array Fixed property catalog, without saved values.
	 */
	public static function pcov_fields(): array {
		return array(
			'title'    => array( 'text' ),
			'metadesc' => array( 'text', 'textarea' ),
		);
	}

	/**
	 * Validates the finite saved binding without requiring the optional plugin to be active.
	 *
	 * @since 0.1.0
	 * @param array $field Current compiled field from the owner-authorized builder.
	 * @param array $target Saved native post target.
	 * @return true|\WP_Error Supported binding or refusal.
	 */
	public static function pcov_field_configuration( array $field, array $target ): true|\WP_Error {
		$type = get_post_type_object( $target['type'] ?? '' );
		return 'post' === ( $target['kind'] ?? null ) && $type && $type->public && is_post_type_viewable( $type ) && 'adapter' === ( $field['binding']['kind'] ?? null ) && 'pcov_yoast' === ( $field['binding']['adapter'] ?? null ) && in_array( $field['type'] ?? '', self::pcov_fields()[ $field['binding']['key'] ?? '' ] ?? array(), true ) ? true : self::pcov_error( 'pcov_yoast_configuration', 422 );
	}

	/**
	 * Validates owner-selected mappings without enabling unrelated forms.
	 *
	 * @since 0.1.0
	 * @param array $config Enabled flag and explicit form/field/key mappings.
	 * @return array|\WP_Error Finite configuration or refusal.
	 */
	public static function pcov_validate_config( array $config ): array|\WP_Error {
		if ( array_diff( array_keys( $config ), array( 'enabled', 'mappings' ) ) || ! is_bool( $config['enabled'] ?? null ) || ! is_array( $config['mappings'] ?? null ) || ! array_is_list( $config['mappings'] ) || count( $config['mappings'] ) > 200 ) {
			return self::pcov_error( 'pcov_yoast_configuration', 422 );
		}
		$keys = array_keys( self::pcov_fields() );
		$seen = array();
		foreach ( $config['mappings'] as $mapping ) {
			if ( ! is_array( $mapping ) || array_diff( array_keys( $mapping ), array( 'form_id', 'field_id', 'key' ) ) || ! is_int( $mapping['form_id'] ?? null ) || $mapping['form_id'] < 1 || ! is_string( $mapping['field_id'] ?? null ) || ! preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $mapping['field_id'] ) || ! in_array( $mapping['key'] ?? null, $keys, true ) ) {
				return self::pcov_error( 'pcov_yoast_configuration', 422 );
			}
			foreach ( array( $mapping['form_id'] . ':field:' . $mapping['field_id'], $mapping['form_id'] . ':key:' . $mapping['key'] ) as $slot ) {
				if ( isset( $seen[ $slot ] ) ) {
					return self::pcov_error( 'pcov_yoast_configuration', 422 );
				}
				$seen[ $slot ] = true;
			}
		}
		return $config;
	}

	/**
	 * Reports switch and actual installed API availability.
	 *
	 * @since 0.1.0
	 * @return array Value-free dashboard facts.
	 */
	public function pcov_status(): array {
		$config    = $this->pcov_config();
		$enabled   = ! is_wp_error( $config ) && $config['enabled'];
		$available = $this->pcov_available();
		return array(
			'key'       => 'pcov_yoast',
			'enabled'   => $enabled,
			'available' => $available,
			'version'   => defined( 'WPSEO_VERSION' ) ? WPSEO_VERSION : null,
			'warning'   => is_wp_error( $config ) || ( $enabled && ! $available ) ? __( 'SEO fields are unavailable. Check the connection settings and the installed Yoast SEO plugin.', 'portalcove' ) : '',
		);
	}

	/**
	 * Registers a read handler; no native SEO save hook is registered.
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
	 * Leaves all other adapter baselines intact.
	 *
	 * @since 0.1.0
	 * @param mixed  $previous Earlier result.
	 * @param string $adapter Saved adapter identifier.
	 * @param array  $field Current saved field.
	 * @param array  $actor Current issued actor.
	 * @param array  $form Current form.
	 * @param array  $target Native target.
	 * @param array  $context Trusted service context; default empty.
	 * @return mixed Existing result or typed native read/refusal.
	 */
	public function pcov_baseline( mixed $previous, string $adapter, array $field, array $actor, array $form, array $target, array $context = array() ): mixed {
		return 'pcov_yoast' === $adapter ? $this->pcov_read( $actor, $form, $target, $field, $context ) : $previous;
	}

	/**
	 * Implements fixed prepare/apply actions from the owning content service.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed server action.
	 * @param array  $actor Current issued actor.
	 * @param array  $form Saved form.
	 * @param array  $target Exact native target.
	 * @param array  $data Typed entries or private handle.
	 * @param array  $context Trusted command context.
	 * @return array|true|\WP_Error Prepared plan or observed application/refusal.
	 */
	public function pcov_binding( string $action, array $actor, array $form, array $target, array $data, array $context ): array|true|\WP_Error {
		return match ( $action ) {
			'prepare' => $this->pcov_prepare( $actor, $form, $target, $data, $context ),
			'apply' => $this->pcov_apply( $actor, $form, $target, $data, $context ),
			default => self::pcov_error(),
		};
	}

	/**
	 * Implements the shared adapter interface with a finite envelope.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $request Fixed action/form/target/data envelope.
	 * @param array $context Trusted service context.
	 * @return array|\WP_Error Actual result or refusal.
	 */
	public function pcov_execute( array $actor, array $request, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $request ), array( 'action', 'form', 'target', 'data' ) ) || ! is_string( $request['action'] ?? null ) || ! is_array( $request['form'] ?? null ) || ! is_array( $request['target'] ?? null ) || ! is_array( $request['data'] ?? null ) ) {
			return self::pcov_error();
		}
		$result = $this->pcov_binding( $request['action'], $actor, $request['form'], $request['target'], $request['data'], $context );
		return is_wp_error( $result ) ? $result : ( true === $result ? array( 'applied' => true ) : $result );
	}

	/**
	 * Reopens one selected field through current native and form policy.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued actor.
	 * @param array $form Current saved form.
	 * @param array $target Actual native post and logical revision.
	 * @param array $field Current saved root field.
	 * @param array $context Trusted context; default empty.
	 * @return array|\WP_Error Exists/value pair or refusal.
	 */
	public function pcov_read( array $actor, array $form, array $target, array $field, array $context = array() ): array|\WP_Error {
		$resolved = $this->pcov_resolve( $actor, $form, $target, $field, false, $context );
		if ( is_wp_error( $resolved ) ) {
			return $resolved; }
		$key   = $field['binding']['key'];
		$value = \WPSEO_Meta::get_value( $key, $target['id'] );
		return is_string( $value ) ? array(
			'exists' => true,
			'value'  => $value,
		) : self::pcov_error( 'pcov_yoast_value', 503 );
	}

	/**
	 * Validates all selected changes before issuing a one-use request-private handle.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Original native target.
	 * @param array $entries Typed validated root entries keyed by field ID.
	 * @param array $context Actual parent command context.
	 * @return array|\WP_Error Private handle or refusal, without persistence.
	 */
	public function pcov_prepare( array $actor, array $form, array $target, array $entries, array $context ): array|\WP_Error {
		if ( ! $entries || count( $entries ) > 2 || null === $this->pcov_guard ) {
			return self::pcov_error( 'pcov_yoast_command_required', 403 ); }
		$guard = ( $this->pcov_guard )( $actor, $context['operation'] ?? '', $form, $target, $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : self::pcov_error(); }
		$values = array();
		foreach ( $entries as $id => $entry ) {
			if ( ! is_array( $entry ) || array_diff( array_keys( $entry ), array( 'field', 'value', 'clear' ) ) || ! is_array( $entry['field'] ?? null ) || ! is_bool( $entry['clear'] ?? null ) || ! array_key_exists( 'value', $entry ) || ( $entry['field']['id'] ?? null ) !== $id ) {
				return self::pcov_error(); }
			$resolved = $this->pcov_resolve( $actor, $form, $target, $entry['field'], true, $context );
			if ( is_wp_error( $resolved ) ) {
				return $resolved; }
			$key   = $entry['field']['binding']['key'];
			$value = $entry['clear'] ? '' : $entry['value'];
			if ( array_key_exists( $key, $values ) || ! is_string( $value ) || strlen( $value ) > 20000 ) {
				return self::pcov_error( 'pcov_yoast_value', 422 ); }
			$values[ $key ] = $value;
		}
		$handle                         = wp_generate_password( 40, false, false );
		$this->pcov_prepared[ $handle ] = array(
			'actor'   => $actor,
			'form'    => $form,
			'target'  => $target,
			'context' => $context,
			'entries' => $entries,
			'values'  => $values,
		);
		return array( 'handle' => $handle );
	}

	/**
	 * Applies selected native title and description metadata once.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Same current saved form.
	 * @param array $target Materialized native target.
	 * @param array $prepared Exact request-private handle.
	 * @param array $context Same actual command context.
	 * @return true|\WP_Error True after observed persistence; errors require parent reconciliation.
	 */
	public function pcov_apply( array $actor, array $form, array $target, array $prepared, array $context ): true|\WP_Error {
		$handle = $prepared['handle'] ?? null;
		if ( array( 'handle' ) !== array_keys( $prepared ) || ! is_string( $handle ) || ! isset( $this->pcov_prepared[ $handle ] ) || null === $this->pcov_guard ) {
			return self::pcov_error( 'pcov_yoast_command_required', 403 ); }
		$saved = $this->pcov_prepared[ $handle ];
		unset( $this->pcov_prepared[ $handle ] );
		if ( $saved['actor'] !== $actor || $saved['form'] !== $form || $saved['context'] !== $context || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || ! is_int( $target['id'] ?? null ) || $target['id'] < 1 || ! is_int( $target['revision'] ?? null ) || $target['revision'] < 1 || $this->pcov_definitions->pcov_object_revision( 'post', $target['id'] ) !== $target['revision'] || ( $target['kind'] ?? null ) !== $saved['target']['kind'] || ( $target['type'] ?? null ) !== $saved['target']['type'] || ( null !== $saved['target']['id'] && ( $target['id'] !== $saved['target']['id'] || ( $target['revision'] ?? null ) !== $saved['target']['revision'] ) ) || get_post_type( $target['id'] ) !== $target['type'] || ! user_can( $actor['user_id'], 'edit_post', $target['id'] ) ) {
			return self::pcov_error(); }
		$guard = ( $this->pcov_guard )( $actor, $context['operation'] ?? '', $form, $target, $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : self::pcov_error(); }
		$normalized = array();
		foreach ( $saved['entries'] as $entry ) {
			$resolved = $this->pcov_resolve( $actor, $form, $saved['target'], $entry['field'], true, $context );
			if ( is_wp_error( $resolved ) ) {
				return $resolved; }
			$key   = $entry['field']['binding']['key'];
			$value = \WPSEO_Meta::sanitize_post_meta( $saved['values'][ $key ], '_yoast_wpseo_' . $key );
			if ( ! is_string( $value ) ) {
				return self::pcov_error( 'pcov_yoast_value', 422 ); }
			$normalized[ $key ] = $value;
		}
		foreach ( $saved['values'] as $key => $value ) {
			// The native setter owns slashing, registered sanitization and default-row removal.
			\WPSEO_Meta::set_value( $key, $value, $target['id'] );
			// Native setters can return false for an unchanged value; verify the observed value.
			if ( \WPSEO_Meta::get_value( $key, $target['id'] ) !== $normalized[ $key ] ) {
				return self::pcov_error( 'pcov_yoast_persistence_uncertain', 503 ); }
		}
		return true;
	}

	/**
	 * Revalidates saved selection, actor, revision and per-field native authority.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native actor.
	 * @param array $form Current form identity.
	 * @param array $target Original native target.
	 * @param array $field Saved root field.
	 * @param bool  $write Whether a write is requested.
	 * @param array $context Trusted service context.
	 * @return array|\WP_Error Current compiled field or refusal.
	 */
	private function pcov_resolve( array $actor, array $form, array $target, array $field, bool $write, array $context ): array|\WP_Error {
		$config = $this->pcov_config();
		if ( is_wp_error( $config ) || ! $config['enabled'] || ! $this->pcov_available() ) {
			return self::pcov_error( 'pcov_yoast_unavailable', 503 );
		}
		$issued = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $issued ) || 'user' !== ( $actor['kind'] ?? null ) || ! is_int( $actor['user_id'] ?? null ) || get_current_user_id() !== $actor['user_id'] || ! is_int( $form['form_id'] ?? null ) || ! is_int( $form['revision'] ?? null ) || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || 'post' !== ( $target['kind'] ?? null ) || ! is_string( $target['type'] ?? null ) || ! \WPSEO_Post_Type::is_post_type_accessible( $target['type'] ) || ! array_key_exists( 'id', $target ) || ! array_key_exists( 'revision', $target ) ) {
			return self::pcov_error();
		}
		$loaded = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $loaded ) || 'enabled' !== ( $loaded['status'] ?? null ) || ( $loaded['target']['kind'] ?? null ) !== 'post' || ( $loaded['target']['type'] ?? null ) !== $target['type'] || $loaded['revision'] !== $form['revision'] ) {
			return self::pcov_error( 'pcov_yoast_changed', 409 );
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $loaded['schema'] );
		$key      = $field['binding']['key'] ?? '';
		if ( is_wp_error( $compiled ) || ! in_array( $field['id'] ?? '', $compiled['roots'], true ) || ( $compiled['fields'][ $field['id'] ] ?? null ) !== $field || 'adapter' !== ( $field['binding']['kind'] ?? null ) || 'pcov_yoast' !== ( $field['binding']['adapter'] ?? null ) || ! in_array( $field['type'], self::pcov_fields()[ $key ] ?? array(), true ) || ( $write && ( $field['hidden'] || $field['read_only'] ) ) ) {
			return self::pcov_error();
		}
		$selected = false;
		foreach ( $config['mappings'] as $mapping ) {
			$selected = $selected || ( $mapping['form_id'] === $loaded['form_id'] && $mapping['field_id'] === $field['id'] && $mapping['key'] === $key );
		}
		if ( ! $selected ) {
			return self::pcov_error();
		}
		if ( null === $target['id'] ) {
			if ( ! $write || null !== $target['revision'] ) {
				return self::pcov_error();
			}
		} elseif ( ! is_int( $target['id'] ) || $target['id'] < 1 || ! is_int( $target['revision'] ) || $this->pcov_definitions->pcov_object_revision( 'post', $target['id'] ) !== $target['revision'] || get_post_type( $target['id'] ) !== $target['type'] ) {
			return self::pcov_error( 'pcov_yoast_changed', 409 );
		}
		if ( null !== $target['id'] && ! user_can( $actor['user_id'], 'edit_post', $target['id'] ) ) {
			return self::pcov_error();
		}
		$operation            = $write ? ( null === $target['id'] ? 'pcov_content_create' : 'pcov_content_edit' ) : 'pcov_content_read';
		$context['form']      = $loaded;
		$context['field_ids'] = array_keys( $compiled['fields'] );
		if ( ! $write && ! isset( $context['field_context'] ) ) {
			$context['field_context'] = 'post_edit';
		}
		$decision = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
		return ! is_wp_error( $decision ) && ( $decision['actor_key'] ?? null ) === $actor['key'] && ( $decision['form_revision'] ?? null ) === $loaded['revision'] && in_array( $field['id'], $decision['allowed_fields'] ?? array(), true ) ? $field : ( is_wp_error( $decision ) ? $decision : self::pcov_error() );
	}

	/**
	 * Reads the fixed protected configuration callback.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Valid current settings or refusal.
	 */
	private function pcov_config(): array|\WP_Error {
		$config = null === $this->pcov_configuration ? array(
			'enabled'  => false,
			'mappings' => array(),
		) : ( $this->pcov_configuration )();
		return is_wp_error( $config ) ? $config : ( is_array( $config ) ? self::pcov_validate_config( $config ) : self::pcov_error( 'pcov_yoast_configuration', 503 ) );
	}

	/**
	 * Requires the inspected, initialized native metadata API generation.
	 *
	 * @since 0.1.0
	 * @return bool Whether the inspected, initialized native metadata APIs are available.
	 */
	private function pcov_available(): bool {
		return defined( 'WPSEO_VERSION' ) && version_compare( WPSEO_VERSION, '29.1', '>=' ) && class_exists( '\WPSEO_Meta' ) && class_exists( '\WPSEO_Post_Type' ) && is_callable( array( '\WPSEO_Meta', 'get_value' ) ) && is_callable( array( '\WPSEO_Meta', 'set_value' ) ) && is_callable( array( '\WPSEO_Meta', 'sanitize_post_meta' ) ) && isset( \WPSEO_Meta::$fields_index['_yoast_wpseo_title'], \WPSEO_Meta::$fields_index['_yoast_wpseo_metadesc'] ) && array_key_exists( '_yoast_wpseo_title', \WPSEO_Meta::$defaults ) && array_key_exists( '_yoast_wpseo_metadesc', \WPSEO_Meta::$defaults );
	}

	/**
	 * Returns a neutral translated refusal without SEO or entity values.
	 *
	 * @since 0.1.0
	 * @param string $code Stable identifier; default denied.
	 * @param int    $status HTTP status; default forbidden.
	 * @return \WP_Error Safe integration error.
	 */
	private static function pcov_error( string $code = 'pcov_yoast_denied', int $status = 403 ): \WP_Error {
		return new \WP_Error( $code, __( 'These SEO fields are unavailable or changed. Reload the form or contact the site owner.', 'portalcove' ), array( 'status' => $status ) );
	}
}
