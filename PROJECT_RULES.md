# Specifiche Tecniche Tema WordPress + WooCommerce + Elementor Pro

## 1. Obiettivo e Architettura
Creare un tema WordPress/WooCommerce modulare, leggero e autosufficiente (slug: `nexus-commerce`, prefisso funzioni PHP: `nxc_`), progettato per lavorare con **Elementor Pro** senza dipendere da plugin esterni (niente Site Kit, JetEngine o plugin CMP di terze parti).

Struttura cartelle obbligatoria:
- `style.css` (header tema + CSS custom properties / Design Tokens)
- `functions.php` (solo `require` dei moduli in `/inc`)
- `header.php`, `footer.php`, `index.php`, `page.php` (HTML5 semantico + supporto `elementor_theme_do_location()`)
- `inc/setup.php` (supporto WooCommerce, Elementor, font locali `.woff2`, rimozione bloat WP)
- `inc/product-types.php` (estensione prodotti WooCommerce + metabox nativi + Dynamic Tags per Elementor Pro)
- `inc/elementor-widgets.php` (registrazione categoria custom `nexus-commerce` e caricamento condizionale asset)
- `inc/elementor-woocommerce.php` (location Elementor Pro, AJAX/REST carrello, shortcode `[nxc_free_shipping_bar]`)
- `inc/cmp-consent.php` (CMP nativa, Google Consent Mode v2, registro consensi DB, dashboard statistiche)
- `inc/tracking-datalayer.php` (GA4, GTM, Meta Pixel, CAPI + eventi e-commerce automatici)
- `inc/accessibility-gdpr.php` (WCAG 2.1 AA + blocco preventivo iframe/script di terze parti)
- `inc/performance.php` (bloat removal, asset optimization, lazy loading, preconnect domains via Customizer `nxc_preconnect_domains`)
- `inc/security-gdpr.php` (HTTP Security Headers, XML-RPC disabilitato, blocco enumerazione autori, checkout privacy fields)
- `inc/seo-schema.php` (JSON-LD Organization/WebSite/Product/BreadcrumbList, Open Graph, Twitter Cards)
- `inc/theme-options.php` (pannello admin unificato "Nexus Commerce" con 4 schede: Generale & Brand, GDPR & Consenso, Tracking & CAPI, Performance & Sicurezza)
- `inc/customizer.php` (sezione Customizer `nxc_performance` per preconnect domains)
- `inc/custom-header.php`, `inc/template-tags.php`, `inc/template-functions.php` (core WP)
- `inc/woocommerce.php` (compatibilità WooCommerce)
- `inc/jetpack.php` (compatibilità Jetpack, condizionale)
- `widgets/` (un file PHP per ogni widget Elementor custom)
- `woocommerce/` (solo override strettamente necessari)
- `assets/css/`, `assets/js/`, `assets/fonts/`

> **Stato implementazione (verificato sul codice, dic 2026):** i file `inc/product-types.php`, `inc/elementor-widgets.php`, `inc/accessibility-gdpr.php`, `inc/customizer.php`, `inc/template-tags.php`, `inc/woocommerce.php`, `inc/jetpack.php` e la cartella `widgets/` elencati sopra **non esistono** nel tema (spec non realizzate). Dove vive oggi quella funzionalità: blocco preventivo iframe/script di terze parti → `cmp-consent.php`; skip-link/accessibilità → `header.php` + `setup.php`; Customizer `nxc_performance` → `performance.php`; theme support core (WooCommerce, Elementor, custom-header/logo) → `setup.php`. Le tipologie prodotto della sezione 2 restano spec future. Mappa reale dei moduli: sezione 8.1.

## 8. Mappa Completa dei Moduli `inc/` e Eventi JS Custom

### 8.1 Moduli PHP (`inc/`)

