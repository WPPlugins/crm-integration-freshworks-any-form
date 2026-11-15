function integrazo_fwcrm_formEscapeHtml(str) {
    if (str === null || str === undefined) return '';
    if (typeof str === 'object') {
        str = JSON.stringify(str);
    }
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

/**
 * Opens the "Log Details" popup for one log (same request as before: action integrazo_fwcrm_form_errorlog_show_action).
 * `done` (optional) runs when the request has ended, however it ended, so the caller can stop its loading indicator.
 */
function integrazo_fwcrm_form_showErrorDetails(errorLogID, done) {
    const { __, sprintf } = wp.i18n;
    const na = __('N/A', 'crm-integration-freshworks-any-form');
    const finish = function () {
        if (typeof done === 'function') {
            done();
        }
    };
    const row = function (label, value) {
        const text = integrazo_fwcrm_formEscapeHtml(value);
        return `<tr><th>${integrazo_fwcrm_formEscapeHtml(label)}</th><td>${'' !== text ? text : na}</td></tr>`;
    };
    const section = function (title, rows) {
        return `<div class="integrazo_fwcrm_form-logd-section">
                    <h4>${integrazo_fwcrm_formEscapeHtml(title)}</h4>
                    <table class="integrazo_fwcrm_form-error-table"><tbody>${rows || `<tr><td class="integrazo_fwcrm_form-logd-empty">${__('No data', 'crm-integration-freshworks-any-form')}</td></tr>`}</tbody></table>
                </div>`;
    };

    // Form data / Response: the raw value as pretty JSON text (a plain string is shown as is), escaped and never parsed as HTML,
    // in a fixed-height box with its own scrollbar so the popup never grows.
    const rawSection = function (title, value) {
        const isEmpty = value === null || value === undefined || value === '' || (typeof value === 'object' && Object.keys(value).length === 0);
        if (isEmpty) {
            return section(title, '');
        }
        const text = (typeof value === 'string') ? value : JSON.stringify(value, null, 2);
        return `<div class="integrazo_fwcrm_form-logd-section">
                    <h4>${integrazo_fwcrm_formEscapeHtml(title)}</h4>
                    <pre class="integrazo_fwcrm_form-logd-pre">${integrazo_fwcrm_formEscapeHtml(text)}</pre>
                </div>`;
    };
    const fail = function (message) {
        if (window.integrazo_fwcrm_form_alerts) {
            window.integrazo_fwcrm_form_alerts.show({ type: 'failed', message: message });
        }
    };

    jQuery.ajax({
        url: integrazo_fwcrm_form_error_log.ajax_url, // WordPress AJAX URL
        type: 'POST',
        data: {
            action: 'integrazo_fwcrm_form_errorlog_show_action', // Action name registered in PHP
            log_id: errorLogID, // Data to send to PHP
            security: integrazo_fwcrm_form_error_log.error_log_nonce // Send nonce for security
        },
        success: function (response) {
            finish();

            if (!response || !response.success) {
                /* translators: %s: the error message returned by the server */
                fail(sprintf(__('Failed to fetch error log details: %s', 'crm-integration-freshworks-any-form'), response && response.data ? response.data.message : ''));
                return;
            }

            const details = response.data.details;
            const code = details.error_type || '';
            // A test run is green when Freshsales created the record (its id is kept in the log), red when it did not.
            const isOk = 'SUCCESS' === code || ('TEST_RUN' === code && !!details.crm_record_id);
            const isSkipped = 'FILTER_NOT_MATCHED' === code;

            let content = `<div class="integrazo_fwcrm_form-logd-head">
                               <h3 id="integrazo_fwcrm_form-error-title">${__('Log Details', 'crm-integration-freshworks-any-form')}</h3>
                               <span class="integrazo_fwcrm_form-logd-pill ${isOk ? 'integrazo_fwcrm_form-logd-pill--ok' : (isSkipped ? 'integrazo_fwcrm_form-logd-pill--skipped' : 'integrazo_fwcrm_form-logd-pill--fail')}">${integrazo_fwcrm_formEscapeHtml(code) || na}</span>
                           </div>`;

            content += section(__('General', 'crm-integration-freshworks-any-form'),
                row(__('Integration Name', 'crm-integration-freshworks-any-form'), details.integration_name) +
                row(__('Retry Count', 'crm-integration-freshworks-any-form'), details.retry_count) +
                row(__('Created At', 'crm-integration-freshworks-any-form'), details.created_at_display || details.created_at) +
                row(__('Updated At', 'crm-integration-freshworks-any-form'), details.updated_at_display || details.updated_at));

            content += rawSection(__('Form Data', 'crm-integration-freshworks-any-form'), details.form_data);

            content += rawSection(__('Response', 'crm-integration-freshworks-any-form'), details.api_response);

            const overlay = document.getElementById('integrazo_fwcrm_form-error-overlay');
            const contentDiv = document.getElementById('integrazo_fwcrm_form-error-content');
            contentDiv.innerHTML = content;
            contentDiv.scrollTop = 0;
            overlay.classList.add('show');
            const closeBtn = document.getElementById('integrazo_fwcrm_form-error-close-btn');
            if (closeBtn) {
                closeBtn.focus();
            }
        },
        error: function () {
            finish();
            fail(__('An error occurred while fetching error log details.', 'crm-integration-freshworks-any-form'));
        }
    });
}

function integrazo_fwcrm_form_closeErrorOverlay() {
    const overlay = document.getElementById('integrazo_fwcrm_form-error-overlay');
    if (overlay) {
        overlay.classList.remove('show');
    }
}

// The close button, a click on the dark area, or Escape closes the popup (bound once for the page).
(function () {
  var bindOverlay = function () {
    document.addEventListener('click', function (e) {
        if (e.target && (e.target.id === 'integrazo_fwcrm_form-error-overlay' || (e.target.closest && e.target.closest('#integrazo_fwcrm_form-error-close-btn')))) {
            integrazo_fwcrm_form_closeErrorOverlay();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            integrazo_fwcrm_form_closeErrorOverlay();
        }
    });
  };
  if (window.integrazo_fwcrm_form_views) {
    window.integrazo_fwcrm_form_views.once('errorlog.overlay', bindOverlay);
  } else if (!window.integrazo_fwcrm_form_error_overlay_bound) {
    window.integrazo_fwcrm_form_error_overlay_bound = true;
    bindOverlay();
  }
})();
