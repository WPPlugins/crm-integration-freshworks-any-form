<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

/**
 * Handles AJAX requests for integration setup and field mapping.
 */
function integrazo_fwcrm_form_handle_request()
{
    if (! current_user_can('manage_options')) {
        wp_send_json_error([ 'error' => esc_html__('Insufficient permissions.', 'crm-integration-freshworks-any-form') ]);
        return;
    }

    // Verify nonce for security
    if (!isset($_POST['security']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), 'field_mapping_nonce')) {
        wp_send_json_error(['error' => __('Security check failed: Invalid or expired nonce. Please refresh the page and try again.', 'crm-integration-freshworks-any-form')]);
        wp_die();
    }

    $integrazo_fwcrm_form_accountDBInstance = new integrazo_fwcrm_form_Account_Table();
    $integrazo_fwcrm_form_formFieldsInstance = new integrazo_fwcrm_form_FormFields();
    $integrazo_fwcrm_form_fieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();
    $session = integrazo_fwcrm_form_is_valid_key();
    try {
        // Retrieve and sanitize data from AJAX request
        $integration_name = isset($_POST['integration_name']) ? sanitize_text_field(wp_unslash($_POST['integration_name'])) : null;
        $form_value = isset($_POST['form_value']) ? sanitize_text_field(wp_unslash($_POST['form_value'])) : null;
        $account_id = isset($_POST['account_id']) ? sanitize_text_field(wp_unslash($_POST['account_id'])) : null;

        $module_api_name = isset($_POST['module_api_name']) ? sanitize_text_field(wp_unslash($_POST['module_api_name'])) : null;
        $field_mapping = isset($_POST['field_mapping']) ? sanitize_textarea_field(wp_unslash($_POST['field_mapping'])) : null;
        if ($field_mapping === '') {
            $field_mapping = null;
        }

        $record_action = isset($_POST['record_action']) ? sanitize_text_field(wp_unslash($_POST['record_action'])) : null;
        $integration_id = isset($_POST['setup_id']) ? sanitize_text_field(wp_unslash($_POST['setup_id'])) : null;
        if ($integration_id === '') {
            $integration_id = null;
        }
        // A new integration always has an action: the wizard sends one, a request without it means "add".
        if (null === $integration_id && ($record_action === null || $record_action === '')) {
            $record_action = 'add_ignore_existing';
        }

        $filter_criteria = isset($_POST['filter_Criteria']) ? sanitize_text_field(wp_unslash($_POST['filter_Criteria'])) : null;
        if ('' === $filter_criteria) {
            $filter_criteria = null;
        }

        $action_key = isset($_POST['action_key']) ? sanitize_text_field(wp_unslash($_POST['action_key'])) : null;
        // Parse the $form_value to extract form group ID and form ID
        $form_group_id = 0;
        $form_id = 0;

        if (!empty($form_value) && strpos($form_value, '_') !== false) {
            $form_parts = explode('_', $form_value, 2); // Limit the explode to 2 parts for safety
            $form_group_id = isset($form_parts[0]) ? intval($form_parts[0]) : 0;
            $form_id = isset($form_parts[1]) ? (string)$form_parts[1] : '';
        }
    } catch (Throwable $e) {
        wp_send_json_error(['error' => $e->getMessage()]);
        wp_die();
    }

    // Retrieve account details
    $account_details = $integrazo_fwcrm_form_accountDBInstance->get_single_account_data($account_id);
    if ($account_details) {
        $instance = new integrazo_fwcrm_form_API($account_details["instance_url"], $account_details["api_key"], (int) $account_id);

        try {
            // Handle actions based on action key
            switch ($action_key) {
                case 'get_field':
                    $crm_field_list = $instance->get_module_fields($module_api_name);
                    $form_fields = $integrazo_fwcrm_form_formFieldsInstance->getFormFields($form_group_id, $form_id);
                    if (isset($crm_field_list['error']) || empty($crm_field_list['fields'])) {
                        wp_send_json_error(['error' => integrazo_fwcrm_form_fields_error_text($crm_field_list)]);
                        wp_die();
                    } else {
                        $crm_field_list = integrazo_fwcrm_form_categorizeCrmFields($crm_field_list);
                        wp_send_json_success([
                            'message' => __('Module fields retrieved successfully', 'crm-integration-freshworks-any-form'),
                            'crm_fields' => $crm_field_list,
                            'form_fields' => $form_fields
                        ]);
                    }
                    break;

                case 'test_connection':
                    // Test connection (wizard step 1 and the Connections list): asks Freshsales for the fields of the Contacts
                    // module to prove the address and API key work right now. Nothing is saved or changed.
                    $reply = $instance->check_authentication('contacts');
                    if (is_array($reply) && !empty($reply['fields'])) {
                        integrazo_fwcrm_form_API::clear_key_flag((int) $account_id);
                        wp_send_json_success([
                            'message' => sprintf(
                                /* translators: %s: connection name */
                                __('Connected to Freshsales (%s).', 'crm-integration-freshworks-any-form'),
                                isset($account_details['account_name']) ? $account_details['account_name'] : ''
                            ),
                            'banner' => integrazo_fwcrm_form_reconnect_notice_html(),
                        ]);
                    }
                    wp_send_json_error(['error' => integrazo_fwcrm_form_fields_error_text($reply)]);
                    break;

                case 'test_run':
                    // Wizard "Test run": sends one real record from sample values typed in the popup, using the mapping as
                    // it is on screen (not necessarily saved yet). Nothing is saved; the run is logged under the "Test" status.
                    // Test run is free. On a Free site the Pro parts (premium / custom fields, tags, attachment, the "Add or
                    // update" action) are left out of the test record.
                    $skipped_note = '';
                    if (!$session) {
                        $skip_reasons = integrazo_fwcrm_form_FieldMapping::get_pro_feature_reasons($field_mapping, $record_action, is_null($integration_id) ? 0 : (int) $integration_id);
                        if (!empty($skip_reasons)) {
                            $decoded_mapping = json_decode((string) $field_mapping, true);
                            foreach ($skip_reasons as $skip_reason) {
                                if (integrazo_fwcrm_form_FieldMapping::KEY_RECORD_ACTION === $skip_reason['key']) {
                                    $record_action = 'add_ignore_existing';
                                } elseif (is_array($decoded_mapping)) {
                                    unset($decoded_mapping[$skip_reason['key']]);
                                }
                            }
                            $field_mapping = is_array($decoded_mapping) && !empty($decoded_mapping) ? wp_json_encode($decoded_mapping) : null;
                            /* translators: %s: comma-separated Pro features that were left out of the test record */
                            $skipped_note = sprintf(__('Pro fields were skipped (%s). Activate your Pro license to include them.', 'crm-integration-freshworks-any-form'), integrazo_fwcrm_form_FieldMapping::describe_pro_reasons($skip_reasons));
                        }
                    }
                    if (empty($field_mapping) || empty($module_api_name)) {
                        wp_send_json_error(['error' => __('Fill in the field mapping first.', 'crm-integration-freshworks-any-form')]);
                    }
                    $test_values = [];
                    // JSON of sample values; each decoded value is sanitized below, so the raw string is decoded first.
                    $test_raw = isset($_POST['test_data']) ? json_decode(wp_unslash($_POST['test_data']), true) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified at the top; every value is sanitized below.
                    if (is_array($test_raw)) {
                        foreach ($test_raw as $test_key => $test_value) {
                            if (is_scalar($test_value)) {
                                $test_values[sanitize_text_field((string) $test_key)] = sanitize_textarea_field((string) $test_value);
                            }
                        }
                    }
                    $test_mapping = (object) [
                        'account_id'    => $account_id,
                        'module_name'   => $module_api_name,
                        'record_action' => $record_action,
                        'field_mapping' => $field_mapping,
                    ];
                    global $integrazo_fwcrm_form_formSubmit;
                    $test_submit   = ($integrazo_fwcrm_form_formSubmit instanceof integrazo_fwcrm_form_FormSubmit) ? $integrazo_fwcrm_form_formSubmit : new integrazo_fwcrm_form_FormSubmit();
                    $test_response = $test_submit->run_test($test_values, $test_mapping);
                    // Shown under "View full response": what was sent and what Freshsales answered.
                    $test_detail = wp_json_encode([
                        'sent_to_freshsales'  => $test_submit->get_last_test_payload(),
                        'freshsales_response' => $test_response,
                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    $test_action = $instance->getModuleAction($module_api_name);
                    // Every test run is kept in the Logs under the "Test" status (sample values, what was sent, the answer).
                    $test_record_id = (is_array($test_response) && $test_action && isset($test_response[$test_action]['id'])) ? sanitize_text_field((string) $test_response[$test_action]['id']) : null;
                    // The sample values are logged under the Freshsales field they fill (not under the popup's internal tr_N names).
                    $test_mapping_for_log = json_decode((string) $field_mapping, true);
                    $test_value_labels    = [];
                    if (is_array($test_mapping_for_log)) {
                        foreach ($test_mapping_for_log as $test_crm_key => $test_info) {
                            if (is_array($test_info) && isset($test_info['field_value']) && is_string($test_info['field_value']) && isset($test_values[$test_info['field_value']])) {
                                $test_value_labels[$test_info['field_value']] = (string) $test_crm_key;
                            }
                        }
                    }
                    $test_values_for_log = [];
                    foreach ($test_values as $test_alias => $test_value) {
                        $test_values_for_log[isset($test_value_labels[$test_alias]) ? $test_value_labels[$test_alias] : $test_alias] = $test_value;
                    }
                    // A test from an unsaved integration has no integration row to attach a log to (the log table has a foreign
                    // key on it), so it is only logged when the integration is saved. Inserting with id 0 made the database
                    // print an error before the JSON reply, which the page showed as a network error.
                    if (!is_null($integration_id) && (int) $integration_id > 0) {
                        (new integrazo_fwcrm_form_ErrorLog())->add_error_log(
                            (int) $integration_id,
                            integrazo_fwcrm_form_ErrorLog::STATUS_TEST,
                            $test_values_for_log,
                            $test_submit->get_last_test_payload(),
                            is_array($test_response) ? $test_response : ['response' => $test_response],
                            0,
                            $test_record_id
                        );
                    }
                    if (is_array($test_response) && $test_action && isset($test_response[$test_action]['id'])) {
                        wp_send_json_success([
                            'message' => trim(__('Test record added to Freshsales.', 'crm-integration-freshworks-any-form') . ' ' . $skipped_note),
                            'detail'  => $test_detail,
                        ]);
                    }
                    wp_send_json_error([
                        'error'  => trim(integrazo_fwcrm_form_test_error_text($test_response) . ' ' . $skipped_note),
                        'detail' => $test_detail,
                    ]);
                    break;

                case 'save_mapping':
                    // Premium features need a valid licence: decided here, on the server, whatever the browser sent.
                    // Nothing is written when the mapping uses one on a Free site: every Pro field or action of what is being
                    // saved is refused, new or already saved (removing one is always allowed).
                    if (!$session) {
                        $saved_row   = is_null($integration_id) ? null : $integrazo_fwcrm_form_fieldMappingDBInstance->get_mapping($integration_id);
                        $pro_reasons = integrazo_fwcrm_form_FieldMapping::free_pro_blocked($field_mapping, $record_action, $saved_row ? $saved_row->field_mapping : null, $saved_row ? $saved_row->record_action : null, is_null($integration_id) ? 0 : (int) $integration_id);
                        if (!empty($pro_reasons)) {
                            wp_send_json_error(['error' => integrazo_fwcrm_form_FieldMapping::pro_required_message($pro_reasons)]);
                        }
                    }

                    // Remember whether the licence had paused it: the save below forgets that (an edit by the user), and it must be put back if
                    // the integration has to stay off because of the licence (a manually turned-off one is not put back).
                    $was_license_paused = !is_null($integration_id) && in_array((int) $integration_id, $integrazo_fwcrm_form_fieldMappingDBInstance->paused_ids(), true);
                    // Create or update mapping based on integration ID
                    if (is_null($integration_id)) {
                        $saved = $integrazo_fwcrm_form_fieldMappingDBInstance->create_mapping($integration_name, $form_group_id, $form_id, $account_id, $module_api_name, $record_action, $field_mapping, $filter_criteria);
                        $saved_message = __('Integration saved successfully.', 'crm-integration-freshworks-any-form');
                    } else {
                        $saved = $integrazo_fwcrm_form_fieldMappingDBInstance->update_mapping($integration_id, $integration_name, $form_group_id, $form_id, $account_id, $module_api_name, $record_action, $field_mapping, $filter_criteria);
                        $saved_message = __('Integration updated successfully.', 'crm-integration-freshworks-any-form');
                    }
                    if (is_wp_error($saved)) {
                        wp_send_json_error(['error' => $saved->get_error_message()]);
                    }
                    // Saving from the wizard switches the integration on (also a duplicated, paused copy). It stays off only when it
                    // uses Pro features and Pro is not active: the server decides.
                    if (!is_null($integration_id)) {
                        $saved_row_now = $integrazo_fwcrm_form_fieldMappingDBInstance->get_mapping($integration_id);
                        if ($saved_row_now && intval($saved_row_now->integration_status) !== 1) {
                            $still_pro = $session ? [] : integrazo_fwcrm_form_FieldMapping::get_pro_feature_reasons($saved_row_now->field_mapping, $saved_row_now->record_action, (int) $integration_id);
                            if (empty($still_pro)) {
                                $integrazo_fwcrm_form_fieldMappingDBInstance->update_integration_status($integration_id, true);
                                $integrazo_fwcrm_form_fieldMappingDBInstance->paused_forget($integration_id);
                            } else {
                                $saved_message = __('Saved. This integration uses Pro features and stays off until Pro is active.', 'crm-integration-freshworks-any-form');
                                if ($was_license_paused) {
                                    $integrazo_fwcrm_form_fieldMappingDBInstance->paused_add($integration_id);
                                }
                            }
                        }
                    }
                    // The "saved" notice is only set after a real save.
                    set_transient('integrazo_fwcrm_form_setup_message', $saved_message, 300);

                    wp_send_json_success([
                        'message' => __('Mapping saved successfully', 'crm-integration-freshworks-any-form')
                    ]);
                    break;

                default:
                    wp_send_json_error(['error' => __('Invalid action key', 'crm-integration-freshworks-any-form')]);
            }
        } catch (Throwable $e) {
            wp_send_json_error(['error' => $e->getMessage()]);
            wp_die();
        }
    } else {
        wp_send_json_error(['error' => __('Account details are not found.', 'crm-integration-freshworks-any-form')]);
        wp_die();
    }

    wp_die();
}

/** The sentence for a failed read of the fields / a failed connection test. */
function integrazo_fwcrm_form_fields_error_text($reply)
{
    if (is_array($reply) && !empty($reply['error']) && is_string($reply['error'])) {
        return $reply['error'];
    }
    $code = is_array($reply) ? integrazo_fwcrm_form_reply_error_code($reply) : '';
    if ('INVALID_API_KEY' === $code) {
        return __('Freshsales rejected the API key. Check that the key is correct and belongs to this account.', 'crm-integration-freshworks-any-form');
    }
    if ('FORBIDDEN' === $code) {
        return __('Freshsales refused access (HTTP 403). Check that the API key belongs to a user who may use the API.', 'crm-integration-freshworks-any-form');
    }
    if ('RATE_LIMIT' === $code) {
        return __('Freshsales rate limit reached. Please try again in a few minutes.', 'crm-integration-freshworks-any-form');
    }
    if ('NETWORK_ISSUE' === $code) {
        return __('Unable to connect to the Freshworks CRM server. Please try again.', 'crm-integration-freshworks-any-form');
    }
    return __('The Freshsales fields could not be loaded. Check the connection and try again.', 'crm-integration-freshworks-any-form');
}

/** The sentence for a Test run that Freshsales did not accept. */
function integrazo_fwcrm_form_test_error_text($response)
{
    $code = integrazo_fwcrm_form_reply_error_code($response);
    if (in_array($code, ['INVALID_API_KEY', 'FORBIDDEN', 'RATE_LIMIT', 'NETWORK_ISSUE'], true)) {
        return integrazo_fwcrm_form_fields_error_text($response);
    }
    // Freshsales error body: {"errors": {"code": 400, "message": ["..."]}}
    if (is_array($response) && isset($response['errors']['message'])) {
        $message = $response['errors']['message'];
        $message = is_array($message) ? implode(' ', array_map('strval', $message)) : (string) $message;
        if ('' !== trim($message)) {
            return sanitize_text_field($message);
        }
    }
    if ('NO_DATA' === $code) {
        return __('Nothing was mapped.', 'crm-integration-freshworks-any-form');
    }
    return __('Freshsales did not accept the test record. See the full response below.', 'crm-integration-freshworks-any-form');
}

// Register the AJAX action for logged-in users
add_action('wp_ajax_integrazo_fwcrm_form_handle_request', 'integrazo_fwcrm_form_handle_request');

// Hook into admin_init for specific URL handling
add_action('admin_init', function () {
    // Check if the URL parameters are correct and specific to your plugin
    if (
        isset($_GET['page'], $_GET['action'], $_GET['setup_id'], $_GET['_wpnonce']) && // Include the nonce parameter
        $_GET['page'] === 'crm-integration-freshworks-any-form' && // Ensure the plugin's page parameter is correct
        $_GET['action'] === 'delete' // Ensure the action parameter is 'delete'
    ) {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions.', 'crm-integration-freshworks-any-form'));
        }

        // Verify the nonce
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'delete_setup_nonce')) {
            wp_die(
                esc_html__('Unauthorized request. Please try again.', 'crm-integration-freshworks-any-form') // Use esc_html__() for escaping
            );
        }

        $integration_id = intval($_GET['setup_id']);
        if ($integration_id) {
            // The deletion is the shared function (the AJAX delete calls the same one).
            $result = integrazo_fwcrm_form_delete_integration($integration_id);
            set_transient('integrazo_fwcrm_form_setup_message', $result['message'], 300);
            // Redirect to the specified page after deletion
            wp_safe_redirect(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=setup'));
            exit;
        }
    }
});


