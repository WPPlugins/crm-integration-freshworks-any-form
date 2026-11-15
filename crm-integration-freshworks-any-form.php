<?php

/**
 * Plugin Name: Integration for Freshsales CRM
 * Plugin URI: https://integrazo.com/products/freshworks-crm-integration-with-any-form
 * Description: Connect Contact Form 7, WPForms, Elementor Forms, Gravity Forms, and more form submissions with Freshsales CRM.
 * Version: 2.0.0
 * Author: Integrazo
 * Author URI: https://integrazo.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: crm-integration-freshworks-any-form
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Tested up to: 7.1
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants.
define('INTEGRAZO_FWCRM_FORM_VERSION', '2.0.0');
define('INTEGRAZO_FWCRM_FORM_PLUGIN_FILE', __FILE__);
define('INTEGRAZO_FWCRM_FORM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('INTEGRAZO_FWCRM_FORM_PLUGIN_URL', plugin_dir_url(__FILE__));
// Product / renew page on integrazo.com - the single source for every Renew / Upgrade link.
define('INTEGRAZO_FWCRM_FORM_PRODUCT_URL', 'https://integrazo.com/products/freshworks-crm-integration-with-any-form');

// Include core functionality files.
require_once INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/includes.php';


/**
 * One-time housekeeping after an update: takes the list of what existing integrations already use (so a Free site's
 * integrations keep working) before any licence sweep can pause them, and forgets API-key flags of deleted connections.
 */
function integrazo_fwcrm_form_maybe_upgrade()
{
    integrazo_fwcrm_form_FieldMapping::ensure_filter_column();
    if (get_option('integrazo_fwcrm_form_upgrade_version') === INTEGRAZO_FWCRM_FORM_VERSION) {
        return;
    }
    $flags = get_option(integrazo_fwcrm_form_API::OPT_INVALID_KEY, []);
    if (is_array($flags) && !empty($flags)) {
        $accounts = new integrazo_fwcrm_form_Account_Table();
        foreach (array_keys($flags) as $account_id) {
            if (!$accounts->get_single_account_data($account_id)) {
                integrazo_fwcrm_form_API::clear_key_flag($account_id);
            }
        }
    }
    update_option('integrazo_fwcrm_form_upgrade_version', INTEGRAZO_FWCRM_FORM_VERSION, false);
}
add_action('admin_init', 'integrazo_fwcrm_form_maybe_upgrade');

/**
 * Plugin activation callback.
 *
 * @param bool $network_wide Indicates if the activation is for a network of sites.
 */
function integrazo_fwcrm_form_activate($network_wide)
{
    // List of class instances for table creation
    $db_classes = [
        'integrazo_fwcrm_form_Account_Table',
        'integrazo_fwcrm_form_FieldMapping',
        'integrazo_fwcrm_form_ErrorLog',
    ];

    // Helper function to create tables for each class
    $create_tables = function () use ($db_classes) {
        foreach ($db_classes as $class_name) {
            if (class_exists($class_name)) {
                $instance = new $class_name();
                if (method_exists($instance, 'create_table')) {
                    $instance->create_table();
                }
            }
        }
    };

    // Multisite handling: loop through all sites in the network
    if (is_multisite() && $network_wide) {
        foreach (get_sites() as $site) {
            switch_to_blog($site->blog_id);
            $create_tables(); // Create tables for the current site
            restore_current_blog();
        }
    } else {
        $create_tables(); // Single-site activation
    }
}

// Activation and deactivation hooks
register_activation_hook(__FILE__, 'integrazo_fwcrm_form_activate');



/**
 * Function to handle tasks during plugin deactivation
 */
function integrazo_fwcrm_form_deactivate($network_wide)
{
    integrazo_fwcrm_form_send_deactivation_alert(); // the "Email me if this plugin is deactivated" setting (before anything is cleared)

    // Order matters: the Pro-using integrations are paused (and remembered) while the licence is still there, then the
    // licence is released as before. A later licence activation switches the remembered integrations back on.
    $deactivate_site = function () {
        (new integrazo_fwcrm_form_FieldMapping())->block_field_mapping();
        integrazo_fwcrm_form_uninstall(); // releases the licence on the licence server and removes the licence options
        integrazo_fwcrm_form_License_Check::clear(); // the licence re-check's own options
    };

    if (is_multisite() && $network_wide) {
        // Handle network-wide deactivation
        $sites = get_sites(array('fields' => 'ids')); // Fetch only site IDs for efficiency
        foreach ($sites as $site_id) {
            switch_to_blog($site_id); // Switch to the current site in the loop
            $deactivate_site();
            restore_current_blog(); // Restore the original site context
        }
    } else {
        // Handle single site deactivation
        $deactivate_site();
    }
}

// Hook for plugin deactivation
register_deactivation_hook(__FILE__, 'integrazo_fwcrm_form_deactivate');

/**
 * Add a "Settings" link to the plugin action links on the Plugins page.
 *
 * @param array $links Existing plugin action links.
 * @return array Modified plugin action links.
 */
function integrazo_fwcrm_form_plugin_action_links($links)
{
    // Add a "Settings" link.
    $settings_link = '<a href="admin.php?page=crm-integration-freshworks-any-form&tab=setup">' . esc_html__('Settings', 'crm-integration-freshworks-any-form') . '</a>';
    array_unshift($links, $settings_link); // Add the settings link at the beginning of the links array.
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'integrazo_fwcrm_form_plugin_action_links');
