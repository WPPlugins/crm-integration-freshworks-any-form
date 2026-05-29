<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// Setup Tab Content
?>
<div id="integrazo_fwcrm_form-content-setup" class="integrazo_fwcrm_form-tab-content" style="display:none;">
    <span class="integrazo_fwcrm_form-span-header">
        <?php esc_html_e('Integration Details', 'crm-integration-freshworks-any-form'); ?>
    </span>
    <div class="integrazo_fwcrm_form-help-icon-wrapper">
        <span class="integrazo_fwcrm_form-help-icon">?</span>
        <div class="integrazo_fwcrm_form-help-tooltip">
            <p>
                <?php esc_html_e('Connect and manage integrations with Freshworks CRM from this page.', 'crm-integration-freshworks-any-form'); ?>
            </p>
        </div>
    </div>
    <?php
    $integrazo_fwcrm_form_message = get_transient('integrazo_fwcrm_form_setup_message');

    // If there is a message, display it as an admin notice.
    if ($integrazo_fwcrm_form_message) {
        echo '<div class="notice notice-success is-dismissible">
                 <p>' . esc_html($integrazo_fwcrm_form_message) . '</p>
               </div>';

        // Delete the transient after displaying the message.
        delete_transient('integrazo_fwcrm_form_setup_message');
    }
    // Display the setup table
    $integrazo_fwcrm_form_setup_list_table = new integrazo_fwcrm_form_Setup();
    $integrazo_fwcrm_form_setup_list_table->prepare_items(); // Prepare setup table items
    $integrazo_fwcrm_form_setup_list_table->display();       // Display setup table

    // Include banner file if exists
    $integrazo_fwcrm_form_banner_file = plugin_dir_path(__FILE__) . "banner.php";
    if (file_exists($integrazo_fwcrm_form_banner_file)) {
        if (!$session) {
            include $integrazo_fwcrm_form_banner_file;
        }
    }
    ?>
</div>

<?php
// Retrieve necessary data
$integrazo_fwcrm_form_form_group_list = $integrazo_fwcrm_form_formGroupIDInstance->getAllFormGroupID();
$integrazo_fwcrm_form_account_group_list = $integrazo_fwcrm_form_accountDBInstance->get_account_data();
$integrazo_fwcrm_form_integration_details = null;
$integrazo_fwcrm_form_setup_id = null;
$integrazo_fwcrm_form_field_mapping_json = null;

$integrazo_fwcrm_form_total_integration_count = "Integration #" . intval($integrazo_fwcrm_form_fieldMappingDBInstance->getFieldMappingTotalCount() + 1);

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
