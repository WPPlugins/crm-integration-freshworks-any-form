/**
 * Admin router: switches between the plugin's top-level views (Setup, Logs, Settings, Go Premium), the Settings sub-tabs
 * and the Add / Edit integration wizard without a full page load.
 *
 * - A click on a tab (or on any other link that is exactly a tab / Edit / Logs-filter address) fetches the view from the
 *   integrazo_fwcrm_form_load_view AJAX endpoint, swaps #integrazo_fwcrm_form-tab-content, then re-runs every registered per-view init (see
 *   integrazo_fwcrm_form-views.js).
 * - history.pushState keeps the address bar, Back/Forward and refresh working; a refresh or a direct (old) URL still
 *   renders the full page on the server.
 * - The links stay real links. Anything the router cannot handle - a modified click, a link with extra arguments (delete,
 *   OAuth return, edit connection...), an AJAX or nonce failure, a halted view, a licence change, a browser without the
 *   needed APIs - falls back to normal navigation.
 * - It is only loaded when the integrazo_fwcrm_form_enable_spa_router filter allows it (default on).
 *
 * A view that was loaded before is kept in memory (integrazo_fwcrm_form-state.js) until one of our own actions makes it stale or the
 * page is reloaded. A second visit shows it at once - never a skeleton - and asks the server nothing, except for Logs,
 * which sends one cheap "signature" request and fetches the view again only if the logs changed (scroll, typed fields and
 * ticked rows are kept). The Add/Edit wizard views are never cached. View requests are never aborted: they finish into the
 * cache and are reused if the same view is asked for again.
 *
 * Settings sub-tabs are switched in the page by integrazo_fwcrm_form-settings.js; here they only take part in history, so
 * Back/Forward moves between them without any request.
 *
 * Add/Edit integration: the Edit link on a Setup row loads the edit screen through the same endpoint (the wizard opens with
 * the saved mapping restored, exactly as on a full page load); "Back to Setup" and a successful save return to the Setup
 * view in place (window.integrazo_fwcrm_form_router_api.go / .afterSave, called by integrazo_fwcrm_form-wizard.js / setup-fm.js). Leaving a
 * wizard that has unsaved changes asks first. Zoho OAuth (connect / reconnect), licence activate / deactivate, the
 * connection chooser, delete confirmations and notice dismiss links stay real page loads.
 */