// Register the AJAX action for updating integration status
add_action('wp_ajax_integrazo_fwcrm_form_integration_status', 'integrazo_fwcrm_form_update_integration_status');

/**
 * Handles AJAX requests for updating the integration status.
 */
function integrazo_fwcrm_form_update_integration_status()
{
    if (! current_user_can('manage_options')) {
        wp_send_json_error(['message' => esc_html__('Insufficient permissions.', 'crm-integration-freshworks-any-form')]);
        return;
    }

    // Verify nonce for security
    if (!isset($_POST['security']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), 'field_mapping_nonce')) {
        wp_send_json_error(['message' => esc_html__('Security check failed', 'crm-integration-freshworks-any-form')]);
        wp_die();
    }

    try {
        // Sanitize incoming data
        $integration_id = isset($_POST['integration_id']) ? intval($_POST['integration_id']) : null;
        $integration_status = isset($_POST['integration_status']) ? sanitize_text_field(wp_unslash($_POST['integration_status'])) : null;

        if ($integration_id !== null) {
            // The licence gate and the write are the shared function (bulk Activate / Pause call the same one).
            $result = integrazo_fwcrm_form_set_integration_status($integration_id, filter_var($integration_status, FILTER_VALIDATE_BOOLEAN));

            if ($result['success']) {
                wp_send_json_success(['message' => __('Integration status updated successfully', 'crm-integration-freshworks-any-form')]);
            } else {
                wp_send_json_error(['message' => $result['error']]);
            }
        } else {
            wp_send_json_error(['message' => __('Invalid integration ID', 'crm-integration-freshworks-any-form')]);
        }

        wp_die();
    } catch (Throwable $e) {
        wp_send_json_error(['error' => $e->getMessage()]);
        wp_die();
    }
}

