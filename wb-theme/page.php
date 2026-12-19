<?php
/**
 * Pages. A page with a gallery assigned shows the gallery; any other page
 * shows its own content.
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) {
	the_post();

	$wbt_gallery = wbt_page_gallery();

	if ( $wbt_gallery ) {
		$wbt_ids   = WBG_Galleries::get_images( $wbt_gallery );
		$wbt_intro = trim( (string) get_post_meta( $wbt_gallery, '_wbg_intro', true ) );
		// Words written on the page itself: before the gallery they are the
		// introduction (unless the gallery has its own), after it they follow.
		$wbt_text  = wbt_gallery_page_text( get_post() );
		?>
		<article <?php post_class( 'wbt-gallery-page' ); ?>>
			<header class="wbt-gallery-head">
				<?php wbt_breadcrumbs(); ?>
				<div class="wbt-gallery-head-row">
					<h1 class="wbt-gallery-title"><?php the_title(); ?></h1>
					<p class="wbt-gallery-count">
						<?php
						/* translators: %s: number of photographs */
						echo esc_html( sprintf( _n( '%s photograph', '%s photographs', count( $wbt_ids ), 'wb-gallery' ), number_format_i18n( count( $wbt_ids ) ) ) );
						?>
					</p>
				</div>
				<?php if ( '' !== $wbt_intro ) : ?>
					<div class="wbt-lede"><?php echo wp_kses_post( wpautop( esc_html( $wbt_intro ) ) ); ?></div>
				<?php elseif ( '' !== $wbt_text[0] ) : ?>
					<div class="wbt-lede wbt-lede-long"><?php echo $wbt_text[0]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post in wbt_gallery_page_text ?></div>
				<?php endif; ?>
			</header>

			<?php wbt_gallery_bar( $wbt_gallery ); ?>

			<div class="wbt-gallery-body">
				<?php echo WBG_Galleries::render( $wbt_gallery ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>

			<?php if ( '' !== $wbt_text[1] ) : ?>
				<section class="wbt-wrap wbt-gallery-words entry-content is-prose">
					<?php echo $wbt_text[1]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post in wbt_gallery_page_text ?>
				</section>
			<?php endif; ?>

			<?php
			wbt_gallery_schema( $wbt_gallery );
			$wbt_more = wbt_gallery_tiles( $wbt_gallery );
			if ( '' !== $wbt_more ) :
				?>
				<section class="wbt-section" aria-labelledby="wbt-more-title">
					<h2 id="wbt-more-title" class="wbt-section-title"><?php esc_html_e( 'Keep looking', 'wb-gallery' ); ?></h2>
					<?php echo $wbt_more; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</section>
			<?php endif; ?>
		</article>
		<?php
		continue;
	}

	$wbt_elementor = wbt_is_elementor( get_the_ID() );
	?>
	<article <?php post_class( 'wbt-wrap' ); ?>>
		<header class="page-header">
			<?php wbt_breadcrumbs(); ?>
			<h1 class="page-title"><?php the_title(); ?></h1>
		</header>
		<div class="entry-content<?php echo $wbt_elementor ? '' : ' is-prose'; ?>">
			<?php the_content(); ?>
		</div>
		<?php
		wp_link_pages();
		if ( comments_open() || get_comments_number() ) {
			comments_template();
		}
		?>
	</article>
	<?php
}

get_footer();
