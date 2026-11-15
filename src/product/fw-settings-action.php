<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/** Limits for the notification fields (mirrored by the maxlength attributes and integrazo_fwcrm_form-settings.js). */
const INTEGRAZO_FWCRM_FORM_NOTIFY_EMAIL_MAX_LENGTH   = 255;
const INTEGRAZO_FWCRM_FORM_NOTIFY_SUBJECT_MAX_LENGTH = 150;
const INTEGRAZO_FWCRM_FORM_NOTIFY_MAX_RECIPIENTS     = 10;

/**
 * Validates a comma-separated list of email addresses.
 *
 * @param string $raw   Raw field value.
 * @param string $label Field name used in the error message.
 * @return array{ok:bool,value:string,error:string} Normalised value ("a@b.com, c@d.com") on success.
 */
function integrazo_fwcrm_form_validate_email_list($raw, $label)
{
    $raw = trim((string) $raw);

    if ('' === $raw) {
        /* translators: %s: field label */
        return array('ok' => false, 'value' => '', 'error' => sprintf(__('%s is required. Enter at least one email address.', 'crm-integration-freshworks-any-form'), $label));
    }
    if (strlen($raw) > INTEGRAZO_FWCRM_FORM_NOTIFY_EMAIL_MAX_LENGTH) {
        /* translators: 1: field label, 2: maximum number of characters */
        return array('ok' => false, 'value' => '', 'error' => sprintf(__('%1$s is too long (maximum %2$d characters).', 'crm-integration-freshworks-any-form'), $label, INTEGRAZO_FWCRM_FORM_NOTIFY_EMAIL_MAX_LENGTH));
    }

    $emails = array();
    foreach (explode(',', $raw) as $part) {
        $email = trim($part);
        if ('' === $email) {
            /* translators: %s: field label */
            return array('ok' => false, 'value' => '', 'error' => sprintf(__('%s has an empty entry. Separate email addresses with a single comma, with no extra commas.', 'crm-integration-freshworks-any-form'), $label));
        }
        if (!is_email($email) || !preg_match('/^[^\s@,;]+@[^\s@,;]+\.[A-Za-z]{2,}$/', $email)) {
            /* translators: 1: field label, 2: the invalid email address */
            return array('ok' => false, 'value' => '', 'error' => sprintf(__('%1$s: "%2$s" is not a valid email address. Use a comma to separate multiple emails.', 'crm-integration-freshworks-any-form'), $label, $email));
        }
        $emails[strtolower($email)] = $email;
    }

    if (count($emails) > INTEGRAZO_FWCRM_FORM_NOTIFY_MAX_RECIPIENTS) {
        /* translators: 1: field label, 2: maximum number of addresses */
        return array('ok' => false, 'value' => '', 'error' => sprintf(__('%1$s has too many addresses (maximum %2$d).', 'crm-integration-freshworks-any-form'), $label, INTEGRAZO_FWCRM_FORM_NOTIFY_MAX_RECIPIENTS));
    }

    return array('ok' => true, 'value' => implode(', ', array_values($emails)), 'error' => '');
}

/**
 * Saves the Notifications and General settings. Shared by the settings form (admin-post) and the AJAX save. The CALLER
 * verifies the nonce; the capability is checked here too.
 *
 * @param array $input Unslashed form values (integrazo_fwcrm_form_delete_data_on_uninstall, integrazo_fwcrm_form_error_notification,
 *                     integrazo_fwcrm_form_error_notification_email, integrazo_fwcrm_form_error_notification_subject,
 *                     integrazo_fwcrm_form_deactivate_notification, integrazo_fwcrm_form_deactivate_notification_email,
 *                     integrazo_fwcrm_form_menu).
 * @return array{success:bool,message:string,error:string,menu:string}
 */
