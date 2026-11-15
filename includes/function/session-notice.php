<?php

if (! defined('ABSPATH')) {
    exit;
}


/**
 * One license banner (the same markup for every license notice). Not a WordPress admin notice: it is drawn inside the
 * plugin's own shell (see integrazo_fwcrm_form_generate_page_content()), pinned under the header so it stays visible on every tab.
 *
 * @param string $level      'warning', 'critical' or 'expired'.
 * @param string $title      Already translated title.
 * @param string $message    Already translated message.
 * @param string $button     Already translated button label ('' = no button).
 * @param string $button_url Button address.
 * @param bool   $external   True when the button opens another site (new tab).
 */
function integrazo_fwcrm_form_render_license_banner($level, $title, $message, $button = '', $button_url = '', $external = true)
{
    $icon = ('warning' === $level)
        ? '<path d="M12 8v4"></path><path d="M12 16h.01"></path><circle cx="12" cy="12" r="10"></circle>'
        : '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path>';
    ?>
    <div class="integrazo_fwcrm_form-license-banner integrazo_fwcrm_form-license-banner--<?php echo esc_attr($level); ?>" role="alert">
        <span class="integrazo_fwcrm_form-license-banner-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG paths. ?></svg>
        </span>
        <span class="integrazo_fwcrm_form-license-banner-text">
            <strong class="integrazo_fwcrm_form-license-banner-title"><?php echo esc_html($title); ?></strong>
            <span class="integrazo_fwcrm_form-license-banner-msg"><?php echo esc_html($message); ?></span>
        </span>
        <?php if ('' !== $button) : ?>
            <a class="integrazo_fwcrm_form-license-banner-btn" href="<?php echo esc_url($button_url); ?>"<?php echo $external ? ' target="_blank" rel="noopener noreferrer"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attributes. ?>><?php echo esc_html($button); ?></a>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * License expiry banner. Three levels: a reminder (yellow, 30 to 11 days left), critical (red, 10 to 1 days left) and
 * expired (red, always once past expiry). Nothing is shown when no license was ever added or the license is comfortably valid.
 */
function integrazo_fwcrm_form_license_expiry_notice()
{
    $license_expiry_time = get_option('integrazo_fwcrm_form_session_key', null); // License expiry in milliseconds

    if (empty($license_expiry_time)) {
        return; // No license set
    }
    $license_expiry_time = base64_decode($license_expiry_time, true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the stored value's format (not obfuscation of code); kept for compatibility.
    if ($license_expiry_time === false) {
        return; // Invalid base64 encoding
    }

    $current_time   = round(microtime(true) * 1000); // Current time in milliseconds
    $purchase_url   = INTEGRAZO_FWCRM_FORM_PRODUCT_URL;
    $days_to_expiry = (int) ceil(($license_expiry_time - $current_time) / (1000 * 60 * 60 * 24));

    if ($days_to_expiry > 30) {
        return; // Valid and not within the warning period
    }

    if ($days_to_expiry > 10) {
        $level   = 'warning';
        $title   = __('Your license is expiring soon', 'crm-integration-freshworks-any-form');
        $message = sprintf(
            /* translators: %d: days left */
            _n('Your license expires in %d day. Renew to keep premium features running without a break.', 'Your license expires in %d days. Renew to keep premium features running without a break.', $days_to_expiry, 'crm-integration-freshworks-any-form'),
            $days_to_expiry
        );
        $button = __('Renew license', 'crm-integration-freshworks-any-form');
    } elseif ($days_to_expiry > 0) {
        $level   = 'critical';
        $title   = __('Your license expires very soon', 'crm-integration-freshworks-any-form');
        $message = sprintf(
            /* translators: %d: days left */
            _n('Only %d day left. Renew now, or integrations that use premium features will be paused.', 'Only %d days left. Renew now, or integrations that use premium features will be paused.', $days_to_expiry, 'crm-integration-freshworks-any-form'),
            $days_to_expiry
        );
        $button = __('Renew now', 'crm-integration-freshworks-any-form');
    } else {
        $level   = 'expired';
        $title   = __('Your license has expired', 'crm-integration-freshworks-any-form');
        $message = sprintf(
            /* translators: %s: expiry date */
            __('It expired on %s. Premium features are switched off and integrations that use them are paused. Renew to bring them back.', 'crm-integration-freshworks-any-form'),
            wp_date(get_option('date_format'), (int) ($license_expiry_time / 1000))
        );
        $button = __('Renew license', 'crm-integration-freshworks-any-form');
    }

    integrazo_fwcrm_form_render_license_banner($level, $title, $message, $button, $purchase_url);
}

/**
 * Shown after the independent licence re-check (integrazo_fwcrm_form_License_Check) removed Pro: the server said the licence is
 * expired or not valid, or a Pro value was found without its request key. It stays until a licence is activated again
 * (Settings -> License) or the next check finds it valid.
 */
function integrazo_fwcrm_form_license_removed_notice()
{
    if ('removed' !== (string) get_option(integrazo_fwcrm_form_License_Check::OPT_NOTICE, '')) {
        return;
    }
    // Only for a site that has (or had) a licence to renew: a request key is saved, or a stored licence
    // was found tampered with. A leftover flag on a site with no licence at all (never activated, or
    // deactivated since) is not shown.
    if ('' === trim((string) get_option('integrazo_fwcrm_form_request_key', '')) && 'tampered' !== (string) get_option(integrazo_fwcrm_form_License_Check::OPT_RESULT, '')) {
        return;
    }
    integrazo_fwcrm_form_render_license_banner(
        'expired',
        __('Your license is not active', 'crm-integration-freshworks-any-form'),
        __('Your license has expired or is invalid. Pro features have been disabled. Renew or re-activate your license.', 'crm-integration-freshworks-any-form'),
        __('Renew license', 'crm-integration-freshworks-any-form'),
        INTEGRAZO_FWCRM_FORM_PRODUCT_URL
    );
}

/**
 * "Invalid API key" notice: shown on the plugin page while Freshsales rejects a connection's API key (HTTP 401). It stays
 * until the key is replaced (Settings -> Connections -> Edit), the connection is deleted, or the background re-check
 * finds that the key works again.
 */
function integrazo_fwcrm_form_reconnect_notice()
{
    $flagged = integrazo_fwcrm_form_API::invalid_key_flags();
    if (empty($flagged)) {
        return;
    }

    $count    = 0;
    $accounts = (new integrazo_fwcrm_form_Account_Table())->get_account_data();
    foreach ($accounts as $account) {
        if (isset($flagged[(int) $account['account_id']])) {
            $count++; // only how many are flagged is used: the message does not name the connections
        }
    }
    if (0 === $count) {
        return; // The flagged connection no longer exists.
    }

    $title   = _n('Your Freshsales API key was rejected', 'Some of your Freshsales API keys were rejected', $count, 'crm-integration-freshworks-any-form');
    $url     = admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=connections');
    $link    = '<a href="' . esc_url($url) . '">' . esc_html__('Settings → Connections', 'crm-integration-freshworks-any-form') . '</a>';
    $message = sprintf(
        /* translators: %s: link to Settings → Connections */
        _n('Freshsales no longer accepts an API key. New entries are not sent until you enter a valid key. Go to %s and click Edit.', 'Freshsales no longer accepts some of your API keys. New entries are not sent until you enter valid keys. Go to %s and click Edit.', $count, 'crm-integration-freshworks-any-form'),
        $link
    );
    ?>
    <div id="integrazo_fwcrm_form-reconnect-notice" class="integrazo_fwcrm_form-license-banner integrazo_fwcrm_form-license-banner--expired integrazo_fwcrm_form-reconnect-banner" role="alert" data-flagged-key="<?php echo esc_attr(implode('-', array_keys($flagged))); ?>">
        <span class="integrazo_fwcrm_form-license-banner-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path></svg>
        </span>
        <span class="integrazo_fwcrm_form-license-banner-text">
            <strong class="integrazo_fwcrm_form-license-banner-title"><?php echo esc_html($title); ?></strong>
            <span class="integrazo_fwcrm_form-license-banner-msg"><?php echo wp_kses($message, ['a' => ['href' => []]]); ?></span>
        </span>
    </div>
    <?php
}

/** The "Invalid API key" banner as a string (empty when nothing is flagged); the page swaps it in place. */
function integrazo_fwcrm_form_reconnect_notice_html()
{
    ob_start();
    integrazo_fwcrm_form_reconnect_notice();
    return (string) ob_get_clean();
}

/**
 * One test request for every connection flagged "invalid API key", at most once per request. A request that works
 * clears the flag, so the notice disappears; one that fails keeps it.
 */
function integrazo_fwcrm_form_recheck_reconnect_flags()
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $flagged = integrazo_fwcrm_form_API::invalid_key_flags();
    if (empty($flagged)) {
        return;
    }

    $accounts = new integrazo_fwcrm_form_Account_Table();
    foreach (array_keys($flagged) as $account_id) {
        $account = $accounts->get_single_account_data((int) $account_id);
        if (!$account) {
            integrazo_fwcrm_form_API::clear_key_flag((int) $account_id); // the connection was deleted
            continue;
        }
        $instance = new integrazo_fwcrm_form_API($account['instance_url'], $account['api_key'], (int) $account_id);
        $reply    = $instance->check_authentication('contacts');
        if (is_array($reply) && !empty($reply['fields'])) {
            integrazo_fwcrm_form_API::clear_key_flag((int) $account_id);
        }
    }
}

/**
 * AJAX: the plugin page's one background re-check of the connections flagged "invalid API key".
 * The page is already on screen; this makes the (possibly slow) test requests afterwards.
 */
function integrazo_fwcrm_form_ajax_recheck_reconnect()
{
    if (
        !isset($_POST['security']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), 'integrazo_fwcrm_form_reconnect_nonce')
    ) {
        wp_send_json_error(['message' => esc_html__('Security check failed', 'crm-integration-freshworks-any-form')], 403);
    }
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => esc_html__('Insufficient permissions.', 'crm-integration-freshworks-any-form')], 403);
    }

    integrazo_fwcrm_form_recheck_reconnect_flags();

    wp_send_json_success([
        'banner'  => integrazo_fwcrm_form_reconnect_notice_html(),
        'flagged' => count(integrazo_fwcrm_form_API::invalid_key_flags()),
    ]);
}
add_action('wp_ajax_integrazo_fwcrm_form_recheck_reconnect', 'integrazo_fwcrm_form_ajax_recheck_reconnect');


