<?php
/**
 * Connect Posts (News) with Shops
 * Allows posts to be associated with one or more shops
 * and displays shop pills in the post meta area
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Add meta box to posts for selecting associated shops
 */
function jxw_add_shop_connection_meta_box() {
    add_meta_box(
        'jxw_post_shops',
        'Tilknyttede Butikker',
        'jxw_render_shop_connection_meta_box',
        'post',
        'side',
        'default'
    );
}
add_action('add_meta_boxes', 'jxw_add_shop_connection_meta_box');

/**
 * Render the meta box content
 * 
 * @param object $post The post object
 * @return void
 */
function jxw_render_shop_connection_meta_box($post) {
    // Add nonce for security
    wp_nonce_field('jxw_shop_connection_nonce', 'jxw_shop_connection_nonce');
    
    // Get current selected shops
    $selected_shops = get_post_meta($post->ID, '_jxw_connected_shops', true);
    if (!is_array($selected_shops)) {
        $selected_shops = array();
    }
    
    // Get all shops
    $shops = get_posts(array(
        'post_type' => 'butiksside',
        'posts_per_page' => -1,
        'orderby' => 'title',
        'order' => 'ASC',
        'post_status' => 'publish'
    ));
    
    if (empty($shops)) {
        echo '<p>Ingen butikker fundet.</p>';
        return;
    }
    
    echo '<p>Vælg en eller flere butikker der er relateret til denne nyhed:</p>';
    echo '<div style="max-height: 300px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; background: #fff;">';
    
    foreach ($shops as $shop) {
        $checked = in_array($shop->ID, $selected_shops) ? 'checked="checked"' : '';
        echo '<label style="display: block; margin-bottom: 8px;">';
        echo '<input type="checkbox" name="jxw_connected_shops[]" value="' . esc_attr($shop->ID) . '" ' . $checked . '> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $checked is a fixed checked attribute.
        echo esc_html($shop->post_title);
        echo '</label>';
    }
    
    echo '</div>';
}

/**
 * Save the shop connections when post is saved
 * 
 * @param int $post_id The post ID
 * @return void
 */
function jxw_save_shop_connections($post_id) {
    // Security checks
    if (!isset($_POST['jxw_shop_connection_nonce'])) {
        return;
    }
    
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['jxw_shop_connection_nonce'])), 'jxw_shop_connection_nonce')) {
        return;
    }
    
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    
    // Save selected shops
    if (isset($_POST['jxw_connected_shops']) && is_array($_POST['jxw_connected_shops'])) {
        $shop_ids = array_map('intval', $_POST['jxw_connected_shops']);
        update_post_meta($post_id, '_jxw_connected_shops', $shop_ids);
    } else {
        delete_post_meta($post_id, '_jxw_connected_shops');
    }
}
add_action('save_post_post', 'jxw_save_shop_connections');

/**
 * Display connected shops as pills in post content or meta
 */
function jxw_display_connected_shops($post_id = null) {
    if (!$post_id) {
        $post_id = get_the_ID();
    }
    
    $connected_shops = get_post_meta($post_id, '_jxw_connected_shops', true);
    
    if (empty($connected_shops) || !is_array($connected_shops)) {
        return '';
    }
    
    $output = '<div class="jxw-connected-shops">';
    
    foreach ($connected_shops as $shop_id) {
        $shop = get_post($shop_id);
        if ($shop && $shop->post_status === 'publish') {
            $logo_url = wp_get_attachment_url(get_post_meta($shop_id, 'allround-cpt_logo_id', true)); 
            $shop_url = get_permalink($shop_id);
            $output .= '<a href="' . esc_url($shop_url) . '" class="jxw-shop-pill">';
            if ($logo_url) {
                $output .= '<img src="' . esc_url($logo_url) . '" alt="' . esc_attr($shop->post_title) . '">';
            }
            $output .= esc_html($shop->post_title);
            $output .= '</a>';
        }
    }
    
    $output .= '</div>';
    
    return $output;
}

/**
 * Automatically add connected shops to post content
 * (hooked to the_content filter)
 * 
 * @param string $content The post content
 * @return string The modified content
 */
function jxw_add_shops_to_content($content) {
    // Only on single post pages
    if (!is_singular('post')) {
        return $content;
    }
    
    $shops = jxw_display_connected_shops();
    
    if (!empty($shops)) {
        // Add shops before the content
        $content = $shops . $content;
    }
    
    return $content;
}
add_filter('the_content', 'jxw_add_shops_to_content', 10);

/**
 * Shortcode to display connected shops
 * Usage: [connected_shops]
 * 
 * @param array $atts The shortcode attributes
 * @return string The connected shops
 */
