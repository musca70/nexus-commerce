<?php
/**
 * Nexus Commerce Tracking & DataLayer — GA4, GTM, Meta Pixel, CAPI ready
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/** Nome option per le impostazioni di tracking. */
define( 'NXC_TRACKING_OPTION', 'nxc_tracking_settings' );

/** ID versione del tracking. */
define( 'NXC_TRACKING_VERSION', '2.0.0' );

/* ================================================================ */
/*  1.  DEFAULT OPTIONS                                             */
/* ================================================================ */

/**
 * Restituisce i valori di default per il pannello di tracking.
 *
 * @return array
 */
function nxc_tracking_get_defaults(): array {
	return array(
		'gtm_container_id'       => '',
		'ga4_measurement_id'     => '',
		'google_ads_conversion_id' => '',
		'ga4_api_secret'         => '',
		'meta_pixel_id'          => '',
		'meta_capi_token'        => '',
		'enable_server_side'     => '0',
	);
}

/**
 * Sanifica le impostazioni di tracking salvate dal pannello.
 *
 * @param mixed $input Input grezzo da options.php.
 * @return array
 */
function nxc_sanitize_tracking_settings( $input ): array {
	$input    = is_array( $input ) ? $input : array();
	$defaults = nxc_tracking_get_defaults();

	$clean = array();
	foreach ( array_keys( $defaults ) as $key ) {
		if ( 'enable_server_side' === $key ) {
			$clean[ $key ] = ! empty( $input[ $key ] ) ? '1' : '0';
			continue;
		}
		$clean[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
	}

	return $clean;
}

/**
 * Recupera le impostazioni di tracking con i valori di default.
 *
 * @return array
 */
function nxc_tracking_get_settings(): array {
	$saved = get_option( NXC_TRACKING_OPTION, array() );
	$defaults = nxc_tracking_get_defaults();
	return array_replace_recursive( $defaults, $saved );
}

/* ================================================================ */
/*  2.  ADMIN PAGE — Opzione nxc_tracking_settings                  */
/* ================================================================ */

/**
 * Registra la pagina admin di configurazione tracking.
 */
function nxc_register_tracking_admin_page(): void {
	add_menu_page(
		'Tracking Settings',
		'Tracking',
		'manage_options',
		'nxc-tracking',
		'nxc_render_tracking_admin_page',
		'dashChartPie',
		60
	);
}
add_action( 'admin_menu', 'nxc_register_tracking_admin_page' );

/**
 * Registra i campi dell'option per whitelist WordPress.
 */
function nxc_register_tracking_settings_fields(): void {
	$defaults = nxc_tracking_get_defaults();

	register_setting(
		'nxc_tracking_group',
		NXC_TRACKING_OPTION,
		array(
			'type'              => 'array',
			'default'           => $defaults,
			'sanitize_callback' => 'nxc_sanitize_tracking_settings',
		)
	);

	add_settings_section(
		'nxc_tracking_main',
		'Container & Measurement IDs',
		'__return_empty_string',
		'nxc-tracking'
	);

	add_settings_field(
		'nxc_trk_gtm',
		'GTM Container ID',
		'nxc_tracking_field_text',
		'nxc-tracking',
		'nxc_tracking_main',
		array( 'id' => 'gtm_container_id', 'label' => 'es. GTM-XXXXXX' )
	);

	add_settings_field(
		'nxc_trk_ga4',
		'GA4 Measurement ID',
		'nxc_tracking_field_text',
		'nxc-tracking',
		'nxc_tracking_main',
		array( 'id' => 'ga4_measurement_id', 'label' => 'es. G-XXXXXXXXXX' )
	);

	add_settings_field(
		'nxc_trk_ads',
		'Google Ads Conversion ID (opzionale)',
		'nxc_tracking_field_text',
		'nxc-tracking',
		'nxc_tracking_main',
		array( 'id' => 'google_ads_conversion_id', 'label' => 'es. AW-XXXXXXX' )
	);

	add_settings_section(
		'nxc_tracking_meta',
		'Meta Pixel & CAPI',
		'__return_empty_string',
		'nxc-tracking'
	);

	add_settings_field(
		'nxc_trk_pixel',
		'Meta Pixel ID',
		'nxc_tracking_field_text',
		'nxc-tracking',
		'nxc_tracking_meta',
		array( 'id' => 'meta_pixel_id', 'label' => 'es. 1234567890' )
	);

	add_settings_field(
		'nxc_trk_capi_token',
		'Meta CAPI Access Token',
		'nxc_tracking_field_text',
		'nxc-tracking',
		'nxc_tracking_meta',
		array( 'id' => 'meta_capi_token', 'label' => 'Opzionale — Server-Side' )
	);

	add_settings_field(
		'nxc_trk_ga4_secret',
		'GA4 API Secret (Measurement Protocol)',
		'nxc_tracking_field_text',
		'nxc-tracking',
		'nxc_tracking_meta',
		array( 'id' => 'ga4_api_secret', 'label' => 'Opzionale — obbligatorio per il forward server-side GA4' )
	);

	add_settings_field(
		'nxc_trk_server_side',
		'Abilita Server-Side Forwarding',
		'nxc_tracking_field_checkbox',
		'nxc-tracking',
		'nxc_tracking_meta',
		array( 'id' => 'enable_server_side' )
	);
}
add_action( 'admin_init', 'nxc_register_tracking_settings_fields' );

/**
 * Render del campo text per gli ID.
 *
 * @param array $args Args con 'id'.
 */
function nxc_tracking_field_text( array $args ): void {
	$settings = nxc_tracking_get_settings();
	$value    = esc_attr( isset( $settings[ $args['id'] ] ) ? $settings[ $args['id'] ] : '' );
	$label    = isset( $args['label'] ) ? $args['label'] : '';
	?>
	<input type="text" id="<?php echo esc_attr( $args['id'] ); ?>" name="<?php echo esc_attr( NXC_TRACKING_OPTION ); ?>[<?php echo esc_attr( $args['id'] ); ?>]" value="<?php echo $value; ?>" class="regular-text" />
	<label for="<?php echo esc_attr( $args['id'] ); ?>">
		<?php echo esc_html( $label ); ?>
	</label>
	<?php
}

/**
 * Render del campo checkbox.
 *
 * @param array $args Args con 'id'.
 */
function nxc_tracking_field_checkbox( array $args ): void {
	$settings = nxc_tracking_get_settings();
	$checked  = ! empty( $settings[ $args['id'] ] ) ? 'checked' : '';
	?>
	<input type="checkbox" id="<?php echo esc_attr( $args['id'] ); ?>" name="<?php echo esc_attr( NXC_TRACKING_OPTION ); ?>[<?php echo esc_attr( $args['id'] ); ?>]" value="1" <?php echo esc_attr( $checked ); ?> />
	<label for="<?php echo esc_attr( $args['id'] ); ?>">
		<?php echo esc_html( 'Abilita l\'invio server-side (Meta CAPI / GA4 Measurement Protocol)' ); ?>
	</label>
	<?php
}

/**
 * Renderizza la pagina admin completa.
 */
function nxc_render_tracking_admin_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( 'Accesso non autorizzato.' ) );
	}

	$settings = nxc_tracking_get_settings();
	?>
	<div class="wrap">
		<h1><?php echo esc_html( 'Tracking & DataLayer Settings' ); ?></h1>

		<form method="post" action="options.php">
			<?php
			settings_fields( 'nxc_tracking_group' );
			do_settings_sections( 'nxc-tracking' );
			submit_button( esc_html( 'Salva Impostazioni Tracking' ) );
			?>
		</form>

		<hr />

		<h2><?php echo esc_html( 'Stato Integrazioni' ); ?></h2>
		<table class="widefat">
			<thead>
				<tr>
					<th><?php echo esc_html( 'Servizio' ); ?></th>
					<th><?php echo esc_html( 'Stato' ); ?></th>
					<th><?php echo esc_html( 'ID Configurato' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td><?php echo esc_html( 'GTM' ); ?></td>
					<td><?php echo ! empty( $settings['gtm_container_id'] ) ? esc_html( 'Configurato' ) : esc_html( 'Non configurato' ); ?></td>
					<td><?php echo esc_html( $settings['gtm_container_id'] ); ?></td>
				</tr>
				<tr>
					<td><?php echo esc_html( 'GA4' ); ?></td>
					<td><?php echo ! empty( $settings['ga4_measurement_id'] ) ? esc_html( 'Configurato' ) : esc_html( 'Non configurato' ); ?></td>
					<td><?php echo esc_html( $settings['ga4_measurement_id'] ); ?></td>
				</tr>
				<tr>
					<td><?php echo esc_html( 'Meta Pixel' ); ?></td>
					<td><?php echo ! empty( $settings['meta_pixel_id'] ) ? esc_html( 'Configurato' ) : esc_html( 'Non configurato' ); ?></td>
					<td><?php echo esc_html( $settings['meta_pixel_id'] ); ?></td>
				</tr>
				<tr>
					<td><?php echo esc_html( 'Meta CAPI' ); ?></td>
					<td><?php echo ( ! empty( $settings['meta_capi_token'] ) && '1' === $settings['enable_server_side'] ) ? esc_html( 'Abilitato' ) : esc_html( 'Disabilitato' ); ?></td>
					<td><?php echo ! empty( $settings['meta_capi_token'] ) ? esc_html( 'Configurato' ) : esc_html( '—' ); ?></td>
				</tr>
			</tbody>
		</table>
	</div>
	<?php
}

