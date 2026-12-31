<?php
/**
 * Resister Custom Post Type for Shop (butik)
 *
 * Payed pages
 *
 */

/**
 * Register a shop post type.
 *
 * @link http://codex.wordpress.org/Function_Reference/register_post_type
 */
$labels = array(
	'name'               => _x( 'Butikker', 'Butikker', 'dianalund_txtdomain' ),
	'singular_name'      => _x( 'Butik', 'Butik', 'dianalund_txtdomain' ),
	'menu_name'          => _x( 'Butikker', 'admin menu', 'dianalund_txtdomain' ),
	'name_admin_bar'     => _x( 'Butik', 'add new on admin bar', 'dianalund_txtdomain' ),
	'add_new'            => _x( 'Tilføj ny', 'butik', 'dianalund_txtdomain' ),
	'add_new_item'       => __( 'Tilføj ny butik', 'dianalund_txtdomain' ),
	'new_item'           => __( 'Ny butik', 'dianalund_txtdomain' ),
	'edit_item'          => __( 'Ret butik', 'dianalund_txtdomain' ),
	'view_item'          => __( 'Se butik', 'dianalund_txtdomain' ),
	'all_items'          => __( 'Alle butikker', 'dianalund_txtdomain' ),
	'search_items'       => __( 'Søg butikker', 'dianalund_txtdomain' ),
	'parent_item_colon'  => __( 'Forældre butikker:', 'dianalund_txtdomain' ),
	'not_found'          => __( 'Ingen butikker fundet.', 'dianalund_txtdomain' ),
	'not_found_in_trash' => __( 'Ingen butikker fundet i skraldespand.', 'dianalund_txtdomain' )
);

$args = array(
	'labels'             	=> $labels,
	'description'        	=> __( 'Opret butikker for betalende kunder.', 'dianalund_txtdomain' ),
	'public'             	=> true,
	'publicly_queryable' 	=> true,
	'show_ui'            	=> true,
	'show_in_menu'       	=> false,
	'query_var'          	=> true,
	'rewrite'            	=> array( 'slug' => centershop_get_shop_slug() ),
	'capability_type'    	=> 'post',
	'has_archive'        	=> true,
	'hierarchical'       	=> false,
	'menu_position'      	=> null,
	'menu_icon'				=> 'dashicons-store',
	'supports'           	=> array( 'title', 'editor', 'thumbnail' ),
	'register_meta_box_cb' 	=> 'add_butik_metaboxes',
	'taxonomies' 			=> array('category'),
	'show_in_rest'			=> true
);

/**
 * 
 * Add Custom Columns to the admin list of butikker
 * 
 */ 
add_action("manage_butiksside_posts_custom_column",  "butik_custom_columns");
add_filter("manage_butiksside_posts_columns", "butik_edit_columns");
add_filter("manage_edit-butiksside_sortable_columns", "my_sortable_butiksside_column");
add_filter( 'posts_clauses', 'centershop_sort_shop_admin_list_by_address', 10, 2 );
add_action( 'admin_enqueue_scripts', 'centershop_enqueue_shop_list_admin_assets' );

/**
 * Whether the shop email is shown on the public site.
 *
 * Missing value means shown, so existing shops stay unchanged.
 */
function centershop_shop_email_is_public( int $post_id ): bool {
	return '0' !== (string) get_post_meta( $post_id, 'butik_payed_mail_show', true );
}

/**
 * Keep a hidden shop email out of the public REST response.
 *
 * @param WP_REST_Response $response Response object.
 * @param WP_Post          $post     Shop post.
 */
function centershop_hide_private_shop_email_from_rest( $response, $post ) {
	if ( ! $response instanceof WP_REST_Response || ! $post instanceof WP_Post ) {
		return $response;
	}

	if ( current_user_can( 'edit_post', $post->ID ) || centershop_shop_email_is_public( (int) $post->ID ) ) {
		return $response;
	}

	$data = $response->get_data();

	if ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) {
		$data['meta']['butik_payed_mail'] = '';
		$response->set_data( $data );
	}

	return $response;
}
add_filter( 'rest_prepare_butiksside', 'centershop_hide_private_shop_email_from_rest', 10, 2 );

