<?php
/**
 * Nexus Commerce Newsletter Module — Multi-Provider Subscription Form
 *
 * Supports Mailchimp, Brevo, Webhook, and Local storage providers.
 * Features: shortcode form, REST API endpoint, nonce protection,
 * honeypot anti-spam, rate limiting, marketing consent logging.
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/* ================================================================ */
/*  0.  CONSTANTS & DEFAULTS                                        */
/* ================================================================ */

define( 'NXC_NEWSLETTER_OPTION', 'nxc_newsletter_settings' );
define( 'NXC_NEWSLETTER_TABLE', 'nxc_newsletter_subscribers' );
define( 'NXC_NEWSLETTER_RATE_LIMIT_SECONDS', 3600 ); // 1 hour.
define( 'NXC_NEWSLETTER_CONSENT_SOURCE', 'newsletter_form' );

/**
 * Restituisce i valori di default per le impostazioni newsletter.
 *
 * @return array
 */
function nxc_newsletter_get_defaults(): array {
	return array(
		'active_provider' => 'local',
		'api_key'         => '',
		'list_id'         => '',
		'webhook_url'     => '',
		'consent_text'    => __( 'Acconsento all\'utilizzo dei miei dati personali per ricevere la newsletter. I dati saranno trattati nel rispetto del GDPR. (<a href="%s">Privacy Policy</a>)', 'nexus-commerce' ),
	);
}

/* ================================================================ */
/*  1.  SETTINGS HELPER                                             */
/* ================================================================ */

/**
 * Recupera le impostazioni newsletter (con valori di default).
 *
 * @return array
 */
function nxc_get_newsletter_settings(): array {
	$saved = get_option( NXC_NEWSLETTER_OPTION, array() );
	$defaults = nxc_newsletter_get_defaults();
	return array_replace_recursive( $defaults, is_array( $saved ) ? $saved : array() );
}

/**
 * Sanitizza centralmente le impostazioni newsletter.
 *
 * Usata sia dal sanitize_callback della Settings API sia dagli handler Ajax:
 * la API key, se lasciata vuota, mantiene il valore esistente (il campo
 * password in admin è volutamente non popolato per non esporre la chiave).
 *
 * @param mixed $input Input grezzo (array dal form Settings API o $_POST).
 * @return array
 */
function nxc_newsletter_sanitize_settings( $input ): array {
	$input   = is_array( $input ) ? $input : array();
	$current = nxc_get_newsletter_settings();

	$provider = isset( $input['active_provider'] ) ? sanitize_text_field( $input['active_provider'] ) : $current['active_provider'];
	if ( ! in_array( $provider, array( 'mailchimp', 'brevo', 'webhook', 'local' ), true ) ) {
		$provider = 'local';
	}

	// API key vuota = mantieni la chiave esistente.
	$api_key = isset( $input['api_key'] ) ? sanitize_text_field( $input['api_key'] ) : '';
	if ( '' === $api_key ) {
		$api_key = $current['api_key'];
	}

	$list_id = isset( $input['list_id'] ) ? sanitize_text_field( $input['list_id'] ) : '';
	$webhook = isset( $input['webhook_url'] )
		? esc_url_raw( trim( wp_unslash( (string) $input['webhook_url'] ) ) )
		: '';

	// Il testo consenso può contenere il link alla privacy policy:
	// amesso solo HTML minimo (anchor), niente altri tag.
	$consent_text = isset( $input['consent_text'] )
		? wp_kses(
			wp_unslash( (string) $input['consent_text'] ),
			array( 'a' => array( 'href' => array(), 'title' => array(), 'class' => array() ) )
		)
		: $current['consent_text'];

	return array(
		'active_provider' => $provider,
		'api_key'         => $api_key,
		'list_id'         => $list_id,
		'webhook_url'     => $webhook,
		'consent_text'    => $consent_text,
	);
}

/**
 * Sanitizza e salva le impostazioni newsletter (via Ajax admin).
 */
function nxc_newsletter_save_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ), '', 403 );
	}

	check_admin_referer( 'nxc_newsletter_save_nonce' );

	update_option( NXC_NEWSLETTER_OPTION, nxc_newsletter_sanitize_settings( $_POST ) );
	wp_send_json_success( array( 'message' => esc_html__( 'Impostazioni newsletter salvate.', 'nexus-commerce' ) ) );
}
add_action( 'wp_ajax_nxc_newsletter_save_settings', 'nxc_newsletter_save_settings' );

/* ================================================================ */
/*  2.  DATABASE TABLE — Subscribers                                */
/* ================================================================ */

/**
 * Crea la tabella del database per gli iscritti locali.
 */
function nxc_newsletter_create_table(): void {
	global $wpdb;

	$table_name = $wpdb->prefix . NXC_NEWSLETTER_TABLE;
	$charset    = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
		id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
		email VARCHAR(254) NOT NULL COMMENT 'Subscriber email address',
		subscriber_hash VARCHAR(64) DEFAULT '' COMMENT 'Mailchimp-style hash (email lowercase + trim)',
		status ENUM('subscribed','unsubscribed','bounced','pended') DEFAULT 'subscribed',
		mailing_list_id VARCHAR(100) DEFAULT '' COMMENT 'External list/audience ID',
		provider ENUM('mailchimp','brevo','webhook','local') DEFAULT 'local',
		submission_ip_hash VARCHAR(64) DEFAULT '' COMMENT 'SHA-256 of client IP',
		consent_marketing TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Marketing consent flag',
		confirmation_token CHAR(32) DEFAULT '' COMMENT 'Double opt-in confirmation',
		confirmed_at DATETIME DEFAULT NULL,
		submitted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
		UNIQUE KEY unique_email_provider (email, provider, mailing_list_id),
		KEY idx_email (email),
		KEY idx_hash (subscriber_hash),
		KEY idx_submitted (submitted_at)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	// Tabella di riferimento delle fonti consenso (usata da nxc_log_newsletter_consent).
	nxc_newsletter_create_consent_sources_table();
}

/** Crea la tabella all'attivazione del tema (hook 'after_switch_theme', in coda al file). */
function nxc_newsletter_register_table(): void {
	nxc_newsletter_create_table();
}

// NB: register_activation_hook() vale solo per i plugin; nei temi
// l'attivazione è gestita dall'hook 'after_switch_theme' (in coda a questo file).

/* ================================================================ */
/*  3.  SERVER-SIDE CONNECTORS (wp_remote_post)                    */
/* ================================================================ */

