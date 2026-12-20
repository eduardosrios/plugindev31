<?php
/**
 * Scoped delegated account table and ordinary local filter/navigation fallback.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;}
/**
 * Current finite dependency or authorized view value.
 *
 * @var array $pcov_users_page Current authorized Page.
 */
$pcov_page = isset( $pcov_users_page ) && is_array( $pcov_users_page ) ? $pcov_users_page : array(
	'items'    => array(),
	'total'    => 0,
	'page'     => 1,
	'per_page' => 20,
);
/**
 * Current finite dependency or authorized view value.
 *
 * @var array $pcov_users_view Trusted current local destinations.
 */
$pcov_view = isset( $pcov_users_view ) && is_array( $pcov_users_view ) ? $pcov_users_view : array();
/**
 * Current finite dependency or authorized view value.
 *
 * @var array $pcov_users_query Current finite normalized filters.
 */
$pcov_query = isset( $pcov_users_query ) && is_array( $pcov_users_query ) ? $pcov_users_query : array();
/**
 * Current finite dependency or authorized view value.
 *
 * @var string $pcov_users_id Unique scoped component identifier.
 */
$pcov_id          = isset( $pcov_users_id ) ? $pcov_users_id : wp_unique_id( 'pcov-users-' );
$pcov_route_query = array();
foreach ( $pcov_query as $pcov_key => $pcov_value ) {
	$pcov_route_query[ 'pcov_user_' . $pcov_key ] = $pcov_value;}
?>
<section class="pcov-users" data-pcov-users aria-labelledby="<?php echo esc_attr( $pcov_id . '-title' ); ?>" data-base-url="<?php echo esc_url( $pcov_view['base_url'] ?? '' ); ?>" data-edit-url="<?php echo esc_url( $pcov_view['edit_url'] ?? '' ); ?>">
<h2 id="<?php echo esc_attr( $pcov_id . '-title' ); ?>"><?php esc_html_e( 'User accounts', 'portalcove' ); ?></h2>
<?php
if ( isset( $pcov_view['create_url'] ) ) :
	?>
	<p><a href="<?php echo esc_url( $pcov_view['create_url'] ); ?>"><?php esc_html_e( 'Create account', 'portalcove' ); ?></a></p><?php endif; ?>
<form method="get" action="<?php echo esc_url( $pcov_view['base_url'] ?? '' ); ?>" data-pcov-user-filter data-endpoint="<?php echo esc_url( $pcov_view['endpoint'] ?? '' ); ?>" data-nonce="<?php echo esc_attr( $pcov_view['nonce'] ?? '' ); ?>">
<?php foreach ( array( 'pcov_panel', 'page_id' ) as $pcov_route_key ) : ?>
	<?php if ( isset( $pcov_view['route_query'][ $pcov_route_key ] ) && is_string( $pcov_view['route_query'][ $pcov_route_key ] ) ) : ?>
<input type="hidden" name="<?php echo esc_attr( $pcov_route_key ); ?>" value="<?php echo esc_attr( $pcov_view['route_query'][ $pcov_route_key ] ); ?>">
	<?php endif; ?>
<?php endforeach; ?>
<label for="<?php echo esc_attr( $pcov_id . '-search' ); ?>"><?php esc_html_e( 'Search permitted accounts', 'portalcove' ); ?></label>
<input id="<?php echo esc_attr( $pcov_id . '-search' ); ?>" name="pcov_user_search" type="search" maxlength="100" value="<?php echo esc_attr( $pcov_query['search'] ?? '' ); ?>">
<input type="hidden" name="pcov_user_per_page" value="<?php echo esc_attr( (string) $pcov_page['per_page'] ); ?>">
<input type="hidden" name="pcov_user_orderby" value="<?php echo esc_attr( $pcov_query['orderby'] ?? 'id' ); ?>">
<input type="hidden" name="pcov_user_order" value="<?php echo esc_attr( $pcov_query['order'] ?? 'asc' ); ?>">
<?php
if ( ! empty( $pcov_query['role'] ) ) :
	?>
	<input type="hidden" name="pcov_user_role" value="<?php echo esc_attr( $pcov_query['role'] ); ?>"><?php endif; ?>
