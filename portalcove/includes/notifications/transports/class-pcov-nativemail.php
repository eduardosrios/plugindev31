<?php
/**
 * Selected mail transport configuration, safe handoff and owner-bound tests.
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
 * Coordinates only the selected notification mail transport and protected settings.
 *
 * @since 0.1.0
 */
final class Pcov_NativeMail {
	/**
	 * Existing protected revisioned settings repository.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current owner policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Exact registered secret reader, never exposed to templates.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_secret_reader;
	/**
	 * Actionable root dashboard warning sink accepting only fixed codes.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_warning;
	/**
	 * Optional journal needed for a duplicate-safe explicit transport test.
	 *
	 * @since 0.1.0
	 * @var Pcov_OperationRepository|null
	 */
	private ?Pcov_OperationRepository $pcov_operations;

	/**
	 * Binds actual settings, policy and finite internal secret/warning callbacks.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository     $definitions Protected notifications settings.
	 * @param Pcov_Policy                   $policy Current owner policy.
	 * @param callable                      $secret_reader Exact (group,key) credential reader; no browser-supplied callback.
	 * @param callable                      $warning_sink Fixed-code dashboard warning sink.
	 * @param Pcov_OperationRepository|null $operations Optional. Actual test journal; absent disables test sends.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_Policy $policy, callable $secret_reader, callable $warning_sink, ?Pcov_OperationRepository $operations = null ) {
		$this->pcov_definitions   = $definitions;
		$this->pcov_policy        = $policy;
		$this->pcov_secret_reader = \Closure::fromCallable( $secret_reader );
		$this->pcov_warning       = \Closure::fromCallable( $warning_sink );
		$this->pcov_operations    = $operations;
	}

	/**
	 * Provides the safe initial native mode and complete bounded preset choices.
	 *
	 * @since 0.1.0
	 * @return array Exact nonsecret settings defaults.
	 */
	public static function pcov_defaults(): array {
		return array(
			'enabled'  => true,
			'mode'     => 'native',
			'local'    => array(
				'host'       => '127.0.0.1',
				'port'       => 25,
				'encryption' => 'none',
				'auth'       => false,
			),
			'sendgrid' => array(
				'port'       => 587,
				'encryption' => 'starttls',
			),
			'ses'      => array(
				'region'     => 'us-east-1',
				'port'       => 587,
				'encryption' => 'starttls',
			),
		);
	}

	/**
	 * Lists the five exact secret keys to register in the existing notifications group.
	 *
	 * @since 0.1.0
	 * @return string[] Credential keys; values are never returned by the settings view.
	 */
	public static function pcov_secret_keys(): array {
		return array( 'smtp_local_username', 'smtp_local_password', 'smtp_sendgrid_password', 'smtp_ses_username', 'smtp_ses_password' );
	}

	/**
	 * Validates all finite nonsecret settings without making a connection.
	 *
	 * @since 0.1.0
	 * @param array $configuration Complete mode/enabled/local/SendGrid/SES configuration.
	 * @return array|\WP_Error Typed bounded settings or safe refusal.
	 */
	public static function pcov_configuration( array $configuration ): array|\WP_Error {
		if ( array_diff( array_keys( $configuration ), array( 'enabled', 'mode', 'local', 'sendgrid', 'ses' ) ) || ! is_bool( $configuration['enabled'] ?? null ) || ! in_array( $configuration['mode'] ?? null, array( 'native', 'local', 'sendgrid', 'ses' ), true ) ) {
			return self::pcov_error( 'pcov_email_transport_configuration' ); }
		foreach ( array(
			'local'    => Pcov_LocalSmtp::class,
			'sendgrid' => Pcov_SendGridSmtp::class,
			'ses'      => Pcov_SesSmtp::class,
		) as $mode => $class ) {
			if ( ! is_array( $configuration[ $mode ] ?? null ) ) {
				return self::pcov_error( 'pcov_email_transport_configuration' ); }
			$validated = $class::pcov_configuration( $configuration[ $mode ] );
			if ( is_wp_error( $validated ) ) {
				return $validated; }
			$configuration[ $mode ] = $validated;
		}
		return $configuration;
	}

