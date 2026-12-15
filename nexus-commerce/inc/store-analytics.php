<?php
/**
 * Nexus Commerce — Store Analytics Module (Modulo 11).
 *
 * Dashboard analytics con metrics WooCommerce (fatturato, ordini, AOV),
 * statistiche recupero carrelli, newsletter, top prodotti, serie temporale.
 * Export CSV protetto. Caching transiente 15 min. Zero dipendenze esterne.
 *
 * Data layer: wc_get_orders() (HPOS-safe e legacy-safe) con aggregazione PHP.
 * Unica SQL diretta: tabelle custom del tema (newsletter, abandoned cart) e
 * order items per la top-prodotti (meta key stabili '_qty' e '_line_total').
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// ============================================================================
// 1.  CONSTANTS
// ============================================================================

define( 'NXC_ANALYTICS_TRANSIENT_TTL', 900 ); // 15 minuti.
define( 'NXC_ANALYTICS_TRANSIENT_PREFIX', 'nxc_analytics_data_v2_' );
define( 'NXC_ANALYTICS_PERIODS', array( '7d', '30d', '90d', 'year' ) );
define( 'NXC_ANALYTICS_BATCH_SIZE', 500 );

// ============================================================================
// 2.  ADMIN MENU + SUBMENU «Analytics Negozio»
// ============================================================================

/**
 * Registra la sottomenu "Analytics Negozio" sotto il menu principale.
 */
function nxc_register_store_analytics_menu(): void {
	add_submenu_page(
		'nexus-commerce',
		esc_html__( 'Analytics Negozio', 'nexus-commerce' ),
		esc_html__( 'Analytics', 'nexus-commerce' ),
		'manage_options',
		'nxc-store-analytics',
		'nxc_render_store_analytics_page'
	);
}
add_action( 'admin_menu', 'nxc_register_store_analytics_menu' );

/**
 * Enqueue admin CSS solo nella pagina analytics.
 */
function nxc_enqueue_store_analytics_assets(): void {
	if ( ! isset( $_GET['page'] ) || 'nxc-store-analytics' !== $_GET['page'] ) {
		return;
	}

	wp_enqueue_style(
		'nxc-admin-options-css',
		get_template_directory_uri() . '/assets/css/admin-options.css',
		array(),
		filemtime( get_template_directory() . '/assets/css/admin-options.css' )
	);

	wp_enqueue_style(
		'nxc-store-analytics-css',
		get_template_directory_uri() . '/assets/css/store-analytics.css',
		array( 'nxc-admin-options-css' ),
		filemtime( get_template_directory() . '/assets/css/store-analytics.css' ) ?: '1'
	);
}
add_action( 'admin_enqueue_scripts', 'nxc_enqueue_store_analytics_assets' );

// ============================================================================
// 3.  CACHE — Eliminazione transiente + invalidazione su salvataggio ordine
// ============================================================================

/**
 * Elimina tutte le cache transiente di analytics.
 */
function nxc_analytics_delete_caches(): void {
	foreach ( NXC_ANALYTICS_PERIODS as $period ) {
		delete_transient( NXC_ANALYTICS_TRANSIENT_PREFIX . $period );
	}
}

/**
 * Handle AJAX clear-cache: svuota i transient di analytics.
 */
function nxc_ajax_clear_analytics_cache(): void {
	check_ajax_referer( 'nxc_clear_analytics_cache', '_wpnonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ), '', 403 );
	}

	nxc_analytics_delete_caches();

	wp_send_json_success( array( 'message' => esc_html__( 'Cache analytics svuotata.', 'nexus-commerce' ) ) );
}
add_action( 'wp_ajax_nxc_clear_analytics_cache', 'nxc_ajax_clear_analytics_cache' );

// Invalidazione automatica: i dati non restano stantii oltre la creazione/modifica ordine.
add_action( 'woocommerce_new_order', 'nxc_analytics_delete_caches' );
add_action( 'woocommerce_order_status_changed', 'nxc_analytics_delete_caches' );

// ============================================================================
// 4.  ADMIN POST — Esportazione CSV (check_admin_referer + manage_options)
// ============================================================================

/**
 * Prefissa i valori di testo CSV contro la formula injection
 * (valori che iniziano con =, +, -, @, tab o CR).
 *
 * @param string $value Valore testuale.
 * @return string
 */
function nxc_csv_guard( string $value ): string {
	if ( '' !== $value && preg_match( '/^[=+\-@\t\r]/', $value ) ) {
		return "'" . $value;
	}
	return $value;
}

/**
 * Azione `admin_post_nxc_export_analytics_csv` — Download CSV protetto.
 *
 * Gli ordini del periodo vengono streamati a batch (500 alla volta),
 * non caricati tutti in memoria.
 */
