<?php
/**
 * Shop overview: category filter boxes and the shop list.
 *
 * @package CenterShop
 */

declare(strict_types=1);

echo do_blocks( '<!-- wp:centershop/shop-categories /-->' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block render returns escaped HTML.

$butikker = new WP_Query(
	array(
		'post_type'      => array( 'butiksside' ),
		'post_status'    => 'publish',
		'orderby'        => 'title',
		'order'          => 'DESC',
		'posts_per_page' => -1,
	)
);

echo '<ul class="butiksliste">';
while ( $butikker->have_posts() ) {
	global $post;
	$butikker->the_post();

	global $catId;
	$catId = get_cat_id_by_post_id( $post );

	include plugin_dir_path( __FILE__ ) . 'list-butik.php';
}
echo '</ul>';
wp_reset_postdata();

/**
 * First shop category under Butikker, kept for the existing list markup.
 *
 * @param WP_Post|int $post Shop post.
 * @return int|false
 */
function get_cat_id_by_post_id( $post ) {
	$post_id = $post instanceof WP_Post ? (int) $post->ID : (int) $post;
	$catid   = false;
	$cat     = get_the_category( $post_id );
	foreach ( $cat as $category ) {
		if ( (int) $category->category_parent === 27 ) {
			$catid = (int) $category->cat_ID;
		}
	}

	return $catid;
}
