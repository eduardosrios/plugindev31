<?php
/**
 * Selected authorized local page under its restored native post context.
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
 * Trusted template rendering input.
 *
 * @var \WP_Post $pcov_page Authorized published page.
 */
?>
<article class="pcov-portal-local-page" data-pcov-local-page="<?php echo esc_attr( (string) $pcov_page->ID ); ?>">
	<?php the_content(); ?>
</article>
