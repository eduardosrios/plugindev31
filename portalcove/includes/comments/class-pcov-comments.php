<?php
/**
 * Manages only currently authorized native comments.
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
 * Manages only currently authorized native comments.
 *
 * @since 0.1.0
 */
final class Pcov_Comments {

	/**
	 * Current request member issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Saved restrictions and native capabilities.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Native logical revisions.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Durable intent-bound command journal.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository
	 */
	private Pcov_OperationRepository $pcov_operations;

	/**
	 * Receives current request authority and existing storage boundaries.
	 *
	 * @since 0.1.0
	 * @param Pcov_ActorResolver        $actors Current request actor issuer.
	 * @param Pcov_Policy               $policy Current saved and native permissions.
	 * @param Pcov_DefinitionRepository $definitions Native object revisions.
	 * @param Pcov_OperationRepository  $operations Intent-bound command receipts.
	 */
	public function __construct( Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_DefinitionRepository $definitions, Pcov_OperationRepository $operations ) {
		$this->pcov_actors      = $actors;
		$this->pcov_policy      = $policy;
		$this->pcov_definitions = $definitions;
		$this->pcov_operations  = $operations;
	}

	/**
	 * Reads finite native comment facts for the shared policy resource reader.
	 *
	 * @since 0.1.0
	 * @param string $operation Registered comment operation.
	 * @param array  $target Exact native comment target, with parent post type.
	 * @param array  $actor Current resolver-issued actor.
	 * @return array|\WP_Error Current facts or denial.
	 */
	public function pcov_policy_facts( string $operation, array $target, array $actor ): array|\WP_Error {
		$current = $this->pcov_actor( $actor );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( 'comment' !== ( $target['kind'] ?? null ) || ! in_array( $operation, array( 'pcov_comment_list', 'pcov_comment_edit', 'pcov_comment_transition' ), true ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 );
		}
		$type = $this->pcov_type( $target['type'] ?? null );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		if ( null === ( $target['id'] ?? null ) ) {
			if ( 'pcov_comment_list' !== $operation || ! user_can( $actor['user_id'], $type->cap->edit_posts ) ) {
				return self::pcov_error( 'pcov_forbidden', 403 );
			}
			$parent = $this->pcov_policy->pcov_decide( $actor, 'pcov_content_list', self::pcov_parent_target( $type->name, null ), array() );
			if ( is_wp_error( $parent ) ) {
				return $parent;
			}
			return array( 'allowed_operations' => array( 'pcov_comment_list' ) );
		}
		$item = $this->pcov_snapshot( $target['id'] );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( $item['post']->post_type !== $type->name || ( null !== ( $target['revision'] ?? null ) && $item['ref']['revision'] !== $target['revision'] ) ) {
			return self::pcov_error( 'pcov_revision_conflict', 409 );
		}
		$parent = $this->pcov_parent_permission( $actor, $item );
		if ( is_wp_error( $parent ) ) {
			return $parent;
		}
		return array(
			'allowed_operations'  => array( 'pcov_comment_list', 'pcov_comment_edit', 'pcov_comment_transition' ),
			'resource_id'         => $item['ref']['id'],
			'revision'            => $item['ref']['revision'],
			'authorized_user_ids' => array( $actor['user_id'] ),
		);
	}