/**
 * Connette a Mailchimp API v3 per l'iscrizione.
 * Estrae il datacenter dall'API key e chiama POST /3.0/lists/{list_id}/members.
 *
 * @param string $email Email del subscriptore.
 * @param array $settings Impostazioni newsletter.
 * @return WP_Error|array
 */
function nxc_mailchimp_subscribe( string $email, array $settings ): WP_Error|array {
	$api_key = trim( $settings['api_key'] ?? '' );
	$list_id = trim( $settings['list_id'] ?? '' );

	if ( empty( $api_key ) || empty( $list_id ) ) {
		return new WP_Error( 'nxc_missing_mailchimp_credentials', __('Mailchimp API Key o List ID mancanti.', 'nexus-commerce') );
	}

	// Estrae il datacenter dall'API key (parte dopo il trattino).
	$dash_pos = strrpos( $api_key, '-' );
	if ( false === $dash_pos ) {
		return new WP_Error( 'nxc_invalid_mailchimp_key', __('Mailchimp API Key non valida (manca il suffisso datacenter).', 'nexus-commerce') );
	}

	$datacenter = substr( $api_key, $dash_pos + 1 );
	$api_url    = sprintf( 'https://%s.api.mailchimp.com/3.0/lists/%s/members', $datacenter, $list_id );
	$hash       = md5( strtolower( trim( $email ) ) );

	$body = array(
		'email_address' => sanitize_email( $email ),
		'status'        => 'subscribed', // 'subscribed' o 'pending' per double opt-in.
		'merge_fields'  => array(),
		'tags'          => array( 'nxc-commerce' ),
	);

	$response = wp_remote_post(
		$api_url,
		array(
			'timeout' => 10,
			'headers' => array(
				'Authorization' => 'apikey ' . sanitize_text_field( $api_key ),
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'method'  => 'POST',
		)
	);

	return nxc_newsletter_parse_api_response( $response, $email, $settings, 'mailchimp', $list_id, $hash );
}

/**
 * Connette a Brevo API v3 per l'iscrizione.
 *
 * @param string $email Email del subscriptore.
 * @param array $settings Impostazioni newsletter.
 * @return WP_Error|array
 */
function nxc_brevo_subscribe( string $email, array $settings ): WP_Error|array {
	$api_key = trim( $settings['api_key'] ?? '' );
	$list_id = trim( $settings['list_id'] ?? '' );

	if ( empty( $api_key ) ) {
		return new WP_Error( 'nxc_missing_brevo_key', __('Brevo API Key mancante.', 'nexus-commerce') );
	}

	$endpoint = 'https://api.brevo.com/v3/contacts';
	$body = array(
		'email'     => sanitize_email( $email ),
		'listIds'   => $list_id ? array_map( 'absint', explode( ',', $list_id ) ) : array( 1 ),
		'updateEnabled' => false,
		'emailBlacklisted' => false,
		'deletedFromList'  => false,
	);

	$response = wp_remote_post(
		$endpoint,
		array(
			'timeout' => 10,
			'headers' => array(
				'Authorization' => 'Bearer ' . sanitize_text_field( $api_key ),
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'method'  => 'POST',
		)
	);

	return nxc_newsletter_parse_api_response( $response, $email, $settings, 'brevo', $list_id, md5( strtolower( trim( $email ) ) ) );
}

/**
 * Connette a un Webhook generico (POST JSON).
 *
 * @param string $email Email del subscriptore.
 * @param array $settings Impostazioni newsletter.
 * @return WP_Error|array
 */
function nxc_webhook_subscribe( string $email, array $settings ): WP_Error|array {
	$webhook_url = trim( $settings['webhook_url'] ?? '' );

	if ( empty( $webhook_url ) ) {
		return new WP_Error( 'nxc_missing_webhook_url', __('Webhook URL mancante.', 'nexus-commerce') );
	}

	$list_id = trim( $settings['list_id'] ?? '' );

	$body = array(
		'email'       => sanitize_email( $email ),
		'list_id'     => sanitize_text_field( $list_id ),
		'provider'    => 'webhook',
		'timestamp'   => current_time( 'c' ),
		'consent'     => true,
		'parameters'  => array(
			'source'   => 'nxc-commerce',
			'website'  => home_url(),
		),
	);

	$response = wp_remote_post(
		$webhook_url,
		array(
			'timeout' => 10,
			'headers' => array(
				'Content-Type' => 'application/json',
			),
			'body'    => wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'method'  => 'POST',
		)
	);

	return nxc_newsletter_parse_api_response( $response, $email, $settings, 'webhook', $list_id, md5( strtolower( trim( $email ) ) ) );
}

/**
 * Salva localmente l'iscrizione nella tabella custom.
 *
 * @param string $email Email del subscriptore.
 * @param array $settings Impostazioni newsletter.
 * @return WP_Error|array
 */
function nxc_local_subscribe( string $email, array $settings ): WP_Error|array {
	global $wpdb;

	$table_name = $wpdb->prefix . NXC_NEWSLETTER_TABLE;
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '0.0.0.0';
	$hash = md5( strtolower( trim( $email ) ) );
	$ip_hash = hash( 'sha256', sanitize_text_field( $ip ) );

	// Controlla duplicati.
	$existing = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table_name} WHERE email = %s AND provider = %s AND mailing_list_id = %s",
			sanitize_email( $email ),
			'local',
			sanitize_text_field( $settings['list_id'] ?? '' )
		)
	);

	if ( $existing ) {
		return new WP_Error( 'nxc_already_subscribed', __('Questa email è già iscritta alla newsletter.', 'nexus-commerce') );
	}

	$confirmation_token = wp_generate_password( 32, false );

	$result = $wpdb->insert(
		$table_name,
		array(
			'email'              => sanitize_email( $email ),
			'subscriber_hash'    => $hash,
			'status'             => 'subscribed',
			'mailing_list_id'    => sanitize_text_field( $settings['list_id'] ?? '' ),
			'provider'           => 'local',
			'submission_ip_hash' => $ip_hash,
			'consent_marketing'  => 1,
			'confirmation_token' => $confirmation_token,
			'submitted_at'       => current_time( 'mysql' ),
		),
		array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
	);

	if ( false === $result ) {
		return new WP_Error( 'nxc_db_error', __('Errore di database durante l\'iscrizione.', 'nexus-commerce') );
	}

	return array(
		'success'          => true,
		'subscriber_id'    => $wpdb->insert_id,
		'confirmation_token' => $confirmation_token,
		'message'          => esc_html__( 'Iscrizione completata con successo!', 'nexus-commerce' ),
	);
}

