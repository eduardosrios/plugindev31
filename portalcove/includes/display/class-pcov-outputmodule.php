<?php
/**
 * Connects configured collected details to current public content reads.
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
 * Keeps public field disclosure separate from content editing authority.
 *
 * @since 0.1.0
 */
final class Pcov_OutputModule {
	/**
	 * Current request actor issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current definitions and native revisions.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current compiled saved forms.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Actual current viewing restrictions.
	 *
	 * @since 0.1.0
	 * @var Pcov_ContentVisibility
	 */
	private Pcov_ContentVisibility $pcov_visibility;
	/**
	 * Actual authorized collected renderer.
	 *
	 * @since 0.1.0
	 * @var Pcov_Collected_Fields
	 */
	private Pcov_Collected_Fields $pcov_output;

	/**
	 * Receives only the actual shared read services.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressActorResolver $actors Current request actor issuer.
	 * @param Pcov_DefinitionRepository   $definitions Current definitions and revisions.
	 * @param Pcov_FormService            $forms Current saved forms.
	 * @param Pcov_ContentVisibility      $visibility Actual visibility rules.
	 * @param Pcov_Collected_Fields       $output Actual collected renderer.
	 */
	public function __construct( Pcov_WordPressActorResolver $actors, Pcov_DefinitionRepository $definitions, Pcov_FormService $forms, Pcov_ContentVisibility $visibility, Pcov_Collected_Fields $output ) {
		$this->pcov_actors      = $actors;
		$this->pcov_definitions = $definitions;
		$this->pcov_forms       = $forms;
		$this->pcov_visibility  = $visibility;
		$this->pcov_output      = $output;
	}

	/**
	 * Registers read-only content composition after ordinary native formatting.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		add_filter( 'the_content', array( $this, 'pcov_filter' ), 20 );
	}

	/**
	 * Rechecks a single published association and returns explicit public field IDs.
	 *
	 * This is a fixed policy resource callback, never an HTTP operation.
	 *
	 * @since 0.1.0
	 * @param array $actor Actual resolver-issued viewer.
	 * @param array $target Actual persisted post identity.
	 * @param array $expected Trusted current form from the policy coordinator.
	 * @param array $rule Current intersected operation and saved form restrictions.
	 * @return array|\WP_Error Exact public field IDs or refusal.
	 */
	public function pcov_read_facts( array $actor, array $target, array $expected, array $rule ): array|\WP_Error {
		$authority = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $authority ) ) {
			return $authority;
		}
		if ( ! in_array( $actor['kind'], array( 'user', 'public' ), true ) || ( 'public' === $actor['kind'] && 'content_view' !== $actor['purpose'] ) || 'post' !== ( $target['kind'] ?? null ) || ! is_int( $target['id'] ?? null ) || $target['id'] < 1 ) {
			return self::pcov_error();
		}
		$post = get_post( $target['id'] );
		if ( ! $post instanceof \WP_Post || ! is_post_publicly_viewable( $post ) || '' !== $post->post_password || ( $target['type'] ?? null ) !== $post->post_type ) {
			return self::pcov_error();
		}
		if ( ( isset( $rule['states'] ) && ! in_array( $post->post_status, $rule['states'], true ) ) || ( isset( $rule['post_types'] ) && ! in_array( $post->post_type, $rule['post_types'], true ) ) || ( isset( $rule['author_ids'] ) && ! in_array( (int) $post->post_author, $rule['author_ids'], true ) ) || ( 'own' === ( $rule['ownership'] ?? null ) && ( $actor['user_id'] ?? null ) !== (int) $post->post_author ) ) {
			return self::pcov_error();
		}
		$visible = $this->pcov_visibility->pcov_can_view( $actor, 'post', $post->ID );
		if ( true !== $visible ) {
			return is_wp_error( $visible ) ? $visible : self::pcov_error();
		}
		$id   = (int) get_post_meta( $post->ID, '_pcov_form_id', true );
		$form = $this->pcov_forms->pcov_load( $id );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		if ( $form !== $expected || 'enabled' !== $form['status'] || 'post' !== $form['target']['kind'] || $post->post_type !== $form['target']['type'] ) {
			return self::pcov_error();
		}
		return array( 'field_ids' => $this->pcov_public_fields( $form['schema']['fields'] ) );
	}

	/**
	 * Composes only eligible native singular or archive post content without writes.
	 *
	 * @since 0.1.0
	 * @param string $content Already formatted native content.
	 * @return string Authorized current composition or the original content.
	 */
	public function pcov_filter( string $content ): string {
		if ( is_admin() || is_feed() || ! in_the_loop() || ( ! is_singular() && ! is_archive() && ! is_home() && ! is_search() ) ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post instanceof \WP_Post || ! is_post_publicly_viewable( $post ) || '' !== $post->post_password ) {
			return $content;
		}
		$form_id = (int) get_post_meta( $post->ID, '_pcov_form_id', true );
		if ( $form_id < 1 ) {
			return $content;
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			$actor = $this->pcov_actors->pcov_public( 'content_view' );
		}
		$revision = $this->pcov_definitions->pcov_object_revision( 'post', $post->ID );
		if ( is_wp_error( $actor ) || is_wp_error( $revision ) ) {
			return $content;
		}
		$result = $this->pcov_output->pcov_apply(
			$actor,
			$form_id,
			array(
				'kind'     => 'post',
				'type'     => $post->post_type,
				'id'       => $post->ID,
				'revision' => $revision,
			),
			$content,
			is_singular() ? 'singular' : 'archive'
		);
		if ( is_wp_error( $result ) || $result === $content ) {
			return $content;
		}
		wp_enqueue_style( 'pcov-field-output', PCOV_URL . 'assets/css/pcov-field-output.css', array(), PCOV_VERSION );
		if ( str_contains( $result, 'data-pcov-qr-png=' ) ) {
			wp_enqueue_script( 'pcov-qr', PCOV_URL . 'assets/js/pcov-qr.js', array(), PCOV_VERSION, true );
		}
		return $result;
	}

	/**
	 * Preserves parent disclosure ceilings for nested rows and excludes secrets.
	 *
	 * @since 0.1.0
	 * @param array $fields Current compiled fields in saved order.
	 * @return array Exact eligible public field identifiers.
	 */
	private function pcov_public_fields( array $fields ): array {
		$ids = array();
		foreach ( $fields as $field ) {
			if ( true !== ( $field['output']['public'] ?? false ) || Pcov_FieldTypes::pcov_secret( $field ) || in_array( $field['binding']['key'] ?? null, array( 'post_password', 'user_pass' ), true ) || ( in_array( $field['type'], array( 'email', 'secondary_email' ), true ) && true !== ( $field['output']['email_link'] ?? false ) ) ) {
				continue;
			}
			$ids[] = $field['id'];
			$ids   = array_merge( $ids, $this->pcov_public_fields( $field['options']['repeat']['children'] ?? $field['options']['table']['columns'] ?? array() ) );
		}
		return $ids;
	}

	/**
	 * Refuses disclosure without exposing the selected field or native value.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Safe public display refusal.
	 */
	private static function pcov_error(): \WP_Error {
		return new \WP_Error( 'pcov_public_output_denied', __( 'These public details are unavailable.', 'portalcove' ), array( 'status' => 403 ) );
	}
}
