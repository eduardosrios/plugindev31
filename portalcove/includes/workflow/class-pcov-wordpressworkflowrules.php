<?php
/**
 * Configured native content status and workflow decisions.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);

namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-pcov-workflowavailability.php';
require_once __DIR__ . '/class-pcov-workflowlimits.php';
require_once __DIR__ . '/class-pcov-workfloweditlocks.php';

/**
 * Combines policy with current, explicitly supplied workflow facts.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressWorkflowRules implements Pcov_WorkflowRules {
	/**
	 * Current capability and object policy.
	 *
	 * @since 0.1.0
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Read-only approved-count, gate and usage fact resolver.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_facts;
	/**
	 * UTC Unix clock.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_clock;

	/**
	 * Constructs the finite workflow evaluator.
	 *
	 * @since 0.1.0
	 * @param Pcov_Policy   $policy Current capability and scope policy.
	 * @param callable|null $facts Optional server-only fact resolver; missing required facts deny.
	 * @param callable|null $clock Optional deterministic UTC clock; defaults to time().
	 */
	public function __construct( Pcov_Policy $policy, ?callable $facts = null, ?callable $clock = null ) {
		$this->pcov_policy = $policy;
		$this->pcov_facts  = null === $facts ? null : \Closure::fromCallable( $facts );
		$this->pcov_clock  = null === $clock ? static fn(): int => time() : \Closure::fromCallable( $clock );
	}

	/**
	 * Evaluates permitted state, scheduling, locks and required quota buckets.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server-resolved actor.
	 * @param string $operation Fixed native content operation.
	 * @param array  $target Current server-resolved post target.
	 * @param array  $form Reloaded trusted form definition.
	 * @param array  $proposed Internal proposed status/date/discussion values.
	 * @return array|\WP_Error Explicit workflow decision or a refusal.
	 */
	public function pcov_evaluate( array $actor, string $operation, array $target, array $form, array $proposed ): array|\WP_Error {
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			$target,
			array(
				'form_id'       => $form['form_id'] ?? null,
				'form_revision' => $form['revision'] ?? null,
				'form'          => $form,
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$settings = $form['workflow'] ?? array();
		if ( ! is_array( $settings ) ) {
			return $this->pcov_error( 'pcov_invalid_workflow', __( 'The content workflow is invalid.', 'portalcove' ), 422 );
		}
		foreach ( array( 'availability', 'locks', 'schedule', 'expiry', 'gates', 'limits', 'editorial' ) as $key ) {
			if ( isset( $settings[ $key ] ) && ! is_array( $settings[ $key ] ) ) {
				return $this->pcov_error( 'pcov_invalid_workflow', __( 'The content workflow is invalid.', 'portalcove' ), 422 );
			}
		}
		foreach ( array( 'review_required', 'restore_quota_on_permanent_delete' ) as $key ) {
			if ( array_key_exists( $key, $settings ) && ! is_bool( $settings[ $key ] ) ) {
				return $this->pcov_error( 'pcov_invalid_workflow', __( 'The content workflow is invalid.', 'portalcove' ), 422 );
			}
		}
		foreach ( $settings['gates'] ?? array() as $key => $enabled ) {
			if ( ! in_array( $key, array( 'payment', 'account_approval', 'email_verification' ), true ) || ! is_bool( $enabled ) ) {
				return $this->pcov_error( 'pcov_invalid_workflow', __( 'The publication conditions are invalid.', 'portalcove' ), 422 );
			}
		}
		$format = $settings['post_format'] ?? null;
		if ( array_key_exists( 'post_format', $settings ) && ( ! is_string( $format ) || ! in_array( $format, array_merge( array( 'standard' ), get_post_format_slugs() ), true ) || ( 'standard' !== $format && ( ! post_type_supports( $target['type'], 'post-formats' ) || ! current_theme_supports( 'post-formats', $format ) ) ) ) ) {
			return $this->pcov_error( 'pcov_post_format_unavailable', __( 'Choose a post format supported by the current theme and content type.', 'portalcove' ), 422 );
		}
		$facts = null === $this->pcov_facts ? array() : ( $this->pcov_facts )( $actor, $target, $form );
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		if ( ! is_array( $facts ) ) {
			return $this->pcov_error( 'pcov_workflow_unavailable', __( 'The content workflow could not be checked.', 'portalcove' ), 503 );
		}
		$now      = ( $this->pcov_clock )();
		$creating = null === ( $target['id'] ?? null );
		$draft    = 'draft' === ( $proposed['mode'] ?? 'final' );
		$window   = ( new Pcov_WorkflowAvailability() )->pcov_evaluate( $settings['availability'] ?? array(), $now );
		if ( is_wp_error( $window ) && ! $draft ) {
			return $window;
		}
		if ( ! $creating && in_array( $operation, array( 'pcov_content_edit', 'pcov_content_transition', 'pcov_guest_save_draft' ), true ) ) {
			$post = get_post( $target['id'] );
			if ( ! $post instanceof \WP_Post ) {
				return $this->pcov_error( 'pcov_content_missing', __( 'The content could not be found.', 'portalcove' ), 404 );
			}
			$unlock     = get_post_meta( $post->ID, '_pcov_edit_unlock', true );
			$lock_facts = array(
				'post_id'                => $post->ID,
				'user_id'                => $actor['user_id'] ?? null,
				'created_at'             => (int) get_post_time( 'U', true, $post ),
				'administrator_unlocked' => is_array( $unlock ) && ( $unlock['form_revision'] ?? null ) === ( $form['revision'] ?? null ),
			);
			$lock       = ( new Pcov_WorkflowEditLocks() )->pcov_evaluate( $settings['locks'] ?? array(), $lock_facts, $now );
			if ( is_wp_error( $lock ) ) {
				return $lock;
			}
		}
		$initial = $creating || ( true === ( $proposed['initial_submission'] ?? false ) && 'draft' === get_post_status( $target['id'] ) && (string) ( $form['form_id'] ?? 0 ) === (string) get_post_meta( $target['id'], '_pcov_form_id', true ) );
		$default = $initial ? ( $settings['create_status'] ?? 'pending' ) : ( $settings['update_status'] ?? 'preserve' );
		$status  = $draft ? 'draft' : ( $proposed['status'] ?? $default );
		if ( 'preserve' === $status ) {
			$status = get_post_status( $target['id'] );
		}
		$allowed = $settings['allowed_statuses'] ?? array( 'draft', 'pending' );
		if ( ! is_string( $status ) || ! is_array( $allowed ) || ! in_array( $status, $allowed, true ) || ! get_post_status_object( $status ) || ! in_array( $status, $decision['allowed_transitions'] ?? array(), true ) ) {
			return $this->pcov_error( 'pcov_status_denied', __( 'This status is not available for this content.', 'portalcove' ), 403 );
		}
		$public  = get_post_status_object( $status )->public || 'future' === $status;
		$pending = array();
		if ( $public ) {
			$review    = $settings['review_required'] ?? false;
			$threshold = $settings['trusted_after_approved'] ?? null;
			if ( null !== $threshold ) {
				if ( ! is_int( $threshold ) || 0 > $threshold || ! isset( $facts['approved_count'] ) || ! is_int( $facts['approved_count'] ) ) {
					return $this->pcov_error( 'pcov_review_unavailable', __( 'The approval requirement could not be checked.', 'portalcove' ), 503 );
				}
				$review = $review && $facts['approved_count'] < $threshold;
			}
			if ( true === $review && true !== ( $facts['moderation_approved'] ?? false ) ) {
				if ( ! array_key_exists( 'status', $proposed ) && in_array( 'pending', $allowed, true ) && in_array( 'pending', $decision['allowed_transitions'] ?? array(), true ) ) {
					$status = 'pending';
					$public = false;
				} else {
					$pending[] = 'moderation';
				}
			}
			foreach ( array( 'payment', 'account_approval', 'email_verification' ) as $gate ) {
				if ( ! $public || true !== ( $settings['gates'][ $gate ] ?? false ) ) {
					continue;
				}
				if ( ! array_key_exists( $gate, $facts ) || ! is_bool( $facts[ $gate ] ) ) {
					return $this->pcov_error( 'pcov_gate_unavailable', __( 'A required publication condition could not be checked.', 'portalcove' ), 503 );
				}
				if ( false === $facts[ $gate ] ) {
					$pending[] = $gate;
				}
			}
			if ( $pending ) {
				return $this->pcov_error( 'pcov_publication_pending', __( 'This content must satisfy its publication requirements first.', 'portalcove' ), 403 );
			}
		}
		$date = ! $creating && ! array_key_exists( 'post_date', $proposed ) && 'future' !== $status ? array(
			'post_date'   => null,
			'schedule_at' => null,
		) : $this->pcov_date( $settings['schedule'] ?? array(), $proposed, $status, $now );
		if ( is_wp_error( $date ) ) {
			return $date;
		}
		$preserve_lifecycle = ! $creating && true !== ( $proposed['initial_submission'] ?? false ) && ! array_key_exists( 'post_date', $proposed ) && ! array_key_exists( 'expiry_at', $proposed );
		$expiry             = $draft || $preserve_lifecycle ? null : $this->pcov_expiry( $settings['expiry'] ?? array(), $proposed, $facts, $date['schedule_at'] ?? $now );
		if ( is_wp_error( $expiry ) ) {
			return $expiry;
		}
		$buckets = array();
		if ( ! $draft && ( $creating || true === ( $proposed['initial_submission'] ?? false ) ) && true !== ( $facts['already_consumed'] ?? false ) ) {
			$buckets = ( new Pcov_WorkflowLimits() )->pcov_evaluate( $settings['limits'] ?? array(), $facts['usage'] ?? array() );
			if ( is_wp_error( $buckets ) ) {
				return $buckets;
			}
		}
		$comments = $settings['comments'] ?? 'inherit';
		if ( 'user' === $comments ) {
			$comments = $proposed['comment_status'] ?? 'inherit';
		}
		if ( ! in_array( $comments, array( 'inherit', 'open', 'closed' ), true ) ) {
			return $this->pcov_error( 'pcov_invalid_discussion', __( 'The discussion setting is invalid.', 'portalcove' ), 422 );
		}
		return array(
			'status'             => $status,
			'persist_status'     => 'future' === $status ? 'draft' : $status,
			'post_format'        => $format,
			'schedule_at'        => $date['schedule_at'],
			'post_date'          => $date['post_date'],
			'expiry'             => $expiry,
			'comment_status'     => $comments,
			'required_buckets'   => $buckets,
			'pending_gates'      => $pending,
			'mode'               => $draft ? 'draft' : 'final',
			'preserve_lifecycle' => $preserve_lifecycle,
			'clear_schedule'     => true === ( $proposed['clear_schedule'] ?? false ),
		);
	}

	/**
	 * Resolves configured or authorized dates in the site timezone.
	 *
	 * @since 0.1.0
	 * @param array  $settings Trusted schedule policy.
	 * @param array  $proposed Internal requested date.
	 * @param string $status Requested native status.
	 * @param int    $now Current UTC timestamp.
	 * @return array|\WP_Error Publication date and optional scheduled time.
	 */
	private function pcov_date( array $settings, array $proposed, string $status, int $now ): array|\WP_Error {
		$mode  = $settings['mode'] ?? 'ordinary';
		$value = 'fixed' === $mode ? ( $settings['at'] ?? null ) : ( 'user' === $mode ? ( $proposed['post_date'] ?? null ) : null );
		if ( ! in_array( $mode, array( 'ordinary', 'fixed', 'user' ), true ) || ( array_key_exists( 'post_date', $proposed ) && 'user' !== $mode ) ) {
			return $this->pcov_error( 'pcov_date_denied', __( 'A publication date cannot be changed here.', 'portalcove' ), 403 );
		}
		if ( null === $value ) {
			return 'future' === $status ? $this->pcov_error( 'pcov_schedule_required', __( 'Choose a future publication date.', 'portalcove' ), 422 ) : array(
				'post_date'   => null,
				'schedule_at' => null,
			);
		}
		$timestamp = Pcov_WorkflowAvailability::pcov_timestamp( $value );
		if ( is_wp_error( $timestamp ) ) {
			return $timestamp;
		}
		if ( 'future' === $status && $timestamp <= $now ) {
			return $this->pcov_error( 'pcov_schedule_required', __( 'Choose a future publication date.', 'portalcove' ), 422 );
		}
		if ( $timestamp < $now && true !== ( $settings['allow_backdate'] ?? false ) ) {
			return $this->pcov_error( 'pcov_backdate_denied', __( 'Backdating is not enabled for this form.', 'portalcove' ), 403 );
		}
		if ( $timestamp > $now && 'future' !== $status ) {
			return $this->pcov_error( 'pcov_schedule_status', __( 'Use the scheduled publication action for a future date.', 'portalcove' ), 422 );
		}
		return array(
			'post_date'   => $value,
			'schedule_at' => 'future' === $status ? $timestamp : null,
		);
	}

	/**
	 * Resolves an explicit expiry without inventing a default duration.
	 *
	 * @since 0.1.0
	 * @param array $settings Trusted expiry policy.
	 * @param array $proposed Internal permitted user expiry.
	 * @param array $facts Server-resolved entitlement expiry facts.
	 * @param int   $now Current UTC timestamp.
	 * @return array|null|\WP_Error Expiry descriptor, disabled null or an error.
	 */
	private function pcov_expiry( array $settings, array $proposed, array $facts, int $now ): array|null|\WP_Error {
		if ( false === ( $settings['enabled'] ?? false ) ) {
			return null;
		}
		if ( true !== $settings['enabled'] ) {
			return $this->pcov_error( 'pcov_invalid_expiry', __( 'The content expiry is invalid.', 'portalcove' ), 422 );
		}
		$mode = $settings['mode'] ?? 'duration';
		$at   = null;
		if ( 'duration' === $mode ) {
			$seconds = $settings['seconds'] ?? 0;
			if ( ! is_int( $seconds ) || 0 > $seconds || 315360000 < $seconds ) {
				return $this->pcov_error( 'pcov_invalid_expiry', __( 'The content expiry is invalid.', 'portalcove' ), 422 );
			}
			if ( 0 === $seconds ) {
				return null;
			}
			$at = $now + $seconds;
		} elseif ( in_array( $mode, array( 'fixed', 'user', 'plan' ), true ) ) {
			$value = 'fixed' === $mode ? ( $settings['at'] ?? null ) : ( 'user' === $mode ? ( $proposed['expiry_at'] ?? null ) : ( $facts['plan_expiry_at'] ?? null ) );
			if ( null === $value || '' === $value || 0 === $value ) {
				return null;
			}
			$at = Pcov_WorkflowAvailability::pcov_timestamp( $value );
			if ( is_wp_error( $at ) ) {
				return $at;
			}
		} else {
			return $this->pcov_error( 'pcov_invalid_expiry', __( 'The content expiry is invalid.', 'portalcove' ), 422 );
		}
		$status = $settings['status'] ?? 'draft';
		if ( $at <= $now || ! is_string( $status ) || ! get_post_status_object( $status ) || ! in_array( $status, array( 'draft', 'pending', 'private', 'trash' ), true ) ) {
			return $this->pcov_error( 'pcov_invalid_expiry', __( 'Choose a valid expiry and a permitted destination status.', 'portalcove' ), 422 );
		}
		return array(
			'at'             => $at,
			'status'         => $status,
			'keep_published' => true === ( $settings['keep_published'] ?? false ),
			'notify_author'  => true === ( $settings['notify_author'] ?? false ),
		);
	}

	/**
	 * Creates a safe translated workflow refusal.
	 *
	 * @since 0.1.0
	 * @param string $code Stable machine code.
	 * @param string $message Translated customer-safe description.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Workflow refusal.
	 */
	private function pcov_error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			array(
				'status'    => $status,
				'retryable' => 503 === $status,
			)
		);
	}
}
