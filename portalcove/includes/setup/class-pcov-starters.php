<?php
/**
 * Creates the finite original starter catalog through existing domain writers.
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
 * Preserves each explicitly created starter identity through a durable receipt.
 *
 * @since 0.1.0
 */
final class Pcov_Starters {
	/**
	 * Fixed original examples; catalog revisions never change these identities.
	 *
	 * @since 0.1.0
	 * @var string[]
	 */
	private const PCOV_IDS = array( 'article', 'editorial_update', 'basic_account', 'member_details', 'profile_details', 'contact_preferences', 'category', 'tag', 'sidebar_workspace', 'horizontal_workspace' );

	/**
	 * Current protected definitions.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current native actor issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current definition policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Existing durable command journal.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;
	/**
	 * Existing schema-validating form writer.
	 *
	 * @since 0.1.0
	 * @var Pcov_Builder
	 */
	private Pcov_Builder $pcov_builder;
	/**
	 * Existing dashboard writer.
	 *
	 * @since 0.1.0
	 * @var Pcov_Navigation
	 */
	private Pcov_Navigation $pcov_navigation;
	/**
	 * Fixed bundled catalog loaded once, never posted data.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_catalog;

	/**
	 * Binds the actual existing writers and one fixed bundled catalog.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Current definitions.
	 * @param Pcov_ActorResolver        $actors Current actor issuer.
	 * @param Pcov_Policy               $policy Current definition policy.
	 * @param Pcov_OperationRepository  $operations Existing operation journal.
	 * @param Pcov_Builder              $builder Existing form writer.
	 * @param Pcov_Navigation           $navigation Existing dashboard writer.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_OperationRepository $operations, Pcov_Builder $builder, Pcov_Navigation $navigation ) {
		$this->pcov_definitions = $definitions;
		$this->pcov_actors      = $actors;
		$this->pcov_policy      = $policy;
		$this->pcov_operations  = $operations;
		$this->pcov_builder     = $builder;
		$this->pcov_navigation  = $navigation;
		$catalog                = wp_json_file_decode( PCOV_PATH . 'assets/starter-configurations/catalog.json', array( 'associative' => true ) );
		$this->pcov_catalog     = is_array( $catalog ) && 1 === ( $catalog['schema_version'] ?? null ) && is_array( $catalog['starters'] ?? null ) ? $catalog['starters'] : array();
	}

	/**
	 * Returns lightweight descriptions and explicit nonce-bound create controls.
	 *
	 * Reading or reactivation never creates a definition.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Current catalog or an actual authorization failure.
	 */
	public function pcov_catalog(): array|\WP_Error {
		$actor = $this->pcov_authorize( 'pcov_definition_read', 'form', null, null );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$items = array();
		foreach ( self::PCOV_IDS as $id ) {
			$entry = $this->pcov_entry( $id );
			if ( is_wp_error( $entry ) ) {
				return $entry;
			}
			$items[] = array(
				'id'          => $id,
				'category'    => $entry['category'],
				'kind'        => $entry['kind'],
				'title'       => $entry['title'],
				'description' => $entry['description'],
				'next_steps'  => $entry['next_steps'],
				'nonce'       => wp_create_nonce( 'pcov_starter_' . $id ),
			);
		}
		return $items;
	}

