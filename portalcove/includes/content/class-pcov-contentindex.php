<?php
/**
 * Indexed native post-to-form associations for correct scoped pagination.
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
 * Keeps selected form filtering on an indexed relation instead of post metadata.
 *
 * @since 0.1.0
 */
final class Pcov_ContentIndex {
	/**
	 * Current site's WordPress database.
	 *
	 * @since 0.1.0
	 * @var \wpdb
	 */
	private \wpdb $pcov_database;
	/**
	 * Fixed site-prefixed association table.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	private string $pcov_table;
	/**
	 * Constructs the relation without installing or changing its schema.
	 *
	 * @since 0.1.0
	 * @param \wpdb $database Current site's native database.
	 */
	public function __construct( \wpdb $database ) {
		$this->pcov_database = $database;
		$this->pcov_table    = $database->prefix . 'pcov_content_forms';
	}
	/**
	 * Verifies installed relation and root-accepted completed backfill state.
	 *
	 * @since 0.1.0
	 * @return true|\WP_Error True only when form filtering is ready.
	 */
	public function pcov_ready(): true|\WP_Error {
		$state = get_option( 'pcov_content_index_state' );
		if ( ! is_array( $state ) || true !== ( $state['ready'] ?? false ) || 1 !== ( $state['schema_version'] ?? null ) ) {
			return $this->pcov_unavailable();
		}
		return $this->pcov_available();
	}
	/**
	 * Binds the actual originating saved form after native persistence.
	 *
	 * @since 0.1.0
	 * @param int $post_id Actual native post ID.
	 * @param int $form_id Server-resolved originating form ID.
	 * @return true|\WP_Error True after indexed association persistence.
	 */
	public function pcov_bind( int $post_id, int $form_id ): true|\WP_Error {
		$available = $this->pcov_available();
		if ( is_wp_error( $available ) || 1 > $post_id || 1 > $form_id || ! get_post( $post_id ) ) {
			return is_wp_error( $available ) ? $available : $this->pcov_unavailable();
		}
		$result = $this->pcov_database->replace(
			$this->pcov_table,
			array(
				'post_id' => $post_id,
				'form_id' => $form_id,
			),
			array( '%d', '%d' )
		);
		return false === $result ? $this->pcov_unavailable() : true;
	}
	/**
	 * Removes an association only after its native post was permanently deleted.
	 *
	 * @since 0.1.0
	 * @param int $post_id Permanently deleted post ID.
	 * @return true|\WP_Error True after native deletion and index cleanup.
	 */
	public function pcov_unbind( int $post_id ): true|\WP_Error {
		$available = $this->pcov_available();
		if ( is_wp_error( $available ) || 1 > $post_id || get_post( $post_id ) ) {
			return is_wp_error( $available ) ? $available : $this->pcov_unavailable();
		}
		$result = $this->pcov_database->delete( $this->pcov_table, array( 'post_id' => $post_id ), array( '%d' ) );
		return false === $result ? $this->pcov_unavailable() : true;
	}
	/**
	 * Runs a native query with one instance-bound indexed form join.
	 *
	 * @since 0.1.0
	 * @param array $args Policy-scoped native query arguments.
	 * @param int   $form_id Permitted selected form ID.
	 * @return \WP_Query|\WP_Error Native query retaining scoped counts and pagination.
	 */
	public function pcov_query( array $args, int $form_id ): \WP_Query|\WP_Error {
		$ready = $this->pcov_ready();
		if ( is_wp_error( $ready ) || 1 > $form_id ) {
			return is_wp_error( $ready ) ? $ready : $this->pcov_unavailable();
		}
		$query                            = new \WP_Query();
		$token                            = wp_generate_uuid4();
		$args['pcov_content_index_token'] = $token;
		$args['suppress_filters']         = false;
		$database                         = $this->pcov_database;
		$table                            = $this->pcov_table;
		$join_filter                      = static function ( string $join, \WP_Query $candidate ) use ( $query, $token, $database, $table, $form_id ): string {
			if ( $candidate !== $query || $candidate->get( 'pcov_content_index_token' ) !== $token ) {
				return $join;
			}
			return $join . $database->prepare( ' INNER JOIN %i AS pcov_content_form_match ON pcov_content_form_match.post_id = %i.ID AND pcov_content_form_match.form_id = %d ', $table, $database->posts, $form_id );
		};
		add_filter( 'posts_join', $join_filter, 10, 2 );
		try {
			$query->query( $args );
		} finally {
			remove_filter( 'posts_join', $join_filter, 10 );
		}
		return $query;
	}
	/**
	 * Recovers one bounded native-ID page of historical form associations.
	 *
	 * Does not mark readiness. The root persists the returned cursor and only
	 * accepts ready after a complete pass while new writes maintain this index.
	 *
	 * @since 0.1.0
	 * @param int $after_id Previous accepted native post cursor, initially zero.
	 * @param int $limit Maximum posts inspected in this call, at most 500.
	 * @return array|\WP_Error Cursor, scanned/associated counts and completion flag.
	 */
	public function pcov_backfill( int $after_id, int $limit = 100 ): array|\WP_Error {
		$available = $this->pcov_available();
		if ( is_wp_error( $available ) || 0 > $after_id || 1 > $limit || 500 < $limit ) {
			return is_wp_error( $available ) ? $available : $this->pcov_unavailable();
		}
		$ids = $this->pcov_database->get_col( $this->pcov_database->prepare( 'SELECT ID FROM %i WHERE ID > %d ORDER BY ID ASC LIMIT %d', $this->pcov_database->posts, $after_id, $limit ) );
		if ( ! is_array( $ids ) || '' !== $this->pcov_database->last_error ) {
			return $this->pcov_unavailable();
		}
		$associated = 0;
		foreach ( $ids as $native_id ) {
			$post_id = (int) $native_id;
			$values  = get_post_meta( $post_id, '_pcov_form_id', false );
			if ( $values ) {
				$values = array_values( array_unique( $values ) );
				if ( 1 !== count( $values ) || ! is_string( $values[0] ) || 1 !== preg_match( '/^[1-9][0-9]{0,15}$/D', $values[0] ) || 9007199254740991 < (int) $values[0] ) {
					return $this->pcov_unavailable();
				}
				$bound = $this->pcov_bind( $post_id, (int) $values[0] );
				if ( is_wp_error( $bound ) ) {
					return $bound;
				}
				++$associated;
			}
			$after_id = $post_id;
		}
		return array(
			'cursor'     => $after_id,
			'scanned'    => count( $ids ),
			'associated' => $associated,
			'complete'   => count( $ids ) < $limit,
		);
	}
	/**
	 * Checks the exact installed site table without creating it.
	 *
	 * @since 0.1.0
	 * @return true|\WP_Error True when the prepared relation exists.
	 */
	private function pcov_available(): true|\WP_Error {
		$found = $this->pcov_database->get_var( $this->pcov_database->prepare( 'SHOW TABLES LIKE %s', $this->pcov_database->esc_like( $this->pcov_table ) ) );
		return $found === $this->pcov_table ? true : $this->pcov_unavailable();
	}
	/**
	 * Returns a non-disclosing index setup refusal.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Missing or incomplete selected form index.
	 */
	private function pcov_unavailable(): \WP_Error {
		return new \WP_Error(
			'pcov_content_index_unavailable',
			__( 'The content form filter is not ready. Please try again later.', 'portalcove' ),
			array(
				'status'    => 503,
				'retryable' => true,
			)
		);
	}
}
