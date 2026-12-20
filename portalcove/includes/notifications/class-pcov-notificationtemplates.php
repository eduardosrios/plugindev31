<?php
/**
 * Current event templates and safe finite placeholders.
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
 * Stores and renders only selected transactional notification content.
 *
 * @since 0.1.0
 */
final class Pcov_NotificationTemplates {
	/**
	 * Current protected definitions.
	 *
	 * @since 0.1.0
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Fresh configuration policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Recipient-authorized token/context reader.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_context_reader;
	/**
	 * Current public header-image authorization reader.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_image_reader;
	/**
	 * Binds current definitions and an explicit recipient-scoped context reader.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Current definitions.
	 * @param Pcov_Policy               $policy Current policy.
	 * @param callable                  $context_reader Callable(event,recipientReferences,fieldIDs): allowed scalar tokens.
	 * @param callable|null             $image_reader Callable(savedAttachmentID): current authorized public same-origin image URL.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_Policy $policy, callable $context_reader, ?callable $image_reader = null ) {
		$this->pcov_definitions    = $definitions;
		$this->pcov_policy         = $policy;
		$this->pcov_context_reader = \Closure::fromCallable( $context_reader );
		$this->pcov_image_reader   = null === $image_reader ? null : \Closure::fromCallable( $image_reader );
	}

	/**
	 * Returns the finite selected event matrix, without registering a generic bus.
	 *
	 * @since 0.1.0
	 * @return array<string,string> Stable event names and customer labels.
	 */
	public static function pcov_events(): array {
		return array(
			'content.created'                  => __( 'Content created', 'portalcove' ),
			'content.updated'                  => __( 'Content updated', 'portalcove' ),
			'content.submitted'                => __( 'Content submitted for review', 'portalcove' ),
			'content.published'                => __( 'Content published', 'portalcove' ),
			'content.approved'                 => __( 'Content approved', 'portalcove' ),
			'content.denied'                   => __( 'Content rejected', 'portalcove' ),
			'content.trashed'                  => __( 'Content moved to trash', 'portalcove' ),
			'content.scheduled'                => __( 'Content scheduled', 'portalcove' ),
			'content.expired'                  => __( 'Content expired', 'portalcove' ),
			'account.requested'                => __( 'Account review requested', 'portalcove' ),
			'account.registered'               => __( 'Account registered', 'portalcove' ),
			'account.approved'                 => __( 'Account approved', 'portalcove' ),
			'account.denied'                   => __( 'Account denied', 'portalcove' ),
			'account.verification_requested'   => __( 'Account email verification requested', 'portalcove' ),
			'account.verified'                 => __( 'Account email verified', 'portalcove' ),
			'account.password_reset_requested' => __( 'Password reset requested', 'portalcove' ),
			'account.password_changed'         => __( 'Password changed', 'portalcove' ),
			'guest.verification_requested'     => __( 'Submission email verification requested', 'portalcove' ),
			'billing.payment_accepted'         => __( 'Payment accepted', 'portalcove' ),
			'billing.payment_failed'           => __( 'Payment failed', 'portalcove' ),
			'billing.subscription_activated'   => __( 'Subscription activated', 'portalcove' ),
			'billing.subscription_renewed'     => __( 'Subscription renewed', 'portalcove' ),
			'billing.subscription_expiring'    => __( 'Subscription expiring', 'portalcove' ),
			'billing.subscription_expired'     => __( 'Subscription expired', 'portalcove' ),
			'billing.subscription_cancelled'   => __( 'Subscription cancelled', 'portalcove' ),
			'billing.subscription_suspended'   => __( 'Subscription suspended', 'portalcove' ),
			'billing.subscription_reactivated' => __( 'Subscription reactivated', 'portalcove' ),
			'message.received'                 => __( 'Private message received', 'portalcove' ),
		);
	}

