<?php
/**
 * Nexus Commerce — Elementor WooCommerce Integration Module
 *
 * Espone endpoint AJAX/REST leggeri per l'aggiornamento dinamico del badge
 * del carrello, gestisce lo shortcode [nxc_free_shipping_bar], gli asset del
 * modulo WooCommerce UX e il supporto pulito ai canvas Elementor full-width
 * senza wrapper ridondanti.
 *
 * NB: le location Elementor Pro (header, footer, single, archive,
 * single-product, product-archive) sono registrate in inc/elementor.php,
 * caricato a prescindere da WooCommerce.
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// ================================================================
// 1.  Full-Width Canvas — Rimuovi wrapper ridondanti
// ================================================================

/**
 * Rimuove il wrapper .elementor-element-wrapper quando il canvas è full-width.
 * Evita padding/margin ridondanti ereditati dal tema.
 *
 * @param array $args Args del widget.
 * @return array
 */
function nxc_elementor_canvas_fullwidth_fix( $args ) {
	// elementor_theme_get_variable() esiste solo con Elementor Pro attivo.
	if ( ! empty( $args['elementor_page_title'] ) && function_exists( 'elementor_theme_get_variable' ) ) {
		$canvas = elementor_theme_get_variable( 'content_layout', '' );
		if ( 'no-sidebar' === $canvas || 'full-width' === $canvas ) {
			$args['wrapper_tag'] = 'span';
		}
	}
	return $args;
}
add_filter( 'elementor/widget/render_args', 'nxc_elementor_canvas_fullwidth_fix' );

/**
 * Rimuove spaziatura extra dal container Elementor quando utilizzato come
 * template WooCommerce full-width.
 */
function nxc_elementor_woocommerce_fullwidth_styles() {
	if ( ! class_exists( 'Elementor\\Plugin' ) ) {
		return;
	}

	// Verifica se siamo su una pagina gestita da Elementor con template WooCommerce.
	$page_id = get_the_ID();
	if ( ! $page_id ) {
		return;
	}

	$elementor_template_id = get_post_meta( $page_id, '_elementor_template_type', true );
	$is_woo_template       = get_post_meta( $page_id, '_elementor_conditionals', true );

	// Inietta CSS inline solo se il template è di tipo woocommerce.
	if ( 'woocommerce' === $elementor_template_id ) :
		?>
		<style>
			/* Rimuovi wrapper ridondanti Elementor su canvas full-width WooCommerce */
			.elementor-location-woocommerce .elementor-inner {
				width: 100%;
				max-width: 100%;
				padding-left: 0;
				padding-right: 0;
			}

			.elementor-location-woocommerce .elementor-section[element-type="container"] > .elementor-container {
				max-width: 100% !important;
				padding-left: 0;
				padding-right: 0;
			}

			.elementor-location-header .elementor-inner,
			.elementor-location-footer .elementor-inner {
				width: 100%;
				max-width: 100%;
			}

			.elementor-location-header .elementor-container,
			.elementor-location-footer .elementor-container {
				max-width: 100% !important;
			}
		</style>
		<?php
	endif;
}
add_action( 'wp_head', 'nxc_elementor_woocommerce_fullwidth_styles', 15 );

// ================================================================
// 2.  AJAX Endpoint — Aggiornamento badge contatore carrello
// ================================================================

/**
 * End-point AJAX per ottenere il conteggio items e il totale del carrello.
 * Chiamato da wc-ux.js per aggiornare dinamicamente [data-nxc-cart-count].
 */
