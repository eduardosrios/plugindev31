<?php
/**
 * Read-only local guest email confirmation in the current native theme.
 *
 * @package PortalCove
 * @since 0.1.0
 */

declare(strict_types=1);
namespace PortalCove;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
$pcov_guest_confirmation = get_query_var( 'pcov_guest_confirmation_view', '' );
?>
<main class="pcov-form-wrap pcov-guest-verification">
	<h1><?php esc_html_e( 'Verify your email address', 'portalcove' ); ?></h1>
	<?php
	if ( is_string( $pcov_guest_confirmation ) ) {
		echo wp_kses( $pcov_guest_confirmation, Pcov_FormRuntime::pcov_allowed_html() );
	}
	?>
</main>
<?php
get_footer();
