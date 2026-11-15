/**
 * Client-side view cache for the admin router (integrazo_fwcrm_form-router.js).
 *
 * Memory only: nothing is written to localStorage / sessionStorage / cookies, and a full page load (or reload) starts with
 * an empty cache.
 *
 *  - Entries are the rendered view (HTML + the data its scripts need), keyed by view and, for Settings, sub-tab:
 *    "setup", "errorlog", "settings:connections", ... (Logs with filters: "errorlog?status=failed"). The Add/Edit wizard
 *    views are never put here (the router does not ask).
 *  - An entry does not expire: it stays until one of our own actions invalidates it (changed()), the router refreshes it,
 *    or the page is reloaded. The Logs entry also carries a signature, so the router can ask the server cheaply whether
 *    it is stale.
 *  - Nonces and one-time notices are never kept (the router strips them): a nonce always comes fresh from a response.
 *  - Anything that changes data calls changed(kind), which drops the affected entries *and* bumps a generation counter. A
 *    request that started before that change reports the old generation, so its (possibly outdated) answer is neither
 *    stored nor shown.
 */
(function (window) {
    'use strict';

    var entries = {};
    var generation = 0;

    // Which views a kind of change makes stale. Any other kind ('connection', 'license') clears everything - a connection
    // change also affects the Setup view and the wizard's account / department / field data, a licence change the whole nav.
    var AFFECTS = {
        // Save / delete / toggle / duplicate / rename / bulk: the list, the logs that belong to integrations, and the
        // Connections table's "Used by" counts.
        integration: ['setup', 'errorlog', 'settings'],
        // Log delete / bulk delete / delete all / resync.
        log: ['errorlog'],
        // General / Notifications / Form Filters settings.
        settings: ['settings']
    };

    function viewOf(key) {
        return String(key).split(/[:?]/)[0];
    }

    function copy(value) {
        return JSON.parse(JSON.stringify(value));
    }

    window.integrazo_fwcrm_form_state = {
        /** Cache key of a view: "setup", "errorlog", "settings:connections", ... */
        key: function (view, menu, query) {
            var key = menu ? view + ':' + menu : view;
            return query ? key + '?' + query : key;
        },

        /** Generation to hand back to set(): changes whenever data changed. */
        token: function () {
            return generation;
        },

        /** A copy of the entry ({ data, age }), or null if there is none. */
        get: function (key) {
            var entry = entries[key];
            if (!entry) {
                return null;
            }
            return { data: copy(entry.data), age: Date.now() - entry.time };
        },

        /** Store a view. Refused if data changed since `token` was taken. */
        set: function (key, data, token) {
            if (typeof token === 'number' && token !== generation) {
                return false;
            }
            entries[key] = { data: copy(data), time: Date.now() };
            return true;
        },

        /** Forget one entry. */
        drop: function (key) {
            delete entries[key];
        },

        /** Something changed: drop what it makes stale. */
        changed: function (kind) {
            generation++;
            var views = AFFECTS[kind];
            if (!views) {
                entries = {};
                return;
            }
            Object.keys(entries).forEach(function (key) {
                if (views.indexOf(viewOf(key)) !== -1) {
                    delete entries[key];
                }
            });
        },

        /** Forget everything. */
        clear: function () {
            generation++;
            entries = {};
        },

        /** Keys currently held (for tests / debugging). */
        keys: function () {
            return Object.keys(entries);
        }
    };
})(window);
