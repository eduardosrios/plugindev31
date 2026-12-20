<?php
/**
 * Fixed native placement rendering and current saved-object selection.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Intersects placement with fresh domain policy without executing preview commands.
 *
 * @since 0.1.0
 */
final class Pcov_PlacementService {
	/**
	 * Current actor reader for a fixed component.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_actor_reader;
	/**
	 * Current saved-object and policy reader.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_selection_reader;
	/**
	 * Bounded authorized object catalog reader.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_catalog_reader;
	/**
	 * Current editor/configuration-owner authorizer.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_editor_authorizer;
	/**
	 * Fixed component runtime renderer map.
	 *
	 * @since 0.1.0
	 * @var array<string,\Closure>
	 */
	private array $pcov_renderers = array();
	/**
	 * Explicit read-only preview renderer map.
	 *
	 * @since 0.1.0
	 * @var array<string,\Closure>
	 */
	private array $pcov_previewers = array();
	/**
	 * Request-local recursive component stack.
	 *
	 * @since 0.1.0
	 * @var array<string,string>
	 */
	private static array $pcov_active = array();
	/**
	 * Whether one real full portal already rendered.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private static bool $pcov_portal_rendered = false;
	/**
	 * Per-document stable occurrence/collision counters.
	 *
	 * @since 0.1.0
	 * @var array<string,int>
	 */
	private static array $pcov_occurrences = array();
	/**
	 * Nested editor/native REST read-only depth.
	 *
	 * @since 0.1.0
	 * @var int
	 */
	private static int $pcov_read_only_depth = 0;
	/**
	 * Binds trusted finite domain services; omitted dependencies remain unavailable.
	 *
	 * @since 0.1.0
	 * @param callable $actor_reader Current actor for a fixed component.
	 * @param callable $selection_reader Current authorized saved configuration metadata.
	 * @param callable $catalog_reader Authorized bounded object choices.
	 * @param callable $editor_authorizer Fresh editor and configuration-owner policy.
	 * @param array    $renderers Exactly five possible real component callbacks.
	 * @param array    $previewers Exactly five possible explicitly read-only callbacks.
	 * @throws \InvalidArgumentException When a trusted callback registration is not finite.
	 */
	public function __construct( callable $actor_reader, callable $selection_reader, callable $catalog_reader, callable $editor_authorizer, array $renderers, array $previewers ) {
		$this->pcov_actor_reader      = \Closure::fromCallable( $actor_reader );
		$this->pcov_selection_reader  = \Closure::fromCallable( $selection_reader );
		$this->pcov_catalog_reader    = \Closure::fromCallable( $catalog_reader );
		$this->pcov_editor_authorizer = \Closure::fromCallable( $editor_authorizer );
		foreach ( array(
			'renderers'  => $renderers,
			'previewers' => $previewers,
		) as $kind => $callbacks ) {
			foreach ( $callbacks as $component => $callback ) {
				if ( ! is_string( $component ) || ! $this->pcov_known( $component ) || ! is_callable( $callback ) ) {
					throw new \InvalidArgumentException( 'Invalid PortalCove placement callback.' ); }
				if ( 'renderers' === $kind ) {
					$this->pcov_renderers[ $component ] = \Closure::fromCallable( $callback ); } else {
					$this->pcov_previewers[ $component ] = \Closure::fromCallable( $callback ); }
			}
		}
	}
	/**
	 * Returns the five actual customer components.
	 *
	 * @since 0.1.0
	 * @return array<string,string> Stable component keys and translated labels.
	 */
	public static function pcov_components(): array {
		return array(
			'portal'    => __( 'Portal', 'portalcove' ),
			'form'      => __( 'Form', 'portalcove' ),
			'dashboard' => __( 'Content dashboard', 'portalcove' ),
			'directory' => __( 'Directory', 'portalcove' ),
			'profile'   => __( 'Profile', 'portalcove' ),
		);
	}
	/**
	 * Renders one current permission-bound component in frontend content.
	 *
	 * @since 0.1.0
	 * @param string $component Fixed component key.
	 * @param array  $attributes Saved id/revision and optional block instanceKey.
	 * @return string|\WP_Error Real component HTML or safe refusal.
	 */
	public function pcov_render( string $component, array $attributes ): string|\WP_Error {
		if ( 0 < self::$pcov_read_only_depth || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $this->pcov_error( 'pcov_placement_preview_only', 409 ); }
		if ( ! $this->pcov_known( $component ) || array() !== array_diff( array_keys( $attributes ), array( 'id', 'revision', 'instanceKey' ) ) ) {
			return $this->pcov_error( 'pcov_invalid_placement', 400 ); }
		if ( isset( $attributes['revision'] ) && ! in_array( $attributes['revision'], array( 0, '0' ), true ) && null === $this->pcov_id( $attributes['revision'] ) ) {
			return $this->pcov_error( 'pcov_invalid_placement', 400 ); }
		$id = $this->pcov_id( $attributes['id'] ?? null );
		if ( null === $id ) {
			return $this->pcov_error( 'pcov_invalid_placement', 400 ); }
		$actor = $this->pcov_actor( $component );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$post_id    = get_the_ID();
		$post_id    = is_int( $post_id ) && 0 < $post_id ? $post_id : 0;
		$context    = array(
			'preview_only'      => false,
			'embedding_post_id' => $post_id,
			'editor_post_id'    => null,
		);
		$definition = $this->pcov_selection( $component, $id, $actor, $context );
		if ( is_wp_error( $definition ) ) {
			return $definition; }
		if ( ! isset( $this->pcov_renderers[ $component ] ) ) {
			return $this->pcov_error( 'pcov_placement_unavailable', 503 ); }
		$key = $component . ':' . $id;
		if ( isset( self::$pcov_active[ $key ] ) || 8 <= count( self::$pcov_active ) || ( 'portal' === $component && ( self::$pcov_portal_rendered || array() !== self::$pcov_active ) ) || ( 'form' === $component && in_array( 'form', self::$pcov_active, true ) ) ) {
			return $this->pcov_error( 'pcov_placement_nested', 409 ); }
		$instance_key = $attributes['instanceKey'] ?? '';
		if ( ! is_string( $instance_key ) || ( '' !== $instance_key && ! preg_match( '/^[a-zA-Z0-9_-]{8,80}$/D', $instance_key ) ) ) {
			return $this->pcov_error( 'pcov_invalid_placement', 400 ); }
		$base                            = 'pcov_' . $component . '_' . $post_id . '_' . $id . '_' . ( '' === $instance_key ? 'shortcode' : $instance_key );
		self::$pcov_occurrences[ $base ] = ( self::$pcov_occurrences[ $base ] ?? 0 ) + 1;
		$context['component']            = $component;
		$context['placement_key']        = 'pcov_' . hash( 'sha256', $base . '_' . self::$pcov_occurrences[ $base ] );
		$context['instance_id']          = wp_unique_id( 'pcov-placement-' );
		$context['definition_revision']  = $definition['revision'];
		self::$pcov_active[ $key ]       = $component;
		try {
			$html = ( $this->pcov_renderers[ $component ] )( $id, $context );
			if ( is_wp_error( $html ) ) {
				return $html; }
			if ( ! is_string( $html ) || '' === trim( $html ) ) {
				return $this->pcov_error( 'pcov_placement_unavailable', 503 ); }
			if ( 'portal' === $component ) {
				self::$pcov_portal_rendered = true; }
			return $html;
		} finally {
			unset( self::$pcov_active[ $key ] ); }
	}
	/**
	 * Verifies native editing rights and current configuration-owner policy.
	 *
	 * @since 0.1.0
	 * @param string $component Fixed component key.
	 * @param mixed  $raw_post_id Actual editor post ID.
	 * @param string $action Fixed catalog or preview read.
	 * @return array|\WP_Error Fresh authorized editor actor and post context.
	 */
	public function pcov_editor_context( string $component, mixed $raw_post_id, string $action ): array|\WP_Error {
		$id = $this->pcov_id( $raw_post_id );
		if ( ! $this->pcov_known( $component ) || null === $id || ! in_array( $action, array( 'catalog', 'preview' ), true ) || ! current_user_can( 'edit_post', $id ) ) {
			return $this->pcov_error(); }
		$actor = $this->pcov_actor( $component );
		if ( is_wp_error( $actor ) || 'user' !== ( $actor['kind'] ?? null ) ) {
			return is_wp_error( $actor ) ? $actor : $this->pcov_error(); }
		$allowed = ( $this->pcov_editor_authorizer )( $actor, $id, $component, $action );
		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : $this->pcov_error(); }
		return array(
			'actor'          => $actor,
			'editor_post_id' => $id,
		);
	}
	/**
	 * Lists bounded current authorized saved objects for native editor controls.
	 *
	 * @since 0.1.0
	 * @param string $component Fixed component key.
	 * @param array  $query Unslashed search/page/editor_post_id values.
	 * @return array|\WP_Error Safe object metadata page without definition payloads.
	 */
	public function pcov_catalog( string $component, array $query ): array|\WP_Error {
		$editor = $this->pcov_editor_context( $component, $query['editor_post_id'] ?? null, 'catalog' );
		if ( is_wp_error( $editor ) ) {
			return $editor; }
		$page   = $this->pcov_id( $query['page'] ?? 1 );
		$search = $query['search'] ?? '';
		if ( null === $page || 1000 < $page || ! is_string( $search ) || 100 < strlen( $search ) ) {
			return $this->pcov_error( 'pcov_invalid_placement', 400 ); }
		$bounded = array(
			'search'         => sanitize_text_field( $search ),
			'page'           => $page,
			'per_page'       => 20,
			'editor_post_id' => $editor['editor_post_id'],
		);
		$result  = ( $this->pcov_catalog_reader )( $component, $editor['actor'], $bounded );
		if ( is_wp_error( $result ) ) {
			return $result; }
		if ( ! is_array( $result ) || ! isset( $result['items'], $result['total_pages'] ) || ! is_array( $result['items'] ) || 20 < count( $result['items'] ) || ! is_int( $result['total_pages'] ) || 0 > $result['total_pages'] || 1000 < $result['total_pages'] ) {
			return $this->pcov_error( 'pcov_placement_unavailable', 503 ); }
		$items = array();
		$seen  = array();
		foreach ( $result['items'] as $candidate ) {
			$id = is_array( $candidate ) ? $this->pcov_id( $candidate['id'] ?? null ) : null;
			if ( null === $id || isset( $seen[ $id ] ) ) {
				return $this->pcov_error( 'pcov_placement_unavailable', 503 ); }
			$current = $this->pcov_selection(
				$component,
				$id,
				$editor['actor'],
				array(
					'preview_only'      => true,
					'editor_post_id'    => $editor['editor_post_id'],
					'embedding_post_id' => $editor['editor_post_id'],
				)
			);
			if ( is_wp_error( $current ) ) {
				continue; }
			$seen[ $id ] = true;
			$items[]     = $current;
		}
		return array(
			'items'       => $items,
			'page'        => $page,
			'total_pages' => $result['total_pages'],
		);
	}
	/**
	 * Renders only an explicitly read-only editor preview with current authority.
	 *
	 * @since 0.1.0
	 * @param string $component Fixed component key.
	 * @param array  $query Saved object id/revision/editor_post_id values.
	 * @return array|\WP_Error Preview HTML and current safe selection metadata.
	 */
	public function pcov_preview( string $component, array $query ): array|\WP_Error {
		$editor = $this->pcov_editor_context( $component, $query['editor_post_id'] ?? null, 'preview' );
		if ( is_wp_error( $editor ) ) {
			return $editor; }
		$id = $this->pcov_id( $query['id'] ?? null );
		if ( isset( $query['revision'] ) && ! in_array( $query['revision'], array( 0, '0' ), true ) && null === $this->pcov_id( $query['revision'] ) ) {
			return $this->pcov_error( 'pcov_invalid_placement', 400 );
		}
		if ( null === $id ) {
			return $this->pcov_error( 'pcov_invalid_placement', 400 ); }
		$context = array(
			'component'         => $component,
			'preview_only'      => true,
			'editor_post_id'    => $editor['editor_post_id'],
			'embedding_post_id' => $editor['editor_post_id'],
		);
		$current = $this->pcov_selection( $component, $id, $editor['actor'], $context );
		if ( is_wp_error( $current ) ) {
			return $current; }
		if ( ! isset( $this->pcov_previewers[ $component ] ) ) {
			return $this->pcov_error( 'pcov_placement_preview_unavailable', 503 ); }
		$context['instance_id']         = wp_unique_id( 'pcov-placement-preview-' );
		$context['placement_key']       = $context['instance_id'];
		$context['definition_revision'] = $current['revision'];
		self::pcov_read_only( true );
		try {
			$html = ( $this->pcov_previewers[ $component ] )( $id, $context ); } finally {
			self::pcov_read_only( false ); }
			if ( is_wp_error( $html ) ) {
				return $html; }
			if ( ! is_string( $html ) || '' === trim( $html ) ) {
				return $this->pcov_error( 'pcov_placement_preview_unavailable', 503 ); }
			$observed = $this->pcov_id( $query['revision'] ?? null );
			return array(
				'html'   => $html,
				'object' => $current,
				'stale'  => null !== $observed && $observed !== $current['revision'],
			);
	}

	/**
	 * Maintains request-local read-only isolation for native REST/editor rendering.
	 *
	 * @since 0.1.0
	 * @param bool $enter Whether a trusted native lifecycle hook enters its read.
	 */
	public static function pcov_read_only( bool $enter ): void {
		self::$pcov_read_only_depth = $enter ? self::$pcov_read_only_depth + 1 : max( 0, self::$pcov_read_only_depth - 1 ); }

	/**
	 * Returns a neutral public refusal without leaking private object labels.
	 *
	 * @since 0.1.0
	 * @param \WP_Error $error Current safe domain refusal.
	 * @return string Escaped finite customer feedback.
	 */
	public function pcov_feedback( \WP_Error $error ): string {
		$message = 'pcov_placement_nested' === $error->get_error_code() ? __( 'This component is already displayed or cannot be nested here.', 'portalcove' ) : __( 'This component is currently unavailable.', 'portalcove' );
		return '<p class="pcov-placement-message" role="status">' . esc_html( $message ) . '</p>';
	}
	/**
	 * Resolves only current browser actors; posted/provider identities are ineligible.
	 *
	 * @since 0.1.0
	 * @param string $component Fixed registered component.
	 * @return array|\WP_Error Trusted current actor.
	 */
	private function pcov_actor( string $component ): array|\WP_Error {
		$actor = ( $this->pcov_actor_reader )( $component );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		if ( ! is_array( $actor ) || ! isset( $actor['kind'], $actor['key'] ) || ! is_string( $actor['key'] ) || '' === $actor['key'] || ! in_array( $actor['kind'], array( 'user', 'public', 'guest' ), true ) || ( 'user' === $actor['kind'] && ( ! isset( $actor['user_id'] ) || ! is_int( $actor['user_id'] ) || 1 > $actor['user_id'] || get_current_user_id() !== $actor['user_id'] ) ) || ( 'user' !== $actor['kind'] && 0 !== get_current_user_id() ) ) {
			return $this->pcov_error(); }
		return $actor;
	}
	/**
	 * Rereads one enabled, currently authorized saved object and strips private payloads.
	 *
	 * @since 0.1.0
	 * @param string $component Fixed registered component.
	 * @param int    $id Selected saved identifier.
	 * @param array  $actor Fresh current browser actor.
	 * @param array  $context Trusted current placement context.
	 * @return array|\WP_Error Finite safe metadata or refusal.
	 */
	private function pcov_selection( string $component, int $id, array $actor, array $context ): array|\WP_Error {
		$current = ( $this->pcov_selection_reader )( $component, $id, $actor, $context );
		if ( is_wp_error( $current ) ) {
			return $current; }
		if ( ! is_array( $current ) || ( $current['component'] ?? null ) !== $component || ( $current['id'] ?? null ) !== $id || true !== ( $current['enabled'] ?? null ) || ! isset( $current['revision'], $current['label'] ) || null === $this->pcov_id( $current['revision'] ) || ! is_string( $current['label'] ) || '' === trim( $current['label'] ) ) {
			return $this->pcov_error( 'pcov_placement_unavailable', 404 ); }
		return array(
			'component' => $component,
			'id'        => $id,
			'revision'  => $current['revision'],
			'enabled'   => true,
			'label'     => sanitize_text_field( $current['label'] ),
		);
	}
	/**
	 * Validates stable positive IDs without lossy numeric aliases.
	 *
	 * @since 0.1.0
	 * @param mixed $value Native integer or canonical decimal string.
	 * @return int|null Positive JavaScript-safe identifier, or null.
	 */
	private function pcov_id( mixed $value ): ?int {
		if ( is_string( $value ) && preg_match( '/^[1-9][0-9]{0,15}$/D', $value ) ) {
			$value = (int) $value; }
		return is_int( $value ) && 0 < $value && 9007199254740991 >= $value ? $value : null;
	}
	/**
	 * Confirms membership in the fixed five-component registry.
	 *
	 * @since 0.1.0
	 * @param string $component Requested finite component.
	 * @return bool Whether this component is supported.
	 */
	private function pcov_known( string $component ): bool {
		return in_array( $component, array( 'portal', 'form', 'dashboard', 'directory', 'profile' ), true ); }
	/**
	 * Produces a neutral placement or preview error.
	 *
	 * @since 0.1.0
	 * @param string $code Stable error code.
	 * @param int    $status Safe native HTTP status.
	 * @return \WP_Error Current unavailable placement error.
	 */
	private function pcov_error( string $code = 'pcov_placement_forbidden', int $status = 403 ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This component is unavailable for this placement.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