/* ================================================================ */
/*  3.  GTM / GA4 — Head Script (Google Consent Mode v2 ready)      */
/* ================================================================ */

/**
 * Inietta lo script GTM/GA4 sincrono in wp_head con priorità 2.
 * Rispetta Google Consent Mode v2: utilizza i valori della CMP nativa.
 */
function nxc_inject_gtm_ga4_script(): void {
	$settings = nxc_tracking_get_settings();

	$gtm_id      = trim( $settings['gtm_container_id'] );
	$ga4_id      = trim( $settings['ga4_measurement_id'] );
	$ads_id      = trim( $settings['google_ads_conversion_id'] ?? '' );

	// Nessun ID configurato: esci.
	if ( empty( $gtm_id ) && empty( $ga4_id ) && empty( $ads_id ) ) {
		return;
	}

	?>
<!-- Nexus Commerce — GTM / GA4 Script (Consent Mode v2) -->
<script>
(function() {
	"use strict";

	// 1. Inizializza dataLayer se non esiste.
	window.dataLayer = window.dataLayer || [];

	<?php if ( ! empty( $gtm_id ) ): ?>
	// 2. GTM Container.
	(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});
	var f=d.getElementsByTagName(s)[0],
	j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';
	j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;
	f.parentNode.insertBefore(j,f);
	})(window,document,'script','dataLayer','<?php echo esc_js( $gtm_id ); ?>');
	<?php endif; ?>

	<?php if ( ! empty( $ga4_id ) ): ?>
	// 3. GA4 Measurement (connettore indipendente da GTM).
	window.dataLayer.push({
		'gtag_id': '<?php echo esc_js( $ga4_id ); ?>',
		'config': { '<?php echo esc_js( $ga4_id ); ?>': {} }
	});
	<?php endif; ?>

	<?php if ( ! empty( $ads_id ) ): ?>
	// 4. Google Ads Conversion (connettore indipendente da GTM).
	window.dataLayer.push({
		'gtag_id': '<?php echo esc_js( $ads_id ); ?>',
		'config': { '<?php echo esc_js( $ads_id ); ?>': {} }
	});
	<?php endif; ?>

	// 5. Carica gtag.js SOLO se un GA4 Measurement ID è configurato e il tag
	//    non è già presente (es. caricato da GTM). Usa sempre il GA4 ID: lo
	//    script gtag non accetta ID GTM. Il Consent Mode v2 (impostato dal CMP
	//    inline in wp_head priority 1) mantiene i tag "denied" finché l'utente
	//    non concede il consenso analytics.
	(function() {
		var nxcGa4 = '<?php echo esc_js( $ga4_id ); ?>';
		if (!nxcGa4) {
			return;
		}
		var gtagScripts = document.querySelectorAll('script[src*="googletagmanager.com"], script[src*="google-analytics.com/gtag"], script[src*="analytics.google.org/npa"]');
		if (gtagScripts.length === 0) {
			var s = document.createElement('script');
			s.async = true;
			s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(nxcGa4);
			document.head.appendChild(s);
		}
	})();
})();
</script>
<!-- End Nexus Commerce — GTM / GA4 Script -->
	<?php
}
add_action( 'wp_head', 'nxc_inject_gtm_ga4_script', 2 );

