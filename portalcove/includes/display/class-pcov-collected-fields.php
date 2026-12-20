<?php
/**
 * Displays configured collected fields from current authorized persisted values.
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
 * Displays configured collected fields from current authorized persisted values.
 *
 * @since 0.1.0
 */
final class Pcov_Collected_Fields {
	/**
	 * Current authority.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current saved forms.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Current content reader.
	 *
	 * @var Pcov_ContentService
	 */
	private Pcov_ContentService $pcov_content;
	/**
	 * Actual media renderer.
	 *
	 * @var Pcov_Media_Output
	 */
	private Pcov_Media_Output $pcov_media;
	/**
	 * Actual selected local QR renderer.
	 *
	 * @var callable|null
	 */
	private $pcov_qr = null;
	/**
	 * Actual selected map renderer.
	 *
	 * @var callable|null
	 */
	private $pcov_map = null;
	/**
	 * Actual registered embed renderer.
	 *
	 * @var callable|null
	 */
	private $pcov_embed = null;

	/**
	 * Receives exact current policy, saved forms, content reads and media output.
	 *
	 * @since 0.1.0
	 * @param Pcov_Policy         $policy Current request authority.
	 * @param Pcov_FormService    $forms Current saved form service.
	 * @param Pcov_ContentService $content Current authorized content reader.
	 * @param Pcov_Media_Output   $media Actual checked media renderer.
	 */
	public function __construct( Pcov_Policy $policy, Pcov_FormService $forms, Pcov_ContentService $content, Pcov_Media_Output $media ) {
		$this->pcov_policy  = $policy;
		$this->pcov_forms   = $forms;
		$this->pcov_content = $content;
		$this->pcov_media   = $media;
	}

	/**
	 * Wires the selected actual qr output adapter without a generic dispatcher.
	 *
	 * @since 0.1.0
	 * @param callable $renderer Actual renderer receiving field, typed value and authorized context.
	 * @return void
	 */
	public function pcov_set_qr_renderer( callable $renderer ): void {
		$this->pcov_qr = $renderer;
	}

	/**
	 * Wires the selected actual map output adapter without a generic dispatcher.
	 *
	 * @since 0.1.0
	 * @param callable $renderer Actual renderer receiving field, typed value and authorized context.
	 * @return void
	 */
	public function pcov_set_map_renderer( callable $renderer ): void {
		$this->pcov_map = $renderer;
	}

	/**
	 * Wires the selected actual embed output adapter without a generic dispatcher.
	 *
	 * @since 0.1.0
	 * @param callable $renderer Actual renderer receiving field, typed value and authorized context.
	 * @return void
	 */
	public function pcov_set_embed_renderer( callable $renderer ): void {
		$this->pcov_embed = $renderer;
	}

	/**
	 * Validates the finite rendering choices while retaining existing saved field output settings.
	 *
	 * @since 0.1.0
	 * @param array $form Current trusted form.
	 * @param array $config Proposed output choices, never a permission grant.
	 * @return array|\WP_Error Normalized finite configuration or useful refusal.
	 */
	public function pcov_validate_configuration( array $form, array $config ): array|\WP_Error {

		if ( array_diff( array_keys( $config ), array( 'enabled', 'mode', 'views', 'link_target', 'image_size' ) ) ) {
			return $this->pcov_error(); }
		$config += array(
			'enabled'     => true,
			'mode'        => 'live',
			'views'       => array( 'singular' ),
			'link_target' => '_self',
			'image_size'  => 'full',
		);
		if ( ! is_bool( $config['enabled'] ) || ! in_array( $config['mode'], array( 'live', 'stored' ), true ) || ! in_array( $config['link_target'], array( '_self', '_blank' ), true ) || ! in_array( $config['image_size'], array( 'thumbnail', 'medium', 'large', 'full' ), true ) || ! is_array( $config['views'] ) || ! array_is_list( $config['views'] ) || count( $config['views'] ) > 6 || count( $config['views'] ) !== count( array_filter( $config['views'], 'is_string' ) ) || array_diff( $config['views'], array( 'singular', 'archive', 'dashboard', 'profile', 'directory', 'receipt' ) ) || count( $config['views'] ) !== count( array_unique( $config['views'] ) ) || 'post' !== ( $form['target']['kind'] ?? null ) ) {
			return $this->pcov_error(); }
		return $config;
	}

