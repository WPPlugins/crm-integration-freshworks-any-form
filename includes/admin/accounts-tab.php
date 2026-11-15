<?php
// Exit if accessed directly to ensure security.
if (!defined('ABSPATH')) {
    exit;
}

// This is the Connections part of Settings (the standalone Accounts tab was folded into Settings; ?tab=accounts is
// redirected to Settings -> Connections). The saved / removed message is shown as a toast.
$integrazo_fwcrm_form_account_message = get_transient('integrazo_fwcrm_form_account_message');
$integrazo_fwcrm_form_account_error   = get_transient('integrazo_fwcrm_form_account_error'); // a problem saving the connection
if ($integrazo_fwcrm_form_account_message || $integrazo_fwcrm_form_account_error) {
    integrazo_fwcrm_form_view_data('integrazo_fwcrm_form-settings-js', 'integrazo_fwcrm_form_accounts_notice', [
        'message' => $integrazo_fwcrm_form_account_error ? $integrazo_fwcrm_form_account_error : $integrazo_fwcrm_form_account_message,
        'type'    => $integrazo_fwcrm_form_account_error ? 'failed' : 'success',
    ]);
    integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_account_message');
    integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_account_error');
}

$integrazo_fwcrm_form_accounts_total = (int) $integrazo_fwcrm_form_accountDBInstance->get_total_accounts();
?>

<?php if (0 === $integrazo_fwcrm_form_accounts_total) : ?>
    <div class="integrazo_fwcrm_form-connections-hint">
        <p>
            <?php
            echo wp_kses(
                sprintf(
                    /* translators: %s: the "Add Connection" link (a button that opens the Add Connection popup) */
                    __('Start by clicking %s. After connecting your Freshsales account, continue to the Setup tab to create integrations.', 'crm-integration-freshworks-any-form'),
                    '<button type="button" class="integrazo_fwcrm_form-hint-link" id="integrazo_fwcrm_form-hint-add-account">' . esc_html__('Add Connection', 'crm-integration-freshworks-any-form') . '</button>'
                ),
                ['button' => ['type' => [], 'class' => [], 'id' => []]]
            );
            ?>
        </p>
    </div>
<?php endif; ?>

<div class="integrazo_fwcrm_form-setup-title-row">
    <div>
        <p class="integrazo_fwcrm_form-section-title"><?php esc_html_e('Freshsales connections', 'crm-integration-freshworks-any-form'); ?></p>
        <p class="integrazo_fwcrm_form-section-subtitle"><?php esc_html_e('Each connection is one Freshsales account (its address and API key). Integrations in Setup add contacts or accounts through a connection.', 'crm-integration-freshworks-any-form'); ?></p>
    </div>
    <button type="button" id="integrazo_fwcrm_form-add-account-btn" class="integrazo_fwcrm_form-btn-primary">
        <?php esc_html_e('+ Add Connection', 'crm-integration-freshworks-any-form'); ?>
    </button>
</div>

<?php
// Display the connections table.
$integrazo_fwcrm_form_accounts_table = new integrazo_fwcrm_form_Accounts_Extend();
$integrazo_fwcrm_form_accounts_table->prepare_items(); // Prepare account table items
$integrazo_fwcrm_form_accounts_table->display();       // Display account table
?>

<?php
$integrazo_fwcrm_form_account_count = $integrazo_fwcrm_form_accounts_total + 1;

// Retrieve account ID and action if present
$integrazo_fwcrm_form_account_id     = null;
$integrazo_fwcrm_form_account_action = null;
if (isset($_GET['ac_action'], $_GET['ac_id'])) {
    // Verify the nonce if the required parameters are present.
    if (isset($_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'integrazo_fwcrm_form_edit_account_nonce')) {
        // Nonce is valid, proceed with the action.
        $integrazo_fwcrm_form_account_id     = intval($_GET['ac_id']);
        $integrazo_fwcrm_form_account_action = sanitize_text_field(wp_unslash($_GET['ac_action']));
    } else {
        // Handle invalid nonce.
        wp_die(
            esc_html__('Unauthorized request. Please try again.', 'crm-integration-freshworks-any-form')
        );
    }
}

