/**
 * Add / Edit integration wizard: the three steps, the stepper, the Continue / Back / Save buttons, Test connection,
 * Refresh fields and the premium locks. The data itself (Freshsales requests, the mapping rows, the save request)
 * is handled by setup-fm.js; nothing here changes what is sent.
 */
(function (window, document) {
    'use strict';

    const { __, sprintf } = wp.i18n;
    const cfg = window.integrazo_fwcrm_form_wizard || {};

    var step = 1;       // the step on screen
    var reached = 1;    // the furthest step the person has been on (earlier steps can be clicked)
    var continuePending = false; // Step 1 Continue was clicked while the fields were still loading

    function el(id) {
        return document.getElementById(id);
    }

    function $all(selector, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    }

    function overlay() {
        return el('integrazo_fwcrm_form-setup-popupOverlay');
    }

    // ---- what is filled in ------------------------------------------------------------------------------------------
    function rows() {
        return $all('#integrazo_fwcrm_form-setup-fieldMapping-table tbody tr');
    }

    function step1Complete() {
        var name = el('integrazo_fwcrm_form-setup-integrationName');
        return !!(name && name.value.trim() && el('integrazo_fwcrm_form-setup-formName').value && el('integrazo_fwcrm_form-setup-accountName').value && el('integrazo_fwcrm_form-setup-moduleName').value);
    }

    function fieldsReady() {
        return !window.integrazo_fwcrm_form_fieldsLoading && rows().length > 0;
    }

    // Every row has a form field and a Freshsales field (and a text for a custom value): the rule the Save button applies.
    function mappingComplete() {
        var list = rows();
        if (!list.length) {
            return false;
        }
        if (window.integrazo_fwcrm_form_addl && window.integrazo_fwcrm_form_addl.incomplete(false)) {
            return false; // Additional details: a custom value without its text
        }
        return list.every(function (row) {
            var form = row.querySelector('.cf7-select');
            var product = row.querySelector('.product-fields-select');
            if (!form || !product || !form.value || !product.value) {
                return false;
            }
            if (form.value === 'integrazo_fwcrm_form_custom_value') {
                var custom = row.querySelector('.integrazo_fwcrm_form-setup-fm-custom-input');
                return !!(custom && custom.value.trim());
            }
            return true;
        });
    }

    // ---- premium features still in use (Free) -------------------------------------------------------------------------
    // The Freshsales fields of the premium kinds (premium, custom, tags, attachment) and the Add or update action that are still in use. Without a licence the
    // server refuses them, so Save stays off until they are removed.
    function proFieldFor(value) {
        if (!value || typeof productFields === 'undefined') {
            return null;
        }
        for (var i = 0; i < productFields.length; i++) {
            if (productFields[i][0] === value) {
                return productFields[i][5] ? null : productFields[i];
            }
        }
        return null;
    }

    function getProInUse() {
        if (cfg.is_pro) {
            return [];
        }
        var names = [];
        rows().forEach(function (row) {
            var product = row.querySelector('.product-fields-select');
            var field = product ? proFieldFor(product.value) : null;
            if (field) {
                var label = field[1] || field[0];
                if (names.indexOf(label) === -1) {
                    names.push(label);
                }
            }
        });
        // Additional details: Tags and Attachment are premium.
        if (window.integrazo_fwcrm_form_addl) {
            window.integrazo_fwcrm_form_addl.proInUse().forEach(function (label) {
                if (names.indexOf(label) === -1) {
                    names.push(label);
                }
            });
        }
        // "Add or update" is premium.
        var action = document.querySelector('input[name="crm_action"]:checked');
        if (action && action.value !== 'add_ignore_existing') {
            names.push(__('Add or update action', 'crm-integration-freshworks-any-form'));
        }
        return names;
    }
    window.integrazo_fwcrm_form_getProInUse = getProInUse;

    // Rows that use a premium field are marked (amber, with a PRO tag) so it is clear what blocks the save.
    function markProRows() {
        rows().forEach(function (row) {
            var product = row.querySelector('.product-fields-select');
            var locked = !cfg.is_pro && !!(product && proFieldFor(product.value));
            row.classList.toggle('integrazo_fwcrm_form-fm-row-locked', locked);
            var actions = row.querySelector('.integrazo_fwcrm_form-fm-td-actions');
            var badge = actions ? actions.querySelector('.integrazo_fwcrm_form-pro-badge') : null;
            if (locked && actions && !badge) {
                badge = document.createElement('span');
                badge.className = 'integrazo_fwcrm_form-pro-badge';
                badge.textContent = 'PRO';
                badge.title = __('This field is part of the premium version. Remove it or upgrade to save.', 'crm-integration-freshworks-any-form');
                actions.insertBefore(badge, actions.firstChild);
            } else if (!locked && badge) {
                badge.remove();
            }
        });
    }

    // ---- buttons ------------------------------------------------------------------------------------------------------
    function setHint(id, text) {
        var hint = el(id);
        if (hint) {
            hint.textContent = text;
            hint.hidden = !text;
        }
    }

    function syncStep1() {
        var btn = el('integrazo_fwcrm_form-wizard-continue-1');
        if (!btn) {
            return;
        }
        // Like the reference: Continue only needs Step 1 filled in; if the fields are still loading it waits on click.
        btn.disabled = !step1Complete() || continuePending;
        setHint('integrazo_fwcrm_form-wizard-continue-hint', step1Complete() ? '' : __('Fill in all fields to continue', 'crm-integration-freshworks-any-form'));
    }

    function syncStep2() {
        var btn = el('integrazo_fwcrm_form-wizard-continue-2');
        if (!btn) {
            return;
        }
        var ok = mappingComplete();
        btn.disabled = !ok;
        setHint('integrazo_fwcrm_form-wizard-continue-hint-2', ok ? '' : __('Fill in all field mapping to continue', 'crm-integration-freshworks-any-form'));
    }

    // Filters on: every filter row needs a field, a condition and a value.
    function filtersIncomplete() {
        var toggle = el('integrazo_fwcrm_form-setup-filter-toggle');
        if (!toggle || !toggle.checked) {
            return false;
        }
        var list = $all('.integrazo_fwcrm_form-setup-filter-row');
        if (!list.length) {
            return true;
        }
        return list.some(function (row) {
            var field = row.querySelector('.integrazo_fwcrm_form-setup-filter-field');
            var condition = row.querySelector('.integrazo_fwcrm_form-setup-filter-condition');
            var value = row.querySelector('.integrazo_fwcrm_form-setup-filter-value');
            return !field || !field.value || !condition || !condition.value || !value || !value.value.trim();
        });
    }

    function syncStep3() {
        var btn = el('integrazo_fwcrm_form-setup-save-btn');
        if (!btn || btn.classList.contains('integrazo_fwcrm_form-loading')) {
            return;
        }
        var pro = getProInUse();
        var filterMissing = filtersIncomplete();
        btn.disabled = pro.length > 0 || filterMissing;
        var testBtn = el('integrazo_fwcrm_form-setup-test-btn');
        if (testBtn) {
            testBtn.disabled = false; // Test run is free: the server leaves the Pro parts out of the test record on a Free site
        }
        var hint = el('integrazo_fwcrm_form-save-hint');
        if (!hint) {
            return;
        }
        hint.textContent = '';
        if (!pro.length && filterMissing) {
            hint.textContent = hint.dataset.msgFilter || __('Filters are not filled. Fill in the field, condition and value of every filter, or turn Filters off.', 'crm-integration-freshworks-any-form');
            hint.hidden = false;
            return;
        }
        if (pro.length) {
            hint.appendChild(document.createTextNode(sprintf(
                /* translators: %s: comma-separated premium fields still used by the mapping */
                __('Premium fields in use: %s. Remove them in Field mapping, or upgrade to save.', 'crm-integration-freshworks-any-form'),
                pro.join(', ')
            ) + ' '));
            if (cfg.premium_url) {
                var link = document.createElement('a');
                link.href = cfg.premium_url;
                link.textContent = __('See Premium', 'crm-integration-freshworks-any-form');
                hint.appendChild(link);
            }
            hint.hidden = false;
        } else {
            hint.hidden = true;
        }
    }
    window.integrazo_fwcrm_form_syncStep3 = syncStep3;

    function refresh() {
        markProRows();
        syncStep1();
        syncStep2();
        syncStep3();
    }

    // ---- steps ---------------------------------------------------------------------------------------------------------
    function goTo(n, focus) {
        if (n === 2 && !(step1Complete() && fieldsReady())) {
            return;
        }
        step = n;
        reached = Math.max(reached, n);
        var area = el('integrazo_fwcrm_form-setup-fieldMapping-area');
        if (area) {
            area.classList.toggle('integrazo_fwcrm_form-hidden', n === 1);
        }
        $all('.integrazo_fwcrm_form-wizard-panel').forEach(function (panel) {
            var on = parseInt(panel.getAttribute('data-wizard-panel'), 10) === n;
            panel.classList.toggle('integrazo_fwcrm_form-hidden', !on);
            panel.setAttribute('aria-hidden', on ? 'false' : 'true');
        });
        $all('[data-wizard-step-indicator]').forEach(function (ind) {
            var i = parseInt(ind.getAttribute('data-wizard-step-indicator'), 10);
            ind.classList.toggle('integrazo_fwcrm_form-wizard-step-active', i === n);
            ind.classList.toggle('integrazo_fwcrm_form-wizard-step-done', i < n);
            ind.setAttribute('aria-current', i === n ? 'step' : 'false');
            ind.tabIndex = i <= reached ? 0 : -1;
        });
        refresh();
        if (focus !== false) {
            var panel = document.querySelector('.integrazo_fwcrm_form-wizard-panel[data-wizard-panel="' + n + '"]');
            var heading = panel ? panel.querySelector('[data-wizard-heading]') : null;
            if (heading) {
                heading.focus({ preventScroll: true });
            }
            var wrap = overlay();
            if (wrap && wrap.scrollIntoView) {
                try { wrap.scrollIntoView({ block: 'start' }); } catch (e) { /* ignore */ }
            }
            var body = document.querySelector('.integrazo_fwcrm_form-shell-body');
            if (body) {
                body.scrollTop = 0;
            }
        }
    }
    window.integrazo_fwcrm_form_wizard_goto = goTo;

    // Step 1 Continue: the only way into Step 2. Data is prefetched in the background, so this is instant when ready;
    // otherwise Continue shows its loader and opens Step 2 when the fields arrive (stays on Step 1 if they fail).
    function continueToStep2(btn) {
        if (!step1Complete() || continuePending) {
            return;
        }
        if (fieldsReady()) {
            goTo(2);
            return;
        }
        continuePending = true;
        btn.classList.add('integrazo_fwcrm_form-loading');
        btn.disabled = true;
        var onDone = function () {
            document.removeEventListener('integrazo_fwcrm_form-fields-done', onDone);
            continuePending = false;
            btn.classList.remove('integrazo_fwcrm_form-loading');
            refresh();
            if (step === 1 && fieldsReady()) {
                goTo(2);
            }
        };
        document.addEventListener('integrazo_fwcrm_form-fields-done', onDone);
        if (!window.integrazo_fwcrm_form_fieldsLoading) {
            integrazo_fwcrm_form_forceFieldsReload(); // nothing running: ask now (fires fields-done when over)
        }
    }

    // A Step 1 pick after Step 2 was visited: back on Step 1 until Continue is clicked again.
    function stayOnStep1() {
        if (step !== 1) {
            goTo(1, false);
        }
    }

    function backToList() {
        var btn = el('integrazo_fwcrm_form-wizard-back-btn');
        var url = btn ? btn.getAttribute('data-back-url') : '';
        if (url && typeof integrazo_fwcrm_form_goTo === 'function') {
            // Goes through window.integrazo_fwcrm_form_navigate: with the router on that is the Setup view in place (after asking, if
            // there are unsaved changes); otherwise a normal page load.
            integrazo_fwcrm_form_goTo(url);
        }
    }

    // ---- unsaved changes ---------------------------------------------------------------------------------------------------
    // A string describing everything the person can change in the wizard. Compared with the one taken when the wizard was
    // opened (or after a save), it tells whether there is anything to lose. The skinned dropdowns' own buttons are not
    // fields; the real <select> behind them is.
    function snapshot() {
        var wrap = document.querySelector('.integrazo_fwcrm_form-wizard');
        if (!wrap) {
            return '';
        }
        var parts = [];
        wrap.querySelectorAll('input, select, textarea').forEach(function (field) {
            if (field.closest('.integrazo_fwcrm_form-skin-combo') || field.type === 'button' || field.type === 'submit') {
                return;
            }
            if (field.type === 'checkbox' || field.type === 'radio') {
                parts.push((field.name || field.id) + '=' + (field.checked ? '1' : '0'));
            } else {
                parts.push((field.id || field.name) + '=' + field.value);
            }
        });
        if (window.integrazo_fwcrm_form_addl) {
            parts.push('addl=' + window.integrazo_fwcrm_form_addl.signature());
        }
        return parts.join('\n');
    }

    /** Remember the wizard as it is now as "saved" (nothing to lose). */
    function markClean() {
        var wrap = document.querySelector('.integrazo_fwcrm_form-wizard');
        if (wrap) {
            wrap.__integrazo_fwcrm_formBaseline = snapshot();
        }
    }

    /** True when the wizard is open and differs from its saved baseline. */
    function isDirty() {
        var wrap = document.querySelector('.integrazo_fwcrm_form-wizard');
        var shell = overlay();
        if (!wrap || !shell || !shell.classList.contains('show') || wrap.__integrazo_fwcrm_formBaseline === undefined) {
            return false;
        }
        return snapshot() !== wrap.__integrazo_fwcrm_formBaseline;
    }

    window.integrazo_fwcrm_form_wizard_is_dirty = isDirty;
    window.integrazo_fwcrm_form_wizard_mark_clean = markClean;

    // ---- Test connection / Edit connection / Refresh fields -----------------------------------------------------------------
    function setBusy(btn, busy) {
        if (!btn) {
            return;
        }
        btn.classList.toggle('integrazo_fwcrm_form-busy', busy);
        btn.disabled = busy;
        btn.setAttribute('aria-busy', busy ? 'true' : 'false');
    }

    function syncConnectionActions() {
        var account = el('integrazo_fwcrm_form-setup-accountName');
        var box = el('integrazo_fwcrm_form-conn-actions');
        if (box && account) {
            box.classList.toggle('integrazo_fwcrm_form-hidden', !account.value);
        }
        var reconnect = el('integrazo_fwcrm_form-conn-reconnect-btn');
        if (reconnect && account) {
            var option = account.options[account.selectedIndex];
            reconnect.dataset.url = option ? (option.getAttribute('data-edit-url') || '') : '';
        }
    }

    function testConnection() {
        var accountId = el('integrazo_fwcrm_form-setup-accountName').value;
        var btn = el('integrazo_fwcrm_form-conn-test-btn');
        if (!accountId || !btn || btn.disabled) {
            return;
        }
        setBusy(btn, true);
        integrazo_fwcrm_form_clearConnectionIssue();
        window.jQuery.ajax({
            url: window.integrazo_fwcrm_form_field_mapping.ajax_url,
            type: 'POST',
            data: {
                action: 'integrazo_fwcrm_form_handle_request',
                account_id: accountId,
                action_key: 'test_connection',
                security: window.integrazo_fwcrm_form_field_mapping.field_mapping_nonce
            },
            success: function (response) {
                if (response && response.success) {
                    integrazo_fwcrm_form_notify('success', response.data && response.data.message ? response.data.message : __('Connected to Freshsales.', 'crm-integration-freshworks-any-form'));
                } else {
                    integrazo_fwcrm_form_showConnectionIssue(response && response.data && response.data.error ? response.data.error : __('Could not connect to Freshsales.', 'crm-integration-freshworks-any-form'));
                }
            },
            error: function () {
                integrazo_fwcrm_form_notify('failed', __('A network error occurred. Please check your connection or try again later.', 'crm-integration-freshworks-any-form'));
            },
            complete: function () {
                setBusy(btn, false);
            }
        });
    }

    // Loads the fields of the chosen module again from Freshsales (they are fetched live; nothing is saved).
    function refreshFields() {
        var accountId = el('integrazo_fwcrm_form-setup-accountName').value;
        var btn = el('integrazo_fwcrm_form-conn-refresh-btn');
        if (!accountId) {
            integrazo_fwcrm_form_notify('failed', __('Please choose a connection first.', 'crm-integration-freshworks-any-form'));
            return;
        }
        if (!btn || btn.disabled) {
            return;
        }
        // Edit: the saved mapping and the fields are drawn by the server, so the page is loaded again.
        if (typeof setupID !== 'undefined' && setupID) {
            integrazo_fwcrm_form_goTo(window.location.href);
            return;
        }
        setBusy(btn, true);
        var done = function (e) {
            setBusy(btn, false);
            document.removeEventListener('integrazo_fwcrm_form-fields-done', done);
            // Success only when Freshsales really answered. A failure already shows its own error message; if nothing
            // could be requested (form or module not chosen yet) say what is missing instead of claiming success.
            if (e && e.detail && e.detail.ok) {
                integrazo_fwcrm_form_notify('success', __('Fields refreshed.', 'crm-integration-freshworks-any-form'));
            } else if (!document.getElementById('integrazo_fwcrm_form-conn-issue') && !(jQuery('#integrazo_fwcrm_form-setup-formName').val() && jQuery('#integrazo_fwcrm_form-setup-moduleName').val())) {
                integrazo_fwcrm_form_notify('failed', __('Please choose a form and a module first.', 'crm-integration-freshworks-any-form'));
            }
        };
        document.addEventListener('integrazo_fwcrm_form-fields-done', done);
        integrazo_fwcrm_form_forceFieldsReload();
    }

    // ---- wiring ---------------------------------------------------------------------------------------------------------
    // Bind-once: handlers on the document (they serve whichever wizard is on the page).
    function bindDocument() {
        // The Add wizard is opened by the Add Integration buttons: it starts clean.
        document.addEventListener('integrazo_fwcrm_form-wizard-toggled', function () {
            var shell = overlay();
            if (shell && shell.classList.contains('show') && shell.getAttribute('data-mode') !== 'edit') {
                markClean();
            }
        });
        document.addEventListener('integrazo_fwcrm_form-fields-done', refresh);
        document.addEventListener('integrazo_fwcrm_form-mapping-changed', refresh);
        document.addEventListener('integrazo_fwcrm_form-options-updated', refresh);
        document.addEventListener('change', function (e) { if (e.target && e.target.closest && e.target.closest('#integrazo_fwcrm_form-setup-filter-toggle, .integrazo_fwcrm_form-filters-card')) { syncStep3(); } });
        document.addEventListener('input', function (e) { if (e.target && e.target.closest && e.target.closest('.integrazo_fwcrm_form-filters-card')) { syncStep3(); } });
        document.addEventListener('integrazo_fwcrm_form-connection-changed', syncConnectionActions);

        document.addEventListener('click', function (e) {
            var t = e.target;
            if (!t.closest || !overlay()) {
                return;
            }
            if (t.closest('#integrazo_fwcrm_form-wizard-back-btn')) {
                e.preventDefault();
                backToList();
                return;
            }
            var back = t.closest('[data-wizard-back]');
            if (back) {
                e.preventDefault();
                goTo(parseInt(back.getAttribute('data-wizard-back'), 10) || 1);
                return;
            }
            var cont = t.closest('#integrazo_fwcrm_form-wizard-continue-1, #integrazo_fwcrm_form-wizard-continue-2');
            if (cont) {
                e.preventDefault();
                if (cont.disabled) {
                    return;
                }
                if (cont.id === 'integrazo_fwcrm_form-wizard-continue-1') {
                    continueToStep2(cont);
                } else {
                    goTo(3);
                }
                return;
            }
            var ind = t.closest('[data-wizard-step-indicator]');
            if (ind) {
                var n = parseInt(ind.getAttribute('data-wizard-step-indicator'), 10);
                if (n <= reached && n !== step) {
                    goTo(n);
                }
                return;
            }
            if (t.closest('#integrazo_fwcrm_form-setup-save-btn')) {
                e.preventDefault();
                var save = el('integrazo_fwcrm_form-setup-save-btn');
                if (save && !save.disabled) {
                    integrazo_fwcrm_form_handleButtonClick(save);
                }
                return;
            }
            if (t.closest('#integrazo_fwcrm_form-conn-test-btn')) {
                e.preventDefault();
                testConnection();
                return;
            }
            if (t.closest('#integrazo_fwcrm_form-conn-refresh-btn')) {
                e.preventDefault();
                refreshFields();
                return;
            }
            if (t.closest('#integrazo_fwcrm_form-conn-reconnect-btn')) {
                e.preventDefault();
                var url = el('integrazo_fwcrm_form-conn-reconnect-btn').dataset.url;
                if (url) {
                    integrazo_fwcrm_form_goTo(url);
                }
            }
        });
        document.addEventListener('keydown', function (e) {
            var ind = e.target && e.target.closest ? e.target.closest('[data-wizard-step-indicator]') : null;
            if (ind && (e.key === 'Enter' || e.key === ' ')) {
                e.preventDefault();
                ind.click();
            }
        });
    }

    // Per-view init (safe to call again): prepares the wizard that is on the page - its own fields, its first step,
    // and (Edit) the saved mapping. A wizard that was already prepared is left alone.
    function initWizard() {
        var wrap = overlay();
        if (!wrap) {
            return;
        }
        if (window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.once('wizard.document', bindDocument);
            if (!window.integrazo_fwcrm_form_views.fresh(wrap, 'wizard')) {
                return;
            }
        } else if (!window.integrazo_fwcrm_form_wizard_bound) {
            window.integrazo_fwcrm_form_wizard_bound = true;
            bindDocument();
        }

        // Its static dropdowns are skinned before anything is put in them.
        if (typeof integrazo_fwcrm_form_initSetupFm === 'function') {
            integrazo_fwcrm_form_initSetupFm();
        }

        // A new wizard starts on step 1 with nothing reached yet.
        step = 1;
        reached = 1;
        continuePending = false;

        el('integrazo_fwcrm_form-setup-formName').addEventListener('change', function () {
            stayOnStep1();
            integrazo_fwcrm_form_handleFormChange();
            refresh();
        });
        el('integrazo_fwcrm_form-setup-accountName').addEventListener('change', function () {
            stayOnStep1();
            syncConnectionActions();
            integrazo_fwcrm_form_handleAccountChange();
            refresh();
        });
        el('integrazo_fwcrm_form-setup-moduleName').addEventListener('change', function () {
            stayOnStep1();
            integrazo_fwcrm_form_handleModuleChange();
            refresh();
        });
        el('integrazo_fwcrm_form-setup-integrationName').addEventListener('input', function () {
            this.classList.remove('integrazo_fwcrm_form-input-error');
            refresh();
        });

        syncConnectionActions();
        goTo(1, false);

        // Edit: show the wizard and put the saved mapping on the screen (the data came with the page as variables).
        if (wrap.getAttribute('data-mode') === 'edit' && typeof window.crmFieldList !== 'undefined' && typeof integrazo_fwcrm_form_setExistingMapping === 'function') {
            integrazo_fwcrm_form_openIntegrationForm();
            // Freshsales could not be read (the reason is shown next to the connection): stay on Step 1 without building
            // the mapping from Freshsales' fields, so the saved one cannot be touched.
            if (!window.integrazo_fwcrm_form_connection_issue) {
                integrazo_fwcrm_form_setExistingMapping();
            }
            refresh();
            markClean();
            window.setTimeout(markClean, 500); // anything the saved mapping fills in a moment later is not a change either
        }
    }

    if (window.integrazo_fwcrm_form_views) {
        window.integrazo_fwcrm_form_views.register('wizard', initWizard);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initWizard);
    } else {
        initWizard();
    }
})(window, document);
