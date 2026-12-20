<?php
/**
 * Renders configured media from actual scoped references without fetching remote bytes.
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
 * Renders configured media from actual scoped references without fetching remote bytes.
 *
 * @since 0.1.0
 */
final class Pcov_Media_Output {
	/**
	 * Actual scoped resolver.
	 *
	 * @var Pcov_AssetService
	 */
	private Pcov_AssetService $pcov_assets;
	/**
	 * Finite current private-stream link issuer.
	 *
	 * @var callable|null
	 */
	private $pcov_private_link;
	/**
	 * Existing strict private-marker parser, without edit-policy reuse.
	 *
	 * @var Pcov_RichMedia|null
	 */
	private ?Pcov_RichMedia $pcov_rich_media;

	/**
	 * Receives actual asset authority and an optional current private-stream link issuer.
	 *
	 * @since 0.1.0
	 * @param Pcov_AssetService   $assets Current actual asset service.
	 * @param callable|null       $private_link Current authorized link issuer, never a posted URL.
	 * @param Pcov_RichMedia|null $rich_media Existing strict marker parser for authorized read output.
	 */
	public function __construct( Pcov_AssetService $assets, ?callable $private_link = null, ?Pcov_RichMedia $rich_media = null ) {
		$this->pcov_assets       = $assets;
		$this->pcov_private_link = $private_link;
		$this->pcov_rich_media   = $rich_media;
	}

