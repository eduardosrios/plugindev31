<?php
/**
 * Explicit authenticated form submission transport.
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
 * Resolves trusted form targets before invoking the content service.
 *
 * @since 0.1.0
 */
final class Pcov_ContentRoutes {
	/**
	 * Current request authority issuer.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Saved form compiler.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressFormService
	 */
	private Pcov_WordPressFormService $pcov_forms;
	/**
	 * Current native revisions.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Shared current capability and saved restriction policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Native content commands.
	 *
	 * @since 0.1.0
	 * @var Pcov_WordPressContentService
	 */
	private Pcov_WordPressContentService $pcov_content;
	/**
	 * Actual final agreement recorder.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormRuntime
	 */
	private Pcov_FormRuntime $pcov_runtime;
	/**
	 * Constructs fixed server dependencies.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressActorResolver  $actors Request authority issuer.
	 * @param Pcov_WordPressFormService    $forms Saved form compiler.
	 * @param Pcov_DefinitionRepository    $definitions Native revision repository.
	 * @param Pcov_Policy                  $policy Current authorization.
	 * @param Pcov_WordPressContentService $content Native content commands.
	 * @param Pcov_FormRuntime             $runtime Actual successful-final agreement recorder.
	 */
	public function __construct( Pcov_WordPressActorResolver $actors, Pcov_WordPressFormService $forms, Pcov_DefinitionRepository $definitions, Pcov_Policy $policy, Pcov_WordPressContentService $content, Pcov_FormRuntime $runtime ) {
		$this->pcov_actors      = $actors;
		$this->pcov_forms       = $forms;
		$this->pcov_definitions = $definitions;
		$this->pcov_policy      = $policy;
		$this->pcov_content     = $content;
		$this->pcov_runtime     = $runtime;
	}
	/**
	 * Registers only the implemented content submission routes.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		register_rest_route(
			'portalcove/v1',
			'/forms/(?P<form_id>[1-9][0-9]*)/submission-ticket',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'pcov_ticket' ),
				'permission_callback' => array( $this, 'pcov_authenticated' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/forms/(?P<form_id>[1-9][0-9]*)/submissions',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'pcov_submit' ),
				'permission_callback' => array( $this, 'pcov_authenticated' ),
			)
		);
	}
	/**
	 * Requires the current cookie session and native REST nonce.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current native REST request.
	 * @return bool|\WP_Error True or an authentication refusal.
	 */
	public function pcov_authenticated( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return self::pcov_error( 'pcov_auth_required', __( 'Sign in before continuing.', 'portalcove' ), 401 );
		}
		if ( ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_invalid_nonce', __( 'Refresh the page before continuing.', 'portalcove' ), 403 );
		}
		return true;
	}
	/**
	 * Issues a session-bound operation reference after current form authorization.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current authorized request.
	 * @return \WP_REST_Response|\WP_Error Submission reference or refusal.
	 */
	public function pcov_ticket( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$form_id = self::pcov_id( $request->get_url_params()['form_id'] ?? null );
		$params  = $request->get_query_params();
		if ( is_wp_error( $form_id ) || array_diff( array_keys( $params ), array( 'post_id', 'mode', '_locale', 'rest_route' ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', __( 'Choose a valid form and content item.', 'portalcove' ), 400 );
		}
		$post_id = null;
		if ( isset( $params['post_id'] ) ) {
			$post_id = self::pcov_id( $params['post_id'] );
			if ( is_wp_error( $post_id ) ) {
				return $post_id;}
		}
		$mode = $params['mode'] ?? 'final';
		if ( ! in_array( $mode, array( 'draft', 'final' ), true ) ) {
			return self::pcov_error( 'pcov_invalid_request', __( 'Choose a valid submission action.', 'portalcove' ), 400 );
		}
		$form = $this->pcov_forms->pcov_load( $form_id );
		if ( is_wp_error( $form ) ) {
			return $form;}
		if ( 'enabled' !== $form['status'] || 'post' !== $form['target']['kind'] ) {
			return self::pcov_error( 'pcov_form_unavailable', __( 'This content form is unavailable.', 'portalcove' ), 403 );
		}
		$revision = null === $post_id ? null : $this->pcov_definitions->pcov_object_revision( 'post', $post_id );
		if ( is_wp_error( $revision ) ) {
			return $revision;}
		$target = array(
			'kind'     => 'post',
			'type'     => $form['target']['type'],
			'id'       => $post_id,
			'revision' => $revision,
		);
		$actor  = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			null === $post_id ? 'pcov_content_create' : 'pcov_content_edit',
			$target,
			array(
				'form' => $form,
				'mode' => $mode,
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;}
		$ticket                    = array(
			'form_id'           => $form_id,
			'form_revision'     => $form['revision'],
			'post_id'           => $post_id,
			'expected_revision' => $revision,
			'mode'              => $mode,
			'operation_id'      => wp_generate_uuid4(),
		);
		$ticket['operation_nonce'] = wp_create_nonce( self::pcov_nonce_action( $ticket ) );
		return self::pcov_response( $ticket );
	}
	/**
	 * Accepts typed field input without accepting posted authority or schema.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current authorized JSON request.
	 * @return \WP_REST_Response|\WP_Error Durable result or safe refusal.
	 */
	public function pcov_submit( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! $request->is_json_content_type() ) {
			return self::pcov_error( 'pcov_json_required', __( 'Send the form as JSON.', 'portalcove' ), 415 );
		}
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body;}
		$keys = array( 'form_revision', 'post_id', 'expected_revision', 'mode', 'operation_id', 'operation_nonce', 'input' );
		if ( array_diff( array_keys( $body ), $keys ) || array_diff( $keys, array_keys( $body ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', __( 'The submitted form request is invalid.', 'portalcove' ), 400 );
		}
		$form_id = self::pcov_id( $request->get_url_params()['form_id'] ?? null );
		if ( is_wp_error( $form_id ) ) {
			return $form_id;}
		if ( ! is_int( $body['form_revision'] ) || $body['form_revision'] < 1 || $body['form_revision'] > 9007199254740991 || ! in_array( $body['mode'], array( 'draft', 'final' ), true ) || ! is_string( $body['operation_id'] ) || 1 !== preg_match( '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $body['operation_id'] ) || ! is_string( $body['operation_nonce'] ) || ! is_array( $body['input'] ) ) {
			return self::pcov_error( 'pcov_invalid_request', __( 'The submitted form request is invalid.', 'portalcove' ), 400 );
		}
		if ( ( null === $body['post_id'] && null !== $body['expected_revision'] ) || ( null !== $body['post_id'] && ( ! is_int( $body['post_id'] ) || $body['post_id'] < 1 || $body['post_id'] > 9007199254740991 || ! is_int( $body['expected_revision'] ) || $body['expected_revision'] < 1 || $body['expected_revision'] > 9007199254740991 ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', __( 'The content reference is invalid.', 'portalcove' ), 400 );
		}
		$ticket            = $body;
		$ticket['form_id'] = $form_id;
		if ( ! wp_verify_nonce( $body['operation_nonce'], self::pcov_nonce_action( $ticket ) ) ) {
			return self::pcov_error( 'pcov_invalid_operation', __( 'Refresh the form before submitting.', 'portalcove' ), 403 );
		}
		$form = $this->pcov_forms->pcov_load( $form_id, $body['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form;}
		if ( 'post' !== $form['target']['kind'] ) {
			return self::pcov_error( 'pcov_form_unavailable', __( 'This content form is unavailable.', 'portalcove' ), 403 );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor;}
		$target = array(
			'kind'     => 'post',
			'type'     => $form['target']['type'],
			'id'       => $body['post_id'],
			'revision' => $body['expected_revision'],
		);
		$result = $this->pcov_content->pcov_submit(
			$actor,
			$form_id,
			$target,
			$body['input'],
			array(
				'form_revision'     => $body['form_revision'],
				'expected_revision' => $body['expected_revision'],
				'operation_id'      => $body['operation_id'],
				'mode'              => $body['mode'],
			)
		);
		if ( ! is_wp_error( $result ) && 'final' === $body['mode'] ) {
			$agreement = $this->pcov_runtime->pcov_record_agreements( $actor, $form_id, $body['form_revision'], $body['input'], $result );
			if ( is_wp_error( $agreement ) ) {
				return $agreement; }
		}
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}
	/**
	 * Parses a positive identifier without overflow or coercion.
	 *
	 * @since 0.1.0
	 * @param mixed $value Route or query scalar.
	 * @return int|\WP_Error Positive JSON-safe integer or refusal.
	 */
	private static function pcov_id( mixed $value ): int|\WP_Error {
		if ( is_int( $value ) && $value > 0 && $value <= 9007199254740991 ) {
			return $value;}
		if ( is_string( $value ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $value ) && (float) $value <= 9007199254740991 ) {
			return (int) $value;}
		return self::pcov_error( 'pcov_invalid_request', __( 'Choose a valid form and content item.', 'portalcove' ), 400 );
	}
	/**
	 * Binds one operation to the current native nonce session and exact target.
	 *
	 * @since 0.1.0
	 * @param array $ticket Validated fixed operation reference.
	 * @return string Exact native nonce action.
	 */
	private static function pcov_nonce_action( array $ticket ): string {
		return implode( '|', array( 'pcov_content_submit', $ticket['operation_id'], (string) $ticket['form_id'], (string) $ticket['form_revision'], null === $ticket['post_id'] ? 'new' : (string) $ticket['post_id'], null === $ticket['expected_revision'] ? 'new' : (string) $ticket['expected_revision'], $ticket['mode'] ) );
	}
	/**
	 * Prevents browser or shared caching of user-specific operation data.
	 *
	 * @since 0.1.0
	 * @param array $data Authorized response data.
	 * @return \WP_REST_Response Private response.
	 */
	private static function pcov_response( array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}
	/**
	 * Returns a safe domain error using the shared public shape.
	 *
	 * @since 0.1.0
	 * @param string $code Stable error code.
	 * @param string $message Safe translatable customer message.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe refusal.
	 */
	private static function pcov_error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
				'retry_after'  => null,
			)
		);
	}
}
