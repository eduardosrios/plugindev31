<?php
/**
 * Native dynamic editor blocks and protected read-only editor endpoints.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Selects saved components through real WordPress editor APIs.
 *
 * @since 0.1.0
 */
final class Pcov_Blocks {
	/**
	 * Shared current-policy placement service.
	 *
	 * @since 0.1.0
	 * @var Pcov_PlacementService
	 */
	private Pcov_PlacementService $pcov_placements;
	/**
	 * Absolute trusted canonical plugin source root.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	private string $pcov_root;
	/**
	 * Trusted local plugin asset URL.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	private string $pcov_url;
	/**
	 * Actual source asset version.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	private string $pcov_version;
	/**
	 * Whether lifecycle hooks were registered.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private bool $pcov_registered = false;
	/**
	 * Native read callback identities, keyed by actual request.
	 *
	 * @since 0.1.0
	 * @var array<int,mixed>
	 */
	private array $pcov_rest_reads = array();
	/**
	 * Binds trusted source locations and actual placement dependencies.
	 *
	 * @since 0.1.0
	 * @param Pcov_PlacementService $placements Current authorized render service.
	 * @param string                $plugin_root Absolute canonical plugin root.
	 * @param string                $plugin_url Trusted canonical local plugin asset URL.
	 * @param string                $version Current plugin asset version.
	 */
	public function __construct( Pcov_PlacementService $placements, string $plugin_root, string $plugin_url, string $version ) {
		$this->pcov_placements = $placements;
		$this->pcov_root       = rtrim( $plugin_root, '/\\' );
		$this->pcov_url        = rtrim( $plugin_url, '/' );
		$this->pcov_version    = $version;
	}
	/**
	 * Adds native block and finite read-only editor route registration once.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		if ( $this->pcov_registered ) {
			return; }
		$this->pcov_registered = true;
		add_action( 'init', array( $this, 'pcov_register_types' ) );
		add_action( 'rest_api_init', array( $this, 'pcov_register_routes' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'pcov_before_native_read' ), 1, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'pcov_after_native_read' ), 9999, 3 );
	}
	/**
	 * Registers real metadata-driven native dynamic blocks and editor scripts.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register_types(): void {
		wp_register_script( 'pcov-placement', $this->pcov_url . '/assets/js/pcov-placement.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-data', 'wp-i18n' ), $this->pcov_version, true );
		wp_set_script_translations( 'pcov-placement', 'portalcove' );
		foreach ( array_keys( Pcov_PlacementService::pcov_components() ) as $component ) {
			$handle = 'pcov-placement-' . $component;
			wp_register_script( $handle, $this->pcov_url . '/blocks/' . $component . '/editor.js', array( 'pcov-placement' ), $this->pcov_version, true );
			wp_set_script_translations( $handle, 'portalcove' );
			register_block_type(
				$this->pcov_root . '/blocks/' . $component,
				array(
					'render_callback' => function ( array $attributes ) use ( $component ): string {
						$placement = array_intersect_key( $attributes, array_flip( array( 'id', 'revision', 'instanceKey' ) ) );
						$html = $this->pcov_placements->pcov_render( $component, $placement );
						return is_wp_error( $html ) ? $this->pcov_placements->pcov_feedback( $html ) : $html;
					},
				)
			);
		}
	}
	/**
	 * Registers only authenticated editor object/preview reads.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register_routes(): void {
		$base = '/placements/(?P<component>portal|form|dashboard|directory|profile)';
		$args = array(
			'editor_post_id' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 1,
			),
			'component'      => array(
				'type' => 'string',
				'enum' => array_keys( Pcov_PlacementService::pcov_components() ),
			),
		);
		register_rest_route(
			'portalcove/v1',
			$base . '/objects',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'pcov_catalog' ),
				'permission_callback' => array( $this, 'pcov_catalog_permission' ),
				'args'                => array_merge(
					$args,
					array(
						'page'   => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
							'maximum' => 1000,
						),
						'search' => array(
							'type'      => 'string',
							'default'   => '',
							'maxLength' => 100,
						),
					)
				),
			)
		);
		register_rest_route(
			'portalcove/v1',
			$base . '/preview',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'pcov_preview' ),
				'permission_callback' => array( $this, 'pcov_preview_permission' ),
				'args'                => array_merge(
					$args,
					array(
						'id'       => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 1,
						),
						'revision' => array(
							'type'    => 'integer',
							'default' => 0,
							'minimum' => 0,
						),
					)
				),
			)
		);
	}
	/**
	 * Checks fresh native and domain catalog authority before callback execution.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual authenticated native REST request.
	 * @return true|\WP_Error Current authorization result.
	 */
	public function pcov_catalog_permission( \WP_REST_Request $request ): true|\WP_Error {
		$context = $this->pcov_placements->pcov_editor_context( (string) $request->get_param( 'component' ), $request->get_param( 'editor_post_id' ), 'catalog' );
		return is_wp_error( $context ) ? $context : true;
	}
	/**
	 * Checks fresh native and domain preview authority before callback execution.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual authenticated native REST request.
	 * @return true|\WP_Error Current authorization result.
	 */
	public function pcov_preview_permission( \WP_REST_Request $request ): true|\WP_Error {
		$context = $this->pcov_placements->pcov_editor_context( (string) $request->get_param( 'component' ), $request->get_param( 'editor_post_id' ), 'preview' );
		return is_wp_error( $context ) ? $context : true;
	}
	/**
	 * Returns current authorized safe labels, never private definition payloads.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual bounded editor request.
	 * @return \WP_REST_Response|\WP_Error Native response preserving error status.
	 */
	public function pcov_catalog( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = $this->pcov_placements->pcov_catalog(
			(string) $request->get_param( 'component' ),
			array(
				'editor_post_id' => $request->get_param( 'editor_post_id' ),
				'page'           => $request->get_param( 'page' ),
				'search'         => $request->get_param( 'search' ),
			)
		);
		return $this->pcov_response( $result );
	}
	/**
	 * Returns only explicitly read-only HTML after current object/policy checks.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual editor preview request.
	 * @return \WP_REST_Response|\WP_Error Current safe preview response.
	 */
	public function pcov_preview( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = $this->pcov_placements->pcov_preview(
			(string) $request->get_param( 'component' ),
			array(
				'editor_post_id' => $request->get_param( 'editor_post_id' ),
				'id'             => $request->get_param( 'id' ),
				'revision'       => $request->get_param( 'revision' ),
			)
		);
		return $this->pcov_response( $result );
	}

