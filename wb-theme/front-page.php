<?php
/**
 * Home page: favourite photographs behind the statement of who this is,
 * then the galleries and the latest explores.
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<?php $wbt_slider = do_shortcode( '[wb_slider]' ); ?>
<section class="wbt-hero-home<?php echo false === strpos( $wbt_slider, 'class="wbg-slider"' ) ? ' is-empty' : ''; ?>">
	<?php echo $wbt_slider; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<div class="wbt-hero-copy">
		<h1 class="wbt-statement-heading"><?php echo wbt_statement_lines(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h1>
		<p class="wbt-hero-intro"><?php echo esc_html( wbt_text( 'home_intro' ) ); ?></p>
	</div>
</section>

<?php
if ( wbt_setting( 'home_latest', 1 ) ) {
	wbt_latest_strip();
}

$wbt_tiles = wbt_setting( 'home_tiles', 1 ) ? wbt_gallery_tiles() : '';
if ( '' !== $wbt_tiles ) :
	?>
	<section class="wbt-section" aria-labelledby="wbt-galleries-title">
		<h2 id="wbt-galleries-title" class="wbt-section-title"><?php esc_html_e( 'Galleries', 'wb-gallery' ); ?></h2>
		<?php echo $wbt_tiles; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</section>
	<?php
endif;

if ( wbt_setting( 'home_posts', 1 ) ) {
	$wbt_latest = new WP_Query(
		array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => 3,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		)
	);
	if ( $wbt_latest->have_posts() ) {
		$wbt_blog_url = wbt_blog_url();
		?>
		<section class="wbt-section" aria-labelledby="wbt-explores-title">
			<div class="wbt-section-head">
				<h2 id="wbt-explores-title" class="wbt-section-title"><?php esc_html_e( 'Latest explores', 'wb-gallery' ); ?></h2>
				<?php if ( $wbt_blog_url ) : ?>
					<a class="wbt-link" href="<?php echo esc_url( $wbt_blog_url ); ?>"><?php esc_html_e( 'Read every report', 'wb-gallery' ); ?></a>
				<?php endif; ?>
			</div>
			<div class="wbt-reports">
				<?php
				while ( $wbt_latest->have_posts() ) {
					$wbt_latest->the_post();
					wbt_report_row( 'h3' );
				}
				wp_reset_postdata();
				?>
			</div>
		</section>
		<?php
	}
}

get_footer();