/**
 * Parse uniforme della risposta API da qualsiasi provider.
 *
 * @param array|WP_Error $response Risposta di wp_remote_post.
 * @param string $email Email del subscriptore.
 * @param array $settings Impostazioni.
 * @param string $provider Nome del provider.
 * @param string $list_id ID della lista.
 * @param string $hash Hash dell'email.
 * @return WP_Error|array
 */
function nxc_newsletter_parse_api_response( $response, string $email, array $settings, string $provider, string $list_id, string $hash ): WP_Error|array {
	if ( is_wp_error( $response ) ) {
		return new WP_Error(
			'nxc_api_error',
			sprintf(
				/* translators: 1: provider name, 2: error message. */
				__( 'Errore di connessione con %1$s: %2$s', 'nexus-commerce' ),
				$provider,
				$response->get_error_message()
			)
		);
	}

	$status_code = intval( wp_remote_retrieve_response_code( $response ) );

	if ( $status_code < 200 || $status_code >= 300 ) {
		$body = wp_remote_retrieve_body( $response );
		return new WP_Error(
			'nxc_api_status',
			sprintf(
				/* translators: 1: provider name, 2: HTTP status code */
				__( '%1$s ha risposto con codice %2$d.', 'nexus-commerce' ),
				$provider,
				$status_code
			)
		);
	}

	// Salva localmente anche dopo successo API esterna.
	global $wpdb;
	$table_name = $wpdb->prefix . NXC_NEWSLETTER_TABLE;
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '0.0.0.0';

	$existing = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$table_name} WHERE email = %s AND provider = %s AND mailing_list_id = %s",
			sanitize_email( $email ),
			$provider,
			$list_id
		)
	);

	if ( ! $existing ) {
		$wpdb->insert(
			$table_name,
			array(
				'email'              => sanitize_email( $email ),
				'subscriber_hash'    => $hash,
				'status'             => 'subscribed',
				'mailing_list_id'    => $list_id,
				'provider'           => $provider,
				'submission_ip_hash' => hash( 'sha256', sanitize_text_field( $ip ) ),
				'consent_marketing'  => 1,
				'submitted_at'       => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);
	}

	$api_body = json_decode( wp_remote_retrieve_body( $response ), true );

	return array(
		'success' => true,
		'provider' => $provider,
		'api_response' => $api_body,
		'message' => sprintf(
			/* translators: %s: provider name */
			__( 'Iscrizione completata con %s!', 'nexus-commerce' ),
			$provider
		),
	);
}

/* ================================================================ */
/*  4.  MAIN SUBSCRIBE DISPATCHER                                   */
/* ================================================================ */

/**
 *processa l'iscrizione basata sul provider configurato.
 *
 * @param string $email Email del subscriptore.
 * @return WP_Error|array
 */
function nxc_process_newsletter_subscription( string $email ): WP_Error|array {
	$settings = nxc_get_newsletter_settings();
	$provider = sanitize_text_field( $settings['active_provider'] ?? 'local' );

	switch ( $provider ) {
		case 'mailchimp':
			return nxc_mailchimp_subscribe( $email, $settings );
		case 'brevo':
			return nxc_brevo_subscribe( $email, $settings );
		case 'webhook':
			return nxc_webhook_subscribe( $email, $settings );
		case 'local':
		default:
			return nxc_local_subscribe( $email, $settings );
	}
}

/* ================================================================ */
/*  5.  CONSENT LOGGING — Registro Consenso Marketing               */
/* ================================================================ */

/**
 * Registra automaticamente il consenso marketing nella tabella nxc_consent_logs.
 *
 * @param string $email Email del subscriptore.
 * @return bool True se il consenso è stato registrato, false altrimenti.
 */
function nxc_log_newsletter_consent( string $email ): bool {
	global $wpdb;

	$table = $wpdb->prefix . 'nxc_consent_logs';
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '0.0.0.0';

	$consent_id   = wp_generate_uuid4();
	$timestamp    = current_time( 'mysql' );
	$ip_hash      = hash( 'sha256', sanitize_text_field( $ip ) );
	$user_agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

	$categories = wp_json_encode(
		array(
			'necessary' => true,
			'analytics' => false,
			'marketing' => true,
		),
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	);

	$result = $wpdb->insert(
		$table,
		array(
			'consent_id'       => $consent_id,
			'timestamp'        => $timestamp,
			'policy_version'   => '1.0',
			'consent_categories' => $categories,
			'ip_hash'          => $ip_hash,
			'user_agent'       => $user_agent,
		),
		array( '%s', '%s', '%s', '%s', '%s', '%s' )
	);

	if ( false !== $result ) {
		// Registra anche il riferimento alla fonte newsletter.
		nxc_newsletter_ensure_consent_sources_table();

		$wpdb->insert(
			$wpdb->prefix . 'nxc_consent_sources',
			array(
				'consent_id'    => $consent_id,
				'source_name'   => NXC_NEWSLETTER_CONSENT_SOURCE,
				'source_detail' => wp_json_encode( array( 'email' => sanitize_email( $email ) ), JSON_UNESCAPED_SLASHES ),
				'email'         => sanitize_email( $email ),
			),
			array( '%s', '%s', '%s', '%s' )
		);

		return true;
	}

	return false;
}

/**
 * Crea la tabella delle fonti consenso (nxc_consent_sources) se assente.
 *
 * dbDelta è costoso (query su information_schema): viene eseguito una sola
 * volta per richiesta e solo se la tabella non esiste. La tabella viene già
 * creata in fase di attivazione del tema da nxc_newsletter_create_table();
 * questo helper copre il lazy-creation sui siti aggiornati senza riattivare.
 *
 * @return void
 */
function nxc_newsletter_ensure_consent_sources_table(): void {
	global $wpdb;

	static $checked = false;
	if ( $checked ) {
		return;
	}
	$checked = true;

	$source_table = $wpdb->prefix . 'nxc_consent_sources';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $source_table ) );
	if ( $exists ) {
		return;
	}

	nxc_newsletter_create_consent_sources_table();
}

/**
 * DDL della tabella nxc_consent_sources (dbDelta).
 *
 * @return void
 */
