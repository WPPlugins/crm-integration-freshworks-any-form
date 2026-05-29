<?php
if (! defined('ABSPATH')) {
    exit;
}
// Account Tab Content
?>
<div id="integrazo_fwcrm_form-content-accounts" class="integrazo_fwcrm_form-tab-content" style="display:none;">

    <span class="integrazo_fwcrm_form-span-header"><?php esc_html_e('Freshsales Account', 'crm-integration-freshworks-any-form'); ?></span>

    <div class="integrazo_fwcrm_form-help-icon-wrapper">
        <span class="integrazo_fwcrm_form-help-icon">?</span>
        <div class="integrazo_fwcrm_form-help-tooltip">
            <p>Connect and manage your Freshworks CRM accounts from this page.</p>
        </div>
    </div>

<?php if ($integrazo_fwcrm_form_accountDBInstance->get_total_accounts() == 0) : ?>

<div class="notice notice-error">
    <p>
        <?php
        echo wp_kses(
            __('Start by clicking <b>Add Account</b>. After connecting your Freshsales account, continue to the Setup tab to create integrations.', 'crm-integration-freshworks-any-form'),
            array( 'b' => array() )
        );
    ?>
    </p>
</div>

<?php endif; ?>

    <?php
    $integrazo_fwcrm_form_message = get_transient('integrazo_fwcrm_form_account_message');
// If there is a message, display it as an admin notice.
if ($integrazo_fwcrm_form_message) {
    echo '<div class="notice notice-success is-dismissible">
                    <p>' . esc_html($integrazo_fwcrm_form_message) . '</p>
                  </div>';

    // Delete the transient after displaying the message.
    delete_transient('integrazo_fwcrm_form_account_message');
} ?>
    <?php
// Add a nonce field for security
wp_nonce_field('integrazo_fwcrm_form_account_form_action', 'integrazo_fwcrm_form_account_form_action_nonce');
?>
    <input type="hidden" name="page" value="crm-integration-freshworks-any-form">
    <input type="hidden" name="tab" value="account">
    <?php
// Display the accounts table.
$integrazo_fwcrm_form_accounts_table = new integrazo_fwcrm_form_Accounts();
$integrazo_fwcrm_form_accounts_table->prepare_items(); // Prepare account table items
$integrazo_fwcrm_form_accounts_table->display();       // Display account table

if (!$session) {
    include "other-plugins.php";
}

?>
    </form>
</div>

<?php

$integrazo_fwcrm_form_account_count = $integrazo_fwcrm_form_accountDBInstance->get_total_accounts() + 1;

// Retrieve account ID and action if present
$integrazo_fwcrm_form_account_id = null;
$integrazo_fwcrm_form_account_action = null;
if (
    isset($_GET['page'], $_GET['tab'], $_GET['ac_action'], $_GET['ac_id']) &&
    $_GET['page'] === 'crm-integration-freshworks-any-form' &&
    $_GET['tab'] === 'accounts' &&
    $_GET['ac_action'] === 'edit'
) {
    // Verify the nonce if the required parameters are present.
    if (isset($_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'integrazo_fwcrm_form_edit_account_nonce')) {

        // Nonce is valid, proceed with the action.
        $integrazo_fwcrm_form_account_id = intval($_GET['ac_id']);
        $integrazo_fwcrm_form_account_action = sanitize_text_field(wp_unslash($_GET['ac_action']));

        // Your logic here.
    } else {
        // Handle invalid nonce.
        wp_die(
            esc_html__('Security verification failed. Please try again.', 'crm-integration-freshworks-any-form')
        );
    }
}


// Get authentication data from transient
$integrazo_fwcrm_form_auth_data = get_transient('integrazo_fwcrm_form_auth_data');

// Initialize default variables
$integrazo_fwcrm_form_message = '';
$integrazo_fwcrm_form_is_success = null;
$integrazo_fwcrm_form_account_name = $integrazo_fwcrm_form_instance_url = $integrazo_fwcrm_form_api_key = '';