	/**
	 * Saves only this transport's settings and explicit masked credential changes.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-issued owner actor.
	 * @param array $patch Exact configuration plus optional secret_updates and clear_secrets.
	 * @param int   $expected_revision Current protected notifications revision.
	 * @param array $context Actual owner settings context; the HTTP handler also verifies its nonce.
	 * @return array|\WP_Error Safe current view or an authorization/CAS/configuration refusal.
	 */
	public function pcov_save( array $actor, array $patch, int $expected_revision, array $context ): array|\WP_Error {
		$authorized = $this->pcov_owner( $actor, $expected_revision, $context );
		if ( is_wp_error( $authorized ) ) {
			return $authorized; }
		if ( array_diff( array_keys( $patch ), array( 'configuration', 'secret_updates', 'clear_secrets' ) ) || ! is_array( $patch['configuration'] ?? null ) ) {
			return self::pcov_error( 'pcov_email_transport_configuration' ); }
		$configuration = self::pcov_configuration( $patch['configuration'] );
		$updates       = $patch['secret_updates'] ?? array();
		$clears        = $patch['clear_secrets'] ?? array();
		if ( is_wp_error( $configuration ) || ! is_array( $updates ) || ! is_array( $clears ) || ! array_is_list( $clears ) || array_diff( array_keys( $updates ), self::pcov_secret_keys() ) ) {
			return self::pcov_error( 'pcov_email_transport_configuration' ); }
		foreach ( $updates as $key => $value ) {
			if ( ! is_string( $value ) || 4096 < strlen( $value ) || preg_match( '/[\r\n\x00]/', $value ) || ( '' !== $value && in_array( $key, $clears, true ) ) ) {
				return self::pcov_error( 'pcov_email_transport_configuration' ); }
		}
		foreach ( $clears as $key ) {
			if ( ! is_string( $key ) ) {
				return self::pcov_error( 'pcov_email_transport_configuration' ); }
		}
		if ( array_diff( $clears, self::pcov_secret_keys() ) || count( $clears ) !== count( array_unique( $clears ) ) ) {
			return self::pcov_error( 'pcov_email_transport_configuration' ); }
		$saved = $this->pcov_definitions->pcov_cas_settings(
			'notifications',
			array(
				'values'         => array( 'email_transport' => $configuration ),
				'secret_updates' => $updates,
				'clear_secrets'  => $clears,
			),
			$expected_revision
		);
		if ( is_wp_error( $saved ) ) {
			return $saved; }
		$settings = $this->pcov_settings();
		return is_wp_error( $settings ) ? $settings : $this->pcov_public_view( $settings );
	}

