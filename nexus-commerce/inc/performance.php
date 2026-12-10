<?php
/**
 * Performance optimization module - WordPress bloat removal, WooCommerce asset
 * optimization, image/font lazy-loading, script loading strategy.
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// ============================================================================
// 1. WordPress Core Bloat Removal
// ============================================================================

/**
 * Remove native WordPress bloat: emoji, embed, oEmbed, RSD, WLW, generator.
 */
function nxc_remove_wp_bloat() {

    // Emoji scripts/styles.
    remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
    remove_action( 'wp_print_styles', 'print_emoji_styles' );
    // NB: NON rimuovere 'wp_print_head_scripts' (wp_head prio 9): perderebbe
    // tutti gli script in-head dei plugin (jQuery, Elementor, WooCommerce...).

    // REST discovery link (header X-WP-Link): il core lo aggancia a
    // template_redirect prio 11, non a wp_head.
    remove_action( 'template_redirect', 'rest_output_link_header', 11 );

    // oEmbed discovery links.
    remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );

    // RSD link & WLW manifest.
    remove_action( 'wp_head', 'rsd_link' );
    remove_action( 'wp_head', 'wlwmanifest_link' );

    // WordPress generator meta tag.
    remove_action( 'wp_head', 'wp_generator' );

    // Shortlink.
    remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
}
add_action( 'after_setup_theme', 'nxc_remove_wp_bloat', 20 );

// ============================================================================
// 2. WooCommerce Asset Optimization
// ============================================================================

/**
 * Check if the current page is an e-commerce / shop context.
 */
function nxc_is_shop_page() {
    return is_woocommerce()
        || is_shop()
        || is_product_category()
        || is_product_tag()
        || is_product_taxonomy()
        || is_cart()
        || is_checkout()
        || is_account_page()
        || ( is_singular( 'product' ) );
}

/**
 * Conditionally dequeue WooCommerce assets on non-commerce pages.
 */
function nxc_optimize_woocommerce_assets() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        return;
    }

    if ( nxc_is_shop_page() ) {
        return;
    }

    // Dequeue WooCommerce styles on non-shop pages.
    wp_dequeue_style( 'wc-print-css' );
    wp_dequeue_style( 'woocommerce-general' );
    wp_dequeue_style( 'woocommerce-layout' );
    wp_dequeue_style( 'woocommerce-smallscreen' );
    wp_dequeue_style( 'woocommerce_tabs' );
    wp_dequeue_style( 'woocommerce_icons' );
    wp_dequeue_style( 'woocommerce_bullets-css' );
    wp_dequeue_style( 'woocommerce_chosen_styles' );
    wp_dequeue_style( 'woocommerce_dropdown_cart_widget' );
    wp_dequeue_style( 'woocommerce_chosen_dropdown' );

    // Dequeue WooCommerce scripts on non-shop pages.
    wp_dequeue_script( 'wc-add-to-cart' );
    wp_dequeue_script( 'wc-credit-card-form' );
    wp_dequeue_script( 'wc-checkout' );
    wp_dequeue_script( 'wc-add-to-cart-variation' );
    wp_dequeue_script( 'wc-single-product' );
    wp_dequeue_script( 'wc-cart-fragments' );
    wp_dequeue_script( 'wc-blocks' );
    wp_dequeue_script( 'woocommerce' );
    wp_dequeue_script( 'js-cookie' );
    wp_dequeue_script( 'choosen' );
}
add_action( 'wp_enqueue_scripts', 'nxc_optimize_woocommerce_assets', 20 );

// ============================================================================
// 3. Image Optimization - LCP, Lazy Loading, Preconnect
// ============================================================================

/**
 * Add fetchpriority="high" and decoding="async" to the LCP image
 * (post featured image / hero).
 */
function nxc_optimize_lcp_image( $html, $post_id, $post_thumbnail_id, $size, $post_image_args ) {
    if ( empty( $html ) ) {
        return $html;
    }

    // Add fetchpriority="high" and decoding="async" to the <img> tag.
    $priority_attr = ' fetchpriority="high"';
    $decoding_attr = ' decoding="async"';

    // Only add to the first <img> tag in the output.
    // NB: il gruppo 2 include lo spazio prima di src per non incollare
    // gli attributi al valore (evita decoding="async"src=...).
    $html = preg_replace(
        '/(<img[^>]*?)(\ssrc=[^>]*>)/i',
        '$1' . $priority_attr . $decoding_attr . '$2',
        $html,
        1
    );

    return $html;
}
add_filter( 'post_thumbnail_html', 'nxc_optimize_lcp_image', 10, 5 );

