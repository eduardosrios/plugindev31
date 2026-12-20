<?php
/**
 * Authenticated unfinished progress, pure preview and current form replacement.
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
 * Reauthorizes finite saved form and placement context before every request.
 *
 * @since 0.1.0
 */
final class Pcov_FormRoutes {
	/**
	 * Current native authority issuer.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Actual saved form compiler.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Current object revisions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Shared current policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Actual bounded progress persistence.
	 *
	 * @var Pcov_FormProgress
	 */
	private Pcov_FormProgress $pcov_progress;
	/**
	 * Pure current validator preview.
	 *
	 * @var Pcov_FormPreview
	 */
	private Pcov_FormPreview $pcov_preview;
	/**
	 * Renderer bound after dependency construction.
	 *
	 * @var Pcov_FormRuntime|null
	 */
	private ?Pcov_FormRuntime $pcov_runtime = null;

	/**
	 * Receives fixed dependencies without registering global hooks.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressActorResolver $actors Native authority issuer.
	 * @param Pcov_FormService            $forms Saved form compiler.
	 * @param Pcov_DefinitionRepository   $definitions Current revisions.
	 * @param Pcov_Policy                 $policy Shared authorization.
	 * @param Pcov_FormProgress           $progress Actual progress persistence.
	 * @param Pcov_FormPreview            $preview Pure validator preview.
	 */
	public function __construct( Pcov_WordPressActorResolver $actors, Pcov_FormService $forms, Pcov_DefinitionRepository $definitions, Pcov_Policy $policy, Pcov_FormProgress $progress, Pcov_FormPreview $preview ) {
		$this->pcov_actors      = $actors;
		$this->pcov_forms       = $forms;
		$this->pcov_definitions = $definitions;
		$this->pcov_policy      = $policy;
		$this->pcov_progress    = $progress;
		$this->pcov_preview     = $preview;
	}

	/**
	 * Binds the actual renderer after its finite transport callbacks exist.
	 *
	 * @since 0.1.0
	 * @param Pcov_FormRuntime $runtime Actual form renderer.
	 */
	public function pcov_set_runtime( Pcov_FormRuntime $runtime ): void {
		$this->pcov_runtime = $runtime;
	}

	/**
	 * Registers only four finite current-member surfaces.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		foreach ( array( 'progress', 'progress/clear', 'preview', 'refresh' ) as $surface ) {
			$method = 'progress' === $surface ? 'GET, POST' : ( 'refresh' === $surface ? 'GET' : 'POST' );
			register_rest_route(
				'portalcove/v1',
				'/forms/(?P<form_id>[1-9][0-9]*)/' . $surface,
				array(
					'methods'             => $method,
					'callback'            => array( $this, 'pcov_' . str_replace( '/', '_', $surface ) ),
					'permission_callback' => array( $this, 'pcov_authenticated' ),
				)
			);
		}
	}

	/**
	 * Requires the real logged-in native cookie and REST nonce together.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current native request.
	 * @return bool|\WP_Error Current authentication result.
	 */
	public function pcov_authenticated( \WP_REST_Request $request ): bool|\WP_Error {
		$id = get_current_user_id();
		if ( $id < 1 || wp_validate_auth_cookie( '', 'logged_in' ) !== $id || ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_auth_required', 401 );
		}
		return true;
	}

	/**
	 * Supplies actual progress endpoints for one authorized rendered placement.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current server actor.
	 * @param array  $form Current compiled form.
	 * @param array  $target Current actual target.
	 * @param string $placement Stable owned placement key.
	 * @return array|\WP_Error Actual hints or refusal.
	 */
	public function pcov_progress_config( array $actor, array $form, array $target, string $placement ): array|\WP_Error {
		$config = $this->pcov_configuration( $actor, $form, $target, $placement, 'progress' );
		if ( is_wp_error( $config ) ) {
			return $config; }
		return array(
			'load_url'  => $config['url'],
			'save_url'  => $config['url'],
			'clear_url' => add_query_arg( 'context_key', rawurlencode( $config['context_key'] ), rest_url( 'portalcove/v1/forms/' . $form['form_id'] . '/progress/clear' ) ),
			'nonce'     => $config['nonce'],
		);
	}

