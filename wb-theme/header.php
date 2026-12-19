<?php
/**
 * Header.
 */

defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?><?php echo wbt_tint_style(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main"><?php esc_html_e( 'Skip to content', 'wb-gallery' ); ?></a>

<header class="site-header">
	<div class="site-brand">
		<a class="site-title" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
			<?php
			$wbt_logo = wbt_logo_id();
			if ( $wbt_logo ) {
				echo wp_get_attachment_image(
					$wbt_logo,
					'medium',
					false,
					array(
						'class'   => 'site-logo',
						'alt'     => get_bloginfo( 'name' ),
						'loading' => 'eager',
						'sizes'   => '120px',
					)
				);
			} else {
				echo '<span>' . esc_html( get_bloginfo( 'name' ) ) . '</span>';
			}
			?>
		</a>
	</div>

	<button type="button" class="menu-toggle" aria-expanded="false" aria-controls="site-nav">
		<span class="menu-toggle-bars" aria-hidden="true"></span>
		<span class="screen-reader-text"><?php esc_html_e( 'Menu', 'wb-gallery' ); ?></span>
	</button>

	<?php wbt_search_markup(); ?>
	<nav id="site-nav" class="site-nav" aria-label="<?php esc_attr_e( 'Main menu', 'wb-gallery' ); ?>">
		<?php
		wp_nav_menu(
			array(
				'theme_location' => 'primary',
				'container'      => false,
				'menu_class'     => 'menu',
				'depth'          => 2,
				'fallback_cb'    => 'wp_page_menu',
			)
		);
		if ( wbt_setting( 'follow_header', 1 ) ) {
			echo wbt_social_links( 'site-social' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
	</nav>
</header>

<main id="main" class="site-main">