| # | File | Opzioni/Setting | Funzioni principali |
|---|------|-----------------|---------------------|
| 1 | `setup.php` | — | Supporto Woo/Elementor, font locali, rimozione bloat; theme support `custom-header`/`custom-logo`/`title-tag`/`html5`/`post-thumbnails`, enqueue `skip-link-focus-fix.js` |
| 2 | `custom-header.php` | — | Callback del theme support `custom-header` (`nxc_header_style`, `nxc_admin_header_style`, `nxc_admin_header_image`); WP li aggancia automaticamente a `wp_head`/admin header: il file DEVE essere richiesto in `functions.php`, altrimenti ogni richiesta front-end va in fatal ("Call to undefined function") |
| 3 | `template-functions.php` | — | `nxc_the_posts_navigation()` — paginazione articoli usata da `index.php` |
| 4 | `cmp-consent.php` | Option `nxc_consent_settings` (array): `title`, `description`, `btn_accept`, `btn_reject`, `btn_customize`, `btn_close`, `btn_open`, `link_privacy`, `position`, `theme` + DB `$wpdb->prefix.nxc_consent_logs` + `{$wpdb->prefix}nxc_consent_sources` (creazione lazy con guard static + `SHOW TABLES`, `$charset` da `get_charset_collate()`, `TEXT NULL`; creata anche in attivazione tema) | Banner CMP, Google Consent Mode v2, registro consensi, statistiche. Cookie consenso `nxc_consent` (`NXC_CONSENT_COOKIE_NAME`): JSON `{categories:{analytics,marketing}, timestamp, ...}` URL-encoded, `httponly => false` (il JS deve leggerlo), set via `setcookie` + `rawurlencode`. Letture PHP: `nxc_cmp_get_cookie_consent()` (rawurldecode), `nxc_cmp_has_full_consent()`. Consent Mode v2 inline in `wp_head` priority 1: espone `window.nxcConsentData` ed emette `nxc:consentReady` PRIMA dei listener priority 5. |
| 5 | `tracking-datalayer.php` | Option `nxc_tracking_settings` (array): `gtm_container_id`, `ga4_measurement_id`, `google_ads_conversion_id`, `meta_pixel_id`, `meta_capi_token`, `ga4_api_secret`, `enable_server_side` | GTM/GA4/Meta Pixel/Google Ads, eventi e-commerce automatici, REST `/nxc/v1/track` (gated su consenso analytics, 403 altrimenti), CAPI (schema Graph API ufficiale `{data:[{event_name, event_time, event_id, action_source, event_source_url, user_data, custom_data}]}`) + GA4 Measurement Protocol (`api_secret` OBBLIGATORIO). **Meta Pixel:** il listener inline PHP (`wp_head` priority 5) è la fonte autoritativa per init + PageView (carica `fbe.js` solo con consenso marketing, espone `window.nxcPixelId`/`nxcGetPixelId()`/`nxc_fbq_raw`/`nxcBlockMetaPixel`). **Tracking frontend UNICO** nel modulo JS `assets/js/tracking-datalayer.js` (enqueued con `wp_localize_script('nxcTrackingConfig')`: `ajaxUrl`, `nonce`, `ga4Id`, `pixelId`, `serverSide`, `dataLayer` preprocessato da `nxc_get_frontend_tracking_data()`); lo script inline duplicato in `wp_head` è stato RIMOSSO. |
| 6 | `performance.php` | Theme mod `nxc_preconnect_domains` (Customizer `nxc_performance`) | Bloat removal, Woo asset optimization, LCP/fetchpriority, lazy loading, defer/async scripts |
| 7 | `security-gdpr.php` | Options: `nxc_privacy_page_id`, `nxc_terms_page_id`, `nxc_privacy_page_title`, `nxc_terms_page_title`, `nxc_privacy_policy_version`, `nxc_terms_policy_version` | HTTP Security Headers (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy), XML-RPC disabilitato, blocco enumerazione autori, checkout privacy checkbox |
| 8 | `seo-schema.php` | Option `nxc_general_settings`: `social_business_name`/`social_logo_url`/`social_phone`/`social_email` (→ name/logo Organization + ContactPoint telephone/email) e `social_facebook/twitter/instagram/linkedin/youtube` (→ sameAs; fallback retrocompat theme mod `nxc_social_*`) | JSON-LD Organization, WebSite + SearchAction, Product + Offer, BreadcrumbList, OG/Twitter fallback. Output solo se nessun plugin SEO esterno attivo (altrimenti solo fallback). Logo: opzione admin → `custom_logo` → site icon → home URL. |
| 9 | `variation-swatches.php` | Option `nxc_general_settings` (array: `enable_variation_swatches`), term-meta `nxc_swatch_type/color/color2/image/label/tooltip` | Sostituzione dropdown <select> WooCommerce con pulsanti swatch accessibili (colore/immagine/etichetta), admin term-fields, AJAX save immagine, WCAG 2.1 AA focus ring |
| 10 | `theme-options.php` | Options: `nxc_general_settings`, `nxc_consent_settings` (shared), `nxc_tracking_settings` (shared), `nxc_performance_settings` (array: `preconnect_domains`) | Admin page "Nexus Commerce" (slug: `nexus-commerce`), 4 tabs tecnici via `?page=nexus-commerce&tab=...`: Generale & Brand, GDPR & Consenso, Tracking & CAPI (incl. campo `ga4_api_secret`), Performance & Sicurezza. I moduli operativi/marketing (Newsletter, Recupero Carrelli, Analytics) hanno pagine sottomenu dedicate. Prefisso PHP `nxc_`, ABSPATH controllo, capability `manage_options`, nonce nativo WordPress Settings API (`settings_fields` / `register_setting`). Secret (API key/token) mai stampati nella form e preservati se l'input è vuoto. **Screen id dei sottomenu WP = `{parent}_page_{slug}`** (usato negli enqueue condizionali). |
| 11 | `legal-pages.php` | Option `nxc_legal_settings` (array: `legal_name`, `vat_number`, `pec`, `address`, `city`, `zip`, `country`, `email`, `phone`, `dpo_email`, `privacy_title`, `cookie_title`, `terms_title`, `refund_title`, `returns_enabled`, `returns_days`, `returns_note`, `page_status`, `retention_months`) + option ID pagina `nxc_privacy_page_id`/`nxc_cookie_page_id`/`nxc_terms_page_id`/`nxc_refund_page_id` (cron `nxc_daily_consent_purge` sulla tabella consensi) | Sottomenu "Pagine legali" (slug `nxc-legal-pages`, **richiamato DOPO `theme-options.php`** in functions.php: il sottomenu ha padre `nexus-commerce`) con 4 generatori: Privacy, Cookie, Condizioni di Vendita, Rimborso e Reso; registro cookie con stato; purga retention. `nxc_get_legal_page_url( $type )` restituisce `''` se la pagina non è generata (fallback `link_privacy` CMP solo per `privacy`): banner/footer nav/shortcode omettono i link vuoti; `nxc_legal_doc_link()` per i link interni ai documenti (anchor o testo semplice). Footer nav nativa + shortcode `[nxc_legal_links]`. **Rimborso e Reso**: D.Lgs. 206/2005 artt. 52-59 (recesso 14 gg, rimborso stesso metodo, eccezioni, contenuti digitali) + modello Decisione 2014/312/EU; NON linka la piattaforma ODR (dismessa il 20/07/2025, Reg. UE 2024/3228) ma l'elenco organismi `consumer-redress.ec.europa.eu`; sezione "Resi volontari" facoltativa (opt-in `returns_enabled` con `returns_days`/`returns_note`). |
| 12 | `newsletter.php` | Option `nxc_newsletter_settings` (array): `active_provider` (local/mailchimp/brevo/webhook), `api_key`, `list_id`, `webhook_url`, `consent_text` + DB `{$wpdb->prefix}nxc_newsletter_subscribers` + `{$wpdb->prefix}nxc_consent_logs` + `{$wpdb->prefix}nxc_consent_sources` | Shortcode `[nxc_newsletter_form]` (attr: `success_message`, `error_message`, `button_text`), REST `POST /wp-json/nxc/v1/newsletter` (nonce `wp_rest` via `X-WP-Nonce`), multi-provider dispatcher (Mailchimp API v3, Brevo v3, generic webhook, local DB), honeypot anti-spam, rate limiting (transient scritto SOLO dopo successo), consent logging, checkout checkbox, admin page "Newsletter" (sottomenu `nxc-newsletter` di `nexus-commerce`), header unificato h1 + `.nxc-page-subtitle`, sezioni "Provider & Configurazione" e "Stato Integrazioni" con `<h2>` + `.nxc-section-desc`, badge di stato pill (`.nxc-status-badge`). Sanitizzazione condivisa `nxc_newsletter_sanitize_settings()` (usata anche da theme-options); `api_key` vuota in input = mantieni quella esistente (mai sovrascritta con vuoto); messaggi REST JSON già tradotti con `__()` (niente doppio `esc_html`); risposta REST senza `'data' => $result` (non esporre payload del provider). Tabella: `status ENUM('subscribed','unsubscribed','bounced','pended')`, UNIQUE (email, provider, mailing_list_id). |
| 13 | `abandoned-cart.php` | Option `nxc_abandoned_cart_settings` (array): `enabled`, `recovery_window`, `max_reminders`, `email_subject`, `reminder_subject`; option `nxc_abandoned_cart_db_version` + DB `{$wpdb->prefix}nxc_abandoned_carts` (dbDelta su `after_switch_theme`, cleanup su `switch_theme`) | REST `POST /wp-json/nxc/v1/abandoned-cart/capture`, WP-CRON `nxc_process_abandoned_carts` (hourly), email con elenco prodotti, link recupero `?nxc_recover_token=TOKEN`, admin page "Recupero Carrelli" (sottomenu `nxc-abandoned-carts` di `nexus-commerce`), header unificato h1 + `.nxc-page-subtitle`, 3 sezioni ("Impostazioni Generali", "Email di Recupero", "Cron Status") con `<h2>` + `.nxc-section-desc`, badge di stato pill (`.nxc-status-badge`), enqueue `admin-options.css`. Salvataggio admin: `submit_button( $text, 'nxc_save_ab_settings' )` (2° arg = nome campo POST). **Subtotal carrello:** `wc_get_price_excluding_tax( $product, array('qty'=>$q) )` (float), MAI `WC_Cart::get_product_subtotal()` (restituisce HTML). **Hook ordine:** UNO solo = `woocommerce_checkout_order_processed` (NON anche `woocommerce_new_order`, che fire da `WC_Order_Data_Store_CPT::create()` prima che i meta siano persistiti). Status record: active/abandoned/recovered/unsubscribed. |
| 14 | `store-analytics.php` | Costanti: `NXC_ANALYTICS_TRANSIENT_PREFIX` = `nxc_analytics_data_v2_` (TTL 900s), `NXC_ANALYTICS_PERIODS` (7d, 30d, 90d, year) | Sottomenu "Analytics" (slug: `nxc-store-analytics`) sotto "Nexus Commerce", header unificato h1 + `.nxc-page-subtitle`, dashboard KPI (fatturato, ordini, AOV) con `.nxc-kpi-card` (card bianche ammesse SOLO per KPI), statistiche recupero carrelli + newsletter, top 5 prodotti, serie temporale ricavi (barre CSS), ultimi 10 ordini con link modifica, export CSV protetto, AJAX clear-cache, JS vanilla zero jQuery, HPOS-safe (`nxc_orders_table_name()` fallback wp_posts), enqueue `admin-options.css` + `store-analytics.css`. **Data layer:** `wc_get_orders()` + aggregazione PHP a batch (500/batch); UNICA eccezione SQL diretta: top-prodotti su `woocommerce_order_items`+`woocommerce_order_itemmeta` (meta `_qty`/`_line_total`) e tabelle custom tema. Cache transient invalidata su `woocommerce_new_order` / `woocommerce_order_status_changed`. CSV in streaming a batch + guardia formula injection `nxc_csv_guard()`; cliente = `get_formatted_billing_full_name()` con fallback email. |
| 15 | `elementor.php` | — | Location Elementor Pro Theme Builder (core + `single-product`/`product-archive`): caricato quando Elementor è attivo, INDIPENDENTE da WooCommerce. Dettagli in 10.6. |
| 16 | `elementor-woocommerce.php` | Shortcode `[nxc_free_shipping_bar]` (attr: `threshold`, `target_class`); soglia: attr shortcode > option `nxc_general_settings.shipping_free_threshold` > fallback subtotale+50 | AJAX/REST carrello (badge + add-to-cart feedback), asset WC UX, barra spedizione, fix canvas full-width. Soglia/subtotale SEMPRE con contesto `get_subtotal( 'edit' )` (float; la stringa HTML di `wc_price()` corrompe i calcoli — vedi 10.1). Le location Elementor Pro stanno in `elementor.php` (riga 15). |