// What the last failed save left (name, address, reason; never the API key). A failure that came from the Add / Edit
// Integration screen is shown there, not here.
$integrazo_fwcrm_form_auth_data = get_transient('integrazo_fwcrm_form_auth_data');
if (is_array($integrazo_fwcrm_form_auth_data) && isset($integrazo_fwcrm_form_auth_data['return_to']) && in_array($integrazo_fwcrm_form_auth_data['return_to'], ['wizard', 'edit'], true)) {
    $integrazo_fwcrm_form_auth_data = false;
}
if (!$integrazo_fwcrm_form_account_id && is_array($integrazo_fwcrm_form_auth_data)) {
    $integrazo_fwcrm_form_account_id = !empty($integrazo_fwcrm_form_auth_data['account_id']) ? absint($integrazo_fwcrm_form_auth_data['account_id']) : null;
}
// Initialize default variables
$integrazo_fwcrm_form_message      = '';
$integrazo_fwcrm_form_is_success   = null;
$integrazo_fwcrm_form_account_name = $integrazo_fwcrm_form_instance_url = '';
// Determine account details or handle error messages based on available data
if (is_array($integrazo_fwcrm_form_auth_data) && !empty($integrazo_fwcrm_form_auth_data['message'])) {
    // A failed save: the popup shows what was entered (not the key) and the reason.
    $integrazo_fwcrm_form_is_success   = false;
    $integrazo_fwcrm_form_account_name = isset($integrazo_fwcrm_form_auth_data['account_name']) ? $integrazo_fwcrm_form_auth_data['account_name'] : '';
    $integrazo_fwcrm_form_instance_url = isset($integrazo_fwcrm_form_auth_data['instance_url']) ? $integrazo_fwcrm_form_auth_data['instance_url'] : '';
    $integrazo_fwcrm_form_message      = $integrazo_fwcrm_form_auth_data['message'];
    integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_auth_data');
} elseif ($integrazo_fwcrm_form_account_id) {
    // Edit: fetch the account details (the API key is never read into the page).
    $integrazo_fwcrm_form_account_details = $integrazo_fwcrm_form_accountDBInstance->get_single_account_data($integrazo_fwcrm_form_account_id);
    $integrazo_fwcrm_form_account_name    = isset($integrazo_fwcrm_form_account_details['account_name']) ? $integrazo_fwcrm_form_account_details['account_name'] : '';
    $integrazo_fwcrm_form_instance_url    = isset($integrazo_fwcrm_form_account_details['instance_url']) ? $integrazo_fwcrm_form_account_details['instance_url'] : '';
} else {
    // Default account name if no account ID or auth data is provided
    /* translators: %s: sequence number of the new connection */
    $integrazo_fwcrm_form_account_name = sprintf(__('Account #%s', 'crm-integration-freshworks-any-form'), $integrazo_fwcrm_form_account_count);
}

// A failed or edit request opens the popup straight away; closing it then returns to a clean address.
$integrazo_fwcrm_form_auth_popup_autoshow  = ($integrazo_fwcrm_form_message || $integrazo_fwcrm_form_account_action) ? '1' : '0';
$integrazo_fwcrm_form_auth_popup_close_url = admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=connections');
?>

<!-- Add / edit connection popup. The field names, nonce and action are the ones the form has always posted. The API key box
     is always empty: when a connection is edited, an empty key keeps the saved one. -->
