<?php
/**
 * Places a separately saved form beside the genuine native user profile form.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Places a separately saved form beside the genuine native user profile form.
 *
 * @since 0.1.0
 */
final class Pcov_NativeProfile {
	/**
	 * Actual current profile module.
	 *
	 * @var Pcov_ProfileModule
	 */
	private Pcov_ProfileModule $pcov_module;
	/**
	 * Current native actor resolver.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current logical user revisions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current owned profile form markup.
	 *
	 * @var ?string
	 */
	private ?string $pcov_html;
	/**
	 * Binds actual profile services without modifying native saves.
	 *
	 * @since 0.1.0
	 * @param Pcov_ProfileModule        $module Actual profile module.
	 * @param Pcov_ActorResolver        $actors Current actor resolver.
	 * @param Pcov_DefinitionRepository $definitions Current revisions.
	 * @return void
	 */
	public function __construct( Pcov_ProfileModule $module, Pcov_ActorResolver $actors, Pcov_DefinitionRepository $definitions ) {
		$this->pcov_module      = $module;
		$this->pcov_actors      = $actors;
		$this->pcov_definitions = $definitions;
		$this->pcov_html        = null;
	}
	/**
	 * Registers genuine native profile hooks and a separate form mount.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_register(): void {
		add_action( 'show_user_profile', array( $this, 'pcov_section' ) );
		add_action( 'edit_user_profile', array( $this, 'pcov_section' ) );
		add_action( 'admin_footer', array( $this, 'pcov_footer' ), 10 );
	}
	/**
	 * Prepares authorized backend fields on an actual native profile page.
	 *
	 * @since 0.1.0
	 * @param \WP_User $user Actual native profile hook target.
	 * @return void
	 */
	public function pcov_section( \WP_User $user ): void {
		if ( null !== $this->pcov_html || ! is_admin() || ! current_user_can( 'edit_user', (int) $user->ID ) ) {
			return; }
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->base, array( 'profile', 'user-edit' ), true ) ) {
			return; }
		$actor    = $this->pcov_actors->pcov_current_user();
		$revision = $this->pcov_definitions->pcov_object_revision( 'user', (int) $user->ID );
		if ( is_wp_error( $actor ) || is_wp_error( $revision ) ) {
			return; }
		$context         = array(
			'native_profile'       => (int) $user->ID,
			'native_profile_nonce' => wp_create_nonce( 'update-user_' . $user->ID ),
		);
		$html            = $this->pcov_module->pcov_render_backend(
			$actor,
			array(
				'kind'     => 'user',
				'type'     => 'user',
				'id'       => (int) $user->ID,
				'revision' => $revision,
			),
			$context
		);
		$this->pcov_html = is_wp_error( $html ) ? '<p role="status">' . esc_html__( 'PortalCove profile fields are unavailable. Check the saved profile form and access settings.', 'portalcove' ) . '</p>' : $html;
		echo '<h2>' . esc_html__( 'PortalCove profile fields', 'portalcove' ) . '</h2><p><a href="#pcov-native-profile-fields">' . esc_html__( 'Open the separate PortalCove profile form below', 'portalcove' ) . '</a></p>';
		wp_add_inline_script( 'pcov-form-runtime', $this->pcov_mount_script(), 'after' );
	}
	/**
	 * Moves only the owned form immediately after the genuine native form.
	 *
	 * @since 0.1.0
	 * @return string Bounded strict mount script.
	 */
	private function pcov_mount_script(): string {
		return <<<'JS'
(function () {
'use strict';
function pcovMount() {
var section = document.getElementById('pcov-native-profile-fields');
var nativeForm = document.getElementById('your-profile');
if (!section || !nativeForm || nativeForm.tagName !== 'FORM') { return; }
nativeForm.insertAdjacentElement('afterend', section);
}
if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', pcovMount, {once: true}); } else { pcovMount(); }
}());
JS;
	}
	/**
	 * Emits the owned form before scripts mount it beside native content.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_footer(): void {
		if ( null === $this->pcov_html ) {
			return; }
		$html            = $this->pcov_html;
		$this->pcov_html = null;
		$allowed         = Pcov_FormRuntime::pcov_allowed_html();
		$allowed['form'] = array_fill_keys( array( 'id', 'class', 'data-*', 'novalidate', 'autocomplete' ), true );
		echo '<section id="pcov-native-profile-fields" class="pcov-profile pcov-native-profile" aria-label="' . esc_attr__( 'PortalCove profile fields', 'portalcove' ) . '">' . wp_kses( $html, $allowed ) . '</section>';
	}
}