<button type="submit"><?php esc_html_e( 'Search', 'portalcove' ); ?></button>
</form>
<p data-pcov-user-total>
<?php
/* translators: %d: Number of accounts matching the current permitted scope and filters. */
echo esc_html( sprintf( __( '%d permitted accounts', 'portalcove' ), $pcov_page['total'] ) );
?>
</p>
<div class="pcov-table-wrap"><table><caption><?php esc_html_e( 'Accounts you may manage', 'portalcove' ); ?></caption><thead><tr><th scope="col"><?php esc_html_e( 'Username', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Display name', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Roles', 'portalcove' ); ?></th><th scope="col"><?php esc_html_e( 'Actions', 'portalcove' ); ?></th></tr></thead><tbody data-pcov-user-rows>
<?php
foreach ( $pcov_page['items'] as $pcov_item ) :
	?>
	<tr><td><?php echo esc_html( $pcov_item['user_login'] ); ?></td><td><?php echo esc_html( $pcov_item['display_name'] ); ?></td><td><?php echo esc_html( implode( ', ', $pcov_item['roles'] ) ); ?></td><td>
	<?php
	if ( $pcov_item['can_edit'] && isset( $pcov_view['edit_url'] ) ) :
		?>
	<a href="<?php echo esc_url( add_query_arg( 'pcov_user', $pcov_item['id'], $pcov_view['edit_url'] ) ); ?>"><?php esc_html_e( 'Edit account', 'portalcove' ); ?></a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<p data-pcov-user-empty 
<?php
if ( array() !== $pcov_page['items'] ) :
	?>
	hidden<?php endif; ?>><?php esc_html_e( 'No permitted accounts match these filters.', 'portalcove' ); ?></p>
<nav aria-label="<?php esc_attr_e( 'Account pages', 'portalcove' ); ?>" data-pcov-user-pages>
<?php
if ( isset( $pcov_view['base_url'] ) && $pcov_page['page'] > 1 ) :
	?>
	<a href="<?php echo esc_url( add_query_arg( array_merge( $pcov_route_query, array( 'pcov_user_page' => $pcov_page['page'] - 1 ) ), $pcov_view['base_url'] ) ); ?>"><?php esc_html_e( 'Previous page', 'portalcove' ); ?></a><?php endif; ?>
<?php
if ( isset( $pcov_view['base_url'] ) && $pcov_page['page'] * $pcov_page['per_page'] < $pcov_page['total'] ) :
	?>
	<a href="<?php echo esc_url( add_query_arg( array_merge( $pcov_route_query, array( 'pcov_user_page' => $pcov_page['page'] + 1 ) ), $pcov_view['base_url'] ) ); ?>"><?php esc_html_e( 'Next page', 'portalcove' ); ?></a><?php endif; ?>
</nav>
<?php
if ( isset( $pcov_view['export_url'] ) ) :
	?>
	<form method="post" action="<?php echo esc_url( $pcov_view['export_url'] ); ?>" data-pcov-user-export><input type="hidden" name="ticket" value="<?php echo esc_attr( $pcov_view['export_ticket'] ?? '' ); ?>">
	<?php
	foreach ( array( 'search', 'role', 'orderby', 'order' ) as $pcov_key ) :
		?>
	<input type="hidden" name="<?php echo esc_attr( $pcov_key ); ?>" value="<?php echo esc_attr( $pcov_query[ $pcov_key ] ?? '' ); ?>"><?php endforeach; ?><button type="submit"><?php esc_html_e( 'Export permitted accounts as CSV', 'portalcove' ); ?></button></form><?php endif; ?>
<p role="status" aria-live="polite" tabindex="-1" data-pcov-profile-status></p>
</section>
