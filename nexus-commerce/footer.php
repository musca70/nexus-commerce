    </div><!-- #content -->

    <?php
    // Elementor Pro Theme Builder: se un template "Footer" è assegnato alla
    // pagina corrente Elementor lo renderizza; altrimenti fallback al footer
    // nativo del tema.
    if ( ! function_exists( 'elementor_theme_do_location' ) || ! elementor_theme_do_location( 'footer' ) ) :
    ?>
    <footer id="colophon" class="site-footer" role="contentinfo">
        <div class="site-info">
            <?php esc_html_e( 'Copyright &copy; ', 'nexus-commerce' ); ?>
            <?php echo esc_html( wp_date( 'Y' ) ); ?>
            <?php echo esc_html( get_bloginfo( 'name' ) ); ?>
            <?php esc_html_e( '. All rights reserved.', 'nexus-commerce' ); ?>
        </div><!-- .site-info -->

        <?php
        // Link legali (Privacy, Cookie Policy, Condizioni di Vendita) +
        // pulsante "Gestisci cookie" per rivedere le preferenze in ogni momento.
        if ( function_exists( 'nxc_legal_footer_nav' ) ) {
            echo nxc_legal_footer_nav(); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML giàescaped dal helper.
        }
        ?>
    </footer><!-- #colophon -->
    <?php endif; ?>
</div><!-- #page -->

<?php wp_footer(); ?>
</body>
</html>
