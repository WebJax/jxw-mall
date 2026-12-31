<?php
/**
 * Update JXW Mall from GitHub Releases.
 *
 * @package Centershop
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets WordPress update this plugin from GitHub Releases.
 *
 * Checks happen when an admin clicks "Tjek for opdatering" on the Plugins
 * screen or on CenterShop → Indstillinger. The result is cached and injected
 * into WordPress' update list so the normal upgrade screen can download the
 * release zip.
 *
 * The repository is public. An optional GitHub API key can be saved under
 * Indstillinger to raise the rate limit or to read a private repository.
 * The key is sent to api.github.com and to this repository's release downloads.
 */
class CenterShop_GitHub_Updater {

	/**
	 * Transient that stores the latest release payload.
	 *
	 * @var string
	 */
	const TRANSIENT_KEY = 'centershop_github_release';

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const ENDPOINT_NAMESPACE = 'centershop/v1';

	/**
	 * REST route.
	 *
	 * @var string
	 */
	const ENDPOINT_ROUTE = '/github-release';

	/**
	 * Admin-post action for the update check.
	 *
	 * @var string
	 */
	const ADMIN_ACTION = 'centershop_github_check';

	/**
	 * GitHub owner/repo.
	 *
	 * @var string
	 */
	const GITHUB_REPO = 'WebJax/jxw-mall';

	/**
	 * Plugin basename, e.g. jxw-mall/jxw-mall.php.
	 *
	 * @var string
	 */
	private $plugin_basename;

	/**
	 * Plugin folder name.
	 *
	 * @var string
	 */
	private $plugin_folder;

	/**
	 * Last GitHub HTTP status from the release lookup.
	 *
	 * @var int
	 */
	private $last_github_status = 0;

	/**
	 * Store plugin identifiers used by update hooks.
	 *
	 * @param string $plugin_file Main plugin file.
	 */
	public function __construct( $plugin_file ) {
		$this->plugin_basename = plugin_basename( $plugin_file );
		$this->plugin_folder   = dirname( $this->plugin_basename );
	}

