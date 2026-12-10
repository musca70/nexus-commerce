<?php
/**
 * Nexus Commerce — Theme Options (unified admin panel).
 *
 * Single admin page "Nexus Commerce" with 4 tabs:
 *   1. Generale & Brand
 *   2. GDPR & Consenso
 *   3. Tracking & CAPI
 *   4. Performance & Sicurezza
 *
 * Separate subpages: Newsletter, Recupero Carrelli, Analytics.
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// ============================================================================
// 1.  Menu Registration + Tab Routing
// ============================================================================

/**
 * Registra la voce di menu principale "Nexus Commerce".
 */
function nxc_register_theme_options_menu(): void {
    add_menu_page(
        esc_html__( 'Nexus Commerce', 'nexus-commerce' ),
        esc_html__( 'Nexus', 'nexus-commerce' ),
        'manage_options',
        'nexus-commerce',
        'nxc_render_theme_options_page',
        'dashicons-store',
        58
    );
}
add_action( 'admin_menu', 'nxc_register_theme_options_menu' );

/**
 * Enqueue admin CSS on the nexus-commerce main page AND all submenu pages.
 */
function nxc_enqueue_admin_options_css(): void {
    $screen = get_current_screen();
    if ( ! $screen ) {
        return;
    }

    // NB: i sottomenu di add_submenu_page('nexus-commerce', ..., $slug) hanno
    // screen id "{parent}_page_{slug}", NON "toplevel_page_{slug}" (quello
    // pattern vale solo per le pagine di primo livello): con gli id originali
    // il CSS non veniva mai caricato su Newsletter/Carrelli/Analytics.
    $screen_ids = array(
        'toplevel_page_nexus-commerce',
        'nexus-commerce_page_nxc-newsletter',
        'nexus-commerce_page_nxc-abandoned-carts',
        'nexus-commerce_page_nxc-store-analytics',
    );

    if ( ! in_array( $screen->id, $screen_ids, true ) ) {
        return;
    }

    wp_enqueue_style(
        'nxc-admin-options-css',
        get_template_directory_uri() . '/assets/css/admin-options.css',
        array(),
        filemtime( get_template_directory() . '/assets/css/admin-options.css' )
    );
}
add_action( 'admin_enqueue_scripts', 'nxc_enqueue_admin_options_css' );

/**
 * Get the current tab from the query string (default: 'general').
 *
 * @return string
 */
function nxc_get_current_tab(): string {
    $tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general';
    $allowed = array( 'general', 'gdpr', 'tracking', 'performance' );
    return in_array( $tab, $allowed, true ) ? $tab : 'general';
}

// ============================================================================
// 2.  REGISTER SETTINGS (WordPress Settings API)
// ============================================================================

/**
 * Registra tutti i gruppi di impostazioni e i campi per le 4 schede.
 */
