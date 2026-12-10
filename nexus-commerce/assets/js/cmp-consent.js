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

		if (analyticsToggle) analyticsToggle.addEventListener('change', updateToggleVisual);
		if (marketingToggle) marketingToggle.addEventListener('change', updateToggleVisual);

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

		// Se il consenso è già stato dato, mostra un messaggio.
		if (isConsentGiven()) {
			alert('Le tue preferenze cookie sono già state salvate. Ricarica la pagina per applicare eventuali cambiamenti.');
			closeBanner();
			return;
		}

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
					analytics: true,
					marketing: true
				});
				return;

			case 'reject':
				saveConsent({
					necessary: true,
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
