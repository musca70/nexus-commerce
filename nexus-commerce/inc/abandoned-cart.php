<?php
/**
 * Nexus Commerce — Abandoned Cart Recovery (Modulo 10).
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// ============================================================================
// 1.  CONSTANTS & DEFAULTS
// ============================================================================

define( 'NXC_ABANDONED_CART_DB_VERSION', '1.1' );
define( 'NXC_ABANDONED_CART_RECOVERY_WINDOW', 60 ); // minutes before flagged abandoned.
define( 'NXC_ABANDONED_CART_MAX_REMINDERS', 2 );
define( 'NXC_ABANDONED_CART_RECOVERY_WINDOW_SECONDS', 3600 );

// ============================================================================
// 2.  DATABASE SETUP (dbDelta + version option)
// ============================================================================

/**
 * Crea/aggiorna la tabella {$wpdb->prefix}nxc_abandoned_carts al cambio tema.
 */
function nxc_abandoned_cart_create_table(): void {
    global $wpdb;

    $db_version      = get_option( 'nxc_abandoned_cart_db_version', '' );
    $table_name      = $wpdb->prefix . 'nxc_abandoned_carts';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE {$table_name} (
        id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        session_key     VARCHAR(128) NOT NULL DEFAULT '',
        user_id         BIGINT UNSIGNED NOT NULL DEFAULT 0,
        email           VARCHAR(255) NOT NULL DEFAULT '',
        first_name      VARCHAR(128) NOT NULL DEFAULT '',
        cart_contents   LONGTEXT NOT NULL,
        cart_total      DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
        currency        VARCHAR(3) NOT NULL DEFAULT 'EUR',
        recovery_token  VARCHAR(64) NOT NULL DEFAULT '',
        status          VARCHAR(20) NOT NULL DEFAULT 'active',
        reminder_count  INT UNSIGNED NOT NULL DEFAULT 0,
        last_reminded_at  DATETIME NULL DEFAULT NULL,
        created_at      DATETIME NOT NULL,
        updated_at      DATETIME NOT NULL,
        PRIMARY KEY  (id),
        KEY session_key (session_key),
        KEY email (email),
        KEY status (status),
        KEY recovery_token (recovery_token)
    ) {$charset_collate};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );

    // registra la versione se è una nuova installazione.
    if ( empty( $db_version ) ) {
        update_option( 'nxc_abandoned_cart_db_version', NXC_ABANDONED_CART_DB_VERSION );
    }
}
add_action( 'after_switch_theme', 'nxc_abandoned_cart_create_table' );

// ============================================================================
// 3.  HELPERS
// ============================================================================

/**
 * Restituisce il nome della tabella abandoned carts.
 *
 * @return string
 */
function nxc_abandoned_cart_table_name(): string {
    global $wpdb;
    return $wpdb->prefix . 'nxc_abandoned_carts';
}

/**
 * Genera un token di recupero sicuro.
 *
 * @return string
 */
function nxc_abandoned_cart_generate_recovery_token(): string {
    return wp_generate_password( 48, false );
}

/**
 * Serializza una riga del carrello in un array salvabile in DB.
 *
 * Usa le chiavi native dell'item di WC()->cart->get_cart()
 * ('product_id' = ID genitore, 'variation_id', 'variation') così il recupero
 * può ri-aggiungere correttamente anche i prodotti variabili.
 *
 * @param array $cart_item    Riga da WC()->cart->get_cart().
 * @param bool  $with_pricing Se true include subtotal e name (per le email).
 * @return array
 */
function nxc_abandoned_cart_serialize_item( array $cart_item, bool $with_pricing = false ): array {
    $product      = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
    $quantity     = isset( $cart_item['quantity'] ) ? intval( $cart_item['quantity'] ) : 1;
    $product_id   = isset( $cart_item['product_id'] ) ? intval( $cart_item['product_id'] ) : ( $product ? intval( $product->get_id() ) : 0 );
    $variation_id = isset( $cart_item['variation_id'] ) ? intval( $cart_item['variation_id'] ) : 0;
    $variation    = isset( $cart_item['variation'] ) && is_array( $cart_item['variation'] ) ? $cart_item['variation'] : array();

    $item = array(
        'product_id'   => $product_id,
        'variation_id' => $variation_id,
        'variation'    => $variation,
        'quantity'     => $quantity,
    );

    if ( $with_pricing && $product instanceof WC_Product ) {
        // wc_get_price_excluding_tax() restituisce un float (totale riga IVA esclusa),
        // coerente con get_cart_contents_total(); get_product_subtotal() invece
        // restituisce HTML e non è un valore numerico.
        $item['subtotal'] = floatval( wc_get_price_excluding_tax( $product, array( 'qty' => $quantity ) ) );
        $item['name']     = $product->get_name();
    }

    return $item;
}

/**
 * Verifica se il modulo abandoned cart è attivo.
 *
 * @return bool
 */
function nxc_abandoned_cart_is_active(): bool {
    $settings = nxc_abandoned_cart_get_settings();
    return ! empty( $settings['enabled'] );
}

/**
 * Restituisce le impostazioni del modulo.
 *
 * @return array
 */
function nxc_abandoned_cart_get_settings(): array {
    $saved = get_option( 'nxc_abandoned_cart_settings', array() );
    $defaults = nxc_abandoned_cart_get_defaults();
    return array_replace_recursive( $defaults, $saved );
}

/**
 * Restituisce le impostazioni di default del modulo.
 *
 * @return array
 */
function nxc_abandoned_cart_get_defaults(): array {
    return array(
        'enabled'          => '1',
        'recovery_window'  => NXC_ABANDONED_CART_RECOVERY_WINDOW,
        'max_reminders'    => NXC_ABANDONED_CART_MAX_REMINDERS,
        'email_subject'    => __( 'Completa il tuo ordine — {{store_name}}', 'nexus-commerce' ),
        'reminder_subject' => __( 'Promemoria carrello — {{store_name}}', 'nexus-commerce' ),
    );
}

/**
 * Trova un record abandoned cart per email o session_key.
 *
 * @param string $email       Email dell'utente.
 * @param string $session_key Session key.
 * @return array|null
 */
