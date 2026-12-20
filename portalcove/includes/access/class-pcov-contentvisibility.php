<?php
/**
 * Server-side content, partial-content and menu visibility.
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
 * Enforces configured visibility on direct pages, queries, REST and menus.
 *
 * @since 0.1.0
 */
final class Pcov_ContentVisibility {
	/**
	 * Shared actor authority.
	 *
	 * @var Pcov_WordPressActorResolver
	 */
	private Pcov_WordPressActorResolver $pcov_actors;
	/**
	 * Mutation policy.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;
	/**
	 * Current configuration.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Current access settings.
	 *
	 * @var Pcov_AccessSettings
	 */
	private Pcov_AccessSettings $pcov_settings;
	/**
	 * Current entitlement eligibility reader.
	 *
	 * @var callable|null
	 */
	private $pcov_plans;
	/**
	 * Construct the visibility service without registering hooks.
	 *
	 * @since 0.1.0
	 * @param Pcov_WordPressActorResolver $actors Shared actor resolver.
	 * @param Pcov_Policy                 $policy Shared mutation policy.
	 * @param Pcov_DefinitionRepository   $definitions Revisioned configuration.
	 * @param callable|null               $plans Return bool or WP_Error for actor and required plan IDs.
	 */
	public function __construct( Pcov_WordPressActorResolver $actors, Pcov_Policy $policy, Pcov_DefinitionRepository $definitions, ?callable $plans = null ) {
		$this->pcov_actors      = $actors;
		$this->pcov_policy      = $policy;
		$this->pcov_definitions = $definitions;
		$this->pcov_settings    = new Pcov_AccessSettings( $definitions );
		$this->pcov_plans       = $plans;
	}
	/**
	 * Register finite WordPress visibility hooks once during root construction.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_register(): void {
		add_action( 'template_redirect', array( $this, 'pcov_guard_page' ), 0 );
		add_action( 'pre_get_posts', array( $this, 'pcov_filter_query' ) );
		add_filter( 'wp_nav_menu_objects', array( $this, 'pcov_filter_menu' ), 10 );
		add_filter( 'get_the_excerpt', array( $this, 'pcov_filter_excerpt' ), 0, 2 );
		add_filter( 'the_content', array( $this, 'pcov_filter_content' ), 0 );
		add_shortcode( 'pcov_restrict', array( $this, 'pcov_partial' ) );
		add_action( 'rest_api_init', array( $this, 'pcov_register_rest' ) );
	}

	/**
	 * Register public data guards after selected custom types and taxonomies exist.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_register_rest(): void {
		foreach ( get_taxonomies( array( 'show_in_rest' => true ) ) as $taxonomy ) {
			add_filter( 'rest_prepare_' . $taxonomy, array( $this, 'pcov_filter_rest_term' ), 0, 3 );
			add_filter( 'rest_' . $taxonomy . '_query', array( $this, 'pcov_filter_rest_terms' ), 10, 2 );
		}
		foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
			add_filter( 'rest_prepare_' . $post_type, array( $this, 'pcov_filter_rest_post' ), 0, 3 );
			add_filter( 'rest_' . $post_type . '_query', array( $this, 'pcov_filter_rest_query' ), 10, 2 );
		}
	}
	/**
	 * Evaluate a saved visibility rule against fresh viewer authority.
	 *
	 * @since 0.1.0
	 * @param array      $actor Resolver-issued current viewer.
	 * @param string     $kind post, menu, term or partial.
	 * @param int|string $id Exact saved identity; term uses taxonomy:id.
	 * @return bool|\WP_Error Whether configured visibility permits this viewer.
	 */
	public function pcov_can_view( array $actor, string $kind, int|string $id ): bool|\WP_Error {
		$authority = $this->pcov_actors->pcov_revalidate( $actor );
		if ( is_wp_error( $authority ) ) {
			return $authority;
		}
		$groups = array(
			'post'    => 'content_rules',
			'menu'    => 'menu_rules',
			'term'    => 'term_rules',
			'partial' => 'partial_rules',
		);
		if ( ! isset( $groups[ $kind ] ) ) {
			return Pcov_AccessSettings::pcov_error( 'pcov_invalid_request', __( 'This visibility target is invalid.', 'portalcove' ), 400 );
		}
		$record = $this->pcov_settings->pcov_read();
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		$rule = $record['values'][ $groups[ $kind ] ][ $id ] ?? null;
		if ( null === $rule ) {
			return 'partial' !== $kind;
		}
		if ( ! is_array( $rule ) || ! Pcov_AccessSettings::pcov_audience( $rule['audience'] ?? array(), $actor ) ) {
			return false;
		}
		if ( ! empty( $rule['plan_ids'] ) ) {
			if ( null === $this->pcov_plans || ! is_array( $rule['plan_ids'] ) ) {
				return Pcov_AccessSettings::pcov_error( 'pcov_dependency_unavailable', __( 'Membership eligibility is temporarily unavailable.', 'portalcove' ), 503 );
			}
			$result = call_user_func( $this->pcov_plans, $actor, $rule['plan_ids'] );
			return is_wp_error( $result ) ? $result : true === $result;
		}
		return true;
	}
	/**
	 * Save one visibility decision for a bounded set of selected objects.
	 *
	 * @since 0.1.0
	 * @param array      $actor Authorized configuration actor.
	 * @param string     $kind post, menu, term or partial.
	 * @param array      $ids Explicit selected identities, never an unbounded query.
	 * @param array|null $rule Saved restriction or null to remove it.
	 * @param int        $expected_revision Expected access configuration revision.
	 * @return array|\WP_Error Actual settings snapshot.
	 */
	public function pcov_save_rules( array $actor, string $kind, array $ids, ?array $rule, int $expected_revision ): array|\WP_Error {
		$groups = array(
			'post'    => 'content_rules',
			'menu'    => 'menu_rules',
			'term'    => 'term_rules',
			'partial' => 'partial_rules',
		);
		if ( ! isset( $groups[ $kind ] ) || count( $ids ) < 1 || count( $ids ) > 500 ) {
			return Pcov_AccessSettings::pcov_error( 'pcov_invalid_request', __( 'Select between 1 and 500 visibility targets.', 'portalcove' ), 400 );
		}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			'pcov_settings_save',
			array(
				'kind'     => 'definition',
				'id'       => null,
				'type'     => 'access',
				'revision' => $expected_revision,
			),
			array()
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		if ( null !== $rule && ! $this->pcov_valid_rule( $rule ) ) {
			return Pcov_AccessSettings::pcov_error( 'pcov_invalid_request', __( 'The visibility audience is invalid.', 'portalcove' ), 400 );
		}
		$record = $this->pcov_settings->pcov_read();
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		if ( $record['revision'] !== $expected_revision ) {
			return Pcov_AccessSettings::pcov_error( 'pcov_revision_conflict', __( 'Visibility settings changed. Reload before saving.', 'portalcove' ), 409 );
		}
		$values = $record['values'][ $groups[ $kind ] ] ?? array();
		foreach ( $ids as $id ) {
			if ( ! $this->pcov_valid_target( $kind, $id ) ) {
				return Pcov_AccessSettings::pcov_error( 'pcov_invalid_request', __( 'A visibility target is invalid.', 'portalcove' ), 400 );
			}
			if ( null === $rule ) {
				unset( $values[ $id ] );
			} else {
				$values[ $id ] = $rule;
			}
		}
		return $this->pcov_definitions->pcov_cas_settings( 'access', array( 'values' => array( $groups[ $kind ] => $values ) ), $expected_revision );
	}
	/**
	 * Guard direct full-content and taxonomy archive responses before rendering.
	 *
	 * @since 0.1.0
	 * @return void
	 */
	public function pcov_guard_page(): void {
		$record = $this->pcov_settings->pcov_read();
		if ( is_wp_error( $record ) || ! empty( $record['values']['content_rules'] ) || ! empty( $record['values']['partial_rules'] ) || ! empty( $record['values']['menu_rules'] ) || ! empty( $record['values']['term_rules'] ) ) {
			nocache_headers(); }
		$actor  = $this->pcov_viewer();
		$object = get_queried_object();
		if ( $object instanceof \WP_Post ) {
			$allowed = $this->pcov_can_view( $actor, 'post', (int) $object->ID ); } elseif ( $object instanceof \WP_Term ) {
			$allowed = $this->pcov_can_view( $actor, 'term', $object->taxonomy . ':' . $object->term_id ); } else {
				return; }
			if ( true !== $allowed ) {
				$status = is_wp_error( $allowed ) ? ( $allowed->get_error_data()['status'] ?? 503 ) : ( 'user' === $actor['kind'] ? 403 : 401 );
				wp_die( wp_kses_post( $this->pcov_access_message( $object instanceof \WP_Post ? (int) $object->ID : null ) ), esc_html__( 'Access required', 'portalcove' ), array( 'response' => (int) $status ) );
			}
	}
	/**
	 * Exclude denied content from primary and secondary public post queries.
	 *
	 * @since 0.1.0
	 * @param \WP_Query $query Current query.
	 * @return void
	 */
	public function pcov_filter_query( \WP_Query $query ): void {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || $query->is_singular() ) {
			return;
		}
		$denied = $this->pcov_denied_posts();
		if ( is_wp_error( $denied ) ) {
			$query->set( 'post__in', array( 0 ) );
			return;
		}
		$query->set( 'post__not_in', array_values( array_unique( array_merge( (array) $query->get( 'post__not_in' ), $denied ) ) ) );
	}
	/**
	 * Restrict REST collection rows and counts with the same viewer predicate.
	 *
	 * @since 0.1.0
	 * @param array            $args Validated native REST query.
	 * @param \WP_REST_Request $request Current REST request.
	 * @return array Native query arguments.
	 */
	public function pcov_filter_rest_query( array $args, \WP_REST_Request $request ): array {
		if ( 'edit' === $request->get_param( 'context' ) ) {
			return $args; }
		$denied = $this->pcov_denied_posts();
		if ( is_wp_error( $denied ) ) {
			$args['post__in'] = array( 0 );
			return $args;
		}
		$args['post__not_in'] = array_values( array_unique( array_merge( $args['post__not_in'] ?? array(), $denied ) ) );
		return $args;
	}
	/**
	 * Stop direct REST disclosure, including excerpt and embedded fields.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Response|\WP_Error $response Prepared native response.
	 * @param \WP_Post                    $post Current native object.
	 * @param \WP_REST_Request            $request Current REST request.
	 * @return \WP_REST_Response|\WP_Error Authorized response or safe denial.
	 */
	public function pcov_filter_rest_post( \WP_REST_Response|\WP_Error $response, \WP_Post $post, \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( 'edit' === $request->get_param( 'context' ) ) {
			return $response; }
		$allowed = $this->pcov_can_view( $this->pcov_viewer(), 'post', (int) $post->ID );
		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : Pcov_AccessSettings::pcov_error( 'pcov_forbidden', __( 'This content is unavailable for your current access.', 'portalcove' ) );
		}
		if ( $response instanceof \WP_REST_Response ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}
	/**
	 * Hide disallowed menu items and descendants without granting destination access.
	 *
	 * @since 0.1.0
	 * @param array $items Native menu items.
	 * @return array Visible menu items.
	 */
	public function pcov_filter_menu( array $items ): array {
		$actor  = $this->pcov_viewer();
		$hidden = array();
		foreach ( $items as $item ) {
			$allowed = $this->pcov_can_view( $actor, 'menu', (int) $item->ID );
			if ( true === $allowed && 'post_type' === $item->type ) {
				$allowed = $this->pcov_can_view( $actor, 'post', (int) $item->object_id );
			}
			if ( true === $allowed && 'taxonomy' === $item->type ) {
				$allowed = $this->pcov_can_view( $actor, 'term', $item->object . ':' . $item->object_id );
			}
			if ( true !== $allowed ) {
				$hidden[] = (int) $item->ID;
			}
		}
		do {
			$changed = false;
			foreach ( $items as $item ) {
				if ( in_array( (int) $item->menu_item_parent, $hidden, true ) && ! in_array( (int) $item->ID, $hidden, true ) ) {
					$hidden[] = (int) $item->ID;
					$changed  = true;
				}
			}
		} while ( $changed );
		return array_values( array_filter( $items, static fn( $item ) => ! in_array( (int) $item->ID, $hidden, true ) ) );
	}
	/**
	 * Prevent protected excerpts outside normal template rendering.
	 *
	 * @since 0.1.0
	 * @param string   $excerpt Current excerpt.
	 * @param \WP_Post $post Current native object.
	 * @return string Allowed excerpt or empty content.
	 */
	public function pcov_filter_excerpt( string $excerpt, \WP_Post $post ): string {
		return true === $this->pcov_can_view( $this->pcov_viewer(), 'post', (int) $post->ID ) ? $excerpt : '';
	}
	/**
	 * Render one saved partial rule; shortcode attributes never create an audience.
	 *
	 * @since 0.1.0
	 * @param array|string $attributes Public shortcode attributes.
	 * @param string|null  $content Contained author content.
	 * @return string Permitted content or a safe access message.
	 */
	public function pcov_partial( array|string $attributes, ?string $content = null ): string {
		$attributes = shortcode_atts( array( 'id' => '' ), $attributes, 'pcov_restrict' );
		if ( ! is_string( $attributes['id'] ) || ! preg_match( '/\A[a-z0-9_-]{1,64}\z/D', $attributes['id'] ) || true !== $this->pcov_can_view( $this->pcov_viewer(), 'partial', $attributes['id'] ) ) {
			return $this->pcov_access_message( null );
		}
		return do_shortcode( $content ?? '' );
	}
	/**
	 * Resolve the current viewer without accepting posted user identity.
	 *
	 * @since 0.1.0
	 * @return array Current authenticated or public content actor.
	 */
	private function pcov_viewer(): array {
		$actor = $this->pcov_actors->pcov_current_user();
		return is_wp_error( $actor ) ? $this->pcov_actors->pcov_public( 'content_view' ) : $actor;
	}
	/**
	 * Evaluate every configured full-content restriction before query execution.
	 *
	 * @since 0.1.0
	 * @return array|\WP_Error Denied native IDs or unavailable facts.
	 */
	private function pcov_denied_posts(): array|\WP_Error {
		$record = $this->pcov_settings->pcov_read();
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		$actor  = $this->pcov_viewer();
		$denied = array();
		foreach ( array_keys( $record['values']['content_rules'] ?? array() ) as $id ) {
			$allowed = $this->pcov_can_view( $actor, 'post', (int) $id );
			if ( true !== $allowed ) {
				$denied[] = (int) $id;
			}
		}
		return $denied;
	}
	/**
	 * Validate the small saved visibility-rule shape.
	 *
	 * @since 0.1.0
	 * @param array $rule Saved rule candidate.
	 * @return bool Whether all selected identifiers and selectors are valid.
	 */
	private function pcov_valid_rule( array $rule ): bool {
		if ( array_diff( array_keys( $rule ), array( 'audience', 'plan_ids' ) ) || ! is_array( $rule['audience'] ?? null ) ) {
			return false;
		}
		$audience = $rule['audience'];
		if ( array_diff( array_keys( $audience ), array( 'authentication', 'roles', 'user_ids' ) ) || ! in_array( $audience['authentication'] ?? 'any', array( 'any', 'logged_in', 'logged_out' ), true ) ) {
			return false;
		}
		foreach ( $audience['roles'] ?? array() as $role ) {
			if ( ! is_string( $role ) || ! get_role( $role ) ) {
				return false;
			}
		}
		foreach ( $audience['user_ids'] ?? array() as $user_id ) {
			if ( ! is_int( $user_id ) || $user_id < 1 || ! get_userdata( $user_id ) ) {
				return false;
			}
		}
		foreach ( $rule['plan_ids'] ?? array() as $plan_id ) {
			if ( ! is_int( $plan_id ) || $plan_id < 1 ) {
				return false;
			}
		}
		return true;
	}
	/**
	 * Validate an existing native object or a saved partial-rule key.
	 *
	 * @since 0.1.0
	 * @param string $kind Saved visibility target kind.
	 * @param mixed  $id Candidate identity.
	 * @return bool Whether the target exists with the expected kind.
	 */
	private function pcov_valid_target( string $kind, mixed $id ): bool {
		if ( 'partial' === $kind ) {
			return is_string( $id ) && 1 === preg_match( '/\A[a-z0-9_-]{1,64}\z/D', $id );
		}
		if ( 'term' === $kind ) {
			if ( ! is_string( $id ) || ! preg_match( '/\A([a-z0-9_-]+):([1-9][0-9]*)\z/D', $id, $matches ) ) {
				return false;
			}
			$term = get_term( (int) $matches[2], $matches[1] );
			return $term instanceof \WP_Term;
		}
		if ( ! is_int( $id ) || $id < 1 ) {
			return false;
		}
		$post = get_post( $id );
		return $post instanceof \WP_Post && ( 'menu' !== $kind || 'nav_menu_item' === $post->post_type );
	}
	/**
	 * Guard ordinary filtered body output as well as direct page responses.
	 *
	 * @since 0.1.0
	 * @param string $content Current native body content.
	 * @return string Allowed body or a safe access message.
	 */
	public function pcov_filter_content( string $content ): string {
		$post = $GLOBALS['post'] ?? null;
		if ( ! $post instanceof \WP_Post ) {
			return $content; }
		return true === $this->pcov_can_view( $this->pcov_viewer(), 'post', (int) $post->ID ) ? $content : $this->pcov_access_message( (int) $post->ID );
	}

	/**
	 * Restrict public taxonomy collection rows and counts without altering term submission.
	 *
	 * @since 0.1.0
	 * @param array            $args Native REST term query arguments.
	 * @param \WP_REST_Request $request Current core request with native context authorization.
	 * @return array Restricted public query arguments.
	 */
	public function pcov_filter_rest_terms( array $args, \WP_REST_Request $request ): array {
		if ( 'edit' === $request->get_param( 'context' ) ) {
			return $args; }
		$record = $this->pcov_settings->pcov_read();
		if ( is_wp_error( $record ) ) {
			$args['include'] = array( 0 );
			return $args; }
		$actor  = $this->pcov_viewer();
		$denied = array();
		foreach ( array_keys( $record['values']['term_rules'] ?? array() ) as $key ) {
			if ( true !== $this->pcov_can_view( $actor, 'term', $key ) ) {
				$parts = explode( ':', $key );
				if ( 2 === count( $parts ) ) {
					$denied[] = (int) $parts[1]; }
			}
		}
		$args['exclude'] = array_values( array_unique( array_merge( $args['exclude'] ?? array(), $denied ) ) );
		if ( array() !== $denied ) {
			nocache_headers(); }
		return $args;
	}
	/**
	 * Guard direct public term REST data using the same saved viewing rules.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Response|\WP_Error $response Prepared native response.
	 * @param \WP_Term                    $term Native term.
	 * @param \WP_REST_Request            $request Core-authorized REST context.
	 * @return \WP_REST_Response|\WP_Error Authorized response or safe denial.
	 */
	public function pcov_filter_rest_term( \WP_REST_Response|\WP_Error $response, \WP_Term $term, \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( 'edit' === $request->get_param( 'context' ) ) {
			return $response; }
		$allowed = $this->pcov_can_view( $this->pcov_viewer(), 'term', $term->taxonomy . ':' . $term->term_id );
		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : Pcov_AccessSettings::pcov_error( 'pcov_forbidden', __( 'This taxonomy is unavailable for your current access.', 'portalcove' ) ); }
		return $response;
	}
	/**
	 * Provide a clear sign-in destination without revealing protected content.
	 *
	 * @since 0.1.0
	 * @param int|null $post_id Optional native destination after sign-in.
	 * @return string Safe access message markup.
	 */
	private function pcov_access_message( ?int $post_id ): string {
		$message = esc_html__( 'This content requires additional access.', 'portalcove' );
		if ( 0 === get_current_user_id() ) {
			$url      = wp_login_url( null === $post_id ? home_url( '/' ) : get_permalink( $post_id ) );
			$message .= ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Sign in', 'portalcove' ) . '</a>';
		}
		return '<p class="pcov-access-message">' . $message . '</p>';
	}
}