> **Nota — allineamento al codice (dic 2026).** La tabella elencava in passato tre moduli **mai presenti** nel tema né nella storia git del repo: `product-types.php` (tipologie prodotto + Dynamic Tags — spec non realizzata, resta nella sezione 2), `elementor-widgets.php` (categoria widget custom) e `accessibility-gdpr.php` (funzionalità oggi distribuita: skip-link in `header.php` + `setup.php`, WCAG 2.1 AA nei componenti, blocco preventivo iframe/script di terze parti in `cmp-consent.php`). Righe rimosse e numerazione riallineata all'ordine di `require` in `functions.php`.
>
> **Caricamento condizionale** (gated in `functions.php`): `variation-swatches.php`, `abandoned-cart.php`, `store-analytics.php`, `elementor-woocommerce.php` solo con WooCommerce attivo; `elementor.php` solo con Elementor attivo. `legal-pages.php` DEVE seguire `theme-options.php` (il sottomenu ha padre `nexus-commerce`).

### 8.2 Eventi JS Custom
| Evento | Origine | Dettaglio |
|--------|---------|-----------|
| `nxc:consentReady` | `cmp-consent.php` (inline `wp_head` priority 1) | Detail: `{ consentCookie }` (oggetto consenso parseato dal cookie). Emesso PRIMA dei listener priority 5 (tracking). I moduli fanno comunque check immediato su `window.nxcConsentData`/cookie, perché l'evento può essere già passato. |
| `nxc:consentUpdated` | `cmp-consent.js` (al salvataggio preferenze) | Detail: `{ consentState, consentId, timestamp, policyVersion }` — la categoria è in `consentState` (NON `categories`; i consumer accettano entrambi per retrocompatibilità). |
| `nxc:cartUpdated` | `assets/js/wc-ux.js` | Due sorgenti: `source:'cart-badge-update'` (badge cambiato, detail `{ cartCount, prevCount, cartTotal, cartCurrency, cartUrl }`, SENZA `product`) e `source:'add-to-cart-click'` (AJAX riuscito, detail con `product: { product_id, product_name, price, currency, quantity, ... }` + `ajaxSuccess`). Il tracking usa solo gli eventi con `product`. |
| `nxc:newsletterSubscribed` | `newsletter.js` | Emitted quando un modulo newsletter va a buon fine (fetch POST `/wp-json/nxc/v1/newsletter`). Detail: `{ email, provider, timestamp }`. |

