jQuery(document).ready(function($) {
    // Help dropdown toggle
    var integrazoHelpBtn      = document.getElementById('integrazo-fwcrm-help-btn');
    var integrazoHelpDropdown = document.getElementById('integrazo-fwcrm-help-dropdown');

    if (integrazoHelpBtn && integrazoHelpDropdown) {
        integrazoHelpBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            var isOpen = !integrazoHelpDropdown.hidden;
            integrazoHelpDropdown.hidden = isOpen;
            integrazoHelpBtn.setAttribute('aria-expanded', String(!isOpen));
        });

        document.addEventListener('click', function (e) {
            if (e.target.closest('.integrazo-fwcrm-help-copy-btn')) return;
            integrazoHelpDropdown.hidden = true;
            integrazoHelpBtn.setAttribute('aria-expanded', 'false');
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                integrazoHelpDropdown.hidden = true;
                integrazoHelpBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // Help email copy button
    function integrazoFwcrmShowCopied(copyBtn) {
        copyBtn.classList.add('integrazo-fwcrm-copied');
        setTimeout(function () {
            copyBtn.classList.remove('integrazo-fwcrm-copied');
        }, 2000);
    }

    function integrazoFwcrmFallbackCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;opacity:0;top:0;left:0;';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        try { document.execCommand('copy'); } catch (err) {}
        document.body.removeChild(ta);
    }

    document.addEventListener('click', function (e) {
        var copyBtn = e.target.closest('.integrazo-fwcrm-help-copy-btn');
        if (!copyBtn) return;
        e.preventDefault();
        e.stopPropagation();
        var text = copyBtn.getAttribute('data-copy');
        if (!text) return;
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () {
                integrazoFwcrmShowCopied(copyBtn);
            }).catch(function () {
                integrazoFwcrmFallbackCopy(text);
                integrazoFwcrmShowCopied(copyBtn);
            });
        } else {
            integrazoFwcrmFallbackCopy(text);
            integrazoFwcrmShowCopied(copyBtn);
        }
    });

    // Get the tab parameter from the URL
    var urlParams = new URLSearchParams(window.location.search);
    var currentPage = urlParams.get('page');
    if (currentPage === 'crm-integration-freshworks-any-form') {
        var activeTab = urlParams.get('tab') || 'accounts'; // Default to 'auth' tab if no tab parameter is set

        // If no 'tab' parameter exists in the URL, update the URL to include 'auth' as the default
        if (!urlParams.has('tab')) {
            // Append the 'auth' tab to the URL without reloading the page
            urlParams.set('tab', 'accounts');
            window.history.replaceState(null, null, '?' + urlParams.toString());
        }

        // Hide all tab content and remove active class from all tabs
        $('.integrazo_fwcrm_form-tab').removeClass('integrazo_fwcrm_form-tab-active');
        $('.integrazo_fwcrm_form-tab-content').hide();

        // Show the active tab content and add active class to the active tab
        $('#integrazo_fwcrm_form-tab-' + activeTab).addClass('integrazo_fwcrm_form-tab-active');
        $('#integrazo_fwcrm_form-content-' + activeTab).show();
    }
});