function integrazo_fwcrm_form_categorizeCrmFields($crm_field_list)
{
    $session = integrazo_fwcrm_form_is_valid_key();
    // Iterate through existing fields and categorize them
    foreach ($crm_field_list["fields"] as $index => &$field) {
        if ($field['name'] === "tags") {
            unset($crm_field_list['fields'][$index]);
        }
        // Set system mandatory for specific fields
        $field['system_mandatory'] = ($field['name'] === "emails" || $field['name'] === "name");

        // Check if the field is a custom field
        if (isset($field['name']) && strpos($field['name'], "cf_") === 0) {
            $field['integrazo_fwcrm_form_session'] = $session;
            $field['integrazo_fwcrm_form_group'] = 'Custom Fields';
        } elseif (in_array($field['name'], integrazo_fwcrm_form_getPremiumFields(), true)) {
            // Check if the field name matches specified premium field values
            $field['integrazo_fwcrm_form_session'] = $session;
            $field['integrazo_fwcrm_form_group'] = 'Premium Fields';
        } else {
            // For all other fields
            $field['integrazo_fwcrm_form_session'] = true;
            $field['integrazo_fwcrm_form_group'] = 'General Fields';
        }
    }
    unset($field);

    // Add new fields for "Tag" and "Attachment"
    $new_fields = [
        [
            'name' => 'tags',
            'label' => 'Tags',
            'type' => 'tag',
            'system_mandatory' => false,
            'integrazo_fwcrm_form_group' => 'Premium Fields',
            'integrazo_fwcrm_form_session' => $session
        ],
        [
            'name' => 'attachment',
            'label' => 'Attachment',
            'type' => 'file',
            'system_mandatory' => false,
            'integrazo_fwcrm_form_group' => 'Premium Fields',
            'integrazo_fwcrm_form_session' => $session
        ]
    ];

    // Append each new field individually (the list is renumbered so it stays a JSON array)
    $crm_field_list['fields'] = array_merge(array_values($crm_field_list['fields']), $new_fields);

    return $crm_field_list;
}


