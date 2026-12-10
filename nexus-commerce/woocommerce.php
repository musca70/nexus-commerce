<?php
/**
 * The WooCommerce template file.
 *
 * WooCommerce usa questo template (quando presente nel tema) per tutte le
 * pagine commerce: shop, archivio prodotti e singolo prodotto. Se Elementor
 * Pro ha un template Theme Builder assegnato alla pagina corrente
 * (location "Single Product" o "Product Archive", oppure le core
 * "single"/"archive"), Elementor lo renderizza; altrimenti fallback al
 * markup nativo WooCommerce tramite woocommerce_content().
 *
 * NB: niente get_sidebar() qui — come nel comportamento storico del tema le
 * pagine WooCommerce non mostrano la sidebar (il wrapper del plugin
 * WooCommerce non la includeva).
 *
 * @package Nexus_Commerce
 * @see https://woocommerce.com/document/tutorial-setting-up-woocommerce-template-files/
 */

get_header();

$nxc_elementor_handled = false;

if ( function_exists( 'elementor_theme_do_location' ) ) {
	if ( is_singular( 'product' ) ) {
		$nxc_elementor_handled = elementor_theme_do_location( 'single-product' ) || elementor_theme_do_location( 'single' );
	} else {
		$nxc_elementor_handled = elementor_theme_do_location( 'product-archive' ) || elementor_theme_do_location( 'archive' );
	}
}

if ( ! $nxc_elementor_handled ) : ?>

	<div id="primary" class="content-area content-area--woocommerce">
		<main id="main" class="site-main">
			<?php woocommerce_content(); ?>
		</main><!-- #main -->
	</div><!-- #primary -->

<?php endif;

get_footer();