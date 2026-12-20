<?php
/**
 * Finite authenticated transport for saved form media controls.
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
 * Binds every media request to a saved field and a current native target.
 *
 * @since 0.1.0
 */
final class Pcov_MediaRoutes {
	/**
	 * Current request actor issuer.
	 *
	 * @var Pcov_ActorResolver
	 */
	private Pcov_ActorResolver $pcov_actors;

	/**
	 * Trusted saved form loader.
	 *
	 * @var Pcov_FormService
	 */
	private Pcov_FormService $pcov_forms;

	/**
	 * Current native object revisions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;

	/**
	 * Current object and field authorization.
	 *
	 * @var Pcov_Policy
	 */
	private Pcov_Policy $pcov_policy;

	/**
	 * Concrete media effects and verified private bytes.
	 *
	 * @var Pcov_WordPressAssetService
	 */
	private Pcov_WordPressAssetService $pcov_assets;

	/**
	 * Authorized rich media insertion.
	 *
	 * @var Pcov_RichMedia
	 */
	private Pcov_RichMedia $pcov_rich;

	/**
	 * One response-bound private stream, never returned as JSON.
	 *
	 * @var array|null
	 */
	private ?array $pcov_stream = null;

	/**
	 * Current cookie-bound guest context, supplied only by root composition.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_guest_context = null;

	/**
	 * Attaches the one finite current guest context reader.
	 *
	 * @since 0.1.0
	 * @param callable $reader Current form ID and optional sealed media context to fresh authority.
	 */
	public function pcov_set_guest_context( callable $reader ): void {
		$this->pcov_guest_context = \Closure::fromCallable( $reader );
	}

	/**
	 * Receives the same request-scoped authority and concrete media services.
	 *
	 * @since 0.1.0
	 * @param Pcov_ActorResolver         $actors Current native-session actor issuer.
	 * @param Pcov_FormService           $forms Current saved form loader.
	 * @param Pcov_DefinitionRepository  $definitions Current native object revisions.
	 * @param Pcov_Policy                $policy Current object and field policy.
	 * @param Pcov_WordPressAssetService $assets Actual media and verified byte service.
	 * @param Pcov_RichMedia             $rich Actual authorized insertion service.
	 */
	public function __construct( Pcov_ActorResolver $actors, Pcov_FormService $forms, Pcov_DefinitionRepository $definitions, Pcov_Policy $policy, Pcov_WordPressAssetService $assets, Pcov_RichMedia $rich ) {
		$this->pcov_actors      = $actors;
		$this->pcov_forms       = $forms;
		$this->pcov_definitions = $definitions;
		$this->pcov_policy      = $policy;
		$this->pcov_assets      = $assets;
		$this->pcov_rich        = $rich;
	}

