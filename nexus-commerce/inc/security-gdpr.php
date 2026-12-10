<?php
/**
 * Security Hardening & GDPR Compliance Module
 *
 * HTTP security headers, WordPress hardening,
 * WooCommerce checkout privacy consent + WP Personal Data exporters/erasers.
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * --------------------------------------------------------------------------
 * 1. HTTP SECURITY HEADERS
 * --------------------------------------------------------------------------
 */
function nxc_security_headers() {
    header( 'X-Content-Type-Options: nosniff', true );
    header( 'X-Frame-Options: SAMEORIGIN', true );
    header( 'Referrer-Policy: strict-origin-when-cross-origin', true );
    header(
        'Permissions-Policy: camera=(), microphone=(), geolocation=()',
        true
    );
}
add_action( 'send_headers', 'nxc_security_headers', 20 );

/**
 * --------------------------------------------------------------------------
 * 2. WORDPRESS HARDENING
 * --------------------------------------------------------------------------
 */

// Disable XML-RPC.
function nxc_disable_xmlrpc() {
    return false;
}
add_filter( 'xmlrpc_enabled', 'nxc_disable_xmlrpc' );

// Remove WordPress version from scripts/styles query strings + feeds.
function nxc_strip_version( $src ) {
    if ( false !== strpos( $src, 'ver=' . get_bloginfo( 'version' ) ) ) {
        $src = remove_query_arg( 'ver', $src );
    }
    return $src;
}
add_filter( 'style_loader_src', 'nxc_strip_version' );
add_filter( 'script_loader_src', 'nxc_strip_version' );

function nxc_remove_version_feeds() {
    return '';
}
add_filter( 'rss_version', 'nxc_remove_version_feeds' );
add_filter( 'rss2_version', 'nxc_remove_version_feeds' );

// Block author enumeration for non-admin users.
function nxc_block_author_enum( $parse_query ) {
    if (
        ! is_admin()
        && is_author()
        && ! current_user_can( 'manage_options' )
    ) {
        $parse_query->query['error'] = '404';
        $parse_query->is_404       = true;
        $parse_query->is_archive   = false;
        $parse_query->is_author    = false;
        status_header( 404 );
    }
}
add_action( 'pre_get_posts', 'nxc_block_author_enum' );

/**
 * --------------------------------------------------------------------------
 * 3. WOOCOMMERCE CHECKOUT PRIVACY CONSENT
 * --------------------------------------------------------------------------
 */

// Inject the privacy-policy checkbox fields into checkout.
function nxc_checkout_privacy_fields() {
    $privacy_url  = get_permalink( get_option( 'nxc_privacy_page_id', 0 ) );
    $terms_url    = get_permalink( get_option( 'nxc_terms_page_id', 0 ) );
    $privacy_text = esc_html( get_option( 'nxc_privacy_page_title', __( 'Privacy Policy', 'nexus-commerce' ) ) );
    $terms_text   = esc_html( get_option( 'nxc_terms_page_title', __( 'Terms and Conditions', 'nexus-commerce' ) ) );

    $checkout_inline_js = "
        (function($) {
            var cv = $( '#consent-checkbox-value' ).val() || '0';
            $( '#nxc-privacy-check' ).prop( 'checked', cv === '1' );
        })(jQuery);
    ";
    wp_add_inline_script( 'wc-checkout', wp_kses_data( $checkout_inline_js ), 'after' );
    ?>
    <div class="nxc-checkout-privacy">
        <label for="nxc-privacy-check">
            <input
                type="checkbox"
                id="nxc-privacy-check"
                name="nxc_privacy_accepted"
                value="1"
                <?php checked( filter_input( INPUT_POST, 'nxc_privacy_accepted', FILTER_SANITIZE_NUMBER_INT ), 1 ); ?>
            />
            <?php
            // NB: il link non può passare da esc_html() (verrebbe stampato
            // come testo letterale): wp_kses permite solo il tag <a>.
            printf(
                /* translators: %s: Privacy Policy link */
                esc_html__( 'I have read and accept the %s.', 'nexus-commerce' ),
                wp_kses(
                    $privacy_url
                        ? sprintf( '<a href="%s">%s</a>', esc_url( $privacy_url ), $privacy_text )
                        : $privacy_text,
                    array( 'a' => array( 'href' => array() ) )
                )
            );
            ?>
        </label>

        <label for="nxc-terms-check" class="nxc-terms-label">
            <input
                type="checkbox"
                id="nxc-terms-check"
                name="nxc_terms_accepted"
                value="1"
                <?php checked( filter_input( INPUT_POST, 'nxc_terms_accepted', FILTER_SANITIZE_NUMBER_INT ), 1 ); ?>
            />
            <?php
            printf(
                /* translators: %s: Terms link */
                esc_html__( 'I have read and accept the %s.', 'nexus-commerce' ),
                wp_kses(
                    $terms_url
                        ? sprintf( '<a href="%s">%s</a>', esc_url( $terms_url ), $terms_text )
                        : $terms_text,
                    array( 'a' => array( 'href' => array() ) )
                )
            );
            ?>
        </label>

        <input type="hidden" id="consent-checkbox-value" value="<?php echo esc_attr( filter_input( INPUT_POST, 'nxc_privacy_accepted', FILTER_SANITIZE_NUMBER_INT ) ?: '0' ); ?>" />
        <input type="hidden" id="consent-terms-value" value="<?php echo esc_attr( filter_input( INPUT_POST, 'nxc_terms_accepted', FILTER_SANITIZE_NUMBER_INT ) ?: '0' ); ?>" />
    </div>
    <?php
}
// NB: il hook del core è 'woocommerce_checkout_before_order_review'
// ('woocommerce_checkout_before_review' NON esiste: i campi non sarebbero
// mai stati renderizzati e la validazione avrebbe bloccato ogni checkout).
add_action( 'woocommerce_checkout_before_order_review', 'nxc_checkout_privacy_fields' );

