<?php
// If this file is called directly, abort.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Function to delete plugin options
function delete_integrazo_options($site_id = null)
{
    global $wpdb;

    $options = [
        'integrazo_fwcrm_form_delete_data_on_uninstall',
        'integrazo_fwcrm_form_error_notification',
        'integrazo_fwcrm_form_error_notification_email',
        'integrazo_fwcrm_form_error_notification_subject'
    ];

    if ($site_id !== null) {
        switch_to_blog($site_id); // Switch to the specific site
    }

    foreach ($options as $option) {
        delete_option($option); // Delete each option
    }

    if ($site_id !== null) {
        restore_current_blog(); // Restore to the original site
    }
}

// Function to delete plugin tables
function delete_integrazo_tables($site_id = null)
{
    global $wpdb;

    // List of plugin-related tables
    $table_list = [
        'integrazo_fwcrm_form_error_log',
        'integrazo_fwcrm_form_field_mapping',
        'integrazo_fwcrm_form_account_details',
    ];

    if ($site_id !== null) {
        switch_to_blog($site_id); // Switch to the specific site
    }

    // Disable foreign key checks
    $wpdb->query("SET FOREIGN_KEY_CHECKS = 0");
    foreach ($table_list as $table) {
        $full_table_name = $wpdb->get_blog_prefix() . $table;
        error_log("Dropping table: $full_table_name");
        $result = $wpdb->query("DROP TABLE IF EXISTS `$full_table_name`");
        if ($result === false) {
            error_log("Error dropping table $full_table_name: " . $wpdb->last_error);
        }
    }
    // Re-enable foreign key checks
    $wpdb->query("SET FOREIGN_KEY_CHECKS = 1");

    if ($site_id !== null) {
        restore_current_blog(); // Restore to the original site
    }
}

// Main uninstallation process
if (is_multisite()) {
    // Handle network-wide uninstall
    $sites = get_sites(['fields' => 'ids']);
    foreach ($sites as $site_id) {
        switch_to_blog($site_id); // Switch to the specific site
        $delete_status = get_option('integrazo_fwcrm_form_delete_data_on_uninstall', '');
        if ($delete_status === 'yes') {
            delete_integrazo_options(); // Delete options for the site
            delete_integrazo_tables(); // Delete tables for the site
        }
        restore_current_blog(); // Restore the original site context after processing
    }
} else {
    $delete_status = get_option('integrazo_fwcrm_form_delete_data_on_uninstall', '');
    if ($delete_status === 'yes') {
        delete_integrazo_options(); // Delete options for the current site
        delete_integrazo_tables(); // Delete tables for the current site
    }
}

