/**
 * Lifecycle helpers shared by the admin scripts.
 *
 * Every admin script is split into two kinds of code:
 *
 *  - bind-once code: delegated handlers on `document` (and other things that exist once per page, e.g. the shell
 *    header). Wrapped in window.integrazo_fwcrm_form_views.once(key, fn) so they can never be attached twice.
 *  - a named per-view init function, registered with window.integrazo_fwcrm_form_views.register(name, fn). It wires up the
 *    elements of ONE rendered view (tables, filters, the wizard...) and is safe to call again: it guards each
 *    container with window.integrazo_fwcrm_form_views.fresh(el, key), so a second call on the same DOM does nothing, while a
 *    freshly swapped-in view gets initialised.
 *
 * On a normal page load every script still calls its init once, exactly as before. initAll(root) re-runs all
 * registered inits (used after a view is swapped in).
 *
 * The page variables a view hands over (see integrazo_fwcrm_form_view_vars() in PHP) are plain globals on a page load; when a view
 * arrives through the view endpoint, applyVars() sets them the same way (and forgets the ones of the previous view).
 */
(function (window) {
    'use strict';

    var inits = [];
    var onceKeys = {};
    var tables = {};       // the tables on screen, by key (see tableState)
    var busyActions = {};  // actions that are running right now (see postAction)

    // The globals the Edit wizard view hands over (integrazo_fwcrm_form_view_vars() in setup-existing.php).
    var VIEW_VARS = ['setupID', 'formFieldList', 'crmFieldList', 'existingFieldMapping', 'record_action', 'filterCriteria', 'integrazo_fwcrm_form_connection_issue'];
    // The one-time data objects a view hands over (integrazo_fwcrm_form_view_data()).
    var VIEW_DATA = ['integrazo_fwcrm_form_setup_notice', 'integrazo_fwcrm_form_view_error', 'integrazo_fwcrm_form_logs_notice', 'integrazo_fwcrm_form_settings_notice', 'integrazo_fwcrm_form_accounts_notice'];

    window.integrazo_fwcrm_form_views = {
        /**
         * Register a per-view init. `fn(root)` receives the element the new view was inserted into (document for a
         * full page).
         */
        register: function (name, fn) {
            inits.push({ name: name, fn: fn });
            window['integrazo_fwcrm_form_init_' + name] = fn;
        },

        /** Run every registered per-view init again. */
        initAll: function (root) {
            inits.forEach(function (entry) {
                entry.fn(root || document);
            });
        },

        /** Names of the registered inits (for tests / debugging). */
        names: function () {
            return inits.map(function (entry) { return entry.name; });
        },

        /** Run `fn` the first time this key is seen, never again. */
        once: function (key, fn) {
            if (onceKeys[key]) {
                return false;
            }
            onceKeys[key] = true;
            fn();
            return true;
        },

        /**
         * True the first time `el` is seen for `key`, false afterwards. A view that is swapped in gets new elements,
         * so it counts as fresh again.
         */
        fresh: function (el, key) {
            if (!el) {
                return false;
            }
            var marks = el.__integrazo_fwcrm_formInit || (el.__integrazo_fwcrm_formInit = {});
            if (marks[key]) {
                return false;
            }
            marks[key] = true;
            return true;
        },

        /**
         * Hands a view's variables and data objects (the `vars` and `data` of an endpoint reply) to the page, and
         * forgets those of the view that was there before.
         */
        applyVars: function (vars, data) {
            VIEW_VARS.forEach(function (name) {
                try { delete window[name]; } catch (e) { window[name] = undefined; }
            });
            VIEW_DATA.forEach(function (name) {
                window[name] = null;
            });
            Object.keys(vars || {}).forEach(function (name) {
                window[name] = vars[name];
            });
            Object.keys(data || {}).forEach(function (name) {
                window[name] = data[name];
            });
        },

        /**
         * Search / filter / sort / page of the tables on screen, so a view that is shown again after an action keeps them.
         * A table registers `{ alive(), get(), set(saved) }` (and anything extra) when it is initialised; the registration of a
         * table that has been swapped out is ignored because alive() is false.
         */
        tableState: {
            register: function (key, api) {
                tables[key] = api;
            },

            /** The live API of a table, or null. */
            api: function (key) {
                var api = tables[key];
                return api && api.alive() ? api : null;
            },

            /** Snapshot of every table that is on screen right now. */
            capture: function () {
                var out = {};
                Object.keys(tables).forEach(function (key) {
                    var api = tables[key];
                    if (api && api.alive()) {
                        out[key] = api.get();
                    }
                });
                return out;
            },

            /** Put a snapshot back on the tables of the view that was just swapped in. */
            restore: function (snapshot) {
                Object.keys(snapshot || {}).forEach(function (key) {
                    var api = tables[key];
                    if (api && api.alive()) {
                        api.set(snapshot[key]);
                    }
                });
            }
        },

        /**
         * One POST to an action endpoint (integrazo_fwcrm_form_router.action_nonces[nonceKey] is its nonce). Returns true if a request
         * was started.
         *
         * options: { action, nonceKey, data, busyKey, changes, fallback, onFinish, onSuccess, onFailure }
         *  - `changes` is the kind of change (see integrazo_fwcrm_form-state.js): the cached views it makes stale are dropped before the
         *    request and again when it is done, so a cached view that predates the write is never shown;
         *  - a failure the server reports (success:false) goes to onFailure(result) so it can be shown as an error toast;
         *  - anything that stops the AJAX route from working - the router is off (no nonce, nothing to refresh the view with),
         *    a network error, a reply that is not JSON, an expired nonce - calls fallback(), which does the same job the old
         *    way (link / form) with a page load;
         *  - the same action cannot run twice at once (busyKey).
         */
        postAction: function (options) {
            var router = window.integrazo_fwcrm_form_router;
            var nonce = router && router.action_nonces && router.action_nonces[options.nonceKey];
            var started = false;
            var markChanged = function () {
                if (options.changes && window.integrazo_fwcrm_form_state) {
                    window.integrazo_fwcrm_form_state.changed(options.changes);
                }
            };
            var finish = function () {
                if (started) {
                    markChanged();
                }
                if (typeof options.onFinish === 'function') {
                    options.onFinish();
                }
            };
            var fallBack = function () {
                finish();
                if (typeof options.fallback === 'function') {
                    options.fallback();
                }
            };

            if (!window.integrazo_fwcrm_form_router_api || !router || !router.ajax_url || !nonce || !window.jQuery) {
                fallBack();
                return false;
            }

            var key = options.busyKey || options.action;
            if (busyActions[key]) {
                return false; // already running: no double action
            }
            busyActions[key] = true;
            started = true;
            markChanged();

            var data = Object.assign({}, options.data || {}, { action: options.action, security: nonce });

            window.jQuery.ajax({
                url: router.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: data,
                success: function (response) {
                    delete busyActions[key];
                    var result = response && response.data;
                    if (!response || typeof response.success !== 'boolean' || !result || typeof result !== 'object') {
                        fallBack();
                        return;
                    }
                    if (!response.success && result.code === 'nonce') {
                        // The page's tokens are stale: nothing cached is to be trusted, and the old link / form (a full page
                        // load) does the job with fresh ones.
                        if (window.integrazo_fwcrm_form_state) {
                            window.integrazo_fwcrm_form_state.clear();
                        }
                        fallBack();
                        return;
                    }
                    finish();
                    if (response.success) {
                        if (typeof options.onSuccess === 'function') {
                            options.onSuccess(result);
                        }
                    } else if (typeof options.onFailure === 'function') {
                        options.onFailure(result);
                    }
                },
                error: function () {
                    delete busyActions[key];
                    fallBack();
                }
            });
            return true;
        }
    };
})(window);