/* ================================================================ */
/*  4.  META PIXEL — Load solo con consenso marketing               */
/* ================================================================ */

/**
 * Inietta il listener per Meta Pixel che si attiva SOLO con il consenso marketing.
 * Lo script fbq() viene richiamato solo dopo event nxc:consentReady con marketing=true.
 */
function nxc_inject_meta_pixel_listener(): void {
	$settings = nxc_tracking_get_settings();
	$pixel_id = trim( $settings['meta_pixel_id'] );

	if ( empty( $pixel_id ) ) {
		return;
	}

	?>
<!-- Nexus Commerce — Meta Pixel Listener (Consent-Gated) -->
<script>
(function() {
	"use strict";

	var nxcPixelId = '<?php echo esc_js( $pixel_id ); ?>';
	// Espone il Pixel ID anche al modulo JS in footer (nxcInitMetaPixel).
	window.nxcPixelId = nxcPixelId;

	// Wrapper sicuro di fbq: se il pixel non e' ancora caricato, l'evento va a
	// vuoto invece di lanciare ReferenceError.
	function nxc_fbq() {
		if (typeof window.fbq === 'function') {
			window.fbq.apply(window.fbq, arguments);
		}
	}

	// Legge il cookie consenso (valore URL-encoded, non httponly).
	function nxc_read_consent_cookie() {
		var cookieName = 'nxc_consent';
		var match = document.cookie.match(new RegExp('(?:^|;\\s*)' + cookieName + '=([^;]+)'));
		if (!match) {
			return null;
		}
		try {
			return JSON.parse(decodeURIComponent(match[1]));
		} catch (err) {
			return null;
		}
	}

	// Inizializza il pixel SOLO dopo il caricamento di fbe.js.
	function nxc_init_pixel() {
		if (typeof window.fbq !== 'function' || window.nxcBlockMetaPixel) {
			return;
		}
		window.fbq('init', nxcPixelId);
		window.fbq('track', 'PageView');
	}

	// Carica lo script Meta Pixel base solo ora (dopo il consenso marketing).
	function nxc_load_meta_pixel() {
		var existing = document.querySelector('script[src*="connect.facebook.net/en_US/fbe.js"]');
		if (existing) {
			nxc_init_pixel();
			return;
		}
		var s = document.createElement('script');
		s.async = true;
		s.src = 'https://connect.facebook.net/en_US/fbe.js';
		s.onload = nxc_init_pixel;
		document.head.appendChild(s);
	}

	// Attiva il pixel se (e solo se) il consenso marketing e' concesso.
	function nxc_maybe_load_pixel(categories) {
		if (categories && categories.marketing) {
			window.nxcBlockMetaPixel = false;
			nxc_load_meta_pixel();
		}
	}

	// 1. Check immediato: il CMP inline (wp_head priority 1) espone
	//    window.nxcConsentData e/o il cookie esiste gia' da visite precedenti.
	//    NB: l'evento nxc:consentReady viene emesso PRIMA di questo script
	//    (priority 1 vs 5), quindi il listener da solo non basterebbe.
	var nxcSavedConsent = (window.nxcConsentData && window.nxcConsentData.consentCookie)
		? window.nxcConsentData.consentCookie
		: nxc_read_consent_cookie();
	nxc_maybe_load_pixel(nxcSavedConsent ? nxcSavedConsent.categories : null);

	// 2. Listener nxc:consentReady (se il CMP ritrasmettesse l'evento).
	document.addEventListener('nxc:consentReady', function(e) {
		var consent = e.detail && e.detail.consentCookie ? e.detail.consentCookie.categories : null;
		nxc_maybe_load_pixel(consent);
	});

	// 3. Listener nxc:consentUpdated: la CMP emette detail.consentState.
	document.addEventListener('nxc:consentUpdated', function(e) {
		var newConsent = e.detail && (e.detail.consentState || e.detail.categories)
			? (e.detail.consentState || e.detail.categories)
			: null;
		if (newConsent && newConsent.marketing) {
			window.nxcBlockMetaPixel = false;
			nxc_load_meta_pixel();
		} else {
			// Marketing revocato: blocca i nuovi track (fbq resta in pagina).
			window.nxcBlockMetaPixel = true;
		}
	});

	window.nxcBlockMetaPixel = window.nxcBlockMetaPixel || false;
	window.nxcGetPixelId = function() { return nxcPixelId; };
	window.nxc_fbq_raw = nxc_fbq;
})();
</script>
<!-- End Nexus Commerce — Meta Pixel Listener -->
	<?php
}
add_action( 'wp_head', 'nxc_inject_meta_pixel_listener', 5 );

