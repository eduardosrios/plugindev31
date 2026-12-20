<?php
/**
 * Owned stored publication and expiry events with explicit recovery.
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
 * Stores only selected content lifecycle jobs and never replays uncertain effects.
 *
 * @since 0.1.0
 */
final class Pcov_WorkflowLifecycle {
	/**
	 * Current saved form loader.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Root-owned current-authority transition callback.
	 *
	 * @since 0.1.0
	 * @var \Closure
	 */
	private \Closure $pcov_transition;
	/**
	 * Direct selected author-notice handoff.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_notice;

	/**
	 * Constructs stored lifecycle handling without registering cron globally.
	 *
	 * @since 0.1.0
	 * @param Pcov_FormService $forms Current trusted form loader.
	 * @param callable         $transition Root callback resolves current scheduled authority and calls content transition.
	 * @param callable|null    $notice Optional deduplicated author-expiry notice callback.
	 */
	public function __construct( Pcov_FormService $forms, callable $transition, ?callable $notice = null ) {
		$this->pcov_forms      = $forms;
		$this->pcov_transition = \Closure::fromCallable( $transition );
		$this->pcov_notice     = null === $notice ? null : \Closure::fromCallable( $notice );
	}

	/**
	 * Persists explicit lifecycle changes and schedules only a real positive event.
	 *
	 * @since 0.1.0
	 * @param int   $post_id Actual saved post.
	 * @param array $form Current trusted form.
	 * @param array $decision Current workflow decision.
	 * @param array $context Server operation context.
	 * @param bool  $creating Whether this command created the native object.
	 * @return true|\WP_Error True after durable event/schedule persistence.
	 */
	public function pcov_persist( int $post_id, array $form, array $decision, array $context, bool $creating ): true|\WP_Error {
		$previous = get_post_meta( $post_id, '_pcov_lifecycle', true );
		if ( ! $creating && true === ( $decision['preserve_lifecycle'] ?? false ) && true !== ( $decision['clear_schedule'] ?? false ) ) {
			return true;
		}
		if ( is_array( $previous ) && isset( $previous['generation'] ) ) {
			wp_clear_scheduled_hook( 'pcov_apply_scheduled_transition', array( $post_id, $previous['generation'] ) );
		}
		$events = is_array( $previous ) ? ( $previous['events'] ?? array() ) : array();
		if ( true === ( $decision['clear_schedule'] ?? false ) ) {
			unset( $events['publish'] );
		} elseif ( null !== ( $decision['schedule_at'] ?? null ) ) {
			$events['publish'] = array(
				'at'           => $decision['schedule_at'],
				'status'       => 'publish',
				'state'        => 'pending',
				'operation_id' => wp_generate_uuid4(),
			);
		}
		if ( array_key_exists( 'expiry', $decision ) && true !== ( $decision['preserve_lifecycle'] ?? false ) ) {
			unset( $events['expire'] );
			if ( is_array( $decision['expiry'] ) ) {
				$events['expire'] = array_merge(
					$decision['expiry'],
					array(
						'state'        => 'pending',
						'operation_id' => wp_generate_uuid4(),
					)
				);
			}
		}
		$stored = array(
			'generation'          => wp_generate_uuid4(),
			'form_id'             => $form['form_id'],
			'form_revision'       => $form['revision'],
			'source_operation_id' => $context['operation_id'],
			'events'              => $events,
		);
		update_post_meta( $post_id, '_pcov_lifecycle', $stored );
		if ( get_post_meta( $post_id, '_pcov_lifecycle', true ) !== $stored ) {
			return new \WP_Error( 'pcov_lifecycle_persistence', __( 'The content schedule could not be saved.', 'portalcove' ), array( 'status' => 503 ) );
		}
		return $this->pcov_schedule( $post_id, $stored );
	}