function nxc_ajax_update_cart_count() {
	header( 'Content-Type: application/json' );

	if ( ! wp_verify_nonce(
		sanitize_text_field( wp_unslash( $_POST['nxc_cart_nonce'] ?? '' ) ),
		'nxc_update_cart_nonce'
	) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Nonce non valido.', 'nexus-commerce' ) ), 403 );
		return;
	}

	if ( ! class_exists( 'WooCommerce' ) || ! WC()->cart ) {
		wp_send_json_error( array( 'message' => esc_html__( 'WooCommerce non disponibile.', 'nexus-commerce' ) ), 500 );
		return;
	}

	$cart      = WC()->cart;
	$items_qty = absint( $cart->get_cart_contents_count() );
	$total_amt = $cart->get_subtotal();

	wp_send_json_success( array(
		'count'   => $items_qty,
		'total'   => wc_format_decimal( $total_amt, wc_get_price_decimals() ),
		'currency' => get_woocommerce_currency(),
		'total_raw' => $total_amt,
	) );
}
add_action( 'wp_ajax_nxc_update_cart_count', 'nxc_ajax_update_cart_count' );
add_action( 'wp_ajax_nopriv_nxc_update_cart_count', 'nxc_ajax_update_cart_count' );

/**
 * Restituisce il nonce per l'aggiornamento del carrello.
 */
function nxc_get_cart_count_nonce(): string {
	return wp_create_nonce( 'nxc_update_cart_nonce' );
}

/**
 * Normalizza una mappa di attributi variazione e risolve la variazione
 * corrispondente, replicando la logica di WC_AJAX::add_to_cart().
 *
 * Le chiavi in ingresso possono essere sia 'pa_color' sia 'attribute_pa_color';
 * i valori sono slug dei term (anche URL-encoded). La mappa restituita è in
 * formato 'attribute_*' pronto per WC()->cart->add_to_cart().
 *
 * NB: WC()->cart->add_to_cart() richiede $variation_id (intero) come terzo
 * parametro: passare la mappa attributi al suo posto la fa fallire sempre.
 *
 * @param WC_Product|false $product         Prodotto genitore (deve essere variabile).
 * @param array            $variation_input Mappa attributo => valore.
 * @return array{0:int,1:array}|false array( variation_id, mappa attributi ) oppure false.
 */
function nxc_resolve_cart_variation( $product, $variation_input ) {
	if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
		return false;
	}

	if ( ! is_array( $variation_input ) || empty( $variation_input ) ) {
		return false;
	}

	// Normalizza le chiavi: accetta sia 'pa_color' sia 'attribute_pa_color'.
	$normalized = array();
	foreach ( $variation_input as $key => $value ) {
		if ( ! is_string( $key ) ) {
			continue;
		}

		$key = trim( $key );
		if ( 0 === strpos( $key, 'attribute_' ) ) {
			$key = substr( $key, 10 );
		}

		if ( is_string( $value ) ) {
			$value = trim( $value );
		}

		if ( '' === $key || null === $value || '' === $value ) {
			continue;
		}

		$normalized[ $key ] = $value;
	}

	if ( empty( $normalized ) ) {
		return false;
	}

	// Varianti di match: find_matching_product_variation() confronta i valori
	// in modo stretto con i meta salvati della variazione (slug del term).
	$candidate_maps   = array( $normalized );
	$sanitized        = array_map( 'sanitize_title', $normalized );
	$decoded          = array_map( 'rawurldecode', $normalized );
	$decoded_sanitized = array_map( 'sanitize_title', $decoded );

	foreach ( array( $sanitized, $decoded, $decoded_sanitized ) as $candidate ) {
		if ( ! in_array( $candidate, $candidate_maps, true ) ) {
			$candidate_maps[] = $candidate;
		}
	}

	$data_store = WC_Data_Store::load( 'product' );

	foreach ( $candidate_maps as $map ) {
		// Le meta key delle variazioni sono 'attribute_{nome attributo}'.
		$match_attributes = array();
		foreach ( $map as $key => $value ) {
			$match_attributes[ 'attribute_' . $key ] = $value;
		}

		$variation_id = $data_store->find_matching_product_variation( $product, $match_attributes );

		if ( $variation_id ) {
			$variation = wc_get_product( $variation_id );

			if ( $variation instanceof WC_Product_Variation && (int) $variation->get_parent_id() === (int) $product->get_id() ) {
				return array(
					$variation_id,
					$variation->get_variation_attributes(),
				);
			}
		}
	}

	return false;
}

