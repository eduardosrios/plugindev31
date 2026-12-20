<?php
/**
 * Resolves request actors without accepting client-supplied authority.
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
 * Issues and revalidates the current request's trusted actor arrays.
 *
 * @since 0.1.0
 */
final class Pcov_WordPressActorResolver implements Pcov_ActorResolver {
	/**
	 * Guest authority storage, when that workflow is available.
	 *
	 * @var Pcov_GuestRepository|null
	 */
	private ?Pcov_GuestRepository $pcov_guests;

	/**
	 * Verified financial event storage, when available.
	 *
	 * @var Pcov_LedgerRepository|null
	 */
	private ?Pcov_LedgerRepository $pcov_ledger;

	/**
	 * Root-owned scheduled-job lookup.
	 *
	 * @var callable|null
	 */
	private $pcov_jobs;

	/**
	 * Issued actors and the private facts needed to revalidate them.
	 *
	 * @var array<string,array{actor:array,facts:array}>
	 */
	private array $pcov_issued = array();

	/**
	 * Supplies only actual repository and scheduled-job dependencies.
	 *
	 * @since 0.1.0
	 * @param Pcov_GuestRepository|null  $guests Guest scopes; null disables guest resolution.
	 * @param Pcov_LedgerRepository|null $ledger Verified events; null disables provider resolution.
	 * @param callable|null              $jobs Root-owned lookup accepting a job key and returning current facts.
	 */
	public function __construct( ?Pcov_GuestRepository $guests = null, ?Pcov_LedgerRepository $ledger = null, ?callable $jobs = null ) {
		$this->pcov_guests = $guests;
		$this->pcov_ledger = $ledger;
		$this->pcov_jobs   = $jobs;
	}

