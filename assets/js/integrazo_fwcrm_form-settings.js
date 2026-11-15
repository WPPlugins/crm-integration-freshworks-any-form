/**
 * Settings tab: the sub-tabs, the on/off switches that reveal their options, the connection popup and row menu,
 * the licence key Copy button and the toasts. The forms themselves are plain forms posted to admin-post.php with
 * the same field names, nonces and actions as always.
 */
(function (window, document) {
    'use strict';

    const { __ } = wp.i18n;

    // All page changes go through here (one place for the later router; a test can replace window.integrazo_fwcrm_form_navigate).
    function navigate(url) {
        if (typeof window.integrazo_fwcrm_form_navigate === 'function') {
            window.integrazo_fwcrm_form_navigate(url);
            return;
        }
        window.location.href = url;
    }

    // Show the view again with fresh data (the router keeps the sub-tab), or reload without the router.
    function refreshView() {
        if (window.integrazo_fwcrm_form_router_api && window.integrazo_fwcrm_form_router_api.refresh()) {
            return;
        }
        window.location.reload();
    }

    // The fallback of an action that has no link of its own: a plain form post to admin-post.php (the same shared function
    // runs there), used when the router is off or the AJAX request could not be used.
    function submitFallback(doKey, fields) {
        var card = document.getElementById('integrazo_fwcrm_form-connections-card');
        if (!card || !card.dataset.fbUrl || !card.dataset.fbRename) {
            window.location.reload();
            return;
        }
        var form = document.createElement('form');
        form.method = 'post';
        form.action = card.dataset.fbUrl;
        var add = function (name, value) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = String(value);
            form.appendChild(input);
        };
        add('action', 'integrazo_fwcrm_form_fallback_action');
        add('integrazo_fwcrm_form_do', doKey);
        add('_wpnonce', card.dataset.fbRename);
        Object.keys(fields).forEach(function (key) { add(key, fields[key]); });
        document.body.appendChild(form);
        form.submit();
    }

    var bound = {};
    function once(key, fn) {
        if (window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.once(key, fn);
            return;
        }
        if (bound[key]) {
            return;
        }
        bound[key] = true;
        fn();
    }

    // True the first time this element is seen for this key (a view that is swapped in has new elements).
    function fresh(el, key) {
        if (!el) {
            return false;
        }
        if (window.integrazo_fwcrm_form_views) {
            return window.integrazo_fwcrm_form_views.fresh(el, key);
        }
        var flag = 'integrazo_fwcrm_formInit' + key;
        if (el.dataset[flag]) {
            return false;
        }
        el.dataset[flag] = '1';
        return true;
    }

    function toast(type, message) {
        if (window.integrazo_fwcrm_form_alerts && message) {
            window.integrazo_fwcrm_form_alerts.show({ type: type, message: message });
        }
    }

    function initNotices() {
        [window.integrazo_fwcrm_form_settings_notice, window.integrazo_fwcrm_form_accounts_notice].forEach(function (notice) {
            if (notice && notice.message) {
                toast(notice.type === 'failed' ? 'failed' : 'success', notice.message);
            }
        });
        window.integrazo_fwcrm_form_settings_notice = null;
        window.integrazo_fwcrm_form_accounts_notice = null;
    }

    // ---- sub-tabs ------------------------------------------------------------------------------------------------------
    // menu value -> [section id, group id inside the shared General / Notifications form (or '')]
    var SECTIONS = {
        'connections': ['integrazo_fwcrm_form-settings-section-connections', ''],
        'notifications': ['integrazo_fwcrm_form-settings-section-general-form', 'integrazo_fwcrm_form-settings-group-notifications'],
        'settings': ['integrazo_fwcrm_form-settings-section-general-form', 'integrazo_fwcrm_form-settings-group-settings'],
        'license': ['integrazo_fwcrm_form-settings-section-license', '']
    };

    function showMenu(menu, updateUrl) {
        if (!SECTIONS[menu]) {
            menu = 'connections';
        }
        document.querySelectorAll('.integrazo_fwcrm_form-settings-section').forEach(function (section) {
            section.classList.toggle('integrazo_fwcrm_form-settings-section-active', section.id === SECTIONS[menu][0]);
        });
        document.querySelectorAll('.integrazo_fwcrm_form-settings-group').forEach(function (group) {
            group.classList.toggle('integrazo_fwcrm_form-settings-group-active', group.id === SECTIONS[menu][1]);
        });
        document.querySelectorAll('.integrazo_fwcrm_form-settings-tab').forEach(function (tab) {
            var on = tab.dataset.menu === menu;
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.tabIndex = on ? 0 : -1;
        });
        // The save button returns to the sub-tab it was used on.
        var hidden = document.getElementById('integrazo_fwcrm_form-settings-menu');
        if (hidden && (menu === 'notifications' || menu === 'settings')) {
            hidden.value = menu;
        }
        if (updateUrl) {
            // With the router: a history entry per sub-tab (Back / Forward move between them). Without it: the address is
            // updated in place, as it always was.
            if (window.integrazo_fwcrm_form_router_api && window.integrazo_fwcrm_form_router_api.setMenu(menu)) {
                return;
            }
            try {
                var url = new URL(window.location.href);
                url.searchParams.set('menu', menu);
                window.history.replaceState({}, '', url);
            } catch (e) { /* the address just keeps what it had */ }
        }
    }
    // The router switches sub-tabs with this on Back / Forward (no request: they are all in the page).
    window.integrazo_fwcrm_form_activate_settings_menu = function (menu) {
        showMenu(menu, false);
    };

    function initTabs() {
        var tabs = Array.prototype.slice.call(document.querySelectorAll('.integrazo_fwcrm_form-settings-tab'));
        if (!tabs.length) {
            return;
        }
        var current = new URLSearchParams(window.location.search).get('menu');
        showMenu(current, false);

        tabs.forEach(function (tab) {
            if (!fresh(tab, 'settings-tab')) {
                return;
            }
            tab.addEventListener('click', function () {
                showMenu(tab.dataset.menu, true);
            });
            // Arrow keys move between the sub-tabs (standard tab-list behaviour).
            tab.addEventListener('keydown', function (e) {
                var index = tabs.indexOf(tab);
                var next = null;
                if (e.key === 'ArrowRight') {
                    next = tabs[(index + 1) % tabs.length];
                } else if (e.key === 'ArrowLeft') {
                    next = tabs[(index - 1 + tabs.length) % tabs.length];
                } else if (e.key === 'Home') {
                    next = tabs[0];
                } else if (e.key === 'End') {
                    next = tabs[tabs.length - 1];
                }
                if (next) {
                    e.preventDefault();
                    next.focus();
                    showMenu(next.dataset.menu, true);
                }
            });
        });
    }

    // ---- switches that reveal their options ------------------------------------------------------------------------------
    function initSwitches() {
        once('settings.switches', function () {
            document.addEventListener('change', function (e) {
                var input = e.target.closest ? e.target.closest('.integrazo_fwcrm_form-switch-input[data-reveals]') : null;
                if (!input) {
                    return;
                }
                var target = document.getElementById(input.getAttribute('data-reveals'));
                if (target) {
                    target.hidden = !input.checked;
                }
            });
        });
    }

    // ---- licence key Copy -------------------------------------------------------------------------------------------------
    function initLicenseCopy() {
        once('settings.copy', function () {
            document.addEventListener('click', function (e) {
                var btn = e.target.closest ? e.target.closest('.integrazo_fwcrm_form-license-copy') : null;
                if (!btn) {
                    return;
                }
                var text = btn.getAttribute('data-copy') || '';
                if (!text) {
                    return;
                }
                var done = function () {
                    btn.classList.add('integrazo_fwcrm_form-copied');
                    window.setTimeout(function () {
                        btn.classList.remove('integrazo_fwcrm_form-copied');
                    }, 2000);
                };
                var fallback = function () {
                    var ta = document.createElement('textarea');
                    ta.value = text;
                    ta.style.cssText = 'position:fixed;opacity:0;top:0;left:0;';
                    document.body.appendChild(ta);
                    ta.focus();
                    ta.select();
                    try { document.execCommand('copy'); } catch (err) { /* nothing more to try */ }
                    document.body.removeChild(ta);
                    done();
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(done).catch(fallback);
                } else {
                    fallback();
                }
            });
        });
    }

    // ---- add / edit connection popup --------------------------------------------------------------------------------------
    function overlayEl() {
        return document.getElementById('integrazo_fwcrm_form-auth-popupOverlay');
    }

    function initPopup() {
        var overlay = overlayEl();
        if (!overlay) {
            return;
        }

        // Already wired for this popup: initialising twice must not bind twice (and must not re-open a popup the person closed).
        if (!fresh(overlay, 'settings-popup')) {
            return;
        }

        if (overlay.dataset.autoShow === '1') {
            overlay.classList.add('show');
            overlay.setAttribute('aria-hidden', 'false');
            // Opened for an existing connection (an edit link or a failed save): fill its saved key too.
            var autoForm = document.getElementById('integrazo_fwcrm_form-auth-form');
            var autoId = autoForm ? autoForm.querySelector('input[name="account_id"]') : null;
            if (autoId && window.integrazo_fwcrm_form_fillSavedKey) {
                window.integrazo_fwcrm_form_fillSavedKey(autoId.value, document.getElementById('api_key'));
            }
        }

        var authForm = document.getElementById('integrazo_fwcrm_form-auth-form');
        var nameInput = document.getElementById('account_name');
        var domainInput = document.getElementById('instance_url');
        var keyInput = document.getElementById('api_key');
        var titleEl = document.getElementById('integrazo_fwcrm_form-auth-modal-title');
        var submitBtn = document.getElementById('integrazo_fwcrm_form-auth-submit');

        // Close at once. If the popup opened because of the URL (an edit link or a failed save), drop those parameters from
        // the address without reloading.
        function closePopup() {
            if (overlay.classList.contains('integrazo_fwcrm_form-busy') || overlay.querySelector('.integrazo_fwcrm_form-conn-key-loading')) {
                return; // saving, or the saved key is still loading
            }
            overlay.classList.remove('show');
            overlay.setAttribute('aria-hidden', 'true');
            var url = overlay.dataset.closeUrl;
            if (overlay.dataset.autoShow === '1' && url && window.history && window.history.replaceState) {
                overlay.dataset.autoShow = '0';
                window.history.replaceState(window.history.state, '', url);
            }
        }

        // Switch the popup between "Add connection" and "Edit connection" without a page load.
        function setMode(mode, data) {
            var editing = mode === 'edit';
            var idInput = authForm.querySelector('input[name="account_id"]');
            if (editing) {
                if (!idInput) {
                    idInput = document.createElement('input');
                    idInput.type = 'hidden';
                    idInput.name = 'account_id';
                    authForm.appendChild(idInput);
                }
                idInput.value = data.id;
            } else if (idInput) {
                idInput.remove();
            }
            nameInput.value = editing ? data.name : (nameInput.dataset.default || '');
            if (domainInput) {
                domainInput.value = editing ? (data.domain || '') : '';
            }
            if (keyInput) {
                // The saved key is never in the page: an empty box keeps it when a connection is edited.
                keyInput.value = '';
                keyInput.type = 'password'; // always hidden again when the popup is opened
                keyInput.required = !editing;
                keyInput.placeholder = editing ? keyInput.dataset.placeholderEdit : keyInput.dataset.placeholderAdd;
                if (editing && window.integrazo_fwcrm_form_fillSavedKey) {
                    window.integrazo_fwcrm_form_fillSavedKey(data.id, keyInput);
                }
            }
            if (titleEl) {
                titleEl.textContent = editing ? titleEl.dataset.edit : titleEl.dataset.add;
            }
            if (submitBtn) {
                submitBtn.name = 'save_auth';
                submitBtn.textContent = editing ? submitBtn.dataset.editLabel : submitBtn.dataset.addLabel;
            }
            var banner = document.getElementById('integrazo_fwcrm_form-auth-message');
            if (banner) {
                banner.remove();
            }
        }

        function openPopup() {
            overlay.classList.add('show');
            overlay.setAttribute('aria-hidden', 'false');
            window.setTimeout(function () { nameInput.focus(); nameInput.select(); }, 0);
        }

        once('settings.authPopupOpeners', function () {
            // Capture phase: runs before the router handlers, so Edit never reloads the page.
            document.addEventListener('click', function (e) {
                var live = overlayEl();
                if (!live || !e.target.closest) {
                    return;
                }
                var edit = e.target.closest('#integrazo_fwcrm_form-connections-table-body a.integrazo_fwcrm_form-setup-action-edit');
                if (edit) {
                    var row = edit.closest('tr');
                    var src = row && edit.dataset.accountId ? edit : null; // the Edit link carries the connection's data
                    if (!src) {
                        return; // no data to fill the popup: the normal link
                    }
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    window.integrazo_fwcrm_form_auth_popup.edit({
                        id: src.dataset.accountId,
                        name: src.dataset.accountName || '',
                        domain: src.dataset.domain || ''
                    });
                    return;
                }
                if (e.target.closest('#integrazo_fwcrm_form-add-account-btn')) {
                    e.stopImmediatePropagation();
                    window.integrazo_fwcrm_form_auth_popup.add();
                }
            }, true);
        });

        // Submit (Save & test): block the buttons and show a spinner while the key is checked with Freshsales.
        // A disabled submit button is not sent, so its name is copied first.
        function setAuthBusy(on) {
            var cancel = document.getElementById('integrazo_fwcrm_form-auth-cancel-btn');
            var close = document.getElementById('integrazo_fwcrm_form-auth-close-btn');
            [submitBtn, cancel, close].forEach(function (btn) {
                if (btn) { btn.disabled = on; }
            });
            if (submitBtn) {
                submitBtn.classList.toggle('integrazo_fwcrm_form-loading', on);
                submitBtn.setAttribute('aria-busy', on ? 'true' : 'false');
                if (on) {
                    submitBtn.dataset.label = submitBtn.textContent;
                    submitBtn.textContent = __('Checking…', 'crm-integration-freshworks-any-form');
                } else if (submitBtn.dataset.label) {
                    submitBtn.textContent = submitBtn.dataset.label;
                }
            }
            overlay.classList.toggle('integrazo_fwcrm_form-busy', on);
        }

        authForm.addEventListener('submit', function (e) {
            if (overlay.classList.contains('integrazo_fwcrm_form-busy')) {
                e.preventDefault();
                return;
            }
            var btn = e.submitter || submitBtn;
            if (btn && btn.name) {
                var hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = btn.name;
                hidden.value = btn.value || '1';
                authForm.appendChild(hidden);
            }
            window.setTimeout(function () { setAuthBusy(true); }, 0);
        });

        // Coming back with the Back button: the page may be restored as it was left (bound once; it acts on the popup on screen).
        once('settings.authPopupPageshow', function () {
            window.addEventListener('pageshow', function (e) {
                var live = overlayEl();
                if (e.persisted && live && live.classList.contains('integrazo_fwcrm_form-busy') && window.integrazo_fwcrm_form_auth_popup) {
                    window.integrazo_fwcrm_form_auth_popup.unbusy();
                }
            });
        });

        window.integrazo_fwcrm_form_auth_popup = {
            add: function () { setMode('add'); openPopup(); },
            edit: function (data) { setMode('edit', data); openPopup(); },
            unbusy: function () {
                authForm.querySelectorAll('input[type="hidden"][name="save_auth"]').forEach(function (h) { h.remove(); });
                setAuthBusy(false);
            }
        };

        ['integrazo_fwcrm_form-auth-close-btn', 'integrazo_fwcrm_form-auth-cancel-btn'].forEach(function (id) {
            var btn = document.getElementById(id);
            if (btn) {
                btn.addEventListener('click', closePopup);
            }
        });
        overlay.addEventListener('mousedown', function (e) {
            if (e.target === overlay) {
                closePopup();
            }
        });
        once('settings.authPopupEscape', function () {
            document.addEventListener('keydown', function (e) {
                var open = overlayEl();
                if (e.key === 'Escape' && open && open.classList.contains('show') && !open.classList.contains('integrazo_fwcrm_form-busy') && !open.querySelector('.integrazo_fwcrm_form-conn-key-loading')) {
                    open.classList.remove('show');
                    open.setAttribute('aria-hidden', 'true');
                }
            });
        });
    }

    // ---- connections table: client-side paging -------------------------------------------------------------------------------
    // No search, filter or sort (the table is usually short); the same footer as the Setup and Logs tables.
    function initConnectionsPagination() {
        var tableBody = document.getElementById('integrazo_fwcrm_form-connections-table-body');
        if (!tableBody) {
            return;
        }

        var perPageDropdown = document.getElementById('integrazo_fwcrm_form-connections-per-page');
        var prevBtn = document.getElementById('integrazo_fwcrm_form-connections-prev');
        var nextBtn = document.getElementById('integrazo_fwcrm_form-connections-next');
        var pagesEl = document.getElementById('integrazo_fwcrm_form-connections-pages');
        var showingEl = document.getElementById('integrazo_fwcrm_form-connections-showing-text');

        var allRows = Array.prototype.slice.call(tableBody.querySelectorAll('tr')).filter(function (row) {
            return !row.classList.contains('integrazo_fwcrm_form-setup-no-items');
        });
        if (allRows.length === 0) {
            return;
        }
        // Already wired for this table: initialising twice must not bind twice.
        if (!fresh(tableBody, 'settings-connections')) {
            return;
        }

        var state = {
            perPage: parseInt(perPageDropdown && perPageDropdown.dataset.value, 10) || 10,
            page: 1
        };

        function renderPager(totalPages) {
            pagesEl.innerHTML = '';
            for (var i = 1; i <= totalPages; i++) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'integrazo_fwcrm_form-pager-page';
                btn.textContent = String(i);
                btn.setAttribute('aria-current', i === state.page ? 'true' : 'false');
                btn.dataset.page = String(i);
                pagesEl.appendChild(btn);
            }
        }

        function render() {
            var total = allRows.length;
            var totalPages = Math.max(1, Math.ceil(total / state.perPage));
            if (state.page > totalPages) {
                state.page = totalPages;
            }
            var start = (state.page - 1) * state.perPage;
            var end = start + state.perPage;

            allRows.forEach(function (row, index) {
                row.hidden = index < start || index >= end;
            });

            if (showingEl) {
                showingEl.textContent = wp.i18n.sprintf(
                    /* translators: 1: first row number shown, 2: last row number shown, 3: total connections */
                    __('Showing %1$s–%2$s of %3$s connections', 'crm-integration-freshworks-any-form'),
                    String(start + 1),
                    String(Math.min(end, total)),
                    String(total)
                );
            }
            renderPager(totalPages);
            if (prevBtn) {
                prevBtn.disabled = state.page <= 1;
            }
            if (nextBtn) {
                nextBtn.disabled = state.page >= totalPages;
            }
        }

        if (perPageDropdown && window.integrazo_fwcrm_form_init_dropdown) {
            window.integrazo_fwcrm_form_init_dropdown(perPageDropdown, function (value) {
                state.perPage = parseInt(value, 10) || 10;
                state.page = 1;
                render();
            });
        }
        if (prevBtn) {
            prevBtn.addEventListener('click', function () {
                if (state.page > 1) {
                    state.page--;
                    render();
                }
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                state.page++;
                render();
            });
        }
        if (pagesEl) {
            pagesEl.addEventListener('click', function (e) {
                var btn = e.target.closest('.integrazo_fwcrm_form-pager-page');
                if (!btn) {
                    return;
                }
                state.page = parseInt(btn.dataset.page, 10) || 1;
                render();
            });
        }
        render();

        // Let a refresh after an action (the router) keep what is on screen.
        if (window.integrazo_fwcrm_form_views && window.integrazo_fwcrm_form_views.tableState) {
            window.integrazo_fwcrm_form_views.tableState.register('connections', {
                alive: function () {
                    return document.body.contains(tableBody);
                },
                get: function () {
                    return { perPage: state.perPage, page: state.page };
                },
                set: function (saved) {
                    if (perPageDropdown && window.integrazo_fwcrm_form_set_dropdown && window.integrazo_fwcrm_form_set_dropdown(perPageDropdown, String(saved.perPage))) {
                        state.perPage = saved.perPage;
                    }
                    state.page = saved.page; // render() moves a page that no longer exists to the last one
                    render();
                }
            });
        }
    }

    // ---- connections row menu, Test connection, Reconnect -------------------------------------------------------------------
    function initConnectionMenu() {
        once('settings.connMenu', function () {
            var openTrigger = null;
            var testing = false;

            function panel() {
                return document.getElementById('integrazo_fwcrm_form-connections-row-menu');
            }
            function close() {
                var p = panel();
                if (p) {
                    p.hidden = true;
                }
                if (openTrigger) {
                    openTrigger.setAttribute('aria-expanded', 'false');
                }
                openTrigger = null;
            }
            function open(trigger) {
                var p = panel();
                openTrigger = trigger;
                p.hidden = false;
                trigger.setAttribute('aria-expanded', 'true');
                var rect = trigger.getBoundingClientRect();
                var pr = p.getBoundingClientRect();
                var top = rect.bottom + 6;
                if (top + pr.height > window.innerHeight) {
                    top = Math.max(6, rect.top - pr.height - 6);
                }
                p.style.top = top + 'px';
                p.style.left = Math.max(6, Math.min(rect.right - pr.width, window.innerWidth - pr.width - 6)) + 'px';
            }

            // "Edit key": opens the Edit popup of the connection (its name and address filled in, the key box empty).
            function reconnect(source) {
                if (window.integrazo_fwcrm_form_auth_popup) {
                    window.integrazo_fwcrm_form_auth_popup.edit({
                        id: source.dataset.accountId,
                        name: source.dataset.accountName || '',
                        domain: source.dataset.domain || ''
                    });
                    return false;
                }
                var editUrl = source.dataset.editUrl;
                if (editUrl) {
                    navigate(editUrl);
                }
                return false;
            }

            function rename(trigger) {
                var accountId = parseInt(trigger.getAttribute('data-account-id'), 10) || 0;
                var name = trigger.getAttribute('data-account-name') || '';
                window.integrazo_fwcrm_form_confirm({
                    title: __('Rename connection', 'crm-integration-freshworks-any-form'),
                    body: __('Enter a new name for this connection. Its address and API key are not changed.', 'crm-integration-freshworks-any-form'),
                    okLabel: __('Rename', 'crm-integration-freshworks-any-form'),
                    busyLabel: __('Renaming…', 'crm-integration-freshworks-any-form'),
                    danger: false,
                    input: { value: name, placeholder: __('Connection name', 'crm-integration-freshworks-any-form') },
                    onConfirm: function (newName, done) {
                        window.integrazo_fwcrm_form_views.postAction({
                            action: 'integrazo_fwcrm_form_rename_connection_action',
                            nonceKey: 'rename_connection',
                            busyKey: 'rename-connection',
                            data: { account_id: accountId, account_name: newName },
                            changes: 'connection',
                            onFinish: done,
                            fallback: function () { submitFallback('connection_rename', { id: accountId, name: newName }); },
                            onSuccess: function (result) { toast('success', result.message); refreshView(); },
                            onFailure: function (result) { toast('failed', result.error); }
                        });
                    }
                });
            }

            function remove(trigger) {
                var accountId = parseInt(trigger.getAttribute('data-account-id'), 10) || 0;
                var name = trigger.getAttribute('data-account-name') || '';
                var url = trigger.getAttribute('data-delete-url');
                window.integrazo_fwcrm_form_confirm({
                    title: wp.i18n.sprintf(
                        /* translators: %s: the name of the connection */
                        __('Remove connection "%s"?', 'crm-integration-freshworks-any-form'),
                        name
                    ),
                    body: trigger.getAttribute('data-delete-confirm') || '',
                    okLabel: __('Remove', 'crm-integration-freshworks-any-form'),
                    busyLabel: __('Removing…', 'crm-integration-freshworks-any-form'),
                    onConfirm: function (value, done) {
                        // AJAX first; the old delete link (with its nonce) is the fallback and does the whole job with a page load.
                        window.integrazo_fwcrm_form_views.postAction({
                            action: 'integrazo_fwcrm_form_delete_connection_action',
                            nonceKey: 'delete_connection',
                            busyKey: 'delete-connection',
                            data: { account_id: accountId },
                            changes: 'connection',
                            onFinish: done,
                            fallback: function () { navigate(url); },
                            onSuccess: function (result) { toast('success', result.message); refreshView(); },
                            onFailure: function (result) { toast('failed', result.error); }
                        });
                    }
                });
            }

            document.addEventListener('click', function (e) {
                // "Test connection" button in the Status column.
                var testBtn = e.target.closest ? e.target.closest('.integrazo_fwcrm_form-conn-test-btn') : null;
                if (testBtn) {
                    e.preventDefault();
                    testConnection(testBtn, parseInt(testBtn.getAttribute('data-account-id'), 10) || 0);
                    return;
                }

                // "Edit key" button next to Edit in the Actions column.
                var reconnectBtn = e.target.closest ? e.target.closest('.integrazo_fwcrm_form-row-reconnect-btn') : null;
                if (reconnectBtn) {
                    e.preventDefault();
                    if (reconnectBtn.disabled) {
                        return;
                    }
                    var label = reconnectBtn.querySelector('.integrazo_fwcrm_form-row-reconnect-label');
                    if (reconnect(reconnectBtn)) {
                        reconnectBtn.disabled = true;
                        reconnectBtn.classList.add('integrazo_fwcrm_form-loading');
                        if (label) {
                            label.textContent = __('Opening…', 'crm-integration-freshworks-any-form');
                        }
                    }
                    return;
                }

                var p = panel();
                if (!p) {
                    return;
                }
                if (p.contains(e.target)) {
                    var item = e.target.closest('[data-row-action]');
                    if (item && openTrigger) {
                        e.preventDefault();
                        var action = item.getAttribute('data-row-action');
                        var trigger = openTrigger;
                        if (action === 'test') {
                            // The spinner runs inside the menu item; the menu closes when the check is over.
                            testConnection(item, parseInt(trigger.getAttribute('data-account-id'), 10) || 0, close);
                            return;
                        }
                        close();
                        if (action === 'reconnect') {
                            reconnect(trigger);
                        } else if (action === 'rename') {
                            rename(trigger);
                        } else if (action === 'delete') {
                            remove(trigger);
                        }
                    }
                    return;
                }
                var menuBtn = e.target.closest('.integrazo_fwcrm_form-row-menu-btn[data-account-id]');
                if (menuBtn) {
                    if (openTrigger === menuBtn) {
                        close();
                    } else {
                        open(menuBtn);
                    }
                    return;
                }
                if (openTrigger && !testing) {
                    close();
                }
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && openTrigger && !testing) {
                    var trigger = openTrigger;
                    close();
                    trigger.focus();
                }
            });
            window.addEventListener('scroll', function () { if (!testing) { close(); } }, true);
            window.addEventListener('resize', function () { if (!testing) { close(); } });

            // Test connection: asks Freshsales for the fields of the Contacts module (the wizard's Test connection request); nothing is saved.
            // The Status column button and the menu item both come here: a spinner while it runs, the result as a toast.
            // A successful test that left the connection un-flagged: its "Reconnect needed" badge goes, and the router's cached
            // views (they still show the badge and the Setup warning icon) are dropped, so nothing stale is shown.
            function dropReconnectBadge(accountId) {
                var testBtn = document.querySelector('.integrazo_fwcrm_form-conn-test-btn[data-account-id="' + accountId + '"]');
                var row = testBtn ? testBtn.closest('tr') : null;
                var badge = row ? row.querySelector('.integrazo_fwcrm_form-reconnect-badge') : null;
                if (!badge) {
                    return;
                }
                badge.remove();
                if (window.integrazo_fwcrm_form_state && typeof window.integrazo_fwcrm_form_state.clear === 'function') {
                    window.integrazo_fwcrm_form_state.clear();
                }
            }

            function testConnection(el, accountId, afterwards) {
                var settings = window.integrazo_fwcrm_form_field_mapping;
                if (!settings || !window.jQuery || !accountId || testing || el.disabled) {
                    return;
                }
                testing = true;
                el.disabled = true;
                var label = el.querySelector ? el.querySelector('.integrazo_fwcrm_form-conn-test-label') : null;
                var spinner = null;
                if (label) {
                    el.classList.add('integrazo_fwcrm_form-loading');
                    label.textContent = __('Testing…', 'crm-integration-freshworks-any-form');
                } else {
                    spinner = document.createElement('span');
                    spinner.className = 'integrazo_fwcrm_form-spinner';
                    el.appendChild(spinner);
                }
                window.jQuery.ajax({
                    url: settings.ajax_url,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'integrazo_fwcrm_form_handle_request',
                        action_key: 'test_connection',
                        account_id: accountId,
                        security: settings.field_mapping_nonce
                    },
                    success: function (response) {
                        if (response && response.success) {
                            if (!(response.data && response.data.flagged === true)) {
                                dropReconnectBadge(accountId);
                                if (window.integrazo_fwcrm_form_apply_reconnect_banner && response.data && typeof response.data.banner === 'string') {
                                    window.integrazo_fwcrm_form_apply_reconnect_banner(response.data.banner);
                                }
                            }
                            toast('success', (response.data && response.data.message) || __('The connection works.', 'crm-integration-freshworks-any-form'));
                        } else {
                            toast('failed', (response && response.data && response.data.error) || __('Connection test failed. Check the address and API key of the connection and try again.', 'crm-integration-freshworks-any-form'));
                        }
                    },
                    error: function () {
                        toast('failed', __('A network error occurred. Please check your connection or try again later.', 'crm-integration-freshworks-any-form'));
                    },
                    complete: function () {
                        testing = false;
                        el.disabled = false;
                        if (label) {
                            el.classList.remove('integrazo_fwcrm_form-loading');
                            label.textContent = el.getAttribute('data-label') || __('Test connection', 'crm-integration-freshworks-any-form');
                        }
                        if (spinner && spinner.parentNode) {
                            spinner.parentNode.removeChild(spinner);
                        }
                        if (afterwards) {
                            afterwards();
                        }
                    }
                });
            }
        });
    }

    // ---- Notification field validation (mirrors integrazo_fwcrm_form_validate_email_list() in PHP) ----------------------------------------
    var EMAIL_RE = /^[^\s@,;]+@[^\s@,;]+\.[A-Za-z]{2,}$/;
    var EMAIL_MAX = 255;
    var SUBJECT_MAX = 150;
    var RECIPIENTS_MAX = 10;
    var sprintf = wp.i18n.sprintf;

    /** Returns an error message for a comma-separated email list, or '' if it is fine. */
    function emailListError(raw, label) {
        var value = (raw || '').trim();
        if (!value) {
            /* translators: %s: name of the setting */
            return sprintf(__('%s is required. Enter at least one email address.', 'crm-integration-freshworks-any-form'), label);
        }
        if (value.length > EMAIL_MAX) {
            /* translators: 1: name of the setting, 2: maximum number of characters */
            return sprintf(__('%1$s is too long (maximum %2$d characters).', 'crm-integration-freshworks-any-form'), label, EMAIL_MAX);
        }
        var seen = {};
        var count = 0;
        var parts = value.split(',');
        for (var i = 0; i < parts.length; i++) {
            var email = parts[i].trim();
            if (!email) {
                /* translators: %s: name of the setting */
                return sprintf(__('%s has an empty entry. Separate email addresses with a single comma, with no extra commas.', 'crm-integration-freshworks-any-form'), label);
            }
            if (!EMAIL_RE.test(email)) {
                /* translators: 1: name of the setting, 2: the email address that was entered */
                return sprintf(__('%1$s: "%2$s" is not a valid email address. Use a comma to separate multiple emails.', 'crm-integration-freshworks-any-form'), label, email);
            }
            if (!seen[email.toLowerCase()]) {
                seen[email.toLowerCase()] = true;
                count++;
            }
        }
        if (count > RECIPIENTS_MAX) {
            /* translators: 1: name of the setting, 2: maximum number of addresses */
            return sprintf(__('%1$s has too many addresses (maximum %2$d).', 'crm-integration-freshworks-any-form'), label, RECIPIENTS_MAX);
        }
        return '';
    }

    function setInvalid(field, invalid) {
        if (field) {
            field.classList.toggle('integrazo_fwcrm_form-setting-input--invalid', invalid);
            field.setAttribute('aria-invalid', invalid ? 'true' : 'false');
        }
    }

    /** Checks the enabled notification options; shows a toast and focuses the first bad field. */
    function validateNotifications(form) {
        var checks = [
            { toggle: 'integrazo_fwcrm_form_error_notification', field: 'integrazo_fwcrm_form_error_notification_email', label: __('Failed-submission email: "Send to"', 'crm-integration-freshworks-any-form'), type: 'email' },
            { toggle: 'integrazo_fwcrm_form_error_notification', field: 'integrazo_fwcrm_form_error_notification_subject', label: __('Failed-submission email: "Email subject"', 'crm-integration-freshworks-any-form'), type: 'subject' },
            { toggle: 'integrazo_fwcrm_form_deactivate_notification', field: 'integrazo_fwcrm_form_deactivate_notification_email', label: __('Deactivation email: "Send to"', 'crm-integration-freshworks-any-form'), type: 'email' }
        ];
        var firstBad = null;
        var message = '';

        checks.forEach(function (c) {
            var toggle = form.elements[c.toggle];
            var field = form.elements[c.field];
            var error = '';
            if (toggle && toggle.checked && field) {
                if (c.type === 'email') {
                    error = emailListError(field.value, c.label);
                } else if (!field.value.trim()) {
                    /* translators: %s: name of the setting */
                    error = sprintf(__('%s is required.', 'crm-integration-freshworks-any-form'), c.label);
                } else if (field.value.length > SUBJECT_MAX) {
                    /* translators: 1: name of the setting, 2: maximum number of characters */
                    error = sprintf(__('%1$s is too long (maximum %2$d characters).', 'crm-integration-freshworks-any-form'), c.label, SUBJECT_MAX);
                }
            }
            setInvalid(field, !!error);
            if (error && !firstBad) {
                firstBad = field;
                message = error;
            }
        });

        if (firstBad) {
            // The Notifications sub-tab may not be the one showing.
            if (!firstBad.offsetParent) {
                showMenu('notifications', true);
            }
            toast('failed', message);
            firstBad.focus();
            return false;
        }
        return true;
    }

    /** Save button: disabled with a spinner and "Saving..." while the request runs. */
    function setSaving(button, saving) {
        if (!button) {
            return;
        }
        if (saving) {
            button.dataset.label = button.textContent;
            button.textContent = __('Saving…', 'crm-integration-freshworks-any-form');
        } else if (button.dataset.label) {
            button.textContent = button.dataset.label;
        }
        button.disabled = saving;
        button.classList.toggle('integrazo_fwcrm_form-loading', saving);
        button.setAttribute('aria-busy', saving ? 'true' : 'false');
    }

    /** A field that was marked wrong loses the mark as soon as it is edited. */
    function initNotificationFieldReset() {
        once('settings.field-reset', function () {
            document.addEventListener('input', function (e) {
                if (e.target && e.target.classList && e.target.classList.contains('integrazo_fwcrm_form-setting-input--invalid')) {
                    setInvalid(e.target, false);
                }
            });
        });
    }

    /**
     * The licence form is an ordinary page post. Disabling the submit button would drop its name from the request, so it is
     * copied into a hidden field first, then the loading state is shown.
     */
    function initLicenseSubmit() {
        once('settings.license-submit', function () {
            document.addEventListener('submit', function (e) {
                var form = e.target;
                if (!form || !form.classList || !form.classList.contains('integrazo_fwcrm_form-license-form')) {
                    return;
                }
                var button = e.submitter || form.querySelector('[type="submit"]');
                if (!button || button.disabled) {
                    return;
                }
                if (button.name) {
                    var hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = button.name;
                    hidden.value = button.value || '1';
                    form.appendChild(hidden);
                }
                var busyLabel = button.name === 'integrazo_fwcrm_form_revoke_request_key' ? __('Deactivating…', 'crm-integration-freshworks-any-form') : __('Processing…', 'crm-integration-freshworks-any-form');
                button.dataset.label = button.textContent;
                button.textContent = busyLabel;
                button.classList.add('integrazo_fwcrm_form-loading');
                button.setAttribute('aria-busy', 'true');
                // After the submit has been collected.
                window.setTimeout(function () {
                    button.disabled = true;
                }, 0);
            });
        });
    }

    // Notifications + General: one form. The save is one AJAX request (a shared server function) and a toast; the page stays as
    // it is. If the AJAX route cannot be used the form is posted the old way (admin-post.php, with a page load).
    var SETTINGS_FIELDS = [
        'integrazo_fwcrm_form_menu',
        'integrazo_fwcrm_form_delete_data_on_uninstall',
        'integrazo_fwcrm_form_error_notification',
        'integrazo_fwcrm_form_error_notification_email',
        'integrazo_fwcrm_form_error_notification_subject',
        'integrazo_fwcrm_form_deactivate_notification',
        'integrazo_fwcrm_form_deactivate_notification_email'
    ];

    function initSettingsSave() {
        once('settings.save', function () {
            document.addEventListener('submit', function (e) {
                var form = e.target;
                if (!form || form.id !== 'integrazo_fwcrm_form-settings-form') {
                    return;
                }
                var cfg = window.integrazo_fwcrm_form_router;
                if (!window.integrazo_fwcrm_form_router_api || !cfg || !cfg.action_nonces || !cfg.action_nonces.save_settings) {
                    // The old form post: the browser check below still stops an obviously wrong address before the request.
                    if (!validateNotifications(form)) {
                        e.preventDefault();
                    }
                    return;
                }
                e.preventDefault();
                if (!validateNotifications(form)) {
                    return;
                }
                var button = form.querySelector('.integrazo_fwcrm_form-settings-save');
                var data = {};
                SETTINGS_FIELDS.forEach(function (name) {
                    var field = form.elements[name];
                    if (!field) {
                        return;
                    }
                    if (field.type === 'checkbox') {
                        data[name] = field.checked ? 'yes' : 'no';
                    } else {
                        data[name] = field.value;
                    }
                });
                setSaving(button, true);
                window.integrazo_fwcrm_form_views.postAction({
                    action: 'integrazo_fwcrm_form_save_settings_action',
                    nonceKey: 'save_settings',
                    busyKey: 'save-settings',
                    data: data,
                    changes: 'settings',
                    onFinish: function () {
                        setSaving(button, false);
                    },
                    // Not form.submit(): the Save button is named "submit" in some themes, which shadows it.
                    fallback: function () { window.HTMLFormElement.prototype.submit.call(form); },
                    onSuccess: function (result) { toast('success', result.message); },
                    onFailure: function (result) { toast('failed', result.error); }
                });
            });
        });
    }

    function initSettings() {
        initNotices();
        initSettingsSave();
        initNotificationFieldReset();
        initLicenseSubmit();
        initTabs();
        initSwitches();
        initLicenseCopy();
        initPopup();
        initConnectionsPagination();
        initConnectionMenu();
    }

    if (window.integrazo_fwcrm_form_views) {
        window.integrazo_fwcrm_form_views.register('settings', initSettings);
    }

    // The old helper stays: the Add Connection button and any older markup call it.
    window.integrazo_fwcrm_form_showAccount = function () {
        if (window.integrazo_fwcrm_form_auth_popup) {
            window.integrazo_fwcrm_form_auth_popup.add();
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSettings);
    } else {
        initSettings();
    }
})(window, document);

// Empty Connections message: the words "Add Connection" are a button that does what the main Add Connection button does.
(function () {
    'use strict';
    if (window.integrazo_fwcrm_form_hintAddBound) {
        return;
    }
    window.integrazo_fwcrm_form_hintAddBound = true;
    document.addEventListener('click', function (e) {
        var link = e.target && e.target.closest ? e.target.closest('#integrazo_fwcrm_form-hint-add-account') : null;
        if (!link) {
            return;
        }
        var main = document.getElementById('integrazo_fwcrm_form-add-account-btn');
        if (main) {
            e.preventDefault();
            main.click();
        }
    });
})();