function integrazo_fwcrm_form_save_settings(array $input)
{
    // Back to the sub-tab the person saved from (Notifications or General); anything else lands on General, as before.
    $menu = isset($input['integrazo_fwcrm_form_menu']) ? sanitize_key($input['integrazo_fwcrm_form_menu']) : 'settings';
    $menu = in_array($menu, array('notifications', 'settings'), true) ? $menu : 'settings';

    if (!current_user_can('manage_options')) {
        return array('success' => false, 'message' => '', 'error' => __('Insufficient permissions.', 'crm-integration-freshworks-any-form'), 'menu' => $menu);
    }

    // Sanitize and save the checkbox values and other inputs
    $delete_data_on_uninstall   = isset($input['integrazo_fwcrm_form_delete_data_on_uninstall']) && 'yes' === $input['integrazo_fwcrm_form_delete_data_on_uninstall'] ? 'yes' : 'no';
    $error_notification         = isset($input['integrazo_fwcrm_form_error_notification']) && 'yes' === $input['integrazo_fwcrm_form_error_notification'] ? 'yes' : 'no';
    $error_notification_email   = isset($input['integrazo_fwcrm_form_error_notification_email']) ? sanitize_text_field($input['integrazo_fwcrm_form_error_notification_email']) : '';
    $error_notification_subject = isset($input['integrazo_fwcrm_form_error_notification_subject']) ? sanitize_text_field($input['integrazo_fwcrm_form_error_notification_subject']) : '';

    $deactivate_notification       = isset($input['integrazo_fwcrm_form_deactivate_notification']) && 'yes' === $input['integrazo_fwcrm_form_deactivate_notification'] ? 'yes' : 'no';
    $deactivate_notification_email = isset($input['integrazo_fwcrm_form_deactivate_notification_email']) ? sanitize_text_field($input['integrazo_fwcrm_form_deactivate_notification_email']) : '';

    // An enabled notification needs valid recipients (and a subject for failed submissions).
    if ('yes' === $error_notification) {
        $check = integrazo_fwcrm_form_validate_email_list($error_notification_email, __('Failed-submission email: "Send to"', 'crm-integration-freshworks-any-form'));
        if (!$check['ok']) {
            return array('success' => false, 'message' => '', 'error' => $check['error'], 'menu' => $menu);
        }
        $error_notification_email = $check['value'];

        if ('' === trim($error_notification_subject)) {
            return array('success' => false, 'message' => '', 'error' => __('Failed-submission email: "Email subject" is required.', 'crm-integration-freshworks-any-form'), 'menu' => $menu);
        }
        if (strlen($error_notification_subject) > INTEGRAZO_FWCRM_FORM_NOTIFY_SUBJECT_MAX_LENGTH) {
            /* translators: %d: maximum number of characters */
            return array('success' => false, 'message' => '', 'error' => sprintf(__('Failed-submission email: "Email subject" is too long (maximum %d characters).', 'crm-integration-freshworks-any-form'), INTEGRAZO_FWCRM_FORM_NOTIFY_SUBJECT_MAX_LENGTH), 'menu' => $menu);
        }
    } else {
        $error_notification_email   = substr(trim($error_notification_email), 0, INTEGRAZO_FWCRM_FORM_NOTIFY_EMAIL_MAX_LENGTH);
        $error_notification_subject = substr(trim($error_notification_subject), 0, INTEGRAZO_FWCRM_FORM_NOTIFY_SUBJECT_MAX_LENGTH);
    }

    if ('yes' === $deactivate_notification) {
        $check = integrazo_fwcrm_form_validate_email_list($deactivate_notification_email, __('Deactivation email: "Send to"', 'crm-integration-freshworks-any-form'));
        if (!$check['ok']) {
            return array('success' => false, 'message' => '', 'error' => $check['error'], 'menu' => $menu);
        }
        $deactivate_notification_email = $check['value'];
    } else {
        $deactivate_notification_email = substr(trim($deactivate_notification_email), 0, INTEGRAZO_FWCRM_FORM_NOTIFY_EMAIL_MAX_LENGTH);
    }

    // Update options
    update_option('integrazo_fwcrm_form_delete_data_on_uninstall', $delete_data_on_uninstall);
    update_option('integrazo_fwcrm_form_error_notification', $error_notification);
    update_option('integrazo_fwcrm_form_error_notification_email', $error_notification_email);
    update_option('integrazo_fwcrm_form_error_notification_subject', $error_notification_subject);
    update_option('integrazo_fwcrm_form_deactivate_notification', $deactivate_notification);
    update_option('integrazo_fwcrm_form_deactivate_notification_email', $deactivate_notification_email);

    return array('success' => true, 'message' => __('Settings saved successfully.', 'crm-integration-freshworks-any-form'), 'error' => '', 'menu' => $menu);
}

