<?php
/**
 * Opt-in SEO and local permalinks for explicitly public directory profiles.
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
 * Derives metadata as an anonymous directory viewer and never from private account fields.
 *
 * @since 0.1.0
 */
final class Pcov_ProfileSeo {
	/**
	 * Current configured directory and public profile authority.
	 *
	 * @var Pcov_Directory
	 */
	private Pcov_Directory $pcov_directory;
	/**
	 * Actual shared public directory actor issuer.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Current saved directory permalink configuration.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Authorized request-local public metadata.
	 *
	 * @var array
	 */
	private array $pcov_bound = array();
	/**
	 * Binds the actual current public profile reader without side effects.
	 *
	 * @since 0.1.0
	 * @param Pcov_Directory              $directory Current directory service.
	 * @param Pcov_WordPressActorResolver $actors Actual current authority.
	 * @param Pcov_DefinitionRepository   $definitions Current saved General values.
	 */
	public function __construct( Pcov_Directory $directory, Pcov_WordPressActorResolver $actors, Pcov_DefinitionRepository $definitions ) {
		$this->pcov_directory   = $directory;
		$this->pcov_actors      = $actors;
		$this->pcov_definitions = $definitions;
	}
	/**
	 * Registers only finite native query variables and request-local metadata filters.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		add_filter( 'query_vars', array( $this, 'pcov_query_vars' ) );
		add_action( 'init', array( $this, 'pcov_rewrites' ) );
		add_filter( 'document_title_parts', array( $this, 'pcov_title' ) );
		add_filter( 'get_canonical_url', array( $this, 'pcov_canonical' ) );
		add_filter( 'wp_robots', array( $this, 'pcov_robots' ) );
		add_action( 'wp_head', array( $this, 'pcov_head' ), 5 );
	}
	/**
	 * Adds only the two fixed directory permalink selectors.
	 *
	 * @since 0.1.0
	 * @param array $vars Existing native public query variables.
	 * @return array Preserved native variables and fixed selectors.
	 */
	public function pcov_query_vars( array $vars ): array {
		return array_values( array_unique( array_merge( $vars, array( 'pcov_directory', 'pcov_member' ) ) ) );
	}
	/**
	 * Registers saved public profile paths without flushing native rewrite state.
	 *
	 * @since 0.1.0
	 */
	public function pcov_rewrites(): void {
		if ( '' === get_option( 'permalink_structure' ) ) {
			return;
		}
		$settings = $this->pcov_definitions->pcov_get_settings( 'general' );
		if ( is_wp_error( $settings ) ) {
			return;
		}
		foreach ( array_keys( $settings['values']['directories'] ?? array() ) as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				continue;
			}
			$config = $this->pcov_directory->pcov_config( $id );
			if ( is_wp_error( $config ) || ! $config['enabled'] || ! $config['public'] || ! $config['seo'] ) {
				continue;
			}
			$path = get_page_uri( $config['page_id'] );
			if ( ! is_string( $path ) || '' === $path || 'publish' !== get_post_status( $config['page_id'] ) ) {
				continue;
			}
			$prefix = preg_quote( trim( $path, '/' ) . '/' . $config['profile_base'], '#' );
			add_rewrite_rule( '^' . $prefix . '/([^/]+)/?$', 'index.php?page_id=' . $config['page_id'] . '&pcov_directory=' . $id . '&pcov_member=$matches[1]', 'top' );
		}
	}
	/**
	 * Activates current directory rules after an explicit protected settings save.
	 *
	 * This callback is composed only into the native owner configuration command.
	 * Rendering and ordinary initialization never flush rewrite state.
	 *
	 * @since 0.1.0
	 * @param int        $directory_id Saved directory identity.
	 * @param array|null $previous Exact previous saved configuration, if present.
	 * @return true|\WP_Error Actual native activation or a retryable availability refusal.
	 */
	public function pcov_activate( int $directory_id, ?array $previous ): true|\WP_Error {
		global $wp_rewrite;
		if ( ! $wp_rewrite instanceof \WP_Rewrite || ! current_user_can( 'manage_options' ) || ! current_user_can( 'pcov_manage' ) || get_current_user_id() !== wp_validate_auth_cookie( '', 'logged_in' ) ) {
			return Pcov_Directory::pcov_error( 'pcov_directory_configuration', 403 );
		}
		$current = $this->pcov_directory->pcov_config( $directory_id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( '' === get_option( 'permalink_structure' ) ) {
			return true;
		}
		if ( is_array( $previous ) && is_int( $previous['page_id'] ?? null ) ) {
			$old_query = 'index.php?page_id=' . $previous['page_id'] . '&pcov_directory=' . $directory_id . '&pcov_member=$matches[1]';
			foreach ( array( 'extra_rules_top', 'extra_rules' ) as $property ) {
				foreach ( $wp_rewrite->$property as $pattern => $query ) {
					if ( $old_query === $query ) {
						unset( $wp_rewrite->{$property}[ $pattern ] );
					}
				}
			}
		}
		$this->pcov_rewrites();
		$wp_rewrite->flush_rules( false );
		if ( $current['enabled'] && $current['public'] && $current['seo'] ) {
			$path = get_page_uri( $current['page_id'] );
			if ( ! is_string( $path ) || '' === $path ) {
				return Pcov_Directory::pcov_error( 'pcov_directory_permalinks', 503 );
			}
			$pattern = '^' . preg_quote( trim( $path, '/' ) . '/' . $current['profile_base'], '#' ) . '/([^/]+)/?$';
			$query   = 'index.php?page_id=' . $current['page_id'] . '&pcov_directory=' . $directory_id . '&pcov_member=$matches[1]';
			$rules   = get_option( 'rewrite_rules' );
			if ( ! is_array( $rules ) || ( $rules[ $pattern ] ?? null ) !== $query ) {
				return Pcov_Directory::pcov_error( 'pcov_directory_permalinks', 503 );
			}
		}
		return true;
	}

	/**
	 * Builds profile metadata through the anonymous viewer rather than a privileged preview.
	 *
	 * @since 0.1.0
	 * @param int $directory_id Current saved directory.
	 * @param int $user_id Current listed native member.
	 * @return array|\WP_Error Explicit public metadata or noindex without private data.
	 */
	public function pcov_metadata( int $directory_id, int $user_id ): array|\WP_Error {
		$config = $this->pcov_directory->pcov_config( $directory_id );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		if ( ! $config['enabled'] || ! $config['public'] || ! $config['seo'] ) {
			return array(
				'enabled'      => false,
				'title'        => '',
				'description'  => '',
				'canonical'    => '',
				'directory_id' => $directory_id,
				'user_id'      => $user_id,
				'revision'     => $config['revision'],
			);
		}
		$actor = $this->pcov_actors->pcov_public( 'directory' );
		if ( is_wp_error( $actor ) ) {
			return $actor;
		}
		$profile = $this->pcov_directory->pcov_profile( $actor, $directory_id, $user_id );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		$description = '';
		foreach ( $profile['fields'] as $field ) {
			if ( 'biography' === $field['semantic'] && is_string( $field['value'] ) ) {
				$description = mb_substr( wp_strip_all_tags( $field['value'] ), 0, 160 );
				break;
			}
		}
		return array(
			'enabled'      => true,
			'title'        => $profile['name'] . ' | ' . $config['title'],
			'description'  => $description,
			'canonical'    => $profile['url'],
			'directory_id' => $directory_id,
			'user_id'      => $user_id,
			'revision'     => $config['revision'],
		);
	}
	/**
	 * Binds only current metadata for a server-resolved selected profile request.
	 *
	 * @since 0.1.0
	 * @param int $directory_id Actual current directory identity.
	 * @param int $user_id Actual scoped member.
	 * @return true|\WP_Error Current public metadata binding or explicit refusal.
	 */
	public function pcov_bind( int $directory_id, int $user_id ): true|\WP_Error {
		$this->pcov_bound = array();
		$metadata         = $this->pcov_metadata( $directory_id, $user_id );
		if ( is_wp_error( $metadata ) ) {
			$this->pcov_bound = array(
				'enabled'      => false,
				'directory_id' => $directory_id,
				'user_id'      => $user_id,
			);
			return $metadata;
		}
		$this->pcov_bound = $metadata;
		return true;
	}
	/**
	 * Rechecks saved scope before returning any request-bound SEO data.
	 *
	 * @since 0.1.0
	 * @return array Current anonymous public metadata or an empty refusal.
	 */
	private function pcov_current(): array {
		if ( array() === $this->pcov_bound ) {
			return array();
		}
		$current = $this->pcov_metadata( $this->pcov_bound['directory_id'], $this->pcov_bound['user_id'] );
		return is_wp_error( $current ) ? array( 'enabled' => false ) : $current;
	}
	/**
	 * Changes title only for the current explicitly public selected profile.
	 *
	 * @since 0.1.0
	 * @param array $parts Existing native title parts.
	 * @return array Current public profile title or original native title.
	 */
	public function pcov_title( array $parts ): array {
		$current = $this->pcov_current();
		if ( true === ( $current['enabled'] ?? false ) ) {
			$parts['title'] = $current['title'];
		}
		return $parts;
	}
	/**
	 * Replaces a canonical URL only after current anonymous public profile authorization.
	 *
	 * @since 0.1.0
	 * @param string|false $canonical Native canonical URL.
	 * @return string|false Current public canonical URL or native value.
	 */
	public function pcov_canonical( string|false $canonical ): string|false {
		$current = $this->pcov_current();
		return true === ( $current['enabled'] ?? false ) ? $current['canonical'] : $canonical;
	}
	/**
	 * Prevents indexing when selected profile SEO is disabled or its current scope is lost.
	 *
	 * @since 0.1.0
	 * @param array $robots Native robots directives.
	 * @return array Preserved native directives with explicit private profile protection.
	 */
	public function pcov_robots( array $robots ): array {
		$current = $this->pcov_current();
		if ( array() !== $this->pcov_bound && true !== ( $current['enabled'] ?? false ) ) {
			unset( $robots['index'], $robots['follow'] );
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}
	/**
	 * Prints only the current explicitly selected public description.
	 *
	 * @since 0.1.0
	 */
	public function pcov_head(): void {
		$current = $this->pcov_current();
		if ( true === ( $current['enabled'] ?? false ) && '' !== $current['description'] ) {
			echo '<meta name="description" content="' . esc_attr( $current['description'] ) . '">' . "\n";
		}
	}
}