**Evento jQuery WooCommerce `added_to_cart`** (NON DOM): emesso da WC su `document.body` dopo inserimento AJAX riuscito — va agganciato con `jQuery(document.body).on('added_to_cart', ...)`, mai con `addEventListener`. È consumato da `wc-ux.js` (sync badge) e da `tracking-datalayer.js` (rete di sicurezza add_to_cart, con deduplicazione per `product_id` entro 3s per non duplicare il listener click).

## 2. Tipologie di Prodotto e Campi Extra (Zero Plugin Esterni)
Implementare in `inc/product-types.php` tab e campi meta nativi nella schermata Dati Prodotto di WooCommerce, salvati negli ordini ed esposti come **Elementor Pro Dynamic Tags**:
1. **Fisici (Semplici / Variabili):** Tabella ripetibile specifiche tecniche (con schema JSON-LD), tempi di spedizione stimati, badge promozionale, allegato PDF tecnico pre-acquisto.
2. **Digitali / Scaricabili:** Versione file, changelog, tipo licenza (Personale/Commerciale/Multi-sito), limiti attivazione, requisiti di sistema.
3. **Configurabili / Su misura:** Campi custom frontend (testo/incisione, upload file con validazione MIME, selettore materiali/dimensioni), sovrapprezzo dinamico via `woocommerce_before_calculate_totals`, giorni extra di lavorazione.
4. **Prenotazioni (Booking):** Durata slot, buffer, capacità massima per fascia, orari settimanali, date escluse, selettore slot frontend con blocco disponibilità in base agli ordini.
5. **Abbonamenti (Subscription):** Frequenza rinnovo (settimanale/mensile/annuale), durata totale, periodo di prova, quota di iscrizione iniziale (`sign-up fee`), sezione dedicata in "Il Mio Account".

## 3. CMP Integrata, Statistiche e Tracciamenti (GDPR + Consent Mode v2)
- **CMP Nativa (`inc/cmp-consent.php` + `assets/js/cmp-consent.js`):**
  - Banner personalizzabile dal pannello tema (colori, testi, posizione) con pulsanti di pari visibilità: **Accetta tutti**, **Rifiuta tutti**, **Personalizza**, più pulsante flottante di revoca.
  - Categorie granulari: `necessary`, `analytics` (`analytics_storage`), `marketing` (`ad_storage`, `ad_user_data`, `ad_personalization`).
  - Default `gtag('consent', 'default', { ... 'denied' })` in `<head>` prima di qualsiasi script.
  - Blocco preventivo di `<script type="text/plain" data-consent="...">` e iframe esterni finché non c'è consenso.
  - Tabella DB custom `{$wpdb->prefix}nxc_consent_logs` (UUID consenso, timestamp, versione policy, categorie accettate, hash IP) con pagina admin per statistiche (tasso accettazione, rifiuto, parziali).
- **Tracking Nativo (`inc/tracking-datalayer.php` + `assets/js/tracking-datalayer.js`):**
  - Pannello admin per inserire ID: GTM, GA4, Meta Pixel, Google Ads (Conversion ID), GA4 API Secret (obbligatorio per il forward server-side GA4 Measurement Protocol), Meta CAPI Token.
  - Eventi automatici con `event_id` univoco (UUID v4) per deduplicazione client/server: `view_item`, `add_to_cart` (click + bridge AJAX `added_to_cart` con dedup 3s), `begin_checkout`, `purchase` (anti-duplicato su refresh via `sessionStorage` + meta tag `order-data` iniettato dal PHP).
  - **Gating consenso a tre livelli** (allineati fra loro): push GA4 (`dataLayer`) richiede `analytics`; Meta Pixel richiede `marketing`; REST `/nxc/v1/track` risponde 403 senza `analytics`. Senza consenso NON si carica né si traccia nulla: il boot JS avviene solo su `nxc:consentReady`/`nxc:consentUpdated` oppure su cookie consenso già esistente.
  - **Meta Pixel — un'unica init:** il listener inline PHP (`nxc_inject_meta_pixel_listener`, `wp_head` priority 5) carica `fbe.js` SOLO con consenso marketing ed esegue `fbq('init')` + `fbq('track','PageView')`; il modulo JS NON ricarica né ri-inizializza il pixel (evita il DOUBLE PageView) e si limita agli eventi applicativi con `fbq('track', <evento>, <params>, {eventID})`, con coda + retry limitati (5s) se `fbe.js` non è ancora caricato.
  - **Server-side:** Meta CAPI con schema Graph API ufficiale (`{data:[{event_name, event_time, event_id, action_source, event_source_url, user_data, custom_data}]}`, IP/UA in chiaro in `user_data` — Meta le hashata); GA4 MP su `https://www.google-analytics.com/mp/collect?measurement_id=...&api_secret=...` (`user_id` solo se loggato).
  - Il gtag loader usa SOLO il GA4 Measurement ID (nessun fallback fittizio, URL `googletagmanager.com/gtag/js?id=`).

