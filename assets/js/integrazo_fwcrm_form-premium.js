/**
 * Go Premium tab: the "All features / Differences only" toggle of the comparison table.
 */
(function (window, document) {
    'use strict';

    function initPremium() {
        var toggle = document.querySelector('.integrazo_fwcrm_form-premium-toggle');
        var fresh = function (el) {
            if (window.integrazo_fwcrm_form_views) {
                return window.integrazo_fwcrm_form_views.fresh(el, 'premium-toggle');
            }
            if (el.dataset.integrazo_fwcrm_formReady) {
                return false;
            }
            el.dataset.integrazo_fwcrm_formReady = '1';
            return true;
        };
        if (!toggle || !fresh(toggle)) {
            return;
        }

        var buttons = Array.prototype.slice.call(toggle.querySelectorAll('.integrazo_fwcrm_form-premium-toggle__btn'));
        var rows = Array.prototype.slice.call(document.querySelectorAll('.integrazo_fwcrm_form-premium-compare__row'));
        var empty = document.querySelector('.integrazo_fwcrm_form-premium-compare__empty');

        toggle.addEventListener('click', function (e) {
            var button = e.target.closest('.integrazo_fwcrm_form-premium-toggle__btn');
            if (!button || button.classList.contains('is-active')) {
                return;
            }

            buttons.forEach(function (b) {
                var on = b === button;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });

            var onlyDifferences = button.getAttribute('data-filter') === 'diff';
            var visible = 0;
            rows.forEach(function (row) {
                var show = !onlyDifferences || row.getAttribute('data-diff') === '1';
                row.classList.toggle('is-hidden', !show);
                if (show) {
                    visible++;
                }
            });

            if (empty) {
                empty.hidden = visible !== 0;
            }
        });
    }

    if (window.integrazo_fwcrm_form_views) {
        window.integrazo_fwcrm_form_views.register('premium', initPremium);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPremium);
    } else {
        initPremium();
    }
})(window, document);