function nxc_handle_export_analytics_csv(): void {
	// Verifica nonce.
	check_admin_referer( 'nxc_export_analytics_csv' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ), '', 403 );
	}

	$period = nxc_get_sanitized_period();
	$data   = nxc_get_analytics_data( $period );

	// Intestazioni CSV.
	$filename = 'nxc-analytics-' . $period . '-' . gmdate( 'Y-m-d' ) . '.csv';
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . esc_attr( $filename ) . '"' );
	header( 'Pragma: no-cache' );
	header( 'Cache-Control: must-revalidate' );

	$fp = fopen( 'php://output', 'w' );
	if ( ! $fp ) {
		exit;
	}

	fwrite( $fp, "\xEF\xBB\xBF" ); // BOM UTF-8 (compatibilità Excel).

	/* ——— Riepilogo KPI ——— */
	fputcsv( $fp, array( 'Riepilogo KPI' ) );
	fputcsv( $fp, array( 'Periodo', $data['period_label'] ) );
	fputcsv( $fp, array( 'Fatturato Totale', $data['total_revenue'] ) );
	fputcsv( $fp, array( 'Ordini Completati', $data['completed_orders'] ) );
	fputcsv( $fp, array( 'Ordini In Lavorazione', $data['processing_orders'] ) );
	fputcsv( $fp, array( 'Scontrino Medio (AOV)', $data['aov'] ) );
	fputcsv( $fp, array( 'Carrelli Abbandonati', $data['abandoned_carts_count'] ) );
	fputcsv( $fp, array( 'Carrelli Recuperati', $data['recovered_carts_count'] ) );
	fputcsv( $fp, array( 'Tasso di Recupero', $data['recovery_rate'] . '%' ) );
	fputcsv( $fp, array( 'Valore Recuperato', $data['recovered_value'] ) );
	fputcsv( $fp, array( 'Nuovi Iscritti Newsletter', $data['newsletter_new_subscribers'] ) );
	fputcsv( $fp, array( 'Iscritti Newsletter Attivi', $data['newsletter_total_active'] ) );

	fputcsv( $fp, array() ); // Riga vuota.

	/* ——— Top 5 Prodotti ——— */
	fputcsv( $fp, array( 'Top 5 Prodotti' ) );
	fputcsv( $fp, array( 'Posizione', 'Prodotto', 'Unità Vendute', 'Ricavo Totale' ) );
	foreach ( $data['top_products'] as $i => $product ) {
		fputcsv( $fp, array( $i + 1, nxc_csv_guard( $product['product_name'] ), $product['units_sold'], $product['revenue'] ) );
	}

	fputcsv( $fp, array() ); // Riga vuota.

	/* ——— Serie Temporale (giornaliera) ——— */
	fputcsv( $fp, array( 'Serie Temporale Ricavi Giornalieri' ) );
	fputcsv( $fp, array( 'Data', 'Ricavo' ) );
	foreach ( $data['daily_revenue'] as $entry ) {
		fputcsv( $fp, array( $entry['date'], $entry['revenue'] ) );
	}

	fputcsv( $fp, array() ); // Riga vuota.

	/* ——— Tutti gli ordini del periodo ——— */
	fputcsv( $fp, array( 'Ordini del Periodo' ) );
	fputcsv( $fp, array( 'ID Ordine', 'Data', 'Cliente', 'Email', 'Totale', 'Stato' ) );

	nxc_analytics_stream_orders( nxc_get_period_start_timestamp( $period ), time(), function ( $order ) use ( $fp ) {
		$customer = $order->get_formatted_billing_full_name();
		if ( '' === $customer ) {
			$customer = $order->get_billing_email();
		}
		$date_created = $order->get_date_created();
		fputcsv( $fp, array(
			'#' . $order->get_id(),
			nxc_csv_guard( $date_created ? wp_date( 'Y-m-d H:i', $date_created->getTimestamp() ) : '-' ),
			nxc_csv_guard( sanitize_text_field( $customer ) ),
			nxc_csv_guard( sanitize_email( $order->get_billing_email() ) ),
			$order->get_total(),
			nxc_csv_guard( sanitize_text_field( $order->get_status() ) ),
		) );
	} );

	fclose( $fp );
	exit;
}
add_action( 'admin_post_nxc_export_analytics_csv', 'nxc_handle_export_analytics_csv' );

// ============================================================================
// 5.  PERIOD HELPERS
// ============================================================================

/**
 * Sanitizza il parametro period da GET con whitelist.
 *
 * @return string
 */
function nxc_get_sanitized_period(): string {
	$raw = isset( $_GET['nxc_analytics_period'] ) ? sanitize_text_field( wp_unslash( $_GET['nxc_analytics_period'] ) ) : '30d';
	return in_array( $raw, NXC_ANALYTICS_PERIODS, true ) ? $raw : '30d';
}

/**
 * Restituisce l'etichetta leggibile del periodo.
 *
 * @param string $period Periodo.
 * @return string
 */
function nxc_get_period_label( string $period ): string {
	$labels = array(
		'7d'   => esc_html__( 'Ultimi 7 giorni', 'nexus-commerce' ),
		'30d'  => esc_html__( 'Ultimi 30 giorni', 'nexus-commerce' ),
		'90d'  => esc_html__( 'Ultimi 90 giorni', 'nexus-commerce' ),
		'year' => esc_html__( 'Ultimo anno', 'nexus-commerce' ),
	);
	return $labels[ $period ] ?? $labels['30d'];
}

