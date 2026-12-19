<?php
/**
 * Blog, categories, other archives and search results.
 */

defined( 'ABSPATH' ) || exit;

get_header();

$wbt_filterable = is_home() || is_category();
?>
<div class="wbt-wrap<?php echo $wbt_filterable ? ' wbt-blog' : ''; ?>"<?php echo $wbt_filterable ? ' id="wbt-blog"' : ''; ?>>
	<header class="page-header">
		<?php wbt_breadcrumbs(); ?>
		<h1 class="page-title">
			<?php
			if ( is_search() ) {
				/* translators: %s: search term */
				printf( esc_html__( 'Search: %s', 'wb-gallery' ), esc_html( get_search_query() ) );
			} elseif ( is_category() || is_tag() || is_tax() ) {
				single_term_title();
			} elseif ( is_archive() ) {
				the_archive_title();
			} elseif ( function_exists( 'wbt_is_all_posts' ) && wbt_is_all_posts() ) {
				esc_html_e( 'Blog', 'wb-gallery' );
			} elseif ( is_home() && ! is_front_page() ) {
				single_post_title();
			} else {
				esc_html_e( 'Explores', 'wb-gallery' );
			}
			?>
		</h1>
		<?php
		if ( ( is_category() || is_tag() || is_tax() ) && term_description() ) {
			echo '<div class="wbt-lede">' . wp_kses_post( term_description() ) . '</div>';
		}
		?>
	</header>

	<?php
	if ( $wbt_filterable ) {
		wbt_blog_filter();
	}

	global $wp_query;
	if ( have_posts() ) {
		wbt_blog_list( $wp_query );
	} else {
		echo '<p>' . esc_html__( 'Nothing matches that. Try a different search, or browse the galleries below.', 'wb-gallery' ) . '</p>';
		get_search_form();
	}
	?>
</div>
<?php
get_footer();
