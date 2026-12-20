<?php
/**
 * Validates inert private media markers and rewrites only actual authorized promotions.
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
 * Validates inert private media markers and rewrites only actual authorized promotions.
 *
 * @since 0.1.0
 */
final class Pcov_RichMedia {
	/**
	 * Current scoped asset resolver.
	 *
	 * @var Pcov_AssetService
	 */
	private Pcov_AssetService $pcov_assets;

	/**
	 * Trusted saved forms.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;

	/**
	 * Current actor and resource policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;


	/**
	 * Receives the current concrete authority and saved-form services.
	 *
	 * @since 0.1.0
	 * @param Pcov_AssetService $assets Actual scoped asset service.
	 * @param Pcov_FormService  $forms Current saved form loader.
	 * @param Pcov_Policy       $policy Current request authority.
	 */
	public function __construct( Pcov_AssetService $assets, Pcov_FormService $forms, Pcov_Policy $policy ) {
		$this->pcov_assets = $assets;
		$this->pcov_forms  = $forms;
		$this->pcov_policy = $policy;
	}

	/**
	 * Builds the exact inert private marker without a stream, object or public URL.
	 *
	 * @since 0.1.0
	 * @param array  $reference Authorized complete private AssetRef.
	 * @param string $kind Finite image or link presentation.
	 * @param string $alt Plain alternative or link text.
	 * @return string|\WP_Error Canonical escaped marker or malformed-reference failure.
	 */
	public function pcov_placeholder( array $reference, string $kind, string $alt = '' ): string|\WP_Error {
		if ( array_diff( array_keys( $reference ), array( 'kind', 'id', 'revision' ) ) || 'private_asset' !== ( $reference['kind'] ?? null ) || ! is_int( $reference['id'] ?? null ) || $reference['id'] < 1 || $reference['id'] > 9007199254740991 || ! is_int( $reference['revision'] ?? null ) || $reference['revision'] < 1 || $reference['revision'] > 9007199254740991 || ! in_array( $kind, array( 'image', 'link' ), true ) || ! mb_check_encoding( $alt, 'UTF-8' ) || mb_strlen( $alt ) > 2048 ) {
			return $this->pcov_error(); }
		return '<span class="pcov-private-media" data-pcov-asset-id="' . $reference['id'] . '" data-pcov-asset-revision="' . $reference['revision'] . '" data-pcov-media-alt="' . esc_attr( $alt ) . '" data-pcov-media-kind="' . $kind . '"></span>';
	}