## 4. Standard di Qualità, Velocità e Normative UE
- **Performance:** Zero dipendenze jQuery custom (solo Vanilla JS ES6+), nessun Google Font esterno (font locali `.woff2`), caricamento condizionale CSS/JS nei widget tramite `get_style_depends()` e `get_script_depends()`.
- **Accessibilità (EAA / WCAG 2.1 AA):** HTML semantico, skip-to-content link, contrasto >= 4.5:1, gestione tastiera e `:focus-visible`, attributi `aria-label` / `aria-expanded` su tutti i controlli interattivi.
- **Sicurezza WordPress:** Sanitizzazione rigorosa in ingresso (`sanitize_text_field`, `absint`, `wp_kses_post`), escape in uscita (`esc_html`, `esc_attr`, `esc_url`), verifica `wp_nonce_field` e `current_user_can()` su ogni salvataggio o chiamata AJAX.

## 9. Standard UI & Design System Admin

### 9.1 Wrapper Obbligatorio
Ogni pagina admin del tema `nexus-commerce` deve utilizzare il wrapper:
```html
<div class="wrap nxc-admin-wrap">
```
Il `.wrap` **non deve mai** sovrascrivere il `margin-right: 20px` nativo di WordPress. Le regole CSS obbligatorie sono:
- `width: auto; max-width: none; box-sizing: border-box;`
- **Mai** `width: 100%` o `width: auto; max-width: 100%` sul `.wrap`.

### 9.2 Enqueue Obbligatorio di `admin-options.css`
Tutte le pagine del menu `nexus-commerce` devono caricare `assets/css/admin-options.css`. L'enqueue è **centralizzato** in `theme-options.php` (`nxc_enqueue_admin_options_css()`, handle `nxc-admin-options-css`, version da `filemtime`), che copre i 4 screen id:
- `toplevel_page_nexus-commerce` (4 tabs tecnici)
- `nexus-commerce_page_nxc-newsletter`
- `nexus-commerce_page_nxc-abandoned-carts`
- `nexus-commerce_page_nxc-store-analytics`

`store-analytics.php` e `abandoned-cart.php` hanno enqueue per-modulo ridondanti con lo stesso handle (innocui: una sola pagina per richiesta). Se si aggiunge una nuova sottopagina, aggiornare la lista `$screen_ids` in `theme-options.php` — non creare enqueue duplicati.

### 9.3 Card Bianche Standard (KPI solo)
Le card bianche con bordi (`border: 1px solid #dcdcde; border-radius: 8px;`) sono **ammesse SOLO per KPI e statistiche** (`.nxc-kpi-card`). **Mai** usare card bianche o `.nxc-card` attorno a form, `.form-table`, tabelle dati o blocchi di contenuto. I form devono usare lo sfondo nativo di WordPress con divisori:

```css
.wrap.nxc-admin-wrap h2 {
    border-bottom: 1px solid #dcdcde;
    padding-bottom: 12px;
    margin-bottom: 16px;
}
```
```html
<div class="wrap nxc-admin-wrap">
    <h2>Titolo Sezione</h2>
    <!-- contenuto: form, tabella, o altro — NISSEUNA card bianca attorno -->
</div>
```

### 9.3a Header Unificato Pagina (h1 + Sottotitolo)
Ogni pagina admin del tema deve avere **unificato**:
```html
<h1>Nexus Commerce — Nome Pagina</h1>
<p class="nxc-page-subtitle">Descrizione sintetica dello scopo della schermata.</p>
```
La classe `.nxc-page-subtitle` deve stile: `font-size: 13px; color: #646970; margin: 5px 0 24px; font-weight: 400;` (stesso stile del sottotitolo nativo WP `h1 + .heading-links + .description`).

### 9.3b Descrizione Sezione (h2 + microcopy)
Ogni `<h2>` all'interno di una pagina admin deve essere seguito da un paragrafo di microcopy esplicativa:
```html
<h2>Nome Sezione</h2>
<p class="nxc-section-desc">Testo esplicativo pratico che dice cosa fa questa sezione e quali sono i campi.</p>
```
La classe `.nxc-section-desc` deve avere: `font-size: 13px; color: #646970; margin: 4px 0 16px; font-weight: 400; max-width: 720px;`

### 9.3c Badge di Stato (Pill)
I badge di stato nei formulari e tabelle devono usare stili pill con colors inline o classi:
```html
<span class="nxc-status-badge nxc-status-active">Attivo</span>
<span class="nxc-status-badge nxc-status-inactive">Inattivo</span>
```
- `.nxc-status-active`: `background: #edfaef; color: #00a32a; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 500;`
- `.nxc-status-inactive`: `background: #f0f0f1; color: #50575e; padding: 2px 10px; border-radius: 20px; font-size: 12px; font-weight: 500;`

### 9.4 Contenitori Tabelle con Overflow
Tutte le tabelle (`<table>`) e i grafici che possono superare la larghezza disponibile devono essere racchiusi in:
```html
<div class="nxc-analytics-table-wrapper">
    <table class="widefat nxc-analytics-table">...</table>
</div>
```
La classe `.nxc-analytics-table-wrapper` deve avere `overflow-x: auto; max-width: 100%; box-sizing: border-box;`.

### 9.5 Separazione Architetturale
- `page=nexus-commerce` ospita **solo** i 4 tab tecnici (Generale & Brand, GDPR & Consenso, Tracking & CAPI, Performance & Sicurezza).
- I moduli operativi/marketing con tabelle o reportistica hanno **ciascuno** una pagina sottomenu dedicata:
  | Modulo | Slug sottomenu | File |
  |--------|---------------|------|
  | Newsletter | `nxc-newsletter` | `inc/newsletter.php` |
  | Recupero Carrelli | `nxc-abandoned-carts` | `inc/abandoned-cart.php` |
  | Analytics | `nxc-store-analytics` | `inc/store-analytics.php` |