function integrazo_fwcrm_form_getPremiumFields()
{
    return [
        'mobile_number',
        'work_number',
        'country',
        'lifecycle_stage_id',
        'contact_status_id',
        'lead_source_id',
        'subscription_status',
        'phone',
        'business_type_id',
        'website',
        'job_title',
        'city',
        'state',
        'subscription_types',
        'unsubscription_reason',
        'lead_score',
        'owner_id',
        'customer_fit',
        'sms_subscription_status',
        'recent_note',
        'time_zone',
        'work_email',
        'amb_subscription_status',
        'lost_reason_id',
        'other_unsubscription_reason',
        'territory_id'
    ];
}

// ---------------------------------------------------------------------------------------------------------------------------
// Actions of the Setup list. Each one is a shared function (the caller verifies the nonce; the capability is checked here too)
// that returns {success, message, error}. The old links / forms and the AJAX endpoints below call the same functions.
// ---------------------------------------------------------------------------------------------------------------------------

/**
 * Deletes an integration (its logs go with it). Shared by the old delete link and the AJAX delete.
 *
 * @param int $integration_id Integration id.
 * @return array{success:bool,message:string,error:string}
 */
function integrazo_fwcrm_form_delete_integration($integration_id)
{
    $integration_id = intval($integration_id);
    $message        = __('Integration deleted successfully.', 'crm-integration-freshworks-any-form');

    if (!current_user_can('manage_options')) {
        return ['success' => false, 'message' => $message, 'error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form')];
    }
    if ($integration_id < 1) {
        return ['success' => false, 'message' => $message, 'error' => __('Invalid integration.', 'crm-integration-freshworks-any-form')];
    }

    $deleted = (new integrazo_fwcrm_form_FieldMapping())->delete_mapping($integration_id);

    return [
        'success' => (bool) $deleted,
        'message' => $message,
        'error'   => $deleted ? '' : __('Failed to delete the integration.', 'crm-integration-freshworks-any-form'),
    ];
}

