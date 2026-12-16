<?php
/**
 * Nexus Commerce — Pagine legali GDPR: Privacy Policy, Cookie Policy,
 * Condizioni di Vendita e Rimborso/Reso generate dall'admin in base a:
 *
 * - dati aziendali (option nxc_legal_settings + fallback dal tab Generale);
 * - categorie cookie del CMP (nxc_cmp_category_labels) e registro cookie
 *   (nxc_cmp_get_cookie_registry), inclusi i servizi di tracking configurati;
 * - preferenze di conservazione del registro consensi (retention).
 *
 * Le pagine generate sono post di tipo "page" e restano liberamente
 * modificabili dall'admin; la rigenerazione sovrascrive il contenuto.
 *
 * @package Nexus_Commerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * ---------------------------------------------------------------
 * 1. Option nxc_legal_settings (default, getter, sanitizer)
 * ---------------------------------------------------------------
 */

/** Definisce la option per le pagine legali. */
function nxc_legal_register_option(): void {
	register_setting(
		'nxc_legal_group',
		'nxc_legal_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'nxc_sanitize_legal_settings',
		)
	);
}
add_action( 'admin_init', 'nxc_legal_register_option' );

/**
 * Valori di default. I dati aziendali ricadono sui campi del tab
 * "Generale & Brand" se non sovrascritti qui.
 *
 * @return array
 */
function nxc_legal_get_defaults(): array {
	$general = function_exists( 'nxc_get_general_settings' ) ? nxc_get_general_settings() : array();

	return array(
		'legal_name'       => isset( $general['social_business_name'] ) ? $general['social_business_name'] : '',
		'vat_number'       => '',
		'pec'              => '',
		'address'          => '',
		'city'             => '',
		'zip'              => '',
		'country'          => 'Italia',
		'email'            => isset( $general['social_email'] ) ? $general['social_email'] : '',
		'phone'            => isset( $general['social_phone'] ) ? $general['social_phone'] : '',
		'dpo_email'        => '',
		'privacy_title'    => __( 'Privacy Policy', 'nexus-commerce' ),
		'cookie_title'     => __( 'Cookie Policy', 'nexus-commerce' ),
		'terms_title'      => __( 'Condizioni di Vendita', 'nexus-commerce' ),
		'refund_title'     => __( 'Rimborso e Reso', 'nexus-commerce' ),
		'returns_enabled'  => 0,
		'returns_days'     => 14,
		'returns_note'     => '',
		'page_status'      => 'publish', // publish | draft
		'retention_months' => 24,
	);
}

/**
 * Impostazioni legali mergiate con i default.
 *
 * @return array
 */
function nxc_legal_get_settings(): array {
	$saved    = get_option( 'nxc_legal_settings', array() );
	$defaults = nxc_legal_get_defaults();

	return array_replace_recursive( $defaults, is_array( $saved ) ? $saved : array() );
}

/**
 * Sanitizer della option nxc_legal_settings.
 *
 * @param mixed $input Input grezzo dal form.
 * @return array
 */
function nxc_sanitize_legal_settings( $input ): array {
	if ( ! is_array( $input ) ) {
		return array();
	}

	$defaults = nxc_legal_get_defaults();
	$clean    = array();

	$text_fields = array( 'legal_name', 'vat_number', 'pec', 'address', 'city', 'zip', 'country', 'phone', 'dpo_email', 'privacy_title', 'cookie_title', 'terms_title', 'refund_title', 'returns_note' );
	foreach ( $text_fields as $field ) {
		$clean[ $field ] = isset( $input[ $field ] ) ? sanitize_text_field( $input[ $field ] ) : $defaults[ $field ];
	}

	$clean['email']         = isset( $input['email'] ) ? sanitize_email( $input['email'] ) : $defaults['email'];
	$clean['page_status']   = ( isset( $input['page_status'] ) && 'draft' === $input['page_status'] ) ? 'draft' : 'publish';
	$clean['retention_months'] = isset( $input['retention_months'] ) ? max( 0, min( 120, absint( $input['retention_months'] ) ) ) : $defaults['retention_months'];
	$clean['returns_enabled']  = empty( $input['returns_enabled'] ) ? 0 : 1;
	$clean['returns_days']     = isset( $input['returns_days'] ) ? max( 1, min( 60, absint( $input['returns_days'] ) ) ) : $defaults['returns_days'];

	return $clean;
}

/**
 * Dati aziendali per i documenti legali (fallback sui campi generali).
 *
 * @return array
 */
function nxc_legal_company_data(): array {
	$settings = nxc_legal_get_settings();

	return array(
		'name'     => (string) $settings['legal_name'],
		'vat'      => (string) $settings['vat_number'],
		'pec'      => (string) $settings['pec'],
		'address'  => (string) $settings['address'],
		'city'     => (string) $settings['city'],
		'zip'      => (string) $settings['zip'],
		'country'  => (string) $settings['country'],
		'email'    => (string) $settings['email'],
		'phone'    => (string) $settings['phone'],
		'dpo'      => (string) $settings['dpo_email'],
	);
}

/**
 * ---------------------------------------------------------------
 * 2. Helper pagine (ID option, URL)
 * ---------------------------------------------------------------
 */

/**
 * Mappa tipo pagina → option con l'ID del post.
 *
 * nxc_privacy_page_id e nxc_terms_page_id sono già usate da
 * inc/security-gdpr.php per i link al checkout: vengono riutilizzate.
 *
 * @return array
 */
function nxc_legal_page_option_map(): array {
	return array(
		'privacy' => 'nxc_privacy_page_id',
		'cookie'  => 'nxc_cookie_page_id',
		'terms'   => 'nxc_terms_page_id',
		'refund'  => 'nxc_refund_page_id',
	);
}

/**
 * URL della pagina legale di un tipo (permalink se generata).
 *
 * Fallback: per 'privacy' usa il link_privacy configurato nel tab GDPR del
 * CMP (comportamento storico). Per gli altri tipi, se la pagina non è stata
 * generata restituisce stringa vuota: chi stampa i link (banner, footer nav,
 * shortcode) deve ometterli invece di puntare alla home.
 *
 * @param string $type privacy | cookie | terms | refund.
 * @return string
 */
function nxc_get_legal_page_url( string $type ): string {
	$map = nxc_legal_page_option_map();

	if ( ! isset( $map[ $type ] ) ) {
		return '';
	}

	$id = (int) get_option( $map[ $type ], 0 );
	if ( $id > 0 && 'page' === get_post_type( $id ) ) {
		$url = get_permalink( $id );
		if ( $url ) {
			return $url;
		}
	}

	if ( 'privacy' === $type ) {
		$settings = nxc_cmp_get_settings();
		$link     = isset( $settings['link_privacy'] ) ? (string) $settings['link_privacy'] : '';
		if ( '' !== trim( $link ) ) {
			return $link;
		}
	}

	return '';
}

/**
 * ---------------------------------------------------------------
 * 3. Generatori dei documenti legali
 * ---------------------------------------------------------------
 */

/** Nota di trasparenza: documento generato, da rivedere. */
function nxc_legal_generated_note(): string {
	return '<p><em>' . esc_html__( 'Documento generato automaticamente dal tema Nexus Commerce in base alle impostazioni configurate. Prima della pubblicazione definitiva fatelo rivedere a un professionista o a un legale.', 'nexus-commerce' ) . '</em></p>';
}

