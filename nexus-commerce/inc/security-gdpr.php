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
 *
 * Fonti dati associabili a un'email:
 *  - nxc_consent_sources + nxc_consent_logs: il consenso marketing generato
 *    all'iscrizione newsletter è tracciato PER EMAIL nella tabella fonti
 *    (collegata al registro anonimo via consent_id);
 *  - nxc_newsletter_subscribers: righe iscrizione (stato, provider, consenso);
 *  - meta ordine _nxc_privacy_* / _nxc_terms_* (HPOS-safe via wc_get_orders).
 *
 * NB: il registro CMP nxc_consent_logs è ANONIMO per design (nessuna colonna
 * email, solo ip_hash): le entries generate dal solo banner non sono
 * associabili a un'email e non vengono né esportate né cancellate da questi
 * callback.
 * --------------------------------------------------------------------------
 */

/** Helper: get the custom consent-logs table name. */
function nxc_consent_logs_table() {
    global $wpdb;
    return $wpdb->prefix . 'nxc_consent_logs';
}

/**
 * Helper: verifica l'esistenza di una tabella (le tabelle del tema sono
 * create lazy dai rispettivi moduli: su siti aggiornati senza riattivazione
 * del tema potrebbero non esserci ancora).
 *
 * @param string $table Nome tabella completo (prefisso incluso).
 * @return bool
 */
function nxc_table_exists( $table ) {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
}

/**
 * Recupera le righe del registro consensi (CMP) associabili a un'email,
 * tramite la tabella delle fonti newsletter (email -> consent_id -> log).
 *
 * @param string $email Email già sanitizzata.
 * @return array Array di righe associative (vuoto se tabelle assenti).
 */
function nxc_get_consent_rows_for_email( $email ) {
    global $wpdb;

    $logs_table    = nxc_consent_logs_table();
    $sources_table = $wpdb->prefix . 'nxc_consent_sources';

    if ( ! nxc_table_exists( $logs_table ) || ! nxc_table_exists( $sources_table ) ) {
        return array();
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT l.consent_id, l.timestamp, l.policy_version, l.consent_categories, l.ip_hash, l.user_agent,
                    s.source_name, s.created_at AS source_created_at
             FROM {$sources_table} s
             INNER JOIN {$logs_table} l ON l.consent_id = s.consent_id
             WHERE s.email = %s
             ORDER BY s.created_at DESC
             LIMIT 50",
            $email
        ),
        ARRAY_A
    );

    return is_array( $rows ) ? $rows : array();
}

/**
 * Exporter WP Personal Data: esporta i dati personali Nexus Commerce
 * associati a un'email (consensi newsletter, iscrizioni, meta ordini).
 *
 * Contratto WP: callback( $email, $page ) → array( 'data' => group[], 'done' => bool ).
 * Ogni gruppo è un array di pair array( 'name' => ..., 'value' => ... ).
 *
 * @param string $email Email dell'utente.
 * @param int    $page  Pagina corrente (gli ordini sono paginati a 50 per volta).
 * @return array
 */
