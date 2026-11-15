<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Recursively sanitize data before sending it back to the client via AJAX.
 * Strips tags / control chars from every scalar string in the structure
 * while preserving the shape (arrays, objects, numbers, booleans, null).
 *
 * This is an extra defense layer on top of input-time sanitization in
 * submit-action.php and fw-error-log.php, ensuring that anything emitted
 * to the browser through wp_send_json_success() is safe to render.
 *
 * @param mixed $data Scalar, array, or object.
 * @return mixed Sanitized copy with the same shape.
 */
function integrazo_fwcrm_form_sanitize_log_payload($data)
{
    if (is_array($data)) {
        $sanitized = [];
        foreach ($data as $key => $value) {
            $clean_key = is_string($key) ? sanitize_text_field($key) : $key;
            $sanitized[$clean_key] = integrazo_fwcrm_form_sanitize_log_payload($value);
        }
        return $sanitized;
    }

    if (is_object($data)) {
        $sanitized = new stdClass();
        foreach (get_object_vars($data) as $key => $value) {
            $clean_key = is_string($key) ? sanitize_text_field($key) : $key;
            $sanitized->$clean_key = integrazo_fwcrm_form_sanitize_log_payload($value);
        }
        return $sanitized;
    }

    if (is_string($data)) {
        return sanitize_text_field($data);
    }

    // Numbers, booleans, null — return as-is.
    return $data;
}

function integrazo_fwcrm_form_errorlog_delete_action()
{
    // Check if the delete log ID parameter is provided
    if (isset($_GET['de_log_id']) && isset($_GET['page']) && $_GET['page'] === 'crm-integration-freshworks-any-form') {

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'crm-integration-freshworks-any-form' ) );
        }

        $log_id = intval($_GET['de_log_id']);
        $nonce  = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

        // Verify nonce for delete action
        if (!wp_verify_nonce($nonce, 'delete_error_log_' . $log_id)) {
            wp_die(esc_html__('Security check failed.', 'crm-integration-freshworks-any-form'));
        }

        // The deletion is the shared function (the AJAX delete calls the same one).
        $result = integrazo_fwcrm_form_delete_log($log_id);

        set_transient('integrazo_fwcrm_form_error_log_success', $result['message'], 300);

        // Redirect to the current page after deletion, with 'de_log_id' and '_wpnonce' removed
        wp_safe_redirect(remove_query_arg(['de_log_id', '_wpnonce']));
        exit;
    }
}
add_action('admin_init', 'integrazo_fwcrm_form_errorlog_delete_action');


function integrazo_fwcrm_form_errorlog_delete_all_action()
{
    // Check if the "Clear All Logs" button was used.
    $all = isset($_POST['bulk_delete_all']) && $_POST['bulk_delete_all'] === 'delete_all';
    if ($all && isset($_GET['page']) && $_GET['page'] === 'crm-integration-freshworks-any-form') {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'crm-integration-freshworks-any-form' ) );
        }

        // Verify the nonce.
        if (
            !isset($_POST['integrazo_fwcrm_form_error_log_form_action_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['integrazo_fwcrm_form_error_log_form_action_nonce'])), 'integrazo_fwcrm_form_error_log_form_action')
        ) {
            wp_die(esc_html__('Security check failed.', 'crm-integration-freshworks-any-form'));
        }

        // The shared function (the AJAX delete calls the same one).
        $result = integrazo_fwcrm_form_delete_all_logs();

        if ($result['success']) {
            set_transient('integrazo_fwcrm_form_error_log_success', $result['message'], 300);
        }
        // Redirect to the current page after deletion.
        wp_safe_redirect(remove_query_arg(['bulk_delete_all', 'integrazo_fwcrm_form_error_log_form_action_nonce']));
        exit;
    }
}

add_action('admin_init', 'integrazo_fwcrm_form_errorlog_delete_all_action');