function nxc_newsletter_create_consent_sources_table(): void {
	global $wpdb;

	$source_table = $wpdb->prefix . 'nxc_consent_sources';
	$charset      = $wpdb->get_charset_collate();

	$source_sql = "CREATE TABLE IF NOT EXISTS {$source_table} (
		id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
		consent_id CHAR(36) NOT NULL,
		source_name VARCHAR(64) NOT NULL DEFAULT '" . esc_sql( NXC_NEWSLETTER_CONSENT_SOURCE ) . "',
		source_detail TEXT NULL,
		email VARCHAR(254) DEFAULT '',
		created_at DATETIME DEFAULT CURRENT_TIMESTAMP
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $source_sql );
}

/* ================================================================ */
/*  6.  SHORTCODE — [nxc_newsletter_form]                           */
/* ================================================================ */

/**
 * Renderizza il modulo newsletter tramite shortcode.
 *
 * @param array $atts Attributi shortcode.
 * @param string|null $content Contenuto (opzionale).
 * @return string
 */
function nxc_newsletter_form_shortcode( array $atts = array(), $content = null ): string {
	$settings = nxc_get_newsletter_settings();

	$atts = wp_parse_args( $atts, array(
		'success_message' => '',
		'error_message'   => '',
		'button_text'     => '',
	) );

	// NB: niente esc_html qui — il messaggio di successo può contenere HTML
	// volutamente consentito (wp_kses in output); doppio escaping romperebbe
	// i caratteri speciali.
	$success_msg = $atts['success_message'] ?: __( 'Grazie! Iscrizione completata con successo.', 'nexus-commerce' );
	$error_msg   = $atts['error_message'] ?: __( 'Si è verificato un errore. Riprova.', 'nexus-commerce' );
	$button_text = $atts['button_text'] ?: __( 'Iscriviti', 'nexus-commerce' );
	$nonce_url   = esc_url( rest_url( 'nxc/v1/newsletter' ) );

	// Privacy page URL per il link nella checkbox.
	$privacy_page_id = get_option( 'page_for_privacy', 0 );
	$privacy_url     = $privacy_page_id ? get_permalink( $privacy_page_id ) : '';

	// Renderizza il testo del consenso con il link alla privacy.
	$consent_label_raw = $settings['consent_text'];
	if ( false !== strpos( $consent_label_raw, '%s' ) ) {
		// Se il testo contiene il placeholder %s, sostituisce con l'URL
		// (str_replace, non sprintf: il testo salvato può contenere '%').
		$consent_label = str_replace( '%s', esc_url( $privacy_url ), $consent_label_raw );
	} else {
		// Altrimenti aggiunge il link alla privacy.
		$consent_label = sprintf(
			'%s (<a href="%s">Privacy Policy</a>)',
			$consent_label_raw,
			esc_url( $privacy_url )
		);
	}

	ob_start();
	?>
<!-- Nexus Commerce Newsletter Form -->
<div class="nxc-newsletter-form" data-nxc-newsletter-form data-provider="<?php echo esc_attr( $settings['active_provider'] ); ?>">

	<?php
	// Messaggio di successo.
	?>
	<div class="nxc-newsletter-success" id="nxc-newsletter-success" style="display:none;">
		<?php echo wp_kses( $success_msg, array( 'a' => array( 'href' => array() ) ) ); ?>
	</div>

	<?php
	// Messaggio di errore.
	?>
	<div class="nxc-newsletter-error" id="nxc-newsletter-error" style="display:none;">
		<?php echo esc_html( $error_msg ); ?>
	</div>

	<form
		class="nxc-newsletter-form__inner"
		id="nxc-newsletter-form-inner"
		method="post"
		novalidate
		data-ajax-url="<?php echo $nonce_url; ?>"
	 autocomplete="off"
	>
		<div class="nxc-newsletter-form__fields">

			<label class="nxc-newsletter-label" for="nxc-newsletter-email">
				<span class="nxc-sr-only"><?php esc_html_e( 'Indirizzo email', 'nexus-commerce' ); ?></span>
				<input
					type="email"
					id="nxc-newsletter-email"
					name="nxc_newsletter_email"
					class="nxc-newsletter-input"
					required
					placeholder="<?php esc_attr_e( 'La tua email', 'nexus-commerce' ); ?>"
					aria-required="true"
					autocomplete="email"
				/>
			</label>

			<!-- Honeypot anti-spam (campo nascosto visibile solo ai bot) -->
			<div class="nxc-honeypot" aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;opacity:0;">
				<input
					type="text"
					name="nxc_newsletter_hp"
					id="nxc-newsletter-hp"
					tabindex="-1"
					autocomplete="new-password"
					aria-label="Anti-spam honeypot"
				/>
			</div>

		</div>

		<!-- Checkbox consenso marketing NON pre-spuntata -->
		<div class="nxc-newsletter-consent">
			<label class="nxc-newsletter-consent-label" for="nxc-newsletter-consent">
				<input
					type="checkbox"
					id="nxc-newsletter-consent"
					name="nxc_newsletter_consent"
					value="1"
					required
					aria-required="true"
				/>
				<span class="nxc-newsletter-consent-text"><?php echo wp_kses( $consent_label, array( 'a' => array( 'href' => array(), 'class' => array() ) ) ); ?></span>
			</label>
		</div>

		<button
			type="submit"
			class="nxc-newsletter-btn nxc-newsletter-btn--primary"
			id="nxc-newsletter-submit"
			data-submitting="<?php esc_attr_e( 'Iscrizione in corso...', 'nexus-commerce' ); ?>"
		>
			<span class="nxc-newsletter-btn__text"><?php echo esc_html( $button_text ); ?></span>
			<span class="nxc-newsletter-btn__loading" style="display:none;"><?php esc_html_e( '...', 'nexus-commerce' ); ?></span>
		</button>

		<input type="hidden" name="nxc_newsletter_source" value="shortcode" />

	</form>

</div>
<!-- End Nexus Commerce Newsletter Form -->
	<?php

	return ob_get_clean();
}
add_shortcode( 'nxc_newsletter_form', 'nxc_newsletter_form_shortcode' );

/* ================================================================ */
/*  7.  WOOCOMMERCE CHECKOUT CHECKBOX                               */
/* ================================================================ */

/**
 * Aggiunge la checkbox newsletter opzionale al checkout WooCommerce.
 */