	/**
	 * Renders configured live output after current object and field authorization.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param int    $form_id Actual saved form ID.
	 * @param array  $target Actual persisted post.
	 * @param string $view Actual finite view.
	 * @param string $location Existing saved output location.
	 * @return string|\WP_Error Escaped live output or actual refusal.
	 */
	public function pcov_render( array $actor, int $form_id, array $target, string $view = 'singular', string $location = 'content_after' ): string|\WP_Error {

		$model = $this->pcov_model( $actor, $form_id, $target, $view, false );
		if ( is_wp_error( $model ) ) {
			return $model; }
		if ( 'live' !== $model['config']['mode'] ) {
			return ''; }
		return $this->pcov_location( $model, $location );
	}

	/**
	 * Composes live output once without performing any content write.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actual actor.
	 * @param int    $form_id Actual saved form ID.
	 * @param array  $target Actual persisted post.
	 * @param string $content Authorized current content bytes.
	 * @param string $view Actual finite view.
	 * @return string|\WP_Error Composed content for the root-owned filter or journaled writer.
	 */
	public function pcov_apply( array $actor, int $form_id, array $target, string $content, string $view = 'singular' ): string|\WP_Error {

		return $this->pcov_compose( $actor, $form_id, $target, $content, $view, 'live' );
	}

	/**
	 * Composes stored output once without performing any content write.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actual actor.
	 * @param int    $form_id Actual saved form ID.
	 * @param array  $target Actual persisted post.
	 * @param string $content Authorized current content bytes.
	 * @param string $view Actual finite view.
	 * @return string|\WP_Error Composed content for the root-owned filter or journaled writer.
	 */
	public function pcov_insert_stored( array $actor, int $form_id, array $target, string $content, string $view = 'singular' ): string|\WP_Error {

		return $this->pcov_compose( $actor, $form_id, $target, $content, $view, 'stored' );
	}

	/**
	 * Keeps stored insertion and live rendering mutually exclusive and marker-idempotent.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current actor.
	 * @param int    $form_id Actual form.
	 * @param array  $target Current post.
	 * @param string $content Current authorized HTML.
	 * @param string $view Finite view.
	 * @param string $mode Fixed internal live or stored path.
	 * @return string|\WP_Error Original/composed bytes or actual refusal.
	 */
	private function pcov_compose( array $actor, int $form_id, array $target, string $content, string $view, string $mode ): string|\WP_Error {

		if ( strlen( $content ) > 1048576 ) {
			return $this->pcov_error(); }
		$model = $this->pcov_model( $actor, $form_id, $target, $view, 'stored' === $mode, $content );
		if ( is_wp_error( $model ) ) {
			return $model; }
		if ( $mode !== $model['config']['mode'] || ! $model['config']['enabled'] ) {
			return $content; }
		$clean = preg_replace( '~<!-- pcov-fields:' . $form_id . ':(?:content_before|content_after) -->.*?<!-- /pcov-fields:' . $form_id . ' -->~s', '', $content );
		if ( ! is_string( $clean ) ) {
			return $this->pcov_error(); }
		$before = $this->pcov_location( $model, 'content_before' );
		if ( is_wp_error( $before ) ) {
			return $before; }
		$after = $this->pcov_location( $model, 'content_after' );
		if ( is_wp_error( $after ) ) {
			return $after; }
		return $before . $clean . $after;
	}

