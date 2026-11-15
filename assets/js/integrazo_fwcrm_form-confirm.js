/**
 * Shared custom confirm dialog (replaces window.confirm() everywhere in
 * this plugin's admin UI, matching the design's "Confirm" modal: warning
 * icon, title, body, Cancel + a confirm button). Markup is rendered once in
 * admin.php (#integrazo_fwcrm_form-confirm-overlay); this file just drives it.
 *
 * Usage: window.integrazo_fwcrm_form_confirm({ title, body, okLabel, onConfirm, danger, input }).
 * `onConfirm(value)` only runs if the user confirms; cancelling does nothing
 * (unless `onCancel()` is given: it runs when the user cancels - Cancel button,
 * click outside the box, or Escape - but not when another dialog replaces this one).
 * `danger` (default true) picks the confirm button/icon color — pass false
 * for a neutral action like Rename. `input` ({ value, placeholder }) adds a
 * text field to the dialog (used by Rename); `onConfirm` then receives the
 * entered, trimmed value and confirming is blocked while it's empty.
 * `busyLabel` ("Saving...") turns on async mode: after the confirm click the dialog stays
 * open, both buttons are disabled and the confirm button shows a spinner and the label,
 * until the caller calls the `done()` function it receives as the last argument of
 * `onConfirm`; the dialog then closes.
 */
(function (window, document) {
    'use strict';

    const { __ } = wp.i18n;

    // Closes the dialog that is currently open (if any), so opening a new one
    // never leaves the previous one's listeners attached to the shared buttons.
    var closeActive = null;

    function confirmDialog(options) {
        options = options || {};
        if (closeActive) {
            closeActive();
        }
        var overlay = document.getElementById('integrazo_fwcrm_form-confirm-overlay');
        if (!overlay) {
            // The shared markup (printed in the footer of the plugin page) is missing: nothing is confirmed, so nothing is done.
            if (typeof options.onCancel === 'function') {
                options.onCancel();
            }
            return;
        }

        var titleEl = document.getElementById('integrazo_fwcrm_form-confirm-title');
        var bodyEl = document.getElementById('integrazo_fwcrm_form-confirm-body');
        var iconEl = overlay.querySelector('.integrazo_fwcrm_form-confirm-icon');
        var inputEl = document.getElementById('integrazo_fwcrm_form-confirm-input');
        var okBtn = document.getElementById('integrazo_fwcrm_form-confirm-ok');
        var cancelBtn = document.getElementById('integrazo_fwcrm_form-confirm-cancel');
        var isDanger = options.danger !== false;

        titleEl.textContent = options.title || '';
        bodyEl.textContent = options.body || '';
        okBtn.textContent = options.okLabel || __('Confirm', 'crm-integration-freshworks-any-form');

        iconEl.classList.toggle('integrazo_fwcrm_form-confirm-icon-neutral', !isDanger);
        okBtn.classList.toggle('integrazo_fwcrm_form-btn-danger', isDanger);
        okBtn.classList.toggle('integrazo_fwcrm_form-btn-primary', !isDanger);

        if (options.input) {
            inputEl.hidden = false;
            inputEl.value = options.input.value || '';
            inputEl.placeholder = options.input.placeholder || '';
        } else {
            inputEl.hidden = true;
            inputEl.value = '';
        }

        var busy = false;

        function setBusy(on) {
            busy = on;
            okBtn.disabled = on;
            cancelBtn.disabled = on;
            inputEl.readOnly = on;
            okBtn.classList.toggle('integrazo_fwcrm_form-loading', on);
            okBtn.setAttribute('aria-busy', on ? 'true' : 'false');
            if (on) {
                okBtn.dataset.label = okBtn.textContent;
                okBtn.textContent = options.busyLabel;
            } else if (okBtn.dataset.label) {
                okBtn.textContent = okBtn.dataset.label;
            }
        }

        // Runs onConfirm. In async mode the dialog stays open (busy) until done() is called.
        function run(value) {
            if (typeof options.onConfirm !== 'function') {
                close();
                return;
            }
            if (!options.busyLabel) {
                close();
                options.onConfirm(value);
                return;
            }
            setBusy(true);
            var finished = false;
            options.onConfirm(value, function () {
                if (finished) {
                    return;
                }
                finished = true;
                setBusy(false);
                close();
            });
        }

        function close() {
            closeActive = null;
            overlay.classList.remove('show');
            okBtn.removeEventListener('click', onOk);
            cancelBtn.removeEventListener('click', onCancel);
            overlay.removeEventListener('click', onOverlayClick);
            document.removeEventListener('keydown', onKeydown);
            inputEl.removeEventListener('keydown', onInputKeydown);
        }

        function onOk() {
            if (busy) {
                return;
            }
            if (options.input) {
                var value = inputEl.value.trim();
                if (!value) {
                    inputEl.focus();
                    return;
                }
                run(value);
                return;
            }
            run();
        }

        function cancelByUser() {
            if (busy) {
                return; // a save is running: wait for it
            }
            close();
            if (typeof options.onCancel === 'function') {
                options.onCancel();
            }
        }

        function onCancel() {
            cancelByUser();
        }

        function onOverlayClick(e) {
            if (e.target === overlay) {
                cancelByUser();
            }
        }

        function onKeydown(e) {
            if (e.key === 'Escape') {
                cancelByUser();
            }
        }

        function onInputKeydown(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                onOk();
            }
        }

        closeActive = close;
        okBtn.addEventListener('click', onOk);
        cancelBtn.addEventListener('click', onCancel);
        overlay.addEventListener('click', onOverlayClick);
        document.addEventListener('keydown', onKeydown);
        inputEl.addEventListener('keydown', onInputKeydown);

        overlay.classList.add('show');

        if (options.input) {
            window.setTimeout(function () {
                inputEl.focus();
                inputEl.select();
            }, 0);
        }
    }

    window.integrazo_fwcrm_form_confirm = confirmDialog;
})(window, document);
