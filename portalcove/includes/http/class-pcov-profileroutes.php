<?php
/**
 * Finite authenticated profile commands and private scoped user exports.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Finite authenticated profile commands and private scoped user exports.
 *
 * @since 0.1.0
 */
final class Pcov_ProfileRoutes {
	/**
	 * Actual current profile composition.
	 *
	 * @var Pcov_ProfileModule
	 */
	private Pcov_ProfileModule $pcov_module;
	/**
	 * Shared current actor resolver.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Current saved forms.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Current logical revisions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Exact current authorized CSV response.
	 *
	 * @var ?array
	 */
	private ?array $pcov_csv;
	/**
	 * Binds current services without registering alternate authorities.
	 *
	 * @since 0.1.0
	 * @param Pcov_ProfileModule        $module Actual profile composition.
	 * @param Pcov_ActorResolver        $actors Current actors.
	 * @param Pcov_FormService          $forms Current compiler.
	 * @param Pcov_DefinitionRepository $definitions Current revisions.
	 * @return void
	 */
	public function __construct( Pcov_ProfileModule $module, Pcov_ActorResolver $actors, Pcov_FormService $forms, Pcov_DefinitionRepository $definitions ) {
		$this->pcov_module      = $module;
		$this->pcov_actors      = $actors;
		$this->pcov_forms       = $forms;
		$this->pcov_definitions = $definitions;
		$this->pcov_csv         = null;
	}
	/**
	 * Registers only fixed profile routes and exact private CSV serving.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_register(): void {
		add_action( 'rest_api_init', array( $this, 'pcov_routes' ) );
		add_filter( 'rest_pre_serve_request', array( $this, 'pcov_serve' ), 10, 3 );
	}
	/**
	 * Registers each finite route with current native authentication.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_routes(): void {
		foreach ( array( '/profiles/forms/(?P<form_id>[1-9][0-9]*)', '/profiles/native/(?P<native_user>[1-9][0-9]*)/forms/(?P<form_id>[1-9][0-9]*)' ) as $prefix ) {
			register_rest_route(
				'portalcove/v1',
				$prefix . '/submission-ticket',
				array(
					'methods'             => 'GET',
					'permission_callback' => array( $this, 'pcov_authenticated' ),
					'callback'            => array( $this, 'pcov_ticket' ),
				)
			);
			register_rest_route(
				'portalcove/v1',
				$prefix . '/submissions',
				array(
					'methods'             => 'POST',
					'permission_callback' => array( $this, 'pcov_authenticated' ),
					'callback'            => array( $this, 'pcov_submit' ),
				)
			);
		}
		register_rest_route(
			'portalcove/v1',
			'/profiles/users',
			array(
				'methods'             => 'GET',
				'permission_callback' => array( $this, 'pcov_authenticated' ),
				'callback'            => array( $this, 'pcov_list' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/profiles/users/(?P<user_id>[1-9][0-9]*)/role',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'pcov_authenticated' ),
				'callback'            => array( $this, 'pcov_role' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/profiles/users/export',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'pcov_authenticated' ),
				'callback'            => array( $this, 'pcov_export' ),
			)
		);
		register_rest_route(
			'portalcove/v1',
			'/profiles/password',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'pcov_authenticated' ),
				'callback'            => array( $this, 'pcov_password' ),
			)
		);
	}
	/**
	 * Requires the actual authenticated native session and REST nonce.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current request.
	 * @return true|\WP_Error Current authentication result.
	 */
	public function pcov_authenticated( \WP_REST_Request $request ): true|\WP_Error {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( '' === $nonce ) {
			$nonce = $request->get_param( '_wpnonce' ); }
		return is_string( $nonce ) && is_user_logged_in() && wp_validate_auth_cookie( '', 'logged_in' ) === get_current_user_id() && false !== wp_verify_nonce( $nonce, 'wp_rest' ) ? true : Pcov_Profile::pcov_error( 'pcov_auth_required', 401 );
	}
	/**
	 * Returns same-origin fixed form endpoints.
	 *
	 * @since 0.1.0
	 * @param array       $form Current form.
	 * @param array       $target Actual target.
	 * @param array       $native_context Trusted optional native context.
	 * @param string|null $role Actual authorized creation role.
	 * @return array Current runtime transport.
	 */
	public function pcov_transport( array $form, array $target, array $native_context = array(), ?string $role = null ): array {
		$base  = 'portalcove/v1/profiles/' . ( array() === $native_context ? '' : 'native/' . $target['id'] . '/' ) . 'forms/' . $form['form_id'];
		$query = array();
		if ( array() !== $native_context ) {
			$query['native_nonce'] = $native_context['native_profile_nonce']; }
		if ( null !== $role ) {
			$query['role'] = $role; }
		return array(
			'ticket_url' => add_query_arg( $query, rest_url( $base . '/submission-ticket' ) ),
			'submit_url' => add_query_arg( $query, rest_url( $base . '/submissions' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
		);
	}
	/**
	 * Binds an opaque session ticket to one exact current command tuple.
	 *
	 * @since 0.1.0
	 * @param string     $operation Fixed operation.
	 * @param array|null $form Current form or null for export.
	 * @param array      $target Exact native target.
	 * @return string Current opaque action ticket.
	 */
	public function pcov_action_ticket( string $operation, ?array $form, array $target ): string {
		$id      = wp_generate_uuid4();
		$context = array(
			'operation_id'      => $id,
			'operation'         => $operation,
			'form_id'           => $form['form_id'] ?? null,
			'form_revision'     => $form['revision'] ?? null,
			'target_id'         => $target['id'],
			'expected_revision' => $target['revision'],
		);
		return $id . '.' . wp_create_nonce( $this->pcov_nonce_action( $context ) );
	}
	/**
	 * Computes a fixed nonce action without sensitive input values.
	 *
	 * @since 0.1.0
	 * @param array $context Exact current command facts.
	 * @return string Session nonce action.
	 */
	private function pcov_nonce_action( array $context ): string {
		return implode( '|', array( 'pcov_profile_command', $context['operation_id'], $context['operation'], $context['form_id'] ?? 'none', $context['form_revision'] ?? 'none', $context['target_id'] ?? 'new', $context['expected_revision'] ?? 'new', $context['native_profile'] ?? 'frontend' ) );
	}
	/**
	 * Checks the actual route ticket and native profile nonce.
	 *
	 * @since 0.1.0
	 * @param array            $context Current command facts.
	 * @param \WP_REST_Request $request Actual current request.
	 * @return bool Whether exact entry proof remains current.
	 */
	public function pcov_verify_context( array $context, \WP_REST_Request $request ): bool {
		if ( ! is_string( $context['operation_nonce'] ?? null ) || false === wp_verify_nonce( $context['operation_nonce'], $this->pcov_nonce_action( $context ) ) ) {
			return false; }
		if ( isset( $context['native_profile'] ) ) {
			$id = $context['native_profile'];
			return is_int( $id ) && $id > 0 && $id === $context['target_id'] && (int) $request->get_param( 'native_user' ) === $id && is_string( $context['native_profile_nonce'] ?? null ) && user_can( get_current_user_id(), 'edit_user', $id ) && false !== wp_verify_nonce( $context['native_profile_nonce'], 'update-user_' . $id );
		}
		return null === $request->get_param( 'native_user' );
	}
	/**
	 * Issues a current authorized single-purpose submission ticket.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current authenticated request.
	 * @return \WP_REST_Response|\WP_Error Current ticket or refusal.
	 */
	public function pcov_ticket( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$selected = $this->pcov_select( $request, null );
		if ( is_wp_error( $selected ) ) {
			return $selected; }
		list( $actor, $form, $target, $context ) = $selected;
		$allowed                                 = $this->pcov_module->pcov_profiles()->pcov_authorize( $actor, $context['operation'], $target, $context, $form );
		if ( is_wp_error( $allowed ) ) {
			return $allowed; }
		$context['operation_id'] = wp_generate_uuid4();
		return self::pcov_response(
			array(
				'form_id'           => $form['form_id'],
				'form_revision'     => $form['revision'],
				'post_id'           => $target['id'],
				'expected_revision' => $target['revision'],
				'mode'              => 'final',
				'operation_id'      => $context['operation_id'],
				'operation_nonce'   => wp_create_nonce( $this->pcov_nonce_action( $context ) ),
			)
		);
	}
	/**
	 * Revalidates one finite typed submission before the actual domain command.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual request.
	 * @return \WP_REST_Response|\WP_Error Observed current command result.
	 */
	public function pcov_submit( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = $this->pcov_body( $request, array( 'form_revision', 'post_id', 'expected_revision', 'mode', 'operation_id', 'operation_nonce', 'input' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		if ( 'final' !== $body['mode'] || ! is_array( $body['input'] ) || array_diff( array_keys( $body['input'] ), array( 'values', 'clear_fields' ) ) || ! is_array( $body['input']['values'] ?? null ) || ! is_array( $body['input']['clear_fields'] ?? null ) || ! array_is_list( $body['input']['clear_fields'] ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
		$selected = $this->pcov_select( $request, $body );
		if ( is_wp_error( $selected ) ) {
			return $selected; }
		list( $actor, $form, $target, $context ) = $selected;
		$context                                 = $this->pcov_module->pcov_entry( $actor, $context, $request );
		if ( is_wp_error( $context ) ) {
			return $context; }
		if ( isset( $context['native_profile'] ) ) {
			$result = $this->pcov_module->pcov_profiles()->pcov_update_backend( $actor, $form, $target, $body['input'], $context ); } elseif ( null === $target['id'] ) {
				$result = $this->pcov_module->pcov_users()->pcov_create_user( $actor, $form, $body['input'], $context ); } elseif ( $actor['user_id'] === $target['id'] ) {
				$result = $this->pcov_module->pcov_profiles()->pcov_update_profile( $actor, $form, $target, $body['input'], $context ); } else {
					$result = $this->pcov_module->pcov_users()->pcov_edit_user( $actor, $form, $target, $body['input'], $context ); }
				return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}
	/**
	 * Resolves saved role mapping and actual user revisions from finite request data.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual current request.
	 * @param array|null       $body Verified finite submission body or null for a ticket.
	 * @return array|\WP_Error Actor, form, target and current command facts.
	 */
	private function pcov_select( \WP_REST_Request $request, ?array $body ): array|\WP_Error {
		$authenticated = $this->pcov_authenticated( $request );
		if ( is_wp_error( $authenticated ) ) {
			return $authenticated; }
		$query = $request->get_query_params();
		if ( isset( $query['rest_route'] ) && $query['rest_route'] === $request->get_route() ) {
			unset( $query['rest_route'] ); }
		if ( array_diff( array_keys( $query ), array( 'post_id', 'mode', 'role', 'native_nonce', '_locale' ) ) || ( isset( $query['mode'] ) && 'final' !== $query['mode'] ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$form_id = self::pcov_id( $request->get_param( 'form_id' ) );
		if ( null === $form_id ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
		$native_id = $request->get_param( 'native_user' );
		$role      = $query['role'] ?? null;
		$id        = null === $body ? ( isset( $query['post_id'] ) ? self::pcov_id( $query['post_id'] ) : null ) : $body['post_id'];
		if ( null !== $native_id ) {
			$native_id = self::pcov_id( $native_id );
			if ( null === $native_id || ( null !== $id && $native_id !== $id ) || null !== $role ) {
				return Pcov_Profile::pcov_error();
			} $id = $native_id; }
		if ( ( null !== $id && ( ! is_int( $id ) || $id < 1 ) ) || ( isset( $query['post_id'] ) && null === self::pcov_id( $query['post_id'] ) ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
		if ( null === $id ) {
			if ( ! is_string( $role ) || ! user_can( $actor['user_id'], 'create_users' ) ) {
				return Pcov_Profile::pcov_error(); }
			$ceiling = $this->pcov_module->pcov_profiles()->pcov_delegation( $actor, null, $role );
			if ( is_wp_error( $ceiling ) ) {
				return $ceiling; }
			$form     = $this->pcov_module->pcov_profiles()->pcov_form_for_roles( array( $role ) );
			$revision = null;
		} else {
			if ( null !== $role ) {
				return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
			$user = get_userdata( $id );
			if ( ! $user instanceof \WP_User ) {
				return Pcov_Profile::pcov_error( 'pcov_profile_target', 404 ); }
			$form     = $this->pcov_module->pcov_profiles()->pcov_form_for_roles( $user->roles );
			$revision = $this->pcov_definitions->pcov_object_revision( 'user', $id );
			if ( is_wp_error( $revision ) ) {
				return $revision; }
		}
		if ( is_wp_error( $form ) ) {
			return $form; }
		if ( $form_id !== $form['form_id'] || ( null !== $body && ( $body['form_revision'] !== $form['revision'] || ( null === $id ? null !== $body['expected_revision'] : ( ! is_int( $body['expected_revision'] ) || $body['expected_revision'] < 1 || $body['expected_revision'] > 9007199254740991 ) ) || ! is_string( $body['operation_id'] ) || ! wp_is_uuid( $body['operation_id'], 4 ) || ! is_string( $body['operation_nonce'] ) || strlen( $body['operation_nonce'] ) > 32 ) ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_conflict', 409 ); }
		// Preserve the original ticket-bound revision; the domain arbitrates current, stale and completed commands.
		$revision = null === $body ? $revision : $body['expected_revision'];
		$target   = array(
			'kind'     => 'user',
			'type'     => 'user',
			'id'       => $id,
			'revision' => $revision,
		);
		$context  = array(
			'operation'         => null === $id ? 'pcov_user_create' : ( $id === $actor['user_id'] ? 'pcov_profile_edit' : 'pcov_user_edit' ),
			'form_id'           => $form['form_id'],
			'form_revision'     => $form['revision'],
			'target_id'         => $id,
			'expected_revision' => $revision,
			'mode'              => 'final',
		);
		if ( null !== $role ) {
			$context['assigned_role'] = $role; }
		if ( null !== $native_id ) {
			$nonce = $query['native_nonce'] ?? null;
			if ( ! is_string( $nonce ) || ! user_can( $actor['user_id'], 'edit_user', $native_id ) || ! wp_verify_nonce( $nonce, 'update-user_' . $native_id ) ) {
				return Pcov_Profile::pcov_error(); }
			$context['native_profile']       = $native_id;
			$context['native_profile_nonce'] = $nonce;
		} elseif ( isset( $query['native_nonce'] ) ) {
			return Pcov_Profile::pcov_error(); }
		if ( null !== $body ) {
			$context['operation_id']    = $body['operation_id'];
			$context['operation_nonce'] = $body['operation_nonce']; }
		return array( $actor, $form, $target, $context );
	}
	/**
	 * Parses one exact JSON object without browser-selected authority fields.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current request.
	 * @param array            $keys Exact body keys.
	 * @return array|\WP_Error Current finite body.
	 */
	private function pcov_body( \WP_REST_Request $request, array $keys ): array|\WP_Error {
		$auth = $this->pcov_authenticated( $request );
		if ( is_wp_error( $auth ) ) {
			return $auth; }
		if ( ! $request->is_json_content_type() || strlen( $request->get_body() ) > 2097152 ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		return is_wp_error( $body ) ? $body : ( array_diff( $keys, array_keys( $body ) ) || array_diff( array_keys( $body ), $keys ) ? Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ) : $body );
	}
	/**
	 * Returns a current scoped page with accurate domain totals.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current authenticated request.
	 * @return \WP_REST_Response|\WP_Error Current authorized page.
	 */
	public function pcov_list( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$auth = $this->pcov_authenticated( $request );
		if ( is_wp_error( $auth ) ) {
			return $auth; }
		$actor = $this->pcov_actors->pcov_current_user();
		$query = $this->pcov_query( $request );
		if ( is_wp_error( $actor ) || is_wp_error( $query ) ) {
			return is_wp_error( $actor ) ? $actor : $query; }
		$result = $this->pcov_module->pcov_users()->pcov_users( $actor, $query, array() );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}
	/**
	 * Converts only finite list query names and native integer values.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current request.
	 * @return array|\WP_Error Bounded domain query.
	 */
	private function pcov_query( \WP_REST_Request $request ): array|\WP_Error {
		$query = $request->get_query_params();
		if ( isset( $query['rest_route'] ) && $query['rest_route'] === $request->get_route() ) {
			unset( $query['rest_route'] ); }
		if ( array_diff( array_keys( $query ), array( 'page', 'per_page', 'search', 'role', 'orderby', 'order', 'ticket', '_locale' ) ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
		unset( $query['ticket'], $query['_locale'] );
		foreach ( array( 'page', 'per_page' ) as $key ) {
			if ( isset( $query[ $key ] ) ) {
				$query[ $key ] = self::pcov_id( $query[ $key ] );
				if ( null === $query[ $key ] ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
			}
		}
		return $query;
	}
	/**
	 * Applies a fresh delegated role ceiling through the actual user edit service.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual request.
	 * @return \WP_REST_Response|\WP_Error Observed role result.
	 */
	public function pcov_role( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = $this->pcov_body( $request, array( 'ticket', 'role', 'form_id', 'form_revision', 'expected_revision' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		$id = self::pcov_id( $request->get_param( 'user_id' ) );
		if ( null === $id || ! is_string( $body['role'] ) || ! is_string( $body['ticket'] ) || 1 !== substr_count( $body['ticket'], '.' ) || ! is_int( $body['form_id'] ) || ! is_int( $body['form_revision'] ) || ! is_int( $body['expected_revision'] ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
		list( $operation_id, $nonce ) = explode( '.', $body['ticket'], 2 );
		$actor                        = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$target = array(
			'kind'     => 'user',
			'type'     => 'user',
			'id'       => $id,
			'revision' => $body['expected_revision'],
		);
		$form   = $this->pcov_forms->pcov_load( $body['form_id'], $body['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form; }
		$context = array(
			'operation_id'      => $operation_id,
			'operation_nonce'   => $nonce,
			'operation'         => 'pcov_user_edit',
			'form_id'           => $form['form_id'],
			'form_revision'     => $form['revision'],
			'target_id'         => $id,
			'expected_revision' => $target['revision'],
			'assigned_role'     => $body['role'],
			'mode'              => 'final',
		);
		$context = $this->pcov_module->pcov_entry( $actor, $context, $request );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$result = $this->pcov_module->pcov_users()->pcov_edit_user(
			$actor,
			$form,
			$target,
			array(
				'values'       => array(),
				'clear_fields' => array(),
			),
			$context
		);
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}
	/**
	 * Exports only the current finite authorized user collection as CSV.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual authenticated request.
	 * @return \WP_REST_Response|\WP_Error Exact private CSV response.
	 */
	public function pcov_export( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$auth = $this->pcov_authenticated( $request );
		if ( is_wp_error( $auth ) ) {
			return $auth; }
		$body = $request->get_body_params();
		if ( $request->is_json_content_type() ) {
			$body = Pcov_RequestJson::pcov_decode( $request->get_body() ); }
		if ( is_wp_error( $body ) || ! is_array( $body ) || array_diff( array_keys( $body ), array( 'ticket', 'page', 'per_page', 'search', 'role', 'orderby', 'order' ) ) || ! is_string( $body['ticket'] ?? null ) || 1 !== substr_count( $body['ticket'], '.' ) ) {
			return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
		list( $operation_id, $nonce ) = explode( '.', $body['ticket'], 2 );
		$actor                        = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$context = array(
			'operation_id'      => $operation_id,
			'operation_nonce'   => $nonce,
			'operation'         => 'pcov_user_export',
			'form_id'           => null,
			'form_revision'     => null,
			'target_id'         => null,
			'expected_revision' => null,
		);
		$context = $this->pcov_module->pcov_entry( $actor, $context, $request );
		if ( is_wp_error( $context ) ) {
			return $context; }
		unset( $body['ticket'] );
		foreach ( array( 'page', 'per_page' ) as $key ) {
			if ( isset( $body[ $key ] ) ) {
				$body[ $key ] = self::pcov_id( $body[ $key ] );
				if ( null === $body[ $key ] ) {
					return Pcov_Profile::pcov_error( 'pcov_profile_input', 400 ); }
			}
		}
		$result = $this->pcov_module->pcov_users()->pcov_export( $actor, $body, $context );
		if ( is_wp_error( $result ) ) {
			return $result; }
		$response = self::pcov_response( null );
		$response->header( 'Content-Type', 'text/csv; charset=UTF-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="portalcove-users.csv"' );
		$response->header( 'Content-Length', (string) strlen( $result['body'] ) );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		$this->pcov_csv = array(
			'request'  => $request,
			'response' => $response,
			'body'     => $result['body'],
		);
		return $response;
	}
	/**
	 * Serves only the exact current authorized CSV response bytes.
	 *
	 * @since 0.1.0
	 * @param bool              $served Existing serving state.
	 * @param \WP_HTTP_Response $result Exact response.
	 * @param \WP_REST_Request  $request Exact current request.
	 * @return bool Whether this private response was served.
	 */
	public function pcov_serve( bool $served, \WP_HTTP_Response $result, \WP_REST_Request $request ): bool {
		if ( null === $this->pcov_csv || $this->pcov_csv['request'] !== $request || $this->pcov_csv['response'] !== $result ) {
			return $served; }
		$body           = $this->pcov_csv['body'];
		$this->pcov_csv = null;
		if ( $served || 'HEAD' === $request->get_method() ) {
			return true; }
		$output = fopen( 'php://output', 'wb' );
		if ( false === $output ) {
			return true; }
		try {
			$offset = 0;
			$length = strlen( $body );
			while ( $offset < $length ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writes only the exact authorized private CSV to this response-owned php://output handle and checks partial writes.
				$written = fwrite( $output, substr( $body, $offset, 65536 ) );
				if ( false === $written || 0 === $written ) {
					return true; }
				$offset += $written;
			}
		} finally {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Releases only this exact response-owned php://output handle on every path.
			fclose( $output );
		}
		return true;
	}
	/**
	 * Delegates ephemeral password input to the actual shared account guard.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual authenticated request.
	 * @return \WP_REST_Response|\WP_Error Actual C15 result.
	 */
	public function pcov_password( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$body = $this->pcov_body( $request, array( 'current_password', 'new_password', 'confirm_password' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$result = $this->pcov_module->pcov_change_password( $actor, $body, $request );
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}
	/**
	 * Parses a canonical positive native identifier without coercing arrays or floats.
	 *
	 * @since 0.1.0
	 * @param mixed $value Current request value.
	 * @return int|null Positive identifier or invalid.
	 */
	private static function pcov_id( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value > 0 && $value <= 9007199254740991 ? $value : null; }
		return is_string( $value ) && preg_match( '/^[1-9][0-9]{0,15}$/D', $value ) && (float) $value <= 9007199254740991 && (string) (int) $value === $value ? (int) $value : null;
	}
	/**
	 * Builds a private noncacheable response.
	 *
	 * @since 0.1.0
	 * @param mixed $data Authorized response body.
	 * @return \WP_REST_Response Private response.
	 */
	private static function pcov_response( mixed $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Vary', 'Cookie' );
		return $response;
	}
}