	/**
	 * Reloads only actual associated form values and intersects current display authority.
	 *
	 * @since 0.1.0
	 * @param array       $actor Current actor.
	 * @param int         $form_id Actual form ID.
	 * @param array       $target Actual post.
	 * @param string      $view Finite view.
	 * @param bool        $stored Whether values are being inserted into durable public content.
	 * @param string|null $content Actual authorized composition body, otherwise persisted content.
	 * @return array|\WP_Error Authorized view model, never arbitrary metadata.
	 */
	private function pcov_model( array $actor, int $form_id, array $target, string $view, bool $stored, ?string $content = null ): array|\WP_Error {

		$form = $this->pcov_forms->pcov_load( $form_id );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$config = $this->pcov_validate_configuration( $form, $form['workflow']['output'] ?? array() );
		if ( is_wp_error( $config ) ) {
			return $config; }
		if ( ! in_array( $view, array( 'singular', 'archive', 'dashboard', 'profile', 'directory', 'receipt' ), true ) || 'post' !== ( $target['kind'] ?? null ) || ! is_int( $target['id'] ?? null ) || $target['id'] < 1 ) {
			return $this->pcov_error(); }
		$public = $stored || in_array( $view, array( 'singular', 'archive', 'profile', 'directory' ), true ) || null === ( $actor['user_id'] ?? null );
		$ids    = array();
		$fields = array();
		$queue  = $form['schema']['fields'];
		while ( $queue ) {
			$field                  = array_shift( $queue );
			$fields[ $field['id'] ] = $field;
			if ( Pcov_Applicability::pcov_visible( $field, $actor, 'content_display' ) && ! Pcov_FieldTypes::pcov_secret( $field ) && 'post_password' !== ( $field['binding']['key'] ?? null ) && ( ! $public || ( true === $field['output']['public'] && ( ! in_array( $field['type'], array( 'email', 'secondary_email' ), true ) || true === $field['output']['email_link'] ) ) ) && ( ! $stored || ( 'any' === $field['visibility']['authentication'] && ! $field['visibility']['roles'] && ! $field['visibility']['plan_ids'] && ! $field['visibility']['user_ids'] ) ) ) {
				$ids[] = $field['id'];
			} foreach ( $field['options']['repeat']['children'] ?? $field['options']['table']['columns'] ?? array() as $child ) {
				$queue[] = $child; }
		}
		$context  = array(
			'form'          => $form,
			'field_ids'     => $ids,
			'field_context' => 'content_display',
			'public_output' => $public,
			'display_view'  => $view,
		);
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_content_read', $target, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$post = get_post( $target['id'] );
		if ( ! $post instanceof \WP_Post || $post->post_type !== $form['target']['type'] || (int) get_post_meta( $post->ID, '_pcov_form_id', true ) !== $form_id ) {
			return $this->pcov_error(); }
		$allowed              = array_values( array_intersect( $ids, $decision['allowed_fields'] ?? array() ) );
		$context['field_ids'] = $allowed;
		$dto                  = $this->pcov_content->pcov_read( $actor, $target, $context );
		if ( is_wp_error( $dto ) ) {
			return $dto; }
		if ( ( $dto['resource']['id'] ?? null ) !== $target['id'] || ( $dto['form_id'] ?? null ) !== $form_id || ( $dto['form_revision'] ?? null ) !== $form['revision'] || ! is_array( $dto['values'] ?? null ) ) {
			return $this->pcov_error(); }
		$values     = array_intersect_key( $dto['values'], array_fill_keys( $allowed, true ) );
		$available  = array_fill_keys( array_keys( $values ), true );
		$pass_limit = count( $values );
		for ( $pass = 0; $pass < $pass_limit; ++$pass ) {
			$previous = $available;
			foreach ( array_keys( $available ) as $id ) {
				if ( ! Pcov_Applicability::pcov_evaluate( $fields[ $id ]['condition'], $values, $available, $fields ) ) {
					unset( $available[ $id ] );
				}
			} if ( $previous === $available ) {
				break; }
		}
		$exclude   = array();
		$thumbnail = get_post_thumbnail_id( $post->ID );
		if ( $thumbnail > 0 ) {
			$exclude[] = $thumbnail; }
		$private = array();
		$body    = preg_replace( '~<!-- pcov-fields:' . $form_id . ':(?:content_before|content_after) -->.*?<!-- /pcov-fields:' . $form_id . ' -->~s', '', $content ?? $post->post_content );
		if ( ! is_string( $body ) ) {
			return $this->pcov_error(); }
		$processor    = new \WP_HTML_Tag_Processor( $body );
		$content_urls = array();
		while ( $processor->next_tag() ) {
			if ( 'IMG' === $processor->get_tag() && is_string( $processor->get_attribute( 'src' ) ) ) {
				$content_urls[] = html_entity_decode( $processor->get_attribute( 'src' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			} if ( 'IMG' === $processor->get_tag() && 1 === preg_match( '/(?:^|\s)wp-image-([1-9][0-9]*)(?:\s|$)/', (string) $processor->get_attribute( 'class' ), $match ) ) {
				$exclude[] = (int) $match[1];
			} if ( $processor->has_class( 'pcov-private-media' ) && is_string( $processor->get_attribute( 'data-pcov-asset-id' ) ) && ctype_digit( $processor->get_attribute( 'data-pcov-asset-id' ) ) ) {
				$private[] = (int) $processor->get_attribute( 'data-pcov-asset-id' ); }
		}
		if ( ! $config['enabled'] || ! in_array( $view, $config['views'], true ) ) {
			$allowed = array(); }
		return array(
			'actor'                  => $actor,
			'form'                   => $form,
			'target'                 => $target,
			'post'                   => $post,
			'config'                 => $config,
			'allowed'                => $allowed,
			'values'                 => $values,
			'available'              => $available,
			'fields'                 => $fields,
			'public'                 => $public,
			'stored'                 => $stored,
			'exclude_attachment_ids' => array_values( array_unique( $exclude ) ),
			'exclude_private_ids'    => array_values( array_unique( $private ) ),
			'seen'                   => array(),
			'content_urls'           => $content_urls,
		);
	}

	/**
	 * Renders current configured fields once in saved schema order at a supported location.
	 *
	 * @since 0.1.0
	 * @param array  $model Authorized current view model.
	 * @param string $location Existing finite location.
	 * @return string|\WP_Error Escaped field block or actual typed-output failure.
	 */
	private function pcov_location( array &$model, string $location ): string|\WP_Error {

		if ( ! in_array( $location, array( 'content_before', 'content_after', 'profile', 'directory', 'receipt' ), true ) ) {
			return $this->pcov_error(); }
		$rows = array();
		foreach ( $model['form']['schema']['fields'] as $field ) {
			$locations = $field['output']['locations'];
			if ( 'content_after' === $location && in_array( 'content_before', $locations, true ) ) {
				continue; }
			if ( ! in_array( $location, $locations, true ) || ! $this->pcov_eligible( $field, $model ) || ! isset( $model['available'][ $field['id'] ] ) || 'post_content' === ( $field['binding']['key'] ?? null ) ) {
				continue; }
			if ( ! Pcov_Applicability::pcov_evaluate( $field['condition'], $model['values'], $model['available'], $model['fields'] ) ) {
				continue; }
			$value = $this->pcov_value( $field, $model['values'][ $field['id'] ], $model );
			if ( is_wp_error( $value ) ) {
				return $value;
			} if ( '' === $value ) {
				continue; }
			$rows[] = array(
				'id'         => $field['id'],
				'label'      => $field['label'],
				'show_label' => $field['output']['show_label'],
				'before'     => wp_kses_post( $field['output']['before_html'] ?? '' ),
				'after'      => wp_kses_post( $field['output']['after_html'] ?? '' ),
				'html'       => $value,
			);
		}
		if ( ! $rows ) {
			return ''; }
		$form_id = $model['form']['form_id'];
		ob_start();
		require dirname( __DIR__, 2 ) . '/public/fields/output.php';
		$html = ob_get_clean();
		return '<!-- pcov-fields:' . $form_id . ':' . $location . ' -->' . $html . '<!-- /pcov-fields:' . $form_id . ' -->';
	}

	/**
	 * Keeps disclosure, current identity and durable-content restrictions separate from input visibility.
	 *
	 * @since 0.1.0
	 * @param array $field Current saved field.
	 * @param array $model Current authorized model.
	 * @return bool Whether the actual field may be displayed.
	 */
	private function pcov_eligible( array $field, array $model ): bool {

		if ( ! in_array( $field['id'], $model['allowed'], true ) || Pcov_FieldTypes::pcov_secret( $field ) || 'post_password' === ( $field['binding']['key'] ?? null ) || ( $model['public'] && true !== $field['output']['public'] ) || ( $model['public'] && in_array( $field['type'], array( 'email', 'secondary_email' ), true ) && true !== $field['output']['email_link'] ) || ! Pcov_Applicability::pcov_visible( $field, $model['actor'], 'content_display' ) ) {
			return false; }
		$visibility = $field['visibility'];
		return ! $model['stored'] || ( 'any' === $visibility['authentication'] && ! $visibility['roles'] && ! $visibility['plan_ids'] && ! $visibility['user_ids'] );
	}

	/**
	 * Formats only declared typed values without dumping arbitrary nested data.
	 *
	 * @since 0.1.0
	 * @param array $field Current saved field.
	 * @param mixed $value Persisted typed value.
	 * @param array $model Authorized current model and deduplication state.
	 * @return string|\WP_Error Contextually escaped value or a concrete adapter/type refusal.
	 */
	private function pcov_value( array $field, mixed $value, array &$model ): string|\WP_Error {

		$type   = $field['type'];
		$family = Pcov_FieldTypes::pcov_catalog()[ $type ] ?? null;
		if ( in_array( $family, array( 'secret', 'transient_guard' ), true ) ) {
			return ''; }
		if ( 'assets' === $family || 'signature' === $family ) {
			$result = $this->pcov_media->pcov_render( $model['actor'], $model['form'], $model['target'], $field, $value, $model['config'], $model );
			if ( is_wp_error( $result ) ) {
				return $result;
			} $model['seen'] = array_values( array_unique( array_merge( $model['seen'], $result['keys'] ) ) );
			return $result['html']; }
		if ( null === $value || '' === $value || array() === $value ) {
			return ''; }
		if ( in_array( $family, array( 'rows', 'table' ), true ) ) {
			if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 100 ) {
				return $this->pcov_error(); }
			$children = $field['options'][ $type ][ 'repeat' === $type ? 'children' : 'columns' ];
			$html     = '';
			foreach ( $value as $entry ) {
				if ( ! is_array( $entry ) || ! is_array( $entry['values'] ?? null ) ) {
					return $this->pcov_error();
				} $cells  = '';
				$readable = array();
				foreach ( $children as $child ) {
					if ( $this->pcov_eligible( $child, $model ) && array_key_exists( $child['id'], $entry['values'] ) ) {
						$readable[ $child['id'] ] = true; }
				}
				$row_pass_limit = count( $children );
				for ( $pass = 0; $pass < $row_pass_limit; ++$pass ) {
					$previous = $readable;
					foreach ( $children as $child ) {
						if ( isset( $readable[ $child['id'] ] ) && ! Pcov_Applicability::pcov_evaluate( $child['condition'], $model['values'], $model['available'], $model['fields'], $entry['values'], $readable ) ) {
							unset( $readable[ $child['id'] ] );
						}
					} if ( $previous === $readable ) {
						break; }
				}
				foreach ( $children as $child ) {
					if ( ! isset( $readable[ $child['id'] ] ) || ! Pcov_Applicability::pcov_evaluate( $child['condition'], $model['values'], $model['available'], $model['fields'], $entry['values'], $readable ) ) {
								continue;
					} $cell = $this->pcov_value( $child, $entry['values'][ $child['id'] ], $model );
					if ( is_wp_error( $cell ) ) {
							return $cell;
					} if ( '' !== $cell ) {
						$cells .= '<div class="pcov-field-output__cell">' . ( $child['output']['show_label'] ? '<strong>' . esc_html( $child['label'] ) . '</strong> ' : '' ) . $cell . '</div>'; }
				}
				if ( '' !== $cells ) {
					$html .= '<li class="pcov-field-output__row">' . $cells . '</li>'; }
			}
			return '' !== $html ? '<ol class="pcov-field-output__rows">' . $html . '</ol>' : '';
		}
		if ( in_array( $family, array( 'choice_one', 'choice_many' ), true ) ) {
			$items = 'choice_many' === $family ? $value : array( $value );
			if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) > 2000 ) {
				return $this->pcov_error(); }
			$choices = ( new Pcov_TaxonomyFields( $this->pcov_policy ) )->pcov_choices(
				$field,
				array(
					'actor'  => $model['actor'],
					'form'   => $model['form'],
					'target' => $model['target'],
				)
			);
			if ( is_wp_error( $choices ) ) {
				return $choices; }
			$labels = array();
			foreach ( $items as $item ) {
				$found = false;
				foreach ( $choices as $choice ) {
					if ( $choice['value'] === $item ) {
							$label = $choice['label'];
							$found = true;
							break;
					}
				} if ( ! $found ) {
					continue;
				} if ( 'underscores_as_spaces' === ( $field['options'][ $type ]['value_display'] ?? 'stored_label' ) && is_string( $item ) ) {
					$label = str_replace( '_', ' ', $item );
				} $labels[] = esc_html( $label ); }
			return $this->pcov_list( $labels );
		}
		if ( 'address' === $family ) {
			if ( ! is_array( $value ) ) {
				return $this->pcov_error();
			} $parts = array();
			foreach ( array( 'line1', 'line2', 'city', 'state', 'postal_code', 'country' ) as $part ) {
				if ( isset( $value[ $part ] ) && is_string( $value[ $part ] ) && '' !== $value[ $part ] ) {
					$parts[] = esc_html( $value[ $part ] );
				}
			} return implode( '<br>', $parts ); }
		if ( 'location' === $family ) {
			if ( ! is_array( $value ) || ! is_string( $value['address'] ?? null ) ) {
				return $this->pcov_error();
			} if ( true !== ( $field['options'][ $type ]['display_map'] ?? false ) ) {
				return esc_html( $value['address'] );
			} return $this->pcov_adapter( $this->pcov_map, $field, $value, $model ); }
		if ( 'qr' === $family ) {
			return $this->pcov_adapter( $this->pcov_qr, $field, $value, $model ); }
		if ( 'embed' === $family && 'registered_embed' === ( $field['options'][ $type ]['mode'] ?? 'link' ) ) {
			return $this->pcov_adapter( $this->pcov_embed, $field, $value, $model ); }
		if ( 'boolean' === $family || 'acknowledgement' === $family ) {
			if ( ! is_bool( $value ) ) {
				return $this->pcov_error();
			} return esc_html( $value ? ( $field['options'][ $type ]['checked_label'] ?? __( 'Yes', 'portalcove' ) ) : __( 'No', 'portalcove' ) ); }
		if ( 'pricing' === $family && 'pricing_choice' === $type ) {
			$ids = is_array( $value ) ? $value : array( $value );
			if ( ! array_is_list( $ids ) || count( $ids ) > 2000 ) {
				return $this->pcov_error();
			} $labels = array();
			foreach ( $ids as $id ) {
				foreach ( $field['options'][ $type ]['price_options'] ?? array() as $option ) {
					if ( ( $option['id'] ?? null ) === $id || ( $option['value'] ?? null ) === $id ) {
							$labels[] = esc_html( $option['label'] );
							break;
					}
				}
			} return $this->pcov_list( $labels ); }
		if ( 'server_derived' === $family && is_bool( $value ) ) {
			return esc_html( $value ? __( 'Yes', 'portalcove' ) : __( 'No', 'portalcove' ) ); }
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			return $this->pcov_error(); }
		$text = (string) $value;
		if ( strlen( $text ) > 1048576 || ! mb_check_encoding( $text, 'UTF-8' ) ) {
			return $this->pcov_error(); }
		if ( in_array( $family, array( 'date', 'time' ), true ) && isset( $field['options'][ $type ]['display_format'] ) && '' !== $field['options'][ $type ]['display_format'] ) {
			$input_format = 'date' === $family ? 'Y-m-d' : ( 8 === strlen( $text ) ? 'H:i:s' : 'H:i' );
			$date         = \DateTimeImmutable::createFromFormat( '!' . $input_format, $text, new \DateTimeZone( 'UTC' ) );
			if ( false === $date || $date->format( $input_format ) !== $text ) {
				return $this->pcov_error();
			} return esc_html( $date->format( $field['options'][ $type ]['display_format'] ) ); }
		if ( 'rich_html' === $family ) {
			$result = $this->pcov_media->pcov_render_rich( $model['actor'], $model['form'], $model['target'], $field, $text, $model['config'], $model );
			if ( is_wp_error( $result ) ) {
				return $result;
			} $model['seen'] = array_values( array_unique( array_merge( $model['seen'], $result['keys'] ) ) );
			return $result['html']; }
		if ( in_array( $family, array( 'url', 'embed' ), true ) ) {
			$url = esc_url( $text, array( 'http', 'https' ) );
			if ( '' === $url ) {
				return $this->pcov_error();
			} return '<a href="' . $url . '"' . $this->pcov_target_attribute( $model['config'] ) . '>' . esc_html( $text ) . '</a>'; }
		if ( 'email' === $family ) {
			if ( ! is_email( $text ) ) {
				return $this->pcov_error();
			} return true === $field['output']['email_link'] ? '<a href="' . esc_url( 'mailto:' . $text, array( 'mailto' ) ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text ); }
		return 'textarea' === $type ? nl2br( esc_html( $text ) ) : esc_html( $text );
	}

	/**
	 * Invokes only an explicitly wired selected renderer after field authorization.
	 *
	 * @since 0.1.0
	 * @param callable|null $renderer Actual selected module renderer.
	 * @param array         $field Current saved field.
	 * @param mixed         $value Current typed value.
	 * @param array         $model Authorized actor/form/target context.
	 * @return string|\WP_Error Sanitized actual adapter output or honest unavailable failure.
	 */
	private function pcov_adapter( ?callable $renderer, array $field, mixed $value, array $model ): string|\WP_Error {

		if ( null === $renderer ) {
			return new \WP_Error(
				'pcov_field_output_unavailable',
				__( 'This selected field display is not ready. Please try again later.', 'portalcove' ),
				array(
					'status'    => 503,
					'retryable' => true,
				)
			); }
		$result = $renderer(
			$field,
			$value,
			array(
				'actor'  => $model['actor'],
				'form'   => $model['form'],
				'target' => $model['target'],
				'public' => $model['public'],
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result; }
		if ( 'embed' === $field['type'] && is_string( $result ) ) {
			$processor = new \WP_HTML_Tag_Processor( $result );
			while ( $processor->next_tag( 'IFRAME' ) ) {
				$source = $processor->get_attribute( 'src' );
				$parts  = is_string( $source ) ? wp_parse_url( $source ) : false;
				if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? null ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ! in_array( strtolower( $parts['host'] ?? '' ), $field['options']['embed']['allowed_hosts'] ?? array(), true ) ) {
					return $this->pcov_error(); }
			}
		}
		if ( ! is_string( $result ) || '' === $result || strlen( $result ) > 1048576 ) {
			return $this->pcov_error(); }
		$safe = wp_kses( $result, self::pcov_allowed_html() );
		return '' !== trim( $safe ) ? $safe : $this->pcov_error();
	}

	/**
	 * Displays only already escaped supported multiple values.
	 *
	 * @since 0.1.0
	 * @param array $values Escaped finite value labels.
	 * @return string Readable list without arbitrary array serialization.
	 */
	private function pcov_list( array $values ): string {
		return ! $values ? '' : ( 1 === count( $values ) ? $values[0] : '<ul class="pcov-field-output__values"><li>' . implode( '</li><li>', $values ) . '</li></ul>' );
	}

	/**
	 * Adds safe new-window relationship attributes only for the explicit choice.
	 *
	 * @since 0.1.0
	 * @param array $config Validated output choices.
	 * @return string Fixed safe attributes.
	 */
	private function pcov_target_attribute( array $config ): string {
		return '_blank' === $config['link_target'] ? ' target="_blank" rel="noopener noreferrer"' : '';
	}

	/**
	 * Returns finite field-output markup while excluding executable user content.
	 *
	 * @since 0.1.0
	 * @return array Actual WordPress HTML allowlist with selected local control markup.
	 */
	public static function pcov_allowed_html(): array {

		$allowed           = wp_kses_allowed_html( 'post' );
		$allowed['audio']  = array(
			'controls' => true,
			'preload'  => true,
			'class'    => true,
		);
		$allowed['video']  = array(
			'controls' => true,
			'preload'  => true,
			'class'    => true,
		);
		$allowed['source'] = array(
			'src'  => true,
			'type' => true,
		);
		$allowed['iframe'] = array(
			'src'             => true,
			'width'           => true,
			'height'          => true,
			'title'           => true,
			'loading'         => true,
			'allowfullscreen' => true,
			'referrerpolicy'  => true,
			'sandbox'         => true,
		);
		$allowed['canvas'] = array(
			'class'      => true,
			'width'      => true,
			'height'     => true,
			'role'       => true,
			'aria-label' => true,
			'data-*'     => true,
		);
		$allowed['span']   = array_replace( $allowed['span'] ?? array(), array_fill_keys( array( 'data-pcov-qr', 'data-pcov-qr-png', 'data-pcov-qr-size', 'data-pcov-qr-alt', 'data-pcov-qr-editable', 'data-pcov-qr-changed', 'data-pcov-qr-failed', 'data-pcov-qr-status', 'role' ), true ) );
		return $allowed;
	}

	/**
	 * Refuses malformed output without exposing private values or arbitrary metadata.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Safe selected-output refusal.
	 */
	private function pcov_error(): \WP_Error {
		return new \WP_Error(
			'pcov_field_output_invalid',
			__( 'The selected details are unavailable for this view.', 'portalcove' ),
			array(
				'status'    => 403,
				'retryable' => false,
			)
		);
	}
}
