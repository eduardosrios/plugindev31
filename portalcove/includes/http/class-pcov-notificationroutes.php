<?php
/**
 * Finite authenticated notification configuration and delivery routes.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Resolves current owner authority before calling concrete notification services.
 *
 * @since 0.1.0
 */
final class Pcov_NotificationRoutes {
	/**
	 * Actual composed notification services.
	 *
	 * @var Pcov_NotificationModule
	 */
	private Pcov_NotificationModule $pcov_module;
	/**
	 * Shared native authority issuer.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current owner and saved-access policy.
	 *
	 * @var Pcov_WordPressPolicy
	 */
	private Pcov_WordPressPolicy $pcov_policy;
	/**
	 * Supplies the actual finite module and shared current authority.
	 *
	 * @since 0.1.0
	 * @param Pcov_NotificationModule     $module Actual composed services.
	 * @param Pcov_WordPressActorResolver $actors Native request issuer.
	 * @param Pcov_WordPressPolicy        $policy Current authorization.
	 */
	public function __construct( Pcov_NotificationModule $module, Pcov_WordPressActorResolver $actors, Pcov_WordPressPolicy $policy ) {
		$this->pcov_module = $module;
		$this->pcov_actors = $actors;
		$this->pcov_policy = $policy; }
	/**
	 * Registers finite owner configuration, tests and delivery management only.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		$routes = array(
			'notifications/config'           => array( 'GET', 'pcov_configuration' ),
			'notification-templates'         => array( 'POST', 'pcov_template' ),
			'notification-routing'           => array( 'POST', 'pcov_routing' ),
			'notifications/transport'        => array( 'POST', 'pcov_transport' ),
			'notifications/test'             => array( 'POST', 'pcov_test' ),
			'notifications/queue'            => array( 'POST', 'pcov_queue' ),
			'notifications/delivery'         => array( 'GET', 'pcov_delivery' ),
			'notifications/delivery/ticket'  => array( 'POST', 'pcov_ticket' ),
			'notifications/delivery/actions' => array( 'POST', 'pcov_actions' ),
		);
		foreach ( $routes as $path => $route ) {
			register_rest_route(
				'portalcove/v1',
				'/' . $path,
				array(
					'methods'             => $route[0],
					'callback'            => array( $this, $route[1] ),
					'permission_callback' => array( $this, 'pcov_authenticated' ),
				)
			); }
	}
	/**
	 * Requires the actual native cookie, REST nonce and current configured owner.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current native request.
	 * @return true|\WP_Error Actual browser authentication and owner policy.
	 */
	public function pcov_authenticated( \WP_REST_Request $request ): true|\WP_Error {
		$id = get_current_user_id();
		if ( $id < 1 || wp_validate_auth_cookie( '', 'logged_in' ) !== $id || ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_auth_required', 401 ); }
		$actor = $this->pcov_owner();
		return is_wp_error( $actor ) ? $actor : true;
	}
	/**
	 * Returns current masked settings and actual protected template catalogs.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current owner request.
	 * @return \WP_REST_Response|\WP_Error Current configuration or safe refusal.
	 */
	public function pcov_configuration( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_owner();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$query = $request->get_query_params();
		if ( array_diff( array_keys( $query ), array( 'template_id', '_locale', 'rest_route' ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 ); }
		$settings  = $this->pcov_module->pcov_settings();
		$templates = $this->pcov_module->pcov_catalog( $actor, 'notification_template' );
		$forms     = $this->pcov_module->pcov_catalog( $actor, 'form' );
		foreach ( array( $settings, $templates, $forms ) as $result ) {
			if ( is_wp_error( $result ) ) {
				return $result; }
		}
		$selected = null;
		if ( isset( $query['template_id'] ) ) {
			$id = self::pcov_integer( $query['template_id'], 1 );
			if ( is_wp_error( $id ) ) {
				return $id; }
			foreach ( $templates as $template ) {
				if ( $template['id'] === $id ) {
					$selected = $template;
					break; }
			}
			if ( null === $selected ) {
				return self::pcov_error( 'pcov_not_found', 404 ); }
		}
		$target  = self::pcov_settings_target( $settings['revision'] );
		$context = $this->pcov_module->pcov_context( $actor, 'pcov_settings_save', $target, array() );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$transport = $this->pcov_module->pcov_mail()->pcov_view( $actor, $context );
		$queue     = $this->pcov_module->pcov_queue()->pcov_settings( $actor, $context );
		foreach ( array( $transport, $queue ) as $result ) {
			if ( is_wp_error( $result ) ) {
				return $result; }
		}
		return self::pcov_response(
			array(
				'settings'  => $settings,
				'templates' => $templates,
				'forms'     => $forms,
				'template'  => $selected,
				'transport' => $transport,
				'queue'     => $queue,
			)
		);
	}
	/**
	 * Saves a validated real template with exact current revision and references.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current owner JSON request.
	 * @return \WP_REST_Response|\WP_Error Saved definition or CAS/dependency refusal.
	 */
	public function pcov_template( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_owner();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$body = self::pcov_body( $request, array( 'definition', 'expected_revision' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		$draft = $body['definition'];
		if ( ! is_array( $draft ) || ! is_array( $draft['payload'] ?? null ) || ! array_key_exists( 'revision', $draft ) || $draft['revision'] !== $body['expected_revision'] || ( null !== $body['expected_revision'] && ( ! is_int( $body['expected_revision'] ) || $body['expected_revision'] < 1 ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 ); }
		$payload = $this->pcov_module->pcov_templates()->pcov_validate( $draft['payload'] );
		if ( is_wp_error( $payload ) ) {
			return $payload; }
		$dependencies = $this->pcov_module->pcov_template_dependencies( $actor, $payload );
		if ( is_wp_error( $dependencies ) ) {
			return $dependencies; }
		$target  = array(
			'kind'     => 'definition',
			'type'     => 'notification_template',
			'id'       => $draft['id'] ?? null,
			'revision' => $draft['revision'],
		);
		$context = $this->pcov_module->pcov_context( $actor, 'pcov_definition_save', $target, array() );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$saved = $this->pcov_module->pcov_templates()->pcov_save( $actor, $draft, $context );
		return is_wp_error( $saved ) ? $saved : self::pcov_response( array( 'definition' => $saved ) );
	}
	/**
	 * Saves the finite routing patch while preserving unrelated settings and secrets.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Owner JSON request.
	 * @return \WP_REST_Response|\WP_Error Saved masked snapshot or actual conflict.
	 */
	public function pcov_routing( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_owner();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$body = self::pcov_body( $request, array( 'patch', 'expected_revision' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		if ( ! is_array( $body['patch'] ) || ! is_int( $body['expected_revision'] ) || $body['expected_revision'] < 0 ) {
			return self::pcov_error( 'pcov_invalid_request', 400 ); }
		$context = $this->pcov_module->pcov_context( $actor, 'pcov_settings_save', self::pcov_settings_target( $body['expected_revision'] ), array() );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$saved = $this->pcov_module->pcov_templates()->pcov_save_routing( $actor, $body['patch'], $body['expected_revision'], $context );
		return is_wp_error( $saved ) ? $saved : self::pcov_response( array( 'settings' => $saved ) );
	}
	/**
	 * Saves finite transport fields and explicit retained/masked secret changes.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current owner JSON request.
	 * @return \WP_REST_Response|\WP_Error Saved masked transport view or refusal.
	 */
	public function pcov_transport( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_owner();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$body = self::pcov_body( $request, array( 'patch', 'expected_revision' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		if ( ! is_array( $body['patch'] ) || ! is_int( $body['expected_revision'] ) || $body['expected_revision'] < 0 ) {
			return self::pcov_error( 'pcov_invalid_request', 400 ); }
		$context = $this->pcov_module->pcov_context( $actor, 'pcov_settings_save', self::pcov_settings_target( $body['expected_revision'] ), array() );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$saved = $this->pcov_module->pcov_mail()->pcov_save( $actor, $body['patch'], $body['expected_revision'], $context );
		return is_wp_error( $saved ) ? $saved : self::pcov_response( array( 'transport' => $saved ) );
	}
	/**
	 * Hands off one deliberate recipient-bound test without automatic replay.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Owner request with server-issued command ticket.
	 * @return \WP_REST_Response|\WP_Error Actual handoff state, never an inbox guarantee.
	 */
	public function pcov_test( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_owner();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$body = self::pcov_body( $request, array( 'recipient', 'expected_revision', 'operation_id', 'operation_nonce' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		if ( ! is_string( $body['recipient'] ) || ! is_int( $body['expected_revision'] ) || $body['expected_revision'] < 0 || ! self::pcov_command( $body['operation_id'] ) || ! is_string( $body['operation_nonce'] ) || ! wp_verify_nonce( $body['operation_nonce'], 'pcov_email_test|' . $body['operation_id'] ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 ); }
		$context = $this->pcov_module->pcov_context( $actor, 'pcov_settings_save', self::pcov_settings_target( $body['expected_revision'] ), array( 'operation_id' => $body['operation_id'] ) );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$result = $this->pcov_module->pcov_mail()->pcov_test( $actor, $body['recipient'], $body['expected_revision'], $context );
		return is_wp_error( $result ) ? $result : self::pcov_response( array( 'result' => $result ) );
	}
	/**
	 * Saves explicit queue opt-in without changing transport or routing choices.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Owner JSON request.
	 * @return \WP_REST_Response|\WP_Error Saved queue settings or conflict.
	 */
	public function pcov_queue( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_owner();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$body = self::pcov_body( $request, array( 'enabled', 'expected_revision' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		if ( ! is_bool( $body['enabled'] ) || ! is_int( $body['expected_revision'] ) || $body['expected_revision'] < 0 ) {
			return self::pcov_error( 'pcov_invalid_request', 400 ); }
		$context = $this->pcov_module->pcov_context( $actor, 'pcov_settings_save', self::pcov_settings_target( $body['expected_revision'] ), array() );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$saved = $this->pcov_module->pcov_queue()->pcov_save( $actor, $body['enabled'], $body['expected_revision'], $context );
		return is_wp_error( $saved ) ? $saved : self::pcov_response( array( 'settings' => $saved ) );
	}
	/**
	 * Lists currently authorized delivery rows with accurate recipient filtering.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current owner read request.
	 * @return \WP_REST_Response|\WP_Error Current safe page or dependency refusal.
	 */
	public function pcov_delivery( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_owner();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$query = $request->get_query_params();
		if ( array_diff( array_keys( $query ), array( 'page', 'per_page', 'state', 'recipient', '_locale', 'rest_route' ) ) ) {
			return self::pcov_error( 'pcov_invalid_request', 400 ); }
		unset( $query['_locale'], $query['rest_route'] );
		foreach ( array( 'page', 'per_page' ) as $key ) {
			if ( isset( $query[ $key ] ) ) {
				$query[ $key ] = self::pcov_integer( $query[ $key ], 1 );
				if ( is_wp_error( $query[ $key ] ) ) {
					return $query[ $key ]; }
			}
		}
		$result = $this->pcov_module->pcov_queue()->pcov_list( $actor, $query );
		return is_wp_error( $result ) ? $result : self::pcov_response( array( 'records' => $result ) );
	}

	/**
	 * Issues one actor/action/ordered-selection-bound management ticket.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current owner JSON request.
	 * @return \WP_REST_Response|\WP_Error Server-issued ticket or current selection refusal.
	 */
	public function pcov_ticket( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_owner();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$body = self::pcov_body( $request, array( 'action', 'selection' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		$selection = self::pcov_selection( $body['action'], $body['selection'] );
		if ( is_wp_error( $selection ) ) {
			return $selection; }
		foreach ( $selection as $item ) {
			$operation = 'retry' === $body['action'] ? 'pcov_notification_retry' : 'pcov_notification_cancel';
			$target    = array(
				'kind'     => 'notification',
				'type'     => 'email',
				'id'       => $item['id'],
				'revision' => $item['revision'],
			);
			$context   = $this->pcov_module->pcov_context(
				$actor,
				$operation,
				$target,
				array(
					'delivery_management_action' => $body['action'],
					'expected_revision'          => $item['revision'],
				)
			);
			if ( is_wp_error( $context ) ) {
				return $context; }
			$decision = $this->pcov_policy->pcov_decide( $actor, $operation, $target, $context );
			if ( is_wp_error( $decision ) ) {
				return $decision; }
		}
		$id = wp_generate_uuid4();
		return self::pcov_response(
			array(
				'ticket' => array(
					'action'          => $body['action'],
					'selection'       => $selection,
					'operation_id'    => $id,
					'operation_nonce' => wp_create_nonce( self::pcov_ticket_action( $actor, $id, $body['action'], $selection ) ),
				),
			)
		);
	}
	/**
	 * Executes only the exact server-issued ordered selection without automatic replay.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current owner JSON request.
	 * @return \WP_REST_Response|\WP_Error Actual command result or non-replay refusal.
	 */
	public function pcov_actions( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$actor = $this->pcov_owner();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$body = self::pcov_body( $request, array( 'action', 'selection', 'operation_id', 'operation_nonce' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }
		$selection = self::pcov_selection( $body['action'], $body['selection'] );
		if ( is_wp_error( $selection ) ) {
			return $selection; }
		if ( ! self::pcov_command( $body['operation_id'] ) || ! is_string( $body['operation_nonce'] ) || ! wp_verify_nonce( $body['operation_nonce'], self::pcov_ticket_action( $actor, $body['operation_id'], $body['action'], $selection ) ) ) {
			return self::pcov_error( 'pcov_notification_ticket', 403 ); }
		$operation = 'retry' === $body['action'] ? 'pcov_notification_retry' : 'pcov_notification_cancel';
		$target    = array(
			'kind'     => 'notification',
			'type'     => 'email',
			'id'       => in_array( $body['action'], array( 'delete', 'clear' ), true ) ? 'selection' : $selection[0]['id'],
			'revision' => in_array( $body['action'], array( 'delete', 'clear' ), true ) ? null : $selection[0]['revision'],
		);
		$context   = $this->pcov_module->pcov_context(
			$actor,
			$operation,
			$target,
			array(
				'operation_id'               => $body['operation_id'],
				'expected_revision'          => $selection[0]['revision'],
				'delivery_management_action' => $body['action'],
			)
		);
		if ( is_wp_error( $context ) ) {
			return $context; }
		$context['expected_revision'] = $selection[0]['revision'];
		$result                       = match ( $body['action'] ) {
			'retry' => $this->pcov_module->pcov_queue()->pcov_retry( $actor, $selection[0]['id'], $context ),
			'cancel' => $this->pcov_module->pcov_queue()->pcov_cancel( $actor, $selection[0]['id'], $context ),
			'delete' => $this->pcov_module->pcov_queue()->pcov_delete( $actor, $selection[0]['id'], $context ),
			'clear' => $this->pcov_module->pcov_queue()->pcov_clear( $actor, $selection, $context ),
		};
		return is_wp_error( $result ) ? $result : self::pcov_response( array( 'result' => $result ) );
	}
	/**
	 * Processes the existing native settings form after owner and action nonce checks.
	 *
	 * @since 0.1.0
	 */
	public function pcov_admin_save(): void {
		$input = $this->pcov_admin_input( 'save' );
		if ( is_wp_error( $input ) ) {
			$this->pcov_admin_finish( $input );
			return; }
		$configuration = $input['configuration'] ?? null;
		if ( ! is_array( $configuration ) || ! is_array( $configuration['local'] ?? null ) || ! is_array( $configuration['sendgrid'] ?? null ) || ! is_array( $configuration['ses'] ?? null ) ) {
			$this->pcov_admin_finish( self::pcov_error( 'pcov_invalid_request', 400 ) );
			return; }
		foreach ( array( array( 'enabled' ), array( 'local', 'auth' ) ) as $path ) {
			$value = 1 === count( $path ) ? ( $configuration[ $path[0] ] ?? '0' ) : ( $configuration[ $path[0] ][ $path[1] ] ?? '0' );
			if ( ! in_array( $value, array( '0', '1' ), true ) ) {
				$this->pcov_admin_finish( self::pcov_error( 'pcov_invalid_request', 400 ) );
				return; }
			if ( 1 === count( $path ) ) {
				$configuration[ $path[0] ] = '1' === $value;
			} else {
				$configuration[ $path[0] ][ $path[1] ] = '1' === $value; }
		}
		foreach ( array( 'local', 'sendgrid', 'ses' ) as $mode ) {
			$configuration[ $mode ]['port'] = self::pcov_integer( $configuration[ $mode ]['port'] ?? null, 1 );
			if ( is_wp_error( $configuration[ $mode ]['port'] ) ) {
				$this->pcov_admin_finish( self::pcov_error( 'pcov_invalid_request', 400 ) );
				return; }
		}
		$revision = self::pcov_integer( $input['expected_revision'] ?? null, 0 );
		if ( is_wp_error( $revision ) ) {
			$this->pcov_admin_finish( $revision );
			return; }
		$request = new \WP_REST_Request( 'POST' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'patch'             => array(
						'configuration'  => $configuration,
						'secret_updates' => $input['secret_updates'] ?? array(),
						'clear_secrets'  => $input['clear_secrets'] ?? array(),
					),
					'expected_revision' => $revision,
				)
			)
		);
		$this->pcov_admin_finish( $this->pcov_transport( $request ) );
	}
	/**
	 * Processes one deliberate native test using its server-issued operation key.
	 *
	 * @since 0.1.0
	 */
	public function pcov_admin_test(): void {
		$input = $this->pcov_admin_input( 'test' );
		if ( is_wp_error( $input ) ) {
			$this->pcov_admin_finish( $input );
			return; }
		$revision = self::pcov_integer( $input['expected_revision'] ?? null, 0 );
		if ( is_wp_error( $revision ) || ! self::pcov_command( $input['operation_id'] ?? null ) || ! is_string( $input['recipient'] ?? null ) ) {
			$this->pcov_admin_finish( self::pcov_error( 'pcov_invalid_request', 400 ) );
			return; }
		$request = new \WP_REST_Request( 'POST' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'recipient'         => $input['recipient'],
					'expected_revision' => $revision,
					'operation_id'      => $input['operation_id'],
					'operation_nonce'   => $input['_pcov_email_transport_nonce'],
				)
			)
		);
		$this->pcov_admin_finish( $this->pcov_test( $request ) );
	}
	/**
	 * Reads the WordPress-slashed native form exactly once after nonce verification.
	 *
	 * @since 0.1.0
	 * @param string $action Fixed save or test handler purpose.
	 * @return array|\WP_Error Unslashed typed-boundary values or refusal.
	 */
	private function pcov_admin_input( string $action ): array|\WP_Error {
		$actor = $this->pcov_owner();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$id = get_current_user_id();
		if ( wp_validate_auth_cookie( '', 'logged_in' ) !== $id ) {
			return self::pcov_error( 'pcov_auth_required', 401 ); }
		$nonce     = isset( $_POST['_pcov_email_transport_nonce'] ) && is_string( $_POST['_pcov_email_transport_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_pcov_email_transport_nonce'] ) ) : '';
		$operation = isset( $_POST['operation_id'] ) && is_string( $_POST['operation_id'] ) ? sanitize_text_field( wp_unslash( $_POST['operation_id'] ) ) : '';
		$purpose   = 'test' === $action ? 'pcov_email_test|' . $operation : 'pcov_email_transport_save';
		if ( ! wp_verify_nonce( $nonce, $purpose ) ) {
			return self::pcov_error( 'pcov_notification_ticket', 403 ); }
		$input = wp_unslash( $_POST );
		$keys  = 'test' === $action ? array( 'action', '_pcov_email_transport_nonce', 'expected_revision', 'operation_id', 'recipient' ) : array( 'action', '_pcov_email_transport_nonce', 'expected_revision', 'configuration', 'secret_updates', 'clear_secrets' );
		if ( array_diff( array_keys( $input ), $keys ) || ( $input['action'] ?? null ) !== 'pcov_email_transport_' . $action ) {
			return self::pcov_error( 'pcov_invalid_request', 400 ); }
		return $input;
	}
	/**
	 * Redirects native form results using finite feedback without credentials or diagnostics.
	 *
	 * @since 0.1.0
	 * @param mixed $result Actual service response or safe error.
	 */
	private function pcov_admin_finish( mixed $result ): void {
		$state = is_wp_error( $result ) ? 'review' : 'saved';
		if ( $result instanceof \WP_REST_Response ) {
			$data  = $result->get_data();
			$state = isset( $data['result'] ) ? 'check_delivery' : 'saved'; }
		wp_safe_redirect( add_query_arg( 'pcov_email_feedback', $state, admin_url( 'admin.php?page=pcov-email-transport' ) ) );
		exit;
	}
	/**
	 * Resolves the current configured owner and actual settings-read policy.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Actual current actor or owner refusal.
	 */
	private function pcov_owner(): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		if ( ! current_user_can( 'manage_options' ) || ! $this->pcov_policy->pcov_is_owner( $actor ) ) {
			return self::pcov_error( 'pcov_notification_forbidden', 403 ); }
		$target  = self::pcov_settings_target( null );
		$context = $this->pcov_module->pcov_context( $actor, 'pcov_settings_read', $target, array() );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_settings_read', $target, $context );
		return is_wp_error( $decision ) ? $decision : $actor;
	}
	/**
	 * Decodes a finite JSON object without merged query/body authority or unknown keys.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Current native JSON request.
	 * @param array            $keys Exact required top-level keys.
	 * @return array|\WP_Error Typed decoded object or safe refusal.
	 */
	private static function pcov_body( \WP_REST_Request $request, array $keys ): array|\WP_Error {
		$query = $request->get_query_params();
		if ( ! $request->is_json_content_type() || array_diff( array_keys( $query ), array( '_locale', 'rest_route' ) ) || strlen( $request->get_body() ) > 524288 ) {
			return self::pcov_error( 'pcov_invalid_request', 400 ); }
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		return is_wp_error( $body ) || array_diff( array_keys( $body ), $keys ) || array_diff( $keys, array_keys( $body ) ) ? self::pcov_error( 'pcov_invalid_request', 400 ) : $body;
	}
	/**
	 * Validates an exact ordered, duplicate-free selection for one finite action.
	 *
	 * @since 0.1.0
	 * @param mixed $action Fixed customer command.
	 * @param mixed $selection Exact posted id/revision list.
	 * @return array|\WP_Error Typed selection or refusal.
	 */
	private static function pcov_selection( mixed $action, mixed $selection ): array|\WP_Error {
		if ( ! in_array( $action, array( 'retry', 'cancel', 'delete', 'clear' ), true ) || ! is_array( $selection ) || ! array_is_list( $selection ) || count( $selection ) < 1 || count( $selection ) > ( 'clear' === $action ? 100 : 1 ) ) {
			return self::pcov_error( 'pcov_notification_selection', 400 ); }
		$seen = array();
		foreach ( $selection as $item ) {
			if ( ! is_array( $item ) || array_diff( array_keys( $item ), array( 'id', 'revision' ) ) || ! is_int( $item['id'] ?? null ) || $item['id'] < 1 || $item['id'] > 9007199254740991 || ! is_int( $item['revision'] ?? null ) || $item['revision'] < 1 || $item['revision'] > 9007199254740991 || isset( $seen[ $item['id'] ] ) ) {
				return self::pcov_error( 'pcov_notification_selection', 400 ); }
			$seen[ $item['id'] ] = true;
		}
		return $selection;
	}
	/**
	 * Binds a management nonce to actual actor, command key, action and ordered selection.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current native actor.
	 * @param string $id Server-issued command key.
	 * @param string $action Exact finite action.
	 * @param array  $selection Exact ordered selection.
	 * @return string Stable nonce action without recipient or payload data.
	 */
	private static function pcov_ticket_action( array $actor, string $id, string $action, array $selection ): string {
		return 'pcov_delivery|' . $actor['key'] . '|' . $id . '|' . $action . '|' . hash( 'sha256', (string) wp_json_encode( $selection ) ); }
	/**
	 * Validates a typed or native query decimal integer without changing its sign.
	 *
	 * @since 0.1.0
	 * @param mixed $value Exact integer or decimal query string.
	 * @param int   $minimum Smallest allowed integer.
	 * @return int|\WP_Error Safe bounded integer or refusal.
	 */
	private static function pcov_integer( mixed $value, int $minimum ): int|\WP_Error {
		if ( is_string( $value ) && 1 === preg_match( '/^(?:0|[1-9][0-9]{0,15})$/D', $value ) && (float) $value <= 9007199254740991 ) {
			$value = (int) $value; }
		return is_int( $value ) && $value >= $minimum && $value <= 9007199254740991 ? $value : self::pcov_error( 'pcov_invalid_request', 400 );
	}
	/**
	 * Validates the existing operation repository's bounded command key.
	 *
	 * @since 0.1.0
	 * @param mixed $value Server-issued operation key.
	 * @return bool Whether the key has the exact supported shape.
	 */
	private static function pcov_command( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9_-]{16,64}$/D', $value ); }
	/**
	 * Builds the fixed notifications settings target.
	 *
	 * @since 0.1.0
	 * @param int|null $revision Current expected revision or null for read authorization.
	 * @return array Exact server-selected settings target.
	 */
	private static function pcov_settings_target( ?int $revision ): array {
		return array(
			'kind'     => 'definition',
			'type'     => 'notifications',
			'id'       => null,
			'revision' => $revision,
		); }
	/**
	 * Prevents caching of protected configuration and command responses.
	 *
	 * @since 0.1.0
	 * @param array $data Safe authorized DTO.
	 * @return \WP_REST_Response Native JSON response.
	 */
	private static function pcov_response( array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response; }
	/**
	 * Returns a fixed safe error without recipient, token or transport bytes.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed internal code.
	 * @param int    $status Native HTTP status.
	 * @return \WP_Error Safe refusal.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'Reload the current notification settings before continuing.', 'portalcove' ), array( 'status' => $status ) ); }
}