	/**
	 * Returns allowed ordinary placeholders; secret action URLs are event-restricted.
	 *
	 * @since 0.1.0
	 * @param string $event Fixed selected event.
	 * @param array  $fields Explicit stable custom-field IDs.
	 * @return string[] Allowed placeholder names.
	 */
	public static function pcov_tokens( string $event, array $fields = array() ): array {
		$tokens = array( 'site_name', 'site_url', 'author_name', 'recipient_name', 'record_title', 'record_url', 'record_id', 'status', 'previous_status', 'form_title', 'decision_reason', 'scheduled_at', 'expires_at', 'plan_name', 'amount', 'currency' );
		if ( in_array( $event, array( 'account.password_reset_requested', 'account.verification_requested', 'guest.verification_requested' ), true ) ) {
			$tokens[] = 'action_url';
		}
		foreach ( $fields as $field ) {
			$tokens[] = 'field.' . $field;
			$tokens[] = 'label.' . $field;
		}
		return $tokens;
	}

	/**
	 * Validates one complete bounded template payload before persistence or use.
	 *
	 * @since 0.1.0
	 * @param array $payload Unslashed configuration payload.
	 * @return array|\WP_Error Strict validated payload or refusal.
	 */
	public function pcov_validate( array $payload ): array|\WP_Error {
		$payload['attachments'] = $payload['attachments'] ?? array();
		$payload['route']       = $payload['route'] ?? null;
		$keys                   = array( 'label', 'event', 'enabled', 'form_ids', 'roles', 'subject', 'body', 'format', 'recipients', 'field_ids', 'attachments', 'route' );
		if ( array_diff( array_keys( $payload ), $keys ) || array_diff( $keys, array_keys( $payload ) ) || ! is_string( $payload['label'] ) || '' === trim( $payload['label'] ) || 200 < strlen( $payload['label'] ) || ! is_string( $payload['event'] ) || ! isset( self::pcov_events()[ $payload['event'] ] ) || ! is_bool( $payload['enabled'] ) || ! is_string( $payload['subject'] ) || '' === trim( $payload['subject'] ) || 250 < strlen( $payload['subject'] ) || preg_match( '/[\r\n\x00]/', $payload['subject'] ) || ! is_string( $payload['body'] ) || '' === trim( $payload['body'] ) || 65536 < strlen( $payload['body'] ) || ! in_array( $payload['format'], array( 'plain', 'html' ), true ) || ! is_array( $payload['form_ids'] ) || ! array_is_list( $payload['form_ids'] ) || 100 < count( $payload['form_ids'] ) || ! is_array( $payload['roles'] ) || ! array_is_list( $payload['roles'] ) || 50 < count( $payload['roles'] ) || ! is_array( $payload['field_ids'] ) || ! array_is_list( $payload['field_ids'] ) || 100 < count( $payload['field_ids'] ) ) {
			return $this->pcov_error( 'pcov_notification_template_invalid', 400 );
		}

		if ( ! is_array( $payload['attachments'] ) || ! array_is_list( $payload['attachments'] ) || 2 < count( $payload['attachments'] ) || count( array_unique( $payload['attachments'], SORT_REGULAR ) ) !== count( $payload['attachments'] ) ) {
			return $this->pcov_error( 'pcov_notification_attachment_invalid', 400 );
		}

		if ( null !== $payload['route'] ) {
			$route = $payload['route'];
			if ( ! is_array( $route ) || array_diff( array_keys( $route ), array( 'field_id', 'choice_values' ) ) || ! is_string( $route['field_id'] ?? null ) || ! preg_match( '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $route['field_id'] ) || preg_match( '/(?:password|secret|token|authorization|credential|user_pass)/i', $route['field_id'] ) || ! is_array( $route['choice_values'] ?? null ) || ! array_is_list( $route['choice_values'] ) || array() === $route['choice_values'] || 100 < count( $route['choice_values'] ) ) {
				return $this->pcov_error( 'pcov_notification_route_invalid', 400 );
			}
			foreach ( $route['choice_values'] as $choice ) {
				if ( ! is_string( $choice ) || '' === $choice || 200 < strlen( $choice ) || preg_match( '/[\r\n\x00]/', $choice ) ) {
					return $this->pcov_error( 'pcov_notification_route_invalid', 400 ); }
			}
			$payload['route']['choice_values'] = array_values( array_unique( $route['choice_values'] ) );
		}
		foreach ( $payload['attachments'] as $attachment ) {
			if ( ! is_string( $attachment ) || ! in_array( $attachment, array( 'submission_receipt', 'transaction_invoice' ), true ) ) {
				return $this->pcov_error( 'pcov_notification_attachment_invalid', 400 );
			}
		}
		foreach ( $payload['form_ids'] as $id ) {
			if ( ! is_int( $id ) || 1 > $id || 9007199254740991 < $id ) {
				return $this->pcov_error( 'pcov_notification_template_invalid', 400 );
			}
		}

		foreach ( $payload['roles'] as $role ) {
			if ( ! is_string( $role ) || ! preg_match( '/^[a-z0-9_]{1,64}$/D', $role ) || null === get_role( $role ) ) {
				return $this->pcov_error( 'pcov_notification_role_invalid', 400 );
			}
		}

		foreach ( $payload['field_ids'] as $field ) {
			if ( ! is_string( $field ) || ! preg_match( '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $field ) || preg_match( '/(?:password|secret|token|authorization|credential|user_pass)/i', $field ) ) {
				return $this->pcov_error( 'pcov_notification_field_invalid', 400 );
			}
		}

		if ( ! is_array( $payload['recipients'] ) ) {
			return $this->pcov_error( 'pcov_notification_recipients_invalid', 400 );
		}
		$recipients = Pcov_NotificationRecipients::pcov_validate( $payload['recipients'] );
		if ( is_wp_error( $recipients ) ) {
			return $recipients;
		}
		$payload['recipients'] = $recipients;
		if ( str_contains( $payload['subject'] . $payload['body'], '{{action_url}}' ) && ( ( array( array( 'kind' => 'subject' ) ) !== $payload['recipients']['to'] && array(
			array(
				'kind' => 'subject',
				'id'   => null,
			),
		) !== $payload['recipients']['to'] ) || array() !== $payload['recipients']['cc'] || array() !== $payload['recipients']['bcc'] ) ) {
			return $this->pcov_error( 'pcov_notification_action_recipient_invalid', 403 );
		}
		$allowed = self::pcov_tokens( $payload['event'], $payload['field_ids'] );
		foreach ( array( 'subject', 'body' ) as $key ) {
			preg_match_all( '/\{\{([^{}]*)\}\}/', $payload[ $key ], $matches );
			foreach ( $matches[1] as $name ) {
				if ( ! in_array( $name, $allowed, true ) ) {
					return $this->pcov_error( 'pcov_notification_placeholder_invalid', 400 );
				}
			}
			$left = preg_replace( '/\{\{[^{}]*\}\}/', '', $payload[ $key ] );
			if ( str_contains( $left, '{{' ) || str_contains( $left, '}}' ) ) {
				return $this->pcov_error( 'pcov_notification_placeholder_invalid', 400 );
			}
		}

		$payload['label']   = sanitize_text_field( $payload['label'] );
		$payload['subject'] = sanitize_text_field( $payload['subject'] );
		if ( '' === trim( $payload['label'] ) || '' === trim( $payload['subject'] ) ) {
			return $this->pcov_error( 'pcov_notification_template_invalid', 400 );
		}
		$payload['form_ids']  = array_values( array_unique( $payload['form_ids'] ) );
		$payload['roles']     = array_values( array_unique( $payload['roles'] ) );
		$payload['field_ids'] = array_values( array_unique( $payload['field_ids'] ) );
		if ( 'html' === $payload['format'] ) {
			$clean = wp_kses( $payload['body'], self::pcov_html() );
			if ( $clean !== $payload['body'] ) {
				return $this->pcov_error( 'pcov_notification_html_invalid', 400 );
			}
		} elseif ( wp_strip_all_tags( $payload['body'] ) !== $payload['body'] ) {
			return $this->pcov_error( 'pcov_notification_plain_invalid', 400 );
		}

		return $payload;
	}

	/**
	 * Saves current authorized template content through revisioned definitions.
	 *
	 * @since 0.1.0
	 * @param array $actor Current server actor.
	 * @param array $draft Complete definition draft.
	 * @param array $context Server-issued save context.
	 * @return array|\WP_Error Current saved definition or failure.
	 */
	public function pcov_save( array $actor, array $draft, array $context ): array|\WP_Error {
		if ( 'notification_template' !== ( $draft['kind'] ?? null ) || ! in_array( $draft['state'] ?? null, array( 'enabled', 'disabled', 'draft' ), true ) || ! is_array( $draft['payload'] ?? null ) || ! array_key_exists( 'id', $draft ) || ! array_key_exists( 'revision', $draft ) || array_diff( array_keys( $draft ), array( 'kind', 'id', 'revision', 'schema_version', 'state', 'payload' ) ) ) {
			return $this->pcov_error( 'pcov_notification_template_invalid', 400 );
		}

		if ( ( null !== $draft['id'] && ( ! is_int( $draft['id'] ) || 1 > $draft['id'] ) ) || ( null !== $draft['revision'] && ( ! is_int( $draft['revision'] ) || 1 > $draft['revision'] ) ) || ( null === $draft['id'] ) !== ( null === $draft['revision'] ) ) {
			return $this->pcov_error( 'pcov_notification_template_invalid', 400 );
		}

		$payload = $this->pcov_validate( $draft['payload'] );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$target   = array(
			'kind'     => 'definition',
			'id'       => $draft['id'],
			'type'     => 'notification_template',
			'revision' => $draft['revision'],
		);
		$decision = $this->pcov_policy->pcov_decide( $actor, 'pcov_definition_save', $target, $context );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}

		if ( null !== $draft['id'] ) {
			$current = $this->pcov_definitions->pcov_get_definition( 'notification_template', $draft['id'] );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			if ( null === $current || $current['revision'] !== $draft['revision'] ) {
				return $this->pcov_error( 'pcov_notification_template_stale', 409 );
			}
		}

		$draft['payload']        = $payload;
		$draft['schema_version'] = 1;
		return $this->pcov_definitions->pcov_cas_definition( $draft, $draft['revision'] );
	}

	/**
	 * Saves only notification routing/header choices, preserving SMTP/queue and unrelated settings.
	 *
	 * @since 0.1.0
	 * @param array $actor Current configuration owner actor.
	 * @param array $patch Complete event/routing patch only.
	 * @param int   $expected_revision Current notifications settings revision.
	 * @param array $context Server-issued settings save context.
	 * @return array|\WP_Error Saved revisioned settings or refusal.
	 */
	public function pcov_save_routing( array $actor, array $patch, int $expected_revision, array $context ): array|\WP_Error {
		if ( array_diff( array_keys( $patch ), array( 'events', 'site_from', 'site_from_name', 'approved_addresses', 'branding' ) ) || ! isset( $patch['events'], $patch['site_from'], $patch['site_from_name'], $patch['approved_addresses'] ) || ! is_array( $patch['events'] ) || array_diff( array_keys( $patch['events'] ), array_keys( self::pcov_events() ) ) || ! is_string( $patch['site_from'] ) || false === is_email( $patch['site_from'] ) || preg_match( '/[\r\n\x00,;<>]/', $patch['site_from'] ) || trim( $patch['site_from'] ) !== $patch['site_from'] || ! is_string( $patch['site_from_name'] ) || 200 < strlen( $patch['site_from_name'] ) || preg_match( '/[\r\n\x00<>]/', $patch['site_from_name'] ) || ! is_array( $patch['approved_addresses'] ) || 50 < count( $patch['approved_addresses'] ) ) {
			return $this->pcov_error( 'pcov_notification_routing_invalid', 400 );
		}

		if ( array_key_exists( 'branding', $patch ) ) {
			$branding = $this->pcov_branding( $patch['branding'] );
			if ( is_wp_error( $branding ) ) {
				return $branding; }
			$patch['branding'] = $branding;
		}
		foreach ( $patch['approved_addresses'] as $key => $email ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $key ) || ! is_string( $email ) || false === is_email( $email ) || 254 < strlen( $email ) || trim( $email ) !== $email || preg_match( '/[\r\n\x00,;<>]/', $email ) ) {
				return $this->pcov_error( 'pcov_notification_routing_invalid', 400 );
			}
		}