/**
 * Add native lazy loading to below-fold images.
 * Set loading="lazy" for images not in the viewport.
 */
function nxc_add_native_lazy_loading( $html ) {
    if ( empty( $html ) ) {
        return $html;
    }

    // Don't add lazy loading to the LCP image (già marcata fetchpriority="high").
    if ( preg_match( '/fetchpriority="high"/', $html ) ) {
        return $html;
    }

    // Add loading="lazy" to ALL <img> tags (il limite 1 originale ne
    // applicava uno solo per blocco di contenuto).
    // Il gruppo 2 inizia con \s: preserva lo spazio prima di src ed evita
    // di matchare attributi tipo data-src=.
    $html = preg_replace(
        '/(<img[^>]*?)(\ssrc=[^>]*>)/i',
        '$1 loading="lazy"$2',
        $html,
        -1
    );

    return $html;
}
add_filter( 'the_content', 'nxc_add_native_lazy_loading', 12 );

/**
 * Add native lazy loading to iframes (YouTube, maps, etc.).
 */
function nxc_lazy_load_iframes( $html ) {
    if ( empty( $html ) || ! preg_match( '/<iframe/i', $html ) ) {
        return $html;
    }

    $html = preg_replace(
        '/(<iframe[^>]*?)(\ssrc=[^>]*>)/i',
        '$1 loading="lazy"$2',
        $html
    );

    return $html;
}
add_filter( 'the_content', 'nxc_lazy_load_iframes', 12 );

// ============================================================================
// 4. External Domain Preconnect (Admin-configured via Customizer).
// ============================================================================

/**
 * Register customizer settings for external preconnect domains.
 */
function nxc_register_preconnect_settings( $wp_customize ) {
    // Section: Performance.
    $wp_customize->add_section( 'nxc_performance', array(
        'title'    => esc_html__( 'Performance Settings', 'nexus-commerce' ),
        'priority' => 120,
    ) );

    // Setting: Preconnect domains (comma-separated).
    $wp_customize->add_setting( 'nxc_preconnect_domains', array(
        'default'           => '',
        'sanitize_callback' => 'nxc_sanitize_preconnect_domains',
        'transport'         => 'refresh',
    ) );

    $wp_customize->add_control( 'nxc_preconnect_domains', array(
        'label'   => esc_html__( 'External Domains for Preconnect (comma-separated)', 'nexus-commerce' ),
        'section' => 'nxc_performance',
        'type'    => 'text',
        'description' => esc_html__( 'Example: fonts.googleapis.com,cdn.jsdelivr.net (no protocol or trailing slash).', 'nexus-commerce' ),
    ) );
}
add_action( 'customize_register', 'nxc_register_preconnect_settings' );

/**
 * Sanitize comma-separated preconnect domains.
 *
 * Restituisce domini NUDI (senza protocollo né path): l'output aggiunge
 * "https://" — se venissero salvati URL completi si genererebbe
 * "https://https://dominio.tld".
 *
 * @param string $input Input grezzo (comma-separated).
 * @return string Domini validi, comma-separated.
 */
function nxc_sanitize_preconnect_domains( $input ) {
    if ( empty( $input ) || ! is_string( $input ) ) {
        return '';
    }

    $domains = array_map( 'trim', explode( ',', $input ) );
    $valid   = array();

    foreach ( $domains as $domain ) {
        if ( empty( $domain ) ) {
            continue;
        }

        // Strip any protocol, path or query: keep only the host.
        $clean = preg_replace( '#^https?://#i', '', $domain );
        $clean = strtok( $clean, '/?#' );

        // Hostname valido (almeno un punto: "dominio.tld").
        if ( preg_match( '/^[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)+$/i', $clean ) ) {
            $valid[] = $clean;
        }
    }

    return implode( ',', array_unique( $valid ) );
}

