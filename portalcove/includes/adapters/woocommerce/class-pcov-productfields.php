<?php
/**
 * Finite native WooCommerce product field normalization.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Validates actual entity properties without exposing arbitrary metadata setters.
 *
 * @since 0.1.0
 */
final class Pcov_ProductFields {
	/**
	 * Returns the finite native property families.
	 *
	 * @since 0.1.0
	 * @return array Property names grouped by representation.
	 */
	public static function pcov_catalog(): array {
		return array(
			'text'    => array( 'name', 'sku', 'button_text', 'purchase_note' ),
			'html'    => array( 'description', 'short_description' ),
			'decimal' => array( 'regular_price', 'sale_price', 'weight', 'length', 'width', 'height' ),
			'boolean' => array( 'virtual', 'downloadable', 'manage_stock', 'sold_individually', 'reviews_allowed' ),
			'integer' => array( 'stock_quantity', 'low_stock_amount', 'menu_order', 'download_limit', 'download_expiry' ),
			'ids'     => array( 'gallery_image_ids', 'category_ids', 'tag_ids', 'brand_ids', 'upsell_ids', 'cross_sell_ids', 'children' ),
			'enum'    => array( 'type', 'status', 'catalog_visibility', 'stock_status', 'backorders', 'tax_status', 'tax_class', 'shipping_class_id' ),
			'date'    => array( 'date_on_sale_from', 'date_on_sale_to' ),
			'special' => array( 'image_id', 'product_url', 'attributes', 'default_attributes', 'variations', 'downloads' ),
		); }
	/**
	 * Returns all supported property names.
	 *
	 * @since 0.1.0
	 * @return string[] Finite setter names.
	 */
	public static function pcov_keys(): array {
		return array_merge( ...array_values( self::pcov_catalog() ) ); }
	/**
	 * Resolves one saved binding to a supported native property.
	 *
	 * @since 0.1.0
	 * @param array $field Actual saved field.
	 * @return string|null Native property or null for an unsupported binding.
	 */
	public static function pcov_key( array $field ): ?string {
		$b = $field['binding'] ?? array();
		if ( 'adapter' === ( $b['kind'] ?? null ) && 'pcov_woocommerce' === ( $b['adapter'] ?? null ) && in_array( $b['key'] ?? null, self::pcov_keys(), true ) ) {
			return $b['key'];}
		if ( 'post_core' === ( $b['kind'] ?? null ) ) {
			return array(
				'post_title'     => 'name',
				'post_content'   => 'description',
				'post_excerpt'   => 'short_description',
				'post_status'    => 'status',
				'menu_order'     => 'menu_order',
				'comment_status' => 'reviews_allowed',
				'_thumbnail_id'  => 'image_id',
			)[ $b['key'] ?? '' ] ?? null;}
		if ( 'taxonomy' === ( $b['kind'] ?? null ) ) {
			return array(
				'product_cat'   => 'category_ids',
				'product_tag'   => 'tag_ids',
				'product_brand' => 'brand_ids',
			)[ $b['key'] ?? '' ] ?? null;}
		return null; }
	/**
	 * Validates a product binding during the current shared Builder schema save.
	 *
	 * @since 0.1.0
	 * @param array $field Current structurally compiled field definition.
	 * @param array $target Exact saved form target.
	 * @return true|\WP_Error Supported finite native property configuration.
	 */
	public static function pcov_configuration( array $field, array $target ): true|\WP_Error {
		$key     = self::pcov_key( $field );
		$type    = $field['type'] ?? null;
		$catalog = self::pcov_catalog();
		if ( array(
			'kind' => 'post',
			'type' => 'product',
		) !== $target || null === $key ) {
			return self::pcov_error( 'binding' );}
		$types = match ( true ) {
			in_array( $key, $catalog['boolean'], true )=>array( 'checkbox' ),
			in_array( $key, array( 'image_id', 'gallery_image_ids' ), true )=>array( 'image', 'media', 'file' ),
			in_array( $key, $catalog['ids'], true )=>array( 'multiselect', 'checkbox_group' ),
			in_array( $key, array( 'attributes', 'default_attributes', 'variations', 'downloads' ), true )=>array( 'repeat', 'table' ),
			in_array( $key, $catalog['html'], true )=>array( 'text', 'textarea', 'rich_text', 'teeny' ),
			in_array( $key, $catalog['date'], true )=>array( 'text', 'date' ),
			'product_url' === $key=>array( 'text', 'url' ),
			default=>array( 'text', 'textarea', 'number', 'range', 'select', 'radio' ),
		};
		if ( ! in_array( $type, $types, true ) ) {
			return self::pcov_error( $key );}
		if ( in_array( $key, array( 'attributes', 'default_attributes', 'variations', 'downloads' ), true ) ) {
			$children = $field['options'][ $type ][ 'repeat' === $type ? 'children' : 'columns' ] ?? array();
			$keys     = array_column( $children, 'key' );
			$required = match ( $key ) {
				'attributes'=>array( 'name', 'visible', 'variation', 'options' ), 'default_attributes'=>array( 'name', 'value' ), 'downloads'=>array( 'id', 'name', 'file' ), default=>array( 'id' )};
			if ( array_diff( $required, $keys ) || count( $keys ) !== count( array_unique( $keys ) ) ) {
				return self::pcov_error( $key );}
			$allowed = match ( $key ) {
				'attributes'=>$required, 'default_attributes'=>$required, 'downloads'=>$required, default=>array( 'id', 'delete', 'sku', 'regular_price', 'sale_price', 'date_on_sale_from', 'date_on_sale_to', 'virtual', 'downloadable', 'manage_stock', 'stock_quantity', 'stock_status', 'backorders', 'low_stock_amount', 'weight', 'length', 'width', 'height', 'tax_class', 'shipping_class_id', 'download_limit', 'download_expiry', 'description', 'image_id', 'downloads' )};
			foreach ( $children as $child ) {
				if ( ! in_array( $child['key'], $allowed, true ) && ! ( 'variations' === $key && preg_match( '/\Aattribute_[a-z0-9_-]{1,64}\z/D', $child['key'] ) ) ) {
					return self::pcov_error( $key );
				}if ( in_array( $child['type'], array( 'repeat', 'table' ), true ) ) {
					return self::pcov_error( $key );}
			}
		}return true;
	}

