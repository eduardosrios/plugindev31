<?php
/**
 * Resolves allowlisted create defaults from authorized context.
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
 * Resolves allowlisted create defaults from authorized context.
 *
 * @since 0.1.0
 */
final class Pcov_Defaults {

	/**
	 * Resolves an allowed create default without overwriting edit values.
	 *
	 * @since 0.1.0
	 * @param array $field Trusted saved field.
	 * @param array $actor Server-resolved actor.
	 * @param array $target Authorized target.
	 * @param array $query Optional untrusted query values provided by the entry adapter. Default empty.
	 * @return array|\WP_Error Presence/value pair or configuration error.
	 */
	public function pcov_resolve( array $field, array $actor, array $target, array $query = array() ): array|\WP_Error {
		$default = $field['default'];
		if ( 'none' === $default['source'] ) {
			return array(
				'exists' => false,
				'value'  => null,
			); }
		if ( 'literal' === $default['source'] ) {
			return array_key_exists( 'value', $default ) && null !== $default['value'] ? array(
				'exists' => true,
				'value'  => $default['value'],
			) : Pcov_FormErrors::pcov_field( 'configuration' ); }
		$tag    = $default['tag'] ?? '';
		$value  = null;
		$exists = true;
		$user   = is_int( $actor['user_id'] ?? null ) ? get_userdata( $actor['user_id'] ) : false;
		$post   = 'post' === ( $target['kind'] ?? null ) && is_int( $target['id'] ?? null ) ? get_post( $target['id'] ) : null;
		switch ( $tag ) {
			case 'user.id':
				$value = false === $user ? null : $user->ID;
				break;
			case 'user.display_name':
				$value = false === $user ? null : $user->display_name;
				break;
			case 'user.email':
				$value = false === $user ? null : $user->user_email;
				break;
			case 'date.today':
				$value = current_datetime()->format( 'Y-m-d' );
				break;
			case 'time.now':
				$value = current_datetime()->format( 'H:i' );
				break;
			case 'site.title':
				$value = get_option( 'blogname', '' );
				break;
			case 'site.url':
				$value = home_url( '/' );
				break;
			case 'post.id':
				$value = null === $post ? null : $post->ID;
				break;
			case 'post.title':
				$value = null === $post ? null : $post->post_title;
				break;
			case 'query':
				$key = $default['query_key'] ?? '';
				if ( ! is_string( $key ) || 1 !== preg_match( '/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/D', $key ) ) {
					return Pcov_FormErrors::pcov_field( 'configuration' );
				} $exists = array_key_exists( $key, $query );
				$value    = $exists ? $query[ $key ] : null;
				break;
			default:
				return Pcov_FormErrors::pcov_field( 'configuration' );
		}
		return array(
			'exists' => $exists && null !== $value,
			'value'  => $value,
		);
	}
}