/** The error code of a reply: top-level "code", else the one inside the plugin's own error reply, else the generic one. */
function integrazo_fwcrm_form_reply_error_code($response)
{
    if (is_array($response)) {
        if (isset($response['code']) && is_string($response['code'])) {
            return $response['code'];
        }
        if (isset($response['data'][0]['code']) && is_string($response['data'][0]['code'])) {
            return $response['data'][0]['code'];
        }
    }
    return 'API_RESPONSE_ISSUE';
}

// Reusable function for resync logic
/** Shown when a Skipped entry still does not match the filter conditions of its integration (nothing is sent). */
function integrazo_fwcrm_form_resync_filter_message()
{
    return __('Not sent to Freshsales: this entry does not match the filter conditions of the integration.', 'crm-integration-freshworks-any-form');
}

function integrazo_fwcrm_form_process_resync($log_id)
{
    $integrazo_fwcrm_form_errorLogDBInstance = new integrazo_fwcrm_form_ErrorLog();
    $integrazo_fwcrm_form_formSubmit = new integrazo_fwcrm_form_FormSubmit();
    $integrazo_fwcrm_form_fieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();
    $integrazo_fwcrm_form_api_Instance = new integrazo_fwcrm_form_API();
    $log_id = intval($log_id);

    // Resync is a premium feature: decided here, on the server, for single and bulk resync alike.
    if (!current_user_can('manage_options')) {
        return ['success' => "false", 'message' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form')];
    }
    if (!integrazo_fwcrm_form_is_valid_key()) {
        return ['success' => "false", 'message' => __('Upgrade to Pro to use the resync option.', 'crm-integration-freshworks-any-form')];
    }

    // Retrieve error log details
    $error_log_details = $integrazo_fwcrm_form_errorLogDBInstance->get_error_log($log_id);
    if (!$error_log_details) {
        return ['success' => "false", 'message' => __('Error log not found.', 'crm-integration-freshworks-any-form')];
    }
    // A test run was only a check from sample values: there is nothing to resync.
    if (integrazo_fwcrm_form_ErrorLog::STATUS_TEST === $error_log_details->error_type) {
        return ['success' => "false", 'message' => __('A test run cannot be resynced.', 'crm-integration-freshworks-any-form')];
    }

    // Retrieve field mapping details
    $field_mapping_details = $integrazo_fwcrm_form_fieldMappingDBInstance->get_mapping($error_log_details->integration_id);
    if (!$field_mapping_details) {
        return ['success' => "false", 'message' => __('Field mapping details not found.', 'crm-integration-freshworks-any-form')];
    }

    // An entry the filter conditions kept out: check the integration's current filter first. If it still does not
    // match, nothing is sent and the row stays as it is.
    if (integrazo_fwcrm_form_ErrorLog::STATUS_FILTERED === $error_log_details->error_type) {
        if (1 !== $integrazo_fwcrm_form_formSubmit->filter_criteria($error_log_details->form_data, $field_mapping_details->filter_criteria)) {
            return ['success' => "false", 'filtered' => true, 'message' => integrazo_fwcrm_form_resync_filter_message()];
        }
    }
    // Nothing stored to send (a skipped entry): build it from the stored form data with the current mapping.
    if (empty($error_log_details->crm_data)) {
        $error_log_details->crm_data = $integrazo_fwcrm_form_formSubmit->map_logged_entry_to_crm($error_log_details->form_data, $field_mapping_details);
    }

    // Perform form submission processing (the filter was checked above, for the entries it applies to)
    $response = $integrazo_fwcrm_form_formSubmit->process_form_submission(
        $error_log_details->form_data,
        $error_log_details->crm_data,
        $field_mapping_details,
        false
    );
    // Retrieve the module action
    $module_name = $field_mapping_details->module_name ?? '';
    $module_action = $integrazo_fwcrm_form_api_Instance->getModuleAction($module_name);
    // Handle failed resync
    if (!isset($response[$module_action]) || !isset($response[$module_action]['id'])) {
        $code = integrazo_fwcrm_form_reply_error_code($response);
        $crm_record_id = $response[$module_action]['id'] ?? '';

        // Update error log with retry count increment
        $integrazo_fwcrm_form_errorLogDBInstance->update_error_log(
            $log_id,
            $code,
            $error_log_details->form_data,
            $error_log_details->crm_data,
            $response,
            $crm_record_id,
            $error_log_details->retry_count
        );
        return ['success' => "false", 'message' => __('Resync failed. Please check the detailed log for more information.', 'crm-integration-freshworks-any-form')];
    }
    // The row becomes a Success row (its retries count stays, so it shows it was resynced).
    $integrazo_fwcrm_form_errorLogDBInstance->update_error_log(
        $log_id,
        integrazo_fwcrm_form_ErrorLog::STATUS_SUCCESS,
        $error_log_details->form_data,
        $error_log_details->crm_data,
        $response,
        sanitize_text_field((string) $response[$module_action]['id']),
        $error_log_details->retry_count
    );
    return ['success' => "true", 'message' => __('Log resynced successfully.', 'crm-integration-freshworks-any-form')];
}

// Hook for single resync (the Logs link: action=integrazo_fwcrm_form_resync; the previous address action=resync still works)
function integrazo_fwcrm_form_errorlog_resync_action()
{
    if (isset($_GET['log_id'], $_GET['_wpnonce'], $_GET['action'], $_GET['page']) && in_array($_GET['action'], ['resync', 'integrazo_fwcrm_form_resync'], true) && $_GET['page'] === 'crm-integration-freshworks-any-form') {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'crm-integration-freshworks-any-form' ) );
        }

        $log_id = intval($_GET['log_id']);
        $nonce = sanitize_text_field(wp_unslash($_GET['_wpnonce']));

        // Verify nonce for resync action
        if (!wp_verify_nonce($nonce, 'resync_error_log_' . $log_id)) {
            wp_die(esc_html__('Security check failed.', 'crm-integration-freshworks-any-form'));
        }

        // Call the reusable function
        $result = integrazo_fwcrm_form_process_resync($log_id);
        // Set transient message

        if ($result['success'] === "true") {
            set_transient('integrazo_fwcrm_form_error_log_success', $result['message'], 300);
        } else {
            set_transient('integrazo_fwcrm_form_error_log_fail', $result['message'], 300);
        }


        // Redirect to the current page after resync, removing sensitive query parameters
        wp_safe_redirect(remove_query_arg(['log_id', '_wpnonce', 'action']));
        exit;
    }
}
add_action('admin_init', 'integrazo_fwcrm_form_errorlog_resync_action');

