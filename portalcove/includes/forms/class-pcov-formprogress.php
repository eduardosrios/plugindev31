<?php
/**
 * Bounded server-side unfinished form progress without password persistence.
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
 * Keeps optional unfinished values separate from native drafts and final commands.
 *
 * @since 0.1.0
 */
final class Pcov_FormProgress {
	/**
	 * Current saved forms and typed validation.
	 *
	 * @since 0.1.0
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;

	/**
	 * Constructs the real validator dependency.
	 *
	 * @since 0.1.0
	 * @param Pcov_FormService $forms Current forms and policy-backed validator.
	 */
	public function __construct( Pcov_FormService $forms ) {
		$this->pcov_forms = $forms;
	}

	/**
	 * Saves a bounded draft-validated nonsecret progress snapshot.
	 *
	 * Progress is nonauthoritative. Concurrent isolated tabs use last completed
	 * snapshot semantics, never an object revision or final command permission.
	 * The root transport authenticates the actor and derives the target anew.
	 *
	 * @since 0.1.0
	 * @param array  $actor Root-resolved current actor.
	 * @param int    $form_id Saved form.
	 * @param int    $form_revision Current saved revision.
	 * @param array  $target Server-resolved target.
	 * @param array  $input Typed values/clear_fields.
	 * @param string $placement Trusted placement identity.
	 * @param int    $step Current zero-based step.
	 * @param bool   $remember Explicit longer-retention opt-in, default false.
	 * @return array|\WP_Error Actual stored receipt or safe refusal.
	 */
	public function pcov_save( array $actor, int $form_id, int $form_revision, array $target, array $input, string $placement, int $step = 0, bool $remember = false ): array|\WP_Error {
		$form = $this->pcov_forms->pcov_load( $form_id, $form_revision );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$key = $this->pcov_key( $actor, $form, $target, $placement );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		if ( 0 > $step || count( $form['schema']['steps'] ) <= $step ) {
			return Pcov_FormErrors::pcov_error( 'pcov_progress_step', __( 'Choose an available form step.', 'portalcove' ) );
		}
		$input = self::pcov_nonsecret_input( $form['schema']['fields'], $input );
		$patch = $this->pcov_forms->pcov_validate( $actor, $form, $target, $input, 'draft' );
		if ( is_wp_error( $patch ) ) {
			return $patch;
		}
		$clean = self::pcov_nonsecret_input(
			$form['schema']['fields'],
			array(
				'values'       => self::pcov_row_origins( $form['schema']['fields'], $patch['values'], $input['values'] ),
				'clear_fields' => $patch['clear_fields'],
			)
		);
		if ( strlen( (string) wp_json_encode( $clean ) ) > 262144 ) {
			return Pcov_FormErrors::pcov_error( 'pcov_progress_size', __( 'This form is too large to save as unfinished progress.', 'portalcove' ) );
		}
		$ttl    = $remember ? 7 * DAY_IN_SECONDS : 20 * MINUTE_IN_SECONDS;
		$record = array(
			'form_id'       => $form_id,
			'form_revision' => $form_revision,
			'target'        => $target,
			'placement_key' => $placement,
			'step'          => $step,
			'remember'      => $remember,
			'expires_at'    => time() + $ttl,
			'snapshot_id'   => wp_generate_uuid4(),
			'input'         => $clean,
		);
		set_transient( $key, $record, $ttl );
		$stored = get_transient( $key );
		if ( $stored !== $record ) {
			return new \WP_Error(
				'pcov_progress_storage',
				__( 'Your unfinished progress could not be confirmed. Keep this page open and try again.', 'portalcove' ),
				array(
					'status'    => 503,
					'retryable' => true,
				)
			);
		}
		return array(
			'snapshot_id' => $record['snapshot_id'],
			'step'        => $step,
			'expires_at'  => $record['expires_at'],
			'remember'    => $remember,
		);
	}

	/**
	 * Loads only current authorized progress and validates it again as a draft.
	 *
	 * @since 0.1.0
	 * @param array  $actor Root-resolved current actor.
	 * @param int    $form_id Saved form ID.
	 * @param int    $form_revision Expected saved revision.
	 * @param array  $target Current server target.
	 * @param string $placement Trusted placement identity.
	 * @return array|null|\WP_Error Current safe progress or no snapshot.
	 */
	public function pcov_load( array $actor, int $form_id, int $form_revision, array $target, string $placement ): array|null|\WP_Error {
		$form = $this->pcov_forms->pcov_load( $form_id, $form_revision );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$key = $this->pcov_key( $actor, $form, $target, $placement );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$stored = get_transient( $key );
		if ( false === $stored || ! is_array( $stored ) || time() >= ( $stored['expires_at'] ?? 0 ) ) {
			return null;
		}
		if ( ( $stored['form_revision'] ?? null ) !== $form_revision || ( $stored['target'] ?? null ) !== $target ) {
			return Pcov_FormErrors::pcov_error( 'pcov_progress_stale', __( 'The saved item or form changed. Reload before restoring unfinished progress.', 'portalcove' ), 409 );
		}
		$patch = $this->pcov_forms->pcov_validate( $actor, $form, $target, $stored['input'], 'draft' );
		if ( is_wp_error( $patch ) ) {
			return $patch;
		}
		$stored['input'] = self::pcov_nonsecret_input(
			$form['schema']['fields'],
			array(
				'values'       => self::pcov_row_origins( $form['schema']['fields'], $patch['values'], $stored['input']['values'] ),
				'clear_fields' => $patch['clear_fields'],
			)
		);
		return $stored;
	}

