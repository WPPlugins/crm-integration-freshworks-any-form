<?php

// Define the plugin directory constant if not already defined
if (!defined('INTEGRAZO_FWCRM_FORM_PLUGIN_DIR')) {
    define('INTEGRAZO_FWCRM_FORM_PLUGIN_DIR', plugin_dir_path(__FILE__));
}

// Include all necessary files
require_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'src/db/fw-account.php';
require_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'src/db/fw-field-mapping.php';
require_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'src/db/fw-error-log.php';
require_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'src/forms/form-fields.php';
require_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'src/forms/form-group-ids.php';
require_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'src/forms/form-name.php';
require_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'src/forms/id-mapping.php';
require_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/function/util.php';
require_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'src/product/fw-crm.php';