/**
 * Handles saving settings for the plugin.
 */
function integrazo_fwcrm_form_settings()
{
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Insufficient permissions.', 'crm-integration-freshworks-any-form' ) );
    }

    // Verify nonce for security
    if (
        !isset($_POST['integrazo_fwcrm_form_settings_data_action_nonce']) ||
        !wp_verify_nonce(
            sanitize_text_field(wp_unslash($_POST['integrazo_fwcrm_form_settings_data_action_nonce'])),
            'integrazo_fwcrm_form_settings_data_action'
        )
    ) {
        wp_die(esc_html__('Security check failed.', 'crm-integration-freshworks-any-form'));
    }

    // The save is the shared function (the AJAX save calls the same one).
    $save_result = integrazo_fwcrm_form_save_settings(wp_unslash($_POST)); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is sanitized in integrazo_fwcrm_form_save_settings().
    if (empty($save_result['success'])) {
        wp_die(
            esc_html($save_result['error']),
            esc_html__('Settings not saved', 'crm-integration-freshworks-any-form'),
            array('back_link' => true)
        );
    }
    // Set transient for success message
    set_transient('integrazo_fwcrm_form_settings_saved', true, 30); // Transient expires after 30 seconds

    // Redirect with success notice, to the sub-tab the person saved from
    $redirect_url = add_query_arg(
        array(
            'page' => 'crm-integration-freshworks-any-form',
            'tab'  => 'settings',
            'menu' => $save_result['menu'],
        ),
        admin_url('admin.php')
    );

    wp_safe_redirect($redirect_url);
    exit;
}
add_action('admin_post_integrazo_fwcrm_form_delete_data_confirm', 'integrazo_fwcrm_form_settings');

/**
 * Sends the email alert when the plugin is deactivated (Settings > Notifications), to the addresses saved there.
 */
