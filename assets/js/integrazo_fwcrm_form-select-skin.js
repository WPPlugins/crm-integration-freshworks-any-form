/**
 * Wraps a native <select> with a searchable combo box (button + floating
 * panel with a search field), matching the design reference's dropdowns,
 * WITHOUT changing how the select itself behaves. The real <select> stays
 * in the DOM (just visually hidden) and remains the single source of
 * truth: every existing piece of code that reads `.val()`, loops
 * `option:selected`, rebuilds `<option>`s, or disables/enables options
 * keeps working exactly as before. This file only adds a presentational
 * layer that reads the select's current options/value and writes back to
 * it (via `.value` + a dispatched `change` event) when the user picks
 * something in the custom panel.
 *
 * Usage: window.integrazo_fwcrm_form_skin_select(selectEl, { searchPlaceholder, emptyText })
 * Call window.integrazo_fwcrm_form_skin_refresh(selectEl) after directly mutating a
 * skinned select's value/options from other code without going through a
 * user click (e.g. programmatic `.val(x)` during edit-mode prefill), so
 * the visible button label stays in sync.
 */
(function (window, document) {
    'use strict';

    const { __, sprintf } = wp.i18n;

    var CHEVRON_SVG = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"></path></svg>';
    var SEARCH_SVG = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.3-4.3"></path></svg>';
    var CHECK_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg>';
    var LOCK_SVG = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>';

    var GLOBE_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"></path><path d="M2 12h20"></path></svg>';
    var PLUS_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="M12 5v14"></path></svg>';

    // Selects skinned while detached, waiting to be inserted into the DOM.
    var detachedQueue = [];
    var detachedObserver = null;

    // jQuery builds '<select ...>' markup inside a temporary DocumentFragment, so
    // a "detached" select can still report a parent (the fragment) - and a combo
    // inserted there would be left behind when only the select is moved.
    function hasRealParent(el) {
        return !!el.parentNode && el.parentNode.nodeType !== 11;
    }

    function flushDetached() {
        detachedQueue = detachedQueue.filter(function (item) {
            if (hasRealParent(item.select)) {
                item.select.insertAdjacentElement('afterend', item.root);
                return false;
            }
            return true;
        });
        if (!detachedQueue.length && detachedObserver) {
            detachedObserver.disconnect();
            detachedObserver = null;
        }
    }

    function queueDetached(selectEl, root) {
        detachedQueue.push({ select: selectEl, root: root });
        if (!detachedObserver) {
            detachedObserver = new MutationObserver(flushDetached);
            detachedObserver.observe(document.documentElement, { childList: true, subtree: true });
        }
    }

    var openSkin = null;

    function closeOpenSkin() {
        if (openSkin) {
            openSkin.panel.hidden = true;
            openSkin.btn.setAttribute('aria-expanded', 'false');
            openSkin.root.classList.remove('integrazo_fwcrm_form-skin-open');
            openSkin = null;
        }
    }

    document.addEventListener('click', function (e) {
        if (openSkin && !openSkin.root.contains(e.target)) {
            closeOpenSkin();
        }
    });
    // A filter dropdown or "more" menu opened elsewhere closes the open skin.
    document.addEventListener('integrazo_fwcrm_form-popup-open', function (e) {
        if (openSkin && (!e.detail || e.detail.source !== openSkin.root)) {
            closeOpenSkin();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeOpenSkin();
        }
    });

    function labelFor(optionEl) {
        return optionEl.getAttribute('data-label') || optionEl.textContent.trim();
    }

    function currentLabel(selectEl, placeholder) {
        var opt = selectEl.options[selectEl.selectedIndex];
        if (!opt || opt.value === '') {
            if (selectEl.dataset.loading) {
                placeholder = __('Loading…', 'crm-integration-freshworks-any-form');
            } else if (selectEl.disabled && selectEl.dataset.disabledPlaceholder) {
                placeholder = selectEl.dataset.disabledPlaceholder;
            } else if (selectEl.dataset.placeholder) {
                placeholder = selectEl.dataset.placeholder;
            }
            return { text: placeholder, placeholder: true };
        }
        return { text: labelFor(opt), placeholder: false };
    }

    function renderPanel(root, selectEl, searchInput) {
        var list = root.querySelector('.integrazo_fwcrm_form-skin-list');
        list.innerHTML = '';
        var term = (searchInput.value || '').trim().toLowerCase();
        var matched = 0;

        function makeOption(optionEl) {
            if (optionEl.value === '') {
                return null;
            }
            var label = labelFor(optionEl);
            if (term && label.toLowerCase().indexOf(term) === -1) {
                return null;
            }
            matched++;
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'integrazo_fwcrm_form-skin-option';
            var disabled = optionEl.disabled;
            if (disabled) {
                btn.classList.add('integrazo_fwcrm_form-skin-option-disabled');
                btn.disabled = true;
            }
            if (optionEl.value === selectEl.value) {
                btn.classList.add('is-selected');
            }
            var logoUrl = selectEl.getAttribute('data-logo-url');
            if (logoUrl && optionEl.hasAttribute('data-logo')) {
                var logoWrap = document.createElement('span');
                logoWrap.className = 'integrazo_fwcrm_form-skin-option-logo';
                var logoImg = document.createElement('img');
                logoImg.src = logoUrl;
                logoImg.alt = '';
                logoWrap.appendChild(logoImg);
                btn.appendChild(logoWrap);
            }
            var textWrap = document.createElement('span');
            textWrap.className = 'integrazo_fwcrm_form-skin-option-text';
            var labelEl = document.createElement('span');
            labelEl.className = 'integrazo_fwcrm_form-skin-option-label';
            labelEl.textContent = label;
            textWrap.appendChild(labelEl);
            var sub = optionEl.getAttribute('data-sub');
            if (sub) {
                var subEl = document.createElement('span');
                subEl.className = 'integrazo_fwcrm_form-skin-option-sub';
                subEl.textContent = sub;
                textWrap.appendChild(subEl);
            }
            btn.appendChild(textWrap);
            if (optionEl.hasAttribute('data-pro')) {
                btn.classList.add('has-pro');
                var pro = document.createElement('span');
                pro.className = 'integrazo_fwcrm_form-skin-option-pro';
                pro.textContent = 'PRO';
                btn.appendChild(pro);
            }
            if (btn.classList.contains('is-selected')) {
                var check = document.createElement('span');
                check.className = 'integrazo_fwcrm_form-skin-option-check';
                check.innerHTML = CHECK_SVG;
                btn.appendChild(check);
            }
            if (!disabled) {
                btn.addEventListener('click', function () {
                    selectEl.value = optionEl.value;
                    selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    closeOpenSkin();
                });
            }
            return btn;
        }

        Array.prototype.forEach.call(selectEl.children, function (child) {
            if (child.tagName === 'OPTION') {
                var el = makeOption(child);
                if (el) { list.appendChild(el); }
            } else if (child.tagName === 'OPTGROUP') {
                var groupOptions = Array.prototype.slice.call(child.children);
                var fragment = document.createDocumentFragment();
                var any = false;
                groupOptions.forEach(function (opt) {
                    var el = makeOption(opt);
                    if (el) {
                        el.classList.add('integrazo_fwcrm_form-skin-option-grouped');
                        fragment.appendChild(el);
                        any = true;
                    }
                });
                if (any) {
                    var groupLabel = document.createElement('span');
                    groupLabel.className = 'integrazo_fwcrm_form-skin-group-label';
                    groupLabel.textContent = child.label;
                    list.appendChild(groupLabel);
                    list.appendChild(fragment);
                }
            }
        });

        if (matched === 0) {
            var empty = document.createElement('div');
            empty.className = 'integrazo_fwcrm_form-skin-empty';
            empty.textContent = term
                /* translators: %s: the text typed in the search box */
                ? sprintf(__('No results for “%s”', 'crm-integration-freshworks-any-form'), searchInput.value.trim())
                : (root.dataset.emptyText || __('No options available.', 'crm-integration-freshworks-any-form'));
            list.appendChild(empty);
        }
    }

    function skinSelect(selectEl, options) {
        options = options || {};
        if (selectEl.dataset.integrazo_fwcrm_formSkinned === '1') {
            refresh(selectEl);
            return;
        }
        selectEl.dataset.integrazo_fwcrm_formSkinned = '1';
        selectEl.classList.add('integrazo_fwcrm_form-skin-native');

        var root = document.createElement('div');
        root.className = 'integrazo_fwcrm_form-skin-combo';
        if (options.className) {
            root.classList.add(options.className);
        }
        root.dataset.emptyText = options.emptyText || __('No options available.', 'crm-integration-freshworks-any-form');

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'integrazo_fwcrm_form-skin-btn';
        btn.setAttribute('aria-haspopup', 'true');
        btn.setAttribute('aria-expanded', 'false');

        var labelEl = document.createElement('span');
        labelEl.className = 'integrazo_fwcrm_form-skin-btn-label';
        if (selectEl.dataset.icon === 'globe') {
            var leadIcon = document.createElement('span');
            leadIcon.className = 'integrazo_fwcrm_form-skin-lead-icon';
            leadIcon.innerHTML = GLOBE_SVG;
            btn.appendChild(leadIcon);
        }
        btn.appendChild(labelEl);

        if (selectEl.dataset.badge) {
            var badgeEl = document.createElement('span');
            badgeEl.className = 'integrazo_fwcrm_form-skin-badge';
            badgeEl.textContent = selectEl.dataset.badge;
            btn.appendChild(badgeEl);
        }

        var lockEl = document.createElement('span');
        lockEl.className = 'integrazo_fwcrm_form-skin-lock';
        lockEl.innerHTML = LOCK_SVG;
        btn.appendChild(lockEl);

        var chevron = document.createElement('span');
        chevron.className = 'integrazo_fwcrm_form-skin-chevron';
        chevron.innerHTML = CHEVRON_SVG;
        btn.appendChild(chevron);

        var panel = document.createElement('div');
        panel.className = 'integrazo_fwcrm_form-skin-panel';
        panel.hidden = true;

        var searchWrap = document.createElement('div');
        searchWrap.className = 'integrazo_fwcrm_form-skin-search-wrap';
        var searchIcon = document.createElement('span');
        searchIcon.className = 'integrazo_fwcrm_form-skin-search-icon';
        searchIcon.innerHTML = SEARCH_SVG;
        var searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'integrazo_fwcrm_form-skin-search';
        searchInput.placeholder = options.searchPlaceholder || __('Search…', 'crm-integration-freshworks-any-form');
        searchWrap.appendChild(searchIcon);
        searchWrap.appendChild(searchInput);

        var list = document.createElement('div');
        list.className = 'integrazo_fwcrm_form-skin-list';

        panel.appendChild(searchWrap);
        panel.appendChild(list);

        // Optional footer action (e.g. "Add new connection") pinned under the list.
        if (selectEl.dataset.addLabel) {
            var addBtn = document.createElement('button');
            addBtn.type = 'button';
            addBtn.className = 'integrazo_fwcrm_form-skin-add';
            addBtn.addEventListener('click', function () {
                closeOpenSkin();
                selectEl.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-skin-add'));
            });
            addBtn.innerHTML = PLUS_SVG;
            var addText = document.createElement('span');
            addText.textContent = selectEl.dataset.addLabel || __('Add new', 'crm-integration-freshworks-any-form');
            addBtn.appendChild(addText);
            panel.appendChild(addBtn);
        }

        root.appendChild(btn);
        root.appendChild(panel);

        selectEl.style.display = 'none';
        if (hasRealParent(selectEl)) {
            selectEl.insertAdjacentElement('afterend', root);
        } else {
            // Built detached (e.g. field-mapping rows are skinned before being
            // appended to the table): the combo can't go next to it yet, so
            // place it as soon as the select lands in the document.
            queueDetached(selectEl, root);
        }

        var state = { root: root, btn: btn, panel: panel, searchInput: searchInput, selectEl: selectEl, placeholder: options.placeholder || __('Select', 'crm-integration-freshworks-any-form') };
        root.__integrazo_fwcrm_formSkin = state;
        // Remember the widget on the select itself: a select skinned while detached (field-mapping
        // rows) has no sibling widget until the observer places it, so refresh()/setError() cannot
        // rely on nextElementSibling.
        selectEl.__integrazo_fwcrm_formSkinRoot = root;

        function sync() {
            var isDisabled = selectEl.disabled;
            root.classList.toggle('integrazo_fwcrm_form-skin-locked', isDisabled);
            btn.disabled = isDisabled;
            var current = currentLabel(selectEl, state.placeholder);
            labelEl.textContent = current.text;
            labelEl.classList.toggle('integrazo_fwcrm_form-skin-btn-placeholder', current.placeholder);
            root.classList.toggle('integrazo_fwcrm_form-skin-loading', !!selectEl.dataset.loading);
            selectEl.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-skin-sync'));
        }

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (selectEl.disabled) {
                return;
            }
            if (openSkin === state) {
                closeOpenSkin();
                return;
            }
            closeOpenSkin();
            document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-popup-open', { detail: { source: root } }));
            searchInput.value = '';
            renderPanel(root, selectEl, searchInput);
            panel.hidden = false;
            root.classList.remove('integrazo_fwcrm_form-skin-up');
            var btnRect = btn.getBoundingClientRect();
            var panelHeight = panel.offsetHeight + 12;
            var spaceBelow = window.innerHeight - btnRect.bottom;
            var spaceAbove = btnRect.top;
            if (spaceBelow < panelHeight && spaceAbove > spaceBelow) {
                root.classList.add('integrazo_fwcrm_form-skin-up');
                // Keep the list within the room actually available above.
                list.style.maxHeight = Math.max(120, Math.min(250, spaceAbove - 90)) + 'px';
            } else {
                list.style.maxHeight = Math.max(120, Math.min(250, spaceBelow - 90)) + 'px';
            }
            root.classList.add('integrazo_fwcrm_form-skin-open');
            btn.setAttribute('aria-expanded', 'true');
            openSkin = state;
            window.setTimeout(function () { searchInput.focus(); }, 0);
        });

        searchInput.addEventListener('input', function () {
            renderPanel(root, selectEl, searchInput);
        });

        selectEl.addEventListener('change', sync);

        // Business logic throughout the wizard sets `.val(x)` (jQuery) /
        // `.value = x` directly on these selects in many places without
        // dispatching a 'change' event (e.g. resetting a field, or
        // prefilling during edit-mode load). Shadowing the native `value`
        // accessor on just this element lets the button label stay in sync
        // everywhere automatically, without editing every call site.
        var nativeDescriptor = Object.getOwnPropertyDescriptor(window.HTMLSelectElement.prototype, 'value');
        if (nativeDescriptor && nativeDescriptor.configurable !== false) {
            try {
                Object.defineProperty(selectEl, 'value', {
                    configurable: true,
                    get: function () {
                        return nativeDescriptor.get.call(selectEl);
                    },
                    set: function (val) {
                        nativeDescriptor.set.call(selectEl, val);
                        sync();
                    }
                });
            } catch (e) {
                // Fall back silently to change-event-only sync if the
                // environment doesn't allow redefining this property.
            }
        }

        sync();
    }

    function skinRootOf(selectEl) {
        return selectEl.__integrazo_fwcrm_formSkinRoot || selectEl.nextElementSibling;
    }

    function refresh(selectEl) {
        var root = skinRootOf(selectEl);
        if (root && root.__integrazo_fwcrm_formSkin) {
            var current = currentLabel(selectEl, root.__integrazo_fwcrm_formSkin.placeholder);
            var labelEl = root.querySelector('.integrazo_fwcrm_form-skin-btn-label');
            labelEl.textContent = current.text;
            labelEl.classList.toggle('integrazo_fwcrm_form-skin-btn-placeholder', current.placeholder);
            root.classList.toggle('integrazo_fwcrm_form-skin-loading', !!selectEl.dataset.loading);
            var isDisabled = selectEl.disabled;
            root.classList.toggle('integrazo_fwcrm_form-skin-locked', isDisabled);
            root.querySelector('.integrazo_fwcrm_form-skin-btn').disabled = isDisabled;
            if (openSkin === root.__integrazo_fwcrm_formSkin) {
                renderPanel(root, selectEl, root.__integrazo_fwcrm_formSkin.searchInput);
            }
        }
    }

    /**
     * Existing validation code sets `.style.border` directly on a <select>
     * to flag a missing/invalid value - invisible once the select is
     * skinned (display:none). This mirrors that error state onto the
     * visible skin button instead, falling back to the element itself for
     * anything that isn't skinned (e.g. plain text inputs).
     */
    function setError(el, hasError) {
        if (!el) {
            return;
        }
        var root = skinRootOf(el);
        if (root && root.classList && root.classList.contains('integrazo_fwcrm_form-skin-combo')) {
            root.classList.toggle('integrazo_fwcrm_form-skin-error', !!hasError);
        } else {
            el.style.border = hasError ? '1px solid #ff00005e' : '';
        }
    }

    window.integrazo_fwcrm_form_skin_select = skinSelect;
    window.integrazo_fwcrm_form_skin_refresh = refresh;
    window.integrazo_fwcrm_form_skin_set_error = setError;
})(window, document);
