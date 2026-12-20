<?php
/**
 * Fixed local integrations inside the existing native command boundaries.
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
 * Groups selected fields without introducing another native save authority.
 *
 * @since 0.1.0
 */
final class Pcov_LocalBindings {
	/**
	 * Current native connection.
	 *
	 * @var \wpdb
	 */
	private \wpdb $pcov_database;
	/**
	 * Current protected definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Actual current actor issuer.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current enabled form compiler.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * The parent command's existing journal.
	 *
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Actual profile module's request-private entry check.
	 *
	 * @var \Closure
	 */
	private \Closure $pcov_profile_guard;
	/**
	 * Fixed shared native adapter instances.
	 *
	 * @var array
	 */
	private array $pcov_adapters;
	/**
	 * Request-private grouped plans, never serialized or sent to the browser.
	 *
	 * @var array
	 */
	private array $pcov_prepared = array();
	/**
	 * Current synchronous adapter invocation, cleared on every exit.
	 *
	 * @var array|null
	 */
	private ?array $pcov_active = null;

	/**
	 * Constructs four finite adapters using the application's existing services.
	 *
	 * @since 0.1.0
	 * @param \wpdb                     $database Actual native connection.
	 * @param Pcov_DefinitionRepository $definitions Current definitions.
	 * @param Pcov_ActorResolver        $actors Current actor issuer.
	 * @param Pcov_Policy               $policy Same current policy.
	 * @param Pcov_FormService          $forms Same form compiler.
	 * @param Pcov_OperationRepository  $operations Same operation journal.
	 * @param callable                  $profile_guard Actual profile entry guard.
	 * @param callable|null             $public_guard Actual directory field guard, when composed.
	 */
	public function __construct( \wpdb $database, Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_FormService $forms, Pcov_OperationRepository $operations, callable $profile_guard, ?callable $public_guard = null ) {
		$this->pcov_database      = $database;
		$this->pcov_definitions   = $definitions;
		$this->pcov_actors        = $actors;
		$this->pcov_forms         = $forms;
		$this->pcov_operations    = $operations;
		$this->pcov_profile_guard = \Closure::fromCallable( $profile_guard );
		$guard                    = array( $this, 'pcov_guard' );
		$this->pcov_adapters      = array(
			'acf'        => new Pcov_Acf( $definitions, $actors, $policy, $forms, fn(): array|\WP_Error => $this->pcov_configuration( 'acf' ), $guard ),
			'events'     => new Pcov_Events( $definitions, $actors, $policy, $forms, fn(): array|\WP_Error => $this->pcov_configuration( 'events' ), $guard ),
			'buddypress' => new Pcov_BuddyPress( $definitions, $actors, $policy, $forms, fn(): array|\WP_Error => $this->pcov_configuration( 'buddypress' ), $guard, $public_guard ),
			'yoast'      => new Pcov_Yoast( $definitions, $actors, $policy, $forms, fn(): array|\WP_Error => $this->pcov_configuration( 'yoast' ), $guard ),
		);
	}

	/**
	 * Returns the four same instances for their finite owner controls.
	 *
	 * @since 0.1.0
	 * @return array Fixed acf, events, buddypress and yoast instances.
	 */
	public function pcov_adapters(): array {
		return $this->pcov_adapters;
	}

	/**
	 * Registers idempotent baseline readers for the same instances.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_register(): void {
		foreach ( $this->pcov_adapters as $adapter ) {
			$adapter->pcov_register_hooks();
		}
	}

	/**
	 * Reads current named values, preserving disabled defaults.
	 *
	 * @since 0.1.0
	 * @param string $key One fixed local integration key.
	 * @return array|\WP_Error Current configuration or a protected read failure.
	 */
	private function pcov_configuration( string $key ): array|\WP_Error {
		$settings = $this->pcov_definitions->pcov_get_settings( 'integrations' );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$value = $settings['values'][ $key ] ?? array(
			'enabled'  => false,
			'mappings' => array(),
		);
		return is_array( $value ) ? $value : self::pcov_error();
	}

