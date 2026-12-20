<?php
/**
 * Read-first, bounded PortalCove storage and configuration diagnostics.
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
 * Inspects trusted owned schema requirements and explicitly repairs only those requirements.
 *
 * @since 0.1.0
 */
final class Pcov_Health {
	/**
	 * Shared current actor issuer.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Fresh authorization service.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Exact current owned table suffixes and required column names.
	 *
	 * @var array
	 */
	private array $pcov_schema;
	/**
	 * Read-only current-site schema adapter.
	 *
	 * @var callable
	 */
	private $pcov_inspect;
	/**
	 * Explicit non-destructive schema reconciliation adapter.
	 *
	 * @var callable|null
	 */
	private $pcov_repair;
	/**
	 * Fixed actionable configuration and selected-provider checks.
	 *
	 * @var array
	 */
	private array $pcov_checks;

	/**
	 * Binds current schema and fixed, server-owned adapters without request-selected callbacks.
	 *
	 * @since 0.1.0
	 * @param Pcov_ActorResolver $actors Shared actor resolver.
	 * @param Pcov_Policy        $policy Current native and product authorization.
	 * @param array              $schema Owned pcov_ table suffix => required column names.
	 * @param callable           $inspect Read-only adapter(string suffix): list<string>|null|WP_Error; null means absent table.
	 * @param callable|null      $repair Optional adapter(list<string> affected suffixes): true|WP_Error; no drops or data resets.
	 * @param array              $checks Fixed key => {label:string,read:callable,url?:string} descriptors; read returns {status:ok|warning|error,message:string}.
	 * @throws \InvalidArgumentException When a trusted descriptor is invalid.
	 */
	public function __construct( Pcov_ActorResolver $actors, Pcov_Policy $policy, array $schema, callable $inspect, ?callable $repair = null, array $checks = array() ) {
		foreach ( $schema as $table => $columns ) {
			if ( ! is_string( $table ) || ! preg_match( '/^pcov_[a-z][a-z0-9_]{0,63}$/D', $table ) || ! is_array( $columns ) || ! array_is_list( $columns ) || array() === $columns ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove health schema.' );
			}
			foreach ( $columns as $column ) {
				if ( ! is_string( $column ) || ! preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $column ) ) {
					throw new \InvalidArgumentException( 'Invalid PortalCove health column.' );
				}
			}
		}
		foreach ( $checks as $key => $check ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $key ) || ! is_array( $check ) || ! is_string( $check['label'] ?? null ) || ! is_callable( $check['read'] ?? null ) ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove health check.' );
			}
		}
		$this->pcov_actors  = $actors;
		$this->pcov_policy  = $policy;
		$this->pcov_schema  = $schema;
		$this->pcov_inspect = $inspect;
		$this->pcov_repair  = $repair;
		$this->pcov_checks  = $checks;
	}

	/**
	 * Lists current implemented owned schema columns for root-controlled selection and repair.
	 *
	 * @since 0.1.0
	 * @return array Exact owned suffix => required columns, including separately installed notifications.
	 */
	public static function pcov_schema(): array {
		return array(
			'pcov_operations'    => array( 'id', 'operation_id', 'actor_key', 'operation', 'target_kind', 'target_id', 'intent_digest', 'state', 'resource_json', 'result_json', 'checkpoint_json', 'revision', 'claim_token', 'claim_until', 'created_at', 'updated_at' ),
			'pcov_content_forms' => array( 'post_id', 'form_id' ),
			'pcov_assets'        => array( 'id', 'owner_key', 'owner_user_id', 'guest_scope_id', 'form_id', 'form_revision', 'field_id', 'purpose', 'target_kind', 'target_id', 'target_type', 'target_revision', 'visibility', 'state', 'filename', 'mime', 'expected_bytes', 'received_bytes', 'chunk_count', 'width', 'height', 'metadata_json', 'content_digest', 'promoted_attachment_id', 'operation_key', 'revision', 'expires_at', 'created_at', 'updated_at' ),
			'pcov_asset_chunks'  => array( 'asset_id', 'chunk_index', 'byte_count', 'content_digest', 'bytes' ),
			'pcov_notifications' => array( 'id', 'event_key', 'delivery_key', 'channel', 'recipient_ref', 'payload_json', 'state', 'attempt_count', 'attempts_json', 'next_attempt_at', 'claim_key', 'claim_until', 'revision', 'created_at', 'updated_at' ),
		);
	}

	/**
	 * Inspects current-site table existence and columns without writes or cached success.
	 *
	 * @since 0.1.0
	 * @param \wpdb  $database Current-site connection.
	 * @param string $suffix Fixed owned table suffix from pcov_schema().
	 * @return array|null|\WP_Error Current columns, absent table, or inspection failure.
	 */
	public static function pcov_inspect( \wpdb $database, string $suffix ): array|null|\WP_Error {
		if ( ! array_key_exists( $suffix, self::pcov_schema() ) ) {
			return new \WP_Error( 'pcov_invalid_health_table', __( 'This storage table is outside PortalCove diagnostics.', 'portalcove' ), array( 'status' => 422 ) );
		}
		$table  = $database->prefix . $suffix;
		$exists = $database->get_var( $database->prepare( 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
		if ( '' !== $database->last_error ) {
			return new \WP_Error( 'pcov_health_unavailable', __( 'Storage could not be inspected.', 'portalcove' ), array( 'status' => 503 ) );
		}
		if ( null === $exists ) {
			return null;
		}
		$columns = $database->get_col( $database->prepare( 'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s ORDER BY ORDINAL_POSITION ASC', $table ) );
		return '' === $database->last_error && is_array( $columns ) && array() !== $columns ? $columns : new \WP_Error( 'pcov_health_unavailable', __( 'Storage columns could not be inspected.', 'portalcove' ), array( 'status' => 503 ) );
	}

	/**
	 * Reads current tables, every required column and actual selected configuration checks.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Safe report with a session-bound exact-report repair token.
	 */
	public function pcov_report(): array|\WP_Error {
		$actor = $this->pcov_authorize( 'pcov_report_read' );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$items    = array();
		$affected = array();
		foreach ( $this->pcov_schema as $table => $required ) {
			$columns = call_user_func( $this->pcov_inspect, $table );
			if ( is_wp_error( $columns ) || ( null !== $columns && ( ! is_array( $columns ) || ! array_is_list( $columns ) || count( array_filter( $columns, 'is_string' ) ) !== count( $columns ) ) ) ) {
				$items[] = array(
					'key'             => $table,
					'label'           => $table,
					'status'          => 'error',
					'message'         => __( 'Storage could not be inspected. No repair has been attempted.', 'portalcove' ),
					'missing_columns' => array(),
					'repairable'      => false,
				);
				continue;
			}
			$missing      = null === $columns ? $required : array_values( array_diff( $required, $columns ) );
			$needs_repair = null === $columns || array() !== $missing;
			if ( $needs_repair ) {
				$affected[] = $table;
			}
			$items[] = array(
				'key'             => $table,
				'label'           => $table,
				'status'          => $needs_repair ? 'error' : 'ok',
				'message'         => null === $columns ? __( 'Required storage table is missing.', 'portalcove' ) : ( $needs_repair ? __( 'Required storage columns are missing.', 'portalcove' ) : __( 'Required table and columns are present.', 'portalcove' ) ),
				'missing_columns' => $missing,
				'repairable'      => $needs_repair && null !== $this->pcov_repair,
			);
		}
		foreach ( $this->pcov_checks as $key => $check ) {
			$result = call_user_func( $check['read'] );
			if ( is_wp_error( $result ) || ! is_array( $result ) || ! in_array( $result['status'] ?? null, array( 'ok', 'warning', 'error' ), true ) || ! is_string( $result['message'] ?? null ) ) {
				$result = array(
					'status'  => 'error',
					'message' => __( 'This configuration check is currently unavailable.', 'portalcove' ),
				);
			}
			$url     = $check['url'] ?? '';
			$items[] = array(
				'key'        => $key,
				'label'      => $check['label'],
				'status'     => $result['status'],
				'message'    => sanitize_text_field( $result['message'] ),
				'url'        => is_string( $url ) && Pcov_Context::pcov_local_url( $url ) ? $url : '',
				'repairable' => false,
			);
		}
		$digest = hash(
			'sha256',
			(string) wp_json_encode(
				array(
					'schema'   => $this->pcov_schema,
					'affected' => $affected,
					'items'    => $items,
				)
			)
		);
		return array(
			'items'            => $items,
			'affected_tables'  => $affected,
			'repair_available' => array() !== $affected && null !== $this->pcov_repair,
			'report_key'       => $digest,
			'repair_nonce'     => wp_create_nonce( 'pcov_health_repair_' . $digest ),
		);
	}

	/**
	 * Rechecks an explicitly reviewed report before bounded non-destructive schema repair.
	 *
	 * @since 0.1.0
	 * @param string $report_key Exact previously reviewed report digest.
	 * @param string $nonce Session-bound nonce for that report.
	 * @return array|\WP_Error Actual post-repair report, never inferred success.
	 */
	public function pcov_repair( string $report_key, string $nonce ): array|\WP_Error {
		$actor = $this->pcov_authorize( 'pcov_tool_run' );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $report_key ) || ! wp_verify_nonce( $nonce, 'pcov_health_repair_' . $report_key ) ) {
			return $this->pcov_error( 'pcov_invalid_nonce', 403 );
		}
		$report = $this->pcov_report();
		if ( is_wp_error( $report ) ) {
			return $report;
		}
		if ( ! hash_equals( $report['report_key'], $report_key ) ) {
			return $this->pcov_error( 'pcov_health_report_changed', 409 );
		}
		if ( ! $report['repair_available'] || null === $this->pcov_repair ) {
			return $this->pcov_error( 'pcov_repair_unavailable', 503 );
		}
		$result = call_user_func( $this->pcov_repair, $report['affected_tables'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( true !== $result ) {
			return $this->pcov_error( 'pcov_repair_unavailable', 503 );
		}
		return $this->pcov_report();
	}

	/**
	 * Resolves current native capabilities and product policy for each read or command.
	 *
	 * @since 0.1.0
	 * @param string $operation Fixed report or repair operation.
	 * @return array|\WP_Error Current trusted actor or denial.
	 */
	private function pcov_authorize( string $operation ): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 );
		}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => 'tools',
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		return is_wp_error( $decision ) ? $decision : $actor;
	}

	/**
	 * Returns a bounded customer-safe diagnostic failure.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed error code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe failure.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'The diagnostic action could not be completed. Refresh the report and try again.', 'portalcove' ), array( 'status' => $status ) );
	}
}
