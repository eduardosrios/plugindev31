<?php
/** Server-owned integer money and selected form pricing.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Builds bounded charge lines from saved references and validated choices.
 *
 * @since 0.1.0
 */
final class Pcov_Pricing {
	/** Largest exactly representable browser integer; providers may impose lower limits.
	 *
	 * @since 0.1.0
	 * @var int
	 */
	public const PCOV_MAX_MINOR = 9007199254740991;
	/** Trusted currency exponents, supplied by actual enabled adapter contracts.
	 *
	 * @since 0.1.0
	 * @var array
	 */
	private array $pcov_currencies;
	/** Construct the bounded server currency map.
	 *
	 * @since 0.1.0
	 * @param array $currencies Trusted code-to-exponent map. Defaults to USD minor units.
	 * @throws \InvalidArgumentException For an invalid trusted map.
	 */
	public function __construct( array $currencies = array( 'USD' => 2 ) ) {
		if ( array() === $currencies ) {
			throw new \InvalidArgumentException( 'A supported currency is required.' );

		}
		foreach ( $currencies as $code => $exponent ) {
			if ( ! is_string( $code ) || preg_match( '/^[A-Z]{3}$/D', $code ) !== 1 || ! is_int( $exponent ) || $exponent < 0 || $exponent > 3 ) {
				throw new \InvalidArgumentException( 'Invalid trusted currency map.' );

			}
		}
		$this->pcov_currencies = $currencies;
	}

	/** Return trusted supported currency choices.
	 *
	 * @since 0.1.0
	 * @return array Currency exponents, not provider acceptance proof.
	 */
	public function pcov_currencies(): array {
		return $this->pcov_currencies;
	}

	/** Return safe optional monetization defaults.
	 *
	 * @since 0.1.0
	 * @return array Settings defaults.
	 */
	public function pcov_defaults(): array {
		return array(
			'enabled'      => false,
			'currency'     => array_key_first( $this->pcov_currencies ),
			'fee_minor'    => 0,
			'payment_note' => '',
			'prices'       => array(),
			'coupons'      => array(),
			'taxes'        => array(
				'enabled'           => false,
				'inclusive'         => false,
				'fallback_rate_bps' => 0,
				'rates'             => array(),
			),
		);
	}

	/** Validate the complete owned pricing settings group.
	 *
	 * @since 0.1.0
	 * @param array $input Owned pricing configuration.
	 * @return array|\WP_Error Exact normalized settings or refusal.
	 */
	public function pcov_validate_settings( array $input ): array|\WP_Error {
		$d = $this->pcov_defaults();
		if ( array_diff( array_keys( $input ), array_keys( $d ) ) ) {
			return self::pcov_error( 'pcov_billing_configuration', 422 );

		}
		$v = array_replace( $d, $input );
		if ( ! is_bool( $v['enabled'] ) || ! is_string( $v['currency'] ) || ! isset( $this->pcov_currencies[ $v['currency'] ] ) || ! self::pcov_minor( $v['fee_minor'] ) || ! is_string( $v['payment_note'] ) || mb_strlen( $v['payment_note'] ) > 2000 || ! is_array( $v['prices'] ) || ! array_is_list( $v['prices'] ) || count( $v['prices'] ) > 500 || ! is_array( $v['coupons'] ) || ! is_array( $v['taxes'] ) ) {
			return self::pcov_error( 'pcov_billing_configuration', 422 );
		}

		$seen = array();
		foreach ( $v['prices'] as $p ) {
			if ( ! is_array( $p ) || array_diff( array_keys( $p ), array( 'key', 'label', 'currency', 'amount_minor' ) ) || count( $p ) !== 4 || ! is_string( $p['key'] ) || preg_match( '/^[A-Za-z0-9_-]{1,128}$/D', $p['key'] ) !== 1 || isset( $seen[ $p['key'] ] ) || ! is_string( $p['label'] ) || mb_strlen( $p['label'] ) > 255 || ! is_string( $p['currency'] ) || ! isset( $this->pcov_currencies[ $p['currency'] ] ) || ! self::pcov_minor( $p['amount_minor'] ) ) {
				return self::pcov_error( 'pcov_price_configuration', 422 );

			}
			$seen[ $p['key'] ] = true;
		}

		$v['coupons'] = Pcov_Coupons::pcov_validate( $v['coupons'] );
		$v['taxes']   = Pcov_Taxes::pcov_validate( $v['taxes'] );
		if ( is_wp_error( $v['coupons'] ) ) {
			return $v['coupons'];

		}
		if ( is_wp_error( $v['taxes'] ) ) {
			return $v['taxes'];

		}
		$v['payment_note'] = sanitize_textarea_field( $v['payment_note'] );
		return $v;
	}

