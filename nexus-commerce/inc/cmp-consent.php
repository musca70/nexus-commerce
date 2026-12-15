<?php
/**
 * Nexus Commerce Consent Management Platform (CMP) — Native GDPR + Google Consent Mode v2
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * ---------------------------------------------------------------
 * 1. Optione DB + Database Table
 * ---------------------------------------------------------------
 */

/** Nome tabella custom per il registro consensi (senza prefisso: unire a $wpdb->prefix). */
define( 'NXC_CONSENT_TABLE', 'nxc_consent_logs' );

/** Nome option per il banner e i testi. */
define( 'NXC_CONSENT_OPTION', 'nxc_consent_settings' );

/** Versione attuale della policy. */
define( 'NXC_CONSENT_POLICY_VERSION', '1.0' );

/** Cookie name e durata (giorni). */
define( 'NXC_CONSENT_COOKIE_NAME', 'nxc_consent' );
define( 'NXC_CONSENT_COOKIE_DAYS', 365 );

/**
 * Crea la tabella del database per il registro consensi.
 * Chiamata da activate_theme o dalla prima richiesta.
 */
function nxc_create_consent_table(): void {
	global $wpdb;

	$table = $wpdb->prefix . NXC_CONSENT_TABLE;
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE IF NOT EXISTS {$table} (
		id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
		consent_id CHAR(36) NOT NULL COMMENT 'UUID v4',
		timestamp DATETIME NOT NULL,
		policy_version VARCHAR(16) NOT NULL DEFAULT '" . esc_sql( NXC_CONSENT_POLICY_VERSION ) . "',
		consent_categories TEXT NOT NULL COMMENT 'JSON encoded array of accepted categories',
		ip_hash VARCHAR(64) NOT NULL COMMENT 'SHA-256 hash of the IP',
		user_agent VARCHAR(255) DEFAULT '',
		created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
		updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		UNIQUE KEY consent_id (consent_id),
		KEY idx_timestamp (timestamp),
		KEY idx_ip_hash (ip_hash)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
}

/** Registra la tabella al cambio del tema. */
function nxc_register_consent_table(): void {
	nxc_create_consent_table();
}

// NB: register_activation_hook() non firing nei temi (solo plugin): la tabella
// viene creata al cambio del tema e, in modo lazy, al primo caricamento admin.
add_action( 'after_switch_theme', 'nxc_register_consent_table' );

/**
 * Creazione lazy della tabella del registro consensi.
 */
function nxc_maybe_create_consent_table(): void {
	if ( get_option( 'nxc_consent_table_created' ) ) {
		return;
	}

	nxc_create_consent_table();
	update_option( 'nxc_consent_table_created', 1 );
}
add_action( 'admin_init', 'nxc_maybe_create_consent_table' );

/**
 * ---------------------------------------------------------------
 * 2. Optione Banner (Admin + Frontend)
 * ---------------------------------------------------------------
 */

/** Default option per il banner CMP. */
function nxc_cmp_get_defaults(): array {
	return array(
		'title'       => 'Gestisci i cookie',
		'description' => 'Questo sito utilizza cookie tecnici necessari e cookie di terze parti per analisi e marketing. I cookie tecnici sono indispensabili per il funzionamento del sito. I cookie di terze parti servono a personalizzare la pubblicità e ad analizzare il traffico. Accettando, ci aiuti a migliorare la tua esperienza.',
		'btn_accept'  => 'Accetta tutti',
		'btn_reject'  => 'Rifiuta non necessari',
		'btn_customize' => 'Personalizza',
		'btn_close'   => 'Chiudi',
		'btn_open'    => 'Gestisci cookie',
		'link_privacy'  => '/privacy',
		'position'    => 'bottom',  // bottom | top | floating
		'theme'       => 'light',   // light | dark
		// Versione policy consenso: editabile dall'admin (tab GDPR). Il default
		// coincide con la costante usata come DEFAULT della colonna nel DB.
		'policy_version' => NXC_CONSENT_POLICY_VERSION,
	);
}

/** Recupera le impostazioni del banner (con default). */
function nxc_cmp_get_settings(): array {
	$saved = get_option( NXC_CONSENT_OPTION, array() );
	$defaults = nxc_cmp_get_defaults();

	// Merge con array_replace_recursive per preservare le key non settate.
	return array_replace_recursive( $defaults, $saved );
}

/**
 * Restituisce la versione della policy consenso attiva.
 *
 * Priorità: valore salvato nell'option (editabile dall'admin nella tab GDPR);
 * fallback: costante NXC_CONSENT_POLICY_VERSION. Una stringa vuota salvata
 * per errore ricade comunque sulla costante (il registro consensi non deve
 * mai registrare versioni vuote).
 *
 * @return string
 */
function nxc_cmp_get_policy_version(): string {
	$settings = nxc_cmp_get_settings();
	$version  = isset( $settings['policy_version'] ) ? trim( (string) $settings['policy_version'] ) : '';

	return '' !== $version ? $version : NXC_CONSENT_POLICY_VERSION;
}

/**
 * Legge e valida il cookie del consenso.
 *
 * Il valore è salvato URL-encoded (il JSON non è un cookie-octet valido per
 * RFC 6265) e non httponly (il JS deve poterlo leggere): va quindi ridecodato
 * prima del json_decode.
 *
 * @return array|null Dati consenso oppure null se assente/non valido.
 */
function nxc_cmp_get_cookie_consent(): ?array {
	if ( ! isset( $_COOKIE[ NXC_CONSENT_COOKIE_NAME ] ) ) {
		return null;
	}

	$raw  = rawurldecode( wp_unslash( $_COOKIE[ NXC_CONSENT_COOKIE_NAME ] ) );
	$json = json_decode( $raw, true );

	if ( is_array( $json ) && ! empty( $json['categories'] ) && ! empty( $json['timestamp'] ) ) {
		return $json;
	}

	return null;
}

/**
 * Verifica se il consenso completo (analytics + marketing) è già stato espresso.
 *
 * @return bool
 */
function nxc_cmp_has_full_consent(): bool {
	$consent = nxc_cmp_get_cookie_consent();

	return is_array( $consent )
		&& isset( $consent['categories']['analytics'], $consent['categories']['marketing'] )
		&& true === $consent['categories']['analytics']
		&& true === $consent['categories']['marketing'];
}

/** Sanitizza e salva le impostazioni del banner (via Ajax admin). */
function nxc_cmp_save_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		// Terzo argomento = code HTTP: wp_die( $msg, 403 ) passava 403 come
		// $title e rispondeva con HTTP 200.
		wp_die( '-1', '', 403 );
	}

	check_admin_referer( 'nxc_cmp_save_nonce' );

	$title       = sanitize_text_field( isset( $_POST['title'] ) ? $_POST['title'] : '' );
	$description = sanitize_textarea_field( isset( $_POST['description'] ) ? $_POST['description'] : '' );
	$btn_accept  = sanitize_text_field( isset( $_POST['btn_accept'] ) ? $_POST['btn_accept'] : '' );
	$btn_reject  = sanitize_text_field( isset( $_POST['btn_reject'] ) ? $_POST['btn_reject'] : '' );
	$btn_customize = sanitize_text_field( isset( $_POST['btn_customize'] ) ? $_POST['btn_customize'] : '' );
	$btn_close   = sanitize_text_field( isset( $_POST['btn_close'] ) ? $_POST['btn_close'] : '' );
	$btn_open    = sanitize_text_field( isset( $_POST['btn_open'] ) ? $_POST['btn_open'] : '' );
	$link_privacy = esc_url_raw( isset( $_POST['link_privacy'] ) ? $_POST['link_privacy'] : '' );
	$position    = isset( $_POST['position'] ) && in_array( $_POST['position'], array( 'bottom', 'top', 'floating' ), true )
		? sanitize_text_field( wp_unslash( $_POST['position'] ) )
		: 'bottom';
	$theme       = isset( $_POST['theme'] ) && in_array( $_POST['theme'], array( 'light', 'dark' ), true )
		? sanitize_text_field( wp_unslash( $_POST['theme'] ) )
		: 'light';

	// Merge sull'option esistente: il form AJAX invia solo i campi banner,
	// ma nell'option convivono chiavi gestite altrove (es. policy_version
	// della tab GDPR): sovrascrivere l'array intero le cancellerebbe.
	$settings = array_merge(
		(array) get_option( NXC_CONSENT_OPTION, array() ),
		array(
			'title'       => $title,
			'description' => $description,
			'btn_accept'  => $btn_accept,
			'btn_reject'  => $btn_reject,
			'btn_customize' => $btn_customize,
			'btn_close'   => $btn_close,
			'btn_open'    => $btn_open,
			'link_privacy'  => $link_privacy,
			'position'    => $position,
			'theme'       => $theme,
		)
	);

	update_option( NXC_CONSENT_OPTION, $settings );
	wp_send_json_success( array( 'message' => 'Impostazioni salvate.' ) );
}