/**
 * Calcola il timestamp UTC di inizio periodo (rolling window).
 *
 * @param string $period Periodo (7d, 30d, 90d, year).
 * @return int Timestamp epoch UTC.
 */
function nxc_get_period_start_timestamp( string $period ): int {
	$seconds = array(
		'7d'   => 7 * DAY_IN_SECONDS,
		'30d'  => 30 * DAY_IN_SECONDS,
		'90d'  => 90 * DAY_IN_SECONDS,
		'year' => 365 * DAY_IN_SECONDS,
	);
	$offset = isset( $seconds[ $period ] ) ? $seconds[ $period ] : $seconds['30d'];

	return time() - $offset;
}

// ============================================================================
// 6.  DATA ENGINE — Analytics Metrics (HPOS-safe via wc_get_orders)
// ============================================================================

/**
 * Status considerati "a ricavo" per il calcolo del fatturato.
 *
 * Senza prefisso 'wc-': i data store WooCommerce (HPOS e legacy) applicano
 * il prefisso dove necessario. Gli status custom del tema sono inclusi per
 * compatibilità futura (non registrati = non matchano, senza errori).
 *
 * @return array
 */
function nxc_analytics_revenue_statuses(): array {
	return array( 'completed', 'processing', 'completed-custom', 'processing-custom' );
}

/**
 * Risultato "vuoto" usato quando WooCommerce non è attivo.
 *
 * @param string $period Periodo.
 * @return array
 */
function nxc_analytics_empty_result( string $period ): array {
	return array(
		'period'                     => $period,
		'period_label'               => nxc_get_period_label( $period ),
		'start_date'                 => '',
		'end_date'                   => '',
		'total_revenue'              => 0.0,
		'total_revenue_formatted'    => '',
		'completed_orders'           => 0,
		'processing_orders'          => 0,
		'aov'                        => 0.0,
		'aov_formatted'              => '',
		'abandoned_carts_count'      => 0,
		'recovered_carts_count'      => 0,
		'recovery_rate'              => 0.0,
		'recovered_value'            => 0.0,
		'recovered_value_formatted'  => '',
		'newsletter_new_subscribers' => 0,
		'newsletter_total_active'    => 0,
		'top_products'               => array(),
		'last_orders'                => array(),
		'daily_revenue'              => array(),
	);
}

/**
 * Recupera i dati analytics con caching transiente (15 min).
 *
 * @param string $period Periodo (7d, 30d, 90d, year).
 * @return array
 */
function nxc_get_analytics_data( string $period ): array {
	$transient_key = NXC_ANALYTICS_TRANSIENT_PREFIX . $period;
	$cached        = get_transient( $transient_key );
	if ( false !== $cached && is_array( $cached ) ) {
		return $cached;
	}

	if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_price' ) ) {
		return nxc_analytics_empty_result( $period );
	}

	$start_ts = nxc_get_period_start_timestamp( $period );
	$end_ts   = time();

	$agg = nxc_analytics_aggregate_orders( $start_ts, $end_ts );

	$total_revenue     = $agg['revenue'];
	$completed_orders  = $agg['completed'];
	$processing_orders = $agg['processing'];
	$aov               = $total_revenue / max( $completed_orders, 1 );

	// Statistiche recupero carrelli e newsletter (tabelle custom del tema).
	$cart_stats       = nxc_get_abandoned_cart_stats( $start_ts, $end_ts );
	$newsletter_stats = nxc_get_newsletter_stats( $start_ts, $end_ts );

	$result = array(
		'period'                     => $period,
		'period_label'               => nxc_get_period_label( $period ),
		'start_date'                 => gmdate( 'Y-m-d H:i:s', $start_ts ),
		'end_date'                   => gmdate( 'Y-m-d H:i:s', $end_ts ),
		'total_revenue'              => $total_revenue,
		'total_revenue_formatted'    => wc_price( $total_revenue ),
		'completed_orders'           => $completed_orders,
		'processing_orders'          => $processing_orders,
		'aov'                        => $aov,
		'aov_formatted'              => wc_price( $aov ),
		'abandoned_carts_count'      => $cart_stats['abandoned'],
		'recovered_carts_count'      => $cart_stats['recovered'],
		'recovery_rate'              => $cart_stats['recovery_rate'],
		'recovered_value'            => $cart_stats['recovered_value'],
		'recovered_value_formatted'  => wc_price( $cart_stats['recovered_value'] ),
		'newsletter_new_subscribers' => $newsletter_stats['new_subscribers'],
		'newsletter_total_active'    => $newsletter_stats['total_active'],
		'top_products'               => $agg['top_products'],
		'last_orders'                => $agg['last_orders'],
		'daily_revenue'              => $agg['daily_revenue'],
	);

	set_transient( $transient_key, $result, NXC_ANALYTICS_TRANSIENT_TTL );

	return $result;
}