function nxc_register_theme_options_fields(): void {
    /* —– General & Brand —– */
    register_setting( 'nxc_general_group', 'nxc_general_settings', 'nxc_sanitize_general_settings' );

    add_settings_section( 'nxc_general_main', esc_html__( 'Brand & Informazioni Aziendali', 'nexus-commerce' ), '__return_empty_string', 'nexus-commerce-general' );

    add_settings_field( 'nxc_social_business_name', esc_html__( 'Ragione Sociale', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-general', 'nxc_general_main', array( 'id' => 'social_business_name', 'label' => esc_html__( 'Nome visualizzato nello Schema JSON-LD Organization.', 'nexus-commerce' ) ) );
    add_settings_field( 'nxc_social_logo_url',   esc_html__( 'Logo URL', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-general', 'nxc_general_main', array( 'id' => 'social_logo_url', 'label' => esc_html__( 'URL del logo (PNG/SVG). Usato nell\'Organization JSON-LD.', 'nexus-commerce' ) ) );
    add_settings_field( 'nxc_social_phone',      esc_html__( 'Telefono Assistenza', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-general', 'nxc_general_main', array( 'id' => 'social_phone', 'label' => esc_html__( 'Numero di telefono per il ContactPoint JSON-LD.', 'nexus-commerce' ) ) );
    add_settings_field( 'nxc_social_email',      esc_html__( 'Email Assistenza', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-general', 'nxc_general_main', array( 'id' => 'social_email', 'label' => esc_html__( 'Email di assistenza per il ContactPoint JSON-LD.', 'nexus-commerce' ) ) );

    // Social profiles — synced with seo-schema.php nxc_get_social_profiles().
    $social_fields = array(
        'social_facebook'  => array( 'label' => 'Facebook',  'prefix' => 'https://facebook.com/' ),
        'social_twitter'   => array( 'label' => 'X / Twitter', 'prefix' => 'https://twitter.com/' ),
        'social_instagram' => array( 'label' => 'Instagram', 'prefix' => 'https://instagram.com/' ),
        'social_linkedin'  => array( 'label' => 'LinkedIn',  'prefix' => 'https://linkedin.com/company/' ),
        'social_youtube'   => array( 'label' => 'YouTube',   'prefix' => 'https://youtube.com/' ),
    );
    foreach ( $social_fields as $field_id => $info ) {
        add_settings_field( $field_id, esc_html( $info['label'] ), 'nxc_render_text_field', 'nexus-commerce-general', 'nxc_general_main', array( 'id' => $field_id, 'label' => esc_html( $info['label'] ) . ' — ' . esc_html__( 'Link profilo social (sameAs JSON-LD).', 'nexus-commerce' ), 'prefix' => $info['prefix'] ) );
    }

    // Free shipping threshold — synced with elementor-woocommerce.php [nxc_free_shipping_bar].
    add_settings_field( 'nxc_shipping_free_threshold', esc_html__( 'Soglia Spedizione Gratuita', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-general', 'nxc_general_main', array( 'id' => 'shipping_free_threshold', 'label' => esc_html__( 'Importo minimo per spedizione gratuita (usato da [nxc_free_shipping_bar]).', 'nexus-commerce' ), 'type' => 'number', 'step' => '0.01' ) );

    /* —– GDPR & Consent —– */
    register_setting( 'nxc_gdpr_group', 'nxc_consent_settings', 'nxc_sanitize_gdpr_settings' );

    add_settings_section( 'nxc_gdpr_main', esc_html__( 'Banner CMP', 'nexus-commerce' ), '__return_empty_string', 'nexus-commerce-gdpr' );

    add_settings_field( 'nxc_consent_title',              esc_html__( 'Titolo Banner', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'title' ) );
    add_settings_field( 'nxc_consent_description',        esc_html__( 'Testo Informative', 'nexus-commerce' ), 'nxc_render_textarea_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'description' ) );
    add_settings_field( 'nxc_consent_position',           esc_html__( 'Posizione Banner', 'nexus-commerce' ), 'nxc_render_select_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'position', 'options' => array( 'bottom' => 'In fondo', 'top' => 'In alto', 'floating' => 'Fluttuante' ) ) );
    add_settings_field( 'nxc_consent_policy_version',     esc_html__( 'Versione Policy', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'policy_version', 'label' => esc_html__( 'Versione della privacy policy (es. 1.0).', 'nexus-commerce' ) ) );
    add_settings_field( 'nxc_consent_link_privacy',       esc_html__( 'Link Informative Privacy', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'link_privacy' ) );
    add_settings_field( 'nxc_consent_btn_accept',         esc_html__( 'Pulsante Accetta', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'btn_accept' ) );
    add_settings_field( 'nxc_consent_btn_reject',         esc_html__( 'Pulsante Rifiuta', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'btn_reject' ) );
    add_settings_field( 'nxc_consent_btn_customize',      esc_html__( 'Pulsante Personalizza', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'btn_customize' ) );
    add_settings_field( 'nxc_consent_btn_close',          esc_html__( 'Pulsante Chiudi', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'btn_close' ) );
    add_settings_field( 'nxc_consent_btn_open',           esc_html__( 'Pulsante Riapri (flottante)', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'btn_open' ) );
    add_settings_field( 'nxc_consent_theme',              esc_html__( 'Tema Banner', 'nexus-commerce' ), 'nxc_render_select_field', 'nexus-commerce-gdpr', 'nxc_gdpr_main', array( 'id' => 'theme', 'options' => array( 'light' => 'Chiaro', 'dark' => 'Scuro' ) ) );

    // Info box: conteggio log totali.
    add_settings_field( 'nxc_consent_log_stats', esc_html__( 'Statistiche Consent Log', 'nexus-commerce' ), 'nxc_render_consent_log_stats', 'nexus-commerce-gdpr', 'nxc_gdpr_main' );

    /* —– Tracking & CAPI —– */
    register_setting(
        'nxc_tracking_group',
        'nxc_tracking_settings',
        array(
            'type'              => 'array',
            'default'           => nxc_tracking_get_defaults(),
            'sanitize_callback' => 'nxc_sanitize_tracking_settings',
        )
    );

    add_settings_section( 'nxc_tracking_main', esc_html__( 'Container & Measurement IDs', 'nexus-commerce' ), '__return_empty_string', 'nexus-commerce-tracking' );

    add_settings_field( 'nxc_trk_gtm',        esc_html__( 'GTM Container ID', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-tracking', 'nxc_tracking_main', array( 'id' => 'gtm_container_id', 'label' => esc_html__( 'es. GTM-XXXXXX', 'nexus-commerce' ) ) );
    add_settings_field( 'nxc_trk_ga4',        esc_html__( 'GA4 Measurement ID', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-tracking', 'nxc_tracking_main', array( 'id' => 'ga4_measurement_id', 'label' => esc_html__( 'es. G-XXXXXXXXXX', 'nexus-commerce' ) ) );
    add_settings_field( 'nxc_trk_ads',        esc_html__( 'Google Ads Conversion ID', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-tracking', 'nxc_tracking_main', array( 'id' => 'google_ads_conversion_id', 'label' => esc_html__( 'es. AW-XXXXXXX (opzionale)', 'nexus-commerce' ) ) );

    add_settings_section( 'nxc_tracking_meta', esc_html__( 'Meta Pixel & CAPI', 'nexus-commerce' ), '__return_empty_string', 'nexus-commerce-tracking' );

    add_settings_field( 'nxc_trk_pixel',      esc_html__( 'Meta Pixel ID', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-tracking', 'nxc_tracking_meta', array( 'id' => 'meta_pixel_id', 'label' => esc_html__( 'es. 1234567890', 'nexus-commerce' ) ) );
    add_settings_field( 'nxc_trk_capi_token',  esc_html__( 'Meta CAPI Access Token', 'nexus-commerce' ), 'nxc_render_password_field', 'nexus-commerce-tracking', 'nxc_tracking_meta', array( 'id' => 'meta_capi_token', 'label' => esc_html__( 'Opzionale — Server-Side', 'nexus-commerce' ) ) );
    add_settings_field( 'nxc_trk_ga4_secret',  esc_html__( 'GA4 API Secret', 'nexus-commerce' ), 'nxc_render_password_field', 'nexus-commerce-tracking', 'nxc_tracking_meta', array( 'id' => 'ga4_api_secret', 'label' => esc_html__( 'Opzionale — obbligatorio per il forward server-side GA4 (Measurement Protocol).', 'nexus-commerce' ) ) );
    add_settings_field( 'nxc_trk_server_side', esc_html__( 'Abilita Server-Side Forwarding', 'nexus-commerce' ), 'nxc_render_checkbox_field', 'nexus-commerce-tracking', 'nxc_tracking_meta', array( 'id' => 'enable_server_side' ) );

    /* —– Performance & Security —– */
    register_setting( 'nxc_performance_group', 'nxc_performance_settings', 'nxc_sanitize_performance_settings' );

    add_settings_section( 'nxc_perf_preconnect', esc_html__( 'Domini Esterni — Preconnect / DNS-Prefetch', 'nexus-commerce' ), '__return_empty_string', 'nexus-commerce-performance' );

    add_settings_field( 'nxc_preconnect_domains', esc_html__( 'Domini per Preconnect (comma-separated)', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-performance', 'nxc_perf_preconnect', array( 'id' => 'preconnect_domains', 'label' => esc_html__( 'es. fonts.googleapis.com,cdn.jsdelivr.net (senza protocollo). Sincronizzato con la sezione Customizer Performance.', 'nexus-commerce' ) ) );

    add_settings_section( 'nxc_perf_security', esc_html__( 'Stato Protezioni Sicurezza', 'nexus-commerce' ), '__return_empty_string', 'nexus-commerce-performance' );

    add_settings_field( 'nxc_security_status', esc_html__( 'Protezioni Attive', 'nexus-commerce' ), 'nxc_render_security_status', 'nexus-commerce-performance', 'nxc_perf_security' );

    /* —– Newsletter (settings API kept for submenu page) —– */
    register_setting( 'nxc_newsletter_group', 'nxc_newsletter_settings', 'nxc_sanitize_newsletter_settings' );

    add_settings_section( 'nxc_newsletter_main', esc_html__( 'Provider & Configurazione', 'nexus-commerce' ), '__return_empty_string', 'nexus-commerce-newsletter' );

    add_settings_field( 'nxc_nl_active_provider', esc_html__( 'Provider Attivo', 'nexus-commerce' ), 'nxc_render_newsletter_provider_field', 'nexus-commerce-newsletter', 'nxc_newsletter_main', array( 'options' => array( 'local' => __( 'Locale (database interno)', 'nexus-commerce' ), 'mailchimp' => 'Mailchimp', 'brevo' => 'Brevo (ex Sendinblue)', 'webhook' => __( 'Webhook generico', 'nexus-commerce' ) ) ) );

    add_settings_field( 'nxc_nl_api_key', esc_html__( 'API Key', 'nexus-commerce' ), 'nxc_render_newsletter_password_field', 'nexus-commerce-newsletter', 'nxc_newsletter_main', array( 'id' => 'api_key', 'label' => esc_html__( 'Chiesta dal provider. Obbligatoria per Mailchimp e Brevo.', 'nexus-commerce' ) ) );

    add_settings_field( 'nxc_nl_list_id', esc_html__( 'List / Audience ID', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-newsletter', 'nxc_newsletter_main', array( 'id' => 'list_id', 'option' => 'nxc_newsletter_settings', 'label' => esc_html__( 'ID della lista o audience. Per Mailchimp, è la stringa prima del trattino nell\'API key (es. us22).', 'nexus-commerce' ) ) );

    add_settings_field( 'nxc_nl_webhook_url', esc_html__( 'Webhook URL', 'nexus-commerce' ), 'nxc_render_text_field', 'nexus-commerce-newsletter', 'nxc_newsletter_main', array( 'id' => 'webhook_url', 'option' => 'nxc_newsletter_settings', 'label' => esc_html__( 'URL del webhook per il provider generico.', 'nexus-commerce' ), 'type' => 'url' ) );

    add_settings_field( 'nxc_nl_consent_text', esc_html__( 'Testo Consenso Privacy', 'nexus-commerce' ), 'nxc_render_textarea_field', 'nexus-commerce-newsletter', 'nxc_newsletter_main', array( 'id' => 'consent_text', 'option' => 'nxc_newsletter_settings', 'label' => esc_html__( 'Testo visualizzato nella checkbox del modulo. Usa %s come placeholder per il link alla Privacy Policy.', 'nexus-commerce' ) ) );

    add_settings_field( 'nxc_newsletter_subscriber_count', esc_html__( 'Iscritti al Newsletter', 'nexus-commerce' ), 'nxc_render_newsletter_subscriber_count', 'nexus-commerce-newsletter', 'nxc_newsletter_main' );

    /* —– Abandoned Cart (settings API kept for abandoned-cart.php submenu) —– */
    register_setting( 'nxc_abandoned_cart_group', 'nxc_abandoned_cart_settings', 'nxc_sanitize_abandoned_cart_settings' );
}
add_action( 'admin_init', 'nxc_register_theme_options_fields' );

// ============================================================================
// 3.  SANITIZE CALLBACKS
// ============================================================================

/**
 * Sanitizza le impostazioni General & Brand.
 *
 * @param mixed $input
 * @return array
 */
function nxc_sanitize_general_settings( $input ): array {
    if ( ! is_array( $input ) ) {
        return array();
    }
    $clean = array();
    $clean['social_business_name'] = isset( $input['social_business_name'] ) ? sanitize_text_field( $input['social_business_name'] ) : '';
    $clean['social_logo_url']      = isset( $input['social_logo_url'] ) ? esc_url_raw( $input['social_logo_url'] ) : '';
    $clean['social_phone']         = isset( $input['social_phone'] ) ? sanitize_text_field( $input['social_phone'] ) : '';
    $clean['social_email']         = isset( $input['social_email'] ) ? sanitize_email( $input['social_email'] ) : '';
    $clean['social_facebook']      = isset( $input['social_facebook'] ) ? esc_url_raw( $input['social_facebook'] ) : '';
    $clean['social_twitter']       = isset( $input['social_twitter'] ) ? esc_url_raw( $input['social_twitter'] ) : '';
    $clean['social_instagram']     = isset( $input['social_instagram'] ) ? esc_url_raw( $input['social_instagram'] ) : '';
    $clean['social_linkedin']      = isset( $input['social_linkedin'] ) ? esc_url_raw( $input['social_linkedin'] ) : '';
    $clean['social_youtube']       = isset( $input['social_youtube'] ) ? esc_url_raw( $input['social_youtube'] ) : '';
    $clean['shipping_free_threshold'] = isset( $input['shipping_free_threshold'] ) ? floatval( $input['shipping_free_threshold'] ) : 0;
    return $clean;
}

/**
 * Sanitizza le impostazioni GDPR & Consenso.
 *
 * @param mixed $input
 * @return array
 */
function nxc_sanitize_gdpr_settings( $input ): array {
    if ( ! is_array( $input ) ) {
        return array();
    }
    $defaults = nxc_cmp_get_defaults();
    $clean    = array();
    $clean['title']       = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : $defaults['title'];
    $clean['description'] = isset( $input['description'] ) ? sanitize_textarea_field( $input['description'] ) : $defaults['description'];
    $clean['btn_accept']  = isset( $input['btn_accept'] ) ? sanitize_text_field( $input['btn_accept'] ) : $defaults['btn_accept'];
    $clean['btn_reject']  = isset( $input['btn_reject'] ) ? sanitize_text_field( $input['btn_reject'] ) : $defaults['btn_reject'];
    $clean['btn_customize'] = isset( $input['btn_customize'] ) ? sanitize_text_field( $input['btn_customize'] ) : $defaults['btn_customize'];
    $clean['btn_close']   = isset( $input['btn_close'] ) ? sanitize_text_field( $input['btn_close'] ) : $defaults['btn_close'];
    $clean['btn_open']    = isset( $input['btn_open'] ) ? sanitize_text_field( $input['btn_open'] ) : $defaults['btn_open'];
    $clean['link_privacy'] = isset( $input['link_privacy'] ) ? esc_url_raw( $input['link_privacy'] ) : $defaults['link_privacy'];
    $clean['position']   = isset( $input['position'] ) && in_array( $input['position'], array( 'bottom', 'top', 'floating' ), true ) ? sanitize_text_field( $input['position'] ) : 'bottom';
    $clean['theme']      = isset( $input['theme'] ) && in_array( $input['theme'], array( 'light', 'dark' ), true ) ? sanitize_text_field( $input['theme'] ) : 'light';
    $clean['policy_version'] = isset( $input['policy_version'] ) ? sanitize_text_field( $input['policy_version'] ) : NXC_CONSENT_POLICY_VERSION;
    return $clean;
}

/**
 * Sanitizza le impostazioni Tracking & CAPI.
 *
 * UNICA implementazione del sanitizer per l'option nxc_tracking_settings:
 * il modulo inc/tracking-datalayer.php possiede solo defaults/getter e la
 * logica frontend (la sua vecchia pagina admin self-contained è stata
 * rimossa — le impostazioni vivono nel tab "Tracking & CAPI" di questo
 * pannello, vedi PROJECT_RULES 9.5).
 *
 * Itera TUTTE le chiavi dei default: nessuna chiave viene persa al save
 * (il bug della versione precedente era la lista hardcoded che ometteva
 * ga4_api_secret, azzerato a ogni salvataggio del tab).
 *
 * @param mixed $input
 * @return array
 */
function nxc_sanitize_tracking_settings( $input ): array {
    if ( ! is_array( $input ) ) {
        return array();
    }
    $defaults = nxc_tracking_get_defaults();
    $stored   = get_option( 'nxc_tracking_settings', array() );
    $clean    = array();

    foreach ( array_keys( $defaults ) as $key ) {
        if ( 'enable_server_side' === $key ) {
            $clean[ $key ] = ! empty( $input[ $key ] ) ? '1' : '0';
            continue;
        }

        $submitted = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';

        // Segreti (Meta CAPI token, GA4 API secret): i campi password vengono
        // renderizzati VUOTI (il valore non va esposto nell'HTML), quindi un
        // input vuoto significa "non modificare": si preserva il valore
        // salvato invece di sovrascriverlo con ''.
        if ( '' === $submitted && in_array( $key, array( 'meta_capi_token', 'ga4_api_secret' ), true ) ) {
            $submitted = ( is_array( $stored ) && isset( $stored[ $key ] ) ) ? $stored[ $key ] : '';
        }

        $clean[ $key ] = $submitted;
    }

    return $clean;
}

/**
 * Sanitizza le impostazioni Performance.
 *
 * @param mixed $input
 * @return array
 */
function nxc_sanitize_performance_settings( $input ): array {
    if ( ! is_array( $input ) ) {
        return array();
    }
    $clean = array();
    $clean['preconnect_domains'] = isset( $input['preconnect_domains'] ) ? nxc_sanitize_preconnect_domains( $input['preconnect_domains'] ) : '';
    return $clean;
}

/**
 * Sanitizza le impostazioni Newsletter.
 *
 * @param mixed $input
 * @return array
 */
function nxc_sanitize_newsletter_settings( $input ): array {
    if ( ! is_array( $input ) ) {
        return array();
    }
    $defaults = nxc_newsletter_get_defaults();
    $clean    = array();
    $clean['active_provider'] = isset( $input['active_provider'] ) && in_array( $input['active_provider'], array( 'mailchimp', 'brevo', 'webhook', 'local' ), true ) ? sanitize_text_field( $input['active_provider'] ) : $defaults['active_provider'];
    // API key: il campo password viene renderizzato VUOTO (il segreto non va
    // esposto nell'HTML), quindi un input vuoto significa "non modificare":
    // si preserva la key salvata invece di cancellarla a ogni save.
    $stored = get_option( 'nxc_newsletter_settings', array() );
    $clean['api_key']         = ( isset( $input['api_key'] ) && '' !== trim( (string) $input['api_key'] ) )
        ? sanitize_text_field( $input['api_key'] )
        : ( is_array( $stored ) && isset( $stored['api_key'] ) ? $stored['api_key'] : '' );
    $clean['list_id']         = isset( $input['list_id'] ) ? sanitize_text_field( $input['list_id'] ) : '';
    $webhook                = isset( $input['webhook_url'] ) ? trim( $input['webhook_url'] ) : '';
    $clean['webhook_url']     = $webhook ? esc_url_raw( $webhook ) : '';
    $clean['consent_text']    = isset( $input['consent_text'] ) ? sanitize_textarea_field( $input['consent_text'] ) : $defaults['consent_text'];
    return $clean;
}

/**
 * Sanitizza le impostazioni Abandoned Cart Recovery.
 *
 * @param mixed $input
 * @return array
 */
function nxc_sanitize_abandoned_cart_settings( $input ): array {
    if ( ! is_array( $input ) ) {
        return array();
    }
    $defaults = nxc_abandoned_cart_get_defaults();
    $clean    = array();
    $clean['enabled']          = isset( $input['enabled'] ) ? ( '1' === $input['enabled'] ? '1' : '0' ) : $defaults['enabled'];
    $clean['recovery_window']  = isset( $input['recovery_window'] ) ? max( 1, intval( $input['recovery_window'] ) ) : $defaults['recovery_window'];
    $clean['max_reminders']    = isset( $input['max_reminders'] ) ? max( 0, intval( $input['max_reminders'] ) ) : $defaults['max_reminders'];
    $clean['email_subject']    = isset( $input['email_subject'] ) ? sanitize_textarea_field( $input['email_subject'] ) : $defaults['email_subject'];
    $clean['reminder_subject'] = isset( $input['reminder_subject'] ) ? sanitize_textarea_field( $input['reminder_subject'] ) : $defaults['reminder_subject'];
    return $clean;
}

// ============================================================================
// 4.  FIELD RENDERERS
// ============================================================================

/**
 * Renderizzatore campo text numerico con prefisso opzionale.
 *
 * @param array $args Args con 'id', 'label', 'prefix', 'type'.
 */
function nxc_render_text_field( array $args ): void {
    $id     = isset( $args['id'] ) ? $args['id'] : '';
    $label  = isset( $args['label'] ) ? $args['label'] : '';
    $prefix = isset( $args['prefix'] ) ? $args['prefix'] : '';
    $type   = isset( $args['type'] ) ? $args['type'] : 'text';
    $step   = isset( $args['step'] ) ? $args['step'] : '';

    // L'option di provenienza può essere passata esplicitamente (es. campi
    // newsletter nelle sottopagine): senza, si deduce dal tab corrente.
    // Bug originale: list_id/webhook_url venivano renderizzati come
    // nxc_general_settings[...] e scartati silenziosamente al save.
    $option_name = isset( $args['option'] ) ? sanitize_key( $args['option'] ) : '';

    if ( '' === $option_name ) {
        $tab = nxc_get_current_tab();
        if ( 'gdpr' === $tab ) {
            $option_name = 'nxc_consent_settings';
        } elseif ( 'tracking' === $tab ) {
            $option_name = 'nxc_tracking_settings';
        } elseif ( 'performance' === $tab ) {
            $option_name = 'nxc_performance_settings';
        } else {
            $option_name = 'nxc_general_settings';
        }
    }

    // Valore corrente dal getter corrispondente all'option.
    $val = '';
    if ( 'nxc_newsletter_settings' === $option_name ) {
        $nl_settings = nxc_get_newsletter_settings();
        $val         = isset( $nl_settings[ $id ] ) ? $nl_settings[ $id ] : '';
    } else {
        if ( 'nxc_consent_settings' === $option_name ) {
            $source = nxc_get_consent_settings();
        } elseif ( 'nxc_tracking_settings' === $option_name ) {
            $source = nxc_get_tracking_settings();
        } elseif ( 'nxc_performance_settings' === $option_name ) {
            $source = nxc_get_performance_settings();
        } else {
            $source = nxc_get_general_settings();
        }
        $val = isset( $source[ $id ] ) ? $source[ $id ] : '';
    }

    $field_name = esc_attr( $option_name ) . '[' . esc_attr( $id ) . ']';
    $value_attr = esc_attr( $prefix . $val );
    $step_attr  = 'number' === $type ? ' step="' . esc_attr( $step ) . '"' : '';
    $type_attr  = 'url' === $type ? ' style="width:100%;"' : '';

    printf(
        '<input type="%s" id="%s" name="%s" value="%s"%s%s class="regular-text" />',
        esc_attr( 'url' === $type ? 'url' : $type ),
        esc_attr( $id ),
        $field_name,
        $value_attr,
        $step_attr,
        $type_attr
    );
    // Look up description from current tab's field description map.
    $desc_map  = array();
    $curr_tab  = nxc_get_current_tab();
    if ( 'general' === $curr_tab ) {
        $desc_map = nxc_general_tab_fields_desc();
    } elseif ( 'gdpr' === $curr_tab ) {
        $desc_map = nxc_gdpr_tab_fields_desc();
    } elseif ( 'tracking' === $curr_tab ) {
        $desc_map = nxc_tracking_tab_fields_desc();
    } elseif ( 'performance' === $curr_tab ) {
        $desc_map = nxc_performance_tab_fields_desc();
    }
    if ( isset( $desc_map[ $id ] ) ) {
        echo '<p class="description">' . esc_html( $desc_map[ $id ] ) . '</p>';
    } elseif ( $label ) {
        echo '<p class="description">' . esc_html( $label ) . '</p>';
    }
}

/**
 * Renderizzatore campo textarea.
 *
 * L'option di provenienza può essere passata esplicitamente (es.
 * consent_text della newsletter): il default è nxc_consent_settings.
 * Bug originale: era sempre hard-coded su nxc_consent_settings, quindi
 * consent_text della newsletter non era salvabile.
 *
 * @param array $args Args con 'id', 'option'.
 */
function nxc_render_textarea_field( array $args ): void {
    $id    = isset( $args['id'] ) ? $args['id'] : '';
    $label = isset( $args['label'] ) ? $args['label'] : '';

    $option_name = isset( $args['option'] ) ? sanitize_key( $args['option'] ) : 'nxc_consent_settings';

    $val = '';
    if ( 'nxc_newsletter_settings' === $option_name ) {
        $nl_settings = nxc_get_newsletter_settings();
        $val         = isset( $nl_settings[ $id ] ) ? $nl_settings[ $id ] : '';
    } else {
        $settings = nxc_get_consent_settings();
        $val      = isset( $settings[ $id ] ) ? $settings[ $id ] : '';
    }

    $field_name = esc_attr( $option_name ) . '[' . esc_attr( $id ) . ']';

    printf(
        '<textarea id="%s" name="%s" rows="4" cols="50" class="large-text code">%s</textarea>',
        esc_attr( $id ),
        $field_name,
        esc_textarea( $val )
    );
    if ( $label ) {
        echo '<p class="description">' . esc_html( $label ) . '</p>';
    }
}

/**
 * Renderizzatore campo select.
 *
 * @param array $args Args con 'id', 'options'.
 */
function nxc_render_select_field( array $args ): void {
    $settings = nxc_get_consent_settings();
    $id       = isset( $args['id'] ) ? $args['id'] : '';
    $options  = isset( $args['options'] ) ? $args['options'] : array();
    $val      = isset( $settings[ $id ] ) ? $settings[ $id ] : '';

    printf( '<select id="%s" name="nxc_consent_settings[%s]">', esc_attr( $id ), esc_attr( $id ) );
    foreach ( $options as $opt_val => $opt_label ) {
        printf( '<option value="%s"%s>%s</option>', esc_attr( $opt_val ), selected( $val, $opt_val, false ), esc_html( $opt_label ) );
    }
    echo '</select>';
}

/**
 * Renderizzatore campo checkbox.
 *
 * @param array $args Args con 'id'.
 */
function nxc_render_checkbox_field( array $args ): void {
    $settings = nxc_get_tracking_settings();
    $id       = isset( $args['id'] ) ? $args['id'] : '';
    $checked  = isset( $settings[ $id ] ) ? $settings[ $id ] : '0';
    $name     = 'nxc_tracking_settings[' . esc_attr( $id ) . ']';
    $val      = checked( '1', $checked, false );

    printf(
        '<input type="checkbox" id="%s" name="%s" value="1" %s />',
        esc_attr( $id ),
        esc_attr( $name ),
        esc_attr( $val )
    );
}

/**
 * Renderizzatore campo password (mascherato).
 *
 * @param array $args Args con 'id', 'label'.
 */
function nxc_render_password_field( array $args ): void {
    $settings = nxc_get_tracking_settings();
    $id       = isset( $args['id'] ) ? $args['id'] : '';
    $label    = isset( $args['label'] ) ? $args['label'] : '';
    $val      = isset( $settings[ $id ] ) ? $settings[ $id ] : '';

    $field_name = 'nxc_tracking_settings[' . esc_attr( $id ) . ']';

    // NB: il token NON viene mai stampato nel value (sarebbe esposto nella
    // sorgente pagina): campo vuoto = "mantieni il valore salvato" (vedi
    // nxc_sanitize_tracking_settings).
    printf( '<input type="password" id="%s" name="%s" value="" class="regular-text" autocomplete="new-password" />', esc_attr( $id ), $field_name );
    if ( $label ) {
        echo '<p class="description">' . esc_html( $label ) . '</p>';
    }
    // Visualizzazione "già configurato" se il token è presente.
    if ( ! empty( $val ) ) {
        echo ' <span class="nxc-configured" style="color:#46b450;">' . esc_html__( '— Gi&agrave; configurato', 'nexus-commerce' ) . ' <strong>[ ' . esc_html__( 'mascherato', 'nexus-commerce' ) . ' ]</strong></span>';
    }
}

/**
 * Renderizza il box informativo con il conteggio dei log consensi.
 */
function nxc_render_consent_log_stats(): void {
    global $wpdb;
    $table = $wpdb->prefix . 'nxc_consent_logs';

    // La tabella viene creata lazy (after_switch_theme + admin_init): senza
    // il check esistenza, COUNT(*) su tabella assente genera error DB.
    $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
    $count  = ( $table === $exists )
        ? intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) )
        : 0;

    printf(
        '<div class="nxc-info-box" style="background:#f0f6fc;border-left:4px solid #2271b1;padding:12px 16px;margin-top:12px;border-radius:4px;">' .
        '<p style="margin:0;font-weight:600;">%s</p>' .
        '<p style="margin:4px 0 0;font-size:1.2em;">%s</p>' .
        '</div>',
        esc_html__( 'Totale consensi registrati:', 'nexus-commerce' ),
        esc_html( number_format_i18n( $count ) )
    );
}

/**
 * Renderizza lo stato delle protezioni di sicurezza.
 */
function nxc_render_security_status(): void {
    $protections = array();

    // 1. HTTP Security Headers.
    $headers_active = nxc_check_security_headers_active();
    if ( $headers_active ) {
        $headers_desc = esc_html__( 'X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy attivi.', 'nexus-commerce' );
    } else {
        $headers_desc = esc_html__( 'Non attivi.', 'nexus-commerce' );
    }
    $protections[]  = array(
        'label' => esc_html__( 'HTTP Security Headers', 'nexus-commerce' ),
        'active' => $headers_active,
        'desc'  => $headers_desc,
    );

    // 2. XML-RPC disabilitato.
    $xmlrpc_disabled = ! apply_filters( 'xmlrpc_enabled', true );
    if ( $xmlrpc_disabled ) {
        $xmlrpc_desc = esc_html__( 'XML-RPC è stato disabilitato dal tema.', 'nexus-commerce' );
    } else {
        $xmlrpc_desc = esc_html__( 'XML-RPC non è disabilitato.', 'nexus-commerce' );
    }
    $protections[]   = array(
        'label' => esc_html__( 'XML-RPC Disabilitato', 'nexus-commerce' ),
        'active' => $xmlrpc_disabled,
        'desc'  => $xmlrpc_desc,
    );

    // 3. Blocco enumerazione autori.
    $author_enum_blocked = nxc_check_author_enum_blocked();
    if ( $author_enum_blocked ) {
        $author_desc = esc_html__( 'Le pagine autore restituiscono 404 per utenti non admins.', 'nexus-commerce' );
    } else {
        $author_desc = esc_html__( 'Enumerazione autori non bloccata.', 'nexus-commerce' );
    }
    $protections[]       = array(
        'label' => esc_html__( 'Blocco Enumerazione Autori', 'nexus-commerce' ),
        'active' => $author_enum_blocked,
        'desc'  => $author_desc,
    );

    foreach ( $protections as $p ) {
        $status_class = $p['active'] ? 'nxc-status-ok' : 'nxc-status-warn';
        $status_icon  = $p['active'] ? '&#10004;' : '&#9888;';
        printf(
            '<div class="nxc-security-item %s">' .
            '<strong>%s %s</strong>' .
            '<p style="margin:4px 0 0;">%s</p>' .
            '</div>',
            esc_attr( $status_class ),
            $status_icon,
            esc_html( $p['label'] ),
            esc_html( $p['desc'] )
        );
    }
}

/**
 * Renderizza il campo select del provider newsletter.
 *
 * @param array $args Args con 'options'.
 */
function nxc_render_newsletter_provider_field( array $args ): void {
    $settings = nxc_get_newsletter_settings();
    $options  = $args['options'];
    $selected = esc_attr( $settings['active_provider'] ?? 'local' );

    printf( '<select name="%s[active_provider]" class="regular-text">', esc_attr( 'nxc_newsletter_settings' ) );
    foreach ( $options as $opt_val => $opt_label ) {
        printf( '<option value="%s"%s>%s</option>', esc_attr( $opt_val ), selected( $selected, $opt_val, false ), esc_html( $opt_label ) );
    }
    echo '</select>';
}

/**
 * Renderizza il campo password API Key newsletter.
 *
 * @param array $args Args con 'id', 'label'.
 */
function nxc_render_newsletter_password_field( array $args ): void {
    $settings = nxc_get_newsletter_settings();
    $id       = isset( $args['id'] ) ? $args['id'] : '';
    $label    = isset( $args['label'] ) ? $args['label'] : '';
    $val      = isset( $settings[ $id ] ) ? $settings[ $id ] : '';

    $field_name = 'nxc_newsletter_settings[' . esc_attr( $id ) . ']';

    // NB: la API key NON viene mai stampata nel value (sarebbe esposta nella
    // sorgente pagina): campo vuoto = "mantieni il valore salvato" (vedi
    // nxc_sanitize_newsletter_settings).
    printf( '<input type="password" id="%s" name="%s" value="" class="regular-text" autocomplete="new-password" />', esc_attr( $id ), $field_name );
    if ( $label ) {
        echo '<p class="description">' . esc_html( $label ) . '</p>';
    }
    // Visualizzazione "già configurato" se la API key è presente.
    if ( ! empty( $val ) ) {
        echo ' <span class="nxc-configured" style="color:#46b450;">' . esc_html__( '— Gi&agrave; configurato', 'nexus-commerce' ) . ' <strong>[ ' . esc_html__( 'mascherato', 'nexus-commerce' ) . ' ]</strong></span>';
    }
}

/**
 * Renderizza il conteggio iscritti alla newsletter.
 */
function nxc_render_newsletter_subscriber_count(): void {
    global $wpdb;
    $table = $wpdb->prefix . 'nxc_newsletter_subscribers';

    // Check esistenza: la tabella è creata lazy dal modulo newsletter.
    $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
    $count  = ( $table === $exists )
        ? intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) )
        : 0;

    printf(
        '<div class="nxc-info-box" style="background:#f0f6fc;border-left:4px solid #2271b1;padding:12px 16px;margin-top:12px;border-radius:4px;">' .
        '<p style="margin:0;font-weight:600;">%s</p>' .
        '<p style="margin:4px 0 0;font-size:1.2em;">%s</p>' .
        '</div>',
        esc_html__( 'Totale iscritti:', 'nexus-commerce' ),
        esc_html( number_format_i18n( $count ) )
    );
}

/**
 * Verifica se gli HTTP Security Headers sono attivi.
 *
 * Il check originale (isset($wp_filter['send_headers'])) dava falsi
 * positivi: qualsiasi callback (anche di core/plugin) rende la key presente.
 * Si verifica ORA il callback specifico del tema.
 *
 * @return bool
 */
function nxc_check_security_headers_active(): bool {
    return (bool) has_action( 'send_headers', 'nxc_security_headers' );
}

/**
 * Verifica se il blocco XML-RPC è attivo.
 *
 * NB: xmlrpc_enabled() NON è una funzione di WP (sarebbe un fatal error):
 * si verifica il filter 'xmlrpc_enabled'.
 *
 * @return bool
 */
function nxc_check_xmlrpc_disabled(): bool {
    return ! apply_filters( 'xmlrpc_enabled', true );
}

/**
 * Verifica se il blocco enumerazione autori è attivo.
 *
 * @return bool
 */
function nxc_check_author_enum_blocked(): bool {
    return (bool) has_action( 'pre_get_posts', 'nxc_block_author_enum' );
}

// ============================================================================
// 5.  PAGE RENDERER (4 Tabs with query param routing)
// ============================================================================

/**
 * Tabella descrizioni microcopy per ogni campo del tab "Generale & Brand".
 *
 * @return array
 */
function nxc_general_tab_fields_desc(): array {
    return array(
        'social_business_name'     => 'Ragione sociale legale della tua attività. Appare nello Schema JSON-LD Organization e nei dati strutturati del sito.',
        'social_logo_url'          => 'URL diretto del logo aziendale (PNG, SVG o WebP, minimo 256×256 px). Usato nell\'Organization JSON-LD e nel footer del sito.',
        'social_phone'             => 'Numero di telefono assistenza clienti (formato internazionale). Inserito nel ContactPoint JSON-LD e nel footer.',
        'social_email'             => 'Email di assistenza clienti. Appare nel ContactPoint JSON-LD e nel footer del sito.',
        'social_facebook'          => 'URL completo del profilo Facebook aziendale (es. https://facebook.com/tuonome). Usato nello schema sameAs JSON-LD.',
        'social_twitter'           => 'URL completo del profilo X/Twitter aziendale (es. https://twitter.com/tuonome). Usato nello schema sameAs JSON-LD.',
        'social_instagram'         => 'URL completo del profilo Instagram aziendale (es. https://instagram.com/tuonome). Usato nello schema sameAs JSON-LD.',
        'social_linkedin'          => 'URL completo del profilo LinkedIn aziendale (es. https://linkedin.com/company/tuonome). Usato nello schema sameAs JSON-LD.',
        'social_youtube'           => 'URL completo del canale YouTube aziendale (es. https://youtube.com/@tuonome). Usato nello schema sameAs JSON-LD.',
        'shipping_free_threshold'  => 'Importo minimo dell\'ordine (in Euro) per attivare la spedizione gratuita. Usato dal componente [nxc_free_shipping_bar] nel frontend.',
    );
}

/**
 * Tabella descrizioni microcopy per ogni campo del tab "GDPR & Consenso".
 *
 * @return array
 */
function nxc_gdpr_tab_fields_desc(): array {
    return array(
        'title'              => 'Titolo visualizzato in alto nel banner CMP (es. "La tua privacy"). Appare sopra la descrizione del banner.',
        'description'        => 'Testo informativo che spiega all\'utente come vengono utilizzati i suoi dati. Appare sotto il titolo del banner.',
        'btn_accept'         => 'Testo del pulsante "Accetta" — blocca tutti gli script di tracking finché l\'utente non clicca.',
        'btn_reject'         => 'Testo del pulsante "Rifiuta" — disabilita immediatamente tutti i tracker non essenziali.',
        'btn_customize'      => 'Testo del pulsante "Personalizza" — apre il pannello secondario per gestire i consensi granulari.',
        'btn_close'          => 'Testo del pulsante "Chiudi" (banner principale) — minimizza il banner senza salvare preferenze.',
        'btn_open'           => 'Testo del pulsante flottante "Riapri" — appare in un angolo dopo il primo utilizzo per modificare i consensi.',
        'link_privacy'       => 'URL della pagina Privacy Policy del sito. Inserisci l\'ID pagina (es. ?p=42) o un URL assoluto; il link appare nel banner e nelle checkbox.',
        'position'           => 'Posizione del banner CMP a schermo: "In fondo" (standard), "In alto" (molto visibile), o "Fluttuante" (angolo, rimanda in basso).',
        'theme'              => 'Schema colore del banner: "Chiaro" (sfondo bianco, testo scuro) o "Scuro" (sfondo scuro, testo chiaro).',
        'policy_version'     => 'Versione corrente della privacy policy (es. "2.1"). Usata nel registro consensi per tracciare quando l\'utente ha acconsentito.',
    );
}

/**
 * Tabella descrizioni microcopy per ogni campo del tab "Tracking & CAPI".
 *
 * @return array
 */
function nxc_tracking_tab_fields_desc(): array {
    return array(
        'gtm_container_id'         => 'ID contenitore Google Tag Manager nel formato "GTM-XXXXXX". Trovi questo ID nella dashboard Google Tag Manager > Admin > Crea Account.',
        'ga4_measurement_id'       => 'ID misurazione Google Analytics 4 nel formato "G-XXXXXXXXXX". Trovi questo ID in GA4 > Admin > Data Streams > Seleziona stream > Misurazioni.',
        'google_ads_conversion_id' => 'ID conversione Google Ads nel formato "AW-XXXXXXX". Opzionale: serve solo se tracci i conversioni oltre alle visite. Trovi il codice nella campagna Ads > Impostazioni.',
        'meta_pixel_id'            => 'ID del Meta Pixel (9-10 cifre numeriche). Trovi questo ID in Meta Business Suite > Impostazioni > Pixel. Abilita il tracciamento Facebook/Instagram.',
        'meta_capi_token'          => 'Access Token per Conversion API (server-side). Trovi questo token in Meta Business Suite > Impostazioni > API di conversione. Abilita il forwarding server-side dei dati.',
        'ga4_api_secret'           => 'API Secret del Measurement Protocol di Google Analytics 4. Necessario solo per l\'invio server-side degli eventi GA4; si genera nelle impostazioni del data stream in GA4.',
        'enable_server_side'       => 'Abilita l\'invio server-side degli eventi di tracciamento a Meta (CAPI) e GA4 (Measurement Protocol). Richiede i rispettivi token/secret configurati sopra. Aumenta l\'accuratezza del reporting ads.',
    );
}

/**
 * Tabella descrizioni microcopy per ogni campo del tab "Performance & Sicurezza".
 *
 * @return array
 */
function nxc_performance_tab_fields_desc(): array {
    return array(
        'preconnect_domains' => 'Domini esterni a cui collegare in preconnessione (separati da virgola, senza protocollo). Esempio: "fonts.googleapis.com,cdn.jsdelivr.net". I domini inseriti qui generano tag <link rel="preconnect"> nell\'head. Sincronizzato con la sezione Customizer > Prestazioni.',
    );
}

/**
 * Renderizza la pagina admin completa a 4 schede.
 */
function nxc_render_theme_options_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ) );
    }

    $current_tab = nxc_get_current_tab();
    $tabs        = array(
        'general'     => esc_html__( 'Generale & Brand', 'nexus-commerce' ),
        'gdpr'        => esc_html__( 'GDPR & Consenso', 'nexus-commerce' ),
        'tracking'    => esc_html__( 'Tracking & CAPI', 'nexus-commerce' ),
        'performance' => esc_html__( 'Performance & Sicurezza', 'nexus-commerce' ),
    );

    // Mappatura tab → subtitle (spiegazione dello schermo).
    $tab_subtitles = array(
        'general'     => esc_html__( 'Configura i dati della tua azienda, i profili social e le impostazioni di branding che alimentano lo Schema JSON-LD e i componenti frontend.', 'nexus-commerce' ),
        'gdpr'        => esc_html__( 'Personalizza il banner di consenso (CMP), i testi del banner, la posizione, il tema e gestisci il registro consensi con archiviazione in database.', 'nexus-commerce' ),
        'tracking'    => esc_html__( 'Inserisci gli ID dei tuoi account di tracciamento (Google Tag Manager, GA4, Google Ads, Meta Pixel) e abilita il server-side forwarding (CAPI).', 'nexus-commerce' ),
        'performance' => esc_html__( 'Gestisci i domini esterni per la preconnessione (migliora il LCP) e verifica che le protezioni di sicurezza HTTP siano attive.', 'nexus-commerce' ),
    );

    // NB: rimosso il blocco redirect su _nxc_submit_tab/nxc_save_settings:
    // erano chiavi mai renderizzate nei form (i form postano a options.php
    // con i hidden di settings_fields, che redirecta da solo al referer con
    // il parametro ?tab= conservato). Codice morto.
    ?>
    <div class="wrap nxc-admin-page">
        <h1><?php echo esc_html__( 'Nexus Commerce — Impostazioni', 'nexus-commerce' ); ?></h1>
        <p class="nxc-page-subtitle"><?php echo esc_html( $tab_subtitles[ $current_tab ] ); ?></p>

        <?php
        // Tabs navigation.
        echo '<nav class="nxc-tabs" role="tablist" aria-label="' . esc_attr__( 'Impostazioni Nexus Commerce', 'nexus-commerce' ) . '">';
        foreach ( $tabs as $tab_key => $tab_label ) {
            $active = $current_tab === $tab_key ? ' nxc-tab-active' : '';
            printf(
                '<a href="%s" class="nxc-tab%s" role="tab" aria-selected="%s" data-tab="%s">%s</a>',
                esc_url( admin_url( 'admin.php?page=nexus-commerce&tab=' . $tab_key ) ),
                esc_attr( $active ),
                esc_attr( $current_tab === $tab_key ? 'true' : 'false' ),
                esc_attr( $tab_key ),
                esc_html( $tab_label )
            );
        }
        echo '</nav>';
        ?>

        <?php
        // Tab content.
        $fields_desc = array();
        switch ( $current_tab ) :

            /* ——— General & Brand ——— */
            case 'general':
                $fields_desc = nxc_general_tab_fields_desc();
                ?>
                <p class="nxc-section-desc">
                    <?php esc_html_e( 'Questa sezione raccoglie tutti i dati identificativi della tua attività. Le informazioni inserite qui alimentano automaticamente lo Schema JSON-LD Organization (stessa struttura Usability.gov) e le sezioni footer del sito.', 'nexus-commerce' ); ?>
                </p>
                <form method="post" action="options.php">
                    <?php settings_fields( 'nxc_general_group' ); ?>
                    <?php do_settings_sections( 'nexus-commerce-general' ); ?>
                    <?php submit_button( esc_html__( 'Salva Impostazioni Generali', 'nexus-commerce' ) ); ?>
                </form>
                <?php
                break;

            /* ——— GDPR & Consent ——— */
            case 'gdpr':
                $fields_desc = nxc_gdpr_tab_fields_desc();
                ?>
                <p class="nxc-section-desc">
                    <?php esc_html_e( 'Personalizza il comportamento e l\'aspetto del banner di consenso (CMP). Il banner viene iniettato automaticamente nell\'head della pagina prima di qualsiasi script di tracciamento, impostando i valori di default del Google Consent Mode v2 su "denied".', 'nexus-commerce' ); ?>
                </p>
                <form method="post" action="options.php">
                    <?php settings_fields( 'nxc_gdpr_group' ); ?>
                    <?php do_settings_sections( 'nexus-commerce-gdpr' ); ?>
                    <?php submit_button( esc_html__( 'Salva Impostazioni GDPR', 'nexus-commerce' ) ); ?>
                </form>
                <?php
                break;

            /* ——— Tracking & CAPI ——— */
            case 'tracking':
                $fields_desc = nxc_tracking_tab_fields_desc();
                ?>
                <p class="nxc-section-desc">
                    <?php esc_html_e( 'Inserisci qui gli ID dei tuoi account di tracciamento. Il tema inietta automaticamente i tag GTM, GA4, Google Ads e Meta Pixel nell\'head del sito. I dati degli eventi di e-commerce (view_item, add_to_cart, purchase) vengono inviati automaticamente a ciascun provider configurato.', 'nexus-commerce' ); ?>
                </p>
                <form method="post" action="options.php">
                    <?php settings_fields( 'nxc_tracking_group' ); ?>
                    <?php do_settings_sections( 'nexus-commerce-tracking' ); ?>
                    <?php submit_button( esc_html__( 'Salva Impostazioni Tracking', 'nexus-commerce' ) ); ?>
                </form>
                <?php
                break;

            /* ——— Performance & Security ——— */
            case 'performance':
                $fields_desc = nxc_performance_tab_fields_desc();
                ?>
                <p class="nxc-section-desc">
                    <?php esc_html_e( 'Configura i domini esterni a cui collegare in preconnessione per migliorare i tempi di caricamento (LCP) e verifica che le protezioni di sicurezza HTTP del tema siano attive.', 'nexus-commerce' ); ?>
                </p>
                <form method="post" action="options.php">
                    <?php settings_fields( 'nxc_performance_group' ); ?>
                    <?php do_settings_sections( 'nexus-commerce-performance' ); ?>
                    <?php submit_button( esc_html__( 'Salva Impostazioni Performance', 'nexus-commerce' ) ); ?>
                </form>
                <?php
                break;

        endswitch;
        ?>
    </div>
    <?php
}

// ============================================================================
// 6.  HELPER: Get merged settings (with defaults) per option group
// ============================================================================

/**
 * Get General & Brand settings merged with defaults.
 *
 * @return array
 */
function nxc_get_general_settings(): array {
    $saved = get_option( 'nxc_general_settings', array() );
    $defaults = array(
        'social_business_name'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
        'social_logo_url'          => '',
        'social_phone'             => '',
        'social_email'             => '',
        'social_facebook'          => '',
        'social_twitter'           => '',
        'social_instagram'         => '',
        'social_linkedin'          => '',
        'social_youtube'           => '',
        'shipping_free_threshold'  => 0,
    );
    return array_replace_recursive( $defaults, $saved );
}

/**
 * Get GDPR settings — delegates to CMP module (nxc_cmp_get_settings).
 *
 * @return array
 */
function nxc_get_consent_settings(): array {
    return nxc_cmp_get_settings();
}

/**
 * Get Tracking settings — delegates to Tracking module (nxc_tracking_get_settings).
 *
 * @return array
 */
function nxc_get_tracking_settings(): array {
    return nxc_tracking_get_settings();
}

/**
 * Get Performance settings merged with defaults.
 *
 * @return array
 */
function nxc_get_performance_settings(): array {
    $saved = get_option( 'nxc_performance_settings', array() );
    $defaults = array(
        'preconnect_domains' => get_theme_mod( 'nxc_preconnect_domains', '' ),
    );
    return array_replace_recursive( $defaults, $saved );
}
