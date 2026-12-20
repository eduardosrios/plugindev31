<?php
/**
 * Inspected configuration imports with explicit conflict choices.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;}
/**
 * Binds a short-lived inspection to current authority and exact CAS baselines.
 *
 * @since 0.1.0
 */
final class Pcov_Import implements Pcov_PortabilityService {
	/**
	 * Finite shared safe configuration adapter.
	 *
	 * @since 0.1.0
	 * @var Pcov_Export
	 */
	private Pcov_Export $pcov_exporter;
	/**
	 * Actual durable command receipts.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Actual current-site connection for the finite import lock.
	 *
	 * @since 0.1.0
	 * @var \wpdb
	 */
	private \wpdb $pcov_database;
	/**
	 * Receives the same actual configuration and journal services.
	 *
	 * @since 0.1.0
	 * @param Pcov_Export              $exporter Safe current configuration adapter.
	 * @param Pcov_OperationRepository $operations Durable operation repository.
	 * @param \wpdb                    $database Actual current-site connection.
	 */
	public function __construct( Pcov_Export $exporter, Pcov_OperationRepository $operations, \wpdb $database ) {
		$this->pcov_exporter   = $exporter;
		$this->pcov_operations = $operations;
		$this->pcov_database   = $database;}
	/**
	 * Delegates versioned protected export to its single finite adapter.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued actor.
	 * @param array $selection Exact selected safe configuration.
	 * @return array|\WP_Error Actual versioned document.
	 */
	public function pcov_export( array $actor, array $selection ): array|\WP_Error {
		return $this->pcov_exporter->pcov_export( $actor, $selection );}
	/**
	 * Validates every entry and reports conflicts before any mutation.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current issued actor.
	 * @param string $json Bounded UTF-8 versioned configuration JSON.
	 * @return array|\WP_Error Signed actor-bound inspection and safe item summary.
	 */
	public function pcov_inspect( array $actor, string $json ): array|\WP_Error {
		$check = $this->pcov_exporter->pcov_authorize( $actor, 'pcov_configuration_inspect' );
		if ( is_wp_error( $check ) ) {
			return $check;
		}if ( strlen( $json ) > 120000 ) {
			return Pcov_Export::pcov_error( 'pcov_portability_limit', 413 );
		}$document = Pcov_RequestJson::pcov_decode( $json );
		if ( is_wp_error( $document ) ) {
			return $document;}
		if ( ! is_array( $document ) || array_diff( array_keys( $document ), array( 'format', 'version', 'entries' ) ) || 'portalcove.configuration' !== ( $document['format'] ?? null ) || 1 !== ( $document['version'] ?? null ) || ! is_array( $document['entries'] ?? null ) || ! array_is_list( $document['entries'] ) || ! $document['entries'] || count( $document['entries'] ) > 100 ) {
			return Pcov_Export::pcov_error( 'pcov_portability_schema', 422 );}
		$baselines   = array();
		$items       = array();
		$identities  = array();
		$collections = array();
		foreach ( $document['entries'] as $index => $entry ) {
			if ( ! is_array( $entry ) || array_diff( array_keys( $entry ), array( 'kind', 'key', 'state', 'data' ) ) || ! in_array( $entry['kind'] ?? null, array( 'settings', 'form', 'dashboard', 'field_set' ), true ) || ! is_string( $entry['key'] ?? null ) || ! is_array( $entry['data'] ?? null ) || ! array_key_exists( 'state', $entry ) || ( 'settings' === $entry['kind'] ? null !== $entry['state'] : ! in_array( $entry['state'], array( 'draft', 'enabled', 'disabled' ), true ) ) ) {
				return Pcov_Export::pcov_error( 'pcov_portability_schema', 422 );}
			$identity = $entry['kind'] . ':' . $entry['key'];
			if ( isset( $identities[ $identity ] ) ) {
				return Pcov_Export::pcov_error( 'pcov_portability_duplicate', 422 );
			}$identities[ $identity ] = true;
			$current                  = null;
			if ( 'settings' === $entry['kind'] ) {
				$current = $this->pcov_exporter->pcov_current( 'settings', $entry['key'] );
				if ( is_wp_error( $current ) ) {
					return $current;
				}
			} else {
				if ( ! isset( $collections[ $entry['kind'] ] ) ) {
					$collections[ $entry['kind'] ] = $this->pcov_exporter->pcov_records( $actor, $entry['kind'] );
					if ( is_wp_error( $collections[ $entry['kind'] ] ) ) {
						return $collections[ $entry['kind'] ];
					}
				}foreach ( $collections[ $entry['kind'] ] as $candidate ) {
					$key = 'dashboard' === $entry['kind'] ? $candidate['payload']['title'] ?? null : $candidate['payload']['alias'] ?? null;
					if ( $key === $entry['key'] ) {
						if ( null !== $current ) {
							return Pcov_Export::pcov_error( 'pcov_portability_ambiguous', 409 );
						}$current = $candidate;}
				}
			}
			$validated = $this->pcov_exporter->pcov_validate( $entry['kind'], $entry['key'], $entry['data'], $current['payload'] ?? array() );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
			$expected_key = 'settings' === $entry['kind'] ? $entry['key'] : ( 'dashboard' === $entry['kind'] ? $validated['title'] : $validated['alias'] );
			if ( $entry['key'] !== $expected_key ) {
				return Pcov_Export::pcov_error( 'pcov_portability_identity', 422 );
			}$document['entries'][ $index ]['data'] = $validated;
			$conflict                               = 'settings' === $entry['kind'] ? ( $current['revision'] > 0 ) : null !== $current;
			$baselines[]                            = array(
				'id'       => 'settings' === $entry['kind'] ? null : ( $current['id'] ?? null ),
				'revision' => $current['revision'] ?? null,
				'conflict' => $conflict,
			);
			$items[]                                = array(
				'index'          => $index,
				'kind'           => $entry['kind'],
				'key'            => $entry['key'],
				'conflict'       => $conflict,
				'default_policy' => 'skip',
				'locations'      => 'field_set' === $entry['kind'] ? $validated['locations'] : array(),
			);}
		$plan    = array(
			'version'    => 1,
			'actor_key'  => $actor['key'],
			'expires_at' => time() + 1200,
			'document'   => $document,
			'baselines'  => $baselines,
		);
		$encoded = wp_json_encode( $plan );
		if ( false === $encoded ) {
			return Pcov_Export::pcov_error( 'pcov_portability_schema', 422 );
		}return array(
			'plan'                  => $plan,
			'signature'             => hash_hmac( 'sha256', $encoded, wp_salt( 'nonce' ) ),
			'items'                 => $items,
			'confirmation_required' => true,
		);
	}
	/**
	 * Applies an explicitly confirmed signed plan using current domain validation and CAS.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued actor.
	 * @param array $inspected_selection Signed plan, signature and per-index conflict/location choices.
	 * @param array $context Native confirmation nonce and durable operation identity.
	 * @return array|\WP_Error Truthful persisted per-item result or pre-write refusal.
	 */
	public function pcov_import( array $actor, array $inspected_selection, array $context ): array|\WP_Error {
		$check = $this->pcov_exporter->pcov_authorize( $actor, 'pcov_configuration_import' );
		if ( is_wp_error( $check ) ) {
			return $check; }
		$name   = 'pcov-portability-' . substr( hash( 'sha256', $this->pcov_database->dbname . '|' . $this->pcov_database->prefix ), 0, 40 );
		$locked = $this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) );
		if ( '1' !== (string) $locked ) {
			return Pcov_Export::pcov_error( 'pcov_portability_busy', 409 ); }
		try {
			return $this->pcov_apply( $actor, $inspected_selection, $context ); } finally {
			$this->pcov_database->get_var( $this->pcov_database->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); }
	}
	/**
	 * Revalidates and applies one operation under the finite current-site import lock.
	 *
	 * @since 0.1.0
	 * @param array $actor Current issued actor.
	 * @param array $inspected_selection Signed inspected selection and chosen policies.
	 * @param array $context Actual nonce-bound confirmed operation context.
	 * @return array|\WP_Error Actual durable per-item result or refusal.
	 */
	private function pcov_apply( array $actor, array $inspected_selection, array $context ): array|\WP_Error {
		$check = $this->pcov_exporter->pcov_authorize( $actor, 'pcov_configuration_import' );
		if ( is_wp_error( $check ) ) {
			return $check;
		}$plan     = $inspected_selection['plan'] ?? null;
		$signature = $inspected_selection['signature'] ?? null;
		$choices   = $inspected_selection['choices'] ?? array();
		if ( array_diff( array_keys( $inspected_selection ), array( 'plan', 'signature', 'choices' ) ) || ! is_array( $plan ) || ! is_string( $signature ) || ! is_array( $choices ) || ! is_array( $plan['document'] ?? null ) || ! is_array( $plan['baselines'] ?? null ) || ( $plan['actor_key'] ?? null ) !== $actor['key'] || ! is_int( $plan['expires_at'] ?? null ) || $plan['expires_at'] < time() || ! hash_equals( hash_hmac( 'sha256', (string) wp_json_encode( $plan ), wp_salt( 'nonce' ) ), $signature ) || true !== ( $context['confirmed'] ?? null ) || ! is_string( $context['nonce'] ?? null ) || ! wp_verify_nonce( $context['nonce'], 'pcov_configuration_import' ) || 'pcov_configuration_import' !== ( $context['operation'] ?? null ) || ! is_string( $context['operation_id'] ?? null ) || ! wp_is_uuid( $context['operation_id'], 4 ) ) {
			return Pcov_Export::pcov_error( 'pcov_portability_confirmation', 403 );}
		$entries = $plan['document']['entries'];
		foreach ( $choices as $index => $choice ) {
			if ( ! ctype_digit( (string) $index ) || ! array_key_exists( (int) $index, $entries ) || ! is_array( $choice ) || array_diff( array_keys( $choice ), array( 'policy', 'locations' ) ) || ! in_array( $choice['policy'] ?? 'skip', array( 'skip', 'overwrite', 'rename' ), true ) || ( 'settings' === $entries[ (int) $index ]['kind'] && 'rename' === ( $choice['policy'] ?? 'skip' ) ) || ( 'field_set' !== $entries[ (int) $index ]['kind'] && isset( $choice['locations'] ) ) ) {
				return Pcov_Export::pcov_error( 'pcov_portability_choice', 422 );}
		}
		$intent  = array(
			'inspection_digest' => hash( 'sha256', (string) wp_json_encode( $plan ) ),
			'choices_digest'    => hash( 'sha256', (string) wp_json_encode( $choices ) ),
		);
		$target  = array(
			'kind'     => 'operation',
			'id'       => $context['operation_id'],
			'revision' => null,
		);
		$receipt = $this->pcov_operations->pcov_claim_operation( $actor, $context, $target, $intent );
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}if ( 'completed' === $receipt['state'] ) {
			return $receipt['result'];}
		$prepared = array();
		$reserved = array();
		foreach ( $entries as $index => $entry ) {
			$baseline = $plan['baselines'][ $index ];
			$choice   = $choices[ $index ] ?? array( 'policy' => 'skip' );
			$policy   = $choice['policy'] ?? 'skip';
			if ( $baseline['conflict'] && 'skip' === $policy ) {
				$prepared[] = array(
					'index'    => $index,
					'entry'    => $entry,
					'skip'     => true,
					'id'       => $baseline['id'],
					'revision' => $baseline['revision'],
				);
				continue;}
			$id       = $baseline['id'];
			$revision = $baseline['revision'];
			$current  = 'settings' === $entry['kind'] ? $this->pcov_exporter->pcov_current( 'settings', $entry['key'] ) : ( null === $id ? null : $this->pcov_exporter->pcov_current( $entry['kind'], $id ) );
			if ( is_wp_error( $current ) ) {
				return $this->pcov_abort( $context, $receipt, $current );
			}if ( null !== $current && $current['revision'] !== $revision ) {
				return $this->pcov_abort( $context, $receipt, Pcov_Export::pcov_error( 'pcov_revision_conflict', 409 ) );}
			if ( 'settings' !== $entry['kind'] ) {
				$records = $this->pcov_exporter->pcov_records( $actor, $entry['kind'] );
				if ( is_wp_error( $records ) ) {
					return $this->pcov_abort( $context, $receipt, $records );
				}$used = array();
				foreach ( $records as $record ) {
					$used[] = 'dashboard' === $entry['kind'] ? $record['payload']['title'] ?? '' : $record['payload']['alias'] ?? '';
				}$used = array_merge( $used, $reserved[ $entry['kind'] ] ?? array() );
				if ( 'rename' === $policy ) {
					$base = mb_substr( $entry['key'], 0, 'dashboard' === $entry['kind'] ? 170 : 48 );
					$n    = 1;
					do {
						$name = $base . ( '_copy_' . $n );
						++$n;
					} while ( in_array( $name, $used, true ) );
					$entry['key'] = $name;
					$entry['data'][ 'dashboard' === $entry['kind'] ? 'title' : 'alias' ] = $name;
					$id       = null;
					$revision = null;
					$current  = null;
				} elseif ( null === $id && in_array( $entry['key'], $used, true ) ) {
					return $this->pcov_abort( $context, $receipt, Pcov_Export::pcov_error( 'pcov_revision_conflict', 409 ) );
				}$reserved[ $entry['kind'] ][] = $entry['key'];}
			if ( isset( $choice['locations'] ) ) {
				if ( ! is_array( $choice['locations'] ) || ! array_is_list( $choice['locations'] ) ) {
					return $this->pcov_abort( $context, $receipt, Pcov_Export::pcov_error( 'pcov_portability_location', 422 ) );
				}$entry['data']['locations'] = $choice['locations'];}
			$validated = $this->pcov_exporter->pcov_validate( $entry['kind'], $entry['key'], $entry['data'], $current['payload'] ?? array() );
			if ( is_wp_error( $validated ) ) {
				return $this->pcov_abort( $context, $receipt, $validated );
			}$entry['data'] = $validated;
			$prepared[]     = array(
				'index'    => $index,
				'entry'    => $entry,
				'skip'     => false,
				'id'       => $id,
				'revision' => $revision,
			);}
		$results = array();
		$changed = 0;
		$failed  = 0;
		foreach ( $prepared as $item ) {
			$entry = $item['entry'];
			if ( $item['skip'] ) {
				$results[] = array(
					'index'    => $item['index'],
					'kind'     => $entry['kind'],
					'key'      => $entry['key'],
					'status'   => 'skipped',
					'id'       => $item['id'],
					'revision' => $item['revision'],
				);
				continue;
			}$saved = $this->pcov_exporter->pcov_write( $actor, $entry, $item['id'], $item['revision'] );
			if ( is_wp_error( $saved ) ) {
				++$failed;
				$results[] = array(
					'index'  => $item['index'],
					'kind'   => $entry['kind'],
					'key'    => $entry['key'],
					'status' => 'failed',
					'code'   => $saved->get_error_code(),
				);
				continue;
			}++$changed;
			$results[] = array(
				'index'    => $item['index'],
				'kind'     => $entry['kind'],
				'key'      => $entry['key'],
				'status'   => 'settings' === $entry['kind'] || null !== $item['id'] ? 'updated' : 'created',
				'id'       => $saved['id'] ?? null,
				'revision' => $saved['revision'],
			);}
		$result = array(
			'operation_id' => $context['operation_id'],
			'effect'       => $changed ? 'updated' : 'unchanged',
			'resource'     => $target,
			'state'        => $failed ? 'partial' : 'completed',
			'data'         => array(
				'items'   => $results,
				'changed' => $changed,
				'failed'  => $failed,
			),
			'warnings'     => $failed ? array(
				array(
					'code'    => 'pcov_portability_partial',
					'message' => __( 'Some items could not be applied. Inspect current configuration before retrying.', 'portalcove' ),
				),
			) : array(),
		);
		$done   = $this->pcov_operations->pcov_complete_operation( $context['operation_id'], $receipt['revision'], $result );
		return is_wp_error( $done ) ? $done : $result;
	}
	/**
	 * Marks a pre-write refused operation without claiming any configuration success.
	 *
	 * @since 0.1.0
	 * @param array     $context Bound current operation identity.
	 * @param array     $receipt Actual claimed receipt.
	 * @param \WP_Error $error Actual validation/conflict failure.
	 * @return \WP_Error Original refusal or journal failure.
	 */
	private function pcov_abort( array $context, array $receipt, \WP_Error $error ): \WP_Error {
		$saved = $this->pcov_operations->pcov_checkpoint_operation(
			$context['operation_id'],
			$receipt['revision'],
			array(
				'state' => 'failed',
				'phase' => 'validated',
			)
		);
		return is_wp_error( $saved ) ? $saved : $error;}
}