	/**
	 * Supplies the finite pure preview endpoint.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current server actor.
	 * @param array  $form Current compiled form.
	 * @param array  $target Current actual target.
	 * @param string $placement Stable owned placement key.
	 * @return array|\WP_Error Actual hints or refusal.
	 */
	public function pcov_preview_config( array $actor, array $form, array $target, string $placement ): array|\WP_Error {
		$config = $this->pcov_configuration( $actor, $form, $target, $placement, 'preview' );
		return is_wp_error( $config ) ? $config : array(
			'url'   => $config['url'],
			'nonce' => $config['nonce'],
		);
	}

	/**
	 * Supplies the finite current form replacement endpoint.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current server actor.
	 * @param array  $form Current compiled form.
	 * @param array  $target Current actual target.
	 * @param string $placement Stable owned placement key.
	 * @return array|\WP_Error Actual hints or refusal.
	 */
	public function pcov_refresh_config( array $actor, array $form, array $target, string $placement ): array|\WP_Error {
		$config = $this->pcov_configuration( $actor, $form, $target, $placement, 'refresh' );
		return is_wp_error( $config ) ? $config : array(
			'url'   => $config['url'],
			'nonce' => $config['nonce'],
		);
	}

	/**
	 * Loads or saves unfinished values after exact current context authorization.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current authenticated native request.
	 * @return \WP_REST_Response|\WP_Error Actual snapshot or refusal.
	 */
	public function pcov_progress( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current = $this->pcov_context( $request );
		if ( is_wp_error( $current ) ) {
			return $current; }
		if ( 'GET' === $request->get_method() ) {
			$result = $this->pcov_progress->pcov_load( $current['actor'], $current['form']['form_id'], $current['form']['revision'], $current['target'], $current['placement'] );
		} else {
			$body = $this->pcov_body( $request, $current, array( 'placement_key', 'input', 'step', 'remember' ) );
			if ( is_wp_error( $body ) ) {
				return $body; }
			if ( ! is_array( $body['input'] ) || ! is_int( $body['step'] ) || ! is_bool( $body['remember'] ) ) {
				return self::pcov_error( 'pcov_invalid_request', 400 ); }
			$result = $this->pcov_progress->pcov_save( $current['actor'], $current['form']['form_id'], $current['form']['revision'], $current['target'], $body['input'], $current['placement'], $body['step'], $body['remember'] );
		}
		// WordPress omits a null REST body; an empty snapshot must remain valid JSON.
		return is_wp_error( $result ) ? $result : self::pcov_response( $result ?? array() );
	}

