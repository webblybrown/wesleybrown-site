<?php
/**
 * Template Name: Contact
 *
 * The contact page: who to write to and why on one side, the form on the other.
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) {
	the_post();
	$wbt_shortcode = trim( (string) wbt_setting( 'contact_shortcode', '' ) );
	$wbt_email     = is_email( wbt_setting( 'contact_email', '' ) ) ? wbt_setting( 'contact_email', '' ) : get_option( 'admin_email' );
	?>
	<article <?php post_class( 'wbt-wrap wbt-contact' ); ?>>
		<div class="wbt-contact-about">
			<?php wbt_breadcrumbs(); ?>
			<h1 class="page-title"><?php the_title(); ?></h1>
			<p class="wbt-lede"><?php echo esc_html( wbt_text( 'contact_intro' ) ); ?></p>

			<dl class="wbt-contact-list">
				<?php if ( wbt_setting( 'contact_show', 0 ) ) : ?>
					<dt><?php esc_html_e( 'Email', 'wb-gallery' ); ?></dt>
					<dd><a href="mailto:<?php echo esc_attr( antispambot( $wbt_email ) ); ?>"><?php echo esc_html( antispambot( $wbt_email ) ); ?></a></dd>
				<?php endif; ?>
				<?php if ( has_nav_menu( 'social' ) || wbt_socials() ) : ?>
					<dt><?php esc_html_e( 'Follow', 'wb-gallery' ); ?></dt>
					<dd>
						<?php
						echo wbt_social_links( 'wbt-inline-list' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						if ( has_nav_menu( 'social' ) ) wp_nav_menu(
							array(
								'theme_location' => 'social',
								'container'      => false,
								'menu_class'     => 'wbt-inline-list',
								'depth'          => 1,
							)
						);
						?>
					</dd>
				<?php endif; ?>
			</dl>
		</div>

		<div class="wbt-contact-form" id="contact-form">
			<?php if ( '' !== $wbt_shortcode ) : ?>
				<?php echo do_shortcode( $wbt_shortcode ); ?>
			<?php else : ?>
				<p class="wbt-notice wbt-notice-ok" data-sent="1" hidden><?php esc_html_e( 'Message sent. Thank you, I will reply as soon as I can.', 'wb-gallery' ); ?></p>
				<p class="wbt-notice wbt-notice-bad" data-sent="0" hidden><?php esc_html_e( 'That did not send. Check your name, email address and message are filled in, then try again.', 'wb-gallery' ); ?></p>
				<form class="wbt-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="wbt_contact" />
					<input type="hidden" name="wbt_t" value="" />
					<p class="wbt-trap" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off" /></label></p>
					<p>
						<label for="wbt-name"><?php esc_html_e( 'Your name', 'wb-gallery' ); ?></label>
						<input type="text" id="wbt-name" name="wbt_name" required autocomplete="name" />
					</p>
					<p>
						<label for="wbt-email"><?php esc_html_e( 'Your email address', 'wb-gallery' ); ?></label>
						<input type="email" id="wbt-email" name="wbt_email" required autocomplete="email" />
					</p>
					<p>
						<label for="wbt-message"><?php esc_html_e( 'Message', 'wb-gallery' ); ?></label>
						<textarea id="wbt-message" name="wbt_message" rows="7" required></textarea>
					</p>
					<p><button type="submit"><?php esc_html_e( 'Send message', 'wb-gallery' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>
	</article>
	<?php
}

get_footer();