		foreach ( $patch['events'] as $name => $configuration ) {
			if ( ! is_array( $configuration ) || array_diff( array_keys( $configuration ), array( 'enabled', 'template_ids' ) ) || ! is_bool( $configuration['enabled'] ?? null ) || ! is_array( $configuration['template_ids'] ?? null ) || ! array_is_list( $configuration['template_ids'] ) || 100 < count( $configuration['template_ids'] ) ) {
				return $this->pcov_error( 'pcov_notification_routing_invalid', 400 );
			}
			foreach ( $configuration['template_ids'] as $id ) {
				if ( ! is_int( $id ) || 1 > $id ) {
						return $this->pcov_error( 'pcov_notification_routing_invalid', 400 );
				}
				$template = $this->pcov_definitions->pcov_get_definition( 'notification_template', $id );
				if ( is_wp_error( $template ) ) {
					return $template;
				}
				if ( null === $template || ( $template['payload']['event'] ?? null ) !== $name ) {
					return $this->pcov_error( 'pcov_notification_routing_invalid', 400 );
				}
			}
		}

		$target  = array(
			'kind'     => 'definition',
			'id'       => null,
			'type'     => 'notifications',
			'revision' => $expected_revision,
		);
		$allowed = $this->pcov_policy->pcov_decide( $actor, 'pcov_settings_save', $target, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		return $this->pcov_definitions->pcov_cas_settings(
			'notifications',
			array(
				'values'         => $patch,
				'secret_updates' => array(),
				'clear_secrets'  => array(),
			),
			$expected_revision
		);
	}