	/**
	 * Wire update hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'plugin_action_links_' . $this->plugin_basename, array( $this, 'add_action_link' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_' . self::ADMIN_ACTION, array( $this, 'handle_admin_check' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_popup_info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_source_folder' ), 10, 4 );
		add_filter( 'http_request_args', array( $this, 'authenticate_github_download' ), 10, 2 );
	}

	/**
	 * Register the REST check route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::ENDPOINT_NAMESPACE,
			self::ENDPOINT_ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'check_for_update' ),
				'permission_callback' => array( $this, 'check_permissions' ),
			)
		);
	}

	/**
	 * REST permission check.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function check_permissions( $request ) {
		unset( $request );

		if ( ! current_user_can( 'update_plugins' ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'Du har ikke tilladelse til at opdatere plugins.', 'centershop_txtdomain' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Add a Plugins-screen check link.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function add_action_link( $links ) {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return $links;
		}

		$links['centershop_github_check'] = sprintf(
			'<a href="#" class="centershop-github-check">%s</a>',
			esc_html__( 'Tjek for opdatering', 'centershop_txtdomain' )
		);

		return $links;
	}

	/**
	 * Script for the Plugins screen and the settings page.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		$on_plugins  = ( 'plugins.php' === $hook );
		$on_settings = ( 'centershop_page_centershop-settings' === $hook );

		if ( ( ! $on_plugins && ! $on_settings ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		$script_path = CENTERSHOP_PLUGIN_DIR . 'js/github-updater.js';
		$version     = file_exists( $script_path ) ? (string) filemtime( $script_path ) : CENTERSHOP_VERSION;

		wp_enqueue_script(
			'centershop-github-updater',
			CENTERSHOP_PLUGIN_URL . 'js/github-updater.js',
			array(),
			$version,
			true
		);

		wp_localize_script(
			'centershop-github-updater',
			'centershopGitHubUpdater',
			array(
				'ajaxUrl'  => admin_url( 'admin-post.php' ),
				'action'   => self::ADMIN_ACTION,
				'nonce'    => wp_create_nonce( self::ADMIN_ACTION ),
				'checking' => __( 'Tjekker…', 'centershop_txtdomain' ),
				'error'    => __( 'Der opstod en fejl under tjek af opdatering.', 'centershop_txtdomain' ),
				/* translators: %old%: installed plugin version. */
				'upToDate' => __( 'Du har den nyeste version (%old%).', 'centershop_txtdomain' ),
				/* translators: 1: %new% available version, 2: %old% installed version. */
				'confirm'  => __( 'Version %new% er tilgængelig (du har %old%). Vil du opdatere nu?', 'centershop_txtdomain' ),
			)
		);
	}

	/**
	 * Plugins screen and settings check. Uses the wp-admin auth cookie.
	 *
	 * @return void
	 */
	public function handle_admin_check() {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';

		if ( ! current_user_can( 'update_plugins' ) || ! wp_verify_nonce( $nonce, self::ADMIN_ACTION ) ) {
			wp_send_json(
				array(
					'message' => __( 'Du har ikke tilladelse til at opdatere plugins.', 'centershop_txtdomain' ),
				),
				403
			);
		}

		$result = $this->check_for_update( new \WP_REST_Request( 'POST' ) );

		if ( $result instanceof \WP_Error ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;

			wp_send_json(
				array(
					'message' => $result->get_error_message(),
				),
				$status
			);
		}

		wp_send_json( $result->get_data() );
	}

	/**
	 * Fetch the latest GitHub release and tell the admin whether to upgrade.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function check_for_update( $request ) {
		unset( $request );

		$release = $this->fetch_latest_release();

		if ( null === $release ) {
			return new \WP_Error(
				'centershop_github_release',
				$this->release_error_message(),
				array( 'status' => 502 )
			);
		}

		set_transient( self::TRANSIENT_KEY, $release, WEEK_IN_SECONDS );
		$this->refresh_update_transient();

		if ( version_compare( CENTERSHOP_VERSION, $release['version'], '<' ) ) {
			$upgrade_url = add_query_arg(
				array(
					'action'   => 'upgrade-plugin',
					'plugin'   => $this->plugin_basename,
					'_wpnonce' => wp_create_nonce( 'upgrade-plugin_' . $this->plugin_basename ),
				),
				self_admin_url( 'update.php' )
			);

			return new \WP_REST_Response(
				array(
					'update'      => true,
					'version'     => $release['version'],
					'current'     => CENTERSHOP_VERSION,
					'upgrade_url' => $upgrade_url,
				)
			);
		}

		return new \WP_REST_Response(
			array(
				'update'  => false,
				'current' => CENTERSHOP_VERSION,
			)
		);
	}

	/**
	 * Add or remove this plugin in WordPress' update list from the cached release.
	 *
	 * @param mixed $transient Update transient.
	 * @return mixed
	 */
	public function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}

		$release = $this->get_cached_release();

		if ( $release && version_compare( CENTERSHOP_VERSION, $release['version'], '<' ) ) {
			$transient->response[ $this->plugin_basename ] = (object) array(
				'slug'        => $this->plugin_folder,
				'plugin'      => $this->plugin_basename,
				'new_version' => $release['version'],
				'url'         => $release['url'],
				'package'     => $release['zip'],
			);
		} else {
			unset( $transient->response[ $this->plugin_basename ] );
		}

		return $transient;
	}

	/**
	 * Details popup for the cached release.
	 *
	 * @param mixed        $result API result.
	 * @param string       $action API action.
	 * @param object|array $args   Query args.
	 * @return mixed
	 */
	public function plugin_popup_info( $result, $action, $args ) {
		$slug = is_object( $args ) ? ( isset( $args->slug ) ? $args->slug : '' ) : ( isset( $args['slug'] ) ? $args['slug'] : '' );

		if ( 'plugin_information' !== $action || $this->plugin_folder !== $slug ) {
			return $result;
		}

		$release   = $this->get_cached_release();
		$changelog = __( 'Se ændringer på GitHub.', 'centershop_txtdomain' );

		if ( $release && '' !== $release['changelog'] ) {
			$changelog = nl2br( esc_html( $release['changelog'] ) );
		}

		return (object) array(
			'name'          => 'Centershop',
			'slug'          => $this->plugin_folder,
			'version'       => $release ? $release['version'] : CENTERSHOP_VERSION,
			'author'        => '<a href="https://www.jaxweb.dk">jaxweb.dk</a>',
			'homepage'      => 'https://github.com/' . self::GITHUB_REPO,
			'download_link' => $release ? $release['zip'] : '',
			'sections'      => array(
				'description' => __( 'Dette plugin kan opdateres fra GitHub Releases.', 'centershop_txtdomain' ),
				'changelog'   => $changelog,
			),
		);
	}

	/**
	 * GitHub zips extract into a folder like "WebJax-jxw-mall-abc123".
	 * Rename it to the installed plugin folder before WordPress copies it.
	 *
	 * @param string|\WP_Error $source        Unpacked source path.
	 * @param string           $remote_source Remote source path.
	 * @param object           $upgrader      Upgrader instance.
	 * @param array            $hook_extra    Extra hook data.
	 * @return string|\WP_Error
	 */
	public function fix_source_folder( $source, $remote_source, $upgrader, $hook_extra ) {
		unset( $upgrader );

		if ( $source instanceof \WP_Error ) {
			return $source;
		}

		if ( empty( $hook_extra['plugin'] ) || $this->plugin_basename !== $hook_extra['plugin'] ) {
			return $source;
		}

		global $wp_filesystem;

		$correct = trailingslashit( $remote_source ) . $this->plugin_folder . '/';

		if ( trailingslashit( $source ) === $correct ) {
			return $source;
		}

		if ( ! $wp_filesystem || ! $wp_filesystem->move( untrailingslashit( $source ), untrailingslashit( $correct ), true ) ) {
			return new \WP_Error(
				'centershop_github_rename_failed',
				__( 'Kunne ikke omdøbe pluginmappen efter download.', 'centershop_txtdomain' )
			);
		}

		if ( ! $wp_filesystem->exists( $correct . basename( $this->plugin_basename ) ) ) {
			return new \WP_Error(
				'centershop_github_main_file_missing',
				__( 'Pluginets hovedfil blev ikke fundet i den downloadede ZIP.', 'centershop_txtdomain' )
			);
		}

		return $correct;
	}

	/**
	 * Attach a token when WordPress downloads this repository.
	 *
	 * GitHub answers with a redirect to a signed file URL on another host.
	 * The token must not follow that redirect, or the file host rejects it.
	 *
	 * @param array  $args Request args.
	 * @param string $url  Request URL.
	 * @return array
	 */
	public function authenticate_github_download( $args, $url ) {
		$token = $this->github_token();

		if ( '' === $token ) {
			return $args;
		}

		if ( ! isset( $args['headers'] ) || ! is_array( $args['headers'] ) ) {
			$args['headers'] = array();
		}

		if ( ! $this->is_our_github_url( $url ) ) {
			if ( ( isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '' ) === 'Bearer ' . $token ) {
				unset( $args['headers']['Authorization'] );
			}

			return $args;
		}

		$args['headers']['Authorization'] = 'Bearer ' . $token;

		if ( str_contains( $url, '/releases/assets/' ) ) {
			$args['headers']['Accept'] = 'application/octet-stream';
		}

		return $args;
	}

	/**
	 * Save WordPress' update list again so inject_update() can add or remove the row.
	 *
	 * @return void
	 */
	private function refresh_update_transient() {
		$current = get_site_transient( 'update_plugins' );

		if ( ! is_object( $current ) ) {
			$current               = new \stdClass();
			$current->last_checked = time();
			$current->checked      = array();
			$current->response     = array();
		}

		set_site_transient( 'update_plugins', $current );
	}

	/**
	 * Fetch the latest GitHub release.
	 *
	 * @return array{version:string,zip:string,url:string,changelog:string}|null
	 */
	private function fetch_latest_release() {
		$args = array(
			'timeout' => 15,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url( '/' ),
			),
		);

		$token = $this->github_token();

		if ( '' !== $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::GITHUB_REPO . '/releases/latest',
			$args
		);

		$this->last_github_status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		if ( is_wp_error( $response ) || 200 !== $this->last_github_status ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) || empty( $data['tag_name'] ) || ! is_string( $data['tag_name'] ) ) {
			return null;
		}

		$version = ltrim( $data['tag_name'], 'vV' );

		if ( ! preg_match( '/^\d+\.\d+\.\d+/', $version ) ) {
			return null;
		}

		$zip = $this->release_zip_url( $data );

		if ( '' === $zip ) {
			return null;
		}

		return array(
			'version'   => $version,
			'zip'       => esc_url_raw( $zip ),
			'url'       => esc_url_raw( ( isset( $data['html_url'] ) && is_string( $data['html_url'] ) ) ? $data['html_url'] : '' ),
			'changelog' => isset( $data['body'] ) ? (string) $data['body'] : '',
		);
	}

	/**
	 * Prefer an uploaded .zip asset. Fall back to GitHub's generated zipball.
	 *
	 * Private repositories download through the asset API so the token is accepted.
	 *
	 * @param array $data Release payload.
	 * @return string
	 */
	private function release_zip_url( $data ) {
		if ( ! empty( $data['assets'] ) && is_array( $data['assets'] ) ) {
			foreach ( $data['assets'] as $asset ) {
				if ( ! is_array( $asset ) ) {
					continue;
				}

				$browser = isset( $asset['browser_download_url'] ) && is_string( $asset['browser_download_url'] ) ? $asset['browser_download_url'] : '';
				$api     = isset( $asset['url'] ) && is_string( $asset['url'] ) ? $asset['url'] : '';
				$name    = isset( $asset['name'] ) && is_string( $asset['name'] ) ? $asset['name'] : '';
				$is_zip  = str_ends_with( strtolower( $name ), '.zip' ) || str_ends_with( strtolower( $browser ), '.zip' );

				if ( ! $is_zip ) {
					continue;
				}

				if ( '' !== $this->github_token() && '' !== $api ) {
					return $api;
				}

				if ( '' !== $browser ) {
					return $browser;
				}
			}
		}

		if ( ! empty( $data['zipball_url'] ) && is_string( $data['zipball_url'] ) ) {
			return $data['zipball_url'];
		}

		return '';
	}

	/**
	 * Cached release payload.
	 *
	 * @return array{version:string,zip:string,url:string,changelog:string}|null
	 */
	private function get_cached_release() {
		$release = get_transient( self::TRANSIENT_KEY );

		if ( ! is_array( $release ) || ! isset( $release['version'], $release['zip'], $release['url'] ) ) {
			return null;
		}

		return array(
			'version'   => (string) $release['version'],
			'zip'       => (string) $release['zip'],
			'url'       => (string) $release['url'],
			'changelog' => isset( $release['changelog'] ) ? (string) $release['changelog'] : '',
		);
	}

	/**
	 * Stored GitHub API key.
	 *
	 * @return string
	 */
	private function github_token() {
		return CenterShop_Settings::get_github_token();
	}

	/**
	 * Message shown when the latest release cannot be read.
	 *
	 * @return string
	 */
	private function release_error_message() {
		if ( 401 === $this->last_github_status ) {
			return __( 'GitHub afviste API-nøglen. Gem en ny nøgle under CenterShop → Indstillinger.', 'centershop_txtdomain' );
		}

		if ( 403 === $this->last_github_status ) {
			return __( 'GitHub begrænsede forespørgslen. Prøv igen senere, eller gem en API-nøgle under CenterShop → Indstillinger.', 'centershop_txtdomain' );
		}

		if ( 404 === $this->last_github_status ) {
			return __( 'GitHub fandt ingen release for pluginet. Opret en GitHub Release, eller gem en API-nøgle hvis repositoryet er privat.', 'centershop_txtdomain' );
		}

		return __( 'Kunne ikke hente seneste release fra GitHub.', 'centershop_txtdomain' );
	}

	/**
	 * Whether a download URL belongs to this plugin repository.
	 *
	 * @param string $url Request URL.
	 * @return bool
	 */
	private function is_our_github_url( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( ! is_string( $host ) ) {
			return false;
		}

		$allowed = array( 'api.github.com', 'github.com', 'codeload.github.com' );

		if ( ! in_array( strtolower( $host ), $allowed, true ) ) {
			return false;
		}

		return str_contains( $url, self::GITHUB_REPO );
	}
}
