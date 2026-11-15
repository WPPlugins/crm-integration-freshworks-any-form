<?php
// Exit if accessed directly.
if (! defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

/*
 * Include core functionality files.
 */
require_once(INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/class-includes.php');
include_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/function/common-actions.php';
include_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'src/forms/forms.php';
include_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'src/product/action.php';
include_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/extend/extend.php';
include_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/admin/admin.php';
include_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/function/datetime.php';
include_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/function/license-check.php';
include_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/function/session-notice.php';
include_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/function/ui-helpers.php';
include_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/function/view-endpoint.php';
