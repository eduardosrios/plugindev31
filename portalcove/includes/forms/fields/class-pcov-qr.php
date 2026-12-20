<?php
/**
 * Displays local QR images only from current authorized saved form values.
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
 * Adapts the existing form control and collected-field output callbacks.
 *
 * @since 0.1.0
 */
final class Pcov_Qr {
	/**
	 * Actual request actor issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Saved form service.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Actual scoped content reader.
	 *
	 * @since 0.1.0
	 * @var Pcov_ContentService
	 */
	private Pcov_ContentService $pcov_content;
	/**
	 * Current native/object/field policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * In-memory local encoder.
	 *
	 * @since 0.1.0
	 * @var Pcov_Local_Qr
	 */
	private Pcov_Local_Qr $pcov_local;

	/**
	 * Receives the existing request services without a generic dispatcher.
	 *
	 * @since 0.1.0
	 * @param Pcov_ActorResolver  $actors Actual actor issuer.
	 * @param Pcov_FormService    $forms Current saved forms.
	 * @param Pcov_ContentService $content Actual authorized native reader.
	 * @param Pcov_Policy         $policy Current native field authority.
	 * @param Pcov_Local_Qr       $local Local generator.
	 */
	public function __construct( Pcov_ActorResolver $actors, Pcov_FormService $forms, Pcov_ContentService $content, Pcov_Policy $policy, Pcov_Local_Qr $local ) {
		$this->pcov_actors  = $actors;
		$this->pcov_forms   = $forms;
		$this->pcov_content = $content;
		$this->pcov_policy  = $policy;
		$this->pcov_local   = $local;
	}