/**
 * Risolve la variazione per un prodotto variabile a partire dalla mappa
 * attributi ricevuta dalla richiesta, oppure restituisce false.
 *
 * Per i prodotti semplici/esteri restituisce array( 0, array() ).
 *
 * @param WC_Product $product    Prodotto genitore.
 * @param array      $variations Mappa attributi dalla richiesta.
 * @return array{0:int,1:array}|false array( variation_id, mappa attributi ) oppure false.
 */
function nxc_resolve_request_variation( $product, $variations ) {
	if ( ! $product instanceof WC_Product ) {
		return false;
	}

	if ( ! $product->is_type( 'variable' ) ) {
		return array( 0, array() );
	}

	return nxc_resolve_cart_variation( $product, $variations );
}

// ================================================================
// 3.  REST API — /wp-json/nxc/v1/cart
// ================================================================

/**
 * Restituisce il carrello WooCommerce per gli handler REST.
 *
 * WooCommerce inizializza il carrello (WC()->cart) solo per le richieste
 * "frontend": WooCommerce::is_request() esclude esplicitamente le richieste
 * REST (REST_REQUEST), quindi in questo contesto WC()->cart è null.
 * Anche il core risolve il problema chamando wc_load_cart() nei propri
 * controller REST (es. StoreApi CartController): facciamo lo stesso qui.
 *
 * @return WC_Cart|null Il carrello oppure null se non inizializzabile.
 */
function nxc_get_rest_cart() {
	if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) ) {
		return null;
	}

	if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) {
		wc_load_cart();
	}

	return WC()->cart ? WC()->cart : null;
}

/**
 * Registra l'endpoint REST per il conteggio del carrello.
 */