/**
 * Switches one integration on or off. Switching on an integration that uses Pro features needs a valid licence (the
 * decision is made here, on the server; switching off is always allowed).
 *
 * @param int  $integration_id Integration id.
 * @param bool $active         True to switch on.
 * @return array{success:bool,message:string,error:string,blocked?:bool}
 */
function integrazo_fwcrm_form_set_integration_status($integration_id, $active)
{
    $integration_id = intval($integration_id);

    if (!current_user_can('manage_options')) {
        return ['success' => false, 'message' => '', 'error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form')];
    }
    if ($integration_id < 1) {
        return ['success' => false, 'message' => '', 'error' => __('Invalid integration ID', 'crm-integration-freshworks-any-form')];
    }

    $db = new integrazo_fwcrm_form_FieldMapping();
    if ($active && !integrazo_fwcrm_form_is_valid_key()) {
        $row         = $db->get_mapping($integration_id);
        $pro_reasons = $row ? integrazo_fwcrm_form_FieldMapping::get_pro_feature_reasons($row->field_mapping, $row->record_action, (int) $row->integration_id) : [];
        if (!empty($pro_reasons)) {
            return ['success' => false, 'message' => '', 'error' => integrazo_fwcrm_form_FieldMapping::pro_block_message($pro_reasons), 'blocked' => true];
        }
    }

    if (!$db->update_integration_status($integration_id, $active)) {
        return ['success' => false, 'message' => '', 'error' => __('Failed to update integration status', 'crm-integration-freshworks-any-form')];
    }

    return ['success' => true, 'message' => __('Integration status updated successfully', 'crm-integration-freshworks-any-form'), 'error' => ''];
}

