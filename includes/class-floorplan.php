<?php
/**
 * Floor Plan Management Class
 *
 * Håndterer upload af grundplan (billede) samt mapping af butikslokaler til butikker.
 *
 * Koordinater gemmes som brøker (0-1) af billedets bredde/højde, så de er uafhængige
 * af billedets opløsning. Ved visning omregnes de til billedets egne pixels, og
 * billede + polygoner ligger i ét <svg> med viewBox, så alt skalerer sammen.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CenterShop_FloorPlan {

	/**
	 * Instance
	 *
	 * @var CenterShop_FloorPlan|null
	 */
	private static $instance = null;

	/**
	 * Option names
	 */
	const OPTION_NAME       = 'centershop_floorplan_data';
	const OPTION_SVG        = 'centershop_floorplan_svg';
	const OPTION_SIZE       = 'centershop_floorplan_size';
	const OPTION_MARKERS    = 'centershop_floorplan_markers';
	const OPTION_PALETTE    = 'centershop_floorplan_palette';
	const OPTION_SHOW_IMAGE = 'centershop_floorplan_show_image';
	const DEFAULT_PALETTE   = 'brown';

	/**
	 * Maksimalt antal områder, punkter og symboler (beskytter mod misbrug).
	 */
	const MAX_AREAS   = 500;
	const MAX_POINTS  = 200;
	const MAX_MARKERS = 200;

	/**
	 * Standardstørrelser for symboler på kortet (px).
	 */
	const MARKER_CIRCLE_MIN     = 28;
	const MARKER_CIRCLE_MAX     = 120;
	const MARKER_CIRCLE_DEFAULT = 44;
	const MARKER_ICON_MIN       = 12;
	const MARKER_ICON_MAX       = 96;
	const MARKER_ICON_DEFAULT   = 20;
	const MARKER_BG_FACILITY    = '#1d2327';
	const MARKER_BG_ENTRANCE    = '#c2410c';

	/**
	 * Get instance
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_save_floorplan_svg', array( $this, 'ajax_save_svg' ) );
		add_action( 'wp_ajax_save_floorplan_areas', array( $this, 'ajax_save_areas' ) );
		add_action( 'wp_ajax_check_floorplan_marker_icon', array( $this, 'ajax_check_marker_icon' ) );
		add_action( 'wp_ajax_get_floorplan_data', array( $this, 'ajax_get_data' ) );
		add_action( 'wp_ajax_delete_floorplan_area', array( $this, 'ajax_delete_area' ) );
		add_action( 'wp_ajax_save_floorplan_appearance', array( $this, 'ajax_save_appearance' ) );

		// Frontend assets.
		add_action( 'init', array( $this, 'register_frontend_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_block_canvas_assets' ) );

		// Shortcode.
		add_shortcode( 'centershop_floorplan', array( $this, 'floorplan_shortcode' ) );

		// AJAX for frontend.
		add_action( 'wp_ajax_search_shops', array( $this, 'ajax_search_shops' ) );
		add_action( 'wp_ajax_nopriv_search_shops', array( $this, 'ajax_search_shops' ) );

		// SVG-upload (kun for administratorer).
		add_filter( 'upload_mimes', array( $this, 'allow_svg_upload' ) );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'fix_svg_mime_type' ), 10, 4 );
	}

	/**
	 * Add admin menu
	 */
	public function add_admin_menu() {
		add_submenu_page(
			CenterShop_Admin_Menu::MENU_SLUG,
			__( 'Grundplan', 'centershop_txtdomain' ),
			__( 'Grundplan', 'centershop_txtdomain' ),
			'manage_options',
			'centershop-floorplan',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Enqueue admin assets
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'centershop_page_centershop-floorplan' !== $hook ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style(
			'centershop-floorplan-admin',
			CENTERSHOP_PLUGIN_URL . 'css/floorplan-admin.css',
			array(),
			(string) filemtime( CENTERSHOP_PLUGIN_DIR . 'css/floorplan-admin.css' )
		);

		wp_enqueue_script(
			'centershop-floorplan-isometric',
			CENTERSHOP_PLUGIN_URL . 'js/floorplan-isometric.js',
			array(),
			(string) filemtime( CENTERSHOP_PLUGIN_DIR . 'js/floorplan-isometric.js' ),
			true
		);

		wp_enqueue_script(
			'centershop-floorplan-admin',
			CENTERSHOP_PLUGIN_URL . 'js/floorplan-admin.js',
			array( 'jquery', 'centershop-floorplan-isometric' ),
			(string) filemtime( CENTERSHOP_PLUGIN_DIR . 'js/floorplan-admin.js' ),
			true
		);

		$size  = $this->get_size();
		$shops = array();
		foreach ( $this->get_all_shops() as $shop ) {
			$shops[] = array(
				'id'           => (int) $shop->ID,
				'title'        => $shop->post_title,
				'availability' => centershop_get_shop_availability( $shop->ID ),
			);
		}

		wp_localize_script(
			'centershop-floorplan-admin',
			'centershopFloorplan',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'centershop_floorplan_nonce' ),
				'image'   => array(
					'url'    => get_option( self::OPTION_SVG, '' ),
					'width'  => $size['width'],
					'height' => $size['height'],
				),
				'areas'     => $this->get_areas(),
				'markers'   => $this->get_markers(),
				'palette'   => $this->get_palette_id(),
				'palettes'  => $this->get_palettes(),
				'showImage' => $this->show_floorplan_image() ? '1' : '0',
				'icons'     => $this->get_marker_icons_for_js(),
				'markerLimits' => array(
					'circleMin'     => self::MARKER_CIRCLE_MIN,
					'circleMax'     => self::MARKER_CIRCLE_MAX,
					'circleDefault' => self::MARKER_CIRCLE_DEFAULT,
					'iconMin'       => self::MARKER_ICON_MIN,
					'iconMax'       => self::MARKER_ICON_MAX,
					'iconDefault'   => self::MARKER_ICON_DEFAULT,
					'facilityBg'    => self::MARKER_BG_FACILITY,
					'entranceBg'    => self::MARKER_BG_ENTRANCE,
				),
				'shops'   => $shops,
				'strings' => array(
					'selectShop'          => __( 'Vælg butik', 'centershop_txtdomain' ),
					'noShop'              => __( 'Ingen butik', 'centershop_txtdomain' ),
					'deleteArea'          => __( 'Slet område', 'centershop_txtdomain' ),
					'confirmDelete'       => __( 'Er du sikker på at du vil slette dette område?', 'centershop_txtdomain' ),
					'saved'               => __( 'Grundplan gemt!', 'centershop_txtdomain' ),
					'unsaved'             => __( 'Der er ændringer, som ikke er gemt.', 'centershop_txtdomain' ),
					'error'               => __( 'Der opstod en fejl', 'centershop_txtdomain' ),
					'chooseImage'         => __( 'Vælg grundplan', 'centershop_txtdomain' ),
					'useImage'            => __( 'Brug dette billede', 'centershop_txtdomain' ),
					'noAreas'             => __( 'Ingen områder defineret endnu.', 'centershop_txtdomain' ),
					'areaLabel'           => __( 'Områdenavn', 'centershop_txtdomain' ),
					'areaShop'            => __( 'Tilknyt butik', 'centershop_txtdomain' ),
					'areaColor'           => __( 'Farve', 'centershop_txtdomain' ),
					'resetColor'          => __( 'Nulstil farve', 'centershop_txtdomain' ),
					'areaLink'            => __( 'Henvis til', 'centershop_txtdomain' ),
					'areaLinkHelp'        => __( 'Valgfrit. Til tomme lokaler og lokaler til leje eller salg. Besøgende sendes til adressen, når de klikker på området.', 'centershop_txtdomain' ),
					'forRent'             => __( 'Til leje / salg', 'centershop_txtdomain' ),
					'newArea'             => __( 'Lokale', 'centershop_txtdomain' ),
					'selectHint'          => __( 'Klik på et område i grundplanen for at redigere det. Træk i hjørnerne for at justere. Dobbeltklik på en kant for at tilføje et hjørne, og på et hjørne for at fjerne det. Klik på et symbol for at redigere det.', 'centershop_txtdomain' ),
					'drawHint'            => __( 'Klik for at sætte hjørner. Klik på det første punkt (eller tryk Enter) for at afslutte. Backspace fjerner sidste punkt, Esc annullerer.', 'centershop_txtdomain' ),
					'importConfirm'       => __( 'Der findes allerede områder. OK = erstat dem, Annuller = tilføj de importerede.', 'centershop_txtdomain' ),
					'importDone'          => __( 'områder importeret. Husk at gemme.', 'centershop_txtdomain' ),
					'importInvalid'       => __( 'Filen har ikke det forventede format.', 'centershop_txtdomain' ),
					'noMarkers'           => __( 'Ingen symboler endnu.', 'centershop_txtdomain' ),
					'placeHint'           => __( 'Klik på grundplanen der, hvor symbolet skal stå. Esc annullerer.', 'centershop_txtdomain' ),
					'facility'            => __( 'Facilitet', 'centershop_txtdomain' ),
					'entrance'            => __( 'Indgang', 'centershop_txtdomain' ),
					'kindLabel'           => __( 'Type', 'centershop_txtdomain' ),
					'markerLabel'         => __( 'Overskrift', 'centershop_txtdomain' ),
					'markerIcon'          => __( 'Ikon', 'centershop_txtdomain' ),
					'markerNumber'        => __( 'Betegnelse', 'centershop_txtdomain' ),
					'markerNumberHelp'    => __( 'Tal, bogstav eller kort kode. Vises centreret i cirklen.', 'centershop_txtdomain' ),
					'markerDescription'   => __( 'Beskrivelse', 'centershop_txtdomain' ),
					'deleteMarker'        => __( 'Slet symbol', 'centershop_txtdomain' ),
					'confirmDeleteMarker' => __( 'Er du sikker på at du vil slette dette symbol?', 'centershop_txtdomain' ),
					'dragMarker'          => __( 'Træk symbolet på grundplanen for at flytte det.', 'centershop_txtdomain' ),
					'chooseIcon'          => __( 'Vælg symbol', 'centershop_txtdomain' ),
					'useIcon'             => __( 'Brug dette symbol', 'centershop_txtdomain' ),
					'uploadIcon'          => __( 'Upload symbol', 'centershop_txtdomain' ),
					'removeIcon'          => __( 'Fjern symbol', 'centershop_txtdomain' ),
					'iconHelp'            => __( 'SVG, PNG eller WebP med gennemsigtig baggrund.', 'centershop_txtdomain' ),
					'iconInvalid'         => __( 'Symbolet skal være en SVG, PNG eller WebP med gennemsigtig baggrund.', 'centershop_txtdomain' ),
					'markerBg'            => __( 'Baggrundsfarve', 'centershop_txtdomain' ),
					'circleSize'          => __( 'Cirkelstørrelse', 'centershop_txtdomain' ),
					'iconSize'            => __( 'Symbolstørrelse', 'centershop_txtdomain' ),
					'view2d'              => __( '2D', 'centershop_txtdomain' ),
					'view3d'              => __( '3D', 'centershop_txtdomain' ),
					'preview3dHint'       => __( '3D-visningen er en forhåndsvisning. Skift til 2D for at tegne og flytte områder og symboler.', 'centershop_txtdomain' ),
				),
			)
		);
	}

	/**
	 * Editor choices for shops and services already placed on the map.
	 *
	 * @return array<int, array{value:string,label:string}>
	 */
	public function get_block_focus_choices() {
		$choices = array(
			array(
				'value' => '',
				'label' => __( 'Hele kortet', 'centershop_txtdomain' ),
			),
		);
		$shops   = array();
		$seen    = array();

		foreach ( $this->get_areas() as $area ) {
			$shop_id = ! empty( $area['shop_id'] ) ? absint( $area['shop_id'] ) : 0;
			if ( ! $shop_id || isset( $seen[ $shop_id ] ) || 'publish' !== get_post_status( $shop_id ) ) {
				continue;
			}
			$seen[ $shop_id ] = true;
			$name             = get_post_meta( $shop_id, 'butik_payed_name', true );
			if ( ! is_string( $name ) || '' === $name ) {
				$name = get_the_title( $shop_id );
			}
			$shops[] = array(
				'value' => 'shop:' . $shop_id,
				'label' => sprintf(
					/* translators: %s: shop name */
					__( 'Butik: %s', 'centershop_txtdomain' ),
					$name
				),
			);
		}

		usort(
			$shops,
			static function ( $a, $b ) {
				return strcasecmp( $a['label'], $b['label'] );
			}
		);

		foreach ( $shops as $shop ) {
			$choices[] = $shop;
		}

		foreach ( $this->get_markers() as $marker ) {
			$x = isset( $marker['x'] ) ? (string) $marker['x'] : '';
			$y = isset( $marker['y'] ) ? (string) $marker['y'] : '';
			if ( '' === $x || '' === $y ) {
				continue;
			}
			$kind = ( isset( $marker['kind'] ) && 'entrance' === $marker['kind'] )
				? __( 'Indgang', 'centershop_txtdomain' )
				: __( 'Service', 'centershop_txtdomain' );
			$choices[] = array(
				'value' => 'marker:' . $x . ',' . $y,
				'label' => $kind . ': ' . $this->marker_public_label( $marker ),
			);
		}

		return $choices;
	}

	/**
	 * Pass the map targets to the block editor.
	 */
	public function enqueue_editor_assets() {
		$this->register_frontend_assets();
		wp_localize_script(
			'centershop-floorplan-editor',
			'centershopFloorplanBlock',
			array(
				'targets' => $this->get_block_focus_choices(),
			)
		);
	}

	/**
	 * Keep the frontend registration hook. The block and the shortcode enqueue the assets.
	 */
	public function enqueue_frontend_assets() {
		$this->register_frontend_assets();
	}

	/**
	 * Load the map inside the iframed block editor so the preview can pan and zoom.
	 */
	public function enqueue_block_canvas_assets() {
		if ( ! is_admin() ) {
			return;
		}
		$this->register_frontend_assets();
		wp_enqueue_style( 'centershop-floorplan' );
		wp_enqueue_script( 'centershop-floorplan' );
	}

	/**
	 * Register frontend style and script so the block and the shortcode can enqueue them.
	 */
	public function register_frontend_assets() {
		if ( ! wp_style_is( 'centershop-butik-styles', 'registered' ) ) {
			wp_register_style(
				'centershop-butik-styles',
				CENTERSHOP_PLUGIN_URL . 'css/centershop-butik-styles.css',
				array(),
				CENTERSHOP_VERSION
			);
		}

		wp_register_style(
			'centershop-floorplan',
			CENTERSHOP_PLUGIN_URL . 'css/floorplan-frontend.css',
			array( 'centershop-butik-styles' ),
			(string) filemtime( CENTERSHOP_PLUGIN_DIR . 'css/floorplan-frontend.css' )
		);

		wp_register_script(
			'centershop-floorplan',
			CENTERSHOP_PLUGIN_URL . 'js/floorplan-frontend.js',
			array(),
			(string) filemtime( CENTERSHOP_PLUGIN_DIR . 'js/floorplan-frontend.js' ),
			true
		);

		wp_localize_script(
			'centershop-floorplan',
			'centershopFloorplanFrontend',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'strings' => array(
					'noResults' => __( 'Ingen butikker fundet', 'centershop_txtdomain' ),
					'notOnMap'  => __( 'ikke på kortet', 'centershop_txtdomain' ),
				),
			)
		);
	}

	/**
	 * Render admin page
	 */
	public function render_admin_page() {
		$svg_url    = get_option( self::OPTION_SVG, '' );
		$size       = $this->get_size();
		$ready      = ( $svg_url && $size['width'] > 0 && $size['height'] > 0 );
		$show_image = $this->show_floorplan_image();
		$palette_id = $this->get_palette_id();
		$areas      = $this->get_areas();
		$iso_html   = '';

		if ( $ready && class_exists( 'CenterShop_FloorPlan_Isometric' ) ) {
			$iso_scene = CenterShop_FloorPlan_Isometric::build_scene( $areas, (int) $size['width'], (int) $size['height'] );
			$iso_units = array();
			foreach ( $iso_scene['units'] as $unit ) {
				$area            = isset( $unit['source'] ) && is_array( $unit['source'] ) ? $unit['source'] : array();
				$unit['classes'] = 'floorplan-area' . ( ! empty( $area['shop_id'] ) ? ' has-shop' : '' );
				$unit['attrs']   = array(
					'data-index' => (string) (int) $unit['index'],
				);
				$iso_units[]     = $unit;
			}
			$iso_html = CenterShop_FloorPlan_Isometric::render_svg(
				$iso_units,
				$iso_scene['floor'],
				$iso_scene['view_box'],
				array(
					'hidden' => true,
					'id'     => 'floorplan-iso-svg',
					'class'  => 'floorplan-svg floorplan-svg--isometric',
				)
			);
		}

		?>
		<div class="wrap centershop-floorplan-admin<?php echo $show_image ? '' : ' floorplan-hide-image'; ?>"
			style="<?php echo esc_attr( $this->palette_style_attr( $palette_id ) ); ?>"
			data-palette="<?php echo esc_attr( $palette_id ); ?>">
			<h1><?php esc_html_e( 'Grundplan over centret', 'centershop_txtdomain' ); ?></h1>

			<div class="centershop-floorplan-content">
				<div class="floorplan-main">
					<div class="floorplan-canvas-wrapper">
						<?php if ( $ready ) : ?>
							<div class="floorplan-view-toggle" role="group" aria-label="<?php esc_attr_e( 'Kortvisning', 'centershop_txtdomain' ); ?>">
								<button type="button" class="button" data-admin-view="plan" aria-pressed="true"><?php esc_html_e( '2D', 'centershop_txtdomain' ); ?></button>
								<button type="button" class="button" data-admin-view="isometric" aria-pressed="false"><?php esc_html_e( '3D', 'centershop_txtdomain' ); ?></button>
							</div>
							<div id="floorplan-canvas" data-mode="edit" data-view="plan">
								<svg id="floorplan-canvas-svg"
									xmlns="http://www.w3.org/2000/svg"
									viewBox="0 0 <?php echo esc_attr( $size['width'] . ' ' . $size['height'] ); ?>">
									<rect id="floorplan-canvas-floor"
										class="floorplan-plan-floor"
										x="0" y="0"
										width="<?php echo esc_attr( $size['width'] ); ?>"
										height="<?php echo esc_attr( $size['height'] ); ?>"></rect>
									<image id="floorplan-canvas-image" href="<?php echo esc_url( $svg_url ); ?>"
										x="0" y="0"
										width="<?php echo esc_attr( $size['width'] ); ?>"
										height="<?php echo esc_attr( $size['height'] ); ?>"></image>
									<g id="fp-areas"></g>
									<g id="fp-draft"></g>
									<g id="fp-handles"></g>
								</svg>
								<?php echo $iso_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG escapes attributes internally. ?>
								<div id="fp-marker-layer" class="floorplan-marker-layer"></div>
								<div id="fp-marker-layer-iso" class="floorplan-marker-layer floorplan-marker-layer--isometric" hidden></div>
							</div>
							<p class="description" id="floorplan-hint"></p>
						<?php else : ?>
							<div class="floorplan-empty">
								<span class="dashicons dashicons-images-alt2"></span>
								<p><?php esc_html_e( 'Upload et grundplan billede for at komme i gang', 'centershop_txtdomain' ); ?></p>
							</div>
						<?php endif; ?>
					</div>

					<div class="floorplan-actions">
						<button type="button" class="button button-primary button-large" id="save-floorplan" <?php disabled( ! $ready ); ?>>
							<?php esc_html_e( 'Gem grundplan', 'centershop_txtdomain' ); ?>
						</button>
						<span id="floorplan-status" role="status" aria-live="polite"></span>
					</div>
				</div>

				<div class="floorplan-sidebar">
						<div class="postbox">
							<h2 class="hndle"><?php esc_html_e( 'Grundplan billede', 'centershop_txtdomain' ); ?></h2>
							<div class="inside">
								<button type="button" class="button button-primary" id="upload-svg-btn">
									<?php esc_html_e( 'Vælg billedfil', 'centershop_txtdomain' ); ?>
								</button>
								<p class="description">
									<?php esc_html_e( 'Upload et billede af grundplanen (PNG, JPG eller SVG). Tip: 2400 px i bredden er rigeligt til web.', 'centershop_txtdomain' ); ?>
								</p>
								<?php if ( $svg_url && ! $ready ) : ?>
									<p class="notice notice-warning inline">
										<?php esc_html_e( 'Billedets størrelse er ikke gemt. Vælg billedet igen.', 'centershop_txtdomain' ); ?>
									</p>
								<?php elseif ( $ready ) : ?>
									<p class="svg-uploaded">
										<span class="dashicons dashicons-yes-alt"></span>
										<?php
										printf(
											/* translators: 1: width, 2: height */
											esc_html__( 'Billede uploadet (%1$d × %2$d px)', 'centershop_txtdomain' ),
											(int) $size['width'],
											(int) $size['height']
										);
										?>
									</p>
								<?php endif; ?>
								<p>
									<label for="floorplan-show-image">
										<input type="checkbox" id="floorplan-show-image" value="1" <?php checked( $show_image ); ?> <?php disabled( ! $ready ); ?>>
										<?php esc_html_e( 'Vis grundplanbilledet', 'centershop_txtdomain' ); ?>
									</label>
								</p>
								<p class="description">
									<?php esc_html_e( 'Når billedet er skjult, bruges palettens gulv- og lokalefarver i både admin og på hjemmesiden.', 'centershop_txtdomain' ); ?>
								</p>
							</div>
						</div>

						<div class="postbox">
							<h2 class="hndle"><?php esc_html_e( 'Farvepalet', 'centershop_txtdomain' ); ?></h2>
							<div class="inside">
								<fieldset class="floorplan-palette-picker">
									<legend class="screen-reader-text"><?php esc_html_e( 'Farvepalet', 'centershop_txtdomain' ); ?></legend>
									<?php foreach ( $this->get_palettes() as $palette_key => $palette ) : ?>
										<label class="floorplan-palette-option">
											<input type="radio" name="floorplan-palette" value="<?php echo esc_attr( $palette_key ); ?>" <?php checked( $palette_id, $palette_key ); ?>>
											<span class="floorplan-palette-swatches" aria-hidden="true">
												<span style="background:<?php echo esc_attr( $palette['plan_floor'] ); ?>"></span>
												<span style="background:<?php echo esc_attr( $palette['iso_roof'] ); ?>"></span>
												<span style="background:<?php echo esc_attr( $palette['iso_wall_light'] ); ?>"></span>
												<span style="background:<?php echo esc_attr( $palette['iso_wall_dark'] ); ?>"></span>
												<span style="background:<?php echo esc_attr( $palette['iso_floor'] ); ?>"></span>
											</span>
											<span><?php echo esc_html( $palette['label'] ); ?></span>
										</label>
									<?php endforeach; ?>
								</fieldset>
								<p class="description">
									<?php esc_html_e( 'Paletten farver gulv, vægge, tage og hover i 3D samt gulv og lokaltoppe i 2D.', 'centershop_txtdomain' ); ?>
								</p>
							</div>
						</div>

						<div class="postbox">
							<h2 class="hndle"><?php esc_html_e( 'Definerede områder', 'centershop_txtdomain' ); ?></h2>
							<div class="inside">
								<div id="areas-list"></div>
								<p>
									<button type="button" class="button" id="add-area-btn" <?php disabled( ! $ready ); ?>>
										<span class="dashicons dashicons-plus-alt"></span>
										<?php esc_html_e( 'Tegn nyt område', 'centershop_txtdomain' ); ?>
									</button>
									<button type="button" class="button button-primary" id="finish-area-btn" hidden>
										<?php esc_html_e( 'Afslut', 'centershop_txtdomain' ); ?>
									</button>
									<button type="button" class="button" id="cancel-area-btn" hidden>
										<?php esc_html_e( 'Annullér', 'centershop_txtdomain' ); ?>
									</button>
								</p>
								<p>
									<label class="button" for="import-areas-file">
										<?php esc_html_e( 'Importér områder (JSON)', 'centershop_txtdomain' ); ?>
									</label>
									<input type="file" id="import-areas-file" accept=".json,application/json" hidden>
								</p>
							</div>
						</div>

						<div class="postbox">
							<h2 class="hndle"><?php esc_html_e( 'Faciliteter og indgange', 'centershop_txtdomain' ); ?></h2>
							<div class="inside">
								<div id="markers-list"></div>
								<p>
									<button type="button" class="button" id="add-marker-btn" <?php disabled( ! $ready ); ?>>
										<span class="dashicons dashicons-location"></span>
										<?php esc_html_e( 'Placér symbol', 'centershop_txtdomain' ); ?>
									</button>
									<button type="button" class="button" id="cancel-marker-btn" hidden>
										<?php esc_html_e( 'Annullér', 'centershop_txtdomain' ); ?>
									</button>
								</p>
								<p class="description">
									<?php esc_html_e( 'Toiletter, information, indgangsnumre og andre symboler på kortet.', 'centershop_txtdomain' ); ?>
								</p>
							</div>
						</div>

						<div class="postbox">
							<h2 class="hndle"><?php esc_html_e( 'Detaljer', 'centershop_txtdomain' ); ?></h2>
							<div class="inside">
								<div id="area-editor"></div>
							</div>
						</div>
					</div>

				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Get all shops
	 */
	private function get_all_shops() {
		return get_posts(
			array(
				'post_type'      => 'butiksside',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'post_status'    => 'publish',
			)
		);
	}

	/**
	 * Get areas
	 */
	private function get_areas() {
		$areas = get_option( self::OPTION_NAME, array() );
		return is_array( $areas ) ? array_values( $areas ) : array();
	}

	/**
	 * Gemte symboler (faciliteter og indgange).
	 *
	 * Ligger i en egen option, så den eksisterende områdeliste ikke skifter form.
	 * Ikon-URL tilføjes her og gemmes ikke, så den altid peger på det aktuelle medie.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_markers() {
		$markers = get_option( self::OPTION_MARKERS, array() );
		if ( function_exists( 'centershop_normalize_floorplan_markers' ) ) {
			$result  = centershop_normalize_floorplan_markers( $markers );
			$markers = $result['markers'];
			if ( $result['changed'] ) {
				update_option( self::OPTION_MARKERS, $markers );
			}
		}
		if ( ! is_array( $markers ) ) {
			return array();
		}

		$out = array();
		foreach ( array_values( $markers ) as $marker ) {
			if ( is_array( $marker ) ) {
				$out[] = $this->hydrate_marker( $marker );
			}
		}
		return $out;
	}

	/**
	 * Udfyld visningsfelter (URL, standardstørrelse og farve) uden at skrive dem til databasen.
	 *
	 * @param array<string, mixed> $marker Stored marker.
	 * @return array<string, mixed>
	 */
	private function hydrate_marker( $marker ) {
		$kind = ( isset( $marker['kind'] ) && 'entrance' === $marker['kind'] ) ? 'entrance' : 'facility';
		$icon_id = isset( $marker['icon_id'] ) ? absint( $marker['icon_id'] ) : 0;
		$url     = '';
		if ( $icon_id && $this->marker_icon_is_allowed( $icon_id, false ) ) {
			$resolved = wp_get_attachment_url( $icon_id );
			$url      = is_string( $resolved ) ? $resolved : '';
		}
		if ( '' === $url ) {
			$icon_id = 0;
		}

		$bg = isset( $marker['bg'] ) ? $this->sanitize_color( $marker['bg'] ) : '';
		if ( '' === $bg || ( 'entrance' === $kind && self::MARKER_BG_FACILITY === $bg ) ) {
			$bg = 'entrance' === $kind ? self::MARKER_BG_ENTRANCE : self::MARKER_BG_FACILITY;
		}

		$marker['kind']        = $kind;
		$marker['id']          = function_exists( 'centershop_sanitize_marker_id' )
			? centershop_sanitize_marker_id( $marker['id'] ?? '' )
			: '';
		$marker['icon_id']     = $icon_id;
		$marker['icon_url']    = $url;
		$marker['bg']          = $bg;
		if ( 'entrance' === $kind ) {
			$marker['icon']     = 'number';
			$marker['icon_id']  = 0;
			$marker['icon_url'] = '';
		}
		$marker['circle_size'] = $this->clamp_marker_size(
			isset( $marker['circle_size'] ) ? $marker['circle_size'] : self::MARKER_CIRCLE_DEFAULT,
			self::MARKER_CIRCLE_MIN,
			self::MARKER_CIRCLE_MAX,
			self::MARKER_CIRCLE_DEFAULT
		);
		$marker['icon_size']   = $this->clamp_marker_size(
			isset( $marker['icon_size'] ) ? $marker['icon_size'] : self::MARKER_ICON_DEFAULT,
			self::MARKER_ICON_MIN,
			self::MARKER_ICON_MAX,
			self::MARKER_ICON_DEFAULT
		);

		return $marker;
	}

	/**
	 * Farvepaletter til 2D- og 3D-grundplanen.
	 *
	 * @return array<string, array<string, string>>
	 */
	public function get_palettes() {
		return array(
			'light-gray' => array(
				'label'                => __( 'Lyse grålige farver', 'centershop_txtdomain' ),
				'iso_floor'            => '#cfd4d8',
				'iso_floor_side_light' => '#aeb4ba',
				'iso_floor_side_dark'  => '#90979e',
				'iso_wall_light'       => '#c5cbd1',
				'iso_wall_dark'        => '#9aa2aa',
				'iso_wall_light_hover' => '#d7dce1',
				'iso_wall_dark_hover'  => '#b0b7be',
				'iso_roof'             => '#eef1f3',
				'iso_roof_hover'       => '#d5dbe0',
				'plan_floor'           => '#e6e9ec',
				'plan_room'            => '#d0d5da',
				'plan_room_hover'      => '#b7bec6',
				'area_color'           => '#c5cbd1',
			),
			'dark-gray'  => array(
				'label'                => __( 'Mørke grålige farver', 'centershop_txtdomain' ),
				'iso_floor'            => '#3d434a',
				'iso_floor_side_light' => '#2c3136',
				'iso_floor_side_dark'  => '#22262a',
				'iso_wall_light'       => '#5c646c',
				'iso_wall_dark'        => '#434a51',
				'iso_wall_light_hover' => '#6e777f',
				'iso_wall_dark_hover'  => '#555d65',
				'iso_roof'             => '#6b737b',
				'iso_roof_hover'       => '#808890',
				'plan_floor'           => '#2f3439',
				'plan_room'            => '#5a626a',
				'plan_room_hover'      => '#6e777f',
				'area_color'           => '#5c646c',
			),
			'green'      => array(
				'label'                => __( 'Grønlige farver', 'centershop_txtdomain' ),
				'iso_floor'            => '#7d9a78',
				'iso_floor_side_light' => '#5e7a5a',
				'iso_floor_side_dark'  => '#4a6247',
				'iso_wall_light'       => '#8fb089',
				'iso_wall_dark'        => '#678564',
				'iso_wall_light_hover' => '#a3c29c',
				'iso_wall_dark_hover'  => '#7a9876',
				'iso_roof'             => '#d5e4d0',
				'iso_roof_hover'       => '#bdd4b6',
				'plan_floor'           => '#e4eee1',
				'plan_room'            => '#c5d9be',
				'plan_room_hover'      => '#a9c7a0',
				'area_color'           => '#8fb089',
			),
			'brown'      => array(
				'label'                => __( 'Brunlige farver', 'centershop_txtdomain' ),
				'iso_floor'            => '#a4604c',
				'iso_floor_side_light' => '#6f3f33',
				'iso_floor_side_dark'  => '#55312a',
				'iso_wall_light'       => '#c9b390',
				'iso_wall_dark'        => '#9f8765',
				'iso_wall_light_hover' => '#d8c4a4',
				'iso_wall_dark_hover'  => '#b39978',
				'iso_roof'             => '#ebddc4',
				'iso_roof_hover'       => '#d7c4a3',
				'plan_floor'           => '#efe4d4',
				'plan_room'            => '#e0d0b6',
				'plan_room_hover'      => '#cbb892',
				'area_color'           => '#c9b390',
			),
			'sand'       => array(
				'label'                => __( 'Sandfarvede', 'centershop_txtdomain' ),
				'iso_floor'            => '#d8c3a0',
				'iso_floor_side_light' => '#b89b74',
				'iso_floor_side_dark'  => '#9a7f5c',
				'iso_wall_light'       => '#e2d0b0',
				'iso_wall_dark'        => '#c4ae8a',
				'iso_wall_light_hover' => '#ecdcc0',
				'iso_wall_dark_hover'  => '#d2bc98',
				'iso_roof'             => '#f3ead8',
				'iso_roof_hover'       => '#e4d4b8',
				'plan_floor'           => '#f6efe3',
				'plan_room'            => '#e8dcc6',
				'plan_room_hover'      => '#d8c7a8',
				'area_color'           => '#e2d0b0',
			),
		);
	}

	/**
	 * Gemt palet-id, eller standardpaletten.
	 *
	 * @return string
	 */
	public function get_palette_id() {
		return $this->sanitize_palette_id( get_option( self::OPTION_PALETTE, self::DEFAULT_PALETTE ) );
	}

	/**
	 * Aktiv palet.
	 *
	 * @param string $palette_id Optional palette id.
	 * @return array<string, string>
	 */
	public function get_palette( $palette_id = '' ) {
		$palettes = $this->get_palettes();
		$id       = $this->sanitize_palette_id( $palette_id ? $palette_id : $this->get_palette_id() );
		return $palettes[ $id ];
	}

	/**
	 * Om grundplanbilledet skal vises.
	 *
	 * @return bool
	 */
	public function show_floorplan_image() {
		$stored = get_option( self::OPTION_SHOW_IMAGE, '1' );
		return '0' !== (string) $stored && false !== $stored && 0 !== $stored;
	}

	/**
	 * CSS-variabler for den valgte palet.
	 *
	 * @param string $palette_id Optional palette id.
	 * @return string
	 */
	public function palette_style_attr( $palette_id = '' ) {
		$palette = $this->get_palette( $palette_id );
		$map     = array(
			'--fp-iso-floor'            => $palette['iso_floor'],
			'--fp-iso-floor-side-light' => $palette['iso_floor_side_light'],
			'--fp-iso-floor-side-dark'  => $palette['iso_floor_side_dark'],
			'--fp-iso-wall-light'       => $palette['iso_wall_light'],
			'--fp-iso-wall-dark'        => $palette['iso_wall_dark'],
			'--fp-iso-wall-light-hover' => $palette['iso_wall_light_hover'],
			'--fp-iso-wall-dark-hover'  => $palette['iso_wall_dark_hover'],
			'--fp-iso-roof'             => $palette['iso_roof'],
			'--fp-iso-roof-hover'       => $palette['iso_roof_hover'],
			'--fp-plan-floor'           => $palette['plan_floor'],
			'--fp-plan-room'            => $palette['plan_room'],
			'--fp-plan-room-hover'      => $palette['plan_room_hover'],
			'--fp-area-color'           => $palette['area_color'],
		);
		$parts   = array();
		foreach ( $map as $name => $value ) {
			$parts[] = $name . ':' . $value;
		}
		return implode( ';', $parts );
	}

	/**
	 * Tillad kun kendte palet-id'er.
	 *
	 * @param mixed $palette_id Raw palette id.
	 * @return string
	 */
	public function sanitize_palette_id( $palette_id ) {
		$palette_key = sanitize_key( (string) $palette_id );
		$palettes    = $this->get_palettes();
		return isset( $palettes[ $palette_key ] ) ? $palette_key : self::DEFAULT_PALETTE;
	}

	/**
	 * Gem palet og billedvisning.
	 *
	 * @param mixed $palette_id Palette id.
	 * @param mixed $show_image Whether the floorplan image is shown.
	 * @return array{palette:string,show_image:bool}
	 */
	private function save_appearance( $palette_id, $show_image ) {
		$palette = $this->sanitize_palette_id( $palette_id );
		$show    = ! in_array( $show_image, array( false, 0, '0', 'false', 'no' ), true );
		update_option( self::OPTION_PALETTE, $palette );
		update_option( self::OPTION_SHOW_IMAGE, $show ? '1' : '0' );
		return array(
			'palette'    => $palette,
			'show_image' => $show,
		);
	}

	/**
	 * Get stored image size.
	 *
	 * @return array{width:int,height:int}
	 */
	private function get_size() {
		$size = get_option( self::OPTION_SIZE, array() );
		return array(
			'width'  => isset( $size['width'] ) ? (int) $size['width'] : 0,
			'height' => isset( $size['height'] ) ? (int) $size['height'] : 0,
		);
	}

	/**
	 * Find billedets størrelse (bitmap eller SVG).
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{width:int,height:int}|null
	 */
	private function detect_image_size( $attachment_id ) {
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
			return array(
				'width'  => (int) $meta['width'],
				'height' => (int) $meta['height'],
			);
		}

		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! file_exists( $file ) ) {
			return null;
		}

		if ( 'image/svg+xml' === get_post_mime_type( $attachment_id ) ) {
			$head = file_get_contents( $file, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $head ) {
				return null;
			}
			if ( preg_match( '/viewBox\s*=\s*"\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/i', $head, $m ) ) {
				return array(
					'width'  => (int) round( (float) $m[1] ),
					'height' => (int) round( (float) $m[2] ),
				);
			}
			if ( preg_match( '/<svg[^>]*\swidth\s*=\s*"([\d.]+)(?:px)?"[^>]*\sheight\s*=\s*"([\d.]+)(?:px)?"/i', $head, $m ) ) {
				return array(
					'width'  => (int) round( (float) $m[1] ),
					'height' => (int) round( (float) $m[2] ),
				);
			}
			return null;
		}

		$info = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $file ) : getimagesize( $file );
		if ( is_array( $info ) && ! empty( $info[0] ) && ! empty( $info[1] ) ) {
			return array(
				'width'  => (int) $info[0],
				'height' => (int) $info[1],
			);
		}

		return null;
	}

	/**
	 * Rens en farve (kun hex accepteres).
	 *
	 * @param mixed $color Color value.
	 * @return string
	 */
	private function sanitize_color( $color ) {
		$clean = sanitize_hex_color( (string) $color );
		return $clean ? $clean : '';
	}

	/**
	 * Rens en punktstreng ("x,y x,y ...") med normaliserede værdier 0-1.
	 *
	 * @param mixed $points Points string.
	 * @return string Tom streng hvis ugyldig.
	 */
	private function sanitize_points( $points ) {
		$pairs = preg_split( '/\s+/', trim( (string) $points ) );
		if ( ! is_array( $pairs ) || count( $pairs ) < 3 || count( $pairs ) > self::MAX_POINTS ) {
			return '';
		}

		$out = array();
		foreach ( $pairs as $pair ) {
			if ( ! preg_match( '/^(\d*\.?\d+),(\d*\.?\d+)$/', $pair, $m ) ) {
				return '';
			}
			$x     = min( 1, max( 0, (float) $m[1] ) );
			$y     = min( 1, max( 0, (float) $m[2] ) );
			$out[] = number_format( $x, 5, '.', '' ) . ',' . number_format( $y, 5, '.', '' );
		}

		return implode( ' ', $out );
	}

	/**
	 * Kun http- og https-adresser. Tom streng, hvis værdien ikke kan bruges som henvisning.
	 *
	 * @param mixed $url Raw URL.
	 * @return string
	 */
	private function sanitize_link_url( $url ) {
		if ( ! is_string( $url ) ) {
			return '';
		}

		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}

		$clean = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! is_string( $clean ) || '' === $clean ) {
			return '';
		}

		return $this->limit_text( $clean, 500 );
	}

	/**
	 * Rens hele områdelisten.
	 *
	 * @param mixed $areas Raw areas.
	 * @return array
	 */
	private function sanitize_areas( $areas ) {
		if ( ! is_array( $areas ) ) {
			return array();
		}

		$clean = array();
		foreach ( array_slice( $areas, 0, self::MAX_AREAS ) as $area ) {
			if ( ! is_array( $area ) ) {
				continue;
			}

			$points = $this->sanitize_points( isset( $area['points'] ) ? $area['points'] : '' );
			if ( '' === $points ) {
				continue;
			}

			$shop_id = isset( $area['shop_id'] ) ? absint( $area['shop_id'] ) : 0;
			if ( $shop_id && 'butiksside' !== get_post_type( $shop_id ) ) {
				$shop_id = 0;
			}

			$clean[] = array(
				'label'    => isset( $area['label'] ) ? sanitize_text_field( $area['label'] ) : '',
				'shop_id'  => $shop_id,
				'color'    => isset( $area['color'] ) ? $this->sanitize_color( $area['color'] ) : '',
				'link_url' => $this->sanitize_link_url( isset( $area['link_url'] ) ? $area['link_url'] : '' ),
				'points'   => $points,
			);
		}

		return $clean;
	}

	/**
	 * Tilladte ikoner til faciliteter og indgange.
	 *
	 * `body` er fast SVG-markup uden brugerdata.
	 *
	 * @return array<string, array{label:string, body:string}>
	 */
	private function marker_icons() {
		return array(
			'number'    => array(
				'label' => __( 'Nummer', 'centershop_txtdomain' ),
				'body'  => '<text x="12" y="16.5" text-anchor="middle" font-size="12" font-weight="700" fill="currentColor" stroke="none" font-family="system-ui,sans-serif">1</text>',
			),
			'door'      => array(
				'label' => __( 'Dør', 'centershop_txtdomain' ),
				'body'  => '<rect x="6" y="3" width="12" height="18" rx="1"/><circle cx="15.2" cy="12" r="0.9" fill="currentColor" stroke="none"/>',
			),
			'toilet'    => array(
				'label' => __( 'Toilet', 'centershop_txtdomain' ),
				'body'  => '<text x="12" y="16.5" text-anchor="middle" font-size="9" font-weight="700" fill="currentColor" stroke="none" font-family="system-ui,sans-serif">WC</text>',
			),
			'info'      => array(
				'label' => __( 'Information', 'centershop_txtdomain' ),
				'body'  => '<circle cx="12" cy="7" r="1.2" fill="currentColor" stroke="none"/><path d="M12 11v7"/>',
			),
			'elevator'  => array(
				'label' => __( 'Elevator', 'centershop_txtdomain' ),
				'body'  => '<path d="M7 10l5-4 5 4"/><path d="M7 14l5 4 5-4"/>',
			),
			'stairs'    => array(
				'label' => __( 'Trapper', 'centershop_txtdomain' ),
				'body'  => '<path d="M4 20h5v-5h5v-5h6"/>',
			),
			'accessible' => array(
				'label' => __( 'Handicap', 'centershop_txtdomain' ),
				'body'  => '<circle cx="9" cy="5" r="1.5" fill="currentColor" stroke="none"/><circle cx="8" cy="16.5" r="3.2"/><path d="M9.2 8.2L7.5 12H5.5"/><path d="M9.2 8.2l4 1.2 1.6 3.6"/><path d="M12.8 9.5l2.4-1.5"/>',
			),
			'baby'      => array(
				'label' => __( 'Pusle', 'centershop_txtdomain' ),
				'body'  => '<circle cx="12" cy="6" r="2" fill="currentColor" stroke="none"/><path d="M8 11.5h8"/><path d="M9 11.5l-1 7h8l-1-7"/>',
			),
			'parking'   => array(
				'label' => __( 'Parkering', 'centershop_txtdomain' ),
				'body'  => '<text x="12" y="17" text-anchor="middle" font-size="14" font-weight="700" fill="currentColor" stroke="none" font-family="system-ui,sans-serif">P</text>',
			),
			'atm'       => array(
				'label' => __( 'Hæveautomat', 'centershop_txtdomain' ),
				'body'  => '<rect x="3.5" y="6" width="17" height="12" rx="2"/><path d="M3.5 10.5h17"/><path d="M7 14.5h4"/>',
			),
			'firstaid'  => array(
				'label' => __( 'Førstehjælp', 'centershop_txtdomain' ),
				'body'  => '<path d="M12 5v14M5 12h14"/>',
			),
			'wifi'      => array(
				'label' => __( 'Wifi', 'centershop_txtdomain' ),
				'body'  => '<path d="M4.5 9.5a11 11 0 0 1 15 0"/><path d="M7.5 13a7 7 0 0 1 9 0"/><path d="M10.5 16.2a3 3 0 0 1 3 0"/><circle cx="12" cy="19" r="1" fill="currentColor" stroke="none"/>',
			),
			'lockers'   => array(
				'label' => __( 'Garderobe', 'centershop_txtdomain' ),
				'body'  => '<rect x="3.5" y="3.5" width="7" height="17" rx="1"/><rect x="13.5" y="3.5" width="7" height="17" rx="1"/><circle cx="8.8" cy="12" r="0.7" fill="currentColor" stroke="none"/><circle cx="16.2" cy="12" r="0.7" fill="currentColor" stroke="none"/>',
			),
		);
	}

	/**
	 * Ikoner til admin-editoren.
	 *
	 * @return array<int, array{id:string, label:string, svg:string}>
	 */
	private function get_marker_icons_for_js() {
		$out = array();
		foreach ( $this->marker_icons() as $id => $icon ) {
			$out[] = array(
				'id'    => $id,
				'label' => $icon['label'],
				'svg'   => $this->wrap_marker_svg( $icon['body'] ),
			);
		}
		return $out;
	}

	/**
	 * Pak ikon-stier ind i et fast SVG-element.
	 *
	 * @param string $body Indre markup fra marker_icons().
	 * @return string
	 */
	private function wrap_marker_svg( $body ) {
		return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
	}

	/**
	 * SVG for et kendt ikon. Ukendt id falder tilbage til information.
	 *
	 * @param string $icon Icon id.
	 * @return string
	 */
	private function marker_svg( $icon ) {
		$icons = $this->marker_icons();
		if ( ! isset( $icons[ $icon ] ) ) {
			$icon = 'info';
		}
		return $this->wrap_marker_svg( $icons[ $icon ]['body'] );
	}

	/**
	 * Normaliseret koordinat 0-1, eller null hvis ugyldig.
	 *
	 * @param mixed $value Raw value.
	 * @return float|null
	 */
	private function sanitize_unit( $value ) {
		if ( is_string( $value ) ) {
			$value = trim( $value );
			if ( ! preg_match( '/^\d*\.?\d+$/', $value ) ) {
				return null;
			}
		} elseif ( ! is_int( $value ) && ! is_float( $value ) ) {
			return null;
		}

		$number = (float) $value;
		if ( $number < 0 || $number > 1 ) {
			return null;
		}

		return $number;
	}

	/**
	 * Afkort en streng uden at flække multibyte-tegn.
	 *
	 * @param string $value Text.
	 * @param int    $limit Max characters.
	 * @return string
	 */
	private function limit_text( $value, $limit ) {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $limit );
		}
		return substr( $value, 0, $limit );
	}

	/**
	 * Rens symboler til faciliteter og indgange.
	 *
	 * @param mixed $markers Raw markers.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_markers( $markers ) {
		if ( ! is_array( $markers ) ) {
			return array();
		}

		$allowed = array_keys( $this->marker_icons() );
		$clean   = array();

		foreach ( array_slice( $markers, 0, self::MAX_MARKERS ) as $marker ) {
			if ( ! is_array( $marker ) || ! isset( $marker['x'], $marker['y'] ) ) {
				continue;
			}

			$x = $this->sanitize_unit( $marker['x'] );
			$y = $this->sanitize_unit( $marker['y'] );
			if ( null === $x || null === $y ) {
				continue;
			}

			$kind = ( isset( $marker['kind'] ) && 'entrance' === $marker['kind'] ) ? 'entrance' : 'facility';
			$icon = isset( $marker['icon'] ) ? sanitize_key( $marker['icon'] ) : '';
			if ( ! in_array( $icon, $allowed, true ) ) {
				$icon = 'entrance' === $kind ? 'number' : 'info';
			}
			if ( 'entrance' === $kind ) {
				$icon = 'number';
			}

			$number = isset( $marker['number'] ) ? sanitize_text_field( $marker['number'] ) : '';
			$number = $this->limit_text( $number, 8 );

			$label = isset( $marker['label'] ) ? sanitize_text_field( $marker['label'] ) : '';
			$label = $this->limit_text( $label, 80 );

			$description = isset( $marker['description'] ) ? sanitize_textarea_field( $marker['description'] ) : '';
			$description = $this->limit_text( $description, 2000 );

			$icon_id = isset( $marker['icon_id'] ) ? absint( $marker['icon_id'] ) : 0;
			if ( $icon_id && ! $this->marker_icon_is_allowed( $icon_id, true ) ) {
				$icon_id = 0;
			}
			if ( 'entrance' === $kind ) {
				$icon_id = 0;
			}

			$bg = isset( $marker['bg'] ) ? $this->sanitize_color( $marker['bg'] ) : '';
			if ( '' === $bg ) {
				$bg = 'entrance' === $kind ? self::MARKER_BG_ENTRANCE : self::MARKER_BG_FACILITY;
			}

			$clean[] = array(
				'id'          => function_exists( 'centershop_sanitize_marker_id' )
					? centershop_sanitize_marker_id( $marker['id'] ?? '' )
					: '',
				'kind'        => $kind,
				'label'       => $label,
				'description' => $description,
				'icon'        => $icon,
				'icon_id'     => $icon_id,
				'number'      => 'entrance' === $kind ? $number : '',
				'bg'          => $bg,
				'circle_size' => $this->clamp_marker_size(
					isset( $marker['circle_size'] ) ? $marker['circle_size'] : self::MARKER_CIRCLE_DEFAULT,
					self::MARKER_CIRCLE_MIN,
					self::MARKER_CIRCLE_MAX,
					self::MARKER_CIRCLE_DEFAULT
				),
				'icon_size'   => $this->clamp_marker_size(
					isset( $marker['icon_size'] ) ? $marker['icon_size'] : self::MARKER_ICON_DEFAULT,
					self::MARKER_ICON_MIN,
					self::MARKER_ICON_MAX,
					self::MARKER_ICON_DEFAULT
				),
				'x'           => number_format( $x, 5, '.', '' ),
				'y'           => number_format( $y, 5, '.', '' ),
			);
		}

		if ( function_exists( 'centershop_normalize_floorplan_markers' ) ) {
			$result = centershop_normalize_floorplan_markers( $clean );
			return $result['markers'];
		}

		return $clean;
	}

	/**
	 * Hold en størrelse inden for de tilladte pixelgrænser.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $min      Minimum.
	 * @param int   $max      Maximum.
	 * @param int   $fallback Used when the value is not numeric.
	 * @return int
	 */
	private function clamp_marker_size( $value, $min, $max, $fallback ) {
		if ( is_string( $value ) && ! preg_match( '/^\d+$/', trim( $value ) ) ) {
			return $fallback;
		}
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}
		$size = (int) $value;
		return min( $max, max( $min, $size ) );
	}

	/**
	 * Tilladte mime-typer for egne symboler.
	 *
	 * @return string[]
	 */
	private function marker_icon_mimes() {
		return array( 'image/png', 'image/webp', 'image/svg+xml' );
	}

	/**
	 * Om et medie kan bruges som symbol.
	 *
	 * Gennemsigtighed tjekkes ved upload og gem. Ved visning nøjes vi med mime-typen,
	 * så forsiden ikke læser filen ved hvert sidevisning.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $require_alpha Kræv gennemsigtig baggrund for PNG og WebP.
	 * @return bool
	 */
	private function marker_icon_is_allowed( $attachment_id, $require_alpha ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return false;
		}

		$mime = get_post_mime_type( $attachment_id );
		if ( ! is_string( $mime ) || ! in_array( $mime, $this->marker_icon_mimes(), true ) ) {
			return false;
		}

		$file = get_attached_file( $attachment_id );
		if ( ! is_string( $file ) || ! is_readable( $file ) ) {
			return false;
		}

		if ( 'image/svg+xml' === $mime ) {
			$head = file_get_contents( $file, false, null, 0, 800 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			return is_string( $head ) && (bool) preg_match( '/<svg[\s>]/i', $head );
		}

		if ( ! $require_alpha ) {
			return true;
		}

		return $this->raster_has_alpha( $file, $mime );
	}

	/**
	 * PNG eller WebP med alfakanal.
	 *
	 * @param string $path File path.
	 * @param string $mime Mime type.
	 * @return bool
	 */
	private function raster_has_alpha( $path, $mime ) {
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return false;
		}

		$has_alpha = 'image/webp' === $mime ? $this->webp_has_alpha( $handle ) : $this->png_has_alpha( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $has_alpha;
	}

	/**
	 * @param resource $handle Open file handle.
	 * @return bool
	 */
	private function png_has_alpha( $handle ) {
		$signature = fread( $handle, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( "\x89PNG\r\n\x1a\n" !== $signature ) {
			return false;
		}

		while ( ! feof( $handle ) ) {
			$header = fread( $handle, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( ! is_string( $header ) || 8 !== strlen( $header ) ) {
				return false;
			}
			$length = unpack( 'N', substr( $header, 0, 4 ) );
			$type   = substr( $header, 4, 4 );
			$size   = is_array( $length ) ? (int) $length[1] : 0;
			if ( $size < 0 ) {
				return false;
			}

			if ( 'IHDR' === $type ) {
				$ihdr = fread( $handle, 13 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				fread( $handle, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				if ( ! is_string( $ihdr ) || strlen( $ihdr ) < 10 ) {
					return false;
				}
				$color = ord( $ihdr[9] );
				if ( 4 === $color || 6 === $color ) {
					return true;
				}
				continue;
			}

			if ( 'tRNS' === $type ) {
				return true;
			}

			if ( 'IDAT' === $type || 'IEND' === $type || $size > 1000000 ) {
				return false;
			}

			if ( 0 !== fseek( $handle, $size + 4, SEEK_CUR ) ) {
				return false;
			}
		}

		return false;
	}

	/**
	 * @param resource $handle Open file handle.
	 * @return bool
	 */
	private function webp_has_alpha( $handle ) {
		$header = fread( $handle, 12 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( ! is_string( $header ) || 12 !== strlen( $header ) || 'RIFF' !== substr( $header, 0, 4 ) || 'WEBP' !== substr( $header, 8, 4 ) ) {
			return false;
		}

		while ( ! feof( $handle ) ) {
			$chunk = fread( $handle, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( ! is_string( $chunk ) || 8 !== strlen( $chunk ) ) {
				return false;
			}
			$length = unpack( 'V', substr( $chunk, 4, 4 ) );
			$type   = substr( $chunk, 0, 4 );
			$size   = is_array( $length ) ? (int) $length[1] : 0;
			if ( $size < 0 ) {
				return false;
			}

			if ( 'VP8X' === $type ) {
				$flags = fread( $handle, 1 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				return is_string( $flags ) && '' !== $flags && ( 0x10 === ( ord( $flags ) & 0x10 ) );
			}

			if ( 'ALPH' === $type ) {
				return true;
			}

			if ( 'VP8L' === $type ) {
				$payload = fread( $handle, 5 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
				// Bit 36 i VP8L-headeren er alpha_is_used.
				return is_string( $payload ) && 5 === strlen( $payload ) && 0x2f === ord( $payload[0] ) && ( 0x10 === ( ord( $payload[4] ) & 0x10 ) );
			}

			if ( 'VP8 ' === $type ) {
				return false;
			}

			$skip = $size + ( $size & 1 );
			if ( $size > 1000000 || 0 !== fseek( $handle, $skip, SEEK_CUR ) ) {
				return false;
			}
		}

		return false;
	}

	/**
	 * Overskrift der vises ved hover og i modalen.
	 *
	 * @param array<string, string> $marker Marker.
	 * @return string
	 */
	private function marker_public_label( $marker ) {
		$label = isset( $marker['label'] ) ? trim( (string) $marker['label'] ) : '';
		if ( '' !== $label ) {
			return $label;
		}

		if ( isset( $marker['kind'] ) && 'entrance' === $marker['kind'] ) {
			$number = isset( $marker['number'] ) ? (string) $marker['number'] : '';
			if ( '' !== $number ) {
				return sprintf(
					/* translators: %s: entrance number */
					__( 'Indgang %s', 'centershop_txtdomain' ),
					$number
				);
			}
			return __( 'Indgang', 'centershop_txtdomain' );
		}

		return __( 'Facilitet', 'centershop_txtdomain' );
	}

	/**
	 * Indhold af et kort-symbol (ikon, nummer eller badge).
	 *
	 * @param array<string, string> $marker Marker.
	 * @return string
	 */
	private function marker_glyph_html( $marker ) {
		$kind   = isset( $marker['kind'] ) ? (string) $marker['kind'] : 'facility';
		$icon   = isset( $marker['icon'] ) ? (string) $marker['icon'] : 'info';
		$number = isset( $marker['number'] ) ? (string) $marker['number'] : '';
		$url    = isset( $marker['icon_url'] ) ? (string) $marker['icon_url'] : '';

		if ( 'entrance' === $kind || 'number' === $icon ) {
			if ( '' === $number ) {
				$number = 'entrance' === $kind ? '–' : '1';
			}
			return '<span class="floorplan-marker__num">' . esc_html( $number ) . '</span>';
		}

		if ( '' !== $url ) {
			return '<span class="floorplan-marker__glyph"><img src="' . esc_url( $url ) . '" alt=""></span>';
		}

		return '<span class="floorplan-marker__glyph">' . $this->marker_svg( $icon ) . '</span>';
	}

	/**
	 * Inline-styling for placering, cirkel, ikon og baggrund.
	 *
	 * @param array<string, mixed> $marker Marker.
	 * @param float|null           $left   Optional left percentage.
	 * @param float|null           $top    Optional top percentage.
	 * @return string
	 */
	private function marker_style( $marker, $left = null, $top = null ) {
		$x      = null !== $left ? (float) $left : ( isset( $marker['x'] ) ? (float) $marker['x'] * 100 : 0 );
		$y      = null !== $top ? (float) $top : ( isset( $marker['y'] ) ? (float) $marker['y'] * 100 : 0 );
		$circle = isset( $marker['circle_size'] ) ? (int) $marker['circle_size'] : self::MARKER_CIRCLE_DEFAULT;
		$icon   = isset( $marker['icon_size'] ) ? (int) $marker['icon_size'] : self::MARKER_ICON_DEFAULT;
		$bg     = isset( $marker['bg'] ) ? $this->sanitize_color( $marker['bg'] ) : '';
		if ( '' === $bg ) {
			$bg = self::MARKER_BG_FACILITY;
		}

		return sprintf(
			'left:%s%%;top:%s%%;--marker-size:%dpx;--marker-icon:%dpx;--marker-bg:%s',
			number_format( $x, 3, '.', '' ),
			number_format( $y, 3, '.', '' ),
			$circle,
			$icon,
			$bg
		);
	}

	/**
	 * Fælles visningsdata for et lokale i både 2D og isometrisk visning.
	 *
	 * @param array<string, mixed>             $area          Saved area.
	 * @param array<int, array<string, mixed>> $shop_cards    Shop cards keyed by ID.
	 * @param int                              $selected_shop Preselected shop.
	 * @param string                           $popup_id      Popup element ID.
	 * @return array<string, mixed>
	 */
	private function area_presentation( $area, $shop_cards, $selected_shop, $popup_id ) {
		$shop_id   = ! empty( $area['shop_id'] ) ? absint( $area['shop_id'] ) : 0;
		$has_shop  = isset( $shop_cards[ $shop_id ] );
		$shop_name = $has_shop ? $shop_cards[ $shop_id ]['name'] : '';
		$color     = ! empty( $area['color'] ) ? $this->sanitize_color( $area['color'] ) : '';
		$label     = isset( $area['label'] ) ? trim( (string) $area['label'] ) : '';
		$link_url  = isset( $area['link_url'] ) ? $this->sanitize_link_url( $area['link_url'] ) : '';
		$vacant    = ! $has_shop || 'for_rent' === centershop_get_shop_availability( $shop_id );
		$use_link  = $vacant && '' !== $link_url;
		$classes   = 'floorplan-area-front';
		if ( $has_shop ) {
			$classes .= ' has-shop';
		}
		if ( $use_link ) {
			$classes .= ' has-link';
		} elseif ( ! $has_shop ) {
			$classes .= ' no-shop';
		}
		if ( $has_shop && $selected_shop === $shop_id ) {
			$classes .= ' selected';
		}
		$public_name = '' !== $shop_name ? $shop_name : $label;
		if ( '' === $public_name && $use_link ) {
			$public_name = __( 'Ledigt lokale', 'centershop_txtdomain' );
		}

		return array(
			'shop_id'      => $shop_id,
			'has_shop'     => $has_shop,
			'shop_name'    => $shop_name,
			'color'        => $color,
			'label'        => $label,
			'link_url'     => $link_url,
			'use_link'     => $use_link,
			'classes'      => $classes,
			'public_name'  => $public_name,
			'opens_dialog' => $has_shop && ! $use_link,
			'interactive'  => $has_shop || $use_link,
			'popup_id'     => $popup_id,
		);
	}

	/**
	 * Tegn symbolknapper til én kortvisning.
	 *
	 * @param array<int, array<string, mixed>> $markers      Markers.
	 * @param string                           $popup_id     Popup element ID.
	 * @param string                           $focus_marker Focused marker key.
	 * @param array<int, array{x: float, y: float}>|null $positions Optional projected positions.
	 */
	private function render_marker_buttons( $markers, $popup_id, $focus_marker, $positions = null ) {
		foreach ( $markers as $index => $marker ) {
			$public_label = $this->marker_public_label( $marker );
			$icon         = isset( $marker['icon'] ) ? (string) $marker['icon'] : '';
			$kind         = isset( $marker['kind'] ) ? (string) $marker['kind'] : 'facility';
			$custom       = ! empty( $marker['icon_url'] );
			$classes      = 'floorplan-marker';
			$marker_key   = ( isset( $marker['x'] ) ? (string) $marker['x'] : '' ) . ',' . ( isset( $marker['y'] ) ? (string) $marker['y'] : '' );
			if ( 'entrance' === $kind ) {
				$classes .= ' is-entrance';
			} elseif ( 'number' === $icon && ! $custom ) {
				$classes .= ' is-number';
			}
			if ( '' !== $focus_marker && $focus_marker === $marker_key ) {
				$classes .= ' is-focused';
			}
			$left = null;
			$top  = null;
			if ( is_array( $positions ) && isset( $positions[ $index ] ) ) {
				$left = $positions[ $index ]['x'];
				$top  = $positions[ $index ]['y'];
			}
			?>
			<button type="button"
				class="<?php echo esc_attr( $classes ); ?>"
				style="<?php echo esc_attr( $this->marker_style( $marker, $left, $top ) ); ?>"
				data-marker-index="<?php echo esc_attr( (string) $index ); ?>"
				data-marker-key="<?php echo esc_attr( $marker_key ); ?>"
				data-label="<?php echo esc_attr( $public_label ); ?>"
				aria-label="<?php echo esc_attr( $public_label ); ?>"
				aria-haspopup="dialog"
				aria-controls="<?php echo esc_attr( $popup_id ); ?>">
				<?php echo $this->marker_glyph_html( $marker ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Tal og URL escapes. Indbygget SVG er fast markup. ?>
			</button>
			<?php
		}
	}

	/**
	 * Modal-indhold for et symbol. Genbruger den eksisterende popup.
	 *
	 * @param array<string, string> $marker Marker.
	 * @param string                $label  Public label.
	 * @return string
	 */
	private function marker_popup_html( $marker, $label ) {
		$html = '<h2 class="floorplan-popup__title">' . esc_html( $label ) . '</h2>';
		$description = isset( $marker['description'] ) ? trim( (string) $marker['description'] ) : '';
		if ( '' !== $description ) {
			$html .= '<div class="floorplan-popup__text">' . nl2br( esc_html( $description ), false ) . '</div>';
		}
		if ( isset( $marker['kind'], $marker['id'] ) && 'entrance' === $marker['kind'] && function_exists( 'centershop_entrance_shops_html' ) ) {
			$html .= centershop_entrance_shops_html( (string) $marker['id'] );
		}
		return $html;
	}

	/**
	 * Omregn normaliserede punkter til billedets pixels (til SVG viewBox).
	 *
	 * @param string $points Normalized points.
	 * @param int    $width  Image width.
	 * @param int    $height Image height.
	 * @return string
	 */
	private function points_to_viewbox( $points, $width, $height ) {
		$out = array();
		foreach ( preg_split( '/\s+/', trim( (string) $points ) ) as $pair ) {
			$xy = explode( ',', $pair );
			if ( 2 !== count( $xy ) ) {
				continue;
			}
			$out[] = round( (float) $xy[0] * $width, 1 ) . ',' . round( (float) $xy[1] * $height, 1 );
		}
		return implode( ' ', $out );
	}

	/**
	 * AJAX: Save image
	 */
	public function ajax_save_svg() {
		check_ajax_referer( 'centershop_floorplan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Insufficient permissions' );
		}

		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		$url           = $attachment_id ? wp_get_attachment_url( $attachment_id ) : false;

		if ( ! $url ) {
			wp_send_json_error( 'Invalid attachment' );
		}

		$mime_type = get_post_mime_type( $attachment_id );
		if ( ! $mime_type || 0 !== strpos( $mime_type, 'image/' ) ) {
			wp_send_json_error( 'File must be an image' );
		}

		$size = $this->detect_image_size( $attachment_id );
		if ( ! $size ) {
			wp_send_json_error( 'Could not read image size' );
		}

		update_option( self::OPTION_SVG, esc_url_raw( $url ) );
		update_option( self::OPTION_SIZE, $size );

		wp_send_json_success(
			array(
				'url'  => $url,
				'size' => $size,
			)
		);
	}

	/**
	 * AJAX: Save areas
	 */
	public function ajax_save_areas() {
		check_ajax_referer( 'centershop_floorplan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Insufficient permissions' );
		}

		$raw   = isset( $_POST['areas'] ) ? wp_unslash( $_POST['areas'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Saneres i sanitize_areas().
		$areas = json_decode( $raw, true );

		if ( ! is_array( $areas ) ) {
			wp_send_json_error( 'Invalid data' );
		}

		$markers = null;
		if ( isset( $_POST['markers'] ) ) {
			$raw_markers = wp_unslash( $_POST['markers'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Saneres i sanitize_markers().
			$markers     = json_decode( $raw_markers, true );
			if ( ! is_array( $markers ) ) {
				wp_send_json_error( 'Invalid data' );
			}
		}

		$areas = $this->sanitize_areas( $areas );
		update_option( self::OPTION_NAME, $areas );

		if ( is_array( $markers ) ) {
			update_option( self::OPTION_MARKERS, $this->sanitize_markers( $markers ) );
		}
		$markers = $this->get_markers();

		if ( isset( $_POST['palette'] ) || isset( $_POST['show_image'] ) ) {
			$this->save_appearance(
				isset( $_POST['palette'] ) ? wp_unslash( $_POST['palette'] ) : $this->get_palette_id(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Saneres i sanitize_palette_id().
				isset( $_POST['show_image'] ) ? wp_unslash( $_POST['show_image'] ) : ( $this->show_floorplan_image() ? '1' : '0' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Tolkes som boolean i save_appearance().
			);
		}

		wp_send_json_success(
			array(
				'areas'      => $areas,
				'markers'    => $markers,
				'palette'    => $this->get_palette_id(),
				'show_image' => $this->show_floorplan_image(),
			)
		);
	}

	/**
	 * AJAX: Gem palet og om grundplanbilledet vises.
	 */
	public function ajax_save_appearance() {
		check_ajax_referer( 'centershop_floorplan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Insufficient permissions' );
		}

		$saved = $this->save_appearance(
			isset( $_POST['palette'] ) ? wp_unslash( $_POST['palette'] ) : $this->get_palette_id(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Saneres i sanitize_palette_id().
			isset( $_POST['show_image'] ) ? wp_unslash( $_POST['show_image'] ) : ( $this->show_floorplan_image() ? '1' : '0' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Tolkes som boolean i save_appearance().
		);

		wp_send_json_success( $saved );
	}

	/**
	 * AJAX: Tjek at et uploadet symbol er SVG, PNG eller WebP med gennemsigtig baggrund.
	 */
	public function ajax_check_marker_icon() {
		check_ajax_referer( 'centershop_floorplan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Du har ikke adgang til at gøre det.', 'centershop_txtdomain' ) );
		}

		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		if ( ! $this->marker_icon_is_allowed( $attachment_id, true ) ) {
			wp_send_json_error( __( 'Symbolet skal være en SVG, PNG eller WebP med gennemsigtig baggrund.', 'centershop_txtdomain' ) );
		}

		$url = wp_get_attachment_url( $attachment_id );
		if ( ! is_string( $url ) || '' === $url ) {
			wp_send_json_error( __( 'Symbolet skal være en SVG, PNG eller WebP med gennemsigtig baggrund.', 'centershop_txtdomain' ) );
		}

		wp_send_json_success(
			array(
				'id'  => $attachment_id,
				'url' => $url,
			)
		);
	}

	/**
	 * AJAX: Get data
	 */
	public function ajax_get_data() {
		check_ajax_referer( 'centershop_floorplan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Insufficient permissions' );
		}

		wp_send_json_success(
			array(
				'svg'     => get_option( self::OPTION_SVG, '' ),
				'size'    => $this->get_size(),
				'areas'   => $this->get_areas(),
				'markers' => $this->get_markers(),
			)
		);
	}

	/**
	 * AJAX: Delete area
	 */
	public function ajax_delete_area() {
		check_ajax_referer( 'centershop_floorplan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Insufficient permissions' );
		}

		$index = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : -1;
		$areas = $this->get_areas();

		if ( isset( $areas[ $index ] ) ) {
			array_splice( $areas, $index, 1 );
			update_option( self::OPTION_NAME, $areas );
			wp_send_json_success();
		}

		wp_send_json_error( 'Area not found' );
	}

	/**
	 * Case-insensitive substring check.
	 *
	 * @param string $haystack Text to search.
	 * @param string $needle   Search term.
	 * @return bool
	 */
	private function text_contains( $haystack, $needle ) {
		if ( '' === $needle ) {
			return false;
		}
		if ( function_exists( 'mb_stripos' ) ) {
			return false !== mb_stripos( $haystack, $needle );
		}
		return false !== stripos( $haystack, $needle );
	}

	/**
	 * AJAX: Search shops and services on the map.
	 */
	public function ajax_search_shops() {
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only map search.

		if ( strlen( $search ) < 2 ) {
			wp_send_json_success( array() );
		}

		$on_map     = array();
		$area_links = array();
		foreach ( $this->get_areas() as $area ) {
			if ( empty( $area['shop_id'] ) ) {
				continue;
			}
			$id            = (int) $area['shop_id'];
			$on_map[ $id ] = true;
			$link          = isset( $area['link_url'] ) ? $this->sanitize_link_url( $area['link_url'] ) : '';
			if ( '' !== $link && 'for_rent' === centershop_get_shop_availability( $id ) ) {
				$area_links[ $id ] = $link;
			}
		}

		$shops = get_posts(
			array(
				'post_type'      => 'butiksside',
				'posts_per_page' => 8,
				's'              => $search,
				'post_status'    => 'publish',
			)
		);

		$results = array();
		foreach ( $shops as $shop ) {
			$results[] = array(
				'type'     => 'shop',
				'id'       => $shop->ID,
				'title'    => $shop->post_title,
				'url'      => get_permalink( $shop->ID ),
				'on_map'   => isset( $on_map[ $shop->ID ] ),
				'link_url' => isset( $area_links[ $shop->ID ] ) ? $area_links[ $shop->ID ] : '',
			);
		}

		foreach ( $this->get_markers() as $marker ) {
			$label = $this->marker_public_label( $marker );
			$description = isset( $marker['description'] ) ? (string) $marker['description'] : '';
			if ( ! $this->text_contains( $label, $search ) && ! $this->text_contains( $description, $search ) ) {
				continue;
			}
			$x = isset( $marker['x'] ) ? (string) $marker['x'] : '';
			$y = isset( $marker['y'] ) ? (string) $marker['y'] : '';
			if ( '' === $x || '' === $y ) {
				continue;
			}
			$results[] = array(
				'type'   => 'marker',
				'key'    => $x . ',' . $y,
				'title'  => $label,
				'on_map' => true,
			);
		}

		wp_send_json_success( array_slice( $results, 0, 10 ) );
	}

	/**
	 * Allow SVG uploads (kun administratorer).
	 *
	 * @param array $mimes Allowed mime types.
	 * @return array
	 */
	public function allow_svg_upload( $mimes ) {
		if ( current_user_can( 'manage_options' ) ) {
			$mimes['svg']  = 'image/svg+xml';
			$mimes['svgz'] = 'image/svg+xml';
		}
		return $mimes;
	}

	/**
	 * Fix SVG mime type detection (kun administratorer).
	 *
	 * @param array  $data     File data.
	 * @param string $file     File path.
	 * @param string $filename File name.
	 * @param array  $mimes    Mimes.
	 * @return array
	 */
	public function fix_svg_mime_type( $data, $file, $filename, $mimes ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $data;
		}

		$ext = isset( $data['ext'] ) ? $data['ext'] : '';

		if ( strlen( $ext ) < 1 ) {
			$exploded = explode( '.', $filename );
			$ext      = strtolower( end( $exploded ) );
		}

		if ( 'svg' === $ext || 'svgz' === $ext ) {
			$data['type'] = 'image/svg+xml';
			$data['ext']  = $ext;
		}

		return $data;
	}

	/**
	 * Samme markup som butiksvisningen: logo, kontaktboks og åbningstider.
	 *
	 * @param int $shop_id Shop post ID.
	 * @return string
	 */
	private function render_shop_view_html( $shop_id ) {
		$shop = get_post( absint( $shop_id ) );
		if ( ! $shop instanceof WP_Post ) {
			return '';
		}

		$previous         = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$GLOBALS['post']  = $shop;
		$post             = $shop;
		setup_postdata( $shop );

		ob_start();
		the_post_thumbnail(
			'header-image',
			array(
				'class' => 'wp-header-image',
				'alt'   => get_the_title(),
			)
		);
		include dirname( __DIR__ ) . '/templates/vis-butikinfo.php';
		include dirname( __DIR__ ) . '/templates/vis-aabningstider.php';
		$html = ob_get_clean();

		if ( $previous instanceof WP_Post ) {
			$GLOBALS['post'] = $previous;
			setup_postdata( $previous );
		} else {
			wp_reset_postdata();
		}

		return is_string( $html ) ? $html : '';
	}

	/**
	 * Butiksdata til popup. Samme visning som butikssiden.
	 *
	 * @param int $shop_id Shop post ID.
	 * @return array
	 */
	private function get_shop_card( $shop_id ) {
		$shop_id = absint( $shop_id );
		$name    = get_post_meta( $shop_id, 'butik_payed_name', true );
		if ( ! is_string( $name ) || '' === $name ) {
			$name = get_the_title( $shop_id );
		}

		return array(
			'name' => $name,
			'html' => $this->render_shop_view_html( $shop_id ),
		);
	}

	/**
	 * Keep a marker coordinate that points at a service or entrance.
	 *
	 * @param mixed $value Raw "x,y" value between 0 and 1.
	 * @return string
	 */
	private function sanitize_focus_marker( $value ) {
		$value = trim( (string) $value );
		if ( ! preg_match( '/^\d+(?:\.\d+)?,\d+(?:\.\d+)?$/', $value ) ) {
			return '';
		}
		$parts = explode( ',', $value );
		$x     = (float) $parts[0];
		$y     = (float) $parts[1];
		if ( $x < 0 || $x > 1 || $y < 0 || $y > 1 ) {
			return '';
		}
		return $parts[0] . ',' . $parts[1];
	}

	/**
	 * Floorplan shortcode
	 *
	 * Used by the `[centershop_floorplan]` shortcode and by the Grundplan block.
	 * The dashboard also renders it with `do_shortcode()`.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function floorplan_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'shop_id'     => '',
				'marker'      => '',
				'show_search' => 'yes',
				'height'      => '600px',
				'focus_zoom'  => '150',
			),
			$atts,
			'centershop_floorplan'
		);

		wp_enqueue_style( 'centershop-floorplan' );
		wp_enqueue_script( 'centershop-floorplan' );

		$svg_url = get_option( self::OPTION_SVG, '' );
		$size    = $this->get_size();
		$areas   = $this->get_areas();
		$markers = $this->get_markers();

		if ( empty( $svg_url ) || $size['width'] < 1 || $size['height'] < 1 ) {
			return '<p>' . esc_html__( 'Grundplan er ikke uploadet endnu.', 'centershop_txtdomain' ) . '</p>';
		}

		$selected_shop = absint( $atts['shop_id'] );
		$focus_marker  = $this->sanitize_focus_marker( $atts['marker'] );
		$height        = preg_match( '/^\d+(\.\d+)?(px|vh|rem|em|%)$/', $atts['height'] ) ? $atts['height'] : '600px';
		$focus_zoom    = (int) $atts['focus_zoom'];
		if ( $focus_zoom < 100 ) {
			$focus_zoom = 100;
		} elseif ( $focus_zoom > 250 ) {
			$focus_zoom = 250;
		}
		$popup_id      = wp_unique_id( 'floorplan-popup-' );
		$popup_title   = wp_unique_id( 'floorplan-popup-title-' );

		$shop_cards = array();
		foreach ( $areas as $area ) {
			$shop_id = ! empty( $area['shop_id'] ) ? absint( $area['shop_id'] ) : 0;
			if ( $shop_id && 'publish' === get_post_status( $shop_id ) && ! isset( $shop_cards[ $shop_id ] ) ) {
				$shop_cards[ $shop_id ] = $this->get_shop_card( $shop_id );
			}
		}

		$iso_scene = class_exists( 'CenterShop_FloorPlan_Isometric' )
			? CenterShop_FloorPlan_Isometric::build_scene( $areas, (int) $size['width'], (int) $size['height'] )
			: array(
				'units'    => array(),
				'floor'    => array(),
				'view_box' => array(
					'min_x'  => 0.0,
					'min_y'  => 0.0,
					'width'  => 1.0,
					'height' => 1.0,
				),
			);
		$iso_units = array();
		foreach ( $iso_scene['units'] as $unit ) {
			$area  = isset( $unit['source'] ) && is_array( $unit['source'] ) ? $unit['source'] : array();
			$view  = $this->area_presentation( $area, $shop_cards, $selected_shop, $popup_id );
			$attrs = array();
			if ( $view['interactive'] ) {
				if ( $view['has_shop'] ) {
					$attrs['data-shop-id']   = (string) $view['shop_id'];
					$attrs['data-shop-name'] = $view['shop_name'];
				}
				if ( '' !== $view['label'] ) {
					$attrs['data-area-label'] = $view['label'];
				}
				if ( $view['use_link'] ) {
					$attrs['data-link-url'] = $view['link_url'];
				}
				$attrs['tabindex'] = '0';
				$attrs['role']     = $view['use_link'] ? 'link' : 'button';
				if ( $view['opens_dialog'] ) {
					$attrs['aria-haspopup'] = 'dialog';
					$attrs['aria-controls'] = $popup_id;
				}
				$attrs['aria-label'] = $view['public_name'];
			} else {
				$attrs['aria-hidden'] = 'true';
			}
			$unit['classes'] = $view['classes'];
			$unit['attrs']   = $attrs;
			$iso_units[]     = $unit;
		}
		$iso_marker_positions = array();
		if ( class_exists( 'CenterShop_FloorPlan_Isometric' ) ) {
			foreach ( $markers as $index => $marker ) {
				$iso_marker_positions[ $index ] = CenterShop_FloorPlan_Isometric::marker_percentages(
					isset( $marker['x'] ) ? (float) $marker['x'] : 0,
					isset( $marker['y'] ) ? (float) $marker['y'] : 0,
					(int) $size['width'],
					(int) $size['height'],
					$iso_scene['view_box']
				);
			}
		}

		$shop_json = wp_json_encode(
			$shop_cards,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);
		if ( ! is_string( $shop_json ) ) {
			$shop_json = '{}';
		}

		$marker_cards = array();
		foreach ( $markers as $marker ) {
			$public_label   = $this->marker_public_label( $marker );
			$marker_cards[] = array(
				'label' => $public_label,
				'html'  => $this->marker_popup_html( $marker, $public_label ),
			);
		}

		$marker_json = wp_json_encode(
			$marker_cards,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);
		if ( ! is_string( $marker_json ) ) {
			$marker_json = '[]';
		}

		ob_start();
		?>
		<div class="centershop-floorplan-wrapper<?php echo $this->show_floorplan_image() ? '' : ' floorplan-hide-image'; ?>"
			style="<?php echo esc_attr( $this->palette_style_attr() ); ?>"
			data-focus-zoom="<?php echo esc_attr( (string) $focus_zoom ); ?>"<?php echo $selected_shop ? ' data-selected-shop="' . esc_attr( (string) $selected_shop ) . '"' : ''; ?><?php echo '' !== $focus_marker ? ' data-focus-marker="' . esc_attr( $focus_marker ) . '"' : ''; ?>>
			<?php if ( 'yes' === $atts['show_search'] ) : ?>
				<div class="floorplan-search">
					<?php $search_id = wp_unique_id( 'floorplan-search-' ); ?>
					<label class="screen-reader-text" for="<?php echo esc_attr( $search_id ); ?>">
						<?php esc_html_e( 'Søg efter butik...', 'centershop_txtdomain' ); ?>
					</label>
					<input type="search"
						id="<?php echo esc_attr( $search_id ); ?>"
						class="floorplan-search-input"
						placeholder="<?php esc_attr_e( 'Søg efter butik...', 'centershop_txtdomain' ); ?>"
						autocomplete="off">
					<div class="floorplan-search-results" role="listbox"></div>
				</div>
			<?php endif; ?>

			<?php if ( $iso_units ) : ?>
				<div class="floorplan-view-toggle" role="group" aria-label="<?php esc_attr_e( 'Kortvisning', 'centershop_txtdomain' ); ?>">
					<button type="button" data-view="plan" aria-pressed="true"><?php esc_html_e( '2D', 'centershop_txtdomain' ); ?></button>
					<button type="button" data-view="isometric" aria-pressed="false"><?php esc_html_e( '3D', 'centershop_txtdomain' ); ?></button>
				</div>
			<?php endif; ?>

			<div class="floorplan-display" style="<?php echo esc_attr( '--floorplan-height:' . $height . ';' ); ?>" tabindex="0" aria-label="<?php esc_attr_e( 'Grundplan. Træk for at flytte kortet. Brug knapperne til at zoome.', 'centershop_txtdomain' ); ?>">
				<div class="floorplan-stage">
				<svg class="floorplan-svg floorplan-svg--plan"
					xmlns="http://www.w3.org/2000/svg"
					viewBox="0 0 <?php echo esc_attr( $size['width'] . ' ' . $size['height'] ); ?>"
					role="group"
					aria-label="<?php esc_attr_e( 'Grundplan', 'centershop_txtdomain' ); ?>">
					<rect class="floorplan-plan-floor"
						x="0" y="0"
						width="<?php echo esc_attr( $size['width'] ); ?>"
						height="<?php echo esc_attr( $size['height'] ); ?>"></rect>
					<?php if ( $this->show_floorplan_image() ) : ?>
					<image href="<?php echo esc_url( $svg_url ); ?>"
						x="0" y="0"
						width="<?php echo esc_attr( $size['width'] ); ?>"
						height="<?php echo esc_attr( $size['height'] ); ?>"></image>
					<?php endif; ?>
					<?php
					foreach ( $areas as $area ) {
						$view   = $this->area_presentation( $area, $shop_cards, $selected_shop, $popup_id );
						$points = $this->points_to_viewbox( isset( $area['points'] ) ? $area['points'] : '', $size['width'], $size['height'] );
						?>
						<polygon
							class="<?php echo esc_attr( $view['classes'] ); ?>"
							points="<?php echo esc_attr( $points ); ?>"
							<?php if ( $view['color'] ) : ?>
								style="--area-color: <?php echo esc_attr( $view['color'] ); ?>;"
							<?php endif; ?>
							<?php if ( $view['interactive'] ) : ?>
								<?php if ( $view['has_shop'] ) : ?>
									data-shop-id="<?php echo esc_attr( (string) $view['shop_id'] ); ?>"
									data-shop-name="<?php echo esc_attr( $view['shop_name'] ); ?>"
								<?php endif; ?>
								<?php if ( '' !== $view['label'] ) : ?>
									data-area-label="<?php echo esc_attr( $view['label'] ); ?>"
								<?php endif; ?>
								<?php if ( $view['use_link'] ) : ?>
									data-link-url="<?php echo esc_url( $view['link_url'] ); ?>"
								<?php endif; ?>
								tabindex="0"
								role="<?php echo esc_attr( $view['use_link'] ? 'link' : 'button' ); ?>"
								<?php if ( $view['opens_dialog'] ) : ?>
									aria-haspopup="dialog"
									aria-controls="<?php echo esc_attr( $popup_id ); ?>"
								<?php endif; ?>
								aria-label="<?php echo esc_attr( $view['public_name'] ); ?>"
							<?php else : ?>
								aria-hidden="true"
							<?php endif; ?>
						></polygon>
						<?php
					}
					?>
				</svg>
				<?php
				if ( $iso_units && class_exists( 'CenterShop_FloorPlan_Isometric' ) ) {
					echo CenterShop_FloorPlan_Isometric::render_svg( $iso_units, $iso_scene['floor'], $iso_scene['view_box'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG escapes attributes internally.
				}
				?>
				<?php if ( $markers ) : ?>
					<div class="floorplan-marker-layer floorplan-marker-layer--plan">
						<?php $this->render_marker_buttons( $markers, $popup_id, $focus_marker ); ?>
					</div>
					<?php if ( $iso_units ) : ?>
						<div class="floorplan-marker-layer floorplan-marker-layer--isometric" hidden>
							<?php $this->render_marker_buttons( $markers, $popup_id, $focus_marker, $iso_marker_positions ); ?>
						</div>
					<?php endif; ?>
				<?php endif; ?>
				</div>
				<div class="floorplan-tooltip" hidden></div>
				<div class="floorplan-zoom" role="group" aria-label="<?php esc_attr_e( 'Zoom', 'centershop_txtdomain' ); ?>">
					<span class="floorplan-zoom__value" aria-live="polite">100%</span>
					<button type="button" data-zoom="in" aria-label="<?php esc_attr_e( 'Zoom ind', 'centershop_txtdomain' ); ?>">+</button>
					<button type="button" data-zoom="out" aria-label="<?php esc_attr_e( 'Zoom ud', 'centershop_txtdomain' ); ?>">−</button>
					<button type="button" data-zoom="reset" aria-label="<?php esc_attr_e( 'Nulstil visning', 'centershop_txtdomain' ); ?>">↺</button>
				</div>
			</div>

			<dialog class="floorplan-popup" id="<?php echo esc_attr( $popup_id ); ?>" aria-labelledby="<?php echo esc_attr( $popup_title ); ?>">
				<button type="button" class="floorplan-popup__close" aria-label="<?php esc_attr_e( 'Luk', 'centershop_txtdomain' ); ?>">
					<span aria-hidden="true">&times;</span>
				</button>
				<div class="floorplan-popup__body"></div>
			</dialog>
			<script type="application/json" class="floorplan-shop-data"><?php echo $shop_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_* via wp_json_encode. ?></script>
			<?php if ( $markers ) : ?>
				<script type="application/json" class="floorplan-marker-data"><?php echo $marker_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON_HEX_* via wp_json_encode. ?></script>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