/**
 * Output <link rel="preconnect"> + dns-prefetch per i domini configurati.
 *
 * Sorgente: option nxc_performance_settings['preconnect_domains'] (pagina
 * Theme Options) con fallback sul theme mod nxc_preconnect_domains
 * (Customizer). Le due sorgenti erano disallineate: il campo della pagina
 * Performance non veniva mai letto.
 */
function nxc_output_preconnect_tags() {
    $settings = get_option( 'nxc_performance_settings', array() );
    $domains  = ( is_array( $settings ) && isset( $settings['preconnect_domains'] ) )
        ? $settings['preconnect_domains']
        : get_theme_mod( 'nxc_preconnect_domains', '' );

    if ( empty( $domains ) ) {
        return;
    }

    $domains = array_map( 'trim', explode( ',', $domains ) );
    $domains = array_filter( $domains );

    if ( empty( $domains ) ) {
        return;
    }

    foreach ( array_unique( $domains ) as $domain ) {
        // Validazione: solo hostname, mai URL completi (no doppio protocollo).
        if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)+$/i', $domain ) ) {
            continue;
        }

        $url = 'https://' . $domain;
        // NB: niente crossorigin sul preconnect: romperebbe le richieste
        // cookie-free/credentialed verso il dominio (es. font con CORS).
        echo '<link rel="preconnect" href="' . esc_url( $url ) . '">' . "\n";
        echo '<link rel="dns-prefetch" href="' . esc_url( $url ) . '">' . "\n";
    }
}
add_action( 'wp_head', 'nxc_output_preconnect_tags', 1 );

// ============================================================================
// 5. Controlled Script Loading Strategy (Defer / Async).
// ============================================================================

/**
 * Defer non-critical scripts without breaking Elementor Pro or CMP.
 * Only applies to scripts that do not need synchronous execution.
 */
function nxc_defer_non_critical_scripts( $tag, $handle, $src ) {

    // MAI rinviare gli script di wp-admin: il filter gira anche in admin e
    // aggiungere "defer" agli script dell'editor (jQuery, Gutenberg, TinyMCE)
    // ne impedisce il boot — gli script inline di admin verrebbero eseguiti
    // prima degli esterni rinviati → editor bianco/rotto.
    if ( is_admin() ) {
        return $tag;
    }

    // Never defer the CMP (Module 1) script - must be synchronous.
    $critical_handles = array(
        'nxc-cmp-consent',
        'cmp-consent',
        'nxc-cmp',
        'gtag',
        'google-tag-manager',
        'gtm',
        'elementor-frontend',
        'elementor-pro',
        'elementor',
    );

    if ( in_array( $handle, $critical_handles, true ) ) {
        return $tag;
    }

    // Solo script esterni (con src), già privi di defer/async.
    if ( empty( $src )
        || false !== strpos( $tag, 'defer' )
        || false !== strpos( $tag, 'async' )
        || false !== strpos( $src, 'wp-content/plugins/elementor/assets/js/modules' )
    ) {
        return $tag;
    }

    // Inserisce "defer" nel tag ESISTENTE preservando tutti gli attributi
    // originali (id, integrity, data-*...). Ricostruire il tag da zero
    // perderebbe id/integrity e romperebbe le dipendenze.
    $tag = preg_replace( '/^<script\b/i', '<script defer', $tag, 1 );

    return $tag;
}
add_filter( 'script_loader_tag', 'nxc_defer_non_critical_scripts', 10, 3 );

// ============================================================================
// 6. Optimize Default WordPress Embeds (iframe lazy + noembed fallback).
// ============================================================================

/**
 * Ensure embed oEmbed URLs do not output discovery link tags.
 *
 * Limitato ai discovery link di wp_head: le rimozioni originali
 * (wp_oembed_register_route, filter 'pre_oembed_result') erano no-op o
 * distruttive — il filter reale del core è 'oembed_dataparse' →
 * wp_filter_oembed_result, e rimuovere la route REST rompe gli embed.
 */
function nxc_disable_embed_discovery_links() {
    remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );
    remove_action( 'wp_head', 'wp_oembed_add_host_js' );
}
add_action( 'after_setup_theme', 'nxc_disable_embed_discovery_links', 20 );