	/**
	 * Clears only this actor/form/placement, using current authorization after a save.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current authenticated native request.
	 * @return \WP_REST_Response|\WP_Error Confirmed absence or refusal.
	 */
	public function pcov_progress_clear( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current = $this->pcov_context( $request, true );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$body = $this->pcov_body( $request, $current, array( 'placement_key' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		$cleared = $this->pcov_progress->pcov_clear( $current['actor'], $current['form'], $current['target'], $current['placement'] );
		return is_wp_error( $cleared ) ? $cleared : ( true === $cleared ? self::pcov_response( array( 'cleared' => true ) ) : self::pcov_error( 'pcov_progress_storage', 503 ) );
	}

	/**
	 * Produces sanitized supported preview content without native content effects.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current authenticated native request.
	 * @return \WP_REST_Response|\WP_Error Pure preview or refusal.
	 */
	public function pcov_preview( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current = $this->pcov_context( $request );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$body = $this->pcov_body( $request, $current, array( 'input' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		if ( ! is_array( $body['input'] ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 ); }
		$result = $this->pcov_preview->pcov_preview( $current['actor'], $current['form']['form_id'], $current['form']['revision'], $current['target'], $body['input'] );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Renders one currently authorized form without changing unfinished progress.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current authenticated native request.
	 * @return \WP_REST_Response|\WP_Error One owned form element or refusal.
	 */
	public function pcov_refresh( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$current = $this->pcov_context( $request, true );
		if ( is_wp_error( $current ) ) {
			return $current; }
		if ( null === $this->pcov_runtime ) {
			return self::pcov_error( 'pcov_dependency_unavailable', 503 ); }
		$query = $request->get_query_params();
		if ( ! isset( $query['form_revision'], $query['placement_key'] ) || (string) $current['form']['revision'] !== $query['form_revision'] || $current['placement'] !== $query['placement_key'] ) {
			return self::pcov_error( 'pcov_form_context', 403 ); }
		$id = $current['original_target']['id'];
		if ( isset( $query['post_id'] ) ) {
			$id = self::pcov_id( $query['post_id'] );
			if ( is_wp_error( $id ) || ( null !== $current['original_target']['id'] && $id !== $current['original_target']['id'] ) ) {
				return self::pcov_error( 'pcov_form_context', 403 ); }
		}
		$options = array( 'placement_key' => $current['placement'] );
		if ( null !== $id ) {
			$options['post_id'] = $id; }
		$html = $this->pcov_runtime->pcov_render( $current['form']['form_id'], $options );
		return is_wp_error( $html ) ? $html : self::pcov_response( array( 'html' => $html ) );
	}

	/**
	 * Builds session-bound hints only from the real current rendering context.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current server actor.
	 * @param array  $form Current compiled form.
	 * @param array  $target Current actual target.
	 * @param string $placement Stable owned placement key.
	 * @param string $surface Fixed transport surface.
	 * @return array|\WP_Error Finite endpoints or refusal.
	 */
	private function pcov_configuration( array $actor, array $form, array $target, string $placement, string $surface ): array|\WP_Error {
		$current = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $current ) || $current !== $actor || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $placement ) ) {
			return self::pcov_error( 'pcov_form_context', 403 ); }
		$saved = $this->pcov_forms->pcov_load( $form['form_id'] ?? 0, $form['revision'] ?? null );
		if ( is_wp_error( $saved ) ) {
			return $saved; }
		if ( 'enabled' !== $saved['status'] || 'post' !== $saved['target']['kind'] || 'post' !== $target['kind'] || $target['type'] !== $saved['target']['type'] ) {
			return self::pcov_error( 'pcov_form_unavailable', 403 ); }
		$decision = $this->pcov_policy->pcov_decide(
			$current,
			null === $target['id'] ? 'pcov_content_create' : 'pcov_content_edit',
			$target,
			array(
				'form' => $saved,
				'mode' => 'draft',
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$data    = array(
			'form_id'       => $saved['form_id'],
			'form_revision' => $saved['revision'],
			'target'        => $target,
			'placement_key' => $placement,
		);
		$encoded = rawurlencode( (string) wp_json_encode( $data ) );
		$key     = $encoded . '.' . wp_create_nonce( 'pcov_form_context|' . hash( 'sha256', $encoded ) );
		return array(
			'url'         => add_query_arg( 'context_key', rawurlencode( $key ), rest_url( 'portalcove/v1/forms/' . $saved['form_id'] . '/' . $surface ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'context_key' => $key,
		);
	}

	/**
	 * Verifies sealed placement identity and reloads current native authority.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Authenticated native request.
	 * @param bool             $allow_changed_revision Optional. Permit current reauthorization after a confirmed save. Default false.
	 * @return array|\WP_Error Current internal facts or refusal.
	 */
	private function pcov_context( \WP_REST_Request $request, bool $allow_changed_revision = false ): array|\WP_Error {
		$query = $request->get_query_params();
		if ( array_diff( array_keys( $query ), array( 'context_key', 'post_id', 'form_revision', 'placement_key', '_locale', 'rest_route' ) ) || ! is_string( $query['context_key'] ?? null ) || strlen( $query['context_key'] ) > 8192 ) {
			return self::pcov_error( 'pcov_form_context', 403 ); }
		$at = strrpos( $query['context_key'], '.' );
		if ( false === $at ) {
			return self::pcov_error( 'pcov_form_context', 403 ); }
		$encoded = substr( $query['context_key'], 0, $at );
		if ( ! wp_verify_nonce( substr( $query['context_key'], $at + 1 ), 'pcov_form_context|' . hash( 'sha256', $encoded ) ) ) {
			return self::pcov_error( 'pcov_form_context', 403 ); }
		$data = Pcov_RequestJson::pcov_decode( rawurldecode( $encoded ) );
		if ( is_wp_error( $data ) || array_diff( array_keys( $data ), array( 'form_id', 'form_revision', 'target', 'placement_key' ) ) || ! is_int( $data['form_id'] ?? null ) || ! is_int( $data['form_revision'] ?? null ) || ! is_string( $data['placement_key'] ?? null ) || ! is_array( $data['target'] ?? null ) || rawurlencode( (string) wp_json_encode( $data ) ) !== $encoded ) {
			return self::pcov_error( 'pcov_form_context', 403 ); }
		$form_id = self::pcov_id( $request->get_url_params()['form_id'] ?? null );
		if ( is_wp_error( $form_id ) || $form_id !== $data['form_id'] ) {
			return self::pcov_error( 'pcov_form_context', 403 ); }
		$form = $this->pcov_forms->pcov_load( $form_id, $data['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$target = $data['target'];
		if ( 'enabled' !== $form['status'] || 'post' !== $form['target']['kind'] || array_diff( array_keys( $target ), array( 'kind', 'type', 'id', 'revision' ) ) || array_diff( array( 'kind', 'type', 'id', 'revision' ), array_keys( $target ) ) || 'post' !== $target['kind'] || $form['target']['type'] !== $target['type'] || ( null === $target['id'] && null !== $target['revision'] ) || ( null !== $target['id'] && ( ! is_int( $target['id'] ) || $target['id'] < 1 || ! is_int( $target['revision'] ) || $target['revision'] < 1 ) ) ) {
			return self::pcov_error( 'pcov_form_context', 403 ); }
		$original = $target;
		if ( null !== $target['id'] ) {
			$revision = $this->pcov_definitions->pcov_object_revision( 'post', $target['id'] );
			if ( is_wp_error( $revision ) ) {
				return $revision; }
			if ( ! $allow_changed_revision && $revision !== $target['revision'] ) {
				return self::pcov_error( 'pcov_revision_conflict', 409 ); }
			$target['revision'] = $revision;
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			null === $target['id'] ? 'pcov_content_create' : 'pcov_content_edit',
			$target,
			array(
				'form' => $form,
				'mode' => 'draft',
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		return array(
			'actor'           => $actor,
			'form'            => $form,
			'target'          => $target,
			'original_target' => $original,
			'placement'       => $data['placement_key'],
		);
	}

	/**
	 * Validates a finite typed body against its original server-issued context.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Authenticated native request.
	 * @param array            $current Current trusted form and original context.
	 * @param array            $extra Additional exact required body keys.
	 * @return array|\WP_Error Strict decoded body or refusal.
	 */
	private function pcov_body( \WP_REST_Request $request, array $current, array $extra ): array|\WP_Error {
		if ( ! $request->is_json_content_type() ) {
			return self::pcov_error( 'pcov_json_required', 415 ); }
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body; }
		$keys = array_merge( array( 'form_revision', 'post_id', 'expected_revision' ), $extra );
		if ( array_diff( array_keys( $body ), $keys ) || array_diff( $keys, array_keys( $body ) ) || $body['form_revision'] !== $current['form']['revision'] || $body['post_id'] !== $current['original_target']['id'] || $body['expected_revision'] !== $current['original_target']['revision'] || ( isset( $body['placement_key'] ) && $body['placement_key'] !== $current['placement'] ) ) {
			return self::pcov_error( 'pcov_form_context', 403 ); }
		return $body;
	}

	/**
	 * Parses one native route or query identifier without coercion or overflow.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate identifier.
	 * @return int|\WP_Error Positive safe integer or refusal.
	 */
	private static function pcov_id( mixed $value ): int|\WP_Error {
		if ( is_int( $value ) && $value > 0 && $value <= 9007199254740991 ) {
			return $value; }
		if ( is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]{0,15}$/D', $value ) && (float) $value <= 9007199254740991 ) {
			return (int) $value; }
		return self::pcov_error( 'pcov_invalid_request', 400 );
	}

	/**
	 * Prevents caching of member-specific progress or rendered authority hints.
	 *
	 * @since 0.1.0
	 * @param array|null $data Actual authorized result.
	 * @return \WP_REST_Response Private native response.
	 */
	private static function pcov_response( ?array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}

	/**
	 * Returns a bounded failure without sealed context or private data.
	 *
	 * @since 0.1.0
	 * @param string $code Stable domain code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe current form refusal.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'This form action could not be completed. Refresh the form before trying again.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
