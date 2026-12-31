<?php
/**
 * Render callback for the shop categories block.
 *
 * @package CenterShop
 */

declare(strict_types=1);

$categories = function_exists( 'centershop_get_shop_filter_categories' )
	? centershop_get_shop_filter_categories()
	: array();

if ( empty( $categories ) ) {
	echo '<p>' . esc_html__( 'Ingen kategorier fundet.', 'centershop_txtdomain' ) . '</p>';
	return;
}
?>
<nav <?php echo get_block_wrapper_attributes( array( 'class' => 'centershop-shop-categories' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by WordPress. ?> aria-label="<?php echo esc_attr__( 'Filtrér butikker efter kategori', 'centershop_txtdomain' ); ?>">
	<ul class="centershop-shop-categories__list">
		<li class="centershop-shop-categories__item">
			<button type="button" class="centershop-shop-categories__box is-active" data-category="" aria-pressed="true">
				<?php echo esc_html__( 'Alle', 'centershop_txtdomain' ); ?>
			</button>
		</li>
		<?php foreach ( $categories as $category ) : ?>
			<li class="centershop-shop-categories__item">
				<button type="button" class="centershop-shop-categories__box" data-category="<?php echo esc_attr( (string) $category->term_id ); ?>" aria-pressed="false">
					<?php echo esc_html( $category->name ); ?>
				</button>
			</li>
		<?php endforeach; ?>
	</ul>
</nav>