	/**
	 * Resolves the authenticated WordPress session, never a posted user ID.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Trusted Actor, or a sign-in error.
	 */
	public function pcov_current_user(): array|\WP_Error {
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			return $this->pcov_error( 'pcov_auth_required', __( 'Please sign in to continue.', 'portalcove' ), 401 );
		}
		return $this->pcov_issue( 'user', 'u:' . $user->ID, (int) $user->ID, null, 'portal', is_admin() ? 'native' : 'browser', array() );
	}

	/**
	 * Issues a public actor for a fixed nonprivileged entry purpose.
	 *
	 * @since 0.1.0
	 * @param string $purpose Authentication, registration, form, directory, or content_view.
	 * @return array|\WP_Error Public Actor, or an invalid-purpose error.
	 */
	public function pcov_public( string $purpose ): array|\WP_Error {
		if ( ! in_array( $purpose, array( 'authentication', 'registration', 'form', 'directory', 'content_view' ), true ) ) {
			return $this->pcov_error( 'pcov_invalid_request', __( 'This public action is unavailable.', 'portalcove' ), 400 );
		}
		return $this->pcov_issue( 'public', 'public:' . $purpose, null, null, $purpose, 'browser', array() );
	}

	/**
	 * Resolves one unexpired guest grant bound to the saved form.
	 *
	 * @since 0.1.0
	 * @param string $raw_handle Ephemeral raw handle; never retained or returned here.
	 * @param int    $form_id Saved positive form identifier.
	 * @return array|\WP_Error Guest Actor, or a concealed/expired authority error.
	 */
	public function pcov_guest( string $raw_handle, int $form_id ): array|\WP_Error {
		if ( null === $this->pcov_guests ) {
			return $this->pcov_error( 'pcov_dependency_unavailable', __( 'Guest submissions are unavailable.', 'portalcove' ), 503 );
		}
		if ( $form_id < 1 || ! preg_match( '/\A[A-Za-z0-9_-]{32,256}\z/D', $raw_handle ) ) {
			return $this->pcov_error( 'pcov_not_found', __( 'This submission is unavailable.', 'portalcove' ), 404 );
		}
		$digest = hash( 'sha256', $raw_handle );
		$scope  = $this->pcov_guests->pcov_find_scope_digest( $digest );
		if ( is_wp_error( $scope ) ) {
			return $scope;
		}
		if ( ! is_array( $scope ) || ! $this->pcov_valid_scope( $scope, $form_id ) ) {
			return $this->pcov_error( 'pcov_not_found', __( 'This submission is unavailable or expired.', 'portalcove' ), 404 );
		}
		return $this->pcov_issue(
			'guest',
			'g:' . $scope['id'],
			null,
			$scope['id'],
			'guest_form',
			'browser',
			array(
				'digest' => $digest,
				'scope'  => $scope,
			)
		);
	}

	/**
	 * Resolves a durably verified provider event, never a verified flag.
	 *
	 * @since 0.1.0
	 * @param int $verified_event_ledger_id Persisted verified event identifier.
	 * @return array|\WP_Error Provider Actor, or an unavailable-event error.
	 */
	public function pcov_provider( int $verified_event_ledger_id ): array|\WP_Error {
		if ( null === $this->pcov_ledger ) {
			return $this->pcov_error( 'pcov_dependency_unavailable', __( 'Verified payment processing is unavailable.', 'portalcove' ), 503 );
		}
		if ( $verified_event_ledger_id < 1 ) {
			return $this->pcov_error( 'pcov_invalid_request', __( 'The verified event is invalid.', 'portalcove' ), 400 );
		}
		$event = $this->pcov_ledger->pcov_verified_event( $verified_event_ledger_id );
		if ( is_wp_error( $event ) ) {
			return $event;
		}
		if ( ! is_array( $event ) || ( $event['ledger_id'] ?? null ) !== $verified_event_ledger_id || ! isset( $event['provider_key'], $event['event_id'], $event['order_id'] ) ) {
			return $this->pcov_error( 'pcov_not_found', __( 'The verified event is unavailable.', 'portalcove' ), 404 );
		}
		return $this->pcov_issue( 'provider', 'event:' . $verified_event_ledger_id, null, $verified_event_ledger_id, 'provider_event', 'provider', array( 'event' => $event ) );
	}

	/**
	 * Resolves an actual root-owned scheduled operation and original authority.
	 *
	 * @since 0.1.0
	 * @param string $owned_job_key Stored scheduled operation key.
	 * @return array|\WP_Error Scheduled Actor, or a missing/revoked-job error.
	 */
	public function pcov_scheduled( string $owned_job_key ): array|\WP_Error {
		if ( null === $this->pcov_jobs ) {
			return $this->pcov_error( 'pcov_dependency_unavailable', __( 'This scheduled operation is unavailable.', 'portalcove' ), 503 );
		}
		$job = call_user_func( $this->pcov_jobs, $owned_job_key );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		if ( ! is_array( $job ) || ! isset( $job['id'], $job['operation'], $job['target'] ) || ! is_int( $job['id'] ) || $job['id'] < 1 || ( $job['revoked'] ?? false ) ) {
			return $this->pcov_error( 'pcov_not_found', __( 'This scheduled operation is unavailable.', 'portalcove' ), 404 );
		}
		$user_id = $job['user_id'] ?? null;
		if ( null !== $user_id && ( ! is_int( $user_id ) || $user_id < 1 || ! get_userdata( $user_id ) ) ) {
			return $this->pcov_error( 'pcov_forbidden', __( 'The scheduled authority is unavailable.', 'portalcove' ), 403 );
		}
		return $this->pcov_issue(
			'scheduled',
			'job:' . $job['id'],
			$user_id,
			$job['id'],
			'scheduled_transition',
			'cron',
			array(
				'job_key' => $owned_job_key,
				'job'     => $job,
			)
		);
	}

	/**
	 * Revalidates an actor issued by this request's resolver and returns private facts.
	 *
	 * @since 0.1.0
	 * @param array $actor Internal actor from this resolver.
	 * @return array|\WP_Error Current authority facts; never a public response.
	 */
	public function pcov_revalidate( array $actor ): array|\WP_Error {
		$key = $actor['key'] ?? null;
		if ( ! is_string( $key ) || ! isset( $this->pcov_issued[ $key ] ) || $this->pcov_issued[ $key ]['actor'] !== $actor ) {
			return $this->pcov_error( 'pcov_forbidden', __( 'The request authority is invalid.', 'portalcove' ), 403 );
		}
		$facts = $this->pcov_issued[ $key ]['facts'];
		if ( 'user' === $actor['kind'] && ( get_current_user_id() !== $actor['user_id'] || ! get_userdata( $actor['user_id'] ) ) ) {
			return $this->pcov_error( 'pcov_auth_required', __( 'Please sign in again.', 'portalcove' ), 401 );
		}
		if ( 'guest' === $actor['kind'] ) {
			$scope = $this->pcov_guests->pcov_find_scope_digest( $facts['digest'] );
			if ( is_wp_error( $scope ) ) {
				return $scope;
			}
			if ( ! is_array( $scope ) || ! $this->pcov_valid_scope( $scope, $facts['scope']['form_id'] ) ) {
				return $this->pcov_error( 'pcov_not_found', __( 'This submission is unavailable or expired.', 'portalcove' ), 404 );
			}
			$facts['scope'] = $scope;
		}
		if ( 'provider' === $actor['kind'] ) {
			$event = $this->pcov_ledger->pcov_verified_event( $actor['authority_id'] );
			if ( is_wp_error( $event ) ) {
				return $event;
			}
			if ( ! is_array( $event ) || $event !== $facts['event'] ) {
				return $this->pcov_error( 'pcov_forbidden', __( 'The verified event authority is invalid.', 'portalcove' ), 403 );
			}
		}
		if ( 'scheduled' === $actor['kind'] ) {
			$job = call_user_func( $this->pcov_jobs, $facts['job_key'] );
			if ( is_wp_error( $job ) ) {
				return $job;
			}
			if ( ! is_array( $job ) || $job !== $facts['job'] || ( $job['revoked'] ?? false ) ) {
				return $this->pcov_error( 'pcov_state_conflict', __( 'The scheduled operation has changed.', 'portalcove' ), 409 );
			}
		}
		return $facts;
	}

	/**
	 * Stores a fixed actor envelope and its request-private proof facts.
	 *
	 * @since 0.1.0
	 * @param string   $kind Fixed actor kind.
	 * @param string   $key Server-derived identity key.
	 * @param int|null $user_id Native user or null.
	 * @param int|null $authority_id Stored scope/event/job or null.
	 * @param string   $purpose Fixed purpose.
	 * @param string   $origin Actual entry origin.
	 * @param array    $facts Private current authority facts.
	 * @return array Trusted Actor.
	 */
	private function pcov_issue( string $kind, string $key, ?int $user_id, ?int $authority_id, string $purpose, string $origin, array $facts ): array {
		$actor                     = array(
			'kind'         => $kind,
			'key'          => $key,
			'user_id'      => $user_id,
			'authority_id' => $authority_id,
			'purpose'      => $purpose,
			'origin'       => $origin,
		);
		$this->pcov_issued[ $key ] = array(
			'actor' => $actor,
			'facts' => $facts,
		);
		return $actor;
	}

	/**
	 * Checks the stored scope binding, current state and UTC expiry.
	 *
	 * @since 0.1.0
	 * @param array $scope Repository scope.
	 * @param int   $form_id Required saved form.
	 * @return bool Whether the scope is currently usable.
	 */
	private function pcov_valid_scope( array $scope, int $form_id ): bool {
		if ( ! isset( $scope['id'], $scope['form_id'], $scope['form_revision'], $scope['expires_at'] ) || ! is_int( $scope['id'] ) || $scope['id'] < 1 || $scope['form_id'] !== $form_id || ! is_int( $scope['form_revision'] ) || $scope['form_revision'] < 1 || 'open' !== ( $scope['state'] ?? null ) || ! is_string( $scope['expires_at'] ) ) {
			return false;
		}
		$expires = strtotime( $scope['expires_at'] . ( str_contains( $scope['expires_at'], 'T' ) ? '' : ' UTC' ) );
		return false !== $expires && $expires > time();
	}

	/**
	 * Creates a safe domain error without exposing proof facts.
	 *
	 * @since 0.1.0
	 * @param string $code Prefixed error code.
	 * @param string $message Translated safe explanation.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Structured domain error.
	 */
	private function pcov_error( string $code, string $message, int $status ): \WP_Error {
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
