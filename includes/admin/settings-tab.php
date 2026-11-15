<?php
// Exit if accessed directly to ensure security.
if (!defined('ABSPATH')) {
    exit;
}

// Sub-tabs: Connections - Notifications - General - License. The address values 'settings' and
// 'license' are the ones that have always been used; 'connections' and 'notifications' are new.
$integrazo_fwcrm_form_allowed_menu = ['connections', 'notifications', 'settings', 'license'];
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only choice of the sub-tab to show, nothing is saved.
// A bare ?tab=settings lands on Connections; the save handler redirects with &menu=... so people stay on what they just saved.
$integrazo_fwcrm_form_menu_param = (isset($_GET['menu']) && in_array(wp_unslash($_GET['menu']), $integrazo_fwcrm_form_allowed_menu, true))
    ? sanitize_text_field(wp_unslash($_GET['menu']))
    : 'connections';
// phpcs:enable WordPress.Security.NonceVerification.Recommended

// The save / licence messages are shown as toasts instead of WordPress admin notices.
$integrazo_fwcrm_form_settings_toast = null;

if (get_transient('integrazo_fwcrm_form_settings_saved')) {
    $integrazo_fwcrm_form_settings_toast = [
        'type'    => 'success',
        'message' => __('Settings saved successfully.', 'crm-integration-freshworks-any-form'),
    ];
    integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_settings_saved');
}

$integrazo_fwcrm_form_license_fail_message = get_transient('integrazo_fwcrm_form_license_fail');
if ($integrazo_fwcrm_form_license_fail_message) {
    $integrazo_fwcrm_form_settings_toast = ['type' => 'failed', 'message' => $integrazo_fwcrm_form_license_fail_message];
    integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_license_fail');
}

$integrazo_fwcrm_form_license_success_message = get_transient('integrazo_fwcrm_form_license_success');
if (!$integrazo_fwcrm_form_settings_toast && $integrazo_fwcrm_form_license_success_message) {
    $integrazo_fwcrm_form_settings_toast = ['type' => 'success', 'message' => $integrazo_fwcrm_form_license_success_message];
}
if ($integrazo_fwcrm_form_license_success_message) {
    integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_license_success');
}

if ($integrazo_fwcrm_form_settings_toast) {
    integrazo_fwcrm_form_view_data('integrazo_fwcrm_form-settings-js', 'integrazo_fwcrm_form_settings_notice', $integrazo_fwcrm_form_settings_toast);
}

$integrazo_fwcrm_form_menu_tabs = [
    'connections'   => __('Connections', 'crm-integration-freshworks-any-form'),
    'notifications' => __('Notifications', 'crm-integration-freshworks-any-form'),
    'settings'      => __('General', 'crm-integration-freshworks-any-form'),
    'license'       => __('License', 'crm-integration-freshworks-any-form'),
];
?>