function nxc_register_cart_rest_route() {
	register_rest_route(
		'nxc/v1',
		'/cart/count',
		array(
			'methods'             => 'GET',
			'callback'            => 'nxc_handle_cart_rest',
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'nxc/v1',
		'/cart/add',
		array(
			'methods'             => 'POST',
			'callback'            => 'nxc_handle_cart_add_rest',
			'permission_callback' => 'nxc_rest_permission_callback',
		)
	);
}
add_action( 'rest_api_init', 'nxc_register_cart_rest_route' );

/**
 * REST API permission callback — verifica l'X-WP-Nonce.
 *
 * @param WP_REST_Request $request La richiesta REST.
 * @return WP_Error|bool
 */
function nxc_rest_permission_callback( $request ) {
	$nonce = $request->get_header( 'x-wp-nonce' );
	if ( ! $nonce || ! wp_verify_nonce( sanitize_text_field( $nonce ), 'wp_rest' ) ) {
		return new WP_Error(
			'rest_forbidden',
			esc_html__( 'Autenticazione non valida.', 'nexus-commerce' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
	return true;
}

/**
 * Gestisce GET /wp-json/nxc/v1/cart/count.
 */
function nxc_handle_cart_rest( $request ) {
	$cart = nxc_get_rest_cart();

	if ( ! $cart ) {
		return new WP_REST_Response( array( 'error' => 'WooCommerce non disponibile' ), 503 );
	}

	return new WP_REST_Response( array(
		'count'    => absint( $cart->get_cart_contents_count() ),
		'total'    => wc_format_decimal( $cart->get_subtotal(), wc_get_price_decimals() ),
		'currency' => get_woocommerce_currency(),
	), 200 );
}

/**
 * Gestisce POST /wp-json/nxc/v1/cart/add.
 * Aggiunge un prodotto al carrello e restituisce i dati per l'evento nxc:cartUpdated.
 */
function nxc_handle_cart_add_rest( $request ) {
	$cart = nxc_get_rest_cart();

	if ( ! $cart ) {
		return new WP_REST_Response( array( 'error' => 'WooCommerce non disponibile' ), 503 );
	}

	$product_id = absint( $request->get_param( 'product_id' ) );
	$quantity   = max( 1, absint( $request->get_param( 'quantity' ) ?: 1 ) );
	$variations = $request->get_param( 'variations' );
	$variations = is_array( $variations ) ? $variations : array();

	if ( ! $product_id ) {
		return new WP_REST_Response( array( 'error' => 'Product ID mancante' ), 400 );
	}

	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		return new WP_REST_Response( array( 'error' => 'Prodotto non trovato' ), 404 );
	}

	// Risolvi la variazione (solo per prodotti variabili): add_to_cart() richiede
	// un variation_id intero, non la mappa attributi.
	$resolved = nxc_resolve_request_variation( $product, $variations );

	if ( false === $resolved ) {
		return new WP_REST_Response( array( 'error' => __( 'Seleziona un\'opzione valida del prodotto.', 'nexus-commerce' ) ), 400 );
	}

	list( $variation_id, $variation_map ) = $resolved;

	$passed_validation = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation_map );

	if ( ! $passed_validation || false === $cart->add_to_cart( $product_id, $quantity, $variation_id, $variation_map ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Impossibile aggiungere al carrello.', 'nexus-commerce' ) ), 400 );
	}

	$item_count  = absint( $cart->get_cart_contents_count() );

	// Per le variazioni usa i dati della variazione (nome/prezzo corretti nel tracking).
	$item_product = $variation_id ? ( wc_get_product( $variation_id ) ?: $product ) : $product;

	// Costruisci i dati per l'evento nxc:cartUpdated.
	$product_data = array(
		'product_id'    => $product->get_id(),
		'product_name'  => sanitize_text_field( $item_product->get_name() ),
		'product_slug'  => sanitize_text_field( $product->get_slug() ),
		'product_type'  => sanitize_text_field( $product->get_type() ),
		'variation_id'  => $variation_id,
		'price'         => floatval( $item_product->get_price() ),
		'price_raw'     => $item_product->get_price(),
		'currency'      => get_woocommerce_currency(),
		'quantity'      => $quantity,
		'image_url'     => $item_product->get_image_id() ? esc_url( wp_get_attachment_url( $item_product->get_image_id() ) ) : '',
		'cart_url'      => esc_url( wc_get_cart_url() ),
		'checkout_url'  => esc_url( wc_get_checkout_url() ),
		'cart_count'    => $item_count,
		'cart_total'    => wc_format_decimal( $cart->get_subtotal(), wc_get_price_decimals() ),
	);

	return new WP_REST_Response( array(
		'success'  => true,
		'cart_count' => $item_count,
		'cart_total' => $product_data['cart_total'],
		'product'  => $product_data,
	), 200 );
}

// ================================================================
// 4.  Shortcode — [nxc_free_shipping_bar]
// ================================================================

/**
 * Shortcode per visualizzare una barra di progresso per la spedizione gratuita.
 *
 * Attributi: threshold (minimo per spedizione gratis; se omesso o <= 0 usa
 *            l'opzione admin "Soglia Spedizione Gratuita" e in ultima analisi
 *            una stima dal subtotale corrente),
 *            target_class (selettore del totale carrello, default .cart-subtotal bdi).
 *
 * Esempio: [nxc_free_shipping_bar threshold="99.00"]
 */
function nxc_shortcode_free_shipping_bar( $atts ) {
	if ( ! class_exists( 'WooCommerce' ) || ! WC()->cart ) {
		return '';
	}

	$atts = shortcode_atts( array(
		'threshold'    => '',
		'target_class' => '.cart-subtotal bdi',
	), $atts, 'nxc_free_shipping_bar' );

	// Priorità: attributo shortcode > opzione admin "Soglia Spedizione Gratuita".
	$threshold = ( '' !== $atts['threshold'] ) ? floatval( $atts['threshold'] ) : 0.0;
	if ( $threshold <= 0 ) {
		$nxc_general = get_option( 'nxc_general_settings', array() );
		$threshold   = ( is_array( $nxc_general ) && isset( $nxc_general['shipping_free_threshold'] ) )
			? floatval( $nxc_general['shipping_free_threshold'] )
			: 0.0;
	}
	if ( $threshold <= 0 ) {
		// Nessun threshold configurato: stima ragionevole basata sul subtotale corrente.
		// CONTESTO 'edit' OBBLIGATORIO: senza, get_subtotal() passa da wc_price() e
		// restituisce HTML formattato (es. "1.234,56 €") — l'aritmetica su quella
		// stringa corrompe il valore (vedi PROJECT_RULES 10.1).
		$threshold = WC()->cart->get_subtotal( 'edit' ) + 50;
	}

	// Sempre contesto 'edit' → float (mai la stringa HTML di wc_price()).
	$subtotal = WC()->cart->get_subtotal( 'edit' );
	$progress  = min( 100, ( $subtotal / $threshold ) * 100 );
	$remaining = max( 0, $threshold - $subtotal );
	$is_free   = $subtotal >= $threshold;
	$price_dp  = wc_get_price_decimals();

	$remaining_formatted = wc_price( $remaining );

	// Labels in italiano.
	$label_free      = esc_html__( 'Spedizione Gratuita!', 'nexus-commerce' );
	$label_goal      = esc_html__( 'Obiettivo:', 'nexus-commerce' );
	$label_remain_2  = esc_html__( 'aggiunti per la spedizione gratuita', 'nexus-commerce' );

	// Etichetta ARIA: testo puro (mai HTML di wc_price dentro un attributo).
	$aria_label = $is_free
		? $label_free
		: sprintf( '%1$s %2$s', $label_goal, number_format_i18n( $threshold, $price_dp ) );

	ob_start();
	?>
	<div
		class="nxc-free-shipping-bar"
		role="progressbar"
		aria-valuemin="0"
		aria-valuemax="<?php echo esc_attr( (string) $threshold ); ?>"
		aria-valuenow="<?php echo esc_attr( (string) $subtotal ); ?>"
		aria-label="<?php echo esc_attr( $aria_label ); ?>"
		tabindex="0"
		data-nxc-shipping-threshold="<?php echo esc_attr( (string) $threshold ); ?>"
		data-nxc-shipping-current="<?php echo esc_attr( (string) $subtotal ); ?>"
		data-target-class="<?php echo esc_attr( $atts['target_class'] ); ?>"
		<?php if ( ! $is_free ) : ?>data-nxc-shipping-remaining="<?php echo esc_attr( (string) $remaining ); ?>"<?php endif; ?>
	>
		<div class="nxc-free-shipping-bar__track">
			<div
				class="nxc-free-shipping-bar__fill<?php echo $is_free ? ' nxc-free-shipping-bar__fill--complete' : ''; ?>"
				style="--nxc-shipping-progress: <?php echo esc_attr( number_format( $progress, 2, '.', '' ) ); ?>%;"
			>
				<?php if ( $is_free ) : ?>
					<span class="nxc-free-shipping-bar__text"><?php echo $label_free; ?></span>
				<?php else : ?>
					<span class="nxc-free-shipping-bar__text">
						<?php echo wp_kses_post( $remaining_formatted ); ?>
						<span class="nxc-free-shipping-bar__label"><?php echo esc_html( $label_remain_2 ); ?></span>
					</span>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'nxc_free_shipping_bar', 'nxc_shortcode_free_shipping_bar' );

// ================================================================
// 5.  Frontend Assets — CSS + JS + Inline JS per badge + free shipping
// ================================================================

/**
 * Enqueue gli asset JS/CSS del modulo WooCommerce UX.
 */
function nxc_enqueue_woocommerce_ux_assets() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	// CSS del modulo.
	wp_register_style(
		'nxc-wc-ux-css',
		get_template_directory_uri() . '/assets/css/wc-ux.css',
		array(),
		filemtime( get_template_directory() . '/assets/css/wc-ux.css' ),
		'all'
	);
	wp_enqueue_style( 'nxc-wc-ux-css' );

	// JS del modulo.
	wp_register_script(
		'nxc-wc-ux-js',
		get_template_directory_uri() . '/assets/js/wc-ux.js',
		array(), // Zero jQuery
		filemtime( get_template_directory() . '/assets/js/wc-ux.js' ),
		true
	);

	// Dati passati al JS.
	wp_localize_script( 'nxc-wc-ux-js', 'nxcWcUxConfig', array(
		'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
		'cartCountNonce' => nxc_get_cart_count_nonce(),
		'addCartNonce'  => nxc_get_add_cart_nonce(),
		'restNonce'     => wp_create_nonce( 'wp_rest' ),
		'restUrl'       => esc_url( rest_url( 'nxc/v1/' ) ),
		'cartUrl'       => esc_url( wc_get_cart_url() ),
		'checkoutUrl'   => esc_url( wc_get_checkout_url() ),
		'isCart'        => is_cart(),
		'isCheckout'    => is_checkout(),
		'currency'      => get_woocommerce_currency(),
	) );
	wp_enqueue_script( 'nxc-wc-ux-js' );
}
add_action( 'wp_enqueue_scripts', 'nxc_enqueue_woocommerce_ux_assets', 15 );

// ================================================================
// 6.  AJAX: Aggiungi al Carrello con feedback (compatibilità frontend)
// ================================================================

/**
 * Gestisce la richiesta AJAX per aggiungere al carrello con feedback visivo.
 */
function nxc_ajax_add_to_cart_feedback() {
	header( 'Content-Type: application/json' );

	if ( ! wp_verify_nonce(
		sanitize_text_field( wp_unslash( $_POST['nxc_add_cart_nonce'] ?? '' ) ),
		'nxc_add_cart_nonce'
	) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Nonce non valido.', 'nexus-commerce' ) ), 403 );
		return;
	}

	if ( ! class_exists( 'WooCommerce' ) || ! WC()->cart ) {
		wp_send_json_error( array( 'message' => esc_html__( 'WooCommerce non disponibile.', 'nexus-commerce' ) ), 500 );
		return;
	}

	$product_id = absint( $_POST['product_id'] ?? 0 );
	$quantity   = max( 1, absint( $_POST['quantity'] ?? 1 ) );

	// Mappa attributi variazione (JSON): accetta 'variations' e il legacy 'variation_ids'.
	$variations = array();
	$raw_vars   = isset( $_POST['variations'] )
		? wp_unslash( $_POST['variations'] )
		: ( isset( $_POST['variation_ids'] ) ? wp_unslash( $_POST['variation_ids'] ) : '' );

	if ( is_array( $raw_vars ) ) {
		$variations = $raw_vars;
	} elseif ( is_string( $raw_vars ) && '' !== trim( $raw_vars ) ) {
		$decoded_vars = json_decode( $raw_vars, true );
		if ( is_array( $decoded_vars ) ) {
			$variations = $decoded_vars;
		}
	}

	if ( ! $product_id ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Product ID mancante.', 'nexus-commerce' ) ), 400 );
		return;
	}

	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Prodotto non trovato.', 'nexus-commerce' ) ), 404 );
		return;
	}

	// Risolvi la variazione (solo per prodotti variabili): add_to_cart() richiede
	// un variation_id intero, non la mappa attributi.
	$resolved = nxc_resolve_request_variation( $product, $variations );

	if ( false === $resolved ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Seleziona un\'opzione valida del prodotto.', 'nexus-commerce' ) ) );
		return;
	}

	list( $variation_id, $variation_map ) = $resolved;

	$passed_validation = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation_map );

	if ( ! $passed_validation || false === WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation_map ) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Impossibile aggiungere il prodotto al carrello.', 'nexus-commerce' ) ) );
		return;
	}

	$cart       = WC()->cart;
	$item_count = absint( $cart->get_cart_contents_count() );

	// Per le variazioni usa i dati della variazione (nome/prezzo corretti nel tracking).
	$item_product = $variation_id ? ( wc_get_product( $variation_id ) ?: $product ) : $product;

	wp_send_json_success( array(
		'cart_count' => $item_count,
		'cart_total' => wc_format_decimal( $cart->get_subtotal(), wc_get_price_decimals() ),
		'currency'   => get_woocommerce_currency(),
		'product'    => array(
			'product_id'   => $product->get_id(),
			'product_name' => sanitize_text_field( $item_product->get_name() ),
			'product_slug' => sanitize_text_field( $product->get_slug() ),
			'variation_id' => $variation_id,
			'price'        => floatval( $item_product->get_price() ),
			'currency'     => get_woocommerce_currency(),
			'quantity'     => $quantity,
			'image_url'    => $item_product->get_image_id() ? esc_url( wp_get_attachment_url( $item_product->get_image_id() ) ) : '',
		),
		'added_to_cart_class' => apply_filters( 'nxc_added_to_cart_class', 'added-to-cart' ),
	) );
}
add_action( 'wp_ajax_nxc_add_to_cart_feedback', 'nxc_ajax_add_to_cart_feedback' );
add_action( 'wp_ajax_nopriv_nxc_add_to_cart_feedback', 'nxc_ajax_add_to_cart_feedback' );

