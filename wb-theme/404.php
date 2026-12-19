<?php
/**
 * Page not found.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="wbt-wrap">
	<header class="page-header">
		<h1 class="page-title"><?php esc_html_e( 'This place has gone', 'wb-gallery' ); ?></h1>
		<p class="wbt-lede"><?php esc_html_e( 'The page at this address has been moved or demolished. The galleries are still standing.', 'wb-gallery' ); ?></p>
	</header>
	<?php echo wbt_gallery_tiles(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
<?php
get_footer();
