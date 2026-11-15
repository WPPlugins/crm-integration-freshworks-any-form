/**
 * Background re-check of Freshsales connections flagged "needs reconnect".
 * Runs once per page load, only when the reconnect notice is on the page. The server answers with the notice as it is
 * now (empty = nothing flagged any more) and the page updates it in place; when the set of connections that need
 * reconnecting changed, the cached views (which still show the old badges) are dropped.
 */
(function ($) {
    'use strict';

    function keyOf(el) {
        return el ? (el.getAttribute('data-flagged-key') || '') : '';
    }

    function applyBanner(html) {
        var holder = document.createElement('template');
        holder.innerHTML = String(html || '').trim();
        var banner = holder.content.firstElementChild;

        var shown = document.getElementById('integrazo_fwcrm_form-reconnect-notice');
        if (keyOf(shown) !== keyOf(banner) && window.integrazo_fwcrm_form_state && typeof window.integrazo_fwcrm_form_state.clear === 'function') {
            window.integrazo_fwcrm_form_state.clear();
        }
        if (shown) {
            shown.remove();
        }
        var shellBody = document.querySelector('.integrazo_fwcrm_form-shell-body');
        if (banner && shellBody && shellBody.parentNode) {
            shellBody.parentNode.insertBefore(banner, shellBody);
        }
    }
    // Also used after a successful Test connection (Settings -> Connections): the banner is refreshed without a reload.
    window.integrazo_fwcrm_form_apply_reconnect_banner = applyBanner;

    $(function () {
        var $notice = $('#integrazo_fwcrm_form-reconnect-notice');
        if (!$notice.length || typeof integrazo_fwcrm_form_reconnect === 'undefined') {
            return;
        }
        // The notice belongs to the page, not to a view: one check per notice, however often the views are swapped.
        if (window.integrazo_fwcrm_form_views && !window.integrazo_fwcrm_form_views.fresh($notice.get(0), 'reconnect-check')) {
            return;
        }

        $.ajax({
            url: integrazo_fwcrm_form_reconnect.ajax_url,
            type: 'POST',
            data: {
                action: 'integrazo_fwcrm_form_recheck_reconnect',
                security: integrazo_fwcrm_form_reconnect.nonce
            }
        }).done(function (response) {
            if (response && response.success && response.data && typeof response.data.banner === 'string') {
                applyBanner(response.data.banner);
            }
        });
    });
}(jQuery));