	/**
	 * Prevents native REST content/block reads from invoking runtime commands.
	 *
	 * @since 0.1.0
	 * @param mixed            $response Existing native response.
	 * @param array            $handler Actually matched native handler.
	 * @param \WP_REST_Request $request Current native request.
	 * @return mixed Unchanged native response.
	 */
	public function pcov_before_native_read( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		$route       = $request->get_route();
		$application = '/portalcove/v1' === $route || str_starts_with( $route, '/portalcove/v1/' );
		if ( ! is_wp_error( $response ) && isset( $handler['callback'] ) && ( ! $application || 'edit' === $request->get_param( 'context' ) ) ) {
			$key = spl_object_id( $request );
			if ( ! isset( $this->pcov_rest_reads[ $key ] ) ) {
				$this->pcov_rest_reads[ $key ] = $handler['callback'];
				Pcov_PlacementService::pcov_read_only( true ); }
		}
		return $response;
	}
	/**
	 * Releases the exact completed native read without widening a nested parent.
	 *
	 * @since 0.1.0
	 * @param mixed            $response Actual callback result.
	 * @param array            $handler Actual completed callback identity.
	 * @param \WP_REST_Request $request Current completed request.
	 * @return mixed Unchanged native result or a callback-context conflict.
	 */
	public function pcov_after_native_read( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		$key = spl_object_id( $request );
		if ( isset( $this->pcov_rest_reads[ $key ] ) ) {
			$callback = $this->pcov_rest_reads[ $key ];
			unset( $this->pcov_rest_reads[ $key ] );
			Pcov_PlacementService::pcov_read_only( false );
			if ( ( $handler['callback'] ?? null ) !== $callback ) {
				return new \WP_Error( 'pcov_preview_context_changed', __( 'The preview context changed. Refresh the editor.', 'portalcove' ), array( 'status' => 409 ) ); }
		}
		return $response;
	}

	/**
	 * Prevents shared caches from retaining private editor choices or previews.
	 *
	 * @since 0.1.0
	 * @param array|\WP_Error $result Authorized safe endpoint result.
	 * @return \WP_REST_Response|\WP_Error Uncacheable native response or unchanged error.
	 */
	private function pcov_response( array|\WP_Error $result ): \WP_REST_Response|\WP_Error {
		if ( is_wp_error( $result ) ) {
			return $result; }
		$response = new \WP_REST_Response( $result, 200 );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
