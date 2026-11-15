<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function integrazo_fwcrm_form_process_request_handler()
{
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions.', 'crm-integration-freshworks-any-form' ) );
    }

    // Verify nonce for security
    if (
        !isset($_POST['integrazo_fwcrm_form_request_key_nonce']) ||
        !wp_verify_nonce(
            sanitize_text_field(wp_unslash($_POST['integrazo_fwcrm_form_request_key_nonce'])),
            'integrazo_fwcrm_form_request_key_action'
        )
    ) {
        set_transient('integrazo_fwcrm_form_license_fail', __('Session expired. Please refresh the page and try again.', 'crm-integration-freshworks-any-form'), 300);
        wp_safe_redirect(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=license'));
        exit;
    }
    // Sanitize and retrieve the request key
    $request_key = isset($_POST['integrazo_fwcrm_form_request_key'])
        ? sanitize_text_field(wp_unslash($_POST['integrazo_fwcrm_form_request_key']))
        : '';
    if (empty($request_key)) {
        set_transient('integrazo_fwcrm_form_license_fail', __('Key not found. Please enter a valid key to proceed.', 'crm-integration-freshworks-any-form'), 300);
        wp_safe_redirect(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=license'));
        exit;
    }

    // Determine which button was clicked
    if (isset($_POST['integrazo_fwcrm_form_process_request_key'])) {
        // Process Key Button clicked
        integrazo_fwcrm_form_process_request_key($request_key);
    } elseif (isset($_POST['integrazo_fwcrm_form_revoke_request_key'])) {
        // Deactivate Key Button clicked
        integrazo_fwcrm_form_revoke_request_key($request_key);
    } else {
        set_transient('integrazo_fwcrm_form_license_fail', __('Invalid action. Please try again.', 'crm-integration-freshworks-any-form'), 300);
        wp_safe_redirect(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=license'));
        exit;
    }
}
add_action('admin_post_integrazo_fwcrm_form_process_request', 'integrazo_fwcrm_form_process_request_handler');
