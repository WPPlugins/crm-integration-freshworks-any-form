<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

// Hook to display the admin notice only on the plugin settings page
add_action('admin_notices', 'integrazo_fwcrm_form_admin_review_notice');

function integrazo_fwcrm_form_admin_review_notice()
{
    // Check if the review notice is enabled
    if (get_option('integrazo_fwcrm_form_review_enabled') !== 'yes') {
        return; // Do not show if the option is not set to "yes"
    }

    // Show only on the "Integrate Any Form with  CRM" settings page
    $current_screen = get_current_screen();
    if ($current_screen->id !== 'toplevel_page_crm-integration-freshworks-any-form') {
        return;
    }

    // Check if the user has permanently dismissed the notice
    if (get_option('integrazo_fwcrm_form_review_dismissed') === 'yes') {
        return;
    }

    // Check if the user selected "Remind Me Later" and calculate the delay
    $remind_me_time = get_option('integrazo_fwcrm_form_review_remind_me_later');
    if ($remind_me_time && $remind_me_time > (time() * 1000)) {
        return; // Do not show if the reminder time has not yet passed
    }
    // Generate a nonce for security
    $nonce = wp_create_nonce('integrazo_fwcrm_form_review_nonce');
    // Review link (Modify this URL with your plugin's review page)
    $review_url = 'https://wordpress.org/plugins/crm-integration-freshworks-any-form/#reviews';

    echo '<div class="notice notice-info" id="iafwhc-review-notice">
        <p><strong>' . esc_html__( 'Help us improve Freshsales Integration!', 'crm-integration-freshworks-any-form' ) . '</strong></p>
        <p>' . esc_html__( 'If you like our plugin, please take a moment to share your experience. Your feedback helps us enhance functionality and fix any issues.', 'crm-integration-freshworks-any-form' ) . '</p>
        <p>
            <a href="' . esc_url($review_url) . '" target="_blank">' . esc_html__( 'Give Review', 'crm-integration-freshworks-any-form' ) . '</a> |
            <a href="#" id="iafwhc-review-later" data-nonce="' . esc_attr($nonce) . '">' . esc_html__( 'Remind Me Later', 'crm-integration-freshworks-any-form' ) . '</a> |
            <a href="#" id="iafwhc-review-dismiss" data-nonce="' . esc_attr($nonce) . '">' . esc_html__( 'Already Provided', 'crm-integration-freshworks-any-form' ) . '</a>
        </p>
    </div>';
}

// Handle AJAX requests
add_action('wp_ajax_integrazo_fwcrm_form_review_action', 'integrazo_fwcrm_form_review_action');

function integrazo_fwcrm_form_review_action()
{
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'Insufficient permissions.', 'crm-integration-freshworks-any-form' ) ), 403 );
        return;
    }

    if (!isset($_POST['nonce'])) {
        wp_send_json_error(array('message' => 'Nonce is missing!'), 403);
    }

    // Properly unslash and sanitize the nonce before verification
    $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));

    if (!wp_verify_nonce($nonce, 'integrazo_fwcrm_form_review_nonce')) {
        wp_send_json_error(array('message' => 'Invalid nonce!'), 403);
    }

    if (isset($_POST['action_type'])) {
        $action_type = sanitize_text_field( wp_unslash( $_POST['action_type'] ) );
        if ( $action_type === 'dismiss' ) {
            update_option('integrazo_fwcrm_form_review_dismissed', 'yes'); // Permanently dismiss
        } elseif ( $action_type === 'later' ) {
            update_option('integrazo_fwcrm_form_review_remind_me_later', time() * 1000 + (7 * DAY_IN_SECONDS * 1000)); // Store as milliseconds
        }
    }
    wp_send_json_success();
}

// Function to enable or disable review notice
function integrazo_fwcrm_form_enable_review_notice($enable = 'yes')
{
    update_option('integrazo_fwcrm_form_review_enabled', $enable);
}
