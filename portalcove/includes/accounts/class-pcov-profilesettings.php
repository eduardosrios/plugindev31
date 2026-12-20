<?php
/**
 * Owner-managed role-to-profile-form selection.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Saves only named General profile mappings without granting field authority.
 *
 * @since 0.1.0
 */
final class Pcov_ProfileSettings {
	/**
	 * Current protected configuration.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Actual request actors.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;
	/**
	 * Fresh common policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Saved form loader.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;
	/**
	 * Binds existing shared services.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Protected repository.
	 * @param Pcov_ActorResolver        $actors Actual actors.
	 * @param Pcov_Policy               $policy Current policy.
	 * @param Pcov_FormService          $forms Current saved forms.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_ActorResolver $actors, Pcov_Policy $policy, Pcov_FormService $forms ) {
		$this->pcov_definitions = $definitions;
		$this->pcov_actors      = $actors;
		$this->pcov_policy      = $policy;
		$this->pcov_forms       = $forms;
	}
	/**
	 * Loads current selections, native role labels and eligible saved forms.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Owner view or refusal.
	 */
	public function pcov_load(): array|\WP_Error {
		$actor = $this->pcov_authorize( 'pcov_settings_read', null );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$snapshot = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot; }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_definition_read',
			array(
				'kind'     => 'definition',
				'type'     => 'form',
				'id'       => null,
				'revision' => null,
			),
			array()
		);
		if ( is_wp_error( $decision ) ) {
			return $decision; }
		$choices = array();
		$page    = 1;
		do {
			$batch = $this->pcov_definitions->pcov_list_definitions(
				'form',
				$decision['scope'],
				array(
					'page'     => $page,
					'per_page' => 100,
				)
			);
			if ( is_wp_error( $batch ) ) {
				return $batch; }
			foreach ( $batch['items'] as $definition ) {
				$form = $this->pcov_form( $definition['id'] );
				if ( is_wp_error( $form ) && ( $form->get_error_data()['status'] ?? 503 ) >= 500 ) {
					return $form; }
				if ( ! is_wp_error( $form ) ) {
					$choices[] = array(
						'id'    => $definition['id'],
						'label' => $definition['payload']['name'] ?? __( 'Form', 'portalcove' ) . ' ' . $definition['id'],
					);
				}
			}
			++$page;
			if ( $page > 1001 ) {
				return self::pcov_error( 'pcov_profile_catalog_unavailable', 503 ); }
		} while ( ( $page - 1 ) * 100 < $batch['total'] );
		$roles = array();
		foreach ( wp_roles()->roles as $key => $role ) {
			$roles[ $key ] = translate_user_role( $role['name'] ); }
		$values = $snapshot['values'];
		if ( ! is_array( $values['profile_role_forms'] ?? array() ) || ( isset( $values['profile_form_id'] ) && ( ! is_int( $values['profile_form_id'] ) || $values['profile_form_id'] < 1 || $values['profile_form_id'] > min( PHP_INT_MAX, 9007199254740991 ) ) ) ) {
			return self::pcov_error( 'pcov_storage_corrupt', 503 ); }
		$selected = $values['profile_role_forms'] ?? array();
		foreach ( $selected as $role => $id ) {
			if ( ! is_string( $role ) || ! is_int( $id ) || $id < 1 || $id > min( PHP_INT_MAX, 9007199254740991 ) ) {
				return self::pcov_error( 'pcov_storage_corrupt', 503 ); }
		}
		if ( null !== ( $values['profile_form_id'] ?? null ) ) {
			$selected[] = $values['profile_form_id']; }
		foreach ( array_unique( $selected ) as $id ) {
			if ( ! in_array( $id, array_column( $choices, 'id' ), true ) ) {
				$choices[] = array(
					'id'    => $id,
					'label' => sprintf( /* translators: %d: previously selected saved form ID. */ __( 'Unavailable form #%d — choose a replacement', 'portalcove' ), $id ),
				);
			}
		}
		return array(
			'revision'           => $snapshot['revision'],
			'profile_form_id'    => $values['profile_form_id'] ?? null,
			'profile_role_forms' => $values['profile_role_forms'] ?? array(),
			'roles'              => $roles,
			'forms'              => $choices,
		);
	}
	/**
	 * Saves the complete mapping scope with an exact current revision.
	 *
	 * @since 0.1.0
	 * @param array  $input Typed fallback and per-role mapping only.
	 * @param int    $revision Current General revision.
	 * @param string $nonce Native action nonce.
	 * @return array|\WP_Error Reopened current selections or failure.
	 */
	public function pcov_save( array $input, int $revision, string $nonce ): array|\WP_Error {
		if ( ! wp_verify_nonce( $nonce, 'pcov_profile_settings' ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 ); }
		$actor = $this->pcov_authorize( 'pcov_settings_save', $revision );
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		if ( $revision < 0 || array_diff( array_keys( $input ), array( 'profile_form_id', 'profile_role_forms' ) ) || ! array_key_exists( 'profile_form_id', $input ) || ! is_array( $input['profile_role_forms'] ?? null ) ) {
			return self::pcov_error( 'pcov_profile_mapping_invalid', 422 ); }
		$ids = array();
		if ( null !== $input['profile_form_id'] ) {
			$ids[] = $input['profile_form_id']; }
		foreach ( $input['profile_role_forms'] as $role => $id ) {
			if ( ! is_string( $role ) || ! isset( wp_roles()->roles[ $role ] ) ) {
				return self::pcov_error( 'pcov_profile_mapping_invalid', 422 ); }
			$ids[] = $id;
		}
		foreach ( array_unique( $ids, SORT_REGULAR ) as $id ) {
			if ( ! is_int( $id ) || $id < 1 || $id > min( PHP_INT_MAX, 9007199254740991 ) ) {
				return self::pcov_error( 'pcov_profile_mapping_invalid', 422 ); }
			$decision = $this->pcov_policy->pcov_decide(
				$actor,
				'pcov_definition_read',
				array(
					'kind'     => 'definition',
					'type'     => 'form',
					'id'       => $id,
					'revision' => null,
				),
				array()
			);
			if ( is_wp_error( $decision ) ) {
				return $decision; }
			$form = $this->pcov_form( $id );
			if ( is_wp_error( $form ) ) {
				return $form; }
		}
		$saved = $this->pcov_definitions->pcov_cas_settings( 'general', array( 'values' => $input ), $revision );
		return is_wp_error( $saved ) ? $saved : $this->pcov_load();
	}
	/**
	 * Renders controls inside the existing owner admin frame.
	 *
	 * @since 0.1.0
	 * @param string $endpoint Trusted actual save route.
	 * @return string|\WP_Error Current owner controls.
	 */
	public function pcov_render( string $endpoint ): string|\WP_Error {
		if ( ! Pcov_Passwords::pcov_local_url( $endpoint ) ) {
			return self::pcov_error( 'pcov_profile_configuration', 503 ); }
		$pcov_profile_settings = $this->pcov_load();
		if ( is_wp_error( $pcov_profile_settings ) ) {
			return $pcov_profile_settings; }
		$pcov_profile_endpoint = $endpoint;
		wp_enqueue_script( 'pcov-profile-settings', PCOV_URL . 'assets/js/pcov-profile-settings.js', array(), PCOV_VERSION, true );
		ob_start();
		require dirname( __DIR__, 2 ) . '/admin/profile-settings.php';
		$html = ob_get_clean();
		return is_string( $html ) ? $html : self::pcov_error( 'pcov_profile_renderer_unavailable', 503 );
	}
	/**
	 * Requires an enabled compiled user form with profile-context fields.
	 *
	 * @since 0.1.0
	 * @param int $id Actual saved form ID.
	 * @return array|\WP_Error Current compiled eligible form.
	 */
	private function pcov_form( int $id ): array|\WP_Error {
		$form = $this->pcov_forms->pcov_load( $id );
		if ( is_wp_error( $form ) ) {
			return $form; }
		if ( 'enabled' !== $form['status'] || 'user' !== $form['target']['kind'] || 'user' !== $form['target']['type'] ) {
			return self::pcov_error( 'pcov_profile_form_unavailable', 422 ); }
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $form['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled; }
		foreach ( $compiled['fields'] as $field ) {
			if ( in_array( $field['id'], $compiled['roots'], true ) && array_intersect( array( 'profile_edit', 'delegated_user_edit' ), $field['visibility']['contexts'] ) && in_array( $field['binding']['kind'], array( 'user_core', 'user_meta', 'adapter' ), true ) && ! Pcov_FieldTypes::pcov_secret( $field ) ) {
				return $form; }
		}
		return self::pcov_error( 'pcov_profile_form_unavailable', 422 );
	}
	/**
	 * Rechecks configured owner identity, native rights and common policy.
	 *
	 * @since 0.1.0
	 * @param string   $operation Fixed settings operation.
	 * @param int|null $revision Submitted revision on save.
	 * @return array|\WP_Error Actual owner actor or denial.
	 */
	private function pcov_authorize( string $operation, ?int $revision ): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( is_wp_error( $actor ) ) {
			return $actor; }
		$access = $this->pcov_definitions->pcov_get_settings( 'access' );
		if ( is_wp_error( $access ) ) {
			return $access; }
		if ( ! is_user_logged_in() || get_current_user_id() !== $actor['user_id'] || ! current_user_can( 'manage_options' ) || ! current_user_can( 'pcov_manage' ) || ! in_array( $actor['user_id'], $access['values']['owner_user_ids'] ?? array(), true ) ) {
			return self::pcov_error( 'pcov_forbidden', 403 ); }
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			array(
				'kind'     => 'definition',
				'type'     => 'general',
				'id'       => null,
				'revision' => $revision,
			),
			array()
		);
		return is_wp_error( $decision ) ? $decision : $actor;
	}
	/**
	 * Builds a safe refusal without reflecting private configuration.
	 *
	 * @since 0.1.0
	 * @param string $code Stable domain code.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Safe error.
	 */
	public static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'Profile settings are unavailable. Check the selected forms and reload before saving.', 'portalcove' ), array( 'status' => $status ) );
	}
}
