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
 * ---------------------------------------------------------------
 * 2b. Registro Cookie (categorie, cookie attivi, servizi)
 * ---------------------------------------------------------------
 */

/**
 * Etichette e descrizioni delle categorie del consenso (in ordine di
 * presentazione nel banner).
 *
 * @return array
 */
function nxc_cmp_category_labels(): array {
	return array(
		'necessary' => array(
			'label' => __( 'Tecnici / Necessari', 'nexus-commerce' ),
			'desc'  => __( 'Indispensabili al funzionamento del sito (carrello, sessione, preferenze cookie). Non possono essere disattivati.', 'nexus-commerce' ),
		),
		'external' => array(
			'label' => __( 'Contenuti esterni', 'nexus-commerce' ),
			'desc'  => __( 'Necessari per caricare contenuti incorporati di terze parti, come mappe Google o video YouTube.', 'nexus-commerce' ),
		),
		'analytics' => array(
			'label' => __( 'Statistiche', 'nexus-commerce' ),
			'desc'  => __( 'Ci aiutano a capire come i visitatori usano il sito, tramite dati aggregati e anonimi.', 'nexus-commerce' ),
		),
		'marketing' => array(
			'label' => __( 'Marketing', 'nexus-commerce' ),
			'desc'  => __( 'Utilizzati per mostrarti pubblicità pertinente e per misurarne l\'efficacia.', 'nexus-commerce' ),
		),
	);
}

/**
 * Registro cookie curato del tema, usato dal banner CMP (pannello
 * "cookie di questa categoria") e dalla generazione della Cookie Policy.
 *
 * Chiavi per voce:
 * - category: necessary | external | analytics | marketing
 * - names:    array di nomi cookie (wildcard consentiti, es. _ga_*)
 * - provider: titolare/terze parte che imposta il cookie
 * - purpose:  finalità di elaborazione
 * - duration: durata indicativa
 * - service:  chiave vuota (sempre attivo nella categoria) oppure
 *             'ga4' | 'meta' | 'gads' (attivo solo se il servizio è
 *             configurato nel tab Tracking)
 * - conditional: true = il cookie esiste solo se la pagina contiene
 *             il contenuto esterno corrispondente (es. mappa/iframe)
 *
 * Estendibile: add_filter( 'nxc_cookie_registry', function( $registry ) { ... } );
 *
 * @return array
 */
function nxc_cmp_get_cookie_registry(): array {
	$registry = array(
		array(
			'category' => 'necessary',
			'names'    => array( 'nxc_consent' ),
			'provider' => 'Nexus Commerce (tema)',
			'purpose'  => 'Memorizza le preferenze cookie espresse dall\'utente.',
			'duration' => '365 giorni',
			'service'  => '',
		),
		array(
			'category' => 'necessary',
			'names'    => array( 'wordpress_test_cookie', 'wordpress_*', 'wordpress_logged_in_*' ),
			'provider' => 'WordPress',
			'purpose'  => 'Autenticazione, sessione e verifica del supporto cookie.',
			'duration' => 'Sessione',
			'service'  => '',
		),
		array(
			'category' => 'necessary',
			'names'    => array( 'woocommerce_cart_hash', 'woocommerce_items_in_cart', 'wp_woocommerce_session_*', 'woocommerce_recently_viewed' ),
			'provider' => 'WooCommerce',
			'purpose'  => 'Gestione del carrello, della sessione e dei prodotti visti di recente.',
			'duration' => 'Sessione',
			'service'  => '',
		),
		array(
			'category' => 'external',
			'names'    => array( 'NID', 'CONSENT', '1P_JAR', 'DV' ),
			'provider' => 'Google Maps',
			'purpose'  => 'Funzionamento della mappa incorporata (iframe Google Maps).',
			'duration' => 'Vari (fino a 6 mesi)',
			'service'  => '',
			'conditional' => true,
		),
		array(
			'category' => 'external',
			'names'    => array( 'VISITOR_INFO1_LIVE', 'YSC', 'PREF' ),
			'provider' => 'YouTube',
			'purpose'  => 'Riproduzione e memorizzazione delle preferenze del video incorporato.',
			'duration' => 'Fino a 6 mesi',
			'service'  => '',
			'conditional' => true,
		),
		array(
			'category' => 'analytics',
			'names'    => array( '_ga', '_gid', '_ga_*' ),
			'provider' => 'Google (Google Analytics 4)',
			'purpose'  => 'Distinzione univoca degli utenti e misurazione del traffico (uso statistico).',
			'duration' => 'Fino a 2 anni',
			'service'  => 'ga4',
		),
		array(
			'category' => 'analytics',
			'names'    => array( '_gat_gtag_*' ),
			'provider' => 'Google (Google Analytics 4)',
			'purpose'  => 'Limitazione del numero di richieste a Google Analytics.',
			'duration' => '1 minuto',
			'service'  => 'ga4',
		),
		array(
			'category' => 'marketing',
			'names'    => array( '_fbp' ),
			'provider' => 'Meta (Facebook)',
			'purpose'  => 'Misura dell\'efficacia delle inserzioni e remarketing.',
			'duration' => 'Fino a 90 giorni',
			'service'  => 'meta',
		),
		array(
			'category' => 'marketing',
			'names'    => array( '_gcl_au', 'IDE', 'test_cookie' ),
			'provider' => 'Google Ads / DoubleClick',
			'purpose'  => 'Misura delle conversioni e personalizzazione pubblicitaria.',
			'duration' => 'Fino a 1 anno',
			'service'  => 'gads',
		),
	);

	/**
	 * Permette a thematic/developer di estendere o sostituire il registro cookie.
	 *
	 * @param array $registry
	 */
	return apply_filters( 'nxc_cookie_registry', $registry );
}