// Bulk resync of the Logs form: the work is the shared function below; its message goes to the one-time notices.
function integrazo_fwcrm_form_bulk_resync(array $log_ids)
{
    $result = integrazo_fwcrm_form_bulk_resync_logs($log_ids);
    if ($result['success']) {
        set_transient('integrazo_fwcrm_form_error_log_success', $result['message'], 300);
    } else {
        set_transient('integrazo_fwcrm_form_error_log_fail', $result['error'], 300);
    }
}

// ---------------------------------------------------------------------------------------------------------------------------
// Actions of the Logs tab. Each one is a shared function (the caller verifies the nonce; the capability is checked here too)
// that returns {success, message, error}. The old links / forms and the AJAX endpoints below call the same functions.
// ---------------------------------------------------------------------------------------------------------------------------

/**
 * Deletes one log.
 *
 * @param int $log_id Log id.
 * @return array{success:bool,message:string,error:string}
 */
function integrazo_fwcrm_form_delete_log($log_id)
{
    $message = __('Log deleted successfully!', 'crm-integration-freshworks-any-form');

    if (!current_user_can('manage_options')) {
        return ['success' => false, 'message' => $message, 'error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form')];
    }
    if (intval($log_id) < 1) {
        return ['success' => false, 'message' => $message, 'error' => __('Invalid log ID.', 'crm-integration-freshworks-any-form')];
    }

    $deleted = (new integrazo_fwcrm_form_ErrorLog())->delete_error_log(intval($log_id));

    return ['success' => (bool) $deleted, 'message' => $message, 'error' => $deleted ? '' : __('Failed to delete the log.', 'crm-integration-freshworks-any-form')];
}