(function (window, document) {
    'use strict';

    const { __ } = wp.i18n;

    var cfg = window.integrazo_fwcrm_form_router;
    if (
        !cfg ||
        !window.history || typeof window.history.pushState !== 'function' ||
        typeof window.fetch !== 'function' ||
        typeof window.AbortController !== 'function' ||
        typeof window.URL !== 'function' ||
        typeof window.FormData !== 'function'
    ) {
        return; // Plain navigation.
    }

    // wp_localize_script() turns top-level scalars into strings, so true arrives as "1".
    var session = (cfg.session === true || cfg.session === 1 || cfg.session === '1');

    var SKELETON_DELAY = 120; // ms before the loading skeleton shows
    var NOTICE_GLOBALS = ['integrazo_fwcrm_form_setup_notice', 'integrazo_fwcrm_form_logs_notice', 'integrazo_fwcrm_form_settings_notice', 'integrazo_fwcrm_form_accounts_notice'];
    // The Logs tab address arguments the endpoint understands (see integrazo_fwcrm_form_view_context() in PHP). Any other argument makes
    // the address an ordinary link.
    var LOG_ARGS = ['status', 'time', 'sort', 'integration', 'paged', 'per_page', 'message', 's'];

    var current = { view: null, href: window.location.href, target: null };
    // request.id counts navigations (the generation): an answer is only shown if it is still the latest one.
    var request = { id: 0, loading: false, timer: null };
    var bg = { controller: null }; // the quiet signature check of a cached Logs view
    // View requests that are still running, by cache key. They are never aborted: they finish and land in the cache, and
    // asking for a view that is already loading reuses the request (see loadView()).
    var pending = {};

    function getContainer() {
        return document.getElementById('integrazo_fwcrm_form-tab-content');
    }

    // --------------------------------------------------------------------
    // URL handling
    // --------------------------------------------------------------------

    /**
     * Describe a URL the router can handle, or null for anything it should leave to normal navigation. Three kinds
     * qualify: plain tab URLs (?page=…&tab=…[&menu=…]), Logs tab URLs with filters, and the Setup row's edit URL
     * (…&tab=setup&action=edit&setup_id=…&_wpnonce=…).
     */
    function parseTarget(href) {
        var url;
        try {
            url = new URL(href, window.location.href);
        } catch (e) {
            return null;
        }
        if (url.origin !== window.location.origin) {
            return null;
        }
        if (url.pathname !== new URL(cfg.admin_url, window.location.href).pathname) {
            return null;
        }

        var params = url.searchParams;
        if (params.get('page') !== cfg.page) {
            return null;
        }

        var tab = params.get('tab') || 'setup';
        var menu = params.get('menu') || '';
        var normalized = false;

        // The old Accounts tab lives under Settings -> Connections (same mapping the server applies to ?tab=accounts).
        if (tab === 'accounts') {
            tab = 'settings';
            menu = 'connections';
            normalized = true;
        }

        if (cfg.views.indexOf(tab) === -1) {
            return null;
        }
        if (menu && tab !== 'settings') {
            return null;
        }

        var allowed = { page: true, tab: true, menu: true };
        var edit = null;
        var query = '';

        if (tab === 'setup' && params.get('action') === 'edit') {
            // The Setup row's edit URL: the nonce in it is checked by the screen, as on a full page load.
            var editId = parseInt(params.get('setup_id'), 10);
            if (!editId) {
                return null;
            }
            edit = { id: editId, nonce: params.get('_wpnonce') || '' };
            allowed.action = true;
            allowed.setup_id = true;
            allowed._wpnonce = true;
        } else if (tab === 'errorlog') {
            var parts = [];
            LOG_ARGS.forEach(function (name) {
                allowed[name] = true;
                if (params.has(name)) {
                    parts.push(encodeURIComponent(name) + '=' + encodeURIComponent(params.get(name)));
                }
            });
            query = parts.join('&');
        }

        // Any other argument (delete, OAuth return, edit connection...) is not a plain tab link.
        var extra = false;
        params.forEach(function (value, key) {
            if (!allowed[key]) {
                extra = true;
            }
        });
        if (extra) {
            return null;
        }

        if (normalized) {
            url = new URL(cfg.admin_url, window.location.href);
            url.searchParams.set('page', cfg.page);
            url.searchParams.set('tab', 'settings');
            url.searchParams.set('menu', 'connections');
        }

        return { url: url, view: tab, menu: menu, query: query, normalized: normalized, edit: edit };
    }

    function historyState(target) {
        return { integrazo_fwcrm_form: 1, view: target.view, menu: target.menu, edit: target.edit ? target.edit.id : 0 };
    }

    // --------------------------------------------------------------------
    // Loading state
    // --------------------------------------------------------------------

    function showSkeleton() {
        var container = getContainer();
        if (!container) {
            return;
        }
        container.classList.add('integrazo_fwcrm_form-view-loading');
        container.setAttribute('aria-busy', 'true');
        if (!container.querySelector(':scope > .integrazo_fwcrm_form-skeleton')) {
            var skeleton = document.createElement('div');
            skeleton.className = 'integrazo_fwcrm_form-skeleton';
            skeleton.setAttribute('aria-hidden', 'true');
            var spinner = document.createElement('span');
            spinner.className = 'integrazo_fwcrm_form-load-spinner';
            var label = document.createElement('span');
            label.className = 'integrazo_fwcrm_form-load-label';
            label.textContent = __('Loading…', 'crm-integration-freshworks-any-form');
            skeleton.appendChild(spinner);
            skeleton.appendChild(label);
            container.appendChild(skeleton);
        }
    }

    function endLoading() {
        if (request.timer) {
            window.clearTimeout(request.timer);
            request.timer = null;
        }
        var container = getContainer();
        if (container) {
            container.classList.remove('integrazo_fwcrm_form-view-loading');
            container.removeAttribute('aria-busy');
            var skeleton = container.querySelector(':scope > .integrazo_fwcrm_form-skeleton');
            if (skeleton) {
                skeleton.remove();
            }
        }
    }

    /**
     * Stop waiting for whatever navigation was in flight. The view request itself is NOT aborted - it finishes and fills
     * the cache (see loadView()); it is just not swapped in any more (request.id has moved on).
     */
    function cancelPending() {
        if (bg.controller) {
            bg.controller.abort(); // only the tiny Logs signature question
            bg.controller = null;
        }
        request.loading = false;
        endLoading();
    }

    function setActiveTab(view) {
        document.querySelectorAll('a.integrazo_fwcrm_form-tab').forEach(function (link) {
            link.classList.toggle('integrazo_fwcrm_form-tab-active', link.id === 'integrazo_fwcrm_form-tab-' + view);
        });
    }

    // --------------------------------------------------------------------
    // Navigation
    // --------------------------------------------------------------------

    /** Ordinary navigation. After a Back/Forward the URL is already the target, so reload. */
    function fallback(target, fromPopstate) {
        // A full page load follows: nothing cached is trusted any more.
        if (window.integrazo_fwcrm_form_state) {
            window.integrazo_fwcrm_form_state.clear();
        }
        if (fromPopstate) {
            window.location.reload();
        } else {
            window.location.assign(target.url.href);
        }
    }

    /** Fresh nonces from a response go where the scripts read them from (they are read when used, never copied). */
    function applyNonces(nonces) {
        if (!nonces) {
            return;
        }
        var fm = window.integrazo_fwcrm_form_field_mapping;
        if (fm) {
            if (nonces.field_mapping) { fm.field_mapping_nonce = nonces.field_mapping; }
            if (nonces.cache) { fm.cache_nonce = nonces.cache; }
        }
        if (window.integrazo_fwcrm_form_error_log && nonces.error_log) { window.integrazo_fwcrm_form_error_log.error_log_nonce = nonces.error_log; }
        if (window.integrazo_fwcrm_form_ai_settings && nonces.ai_settings) { window.integrazo_fwcrm_form_ai_settings.ai_settings_nonce = nonces.ai_settings; }
        if (window.integrazo_fwcrm_form_reconnect && nonces.reconnect) { window.integrazo_fwcrm_form_reconnect.nonce = nonces.reconnect; }
        if (nonces.actions) {
            cfg.action_nonces = nonces.actions;
        } else if (nonces.logs_signature) {
            cfg.action_nonces = cfg.action_nonces || {};
            cfg.action_nonces.logs_signature = nonces.logs_signature;
        }
        if (nonces.view) {
            cfg.nonce = nonces.view;
        }
    }

    function swapIn(data, target, options) {
        var container = getContainer();
        if (!container) {
            fallback(target, options.popstate);
            return;
        }

        // History first, so the per-view inits (which read the URL) see the new address.
        if (options.push) {
            window.history.pushState(historyState(target), '', target.url.href);
        } else if (options.replace) {
            window.history.replaceState(historyState(target), '', target.url.href);
        }

        // The data the templates used to hand to wp_localize_script() / inline vars (and forgetting the previous view's).
        if (window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.applyVars(data.vars, data.data);
        }
        applyNonces(data.nonces);

        var sameView = current.view === target.view;
        current.view = target.view;
        current.href = target.url.href;
        current.target = target;
        setActiveTab(target.view);
        container.innerHTML = data.html;
        if (options.push && !(sameView && target.view === 'errorlog')) {
            window.scrollTo(0, 0);
        }

        if (window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.initAll(container);
            // A refresh after an action: put search / filters / sort / page back (a page that no longer exists falls back to
            // the last one).
            if (options.restore) {
                window.integrazo_fwcrm_form_views.tableState.restore(options.restore);
            }
        }
        if (options.ui) {
            restoreUi(options.ui); // fields, ticked rows, focus, scroll
        }
        document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form:view-loaded', { detail: { view: target.view, menu: target.menu } }));
    }

    // --------------------------------------------------------------------
    // View cache (integrazo_fwcrm_form-state.js)
    // --------------------------------------------------------------------

    /** Cache key of a target, or null if it is never cached (the Add/Edit wizard views). */
    function cacheKey(target) {
        if (!window.integrazo_fwcrm_form_state || target.edit) {
            return null;
        }
        return window.integrazo_fwcrm_form_state.key(target.view, target.menu, target.query);
    }

    function withoutNotices(bag) {
        var out = {};
        if (bag && typeof bag === 'object') {
            Object.keys(bag).forEach(function (name) {
                if (NOTICE_GLOBALS.indexOf(name) === -1) {
                    out[name] = bag[name];
                }
            });
        }
        return out;
    }

    /** A one-time notice came with this response (it was consumed by rendering it). */
    function hasNotice(data) {
        return !!data.data && NOTICE_GLOBALS.some(function (name) {
            return !!data.data[name];
        });
    }

    /** What is cached: no nonces (always fresh from a response) and no one-time notices. */
    function forCache(data) {
        return {
            view: data.view,
            html: data.html,
            data: withoutNotices(data.data),
            vars: data.vars || {},
            session: !!data.session,
            signature: data.signature || null // Logs only: compared by checkLogs()
        };
    }

    function sameView(fresh, shown) {
        return fresh.html === shown.html &&
            JSON.stringify(fresh.data) === JSON.stringify(shown.data) &&
            JSON.stringify(fresh.vars) === JSON.stringify(shown.vars);
    }

    /** A dialog / popup / wizard is open: a view must not be swapped under it. */
    function uiBusy() {
        return !!document.querySelector('.integrazo_fwcrm_form-confirm-overlay.show, #integrazo_fwcrm_form-error-overlay.show, #integrazo_fwcrm_form-setup-popupOverlay.show, #integrazo_fwcrm_form-auth-popupOverlay.show');
    }

    /**
     * What the user has done on the view that is showing and a swap must not lose: scroll, typed or changed fields, ticked
     * rows, focus.
     */
    function captureUi() {
        var container = getContainer();
        var snap = {
            scroll: window.pageYOffset,
            tables: window.integrazo_fwcrm_form_views ? window.integrazo_fwcrm_form_views.tableState.capture() : null,
            fields: {},
            checked: {},
            focus: null,
            dirty: false
        };
        if (!container) {
            return snap;
        }

        container.querySelectorAll('input[id], select[id], textarea[id]').forEach(function (el) {
            if (el.type === 'hidden' || el.type === 'submit' || el.type === 'button') {
                return;
            }
            if (el.type === 'checkbox' || el.type === 'radio') {
                if (el.checked !== el.defaultChecked) {
                    snap.fields[el.id] = { checked: el.checked };
                    snap.dirty = true;
                }
            } else if (el.tagName === 'SELECT') {
                // A single select with no `selected` option starts on its first option.
                var selectChanged;
                if (el.multiple) {
                    selectChanged = Array.prototype.some.call(el.options, function (opt) {
                        return opt.selected !== opt.defaultSelected;
                    });
                } else {
                    var defaultIndex = -1;
                    Array.prototype.forEach.call(el.options, function (opt, index) {
                        if (opt.defaultSelected && defaultIndex === -1) {
                            defaultIndex = index;
                        }
                    });
                    selectChanged = el.selectedIndex !== (defaultIndex === -1 ? 0 : defaultIndex);
                }
                if (selectChanged) {
                    snap.fields[el.id] = { value: el.value };
                    snap.dirty = true;
                }
            } else if (el.value !== el.defaultValue) {
                snap.fields[el.id] = { value: el.value };
                snap.dirty = true;
            }
        });

        container.querySelectorAll('input.integrazo_fwcrm_form-setup-row-checkbox:checked, input.integrazo_fwcrm_form-logs-row-checkbox:checked').forEach(function (cb) {
            var kind = cb.classList.contains('integrazo_fwcrm_form-logs-row-checkbox') ? 'logs' : 'setup';
            (snap.checked[kind] = snap.checked[kind] || []).push(cb.value);
            snap.dirty = true;
        });

        var active = document.activeElement;
        if (active && active.id && container.contains(active)) {
            snap.focus = { id: active.id, start: null, end: null };
            try {
                snap.focus.start = active.selectionStart;
                snap.focus.end = active.selectionEnd;
            } catch (e) {
                snap.focus.start = null;
            }
        }
        return snap;
    }

    function restoreUi(snap) {
        Object.keys(snap.fields).forEach(function (id) {
            var el = document.getElementById(id);
            if (!el) {
                return;
            }
            if (typeof snap.fields[id].checked === 'boolean') {
                el.checked = snap.fields[id].checked;
            } else {
                el.value = snap.fields[id].value;
            }
        });

        Object.keys(snap.checked).forEach(function (kind) {
            var cls = kind === 'logs' ? 'integrazo_fwcrm_form-logs-row-checkbox' : 'integrazo_fwcrm_form-setup-row-checkbox';
            snap.checked[kind].forEach(function (value) {
                var cb = document.querySelector('input.' + cls + '[value="' + String(value).replace(/"/g, '') + '"]');
                if (cb) {
                    cb.checked = true;
                    // Lets the bulk bar count the ticked rows again.
                    cb.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        });

        if (snap.focus) {
            var focused = document.getElementById(snap.focus.id);
            if (focused && typeof focused.focus === 'function') {
                focused.focus();
                try {
                    if (typeof snap.focus.start === 'number') {
                        focused.setSelectionRange(snap.focus.start, snap.focus.end);
                    }
                } catch (e) {
                    // not a text field
                }
            }
        }
        window.scrollTo(0, snap.scroll);
    }

    /**
     * Going from one Logs address to another (a filter, a page, a search): what is typed in the search box and where the
     * cursor is must survive the swap, or typing would stutter. Nothing else is carried over (the filters are the new ones).
     */
    function typingSnap() {
        var box = document.getElementById('integrazo_fwcrm_form-logs-search');
        if (!box || document.activeElement !== box) {
            return null;
        }
        var snap = { scroll: window.pageYOffset, fields: {}, checked: {}, focus: { id: box.id, start: null, end: null }, dirty: false };
        snap.fields[box.id] = { value: box.value };
        try {
            snap.focus.start = box.selectionStart;
            snap.focus.end = box.selectionEnd;
        } catch (e) {
            snap.focus.start = null;
        }
        return snap;
    }

    /**
     * Ask the endpoint for a view. Resolves { json, status } (json is null if not JSON). With `peek` the server renders the
     * view without using up its one-time notices (a silent prefetch).
     */
    function fetchView(target, peek) {
        var body = new FormData();
        body.append('action', 'integrazo_fwcrm_form_load_view');
        body.append('security', cfg.nonce);
        body.append('view', target.view);
        if (peek) {
            body.append('prefetch', '1');
        }
        if (target.menu) {
            body.append('menu', target.menu);
        }
        if (target.edit) {
            // Same arguments the full-page edit URL carries.
            body.append('action_view', 'edit');
            body.append('setup_id', String(target.edit.id));
            body.append('view_nonce', target.edit.nonce);
        }
        if (target.query) {
            target.url.searchParams.forEach(function (value, name) {
                if (LOG_ARGS.indexOf(name) !== -1) {
                    body.append(name, value);
                }
            });
        }

        return window.fetch(cfg.ajax_url, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (response) {
                return response.json().then(
                    function (json) { return { json: json, status: response.status }; },
                    function () { return { json: null, status: response.status }; } // not JSON (e.g. a bare -1 / 0 or an HTML error)
                );
            });
    }

    /**
     * Load a view from the server and keep the answer in the cache - whether or not anyone is still waiting for it. A
     * request is never aborted, and a view that is already loading (in the same data generation) is not requested twice:
     * the running request is returned. The caller decides whether the answer may still be shown (request.id). Resolves
     * { usable, data, status, halted, licenseChanged, peek }.
     */
    function loadView(target, peek) {
        var store = window.integrazo_fwcrm_form_state;
        var key = cacheKey(target);
        var token = store ? store.token() : 0;

        if (key && pending[key] && pending[key].token === token) {
            return pending[key].promise;
        }

        var promise = fetchView(target, peek).then(function (result) {
            var data = result.json && result.json.success === true ? result.json.data : null;
            var shaped = !!data && typeof data.html === 'string';
            var halted = shaped && !!data.halted;
            var licenseChanged = shaped && !!data.session !== session;
            var out = {
                status: result.status,
                data: shaped ? data : null,
                halted: halted,
                licenseChanged: licenseChanged,
                usable: shaped && !halted && !licenseChanged,
                peek: !!peek
            };
            // Kept even if the user has moved on; the cache refuses it if data changed meanwhile (token). A peeked view
            // that carried a one-time notice is not kept: the notice is still waiting on the server and shows when the
            // view is really opened.
            if (out.usable && key && store && !(peek && hasNotice(data))) {
                store.set(key, forCache(data), token);
            }
            return out;
        });

        if (key) {
            var forget = function () {
                if (pending[key] && pending[key].promise === promise) {
                    delete pending[key];
                }
            };
            promise.then(forget, forget);
            pending[key] = { promise: promise, token: token };
        }
        return promise;
    }

    /**
     * Fetch a view again, quietly (no skeleton), and swap it in only if it differs from the cached copy that is on screen -
     * keeping what the user did (see captureUi()). Only the Logs view gets here, and only when its signature changed. The
     * fresh copy is cached even if the user has left the tab meanwhile; it is just not swapped in then.
     */
    function refetch(target, key, shown, id) {
        var store = window.integrazo_fwcrm_form_state;
        var token = store.token();

        loadView(target, false)
            .then(function (entry) {
                if (!entry.data) {
                    store.drop(key);
                    // A bad nonce (403): this page's tokens are stale. One silent full reload, unless the user is in the
                    // middle of something.
                    if (id === request.id && entry.status === 403 && !captureUi().dirty && !uiBusy()) {
                        store.clear();
                        window.location.reload();
                    }
                    return;
                }
                if (entry.halted || entry.licenseChanged) {
                    store.clear();
                    window.location.reload(); // a licence change: the whole nav is outdated
                    return;
                }
                if (id !== request.id) {
                    return; // the user went somewhere else: the fresh copy is in the cache, not shown
                }

                applyNonces(entry.data.nonces);
                if (store.token() !== token) {
                    return; // data changed while this was loading: it may be outdated
                }

                var fresh = forCache(entry.data);
                if (sameView(fresh, shown.data) && !hasNotice(entry.data)) {
                    return;
                }
                if (uiBusy()) {
                    return; // kept in the cache; shown on the next visit
                }
                var snap = captureUi();
                swapIn(entry.data, target, { restore: snap.tables, ui: snap });
            })
            .catch(function () { /* the cached copy stays on screen */ });
    }

    /**
     * The Logs view is on screen from the cache. Ask the server one cheap question - the logs table's signature - and fetch
     * the view again only if it changed. No skeleton, and nothing at all happens if the signature is the same.
     */
    function checkLogs(target, key, shown, id) {
        var store = window.integrazo_fwcrm_form_state;
        var nonce = cfg.action_nonces && cfg.action_nonces.logs_signature;
        if (!nonce || !shown.data.signature) {
            refetch(target, key, shown, id); // nothing to compare with
            return;
        }

        var controller = new AbortController();
        bg.controller = controller;
        var token = store.token();
        var body = new FormData();
        body.append('action', 'integrazo_fwcrm_form_logs_signature');
        body.append('security', nonce);

        window.fetch(cfg.ajax_url, { method: 'POST', body: body, credentials: 'same-origin', signal: controller.signal })
            .then(function (response) {
                return response.json().then(
                    function (json) { return { json: json, status: response.status }; },
                    function () { return { json: null, status: response.status }; }
                );
            })
            .then(function (result) {
                if (id !== request.id) {
                    return;
                }
                bg.controller = null;

                var answer = result.json && result.json.success === true ? result.json.data : null;
                if (!answer) {
                    var badNonce = result.status === 403 || !!(result.json && result.json.data && result.json.data.code === 'nonce');
                    store.drop(key);
                    if (badNonce && !captureUi().dirty && !uiBusy()) {
                        store.clear();
                        window.location.reload(); // one silent reload: this page's tokens are stale
                    }
                    return;
                }
                if (typeof answer.session !== 'undefined' && !!answer.session !== session) {
                    store.clear();
                    window.location.reload(); // a licence change: the whole nav is outdated
                    return;
                }
                if (store.token() !== token || answer.signature === shown.data.signature) {
                    return; // changed by one of our own actions meanwhile, or nothing changed
                }
                refetch(target, key, shown, id);
            })
            .catch(function () {
                if (bg.controller === controller) {
                    bg.controller = null;
                }
            });
    }

    /**
     * A filter, a page or a search on the Logs tab: only the table (the form with the filter bar, bulk bar, table and footer) is
     * asked for (integrazo_fwcrm_form_logs_page_action) and swapped in, so the title, the Clear buttons and the typing box are not rebuilt.
     * The address is pushed as for any view. Not cached: Back / Forward to a Logs address use the whole view as before.
     * Returns false if it cannot be done here (the caller then loads the whole view).
     */
    function loadLogsPage(target, options) {
        var nonce = cfg.action_nonces && cfg.action_nonces.logs_page;
        if (!nonce || !document.getElementById('error-log-form') || !getContainer()) {
            return false;
        }

        cancelPending();
        var id = ++request.id;
        var whole = function () {
            if (id === request.id) {
                navigate(target, Object.assign({}, options, { noPartial: true }));
            }
        };

        // The table dims with a spinner in the middle until the new rows are here (the card is replaced when they arrive).
        // Only the table: the filter bar above it stays as it is.
        var busyCard = document.querySelector('#error-log-form .integrazo_fwcrm_form-setup-table-card');
        if (busyCard) {
            busyCard.classList.add('integrazo_fwcrm_form-logs-busy');
            busyCard.setAttribute('aria-busy', 'true');
        }
        var clearBusy = function () {
            var c = document.querySelector('#error-log-form .integrazo_fwcrm_form-setup-table-card');
            if (c) {
                c.classList.remove('integrazo_fwcrm_form-logs-busy');
                c.removeAttribute('aria-busy');
            }
        };

        var body = new FormData();
        body.append('action', 'integrazo_fwcrm_form_logs_page_action');
        body.append('security', nonce);
        target.url.searchParams.forEach(function (value, name) {
            if (LOG_ARGS.indexOf(name) !== -1) {
                body.append(name, value);
            }
        });

        window.fetch(cfg.ajax_url, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (response) {
                return response.json().then(
                    function (json) { return { json: json, status: response.status }; },
                    function () { return { json: null, status: response.status }; }
                );
            })
            .then(function (result) {
                if (id !== request.id) {
                    return; // another address was chosen meanwhile
                }
                var data = result.json && result.json.success === true ? result.json.data : null;
                var form = document.getElementById('error-log-form');
                if (!data || typeof data.html !== 'string' || !form || (typeof data.session !== 'undefined' && !!data.session !== session)) {
                    clearBusy();
                    whole();
                    return;
                }
                var holder = document.createElement('div');
                holder.innerHTML = data.html;
                var fresh = holder.firstElementChild;
                if (!fresh) {
                    clearBusy();
                    whole();
                    return;
                }

                var snap = typingSnap();
                if (options.push) {
                    window.history.pushState(historyState(target), '', target.url.href);
                } else if (options.replace) {
                    window.history.replaceState(historyState(target), '', target.url.href);
                }
                form.replaceWith(fresh);
                current.href = target.url.href;
                current.target = target;
                if (window.integrazo_fwcrm_form_views) {
                    window.integrazo_fwcrm_form_views.initAll(getContainer());
                }
                if (snap) {
                    restoreUi(snap);
                }
                document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form:view-loaded', { detail: { view: target.view, menu: target.menu, partial: true } }));
            })
            .catch(function () {
                clearBusy();
                whole();
            });
        return true;
    }

    /**
     * Go to a router-eligible target.
     * options: { push: bool, replace: bool, popstate: bool, nocache: bool, noPartial: bool, ui: object }
     * A view that is cached shows at once (Logs then checks its signature); nocache always asks the server first (after an
     * action). Fast switching: a view that is still loading when you leave is not aborted - it finishes into the cache, and
     * a later visit reuses it. Only the tab you are on now is ever swapped in.
     */
    function navigate(target, options) {
        options = options || {};

        // Back/Forward between Settings sub-tabs: they are all in the page already.
        if (
            options.popstate &&
            target.view === 'settings' && current.view === 'settings' &&
            typeof window.integrazo_fwcrm_form_activate_settings_menu === 'function' &&
            document.querySelector('.integrazo_fwcrm_form-settings-tab')
        ) {
            cancelPending();
            window.integrazo_fwcrm_form_activate_settings_menu(target.menu || 'connections');
            current.href = target.url.href;
            current.target = target;
            if (options.replace) {
                window.history.replaceState(historyState(target), '', target.url.href);
            }
            return;
        }

        // A filter, a page or a search on Logs: just the table.
        if (
            !options.popstate && !options.nocache && !options.noPartial &&
            current.view === 'errorlog' && target.view === 'errorlog' && !target.edit &&
            loadLogsPage(target, options)
        ) {
            return;
        }

        // Typing in the Logs search box: keep the text and the cursor across the swap.
        if (current.view === 'errorlog' && target.view === 'errorlog' && !options.ui) {
            options.ui = typingSnap();
        }

        cancelPending();
        var id = ++request.id;
        setActiveTab(target.view);

        var store = window.integrazo_fwcrm_form_state;
        var key = cacheKey(target);
        var cached = key && !options.nocache ? store.get(key) : null;
        if (cached) {
            // Shown at once, no skeleton. Only Logs asks the server (one cheap signature request).
            swapIn(cached.data, target, options);
            if (target.view === 'errorlog') {
                checkLogs(target, key, cached, id);
            }
            return;
        }

        request.loading = true;
        request.timer = window.setTimeout(showSkeleton, SKELETON_DELAY);

        var fail = function () {
            if (id !== request.id) {
                return; // another tab was chosen meanwhile
            }
            request.loading = false;
            endLoading();
            fallback(target, options.popstate);
        };
        var settle = function (entry) {
            if (id !== request.id) {
                return; // another tab was chosen: this answer is in the cache, never shown over it
            }
            // Joined a silent prefetch whose view carried a one-time notice (kept server-side): ask again, for real, so the
            // notice is used up and shown.
            if (entry.peek && entry.data && hasNotice(entry.data)) {
                loadView(target, false).then(settle, fail);
                return;
            }
            request.loading = false;
            endLoading();
            // No usable view, a deliberately halted one, or a licence change since this page was built (the nav depends on
            // it): ordinary navigation instead.
            if (!entry.usable) {
                fallback(target, options.popstate);
                return;
            }
            swapIn(entry.data, target, options);
        };
        loadView(target, false).then(settle, fail);
    }

    /**
     * A click on the tab that is already showing (same address, no wizard to close) has nothing to reload; on Logs it only
     * checks whether the logs changed. Returns true if the click was handled that way.
     */
    function staysOnView(target) {
        if (
            target.url.href !== window.location.href ||
            current.view !== target.view ||
            document.querySelector('#integrazo_fwcrm_form-setup-popupOverlay.show')
        ) {
            return false;
        }
        if (target.view === 'errorlog' && window.integrazo_fwcrm_form_state) {
            var key = cacheKey(target);
            var entry = key ? window.integrazo_fwcrm_form_state.get(key) : null;
            if (entry && !bg.controller) {
                checkLogs(target, key, entry, request.id);
            }
        }
        return true;
    }

    // --------------------------------------------------------------------
    // Leaving a wizard with unsaved changes
    // --------------------------------------------------------------------

    function wizardIsDirty() {
        return typeof window.integrazo_fwcrm_form_wizard_is_dirty === 'function' && window.integrazo_fwcrm_form_wizard_is_dirty();
    }

    /**
     * Run `proceed` - straight away, or after the user agrees to lose unsaved wizard changes. `cancel` runs if they decide to
     * stay.
     */
    function confirmLeave(proceed, cancel) {
        if (!wizardIsDirty()) {
            proceed();
            return;
        }
        var title = __('Leave this page?', 'crm-integration-freshworks-any-form');
        var body = __('You have unsaved changes in this integration. If you leave now they will be lost.', 'crm-integration-freshworks-any-form');
        if (typeof window.integrazo_fwcrm_form_confirm !== 'function') {
            proceed(); // the confirm dialog script is a dependency of this one; without it there is nothing to ask with
            return;
        }
        window.integrazo_fwcrm_form_confirm({
            title: title,
            body: body,
            okLabel: __('Leave', 'crm-integration-freshworks-any-form'),
            onConfirm: proceed,
            onCancel: cancel
        });
    }

    // --------------------------------------------------------------------
    // Events (bound once, when this file loads)
    // --------------------------------------------------------------------

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
            return;
        }
        // The tabs, the Edit link of a Setup row, a Logs page / filter link... any link inside the plugin's page that is
        // exactly one of the addresses parseTarget() knows. Everything else is an ordinary link.
        var link = e.target.closest ? e.target.closest('.integrazo_fwcrm_form-app a[href]') : null;
        if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download') || link.hasAttribute('data-integrazo_fwcrm_form-no-router')) {
            return;
        }
        var raw = link.getAttribute('href') || '';
        if (raw === '' || raw.charAt(0) === '#' || /^(mailto|tel|javascript):/i.test(raw)) {
            return;
        }
        var target = parseTarget(link.href);
        if (!target) {
            return;
        }
        e.preventDefault();
        // The tab you are already on is not reloaded (see staysOnView()); the same address with the Add wizard open still
        // goes through the cache, which closes the wizard.
        var samePage = target.url.href === window.location.href;
        if (staysOnView(target)) {
            return; // the view is already showing: nothing to reload
        }
        confirmLeave(function () {
            navigate(target, { push: !samePage, replace: samePage });
        });
    });

    window.addEventListener('popstate', function () {
        var target = parseTarget(window.location.href);
        var proceed = function () {
            if (!target) {
                window.location.reload();
                return;
            }
            navigate(target, { popstate: true, replace: target.normalized });
        };
        // Unsaved wizard changes: ask first, and if the user stays, put the address bar back to the view that is still
        // showing.
        confirmLeave(proceed, function () {
            window.history.pushState(current.target ? historyState(current.target) : null, '', current.href);
        });
    });

    // --------------------------------------------------------------------
    // API for the view scripts
    // --------------------------------------------------------------------

    window.integrazo_fwcrm_form_router_api = {
        /**
         * Go to a plain tab / edit / Logs-filter URL in place (asking first about unsaved wizard changes). Returns false if
         * the router cannot handle it, so the caller does a normal navigation.
         */
        go: function (href) {
            var target = parseTarget(href);
            if (!target) {
                return false;
            }
            var samePage = target.url.href === window.location.href;
            if (staysOnView(target)) {
                return true;
            }
            confirmLeave(function () {
                navigate(target, { push: !samePage, replace: samePage });
            });
            return true;
        },

        /**
         * Re-fetch the view that is showing and swap it in, replacing the history entry (after an action), keeping the tables'
         * search / filters / sort / page. Returns false if the router cannot do it, so the caller reloads the page instead.
         */
        refresh: function () {
            if (request.loading) {
                return true; // a view is already loading: not a second request
            }
            var target = parseTarget(window.location.href);
            if (!target || target.edit) {
                return false;
            }
            var snapshot = window.integrazo_fwcrm_form_views ? window.integrazo_fwcrm_form_views.tableState.capture() : null;
            navigate(target, { replace: true, restore: snapshot, nocache: true });
            return true;
        },

        /**
         * A Settings sub-tab was chosen in the page (no request): it takes part in history, so Back/Forward moves between
         * the sub-tabs. Returns false if the router has nothing to do with it (the caller then just updates the address).
         */
        setMenu: function (menu) {
            var url;
            try {
                url = new URL(window.location.href);
            } catch (e) {
                return false;
            }
            if (current.view !== 'settings' || url.searchParams.get('tab') !== 'settings') {
                return false;
            }
            if (url.searchParams.get('menu') === menu) {
                return true;
            }
            url.searchParams.set('menu', menu);
            var target = parseTarget(url.href);
            if (!target) {
                return false;
            }
            window.history.pushState(historyState(target), '', target.url.href);
            current.href = target.url.href;
            current.target = target;
            return true;
        },

        /**
         * After a successful save: back to the Setup list in place. The saved notice is waiting server-side and shows with
         * the list; no prompt, nothing to lose.
         */
        afterSave: function () {
            var target = parseTarget(cfg.admin_url + '?page=' + cfg.page + '&tab=setup');
            if (!target) {
                return false;
            }
            if (typeof window.integrazo_fwcrm_form_wizard_mark_clean === 'function') {
                window.integrazo_fwcrm_form_wizard_mark_clean();
            }
            // The saved integration is not in any cached view.
            if (window.integrazo_fwcrm_form_state) {
                window.integrazo_fwcrm_form_state.changed('integration');
            }
            navigate(target, { push: true, nocache: true });
            return true;
        }
    };

    // The one place the view scripts ask to change page: the router first, an ordinary page load otherwise (a test or another
    // script may have set its own).
    if (typeof window.integrazo_fwcrm_form_navigate !== 'function') {
        window.integrazo_fwcrm_form_navigate = function (url) {
            if (!window.integrazo_fwcrm_form_router_api.go(url)) {
                window.location.href = url;
            }
        };
    }

    // Initial entry: remember which view this page is, so Back to it works.
    var initial = parseTarget(window.location.href);
    if (initial) {
        current.view = initial.view;
        current.target = initial;
        window.history.replaceState(historyState(initial), '', window.location.href);
    }

    // --------------------------------------------------------------------
    // Prefetch
    // --------------------------------------------------------------------

    /**
     * Once the first view has loaded and the browser is idle, the top-level views (Setup, Logs, Settings, and Go Premium on
     * the Free plan) are loaded into the cache, one at a time, so the first visit to a tab is already instant. The tab that
     * is showing comes last (its server-rendered copy is not cached). It is silent - no skeleton, no swap, no toast - and
     * uses the same loadView() as a click, so a click while a prefetch of that view is running simply waits for it. The
     * edit wizard is never prefetched (and nothing is, when the page itself is the edit screen). A prefetch passes
     * prefetch=1, so the server renders the view without using up its one-time notices.
     */
    function whenIdle(fn) {
        if (typeof window.requestIdleCallback === 'function') {
            window.requestIdleCallback(fn, { timeout: 4000 });
        } else {
            window.setTimeout(fn, 1500);
        }
    }

    function prefetchTargets() {
        var others = [];
        var own = [];
        var seen = {};
        document.querySelectorAll('a.integrazo_fwcrm_form-tab').forEach(function (link) {
            var target = parseTarget(link.href);
            var key = target && !target.edit ? cacheKey(target) : null;
            if (!key || seen[key]) {
                return;
            }
            seen[key] = true;
            (target.view === current.view ? own : others).push(target);
        });
        return others.concat(own);
    }

    function prefetchNext(list) {
        var store = window.integrazo_fwcrm_form_state;
        while (list.length && store.keys().indexOf(cacheKey(list[0])) !== -1) {
            list.shift(); // already cached
        }
        if (!list.length) {
            return;
        }
        var target = list.shift();
        var again = function () { whenIdle(function () { prefetchNext(list); }); };
        loadView(target, true).then(again, again);
    }

    var prefetchStarted = false;
    function startPrefetch() {
        if (prefetchStarted || !window.integrazo_fwcrm_form_state || (initial && initial.edit)) {
            return;
        }
        prefetchStarted = true;
        whenIdle(function () { prefetchNext(prefetchTargets()); });
    }
    if (document.readyState === 'complete') {
        startPrefetch();
    } else {
        window.addEventListener('load', startPrefetch);
    }
})(window, document);
