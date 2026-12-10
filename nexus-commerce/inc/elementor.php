<?php
/**
 * Nexus Commerce — Elementor Integration Module
 *
 * Integrazione core con Elementor / Elementor Pro Theme Builder, INDIPENDENTE
 * da WooCommerce: le location Theme Builder vengono registrate qui così i
 * template creati con Theme Builder funzionano anche senza WooCommerce attivo.
 *
 * I template assegnati alle location vengono renderizzati dai template del
 * tema tramite elementor_theme_do_location() (header.php, footer.php,
 * page.php, index.php, woocommerce.php), con fallback al markup nativo del
 * tema quando nessun template è assegnato o Elementor Pro non è attivo.
 *
 * NB: il hook elementor/theme/register_locations scatta solo con Elementor Pro
 * attivo (Theme Builder è una funzione Pro); con Elementor free questo modulo
 * resta inerte ma non causa errori.
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// ================================================================
// 1.  Elementor Pro Theme Locations
// ================================================================

/**
 * Registra tutte le location theme supportate da Elementor Pro.
 *
 * `elementor/theme/register_locations` è un'ACTION invocata da
 * Locations_Manager::register_locations() che passa l'istanza del manager
 * (da Elementor Pro 2.0 l'API è interamente a oggetti/metodi, non array).
 *
 * @param object $elementor_theme_manager ElementorPro\Modules\ThemeBuilder\Classes\Locations_Manager.
 */
function nxc_register_elementor_locations( $elementor_theme_manager ) {
	if ( ! is_object( $elementor_theme_manager ) || ! method_exists( $elementor_theme_manager, 'register_location' ) ) {
		return;
	}

	// Location core (header, footer, single, archive, ...). NB: il metodo si
	// chiama register_all_core_location() — SINGOLARE — e non esiste una
	// forma plurale: cercarlo con il nome sbagliato causerebbe un exit
	// prematuro e le location non verrebbero mai registrate.
	if ( method_exists( $elementor_theme_manager, 'register_all_core_location' ) ) {
		$elementor_theme_manager->register_all_core_location();
	}

	// Location WooCommerce custom. Chiave corretta per il nome nella UI
	// dell'editor: 'label' ('prettyName' apparteneva alla API pre-2.0).
	$elementor_theme_manager->register_location(
		'single-product',
		array(
			'label' => esc_html__( 'Single Product', 'nexus-commerce' ),
		)
	);

	$elementor_theme_manager->register_location(
		'product-archive',
		array(
			'label' => esc_html__( 'Product Archive', 'nexus-commerce' ),
		)
	);
}
add_action( 'elementor/theme/register_locations', 'nxc_register_elementor_locations' );