/**
 * Step 2 "Additional details": Note, Tags and Attachment (all premium). They are saved into the same
 * field_mapping keys the field-mapping rows write:
 *   attachment  an array of form field keys (one dropdown per file field, "+" / "-")
 *   recent_note { field_type: 'custom field', field_value: text with ${field}, data_type }
 *   tags        [text, ...] (an older save may hold { field_type, field_value, data_type })
 * A saved value that is not changed is handed back exactly as it was saved, so saving an old integration without a
 * change writes the same field_mapping again. setup-fm.js, integrazo_fwcrm_form-wizard.js and integrazo_fwcrm_form-testrun.js use
 * window.integrazo_fwcrm_form_addl.
 */
(function (window, document) {
    'use strict';

    const { __ } = wp.i18n;

    var PLUS_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"></path><path d="M12 5v14"></path></svg>';
    var MINUS_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"></path></svg>';
    var CHEVRON_SVG = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"></path></svg>';
    var CHECK_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg>';

    var attachRows = [''];   // one form field key per dropdown row ('' = nothing picked yet)
    var saved = {};          // the saved values of the integration being edited (given back untouched when not changed)

    function isPro() {
        var cfg = window.integrazo_fwcrm_form_wizard || {};
        return !!cfg.is_pro;
    }

    // The form's own fields (not the system fields) as {key, label, type}.
    function getFields() {
        if (typeof cf7Fields === 'undefined' || !Array.isArray(cf7Fields)) {
            return [];
        }
        return cf7Fields
            .filter(function (f) { return f[3] !== 'custom' && String(f[0]).indexOf('integrazo_fwcrm_form_') !== 0; })
            .map(function (f) { return { key: String(f[0]), label: f[1], type: f[2] || '' }; });
    }

    // File-upload fields, whatever the form builder calls them (file, fileupload, file-upload, input_file, upload...).
    function getFileFields() {
        return getFields().filter(function (f) { return /file|upload|post_image/i.test(String(f && f.type ? f.type : '')); });
    }

    function deskField(key) {
        if (typeof productFields === 'undefined' || !Array.isArray(productFields)) {
            return null;
        }
        for (var i = 0; i < productFields.length; i++) {
            if (productFields[i][0] === key) {
                return productFields[i];
            }
        }
        return null;
    }

    function labelOfKey(key) {
        var found = getFields().find(function (f) { return f.key === key; });
        return found ? found.label : key + ' - ' + __('field no longer in form', 'crm-integration-freshworks-any-form');
    }

    function changed() {
        document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-mapping-changed'));
    }

    // ---- the section's switch ------------------------------------------------------------------------------------------
    function toggleEl() { return document.getElementById('integrazo_fwcrm_form-setup-addl-toggle'); }
    function bodyEl() { return document.getElementById('integrazo_fwcrm_form-setup-addl-body'); }

    function isOn() {
        var t = toggleEl();
        return !!(t && t.checked);
    }

    function setOpen(open) {
        var t = toggleEl();
        var b = bodyEl();
        if (!t || !b) {
            return;
        }
        t.checked = !!open;
        b.classList.toggle('integrazo_fwcrm_form-hidden', !open);
    }

    function bindToggle() {
        var t = toggleEl();
        var b = bodyEl();
        if (!t || !b || (window.integrazo_fwcrm_form_views && !window.integrazo_fwcrm_form_views.fresh(t, 'wizard-addl-toggle'))) {
            return;
        }
        t.addEventListener('change', function () {
            b.classList.toggle('integrazo_fwcrm_form-hidden', !t.checked);
            changed();
        });
    }

    // ---- Attachment rows -----------------------------------------------------------------------------------------------
    function attachRoot() { return document.getElementById('integrazo_fwcrm_form-setup-attach-combo'); }

    function closeAttachPanels() {
        var root = attachRoot();
        if (!root) {
            return;
        }
        root.querySelectorAll('.integrazo_fwcrm_form-skin-panel').forEach(function (p) { p.hidden = true; });
        root.querySelectorAll('.integrazo_fwcrm_form-multi-combo').forEach(function (c) { c.classList.remove('integrazo_fwcrm_form-skin-open'); });
    }

    function chosenAttachKeys() {
        return attachRows.filter(function (key) { return key !== ''; });
    }

    function renderAttach() {
        var root = attachRoot();
        if (!root) {
            return;
        }
        var pro = isPro();
        var fileFields = getFileFields();
        var placeholder = root.dataset.placeholder || __('Select a file upload field', 'crm-integration-freshworks-any-form');
        if (attachRows.length === 0) {
            attachRows = [''];
        }
        root.innerHTML = '';

        attachRows.forEach(function (rowKey, index) {
            var isLast = index === attachRows.length - 1;
            var row = document.createElement('div');
            row.className = 'integrazo_fwcrm_form-attach-row';

            var combo = document.createElement('div');
            combo.className = 'integrazo_fwcrm_form-multi-combo integrazo_fwcrm_form-attach-combo';
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'integrazo_fwcrm_form-skin-btn';
            btn.disabled = !pro;
            var label = document.createElement('span');
            label.className = 'integrazo_fwcrm_form-skin-btn-label';
            if (rowKey !== '') {
                label.textContent = labelOfKey(rowKey);
            } else {
                label.textContent = placeholder;
                label.classList.add('integrazo_fwcrm_form-skin-btn-placeholder');
            }
            btn.appendChild(label);
            var chevron = document.createElement('span');
            chevron.className = 'integrazo_fwcrm_form-skin-chevron';
            chevron.innerHTML = CHEVRON_SVG;
            btn.appendChild(chevron);
            combo.appendChild(btn);

            var panel = document.createElement('div');
            panel.className = 'integrazo_fwcrm_form-skin-panel';
            panel.hidden = true;
            var list = document.createElement('div');
            list.className = 'integrazo_fwcrm_form-skin-list';
            if (fileFields.length === 0) {
                var empty = document.createElement('div');
                empty.className = 'integrazo_fwcrm_form-skin-empty';
                empty.textContent = getFields().length === 0 ? __('No form fields available.', 'crm-integration-freshworks-any-form') : __('This form has no file upload fields.', 'crm-integration-freshworks-any-form');
                list.appendChild(empty);
            } else {
                fileFields.forEach(function (field) {
                    var takenElsewhere = attachRows.indexOf(field.key) !== -1 && rowKey !== field.key;
                    var opt = document.createElement('button');
                    opt.type = 'button';
                    opt.className = 'integrazo_fwcrm_form-skin-option';
                    if (rowKey === field.key) {
                        opt.classList.add('is-selected');
                    }
                    if (takenElsewhere) {
                        opt.classList.add('is-disabled');
                        opt.disabled = true;
                        opt.title = __('Already mapped', 'crm-integration-freshworks-any-form');
                    }
                    var textWrap = document.createElement('span');
                    textWrap.className = 'integrazo_fwcrm_form-skin-option-text';
                    var labelEl = document.createElement('span');
                    labelEl.className = 'integrazo_fwcrm_form-skin-option-label';
                    labelEl.textContent = field.label;
                    textWrap.appendChild(labelEl);
                    opt.appendChild(textWrap);
                    if (rowKey === field.key) {
                        var check = document.createElement('span');
                        check.className = 'integrazo_fwcrm_form-skin-option-check';
                        check.innerHTML = CHECK_SVG;
                        opt.appendChild(check);
                    }
                    opt.addEventListener('click', function (e) {
                        e.stopPropagation();
                        if (takenElsewhere) {
                            return;
                        }
                        attachRows[index] = field.key;
                        renderAttach();
                        changed();
                    });
                    list.appendChild(opt);
                });
            }
            panel.appendChild(list);
            combo.appendChild(panel);
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var wasOpen = !panel.hidden;
                closeAttachPanels();
                if (!wasOpen) {
                    panel.hidden = false;
                    combo.classList.add('integrazo_fwcrm_form-skin-open');
                }
            });
            row.appendChild(combo);

            // "-" removes the row (or clears it when it is the only one). It also works on a Free site, so a saved
            // value can always be taken away.
            var minus = document.createElement('button');
            minus.type = 'button';
            minus.className = 'integrazo_fwcrm_form-attach-btn integrazo_fwcrm_form-attach-btn-minus integrazo_fwcrm_form-addl-remove';
            minus.title = __('Remove', 'crm-integration-freshworks-any-form');
            minus.setAttribute('aria-label', __('Remove this attachment field', 'crm-integration-freshworks-any-form'));
            minus.innerHTML = MINUS_SVG;
            minus.disabled = attachRows.length === 1 && rowKey === '';
            minus.addEventListener('click', function (e) {
                e.stopPropagation();
                if (attachRows.length > 1) {
                    attachRows.splice(index, 1);
                } else {
                    attachRows[0] = '';
                }
                renderAttach();
                changed();
            });
            row.appendChild(minus);

            // "+" only on the last row, once it is filled and another file field is left
            var plus = document.createElement('button');
            plus.type = 'button';
            plus.className = 'integrazo_fwcrm_form-attach-btn integrazo_fwcrm_form-attach-btn-plus';
            plus.setAttribute('aria-label', __('Add another attachment field', 'crm-integration-freshworks-any-form'));
            plus.innerHTML = PLUS_SVG;
            var canAdd = pro && isLast && rowKey !== '' && attachRows.length < fileFields.length;
            plus.disabled = !canAdd;
            plus.title = canAdd ? __('Add another file field', 'crm-integration-freshworks-any-form')
                : (rowKey === '' ? __('Pick a field first', 'crm-integration-freshworks-any-form') : __('No more file fields to add', 'crm-integration-freshworks-any-form'));
            plus.addEventListener('click', function (e) {
                e.stopPropagation();
                if (plus.disabled) {
                    return;
                }
                attachRows.push('');
                renderAttach();
                var rows = root.querySelectorAll('.integrazo_fwcrm_form-attach-row');
                var lastBtn = rows[rows.length - 1].querySelector('.integrazo_fwcrm_form-skin-btn');
                if (lastBtn) {
                    lastBtn.focus();
                }
                changed();
            });
            if (isLast) {
                row.appendChild(plus);
            }
            root.appendChild(row);
        });
    }

    // ---- Note and Tags (same concept as the Zoho plugin) ----------------------------------------------------------------
    // Note: a text box; "{} Insert form field" puts ${field} into it. Saved as recent_note { field_type: 'custom field',
    // field_value: text }. Tags: one text row per tag ("+" / "-", "{}" inserts a form field). Saved as tags: [text, ...].
    // A value saved in the older form (a form field / fixed value picked in a dropdown) is shown as text and handed back
    // untouched while it is not changed.
    var tagRows = [''];

    function noteEl() { return document.getElementById('integrazo_fwcrm_form-setup-note'); }
    function tagRoot() { return document.getElementById('integrazo_fwcrm_form-setup-tags-rows'); }

    // The text a saved entry stands for.
    function entryText(entry) {
        if (!entry || typeof entry !== 'object') {
            return '';
        }
        var v = String(entry.field_value || '');
        return entry.field_type === 'custom field' ? v : (v ? '${' + v + '}' : '');
    }

    function readNote() {
        var el = noteEl();
        var text = el ? el.value.trim() : '';
        if (!text) {
            return null;
        }
        // A note saved the old way (recent_note field) is handed back untouched while its text is not changed.
        var legacy = saved.recent_note;
        if (legacy && typeof legacy === 'object' && entryText(legacy) === text) {
            return { key: 'recent_note', value: legacy };
        }
        var current = saved.note;
        if (current && typeof current === 'object' && entryText(current) === text) {
            return { key: 'note', value: current };
        }
        // New notes are saved as "note" and sent through the Freshsales Notes API.
        return { key: 'note', value: { field_type: 'custom field', field_value: text, data_type: '' } };
    }

    function chosenTags() {
        var seen = {};
        return tagRows.map(function (t) { return String(t).trim(); }).filter(function (t) {
            if (!t || seen[t]) {
                return false;
            }
            seen[t] = true;
            return true;
        });
    }

    function readTags() {
        var list = chosenTags();
        if (!list.length) {
            return null;
        }
        var before = saved.tags;
        if (Array.isArray(before) && JSON.stringify(before.map(String)) === JSON.stringify(list)) {
            return before;
        }
        if (before && !Array.isArray(before) && typeof before === 'object' && list.length === 1 && entryText(before) === list[0]) {
            return before;
        }
        return list;
    }

    function renderTags() {
        var root = tagRoot();
        if (!root) {
            return;
        }
        var pro = isPro();
        if (tagRows.length === 0) {
            tagRows = [''];
        }
        var placeholder = root.dataset.placeholder || __('Type a tag', 'crm-integration-freshworks-any-form');
        root.innerHTML = '';
        tagRows.forEach(function (value, index) {
            var isLast = index === tagRows.length - 1;
            var row = document.createElement('div');
            row.className = 'integrazo_fwcrm_form-attach-row integrazo_fwcrm_form-tag-row';

            var input = document.createElement('input');
            input.type = 'text';
            input.className = 'integrazo_fwcrm_form-input integrazo_fwcrm_form-tag-row-input';
            input.placeholder = placeholder;
            input.value = value;
            input.disabled = !pro;
            input.setAttribute('autocomplete', 'off');
            input.id = 'integrazo_fwcrm_form-setup-tag-input-' + index;
            row.appendChild(input);

            var insertBtn = document.createElement('button');
            insertBtn.type = 'button';
            insertBtn.className = 'integrazo_fwcrm_form-insert-field-btn integrazo_fwcrm_form-tag-insert-btn';
            insertBtn.dataset.target = input.id;
            insertBtn.disabled = !pro;
            insertBtn.title = __('Insert form field', 'crm-integration-freshworks-any-form');
            insertBtn.setAttribute('aria-label', __('Insert form field', 'crm-integration-freshworks-any-form'));
            insertBtn.textContent = '{}';
            row.appendChild(insertBtn);

            // "-" works on a Free site too, so a saved tag can always be taken away.
            var minus = document.createElement('button');
            minus.type = 'button';
            minus.className = 'integrazo_fwcrm_form-attach-btn integrazo_fwcrm_form-attach-btn-minus integrazo_fwcrm_form-addl-remove';
            minus.title = __('Remove', 'crm-integration-freshworks-any-form');
            minus.setAttribute('aria-label', __('Remove this tag', 'crm-integration-freshworks-any-form'));
            minus.innerHTML = MINUS_SVG;
            minus.disabled = tagRows.length === 1 && value === '';
            minus.addEventListener('click', function () {
                if (tagRows.length > 1) {
                    tagRows.splice(index, 1);
                } else {
                    tagRows[0] = '';
                }
                renderTags();
                changed();
            });
            row.appendChild(minus);

            var plus = document.createElement('button');
            plus.type = 'button';
            plus.className = 'integrazo_fwcrm_form-attach-btn integrazo_fwcrm_form-attach-btn-plus';
            plus.setAttribute('aria-label', __('Add another tag', 'crm-integration-freshworks-any-form'));
            plus.innerHTML = PLUS_SVG;
            var syncPlus = function () {
                if (!isLast) {
                    plus.disabled = true;
                    plus.title = __('Add a tag from the last row', 'crm-integration-freshworks-any-form');
                    return;
                }
                var canAdd = pro && input.value.trim() !== '';
                plus.disabled = !canAdd;
                plus.title = canAdd ? __('Add another tag', 'crm-integration-freshworks-any-form') : __('Type a tag first', 'crm-integration-freshworks-any-form');
            };
            syncPlus();
            plus.addEventListener('click', function () {
                if (plus.disabled) {
                    return;
                }
                tagRows.push('');
                renderTags();
                var inputs = root.querySelectorAll('.integrazo_fwcrm_form-tag-row-input');
                if (inputs.length) {
                    inputs[inputs.length - 1].focus();
                }
                changed();
            });
            row.appendChild(plus);
            input.addEventListener('input', function () {
                tagRows[index] = input.value;
                syncPlus();
                minus.disabled = tagRows.length === 1 && input.value === '';
                changed();
            });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    if (!plus.disabled) {
                        plus.click();
                    }
                }
            });
            root.appendChild(row);
        });
    }

    function renderNote() {
        var el = noteEl();
        if (!el) {
            return;
        }
        var pro = isPro();
        var has = el.value.trim() !== '';
        el.disabled = !pro && !has;   // a Free site sees what it had, and can clear it
        var btn = document.querySelector('.integrazo_fwcrm_form-insert-field-btn[data-target="integrazo_fwcrm_form-setup-note"]');
        if (btn) {
            btn.disabled = !pro;
        }
        var wrap = el.closest('.integrazo_fwcrm_form-addl-row');
        if (wrap) {
            wrap.hidden = false; // always shown, so people know the Note box exists
        }
    }

    function bindNote() {
        var el = noteEl();
        if (!el || (window.integrazo_fwcrm_form_views && !window.integrazo_fwcrm_form_views.fresh(el, 'wizard-note'))) {
            return;
        }
        el.addEventListener('input', changed);
    }

    // ---- "{} Insert form field": one floating, searchable list; inserts ${field_key} at the cursor of the target box ----------
    var SEARCH_SVG = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.3-4.3"></path></svg>';
    var insertState = { panel: null, btn: null };

    function closeInsertMenus() {
        if (insertState.panel) {
            insertState.panel.remove();
        }
        if (insertState.btn) {
            insertState.btn.classList.remove('integrazo_fwcrm_form-insert-field-btn-open');
        }
        insertState.panel = null;
        insertState.btn = null;
    }

    function insertAtCursor(el, text) {
        if (typeof el.selectionStart === 'number') {
            var start = el.selectionStart;
            var end = el.selectionEnd;
            el.value = el.value.slice(0, start) + text + el.value.slice(end);
            el.selectionStart = el.selectionEnd = start + text.length;
        } else {
            el.value += text;
        }
        el.focus();
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function positionInsertPanel(panel, btn) {
        var rect = btn.getBoundingClientRect();
        var width = Math.min(300, window.innerWidth - 16);
        panel.style.width = width + 'px';
        panel.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)) + 'px';
        var height = panel.offsetHeight;
        var below = window.innerHeight - rect.bottom - 8;
        if (below >= Math.min(height, 260) || rect.top < height) {
            panel.style.bottom = 'auto';
            panel.style.top = Math.max(8, rect.bottom + 6) + 'px';
        } else {
            panel.style.top = 'auto';
            panel.style.bottom = Math.max(8, window.innerHeight - rect.top + 6) + 'px';
        }
    }

    function openInsertPanel(btn) {
        var target = btn.dataset.target ? document.getElementById(btn.dataset.target) : null;
        if (!target) {
            var wrap = btn.closest('.integrazo_fwcrm_form-setup-fm-custom-wrap');
            target = wrap ? wrap.querySelector('textarea') : null;
        }
        // File uploads are attached, not typed into a note or a tag.
        var fields = getFields().filter(function (f) { return !/file|upload|post_image/i.test(String(f.type || '')); });

        var panel = document.createElement('div');
        panel.className = 'integrazo_fwcrm_form-skin-panel integrazo_fwcrm_form-insert-panel';
        var searchWrap = document.createElement('div');
        searchWrap.className = 'integrazo_fwcrm_form-skin-search-wrap';
        var icon = document.createElement('span');
        icon.className = 'integrazo_fwcrm_form-skin-search-icon';
        icon.innerHTML = SEARCH_SVG;
        var search = document.createElement('input');
        search.type = 'text';
        search.className = 'integrazo_fwcrm_form-skin-search';
        search.placeholder = __('Search form fields…', 'crm-integration-freshworks-any-form');
        search.setAttribute('autocomplete', 'off');
        searchWrap.appendChild(icon);
        searchWrap.appendChild(search);
        var list = document.createElement('div');
        list.className = 'integrazo_fwcrm_form-skin-list';

        function renderList(query) {
            var q = (query || '').trim().toLowerCase();
            list.innerHTML = '';
            var shown = fields.filter(function (f) {
                return !q || String(f.label).toLowerCase().indexOf(q) !== -1 || String(f.key).toLowerCase().indexOf(q) !== -1;
            });
            if (!shown.length) {
                var empty = document.createElement('div');
                empty.className = 'integrazo_fwcrm_form-skin-empty';
                empty.textContent = fields.length === 0 ? __('No form fields available.', 'crm-integration-freshworks-any-form') : __('No matching fields.', 'crm-integration-freshworks-any-form');
                list.appendChild(empty);
                return;
            }
            shown.forEach(function (field) {
                var item = document.createElement('button');
                item.type = 'button';
                item.className = 'integrazo_fwcrm_form-skin-option';
                var textWrap = document.createElement('span');
                textWrap.className = 'integrazo_fwcrm_form-skin-option-text';
                var labelEl = document.createElement('span');
                labelEl.className = 'integrazo_fwcrm_form-skin-option-label';
                labelEl.textContent = field.label;
                textWrap.appendChild(labelEl);
                item.appendChild(textWrap);
                item.addEventListener('mousedown', function (e) { e.preventDefault(); }); // keep the cursor in the box
                item.addEventListener('click', function () {
                    if (target) {
                        insertAtCursor(target, '${' + field.key + '}');
                    }
                    closeInsertMenus();
                });
                list.appendChild(item);
            });
        }
        search.addEventListener('input', function () { renderList(search.value); });
        search.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                var first = list.querySelector('.integrazo_fwcrm_form-skin-option');
                if (first) {
                    first.click();
                }
            }
        });
        panel.appendChild(searchWrap);
        panel.appendChild(list);
        renderList('');
        (document.querySelector('.integrazo_fwcrm_form-app') || document.body).appendChild(panel);
        insertState.panel = panel;
        insertState.btn = btn;
        btn.classList.add('integrazo_fwcrm_form-insert-field-btn-open');
        positionInsertPanel(panel, btn);
        window.setTimeout(function () { search.focus(); }, 0);
    }

    function bindInsertButtons() {
        document.addEventListener('click', function (e) {
            var btn = e.target.closest ? e.target.closest('.integrazo_fwcrm_form-insert-field-btn') : null;
            if (!btn) {
                if (!e.target.closest || !e.target.closest('.integrazo_fwcrm_form-insert-panel')) {
                    closeInsertMenus();
                }
                return;
            }
            e.preventDefault();
            if (btn.disabled) {
                return;
            }
            var wasOpen = insertState.btn === btn;
            closeInsertMenus();
            if (!wasOpen) {
                openInsertPanel(btn);
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeInsertMenus();
            }
        });
        window.addEventListener('resize', closeInsertMenus);
        window.addEventListener('scroll', function (e) {
            if (insertState.panel && !(e.target && e.target.nodeType === 1 && insertState.panel.contains(e.target))) {
                closeInsertMenus();
            }
        }, true);
    }

    // ---- API for the other wizard scripts ------------------------------------------------------------------------------
    function build() {
        bindToggle();
        bindNote();
        renderAttach();
        renderTags();
        renderNote();
        lockState();
    }

    function lockState() {
        var pro = isPro();
        document.querySelectorAll('#integrazo_fwcrm_form-setup-addl-details .integrazo_fwcrm_form-addl-col').forEach(function (c) {
            c.classList.toggle('integrazo_fwcrm_form-addl-col-locked', !pro);
        });
    }

    // A freshly swapped-in view starts clean once; whoever fills the section first takes that turn, so a later init cannot wipe it.
    function consumeFresh() {
        var root = attachRoot();
        if (root && window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.fresh(root, 'wizard-attach');
        }
    }

    function reset() {
        consumeFresh();
        saved = {};
        attachRows = [''];
        tagRows = [''];
        if (noteEl()) {
            noteEl().value = '';
        }
        setOpen(false); // a new integration starts with the section switched off
        build();
    }

    // Edit: puts what the integration saved on the screen. Returns true when something was saved (the section opens).
    // True when a saved entry ({ field_type, field_value, data_type }) holds a real value: an empty one is not "in use".
    function entryHasValue(entry) {
        return !!entry && typeof entry === 'object' && String(entry.field_value == null ? '' : entry.field_value).trim() !== '';
    }

    // True when a saved list (attachment keys, tags) holds at least one non-empty item.
    function listHasValue(list) {
        return Array.isArray(list) && list.some(function (item) { return String(item == null ? '' : item).trim() !== ''; });
    }

    function load(mapping) {
        consumeFresh();
        saved = {};
        attachRows = [''];
        var any = false;
        mapping = mapping || {};
        if (Array.isArray(mapping.attachment) && mapping.attachment.length) {
            attachRows = mapping.attachment.map(String);
            saved.attachment = mapping.attachment.slice();
            if (listHasValue(mapping.attachment)) {
                any = true;
            }
        }
        tagRows = [''];
        var noteKey = (mapping.note && typeof mapping.note === 'object') ? 'note' : ((mapping.recent_note && typeof mapping.recent_note === 'object') ? 'recent_note' : '');
        if (noteKey) {
            saved[noteKey] = mapping[noteKey];
            if (noteEl()) {
                noteEl().value = entryText(mapping[noteKey]);
            }
            if (entryHasValue(mapping[noteKey])) {
                any = true;
            }
        } else if (noteEl()) {
            noteEl().value = '';
        }
        if (Array.isArray(mapping.tags) && mapping.tags.length) {
            saved.tags = mapping.tags.slice();
            tagRows = mapping.tags.map(String);
            if (listHasValue(mapping.tags)) {
                any = true;
            }
        } else if (mapping.tags && typeof mapping.tags === 'object' && !Array.isArray(mapping.tags)) {
            saved.tags = mapping.tags;
            if (entryText(mapping.tags)) {
                tagRows = [entryText(mapping.tags)];
            }
            if (entryHasValue(mapping.tags)) {
                any = true;
            }
        }
        build();
        setOpen(any); // opens by itself only when the integration saved Tags or Attachments
        return any;
    }

    // What the section writes into field_mapping: { attachment, status, channel }; a key is left out when it has no
    // value, or when the section's switch is off.
    function collect() {
        var out = {};
        if (!isOn()) {
            return out;
        }
        // Same order as the mapping rows used to give for a new integration: Status, Channel, then Attachment.
        var note = readNote();
        if (note) {
            out[note.key] = note.value;
        }
        var tags = readTags();
        if (tags) {
            out.tags = tags;
        }
        var keys = chosenAttachKeys();
        if (keys.length) {
            var before = saved.attachment;
            out.attachment = (Array.isArray(before) && JSON.stringify(before.map(String)) === JSON.stringify(keys)) ? before : keys;
        }
        return out;
    }

    // Note and Tags are plain text: nothing in the section can be incomplete.
    function incomplete() {
        return false;
    }

    // Premium values still in use on a Free site (they block Save until removed).
    function proInUse() {
        if (isPro() || !isOn()) {
            return [];
        }
        var names = [];
        var keys = chosenAttachKeys();
        if (keys.length) {
            names.push(__('Attachment', 'crm-integration-freshworks-any-form'));
        }
        var note = readNote();
        if (note) {
            names.push(__('Note', 'crm-integration-freshworks-any-form'));
        }
        var tags = readTags();
        if (tags) {
            names.push(__('Tags', 'crm-integration-freshworks-any-form'));
        }
        return names;
    }

    // A string of what is in the section, for the "unsaved changes" check.
    function signature() {
        var c = collect();
        return (isOn() ? '1' : '0') + JSON.stringify(c);
    }

    window.integrazo_fwcrm_form_addl = {
        build: build,
        reset: reset,
        load: load,
        collect: collect,
        incomplete: incomplete,
        proInUse: proInUse,
        signature: signature,
        isOn: isOn
    };

    function init() {
        bindToggle();
        bindNote();
        if (window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.once('wizard-extra.insertField', bindInsertButtons);
        } else if (!window.integrazo_fwcrm_form_insertBound) {
            window.integrazo_fwcrm_form_insertBound = true;
            bindInsertButtons();
        }
        var root = attachRoot();
        if (!root) {
            return;
        }
        if (window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.once('wizard-extra.attachOutside', function () {
                document.addEventListener('click', function (e) {
                    var current = attachRoot();
                    if (current && !current.contains(e.target)) {
                        closeAttachPanels();
                    }
                });
            });
            if (!window.integrazo_fwcrm_form_views.fresh(root, 'wizard-attach')) {
                return;
            }
        }
        attachRows = [''];
        tagRows = [''];
        saved = {};
        renderAttach();
        renderTags();
        renderNote();
    }

    if (window.integrazo_fwcrm_form_views) {
        window.integrazo_fwcrm_form_views.register('wizard_extra', init);
    }
    document.addEventListener('DOMContentLoaded', init);
})(window, document);