	/**
	 * Registers the ten fixed picker routes and their exact binary response filter.
	 *
	 * @since 0.1.0
	 */
	public function pcov_register(): void {
		foreach ( array( 'list', 'library', 'begin', 'chunk', 'complete', 'capture', 'crop', 'remove', 'insert' ) as $action ) {
			register_rest_route(
				'portalcove/v1',
				'/media/' . $action,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'pcov_request' ),
					'permission_callback' => array( $this, 'pcov_authenticated' ),
				)
			);
		}
		register_rest_route(
			'portalcove/v1',
			'/media/preview',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'pcov_preview' ),
				'permission_callback' => array( $this, 'pcov_authenticated' ),
			)
		);
		add_filter( 'rest_pre_serve_request', array( $this, 'pcov_serve' ), 10, 3 );
	}

	/**
	 * Requires a current native cookie session and its actual REST nonce.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native REST request.
	 * @return bool|\WP_Error True or a safe authentication refusal.
	 */
	public function pcov_authenticated( \WP_REST_Request $request ): bool|\WP_Error {
		$guest = 0 === get_current_user_id() && null !== $this->pcov_guest_context;
		if ( ! $guest && ( ! is_user_logged_in() || get_current_user_id() < 1 || wp_validate_auth_cookie( '', 'logged_in' ) !== get_current_user_id() ) ) {
			return self::pcov_error( 'pcov_auth_required', 401 );
		}
		if ( ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return self::pcov_error( 'pcov_invalid_nonce', 403 );
		}
		return true;
	}

	/**
	 * Issues finite URLs and a native-session-sealed saved-field context.
	 *
	 * @since 0.1.0
	 * @param array $actor Server-issued current actor, checked against the shared issuer.
	 * @param array $form Trusted saved form identity; the current revision is reloaded.
	 * @param array $target Actual native target and current revision.
	 * @param array $field Saved field identity; client field configuration is never accepted.
	 * @param array $native_context Actual native nonce context, empty for frontend rendering.
	 * @return array|\WP_Error Picker endpoints, REST nonce and sealed context, or refusal.
	 */
	public function pcov_config( array $actor, array $form, array $target, array $field, array $native_context = array() ): array|\WP_Error {
		$guest         = 'guest' === ( $actor['kind'] ?? null );
		$guest_context = null;
		if ( $guest ) {
			if ( array() !== $native_context || null === $this->pcov_guest_context || ! self::pcov_positive( $form['form_id'] ?? null ) ) {
				return self::pcov_error( 'pcov_media_context', 403 );
			}
			$guest_context = ( $this->pcov_guest_context )( $form['form_id'], null );
			if ( is_wp_error( $guest_context ) ) {
				return $guest_context;
			}
			$current_actor = $guest_context['actor'] ?? null;
			if ( 0 !== get_current_user_id() || ! is_array( $current_actor ) || $actor !== $current_actor || ( $guest_context['form'] ?? null ) !== $form || ( $guest_context['target'] ?? null ) !== $target || ! is_string( $guest_context['context_key'] ?? null ) ) {
				return self::pcov_error( 'pcov_media_context', 403 );
			}
		} else {
			$current_actor = $this->pcov_actors->pcov_current_user();
			if ( is_wp_error( $current_actor ) ) {
				return $current_actor;
			}
			if ( ! is_user_logged_in() || wp_validate_auth_cookie( '', 'logged_in' ) !== get_current_user_id() || $actor !== $current_actor ) {
				return self::pcov_error( 'pcov_media_context', 403 );
			}
		}
		if ( ! self::pcov_positive( $form['form_id'] ?? null ) || ! self::pcov_positive( $form['revision'] ?? null ) || ! is_string( $field['id'] ?? null ) ) {
			return self::pcov_error( 'pcov_media_context', 403 );
		}
		$envelope = array(
			'form_id'       => $form['form_id'],
			'form_revision' => $form['revision'],
			'field_id'      => $field['id'],
			'target'        => $target,
		);
		if ( array() !== $native_context ) {
			$envelope['native_profile']       = $native_context['native_profile'] ?? null;
			$envelope['native_profile_nonce'] = $native_context['native_profile_nonce'] ?? null;
		}
		if ( $guest ) {
			$envelope['guest_context'] = $guest_context['context_key'];
		}
		$loaded = $this->pcov_load( $current_actor, $envelope );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$encoded   = rawurlencode( (string) wp_json_encode( $envelope ) );
		$key       = $encoded . '.' . wp_create_nonce( 'pcov_media_context|' . $encoded );
		$endpoints = array();
		foreach ( array( 'list', 'library', 'begin', 'chunk', 'complete', 'capture', 'crop', 'preview', 'remove', 'insert' ) as $action ) {
			$endpoints[ $action ] = rest_url( 'portalcove/v1/media/' . $action );
		}
		return array(
			'endpoints'   => $endpoints,
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'context_key' => $key,
		);
	}

	/**
	 * Dispatches only the fixed JSON DTO for the actual registered media route.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native REST request with an unslashed JSON body.
	 * @return \WP_REST_Response|\WP_Error Actual media result or a safe refusal.
	 */
	public function pcov_request( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$authenticated = $this->pcov_authenticated( $request );
		if ( is_wp_error( $authenticated ) ) {
			return $authenticated;
		}
		if ( ! $request->is_json_content_type() ) {
			return self::pcov_error( 'pcov_json_required', 415 );
		}
		$body = Pcov_RequestJson::pcov_decode( $request->get_body() );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$actions = array(
			'list'     => array( 'query', 'assets' ),
			'library'  => array( 'query' ),
			'begin'    => array( 'operation_id', 'metadata' ),
			'chunk'    => array( 'operation_id', 'chunk' ),
			'complete' => array( 'operation_id', 'asset' ),
			'capture'  => array( 'operation_id', 'capture' ),
			'crop'     => array( 'operation_id', 'asset', 'rectangle' ),
			'remove'   => array( 'operation_id', 'asset' ),
			'insert'   => array( 'asset', 'kind', 'alt', 'presentation' ),
		);
		$action  = substr( $request->get_route(), strlen( '/portalcove/v1/media/' ) );
		if ( $request->get_route() !== '/portalcove/v1/media/' . $action || ! isset( $actions[ $action ] ) || array_diff( array_keys( $body ), array_merge( array( 'form_id', 'form_revision', 'field_id', 'target', 'context_key' ), $actions[ $action ] ) ) ) {
			return self::pcov_error( 'pcov_media_request', 400 );
		}
		$loaded = $this->pcov_context( $body );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		if ( 'library' === $action && 'guest' === ( $loaded['actor']['kind'] ?? null ) ) {
			return self::pcov_error( 'pcov_media_field', 403 );
		}
		$actor   = $loaded['actor'];
		$form    = $loaded['form'];
		$target  = $loaded['target'];
		$field   = $loaded['field'];
		$context = array_merge(
			$loaded['native_context'],
			array(
				'form'              => $form,
				'target'            => $target,
				'field_ids'         => array( $field['id'] ),
				'mode'              => 'draft',
				'expected_revision' => $target['revision'],
			)
		);
		if ( ( 'capture' === $action && 'signature' !== $field['type'] ) || ( 'begin' === $action && 'signature' === $field['type'] ) || ( 'insert' === $action && ! in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) ) ) {
			return self::pcov_error( 'pcov_media_field', 403 );
		}
		if ( in_array( $action, array( 'begin', 'chunk', 'complete', 'capture', 'crop', 'remove' ), true ) ) {
			if ( true === ( $field['read_only'] ?? false ) || ! is_string( $body['operation_id'] ?? null ) || 1 !== preg_match( '/\A(?:[0-9a-f]{32}|[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})\z/D', $body['operation_id'] ) ) {
				return self::pcov_error( 'pcov_media_operation', 400 );
			}
			$context['operation_id'] = $body['operation_id'];
		}
		if ( 'list' === $action || 'library' === $action ) {
			if ( array_key_exists( 'assets', $body ) ) {
				if ( 'list' !== $action || array_key_exists( 'query', $body ) || ! is_array( $body['assets'] ) || ! array_is_list( $body['assets'] ) || count( $body['assets'] ) > 100 ) {
					return self::pcov_error( 'pcov_media_request', 400 );
				}
				$items = array();
				$seen  = array();
				foreach ( $body['assets'] as $reference ) {
					$descriptor = $this->pcov_resolve( $loaded, $reference );
					if ( is_wp_error( $descriptor ) ) {
						return $descriptor;
					}
					$key = $descriptor['asset']['kind'] . ':' . $descriptor['asset']['id'];
					if ( isset( $seen[ $key ] ) ) {
						return self::pcov_error( 'pcov_media_request', 400 );
					}
					$seen[ $key ] = true;
					$items[]      = $descriptor;
				}
				return self::pcov_response( array( 'items' => $items ) );
			}
			$query = $body['query'] ?? array();
			if ( ! self::pcov_query( $query ) ) {
				return self::pcov_error( 'pcov_media_request', 400 );
			}
			$result = 'library' === $action ? $this->pcov_assets->pcov_list_library( $actor, $form, $target, $field['id'], $query, $context ) : $this->pcov_assets->pcov_list( $actor, $form, $target, $field['id'], $query, $context );
		} elseif ( 'begin' === $action ) {
			$metadata = $body['metadata'] ?? null;
			if ( ! is_array( $metadata ) || ! self::pcov_keys( $metadata, array( 'field_id', 'filename', 'expected_bytes', 'mime' ) ) || $metadata['field_id'] !== $field['id'] || ! is_string( $metadata['filename'] ) || strlen( $metadata['filename'] ) > 255 || ! self::pcov_positive( $metadata['expected_bytes'] ) || $metadata['expected_bytes'] > 67108864 || ! is_string( $metadata['mime'] ) || strlen( $metadata['mime'] ) > 127 ) {
				return self::pcov_error( 'pcov_media_request', 400 );
			}
			$result = $this->pcov_assets->pcov_begin( $actor, $form, $target, $metadata, $context );
		} elseif ( 'chunk' === $action ) {
			$chunk = $body['chunk'] ?? null;
			if ( ! is_array( $chunk ) || ! self::pcov_keys( $chunk, array( 'asset', 'index', 'bytes_base64' ) ) || ! is_int( $chunk['index'] ) || $chunk['index'] < 0 || $chunk['index'] > 65535 || ! is_string( $chunk['bytes_base64'] ) || '' === $chunk['bytes_base64'] || strlen( $chunk['bytes_base64'] ) > 87384 ) {
				return self::pcov_error( 'pcov_media_request', 400 );
			}
			if ( ! function_exists( 'sodium_base642bin' ) ) {
				require_once ABSPATH . WPINC . '/sodium_compat/autoload.php';
			}
			try {
				$bytes = sodium_base642bin( $chunk['bytes_base64'], SODIUM_BASE64_VARIANT_ORIGINAL );
			} catch ( \SodiumException $error ) {
				return self::pcov_error( 'pcov_media_request', 400 );
			}
			if ( '' === $bytes || strlen( $bytes ) > 65536 || sodium_bin2base64( $bytes, SODIUM_BASE64_VARIANT_ORIGINAL ) !== $chunk['bytes_base64'] ) {
				return self::pcov_error( 'pcov_media_request', 400 );
			}
			$checked = $this->pcov_staging( $loaded, $chunk['asset'], 'pcov_asset_write_chunk' );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$result = $this->pcov_assets->pcov_put_chunk(
				$actor,
				array(
					'asset' => $chunk['asset'],
					'index' => $chunk['index'],
					'bytes' => $bytes,
				),
				$context
			);
		} elseif ( 'complete' === $action ) {
			$checked = $this->pcov_staging( $loaded, $body['asset'] ?? null, 'pcov_asset_complete' );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$result = $this->pcov_assets->pcov_complete( $actor, $body['asset'], $context );
		} elseif ( 'capture' === $action ) {
			if ( ! is_array( $body['capture'] ?? null ) || ! self::pcov_keys( $body['capture'], array( 'strokes' ) ) ) {
				return self::pcov_error( 'pcov_media_request', 400 );
			}
			$result = $this->pcov_assets->pcov_capture_signature( $actor, $form, $target, $field['id'], $body['capture'], $context );
		} else {
			$descriptor = $this->pcov_resolve( $loaded, $body['asset'] ?? null );
			if ( is_wp_error( $descriptor ) ) {
				return $descriptor;
			}
			if ( 'crop' === $action ) {
				if ( ! is_array( $body['rectangle'] ?? null ) || ! self::pcov_keys( $body['rectangle'], array( 'x', 'y', 'width', 'height' ) ) ) {
					return self::pcov_error( 'pcov_media_request', 400 );
				}
				$result = $this->pcov_assets->pcov_crop( $actor, $form, $target, $field['id'], $body['asset'], $body['rectangle'], $context );
			} elseif ( 'remove' === $action ) {
				if ( 'private_asset' !== $body['asset']['kind'] ) {
					return self::pcov_error( 'pcov_media_request', 400 );
				}
				$result = $this->pcov_assets->pcov_remove( $actor, $body['asset'], $context );
			} else {
				if ( true === ( $field['read_only'] ?? false ) || ! is_string( $body['kind'] ?? null ) || ! is_string( $body['alt'] ?? null ) || ! is_array( $body['presentation'] ?? null ) ) {
					return self::pcov_error( 'pcov_media_request', 400 );
				}
				$html   = $this->pcov_rich->pcov_insert( $actor, $form, $target, $field['id'], $body['asset'], $body['kind'], $body['alt'], $body['presentation'], $context );
				$result = is_wp_error( $html ) ? $html : array( 'html' => $html );
			}
		}
		if ( in_array( $action, array( 'list', 'library' ), true ) && ! is_wp_error( $result ) ) {
			foreach ( $result['items'] as $index => $item ) {
				$checked = $this->pcov_resolve( $loaded, $item['asset'] ?? null );
				if ( is_wp_error( $checked ) ) {
					return $checked;
				}
				$result['items'][ $index ] = $checked;
			}
		}
		return is_wp_error( $result ) ? $result : self::pcov_response( $result );
	}

	/**
	 * Opens verified private bytes before headers or redirects only to the native attachment URL.
	 *
	 * @since 0.1.0
	 * @param \WP_REST_Request $request Actual native GET request.
	 * @return \WP_REST_Response|\WP_Error Verified response or pre-header refusal.
	 */
	public function pcov_preview( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$authenticated = $this->pcov_authenticated( $request );
		if ( is_wp_error( $authenticated ) ) {
			return $authenticated;
		}
		$query = $request->get_query_params();
		if ( isset( $query['rest_route'] ) && $query['rest_route'] === $request->get_route() ) {
			unset( $query['rest_route'] );
		}
		if ( ! self::pcov_keys( $query, array( 'kind', 'id', 'form_id', 'form_revision', 'field_id', 'context_key' ), array( 'revision' ) ) || ! in_array( $query['kind'], array( 'private_asset', 'attachment' ), true ) ) {
			return self::pcov_error( 'pcov_media_request', 400 );
		}
		foreach ( array( 'id', 'form_id', 'form_revision' ) as $key ) {
			$value = self::pcov_query_id( $query[ $key ] );
			if ( null === $value ) {
				return self::pcov_error( 'pcov_media_request', 400 );
			}
			$query[ $key ] = $value;
		}
		$revision = isset( $query['revision'] ) ? self::pcov_query_id( $query['revision'] ) : null;
		if ( ( isset( $query['revision'] ) && null === $revision ) || ( 'private_asset' === $query['kind'] && null === $revision ) ) {
			return self::pcov_error( 'pcov_media_request', 400 );
		}
		$loaded = $this->pcov_context( $query, false );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$reference  = array(
			'kind'     => $query['kind'],
			'id'       => $query['id'],
			'revision' => $revision,
		);
		$descriptor = $this->pcov_resolve( $loaded, $reference );
		if ( is_wp_error( $descriptor ) ) {
			return $descriptor;
		}
		if ( 'attachment' === $reference['kind'] ) {
			$url   = wp_get_attachment_url( $reference['id'] );
			$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
			if ( ! is_array( $parts ) || ! in_array( $parts['scheme'] ?? null, array( 'http', 'https' ), true ) || ! is_string( $parts['host'] ?? null ) || '' === $parts['host'] || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) || esc_url_raw( $url, array( 'http', 'https' ) ) !== $url ) {
				return self::pcov_error( 'pcov_media_preview', 503 );
			}
			$response = self::pcov_response( array() );
			$response->set_status( 302 );
			$response->header( 'Location', $url );
			$response->header( 'X-Content-Type-Options', 'nosniff' );
			return $response;
		}
		$reference = $descriptor['asset'];
		$context   = array_merge(
			$loaded['native_context'],
			array(
				'form'      => $loaded['form'],
				'target'    => $loaded['target'],
				'field_ids' => array( $loaded['field']['id'] ),
				'inline'    => true,
			)
		);
		$stream    = $this->pcov_assets->pcov_open_stream( $loaded['actor'], $reference, $context );
		if ( is_wp_error( $stream ) ) {
			return $stream;
		}
		if ( ! in_array( $stream['mime'] ?? null, array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf' ), true ) || ! self::pcov_positive( $stream['length'] ?? null ) || $stream['length'] > 67108864 || ! is_string( $stream['filename'] ?? null ) ) {
			return self::pcov_error( 'pcov_media_preview', 403 );
		}
		$chunks = $this->pcov_assets->pcov_stream_chunks( $loaded['actor'], $reference, $context );
		if ( is_wp_error( $chunks ) ) {
			return $chunks;
		}
		$response = self::pcov_response( array() );
		$response->header( 'Content-Type', $stream['mime'] );
		$response->header( 'Content-Length', (string) $stream['length'] );
		$response->header( 'Content-Disposition', "inline; filename*=UTF-8''" . rawurlencode( $stream['filename'] ) );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		$this->pcov_stream = array(
			'request'  => $request,
			'response' => $response,
			'chunks'   => $chunks,
			'length'   => $stream['length'],
		);
		return $response;
	}

	/**
	 * Serves only this exact authorized preview response, without a JSON suffix on late failure.
	 *
	 * @since 0.1.0
	 * @param bool              $served Whether an earlier native filter served the response.
	 * @param \WP_HTTP_Response $result Native response object, matched by identity.
	 * @param \WP_REST_Request  $request Native request object, matched by identity.
	 * @return bool Existing served state or true after this exact response is handled.
	 */
	public function pcov_serve( bool $served, \WP_HTTP_Response $result, \WP_REST_Request $request ): bool {
		if ( null === $this->pcov_stream || $this->pcov_stream['request'] !== $request || $this->pcov_stream['response'] !== $result ) {
			return $served;
		}
		$stream            = $this->pcov_stream;
		$this->pcov_stream = null;
		if ( $served || 'HEAD' === $request->get_method() ) {
			return true;
		}
		$output = fopen( 'php://output', 'wb' );
		if ( false === $output ) {
			return true;
		}
		try {
			$remaining = $stream['length'];
			foreach ( $stream['chunks'] as $bytes ) {
				if ( is_wp_error( $bytes ) || ! is_string( $bytes ) || '' === $bytes || strlen( $bytes ) > $remaining ) {
					return true;
				}
				$offset = 0;
				$length = strlen( $bytes );
				while ( $offset < $length ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writes verified bounded private chunks only to this exact authorized php://output response; partial and failed writes terminate without JSON.
					$written = fwrite( $output, substr( $bytes, $offset ) );
					if ( false === $written || 0 === $written ) {
						return true;
					}
					$offset += $written;
				}
				$remaining -= $length;
			}
		} catch ( \Throwable $error ) {
			return true;
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Finally releases only this exact response-owned php://output handle, including every late failure.
			fclose( $output );
		}
		return true;
	}

	/**
	 * Verifies exact sealed bytes and reloads authority before any domain call.
	 *
	 * @since 0.1.0
	 * @param array $body Parsed finite DTO with an opaque context key.
	 * @param bool  $target_required Optional. Require an explicit matching target on POST. Default true.
	 * @return array|\WP_Error Current actor/form/field/target or refusal.
	 */
	private function pcov_context( array $body, bool $target_required = true ): array|\WP_Error {
		$key = $body['context_key'] ?? null;
		if ( ! is_string( $key ) || strlen( $key ) > 4096 || 1 !== substr_count( $key, '.' ) ) {
			return self::pcov_error( 'pcov_media_context', 403 );
		}
		list( $encoded, $nonce ) = explode( '.', $key, 2 );
		$decoded                 = rawurldecode( $encoded );
		if ( rawurlencode( $decoded ) !== $encoded || ! wp_verify_nonce( $nonce, 'pcov_media_context|' . $encoded ) ) {
			return self::pcov_error( 'pcov_media_context', 403 );
		}
		$envelope = Pcov_RequestJson::pcov_decode( $decoded );
		if ( is_wp_error( $envelope ) || ! self::pcov_keys( $envelope, isset( $envelope['guest_context'] ) ? array( 'form_id', 'form_revision', 'field_id', 'target', 'guest_context' ) : array( 'form_id', 'form_revision', 'field_id', 'target' ), isset( $envelope['guest_context'] ) ? array() : array( 'native_profile', 'native_profile_nonce' ) ) ) {
			return self::pcov_error( 'pcov_media_context', 403 );
		}
		foreach ( array( 'form_id', 'form_revision', 'field_id' ) as $key ) {
			if ( ! array_key_exists( $key, $body ) || $body[ $key ] !== $envelope[ $key ] ) {
				return self::pcov_error( 'pcov_media_context', 403 );
			}
		}
		if ( $target_required && ( ! is_array( $body['target'] ?? null ) || ! self::pcov_keys( $body['target'], array( 'kind', 'type', 'id', 'revision' ) ) || ! self::pcov_same_target( $body['target'], $envelope['target'] ) ) ) {
			return self::pcov_error( 'pcov_media_context', 403 );
		}
		if ( isset( $envelope['guest_context'] ) ) {
			if ( 0 !== get_current_user_id() || null === $this->pcov_guest_context || ! self::pcov_positive( $envelope['form_id'] ?? null ) || ! is_string( $envelope['guest_context'] ) ) {
				return self::pcov_error( 'pcov_media_context', 403 );
			}
			$current = ( $this->pcov_guest_context )( $envelope['form_id'], $envelope['guest_context'] );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			if ( ! is_array( $current['actor'] ?? null ) || ( $current['target'] ?? null ) !== $envelope['target'] || ( $current['form']['revision'] ?? null ) !== $envelope['form_revision'] ) {
				return self::pcov_error( 'pcov_media_context', 403 );
			}
			return $this->pcov_load( $current['actor'], $envelope );
		}
		$actor = $this->pcov_actors->pcov_current_user();
		return is_wp_error( $actor ) ? $actor : $this->pcov_load( $actor, $envelope );
	}

	/**
	 * Reloads the enabled saved field, actual native object and current allowed fields.
	 *
	 * @since 0.1.0
	 * @param array $actor Fresh server-issued native actor.
	 * @param array $envelope Sealed form/field/native-target identity.
	 * @return array|\WP_Error Current authoritative picker context or refusal.
	 */
	private function pcov_load( array $actor, array $envelope ): array|\WP_Error {
		if ( ! self::pcov_positive( $envelope['form_id'] ?? null ) || ! self::pcov_positive( $envelope['form_revision'] ?? null ) || ! is_string( $envelope['field_id'] ?? null ) || 1 !== preg_match( '/\Af_[a-z][a-z0-9_]{0,58}\z/D', $envelope['field_id'] ) || ! is_array( $envelope['target'] ?? null ) || ! self::pcov_keys( $envelope['target'], array( 'kind', 'type', 'id', 'revision' ) ) ) {
			return self::pcov_error( 'pcov_media_context', 403 );
		}
		$form = $this->pcov_forms->pcov_load( $envelope['form_id'], $envelope['form_revision'] );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$target = $envelope['target'];
		if ( 'enabled' !== ( $form['status'] ?? null ) || ! in_array( $target['kind'], array( 'post', 'user', 'term' ), true ) || ( $form['target']['kind'] ?? null ) !== $target['kind'] || ( $form['target']['type'] ?? null ) !== $target['type'] || ( null === $target['id'] && null !== $target['revision'] ) || ( null !== $target['id'] && ( ! self::pcov_positive( $target['id'] ) || ! self::pcov_positive( $target['revision'] ) ) ) ) {
			return self::pcov_error( 'pcov_media_context', 403 );
		}
		if ( ( 'post' === $target['kind'] && ( ! is_string( $target['type'] ) || ! post_type_exists( $target['type'] ) ) ) || ( 'term' === $target['kind'] && ( ! is_string( $target['type'] ) || ! taxonomy_exists( $target['type'] ) ) ) || ( 'user' === $target['kind'] && 'user' !== $target['type'] ) ) {
			return self::pcov_error( 'pcov_media_target', 403 );
		}
		if ( null !== $target['id'] ) {
			$object = match ( $target['kind'] ) {
				'post' => get_post( $target['id'] ), 'user' => get_user_by( 'id', $target['id'] ), 'term' => get_term( $target['id'], $target['type'] ), default => null };
			if ( ( 'post' === $target['kind'] && ( ! $object instanceof \WP_Post || $object->post_type !== $target['type'] ) ) || ( 'user' === $target['kind'] && ! $object instanceof \WP_User ) || ( 'term' === $target['kind'] && ( ! $object instanceof \WP_Term || $object->taxonomy !== $target['type'] ) ) ) {
				return self::pcov_error( 'pcov_media_target', 404 );
			}
			$revision = $this->pcov_definitions->pcov_object_revision( $target['kind'], $target['id'] );
			if ( is_wp_error( $revision ) ) {
				return $revision;
			}
			if ( $target['revision'] !== $revision ) {
				return self::pcov_error( 'pcov_media_conflict', 409 );
			}
		}
		$native_context = array();
		if ( array_key_exists( 'native_profile', $envelope ) || array_key_exists( 'native_profile_nonce', $envelope ) ) {
			if ( 'user' !== $target['kind'] || ! is_int( $envelope['native_profile'] ?? null ) || $envelope['native_profile'] !== $target['id'] || ! is_string( $envelope['native_profile_nonce'] ?? null ) || get_current_user_id() !== ( $actor['user_id'] ?? null ) || ! user_can( $actor['user_id'], 'edit_user', $target['id'] ) || ! wp_verify_nonce( $envelope['native_profile_nonce'], 'update-user_' . $target['id'] ) ) {
				return self::pcov_error( 'pcov_media_context', 403 ); }
			$native_context = array(
				'native_profile'       => $target['id'],
				'native_profile_nonce' => $envelope['native_profile_nonce'],
			);
		}
		$fields = $form['schema']['fields'] ?? array();
		$field  = null;
		while ( $fields ) {
			$candidate = array_shift( $fields );
			if ( ( $candidate['id'] ?? null ) === $envelope['field_id'] ) {
				$field = $candidate;
				break;
			}
			foreach ( $candidate['options']['repeat']['children'] ?? $candidate['options']['table']['columns'] ?? array() as $child ) {
				$fields[] = $child;
			}
		}
		if ( ! is_array( $field ) || ! in_array( $field['type'] ?? null, array( 'media', 'file', 'image', 'audio', 'video', 'avatar', 'profile_photo', 'cover_photo', 'signature', 'rich_text', 'teeny' ), true ) || ( in_array( $field['type'], array( 'rich_text', 'teeny' ), true ) && true !== ( $field['options'][ $field['type'] ]['media_controls'] ?? false ) ) ) {
			return self::pcov_error( 'pcov_media_field', 403 );
		}
		$operation = $form['workflow']['validation_operation'] ?? match ( $target['kind'] ) {
			'post' => null === $target['id'] ? 'pcov_content_create' : 'pcov_content_edit', 'user' => null === $target['id'] ? 'pcov_account_register' : ( ( $actor['user_id'] ?? null ) === $target['id'] ? 'pcov_profile_edit' : 'pcov_user_edit' ), 'term' => null === $target['id'] ? 'pcov_term_create' : 'pcov_term_edit' };
		if ( 'guest' === ( $actor['kind'] ?? null ) ) {
			$operation = 'pcov_guest_save_draft';
		}
		if ( ! in_array( $operation, array( 'pcov_guest_save_draft', 'pcov_content_create', 'pcov_content_edit', 'pcov_account_register', 'pcov_profile_edit', 'pcov_user_edit', 'pcov_term_create', 'pcov_term_edit' ), true ) ) {
			return self::pcov_error( 'pcov_media_field', 403 );
		}
		$decision = $this->pcov_policy->pcov_decide(
			$actor,
			$operation,
			$target,
			array_merge(
				$native_context,
				array(
					'form'      => $form,
					'mode'      => 'draft',
					'field_ids' => array( $field['id'] ),
				)
			)
		);
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		if ( ! in_array( $field['id'], $decision['allowed_fields'] ?? array(), true ) ) {
			return self::pcov_error( 'pcov_media_field', 403 );
		}
		return array(
			'actor'          => $actor,
			'form'           => $form,
			'target'         => $target,
			'field'          => $field,
			'native_context' => $native_context,
		);
	}

	/**
	 * Checks persisted staging facts without treating an incomplete upload as a ready file.
	 *
	 * @since 0.1.0
	 * @param array  $loaded Current trusted picker context.
	 * @param mixed  $reference Untrusted typed AssetRef.
	 * @param string $operation Fixed chunk or completion operation.
	 * @return bool|\WP_Error True after exact stored context checks or refusal.
	 */
	private function pcov_staging( array $loaded, mixed $reference, string $operation ): bool|\WP_Error {
		if ( ! self::pcov_reference( $reference ) || 'private_asset' !== $reference['kind'] ) {
			return self::pcov_error( 'pcov_media_reference', 400 );
		}
		$facts = $this->pcov_assets->pcov_policy_facts(
			$operation,
			array(
				'kind'     => 'asset',
				'type'     => null,
				'id'       => $reference['id'],
				'revision' => $reference['revision'],
			),
			$loaded['actor']
		);
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		if ( ( $facts['form_id'] ?? null ) !== $loaded['form']['form_id'] || ( $facts['form_revision'] ?? null ) !== $loaded['form']['revision'] || ( $facts['field_id'] ?? null ) !== $loaded['field']['id'] || ! is_array( $facts['intended_target'] ?? null ) || ! self::pcov_same_target( $facts['intended_target'], $loaded['target'] ) || ! array_key_exists( 'bound_target', $facts ) || null !== $facts['bound_target'] ) {
			return self::pcov_error( 'pcov_media_context', 403 );
		}
		return true;
	}

	/**
	 * Resolves one ready reference under this exact saved field and its native library scope.
	 *
	 * @since 0.1.0
	 * @param array $loaded Current trusted picker context.
	 * @param mixed $reference Untrusted typed AssetRef.
	 * @return array|\WP_Error Actual current AssetDescriptor or refusal.
	 */
	private function pcov_resolve( array $loaded, mixed $reference ): array|\WP_Error {
		if ( ! self::pcov_reference( $reference ) ) {
			return self::pcov_error( 'pcov_media_reference', 400 );
		}
		if ( 'guest' === ( $loaded['actor']['kind'] ?? null ) && 'private_asset' !== $reference['kind'] ) {
			return self::pcov_error( 'pcov_media_field', 403 );
		}
		$descriptor = ( array() === $loaded['native_context'] ? $this->pcov_assets->pcov_resolve( $loaded['actor'], $loaded['form'], $loaded['target'], $reference ) : $this->pcov_assets->pcov_resolve_backend( $loaded['actor'], $loaded['form'], $loaded['target'], $reference, $loaded['native_context'] ) );
		if ( is_wp_error( $descriptor ) ) {
			return $descriptor;
		}
		$field = $loaded['field'];
		if ( 'private_asset' === $reference['kind'] ) {
			$facts = $this->pcov_assets->pcov_policy_facts(
				'pcov_asset_resolve',
				array(
					'kind'     => 'asset',
					'type'     => null,
					'id'       => $reference['id'],
					'revision' => $reference['revision'],
				),
				$loaded['actor']
			);
			if ( is_wp_error( $facts ) ) {
				return $facts;
			}
			if ( ( $descriptor['field_id'] ?? null ) !== $field['id'] || ( $facts['field_id'] ?? null ) !== $field['id'] || ( $facts['form_id'] ?? null ) !== $loaded['form']['form_id'] || ! array_key_exists( 'bound_target', $facts ) ) {
				return self::pcov_error( 'pcov_media_context', 403 );
			}
			if ( null === $facts['bound_target'] ) {
				if ( ! is_array( $facts['intended_target'] ?? null ) || ! self::pcov_same_target( $facts['intended_target'], $loaded['target'] ) ) {
					return self::pcov_error( 'pcov_media_context', 403 );
				}
			} else {
				foreach ( array( 'kind', 'type', 'id' ) as $key ) {
					if ( ( $facts['bound_target'][ $key ] ?? null ) !== $loaded['target'][ $key ] ) {
						return self::pcov_error( 'pcov_media_context', 403 );
					}
				}
			}
			return $descriptor;
		}
		$options = $field['options'][ $field['type'] ] ?? array();
		$mime    = $descriptor['mime'] ?? null;
		$allowed = $options['allowed_mime'] ?? array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf', 'text/plain', 'audio/mpeg', 'video/mp4' );
		$prefix  = in_array( $field['type'], array( 'image', 'avatar', 'profile_photo', 'cover_photo' ), true ) ? 'image/' : ( in_array( $field['type'], array( 'audio', 'video' ), true ) ? $field['type'] . '/' : null );
		if ( 'signature' === $field['type'] || ! is_string( $mime ) || ! in_array( $mime, $allowed, true ) || ! in_array( $mime, array_values( get_allowed_mime_types() ), true ) || in_array( $mime, array( 'image/svg+xml', 'text/html', 'application/x-httpd-php', 'text/x-php', 'application/javascript', 'text/javascript' ), true ) || ( null !== $prefix && ! str_starts_with( $mime, $prefix ) ) || ( 'policy_selected' !== ( $options['library_scope'] ?? 'own' ) && ( $descriptor['owner_user_id'] ?? null ) !== ( $loaded['actor']['user_id'] ?? null ) ) || ! self::pcov_positive( $descriptor['bytes'] ?? null ) || $descriptor['bytes'] > min( 67108864, wp_max_upload_size(), $options['max_bytes'] ?? 67108864 ) ) {
			return self::pcov_error( 'pcov_media_field', 403 );
		}
		if ( str_starts_with( $mime, 'image/' ) && ( ! self::pcov_positive( $descriptor['width'] ?? null ) || ! self::pcov_positive( $descriptor['height'] ?? null ) || $descriptor['width'] < ( $options['min_width'] ?? 0 ) || $descriptor['height'] < ( $options['min_height'] ?? 0 ) || $descriptor['width'] > min( 8192, $options['max_width'] ?? 8192 ) || $descriptor['height'] > min( 8192, $options['max_height'] ?? 8192 ) || $descriptor['width'] * $descriptor['height'] > 16777216 ) ) {
			return self::pcov_error( 'pcov_media_field', 403 );
		}
		return $descriptor;
	}

	/**
	 * Compares exact typed target values while permitting harmless JSON key order.
	 *
	 * @since 0.1.0
	 * @param array $candidate Untrusted or persisted native target.
	 * @param array $expected Trusted sealed native target.
	 * @return bool Whether all four exact typed values match.
	 */
	private static function pcov_same_target( array $candidate, array $expected ): bool {
		if ( ! self::pcov_keys( $candidate, array( 'kind', 'type', 'id', 'revision' ) ) ) {
			return false;
		}
		foreach ( array( 'kind', 'type', 'id', 'revision' ) as $key ) {
			if ( $candidate[ $key ] !== $expected[ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Admits only bounded typed picker collection filters.
	 *
	 * @since 0.1.0
	 * @param mixed $query Untrusted picker query.
	 * @return bool Whether every supplied filter is finite and valid.
	 */
	private static function pcov_query( mixed $query ): bool {
		return is_array( $query ) && ! array_diff( array_keys( $query ), array( 'page', 'per_page', 'search', 'mime' ) ) && is_int( $query['page'] ?? 1 ) && ( $query['page'] ?? 1 ) >= 1 && ( $query['page'] ?? 1 ) <= 100000 && is_int( $query['per_page'] ?? 20 ) && ( $query['per_page'] ?? 20 ) >= 1 && ( $query['per_page'] ?? 20 ) <= 100 && is_string( $query['search'] ?? '' ) && mb_strlen( $query['search'] ?? '' ) <= 100 && in_array( $query['mime'] ?? 'all', array( 'all', 'image', 'audio', 'video', 'application/pdf' ), true );
	}

	/**
	 * Validates an exact JSON-safe reference, requiring private revisions.
	 *
	 * @since 0.1.0
	 * @param mixed $reference Untrusted reference object.
	 * @return bool Whether the reference has only its three fixed typed keys.
	 */
	private static function pcov_reference( mixed $reference ): bool {
		return is_array( $reference ) && self::pcov_keys( $reference, array( 'kind', 'id', 'revision' ) ) && in_array( $reference['kind'], array( 'private_asset', 'attachment' ), true ) && self::pcov_positive( $reference['id'] ) && ( self::pcov_positive( $reference['revision'] ) || ( 'attachment' === $reference['kind'] && null === $reference['revision'] ) );
	}

	/**
	 * Tests a positive integer without coercing strings, booleans or overflow.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate JSON integer.
	 * @return bool Whether the integer is positive and browser-safe.
	 */
	private static function pcov_positive( mixed $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= 9007199254740991;
	}

	/**
	 * Parses the native GET representation without accepting exponent or negative syntax.
	 *
	 * @since 0.1.0
	 * @param mixed $value Native query scalar.
	 * @return int|null Positive browser-safe integer or null for invalid input.
	 */
	private static function pcov_query_id( mixed $value ): ?int {
		if ( self::pcov_positive( $value ) ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $value ) && (float) $value <= 9007199254740991 ? (int) $value : null;
	}

	/**
	 * Checks finite required and optional keys before accessing DTO values.
	 *
	 * @since 0.1.0
	 * @param array $value Parsed object.
	 * @param array $required Exact required key names.
	 * @param array $optional Optional. Additional accepted key names. Default empty.
	 * @return bool Whether required keys exist and no unknown key is present.
	 */
	private static function pcov_keys( array $value, array $required, array $optional = array() ): bool {
		return ! array_diff( $required, array_keys( $value ) ) && ! array_diff( array_keys( $value ), array_merge( $required, $optional ) );
	}

	/**
	 * Prevents caching of all user-specific picker and command results.
	 *
	 * @since 0.1.0
	 * @param array $data Actual service data, not an inferred successful outcome.
	 * @return \WP_REST_Response Private no-store response.
	 */
	private static function pcov_response( array $data ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}

	/**
	 * Returns a safe refusal without submitted keys, paths or private metadata.
	 *
	 * @since 0.1.0
	 * @param string $code Stable machine-readable domain error.
	 * @param int    $status Actual HTTP status.
	 * @return \WP_Error Shared safe public failure.
	 */
	private static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'The file action could not be completed. Refresh this form before trying again.', 'portalcove' ),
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
