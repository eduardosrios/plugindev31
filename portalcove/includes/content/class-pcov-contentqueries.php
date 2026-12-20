<?php
/**
 * Policy-scoped native content collections.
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
 * Applies policy scope before native query totals and pagination.
 *
 * @since 0.1.0
 */
final class Pcov_ContentQueries {
	/**
	 * Optional installed and backfilled indexed form relation.
	 *
	 * @since 0.1.0
	 * @var Pcov_ContentIndex|null
	 */
	private ?Pcov_ContentIndex $pcov_index;

	/**
	 * Constructs the finite native collection query.
	 *
	 * @since 0.1.0
	 * @param Pcov_ContentIndex|null $index Installed form relation, when available.
	 */
	public function __construct( ?Pcov_ContentIndex $index = null ) {
		$this->pcov_index = $index;
	}

	/**
	 * Queries only the current policy's permitted native objects.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-resolved actor.
	 * @param array $scope Current policy scope.
	 * @param array $query Bounded type/status/search/page filters.
	 * @return array|\WP_Error Native posts and permitted total/page metadata.
	 */
	public function pcov_query( array $actor, array $scope, array $query ): array|\WP_Error {
		$page     = $query['page'] ?? 1;
		$per_page = $query['per_page'] ?? 20;
		if ( ! is_int( $page ) || 1 > $page || ! is_int( $per_page ) || 1 > $per_page || 100 < $per_page ) {
			return new \WP_Error( 'pcov_invalid_page', __( 'Choose a valid content page.', 'portalcove' ), array( 'status' => 422 ) );
		}
		$mode   = $scope['mode'] ?? 'none';
		$type   = $scope['resource_type'] ?? null;
		$states = $scope['states'] ?? array();
		if ( 'none' === $mode || ! is_string( $type ) || ! post_type_exists( $type ) || ! is_array( $states ) || ! $states ) {
			return array(
				'items'    => array(),
				'total'    => 0,
				'page'     => $page,
				'per_page' => $per_page,
			);
		}
		if ( isset( $query['post_type'] ) && ( ! is_string( $query['post_type'] ) || $query['post_type'] !== $type ) ) {
			return new \WP_Error( 'pcov_type_denied', __( 'This content type is not available in this view.', 'portalcove' ), array( 'status' => 403 ) );
		}
		$dates = $this->pcov_dates( $query );
		if ( is_wp_error( $dates ) ) {
			return $dates; }
		$tags = $query['tag_ids'] ?? array();
		if ( ! is_array( $tags ) || ! array_is_list( $tags ) || count( $tags ) > 50 || count( array_unique( $tags, SORT_REGULAR ) ) !== count( $tags ) ) {
			return new \WP_Error( 'pcov_invalid_tags', __( 'Choose valid tags.', 'portalcove' ), array( 'status' => 422 ) );
		}
		if ( $tags && ! is_object_in_taxonomy( $type, 'post_tag' ) ) {
			return new \WP_Error( 'pcov_tags_denied', __( 'Tags are not available for this content type.', 'portalcove' ), array( 'status' => 403 ) ); }
		foreach ( $tags as $tag_id ) {
			$term = is_int( $tag_id ) && $tag_id > 0 ? get_term( $tag_id, 'post_tag' ) : null;
			if ( ! $term instanceof \WP_Term || 'post_tag' !== $term->taxonomy ) {
				return new \WP_Error( 'pcov_invalid_tags', __( 'Choose an existing tag.', 'portalcove' ), array( 'status' => 422 ) ); }
		}
		$orderby = $query['orderby'] ?? 'date';
		$order   = $query['order'] ?? 'desc';
		if ( ! in_array( $orderby, array( 'date', 'modified', 'title', 'ID' ), true ) || ! in_array( $order, array( 'asc', 'desc' ), true ) ) {
			return new \WP_Error( 'pcov_invalid_order', __( 'Choose a supported content order.', 'portalcove' ), array( 'status' => 422 ) ); }
		$args = array(
			'post_type'           => $type,
			'post_status'         => $states,
			'posts_per_page'      => $per_page,
			'paged'               => $page,
			'orderby'             => array(
				$orderby => strtoupper( $order ),
				'ID'     => strtoupper( $order ),
			),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
		);
		if ( $dates ) {
			$args['date_query'] = array( $dates ); }
		if ( $tags ) {
			$args['tag__in'] = $tags;
		}
		if ( 'own' === $mode ) {
			if ( ! isset( $actor['user_id'] ) || ! is_int( $actor['user_id'] ) || 1 > $actor['user_id'] ) {
				return new \WP_Error( 'pcov_scope_denied', __( 'This content collection is not available.', 'portalcove' ), array( 'status' => 403 ) );
			}
			$args['author__in'] = array( $actor['user_id'] );
		} elseif ( 'ids' === $mode ) {
			$ids = $scope['subject_ids'] ?? array();
			if ( ! is_array( $ids ) || ! $ids || array_filter( $ids, static fn( $id ) => ! is_int( $id ) || 1 > $id ) ) {
				return array(
					'items'    => array(),
					'total'    => 0,
					'page'     => $page,
					'per_page' => $per_page,
				);
			}
			$args['post__in'] = $ids;
		} elseif ( 'policy' === $mode && 'pcov_all_posts' === ( $scope['predicate_key'] ?? null ) ) {
			$authors = $scope['subject_ids'] ?? null;
			if ( null !== $authors && ( ! is_array( $authors ) || ! $authors || array_filter( $authors, static fn( $id ) => ! is_int( $id ) || 1 > $id ) ) ) {
				return new \WP_Error( 'pcov_scope_denied', __( 'This content collection is not available.', 'portalcove' ), array( 'status' => 403 ) );
			}
			$args['author__in'] = $authors ?? array();
		} elseif ( 'public' === $mode ) {
			$args['post_status'] = array_values( array_intersect( $states, array( 'publish' ) ) );
			if ( ! $args['post_status'] ) {
				return array(
					'items'    => array(),
					'total'    => 0,
					'page'     => $page,
					'per_page' => $per_page,
				);
			}
		} else {
			return new \WP_Error( 'pcov_scope_unsupported', __( 'This content collection requires its supported scope.', 'portalcove' ), array( 'status' => 403 ) );
		}
		if ( isset( $scope['excluded_ids'] ) && is_array( $scope['excluded_ids'] ) ) {
			$args['post__not_in'] = $scope['excluded_ids'];
		}
		if ( isset( $query['status'] ) ) {
			if ( ! is_string( $query['status'] ) || ! in_array( $query['status'], $args['post_status'], true ) ) {
				return new \WP_Error( 'pcov_status_denied', __( 'This status filter is not available.', 'portalcove' ), array( 'status' => 403 ) );
			}
			$args['post_status'] = array( $query['status'] );
		}
		if ( isset( $query['search'] ) ) {
			if ( ! is_string( $query['search'] ) || 200 < strlen( $query['search'] ) ) {
				return new \WP_Error( 'pcov_invalid_search', __( 'Enter a shorter search.', 'portalcove' ), array( 'status' => 422 ) );
			}
			$args['s'] = $query['search'];
		}
		if ( isset( $query['form_id'] ) ) {
			if ( ! is_int( $query['form_id'] ) || 1 > $query['form_id'] ) {
				return new \WP_Error( 'pcov_invalid_form', __( 'Choose a valid content form.', 'portalcove' ), array( 'status' => 422 ) );
			}
			if ( null === $this->pcov_index ) {
				return new \WP_Error( 'pcov_content_index_unavailable', __( 'The content form filter is not ready. Please try again later.', 'portalcove' ), array( 'status' => 503 ) );
			}
		}
		$result = isset( $query['form_id'] ) ? $this->pcov_index->pcov_query( $args, $query['form_id'] ) : new \WP_Query( $args );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'items'    => $result->posts,
			'total'    => (int) $result->found_posts,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}
	/**
	 * Validates real calendar days against the site's native local post-date column.
	 *
	 * @since 0.1.0
	 * @param array $query Optional date_from/date_to values.
	 * @return array|\WP_Error Inclusive native date clause or a safe validation error.
	 */
	private function pcov_dates( array $query ): array|\WP_Error {
		$clause = array();
		$values = array();
		foreach ( array(
			'date_from' => 'after',
			'date_to'   => 'before',
		) as $key => $side ) {
			if ( ! isset( $query[ $key ] ) ) {
				continue; }
			$value = $query[ $key ];
			if ( ! is_string( $value ) || ! preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $value ) ) {
				return new \WP_Error( 'pcov_invalid_date', __( 'Use a valid date in YYYY-MM-DD format.', 'portalcove' ), array( 'status' => 422 ) ); }
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
			if ( false === $date || (int) $date->format( 'Y' ) < 1 || $date->format( 'Y-m-d' ) !== $value ) {
				return new \WP_Error( 'pcov_invalid_date', __( 'Choose an existing calendar date.', 'portalcove' ), array( 'status' => 422 ) ); }
			$values[ $key ]  = $value;
			$clause[ $side ] = array(
				'year'  => (int) $date->format( 'Y' ),
				'month' => (int) $date->format( 'm' ),
				'day'   => (int) $date->format( 'd' ),
			);
		}
		if ( isset( $values['date_from'], $values['date_to'] ) && $values['date_from'] > $values['date_to'] ) {
			return new \WP_Error( 'pcov_invalid_date_range', __( 'The end date must follow the start date.', 'portalcove' ), array( 'status' => 422 ) ); }
		return $clause ? array_merge(
			array(
				'column'    => 'post_date',
				'inclusive' => true,
			),
			$clause
		) : array();
	}
}