	/**
	 * Reads and validates a currently enabled template against an accepted event.
	 *
	 * @since 0.1.0
	 * @param int   $id Protected template ID.
	 * @param array $event Fresh trusted accepted event.
	 * @return array|\WP_Error Current applicable template definition.
	 */
	public function pcov_load( int $id, array $event ): array|\WP_Error {
		$definition = $this->pcov_definitions->pcov_get_definition( 'notification_template', $id );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}
		if ( null === $definition || 'enabled' !== $definition['state'] ) {
			return $this->pcov_error( 'pcov_notification_disabled', 409 );
		}
		$payload = $this->pcov_validate( $definition['payload'] );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}
		if ( ! $payload['enabled'] || ( $event['name'] ?? null ) !== $payload['event'] || ( array() !== $payload['form_ids'] && ! in_array( $event['form_id'] ?? null, $payload['form_ids'], true ) ) || ( array() !== $payload['roles'] && array() === array_intersect( $payload['roles'], $event['context']['subject_roles'] ?? array() ) ) ) {
			return $this->pcov_error( 'pcov_notification_disabled', 409 );
		}
		if ( null !== $payload['route'] ) {
			$current = $event['context']['routing_values'][ $payload['route']['field_id'] ] ?? null;
			$current = is_string( $current ) ? array( $current ) : $current;
			if ( ! is_array( $current ) || ! array_is_list( $current ) || array() === $current || 100 < count( $current ) ) {
				return $this->pcov_error( 'pcov_notification_disabled', 409 ); }
			$matched = false;
			foreach ( $current as $choice ) {
				if ( ! is_string( $choice ) ) {
					return $this->pcov_error( 'pcov_notification_disabled', 409 ); }
				$matched = $matched || in_array( $choice, $payload['route']['choice_values'], true );
			}
			if ( ! $matched ) {
				return $this->pcov_error( 'pcov_notification_disabled', 409 ); }
		}
		return $definition;
	}

	/**
	 * Renders only allowed recipient-scoped scalar values, with no PHP or shortcode execution.
	 *
	 * @since 0.1.0
	 * @param array $definition Current validated template.
	 * @param array $event Fresh accepted event, including ephemeral action URL only when applicable.
	 * @param array $recipients Actual intended recipient references including CC/BCC.
	 * @return array|\WP_Error Ephemeral subject/body/format; never journal this result.
	 */
	public function pcov_render( array $definition, array $event, array $recipients ): array|\WP_Error {
		$payload = $this->pcov_validate( $definition['payload'] );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}
		preg_match_all( '/\{\{([^{}]*)\}\}/', $payload['subject'] . $payload['body'], $matches );
		$requested = array_values( array_unique( $matches[1] ) );
		$tokens    = ( $this->pcov_context_reader )( $event, $recipients, $payload['field_ids'], $requested );
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}
		if ( ! is_array( $tokens ) || array_diff( array_keys( $tokens ), self::pcov_tokens( $event['name'], $payload['field_ids'] ) ) ) {
			return $this->pcov_error( 'pcov_notification_context_invalid', 403 );
		}

		$substitutions      = array();
		$html_substitutions = array();
		foreach ( $tokens as $key => $value ) {
			if ( ! is_scalar( $value ) || is_float( $value ) || 65536 < strlen( (string) $value ) ) {
				return $this->pcov_error( 'pcov_notification_context_invalid', 403 );
			}
			$value = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
			if ( in_array( $key, array( 'site_url', 'record_url', 'action_url' ), true ) && '' !== $value && ! $this->pcov_local_url( $value ) ) {
				return $this->pcov_error( 'pcov_notification_link_invalid', 403 );
			}
			$substitutions[ '{{' . $key . '}}' ]      = $value;
			$html_substitutions[ '{{' . $key . '}}' ] = esc_html( $value );
		}

		foreach ( array( 'subject', 'body' ) as $key ) {
			preg_match_all( '/\{\{([^{}]*)\}\}/', $payload[ $key ], $matches );
			foreach ( $matches[1] as $name ) {
				if ( ! array_key_exists( $name, $tokens ) ) {
					return $this->pcov_error( 'pcov_notification_context_unavailable', 409 );
				}
			}
		}

		$subject = strtr( $payload['subject'], $substitutions );
		if ( preg_match( '/[\r\n\x00]/', $subject ) || 998 < strlen( $subject ) ) {
			return $this->pcov_error( 'pcov_notification_header_invalid', 400 );
		}

		$body = strtr( $payload['body'], 'html' === $payload['format'] ? $html_substitutions : $substitutions );
		if ( 'html' === $payload['format'] ) {
			$body     = nl2br( wp_kses( $body, self::pcov_html() ), false );
			$settings = $this->pcov_definitions->pcov_get_settings( 'notifications' );
			if ( is_wp_error( $settings ) ) {
				return $settings; }
			$branding = $this->pcov_branding( $settings['values']['branding'] ?? self::pcov_branding_defaults() );
			if ( is_wp_error( $branding ) ) {
				return $branding; }
			if ( $branding['enabled'] ) {
				$image = '';
				if ( null !== $branding['header_image_id'] ) {
					if ( null === $this->pcov_image_reader ) {
						return $this->pcov_error( 'pcov_notification_image_unconfigured', 503 ); }
					$url = ( $this->pcov_image_reader )( $branding['header_image_id'] );
					if ( is_wp_error( $url ) ) {
						return $url; }
					if ( ! is_string( $url ) || ! $this->pcov_local_url( $url ) ) {
						return $this->pcov_error( 'pcov_notification_image_invalid', 403 ); }
					$image = '<img src="' . esc_url( $url ) . '" alt="" style="max-width:100%;height:auto;">';
				}
				$body = '<div style="background-color:' . esc_attr( $branding['background_color'] ) . ';padding:24px;"><div style="max-width:640px;margin:0 auto;"><div style="background-color:' . esc_attr( $branding['base_color'] ) . ';padding:24px;color:#ffffff;">' . $image . '<h2>' . esc_html( $branding['header_text'] ) . '</h2></div><div style="background-color:' . esc_attr( $branding['body_background_color'] ) . ';color:' . esc_attr( $branding['body_text_color'] ) . ';padding:24px;">' . $body . '</div><div style="padding:16px;color:' . esc_attr( $branding['body_text_color'] ) . ';background-color:' . esc_attr( $branding['body_background_color'] ) . ';">' . nl2br( esc_html( $branding['footer_text'] ), false ) . '</div></div></div>';
			}
		}
		if ( 262144 < strlen( $body ) ) {
			return $this->pcov_error( 'pcov_notification_message_too_large', 400 );
		}
		return array(
			'subject' => $subject,
			'body'    => $body,
			'format'  => $payload['format'],
		);
	}

	/**
	 * Returns the optional fixed transactional email layout defaults.
	 *
	 * @since 0.1.0
	 * @return array Current bounded branding defaults, disabled until selected.
	 */
	public static function pcov_branding_defaults(): array {
		return array(
			'enabled'               => false,
			'header_image_id'       => null,
			'header_text'           => '',
			'footer_text'           => '',
			'base_color'            => '#1047dc',
			'background_color'      => '#f2f4f7',
			'body_background_color' => '#ffffff',
			'body_text_color'       => '#202830',
		);
	}

	/**
	 * Validates colors, literal header/footer text and a saved public media selection.
	 *
	 * @since 0.1.0
	 * @param mixed $branding Complete optional layout configuration.
	 * @return array|\WP_Error Validated finite configuration or refusal.
	 */
	private function pcov_branding( mixed $branding ): array|\WP_Error {
		$defaults = self::pcov_branding_defaults();
		if ( ! is_array( $branding ) || array_diff( array_keys( $branding ), array_keys( $defaults ) ) || array_diff( array_keys( $defaults ), array_keys( $branding ) ) || ! is_bool( $branding['enabled'] ) || ( null !== $branding['header_image_id'] && ( ! is_int( $branding['header_image_id'] ) || 1 > $branding['header_image_id'] || 9007199254740991 < $branding['header_image_id'] ) ) ) {
			return $this->pcov_error( 'pcov_notification_branding_invalid', 400 );
		}
		foreach ( array( 'header_text', 'footer_text' ) as $key ) {
			if ( ! is_string( $branding[ $key ] ) || 1000 < strlen( $branding[ $key ] ) || str_contains( $branding[ $key ], "\x00" ) || wp_strip_all_tags( $branding[ $key ] ) !== $branding[ $key ] || str_contains( $branding[ $key ], '{{' ) || str_contains( $branding[ $key ], '}}' ) ) {
				return $this->pcov_error( 'pcov_notification_branding_invalid', 400 );
			}
		}
		foreach ( array( 'base_color', 'background_color', 'body_background_color', 'body_text_color' ) as $key ) {
			if ( ! is_string( $branding[ $key ] ) || ! preg_match( '/^#[a-fA-F0-9]{6}$/D', $branding[ $key ] ) ) {
				return $this->pcov_error( 'pcov_notification_branding_invalid', 400 );
			}
			$branding[ $key ] = strtolower( $branding[ $key ] );
		}
		return $branding;
	}

	/**
	 * Limits authored email HTML to simple content, not a layout/campaign designer.
	 *
	 * @since 0.1.0
	 * @return array<string,array<string,bool>> Allowed content tags.
	 */
	private static function pcov_html(): array {
		return array(
			'p'          => array(),
			'br'         => array(),
			'strong'     => array(),
			'em'         => array(),
			'ul'         => array(),
			'ol'         => array(),
			'li'         => array(),
			'a'          => array(
				'href'  => true,
				'title' => true,
			),
			'h2'         => array(),
			'h3'         => array(),
			'blockquote' => array(),
		);
	}

	/**
	 * Restricts contextual links to the actual current site origin.
	 *
	 * @since 0.1.0
	 * @param string $url Trusted candidate link.
	 * @return bool Whether its origin and URL syntax are valid.
	 */
	private function pcov_local_url( string $url ): bool {
		$parsed = wp_parse_url( $url );
		$site   = wp_parse_url( home_url( '/' ) );
		return is_array( $parsed ) && is_array( $site ) && in_array( $parsed['scheme'] ?? null, array( 'http', 'https' ), true ) && strtolower( $parsed['host'] ?? '' ) === strtolower( $site['host'] ?? '' ) && ( $parsed['port'] ?? null ) === ( $site['port'] ?? null ) && ( $parsed['scheme'] ?? null ) === ( $site['scheme'] ?? null ) && ! isset( $parsed['user'] ) && ! isset( $parsed['pass'] ) && ! preg_match( '/[\r\n\x00]/', $url );
	}

	/**
	 * Returns neutral notification configuration errors.
	 *
	 * @since 0.1.0
	 * @param string $code Finite safe code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Safe failure.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The notification template or its allowed context is unavailable.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