function nxc_export_consent_logs( $email, $page = 1 ) {
    global $wpdb;

    $email = sanitize_email( $email );
    $page  = max( 1, intval( $page ) );

    if ( empty( $email ) || ! is_email( $email ) ) {
        return array(
            'data' => array(),
            'done' => true,
        );
    }

    $data = array();

    // 1. Consensi CMP registrati via iscrizione newsletter (fonti -> registro).
    foreach ( nxc_get_consent_rows_for_email( $email ) as $row ) {
        $data[] = array(
            array(
                'name'  => __( 'Consent ID', 'nexus-commerce' ),
                'value' => esc_html( $row['consent_id'] ),
            ),
            array(
                'name'  => __( 'Consent Source', 'nexus-commerce' ),
                'value' => esc_html( $row['source_name'] ),
            ),
            array(
                'name'  => __( 'Consent Categories', 'nexus-commerce' ),
                'value' => esc_textarea( $row['consent_categories'] ),
            ),
            array(
                'name'  => __( 'Policy Version', 'nexus-commerce' ),
                'value' => esc_html( $row['policy_version'] ),
            ),
            array(
                'name'  => __( 'Consent Date', 'nexus-commerce' ),
                'value' => esc_html( $row['timestamp'] ),
            ),
            array(
                'name'  => __( 'IP Hash', 'nexus-commerce' ),
                'value' => esc_html( $row['ip_hash'] ),
            ),
            array(
                'name'  => __( 'User Agent', 'nexus-commerce' ),
                'value' => esc_html( $row['user_agent'] ),
            ),
        );
    }

    // 2. Righe iscrizione newsletter locale.
    $subscribers_table = $wpdb->prefix . 'nxc_newsletter_subscribers';

    if ( nxc_table_exists( $subscribers_table ) ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT status, provider, mailing_list_id, consent_marketing, confirmed_at, submitted_at
                 FROM {$subscribers_table}
                 WHERE email = %s
                 LIMIT 50",
                $email
            ),
            ARRAY_A
        );

        foreach ( (array) $rows as $row ) {
            $data[] = array(
                array(
                    'name'  => __( 'Newsletter Status', 'nexus-commerce' ),
                    'value' => esc_html( $row['status'] ),
                ),
                array(
                    'name'  => __( 'Newsletter Provider', 'nexus-commerce' ),
                    'value' => esc_html( $row['provider'] ),
                ),
                array(
                    'name'  => __( 'Mailing List ID', 'nexus-commerce' ),
                    'value' => esc_html( $row['mailing_list_id'] ),
                ),
                array(
                    'name'  => __( 'Marketing Consent', 'nexus-commerce' ),
                    'value' => $row['consent_marketing']
                        ? __( 'Sì', 'nexus-commerce' )
                        : __( 'No', 'nexus-commerce' ),
                ),
                array(
                    'name'  => __( 'Confirmed At', 'nexus-commerce' ),
                    'value' => esc_html( $row['confirmed_at'] ),
                ),
                array(
                    'name'  => __( 'Submitted At', 'nexus-commerce' ),
                    'value' => esc_html( $row['submitted_at'] ),
                ),
            );
        }
    }

    // 3. Meta consenso privacy/terms sugli ordini (HPOS-safe).
    $orders = array();

    if ( function_exists( 'wc_get_orders' ) ) {
        $orders = wc_get_orders(
            array(
                'billing_email' => $email,
                'meta_query'    => array(
                    // Chiave esistente (senza value = EXISTS): l'exporter non
                    // modifica i dati, la paginazione su questo set è stabile.
                    array( 'key' => '_nxc_privacy_accepted' ),
                ),
                'limit'  => 50,
                'paged'  => $page,
                'return' => 'objects',
            )
        );

        $orders = is_array( $orders ) ? $orders : array();

        foreach ( $orders as $order ) {
            $privacy_ts = intval( $order->get_meta( '_nxc_privacy_accepted_at' ) );
            $terms_ts   = intval( $order->get_meta( '_nxc_terms_accepted_at' ) );

            $data[] = array(
                array(
                    'name'  => __( 'Order ID', 'nexus-commerce' ),
                    'value' => esc_html( $order->get_id() ),
                ),
                array(
                    'name'  => __( 'Privacy Policy Accepted', 'nexus-commerce' ),
                    'value' => esc_html( $order->get_meta( '_nxc_privacy_accepted' ) ),
                ),
                array(
                    'name'  => __( 'Privacy Policy Accepted At', 'nexus-commerce' ),
                    'value' => $privacy_ts ? wp_date( 'Y-m-d H:i:s', $privacy_ts ) : '',
                ),
                array(
                    'name'  => __( 'Privacy Policy Version', 'nexus-commerce' ),
                    'value' => esc_html( $order->get_meta( '_nxc_privacy_policy_version' ) ),
                ),
                array(
                    'name'  => __( 'Terms Accepted', 'nexus-commerce' ),
                    'value' => esc_html( $order->get_meta( '_nxc_terms_accepted' ) ),
                ),
                array(
                    'name'  => __( 'Terms Accepted At', 'nexus-commerce' ),
                    'value' => $terms_ts ? wp_date( 'Y-m-d H:i:s', $terms_ts ) : '',
                ),
                array(
                    'name'  => __( 'Terms Policy Version', 'nexus-commerce' ),
                    'value' => esc_html( $order->get_meta( '_nxc_terms_policy_version' ) ),
                ),
            );
        }
    }

    return array(
        'data' => $data,
        'done' => count( $orders ) < 50,
    );
}

