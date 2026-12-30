<?php
  $catId = 0;
  $category_ids = array();
  $cat = get_the_category($post->ID);
  foreach ($cat as $category) {
    $category_ids[] = (int) $category->cat_ID;
    if ($category->category_parent == 27) {
      $catId = $category->cat_ID;
    }
  }
?>

<li class="butik-paa-liste" data-shopcat="<?php echo esc_attr( $catId ); ?>" data-categories="<?php echo esc_attr( implode( ' ', $category_ids ) ); ?>">
  <div class="butik-info-venstre">
    <a href="<?php the_permalink(); ?>" title="<?php the_title_attribute(); ?>"  class="link-butikbillede testclass">
  		<img src="<?php echo esc_url( wp_get_attachment_url( get_post_meta( $post->ID, 'allround-cpt_logo_id', true ) ) ); ?>" class="listbutiklogo"/>
    </a>
    <?php include plugin_dir_path( __FILE__ ) . 'vis-butikinfo.php'; ?>      
  </div>
  <div class="butik-info-hojre">
    <?php include plugin_dir_path( __FILE__ ) . 'vis-aabningstider.php'; ?>    
  </div>
</li>