/**
 * Query batch di ordini nel periodo via wc_get_orders() — HPOS-safe e
 * legacy-safe. Ordinamento ID DESC deterministico (stabile in paginazione).
 *
 * Nota: il range 'ts...ts' con timestamp numerici ha semantica identica
 * (UTC, precisione al secondo) sia in HPOS (date_created_gmt) sia in
 * modalità legacy (post_date_gmt).
 *
 * @param int $start_ts Timestamp UTC inizio.
 * @param int $end_ts   Timestamp UTC fine.
 * @param int $paged    Pagina (1-based).
 * @return array WC_Order[]
 */
function nxc_analytics_query_orders( int $start_ts, int $end_ts, int $paged ): array {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return array();
	}

	return wc_get_orders(
		array(
			'status'       => nxc_analytics_revenue_statuses(),
			'date_created' => $start_ts . '...' . $end_ts,
			'limit'        => NXC_ANALYTICS_BATCH_SIZE,
			'paged'        => max( 1, $paged ),
			'orderby'      => 'ID',
			'order'        => 'DESC',
		)
	);
}

/**
 * Itera tutti gli ordini del periodo a batch e chiama $callback per ciascuno.
 *
 * @param int      $start_ts Timestamp UTC inizio.
 * @param int      $end_ts   Timestamp UTC fine.
 * @param callable $callback Callbackrice: fn( WC_Order $order ).
 */
function nxc_analytics_stream_orders( int $start_ts, int $end_ts, callable $callback ): void {
	$paged = 1;

	do {
		$orders = nxc_analytics_query_orders( $start_ts, $end_ts, $paged );
		if ( empty( $orders ) ) {
			break;
		}

		foreach ( $orders as $order ) {
			$callback( $order );
		}

		$last_batch = count( $orders ) < NXC_ANALYTICS_BATCH_SIZE;
		$paged++;
	} while ( ! $last_batch );
}

/**
 * Aggrega ordini, ricavi, serie giornaliera, top prodotti e ultimi ordini
 * in un singolo passaggio a batch (500 ordini alla volta).
 *
 * @param int $start_ts Timestamp UTC inizio.
 * @param int $end_ts   Timestamp UTC fine.
 * @return array
 */
function nxc_analytics_aggregate_orders( int $start_ts, int $end_ts ): array {
	$agg = array(
		'revenue'     => 0.0,
		'completed'   => 0,
		'processing'  => 0,
		'daily'       => array(),
		'products'    => array(),
		'last_orders' => array(),
	);

	$paged = 1;

	do {
		$orders = nxc_analytics_query_orders( $start_ts, $end_ts, $paged );
		if ( empty( $orders ) ) {
			break;
		}

		$order_ids = array();

		foreach ( $orders as $order ) {
			$order_ids[] = $order->get_id();
			$status      = $order->get_status();
			$total       = (float) $order->get_total();

			$agg['revenue'] += $total;

			if ( in_array( $status, array( 'completed', 'completed-custom' ), true ) ) {
				$agg['completed']++;
			} elseif ( in_array( $status, array( 'processing', 'processing-custom' ), true ) ) {
				$agg['processing']++;
			}

			// Serie temporale: raggruppamento per giorno UTC.
			$date_created = $order->get_date_created();
			if ( $date_created ) {
				$day = gmdate( 'Y-m-d', $date_created->getTimestamp() );
				if ( ! isset( $agg['daily'][ $day ] ) ) {
					$agg['daily'][ $day ] = 0.0;
				}
				$agg['daily'][ $day ] += $total;
			}

			// Ultimi 10 ordini: i batch sono in ordine ID DESC, quindi i primi
			// raccolti sono anche i più recenti.
			if ( count( $agg['last_orders'] ) < 10 ) {
				$agg['last_orders'][] = array(
					'order_id' => $order->get_id(),
					'edit_url' => $order->get_edit_url(),
					'email'    => $order->get_billing_email(),
					'status'   => $status,
					'date'     => $date_created ? wp_date( 'Y-m-d H:i', $date_created->getTimestamp() ) : '',
					'total'    => $total,
				);
			}
		}

		// Top prodotti del batch (query diretta su order items).
		foreach ( nxc_analytics_query_batch_products( $order_ids ) as $name => $row ) {
			if ( ! isset( $agg['products'][ $name ] ) ) {
				$agg['products'][ $name ] = array( 'units' => 0, 'revenue' => 0.0 );
			}
			$agg['products'][ $name ]['units']   += $row['units'];
			$agg['products'][ $name ]['revenue'] += $row['revenue'];
		}

		$last_batch = count( $orders ) < NXC_ANALYTICS_BATCH_SIZE;
		$paged++;
	} while ( ! $last_batch );

	// Serie temporale completa (tutti i giorni del periodo, zeri inclusi).
	$agg['daily_revenue'] = nxc_analytics_daily_series( $start_ts, $end_ts, $agg['daily'] );

	// Top 5 per unità vendute (a parità, per ricavo).
	uasort(
		$agg['products'],
		static function ( $a, $b ) {
			if ( $a['units'] === $b['units'] ) {
				return $b['revenue'] <=> $a['revenue'];
			}
			return $b['units'] <=> $a['units'];
		}
	);

	$top_products = array();
	foreach ( array_slice( $agg['products'], 0, 5, true ) as $name => $row ) {
		$top_products[] = array(
			'product_name'      => sanitize_text_field( $name ),
			'units_sold'        => (int) $row['units'],
			'revenue'           => (float) $row['revenue'],
			'revenue_formatted' => wc_price( $row['revenue'] ),
		);
	}
	$agg['top_products'] = $top_products;

	unset( $agg['products'], $agg['daily'] );

	return $agg;
}