/**
 * Deletes the selected logs.
 *
 * @param int[] $log_ids Log ids.
 * @return array{success:bool,message:string,error:string,count:int}
 */
function integrazo_fwcrm_form_bulk_delete_logs(array $log_ids)
{
    $log_ids = integrazo_fwcrm_form_posints($log_ids);
    $message = __('Selected logs deleted successfully', 'crm-integration-freshworks-any-form');

    if (!current_user_can('manage_options')) {
        return ['success' => false, 'message' => $message, 'error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form'), 'count' => 0];
    }
    if (empty($log_ids)) {
        return ['success' => false, 'message' => $message, 'error' => __('No logs selected.', 'crm-integration-freshworks-any-form'), 'count' => 0];
    }

    $db   = new integrazo_fwcrm_form_ErrorLog();
    $done = 0;
    foreach ($log_ids as $log_id) {
        if ($db->delete_error_log($log_id)) {
            $done++;
        }
    }

    return [
        'success' => $done === count($log_ids),
        'message' => $message,
        'error'   => $done === count($log_ids) ? '' : __('Some of the selected logs could not be deleted. Please try again.', 'crm-integration-freshworks-any-form'),
        'count'   => $done,
    ];
}

/**
 * Deletes every log.
 *
 * @return array{success:bool,message:string,error:string}
 */
function integrazo_fwcrm_form_delete_all_logs()
{
    $db      = new integrazo_fwcrm_form_ErrorLog();
    $message = __('All error logs deleted successfully!', 'crm-integration-freshworks-any-form');

    if (!current_user_can('manage_options')) {
        return ['success' => false, 'message' => $message, 'error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form')];
    }

    $done = $db->delete_all_error_logs();

    return ['success' => (bool) $done, 'message' => $message, 'error' => $done ? '' : __('Failed to delete the logs.', 'crm-integration-freshworks-any-form')];
}

/**
 * Sends one log to Freshsales again (a premium feature: decided here, on the server).
 *
 * @param int $log_id Log id.
 * @return array{success:bool,message:string,error:string}
 */
function integrazo_fwcrm_form_resync_log($log_id)
{
    $result = integrazo_fwcrm_form_process_resync($log_id);
    $reply  = ['success' => 'true' === $result['success'], 'message' => '', 'error' => '', 'premium' => !integrazo_fwcrm_form_is_valid_key()];

    if ($reply['success']) {
        $reply['message'] = $result['message'];
    } else {
        $reply['error'] = $result['message'];
        if (!empty($result['filtered'])) {
            $reply['filtered'] = true;
        }
    }

    return $reply;
}

/**
 * Sends the selected logs to Freshsales again (a premium feature).
 *
 * @param int[] $log_ids Log ids.
 * @return array{success:bool,message:string,error:string,count:int,changed:bool}
 */
