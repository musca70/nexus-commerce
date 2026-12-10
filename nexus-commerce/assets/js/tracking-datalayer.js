/**
 * Nexus Commerce — Tracking & DataLayer (Vanilla JS ES6+)
 *
 * Gestisce gli eventi GA4 Ecommerce e Meta Pixel
 * con integrazione completa del consenso CMP (nxc:consentReady / nxc:consentUpdated).
 *
 * @package Nexus_Commerce
 */

(function() {
	"use strict";

	// Config localizzata da wp_localize_script (inc/tracking-datalayer.php):
	// viene stampata prima di questo script. Fallback difensivo per garantire
	// che la variabile esista sempre (es. enqueue manuale senza localize).
	window.nxcTrackingConfig = window.nxcTrackingConfig || {
		ajaxUrl: '',
		nonce: '',
		ga4Id: '',
		pixelId: '',
		serverSide: false,
		dataLayer: null
	};

	// ================================================================
	// 1.  STATE
	// ================================================================

	var nxcState = {
		consentGiven: {
			marketing: false,
			analytics: false
		},
		inited: {
			gtm: false,
			ga4: false,
			metaPixel: false,
			addedToCartBridge: false
		},
		eventQueue: [],
		initialized: false,
		booted: false
	};

	// ================================================================
	// 2.  INIT — Ascolta nxc:consentReady + nxc:consentUpdated
	// ================================================================

	function nxcInitOnConsent() {
		if (nxcState.initialized) return;
		nxcState.initialized = true;

		// nxc:consentReady — evento emesso dalla CMP nativa.
		document.addEventListener('nxc:consentReady', function(e) {
			var cookie = e.detail && e.detail.consentCookie;
			if (cookie && cookie.categories) {
				nxcState.consentGiven.marketing = !!cookie.categories.marketing;
				nxcState.consentGiven.analytics = !!cookie.categories.analytics;
				if (cookie.categories.analytics || cookie.categories.marketing) {
					nxcBootTracking();
				}
			}
			nxcProcessQueue();
		});

		// nxc:consentUpdated — evento emesso quando l'utente modifica il consenso.
		// La CMP emette detail.consentState (non detail.categories).
		document.addEventListener('nxc:consentUpdated', function(e) {
			var newConsent = e.detail && (e.detail.consentState || e.detail.categories)
				? (e.detail.consentState || e.detail.categories)
				: null;
			if (newConsent) {
				nxcState.consentGiven.marketing = !!newConsent.marketing;
				nxcState.consentGiven.analytics = !!newConsent.analytics;
				nxcProcessQueue();
				// Se il consenso è appena stato concesso, avvia il tracking della pagina.
				if (newConsent.analytics || newConsent.marketing) {
					nxcBootTracking();
				}
			}
		});
	}

	// Avvia il listener al caricamento.
	nxcInitOnConsent();

	// ================================================================
	// 3.  GA4 / GTM — Event Push con nxc:consentReady
	// ================================================================

	/**
	 * Spinge un evento GA4 Ecommerce nel dataLayer se il consenso analytics è attivo.
	 *
	 * @param {string} event  Nome evento GA4 (view_item, add_to_cart, begin_checkout, purchase).
	 * @param {Object} props  Proprietà dell'evento.
	 * @param {string} [eventId] Event ID univoco (deduplicazione client/server).
	 */
	function nxcPushGa4Event(event, props, eventId) {
		if (!nxcState.consentGiven.analytics && !window.nxcForceTracking) return;

		var data = {
			event: event
		};

		if (eventId) {
			data.event_id = eventId;
		}

		// GA4 Ecommerce format.
		if (props.items && Array.isArray(props.items)) {
			data.items = props.items;
		}

		delete props.items; // Rimuovi per non duplicare.

		Object.assign(data, props);

		if (window.dataLayer && Array.isArray(window.dataLayer)) {
			window.dataLayer.push(data);
		}
	}

	// ================================================================
	// 4.  META PIXEL — Conditional Initialization
	// ================================================================

	/**
	 * Verifica che il pixel Meta sia pronto per il tracking degli eventi.
	 *
	 * NB: il caricamento di fbe.js e l'inizializzazione (fbq('init') +
	 * PageView) sono gestiti ESCLUSIVAMENTE dal listener inline PHP
	 * (nxc_inject_meta_pixel_listener, wp_head priority 5): qui si evita
	 * il DOUBLE PageView. Questo helper serve solo a sapere se fbq è
	 * già disponibile per gli eventi applicativi.
	 */
	function nxcInitMetaPixel() {
		if (typeof window.fbq === 'function') {
			nxcState.inited.metaPixel = true;
		}
	}

	// Retry limitati: gli eventi Meta generati prima che fbe.js sia caricato
	// (dal listener PHP, in async) vengono ritrasmessi a intervalli, per
	// un massimo di 5 tentativi.
	var nxcMetaQueueRetries = 0;

	function nxcScheduleMetaQueueRetry() {
		if (nxcMetaQueueRetries >= 5) return;
		nxcMetaQueueRetries++;
		setTimeout(function() {
			nxcProcessQueue();
			if (nxcState.eventQueue.length > 0 && nxcState.consentGiven.marketing) {
				nxcScheduleMetaQueueRetry();
			}
		}, 1000);
	}

	/**
	 * Invia un evento Meta Pixel solo se il consenso marketing è attivo.
	 *
	 * @param {string} eventName  Nome evento standard (ViewContent, AddToCart, InitiateCheckout, Purchase).
	 * @param {Object} props  Proprietà evento.
	 * @param {string} [eventId] Event ID univoco.
	 */
	function nxcTrackMetaEvent(eventName, props, eventId) {
		if (!nxcState.consentGiven.marketing) {
			// Accoda l'evento per essere inviato quando il consenso diventa disponibile.
			nxcState.eventQueue.push({ eventName: eventName, props: props, eventId: eventId });
			return;
		}

		// Inizializza il pixel se non ancora fatto.
		nxcInitMetaPixel();

		// Firma corretta di fbq: fbq('track', <evento>, <parametri>, {eventID}).
		if (typeof window.fbq === 'function') {
			if (eventId) {
				window.fbq('track', eventName, props, { eventID: eventId });
			} else {
				window.fbq('track', eventName, props);
			}
			return;
		}

		// fbe.js non è ancora caricato (il listener PHP lo carica in async
		// dopo il consenso): accoda l'evento e riprova a intervalli limitati.
		nxcState.eventQueue.push({ eventName: eventName, props: props, eventId: eventId });
		nxcScheduleMetaQueueRetry();
	}

	// ================================================================
	// 5.  SERVER-SIDE TRACKING — REST API /wp-json/nxc/v1/track
	// ================================================================

	/**
	 * Inoltra un evento al server (Meta CAPI / GA4 Measurement Protocol).
	 *
	 * @param {string} event  Nome evento.
	 * @param {Object} props  Proprietà evento.
	 * @param {string} [eventId] Event ID univoco.
	 */
	function nxcSendToServerSide(event, props, eventId) {
		var cfg = window.nxcTrackingConfig || {};
		if (!cfg.serverSide) return;

		// Il forward server-side richiede il consenso analytics (allineato al
		// gate REST lato PHP, che risponde 403 senza consenso).
		if (!nxcState.consentGiven.analytics && !window.nxcForceTracking) return;

		var payload = {
			event: event
		};

		if (eventId) {
			payload.event_id = eventId;
		}

		if (props) {
			// page_url: usato da Meta CAPI come event_source_url.
			payload.properties = Object.assign({ page_url: window.location.href }, props);
		} else {
			payload.properties = { page_url: window.location.href };
		}

		fetch(cfg.ajaxUrl, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify(payload)
		}).then(function(response) {
			return response.json();
		}).catch(function() {
			// Silently fail — server-side è opzionale.
		});
	}

	// ================================================================
	// 6.  EVENT HANDLERS — GA4 Ecommerce + Meta Pixel
	// ================================================================

	/**
	 * view_item / ViewContent — Pagina prodotto singolo.
	 */
	function nxcTrackViewItem(product) {
		if (!product) return;

		var itemId = String(product.item_id || product.id);
		var itemData = {
			item_id: itemId,
			item_name: product.item_name || product.name || '',
			price: parseFloat(product.price) || 0,
			quantity: parseInt(product.quantity, 10) || 1
		};

		if (product.currency) itemData.currency = product.currency;
		if (product.item_brand) itemData.item_brand = product.item_brand;
		if (product.item_category) itemData.item_category = product.item_category;
		if (product.sku) itemData.sku = product.sku;
		if (product.image_url) itemData.image_url = product.image_url;

		var eventId = nxcGenerateEventId();

		// GA4 Ecommerce.
		nxcPushGa4Event('view_item', {
			value: itemData.price,
			currency: itemData.currency,
			items: [itemData]
		}, eventId);

		// Meta Pixel.
		nxcTrackMetaEvent('ViewContent', {
			content_ids: [itemId],
			content_name: itemData.item_name,
			content_type: 'product',
			value: itemData.price,
			currency: itemData.currency
		}, eventId);

		// Server-side.
		nxcSendToServerSide('view_item', {
			product_id: parseInt(itemId, 10),
			name: itemData.item_name,
			price: itemData.price,
			currency: itemData.currency,
			event_id: eventId
		}, eventId);

		// Salva l'event_id per il tracking server-side.
		window.nxcLastEventId = eventId;
	}

	/**
	 * add_to_cart / AddToCart — Standard e AJAX WooCommerce.
	 */
	// Anti-duplicato: product_id => timestamp dell'ultimo tracking.
	// Il click sul bottone e il successo AJAX (added_to_cart / nxc:cartUpdated)
	// possono riferirsi allo stesso inserimento a carrello.
	var nxcRecentAddToCart = {};

	function nxcTrackAddToCart(product) {
		if (!product) return;

		var itemId = String(product.item_id || product.id);

		// Ignora ripetizioni dello stesso prodotto entro 3 secondi.
		var now = Date.now();
		if (nxcRecentAddToCart[itemId] && (now - nxcRecentAddToCart[itemId]) < 3000) {
			return;
		}
		nxcRecentAddToCart[itemId] = now;
		var itemData = {
			item_id: itemId,
			item_name: product.item_name || product.name || '',
			price: parseFloat(product.price) || 0,
			quantity: parseInt(product.quantity, 10) || 1
		};

		if (product.currency) itemData.currency = product.currency;
		if (product.item_brand) itemData.item_brand = product.item_brand;

		var eventId = nxcGenerateEventId();

		// GA4 Ecommerce.
		nxcPushGa4Event('add_to_cart', {
			value: itemData.price * itemData.quantity,
			currency: itemData.currency,
			items: [itemData]
		}, eventId);

		// Meta Pixel.
		nxcTrackMetaEvent('AddToCart', {
			content_ids: [itemId],
			content_name: itemData.item_name,
			content_type: 'product',
			value: itemData.price * itemData.quantity,
			currency: itemData.currency
		}, eventId);

		// Server-side.
		nxcSendToServerSide('add_to_cart', {
			product_id: parseInt(itemId, 10),
			name: itemData.item_name,
			price: itemData.price,
			quantity: itemData.quantity,
			currency: itemData.currency,
			event_id: eventId
		}, eventId);

		window.nxcLastEventId = eventId;
	}

	/**
	 * begin_checkout / InitiateCheckout — Carrello / Checkout.
	 */
	function nxcTrackBeginCheckout(checkout) {
		if (!checkout) return;

		var items = (checkout.items || []).map(function(item) {
			return {
				item_id: String(item.item_id || item.id),
				item_name: item.item_name || item.name || '',
				price: parseFloat(item.price) || 0,
				quantity: parseInt(item.quantity, 10) || 1
			};
		});

		var totalValue = 0;
		for (var i = 0; i < items.length; i++) {
			totalValue += items[i].price * items[i].quantity;
		}

		var eventId = nxcGenerateEventId();

		// GA4 Ecommerce.
		nxcPushGa4Event('begin_checkout', {
			value: parseFloat(checkout.value) || totalValue,
			currency: checkout.currency || 'EUR',
			items: items
		}, eventId);

		// Meta Pixel.
		nxcTrackMetaEvent('InitiateCheckout', {
			content_ids: items.map(function(i) { return i.item_id; }),
			value: parseFloat(checkout.value) || totalValue,
			currency: checkout.currency || 'EUR',
			content_type: 'product'
		}, eventId);

		// Server-side.
		nxcSendToServerSide('begin_checkout', {
			value: parseFloat(checkout.value) || totalValue,
			currency: checkout.currency || 'EUR',
			items: items,
			event_id: eventId
		}, eventId);

		window.nxcLastEventId = eventId;
	}

	/**
	 * purchase / Purchase — Thank-you page con anti-duplicato.
	 */
	function nxcTrackPurchase(order) {
		if (!order || !order.id) return;

		// Anti-duplicato per refresh pagina.
		var storageKey = 'nxc_tracked_order_' + order.id;
		if (sessionStorage.getItem(storageKey)) return;

		var items = (order.items || []).map(function(item) {
			return {
				item_id: String(item.item_id || item.product_id || item.id),
				item_name: item.item_name || item.name || '',
				price: parseFloat(item.price) || parseFloat(item.line_total) || 0,
				quantity: parseInt(item.quantity, 10) || 1
			};
		});

		var totalValue = parseFloat(order.total) || 0;
		var eventId = nxcGenerateEventId();

		// GA4 Ecommerce.
		nxcPushGa4Event('purchase', {
			transaction_id: String(order.id),
			value: totalValue,
			currency: order.currency || 'EUR',
			shipping: parseFloat(order.shipping) || 0,
			tax: parseFloat(order.tax) || 0,
			items: items
		}, eventId);

		// Meta Pixel.
		nxcTrackMetaEvent('Purchase', {
			content_ids: items.map(function(i) { return i.item_id; }),
			value: totalValue,
			currency: order.currency || 'EUR',
			content_type: 'product',
			order_id: String(order.id)
		}, eventId);

		// Server-side.
		nxcSendToServerSide('purchase', {
			transaction_id: String(order.id),
			value: totalValue,
			currency: order.currency || 'EUR',
			shipping: parseFloat(order.shipping) || 0,
			tax: parseFloat(order.tax) || 0,
			items: items,
			event_id: eventId
		}, eventId);

		sessionStorage.setItem(storageKey, '1');
		window.nxcLastEventId = eventId;
	}

	// ================================================================
	// 7.  QUEUE — Gestisce eventi accodati (consenza postuma)
	// ================================================================

	function nxcProcessQueue() {
		// Senza consenso marketing nxcTrackMetaEvent riaccoderebbe gli eventi
		// nello STESSO array iterato: snapshot + svuotamento prima dell'invio
		// (evita anche un loop infinito sul lungo array).
		if (!nxcState.consentGiven.marketing) return;

		var queued = nxcState.eventQueue;
		nxcState.eventQueue = [];

		for (var i = 0; i < queued.length; i++) {
			nxcTrackMetaEvent(queued[i].eventName, queued[i].props, queued[i].eventId);
		}
	}

	// ================================================================
	// 8.  UTILS
	// ================================================================

	function nxcGenerateEventId() {
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
			var r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
			return v.toString(16);
		});
	}

	function nxcGetWCCurrency() {
		var el = document.querySelector('meta[name="woocommerce-currency"]');
		return el ? el.getAttribute('content') || 'USD' : 'USD';
	}

	function nxcParseProductFromElement(el) {
		if (!el) return null;

		var productId = el.getAttribute('data-product_id');
		if (!productId) {
			var btn = el.querySelector('.add_to_cart_button, .single_add_to_cart_button');
			if (btn) {
				productId = btn.getAttribute('data-product_id');
			}
		}

		if (!productId) return null;

		var priceEl = el.querySelector('.price ins, .price bdi');
		var price = priceEl ? parseFloat(priceEl.textContent.replace(/[^0-9.]/g, '')) : 0;

		var nameEl = el.querySelector('.product_title, h1.product-title, h2.product-title, h3.product-title');
		var name = nameEl ? nameEl.textContent.trim() : '';

		return {
			item_id: productId,
			item_name: name,
			price: price,
			currency: nxcGetWCCurrency(),
			item_brand: el.getAttribute('data-brand') || '',
			item_category: el.getAttribute('data-category') || '',
			sku: el.getAttribute('data-sku') || '',
			image_url: el.getAttribute('data-image') || ''
		};
	}

	function nxcParseOrderFromPage() {
		if (!isOrderReceivedPage()) return null;

		var orderData = {
			id: 0,
			total: 0,
			currency: nxcGetWCCurrency(),
			shipping: 0,
			tax: 0,
			items: []
		};

		// 1. Meta tag iniettato dal PHP (nxc_inject_order_datalayer): fonte
		//    più affidabile del parsing del DOM (importi, taxe, shipping).
		var metaEl = document.querySelector('meta[name="order-data"]');
		if (metaEl) {
			try {
				var d = JSON.parse(metaEl.getAttribute('content'));
				if (d && d.id) {
					orderData.id = parseInt(d.id, 10) || 0;
					orderData.total = parseFloat(d.total) || 0;
					orderData.shipping = parseFloat(d.shipping) || 0;
					orderData.tax = parseFloat(d.tax) || 0;
					if (d.currency) orderData.currency = d.currency;
					if (Array.isArray(d.items)) {
						orderData.items = d.items.map(function(item) {
							return {
								item_id: String(item.product_id || item.id || ''),
								item_name: item.name || item.item_name || '',
								quantity: parseInt(item.quantity, 10) || 1,
								price: parseFloat(item.price !== undefined ? item.price : item.line_total) || 0
							};
						});
					}
					return orderData;
				}
			} catch (err) {
				// JSON non valido: fallback al parsing DOM.
			}
		}

		// 2. Fallback: parsing dalla sezione order-details.
		var orderSection = document.querySelector('.order-details, .woocommerce-order-details');
		if (!orderSection) return null;

		// Order number.
		var numEl = orderSection.querySelector('.order-number bdi, .order-number strong, .woocommerce-order-details__order-id bdi');
		if (numEl) {
			orderData.id = parseInt(numEl.textContent.replace(/[^0-9]/g, ''), 10) || 0;
		}

		// Total.
		var totalEl = orderSection.querySelector('.order-total .woocommerce-Price-amount bdi');
		if (totalEl) {
			orderData.total = parseFloat(totalEl.textContent.replace(/[^0-9.,]/g, '')) || 0;
		}

		// Shipping.
		var shipEl = orderSection.querySelector('.order-shipping .woocommerce-Price-amount bdi');
		if (shipEl) {
			orderData.shipping = parseFloat(shipEl.textContent.replace(/[^0-9.,]/g, '')) || 0;
		}

		// Tax.
		var taxEl = orderSection.querySelector('.order-tax .woocommerce-Price-amount bdi');
		if (taxEl) {
			orderData.tax = parseFloat(taxEl.textContent.replace(/[^0-9.,]/g, '')) || 0;
		}

		// Items.
		var itemRows = orderSection.querySelectorAll('tbody tr');
		for (var i = 0; i < itemRows.length; i++) {
			var row = itemRows[i];
			var nameEl = row.querySelector('td.product-name bdi, td.product-name strong');
			var qtyEl = row.querySelector('td.quantity');
			var totalEl = row.querySelector('td.total bdi');

			var productId = row.getAttribute('data-product_id') || '';

			orderData.items.push({
				item_id: productId,
				item_name: nameEl ? nameEl.textContent.trim() : '',
				quantity: qtyEl ? parseInt(qtyEl.textContent.replace(/[^0-9]/g, ''), 10) || 1 : 1,
				price: totalEl ? parseFloat(totalEl.textContent.replace(/[^0-9.,]/g, '')) || 0 : 0
			});
		}

		return orderData.id > 0 ? orderData : null;
	}

	function isOrderReceivedPage() {
		return !!document.querySelector('.order-received, .woocommerce-order-received');
	}

	// ================================================================
	// 9.  DETECTION & AUTO-TRACKING
	// ================================================================

	/**
	 * Rileva il tipo di pagina e avvia il tracking automatico.
	 */
	function nxcAutoTrackPageType() {
		var cfg = window.nxcTrackingConfig || {};
		var preData = cfg.dataLayer || null;

		// 1. Singolo prodotto: view_item — usa i dati preprocessati dal PHP
		//    (nxc_get_frontend_tracking_data) se disponibili, altrimenti DOM.
		if (preData && preData.product) {
			nxcTrackViewItem(preData.product);
		} else {
			var productEl = document.querySelector('.single-product, article.product');
			if (productEl) {
				var product = nxcParseProductFromElement(productEl);
				if (product) {
					setTimeout(function() {
						nxcTrackViewItem(product);
					}, 100); // Aspetta che gli script CMP si inizializzino.
				}
			}
		}

		// 2. Carrello/Checkout: begin_checkout.
		if (preData && preData.checkout) {
			nxcTrackBeginCheckout(preData.checkout);
		} else if (document.querySelector('.cart, .checkout')) {
			var checkoutData = nxcParseCheckoutData();
			if (checkoutData) {
				setTimeout(function() {
					nxcTrackBeginCheckout(checkoutData);
				}, 100);
			}
		}

		// 3. Thank-you page: purchase.
		if (isOrderReceivedPage()) {
			var orderData = nxcParseOrderFromPage();
			if (orderData) {
				setTimeout(function() {
					nxcTrackPurchase(orderData);
				}, 100);
			} else {
				// Fallback: evento purchase già presente nel dataLayer
				// (iniettato dal PHP con event: 'purchase'). Normalizza i
				// campi GA4 (transaction_id/value) nel formato atteso.
				var dl = window.dataLayer || [];
				for (var i = dl.length - 1; i >= 0; i--) {
					var entry = dl[i];
					if (entry && entry.transaction_id && entry.event === 'purchase') {
						(function(e) {
							setTimeout(function() {
								nxcTrackPurchase({
									id: e.transaction_id,
									total: e.value,
									currency: e.currency,
									shipping: e.shipping,
									tax: e.tax,
									items: e.items
								});
							}, 100);
						})(entry);
						break;
					}
				}
			}
		}
	}

	/**
	 * Parsing dei dati del checkout per begin_checkout.
	 */
	function nxcParseCheckoutData() {
		var cart = document.querySelector('.cart-collaterals, .checkout #order_review');
		if (!cart) return null;

		var items = [];
		var rows = cart.querySelectorAll('tr.cart_item, tr.woocommerce-mini-cart-item');

		for (var i = 0; i < rows.length; i++) {
			var row = rows[i];
			var nameEl = row.querySelector('td.product-name bdi, td.product-name');
			var qtyEl = row.querySelector('td.quantity');
			var priceEl = row.querySelector('td.total bdi');

			var productId = row.getAttribute('data-product_id') || '';

			items.push({
				item_id: productId,
				item_name: nameEl ? nameEl.textContent.trim() : '',
				quantity: qtyEl ? parseInt(qtyEl.textContent.replace(/[^0-9]/g, ''), 10) || 1 : 1,
				price: priceEl ? parseFloat(priceEl.textContent.replace(/[^0-9.,]/g, '')) || 0 : 0
			});
		}

		var totalEl = cart.querySelector('.order-total bdi, .cart-subtotal bdi');
		var totalValue = totalEl ? parseFloat(totalEl.textContent.replace(/[^0-9.,]/g, '')) || 0 : 0;

		if (items.length === 0) return null;

		return {
			items: items,
			value: totalValue,
			currency: nxcGetWCCurrency()
		};
	}

	/**
	 * Listener per gli eventi add-to-cart (click su bottone + AJAX WooCommerce).
	 */
	function nxcSetupAddToCartListeners() {
		// 1. Click diretto su bottone "Aggiungi al carrello".
		document.addEventListener('click', function(e) {
			var btn = e.target.closest('.add_to_cart_button, .single_add_to_cart_button');
			if (!btn) return;

			var productEl = e.target.closest('article.product, li.product, .widget_product_list li, .product_grid_item');
			if (!productEl) {
				productEl = btn.closest('article.product, li.product');
			}

			var product = nxcParseProductFromElement(productEl || btn);
			if (!product) return;

			nxcTrackAddToCart(product);

			// Se il bottone ha un handler AJAX WooCommerce: l'evento DOM 'added_to_cart'
			// gestirà il successo. Ma comunque registriamo l'intenzione con event_id.
		}, true);

		// 2. WooCommerce AJAX add-to-cart tramite evento DOM custom.
		document.addEventListener('woocommerce_add_to_cart', function(e) {
			var productId = e.detail.product_id ? String(e.detail.product_id) : '';
			var productName = e.detail.product_name || '';
			var productPrice = e.detail.price ? parseFloat(e.detail.price) : 0;

			nxcTrackAddToCart({
				item_id: productId,
				item_name: productName,
				price: productPrice,
				currency: nxcGetWCCurrency(),
				quantity: parseInt(e.detail.quantity, 10) || 1
			});
		});

		// 3. Bridge jQuery 'added_to_cart': WooCommerce lo emette su
		//    document.body (evento jQuery, non DOM nativo) dopo un
		//    inserimento AJAX riuscito. Rete di sicurezza se il click non è
		//    stato intercettato (es. bottone renderizzato dopo il boot).
		//    La deduplicazione per product_id in nxcTrackAddToCart evita
		//    doppi eventi con il listener click.
		var bindAddedToCartBridge = function() {
			if (!window.jQuery || !window.jQuery.fn) return false;
			if (nxcState.inited.addedToCartBridge) return true;

			window.jQuery(document.body).on('added_to_cart', function(e, fragments, cartHash, productId) {
				if (!productId) return;
				nxcTrackAddToCart({
					item_id: String(productId),
					currency: nxcGetWCCurrency()
				});
			});

			nxcState.inited.addedToCartBridge = true;
			return true;
		};

		if (!bindAddedToCartBridge()) {
			// jQuery potrebbe essere caricato dopo di noi: riprova al load.
			window.addEventListener('load', bindAddedToCartBridge);
		}

		// 4. Listener per evento custom nxc:cartUpdated (emesso da wc-ux.js).
		document.addEventListener('nxc:cartUpdated', function(e) {
			var detail = e.detail || {};
			var product = detail.product;
			if (!product) return;

			// Evita doppi invii: se l'evento proviene dallo stesso click handler generico,
			// nxc:cartUpdated porta già i dati completi del prodotto — usali.
			nxcTrackAddToCart({
				item_id: String(product.product_id || product.item_id || ''),
				item_name: product.product_name || product.item_name || '',
				price: parseFloat(product.price) || 0,
				currency: product.currency || nxcGetWCCurrency(),
				quantity: parseInt(product.quantity, 10) || 1,
				image_url: product.image_url || ''
			});
		});
	}

	// ================================================================
	// 10.  EXTERNAL API — Accesso globale per altri moduli
	// ================================================================

	/**
	 * Esporta l'API di tracking come oggetto globale `window.nxcTracking`.
	 */
	window.nxcTracking = {
		// Manual track functions.
		trackView: nxcTrackViewItem,
		trackAddToCart: nxcTrackAddToCart,
		trackBeginCheckout: nxcTrackBeginCheckout,
		trackPurchase: nxcTrackPurchase,

		// Consent control.
		getConsentState: function() {
			return Object.assign({}, nxcState.consentGiven);
		},

		// Force tracking (admin debugging): forza consenso + boot immediato.
		forceTracking: function() {
			window.nxcForceTracking = true;
			nxcState.consentGiven.analytics = true;
			nxcState.consentGiven.marketing = true;
			nxcBootTracking();
			nxcProcessQueue();
		},

		// Event ID.
		getEventId: function() {
			return window.nxcLastEventId || nxcGenerateEventId();
		},

		// Server-side send (manual).
		sendToServerSide: function(event, props, eventId) {
			return nxcSendToServerSide(event, props, eventId);
		},

		// Pixel ID.
		getPixelId: function() {
			return window.nxcPixelId || '';
		},

		// Get WC currency.
		getWCCurrency: nxcGetWCCurrency
	};

	// ================================================================
	// 11.  BOOT — Esecuzione all'avvio
	// ================================================================

	/**
	 * Boot del tracking: una sola volta (guardia nxcState.booted), solo se
	 * il consenso è concesso. Chiamato dal cookie esistente, da
	 * nxc:consentReady e da nxc:consentUpdated (vedi nxcInitOnConsent).
	 */
	function nxcBootTracking() {
		if (nxcState.booted) return;
		nxcState.booted = true;
		nxcAutoTrackPageType();
		nxcSetupAddToCartListeners();
	}

	// Il consenso può già esistere nel cookie (visite precedenti): boot
	// immediato. Nome cookie allineato a NXC_CONSENT_COOKIE_NAME
	// (inc/cmp-consent.php), valore JSON URL-encoded.
	// Senza consenso NON si traccia nulla: il boot avverrà sugli eventi
	// nxc:consentReady / nxc:consentUpdated.
	(function checkConsentCookie() {
		var match = document.cookie.match(/(?:^|;\s*)nxc_consent=([^;]+)/);
		if (!match) return;
		try {
			var saved = JSON.parse(decodeURIComponent(match[1]));
			if (saved && saved.categories && (saved.categories.analytics || saved.categories.marketing)) {
				nxcState.consentGiven.analytics = !!saved.categories.analytics;
				nxcState.consentGiven.marketing = !!saved.categories.marketing;
				nxcBootTracking();
			}
		} catch (err) {
			// JSON non valido: la CMP ri-emetterà nxc:consentReady.
		}
	})();

})();