function nxc_checkout_newsletter_checkbox(): void {
	$settings = nxc_get_newsletter_settings();

	$privacy_page_id = get_option( 'page_for_privacy', 0 );
	$privacy_url     = $privacy_page_id ? get_permalink( $privacy_page_id ) : '';

	$consent_label_raw = $settings['consent_text'];
	if ( false !== strpos( $consent_label_raw, '%s' ) ) {
		// str_replace, non sprintf: il testo salvato può contenere '%'.
		$consent_label = str_replace( '%s', esc_url( $privacy_url ), $consent_label_raw );
	} else {
		$consent_label = sprintf(
			'%s (<a href="%s">Privacy Policy</a>)',
			$consent_label_raw,
			esc_url( $privacy_url )
		);
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- solo stato visuale della checkbox, il consenso viene riverificato in nxc_handle_checkout_newsletter().
	$checked = ! empty( $_POST['nxc_newsletter_checkout_consent'] ) ? 'checked' : '';
	?>
	<div class="woocommerce-py-fields nxc-checkout-newsletter">
		<div class="form-row nxc-newsletter-checkout-row">
			<label class="nxc-newsletter-consent-label" for="nxc-newsletter-checkout-consent">
				<input
					type="checkbox"
					id="nxc-newsletter-checkout-consent"
					name="nxc_newsletter_checkout_consent"
					value="1"
					<?php echo esc_attr( $checked ); ?>
				/>
				<span class="nxc-newsletter-consent-text"><?php echo wp_kses( $consent_label, array( 'a' => array( 'href' => array(), 'class' => array() ) ) ); ?></span>
			</label>
		</div>
	</div>
	<?php
}
add_action( 'woocommerce_checkout_before_order_review', 'nxc_checkout_newsletter_checkbox', 15 );

/**
 * Iscrive il cliente che ha spuntato la checkbox al checkout WooCommerce
 * alla newsletter esterna (provider attivo).
 *
 * Gli errori del provider non bloccano mai il checkout.
 *
 * @param int      $order_id    ID dell'ordine creato.
 * @param array    $posted_data Dati del checkout.
 * @param WC_Order $order       Istanza dell'ordine.
 */
function nxc_handle_checkout_newsletter( int $order_id, array $posted_data, $order ): void {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- confrontato solo con truthy/falsy.
	if ( empty( $posted_data['nxc_newsletter_checkout_consent'] ) ) {
		return;
	}

	if ( ! $order instanceof WC_Order ) {
		return;
	}

	$email = $order->get_billing_email();
	if ( ! $email || ! is_email( $email ) ) {
		return;
	}

	$result = nxc_process_newsletter_subscription( $email );

	// Già iscritto o iscrizione riuscita: registra il consenso marketing.
	if ( ! is_wp_error( $result ) || 'nxc_already_subscribed' === $result->get_error_code() ) {
		nxc_log_newsletter_consent( $email );
	}

	// Gli altri errori (API esterna, DB) vengono ignorati: il checkout
	// non deve fallire per la newsletter.
}
add_action( 'woocommerce_checkout_order_processed', 'nxc_handle_checkout_newsletter', 10, 3 );

/* ================================================================ */
/*  8.  REST API — POST /wp-json/nxc/v1/newsletter                */
/* ================================================================ */

/**
 * Registra l'endpoint REST API per la newsletter.
 */
function nxc_register_newsletter_rest_routes(): void {
	register_rest_route(
		'nxc/v1',
		'/newsletter',
		array(
			'methods'             => 'POST',
			'callback'            => 'nxc_handle_newsletter_rest',
			'permission_callback' => '__return_true', // Accessibile a tutti, ma protetto da nonce + validazione.
			'args'              => array(
				'email'               => array(
					'required'          => true,
					'type'              => 'string',
					'validate_callback' => function( $param ) {
						return is_email( sanitize_email( $param ) );
					},
					'sanitize_callback' => 'sanitize_email',
				),
				'nxc_newsletter_consent' => array(
					'required'          => true,
					// Il JS invia la stringa "1" dal FormData: la normalizziamo
					// a booleano in modo esplicito (niente 'type' implicito).
					'sanitize_callback' => static function ( $value ) {
						return wp_validate_boolean( $value );
					},
				),
				'nxc_newsletter_hp'     => array(
					'required'      => false,
					'type'          => 'string',
				),
				'nxc_newsletter_source' => array(
					'required'  => false,
					'type'    => 'string',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'nxc_register_newsletter_rest_routes' );

/**
 * Gestisce la richiesta REST di iscrizione alla newsletter.
 *
 * @param WP_REST_Request $request Richiesta REST.
 * @return WP_REST_Response
 */
function nxc_handle_newsletter_rest( $request ): WP_REST_Response {
	// Verifica nonce.
	$nonce = $request->get_header( 'x-wp-nonce' );
	if ( ! $nonce || ! wp_verify_nonce( sanitize_text_field( $nonce ), 'wp_rest' ) ) {
		return new WP_REST_Response(
			array( 'success' => false, 'message' => __( 'Nonce non valido.', 'nexus-commerce' ) ),
			403
		);
	}

	$email = sanitize_email( $request->get_param( 'email' ) );
	if ( ! is_email( $email ) ) {
		return new WP_REST_Response(
			array( 'success' => false, 'message' => __( 'Indirizzo email non valido.', 'nexus-commerce' ) ),
			400
		);
	}

	// Verifica consenso marketing (obbligatorio).
	$consent = (bool) $request->get_param( 'nxc_newsletter_consent' );
	if ( ! $consent ) {
		return new WP_REST_Response(
			array( 'success' => false, 'message' => __( 'Devi acconsentire all\'iscrizione per continuare.', 'nexus-commerce' ) ),
			400
		);
	}

	// Honeypot anti-spam: se il campo nascosto è compilato, è un bot.
	$hp_value = sanitize_text_field( $request->get_param( 'nxc_newsletter_hp' ) ?? '' );
	if ( ! empty( $hp_value ) ) {
		// Risposta silenziosa: non rivelare che si tratta di protezione anti-spam.
		return new WP_REST_Response(
			array( 'success' => true, 'message' => __( 'Grazie! Iscrizione completata.', 'nexus-commerce' ) ),
			200
		);
	}

	// Rate limiting per IP via transient (il transient viene impostato solo
	// dopo un'elaborazione riuscita: in caso di errore l'utente può riprovare).
	$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
	$rate_key = 'nxc_newsletter_rate_' . md5( $ip );

	if ( get_transient( $rate_key ) ) {
		return new WP_REST_Response(
			array( 'success' => false, 'message' => __( 'Hai già inviato una richiesta da questo indirizzo. Riprova tra un po\'.', 'nexus-commerce' ) ),
			429
		);
	}

	// Processa l'iscrizione.
	$result = nxc_process_newsletter_subscription( $email );

	if ( is_wp_error( $result ) ) {
		// Se già iscritto, considera come successo.
		if ( 'nxc_already_subscribed' === $result->get_error_code() ) {
			nxc_log_newsletter_consent( $email );
			set_transient( $rate_key, true, NXC_NEWSLETTER_RATE_LIMIT_SECONDS );
			return new WP_REST_Response(
				array( 'success' => true, 'message' => __( 'Questa email è già iscritta alla newsletter.', 'nexus-commerce' ) ),
				200
			);
		}

		// Errore di elaborazione: non bloccare l'utente, può riprovare.
		return new WP_REST_Response(
			array( 'success' => false, 'message' => $result->get_error_message() ),
			500
		);
	}

	// Iscrizione riuscita: da adesso scatta il rate limit.
	set_transient( $rate_key, true, NXC_NEWSLETTER_RATE_LIMIT_SECONDS );

	// Registra il consenso marketing.
	nxc_log_newsletter_consent( $email );

	return new WP_REST_Response(
		array(
			'success' => true,
			'message' => $result['message'] ?? __( 'Iscrizione completata con successo!', 'nexus-commerce' ),
		),
		200
	);
}

/* ================================================================ */
/*  9.  FRONTEND AJAX HANDLER (fallback via Ajax)                 */
/* ================================================================ */

/**
 * Gestisce la richiesta Ajax di iscrizione alla newsletter.
 */
function nxc_newsletter_ajax_handler(): void {
	if ( ! isset( $_POST['nxc_newsletter_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nxc_newsletter_nonce'] ) ), 'nxc_newsletter_action' )
	) {
		wp_send_json_error( array( 'message' => __( 'Nonce non valido.', 'nexus-commerce' ) ), 403 );
	}

	$email    = sanitize_email( $_POST['nxc_newsletter_email'] ?? '' );
	$consent  = isset( $_POST['nxc_newsletter_consent'] ) ? 1 : 0;
	$hp_value = sanitize_text_field( $_POST['nxc_newsletter_hp'] ?? '' );

	if ( ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'Indirizzo email non valido.', 'nexus-commerce' ) ) );
	}

	if ( ! $consent ) {
		wp_send_json_error( array( 'message' => __( 'Devi acconsentire all\'iscrizione.', 'nexus-commerce' ) ) );
	}

	// Honeypot check.
	if ( ! empty( $hp_value ) ) {
		wp_send_json_success( array( 'message' => __( 'Grazie!', 'nexus-commerce' ) ) );
	}

	// Rate limiting (il transient viene impostato solo dopo un'elaborazione
	// riuscita: in caso di errore l'utente può riprovare).
	$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
	$rate_key = 'nxc_newsletter_rate_' . md5( $ip );

	if ( get_transient( $rate_key ) ) {
		wp_send_json_error( array( 'message' => __( 'Troppe richieste. Riprova più tardi.', 'nexus-commerce' ) ) );
	}

	$result = nxc_process_newsletter_subscription( $email );

	if ( is_wp_error( $result ) ) {
		if ( 'nxc_already_subscribed' === $result->get_error_code() ) {
			nxc_log_newsletter_consent( $email );
			set_transient( $rate_key, true, NXC_NEWSLETTER_RATE_LIMIT_SECONDS );
			wp_send_json_success( array( 'message' => __( 'Email già iscritta.', 'nexus-commerce' ) ) );
		}

		// Errore di elaborazione: non bloccare l'utente, può riprovare.
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}

	// Iscrizione riuscita: da adesso scatta il rate limit.
	set_transient( $rate_key, true, NXC_NEWSLETTER_RATE_LIMIT_SECONDS );

	nxc_log_newsletter_consent( $email );
	wp_send_json_success(
		array( 'message' => $result['message'] ?? __( 'Iscrizione completata!', 'nexus-commerce' ) )
	);
}
add_action( 'wp_ajax_nxc_newsletter_subscribe', 'nxc_newsletter_ajax_handler' );
add_action( 'wp_ajax_nopriv_nxc_newsletter_subscribe', 'nxc_newsletter_ajax_handler' );

