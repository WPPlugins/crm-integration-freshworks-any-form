<?php
// Exit if accessed directly to ensure security.
if (!defined('ABSPATH')) {
    exit;
}

/*
 * "Add connection" / "Edit connection" popup of the Add / Edit integration screens (included at the end of setup-wizard.php).
 * It posts to the same handler as Settings -> Connections (admin-post.php, action integrazo_fwcrm_form_account_authenticate) with the
 * same field names, flagged with where to send the person back: "wizard" (Add screen) or "edit" (Edit screen, with the
 * integration's id). On Edit connection the API key box stays empty: an empty key keeps the saved one (the key is never
 * written into the page).
 */
$integrazo_fwcrm_form_conn_return   = !empty($integrazo_fwcrm_form_wizard_edit) ? 'edit' : 'wizard';
$integrazo_fwcrm_form_conn_setup_id = (!empty($integrazo_fwcrm_form_wizard_edit) && isset($integrazo_fwcrm_form_setup_id)) ? (int) $integrazo_fwcrm_form_setup_id : 0;

// Back from a failed save (wrong key, wrong address...): the popup opens again, with what was entered (not the key) and the
// reason at the top. Shown once, and only on the screen that started it.
$integrazo_fwcrm_form_conn_auth    = get_transient('integrazo_fwcrm_form_auth_data');
$integrazo_fwcrm_form_conn_error   = '';
$integrazo_fwcrm_form_conn_prefill = ['name' => '', 'url' => '', 'account_id' => 0];
if (is_array($integrazo_fwcrm_form_conn_auth) && !empty($integrazo_fwcrm_form_conn_auth['message']) && (isset($integrazo_fwcrm_form_conn_auth['return_to']) ? $integrazo_fwcrm_form_conn_auth['return_to'] : '') === $integrazo_fwcrm_form_conn_return) {
    $integrazo_fwcrm_form_conn_error   = (string) $integrazo_fwcrm_form_conn_auth['message'];
    $integrazo_fwcrm_form_conn_prefill = [
        'name'       => sanitize_text_field(isset($integrazo_fwcrm_form_conn_auth['account_name']) ? $integrazo_fwcrm_form_conn_auth['account_name'] : ''),
        'url'        => esc_url_raw(isset($integrazo_fwcrm_form_conn_auth['instance_url']) ? $integrazo_fwcrm_form_conn_auth['instance_url'] : ''),
        'account_id' => absint(isset($integrazo_fwcrm_form_conn_auth['account_id']) ? $integrazo_fwcrm_form_conn_auth['account_id'] : 0),
    ];
    integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_auth_data'); // a silent prefetch only looks, it must not use the message up
}

