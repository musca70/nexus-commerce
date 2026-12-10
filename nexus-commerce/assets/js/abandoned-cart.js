/**
 * Nexus Commerce — Abandoned Cart Frontend (Checkout capture).
 *
 * Cattura email e nome dal checkout e li invia via REST per salvare
 * il carrello abbandonato prima del completamento ordine.
 */

( function ( wp, document, window ) {
    'use strict';

    // Non inizializzare se non siamo in checkout o modulo disabilitato.
    if ( ! window.nxcAbandonedCart ) {
        return;
    }

    const cfg = window.nxcAbandonedCart;

    /**
     * Invia i dati al REST endpoint.
     *
     * @param {string} email
     * @param {string} firstName
     */
    function captureCart( email, firstName ) {
        if ( ! email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( email ) ) {
            return;
        }

        // Se l'utente non ha dato consenso al marketing e non è loggato, esci.
        if ( ! cfg.has_consent && ! cfg.is_logged_in ) {
            return;
        }

        const data = {
            email: email,
            first_name: firstName || '',
            session_key: cfg.sessionKey || generateSessionKey(),
        };

        window.fetch( cfg.rest_url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': cfg.nonce,
            },
            body: JSON.stringify( data ),
        } )
        .then( function ( response ) {
            return response.json().then( function ( json ) {
                if ( response.ok ) {
                    window.dispatchEvent( new CustomEvent( 'nxc:cartCaptured', {
                        detail: { email: email, timestamp: Date.now() },
                    } ) );
                }
            } );
        } )
        .catch( function () {
            // Silenzioso: errore di rete.
        } );
    }

    /**
     * Genera session key per utenti non autenticati.
     *
     * @return {string}
     */
    function generateSessionKey() {
        return 'nxc_' + Math.random().toString( 36 ).substring( 2, 15 );
    }

    /**
     * Trova il campo email del checkout e attaches listener.
     */
    function initCheckoutCapture() {
        const emailField = document.querySelector(
            'input[name="billing_email"], #billing_email'
        );

        if ( ! emailField ) {
            return;
        }

        // Cattura quando l'utente lascia il campo email (blur) o invia.
        let debounceTimer = null;

        emailField.addEventListener( 'blur', function () {
            clearTimeout( debounceTimer );
            debounceTimer = setTimeout( function () {
                const email    = emailField.value.trim();
                const nameField = document.querySelector(
                    'input[name="billing_first_name"], #billing_first_name'
                );
                const firstName = nameField ? nameField.value.trim() : '';

                if ( email ) {
                    captureCart( email, firstName );
                }
            }, 1500 );
        } );

        // Cattura anche quando il modulo viene inviato.
        const checkoutForm = document.querySelector(
            'form.checkout, form.woocommerce-checkout'
        );

        if ( checkoutForm ) {
            checkoutForm.addEventListener( 'submit', function () {
                const email    = emailField.value.trim();
                const nameField = document.querySelector(
                    'input[name="billing_first_name"], #billing_first_name'
                );
                const firstName = nameField ? nameField.value.trim() : '';

                if ( email ) {
                    captureCart( email, firstName );
                }
            }, true );
        }
    }

    // Inizializza al DOM ready.
    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', initCheckoutCapture );
    } else {
        initCheckoutCapture();
    }

} )( window.wp, window.document, window );