/* ================================================================ */
/*  10.  FRONTEND JS (Vanilla — Zero jQuery)                       */
/* ================================================================ */

/**
 * Inietta lo script JavaScript per il modulo newsletter.
 * Gestione AJAX, validazione, submission, UX.
 */
function nxc_enqueue_newsletter_assets(): void {
	wp_register_script(
		'nxc-newsletter-js',
		get_template_directory_uri() . '/assets/js/newsletter.js',
		array(),
		filemtime( get_template_directory() . '/assets/js/newsletter.js' ),
		true
	);

	wp_localize_script( 'nxc-newsletter-js', 'nxcNewsletterConfig', array(
		'ajaxUrl'  => esc_url( admin_url( 'admin-ajax.php' ) ),
		'restUrl'  => esc_url( rest_url( 'nxc/v1/newsletter' ) ),
		'nonce'    => wp_create_nonce( 'nxc_newsletter_action' ),
		'restNonce' => wp_create_nonce( 'wp_rest' ),
	) );

	wp_enqueue_script( 'nxc-newsletter-js' );
}
add_action( 'wp_enqueue_scripts', 'nxc_enqueue_newsletter_assets', 15 );

/* ================================================================ */
/*  11.  ADMIN PAGE — Newsletter Settings                          */
/* ================================================================ */

/**
 * Registra la pagina admin di configurazione newsletter.
 */
function nxc_register_newsletter_admin_page(): void {
	add_submenu_page(
		'nexus-commerce',
		esc_html__( 'Newsletter Settings', 'nexus-commerce' ),
		esc_html__( 'Newsletter', 'nexus-commerce' ),
		'manage_options',
		'nxc-newsletter',
		'nxc_render_newsletter_admin_page'
	);
}
add_action( 'admin_menu', 'nxc_register_newsletter_admin_page' );

/**
 * Renderizza la pagina admin delle impostazioni newsletter.
 */