	/** Calculate a current immutable quote from server-resolved source facts.
	 *
	 * @since 0.1.0
	 * @param array  $source Current trusted form or plan price source.
	 * @param array  $values Actual C09-validated selected field values.
	 * @param array  $settings Current validated pricing settings.
	 * @param array  $selection Only entered coupon and country/state.
	 * @param string $email Actual current payer email.
	 * @param int    $now Current UTC epoch.
	 * @return array|\WP_Error Quote without persistence identity or refusal.
	 */
	public function pcov_quote( array $source, array $values, array $settings, array $selection, string $email, int $now ): array|\WP_Error {
		$c = $this->pcov_validate_settings( $settings );
		if ( is_wp_error( $c ) ) {
			return $c;

		}
		if ( ! $c['enabled'] ) {
			return self::pcov_error( 'pcov_billing_disabled', 409 );
		}

		$currency = $source['currency'] ?? $c['currency'];
		$fee      = $source['amount_minor'] ?? $c['fee_minor'];
		if ( ! is_string( $currency ) || ! isset( $this->pcov_currencies[ $currency ] ) || ! self::pcov_minor( $fee ) || array_diff( array_keys( $selection ), array( 'coupon', 'address' ) ) || ! is_string( $selection['coupon'] ?? '' ) || ! is_array( $selection['address'] ?? array() ) ) {
			return self::pcov_error( 'pcov_quote_invalid', 422 );
		}

		$lines = array(
			array(
				'field_id'     => null,
				'path'         => 'base',
				'price_ref'    => null,
				'label'        => $source['label'] ?? __( 'Submission charge', 'portalcove' ),
				'quantity'     => 1,
				'unit_minor'   => $fee,
				'amount_minor' => $fee,
			),
		);
		$extra = $this->pcov_lines( $source['fields'] ?? array(), $values, $c['prices'], $currency );
		if ( is_wp_error( $extra ) ) {
			return $extra;

		}
		$lines    = array_merge( $lines, $extra );
		$subtotal = 0;
		foreach ( $lines as $line ) {
			$subtotal = self::pcov_add( $subtotal, $line['amount_minor'] );
			if ( is_wp_error( $subtotal ) ) {
				return $subtotal;
			}
		}

		$discount = ( new Pcov_Coupons() )->pcov_discount( $selection['coupon'] ?? '', $subtotal, $currency, $source['plan_id'] ?? null, $email, $c['coupons'], $now );
		if ( is_wp_error( $discount ) ) {
			return $discount;
		}

		$tax = ( new Pcov_Taxes() )->pcov_calculate( $subtotal - $discount['amount_minor'], $selection['address'] ?? array(), $c['taxes'] );
		if ( is_wp_error( $tax ) ) {
			return $tax;
		}

		$coupon = $discount['coupon'];
		return array(
			'currency'             => $currency,
			'exponent'             => $this->pcov_currencies[ $currency ],
			'subtotal_minor'       => $subtotal,
			'discount_minor'       => $discount['amount_minor'],
			'tax_minor'            => $tax['tax_minor'],
			'total_minor'          => $tax['total_minor'],
			'lines'                => $lines,
			'plan_id'              => $source['plan_id'] ?? null,
			'form_id'              => $source['form_id'] ?? null,
			'tax'                  => $tax,
			'coupon'               => null === $coupon ? null : array(
				'code'            => $coupon['code'],
				'usage_limit'     => $coupon['usage_limit'],
				'per_payer_limit' => $coupon['per_payer_limit'],
			),
			'payment_note'         => $c['payment_note'],
			'source_revision'      => $source['revision'],
			'overage_context'      => $source['overage_context'] ?? null,
			'trial_context'        => $source['trial_context'] ?? null,
			'billing'              => $source['billing'] ?? null,
			'configuration_digest' => hash( 'sha256', (string) wp_json_encode( $c ) ),
		);
	}