/**
 * Etichetta leggibile dello stato di un cookie del registro.
 *
 * @param string $status active | pending | not-configured.
 * @return string
 */
function nxc_cmp_status_label( string $status ): string {
	$labels = array(
		'active'         => __( 'Attivo', 'nexus-commerce' ),
		'pending'        => __( 'In attesa del consenso', 'nexus-commerce' ),
		'not-configured' => __( 'Servizio non configurato', 'nexus-commerce' ),
	);

	return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
}

/**
 * Stato di un cookie del registro rispetto al consenso espresso e ai
 * servizi effettivamente configurati nel tab Tracking.
 *
 * @param array $entry Voce del registro cookie.
 * @return string active | pending | not-configured
 */
function nxc_cmp_cookie_status( array $entry ): string {
	$cat = isset( $entry['category'] ) ? $entry['category'] : 'necessary';

	// I cookie tecnici/necessari sono sempre attivi (art. 122 Codice Privacy).
	if ( 'necessary' !== $cat ) {
		$consent = nxc_cmp_get_cookie_consent();
		if ( ! is_array( $consent ) || empty( $consent['categories'][ $cat ] ) ) {
			return 'pending';
		}
	}

	$service = isset( $entry['service'] ) ? $entry['service'] : '';
	if ( '' !== $service && function_exists( 'nxc_tracking_get_settings' ) ) {
		$tracking   = nxc_tracking_get_settings();
		$configured = false;
		if ( 'ga4' === $service ) {
			$configured = '' !== trim( (string) $tracking['ga4_measurement_id'] );
		} elseif ( 'meta' === $service ) {
			$configured = '' !== trim( (string) $tracking['meta_pixel_id'] );
		} elseif ( 'gads' === $service ) {
			$configured = '' !== trim( (string) $tracking['google_ads_conversion_id'] );
		}
		if ( ! $configured ) {
			return 'not-configured';
		}
	}

	return 'active';
}

/**
 * Il consenso alla categoria "Contenuti esterni" è già stato espresso?
 *
 * @return bool
 */
