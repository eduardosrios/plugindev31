<?php
/**
 * Request-owned local SMTP using WordPress-bundled PHPMailer.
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
 * Sends only this explicit message through a validated local relay.
 *
 * @since 0.1.0
 */
class Pcov_LocalSmtp {
	/**
	 * Optional trusted factory for an actual WordPress mailer instance.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_factory;

	/**
	 * Binds a finite internal mailer factory without installing mail hooks.
	 *
	 * @since 0.1.0
	 * @param callable|null $factory Optional. Actual WP_PHPMailer factory; default loads WordPress's bundled class.
	 */
	public function __construct( ?callable $factory = null ) {
		$this->pcov_factory = null === $factory ? null : \Closure::fromCallable( $factory );
	}

	/**
	 * Validates the exact numeric local destination and explicit security choice.
	 *
	 * @since 0.1.0
	 * @param array $configuration Host, integer port, encryption and authentication flag.
	 * @return array|\WP_Error Validated local configuration or safe refusal.
	 */
	public static function pcov_configuration( array $configuration ): array|\WP_Error {
		if ( array_diff( array_keys( $configuration ), array( 'host', 'port', 'encryption', 'auth' ) ) || ! is_string( $configuration['host'] ?? null ) || ! is_int( $configuration['port'] ?? null ) || 1 > $configuration['port'] || 65535 < $configuration['port'] || ! in_array( $configuration['encryption'] ?? null, array( 'none', 'starttls', 'smtps' ), true ) || ! is_bool( $configuration['auth'] ?? null ) ) {
			return Pcov_NativeMail::pcov_error( 'pcov_email_transport_configuration' );
		}
		$host     = $configuration['host'];
		$loopback = in_array( $host, array( '127.0.0.1', '[::1]' ), true );
		$private  = false;
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$parts   = array_map( 'intval', explode( '.', $host ) );
			$private = 10 === $parts[0] || ( 172 === $parts[0] && 16 <= $parts[1] && 31 >= $parts[1] ) || ( 192 === $parts[0] && 168 === $parts[1] );
		}
		if ( ( ! $loopback && ! $private ) || ( 'none' === $configuration['encryption'] && ! $loopback ) || ( 465 === $configuration['port'] && 'smtps' !== $configuration['encryption'] ) ) {
			return Pcov_NativeMail::pcov_error( 'pcov_email_transport_destination' );
		}
		return $configuration;
	}

	/**
	 * Sends one validated message and returns acceptance separately from delivery.
	 *
	 * @since 0.1.0
	 * @param array $request Exact C28 mail request; addresses already authorized by its recipient service.
	 * @param array $configuration Current saved exact transport configuration.
	 * @param array $credentials Ephemeral username/password read only by the trusted adapter.
	 * @return array Finite accepted, failed-before-send or uncertain handoff without provider diagnostics.
	 */
	public function pcov_send( array $request, array $configuration, array $credentials ): array {
		$message = Pcov_NativeMail::pcov_prepare( $request );
		$profile = $this->pcov_profile( $configuration, $credentials );
		if ( is_wp_error( $message ) || is_wp_error( $profile ) ) {
			return array(
				'status' => 'failed',
				'code'   => 'pcov_email_transport_configuration',
			);
		}
		$mailer  = null;
		$started = false;
		try {
			$mailer = $this->pcov_mailer();
			if ( is_wp_error( $mailer ) ) {
				return array(
					'status' => 'failed',
					'code'   => 'pcov_email_transport_dependency',
				);
			}
			$mailer->isSMTP();
			// PHPMailer exposes its original property names through its supported set() API.
			$mailer->set( 'Host', $profile['host'] );
			$mailer->set( 'Port', $profile['port'] );
			$mailer->set( 'SMTPSecure', 'starttls' === $profile['encryption'] ? 'tls' : ( 'smtps' === $profile['encryption'] ? 'ssl' : '' ) );
			$mailer->set( 'SMTPAutoTLS', false );
			$mailer->set( 'SMTPAuth', $profile['auth'] );
			$mailer->set( 'Username', $profile['username'] );
			$mailer->set( 'Password', $profile['password'] );
			$mailer->set( 'SMTPDebug', 0 );
			$mailer->set( 'Debugoutput', static function (): void {} );
			$mailer->set( 'SMTPKeepAlive', false );
			$mailer->set( 'Timeout', 15 );
			$mailer->set( 'Timelimit', 30 );
			$mailer->set(
				'SMTPOptions',
				array(
					'ssl' => array(
						'verify_peer'       => true,
						'verify_peer_name'  => true,
						'allow_self_signed' => false,
					),
				)
			);
			$mailer->set( 'CharSet', 'UTF-8' );
			$mailer->set( 'Encoding', '8bit' );
			$mailer->setFrom( $message['from']['email'], $message['from']['name'], false );
			$mailer->set( 'Sender', $message['from']['email'] );
			foreach ( $message['to'] as $email ) {
				$mailer->addAddress( $email ); }
			foreach ( $message['cc'] as $email ) {
				$mailer->addCC( $email ); }
			foreach ( $message['bcc'] as $email ) {
				$mailer->addBCC( $email ); }
			foreach ( $message['reply_to'] as $mailbox ) {
				$mailer->addReplyTo( $mailbox['email'], $mailbox['name'] ); }
			foreach ( $request['attachments'] as $path ) {
				$mailer->addAttachment( $path ); }
			$mailer->set( 'Subject', $request['subject'] );
			$mailer->set( 'Body', $request['body'] );
			$mailer->isHTML( 'text/html' === $message['content_type'] );
			$mailer->set( 'AllowEmpty', true );
			$started = true;
			$sent    = $mailer->send();
			return array(
				'status' => true === $sent ? 'accepted' : 'uncertain',
				'code'   => true === $sent ? 'pcov_email_transport_accepted' : 'pcov_email_transport_uncertain',
			);
		} catch ( \Throwable $failure ) {
			return array(
				'status' => $started ? 'uncertain' : 'failed',
				'code'   => $started ? 'pcov_email_transport_uncertain' : 'pcov_email_transport_configuration',
			);
		} finally {
			if ( $mailer instanceof \WP_PHPMailer ) {
				try {
					$mailer->smtpClose(); } catch ( \Throwable $cleanup_failure ) {
					// Cleanup cannot change earlier acceptance; remove provider diagnostics from the private instance.
					$mailer->set( 'ErrorInfo', '' );
					}
					$mailer->set( 'Username', '' );
					$mailer->set( 'Password', '' );
					$mailer->set( 'Body', '' );
					$mailer->set( 'AltBody', '' );
					$mailer->clearAllRecipients();
					$mailer->clearAttachments();
					$mailer->clearReplyTos();
			}
		}
	}

	/**
	 * Prepares this local relay's exact configuration and required credentials.
	 *
	 * @since 0.1.0
	 * @param array $configuration Saved local configuration.
	 * @param array $credentials Ephemeral username/password.
	 * @return array|\WP_Error Effective profile or safe refusal.
	 */
	protected function pcov_profile( array $configuration, array $credentials ): array|\WP_Error {
		$configuration = self::pcov_configuration( $configuration );
		if ( is_wp_error( $configuration ) || ( $configuration['auth'] && ! self::pcov_credentials( $credentials ) ) ) {
			return Pcov_NativeMail::pcov_error( 'pcov_email_transport_configuration' ); }
		return array_merge(
			$configuration,
			array(
				'username' => $configuration['auth'] ? $credentials['username'] : '',
				'password' => $configuration['auth'] ? $credentials['password'] : '',
			)
		);
	}

	/**
	 * Checks bounded opaque SMTP authentication bytes without changing them.
	 *
	 * @since 0.1.0
	 * @param array $credentials Exact username and password values.
	 * @return bool Whether both credentials are present and protocol-safe.
	 */
	protected static function pcov_credentials( array $credentials ): bool {
		if ( array_diff( array_keys( $credentials ), array( 'username', 'password' ) ) ) {
			return false; }
		foreach ( array( 'username', 'password' ) as $key ) {
			if ( ! is_string( $credentials[ $key ] ?? null ) || '' === $credentials[ $key ] || 4096 < strlen( $credentials[ $key ] ) || preg_match( '/[\r\n\x00]/', $credentials[ $key ] ) ) {
				return false; }
		}
		return true;
	}

	/**
	 * Loads verified WordPress-bundled dependencies into one private mailer instance.
	 *
	 * @since 0.1.0
	 * @return \WP_PHPMailer|\WP_Error Actual request-owned mailer or unavailable dependency.
	 */
	private function pcov_mailer(): \WP_PHPMailer|\WP_Error {
		if ( null !== $this->pcov_factory ) {
			$mailer = ( $this->pcov_factory )();
			return $mailer instanceof \WP_PHPMailer ? $mailer : Pcov_NativeMail::pcov_error( 'pcov_email_transport_dependency' );
		}
		foreach ( array( 'PHPMailer/Exception.php', 'PHPMailer/PHPMailer.php', 'PHPMailer/SMTP.php', 'class-wp-phpmailer.php' ) as $relative ) {
			$path = ABSPATH . WPINC . '/' . $relative;
			if ( ! is_file( $path ) || ! is_readable( $path ) ) {
				return Pcov_NativeMail::pcov_error( 'pcov_email_transport_dependency' ); }
			require_once $path;
		}
		return new \WP_PHPMailer( true );
	}
}
