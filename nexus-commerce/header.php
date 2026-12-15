<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="profile" href="http://gmpg.org/xfn/11">
    <link rel="pingback" href="<?php bloginfo( 'pingback_url' ); ?>">
    <?php wp_head(); ?>
</head>

<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link screen-reader-text" href="#content"><?php esc_html_e( 'Skip to content', 'nexus-commerce' ); ?></a>
<div id="page" class="site">
    <?php
    // Elementor Pro Theme Builder: se un template "Header" è assegnato alla
    // pagina corrente Elementor lo renderizza e restituisce true; altrimenti
    // fallback al markup header nativo del tema. elementor_theme_do_location()
    // esiste solo con Elementor Pro attivo.
    if ( ! function_exists( 'elementor_theme_do_location' ) || ! elementor_theme_do_location( 'header' ) ) :
    ?>
    <header id="masthead" class="site-header" role="banner">
        <?php
        // Logo: se impostato in Aspetto > Logo del sito usa quello,
        // altrimenti fallback al mark SVG del tema + titolo del sito.
        if ( function_exists( 'the_custom_logo' ) && has_custom_logo() ) {
            the_custom_logo();
        } else {
            ?>
            <a class="site-logo-fallback" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
                <img src="<?php echo esc_url( get_theme_file_uri( 'assets/images/logo.svg' ) ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" width="64" height="64" />
                <span class="site-title-fallback"><?php bloginfo( 'name' ); ?></span>
            </a>
            <?php
        }
        ?>
        <nav id="site-navigation" class="main-navigation" role="navigation">
            <button class="menu-toggle" aria-controls="primary-menu" aria-expanded="false"><?php esc_html_e( 'Primary Menu', 'nexus-commerce' ); ?></button>
            <?php
            wp_nav_menu( array(
                'theme_location' => 'primary',
                'menu_id'        => 'primary-menu',
            ) );
            ?>
        </nav><!-- #site-navigation -->
    </header><!-- #masthead -->
    <?php endif; ?>

    <div id="content" class="site-content">