add_action( 'wp_ajax_nxc_cmp_save_settings', 'nxc_cmp_save_settings' );

/**
 * ---------------------------------------------------------------
 * 3. Iniezione Script Inlineo Sincrono in wp_head (priorità 1)
 * ---------------------------------------------------------------
 */

/**
 * Inietta lo script inline sincrono in wp_head con priorità 1.
 * - Inizializza window.dataLayer e definisce uno stub gtag() se il tag non è
 *   ancora caricato (senza stub, gtag() lancerebbe ReferenceError e lo script
 *   morirebbe prima di applicare il consenso).
 * - Imposta il default 'denied' per tutte le categorie (Consent Mode v2).
 * - Se il cookie nxc_consent esiste, chiama gtag('consent', 'update', ...)
 *   con i valori salvati per evitare il flicker.
 * - Espone window.nxcConsentData e l'evento nxc:consentReady.
 *
 * @see https://developers.google.com/analytics/devguides/collection/ga4/consent
 */
function nxc_inject_consent_script(): void {
	$consent = nxc_cmp_get_cookie_consent();

	// JSON per il JS: le costanti HEX evitano sequenze insidiose (es. </script>).
	$consent_json = $consent
		? wp_json_encode( $consent, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT )
		: 'null';

	?>
<!-- Nexus Commerce CMP — Google Consent Mode v2 Sync Script -->
<script>
(function() {
	"use strict";

	// 1. Inizializza dataLayer e gtag (stub se il tag non è ancora caricato).
	window.dataLayer = window.dataLayer || [];
	if (typeof window.gtag !== 'function') {
		window.gtag = function() { window.dataLayer.push(arguments); };
	}

	// 2. Default: tutto negato.
	window.gtag('consent', 'default', {
		ad_storage: 'denied',
		ad_user_data: 'denied',
		ad_personalization: 'denied',
		analytics_storage: 'denied',
		wait_for_update: 500
	});

	// 3. Se un cookie nxc_consent già esiste, applica subito i valori salvati.
	var saved = <?php echo $consent_json; ?>;

	if (saved && saved.categories) {
		var update = {};
		if (saved.categories.marketing) {
			update.ad_storage = 'granted';
			update.ad_user_data = 'granted';
			update.ad_personalization = 'granted';
		}
		if (saved.categories.analytics) {
			update.analytics_storage = 'granted';
		}
		if (Object.keys(update).length > 0) {
			window.gtag('consent', 'update', update);
		}
	}

	// 4. Flag + evento custom per gli altri moduli.
	//    NB: cmp-consent.js è caricato DOPO questo inline in wp_head, quindi
	//    il suo listener su nxc:consentReady arriva troppo tardi: espone
	//    anche il flag window.nxcConsentData per il check in init().
	window.nxcConsentData = { ready: true, consentCookie: saved || null };

	document.dispatchEvent(new CustomEvent('nxc:consentReady', {
		detail: { consentCookie: saved }
	}));
})();
</script>
<!-- End Nexus Commerce CMP Script -->
	<?php
}

