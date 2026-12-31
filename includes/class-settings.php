<?php
/**
 * CenterShop - General Settings
 * 
 * Handles general plugin-wide settings
 */

if (!defined('ABSPATH')) {
    exit;
}

class CenterShop_Settings {
    
    /**
     * Instance
     * 
     * @var mixed $instance The instance of the class.
     */
    private static $instance = null;
    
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
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_init', array($this, 'handle_flush_rewrites'));
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        // Register settings
        register_setting('centershop_settings', 'centershop_plugin_name', array(
            'type' => 'string',
            'default' => 'CenterShop',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        
        register_setting('centershop_settings', 'centershop_google_maps_api_key', array(
            'type' => 'string',
            'default' => '',
            'sanitize_callback' => 'sanitize_text_field'
        ));
        
        register_setting('centershop_settings', 'centershop_contact_email', array(
            'type' => 'string',
            'default' => '',
            'sanitize_callback' => 'sanitize_email'
        ));

        register_setting('centershop_settings', 'centershop_shop_slug', array(
            'type' => 'string',
            'default' => 'butiksside',
            'sanitize_callback' => 'centershop_sanitize_shop_slug'
        ));

        register_setting('centershop_settings', 'centershop_fb_app_id', array(
            'type' => 'string',
            'default' => '',
            'sanitize_callback' => 'sanitize_text_field'
        ));

        register_setting('centershop_settings', 'centershop_fb_app_secret', array(
            'type' => 'string',
            'default' => '',
            'sanitize_callback' => 'sanitize_text_field'
        ));

        register_setting('centershop_settings', 'centershop_github_token', array(
            'type' => 'string',
            'default' => '',
            'sanitize_callback' => array($this, 'sanitize_github_token'),
            'show_in_rest' => false,
        ));
        
        // Add settings section
        add_settings_section(
            'centershop_general_section',
            __('Generelle indstillinger', 'centershop_txtdomain'),
            array($this, 'render_general_section'),
            'centershop_settings'
        );
        
        // Add settings fields
        add_settings_field(
            'centershop_plugin_name',
            __('Plugin navn', 'centershop_txtdomain'),
            array($this, 'render_plugin_name_field'),
            'centershop_settings',
            'centershop_general_section'
        );
        
        add_settings_field(
            'centershop_contact_email',
            __('Kontakt e-mail', 'centershop_txtdomain'),
            array($this, 'render_contact_email_field'),
            'centershop_settings',
            'centershop_general_section'
        );
        
        add_settings_field(
            'centershop_google_maps_api_key',
            __('Google Maps API nøgle', 'centershop_txtdomain'),
            array($this, 'render_google_maps_field'),
            'centershop_settings',
            'centershop_general_section'
        );

        add_settings_field(
            'centershop_shop_slug',
            __('Permalink-slug', 'centershop_txtdomain'),
            array($this, 'render_shop_slug_field'),
            'centershop_settings',
            'centershop_general_section'
        );

        add_settings_section(
            'centershop_facebook_section',
            __('Facebook', 'centershop_txtdomain'),
            array($this, 'render_facebook_section'),
            'centershop_settings'
        );

        add_settings_field(
            'centershop_fb_app_id',
            __('Facebook App ID', 'centershop_txtdomain'),
            array($this, 'render_facebook_app_id_field'),
            'centershop_settings',
            'centershop_facebook_section'
        );

        add_settings_field(
            'centershop_fb_app_secret',
            __('Facebook App Secret', 'centershop_txtdomain'),
            array($this, 'render_facebook_app_secret_field'),
            'centershop_settings',
            'centershop_facebook_section'
        );

        add_settings_section(
            'centershop_update_section',
            __('Opdater plugin', 'centershop_txtdomain'),
            array($this, 'render_update_section'),
            'centershop_settings'
        );

        add_settings_field(
            'centershop_github_token',
            __('GitHub API-nøgle', 'centershop_txtdomain'),
            array($this, 'render_github_token_field'),
            'centershop_settings',
            'centershop_update_section'
        );
    }

    /**
     * Stored GitHub API key.
     *
     * @return string
     */
    public static function get_github_token() {
        $token = get_option('centershop_github_token', '');

        return is_string($token) ? $token : '';
    }

    /**
     * Keep the stored GitHub API key when the field is left empty.
     *
     * @param mixed $input Raw submitted value.
     * @return string
     */
    public function sanitize_github_token($input) {
        $token = is_string($input) ? sanitize_text_field(trim($input)) : '';

        if ('' === $token) {
            return self::get_github_token();
        }

        return $token;
    }
    
    /**
     * Render general section description
     */
    public function render_general_section() {
        echo '<p>' . esc_html__('Konfigurer generelle indstillinger for CenterShop-pluginet. Hold musen over hjælpeikonet (?) ved hvert felt for en kort forklaring, eller brug hjælpefanen øverst til højre for detaljerede beskrivelser.', 'centershop_txtdomain') . '</p>';
    }

    /**
     * Render plugin name field
     */
    public function render_plugin_name_field() {
        $value = get_option('centershop_plugin_name', 'CenterShop');
        ?>
        <input type="text"
               id="centershop_plugin_name"
               name="centershop_plugin_name"
               value="<?php echo esc_attr($value); ?>"
               class="regular-text"
               aria-describedby="centershop_plugin_name_desc" />
        <span class="dashicons dashicons-editor-help centershop-field-tip"
              title="<?php esc_attr_e('Det navn, der vises i admin-navigationen. Standard er "CenterShop".', 'centershop_txtdomain'); ?>"
              aria-label="<?php esc_attr_e('Hjælp til Plugin navn', 'centershop_txtdomain'); ?>"></span>
        <p class="description" id="centershop_plugin_name_desc">
            <?php esc_html_e('Vises i admin-navigationen. Standard: CenterShop.', 'centershop_txtdomain'); ?>
        </p>
        <?php
    }

    /**
     * Render contact email field
     */
    public function render_contact_email_field() {
        $value = get_option('centershop_contact_email', get_option('admin_email'));
        ?>
        <input type="email"
               id="centershop_contact_email"
               name="centershop_contact_email"
               value="<?php echo esc_attr($value); ?>"
               class="regular-text"
               aria-describedby="centershop_contact_email_desc" />
        <span class="dashicons dashicons-editor-help centershop-field-tip"
              title="<?php esc_attr_e('Den e-mailadresse, der modtager systemnotifikationer fra pluginet.', 'centershop_txtdomain'); ?>"
              aria-label="<?php esc_attr_e('Hjælp til Kontakt e-mail', 'centershop_txtdomain'); ?>"></span>
        <p class="description" id="centershop_contact_email_desc">
            <?php esc_html_e('Modtager systemnotifikationer fra CenterShop. Standard er webstedets administrator-e-mail.', 'centershop_txtdomain'); ?>
        </p>
        <?php
    }

    /**
     * Render Google Maps API key field
     */
    public function render_google_maps_field() {
        $value = get_option('centershop_google_maps_api_key', '');
        ?>
        <input type="password"
               id="centershop_google_maps_api_key"
               name="centershop_google_maps_api_key"
               value="<?php echo esc_attr($value); ?>"
               class="regular-text"
               aria-describedby="centershop_google_maps_desc" />
        <span class="dashicons dashicons-editor-help centershop-field-tip"
              title="<?php esc_attr_e('Kræves for at vise kortfunktioner. Hent en nøgle via Google Cloud Console.', 'centershop_txtdomain'); ?>"
              aria-label="<?php esc_attr_e('Hjælp til Google Maps API nøgle', 'centershop_txtdomain'); ?>"></span>
        <p class="description" id="centershop_google_maps_desc">
            <?php
            printf(
                /* translators: %s: link to Google Cloud Console */
                esc_html__('Nødvendig for kortvisning (valgfrit). Hent en nøgle på %s.', 'centershop_txtdomain'),
                '<a href="https://console.cloud.google.com/" target="_blank" rel="noopener noreferrer">Google Cloud Console</a>'
            );
            ?>
        </p>
        <?php
    }

    /**
     * Render the shop permalink slug field.
     */
    public function render_shop_slug_field() {
        $value = centershop_get_shop_slug();
        $example = trailingslashit( home_url( $value ) ) . 'butiksnavn/';
        ?>
        <input type="text"
               id="centershop_shop_slug"
               name="centershop_shop_slug"
               value="<?php echo esc_attr( $value ); ?>"
               class="regular-text"
               maxlength="100"
               autocapitalize="off"
               spellcheck="false"
               aria-describedby="centershop_shop_slug_desc" />
        <span class="dashicons dashicons-editor-help centershop-field-tip"
              title="<?php esc_attr_e( 'Stien foran butikkens navn i webadressen. Eksempler: butik, butiksside, lokale, store, location.', 'centershop_txtdomain' ); ?>"
              aria-label="<?php esc_attr_e( 'Hjælp til Permalink-slug', 'centershop_txtdomain' ); ?>"></span>
        <p class="description" id="centershop_shop_slug_desc">
            <?php
            printf(
                /* translators: %s: example shop URL */
                esc_html__( 'Sti i butikkens webadresse, fx %s. Brug små bogstaver, tal og bindestreger. Eksempler: butik, butiksside, lokale, store, location.', 'centershop_txtdomain' ),
                '<code>' . esc_html( $example ) . '</code>'
            );
            ?>
        </p>
        <p class="description">
            <?php esc_html_e( 'Gem indstillingerne, når du ændrer sluggen. Permalinks opdateres automatisk bagefter. Brug knappen nedenfor, hvis adresserne stadig ikke virker.', 'centershop_txtdomain' ); ?>
        </p>
        <?php
    }

    /**
     * Render Facebook section description
     */
    public function render_facebook_section() {
        echo '<div class="centershop-fb-settings">';
        echo '<p>' . esc_html__('Bruges til at slå Facebook Page ID op ud fra butikkernes Facebook-adresser. Påkrævet for vanity-URLs som facebook.com/butiksnavn.', 'centershop_txtdomain') . '</p>';
        echo '</div>';
    }

    /**
     * Render Facebook App ID field
     */
    public function render_facebook_app_id_field() {
        $value = get_option('centershop_fb_app_id', '');
        ?>
        <input type="text"
               id="centershop_fb_app_id"
               name="centershop_fb_app_id"
               value="<?php echo esc_attr($value); ?>"
               class="regular-text"
               autocomplete="off"
               aria-describedby="centershop_fb_app_id_desc" />
        <span class="dashicons dashicons-editor-help centershop-field-tip"
              title="<?php esc_attr_e('App ID fra Facebook Developer-appen. Bruges sammen med App Secret til at slå Page ID op.', 'centershop_txtdomain'); ?>"
              aria-label="<?php esc_attr_e('Hjælp til Facebook App ID', 'centershop_txtdomain'); ?>"></span>
        <p class="description" id="centershop_fb_app_id_desc">
            <?php
            printf(
                /* translators: %s: link to Facebook developers */
                esc_html__('Valgfri. Opret en app på %s. URLs der allerede indeholder et numerisk ID virker uden denne nøgle.', 'centershop_txtdomain'),
                '<a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener noreferrer">Facebook Developers</a>'
            );
            ?>
        </p>
        <?php
    }

    /**
     * Flush rewrite rules from the settings page.
     */
    public function handle_flush_rewrites() {
        if ( ! isset( $_POST['centershop_flush_rewrites'] ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Du har ikke adgang til at genopfriske permalinks.', 'centershop_txtdomain' ) );
        }

        check_admin_referer( 'centershop_flush_rewrites', 'centershop_flush_rewrites_nonce' );

        centershop_flush_butiksside_rewrites();

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page'              => 'centershop-settings',
                    'rewrites-flushed'  => '1',
                ),
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    /**
     * Separate form so the flush action is not saved as a setting.
     */
    public function render_flush_rewrites_form() {
        ?>
        <form id="centershop-flush-rewrites" method="post" action="">
            <?php wp_nonce_field( 'centershop_flush_rewrites', 'centershop_flush_rewrites_nonce' ); ?>
            <h2><?php esc_html_e( 'Permalinks', 'centershop_txtdomain' ); ?></h2>
            <p>
                <?php esc_html_e( 'Genindlæs rewrite-reglerne i WordPress, så den gemte slug bruges i butikkernes adresser.', 'centershop_txtdomain' ); ?>
            </p>
            <?php
            submit_button(
                __( 'Genopfrisk permalinks', 'centershop_txtdomain' ),
                'secondary',
                'centershop_flush_rewrites',
                false
            );
            ?>
        </form>
        <?php
    }

    /**
     * Render Facebook App Secret field
     */
    public function render_facebook_app_secret_field() {
        $value = get_option('centershop_fb_app_secret', '');
        ?>
        <input type="password"
               id="centershop_fb_app_secret"
               name="centershop_fb_app_secret"
               value="<?php echo esc_attr($value); ?>"
               class="regular-text"
               autocomplete="off"
               aria-describedby="centershop_fb_app_secret_desc" />
        <span class="dashicons dashicons-editor-help centershop-field-tip"
              title="<?php esc_attr_e('App Secret fra Facebook Developer-appen. Gemmes i WordPress og bruges kun server-side til Graph API.', 'centershop_txtdomain'); ?>"
              aria-label="<?php esc_attr_e('Hjælp til Facebook App Secret', 'centershop_txtdomain'); ?>"></span>
        <p class="description" id="centershop_fb_app_secret_desc">
            <?php esc_html_e('Valgfri. Nødvendig sammen med App ID for at slå vanity-URLs op via Graph API.', 'centershop_txtdomain'); ?>
        </p>
        <?php
    }

    /**
     * Render the GitHub update section description.
     */
    public function render_update_section() {
        echo '<p>' . esc_html__('Pluginet kan hente nye versioner fra GitHub Releases. En API-nøgle er valgfri, fordi repositoryet er offentligt, men den kan hæve GitHubs grænse for forespørgsler.', 'centershop_txtdomain') . '</p>';
        echo '<p>';
        printf(
            /* translators: %s: installed plugin version */
            esc_html__('Installeret version: %s', 'centershop_txtdomain'),
            esc_html(CENTERSHOP_VERSION)
        );
        echo '</p>';
    }

    /**
     * Render the GitHub API key field. The saved key is never shown.
     */
    public function render_github_token_field() {
        $token_saved = '' !== self::get_github_token();
        ?>
        <input type="password"
               id="centershop_github_token"
               name="centershop_github_token"
               value=""
               class="regular-text"
               autocomplete="new-password"
               placeholder="<?php esc_attr_e('Indtast ny nøgle for at opdatere…', 'centershop_txtdomain'); ?>"
               aria-describedby="centershop_github_token_desc" />
        <span class="dashicons dashicons-editor-help centershop-field-tip"
              title="<?php esc_attr_e('Valgfri GitHub personal access token. Bruges kun server-side til at tjekke og hente releases.', 'centershop_txtdomain'); ?>"
              aria-label="<?php esc_attr_e('Hjælp til GitHub API-nøgle', 'centershop_txtdomain'); ?>"></span>
        <p class="description" id="centershop_github_token_desc">
            <?php
            if ($token_saved) {
                esc_html_e('En API-nøgle er gemt. Lad feltet stå tomt for at beholde den. Nøglen vises aldrig i klartekst.', 'centershop_txtdomain');
            } else {
                esc_html_e('Ingen API-nøgle er gemt. Det er valgfrit for det offentlige repository. Nøglen vises aldrig i klartekst.', 'centershop_txtdomain');
            }
            ?>
        </p>
        <?php
    }

    /**
     * Check GitHub for a newer plugin release.
     */
    public function render_update_check_button() {
        if ( ! current_user_can( 'update_plugins' ) ) {
            return;
        }
        ?>
        <div class="centershop-update-actions">
            <h2><?php esc_html_e( 'Tjek for opdatering', 'centershop_txtdomain' ); ?></h2>
            <p><?php esc_html_e( 'Sammenlign den installerede version med seneste GitHub Release.', 'centershop_txtdomain' ); ?></p>
            <button type="button" class="button centershop-github-check">
                <?php esc_html_e( 'Tjek for opdatering', 'centershop_txtdomain' ); ?>
            </button>
        </div>
        <?php
    }
}
