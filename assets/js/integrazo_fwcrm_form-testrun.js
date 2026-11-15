/**
 * Step 3 "Test run": lists what the mapping uses, lets the person type sample values and adds ONE real record to the selected
 * Freshsales module through the same mapping code a form submission uses (integrazo_fwcrm_form_handle_request, action_key "test_run").
 * The run is logged under the Logs "Test" status. The test starts right away (no confirm dialog).
 */
(function (window, document) {
    'use strict';

    const { __, _n, sprintf } = wp.i18n;

    var testRunBusy = false;

    function once(key, fn) {
        if (window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.once(key, fn);
        } else {
            fn();
        }
    }

    function elValue(id) {
        var el = document.getElementById(id);
        return el ? el.value : '';
    }

    function toast(type, message) {
        if (window.integrazo_fwcrm_form_alerts) {
            window.integrazo_fwcrm_form_alerts.show({ type: type, message: message });
        }
    }

    // The mapping as it is on screen (the same JSON shape the save sends). File attachments are left out: a file cannot be
    // typed in. `required` marks the locked mandatory rows.
    function collectMappingForTest() {
        var mapping = {};
        document.querySelectorAll('#integrazo_fwcrm_form-setup-fieldMapping-table tbody tr').forEach(function (row) {
            var formField = row.querySelector('.cf7-select');
            var deskField = row.querySelector('.product-fields-select');
            var customInput = row.querySelector('.integrazo_fwcrm_form-setup-fm-custom-input');
            if (!formField || !deskField || !deskField.value || deskField.value === 'attachment') {
                return;
            }
            var isCustom = formField.value === 'integrazo_fwcrm_form_custom_value';
            var deskOpt = deskField.options[deskField.selectedIndex];
            var formOpt = formField.options[formField.selectedIndex];
            var deskTd = deskField.closest('td');
            mapping[deskField.value] = {
                field_type: isCustom ? 'custom field' : 'form field',
                field_value: isCustom ? (customInput ? customInput.value.trim() : '') : formField.value,
                data_type: deskOpt ? (deskOpt.getAttribute('data-type') || '') : '',
                deskLabel: deskOpt ? deskOpt.textContent.trim() : deskField.value,
                formLabel: formOpt ? formOpt.textContent.trim() : formField.value,
                required: !!(deskTd && deskTd.getAttribute('data-ref') === 'mandatory')
            };
        });
        // Additional details: Tags (an attachment cannot be typed in, so it is left out).
        var addl = window.integrazo_fwcrm_form_addl ? window.integrazo_fwcrm_form_addl.collect() : {};
        Object.keys(addl).forEach(function (key) {
            var entry = addl[key];
            if (key === 'attachment' || !entry || typeof entry !== 'object') {
                return;
            }
            if (Array.isArray(entry)) { // Tags: a list of texts that may hold ${field}
                if (entry.length) {
                    mapping[key] = { field_type: 'custom field', field_value: entry.join(', '), tagList: entry.slice(), data_type: '', deskLabel: __('Tags', 'crm-integration-freshworks-any-form'), formLabel: '', required: false };
                }
                return;
            }
            var label = (typeof cf7Fields !== 'undefined' ? cf7Fields : []).filter(function (f) { return f[0] === entry.field_value; })[0];
            mapping[key] = {
                field_type: entry.field_type,
                field_value: entry.field_value,
                data_type: entry.data_type || '',
                deskLabel: key === 'tags' ? __('Tags', 'crm-integration-freshworks-any-form') : ((key === 'recent_note' || key === 'note') ? __('Note', 'crm-integration-freshworks-any-form') : key),
                formLabel: label ? label[1] : entry.field_value,
                required: false
            };
        });
        return mapping;
    }

    // One entry per mapped Freshsales field, in table order, so the popup lists everything that is mapped (not only form fields):
    //  - form  : a form field; the typed value is the submitted value for that field
    //  - fixed : a custom value with nothing to substitute; pre-filled, can be changed for the test
    //  - ph    : a ${field} inside a custom value; the typed value fills that token
    //  - auto  : a system value (date, UTM, IP ...) filled in automatically, shown read-only
    function testFieldList(mapping) {
        var list = [];
        function placeholders(text, deskLabel, required, ref) {
            var seen = {};
            String(text || '').replace(/\$\{([^}]+)\}/g, function (m, key) {
                if (!seen[key]) {
                    seen[key] = true;
                    list.push({
                        kind: 'ph', key: key, ref: ref, deskLabel: deskLabel, required: required,
                        /* translators: 1: placeholder name, 2: the text that contains it */
                        hint: sprintf(__('Fills ${%1$s} in: %2$s', 'crm-integration-freshworks-any-form'), key, text)
                    });
                }
                return m;
            });
        }
        Object.keys(mapping).forEach(function (deskKey) {
            var info = mapping[deskKey];
            if (info.field_type === 'custom field') {
                if (info.tagList && !/\$\{[^}]+\}/.test(info.field_value)) {
                    list.push({ kind: 'auto', deskLabel: info.deskLabel, required: false, hint: info.field_value });
                } else if (/\$\{[^}]+\}/.test(info.field_value)) {
                    placeholders(info.field_value, info.deskLabel, info.required, 'm:' + deskKey);
                } else {
                    list.push({ kind: 'fixed', deskKey: deskKey, deskLabel: info.deskLabel, required: info.required, orig: info.field_value, hint: __('Custom value', 'crm-integration-freshworks-any-form') });
                }
            } else if (String(info.field_value).indexOf('integrazo_fwcrm_form_') === 0) {
                /* translators: %s: name of the system field */
                list.push({ kind: 'auto', deskLabel: info.deskLabel, required: info.required, hint: sprintf(__('System field: %s', 'crm-integration-freshworks-any-form'), info.formLabel) });
            } else {
                /* translators: %s: name of the form field */
                list.push({ kind: 'form', deskKey: deskKey, key: info.field_value, deskLabel: info.deskLabel, required: info.required, hint: sprintf(__('Form field: %s', 'crm-integration-freshworks-any-form'), info.formLabel) });
            }
        });
        return list;
    }

    // The short note shown in the popup.
    function testRunWarning() {
        return __('A real record is created in your Freshsales account. Use test values and delete the record afterwards if needed.', 'crm-integration-freshworks-any-form');
    }

    function closeTestRun() {
        var overlay = document.getElementById('integrazo_fwcrm_form-testrun-modal');
        if (overlay && !testRunBusy) {
            overlay.remove();
        }
    }

    function openTestRun() {
        closeTestRun();
        var mapping = collectMappingForTest();
        var list = testFieldList(mapping);
        var deptSelect = document.getElementById('integrazo_fwcrm_form-setup-moduleName');
        var deptOpt = deptSelect ? deptSelect.options[deptSelect.selectedIndex] : null;
        var deptLabel = deptOpt ? deptOpt.textContent.trim() : '';

        var overlay = document.createElement('div');
        overlay.id = 'integrazo_fwcrm_form-testrun-modal';
        overlay.className = 'integrazo_fwcrm_form-conn-modal-overlay show';
        overlay.setAttribute('aria-hidden', 'false');

        var box = document.createElement('div');
        box.className = 'integrazo_fwcrm_form-conn-modal integrazo_fwcrm_form-testrun-box';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-labelledby', 'integrazo_fwcrm_form-testrun-title');

        var head = document.createElement('div');
        head.className = 'integrazo_fwcrm_form-conn-modal-head';
        var title = document.createElement('h3');
        title.id = 'integrazo_fwcrm_form-testrun-title';
        title.textContent = __('Test run', 'crm-integration-freshworks-any-form');
        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'integrazo_fwcrm_form-conn-modal-close';
        closeBtn.setAttribute('aria-label', __('Close', 'crm-integration-freshworks-any-form'));
        closeBtn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>';
        head.appendChild(title);
        head.appendChild(closeBtn);

        var body = document.createElement('div');
        body.className = 'integrazo_fwcrm_form-conn-modal-body integrazo_fwcrm_form-testrun-body';
        var intro = document.createElement('p');
        intro.className = 'integrazo_fwcrm_form-testrun-intro';
        intro.textContent = deptLabel
            /* translators: %s: the Freshsales module the record is added to */
            ? sprintf(__('Enter a sample value for each mapped field and run the test. The result is shown below (module: %s).', 'crm-integration-freshworks-any-form'), deptLabel)
            : __('Enter a sample value for each mapped field and run the test. The result is shown below.', 'crm-integration-freshworks-any-form');
        body.appendChild(intro);
        var warning = document.createElement('div');
        warning.className = 'integrazo_fwcrm_form-testrun-warning';
        warning.setAttribute('role', 'note');
        warning.textContent = testRunWarning();
        body.appendChild(warning);

        var inputs = [];
        var grid = document.createElement('div');
        grid.className = 'integrazo_fwcrm_form-testrun-grid';
        body.appendChild(grid);
        list.forEach(function (item, i) {
            var field = document.createElement('div');
            field.className = 'integrazo_fwcrm_form-conn-field';
            var label = document.createElement('label');
            label.className = 'integrazo_fwcrm_form-conn-label';
            label.setAttribute('for', 'integrazo_fwcrm_form-testrun-input-' + i);
            label.textContent = item.deskLabel;
            if (item.required) {
                var req = document.createElement('span');
                req.className = 'integrazo_fwcrm_form-testrun-req';
                req.textContent = __('Required', 'crm-integration-freshworks-any-form');
                label.appendChild(req);
            }
            var input = document.createElement('input');
            input.type = 'text';
            input.id = 'integrazo_fwcrm_form-testrun-input-' + i;
            input.className = 'integrazo_fwcrm_form-input integrazo_fwcrm_form-testrun-input';
            input.setAttribute('autocomplete', 'off');
            input.dataset.kind = item.kind;
            input.dataset.idx = String(i);
            if (item.kind === 'auto') {
                input.disabled = true;
                input.value = __('Filled in automatically', 'crm-integration-freshworks-any-form');
            } else {
                input.placeholder = item.kind === 'fixed' ? __('Enter value', 'crm-integration-freshworks-any-form') : __('Sample value', 'crm-integration-freshworks-any-form');
                inputs.push(input);
            }
            var hint = document.createElement('div');
            hint.className = 'integrazo_fwcrm_form-testrun-hint';
            hint.textContent = item.hint;
            field.appendChild(label);
            field.appendChild(input);
            field.appendChild(hint);
            grid.appendChild(field);
        });
        if (!list.length) {
            var none = document.createElement('p');
            none.className = 'integrazo_fwcrm_form-testrun-intro';
            none.textContent = __('Nothing is mapped yet.', 'crm-integration-freshworks-any-form');
            body.appendChild(none);
        }

        var result = document.createElement('div');
        result.className = 'integrazo_fwcrm_form-testrun-result';
        result.hidden = true;
        result.setAttribute('role', 'status');
        var resultText = document.createElement('div');
        resultText.className = 'integrazo_fwcrm_form-testrun-result-text';
        var detailToggle = document.createElement('button');
        detailToggle.type = 'button';
        detailToggle.className = 'integrazo_fwcrm_form-testrun-toggle';
        detailToggle.hidden = true;
        detailToggle.textContent = __('View full response', 'crm-integration-freshworks-any-form');
        var detailBox = document.createElement('pre');
        detailBox.className = 'integrazo_fwcrm_form-testrun-detail';
        detailBox.hidden = true;
        detailToggle.addEventListener('click', function () {
            detailBox.hidden = !detailBox.hidden;
            detailToggle.textContent = detailBox.hidden ? __('View full response', 'crm-integration-freshworks-any-form') : __('Hide full response', 'crm-integration-freshworks-any-form');
        });
        result.appendChild(resultText);
        result.appendChild(detailToggle);
        result.appendChild(detailBox);
        body.appendChild(result);

        var foot = document.createElement('div');
        foot.className = 'integrazo_fwcrm_form-conn-modal-foot';
        var cancelBtn = document.createElement('button');
        cancelBtn.type = 'button';
        cancelBtn.className = 'integrazo_fwcrm_form-btn-secondary';
        cancelBtn.textContent = __('Close', 'crm-integration-freshworks-any-form');
        var runBtn = document.createElement('button');
        runBtn.type = 'button';
        runBtn.className = 'integrazo_fwcrm_form-btn-primary';
        runBtn.textContent = __('Run test', 'crm-integration-freshworks-any-form');
        foot.appendChild(cancelBtn);
        foot.appendChild(runBtn);

        box.appendChild(head);
        box.appendChild(body);
        box.appendChild(foot);
        overlay.appendChild(box);
        document.body.appendChild(overlay);

        function setBusy(on) {
            testRunBusy = on;
            [runBtn, cancelBtn, closeBtn].forEach(function (b) { b.disabled = on; });
            inputs.forEach(function (i) { i.readOnly = on; });
            runBtn.classList.toggle('integrazo_fwcrm_form-loading', on);
            runBtn.setAttribute('aria-busy', on ? 'true' : 'false');
            runBtn.textContent = on ? __('Running…', 'crm-integration-freshworks-any-form') : __('Run test', 'crm-integration-freshworks-any-form');
        }

        function showResult(ok, text, detail) {
            result.hidden = false;
            result.className = 'integrazo_fwcrm_form-testrun-result ' + (ok ? 'is-ok' : 'is-error');
            resultText.textContent = text;
            detailBox.textContent = detail || '';
            detailBox.hidden = true;
            detailToggle.textContent = __('View full response', 'crm-integration-freshworks-any-form');
            detailToggle.hidden = !detail;
            if (result.scrollIntoView) {
                result.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
        }

        closeBtn.addEventListener('click', closeTestRun);
        cancelBtn.addEventListener('click', closeTestRun);
        overlay.addEventListener('mousedown', function (e) {
            if (e.target === overlay) {
                closeTestRun();
            }
        });
        overlay.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeTestRun();
            }
        });
        body.addEventListener('input', function (e) {
            if (e.target && e.target.classList) {
                e.target.classList.remove('is-invalid');
            }
        });

        runBtn.addEventListener('click', function () {
            if (testRunBusy) {
                return;
            }
            // Nothing is sent until the required fields are filled (and, when the mapping takes typed values at all, at least
            // one value is typed).
            var typed = inputs.filter(function (i) { return i.dataset.kind !== 'fixed'; });
            inputs.forEach(function (i) { i.classList.remove('is-invalid'); });
            var missing = [];
            inputs.forEach(function (i) {
                var item = list[parseInt(i.dataset.idx, 10)];
                var empty = i.value.trim() === '' && !(item.kind === 'fixed' && item.orig);
                if (item.required && empty) {
                    i.classList.add('is-invalid');
                    if (missing.indexOf(item.deskLabel) === -1) {
                        missing.push(item.deskLabel);
                    }
                }
            });
            var guardMsg = '';
            if (missing.length) {
                /* translators: %s: comma-separated list of field names */
                guardMsg = sprintf(_n('Please fill the required field: %s.', 'Please fill the required fields: %s.', missing.length, 'crm-integration-freshworks-any-form'), missing.join(', '));
            } else if (typed.length && !typed.some(function (i) { return i.value.trim() !== ''; })) {
                typed.forEach(function (i) { i.classList.add('is-invalid'); });
                guardMsg = __('Please fill in at least one test value before running the test.', 'crm-integration-freshworks-any-form');
            }
            if (guardMsg) {
                showResult(false, guardMsg);
                toast('failed', guardMsg);
                var firstBad = box.querySelector('.integrazo_fwcrm_form-testrun-input.is-invalid');
                if (firstBad) {
                    firstBad.focus();
                }
                return;
            }

            var send = function () {
            // Every input is independent, even when two rows use the same form field: each row is sent under its own alias
            // (tr_N) so values never mix. A blank custom value falls back to the saved one.
            var data = {};
            var fixed = {};
            var formAlias = {};
            var phByRef = {};
            inputs.forEach(function (i) {
                var item = list[parseInt(i.dataset.idx, 10)];
                var alias = 'tr_' + i.dataset.idx;
                if (item.kind === 'fixed') {
                    fixed[item.deskKey] = i.value.trim() || item.orig;
                } else if (item.kind === 'form') {
                    data[alias] = i.value;
                    formAlias[item.deskKey] = alias;
                } else {
                    data[alias] = i.value;
                    (phByRef[item.ref] = phByRef[item.ref] || []).push({ key: item.key, alias: alias });
                }
            });
            function rewrite(text, ref) {
                (phByRef[ref] || []).forEach(function (p) {
                    text = String(text).split('${' + p.key + '}').join('${' + p.alias + '}');
                });
                return text;
            }
            var sendMapping = {};
            Object.keys(mapping).forEach(function (k) {
                var info = mapping[k];
                var value = info.field_value;
                if (k in fixed) {
                    value = fixed[k];
                } else if (k in formAlias) {
                    value = formAlias[k];
                } else if (info.field_type === 'custom field') {
                    value = rewrite(value, 'm:' + k);
                }
                if (info.tagList) {
                    sendMapping[k] = info.tagList.map(function (t) { return rewrite(t, 'm:' + k); });
                    return;
                }
                sendMapping[k] = { field_type: info.field_type, field_value: value, data_type: info.data_type };
            });

            var form = new FormData();
            form.append('action', 'integrazo_fwcrm_form_handle_request');
            form.append('action_key', 'test_run');
            form.append('security', window.integrazo_fwcrm_form_field_mapping.field_mapping_nonce);
            form.append('account_id', elValue('integrazo_fwcrm_form-setup-accountName'));
            form.append('module_api_name', elValue('integrazo_fwcrm_form-setup-moduleName'));
            var checkedAction = document.querySelector('input[name="crm_action"]:checked');
            form.append('record_action', checkedAction ? checkedAction.value : 'add_ignore_existing');
            // From a saved integration: its id lets the server look at the saved values like a live submission does.
            if (typeof setupID !== 'undefined' && setupID) {
                form.append('setup_id', setupID);
            }
            form.append('field_mapping', JSON.stringify(sendMapping));
            form.append('test_data', JSON.stringify(data));

            result.hidden = true;
            setBusy(true);
            fetch(window.integrazo_fwcrm_form_field_mapping.ajax_url, { method: 'POST', body: form, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    setBusy(false);
                    if (res && res.success) {
                        var message = (res.data && res.data.message) || __('Test record added to Freshsales.', 'crm-integration-freshworks-any-form');
                        showResult(true, message, res.data && res.data.detail);
                        toast('success', message);
                    } else {
                        var err = (res && res.data && (res.data.error || res.data.message)) || __('The test failed.', 'crm-integration-freshworks-any-form');
                        showResult(false, err, res && res.data && res.data.detail);
                        toast('failed', err);
                    }
                })
                .catch(function () {
                    setBusy(false);
                    var err = __('A network error occurred. Please check your connection or try again later.', 'crm-integration-freshworks-any-form');
                    showResult(false, err);
                    toast('failed', err);
                });
            };
            send(); // no confirmation: the test starts right away
        });

        window.setTimeout(function () {
            var first = box.querySelector('.integrazo_fwcrm_form-testrun-input') || runBtn;
            first.focus();
        }, 0);
    }

    // Bind-once, delegated: the button lives inside the view.
    function initTestRun() {
        once('testrun.open', function () {
            document.addEventListener('click', function (e) {
                var btn = e.target.closest ? e.target.closest('#integrazo_fwcrm_form-setup-test-btn') : null;
                if (btn && !btn.disabled) {
                    openTestRun();
                }
            });
        });
    }

    if (window.integrazo_fwcrm_form_views) {
        window.integrazo_fwcrm_form_views.register('testrun', initTestRun);
    }
    document.addEventListener('DOMContentLoaded', initTestRun);
    if (document.readyState !== 'loading') {
        initTestRun();
    }
})(window, document);
