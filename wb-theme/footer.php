<?php
/**
 * Footer.
 */

defined( 'ABSPATH' ) || exit;

$wbt_recent  = get_posts(
	array(
		'post_type'           => 'post',
		'posts_per_page'      => 4,
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	)
);
$wbt_contact = wbt_contact_url();
$wbt_logo    = wbt_logo_id();
?>
</main>

<footer class="site-footer">
	<?php echo wbt_follow_band(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

	<?php if ( $wbt_contact && ! wbt_is_contact_page() ) : ?>
		<div class="wbt-footer-cta">
			<p><?php echo esc_html( wbt_text( 'footer_cta' ) ); ?></p>
			<a class="wbt-button" href="<?php echo esc_url( $wbt_contact ); ?>"><?php esc_html_e( 'Get in touch', 'wb-gallery' ); ?></a>
		</div>
	<?php endif; ?>

	<?php echo wbt_footer_strip(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

	<div class="wbt-footer-main">
		<div class="wbt-footer-brand">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
				<?php
				if ( $wbt_logo ) {
					echo wp_get_attachment_image( $wbt_logo, 'medium', false, array( 'class' => 'site-logo', 'alt' => get_bloginfo( 'name' ), 'loading' => 'lazy', 'sizes' => '120px' ) );
				} else {
					echo '<span class="site-title">' . esc_html( get_bloginfo( 'name' ) ) . '</span>';
				}
				?>
			</a>
			<p class="wbt-statement"><?php echo esc_html( wbt_text( 'footer_statement' ) ); ?></p>
		</div>

		<?php if ( wbt_galleries() ) : ?>
			<nav aria-label="<?php esc_attr_e( 'Galleries', 'wb-gallery' ); ?>">
				<h2><?php esc_html_e( 'Galleries', 'wb-gallery' ); ?></h2>
				<ul>
					<?php foreach ( wbt_galleries() as $wbt_gallery ) : ?>
						<li><a href="<?php echo esc_url( $wbt_gallery['url'] ); ?>"><?php echo esc_html( $wbt_gallery['title'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</nav>
		<?php endif; ?>

		<?php if ( $wbt_recent ) : ?>
			<nav aria-label="<?php esc_attr_e( 'Latest explores', 'wb-gallery' ); ?>">
				<h2><?php esc_html_e( 'Latest explores', 'wb-gallery' ); ?></h2>
				<ul>
					<?php foreach ( $wbt_recent as $wbt_post ) : ?>
						<li><a href="<?php echo esc_url( get_permalink( $wbt_post ) ); ?>"><?php echo esc_html( get_the_title( $wbt_post ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</nav>
		<?php endif; ?>

		<?php if ( has_nav_menu( 'social' ) || $wbt_contact || wbt_socials() ) : ?>
			<nav aria-label="<?php esc_attr_e( 'Follow and contact', 'wb-gallery' ); ?>">
				<h2><?php esc_html_e( 'Follow', 'wb-gallery' ); ?></h2>
				<?php
				echo wbt_social_links( 'wbt-footer-social' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				if ( has_nav_menu( 'social' ) ) {
					wp_nav_menu(
						array(
							'theme_location' => 'social',
							'container'      => false,
							'menu_class'     => '',
							'depth'          => 1,
						)
					);
				}
				?>
				<?php if ( $wbt_contact ) : ?>
					<ul><li><a href="<?php echo esc_url( $wbt_contact ); ?>"><?php esc_html_e( 'Contact', 'wb-gallery' ); ?></a></li></ul>
				<?php endif; ?>
			</nav>
		<?php endif; ?>
	</div>

	<p class="wbt-legal">
		<?php echo esc_html( wbt_text( 'footer_text' ) ); ?>
		<?php if ( get_privacy_policy_url() ) : ?>
			<a href="<?php echo esc_url( get_privacy_policy_url() ); ?>"><?php esc_html_e( 'Privacy', 'wb-gallery' ); ?></a>
		<?php endif; ?>
	</p>
</footer>

<?php wp_footer(); ?>
</body>
</html>