function nxc_render_newsletter_admin_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ) );
    }

    $settings = nxc_get_newsletter_settings();
    $providers = array(
        'local'    => __( 'Locale (database interno)', 'nexus-commerce' ),
        'mailchimp' => 'Mailchimp',
        'brevo'    => 'Brevo (ex Sendinblue)',
        'webhook'  => __( 'Webhook generico', 'nexus-commerce' ),
    );
    ?>
    <div class="wrap nxc-admin-wrap nxc-newsletter-wrap">
        <h1><?php echo esc_html__( 'Configurazione Newsletter', 'nexus-commerce' ); ?></h1>
        <p class="nxc-page-subtitle">
            <?php esc_html_e( 'Scegli il provider per la gestione degli iscritti, inserisci le credenziali di accesso (API Key / Audience ID / Webhook URL) e salva le impostazioni. Gli iscritti verranno sincronizzati con il provider selezionato al momento della sottoscrizione dal modulo frontend.', 'nexus-commerce' ); ?>
        </p>

        <h2><?php esc_html_e( 'Provider & Configurazione', 'nexus-commerce' ); ?></h2>
        <p class="nxc-section-desc">
            <?php esc_html_e( 'Seleziona il provider principale per la gestione della newsletter. Le scelte disponibili sono: Locale (database interno al sito), Mailchimp (API v3), Brevo (ex Sendinblue, API v3) o Webhook generico (POST JSON a un URL personalizzato). Ogni provider richiede credenziali diverse per autenticarsi.', 'nexus-commerce' ); ?>
        </p>

        <form method="post" action="options.php">
            <?php
            settings_fields( 'nxc_newsletter_group' );
            do_settings_sections( 'nxc-newsletter' );
            submit_button( esc_html__( 'Salva Impostazioni Newsletter', 'nexus-commerce' ) );
            ?>
        </form>

        <h2><?php echo esc_html__( 'Stato Integrazioni', 'nexus-commerce' ); ?></h2>
        <p class="nxc-section-desc">
            <?php esc_html_e( 'Questa tabella mostra lo stato attivo/inattivo di ciascun provider e le relative configurazioni. Solo il provider attivo gestirà le iscrizioni dal modulo frontend. Per Mailchimp e Brevo, l\'API Key e il List/Audience ID devono essere entrambi compilati perché il provider sia considerato configurato.', 'nexus-commerce' ); ?>
        </p>
        <table class="widefat">
        <thead>
            <tr>
                <th><?php echo esc_html__( 'Provider', 'nexus-commerce' ); ?></th>
                <th><?php echo esc_html__( 'Stato', 'nexus-commerce' ); ?></th>
                <th><?php echo esc_html__( 'Dettagli', 'nexus-commerce' ); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ( $providers as $key => $label ): ?>
            <tr>
                <td><?php echo esc_html( $label ); ?></td>
                <td>
                    <?php echo ( $settings['active_provider'] === $key && nxc_newsletter_provider_configured( $key, $settings ) )
                        ? '<span class="nxc-status-badge nxc-status-active">' . esc_html__( 'Attivo', 'nexus-commerce' ) . '</span>'
                        : '<span class="nxc-status-badge nxc-status-inactive">' . esc_html__( 'Inattivo', 'nexus-commerce' ) . '</span>'; ?>
                </td>
                <td>
                    <?php
                    if ( $settings['active_provider'] === $key ) {
                        switch ( $key ) {
                            case 'mailchimp':
                                echo esc_html( $settings['list_id'] ?: '—' );
                                break;
                            case 'brevo':
                                echo esc_html( $settings['list_id'] ?: '—' );
                                break;
                            case 'webhook':
                                echo esc_html( $settings['webhook_url'] ?: '—' );
                                break;
                            case 'local':
                                global $wpdb;
                                $count = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}nxc_newsletter_subscribers" ) );
                                echo esc_html( sprintf( /* translators: %s: subscriber count. */ __( '%s iscritti', 'nexus-commerce' ), $count ) );
                                break;
                        }
                    }
                    ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php
}

/**
 * Verifica se un provider è correttamente configurato.
 *
 * @param string $provider Nome del provider.
 * @param array $settings Impostazioni.
 * @return bool
 */
function nxc_newsletter_provider_configured( string $provider, array $settings ): bool {
	switch ( $provider ) {
		case 'mailchimp':
			return ! empty( $settings['api_key'] ) && ! empty( $settings['list_id'] );
		case 'brevo':
			return ! empty( $settings['api_key'] );
		case 'webhook':
			return ! empty( $settings['webhook_url'] );
		case 'local':
			return true; // Il provider locale è sempre configurato.
		default:
			return false;
	}
}

/**
 * Registra le impostazioni della newsletter per la Settings API.
 */
function nxc_register_newsletter_settings(): void {
	register_setting(
		'nxc_newsletter_group',
		NXC_NEWSLETTER_OPTION,
		array(
			'type'              => 'array',
			'default'           => nxc_newsletter_get_defaults(),
			// Sanitizzazione centralizzata: la API key vuota mantiene la
			// chiave esistente (il campo password è volutamente non popolato).
			'sanitize_callback' => 'nxc_newsletter_sanitize_settings',
		)
	);

	add_settings_section( 'nxc_newsletter_main', '', '__return_empty_string', 'nxc-newsletter' );

	// Selezione provider.
	add_settings_field(
		'nxc_nl_provider',
		esc_html__( 'Provider Attivo', 'nexus-commerce' ),
		'nxc_newsletter_field_provider',
		'nxc-newsletter',
		'nxc_newsletter_main',
		array( 'options' => array( 'local' => __( 'Locale', 'nexus-commerce' ), 'mailchimp' => 'Mailchimp', 'brevo' => 'Brevo', 'webhook' => __( 'Webhook', 'nexus-commerce' ) ) )
	);

	// API Key.
	add_settings_field(
		'nxc_nl_api_key',
		esc_html__( 'API Key', 'nexus-commerce' ),
		'nxc_newsletter_field_password',
		'nxc-newsletter',
		'nxc_newsletter_main',
		array( 'id' => 'api_key', 'label' => __( 'Chiesta dal provider. Obbligatoria per Mailchimp e Brevo.', 'nexus-commerce' ) )
	);

	// List/Audience ID.
	add_settings_field(
		'nxc_nl_list_id',
		esc_html__( 'List / Audience ID', 'nexus-commerce' ),
		'nxc_newsletter_field_text',
		'nxc-newsletter',
		'nxc_newsletter_main',
		array( 'id' => 'list_id', 'label' => __( 'ID della lista o audience. Per Mailchimp, è la stringa prima del trattino nell\'API key (es. us22).' ) )
	);

	// Webhook URL.
	add_settings_field(
		'nxc_nl_webhook_url',
		esc_html__( 'Webhook URL', 'nexus-commerce' ),
		'nxc_newsletter_field_url',
		'nxc-newsletter',
		'nxc_newsletter_main',
		array( 'id' => 'webhook_url', 'label' => __( 'URL del webhook per il provider generico.', 'nexus-commerce' ) )
	);

	// Testo consenso.
	add_settings_field(
		'nxc_nl_consent_text',
		esc_html__( 'Testo Consenso Privacy', 'nexus-commerce' ),
		'nxc_newsletter_field_textarea',
		'nxc-newsletter',
		'nxc_newsletter_main',
		array( 'id' => 'consent_text', 'label' => __( 'Testo visualizzato nella checkbox del modulo. Usa %s come placeholder per il link alla Privacy Policy.', 'nexus-commerce' ) )
	);
}
add_action( 'admin_init', 'nxc_register_newsletter_settings' );