function jxw_connected_shops_shortcode($atts) {
    $atts = shortcode_atts(array(
        'post_id' => get_the_ID()
    ), $atts);
    
    return jxw_display_connected_shops($atts['post_id']);
}
add_shortcode('connected_shops', 'jxw_connected_shops_shortcode');

/**
 * Enqueue styles for the shop pills
 * 
 * @return void
 */
function jxw_enqueue_shop_pills_styles() {
    if (is_singular('post')) {
        wp_enqueue_style(
            'jxw-shop-pills',
            CENTERSHOP_PLUGIN_URL . 'css/shop-pills.css',
            array(),
            filemtime(plugin_dir_path(__FILE__) . '../css/shop-pills.css')
        );
    }
}
add_action('wp_enqueue_scripts', 'jxw_enqueue_shop_pills_styles');

/**
 * Get posts connected to a specific shop
 * Useful for displaying on shop pages
 * 
 * @param int $shop_id The shop ID
 * @return array The posts
 */
function jxw_get_posts_for_shop($shop_id) {
    global $wpdb;
    $shop_id = absint( $shop_id );

    try {
        $query = $wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} 
            WHERE meta_key = '_jxw_connected_shops' 
            AND meta_value LIKE %s",
            '%"' . $shop_id . '"%'
        );
    } catch (Throwable $exception) {
        return array();
    }

    $post_ids = jxw_get_col_with_retry($wpdb, $query);

    if (is_wp_error($post_ids)) {
        return array();
    }
    
    if (empty($post_ids)) {
        return array();
    }
    
    return get_posts(array(
        'post_type' => 'post',
        'post__in' => $post_ids,
        'posts_per_page' => -1,
        'orderby' => 'date',
        'order' => 'DESC'
    ));
}

/**
 * Detect if a DB error is likely transient.
 * 
 * @param string $error_message The error message
 * @return bool True if the error is transient, false otherwise
 */
function jxw_is_transient_db_error($error_message) {
    if (!is_string($error_message) || $error_message === '') {
        return false;
    }

    return (bool) preg_match('/timeout|timed out|gone away|lost connection|deadlock|lock wait timeout/i', $error_message);
}

/**
 * Execute get_col with retries for transient DB errors.
 * 
 * @param object $wpdb The WordPress database object
 * @param string $query The query to execute
 * @param int $max_attempts The maximum number of attempts
 * @param int $retry_delay_us The delay between attempts in microseconds
 * @return array The result
 */
function jxw_get_col_with_retry($wpdb, $query, $max_attempts = 3, $retry_delay_us = 200000) {
    $last_error = '';

    for ($attempt = 1; $attempt <= $max_attempts; $attempt++) {
        try {
            $result = $wpdb->get_col($query); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- query is prepared by the caller.
            $last_error = (string) $wpdb->last_error;

            if ($last_error === '') {
                return $result;
            }

            if (!jxw_is_transient_db_error($last_error) || $attempt === $max_attempts) {
                break;
            }
        } catch (Throwable $exception) {
            $last_error = $exception->getMessage();

            if (!jxw_is_transient_db_error($last_error) || $attempt === $max_attempts) {
                break;
            }
        }

        usleep($retry_delay_us);
    }

    return new WP_Error('jxw_db_query_failed', __('Kunne ikke hente relaterede indlæg lige nu.', 'centershop_txtdomain'));
}

/**
 * Display related posts on shop single page
 * 
 * @param int $shop_id The shop ID
 * @return string The related posts
 */
function jxw_display_shop_related_posts($shop_id = null) {
    if (!$shop_id) {
        $shop_id = get_the_ID();
    }
    
    $posts = jxw_get_posts_for_shop($shop_id);
    
    if (empty($posts)) {
        return '';
    }
    
    $output = '<div class="jxw-shop-related-posts">';
    $output .= '<h3>' . sprintf( esc_html__( 'Nyheder fra %s', 'centershop_txtdomain' ), esc_html( get_the_title( $shop_id ) ) ) . '</h3>';
    $output .= '<ul>';
    
    foreach ($posts as $post) {
        $output .= '<li>';
        $output .= '<a href="' . esc_url( get_permalink( $post->ID ) ) . '">' . esc_html($post->post_title) . '</a>';
        $output .= ' - ' . esc_html( get_the_date('d. F Y', $post->ID) );
        $output .= '</li>';
    }
    
    $output .= '</ul>';
    $output .= '</div>';
    
    return $output;
}

/**
 * Shortcode to display related posts on shop page
 * Usage: [shop_related_posts]
 * 
 * @param array $atts The shortcode attributes
 * @return string The related posts
 */
function jxw_shop_related_posts_shortcode($atts) {
    $atts = shortcode_atts(array(
        'shop_id' => get_the_ID()
    ), $atts);
    
    return jxw_display_shop_related_posts($atts['shop_id']);
}
add_shortcode('shop_related_posts', 'jxw_shop_related_posts_shortcode');