	/**
	 * Parses only canonical empty markers and verifies actual HTML token context.
	 *
	 * @since 0.1.0
	 * @param string $html Bounded rich HTML preserved byte for byte outside valid markers.
	 * @return array|\WP_Error Ordered markers with exact byte offsets and normalized references.
	 */
	public function pcov_parse( string $html ): array|\WP_Error {
		if ( strlen( $html ) > 1048576 || ! mb_check_encoding( $html, 'UTF-8' ) ) {
			return $this->pcov_error(); }
		$attribute = '(?:class|data-pcov-asset-id|data-pcov-asset-revision|data-pcov-media-kind|data-pcov-media-alt)="[^"]{0,12288}"';
		$pattern   = '~<span (' . $attribute . '(?: ' . $attribute . '){4})></span>~u';
		$count     = preg_match_all( $pattern, $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		if ( false === $count || $count > 100 ) {
			return $this->pcov_error(); }
		$markers = array();
		$seen    = array();
		foreach ( $matches as $match ) {
			preg_match_all( '~([a-z-]+)="([^"]*)"~u', $match[1][0], $pairs, PREG_SET_ORDER );
			$values = array();
			foreach ( $pairs as $pair ) {
				if ( array_key_exists( $pair[1], $values ) ) {
					return $this->pcov_error(); }
				$values[ $pair[1] ] = $pair[2];
			}
			if ( 5 !== count( $values ) || 'pcov-private-media' !== ( $values['class'] ?? null ) || 1 !== preg_match( '/^[1-9][0-9]{0,15}$/D', $values['data-pcov-asset-id'] ?? '' ) || 1 !== preg_match( '/^[1-9][0-9]{0,15}$/D', $values['data-pcov-asset-revision'] ?? '' ) || ! in_array( $values['data-pcov-media-kind'] ?? null, array( 'image', 'link' ), true ) || ! isset( $values['data-pcov-media-alt'] ) ) {
				return $this->pcov_error(); }
			$id       = (int) $values['data-pcov-asset-id'];
			$revision = (int) $values['data-pcov-asset-revision'];
			$alt      = html_entity_decode( $values['data-pcov-media-alt'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $id > 9007199254740991 || $revision > 9007199254740991 || isset( $seen[ $id ] ) || mb_strlen( $alt ) > 2048 || esc_attr( $alt ) !== $values['data-pcov-media-alt'] ) {
				return $this->pcov_error();
			} $seen[ $id ] = true;
			$markers[]     = array(
				'asset_ref' => array(
					'kind'     => 'private_asset',
					'id'       => $id,
					'revision' => $revision,
				),
				'kind'      => $values['data-pcov-media-kind'],
				'alt'       => $alt,
				'offset'    => $match[0][1],
				'length'    => strlen( $match[0][0] ),
			); }
		$processor  = new \WP_HTML_Tag_Processor( $html );
		$active     = false;
		$index      = 0;
		$attributes = array( 'class', 'data-pcov-asset-id', 'data-pcov-asset-revision', 'data-pcov-media-kind', 'data-pcov-media-alt' );
		while ( $processor->next_token() ) {
			if ( $active ) {
				if ( '#tag' !== $processor->get_token_type() || 'SPAN' !== $processor->get_tag() || ! $processor->is_tag_closer() ) {
					return $this->pcov_error();
				} $active = false;
				continue; }
			if ( '#tag' !== $processor->get_token_type() || $processor->is_tag_closer() ) {
				continue; }
			$private_attributes = $processor->get_attribute_names_with_prefix( 'data-pcov-asset-' ) ?? array();
			$has_marker         = $processor->has_class( 'pcov-private-media' ) || $private_attributes || null !== $processor->get_attribute( 'data-pcov-media-kind' ) || null !== $processor->get_attribute( 'data-pcov-media-alt' );
			if ( ! $has_marker ) {
				continue; }
			$names = $processor->get_attribute_names_with_prefix( '' ) ?? array();
			if ( 'SPAN' !== $processor->get_tag() || 'pcov-private-media' !== $processor->get_attribute( 'class' ) || $processor->has_self_closing_flag() || array_diff( $names, $attributes ) || array_diff( $attributes, $names ) || ! isset( $markers[ $index ] ) ) {
				return $this->pcov_error(); }
			$marker = $markers[ $index ];
			if ( (string) $marker['asset_ref']['id'] !== $processor->get_attribute( 'data-pcov-asset-id' ) || (string) $marker['asset_ref']['revision'] !== $processor->get_attribute( 'data-pcov-asset-revision' ) || $marker['kind'] !== $processor->get_attribute( 'data-pcov-media-kind' ) || $marker['alt'] !== $processor->get_attribute( 'data-pcov-media-alt' ) ) {
				return $this->pcov_error(); }
			$active = true;
			++$index;
		}
		return $active || $processor->paused_at_incomplete_token() || count( $markers ) !== $index ? $this->pcov_error() : $markers;
	}

	/**
	 * Resolves every marker under the actual saved rich field and current resource authority.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $form Saved form identity.
	 * @param array  $target Actual form destination.
	 * @param string $field_id Saved rich_text or teeny field.
	 * @param string $html Rich HTML containing only inert private markers.
	 * @param array  $native_context Actual native nonce context, empty for frontend validation.
	 * @return array|\WP_Error Original HTML, validated markers and current private references.
	 */
	public function pcov_validate( array $actor, array $form, array $target, string $field_id, string $html, array $native_context = array() ): array|\WP_Error {
		$current = $this->pcov_forms->pcov_load( $form['form_id'] ?? 0, $form['revision'] ?? null );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$fields = $current['schema']['fields'] ?? array();
		$saved  = null;
		while ( $fields ) {
			$field = array_shift( $fields );
			if ( ( $field['id'] ?? null ) === $field_id ) {
				$saved = $field;
				break;
			} foreach ( $field['options']['repeat']['children'] ?? $field['options']['table']['columns'] ?? array() as $child ) {
				$fields[] = $child; }
		}
		if ( ! is_array( $saved ) || ! in_array( $saved['type'], array( 'rich_text', 'teeny' ), true ) || true !== ( $saved['options'][ $saved['type'] ]['media_controls'] ?? false ) || ( $current['target']['kind'] ?? null ) !== ( $target['kind'] ?? null ) ) {
			return $this->pcov_error(); }
		$operation = $current['workflow']['validation_operation'] ?? ( 'post' === $target['kind'] ? ( null === $target['id'] ? 'pcov_content_create' : 'pcov_content_edit' ) : ( ( $actor['user_id'] ?? null ) === $target['id'] ? 'pcov_profile_edit' : 'pcov_user_edit' ) );
		$decision  = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			$target,
			array_merge(
				$native_context,
				array(
					'form'      => $current,
					'field_ids' => array( $field_id ),
					'mode'      => 'draft',
				)
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		} if ( ! in_array( $field_id, $decision['allowed_fields'] ?? array(), true ) ) {
			return $this->pcov_error(); }
		$markers = $this->pcov_parse( $html );
		if ( is_wp_error( $markers ) ) {
			return $markers;
		} $assets = array();
		foreach ( $markers as $index => $marker ) {
			$descriptor = ( array() !== $native_context && $this->pcov_assets instanceof Pcov_WordPressAssetService ? $this->pcov_assets->pcov_resolve_backend( $actor, $current, $target, $marker['asset_ref'], $native_context ) : $this->pcov_assets->pcov_resolve( $actor, $current, $target, $marker['asset_ref'] ) );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor;
			} if ( ( $descriptor['field_id'] ?? null ) !== $field_id || 'upload' !== ( $descriptor['purpose'] ?? null ) || ( 'image' === $marker['kind'] && ! str_starts_with( $descriptor['mime'], 'image/' ) ) ) {
				return $this->pcov_error();
			} $markers[ $index ]['asset_ref'] = $descriptor['asset'];
			$assets[]                         = $descriptor['asset']; }
		return array(
			'html'    => $html,
			'markers' => $markers,
			'assets'  => $assets,
		);
	}

	/**
	 * Replaces only validated private markers after actual native promotion to the actual public post.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $form Saved form identity.
	 * @param array  $target Actual persisted public post.
	 * @param string $field_id Saved rich field.
	 * @param string $html Original validated rich HTML.
	 * @param array  $promoted Current actual descriptors returned by checked binding.
	 * @return string|\WP_Error HTML with only approved markers replaced by verified native image or link markup.
	 */
	public function pcov_rewrite( array $actor, array $form, array $target, string $field_id, string $html, array $promoted ): string|\WP_Error {
		$validated = $this->pcov_validate( $actor, $form, $target, $field_id, $html );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		} if ( ! $validated['markers'] ) {
			return $html; }
		$post   = 'post' === ( $target['kind'] ?? null ) && is_int( $target['id'] ?? null ) ? get_post( $target['id'] ) : null;
		$status = $post instanceof \WP_Post ? get_post_status_object( $post->post_status ) : null;
		if ( ! $post instanceof \WP_Post || ! is_object( $status ) || true !== $status->public ) {
			return $this->pcov_error(); }
		$by_id = array();
		foreach ( $promoted as $descriptor ) {
			if ( ! is_array( $descriptor ) || 'private_asset' !== ( $descriptor['asset']['kind'] ?? null ) || ! is_int( $descriptor['asset']['id'] ?? null ) || isset( $by_id[ $descriptor['asset']['id'] ] ) ) {
				return $this->pcov_error();
			} $by_id[ $descriptor['asset']['id'] ] = $descriptor; }
		$result = '';
		$cursor = 0;
		foreach ( $validated['markers'] as $marker ) {
			$id = $marker['asset_ref']['id'];
			if ( ! isset( $by_id[ $id ] ) ) {
				return $this->pcov_error();
			} $current = $this->pcov_assets->pcov_resolve( $actor, $form, $target, $marker['asset_ref'] );
			if ( is_wp_error( $current ) ) {
				return $current;
			} $attachment_id = $current['promoted_attachment_id'] ?? null;
			$attachment      = is_int( $attachment_id ) ? get_post( $attachment_id ) : null;
			if ( 'promoted' !== $current['state'] || ! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type || (int) $attachment->post_parent !== $target['id'] || (int) get_post_meta( $attachment_id, '_pcov_source_asset', true ) !== $id || ( $by_id[ $id ]['promoted_attachment_id'] ?? null ) !== $attachment_id ) {
				return $this->pcov_error(); }
			$url = wp_get_attachment_url( $attachment_id );
			if ( ! is_string( $url ) || '' === esc_url( $url, array( 'http', 'https' ) ) ) {
				return $this->pcov_error(); }
			if ( 'image' === $marker['kind'] ) {
				if ( ! wp_attachment_is_image( $attachment_id ) ) {
					return $this->pcov_error();
				} $replacement = wp_get_attachment_image( $attachment_id, 'full', false, array( 'alt' => $marker['alt'] ) );
				if ( ! is_string( $replacement ) || '' === $replacement ) {
					return $this->pcov_error();
				}
			} else {
				$replacement = '<a href="' . esc_url( $url, array( 'http', 'https' ) ) . '">' . esc_html( '' !== $marker['alt'] ? $marker['alt'] : $current['filename'] ) . '</a>'; }
			$result .= substr( $html, $cursor, $marker['offset'] - $cursor ) . wp_kses_post( $replacement );
			$cursor  = $marker['offset'] + $marker['length']; }
		return $result . substr( $html, $cursor );
	}

