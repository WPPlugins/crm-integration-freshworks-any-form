/**
 * Shared custom dropdown (button + popover), used by the Setup, Logs and
 * Connections tables' filter/sort/rows-per-page controls — markup rendered
 * by the matching integrazo_fwcrm_form_render_filter_dropdown() PHP helper. Exposed as
 * window.integrazo_fwcrm_form_init_dropdown so each table's own script can wire it up
 * without duplicating this logic.
 */
(function (window, document) {
    'use strict';

    // Every dropdown that is currently on the page. A single pair of document
    // listeners (bound once) closes them, instead of one pair per dropdown, so
    // initialising dropdowns repeatedly never piles up listeners.
    var instances = [];
    var documentBound = false;

    function bindDocumentOnce() {
        if (documentBound) {
            return;
        }
        documentBound = true;

        document.addEventListener('click', function (e) {
            // Forget dropdowns that were removed with a swapped-out view.
            instances = instances.filter(function (inst) {
                return document.contains(inst.rootEl);
            });
            instances.forEach(function (inst) {
                if (!inst.rootEl.contains(e.target)) {
                    inst.close();
                }
            });
        });

        // A skinned select or "more" menu opened elsewhere closes these too.
        document.addEventListener('integrazo_fwcrm_form-popup-open', function (e) {
            instances.forEach(function (inst) {
                if (!e.detail || inst.rootEl !== e.detail.source) {
                    inst.close();
                }
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                instances.forEach(function (inst) {
                    inst.close();
                });
            }
        });
    }

    function initDropdown(rootEl, onSelect) {
        if (!rootEl) {
            return;
        }

        // Already initialised: initialising twice must not bind twice.
        if (rootEl.__integrazo_fwcrm_formDropdown) {
            return;
        }

        var btn = rootEl.querySelector('.integrazo_fwcrm_form-dropdown-btn');
        var labelEl = rootEl.querySelector('.integrazo_fwcrm_form-dropdown-btn-label');
        var panel = rootEl.querySelector('.integrazo_fwcrm_form-dropdown-panel');
        var options = [];
        if (!btn || !panel) {
            return;
        }
        if (labelEl) {
            labelEl.title = labelEl.textContent;
        }

        function close() {
            panel.hidden = true;
            rootEl.classList.remove('integrazo_fwcrm_form-dropdown-open');
            btn.setAttribute('aria-expanded', 'false');
        }

        function open() {
            // Only one dropdown open at a time (the button click stops propagation, so the document handler cannot close the others).
            instances.forEach(function (inst) {
                if (inst.rootEl !== rootEl) {
                    inst.close();
                }
            });
            document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-popup-open', { detail: { source: rootEl } }));
            panel.hidden = false;
            rootEl.classList.add('integrazo_fwcrm_form-dropdown-open');
            btn.setAttribute('aria-expanded', 'true');
        }

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (panel.hidden) {
                open();
            } else {
                close();
            }
        });

        // (Re)binds the option buttons - again after setDropdownOptions() replaced them.
        function bindOptions() {
            options = Array.prototype.slice.call(rootEl.querySelectorAll('.integrazo_fwcrm_form-dropdown-option'));
            options.forEach(function (opt) {
                opt.addEventListener('click', function () {
                    options.forEach(function (o) {
                        o.classList.remove('is-selected');
                        o.setAttribute('aria-selected', 'false');
                    });
                    opt.classList.add('is-selected');
                    opt.setAttribute('aria-selected', 'true');
                    labelEl.textContent = opt.dataset.label;
                    labelEl.title = opt.dataset.label;
                    rootEl.dataset.value = opt.dataset.value;
                    close();
                    if (typeof onSelect === 'function') {
                        onSelect(opt.dataset.value);
                    }
                });
            });
        }
        bindOptions();
        rootEl.__integrazo_fwcrm_formRebind = bindOptions;

        rootEl.__integrazo_fwcrm_formDropdown = true;
        instances.push({ rootEl: rootEl, close: close });
        bindDocumentOnce();
    }

    /**
     * Select `value` in an initialised dropdown without calling its onSelect
     * (used to put a saved filter back). Returns false if there is no such option.
     */
    function setDropdownValue(rootEl, value) {
        if (!rootEl) {
            return false;
        }
        var options = Array.prototype.slice.call(rootEl.querySelectorAll('.integrazo_fwcrm_form-dropdown-option'));
        var match = options.filter(function (opt) {
            return opt.dataset.value === String(value);
        })[0];
        var labelEl = rootEl.querySelector('.integrazo_fwcrm_form-dropdown-btn-label');
        if (!match || !labelEl) {
            return false;
        }
        options.forEach(function (opt) {
            var on = opt === match;
            opt.classList.toggle('is-selected', on);
            opt.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        labelEl.textContent = match.dataset.label;
        labelEl.title = match.dataset.label;
        rootEl.dataset.value = match.dataset.value;
        return true;
    }

    var CHECK_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg>';

    /**
     * Replaces the options of an initialised dropdown. `items` is a list of [value, label]; `selected` stays
     * selected if it is still there, otherwise the first option is. Returns true if `selected` was kept.
     */
    function setDropdownOptions(rootEl, items, selected) {
        var panel = rootEl && rootEl.querySelector('.integrazo_fwcrm_form-dropdown-panel');
        if (!panel || !items.length) {
            return false;
        }
        panel.innerHTML = '';
        items.forEach(function (item) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'integrazo_fwcrm_form-dropdown-option';
            button.dataset.value = String(item[0]);
            button.dataset.label = String(item[1]);
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', 'false');
            var text = document.createElement('span');
            text.textContent = String(item[1]);
            var check = document.createElement('span');
            check.className = 'integrazo_fwcrm_form-dropdown-check';
            check.setAttribute('aria-hidden', 'true');
            check.innerHTML = CHECK_SVG; // fixed markup, no data in it
            button.appendChild(text);
            button.appendChild(check);
            panel.appendChild(button);
        });
        if (typeof rootEl.__integrazo_fwcrm_formRebind === 'function') {
            rootEl.__integrazo_fwcrm_formRebind();
        }
        if (setDropdownValue(rootEl, selected)) {
            return true;
        }
        setDropdownValue(rootEl, items[0][0]);
        return false;
    }

    window.integrazo_fwcrm_form_init_dropdown = initDropdown;
    window.integrazo_fwcrm_form_set_dropdown_options = setDropdownOptions;
    window.integrazo_fwcrm_form_set_dropdown = setDropdownValue;
})(window, document);
