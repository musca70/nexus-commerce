/* global nxcNewsletterConfig */
function nxcNewsletterInit() {
  document.querySelectorAll('[data-nxc-newsletter-form]').forEach((container) => {
    const form = container.querySelector('form');
    if (!form) return;

    const emailInput = form.querySelector('input[type="email"]');
    const consentCheckbox = form.querySelector('input[type="checkbox"][name*="consent"]');
    const submitBtn = form.querySelector('button[type="submit"]');
    const successEl = container.querySelector('#nxc-newsletter-success');
    const errorEl = container.querySelector('#nxc-newsletter-error');

    const config = window.nxcNewsletterConfig || {};
    const restUrl = config.restUrl || '/wp-json/nxc/v1/newsletter';
    const restNonce = config.restNonce || '';

    let prevState = 'idle';

    /**
     * Mostra il messaggio di successo o di errore, nascondendo l'altro.
     *
     * @param {'success'|'error'} type
     * @param {string} message
     */
    function showFeedback(type, message) {
      if (successEl) {
        successEl.style.display = 'none';
      }
      if (errorEl) {
        errorEl.style.display = 'none';
      }
      const el = type === 'success' ? successEl : errorEl;
      if (!el) return;
      el.textContent = message;
      el.style.display = 'block';
    }

    function resetState() {
      prevState = 'idle';
      if (submitBtn) {
        submitBtn.disabled = false;
        const textSpan = submitBtn.querySelector('.nxc-newsletter-btn__text');
        const loadingSpan = submitBtn.querySelector('.nxc-newsletter-btn__loading');
        if (textSpan) textSpan.style.display = '';
        if (loadingSpan) loadingSpan.style.display = 'none';
      }
      if (successEl) successEl.style.display = 'none';
      if (errorEl) errorEl.style.display = 'none';
    }

    form.addEventListener('submit', async (e) => {
      e.preventDefault();

      if (prevState === 'loading') return;

      const email = (emailInput?.value || '').trim();
      const consentChecked = consentCheckbox?.checked === true;

      // Validation
      if (!email || !isEmail(email)) {
        showFeedback('error', email ? 'Indirizzo email non valido.' : 'Inserisci il tuo indirizzo email.');
        if (emailInput) emailInput.focus();
        return;
      }

      if (!consentChecked) {
        showFeedback('error', 'Devi acconsentire all\'iscrizione per continuare.');
        if (consentCheckbox) consentCheckbox.focus();
        return;
      }

      // Submit
      prevState = 'loading';
      if (submitBtn) {
        submitBtn.disabled = true;
        const textSpan = submitBtn.querySelector('.nxc-newsletter-btn__text');
        const loadingSpan = submitBtn.querySelector('.nxc-newsletter-btn__loading');
        const submittingText = submitBtn.getAttribute('data-submitting');
        if (textSpan) textSpan.style.display = 'none';
        if (loadingSpan) {
          loadingSpan.style.display = '';
          loadingSpan.textContent = submittingText || '...';
        }
      }

      const formData = new FormData(form);
      const data = {};
      formData.forEach((value, key) => {
        data[key] = value;
      });
      data.email = email;

      try {
        const response = await fetch(restUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': restNonce,
          },
          body: JSON.stringify(data),
        });

        const result = await response.json();

        if (response.ok && result.success) {
          // Success state
          form.reset();
          showFeedback('success', result.message || 'Iscrizione completata con successo!');

          // Emit custom event
          document.dispatchEvent(new CustomEvent('nxc:newsletterSubscribed', {
            bubbles: true,
            detail: { email, provider: container.getAttribute('data-provider'), timestamp: new Date().toISOString() },
          }));
        } else {
          // Error state
          showFeedback('error', result.message || 'Si è verificato un errore. Riprova.');
        }
      } catch (err) {
        showFeedback('error', 'Errore di connessione. Riprova più tardi.');
      } finally {
        prevState = 'idle';
        if (submitBtn) {
          submitBtn.disabled = false;
          const textSpan = submitBtn.querySelector('.nxc-newsletter-btn__text');
          const loadingSpan = submitBtn.querySelector('.nxc-newsletter-btn__loading');
          if (textSpan) textSpan.style.display = '';
          if (loadingSpan) loadingSpan.style.display = 'none';
        }
      }
    });
  });
}

/**
 * @param {string} email
 * @returns {boolean}
 */
function isEmail(email) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', nxcNewsletterInit);
} else {
  nxcNewsletterInit();
}