/* translators: %s: sequence number of the new connection */
$integrazo_fwcrm_form_conn_default_name = sprintf(__('Account #%s', 'crm-integration-freshworks-any-form'), count((array) $integrazo_fwcrm_form_accounts_for_ui) + 1);
?>
<!-- "Add connection" popup: posts to the same handler the Settings tab uses, flagged with where to come back to. -->
<div id="integrazo_fwcrm_form-conn-modal" class="integrazo_fwcrm_form-conn-modal-overlay" aria-hidden="true"<?php if ($integrazo_fwcrm_form_conn_error) : ?> data-auto-show="1" data-name="<?php echo esc_attr($integrazo_fwcrm_form_conn_prefill['name']); ?>" data-domain="<?php echo esc_attr($integrazo_fwcrm_form_conn_prefill['url']); ?>" data-account-id="<?php echo esc_attr($integrazo_fwcrm_form_conn_prefill['account_id']); ?>"<?php endif; ?>>
    <form id="integrazo_fwcrm_form-conn-form" class="integrazo_fwcrm_form-conn-modal" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" role="dialog" aria-modal="true" aria-labelledby="integrazo_fwcrm_form-conn-modal-title" autocomplete="off">
        <?php wp_nonce_field('integrazo_fwcrm_form_account_authenticate', 'integrazo_fwcrm_form_account_authenticate_nonce', false); ?>
        <input type="hidden" name="action" value="integrazo_fwcrm_form_account_authenticate">
        <input type="hidden" name="return" value="<?php echo esc_attr($integrazo_fwcrm_form_conn_return); ?>">
        <?php if ($integrazo_fwcrm_form_conn_setup_id) : ?>
            <input type="hidden" name="setup_id" value="<?php echo esc_attr($integrazo_fwcrm_form_conn_setup_id); ?>">
        <?php endif; ?>
        <input type="hidden" name="account_id" id="integrazo_fwcrm_form-conn-account-id" value="" disabled>

        <div class="integrazo_fwcrm_form-conn-modal-head">
            <span class="integrazo_fwcrm_form-conn-modal-logo"><img src="<?php echo esc_url(INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/img/freshsales-logo.png'); ?>" alt=""></span>
            <h3 id="integrazo_fwcrm_form-conn-modal-title"><?php esc_html_e('Add connection', 'crm-integration-freshworks-any-form'); ?></h3>
            <button type="button" class="integrazo_fwcrm_form-conn-modal-close" id="integrazo_fwcrm_form-conn-modal-close" aria-label="<?php esc_attr_e('Close', 'crm-integration-freshworks-any-form'); ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>
            </button>
        </div>

        <div class="integrazo_fwcrm_form-conn-modal-body">
            <?php if ($integrazo_fwcrm_form_conn_error) : ?>
                <div id="integrazo_fwcrm_form-conn-message" class="integrazo_fwcrm_form-auth-message integrazo_fwcrm_form-auth-error" role="alert"><?php echo esc_html($integrazo_fwcrm_form_conn_error); ?></div>
            <?php endif; ?>
            <p class="integrazo_fwcrm_form-conn-modal-intro"><?php esc_html_e('Your credentials are used only to send form data to your Freshsales account.', 'crm-integration-freshworks-any-form'); ?></p>
            <div class="integrazo_fwcrm_form-conn-field">
                <label class="integrazo_fwcrm_form-conn-label" for="integrazo_fwcrm_form-conn-name">
                    <?php esc_html_e('Connection name', 'crm-integration-freshworks-any-form'); ?>
                    <span class="integrazo_fwcrm_form-help-icon-wrapper"><span class="integrazo_fwcrm_form-help-icon">?</span><div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('A unique name to identify this connection.', 'crm-integration-freshworks-any-form'); ?></span></div></span>
                </label>
                <div class="integrazo_fwcrm_form-conn-input-wrap">
                    <svg class="integrazo_fwcrm_form-conn-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"></path><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"></circle></svg>
                    <input type="text" id="integrazo_fwcrm_form-conn-name" name="account_name" value="<?php echo esc_attr($integrazo_fwcrm_form_conn_default_name); ?>" data-default="<?php echo esc_attr($integrazo_fwcrm_form_conn_default_name); ?>" maxlength="100" required>
                </div>
            </div>

            <div class="integrazo_fwcrm_form-conn-field">
                <label class="integrazo_fwcrm_form-conn-label" for="integrazo_fwcrm_form-conn-domain">
                    <?php esc_html_e('Account domain', 'crm-integration-freshworks-any-form'); ?>
                    <span class="integrazo_fwcrm_form-help-icon-wrapper"><span class="integrazo_fwcrm_form-help-icon">?</span><div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('The address of your Freshsales account, for example https://yourcompany.myfreshworks.com', 'crm-integration-freshworks-any-form'); ?></span></div></span>
                </label>
                <div class="integrazo_fwcrm_form-conn-input-wrap">
                    <svg class="integrazo_fwcrm_form-conn-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M2 12h20"></path><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
                    <input type="url" id="integrazo_fwcrm_form-conn-domain" name="instance_url" placeholder="https://yourcompany.myfreshworks.com" required>
                </div>
            </div>

            <div class="integrazo_fwcrm_form-conn-field">
                <label class="integrazo_fwcrm_form-conn-label" for="integrazo_fwcrm_form-conn-key">
                    <?php esc_html_e('API key', 'crm-integration-freshworks-any-form'); ?>
                    <span class="integrazo_fwcrm_form-help-icon-wrapper"><span class="integrazo_fwcrm_form-help-icon">?</span><div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('In Freshsales open your profile → Settings → API Settings, and under “CRM API details” copy the API key. Do not use the keys listed under other sections.', 'crm-integration-freshworks-any-form'); ?></span></div></span>
                </label>
                <div class="integrazo_fwcrm_form-conn-input-wrap">
                    <svg class="integrazo_fwcrm_form-conn-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 2-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"></path></svg>
                    <input type="password" id="integrazo_fwcrm_form-conn-key" name="api_key" value="" autocomplete="new-password" placeholder="<?php esc_attr_e('Enter your API key', 'crm-integration-freshworks-any-form'); ?>" data-placeholder-add="<?php esc_attr_e('Enter your API key', 'crm-integration-freshworks-any-form'); ?>" data-placeholder-edit="<?php esc_attr_e('Leave empty to keep the saved key', 'crm-integration-freshworks-any-form'); ?>" required>
                    <button type="button" class="integrazo_fwcrm_form-conn-key-toggle" aria-label="<?php esc_attr_e('Show or hide API key', 'crm-integration-freshworks-any-form'); ?>" aria-pressed="false">
                        <svg class="integrazo_fwcrm_form-eye-on" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        <svg class="integrazo_fwcrm_form-eye-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"></path><path d="M10.73 5.08A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-2.16 3.19"></path><path d="M6.61 6.61A17.5 17.5 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.39-1.61"></path><path d="m2 2 20 20"></path></svg>
                    </button>
                </div>
            </div>
        </div>

        <div class="integrazo_fwcrm_form-conn-modal-foot">
            <button type="button" class="integrazo_fwcrm_form-btn-secondary" id="integrazo_fwcrm_form-conn-cancel"><?php esc_html_e('Cancel', 'crm-integration-freshworks-any-form'); ?></button>
            <button type="submit" class="integrazo_fwcrm_form-btn-primary" name="save_auth">
                <?php esc_html_e('Save & test', 'crm-integration-freshworks-any-form'); ?>
            </button>
        </div>
    </form>
</div>