// Determine account details or handle error messages based on available data
if ($integrazo_fwcrm_form_account_id) {
    if ($integrazo_fwcrm_form_auth_data) {
        $integrazo_fwcrm_form_is_success = false;
        $integrazo_fwcrm_form_account_name = $integrazo_fwcrm_form_auth_data['account_name'] ?? '';
        $integrazo_fwcrm_form_instance_url = $integrazo_fwcrm_form_auth_data['instance_url'] ?? '';
        $integrazo_fwcrm_form_api_key = $integrazo_fwcrm_form_auth_data['api_key'] ?? '';
        $integrazo_fwcrm_form_message = $integrazo_fwcrm_form_auth_data['message'] ?? '';
        delete_transient('integrazo_fwcrm_form_auth_data');
    } else {
        // Fetch account details based on account ID
        $integrazo_fwcrm_form_account_details = $integrazo_fwcrm_form_accountDBInstance->get_single_account_data($integrazo_fwcrm_form_account_id);
        $integrazo_fwcrm_form_account_name = $integrazo_fwcrm_form_account_details['account_name'] ?? '';
        $integrazo_fwcrm_form_instance_url = $integrazo_fwcrm_form_account_details['instance_url'] ?? '';
        $integrazo_fwcrm_form_api_key = $integrazo_fwcrm_form_account_details['api_key'] ?? '';
    }
} elseif ($integrazo_fwcrm_form_auth_data) {
    // If no account ID but auth data is present, use auth data
    $integrazo_fwcrm_form_is_success = false;
    $integrazo_fwcrm_form_account_name = $integrazo_fwcrm_form_auth_data['account_name'] ?? '';
    $integrazo_fwcrm_form_instance_url = $integrazo_fwcrm_form_auth_data['instance_url'] ?? '';
    $integrazo_fwcrm_form_api_key = $integrazo_fwcrm_form_auth_data['api_key'] ?? '';
    $integrazo_fwcrm_form_message = $integrazo_fwcrm_form_auth_data['message'] ?? '';
    delete_transient('integrazo_fwcrm_form_auth_data');
} else {
    // Default account name if no account ID or auth data is provided
    $integrazo_fwcrm_form_account_name = 'Account #' . $integrazo_fwcrm_form_account_count;
}
?>

<?php
if ($integrazo_fwcrm_form_message || $integrazo_fwcrm_form_account_action) {
    wp_add_inline_script(
        'integrazo_fwcrm_form-home-js',
        'jQuery(document).ready(function() { jQuery("#integrazo_fwcrm_form-auth-popupOverlay").addClass("show"); });'
    );
}
?>


