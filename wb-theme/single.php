<?php
/**
 * A blog post (an explore report).
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) {
	the_post();
	$wbt_elementor = wbt_is_elementor( get_the_ID() );
	$wbt_prev      = get_previous_post();
	$wbt_next      = get_next_post();
	?>
	<article <?php post_class( 'wbt-post' ); ?>>
		<div class="wbt-progress" aria-hidden="true"><i></i></div>

		<header class="wbt-post-top<?php echo has_post_thumbnail() ? '' : ' is-plain'; ?>">
			<div class="wbt-post-top-text">
				<?php wbt_breadcrumbs(); ?>
				<?php
				$wbt_cats = get_the_category();
				if ( $wbt_cats ) {
					printf( '<a class="wbt-post-cat" href="%1$s">%2$s</a>', esc_url( get_category_link( $wbt_cats[0] ) ), esc_html( $wbt_cats[0]->name ) );
				}
				?>
				<h1 class="page-title"><?php the_title(); ?></h1>
				<?php if ( has_excerpt() ) : ?>
					<p class="wbt-post-standfirst"><?php echo esc_html( get_the_excerpt() ); ?></p>
				<?php endif; ?>
				<p class="wbt-meta">
					<time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
					<span>
						<?php
						/* translators: %d: minutes */
						echo esc_html( sprintf( _n( '%d minute read', '%d minute read', wbt_reading_time(), 'wb-gallery' ), wbt_reading_time() ) );
						?>
					</span>
					<?php
					// How many photographs the post holds, from its galleries.
					$wbt_photos = array();
					if ( preg_match_all( '/\[wb_gallery\b[^\]]*\bids="([\d,\s]+)"/', (string) get_post_field( 'post_content', get_the_ID() ), $wbt_found ) ) {
						foreach ( $wbt_found[1] as $wbt_list ) {
							$wbt_photos = array_merge( $wbt_photos, wp_parse_id_list( $wbt_list ) );
						}
					}
					$wbt_photos = count( array_unique( $wbt_photos ) );
					if ( $wbt_photos > 1 ) {
						/* translators: %d: number of photographs */
						echo '<span>' . esc_html( sprintf( __( '%d photographs', 'wb-gallery' ), $wbt_photos ) ) . '</span>';
					}
					?>
				</p>
			</div>
			<?php if ( has_post_thumbnail() ) : ?>
				<figure class="wbt-post-top-image">
					<?php
					the_post_thumbnail(
						'large',
						array(
							'sizes'         => '(max-width: 860px) 100vw, 46vw',
							'loading'       => 'eager',
							'fetchpriority' => 'high',
						)
					);
					?>
				</figure>
			<?php endif; ?>
		</header>

		<div class="wbt-wrap wbt-post-wrap">
			<div class="entry-content<?php echo $wbt_elementor ? '' : ' is-prose'; ?>">
				<?php the_content(); ?>
			</div>
			<?php wp_link_pages(); ?>

			<?php
			$wbt_link = get_permalink();
			?>
			<div class="wbt-share" data-url="<?php echo esc_url( $wbt_link ); ?>" data-title="<?php echo esc_attr( get_the_title() ); ?>">
				<span class="wbt-share-word"><?php esc_html_e( 'Share this', 'wb-gallery' ); ?></span>
				<a class="wbt-share-fb" href="<?php echo esc_url( 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $wbt_link ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Share on Facebook', 'wb-gallery' ); ?></a>
				<button type="button" class="wbt-share-more" hidden><?php esc_html_e( 'Share another way', 'wb-gallery' ); ?></button>
				<button type="button" class="wbt-share-copy"><?php esc_html_e( 'Copy link', 'wb-gallery' ); ?></button>
			</div>

			<?php if ( $wbt_prev || $wbt_next ) : ?>
				<nav class="wbt-post-nav" aria-label="<?php esc_attr_e( 'More explores', 'wb-gallery' ); ?>">
					<?php
					foreach ( array( array( $wbt_prev, __( 'Earlier', 'wb-gallery' ) ), array( $wbt_next, __( 'Later', 'wb-gallery' ) ) ) as $wbt_pair ) {
						if ( ! $wbt_pair[0] ) {
							echo '<span></span>';
							continue;
						}
						printf(
							'<a href="%1$s">%2$s<span class="wbt-post-nav-label">%3$s</span><span class="wbt-post-nav-title">%4$s</span></a>',
							esc_url( get_permalink( $wbt_pair[0] ) ),
							get_the_post_thumbnail( $wbt_pair[0], 'medium_large', array( 'loading' => 'lazy', 'alt' => '', 'sizes' => '(max-width: 700px) 100vw, 40vw' ) ),
							esc_html( $wbt_pair[1] ),
							esc_html( get_the_title( $wbt_pair[0] ) )
						);
					}
					?>
				</nav>
			<?php endif; ?>

			<?php
			if ( comments_open() || get_comments_number() ) {
				comments_template();
			}
			?>
		</div>
	</article>
	<?php
}

get_footer();