function integrazo_fwcrm_form_bulk_resync_logs(array $log_ids)
{
    $log_ids = integrazo_fwcrm_form_posints($log_ids);
    $reply   = ['success' => false, 'message' => '', 'error' => '', 'count' => 0, 'changed' => false];

    // Resync is a premium feature (also checked per log in integrazo_fwcrm_form_process_resync()).
    if (!integrazo_fwcrm_form_is_valid_key()) {
        $reply['error']   = __('Upgrade to Pro to use the bulk resync option.', 'crm-integration-freshworks-any-form');
        $reply['premium'] = true;
        return $reply;
    }
    if (!current_user_can('manage_options')) {
        $reply['error'] = __('Insufficient permissions.', 'crm-integration-freshworks-any-form');
        return $reply;
    }
    if (empty($log_ids)) {
        $reply['error'] = __('No logs selected.', 'crm-integration-freshworks-any-form');
        return $reply;
    }

    $success_count  = 0;
    $filtered_count = 0;
    $total_count    = count($log_ids);
    foreach ($log_ids as $log_id) {
        $result = integrazo_fwcrm_form_process_resync($log_id);
        if ('true' === $result['success']) {
            $success_count++;
        } elseif (!empty($result['filtered'])) {
            $filtered_count++;
        }
    }

    $reply['count']   = $success_count;
    $reply['changed'] = true; // every resync updates its log row (retries, result), whatever the outcome

    // Everything that was not resynced was kept out by the integration's filter: say so.
    if ($filtered_count > 0 && $success_count + $filtered_count === $total_count) {
        if (0 === $success_count) {
            $reply['error']    = integrazo_fwcrm_form_resync_filter_message();
            $reply['filtered'] = true;
            $reply['changed']  = false; // no row was touched
        } else {
            $reply['error'] = sprintf(
                /* translators: 1: number of selected logs, 2: number resynced, 3: number not sent because of the filter */
                __('Out of %1$d selected logs, %2$d resynced successfully and %3$d were not sent to Freshsales because they do not match the filter conditions of the integration.', 'crm-integration-freshworks-any-form'),
                $total_count,
                $success_count,
                $filtered_count
            );
        }
        return $reply;
    }

    if ($success_count === $total_count) {
        $reply['success'] = true;
        $reply['message'] = __('Selected logs resynced successfully.', 'crm-integration-freshworks-any-form');
    } elseif ($success_count > 0) {
        $failed_count   = $total_count - $success_count;
        $reply['error'] = sprintf(
            /* translators: 1: number of selected logs, 2: number resynced, 3: number that failed */
            __('Out of %1$d selected logs, %2$d resynced successfully and %3$d failed. Please check the detailed log for more information.', 'crm-integration-freshworks-any-form'),
            $total_count,
            $success_count,
            $failed_count
        );
    } else {
        $reply['error'] = __('Failed to resync all selected logs. Please check the detailed log for more information.', 'crm-integration-freshworks-any-form');
    }

    return $reply;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every handler below starts with integrazo_fwcrm_form_ajax_guard(), which checks the nonce and the capability; ids are cast to positive integers by integrazo_fwcrm_form_posint().
// ---- AJAX versions: own nonce each (integrazo_fwcrm_form_action_nonces()), manage_options, sanitized input, {success, message, error} ----

add_action('wp_ajax_integrazo_fwcrm_form_delete_error_log_action', 'integrazo_fwcrm_form_ajax_delete_error_log');
function integrazo_fwcrm_form_ajax_delete_error_log()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_delete_error_log');
    $log_id = isset($_POST['log_id']) ? integrazo_fwcrm_form_posint(wp_unslash($_POST['log_id'])) : 0;
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_delete_log($log_id));
}

add_action('wp_ajax_integrazo_fwcrm_form_bulk_delete_error_logs_action', 'integrazo_fwcrm_form_ajax_bulk_delete_error_logs');
function integrazo_fwcrm_form_ajax_bulk_delete_error_logs()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_bulk_delete_error_logs');
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_bulk_delete_logs(integrazo_fwcrm_form_ajax_post_ids('log_ids')));
}

add_action('wp_ajax_integrazo_fwcrm_form_delete_all_error_logs_action', 'integrazo_fwcrm_form_ajax_delete_all_error_logs');
function integrazo_fwcrm_form_ajax_delete_all_error_logs()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_delete_all_error_logs');
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_delete_all_logs());
}

add_action('wp_ajax_integrazo_fwcrm_form_resync_error_log_action', 'integrazo_fwcrm_form_ajax_resync_error_log');
function integrazo_fwcrm_form_ajax_resync_error_log()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_resync_error_log');
    $log_id = isset($_POST['log_id']) ? integrazo_fwcrm_form_posint(wp_unslash($_POST['log_id'])) : 0;
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_resync_log($log_id));
}

add_action('wp_ajax_integrazo_fwcrm_form_bulk_resync_error_logs_action', 'integrazo_fwcrm_form_ajax_bulk_resync_error_logs');
function integrazo_fwcrm_form_ajax_bulk_resync_error_logs()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_bulk_resync_error_logs');
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_bulk_resync_logs(integrazo_fwcrm_form_ajax_post_ids('log_ids')));
}

