<?php
/**
 * Scoped portal rendering, isolated native panels and selected local-page content.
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
 * Renders the saved permitted dashboard without manufacturing domain content.
 *
 * @since 0.1.0
 */
final class Pcov_Shell {
	/**
	 * Active rendering depth blocks nested portal shortcodes in local page content.
	 *
	 * @var int
	 */
	private static int $pcov_depth = 0;
	/**
	 * Authorized saved navigation.
	 *
	 * @var Pcov_Navigation
	 */
	private Pcov_Navigation $pcov_navigation;
	/**
	 * Validated portal appearance.
	 *
	 * @var Pcov_Appearance
	 */
	private Pcov_Appearance $pcov_appearance;
	/**
	 * Nonsecret bookmark context.
	 *
	 * @var Pcov_Context
	 */
	private Pcov_Context $pcov_context;
	/**
	 * Binds independent domain services; no global route dispatcher is installed.
	 *
	 * @since 0.1.0
	 * @param Pcov_Navigation $navigation Authorized saved navigation.
	 * @param Pcov_Appearance $appearance Finite appearance service.
	 * @param Pcov_Context    $context Bounded context parser.
	 */
	public function __construct( Pcov_Navigation $navigation, Pcov_Appearance $appearance, Pcov_Context $context ) {
		$this->pcov_navigation = $navigation;
		$this->pcov_appearance = $appearance;
		$this->pcov_context    = $context;
	}
	/**
	 * Renders one authorized portal instance or a local native sign-in fallback.
	 *
	 * @since 0.1.0
	 * @param int    $dashboard_id Trusted selected dashboard definition ID.
	 * @param string $base_url Same-origin configured portal permalink.
	 * @param array  $query Optional already unslashed nonsecret route query. Default empty.
	 * @param array  $options Optional trusted fragment_url and nonce enhancement values. Default empty.
	 * @return string|\WP_Error Scoped HTML, empty nested-shell output, or actual failure.
	 */
	public function pcov_render( int $dashboard_id, string $base_url, array $query = array(), array $options = array() ): string|\WP_Error {
		if ( self::$pcov_depth > 0 ) {
			return ''; }
		if ( ! Pcov_Context::pcov_local_url( $base_url ) ) {
			return $this->pcov_error( 'pcov_invalid_context', 400 ); }
		if ( ! is_user_logged_in() ) {
			return '<section class="pcov-portal pcov-portal-signin"><h2>' . esc_html__( 'Sign in to your portal', 'portalcove' ) . '</h2><a class="pcov-portal-button" href="' . esc_url( wp_login_url( $base_url ) ) . '">' . esc_html__( 'Sign In', 'portalcove' ) . '</a></section>';
		}
		$model = $this->pcov_model( $dashboard_id, $base_url, $query );
		if ( is_wp_error( $model ) ) {
			return $model; }
		$appearance = $this->pcov_appearance->pcov_read();
		if ( is_wp_error( $appearance ) ) {
			return $appearance; }
		++self::$pcov_depth;
		try {
			$content = null === $model['resolved'] ? '<p>' . esc_html__( 'No permitted panels are available.', 'portalcove' ) . '</p>' : $this->pcov_content( $model['resolved'] );
			if ( is_wp_error( $content ) ) {
				return $content; }
			$user = get_userdata( $model['actor']['user_id'] );
			if ( ! $user instanceof \WP_User ) {
				return $this->pcov_error( 'pcov_auth_required', 401 ); }
			$values      = $appearance['values'];
			$profile_url = null;
			foreach ( $model['items'] as $item ) {
				if ( 'panel' === $item['destination']['type'] && 'profile' === $item['destination']['key'] ) {
					$profile_url = $this->pcov_context->pcov_url( $base_url, array( 'panel' => $item['id'] ) );
					break; }
			}
			if ( null === $profile_url ) {
				$profile_url = $this->pcov_navigation->pcov_profile_url( $model['actor'] ); }
			$fragment_url = $options['fragment_url'] ?? '';
			$nonce        = $options['nonce'] ?? '';
			if ( ! is_string( $fragment_url ) || ( '' !== $fragment_url && ! Pcov_Context::pcov_local_url( $fragment_url ) ) || ! is_string( $nonce ) ) {
				return $this->pcov_error( 'pcov_invalid_context', 400 ); }
			$pcov_view = array_merge(
				$model,
				array(
					'instance'         => wp_unique_id( 'pcov-portal-' ),
					'appearance'       => $values,
					'style'            => $this->pcov_appearance->pcov_style( $values ),
					'logo_url'         => 0 === $values['logo_id'] ? '' : wp_get_attachment_image_url( $values['logo_id'], 'full' ),
					'user_name'        => $user->display_name,
					'identity_visible' => ! array_intersect( $user->roles, $values['identity_hidden_roles'] ),
					'profile_url'      => is_string( $profile_url ) ? $profile_url : null,
					'logout_url'       => wp_logout_url( $base_url ),
					'content'          => $content,
					'fragment_url'     => $fragment_url,
					'nonce'            => $nonce,
				)
			);
			foreach ( $model['items'] as $item ) {
				if ( 'native' === $item['destination']['type'] ) {
					wp_enqueue_script( 'pcov-admin-parent' );
					break; }
			}
			$this->pcov_assets();
			ob_start();
			require PCOV_PATH . 'public/portal.php';
			return ob_get_clean();
		} finally {
			--self::$pcov_depth;
		}
	}
	/**
	 * Produces an actual theme-independent canvas document for root placement wiring.
	 *
	 * @since 0.1.0
	 * @param int    $dashboard_id Trusted selected dashboard ID.
	 * @param string $base_url Local portal permalink.
	 * @param array  $query Optional unslashed route query; default empty.
	 * @param array  $options Optional trusted fragment endpoint and nonce; default empty.
	 * @return string|\WP_Error Full WordPress asset-bearing document or actual failure.
	 */
	public function pcov_document( int $dashboard_id, string $base_url, array $query = array(), array $options = array() ): string|\WP_Error {
		$model = $this->pcov_navigation->pcov_load( $dashboard_id );
		if ( is_wp_error( $model ) ) {
			return $model; }
		if ( 'canvas' !== $model['definition']['payload']['shell'] ) {
			return $this->pcov_error( 'pcov_invalid_context', 400 ); }
		$html = $this->pcov_render( $dashboard_id, $base_url, $query, $options );
		if ( is_wp_error( $html ) ) {
			return $html; }
		ob_start();
		echo '<!doctype html><html ';
		language_attributes();
		echo '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1">';
		wp_head();
		echo '</head><body class="pcov-portal-document">';
		wp_body_open();
		echo wp_kses( $html, self::pcov_allowed_html() );
		wp_footer();
		echo '</body></html>';
		return ob_get_clean();
	}