### 9.6 Design Token `:root` (colori, font, forma)
- I token globali sono definiti in `style.css` (frontend) e **duplicati** nel blocco `:root` di `assets/css/admin-options.css` (le pagine admin non caricano `style.css`). I due blocchi devono restare identici: commenti "KEEP IN SYNC" in entrambi.
- Nomi token: brand `--nxc-brand` / `--nxc-brand-dark`; testo `--nxc-text` / `--nxc-text-secondary` / `--nxc-text-muted`; bordi/superfici `--nxc-border` / `--nxc-border-dark` / `--nxc-bg-light`; semantici `--nxc-info` / `--nxc-info-dark` / `--nxc-success` / `--nxc-success-bg` / `--nxc-warning` / `--nxc-error`; forma `--nxc-radius`; tipografia `--nxc-font-stack`.
- I colori **ricorrenti** nei CSS del tema si scrivono con `var(--nxc-*)`. I fallback `var(--nxc-brand, #005a9c)` sono ammessi solo dove `style.css` potrebbe non essere caricata (es. `wc-ux.css`).
- **Eccezioni** (non toccare/rinominare): `store-analytics.css` ha il proprio `:root` autosufficiente per la dashboard (token omonimi con valori dashboard, es. `--nxc-primary: #2271b1` — NON collide con il brand globale perché i due file non si caricano insieme); `cmp-consent.css` usa palette indipendente `--nxc-cmp-*` con tema dark; `wc-ux.css` ridefinisce `--nxc-radius: 6px` localmente (vince in frontend per cascata): non usare il token radius globale nei componenti WC.
- **Font**: solo system font stack via `--nxc-font-stack`. L'`@font-face 'Nexa'` è stato rimosso (file mai presente → 404 su ogni pagina; l'URL puntava comunque a `fonts/` invece di `assets/fonts/`). Per ri-aggiungere un font seguire `assets/fonts/README.md`.

## 10. Convenzioni Tecniche Verificate (post bug-fix)

Fatti verificati sui sorgenti trunk WooCommerce/WordPress — NON rimettere in discussione, sono la base dei fix applicati.

### 10.1 WooCommerce / WordPress — API e data store
- **`wc_get_orders()`**: range date con chiave `date_created` e TIMESTAMP NUMERICI UTC `"{$start_ts}...{$end_ts}"`. NON usare `date_created_gmt` (non mappato nel data store CPT). Ordinare con `orderby='ID'`, `order='DESC'`, `limit => -1`. Supporta `billing_email` + `meta_query` insieme (HPOS-safe); chiave meta SENZA `value` = filtro EXISTS. **Paginazione**: mai filtrare su meta che si modificano durante il loop (il set si restringe e le pagine successive skippano ordini): filtrare su chiave stabile (es. `billing_email`) e verificare le meta in PHP.
- **Item di `WC_Cart::get_cart()`**: `key`, `product_id` (ID genitore), `variation_id`, `variation` (array), `quantity`, `data`, `data_hash`. `WC_Product` NON ha `get_subtotal()`/`get_variation_id()` (e nessun `__call`): chiamarli = fatal.
- **`WC_Cart::get_contents()` NON esiste** (verificato su trunk): i metodi reali sono `get_cart()` (carica la sessione, applica i filtri) e `get_cart_contents()` (grezzo). Chiamare `get_contents()` = fatal.
- **`WC_Cart::get_subtotal()`/`get_total()` SENZA contesto passano da `wc_price()` e restituiscono HTML formattato** ("1.234,56 €"): `floatval()` su quella stringa corrompe il valore. Per calcoli/dataLayer usare il contesto `'edit'`: `$cart->get_subtotal( 'edit' )`, `$cart->get_total( 'edit' )`.
- **Subtotali**: `wc_get_price_excluding_tax( $product, array('qty' => $q) )` restituisce float. `WC_Cart::get_product_subtotal()` restituisce HTML: vietato per calcoli.
- **Hook ordine**: `woocommerce_new_order` fire da `WC_Order_Data_Store_CPT::create()` (meta non necessariamente persistiti); al checkout c'è UN solo `save()` + `woocommerce_checkout_order_processed` (priorità 2002). Per logica post-checkout usarne UNO solo.
- **Voci ordine su DB**: `woocommerce_order_items` + `woocommerce_order_itemmeta`, meta `_qty` e `_line_total` (unica eccezione consentita a SQL diretto, insieme alle tabelle custom tema).
- `wc_get_order()` SENZA prefisso; email cliente con `get_billing_email()`; `wp_cancel_event` NON esiste.
- **Temi**: `register_activation_hook` non funziona → usare `after_switch_theme`; cleanup/rimozione tabelle → hook `switch_theme`.
- **Screen id sottomenu WP**: `{parent}_page_{slug}` (es. `nexus-commerce_page_nxc-store-analytics`) — da usare negli enqueue condizionali e guard.
- `submit_button( $text, $campo )`: il 2° argomento è il NOME del campo POST da confrontare nel handler.
- **Escaping**: `esc_html()` accetta UN solo argomento → per stringhe tradotte usare `esc_html__()`/`esc_html_e()`. Messaggi JSON consumati via `textContent` lato JS: `__()` grezzo (già escaped in uscita dall'header JSON).
- `current_time( $type, $gmt )`: 2° arg è bool. Datetime locale da timestamp: `wp_date( 'Y-m-d H:i:s', $ts )`.
- `nxc_asset_version()` è definito SOLO in `inc/variation-swatches.php`.
- **Elementor Pro Theme Builder**: il hook `elementor/theme/register_locations` è una ACTION che passa l'oggetto `Locations_Manager` (da Pro 2.0 l'API è a metodi, mai array — trattarla come array = fatal "Cannot use object as array"). Metodi reali: `register_all_core_location()` (**singolare**; non esiste il plurale) e `register_location( $slug, array( 'label' => ... ) )` — la chiave del nome editor è `label`, NON `prettyName` (API pre-2.0). Verificato sul sorgente `modules/theme-builder/classes/locations-manager.php`.

