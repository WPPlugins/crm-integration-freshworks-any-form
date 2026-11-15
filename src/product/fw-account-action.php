<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Where to send the person after saving a connection: Settings -> Connections (default), or back to the Add / Edit
 * integration screen the "Add connection" popup was opened from.
 *
 * @param string $return     'wizard', 'edit' or '' (Settings).
 * @param int    $setup_id   Integration being edited (for 'edit').
 * @param int    $account_id Connection that was saved (picked again on return, when it worked).
 * @param bool   $saved      True when the connection was saved.
 * @return string
 */
function integrazo_fwcrm_form_account_return_url($return, $setup_id, $account_id, $saved)
{
    if ('wizard' === $return) {
        $args = ['page' => 'crm-integration-freshworks-any-form', 'tab' => 'setup'];
        if ($saved && $account_id) {
            $args['integrazo_fwcrm_form_wizard'] = '1';
            $args['integrazo_fwcrm_form_acc']    = (int) $account_id;
        } else {
            $args['integrazo_fwcrm_form_wizard'] = '1';
        }
        return add_query_arg($args, admin_url('admin.php'));
    }
    if ('edit' === $return && $setup_id) {
        return add_query_arg([
            'page'     => 'crm-integration-freshworks-any-form',
            'tab'      => 'setup',
            'action'   => 'edit',
            'setup_id' => (int) $setup_id,
            '_wpnonce' => wp_create_nonce('edit_setup_nonce'),
        ], admin_url('admin.php'));
    }
    return admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=connections');
}

function integrazo_fwcrm_form_handle_account_authenticate()
{
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions.', 'crm-integration-freshworks-any-form' ) );
    }

    $redirect_url = admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=connections');
    $auth_data = [
        'status' => 'fail',
        'message' => __('An unexpected issue occurred during authentication. Please try again.', 'crm-integration-freshworks-any-form')
    ];

    // Verify nonce
    if (
        empty($_POST['integrazo_fwcrm_form_account_authenticate_nonce']) ||
        !wp_verify_nonce(
            sanitize_text_field(wp_unslash($_POST['integrazo_fwcrm_form_account_authenticate_nonce'])),
            'integrazo_fwcrm_form_account_authenticate'
        )
    ) {
        $auth_data['message'] = __('Security verification failed. Please try again.', 'crm-integration-freshworks-any-form');
        set_transient('integrazo_fwcrm_form_auth_data', $auth_data, 300);
        wp_safe_redirect($redirect_url);
        exit;
    }

    // Sanitize and validate input data
    $account_name = sanitize_text_field(wp_unslash($_POST['account_name'] ?? ''));
    $instance_url = rtrim(esc_url_raw(wp_unslash($_POST['instance_url'] ?? '')), '/');
    $api_key = trim(sanitize_textarea_field(wp_unslash($_POST['api_key'] ?? '')));
    $account_id = absint( $_POST['account_id'] ?? 0 );
    $return = isset($_POST['return']) ? sanitize_key(wp_unslash($_POST['return'])) : '';
    $return = in_array($return, ['wizard', 'edit'], true) ? $return : '';
    $setup_id = isset($_POST['setup_id']) ? absint($_POST['setup_id']) : 0;

    $integrazo_fwcrm_form_accountDBInstance = new integrazo_fwcrm_form_Account_Table();
    $stored = $account_id ? $integrazo_fwcrm_form_accountDBInstance->get_single_account_data($account_id) : null;
    if ($account_id && !$stored) {
        $account_id = 0; // the connection was removed meanwhile: it is saved as a new one
    }

    // What a failed save leaves for the popup: what was typed - but never the API key.
    $auth_data = array_merge($auth_data, [
        'account_name' => $account_name,
        'instance_url' => $instance_url,
        'account_id'   => $account_id,
        'return_to'    => $return,
    ]);
    // Where a failed save goes back to.
    $fail_url = integrazo_fwcrm_form_account_return_url($return, $setup_id, $account_id, false);
    if ('' === $return && $account_id) {
        $fail_url = add_query_arg([
            'page'      => 'crm-integration-freshworks-any-form',
            'tab'       => 'settings',
            'menu'      => 'connections',
            'ac_action' => 'edit',
            'ac_id'     => $account_id,
            '_wpnonce'  => wp_create_nonce('integrazo_fwcrm_form_edit_account_nonce')
        ], admin_url('admin.php'));
    }

    // On Edit connection an empty API key keeps the saved one.
    if ('' === $api_key && $stored) {
        $api_key = (string) $stored['api_key'];
    }

    if (empty($account_name) || empty($instance_url) || empty($api_key)) {
        $auth_data['message'] = __('All fields are required. Please fill in all the details.', 'crm-integration-freshworks-any-form');
        set_transient('integrazo_fwcrm_form_auth_data', $auth_data, 300);
        wp_safe_redirect($fail_url);
        exit;
    }

    // New or changed addresses must be a Freshsales account address (https, *.myfreshworks.com / *.freshsales.io).
    // An existing connection whose address is saved unchanged is left alone, so older connections keep working.
    if ('' === integrazo_fwcrm_form_API::validate_instance_url($instance_url)) {
        $stored_url = $stored ? rtrim((string) ($stored['instance_url'] ?? ''), '/') : '';
        if ('' === $stored_url || $stored_url !== $instance_url) {
            $auth_data['message'] = __('Enter your Freshsales account address, for example https://yourcompany.myfreshworks.com.', 'crm-integration-freshworks-any-form');
            set_transient('integrazo_fwcrm_form_auth_data', $auth_data, 300);
            wp_safe_redirect($fail_url);
            exit;
        }
    }
    $api_instance = new integrazo_fwcrm_form_API($instance_url, $api_key, $account_id);
    $response = $api_instance->check_authentication('contacts');

    if (!empty($response['fields'])) {
        if ($account_id) {
            $integrazo_fwcrm_form_accountDBInstance->update_account($account_id, $account_name, $instance_url, $api_key);
            integrazo_fwcrm_form_API::clear_key_flag($account_id); // the key was just verified
            set_transient('integrazo_fwcrm_form_account_message', __('Account updated successfully.', 'crm-integration-freshworks-any-form'), 300);
        } else {
            $current_count = $integrazo_fwcrm_form_accountDBInstance->get_total_accounts();

            // Insert new account
            $account_id = $integrazo_fwcrm_form_accountDBInstance->insert_account($account_name, $instance_url, $api_key);

            // If this is the first account (count was 0 before insert)
            if ( $current_count == 0 ) {
                set_transient(
                    'integrazo_fwcrm_form_account_message',
                    __('Account added successfully. Next, go to the Setup tab and start your integration.', 'crm-integration-freshworks-any-form'),
                    300
                );
            } else {
                set_transient('integrazo_fwcrm_form_account_message', __('Account added successfully.', 'crm-integration-freshworks-any-form'), 300);
            }
        }
        delete_transient('integrazo_fwcrm_form_auth_data');
        wp_safe_redirect(integrazo_fwcrm_form_account_return_url($return, $setup_id, is_wp_error($account_id) ? 0 : (int) $account_id, true));
        exit;
    }

    if (isset($response['error']) && !empty($response['error'])) {
        $auth_data['message'] = esc_html($response['error']);
    } else {
        $auth_data['message'] = esc_html__('Authentication failed. Please verify your credentials and try again.', 'crm-integration-freshworks-any-form');
    }
    set_transient('integrazo_fwcrm_form_auth_data', $auth_data, 300);
    wp_safe_redirect($fail_url);
    exit;
}

