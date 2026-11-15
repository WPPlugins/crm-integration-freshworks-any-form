<?php
// If this file is called directly, abort.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Delete plugin options.
 *
 * @param int|null $site_id Optional. Site ID for multisite, defaults to null.
 */
function integrazo_fwcrm_form_delete_options($site_id = null)
{
    $options = [
        'integrazo_fwcrm_form_delete_data_on_uninstall',
        'integrazo_fwcrm_form_error_notification',
        'integrazo_fwcrm_form_error_notification_email',
        'integrazo_fwcrm_form_error_notification_subject',
        'integrazo_fwcrm_form_review_enabled',
        'integrazo_fwcrm_form_review_dismissed',
        'integrazo_fwcrm_form_review_remind_me_later',
        // 2.0.0
        'integrazo_fwcrm_form_upgrade_version',
        'integrazo_fwcrm_form_filter_column',
        'integrazo_fwcrm_form_deactivate_notification',
        'integrazo_fwcrm_form_deactivate_notification_email',
        'integrazo_fwcrm_form_invalid_key',
        'integrazo_fwcrm_form_license_paused',
        'integrazo_fwcrm_form_grandfathered',
        'integrazo_fwcrm_form_grandfathered_built',
        'integrazo_fwcrm_form_license_last_check',
        'integrazo_fwcrm_form_license_next_check',
        'integrazo_fwcrm_form_license_last_result',
        'integrazo_fwcrm_form_license_removed_notice',
        'integrazo_fwcrm_form_license_check_lock',
        'integrazo_fwcrm_form_license_strikes',
        'integrazo_fwcrm_form_license_grace',
        'integrazo_fwcrm_form_session_key',
        'integrazo_fwcrm_form_session_plan',
        'integrazo_fwcrm_form_request_key',
    ];

    // Switch to the specific site if a site ID is provided (multisite support)
    if ($site_id !== null && is_multisite()) {
        switch_to_blog($site_id);
    }

    foreach ($options as $option) {
        delete_option($option); // Delete each option
    }

    // One-time messages kept for a few minutes.
    $transients = [
        'integrazo_fwcrm_form_account_error',
        'integrazo_fwcrm_form_account_message',
        'integrazo_fwcrm_form_auth_data',
        'integrazo_fwcrm_form_error_log_fail',
        'integrazo_fwcrm_form_error_log_success',
        'integrazo_fwcrm_form_license_fail',
        'integrazo_fwcrm_form_license_success',
        'integrazo_fwcrm_form_settings_saved',
        'integrazo_fwcrm_form_setup_fail',
        'integrazo_fwcrm_form_setup_message',
    ];
    foreach ($transients as $transient) {
        delete_transient($transient);
    }

    // The failure e-mail throttle (one gate and one counter per connection and error type).
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('_transient_integrazo_fwcrm_form_mail_') . '%',
        $wpdb->esc_like('_transient_timeout_integrazo_fwcrm_form_mail_') . '%',
        $wpdb->esc_like('_site_transient_integrazo_fwcrm_form_mail_') . '%',
        $wpdb->esc_like('_site_transient_timeout_integrazo_fwcrm_form_mail_') . '%'
    ));

    // Restore the current site if a site ID was provided
    if ($site_id !== null && is_multisite()) {
        restore_current_blog();
    }
}

/**
 * Delete plugin tables.
 *
 * @param int|null $site_id Optional. Site ID for multisite, defaults to null.
 */
function integrazo_fwcrm_form_delete_tables($site_id = null)
{
    global $wpdb;

    $table_list = [
        'integrazo_fwcrm_form_error_log',
        'integrazo_fwcrm_form_field_mapping',
        'integrazo_fwcrm_form_account_details',
    ];

    // Switch to the specific site if a site ID is provided (multisite support)
    if ($site_id !== null && is_multisite()) {
        switch_to_blog($site_id);
    }

    foreach ($table_list as $table) {
        $full_table_name = $wpdb->prefix . $table;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
        $wpdb->query("DROP TABLE IF EXISTS `{$full_table_name}`");
    }

    // Restore the current site if a site ID was provided
    if ($site_id !== null && is_multisite()) {
        restore_current_blog();
    }
}

/**
 * Main uninstallation process.
 */
function integrazo_fwcrm_form_run_uninstall()
{
    if (is_multisite()) {
        // Handle network-wide uninstall
        $sites = get_sites(['fields' => 'ids']);
        foreach ($sites as $site_id) {
            // Switch to each site
            switch_to_blog($site_id);

            // Check if data deletion is enabled
            $delete_status = get_option('integrazo_fwcrm_form_delete_data_on_uninstall', '');
            if ($delete_status === 'yes') {
                integrazo_fwcrm_form_delete_options($site_id);
                integrazo_fwcrm_form_delete_tables($site_id);
            }

            // Restore the original site context
            restore_current_blog();
        }
    } else {
        // Handle single-site uninstall
        $delete_status = get_option('integrazo_fwcrm_form_delete_data_on_uninstall', '');
        if ($delete_status === 'yes') {
            integrazo_fwcrm_form_delete_options();
            integrazo_fwcrm_form_delete_tables();
        }
    }
}

// Execute the uninstallation process
integrazo_fwcrm_form_run_uninstall();