function nxc_cmp_is_external_consented(): bool {
	$consent = nxc_cmp_get_cookie_consent();

	return is_array( $consent ) && ! empty( $consent['categories']['external'] );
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

	// Le categorie salvate senza la chiave "external" (cookie emessi prima
	// dell'introduzione della categoria) valgono come consenso non completo:
	// il banner riappare e l'utente può esprimere anche la nuova preferenza.
	return is_array( $consent )
		&& isset( $consent['categories']['analytics'], $consent['categories']['marketing'], $consent['categories']['external'] )
		&& true === $consent['categories']['analytics']
		&& true === $consent['categories']['marketing']
		&& true === $consent['categories']['external'];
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
	// NB: il banner (e il trigger flottante) viene SEMPRE renderizzato: il
	// consenso deve restare revocabile/modificabile in ogni momento (GDPR,
	// art. 7.3). Con consenso completo il JS lo lascia nascosto ma espone il
	// trigger "Gestisci cookie" per riaprirlo.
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

			<?php
			$consent_now = nxc_cmp_get_cookie_consent();
			$registry    = nxc_cmp_get_cookie_registry();

			foreach ( nxc_cmp_category_labels() as $cat_key => $cat ) :
				$is_necessary = ( 'necessary' === $cat_key );
				$is_checked   = $is_necessary
					|| ( is_array( $consent_now ) && ! empty( $consent_now['categories'][ $cat_key ] ) );

				// Cookie del registro belonging a questa categoria.
				$entries = array_values(
					array_filter(
						$registry,
						static function ( $entry ) use ( $cat_key ) {
							return isset( $entry['category'] ) && $cat_key === $entry['category'];
						}
					)
				);
				?>
			<div class="nxc-cmp-category nxc-cmp-category--<?php echo esc_attr( $cat_key ); ?>">
				<div class="nxc-cmp-category__info">
					<span class="nxc-cmp-category__label"><?php echo esc_html( $cat['label'] ); ?></span>
					<span class="nxc-cmp-category__desc"><?php echo esc_html( $cat['desc'] ); ?></span>
				</div>
				<label class="nxc-cmp-switch<?php echo $is_necessary ? ' nxc-cmp-switch--read-only' : ''; ?>">
					<input type="checkbox" id="nxc-cat-<?php echo esc_attr( $cat_key ); ?>"
						<?php checked( $is_checked ); ?>
						<?php disabled( $is_necessary ); ?> />
					<span class="nxc-cmp-switch__slider" aria-hidden="true"></span>
				</label>
			</div>

			<button type="button"
				class="nxc-cmp-cookies-toggle"
				data-action="toggle-cookies"
				data-target="nxc-cmp-cookies-<?php echo esc_attr( $cat_key ); ?>"
				aria-expanded="false"
				aria-controls="nxc-cmp-cookies-<?php echo esc_attr( $cat_key ); ?>">
				<?php
				printf(
					/* translators: %d: numero di cookie registrati nella categoria. */
					esc_html__( 'Cookie di questa categoria (%d)', 'nexus-commerce' ),
					count( $entries )
				);
				?>
			</button>

			<div class="nxc-cmp-cookies" id="nxc-cmp-cookies-<?php echo esc_attr( $cat_key ); ?>" hidden>
				<table class="nxc-cmp-cookies__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Cookie', 'nexus-commerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Titolare', 'nexus-commerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Finalità', 'nexus-commerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Durata', 'nexus-commerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Stato', 'nexus-commerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $entries as $entry ) :
							$status    = nxc_cmp_cookie_status( $entry );
							$cond_note = ! empty( $entry['conditional'] )
								? '<span class="nxc-cmp-cookie-note"> — ' . esc_html__( 'solo se la pagina contiene il contenuto incorporato', 'nexus-commerce' ) . '</span>'
								: '';
							?>
						<tr class="nxc-cmp-cookie-row" data-cat="<?php echo esc_attr( $cat_key ); ?>" data-service="<?php echo esc_attr( isset( $entry['service'] ) ? $entry['service'] : '' ); ?>">
							<td><code><?php echo esc_html( implode( ', ', $entry['names'] ) ); ?></code><?php echo $cond_note; ?></td>
							<td><?php echo esc_html( $entry['provider'] ); ?></td>
							<td><?php echo esc_html( $entry['purpose'] ); ?></td>
							<td><?php echo esc_html( $entry['duration'] ); ?></td>
							<td><span class="nxc-cmp-badge nxc-cmp-badge--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( nxc_cmp_status_label( $status ) ); ?></span></td>
						</tr>
						<?php endforeach; ?>
						<?php if ( empty( $entries ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'Nessun cookie registrato per questa categoria.', 'nexus-commerce' ); ?></td></tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
			<?php endforeach; ?>

		</div><!-- /.nxc-cmp-banner__categories -->

		<!-- Link alle informative legali (solo se la pagina è disponibile) -->
		<?php
		$legal_links = array(
			'privacy' => __( 'Privacy Policy', 'nexus-commerce' ),
			'cookie'  => __( 'Cookie Policy', 'nexus-commerce' ),
		);
		$legal_html = '';
		foreach ( $legal_links as $lg_type => $lg_label ) {
			$lg_url = nxc_get_legal_page_url( $lg_type );
			if ( '' === $lg_url ) {
				continue;
			}
			if ( '' !== $legal_html ) {
				$legal_html .= '<span aria-hidden="true">·</span>';
			}
			$legal_html .= '<a class="nxc-cmp-link" href="' . esc_url( $lg_url ) . '">' . esc_html( $lg_label ) . '</a>';
		}
		if ( '' !== $legal_html ) :
			?>
		<div class="nxc-cmp-banner__links"><?php echo $legal_html; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML giàescaped. ?></div>
			<?php
		endif;
		?>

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
 * 5. Enqueue CSS/JS del CMP
 * ---------------------------------------------------------------
 */

/**
 * Enqueue gli asset JS/CSS del CMP.
 * Vengono sempre caricati: il consenso deve restare modificabile/revocabile
 * in ogni momento (GDPR art. 7.3) e i badge/embed dipendono dal JS.
 */
function nxc_enqueue_cmp_assets(): void {
	// NB: CSS/JS sempre caricati: servono al trigger "Gestisci cookie" e alla
	// revoca del consenso anche dopo il primo accredito (GDPR art. 7.3).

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
	$tracking_settings = function_exists( 'nxc_tracking_get_settings' ) ? nxc_tracking_get_settings() : array();
	wp_localize_script( 'nxc-cmp-js', 'nxcCmpConfig', array(
		'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
		'policyVersion'  => nxc_cmp_get_policy_version(),
		'nonce'          => nxc_get_consent_nonce(),
		// Stato di configurazione dei servizi: serve al JS per aggiornare gli
		// badge di stato dei cookie dopo il salvataggio del consenso.
		'services'       => array(
			'ga4'  => '' !== trim( (string) ( $tracking_settings['ga4_measurement_id'] ?? '' ) ),
			'meta' => '' !== trim( (string) ( $tracking_settings['meta_pixel_id'] ?? '' ) ),
			'gads' => '' !== trim( (string) ( $tracking_settings['google_ads_conversion_id'] ?? '' ) ),
		),
		'statusLabels'   => array(
			'active'         => nxc_cmp_status_label( 'active' ),
			'pending'        => nxc_cmp_status_label( 'pending' ),
			'not-configured' => nxc_cmp_status_label( 'not-configured' ),
		),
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
		'external'  => false,
		'analytics' => false,
		'marketing' => false,
	);

	if ( is_array( $categories_raw ) ) {
		foreach ( $categories_raw as $key => $val ) {
			if ( in_array( $key, array( 'external', 'analytics', 'marketing' ), true ) ) {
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

/**
 * ---------------------------------------------------------------
 * 7. Contenuti esterni gated (mappe, video, social embed)
 * ---------------------------------------------------------------
 */

/**
 * Shortcode [nxc_embed] — incorpora contenuti di terze parti (Google Maps,
 * YouTube, ...) soggetto alla categoria "Contenuti esterni" del consenso.
 *
 * Con consenso già espresso: iframe renderizzato subito.
 * Senza consenso: placeholder con pulsante — il CMP JS carica l'iframe al
 * click (apre il banner se il consenso manca) o dopo il salvataggio.
 *
 * Uso: [nxc_embed url="https://www.google.com/maps/embed?pb=..." title="Mappa" width="600" height="450"]
 *
 * @param array|string $atts Attributi shortcode.
 * @return string HTML
 */
function nxc_external_embed_shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'url'    => '',
			'title'  => '',
			'width'  => '560',
			'height' => '315',
		),
		is_array( $atts ) ? $atts : array(),
		'nxc_embed'
	);

	$url = esc_url( (string) $atts['url'] );
	if ( '' === $url ) {
		return '';
	}

	$title  = sanitize_text_field( (string) $atts['title'] );
	$width  = absint( $atts['width'] );
	$height = absint( $atts['height'] );
	$width  = $width ? $width : 560;
	$height = $height ? $height : 315;

	// Consenso già espresso: iframe diretto.
	if ( nxc_cmp_is_external_consented() ) {
		return sprintf(
			'<iframe class="nxc-external-embed" src="%1$s" title="%2$s" width="%3$d" height="%4$d" loading="lazy" style="max-width:100%%;border:0;" allowfullscreen referrerpolicy="no-referrer-when-downgrade"></iframe>',
			esc_url( $atts['url'] ),
			esc_attr( $title ),
			$width,
			$height
		);
	}

	// Placeholder gated: il JS (cmp-consent.js) sostituisce l'iframe al
	// consenso o al click sul pulsante.
	return sprintf(
		'<div class="nxc-embed-gated" data-nxc-external-embed data-src="%1$s" data-title="%2$s" data-width="%3$d" data-height="%4$d">
			<button type="button" class="nxc-embed-gated__btn" data-action="load-embed">%5$s</button>
			<p class="nxc-embed-gated__note">%6$s</p>
		</div>',
		esc_url( $atts['url'] ),
		esc_attr( $title ),
		$width,
		$height,
		esc_html__( 'Carica contenuto esterno', 'nexus-commerce' ),
		esc_html__( 'Contenuto incorporato di terze parti: richiede il consenso alla categoria "Contenuti esterni".', 'nexus-commerce' )
	);
}
add_shortcode( 'nxc_embed', 'nxc_external_embed_shortcode' );