/**
 * Bulk Activate / Pause / Delete for the Setup list. Every id goes through the same single-integration rules (the licence gate
 * of the status switch, the delete of the delete link); the reply says how many were done.
 *
 * @param string $bulk_action 'activate', 'pause' or 'delete'.
 * @param int[]  $ids         Integration ids.
 * @return array{success:bool,message:string,error:string,count:int,blocked:int,changed:bool}
 */
function integrazo_fwcrm_form_bulk_integration_action($bulk_action, array $ids)
{
    $ids   = integrazo_fwcrm_form_posints($ids);
    $reply = ['success' => false, 'message' => '', 'error' => '', 'count' => 0, 'blocked' => 0, 'changed' => false];

    if (!current_user_can('manage_options')) {
        $reply['error'] = __('Insufficient permissions.', 'crm-integration-freshworks-any-form');
        return $reply;
    }
    if (empty($ids) || !in_array($bulk_action, ['activate', 'pause', 'delete'], true)) {
        $reply['error'] = __('Invalid bulk request.', 'crm-integration-freshworks-any-form');
        return $reply;
    }

    $done    = 0;
    $blocked = 0;
    foreach ($ids as $integration_id) {
        if ('delete' === $bulk_action) {
            $result = integrazo_fwcrm_form_delete_integration($integration_id);
        } else {
            $result = integrazo_fwcrm_form_set_integration_status($integration_id, 'activate' === $bulk_action);
        }
        if ($result['success']) {
            $done++;
        } elseif (!empty($result['blocked'])) {
            $blocked++;
        }
    }

    $total            = count($ids);
    $reply['count']   = $done;
    $reply['blocked'] = $blocked;
    $reply['changed'] = $done > 0;

    if ($done === $total) {
        if ('delete' === $bulk_action) {
            /* translators: %d: number of integrations */
            $reply['message'] = sprintf(_n('%d integration deleted.', '%d integrations deleted.', $done, 'crm-integration-freshworks-any-form'), $done);
        } elseif ('activate' === $bulk_action) {
            /* translators: %d: number of integrations */
            $reply['message'] = sprintf(_n('%d integration activated.', '%d integrations activated.', $done, 'crm-integration-freshworks-any-form'), $done);
        } else {
            /* translators: %d: number of integrations */
            $reply['message'] = sprintf(_n('%d integration paused.', '%d integrations paused.', $done, 'crm-integration-freshworks-any-form'), $done);
        }
        $reply['success'] = true;
        return $reply;
    }

    if ($blocked) {
        $reply['error'] = sprintf(
            /* translators: 1: number activated, 2: number left paused, 3: number selected */
            __('%1$d of %3$d integrations activated. %2$d use Pro features and cannot be enabled while your license is expired or deactivated.', 'crm-integration-freshworks-any-form'),
            $done,
            $blocked,
            $total
        );
        return $reply;
    }

    $reply['error'] = sprintf(
        /* translators: 1: number done, 2: number selected */
        __('%1$d of %2$d integrations updated. Please try again for the rest.', 'crm-integration-freshworks-any-form'),
        $done,
        $total
    );
    return $reply;
}