	/**
	 * Returns owner-only settings and credential presence, never credential bytes.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-issued owner actor.
	 * @param array $context Trusted current settings context.
	 * @return array|\WP_Error Safe view model or current access/storage refusal.
	 */
	public function pcov_view( array $actor, array $context ): array|\WP_Error {
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return $settings; }
		$authorized = $this->pcov_owner( $actor, $settings['revision'], $context );
		if ( is_wp_error( $authorized ) ) {
			return $authorized; }
		return $this->pcov_public_view( $settings );
	}

	/**
	 * Projects an already authorized snapshot without reusing a stale policy revision.
	 *
	 * @since 0.1.0
	 * @param array $settings Current validated settings snapshot.
	 * @return array Safe nonsecret settings view.
	 */
	private function pcov_public_view( array $settings ): array {
		$presence = array();
		foreach ( self::pcov_secret_keys() as $key ) {
			$presence[ $key ] = true === ( $settings['secret_configured'][ $key ] ?? false ); }
		return array(
			'revision'          => $settings['revision'],
			'configuration'     => $settings['configuration'],
			'secret_configured' => $presence,
			'status'            => $this->pcov_setup( $settings ),
			'regions'           => Pcov_SesSmtp::pcov_regions(),
		);
	}

	/**
	 * Adapts the actual C28 mail request to the currently selected transport.
	 *
	 * @since 0.1.0
	 * @param array $request Exact authorized To/subject/body/headers/attachments envelope.
	 * @return array Finite handoff result; accepted never means inbox delivery.
	 */
	public function pcov_send( array $request ): array {
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return array(
				'status' => 'failed',
				'code'   => 'pcov_email_transport_configuration',
			); }
		return $this->pcov_handoff( $request, $settings );
	}

	/**
	 * Returns actionable setup state without pretending that credentials prove delivery.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Safe selected mode/setup status or storage refusal.
	 */
	public function pcov_status(): array|\WP_Error {
		$settings = $this->pcov_settings();
		return is_wp_error( $settings ) ? $settings : $this->pcov_setup( $settings );
	}

	/**
	 * Sends one explicitly requested owner test under an actual duplicate-safe journal.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current server-issued owner actor.
	 * @param string $recipient Exact explicit owner-selected test mailbox.
	 * @param int    $expected_revision Saved settings revision shown for this test.
	 * @param array  $context Server-issued settings operation context and unique operation ID.
	 * @return array|\WP_Error Safe cached or new handoff result, never an inbox confirmation.
	 */
	public function pcov_test( array $actor, string $recipient, int $expected_revision, array $context ): array|\WP_Error {
		$authorized = $this->pcov_owner( $actor, $expected_revision, $context );
		if ( is_wp_error( $authorized ) ) {
			return $authorized; }
		if ( ! self::pcov_email( $recipient ) || null === $this->pcov_operations || 'pcov_settings_save' !== ( $context['operation'] ?? null ) ) {
			return self::pcov_error( 'pcov_email_transport_test_unavailable', 503 ); }
		$settings = $this->pcov_settings();
		if ( is_wp_error( $settings ) ) {
			return $settings; }
		if ( $settings['revision'] !== $expected_revision ) {
			return self::pcov_error( 'pcov_email_transport_changed', 409 ); }
		$from = $settings['values']['site_from'] ?? null;
		$name = $settings['values']['site_from_name'] ?? '';
		if ( ! self::pcov_email( $from ) || ! is_string( $name ) || 200 < strlen( $name ) || preg_match( '/[\r\n\x00<>]/', $name ) ) {
			return self::pcov_error( 'pcov_email_transport_sender' ); }
		$target  = array(
			'kind'     => 'definition',
			'id'       => null,
			'type'     => 'notifications',
			'revision' => $expected_revision,
		);
		$receipt = $this->pcov_operations->pcov_claim_operation(
			$actor,
			$context,
			$target,
			array(
				'kind'              => 'email_transport_test',
				'recipient_digest'  => hash( 'sha256', $recipient ),
				'settings_revision' => $expected_revision,
				'mode'              => $settings['configuration']['mode'],
			)
		);
		if ( is_wp_error( $receipt ) ) {
			return $receipt; }
		if ( 'completed' === $receipt['state'] ) {
			return $receipt['result']; }
		$resource = array(
			'kind'     => 'definition',
			'id'       => 'notifications',
			'revision' => 0 < $expected_revision ? $expected_revision : null,
		);
		$receipt  = $this->pcov_operations->pcov_checkpoint_operation(
			$receipt['operation_id'],
			$receipt['revision'],
			array(
				'phase'    => 'persisting',
				'resource' => $resource,
				'state'    => 'claimed',
			)
		);
		if ( is_wp_error( $receipt ) ) {
			return $receipt; }
		$handoff   = $this->pcov_handoff(
			array(
				'to'          => array( $recipient ),
				'subject'     => __( 'PortalCove email transport test', 'portalcove' ),
				'body'        => __( 'This message checks the selected email handoff. Receipt in this inbox must be checked separately.', 'portalcove' ),
				'headers'     => array( 'From: ' . $name . ' <' . $from . '>', 'Content-Type: text/plain; charset=UTF-8' ),
				'attachments' => array(),
			),
			$settings
		);
		$result    = array(
			'operation_id' => $receipt['operation_id'],
			'effect'       => 'accepted' === $handoff['status'] ? 'accepted' : 'unchanged',
			'resource'     => $resource,
			'state'        => $handoff['status'],
			'data'         => array(
				'mode'           => $settings['configuration']['mode'],
				'handoff'        => $handoff['status'],
				'code'           => $handoff['code'],
				'inbox_delivery' => 'unverified',
			),
			'warnings'     => array(),
		);
		$completed = $this->pcov_operations->pcov_complete_operation( $receipt['operation_id'], $receipt['revision'], $result );
		if ( is_wp_error( $completed ) ) {
			return self::pcov_error( 'pcov_email_transport_test_uncertain', 503 ); }
		return $completed['result'];
	}

	/**
	 * Validates a single exact mailbox without accepting another header or list.
	 *
	 * @since 0.1.0
	 * @param mixed $email Candidate mailbox.
	 * @return bool Whether this exact bounded mailbox is safe.
	 */
	public static function pcov_email( mixed $email ): bool {
		return is_string( $email ) && '' !== $email && 254 >= strlen( $email ) && trim( $email ) === $email && ! preg_match( '/[\r\n\x00,;<>]/', $email ) && false !== is_email( $email );
	}

	/**
	 * Validates the actual finite C28 message without changing intentional content.
	 *
	 * @since 0.1.0
	 * @param array $request Exact trusted-recipient mail request.
	 * @return array|\WP_Error Parsed validated headers and recipients or safe refusal.
	 */
	public static function pcov_prepare( array $request ): array|\WP_Error {
		if ( array_diff( array_keys( $request ), array( 'to', 'subject', 'body', 'headers', 'attachments' ) ) || ! is_array( $request['to'] ?? null ) || ! array_is_list( $request['to'] ) || array() === $request['to'] || 50 < count( $request['to'] ) || ! is_string( $request['subject'] ?? null ) || 2000 < strlen( $request['subject'] ) || preg_match( '/[\r\n\x00]/', $request['subject'] ) || 1 !== preg_match( '//u', $request['subject'] ) || ! is_string( $request['body'] ?? null ) || 1048576 < strlen( $request['body'] ) || str_contains( $request['body'], "\0" ) || 1 !== preg_match( '//u', $request['body'] ) || ! is_array( $request['headers'] ?? null ) || ! array_is_list( $request['headers'] ) || 5 < count( $request['headers'] ) || ! is_array( $request['attachments'] ?? null ) || ! array_is_list( $request['attachments'] ) || 2 < count( $request['attachments'] ) ) {
			return self::pcov_error( 'pcov_email_transport_message' ); }
		foreach ( $request['to'] as $email ) {
			if ( ! self::pcov_email( $email ) ) {
				return self::pcov_error( 'pcov_email_transport_message' ); }
		}
		foreach ( $request['attachments'] as $path ) {
			if ( ! is_string( $path ) || '' === $path || preg_match( '/[\r\n\x00]/', $path ) || str_contains( $path, '://' ) || ! preg_match( '/\A(?:[A-Za-z]:[\\\\\/]|\/)/D', $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
				return self::pcov_error( 'pcov_email_transport_attachment' ); }
		}
		$parsed = array(
			'to'           => $request['to'],
			'cc'           => array(),
			'bcc'          => array(),
			'reply_to'     => array(),
			'from'         => null,
			'content_type' => null,
		);
		$seen   = array();
		foreach ( $request['headers'] as $header ) {
			if ( ! is_string( $header ) || 8192 < strlen( $header ) || preg_match( '/[\r\n\x00]/', $header ) || ! str_contains( $header, ':' ) ) {
				return self::pcov_error( 'pcov_email_transport_header' ); }
			list( $name, $value ) = explode( ':', $header, 2 );
			$name                 = strtolower( trim( $name ) );
			$value                = trim( $value );
			if ( ! in_array( $name, array( 'from', 'content-type', 'cc', 'bcc', 'reply-to' ), true ) || isset( $seen[ $name ] ) ) {
				return self::pcov_error( 'pcov_email_transport_header' ); }
			$seen[ $name ] = true;
			if ( 'content-type' === $name ) {
				if ( 1 !== preg_match( '/\A(text\/(?:plain|html));\s*charset=UTF-8\z/iD', $value, $match ) ) {
					return self::pcov_error( 'pcov_email_transport_header' ); }
				$parsed['content_type'] = strtolower( $match[1] );
			} elseif ( 'from' === $name || 'reply-to' === $name ) {
				$mailbox = self::pcov_mailbox( $value );
				if ( is_wp_error( $mailbox ) ) {
					return $mailbox; }
				if ( 'from' === $name ) {
					$parsed['from'] = $mailbox;
				} else {
					$parsed['reply_to'][] = $mailbox; }
			} else {
				$emails = explode( ',', $value );
				if ( 50 < count( $emails ) ) {
					return self::pcov_error( 'pcov_email_transport_header' ); }
				foreach ( $emails as $email ) {
					$email = trim( $email );
					if ( ! self::pcov_email( $email ) ) {
						return self::pcov_error( 'pcov_email_transport_header' );
					} $parsed[ $name ][] = $email; }
			}
		}
		if ( null === $parsed['from'] || null === $parsed['content_type'] || 50 < count( array_merge( $parsed['to'], $parsed['cc'], $parsed['bcc'] ) ) ) {
			return self::pcov_error( 'pcov_email_transport_header' ); }
		return $parsed;
	}

	/**
	 * Returns a fixed safe configuration error without provider or input details.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed internal error code.
	 * @param int    $status Optional. HTTP status, default400.
	 * @return \WP_Error Safe translatable refusal without secrets.
	 */
	public static function pcov_error( string $code, int $status = 400 ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'Check the email transport settings and current status before trying again.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}

	/**
	 * Parses one bounded sender or reply mailbox with an optional safe display name.
	 *
	 * @since 0.1.0
	 * @param string $value One previously line-validated header value.
	 * @return array|\WP_Error Exact mailbox/name or safe refusal.
	 */
	private static function pcov_mailbox( string $value ): array|\WP_Error {
		$email = $value;
		$name  = '';
		if ( preg_match( '/\A([^<>]*)<([^<>]+)>\z/D', $value, $match ) ) {
			$name  = trim( $match[1] );
			$email = $match[2]; }
		if ( ! self::pcov_email( $email ) || 200 < strlen( $name ) || 1 !== preg_match( '//u', $name ) || preg_match( '/[\r\n\x00<>]/', $name ) ) {
			return self::pcov_error( 'pcov_email_transport_header' ); }
		return array(
			'email' => $email,
			'name'  => $name,
		);
	}

	/**
	 * Checks actual current native-owner access and the existing saved settings policy.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server-issued actor.
	 * @param int   $revision Current expected notifications revision, zero for initial settings.
	 * @param array $context Trusted actual settings policy context.
	 * @return true|\WP_Error Current authorization or safe refusal.
	 */
	private function pcov_owner( array $actor, int $revision, array $context ): true|\WP_Error {
		if ( 0 > $revision || 'user' !== ( $actor['kind'] ?? null ) || ! is_int( $actor['user_id'] ?? null ) || get_current_user_id() !== $actor['user_id'] || ! current_user_can( 'manage_options' ) ) {
			return self::pcov_error( 'pcov_email_transport_forbidden', 403 ); }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_settings_save',
			array(
				'kind'     => 'definition',
				'id'       => null,
				'type'     => 'notifications',
				'revision' => $revision,
			),
			$context
		);
		return is_wp_error( $decision ) ? $decision : true;
	}

	/**
	 * Loads the current finite snapshot without retrieving any credential value.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Actual revision/values/configuration/presence or safe storage refusal.
	 */
	private function pcov_settings(): array|\WP_Error {
		$snapshot = $this->pcov_definitions->pcov_get_settings( 'notifications' );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot; }
		if ( ! is_int( $snapshot['revision'] ?? null ) || 0 > $snapshot['revision'] || ! is_array( $snapshot['values'] ?? null ) || ! is_array( $snapshot['secret_configured'] ?? null ) ) {
			return self::pcov_error( 'pcov_email_transport_configuration', 503 ); }
		$configuration = array_key_exists( 'email_transport', $snapshot['values'] ) ? $snapshot['values']['email_transport'] : self::pcov_defaults();
		if ( ! is_array( $configuration ) ) {
			return self::pcov_error( 'pcov_email_transport_configuration', 503 ); }
		$configuration = self::pcov_configuration( $configuration );
		if ( is_wp_error( $configuration ) ) {
			return $configuration; }
		$snapshot['configuration'] = $configuration;
		return $snapshot;
	}

	/**
	 * Reads only the selected preset's actual credential bytes at the handoff boundary.
	 *
	 * @since 0.1.0
	 * @param array $configuration Current complete typed transport configuration.
	 * @return array|\WP_Error Ephemeral username/password or safe missing-setup refusal.
	 */
	private function pcov_credentials( array $configuration ): array|\WP_Error {
		$mode = $configuration['mode'];
		if ( 'native' === $mode || ( 'local' === $mode && ! $configuration['local']['auth'] ) ) {
			return array(
				'username' => '',
				'password' => '',
			); }
		$credentials = array(
			'username' => 'sendgrid' === $mode ? 'apikey' : '',
			'password' => '',
		);
		try {
			foreach ( array( 'username', 'password' ) as $part ) {
				if ( 'sendgrid' === $mode && 'username' === $part ) {
					continue; }
				$value = ( $this->pcov_secret_reader )( 'notifications', 'smtp_' . $mode . '_' . $part );
				if ( is_wp_error( $value ) || ! is_string( $value ) || '' === $value || 4096 < strlen( $value ) || preg_match( '/[\r\n\x00]/', $value ) ) {
					return self::pcov_error( 'pcov_email_transport_setup', 503 ); }
				$credentials[ $part ] = $value;
			}
		} catch ( \Throwable $failure ) {
			return self::pcov_error( 'pcov_email_transport_setup', 503 ); }
		return $credentials;
	}

	/**
	 * Reports credential setup and unverified handoff without outbound calls.
	 *
	 * @since 0.1.0
	 * @param array $settings Current actual nonsecret snapshot.
	 * @return array Safe mode/enabled/configured/warning status.
	 */
	private function pcov_setup( array $settings ): array {
		$configuration = $settings['configuration'];
		$mode          = $configuration['mode'];
		$configured    = ! is_wp_error( $this->pcov_credentials( $configuration ) );
		$warning       = ! $configuration['enabled'] || 'native' === $mode ? null : ( $configured ? 'pcov_email_transport_unverified' : 'pcov_email_transport_setup' );
		if ( null !== $warning ) {
			( $this->pcov_warning )( $warning ); }
		$service = array(
			'native'   => __( 'Native WordPress mail', 'portalcove' ),
			'local'    => __( 'Local SMTP relay', 'portalcove' ),
			'sendgrid' => 'SendGrid',
			'ses'      => 'Amazon SES',
		)[ $mode ];
		return array(
			'mode'                    => $mode,
			'service'                 => $service,
			'enabled'                 => $configuration['enabled'],
			'configured'              => $configured,
			'inbox_delivery_verified' => false,
			'warning_code'            => $warning,
			'message'                 => $configured ? __( 'Email handoff and inbox delivery have not been verified. Send an explicit test, then check the recipient inbox separately.', 'portalcove' ) : __( 'Configure the required SMTP access before sending. Live connectivity awaits setup and manual review.', 'portalcove' ),
		);
	}

	/**
	 * Performs only this explicit invocation; no global mailer or hook is changed.
	 *
	 * @since 0.1.0
	 * @param array $request Exact C28 request.
	 * @param array $settings Current protected settings snapshot selected for this invocation.
	 * @return array Finite honest mail handoff state.
	 */
	private function pcov_handoff( array $request, array $settings ): array {
		$configuration = $settings['configuration'];
		if ( ! $configuration['enabled'] ) {
			return array(
				'status' => 'failed',
				'code'   => 'pcov_email_transport_disabled',
			); }
		if ( is_wp_error( self::pcov_prepare( $request ) ) ) {
			return array(
				'status' => 'failed',
				'code'   => 'pcov_email_transport_message',
			); }
		if ( 'native' === $configuration['mode'] ) {
			try {
				$sent = wp_mail( $request['to'], $request['subject'], $request['body'], $request['headers'], $request['attachments'] );
				return array(
					'status' => true === $sent ? 'accepted' : 'uncertain',
					'code'   => true === $sent ? 'pcov_email_transport_accepted' : 'pcov_email_transport_uncertain',
				);
			} catch ( \Throwable $failure ) {
				return array(
					'status' => 'uncertain',
					'code'   => 'pcov_email_transport_uncertain',
				); }
		}
		$credentials = $this->pcov_credentials( $configuration );
		if ( is_wp_error( $credentials ) ) {
			( $this->pcov_warning )( 'pcov_email_transport_setup' );
			return array(
				'status' => 'failed',
				'code'   => 'pcov_email_transport_setup',
			); }
		$transport = match ( $configuration['mode'] ) {
			'local' => new Pcov_LocalSmtp(), 'sendgrid' => new Pcov_SendGridSmtp(), 'ses' => new Pcov_SesSmtp() };
		return $transport->pcov_send( $request, $configuration[ $configuration['mode'] ], $credentials );
	}
}
