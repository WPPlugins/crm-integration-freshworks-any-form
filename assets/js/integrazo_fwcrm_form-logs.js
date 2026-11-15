/**
 * Logs tab: filter controls (they open the Logs address with the chosen filters), the bulk bar, confirm dialogs
 * for deleting, the View popup and the "Resync is a premium feature" message. The actions themselves are the
 * links and buttons the server renders (same addresses, names and nonces as before).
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

    // Show the Logs view again with fresh data (the address carries the filters, so they stay), or reload without the router.
    function refreshView() {
        if (window.integrazo_fwcrm_form_router_api && window.integrazo_fwcrm_form_router_api.refresh()) {
            return;
        }
        window.location.reload();
    }

    function checkedLogIds() {
        return Array.prototype.slice.call(document.querySelectorAll('.integrazo_fwcrm_form-logs-row-checkbox:checked')).map(function (cb) {
            return cb.value;
        });
    }

    function idFromHref(href, key) {
        try {
            return parseInt(new URL(href, window.location.href).searchParams.get(key), 10) || 0;
        } catch (e) {
            return 0;
        }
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

    function initNotice() {
        var notice = window.integrazo_fwcrm_form_logs_notice;
        if (notice && notice.message) {
            toast(notice.type === 'failed' ? 'failed' : 'success', notice.message);
            window.integrazo_fwcrm_form_logs_notice = null;
        }
    }

    // ---- the View popup ------------------------------------------------------------------------------------------------
    function initView() {
        once('logs.view', function () {
            document.addEventListener('click', function (e) {
                var viewBtn = e.target.closest ? e.target.closest('.integrazo_fwcrm_form-logs-action-view') : null;
                if (!viewBtn || viewBtn.disabled) {
                    return;
                }
                e.preventDefault();
                if (viewBtn.classList.contains('integrazo_fwcrm_form-view-loading')) {
                    return; // already opening
                }
                // A spinner on the button until the popup is open.
                viewBtn.classList.add('integrazo_fwcrm_form-view-loading');
                viewBtn.setAttribute('aria-busy', 'true');
                window.integrazo_fwcrm_form_showErrorDetails(viewBtn.dataset.logId, function () {
                    viewBtn.classList.remove('integrazo_fwcrm_form-view-loading');
                    viewBtn.setAttribute('aria-busy', 'false');
                });
            });
        });
    }

    // ---- confirm before deleting / clearing ----------------------------------------------------------------------------
    // The delete itself: one AJAX request (a shared server function), then the view is shown again. Anything that stops the
    // AJAX route from working falls back to the old link / form button, which does the whole job with a page load.
    function runDelete(el, isLink, done) {
        var request = { action: '', nonceKey: '', data: {}, busyKey: 'logs-delete', changes: 'log', onFinish: done };
        var fallback;
        if (isLink) {
            var href = el.getAttribute('href');
            request.action = 'integrazo_fwcrm_form_delete_error_log_action';
            request.nonceKey = 'delete_error_log';
            request.data = { log_id: idFromHref(href, 'de_log_id') };
            fallback = function () { navigate(href); };
        } else if (el.name === 'bulk_delete_all') {
            request.action = 'integrazo_fwcrm_form_delete_all_error_logs_action';
            request.nonceKey = 'delete_all_error_logs';
            request.data = {};
            fallback = function () { submitWithButton(el); };
        } else if (el.name === 'action' && el.value === 'delete') {
            request.action = 'integrazo_fwcrm_form_bulk_delete_error_logs_action';
            request.nonceKey = 'bulk_delete_error_logs';
            request.data = { log_ids: checkedLogIds() };
            fallback = function () { submitWithButton(el); };
        } else {
            if (typeof done === 'function') {
                done();
            }
            submitWithButton(el);
            return;
        }
        request.fallback = fallback;
        request.onSuccess = function (result) {
            toast('success', result.message);
            refreshView();
        };
        request.onFailure = function (result) {
            toast('failed', result.error);
            if (result.count) {
                refreshView(); // part of the selection was deleted: show what is true now
            }
        };
        window.integrazo_fwcrm_form_views.postAction(request);
    }

    function submitWithButton(button) {
        var form = button.form || document.getElementById(button.getAttribute('form') || 'error-log-form');
        if (!form) {
            return;
        }
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit(button);
            return;
        }
        // Older browser: send the button's own name and value along with the form.
        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = button.name;
        hidden.value = button.value;
        form.appendChild(hidden);
        form.submit();
    }

    function initConfirm() {
        once('logs.confirm', function () {
            document.addEventListener('click', function (e) {
                var el = e.target.closest ? e.target.closest('[data-confirm]') : null;
                if (!el || el.dataset.integrazo_fwcrm_formConfirmed === '1') {
                    return;
                }
                if (!el.closest('#integrazo_fwcrm_form-content-errorlog')) {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();

                var isLink = el.tagName === 'A';
                window.integrazo_fwcrm_form_confirm({
                    title: el.getAttribute('data-confirm-title') || (isLink ? __('Delete this log?', 'crm-integration-freshworks-any-form') : __('Are you sure?', 'crm-integration-freshworks-any-form')),
                    body: el.getAttribute('data-confirm') || '',
                    okLabel: el.getAttribute('data-ok-label') || __('Delete', 'crm-integration-freshworks-any-form'),
                    busyLabel: __('Deleting…', 'crm-integration-freshworks-any-form'),
                    onConfirm: function (value, done) {
                        runDelete(el, isLink, done);
                    }
                });
            }, true);
        });
    }

    // ---- Resync (premium): one AJAX request, then the view shows the new result --------------------------------------------
    function initResync() {
        once('logs.resync', function () {
            document.addEventListener('click', function (e) {
                var el = e.target.closest ? e.target.closest('a.integrazo_fwcrm_form-logs-resync-btn, #integrazo_fwcrm_form-logs-bulkbar .integrazo_fwcrm_form-bulkbar-btn[value="resync"]') : null;
                if (!el || el.hasAttribute('data-pro-resync') || el.getAttribute('aria-disabled') === 'true') {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();

                var single = el.tagName === 'A';
                // While the request runs the button dims and its refresh icon rotates, so it is clear something is happening.
                var busy = function (on) {
                    el.classList.toggle('integrazo_fwcrm_form-logs-busy', on);
                    el.classList.toggle('integrazo_fwcrm_form-btn-loading', on);
                    el.setAttribute('aria-busy', on ? 'true' : 'false');
                    el.setAttribute('aria-disabled', on ? 'true' : 'false');
                };
                var request = {
                    busyKey: 'logs-resync',
                    changes: 'log',
                    onFinish: function () { busy(false); },
                    onSuccess: function (result) {
                        toast('success', result.message);
                        refreshView();
                    },
                    onFailure: function (result) {
                        toast('failed', result.error);
                        // A failed resync still updated its row (retries, result); a refusal (premium) or a filter miss did not.
                        if ((single && !result.premium && !result.filtered) || (!single && result.changed)) {
                            refreshView();
                        }
                    }
                };
                if (single) {
                    var href = el.getAttribute('href');
                    request.action = 'integrazo_fwcrm_form_resync_error_log_action';
                    request.nonceKey = 'resync_error_log';
                    request.data = { log_id: idFromHref(href, 'log_id') };
                    request.fallback = function () { navigate(href); };
                } else {
                    var ids = checkedLogIds();
                    if (!ids.length) {
                        return;
                    }
                    request.action = 'integrazo_fwcrm_form_bulk_resync_error_logs_action';
                    request.nonceKey = 'bulk_resync_error_logs';
                    request.data = { log_ids: ids };
                    request.fallback = function () { submitWithButton(el); };
                }
                busy(true);
                window.integrazo_fwcrm_form_views.postAction(request);
            }, true);
        });
    }

    // ---- Resync on the Free version -------------------------------------------------------------------------------------
    function initProResync() {
        once('logs.proResync', function () {
            document.addEventListener('click', function (e) {
                var el = e.target.closest ? e.target.closest('[data-pro-resync]') : null;
                if (!el) {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();
                var upgradeUrl = (window.integrazo_fwcrm_form_error_log && window.integrazo_fwcrm_form_error_log.upgrade_url) || '';
                window.integrazo_fwcrm_form_confirm({
                    title: __('Resync is a Pro feature', 'crm-integration-freshworks-any-form'),
                    body: __('Upgrade to Pro to resync records to Freshsales, one at a time or in bulk.', 'crm-integration-freshworks-any-form'),
                    okLabel: __('Upgrade now', 'crm-integration-freshworks-any-form'),
                    danger: false,
                    onConfirm: function () {
                        if (upgradeUrl) {
                            window.open(upgradeUrl, '_blank', 'noopener,noreferrer');
                        }
                    }
                });
            }, true);
        });
    }

    // ---- bulk bar ---------------------------------------------------------------------------------------------------------
    function initBulkBar() {
        var tableBody = document.getElementById('integrazo_fwcrm_form-logs-table-body');
        var bar = document.getElementById('integrazo_fwcrm_form-logs-bulkbar');
        if (!tableBody || !bar || !fresh(tableBody, 'logs-bulk')) {
            return;
        }

        var selectAll = document.getElementById('integrazo_fwcrm_form-logs-select-all');
        var countEl = document.getElementById('integrazo_fwcrm_form-logs-selected-count');
        var clearBtn = document.getElementById('integrazo_fwcrm_form-logs-bulkbar-clear');

        function boxes() {
            return Array.prototype.slice.call(tableBody.querySelectorAll('.integrazo_fwcrm_form-logs-row-checkbox'));
        }

        function sync() {
            var checked = boxes().filter(function (cb) {
                return cb.checked;
            });
            bar.classList.toggle('integrazo_fwcrm_form-hidden', checked.length === 0);
            if (countEl) {
                countEl.textContent = wp.i18n.sprintf(
                    /* translators: %s: number of selected logs */
                    __('%s selected', 'crm-integration-freshworks-any-form'),
                    String(checked.length)
                );
            }
            if (selectAll) {
                selectAll.checked = checked.length > 0 && checked.length === boxes().length;
            }
        }

        tableBody.addEventListener('change', function (e) {
            if (e.target.classList && e.target.classList.contains('integrazo_fwcrm_form-logs-row-checkbox')) {
                sync();
            }
        });
        if (selectAll) {
            selectAll.addEventListener('change', function () {
                boxes().forEach(function (cb) {
                    cb.checked = selectAll.checked;
                });
                sync();
            });
        }
        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                boxes().forEach(function (cb) {
                    cb.checked = false;
                });
                sync();
            });
        }
        sync();
    }

    // ---- filters: open the address with the chosen filters ----------------------------------------------------------------
    function initFilters() {
        var bar = document.getElementById('integrazo_fwcrm_form-logs-filterbar');
        if (!bar || !fresh(bar, 'logs-filters')) {
            return;
        }

        var base = bar.getAttribute('data-base-url') || window.location.href;

        // Opens the Logs address with the current filters, changed by `changes` (null / '' / 'all' removes a filter).
        function go(changes) {
            var url = new URL(window.location.href);
            var params = url.searchParams;
            Object.keys(changes).forEach(function (key) {
                var value = changes[key];
                if (value === null || value === '' || value === 'all') {
                    params.delete(key);
                } else {
                    params.set(key, value);
                }
            });
            params.delete('paged'); // a different filter starts at the first page
            // Keep the page and tab of the base address, and drop one-off action arguments.
            ['action', 'log_id', 'de_log_id', '_wpnonce'].forEach(function (key) {
                params.delete(key);
            });
            var baseUrl = new URL(base, window.location.href);
            baseUrl.searchParams.forEach(function (value, key) {
                params.set(key, value);
            });
            navigate(url.pathname + '?' + params.toString());
        }

        function wire(id, param, defaultValue) {
            var el = document.getElementById(id);
            if (el && typeof window.integrazo_fwcrm_form_init_dropdown === 'function') {
                window.integrazo_fwcrm_form_init_dropdown(el, function (value) {
                    var change = {};
                    change[param] = value === defaultValue ? null : value;
                    go(change);
                });
            }
        }
        wire('integrazo_fwcrm_form-logs-message-dropdown', 'message', 'all');
        wire('integrazo_fwcrm_form-logs-integration-dropdown', 'integration', 'all');
        wire('integrazo_fwcrm_form-logs-time-dropdown', 'time', 'all');
        wire('integrazo_fwcrm_form-logs-sort-dropdown', 'sort', 'newest');
        wire('integrazo_fwcrm_form-logs-per-page', 'per_page', '20');

        var search = document.getElementById('integrazo_fwcrm_form-logs-search');
        if (search) {
            var timer = null;
            var last = search.value;
            var apply = function () {
                if (search.value.trim() === last.trim()) {
                    return;
                }
                last = search.value;
                go({ s: search.value.trim() });
            };
            search.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    window.clearTimeout(timer);
                    apply();
                }
            });
            search.addEventListener('input', function () {
                window.clearTimeout(timer);
                timer = window.setTimeout(apply, 700);
            });
        }
    }

    // Refresh: on demand only - loads the newest logs again (nothing refreshes by itself).
    function initRefreshButton() {
        once('logs.refresh', function () {
            document.addEventListener('click', function (e) {
                if (e.target.closest && e.target.closest('#integrazo_fwcrm_form-logs-refresh-btn')) {
                    refreshView();
                }
            });
        });
    }

    // A mouse click on a link pill / pager arrow must not leave a focus line on it while the table loads.
    function initLinkFocus() {
        once('logs.linkFocus', function () {
            document.addEventListener('click', function (e) {
                var link = e.target.closest ? e.target.closest('a.integrazo_fwcrm_form-pager-page, a.integrazo_fwcrm_form-pager-btn') : null;
                if (link && e.detail > 0 && typeof link.blur === 'function') {
                    link.blur();
                }
            });
        });
    }

    // The status pills (All / Success / Failed / Skipped) are buttons, as in the Setup list: the clicked one shows as pressed at
    // once and the table is loaded through the router (or the address is opened when there is no router).
    function initStatusPills() {
        once('logs.statusPills', function () {
            document.addEventListener('click', function (e) {
                var pill = e.target.closest ? e.target.closest('button.integrazo_fwcrm_form-status-pill[data-href]') : null;
                if (!pill) {
                    return;
                }
                var href = pill.getAttribute('data-href');
                if (!href) {
                    return;
                }
                e.preventDefault();
                var group = pill.parentNode;
                if (group) {
                    group.querySelectorAll('.integrazo_fwcrm_form-status-pill').forEach(function (p) {
                        p.setAttribute('aria-pressed', p === pill ? 'true' : 'false');
                    });
                }
                if (!(window.integrazo_fwcrm_form_router_api && window.integrazo_fwcrm_form_router_api.go(href))) {
                    window.location.href = href;
                }
            });
        });
    }

    function initLogs() {
        initStatusPills();
        initLinkFocus();
        initNotice();
        initRefreshButton();
        initView();
        initConfirm();
        initProResync();
        initResync();
        initBulkBar();
        initFilters();
    }

    if (window.integrazo_fwcrm_form_views) {
        window.integrazo_fwcrm_form_views.register('logs', initLogs);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initLogs);
    } else {
        initLogs();
    }
})(window, document);