// Register the exporter.
function nxc_register_consent_exporter( $exporters ) {
    $exporters['nxc-consent-logs'] = array(
        'exporter_friendly_name' => __( 'Consenso e Newsletter (Nexus Commerce)', 'nexus-commerce' ),
        'callback'              => 'nxc_export_consent_logs',
    );
    return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'nxc_register_consent_exporter' );

/**
 * Eraser WP Personal Data: rimuove i dati personali Nexus Commerce
 * associati a un'email.
 *
 * Contratto WP: callback( $email, $page ) → array(
 *   'items_removed' => bool, 'items_retained' => array,
 *   'messages' => array, 'done' => bool
 * ). NB: il core legge 'messages' (PLURALE, array): la key 'message'
 * singolare viene ignorata; 'done' => false senza progresso fa richiede
 * pagine all'infinito. Qui l'operazione è single-pass → done sempre true.
 *
 * @param string $email Email dell'utente.
 * @param int    $page  Pagina corrente (ignorata: single-pass).
 * @return array
 */
function nxc_erase_consent_logs( $email, $page = 1 ) {
    global $wpdb;

    $email = sanitize_email( $email );

    if ( empty( $email ) || ! is_email( $email ) ) {
        return array(
            'items_removed'  => false,
            'items_retained' => array(),
            'messages'       => array(
                __( 'Indirizzo email non valido: nessuna cancellazione eseguita.', 'nexus-commerce' ),
            ),
            'done'           => true,
        );
    }

    $messages      = array();
    $total_removed = 0;

    // 1. Fonti consenso newsletter + righe del registro CMP a esse collegate.
    $sources_table = $wpdb->prefix . 'nxc_consent_sources';
    $logs_table    = nxc_consent_logs_table();

    if ( nxc_table_exists( $sources_table ) ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $consent_ids = array_filter(
            (array) $wpdb->get_col(
                $wpdb->prepare( "SELECT consent_id FROM {$sources_table} WHERE email = %s", $email )
            )
        );

        if ( $consent_ids ) {
            if ( nxc_table_exists( $logs_table ) ) {
                $placeholders = implode( ',', array_fill( 0, count( $consent_ids ), '%s' ) );

                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->query(
                    $wpdb->prepare(
                        "DELETE FROM {$logs_table} WHERE consent_id IN ({$placeholders})",
                        $consent_ids
                    )
                );
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$sources_table} WHERE email = %s",
                    $email
                )
            );

            $total_removed += count( $consent_ids );

            $messages[] = sprintf(
                /* translators: %d: numero di consensi rimossi. */
                __( 'Rimossi %d consensi (iscrizione newsletter) dal registro.', 'nexus-commerce' ),
                count( $consent_ids )
            );
        }
    }

    // 2. Iscrizioni newsletter locali (l'email è il dato personale: delete).
    $subscribers_table = $wpdb->prefix . 'nxc_newsletter_subscribers';

    if ( nxc_table_exists( $subscribers_table ) ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $subs_count = (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM {$subscribers_table} WHERE email = %s", $email )
        );

        if ( $subs_count > 0 ) {
            $wpdb->delete( $subscribers_table, array( 'email' => $email ), array( '%s' ) );
            $total_removed += $subs_count;

            $messages[] = sprintf(
                /* translators: %d: numero di iscrizioni rimosse. */
                __( 'Rimossa %d iscrizione alla newsletter.', 'nexus-commerce' ),
                $subs_count
            );
        }
    }

    // 3. Meta consenso privacy/terms sugli ordini (HPOS-safe).
    $orders_anonymised = nxc_anonymise_consent_in_orders( $email );

    if ( $orders_anonymised > 0 ) {
        $total_removed += $orders_anonymised;

        $messages[] = sprintf(
            /* translators: %d: numero di ordini bonificati. */
            __( 'Rimosse le meta consenso privacy/terms da %d ordini.', 'nexus-commerce' ),
            $orders_anonymised
        );
    }

    // 4. Nota: il registro CMP anonimo non è cancellabile per email.
    $messages[] = __( 'Nota: i consensi registrati dal banner CMP senza iscrizione newsletter sono anonimi per design (solo hash IP, nessun indirizzo email) e non sono associabili a questa richiesta di cancellazione.', 'nexus-commerce' );

    return array(
        'items_removed'  => $total_removed > 0,
        'items_retained' => array(),
        'messages'       => $messages,
        'done'           => true,
    );
}