// Validate + save consent into order meta.
function nxc_validate_checkout_privacy( $posted ) {
    $privacy = empty( $posted['nxc_privacy_accepted'] ) ? 0 : intval( $posted['nxc_privacy_accepted'] );
    $terms   = empty( $posted['nxc_terms_accepted'] ) ? 0 : intval( $posted['nxc_terms_accepted'] );

    // Store raw values for order creation (not yet sanitized — sanitise at order-save).
    if ( ! $privacy || ! $terms ) {
        wc_add_notice(
            esc_html__( 'Please accept both the Privacy Policy and Terms & Conditions to proceed.', 'nexus-commerce' ),
            'checkout'
        );
    }

    // Save into a global so the order-creation hook can read it.
    $GLOBALS['nxc_checkout_privacy'] = absint( $privacy );
    $GLOBALS['nxc_checkout_terms']   = absint( $terms );
}
add_action( 'woocommerce_checkout_process', 'nxc_validate_checkout_privacy' );

// Persist consent into the order meta.
function nxc_save_privacy_to_order( $order_id ) {
    // NB: la key è 'nxc_checkout_terms' (impostata in nxc_validate_checkout_privacy):
    // il riferimento originale a $GLOBALS['nxc_terms'] (inesistente) faceva
    // sempre uscire la funzione → consenso mai salvato sull'ordine.
    if ( empty( $GLOBALS['nxc_checkout_privacy'] ) || empty( $GLOBALS['nxc_checkout_terms'] ) ) {
        return;
    }

    $order = wc_get_order( $order_id );
    if ( ! $order ) {
        return;
    }

    // NB: sanitize (non esc_html) sui dati salvati in meta: esc_html
    // codificherebbe i caratteri speciali nel valore persistito.
    $privacy_version = sanitize_text_field( get_option( 'nxc_privacy_policy_version', '1.0' ) );
    $terms_version   = sanitize_text_field( get_option( 'nxc_terms_policy_version', '1.0' ) );

    $order->update_meta_data( '_nxc_privacy_accepted', $GLOBALS['nxc_checkout_privacy'] ? '1' : '0' );
    $order->update_meta_data( '_nxc_privacy_accepted_at', absint( current_time( 'timestamp' ) ) );
    $order->update_meta_data( '_nxc_privacy_policy_version', $privacy_version );

    $order->update_meta_data( '_nxc_terms_accepted', $GLOBALS['nxc_checkout_terms'] ? '1' : '0' );
    $order->update_meta_data( '_nxc_terms_accepted_at', absint( current_time( 'timestamp' ) ) );
    $order->update_meta_data( '_nxc_terms_policy_version', $terms_version );

    $order->save();
}
add_action( 'woocommerce_checkout_create_order', 'nxc_save_privacy_to_order', 10, 1 );

/**
 * --------------------------------------------------------------------------
 * 4. WP PERSONAL DATA EXPORTER / ERASER
 *    (wp_privacy_personal_data_exporters / wp_privacy_personal_data_erasers)
 *    Handles wp_nxc_consent_logs entries.
 * --------------------------------------------------------------------------
 */

/** Helper: get the custom consent-logs table name. */
function nxc_consent_logs_table() {
    global $wpdb;
    return $wpdb->prefix . 'nxc_consent_logs';
}