/**
 * Renames an integration (only its name changes).
 *
 * @param int    $integration_id Integration id.
 * @param string $name           New name.
 * @return array{success:bool,message:string,error:string,name?:string}
 */
function integrazo_fwcrm_form_rename_integration($integration_id, $name)
{
    $name = trim(sanitize_text_field($name));

    if (!current_user_can('manage_options')) {
        return ['success' => false, 'message' => '', 'error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form')];
    }
    if (intval($integration_id) < 1 || '' === $name) {
        return ['success' => false, 'message' => '', 'error' => __('Please enter a valid name.', 'crm-integration-freshworks-any-form')];
    }
    if (strlen($name) > 255) {
        return ['success' => false, 'message' => '', 'error' => __('The name is too long (255 characters at most).', 'crm-integration-freshworks-any-form')];
    }

    if (!(new integrazo_fwcrm_form_FieldMapping())->rename_mapping($integration_id, $name)) {
        return ['success' => false, 'message' => '', 'error' => __('Failed to rename integration.', 'crm-integration-freshworks-any-form')];
    }

    return ['success' => true, 'message' => __('Integration renamed successfully.', 'crm-integration-freshworks-any-form'), 'error' => '', 'name' => $name];
}

/**
 * Duplicates an integration: the same form, connection, module, field mapping and record action under a new name
 * ("<name> (Copy)" unless one is given). The copy is always created paused (inactive), on Free and Pro, so that a copy never
 * sends the same entry twice; the user switches it on once it is edited (with the same rules as any other switch).
 *
 * @param int    $integration_id Source integration id.
 * @param string $name           Name of the copy ('' = "<name> (Copy)").
 * @return array{success:bool,message:string,error:string,id?:int,inactive?:bool}
 */