	/**
	 * Creates one safe inactive definition or reopens its original receipt.
	 *
	 * The fixed journal key is already scoped by the current site's journal table.
	 * Other owners cannot claim the same key with a different actor. Ambiguous,
	 * failed, deleted or trashed prior effects never authorize regeneration.
	 *
	 * @since 0.1.0
	 * @param string $id Exact selected catalog identifier.
	 * @param string $nonce Native command nonce for this exact starter.
	 * @return array|\WP_Error Durable safe result or a finite refusal.
	 */
	public function pcov_create( string $id, string $nonce ): array|\WP_Error {
		$entry = $this->pcov_entry( $id );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$user_id = get_current_user_id();
		if ( $user_id < 1 || wp_validate_auth_cookie( '', 'logged_in' ) !== $user_id || ! wp_verify_nonce( $nonce, 'pcov_starter_' . $id ) ) {
			return self::pcov_error( 'pcov_starter_session', 403 );
		}
		$actor = $this->pcov_authorize( 'pcov_definition_save', $entry['kind'], null, null );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$state   = 'form' === $entry['kind'] ? 'draft' : 'disabled';
		$key     = hash( 'sha256', 'pcov_starter:' . $id );
		$payload = $entry['payload'];
		if ( 'form' === $entry['kind'] ) {
			$payload = $this->pcov_builder->pcov_validate( $payload );
			if ( is_wp_error( $payload ) ) {
				return $payload;
			}
		} else {
			$payload['access']['audience']['user_ids'] = array( $actor['user_id'] );
			foreach ( $payload['panels'] as &$panel ) {
				$panel['access']['audience']['user_ids'] = array( $actor['user_id'] );
			}
			unset( $panel );
		}
		$receipt = $this->pcov_operations->pcov_claim_operation(
			$actor,
			array(
				'operation_id' => $key,
				'operation'    => 'pcov_definition_save',
			),
			array(
				'kind'     => 'definition',
				'type'     => $entry['kind'],
				'id'       => null,
				'revision' => null,
			),
			array( 'starter_id' => $id )
		);
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( 'completed' === ( $receipt['state'] ?? null ) ) {
			return $this->pcov_original( $entry, $receipt, $key );
		}
		if ( 'claimed' !== ( $receipt['state'] ?? null ) || ! is_int( $receipt['revision'] ?? null ) ) {
			return self::pcov_error( 'pcov_starter_uncertain', 409, $key );
		}
		if ( 'form' === $entry['kind'] && $this->pcov_alias_collision( $payload['alias'] ) ) {
			$this->pcov_operations->pcov_checkpoint_operation(
				$key,
				$receipt['revision'],
				array(
					'state' => 'failed',
					'phase' => 'validated',
				)
			);
			return self::pcov_error( 'pcov_starter_identifier', 409, $key );
		}
		$receipt = $this->pcov_operations->pcov_checkpoint_operation(
			$key,
			$receipt['revision'],
			array(
				'state' => 'claimed',
				'phase' => 'persisting',
			)
		);
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		$saved = 'form' === $entry['kind']
			? $this->pcov_builder->pcov_save(
				array(
					'id'                => null,
					'expected_revision' => null,
					'state'             => 'draft',
					'payload'           => $payload,
				),
				wp_create_nonce( 'wp_rest' )
			)
			: $this->pcov_navigation->pcov_save( null, $payload, null, $state, wp_create_nonce( 'pcov_dashboard_save' ) );
		if ( is_wp_error( $saved ) || ! is_int( $saved['id'] ?? null ) || $saved['id'] < 1 || 1 !== ( $saved['revision'] ?? null ) || ( $saved['state'] ?? null ) !== $state || ( $saved['kind'] ?? null ) !== $entry['kind'] ) {
			$this->pcov_operations->pcov_checkpoint_operation(
				$key,
				$receipt['revision'],
				array(
					'state' => 'needs_reconciliation',
					'phase' => 'needs_reconciliation',
				)
			);
			return self::pcov_error( 'pcov_starter_uncertain', 409, $key );
		}
		$resource = array(
			'kind'     => 'definition',
			'id'       => $saved['id'],
			'revision' => $saved['revision'],
		);
		$receipt  = $this->pcov_operations->pcov_checkpoint_operation(
			$key,
			$receipt['revision'],
			array(
				'state'    => 'claimed',
				'phase'    => 'persisted',
				'resource' => $resource,
			)
		);
		if ( is_wp_error( $receipt ) ) {
			return self::pcov_error( 'pcov_starter_uncertain', 409, $key );
		}
		$result   = array(
			'operation_id' => $key,
			'effect'       => 'created',
			'resource'     => $resource,
			'state'        => $state,
			'data'         => array(
				'starter_id'      => $id,
				'definition_kind' => $entry['kind'],
			),
			'warnings'     => array(),
		);
		$complete = $this->pcov_operations->pcov_complete_operation( $key, $receipt['revision'], $result );
		return is_wp_error( $complete ) ? self::pcov_error( 'pcov_starter_uncertain', 409, $key ) : $result;
	}

	/**
	 * Locates an exact bundled example without loading an arbitrary import.
	 *
	 * @since 0.1.0
	 * @param string $id Exact catalog key.
	 * @return array|\WP_Error Trusted example or configuration refusal.
	 */
	private function pcov_entry( string $id ): array|\WP_Error {
		if ( ! in_array( $id, self::PCOV_IDS, true ) ) {
			return self::pcov_error( 'pcov_starter_invalid', 400 );
		}
		$matches = array_values( array_filter( $this->pcov_catalog, static fn( mixed $entry ): bool => is_array( $entry ) && ( $entry['id'] ?? null ) === $id ) );
		if ( 1 !== count( $matches ) ) {
			return self::pcov_error( 'pcov_starter_catalog', 503 );
		}
		$entry = $matches[0];
		if ( ! in_array( $entry['kind'] ?? null, array( 'form', 'dashboard' ), true ) || ! in_array( $entry['category'] ?? null, array( 'content', 'registration', 'profile', 'terms', 'portal' ), true ) || ! is_string( $entry['title'] ?? null ) || ! str_starts_with( $entry['title'], 'Demo – ' ) || ! is_string( $entry['description'] ?? null ) || ! is_array( $entry['payload'] ?? null ) || ! is_array( $entry['next_steps'] ?? null ) ) {
			return self::pcov_error( 'pcov_starter_catalog', 503 );
		}
		return $entry;
	}