function nxc_abandoned_cart_find_record( string $email, string $session_key = '' ): ?array {
    global $wpdb;
    $table = nxc_abandoned_cart_table_name();
    $row   = null;

    // Priorità all'email.
    if ( '' !== $email ) {
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE email = %s AND status IN ('active', 'abandoned') ORDER BY created_at DESC LIMIT 1",
                $email
            )
        );
    }

    // Se session_key fornita e nessun record trovato per email, cerca per sessione.
    if ( ! $row && '' !== $session_key ) {
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE session_key = %s AND status IN ('active', 'abandoned') ORDER BY created_at DESC LIMIT 1",
                $session_key
            )
        );
    }

    return $row ? (array) $row : null;
}

/**
 * Salva o aggiorna un record abandoned cart.
 *
 * @param array $data Dati del carrello.
 * @return int|false ID del record o false.
 */
function nxc_abandoned_cart_save_record( array $data ): int|false {
    global $wpdb;
    $table = nxc_abandoned_cart_table_name();

    $now = current_time( 'Y-m-d H:i:s' );

    $defaults = array(
        'session_key'    => '',
        'user_id'        => 0,
        'email'          => '',
        'first_name'     => '',
        'cart_contents'  => '[]',
        'cart_total'     => '0.00',
        'currency'       => 'EUR',
        'recovery_token' => '',
        'status'         => 'active',
        'reminder_count' => 0,
        'last_reminded_at' => null,
    );

    $data = wp_parse_args( $data, $defaults );
    $data['created_at']  = $now;
    $data['updated_at']  = $now;

    // Rispetta l'opt-out: se l'utente si è disiscritto dai promemoria, non
    // tracciare nuovi carrelli (evita email dopo un unsubscribe esplicito).
    if ( '' !== $data['email'] ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $opted_out = $wpdb->get_var(
            $wpdb->prepare( "SELECT id FROM {$table} WHERE email = %s AND status = 'unsubscribed' LIMIT 1", $data['email'] )
        );
        if ( $opted_out ) {
            return false;
        }
    }

    // Verifica se esiste già un record per email o session_key.
    $existing = nxc_abandoned_cart_find_record( $data['email'], $data['session_key'] );

    if ( $existing ) {
        // Aggiorna il record esistente.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $result = $wpdb->update(
            $table,
            array(
                'session_key'    => $data['session_key'],
                'user_id'        => intval( $data['user_id'] ),
                'email'          => sanitize_email( $data['email'] ),
                'first_name'     => sanitize_text_field( $data['first_name'] ),
                'cart_contents'  => $data['cart_contents'],
                'cart_total'     => floatval( $data['cart_total'] ),
                'currency'       => sanitize_text_field( $data['currency'] ),
                'status'         => $data['status'],
                'updated_at'     => $now,
            ),
            array( 'id' => intval( $existing['id'] ) ),
            array( '%s', '%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s' ),
            array( '%d' )
        );

        return $result ? intval( $existing['id'] ) : false;
    }

    // Crea nuovo record.
    if ( empty( $data['recovery_token'] ) ) {
        $data['recovery_token'] = nxc_abandoned_cart_generate_recovery_token();
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $result = $wpdb->insert(
        $table,
        array(
            'session_key'    => sanitize_text_field( $data['session_key'] ),
            'user_id'        => intval( $data['user_id'] ),
            'email'          => sanitize_email( $data['email'] ),
            'first_name'     => sanitize_text_field( $data['first_name'] ),
            'cart_contents'  => $data['cart_contents'],
            'cart_total'     => floatval( $data['cart_total'] ),
            'currency'       => sanitize_text_field( $data['currency'] ),
            'recovery_token' => sanitize_text_field( $data['recovery_token'] ),
            'status'         => sanitize_text_field( $data['status'] ),
            'reminder_count' => intval( $data['reminder_count'] ),
            'last_reminded_at' => ! empty( $data['last_reminded_at'] ) ? sanitize_text_field( $data['last_reminded_at'] ) : null,
            'created_at'     => $now,
            'updated_at'     => $now,
        ),
        array( '%s', '%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
    );

    return $result ? intval( $wpdb->insert_id ) : false;
}

/**
 * Marca un carrello come recovered (recuperato).
 *
 * @param int $cart_id ID del record.
 * @return bool
 */
function nxc_abandoned_cart_mark_recovered( int $cart_id ): bool {
    global $wpdb;
    $table = nxc_abandoned_cart_table_name();

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    return false !== $wpdb->update(
        $table,
        array(
            'status'     => 'recovered',
            'updated_at' => current_time( 'Y-m-d H:i:s' ),
        ),
        array( 'id' => $cart_id ),
        array( '%s', '%s' ),
        array( '%d' )
    );
}

/**
 * Controlla e recupera un carrello tramite token (endpoint ?nxc_recover_cart=TOKEN).
 */
function nxc_abandoned_cart_handle_recovery(): void {
    if ( empty( $_GET['nxc_recover_cart'] ) ) {
        return;
    }

    $token     = sanitize_text_field( wp_unslash( $_GET['nxc_recover_cart'] ) );
    $table     = nxc_abandoned_cart_table_name();
    global $wpdb;

    // Trova il record per token.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $record = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$table} WHERE recovery_token = %s AND status IN ('active', 'abandoned') LIMIT 1",
            $token
        )
    );

    if ( ! $record ) {
        // Token non valido o scaduto — reindirizza al negozio.
        wp_safe_redirect( esc_url( wc_get_page_permalink( 'shop' ) ) );
        exit;
    }

    $record = (array) $record;

    // Decodifica il contenuto del carrello.
    $cart_items = json_decode( $record['cart_contents'], true );

    if ( ! is_array( $cart_items ) || empty( $cart_items ) ) {
        wp_safe_redirect( esc_url( wc_get_page_permalink( 'shop' ) ) );
        exit;
    }

    // Svuota il carrello corrente e ripopola con i prodotti recuperati.
    WC()->cart->empty_cart( true );

    foreach ( $cart_items as $item ) {
        if ( ! isset( $item['product_id'], $item['quantity'] ) ) {
            continue;
        }

        $product_id   = intval( $item['product_id'] );
        $variation_id = isset( $item['variation_id'] ) ? intval( $item['variation_id'] ) : 0;
        $variation    = isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array();
        $quantity     = max( 1, intval( $item['quantity'] ) );

        // Il genitore deve esistere ed essere acquistabile; la validazione
        // della variante (esistenza, stock, prezzo) è demandata a add_to_cart.
        $product = wc_get_product( $product_id );
        if ( ! $product || ! $product->is_purchasable() ) {
            continue;
        }

        if ( $variation_id ) {
            WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation );
        } else {
            WC()->cart->add_to_cart( $product_id, $quantity );
        }
    }

    // Salva l'email e nome per il checkout precompilato.
    if ( ! empty( $record['email'] ) ) {
        WC()->session->set( 'nxc_recovered_email', sanitize_email( $record['email'] ) );
    }
    if ( ! empty( $record['first_name'] ) ) {
        WC()->session->set( 'nxc_recovered_first_name', sanitize_text_field( $record['first_name'] ) );
    }

    // Segna il record come recovered.
    nxc_abandoned_cart_mark_recovered( intval( $record['id'] ) );

    // Reindirizza al checkout.
    wp_safe_redirect( esc_url( wc_get_page_permalink( 'checkout' ) ) );
    exit;
}
add_action( 'template_redirect', 'nxc_abandoned_cart_handle_recovery' );