add_action( 'wp_head', 'nxc_inject_consent_script', 1 );

/**
 * ---------------------------------------------------------------
 * 4. Banner HTML (render lato server, nascosto di default)
 * ---------------------------------------------------------------
 */

/**
 * Renderizza il banner del CMP nel footer.
 * Viene stampato da wp_footer con priorità 20, dopo l'iniezione dello script in wp_head.
 */
function nxc_render_consent_banner(): void {
	// Con consenso completo il banner (e il trigger float) non serve: non renderizzarlo.
	if ( nxc_cmp_has_full_consent() ) {
		return;
	}

	$settings = nxc_cmp_get_settings();

	// Attributi aria-Label per accessibilità.
	$title_escaped   = esc_html( $settings['title'] );
	$desc_escaped    = esc_html( $settings['description'] );
	$btn_accept_     = esc_html( $settings['btn_accept'] );
	$btn_reject_     = esc_html( $settings['btn_reject'] );
	$btn_custom_     = esc_html( $settings['btn_customize'] );
	$btn_close_      = esc_html( $settings['btn_close'] );
	$btn_open_esc    = esc_html( $settings['btn_open'] );
	$privacy_link    = esc_url( $settings['link_privacy'] );
	$position_esc    = esc_attr( $settings['position'] );
	$theme_esc       = esc_attr( $settings['theme'] );

	// URL Ajax per il salvataggio.
	$ajax_url = esc_url( admin_url( 'admin-ajax.php' ) );

	?>
<!-- Nexus Commerce CMP — Cookie Consent Banner -->
<div
	class="nxc-cmp-banner nxc-cmp-banner--<?php echo $position_esc; ?> nxc-cmp-banner--<?php echo $theme_esc; ?>"
	role="dialog"
	aria-modal="true"
	aria-labelledby="nxc-cmp-title"
	aria-describedby="nxc-cmp-desc"
	tabindex="-1"
	id="nxc-cmp-dialog"
	style="display:none;"
	data-ajax-url="<?php echo $ajax_url; ?>"
	data-privacy-link="<?php echo $privacy_link; ?>"
>
	<div class="nxc-cmp-banner__content">

		<!-- Chiusura rapida -->
		<button
			class="nxc-cmp-close"
			aria-label="<?php echo $btn_close_; ?>"
			data-action="close"
		><?php echo $btn_close_; ?></button>

		<h2 id="nxc-cmp-title" class="nxc-cmp-banner__title"><?php echo $title_escaped; ?></h2>

		<p id="nxc-cmp-desc" class="nxc-cmp-banner__description"><?php echo $desc_escaped; ?></p>

		<!-- Categorie granulari (visibili solo in modalità Personalizza) -->
		<div class="nxc-cmp-banner__categories" id="nxc-cmp-categories" style="display:none;">

			<div class="nxc-cmp-category nxc-cmp-category--necessary" aria-label="Cookie tecnici necessari">
				<div class="nxc-cmp-category__info">
					<span class="nxc-cmp-category__label">Cookie Tecnici</span>
					<span class="nxc-cmp-category__desc">Indispensabili per il funzionamento del sito. Non possono essere disattivati.</span>
				</div>
				<label class="nxc-cmp-switch nxc-cmp-switch--read-only">
					<input type="checkbox" id="nxc-cat-necessary" checked disabled />
					<span class="nxc-cmp-switch__slider" aria-hidden="true"></span>
				</label>
			</div>

			<div class="nxc-cmp-category" aria-label="Cookie analitici">
				<div class="nxc-cmp-category__info">
					<span class="nxc-cmp-category__label">Cookie Analitici</span>
					<span class="nxc-cmp-category__desc">Ci aiutano a capire come visiti il sito tramite dati anonimi.</span>
				</div>
				<label class="nxc-cmp-switch">
					<input type="checkbox" id="nxc-cat-analytics" />
					<span class="nxc-cmp-switch__slider" aria-hidden="true"></span>
				</label>
			</div>

			<div class="nxc-cmp-category" aria-label="Cookie di marketing">
				<div class="nxc-cmp-category__info">
					<span class="nxc-cmp-category__label">Cookie di Marketing</span>
					<span class="nxc-cmp-category__desc">Utilizzati per mostrarti pubblicità pertinenti.</span>
				</div>
				<label class="nxc-cmp-switch">
					<input type="checkbox" id="nxc-cat-marketing" />
					<span class="nxc-cmp-switch__slider" aria-hidden="true"></span>
				</label>
			</div>

		</div><!-- /.nxc-cmp-banner__categories -->

		<!-- Pulsanti azione -->
		<div class="nxc-cmp-banner__actions">
			<button class="nxc-cmp-btn nxc-cmp-btn--outline" data-action="customize"><?php echo $btn_custom_; ?></button>
			<button class="nxc-cmp-btn nxc-cmp-btn--secondary" data-action="reject"><?php echo $btn_reject_; ?></button>
			<button class="nxc-cmp-btn nxc-cmp-btn--primary" data-action="accept"><?php echo $btn_accept_; ?></button>
		</div>

	</div><!-- /.nxc-cmp-banner__content -->
</div>

<!-- Floating trigger per riaprire le preferenze -->
<button
	class="nxc-cmp-floating-trigger"
	aria-label="<?php echo $btn_open_esc; ?>"
	title="<?php echo $btn_open_esc; ?>"
	data-action="open"
>
	<span aria-hidden="true">&#9881;</span>
	<span class="nxc-sr-only"><?php echo $btn_open_esc; ?></span>
</button>
<!-- End Nexus Commerce CMP Banner -->
	<?php
}

