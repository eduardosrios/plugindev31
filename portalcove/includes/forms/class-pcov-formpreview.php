<?php
/**
 * Pure sanitized previews of currently permitted saved form fields.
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
 * Reuses draft validation without writes, shortcodes or active embeds.
 *
 * @since 0.1.0
 */
final class Pcov_FormPreview {
	/**
	 * Current policy-backed typed form validation.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;

	/**
	 * Constructs the current validator dependency.
	 *
	 * @since 0.1.0
	 * @param Pcov_FormService $forms Current saved forms.
	 */
	public function __construct( Pcov_FormService $forms ) {
		$this->pcov_forms = $forms;
	}

	/**
	 * Returns sanitized content preview only after current schema and policy checks.
	 *
	 * @since 0.1.0
	 * @param array $actor Root-resolved actor.
	 * @param int   $form_id Saved form ID.
	 * @param int   $form_revision Expected current saved revision.
	 * @param array $target Current server target/revision.
	 * @param array $input Typed unsaved input.
	 * @return array|\WP_Error Safe title and HTML or an honest validation refusal.
	 */
	public function pcov_preview( array $actor, int $form_id, int $form_revision, array $target, array $input ): array|\WP_Error {
		$form = $this->pcov_forms->pcov_load( $form_id, $form_revision );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$patch = $this->pcov_forms->pcov_validate( $actor, $form, $target, Pcov_FormProgress::pcov_nonsecret_input( $form['schema']['fields'], $input ), 'draft' );
		if ( is_wp_error( $patch ) ) {
			return $patch;
		}
		$title   = '';
		$content = '';
		foreach ( $form['schema']['fields'] as $field ) {
			$id = $field['id'];
			if ( ! is_string( $patch['values'][ $id ] ?? null ) || 'post_core' !== $field['binding']['kind'] ) {
				continue;
			}
			if ( 'post_title' === $field['binding']['key'] ) {
				$title = sanitize_text_field( $patch['values'][ $id ] );
			} elseif ( 'post_content' === $field['binding']['key'] ) {
				$content = wp_kses_post( $patch['values'][ $id ] );
			}
		}
		return array(
			'form_id'       => $form_id,
			'form_revision' => $form_revision,
			'title'         => $title,
			'html'          => wp_kses_post( wpautop( $content ) ),
			'notice'        => __( 'Preview of supported content. Your site theme may display it differently.', 'portalcove' ),
		);
	}
}
