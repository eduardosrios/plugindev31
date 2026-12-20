<?php
/**
 * Places real saved directory configuration inside the existing owner frame.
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
 * Selects actual saved user forms and published pages without enumerating accounts.
 *
 * @since 0.1.0
 */
final class Pcov_DirectoryAdmin {
	/**
	 * Current protected definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Actual request actor issuer.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current configured owner policy.
	 *
	 * @var Pcov_WordPressPolicy
	 */
	private Pcov_WordPressPolicy $pcov_policy;
	/**
	 * Actual finite directory settings controls.
	 *
	 * @var Pcov_DirectoryRoutes
	 */
	private Pcov_DirectoryRoutes $pcov_routes;

	/**
	 * Receives actual configuration services without an alternate admin frame.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository   $definitions Actual current definitions.
	 * @param Pcov_WordPressActorResolver $actors Actual request actors.
	 * @param Pcov_WordPressPolicy        $policy Actual owner policy.
	 * @param Pcov_DirectoryRoutes        $routes Actual finite settings renderer.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, Pcov_WordPressActorResolver $actors, Pcov_WordPressPolicy $policy, Pcov_DirectoryRoutes $routes ) {
		$this->pcov_definitions = $definitions;
		$this->pcov_actors      = $actors;
		$this->pcov_policy      = $policy;
		$this->pcov_routes      = $routes;
	}

	/**
	 * Renders saved configurations or a deliberately selected new directory draft.
	 *
	 * @since 0.1.0
	 * @param array $view Actual fixed owner frame destination.
	 */
	public function pcov_screen( array $view ): void {
		$actor = $this->pcov_actors->pcov_current_user();
		if ( 'directories' !== ( $view['key'] ?? null ) || is_wp_error( $actor ) || ! $this->pcov_policy->pcov_is_owner( $actor ) ) {
			$this->pcov_notice();
			return;
		}
		$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $settings ) || ! is_array( $settings['values']['directories'] ?? array() ) ) {
			$this->pcov_notice();
			return;
		}
		$directories = $settings['values']['directories'] ?? array();
		$raw         = filter_input( INPUT_GET, 'directory_id', FILTER_DEFAULT );
		if ( null !== $raw ) {
			$id      = self::pcov_id( $raw );
			$initial = null;
			if ( 'new' === $raw ) {
				$form_id = self::pcov_id( filter_input( INPUT_GET, 'form_id', FILTER_DEFAULT ) );
				$page_id = self::pcov_id( filter_input( INPUT_GET, 'page_id', FILTER_DEFAULT ) );
				$form    = $form_id > 0 ? $this->pcov_definitions->pcov_get_definition( 'form', $form_id ) : null;
				$page    = $page_id > 0 ? get_post( $page_id ) : null;
				if ( ! is_array( $form ) || 'enabled' !== $form['state'] || 'user' !== ( $form['payload']['target']['kind'] ?? null ) || ! $page instanceof \WP_Post || 'page' !== $page->post_type || 'publish' !== $page->post_status || '' !== $page->post_password || ! user_can( $actor['user_id'], 'edit_post', $page_id ) ) {
					$this->pcov_notice();
					return;
				}
				$id      = $directories ? max( array_map( 'intval', array_keys( $directories ) ) ) + 1 : 1;
				$initial = Pcov_Directory::pcov_defaults( $form_id, $page_id );
			}
			if ( $id < 1 || ( null === $initial && ! isset( $directories[ $id ] ) ) ) {
				$this->pcov_notice();
				return;
			}
			$html = $this->pcov_routes->pcov_settings_html( $id, $initial );
			if ( is_wp_error( $html ) ) {
				$this->pcov_notice();
				return;
			}
			echo '<p><a href="' . esc_url( Pcov_AdminNavigation::pcov_url( 'directories' ) ) . '">' . esc_html__( 'Back to directories', 'portalcove' ) . '</a></p>';
			echo wp_kses( $html, Pcov_Shell::pcov_allowed_html() );
			return;
		}
		echo '<h2>' . esc_html__( 'Directories', 'portalcove' ) . '</h2><p>' . esc_html__( 'Choose which members and profile fields are visible. New directories start disabled with no listed members.', 'portalcove' ) . '</p><ul>';
		foreach ( $directories as $id => $config ) {
			if ( is_array( $config ) && is_string( $config['title'] ?? null ) ) {
				echo '<li><a href="' . esc_url( add_query_arg( 'directory_id', $id, Pcov_AdminNavigation::pcov_url( 'directories' ) ) ) . '">' . esc_html( $config['title'] ) . '</a></li>';
			}
		}
		echo '</ul><h3>' . esc_html__( 'Add directory', 'portalcove' ) . '</h3><form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="pcov-directories"><input type="hidden" name="directory_id" value="new"><p><label for="pcov-directory-form">' . esc_html__( 'Profile form', 'portalcove' ) . '</label><select id="pcov-directory-form" name="form_id" required><option value="">' . esc_html__( 'Choose an enabled user form', 'portalcove' ) . '</option>';
		$forms = get_posts(
			array(
				'post_type'   => Pcov_DefinitionTypes::pcov_post_type( 'form' ),
				'post_status' => Pcov_DefinitionTypes::pcov_status( 'enabled' ),
				'numberposts' => 100,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		foreach ( $forms as $post ) {
			$form = $this->pcov_definitions->pcov_get_definition( 'form', (int) $post->ID );
			if ( is_array( $form ) && 'user' === ( $form['payload']['target']['kind'] ?? null ) ) {
				echo '<option value="' . esc_attr( (string) $post->ID ) . '">' . esc_html( $form['payload']['name'] ?? sprintf( /* translators: %d: Saved form identifier. */ __( 'Form %d', 'portalcove' ), $post->ID ) ) . '</option>';
			}
		}
		echo '</select></p><p><label for="pcov-directory-page">' . esc_html__( 'Published directory page', 'portalcove' ) . '</label><select id="pcov-directory-page" name="page_id" required><option value="">' . esc_html__( 'Choose a published page', 'portalcove' ) . '</option>';
		$pages = get_pages(
			array(
				'post_status' => 'publish',
				'number'      => 100,
			)
		);
		foreach ( $pages as $page ) {
			if ( '' === $page->post_password && user_can( $actor['user_id'], 'edit_post', (int) $page->ID ) ) {
				echo '<option value="' . esc_attr( (string) $page->ID ) . '">' . esc_html( $page->post_title ) . '</option>';
			}
		}
		echo '</select></p><button type="submit" class="button button-secondary">' . esc_html__( 'Review directory settings', 'portalcove' ) . '</button></form>';
	}

	/**
	 * Parses an exact positive selector without coercing arbitrary strings.
	 *
	 * @since 0.1.0
	 * @param mixed $value Unsaved native query value.
	 * @return int Positive identifier, or zero for an invalid selector.
	 */
	private static function pcov_id( mixed $value ): int {
		return is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]{0,14}$/D', $value ) && (float) $value <= min( PHP_INT_MAX, 9007199254740991 ) ? (int) $value : 0;
	}

	/**
	 * Shows a safe current selection failure without submitted configuration.
	 *
	 * @since 0.1.0
	 */
	private function pcov_notice(): void {
		echo '<div role="alert"><p>' . esc_html__( 'Choose a current directory, enabled profile form and published page you can manage.', 'portalcove' ) . '</p></div>';
	}
}
