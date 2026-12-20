<?php
/**
 * Permission-bound public profile tabs, components and user asset presentation.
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
 * Exposes only currently listed profile fields and permitted published activity.
 *
 * @since 0.1.0
 */
final class Pcov_ProfileDisplay {
	/**
	 * Current directory authority and selected public field reader.
	 *
	 * @var Pcov_Directory
	 */
	private Pcov_Directory $pcov_directory;
	/**
	 * Current saved native post visibility.
	 *
	 * @var Pcov_ContentVisibility
	 */
	private Pcov_ContentVisibility $pcov_visibility;
	/**
	 * Actual persisted user asset binding and promotion facts.
	 *
	 * @var Pcov_AssetRepository
	 */
	private Pcov_AssetRepository $pcov_assets;
	/**
	 * Binds actual public-content and user media authority without installing hooks.
	 *
	 * @since 0.1.0
	 * @param Pcov_Directory         $directory Current directory service.
	 * @param Pcov_ContentVisibility $visibility Current full-content visibility service.
	 * @param Pcov_AssetRepository   $assets Actual private asset repository.
	 */
	public function __construct( Pcov_Directory $directory, Pcov_ContentVisibility $visibility, Pcov_AssetRepository $assets ) {
		$this->pcov_directory  = $directory;
		$this->pcov_visibility = $visibility;
		$this->pcov_assets     = $assets;
	}
	/**
	 * Reads one current visible profile tab with counts scoped before pagination.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-issued viewer.
	 * @param int   $directory_id Saved directory.
	 * @param int   $user_id Current listed member.
	 * @param array $query Finite tab and page choices.
	 * @return array|\WP_Error Public profile, selected tab and scoped rows.
	 */
	public function pcov_model( array $actor, int $directory_id, int $user_id, array $query = array() ): array|\WP_Error {
		if ( array_diff( array_keys( $query ), array( 'tab', 'page' ) ) || ( isset( $query['page'] ) && ( ! is_int( $query['page'] ) || $query['page'] < 1 || $query['page'] > 100000 ) ) || ( isset( $query['tab'] ) && ! is_string( $query['tab'] ) ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_query', 400 );
		}
		$profile = $this->pcov_directory->pcov_profile( $actor, $directory_id, $user_id );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		$config = $this->pcov_directory->pcov_config( $directory_id );
		if ( is_wp_error( $config ) || $profile['config_revision'] !== $config['revision'] ) {
			return Pcov_Directory::pcov_error( 'pcov_revision_conflict', 409 );
		}
		$tab_ids = array_column( $profile['tabs'], 'id' );
		$tab_id  = $query['tab'] ?? ( in_array( $config['start_tab'], $tab_ids, true ) ? $config['start_tab'] : ( $tab_ids[0] ?? '' ) );
		$index   = array_search( $tab_id, $tab_ids, true );
		if ( false === $index ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		$tab  = $profile['tabs'][ $index ];
		$rows = match ( $tab['kind'] ) {
			'posts' => $this->pcov_posts( $actor, $config, $user_id ),
			'comments' => $this->pcov_comments( $actor, $config, $user_id ),
			'activity' => $this->pcov_activity( $actor, $config, $user_id ),
			default => array(),
		};
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( in_array( $tab['kind'], array( 'fields', 'files' ), true ) ) {
			foreach ( $tab['field_ids'] as $id ) {
				$field = $profile['fields'][ $id ] ?? null;
				if ( is_array( $field ) && ( 'fields' === $tab['kind'] || in_array( $field['type'], array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo' ), true ) ) ) {
					$rows[] = $field;
				}
			}
		}
		$page  = $query['page'] ?? 1;
		$total = count( $rows );
		return array(
			'profile'         => $profile,
			'tab'             => $tab,
			'rows'            => array_slice( $rows, ( $page - 1 ) * $config['per_page'], $config['per_page'] ),
			'total'           => $total,
			'total_pages'     => (int) ceil( $total / $config['per_page'] ),
			'page'            => $page,
			'layout'          => $config['profile_layout'],
			'avatar_field_id' => $config['avatar_field_id'],
			'cover_field_id'  => $config['cover_field_id'],
			'avatar_size'     => $config['avatar_size'],
			'avatar_shape'    => $config['avatar_shape'],
			'bio_length'      => $config['bio_length'],
			'actions'         => array_map(
				static fn( array $action ): array => array(
					'label' => $action['label'],
					'url'   => $action['url'],
				),
				array_values( array_filter( $config['actions'], static fn( array $action ): bool => Pcov_AccessSettings::pcov_audience( $action['audience'], $actor ) && ( ! $action['owner_only'] || $profile['owner'] ) ) )
			),
			'owner_images'    => $profile['owner'] && $config['allow_owner_images'],
		);
	}
	/**
	 * Verifies actual public user binding and every native attachment provenance field.
	 *
	 * @since 0.1.0
	 * @param array $actor Current authorized directory viewer.
	 * @param array $form Current saved form.
	 * @param array $target Current authorized native user.
	 * @param array $field Current selected public media field.
	 * @param mixed $value Actual stored typed user value.
	 * @return array|\WP_Error Safe already public native asset descriptors.
	 */
	public function pcov_media( array $actor, array $form, array $target, array $field, mixed $value ): array|\WP_Error {
		if ( true !== ( $field['output']['public'] ?? false ) || 'user' !== ( $target['kind'] ?? null ) || ! is_int( $target['id'] ?? null ) || $target['id'] < 1 || ! get_userdata( $target['id'] ) || ! in_array( $actor['kind'] ?? null, array( 'user', 'public' ), true ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_media_unavailable', 404 );
		}
		if ( null === $value || '' === $value || array() === $value ) {
			return array();
		}
		if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 100 ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_media_unavailable', 404 );
		}
		$items = array();
		foreach ( $value as $entry ) {
			$ref = is_array( $entry ) ? ( $entry['asset_ref'] ?? null ) : null;
			if ( ! is_array( $ref ) || 'private_asset' !== ( $ref['kind'] ?? null ) || ! is_int( $ref['id'] ?? null ) || ! is_int( $ref['revision'] ?? null ) ) {
				return Pcov_Directory::pcov_error( 'pcov_directory_media_unavailable', 404 );
			}
			$record = $this->pcov_assets->pcov_read_asset( $ref['id'] );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			$attachment_id = is_array( $record ) ? ( $record['promoted_attachment_id'] ?? null ) : null;
			if ( ! is_array( $record ) || ( $record['asset'] ?? null ) !== $ref || 'public' !== ( $record['visibility'] ?? null ) || ! in_array( $record['state'] ?? null, array( 'bound', 'promoted' ), true ) || ( $record['bound_target']['kind'] ?? null ) !== 'user' || ( $record['bound_target']['id'] ?? null ) !== $target['id'] || ( $record['form_id'] ?? null ) !== $form['form_id'] || ( $record['form_revision'] ?? null ) !== $form['revision'] || ( $record['field_id'] ?? null ) !== $field['id'] || ! is_int( $attachment_id ) || $attachment_id < 1 ) {
				continue;
			}
			$attachment = get_post( $attachment_id );
			if ( ! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type || 0 !== (int) $attachment->post_parent || 'trash' === $attachment->post_status || (int) get_post_meta( $attachment_id, '_pcov_source_asset', true ) !== $ref['id'] || (int) get_post_meta( $attachment_id, '_pcov_target_user', true ) !== $target['id'] || (int) get_post_meta( $attachment_id, '_pcov_source_form', true ) !== $form['form_id'] || (int) get_post_meta( $attachment_id, '_pcov_source_form_revision', true ) !== $form['revision'] || get_post_meta( $attachment_id, '_pcov_source_field', true ) !== $field['id'] ) {
				continue;
			}
			$url = wp_get_attachment_url( $attachment_id );
			if ( ! is_string( $url ) || ! Pcov_Context::pcov_local_url( $url ) ) {
				continue;
			}
			$items[] = array(
				'id'   => $attachment_id,
				'url'  => $url,
				'mime' => $attachment->post_mime_type,
				'name' => sanitize_text_field( $attachment->post_title ),
				'alt'  => sanitize_text_field( is_array( $entry['metadata'] ?? null ) ? ( $entry['metadata']['alt'] ?? '' ) : '' ),
			);
		}
		return $items;
	}
	/**
	 * Lists only authored published native posts whose current visibility permits this viewer.
	 *
	 * @since 0.1.0
	 * @param array $actor Current viewer.
	 * @param array $config Current directory.
	 * @param int   $user_id Scoped member.
	 * @return array|\WP_Error Public native post rows.
	 */
	private function pcov_posts( array $actor, array $config, int $user_id ): array|\WP_Error {
		$rows = array();
		if ( array() === $config['post_types'] ) {
			return $rows;
		}
		$page = 1;
		do {
			$query = new \WP_Query(
				array(
					'post_type'           => $config['post_types'],
					'post_status'         => 'publish',
					'author'              => $user_id,
					'has_password'        => false,
					'posts_per_page'      => 100,
					'paged'               => $page,
					'orderby'             => array(
						'date' => 'DESC',
						'ID'   => 'DESC',
					),
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
				)
			);
			foreach ( $query->posts as $post ) {
				$visible = $this->pcov_post_visible( $actor, $config, $post );
				if ( is_wp_error( $visible ) ) {
					return $visible;
				}
				if ( $visible ) {
					$rows[] = array(
						'kind'  => 'post',
						'id'    => (int) $post->ID,
						'title' => get_the_title( $post ),
						'url'   => get_permalink( $post ),
						'time'  => $post->post_date_gmt,
					);
				}
			}
			$batch_count = count( $query->posts );
			++$page;
		} while ( 100 === $batch_count );
		return $rows;
	}
	/**
	 * Lists only approved member comments on currently permitted published native parents.
	 *
	 * @since 0.1.0
	 * @param array $actor Current viewer.
	 * @param array $config Current directory.
	 * @param int   $user_id Scoped member.
	 * @return array|\WP_Error Public native comment rows.
	 */
	private function pcov_comments( array $actor, array $config, int $user_id ): array|\WP_Error {
		$rows   = array();
		$offset = 0;
		do {
			$comments = get_comments(
				array(
					'user_id' => $user_id,
					'status'  => 'approve',
					'number'  => 100,
					'offset'  => $offset,
					'orderby' => array( 'comment_date_gmt', 'comment_ID' ),
					'order'   => 'DESC',
					'type'    => 'comment',
				)
			);
			foreach ( $comments as $comment ) {
				$post    = get_post( (int) $comment->comment_post_ID );
				$visible = $this->pcov_post_visible( $actor, $config, $post );
				if ( is_wp_error( $visible ) ) {
					return $visible;
				}
				if ( $visible ) {
					$rows[] = array(
						'kind'  => 'comment',
						'id'    => (int) $comment->comment_ID,
						'title' => get_the_title( $post ),
						'text'  => wp_trim_words( wp_strip_all_tags( $comment->comment_content ), 40, '…' ),
						'url'   => get_comment_link( $comment ),
						'time'  => $comment->comment_date_gmt,
					);
				}
			}
			$batch_count = count( $comments );
			$offset     += $batch_count;
		} while ( 100 === $batch_count );
		return $rows;
	}
	/**
	 * Reads actual native creation timestamps and persisted revision author events only.
	 *
	 * @since 0.1.0
	 * @param array $actor Current viewer.
	 * @param array $config Current directory.
	 * @param int   $user_id Scoped native event actor.
	 * @return array|\WP_Error Actual dated public record activity without inferred editing history.
	 */
	private function pcov_activity( array $actor, array $config, int $user_id ): array|\WP_Error {
		$posts = $this->pcov_posts( $actor, $config, $user_id );
		if ( is_wp_error( $posts ) ) {
			return $posts;
		}
		$rows = array_map(
			static fn( array $post ): array => array_merge(
				$post,
				array(
					'kind'   => 'activity',
					'action' => 'created',
				)
			),
			$posts
		);
		$page = 1;
		do {
			$query = new \WP_Query(
				array(
					'post_type'           => 'revision',
					'post_status'         => 'inherit',
					'author'              => $user_id,
					'posts_per_page'      => 100,
					'paged'               => $page,
					'orderby'             => array(
						'date' => 'DESC',
						'ID'   => 'DESC',
					),
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
				)
			);
			foreach ( $query->posts as $revision ) {
				if ( wp_is_post_autosave( $revision ) ) {
					continue;
				}
				$post    = get_post( (int) $revision->post_parent );
				$visible = $this->pcov_post_visible( $actor, $config, $post );
				if ( is_wp_error( $visible ) ) {
					return $visible;
				}
				if ( $visible ) {
					$rows[] = array(
						'kind'   => 'activity',
						'action' => 'edited',
						'id'     => (int) $revision->ID,
						'title'  => get_the_title( $post ),
						'url'    => get_permalink( $post ),
						'time'   => $revision->post_date_gmt,
					);
				}
			}
			$batch_count = count( $query->posts );
			++$page;
		} while ( 100 === $batch_count );
		usort(
			$rows,
			static function ( array $left, array $right ): int {
				$comparison = strcmp( $right['time'], $left['time'] );
				return 0 === $comparison ? $right['id'] <=> $left['id'] : $comparison;
			}
		);
		return $rows;
	}
	/**
	 * Checks publication, password, selected type and actual saved content audience.
	 *
	 * @since 0.1.0
	 * @param array         $actor Current viewer.
	 * @param array         $config Current directory.
	 * @param \WP_Post|null $post Actual parent content.
	 * @return bool|\WP_Error Current public post eligibility.
	 */
	private function pcov_post_visible( array $actor, array $config, ?\WP_Post $post ): bool|\WP_Error {
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password || ! in_array( $post->post_type, $config['post_types'], true ) || ! is_post_type_viewable( $post->post_type ) ) {
			return false;
		}
		return $this->pcov_visibility->pcov_can_view( $actor, 'post', (int) $post->ID );
	}
}