	/**
	 * Clears only this actor/form/placement after explicit discard or final success.
	 *
	 * @since 0.1.0
	 * @param array  $actor Root-resolved actor.
	 * @param array  $form Current saved form.
	 * @param array  $target Current server target.
	 * @param string $placement Trusted placement identity.
	 * @return bool|\WP_Error True when no progress remains.
	 */
	public function pcov_clear( array $actor, array $form, array $target, string $placement ): bool|\WP_Error {
		$key = $this->pcov_key( $actor, $form, $target, $placement );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$allowed = $this->pcov_forms->pcov_validate(
			$actor,
			$form,
			$target,
			array(
				'values'       => array(),
				'clear_fields' => array(),
			),
			'draft'
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		delete_transient( $key );
		return false === get_transient( $key );
	}

	/**
	 * Removes secret/guard/agreement data recursively before any retention.
	 *
	 * @since 0.1.0
	 * @param array $fields Trusted ordered field definitions.
	 * @param array $input Typed values and explicit clears.
	 * @return array Nonsecret typed input, retaining zero/false and omissions.
	 */
	public static function pcov_nonsecret_input( array $fields, array $input ): array {
		$values = is_array( $input['values'] ?? null ) ? $input['values'] : array();
		$clears = is_array( $input['clear_fields'] ?? null ) ? $input['clear_fields'] : array();
		foreach ( $fields as $field ) {
			$id = $field['id'];
			if ( Pcov_FieldTypes::pcov_secret( $field ) || 'terms' === $field['type'] ) {
				unset( $values[ $id ] );
				$clears = array_values( array_diff( $clears, array( $id ) ) );
			} elseif ( 'qr' === $field['type'] && 'wifi' === ( $values[ $id ]['type'] ?? null ) ) {
				$values[ $id ]['password'] = '';
			} elseif ( in_array( $field['type'], array( 'repeat', 'table' ), true ) && is_array( $values[ $id ] ?? null ) ) {
				$options  = $field['options'][ $field['type'] ];
				$children = $options[ 'repeat' === $field['type'] ? 'children' : 'columns' ];
				foreach ( $values[ $id ] as &$row ) {
					if ( is_array( $row ) ) {
						$clean               = self::pcov_nonsecret_input( $children, $row );
						$row['values']       = $clean['values'];
						$row['clear_fields'] = $clean['clear_fields'];
					}
				}
				unset( $row );
			}
		}
		return array(
			'values'       => $values,
			'clear_fields' => $clears,
		);
	}

	/**
	 * Keeps existing row identities while leaving unsaved new rows explicitly new.
	 *
	 * @since 0.1.0
	 * @param array $fields Trusted fields.
	 * @param array $values Draft-validated values.
	 * @param array $original Original typed values before validator-issued new IDs.
	 * @return array Values with only genuinely new row IDs reset to null.
	 */
	private static function pcov_row_origins( array $fields, array $values, array $original ): array {
		foreach ( $fields as $field ) {
			$id = $field['id'];
			if ( ! in_array( $field['type'], array( 'repeat', 'table' ), true ) || ! is_array( $values[ $id ] ?? null ) ) {
				continue;
			}
			$options  = $field['options'][ $field['type'] ];
			$children = $options[ 'repeat' === $field['type'] ? 'children' : 'columns' ];
			foreach ( $values[ $id ] as $index => &$row ) {
				if ( null === ( $original[ $id ][ $index ]['row_id'] ?? null ) ) {
					$row['row_id'] = null;
				}
				$row['values'] = self::pcov_row_origins( $children, $row['values'], $original[ $id ][ $index ]['values'] ?? array() );
			}
			unset( $row );
		}
		return $values;
	}

	/**
	 * Binds storage to a current authenticated member and finite placement.
	 *
	 * @since 0.1.0
	 * @param array  $actor Server actor.
	 * @param array  $form Current trusted form.
	 * @param array  $target Current server target.
	 * @param string $placement Trusted placement key.
	 * @return string|\WP_Error Bounded private transient key.
	 */
	private function pcov_key( array $actor, array $form, array $target, string $placement ): string|\WP_Error {
		if ( 'user' !== ( $actor['kind'] ?? null ) || ! is_int( $actor['user_id'] ?? null ) || 1 > $actor['user_id'] || ! is_string( $actor['key'] ?? null ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $placement ) ) {
			return Pcov_FormErrors::pcov_error( 'pcov_progress_scope', __( 'Sign in to save unfinished progress.', 'portalcove' ), 403 );
		}
		return 'pcov_progress_' . hash( 'sha256', (string) wp_json_encode( array( $actor['key'], $form['form_id'], $target['kind'], $target['id'], $placement ) ) );
	}
}