	/**
	 * Returns a fresh authorized panel fragment for root-owned nonce-protected routes.
	 *
	 * @since 0.1.0
	 * @param int    $dashboard_id Trusted saved dashboard ID.
	 * @param string $base_url Configured local portal permalink.
	 * @param array  $query Already unslashed bounded navigation query.
	 * @return array|\WP_Error {html,title,url,panel_id} after fresh server checks.
	 */
	public function pcov_fragment( int $dashboard_id, string $base_url, array $query ): array|\WP_Error {
		if ( self::$pcov_depth > 0 ) {
			return $this->pcov_error( 'pcov_invalid_context', 400 ); }
		$model = $this->pcov_model( $dashboard_id, $base_url, $query );
		if ( is_wp_error( $model ) ) {
			return $model; }
		if ( null === $model['resolved'] ) {
			return $this->pcov_error( 'pcov_not_found', 404 ); }
		++self::$pcov_depth;
		try {
			$html = $this->pcov_content( $model['resolved'] );
			if ( is_wp_error( $html ) ) {
				return $html; }
			return array(
				'html'     => wp_kses( $html, self::pcov_allowed_html() ),
				'title'    => $model['resolved']['panel']['label'],
				'url'      => $model['current_url'],
				'panel_id' => $model['context']['panel'],
			);
		} finally {
			--self::$pcov_depth;
		}
	}
	/**
	 * Allows selected form and native-frame markup without executable HTML handlers.
	 *
	 * @since 0.1.0
	 * @return array Fixed HTML attribute allowlist for constructor-owned domain output.
	 */
	public static function pcov_allowed_html(): array {
		$allowed  = wp_kses_allowed_html( 'post' );
		$common   = array(
			'class'                 => true,
			'id'                    => true,
			'role'                  => true,
			'aria-label'            => true,
			'aria-labelledby'       => true,
			'aria-describedby'      => true,
			'aria-controls'         => true,
			'aria-expanded'         => true,
			'aria-hidden'           => true,
			'aria-busy'             => true,
			'aria-live'             => true,
			'aria-current'          => true,
			'aria-modal'            => true,
			'aria-invalid'          => true,
			'aria-required'         => true,
			'aria-readonly'         => true,
			'aria-disabled'         => true,
			'aria-selected'         => true,
			'aria-checked'          => true,
			'aria-valuenow'         => true,
			'aria-valuemin'         => true,
			'aria-valuemax'         => true,
			'aria-valuetext'        => true,
			'aria-atomic'           => true,
			'aria-relevant'         => true,
			'aria-errormessage'     => true,
			'aria-haspopup'         => true,
			'aria-activedescendant' => true,
			'aria-orientation'      => true,
			'aria-sort'             => true,
			'data-*'                => true,
			'tabindex'              => true,
			'hidden'                => true,
			'title'                 => true,
		);
		$controls = array(
			'form'     => array( 'action', 'method', 'enctype', 'autocomplete', 'novalidate', 'name' ),
			'input'    => array( 'type', 'name', 'value', 'required', 'readonly', 'disabled', 'checked', 'multiple', 'accept', 'min', 'max', 'step', 'minlength', 'maxlength', 'pattern', 'placeholder', 'autocomplete', 'list', 'inputmode', 'size' ),
			'select'   => array( 'name', 'required', 'disabled', 'multiple', 'size', 'autocomplete' ),
			'option'   => array( 'value', 'selected', 'disabled', 'label' ),
			'optgroup' => array( 'label', 'disabled' ),
			'textarea' => array( 'name', 'required', 'readonly', 'disabled', 'rows', 'cols', 'maxlength', 'minlength', 'placeholder', 'autocomplete' ),
			'button'   => array( 'type', 'name', 'value', 'disabled', 'form', 'formaction', 'formmethod' ),
			'label'    => array( 'for' ),
			'fieldset' => array( 'disabled', 'name' ),
			'legend'   => array(),
			'output'   => array( 'for', 'name' ),
			'progress' => array( 'value', 'max' ),
			'meter'    => array( 'value', 'min', 'max', 'low', 'high', 'optimum' ),
			'canvas'   => array( 'width', 'height' ),
			'datalist' => array(),
			'template' => array(),
			'iframe'   => array( 'src', 'title', 'width', 'height', 'loading', 'referrerpolicy', 'allowfullscreen' ),
		);
		foreach ( $controls as $tag => $attributes ) {
			$allowed[ $tag ] = array_merge( $common, array_fill_keys( $attributes, true ) ); }
		foreach ( $allowed as $tag => $attributes ) {
			$allowed[ $tag ] = array_merge( $attributes, $common ); }
		return $allowed;
	}