/* ================================================================ */
/*  5.  DATAYER — Dati WooCommerce standard                       */
/* ================================================================ */

/**
 * Costruisce il dataLayer oggetto prodotto per GA4 Ecommerce + Meta.
 *
 * @param WC_Product|int $product Prodotto o ID ordine.
 * @return array
 */
function nxc_build_product_datalayer( $product ): array {
	if ( $product instanceof WC_Product ) {
		$p = $product;
	} elseif ( is_numeric( $product ) ) {
		$p = wc_get_product( absint( $product ) );
	} else {
		return array();
	}

	if ( ! $p ) {
		return array();
	}

	// GA4 Ecommerce format (standard).
	$item = array(
		'item_id'    => strval( $p->get_id() ),
		'item_name'  => sanitize_text_field( $p->get_name() ),
		'item_brand' => sanitize_text_field( $p->get_attribute( 'brand' ) ?: $p->get_shipping_class() ),
		'price'      => floatval( $p->get_price() ),
		'currency'   => get_woocommerce_currency(),
		'quantity'   => 1,
	);

	// Category per GA4.
	$categories = $p->get_category_ids();
	if ( ! empty( $categories ) ) {
		$cat_names  = array();
		foreach ( $categories as $cat_id ) {
			$cat = get_term_by( 'id', absint( $cat_id ), 'product_cat' );
			if ( $cat && ! is_wp_error( $cat ) ) {
				$cat_names[] = sanitize_text_field( $cat->name );
			}
		}
		if ( ! empty( $cat_names ) ) {
			$item['item_category']  = implode( ' > ', $cat_names );
			$item['item_category2'] = esc_html( count( $cat_names ) > 1 ? array_pop( $cat_names ) : '' );
		}
	}

	// Image URL per Meta ViewContent.
	$image_id   = $p->get_image_id();
	$item['image_url'] = $image_id ? esc_url( wp_get_attachment_url( $image_id ) ) : '';

	// SKU opzionale.
	$sku = $p->get_sku();
	if ( $sku ) {
		$item['sku'] = sanitize_text_field( $sku );
	}

	return array(
		'product' => $item,
		'products' => array( $item ),
	);
}

/**
 * Restituisce il dataLayer per il checkout (GA4 begin_checkout).
 *
 * @param WC_Cart|WCVoid $cart
 * @return array
 */
function nxc_build_checkout_datalayer( $cart = null ): array {
	if ( ! $cart ) {
		$cart = WC()->cart;
	}

	if ( ! $cart || ! method_exists( $cart, 'get_contents' ) ) {
		return array();
	}

	$items = array();

	foreach ( $cart->get_contents() as $cart_item ) {
		$product = $cart_item['data'];
		if ( ! $product || ! $product instanceof WC_Product ) {
			continue;
		}

		$qty = absint( $cart_item['quantity'] );

		$items[] = array(
			'item_id'    => strval( $product->get_id() ),
			'item_name'  => sanitize_text_field( $product->get_name() ),
			'price'      => floatval( $product->get_price() ),
			'currency'   => get_woocommerce_currency(),
			'quantity'   => $qty,
		);
	}

	return array(
		'checkout' => array(
			'value'    => floatval( WC()->cart->get_subtotal() ),
			'currency' => get_woocommerce_currency(),
			'total'    => floatval( WC()->cart->get_total() ),
			'items'    => $items,
		),
		'products' => $items,
	);
}

/* ================================================================ */
/*  6.  FRONTEND EVENTS — GA4 Ecommerce + Meta Pixel              */
/* ================================================================ */

/**
 * Genera un event_id univoco per la deduplicazione client/server.
 *
 * @return string UUID v4.
 */
function nxc_generate_event_id(): string {
	return wp_generate_uuid4();
}

/**
 * Restituisce l'event_id corrente (o ne genera uno nuovo).
 *
 * @param string|null $existing Event ID esistente.
 * @return string
 */
function nxc_get_or_create_event_id( $existing = null ): string {
	if ( $existing && is_string( $existing ) && ! empty( $existing ) ) {
		return sanitize_text_field( $existing );
	}
	return nxc_generate_event_id();
}