/**
 * Aggrega le righe di prodotto di un batch di ordini.
 *
 * Query diretta su woocommerce_order_items + itemmeta: le meta key '_qty'
 * (quantità) e '_line_total' (totale riga) sono chiavi stabili di
 * WooCommerce (WC_Order_Item_Product_Data_Store). order_id fa riferimento
 * allo stesso ID indipendentemente da HPOS o storage legacy.
 *
 * @param array $order_ids ID degli ordini del batch.
 * @return array Nome prodotto => array( 'units' => int, 'revenue' => float ).
 */
function nxc_analytics_query_batch_products( array $order_ids ): array {
	global $wpdb;

	if ( empty( $order_ids ) ) {
		return array();
	}

	$items_table = $wpdb->prefix . 'woocommerce_order_items';
	$meta_table  = $wpdb->prefix . 'woocommerce_order_itemmeta';

	$placeholders = implode( ',', array_fill( 0, count( $order_ids ), '%d' ) );

	$sql = "SELECT oi.order_item_name AS product_name,
			SUM( CAST( qm.meta_value AS DECIMAL(10,2) ) ) AS units_sold,
			SUM( CAST( tm.meta_value AS DECIMAL(20,2) ) ) AS revenue
			FROM {$items_table} oi
			LEFT JOIN {$meta_table} qm ON qm.order_item_id = oi.order_item_id AND qm.meta_key = '_qty'
			LEFT JOIN {$meta_table} tm ON tm.order_item_id = oi.order_item_id AND tm.meta_key = '_line_total'
			WHERE oi.order_item_type = 'line_item'
				AND oi.order_id IN ({$placeholders})
			GROUP BY oi.order_item_name";

	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $order_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	$products = array();
	if ( empty( $rows ) ) {
		return $products;
	}

	foreach ( $rows as $row ) {
		$name = (string) $row->product_name;
		if ( '' === $name ) {
			continue;
		}
		$products[ $name ] = array(
			'units'   => (int) $row->units_sold,
			'revenue' => (float) $row->revenue,
		);
	}

	return $products;
}

/**
 * Serie temporale giornaliera: tutti i giorni del periodo, zeri inclusi.
 *
 * @param int   $start_ts  Timestamp UTC inizio.
 * @param int   $end_ts    Timestamp UTC fine.
 * @param array $daily_map Mappa giorno (Y-m-d UTC) => ricavo.
 * @return array
 */
function nxc_analytics_daily_series( int $start_ts, int $end_ts, array $daily_map ): array {
	$series = array();
	$ts     = $start_ts;

	while ( $ts <= $end_ts ) {
		$day = gmdate( 'Y-m-d', $ts );
		$series[] = array(
			'date'    => $day,
			'revenue' => isset( $daily_map[ $day ] ) ? round( $daily_map[ $day ], 2 ) : 0.0,
		);
		$ts += DAY_IN_SECONDS;
	}

	return $series;
}

// ============================================================================
// 7.  STATISTICHE TABELLE CUSTOM DEL TEMA (prepare + ora locale coerente)
// ============================================================================

/**
 * Statistiche recupero carrelli.
 *
 * Le date della tabella sono salvate in ora locale (current_time('mysql')),
 * quindi i confini del periodo vengono convertiti di conseguenza.
 *
 * @param int $start_ts Timestamp UTC inizio.
 * @param int $end_ts   Timestamp UTC fine.
 * @return array
 */
function nxc_get_abandoned_cart_stats( int $start_ts, int $end_ts ): array {
	global $wpdb;
	$table = $wpdb->prefix . 'nxc_abandoned_carts';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
	$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

	if ( ! $table_exists ) {
		return array(
			'abandoned'       => 0,
			'recovered'       => 0,
			'recovery_rate'   => 0.0,
			'recovered_value' => 0.0,
		);
	}

	$start = wp_date( 'Y-m-d H:i:s', $start_ts );
	$end   = wp_date( 'Y-m-d H:i:s', $end_ts );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
	$abandoned = intval(
		$wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE status = 'abandoned' AND updated_at >= %s AND updated_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$start,
				$end
			)
		)
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
	$recovered = intval(
		$wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE status = 'recovered' AND updated_at >= %s AND updated_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$start,
				$end
			)
		)
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
	$recovered_value = floatval(
		$wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE( SUM( cart_total ), 0 ) FROM {$table} WHERE status = 'recovered' AND updated_at >= %s AND updated_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$start,
				$end
			)
		)
	);

	$total_touches = $abandoned + $recovered;

	return array(
		'abandoned'       => $abandoned,
		'recovered'       => $recovered,
		'recovery_rate'   => $total_touches > 0 ? ( $recovered / $total_touches ) * 100 : 0.0,
		'recovered_value' => $recovered_value,
	);
}