add_action('admin_post_integrazo_fwcrm_form_account_authenticate', 'integrazo_fwcrm_form_handle_account_authenticate');


function integrazo_fwcrm_form_handle_delete_action()
{
    // Check if the delete account ID parameter is provided
    if (
        isset($_GET['page'], $_GET['tab'], $_GET['ac_action'], $_GET['ac_id']) &&
        $_GET['page'] === 'crm-integration-freshworks-any-form' &&
        $_GET['tab'] === 'accounts' &&
        $_GET['ac_action'] === 'delete'
    ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions.', 'crm-integration-freshworks-any-form' ) );
        }

        $account_id = intval($_GET['ac_id']);
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

        // Verify nonce for delete action
        if (!wp_verify_nonce($nonce, 'integrazo_fwcrm_form_delete_account_' . $account_id)) {
            wp_die(esc_html__('Security check failed.', 'crm-integration-freshworks-any-form'));
        }

        // The deletion is the shared function (the AJAX delete calls the same one).
        $result = integrazo_fwcrm_form_delete_connection($account_id);

        if ($result['success']) {
            set_transient('integrazo_fwcrm_form_account_message', $result['message'], 300);
        } else {
            set_transient('integrazo_fwcrm_form_account_message', __('Failed to delete the account. Please try again.', 'crm-integration-freshworks-any-form'), 300);
        }

        // Redirect to the connections page without 'ac_id' and '_wpnonce' in the URL
        wp_safe_redirect(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=connections'));
        exit;
    }
}
add_action('admin_init', 'integrazo_fwcrm_form_handle_delete_action');

// ---------------------------------------------------------------------------------------------------------------------------
// Actions of the Connections list. Shared functions (the caller verifies the nonce; the capability is checked here too) that
// return {success, message, error}. The old links and the AJAX endpoints below call the same functions.
// ---------------------------------------------------------------------------------------------------------------------------

