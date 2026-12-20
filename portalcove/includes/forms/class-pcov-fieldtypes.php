<?php
/**
 * Describes the selected field types and preserves exact empty values.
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
 * Describes the selected field types and preserves exact empty values.
 *
 * @since 0.1.0
 */
final class Pcov_FieldTypes {

	/**
	 * Returns all selected control types and families.
	 *
	 * @since 0.1.0
	 * @return array Type-to-family registry.
	 */
	public static function pcov_catalog(): array {
		return array(
			'text'             => 'text',
			'textarea'         => 'text',
			'rich_text'        => 'rich_html',
			'teeny'            => 'rich_html',
			'email'            => 'email',
			'secondary_email'  => 'email',
			'url'              => 'url',
			'phone'            => 'phone',
			'password'         => 'secret',
			'number'           => 'decimal',
			'range'            => 'decimal',
			'rating'           => 'integer',
			'date'             => 'date',
			'date_of_birth'    => 'date',
			'time'             => 'time',
			'address'          => 'address',
			'country'          => 'country',
			'select'           => 'choice_one',
			'radio'            => 'choice_one',
			'multiselect'      => 'choice_many',
			'checkbox_group'   => 'choice_many',
			'checkbox'         => 'boolean',
			'color'            => 'color',
			'hidden'           => 'server_derived',
			'terms'            => 'acknowledgement',
			'repeat'           => 'rows',
			'table'            => 'table',
			'media'            => 'assets',
			'file'             => 'assets',
			'image'            => 'assets',
			'audio'            => 'assets',
			'video'            => 'assets',
			'avatar'           => 'assets',
			'profile_photo'    => 'assets',
			'cover_photo'      => 'assets',
			'signature'        => 'signature',
			'qr'               => 'qr',
			'map'              => 'location',
			'embed'            => 'embed',
			'pricing_choice'   => 'pricing',
			'pricing_quantity' => 'pricing',
			'pricing_total'    => 'server_derived',
			'math_captcha'     => 'transient_guard',
			'captcha'          => 'transient_guard',
		);
	}