function integrazo_fwcrm_form_send_deactivation_alert()
{
    if ('yes' !== get_option('integrazo_fwcrm_form_deactivate_notification', 'no')) {
        return;
    }
    $emails = get_option('integrazo_fwcrm_form_deactivate_notification_email', '');
    if (empty($emails)) {
        return;
    }
    $email_list = array_filter(array_map('trim', explode(',', $emails)));
    if (empty($email_list)) {
        return;
    }

    $site_url = home_url();
    $subject  = __('Plugin Deactivated – Action Required', 'crm-integration-freshworks-any-form');

    // Who deactivated the plugin and when (the site's date and time format and timezone).
    $deactivated_by_user = wp_get_current_user();
    if ($deactivated_by_user instanceof WP_User && $deactivated_by_user->exists()) {
        $deactivated_by = sprintf(
            /* translators: 1: display name, 2: user login, 3: user email */
            esc_html__('Deactivated by: %1$s (%2$s, %3$s)', 'crm-integration-freshworks-any-form'),
            esc_html($deactivated_by_user->display_name),
            esc_html($deactivated_by_user->user_login),
            esc_html($deactivated_by_user->user_email)
        );
    } else {
        $deactivated_by = esc_html__('Deactivated by: Unknown (no logged-in user)', 'crm-integration-freshworks-any-form');
    }
    $deactivated_on = sprintf(
        /* translators: %s: date and time of the deactivation */
        esc_html__('Deactivated on: %s', 'crm-integration-freshworks-any-form'),
        esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format') . ' T'))
    );

    // HTML email body (inline styles: email clients ignore style sheets).
    $message  = '<html><body style="font-family: Arial, sans-serif; font-size:14px; color:#333;">';
    $message .= '<p style="margin:0 0 15px 0;">' . esc_html__('Hello,', 'crm-integration-freshworks-any-form') . '</p>';
    $message .= '<p style="margin:0 0 15px 0;">';
    $message .= sprintf(
        /* translators: 1: plugin name, 2: link to the website */
        esc_html__('The plugin %1$s has been deactivated on your website %2$s.', 'crm-integration-freshworks-any-form'),
        '<strong>' . esc_html__('Integration for Freshsales CRM', 'crm-integration-freshworks-any-form') . '</strong>',
        '<a href="' . esc_url($site_url) . '" target="_blank" style="color:#2271b1;text-decoration:none;">' . esc_html($site_url) . '</a>'
    );
    $message .= '</p>';
    $message .= '<p style="margin:0 0 15px 0;">' . $deactivated_by . '<br>' . $deactivated_on . '</p>';
    $message .= '<p style="margin:0 0 8px 0;"><strong>' . esc_html__('What this means:', 'crm-integration-freshworks-any-form') . '</strong></p>';
    $message .= '<ul style="margin:0 0 15px 20px; padding:0;">';
    $message .= '<li style="margin-bottom:4px;">' . esc_html__('All form integrations with Freshsales will stop working.', 'crm-integration-freshworks-any-form') . '</li>';
    $message .= '<li style="margin-bottom:4px;">' . esc_html__('Even if visitors submit forms, no records will be added in Freshsales.', 'crm-integration-freshworks-any-form') . '</li>';
    $message .= '<li style="margin-bottom:4px;">' . esc_html__('If you use the licensed (premium) version, deactivating the plugin removes the license from this site. Integrations that use premium features are paused until you enter your license key again.', 'crm-integration-freshworks-any-form') . '</li>';
    $message .= '</ul>';
    $message .= '<p style="margin:0 0 8px 0;"><strong>' . esc_html__('What you should do next:', 'crm-integration-freshworks-any-form') . '</strong></p>';
    $message .= '<ol style="margin:0 0 15px 20px; padding:0;">';
    $message .= '<li style="margin-bottom:4px;">' . esc_html__('Activate the plugin again from the Plugins page.', 'crm-integration-freshworks-any-form') . '</li>';
    $message .= '<li style="margin-bottom:4px;">' . wp_kses(__('Open the <strong>Setup</strong> page in the plugin.', 'crm-integration-freshworks-any-form'), array('strong' => array())) . '</li>';
    $message .= '<li style="margin-bottom:4px;">' . esc_html__('If you use the licensed (premium) version, go to Settings → License and enter your license key again.', 'crm-integration-freshworks-any-form') . '</li>';
    $message .= '<li style="margin-bottom:4px;">' . esc_html__('Integrations that use premium features switch back on automatically once the license is active. Check the Setup page to confirm your integrations are on.', 'crm-integration-freshworks-any-form') . '</li>';
    $message .= '</ol>';
    $message .= '<p style="margin:0 0 15px 0;">' . esc_html__('If this deactivation was not expected, please review who has access to your WordPress admin and your plugins.', 'crm-integration-freshworks-any-form') . '</p>';
    $message .= '<p style="margin:0;">' . esc_html__('Thank you.', 'crm-integration-freshworks-any-form') . '</p>';
    $message .= '</body></html>';

    $headers = array('Content-Type: text/html; charset=UTF-8');
    foreach ($email_list as $email) {
        wp_mail($email, $subject, $message, $headers);
    }
}

// AJAX version of the settings form: same shared function, own nonce.
add_action('wp_ajax_integrazo_fwcrm_form_save_settings_action', 'integrazo_fwcrm_form_ajax_save_settings');
function integrazo_fwcrm_form_ajax_save_settings()
{
    integrazo_fwcrm_form_ajax_guard('integrazo_fwcrm_form_save_settings');

    $input = array();
    foreach (array('integrazo_fwcrm_form_delete_data_on_uninstall', 'integrazo_fwcrm_form_error_notification', 'integrazo_fwcrm_form_error_notification_email', 'integrazo_fwcrm_form_error_notification_subject', 'integrazo_fwcrm_form_deactivate_notification', 'integrazo_fwcrm_form_deactivate_notification_email', 'integrazo_fwcrm_form_menu') as $key) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in integrazo_fwcrm_form_ajax_guard().
        if (isset($_POST[$key])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in integrazo_fwcrm_form_ajax_guard(); sanitized in integrazo_fwcrm_form_save_settings().
            $input[$key] = wp_unslash($_POST[$key]);
        }
    }

    integrazo_fwcrm_form_ajax_reply(integrazo_fwcrm_form_save_settings($input));
}

