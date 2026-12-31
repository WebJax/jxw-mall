<?php
/**
 * Render callback for the single-shop block
 */

$shop_id = isset($attributes['shopId']) ? intval($attributes['shopId']) : 0;

if ( ! $shop_id && isset( $block ) && $block instanceof WP_Block ) {
    $context_id   = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : 0;
    $context_type = isset( $block->context['postType'] ) ? (string) $block->context['postType'] : '';
    if ( $context_id && ( 'butiksside' === $context_type || 'butiksside' === get_post_type( $context_id ) ) ) {
        $shop_id = $context_id;
    }
}

if ( ! $shop_id && is_singular( 'butiksside' ) ) {
    $shop_id = (int) get_queried_object_id();
}

if (!$shop_id) {
    echo '<p>Ingen butik valgt.</p>';
    return;
}

$shop = get_post($shop_id);

if (!$shop || $shop->post_type !== 'butiksside' || $shop->post_status !== 'publish') {
    echo '<p>Butik ikke fundet.</p>';
    return;
}

// Get meta data
$logo_id = get_post_meta($shop_id, 'allround-cpt_logo_id', true);
$logo_url = $logo_id ? wp_get_attachment_url($logo_id) : '';
$address = get_post_meta($shop_id, 'butik_payed_adress', true);
$postal = get_post_meta($shop_id, 'butik_payed_postal', true);
$city = get_post_meta($shop_id, 'butik_payed_city', true);
$phone = get_post_meta($shop_id, 'butik_payed_phone', true);
$email = get_post_meta($shop_id, 'butik_payed_mail', true);
if ( $email && ! centershop_shop_email_is_public( (int) $shop_id ) ) {
    $email = '';
}
$web = get_post_meta($shop_id, 'butik_payed_web', true);
$fb = get_post_meta($shop_id, 'butik_payed_fb', true);
$insta = get_post_meta($shop_id, 'butik_payed_insta', true);
$shop_url = get_permalink($shop_id);

?>
<div <?php echo get_block_wrapper_attributes(['class' => 'centershop-single-block']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by WordPress. ?>>
    <div class="centershop-item">
        <div class="centershop-layout">
            <?php if ($logo_url): ?>
                <div class="centershop-logo-left">
                    <a href="<?php echo esc_url($shop_url); ?>" title="<?php echo esc_attr(get_the_title($shop_id)); ?>">
                        <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr(get_the_title($shop_id)); ?>">
                    </a>
                </div>
            <?php endif; ?>
            
            <div class="centershop-info-right">
                <h3 class="centershop-title"><?php echo esc_html(get_the_title($shop_id)); ?></h3>
                <?php
                if ( function_exists( 'centershop_get_shop_availability_badge_html' ) ) {
                    echo centershop_get_shop_availability_badge_html( $shop_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                }
                ?>
                
                <?php if ($address): ?>
                    <p class="centershop-address">
                        <?php 
                        echo esc_html($address);
                        if ($postal) echo ', ' . esc_html($postal);
                        if ($city) echo ' ' . esc_html($city);
                        ?>
                    </p>
                <?php endif; ?>

                <?php
                if ( function_exists( 'centershop_shop_entrances_html' ) ) {
                    echo centershop_shop_entrances_html( (int) $shop_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
                }
                ?>
                
                <?php if ($phone): ?>
                    <p class="centershop-phone"><?php echo esc_html($phone); ?></p>
                <?php endif; ?>
                
                <?php if ($email || $web || $fb || $insta): ?>
                    <div class="centershop-icons">
                        <?php if ($email): ?>
                            <a href="mailto:<?php echo esc_attr($email); ?>" class="centershop-icon" aria-label="<?php echo esc_attr( 'Send mail til ' . get_the_title( $shop_id ) ); ?>">
                                <i class="mail-logo" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                        
                        <?php if ($web): ?>
                            <a href="<?php echo esc_url($web); ?>" target="_blank" rel="noopener noreferrer" class="centershop-icon" aria-label="<?php echo esc_attr( 'Hjemmeside for ' . get_the_title( $shop_id ) ); ?>">
                                <i class="www-logo" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                        
                        <?php if ($fb): ?>
                            <a href="<?php echo esc_url($fb); ?>" target="_blank" rel="noopener noreferrer" class="centershop-icon" aria-label="<?php echo esc_attr( 'Facebook for ' . get_the_title( $shop_id ) ); ?>">
                                <i class="fb-logo" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                        
                        <?php if ($insta): ?>
                            <a href="<?php echo esc_url($insta); ?>" target="_blank" rel="noopener noreferrer" class="centershop-icon" aria-label="<?php echo esc_attr( 'Instagram for ' . get_the_title( $shop_id ) ); ?>">
                                <i class="insta-logo" aria-hidden="true"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        $availability = function_exists( 'centershop_get_shop_availability' ) ? centershop_get_shop_availability( $shop_id ) : 'occupied';
        if ( 'occupied' === $availability ) {
            $hours_html = function_exists( 'jxw_render_butik_hours_html' ) ? jxw_render_butik_hours_html( $shop_id ) : '';
            if ( '' === $hours_html ) {
                $legacy_hours = get_post_meta( $shop_id, 'butik_aabentider', true );
                if ( is_string( $legacy_hours ) && '' !== trim( $legacy_hours ) ) {
                    $hours_html = $legacy_hours;
                }
            }
            if ( '' !== $hours_html ) {
                echo '<div class="centershop-hours"><h3>Åbningstider</h3>' . wp_kses_post( $hours_html ) . '</div>';
            }
        }
        ?>
    </div>
</div>
