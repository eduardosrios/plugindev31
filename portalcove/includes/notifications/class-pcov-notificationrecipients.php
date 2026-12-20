<?php
/**
 * Validated transactional recipients and scoped email headers.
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
 * Resolves saved recipient choices against current users, roles and approved addresses.
 *
 * @since 0.1.0
 */
final class Pcov_NotificationRecipients {
	/**
	 * Current routing settings.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Fresh per-recipient event authorization.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_authorizer;
	/**
	 * Binds settings and a fresh current event/recipient policy.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Current definitions/settings.
	 * @param callable                  $authorizer Callable(reference,event):true|WP_Error, including current membership/privacy gates.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, callable $authorizer ) {
		$this->pcov_definitions = $definitions;
		$this->pcov_authorizer  = \Closure::fromCallable( $authorizer );
	}

	/**
	 * Validates finite saved header references without accepting arbitrary email addresses.
	 *
	 * @since 0.1.0
	 * @param mixed $input Saved To/CC/BCC/From/Reply-To selections.
	 * @return array|\WP_Error Validated selection or safe refusal.
	 */
	public static function pcov_validate( mixed $input ): array|\WP_Error {
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'to', 'cc', 'bcc', 'from', 'reply_to' ) ) || ! isset( $input['to'], $input['cc'], $input['bcc'], $input['from'], $input['reply_to'] ) || 'site' !== $input['from'] || ! in_array( $input['reply_to'], array( 'site', 'subject', 'none' ), true ) ) {
			return self::pcov_error( 'pcov_notification_recipients_invalid', 400 );
		}

		foreach ( array( 'to', 'cc', 'bcc' ) as $channel ) {
			if ( ! is_array( $input[ $channel ] ) || ! array_is_list( $input[ $channel ] ) || 50 < count( $input[ $channel ] ) || ( 'to' === $channel && array() === $input[ $channel ] ) ) {
				return self::pcov_error( 'pcov_notification_recipients_invalid', 400 );
			}
			foreach ( $input[ $channel ] as $spec ) {
				if ( ! is_array( $spec ) || array_diff( array_keys( $spec ), array( 'kind', 'id' ) ) || ! is_string( $spec['kind'] ?? null ) || ! in_array( $spec['kind'], array( 'subject', 'user', 'role', 'configured' ), true ) ) {
					return self::pcov_error( 'pcov_notification_recipients_invalid', 400 );
				}
				$id = $spec['id'] ?? null;
				if ( ( 'subject' === $spec['kind'] && null !== $id ) || ( 'user' === $spec['kind'] && ( ! is_int( $id ) || 1 > $id || 9007199254740991 < $id ) ) || ( 'role' === $spec['kind'] && ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9_]{1,64}$/D', $id ) || null === get_role( $id ) ) ) || ( 'configured' === $spec['kind'] && ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $id ) ) ) ) {
					return self::pcov_error( 'pcov_notification_recipients_invalid', 400 );
				}
			}
		}

		return $input;
	}

	/**
	 * Resolves current saved recipient selections, optionally intersecting a frozen retry envelope.
	 *
	 * @since 0.1.0
	 * @param array      $selection Current validated template recipients.
	 * @param array      $event Fresh accepted source event.
	 * @param array|null $frozen Optional original role-expanded recipient references; retries never add new recipients.
	 * @return array|\WP_Error Ephemeral validated email envelope, never persist addresses or headers.
	 */
	public function pcov_resolve( array $selection, array $event, ?array $frozen = null ): array|\WP_Error {
		$selection = self::pcov_validate( $selection );
		if ( is_wp_error( $selection ) ) {
			return $selection;
		}
		$settings = $this->pcov_definitions->pcov_get_settings( 'notifications' );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		$values   = $settings['values'];
		$resolved = array(
			'to'  => array(),
			'cc'  => array(),
			'bcc' => array(),
		);
		$refs     = array(
			'to'  => array(),
			'cc'  => array(),
			'bcc' => array(),
		);
		$seen     = array();
		foreach ( array( 'to', 'cc', 'bcc' ) as $channel ) {
			foreach ( $selection[ $channel ] as $spec ) {
				$expanded = $this->pcov_expand( $spec, $event );
				if ( is_wp_error( $expanded ) ) {
					return $expanded;
				}
				foreach ( $expanded as $reference ) {
					if ( null !== $frozen && ! in_array( $reference, $frozen[ $channel ] ?? array(), true ) ) {
						continue;
					}
					$allowed = ( $this->pcov_authorizer )( $reference, $event );
					if ( true !== $allowed ) {
						if ( null !== $frozen ) {
							continue;
						}
						return is_wp_error( $allowed ) ? $allowed : self::pcov_error( 'pcov_notification_recipient_denied', 403 );
					}
					$identity = $this->pcov_identity( $reference, $event, $values );
					if ( is_wp_error( $identity ) ) {
						if ( null !== $frozen ) {
							continue;
						}
						return $identity;
					}
					$key = strtolower( $identity['email'] );
					if ( isset( $seen[ $key ] ) ) {
						continue;
					}
					$seen[ $key ]           = true;
					$resolved[ $channel ][] = $identity['email'];
					$refs[ $channel ][]     = $reference;
					if ( 50 < count( $seen ) ) {
						return self::pcov_error( 'pcov_notification_recipient_limit', 400 );
					}
				}
			}
		}

		if ( array() === $resolved['to'] ) {
			return self::pcov_error( 'pcov_notification_recipient_unavailable', 409 );
		}

		$from = $values['site_from'] ?? get_option( 'admin_email' );
		$name = $values['site_from_name'] ?? get_bloginfo( 'name' );
		if ( ! self::pcov_email( $from ) || ! is_string( $name ) || 200 < strlen( $name ) || preg_match( '/[\r\n\x00<>]/', $name ) ) {
			return self::pcov_error( 'pcov_notification_sender_invalid', 503 );
		}

		$headers = array( 'From: ' . sanitize_text_field( $name ) . ' <' . $from . '>' );
		foreach ( array(
			'cc'  => 'Cc',
			'bcc' => 'Bcc',
		) as $channel => $label ) {
			if ( array() !== $resolved[ $channel ] ) {
				$headers[] = $label . ': ' . implode( ', ', $resolved[ $channel ] );
			}
		}

		if ( 'site' === $selection['reply_to'] ) {
			$headers[] = 'Reply-To: ' . $from;
		} elseif ( 'subject' === $selection['reply_to'] ) {
			$reference = $this->pcov_subject( $event );
			if ( is_wp_error( $reference ) ) {
				return $reference;
			}
			$identity = $this->pcov_identity( $reference, $event, $values );
			if ( is_wp_error( $identity ) ) {
				return $identity;
			}
			$headers[] = 'Reply-To: ' . $identity['email'];
		}

		return array(
			'to'         => $resolved['to'],
			'headers'    => $headers,
			'references' => $refs,
		);
	}

	/**
	 * Expands only a saved exact user/role/subject/approved-address selection.
	 *
	 * @since 0.1.0
	 * @param array $spec Saved selection.
	 * @param array $event Current accepted event.
	 * @return array|\WP_Error Concrete intended recipient references.
	 */
	private function pcov_expand( array $spec, array $event ): array|\WP_Error {
		if ( 'subject' === $spec['kind'] ) {
			$subject = $this->pcov_subject( $event );
			return is_wp_error( $subject ) ? $subject : array( $subject );
		}
		if ( 'role' !== $spec['kind'] ) {
			return array( $spec );
		}
		$users = get_users(
			array(
				'role'    => $spec['id'],
				'number'  => 51,
				'fields'  => 'ID',
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);
		if ( 50 < count( $users ) ) {
			return self::pcov_error( 'pcov_notification_recipient_limit', 400 );
		}
		$refs = array();
		foreach ( $users as $id ) {
			$refs[] = array(
				'kind' => 'user',
				'id'   => (int) $id,
			);
		}
		return $refs;
	}

	/**
	 * Binds the subject to fresh accepted source facts, including pre-account requests.
	 *
	 * @since 0.1.0
	 * @param array $event Fresh accepted event.
	 * @return array|\WP_Error Bound user or pre-account subject reference.
	 */
	private function pcov_subject( array $event ): array|\WP_Error {
		$id = $event['context']['subject_user_id'] ?? null;
		if ( is_int( $id ) && 0 < $id && 9007199254740991 >= $id ) {
			return array(
				'kind' => 'user',
				'id'   => $id,
			);
		}
		if ( self::pcov_email( $event['context']['subject_email'] ?? null ) ) {
			return array(
				'kind' => 'subject',
				'id'   => $event['key'],
			);
		}
		return self::pcov_error( 'pcov_notification_recipient_unavailable', 409 );
	}

	/**
	 * Reads current identity bytes only at send time.
	 *
	 * @since 0.1.0
	 * @param array $reference Frozen recipient reference.
	 * @param array $event Current accepted event.
	 * @param array $settings Current routing values.
	 * @return array|\WP_Error Validated ephemeral email identity.
	 */
	private function pcov_identity( array $reference, array $event, array $settings ): array|\WP_Error {
		$email = null;
		if ( 'user' === $reference['kind'] ) {
			$user = get_userdata( $reference['id'] );
			if ( $user instanceof \WP_User ) {
				$email = $user->user_email;
			}
		} elseif ( 'configured' === $reference['kind'] ) {
			$email = $settings['approved_addresses'][ $reference['id'] ] ?? null;
		} elseif ( 'subject' === $reference['kind'] && $reference['id'] === $event['key'] ) {
			$email = $event['context']['subject_email'] ?? null;
		}
		return self::pcov_email( $email ) ? array( 'email' => $email ) : self::pcov_error( 'pcov_notification_recipient_unavailable', 409 );
	}

	/**
	 * Rejects header injection, display-name syntax and arbitrary address lists.
	 *
	 * @since 0.1.0
	 * @param mixed $email Candidate single mailbox.
	 * @return bool Whether the exact single address is valid.
	 */
	private static function pcov_email( mixed $email ): bool {
		return is_string( $email ) && 254 >= strlen( $email ) && trim( $email ) === $email && ! preg_match( '/[\r\n\x00,;<>]/', $email ) && false !== is_email( $email );
	}

	/**
	 * Creates a safe recipient failure without exposing mailbox values.
	 *
	 * @since 0.1.0
	 * @param string $code Fixed safe code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe refusal.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The notification recipient or sender configuration is unavailable.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