/**
 * Restituisce il nonce per l'aggiunta al carrello.
 */
function nxc_get_add_cart_nonce(): string {
	return wp_create_nonce( 'nxc_add_cart_nonce' );
}

// ================================================================
// 7.  Inline JS — Iniezione nonce + config nel footer per badge
// ================================================================

/**
 * Inietta dati JavaScript inline necessari per il badge del carrello e
 * il caricamento iniziale.
 */
function nxc_inject_cart_inline_js() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	$nonce = nxc_get_cart_count_nonce();
	$add_nonce = nxc_get_add_cart_nonce();

	?>
	<script>
	(function() {
		"use strict";

		window.nxcWcUxData = window.nxcWcUxData || {};
		window.nxcWcUxData.cartCountNonce = <?php echo wp_json_encode( $nonce, JSON_UNESCAPED_SLASHES ); ?>;
		window.nxcWcUxData.addCartNonce = <?php echo wp_json_encode( $add_nonce, JSON_UNESCAPED_SLASHES ); ?>;
		window.nxcWcUxData.restUrl = <?php echo wp_json_encode( rest_url( 'nxc/v1/' ), JSON_UNESCAPED_SLASHES ); ?>;
	})();
	</script>
	<?php
}
add_action( 'wp_footer', 'nxc_inject_cart_inline_js', 15 );

