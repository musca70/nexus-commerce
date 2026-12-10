/**
 * Nexus Commerce — WooCommerce UX Micro-interactions (Vanilla JS ES6+)
 *
 * Gestisce:
 *  - Aggiornamento dinamico del badge del carrello [data-nxc-cart-count]
 *  - Micro-interazione "Aggiungi al carrello" con feedback visivo accessibile
 *  - Integrazione con il sistema di tracking via evento custom nxc:cartUpdated
 *  - Aggiornamento in tempo reale della barra di spedizione gratuita
 *
 * Zero dipendenze jQuery. Compatibile con WCAG 2.1 AA.
 *
 * @package Nexus_Commerce
 */

(function() {
	"use strict";

	// ================================================================
	// 1.  STATE
	// ================================================================

	var nxcWcUxState = {
		initialized: false,
		lastCount: 0,
		pollingInterval: null,
		pollingEnabled: false,
		wcBridgeBound: false
	};

	// ================================================================
	// 2.  CARTELLO BADGE — Aggiornamento AJAX + REST
	// ================================================================

	/**
	 * Recupera il conteggio del carrello via AJAX (fallback se REST non disponibile).
	 *
	 * @param {Function} callback Callback con i dati {count, total, currency}.
	 */
	function nxcFetchCartCountAjax(callback) {
		var nonce = nxcWcUxConfig && nxcWcUxConfig.cartCountNonce
			? nxcWcUxConfig.cartCountNonce
			: (window.nxcWcUxData && window.nxcWcUxData.cartCountNonce)
				? window.nxcWcUxData.cartCountNonce
				: '';

		var formData = new FormData();
		formData.append('action', 'nxc_update_cart_count');
		formData.append('nxc_cart_nonce', nonce);

		fetch(nxcWcUxConfig.ajaxUrl, {
			method: 'POST',
			body: formData
		})
			.then(function(response) { return response.json(); })
			.then(function(data) {
				if (data.success && callback) {
					callback(data.data);
				}
			})
			.catch(function() {
				// Silently fail.
			});
	}

	/**
	 * Recupera il conteggio del carrello via REST API.
	 *
	 * @param {Function} callback Callback con i dati {count, total, currency}.
	 */
	function nxcFetchCartCountREST(callback) {
		var restUrl = nxcWcUxConfig.restUrl
			? nxcWcUxConfig.restUrl + 'cart/count'
			: (window.nxcWcUxData && window.nxcWcUxData.restUrl)
				? window.nxcWcUxData.restUrl + 'cart/count'
				: '';

		if (!restUrl) {
			nxcFetchCartCountAjax(callback);
			return;
		}

		fetch(restUrl, {
			method: 'GET',
			headers: {
				'Content-Type': 'application/json'
			}
		})
			.then(function(response) { return response.json(); })
			.then(function(data) {
				if (data && data.count !== undefined && callback) {
					callback(data);
				} else if (callback) {
					// Fallback ad AJAX se REST risponde in modo inatteso.
					nxcFetchCartCountAjax(callback);
				}
			})
			.catch(function() {
				// Fallback ad AJAX se REST fallisce.
				nxcFetchCartCountAjax(callback);
			});
	}

	/**
	 * Aggiorna il badge del carrello con il conteggio corrente.
	 *
	 * @param {Object} data Dati del carrello {count, total, currency}.
	 */
	function nxcUpdateCartBadgeData(data) {
		if (!data || data.count === undefined) return;

		var badge = document.querySelector('[data-nxc-cart-count]');
		if (!badge) return;

		var prevCount = nxcWcUxState.lastCount;
		var count = data.count;

		// Aggiorna l'attributo data.
		badge.setAttribute('data-nxc-cart-count', String(count));

		// Mostra/nascondi il badge.
		if (count === 0) {
			badge.classList.add('nxc-badge--empty');
			badge.setAttribute('aria-hidden', 'true');
		} else {
			badge.classList.remove('nxc-badge--empty');
			badge.removeAttribute('aria-hidden');
		}

		// Se il conteggio è cambiato, animazione + evento.
		if (count !== prevCount) {
			nxcWcUxState.lastCount = count;

			// Animazione bounce.
			badge.classList.add('nxc-badge-bounce');
			setTimeout(function() {
				badge.classList.remove('nxc-badge-bounce');
			}, 600);

			// Trova il link del carrello per l'URL.
			var cartLink = badge.closest('.nxc-cart-link, .cart-contents, a[href*="cart"]');
			var cartUrl = cartLink
				? cartLink.getAttribute('href') || ''
				: (nxcWcUxConfig && nxcWcUxConfig.cartUrl) ? nxcWcUxConfig.cartUrl : '';

			// Emetti evento nxc:cartUpdated per il sistema di tracking.
			document.dispatchEvent(new CustomEvent('nxc:cartUpdated', {
				detail: {
					cartCount: count,
					prevCount: prevCount,
					cartTotal: data.total || '',
					cartCurrency: data.currency || 'EUR',
					cartUrl: cartUrl,
					source: 'cart-badge-update'
				}
			}));
		}
	}

	/**
	 * Sincronizza il badge all'avvio.
	 */
	function nxcSyncCartBadge() {
		// allinea lastCount al valore renderizzato: evita di emettere
		// nxc:cartUpdated con prevCount errato al primo sync.
		var badge = document.querySelector('[data-nxc-cart-count]');
		if (badge) {
			nxcWcUxState.lastCount = parseInt(badge.getAttribute('data-nxc-cart-count'), 10) || 0;
		}

		nxcFetchCartCountREST(function(data) {
			nxcUpdateCartBadgeData(data);
		});
	}

	// ================================================================
	// 3.  AGGIUNGI AL CARRELLO — Micro-interazione Accessibile
	// ================================================================

	/**
	 * Raccoglie gli attributi variazione selezionati per un prodotto variabile.
	 *
	 * Priorità:
	 *  1. attributo data-nxc-variations (JSON) sul bottone o sul contenitore;
	 *  2. select del form variazioni WooCommerce (name="attribute_pa_*").
	 *
	 * @param {HTMLElement} btn Elemento del bottone.
	 * @return {Object} Mappa attributo => valore (chiavi anche con prefisso attribute_).
	 */
	function nxcCollectVariations(btn) {
		var root = btn.closest('.variations_form') || btn.closest('[data-product_id]') || document;

		// 1. JSON esplicito, se presente (bottone o contenitore).
		var holder = btn.hasAttribute('data-nxc-variations') ? btn : root;
		if (holder && holder.getAttribute) {
			var vars = holder.getAttribute('data-nxc-variations');
			if (vars) {
				try {
					var parsed = JSON.parse(vars);
					if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
						return parsed;
					}
				} catch (e) {
					// JSON non valido: passa ai select.
				}
			}
		}

		// 2. Select del form variazioni WooCommerce.
		var variations = {};
		var selects = root.querySelectorAll('.variations select[name^="attribute_"]');
		for (var i = 0; i < selects.length; i++) {
			var select = selects[i];
			if (select.value && select.name) {
				variations[select.name] = select.value;
			}
		}

		return variations;
	}

	/**
	 * Gestisce il click su "Aggiungi al carrello" con feedback visivo e
	 * accesso AJAX/REST.
	 *
	 * @param {HTMLElement} btn Elemento del bottone cliccato.
	 */
	function nxcHandleAddToCartClick(btn) {
		if (!btn) return;

		var productId = btn.getAttribute('data-product_id') || btn.getAttribute('data-product-id');

		// Se non trovi product_id dal bottone, prova dal genitore.
		if (!productId) {
			var parentProduct = btn.closest('[data-product_id]');
			if (parentProduct) {
				productId = parentProduct.getAttribute('data-product_id');
			}
		}

		if (!productId) return;

		var quantity = parseInt(btn.getAttribute('data-quantity'), 10) || 1;

		// Aggiungi stato di loading al bottone (accessibilità).
		var prevAriaLabel = btn.getAttribute('aria-label');
		btn.setAttribute('aria-busy', 'true');
		btn.setAttribute('aria-disabled', 'true');
		btn.classList.add('nxc-btn--loading');

		// Rendi l'elemento figlio (se esiste) non interattivo.
		var icon = btn.querySelector('.nxc-cart-icon, .icon, svg, [class*="icon"]');
		if (icon) {
			icon.classList.add('nxc-icon-spin');
		}

		// URL REST per aggiungere al carrello.
		var restUrl = nxcWcUxConfig.restUrl
			? nxcWcUxConfig.restUrl + 'cart/add'
			: (window.nxcWcUxData && window.nxcWcUxData.restUrl)
				? window.nxcWcUxData.restUrl + 'cart/add'
				: '';

		// Mappa attributi variazione (se prodotto variabile).
		var variations = nxcCollectVariations(btn);

		var promise;

		if (restUrl) {
			// Usa REST API.
			promise = fetch(restUrl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': (nxcWcUxConfig && nxcWcUxConfig.restNonce) ? nxcWcUxConfig.restNonce : ''
				},
				body: JSON.stringify({
					product_id: parseInt(productId, 10),
					quantity: quantity,
					variations: variations
				})
			}).then(function(response) { return response.json(); });
		} else {
			// Fallback ad AJAX.
			var nonce = nxcWcUxConfig.addCartNonce
				? nxcWcUxConfig.addCartNonce
				: (window.nxcWcUxData && window.nxcWcUxData.addCartNonce)
					? window.nxcWcUxData.addCartNonce
					: '';

			var formData = new FormData();
			formData.append('action', 'nxc_add_to_cart_feedback');
			formData.append('nxc_add_cart_nonce', nonce);
			formData.append('product_id', productId);
			formData.append('quantity', quantity);
			formData.append('variations', JSON.stringify(variations));

			promise = fetch(nxcWcUxConfig.ajaxUrl, {
				method: 'POST',
				body: formData
			}).then(function(response) { return response.json(); });
		}

		promise
			.then(function(data) {
				// La REST API risponde con {success, cart_count, product, ...};
				// l'endpoint AJAX di WordPress con {success, data: {...}}.
				// Normalizza la shape prima di leggere i campi.
				var payload = (data && data.data) ? data.data : data;

				if (data && data.success && payload) {
					// Feedback visivo di successo.
					btn.classList.remove('nxc-btn--loading');
					btn.classList.add('nxc-btn--success');

					// Aggiorna il badge del carrello.
					nxcUpdateCartBadgeData({
						count: payload.cart_count,
						total: payload.cart_total,
						currency: payload.currency
					});

					// Emetti evento nxc:cartUpdated con dati del prodotto per il tracking.
					var productData = payload.product || {};
					document.dispatchEvent(new CustomEvent('nxc:cartUpdated', {
						detail: {
							source: 'add-to-cart-click',
							cartCount: payload.cart_count,
							cartTotal: payload.cart_total,
							cartCurrency: payload.currency,
							product: {
								product_id: productData.product_id || productId,
								product_name: productData.product_name || '',
								product_slug: productData.product_slug || '',
								product_type: productData.product_type || '',
								variation_id: productData.variation_id || 0,
								price: productData.price || 0,
								price_raw: productData.price_raw || productData.price,
								currency: productData.currency || 'EUR',
								quantity: productData.quantity || quantity,
								image_url: productData.image_url || ''
							},
							ajaxSuccess: true
						}
					}));
				} else {
					// Feedback visivo di errore.
					btn.classList.remove('nxc-btn--loading');
					btn.classList.add('nxc-btn--error');
				}
			})
			.catch(function() {
				// Errore di rete: rimuovi stato di loading.
				btn.classList.remove('nxc-btn--loading');
				btn.classList.add('nxc-btn--error');
			})
			.finally(function() {
				// Resetta lo stato del bottone.
				setTimeout(function() {
					btn.classList.remove('nxc-btn--success', 'nxc-btn--error');
					btn.removeAttribute('aria-busy');
					btn.removeAttribute('aria-disabled');
					if (prevAriaLabel) {
						btn.setAttribute('aria-label', prevAriaLabel);
					}
					if (icon) {
						icon.classList.remove('nxc-icon-spin');
					}
				}, 1500);
			});
	}

	// ================================================================
	// 4.  EVENT LISTENERS
	// ================================================================

	/**
	 * Configura tutti i listener per le interazioni WooCommerce UX.
	 */
	function nxcSetupEventListeners() {
		// 1. Click su "Aggiungi al carrello" personalizzato.
		//    I pulsanti nativi WooCommerce (.add_to_cart_button,
		//    .single_add_to_cart_button) restano gestiti da WC AJAX:
		//    intercettarli causerebbe un doppio inserimento a carrello.
		document.addEventListener('click', function(e) {
			var btn = e.target.closest('.nxc-add-to-cart-btn');
			if (!btn) return;

			// Ignora se il bottone è disabilitato.
			if (btn.disabled || btn.hasAttribute('data-disabled')) return;

			nxcHandleAddToCartClick(btn);
		}, true);

		// 2. Bridge WooCommerce: 'added_to_cart' è un evento jQuery (non un
		//    evento DOM nativo) emesso su document.body dall'AJAX di WC dopo
		//    un'inserimento a carrello: addEventListener non lo cattura mai.
		var bindWcBridge = function() {
			if (!window.jQuery || !window.jQuery.fn) return false;
			if (nxcWcUxState.wcBridgeBound) return true;

			window.jQuery(document.body).on('added_to_cart', function() {
				nxcSyncCartBadge();
			});

			nxcWcUxState.wcBridgeBound = true;
			return true;
		};

		if (!bindWcBridge()) {
			// jQuery potrebbe essere caricato dopo di noi: riprova al load.
			window.addEventListener('load', bindWcBridge);
		}
	}

	// ================================================================
	// 5.  POLLING — Aggiornamento periodico del badge (opzionale)
	// ================================================================

	/**
	 * Abilita il polling periodico per aggiornare il badge del carrello.
	 * Utile per pagine dove non ci sono eventi AJAX (es. catalogo).
	 *
	 * @param {number} interval_ms Intervallo in ms (default 5000).
	 */
	function nxcEnableCartPolling(interval_ms) {
		var interval = interval_ms || 5000;

		if (nxcWcUxState.pollingEnabled) return;

		nxcWcUxState.pollingEnabled = true;

		nxcWcUxState.pollingInterval = setInterval(function() {
			if (!document.hidden) {
				nxcSyncCartBadge();
			}
		}, interval);
	}

	/**
	 * Disabilita il polling periodico.
	 */
	function nxcDisableCartPolling() {
		if (nxcWcUxState.pollingInterval) {
			clearInterval(nxcWcUxState.pollingInterval);
			nxcWcUxState.pollingInterval = null;
		}
		nxcWcUxState.pollingEnabled = false;
	}

	// ================================================================
	// 6.  UTILS
	// ================================================================

	/**
	 * Recupera la valuta WooCommerce.
	 *
	 * @return {string} Codice valuta.
	 */
	function nxcGetWCCurrency() {
		var el = document.querySelector('meta[name="woocommerce-currency"]');
		if (el && el.getAttribute('content')) {
			return el.getAttribute('content');
		}
		return (nxcWcUxConfig && nxcWcUxConfig.currency) ? nxcWcUxConfig.currency : 'EUR';
	}

	// ================================================================
	// 7.  BOOT
	// ================================================================

	function nxcBoot() {
		if (nxcWcUxState.initialized) return;
		nxcWcUxState.initialized = true;

		// Configura listener.
		nxcSetupEventListeners();

		// Sincronizza il badge iniziale.
		nxcSyncCartBadge();

		// Abilita polling solo se esiste un badge del carrello da aggiornare
		// e non siamo su pagine cart/checkout (dove WC gestisce i totali).
		if (document.querySelector('[data-nxc-cart-count]') && nxcWcUxConfig && !nxcWcUxConfig.isCart && !nxcWcUxConfig.isCheckout) {
			nxcEnableCartPolling(5000);
		}
	}

	// Avvia quando il DOM è pronto.
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', nxcBoot);
	} else {
		nxcBoot();
	}

	// ================================================================
	// 8.  API Pubblica — Esporta per accesso esterno (es. altri moduli)
	// ================================================================

	window.nxcWcUx = {
		// Update badge.
		updateCartBadge: nxcUpdateCartBadgeData,
		syncCartBadge: nxcSyncCartBadge,

		// Handle add to cart.
		handleAddToCart: nxcHandleAddToCartClick,

		// Polling.
		enablePolling: nxcEnableCartPolling,
		disablePolling: nxcDisableCartPolling,

		// Utility.
		getWCCurrency: nxcGetWCCurrency,

		// State.
		getState: function() {
			return Object.assign({}, nxcWcUxState);
		}
	};

})();
