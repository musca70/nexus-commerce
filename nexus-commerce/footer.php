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
            <?php esc_html_e( ' Your Company. All rights reserved.', 'nexus-commerce' ); ?>
        </div><!-- .site-info -->
    </footer><!-- #colophon -->
    <?php endif; ?>
</div><!-- #page -->

<?php wp_footer(); ?>
</body>
</html>