/**
 * Removes a connection. Its integrations and their logs go with it (database cascade), as always.
 *
 * @param int $account_id Connection id.
 * @return array{success:bool,message:string,error:string}
 */
function integrazo_fwcrm_form_delete_connection($account_id)
{
    $account_id = intval($account_id);
    $message    = __('Account deleted successfully.', 'crm-integration-freshworks-any-form');

    if (!current_user_can('manage_options')) {
        return ['success' => false, 'message' => $message, 'error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form')];
    }
    if ($account_id < 1) {
        return ['success' => false, 'message' => $message, 'error' => __('Invalid connection.', 'crm-integration-freshworks-any-form')];
    }

    $deleted = (new integrazo_fwcrm_form_Account_Table())->delete_account($account_id);
    $ok      = $deleted && !is_wp_error($deleted);
    if ($ok) {
        integrazo_fwcrm_form_API::clear_key_flag($account_id);
    }

    return ['success' => (bool) $ok, 'message' => $message, 'error' => $ok ? '' : __('Failed to delete the account. Please try again.', 'crm-integration-freshworks-any-form')];
}

/**
 * Renames a connection (only its name changes; the address and the API key are not touched).
 *
 * @param int    $account_id Connection id.
 * @param string $name       New name.
 * @return array{success:bool,message:string,error:string,name?:string}
 */
function integrazo_fwcrm_form_rename_connection($account_id, $name)
{
    $name = trim(sanitize_text_field($name));

    if (!current_user_can('manage_options')) {
        return ['success' => false, 'message' => '', 'error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form')];
    }
    if (intval($account_id) < 1 || '' === $name) {
        return ['success' => false, 'message' => '', 'error' => __('Please enter a valid name.', 'crm-integration-freshworks-any-form')];
    }
    if (strlen($name) > 100) {
        return ['success' => false, 'message' => '', 'error' => __('The name is too long (100 characters at most).', 'crm-integration-freshworks-any-form')];
    }

    if (!(new integrazo_fwcrm_form_Account_Table())->rename_account($account_id, $name)) {
        return ['success' => false, 'message' => '', 'error' => __('Failed to rename the connection.', 'crm-integration-freshworks-any-form')];
    }

    return ['success' => true, 'message' => __('Connection renamed successfully.', 'crm-integration-freshworks-any-form'), 'error' => '', 'name' => $name];
}

// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every handler below starts with integrazo_fwcrm_form_ajax_guard(), which checks the nonce and the capability; ids are cast to positive integers by integrazo_fwcrm_form_posint().
add_action('wp_ajax_integrazo_fwcrm_form_rename_connection_action', 'integrazo_fwcrm_form_ajax_rename_connection');
function integrazo_fwcrm_form_ajax_rename_connection()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_rename_connection');
    $account_id = isset($_POST['account_id']) ? integrazo_fwcrm_form_posint(wp_unslash($_POST['account_id'])) : 0;
    $name       = isset($_POST['account_name']) ? sanitize_text_field(wp_unslash($_POST['account_name'])) : '';
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_rename_connection($account_id, $name));
}

/**
 * Edit connection popup: fills the saved API key into the (hidden) key box so it can be seen or replaced. The key is not
 * written into the page; the popup asks for it only when it is opened for one connection. Administrators only; the nonce is
 * the one the popup's own form already carries.
 */
add_action('wp_ajax_integrazo_fwcrm_form_get_connection_key', 'integrazo_fwcrm_form_ajax_get_connection_key');
function integrazo_fwcrm_form_ajax_get_connection_key()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form')]);
    }
    if (!isset($_POST['security']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), 'integrazo_fwcrm_form_account_authenticate')) {
        wp_send_json_error(['error' => __('Security check failed. Please refresh the page and try again.', 'crm-integration-freshworks-any-form')]);
    }
    $account_id = isset($_POST['account_id']) ? absint(wp_unslash($_POST['account_id'])) : 0;
    $stored     = $account_id ? (new integrazo_fwcrm_form_Account_Table())->get_single_account_data($account_id) : null;
    if (!$stored || empty($stored['api_key'])) {
        wp_send_json_error(['error' => __('The saved API key could not be loaded.', 'crm-integration-freshworks-any-form')]);
    }
    wp_send_json_success(['api_key' => (string) $stored['api_key']]);
}

add_action('wp_ajax_integrazo_fwcrm_form_delete_connection_action', 'integrazo_fwcrm_form_ajax_delete_connection');
function integrazo_fwcrm_form_ajax_delete_connection()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_delete_connection');
    $account_id = isset($_POST['account_id']) ? integrazo_fwcrm_form_posint(wp_unslash($_POST['account_id'])) : 0;
    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_delete_connection($account_id));
}
// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