	/**
	 * Normalizes scalar properties before any native persistence.
	 *
	 * @since 0.1.0
	 * @param string $key Finite native property.
	 * @param mixed  $value Already C09-normalized value.
	 * @return mixed Native setter value or a safe validation error.
	 */
	public static function pcov_scalar( string $key, mixed $value ): mixed {
		$c = self::pcov_catalog();
		if ( in_array( $key, $c['text'], true ) ) {
			return is_string( $value ) && mb_strlen( $value ) <= 10000 ? sanitize_text_field( $value ) : self::pcov_error( $key );}
		if ( in_array( $key, $c['html'], true ) ) {
			return is_string( $value ) && strlen( $value ) <= 1048576 ? wp_kses_post( $value ) : self::pcov_error( $key );}
		if ( in_array( $key, $c['decimal'], true ) ) {
			return is_string( $value ) && ( '' === $value || 1 === preg_match( '/\A[0-9]{1,15}(?:\.[0-9]{1,6})?\z/D', $value ) ) ? $value : self::pcov_error( $key );}
		if ( in_array( $key, $c['boolean'], true ) ) {
			return is_bool( $value ) ? $value : self::pcov_error( $key );}
		if ( in_array( $key, $c['integer'], true ) ) {
			if ( '' === $value && in_array( $key, array( 'stock_quantity', 'low_stock_amount' ), true ) ) {
				return null;}
			if ( is_string( $value ) && 1 === preg_match( '/\A-?[0-9]{1,10}\z/D', $value ) ) {
				$value = (int) $value;}
			return is_int( $value ) && $value >= ( 'stock_quantity' === $key ? -2147483647 : ( in_array( $key, array( 'download_limit', 'download_expiry' ), true ) ? -1 : 0 ) ) && $value <= 2147483647 ? $value : self::pcov_error( $key ); }
		if ( in_array( $key, $c['ids'], true ) ) {
			if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 200 || count( array_unique( $value, SORT_REGULAR ) ) !== count( $value ) ) {
				return self::pcov_error( $key );}
			foreach ( $value as $index => $id ) {
				if ( is_string( $id ) && 1 === preg_match( '/\A[1-9][0-9]{0,15}\z/D', $id ) && (float) $id <= 9007199254740991 ) {
					$id              = (int) $id;
					$value[ $index ] = $id; }
				if ( ! is_int( $id ) || $id < 1 || $id > 9007199254740991 ) {
							return self::pcov_error( $key );
				}
			}return $value; }
		if ( in_array( $key, $c['date'], true ) ) {
			if ( '' === $value ) {
				return null;
			} if ( ! is_string( $value ) || 1 !== preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}(?:T[0-9]{2}:[0-9]{2})?\z/D', $value ) ) {
				return self::pcov_error( $key );}
			$format = 10 === strlen( $value ) ? '!Y-m-d' : '!Y-m-d\TH:i';
			$date   = \DateTimeImmutable::createFromFormat( $format, $value, wp_timezone() );
			$errors = \DateTimeImmutable::getLastErrors();
			return false !== $date && ( false === $errors || 0 === $errors['warning_count'] + $errors['error_count'] ) ? $date->getTimestamp() : self::pcov_error( $key ); }
		$choices = array(
			'type'               => array( 'simple', 'variable', 'external', 'grouped' ),
			'status'             => array( 'draft', 'pending', 'publish', 'private', 'future' ),
			'catalog_visibility' => array( 'visible', 'catalog', 'search', 'hidden' ),
			'stock_status'       => array( 'instock', 'outofstock', 'onbackorder' ),
			'backorders'         => array( 'no', 'notify', 'yes' ),
			'tax_status'         => array( 'taxable', 'shipping', 'none' ),
		);
		if ( isset( $choices[ $key ] ) ) {
			return is_string( $value ) && in_array( $value, $choices[ $key ], true ) ? $value : self::pcov_error( $key );}
		if ( 'tax_class' === $key ) {
			if ( 'standard' === $value ) {
				$value = ''; }
			return is_string( $value ) && in_array( $value, array_merge( array( '' ), \WC_Tax::get_tax_class_slugs() ), true ) ? $value : self::pcov_error( $key );}
		if ( 'shipping_class_id' === $key ) {
			if ( is_string( $value ) && ctype_digit( $value ) ) {
				$value = (int) $value;
			}return is_int( $value ) && ( 0 === $value || get_term( $value, 'product_shipping_class' ) instanceof \WP_Term ) ? $value : self::pcov_error( $key );}
		if ( 'product_url' === $key ) {
			return is_string( $value ) && ( '' === $value || ( 'https' === wp_parse_url( $value, PHP_URL_SCHEME ) || 'http' === wp_parse_url( $value, PHP_URL_SCHEME ) ) ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : self::pcov_error( $key );}
		return self::pcov_error( $key ); }
	/**
	 * Converts a typed repeat value to native named rows.
	 *
	 * @since 0.1.0
	 * @param array $field Saved repeat/table schema.
	 * @param array $value Normalized rows from C09.
	 * @return array|\WP_Error Named rows with stable row identity.
	 */
	public static function pcov_rows( array $field, array $value ): array|\WP_Error {
		if ( ! in_array( $field['type'] ?? null, array( 'repeat', 'table' ), true ) || ! array_is_list( $value ) || count( $value ) > 100 ) {
			return self::pcov_error( 'rows' );}
		$children = $field['options'][ $field['type'] ][ 'repeat' === $field['type'] ? 'children' : 'columns' ] ?? null;
		if ( ! is_array( $children ) ) {
			return self::pcov_error( 'schema' );
		}$map = array();
		foreach ( $children as $child ) {
			$map[ $child['id'] ] = $child;}
		$rows = array();
		foreach ( $value as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['row_id'] ?? null ) || ! is_array( $row['values'] ?? null ) ) {
				return self::pcov_error( 'rows' );
			}$out = array( '_row_id' => $row['row_id'] );
			foreach ( $row['values'] as $id => $item ) {
				if ( ! isset( $map[ $id ] ) ) {
						return self::pcov_error( 'rows' );
				}$child = $map[ $id ];
				if ( in_array( $child['type'], array( 'repeat', 'table' ), true ) ) {
					if ( ! is_array( $item ) ) {
						return self::pcov_error( 'rows' );
					}$item = self::pcov_rows( $child, $item );
					if ( is_wp_error( $item ) ) {
						return $item;
					}
				}$out[ $child['key'] ] = $item;
			}$rows[] = $out;
		}return $rows; }
	/**
	 * Returns a property-specific safe refusal without raw values or paths.
	 *
	 * @since 0.1.0
	 * @param string $key Finite invalid property.
	 * @return \WP_Error Customer validation error.
	 */
	public static function pcov_error( string $key ): \WP_Error {
		return new \WP_Error(
			'pcov_product_value',
			__( 'Check the product field values.', 'portalcove' ),
			array(
				'status' => 422,
				'field'  => sanitize_key( $key ),
			)
		);}
}
