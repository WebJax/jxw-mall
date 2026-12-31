<?php
/**
 * Centralt Admin Menu System for CenterShop
 * 
 * Håndterer hovedmenu og undermenuer for butiksfunktionalitet.
 */

if (!defined('ABSPATH')) {
    exit;
}

class CenterShop_Admin_Menu {
    
    /**
     * Instance
     * 
     * @var mixed $instance The instance of the class.
     */
    private static $instance = null;
    
    /**
     * Menu slug
     */
    const MENU_SLUG = 'centershop';
    
    /**
     * Get instance
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        add_action('admin_menu', array($this, 'register_menus'), 5);
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('current_screen', array($this, 'add_help_tabs'));
    }
    
    /**
     * Register all menus
     */
    public function register_menus() {
        // Hovedmenu
        add_menu_page(
            __('CenterShop', 'centershop_txtdomain'),
            __('CenterShop', 'centershop_txtdomain'),
            'edit_posts',
            self::MENU_SLUG,
            array($this, 'render_dashboard'),
            'dashicons-store',
            26
        );
        
        // Dashboard (samme som hovedmenu)
        add_submenu_page(
            self::MENU_SLUG,
            __('Oversigt', 'centershop_txtdomain'),
            __('Oversigt', 'centershop_txtdomain'),
            'edit_posts',
            self::MENU_SLUG,
            array($this, 'render_dashboard')
        );
        
        // Butikker - link til eksisterende CPT
        add_submenu_page(
            self::MENU_SLUG,
            __('Alle butikker', 'centershop_txtdomain'),
            __('Alle butikker', 'centershop_txtdomain'),
            'edit_posts',
            'edit.php?post_type=butiksside'
        );
        
        // Opret ny butik
        add_submenu_page(
            self::MENU_SLUG,
            __('Opret ny butik', 'centershop_txtdomain'),
            __('Opret ny butik', 'centershop_txtdomain'),
            'edit_posts',
            'post-new.php?post_type=butiksside'
        );
        
        // Kategorier
        add_submenu_page(
            self::MENU_SLUG,
            __('Kategorier', 'centershop_txtdomain'),
            __('Kategorier', 'centershop_txtdomain'),
            'manage_categories',
            'edit-tags.php?taxonomy=category&post_type=butiksside'
        );
        
        // Åbningstider
        add_submenu_page(
            self::MENU_SLUG,
            __('Åbningstider', 'centershop_txtdomain'),
            __('Åbningstider', 'centershop_txtdomain'),
            'manage_options',
            'centershop-opening-hours',
            array($this, 'render_opening_hours_redirect')
        );
        
        // Eksporter E-mails
        add_submenu_page(
            self::MENU_SLUG,
            __('Eksporter butikker', 'centershop_txtdomain'),
            __('Eksporter butikker', 'centershop_txtdomain'),
            'manage_options',
            'centershop-export-emails',
            array($this, 'render_export_emails_redirect')
        );
        
        // Indstillinger
        add_submenu_page(
            self::MENU_SLUG,
            __('Indstillinger', 'centershop_txtdomain'),
            __('Indstillinger', 'centershop_txtdomain'),
            'manage_options',
            self::MENU_SLUG . '-settings',
            array($this, 'render_settings_page')
        );
    }
    
