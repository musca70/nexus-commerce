/**
 * Nexus Commerce CMP — Vanilla JS (ES6+)
 * Gestione banner, focus trap, switch granulari, salvataggio AJAX,
 * emissione CustomEvent 'nxc:consentUpdated'.
 *
 * @package Nexus_Commerce
 */

(function() {
	'use strict';

	// ──────────────────────────────────────────────
	// Elementi DOM
	// ──────────────────────────────────────────────

	var banner = null;
	var closeBtn = null;
	var acceptBtn = null;
	var rejectBtn = null;
	var customizeBtn = null;
	var categoriesPanel = null;
	var externalToggle = null;
	var analyticsToggle = null;
	var marketingToggle = null;
	var floatingTrigger = null;

	// Lista elementi su cui applicare il focus trap.
	var focusableSelector = [
		'button',
		'[href]',
		'input',
		'select',
		'textarea',
		'a[href]',
		'label[for]',
		'[tabindex]:not([tabindex="-1"])'
	].join(',');

	// ──────────────────────────────────────────────
	// Inizializzazione
	// ──────────────────────────────────────────────

	function init() {
		banner = document.getElementById('nxc-cmp-dialog');
		if (!banner) return;

		closeBtn = banner.querySelector('[data-action="close"]');
		acceptBtn = banner.querySelector('[data-action="accept"]');
		rejectBtn = banner.querySelector('[data-action="reject"]');
		customizeBtn = banner.querySelector('[data-action="customize"]');
		categoriesPanel = document.getElementById('nxc-cmp-categories');
		externalToggle = document.getElementById('nxc-cat-external');
		analyticsToggle = document.getElementById('nxc-cat-analytics');
		marketingToggle = document.getElementById('nxc-cat-marketing');
		floatingTrigger = document.querySelector('.nxc-cmp-floating-trigger');

		// Se non ci sono elementi, esci.
		if (!banner) return;

		// Event listeners.
		if (closeBtn) closeBtn.addEventListener('click', handleAction.bind(null, 'close'));
		if (acceptBtn) acceptBtn.addEventListener('click', handleAction.bind(null, 'accept'));
		if (rejectBtn) rejectBtn.addEventListener('click', handleAction.bind(null, 'reject'));
		if (customizeBtn) customizeBtn.addEventListener('click', handleAction.bind(null, 'customize'));
		if (floatingTrigger) floatingTrigger.addEventListener('click', openBanner);

		// Pulsanti "Gestisci cookie" (footer nativo, shortcode [nxc_legal_links]).
		document.querySelectorAll('.nxc-cmp-open').forEach(function (el) {
			el.addEventListener('click', openBanner);
		});

		if (externalToggle) externalToggle.addEventListener('change', updateToggleVisual);
		if (analyticsToggle) analyticsToggle.addEventListener('change', updateToggleVisual);
		if (marketingToggle) marketingToggle.addEventListener('change', updateToggleVisual);

		// Disclosure "Cookie di questa categoria": mostra/nasconde la tabella.
		banner.querySelectorAll('[data-action="toggle-cookies"]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var target = document.getElementById(btn.getAttribute('data-target'));
				if (!target) return;
				var open = target.hasAttribute('hidden');
				if (open) {
					target.removeAttribute('hidden');
				} else {
					target.setAttribute('hidden', 'hidden');
				}
				btn.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		});

		// Delegation: pulsante "Carica contenuto esterno" degli embed gated
		// (i nodi sono nel contenuto della pagina, fuori dal banner).
		document.addEventListener('click', function (e) {
			var btn = e.target && e.target.closest ? e.target.closest('[data-action="load-embed"]') : null;
			if (!btn) return;
			e.preventDefault();

			var existing = getConsentCookieData();
			if (existing && existing.categories && existing.categories.external) {
				var node = btn.closest('[data-nxc-external-embed]');
				if (node) activateEmbed(node);
				return;
			}

			// Consenso mancante: apri il banner in modalità personalizza.
			openBanner();
			if (categoriesPanel) categoriesPanel.style.display = 'block';
		});

		// Embed già autorizzati da un consenso precedente: attivazione immediata.
		if (getConsentCookieData()) {
			var pre = getConsentCookieData();
			if (pre.categories && pre.categories.external) {
				activateAllEmbeds();
			}
		}

		// Se il consenso è già stato espresso (flag window.nxcConsentData
		// impostato dallo script inline in wp_head, oppure cookie leggibile),
		// non mostrare il banner automaticamente: precompila solo gli switch.
		var existing = getConsentCookieData();
		if (existing) {
			applyConsentToToggles(existing.categories);
		} else {
			// Mostra il banner dopo un breve ritardo (evita flicker di rendering).
			requestAnimationFrame(function() {
				showBanner();
			});
		}

		// Ascolta evento nxc:consentReady per verificare se il consenso è già stato espresso.
		document.addEventListener('nxc:consentReady', onConsentReady);

		// Focus trap.
		banner.addEventListener('keydown', handleFocusTrap);

		// Chiusura su ESC.
		banner.addEventListener('keydown', handleEscKey);

		// Chiusura cliccando fuori (solo se il click è sul dialog stesso, non sul contenuto).
		banner.addEventListener('click', handleOutsideClick);
	}

	// ──────────────────────────────────────────────
	// Focus trap (accessibilità WCAG 2.1 AA)
	// ──────────────────────────────────────────────

	function handleFocusTrap(e) {
		if (e.key !== 'Tab') return;

		var focusable = banner.querySelectorAll(focusableSelector);
		if (focusable.length === 0) return;

		var first = focusable[0];
		var last = focusable[focusable.length - 1];

		if (e.shiftKey) {
			if (document.activeElement === first) {
				e.preventDefault();
				last.focus();
			}
		} else {
			if (document.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		}
	}

	function handleEscKey(e) {
		if (e.key === 'Escape') {
			e.preventDefault();
			closeBanner();
		}
	}

	function handleOutsideClick(e) {
		if (e.target === banner) {
			closeBanner();
		}
	}

	// ──────────────────────────────────────────────
	// Visualizzazione banner
	// ──────────────────────────────────────────────

	function showBanner() {
		if (!banner) return;
		banner.style.display = 'block';
		banner.style.visibility = 'visible';

		// Focus sul primo button o sull'header.
		var firstFocusable = banner.querySelector('button, h2');
		if (firstFocusable) {
			firstFocusable.focus();
		}

		// Imposta il titolo e la descrizione se necessari.
		var titleEl = document.getElementById('nxc-cmp-title');
		var descEl = document.getElementById('nxc-cmp-desc');
		if (titleEl) banner.setAttribute('aria-labelledby', titleEl.id);
		if (descEl) banner.setAttribute('aria-describedby', descEl.id);

		// Mostra il pannello personalizza se necessario.
		if (categoriesPanel) categoriesPanel.style.display = 'none';
	}

	function closeBanner() {
		if (!banner) return;
		banner.style.display = 'none';
		banner.style.visibility = 'hidden';

		// Rimuovi l'attributo aria-hidden dal body (se presente).
		document.body.removeAttribute('aria-hidden');
	}

	function openBanner() {
		if (!banner) return;
		banner.style.display = 'block';
		banner.style.visibility = 'visible';

		// GDPR: il consenso è revocabile/modificabile in ogni momento — apri
		// sempre il pannello personalizza precompilato con le preferenze salvate.
		var existing = getConsentCookieData();
		if (existing && existing.categories) {
			applyConsentToToggles(existing.categories);
		}
		if (categoriesPanel) categoriesPanel.style.display = 'block';

		var firstFocusable = banner.querySelector('button, h2');
		if (firstFocusable) firstFocusable.focus();
	}

	// ──────────────────────────────────────────────
	// Toggle visuals (WCAG 2.1 AA — contrasto visibile)
	// ──────────────────────────────────────────────

	function updateToggleVisual() {
		// Il listener è bound sull'input: this È la checkbox.
		var checkbox = this;
		var label = checkbox.closest ? checkbox.closest('.nxc-cmp-switch') : null;
		var slider = label ? label.querySelector('.nxc-cmp-switch__slider') : null;

		if (!slider) return;

		if (checkbox.checked) {
			slider.classList.add('nxc-cmp-switch--active');
		} else {
			slider.classList.remove('nxc-cmp-switch--active');
		}
	}

	// ──────────────────────────────────────────────
	// Gestione azioni (accept / reject / customize)
	// ──────────────────────────────────────────────

	function handleAction(action) {
		switch (action) {
			case 'close':
				closeBanner();
				return;

			case 'customize':
				// Mostra il pannello delle categorie.
				if (categoriesPanel) categoriesPanel.style.display = 'block';
				return;

			case 'accept':
				saveConsent({
					necessary: true,
					external: true,
					analytics: true,
					marketing: true
				});
				return;

			case 'reject':
				saveConsent({
					necessary: true,
					external: false,
					analytics: false,
					marketing: false
				});
				return;
		}
	}

	// ──────────────────────────────────────────────
	// Salvataggio consenso (AJAX)
	// ──────────────────────────────────────────────

	function saveConsent(categories) {
		var formData = new FormData();
		formData.append('action', 'nxc_save_consent');
		formData.append('nxc_consent_nonce', generateConsentNonce());
		formData.append('categories', JSON.stringify(categories));

		var ajaxUrl = banner ? banner.dataset.ajaxUrl : (typeof nxcCmpConfig !== 'undefined' ? nxcCmpConfig.ajaxUrl : '/');

		fetch(ajaxUrl, {
			method: 'POST',
			body: formData,
			credentials: 'same-origin'
		})
		.then(function(response) {
			return response.json();
		})
		.then(function(result) {
			if (result.success) {
				onConsentSaved(result.data);
			} else {
				console.error('NXC CMP: Errore nel salvataggio del consenso.', result.data || result.message);
			}
		})
		.catch(function(err) {
			console.error('NXC CMP: Errore di rete durante il salvataggio del consenso.', err);
		});
	}

	function generateConsentNonce() {
		if (typeof nxcCmpConfig !== 'undefined' && nxcCmpConfig.nonce) {
			return nxcCmpConfig.nonce;
		}
		return '';
	}

	function onConsentSaved(data) {
		var consentState = data.categories || {};

		// Allinea gli switch alle preferenze appena salvate.
		applyConsentToToggles(consentState);

		// Aggiorna i badge di stato dei cookie nel banner.
		refreshCookieBadges(consentState);

		// Attiva gli embed gated se la categoria esterna è stata acconsentita.
		if (consentState.external) {
			activateAllEmbeds();
		}

		// Chiudi il banner.
		closeBanner();

		// Emetti l'evento custom per gli altri moduli (tracking-datalayer, ecc.).
		document.dispatchEvent(new CustomEvent('nxc:consentUpdated', {
			detail: {
				consentState: consentState,
				consentId: data.consent_id || '',
				timestamp: data.timestamp || new Date().toISOString(),
				policyVersion: (typeof nxcCmpConfig !== 'undefined' ? nxcCmpConfig.policyVersion : '1.0')
			}
		}));

		// Informazione all'utente (accessibile).
		var announcement = document.createElement('div');
		announcement.setAttribute('role', 'status');
		announcement.setAttribute('aria-live', 'polite');
		announcement.className = 'nxc-cmp-announcement';
		announcement.textContent = 'Le tue preferenze cookie sono state salvate con successo.';
		document.body.appendChild(announcement);

		// Rimuovi l'annuncio dopo 5 secondi.
		setTimeout(function() {
			if (announcement.parentNode) {
				announcement.parentNode.removeChild(announcement);
			}
		}, 5000);
	}

	/**
	 * Legge e parsesa il cookie consenso (valore URL-encoded lato server).
	 *
	 * @return {Object|null} Dati consenso oppure null se assente/non valido.
	 */
	function getConsentCookieData() {
		var cookies = document.cookie ? document.cookie.split(';') : [];
		for (var i = 0; i < cookies.length; i++) {
			var cookie = cookies[i].trim();
			if (cookie.indexOf('nxc_consent=') === 0) {
				try {
					var parsed = JSON.parse(decodeURIComponent(cookie.substring('nxc_consent='.length)));
					if (parsed && parsed.categories) {
						return parsed;
					}
				} catch (e) {
					// Cookie non valido: ignora.
				}
			}
		}
		return null;
	}

	/**
	 * Precompila gli switch granulari dalle categorie salvate.
	 *
	 * @param {Object} categories Categorie dal cookie/risposta AJAX.
	 */
	function applyConsentToToggles(categories) {
		if (!categories) return;

		if (externalToggle) {
			externalToggle.checked = !!categories.external;
			updateToggleVisual.call(externalToggle);
		}
		if (analyticsToggle) {
			analyticsToggle.checked = !!categories.analytics;
			updateToggleVisual.call(analyticsToggle);
		}
		if (marketingToggle) {
			marketingToggle.checked = !!categories.marketing;
			updateToggleVisual.call(marketingToggle);
		}
	}

	// ──────────────────────────────────────────────
	// Badge di stato cookie + embed gated
	// ──────────────────────────────────────────────

	/**
	 * Aggiorna i badge "Attivo / In attesa / Non configurato" delle righe
	 * cookie in base al consenso appena salvato e ai servizi configurati.
	 *
	 * @param {Object} consentState Categorie accettate.
	 */
	function refreshCookieBadges(consentState) {
		var cfg = (typeof nxcCmpConfig !== 'undefined') ? nxcCmpConfig : {};
		var services = cfg.services || {};
		var labels = cfg.statusLabels || {};

		document.querySelectorAll('.nxc-cmp-cookie-row').forEach(function (row) {
			var cat = row.getAttribute('data-cat') || '';
			var service = row.getAttribute('data-service') || '';
			var status;

			if (cat === 'necessary' || (consentState && consentState[cat])) {
				status = (service && !services[service]) ? 'not-configured' : 'active';
			} else {
				status = 'pending';
			}

			var badge = row.querySelector('.nxc-cmp-badge');
			if (badge) {
				badge.className = 'nxc-cmp-badge nxc-cmp-badge--' + status;
				badge.textContent = labels[status] || status;
			}
		});
	}

	/** Sostituisce un placeholder gated con il suo iframe. */
	function activateEmbed(node) {
		if (!node || node.getAttribute('data-embed-active') === '1') return;
		var src = node.getAttribute('data-src');
		if (!src) return;

		var iframe = document.createElement('iframe');
		iframe.setAttribute('src', src);
		iframe.setAttribute('loading', 'lazy');
		iframe.setAttribute('title', node.getAttribute('data-title') || 'Contenuto esterno');
		var w = node.getAttribute('data-width');
		var h = node.getAttribute('data-height');
		if (w) iframe.setAttribute('width', w);
		if (h) iframe.setAttribute('height', h);
		iframe.setAttribute('style', 'max-width:100%;border:0;');

		node.innerHTML = '';
		node.appendChild(iframe);
		node.setAttribute('data-embed-active', '1');
		node.classList.add('nxc-embed-gated--active');
	}

	/** Attiva tutti i placeholder gated presenti nella pagina. */
	function activateAllEmbeds() {
		document.querySelectorAll('[data-nxc-external-embed]').forEach(activateEmbed);
	}

	// ──────────────────────────────────────────────
	// Verifica se il consenso è già stato espresso (cookie tecnico).
	// ──────────────────────────────────────────────

	function isConsentGiven() {
		var data = getConsentCookieData();
		return !!(data && data.categories);
	}

	// ──────────────────────────────────────────────
	// Gestione evento nxc:consentReady (dal PHP inlineo).
	// ──────────────────────────────────────────────

	function onConsentReady(e) {
		var saved = e.detail && e.detail.consentCookie;
		if (!saved || !saved.categories) return;

		// Il consenso è già stato espresso: non mostrare il banner.
		if (isConsentGiven()) {
			closeBanner();
		}
	}

	// ──────────────────────────────────────────────
	// Inizializza quando il DOM è pronto.
	// ──────────────────────────────────────────────

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

})();