	/**
	 * Renders only actual authorized assets and returns exact emitted deduplication keys.
	 *
	 * @since 0.1.0
	 * @param array $actor Current actor.
	 * @param array $form Current saved form.
	 * @param array $target Actual bound target.
	 * @param array $field Saved media field.
	 * @param mixed $value Persisted typed media value.
	 * @param array $config Validated output choices.
	 * @param array $context Already emitted and actual content/featured exclusions.
	 * @return array|\WP_Error Safe HTML and emitted keys or an actual media refusal.
	 */
	public function pcov_render( array $actor, array $form, array $target, array $field, mixed $value, array $config, array $context = array() ): array|\WP_Error {

		if ( ( null === $value || array() === $value ) && in_array( $field['type'], array( 'media', 'image', 'avatar', 'profile_photo', 'cover_photo' ), true ) && is_int( $field['options'][ $field['type'] ]['fallback_attachment_id'] ?? null ) && $field['options'][ $field['type'] ]['fallback_attachment_id'] > 0 ) {
			$value = array(
				array(
					'asset_ref' => array(
						'kind'     => 'attachment',
						'id'       => $field['options'][ $field['type'] ]['fallback_attachment_id'],
						'revision' => null,
					),
				),
			); }
		if ( null === $value || array() === $value ) {
			return array(
				'html' => '',
				'keys' => array(),
			); }
		$items = 'signature' === $field['type'] ? array( $value ) : $value;
		if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) > 100 ) {
			return $this->pcov_error(); }
		$html = '';
		$keys = array();
		$seen = $context['seen'] ?? array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! is_array( $item['asset_ref'] ?? null ) ) {
				return $this->pcov_error(); }
			$reference  = $item['asset_ref'];
			$descriptor = $this->pcov_assets->pcov_resolve( $actor, $form, $target, $reference );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor; }
			$key           = $descriptor['asset']['kind'] . ':' . $descriptor['asset']['id'];
			$attachment_id = 'attachment' === $descriptor['asset']['kind'] ? $descriptor['asset']['id'] : ( $descriptor['promoted_attachment_id'] ?? null );
			if ( in_array( $key, $seen, true ) || in_array( $key, $keys, true ) || ( is_int( $attachment_id ) && ( in_array( 'attachment:' . $attachment_id, $seen, true ) || in_array( 'attachment:' . $attachment_id, $keys, true ) ) ) || ( is_int( $attachment_id ) && in_array( $attachment_id, $context['exclude_attachment_ids'] ?? array(), true ) ) || ( 'private_asset' === $reference['kind'] && in_array( $reference['id'], $context['exclude_private_ids'] ?? array(), true ) ) ) {
				continue; }
			if ( 'private_asset' === $reference['kind'] && ( ( $descriptor['field_id'] ?? null ) !== $field['id'] || ( 'signature' === $field['type'] ? 'signature' : 'upload' ) !== ( $descriptor['purpose'] ?? null ) ) ) {
				return $this->pcov_error(); }
			$mime     = $descriptor['mime'] ?? '';
			$metadata = $item['metadata'] ?? array();
			if ( ! is_string( $mime ) || ! is_array( $metadata ) ) {
				return $this->pcov_error(); }
			$url = null;
			if ( is_int( $attachment_id ) && $attachment_id > 0 ) {
				$attachment = get_post( $attachment_id );
				if ( ! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type || $attachment->post_mime_type !== $mime ) {
					return $this->pcov_error(); }
				if ( 'private_asset' === $reference['kind'] && ( 'promoted' !== $descriptor['state'] || (int) $attachment->post_parent !== $target['id'] || (int) get_post_meta( $attachment_id, '_pcov_source_asset', true ) !== $reference['id'] ) ) {
					return $this->pcov_error(); }
				$url = wp_get_attachment_url( $attachment_id );
			} elseif ( $context['stored'] ?? false ) {
				return $this->pcov_error();
			} elseif ( null !== $this->pcov_private_link ) {
				$url = call_user_func( $this->pcov_private_link, $actor, $form, $target, $field, $descriptor['asset'] );
				if ( is_wp_error( $url ) ) {
					return $url; }
				$origin = wp_parse_url( home_url() );
				$parts  = is_string( $url ) ? wp_parse_url( $url ) : false;
				if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || strtolower( $parts['scheme'] ?? '' ) !== strtolower( $origin['scheme'] ?? '' ) || strtolower( $parts['host'] ?? '' ) !== strtolower( $origin['host'] ?? '' ) || ( $parts['port'] ?? null ) !== ( $origin['port'] ?? null ) ) {
					return $this->pcov_error(); }
			} else {
				return new \WP_Error(
					'pcov_private_output_unavailable',
					__( 'The authorized file link is not ready. Please try again later.', 'portalcove' ),
					array(
						'status'    => 503,
						'retryable' => true,
					)
				); }
			if ( ! is_string( $url ) || '' === esc_url( $url, array( 'http', 'https' ) ) ) {
				return $this->pcov_error(); }
			if ( in_array( $url, $context['content_urls'] ?? array(), true ) ) {
				continue; }
			$alt     = $metadata['alt'] ?? '';
			$caption = $metadata['caption'] ?? '';
			$title   = $metadata['title'] ?? $descriptor['filename'];
			foreach ( array( $alt, $caption, $title ) as $text ) {
				if ( ! is_string( $text ) || strlen( $text ) > 65536 ) {
					return $this->pcov_error(); }
			}
			$target_attribute = '_blank' === $config['link_target'] ? ' target="_blank" rel="noopener noreferrer"' : '';
			if ( ! ( $context['force_link'] ?? false ) && str_starts_with( $mime, 'image/' ) ) {
				if ( is_int( $attachment_id ) ) {
					$image = wp_get_attachment_image(
						$attachment_id,
						$config['image_size'],
						false,
						array(
							'alt'   => $alt,
							'class' => 'pcov-field-output__image',
						)
					);
					if ( ! is_string( $image ) || '' === $image ) {
									return $this->pcov_error(); }
				} else {
					$image = '<img class="pcov-field-output__image" src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy">'; }
				$alignment = $item['presentation']['alignment'] ?? 'none';
				if ( ! in_array( $alignment, array( 'none', 'left', 'center', 'right' ), true ) ) {
					return $this->pcov_error(); }
				$link = $item['presentation']['link'] ?? 'none';
				if ( ! in_array( $link, array( 'none', 'media', 'attachment', 'custom_url' ), true ) ) {
					return $this->pcov_error(); }
				if ( 'none' !== $link ) {
					$destination = 'attachment' === $link && is_int( $attachment_id ) ? get_attachment_link( $attachment_id ) : ( 'custom_url' === $link ? ( $item['presentation']['custom_url'] ?? '' ) : $url );
					if ( ! is_string( $destination ) || '' === esc_url( $destination, array( 'http', 'https' ) ) ) {
								return $this->pcov_error();
					} $image = '<a href="' . esc_url( $destination ) . '"' . $target_attribute . '>' . $image . '</a>'; }
				$html .= ( $context['rich_inline'] ?? false ) ? wp_kses_post( $image ) : '<figure class="pcov-field-output__media pcov-field-output__media--' . esc_attr( $alignment ) . '">' . wp_kses_post( $image ) . ( '' !== $caption ? '<figcaption>' . esc_html( $caption ) . '</figcaption>' : '' ) . '</figure>';
			} elseif ( ! ( $context['force_link'] ?? false ) && ( str_starts_with( $mime, 'audio/' ) || str_starts_with( $mime, 'video/' ) ) ) {
				$tag   = str_starts_with( $mime, 'audio/' ) ? 'audio' : 'video';
				$html .= '<figure class="pcov-field-output__media"><' . $tag . ' controls preload="metadata"><source src="' . esc_url( $url ) . '" type="' . esc_attr( $mime ) . '"><a href="' . esc_url( $url ) . '"' . $target_attribute . '>' . esc_html( $title ) . '</a></' . $tag . '>' . ( '' !== $caption ? '<figcaption>' . esc_html( $caption ) . '</figcaption>' : '' ) . '</figure>';
			} else {
				$html .= '<a class="pcov-field-output__file" href="' . esc_url( $url ) . '"' . $target_attribute . '>' . esc_html( $title ) . '</a>'; }
			$keys[] = $key;
			if ( is_int( $attachment_id ) ) {
				$keys[] = 'attachment:' . $attachment_id; }
		}
		return array(
			'html' => $html,
			'keys' => array_values( array_unique( $keys ) ),
		);
	}

	/**
	 * Renders strict inert markers under current read authority without requiring edit permission.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current authorized actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Actual bound post.
	 * @param array  $field Current allowed rich field.
	 * @param string $html Persisted bounded rich HTML.
	 * @param array  $config Validated output choices.
	 * @param array  $context Current deduplication and content exclusions.
	 * @return array|\WP_Error Sanitized actual HTML and emitted keys or a concrete refusal.
	 */
	public function pcov_render_rich( array $actor, array $form, array $target, array $field, string $html, array $config, array $context = array() ): array|\WP_Error {
		if ( strlen( $html ) > 1048576 || ! mb_check_encoding( $html, 'UTF-8' ) ) {
			return $this->pcov_error(); }
		if ( ! str_contains( $html, 'pcov-private-media' ) && ! str_contains( $html, 'data-pcov-asset-' ) ) {
			return array(
				'html' => wp_kses_post( $html ),
				'keys' => array(),
			); }
		if ( null === $this->pcov_rich_media || ! in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) || true !== ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) ) {
			return $this->pcov_error(); }
		$markers = $this->pcov_rich_media->pcov_parse( $html );
		if ( is_wp_error( $markers ) ) {
			return $markers; }
		$result = '';
		$cursor = 0;
		$keys   = array();
		foreach ( $markers as $marker ) {
			$descriptor = $this->pcov_assets->pcov_resolve( $actor, $form, $target, $marker['asset_ref'] );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor; }
			if ( ( $descriptor['field_id'] ?? null ) !== $field['id'] || 'upload' !== ( $descriptor['purpose'] ?? null ) || ( 'image' === $marker['kind'] && ! str_starts_with( $descriptor['mime'] ?? '', 'image/' ) ) ) {
				return $this->pcov_error(); }
			$item                   = array(
				'asset_ref' => $descriptor['asset'],
				'metadata'  => array(
					'alt'   => $marker['alt'],
					'title' => '' !== $marker['alt'] ? $marker['alt'] : $descriptor['filename'],
				),
			);
			$current                = $context;
			$current['seen']        = array_merge( $context['seen'] ?? array(), $keys );
			$current['force_link']  = 'link' === $marker['kind'];
			$current['rich_inline'] = true;
			$rendered               = $this->pcov_render( $actor, $form, $target, $field, array( $item ), $config, $current );
			if ( is_wp_error( $rendered ) ) {
				return $rendered; }
			$result .= substr( $html, $cursor, $marker['offset'] - $cursor ) . $rendered['html'];
			$cursor  = $marker['offset'] + $marker['length'];
			$keys    = array_merge( $keys, $rendered['keys'] );
		}
		return array(
			'html' => wp_kses( $result . substr( $html, $cursor ), Pcov_Collected_Fields::pcov_allowed_html() ),
			'keys' => array_values( array_unique( $keys ) ),
		);
	}

	/**
	 * Refuses invalid or unavailable asset output without exposing internal paths.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Safe media output failure.
	 */
	private function pcov_error(): \WP_Error {
		return new \WP_Error(
			'pcov_media_output_invalid',
			__( 'A selected file is unavailable for this view.', 'portalcove' ),
			array(
				'status'    => 403,
				'retryable' => false,
			)
		);
	}
}