/**
 * The Logs table for the filters in the request (status, time, sort, integration, paged, per_page, message, s), without the
 * rest of the tab: the form with the filter bar, bulk bar, table and footer, and the logs fingerprint. The browser swaps it
 * into the page for a filter, a page or a search, so the title and the typing box are not rebuilt. It only reads.
 */
add_action('wp_ajax_integrazo_fwcrm_form_logs_page_action', 'integrazo_fwcrm_form_ajax_logs_page');
function integrazo_fwcrm_form_ajax_logs_page()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_logs_page');

    $templates = integrazo_fwcrm_form_view_templates();
    $tab_file  = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/admin/' . $templates['errorlog'];
    $result    = integrazo_fwcrm_form_render_view('errorlog', $tab_file, integrazo_fwcrm_form_view_context('errorlog'), true);

    $html  = $result['html'];
    $start = strpos($html, '<form id="error-log-form"');
    $end   = strrpos($html, '</form>');
    if ($result['failed'] || false === $start || false === $end || $end < $start) {
        integrazo_fwcrm_form_ajax_reply(['success' => false, 'error' => __('The logs could not be loaded.', 'crm-integration-freshworks-any-form')]);
    }

    integrazo_fwcrm_form_ajax_reply([
        'success'   => true,
        'html'      => substr($html, $start, $end + strlen('</form>') - $start),
        'signature' => $result['signature'],
        'data'      => $result['data'],
        'session'   => $result['session'],
    ]);
}
// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

function integrazo_fwcrm_form_errorlog_show_action()
{
    // Restrict this AJAX endpoint to logged-in users with admin capability.
    // The error log details are admin-only data and should never be exposed
    // to unauthenticated or low-privilege users.
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => esc_html__('Insufficient permissions.', 'crm-integration-freshworks-any-form')]);
        return;
    }

    // Check the nonce for security
    if (
        !isset($_POST['security']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), 'integrazo_fwcrm_form_error_log_nonce')
    ) {
        wp_send_json_error(['message' => esc_html__('Invalid security token.', 'crm-integration-freshworks-any-form')]);
        return;
    }

    // Validate and sanitize the log ID
    $log_id = isset($_POST['log_id']) ? intval($_POST['log_id']) : 0;
    if (!$log_id) {
        wp_send_json_error(['message' => __('Invalid log ID.', 'crm-integration-freshworks-any-form')]);
        return;
    }

    // Fetch error log details using the custom database handler
    $integrazo_fwcrm_form_errorLogDBInstance = new integrazo_fwcrm_form_ErrorLog();
    $integrazo_fwcrm_form_fieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();

    $error_log_details = $integrazo_fwcrm_form_errorLogDBInstance->get_error_log($log_id);

    if (!$error_log_details) {
        wp_send_json_error(['message' => __('Error log not found.', 'crm-integration-freshworks-any-form')]);
        return;
    }

    $integration_name = $integrazo_fwcrm_form_fieldMappingDBInstance->get_integration_name($error_log_details->integration_id);

    // Add the integration_name property to the error_log_details object
    $error_log_details->integration_name = $integration_name;
    // Times in the site's timezone (the stored text is the database server's clock).
    $error_log_details->created_at_display = integrazo_fwcrm_form_format_timestamp(integrazo_fwcrm_form_row_timestamp($error_log_details, 'created_at'));
    $error_log_details->updated_at_display = integrazo_fwcrm_form_format_timestamp(integrazo_fwcrm_form_row_timestamp($error_log_details, 'updated_at'));

    // Final defense-in-depth pass: sanitize the entire payload before
    // emitting it as JSON. Even though data is sanitized on input and the
    // JS layer escapes on output, this guarantees nothing unsafe leaves
    // the server in the AJAX response.
    $safe_payload = integrazo_fwcrm_form_sanitize_log_payload($error_log_details);

    // Send the log details as a success response
    wp_send_json_success(['details' => $safe_payload]);
}
add_action('wp_ajax_integrazo_fwcrm_form_errorlog_show_action', 'integrazo_fwcrm_form_errorlog_show_action');