	/**
	 * Rebases private user rich-media markers or writes explicitly public user attachments.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current request-issued native actor.
	 * @param array  $form Current saved user form.
	 * @param array  $target Actual native user target.
	 * @param string $field_id Exact saved rich field.
	 * @param string $html Validated original rich value.
	 * @param array  $bound Exact asset binding results.
	 * @param array  $native_context Verified native profile context, or empty for frontend.
	 * @return string|\WP_Error Authorized persisted rich value.
	 */
	public function pcov_rewrite_user( array $actor, array $form, array $target, string $field_id, string $html, array $bound, array $native_context = array() ): string|\WP_Error {
		if ( 'user' !== ( $target['kind'] ?? null ) || 'user' !== ( $target['type'] ?? null ) || ! is_int( $target['id'] ?? null ) || ! get_userdata( $target['id'] ) ) {
			return $this->pcov_error();
		}
		$validated = $this->pcov_validate( $actor, $form, $target, $field_id, $html, $native_context );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		$current_form = $this->pcov_forms->pcov_load( $form['form_id'], $form['revision'] );
		if ( is_wp_error( $current_form ) ) {
			return $current_form;
		}
		$field = null;
		foreach ( $current_form['schema']['fields'] as $saved ) {
			if ( $saved['id'] === $field_id ) {
				$field = $saved;
				break; }
		}
		if ( ! is_array( $field ) || 'user_meta' !== $field['binding']['kind'] ) {
			return $this->pcov_error(); }
		$public = true === ( $field['output']['public'] ?? false );
		$by_id  = array();
		foreach ( $bound as $descriptor ) {
			if ( ! is_array( $descriptor ) || 'private_asset' !== ( $descriptor['asset']['kind'] ?? null ) || ! is_int( $descriptor['asset']['id'] ?? null ) || isset( $by_id[ $descriptor['asset']['id'] ] ) || ( $descriptor['field_id'] ?? null ) !== $field_id ) {
				return $this->pcov_error(); }
			$by_id[ $descriptor['asset']['id'] ] = $descriptor;
		}
		if ( count( $by_id ) !== count( $validated['markers'] ) ) {
			return $this->pcov_error(); }
		$result = '';
		$cursor = 0;
		foreach ( $validated['markers'] as $marker ) {
			$id = $marker['asset_ref']['id'];
			if ( ! isset( $by_id[ $id ] ) ) {
				return $this->pcov_error(); }
			$current = array() !== $native_context && $this->pcov_assets instanceof Pcov_WordPressAssetService ? $this->pcov_assets->pcov_resolve_backend( $actor, $current_form, $target, $by_id[ $id ]['asset'], $native_context ) : $this->pcov_assets->pcov_resolve( $actor, $current_form, $target, $by_id[ $id ]['asset'] );
			if ( is_wp_error( $current ) ) {
				return $current; }
			if ( ( $current['bound_target']['kind'] ?? null ) !== 'user' || ( $current['bound_target']['id'] ?? null ) !== $target['id'] || $current['asset'] !== $by_id[ $id ]['asset'] || $current['field_id'] !== $field_id ) {
				return $this->pcov_error(); }
			if ( ! $public ) {
				if ( 'bound' !== $current['state'] || null !== $current['promoted_attachment_id'] ) {
					return $this->pcov_error(); }
				$replacement = $this->pcov_placeholder( $current['asset'], $marker['kind'], $marker['alt'] );
				if ( is_wp_error( $replacement ) ) {
					return $replacement; }
			} else {
				$attachment_id = $current['promoted_attachment_id'];
				$attachment    = is_int( $attachment_id ) ? get_post( $attachment_id ) : null;
				if ( 'promoted' !== $current['state'] || ! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type || 0 !== (int) $attachment->post_parent || (int) get_post_meta( $attachment_id, '_pcov_source_asset', true ) !== $id || (int) get_post_meta( $attachment_id, '_pcov_target_user', true ) !== $target['id'] || (int) get_post_meta( $attachment_id, '_pcov_source_form', true ) !== $current_form['form_id'] || get_post_meta( $attachment_id, '_pcov_source_field', true ) !== $field_id || ( $by_id[ $id ]['promoted_attachment_id'] ?? null ) !== $attachment_id ) {
					return $this->pcov_error(); }
				$url = wp_get_attachment_url( $attachment_id );
				if ( ! is_string( $url ) || '' === esc_url( $url, array( 'http', 'https' ) ) ) {
					return $this->pcov_error(); }
				if ( 'image' === $marker['kind'] ) {
					if ( ! wp_attachment_is_image( $attachment_id ) ) {
						return $this->pcov_error(); }
					$replacement = wp_get_attachment_image( $attachment_id, 'full', false, array( 'alt' => $marker['alt'] ) );
					if ( ! is_string( $replacement ) || '' === $replacement ) {
						return $this->pcov_error(); }
				} else {
					$replacement = '<a href="' . esc_url( $url, array( 'http', 'https' ) ) . '">' . esc_html( '' !== $marker['alt'] ? $marker['alt'] : $current['filename'] ) . '</a>';
				}
			}
			$result .= substr( $html, $cursor, $marker['offset'] - $cursor ) . $replacement;
			$cursor  = $marker['offset'] + $marker['length'];
		}
		return $result . substr( $html, $cursor );
	}

