<?php
// Exit if accessed directly to ensure security.
if (!defined('ABSPATH')) {
    exit;
}
// Sanitize and validate the setup ID from the GET request
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$integrazo_fwcrm_form_setup_id = isset($_GET['setup_id']) ? intval($_GET['setup_id']) : 0;
// Fetch integration details using the sanitized setup ID
$integrazo_fwcrm_form_integration_details = $integrazo_fwcrm_form_FieldMappingDBInstance->get_mapping($integrazo_fwcrm_form_setup_id);
if ($integrazo_fwcrm_form_integration_details) {
    $integrazo_fwcrm_form_formFieldsInstance = new integrazo_fwcrm_form_FormFields();
    try {
        $integrazo_fwcrm_form_integration_name   = $integrazo_fwcrm_form_integration_details->integration_name;
        $integrazo_fwcrm_form_module_name        = $integrazo_fwcrm_form_integration_details->module_name;
        $integrazo_fwcrm_form_record_action      = $integrazo_fwcrm_form_integration_details->record_action;
        $integrazo_fwcrm_form_field_mapping_json = $integrazo_fwcrm_form_integration_details->field_mapping;
        $integrazo_fwcrm_form_form_group_id      = (int) $integrazo_fwcrm_form_integration_details->form_group_id;
        $integrazo_fwcrm_form_form_id            = (string) $integrazo_fwcrm_form_integration_details->form_id;

        $integrazo_fwcrm_form_form_value = $integrazo_fwcrm_form_form_group_id . '_' . $integrazo_fwcrm_form_form_id;
        $integrazo_fwcrm_form_account_id = $integrazo_fwcrm_form_integration_details->account_id;
        $integrazo_fwcrm_form_crm_field_list = ['fields' => []];
        $integrazo_fwcrm_form_form_fields = $integrazo_fwcrm_form_formFieldsInstance->getFormFields($integrazo_fwcrm_form_form_group_id, $integrazo_fwcrm_form_form_id);
        $integrazo_fwcrm_form_conn_issue = '';
        // The connection of the integration
        $integrazo_fwcrm_form_account_details = $integrazo_fwcrm_form_accountDBInstance->get_single_account_data($integrazo_fwcrm_form_account_id);
        if ($integrazo_fwcrm_form_account_details) {
            $integrazo_fwcrm_form_instance = new integrazo_fwcrm_form_API($integrazo_fwcrm_form_account_details["instance_url"], $integrazo_fwcrm_form_account_details["api_key"], (int) ($integrazo_fwcrm_form_account_details["account_id"] ?? 0));
            $integrazo_fwcrm_form_crm_field_list = $integrazo_fwcrm_form_instance->get_module_fields($integrazo_fwcrm_form_module_name);
            //
            if (isset($integrazo_fwcrm_form_crm_field_list['error']) || empty($integrazo_fwcrm_form_crm_field_list['fields'])) {
                // Freshsales could not be read (for example the API key is rejected): the Edit screen still opens, on Step 1,
                // with the reason next to the connection. Steps 2-3 need the Freshsales fields, so the saved mapping is
                // not built and nothing saved is changed.
                $integrazo_fwcrm_form_reply_code = isset($integrazo_fwcrm_form_crm_field_list['code']) ? (string) $integrazo_fwcrm_form_crm_field_list['code'] : '';
                if (in_array($integrazo_fwcrm_form_reply_code, ['INVALID_API_KEY', 'FORBIDDEN'], true) || integrazo_fwcrm_form_API::is_key_flagged((int) $integrazo_fwcrm_form_account_id)) {
                    $integrazo_fwcrm_form_conn_issue = __('Freshsales no longer accepts the API key of this connection, so the fields cannot be loaded. Click Edit connection below and enter a valid API key, then open this integration again. Your saved settings are not changed.', 'crm-integration-freshworks-any-form');
                } else {
                    $integrazo_fwcrm_form_conn_issue = sprintf(
                        /* translators: %s: the reason Freshsales could not be read */
                        __('The Freshsales fields could not be loaded: %s Check the connection, then open this integration again. Your saved settings are not changed.', 'crm-integration-freshworks-any-form'),
                        isset($integrazo_fwcrm_form_crm_field_list['error']) ? (string) $integrazo_fwcrm_form_crm_field_list['error'] : integrazo_fwcrm_form_fields_error_text($integrazo_fwcrm_form_crm_field_list)
                    );
                }
                $integrazo_fwcrm_form_crm_field_list = ['fields' => []];
            } else {
                $integrazo_fwcrm_form_crm_field_list = integrazo_fwcrm_form_categorizeCrmFields($integrazo_fwcrm_form_crm_field_list);
            }
        } else {
            $integrazo_fwcrm_form_conn_issue = __('The connection this integration used was removed. Choose another connection below. Your saved settings are not changed.', 'crm-integration-freshworks-any-form');
        }
        // The saved integration, its form fields and the Freshsales fields, for the wizard (integrazo_fwcrm_form-wizard.js fills the
        // screen from them when it starts). On a page load they are inline `var`s, as before; for the view endpoint they
        // travel in the reply.
        integrazo_fwcrm_form_view_vars('integrazo_fwcrm_form-existing-mapping', [
            'setupID'              => $integrazo_fwcrm_form_setup_id,
            'formFieldList'        => $integrazo_fwcrm_form_form_fields,
            'crmFieldList'         => $integrazo_fwcrm_form_crm_field_list,
            'existingFieldMapping' => $integrazo_fwcrm_form_field_mapping_json,
            'record_action'        => $integrazo_fwcrm_form_record_action,
            'filterCriteria'       => isset($integrazo_fwcrm_form_integration_details->filter_criteria) ? $integrazo_fwcrm_form_integration_details->filter_criteria : null,
            'integrazo_fwcrm_form_connection_issue' => '' !== $integrazo_fwcrm_form_conn_issue,
        ]);

        // Edit integration: the full-page wizard (setup-wizard.php) with the saved values chosen.
        $integrazo_fwcrm_form_wizard_mode = 'edit';
        include plugin_dir_path(__FILE__) . 'setup-wizard.php';
    } catch (Throwable $e) {
        return;
    }
}