// ================================================================
// 8.  Cart Badge Micro-interaction (Vanilla JS ES6+ inline)
// ================================================================

/**
 * Inietta il JS inline per il badge del carrello (animazione + aggiornamento).
 * Questo codice è indipendente da nxc-wc-ux.js e serve anche le pagine
 * dove il JS principale non è caricato.
 */
function nxc_inject_cart_badge_inline() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	?>
	<script>
	(function() {
		"use strict";

		function nxcUpdateCartBadge(count) {
			var badge = document.querySelector('[data-nxc-cart-count]');
			if (!badge) return;

			var prevCount = parseInt(badge.getAttribute('data-nxc-cart-count'), 10);
			if (prevCount === count) return;

			// Aggiorna il count e la visibilità (coerente con nxcInitCartBadge,
			// altrimenti il badge resta nascosto se la pagina è partita a 0).
			badge.setAttribute('data-nxc-cart-count', String(count));
			badge.style.display = count > 0 ? '' : 'none';

			if (count > 0) {
				badge.classList.remove('nxc-badge--empty');
				badge.removeAttribute('aria-hidden');
			} else {
				badge.classList.add('nxc-badge--empty');
				badge.setAttribute('aria-hidden', 'true');
			}

			// Animazione feedback visivo.
			badge.classList.add('nxc-badge-bounce');
			setTimeout(function() {
				badge.classList.remove('nxc-badge-bounce');
			}, 600);

			// Emetti evento nxc:cartUpdated per il sistema di tracking.
			var cartEl = badge.closest('.nxc-cart-link, .cart-contents, a[href*="cart"]');
			var cartUrl = cartEl ? cartEl.getAttribute('href') || '' : '';

			document.dispatchEvent(new CustomEvent('nxc:cartUpdated', {
				detail: {
					cartCount: count,
					prevCount: prevCount,
					cartUrl: cartUrl
				}
			}));
		}

		// Aggiorna al caricamento della pagina.
		function nxcInitCartBadge() {
			var badge = document.querySelector('[data-nxc-cart-count]');
			if (!badge) return;

			var count = badge.getAttribute('data-nxc-cart-count');
			if (!count || count === '0' && badge.classList.contains('nxc-badge--empty')) {
				badge.style.display = 'none';
			} else {
				badge.style.display = '';
			}
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', nxcInitCartBadge);
		} else {
			nxcInitCartBadge();
		}

		window.nxcUpdateCartBadge = nxcUpdateCartBadge;
	})();
	</script>
	<?php
}
add_action( 'wp_footer', 'nxc_inject_cart_badge_inline', 16 );