	/**
	 * Implements the existing Runtime adapters.qr(field, model, path) seam.
	 *
	 * The runtime owns editable typed inputs, labels, help, required and conditions.
	 * This adapter never mistakes unsaved input or password-stripped progress for
	 * a saved QR value. No submitted URL is requested.
	 *
	 * @since 0.1.0
	 * @param array  $field Current saved QR field.
	 * @param array  $model Actual current runtime model.
	 * @param string $path Existing instance-relative structured row path.
	 * @return string|\WP_Error Escaped saved QR display or safe refusal.
	 */
	public function pcov_render( array $field, array $model, string $path = '' ): string|\WP_Error {
		if ( true === ( $model['preview_only'] ?? false ) ) {
			return self::pcov_notice( __( 'Save and open the actual submission to display its QR code.', 'portalcove' ) );
		}
		$authorized = $this->pcov_values( $field, $model, 'post_edit', false );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}
		if ( null === ( $model['target']['id'] ?? null ) || str_contains( $path, '__ROW_' ) ) {
			return self::pcov_notice( __( 'Save this submission to display its QR code.', 'portalcove' ) );
		}
		foreach ( $authorized as $item ) {
			if ( $item['path'] === $path ) {
				return $this->pcov_html( $field, $item['value'], true );
			}
		}
		return self::pcov_notice( __( 'No QR value is available for this saved field.', 'portalcove' ) );
	}

	/**
	 * Implements Collected_Fields::pcov_set_qr_renderer(field, value, context).
	 *
	 * The supplied value must exactly match a currently authorized saved occurrence.
	 * A public display additionally requires the actual saved disclosure choice.
	 * No public actor or target can be created by these renderer arguments.
	 *
	 * @since 0.1.0
	 * @param array $field Saved QR field.
	 * @param mixed $value Actual typed collected value.
	 * @param array $context Existing actor/form/target/public output context.
	 * @return string|\WP_Error Escaped output or current-access refusal.
	 */
	public function pcov_output( array $field, #[\SensitiveParameter] mixed $value, array $context ): string|\WP_Error {
		$is_public  = true === ( $context['public'] ?? false );
		$authorized = $this->pcov_values( $field, $context, 'content_display', $is_public );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}
		foreach ( $authorized as $item ) {
			if ( $item['value'] === $value ) {
				return $this->pcov_html( $field, $item['value'], false );
			}
		}
		return self::pcov_error();
	}

	/**
	 * Reloads the exact form, object and authorized values before any generation.
	 *
	 * @since 0.1.0
	 * @param array  $field Expected current saved field.
	 * @param array  $model Existing server-owned actor/form/target context.
	 * @param string $field_context Actual edit or content-display surface.
	 * @param bool   $is_public Whether existing output requires public disclosure.
	 * @return array|\WP_Error Currently applicable saved occurrences only.
	 */
	private function pcov_values( array $field, array $model, string $field_context, bool $is_public ): array|\WP_Error {
		$actor    = $model['actor'] ?? null;
		$target   = $model['target'] ?? null;
		$expected = $model['form'] ?? null;
		if ( ! is_array( $actor ) || ! is_array( $target ) || ! is_array( $expected ) || 'post' !== ( $target['kind'] ?? null ) || 'qr' !== ( $field['type'] ?? null ) ) {
			return self::pcov_error();
		}
		if ( 'user' === ( $actor['kind'] ?? null ) ) {
			$current = $this->pcov_actors->pcov_current_user();
			if ( is_wp_error( $current ) || $current !== $actor ) {
				return self::pcov_error();
			}
		}
		$form = $this->pcov_forms->pcov_load( $expected['form_id'] ?? 0, $expected['revision'] ?? null );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) || ( $compiled['fields'][ $field['id'] ?? '' ] ?? null ) !== $field || 'post' !== ( $form['target']['kind'] ?? null ) || ( $target['type'] ?? null ) !== $form['target']['type'] || ( $is_public && true !== ( $field['output']['public'] ?? false ) ) ) {
			return self::pcov_error();
		}
		$creating = null === ( $target['id'] ?? null );
		$context  = array(
			'form'          => $form,
			'field_ids'     => array_keys( $compiled['fields'] ),
			'field_context' => $creating ? 'post_create' : $field_context,
			'public_output' => $is_public,
		);
		$decision = $this->pcov_policy->pcov_decide( $actor, $creating ? 'pcov_content_create' : 'pcov_content_read', $target, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		if ( ( $decision['form_revision'] ?? null ) !== $form['revision'] || ! is_array( $decision['allowed_fields'] ?? null ) || ! in_array( $field['id'], $decision['allowed_fields'], true ) ) {
			return self::pcov_error();
		}
		if ( $creating ) {
			return array();
		}
		$context['field_ids'] = $decision['allowed_fields'];
		$read                 = $this->pcov_content->pcov_read( $actor, $target, $context );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( 'post' !== ( $read['resource']['kind'] ?? null ) || ( $read['resource']['id'] ?? null ) !== ( $target['id'] ?? null ) || ( $read['form_id'] ?? null ) !== $form['form_id'] || ( $read['form_revision'] ?? null ) !== $form['revision'] || ! is_array( $read['values'] ?? null ) ) {
			return self::pcov_error();
		}
		$values    = array_intersect_key( $read['values'], array_fill_keys( $decision['allowed_fields'], true ) );
		$available = $this->pcov_available( null, $values, $values, array(), $compiled, $decision['allowed_fields'], $actor, $field_context, $is_public );
		$items     = array();
		$this->pcov_collect( null, $values, $values, $available, $compiled, $decision['allowed_fields'], $actor, $field_context, $is_public, '', $field['id'], $items );
		return $items;
	}

	/**
	 * Evaluates existing typed conditions against readable root or same-row values.
	 *
	 * @since 0.1.0
	 * @param string|null $parent_id Current row parent or root.
	 * @param array       $values Current authorized root/row values.
	 * @param array       $roots Authorized root values.
	 * @param array       $root_available Applicable root field IDs.
	 * @param array       $compiled Current compiled saved schema.
	 * @param array       $allowed Current policy field IDs.
	 * @param array       $actor Current server actor.
	 * @param string      $context Actual surface context.
	 * @param bool        $is_public Whether public disclosure is required.
	 * @return array Applicable field ID set.
	 */
	private function pcov_available( ?string $parent_id, array $values, array $roots, array $root_available, array $compiled, array $allowed, array $actor, string $context, bool $is_public ): array {
		$available = array();
		foreach ( $compiled['order'] as $id ) {
			if ( $compiled['parents'][ $id ] !== $parent_id || ! array_key_exists( $id, $values ) ) {
				continue;
			}
			$field = $compiled['fields'][ $id ];
			if ( ! in_array( $id, $allowed, true ) || ! Pcov_Applicability::pcov_visible( $field, $actor, $context ) || $field['hidden'] || Pcov_FieldTypes::pcov_secret( $field ) || ( $is_public && true !== $field['output']['public'] ) ) {
				continue;
			}
			$applicable = true;
			foreach ( array_merge( $compiled['ancestors'][ $id ] ?? array(), array( $field['condition'] ) ) as $condition ) {
				$applicable = $applicable && Pcov_Applicability::pcov_evaluate( $condition, $roots, null === $parent_id ? $available : $root_available, $compiled['fields'], null === $parent_id ? array() : $values, null === $parent_id ? array() : $available );
			}
			if ( $applicable ) {
				$available[ $id ] = true;
			}
		}
		return $available;
	}

	/**
	 * Finds only applicable typed root/structured-row occurrences, without metadata reads.
	 *
	 * @since 0.1.0
	 * @param string|null $parent_id Current row parent.
	 * @param array       $values Current root/row values.
	 * @param array       $roots Authorized root values.
	 * @param array       $root_available Current applicable root IDs.
	 * @param array       $compiled Current compiled schema.
	 * @param array       $allowed Current policy field IDs.
	 * @param array       $actor Current server actor.
	 * @param string      $context Actual surface context.
	 * @param bool        $is_public Public disclosure requirement.
	 * @param string      $path Existing structured row path.
	 * @param string      $wanted Exact saved QR field ID.
	 * @param array       $items Collected applicable occurrences.
	 * @return void
	 */
	private function pcov_collect( ?string $parent_id, array $values, array $roots, array $root_available, array $compiled, array $allowed, array $actor, string $context, bool $is_public, string $path, string $wanted, array &$items ): void {
		$available = null === $parent_id ? $root_available : $this->pcov_available( $parent_id, $values, $roots, $root_available, $compiled, $allowed, $actor, $context, $is_public );
		foreach ( array_keys( $available ) as $id ) {
			$field = $compiled['fields'][ $id ];
			if ( $id === $wanted && is_array( $values[ $id ] ) && ! Pcov_FieldTypes::pcov_blank( $values[ $id ] ) ) {
				$items[] = array(
					'path'  => $path,
					'value' => $values[ $id ],
				);
			}
			if ( in_array( $field['type'], array( 'repeat', 'table' ), true ) && is_array( $values[ $id ] ) ) {
				foreach ( $values[ $id ] as $index => $row ) {
					if ( is_int( $index ) && is_array( $row['values'] ?? null ) ) {
						$this->pcov_collect( $id, $row['values'], $roots, $root_available, $compiled, $allowed, $actor, $context, $is_public, $path . '-r' . $index, $wanted, $items );
					}
				}
			}
		}
	}

	/**
	 * Escapes actual PNG bytes and optional nonsecret human-readable payload.
	 *
	 * @since 0.1.0
	 * @param array $field Current saved QR field.
	 * @param array $value Actual authorized saved typed value.
	 * @param bool  $editable Whether the surrounding form has editable controls.
	 * @return string|\WP_Error Escaped local image container or encoder refusal.
	 */
	private function pcov_html( array $field, #[\SensitiveParameter] array $value, bool $editable ): string|\WP_Error {
		$image = $this->pcov_local->pcov_generate( $field, $value );
		if ( is_wp_error( $image ) ) {
			return $image;
		}
		$alt  = sprintf( /* translators: %s: Configured field label. */ __( 'QR code: %s', 'portalcove' ), $field['label'] );
		$html = '<span class="pcov-qr" data-pcov-qr="true" data-pcov-qr-png="' . esc_attr( bin2hex( $image['png'] ) ) . '" data-pcov-qr-size="' . esc_attr( (string) $image['size'] ) . '" data-pcov-qr-alt="' . esc_attr( $alt ) . '" data-pcov-qr-editable="' . ( $editable ? 'true' : 'false' ) . '" data-pcov-qr-changed="' . esc_attr__( 'Save your changes to update this QR code.', 'portalcove' ) . '" data-pcov-qr-failed="' . esc_attr__( 'This QR code could not be displayed.', 'portalcove' ) . '"><span data-pcov-qr-status="true" role="status">' . esc_html__( 'Loading saved QR code…', 'portalcove' ) . '</span></span>';
		if ( true === ( $field['options']['qr']['show_payload'] ?? false ) ) {
			$html .= '<span class="pcov-qr-payload">' . esc_html( $image['display'] ) . '</span>';
		}
		return $html;
	}

	/**
	 * Escapes a truthful saved-state notice.
	 *
	 * @since 0.1.0
	 * @param string $message Translated customer text.
	 * @return string Escaped status markup.
	 */
	private static function pcov_notice( string $message ): string {
		return '<span class="pcov-qr-notice" role="status">' . esc_html( $message ) . '</span>';
	}

	/**
	 * Returns a finite refusal without leaking the saved payload.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Current access/configuration error.
	 */
	private static function pcov_error(): \WP_Error {
		return new \WP_Error(
			'pcov_qr_denied',
			__( 'This saved QR field is not available to you.', 'portalcove' ),
			array(
				'status'    => 403,
				'retryable' => false,
			)
		);
	}
}