/**
 * "Please re-enter your license key" banner: a licence is stored without the key it was issued for, so it cannot be
 * verified; the user has a few days to enter the key again (Settings -> License) before it is removed. (The banner for a
 * licence that was removed is integrazo_fwcrm_form_license_removed_notice().)
 */
function integrazo_fwcrm_form_license_check_notice()
{
    if ('reenter' !== get_option(integrazo_fwcrm_form_License_Check::OPT_NOTICE, '')) {
        return;
    }
    $since = (int) get_option(integrazo_fwcrm_form_License_Check::OPT_GRACE, 0);
    $left  = $since > 0 ? max(1, (int) ceil((integrazo_fwcrm_form_License_Check::GRACE_DAYS * DAY_IN_SECONDS - (time() - $since)) / DAY_IN_SECONDS)) : integrazo_fwcrm_form_License_Check::GRACE_DAYS;

    integrazo_fwcrm_form_render_license_banner(
        'warning',
        __('Please re-enter your license key', 'crm-integration-freshworks-any-form'),
        sprintf(
            /* translators: %d: number of days */
            _n(
                'The premium license on this site could not be verified. Enter your key again to keep the premium features; otherwise they stop in %d day.',
                'The premium license on this site could not be verified. Enter your key again to keep the premium features; otherwise they stop in %d days.',
                $left,
                'crm-integration-freshworks-any-form'
            ),
            $left
        ),
        __('Enter license key', 'crm-integration-freshworks-any-form'),
        admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=license'),
        false
    );
}