	/**
	 * Applies role-specific bar visibility only during an actual portal render request.
	 *
	 * @since 0.1.0
	 * @param bool $visible Current native admin-bar visibility.
	 * @return bool Original native state unless configured hidden for a current role.
	 */
	public function pcov_admin_bar( bool $visible ): bool {
		$appearance = $this->pcov_appearance->pcov_read();
		if ( is_wp_error( $appearance ) || ! is_user_logged_in() || current_user_can( 'manage_options' ) ) {
			return $visible; }
		$user = wp_get_current_user();
		return array_intersect( $user->roles, $appearance['values']['admin_bar_hidden_roles'] ) ? false : $visible;
	}
	/**
	 * Rebuilds actual navigation and selects only an allowed saved panel.
	 *
	 * @param int    $dashboard_id Positive dashboard ID.
	 * @param string $base_url Local permalink, never a caller-selected remote endpoint.
	 * @param array  $query Nonsecret query representation.
	 * @return array|\WP_Error Internal rendering model or denial.
	 */
	private function pcov_model( int $dashboard_id, string $base_url, array $query ): array|\WP_Error {
		if ( ! Pcov_Context::pcov_local_url( $base_url ) ) {
			return $this->pcov_error( 'pcov_invalid_context', 400 ); }
		$context = $this->pcov_context->pcov_parse( $query );
		if ( is_wp_error( $context ) ) {
			return $context; }
		$model = $this->pcov_navigation->pcov_load( $dashboard_id );
		if ( is_wp_error( $model ) ) {
			return $model; }
		$items = array();
		foreach ( $model['items'] as $item ) {
			$type = $item['destination']['type'];
			$url  = 'external' === $type ? $item['destination']['url'] : ( 'internal' === $type ? get_permalink( $item['destination']['page_id'] ) : $this->pcov_context->pcov_url( $base_url, array( 'panel' => $item['id'] ) ) );
			if ( ! is_string( $url ) ) {
				continue; }
			$item['url']         = $url;
			$item['new_tab']     = 'external' === $type && $item['destination']['new_tab'];
			$item['local_panel'] = ! in_array( $type, array( 'external', 'internal' ), true );
			$items[]             = $item;
		}
		$selected = $context['panel'];
		if ( null === $selected ) {
			$home = $model['definition']['payload']['home_panel'];
			foreach ( $items as $item ) {
				if ( $item['local_panel'] && ( null === $selected || $item['id'] === $home ) ) {
					$selected = $item['id'];
					if ( $selected === $home ) {
						break; }
				}
			}
		}
		$resolved = null;
		if ( null !== $selected ) {
			$allowed = false;
			foreach ( $items as $item ) {
				if ( $item['id'] === $selected && $item['local_panel'] ) {
					$allowed = true;
					break; }
			}
			if ( ! $allowed ) {
				return $this->pcov_error( 'pcov_not_found', 404 ); }
			$context['panel'] = $selected;
			$resolved         = $this->pcov_navigation->pcov_panel( $model['definition'], $model['actor'], $selected, $context );
			if ( is_wp_error( $resolved ) ) {
				return $resolved; }
		}
		$current_url = null === $selected ? $base_url : $this->pcov_context->pcov_url( $base_url, $context );
		if ( is_wp_error( $current_url ) ) {
			return $current_url; }
		return array_merge(
			$model,
			array(
				'items'       => $items,
				'context'     => $context,
				'resolved'    => $resolved,
				'base_url'    => $base_url,
				'current_url' => $current_url,
			)
		);
	}
	/**
	 * Renders the authorized domain, selected page or separate native document.
	 *
	 * @param array $resolved Fresh server-authorized internal panel descriptor.
	 * @return string|\WP_Error Actual panel HTML or domain failure.
	 */
	private function pcov_content( array $resolved ): string|\WP_Error {
		$type = $resolved['panel']['destination']['type'];
		if ( 'panel' === $type ) {
			$content = ( $resolved['render'] )( $resolved['actor'], $resolved['context'] );
			return is_string( $content ) || is_wp_error( $content ) ? $content : $this->pcov_error( 'pcov_invalid_response', 503 );
		}
		if ( 'local_page' === $type ) {
			return $this->pcov_local_page( $resolved['page'] ); }
		if ( 'native' === $type ) {
			$path = PCOV_PATH . 'public/admin-bridge/frame.php';
			if ( ! is_readable( $path ) ) {
				return $this->pcov_error( 'pcov_dependency_unavailable', 503 ); }
			$pcov_frame = $resolved['frame'];
			wp_enqueue_script( 'pcov-admin-parent' );
			ob_start();
			require $path;
			return ob_get_clean();
		}
		return $this->pcov_error( 'pcov_invalid_context', 400 );
	}
	/**
	 * Renders selected page content in a native isolated loop, then restores prior post data.
	 *
	 * @param \WP_Post $page Fresh authorized published, password-free local page.
	 * @return string Selected page content under its actual WordPress post context.
	 */
	private function pcov_local_page( \WP_Post $page ): string {
		$previous       = get_post();
		$original_query = $GLOBALS['wp_query'] ?? null;
		$restore        = $original_query instanceof \WP_Query ? clone $original_query : new \WP_Query();
		$restore->post  = $previous;
		$query          = new \WP_Query(
			array(
				'page_id'             => $page->ID,
				'post_type'           => 'page',
				'post_status'         => 'publish',
				'posts_per_page'      => 1,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);
		try {
			if ( ! $query->have_posts() ) {
				return ''; }
			$query->the_post();
			$pcov_page = get_post();
			ob_start();
			require PCOV_PATH . 'public/panels/local-page.php';
			return ob_get_clean();
		} finally {
			if ( $previous instanceof \WP_Post ) {
				$restore->reset_postdata();
			} else {
				wp_reset_postdata(); }
		}
	}

	/**
	 * Enqueues assets only when an owned portal is actually rendered.
	 *
	 * @since 0.1.0
	 */
	private function pcov_assets(): void {
		wp_enqueue_style( 'pcov-portal', plugins_url( 'assets/css/pcov-portal.css', PCOV_FILE ), array(), PCOV_VERSION );
		wp_enqueue_script( 'pcov-portal-shell', plugins_url( 'assets/js/pcov-portal-shell.js', PCOV_FILE ), array(), PCOV_VERSION, true );
		wp_enqueue_script( 'pcov-navigation', plugins_url( 'assets/js/pcov-navigation.js', PCOV_FILE ), array( 'pcov-portal-shell' ), PCOV_VERSION, true );
	}
	/**
	 * Builds a safe translated error without exposing private dashboard configuration.
	 *
	 * @param string $code Safe domain error code.
	 * @param int    $status Actual HTTP failure status.
	 * @return \WP_Error Actual safe failure.
	 */
	private function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error( $code, __( 'The portal could not load this destination. Return to the portal and try again.', 'portalcove' ), array( 'status' => $status ) );
	}
}