// ================================================================
// 9.  Free Shipping Bar Inline JS (progressione dinamica)
// ================================================================

/**
 * Inietta JS inline per la barra di spedizione gratuita (aggiornamento dinamico).
 */
function nxc_inject_free_shipping_inline() {
	if ( ! class_exists( 'WooCommerce' ) || ! WC()->cart ) {
		return;
	}
	?>
	<script>
	(function() {
		"use strict";

		function nxcUpdateShippingBar() {
			var bar = document.querySelector('.nxc-free-shipping-bar');
			if (!bar) return;

			var threshold = parseFloat(bar.getAttribute('data-nxc-shipping-threshold'));
			if (!threshold || isNaN(threshold)) return;

			var subtotalEl = document.querySelector(bar.getAttribute('data-target-class') || '.cart-subtotal bdi');
			if (!subtotalEl) return;

			var text = subtotalEl.textContent || subtotalEl.innerText || '';
			var cleaned = text.replace(/[^0-9.,]/g, '');

			// Supporta sia il formato italiano (1.234,56) sia quello
			// anglosassone (1,234.56): l'ultimo separatore trovato è il decimale.
			var lastComma = cleaned.lastIndexOf(',');
			var lastDot = cleaned.lastIndexOf('.');
			var normalized = lastComma > lastDot
				? cleaned.replace(/\./g, '').replace(',', '.')
				: cleaned.replace(/,/g, '');

			var subtotal = parseFloat(normalized);
			if (isNaN(subtotal)) return;

			var progress = Math.min(100, (subtotal / threshold) * 100);
			var fill = bar.querySelector('.nxc-free-shipping-bar__fill');

			if (fill) {
				// Il valore della CSS variable deve includere la percentuale
				// (wc-ux.css: width: var(--nxc-shipping-progress, 0%)).
				fill.style.setProperty('--nxc-shipping-progress', progress.toFixed(2) + '%');

				if (subtotal >= threshold) {
					fill.classList.add('nxc-free-shipping-bar__fill--complete');
					bar.setAttribute('aria-valuenow', String(threshold));
				} else {
					fill.classList.remove('nxc-free-shipping-bar__fill--complete');
					bar.setAttribute('aria-valuenow', subtotal.toFixed(2));
				}
			}
		}

		// Aggiorna dopo il caricamento della pagina.
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', nxcUpdateShippingBar);
		} else {
			nxcUpdateShippingBar();
		}

		// Ascolta l'evento nxc:cartUpdated per aggiornare la barra.
		document.addEventListener('nxc:cartUpdated', function() {
			setTimeout(nxcUpdateShippingBar, 200);
		});
	})();
	</script>
	<?php
}
add_action( 'wp_footer', 'nxc_inject_free_shipping_inline', 17 );
