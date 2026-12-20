<?php
/**
 * Current dashboard-bound self-profile and delegated users components.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Reuses actual profile services without granting access through navigation.
 *
 * @since 0.1.0
 */
final class Pcov_ProfilePortal {
	/**
	 * Current dashboards and object revisions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Actual current actor resolver.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current dashboard and panel policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Existing accepted profile module.
	 *
	 * @var Pcov_ProfileModule
	 */
	private Pcov_ProfileModule $pcov_profiles;
	/**
	 * Current same-origin dashboard/panel URL reader.
	 *
	 * @var \Closure
	 */
	private \Closure $pcov_url;
	/**
	 * Actual unslashed request query reader.
	 *
	 * @var \Closure
	 */
	private \Closure $pcov_query_reader;
	/**
	 * Binds actual services and fixed request readers, without registering hooks.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Current definitions.
	 * @param Pcov_ActorResolver        $actors Current actors.
	 * @param Pcov_Policy               $policy Shared policy.
	 * @param Pcov_ProfileModule        $profiles Existing profile module.
	 * @param callable                  $portal_url Callable(dashboardID,panelID):actual local URL|WP_Error.
	 * @param callable                  $query_reader Callable():actual unslashed query array.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_ProfileModule $profiles, callable $portal_url, callable $query_reader ) {
		$this->pcov_definitions  = $definitions;
		$this->pcov_actors       = $actors;
		$this->pcov_policy       = $policy;
		$this->pcov_profiles     = $profiles;
		$this->pcov_url          = \Closure::fromCallable( $portal_url );
		$this->pcov_query_reader = \Closure::fromCallable( $query_reader );
	}
	/**
	 * Provides only the two finite internal panel descriptors.
	 *
	 * @since 0.1.0
	 * @return array Actual Navigation descriptor registry entries.
	 */
	public function pcov_descriptors(): array {
		$result = array();
		foreach ( array( 'profile', 'users' ) as $key ) {
			$result[ $key ] = array(
				'protected' => true,
				'authorize' => fn( array $actor, array $context ): array|\WP_Error=>$this->pcov_authorize( $key, $actor, $context ),
				'render'    => fn( array $actor, array $context ): string|\WP_Error=>$this->pcov_render( $key, $actor, $context ),
			);
		}
		return $result;
	}
	/**
	 * Reloads actual panel identity before independent domain authorization.
	 *
	 * @since 0.1.0
	 * @param string $key Fixed profile or users component.
	 * @param array  $actor Navigation actor, revalidated against current actor.
	 * @param array  $context Current dashboard/panel identity.
	 * @return array|\WP_Error Current minimal domain model or refusal.
	 */
	public function pcov_authorize( string $key, array $actor, array $context ): array|\WP_Error {
		$fresh = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $fresh ) ) {
			return $fresh; }
		if ( ! in_array( $key, array( 'profile', 'users' ), true ) || ( $actor['key'] ?? null ) !== $fresh['key'] || get_current_user_id() !== ( $actor['user_id'] ?? null ) || ! is_int( $context['dashboard_id'] ?? null ) || ! is_string( $context['panel_id'] ?? null ) ) {
			return Pcov_Profile::pcov_error(); }
		$dashboard = $this->pcov_definitions->pcov_get_definition( 'dashboard', $context['dashboard_id'] );
		if ( is_wp_error( $dashboard ) ) {
			return $dashboard; }
		if ( ! is_array( $dashboard ) || 'enabled' !== $dashboard['state'] || ( $context['dashboard_revision'] ?? null ) !== $dashboard['revision'] ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_conflict', 409 ); }
		$matched = false;
		foreach ( $dashboard['payload']['panels'] ?? array() as $panel ) {
			if ( ( $panel['id'] ?? null ) === $context['panel_id'] && ( $panel['destination']['type'] ?? null ) === 'panel' && ( $panel['destination']['key'] ?? null ) === $key ) {
				$matched = true;
				break; }
		}
		if ( ! $matched ) {
			return Pcov_Profile::pcov_error(); }
		$decision = $this->pcov_policy->pcov_decide(
			$fresh,
			'pcov_definition_read',
			array(
				'kind'     => 'definition',
				'type'     => 'dashboard',
				'id'       => $dashboard['id'],
				'revision' => $dashboard['revision'],
			),
			array(
				'portal'   => true,
				'panel_id' => $context['panel_id'],
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		if ( 'users' === $key ) {
			return $this->pcov_profiles->pcov_users()->pcov_users(
				$fresh,
				array(
					'page'     => 1,
					'per_page' => 1,
				),
				array()
			); }
		$revision = $this->pcov_definitions->pcov_object_revision( 'user', $fresh['user_id'] );
		if ( is_wp_error( $revision ) ) {
			return $revision; }
		return $this->pcov_profiles->pcov_profiles()->pcov_profile(
			$fresh,
			array(
				'kind'     => 'user',
				'type'     => 'user',
				'id'       => $fresh['user_id'],
				'revision' => $revision,
			),
			array()
		);
	}
	/**
	 * Renders only current self or independently authorized delegated workflows.
	 *
	 * @since 0.1.0
	 * @param string $key Fixed profile or users component.
	 * @param array  $actor Current navigation actor.
	 * @param array  $context Current dashboard and panel.
	 * @return string|\WP_Error Actual accepted domain renderer output.
	 */
	public function pcov_render( string $key, array $actor, array $context ): string|\WP_Error {
		$allowed = $this->pcov_authorize( $key, $actor, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		$raw = ( $this->pcov_query_reader )();
		if ( ! is_array( $raw ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
		$query = $this->pcov_query( $raw );
		if ( is_wp_error( $query ) ) {
			return $query; }
		$url = ( $this->pcov_url )( $context['dashboard_id'], $context['panel_id'] );
		if ( is_wp_error( $url ) ) {
			return $url; }
		if ( ! is_string( $url ) || ! Pcov_Passwords::pcov_local_url( $url ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_configuration', 503 ); }
		if ( 'profile' === $key ) {
			if ( null !== $query['user_id'] || null !== $query['create_role'] ) {
				return Pcov_Profile::pcov_error(); }
			return $this->pcov_profiles->pcov_render();
		}
		if ( null !== $query['user_id'] ) {
			return $this->pcov_profiles->pcov_render( array( 'user_id' => $query['user_id'] ) ); }
		if ( null !== $query['create_role'] ) {
			return $this->pcov_profiles->pcov_render_create( $query['create_role'] ); }
		$view                = array(
			'base_url' => $url,
			'edit_url' => $url,
		);
		$view['route_query'] = array( 'pcov_panel' => $context['panel_id'] );
		$url_query           = wp_parse_url( $url, PHP_URL_QUERY );
		$url_values          = array();
		if ( is_string( $url_query ) ) {
			wp_parse_str( $url_query, $url_values ); }
		if ( isset( $url_values['page_id'] ) && is_string( $url_values['page_id'] ) && preg_match( '/^[1-9][0-9]{0,15}$/D', $url_values['page_id'] ) ) {
			$view['route_query']['page_id'] = $url_values['page_id']; }
		$limits = $this->pcov_profiles->pcov_profiles()->pcov_delegation( $actor, null );
		if ( is_wp_error( $limits ) ) {
			return $limits; }
		$links = '';
		foreach ( $limits['roles'] as $role ) {
			$ceiling = $this->pcov_profiles->pcov_profiles()->pcov_delegation( $actor, null, $role );
			$form    = $this->pcov_profiles->pcov_profiles()->pcov_form_for_roles( array( $role ) );
			if ( is_wp_error( $ceiling ) || is_wp_error( $form ) ) {
				continue; }
			$create = $this->pcov_profiles->pcov_profiles()->pcov_authorize(
				$actor,
				'pcov_user_create',
				array(
					'kind'     => 'user',
					'type'     => 'user',
					'id'       => null,
					'revision' => null,
				),
				array(),
				$form
			);
			if ( is_wp_error( $ceiling ) || is_wp_error( $form ) || is_wp_error( $create ) || ! user_can( $actor['user_id'], 'create_users' ) ) {
				continue; }
			$label  = translate_user_role( wp_roles()->roles[ $role ]['name'] );
			$links .= '<a class="button" href="' . esc_url( add_query_arg( 'pcov_user_create', $role, $url ) ) . '">' . esc_html( sprintf( /* translators: %s: native role label. */ __( 'Create %s account', 'portalcove' ), $label ) ) . '</a> ';
		}
		$html = $this->pcov_profiles->pcov_render_users( $query['filters'], $view );
		return is_wp_error( $html ) ? $html : ( '' === $links ? '' : '<p class="pcov-profile-create-links">' . $links . '</p>' ) . $html;
	}
	/**
	 * Parses a finite local user-query vocabulary without accepting authority.
	 *
	 * @since 0.1.0
	 * @param array $raw Actual current unslashed URL query.
	 * @return array|\WP_Error Typed existing service filters.
	 */
	public function pcov_query( array $raw ): array|\WP_Error {
		$out = array(
			'user_id'     => null,
			'create_role' => null,
			'filters'     => array(),
		);
		foreach ( array(
			'pcov_user'          => 'user_id',
			'pcov_user_page'     => 'page',
			'pcov_user_per_page' => 'per_page',
		) as $key => $name ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				continue; }
			$value = $raw[ $key ];
			if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]{0,15}$/D', $value ) || (float) $value > min( PHP_INT_MAX, 9007199254740991 ) ) {
				return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
			if ( 'user_id' === $name ) {
				$out[ $name ] = (int) $value;
			} else {
					$out['filters'][ $name ] = (int) $value; }
		}
		foreach ( array( 'search', 'role', 'orderby', 'order' ) as $name ) {
			if ( array_key_exists( 'pcov_user_' . $name, $raw ) ) {
				if ( ! is_string( $raw[ 'pcov_user_' . $name ] ) ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
				$out['filters'][ $name ] = $raw[ 'pcov_user_' . $name ];
			}
		}
		if ( array_key_exists( 'pcov_user_create', $raw ) ) {
			if ( ! is_string( $raw['pcov_user_create'] ) || ! isset( wp_roles()->roles[ $raw['pcov_user_create'] ] ) || null !== $out['user_id'] ) {
				return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
			$out['create_role'] = $raw['pcov_user_create'];
		}
		return $out;
	}
}
