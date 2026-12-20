<?php
/**
 * Server-filtered saved dashboard navigation and protected route identities.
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
 * Resolves only saved audience-authorized panels and trusted renderer registrations.
 *
 * @since 0.1.0
 */
final class Pcov_Navigation {
	/**
	 * Protected definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_repository;
	/**
	 * Shared request authority.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current operation policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Trusted finite renderer descriptors, never loaded from dashboard JSON.
	 *
	 * @var array
	 */
	private array $pcov_renderers;
	/**
	 * Optional actual native document bridge.
	 *
	 * @var Pcov_NativeBridge|null
	 */
	private ?Pcov_NativeBridge $pcov_native;
	/**
	 * Read-only native registry/policy probe; never allocates import flows.
	 *
	 * @var callable|null
	 */
	private $pcov_native_visibility;
	/**
	 * Binds finite renderer keys and their independent authorization callbacks.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $repository Protected definition repository.
	 * @param Pcov_ActorResolver        $actors Shared request actor resolver.
	 * @param Pcov_Policy               $policy Fresh operation policy.
	 * @param array                     $renderers Fixed key => {authorize:callable,render:callable,protected?:bool} descriptors.
	 * @param Pcov_NativeBridge|null    $native Optional actual native bridge; default null.
	 * @param callable|null             $native_visibility Optional read-only actor/surface/params policy probe; default null.
	 * @throws \InvalidArgumentException When a trusted registration is malformed.
	 */
	public function __construct( Pcov_DefinitionRepository $repository, Pcov_ActorResolver $actors, Pcov_Policy $policy, array $renderers, ?Pcov_NativeBridge $native = null, ?callable $native_visibility = null ) {
		foreach ( $renderers as $key => $renderer ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $key ) || ! is_array( $renderer ) || ! is_callable( $renderer['authorize'] ?? null ) || ! is_callable( $renderer['render'] ?? null ) || ( isset( $renderer['protected'] ) && ! is_bool( $renderer['protected'] ) ) ) {
				throw new \InvalidArgumentException( 'Invalid PortalCove panel registration.' ); }
		}
		$this->pcov_repository        = $repository;
		$this->pcov_actors            = $actors;
		$this->pcov_policy            = $policy;
		$this->pcov_renderers         = $renderers;
		$this->pcov_native            = $native;
		$this->pcov_native_visibility = $native_visibility;
	}
	/**
	 * Validates the complete dashboard payload against the finite selected schema.
	 *
	 * @since 0.1.0
	 * @param array $payload Typed dashboard payload, with no outer envelope keys.
	 * @param array $previous Optional prior validated payload for protected identities; default empty.
	 * @return array|\WP_Error Validated payload or safe validation error.
	 */
	public function pcov_validate( array $payload, array $previous = array() ): array|\WP_Error {
		$keys = array( 'title', 'access', 'layout', 'shell', 'home_panel', 'panels', 'screen_defaults' );
		if ( array_diff( array_keys( $payload ), $keys ) || array_diff( array( 'title', 'access', 'layout', 'shell', 'home_panel', 'panels' ), array_keys( $payload ) ) || ! is_string( $payload['title'] ) || '' === trim( $payload['title'] ) || strlen( $payload['title'] ) > 200 || ! in_array( $payload['layout'], array( 'sidebar', 'horizontal' ), true ) || ! in_array( $payload['shell'], array( 'contained', 'canvas' ), true ) || ! $this->pcov_access( $payload['access'] ) || ! is_array( $payload['panels'] ) || ! array_is_list( $payload['panels'] ) || count( $payload['panels'] ) > 50 ) {
			return $this->pcov_error( 'pcov_invalid_dashboard', 422 ); }
		$payload['title'] = sanitize_text_field( $payload['title'] );
		if ( '' === $payload['title'] ) {
			return $this->pcov_error( 'pcov_invalid_dashboard', 422 ); }
		$ids = array();
		foreach ( $payload['panels'] as $index => $panel ) {
			if ( ! is_array( $panel ) || array_diff( array_keys( $panel ), array( 'id', 'label', 'access', 'destination' ) ) || ! is_string( $panel['id'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $panel['id'] ) || isset( $ids[ $panel['id'] ] ) || ! is_string( $panel['label'] ?? null ) || '' === trim( $panel['label'] ) || strlen( $panel['label'] ) > 120 || ! $this->pcov_access( $panel['access'] ?? null ) || ! is_array( $panel['destination'] ?? null ) ) {
				return $this->pcov_error( 'pcov_invalid_panel', 422 ); }
			$ids[ $panel['id'] ] = true;
			$destination         = $this->pcov_destination( $panel['destination'] );
			if ( is_wp_error( $destination ) ) {
				return $destination; }
			$payload['panels'][ $index ]['label'] = sanitize_text_field( $panel['label'] );
			if ( '' === $payload['panels'][ $index ]['label'] ) {
				return $this->pcov_error( 'pcov_invalid_panel', 422 ); }
			$payload['panels'][ $index ]['destination'] = $destination;
		}
		if ( null !== $payload['home_panel'] && ( ! is_string( $payload['home_panel'] ) || ! isset( $ids[ $payload['home_panel'] ] ) ) ) {
			return $this->pcov_error( 'pcov_invalid_panel', 422 ); }
		foreach ( $previous['panels'] ?? array() as $old ) {
			$key = $old['destination']['key'] ?? null;
			if ( ! is_string( $key ) || true !== ( $this->pcov_renderers[ $key ]['protected'] ?? false ) ) {
				continue; }
			$found = false;
			foreach ( $payload['panels'] as $new ) {
				if ( $old['id'] === $new['id'] && 'panel' === $new['destination']['type'] && $old['destination']['key'] === $new['destination']['key'] ) {
					$found = true;
					break; }
			}
			if ( ! $found ) {
				return $this->pcov_error( 'pcov_protected_route', 422 ); }
		}
		if ( isset( $payload['screen_defaults'] ) && ! is_array( $payload['screen_defaults'] ) ) {
			return $this->pcov_error( 'pcov_invalid_preferences', 422 ); }
		return $payload;
	}
	/**
	 * Saves a complete validated dashboard using fresh policy and exact revision CAS.
	 *
	 * @since 0.1.0
	 * @param int|null $id Existing dashboard ID, or null to create.
	 * @param array    $payload Complete typed dashboard payload.
	 * @param int|null $expected_revision Prior revision, null only for creation.
	 * @param string   $state Exact draft, enabled or disabled definition state.
	 * @param string   $nonce Browser nonce for pcov_dashboard_save.
	 * @return array|\WP_Error Persisted definition or actual validation/denial/conflict.
	 */
	public function pcov_save( ?int $id, array $payload, ?int $expected_revision, string $state, string $nonce ): array|\WP_Error {
		if ( ! in_array( $state, array( 'draft', 'enabled', 'disabled' ), true ) || ! wp_verify_nonce( $nonce, 'pcov_dashboard_save' ) || ! current_user_can( 'pcov_manage' ) || ! current_user_can( 'manage_options' ) || ( null === $id ) !== ( null === $expected_revision ) || ( null !== $id && ( $id < 1 || $expected_revision < 1 ) ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 ); }
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$target = array(
			'kind'     => 'definition',
			'type'     => 'dashboard',
			'id'       => $id,
			'revision' => $expected_revision,
		);
		$check  = $this->pcov_policy->pcov_decide( $actor, 'pcov_definition_save', $target, array() );
		if ( is_wp_error( $check ) ) {
			return $check; }
		$previous = null === $id ? null : $this->pcov_repository->pcov_get_definition( 'dashboard', $id );
		if ( is_wp_error( $previous ) ) {
			return $previous; }
		if ( null !== $id && null === $previous ) {
			return $this->pcov_error( 'pcov_not_found', 404 ); }
		$validated = $this->pcov_validate( $payload, $previous['payload'] ?? array() );
		if ( is_wp_error( $validated ) ) {
			return $validated; }
		foreach ( $validated['panels'] as $panel ) {
			if ( in_array( $panel['destination']['type'], array( 'local_page', 'internal' ), true ) ) {
				$page = get_post( $panel['destination']['page_id'] );
				if ( ! $page instanceof \WP_Post || 'page' !== $page->post_type || 'publish' !== $page->post_status || '' !== $page->post_password || ! current_user_can( 'edit_post', $page->ID ) ) {
					return $this->pcov_error( 'pcov_invalid_destination', 422 ); }
			}
		}
		if ( isset( $validated['screen_defaults'] ) && ( $previous['payload']['screen_defaults'] ?? array() ) !== $validated['screen_defaults'] ) {
			return $this->pcov_error( 'pcov_invalid_preferences', 422 ); }
		if ( ! array_key_exists( 'screen_defaults', $validated ) && isset( $previous['payload']['screen_defaults'] ) ) {
			$validated['screen_defaults'] = $previous['payload']['screen_defaults']; }
		return $this->pcov_repository->pcov_cas_definition(
			array(
				'kind'           => 'dashboard',
				'id'             => $id,
				'revision'       => $expected_revision,
				'schema_version' => 1,
				'state'          => $state,
				'payload'        => $validated,
			),
			$expected_revision
		);
	}
	/**
	 * Reloads and authorizes an enabled portal dashboard for the current member.
	 *
	 * @since 0.1.0
	 * @param int $id Positive saved dashboard ID.
	 * @return array|\WP_Error Trusted definition, actor and authorized navigation items.
	 */
	public function pcov_load( int $id ): array|\WP_Error {
		if ( $id < 1 ) {
			return $this->pcov_error( 'pcov_invalid_dashboard', 400 ); }
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$definition = $this->pcov_repository->pcov_get_definition( 'dashboard', $id );
		if ( is_wp_error( $definition ) ) {
			return $definition; }
		if ( null === $definition || 'enabled' !== $definition['state'] ) {
			return $this->pcov_error( 'pcov_not_found', 404 ); }
		if ( 1 !== $definition['schema_version'] ) {
			return $this->pcov_error( 'pcov_storage_corrupt', 503 ); }
		$payload = $this->pcov_validate( $definition['payload'] );
		if ( is_wp_error( $payload ) ) {
			return $this->pcov_error( 'pcov_storage_corrupt', 503 ); }
		$check = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_definition_read',
			array(
				'kind'     => 'definition',
				'type'     => 'dashboard',
				'id'       => $id,
				'revision' => $definition['revision'],
			),
			array( 'portal' => true )
		);
		if ( is_wp_error( $check ) ) {
			return $check; }
		$items = array();
		foreach ( $payload['panels'] as $panel ) {
			$resolved = $this->pcov_panel(
				$definition,
				$actor,
				$panel['id'],
				array(
					'record'  => null,
					'paged'   => 1,
					'orderby' => 'date',
					'order'   => 'desc',
				),
				true
			);
			if ( ! is_wp_error( $resolved ) ) {
				$items[] = array(
					'id'          => $panel['id'],
					'label'       => $panel['label'],
					'destination' => $panel['destination'],
				); }
		}
		return array(
			'definition' => $definition,
			'actor'      => $actor,
			'items'      => $items,
		);
	}
	/**
	 * Rechecks one exact saved panel and its actual destination independently.
	 *
	 * @since 0.1.0
	 * @param array  $definition Server-loaded enabled dashboard definition.
	 * @param array  $actor Shared resolver-issued actor.
	 * @param string $id Exact saved panel ID.
	 * @param array  $context Parsed nonsecret route context; no authority flags.
	 * @param bool   $visibility_only Optional. Probe menu visibility without generating frames/flows; default false.
	 * @return array|\WP_Error Authorized internal descriptor, never a public authority token.
	 */
	public function pcov_panel( array $definition, array $actor, string $id, array $context, bool $visibility_only = false ): array|\WP_Error {
		$fresh = $this->pcov_repository->pcov_get_definition( 'dashboard', $definition['id'] );
		if ( is_wp_error( $fresh ) ) {
			return $fresh; }
		if ( null === $fresh || 'enabled' !== $fresh['state'] ) {
			return $this->pcov_error( 'pcov_not_found', 404 ); }
		if ( $fresh['revision'] !== $definition['revision'] ) {
			return $this->pcov_error( 'pcov_revision_conflict', 409 ); }
		$definition = $fresh;
		$target     = array(
			'kind'     => 'definition',
			'type'     => 'dashboard',
			'id'       => $definition['id'],
			'revision' => $definition['revision'],
		);
		$check      = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_definition_read',
			$target,
			array(
				'panel_id' => $id,
				'portal'   => true,
			)
		);
		if ( is_wp_error( $check ) ) {
			return $check; }
		$panel = null;
		foreach ( $definition['payload']['panels'] as $candidate ) {
			if ( $candidate['id'] === $id ) {
				$panel = $candidate;
				break; }
		}
		if ( null === $panel ) {
			return $this->pcov_error( 'pcov_not_found', 404 ); }
		$destination                   = $panel['destination'];
		$context['dashboard_id']       = $definition['id'];
		$context['panel_id']           = $id;
		$context['dashboard_revision'] = $definition['revision'];
		if ( 'panel' === $destination['type'] && 'content' === ( $destination['key'] ?? null ) ) {
			$context['content_form_id'] = $destination['form_id'];
		}
		if ( 'panel' === $destination['type'] ) {
			$renderer = $this->pcov_renderers[ $destination['key'] ] ?? null;
			if ( null === $renderer ) {
				return $this->pcov_error( 'pcov_dependency_unavailable', 503 ); }
			$authorized = ( $renderer['authorize'] )( $actor, $context );
			if ( is_wp_error( $authorized ) ) {
				return $authorized; }
			if ( ! is_array( $authorized ) ) {
				return $this->pcov_error( 'pcov_forbidden', 403 ); }
			return array(
				'panel'   => $panel,
				'context' => $context,
				'render'  => $renderer['render'],
				'actor'   => $actor,
			);
		}
		if ( in_array( $destination['type'], array( 'local_page', 'internal' ), true ) ) {
			$page = get_post( $destination['page_id'] );
			if ( ! $page instanceof \WP_Post || 'page' !== $page->post_type || 'publish' !== $page->post_status || '' !== $page->post_password || post_password_required( $page ) ) {
				return $this->pcov_error( 'pcov_not_found', 404 ); }
			$check = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_content_read',
				array(
					'kind'     => 'post',
					'type'     => 'page',
					'id'       => $page->ID,
					'revision' => null,
				),
				array()
			);
			if ( is_wp_error( $check ) ) {
				return $check; }
			return array(
				'panel'   => $panel,
				'context' => $context,
				'page'    => $page,
				'actor'   => $actor,
			);
		}
		if ( 'native' === $destination['type'] ) {
			if ( null === $this->pcov_native ) {
				return $this->pcov_error( 'pcov_dependency_unavailable', 503 ); }
			if ( $visibility_only ) {
				if ( null === $this->pcov_native_visibility ) {
					return $this->pcov_error( 'pcov_dependency_unavailable', 503 ); }
				$visible = ( $this->pcov_native_visibility )( $actor, $destination['surface'], $destination['params'] );
				if ( is_wp_error( $visible ) ) {
					return $visible; }
				if ( ! is_array( $visible ) ) {
					return $this->pcov_error( 'pcov_forbidden', 403 ); }
				return array(
					'panel'   => $panel,
					'context' => $context,
					'actor'   => $actor,
				);
			}
			$frame = $this->pcov_native->pcov_resolve( $actor, $destination['surface'], $destination['params'], array() );
			if ( is_wp_error( $frame ) ) {
				return $frame; }
			return array(
				'panel'   => $panel,
				'context' => $context,
				'frame'   => $frame,
				'actor'   => $actor,
			);
		}
		return array(
			'panel'   => $panel,
			'context' => $context,
			'actor'   => $actor,
		);
	}
	/**
	 * Resolves a real native self-profile fallback after fresh object policy and capability.
	 *
	 * @since 0.1.0
	 * @param array $actor Shared current resolver-issued user actor.
	 * @return string|\WP_Error Same-origin native self edit URL or an actual denial.
	 */
	public function pcov_profile_url( array $actor ): string|\WP_Error {
		$id = $actor['user_id'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || ! get_userdata( $id ) || ! user_can( $id, 'read' ) || ! user_can( $id, 'edit_user', $id ) ) {
			return $this->pcov_error( 'pcov_forbidden', 403 ); }
		$check = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_profile_read',
			array(
				'kind'     => 'user',
				'type'     => null,
				'id'       => $id,
				'revision' => null,
			),
			array()
		);
		if ( is_wp_error( $check ) ) {
			return $check; }
		$url = get_edit_profile_url( $id );
		return is_string( $url ) && Pcov_Context::pcov_local_url( $url ) ? $url : $this->pcov_error( 'pcov_not_found', 404 );
	}

	/**
	 * Validates exact configured destination fields, never operations or PHP callbacks.
	 *
	 * @param array $destination Typed saved destination.
	 * @return array|\WP_Error Valid destination or safe validation failure.
	 */
	private function pcov_destination( array $destination ): array|\WP_Error {
		$type = $destination['type'] ?? null;
		$keys = array(
			'panel'      => 'content' === ( $destination['key'] ?? null ) ? array( 'type', 'key', 'form_id' ) : array( 'type', 'key' ),
			'local_page' => array( 'type', 'page_id' ),
			'internal'   => array( 'type', 'page_id' ),
			'native'     => array( 'type', 'surface', 'params' ),
			'external'   => array( 'type', 'url', 'new_tab' ),
		);
		if ( ! is_string( $type ) || ! isset( $keys[ $type ] ) || array_diff( array_keys( $destination ), $keys[ $type ] ) || array_diff( $keys[ $type ], array_keys( $destination ) ) ) {
			return $this->pcov_error( 'pcov_invalid_destination', 422 ); }
		if ( 'panel' === $type && 'content' === ( $destination['key'] ?? null ) && ( ! is_int( $destination['form_id'] ?? null ) || $destination['form_id'] < 1 || $destination['form_id'] > 9007199254740991 ) ) {
			return $this->pcov_error( 'pcov_invalid_destination', 422 ); }
		if ( 'panel' === $type && ( ! is_string( $destination['key'] ) || ! isset( $this->pcov_renderers[ $destination['key'] ] ) ) ) {
			return $this->pcov_error( 'pcov_invalid_destination', 422 ); }
		if ( in_array( $type, array( 'local_page', 'internal' ), true ) ) {
			if ( ! is_int( $destination['page_id'] ) || $destination['page_id'] < 1 ) {
				return $this->pcov_error( 'pcov_invalid_destination', 422 ); }
		}
		if ( 'external' === $type ) {
			$url = is_string( $destination['url'] ) ? wp_parse_url( $destination['url'] ) : false;
			if ( ! is_array( $url ) || ! in_array( $url['scheme'] ?? null, array( 'http', 'https' ), true ) || ! isset( $url['host'] ) || isset( $url['user'] ) || isset( $url['pass'] ) || strlen( $destination['url'] ) > 2048 || ! is_bool( $destination['new_tab'] ) || esc_url_raw( $destination['url'], array( 'http', 'https' ) ) !== $destination['url'] ) {
				return $this->pcov_error( 'pcov_invalid_destination', 422 ); }
		}
		if ( 'native' === $type ) {
			$surfaces = array( 'posts', 'post-editor', 'new-post', 'revisions', 'media', 'upload', 'attachment', 'terms', 'term', 'comments', 'comment', 'users', 'new-user', 'user', 'profile', 'menus', 'widgets', 'general', 'plugins', 'plugin-install', 'themes', 'theme-install', 'import', 'importers', 'export' );
			if ( ! in_array( $destination['surface'], $surfaces, true ) || ! is_array( $destination['params'] ) || count( $destination['params'] ) > 20 || false === wp_json_encode( $destination['params'] ) || strlen( wp_json_encode( $destination['params'] ) ) > 4096 ) {
				return $this->pcov_error( 'pcov_invalid_destination', 422 ); }
		}
		return $destination;
	}
	/**
	 * Checks the precise private-by-default saved audience rule representation.
	 *
	 * @param mixed $access Typed access rule, not a current authorization decision.
	 * @return bool Whether the finite rule shape is valid.
	 */
	private function pcov_access( mixed $access ): bool {
		if ( ! is_array( $access ) || array_diff( array_keys( $access ), array( 'audience', 'plan_ids' ) ) || ! is_array( $access['audience'] ?? null ) || array_diff( array_keys( $access['audience'] ), array( 'authentication', 'roles', 'user_ids' ) ) || 'logged_in' !== ( $access['audience']['authentication'] ?? null ) ) {
			return false; }
		foreach ( array(
			'roles'    => $access['audience']['roles'] ?? null,
			'user_ids' => $access['audience']['user_ids'] ?? null,
			'plan_ids' => $access['plan_ids'] ?? null,
		) as $key => $values ) {
			if ( ! is_array( $values ) || ! array_is_list( $values ) || count( $values ) > 200 ) {
				return false; }
			foreach ( $values as $value ) {
				if ( 'roles' === $key ? ( ! is_string( $value ) || ! isset( wp_roles()->roles[ $value ] ) ) : ( ! is_int( $value ) || $value < 1 ) ) {
					return false; }
			}
		}
		return true;
	}
	/**
	 * Builds a safe translated domain error.
	 *
	 * @param string $code Exact domain error identifier.
	 * @param int    $status Actual failure status.
	 * @return \WP_Error Safe failure without saved private content.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'This portal destination is unavailable or not permitted.', 'portalcove' ), array( 'status' => $status ) );
	}
}