	/**
	 * Counts and pages only comments passing current per-item authority.
	 *
	 * @since 0.1.0
	 * @param array $actor Current resolver-issued member.
	 * @param array $query Finite post type, status, search and page filters.
	 * @return array|\WP_Error Authorized native page without unrelated counts.
	 */
	public function pcov_list( array $actor, array $query ): array|\WP_Error {
		$current = $this->pcov_actor( $actor );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$filters = self::pcov_filters( $query );
		if ( is_wp_error( $filters ) ) {
			return $filters;
		}
		$types = $this->pcov_types( $actor );
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		if ( '' === $filters['post_type'] ) {
			$filters['post_type'] = array_key_first( $types ) ?? '';
		}
		if ( ! isset( $types[ $filters['post_type'] ] ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 );
		}
		$type     = $filters['post_type'];
		$target   = array(
			'kind'     => 'comment',
			'type'     => $type,
			'id'       => null,
			'revision' => null,
		);
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_comment_list', $target, array() );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$scope = $this->pcov_policy->pcov_scope(
			$actor,
			'pcov_content_list',
			array(
				'kind' => 'post',
				'type' => $type,
			),
			array( 'target' => self::pcov_parent_target( $type, null ) )
		);
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		$args = $this->pcov_query( $scope, $filters );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		$eligible = array();
		if ( null !== $args ) {
			// Native query batches are bounded; the complete scoped result is authorized before counting.
			$offset = 0;
			do {
				$batch = get_comments(
					array_replace(
						$args,
						array(
							'fields'        => 'ids',
							'number'        => 200,
							'offset'        => $offset,
							'no_found_rows' => true,
						)
					)
				);
				if ( ! is_array( $batch ) ) {
					return self::pcov_error( 'pcov_comment_read_failed', 503 );
				}
				foreach ( $batch as $id ) {
					$item = $this->pcov_snapshot( (int) $id );
					if ( is_wp_error( $item ) ) {
						continue;
					}
					$permission = $this->pcov_authorize( $actor, $item, 'pcov_comment_list' );
					if ( ! is_wp_error( $permission ) ) {
						$eligible[] = $item['ref']['id'];
					}
				}
				$batch_count = count( $batch );
				$offset     += $batch_count;
			} while ( 200 === $batch_count );
		}
		$total           = count( $eligible );
		$pages           = max( 1, (int) ceil( $total / $filters['per_page'] ) );
		$filters['page'] = min( $filters['page'], $pages );
		$items           = array();
		foreach ( array_slice( $eligible, ( $filters['page'] - 1 ) * $filters['per_page'], $filters['per_page'] ) as $id ) {
			$item = $this->pcov_snapshot( $id );
			if ( is_wp_error( $item ) ) {
				continue;
			}
			$permission = $this->pcov_authorize( $actor, $item, 'pcov_comment_list' );
			if ( is_wp_error( $permission ) ) {
				continue;
			}
			$items[] = $this->pcov_dto( $actor, $item );
		}
		return array(
			'filters'    => $filters,
			'post_types' => $types,
			'items'      => $items,
			'total'      => $total,
			'pages'      => $pages,
		);
	}

	/**
	 * Loads only the currently authorized quick-edit fields.
	 *
	 * @since 0.1.0
	 * @param array $actor Current member.
	 * @param int   $comment_id Actual native comment identifier.
	 * @return array|\WP_Error Editor model or refusal.
	 */
	public function pcov_editor( array $actor, int $comment_id ): array|\WP_Error {
		$current = $this->pcov_actor( $actor );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$item = $this->pcov_snapshot( $comment_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$allowed = $this->pcov_authorize( $actor, $item, 'pcov_comment_edit' );
		if ( is_wp_error( $allowed ) || ! in_array( $item['status'], array( 'approved', 'unapproved' ), true ) ) {
			return is_wp_error( $allowed ) ? $allowed : self::pcov_error( 'pcov_comment_state', 409 );
		}
		return array(
			'ref'       => $item['ref'],
			'post_type' => $item['post']->post_type,
			'name'      => $item['comment']->comment_author,
			'email'     => $item['comment']->comment_author_email,
			'url'       => $item['comment']->comment_author_url,
			'content'   => $item['comment']->comment_content,
		);
	}

	/**
	 * Normalizes one bounded action without accepting posted authority.
	 *
	 * @since 0.1.0
	 * @param array $command Typed action, post type, original references and optional patch.
	 * @return array|\WP_Error Stable logical command or invalid input.
	 */
	public function pcov_command( array $command ): array|\WP_Error {
		if ( array_diff( array_keys( $command ), array( 'action', 'post_type', 'targets', 'patch' ) ) ||
			! in_array( $command['action'] ?? null, array( 'approve', 'unapprove', 'spam', 'trash', 'quick_edit' ), true ) ||
			! is_array( $command['targets'] ?? null ) || ! array_is_list( $command['targets'] ) ||
			count( $command['targets'] ) < 1 || count( $command['targets'] ) > 100 ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$type = $this->pcov_type( $command['post_type'] ?? null );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		$targets = array();
		foreach ( $command['targets'] as $ref ) {
			if ( ! is_array( $ref ) || 3 !== count( $ref ) || array_diff( array_keys( $ref ), array( 'id', 'revision', 'version' ) ) ||
				! self::pcov_positive( $ref['id'] ?? null ) || ! self::pcov_positive( $ref['revision'] ?? null ) ||
				! is_string( $ref['version'] ?? null ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/D', $ref['version'] ) || isset( $targets[ $ref['id'] ] ) ) {
				return self::pcov_error( 'pcov_invalid_request', 400 );
			}
			$targets[ $ref['id'] ] = array(
				'id'       => $ref['id'],
				'revision' => $ref['revision'],
				'version'  => $ref['version'],
			);
		}
		ksort( $targets, SORT_NUMERIC );
		$patch = $command['patch'] ?? array();
		if ( ! is_array( $patch ) || array_diff( array_keys( $patch ), array( 'name', 'email', 'url', 'content' ) ) ||
			( 'quick_edit' === $command['action'] && ( 1 !== count( $targets ) || array() === $patch ) ) ||
			( 'quick_edit' !== $command['action'] && array() !== $patch ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$bounds = array(
			'name'    => 255,
			'email'   => 100,
			'url'     => 200,
			'content' => 65535,
		);
		foreach ( $patch as $key => $value ) {
			if ( ! is_string( $value ) || ! mb_check_encoding( $value, 'UTF-8' ) || strlen( $value ) > $bounds[ $key ] || str_contains( $value, "\0" ) ) {
				return self::pcov_error( 'pcov_invalid_request', 400 );
			}
			if ( 'email' === $key && '' !== $value && ! is_email( $value ) ) {
				return self::pcov_error( 'pcov_comment_email', 422 );
			}
			if ( 'url' === $key && '' !== $value && ( ! in_array( wp_parse_url( $value, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) || esc_url_raw( $value, array( 'http', 'https' ) ) !== $value ) ) {
				return self::pcov_error( 'pcov_comment_url', 422 );
			}
		}
		ksort( $patch, SORT_STRING );
		return array(
			'action'    => $command['action'],
			'post_type' => $type->name,
			'targets'   => array_values( $targets ),
			'patch'     => $patch,
		);
	}

	/**
	 * Checks every target and original version before issuing a transport ticket.
	 *
	 * @since 0.1.0
	 * @param array $actor Current member.
	 * @param array $command Original logical command.
	 * @return array|\WP_Error Normalized authorized command.
	 */
	public function pcov_prepare( array $actor, array $command ): array|\WP_Error {
		$current = $this->pcov_actor( $actor );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$command = $this->pcov_command( $command );
		if ( is_wp_error( $command ) ) {
			return $command;
		}
		$items = $this->pcov_preflight( $actor, $command, true );
		return is_wp_error( $items ) ? $items : $command;
	}

	/**
	 * Executes an intent-bound action after authorizing the entire selection.
	 *
	 * @since 0.1.0
	 * @param array $actor Current member.
	 * @param array $command Original command, including original versions.
	 * @param array $context Server-verified operation identifier.
	 * @return array|\WP_Error Durable truthful result or nonretryable refusal.
	 */
	public function pcov_execute( array $actor, array $command, array $context ): array|\WP_Error {
		$current = $this->pcov_actor( $actor );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$command = $this->pcov_command( $command );
		if ( is_wp_error( $command ) ) {
			return $command;
		}
		// Completed recovery still requires current permission, but not the old pre-effect revision.
		$items = $this->pcov_preflight( $actor, $command, false );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		$operation = 'quick_edit' === $command['action'] ? 'pcov_comment_edit' : 'pcov_comment_transition';
		$first     = $command['targets'][0];
		$target    = array(
			'kind'     => 'comment',
			'type'     => $command['post_type'],
			'id'       => $first['id'],
			'revision' => $first['revision'],
		);
		$receipt   = $this->pcov_operations->pcov_claim_operation(
			$actor,
			array(
				'operation'    => $operation,
				'operation_id' => $context['operation_id'] ?? null,
			),
			$target,
			array(
				'action'     => $command['action'],
				'post_type'  => $command['post_type'],
				'selection'  => count( $command['targets'] ),
				'intent_mac' => hash_hmac( 'sha256', (string) wp_json_encode( $command ), wp_salt( 'auth' ) ),
			)
		);
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( 'completed' === $receipt['state'] ) {
			return $receipt['result'];
		}
		$held      = array();
		$results   = array();
		$uncertain = false;
		try {
			foreach ( $command['targets'] as $ref ) {
				$key = 'pcov_comment_write_' . $ref['id'];
				if ( ! add_option( $key, $receipt['operation_id'], '', false ) ) {
					$this->pcov_operations->pcov_checkpoint_operation(
						$receipt['operation_id'],
						$receipt['revision'],
						array(
							'state' => 'failed',
							'phase' => 'validated',
						)
					);
					return self::pcov_error( 'pcov_comment_locked', 409, $receipt['operation_id'] );
				}
				$held[] = $key;
			}
			$items = $this->pcov_preflight( $actor, $command, true );
			if ( is_wp_error( $items ) ) {
				$this->pcov_operations->pcov_checkpoint_operation(
					$receipt['operation_id'],
					$receipt['revision'],
					array(
						'state' => 'failed',
						'phase' => 'validated',
					)
				);
				return $items;
			}
			$progress = $this->pcov_operations->pcov_checkpoint_operation(
				$receipt['operation_id'],
				$receipt['revision'],
				array(
					'state'    => 'claimed',
					'phase'    => 'persisting',
					'resource' => array(
						'kind'     => 'comment',
						'id'       => $first['id'],
						'revision' => $first['revision'],
					),
				)
			);
			if ( is_wp_error( $progress ) ) {
				return $progress;
			}
			$receipt = $progress;
			foreach ( $items as $item ) {
				if ( $uncertain ) {
					$results[] = array(
						'id'       => $item['ref']['id'],
						'effect'   => 'not_attempted',
						'code'     => 'pcov_operation_uncertain',
						'revision' => $item['ref']['revision'],
					);
					continue;
				}
				// Recheck revocation and native changes immediately before each dependent effect.
				$fresh      = $this->pcov_snapshot( $item['ref']['id'] );
				$permission = is_wp_error( $fresh ) ? $fresh : $this->pcov_authorize( $actor, $fresh, $operation, $command['action'] );
				if ( is_wp_error( $permission ) || is_wp_error( $fresh ) || $fresh['ref'] !== $item['ref'] ) {
					$results[] = array(
						'id'       => $item['ref']['id'],
						'effect'   => 'failed',
						'code'     => is_wp_error( $permission ) ? $permission->get_error_code() : 'pcov_revision_conflict',
						'revision' => $item['ref']['revision'],
					);
					continue;
				}
				try {
					$result = $this->pcov_apply( $command, $fresh );
				} catch ( \Throwable $error ) {
					$result = array(
						'id'       => $item['ref']['id'],
						'effect'   => 'uncertain',
						'code'     => 'pcov_comment_write_uncertain',
						'revision' => null,
					);
				}
				$results[] = $result;
				$uncertain = 'uncertain' === $result['effect'];
			}
			$changed = count( array_filter( $results, static fn( array $result ): bool => 'updated' === $result['effect'] ) );
			$failed  = count( array_filter( $results, static fn( array $result ): bool => in_array( $result['effect'], array( 'failed', 'uncertain', 'not_attempted' ), true ) ) );
			$result  = array(
				'operation_id' => $receipt['operation_id'],
				'effect'       => $changed > 0 ? 'updated' : 'unchanged',
				'resource'     => array(
					'kind'     => 'comment',
					'id'       => $first['id'],
					'revision' => $results[0]['revision'],
				),
				'state'        => $uncertain ? 'needs_reconciliation' : ( count( $results ) === $failed ? 'failed' : ( $failed > 0 ? 'partially_applied' : 'completed' ) ),
				'data'         => array(
					'action'   => $command['action'],
					'items'    => $results,
					'changed'  => $changed,
					'failed'   => $failed,
					'selected' => count( $results ),
				),
				'warnings'     => array(),
			);
			if ( $uncertain ) {
				$this->pcov_operations->pcov_checkpoint_operation(
					$receipt['operation_id'],
					$receipt['revision'],
					array(
						'state'    => 'needs_reconciliation',
						'phase'    => 'needs_reconciliation',
						'resource' => $result['resource'],
					)
				);
				$error           = self::pcov_error( 'pcov_comment_write_uncertain', 409, $receipt['operation_id'] );
				$data            = $error->get_error_data();
				$data['results'] = $result['data'];
				$error->add_data( $data );
				return $error;
			}
			$complete = $this->pcov_operations->pcov_complete_operation( $receipt['operation_id'], $receipt['revision'], $result );
			if ( is_wp_error( $complete ) ) {
				$error           = self::pcov_error( 'pcov_comment_write_uncertain', 409, $receipt['operation_id'] );
				$data            = $error->get_error_data();
				$data['results'] = $result['data'];
				$error->add_data( $data );
				return $error;
			}
			return $complete['result'];
		} catch ( \Throwable $error ) {
			$this->pcov_operations->pcov_checkpoint_operation(
				$receipt['operation_id'],
				$receipt['revision'],
				array(
					'state' => 'needs_reconciliation',
					'phase' => 'needs_reconciliation',
				)
			);
			return self::pcov_error( 'pcov_comment_write_uncertain', 409, $receipt['operation_id'] );
		} finally {
			foreach ( array_reverse( $held ) as $key ) {
				if ( get_option( $key ) === $receipt['operation_id'] ) {
					delete_option( $key );
				}
			}
		}
	}

	/**
	 * Renders the actual scoped table with an explicit same-origin transport.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current member.
	 * @param array  $query Current finite filters.
	 * @param array  $transport Server-built REST URLs and session nonce.
	 * @param string $instance_id Unique owned portal instance identifier.
	 * @return string|\WP_Error Escaped component HTML or refusal.
	 */
	public function pcov_render( array $actor, array $query, array $transport, string $instance_id ): string|\WP_Error {
		$model = $this->pcov_list( $actor, $query );
		if ( is_wp_error( $model ) ) {
			return $model;
		}
		if ( 1 !== preg_match( '/\Apcov-[a-zA-Z0-9_-]{1,80}\z/D', $instance_id ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		foreach ( array( 'list', 'editor', 'ticket', 'actions' ) as $key ) {
			if ( ! is_string( $transport[ $key ] ?? null ) || wp_parse_url( $transport[ $key ], PHP_URL_HOST ) !== wp_parse_url( rest_url(), PHP_URL_HOST ) || wp_parse_url( $transport[ $key ], PHP_URL_SCHEME ) !== wp_parse_url( rest_url(), PHP_URL_SCHEME ) || wp_parse_url( $transport[ $key ], PHP_URL_PORT ) !== wp_parse_url( rest_url(), PHP_URL_PORT ) ) {
				return self::pcov_error( 'pcov_dependency_unavailable', 503 );
			}
		}
		if ( ! is_string( $transport['nonce'] ?? null ) || ! is_array( $transport['strings'] ?? null ) ) {
			return self::pcov_error( 'pcov_dependency_unavailable', 503 );
		}
		$model['transport']   = $transport;
		$model['instance_id'] = $instance_id;
		require_once __DIR__ . '/../../public/comments/list.php';
		return pcov_comment_list( $model );
	}

	/**
	 * Renders the separately authorized quick-edit control.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current member.
	 * @param int    $comment_id Native comment identifier.
	 * @param string $instance_id Owned component identifier.
	 * @return string|\WP_Error Escaped editor or refusal.
	 */
	public function pcov_render_editor( array $actor, int $comment_id, string $instance_id ): string|\WP_Error {
		if ( 1 !== preg_match( '/\Apcov-[a-zA-Z0-9_-]{1,80}\z/D', $instance_id ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$model = $this->pcov_editor( $actor, $comment_id );
		if ( is_wp_error( $model ) ) {
			return $model;
		}
		$model['instance_id'] = $instance_id;
		require_once __DIR__ . '/../../public/comments/editor.php';
		return pcov_comment_editor( $model );
	}

	/**
	 * Reissues current cookie authority and rejects another actor or session.
	 *
	 * @since 0.1.0
	 * @param array $actor Previously server-issued member.
	 * @return array|\WP_Error Current member or denial.
	 */
	private function pcov_actor( array $actor ): array|\WP_Error {
		$current = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( 'user' !== ( $actor['kind'] ?? null ) || ! self::pcov_positive( $actor['user_id'] ?? null ) || ( $actor['key'] ?? null ) !== $current['key'] || $current['user_id'] !== $actor['user_id'] || get_current_user_id() !== $actor['user_id'] ) {
			return self::pcov_error( 'pcov_forbidden', 403 );
		}
		return $current;
	}

	/**
	 * Resolves a real comment-enabled noninternal post type.
	 *
	 * @since 0.1.0
	 * @param mixed $name Exact registered post type.
	 * @return \WP_Post_Type|\WP_Error Native type or refusal.
	 */
	private function pcov_type( mixed $name ): \WP_Post_Type|\WP_Error {
		if ( ! is_string( $name ) || '' === $name || str_starts_with( $name, 'pcov_' ) || ! post_type_supports( $name, 'comments' ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$type = get_post_type_object( $name );
		return $type instanceof \WP_Post_Type ? $type : self::pcov_error( 'pcov_invalid_request', 400 );
	}

	/**
	 * Exposes only native comment-enabled types currently permitted for listing.
	 *
	 * @since 0.1.0
	 * @param array $actor Current member.
	 * @return array|\WP_Error Post type labels keyed by exact type.
	 */
	private function pcov_types( array $actor ): array|\WP_Error {
		$types = array();
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			if ( is_wp_error( $this->pcov_type( $type->name ) ) ) {
				continue;
			}
			$allowed = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_comment_list',
				array(
					'kind'     => 'comment',
					'type'     => $type->name,
					'id'       => null,
					'revision' => null,
				),
				array()
			);
			if ( ! is_wp_error( $allowed ) ) {
				$types[ $type->name ] = $type->labels->name;
			}
		}
		return $types;
	}

	/**
	 * Builds a native parent target without inventing a saved content form.
	 *
	 * @since 0.1.0
	 * @param string   $type Actual parent type.
	 * @param int|null $id Actual native parent identifier.
	 * @return array Exact native policy target.
	 */
	private static function pcov_parent_target( string $type, ?int $id ): array {
		return array(
			'kind'     => 'post',
			'type'     => $type,
			'id'       => $id,
			'revision' => null,
		);
	}

	/**
	 * Intersects native comment permission with current parent read and edit policy.
	 *
	 * @since 0.1.0
	 * @param array $actor Current member.
	 * @param array $item Server-loaded comment and parent.
	 * @return bool|\WP_Error True or current refusal.
	 */
	private function pcov_parent_permission( array $actor, array $item ): bool|\WP_Error {
		if ( ! user_can( $actor['user_id'], 'edit_comment', $item['ref']['id'] ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 );
		}
		$target = self::pcov_parent_target( $item['post']->post_type, (int) $item['post']->ID );
		foreach ( array( 'pcov_content_read', 'pcov_content_edit' ) as $operation ) {
			$allowed = $this->pcov_policy->pcov_decide( $actor, $operation, $target, array() );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}
		return true;
	}

	/**
	 * Reads actual native comment state, parent and logical revision.
	 *
	 * @since 0.1.0
	 * @param mixed $id Native positive identifier.
	 * @return array|\WP_Error Exact current snapshot or refusal.
	 */
	private function pcov_snapshot( mixed $id ): array|\WP_Error {
		if ( ! self::pcov_positive( $id ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$comment = get_comment( $id );
		$post    = $comment instanceof \WP_Comment ? get_post( (int) $comment->comment_post_ID ) : null;
		if ( ! $comment instanceof \WP_Comment || ! $post instanceof \WP_Post || is_wp_error( $this->pcov_type( $post->post_type ) ) ) {
			return self::pcov_error( 'pcov_comment_unavailable', 404 );
		}
		$revision = $this->pcov_definitions->pcov_object_revision( 'comment', $id );
		if ( is_wp_error( $revision ) ) {
			return $revision;
		}
		$state = wp_get_comment_status( $comment );
		if ( ! in_array( $state, array( 'approved', 'unapproved', 'spam', 'trash' ), true ) ) {
			return self::pcov_error( 'pcov_comment_unavailable', 404 );
		}
		$facts = array();
		foreach ( array( 'comment_ID', 'comment_post_ID', 'comment_parent', 'user_id', 'comment_author', 'comment_author_email', 'comment_author_url', 'comment_author_IP', 'comment_date', 'comment_date_gmt', 'comment_content', 'comment_approved', 'comment_type', 'comment_agent' ) as $key ) {
			$facts[ $key ] = (string) $comment->$key;
		}
		return array(
			'comment' => $comment,
			'post'    => $post,
			'status'  => $state,
			'ref'     => array(
				'id'       => $id,
				'revision' => $revision,
				'version'  => hash_hmac( 'sha256', (string) wp_json_encode( $facts ), wp_salt( 'auth' ) ),
			),
		);
	}

	/**
	 * Checks current object permission and exact saved comment restrictions.
	 *
	 * @since 0.1.0
	 * @param array       $actor Current member.
	 * @param array       $item Current native snapshot.
	 * @param string      $operation Fixed registered action.
	 * @param string|null $action Optional concrete native transition.
	 * @return array|\WP_Error Current policy decision or refusal.
	 */
	private function pcov_authorize( array $actor, array $item, string $operation, ?string $action = null ): array|\WP_Error {
		$parent = $this->pcov_parent_permission( $actor, $item );
		if ( is_wp_error( $parent ) ) {
			return $parent;
		}
		$settings = $this->pcov_definitions->pcov_get_settings( 'access' );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$rule = $settings['values']['operations'][ $operation ] ?? array();
		if ( ! is_array( $rule ) ||
			( isset( $rule['post_types'] ) && ! in_array( $item['post']->post_type, $rule['post_types'], true ) ) ||
			( isset( $rule['states'] ) && ! in_array( $item['status'], $rule['states'], true ) ) ||
			( isset( $rule['author_ids'] ) && ! in_array( (int) $item['post']->post_author, $rule['author_ids'], true ) ) ||
			( 'own' === ( $rule['ownership'] ?? null ) && (int) $item['post']->post_author !== $actor['user_id'] ) ||
			( null !== $action && 'quick_edit' !== $action && isset( $rule['transitions'] ) && ! in_array( $action, $rule['transitions'], true ) ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 );
		}
		$target = array(
			'kind'     => 'comment',
			'type'     => $item['post']->post_type,
			'id'       => $item['ref']['id'],
			'revision' => $item['ref']['revision'],
		);
		return $this->pcov_policy->pcov_decide( $actor, $operation, $target, array() );
	}

	/**
	 * Preauthorizes every target before any selected item changes.
	 *
	 * @since 0.1.0
	 * @param array $actor Current member.
	 * @param array $command Normalized immutable command.
	 * @param bool  $versions Whether to require original pre-effect state.
	 * @return array|\WP_Error Entire authorized selection or zero-effect refusal.
	 */
	private function pcov_preflight( array $actor, array $command, bool $versions ): array|\WP_Error {
		$items     = array();
		$operation = 'quick_edit' === $command['action'] ? 'pcov_comment_edit' : 'pcov_comment_transition';
		foreach ( $command['targets'] as $ref ) {
			$item = $this->pcov_snapshot( $ref['id'] );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			if ( $command['post_type'] !== $item['post']->post_type ) {
				return self::pcov_error( 'pcov_forbidden', 403 );
			}
			$allowed = $this->pcov_authorize( $actor, $item, $operation, $command['action'] );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
			if ( $versions && ( $ref !== $item['ref'] || ! $this->pcov_action_available( $item['status'], $command['action'] ) ) ) {
				return self::pcov_error( 'pcov_revision_conflict', 409 );
			}
			$items[] = $item;
		}
		return $items;
	}

	/**
	 * Limits selected actions to native states without permanent deletion.
	 *
	 * @since 0.1.0
	 * @param string $status Actual native comment state.
	 * @param string $action Concrete selected action.
	 * @return bool Whether the action has a safe native implementation.
	 */
	private function pcov_action_available( string $status, string $action ): bool {
		if ( 'trash' === $action ) {
			return defined( 'EMPTY_TRASH_DAYS' ) && EMPTY_TRASH_DAYS > 0 && in_array( $status, array( 'approved', 'unapproved', 'spam' ), true );
		}
		return in_array( $status, array( 'approved', 'unapproved' ), true ) && in_array( $action, array( 'approve', 'unapprove', 'spam', 'quick_edit' ), true );
	}

	/**
	 * Performs one native effect and verifies actual post-effect persistence.
	 *
	 * @since 0.1.0
	 * @param array $command Normalized original command.
	 * @param array $item Authorized current native snapshot.
	 * @return array Safe per-item result, including uncertainty.
	 */
	private function pcov_apply( array $command, array $item ): array {
		$id     = $item['ref']['id'];
		$action = $command['action'];
		$fields = array(
			'name'    => 'comment_author',
			'email'   => 'comment_author_email',
			'url'     => 'comment_author_url',
			'content' => 'comment_content',
		);
		$before = $item['ref'];
		if ( ( 'approve' === $action && 'approved' === $item['status'] ) || ( 'unapprove' === $action && 'unapproved' === $item['status'] ) ) {
			return array(
				'id'       => $id,
				'effect'   => 'unchanged',
				'code'     => null,
				'revision' => $before['revision'],
			);
		}
		if ( 'quick_edit' === $action ) {
			$patch = array( 'comment_ID' => $id );
			foreach ( $command['patch'] as $key => $value ) {
				$patch[ $fields[ $key ] ] = match ( $key ) {
					'content' => wp_kses_post( $value ),
					'url' => esc_url_raw( $value, array( 'http', 'https' ) ),
					'email' => sanitize_email( $value ),
					default => sanitize_text_field( $value ),
				};
			}
			$write = wp_update_comment( wp_slash( $patch ), true );
		} elseif ( 'spam' === $action ) {
			$write = wp_spam_comment( $id );
		} elseif ( 'trash' === $action ) {
			$write = wp_trash_comment( $id );
		} else {
			$write = wp_set_comment_status( $id, 'approve' === $action ? 'approve' : 'hold', true );
		}
		clean_comment_cache( $id );
		$after = $this->pcov_snapshot( $id );
		if ( is_wp_error( $after ) ) {
			return array(
				'id'       => $id,
				'effect'   => 'uncertain',
				'code'     => 'pcov_comment_write_uncertain',
				'revision' => null,
			);
		}
		$changed = ! hash_equals( $before['version'], $after['ref']['version'] );
		if ( is_wp_error( $write ) || false === $write ) {
			return array(
				'id'       => $id,
				'effect'   => $changed ? 'uncertain' : 'failed',
				'code'     => $changed ? 'pcov_comment_write_uncertain' : 'pcov_comment_write_failed',
				'revision' => $after['ref']['revision'],
			);
		}
		$expected = array(
			'approve'   => 'approved',
			'unapprove' => 'unapproved',
			'spam'      => 'spam',
			'trash'     => 'trash',
		);
		if ( isset( $expected[ $action ] ) && $expected[ $action ] !== $after['status'] ) {
			return array(
				'id'       => $id,
				'effect'   => $changed ? 'uncertain' : 'failed',
				'code'     => 'pcov_comment_write_failed',
				'revision' => $after['ref']['revision'],
			);
		}
		if ( $changed ) {
			$revision = $this->pcov_definitions->pcov_bump_object_revision( 'comment', $id );
			if ( is_wp_error( $revision ) ) {
				return array(
					'id'       => $id,
					'effect'   => 'uncertain',
					'code'     => 'pcov_comment_revision_failed',
					'revision' => null,
				);
			}
		} else {
			$revision = $after['ref']['revision'];
		}
		return array(
			'id'       => $id,
			'effect'   => $changed ? 'updated' : 'unchanged',
			'code'     => null,
			'revision' => $revision,
		);
	}

	/**
	 * Validates only the selected native list filters.
	 *
	 * @since 0.1.0
	 * @param array $query Raw finite filter input.
	 * @return array|\WP_Error Normalized page filters.
	 */
	private static function pcov_filters( array $query ): array|\WP_Error {
		if ( array_diff( array_keys( $query ), array( 'post_type', 'status', 'search', 'page', 'per_page' ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$result = array_replace(
			array(
				'post_type' => '',
				'status'    => 'all',
				'search'    => '',
				'page'      => 1,
				'per_page'  => 20,
			),
			$query
		);
		if ( ! is_string( $result['post_type'] ) || strlen( $result['post_type'] ) > 20 ||
			! in_array( $result['status'], array( 'all', 'approved', 'unapproved', 'spam', 'trash' ), true ) ||
			! is_string( $result['search'] ) || ! mb_check_encoding( $result['search'], 'UTF-8' ) || strlen( $result['search'] ) > 200 ||
			! is_int( $result['page'] ) || $result['page'] < 1 || $result['page'] > 1000000 ||
			! is_int( $result['per_page'] ) || $result['per_page'] < 1 || $result['per_page'] > 100 ) {
			return self::pcov_error( 'pcov_invalid_request', 400 );
		}
		$result['search'] = sanitize_text_field( $result['search'] );
		return $result;
	}

	/**
	 * Translates only the shared finite parent scope into native query arguments.
	 *
	 * @since 0.1.0
	 * @param array $scope Server-produced parent content scope.
	 * @param array $filters Normalized comment filters.
	 * @return array|null|\WP_Error Native query, empty scope or unsupported-scope refusal.
	 */
	private function pcov_query( array $scope, array $filters ): array|null|\WP_Error {
		if ( 'post' !== ( $scope['resource_kind'] ?? null ) || ( $scope['resource_type'] ?? null ) !== $filters['post_type'] ||
			! in_array( $scope['mode'] ?? null, array( 'own', 'policy', 'ids', 'none' ), true ) ||
			! is_array( $scope['subject_ids'] ?? null ) || ! is_array( $scope['excluded_ids'] ?? null ) || ! is_array( $scope['states'] ?? null ) ) {
			return self::pcov_error( 'pcov_dependency_unavailable', 503 );
		}
		if ( 'none' === $scope['mode'] || ( in_array( $scope['mode'], array( 'own', 'ids' ), true ) && array() === $scope['subject_ids'] ) ) {
			return null;
		}
		foreach ( array_merge( $scope['subject_ids'], $scope['excluded_ids'] ) as $id ) {
			if ( ! self::pcov_positive( $id ) ) {
				return self::pcov_error( 'pcov_dependency_unavailable', 503 );
			}
		}
		$args = array(
			'post_type'    => $filters['post_type'],
			'status'       => match ( $filters['status'] ) {
			'unapproved' => 'hold', 'approved' => 'approve', default => $filters['status'] },
			'search'       => $filters['search'],
			'orderby'      => array(
				'comment_date_gmt' => 'DESC',
				'comment_ID'       => 'DESC',
			),
			'order'        => 'DESC',
			'post__not_in' => $scope['excluded_ids'],
			'post_status'  => array() !== $scope['states'] ? $scope['states'] : get_post_stati( array(), 'names' ),
		);
		if ( 'own' === $scope['mode'] || ( 'policy' === $scope['mode'] && array() !== $scope['subject_ids'] ) ) {
			$args['post_author__in'] = $scope['subject_ids'];
		} elseif ( 'ids' === $scope['mode'] ) {
			$args['post__in'] = $scope['subject_ids'];
		} elseif ( 'pcov_all_posts' !== ( $scope['predicate_key'] ?? null ) ) {
			return self::pcov_error( 'pcov_dependency_unavailable', 503 );
		}
		return $args;
	}

	/**
	 * Builds a safe authorized row with actual permitted actions.
	 *
	 * @since 0.1.0
	 * @param array $actor Current member.
	 * @param array $item Authorized native snapshot.
	 * @return array Finite presentation row without private author email or IP.
	 */
	private function pcov_dto( array $actor, array $item ): array {
		$actions = array();
		foreach ( array( 'approve', 'unapprove', 'quick_edit', 'spam', 'trash' ) as $action ) {
			if ( ! $this->pcov_action_available( $item['status'], $action ) ||
				( 'approve' === $action && 'approved' === $item['status'] ) || ( 'unapprove' === $action && 'unapproved' === $item['status'] ) ) {
				continue;
			}
			$decision = $this->pcov_authorize( $actor, $item, 'quick_edit' === $action ? 'pcov_comment_edit' : 'pcov_comment_transition', $action );
			if ( ! is_wp_error( $decision ) ) {
				$actions[] = $action;
			}
		}
		return array(
			'ref'          => $item['ref'],
			'author'       => $item['comment']->comment_author,
			'excerpt'      => wp_html_excerpt( wp_strip_all_tags( $item['comment']->comment_content ), 240, '…' ),
			'status'       => $item['status'],
			'date'         => get_comment_date( '', $item['comment'] ),
			'parent_title' => get_the_title( $item['post'] ),
			'parent_id'    => (int) $item['post']->ID,
			'actions'      => $actions,
		);
	}

	/**
	 * Checks a positive exact JSON-safe native integer.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate native identifier.
	 * @return bool Whether the value is an exact supported integer.
	 */
	private static function pcov_positive( mixed $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= 9007199254740991;
	}

	/**
	 * Returns a safe error without exposing private comment input.
	 *
	 * @since 0.1.0
	 * @param string      $code Stable error code.
	 * @param int         $status Actual HTTP status.
	 * @param string|null $operation_id Optional original operation identifier.
	 * @return \WP_Error Safe nonretryable error.
	 */
	private static function pcov_error( string $code, int $status, ?string $operation_id = null ): \WP_Error {
		$messages = array(
			'pcov_forbidden'               => __( 'You cannot manage these comments.', 'portalcove' ),
			'pcov_invalid_request'         => __( 'Choose valid comment filters and actions.', 'portalcove' ),
			'pcov_revision_conflict'       => __( 'A selected comment changed. Refresh and review the selection.', 'portalcove' ),
			'pcov_comment_unavailable'     => __( 'This comment is unavailable.', 'portalcove' ),
			'pcov_comment_locked'          => __( 'Another action is changing a selected comment. Refresh its current state.', 'portalcove' ),
			'pcov_comment_write_uncertain' => __( 'The action stopped with an unconfirmed result. Review the current comments before taking another action. This operation will not run again.', 'portalcove' ),
			'pcov_comment_email'           => __( 'Enter a valid comment author email address.', 'portalcove' ),
			'pcov_comment_url'             => __( 'Enter an HTTP or HTTPS comment author website.', 'portalcove' ),
		);
		return new \WP_Error(
			$code,
			$messages[ $code ] ?? __( 'The comments could not be loaded or changed. Refresh their current state.', 'portalcove' ),
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => $operation_id,
				'retry_after'  => null,
			)
		);
	}
}