/**
 * Gestisce il link di disiscrizione (?nxc_unsubscribe_cart=TOKEN).
 */
function nxc_abandoned_cart_handle_unsubscribe(): void {
    if ( empty( $_GET['nxc_unsubscribe_cart'] ) ) {
        return;
    }

    $token   = sanitize_text_field( wp_unslash( $_GET['nxc_unsubscribe_cart'] ) );
    $table   = nxc_abandoned_cart_table_name();
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $record = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$table} WHERE recovery_token = %s LIMIT 1",
            $token
        )
    );

    if ( $record ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->update(
            $table,
            array(
                'status'     => 'unsubscribed',
                'updated_at' => current_time( 'Y-m-d H:i:s' ),
            ),
            array( 'id' => intval( $record['id'] ) ),
            array( '%s', '%s' ),
            array( '%d' )
        );
    }

    // Mostra pagina di conferma o reindirizza.
    wc_add_notice( __( 'Sei stato disiscritto dai promemoria carrello. Il tuo carrello è stato eliminato.', 'nexus-commerce' ), 'success' );
    wp_safe_redirect( esc_url( wc_get_page_permalink( 'shop' ) ) );
    exit;
}
add_action( 'template_redirect', 'nxc_abandoned_cart_handle_unsubscribe' );

// ============================================================================
// 4.  REST ENDPOINT — Abandoned Cart Capture
// ============================================================================

/**
 * Registra l'endpoint REST per catturare il carrello abbandonato.
 */
function nxc_abandoned_cart_register_rest_routes(): void {
    register_rest_route(
        'nxc/v1',
        '/abandoned-cart/capture',
        array(
            'methods'             => 'POST',
            'callback'            => 'nxc_abandoned_cart_capture_handler',
            'permission_callback' => '__return_true', // nonce controllato nel handler.
        )
    );
}
add_action( 'rest_api_init', 'nxc_abandoned_cart_register_rest_routes' );

/**
 * Handler REST per la cattura dell'email al checkout.
 *
 * @param WP_REST_Request $request La richiesta REST.
 * @return WP_REST_Response
 */
function nxc_abandoned_cart_capture_handler( WP_REST_Request $request ): WP_REST_Response {
    // Verifica nonce.
    if ( ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
        return new WP_REST_Response(
            array( 'message' => __( 'Nonce di verifica non valido.', 'nexus-commerce' ) ),
            403
        );
    }

    // Verifica consenso marketing esplicito (GDPR).
    $marketing_consent = nxc_get_marketing_consent();
    if ( ! $marketing_consent ) {
        // Se l'utente non ha acconsentito al marketing, salva solo per logged-in users.
        if ( ! is_user_logged_in() ) {
            return new WP_REST_Response(
                array( 'message' => __( 'Per salvare il tuo carrello, accetta l\'opzione di marketing nella CMP.', 'nexus-commerce' ) ),
                403
            );
        }
    }

    $email     = sanitize_email( $request->get_param( 'email' ) );
    $first_name = sanitize_text_field( $request->get_param( 'first_name' ) ?: '' );
    $session_key = sanitize_text_field( $request->get_param( 'session_key' ) ?: nxc_abandoned_cart_generate_session_key() );

    if ( empty( $email ) ) {
        return new WP_REST_Response(
            array( 'message' => __( 'Email obbligatoria.', 'nexus-commerce' ) ),
            400
        );
    }

    // Ottieni il totale e i contenuti del carrello.
    $cart      = WC()->cart;
    $cart_data = array();
    $item_list = array();

    foreach ( $cart->get_cart() as $cart_item ) {
        if ( empty( $cart_item['data'] ) ) {
            continue;
        }
        $item_list[] = nxc_abandoned_cart_serialize_item( $cart_item, true );
    }

    $cart_json = wp_json_encode( $item_list );

    nxc_abandoned_cart_save_record(
        array(
            'session_key'    => $session_key,
            'user_id'        => get_current_user_id(),
            'email'          => $email,
            'first_name'     => $first_name,
            'cart_contents'  => $cart_json,
            'cart_total'     => floatval( $cart->get_cart_contents_total() ),
            'currency'       => get_woocommerce_currency(),
            'status'         => 'active',
        )
    );

    return new WP_REST_Response(
        array( 'message' => __( 'Carrello catturato con successo.', 'nexus-commerce' ) ),
        200
    );
}

/**
 * Genera una session key univoca per sessioni non autenticate.
 *
 * @return string
 */
function nxc_abandoned_cart_generate_session_key(): string {
    return md5( uniqid( 'nxc_', true ) . wp_rand() );
}

// ============================================================================
// 5.  WOOCOMMERCE HOOKS — Captura Carrello & Recovery
// ============================================================================