function nxc_register_consent_erasure( $erasers ) {
    $erasers['nxc-consent-logs'] = array(
        'eraser_friendly_name' => __( 'Consenso e Newsletter (Nexus Commerce)', 'nexus-commerce' ),
        'callback'             => 'nxc_erase_consent_logs',
    );
    return $erasers;
}
add_filter( 'wp_privacy_personal_data_erasers', 'nxc_register_consent_erasure', 10, 1 );

/**
 * Rimuove le meta consenso privacy/terms dagli ordini di un'email.
 *
 * HPOS-safe: wc_get_orders usa il data store corretto (una query diretta su
 * wp_postmeta ignorerebbe gli ordini con HPOS attivo).
 *
 * Paginazione stabile: il set è filtrato per billing_email (non viene
 * modificato durante il loop) e la verifica sulle meta consenso avviene in
 * PHP. Il pattern originale (filtro meta_query + aggiornamento meta
 * progressivo) skippava gli ordini: modificare il meta faceva restringere
 * il set matchato e la pagina 2 ripartiva da metà lista.
 *
 * Le meta vengono CANCELLATE (non sovrascritte con '0'): sono dati personali
 * e la rimozione rende l'operazione idempotente ai re-run dell'eraser.
 *
 * @param string $email Email di billing.
 * @return int Numero di ordini bonificati.
 */
function nxc_anonymise_consent_in_orders( $email ) {
    $email = sanitize_email( $email );

    if ( empty( $email ) || ! function_exists( 'wc_get_orders' ) ) {
        return 0;
    }

    $anonymised = 0;
    $page       = 1;

    do {
        $orders = wc_get_orders(
            array(
                'billing_email' => $email,
                'limit'         => 50,
                'paged'         => $page,
                'return'        => 'ids',
            )
        );

        $orders = is_array( $orders ) ? $orders : array();

        foreach ( $orders as $order_id ) {
            $order = wc_get_order( $order_id );
            if ( ! $order ) {
                continue;
            }

            // Nessun consenso registrato su questo ordine: skip.
            if ( '' === (string) $order->get_meta( '_nxc_privacy_accepted' )
                && '' === (string) $order->get_meta( '_nxc_terms_accepted' ) ) {
                continue;
            }

            $order->delete_meta_data( '_nxc_privacy_accepted' );
            $order->delete_meta_data( '_nxc_privacy_accepted_at' );
            $order->delete_meta_data( '_nxc_privacy_policy_version' );
            $order->delete_meta_data( '_nxc_terms_accepted' );
            $order->delete_meta_data( '_nxc_terms_accepted_at' );
            $order->delete_meta_data( '_nxc_terms_policy_version' );
            $order->save();

            $anonymised++;
        }

        $page++;
    } while ( count( $orders ) === 50 );

    return $anonymised;
}