### 10.2 Consenso / CMP
- Cookie `nxc_consent`: JSON `{categories:{analytics,marketing}, timestamp, ...}` URL-encoded, `httponly => false`. Letture PHP: `rawurldecode`; JS: `decodeURIComponent`.
- `nxc:consentReady` è emesso dal CMP inline a `wp_head` priority 1, PRIMA dei listener di tracking (priority 5): i consumer devono fare check immediato su `window.nxcConsentData`/cookie oltre all'ascolto dell'evento.
- `nxc:consentUpdated` detail: `{ consentState, consentId, timestamp, policyVersion }`.
- `added_to_cart` è un evento **jQuery** su `document.body`, non un evento DOM: `addEventListener` non lo cattura mai.
- **Registro consensi anonimo per design**: `nxc_consent_logs` NON ha colonne email (solo `ip_hash`, `consent_id`, `policy_version`, `consent_categories`, `user_agent`, timestamp). Il consenso marketing da iscrizione newsletter è tracciato PER EMAIL nella tabella ponte `nxc_consent_sources` (`email` → `consent_id` → log). Export/cancellazione GDPR per email usano le fonti, mai il registro diretto.
- **`policy_version` CMP**: chiave nei default di `nxc_cmp_get_defaults()` (editabile nella tab GDPR); lettura SEMPRE via helper `nxc_cmp_get_policy_version()` (valore option, fallback costante `NXC_CONSENT_POLICY_VERSION` — la costante resta il DEFAULT della colonna nel DB). Il save AJAX del banner (`nxc_cmp_save_settings`) fa MERGE sull'option esistente: sovrascrivere l'array cancellerebbe `policy_version`.

### 10.3 Tracking frontend
- Implementazione UNICA in `assets/js/tracking-datalayer.js`; config via `wp_localize_script('nxcTrackingConfig')` con chiavi `ajaxUrl`, `nonce`, `ga4Id`, `pixelId`, `serverSide`, `dataLayer`.
- Init Meta Pixel + PageView: SOLO il listener inline PHP. Il JS non ricarica `fbe.js`, non chiama `fbq('init')`, non fa PageView (evita doppi eventi); per gli eventi usa `fbq('track', <evento>, <params>, {eventID})` con coda + retry limitati se `fbe.js` non è pronto.
- Boot: guard `nxcState.booted` + gating consenso (cookie esistente oppure `nxc:consentReady`/`nxc:consentUpdated`). Nessun boot incondizionato.
- `add_to_cart`: deduplicazione per `product_id` entro 3 secondi (click + bridge AJAX). Vietato monkey-patchare globalmente `jQuery.ajax`.
- Firma REST: `nxc_tracking_endpoint_permissions` SENZA type hint di ritorno (può restituire `WP_Error`); `sanitize_callback` con `wp_validate_boolean` al posto di `'type' => 'boolean'`.

### 10.4 Admin / Settings
- Secret (API key, token, secret): mai stampati nella form; input vuoto = mantieni il valore esistente (mai sovrascrivere con vuoto).
- `register_setting` sempre con `'default'` + `sanitize_callback` dedicata (es. `nxc_sanitize_tracking_settings()`, `nxc_newsletter_sanitize_settings()` condivisa con theme-options).
- **Un solo owner per option/sanitizer**: le impostazioni di tracking vivono SOLO nel tab "Tracking & CAPI" di `theme-options.php` (regola 9.5): `nxc_sanitize_tracking_settings()` è definita solo lì, e `tracking-datalayer.php` possiede esclusivamente defaults/getter (`nxc_tracking_get_defaults()`, `nxc_tracking_get_settings()`) + logica frontend. Il sanitizer itera le chiavi dei default (mai liste hardcoded: ometterebbero chiavi come `ga4_api_secret`, azzerate a ogni save) e preserva i segreti (`meta_capi_token`, `ga4_api_secret`) quando il campo password arriva vuoto. La vecchia pagina admin top-level "Tracking" di `tracking-datalayer.php` è stata rimossa (duplicava il tab ed esponeva i token in campi text).
- Tabelle custom tema: dbDelta su `after_switch_theme`, `$charset` da `get_charset_collate()`, colonne testuali `TEXT NULL`, creation lazy con guard static + `SHOW TABLES` quando serve compatibilità HPOS/DB esterni.
- **Newsletter: owner ESCLUSIVO `inc/newsletter.php`** (register_setting `nxc_newsletter_group` + sanitizer `nxc_newsletter_sanitize_settings()` + pagina submenu propria). La seconda registrazione duplicata in `theme-options.php` (pagina slug `nexus-commerce-newsletter` mai renderizzata, sanitizer in conflitto) è stata rimossa: non ripristinarla.
- **Wrapper pagina admin: sempre `wrap nxc-admin-wrap`** (regola 9.1) — il design system CSS vive sotto quel selettore. Le pagine theme-options e abandoned-cart usavano `nxc-admin-page` (corretto in `nxc-admin-wrap`): non reintrodurre classi wrapper alternative.

### 10.5 Validazione obbligatoria
Dopo ogni modifica: `php -l` su tutti i PHP e `node --check` su tutti i JS del tema (nessun errore tollerato). Attenzione al template mixing PHP/HTML: un `endif;`/`else:` senza `<?php` precedente cade in HTML mode e produce parse error solo a valle.

