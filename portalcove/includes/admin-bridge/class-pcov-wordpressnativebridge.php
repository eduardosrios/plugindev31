<?php
/**
 * Same-origin native administration bridge and guarded WordPress hooks.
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
 * Keeps native handlers inside their own document and enforces finite access.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressNativeBridge implements Pcov_NativeBridge {
	/**
	 * Finite route classifier.
	 *
	 * @since 0.1.0
	 * @var Pcov_ScreenRegistry
	 */
	private Pcov_ScreenRegistry $pcov_registry;
	/**
	 * Fresh capability/object intersection.
	 *
	 * @since 0.1.0
	 * @var Pcov_BridgePolicy
	 */
	private Pcov_BridgePolicy $pcov_policy;
	/**
	 * Server actor resolver, never a request actor.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_actor_reader;
	/**
	 * Current saved native configuration reader.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_context_reader;
	/**
	 * Fixed plugin asset URLs and version.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_assets;
	/**
	 * Optional existing backend restriction evaluator.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_backend_redirect;
	/**
	 * Authorized request-local descriptor, not cross-tab authority.
	 *
	 * @since 0.1.0
	 * @var array|null
	 */
	private ?array $pcov_active = null;
	/**
	 * Current server-resolved configuration.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_context = array();
	/**
	 * Current server-resolved actor.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_actor = array();
	/**
	 * Whether hooks have been installed once.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private bool $pcov_registered = false;
	/**
	 * REST nested request snapshots indexed by actual request identity.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_rest_stack = array();
	/**
	 * Request-local native query/preservation adapter.
	 *
	 * @since 0.1.0
	 * @var Pcov_NativeScope
	 */
	private Pcov_NativeScope $pcov_scope;
	/**
	 * Exact genuine importer continuation adapter.
	 *
	 * @since 0.1.0
	 * @var Pcov_ImportFlow
	 */
	private Pcov_ImportFlow $pcov_import;
	/**
	 * Constructs the bridge with explicit current-fact readers and fixed assets.
	 *
	 * @since 0.1.0
	 * @param Pcov_ScreenRegistry $registry Finite native route registry.
	 * @param Pcov_BridgePolicy   $policy Native/application policy intersection.
	 * @param callable            $actor_reader Returns current Actor or WP_Error.
	 * @param callable            $context_reader Returns managed flag, selections and protected/owner IDs or WP_Error.
	 * @param array               $assets Fixed parent_script, child_script, child_style and version values.
	 * @param callable|null       $backend_redirect Optional existing backend restriction evaluator. Default null.
	 */
	public function __construct( Pcov_ScreenRegistry $registry, Pcov_BridgePolicy $policy, callable $actor_reader, callable $context_reader, array $assets, ?callable $backend_redirect = null ) {
		$this->pcov_registry         = $registry;
		$this->pcov_policy           = $policy;
		$this->pcov_actor_reader     = \Closure::fromCallable( $actor_reader );
		$this->pcov_context_reader   = \Closure::fromCallable( $context_reader );
		$this->pcov_assets           = $assets;
		$this->pcov_backend_redirect = null === $backend_redirect ? null : \Closure::fromCallable( $backend_redirect );
		$this->pcov_scope            = new Pcov_NativeScope( $registry, $policy );
		$this->pcov_import           = new Pcov_ImportFlow();
	}
	/**
	 * Registers request enforcement without changing WordPress isolation headers.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		if ( $this->pcov_registered ) {
			return;
		}
		$this->pcov_registered = true;
		add_action( 'admin_init', array( $this, 'pcov_admin_guard' ), 0 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'pcov_rest_guard' ), 0, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'pcov_rest_restore' ), 999, 3 );
		add_action( 'pcov_native_import_cleanup', array( $this->pcov_import, 'pcov_cleanup' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'pcov_child_assets' ) );
		add_filter( 'admin_body_class', array( $this, 'pcov_body_class' ) );
		add_filter( 'wp_redirect', array( $this, 'pcov_redirect' ), 10, 2 );
		add_action( 'load-importer-wordpress', array( $this, 'pcov_import_guard' ), 0 );
		add_action( 'add_attachment', array( $this, 'pcov_import_attachment' ) );
		add_action( 'admin_notices', array( $this, 'pcov_import_notice' ) );
		add_action( 'admin_footer', array( $this, 'pcov_import_continuity' ) );
		$this->pcov_scope->pcov_register();
	}

	/**
	 * Checks navigation visibility without issuing channels or creating import flows.
	 *
	 * @since 0.1.0
	 * @param array  $actor Fresh server-resolved actor.
	 * @param string $surface_key Fixed native surface identity.
	 * @param array  $params Validated native destination parameters.
	 * @return array|\WP_Error Current finite authorized descriptor, without side effects.
	 */
	public function pcov_can_resolve( array $actor, string $surface_key, array $params ): array|\WP_Error {
		$context = ( $this->pcov_context_reader )();
		if ( is_wp_error( $context ) || ! is_array( $context ) ) {
			return is_wp_error( $context ) ? $context : $this->pcov_error(); }
		$request = $this->pcov_registry->pcov_surface( $surface_key, $params );
		return is_wp_error( $request ) ? $request : $this->pcov_policy->pcov_authorize( $actor, $request, $context );
	}

	/**
	 * Resolves a selected screen into an authorized canonical child descriptor.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server current Actor.
	 * @param string $surface_key Finite configured native surface.
	 * @param array  $params Already unslashed native query values.
	 * @param array  $context Server-resolved placement, not posted authority.
	 * @return array|\WP_Error Authorized public frame descriptor or denial.
	 */
	public function pcov_resolve( array $actor, string $surface_key, array $params, array $context ): array|\WP_Error {
		$fresh = ( $this->pcov_context_reader )();
		if ( is_wp_error( $fresh ) || ! is_array( $fresh ) ) {
			return is_wp_error( $fresh ) ? $fresh : $this->pcov_error();
		}
		$request = $this->pcov_registry->pcov_surface( $surface_key, $params );
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		$authorized = $this->pcov_policy->pcov_authorize( $actor, $request, $fresh );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}
		$channel                = wp_generate_password( 32, false, false );
		$params['pcov_frame']   = '1';
		$params['pcov_channel'] = $channel;
		if ( 'import' === $surface_key ) {
			$flow = $this->pcov_import->pcov_begin( $actor['user_id'] );
			if ( is_wp_error( $flow ) ) {
				return $flow;
			}
			$params['import']           = Pcov_NativeSurfaces::PCOV_IMPORTER_ID;
			$params['pcov_import_flow'] = $flow;
		}
		$url           = add_query_arg( $params, admin_url( $request['path'], 'admin' ) );
		$origin        = $this->pcov_origin( $url );
		$parent_origin = $this->pcov_origin( home_url( '/' ) );
		if ( null === $origin || $origin !== $parent_origin ) {
			return new \WP_Error(
				'pcov_native_origin_mismatch',
				__( 'The portal and administration URLs must use the same origin.', 'portalcove' ),
				array(
					'status'    => 422,
					'retryable' => false,
				)
			);
		}
		$return_url   = $context['return_url'] ?? $fresh['portal_url'] ?? null;
		$recovery_url = $fresh['recovery_url'] ?? null;
		if ( ! is_string( $return_url ) || $this->pcov_origin( $return_url ) !== $origin || ! is_string( $recovery_url ) || $this->pcov_origin( $recovery_url ) !== $origin ) {
			return $this->pcov_error();
		}
		return array(
			'url'          => $url,
			'origin'       => $origin,
			'channel'      => $channel,
			'surface'      => $surface_key,
			'family'       => $authorized['family'],
			'title'        => __( 'WordPress administration', 'portalcove' ),
			'return_url'   => $return_url,
			'recovery_url' => $recovery_url,
			'timeout_ms'   => 20000,
			'cleanup'      => false,
			'admin_path'   => wp_parse_url( admin_url( '/' ), PHP_URL_PATH ),
		);
	}
	/**
	 * Authorizes a fresh admin/AJAX/REST request independently of frame markers.
	 *
	 * @since 0.1.0
	 * @param array $actor Server current Actor.
	 * @param array $native_request Native request envelope from its actual transport.
	 * @return array|\WP_Error Current PolicyDecision and exact native response kind.
	 */
	public function pcov_authorize_request( array $actor, array $native_request ): array|\WP_Error {
		$context = ( $this->pcov_context_reader )();
		if ( is_wp_error( $context ) || ! is_array( $context ) ) {
			return is_wp_error( $context ) ? $context : $this->pcov_error();
		}
		$request = $this->pcov_registry->pcov_match( $native_request );
		return is_wp_error( $request ) ? $request : $this->pcov_policy->pcov_authorize( $actor, $request, $context );
	}
	/**
	 * Guards native dispatch before core side effects, preserving response types.
	 *
	 * @since 0.1.0
	 */
	public function pcov_admin_guard(): void {
		global $pagenow;
		$context = ( $this->pcov_context_reader )();
		if ( is_wp_error( $context ) || ! is_array( $context ) || ! isset( $context['managed'] ) || ! is_bool( $context['managed'] ) ) {
			$this->pcov_fail( $this->pcov_error(), wp_doing_ajax() ? 'text' : 'html' );
		}
		if ( ! $context['managed'] ) {
			return;
		}
		$actor = ( $this->pcov_actor_reader )();
		if ( is_wp_error( $actor ) || ! is_array( $actor ) ) {
			$this->pcov_fail( is_wp_error( $actor ) ? $actor : $this->pcov_error(), wp_doing_ajax() ? 'text' : 'html' );
		}
		$params    = $this->pcov_parameters();
		$method    = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$transport = wp_doing_ajax() ? 'ajax' : 'admin';
		if ( 'GET' === $method && 'admin' === $transport && $this->pcov_policy->pcov_owner( $actor, $context ) && true === ( $context['owner_recovery'] ?? null ) && ! isset( $params['pcov_frame'] ) ) {
			return;
		}
		if ( 'GET' === $method && 'admin' === $transport && ! isset( $params['pcov_frame'] ) && null !== $this->pcov_backend_redirect ) {
			$recovery = ( $this->pcov_backend_redirect )(
				$actor,
				array(
					'script'     => (string) $pagenow,
					'method'     => 'GET',
					'doing_ajax' => false,
					'rest'       => false,
				)
			);
			if ( is_array( $recovery ) && 'redirect' === ( $recovery['action'] ?? null ) && isset( $recovery['url'] ) && is_string( $recovery['url'] ) && $this->pcov_origin( $recovery['url'] ) === $this->pcov_origin( home_url( '/' ) ) ) {
				wp_safe_redirect( $recovery['url'], 302 );
				exit;
			}
			if ( is_array( $recovery ) && 'allow' === ( $recovery['action'] ?? null ) && in_array( $recovery['reason'] ?? null, array( 'portal_unavailable', 'not_restricted', 'owner_recovery' ), true ) ) {
				return; }
		}
		$request = $this->pcov_registry->pcov_match(
			array(
				'transport' => $transport,
				'path'      => (string) $pagenow,
				'method'    => $method,
				'params'    => $params,
			)
		);
		if ( is_wp_error( $request ) ) {
			$this->pcov_fail( $request, 'ajax' === $transport ? 'text' : 'html' );
		}
		$decision = $this->pcov_policy->pcov_authorize( $actor, $request, $context );
		if ( is_wp_error( $decision ) ) {
			$this->pcov_fail( $decision, $request['response_kind'] );
		}
		$this->pcov_activate( $actor, $decision, $context );
	}
	/**
	 * Adds denial policy before matched native REST permission callbacks.
	 *
	 * @since 0.1.0
	 * @param mixed            $response Existing REST short-circuit/error response.
	 * @param array            $handler Matched native handler definition.
	 * @param \WP_REST_Request $request Actual native REST request.
	 * @return mixed Existing response, or a protocol-native WP_Error denial.
	 */
	public function pcov_rest_guard( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		if ( is_wp_error( $response ) || '/portalcove/v1' === $request->get_route() || str_starts_with( $request->get_route(), '/portalcove/v1/' ) ) {
			return $response;
		}
		$context = ( $this->pcov_context_reader )();
		if ( is_wp_error( $context ) || ! is_array( $context ) || ! isset( $context['managed'] ) || ! is_bool( $context['managed'] ) ) {
			return is_wp_error( $context ) ? $context : $this->pcov_error();
		}
		if ( ! $context['managed'] ) {
			return $response;
		}
		$actor = ( $this->pcov_actor_reader )();
		if ( is_wp_error( $actor ) || ! is_array( $actor ) || ! isset( $handler['callback'], $handler['permission_callback'] ) ) {
			return is_wp_error( $actor ) ? $actor : $this->pcov_error();
		}
		$native = $this->pcov_registry->pcov_match(
			array(
				'transport' => 'rest',
				'path'      => $request->get_route(),
				'method'    => $request->get_method(),
				'params'    => $request->get_params(),
			)
		);
		if ( is_wp_error( $native ) ) {
			return $native;
		}
		if ( ! $this->pcov_registry->pcov_handler( $native, $handler ) ) {
			return $this->pcov_error(); }
		$decision = $this->pcov_policy->pcov_authorize( $actor, $native, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$this->pcov_rest_stack[ spl_object_id( $request ) ] = array( $this->pcov_actor, $this->pcov_active, $this->pcov_context, $handler['callback'] );
		$this->pcov_activate( $actor, $decision, $context );
		return $response;
	}
	/**
	 * Restores the outer native document scope after nested REST preloading.
	 *
	 * @since 0.1.0
	 * @param mixed            $response Native callback result.
	 * @param array            $handler Matched native callback definition.
	 * @param \WP_REST_Request $request Actual completed REST request.
	 * @return mixed Original callback result without replacing its protocol.
	 */
	public function pcov_rest_restore( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		$key = spl_object_id( $request );
		if ( isset( $this->pcov_rest_stack[ $key ] ) ) {
			$response = $this->pcov_catalog_response( $response, $request );
			$snapshot = $this->pcov_rest_stack[ $key ];
			unset( $this->pcov_rest_stack[ $key ] );
			$this->pcov_activate( $snapshot[0], $snapshot[1], $snapshot[2] );
			if ( ( $handler['callback'] ?? null ) !== $snapshot[3] ) {
				return $this->pcov_error(); }
		}
		return $response;
	}


	/**
	 * Narrows native discovery catalogs before their original response leaves the server.
	 *
	 * @since 0.1.0
	 * @param mixed            $response Actual native callback result.
	 * @param \WP_REST_Request $request Current native request.
	 * @return mixed Original response with only selected catalog entries, or original error.
	 */
	private function pcov_catalog_response( mixed $response, \WP_REST_Request $request ): mixed {
		if ( null === $this->pcov_active || is_wp_error( $response ) || ! in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) ) {
			return $response; }
		$route = rtrim( $request->get_route(), '/' );
		$keys  = null;
		$field = null;
		if ( '/wp/v2/types' === $route ) {
			$keys = $this->pcov_context['native_selections']['N01']['post_types'] ?? array(); }
		if ( '/wp/v2/taxonomies' === $route ) {
			$keys = $this->pcov_context['native_selections']['N03']['taxonomies'] ?? array(); }
		if ( '/wp/v2/statuses' === $route && ! empty( $this->pcov_context['native_selections']['N01']['states'] ) ) {
			$keys = $this->pcov_context['native_selections']['N01']['states']; }
		if ( '/wp/v2/sidebars' === $route ) {
			$keys  = $this->pcov_active['selection']['sidebar_ids'] ?? array();
			$field = 'id'; }
		if ( '/wp/v2/widget-types' === $route ) {
			$keys  = $this->pcov_active['selection']['widget_types'] ?? array();
			$field = 'id'; }
		if ( '/wp/v2/widgets' === $route ) {
			$keys  = $this->pcov_active['selection']['widget_ids'] ?? array();
			$field = 'id'; }
		if ( null === $keys ) {
			return $response; }
		$native = rest_ensure_response( $response );
		$data   = $native->get_data();
		if ( ! is_array( $data ) || ! is_array( $keys ) ) {
			return $this->pcov_error(); }
		if ( null === $field ) {
			$data = array_intersect_key( $data, array_flip( $keys ) ); } else {
			$data = array_values(
				array_filter(
					$data,
					static function ( $entry ) use ( $keys, $field ): bool {
						return is_array( $entry ) && in_array( $entry[ $field ] ?? null, $keys, true );
					}
				)
			); }
			$native->set_data( $data );
			return $native;
	}

	/**
	 * Activates request-local scoping without writing a shared selected surface.
	 *
	 * @since 0.1.0
	 * @param array $actor Current Actor.
	 * @param array $request Authorized descriptor.
	 * @param array $context Fresh configuration.
	 */
	private function pcov_activate( array $actor, ?array $request, array $context ): void {
		$this->pcov_actor   = $actor;
		$this->pcov_active  = $request;
		$this->pcov_context = $context;
		$this->pcov_scope->pcov_activate( $actor, $request, $context );
	}
	/**
	 * Enqueues only the child-owned adapter, leaving native editor stacks intact.
	 *
	 * @since 0.1.0
	 */
	public function pcov_child_assets(): void {
		if ( null === $this->pcov_active ) {
			return;
		}
		$params  = $this->pcov_active['params'];
		$channel = $params['pcov_channel'] ?? '';
		$framed  = '1' === ( $params['pcov_frame'] ?? null ) && is_string( $channel ) && (bool) preg_match( '/^[a-zA-Z0-9]{32}$/D', $channel );
		if ( ! $framed && 'N08' !== $this->pcov_active['family'] && 'N10' !== $this->pcov_active['family'] ) {
			return;
		}
		foreach ( array( 'child_script', 'child_style', 'version' ) as $key ) {
			if ( ! isset( $this->pcov_assets[ $key ] ) || ! is_string( $this->pcov_assets[ $key ] ) ) {
				$this->pcov_fail( $this->pcov_error(), 'html' );
			}
		}
		wp_enqueue_script( 'pcov-admin-child', $this->pcov_assets['child_script'], array( 'wp-i18n' ), $this->pcov_assets['version'], true );
		wp_set_script_translations( 'pcov-admin-child', 'portalcove' );
		wp_enqueue_style( 'pcov-admin-child', $this->pcov_assets['child_style'], array(), $this->pcov_assets['version'] );
		$config = array(
			'origin'    => $this->pcov_origin( admin_url( '/' ) ),
			'channel'   => $channel,
			'framed'    => $framed,
			'family'    => $this->pcov_active['family'],
			'cleanup'   => $framed && true === ( $this->pcov_context['native_cleanup'] ?? null ),
			'adminPath' => wp_parse_url( admin_url( '/' ), PHP_URL_PATH ),
			'flow'      => $params['pcov_import_flow'] ?? '',
			'pages'     => array_values( array_unique( array_merge( ...array_values( array_map( 'array_keys', Pcov_NativeSurfaces::pcov_pages() ) ) ) ) ),
		);
		wp_add_inline_script( 'pcov-admin-child', 'window.pcovNativeChild = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}
	/**
	 * Adds a scoped marker without replacing native body classes.
	 *
	 * @since 0.1.0
	 * @param string $classes Existing native class string.
	 * @return string Native classes plus the scoped adapter marker.
	 */
	public function pcov_body_class( string $classes ): string {
		return null === $this->pcov_active ? $classes : $classes . ' pcov-native-child';
	}
	/**
	 * Preserves only verified native redirects and independent preview URLs.
	 *
	 * @since 0.1.0
	 * @param string $location Proposed native redirect.
	 * @param int    $status Native redirect status.
	 * @return string Verified canonical continuation with native status unchanged.
	 */
	public function pcov_redirect( string $location, int $status ): string {
		if ( null === $this->pcov_active ) {
			return $location;
		}
		$origin = $this->pcov_origin( admin_url( '/' ) );
		if ( null === $origin || str_starts_with( $location, '//' ) ) {
			$this->pcov_fail( $this->pcov_error(), $this->pcov_active['response_kind'] );
		}
		$url = str_starts_with( $location, '/' ) ? $origin . $location : ( false === strpos( $location, '://' ) ? admin_url( ( str_starts_with( $location, '?' ) ? $this->pcov_active['path'] : '' ) . $location ) : $location );
		if ( $this->pcov_origin( $url ) !== $this->pcov_origin( admin_url( '/' ) ) ) {
			$this->pcov_fail( $this->pcov_error(), $this->pcov_active['response_kind'] );
		}
		$path       = wp_parse_url( $url, PHP_URL_PATH );
		$admin_path = wp_parse_url( admin_url( '/' ), PHP_URL_PATH );
		if ( ! is_string( $path ) || ! is_string( $admin_path ) || ! str_starts_with( $path, $admin_path ) ) {
			$post_id = url_to_postid( $url );
			if ( 0 < $post_id && ! is_wp_error( $this->pcov_policy->pcov_post( $post_id, $this->pcov_actor, $this->pcov_context['native_selections']['N01'] ?? array(), $this->pcov_context, 'read_post' ) ) ) {
				return $location;
			}
			$this->pcov_fail( $this->pcov_error(), $this->pcov_active['response_kind'] );
		}
		$query  = wp_parse_url( $url, PHP_URL_QUERY );
		$params = array();
		if ( is_string( $query ) ) {
			parse_str( $query, $params );
		}
		$request = array(
			'transport' => 'admin',
			'path'      => substr( $path, strlen( $admin_path ) ),
			'method'    => 'GET',
			'params'    => $params,
		);
		$allowed = $this->pcov_authorize_request( $this->pcov_actor, $request );
		if ( is_wp_error( $allowed ) ) {
			$this->pcov_fail( $allowed, 'html' );
		}
		if ( '1' === ( $this->pcov_active['params']['pcov_frame'] ?? null ) ) {
			$url = add_query_arg( array_intersect_key( $this->pcov_active['params'], array_flip( array( 'pcov_frame', 'pcov_channel', 'pcov_import_flow' ) ) ), $url );
		}
		return $url;
	}
	/**
	 * Guards the exact genuine importer after native registration and before dispatch.
	 *
	 * @since 0.1.0
	 */
	public function pcov_import_guard(): void {
		if ( null === $this->pcov_active || 'N10' !== $this->pcov_active['family'] || 'admin.php' !== $this->pcov_active['path'] ) {
			return;
		}
		$result = $this->pcov_import->pcov_guard( $this->pcov_actor, $this->pcov_active, $this->pcov_context );
		if ( is_wp_error( $result ) ) {
			$this->pcov_fail( $result, 'html' );
		}
	}
	/**
	 * Observes only the import attachment created by the guarded step-one request.
	 *
	 * @since 0.1.0
	 * @param int $attachment_id Newly created native attachment.
	 */
	public function pcov_import_attachment( int $attachment_id ): void {
		$this->pcov_import->pcov_capture( $attachment_id );
	}
	/**
	 * Discloses genuine importer site-content and upload storage effects.
	 *
	 * @since 0.1.0
	 */
	public function pcov_import_notice(): void {
		if ( null !== $this->pcov_active && 'N10' === $this->pcov_active['family'] ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Native import and export affect site content. An import can make partial changes and rewrite existing content. Its uploaded WXR file uses the ordinary uploads directory. Do not upload confidential data unless that directory is separately protected. A timeout does not establish whether an import completed; never resubmit it automatically.', 'portalcove' ) . '</p></div>';
		}
	}
	/**
	 * Emits exact per-flow continuation values for the genuine importer form.
	 *
	 * @since 0.1.0
	 */
	public function pcov_import_continuity(): void {
		$this->pcov_import->pcov_render_continuity();
	}
	/**
	 * Reads a policy-only sanitized projection; native handlers retain original input.
	 *
	 * @since 0.1.0
	 * @return array Nested scalar policy values with original field names.
	 */
	private function pcov_parameters(): array {
		$query = filter_input_array( INPUT_GET, FILTER_UNSAFE_RAW );
		$body  = filter_input_array( INPUT_POST, FILTER_UNSAFE_RAW );
		$query = is_array( $query ) ? map_deep( $query, 'sanitize_text_field' ) : array();
		$body  = is_array( $body ) ? map_deep( $body, 'sanitize_text_field' ) : array();
		foreach ( array( 'action', 'step', 'import', 'post', 'post_ID', 'post_id', 'user_id', 'taxonomy', 'pcov_import_flow' ) as $key ) {
			if ( array_key_exists( $key, $query ) && array_key_exists( $key, $body ) && $query[ $key ] !== $body[ $key ] ) {
				$this->pcov_fail( $this->pcov_error(), wp_doing_ajax() ? 'text' : 'html' );
			}
		}
		return array_replace( $query, $body );
	}
	/**
	 * Resolves a URL origin including effective non-default ports.
	 *
	 * @since 0.1.0
	 * @param string $url Absolute canonical URL.
	 * @return string|null HTTP origin, or null for unsupported/malformed input.
	 */
	public function pcov_origin( string $url ): ?string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || ! in_array( $parts['scheme'], array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		$port   = $parts['port'] ?? ( 'https' === $parts['scheme'] ? 443 : 80 );
		$suffix = ( 'https' === $parts['scheme'] && 443 === $port ) || ( 'http' === $parts['scheme'] && 80 === $port ) ? '' : ':' . $port;
		return strtolower( $parts['scheme'] . '://' . $parts['host'] ) . $suffix;
	}
	/**
	 * Emits a native-compatible denial, never a portal shell or success envelope.
	 *
	 * @since 0.1.0
	 * @param \WP_Error $error Safe policy error.
	 * @param string    $kind Native response kind.
	 */
	private function pcov_fail( \WP_Error $error, string $kind ): never {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) && is_int( $data['status'] ) && in_array( $data['status'], array( 400, 401, 403, 404, 409, 422, 500, 503 ), true ) ? $data['status'] : 403;
		if ( in_array( $kind, array( 'json', 'upload' ), true ) ) {
			wp_send_json_error(
				array(
					'code'    => $error->get_error_code(),
					'message' => $error->get_error_message(),
				),
				$status
			);
		}
		if ( in_array( $kind, array( 'text', 'image' ), true ) ) {
			wp_die( '-1', '', array( 'response' => absint( $status ) ) );
		}
		wp_die(
			esc_html( $error->get_error_message() ),
			esc_html__( 'Administration access denied', 'portalcove' ),
			array(
				'response'  => absint( $status ),
				'back_link' => false,
			)
		);
	}
	/**
	 * Returns a safe missing-facts error.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Incomplete native-policy configuration error.
	 */
	private function pcov_error(): \WP_Error {
		return new \WP_Error(
			'pcov_native_context_missing',
			__( 'This administration workflow is not configured for your account.', 'portalcove' ),
			array(
				'status'    => 403,
				'retryable' => false,
			)
		);
	}
}