	/** Resolve only saved pricing references in each validated row.
	 *
	 * @since 0.1.0
	 * @param array  $fields Saved fields for this row.
	 * @param array  $values Validated typed values for this row.
	 * @param array  $prices Configured selected reference amounts.
	 * @param string $currency Current supported currency.
	 * @param string $path Optional nested row prefix.
	 * @return array|\WP_Error Exact charge lines.
	 */
	private function pcov_lines( array $fields, array $values, array $prices, string $currency, string $path = '' ): array|\WP_Error {
		$map        = array_column( $prices, null, 'key' );
		$quantities = array();
		$used       = array();
		$out        = array();
		foreach ( $fields as $field ) {
			if ( 'pricing_quantity' !== $field['type'] || ! array_key_exists( $field['id'], $values ) ) {
				continue;

			}
			$quantity = $values[ $field['id'] ];
			$ref      = $field['options']['pricing_quantity']['price_item_ref'] ?? '';
			if ( ! is_int( $quantity ) || $quantity < 0 || $quantity > 1000000 || isset( $quantities[ $ref ] ) || ! isset( $map[ $ref ] ) || $map[ $ref ]['currency'] !== $currency ) {
				return self::pcov_error( 'pcov_price_selection', 422 );

			}
			$quantities[ $ref ] = array(
				'quantity' => $quantity,
				'field_id' => $field['id'],
			);
		}

		foreach ( $fields as $field ) {
			$id = $field['id'];
			if ( ! array_key_exists( $id, $values ) ) {
				continue;

			}
			$value = $values[ $id ];
			if ( 'pricing_choice' === $field['type'] ) {
				$options  = $field['options']['pricing_choice'];
				$choices  = array_column( $options['price_options'], null, 'id' );
				$selected = 'many' === $options['selection'] ? $value : array( $value );
				if ( ! is_array( $selected ) || ! array_is_list( $selected ) || count( $selected ) !== count( array_unique( $selected, SORT_REGULAR ) ) ) {
					return self::pcov_error( 'pcov_price_selection', 422 );

				}
				foreach ( $selected as $choice ) {
					if ( ! is_string( $choice ) || ! isset( $choices[ $choice ] ) ) {
						return self::pcov_error( 'pcov_price_selection', 422 );

					}
					$ref = $choices[ $choice ]['price_ref'];
					if ( ! isset( $map[ $ref ] ) || $map[ $ref ]['currency'] !== $currency ) {
						return self::pcov_error( 'pcov_price_selection', 422 );

					}
					$quantity = $quantities[ $ref ]['quantity'] ?? 1;
					$amount   = self::pcov_ratio( $map[ $ref ]['amount_minor'], $quantity, 1 );
					if ( is_wp_error( $amount ) ) {
						return $amount;

					}
					$out[]        = array(
						'field_id'     => $id,
						'path'         => $path . '/values/' . $id,
						'price_ref'    => $ref,
						'label'        => $choices[ $choice ]['label'],
						'quantity'     => $quantity,
						'unit_minor'   => $map[ $ref ]['amount_minor'],
						'amount_minor' => $amount,
					);
					$used[ $ref ] = true;
				}
			} elseif ( in_array( $field['type'], array( 'repeat', 'table' ), true ) && is_array( $value ) ) {
				foreach ( $value as $index => $row ) {
					$children = $field['options'][ $field['type'] ][ 'repeat' === $field['type'] ? 'children' : 'columns' ];
					$nested   = $this->pcov_lines( $children, $row['values'], $prices, $currency, $path . '/values/' . $id . '/' . $index );
					if ( is_wp_error( $nested ) ) {
						return $nested;

					}
					$out = array_merge( $out, $nested );
				}
			}
		}

		foreach ( $quantities as $ref => $q ) {
			if ( isset( $used[ $ref ] ) ) {
				continue;

			}
			$amount = self::pcov_ratio( $map[ $ref ]['amount_minor'], $q['quantity'], 1 );
			if ( is_wp_error( $amount ) ) {
				return $amount;

			}
			$out[] = array(
				'field_id'     => $q['field_id'],
				'path'         => $path . '/values/' . $q['field_id'],
				'price_ref'    => $ref,
				'label'        => $map[ $ref ]['label'],
				'quantity'     => $q['quantity'],
				'unit_minor'   => $map[ $ref ]['amount_minor'],
				'amount_minor' => $amount,
			);
		}

		if ( count( $out ) > 2000 ) {
			return self::pcov_error( 'pcov_quote_size', 422 );

		}
		return $out;
	}