/* ================================================================ */
/*  12.  ADMIN FIELD RENDERERS                                      */
/* ================================================================ */

/**
 * Render del campo select per il provider.
 *
 * @param array $args Args con 'options'.
 */
function nxc_newsletter_field_provider( array $args ): void {
	$settings  = nxc_get_newsletter_settings();
	$options   = $args['options'];
	$selected  = esc_attr( $settings['active_provider'] ?? 'local' );
	?>
	<select name="<?php echo esc_attr( NXC_NEWSLETTER_OPTION ); ?>[active_provider]" class="regular-text">
		<?php foreach ( $options as $key => $label ): ?>
		<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $selected, $key ); ?>><?php echo esc_html( $label ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
}

/**
 * Render del campo text.
 *
 * @param array $args Args con 'id', 'label'.
 */
function nxc_newsletter_field_text( array $args ): void {
	$settings = nxc_get_newsletter_settings();
	$value    = esc_attr( $settings[ $args['id'] ] ?? '' );
	$label    = isset( $args['label'] ) ? $args['label'] : '';
	?>
	<input type="text" id="<?php echo esc_attr( $args['id'] ); ?>" name="<?php echo esc_attr( NXC_NEWSLETTER_OPTION ); ?>[<?php echo esc_attr( $args['id'] ); ?>]" value="<?php echo $value; ?>" class="regular-text" />
	<p class="description"><?php echo esc_html( $label ); ?></p>
	<?php
}

/**
 * Render del campo password (API Key).
 *
 * @param array $args Args con 'id', 'label'.
 */
function nxc_newsletter_field_password( array $args ): void {
	$settings = nxc_get_newsletter_settings();
	$label    = isset( $args['label'] ) ? $args['label'] : '';
	?>
	<input type="password" id="<?php echo esc_attr( $args['id'] ); ?>" name="<?php echo esc_attr( NXC_NEWSLETTER_OPTION ); ?>[<?php echo esc_attr( $args['id'] ); ?>]" value="" class="regular-text" placeholder="••••••••••••••••" />
	<p class="description"><?php echo esc_html( $label ); ?></p>
	<small style="color:gray;"><?php esc_html_e( 'Modifica solo se vuoi cambiare la chiave attuale. Lascia vuoto per mantenere la key esistente.', 'nexus-commerce' ); ?></small>
	<?php
}

/**
 * Render del campo URL.
 *
 * @param array $args Args con 'id', 'label'.
 */
function nxc_newsletter_field_url( array $args ): void {
	$settings = nxc_get_newsletter_settings();
	$value    = esc_url( $settings[ $args['id'] ] ?? '' );
	$label    = isset( $args['label'] ) ? $args['label'] : '';
	?>
	<input type="url" id="<?php echo esc_attr( $args['id'] ); ?>" name="<?php echo esc_attr( NXC_NEWSLETTER_OPTION ); ?>[<?php echo esc_attr( $args['id'] ); ?>]" value="<?php echo $value; ?>" class="regular-text" />
    <p class="description"><?php echo esc_html( $label ); ?></p>
    <?php
}

/**
 * Render del campo textarea.
 *
 * @param array $args Args con 'id', 'label'.
 */
function nxc_newsletter_field_textarea( array $args ): void {
	$settings = nxc_get_newsletter_settings();
	$value    = isset( $settings[ $args['id'] ] ) ? $settings[ $args['id'] ] : '';
	$label    = isset( $args['label'] ) ? $args['label'] : '';
	?>
	<textarea
		id="<?php echo esc_attr( $args['id'] ); ?>"
		name="<?php echo esc_attr( NXC_NEWSLETTER_OPTION ); ?>[<?php echo esc_attr( $args['id'] ); ?>]"
		class="large-text code"
		rows="4"
	><?php echo esc_textarea( $value ); ?></textarea>
	<p class="description"><?php echo esc_html( $label ); ?></p>
	<?php
}

/* ================================================================ */
/*  13.  ADMIN: AJAX SAVE (legacy via admin-ajax)                 */
/* ================================================================ */

/**
 * Handler legacy di salvataggio impostazioni newsletter via Ajax.
 *
 * Usa la stessa sanitizzazione centralizzata della Settings API
 * (nxc_newsletter_sanitize_settings): la API key vuota mantiene quella
 * esistente invece di sovrascriverla con una stringa vuota.
 */
function nxc_newsletter_admin_ajax_save(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ), '', 403 );
	}

	check_admin_referer( 'nxc_newsletter_save_nonce' );

	update_option( NXC_NEWSLETTER_OPTION, nxc_newsletter_sanitize_settings( $_POST ) );
	wp_send_json_success( array( 'message' => esc_html__( 'Impostazioni salvate.', 'nexus-commerce' ) ) );
}
add_action( 'wp_ajax_nxc_newsletter_admin_save', 'nxc_newsletter_admin_ajax_save' );

/* ================================================================ */
/*  14.  REGISTER FOR THEME ACTIVATION                             */
/* ================================================================ */

/**
 * Crea la tabella degli iscritti all'attivazione del tema.
 *
 * Le impostazioni sono registrate dalla Settings API su admin_init
 * (nxc_register_newsletter_settings): non serve rifarlo qui.
 */
function nxc_newsletter_theme_activation(): void {
	nxc_newsletter_register_table();
}
add_action( 'after_switch_theme', 'nxc_newsletter_theme_activation' );
