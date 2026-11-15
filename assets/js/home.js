jQuery(document).ready(function($) {
    // ---------------------------------------------------------------
    // Bind-once: everything here lives in the shell (header / document), not
    // in a tab view, so it must be attached exactly one time per page.
    // ---------------------------------------------------------------
    var bindOnce = function (key, fn) {
        if (window.integrazo_fwcrm_form_views) {
            window.integrazo_fwcrm_form_views.once(key, fn);
        } else {
            fn();
        }
    };

    bindOnce('home.help', function () {
        // Help dropdown toggle
        var integrazo_fwcrm_formHelpBtn      = document.getElementById('integrazo_fwcrm_form-help-btn');
        var integrazo_fwcrm_formHelpDropdown = document.getElementById('integrazo_fwcrm_form-help-dropdown');

        if (integrazo_fwcrm_formHelpBtn && integrazo_fwcrm_formHelpDropdown) {
            integrazo_fwcrm_formHelpBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                var isOpen = !integrazo_fwcrm_formHelpDropdown.hidden;
                integrazo_fwcrm_formHelpDropdown.hidden = isOpen;
                integrazo_fwcrm_formHelpBtn.setAttribute('aria-expanded', String(!isOpen));
            });

            document.addEventListener('click', function (e) {
                if (e.target.closest('.integrazo_fwcrm_form-help-copy-btn')) return;
                integrazo_fwcrm_formHelpDropdown.hidden = true;
                integrazo_fwcrm_formHelpBtn.setAttribute('aria-expanded', 'false');
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    var wasOpen = !integrazo_fwcrm_formHelpDropdown.hidden;
                    integrazo_fwcrm_formHelpDropdown.hidden = true;
                    integrazo_fwcrm_formHelpBtn.setAttribute('aria-expanded', 'false');
                    // Keyboard users must not lose their place: focus goes back to the Help button.
                    if (wasOpen && integrazo_fwcrm_formHelpDropdown.contains(document.activeElement)) {
                        integrazo_fwcrm_formHelpBtn.focus();
                    }
                }
            });
        }
    });

    // Help email copy button
    function integrazo_fwcrm_formShowCopied(copyBtn) {
        copyBtn.classList.add('integrazo_fwcrm_form-copied');
        setTimeout(function () {
            copyBtn.classList.remove('integrazo_fwcrm_form-copied');
        }, 2000);
    }

    function integrazo_fwcrm_formFallbackCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;opacity:0;top:0;left:0;';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        try { document.execCommand('copy'); } catch (err) {}
        document.body.removeChild(ta);
    }

    bindOnce('home.copy', function () {
        document.addEventListener('click', function (e) {
            var copyBtn = e.target.closest('.integrazo_fwcrm_form-help-copy-btn');
            if (!copyBtn) return;
            e.preventDefault();
            e.stopPropagation();
            var text = copyBtn.getAttribute('data-copy');
            if (!text) return;
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(function () {
                    integrazo_fwcrm_formShowCopied(copyBtn);
                }).catch(function () {
                    integrazo_fwcrm_formFallbackCopy(text);
                    integrazo_fwcrm_formShowCopied(copyBtn);
                });
            } else {
                integrazo_fwcrm_formFallbackCopy(text);
                integrazo_fwcrm_formShowCopied(copyBtn);
            }
        });
    });

    // ---------------------------------------------------------------
    // Per-view init (safe to call again): shows the tab named in the URL.
    // It only toggles classes / visibility, so repeating it is harmless.
    // ---------------------------------------------------------------
    function initHomeTabs() {
        // Get the tab parameter from the URL
        var urlParams = new URLSearchParams(window.location.search);
        var currentPage = urlParams.get('page');
        if (currentPage === 'crm-integration-freshworks-any-form') {
            var activeTab = urlParams.get('tab') || 'setup'; // Default to the 'setup' tab if no tab parameter is set

            // If no 'tab' parameter exists in the URL, update the URL to include 'setup' as the default
            if (!urlParams.has('tab')) {
                // Append the 'setup' tab to the URL without reloading the page
                urlParams.set('tab', 'setup');
                window.history.replaceState(null, null, '?' + urlParams.toString());
            }

            // Hide all tab content and remove active class from all tabs
            $('.integrazo_fwcrm_form-tab').removeClass('integrazo_fwcrm_form-tab-active');
            $('.integrazo_fwcrm_form-tab-content').hide();

            // Show the active tab content and add active class to the active tab
            $('#integrazo_fwcrm_form-tab-' + activeTab).addClass('integrazo_fwcrm_form-tab-active');
            $('#integrazo_fwcrm_form-content-' + activeTab).show();

            // On a phone the tab row scrolls sideways: make sure the current tab is in view.
            var activeLink = document.getElementById('integrazo_fwcrm_form-tab-' + activeTab);
            if (activeLink && activeLink.scrollIntoView) {
                try { activeLink.scrollIntoView({ block: 'nearest', inline: 'nearest' }); } catch (err) { /* old browser: ignore */ }
            }
        }
    }

    if (window.integrazo_fwcrm_form_views) {
        window.integrazo_fwcrm_form_views.register('home', initHomeTabs);
    }
    initHomeTabs();
});