	/** Check a nonnegative exactly representable minor-unit value.
	 *
	 * @since 0.1.0
	 * @param mixed $value Candidate integer.
	 * @return bool Whether it is a valid bounded minor-unit integer.
	 */
	public static function pcov_minor( mixed $value ): bool {
		return is_int( $value ) && $value >= 0 && $value <= self::PCOV_MAX_MINOR;
	}

	/** Add bounded money without overflow.
	 *
	 * @since 0.1.0
	 * @param int $a First nonnegative amount.
	 * @param int $b Second nonnegative amount.
	 * @return int|\WP_Error Sum or refusal.
	 */
	public static function pcov_add( int $a, int $b ): int|\WP_Error {
		if ( ! self::pcov_minor( $a ) || ! self::pcov_minor( $b ) || $a > self::PCOV_MAX_MINOR - $b ) {
			return self::pcov_error( 'pcov_money_range', 422 );

		}
		return $a + $b;
	}

	/** Multiply a rational rate using half-up rounding and integer parts only.
	 *
	 * @since 0.1.0
	 * @param int $amount Nonnegative minor units.
	 * @param int $numerator Nonnegative bounded rate or quantity.
	 * @param int $denominator Positive bounded divisor.
	 * @return int|\WP_Error Rounded amount or refusal.
	 */
	public static function pcov_ratio( int $amount, int $numerator, int $denominator ): int|\WP_Error {
		if ( ! self::pcov_minor( $amount ) || $numerator < 0 || $numerator > 1000000 || $denominator < 1 || $denominator > 1000000 ) {
			return self::pcov_error( 'pcov_money_range', 422 );

		}
		if ( 0 === $numerator ) {
			return 0;

		}
		$whole = intdiv( $amount, $denominator );
		if ( $whole > intdiv( self::PCOV_MAX_MINOR, $numerator ) ) {
			return self::pcov_error( 'pcov_money_range', 422 );

		}
		$tail = intdiv( ( $amount % $denominator ) * $numerator + intdiv( $denominator, 2 ), $denominator );
		return self::pcov_add( $whole * $numerator, $tail );
	}

	/** Format exact minor units without floating-point conversion.
	 *
	 * @since 0.1.0
	 * @param int $amount Valid nonnegative minor-unit integer.
	 * @param int $exponent Supported currency exponent.
	 * @return string Decimal amount.
	 */
	public static function pcov_decimal( int $amount, int $exponent ): string {
		if ( ! self::pcov_minor( $amount ) || $exponent < 0 || $exponent > 3 ) {
			return '';

		}
		$factor = 10 ** $exponent;
		return (string) intdiv( $amount, $factor ) . ( 0 === $exponent ? '' : '.' . str_pad( (string) ( $amount % $factor ), $exponent, '0', STR_PAD_LEFT ) );
	}

	/** Return a safe billing-domain error without sensitive details.
	 *
	 * @since 0.1.0
	 * @param string $code Stable domain code.
	 * @param int    $status HTTP status.
	 * @return \WP_Error Translatable refusal.
	 */
	public static function pcov_error( string $code, int $status ): \WP_Error {
		return new \WP_Error(
			$code,
			__( 'Billing could not complete this action. Review the selected price, offer, address and current order, then try again.', 'portalcove' ),
			array(
				'status'    => $status,
				'retryable' => false,
			)
		);
	}
}