	/**
	 * Selects a finite native adapter only from a saved binding.
	 *
	 * @since 0.1.0
	 * @param array $field Exact current saved field.
	 * @return object|\WP_Error Same adapter instance or a refusal.
	 */
	private function pcov_adapter( array $field ): object {
		$key = array(
			'pcov_acf'        => 'acf',
			'pcov_events'     => 'events',
			'pcov_buddypress' => 'buddypress',
			'pcov_yoast'      => 'yoast',
		)[ $field['binding']['adapter'] ?? '' ] ?? null;
		return 'adapter' === ( $field['binding']['kind'] ?? null ) && null !== $key ? $this->pcov_adapters[ $key ] : self::pcov_error();
	}

	/**
	 * Routes read, prepare and apply through the existing parent command.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed binding action.
	 * @param array  $actor Actual current actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Actual target or parent creation target.
	 * @param array  $data Exact field, validated entries or private prepared handle.
	 * @param array  $context Same trusted parent context.
	 * @return array|true|\WP_Error Native value, one-use handle or effect result.
	 */
	public function pcov_binding( string $action, array $actor, array $form, array $target, array $data, array $context ): array|true|\WP_Error {
		if ( 'read' === $action ) {
			if ( array( 'field' ) !== array_keys( $data ) || ! is_array( $data['field'] ) ) {
				return self::pcov_error();
			}
			$adapter = $this->pcov_adapter( $data['field'] );
			return is_wp_error( $adapter ) ? $adapter : $adapter->pcov_binding( 'read', $actor, $form, $target, $data, $context );
		}
		if ( ! in_array( $action, array( 'prepare', 'apply' ), true ) || null !== $this->pcov_active ) {
			return self::pcov_error();
		}
		if ( 4 !== count( $target ) || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) ) {
			return self::pcov_error();
		}
		$target   = array(
			'kind'     => $target['kind'],
			'type'     => $target['type'],
			'id'       => $target['id'],
			'revision' => $target['revision'],
		);
		$prepared = null;
		if ( 'apply' === $action ) {
			$handle = $data['handle'] ?? null;
			if ( array( 'handle' ) !== array_keys( $data ) || ! is_string( $handle ) || ! isset( $this->pcov_prepared[ $handle ] ) ) {
				return self::pcov_error();
			}
			$prepared = $this->pcov_prepared[ $handle ];
			unset( $this->pcov_prepared[ $handle ] );
			$original = $prepared['target'];
			if ( $prepared['actor'] !== $actor || $prepared['form'] !== $form || $prepared['context'] !== $context || ( $target['kind'] ?? null ) !== $original['kind'] || ( $target['type'] ?? null ) !== $original['type'] || ( null !== $original['id'] && ( ( $target['id'] ?? null ) !== $original['id'] || ( $target['revision'] ?? null ) !== $original['revision'] ) ) || ! is_int( $target['id'] ?? null ) || $target['id'] < 1 ) {
				return self::pcov_error();
			}
		}
		$guard = $this->pcov_parent( $actor, $form, $target, $context, 'apply' === $action );
		if ( true !== $guard ) {
			return $guard;
		}
		$this->pcov_active = array(
			'actor'   => $actor,
			'form'    => $form,
			'target'  => $target,
			'context' => $context,
			'apply'   => 'apply' === $action,
		);
		try {
			if ( 'apply' === $action ) {
				foreach ( $prepared['groups'] as $key => $plan ) {
					$result = $this->pcov_adapters[ $key ]->pcov_binding( 'apply', $actor, $form, $target, $plan, $context );
					if ( true !== $result ) {
						return is_wp_error( $result ) ? $result : self::pcov_error();
					}
				}
				return true;
			}
			if ( ! $data || count( $data ) > 200 || count( $this->pcov_prepared ) >= 32 ) {
				return self::pcov_error();
			}
			$groups = array();
			foreach ( $data as $id => $entry ) {
				if ( ! is_array( $entry ) || ! is_array( $entry['field'] ?? null ) || ( $entry['field']['id'] ?? null ) !== $id ) {
					return self::pcov_error();
				}
				$adapter = $this->pcov_adapter( $entry['field'] );
				if ( is_wp_error( $adapter ) ) {
					return $adapter;
				}
				$key                   = array_search( $adapter, $this->pcov_adapters, true );
				$groups[ $key ][ $id ] = $entry;
			}
			$plans = array();
			foreach ( $groups as $key => $entries ) {
				$result = $this->pcov_adapters[ $key ]->pcov_binding( 'prepare', $actor, $form, $target, $entries, $context );
				if ( is_wp_error( $result ) || ! is_array( $result ) ) {
					return is_wp_error( $result ) ? $result : self::pcov_error();
				}
				$plans[ $key ] = $result;
			}
			$handle                         = wp_generate_uuid4();
			$this->pcov_prepared[ $handle ] = array(
				'actor'   => $actor,
				'form'    => $form,
				'target'  => $target,
				'context' => $context,
				'groups'  => $plans,
			);
			return array( 'handle' => $handle );
		} finally {
			$this->pcov_active = null;
		}
	}

	/**
	 * Requires the exact current synchronous parent invocation.
	 *
	 * @since 0.1.0
	 * @param array  $actor Actual actor.
	 * @param string $operation Exact parent operation.
	 * @param array  $form Actual current form.
	 * @param array  $target Actual target.
	 * @param array  $context Same parent command context.
	 * @return true|\WP_Error Parent authority result.
	 */
	public function pcov_guard( array $actor, string $operation, array $form, array $target, array $context ): true|\WP_Error {
		$active = $this->pcov_active;
		if ( null === $active || $active['actor'] !== $actor || $active['form'] !== $form || $active['target'] !== $target || $active['context'] !== $context || ( $context['operation'] ?? null ) !== $operation ) {
			return self::pcov_error();
		}
		return $this->pcov_parent( $actor, $form, $target, $context, $active['apply'] );
	}

	/**
	 * Validates the finite saved binding shape before a mapping can be selected.
	 *
	 * Native definitions, fingerprints and permissions are checked again by the
	 * owner mapping controls and each actual adapter read or write.
	 *
	 * @since 0.1.0
	 * @param array $field Current saved schema field.
	 * @param array $target Current saved form target.
	 * @return true|\WP_Error Supported structural binding or a refusal.
	 */
	public static function pcov_field_configuration( array $field, array $target ): true|\WP_Error {
		$binding = $field['binding'] ?? array();
		if ( 'adapter' !== ( $binding['kind'] ?? null ) || ! is_string( $binding['key'] ?? null ) ) {
			return self::pcov_error();
		}
		if ( 'pcov_acf' === ( $binding['adapter'] ?? null ) ) {
			$types = array_merge( ...array_values( Pcov_AcfValues::pcov_types() ) );
			return in_array( $target['kind'] ?? null, array( 'post', 'user', 'term' ), true ) && 1 === preg_match( '/\Afield_[A-Za-z0-9_]{1,100}\z/D', $binding['key'] ) && in_array( $field['type'] ?? null, $types, true ) ? true : self::pcov_error();
		}
		if ( 'pcov_buddypress' === ( $binding['adapter'] ?? null ) ) {
			$types = array_merge( ...array_values( Pcov_BuddyPress::pcov_types() ) );
			return 'user' === ( $target['kind'] ?? null ) && 'user' === ( $target['type'] ?? null ) && 1 === preg_match( '/\A[1-9][0-9]{0,14}\z/D', $binding['key'] ) && in_array( $field['type'] ?? null, $types, true ) ? true : self::pcov_error();
		}
		return self::pcov_error();
	}

	/**
	 * Verifies the actual journal/lock or the profile's earlier request-private entry.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual actor.
	 * @param array $form Current enabled form.
	 * @param array $target Actual target.
	 * @param array $context Same parent context.
	 * @param bool  $apply Whether native effects are about to run.
	 * @return true|\WP_Error Actual parent boundary result.
	 */
	private function pcov_parent( array $actor, array $form, array $target, array $context, bool $apply ): true|\WP_Error {
		if ( array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || 4 !== count( $target ) || ! is_string( $target['kind'] ) || ! is_string( $target['type'] ) || ( null !== $target['id'] && ( ! is_int( $target['id'] ) || 1 > $target['id'] ) ) || ( null !== $target['revision'] && ( ! is_int( $target['revision'] ) || 1 > $target['revision'] ) ) || ! is_int( $form['form_id'] ?? null ) || ! is_int( $form['revision'] ?? null ) ) {
			return self::pcov_error();
		}
		$id        = $context['operation_id'] ?? null;
		$operation = $context['operation'] ?? null;
		if ( is_wp_error( $this->pcov_actors->pcov_revalidate( $actor ) ) || ! is_string( $id ) || ! wp_is_uuid( $id, 4 ) || ! is_string( $operation ) || ( $context['form_id'] ?? null ) !== ( $form['form_id'] ?? null ) || ( $context['form_revision'] ?? null ) !== ( $form['revision'] ?? null ) ) {
			return self::pcov_error();
		}
		$current = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $current ) || 'enabled' !== ( $current['status'] ?? null ) || ( $current['revision'] ?? null ) !== $form['revision'] || ( $current['target']['kind'] ?? null ) !== ( $target['kind'] ?? null ) || ( $current['target']['type'] ?? null ) !== ( $target['type'] ?? null ) ) {
			return self::pcov_error();
		}
		if ( null !== ( $target['id'] ?? null ) && $this->pcov_definitions->pcov_object_revision( $target['kind'], $target['id'] ) !== ( $target['revision'] ?? null ) ) {
			return self::pcov_error();
		}
		if ( ! $apply && ( $context['expected_revision'] ?? null ) !== $target['revision'] ) {
			return self::pcov_error();
		}
		if ( 'user' === $target['kind'] ) {
			if ( ! in_array( $operation, array( 'pcov_profile_edit', 'pcov_user_edit', 'pcov_user_create' ), true ) || true !== ( $this->pcov_profile_guard )( $actor, $operation, $context ) ) {
				return self::pcov_error();
			}
			$identity = 'pcov_user_create' === $operation ? 'pcov_profile_create' : 'credential:' . $target['id'];
			$lock     = 'pcov-account-' . substr( hash( 'sha256', $this->pcov_database->dbname . '|' . $this->pcov_database->prefix . '|' . $identity ), 0, 48 );
			$holder   = $this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT IS_USED_LOCK(%s)', $lock ) );
			if ( null === $holder || (string) $holder !== (string) $this->pcov_database->get_var( 'SELECT CONNECTION_ID()' ) ) {
				return self::pcov_error();
			}
			if ( ! $apply ) {
				return true;
			}
		} elseif ( 'post' !== $target['kind'] || ! in_array( $operation, array( 'pcov_content_create', 'pcov_content_edit' ), true ) ) {
			return self::pcov_error();
		}
		$receipt = $this->pcov_operations->pcov_read_operation( $id );
		$row     = $this->pcov_database->get_row( $this->pcov_database->prepare( 'SELECT actor_key,operation,target_kind,target_id FROM %i WHERE operation_id=%s', $this->pcov_database->prefix . 'pcov_operations', $id ), ARRAY_A );
		$create  = in_array( $operation, array( 'pcov_content_create', 'pcov_user_create' ), true );
		if ( ! is_array( $receipt ) || 'claimed' !== ( $receipt['state'] ?? null ) || ! is_array( $row ) || $row['actor_key'] !== $actor['key'] || $row['operation'] !== $operation || $row['target_kind'] !== $target['kind'] || ( $row['target_id'] !== (string) $target['id'] && ! ( $create && '' === $row['target_id'] ) ) ) {
			return self::pcov_error();
		}
		if ( null === $target['id'] ) {
			return ! $apply && $create && null === $target['revision'] && null === $receipt['resource'] ? true : self::pcov_error();
		}
		if ( 'post' === $target['kind'] && get_option( 'pcov_content_write_' . $target['id'] ) !== $id ) {
			return self::pcov_error();
		}
		$resource = $receipt['resource'] ?? null;
		if ( $apply && ( ! is_array( $resource ) || ( $resource['kind'] ?? null ) !== $target['kind'] || ( $resource['id'] ?? null ) !== $target['id'] ) ) {
			return self::pcov_error();
		}
		return true;
	}

	/**
	 * Returns a neutral refusal without private command or field data.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Safe missing-authority or integration refusal.
	 */
	private static function pcov_error(): \WP_Error {
		return new \WP_Error( 'pcov_local_binding_unavailable', __( 'Refresh this form before using its configured field integration.', 'portalcove' ), array( 'status' => 503 ) );
	}
}
