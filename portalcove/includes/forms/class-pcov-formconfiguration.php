<?php
/**
 * Finite selected form settings shared by the builder and configuration import.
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
 * Validates saved domain options without granting runtime action authority.
 *
 * @since 0.1.0
 */
final class Pcov_FormConfiguration {
	/**
	 * Current saved form and plan definitions.
	 *
	 * @var Pcov_DefinitionRepository
	 */
	private Pcov_DefinitionRepository $pcov_definitions;
	/**
	 * Actual pricing engine currency/exponent reader.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_currencies;
	/**
	 * Finite selected WooCommerce field configuration validator.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_products;
	/**
	 * Actual collected-output configuration validator.
	 *
	 * @since 0.1.0
	 * @var \Closure|null
	 */
	private ?\Closure $pcov_output;
	/**
	 * Receives only explicit trusted dependencies, never posted callbacks.
	 *
	 * @since 0.1.0
	 * @param Pcov_DefinitionRepository $definitions Current protected definitions.
	 * @param callable|null             $currencies Actual Pcov_Pricing::pcov_currencies reader.
	 * @param callable|null             $products Actual Pcov_ProductFields::pcov_configuration validator.
	 * @param callable|null             $output Actual Pcov_Collected_Fields configuration validator.
	 */
	public function __construct( Pcov_DefinitionRepository $definitions, ?callable $currencies = null, ?callable $products = null, ?callable $output = null ) {
		$this->pcov_definitions = $definitions;
		$this->pcov_currencies  = null === $currencies ? null : \Closure::fromCallable( $currencies );
		$this->pcov_products    = null === $products ? null : \Closure::fromCallable( $products );
		$this->pcov_output      = null === $output ? null : \Closure::fromCallable( $output );
	}
	/**
	 * Preserves omissions, applies explicit finite resets and validates the result.
	 *
	 * Native owner/nonce/CAS checks remain with the calling configuration command.
	 * This method accepts configuration only, never an actor or runtime grant.
	 *
	 * @since 0.1.0
	 * @param array $payload Proposed compiled form payload.
	 * @param array $previous Current trusted saved payload, empty for create.
	 * @return array|\WP_Error Normalized payload with transient reset markers removed.
	 */
	public function pcov_validate( array $payload, array $previous = array() ): array|\WP_Error {
		if ( ! is_array( $payload['workflow'] ?? null ) || ! is_array( $payload['target'] ?? null ) || ! is_array( $payload['schema'] ?? null ) || array_diff( array_keys( $payload ), array( 'name', 'alias', 'description', 'schema', 'target', 'workflow', 'workflow_reset' ) ) ) {
			return self::pcov_error( 'workflow' );
		}
		$compiled = ( new Pcov_FormSchema() )->pcov_compile( $payload['schema'] );
		if ( is_wp_error( $compiled ) ) {
			return $compiled;
		}
		$shape = Pcov_Builder::pcov_metadata()['workflow'];
		$prior = $previous['workflow'] ?? array();
		if ( ! is_array( $prior ) ) {
			return self::pcov_error( 'workflow' );
		}
		$workflow = self::pcov_merge( $prior, $payload['workflow'], $shape );
		$resets   = $payload['workflow_reset'] ?? array();
		if ( ! is_array( $resets ) || ! array_is_list( $resets ) || count( $resets ) > 128 || count( $resets ) !== count( array_unique( $resets, SORT_REGULAR ) ) ) {
			return self::pcov_error( 'workflow_reset' );
		}
		foreach ( $resets as $path ) {
			if ( ! is_string( $path ) || strlen( $path ) > 192 ) {
				return self::pcov_error( 'workflow_reset' );
			}
			$parts       = explode( '.', $path );
			$reset_shape = $shape;
			foreach ( $parts as $part ) {
				if ( ! isset( $reset_shape['properties'][ $part ] ) || in_array( $part, $reset_shape['required'] ?? array(), true ) ) {
					return self::pcov_error( 'workflow_reset' );
				}
				$reset_shape = $reset_shape['properties'][ $part ];
			}
			$cursor = &$workflow;
			foreach ( $parts as $index => $part ) {
				if ( count( $parts ) - 1 === $index ) {
					unset( $cursor[ $part ] );
				} elseif ( isset( $cursor[ $part ] ) && is_array( $cursor[ $part ] ) ) {
					$cursor = &$cursor[ $part ];
				} else {
					break;
				}
			}
			unset( $cursor );
		}
		foreach ( $workflow as $key => $value ) {
			if ( ! isset( $shape['properties'][ $key ] ) ) {
				// These separately owned groups may be retained exactly, never configured here.
				if ( ! in_array( $key, array( 'dashboard', 'output' ), true ) || ! array_key_exists( $key, $prior ) || $prior[ $key ] !== $value ) {
					return self::pcov_error( 'workflow' );
				}
				continue;
			}
			if ( ! self::pcov_shape( $value, $shape['properties'][ $key ] ) ) {
				return self::pcov_error( 'workflow/' . $key );
			}
		}
		$payload['schema']   = $compiled['schema'];
		$payload['workflow'] = $workflow;
		unset( $payload['workflow_reset'] );
		$result = $this->pcov_access( $payload, $compiled );
		if ( is_wp_error( $result ) ) {
			return $result; }
		$result = $this->pcov_domains( $payload, $compiled );
		if ( is_wp_error( $result ) ) {
			return $result; }
		$result = $this->pcov_billing( $payload );
		if ( is_wp_error( $result ) ) {
			return $result; }
		if ( isset( $workflow['output'] ) ) {
			if ( null === $this->pcov_output ) {
				return self::pcov_error( 'workflow/output', 503 );
			}
			$output = ( $this->pcov_output )( $payload, $workflow['output'] );
			if ( is_wp_error( $output ) ) {
				return $output;
			}
			$payload['workflow']['output'] = $output;
		}
		return $payload;
	}
	/**
	 * Merges object patches only; explicit lists, false, zero and null replace.
	 *
	 * @since 0.1.0
	 * @param array $previous Trusted saved object.
	 * @param array $input Proposed object patch.
	 * @param array $shape Finite object metadata.
	 * @return array Omitted object members retained.
	 */
	private static function pcov_merge( array $previous, array $input, array $shape ): array {
		foreach ( $input as $key => $value ) {
			$child = $shape['properties'][ $key ] ?? array();
			if ( 'object' === ( $child['type'] ?? null ) && is_array( $value ) && is_array( $previous[ $key ] ?? null ) ) {
				$previous[ $key ] = self::pcov_merge( $previous[ $key ], $value, $child );
			} else {
				$previous[ $key ] = $value;
			}
		}
		return $previous;
	}
	/**
	 * Checks a closed finite metadata value without accepting unknown properties.
	 *
	 * @since 0.1.0
	 * @param mixed $value Proposed value.
	 * @param array $shape Trusted metadata.
	 * @return bool Whether the exact type and bounds match.
	 */
	private static function pcov_shape( mixed $value, array $shape ): bool {
		if ( isset( $shape['anyOf'] ) ) {
			foreach ( $shape['anyOf'] as $variant ) {
				if ( self::pcov_shape( $value, $variant ) ) {
					return true;
				}
			}
			return false;
		}
		if ( isset( $shape['enum'] ) ) {
			return in_array( $value, $shape['enum'], true );
		}
		$type = $shape['type'] ?? null;
		if ( 'null' === $type ) {
			return null === $value; }
		if ( 'boolean' === $type ) {
			return is_bool( $value ); }
		if ( 'integer' === $type ) {
			return is_int( $value ) && $value >= ( $shape['minimum'] ?? 0 ) && $value <= ( $shape['maximum'] ?? 9007199254740991 ); }
		if ( 'string' === $type ) {
			return is_string( $value ) && mb_check_encoding( $value, 'UTF-8' ) && ! str_contains( $value, "\0" ) && mb_strlen( $value ) >= ( $shape['minLength'] ?? 0 ) && mb_strlen( $value ) <= ( $shape['maxLength'] ?? 8192 ) && ( ! isset( $shape['pattern'] ) || 1 === preg_match( '~' . $shape['pattern'] . '~uD', $value ) ); }
		if ( 'array' === $type ) {
			if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > ( $shape['maxItems'] ?? 2000 ) || count( $value ) < ( $shape['minItems'] ?? 0 ) || count( $value ) !== count( array_unique( $value, SORT_REGULAR ) ) ) {
				return false; }
			foreach ( $value as $item ) {
				if ( ! self::pcov_shape( $item, $shape['items'] ) ) {
						return false; }
			}
			return true;
		}
		if ( 'object' === $type ) {
			if ( ! is_array( $value ) || array_diff( array_keys( $value ), array_keys( $shape['properties'] ?? array() ) ) || array_diff( $shape['required'] ?? array(), array_keys( $value ) ) ) {
				return false; }
			foreach ( $value as $key => $item ) {
				if ( ! self::pcov_shape( $item, $shape['properties'][ $key ] ) ) {
						return false; }
			}
			return true;
		}
		return false;
	}
	/**
	 * Confirms finite current native references and exact saved field restrictions.
	 *
	 * @since 0.1.0
	 * @param array $payload Current normalized payload.
	 * @param array $compiled Compiled actual fields.
	 * @return true|\WP_Error Configuration validation only.
	 */
	private function pcov_access( array $payload, array $compiled ): true|\WP_Error {
		$access = $payload['workflow']['access'] ?? array();
		foreach ( array(
			'allowed_fields' => array_keys( $compiled['fields'] ),
			'transitions'    => array_keys( get_post_stati() ),
			'states'         => array_keys( get_post_stati() ),
			'post_types'     => array_keys( get_post_types() ),
			'taxonomies'     => array_keys( get_taxonomies() ),
			'roles'          => array_keys( wp_roles()->roles ),
		) as $key => $allowed ) {
			$values = 'roles' === $key ? ( $access['audience']['roles'] ?? array() ) : ( $access[ $key ] ?? array() );
			if ( array_diff( $values, $allowed ) ) {
				return self::pcov_error( 'workflow/access/' . $key ); }
		}
		foreach ( array( 'author_ids', 'target_user_ids' ) as $key ) {
			foreach ( $access[ $key ] ?? array() as $id ) {
				if ( ! get_userdata( $id ) ) {
							return self::pcov_error( 'workflow/access/' . $key ); }
			}
		}
		foreach ( $access['audience']['user_ids'] ?? array() as $id ) {
			if ( ! get_userdata( $id ) ) {
					return self::pcov_error( 'workflow/access/audience/user_ids' ); }
		}
		foreach ( $access['plan_ids'] ?? array() as $id ) {
			$plan = $this->pcov_definitions->pcov_get_definition( 'plan', $id );
			if ( is_wp_error( $plan ) ) {
				return $plan; }
			if ( ! is_array( $plan ) ) {
				return self::pcov_error( 'workflow/access/plan_ids' ); }
		}
		foreach ( $access['term_ids'] ?? array() as $id ) {
			$term = get_term( $id );
			if ( ! $term instanceof \WP_Term || ( 'term' === $payload['target']['kind'] && $term->taxonomy !== $payload['target']['type'] ) ) {
				return self::pcov_error( 'workflow/access/term_ids' ); }
		}
		foreach ( $compiled['fields'] as $field ) {
			if ( 'user_meta' === $field['binding']['kind'] && ( str_starts_with( $field['binding']['key'], 'pcov_' ) || 1 === preg_match( '/(?:capabilities|user_level|session_tokens|activation_key|reset_key)/i', $field['binding']['key'] ) ) ) {
				return self::pcov_error( 'schema/fields' ); }
			if ( 'adapter' === $field['binding']['kind'] ) {
				if ( in_array( $field['binding']['adapter'] ?? null, array( 'pcov_acf', 'pcov_buddypress' ), true ) ) {
					$valid = Pcov_LocalBindings::pcov_field_configuration( $field, $payload['target'] );
					if ( true !== $valid ) {
						return $valid;
					}
					continue;
				}
				if ( 'pcov_yoast' === ( $field['binding']['adapter'] ?? null ) ) {
					$valid = Pcov_Yoast::pcov_field_configuration( $field, $payload['target'] );
					if ( true !== $valid ) {
						return $valid;
					}
					continue;
				}
				if ( 'pcov_events' === ( $field['binding']['adapter'] ?? null ) ) {
					$valid = class_exists( Pcov_Events::class ) ? Pcov_Events::pcov_field_configuration( $field, $payload['target'] ) : self::pcov_error( 'schema/fields', 503 );
				} else {
					if ( 'pcov_woocommerce' !== ( $field['binding']['adapter'] ?? null ) || null === $this->pcov_products ) {
						return self::pcov_error( 'schema/fields', 503 ); }
					$valid = ( $this->pcov_products )( $field, $payload['target'] );
				}
				if ( true !== $valid ) {
					return is_wp_error( $valid ) ? $valid : self::pcov_error( 'schema/fields' ); }
			}
		}
		return true;
	}
	/**
	 * Applies the existing native guest/account and workflow option contracts.
	 *
	 * @since 0.1.0
	 * @param array $payload Current normalized payload.
	 * @param array $compiled Compiled field map.
	 * @return true|\WP_Error Valid finite domain choices.
	 */
	private function pcov_domains( array $payload, array $compiled ): true|\WP_Error {
		$workflow   = $payload['workflow'];
		$operations = array(
			'post' => array( 'pcov_content_create', 'pcov_content_edit', 'pcov_guest_submit' ),
			'user' => array( 'pcov_account_register', 'pcov_profile_edit', 'pcov_user_edit' ),
			'term' => array( 'pcov_term_create', 'pcov_term_edit' ),
		);
		if ( isset( $workflow['validation_operation'] ) && ! in_array( $workflow['validation_operation'], $operations[ $payload['target']['kind'] ] ?? array(), true ) ) {
			return self::pcov_error( 'workflow/validation_operation' ); }
		if ( true === ( $workflow['guest_enabled'] ?? false ) ) {
			$valid = Pcov_GuestScopes::pcov_configuration(
				array(
					'target'   => $payload['target'],
					'schema'   => $payload['schema'],
					'workflow' => $workflow,
				)
			);
			if ( is_wp_error( $valid ) ) {
				return $valid; }
			if ( $valid['create_account'] ) {
				$registration = $this->pcov_definitions->pcov_get_definition( 'form', $valid['registration_form_id'] );
				if ( is_wp_error( $registration ) ) {
					return $registration; }
				if ( ! is_array( $registration ) || 'enabled' !== $registration['state'] || 'user' !== ( $registration['payload']['target']['kind'] ?? null ) || true !== ( $registration['payload']['workflow']['registration_enabled'] ?? false ) ) {
					return self::pcov_error( 'workflow/guest/registration_form_id' ); }
			}
		}
		foreach ( $workflow['author_ids'] ?? array() as $id ) {
			if ( ! get_userdata( $id ) ) {
				return self::pcov_error( 'workflow/author_ids' ); }
		}
		if ( isset( $workflow['owner_user_id'] ) && ! get_userdata( $workflow['owner_user_id'] ) ) {
			return self::pcov_error( 'workflow/owner_user_id' ); }
		if ( true === ( $workflow['registration_enabled'] ?? false ) && 'user' !== $payload['target']['kind'] ) {
			return self::pcov_error( 'workflow/registration_enabled' ); }
		if ( isset( $workflow['registration'] ) ) {
			$registration = $workflow['registration'];
			$roles        = $registration['allowed_roles'] ?? array( 'subscriber' );
			if ( ! in_array( $registration['role'] ?? 'subscriber', $roles, true ) ) {
				return self::pcov_error( 'workflow/registration/role' ); }
			foreach ( $roles as $slug ) {
				$role = get_role( $slug );
				if ( ! $role || 'administrator' === $slug ) {
					return self::pcov_error( 'workflow/registration/allowed_roles' ); }
				foreach ( array( 'manage_options', 'pcov_manage', 'promote_users', 'create_users', 'edit_users', 'delete_users', 'install_plugins', 'activate_plugins', 'edit_plugins', 'update_plugins', 'install_themes', 'switch_themes', 'edit_themes', 'update_themes', 'import', 'export' ) as $capability ) {
					if ( ! empty( $role->capabilities[ $capability ] ) ) {
						return self::pcov_error( 'workflow/registration/allowed_roles' ); }
				}
			}
			if ( null !== ( $registration['redirect_url'] ?? null ) && ! Pcov_Passwords::pcov_local_url( $registration['redirect_url'] ) ) {
				return self::pcov_error( 'workflow/registration/redirect_url' ); }
		}
		$seen = array();
		foreach ( $workflow['limits'] ?? array() as $rule ) {
			if ( isset( $seen[ $rule['id'] ] ) || array_diff( $rule['roles'] ?? array(), array_keys( wp_roles()->roles ) ) ) {
				return self::pcov_error( 'workflow/limits' ); }
			$seen[ $rule['id'] ] = true;
		}
		foreach ( array( 'starts_at', 'ends_at' ) as $key ) {
			$value = $workflow['availability'][ $key ] ?? '';
			if ( null !== $value && '' !== $value && is_wp_error( Pcov_WorkflowAvailability::pcov_timestamp( $value ) ) ) {
				return self::pcov_error( 'workflow/availability/' . $key ); }
		}
		$start = $workflow['availability']['starts_at'] ?? '';
		$end   = $workflow['availability']['ends_at'] ?? '';
		if ( is_string( $start ) && is_string( $end ) && '' !== $start && '' !== $end && $end <= $start ) {
			return self::pcov_error( 'workflow/availability' ); }
		$expiry_field = $workflow['expiry']['field_id'] ?? null;
		if ( null !== $expiry_field && ( ! isset( $compiled['fields'][ $expiry_field ] ) || ! in_array( $compiled['fields'][ $expiry_field ]['type'], array( 'date', 'hidden' ), true ) ) ) {
			return self::pcov_error( 'workflow/expiry/field_id' ); }
		return true;
	}
	/**
	 * Validates currency against the actual selected pricing engine, never the browser.
	 *
	 * @since 0.1.0
	 * @param array $payload Current normalized payload.
	 * @return true|\WP_Error Current supported pricing configuration.
	 */
	private function pcov_billing( array $payload ): true|\WP_Error {
		$billing = $payload['workflow']['billing'] ?? array();
		$overage = $billing['overage'] ?? array();
		if ( true === ( $overage['enabled'] ?? false ) && ( ! array_key_exists( 'amount_minor', $overage ) || ! isset( $overage['currency'] ) ) ) {
			return self::pcov_error( 'workflow/billing/overage' ); }
		if ( isset( $billing['currency'] ) || isset( $overage['currency'] ) ) {
			if ( null === $this->pcov_currencies ) {
				return self::pcov_error( 'workflow/billing/currency', 503 ); }
			$currencies = ( $this->pcov_currencies )();
			if ( is_wp_error( $currencies ) ) {
				return $currencies; }
			if ( ! is_array( $currencies ) || ! $currencies ) {
				return self::pcov_error( 'workflow/billing/currency', 503 ); }
			foreach ( array( $billing['currency'] ?? null, $overage['currency'] ?? null ) as $currency ) {
				if ( null !== $currency && ! array_key_exists( $currency, $currencies ) ) {
						return self::pcov_error( 'workflow/billing/currency' ); }
			}
		}
		return true;
	}
	/**
	 * Produces a safe exact configuration path without reflecting submitted values.
	 *
	 * @since 0.1.0
	 * @param string $path Finite known setting path.
	 * @param int    $status Actual failure status.
	 * @return \WP_Error Actionable configuration refusal.
	 */
	private static function pcov_error( string $path, int $status = 422 ): \WP_Error {
		$path = '/payload/' . $path;
		return new \WP_Error(
			'pcov_form_configuration',
			__( 'The form was not saved. Review the indicated setting and try again.', 'portalcove' ),
			array(
				'status'       => $status,
				'retryable'    => false,
				'field_errors' => array(
					$path => array(
						array(
							'code'    => 'pcov_field_configuration',
							'message' => __( 'Choose a supported value for this setting.', 'portalcove' ),
						),
					),
				),
			)
		);
	}
	/**
	 * Returns only finite selected additions to existing builder workflow controls.
	 *
	 * @since 0.1.0
	 * @return array Exact selected workflow properties.
	 */
	public static function pcov_metadata(): array {
		$metadata                        = json_decode(
			<<<'PCOV_SELECTED_METADATA'
		{"access":{"type":"object","additionalProperties":false,"properties":{"enabled":{"type":"boolean","default":true},"audience":{"type":"object","additionalProperties":false,"properties":{"authentication":{"enum":["any","logged_in","logged_out"]},"roles":{"type":"array","maxItems":2000,"items":{"type":"string","maxLength":64}},"user_ids":{"type":"array","maxItems":2000,"items":{"type":"integer","minimum":1,"maximum":9007199254740991}}},"required":[]},"ownership":{"enum":["own","all"]},"author_ids":{"type":"array","maxItems":2000,"items":{"type":"integer","minimum":1,"maximum":9007199254740991}},"states":{"type":"array","maxItems":2000,"items":{"type":"string","maxLength":64}},"post_types":{"type":"array","maxItems":2000,"items":{"type":"string","maxLength":64}},"taxonomies":{"type":"array","maxItems":2000,"items":{"type":"string","maxLength":64}},"term_ids":{"type":"array","maxItems":2000,"items":{"type":"integer","minimum":1,"maximum":9007199254740991}},"target_user_ids":{"type":"array","maxItems":2000,"items":{"type":"integer","minimum":1,"maximum":9007199254740991}},"allowed_fields":{"type":"array","maxItems":500,"items":{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$","maxLength":61}},"transitions":{"type":"array","maxItems":2000,"items":{"type":"string","maxLength":64}},"plan_ids":{"type":"array","maxItems":2000,"items":{"type":"integer","minimum":1,"maximum":9007199254740991}}},"required":[]},"guest_enabled":{"type":"boolean","default":false},"owner_user_id":{"type":"integer","minimum":1,"maximum":9007199254740991},"guest":{"type":"object","additionalProperties":false,"properties":{"identity":{"enum":["none","fields"]},"name_field_id":{"anyOf":[{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$","maxLength":61},{"type":"null"}]},"email_field_id":{"anyOf":[{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$","maxLength":61},{"type":"null"}]},"url_field_id":{"anyOf":[{"type":"string","pattern":"^f_[a-z][a-z0-9_]{0,58}$","maxLength":61},{"type":"null"}]},"verification_required":{"type":"boolean","default":false},"create_account":{"type":"boolean","default":false},"registration_form_id":{"anyOf":[{"type":"integer","minimum":1,"maximum":9007199254740991},{"type":"null"}]}},"required":[]},"registration_enabled":{"type":"boolean","default":false},"registration":{"type":"object","additionalProperties":false,"properties":{"role":{"type":"string","maxLength":64},"allowed_roles":{"type":"array","maxItems":100,"items":{"type":"string","maxLength":64}},"review_mode":{"enum":["none","pre_account","account"]},"email_verification":{"type":"boolean","default":false},"auto_login":{"type":"boolean","default":false},"redirect_url":{"anyOf":[{"type":"string","maxLength":2048},{"type":"null"}]},"disallowed_usernames":{"type":"array","maxItems":100,"items":{"type":"string","maxLength":60}},"combined":{"type":"boolean","default":false}},"required":[]},"field_context":{"enum":["post_create","post_edit","registration","profile_edit","delegated_user_edit","term_create","term_edit"]},"author_ids":{"type":"array","maxItems":2000,"items":{"type":"integer","minimum":1,"maximum":9007199254740991}},"editorial":{"type":"object","additionalProperties":false,"properties":{"unique_title":{"type":"boolean","default":false},"unique_content":{"type":"boolean","default":false},"forbidden_phrases":{"type":"array","maxItems":100,"items":{"type":"string","minLength":1,"maxLength":200}}},"required":[]},"availability":{"type":"object","additionalProperties":false,"properties":{"starts_at":{"anyOf":[{"type":"string","maxLength":19},{"type":"null"}]},"ends_at":{"anyOf":[{"type":"string","maxLength":19},{"type":"null"}]}},"required":[]},"limits":{"type":"array","maxItems":100,"items":{"type":"object","additionalProperties":false,"properties":{"id":{"type":"string","pattern":"^[A-Za-z0-9_-]{1,64}$","maxLength":64},"scope":{"enum":["user","role","form","plan"]},"window":{"enum":["hour","day","lifetime","period"]},"limit":{"anyOf":[{"type":"integer","minimum":0,"maximum":9007199254740991},{"type":"null"}]},"roles":{"type":"array","maxItems":2000,"items":{"type":"string","maxLength":64}}},"required":["id","scope","window","limit"]}},"billing":{"type":"object","additionalProperties":false,"properties":{"enabled":{"type":"boolean","default":true},"amount_minor":{"type":"integer","minimum":0,"maximum":9007199254740991},"currency":{"type":"string","pattern":"^[A-Z]{3}$","maxLength":3},"overage":{"type":"object","additionalProperties":false,"properties":{"enabled":{"type":"boolean","default":false},"amount_minor":{"type":"integer","minimum":0,"maximum":9007199254740991},"currency":{"type":"string","pattern":"^[A-Z]{3}$","maxLength":3}},"required":[]}},"required":[]},"post_format":{"type":"string","maxLength":32}}
		PCOV_SELECTED_METADATA
			,
			true,
			32,
			JSON_THROW_ON_ERROR
		);
		$metadata['output']              = array(
			'type'                 => 'object',
			'title'                => __( 'Collected field display', 'portalcove' ),
			'additionalProperties' => false,
			'properties'           => array(
				'enabled'     => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'mode'        => array( 'enum' => array( 'live', 'stored' ) ),
				'views'       => array(
					'type'     => 'array',
					'maxItems' => 6,
					'items'    => array( 'enum' => array( 'singular', 'archive', 'dashboard', 'profile', 'directory', 'receipt' ) ),
				),
				'link_target' => array( 'enum' => array( '_self', '_blank' ) ),
				'image_size'  => array( 'enum' => array( 'thumbnail', 'medium', 'large', 'full' ) ),
			),
			'required'             => array(),
		);
		$metadata['post_format']['enum'] = array_values( get_post_format_slugs() );
		$metadata['access']['properties']['audience']['properties']['roles']['items']['enum'] = array_keys( wp_roles()->roles );
		$metadata['access']['properties']['transitions']['items']['enum']                     = array_keys( get_post_stati() );
		$metadata['access']['properties']['states']['items']['enum']                          = array_keys( get_post_stati() );
		$metadata['access']['properties']['post_types']['items']['enum']                      = array_values( array_filter( array_keys( get_post_types() ), static fn( string $type ): bool => ! str_starts_with( $type, 'pcov_' ) && ! str_starts_with( $type, 'wp_' ) && ! in_array( $type, array( 'revision', 'nav_menu_item' ), true ) ) );
		$metadata['access']['properties']['taxonomies']['items']['enum']                      = array_values( array_filter( array_keys( get_taxonomies() ), static fn( string $taxonomy ): bool => ! str_starts_with( $taxonomy, 'pcov_' ) && ! str_starts_with( $taxonomy, 'wp_' ) && ! in_array( $taxonomy, array( 'nav_menu', 'link_category', 'post_format' ), true ) ) );
		$roles = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			if ( 'administrator' === $slug ) {
				continue; }
			foreach ( array( 'manage_options', 'pcov_manage', 'promote_users', 'create_users', 'edit_users', 'delete_users', 'install_plugins', 'activate_plugins', 'edit_plugins', 'update_plugins', 'install_themes', 'switch_themes', 'edit_themes', 'update_themes', 'import', 'export' ) as $capability ) {
				if ( ! empty( $role['capabilities'][ $capability ] ) ) {
					continue 2; }
			}
			$roles[] = $slug;
		}
		$metadata['registration']['properties']['role']['enum']                   = $roles;
		$metadata['registration']['properties']['allowed_roles']['items']['enum'] = $roles;
		return $metadata;
	}
}