function integrazo_fwcrm_form_process_request_key($key)
{
    try {
        // Validate and sanitize the input key
        $key = sanitize_text_field($key);

        // API endpoint for request processing
        $api_endpoint = 'https://www.zohoapis.in/creator/custom/plugcrux/request_key?publickey=j8eF7tDbf5VMNveC4yjzE5uDR';

        // Gather other details dynamically
        $current_site_url = esc_url(home_url()) ?: 'unknown';

        $plugin_file = WP_PLUGIN_DIR . '/crm-integration-freshworks-any-form/crm-integration-freshworks-any-form.php';

        // Check if the plugin file exists
        if (file_exists($plugin_file)) {
            $plugin_data = get_plugin_data($plugin_file);
            $plugin_version = isset($plugin_data['Version']) ? sanitize_text_field($plugin_data['Version']) : 'unknown';
            $plugin_name = isset($plugin_data['Name']) ? sanitize_text_field($plugin_data['Name']) : 'unknown';
        } else {
            // Set default values if the plugin file does not exist
            $plugin_version = 'unknown';
            $plugin_name = 'unknown';
        }

        // Safely fetch plugin details
        $php_version = phpversion() ?: 'unknown';
        $wp_version = get_bloginfo('version') ?: 'unknown';

        // Prepare the request body
        $body = [
            'request_key' => $key,
            'code' => "9019077656805",
            'otherDetails' => [
                'site_url' => $current_site_url,
                'plugin_version' => $plugin_version,
                'plugin_name' => $plugin_name,
                'php_version' => $php_version,
                'wp_version' => $wp_version
            ],
        ];

        // Convert body to JSON
        $body_json = wp_json_encode($body);

        // Make the API request
        $response = wp_remote_post($api_endpoint, [
            'body' => $body_json,
            'timeout' => 60,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
        ]);

        // Check for errors
        if (is_wp_error($response)) {
            set_transient('integrazo_fwcrm_form_license_fail', "A network error occurred. Please check your connection and try again.", 300);
            wp_safe_redirect(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=license'));
            exit;
        }

        // Decode the JSON response
        $response_body = wp_remote_retrieve_body($response);
        $response_data = json_decode($response_body, true);
        // Validate and handle the response
        if (is_array($response_data) && isset($response_data['code']) && $response_data['code'] === 3000) {
            if (!empty($response_data['result']['session_key'])) {
                // Save the session key in WordPress options
                update_option('integrazo_fwcrm_form_session_key', sanitize_text_field($response_data['result']['session_key']));
                update_option('integrazo_fwcrm_form_session_plan', sanitize_text_field($response_data['result']['plan']));
                // Save the request key in WordPress options
                update_option('integrazo_fwcrm_form_request_key', sanitize_text_field($key));
                integrazo_fwcrm_form_License_Check::on_activated(); // next re-check in 10 days; paused integrations come back

                // Set a transient to indicate success
                set_transient('integrazo_fwcrm_form_license_success', sanitize_text_field($response_data['result']['message']), 300);
            } else {
                // Set a transient to indicate failure
                $error_message = isset($response_data['result']['message']) ? $response_data['result']['message'] : 'Invalid license key.';
                set_transient('integrazo_fwcrm_form_license_fail', sanitize_text_field($error_message), 300);
            }
        } else {
            set_transient('integrazo_fwcrm_form_license_fail', 'Key verification unsuccessful. Please recheck and try again.', 300);
        }
    } catch (Throwable $e) {
        set_transient('integrazo_fwcrm_form_license_fail', "Something went wrong. Please try again later.", 300);
    } finally {
        // Redirect to the settings page
        wp_safe_redirect(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=license'));
        exit;
    }
}

function integrazo_fwcrm_form_revoke_request_key($key)
{
    try {
        // Validate and sanitize the input key
        $key = sanitize_text_field($key);

        // API endpoint for request processing
        $api_endpoint = 'https://www.zohoapis.in/creator/custom/plugcrux/revoke_key?publickey=O7ykQPzAhHX4tdZ25MSqn8kZJ';

        // Gather other details dynamically
        $current_site_url = esc_url(home_url()) ?: 'unknown';

        $plugin_file = WP_PLUGIN_DIR . '/crm-integration-freshworks-any-form/crm-integration-freshworks-any-form.php';

        // Check if the plugin file exists
        if (file_exists($plugin_file)) {
            $plugin_data = get_plugin_data($plugin_file);
            $plugin_version = isset($plugin_data['Version']) ? sanitize_text_field($plugin_data['Version']) : 'unknown';
            $plugin_name = isset($plugin_data['Name']) ? sanitize_text_field($plugin_data['Name']) : 'unknown';
        } else {
            // Set default values if the plugin file does not exist
            $plugin_version = 'unknown';
            $plugin_name = 'unknown';
        }

        // Safely fetch plugin details
        $php_version = phpversion() ?: 'unknown';
        $wp_version = get_bloginfo('version') ?: 'unknown';

        // Prepare the request body
        $body = [
            'request_key' => $key,
            'code' => "9019077656805",
            'otherDetails' => [
                'site_url' => $current_site_url,
                'plugin_version' => $plugin_version,
                'plugin_name' => $plugin_name,
                'php_version' => $php_version,
                'wp_version' => $wp_version
            ],
        ];

        // Convert body to JSON
        $body_json = wp_json_encode($body);

        // Make the API request
        $response = wp_remote_post($api_endpoint, [
            'body' => $body_json,
            'timeout' => 60,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
        ]);

        // Check for errors
        if (is_wp_error($response)) {
            set_transient('integrazo_fwcrm_form_license_fail', "A network error occurred. Please check your connection and try again.", 300);
            wp_safe_redirect(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=license'));
            exit;
        }

        // Decode the JSON response
        $response_body = wp_remote_retrieve_body($response);
        $response_data = json_decode($response_body, true);
        // Validate and handle the response
        if (is_array($response_data) && isset($response_data['code']) && $response_data['code'] === 3000) {
            if (!empty($response_data['result']['session_key'])) {
                // Save the session key in WordPress options
                delete_option('integrazo_fwcrm_form_session_key');
                delete_option('integrazo_fwcrm_form_session_plan');
                // Save the request key in WordPress options
                delete_option('integrazo_fwcrm_form_request_key');
                integrazo_fwcrm_form_License_Check::clear();
                (new integrazo_fwcrm_form_FieldMapping())->block_field_mapping(); // licence deactivated: pause Pro integrations

                // Set a transient to indicate success
                set_transient('integrazo_fwcrm_form_license_success', sanitize_text_field($response_data['result']['message']), 300);
            } else {
                // Set a transient to indicate failure
                $error_message = isset($response_data['result']['message']) ? $response_data['result']['message'] : 'Invalid license key.';
                set_transient('integrazo_fwcrm_form_license_fail', sanitize_text_field($error_message), 300);
            }
        } else {
            set_transient('integrazo_fwcrm_form_license_fail', 'Key verification unsuccessful. Please recheck and try again.', 300);
        }
    } catch (Throwable $e) {
        set_transient('integrazo_fwcrm_form_license_fail', "Something went wrong. Please try again later.", 300);
    } finally {
        // Redirect to the settings page
        wp_safe_redirect(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=license'));
        exit;
    }
}

function integrazo_fwcrm_form_uninstall()
{
    try {
        // Validate the session key
        $session = integrazo_fwcrm_form_is_valid_key();
        if ($session) {
            // Retrieve and sanitize the session key
            $key = get_option('integrazo_fwcrm_form_request_key', '');
            $key = sanitize_text_field($key);

            if (!empty($key)) {
                // API endpoint for uninstall request
                $api_endpoint = 'https://www.zohoapis.in/creator/custom/plugcrux/uninstall?publickey=CvvaFnSr4y1664E1hxGBFhYKC';

                // Gather dynamic details
                $current_site_url = esc_url(home_url());
                $plugin_file = WP_PLUGIN_DIR . '/crm-integration-freshworks-any-form/crm-integration-freshworks-any-form.php';

                // Initialize default values
                $plugin_version = 'unknown';
                $plugin_name = 'unknown';

                // Check if the plugin file exists and fetch plugin details
                if (file_exists($plugin_file)) {
                    // Use `get_plugin_data` to retrieve plugin details
                    $plugin_data = get_plugin_data($plugin_file, false, false);

                    $plugin_version = isset($plugin_data['Version']) ? sanitize_text_field($plugin_data['Version']) : 'unknown';
                    $plugin_name = isset($plugin_data['Name']) ? sanitize_text_field($plugin_data['Name']) : 'unknown';
                }

                // Fetch server and WordPress details safely
                $php_version = sanitize_text_field(phpversion() ?: 'unknown');
                $wp_version = sanitize_text_field(get_bloginfo('version') ?: 'unknown');

                // Prepare request body
                $body = [
                    'request_key' => $key,
                    'code' => "9019077656805",
                    'otherDetails' => [
                        'site_url' => $current_site_url,
                        'plugin_version' => $plugin_version,
                        'plugin_name' => $plugin_name,
                        'php_version' => $php_version,
                        'wp_version' => $wp_version,
                    ],
                ];

                // Convert request body to JSON
                $body_json = wp_json_encode($body);

                // Make the API request
                wp_remote_post($api_endpoint, [
                    'body' => $body_json,
                    'timeout' => 60,
                    'headers' => [
                        'Content-Type' => 'application/json',
                    ],
                ]);

                // Clean up options after uninstall
                delete_option('integrazo_fwcrm_form_session_key');
                delete_option('integrazo_fwcrm_form_session_plan');
                delete_option('integrazo_fwcrm_form_request_key');
            }
        }
    } catch (Throwable $e) {
        // Silently catch exceptions without logging
    }
}


function integrazo_fwcrm_form_is_valid_key()
{
    // Retrieve session data from options
    $session = get_option('integrazo_fwcrm_form_session_key', null);
    if (!empty($session)) {
        // Decode the session key
        $decoded_session = base64_decode($session, true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the stored value's format (not obfuscation of code); kept for compatibility.

        // Ensure the session key was successfully decoded and is numeric
        if ($decoded_session !== false && is_numeric($decoded_session)) {
            $current_time = round(microtime(true) * 1000); // Current time in milliseconds

            // Check if the decoded session key is greater than the current time
            if ((is_numeric($decoded_session) && (int)$decoded_session > $current_time)) {
                return true; // License is valid
            }
        }
    }

    // If the session is not valid, return false
    return false;
}


/**
 * Sends an email with error log details fetched by log ID.
 *
 * @param int $log_id The ID of the error log to fetch and send.
 */
function integrazo_fwcrm_form_send_error_log_details_email_by_log_id($log_id)
{
    try {
        $send_mail_status = get_option('integrazo_fwcrm_form_error_notification', '');
        if ($send_mail_status === "yes") {
            $integrazo_fwcrm_form_errorLogDBInstance = new integrazo_fwcrm_form_ErrorLog();
            $integrazo_fwcrm_form_fieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();
            // Fetch error log details using the log ID
            $error_log_details = $integrazo_fwcrm_form_errorLogDBInstance->get_error_log($log_id);

            // Extract relevant details
            $integration_name = $integrazo_fwcrm_form_fieldMappingDBInstance->get_integration_name($error_log_details->integration_id ?? '');
            $error_type = $error_log_details->error_type ?? 'N/A';
            $retry_count = $error_log_details->retry_count ?? 'N/A';
            $created_at = $error_log_details->created_at ?? 'N/A';
            $form_data = $error_log_details->form_data ?? array();

            // Fetch recipient email and subject from options
            $recipient_email = get_option('integrazo_fwcrm_form_error_notification_email', '');
            $email_subject = get_option('integrazo_fwcrm_form_error_notification_subject', __('Error Log Details', 'crm-integration-freshworks-any-form'));

            if (empty($recipient_email)) {
                return; // Skip if recipient email is not set
            }

            // At most one e-mail per connection and error type per hour; the log row is always written. Suppressed
            // failures are counted and reported in the next e-mail.
            $mapping_row = $integrazo_fwcrm_form_fieldMappingDBInstance->get_mapping($error_log_details->integration_id ?? 0);
            $gate_hash   = md5((string) ($mapping_row->account_id ?? 0) . '|' . (string) $error_type);
            $gate_name   = 'integrazo_fwcrm_form_mail_gate_' . $gate_hash;
            $skip_name   = 'integrazo_fwcrm_form_mail_skipped_' . $gate_hash;
            if (get_transient($gate_name)) {
                set_transient($skip_name, (int) get_transient($skip_name) + 1, DAY_IN_SECONDS);
                return;
            }
            set_transient($gate_name, 1, HOUR_IN_SECONDS);
            $suppressed = (int) get_transient($skip_name);
            delete_transient($skip_name);

            // Prepare the email content
            $content = '<html><body>';
            if ($suppressed > 0) {
                /* translators: %d: number of e-mails not sent in the last hour */
                $content .= '<p>' . esc_html(sprintf(_n('%d similar failure was not e-mailed in the last hour.', '%d similar failures were not e-mailed in the last hour.', $suppressed, 'crm-integration-freshworks-any-form'), $suppressed)) . '</p>';
            }
            $content .= '<h3>' . esc_html__('Error Log Details', 'crm-integration-freshworks-any-form') . '</h3>';
            $content .= '<table style="border-collapse: collapse; width: 100%; border: 1px solid #ddd;">';
            $content .= '<tr><th style="padding: 8px; text-align: left; background: #f4f4f4;">' . esc_html__('Integration Name', 'crm-integration-freshworks-any-form') . '</th><td style="padding: 8px;">' . esc_html($integration_name) . '</td></tr>';
            $content .= '<tr><th style="padding: 8px; text-align: left; background: #f4f4f4;">' . esc_html__('Error Type', 'crm-integration-freshworks-any-form') . '</th><td style="padding: 8px;">' . esc_html($error_type) . '</td></tr>';
            $content .= '<tr><th style="padding: 8px; text-align: left; background: #f4f4f4;">' . esc_html__('Created At', 'crm-integration-freshworks-any-form') . '</th><td style="padding: 8px;">' . esc_html($created_at) . '</td></tr>';
            $content .= '</table>';

            $content .= '<h4>' . esc_html__('Form Data', 'crm-integration-freshworks-any-form') . '</h4>';
            $content .= '<table style="border-collapse: collapse; width: 100%; border: 1px solid #ddd;">';
            if (!empty($form_data)) {
                foreach ($form_data as $key => $value) {
                    $content .= '<tr>';
                    $content .= '<th style="padding: 8px; text-align: left; background: #f4f4f4;">' . esc_html($key) . '</th>';
                    $content .= '<td style="padding: 8px;">' . esc_html($value) . '</td>';
                    $content .= '</tr>';
                }
            } else {
                $content .= '<tr><td colspan="2" style="padding: 8px; text-align: center;">' . esc_html__('No form data available', 'crm-integration-freshworks-any-form') . '</td></tr>';
            }
            $content .= '</table>';

            $content .= '<p>' . esc_html__('Thank you,', 'crm-integration-freshworks-any-form') . '<br><strong>' . esc_html__('Integrazo Plugin Team', 'crm-integration-freshworks-any-form') . '</strong></p>';
            $content .= '</body></html>';

            // Set email headers
            $headers = array(
                'Content-Type: text/html; charset=UTF-8'
            );

            // Send the email
            wp_mail($recipient_email, $email_subject, $content, $headers);
        }
    } catch (Throwable $e) {
        // Log the exception for debugging
    }
}