/**
 * Hook: quando un prodotto viene aggiunto al carrello.
 */
function nxc_abandoned_cart_handle_add_to_cart(): void {
    if ( ! nxc_abandoned_cart_is_active() ) {
        return;
    }

    // Logged-in users: aggiorna il record nel DB.
    if ( is_user_logged_in() ) {
        $user_email  = wp_get_current_user()->user_email;
        $session_key = '';
        $cart        = WC()->cart;
        $cart_json   = wp_json_encode(
            array_map(
                static function ( $cart_item ) {
                    return nxc_abandoned_cart_serialize_item( $cart_item, true );
                },
                $cart->get_cart()
            )
        );

        nxc_abandoned_cart_save_record(
            array(
                'session_key'    => $session_key,
                'user_id'        => get_current_user_id(),
                'email'          => $user_email,
                'cart_contents'  => $cart_json,
                'cart_total'     => floatval( $cart->get_cart_contents_total() ),
                'currency'       => get_woocommerce_currency(),
                'status'         => 'active',
            )
        );
    }
}
add_action( 'woocommerce_add_to_cart', 'nxc_abandoned_cart_handle_add_to_cart', 10, 6 );

/**
 * Hook: quando un articolo viene rimosso dal carrello.
 */
function nxc_abandoned_cart_handle_item_removed(): void {
    if ( ! nxc_abandoned_cart_is_active() || ! is_user_logged_in() ) {
        return;
    }

    $user_email = wp_get_current_user()->user_email;
    $cart       = WC()->cart;

    $cart_json = wp_json_encode(
        array_map(
            static function ( $cart_item ) {
                return nxc_abandoned_cart_serialize_item( $cart_item, true );
            },
            $cart->get_cart()
        )
    );

    nxc_abandoned_cart_save_record(
        array(
            'session_key'    => '',
            'user_id'        => get_current_user_id(),
            'email'          => $user_email,
            'cart_contents'  => $cart_json,
            'cart_total'     => floatval( $cart->get_cart_contents_total() ),
            'currency'       => get_woocommerce_currency(),
            'status'         => 'active',
        )
    );
}
add_action( 'woocommerce_cart_item_removed', 'nxc_abandoned_cart_handle_item_removed' );

/**
 * Hook: aggiornamento quantità carrello.
 */
function nxc_abandoned_cart_handle_quantity_update(): void {
    if ( ! nxc_abandoned_cart_is_active() || ! is_user_logged_in() ) {
        return;
    }

    $user_email = wp_get_current_user()->user_email;
    $cart       = WC()->cart;

    $cart_json = wp_json_encode(
        array_map(
            static function ( $cart_item ) {
                return nxc_abandoned_cart_serialize_item( $cart_item, true );
            },
            $cart->get_cart()
        )
    );

    nxc_abandoned_cart_save_record(
        array(
            'session_key'    => '',
            'user_id'        => get_current_user_id(),
            'email'          => $user_email,
            'cart_contents'  => $cart_json,
            'cart_total'     => floatval( $cart->get_cart_contents_total() ),
            'currency'       => get_woocommerce_currency(),
            'status'         => 'active',
        )
    );
}
add_action( 'woocommerce_after_cart_item_quantity_update', 'nxc_abandoned_cart_handle_quantity_update' );

/**
 * Hook: ordine completato — marca il carrello come recovered.
 */
function nxc_abandoned_cart_handle_order_processed( $order_id ): void {
    if ( ! nxc_abandoned_cart_is_active() ) {
        return;
    }

    $order = wc_get_order( $order_id );
    if ( ! $order ) {
        return;
    }

    $order_email = $order->get_billing_email();

    if ( ! empty( $order_email ) ) {
        $record = nxc_abandoned_cart_find_record( $order_email, '' );
        if ( $record ) {
            nxc_abandoned_cart_mark_recovered( intval( $record['id'] ) );
        }
    }
}
// Un solo hook: woocommerce_checkout_order_processed scatta dopo il
// salvataggio completo dell'ordine (billing email già persistita);
// woocommerce_new_order viene invocato in fase di create, quando i meta
// dell'ordine non sono ancora stati scritti a database.
add_action( 'woocommerce_checkout_order_processed', 'nxc_abandoned_cart_handle_order_processed' );

// ============================================================================
// 6.  WP-CRON — Process Abandoned Carts & Send Reminder Emails
// ============================================================================

/**
 * Registra l'evento WP-Cron per processare i carrelli abbandonati.
 */
function nxc_abandoned_cart_schedule_cron(): void {
    if ( ! nxc_abandoned_cart_is_active() ) {
        return;
    }
    if ( ! wp_next_scheduled( 'nxc_process_abandoned_carts' ) ) {
        wp_schedule_event( time(), 'hourly', 'nxc_process_abandoned_carts' );
    }
}
add_action( 'wp', 'nxc_abandoned_cart_schedule_cron' );

/**
 * Cleanup: rimuove lo scheduled event quando si cambia tema.
 */
function nxc_abandoned_cart_clear_cron(): void {
    wp_clear_scheduled_hook( 'nxc_process_abandoned_carts' );
}
// I temi non hanno un hook di "disattivazione" alla plugin: 'switch_theme'
// scatta quando si passa a un altro tema (quello uscente ha già caricato le
// proprie function, quindi il callback viene registrato ed eseguito).
add_action( 'switch_theme', 'nxc_abandoned_cart_clear_cron' );

/**
 * Handler: marca carrelli inattivi come abandoned e invia email promemoria.
 */