	/**
	 * Returns the exact option names accepted for each type.
	 *
	 * @since 0.1.0
	 * @return array Type-to-option-name registry.
	 */
	public static function pcov_options(): array {
		return array(
			'text'             => array( 'min_length', 'max_length', 'placeholder', 'autocomplete', 'pattern_preset', 'custom_pattern', 'custom_message', 'trim', 'rows' ),
			'textarea'         => array( 'min_length', 'max_length', 'placeholder', 'autocomplete', 'pattern_preset', 'custom_pattern', 'custom_message', 'trim', 'rows' ),
			'rich_text'        => array( 'min_length', 'max_length', 'editor_mode', 'media_controls', 'rows' ),
			'teeny'            => array( 'min_length', 'max_length', 'editor_mode', 'media_controls', 'rows' ),
			'email'            => array( 'placeholder', 'max_length', 'autocomplete' ),
			'secondary_email'  => array( 'placeholder', 'max_length', 'autocomplete' ),
			'url'              => array( 'placeholder', 'max_length', 'allow_empty' ),
			'phone'            => array( 'placeholder', 'pattern_preset', 'custom_pattern', 'custom_message', 'max_length' ),
			'password'         => array( 'min_length', 'max_length', 'confirm_field', 'strength_hint' ),
			'number'           => array( 'min', 'max', 'step', 'scale', 'placeholder' ),
			'range'            => array( 'min', 'max', 'step', 'scale', 'placeholder' ),
			'rating'           => array( 'min', 'max', 'icon_label' ),
			'date'             => array( 'min_date', 'max_date', 'display_format' ),
			'date_of_birth'    => array( 'min_date', 'max_date', 'display_format' ),
			'time'             => array( 'min_time', 'max_time', 'interval_minutes', 'display_format', 'seconds' ),
			'address'          => array( 'parts', 'required_parts', 'country_allow', 'country_deny', 'country_default' ),
			'country'          => array( 'allow', 'deny', 'default_country', 'placeholder' ),
			'select'           => array( 'choices', 'source', 'placeholder', 'enhanced', 'value_display' ),
			'radio'            => array( 'choices', 'source', 'placeholder', 'enhanced', 'value_display' ),
			'multiselect'      => array( 'choices', 'source', 'min_items', 'max_items', 'exact_items', 'enhanced', 'value_display' ),
			'checkbox_group'   => array( 'choices', 'source', 'min_items', 'max_items', 'exact_items', 'enhanced', 'value_display' ),
			'checkbox'         => array( 'checked_label' ),
			'color'            => array( 'palette', 'allow_custom' ),
			'hidden'           => array( 'value_type' ),
			'terms'            => array( 'text', 'link_url', 'revision' ),
			'repeat'           => array( 'children', 'min_rows', 'max_rows', 'add_label', 'remove_label' ),
			'table'            => array( 'columns', 'min_rows', 'max_rows', 'add_label', 'remove_label' ),
			'media'            => array( 'allowed_mime', 'max_bytes', 'min_items', 'max_items', 'min_width', 'min_height', 'max_width', 'max_height', 'library_scope', 'capture', 'metadata', 'presentation', 'featured', 'fallback_attachment_id' ),
			'file'             => array( 'allowed_mime', 'max_bytes', 'min_items', 'max_items', 'min_width', 'min_height', 'max_width', 'max_height', 'library_scope', 'capture', 'metadata', 'presentation', 'featured', 'fallback_attachment_id' ),
			'image'            => array( 'allowed_mime', 'max_bytes', 'min_items', 'max_items', 'min_width', 'min_height', 'max_width', 'max_height', 'library_scope', 'capture', 'metadata', 'presentation', 'featured', 'fallback_attachment_id' ),
			'audio'            => array( 'allowed_mime', 'max_bytes', 'min_items', 'max_items', 'min_width', 'min_height', 'max_width', 'max_height', 'library_scope', 'capture', 'metadata', 'presentation', 'featured', 'fallback_attachment_id' ),
			'video'            => array( 'allowed_mime', 'max_bytes', 'min_items', 'max_items', 'min_width', 'min_height', 'max_width', 'max_height', 'library_scope', 'capture', 'metadata', 'presentation', 'featured', 'fallback_attachment_id' ),
			'avatar'           => array( 'allowed_mime', 'max_bytes', 'min_items', 'max_items', 'min_width', 'min_height', 'max_width', 'max_height', 'library_scope', 'capture', 'metadata', 'presentation', 'featured', 'fallback_attachment_id' ),
			'profile_photo'    => array( 'allowed_mime', 'max_bytes', 'min_items', 'max_items', 'min_width', 'min_height', 'max_width', 'max_height', 'library_scope', 'capture', 'metadata', 'presentation', 'featured', 'fallback_attachment_id' ),
			'cover_photo'      => array( 'allowed_mime', 'max_bytes', 'min_items', 'max_items', 'min_width', 'min_height', 'max_width', 'max_height', 'library_scope', 'capture', 'metadata', 'presentation', 'featured', 'fallback_attachment_id' ),
			'signature'        => array( 'width', 'height', 'pen_color', 'background' ),
			'qr'               => array( 'payload_type', 'size', 'error_correction', 'show_payload' ),
			'map'              => array( 'manual_allowed', 'default_zoom', 'display_map', 'required_location' ),
			'embed'            => array( 'allowed_hosts', 'mode', 'max_width' ),
			'pricing_choice'   => array( 'selection', 'price_options', 'min_items', 'max_items' ),
			'pricing_quantity' => array( 'min', 'max', 'price_item_ref' ),
			'pricing_total'    => array( 'label_style' ),
			'math_captcha'     => array(),
			'captcha'          => array( 'provider', 'variant', 'action', 'score_threshold' ),
		);
	}

	/**
	 * Identifies values that must not be retained in drafts.
	 *
	 * @since 0.1.0
	 * @param array $field Trusted field definition.
	 * @return bool Whether value is secret or transient.
	 */
	public static function pcov_secret( array $field ): bool {
		return in_array( $field['type'] ?? '', array( 'password', 'captcha', 'math_captcha' ), true );
	}

	/**
	 * Checks required emptiness without treating zero as missing.
	 *
	 * @since 0.1.0
	 * @param mixed $value Normalized value.
	 * @return bool Whether the required-value test considers it empty.
	 */
	public static function pcov_blank( mixed $value ): bool {
		if ( null === $value || false === $value || array() === $value ) {
			return true; }
		if ( is_string( $value ) ) {
			return '' === trim( wp_strip_all_tags( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ); }
		if ( is_array( $value ) && array_key_exists( 'address', $value ) ) {
			return '' === $value['address'] && null === ( $value['place_id'] ?? null ); }
		if ( is_array( $value ) && array_key_exists( 'line1', $value ) ) {
			foreach ( $value as $part ) {
				if ( is_string( $part ) && '' !== trim( $part ) ) {
					return false;
				}
			} return true; }
		if ( is_array( $value ) && isset( $value['type'] ) ) {
			$keys = match ( $value['type'] ) {
				'text' => array( 'text' ), 'url' => array( 'url' ), 'contact' => array( 'name' ), 'sms' => array( 'phone', 'body' ), 'calendar' => array( 'summary', 'start', 'end', 'timezone' ), 'wifi' => array( 'ssid' ), default => array() };
			foreach ( $keys as $key ) {
				if ( ! isset( $value[ $key ] ) || '' === trim( $value[ $key ] ) ) {
					return true; }
			}
		}
		return false;
	}
}