<!-- Popup Overlay -->
<div id="integrazo_fwcrm_form-auth-popupOverlay" class="integrazo_fwcrm_form-auth-popup-overlay">
    <div class="integrazo_fwcrm_form-auth-popup-content">
        <span class="integrazo_fwcrm_form-auth-close" onclick="window.location.href='<?php echo esc_url(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=accounts')); ?>'">&times;</span>
        <h3 class="integrazo_fwcrm_form-auth-popup-title"><?php esc_html_e('Account Setup', 'crm-integration-freshworks-any-form'); ?></h3>
        <form class="integrazo_fwcrm_form-auth-form" id="integrazo_fwcrm_form-auth-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <?php wp_nonce_field('integrazo_fwcrm_form_account_authenticate', 'integrazo_fwcrm_form_account_authenticate_nonce'); ?>
            <input type="hidden" name="action" value="integrazo_fwcrm_form_account_authenticate">
            <?php if ($integrazo_fwcrm_form_account_id) : ?>
                <input type="hidden" name="account_id" value="<?php echo esc_attr($integrazo_fwcrm_form_account_id); ?>">
            <?php endif; ?>
            <?php if ($integrazo_fwcrm_form_message) : ?>
                <div id="integrazo_fwcrm_form-auth-message" class="integrazo_fwcrm_form-auth-message <?php echo $integrazo_fwcrm_form_is_success ? 'integrazo_fwcrm_form-auth-success' : 'integrazo_fwcrm_form-auth-error'; ?>">
                    <?php echo esc_html($integrazo_fwcrm_form_message); ?>
                </div>
            <?php endif; ?>

            <label for="account_name" class="integrazo_fwcrm_form-auth-label"><?php esc_html_e('Account Name', 'crm-integration-freshworks-any-form'); ?><span> *</span>
                <div class="integrazo_fwcrm_form-help-icon-wrapper">
                    <span class="integrazo_fwcrm_form-help-icon">?</span>
                    <div class="integrazo_fwcrm_form-help-tooltip">
                        <div class="page-title" style="text-decoration: underline;">Account Name</div>
                        <p>A unique name to identify this account.</p>
                    </div>
                </div>
            </label>
            <input type="text" value="<?php echo esc_attr($integrazo_fwcrm_form_account_name); ?>" id="account_name" name="account_name" class="integrazo_fwcrm_form-auth-input integrazo_fwcrm_form-setup-fm-mandatory" placeholder="<?php esc_attr_e('Enter account name', 'crm-integration-freshworks-any-form'); ?>" required>

            <label for="instance_url" class="integrazo_fwcrm_form-auth-label"><?php esc_html_e('Instance URL', 'crm-integration-freshworks-any-form'); ?><span> *</span>
                <div class="integrazo_fwcrm_form-help-icon-wrapper">
                    <span class="integrazo_fwcrm_form-help-icon">?</span>
                    <div class="integrazo_fwcrm_form-help-tooltip">
                        <div class="page-title" style="text-decoration: underline;">Instance URL</div>
                        <p>If you're unsure of your Freshworks CRM instance URL, log in to your Freshsales account. You can find the URL in your browser's address bar, typically formatted as https://yourcompanyname.myfreshworks.com. Replace 'yourcompanyname' with your specific instance name.</p>
                    </div>
                </div>
            </label>
            <input type="text" value="<?php echo esc_attr($integrazo_fwcrm_form_instance_url); ?>" id="instance_url" name="instance_url" class="integrazo_fwcrm_form-auth-input integrazo_fwcrm_form-setup-fm-mandatory" placeholder="<?php esc_attr_e('Enter your account instance URL', 'crm-integration-freshworks-any-form'); ?>" required>


            <label for="api_key" class="integrazo_fwcrm_form-auth-label"><?php esc_html_e('API Key', 'crm-integration-freshworks-any-form'); ?><span> *</span>
                <div class="integrazo_fwcrm_form-help-icon-wrapper">
                    <span class="integrazo_fwcrm_form-help-icon">?</span>
                    <div class="integrazo_fwcrm_form-help-tooltip">
                        <div class="page-title" style="text-decoration: underline;">API Key</div>
                        <p>Enter your Freshworks CRM API key to enable integration. You can generate or locate your API key by logging into your Freshsales account, navigating to the API settings under your profile or account settings, and copying the key provided.</p>
                    </div>
                </div>
            </label>
            <input type="password" value="<?php echo esc_attr($integrazo_fwcrm_form_api_key); ?>" id="api_key" name="api_key" class="integrazo_fwcrm_form-auth-input integrazo_fwcrm_form-setup-fm-mandatory" placeholder="<?php esc_attr_e('Enter your account API key', 'crm-integration-freshworks-any-form'); ?>" required>


            <div class="integrazo_fwcrm_form-auth-button-container">
                <button type="submit" class="integrazo_fwcrm_form-auth-button" name="<?php echo $integrazo_fwcrm_form_account_id ? 'save_reauth' : 'save_auth'; ?>">
                    <?php echo $integrazo_fwcrm_form_account_id ? esc_html__('Save & Re-auth', 'crm-integration-freshworks-any-form') : esc_html__('Authenticate', 'crm-integration-freshworks-any-form'); ?>
                </button>
            </div>

        </form>
    </div>
</div>
