/**
 * Variation Swatches – Accessible, keyboard-navigable swatch buttons.
 *
 * Provides bidirectional sync between swatch buttons (role="radio") and
 * the hidden <select> form field, triggers WooCommerce check_variations(),
 * and manages out-of-stock / disabled states.
 *
 * @package Nexus_Commerce
 * @version 1.0.0
 */

(function () {
    'use strict';

    /* ─── State ──────────────────────────────────────────────────────── */

    const swatchGroups = new Map();

    /* ─── Helpers ──────────────────────────────────────────────────────── */

    /**
     * Build (or retrieve) a SwatchGroup for a single swatch container.
     *
     * @param {HTMLElement} container
     * @returns {Object}
     */
    function getGroup(container) {
        if (swatchGroups.has(container)) {
            return swatchGroups.get(container);
        }

        const attributeName = container.dataset.attributeName;
        const buttons = [...container.querySelectorAll('.nxc-swatch-btn')];
        const hiddenSelect = container.querySelector('.nxc-hidden-select');
        const isRadioGroup = container.getAttribute('role') === 'radiogroup';

        const group = {
            container,
            attributeName,
            buttons,
            hiddenSelect,
            isRadioGroup
        };

        swatchGroups.set(container, group);
        return group;
    }

    /**
     * Find the index of a button within its group.
     *
     * @param {HTMLElement} btn
     * @param {Object} group
     * @returns {number}
     */
    function buttonIndex(btn, group) {
        return group.buttons.indexOf(btn);
    }

    /**
     * Set the selected state on a button and its corresponding <option>.
     *
     * @param {HTMLElement} btn
     * @param {Object} group
     * @param {boolean} select – true to select, false to deselect
     */
    function setButtonState(btn, group, select) {
        const value = btn.dataset.value;

        if (select) {
            btn.setAttribute('aria-checked', 'true');
            btn.classList.add('nxc-swatch-btn-selected');
            btn.removeAttribute('tabindex');

            if (group.hiddenSelect) {
                const option = group.hiddenSelect.querySelector(`option[value="${CSS.escape(value)}"]`);
                if (option) {
                    option.selected = true;
                }
            }
        } else {
            btn.setAttribute('aria-checked', 'false');
            btn.classList.remove('nxc-swatch-btn-selected');
            if (group.isRadioGroup) {
                btn.setAttribute('tabindex', '-1');
            }
        }
    }

    /**
     * Select a button by its data-value.
     *
     * @param {string} value
     * @param {Object} group
     */
    function selectByValue(value, group) {
        const target = group.buttons.find(function (btn) {
            return btn.dataset.value === value;
        });

        if (target) {
            selectButton(target, group, true);
        }
    }

    /**
     * Select a button and trigger WooCommerce update.
     *
     * @param {HTMLElement} btn
     * @param {Object} group
     * @param {boolean} select
     */
    function selectButton(btn, group, select) {
        // Deselect all buttons in the group first (radio behaviour).
        group.buttons.forEach(function (other) {
            setButtonState(other, group, false);
        });

        if (select && btn) {
            setButtonState(btn, group, true);

            // Dispatch native change event on hidden <select>.
            if (group.hiddenSelect) {
                const event = new Event('change', { bubbles: true });
                group.hiddenSelect.dispatchEvent(event);
            }

            // Trigger WooCommerce check_variations().
            triggerWooCheckVariations(group);
        }
    }

    /**
     * Trigger WooCommerce's check_variations on the closest product data
     * block by dispatching a change event on the <form>.
     *
     * @param {Object} group
     */
    function triggerWooCheckVariations(group) {
        const form = group.container.closest('div[data-product_variations]')
            || group.container.closest('form.cart');

        if (form) {
            const event = new Event('woocommerce_check_variations_event', {
                bubbles: true,
                cancelable: true
            });

            // WooCommerce listens to 'change' on the <select> elements
            // inside the product data block. We fire change on every
            // hidden select to be compatible with all WC versions.
            const allSelects = form.querySelectorAll('.nxc-hidden-select');
            allSelects.forEach(function (sel) {
                const changeEvent = new Event('change', { bubbles: true });
                sel.dispatchEvent(changeEvent);
            });

            // Also trigger on the container itself for custom listeners.
            group.container.dispatchEvent(event);
        }
    }

    /**
     * Update out-of-stock / disabled states for swatches based on the
     * availability of a given combination of selected attributes.
     *
     * Called after WooCommerce's check_variations() re-renders the page.
     *
     * @param {HTMLElement} container
     */
    function updateOutofStockStates(container) {
        const group = getGroup(container);
        if (!group) return;

        const isOutOfStockClass = 'is-out-of-stock';
        const isDisabledClass = 'is-disabled';

        group.buttons.forEach(function (btn) {
            // A swatch is unavailable if its target <option> in the hidden
            // select doesn't exist (WooCommerce removes unavailable options)
            // or if the option carries the WooCommerce disabled class.
            const value = btn.dataset.value;
            const hiddenSelect = group.hiddenSelect;

            if (hiddenSelect) {
                const option = hiddenSelect.querySelector(`option[value="${CSS.escape(value)}"]`);

                if (!option) {
                    // Option not present → variation doesn't exist with current combo.
                    btn.setAttribute('aria-disabled', 'true');
                    btn.classList.add(isOutOfStockClass, isDisabledClass);
                    return;
                }

                // Option exists – check if WooCommerce disabled it.
                if (option.hasAttribute('disabled') || option.classList.contains(isDisabledClass)) {
                    btn.setAttribute('aria-disabled', 'true');
                    btn.classList.add(isOutOfStockClass, isDisabledClass);
                } else {
                    // Available – restore state if it was previously deselected.
                    const isSelected = btn.classList.contains('nxc-swatch-btn-selected');
                    btn.classList.remove(isOutOfStockClass, isDisabledClass);
                    btn.removeAttribute('aria-disabled');

                    // If this button was selected but is now out of stock,
                    // deselect it (prevent selecting an invalid combination).
                    if (isSelected) {
                        setButtonState(btn, group, false);
                    }
                }
            }
        });
    }

    /**
     * Reset a swatch group: re-enable all buttons and restore selections
     * based on the current state of hidden <select> elements.
     *
     * @param {HTMLElement} container
     */
    function resetGroup(container) {
        const group = getGroup(container);
        if (!group) return;

        // Re-enable all buttons.
        group.buttons.forEach(function (btn) {
            btn.classList.remove('is-out-of-stock', 'is-disabled');
            btn.removeAttribute('aria-disabled');
        });

        // Re-sync selections from hidden selects.
        syncFromHiddenSelects(group);
    }

    /**
     * Sync swatch buttons from the current <select> value (used for
     * re-sync after a page update or initial load).
     *
     * @param {Object} group
     */
    function syncFromHiddenSelects(group) {
        if (!group.hiddenSelect) return;

        const selectedValue = group.hiddenSelect.value;
        if (selectedValue) {
            selectByValue(selectedValue, group);
        } else {
            // No selection – deselect all.
            group.buttons.forEach(function (btn) {
                setButtonState(btn, group, false);
            });
        }
    }

    /* ─── Event Delegation ─────────────────────────────────────────────── */

    /**
     * Click handler delegated to the document.
     *
     * @param {MouseEvent} e
     */
    function onClick(e) {
        const btn = e.target.closest('.nxc-swatch-btn');
        if (!btn) return;

        const container = btn.closest('.nxc-swatches');
        if (!container) return;

        const group = getGroup(container);

        // Ignore clicks on out-of-stock / disabled buttons.
        if (btn.hasAttribute('aria-disabled') || btn.classList.contains('is-disabled')) {
            return;
        }

        e.preventDefault();
        e.stopImmediatePropagation();

        selectButton(btn, group, true);
    }

    /**
     * Keyboard handler for ArrowLeft / ArrowRight / Enter / Space.
     *
     * @param {KeyboardEvent} e
     */
    function onKeydown(e) {
        const btn = e.target.closest('.nxc-swatch-btn');
        if (!btn) return;

        const container = btn.closest('.nxc-swatches');
        if (!container) return;

        const group = getGroup(container);
        const index = buttonIndex(btn, group);

        if (index === -1) return;

        const key = e.key;
        let handled = false;

        if (key === 'ArrowLeft' || key === 'ArrowRight') {
            handled = true;
            e.preventDefault();

            // Find next enabled button in the direction.
            const direction = key === 'ArrowLeft' ? -1 : 1;
            let nextIndex = (index + direction + group.buttons.length) % group.buttons.length;

            // Wrap around until finding an enabled button (max one full loop).
            let attempts = 0;
            while (attempts < group.buttons.length) {
                const nextBtn = group.buttons[nextIndex];
                const isDisabled = nextBtn.hasAttribute('aria-disabled')
                    || nextBtn.classList.contains('is-disabled');

                if (!isDisabled) {
                    nextBtn.focus();
                    break;
                }

                nextIndex = (nextIndex + direction + group.buttons.length) % group.buttons.length;
                attempts++;
            }

        } else if (key === 'Enter' || key === ' ') {
            handled = true;
            e.preventDefault();

            // Ignore clicks on out-of-stock / disabled buttons.
            if (btn.hasAttribute('aria-disabled') || btn.classList.contains('is-disabled')) {
                return;
            }

            selectButton(btn, group, true);
        }

        if (handled) {
            e.stopPropagation();
        }
    }

    /* ─── DOM Mutation Observer ────────────────────────────────────────── */

    /**
     * Observe DOM changes within product containers to update swatch
     * availability when WooCommerce's check_variations() re-renders.
     */
    const observer = new MutationObserver(function (mutations) {
        let needsUpdate = false;

        for (let i = 0; i < mutations.length; i++) {
            const mutation = mutations[i];

            if (mutation.type === 'childList') {
                const addedNodes = mutation.addedNodes;
                const removedNodes = mutation.removedNodes;
                const target = mutation.target;

                const nodes = [...addedNodes, ...removedNodes, target];

                for (let j = 0; j < nodes.length; j++) {
                    const node = nodes[j];
                    if (!node || node.nodeType !== Node.ELEMENT_NODE) continue;

                    if (node.classList && (
                        node.classList.contains('nxc-swatch-btn')
                        || node.classList.contains('nxc-swatches')
                    )) {
                        needsUpdate = true;
                        break;
                    }

                    if (node.querySelector) {
                        const found = node.querySelector('.nxc-swatch-btn, .nxc-swatches');
                        if (found) {
                            needsUpdate = true;
                            break;
                        }
                    }
                }
            }

            if (needsUpdate) break;
        }

        if (needsUpdate) {
            // Debounce slightly to wait for WooCommerce classes to settle.
            requestAnimationFrame(function () {
                document.querySelectorAll('.nxc-swatches').forEach(function (container) {
                    updateOutofStockStates(container);
                });
            });
        }
    });

    /* ─── Reset button / link handler ──────────────────────────────────── */

    /**
     * Delegated handler for "Reset" links/buttons that clear all
     * attribute selections.
     *
     * @param {MouseEvent} e
     */
    function onReset(e) {
        const resetLink = e.target.closest('.reset_variations, .nxc-reset-swatches');
        if (!resetLink) return;

        // Standard WooCommerce reset link – reset all swatch groups.
        e.preventDefault();
        e.stopImmediatePropagation();

        const productContainer = resetLink.closest('div[data-product_variations]')
            || resetLink.closest('form.cart')
            || document;

        // Clear the hidden selects FIRST. WooCommerce's own reset handler
        // ($attributeFields.val('')) would normally do this, but we stopped
        // its propagation above, so the selects must be cleared manually —
        // otherwise check_variations() keeps re-selecting the old variation.
        const allSelects = productContainer.querySelectorAll('.nxc-hidden-select');
        allSelects.forEach(function (sel) {
            sel.value = '';
        });

        // Reset all swatch groups inside this product container only.
        productContainer.querySelectorAll('.nxc-swatches').forEach(function (container) {
            resetGroup(container);
        });

        // Dispatch a change event on the hidden selects so WooCommerce
        // re-runs check_variations() with no attributes selected.
        allSelects.forEach(function (sel) {
            const changeEvent = new Event('change', { bubbles: true });
            sel.dispatchEvent(changeEvent);
        });
    }

    /* ─── Initialization ───────────────────────────────────────────────── */

    /**
     * Initialize a single swatch container.
     *
     * @param {HTMLElement} container
     */
    function initContainer(container) {
        const group = getGroup(container);

        group.buttons.forEach(function (btn) {
            // Default focus to the first selected button, otherwise the
            // first enabled button.
            const isSelected = btn.getAttribute('aria-checked') === 'true';
            const isDisabled = btn.hasAttribute('aria-disabled')
                || btn.classList.contains('is-disabled');

            if (isSelected) {
                btn.removeAttribute('tabindex');
            } else if (group.isRadioGroup && !isDisabled) {
                btn.setAttribute('tabindex', '-1');
            }
        });

        // If there's a selected value, sync from it.
        if (group.hiddenSelect) {
            syncFromHiddenSelects(group);
        }

        // Set up mutation observer on the container.
        observer.observe(container, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['class', 'data-value', 'aria-disabled']
        });
    }

    /**
     * Public init: find all swatch containers and set up listeners.
     */
    function init() {
        document.addEventListener('click', onClick, true);
        document.addEventListener('keydown', onKeydown, true);
        document.addEventListener('click', onReset, true);

        document.querySelectorAll('.nxc-swatches').forEach(function (container) {
            initContainer(container);
        });

        // Re-initialize any newly added swatch containers (e.g. after AJAX
        // product load on archive pages).
        const mutationObserver = new MutationObserver(function (mutations) {
            for (let i = 0; i < mutations.length; i++) {
                const mutation = mutations[i];

                if (mutation.type === 'childList') {
                    const nodes = mutation.addedNodes;

                    for (let j = 0; j < nodes.length; j++) {
                        const node = nodes[j];
                        if (!node || node.nodeType !== Node.ELEMENT_NODE) continue;

                        if (node.classList && node.classList.contains('nxc-swatches')) {
                            initContainer(node);
                        } else if (node.querySelector) {
                            const found = node.querySelectorAll('.nxc-swatches');
                            for (let k = 0; k < found.length; k++) {
                                initContainer(found[k]);
                            }
                        }
                    }
                }
            }
        });

        mutationObserver.observe(document.body, {
            childList: true,
            subtree: true
        });

        // Custom event: re-sync all swatches.
        window.addEventListener('nxc:syncSwatches', function () {
            document.querySelectorAll('.nxc-swatches').forEach(function (container) {
                const group = getGroup(container);
                syncFromHiddenSelects(group);
                updateOutofStockStates(container);
            });
        });

        // Custom event: re-initialize (e.g. after product listing AJAX load).
        window.addEventListener('nxc:initSwatches', function () {
            document.querySelectorAll('.nxc-swatches').forEach(function (container) {
                initContainer(container);
            });
        });

        // Dispatch initial sync on DOMContentLoaded (in case scripts load
        // after DOM is ready).
        document.dispatchEvent(new Event('nxc:swatchesReady'));
    }

    /* ─── Entry Point ──────────────────────────────────────────────────── */

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