/**
 * Register metaboxes on the butiksside edit screen.
 */
function add_butik_metaboxes(){
	add_meta_box("butik_open_info", "Åbningstider", "jxw_opening_hours_v2_metabox_html", "butiksside", "normal", "high" );
	add_meta_box("butik_kontakt_info", "Kontakt information", "butik_kontakt_meta_options", "butiksside", "side", "high" );
	add_meta_box("butik_lokale_status", "Lokale status", "butik_status_meta_options", "butiksside", "side", "high" );
	add_meta_box("butik_logo_pic", "Logo", "butik_logo_meta_options", "butiksside", "side", "low" );
	if ( function_exists( 'centershop_shop_entrance_metabox' ) ) {
		add_meta_box( 'butik_naermeste_indgang', 'Nærmeste indgang', 'centershop_shop_entrance_metabox', 'butiksside', 'side', 'high' );
	}
}

/**
 * Occupancy metabox: mark a unit as an active shop, coming soon, or for rent/sale.
 */
function butik_status_meta_options() {
	global $post;
	$availability = function_exists( 'centershop_get_shop_availability' )
		? centershop_get_shop_availability( $post->ID )
		: 'occupied';
	$coming_soon_date = function_exists( 'centershop_get_shop_coming_soon_date' )
		? centershop_get_shop_coming_soon_date( $post->ID )
		: '';
	$archived_text = function_exists( 'centershop_get_archived_shop_for_rent_text' )
		? centershop_get_archived_shop_for_rent_text( $post->ID )
		: array( 'content' => '', 'excerpt' => '' );
	$options = function_exists( 'centershop_get_shop_availability_options' )
		? centershop_get_shop_availability_options()
		: array(
			'occupied'    => 'Aktiv butik',
			'coming_soon' => 'Kommer snart',
			'for_rent'    => 'Til leje / salg',
		);
	?>
	<p><?php esc_html_e( 'Markér om lokalet er en aktiv butik, kommer snart eller er ledigt til leje/salg.', 'centershop_txtdomain' ); ?></p>
	<?php foreach ( $options as $value => $label ) : ?>
		<label for="butik_availability_<?php echo esc_attr( $value ); ?>" class="centershop-status-option">
			<input type="radio"
				name="butik_availability"
				id="butik_availability_<?php echo esc_attr( $value ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				<?php checked( $availability, $value ); ?> />
			<?php echo esc_html( $label ); ?>
		</label>
	<?php endforeach; ?>
	<div id="centershop-coming-soon-date-wrap" class="centershop-coming-soon-date" <?php echo 'coming_soon' === $availability ? '' : 'hidden'; ?>>
		<label for="butik_coming_soon_date"><?php esc_html_e( 'Åbningsdato', 'centershop_txtdomain' ); ?></label>
		<input type="date"
			name="butik_coming_soon_date"
			id="butik_coming_soon_date"
			value="<?php echo esc_attr( $coming_soon_date ); ?>" />
		<p class="description"><?php esc_html_e( 'Når datoen nås, skifter status automatisk til Aktiv butik.', 'centershop_txtdomain' ); ?></p>
	</div>
	<p class="description"><?php esc_html_e( 'Når lokalet gemmes som Til leje / salg, slettes oplysningerne om den tidligere butik. Adressen på lokalet beholdes.', 'centershop_txtdomain' ); ?></p>
	<?php if ( '' !== trim( wp_strip_all_tags( $archived_text['content'] ) ) ) : ?>
		<p class="description"><?php esc_html_e( 'Den seneste til leje / salg-tekst er gemt og sættes ind igen, hvis lokalet senere markeres som ledigt.', 'centershop_txtdomain' ); ?></p>
	<?php endif;
}

/**
 * 
 * Add Kontakt Metabox to the butikker
 * 
 */ 
