<?php
/**
 * Native placements and request composition for current saved directories.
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
 * Composes actual directory views and the existing private owner editor.
 *
 * @since 0.1.0
 */
final class Pcov_DirectoryModule {
	/**
	 * Actual saved directory service.
	 *
	 * @var Pcov_Directory
	 */
	private Pcov_Directory $pcov_directory;
	/**
	 * Actual public profile components.
	 *
	 * @var Pcov_ProfileDisplay
	 */
	private Pcov_ProfileDisplay $pcov_display;
	/**
	 * Anonymous authorized profile metadata.
	 *
	 * @var Pcov_ProfileSeo
	 */
	private Pcov_ProfileSeo $pcov_seo;
	/**
	 * Finite actual REST transport.
	 *
	 * @var Pcov_DirectoryRoutes
	 */
	private Pcov_DirectoryRoutes $pcov_routes;
	/**
	 * Actual current viewer issuer.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current saved directory identities.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Actual C17 owner editor; missing selected renderer refuses.
	 *
	 * @var ?Pcov_ProfileModule
	 */
	private ?Pcov_ProfileModule $pcov_profiles;
	/**
	 * Binds actual selected services without installing shared application wiring.
	 *
	 * @since 0.1.0
	 * @param Pcov_Directory              $directory Current directory reader.
	 * @param Pcov_ProfileDisplay         $display Current profile tab reader.
	 * @param Pcov_ProfileSeo             $seo Current anonymous metadata reader.
	 * @param Pcov_DirectoryRoutes        $routes Actual bounded REST transport.
	 * @param Pcov_WordPressActorResolver $actors Current request actor issuer.
	 * @param Pcov_DefinitionRepository   $definitions Current saved directory identities.
	 * @param Pcov_ProfileModule|null     $profiles Actual C17 owner profile renderer.
	 */
	public function __construct( Pcov_Directory $directory, Pcov_ProfileDisplay $display, Pcov_ProfileSeo $seo, Pcov_DirectoryRoutes $routes, Pcov_WordPressActorResolver $actors, Pcov_DefinitionRepository $definitions, ?Pcov_ProfileModule $profiles = null ) {
		$this->pcov_directory   = $directory;
		$this->pcov_display     = $display;
		$this->pcov_seo         = $seo;
		$this->pcov_routes      = $routes;
		$this->pcov_actors      = $actors;
		$this->pcov_definitions = $definitions;
		$this->pcov_profiles    = $profiles;
		$this->pcov_routes->pcov_set_preview( array( $this, 'pcov_mini' ) );
	}
	/**
	 * Registers owned read transport, native mini blocks and request preparation.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		$this->pcov_seo->pcov_register();
		add_action( 'rest_api_init', array( $this->pcov_routes, 'pcov_register' ) );
		add_action( 'template_redirect', array( $this, 'pcov_prepare_request' ), 2 );
		add_action( 'init', array( $this, 'pcov_register_blocks' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'pcov_editor_assets' ) );
	}
	/**
	 * Resolves a real member or the fixed public directory purpose.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Actual current viewer.
	 */
	public function pcov_actor(): array|\WP_Error {
		$actor = $this->pcov_actors->pcov_current_user();
		return is_wp_error( $actor ) && ! is_user_logged_in() ? $this->pcov_actors->pcov_public( 'directory' ) : $actor;
	}
	/**
	 * Binds SEO before the document head only on the exact configured profile page.
	 *
	 * @since 0.1.0
	 */
	public function pcov_prepare_request(): void {
		$id    = get_query_var( 'pcov_directory' );
		$token = get_query_var( 'pcov_member' );
		if ( ! is_scalar( $id ) || ! is_string( $token ) || '' === $token || 1 !== preg_match( '/\A[1-9][0-9]*\z/D', (string) $id ) ) {
			return;
		}
		$config = $this->pcov_directory->pcov_config( (int) $id );
		if ( is_wp_error( $config ) || ! is_page( $config['page_id'] ) ) {
			return;
		}
		nocache_headers();
		$actor   = $this->pcov_actor();
		$profile = is_wp_error( $actor ) ? $actor : $this->pcov_directory->pcov_resolve( $actor, (int) $id, $token );
		if ( is_wp_error( $profile ) ) {
			status_header( 404 );
			$GLOBALS['wp_query']->set_404();
			return;
		}
		$this->pcov_seo->pcov_bind( (int) $id, $profile['id'] );
	}
	/**
	 * Renders the actual configured directory or selected profile on its local native page.
	 *
	 * @since 0.1.0
	 * @param int    $directory_id Saved directory identity.
	 * @param array  $raw_query Current unslashed query without authority.
	 * @param string $base_url Actual local embedding page URL.
	 * @param bool   $profile_only Whether this fixed placement selects the profile component.
	 * @param bool   $preview_only Whether commands and the private owner editor must remain absent.
	 * @return string|\WP_Error Actual scoped markup or explicit refusal.
	 */
	public function pcov_render( int $directory_id, array $raw_query, string $base_url, bool $profile_only = false, bool $preview_only = false ): string|\WP_Error {
		if ( ! Pcov_Context::pcov_local_url( $base_url ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_configuration', 503 );
		}
		$actor = $this->pcov_actor();
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$config     = $this->pcov_directory->pcov_config( $directory_id );
		$descriptor = $this->pcov_directory->pcov_descriptor( $actor, $directory_id );
		if ( is_wp_error( $config ) || is_wp_error( $descriptor ) ) {
			return is_wp_error( $config ) ? $config : $descriptor;
		}
		$config['list_field_ids'] = array_values( array_intersect( $config['list_field_ids'], array_keys( $descriptor['labels'] ) ) );
		$config['filters']        = array_intersect_key( $config['filters'], $descriptor['labels'] );
		$token                    = $raw_query['pcov_member'] ?? '';
		if ( ! is_string( $token ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_query', 400 );
		}
		if ( '' === $token && $profile_only && 'user' === $actor['kind'] ) {
			$user  = get_userdata( $actor['user_id'] );
			$token = 'username' === $config['profile_key'] ? $user->user_nicename : (string) $user->ID;
		}
		wp_enqueue_style( 'pcov-directory', plugins_url( 'assets/css/pcov-directory.css', PCOV_FILE ), array(), PCOV_VERSION );
		if ( '' !== $token || $profile_only ) {
			$profile = $this->pcov_directory->pcov_resolve( $actor, $directory_id, $token );
			if ( is_wp_error( $profile ) ) {
				return $profile;
			}
			$query = self::pcov_profile_query( $raw_query );
			if ( is_wp_error( $query ) ) {
				return $query;
			}
			$model = $this->pcov_display->pcov_model( $actor, $directory_id, $profile['id'], $query );
			if ( is_wp_error( $model ) ) {
				return $model;
			}
			return $this->pcov_render_profile( $model, $config, $base_url, $preview_only );
		}
		$query = self::pcov_list_query( $raw_query );
		if ( is_wp_error( $query ) ) {
			return $query;
		}
		$model = $this->pcov_directory->pcov_list( $actor, $directory_id, $query );
		if ( is_wp_error( $model ) ) {
			return $model;
		}
		$args = array(
			'pcov_directory' => $directory_id,
			'pcov_search'    => $model['query']['search'],
			'pcov_role'      => $model['query']['role'],
			'pcov_filters'   => $model['query']['filters'],
			'pcov_sort'      => $model['query']['sort'],
			'pcov_layout'    => $model['query']['layout'],
		);
		return pcov_directory_list_view(
			$model,
			$config,
			array(
				'base_url' => $base_url,
				'labels'   => $descriptor['labels'],
				'page_url' => static fn( int $page ): string => add_query_arg( array_merge( $args, array( 'pcov_page' => $page ) ), $base_url ),
			)
		);
	}
	/**
	 * Renders the selected public profile and the actual owner-only existing profile editor.
	 *
	 * @since 0.1.0
	 * @param array  $model Current scoped public profile.
	 * @param array  $config Current saved directory.
	 * @param string $base_url Current local embedding page.
	 * @param bool   $preview_only Whether the actual private editor must remain absent.
	 * @return string|\WP_Error Current HTML or unavailable required editor.
	 */
	private function pcov_render_profile( array $model, array $config, string $base_url, bool $preview_only ): string|\WP_Error {
		$profile     = $model['profile'];
		$profile_url = $profile['url'];
		$view        = array(
			'back_url' => add_query_arg( 'pcov_directory', $config['id'], $base_url ),
			'tab_url'  => static fn( string $tab ): string => add_query_arg( 'pcov_tab', $tab, $profile_url ),
			'page_url' => static fn( int $page ): string => add_query_arg(
				array(
					'pcov_tab'  => $model['tab']['id'],
					'pcov_page' => $page,
				),
				$profile_url
			),
		);
		if ( $model['owner_images'] && ! $preview_only ) {
			if ( null === $this->pcov_profiles ) {
				return Pcov_Directory::pcov_error( 'pcov_directory_owner_editor_unavailable', 503 );
			}
			$editor = $this->pcov_profiles->pcov_render();
			if ( is_wp_error( $editor ) ) {
				return $editor;
			}
			$view['owner_editor'] = $editor;
			$view['owner_config'] = array(
				'endpoint'          => rest_url( 'portalcove/v1/directories/' . $config['id'] . '/images' ),
				'nonce'             => wp_create_nonce( 'wp_rest' ),
				'expected_revision' => $profile['revision'],
				'user_id'           => $profile['id'],
				'slots'             => array_filter(
					array(
						'avatar' => $config['avatar_field_id'],
						'cover'  => $config['cover_field_id'],
					)
				),
			);
			wp_enqueue_script( 'pcov-directory', plugins_url( 'assets/js/pcov-directory.js', PCOV_FILE ), array( 'wp-i18n' ), PCOV_VERSION, true );
		}
		return pcov_directory_profile_view( $model, $view );
	}
	/**
	 * Maps only fixed ordinary page selectors to the saved directory query.
	 *
	 * @since 0.1.0
	 * @param array $raw Actual unslashed native page query.
	 * @return array|\WP_Error Finite current list choices.
	 */
	public static function pcov_list_query( array $raw ): array|\WP_Error {
		$query = array();
		foreach ( array(
			'pcov_search' => 'search',
			'pcov_role'   => 'role',
			'pcov_sort'   => 'sort',
			'pcov_layout' => 'layout',
		) as $key => $name ) {
			if ( array_key_exists( $key, $raw ) ) {
				if ( ! is_string( $raw[ $key ] ) ) {
					return Pcov_Directory::pcov_error( 'pcov_directory_query', 400 );
				}
				$query[ $name ] = $raw[ $key ];
			}
		}
		if ( isset( $raw['pcov_page'] ) ) {
			if ( ! is_string( $raw['pcov_page'] ) || 1 !== preg_match( '/\A[1-9][0-9]{0,5}\z/D', $raw['pcov_page'] ) ) {
				return Pcov_Directory::pcov_error( 'pcov_directory_query', 400 );
			}
			$query['page'] = (int) $raw['pcov_page'];
		}
		if ( isset( $raw['pcov_filters'] ) ) {
			if ( ! is_array( $raw['pcov_filters'] ) ) {
				return Pcov_Directory::pcov_error( 'pcov_directory_query', 400 );
			}
			$query['filters'] = array_filter( $raw['pcov_filters'], static fn( mixed $value ): bool => '' !== $value );
		}
		return $query;
	}
	/**
	 * Maps only fixed profile tab and pagination selectors.
	 *
	 * @since 0.1.0
	 * @param array $raw Actual unslashed native page query.
	 * @return array|\WP_Error Finite current profile choices.
	 */
	public static function pcov_profile_query( array $raw ): array|\WP_Error {
		$query = array();
		if ( isset( $raw['pcov_tab'] ) ) {
			if ( ! is_string( $raw['pcov_tab'] ) ) {
				return Pcov_Directory::pcov_error( 'pcov_directory_query', 400 );
			}
			$query['tab'] = $raw['pcov_tab'];
		}
		if ( isset( $raw['pcov_page'] ) ) {
			if ( ! is_string( $raw['pcov_page'] ) || 1 !== preg_match( '/\A[1-9][0-9]{0,5}\z/D', $raw['pcov_page'] ) || (int) $raw['pcov_page'] > 100000 ) {
				return Pcov_Directory::pcov_error( 'pcov_directory_query', 400 );
			}
			$query['page'] = (int) $raw['pcov_page'];
		}
		return $query;
	}
	/**
	 * Registers four native reusable public profile mini blocks with current read authorization.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register_blocks(): void {
		foreach ( array( 'card', 'avatar', 'cover', 'field' ) as $component ) {
			register_block_type(
				'portalcove/profile-' . $component,
				array(
					'api_version'     => 3,
					'attributes'      => array(
						'directoryId' => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'userId'      => array(
							'type'    => 'integer',
							'default' => 0,
						),
						'fieldId'     => array(
							'type'    => 'string',
							'default' => '',
						),
					),
					'render_callback' => function ( array $attributes ) use ( $component ): string {
									$actor = $this->pcov_actor();
									$html = is_wp_error( $actor ) ? $actor : $this->pcov_mini( $actor, $attributes['directoryId'] ?? 0, $attributes['userId'] ?? 0, $component, $attributes['fieldId'] ?? '' );
									return is_wp_error( $html ) ? '<p class="pcov-directory">' . esc_html__( 'This public profile component is unavailable.', 'portalcove' ) . '</p>' : $html;
					},
				)
			);
		}
	}
	/**
	 * Renders a native mini block using the same direct-profile and selected-field authority.
	 *
	 * @since 0.1.0
	 * @param array  $actor Current viewer.
	 * @param int    $directory_id Saved directory.
	 * @param int    $user_id Exact scoped native user.
	 * @param string $component Fixed card, avatar, cover or field component.
	 * @param string $field_id Exact saved field for the field component.
	 * @return string|\WP_Error Current safe component markup.
	 */
	public function pcov_mini( array $actor, int $directory_id, int $user_id, string $component, string $field_id = '' ): string|\WP_Error {
		if ( ! in_array( $component, array( 'card', 'avatar', 'cover', 'field' ), true ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_query', 400 );
		}
		$profile = $this->pcov_directory->pcov_profile( $actor, $directory_id, $user_id );
		$config  = $this->pcov_directory->pcov_config( $directory_id );
		if ( is_wp_error( $profile ) || is_wp_error( $config ) ) {
			return is_wp_error( $profile ) ? $profile : $config;
		}
		$selected = 'avatar' === $component ? $config['avatar_field_id'] : ( 'cover' === $component ? $config['cover_field_id'] : $field_id );
		if ( 'card' !== $component && ( ! is_string( $selected ) || ! isset( $profile['fields'][ $selected ] ) ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_unavailable', 404 );
		}
		wp_enqueue_style( 'pcov-directory', plugins_url( 'assets/css/pcov-directory.css', PCOV_FILE ), array(), PCOV_VERSION );
		ob_start();
		echo '<section class="pcov-directory pcov-directory__member" aria-label="' . esc_attr( $profile['name'] ) . '">';
		if ( 'card' === $component ) {
			echo '<h3><a href="' . esc_url( $profile['url'] ) . '">' . esc_html( $profile['name'] ) . '</a></h3><dl>';
			foreach ( $config['list_field_ids'] as $id ) {
				if ( isset( $profile['fields'][ $id ] ) ) {
					echo '<dt>' . esc_html( $profile['fields'][ $id ]['label'] ) . '</dt><dd>';
					pcov_directory_field_view( $profile['fields'][ $id ], $config['bio_length'] );
					echo '</dd>';
				}
			}
			echo '</dl>';
		} else {
			pcov_directory_field_view( $profile['fields'][ $selected ], $config['bio_length'] );
		}
		echo '</section>';
		return (string) ob_get_clean();
	}
	/**
	 * Loads actual native editor dependencies only in the block editor.
	 *
	 * @since 0.1.0
	 */
	public function pcov_editor_assets(): void {
		wp_enqueue_style( 'pcov-directory', plugins_url( 'assets/css/pcov-directory.css', PCOV_FILE ), array(), PCOV_VERSION );
		wp_enqueue_script( 'pcov-directory-blocks', plugins_url( 'assets/js/pcov-directory.js', PCOV_FILE ), array( 'wp-i18n', 'wp-blocks', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch' ), PCOV_VERSION, true );
	}
}
