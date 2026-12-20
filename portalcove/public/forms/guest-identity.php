<?php
/**
 * Guest session controls; identity fields remain ordinary saved form controls.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Renders finite root-authorized guest actions without exposing a guest cookie handle.
 *
 * @since 0.1.0
 * @param array $view Trusted root view: instance_id, state, verification_required, actions, notice.
 * Actions contain same-origin url, server-issued ticket and nonce; missing actions stay unavailable.
 */
function pcov_render_guest_identity( array $view ): void {
	$id = $view['instance_id'] ?? null;
	if ( ! is_string( $id ) || 1 !== preg_match( '/^pcov_[A-Za-z0-9_-]{1,100}$/D', $id ) || ! in_array( $view['state'] ?? null, array( 'unopened', 'open', 'pending', 'verified', 'expired' ), true ) || ! is_bool( $view['verification_required'] ?? null ) ) {
		return; }
	$labels  = array(
		'open'                 => __( 'Continue as a guest', 'portalcove' ),
		'request_verification' => __( 'Send verification email', 'portalcove' ),
		'verify'               => __( 'Verify this submission', 'portalcove' ),
	);
	$actions = array();
	$origin  = wp_parse_url( home_url( '/' ) );
	foreach ( $labels as $key => $label ) {
		$action = $view['actions'][ $key ] ?? null;
		if ( ! is_array( $action ) || ! is_string( $action['url'] ?? null ) || ! is_string( $action['ticket'] ?? null ) || strlen( $action['ticket'] ) > 4096 || ! is_string( $action['nonce'] ?? null ) || strlen( $action['nonce'] ) > 100 ) {
			continue; }
		$url = wp_parse_url( $action['url'] );
		if ( ! is_array( $url ) || isset( $url['user'] ) || isset( $url['pass'] ) || ( $url['scheme'] ?? null ) !== ( $origin['scheme'] ?? null ) || ( $url['host'] ?? null ) !== ( $origin['host'] ?? null ) || ( $url['port'] ?? null ) !== ( $origin['port'] ?? null ) ) {
			continue; }
		$ticket_url = $action['ticket_url'] ?? null;
		if ( null !== $ticket_url ) {
			$parsed = is_string( $ticket_url ) ? wp_parse_url( $ticket_url ) : false;
			if ( ! is_array( $parsed ) || isset( $parsed['user'] ) || isset( $parsed['pass'] ) || ( $parsed['scheme'] ?? null ) !== ( $origin['scheme'] ?? null ) || ( $parsed['host'] ?? null ) !== ( $origin['host'] ?? null ) || ( $parsed['port'] ?? null ) !== ( $origin['port'] ?? null ) ) {
				continue;
			}
		}
		$actions[ $key ] = array(
			'url'                => $action['url'],
			'ticket'             => $action['ticket'],
			'nonce'              => $action['nonce'],
			'ticket_url'         => $ticket_url,
			'challenge_required' => true === ( $action['challenge_required'] ?? false ),
		);
	}
	?>
	<section class="pcov-guest" id="<?php echo esc_attr( $id ); ?>" data-pcov-guest data-config="<?php echo esc_attr( (string) wp_json_encode( $actions ) ); ?>" data-state="<?php echo esc_attr( $view['state'] ); ?>">
		<h3><?php esc_html_e( 'Guest submission', 'portalcove' ); ?></h3>
		<?php if ( true === $view['verification_required'] ) : ?>
			<p><?php esc_html_e( 'Verify your email for this submission. Account approval, payment and publication review remain separate.', 'portalcove' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Your private guest session is limited to this form and its unfinished submission.', 'portalcove' ); ?></p>
		<?php endif; ?>
		<?php
		if ( is_string( $view['notice'] ?? null ) && '' !== $view['notice'] ) :
			?>
			<p><?php echo esc_html( $view['notice'] ); ?></p><?php endif; ?>
		<?php if ( isset( $actions['open'] ) ) : ?>
			<label><input type="checkbox" data-pcov-guest-remember="true"> <?php esc_html_e( 'Keep this private guest session for up to 7 days on this browser.', 'portalcove' ); ?></label>
		<?php endif; ?>
		<?php foreach ( $actions as $key => $action ) : ?>
			<button type="button" data-pcov-guest-action="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $labels[ $key ] ); ?></button>
		<?php endforeach; ?>
		<?php
		if ( array() === $actions && ( 'open' !== $view['state'] && 'verified' !== $view['state'] ) ) :
			?>
			<p><?php esc_html_e( 'Guest session actions are unavailable. Reload the form or contact the site owner.', 'portalcove' ); ?></p><?php endif; ?>
		<p role="status" aria-live="polite" data-pcov-guest-status></p>
	</section>
	<?php
}