function butik_kontakt_meta_options(){
	global $post;
	wp_nonce_field( plugin_basename(__FILE__), 'kontaktbutiksmeta_noncename' );

	// Get the location data if its already been entered
	$butik_payed_name = get_post_meta($post->ID, 'butik_payed_name', true);
	$butik_payed_adress = get_post_meta($post->ID, 'butik_payed_adress', true);
	$butik_payed_postal = get_post_meta($post->ID, 'butik_payed_postal', true);
	$butik_payed_city = get_post_meta($post->ID, 'butik_payed_city', true);
	$butik_payed_phone = get_post_meta($post->ID, 'butik_payed_phone', true);
	$butik_payed_mail = get_post_meta($post->ID, 'butik_payed_mail', true);
	$show_mail       = centershop_shop_email_is_public( (int) $post->ID );
	$butik_payed_web = get_post_meta($post->ID, 'butik_payed_web', true);
	$butik_payed_fb = get_post_meta($post->ID, 'butik_payed_fb', true);
	$butik_payed_fb_id = get_post_meta($post->ID, 'butik_payed_fb_id', true);
	$butik_payed_insta = get_post_meta($post->ID, 'butik_payed_insta', true);

	?>
	<table>
		<tr><td><label for="butik_payed_name">Butiksnavn:</label><br/><input type="text" value="<?php echo esc_attr( $butik_payed_name ); ?>" name="butik_payed_name" id="butik_payed_name"/></td></tr>
		<tr><td><label for="butik_payed_adress">Adresse:</label><br/><input type="text" value="<?php echo esc_attr( $butik_payed_adress ); ?>" name="butik_payed_adress" id="butik_payed_adress"/></td></tr>
		<tr><td><label for="butik_payed_postal">Postnr:</label><br/><input type="text" value="<?php echo esc_attr( $butik_payed_postal ); ?>" name="butik_payed_postal" id="butik_payed_postal"/></td></tr>
		<tr><td><label for="butik_payed_city">By:</label><br/><input type="text" value="<?php echo esc_attr( $butik_payed_city ); ?>" name="butik_payed_city" id="butik_payed_city"/></td></tr>
		<tr><td><label for="butik_payed_phone">Telefon:</label><br/><input type="text" value="<?php echo esc_attr( $butik_payed_phone ); ?>" name="butik_payed_phone" id="butik_payed_phone"/></td></tr>
		<tr>
			<td>
				<label for="butik_payed_mail">Email:</label><br/>
				<input type="text" value="<?php echo esc_attr( $butik_payed_mail ); ?>" name="butik_payed_mail" id="butik_payed_mail"/>
				<p>
					<label for="butik_payed_mail_show">
						<input type="checkbox" name="butik_payed_mail_show" id="butik_payed_mail_show" value="1" <?php checked( $show_mail ); ?> />
						<?php esc_html_e( 'Vis mailadresse på hjemmesiden', 'centershop_txtdomain' ); ?>
					</label>
				</p>
			</td>
		</tr>
		<tr><td><label for="butik_payed_web">Hjemmeside:</label><br/><input type="text" value="<?php echo esc_attr( $butik_payed_web ); ?>" name="butik_payed_web" id="butik_payed_web"/></td></tr>
		<tr><td><label for="butik_payed_fb">Facebook:</label><br/><input type="text" value="<?php echo esc_attr( $butik_payed_fb ); ?>" name="butik_payed_fb" id="butik_payed_fb"/></td></tr>
		<tr>
			<td>
				<label for="butik_payed_fb_id"><?php esc_html_e( 'Facebook Page ID:', 'centershop_txtdomain' ); ?></label><br/>
				<input type="text" value="<?php echo esc_attr( $butik_payed_fb_id ); ?>" name="butik_payed_fb_id" id="butik_payed_fb_id" inputmode="numeric" autocomplete="off" />
				<button type="button" class="button" id="centershop-fetch-fb-page-id"><?php esc_html_e( 'Hent Page ID', 'centershop_txtdomain' ); ?></button>
				<span id="centershop-fb-page-id-status" aria-live="polite"></span>
				<p class="description"><?php esc_html_e( 'Udfyldes automatisk ud fra Facebook-adressen ved gem. Vanity-URLs (facebook.com/butiksnavn) kræver Facebook App ID og Secret under CenterShop → Indstillinger.', 'centershop_txtdomain' ); ?></p>
			</td>
		</tr>
		<tr><td><label for="butik_payed_insta">Instagram:</label><br/><input type="text" value="<?php echo esc_attr( $butik_payed_insta ); ?>" name="butik_payed_insta" id="butik_payed_insta"/></td></tr>
	</table>
<?php
 }  