    /**
     * Enqueue admin assets
     * 
     * @param string $hook The hook of the current screen.
     */
    public function enqueue_admin_assets($hook) {
        // Kun load på CenterShop sider
        if (strpos($hook, self::MENU_SLUG) === false) {
            return;
        }
        
        wp_enqueue_style(
            'centershop-admin',
            plugins_url('/css/centershop-admin.css', dirname(__FILE__)),
            array(),
            filemtime(plugin_dir_path(dirname(__FILE__)) . 'css/centershop-admin.css')
        );
        
        wp_enqueue_script(
            'centershop-admin',
            plugins_url('/js/centershop-admin.js', dirname(__FILE__)),
            array('jquery'),
            filemtime(plugin_dir_path(dirname(__FILE__)) . 'js/centershop-admin.js'),
            true
        );

        if ($hook === 'toplevel_page_' . self::MENU_SLUG && class_exists('CenterShop_FloorPlan')) {
            CenterShop_FloorPlan::get_instance()->enqueue_frontend_assets();
            wp_enqueue_style('centershop-floorplan');
            wp_enqueue_script('centershop-floorplan');
        }
        
        wp_localize_script('centershop-admin', 'centershopAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('centershop_admin_nonce'),
            'strings' => array(
                'confirm_delete' => __('Er du sikker?', 'centershop_txtdomain'),
                'saving' => __('Gemmer...', 'centershop_txtdomain'),
                'saved' => __('Gemt!', 'centershop_txtdomain'),
                'error' => __('Der opstod en fejl', 'centershop_txtdomain'),
                'copied' => __('Kopieret.', 'centershop_txtdomain'),
            )
        ));
    }
    
    /**
     * Render dashboard page
     */
    public function render_dashboard() {
        // Admin dashboard
        ?>
        <div class="wrap centershop-dashboard">
            <h1><?php esc_html_e('CenterShop Oversigt', 'centershop_txtdomain'); ?></h1>
            
            <div class="centershop-dashboard-widgets">
                <!-- Statistik kort -->
                <div class="centershop-widget">
                    <h2><?php esc_html_e('Butikker', 'centershop_txtdomain'); ?></h2>
                    <?php
                    $shop_count = wp_count_posts('butiksside');
                    ?>
                    <p class="centershop-stat"><?php echo esc_html( $shop_count->publish ); ?></p>
                    <p><?php esc_html_e('aktive butikker', 'centershop_txtdomain'); ?></p>
                    <a href="<?php echo esc_url( admin_url('edit.php?post_type=butiksside') ); ?>" class="button">
                        <?php esc_html_e('Se alle', 'centershop_txtdomain'); ?>
                    </a>
                </div>
                
            </div>

            <div class="centershop-dashboard-main">
                <section class="centershop-card centershop-shop-overview">
                    <h2><?php esc_html_e('Butikker efter kategori', 'centershop_txtdomain'); ?></h2>
                    <?php $this->render_shops_by_category(); ?>
                </section>

                <div class="centershop-dashboard-side">
                    <section class="centershop-card centershop-dashboard-floorplan">
                        <h2><?php esc_html_e('Grundplan', 'centershop_txtdomain'); ?></h2>
                        <?php
                        if (shortcode_exists('centershop_floorplan')) {
                            echo do_shortcode('[centershop_floorplan show_search="yes" height="480px"]'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode returns escaped HTML/SVG.
                        }
                        if (current_user_can('manage_options')) {
                            echo '<p class="centershop-floorplan-edit"><a class="button" href="' . esc_url(admin_url('admin.php?page=centershop-floorplan')) . '">' . esc_html__('Rediger grundplan', 'centershop_txtdomain') . '</a></p>';
                        }
                        ?>
                    </section>

                    <section class="centershop-card centershop-recent-activity">
                        <h2><?php esc_html_e('Seneste aktivitet', 'centershop_txtdomain'); ?></h2>
                        <?php $this->render_recent_activity(); ?>
                    </section>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Logo grid of published shops, grouped by the categories under Butikker.
     */
    private function render_shops_by_category() {
        $shops = get_posts(array(
            'post_type' => 'butiksside',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC',
        ));

        if (empty($shops)) {
            echo '<p>' . esc_html__('Ingen butikker endnu.', 'centershop_txtdomain') . '</p>';
            return;
        }

        $parent = get_term_by('slug', 'butikker', 'category');
        $parent_id = ($parent && !is_wp_error($parent)) ? (int) $parent->term_id : 27;
        $categories = get_terms(array(
            'taxonomy' => 'category',
            'child_of' => $parent_id,
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC',
        ));

        $groups = array();
        if (!is_wp_error($categories)) {
            foreach ($categories as $category) {
                $groups[$category->term_id] = array(
                    'name' => $category->name,
                    'shops' => array(),
                );
            }
        }

        $other = array();
        foreach ($shops as $shop) {
            $terms = get_the_terms($shop, 'category');
            $placed = false;
            if ($terms && !is_wp_error($terms)) {
                foreach ($terms as $term) {
                    if (isset($groups[$term->term_id])) {
                        $groups[$term->term_id]['shops'][] = $shop;
                        $placed = true;
                    }
                }
            }
            if (!$placed) {
                $other[] = $shop;
            }
        }

        echo '<div class="centershop-shop-groups">';
        foreach ($groups as $group) {
            if (empty($group['shops'])) {
                continue;
            }
            $this->render_shop_logo_group($group['name'], $group['shops']);
        }
        if (!empty($other)) {
            $this->render_shop_logo_group(__('Øvrige', 'centershop_txtdomain'), $other);
        }
        echo '</div>';
    }

    /**
     * One category heading and its shop logos.
     *
     * @param string    $name  Category label.
     * @param WP_Post[] $shops Shops in the category.
     */
    private function render_shop_logo_group($name, array $shops) {
        echo '<div class="centershop-shop-group">';
        echo '<h3>' . esc_html($name) . ' <span class="centershop-shop-count">' . esc_html((string) count($shops)) . '</span></h3>';
        echo '<ul class="centershop-logo-grid">';
        foreach ($shops as $shop) {
            $title = get_the_title($shop);
            $link = get_edit_post_link($shop->ID, 'raw');
            if (!$link) {
                $link = get_permalink($shop);
            }
            $logo_id = (int) get_post_meta($shop->ID, 'allround-cpt_logo_id', true);

            echo '<li>';
            echo '<a class="centershop-logo-card" href="' . esc_url($link) . '">';
            if ($logo_id && wp_get_attachment_image_url($logo_id, 'medium')) {
                echo wp_get_attachment_image($logo_id, 'medium', false, array(
                    'class' => 'centershop-shop-logo',
                    'alt' => $title,
                ));
            } else {
                echo '<span class="centershop-logo-fallback">' . esc_html($title) . '</span>';
            }
            echo '</a>';
            echo '</li>';
        }
        echo '</ul>';
        echo '</div>';
    }

    /**
     * Render recent activity
     */
    private function render_recent_activity() {
        $activities = array();
        
        // Seneste butikker
        $recent_shops = get_posts(array(
            'post_type' => 'butiksside',
            'posts_per_page' => 3,
            'orderby' => 'modified',
            'order' => 'DESC'
        ));
        
        foreach ($recent_shops as $shop) {
            $link = get_edit_post_link($shop->ID, 'raw');
            if (!$link) {
                $link = get_permalink($shop);
            }
            $shop_link = '<a href="' . esc_url($link) . '">' . esc_html(get_the_title($shop)) . '</a>';
            $activities[] = array(
                'time' => strtotime($shop->post_modified),
                'type' => 'shop',
                'text' => sprintf(__('Butik "%s" blev opdateret', 'centershop_txtdomain'), $shop_link),
            );
        }
        
        // Sorter efter tid
        usort($activities, function($a, $b) {
            return $b['time'] - $a['time'];
        });
        
        if (empty($activities)) {
            echo '<p>' . esc_html__('Ingen nylig aktivitet', 'centershop_txtdomain') . '</p>';
            return;
        }
        
        echo '<ul class="centershop-activity-list">';
        foreach (array_slice($activities, 0, 10) as $activity) {
            printf(
                '<li><span class="activity-type activity-%s"></span> <span class="activity-text">%s</span> <span class="activity-time">%s</span></li>',
                esc_attr($activity['type']),
                wp_kses_post($activity['text']),
                esc_html( human_time_diff($activity['time']) . ' ' . __('siden', 'centershop_txtdomain') )
            );
        }
        echo '</ul>';
    }
    
    /**
     * Add contextual help tabs to CenterShop admin pages.
     * 
     * @param WP_Screen $screen The current screen object.
     */
    public function add_help_tabs($screen) {
        if (strpos($screen->id, self::MENU_SLUG) === false) {
            return;
        }

        // --- Settings page ---
        if ($screen->id === 'centershop_page_' . self::MENU_SLUG . '-settings') {
            $screen->add_help_tab(array(
                'id'      => 'centershop_settings_overview',
                'title'   => __('Oversigt', 'centershop_txtdomain'),
                'content' =>
                    '<p>' . __('På denne side konfigurerer du de overordnede indstillinger for CenterShop-pluginet.', 'centershop_txtdomain') . '</p>' .
                    '<p>' . __('Klik på "Gem indstillinger" for at gemme ændringerne.', 'centershop_txtdomain') . '</p>',
            ));

            $screen->add_help_tab(array(
                'id'      => 'centershop_settings_fields',
                'title'   => __('Feltbeskrivelser', 'centershop_txtdomain'),
                'content' =>
                    '<p><strong>' . __('Plugin navn', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Det navn, der vises i admin-navigationen. Standard er "CenterShop".', 'centershop_txtdomain') . '</p>' .
                    '<p><strong>' . __('Kontakt e-mail', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Den e-mailadresse, der modtager systemnotifikationer fra pluginet.', 'centershop_txtdomain') . '</p>' .
                    '<p><strong>' . __('Google Maps API nøgle', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Kræves for at vise centrets kort. Hent en nøgle via Google Cloud Console.', 'centershop_txtdomain') . '</p>' .
                    '<p><strong>' . __('Permalink-slug', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Stien foran butikkens navn i webadressen, fx butik, butiksside eller store. Gem ændringen, og brug "Genopfrisk permalinks", hvis de nye adresser ikke virker med det samme.', 'centershop_txtdomain') . '</p>' .
                    '<p><strong>' . __('Facebook App ID / Secret', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Valgfrit. Bruges til at slå Facebook Page ID op fra vanity-URLs som facebook.com/butiksnavn.', 'centershop_txtdomain') . '</p>' .
                    '<p><strong>' . __('GitHub API-nøgle', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Valgfri. Bruges til at tjekke og hente plugin-opdateringer fra GitHub Releases.', 'centershop_txtdomain') . '</p>',
            ));

            $screen->set_help_sidebar(
                '<p><strong>' . __('Nyttige links', 'centershop_txtdomain') . '</strong></p>' .
                '<p><a href="https://console.cloud.google.com/" target="_blank">' . __('Google Cloud Console', 'centershop_txtdomain') . '</a></p>' .
                '<p><a href="https://developers.facebook.com/apps/" target="_blank">' . __('Facebook Developers', 'centershop_txtdomain') . '</a></p>' .
                '<p><a href="https://github.com/WebJax/jxw-mall/releases" target="_blank">' . __('GitHub Releases', 'centershop_txtdomain') . '</a></p>'
            );
        }

        // --- Opening hours page ---
        if ($screen->id === 'centershop_page_centershop-opening-hours') {
            $screen->add_help_tab(array(
                'id'      => 'centershop_hours_overview',
                'title'   => __('Om åbningstider', 'centershop_txtdomain'),
                'content' =>
                    '<p>' . __('Her angiver du centrets generelle åbningstider for alle ugens dage samt helligdage.', 'centershop_txtdomain') . '</p>' .
                    '<p>' . __('Individuelle butikker kan vælge at arve disse tider eller angive egne åbningstider.', 'centershop_txtdomain') . '</p>',
            ));

            $screen->add_help_tab(array(
                'id'      => 'centershop_hours_howto',
                'title'   => __('Brug af formularen', 'centershop_txtdomain'),
                'content' =>
                    '<p><strong>' . __('Åbner / Lukker', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Angiv tidspunktet i formatet TT:MM, f.eks. 10:00 og 18:00.', 'centershop_txtdomain') . '</p>' .
                    '<p><strong>' . __('Helt lukket', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Afkryds dette felt, hvis centret er lukket hele dagen.', 'centershop_txtdomain') . '</p>' .
                    '<p><strong>' . __('Ekstra tekst', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Valgfri besked der vises under åbningstiderne, f.eks. ved ændrede tider i ferier.', 'centershop_txtdomain') . '</p>' .
                    '<p><strong>' . __('Ekstra datoer', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Enkeltstående datoer med ændrede åbningstider. De overskriver den almindelige ugedag på den valgte dato.', 'centershop_txtdomain') . '</p>' .
                    '<p><strong>' . __('Helligdage', 'centershop_txtdomain') . '</strong> &ndash; ' .
                    __('Åbningstider for de danske helligdage beregnes automatisk for indeværende år.', 'centershop_txtdomain') . '</p>',
            ));
        }
    }

    /**
     * Render settings page
     */
    public function render_settings_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('CenterShop Indstillinger', 'centershop_txtdomain'); ?></h1>
            <?php
            if ( isset( $_GET['rewrites-flushed'] ) && '1' === $_GET['rewrites-flushed'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin notice after redirect.
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Permalinks er genopfrisket.', 'centershop_txtdomain' ) . '</p></div>';
            }
            settings_errors();
            ?>
            <form method="post" action="options.php">
                <?php
                settings_fields('centershop_settings');
                do_settings_sections('centershop_settings');
                submit_button(__('Gem indstillinger', 'centershop_txtdomain'));
                ?>
            </form>
            <?php CenterShop_Settings::get_instance()->render_flush_rewrites_form(); ?>
            <?php CenterShop_Settings::get_instance()->render_update_check_button(); ?>
        </div>
        <?php
    }
    
    /**
     * Render opening hours redirect
     */
    public function render_opening_hours_redirect() {
        // Call the existing function from functions-shopping-hours.php
        if (class_exists('CenterShop_Shopping_Hours')) {
            $shopping_hours = new CenterShop_Shopping_Hours();
            $shopping_hours->shoppinghours_setup_settings_page();
        }
    }
    
    /**
     * Render export emails redirect
     */
    public function render_export_emails_redirect() {
        // Call the existing function from jxw-mall.php
        if (function_exists('centershop_export_emails_page')) {
            centershop_export_emails_page();
        }
    }
}