/**
 * Statistiche newsletter (tabella custom del tema).
 *
 * @param int $start_ts Timestamp UTC inizio.
 * @param int $end_ts   Timestamp UTC fine.
 * @return array
 */
function nxc_get_newsletter_stats( int $start_ts, int $end_ts ): array {
	global $wpdb;
	$table = $wpdb->prefix . 'nxc_newsletter_subscribers';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
	$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

	if ( ! $table_exists ) {
		return array(
			'new_subscribers' => 0,
			'total_active'    => 0,
		);
	}

	$start = wp_date( 'Y-m-d H:i:s', $start_ts );
	$end   = wp_date( 'Y-m-d H:i:s', $end_ts );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
	$new = intval(
		$wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE status = 'subscribed' AND submitted_at >= %s AND submitted_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$start,
				$end
			)
		)
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
	$active = intval(
		$wpdb->get_var(
			"SELECT COUNT(*) FROM {$table} WHERE status = 'subscribed' AND consent_marketing = 1" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		)
	);

	return array(
		'new_subscribers' => $new,
		'total_active'    => $active,
	);
}

// ============================================================================
// 8.  RENDER — Pagina dashboard «Analytics Negozio»
// ============================================================================

/**
 * Callback di render della pagina analytics.
 */
function nxc_render_store_analytics_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ), '', 403 );
	}

	$period = nxc_get_sanitized_period();
	$data   = nxc_get_analytics_data( $period );

	// Guard: senza WooCommerce attivo non ci sono metriche ordini.
	if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_price' ) ) {
		echo '<div class="wrap nxc-admin-wrap nxc-analytics-page">';
		echo '<h1>' . esc_html__( 'Analytics Negozio', 'nexus-commerce' ) . '</h1>';
		echo '<div class="notice notice-error"><p>' . esc_html__( 'WooCommerce non è attivo: le metriche non sono disponibili.', 'nexus-commerce' ) . '</p></div>';
		echo '</div>';
		return;
	}

	$export_url = wp_nonce_url(
		add_query_arg(
			array(
				'action'              => 'nxc_export_analytics_csv',
				'nxc_analytics_period' => $period,
			),
			admin_url( 'admin-post.php' )
		),
		'nxc_export_analytics_csv'
	);
	?>
	<div class="wrap nxc-admin-wrap nxc-analytics-page">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

		<div id="nxc-analytics-error" class="notice notice-error is-dismissible" hidden>
			<p></p>
		</div>
		<div id="nxc-analytics-success" class="notice notice-success is-dismissible" hidden>
			<p></p>
		</div>

		<div class="nxc-analytics-toolbar">
			<form class="nxc-period-filter" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="nxc-store-analytics" />
				<label for="nxc-analytics-period"><?php esc_html_e( 'Periodo:', 'nexus-commerce' ); ?></label>
				<select id="nxc-analytics-period" name="nxc_analytics_period" onchange="this.form.submit();">
					<?php foreach ( NXC_ANALYTICS_PERIODS as $p ) : ?>
						<option value="<?php echo esc_attr( $p ); ?>" <?php selected( $period, $p ); ?>>
							<?php echo esc_html( nxc_get_period_label( $p ) ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<noscript><button type="submit" class="button"><?php esc_html_e( 'Applica', 'nexus-commerce' ); ?></button></noscript>
			</form>

			<div class="nxc-analytics-actions">
				<a class="button button-primary" href="<?php echo esc_url( $export_url ); ?>">
					<?php esc_html_e( 'Esporta CSV', 'nexus-commerce' ); ?>
				</a>
				<button type="button" class="button" id="nxc-clear-analytics-cache">
					<?php esc_html_e( 'Svuota cache', 'nexus-commerce' ); ?>
				</button>
			</div>
		</div>

		<p class="description">
			<?php
			printf(
				/* translators: 1: period start date, 2: period end date. */
				esc_html__( 'Dati dal %1$s al %2$s.', 'nexus-commerce' ),
				esc_html( wp_date( 'd/m/Y H:i', strtotime( $data['start_date'] . ' UTC' ) ) ),
				esc_html( wp_date( 'd/m/Y H:i', strtotime( $data['end_date'] . ' UTC' ) ) )
			);
			?>
		</p>

		<div class="nxc-kpi-grid">
			<div class="nxc-kpi-card">
				<span class="nxc-kpi-label"><?php esc_html_e( 'Fatturato Totale', 'nexus-commerce' ); ?></span>
				<span class="nxc-kpi-value"><?php echo wp_kses_post( $data['total_revenue_formatted'] ); ?></span>
			</div>
			<div class="nxc-kpi-card">
				<span class="nxc-kpi-label"><?php esc_html_e( 'Ordini Completati', 'nexus-commerce' ); ?></span>
				<span class="nxc-kpi-value"><?php echo esc_html( number_format_i18n( $data['completed_orders'] ) ); ?></span>
			</div>
			<div class="nxc-kpi-card">
				<span class="nxc-kpi-label"><?php esc_html_e( 'Ordini In Lavorazione', 'nexus-commerce' ); ?></span>
				<span class="nxc-kpi-value"><?php echo esc_html( number_format_i18n( $data['processing_orders'] ) ); ?></span>
			</div>
			<div class="nxc-kpi-card">
				<span class="nxc-kpi-label"><?php esc_html_e( 'Scontrino Medio (AOV)', 'nexus-commerce' ); ?></span>
				<span class="nxc-kpi-value"><?php echo wp_kses_post( $data['aov_formatted'] ); ?></span>
			</div>
			<div class="nxc-kpi-card">
				<span class="nxc-kpi-label"><?php esc_html_e( 'Carrelli Abbandonati', 'nexus-commerce' ); ?></span>
				<span class="nxc-kpi-value"><?php echo esc_html( number_format_i18n( $data['abandoned_carts_count'] ) ); ?></span>
			</div>
			<div class="nxc-kpi-card">
				<span class="nxc-kpi-label"><?php esc_html_e( 'Carrelli Recuperati', 'nexus-commerce' ); ?></span>
				<span class="nxc-kpi-value"><?php echo esc_html( number_format_i18n( $data['recovered_carts_count'] ) ); ?></span>
			</div>
			<div class="nxc-kpi-card">
				<span class="nxc-kpi-label"><?php esc_html_e( 'Tasso di Recupero', 'nexus-commerce' ); ?></span>
				<span class="nxc-kpi-value"><span class="nxc-rate-badge"><?php echo esc_html( number_format_i18n( $data['recovery_rate'], 2 ) ); ?>%</span></span>
			</div>
			<div class="nxc-kpi-card">
				<span class="nxc-kpi-label"><?php esc_html_e( 'Valore Recuperato', 'nexus-commerce' ); ?></span>
				<span class="nxc-kpi-value"><?php echo wp_kses_post( $data['recovered_value_formatted'] ); ?></span>
			</div>
			<div class="nxc-kpi-card">
				<span class="nxc-kpi-label"><?php esc_html_e( 'Nuovi Iscritti Newsletter', 'nexus-commerce' ); ?></span>
				<span class="nxc-kpi-value"><?php echo esc_html( number_format_i18n( $data['newsletter_new_subscribers'] ) ); ?></span>
			</div>
		</div>
		<div class="nxc-section">
			<h2><?php esc_html_e( 'Ricavi Giornalieri', 'nexus-commerce' ); ?></h2>
			<?php
			$daily     = $data['daily_revenue'];
			$max_rev   = 0.0;
			foreach ( $daily as $entry ) {
				$max_rev = max( $max_rev, (float) $entry['revenue'] );
			}
			$total_days = count( $daily );
			$label_step = $total_days > 0 ? (int) ceil( $total_days / 31 ) : 1;

			if ( empty( $daily ) ) {
				echo '<p>' . esc_html__( 'Nessun dato disponibile per il periodo selezionato.', 'nexus-commerce' ) . '</p>';
			} else {
				?>
				<div class="nxc-bar-chart" role="img" aria-label="<?php esc_attr_e( 'Grafico a barre dei ricavi giornalieri del periodo selezionato.', 'nexus-commerce' ); ?>">
					<?php foreach ( $daily as $i => $entry ) :
						$rev      = (float) $entry['revenue'];
						$pct      = $max_rev > 0 ? ( $rev / $max_rev ) * 100 : 0;
						$is_zero  = $rev <= 0;
						$bar_html = wp_strip_all_tags( wc_price( $rev ) );
						$day_ts   = strtotime( $entry['date'] . ' UTC' );
						$show_lab = ( $i % $label_step ) === 0;
						?>
						<div class="nxc-bar-chart__entry">
							<div class="nxc-bar-chart__bar-wrapper">
								<div class="nxc-bar-chart__bar <?php echo $is_zero ? 'nxc-bar-chart__bar--zero' : ''; ?>"
									style="height: <?php echo esc_attr( round( $pct, 2 ) ); ?>%;"
									title="<?php echo esc_attr( wp_date( 'd/m/Y', $day_ts ) . ' — ' . $bar_html ); ?>"
									tabindex="0">
									<span class="nxc-bar-chart__bar-label"><?php echo esc_html( $bar_html ); ?></span>
								</div>
							</div>
							<?php if ( $show_lab ) : ?>
								<span class="nxc-bar-chart__label"><?php echo esc_html( wp_date( 'd/m', $day_ts ) ); ?></span>
							<?php else : ?>
								<span class="nxc-bar-chart__label" aria-hidden="true"></span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
				<?php
			}
			?>
		</div>

		<div class="nxc-section">
			<h2><?php esc_html_e( 'Top 5 Prodotti', 'nexus-commerce' ); ?></h2>
			<?php if ( empty( $data['top_products'] ) ) : ?>
				<p><?php esc_html_e( 'Nessuna vendita nel periodo selezionato.', 'nexus-commerce' ); ?></p>
			<?php else : ?>
				<div class="nxc-analytics-table-wrapper">
					<table class="nxc-analytics-table">
						<thead>
							<tr>
								<th scope="col">#</th>
								<th scope="col"><?php esc_html_e( 'Prodotto', 'nexus-commerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Unità Vendute', 'nexus-commerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Ricavo', 'nexus-commerce' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $data['top_products'] as $i => $product ) : ?>
								<tr>
									<td><?php echo esc_html( $i + 1 ); ?></td>
									<td><?php echo esc_html( $product['product_name'] ); ?></td>
									<td><?php echo esc_html( number_format_i18n( $product['units_sold'] ) ); ?></td>
									<td><?php echo wp_kses_post( $product['revenue_formatted'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>

		<div class="nxc-section">
			<h2><?php esc_html_e( 'Ultimi Ordini', 'nexus-commerce' ); ?></h2>
			<?php if ( empty( $data['last_orders'] ) ) : ?>
				<p><?php esc_html_e( 'Nessun ordine nel periodo selezionato.', 'nexus-commerce' ); ?></p>
			<?php else : ?>
				<div class="nxc-analytics-table-wrapper">
					<table class="nxc-analytics-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'ID', 'nexus-commerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Data', 'nexus-commerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Cliente', 'nexus-commerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Stato', 'nexus-commerce' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Totale', 'nexus-commerce' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $data['last_orders'] as $order ) : ?>
								<tr>
									<td>
										<a href="<?php echo esc_url( $order['edit_url'] ); ?>">
											<?php echo esc_html( '#' . $order['order_id'] ); ?>
										</a>
									</td>
									<td><?php echo esc_html( $order['date'] ); ?></td>
									<td><?php echo esc_html( $order['email'] ); ?></td>
									<td>
										<span class="nxc-status-badge nxc-status-<?php echo esc_attr( $order['status'] ); ?>">
											<?php echo esc_html( $order['status'] ); ?>
										</span>
									</td>
									<td><?php echo wp_kses_post( wc_price( $order['total'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>

		<div class="nxc-section">
			<h2><?php esc_html_e( 'Newsletter', 'nexus-commerce' ); ?></h2>
			<div class="nxc-kpi-grid">
				<div class="nxc-kpi-card">
					<span class="nxc-kpi-label"><?php esc_html_e( 'Nuovi Iscritti (periodo)', 'nexus-commerce' ); ?></span>
					<span class="nxc-kpi-value"><?php echo esc_html( number_format_i18n( $data['newsletter_new_subscribers'] ) ); ?></span>
				</div>
				<div class="nxc-kpi-card">
					<span class="nxc-kpi-label"><?php esc_html_e( 'Iscritti Attivi Totali', 'nexus-commerce' ); ?></span>
					<span class="nxc-kpi-value"><?php echo esc_html( number_format_i18n( $data['newsletter_total_active'] ) ); ?></span>
				</div>
			</div>
		</div>
	</div>
	<?php
	nxc_store_analytics_inline_script();
}

/**
 * Script inline della pagina analytics: pulizia cache via AJAX.
 */
function nxc_store_analytics_inline_script(): void {
	$settings = array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'nxc_clear_analytics_cache' ),
		'i18n'    => array(
			'confirm' => esc_html__( 'Svuotare la cache delle analytics?', 'nexus-commerce' ),
			'wait'    => esc_html__( 'Aggiornamento…', 'nexus-commerce' ),
			'success' => esc_html__( 'Cache analytics svuotata.', 'nexus-commerce' ),
			'error'   => esc_html__( 'Errore durante la pulizia della cache.', 'nexus-commerce' ),
		),
	);

	$js   = "jQuery(function($){
		var btn = $('#nxc-clear-analytics-cache');
		btn.on('click', function(){
			if (!window.confirm(nxcAnalytics.i18n.confirm)) { return; }
			var original = btn.text();
			btn.prop('disabled', true).text(nxcAnalytics.i18n.wait);
			$.post(nxcAnalytics.ajaxUrl, {
				action: 'nxc_clear_analytics_cache',
				_wpnonce: nxcAnalytics.nonce
			}).done(function(resp){
				if (resp && resp.success && resp.data && resp.data.message) {
					$('#nxc-analytics-success p').text(resp.data.message);
					$('#nxc-analytics-success').prop('hidden', false);
				} else {
					$('#nxc-analytics-error p').text(nxcAnalytics.i18n.error);
					$('#nxc-analytics-error').prop('hidden', false);
				}
			}).fail(function(){
				$('#nxc-analytics-error p').text(nxcAnalytics.i18n.error);
				$('#nxc-analytics-error').prop('hidden', false);
			}).always(function(){
				btn.prop('disabled', false).text(original);
			});
		});
	});";

	wp_add_inline_script( 'jquery', 'var nxcAnalytics = ' . wp_json_encode( $settings ) . ';' );
	wp_add_inline_script( 'jquery', $js );
}