// Exporter: build the JSON export file.
function nxc_export_consent_logs( $email, $page = 1 ) {
    $table = nxc_consent_logs_table();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $rows = $GLOBALS['wpdb']->get_results(
        $GLOBALS['wpdb']->prepare(
            "SELECT * FROM {$table} WHERE user_email = %s ORDER BY created_at DESC LIMIT 50 OFFSET %d",
            sanitize_email( $email ),
            ( intval( $page ) - 1 ) * 50
        ),
        ARRAY_A
    );

    if ( ! $rows ) {
        return array(
            'data'  => array(),
            'done'  => true,
            'page'  => intval( $page ),
            'count' => 0,
        );
    }

    $data = array();
    foreach ( $rows as $row ) {
        $data[] = array(
            array(
                'name'  => __( 'Consent UUID', 'nexus-commerce' ),
                'value' => esc_html( $row['consent_uuid'] ?? '' ),
            ),
            array(
                'name'  => __( 'Consent Categories', 'nexus-commerce' ),
                'value' => esc_textarea( $row['categories'] ?? '' ),
            ),
            array(
                'name'  => __( 'Privacy Policy Version', 'nexus-commerce' ),
                'value' => esc_html( $row['privacy_policy_version'] ?? '' ),
            ),
            array(
                'name'  => __( 'Terms Policy Version', 'nexus-commerce' ),
                'value' => esc_html( $row['terms_policy_version'] ?? '' ),
            ),
            array(
                'name'  => __( 'Accepted At (UTC)', 'nexus-commerce' ),
                'value' => esc_html( $row['created_at'] ?? '' ),
            ),
            array(
                'name'  => __( 'IP Hash', 'nexus-commerce' ),
                'value' => esc_html( $row['ip_hash'] ?? '' ),
            ),
        );
    }

    return array(
        'data' => $data,
        'done' => false,
        'page' => intval( $page ),
        'count' => count( $rows ),
    );
}

// Register the exporter.
function nxc_register_consent_exporter( $exporters ) {
    $exporters['nxc-consent-logs'] = array(
        'exporter_friendly_name' => __( 'Consent Logs', 'nexus-commerce' ),
        'callback'              => 'nxc_export_consent_logs',
    );
    return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'nxc_register_consent_exporter' );

// Eraser: anonymise / delete consent-logs rows.
function nxc_erase_consent_logs( $email, $page = 1 ) {
    $table = nxc_consent_logs_table();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $ids = $GLOBALS['wpdb']->get_col(
        $GLOBALS['wpdb']->prepare(
            "SELECT id FROM {$table} WHERE user_email = %s ORDER BY created_at ASC LIMIT 50 OFFSET %d",
            sanitize_email( $email ),
            ( intval( $page ) - 1 ) * 50
        )
    );

    if ( ! $ids ) {
        return array(
            'items_removed' => false,
            'message'       => __( 'No consent logs found for this email.', 'nexus-commerce' ),
            'done'          => true,
        );
    }

    $ids_list = implode( ',', array_map( 'absint', $ids ) );

    // Delete consent-logs entries.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $GLOBALS['wpdb']->query( "DELETE FROM {$table} WHERE id IN ({$ids_list})" );

    // Also anonymise related order meta (optional helper).
    nxc_anonymise_consent_in_orders( sanitize_email( $email ) );

    return array(
        'items_removed' => true,
        'message'       => __( 'Consent logs for this email have been anonymised.', 'nexus-commerce' ),
        'done'          => false,
    );
}
add_filter( 'wp_privacy_personal_data_erasers', 'nxc_register_consent_erasure', 10, 1 );

function nxc_register_consent_erasure( $erasers ) {
    $erasers['nxc-consent-logs'] = array(
        'eraser_friendly_name' => __( 'Consent Logs', 'nexus-commerce' ),
        'callback'             => 'nxc_erase_consent_logs',
    );
    return $erasers;
}

// Anonymise order meta for a given email.
// HPOS-safe: wc_get_orders usa il data store corretto (la query su
// wp_postmeta originale ignorerebbe gli ordini con HPOS attivo).
function nxc_anonymise_consent_in_orders( $email ) {
    $email = sanitize_email( $email );

    if ( empty( $email ) || ! function_exists( 'wc_get_orders' ) ) {
        return;
    }

    $page = 1;

    do {
        $orders = wc_get_orders(
            array(
                'meta_query' => array(
                    array(
                        'key'   => '_nxc_privacy_accepted',
                        'value' => '1',
                    ),
                ),
                'limit'  => 50,
                'paged'  => $page,
                'return' => 'ids',
            )
        );

        foreach ( $orders as $order_id ) {
            $order = wc_get_order( $order_id );
            if ( ! $order ) {
                continue;
            }

            // Verify email match before anonymising.
            // NB: get_customer_email() non esiste su WC_Order: il metodo è
            // get_billing_email().
            if ( $order->get_billing_email() !== $email ) {
                continue;
            }

            $order->update_meta_data( '_nxc_privacy_accepted', '0' );
            $order->update_meta_data( '_nxc_privacy_accepted_at', '' );
            $order->update_meta_data( '_nxc_privacy_policy_version', '' );
            $order->update_meta_data( '_nxc_terms_accepted', '0' );
            $order->update_meta_data( '_nxc_terms_accepted_at', '' );
            $order->update_meta_data( '_nxc_terms_policy_version', '' );
            $order->save();
        }

        $page++;
    } while ( count( $orders ) === 50 );
}