/**
 * Costruisce i dati frontend per il modulo JS di tracking (view_item /
 * begin_checkout preprocessati lato PHP).
 *
 * Vengono passati a `nxcTrackingConfig` tramite wp_localize_script: il
 * tracking avviene nel modulo JS enqueued (assets/js/tracking-datalayer.js),
 * gated dal consenso CMP. Il vecchio script inline in wp_head era un
 * duplicato non gated dal consenso (doppi eventi + violation GDPR).
 *
 * @return array Dati dataLayer ({product, products} oppure {checkout, products}).
 */
function nxc_get_frontend_tracking_data(): array {
	if ( is_singular( 'product' ) && get_queried_object_id() ) {
		return nxc_build_product_datalayer( get_queried_object_id() );
	}

	if ( function_exists( 'is_woocommerce' ) && is_woocommerce() && ( is_cart() || is_checkout() ) ) {
		return nxc_build_checkout_datalayer();
	}

	return array();
}

/* ================================================================ */
/*  7.  PRODUCT PAGE — DataLayer JSON-LD + Data Attributes         */
/* ================================================================ */

/**
 * Inietta data-layer come JSON-LD + custom data attributes sui prodotti.
 *
 * I hook non passano l'ID prodotto (accepted_args = 0): viene risolto dal
 * loop corrente. Senza default su $product_id la chiamata genera un
 * ArgumentCountError (fatal) su ogni card prodotto.
 *
 * @param int $product_id Product ID (opzionale).
 */
