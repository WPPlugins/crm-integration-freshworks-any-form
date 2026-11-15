/**
 * Setup tab: filter bar, sorting and paging over the rows the server rendered, the row "..." menu, the status
 * switch and the Add Integration buttons. Nothing here changes what is saved: Edit / Delete are the same links with
 * the same nonces, and the status switch sends the same request the old list did.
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

    function markChanged(kind) {
        if (window.integrazo_fwcrm_form_state) {
            window.integrazo_fwcrm_form_state.changed(kind);
        }
    }

    // Show the list again with fresh data (the router keeps the search, filters, sort and page), or reload without it.
    function refreshView() {
        if (window.integrazo_fwcrm_form_router_api && window.integrazo_fwcrm_form_router_api.refresh()) {
            return;
        }
        window.location.reload();
    }

    // The fallback of an action that has no link of its own: a plain form post to admin-post.php (the same shared function
    // runs there), used when the router is off or the AJAX request could not be used.
    function submitFallback(doKey, fields) {
        var card = document.getElementById('integrazo_fwcrm_form-setup-card');
        var nonceKey = { integration_bulk: 'fbBulk', integration_rename: 'fbRename', integration_duplicate: 'fbDuplicate' }[doKey];
        if (!card || !card.dataset.fbUrl || !card.dataset[nonceKey]) {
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
        add('_wpnonce', card.dataset[nonceKey]);
        Object.keys(fields).forEach(function (key) {
            if (Array.isArray(fields[key])) {
                fields[key].forEach(function (value) { add(key + '[]', value); });
            } else {
                add(key, fields[key]);
            }
        });
        document.body.appendChild(form);
        form.submit();
    }

    // Bind-once helper for document-level handlers (a view can be initialised more than once).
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

    // The Edit view could not reach Freshsales: tell the person (a toast) and leave for the page named. With the router the
    // toast stays on screen over the next view; on a full page load it gets a moment to be read first.
    function initViewError() {
        var error = window.integrazo_fwcrm_form_view_error;
        if (error && error.message) {
            window.integrazo_fwcrm_form_view_error = null;
            if (window.integrazo_fwcrm_form_alerts) {
                window.integrazo_fwcrm_form_alerts.show({ type: 'failed', message: error.message });
            }
            if (error.redirect) {
                if (typeof window.integrazo_fwcrm_form_navigate === 'function') {
                    navigate(error.redirect);
                } else {
                    window.setTimeout(function () { navigate(error.redirect); }, 2500);
                }
            }
        }
    }

    function initNotice() {
        var notice = window.integrazo_fwcrm_form_setup_notice;
        if (notice && notice.message) {
            toast(notice.type === 'failed' ? 'failed' : 'success', notice.message);
            window.integrazo_fwcrm_form_setup_notice = null;
        }
    }

    // "+ Add Integration" (header button and the empty-state button) opens the existing wizard popup.
    function initAddButton() {
        once('setup.add', function () {
            document.addEventListener('click', function (e) {
                if (!e.target.closest('#integrazo_fwcrm_form-setup-add-btn, .integrazo_fwcrm_form-setup-empty-add')) {
                    return;
                }
                e.preventDefault();
                if (typeof window.integrazo_fwcrm_form_showIntegrationForm === 'function') {
                    window.integrazo_fwcrm_form_showIntegrationForm();
                }
            });
        });
    }

    // Row "..." menu: View logs / Delete. Delete asks first, then goes to the same delete link (with its nonce) as before.
    function initRowMenu() {
        once('setup.rowMenu', function () {
            var openTrigger = null;

            function getPanel() {
                return document.getElementById('integrazo_fwcrm_form-setup-row-menu');
            }

            function close() {
                var panel = getPanel();
                if (panel) {
                    panel.hidden = true;
                }
                if (openTrigger) {
                    openTrigger.setAttribute('aria-expanded', 'false');
                }
                openTrigger = null;
            }

            function open(trigger) {
                var panel = getPanel();
                openTrigger = trigger;
                panel.hidden = false;
                trigger.setAttribute('aria-expanded', 'true');

                var rect = trigger.getBoundingClientRect();
                var panelRect = panel.getBoundingClientRect();
                var top = rect.bottom + 6;
                if (top + panelRect.height > window.innerHeight) {
                    top = Math.max(6, rect.top - panelRect.height - 6);
                }
                var left = Math.max(6, Math.min(rect.right - panelRect.width, window.innerWidth - panelRect.width - 6));
                panel.style.top = top + 'px';
                panel.style.left = left + 'px';
            }

            function runItem(item) {
                var trigger = openTrigger;
                var action = item.getAttribute('data-row-action');
                var name = trigger.getAttribute('data-integration-name') || '';
                if (action === 'view_logs') {
                    item.setAttribute('href', trigger.getAttribute('data-view-logs-url') || '#');
                    close();
                    navigate(trigger.getAttribute('data-view-logs-url') || '#');
                    return;
                }
                var integrationId = parseInt(trigger.getAttribute('data-integration-id'), 10) || 0;
                if (action === 'rename') {
                    close();
                    window.integrazo_fwcrm_form_confirm({
                        title: __('Rename integration', 'crm-integration-freshworks-any-form'),
                        body: __('Enter a new name for this integration.', 'crm-integration-freshworks-any-form'),
                        okLabel: __('Rename', 'crm-integration-freshworks-any-form'),
                        busyLabel: __('Renaming…', 'crm-integration-freshworks-any-form'),
                        danger: false,
                        input: { value: name, placeholder: __('Integration name', 'crm-integration-freshworks-any-form') },
                        onConfirm: function (newName, done) {
                            window.integrazo_fwcrm_form_views.postAction({
                                action: 'integrazo_fwcrm_form_rename_integration_action',
                                nonceKey: 'rename_integration',
                                busyKey: 'rename-integration',
                                data: { integration_id: integrationId, integration_name: newName },
                                changes: 'integration',
                                onFinish: done,
                                fallback: function () { submitFallback('integration_rename', { id: integrationId, name: newName }); },
                                onSuccess: function (result) { toast('success', result.message); refreshView(); },
                                onFailure: function (result) { toast('failed', result.error); }
                            });
                        }
                    });
                    return;
                }
                if (action === 'duplicate') {
                    close();
                    window.integrazo_fwcrm_form_confirm({
                        title: __('Duplicate integration', 'crm-integration-freshworks-any-form'),
                        body: __('The copy has the same form, connection, field mapping and filter conditions. Give it a name.', 'crm-integration-freshworks-any-form'),
                        okLabel: __('Duplicate', 'crm-integration-freshworks-any-form'),
                        busyLabel: __('Duplicating…', 'crm-integration-freshworks-any-form'),
                        danger: false,
                        input: {
                            value: wp.i18n.sprintf(
                                /* translators: %s: name of the integration that is copied */
                                __('%s (Copy)', 'crm-integration-freshworks-any-form'),
                                name
                            ),
                            placeholder: __('Integration name', 'crm-integration-freshworks-any-form')
                        },
                        onConfirm: function (copyName, done) {
                            window.integrazo_fwcrm_form_views.postAction({
                                action: 'integrazo_fwcrm_form_duplicate_integration_action',
                                nonceKey: 'duplicate_integration',
                                busyKey: 'duplicate-integration',
                                data: { integration_id: integrationId, integration_name: copyName },
                                changes: 'integration',
                                onFinish: done,
                                fallback: function () { submitFallback('integration_duplicate', { id: integrationId, name: copyName }); },
                                onSuccess: function (result) { toast('success', result.message); refreshView(); },
                                onFailure: function (result) { toast('failed', result.error); }
                            });
                        }
                    });
                    return;
                }
                if (action === 'delete') {
                    var deleteUrl = trigger.getAttribute('data-delete-url');
                    var body = trigger.getAttribute('data-delete-confirm') || '';
                    close();
                    window.integrazo_fwcrm_form_confirm({
                        title: __('Delete this integration?', 'crm-integration-freshworks-any-form'),
                        body: body || name,
                        okLabel: __('Delete', 'crm-integration-freshworks-any-form'),
                        busyLabel: __('Deleting…', 'crm-integration-freshworks-any-form'),
                        onConfirm: function (value, done) {
                            // AJAX first; the old delete link (with its nonce) is the fallback and does the whole job with a page load.
                            window.integrazo_fwcrm_form_views.postAction({
                                action: 'integrazo_fwcrm_form_delete_integration_action',
                                nonceKey: 'delete_integration',
                                busyKey: 'delete-integration',
                                data: { integration_id: integrationId },
                                changes: 'integration',
                                onFinish: done,
                                fallback: function () { navigate(deleteUrl); },
                                onSuccess: function (result) { toast('success', result.message); refreshView(); },
                                onFailure: function (result) { toast('failed', result.error); }
                            });
                        }
                    });
                }
            }

            document.addEventListener('click', function (e) {
                var panel = getPanel();
                if (!panel) {
                    return;
                }
                if (panel.contains(e.target)) {
                    var item = e.target.closest('[data-row-action]');
                    if (item && openTrigger) {
                        e.preventDefault();
                        runItem(item);
                    }
                    return;
                }
                var trigger = e.target.closest('.integrazo_fwcrm_form-row-menu-btn');
                if (trigger) {
                    if (openTrigger === trigger) {
                        close();
                    } else {
                        open(trigger);
                    }
                    return;
                }
                close();
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && openTrigger) {
                    var trigger = openTrigger;
                    close();
                    trigger.focus();
                }
            });
            window.addEventListener('scroll', close, true);
            window.addEventListener('resize', close);
        });
    }

    // Lock / warning icon beside a status switch or name: shows its reason on hover and keyboard focus.
    function initProLockTooltip() {
        once('setup.proLockTooltip', function () {
            var tip = null;
            function hide() {
                if (tip) {
                    tip.hidden = true;
                }
            }
            function show(lock) {
                if (!tip) {
                    tip = document.createElement('div');
                    tip.className = 'integrazo_fwcrm_form-pro-tooltip';
                    tip.setAttribute('role', 'tooltip');
                    document.body.appendChild(tip);
                }
                tip.textContent = lock.getAttribute('data-tooltip') || '';
                tip.hidden = false;
                var r = lock.getBoundingClientRect();
                var w = tip.offsetWidth;
                var h = tip.offsetHeight;
                var left = Math.max(8, Math.min(r.left + r.width / 2 - w / 2, window.innerWidth - w - 8));
                var top = r.top - h - 8;
                if (top < 8) {
                    top = r.bottom + 8;
                }
                tip.style.left = left + 'px';
                tip.style.top = top + 'px';
            }
            function lockOf(e) {
                return e.target.closest ? e.target.closest('.integrazo_fwcrm_form-pro-lock') : null;
            }
            document.addEventListener('mouseover', function (e) {
                var lock = lockOf(e);
                if (lock) {
                    show(lock);
                }
            });
            document.addEventListener('mouseout', function (e) {
                if (lockOf(e)) {
                    hide();
                }
            });
            document.addEventListener('focusin', function (e) {
                var lock = lockOf(e);
                if (lock) {
                    show(lock);
                }
            });
            document.addEventListener('focusout', hide);
            window.addEventListener('scroll', hide, true);
        });
    }

    // The status switch sends the request the old list sent (same action, fields and nonce) and undoes itself if the
    // server says no (for example a premium integration on the Free version).
    function initStatusToggle() {
        once('setup.statusToggle', function () {
            document.addEventListener('change', function (e) {
                var checkbox = e.target.closest ? e.target.closest('.integrazo_fwcrm_form-setup-toggle-input') : null;
                if (!checkbox || checkbox.disabled) {
                    return;
                }
                var integrationId = parseInt(checkbox.dataset.integrationId, 10);
                var settings = window.integrazo_fwcrm_form_field_mapping;
                if (!integrationId || !settings || !window.jQuery) {
                    return;
                }
                var isActive = checkbox.checked;
                var row = checkbox.closest('tr');
                checkbox.disabled = true;
                // Loading spinner beside the toggle until the request ends (it is placed by the CSS, so the toggle never shifts).
                var switchEl = checkbox.closest('.integrazo_fwcrm_form-setup-toggle-switch');
                var spinner = document.createElement('span');
                spinner.className = 'integrazo_fwcrm_form-spinner integrazo_fwcrm_form-toggle-spinner';
                spinner.setAttribute('aria-hidden', 'true');
                if (switchEl) {
                    switchEl.appendChild(spinner);
                }
                window.jQuery.ajax({
                    url: settings.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'integrazo_fwcrm_form_integration_status',
                        integration_id: integrationId,
                        integration_status: isActive,
                        security: settings.field_mapping_nonce
                    },
                    success: function (response) {
                        if (response && response.success === false) {
                            checkbox.checked = !isActive;
                            toast('failed', response.data && response.data.message ? response.data.message : __('The integration status could not be changed.', 'crm-integration-freshworks-any-form'));
                            return;
                        }
                        if (row) {
                            row.dataset.status = isActive ? '1' : '0';
                            updateStatusCounts();
                        }
                        toast('success', isActive ? __('Integration activated.', 'crm-integration-freshworks-any-form') : __('Integration paused.', 'crm-integration-freshworks-any-form'));
                        // The other views the router keeps (Logs, Settings) mention the integration's state.
                        if (window.integrazo_fwcrm_form_state) {
                            window.integrazo_fwcrm_form_state.changed('integration');
                        }
                    },
                    error: function () {
                        checkbox.checked = !isActive;
                        toast('failed', __('The integration status could not be changed.', 'crm-integration-freshworks-any-form'));
                    },
                    complete: function () {
                        checkbox.disabled = false;
                        if (spinner.parentNode) {
                            spinner.parentNode.removeChild(spinner);
                        }
                    }
                });
            });
        });
    }

    // The All / Active / Paused counters follow a switch that was just flipped.
    function updateStatusCounts() {
        var rows = document.querySelectorAll('#integrazo_fwcrm_form-setup-table-body tr[data-status]');
        var active = 0;
        rows.forEach(function (row) {
            if (row.dataset.status === '1') {
                active++;
            }
        });
        var counts = { all: rows.length, '1': active, '0': rows.length - active };
        document.querySelectorAll('.integrazo_fwcrm_form-status-pill').forEach(function (pill) {
            var el = pill.querySelector('.integrazo_fwcrm_form-status-pill-count');
            var key = pill.dataset.statusFilter;
            if (el && Object.prototype.hasOwnProperty.call(counts, key)) {
                el.textContent = String(counts[key]);
            }
        });
    }

    function initTable() {
        var tableBody = document.getElementById('integrazo_fwcrm_form-setup-table-body');
        if (!tableBody || !fresh(tableBody, 'setup-table')) {
            return;
        }

        var searchInput = document.getElementById('integrazo_fwcrm_form-setup-search');
        var statusPills = Array.prototype.slice.call(document.querySelectorAll('.integrazo_fwcrm_form-status-pill'));
        var pluginDropdown = document.getElementById('integrazo_fwcrm_form-setup-plugin-dropdown');
        var sortDropdown = document.getElementById('integrazo_fwcrm_form-setup-sort-dropdown');
        var perPageDropdown = document.getElementById('integrazo_fwcrm_form-setup-per-page');
        var prevBtn = document.getElementById('integrazo_fwcrm_form-setup-prev');
        var nextBtn = document.getElementById('integrazo_fwcrm_form-setup-next');
        var pagesEl = document.getElementById('integrazo_fwcrm_form-setup-pages');
        var showingEl = document.getElementById('integrazo_fwcrm_form-setup-showing-text');

        var allRows = Array.prototype.slice.call(tableBody.querySelectorAll('tr')).filter(function (row) {
            return !row.classList.contains('integrazo_fwcrm_form-setup-no-items');
        });
        if (allRows.length === 0) {
            return;
        }

        var state = {
            searchText: '',
            search: '',
            status: 'all',
            plugin: 'all',
            sort: 'modified_desc',
            perPage: parseInt(perPageDropdown && perPageDropdown.dataset.value, 10) || 10,
            page: 1
        };

        function matches(row) {
            if (state.status !== 'all' && row.dataset.status !== state.status) {
                return false;
            }
            if (state.plugin !== 'all' && row.dataset.plugin !== state.plugin) {
                return false;
            }
            if (state.search) {
                var name = row.dataset.name || '';
                var form = row.dataset.formName || '';
                if (name.indexOf(state.search) === -1 && form.indexOf(state.search) === -1) {
                    return false;
                }
            }
            return true;
        }

        function compare(a, b) {
            switch (state.sort) {
                case 'name_asc':
                    return (a.dataset.name || '').localeCompare(b.dataset.name || '');
                case 'name_desc':
                    return (b.dataset.name || '').localeCompare(a.dataset.name || '');
                case 'form_asc':
                    return (a.dataset.formName || '').localeCompare(b.dataset.formName || '');
                case 'form_desc':
                    return (b.dataset.formName || '').localeCompare(a.dataset.formName || '');
                default:
                    return (parseInt(b.dataset.modifiedTs, 10) || 0) - (parseInt(a.dataset.modifiedTs, 10) || 0);
            }
        }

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
            var filtered = allRows.filter(matches).sort(compare);
            var total = filtered.length;
            var totalPages = Math.max(1, Math.ceil(total / state.perPage));
            if (state.page > totalPages) {
                state.page = totalPages;
            }
            var start = (state.page - 1) * state.perPage;
            var end = start + state.perPage;

            filtered.forEach(function (row) {
                tableBody.appendChild(row);
            });
            allRows.forEach(function (row) {
                row.hidden = true;
            });
            filtered.slice(start, end).forEach(function (row) {
                row.hidden = false;
            });

            if (showingEl) {
                if (total === 0) {
                    showingEl.textContent = __('No integrations match your filters.', 'crm-integration-freshworks-any-form');
                } else {
                    showingEl.textContent = wp.i18n.sprintf(
                        /* translators: 1: first row number, 2: last row number, 3: total number of integrations */
                        __('Showing %1$s–%2$s of %3$s integrations', 'crm-integration-freshworks-any-form'),
                        String(start + 1),
                        String(Math.min(end, total)),
                        String(total)
                    );
                }
            }
            renderPager(totalPages);
            if (prevBtn) {
                prevBtn.disabled = state.page <= 1;
            }
            if (nextBtn) {
                nextBtn.disabled = state.page >= totalPages;
            }
            // The bulk bar follows the rows that are shown.
            tableBody.dispatchEvent(new CustomEvent('integrazo_fwcrm_form:setup-rendered'));
        }

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                state.searchText = this.value;
                state.search = this.value.trim().toLowerCase();
                state.page = 1;
                render();
            });
        }

        statusPills.forEach(function (pill) {
            pill.addEventListener('click', function () {
                statusPills.forEach(function (p) {
                    p.setAttribute('aria-pressed', 'false');
                });
                this.setAttribute('aria-pressed', 'true');
                state.status = this.dataset.statusFilter;
                state.page = 1;
                render();
            });
        });

        function wireDropdown(el, apply) {
            if (el && typeof window.integrazo_fwcrm_form_init_dropdown === 'function') {
                window.integrazo_fwcrm_form_init_dropdown(el, apply);
            }
        }
        wireDropdown(pluginDropdown, function (value) {
            state.plugin = value;
            state.page = 1;
            render();
        });
        wireDropdown(sortDropdown, function (value) {
            state.sort = value;
            render();
        });
        wireDropdown(perPageDropdown, function (value) {
            state.perPage = parseInt(value, 10) || 10;
            state.page = 1;
            render();
        });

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
                if (btn) {
                    state.page = parseInt(btn.dataset.page, 10) || 1;
                    render();
                }
            });
        }

        // Search, status pill, form plugin, sort, rows per page, page and ticked rows: kept when the list is shown again after
        // an action (the router puts them back with tableState.restore()).
        if (window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.tableState.register('setup', {
                alive: function () {
                    return document.body.contains(tableBody);
                },
                get: function () {
                    var ticked = [];
                    tableBody.querySelectorAll('.integrazo_fwcrm_form-setup-row-checkbox:checked').forEach(function (cb) { ticked.push(cb.value); });
                    return {
                        searchText: state.searchText, status: state.status, plugin: state.plugin, sort: state.sort,
                        perPage: state.perPage, page: state.page, ticked: ticked
                    };
                },
                set: function (saved) {
                    state.searchText = saved.searchText || '';
                    state.search = state.searchText.trim().toLowerCase();
                    state.status = saved.status || 'all';
                    state.plugin = saved.plugin || 'all';
                    state.sort = saved.sort || 'modified_desc';
                    state.perPage = saved.perPage || state.perPage;
                    state.page = saved.page || 1;
                    if (searchInput) {
                        searchInput.value = state.searchText;
                    }
                    statusPills.forEach(function (pill) {
                        pill.setAttribute('aria-pressed', pill.dataset.statusFilter === state.status ? 'true' : 'false');
                    });
                    if (typeof window.integrazo_fwcrm_form_set_dropdown === 'function') {
                        window.integrazo_fwcrm_form_set_dropdown(pluginDropdown, state.plugin);
                        window.integrazo_fwcrm_form_set_dropdown(sortDropdown, state.sort);
                        window.integrazo_fwcrm_form_set_dropdown(perPageDropdown, String(state.perPage));
                    }
                    render(); // a page that no longer exists falls back to the last one
                    (saved.ticked || []).forEach(function (value) {
                        var cb = tableBody.querySelector('.integrazo_fwcrm_form-setup-row-checkbox[value="' + String(value).replace(/"/g, '') + '"]');
                        if (cb && !cb.closest('tr').hidden) {
                            cb.checked = true;
                            cb.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    });
                }
            });
        }

        render();
    }

    // ---- bulk bar: Activate / Pause / Delete the ticked integrations ----------------------------------------------------------
    function initBulkBar() {
        var tableBody = document.getElementById('integrazo_fwcrm_form-setup-table-body');
        var bar = document.getElementById('integrazo_fwcrm_form-setup-bulkbar');
        if (!tableBody || !bar || !fresh(tableBody, 'setup-bulk')) {
            return;
        }

        var selectAll = document.getElementById('integrazo_fwcrm_form-setup-select-all');
        var countEl = document.getElementById('integrazo_fwcrm_form-setup-selected-count');
        var clearBtn = document.getElementById('integrazo_fwcrm_form-setup-bulkbar-clear');
        var buttons = Array.prototype.slice.call(bar.querySelectorAll('[data-bulk-action]'));

        function boxes() {
            return Array.prototype.slice.call(tableBody.querySelectorAll('.integrazo_fwcrm_form-setup-row-checkbox'));
        }
        function shown() {
            return boxes().filter(function (cb) { return !cb.closest('tr').hidden; });
        }
        function selectedIds() {
            return shown().filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.value; });
        }
        function sync() {
            var count = selectedIds().length;
            bar.classList.toggle('integrazo_fwcrm_form-hidden', count === 0);
            if (countEl) {
                countEl.textContent = wp.i18n.sprintf(
                    /* translators: %s: number of selected integrations */
                    __('%s selected', 'crm-integration-freshworks-any-form'),
                    String(count)
                );
            }
            if (selectAll) {
                selectAll.checked = count > 0 && count === shown().length;
            }
        }

        tableBody.addEventListener('change', function (e) {
            if (e.target.classList && e.target.classList.contains('integrazo_fwcrm_form-setup-row-checkbox')) {
                sync();
            }
        });
        // A filter or a page change hides rows: a hidden row is never part of a bulk action.
        tableBody.addEventListener('integrazo_fwcrm_form:setup-rendered', function () {
            boxes().forEach(function (cb) {
                if (cb.closest('tr').hidden) {
                    cb.checked = false;
                }
            });
            sync();
        });
        if (selectAll) {
            selectAll.addEventListener('change', function () {
                shown().forEach(function (cb) { cb.checked = selectAll.checked; });
                sync();
            });
        }
        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                boxes().forEach(function (cb) { cb.checked = false; });
                sync();
            });
        }

        // While an action runs: every bulk button is blocked, and the one that was clicked shows a spinner before its text.
        function setBusy(on, action) {
            buttons.forEach(function (btn) {
                btn.disabled = on;
                btn.classList.toggle('integrazo_fwcrm_form-bulkbar-btn-loading', on && btn.getAttribute('data-bulk-action') === action);
            });
            boxes().forEach(function (cb) { cb.disabled = on; });
        }

        function perform(action, ids, done) {
            setBusy(true, action);
            window.integrazo_fwcrm_form_views.postAction({
                action: 'integrazo_fwcrm_form_bulk_integration_action',
                nonceKey: 'bulk_integration',
                busyKey: 'bulk-integration',
                data: { bulk_action: action, integration_ids: ids },
                changes: 'integration',
                onFinish: function () {
                    setBusy(false);
                    if (typeof done === 'function') {
                        done();
                    }
                },
                fallback: function () { submitFallback('integration_bulk', { bulk_action: action, ids: ids }); },
                onSuccess: function (result) { toast('success', result.message); refreshView(); },
                onFailure: function (result) {
                    toast('failed', result.error);
                    if (result.changed) {
                        refreshView(); // part of the selection was done: show what is true now
                    }
                }
            });
        }

        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var action = btn.getAttribute('data-bulk-action');
                var ids = selectedIds();
                if (!ids.length) {
                    return;
                }
                if (action === 'delete') {
                    window.integrazo_fwcrm_form_confirm({
                        title: __('Delete the selected integrations?', 'crm-integration-freshworks-any-form'),
                        body: btn.getAttribute('data-confirm') || '',
                        okLabel: __('Delete', 'crm-integration-freshworks-any-form'),
                        busyLabel: __('Deleting…', 'crm-integration-freshworks-any-form'),
                        onConfirm: function (value, done) { perform(action, ids, done); }
                    });
                    return;
                }
                perform(action, ids);
            });
        });
        sync();
    }

    function initSetup() {
        initViewError();
        initNotice();
        initAddButton();
        initRowMenu();
        initStatusToggle();
        initProLockTooltip();
        initTable();
        initBulkBar();
    }

    if (window.integrazo_fwcrm_form_views) {
        window.integrazo_fwcrm_form_views.register('setup', initSetup);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSetup);
    } else {
        initSetup();
    }
})(window, document);