	/**
	 * Runs one current stored event after the root has registered the exact hook.
	 *
	 * @since 0.1.0
	 * @param int    $post_id Stored native post ID.
	 * @param string $generation Stored lifecycle generation, never a posted command.
	 * @return array|\WP_Error Event result or explicit stale/blocked/reconciliation error.
	 */
	public function pcov_run( int $post_id, string $generation ): array|\WP_Error {
		$stored = get_post_meta( $post_id, '_pcov_lifecycle', true );
		if ( ! is_array( $stored ) || ( $stored['generation'] ?? null ) !== $generation || ! get_post( $post_id ) ) {
			return new \WP_Error( 'pcov_schedule_stale', __( 'This content schedule is no longer current.', 'portalcove' ), array( 'status' => 409 ) );
		}
		$form = $this->pcov_forms->pcov_load( $stored['form_id'], $stored['form_revision'] );
		if ( is_wp_error( $form ) || 'enabled' !== ( $form['status'] ?? null ) ) {
			return new \WP_Error( 'pcov_schedule_stale', __( 'The content form changed. Review its schedule before continuing.', 'portalcove' ), array( 'status' => 409 ) );
		}
		$results = array();
		foreach ( array( 'publish', 'expire' ) as $kind ) {
			$event = $stored['events'][ $kind ] ?? null;
			if ( ! is_array( $event ) || 'pending' !== $event['state'] || $event['at'] > time() ) {
				continue;
			}
			if ( 'expire' === $kind && true !== ( $form['workflow']['expiry']['enabled'] ?? false ) ) {
				$previous                           = $stored;
				$stored['events'][ $kind ]['state'] = 'cancelled';
				if ( ! update_post_meta( $post_id, '_pcov_lifecycle', $stored, $previous ) ) {
					return new \WP_Error( 'pcov_schedule_stale', __( 'This content schedule changed.', 'portalcove' ), array( 'status' => 409 ) );
				}
				continue;
			}
			$previous                           = $stored;
			$stored['events'][ $kind ]['state'] = 'processing';
			if ( ! update_post_meta( $post_id, '_pcov_lifecycle', $stored, $previous ) ) {
				return new \WP_Error( 'pcov_schedule_claimed', __( 'This scheduled action is already being handled.', 'portalcove' ), array( 'status' => 409 ) );
			}
			$processing = $stored;
			try {
				$result = 'expire' === $kind && true === ( $event['keep_published'] ?? false ) ? array( 'effect' => 'unchanged' ) : ( $this->pcov_transition )(
					$post_id,
					$event['status'],
					$form,
					array(
						'operation_id'   => $event['operation_id'],
						'lifecycle_kind' => $kind,
						'generation'     => $generation,
					)
				);
				if ( is_wp_error( $result ) ) {
					$stored['events'][ $kind ]['state'] = 'needs_reconciliation';
					update_post_meta( $post_id, '_pcov_lifecycle', $stored, $processing );
					return $result;
				}
				$stored['events'][ $kind ]['state'] = 'completed';
				if ( ! update_post_meta( $post_id, '_pcov_lifecycle', $stored, $processing ) ) {
					return new \WP_Error(
						'pcov_schedule_uncertain',
						__( 'The scheduled action needs its result checked before continuing.', 'portalcove' ),
						array(
							'status'    => 409,
							'retryable' => false,
						)
					);
				}
				if ( 'expire' === $kind && true === ( $event['notify_author'] ?? false ) ) {
					$completed = $stored;
					if ( null === $this->pcov_notice ) {
						$stored['events'][ $kind ]['notice_state'] = 'setup_required';
					} else {
						$notice                                    = ( $this->pcov_notice )( $post_id, $form, $event['operation_id'] );
						$stored['events'][ $kind ]['notice_state'] = is_wp_error( $notice ) ? 'failed' : 'accepted';
					}
					if ( ! update_post_meta( $post_id, '_pcov_lifecycle', $stored, $completed ) ) {
						return new \WP_Error(
							'pcov_schedule_uncertain',
							__( 'The expiry notice needs its result checked before continuing.', 'portalcove' ),
							array(
								'status'    => 409,
								'retryable' => false,
							)
						);
					}
				}
				$results[ $kind ] = $result;
			} catch ( \Throwable $exception ) {
				$stored['events'][ $kind ]['state'] = 'needs_reconciliation';
				update_post_meta( $post_id, '_pcov_lifecycle', $stored, $processing );
				return new \WP_Error(
					'pcov_schedule_uncertain',
					__( 'This scheduled action needs an administrator to check its result.', 'portalcove' ),
					array(
						'status'    => 409,
						'retryable' => false,
					)
				);
			}
		}
		$scheduled = $this->pcov_schedule( $post_id, $stored );
		return is_wp_error( $scheduled ) ? $scheduled : $results;
	}

	/**
	 * Schedules only the next pending owned event.
	 *
	 * @since 0.1.0
	 * @param int   $post_id Saved native post ID.
	 * @param array $stored Current stored lifecycle generation/events.
	 * @return true|\WP_Error True when disabled/already scheduled, otherwise native scheduling result.
	 */
	private function pcov_schedule( int $post_id, array $stored ): true|\WP_Error {
		$times = array();
		foreach ( $stored['events'] as $event ) {
			if ( 'pending' === $event['state'] && is_int( $event['at'] ) && 0 < $event['at'] ) {
				$times[] = $event['at'];
			}
		}
		if ( ! $times ) {
			return true;
		}
		$args = array( $post_id, $stored['generation'] );
		if ( wp_next_scheduled( 'pcov_apply_scheduled_transition', $args ) ) {
			return true;
		}
		$result = wp_schedule_single_event( max( time() + 1, min( $times ) ), 'pcov_apply_scheduled_transition', $args, true );
		return is_wp_error( $result ) ? $result : ( $result ? true : new \WP_Error( 'pcov_schedule_failed', __( 'The content schedule could not be registered.', 'portalcove' ), array( 'status' => 503 ) ) );
	}
}
