<?php
// Exit if accessed directly to ensure security.
if (!defined('ABSPATH')) {
    exit;
}

// Add integration: the full-page wizard (setup-wizard.php) with nothing chosen yet.
$integrazo_fwcrm_form_wizard_mode       = 'add';
/* translators: %d: sequence number of the new integration */
$integrazo_fwcrm_form_integration_name  = sprintf(__('Integration #%d', 'crm-integration-freshworks-any-form'), $integrazo_fwcrm_form_FieldMappingDBInstance->getFieldMappingTotalCount() + 1);
$integrazo_fwcrm_form_form_value        = '';
$integrazo_fwcrm_form_account_id        = '';
$integrazo_fwcrm_form_module_name       = '';
$integrazo_fwcrm_form_record_action     = 'add_ignore_existing';

include plugin_dir_path(__FILE__) . 'setup-wizard.php';
