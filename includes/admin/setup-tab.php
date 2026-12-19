<?php
// Exit if accessed directly to ensure security.
if (!defined('ABSPATH')) {
    exit;
}

?>
<div id="integrazo_fwcrm_form-content-setup" class="integrazo_fwcrm_form-tab-content">
    <?php
    // The saved / deleted message is shown as a toast (integrazo_fwcrm_form-alerts.js) instead of a WordPress admin notice.
    $integrazo_fwcrm_form_message = get_transient('integrazo_fwcrm_form_setup_message');
    $integrazo_fwcrm_form_fail    = get_transient('integrazo_fwcrm_form_setup_fail'); // an action of the list that did not work (rename, duplicate, bulk...)
    // A connection added from the wizard here (Add connection popup): its saved / failed message is shown here too.
    if (!$integrazo_fwcrm_form_message) {
        $integrazo_fwcrm_form_message = get_transient('integrazo_fwcrm_form_account_message');
        integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_account_message');
    }
    if (!$integrazo_fwcrm_form_fail) {
        $integrazo_fwcrm_form_fail = get_transient('integrazo_fwcrm_form_account_error');
        integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_account_error');
    }
    if ($integrazo_fwcrm_form_message || $integrazo_fwcrm_form_fail) {
        integrazo_fwcrm_form_view_data('integrazo_fwcrm_form-setup-js', 'integrazo_fwcrm_form_setup_notice', $integrazo_fwcrm_form_fail ? ['message' => $integrazo_fwcrm_form_fail, 'type' => 'failed'] : ['message' => $integrazo_fwcrm_form_message]);
        integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_setup_message');
        integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_setup_fail');
    }

    $integrazo_fwcrm_form_setup_total_count = (int) $integrazo_fwcrm_form_FieldMappingDBInstance->getFieldMappingTotalCount();
    $integrazo_fwcrm_form_has_connection    = (int) $integrazo_fwcrm_form_accountDBInstance->get_total_accounts() > 0;
    $integrazo_fwcrm_form_connections_url   = admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=connections');
    ?>

    <!-- The Add / Edit integration wizard opens as a popup over this list (integrazo_fwcrm_form_showIntegrationForm()). -->
    <div id="integrazo_fwcrm_form-setup-listing">
        <div class="integrazo_fwcrm_form-setup-title-row">
            <div>
                <div class="integrazo_fwcrm_form-page-heading-row">
                    <span class="integrazo_fwcrm_form-page-heading-bar" aria-hidden="true"></span>
                    <h1 class="integrazo_fwcrm_form-page-title"><?php esc_html_e('Setup', 'crm-integration-freshworks-any-form'); ?></h1>
                </div>
                <p class="integrazo_fwcrm_form-page-subtitle"><?php esc_html_e('Connect a form to Freshsales. Every new submission is sent to the Freshsales module you choose (Contacts or Accounts).', 'crm-integration-freshworks-any-form'); ?></p>
            </div>
            <button type="button" id="integrazo_fwcrm_form-setup-add-btn" class="integrazo_fwcrm_form-btn-primary<?php echo $integrazo_fwcrm_form_setup_total_count === 0 ? ' integrazo_fwcrm_form-hidden' : ''; ?>">
                <?php esc_html_e('+ Add Integration', 'crm-integration-freshworks-any-form'); ?>
            </button>
        </div>

        <?php if ($integrazo_fwcrm_form_setup_total_count === 0) : ?>
            <div class="integrazo_fwcrm_form-empty-page">
                <div class="integrazo_fwcrm_form-empty-hero">
                    <span class="integrazo_fwcrm_form-empty-icon" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                    </span>
                    <h2 class="integrazo_fwcrm_form-empty-title"><?php esc_html_e('Connect your first form to Freshsales', 'crm-integration-freshworks-any-form'); ?></h2>
                    <p class="integrazo_fwcrm_form-empty-body"><?php esc_html_e('Send every new form submission to Freshsales as a contact or an account. Set up your first integration in about two minutes.', 'crm-integration-freshworks-any-form'); ?></p>
                    <button type="button" class="integrazo_fwcrm_form-btn-primary integrazo_fwcrm_form-setup-empty-add">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"></path><path d="M5 12h14"></path></svg>
                        <?php esc_html_e('Add Integration', 'crm-integration-freshworks-any-form'); ?>
                    </button>
                </div>

                <ol class="integrazo_fwcrm_form-empty-steps">
                    <li class="integrazo_fwcrm_form-empty-step">
                        <div class="integrazo_fwcrm_form-empty-step-head">
                            <span class="integrazo_fwcrm_form-empty-step-num">1</span>
                            <span class="integrazo_fwcrm_form-empty-step-tag"><?php esc_html_e('Account + key', 'crm-integration-freshworks-any-form'); ?></span>
                        </div>
                        <span class="integrazo_fwcrm_form-empty-step-title"><?php esc_html_e('Connect Freshsales', 'crm-integration-freshworks-any-form'); ?></span>
                        <span class="integrazo_fwcrm_form-empty-step-text"><?php esc_html_e('Enter your Freshsales account address and the CRM API key from your API Settings.', 'crm-integration-freshworks-any-form'); ?></span>
                    </li>
                    <li class="integrazo_fwcrm_form-empty-step">
                        <div class="integrazo_fwcrm_form-empty-step-head">
                            <span class="integrazo_fwcrm_form-empty-step-num">2</span>
                            <span class="integrazo_fwcrm_form-empty-step-tag"><?php esc_html_e('Any form', 'crm-integration-freshworks-any-form'); ?></span>
                        </div>
                        <span class="integrazo_fwcrm_form-empty-step-title"><?php esc_html_e('Map your form fields', 'crm-integration-freshworks-any-form'); ?></span>
                        <span class="integrazo_fwcrm_form-empty-step-text"><?php esc_html_e('Pick a form and match each of its fields to a Freshsales field.', 'crm-integration-freshworks-any-form'); ?></span>
                    </li>
                    <li class="integrazo_fwcrm_form-empty-step">
                        <div class="integrazo_fwcrm_form-empty-step-head">
                            <span class="integrazo_fwcrm_form-empty-step-num">3</span>
                            <span class="integrazo_fwcrm_form-empty-step-tag"><?php esc_html_e('Test record', 'crm-integration-freshworks-any-form'); ?></span>
                        </div>
                        <span class="integrazo_fwcrm_form-empty-step-title"><?php esc_html_e('Test and go live', 'crm-integration-freshworks-any-form'); ?></span>
                        <span class="integrazo_fwcrm_form-empty-step-text"><?php esc_html_e('Send a sample record to Freshsales, check it, then switch the integration on.', 'crm-integration-freshworks-any-form'); ?></span>
                    </li>
                </ol>
            </div>
        <?php else : ?>
            <?php
            // Display the setup table (filter bar, table and pagination footer).
            $integrazo_fwcrm_form_setup_list_table = new integrazo_fwcrm_form_Setup_Extend();
            $integrazo_fwcrm_form_setup_list_table->prepare_items(); // Prepare setup table items
            $integrazo_fwcrm_form_setup_list_table->display();       // Display setup table
            ?>
        <?php endif; ?>
    </div>