function nxc_abandoned_cart_process_crons(): void {
    if ( ! nxc_abandoned_cart_is_active() ) {
        return;
    }

    $settings  = nxc_abandoned_cart_get_settings();
    $window    = intval( $settings['recovery_window'] ) * 60;
    $max_rc    = intval( $settings['max_reminders'] );
    // updated_at è salvato in ora locale (current_time): il cutoff deve
    // usare lo stesso fuso, non gmdate (UTC).
    $cutoff    = wp_date( 'Y-m-d H:i:s', time() - $window );
    $table     = nxc_abandoned_cart_table_name();
    global $wpdb;

    // Trova carrelli scaduti: sia 'active' (da marcare 'abandoned') sia già
    // 'abandoned' (per i promemoria successivi, entro max_reminders).
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $records = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM {$table} WHERE status IN ('active', 'abandoned') AND updated_at <= %s",
            $cutoff
        )
    );

    if ( empty( $records ) ) {
        return;
    }

    foreach ( $records as $row ) {
        $record = (array) $row;
        $id     = intval( $record['id'] );

        // Primo passaggio: marca come abandoned (da qui in poi non è più 'active',
        // ma resta selezionabile finché reminder_count < max).
        if ( 'active' === $record['status'] ) {
            $wpdb->update(
                $table,
                array( 'status' => 'abandoned', 'updated_at' => current_time( 'Y-m-d H:i:s' ) ),
                array( 'id' => $id ),
                array( '%s', '%s' ),
                array( '%d' )
            );
        }

        // Invia promemoria se ancora sotto il limite.
        $reminder_count = intval( $record['reminder_count'] );
        if ( $reminder_count < $max_rc ) {
            nxc_abandoned_cart_send_reminder( $record, $reminder_count );

            // Incrementa il conteggio promemoria.
            $wpdb->update(
                $table,
                array(
                    'reminder_count'   => $reminder_count + 1,
                    'last_reminded_at' => current_time( 'Y-m-d H:i:s' ),
                    'updated_at'       => current_time( 'Y-m-d H:i:s' ),
                ),
                array( 'id' => $id ),
                array( '%d', '%s', '%s' ),
                array( '%d' )
            );
        }
    }
}
add_action( 'nxc_process_abandoned_carts', 'nxc_abandoned_cart_process_crons' );

/**
 * Invia email di recupero/promemoria.
 *
 * @param array $record  Record del carrello.
 * @param int   $count   Numero promemoria corrente (0-based).
 */
function nxc_abandoned_cart_send_reminder( array $record, int $count ): void {
    $settings = nxc_abandoned_cart_get_settings();
    $site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

    // Costruisce la lista prodotti HTML.
    $cart_items = json_decode( $record['cart_contents'], true );
    $items_html  = '<table style="width:100%;border-collapse:collapse;margin:16px 0;">';
    $items_html .= '<thead><tr style="background:#f5f5f5;"><th style="padding:8px;text-align:left;">' . esc_html__( 'Prodotto', 'nexus-commerce' ) . '</th><th style="padding:8px;text-align:right;">' . esc_html__( 'Qtà', 'nexus-commerce' ) . '</th><th style="padding:8px;text-align:right;">' . esc_html__( 'Totale', 'nexus-commerce' ) . '</th></tr></thead><tbody>';

    if ( is_array( $cart_items ) ) {
        foreach ( $cart_items as $item ) {
            $subtotal = isset( $item['subtotal'] ) ? wc_price( floatval( $item['subtotal'] ) ) : wc_price( 0 );
            $items_html .= '<tr style="border-bottom:1px solid #eee;">';
            $items_html .= '<td style="padding:8px;">' . esc_html( $item['name'] ?? '' ) . '</td>';
            $items_html .= '<td style="padding:8px;text-align:right;">' . esc_html( $item['quantity'] ?? '1' ) . '</td>';
            $items_html .= '<td style="padding:8px;text-align:right;">' . $subtotal . '</td>';
            $items_html .= '</tr>';
        }
    }

    $items_html .= '</tbody></table>';

    $recovery_url    = home_url( '/?nxc_recover_cart=' . $record['recovery_token'] );
    $unsubscribe_url = home_url( '/?nxc_unsubscribe_cart=' . $record['recovery_token'] );
    $cart_total      = wc_price( floatval( $record['cart_total'] ) );
    $first_name      = $record['first_name'] ?: $record['email'];

    // Placeholder del subject: sostituisce tutti e quattro i segnaposto
    // promessi nella pagina delle impostazioni.
    $subject_template = $count > 0 ? $settings['reminder_subject'] : $settings['email_subject'];
    $subject = str_replace(
        array( '{{store_name}}', '{{cart_total}}', '{{recovery_url}}', '{{unsubscribe_url}}' ),
        array( $site_name, wp_strip_all_tags( $cart_total ), $recovery_url, $unsubscribe_url ),
        $subject_template
    );

    // Costruisci l'HTML dell'email.
    $body  = '<!DOCTYPE html><html lang="it"><head><meta charset="UTF-8"><title>' . esc_html( $subject ) . '</title></head><body style="margin:0;padding:20px;font-family:-apple-system,BlinkMacSystemFont,sans;background:#f4f4f4;">';
    $body .= '<div style="max-width:600px;margin:0 auto;background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.1);">';
    $body .= '<div style="padding:24px;background:#1a1a2e;color:#fff;text-align:center;">';
    $body .= '<h1 style="margin:0;font-size:1.4em;">' . esc_html__( 'Il tuo carrello ti aspetta!', 'nexus-commerce' ) . '</h1>';
    $body .= '<p style="margin:8px 0 0;font-size:0.95em;opacity:0.9;">' . esc_html( $site_name ) . '</p>';
    $body .= '</div>';
    $body .= '<div style="padding:24px;color:#333;">';
    $body .= '<p style="margin:0 0 16px;">' . sprintf( esc_html__( 'Ciao %s,', 'nexus-commerce' ), esc_html( $first_name ) ) . '</p>';
    $body .= '<p style="margin:0 0 16px;">' . esc_html__( 'Hai lasciato dei prodotti nel tuo carrello. Completa il tuo ordine ora:', 'nexus-commerce' ) . '</p>';
    $body .= $items_html;
    $body .= '<p style="font-size:1.2em;font-weight:bold;margin:16px 0;"><strong>' . esc_html__( 'Totale:', 'nexus-commerce' ) . ' ' . $cart_total . '</strong></p>';
    $body .= '<div style="text-align:center;margin:24px 0;">';
    $body .= '<a href="' . esc_url( $recovery_url ) . '" style="display:inline-block;padding:14px 32px;background:#1a1a2e;color:#fff;text-decoration:none;border-radius:4px;font-weight:bold;">' . esc_html__( 'Recupera Carrello', 'nexus-commerce' ) . '</a>';
    $body .= '</div>';
    $body .= '<p style="font-size:0.8em;color:#999;margin:24px 0 0;">' . sprintf(
        esc_html__( 'Se hai già completato l\'acquisto, ignora pure questa email. — %s', 'nexus-commerce' ),
        esc_html( $site_name )
    ) . '</p>';
    $body .= '<p style="font-size:0.8em;color:#999;">';
    $body .= '<a href="' . esc_url( $unsubscribe_url ) . '" style="color:#666;">' . esc_html__( 'Disiscriviti dai promemoria carrello', 'nexus-commerce' ) . '</a>';
    $body .= '</p>';
    $body .= '</div>';
    $body .= '</div>';
    $body .= '</body></html>';

    wp_mail(
        $record['email'],
        html_entity_decode( $subject, ENT_QUOTES, 'UTF-8' ),
        $body,
        array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . get_option( 'blogname' ) . ' <' . get_option( 'admin_email' ) . '>',
        )
    );
}