/**
 * 
 * Add Logo Metabox to the butikker
 * 
 */ 
function butik_logo_meta_options() {
	global $post;
	wp_nonce_field( plugin_basename(__FILE__), 'logobutiksmeta_noncename' );
	$image_src = '';
	$image_id = get_post_meta( $post->ID, 'allround-cpt_logo_id', true );
	$image_src = wp_get_attachment_url( $image_id );
	?>
	<img id="allround-cpt-logo" src="<?php echo esc_url( $image_src ); ?>" style="max-width:100%;" />
	<input type="hidden" name="allround-cpt_logo_id" id="allround-cpt_logo_id" value="<?php echo esc_attr( $image_id ); ?>" />
	<p>
		<a title="<?php esc_attr_e( 'Hent logo' ); ?>" href="#" id="hent-logo" class="<?php echo esc_attr( $image_id ? 'hidden' : '' ); ?>"><?php esc_html_e( 'Hent logo' ); ?></a>
		<a title="<?php esc_attr_e( 'Fjern logo' ); ?>" href="#" id="fjern-logo" class="<?php echo esc_attr( ! $image_id ? 'hidden' : '' ); ?>"><?php esc_html_e( 'Fjern logo' ); ?></a>
	</p>
	<?php
}

/**
 * 
 * Save the Metabox Data
 * 
 * @param int $post_id The post ID
 * @param object $post The post object
 * @return int The post ID
 */ 