</div>

<?php
// Retrieve necessary data
$integrazo_fwcrm_form_form_group_list = $integrazo_fwcrm_form_FormGroupIDInstance->getAllFormGroupID();
$integrazo_fwcrm_form_account_group_list = $integrazo_fwcrm_form_accountDBInstance->get_account_data();
$integrazo_fwcrm_form_integration_details = null;
$integrazo_fwcrm_form_setup_id = null;
$integrazo_fwcrm_form_field_mapping_json = null;

/* translators: %d: sequence number of the new integration */
$integrazo_fwcrm_form_total_integration_count = sprintf(__('Integration #%d', 'crm-integration-freshworks-any-form'), intval($integrazo_fwcrm_form_FieldMappingDBInstance->getFieldMappingTotalCount() + 1));

if (isset($_GET['action'], $_GET['setup_id']) && $_GET['action'] === 'edit' && !empty($_GET['setup_id'])) {

    // Check and verify nonce only if necessary parameters are present
    if (isset($_GET['_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'edit_setup_nonce')) {
        $integrazo_fwcrm_form_setup_existing_file = plugin_dir_path(__FILE__) . "setup-existing.php";
        if (file_exists($integrazo_fwcrm_form_setup_existing_file)) {
            include $integrazo_fwcrm_form_setup_existing_file;
        } else {
            wp_die(
                esc_html__('The requested file does not exist. Please contact the administrator.', 'crm-integration-freshworks-any-form')
            );
        }
    } else {
        // Handle invalid nonce
        wp_die(
            esc_html__('Unauthorized request. Please try again.', 'crm-integration-freshworks-any-form')
        );
    }
} else {
    $integrazo_fwcrm_form_setup_new_file = plugin_dir_path(__FILE__) . "setup-new.php";
    if (file_exists($integrazo_fwcrm_form_setup_new_file)) {
        include $integrazo_fwcrm_form_setup_new_file;
    } else {
        wp_die(
            esc_html__('The requested file does not exist. Please contact the administrator.', 'crm-integration-freshworks-any-form')
        );
    }
}
?>