/** Blocco "Dati del titolare" riutilizzato nei tre documenti. */
function nxc_legal_company_block(): string {
	$c    = nxc_legal_company_data();
	$lines = array();

	if ( '' !== $c['name'] ) {
		$lines[] = '<strong>' . esc_html( $c['name'] ) . '</strong>';
	}
	$addr_parts = array();
	if ( '' !== $c['address'] ) {
		$addr_parts[] = esc_html( $c['address'] );
	}
	$city_line = trim( esc_html( $c['zip'] . ' ' . $c['city'] ) );
	if ( '' !== $city_line ) {
		$addr_parts[] = $city_line;
	}
	if ( '' !== $c['country'] ) {
		$addr_parts[] = esc_html( $c['country'] );
	}
	if ( $addr_parts ) {
		$lines[] = implode( '<br>', $addr_parts );
	}
	if ( '' !== $c['vat'] ) {
		/* translators: %s: partita IVA. */
		$lines[] = sprintf( esc_html__( 'P.IVA / CF: %s', 'nexus-commerce' ), esc_html( $c['vat'] ) );
	}
	if ( '' !== $c['pec'] ) {
		/* translators: %s: indirizzo PEC. */
		$lines[] = sprintf( esc_html__( 'PEC: %s', 'nexus-commerce' ), esc_html( $c['pec'] ) );
	}
	if ( '' !== $c['email'] ) {
		/* translators: %s: indirizzo email. */
		$lines[] = sprintf( esc_html__( 'Email: %s', 'nexus-commerce' ), esc_html( $c['email'] ) );
	}
	if ( '' !== $c['phone'] ) {
		/* translators: %s: numero di telefono. */
		$lines[] = sprintf( esc_html__( 'Telefono: %s', 'nexus-commerce' ), esc_html( $c['phone'] ) );
	}

	return '<p>' . implode( '<br>', $lines ) . '</p>';
}

/** Tabella cookie di una categoria per i documenti statici. */
function nxc_legal_cookie_table_for_category( string $cat_key ): string {
	$entries = array_values(
		array_filter(
			nxc_cmp_get_cookie_registry(),
			static function ( $entry ) use ( $cat_key ) {
				return isset( $entry['category'] ) && $cat_key === $entry['category'];
			}
		)
	);

	if ( empty( $entries ) ) {
		return '';
	}

	$html = '<table><thead><tr><th>' . esc_html__( 'Cookie', 'nexus-commerce' ) . '</th><th>' . esc_html__( 'Titolare', 'nexus-commerce' ) . '</th><th>' . esc_html__( 'Finalità', 'nexus-commerce' ) . '</th><th>' . esc_html__( 'Durata', 'nexus-commerce' ) . '</th></tr></thead><tbody>';

	foreach ( $entries as $entry ) {
		$cond = ! empty( $entry['conditional'] )
			? ' <em>' . esc_html__( '(solo se la pagina contiene il contenuto incorporato)', 'nexus-commerce' ) . '</em>'
			: '';
		$html .= '<tr>'
			. '<td><code>' . esc_html( implode( ', ', $entry['names'] ) ) . '</code>' . $cond . '</td>'
			. '<td>' . esc_html( $entry['provider'] ) . '</td>'
			. '<td>' . esc_html( $entry['purpose'] ) . '</td>'
			. '<td>' . esc_html( $entry['duration'] ) . '</td>'
			. '</tr>';
	}

	$html .= '</tbody></table>';

	return $html;
}

/**
 * Link alla pagina legale di un tipo da usare nei documenti generati:
 * anchor se la pagina esiste, testo semplice se non è stata generata
 * (evita href="" che ricaricano la pagina corrente).
 *
 * @param string $type  privacy | cookie | terms | refund.
 * @param string $label Etichetta del link.
 * @return string HTML già escaped.
 */
function nxc_legal_doc_link( string $type, string $label ): string {
	$url = nxc_get_legal_page_url( $type );
	if ( '' === $url ) {
		return esc_html( $label );
	}
	return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
}

/**
 * Genera l'HTML della Privacy Policy.
 *
 * @return string
 */