// ============================================================================
// 7.  CHECKOUT JS — REST Capture Script
// ============================================================================

/**
 * Registra e carica il JS del modulo solo in checkout.
 */
function nxc_abandoned_cart_enqueue_checkout_scripts(): void {
    // Solo pagina checkout e non pagina ordine ricevuto.
    if ( ! is_checkout() || is_order_received_page() ) {
        return;
    }

    if ( ! nxc_abandoned_cart_is_active() ) {
        return;
    }

    wp_register_script(
        'nxc-abandoned-cart-js',
        get_template_directory_uri() . '/assets/js/abandoned-cart.js',
        array(),
        filemtime( get_template_directory() . '/assets/js/abandoned-cart.js' ),
        true
    );

    // Passa al JS le configurazioni necessarie.
    $settings  = nxc_abandoned_cart_get_settings();
    $has_consent = nxc_get_marketing_consent();

    wp_localize_script(
        'nxc-abandoned-cart-js',
        'nxcAbandonedCart',
        array(
            'rest_url'   => esc_url_raw( rest_url( 'nxc/v1/abandoned-cart/capture' ) ),
            'nonce'      => wp_create_nonce( 'wp_rest' ),
            'is_logged_in' => is_user_logged_in(),
            'has_consent'  => $has_consent,
            'enabled'      => $settings['enabled'] === '1',
            'text_email'     => __( 'Ti abbiamo catturato! Inserisci la tua email per salvare il carrello.', 'nexus-commerce' ),
            'text_save'      => __( 'Salva Carrello', 'nexus-commerce' ),
            'text_saved'     => __( 'Carrello salvato! Ti invieremo un promemoria.', 'nexus-commerce' ),
            'text_error'     => __( 'Errore nel salvataggio. Riprova.', 'nexus-commerce' ),
        )
    );

    wp_enqueue_script( 'nxc-abandoned-cart-js' );
}
add_action( 'wp_enqueue_scripts', 'nxc_abandoned_cart_enqueue_checkout_scripts' );

/**
 * Restituisce lo stato del consenso marketing leggendo il cookie CMP.
 *
 * @return bool
 */
function nxc_get_marketing_consent(): bool {
    // Il cookie CMP è URL-encoded (il JSON non è un cookie-octet valido per
    // RFC 6265): va ridecodato prima del json_decode. Riusiamo il reader della
    // CMP quando disponibile, per avere un'unica fonte di verità.
    if ( function_exists( 'nxc_cmp_get_cookie_consent' ) ) {
        $consent = nxc_cmp_get_cookie_consent();
        if ( is_array( $consent ) && ! empty( $consent['categories']['marketing'] ) ) {
            return (bool) $consent['categories']['marketing'];
        }
    } elseif ( isset( $_COOKIE[ NXC_CONSENT_COOKIE_NAME ] ) ) {
        $raw  = rawurldecode( wp_unslash( $_COOKIE[ NXC_CONSENT_COOKIE_NAME ] ) );
        $json = json_decode( $raw, true );
        if ( is_array( $json ) && ! empty( $json['categories']['marketing'] ) ) {
            return (bool) $json['categories']['marketing'];
        }
    }

    // Se utente loggato, considera il consenso implicito.
    if ( is_user_logged_in() ) {
        return true;
    }
    return false;
}

// ============================================================================
// 8.  ADMIN — Submenu, CSS Enqueue & Render
// ============================================================================

/**
 * Registra il sottomenu "Recupero Carrelli" sotto il menu principale.
 */
function nxc_register_abandoned_cart_submenu(): void {
    add_submenu_page(
        'nexus-commerce',
        esc_html__( 'Recupero Carrelli', 'nexus-commerce' ),
        esc_html__( 'Recupero Carrelli', 'nexus-commerce' ),
        'manage_options',
        'nxc-abandoned-carts',
        'nxc_render_abandoned_carts_admin_page'
    );
}
add_action( 'admin_menu', 'nxc_register_abandoned_cart_submenu' );

/**
 * Accoda admin CSS sulla pagina dedicata al recupero carrelli.
 */
function nxc_enqueue_abandoned_cart_admin_styles(): void {
    if ( ! isset( $_GET['page'] ) || 'nxc-abandoned-carts' !== $_GET['page'] ) {
        return;
    }

    wp_enqueue_style(
        'nxc-admin-options-css',
        get_template_directory_uri() . '/assets/css/admin-options.css',
        array(),
        filemtime( get_template_directory() . '/assets/css/admin-options.css' )
    );
}
add_action( 'admin_enqueue_scripts', 'nxc_enqueue_abandoned_cart_admin_styles' );

/**
 * Renderizza la pagina admin "Recupero Carrelli" con form impostazioni e riepilogo.
 */
