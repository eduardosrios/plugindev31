<?php
/**
 * Explicit local event, venue and organizer field compatibility.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keeps selected local event fields inside existing form and object authority. */
final class Pcov_Events implements Pcov_Adapter {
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
	 * @return array Post type keyed property catalogs, without saved values.
	 */
	public static function pcov_fields(): array {
		return array(
			'tribe_events'    => array(
				'start_date'    => array( 'date' ),
				'start_time'    => array( 'time' ),
				'end_date'      => array( 'date' ),
				'end_time'      => array( 'time' ),
				'timezone'      => array( 'text', 'select' ),
				'all_day'       => array( 'checkbox' ),
				'venue_id'      => array( 'select' ),
				'organizer_ids' => array( 'multiselect' ),
			),
			'tribe_venue'     => array(
				'address'        => array( 'text', 'textarea' ),
				'city'           => array( 'text' ),
				'state_province' => array( 'text' ),
				'postal_code'    => array( 'text' ),
				'country'        => array( 'text', 'select' ),
				'phone'          => array( 'text' ),
				'website'        => array( 'url' ),
			),
			'tribe_organizer' => array(
				'phone'   => array( 'text' ),
				'website' => array( 'url' ),
				'email'   => array( 'email' ),
			),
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
		return 'post' === ( $target['kind'] ?? null ) && 'adapter' === ( $field['binding']['kind'] ?? null ) && 'pcov_events' === ( $field['binding']['adapter'] ?? null ) && in_array( $field['type'] ?? '', self::pcov_fields()[ $target['type'] ?? '' ][ $field['binding']['key'] ?? '' ] ?? array(), true ) ? true : self::pcov_error( 'pcov_events_configuration', 422 );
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
			return self::pcov_error( 'pcov_events_configuration', 422 );
		}
		$keys = array_unique( array_merge( ...array_values( array_map( 'array_keys', self::pcov_fields() ) ) ) );
		$seen = array();
		foreach ( $config['mappings'] as $mapping ) {
			if ( ! is_array( $mapping ) || array_diff( array_keys( $mapping ), array( 'form_id', 'field_id', 'key' ) ) || ! is_int( $mapping['form_id'] ?? null ) || $mapping['form_id'] < 1 || ! is_string( $mapping['field_id'] ?? null ) || ! preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $mapping['field_id'] ) || ! in_array( $mapping['key'] ?? null, $keys, true ) ) {
				return self::pcov_error( 'pcov_events_configuration', 422 );
			}
			foreach ( array( $mapping['form_id'] . ':field:' . $mapping['field_id'], $mapping['form_id'] . ':key:' . $mapping['key'] ) as $slot ) {
				if ( isset( $seen[ $slot ] ) ) {
					return self::pcov_error( 'pcov_events_configuration', 422 );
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
			'key'       => 'pcov_events',
			'enabled'   => $enabled,
			'available' => $available,
			'version'   => defined( 'Tribe__Events__Main::VERSION' ) ? \Tribe__Events__Main::VERSION : null,
			'warning'   => is_wp_error( $config ) || ( $enabled && ! $available ) ? __( 'Event fields are unavailable. Check the integration settings and the installed Events Calendar plugin.', 'portalcove' ) : '',
		);
	}

	/**
	 * Registers a read handler; no native event save hook is registered.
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
		return 'pcov_events' === $adapter ? $this->pcov_read( $actor, $form, $target, $field, $context ) : $previous;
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
			return $resolved;
		}
		$value = $this->pcov_value( $target['id'], $target['type'], $field['binding']['key'] );
		if ( in_array( $field['binding']['key'], array( 'venue_id', 'organizer_ids' ), true ) ) {
			$value = $this->pcov_links( $actor, $field, $value, false );
		}
		return is_wp_error( $value ) ? $value : array(
			'exists' => true,
			'value'  => $value,
		);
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
		if ( ! $entries || count( $entries ) > 200 ) {
			return self::pcov_error();
		}
		$values = array();
		foreach ( $entries as $id => $entry ) {
			if ( ! is_array( $entry ) || array_diff( array_keys( $entry ), array( 'field', 'value', 'clear' ) ) || ! is_array( $entry['field'] ?? null ) || ! is_bool( $entry['clear'] ?? null ) || ! array_key_exists( 'value', $entry ) || ( $entry['field']['id'] ?? null ) !== $id ) {
				return self::pcov_error();
			}
			$resolved = $this->pcov_resolve( $actor, $form, $target, $entry['field'], true, $context );
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
			$key = $entry['field']['binding']['key'];
			if ( array_key_exists( $key, $values ) ) {
				return self::pcov_error();
			}
			$value = $entry['clear'] ? ( 'all_day' === $key ? false : ( 'organizer_ids' === $key ? array() : '' ) ) : $entry['value'];
			$value = $this->pcov_typed( $key, $value );
			if ( ! is_wp_error( $value ) && in_array( $key, array( 'venue_id', 'organizer_ids' ), true ) ) {
				$value = $this->pcov_links( $actor, $entry['field'], $value, true );
			}
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$values[ $key ] = $value;
		}
		$plan = $this->pcov_plan( $target, $values );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$handle                         = wp_generate_password( 40, false, false );
		$this->pcov_prepared[ $handle ] = array(
			'actor'   => $actor,
			'form'    => $form,
			'target'  => $target,
			'context' => $context,
			'entries' => $entries,
			'values'  => $values,
			'plan'    => $plan,
		);
		return array( 'handle' => $handle );
	}

	/**
	 * Applies selected metadata and native occurrence synchronization once.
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
			return self::pcov_error( 'pcov_events_command_required', 403 );
		}
		$saved = $this->pcov_prepared[ $handle ];
		unset( $this->pcov_prepared[ $handle ] );
		if ( $saved['actor'] !== $actor || $saved['form'] !== $form || $saved['context'] !== $context || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || ! is_int( $target['id'] ?? null ) || $target['id'] < 1 || $target['kind'] !== $saved['target']['kind'] || $target['type'] !== $saved['target']['type'] || ( null !== $saved['target']['id'] && ( $target['id'] !== $saved['target']['id'] || $target['revision'] !== $saved['target']['revision'] ) ) || get_post_type( $target['id'] ) !== $target['type'] ) {
			return self::pcov_error();
		}
		$guard = ( $this->pcov_guard )( $actor, $context['operation'] ?? '', $form, $target, $context );
		if ( true !== $guard ) {
			return is_wp_error( $guard ) ? $guard : self::pcov_error();
		}
		foreach ( $saved['entries'] as $entry ) {
			$resolved = $this->pcov_resolve( $actor, $form, $saved['target'], $entry['field'], true, $context );
			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}
			$key = $entry['field']['binding']['key'];
			if ( in_array( $key, array( 'venue_id', 'organizer_ids' ), true ) && is_wp_error( $this->pcov_links( $actor, $entry['field'], $saved['values'][ $key ], true ) ) ) {
				return self::pcov_error( 'pcov_events_changed', 409 );
			}
		}
		$current = $this->pcov_plan( $saved['target'], $saved['values'] );
		if ( is_wp_error( $current ) || $current !== $saved['plan'] ) {
			return self::pcov_error( 'pcov_events_changed', 409 );
		}
		foreach ( $current as $key => $value ) {
			if ( '_EventOrganizerID' === $key ) {
				delete_post_meta( $target['id'], $key );
				foreach ( $value as $id ) {
					add_post_meta( $target['id'], $key, $id );
				}
			} else {
				update_post_meta( $target['id'], $key, wp_slash( $value ) );
			}
			$actual = '_EventOrganizerID' === $key ? array_map( 'intval', get_post_meta( $target['id'], $key, false ) ) : (string) get_post_meta( $target['id'], $key, true );
			if ( ( '_EventOrganizerID' === $key ? $value : (string) $value ) !== $actual ) {
				return self::pcov_error( 'pcov_events_persistence_uncertain', 503 );
			}
		}
		if ( 'tribe_events' === $target['type'] ) {
			$updated = tribe( \TEC\Events\Custom_Tables\V1\Repository\Events::class )->update( $target['id'], array() );
			if ( $updated !== $target['id'] || ! \TEC\Events\Custom_Tables\V1\Models\Event::find( $target['id'], 'post_id' ) ) {
				return self::pcov_error( 'pcov_events_persistence_uncertain', 503 );
			}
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
			return self::pcov_error( 'pcov_events_unavailable', 503 );
		}
		$issued = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $issued ) || 'user' !== ( $actor['kind'] ?? null ) || ! is_int( $actor['user_id'] ?? null ) || get_current_user_id() !== $actor['user_id'] || ! is_int( $form['form_id'] ?? null ) || ! is_int( $form['revision'] ?? null ) || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || 'post' !== ( $target['kind'] ?? null ) || ! isset( self::pcov_fields()[ $target['type'] ?? '' ] ) || ! array_key_exists( 'id', $target ) || ! array_key_exists( 'revision', $target ) ) {
			return self::pcov_error();
		}
		$loaded = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $loaded ) || 'enabled' !== ( $loaded['status'] ?? null ) || ( $loaded['target']['kind'] ?? null ) !== 'post' || ( $loaded['target']['type'] ?? null ) !== $target['type'] || $loaded['revision'] !== $form['revision'] ) {
			return self::pcov_error( 'pcov_events_changed', 409 );
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $loaded['schema'] );
		$key      = $field['binding']['key'] ?? '';
		if ( is_wp_error( $compiled ) || ! in_array( $field['id'] ?? '', $compiled['roots'], true ) || ( $compiled['fields'][ $field['id'] ] ?? null ) !== $field || 'adapter' !== ( $field['binding']['kind'] ?? null ) || 'pcov_events' !== ( $field['binding']['adapter'] ?? null ) || ! in_array( $field['type'], self::pcov_fields()[ $target['type'] ][ $key ] ?? array(), true ) || ( $write && ( $field['hidden'] || $field['read_only'] ) ) ) {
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
			return self::pcov_error( 'pcov_events_changed', 409 );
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
	 * Produces an allowlisted native metadata patch through the installed repository.
	 *
	 * @since 0.1.0
	 * @param array $target Original authorized native target.
	 * @param array $values Selected typed values only.
	 * @return array|\WP_Error Exact metadata writes or validation error.
	 */
	private function pcov_plan( array $target, array $values ): array|\WP_Error {
		$id = $target['id'] ?? 0;
		if ( 'tribe_events' !== $target['type'] ) {
			$aliases = 'tribe_venue' === $target['type'] ? array(
				'address'        => '_VenueAddress',
				'city'           => '_VenueCity',
				'state_province' => '_VenueStateProvince',
				'postal_code'    => '_VenueZip',
				'country'        => '_VenueCountry',
				'phone'          => '_VenuePhone',
				'website'        => '_VenueURL',
			) : array(
				'phone'   => '_OrganizerPhone',
				'website' => '_OrganizerWebsite',
				'email'   => '_OrganizerEmail',
			);
			$result  = array();
			foreach ( $values as $key => $value ) {
				$result[ $aliases[ $key ] ] = $value;
			}
			return $result;
		}
		$dates  = array( 'start_date', 'start_time', 'end_date', 'end_time', 'timezone', 'all_day' );
		$result = array();
		if ( 0 === $id || array_intersect( array_keys( $values ), $dates ) ) {
			$merged = array();
			foreach ( $dates as $key ) {
				$merged[ $key ] = array_key_exists( $key, $values ) ? $values[ $key ] : ( $id > 0 ? $this->pcov_value( $id, 'tribe_events', $key ) : ( 'all_day' === $key ? false : ( 'timezone' === $key ? wp_timezone()->getName() : '' ) ) );
			}
			try {
				$zone         = new \DateTimeZone( $merged['timezone'] );
				$start        = $merged['start_date'] . ' ' . ( $merged['all_day'] ? '00:00:00' : $this->pcov_seconds( $merged['start_time'] ) );
				$end          = $merged['end_date'] . ' ' . ( $merged['all_day'] ? '23:59:59' : $this->pcov_seconds( $merged['end_time'] ) );
				$start_object = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $start, $zone );
				$end_object   = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $end, $zone );
				if ( ! $start_object || ! $end_object || $start_object->format( 'Y-m-d H:i:s' ) !== $start || $end_object->format( 'Y-m-d H:i:s' ) !== $end || $end_object < $start_object ) {
					return self::pcov_error( 'pcov_events_dates', 422 );
				}
				$repository = tribe_events()->set_args(
					array(
						'start_date' => $start,
						'end_date'   => $end,
						'timezone'   => $zone->getName(),
						'all_day'    => $merged['all_day'],
					)
				);
				$normalized = $repository->filter_postarr_for_update( $repository->build_postarr( $id ), $id );
			} catch ( \Exception $exception ) {
				return self::pcov_error( 'pcov_events_dates', 422 );
			}
			$meta = is_array( $normalized ) ? ( $normalized['meta_input'] ?? array() ) : array();
			if ( ( $meta['_EventStartDate'] ?? null ) !== $start || ( $meta['_EventEndDate'] ?? null ) !== $end || ( $meta['_EventStartDateUTC'] ?? null ) !== $start_object->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) || ( $meta['_EventEndDateUTC'] ?? null ) !== $end_object->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) ) {
				return self::pcov_error( 'pcov_events_dates', 422 );
			}
			foreach ( array( '_EventStartDate', '_EventEndDate', '_EventStartDateUTC', '_EventEndDateUTC', '_EventDuration', '_EventTimezone', '_EventTimezoneAbbr' ) as $key ) {
				if ( ! array_key_exists( $key, $meta ) ) {
					return self::pcov_error( 'pcov_events_dates', 422 );
				}
				$result[ $key ] = $meta[ $key ];
			}
			$result['_EventAllDay'] = $merged['all_day'] ? 'yes' : '';
		}
		if ( array_key_exists( 'venue_id', $values ) ) {
			$result['_EventVenueID'] = '' === $values['venue_id'] ? '' : (int) $values['venue_id'];
		}
		if ( array_key_exists( 'organizer_ids', $values ) ) {
			$result['_EventOrganizerID'] = array_map( 'intval', $values['organizer_ids'] );
		}
		return $result;
	}

	/**
	 * Reads only a fixed native property into its existing typed control.
	 *
	 * @since 0.1.0
	 * @param int    $id Actual authorized post ID.
	 * @param string $type Existing native post type.
	 * @param string $key Selected finite property.
	 * @return mixed Typed control value, never arbitrary metadata.
	 */
	private function pcov_value( int $id, string $type, string $key ): mixed {
		if ( 'tribe_events' === $type ) {
			if ( in_array( $key, array( 'start_date', 'start_time', 'end_date', 'end_time' ), true ) ) {
				$value = (string) get_post_meta( $id, str_starts_with( $key, 'start_' ) ? '_EventStartDate' : '_EventEndDate', true );
				return str_ends_with( $key, '_date' ) ? substr( $value, 0, 10 ) : substr( $value, 11, 8 );
			}
			return match ( $key ) {
				'all_day' => tribe_is_truthy( get_post_meta( $id, '_EventAllDay', true ) ),
				'timezone' => (string) get_post_meta( $id, '_EventTimezone', true ),
				'venue_id' => (string) get_post_meta( $id, '_EventVenueID', true ),
				'organizer_ids' => array_map( 'strval', array_values( array_filter( array_map( 'intval', get_post_meta( $id, '_EventOrganizerID', false ) ) ) ) ),
				default => '',
			};
		}
		$map = 'tribe_venue' === $type ? array(
			'address'        => '_VenueAddress',
			'city'           => '_VenueCity',
			'state_province' => '_VenueStateProvince',
			'postal_code'    => '_VenueZip',
			'country'        => '_VenueCountry',
			'phone'          => '_VenuePhone',
			'website'        => '_VenueURL',
		) : array(
			'phone'   => '_OrganizerPhone',
			'website' => '_OrganizerWebsite',
			'email'   => '_OrganizerEmail',
		);
		return (string) get_post_meta( $id, $map[ $key ], true );
	}

	/**
	 * Rejects malformed native values even when called outside HTTP.
	 *
	 * @since 0.1.0
	 * @param string $key Selected fixed native property.
	 * @param mixed  $value Typed validated value or explicit clear.
	 * @return mixed Safe normalized value or refusal.
	 */
	private function pcov_typed( string $key, mixed $value ): mixed {
		if ( 'all_day' === $key ) {
			return is_bool( $value ) ? $value : self::pcov_error( 'pcov_events_value', 422 );
		}
		if ( 'organizer_ids' === $key ) {
			return is_array( $value ) && array_is_list( $value ) && count( $value ) <= 100 && count( array_unique( $value, SORT_REGULAR ) ) === count( $value ) ? $value : self::pcov_error( 'pcov_events_value', 422 );
		}
		if ( ! is_string( $value ) || strlen( $value ) > 2000 ) {
			return self::pcov_error( 'pcov_events_value', 422 );
		}
		if ( in_array( $key, array( 'start_date', 'end_date' ), true ) && ! preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $value ) ) {
			return self::pcov_error( 'pcov_events_dates', 422 );
		}
		if ( in_array( $key, array( 'start_time', 'end_time' ), true ) && '' !== $value && ! preg_match( '/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/D', $value ) ) {
			return self::pcov_error( 'pcov_events_dates', 422 );
		}
		if ( 'timezone' === $key && ( '' === $value || strlen( $value ) > 100 ) ) {
			return self::pcov_error( 'pcov_events_dates', 422 );
		}
		if ( 'website' === $key && '' !== $value && ( esc_url_raw( $value, array( 'http', 'https' ) ) !== $value || ! wp_parse_url( $value, PHP_URL_HOST ) || null !== wp_parse_url( $value, PHP_URL_USER ) || null !== wp_parse_url( $value, PHP_URL_PASS ) ) ) {
			return self::pcov_error( 'pcov_events_value', 422 );
		}
		if ( 'email' === $key && '' !== $value && ! is_email( $value ) ) {
			return self::pcov_error( 'pcov_events_value', 422 );
		}
		return $value;
	}

	/**
	 * Intersects linked IDs with saved choices and current native entity permissions.
	 *
	 * @since 0.1.0
	 * @param array $actor Current native actor.
	 * @param array $field Exact saved select or multiselect field.
	 * @param mixed $value Typed ID string or list.
	 * @param bool  $write Whether changes require edit authority and strict membership.
	 * @return mixed Authorized IDs or refusal.
	 */
	private function pcov_links( array $actor, array $field, mixed $value, bool $write ): mixed {
		$many    = 'organizer_ids' === $field['binding']['key'];
		$ids     = $many ? $value : ( '' === $value ? array() : array( $value ) );
		$options = $field['options'][ $field['type'] ] ?? array();
		if ( 'static' !== ( $options['source']['kind'] ?? 'static' ) || ! is_array( $ids ) || ( $many && count( $ids ) > 1 && ! tribe_get_option( 'multiOrganizers', true ) ) ) {
			return self::pcov_error();
		}
		$choices = array_column( $options['choices'] ?? array(), 'value' );
		$result  = array();
		foreach ( $ids as $id ) {
			$valid = is_string( $id ) && preg_match( '/\A[1-9][0-9]{0,14}\z/D', $id ) && in_array( $id, $choices, true ) && get_post_type( (int) $id ) === ( $many ? 'tribe_organizer' : 'tribe_venue' ) && user_can( $actor['user_id'], 'read_post', (int) $id ) && ( ! $write || user_can( $actor['user_id'], 'edit_post', (int) $id ) );
			if ( ! $valid && $write ) {
				return self::pcov_error();
			}
			if ( $valid ) {
				$result[] = $id;
			}
		}
		return $many ? $result : ( $result[0] ?? '' );
	}

	/**
	 * Completes the existing time control precision without inferring a date.
	 *
	 * @since 0.1.0
	 * @param string $value Existing HH:MM or HH:MM:SS control value; empty means midnight.
	 * @return string Native seconds precision.
	 */
	private function pcov_seconds( string $value ): string {
		return '' === $value ? '00:00:00' : ( 5 === strlen( $value ) ? $value . ':00' : $value );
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
		return is_wp_error( $config ) ? $config : ( is_array( $config ) ? self::pcov_validate_config( $config ) : self::pcov_error( 'pcov_events_configuration', 503 ) );
	}

	/**
	 * Requires the actually inspected repository generation and local native types.
	 *
	 * @since 0.1.0
	 * @return bool Whether all required installed APIs are available.
	 */
	private function pcov_available(): bool {
		return defined( 'Tribe__Events__Main::VERSION' ) && version_compare( \Tribe__Events__Main::VERSION, '6.18.6', '>=' ) && function_exists( 'tribe_events' ) && function_exists( 'tribe' ) && class_exists( \TEC\Events\Custom_Tables\V1\Repository\Events::class ) && class_exists( \TEC\Events\Custom_Tables\V1\Models\Event::class ) && post_type_exists( 'tribe_events' ) && post_type_exists( 'tribe_venue' ) && post_type_exists( 'tribe_organizer' );
	}

	/**
	 * Returns a neutral translated refusal without event or entity values.
	 *
	 * @since 0.1.0
	 * @param string $code Stable identifier; default denied.
	 * @param int    $status HTTP status; default forbidden.
	 * @return \WP_Error Safe integration error.
	 */
	private static function pcov_error( string $code = 'pcov_events_denied', int $status = 403 ): \WP_Error {
		return new \WP_Error( $code, __( 'These event fields are unavailable or changed. Reload the form or contact the site owner.', 'portalcove' ), array( 'status' => $status ) );
	}
}