add_action( 'wp_footer', 'nxc_render_consent_banner', 20 );

/**
 * ---------------------------------------------------------------
 * 5. Enqueue CSS/JS del CMP (solo se il consenso non è stato ancora dato)
 * ---------------------------------------------------------------
 */

/**
 * Enqueue gli asset JS/CSS del CMP solo quando necessario.
 * Controlla se il cookie nxc_consent esiste con un consenso completo: se sì, non serve il banner.
 */
function nxc_enqueue_cmp_assets(): void {
	// Con consenso completo espresso non serve il banner.
	if ( nxc_cmp_has_full_consent() ) {
		return;
	}

	// CSS del CMP.
	wp_register_style(
		'nxc-cmp-css',
		get_template_directory_uri() . '/assets/css/cmp-consent.css',
		array(),
		filemtime( get_template_directory() . '/assets/css/cmp-consent.css' ),
		'all'
	);
	wp_enqueue_style( 'nxc-cmp-css' );

	// JS del CMP.
	wp_register_script(
		'nxc-cmp-js',
		get_template_directory_uri() . '/assets/js/cmp-consent.js',
		array(),
		filemtime( get_template_directory() . '/assets/js/cmp-consent.js' ),
		false // caricato in testa per il banner.
	);
	// Passare le impostazioni al JS (il nonce è obbligatorio: senza, ogni
	// salvataggio viene rifiutato con 403 dall'endpoint AJAX).
	wp_localize_script( 'nxc-cmp-js', 'nxcCmpConfig', array(
		'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
		'policyVersion'  => nxc_cmp_get_policy_version(),
		'nonce'        => nxc_get_consent_nonce(),
	) );
	wp_enqueue_script( 'nxc-cmp-js' );
}