### 10.5a API PHP/WP — trappole verificate
- **`wp_die( $message, $title, $args )`**: il 2° argomento è il TITOLO, il 3° è il code HTTP. `wp_die( $msg, 403 )` passava 403 come titolo e rispondeva HTTP 200. Forma corretta: `wp_die( $msg, '', 403 )`.
- **`date()`/`gmdate()` nei template banditi** per year/date visualizzate: usare `wp_date()` (rispetta il fuso orario del sito).
- `count()` su risultato di `wc_get_orders()`/`get_results()`: wrap difensivo `is_array( $x ) ? $x : array()` (WP_Error/`false` + PHP 8 = TypeError).

### 10.6 Elementor / Theme Builder — integrazione template
Fatti verificati sui sorgenti WooCommerce + comportamento Elementor:
- **`wp_body_open()` è obbligatorio in `header.php`** subito dopo `<body>` (WP 5.4+): Elementor aggancia lì il link admin bar "Edit with Elementor"; senza la call il link può non apparire. Già presente nel tema.
- **Il pannello di modifica frontend compare SOLO su pagine create con Elementor** (post meta `_elementor_edit_mode = builder`), da utente logato con permessi di modifica, e solo se il post type è attivo in Elementor → Impostazioni → Editor → Impostazioni. Una pagina Gutenberg/classica non mostra mai il pannello: va prima convertita col bottone "Modifica con Elementor".
- **Location registrate in `inc/elementor.php`**, gated su `class_exists( 'Elementor\Plugin' )` (NON su WooCommerce): i template Theme Builder devono funzionare anche senza WooCommerce. Il hook `elementor/theme/register_locations` scatta solo con Elementor Pro (facts API in 10.1).
- **I template del tema invocano `elementor_theme_do_location()` con fallback al markup nativo** (la funzione esiste solo con Elementor Pro): `header.php` → `header`, `footer.php` → `footer`, `page.php` → `single`, `index.php` → `single`/`archive` (via `is_singular()`), `woocommerce.php` → `single-product`/`product-archive` (con fallback core `single`/`archive`). Pattern: `if ( ! function_exists( 'elementor_theme_do_location' ) || ! elementor_theme_do_location( '<loc>' ) ) :` … markup tema … `endif;` — niente render doppio: se il template restituisce true il loop nativo è saltato.
- **`woocommerce.php` nel tema**: `WC_Template_Loader` cerca `woocommerce.php` del tema PER PRIMO per singolo prodotto, tassonomie prodotto, archivio prodotto e pagina shop (`get_template_loader_default_file()` + `get_template_loader_files()`, verificato su `class-wc-template-loader.php`). **Carrello/checkout/mio account NON vengono intercettati** (default file vuoto → restano pagine WP renderizzate da `page.php` con gli shortcode): non aggiungere logiche in `woocommerce.php` pensando che riguardino anche carrello/checkout.
- `woocommerce.php` del tema NON chiama `get_sidebar()` (comportamento storico: il wrapper del plugin non la includeva).
- **Defer script**: `performance.php` protegge dall'attributo `defer` gli handle `elementor-frontend`, `elementor-pro`, `elementor` e i path `plugins/elementor/assets/js/modules` — non togliere senza rompere l'editor.

### 10.7 Strumenti WP Privacy — exporter / eraser (`inc/security-gdpr.php`)
Contratti WP verificati (`wp_privacy_personal_data_exporters` / `wp_privacy_personal_data_erasers`):
- **Exporter**: callback `fn( $email, $page )` → `array( 'data' => group[], 'done' => bool )`; ogni gruppo è un array di pair `array( 'name' => …, 'value' => … )`. Il core chiama il callback con `$page` crescente finché `done` non è true.
- **Eraser**: callback `fn( $email, $page )` → `array( 'items_removed' => bool, 'items_retained' => array, 'messages' => array, 'done' => bool )`. **`messages` è PLURALE (array)**: la key `message` singolare viene ignorata dal core; `done => false` senza progresso fa richiedere pagine all'infinito.
- **Fonti dati per email** (il registro CMP `nxc_consent_logs` è anonimo — see 10.2): 1) `nxc_consent_sources` JOIN `nxc_consent_logs` (consensi da iscrizione newsletter, tracciati per email); 2) `nxc_newsletter_subscribers` (righe iscrizione); 3) meta ordine `_nxc_privacy_*`/`_nxc_terms_*` via `wc_get_orders( array( 'billing_email' => … ) )` (HPOS-safe). Le entry CMP generate dal solo banner (senza iscrizione) NON sono associabili per email: va dichiararlo nei `messages` dell'eraser, non fingere di cancellarle.
- **Cancellazione meta ordine**: `delete_meta_data()` (rimozione reale, idempotente ai re-run), NON sovrascrittura con `'0'`/vuoto: nessun'altra parte del tema legge quelle meta (verificato via grep) e la EXISTS-filter dell'exporter le smette di trovare.
- Le tabelle del tema sono create lazy: ogni query diretta deve girare dietro guard `nxc_table_exists()` (`SHOW TABLES LIKE %s`).

### 10.8 Versionamento tema
- **Fonte unica di verità**: header `Version:` di `style.css`. Ogni release (fix o feature) deve includere il bump: patch per bug-fix, minor per nuove funzionalità.
- **`NXC_VERSION` in `functions.php` deriva dall'header** via `wp_get_theme()->get( 'Version' )` (con fallback hardcoded): mai ridefinirla con un valore hardcoded divergente. Storicamente le due versioni erano in drift (1.0.0 vs 1.1.0): non reintrodurre doppi source.
- **Screenshot del tema (`nexus-commerce/screenshot.png`)**: l'immagine contiene il numero di versione e va **rigenerata a ogni bump** con `./tools/screenshot/update-screenshot.sh` (legge `Version:` da `style.css` e renderizza `tools/screenshot/template.html` a 1200×900 con Chromium in cache via `playwright-core` — nessun browser da scaricare; primo utilizzo installa `playwright-core` da solo). **Mai** modificare il PNG a mano né toccare la versione nel template: il template HTML è l'unica fonte visiva, la versione arriva solo da `style.css`. Storicamente lo screenshot era rimasto a 1.1.3 con tema a 1.2.x: non reintrodurre drift immagine/versione.