<div id="integrazo_fwcrm_form-auth-popupOverlay" class="integrazo_fwcrm_form-conn-modal-overlay" aria-hidden="true" data-auto-show="<?php echo esc_attr($integrazo_fwcrm_form_auth_popup_autoshow); ?>" data-close-url="<?php echo esc_url($integrazo_fwcrm_form_auth_popup_close_url); ?>">
    <form id="integrazo_fwcrm_form-auth-form" class="integrazo_fwcrm_form-conn-modal" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" role="dialog" aria-modal="true" aria-labelledby="integrazo_fwcrm_form-auth-modal-title" autocomplete="off">
        <?php wp_nonce_field('integrazo_fwcrm_form_account_authenticate', 'integrazo_fwcrm_form_account_authenticate_nonce'); ?>
        <input type="hidden" name="action" value="integrazo_fwcrm_form_account_authenticate">
        <?php if ($integrazo_fwcrm_form_account_id) : ?>
            <input type="hidden" name="account_id" value="<?php echo esc_attr($integrazo_fwcrm_form_account_id); ?>">
        <?php endif; ?>

        <div class="integrazo_fwcrm_form-conn-modal-head">
            <span class="integrazo_fwcrm_form-conn-modal-logo"><img src="<?php echo esc_url(INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/img/freshsales-logo.png'); ?>" alt=""></span>
            <h3 id="integrazo_fwcrm_form-auth-modal-title" data-add="<?php echo esc_attr__('Add connection', 'crm-integration-freshworks-any-form'); ?>" data-edit="<?php echo esc_attr__('Edit connection', 'crm-integration-freshworks-any-form'); ?>"><?php echo $integrazo_fwcrm_form_account_id ? esc_html__('Edit connection', 'crm-integration-freshworks-any-form') : esc_html__('Add connection', 'crm-integration-freshworks-any-form'); ?></h3>
            <button type="button" class="integrazo_fwcrm_form-conn-modal-close" id="integrazo_fwcrm_form-auth-close-btn" aria-label="<?php esc_attr_e('Close', 'crm-integration-freshworks-any-form'); ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>
            </button>
        </div>

        <div class="integrazo_fwcrm_form-conn-modal-body">
            <?php if ($integrazo_fwcrm_form_message) : ?>
                <div id="integrazo_fwcrm_form-auth-message" class="integrazo_fwcrm_form-auth-message <?php echo esc_attr($integrazo_fwcrm_form_is_success ? 'integrazo_fwcrm_form-auth-success' : 'integrazo_fwcrm_form-auth-error'); ?>" role="alert">
                    <?php echo esc_html($integrazo_fwcrm_form_message); ?>
                </div>
            <?php endif; ?>

            <div class="integrazo_fwcrm_form-conn-field">
                <label class="integrazo_fwcrm_form-conn-label" for="account_name">
                    <?php esc_html_e('Connection name', 'crm-integration-freshworks-any-form'); ?>
                    <span class="integrazo_fwcrm_form-help-icon-wrapper"><span class="integrazo_fwcrm_form-help-icon">?</span><div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('A unique name to identify this connection.', 'crm-integration-freshworks-any-form'); ?></span></div></span>
                </label>
                <div class="integrazo_fwcrm_form-conn-input-wrap">
                    <svg class="integrazo_fwcrm_form-conn-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"></path><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"></circle></svg>
                    <input type="text" id="account_name" name="account_name" value="<?php echo esc_attr($integrazo_fwcrm_form_account_name); ?>" data-default="<?php echo esc_attr(sprintf(/* translators: %s: sequence number of the new connection */ __('Account #%s', 'crm-integration-freshworks-any-form'), $integrazo_fwcrm_form_account_count)); ?>" maxlength="100" placeholder="<?php esc_attr_e('Enter your connection name', 'crm-integration-freshworks-any-form'); ?>" required>
                </div>
            </div>

            <div class="integrazo_fwcrm_form-conn-field">
                <label class="integrazo_fwcrm_form-conn-label" for="instance_url">
                    <?php esc_html_e('Account domain', 'crm-integration-freshworks-any-form'); ?>
                    <span class="integrazo_fwcrm_form-help-icon-wrapper"><span class="integrazo_fwcrm_form-help-icon">?</span><div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('The address of your Freshsales account, for example https://yourcompany.myfreshworks.com', 'crm-integration-freshworks-any-form'); ?></span></div></span>
                </label>
                <div class="integrazo_fwcrm_form-conn-input-wrap">
                    <svg class="integrazo_fwcrm_form-conn-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M2 12h20"></path><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
                    <input type="url" id="instance_url" name="instance_url" value="<?php echo esc_attr($integrazo_fwcrm_form_instance_url); ?>" placeholder="https://yourcompany.myfreshworks.com" required>
                </div>
            </div>

            <div class="integrazo_fwcrm_form-conn-field">
                <label class="integrazo_fwcrm_form-conn-label" for="api_key">
                    <?php esc_html_e('API key', 'crm-integration-freshworks-any-form'); ?>
                    <span class="integrazo_fwcrm_form-help-icon-wrapper"><span class="integrazo_fwcrm_form-help-icon">?</span><div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('In Freshsales open your profile → Settings → API Settings, and under “CRM API details” copy the API key. Do not use the keys listed under other sections.', 'crm-integration-freshworks-any-form'); ?></span></div></span>
                </label>
                <div class="integrazo_fwcrm_form-conn-input-wrap">
                    <svg class="integrazo_fwcrm_form-conn-input-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 2-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"></path></svg>
                    <input type="password" id="api_key" name="api_key" value="" autocomplete="new-password"
                        placeholder="<?php echo esc_attr($integrazo_fwcrm_form_account_id ? __('Leave empty to keep the saved key', 'crm-integration-freshworks-any-form') : __('Enter your API key', 'crm-integration-freshworks-any-form')); ?>"
                        data-placeholder-add="<?php esc_attr_e('Enter your API key', 'crm-integration-freshworks-any-form'); ?>"
                        data-placeholder-edit="<?php esc_attr_e('Leave empty to keep the saved key', 'crm-integration-freshworks-any-form'); ?>"
                        <?php echo $integrazo_fwcrm_form_account_id ? '' : 'required'; ?>>
                    <button type="button" class="integrazo_fwcrm_form-conn-key-toggle" aria-label="<?php esc_attr_e('Show or hide API key', 'crm-integration-freshworks-any-form'); ?>" aria-pressed="false">
                        <svg class="integrazo_fwcrm_form-eye-on" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        <svg class="integrazo_fwcrm_form-eye-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"></path><path d="M10.73 5.08A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-2.16 3.19"></path><path d="M6.61 6.61A17.5 17.5 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.39-1.61"></path><path d="m2 2 20 20"></path></svg>
                    </button>
                </div>
            </div>
        </div>

        <div class="integrazo_fwcrm_form-conn-modal-foot">
            <button type="button" class="integrazo_fwcrm_form-btn-secondary" id="integrazo_fwcrm_form-auth-cancel-btn"><?php esc_html_e('Cancel', 'crm-integration-freshworks-any-form'); ?></button>
            <button type="submit" class="integrazo_fwcrm_form-btn-primary" id="integrazo_fwcrm_form-auth-submit" name="save_auth"
                data-add-label="<?php echo esc_attr__('Save & test', 'crm-integration-freshworks-any-form'); ?>"
                data-edit-label="<?php echo esc_attr__('Save & test', 'crm-integration-freshworks-any-form'); ?>">
                <?php esc_html_e('Save & test', 'crm-integration-freshworks-any-form'); ?>
            </button>
        </div>
    </form>
</div>