function nxc_generate_privacy_policy_html(): string {
	$settings = nxc_legal_get_settings();
	$date     = esc_html( wp_date( get_option( 'date_format' ) ) );

	$categories_summary = '';
	foreach ( nxc_cmp_category_labels() as $key => $cat ) {
		$categories_summary .= '<li><strong>' . esc_html( $cat['label'] ) . '</strong>: ' . esc_html( $cat['desc'] ) . '</li>';
	}

	$retention = (int) $settings['retention_months'];

	$html  = '<h1>' . esc_html( $settings['privacy_title'] ) . '</h1>';
	$html .= nxc_legal_generated_note();
	$html .= '<p><em>' . sprintf( esc_html__( 'Ultimo aggiornamento: %s', 'nexus-commerce' ), $date ) . '</em></p>';

	$html .= '<h2>' . esc_html__( '1. Titolare del trattamento', 'nexus-commerce' ) . '</h2>';
	$html .= nxc_legal_company_block();

	$html .= '<h2>' . esc_html__( '2. Tipologie di dati trattati', 'nexus-commerce' ) . '</h2>';
	$html .= '<ul>'
		. '<li>' . esc_html__( 'Dati di navigazione: indirizzi IP, user agent, log del server.', 'nexus-commerce' ) . '</li>'
		. '<li>' . esc_html__( 'Dati di contatto: nome, email e telefono forniti tramite moduli o richiesta di assistenza.', 'nexus-commerce' ) . '</li>'
		. '<li>' . esc_html__( 'Dati di ordine e pagamento: anagrafica di spedizione/fatturazione, storico ordini (i dati di carta sono gestiti dal payment provider, non memorizzati in questo sito).', 'nexus-commerce' ) . '</li>'
		. '<li>' . esc_html__( 'Dati di utilizzo e profilazione: solo previo consenso alle categorie "Statistiche" e "Marketing" del banner cookie.', 'nexus-commerce' ) . '</li>'
		. '</ul>';

	$html .= '<h2>' . esc_html__( '3. Finalità e base giuridica', 'nexus-commerce' ) . '</h2>';
	$html .= '<table><thead><tr><th>' . esc_html__( 'Finalità', 'nexus-commerce' ) . '</th><th>' . esc_html__( 'Base giuridica (art. 6 GDPR)', 'nexus-commerce' ) . '</th></tr></thead><tbody>'
		. '<tr><td>' . esc_html__( 'Erogazione dei servizi e gestione degli ordini', 'nexus-commerce' ) . '</td><td>' . esc_html__( 'Esecuzione di un contratto (art. 6.1.b)', 'nexus-commerce' ) . '</td></tr>'
		. '<tr><td>' . esc_html__( 'Adempimenti contabili e fiscali', 'nexus-commerce' ) . '</td><td>' . esc_html__( 'Obbligo legale (art. 6.1.c)', 'nexus-commerce' ) . '</td></tr>'
		. '<tr><td>' . esc_html__( 'Misurazione anonima del traffico (statistiche)', 'nexus-commerce' ) . '</td><td>' . esc_html__( 'Consenso (art. 6.1.a) — categoria Statistiche', 'nexus-commerce' ) . '</td></tr>'
		. '<tr><td>' . esc_html__( 'Marketing, remarketing e pubblicità personalizzata', 'nexus-commerce' ) . '</td><td>' . esc_html__( 'Consenso (art. 6.1.a) — categoria Marketing', 'nexus-commerce' ) . '</td></tr>'
		. '<tr><td>' . esc_html__( 'Caricamento di contenuti esterni (mappe, video)', 'nexus-commerce' ) . '</td><td>' . esc_html__( 'Consenso (art. 6.1.a) — categoria Contenuti esterni', 'nexus-commerce' ) . '</td></tr>'
		. '</tbody></table>';

	$html .= '<h2>' . esc_html__( '4. Cookie e tracciamento', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Questo sito adotta un banner di consenso (CMP) che blocca ogni tecnologia di tracciamento fino al rilascio del consenso. Le categorie di cookie sono:', 'nexus-commerce' ) . '</p>';
	$html .= '<ul>' . $categories_summary . '</ul>';
	$html .= '<p>' . sprintf(
		/* translators: %s: link alla Cookie Policy. */
		esc_html__( 'L\'elenco completo dei cookie è disponibile nella %s.', 'nexus-commerce' ),
		nxc_legal_doc_link( 'cookie', __( 'Cookie Policy', 'nexus-commerce' ) )
	) . '</p>';

	$html .= '<h2>' . esc_html__( '5. Destinatari e responsabili del trattamento', 'nexus-commerce' ) . '</h2>';
	$html .= '<ul>'
		. '<li>' . esc_html__( 'Fornitore di hosting e servizi server del sito.', 'nexus-commerce' ) . '</li>'
		. '<li>' . esc_html__( 'Processori di pagamento (es. Stripe, PayPal, bonifico): agiscono in qualità di responsabili o titolari autonomi.', 'nexus-commerce' ) . '</li>'
		. '<li>' . esc_html__( 'Google (Analytics, Maps) e Meta (Facebook/Instagram), solo previo consenso alle categorie corrispondenti.', 'nexus-commerce' ) . '</li>'
		. '</ul>';

	// Sezione 6: trasferimenti extra-UE. Citiamo solo i servizi realmente
	// configurati nel tab Tracking, per non dichiarare trasferimenti inutili.
	$tracking = function_exists( 'nxc_tracking_get_settings' ) ? nxc_tracking_get_settings() : array();
	$extra_eu_services = array();
	if ( '' !== trim( (string) ( $tracking['ga4_measurement_id'] ?? '' ) ) ) {
		$extra_eu_services[] = 'Google Analytics (Google LLC, USA)';
	}
	if ( '' !== trim( (string) ( $tracking['meta_pixel_id'] ?? '' ) ) ) {
		$extra_eu_services[] = 'Meta Pixel / Facebook (Meta Platforms, Inc., USA)';
	}
	if ( '' !== trim( (string) ( $tracking['google_ads_conversion_id'] ?? '' ) ) ) {
		$extra_eu_services[] = 'Google Ads (Google LLC, USA)';
	}

	$html .= '<h2>' . esc_html__( '6. Trasferimento dei dati verso paesi terzi', 'nexus-commerce' ) . '</h2>';
	if ( $extra_eu_services ) {
		$html .= '<p>' . esc_html__( 'Alcuni dei servizi utilizzati da questo sito hanno sede fuori dall\'Unione Europea e comportano un trasferimento dei dati personali verso paesi terzi (artt. 44-49 GDPR):', 'nexus-commerce' ) . '</p>';
		$html .= '<ul>';
		foreach ( $extra_eu_services as $svc ) {
			$html .= '<li>' . esc_html( $svc ) . '</li>';
		}
		$html .= '</ul>';
		$html .= '<p>' . esc_html__( 'Tali trasferimenti sono garantiti da: (i) le Clausole Contrattuali Standard adottate dalla Commissione europea (decisione 2021/914), incluse nei Data Processing Agreement dei fornitori; (ii) per i trasferimenti verso gli Stati Uniti, l\'adesione dei fornitori al EU-U.S. Data Privacy Framework o a frameworks equivalenti. I dati non vengono ulteriormente trasferiti o accessibile da autorità pubbliche di paesi terzi se non nei limiti di legge.', 'nexus-commerce' ) . '</p>';
	} else {
		$html .= '<p>' . esc_html__( 'I dati personali trattati tramite questo sito sono prevalentemente trattati all\'interno dell\'Unione Europea. Qualora vengano attivati servizi di tracciamento o analisi con server extra-UE (es. Google Analytics, Meta Pixel), la presente sezione sarà aggiornata a indicare i trasferimenti verso paesi terzi e le garanzie adottate (Clausole Contrattuali Standard, art. 46 GDPR).', 'nexus-commerce' ) . '</p>';
	}
	$html .= '<p>' . sprintf(
		/* translators: %s: link alla Cookie Policy. */
		esc_html__( 'Per l\'elenco dei cookie impostati da questi servizi consultate la %s.', 'nexus-commerce' ),
		nxc_legal_doc_link( 'cookie', __( 'Cookie Policy', 'nexus-commerce' ) )
	) . '</p>';

	$html .= '<h2>' . esc_html__( '7. Conservazione dei dati', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . sprintf(
		/* translators: %s: mesi di conservazione del registro consensi. */
		esc_html__( 'I dati di ordine sono conservati per gli adempimenti fiscali di legge (10 anni). Il registro dei consensi cookie è conservato per %s mesi e poi eliminato automaticamente.', 'nexus-commerce' ),
		esc_html( (string) $retention )
	) . '</p>';

	$html .= '<h2>' . esc_html__( '8. Diritti dell\'interessato', 'nexus-commerce' ) . '</h2>';
	$html .= '<ul>'
		. '<li>' . esc_html__( 'Accesso, rettifica, cancellazione, limitazione e portabilità dei dati (artt. 15-20 GDPR).', 'nexus-commerce' ) . '</li>'
		. '<li>' . esc_html__( 'Opposizione al trattamento e revoca del consenso in qualsiasi momento (artt. 7.3 e 21 GDPR): è sempre possibile modificare le preferenze cookie dal banner o dal link "Gestisci cookie".', 'nexus-commerce' ) . '</li>'
		. '<li>' . esc_html__( 'Revoca del consenso al trattamento dei dati per finalità di marketing.', 'nexus-commerce' ) . '</li>'
		. '</ul>';
	$html .= '<p>' . sprintf(
		/* translators: %s: email di contatto. */
		esc_html__( 'Per esercitare i vostri diritti scrivete a %s. Avete inoltre il diritto di proporre reclamo al Garante per la protezione dei dati personali (www.garanteprivacy.it).', 'nexus-commerce' ),
		'' !== $settings['email'] ? '<a href="mailto:' . esc_attr( $settings['email'] ) . '">' . esc_html( $settings['email'] ) . '</a>' : esc_html__( 'l\'indirizzo email indicato sopra', 'nexus-commerce' )
	) . '</p>';

	$html .= '<h2>' . esc_html__( '9. Modifiche alla presente policy', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'La presente policy può essere soggetta a modifiche. La versione vigente è quella pubblicata su questa pagina; il banner cookie segnala automaticamente le modifiche rilevanti alla versione accettata.', 'nexus-commerce' ) . '</p>';

	return $html;
}

/**
 * Genera l'HTML della Cookie Policy.
 *
 * @return string
 */
function nxc_generate_cookie_policy_html(): string {
	$settings   = nxc_legal_get_settings();
	$date       = esc_html( wp_date( get_option( 'date_format' ) ) );

	$html  = '<h1>' . esc_html( $settings['cookie_title'] ) . '</h1>';
	$html .= nxc_legal_generated_note();
	$html .= '<p><em>' . sprintf( esc_html__( 'Ultimo aggiornamento: %s', 'nexus-commerce' ), $date ) . '</em></p>';

	$html .= '<h2>' . esc_html__( 'Cosa sono i cookie', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'I cookie sono piccoli file di testo salvati dal browser. Questo sito utilizza anche tecnologie simili (localStorage, pixel, fingerprinting di sessione) rientranti nella stessa disciplina. Nessun cookie di profilazione è attivo prima del vostro consenso.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( 'Come gestire le preferenze', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Al primo accesso appare un banner con le categorie di cookie. Potete accettare, rifiutare o personalizzare; le preferenze sono modificabili e revocabili in qualsiasi momento tramite il link "Gestisci cookie" presente nel sito.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( 'Cookie utilizzati da questo sito', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Le tabelle seguenti elencano i cookie per categoria. I cookie delle categorie diverse dai tecnici/necessari sono attivi solo in presenza del consenso corrispondente.', 'nexus-commerce' ) . '</p>';

	foreach ( nxc_cmp_category_labels() as $key => $cat ) {
		$html .= '<h3>' . esc_html( $cat['label'] ) . '</h3>';
		$html .= '<p>' . esc_html( $cat['desc'] ) . '</p>';
		$table  = nxc_legal_cookie_table_for_category( $key );
		$html .= ( '' !== $table ) ? $table : '<p><em>' . esc_html__( 'Nessun cookie registrato.', 'nexus-commerce' ) . '</em></p>';
	}

	$html .= '<h2>' . esc_html__( 'Cookie di terze parti e informative esterne', 'nexus-commerce' ) . '</h2>';
	$html .= '<ul>'
		. '<li><a href="https://policies.google.com/privacy" rel="noopener nofollow" target="_blank">Google (Analytics, Maps, Ads)</a></li>'
		. '<li><a href="https://www.facebook.com/privacy/policy/" rel="noopener nofollow" target="_blank">Meta (Facebook/Instagram)</a></li>'
		. '<li><a href="https://policies.google.com/technologies/partner-sites" rel="noopener nofollow" target="_blank">Partner Google</a></li>'
		. '</ul>';

	$html .= '<h2>' . esc_html__( 'Policy completa', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . sprintf(
		/* translators: %s: URL della Privacy Policy. */
		esc_html__( 'Per il trattamento dei dati personali in generale consultate la %s.', 'nexus-commerce' ),
		nxc_legal_doc_link( 'privacy', __( 'Privacy Policy', 'nexus-commerce' ) )
	) . '</p>';

	return $html;
}

/**
 * Genera l'HTML delle Condizioni di Vendita.
 *
 * @return string
 */
function nxc_generate_terms_html(): string {
	$settings = nxc_legal_get_settings();
	$general  = function_exists( 'nxc_get_general_settings' ) ? nxc_get_general_settings() : array();
	$date     = esc_html( wp_date( get_option( 'date_format' ) ) );

	$free_threshold = isset( $general['shipping_free_threshold'] ) ? (float) $general['shipping_free_threshold'] : 0.0;

	$html  = '<h1>' . esc_html( $settings['terms_title'] ) . '</h1>';
	$html .= nxc_legal_generated_note();
	$html .= '<p><em>' . sprintf( esc_html__( 'Ultimo aggiornamento: %s', 'nexus-commerce' ), $date ) . '</em></p>';

	$html .= '<h2>' . esc_html__( '1. Parti e definizioni', 'nexus-commerce' ) . '</h2>';
	$html .= nxc_legal_company_block();
	$html .= '<p>' . esc_html__( 'di seguito "Venditore", e il soggetto che acquista tramite il sito, "Cliente".', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '2. Oggetto', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Le presenti regole disciplinano la vendita dei prodotti offerti tramite questo sito WooCommerce. Ogni ordine è soggetto ad accettazione da parte del Venditore.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '3. Ordini e prezzi', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'I prezzi sono indicati nel carrello in EUR, IVA inclusa ove applicabile, esclusa la spesa di spedizione se diversa. Il prezzo esposto ha valore vincolante solo dopo conferma d\'ordine.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '4. Pagamento', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'I pagamenti sono gestiti dai processori abilitati nel checkout (carte, portafogli digitali, PayPal, bonifico, contrassegno). Il Venditore non vede né memorizza i dati della carta.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '5. Spedizione e consegna', 'nexus-commerce' ) . '</h2>';
	if ( $free_threshold > 0 ) {
		// wc_price esiste solo con WooCommerce attivo: fallback formattato.
		$threshold_str = function_exists( 'wc_price' )
			? wp_strip_all_tags( wc_price( $free_threshold ) )
			: number_format( $free_threshold, 2, ',', '.' ) . ' EUR';
		$html .= '<p>' . sprintf(
			/* translators: %s: soglia spedizione gratuita. */
			esc_html__( 'La spedizione è gratuita per ordini di almeno %s; sotto tale soglia si applicano le spese indicate in carrello.', 'nexus-commerce' ),
			esc_html( $threshold_str )
		) . '</p>';
	}
	$html .= '<p>' . esc_html__( 'Le consegne sono effettuate dai corrieri indicati in carrello. I tempi sono stimati e decorrono dalla conferma del pagamento.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '6. Diritto di recesso', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Ai sensi degli artt. 52-59 del D.Lgs. 206/2005 (Codice del Consumo), il Cliente ha diritto di recedere dall\'acquisto entro 14 giorni dalla ricezione della merce, senza necessità di motivazione, comunicando la volontà di recedere tramite i contatti indicati. La restituzione avviene a spese del Cliente; il rimborso avviene entro 14 giorni dal ricevimento del reso o dalla prova della spedizione, con lo stesso metodo di pagamento usato per l\'acquisto.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '7. Garanzia e reclami', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'I prodotti sono coperti dalla garanzia legale di conformità (artt. 128-135 Codice del Consumo) per i difetti esistenti al momento della consegna. Per reclami contattare il Venditore via email.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '8. Rimborsi', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'In caso di reso accettato o di prodotto difettoso, il rimborso è effettuato con le stesse modalità di pagamento dell\'ordine.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '9. Privacy e cookie', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . sprintf(
		/* translators: 1: URL privacy policy, 2: URL cookie policy. */
		esc_html__( 'Il trattamento dei dati personali è disciplinato dalla %1$s e dall\'uso dei cookie dalla %2$s.', 'nexus-commerce' ),
		nxc_legal_doc_link( 'privacy', __( 'Privacy Policy', 'nexus-commerce' ) ),
		nxc_legal_doc_link( 'cookie', __( 'Cookie Policy', 'nexus-commerce' ) )
	) . '</p>';

	$html .= '<h2>' . esc_html__( '10. Legge applicabile e foro', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Le presenti condizioni sono regolate dalla legge italiana. Per qualsiasi controversia è competente in via esclusiva il Foro della sede del Venditore, salvi i diritti del consumatore di adire il foro del proprio luogo di residenza ai sensi di legge.', 'nexus-commerce' ) . '</p>';

	return $html;
}

/**
 * Crea o aggiorna la pagina WordPress di un tipo legale.
 *
 * @param string $type privacy | cookie | terms | refund.
 * @return int|WP_Error ID del post oppure WP_Error.
 */
function nxc_legal_generate_page( string $type ) {
	$generators = array(
		'privacy' => 'nxc_generate_privacy_policy_html',
		'cookie'  => 'nxc_generate_cookie_policy_html',
		'terms'   => 'nxc_generate_terms_html',
		'refund'  => 'nxc_generate_refund_html',
	);

	if ( ! isset( $generators[ $type ] ) ) {
		return new WP_Error( 'nxc_legal_bad_type', __( 'Tipo di pagina non valido.', 'nexus-commerce' ) );
	}

	$settings = nxc_legal_get_settings();
	$map      = nxc_legal_page_option_map();

	$defaults = nxc_legal_get_defaults();
	$title    = (string) $settings[ $type . '_title' ];
	if ( '' === trim( $title ) ) {
		$title = (string) $defaults[ $type . '_title' ];
	}

	$status = ( 'draft' === $settings['page_status'] ) ? 'draft' : 'publish';

	$html = call_user_func( $generators[ $type ] );
	// Filtro di sicurezza: il contenuto è generato dal tema ma passa comunque
	// dal kses per drop di qualsiasi tag/attributo non atteso.
	$html = wp_kses_post( $html );

	$post_args = array(
		'post_type'    => 'page',
		'post_title'   => $title,
		'post_content' => $html,
		'post_status'  => $status,
	);

	$id = (int) get_option( $map[ $type ], 0 );

	if ( $id > 0 && 'page' === get_post_type( $id ) ) {
		$post_args['ID'] = $id;
		$result          = wp_update_post( $post_args, true );
	} else {
		$result = wp_insert_post( $post_args, true );
	}

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	update_option( $map[ $type ], (int) $result );

	return (int) $result;
}

/**
 * Genera l'HTML della pagina "Rimborso e Reso" (diritto di recesso).
 *
 * Allineata al Codice del Consumo (D.Lgs. 206/2005, artt. 52-59) e al
 * modello di ripensamento della Decisione di esecuzione (UE) 2014/312/EU.
 * Per la risoluzione stragiudiziale riflette lo stato normativo vigente:
 * la piattaforma ODR europea è stata dismessa il 20 luglio 2025 (Regolamento
 * (UE) 2024/3228), quindi NON va linkata; si cita l'elenco degli organismi
 * pubblicato dalla Commissione europea.
 *
 * @return string
 */
function nxc_generate_refund_html(): string {
	$settings = nxc_legal_get_settings();
	$c        = nxc_legal_company_data();
	$date     = esc_html( wp_date( get_option( 'date_format' ) ) );

	$html  = '<h1>' . esc_html( $settings['refund_title'] ) . '</h1>';
	$html .= nxc_legal_generated_note();
	$html .= '<p><em>' . sprintf( esc_html__( 'Ultimo aggiornamento: %s', 'nexus-commerce' ), $date ) . '</em></p>';

	$html .= '<p>' . esc_html__( 'Questa pagina descrive come esercitare il diritto di recesso, come funzionano il rimborso e la restituzione dei beni acquistati online, ai sensi del Codice del Consumo (D.Lgs. 206/2005, artt. 52 e seguenti) e della Direttiva 2011/83/UE sui diritti dei consumatori nei contratti a distanza.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '1. Diritto di recesso', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Hai il diritto di recedere dal contratto, senza necessità di fornire giustificazioni e senza penalità, entro quattordici giorni dal giorno in cui tu o un terzo da te designato (diverso dal vettore) abbiamo ricevuto i beni (art. 52 del Codice del Consumo).', 'nexus-commerce' ) . '</p>';
	$html .= '<p>' . esc_html__( 'Per i contratti di servizi il termine di quattordici giorni decorre dalla conclusione del contratto; se acquisti più beni consegnati in momenti diversi, dal ricevimento dell\'ultimo bene; per i contratti con prestazioni periodiche o di durata indeterminata, dalla conclusione del contratto.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '2. Come esercitare il diritto di recesso', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Per esercitare il diritto di recesso devi comunicare la tua decisione al Venditore mediante una dichiarazione esplicita (ad esempio una lettera, un\'email o una PEC). In fondo a questa pagina trovi un modello di recesso, ma il suo uso non è obbligatorio: è valida qualsiasi dichiarazione con cui manifesti in modo chiaro la tua decisione di recedere.', 'nexus-commerce' ) . '</p>';

	// Recapiti del venditore per la comunicazione di recesso.
	$contact_lines = array();
	if ( '' !== $c['name'] ) {
		$contact_lines[] = esc_html( $c['name'] );
	}
	if ( '' !== $c['address'] ) {
		$contact_lines[] = esc_html( $c['address'] );
	}
	$city_line = trim( esc_html( $c['zip'] . ' ' . $c['city'] ) );
	if ( '' !== $city_line ) {
		$contact_lines[] = $city_line;
	}
	if ( '' !== $c['country'] ) {
		$contact_lines[] = esc_html( $c['country'] );
	}
	if ( '' !== $c['pec'] ) {
		$contact_lines[] = sprintf( esc_html__( 'PEC: %s', 'nexus-commerce' ), esc_html( $c['pec'] ) );
	}
	if ( '' !== $c['email'] ) {
		$contact_lines[] = sprintf( esc_html__( 'Email: %s', 'nexus-commerce' ), esc_html( $c['email'] ) );
	}
	if ( '' !== $c['phone'] ) {
		$contact_lines[] = sprintf( esc_html__( 'Telefono: %s', 'nexus-commerce' ), esc_html( $c['phone'] ) );
	}
	if ( $contact_lines ) {
		$html .= '<p>' . esc_html__( 'La comunicazione può essere inviata ai seguenti recapiti:', 'nexus-commerce' ) . '</p>';
		$html .= '<p>' . implode( '<br>', $contact_lines ) . '</p>';
	}

	$html .= '<h2>' . esc_html__( '3. Restituzione dei beni', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'In caso di recesso devi restituire i beni al Venditore senza alcun ritardo ingiustificato e comunque entro quattordici giorni dalla data di comunicazione della tua decisione di recedere (art. 55 del Codice del Consumo).', 'nexus-commerce' ) . '</p>';
	$html .= '<p>' . esc_html__( 'Le spese dirette di restituzione sono a tuo carico se il Venditore ne ha informato preventivamente; in caso contrario sono a suo carico. Il Venditore può trattenere il rimborso fino a quando non ha ricevuto la restituzione dei beni o non hai fornito una prova dell\'avvenuta restituzione, scegliendo il metodo di prova più celere a seconda del caso.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '4. Rimborso', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Il Venditore rimborsa tutti i pagamenti ricevuti, comprese le spese di consegna iniziale, entro quattordici giorni dal giorno in cui ha ricevuto la comunicazione della tua decisione di recedere (art. 54 del Codice del Consumo).', 'nexus-commerce' ) . '</p>';
	$html .= '<p>' . esc_html__( 'Il rimborso è effettuato tramite lo stesso metodo di pagamento utilizzato per l\'acquisto originario, salvo espressa diversa convenzione tra te e il Venditore; in ogni caso non possono essere addebitate commissioni.', 'nexus-commerce' ) . '</p>';
	$html .= '<p>' . esc_html__( 'Se per il trasporto avevi scelto un metodo di consegna diverso dal più economico tra quelli offerti dal Venditore, il rimborso comprende soltanto il costo della consegna standard più economica.', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '5. Diminuzione di valore dei beni', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'In caso di recesso puoi manipolare i beni soltanto nella misura e con l\'attenzione necessarie per stabilirne la natura, le caratteristiche e il funzionamento. Per ogni ulteriore manipolazione che riduce il valore del bene sei tenuto a un risarcimento proporzionale (art. 57 del Codice del Consumo).', 'nexus-commerce' ) . '</p>';

	$html .= '<h2>' . esc_html__( '6. Eccezioni al diritto di recesso', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Il diritto di recesso non si applica, in particolare, ai seguenti casi previsti dall\'art. 59 del Codice del Consumo:', 'nexus-commerce' ) . '</p>';
	$html .= '<ul>';
	$html .= '<li>' . esc_html__( 'beni realizzati secondo le tue specifiche o chiaramente personalizzati;', 'nexus-commerce' ) . '</li>';
	$html .= '<li>' . esc_html__( 'beni sigillati non idonei alla restituzione per motivi di tutela della salute o di protezione dell\'igiene, una volta sbloccata la chiusura sigillata;', 'nexus-commerce' ) . '</li>';
	$html .= '<li>' . esc_html__( 'beni sigillati audio-video o di software informatico, una volta sbloccata la chiusura sigillata;', 'nexus-commerce' ) . '</li>';
	$html .= '<li>' . esc_html__( 'giornali, periodici o riviste, esclusi gli abbonamenti;', 'nexus-commerce' ) . '</li>';
	$html .= '<li>' . esc_html__( 'beni che, per loro natura, possono deteriorarsi o scadere rapidamente;', 'nexus-commerce' ) . '</li>';
	$html .= '<li>' . esc_html__( 'beni il cui prezzo può essere soggetto a fluttuazioni del mercato finanziario che il Venditore non è in grado di controllare;', 'nexus-commerce' ) . '</li>';
	$html .= '<li>' . esc_html__( 'servizi di alloggio, di trasporto, di ristorazione o di svago, quando il contratto prevede date o prestazioni di calendario specifiche.', 'nexus-commerce' ) . '</li>';
	$html .= '</ul>';

	$html .= '<h2>' . esc_html__( '7. Contenuti digitali', 'nexus-commerce' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Per i contenuti digitali non forniti su un supporto materiale hai il diritto di recedere entro quattordici giorni dalla conclusione del contratto; il diritto di recesso si estingue se l\'esecuzione del contratto inizia con il tuo consenso preventivo esplicito e con la tua presa d\'atto di perdere il diritto di recesso (art. 58 del Codice del Consumo).', 'nexus-commerce' ) . '</p>';

	// Numerazione dinamica delle sezioni successive alla 7.
	$section = 8;

	// Resi volontari: sezione commerciale FACOLTATIVA (opt-in dall'admin).
	if ( ! empty( $settings['returns_enabled'] ) ) {
		$html .= '<h2>' . sprintf( esc_html__( '%d. Resi volontari del negozio', 'nexus-commerce' ), $section ) . '</h2>';
		$html .= '<p>' . sprintf(
			esc_html__( 'Oltre al diritto di recesso previsto dalla legge, il Venditore accetta la restituzione dei beni per resi volontari entro %d giorni dalla consegna. Per avviare il reso contatta il Venditore ai recapiti indicati in questa pagina.', 'nexus-commerce' ),
			(int) $settings['returns_days']
		) . '</p>';
		if ( '' !== trim( (string) $settings['returns_note'] ) ) {
			$html .= '<p>' . esc_html( $settings['returns_note'] ) . '</p>';
		}
		$section++;
	}

	$html .= '<h2>' . sprintf( esc_html__( '%d. Risoluzione stragiudiziale delle controversie', 'nexus-commerce' ), $section ) . '</h2>';
	$html .= '<p>' . esc_html__( 'In caso di controversia relativa a un contratto concluso a distanza puoi chiedere l\'ausilio degli organismi di risoluzione stragiudiziale delle controversie dei consumatori (ADR) attivi nel Paese dell\'Unione Europea in cui risiedi. Si ricorda che la piattaforma europea ODR per la risoluzione online delle controversie è stata dismessa il 20 luglio 2025 (Regolamento (UE) 2024/3228): l\'elenco aggiornato degli organismi di risoluzione delle controversie è pubblicato dalla Commissione europea all\'indirizzo', 'nexus-commerce' )
		. ' <a href="' . esc_url( 'https://consumer-redress.ec.europa.eu/dispute-resolution-bodies' ) . '" rel="noopener" target="_blank">consumer-redress.ec.europa.eu</a>.</p>';
	$html .= '<p>' . esc_html__( 'Puoi inoltre rivolgerti gratuitamente ai Centri Europei dei Consumatori (Rete ECC) del tuo Paese per ricevere informazioni e assistenza nella risoluzione delle controversie transfrontaliere.', 'nexus-commerce' ) . '</p>';

	$vendor_label = '' !== $c['name'] ? $c['name'] : '[Venditore]';
	$vendor_addr  = trim( implode( ', ', array_filter( array( $c['address'], trim( $c['zip'] . ' ' . $c['city'] ), $c['country'] ) ) ) );
	$vendor_addr  = '' !== $vendor_addr ? $vendor_addr : '[indirizzo del venditore]';

	$html .= '<h2>' . sprintf( esc_html__( '%d. Modello di recesso', 'nexus-commerce' ), $section + 1 ) . '</h2>';
	$html .= '<p>' . esc_html__( 'Per esercitare il diritto di recesso puoi utilizzare il seguente modello, ispirato alla Decisione di esecuzione (UE) 2014/312/EU della Commissione:', 'nexus-commerce' ) . '</p>';
	$html .= '<blockquote>'
		. esc_html( sprintf( __( 'Spett.le %1$s, sede legale %2$s', 'nexus-commerce' ), $vendor_label, $vendor_addr ) ) . '<br><br>'
		. esc_html__( 'Oggetto: comunicazione di recesso dal contratto', 'nexus-commerce' ) . '<br><br>'
		. esc_html__( 'Il/La sottoscritto/a [nome e cognome] comunico la decisione di recedere dal contratto di vendita / di fornitura di servizi relativo a [descrizione dei beni o del servizio], acquistato/a il [data] e ricevuto/a il [data].', 'nexus-commerce' ) . '<br><br>'
		. esc_html__( 'Nome e cognome del consumatore: [•]', 'nexus-commerce' ) . '<br>'
		. esc_html__( 'Indirizzo del consumatore: [•]', 'nexus-commerce' ) . '<br>'
		. esc_html__( 'Data: [•]', 'nexus-commerce' ) . '<br>'
		. esc_html__( 'Firma (solo in caso di lettera cartacea): [•]', 'nexus-commerce' )
		. '</blockquote>';

	$html .= '<p>' . sprintf(
		/* translators: 1: link privacy policy, 2: link condizioni di vendita. */
		esc_html__( 'Per il trattamento dei tuoi dati personali consulta la %1$s; per le regole generali dell\'acquisto consulta le %2$s.', 'nexus-commerce' ),
		nxc_legal_doc_link( 'privacy', __( 'Privacy Policy', 'nexus-commerce' ) ),
		nxc_legal_doc_link( 'terms', __( 'Condizioni di Vendita', 'nexus-commerce' ) )
	) . '</p>';

	return $html;
}

/**
 * ---------------------------------------------------------------
 * 4. Handler admin-post (generazione + purge) e cron retention
 * ---------------------------------------------------------------
 */

/** Genera/aggiorna una pagina legale (form POST dalla pagina admin). */
function nxc_handle_generate_legal_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'nxc_legal_generate' );

	$type = isset( $_POST['page_type'] ) ? sanitize_key( wp_unslash( $_POST['page_type'] ) ) : '';
	$id   = nxc_legal_generate_page( $type );

	$back = admin_url( 'admin.php?page=nxc-legal-pages' );
	if ( is_wp_error( $id ) ) {
		wp_safe_redirect( add_query_arg( 'nxc_legal_error', $type, $back ) );
		exit;
	}
	wp_safe_redirect( add_query_arg( 'nxc_legal_done', $type, $back ) );
	exit;
}
add_action( 'admin_post_nxc_generate_legal_page', 'nxc_handle_generate_legal_page' );

/** Elimina i log consensi più vecchi della retention configurata. */
function nxc_legal_run_consent_purge(): int {
	$settings = nxc_legal_get_settings();
	$months   = (int) $settings['retention_months'];

	if ( $months <= 0 ) {
		return 0;
	}

	global $wpdb;
	$table = $wpdb->prefix . NXC_CONSENT_TABLE;

	// eslint-disable-next-line -- prepare obbligatorio; la tabella è prefissata.
	$cutoff = gmdate( 'Y-m-d H:i:s', time() - $months * 30 * DAY_IN_SECONDS );

	$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE timestamp < %s", $cutoff ) );

	return (int) $deleted;
}

/** Pulizia manuale dei log consensi (form POST dalla pagina admin). */
function nxc_handle_purge_consent_logs(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'nxc_legal_purge' );

	$deleted = nxc_legal_run_consent_purge();

	wp_safe_redirect( add_query_arg( 'nxc_purged', $deleted, admin_url( 'admin.php?page=nxc-legal-pages' ) ) );
	exit;
}
add_action( 'admin_post_nxc_purge_consent_logs', 'nxc_handle_purge_consent_logs' );

/** Pianifica la purga giornaliera dei log consensi. */
function nxc_legal_schedule_consent_purge(): void {
	if ( ! wp_next_scheduled( 'nxc_daily_consent_purge' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nxc_daily_consent_purge' );
	}
}
add_action( 'init', 'nxc_legal_schedule_consent_purge' );
add_action( 'nxc_daily_consent_purge', 'nxc_legal_run_consent_purge' );

/**
 * ---------------------------------------------------------------
 * 5. Pagina admin "Pagine legali"
 * ---------------------------------------------------------------
 */

/** Registra il sottomenu admin. */
function nxc_register_legal_pages_admin_page(): void {
	add_submenu_page(
		'nexus-commerce',
		esc_html__( 'Pagine legali', 'nexus-commerce' ),
		esc_html__( 'Pagine legali', 'nexus-commerce' ),
		'manage_options',
		'nxc-legal-pages',
		'nxc_render_legal_pages_admin_page'
	);
}
add_action( 'admin_menu', 'nxc_register_legal_pages_admin_page' );

/** Campo text della option legale. */
function nxc_render_legal_field( array $args ): void {
	$id    = isset( $args['id'] ) ? $args['id'] : '';
	$label = isset( $args['label'] ) ? $args['label'] : '';
	$settings = nxc_legal_get_settings();
	$val     = isset( $settings[ $id ] ) ? $settings[ $id ] : '';

	printf(
		'<tr><th scope="row"><label for="nxc-legal-%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="nxc-legal-%1$s" name="nxc_legal_settings[%1$s]" value="%3$s" />' . ( $label ? '<p class="description">%4$s</p>' : '' ) . '</td></tr>',
		esc_attr( $id ),
		esc_html( isset( $args['title'] ) ? $args['title'] : $label ),
		esc_attr( (string) $val ),
		esc_html( $label )
	);
}

/** Renderizza la pagina admin. */
function nxc_render_legal_pages_admin_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Accesso non autorizzato.', 'nexus-commerce' ) );
	}

	$settings = nxc_legal_get_settings();
	$map      = nxc_legal_page_option_map();

	// Notice post-redirect.
	$notice = '';
	if ( isset( $_GET['nxc_legal_done'] ) ) {
		$type = sanitize_key( wp_unslash( $_GET['nxc_legal_done'] ) );
		$id   = (int) get_option( $map[ $type ], 0 );
		/* translators: %s: tipo di pagina generata. */
		$notice = '<div class="notice notice-success is-dismissible"><p>' . sprintf(
			esc_html__( 'Pagina "%s" generata/aggiornata. Modifica il contenuto dalla pagina nel back-end o rigenera dopo aver cambiato le impostazioni.', 'nexus-commerce' ),
			esc_html( $settings[ $type . '_title' ] )
		) . ( $id ? ' <a href="' . esc_url( get_permalink( $id ) ) . '" target="_blank">' . esc_html__( 'Vedi pagina', 'nexus-commerce' ) . '</a>' : '' ) . '</p></div>';
	}
	if ( isset( $_GET['nxc_legal_error'] ) ) {
		$notice = '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Errore nella generazione della pagina: verifica i permessi e i log.', 'nexus-commerce' ) . '</p></div>';
	}
	if ( isset( $_GET['nxc_purged'] ) ) {
		$notice = '<div class="notice notice-success is-dismissible"><p>' . sprintf(
			/* translators: %d: numero di righe eliminate. */
			esc_html__( 'Purga completata: %d record di consenso eliminati.', 'nexus-commerce' ),
			absint( wp_unslash( $_GET['nxc_purged'] ) )
		) . '</p></div>';
	}

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Pagine legali — Nexus Commerce', 'nexus-commerce' ); ?></h1>
		<?php echo $notice; ?>

		<h2><?php esc_html_e( 'Dati aziendali per i documenti legali', 'nexus-commerce' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Questi dati alimentano Privacy Policy, Cookie Policy, Condizioni di Vendita e Rimborso e Reso. Se vuoti, ricadono sui campi "Generale & Brand" del pannello Nexus.', 'nexus-commerce' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'nxc_legal_group' ); ?>
			<table class="form-table" role="presentation">
				<tbody>
					<?php
					nxc_render_legal_field( array( 'id' => 'legal_name', 'title' => __( 'Ragione sociale', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'vat_number', 'title' => __( 'Partita IVA / CF', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'pec', 'title' => __( 'PEC', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'address', 'title' => __( 'Indirizzo', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'city', 'title' => __( 'Città', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'zip', 'title' => __( 'CAP', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'country', 'title' => __( 'Paese', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'email', 'title' => __( 'Email', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'phone', 'title' => __( 'Telefono', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'dpo_email', 'title' => __( 'Email DPO / Responsabile privacy', 'nexus-commerce' ), 'label' => '' ) );
					?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Pagine da generare', 'nexus-commerce' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<?php
					nxc_render_legal_field( array( 'id' => 'privacy_title', 'title' => __( 'Titolo pagina Privacy', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'cookie_title', 'title' => __( 'Titolo pagina Cookie Policy', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'terms_title', 'title' => __( 'Titolo pagina Condizioni di Vendita', 'nexus-commerce' ), 'label' => '' ) );
					nxc_render_legal_field( array( 'id' => 'refund_title', 'title' => __( 'Titolo pagina Rimborso e Reso', 'nexus-commerce' ), 'label' => '' ) );
					?>
					<tr>
						<th scope="row"><label for="nxc-legal-page_status"><?php esc_html_e( 'Stato delle pagine', 'nexus-commerce' ); ?></label></th>
						<td>
							<select id="nxc-legal-page_status" name="nxc_legal_settings[page_status]">
								<option value="publish" <?php selected( $settings['page_status'], 'publish' ); ?>><?php esc_html_e( 'Pubblicate', 'nexus-commerce' ); ?></option>
								<option value="draft" <?php selected( $settings['page_status'], 'draft' ); ?>><?php esc_html_e( 'Bozze (da rivedere)', 'nexus-commerce' ); ?></option>
							</select>
						</td>
					</tr>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Resi volontari (facoltativo)', 'nexus-commerce' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Aggiunge alla pagina "Rimborso e Reso" una sezione con la politica commerciale di resi del negozio, oltre al diritto di recesso di legge.', 'nexus-commerce' ); ?></p>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'Abilita resi volontari', 'nexus-commerce' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="nxc_legal_settings[returns_enabled]" value="1" <?php checked( ! empty( $settings['returns_enabled'] ) ); ?> />
							<?php esc_html_e( 'Mostra la sezione "Resi volontari" nella pagina Rimborso e Reso', 'nexus-commerce' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="nxc-legal-returns_days"><?php esc_html_e( 'Giorni per il reso volontario', 'nexus-commerce' ); ?></label></th>
					<td>
						<input type="number" min="1" max="60" id="nxc-legal-returns_days" name="nxc_legal_settings[returns_days]" value="<?php echo esc_attr( (string) $settings['returns_days'] ); ?>" />
						<p class="description"><?php esc_html_e( 'Giorni dalla consegna entro cui il negozio accetta resi volontari (1-60).', 'nexus-commerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="nxc-legal-returns_note"><?php esc_html_e( 'Note sulla procedura di reso', 'nexus-commerce' ); ?></label></th>
					<td>
						<input type="text" class="large-text" id="nxc-legal-returns_note" name="nxc_legal_settings[returns_note]" value="<?php echo esc_attr( (string) $settings['returns_note'] ); ?>" />
						<p class="description"><?php esc_html_e( 'Testo facoltativo con la procedura di reso o chi sostiene le spese (es. "La spedizione di reso è a carico del cliente").', 'nexus-commerce' ); ?></p>
					</td>
				</tr>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Conservazione registro consensi', 'nexus-commerce' ); ?></h2>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="nxc-legal-retention"><?php esc_html_e( 'Mesi di conservazione', 'nexus-commerce' ); ?></label></th>
						<td>
							<input type="number" min="0" max="120" id="nxc-legal-retention" name="nxc_legal_settings[retention_months]" value="<?php echo esc_attr( (string) $settings['retention_months'] ); ?>" />
							<p class="description"><?php esc_html_e( '0 = mai eliminare. Default 24 mesi (limite di conservazione, art. 5 GDPR). La purga avviene automaticamente ogni giorno via WP-Cron.', 'nexus-commerce' ); ?></p>
						</td>
					</tr>
				</tbody>
			</table>

			<?php submit_button( __( 'Salva impostazioni legali', 'nexus-commerce' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'Generazione pagine', 'nexus-commerce' ); ?></h2>
		<p class="description"><?php esc_html_e( 'La generazione usa dati aziendali, categorie cookie del CMP e servizi di tracking configurati. Rigenerare sovrascrive eventuali modifiche manuali al contenuto.', 'nexus-commerce' ); ?></p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Pagina', 'nexus-commerce' ); ?></th>
					<th><?php esc_html_e( 'Stato', 'nexus-commerce' ); ?></th>
					<th><?php esc_html_e( 'Azioni', 'nexus-commerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( array( 'privacy', 'cookie', 'terms', 'refund' ) as $type ) :
					$id    = (int) get_option( $map[ $type ], 0 );
					$exists = $id > 0 && 'page' === get_post_type( $id );
					?>
				<tr>
					<td><?php echo esc_html( $settings[ $type . '_title' ] ); ?></td>
					<td>
						<?php if ( $exists ) : ?>
							<a href="<?php echo esc_url( get_permalink( $id ) ); ?>" target="_blank"><?php echo esc_html( get_post_status( $id ) ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'Non generata', 'nexus-commerce' ); ?>
						<?php endif; ?>
					</td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Rigenerare la pagina? Le modifiche manuali al contenuto saranno sovrascritte.', 'nexus-commerce' ) ); ?>');">
							<input type="hidden" name="action" value="nxc_generate_legal_page" />
							<input type="hidden" name="page_type" value="<?php echo esc_attr( $type ); ?>" />
							<?php wp_nonce_field( 'nxc_legal_generate' ); ?>
							<button type="submit" class="button">
								<?php echo $exists ? esc_html__( 'Rigenera', 'nexus-commerce' ) : esc_html__( 'Genera', 'nexus-commerce' ); ?>
							</button>
						</form>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Registro cookie (usato nel banner e nella Cookie Policy)', 'nexus-commerce' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Categoria', 'nexus-commerce' ); ?></th>
					<th><?php esc_html_e( 'Cookie', 'nexus-commerce' ); ?></th>
					<th><?php esc_html_e( 'Titolare', 'nexus-commerce' ); ?></th>
					<th><?php esc_html_e( 'Durata', 'nexus-commerce' ); ?></th>
					<th><?php esc_html_e( 'Stato attuale', 'nexus-commerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$labels = nxc_cmp_category_labels();
				foreach ( nxc_cmp_get_cookie_registry() as $entry ) :
					$cat    = isset( $entry['category'] ) ? $entry['category'] : '';
					$status = nxc_cmp_cookie_status( $entry );
					?>
				<tr>
					<td><?php echo esc_html( isset( $labels[ $cat ] ) ? $labels[ $cat ]['label'] : $cat ); ?></td>
					<td><code><?php echo esc_html( implode( ', ', $entry['names'] ) ); ?></code></td>
					<td><?php echo esc_html( $entry['provider'] ); ?></td>
					<td><?php echo esc_html( $entry['duration'] ); ?></td>
					<td><?php echo esc_html( nxc_cmp_status_label( $status ) ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'Estendibile dal developer con il filter nxc_cookie_registry.', 'nexus-commerce' ); ?></p>

		<h2><?php esc_html_e( 'Purga registro consensi', 'nexus-commerce' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Eliminare ora i log consensi più vecchi della retention configurata?', 'nexus-commerce' ) ); ?>');">
			<input type="hidden" name="action" value="nxc_purge_consent_logs" />
			<?php wp_nonce_field( 'nxc_legal_purge' ); ?>
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Esegui purga adesso', 'nexus-commerce' ); ?></button>
		</form>
	</div>
	<?php
}

/**
 * ---------------------------------------------------------------
 * 6. Frontend: link legali nel footer + shortcode
 * ---------------------------------------------------------------
 */

/**
 * Nav con i link legali + pulsante "Gestisci cookie" (riapre il CMP).
 * Usata dal footer nativo del tema e dallo shortcode [nxc_legal_links]
 * (per i template Elementor Footer).
 *
 * @return string HTML
 */
function nxc_legal_footer_nav(): string {
	$items = array(
		'privacy' => __( 'Privacy Policy', 'nexus-commerce' ),
		'cookie'  => __( 'Cookie Policy', 'nexus-commerce' ),
		'terms'   => __( 'Condizioni di Vendita', 'nexus-commerce' ),
		'refund'  => __( 'Rimborso e Reso', 'nexus-commerce' ),
	);

	// Solo i link con una pagina effettivamente disponibile: se le pagine
	// non sono state generate il link viene omesso (non puntare alla home).
	$html = '';
	foreach ( $items as $type => $label ) {
		$url = nxc_get_legal_page_url( $type );
		if ( '' === $url ) {
			continue;
		}
		if ( '' === $html ) {
			$html = '<nav class="site-legal-links" aria-label="' . esc_attr__( 'Informative legali', 'nexus-commerce' ) . '"><ul>';
		}
		$html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
	}

	if ( '' === $html ) {
		return '';
	}

	$html .= '<li><button type="button" class="nxc-cmp-open">' . esc_html__( 'Gestisci cookie', 'nexus-commerce' ) . '</button></li>';
	$html .= '</ul></nav>';

	return $html;
}
add_shortcode( 'nxc_legal_links', 'nxc_legal_footer_nav' );