function integrazo_fwcrm_form_duplicate_integration($integration_id, $name = '')
{
    if (!current_user_can('manage_options')) {
        return ['success' => false, 'message' => '', 'error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form')];
    }

    $db  = new integrazo_fwcrm_form_FieldMapping();
    $row = intval($integration_id) > 0 ? $db->get_mapping($integration_id) : null;
    if (!$row) {
        return ['success' => false, 'message' => '', 'error' => __('Integration not found.', 'crm-integration-freshworks-any-form')];
    }

    $name = trim(sanitize_text_field($name));
    if ('' === $name) {
        /* translators: %s: name of the integration that is copied */
        $name = sprintf(__('%s (Copy)', 'crm-integration-freshworks-any-form'), $row->integration_name);
    }
    if (strlen($name) > 255) {
        $name = function_exists('mb_substr') ? mb_substr($name, 0, 255) : substr($name, 0, 255);
    }

    $new_id = $db->duplicate_mapping($integration_id, $name, 0);
    if (is_wp_error($new_id) || !$new_id) {
        return ['success' => false, 'message' => '', 'error' => __('Failed to duplicate integration.', 'crm-integration-freshworks-any-form')];
    }

    return [
        'success'  => true,
        'message'  => __('Copy created as paused — edit it and switch it on when ready.', 'crm-integration-freshworks-any-form'),
        'error'    => '',
        'id'       => (int) $new_id,
        'inactive' => true,
    ];
}

// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every handler below starts with integrazo_fwcrm_form_ajax_guard(), which checks the nonce and the capability; ids are cast to positive integers by integrazo_fwcrm_form_posint().
// ---- AJAX versions: own nonce each (integrazo_fwcrm_form_action_nonces()), manage_options, sanitized input, {success, message, error} ----

add_action('wp_ajax_integrazo_fwcrm_form_delete_integration_action', 'integrazo_fwcrm_form_ajax_delete_integration');
function integrazo_fwcrm_form_ajax_delete_integration()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_delete_integration');
    $integration_id = isset($_POST['integration_id']) ? integrazo_fwcrm_form_posint(wp_unslash($_POST['integration_id'])) : 0;
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_delete_integration($integration_id));
}

add_action('wp_ajax_integrazo_fwcrm_form_bulk_integration_action', 'integrazo_fwcrm_form_ajax_bulk_integration_action');
function integrazo_fwcrm_form_ajax_bulk_integration_action()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_bulk_integration');
    $bulk_action = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_bulk_integration_action($bulk_action, integrazo_fwcrm_form_ajax_post_ids('integration_ids')));
}

add_action('wp_ajax_integrazo_fwcrm_form_rename_integration_action', 'integrazo_fwcrm_form_ajax_rename_integration');
function integrazo_fwcrm_form_ajax_rename_integration()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_rename_integration');
    $integration_id = isset($_POST['integration_id']) ? integrazo_fwcrm_form_posint(wp_unslash($_POST['integration_id'])) : 0;
    $name           = isset($_POST['integration_name']) ? sanitize_text_field(wp_unslash($_POST['integration_name'])) : '';
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_rename_integration($integration_id, $name));
}

add_action('wp_ajax_integrazo_fwcrm_form_duplicate_integration_action', 'integrazo_fwcrm_form_ajax_duplicate_integration');
function integrazo_fwcrm_form_ajax_duplicate_integration()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_duplicate_integration');
    $integration_id = isset($_POST['integration_id']) ? integrazo_fwcrm_form_posint(wp_unslash($_POST['integration_id'])) : 0;
    $name           = isset($_POST['integration_name']) ? sanitize_text_field(wp_unslash($_POST['integration_name'])) : '';
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_duplicate_integration($integration_id, $name));
}
// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
