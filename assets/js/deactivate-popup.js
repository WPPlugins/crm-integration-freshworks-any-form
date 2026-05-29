(function () {
    'use strict';

    var integrazoFwcrmDeactivateUrl = '';

    function integrazoFwcrmDeactivateInit() {
        if (typeof integrazo_fwcrm_form_deactivate === 'undefined') return;

        var basename = integrazo_fwcrm_form_deactivate.plugin_basename;
        var row = document.querySelector('tr[data-plugin="' + basename + '"]');
        if (!row) return;

        var link = row.querySelector('a[href*="action=deactivate"]');
        if (!link) return;

        link.addEventListener('click', function (e) {
            e.preventDefault();
            integrazoFwcrmDeactivateUrl = link.href;
            integrazoFwcrmDeactivateBuild();
            integrazoFwcrmDeactivateShow();
        });
    }

    function integrazoFwcrmDeactivateBuild() {
        if (document.getElementById('integrazo-fwcrm-deactivate-overlay')) return;

        var html =
            '<div id="integrazo-fwcrm-deactivate-overlay" class="integrazo-fwcrm-deactivate-overlay" role="dialog" aria-modal="true">' +
                '<div class="integrazo-fwcrm-deactivate-modal">' +
                    '<div class="integrazo-fwcrm-deactivate-header">' +
                        '<p class="integrazo-fwcrm-deactivate-title">Deactivate Integration for Freshsales CRM?</p>' +
                        '<p class="integrazo-fwcrm-deactivate-subtitle">Please share why you\'re deactivating</p>' +
                        '<button class="integrazo-fwcrm-deactivate-close" aria-label="Close">&times;</button>' +
                    '</div>' +
                    '<div class="integrazo-fwcrm-deactivate-body">' +
                        '<div class="integrazo-fwcrm-deactivate-spinner" id="integrazo-fwcrm-deactivate-spinner"></div>' +
                        '<iframe class="integrazo-fwcrm-deactivate-iframe" id="integrazo-fwcrm-deactivate-iframe" frameborder="0" allowtransparency="true" scrolling="auto"></iframe>' +
                    '</div>' +
                    '<div class="integrazo-fwcrm-deactivate-footer">' +
                        '<button class="integrazo-fwcrm-deactivate-skip">Deactivate</button>' +
                    '</div>' +
                '</div>' +
            '</div>';

        document.body.insertAdjacentHTML('beforeend', html);

        var overlay  = document.getElementById('integrazo-fwcrm-deactivate-overlay');
        var iframe   = document.getElementById('integrazo-fwcrm-deactivate-iframe');
        var spinner  = document.getElementById('integrazo-fwcrm-deactivate-spinner');
        var closeBtn = overlay.querySelector('.integrazo-fwcrm-deactivate-close');
        var skipBtn  = overlay.querySelector('.integrazo-fwcrm-deactivate-skip');

        iframe.addEventListener('load', function () {
            if (spinner) spinner.style.display = 'none';
        });
        iframe.src = 'https://creatorapp.zohopublic.in/plugcrux/support/form-embed/Integrazo_Deactivation_Feedback/p5gJMO9HVbGDSjHTpnrpnFWQThnQ53jSCgygr60wK3q8nwdaaPgJEMYExsT9A44GOynGXQCKRdePX3VCupA5eqFQN4P2MPb4PNHP?Plugin_Name=crm-integration-freshworks-any-form';

        closeBtn.addEventListener('click', integrazoFwcrmDeactivateClose);

        skipBtn.addEventListener('click', function () {
            window.location.href = integrazoFwcrmDeactivateUrl;
        });

        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) {
                integrazoFwcrmDeactivateClose();
            }
        });

        window.addEventListener('message', function (e) {
            if (e.data === 'integrazo_deactivated') {
                var activeOverlay = document.getElementById('integrazo-fwcrm-deactivate-overlay');
                if (activeOverlay && activeOverlay.classList.contains('integrazo-fwcrm-deactivate-visible')) {
                    window.location.href = integrazoFwcrmDeactivateUrl;
                }
            }
        });
    }

    function integrazoFwcrmDeactivateShow() {
        var overlay = document.getElementById('integrazo-fwcrm-deactivate-overlay');
        if (overlay) {
            overlay.classList.add('integrazo-fwcrm-deactivate-visible');
            document.addEventListener('keydown', integrazoFwcrmDeactivateEsc);
        }
    }

    function integrazoFwcrmDeactivateClose() {
        var overlay = document.getElementById('integrazo-fwcrm-deactivate-overlay');
        if (overlay) {
            overlay.classList.remove('integrazo-fwcrm-deactivate-visible');
        }
        document.removeEventListener('keydown', integrazoFwcrmDeactivateEsc);
    }

    function integrazoFwcrmDeactivateEsc(e) {
        if (e.key === 'Escape') {
            integrazoFwcrmDeactivateClose();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', integrazoFwcrmDeactivateInit);
    } else {
        integrazoFwcrmDeactivateInit();
    }
})();