add_action( 'wp_enqueue_scripts', 'nxc_enqueue_cmp_assets', 20 );

/**
 * ---------------------------------------------------------------
 * 6. Salvataggio AJAX del consenso (frontend)
 * ---------------------------------------------------------------
 */

/** Gestisce la richiesta AJAX per salvare il consenso dal frontend. */
function nxc_save_consent_frontend(): void {
	header( 'Content-Type: application/json' );

	if ( ! isset( $_POST['nxc_consent_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nxc_consent_nonce'] ) ), 'nxc_save_consent' )
	) {
		wp_send_json_error( array( 'message' => 'Nonce non valido.' ), 403 );
		return;
	}

	// Leggi le categorie accettate (il JS invia una stringa JSON).
	$categories_raw = isset( $_POST['categories'] ) ? wp_unslash( $_POST['categories'] ) : '';

	if ( is_string( $categories_raw ) && '' !== trim( $categories_raw ) ) {
		$categories_raw = json_decode( $categories_raw, true );
	}

	$categories = array(
		'necessary' => true,  // Sempre true.
		'analytics' => false,
		'marketing' => false,
	);

	if ( is_array( $categories_raw ) ) {
		foreach ( $categories_raw as $key => $val ) {
			if ( in_array( $key, array( 'analytics', 'marketing' ), true ) ) {
				// filter_var: gestisce bool, "true"/"false", 1/0 senza sorprese
				// ((bool) "false" sarebbe true).
				$categories[ $key ] = filter_var( $val, FILTER_VALIDATE_BOOLEAN );
			}
		}
	}

	// Timestamp ISO e firma.
	$timestamp = gmdate( 'c' ); // ISO 8601.
	$consent_id = wp_generate_uuid4();
	$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

	// Hash dell'IP per la privacy (GDPR compliance).
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '0.0.0.0';
	$ip_hash = hash( 'sha256', $ip );

	// Salva il cookie lato server.
	// NB: httponly=false perché il JS (banner CMP, tracking) deve poterlo
	// leggere; il valore è URL-encodato perché il JSON non è un cookie-octet
	// valido per RFC 6265. Tutte le letture PHP usano rawurldecode().
	$cookie_value = rawurlencode( wp_json_encode( array(
		'consent_id'  => $consent_id,
		'categories'  => $categories,
		'timestamp'   => $timestamp,
		'policy_version' => nxc_cmp_get_policy_version(),
	), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

	setcookie(
		NXC_CONSENT_COOKIE_NAME,
		$cookie_value,
		array(
			'expires'  => time() + ( NXC_CONSENT_COOKIE_DAYS * DAY_IN_SECONDS ),
			'secure'   => is_ssl(),
			'httponly' => false,
			'samesite' => 'Lax',
			'path'     => '/',
		)
	);

	// Registra nel database (crea la tabella al primo utilizzo se assente:
	// register_activation_hook non firing nei temi).
	global $wpdb;
	$table = $wpdb->prefix . NXC_CONSENT_TABLE;

	if ( null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
		nxc_create_consent_table();
	}

	$categories_json = wp_json_encode( $categories, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

	$wpdb->insert(
		$table,
		array(
			'consent_id'     => $consent_id,
			'timestamp'      => $timestamp,
			'policy_version' => nxc_cmp_get_policy_version(),
			'consent_categories' => $categories_json,
			'ip_hash'      => $ip_hash,
			'user_agent'   => $user_agent,
		),
		array( '%s', '%s', '%s', '%s', '%s', '%s' )
	);

	// Risposta JSON.
	wp_send_json_success( array(
		'consent_id' => $consent_id,
		'categories' => $categories,
		'timestamp'  => $timestamp,
	) );
}

add_action( 'wp_ajax_nxc_save_consent', 'nxc_save_consent_frontend' );
add_action( 'wp_ajax_nopriv_nxc_save_consent', 'nxc_save_consent_frontend' );

/**
 * Genera un nonce per il salvataggio del consenso (usato nel JS frontend).
 */
function nxc_get_consent_nonce(): string {
	return wp_create_nonce( 'nxc_save_consent' );
}
