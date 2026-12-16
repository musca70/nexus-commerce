<?php
/**
 * Nexus Commerce functions and definitions
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Theme constants.
 */
// Fonte unica di verità per la versione: header "Version:" di style.css.
// La costante resta per compatibilità col codice che la referenzia; derivarla
// dall'header evita il drift già osservato in passato (1.0.0 qui vs 1.1.0 lì).
// Bump obbligatorio a ogni fix/feature release (vedi PROJECT_RULES 10.8).
$nxc_theme_version = wp_get_theme()->get( 'Version' );
define( 'NXC_VERSION', $nxc_theme_version ? $nxc_theme_version : '1.3.1' );
define( 'NXC_DIR', get_template_directory() );
define( 'NXC_URI', get_template_directory_uri() );

/**
 * Load Theme Setup module (WooCommerce/Elementor support, font locals, bloat removal).
 */
require NXC_DIR . '/inc/setup.php';

/**
 * Load Custom Header implementation (header image styles + admin preview).
 * Required by the custom-header support callbacks registered in inc/setup.php:
 * WordPress hooks `wp-head-callback` to wp_head automatically, so without
 * this file every front-end request fatals with "Call to undefined function".
 */
require NXC_DIR . '/inc/custom-header.php';

/**
 * Load template functions (posts navigation used by index.php).
 */
require NXC_DIR . '/inc/template-functions.php';

/**
 * Load native CMP (GDPR + Google Consent Mode v2).
 */
require NXC_DIR . '/inc/cmp-consent.php';

/**
 * Load Tracking & DataLayer module (GA4, GTM, Meta Pixel, CAPI).
 */
require NXC_DIR . '/inc/tracking-datalayer.php';

/**
 * Load Performance optimization module (bloat removal, asset optimization, lazy loading).
 */
require NXC_DIR . '/inc/performance.php';

/**
 * Load Security Hardening & GDPR compliance module.
 */
require NXC_DIR . '/inc/security-gdpr.php';

/**
 * Load SEO & Schema Markup module (JSON-LD, OG/Twitter, breadcrumbs).
 */
require NXC_DIR . '/inc/seo-schema.php';

/**
 * Load Variation Swatches module (visual product attribute selectors).
 */
if ( class_exists( 'WooCommerce' ) ) {
    require NXC_DIR . '/inc/variation-swatches.php';
}

/**
 * Load unified Theme Options admin panel (General, GDPR, Tracking, Performance tabs).
 */
require NXC_DIR . '/inc/theme-options.php';

/**
 * Load Legal Pages module (Privacy/Cookie Policy/Terms generation, consent retention).
 * NB: deve essere richiesto DOPO theme-options.php — il sottomenu "Pagine
 * legali" si registra su admin_menu con il padre 'nexus-commerce' e, se il
 * menu padre non esiste ancora, la pagina resta orfana (404 in admin).
 */
require NXC_DIR . '/inc/legal-pages.php';

/**
 * Load Newsletter subscription module (shortcode, REST API, multi-provider).
 */
require NXC_DIR . '/inc/newsletter.php';

/**
 * Load Abandoned Cart Recovery module (capture, WP-CRON reminders, email templates).
 */
if ( class_exists( 'WooCommerce' ) ) {
    require NXC_DIR . '/inc/abandoned-cart.php';
}

/**
 * Load Store Analytics module (KPI dashboard, bar chart, CSV export).
 */
if ( class_exists( 'WooCommerce' ) ) {
    require NXC_DIR . '/inc/store-analytics.php';
}

/**
 * Load Elementor integration module (Theme Builder locations).
 * Gated su Elementor, NON su WooCommerce: i template Theme Builder
 * (header/footer/single/archive) devono funzionare anche senza WooCommerce.
 * Il hook register_locations scatta solo con Elementor Pro attivo.
 */
if ( class_exists( 'Elementor\Plugin' ) ) {
    require NXC_DIR . '/inc/elementor.php';
}

/**
 * Load Elementor WooCommerce integration module (AJAX/REST carrello, shortcodes, asset WC UX).
 */
if ( class_exists( 'WooCommerce' ) ) {
    require NXC_DIR . '/inc/elementor-woocommerce.php';
}