function nxc_render_abandoned_carts_admin_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ) );
    }

    $settings     = nxc_abandoned_cart_get_settings();
    $is_enabled   = isset( $settings['enabled'] ) && '1' === $settings['enabled'];
    $cron_scheduled = wp_next_scheduled( 'nxc_process_abandoned_carts' );
    $table        = nxc_abandoned_cart_table_name();
    global $wpdb;

    // ---- Handle form submission ----
    $message = '';

    if ( isset( $_POST['nxc_ab_settings_nonce'] )
        && wp_verify_nonce( $_POST['nxc_ab_settings_nonce'], 'nxc_abandoned_cart_settings' )
        && isset( $_POST['nxc_save_ab_settings'] )
    ) {
        $sanitized = nxc_sanitize_abandoned_cart_settings(
            array(
                'enabled'          => isset( $_POST['nxc_abandoned_cart_settings']['enabled'] ) ? '1' : '0',
                'recovery_window'  => isset( $_POST['nxc_abandoned_cart_settings']['recovery_window'] ) ? intval( $_POST['nxc_abandoned_cart_settings']['recovery_window'] ) : 60,
                'max_reminders'    => isset( $_POST['nxc_abandoned_cart_settings']['max_reminders'] ) ? intval( $_POST['nxc_abandoned_cart_settings']['max_reminders'] ) : 2,
                'email_subject'    => isset( $_POST['nxc_abandoned_cart_settings']['email_subject'] ) ? sanitize_textarea_field( $_POST['nxc_abandoned_cart_settings']['email_subject'] ) : '',
                'reminder_subject' => isset( $_POST['nxc_abandoned_cart_settings']['reminder_subject'] ) ? sanitize_textarea_field( $_POST['nxc_abandoned_cart_settings']['reminder_subject'] ) : '',
            )
        );
        update_option( 'nxc_abandoned_cart_settings', $sanitized );
        $message  = esc_html__( 'Impostazioni salvate con successo.', 'nexus-commerce' );
        $settings = nxc_abandoned_cart_get_settings();

        // Allinea il cron al nuovo stato: schedula se il modulo è attivo,
        // rimuovi l'evento se è stato disattivato.
        if ( nxc_abandoned_cart_is_active() ) {
            nxc_abandoned_cart_schedule_cron();
        } else {
            wp_clear_scheduled_hook( 'nxc_process_abandoned_carts' );
        }
        $cron_scheduled = wp_next_scheduled( 'nxc_process_abandoned_carts' );
    }

    // Ultimi 20 carrelli abbandonati.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $recent_carts = $wpdb->get_results(
        "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT 20"
    );

    // Placeholder list.
    $placeholders = array(
        '{{store_name}}',
        '{{cart_total}}',
        '{{recovery_url}}',
        '{{unsubscribe_url}}',
    );
    ?>
    <div class="wrap nxc-admin-wrap">
        <h1><?php echo esc_html__( 'Recupero Carrelli — Dashboard', 'nexus-commerce' ); ?></h1>
        <p class="nxc-page-subtitle">
            <?php esc_html_e( 'Configura il flusso di cattura dei carrelli abbandonati: attiva il modulo, imposta la soglia di inattività (minuti) prima del flag "abbandonato", il numero massimo di email promemoria e gli oggetti delle email. I promemoria vengono inviati automaticamente tramite WP-Cron ogni ora. Gli oggetti email supportano i placeholder elencati di seguito.', 'nexus-commerce' ); ?>
        </p>

        <?php if ( $message ): ?>
            <div class="notice notice-success is-dismissible"><p><?php echo $message; ?></p></div>
        <?php endif; ?>

        <h2><?php esc_html_e( 'Impostazioni', 'nexus-commerce' ); ?></h2>
        <p class="nxc-section-desc">
            <?php esc_html_e( 'Abilita o disabilita il modulo di recupero carrelli. La "soglia di abbandono" determina dopo quanti minuti di inattività un carrello viene contrassegnato come "abbandonato" e reso eleggibile per le email promemoria. Il "numero massimo di promemoria" limita quante email di recupero vengono inviate per singolo carrello. Gli oggetti email possono contenere i seguenti placeholder che verranno sostituiti dinamicamente con i dati reali del carrello.', 'nexus-commerce' ); ?>
        </p>

        <form method="post" action="">
            <?php wp_nonce_field( 'nxc_abandoned_cart_settings', 'nxc_ab_settings_nonce' ); ?>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Stato Modulo', 'nexus-commerce' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="nxc_abandoned_cart_settings[enabled]" value="1" <?php checked( $settings['enabled'], '1' ); ?> />
                            <?php esc_html_e( 'Abilita recupero carrelli abbandonati', 'nexus-commerce' ); ?>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Quando attivo, il modulo cattura automaticamente i dati del carrello dai visitatori che aggiungono prodotti ma non completano l\'ordine. Il consenso GDPR è richiesto: se l\'utente non ha acconsentito al marketing (tramite la CMP), la cattura avviene solo per utenti autenticati.', 'nexus-commerce' ); ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="recovery_window"><?php esc_html_e( 'Soglia Abbandono (minuti)', 'nexus-commerce' ); ?></label>
                    </th>
                    <td>
                        <input type="number" id="recovery_window" name="nxc_abandoned_cart_settings[recovery_window]" value="<?php echo esc_attr( $settings['recovery_window'] ); ?>" min="1" step="1" class="regular-text" />
                        <p class="description">
                            <?php esc_html_e( 'Minuti di inattività prima che il carrello venga contrassegnato come "abbandonato". Dopo questo intervallo, il carrello entra nella coda processata dal WP-Cron (ogni ora). Valore consigliato: 60 minuti.', 'nexus-commerce' ); ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="max_reminders"><?php esc_html_e( 'Numero Massimo Promemoria', 'nexus-commerce' ); ?></label>
                    </th>
                    <td>
                        <input type="number" id="max_reminders" name="nxc_abandoned_cart_settings[max_reminders]" value="<?php echo esc_attr( $settings['max_reminders'] ); ?>" min="0" step="1" class="regular-text" />
                        <p class="description">
                            <?php esc_html_e( 'Numero massimo di email promemoria inviate per carrello abbandonato. Imposta a 0 per disabilitare i promemoria (il carrello viene contrassegnato come "abbandonato" ma nessuna email viene inviata).', 'nexus-commerce' ); ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="email_subject"><?php esc_html_e( 'Oggetto Email Recupero', 'nexus-commerce' ); ?></label>
                    </th>
                    <td>
                        <textarea id="email_subject" name="nxc_abandoned_cart_settings[email_subject]" rows="3" class="large-text code"><?php echo esc_textarea( $settings['email_subject'] ); ?></textarea>
                        <p class="description">
                            <?php esc_html_e( 'Oggetto della prima email di recupero (inviata quando il carrello viene flaggato come "abbandonato"). Usa i placeholder tra doppi doppi angoli: ', 'nexus-commerce' ); ?>
                            <?php foreach ( $placeholders as $ph ): ?>
                                <code style="cursor:help;color:#2271b1;" title="<?php echo esc_attr( $ph ); ?>"><?php echo esc_html( $ph ); ?></code>
                            <?php endforeach; ?>
                            <?php esc_html_e( '. Il placeholder {{store_name}} viene sostituito con il nome del sito.', 'nexus-commerce' ); ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="reminder_subject"><?php esc_html_e( 'Oggetto Promemoria', 'nexus-commerce' ); ?></label>
                    </th>
                    <td>
                        <textarea id="reminder_subject" name="nxc_abandoned_cart_settings[reminder_subject]" rows="3" class="large-text code"><?php echo esc_textarea( $settings['reminder_subject'] ); ?></textarea>
                        <p class="description">
                            <?php esc_html_e( 'Oggetto delle email promemoria successive (a partire dal secondo promemoria). Supporta gli stessi placeholder della email di recupero. Se non specificato, viene utilizzata la stessa email di recupero.', 'nexus-commerce' ); ?>
                        </p>
                    </td>
                </tr>
            </table>

            <?php submit_button( esc_html__( 'Salva Impostazioni', 'nexus-commerce' ), 'nxc_save_ab_settings' ); ?>
        </form>

        <h2><?php esc_html_e( 'Stato WP-Cron', 'nexus-commerce' ); ?></h2>
        <p class="nxc-section-desc">
            <?php esc_html_e( 'Il WP-Cron "nxc_process_abandoned_carts" viene schedurato automaticamente quando il tema viene attivato. Controlla qui lo stato di attività e la prossima esecuzione programmata.', 'nexus-commerce' ); ?>
        </p>

        <table class="widefat">
            <tbody>
                <tr>
                    <th style="width:250px;"><?php esc_html_e( 'Task Scheduled', 'nexus-commerce' ); ?></th>
                    <td>
                        <?php if ( $cron_scheduled ): ?>
                            <strong style="color:#46b450;"><?php esc_html_e( 'Attivo', 'nexus-commerce' ); ?></strong>
                            <br><span style="color:#787776;">
                                <?php printf( esc_html__( 'Prossima esecuzione: %s', 'nexus-commerce' ), esc_html( wp_date( 'Y-m-d H:i:s', $cron_scheduled ) ) ); ?>
                            </span>
                        <?php else: ?>
                            <strong style="color:#d63638;"><?php esc_html_e( 'Non programmato', 'nexus-commerce' ); ?></strong>
                            <br><span style="color:#787776;"><?php esc_html_e( 'Nessuna esecuzione automatica in programma.', 'nexus-commerce' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Modulo', 'nexus-commerce' ); ?></th>
                    <td>
                        <strong><?php echo $is_enabled ? esc_html__( 'Abilitato', 'nexus-commerce' ) : esc_html__( 'Disabilitato', 'nexus-commerce' ); ?></strong>
                    </td>
                </tr>
            </tbody>
        </table>

        <h2><?php esc_html_e( 'Ultimi 20 Carrelli', 'nexus-commerce' ); ?></h2>
        <p class="nxc-section-desc">
            <?php esc_html_e( 'Lista degli ultimi 20 carrelli registrati (attivi, abbandonati, recuperati o disiscritti). Gli status "Recuperato" indicano un ordine completato dall\'utente dopo aver cliccato un link di recupero email.', 'nexus-commerce' ); ?>
        </p>

        <?php if ( ! empty( $recent_carts ) ): ?>
            <table class="widefat">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th><?php esc_html_e( 'Email', 'nexus-commerce' ); ?></th>
                        <th><?php esc_html_e( 'Totale', 'nexus-commerce' ); ?></th>
                        <th><?php esc_html_e( 'Stato', 'nexus-commerce' ); ?></th>
                        <th><?php esc_html_e( 'Reminder Inviati', 'nexus-commerce' ); ?></th>
                        <th><?php esc_html_e( 'Data Creazione', 'nexus-commerce' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $recent_carts as $cart ): ?>
                        <tr>
                            <td><?php echo intval( $cart->id ); ?></td>
                            <td><?php echo esc_html( $cart->email ); ?></td>
                            <td><?php echo wc_price( floatval( $cart->cart_total ) ); ?></td>
                            <td>
                                <?php
                                $status_labels = array(
                                    'active'       => esc_html__( 'Attivo', 'nexus-commerce' ),
                                    'abandoned'    => esc_html__( 'Abbandonato', 'nexus-commerce' ),
                                    'recovered'    => esc_html__( 'Recuperato', 'nexus-commerce' ),
                                    'unsubscribed' => esc_html__( 'Disiscritto', 'nexus-commerce' ),
                                );
                                $status_color = 'abandoned' === $cart->status ? '#ca8a04' : ( 'recovered' === $cart->status ? '#46b450' : '#50575e' );
                                $label = isset( $status_labels[ $cart->status ] ) ? $status_labels[ $cart->status ] : esc_html( $cart->status );
                                ?>
                                <span class="nxc-status-badge" style="<?php echo 'recovered' === $cart->status ? 'background:#edfaef;color:#00a32a;' : ( 'abandoned' === $cart->status ? 'background:#fefce8;color:#ca8a04;' : 'background:#f0f0f1;color:#50575e;' ); ?>"><?php echo $label; ?></span>
                            </td>
                            <td><?php echo intval( $cart->reminder_count ); ?></td>
                            <td><?php echo esc_html( $cart->created_at ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="color:#787776;"><?php esc_html_e( 'Nessun carrello abbandonato trovato.', 'nexus-commerce' ); ?></p>
        <?php endif; ?>
    </div>
    <?php
}