	/**
	 * Requires both native owner capabilities and the actual current policy.
	 *
	 * @since 0.1.0
	 * @param string   $operation Exact definition operation.
	 * @param string   $kind Form or dashboard kind.
	 * @param int|null $id Actual definition ID or creation null.
	 * @param int|null $revision Actual revision or creation null.
	 * @return array|\WP_Error Server-issued actor or current denial.
	 */
	private function pcov_authorize( string $operation, string $kind, ?int $id, ?int $revision ): array|\WP_Error {
		if ( ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) ) {
			return self::pcov_error( 'pcov_starter_forbidden', 403 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		if ( 'user' !== ( $actor['kind'] ?? null ) || get_current_user_id() !== ( $actor['user_id'] ?? null ) ) {
			return self::pcov_error( 'pcov_starter_forbidden', 403 );
		}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => $kind,
				'id'       => $id,
				'revision' => $revision,
			),
			array()
		);
		return is_wp_error( $decision ) ? $decision : $actor;
	}

	/**
	 * Rechecks a completed original resource without overwriting later edits.
	 *
	 * @since 0.1.0
	 * @param array  $entry Selected original catalog entry.
	 * @param array  $receipt Exact claim-protected completed receipt.
	 * @param string $key Expected fixed command key.
	 * @return array|\WP_Error Original safe result or missing/current-policy refusal.
	 */
	private function pcov_original( array $entry, array $receipt, string $key ): array|\WP_Error {
		$result   = $receipt['result'] ?? array();
		$resource = $result['resource'] ?? array();
		if ( ( $receipt['operation_id'] ?? null ) !== $key || ( $result['operation_id'] ?? null ) !== $key || ( $result['data']['starter_id'] ?? null ) !== $entry['id'] || ( $result['data']['definition_kind'] ?? null ) !== $entry['kind'] || 'definition' !== ( $resource['kind'] ?? null ) || ! is_int( $resource['id'] ?? null ) || $resource['id'] < 1 || ( $receipt['resource'] ?? null ) !== $resource ) {
			return self::pcov_error( 'pcov_starter_uncertain', 409, $key );
		}
		$current = $this->pcov_definitions->pcov_get_definition( $entry['kind'], $resource['id'] );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( ! is_array( $current ) || ( $current['kind'] ?? null ) !== $entry['kind'] || ( $current['id'] ?? null ) !== $resource['id'] || ! is_int( $current['revision'] ?? null ) || $current['revision'] < 1 ) {
			return self::pcov_error( 'pcov_starter_removed', 410, $key );
		}
		$actor = $this->pcov_authorize( 'pcov_definition_read', $entry['kind'], $resource['id'], $current['revision'] );
		return is_wp_error( $actor ) ? $actor : $result;
	}

	/**
	 * Refuses a pre-existing form alias, including a trashed native definition.
	 *
	 * This read never adopts, edits or removes the colliding user's definition.
	 * Fixed starter claims serialize starter creation; ordinary Builder validation
	 * remains responsible for all other form configuration.
	 *
	 * @since 0.1.0
	 * @param string $alias Exact original bundled alias.
	 * @return bool Whether an existing or undecodable form prevents safe creation.
	 */
	private function pcov_alias_collision( string $alias ): bool {
		$type = Pcov_DefinitionTypes::pcov_post_type( 'form' );
		if ( null === $type ) {
			return true;
		}
		$page = 1;
		do {
			$query = new \WP_Query(
				array(
					'post_type'              => $type,
					'post_status'            => array_merge( Pcov_DefinitionTypes::pcov_statuses(), array( 'trash' ) ),
					'posts_per_page'         => 100,
					'paged'                  => $page,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'ignore_sticky_posts'    => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			foreach ( $query->posts as $post ) {
				if ( ! $post instanceof \WP_Post ) {
					return true;
				}
				$stored = json_decode( $post->post_content, true, 64 );
				if ( ! is_array( $stored ) || ( $stored['payload']['alias'] ?? null ) === $alias ) {
					return true;
				}
			}
			++$page;
		} while ( $page <= $query->max_num_pages );
		return false;
	}

	/**
	 * Returns safe recovery text without exposing saved definitions or SQL.
	 *
	 * @since 0.1.0
	 * @param string      $code Exact failure code.
	 * @param int         $status HTTP failure status.
	 * @param string|null $operation_id Related safe durable operation key.
	 * @return \WP_Error Finite actionable refusal.
	 */
	private static function pcov_error( string $code, int $status, ?string $operation_id = null ): \WP_Error {
		$message = match ( $code ) {
			'pcov_starter_removed' => __( 'The original starter was removed. Restore its original definition if needed; it will not be regenerated.', 'portalcove' ),
			'pcov_starter_identifier' => __( 'An existing or trashed form already uses this starter identifier. Keep that form or review it in Forms; nothing was overwritten.', 'portalcove' ),
			'pcov_starter_uncertain' => __( 'Starter creation could not be confirmed. Review the existing definitions and operation before trying another action. Nothing will be automatically repeated.', 'portalcove' ),
			'pcov_starter_session', 'pcov_starter_forbidden' => __( 'Your current session cannot create this starter. Sign in with an authorized owner account and reload Instructions.', 'portalcove' ),
			default => __( 'This starter is unavailable. Reload Instructions or ask the site owner to review its configuration.', 'portalcove' ),
		};
		return new \WP_Error(
			$code,
			$message,
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => $operation_id,
			)
		);
	}
}