function save_butiks_meta($post_id, $post) {
	
	if ( defined('DOING_AUTOSAVE') && DOING_AUTOSAVE ) {
		return $post->ID;
	}
	if ( function_exists( 'centershop_is_updating_shop_post' ) && centershop_is_updating_shop_post() ) {
		return $post->ID;
	}
	if (
		! isset( $_POST['kontaktbutiksmeta_noncename'], $_POST['logobutiksmeta_noncename'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kontaktbutiksmeta_noncename'] ) ), plugin_basename(__FILE__) ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['logobutiksmeta_noncename'] ) ), plugin_basename(__FILE__) )
	) {
		return $post->ID;
	}

	// Is the user allowed to edit the post or page?
	if ( !current_user_can( 'edit_post', $post->ID ))
		return $post->ID;

	// OK, we're authenticated: we need to find and save the data
	// We'll put it into an array to make it easier to loop though.
	$events_meta = array();

	if (isset($_POST['butik_payed_name'])) $events_meta['butik_payed_name'] = sanitize_text_field( wp_unslash( $_POST['butik_payed_name'] ) );
	if (isset($_POST['butik_payed_adress'])) $events_meta['butik_payed_adress'] = sanitize_text_field( wp_unslash( $_POST['butik_payed_adress'] ) );
	if (isset($_POST['butik_payed_postal'])) $events_meta['butik_payed_postal'] = sanitize_text_field( wp_unslash( $_POST['butik_payed_postal'] ) );
	if (isset($_POST['butik_payed_city'])) $events_meta['butik_payed_city'] = sanitize_text_field( wp_unslash( $_POST['butik_payed_city'] ) );
	if (isset($_POST['butik_payed_phone'])) $events_meta['butik_payed_phone'] = sanitize_text_field( wp_unslash( $_POST['butik_payed_phone'] ) );
	if (isset($_POST['butik_payed_mail'])) $events_meta['butik_payed_mail'] = sanitize_email( wp_unslash( $_POST['butik_payed_mail'] ) );
	if ( 'revision' !== $post->post_type ) {
		update_post_meta( $post->ID, 'butik_payed_mail_show', isset( $_POST['butik_payed_mail_show'] ) ? '1' : '0' );
	}
	if (isset($_POST['butik_payed_web'])) $events_meta['butik_payed_web'] = esc_url_raw( wp_unslash( $_POST['butik_payed_web'] ) );
	if (isset($_POST['butik_payed_fb'])) $events_meta['butik_payed_fb'] = esc_url_raw( wp_unslash( $_POST['butik_payed_fb'] ) );
	if (isset($_POST['butik_payed_insta'])) $events_meta['butik_payed_insta'] = esc_url_raw( wp_unslash( $_POST['butik_payed_insta'] ) );
	if (isset($_POST['allround-cpt_logo_id'])) $events_meta['allround-cpt_logo_id'] = absint( $_POST['allround-cpt_logo_id'] );
	$availability     = '';
	$coming_soon_date = '';
	if ( isset( $_POST['butik_availability'] ) ) {
		$availability_raw = sanitize_text_field( wp_unslash( $_POST['butik_availability'] ) );
		$availability = function_exists( 'centershop_sanitize_shop_availability' )
			? centershop_sanitize_shop_availability( $availability_raw )
			: ( ( 'for_rent' === $availability_raw ) ? 'for_rent' : 'occupied' );
		$coming_soon_date = isset( $_POST['butik_coming_soon_date'] ) && function_exists( 'centershop_sanitize_coming_soon_date' )
			? centershop_sanitize_coming_soon_date( sanitize_text_field( wp_unslash( $_POST['butik_coming_soon_date'] ) ) )
			: '';
		if ( 'coming_soon' === $availability && function_exists( 'centershop_coming_soon_date_is_due' ) && centershop_coming_soon_date_is_due( $coming_soon_date ) ) {
			$availability     = 'occupied';
			$coming_soon_date = '';
		}
		$events_meta['butik_availability'] = $availability;
	}
	
	// Add values of $events_meta as custom fields
	if (isset($events_meta)) {
		foreach ($events_meta as $key => $value) { // Cycle through the $events_meta array!
			if( $post->post_type == 'revision' ) return; // Don't store custom data twice
			$value = implode(',', (array)$value); // If $value is an array, make it a CSV (unlikely)
			if(get_post_meta($post->ID, $key, FALSE)) { // If the custom field already has a value
				update_post_meta($post->ID, $key, $value);
			} else { // If the custom field doesn't have a value
				add_post_meta($post->ID, $key, $value);
			}
			if(!$value) delete_post_meta($post->ID, $key); // Delete if blank
		}

		if ( array_key_exists( 'butik_payed_fb', $events_meta ) && function_exists( 'centershop_sync_shop_facebook_page_id' ) ) {
			$posted_fb_id = isset( $_POST['butik_payed_fb_id'] )
				? sanitize_text_field( wp_unslash( $_POST['butik_payed_fb_id'] ) )
				: '';
			centershop_sync_shop_facebook_page_id( $post->ID, $events_meta['butik_payed_fb'], $posted_fb_id );
		}
	}

	if ( '' !== $availability && function_exists( 'centershop_handle_shop_availability_save' ) && 'butiksside' === $post->post_type ) {
		centershop_handle_shop_availability_save( $post->ID, $availability, $coming_soon_date );
	}

}

/**
 * 
 * Add Custom Columns to the admin list of butikker
 * 
 * @param array $columns The columns to display
 * @return array The modified columns
 */ 
function butik_edit_columns( $columns ) {
	$columns = array(
		"cb" 				=> "<input type='checkbox' />",
		"butik_logo" 		=> "Logo",
		"title" 			=> "Butiks Titel",
		"butik_status" 		=> "Status",
		"butik_adresse" 	=> "Adresse",
		"wordcount" 		=> "Antal ord",
		"butikskategori" 	=> "Kategori",
		"butik_indgang" 	=> "Indgang",
	);
 
  	return $columns;
}

/**
 * 
 * Add Custom Columns to the admin list of butikker
 * 
 * @param string $column The column to display
 * @return void
 */ 
function butik_custom_columns( $column ) {
  	global $post;
 
  	switch ($column) {
		case "butik_logo":
			echo get_the_post_thumbnail(
				$post->ID,
				array( 40, 40 ),
				array(
					'class' => 'centershop-shop-list-logo',
					'alt'   => get_the_title( $post ),
				)
			);
			break;
		case "butik_status":
			$availability = function_exists( 'centershop_get_shop_availability' )
				? centershop_get_shop_availability( $post->ID )
				: 'occupied';
			$label = function_exists( 'centershop_get_shop_availability_display_label' )
				? centershop_get_shop_availability_display_label( $post->ID )
				: ( function_exists( 'centershop_get_shop_availability_label' )
					? centershop_get_shop_availability_label( $availability )
					: ( ( 'for_rent' === $availability ) ? 'Til leje / salg' : 'Aktiv butik' ) );
			echo esc_html( $label );
			break;
		case "butik_adresse":
			$address = get_post_meta( $post->ID, 'butik_payed_adress', true );
			$address = is_string( $address ) ? trim( $address ) : '';
			echo esc_html( $address !== '' ? $address : '—' );
			break;
		case "wordcount":
			echo esc_html( (string) butik_prefix_wcount() );
			break;
		case "butikskategori":
			echo get_the_term_list($post->ID, 'category', '', ', ','');
			break;
		case "butik_indgang":
			if ( function_exists( 'centershop_shop_entrance_list_cell_html' ) ) {
				echo centershop_shop_entrance_list_cell_html( (int) $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper
			} else {
				echo '—';
			}
			break;
	}
}

/**
 * 
 * Add Custom Columns to the admin list of butikker
 * 
 * @return int The word count
 */ 
function butik_prefix_wcount() {
    ob_start();
    the_content();
    $content = ob_get_clean();
	$words = explode(" ", $content);
	$wc_size = (2 < count($words)) ? count($words) : "Ingen";
    return $wc_size;
}

/**
 * 
 * Add Custom Columns to the admin list of butikker
 * 
 * @param array $columns The columns to display
 * @return array The modified columns
 */ 
function my_sortable_butiksside_column( $columns ) {
    $columns['butikskategori'] = 'butikskategori';
    $columns['butik_adresse']  = 'butik_adresse';
 
    //To make a column 'un-sortable' remove it from the array
    //unset($columns['date']);
 
    return $columns;
}

/**
 * Split a street address into sortable house-number parts.
 *
 * @param string $address Street address, for example "Torvet 31 A".
 * @return array{empty: bool, street: string, number: int, suffix: string}
 */
function centershop_get_shop_address_sort_parts( string $address ): array {
	$address = trim( $address );

	if ( '' === $address ) {
		return array(
			'empty'  => true,
			'street' => '',
			'number' => 0,
			'suffix' => '',
		);
	}

	if ( preg_match( '/^(.*?)(\d+)(.*)$/u', $address, $matches ) ) {
		$suffix = preg_replace( '/[^\p{L}]+/u', '', $matches[3] );

		return array(
			'empty'  => false,
			'street' => trim( $matches[1] ),
			'number' => (int) $matches[2],
			'suffix' => is_string( $suffix ) ? mb_strtoupper( $suffix ) : '',
		);
	}

	return array(
		'empty'  => false,
		'street' => $address,
		'number' => 0,
		'suffix' => '',
	);
}

/**
 * Compare two street addresses by house number, then letter suffix.
 *
 * @param string $left  First address.
 * @param string $right Second address.
 * @return int
 */
function centershop_compare_shop_addresses( string $left, string $right ): int {
	$a = centershop_get_shop_address_sort_parts( $left );
	$b = centershop_get_shop_address_sort_parts( $right );

	if ( $a['empty'] !== $b['empty'] ) {
		return $a['empty'] ? 1 : -1;
	}

	$street = strcasecmp( $a['street'], $b['street'] );
	if ( 0 !== $street ) {
		return $street;
	}

	if ( $a['number'] !== $b['number'] ) {
		return $a['number'] <=> $b['number'];
	}

	return strcasecmp( $a['suffix'], $b['suffix'] );
}

/**
 * Sort the shop admin list by house number, including shops without an address.
 *
 * @param array    $clauses Query clauses.
 * @param WP_Query $query   Main admin query.
 * @return array
 */
function centershop_sort_shop_admin_list_by_address( $clauses, $query ) {
	global $wpdb;

	if ( ! is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
		return $clauses;
	}

	if ( 'butiksside' !== $query->get( 'post_type' ) || 'butik_adresse' !== $query->get( 'orderby' ) ) {
		return $clauses;
	}

	$order   = ( 'DESC' === strtoupper( (string) $query->get( 'order' ) ) ) ? 'DESC' : 'ASC';
	$address = 'TRIM(centershop_shop_address.meta_value)';
	$empty   = "({$address} IS NULL OR {$address} = '')";
	$street  = "TRIM(REGEXP_REPLACE({$address}, '[0-9].*$', ''))";
	$number  = "CAST(IFNULL(REGEXP_SUBSTR({$address}, '[0-9]+'), '0') AS UNSIGNED)";
	$suffix  = "UPPER(REGEXP_REPLACE(IFNULL(REGEXP_REPLACE({$address}, '^.*?[0-9]+', ''), ''), '[^A-Za-zÆØÅæøå]', ''))";

	$clauses['join']   .= " LEFT JOIN {$wpdb->postmeta} AS centershop_shop_address ON ({$wpdb->posts}.ID = centershop_shop_address.post_id AND centershop_shop_address.meta_key = 'butik_payed_adress') ";
	$clauses['orderby'] = " {$empty} ASC, {$street} {$order}, {$number} {$order}, {$suffix} {$order}, {$wpdb->posts}.post_title ASC ";

	return $clauses;
}

/**
 * Compact logo styles for the shop overview table.
 *
 * @param string $hook Current admin page hook.
 */
function centershop_enqueue_shop_list_admin_assets( $hook ) {
	if ( 'edit.php' !== $hook ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || 'butiksside' !== $screen->post_type ) {
		return;
	}

	$plugin_file = dirname( __DIR__ ) . '/jxw-mall.php';

	wp_enqueue_style(
		'centershop-shop-list-admin',
		plugins_url( 'css/shop-list-admin.css', $plugin_file ),
		array(),
		filemtime( dirname( __DIR__ ) . '/css/shop-list-admin.css' )
	);
}


//add_action('save_post', 'butikker_quick_edit_data');

/**
 * 
 * Save the Quick Edit Data
 * 
 * @param int $post_id The post ID
 * @return int The post ID
 */ 
 
function butikker_quick_edit_data($post_id) {
    // are we at the correct page
    if (!is_admin()) {
      return;
    }
    $screen = get_current_screen();
    if ($screen->post_type != "butiksside") {
      return;
    }
    // verify if this is an auto save routine. If it is our form has not been submitted, so we dont want
    // to do anything
    if ( defined('DOING_AUTOSAVE') && DOING_AUTOSAVE ) 
        return $post_id;    
    // Check permissions
    if ( isset( $_POST['post_type'] ) && 'page' == sanitize_key( wp_unslash( $_POST['post_type'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- capability check; nonce verified by WordPress save.
        if ( !current_user_can( 'edit_page', $post_id ) )
            return $post_id;
    } else {
        if ( !current_user_can( 'edit_post', $post_id ) )
        return $post_id;
    }

    // OK, we're authenticated: we need to find and save the data
    $post = get_post($post_id);
	$widget_set_id = "";

    if (isset($_POST['betalt_set']) && ($post->post_type != 'revision')) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- capability check; nonce verified by WordPress save.
        $widget_set_id = sanitize_text_field( wp_unslash( $_POST['betalt_set'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- capability check; nonce verified by WordPress save.
        if ($widget_set_id)
            update_post_meta( $post_id, 'butik_payed_payedbutik', $widget_set_id);     
        else
            delete_post_meta( $post_id, 'butik_payed_payedbutik');     
    }       
    return $widget_set_id;  
}
