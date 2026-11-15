/**
 * Global alert / toast stack (bottom-right, up to 4 cards, auto-dismiss).
 * Exposes window.integrazo_fwcrm_form_alerts.show({ type, title, message }) for other
 * scripts to call instead of wp-admin notices or alert().
 */
(function (window, document) {
    'use strict';

    const { __ } = wp.i18n;

    var MAX_VISIBLE = 4;
    var AUTO_DISMISS_MS = 5000;

    var ICONS = {
        success: '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>',
        failed: '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>',
        progress: '<span class="integrazo_fwcrm_form-spinner" aria-hidden="true"></span>'
    };

    var DEFAULT_TITLES = {
        success: __('Success', 'crm-integration-freshworks-any-form'),
        failed: __('Failed', 'crm-integration-freshworks-any-form'),
        progress: __('Working on it', 'crm-integration-freshworks-any-form')
    };

    function getRoot() {
        var root = document.getElementById('integrazo_fwcrm_form-alerts-root');
        if (!root) {
            root = document.createElement('div');
            root.id = 'integrazo_fwcrm_form-alerts-root';
            root.className = 'integrazo_fwcrm_form-alerts-stack';
            root.setAttribute('aria-live', 'polite');
            document.body.appendChild(root);
        }
        return root;
    }

    function enforceMax(root) {
        var cards = root.querySelectorAll('.integrazo_fwcrm_form-alert-card');
        for (var i = 0; i < cards.length - MAX_VISIBLE + 1; i++) {
            if (cards[i] && cards[i].parentNode) {
                cards[i].parentNode.removeChild(cards[i]);
            }
        }
    }

    function dismiss(card) {
        if (card && card.parentNode) {
            card.parentNode.removeChild(card);
        }
    }

    /**
     * @param {Object} options
     * @param {'success'|'failed'|'progress'} [options.type]
     * @param {string} [options.title]
     * @param {string} options.message
     * @returns {HTMLElement} the created card, so callers can dismiss a
     *   "progress" card early (e.g. once the async action finishes).
     */
    function show(options) {
        options = options || {};
        var type = (options.type === 'failed' || options.type === 'progress') ? options.type : 'success';
        var title = options.title || DEFAULT_TITLES[type];
        var message = options.message || '';

        var root = getRoot();

        var card = document.createElement('div');
        card.className = 'integrazo_fwcrm_form-alert-card integrazo_fwcrm_form-alert-' + type;
        card.setAttribute('role', 'status');

        var icon = document.createElement('span');
        icon.className = 'integrazo_fwcrm_form-alert-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = ICONS[type];

        var body = document.createElement('div');
        body.className = 'integrazo_fwcrm_form-alert-body';

        var titleEl = document.createElement('p');
        titleEl.className = 'integrazo_fwcrm_form-alert-title';
        titleEl.textContent = title;

        var messageEl = document.createElement('p');
        messageEl.className = 'integrazo_fwcrm_form-alert-message';
        messageEl.textContent = message;

        body.appendChild(titleEl);
        body.appendChild(messageEl);

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'integrazo_fwcrm_form-alert-close';
        closeBtn.setAttribute('aria-label', __('Dismiss', 'crm-integration-freshworks-any-form'));
        closeBtn.textContent = '×';
        closeBtn.addEventListener('click', function () {
            dismiss(card);
        });

        card.appendChild(icon);
        card.appendChild(body);
        card.appendChild(closeBtn);

        root.appendChild(card);
        enforceMax(root);

        if (type !== 'progress') {
            window.setTimeout(function () {
                dismiss(card);
            }, AUTO_DISMISS_MS);
        }

        return card;
    }

    window.integrazo_fwcrm_form_alerts = {
        show: show,
        dismiss: dismiss
    };
})(window, document);
