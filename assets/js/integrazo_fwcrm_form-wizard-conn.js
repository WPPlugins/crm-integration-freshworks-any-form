/**
 * Add / Edit integration, Step 1: the "Add connection" / "Edit connection" popup ("+ Add new connection" under the connection
 * list and Edit connection), and the way back after saving: the wizard opens again with what was typed, and the new
 * connection is picked. The popup posts to the same handler as Settings -> Connections (action
 * integrazo_fwcrm_form_account_authenticate). The API key box is always empty: on Edit connection an empty key keeps the
 * saved one (the key is never written into the page).
 */
(function (window, document) {
    'use strict';

    const { __ } = wp.i18n;

    var WIZ_STATE_KEY = 'integrazo_fwcrm_form_wizard_state';

    function once(key, fn) {
        if (window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.once(key, fn);
        } else {
            fn();
        }
    }

    function fresh(el, key) {
        return window.integrazo_fwcrm_form_views ? window.integrazo_fwcrm_form_views.fresh(el, key) : true;
    }

    // Edit connection: fills the saved API key into the key box (kept hidden; the eye button shows it). It is asked for from the
    // server when the popup opens, so it is never in the page source. If it cannot be loaded the box stays empty, and an
    // empty box still keeps the saved key.
    window.integrazo_fwcrm_form_fillSavedKey = function (accountId, keyInput) {
        if (!accountId || !keyInput || !keyInput.form || typeof window.ajaxurl === 'undefined') {
            return;
        }
        var nonceField = keyInput.form.querySelector('input[name="integrazo_fwcrm_form_account_authenticate_nonce"]');
        if (!nonceField) {
            return;
        }
        var body = new window.URLSearchParams();
        body.append('action', 'integrazo_fwcrm_form_get_connection_key');
        body.append('account_id', String(accountId));
        body.append('security', nonceField.value);

        // While the key is on its way: a spinner in the key box, the box read-only, and Close / Cancel / Save blocked
        // (cursor "not allowed"), so nothing is saved or closed before the key is there.
        var form = keyInput.form;
        var wrap = keyInput.parentNode;
        var token = String((keyInput.__keyLoad = (keyInput.__keyLoad || 0) + 1));
        var blocked = [].slice.call(form.querySelectorAll('.integrazo_fwcrm_form-conn-modal-close, .integrazo_fwcrm_form-conn-modal-foot button'));
        blocked.forEach(function (b) {
            if (!b.disabled) {
                b.disabled = true;
                b.setAttribute('data-key-locked', '1'); // only what this loading blocked is released again
            }
        });
        form.classList.add('integrazo_fwcrm_form-conn-key-loading');
        wrap.classList.add('integrazo_fwcrm_form-conn-key-loading');
        keyInput.readOnly = true;
        function finish() {
            if (String(keyInput.__keyLoad) !== token) {
                return; // a newer request took over; it unblocks the popup
            }
            blocked.forEach(function (b) {
                if (b.getAttribute('data-key-locked') === '1') {
                    b.disabled = false;
                    b.removeAttribute('data-key-locked');
                }
            });
            form.classList.remove('integrazo_fwcrm_form-conn-key-loading');
            wrap.classList.remove('integrazo_fwcrm_form-conn-key-loading');
            keyInput.readOnly = false;
        }

        window.fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                // Only if the box is still for that connection and nothing was typed meanwhile.
                var idInput = form.querySelector('input[name="account_id"]');
                if (res && res.success && res.data && keyInput.value === '' && idInput && !idInput.disabled && String(idInput.value) === String(accountId)) {
                    keyInput.value = res.data.api_key;
                }
            })
            .catch(function () { /* the box stays empty: an empty key keeps the saved one */ })
            .then(finish);
    };

    // Eye button of the API key box (both connection popups): switches the box between hidden and visible.
    if (!window.integrazo_fwcrm_form_keyToggleBound) {
        window.integrazo_fwcrm_form_keyToggleBound = true;
        document.addEventListener('click', function (e) {
            var btn = e.target.closest ? e.target.closest('.integrazo_fwcrm_form-conn-key-toggle') : null;
            if (!btn) {
                return;
            }
            var input = btn.parentNode.querySelector('input');
            if (!input) {
                return;
            }
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            input.focus();
        });
    }

    // Opens the Edit popup of the CURRENT view (set by every initConnectionModal() run).
    var openEditForCurrentView = null;

    function initConnectionModal() {
        var accountSelect = document.getElementById('integrazo_fwcrm_form-setup-accountName');
        var modal = document.getElementById('integrazo_fwcrm_form-conn-modal');
        var form = document.getElementById('integrazo_fwcrm_form-conn-form');
        if (!accountSelect || !modal || !form || !fresh(modal, 'wizard-conn')) {
            return;
        }

        var editBtn = document.getElementById('integrazo_fwcrm_form-conn-reconnect-btn');
        var nameInput = document.getElementById('integrazo_fwcrm_form-conn-name');
        var domainInput = document.getElementById('integrazo_fwcrm_form-conn-domain');
        var keyInput = document.getElementById('integrazo_fwcrm_form-conn-key');
        var accountIdInput = document.getElementById('integrazo_fwcrm_form-conn-account-id');
        var titleEl = document.getElementById('integrazo_fwcrm_form-conn-modal-title');
        var nameField = document.getElementById('integrazo_fwcrm_form-setup-integrationName');
        var formSelect = document.getElementById('integrazo_fwcrm_form-setup-formName');

        titleEl.dataset.add = titleEl.textContent.trim();
        titleEl.dataset.edit = __('Edit connection', 'crm-integration-freshworks-any-form');

        function selectedOption() {
            var value = accountSelect.value;
            var found = null;
            if (!value) {
                return null;
            }
            accountSelect.querySelectorAll('option').forEach(function (o) {
                if (o.value === value) {
                    found = o;
                }
            });
            return found;
        }

        function setKeyMode(editing) {
            keyInput.value = '';
            keyInput.type = 'password'; // always hidden again when the popup is opened
            keyInput.required = !editing;
            keyInput.placeholder = editing ? keyInput.dataset.placeholderEdit : keyInput.dataset.placeholderAdd;
        }

        function openModal(mode, opt) {
            var editing = mode === 'edit' && opt;
            accountIdInput.disabled = !editing;
            accountIdInput.value = editing ? opt.value : '';
            nameInput.value = editing ? (opt.getAttribute('data-name') || opt.textContent.trim()) : nameInput.dataset.default;
            domainInput.value = editing ? (opt.getAttribute('data-domain') || '') : '';
            setKeyMode(!!editing);
            if (editing) {
                window.integrazo_fwcrm_form_fillSavedKey(opt.value, keyInput);
            }
            titleEl.textContent = editing ? titleEl.dataset.edit : titleEl.dataset.add;
            modal.classList.add('show');
            modal.setAttribute('aria-hidden', 'false');
            window.setTimeout(function () { nameInput.focus(); nameInput.select(); }, 0);
        }

        function closeModal() {
            modal.classList.remove('show');
            modal.setAttribute('aria-hidden', 'true');
            var failure = document.getElementById('integrazo_fwcrm_form-conn-message');
            if (failure) {
                failure.hidden = true; // the next manual open starts clean
            }
        }

        // Back from a failed save: the same popup opens again with what was entered (never the key); the reason (rendered by
        // the server) is at its top. Same as the Connections page.
        if (modal.dataset.autoShow === '1') {
            var accountId = parseInt(modal.dataset.accountId, 10) || 0;
            accountIdInput.disabled = !accountId;
            accountIdInput.value = accountId ? String(accountId) : '';
            nameInput.value = modal.dataset.name || nameInput.dataset.default;
            domainInput.value = modal.dataset.domain || '';
            setKeyMode(!!accountId);
            if (accountId) {
                window.integrazo_fwcrm_form_fillSavedKey(accountId, keyInput);
            }
            titleEl.textContent = accountId ? titleEl.dataset.edit : titleEl.dataset.add;
            modal.classList.add('show');
            modal.setAttribute('aria-hidden', 'false');
        }

        accountSelect.addEventListener('integrazo_fwcrm_form-skin-add', function () { openModal('add'); });
        // "Add connection" in the empty-list hint: the same popup, right here (no trip to Settings).
        var emptyAdd = document.getElementById('integrazo_fwcrm_form-conn-empty-add');
        if (emptyAdd) {
            emptyAdd.addEventListener('click', function (e) {
                e.preventDefault();
                openModal('add');
            });
        }
        document.getElementById('integrazo_fwcrm_form-conn-modal-close').addEventListener('click', closeModal);
        document.getElementById('integrazo_fwcrm_form-conn-cancel').addEventListener('click', closeModal);
        modal.addEventListener('mousedown', function (e) {
            if (e.target === modal && !form.classList.contains('integrazo_fwcrm_form-conn-busy') && !form.classList.contains('integrazo_fwcrm_form-conn-key-loading')) {
                closeModal();
            }
        });
        once('wizard-conn.escape', function () {
            document.addEventListener('keydown', function (e) {
                var open = document.getElementById('integrazo_fwcrm_form-conn-modal');
                if (e.key === 'Escape' && open && open.classList.contains('show') && !open.querySelector('.integrazo_fwcrm_form-conn-busy, .integrazo_fwcrm_form-conn-key-loading')) {
                    open.classList.remove('show');
                    open.setAttribute('aria-hidden', 'true');
                }
            });
        });

        // Remember what was typed or picked, so it survives the save (the page is loaded again).
        function saveWizardState() {
            try {
                window.sessionStorage.setItem(WIZ_STATE_KEY, JSON.stringify({
                    name: nameField ? nameField.value : '',
                    form: formSelect ? formSelect.value : ''
                }));
            } catch (e) { /* storage unavailable: the wizard just starts empty on return */ }
        }
        form.addEventListener('submit', saveWizardState);

        // "Save & test": while the key is being checked both footer buttons are disabled and Save shows a spinner; the popup
        // cannot be closed.
        var submitBtn = form.querySelector('button[type="submit"]');
        var cancelBtn = document.getElementById('integrazo_fwcrm_form-conn-cancel');
        var closeBtn = document.getElementById('integrazo_fwcrm_form-conn-modal-close');
        function setConnecting(on) {
            form.classList.toggle('integrazo_fwcrm_form-conn-busy', on);
            [submitBtn, cancelBtn, closeBtn].forEach(function (b) {
                if (b) {
                    b.disabled = on;
                }
            });
            if (!submitBtn) {
                return;
            }
            submitBtn.classList.toggle('integrazo_fwcrm_form-loading', on);
            submitBtn.setAttribute('aria-busy', on ? 'true' : 'false');
            if (on) {
                submitBtn.dataset.label = submitBtn.innerHTML;
                submitBtn.textContent = __('Checking…', 'crm-integration-freshworks-any-form');
            } else if (submitBtn.dataset.label) {
                submitBtn.innerHTML = submitBtn.dataset.label;
            }
        }
        form.addEventListener('submit', function () {
            // After the browser has read the form (disabling earlier would drop the button's value).
            window.setTimeout(function () { setConnecting(true); }, 0);
        });
        window.integrazo_fwcrm_form_conn_unbusy = function () { setConnecting(false); };
        once('wizard-conn.pageshow', function () {
            window.addEventListener('pageshow', function (e) {
                var live = document.getElementById('integrazo_fwcrm_form-conn-form');
                if (e.persisted && live && live.classList.contains('integrazo_fwcrm_form-conn-busy') && window.integrazo_fwcrm_form_conn_unbusy) {
                    window.integrazo_fwcrm_form_conn_unbusy();
                }
            });
        });

        // "Edit connection" under the list: the popup with the picked connection's name and address; the key box is empty.
        // Captured before the wizard's own click handler.
        if (editBtn) {
            once('wizard-conn.edit', function () {
                document.addEventListener('click', function (e) {
                    if (!(e.target.closest && e.target.closest('#integrazo_fwcrm_form-conn-reconnect-btn'))) {
                        return;
                    }
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    if (openEditForCurrentView) {
                        openEditForCurrentView();
                    }
                }, true);
            });
        }
        // Always points at the view that was initialised last, so the handler above never uses a swapped-out view's elements.
        openEditForCurrentView = function () {
            var opt = selectedOption();
            if (opt) {
                openModal('edit', opt);
            }
        };

        // ── Back after saving: reopen the wizard, restore what was typed, pick the new connection ──
        var params = new URLSearchParams(window.location.search);
        if (params.get('integrazo_fwcrm_form_wizard') === '1') {
            if (typeof window.setupID === 'undefined' && typeof window.integrazo_fwcrm_form_showIntegrationForm === 'function') {
                window.integrazo_fwcrm_form_showIntegrationForm();
            }
            var saved = null;
            try {
                saved = JSON.parse(window.sessionStorage.getItem(WIZ_STATE_KEY) || 'null');
                window.sessionStorage.removeItem(WIZ_STATE_KEY);
            } catch (e) { saved = null; }
            if (saved) {
                if (nameField && saved.name) {
                    nameField.value = saved.name;
                }
                if (formSelect && saved.form) {
                    formSelect.value = saved.form;
                    formSelect.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
            var newAccount = params.get('integrazo_fwcrm_form_acc');
            var hasNewAccount = false;
            accountSelect.querySelectorAll('option').forEach(function (o) {
                if (newAccount && o.value === newAccount) {
                    hasNewAccount = true;
                }
            });
            if (hasNewAccount) {
                accountSelect.value = newAccount;
                // The same path as a manual pick.
                accountSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            params.delete('integrazo_fwcrm_form_wizard');
            params.delete('integrazo_fwcrm_form_acc');
            var qs = params.toString();
            window.history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : '') + window.location.hash);
        }
    }

    if (window.integrazo_fwcrm_form_views) {
        window.integrazo_fwcrm_form_views.register('wizard_conn', initConnectionModal);
    }
    document.addEventListener('DOMContentLoaded', initConnectionModal);
    if (document.readyState !== 'loading') {
        initConnectionModal();
    }
})(window, document);