<div id="integrazo_fwcrm_form-content-settings" class="integrazo_fwcrm_form-tab-content">

    <div class="integrazo_fwcrm_form-setup-title-row">
        <div>
            <div class="integrazo_fwcrm_form-page-heading-row">
                <span class="integrazo_fwcrm_form-page-heading-bar" aria-hidden="true"></span>
                <h1 class="integrazo_fwcrm_form-page-title"><?php esc_html_e('Settings', 'crm-integration-freshworks-any-form'); ?></h1>
            </div>
            <p class="integrazo_fwcrm_form-page-subtitle"><?php esc_html_e('Freshsales connections, email alerts and your license.', 'crm-integration-freshworks-any-form'); ?></p>
        </div>
    </div>

    <div class="integrazo_fwcrm_form-settings-tabs" role="tablist">
        <?php foreach ($integrazo_fwcrm_form_menu_tabs as $integrazo_fwcrm_form_menu_key => $integrazo_fwcrm_form_menu_label) : ?>
            <button type="button" class="integrazo_fwcrm_form-settings-tab" role="tab" id="integrazo_fwcrm_form-settings-tab-<?php echo esc_attr($integrazo_fwcrm_form_menu_key); ?>" data-menu="<?php echo esc_attr($integrazo_fwcrm_form_menu_key); ?>" aria-selected="<?php echo esc_attr($integrazo_fwcrm_form_menu_param === $integrazo_fwcrm_form_menu_key ? 'true' : 'false'); ?>">
                <?php echo esc_html($integrazo_fwcrm_form_menu_label); ?>
            </button>
        <?php endforeach; ?>
    </div>

    <!-- ---------- Connections ---------- -->
    <div id="integrazo_fwcrm_form-settings-section-connections" class="integrazo_fwcrm_form-settings-section<?php echo $integrazo_fwcrm_form_menu_param === 'connections' ? ' integrazo_fwcrm_form-settings-section-active' : ''; ?>">
        <?php include plugin_dir_path(__FILE__) . 'accounts-tab.php'; ?>
    </div>

    <!-- ---------- General + Notifications (one form, so saving one never resets the other) ---------- -->
    <div id="integrazo_fwcrm_form-settings-section-general-form" class="integrazo_fwcrm_form-settings-section<?php echo in_array($integrazo_fwcrm_form_menu_param, ['settings', 'notifications'], true) ? ' integrazo_fwcrm_form-settings-section-active' : ''; ?>">
        <?php
        // Fetch and sanitize options from the database
        $integrazo_fwcrm_form_delete_data_on_uninstall   = get_option('integrazo_fwcrm_form_delete_data_on_uninstall', 'no') === 'yes' ? 'yes' : 'no';
        $integrazo_fwcrm_form_error_notification         = get_option('integrazo_fwcrm_form_error_notification', 'no') === 'yes' ? 'yes' : 'no';
        $integrazo_fwcrm_form_error_notification_email   = sanitize_text_field(get_option('integrazo_fwcrm_form_error_notification_email', ''));
        $integrazo_fwcrm_form_error_notification_subject = sanitize_text_field(get_option('integrazo_fwcrm_form_error_notification_subject', ''));
        $integrazo_fwcrm_form_deactivate_notification       = get_option('integrazo_fwcrm_form_deactivate_notification', 'no') === 'yes' ? 'yes' : 'no';
        $integrazo_fwcrm_form_deactivate_notification_email = sanitize_text_field(get_option('integrazo_fwcrm_form_deactivate_notification_email', ''));
        ?>

        <form id="integrazo_fwcrm_form-settings-form" class="integrazo_fwcrm_form-settings-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('integrazo_fwcrm_form_settings_data_action', 'integrazo_fwcrm_form_settings_data_action_nonce'); ?>
            <!-- The page the person is on, so the save returns there (checked against the list of sub-tabs). -->
            <input type="hidden" name="integrazo_fwcrm_form_menu" id="integrazo_fwcrm_form-settings-menu" value="<?php echo esc_attr(in_array($integrazo_fwcrm_form_menu_param, ['settings', 'notifications'], true) ? $integrazo_fwcrm_form_menu_param : 'settings'); ?>">

            <!-- General -->
            <div id="integrazo_fwcrm_form-settings-group-settings" class="integrazo_fwcrm_form-settings-group<?php echo $integrazo_fwcrm_form_menu_param === 'settings' ? ' integrazo_fwcrm_form-settings-group-active' : ''; ?>">
                <div class="integrazo_fwcrm_form-setting-card">
                    <div class="integrazo_fwcrm_form-setting-head">
                        <span class="integrazo_fwcrm_form-setting-icon integrazo_fwcrm_form-setting-icon--neutral" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                        </span>
                        <div class="integrazo_fwcrm_form-setting-text">
                            <label for="integrazo_fwcrm_form_delete_data_on_uninstall" class="integrazo_fwcrm_form-setting-title"><?php esc_html_e('Delete all plugin data on uninstall', 'crm-integration-freshworks-any-form'); ?></label>
                            <span class="integrazo_fwcrm_form-setting-desc"><?php esc_html_e('When you delete this plugin, also delete all its data (connections, integrations and logs). Keep this off if you may install it again later, so nothing has to be set up twice.', 'crm-integration-freshworks-any-form'); ?></span>
                            <span class="integrazo_fwcrm_form-setting-warning" id="integrazo_fwcrm_form-delete-data-warning"<?php echo 'yes' === $integrazo_fwcrm_form_delete_data_on_uninstall ? '' : ' hidden'; ?>><?php esc_html_e("This can't be undone after uninstalling.", 'crm-integration-freshworks-any-form'); ?></span>
                        </div>
                        <span class="integrazo_fwcrm_form-switch">
                            <input type="checkbox" id="integrazo_fwcrm_form_delete_data_on_uninstall" name="integrazo_fwcrm_form_delete_data_on_uninstall" value="yes" class="integrazo_fwcrm_form-switch-input" data-reveals="integrazo_fwcrm_form-delete-data-warning" <?php checked($integrazo_fwcrm_form_delete_data_on_uninstall, 'yes'); ?> />
                            <span class="integrazo_fwcrm_form-switch-track" aria-hidden="true"></span>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Notifications -->
            <div id="integrazo_fwcrm_form-settings-group-notifications" class="integrazo_fwcrm_form-settings-group<?php echo $integrazo_fwcrm_form_menu_param === 'notifications' ? ' integrazo_fwcrm_form-settings-group-active' : ''; ?>">
                <div class="integrazo_fwcrm_form-setting-card">
                    <div class="integrazo_fwcrm_form-setting-head">
                        <span class="integrazo_fwcrm_form-setting-icon integrazo_fwcrm_form-setting-icon--error" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"></path><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"></path></svg>
                        </span>
                        <div class="integrazo_fwcrm_form-setting-text">
                            <label for="integrazo_fwcrm_form_error_notification" class="integrazo_fwcrm_form-setting-title"><?php esc_html_e('Email me when a submission fails', 'crm-integration-freshworks-any-form'); ?></label>
                            <span class="integrazo_fwcrm_form-setting-desc"><?php esc_html_e('We will email you if a form entry fails to reach Freshsales. This can happen if the API key of your Freshsales connection was rejected or a required field is missing.', 'crm-integration-freshworks-any-form'); ?></span>
                        </div>
                        <span class="integrazo_fwcrm_form-switch">
                            <input type="checkbox" id="integrazo_fwcrm_form_error_notification" name="integrazo_fwcrm_form_error_notification" value="yes" class="integrazo_fwcrm_form-switch-input" data-reveals="integrazo_fwcrm_form-error-notification-panel" <?php checked($integrazo_fwcrm_form_error_notification, 'yes'); ?> />
                            <span class="integrazo_fwcrm_form-switch-track" aria-hidden="true"></span>
                        </span>
                    </div>
                    <div class="integrazo_fwcrm_form-setting-panel integrazo_fwcrm_form-setting-panel--two" id="integrazo_fwcrm_form-error-notification-panel"<?php echo 'yes' === $integrazo_fwcrm_form_error_notification ? '' : ' hidden'; ?>>
                        <label class="integrazo_fwcrm_form-setting-field" for="integrazo_fwcrm_form_error_notification_email">
                            <span class="integrazo_fwcrm_form-setting-label"><?php esc_html_e('Send to', 'crm-integration-freshworks-any-form'); ?></span>
                            <input type="text" id="integrazo_fwcrm_form_error_notification_email" name="integrazo_fwcrm_form_error_notification_email" maxlength="255" value="<?php echo esc_attr($integrazo_fwcrm_form_error_notification_email); ?>" placeholder="<?php esc_attr_e('you@company.com, team@company.com', 'crm-integration-freshworks-any-form'); ?>" class="integrazo_fwcrm_form-setting-input" />
                            <span class="integrazo_fwcrm_form-setting-hint"><?php esc_html_e('Separate multiple email addresses with commas.', 'crm-integration-freshworks-any-form'); ?></span>
                        </label>
                        <label class="integrazo_fwcrm_form-setting-field" for="integrazo_fwcrm_form_error_notification_subject">
                            <span class="integrazo_fwcrm_form-setting-label"><?php esc_html_e('Email subject', 'crm-integration-freshworks-any-form'); ?></span>
                            <input type="text" id="integrazo_fwcrm_form_error_notification_subject" name="integrazo_fwcrm_form_error_notification_subject" maxlength="150" value="<?php echo esc_attr($integrazo_fwcrm_form_error_notification_subject); ?>" placeholder="<?php esc_attr_e('Freshsales integration: a form entry failed', 'crm-integration-freshworks-any-form'); ?>" class="integrazo_fwcrm_form-setting-input" />
                            <span class="integrazo_fwcrm_form-setting-hint"><?php esc_html_e('The subject line of the alert email.', 'crm-integration-freshworks-any-form'); ?></span>
                        </label>
                    </div>
                </div>

                <div class="integrazo_fwcrm_form-setting-card">
                    <div class="integrazo_fwcrm_form-setting-head">
                        <span class="integrazo_fwcrm_form-setting-icon integrazo_fwcrm_form-setting-icon--warn" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path></svg>
                        </span>
                        <div class="integrazo_fwcrm_form-setting-text">
                            <label for="integrazo_fwcrm_form_deactivate_notification" class="integrazo_fwcrm_form-setting-title"><?php esc_html_e('Email me if this plugin is deactivated', 'crm-integration-freshworks-any-form'); ?></label>
                            <span class="integrazo_fwcrm_form-setting-desc"><?php esc_html_e('Get an email whenever this plugin is deactivated, by you or by anyone else with admin access. This way you will know right away if form entries stop reaching Freshsales.', 'crm-integration-freshworks-any-form'); ?></span>
                        </div>
                        <span class="integrazo_fwcrm_form-switch">
                            <input type="checkbox" id="integrazo_fwcrm_form_deactivate_notification" name="integrazo_fwcrm_form_deactivate_notification" value="yes" class="integrazo_fwcrm_form-switch-input" data-reveals="integrazo_fwcrm_form-deactivate-notification-panel" <?php checked($integrazo_fwcrm_form_deactivate_notification, 'yes'); ?> />
                            <span class="integrazo_fwcrm_form-switch-track" aria-hidden="true"></span>
                        </span>
                    </div>
                    <div class="integrazo_fwcrm_form-setting-panel" id="integrazo_fwcrm_form-deactivate-notification-panel"<?php echo 'yes' === $integrazo_fwcrm_form_deactivate_notification ? '' : ' hidden'; ?>>
                        <label class="integrazo_fwcrm_form-setting-field integrazo_fwcrm_form-setting-field--narrow" for="integrazo_fwcrm_form_deactivate_notification_email">
                            <span class="integrazo_fwcrm_form-setting-label"><?php esc_html_e('Send to', 'crm-integration-freshworks-any-form'); ?></span>
                            <input type="text" id="integrazo_fwcrm_form_deactivate_notification_email" name="integrazo_fwcrm_form_deactivate_notification_email" maxlength="255" value="<?php echo esc_attr($integrazo_fwcrm_form_deactivate_notification_email); ?>" placeholder="<?php esc_attr_e('you@company.com', 'crm-integration-freshworks-any-form'); ?>" class="integrazo_fwcrm_form-setting-input" />
                            <span class="integrazo_fwcrm_form-setting-hint"><?php esc_html_e('Separate multiple email addresses with commas.', 'crm-integration-freshworks-any-form'); ?></span>
                        </label>
                    </div>
                </div>
            </div>

            <input type="hidden" name="action" value="integrazo_fwcrm_form_delete_data_confirm">
            <div class="integrazo_fwcrm_form-setting-actions">
                <button type="submit" class="integrazo_fwcrm_form-btn-primary integrazo_fwcrm_form-settings-save"><?php esc_html_e('Save Settings', 'crm-integration-freshworks-any-form'); ?></button>
            </div>
        </form>
    </div>


    <?php
    $integrazo_fwcrm_form_request_key  = get_option('integrazo_fwcrm_form_request_key', '');
    $integrazo_fwcrm_form_key_is_valid = !empty($integrazo_fwcrm_form_request_key); // Check if the key exists

    $integrazo_fwcrm_form_license_expiry_time = null;
    if ($session) {
        $integrazo_fwcrm_form_license_expiry_time = get_option('integrazo_fwcrm_form_session_key', null);
        if ($integrazo_fwcrm_form_license_expiry_time !== null) {
            $integrazo_fwcrm_form_license_expiry_time = base64_decode($integrazo_fwcrm_form_license_expiry_time, true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the stored value's format (not obfuscation of code); kept for compatibility.
            if ($integrazo_fwcrm_form_license_expiry_time !== false) {
                $integrazo_fwcrm_form_license_expiry_time = wp_date('d-M-Y', (int) ($integrazo_fwcrm_form_license_expiry_time / 1000)); // Annual licences only: the expiry date.
            }
        }
    } else {
        $integrazo_fwcrm_form_license_expiry_time = get_option('integrazo_fwcrm_form_session_key', null);
        if ($integrazo_fwcrm_form_license_expiry_time !== null) {
            $integrazo_fwcrm_form_current_time        = round(microtime(true) * 1000);
            $integrazo_fwcrm_form_license_expiry_time = base64_decode($integrazo_fwcrm_form_license_expiry_time, true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the stored value's format (not obfuscation of code); kept for compatibility.
            if ($integrazo_fwcrm_form_license_expiry_time !== false && (int) $integrazo_fwcrm_form_license_expiry_time < $integrazo_fwcrm_form_current_time) {
                $integrazo_fwcrm_form_license_expiry_time = wp_date('d-M-Y', (int) ((int) $integrazo_fwcrm_form_license_expiry_time / 1000)) . ' ' . __('(Expired)', 'crm-integration-freshworks-any-form');
            }
        }
    }

    // Show only the start and end of a saved key; the full value is kept for the Copy button and the Deactivate request.
    $integrazo_fwcrm_form_key_len    = strlen((string) $integrazo_fwcrm_form_request_key);
    $integrazo_fwcrm_form_key_masked = $integrazo_fwcrm_form_key_len > 10
        ? substr($integrazo_fwcrm_form_request_key, 0, 4) . str_repeat('•', 16) . substr($integrazo_fwcrm_form_request_key, -4)
        : str_repeat('•', max($integrazo_fwcrm_form_key_len, 8));
    ?>

    <!-- ---------- License ---------- -->
    <div id="integrazo_fwcrm_form-settings-section-license" class="integrazo_fwcrm_form-settings-section<?php echo $integrazo_fwcrm_form_menu_param === 'license' ? ' integrazo_fwcrm_form-settings-section-active' : ''; ?>">
        <form class="integrazo_fwcrm_form-settings-form integrazo_fwcrm_form-license-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('integrazo_fwcrm_form_request_key_action', 'integrazo_fwcrm_form_request_key_nonce'); ?>
            <input type="hidden" name="action" value="integrazo_fwcrm_form_process_request">

            <?php if ($integrazo_fwcrm_form_key_is_valid) : ?>
                <input type="hidden" name="integrazo_fwcrm_form_request_key" value="<?php echo esc_attr($integrazo_fwcrm_form_request_key); ?>">

                <div class="integrazo_fwcrm_form-license-hero">
                    <div class="integrazo_fwcrm_form-license-hero-top">
                        <span class="integrazo_fwcrm_form-setting-icon integrazo_fwcrm_form-license-hero-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21 2-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.78 7.78 5.5 5.5 0 0 1 7.78-7.78zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"></path></svg>
                        </span>
                        <div class="integrazo_fwcrm_form-setting-text">
                            <span class="integrazo_fwcrm_form-setting-title"><?php esc_html_e('License Key', 'crm-integration-freshworks-any-form'); ?></span>
                            <span class="integrazo_fwcrm_form-setting-desc">
                                <?php echo $session
                                    ? esc_html__('Your Premium license is active. All Premium features are unlocked on this site.', 'crm-integration-freshworks-any-form')
                                    : esc_html__('This license is not active. Renew it or enter a new key to use premium features.', 'crm-integration-freshworks-any-form'); ?>
                            </span>
                        </div>
                        <span class="integrazo_fwcrm_form-license-status<?php echo $session ? '' : ' integrazo_fwcrm_form-license-status--off'; ?>">
                            <?php echo $session ? esc_html__('Active', 'crm-integration-freshworks-any-form') : esc_html__('Inactive', 'crm-integration-freshworks-any-form'); ?>
                        </span>
                    </div>

                    <div class="integrazo_fwcrm_form-license-keybox">
                        <span class="integrazo_fwcrm_form-license-keybox-label"><?php esc_html_e('Your key', 'crm-integration-freshworks-any-form'); ?></span>
                        <div class="integrazo_fwcrm_form-license-keyrow">
                            <code class="integrazo_fwcrm_form-license-key-masked" aria-label="<?php esc_attr_e('License key (hidden)', 'crm-integration-freshworks-any-form'); ?>"><?php echo esc_html($integrazo_fwcrm_form_key_masked); ?></code>
                            <button type="button" class="integrazo_fwcrm_form-license-copy" data-copy="<?php echo esc_attr($integrazo_fwcrm_form_request_key); ?>">
                                <svg class="integrazo_fwcrm_form-copy-icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                                <svg class="integrazo_fwcrm_form-check-icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                <span class="integrazo_fwcrm_form-license-copy-label"><?php esc_html_e('Copy', 'crm-integration-freshworks-any-form'); ?></span>
                            </button>
                        </div>
                    </div>

                    <?php if (!empty($integrazo_fwcrm_form_license_expiry_time)) : ?>
                        <div class="integrazo_fwcrm_form-license-tiles">
                            <div class="integrazo_fwcrm_form-license-tile">
                                <span class="integrazo_fwcrm_form-license-tile-label"><?php esc_html_e('License expiry date', 'crm-integration-freshworks-any-form'); ?></span>
                                <span class="integrazo_fwcrm_form-license-tile-value"><?php echo esc_html($integrazo_fwcrm_form_license_expiry_time); ?></span>
                            </div>
                            <div class="integrazo_fwcrm_form-license-tile">
                                <span class="integrazo_fwcrm_form-license-tile-label"><?php esc_html_e('Plan', 'crm-integration-freshworks-any-form'); ?></span>
                                <span class="integrazo_fwcrm_form-license-tile-value"><?php echo esc_html(get_option('integrazo_fwcrm_form_session_plan', '--')); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="integrazo_fwcrm_form-setting-actions">
                    <button type="submit" name="integrazo_fwcrm_form_revoke_request_key" id="integrazo_fwcrm_form_revoke_request_key" value="1" class="integrazo_fwcrm_form-btn-primary integrazo_fwcrm_form-settings-save"><?php esc_html_e('Deactivate Key', 'crm-integration-freshworks-any-form'); ?></button>
                </div>
            <?php else : ?>
                <div class="integrazo_fwcrm_form-license-hero">
                    <div class="integrazo_fwcrm_form-license-hero-top">
                        <span class="integrazo_fwcrm_form-setting-icon integrazo_fwcrm_form-license-hero-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21 2-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.78 7.78 5.5 5.5 0 0 1 7.78-7.78zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"></path></svg>
                        </span>
                        <div class="integrazo_fwcrm_form-setting-text">
                            <span class="integrazo_fwcrm_form-setting-title"><?php esc_html_e('License Key', 'crm-integration-freshworks-any-form'); ?></span>
                            <span class="integrazo_fwcrm_form-setting-desc">
                                <?php esc_html_e('Already purchased? Paste your license key below to turn on the premium features.', 'crm-integration-freshworks-any-form'); ?>
                                <a href="<?php echo esc_url(INTEGRAZO_FWCRM_FORM_PRODUCT_URL); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Upgrade to Premium', 'crm-integration-freshworks-any-form'); ?></a>
                            </span>
                        </div>
                        <span class="integrazo_fwcrm_form-license-status integrazo_fwcrm_form-license-status--idle"><?php esc_html_e('Not activated', 'crm-integration-freshworks-any-form'); ?></span>
                    </div>

                    <div class="integrazo_fwcrm_form-license-keybox">
                        <label class="integrazo_fwcrm_form-license-keybox-label" for="integrazo_fwcrm_form_request_key"><?php esc_html_e('Your key', 'crm-integration-freshworks-any-form'); ?></label>
                        <input
                            type="text"
                            id="integrazo_fwcrm_form_request_key"
                            name="integrazo_fwcrm_form_request_key"
                            placeholder="<?php echo esc_attr__('Paste key here', 'crm-integration-freshworks-any-form'); ?>"
                            class="integrazo_fwcrm_form-setting-input"
                            value=""
                            autocomplete="off"
                            required />
                    </div>
                </div>

                <div class="integrazo_fwcrm_form-setting-actions">
                    <button type="submit" name="integrazo_fwcrm_form_process_request_key" id="integrazo_fwcrm_form_process_request_key" value="1" class="integrazo_fwcrm_form-btn-primary integrazo_fwcrm_form-settings-save"><?php esc_html_e('Process Key', 'crm-integration-freshworks-any-form'); ?></button>
                </div>
            <?php endif; ?>
        </form>
    </div>

</div>
