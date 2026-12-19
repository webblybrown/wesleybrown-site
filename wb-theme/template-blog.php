<?php
/**
 * Template Name: Blog (all posts)
 *
 * Every post, whatever its category, with the category filter above.
 */

defined( 'ABSPATH' ) || exit;

get_header();

$wbt_posts = new WP_Query(
	array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'paged'               => max( 1, (int) get_query_var( 'paged' ) ),
		'ignore_sticky_posts' => false,
	)
);
?>
<div class="wbt-wrap wbt-blog" id="wbt-blog">
	<header class="page-header">
		<?php wbt_breadcrumbs(); ?>
		<h1 class="page-title"><?php echo esc_html( get_the_title( get_queried_object_id() ) ); ?></h1>
	</header>

	<?php
	wbt_blog_filter();
	wbt_blog_list( $wbt_posts );
	?>
</div>
<?php
get_footer();
