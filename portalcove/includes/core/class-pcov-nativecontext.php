<?php
/**
 * Current saved context for the finite native administration bridge.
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
 * Resolves current scope without treating frame markers as authority.
 *
 * @since 0.1.0
 */
final class Pcov_NativeContext {
	/**
	 * Current settings.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Shared authority issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current authorization.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressPolicy
	 */
	private Pcov_WordPressPolicy $pcov_policy;
	/**
	 * Current protected post reader.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_protected;
	/**
	 * Binds the shared current request services.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository   $definitions Protected settings.
	 * @param Pcov_WordPressActorResolver $actors Same authority issuer.
	 * @param Pcov_WordPressPolicy        $policy Current authorization.
	 * @param callable                    $protected_posts Current protected post IDs.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_WordPressActorResolver $actors, Pcov_WordPressPolicy $policy, callable $protected_posts ) {
		$this->pcov_definitions = $definitions;
		$this->pcov_actors      = $actors;
		$this->pcov_policy      = $policy;
		$this->pcov_protected   = \Closure::fromCallable( $protected_posts );
	}
	/**
	 * Reads actual current selections and limits for every native request.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Current context or configuration refusal.
	 */
	public function pcov_read(): array|\WP_Error {
		$access    = $this->pcov_definitions->pcov_get_settings( 'access' );
		$general   = $this->pcov_definitions->pcov_get_settings( 'general' );
		$protected = ( $this->pcov_protected )();
		foreach ( array( $access, $general, $protected ) as $result ) {
			if ( is_wp_error( $result ) ) {
				return $result; }
		}
		$values  = $access['values'];
		$actor   = $this->pcov_actors->pcov_current_user();
		$owner   = ! is_wp_error( $actor ) && $this->pcov_policy->pcov_is_owner( $actor );
		$managed = false;
		if ( ! is_wp_error( $actor ) ) {
			$backend = $values['backend'] ?? array();
			$managed = true === ( $backend['enabled'] ?? false ) && Pcov_AccessSettings::pcov_audience( $backend['audience'] ?? array(), $actor );
			foreach ( $values['native_families'] ?? array() as $selection ) {
				if ( is_array( $selection ) && true === ( $selection['enabled'] ?? false ) && Pcov_AccessSettings::pcov_audience( $selection['audience'] ?? array(), $actor ) ) {
					$managed = true; }
			}
		}
		// Owner recovery retains ordinary administration; frame presentation only narrows it.
		if ( $owner && ! $this->pcov_frame_request() ) {
			$managed = false; }
		$id   = $general['values']['portal_page_id'] ?? 0;
		$page = is_int( $id ) && $id > 0 ? get_post( $id ) : null;
		$url  = $page instanceof \WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password ? get_permalink( $page ) : false;
		return array(
			'managed'            => $managed,
			'native_selections'  => $values['native_families'] ?? array(),
			'owner_user_ids'     => $values['owner_user_ids'] ?? array(),
			'protected_post_ids' => $protected,
			'protected_user_ids' => $values['delegation']['protected_user_ids'] ?? array(),
			'delegation'         => $values['delegation'] ?? array(),
			'portal_url'         => is_string( $url ) ? $url : home_url( '/' ),
			'recovery_url'       => admin_url( '/' ),
			'owner_recovery'     => $owner,
			'native_cleanup'     => false,
		);
	}
	/**
	 * Identifies presentation only; the bridge independently checks authority.
	 *
	 * @since 0.1.0
	 * @return bool Whether the request or genuine local native referrer has a frame marker.
	 */
	private function pcov_frame_request(): bool {
		if ( '1' === filter_input( INPUT_GET, 'pcov_frame', FILTER_UNSAFE_RAW ) || '1' === filter_input( INPUT_POST, 'pcov_frame', FILTER_UNSAFE_RAW ) ) {
			return true; }
		$referer = wp_get_referer();
		if ( ! is_string( $referer ) || ! Pcov_Context::pcov_local_url( $referer ) ) {
			return false; }
		$path       = wp_parse_url( $referer, PHP_URL_PATH );
		$admin_path = wp_parse_url( admin_url( '/' ), PHP_URL_PATH );
		if ( ! is_string( $path ) || ! is_string( $admin_path ) || ! str_starts_with( $path, $admin_path ) ) {
			return false; }
		$query  = wp_parse_url( $referer, PHP_URL_QUERY );
		$params = array();
		if ( is_string( $query ) ) {
			wp_parse_str( $query, $params ); }
		return '1' === ( $params['pcov_frame'] ?? null );
	}
}