	/**
	 * Rejects invalid or unavailable rich-media references without exposing private bytes.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Safe malformed/private-media failure.
	 */
	private function pcov_error(): \WP_Error {
		return new \WP_Error(
			'pcov_rich_media_invalid',
			__( 'An inserted file is invalid or unavailable. Remove it and choose an allowed file again.', 'portalcove' ),
			array(
				'status'       => 400,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
			)
		);
	}
	/**
	 * Builds a strict private placeholder or actual permitted native attachment markup.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param array  $form Saved form identity.
	 * @param array  $target Actual destination.
	 * @param string $field_id Saved rich field.
	 * @param array  $reference Actual selected AssetRef.
	 * @param string $kind Image, audio, video or link selection.
	 * @param string $alt Plain alternative or link text.
	 * @param array  $presentation Finite alignment, link and image-size choices.
	 * @param array  $native_context Actual native nonce context, empty for frontend insertion.
	 * @return string|\WP_Error Actual insertion markup without a private stream URL.
	 */
	public function pcov_insert( array $actor, array $form, array $target, string $field_id, array $reference, string $kind, string $alt = '', array $presentation = array(), array $native_context = array() ): string|\WP_Error {
		$permitted = $this->pcov_validate( $actor, $form, $target, $field_id, '', $native_context );
		if ( is_wp_error( $permitted ) ) {
			return $permitted; }
		if ( ! in_array( $kind, array( 'image', 'audio', 'video', 'link' ), true ) || ! mb_check_encoding( $alt, 'UTF-8' ) || mb_strlen( $alt ) > 2048 || array_diff( array_keys( $presentation ), array( 'alignment', 'link', 'size', 'custom_url' ) ) || ! in_array( $presentation['alignment'] ?? 'none', array( 'none', 'left', 'center', 'right' ), true ) || ! in_array( $presentation['link'] ?? 'none', array( 'none', 'media', 'attachment', 'custom_url' ), true ) || ! in_array( $presentation['size'] ?? 'full', array( 'full', 'large', 'medium', 'thumbnail' ), true ) ) {
			return $this->pcov_error(); }
		$descriptor = ( array() !== $native_context && $this->pcov_assets instanceof Pcov_WordPressAssetService ? $this->pcov_assets->pcov_resolve_backend( $actor, $form, $target, $reference, $native_context ) : $this->pcov_assets->pcov_resolve( $actor, $form, $target, $reference ) );
		if ( is_wp_error( $descriptor ) ) {
			return $descriptor; }
		if ( 'private_asset' === ( $reference['kind'] ?? null ) ) {
			if ( ( $descriptor['field_id'] ?? null ) !== $field_id || ! in_array( $kind, array( 'image', 'link' ), true ) || ( 'image' === $kind && ! str_starts_with( $descriptor['mime'], 'image/' ) ) ) {
				return $this->pcov_error();
			} return $this->pcov_placeholder( $descriptor['asset'], $kind, $alt ); }
		if ( 'attachment' !== ( $reference['kind'] ?? null ) || ! is_int( $actor['user_id'] ?? null ) || ( $descriptor['owner_user_id'] ?? null ) !== $actor['user_id'] ) {
			return $this->pcov_error(); }
		$id  = $reference['id'];
		$url = wp_get_attachment_url( $id );
		if ( ! is_string( $url ) || '' === esc_url( $url, array( 'http', 'https' ) ) ) {
			return $this->pcov_error(); }
		if ( 'image' === $kind ) {
			if ( ! wp_attachment_is_image( $id ) ) {
				return $this->pcov_error();
			} $alignment = $presentation['alignment'] ?? 'none';
			$markup      = wp_get_attachment_image(
				$id,
				$presentation['size'] ?? 'full',
				false,
				array(
					'alt'   => $alt,
					'class' => 'align' . $alignment,
				)
			);
			$link        = $presentation['link'] ?? 'none';
			if ( 'none' !== $link ) {
				$destination = 'media' === $link ? $url : ( 'attachment' === $link ? get_attachment_link( $id ) : ( $presentation['custom_url'] ?? '' ) );
				if ( ! is_string( $destination ) || strlen( $destination ) > 2048 || '' === esc_url( $destination, array( 'http', 'https' ) ) ) {
					return $this->pcov_error();
				} $markup = '<a href="' . esc_url( $destination, array( 'http', 'https' ) ) . '">' . $markup . '</a>'; }
		} elseif ( 'audio' === $kind || 'video' === $kind ) {
			if ( ! str_starts_with( $descriptor['mime'], $kind . '/' ) ) {
				return $this->pcov_error();
			} $markup = 'audio' === $kind ? wp_audio_shortcode( array( 'src' => $url ) ) : wp_video_shortcode( array( 'src' => $url ) ); } else {
			$markup = '<a href="' . esc_url( $url, array( 'http', 'https' ) ) . '">' . esc_html( '' !== $alt ? $alt : $descriptor['filename'] ) . '</a>'; }
			return is_string( $markup ) && '' !== $markup ? wp_kses_post( $markup ) : $this->pcov_error();
	}
}