function nxc_inject_product_datalayer_attributes( $product_id = 0 ): void {
	$product_id = $product_id ? absint( $product_id ) : absint( get_the_ID() );

	if ( ! $product_id || ! class_exists( 'WC_Product' ) ) {
		return;
	}

	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		return;
	}

	$datalayer = nxc_build_product_datalayer( $product );
	if ( empty( $datalayer['product'] ) ) {
		return;
	}

	// JSON-LD: JSON_HEX_TAG/AMP escapano < > & in \uXXXX rendendo l'output
	// sicuro dentro il tag <script> senza corrompere il JSON (htmlspecialchars
	// invece produce entità HTML illegittime dentro il JSON-LD).
	$ld_json = wp_json_encode( $datalayer, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
	echo "\n" . '<script type="application/ld+json" id="nxc-product-datalayer-' . $product_id . '">' . $ld_json . '</script>' . "\n";

	// Data attributes sulle card prodotto: lo script gira a DOM ready (l'hook
	// fired durante il rendering, prima che la card esista nel DOM) e il JSON
	// con JSON_HEX_APOS/QUOT è sicuro dentro la stringa JS single-quoted.
	$js_data = wp_json_encode( $datalayer, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	$script   = "\n<script>\n";
	$script .= "document.addEventListener('DOMContentLoaded', function() {\n";
	$script .= "  var els = document.querySelectorAll('[data-product_id=\"{$product_id}\"]');\n";
	$script .= "  for (var i = 0; i < els.length; i++) {\n";
	$script .= "    els[i].setAttribute('data-nxc-product-datalayer', '" . $js_data . "');\n";
	$script .= "  }\n";
	$script .= "});\n";
	$script .= "</script>\n";

	echo $script;
}
add_action( 'woocommerce_shop_loop_item_title', 'nxc_inject_product_datalayer_attributes', 10, 0 );
add_action( 'woocommerce_single_product_summary', 'nxc_inject_product_datalayer_attributes', 5, 0 );

/* ================================================================ */
/*  8.  CHECKOUT / THANK-YOU PAGE — Order DataLayer               */
/* ================================================================ */

/**
 * Inietta i dati dell'ordine sulla thank-you page nel dataLayer.
 */
function nxc_inject_order_datalayer(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}

	if ( ! is_order_received_page() ) {
		return;
	}

	$order_id = absint( get_query_var( 'order-received' ) );
	if ( ! $order_id && WC()->session ) {
		$order_id = absint( WC()->session->get( 'order_awaiting_payment' ) );
	}

	if ( ! $order_id ) {
		return;
	}

	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return;
	}

	// Anti-duplicato: verifica flag _nxc_tracked.
	$already_tracked = get_post_meta( $order_id, '_nxc_tracked', true );
	if ( $already_tracked ) {
		return;
	}

	$items = array();
	foreach ( $order->get_items() as $item ) {
		$product = $item->get_product();
		if ( ! $product ) {
			continue;
		}

		$items[] = array(
			'product_id' => absint( $product->get_id() ),
			'name'       => sanitize_text_field( $product->get_name() ),
			'quantity'   => absint( $item->get_quantity() ),
			'line_total' => floatval( $item->get_total() ),
			'line_subtotal' => floatval( $item->get_subtotal() ),
		);
	}

	$order_data = array(
		'id'       => $order_id,
		'total'    => floatval( $order->get_total() ),
		'tax'      => floatval( $order->get_total_tax() ),
		'shipping' => floatval( $order->get_shipping_total() ),
		'currency' => get_woocommerce_currency(),
		'items'    => $items,
	);

	$json = wp_json_encode( $order_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

	// Meta tag per l'ordine (il JS frontend lo legge come meta[name="order-data"]).
	echo "\n" . '<meta name="order-data" content="' . esc_attr( $json ) . '">' . "\n";

	// Evento GA4 Ecommerce nel dataLayer: senza la chiave "event" il tag non
	// lo riconosce come purchase. Items in formato GA4 (item_id/item_name/...).
	$ga4_items = array();
	foreach ( $items as $item ) {
		$ga4_items[] = array(
			'item_id'   => strval( $item['product_id'] ),
			'item_name' => $item['name'],
			'price'     => $item['line_total'],
			'quantity'  => $item['quantity'],
		);
	}

	$purchase_event = array(
		'event'          => 'purchase',
		'transaction_id' => strval( $order_id ),
		'value'          => $order_data['total'],
		'currency'       => $order_data['currency'],
		'shipping'       => $order_data['shipping'],
		'tax'            => $order_data['tax'],
		'items'          => $ga4_items,
	);

	$purchase_json = wp_json_encode( $purchase_event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
	echo "\n<script>\nwindow.dataLayer = window.dataLayer || [];\nwindow.dataLayer.push(" . $purchase_json . ");\n</script>\n";

	// Segna l'ordine come tracciato (anti-duplicato).
	update_post_meta( $order_id, '_nxc_tracked', '1' );
}
add_action( 'woocommerce_thankyou', 'nxc_inject_order_datalayer', 20 );

/* ================================================================ */
/*  10.  REST API — /wp-json/nxc/v1/track                            */
/* ================================================================ */

/**
 * Registra l'endpoint REST API per il tracking server-side.
 */
function nxc_register_tracking_rest_routes(): void {
	register_rest_route(
		'nxc/v1',
		'/track',
		array(
			'methods'             => 'POST',
			'callback'            => 'nxc_handle_tracking_endpoint',
			'permission_callback' => 'nxc_tracking_endpoint_permissions',
			'args'              => array(
				'event'       => array(
					'required'    => true,
					'type'        => 'string',
					'validate_callback' => function( $param ) {
						return is_string( $param ) && ! empty( $param );
					},
				),
				'event_id'    => array(
					'required'    => false,
					'type'        => 'string',
				),
				'properties'  => array(
					'required'    => false,
					'type'        => 'object',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'nxc_register_tracking_rest_routes' );

/**
 * Verifica la permesso per l'endpoint di tracking.
 * Richiede un nonce valido.
 *
 * @param WP_REST_Request $request Richiesta REST.
 * @return true|WP_Error
 */
function nxc_tracking_endpoint_permissions( $request ) {
	$nonce = $request->get_header( 'x-wp-nonce' );
	if ( ! $nonce || ! wp_verify_nonce( sanitize_text_field( $nonce ), 'nxc_tracking_nonce' ) ) {
		return new WP_Error(
			'nxc_tracking_forbidden',
			esc_html( 'Autenticazione non valida.' ),
			array( 'status' => 403 )
		);
	}
	return true;
}

/**
 * Gestisce la richiesta di tracking server-side.
 * Inoltra gli eventi a Meta CAPI e/o GA4 Measurement Protocol.
 *
 * @param WP_REST_Request $request Richiesta REST.
 * @return WP_REST_Response
 */
function nxc_handle_tracking_endpoint( $request ): WP_REST_Response {
	$event    = sanitize_text_field( $request->get_param( 'event' ) );
	$event_id = sanitize_text_field( $request->get_param( 'event_id' ) ?: nxc_generate_event_id() );
	$properties = $request->get_param( 'properties' );

	if ( ! $properties || ! is_array( $properties ) ) {
		$properties = array();
	}

	$properties['event_id'] = $event_id;
	$properties['source']   = 'nxc-commerce';

	// Controlla il consenso prima di procedere con Meta CAPI / GA4 MP.
	$consent = nxc_check_tracking_consent();
	if ( ! $consent['analytics'] ) {
		return new WP_REST_Response(
			array( 'success' => false, 'message' => 'Consenso analytics non concesso.' ),
			403
		);
	}

	$settings = nxc_tracking_get_settings();
	$result = array( 'success' => true, 'event' => $event, 'event_id' => $event_id );

	// Forward a Meta CAPI se abilitato.
	if ( '1' === $settings['enable_server_side'] && ! empty( $settings['meta_capi_token'] ) ) {
		nxc_forward_to_meta_capi( $settings, $event, $event_id, $properties );
		$result['meta_capi'] = 'forwarded';
	}

	// Forward a GA4 Measurement Protocol se abilitato.
	if ( ! empty( $settings['ga4_measurement_id'] ) ) {
		nxc_forward_to_ga4_mp( $settings, $event, $event_id, $properties );
		$result['ga4_mp'] = 'forwarded';
	}

	return new WP_REST_Response( $result, 200 );
}

/* ================================================================ */
/*  11.  SERVER-SIDE FORWARDING — Meta CAPI + GA4 MP              */
/* ================================================================ */

/**
 * Verifica che il consenso necessario per il tracking server-side sia concesso.
 *
 * Riusa nxc_cmp_get_cookie_consent() (decode URL-encoded del cookie nxc_consent,
 * valore non valido come JSON grezzo per RFC 6265).
 *
 * @return array ['marketing' => bool, 'analytics' => bool]
 */
function nxc_check_tracking_consent(): array {
	$consent = function_exists( 'nxc_cmp_get_cookie_consent' ) ? nxc_cmp_get_cookie_consent() : null;

	if ( is_array( $consent ) && isset( $consent['categories'] ) ) {
		return array(
			'marketing' => ! empty( $consent['categories']['marketing'] ),
			'analytics' => ! empty( $consent['categories']['analytics'] ),
		);
	}

	// Default: tutto negato.
	return array( 'marketing' => false, 'analytics' => false );
}

/**
 * Inoltra un evento a Meta Conversions API.
 *
 * @param array $settings Impostazioni di tracking.
 * @param string $event Nome dell'evento Meta.
 * @param string $event_id Event ID univoco.
 * @param array $properties Proprietà dell'evento.
 */
function nxc_forward_to_meta_capi( array $settings, string $event, string $event_id, array $properties ): void {
	$pixel_id   = trim( $settings['meta_pixel_id'] );
	$capi_token = trim( $settings['meta_capi_token'] );

	if ( empty( $pixel_id ) || empty( $capi_token ) ) {
		return;
	}

	// Check del consenso marketing.
	$consent_state = nxc_check_tracking_consent();
	if ( ! $consent_state['marketing'] ) {
		return; // Non inviare senza consenso marketing.
	}

	// Mappa eventi GA4 → Meta.
	$event_map = array(
		'view_item'        => 'ViewContent',
		'ViewContent'      => 'ViewContent',
		'add_to_cart'      => 'AddToCart',
		'AddToCart'        => 'AddToCart',
		'begin_checkout'   => 'InitiateCheckout',
		'InitiateCheckout' => 'InitiateCheckout',
		'purchase'         => 'Purchase',
		'Purchase'         => 'Purchase',
	);

	$meta_event = $event_map[ $event ] ?? $event;

	// Items → contents in formato CAPI (id + quantita').
	$contents = array();
	if ( isset( $properties['items'] ) && is_array( $properties['items'] ) ) {
		foreach ( $properties['items'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$contents[] = array(
				'id'  => isset( $item['item_id'] ) ? sanitize_text_field( strval( $item['item_id'] ) ) : '',
				'qty' => isset( $item['quantity'] ) ? max( 1, absint( $item['quantity'] ) ) : 1,
			);
		}
	}

	// user_data: IP e User-Agent in chiaro (Meta li hashata lato server);
	// i campi hashati sono riservati a em/ph, qui non raccolti.
	$user_data = array();
	if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
		$user_data['client_ip_address'] = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}
	if ( isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
		$user_data['client_user_agent'] = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
	}

	$custom_data = array(
		'currency' => sanitize_text_field( $properties['currency'] ?? 'EUR' ),
	);
	if ( isset( $properties['value'] ) ) {
		$custom_data['value'] = floatval( $properties['value'] );
	}
	if ( ! empty( $contents ) ) {
		$custom_data['contents'] = $contents;
	}

	// event_source_url: URL reale della pagina se inviato dal client.
	$source_url = ! empty( $properties['page_url'] )
		? esc_url_raw( $properties['page_url'] )
		: esc_url_raw( home_url( '/' ) );

	// Schema ufficiale Graph API: { data: [ { event_name, event_time, event_id,
	// action_source, event_source_url, user_data, custom_data } ] }. Il campo
	// event_id abilita la deduplicazione con il pixel browser.
	$payload = array(
		'data' => array(
			array(
				'event_name'       => $meta_event,
				'event_time'       => time(),
				'event_id'         => $event_id,
				'action_source'    => 'website',
				'event_source_url' => $source_url,
				'user_data'        => $user_data,
				'custom_data'      => $custom_data,
			),
		),
	);

	// Invia la richiesta a Meta CAPI.
	$response = wp_remote_post(
		'https://graph.facebook.com/v18.0/' . $pixel_id . '/events',
		array(
			'timeout' => 5,
			'body'    => wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $capi_token,
			),
			'method'  => 'POST',
		)
	);

	// Logga errore in debug.
	if ( is_wp_error( $response ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[nxc CAPI] Errore invio evento ' . $event . ': ' . $response->get_error_message() );
	}
}

/**
 * Inoltra un evento a GA4 Measurement Protocol.
 *
 * @param array $settings Impostazioni di tracking.
 * @param string $event Nome dell'evento GA4.
 * @param string $event_id Event ID univoco.
 * @param array $properties Proprietà dell'evento.
 */
function nxc_forward_to_ga4_mp( array $settings, string $event, string $event_id, array $properties ): void {
	$measurement_id = trim( $settings['ga4_measurement_id'] );
	if ( empty( $measurement_id ) ) {
		return;
	}

	// Check del consenso analytics.
	$consent_state = nxc_check_tracking_consent();
	if ( ! $consent_state['analytics'] ) {
		return; // Non inviare senza consenso analytics.
	}

	// Il Measurement Protocol GA4 richiede l'API Secret: senza, la richiesta
	// verrebbe sempre rifiutata (401).
	$api_secret = trim( $settings['ga4_api_secret'] ?? '' );
	if ( empty( $api_secret ) ) {
		return;
	}

	// GA4 Measurement Protocol endpoint.
	$endpoint = 'https://www.google-analytics.com/mp/collect?measurement_id=' . rawurlencode( $measurement_id ) . '&api_secret=' . rawurlencode( $api_secret );

	// Recupera user info per il client_id pseudonimo (privacy-friendly).
	$user_ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$user_ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

	$payload = array(
		'client_id' => hash( 'sha256', $user_ip . '|' . $user_ua ),
		'events'    => array(
			array(
				'name'      => $event,
				'params'    => array(
					'event_id'   => sanitize_text_field( $event_id ),
					'currency'   => sanitize_text_field( $properties['currency'] ?? 'EUR' ),
					'value'      => floatval( $properties['value'] ?? 0 ),
					'transaction_id' => isset( $properties['transaction_id'] ) ? sanitize_text_field( strval( $properties['transaction_id'] ) ) : '',
					'items'      => isset( $properties['items'] ) ? array_values( array_map( function( $i ) {
						return array(
							'item_id'    => isset( $i['item_id'] ) ? sanitize_text_field( strval( $i['item_id'] ) ) : '',
							'item_name'  => isset( $i['item_name'] ) ? sanitize_text_field( strval( $i['item_name'] ) ) : '',
							'price'      => floatval( $i['price'] ?? 0 ),
							'quantity'   => absint( $i['quantity'] ?? 1 ),
							'item_brand' => isset( $i['item_brand'] ) ? sanitize_text_field( strval( $i['item_brand'] ) ) : '',
							'item_category' => isset( $i['item_category'] ) ? sanitize_text_field( strval( $i['item_category'] ) ) : '',
						);
					}, $properties['items'] ) ) : array(),
				),
			),
		),
	);

	// user_id solo per utenti loggati (un valore null verrebbe scartato da GA4).
	if ( get_current_user_id() ) {
		$payload['user_id'] = (string) get_current_user_id();
	}

	// Invia la richiesta a GA4 Measurement Protocol.
	$response = wp_remote_post(
		$endpoint,
		array(
			'timeout' => 5,
			'body'    => wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'headers' => array( 'Content-Type' => 'application/json' ),
			'method'  => 'POST',
		)
	);

	// Logga errore in debug (current_user_can non funziona in contesto REST).
	if ( is_wp_error( $response ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		error_log( '[nxc GA4 MP] Errore invio evento ' . $event . ': ' . $response->get_error_message() );
	}
}

/* ================================================================ */
/*  12.  AJAX HANDLER — NXC AJAX add-to-cart tracking              */
/* ================================================================ */

/**
 * Gestisce un evento AJAX add-to-cart (se abilitato).
 */
function nxc_ajax_tracking_handler(): void {
	if ( ! isset( $_POST['nxc_tracking_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nxc_tracking_nonce'] ) ), 'nxc_tracking_nonce' )
	) {
		wp_send_json_error( array( 'message' => 'Nonce non valido.' ), 403 );
		return;
	}

	$product_id = absint( $_POST['product_id'] ?? 0 );
	$quantity   = absint( $_POST['quantity'] ?? 1 );

	if ( ! $product_id ) {
		wp_send_json_error( array( 'message' => 'Product ID mancante.' ), 400 );
		return;
	}

	$product = wc_get_product( $product_id );
	if ( ! $product ) {
		wp_send_json_error( array( 'message' => 'Prodotto non trovato.' ), 404 );
		return;
	}

	$event_id  = nxc_generate_event_id();
	$event     = 'add_to_cart';
	$properties = array(
		'product_id' => $product_id,
		'product_name' => sanitize_text_field( $product->get_name() ),
		'price'      => floatval( $product->get_price() ),
		'currency'   => get_woocommerce_currency(),
		'quantity'   => $quantity,
		'event_id'   => $event_id,
	);

	$settings = nxc_tracking_get_settings();

	// Invia a Meta CAPI se abilitato e con consenso.
	if ( '1' === $settings['enable_server_side'] && ! empty( $settings['meta_capi_token'] ) ) {
		nxc_forward_to_meta_capi( $settings, $event, $event_id, $properties );
	}

	// Invia a GA4 MP se abilitato e con consenso.
	if ( ! empty( $settings['ga4_measurement_id'] ) ) {
		nxc_forward_to_ga4_mp( $settings, $event, $event_id, $properties );
	}

	wp_send_json_success( array( 'event_id' => $event_id ) );
}
add_action( 'wp_ajax_nxc_track_event', 'nxc_ajax_tracking_handler' );
add_action( 'wp_ajax_nopriv_nxc_track_event', 'nxc_ajax_tracking_handler' );

/* ================================================================ */
/*  13.  ENQUEUE ASSETS — JS del modulo tracking                  */
/* ================================================================ */

/**
 * Enqueue il JS del tracking frontend se almeno un ID (GA4/GTM/Meta) e config.
 *
 * Il modulo JS e' ora l'unica implementazione di tracking frontend (il vecchio
 * script inline duplicato in wp_head e' stato rimosso): riceve via
 * wp_localize_script URL REST, nonce, pixel ID e i dati dataLayer preprocessati.
 */
function nxc_enqueue_tracking_assets(): void {
	$settings = nxc_tracking_get_settings();
	$ga4_id   = trim( $settings['ga4_measurement_id'] );
	$pixel_id = trim( $settings['meta_pixel_id'] );

	// Nessun servizio configurato: non enqueueare nulla.
	if ( empty( $ga4_id ) && empty( $pixel_id ) ) {
		return;
	}

	// JS del tracking frontend.
	wp_register_script(
		'nxc-tracking-server',
		get_template_directory_uri() . '/assets/js/tracking-datalayer.js',
		array(),
		NXC_TRACKING_VERSION,
		true
	);

	wp_localize_script( 'nxc-tracking-server', 'nxcTrackingConfig', array(
		'ajaxUrl'    => esc_url( rest_url( 'nxc/v1/track' ) ),
		'nonce'      => wp_create_nonce( 'nxc_tracking_nonce' ),
		'ga4Id'      => $ga4_id,
		'pixelId'    => $pixel_id,
		'serverSide' => '1' === $settings['enable_server_side'],
		'dataLayer'  => nxc_get_frontend_tracking_data(),
	) );

	wp_enqueue_script( 'nxc-tracking-server' );
}
add_action( 'wp_enqueue_scripts', 'nxc_enqueue_tracking_assets', 15 );
