<?php
/**
 * Genuine WordPress Importer 0.9.7 upload/continuation binding.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Keeps each native import tied to its owner and actual uploaded WXR file.
 *
 * @since 0.1.0
 */
final class Pcov_ImportFlow {
	/**
	 * Current independent continuity handle.
	 *
	 * @since 0.1.0
	 * @var string|null
	 */
	private ?string $pcov_handle = null;
	/**
	 * Private current-flow option key.
	 *
	 * @since 0.1.0
	 * @var string|null
	 */
	private ?string $pcov_key = null;
	/**
	 * Bound current-flow metadata.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_record = array();
	/**
	 * Guarded current native step.
	 *
	 * @since 0.1.0
	 * @var int|null
	 */
	private ?int $pcov_step = null;
	/**
	 * Creates one independently identified, expiring native import flow.
	 *
	 * @since 0.1.0
	 * @param int $user_id Authorized current importing owner.
	 * @return string|\WP_Error Opaque continuity handle or storage failure.
	 */
	public function pcov_begin( int $user_id ): string|\WP_Error {
		if ( 1 > $user_id || get_current_user_id() !== $user_id ) {
			return $this->pcov_error(); }
		$handle = wp_generate_password( 40, false, false );
		$key    = 'pcov_native_import_' . hash( 'sha256', $handle );
		$record = array(
			'user_id'       => $user_id,
			'expires_at'    => time() + DAY_IN_SECONDS,
			'state'         => 'new',
			'attachment_id' => null,
			'identity'      => null,
		);
		if ( ! add_option( $key, $record, '', false ) ) {
			return $this->pcov_error(); }
		$scheduled = wp_schedule_single_event( $record['expires_at'], 'pcov_native_import_cleanup', array( $key ), true );
		if ( is_wp_error( $scheduled ) || false === $scheduled ) {
			delete_option( $key );
			return $this->pcov_error(); }
		return $handle;
	}
	/**
	 * Guards exact importer identity, native step/nonce, flow and file binding.
	 *
	 * @since 0.1.0
	 * @param array $actor Current trusted importing Actor.
	 * @param array $request Independently authorized native importer request.
	 * @param array $context Current owner/importer selections.
	 * @return true|\WP_Error True before genuine dispatch or a safe denial.
	 */
	public function pcov_guard( array $actor, array $request, array $context ): true|\WP_Error {
		$importers = get_importers();
		$callback  = $importers[ Pcov_NativeSurfaces::PCOV_IMPORTER_ID ][2] ?? null;
		$directory = WP_PLUGIN_DIR . '/wordpress-importer';
		$expected  = array(
			'wordpress-importer.php' => '5027a707356cfc88596190d04398fd43d0b416da4255343f9a03099617256082',
			'class-wp-import.php'    => '482e4c83b006da4b908c4de549a48b205d9379265107921897512f99ef14b87a',
		);
		if ( ! is_array( $callback ) || 2 !== count( $callback ) || ! is_object( $callback[0] ) || 'WP_Import' !== get_class( $callback[0] ) || 'dispatch' !== $callback[1] || ! is_callable( $callback ) ) {
			return $this->pcov_error(); }
		foreach ( $expected as $file => $digest ) {
			$path = realpath( $directory . '/' . $file );
			if ( false === $path || wp_normalize_path( $path ) !== wp_normalize_path( $directory . '/' . $file ) || ! is_readable( $path ) || ! hash_equals( $digest, (string) hash_file( 'sha256', $path ) ) ) {
				return $this->pcov_error(); }
		}
		$method = new \ReflectionMethod( $callback[0], 'dispatch' );
		if ( wp_normalize_path( (string) $method->getFileName() ) !== wp_normalize_path( $directory . '/class-wp-import.php' ) ) {
			return $this->pcov_error(); }
		$params = $request['params'];
		$step   = $params['step'] ?? '0';
		if ( ! in_array( $step, array( 0, 1, 2, '0', '1', '2' ), true ) ) {
			return $this->pcov_error(); }
		$this->pcov_step = (int) $step;
		$handle          = $params['pcov_import_flow'] ?? null;
		if ( null === $handle && 0 === $this->pcov_step && 'GET' === $request['method'] ) {
			$handle = $this->pcov_begin( $actor['user_id'] ); }
		if ( is_wp_error( $handle ) || ! is_string( $handle ) || ! preg_match( '/^[a-zA-Z0-9]{40}$/D', $handle ) ) {
			return $this->pcov_error(); }
		$key    = 'pcov_native_import_' . hash( 'sha256', $handle );
		$record = get_option( $key, null );
		if ( ! is_array( $record ) || ! isset( $record['user_id'], $record['expires_at'], $record['state'] ) || $record['user_id'] !== $actor['user_id'] || ! is_int( $record['expires_at'] ) || time() >= $record['expires_at'] ) {
			return $this->pcov_error(); }
		$this->pcov_handle = $handle;
		$this->pcov_key    = $key;
		$this->pcov_record = $record;
		if ( 0 === $this->pcov_step ) {
			return 'new' === $record['state'] ? true : $this->pcov_error(); }
		$nonce_action = 1 === $this->pcov_step ? 'import-upload' : 'import-wordpress';
		if ( 'POST' !== $request['method'] || ! isset( $params['_wpnonce'] ) || ! is_string( $params['_wpnonce'] ) || ! wp_verify_nonce( $params['_wpnonce'], $nonce_action ) ) {
			return $this->pcov_error(); }
		if ( 1 === $this->pcov_step ) {
			$selection = $context['native_selections']['N10'] ?? array();
			$create    = true === ( $selection['create_authors'] ?? null ) && user_can( $actor['user_id'], 'create_users' ) && in_array( get_option( 'default_role' ), $selection['author_roles'] ?? array(), true );
			$fetch     = true === ( $selection['fetch_attachments'] ?? null ) && user_can( $actor['user_id'], 'upload_files' );
			add_filter( 'import_allow_create_users', $create ? '__return_true' : '__return_false' );
			add_filter( 'import_allow_fetch_attachments', $fetch ? '__return_true' : '__return_false' );
			return 'new' === $record['state'] && add_option( $key . '_upload', time(), '', false ) ? true : $this->pcov_error(); }
		if ( 'uploaded' !== $record['state'] || ! isset( $record['attachment_id'], $record['identity'], $params['import_id'] ) || ! is_int( $record['attachment_id'] ) || ! is_array( $record['identity'] ) || (string) $record['attachment_id'] !== (string) $params['import_id'] ) {
			return $this->pcov_error(); }
		$identity = $this->pcov_attachment_identity( $record['attachment_id'], $actor['user_id'] );
		if ( is_wp_error( $identity ) || $identity !== $record['identity'] ) {
			return $this->pcov_error(); }
		$selection = $context['native_selections']['N10'] ?? array();
		$fetch     = $params['fetch_attachments'] ?? null;
		if ( ( null !== $fetch && '1' !== $fetch ) || ( '1' === $fetch && ( true !== ( $selection['fetch_attachments'] ?? null ) || ! user_can( $actor['user_id'], 'upload_files' ) ) ) ) {
			return $this->pcov_error(); }
		$mapping = $params['user_map'] ?? array();
		if ( ! is_array( $mapping ) || 1000 < count( $mapping ) ) {
			return $this->pcov_error(); }
		foreach ( $mapping as $user_id ) {
			if ( in_array( $user_id, array( '', '0', 0 ), true ) ) {
				continue; }
			if ( ! is_string( $user_id ) || ! preg_match( '/^[1-9][0-9]*$/D', $user_id ) || ! get_userdata( (int) $user_id ) || ( isset( $selection['author_ids'] ) && ! in_array( (int) $user_id, $selection['author_ids'], true ) ) ) {
				return $this->pcov_error(); }
		}
		$create = true === ( $selection['create_authors'] ?? null ) && user_can( $actor['user_id'], 'create_users' );
		if ( $create && ( ! isset( $selection['author_roles'] ) || ! is_array( $selection['author_roles'] ) || ! in_array( get_option( 'default_role' ), $selection['author_roles'], true ) ) ) {
			return $this->pcov_error(); }
		add_filter( 'import_allow_create_users', $create ? '__return_true' : '__return_false' );
		add_filter( 'import_allow_fetch_attachments', '1' === $fetch ? '__return_true' : '__return_false' );
		if ( isset( $params['rewrite_urls'] ) && '1' !== $params['rewrite_urls'] ) {
			return $this->pcov_error(); }
		if ( ! isset( $params['rewrite_urls'] ) ) {
			$_POST['rewrite_urls'] = ''; }
		if ( ! add_option( $key . '_execute', time(), '', false ) ) {
			return $this->pcov_error(); }
		$this->pcov_record['state'] = 'executing';
		if ( ! update_option( $key, $this->pcov_record, false ) ) {
			return $this->pcov_error(); }
		add_action( 'import_end', array( $this, 'pcov_completed' ) );
		return true;
	}
	/**
	 * Captures only the actual new private import attachment from guarded step one.
	 *
	 * @since 0.1.0
	 * @param int $attachment_id Native newly created attachment.
	 */
	public function pcov_capture( int $attachment_id ): void {
		if ( 1 !== $this->pcov_step || null === $this->pcov_key || 'new' !== ( $this->pcov_record['state'] ?? null ) ) {
			return; }
		$identity = $this->pcov_attachment_identity( $attachment_id, $this->pcov_record['user_id'] );
		if ( is_wp_error( $identity ) ) {
			return; }
		$this->pcov_record['state']         = 'uploaded';
		$this->pcov_record['attachment_id'] = $attachment_id;
		$this->pcov_record['identity']      = $identity;
		if ( ! update_option( $this->pcov_key, $this->pcov_record, false ) ) {
			wp_die( esc_html__( 'The import upload could not be bound to this flow.', 'portalcove' ), '', array( 'response' => 500 ) ); }
	}
	/**
	 * Records native completion without claiming every imported record succeeded.
	 *
	 * @since 0.1.0
	 */
	public function pcov_completed(): void {
		if ( 2 === $this->pcov_step && null !== $this->pcov_key && 'executing' === ( $this->pcov_record['state'] ?? null ) ) {
			$this->pcov_record['state']    = 'finished';
			$this->pcov_record['identity'] = null;
			update_option( $this->pcov_key, $this->pcov_record, false ); }
	}
	/**
	 * Emits safe continuity data for the genuine native form adapter.
	 *
	 * @since 0.1.0
	 */
	public function pcov_render_continuity(): void {
		if ( null !== $this->pcov_handle ) {
			echo '<script type="application/json" id="pcov-native-import-flow">' . wp_json_encode( array( 'flow' => $this->pcov_handle ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>'; }
	}
	/**
	 * Removes expired owned metadata; native importer still owns WXR cleanup.
	 *
	 * @since 0.1.0
	 * @param string $key Exact scheduled owned option key.
	 */
	public function pcov_cleanup( string $key ): void {
		if ( ! preg_match( '/^pcov_native_import_[a-f0-9]{64}$/D', $key ) ) {
			return; }
		$record = get_option( $key, null );
		if ( is_array( $record ) && isset( $record['expires_at'] ) && is_int( $record['expires_at'] ) && time() >= $record['expires_at'] ) {
			delete_option( $key . '_upload' );
			delete_option( $key . '_execute' );
			delete_option( $key ); }
	}
	/**
	 * Resolves actual import owner/context and immutable local file identity.
	 *
	 * @since 0.1.0
	 * @param int $id Exact native import attachment.
	 * @param int $user_id Bound importing owner.
	 * @return array|\WP_Error Internal file identity, never a public response DTO.
	 */
	private function pcov_attachment_identity( int $id, int $user_id ): array|\WP_Error {
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type || 'private' !== $post->post_status || (int) $post->post_author !== $user_id || 'import' !== get_post_meta( $id, '_wp_attachment_context', true ) ) {
			return $this->pcov_error(); }
		$file    = get_attached_file( $id );
		$path    = is_string( $file ) ? realpath( $file ) : false;
		$uploads = wp_upload_dir();
		$base    = isset( $uploads['basedir'] ) && is_string( $uploads['basedir'] ) ? realpath( $uploads['basedir'] ) : false;
		if ( false === $path || false === $base || ! str_starts_with( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $base ) ) ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return $this->pcov_error(); }
		$size   = filesize( $path );
		$mtime  = filemtime( $path );
		$digest = hash_file( 'sha256', $path );
		if ( false === $size || 0 >= $size || false === $mtime || false === $digest ) {
			return $this->pcov_error(); }
		return array(
			'path'   => wp_normalize_path( $path ),
			'bytes'  => $size,
			'mtime'  => $mtime,
			'sha256' => $digest,
		);
	}
	/**
	 * Returns a safe expired/changed/already-submitted continuation error.
	 *
	 * @since 0.1.0
	 * @return \WP_Error Exact importer-flow denial.
	 */
	private function pcov_error(): \WP_Error {
		return new \WP_Error(
			'pcov_native_import_denied',
			__( 'This native import continuation is unavailable or has already been submitted. Review any previous result before starting a new upload.', 'portalcove' ),
			array(
				'status'    => 409,
				'retryable' => false,
			)
		);
	}
}
