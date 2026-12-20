<?php
/**
 * Renders original media selection and capture controls for actual saved form fields.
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
 * Renders original media selection and capture controls for actual saved form fields.
 *
 * @since 0.1.0
 */
final class Pcov_MediaPicker {
	/**
	 * Current media service.
	 *
	 * @var Pcov_WordPressAssetService
	 */
	private Pcov_WordPressAssetService $pcov_assets;

	/**
	 * Saved form loader.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;

	/**
	 * Current actor policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;

	/**
	 * Finite root route configuration provider.
	 *
	 * @var callable
	 */
	private $pcov_transport;


	/**
	 * Receives actual media services and the finite root-owned route configuration provider.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressAssetService $assets Actual private asset service.
	 * @param Pcov_FormService           $forms Trusted form loader.
	 * @param Pcov_Policy                $policy Current request authority.
	 * @param callable                   $transport Callback(actor,form,target,field) returning finite same-origin routes.
	 */
	public function __construct( Pcov_WordPressAssetService $assets, Pcov_FormService $forms, Pcov_Policy $policy, callable $transport ) {
		$this->pcov_assets    = $assets;
		$this->pcov_forms     = $forms;
		$this->pcov_policy    = $policy;
		$this->pcov_transport = $transport;
	}

	/**
	 * Renders actual media controls after reloading saved configuration and current field permission.
	 *
	 * @since 0.1.0
	 * @param array  $field Saved field identity, never a client schema.
	 * @param mixed  $value Existing typed value.
	 * @param array  $form Trusted form identity.
	 * @param array  $target Actual resource target.
	 * @param array  $actor Current actor.
	 * @param string $instance_id Unique containing form instance.
	 * @param array  $native_context Actual native nonce context, empty for frontend rendering.
	 * @return string|\WP_Error Escaped owned markup or an actionable unavailable error.
	 */
	public function pcov_render( array $field, mixed $value, array $form, array $target, array $actor, string $instance_id, array $native_context = array() ): string|\WP_Error {
		$current = $this->pcov_forms->pcov_load( $form['form_id'] ?? 0, $form['revision'] ?? null );
		if ( is_wp_error( $current ) ) {
			return $current; }
		$fields = $current['schema']['fields'] ?? array();
		$saved  = null;
		while ( $fields ) {
			$candidate = array_shift( $fields );
			if ( ( $candidate['id'] ?? null ) === ( $field['id'] ?? null ) ) {
				$saved = $candidate;
				break;
			} foreach ( $candidate['options']['repeat']['children'] ?? $candidate['options']['table']['columns'] ?? array() as $child ) {
				$fields[] = $child; }
		}
		if ( ! is_array( $saved ) || ! in_array( $saved['type'], array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'rich_text', 'teeny' ), true ) || 1 !== preg_match( '/\A[A-Za-z][A-Za-z0-9_-]{0,127}\z/D', $instance_id ) ) {
			return $this->pcov_error(); }
		$operation = $current['workflow']['validation_operation'] ?? ( 'post' === $target['kind'] ? ( null === $target['id'] ? 'pcov_content_create' : 'pcov_content_edit' ) : ( null === $target['id'] ? 'pcov_account_register' : ( ( $actor['user_id'] ?? null ) === $target['id'] ? 'pcov_profile_edit' : 'pcov_user_edit' ) ) );
		$decision  = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			$target,
			array_merge(
				$native_context,
				array(
					'form'      => $current,
					'mode'      => 'draft',
					'field_ids' => array( $saved['id'] ),
				)
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		} if ( ! in_array( $saved['id'], $decision['allowed_fields'] ?? array(), true ) ) {
			return $this->pcov_error(); }
		$config = call_user_func( $this->pcov_transport, $actor, $current, $target, $saved, $native_context );
		if ( is_wp_error( $config ) ) {
			return $config; }
		if ( ! is_array( $config ) || ! is_array( $config['endpoints'] ?? null ) || ! is_string( $config['nonce'] ?? null ) || '' === $config['nonce'] || array_diff( array_keys( $config ), array( 'endpoints', 'nonce', 'context_key' ) ) || array_diff( array_keys( $config['endpoints'] ), array( 'list', 'library', 'begin', 'chunk', 'complete', 'capture', 'crop', 'preview', 'remove', 'insert' ) ) ) {
			return $this->pcov_error(); }
		foreach ( $config['endpoints'] as $url ) {
			if ( ! is_string( $url ) || ! $this->pcov_same_origin( $url ) ) {
				return $this->pcov_error(); }
		}
		$required = 'signature' === $saved['type'] ? array( 'capture' ) : array( 'list', 'begin', 'chunk', 'complete' );
		if ( array_diff( $required, array_keys( $config['endpoints'] ) ) ) {
			return $this->pcov_error(); }
		$config['form_id']       = $current['form_id'];
		$config['form_revision'] = $current['revision'];
		$config['field_id']      = $saved['id'];
		$config['target']        = $target;
		$config['type']          = $saved['type'];
		$config['value']         = $value;
		$config['options']       = $saved['options'][ $saved['type'] ] ?? array();
		if ( in_array( $saved['type'], array( 'rich_text', 'teeny' ), true ) ) {
			if ( true !== ( $saved['options'][ $saved['type'] ]['media_controls'] ?? false ) || ! isset( $config['endpoints']['insert'] ) ) {
				return $this->pcov_error();
			} $config['rich']                  = true;
			$config['type']                    = 'media';
			$config['options']['metadata']     = array( 'alt' );
			$config['options']['presentation'] = array(
				'alignment' => 'none',
				'link'      => 'none',
				'size'      => 'full',
			); }
		$pcov_picker = array(
			'id'        => $instance_id . '-' . $saved['id'],
			'label'     => $saved['label'] ?? __( 'Files', 'portalcove' ),
			'config'    => $config,
			'signature' => 'signature' === $saved['type'],
			'readonly'  => true === ( $saved['read_only'] ?? false ),
		);
		ob_start();
		require dirname( __DIR__, 2 ) . '/public/media/picker.php';
		return (string) ob_get_clean();
	}

	/**
	 * Allows only a clean same-origin HTTP route supplied by the root transport.
	 *
	 * @since 0.1.0
	 * @param string $url Configured absolute route URL.
	 * @return bool Whether the route has the site origin and no credentials or fragment.
	 */
	private function pcov_same_origin( string $url ): bool {
		$candidate = wp_parse_url( $url );
		$home      = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $candidate ) || ! is_array( $home ) || ( isset( $candidate['user'] ) || isset( $candidate['pass'] ) ) || isset( $candidate['fragment'] ) ) {
			return false;
		} return in_array( $candidate['scheme'] ?? null, array( 'http', 'https' ), true ) && ( $candidate['scheme'] ?? null ) === ( $home['scheme'] ?? null ) && strtolower( $candidate['host'] ?? '' ) === strtolower( $home['host'] ?? '' ) && ( $candidate['port'] ?? ( 'https' === $candidate['scheme'] ? 443 : 80 ) ) === ( $home['port'] ?? ( 'https' === $home['scheme'] ? 443 : 80 ) );
	}

	/**
	 * Returns a clear error when actual media controls are unavailable.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Safe unavailable result.
	 */
	private function pcov_error(): \WP_Error {
		return new \WP_Error(
			'pcov_media_unavailable',
			__( 'File controls are unavailable for this form. Refresh the page or contact the site owner.', 'portalcove' ),
			array(
				'status'       => 503,
				'retryable'    => false,
				'field_errors' => array(),
				'operation_id' => null,
			)
		);
	}
	/**
	 * Supplies the selected rich editor adapter with an isolated actual picker.
	 *
	 * @since 0.1.0
	 * @param array  $field Saved rich field.
	 * @param array  $model Trusted actor, form, target and instance_id from the form runtime.
	 * @param string $path Actual field path used only to create a unique owned DOM identifier.
	 * @param array  $native_context Actual native profile nonce context or empty frontend context.
	 * @return string|\WP_Error Real media controls or useful unavailable error.
	 */
	public function pcov_render_rich( array $field, array $model, string $path, array $native_context = array() ): string|\WP_Error {
		if ( ! is_array( $model['form'] ?? null ) || ! is_array( $model['target'] ?? null ) || ! is_array( $model['actor'] ?? null ) || ! is_string( $model['instance_id'] ?? null ) ) {
			return $this->pcov_error();
		} $instance = substr( $model['instance_id'], 0, 100 ) . '-' . substr( hash( 'sha256', $path ), 0, 12 );
		return $this->pcov_render( $field, array(), $model['form'], $model['target'], $model['actor'], $instance, $native_context );
	}
}
