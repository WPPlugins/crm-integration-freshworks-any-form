<?php
// Exit if accessed directly to ensure security.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register the plugin menu page in the WordPress admin.
 */
add_action('admin_menu', 'integrazo_fwcrm_form_register_menu_page');
function integrazo_fwcrm_form_register_menu_page()
{
    add_menu_page(
        __('Freshsales CRM Integration', 'crm-integration-freshworks-any-form'),  // Page title
        __('Freshsales', 'crm-integration-freshworks-any-form'),  // Menu title
        'manage_options',                               // Capability required to access this menu
        'crm-integration-freshworks-any-form',                                // Menu slug
        'integrazo_fwcrm_form_generate_page_content',         // Function to display page content
        'dashicons-admin-generic',                      // Icon for the menu
        75                                              // Position of the menu item
    );
}

/**
 * Enqueue plugin scripts and styles on the plugin's admin page.
 */
add_action('admin_enqueue_scripts', 'integrazo_fwcrm_form_enqueue_scripts');
function integrazo_fwcrm_form_enqueue_scripts($hook)
{
    // Only load scripts and styles on the plugin's specific admin page.
    if ($hook !== 'toplevel_page_crm-integration-freshworks-any-form') {
        return;
    }

    // Enqueue jQuery as a dependency.
    wp_enqueue_script('jquery');

    // Define assets for CSS and JS with busting versioning.
    $assets = [
        'css' => ['home', 'auth', 'setup-fm', 'premium', 'settings', 'help', 'banner', 'error-log', 'options','other-plugins'],
        'js' => ['home', 'common', 'setup-fm', 'help', 'error-log', 'review', 'options']
    ];

    foreach ($assets as $type => $files) {
        foreach ($files as $file) {
            $handle = "integrazo_fwcrm_form-{$file}-{$type}";
            $path = INTEGRAZO_FWCRM_FORM_PLUGIN_URL . "assets/{$type}/{$file}.{$type}";

            // Check if the file exists to avoid enqueueing non-existent assets.
            $file_path = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . "assets/{$type}/{$file}.{$type}";
            if (!file_exists($file_path)) {
                continue;
            }

            $ver = filemtime($file_path); // Use file modification time as version.

            if ($type === 'css') {
                wp_enqueue_style($handle, $path, [], $ver);
            } else {
                wp_enqueue_script($handle, $path, ['jquery'], $ver, true);
            }
        }
    }

    // Localize JavaScript variables for `setup-fm.js`.
    wp_localize_script('integrazo_fwcrm_form-setup-fm-js', 'integrazo_fwcrm_form_field_mapping', [
        'ajax_url' => admin_url('admin-ajax.php'), // WordPress AJAX URL
        'field_mapping_nonce' => wp_create_nonce('field_mapping_nonce') // Nonce for security
    ]);

    // Localize JavaScript variables for `error-log.js`.
    wp_localize_script('integrazo_fwcrm_form-error-log-js', 'integrazo_fwcrm_form_error_log', [
        'ajax_url' => admin_url('admin-ajax.php'), // WordPress AJAX URL
        'error_log_nonce' => wp_create_nonce('integrazo_fwcrm_form_error_log_nonce') // Nonce for security
    ]);
}


/**
 * Enqueue deactivation feedback popup assets on the plugins page only.
 */
add_action('admin_enqueue_scripts', 'integrazo_fwcrm_form_enqueue_deactivate_scripts');
function integrazo_fwcrm_form_enqueue_deactivate_scripts($hook)
{
    if ($hook !== 'plugins.php') {
        return;
    }

    $css_file = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'assets/css/deactivate-popup.css';
    $js_file  = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'assets/js/deactivate-popup.js';

    if (file_exists($css_file)) {
        wp_enqueue_style(
            'integrazo-fwcrm-form-deactivate-popup-css',
            INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/css/deactivate-popup.css',
            [],
            filemtime($css_file)
        );
    }

    if (file_exists($js_file)) {
        wp_enqueue_script(
            'integrazo-fwcrm-form-deactivate-popup-js',
            INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/js/deactivate-popup.js',
            [],
            filemtime($js_file),
            true
        );
        wp_localize_script('integrazo-fwcrm-form-deactivate-popup-js', 'integrazo_fwcrm_form_deactivate', [
            'plugin_basename' => plugin_basename(INTEGRAZO_FWCRM_FORM_PLUGIN_FILE),
        ]);
    }
}

/**
 * Callback function to display the content of the plugin's main page.
 */
function integrazo_fwcrm_form_generate_page_content()
{
    $plugin_slug = 'crm-integration-freshworks-any-form';
    // Initialize account table and retrieve the total account count
    $integrazo_fwcrm_form_accountDBInstance = new integrazo_fwcrm_form_Account_Table();
    $integrazo_fwcrm_form_formGroupIDInstance = new integrazo_fwcrm_form_FormGroupID();
    $integrazo_fwcrm_form_fieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();
    $session = integrazo_fwcrm_form_is_valid_key();

    integrazo_fwcrm_form_license_expiry_notice();
    $tab_links = [
        'accounts' => __('Accounts', 'crm-integration-freshworks-any-form'),
        'setup'    => __('Setup', 'crm-integration-freshworks-any-form'),
        'errorlog' => __('Logs', 'crm-integration-freshworks-any-form'),
        'settings' => __('Settings', 'crm-integration-freshworks-any-form'),
    ];

    if (!$session) {
        $tab_links['premium'] = __('Go Premium', 'crm-integration-freshworks-any-form');
        $integrazo_fwcrm_form_fieldMappingDBInstance->block_field_mapping();
    }

    $allowed_tabs = [ 'accounts', 'setup', 'errorlog', 'settings', 'premium' ];
    $raw_tab      = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'accounts'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $current_tab  = in_array($raw_tab, $allowed_tabs, true) ? $raw_tab : 'accounts';
    $tab_file = plugin_dir_path(__FILE__) . "{$current_tab}-tab.php";

    ?>

    <div class="wrap">
        <div class="integrazo_fwcrm_form-plugin-header">
           
            <div class="integrazo-fwcrm-help-wrap">
                <button class="integrazo-fwcrm-help-btn" id="integrazo-fwcrm-help-btn"
                    aria-expanded="false" aria-haspopup="true">
                    <span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
                    <span class="integrazo-fwcrm-help-btn-label"><?php esc_html_e('Help', 'crm-integration-freshworks-any-form'); ?></span>
                </button>
                <div class="integrazo-fwcrm-help-dropdown" id="integrazo-fwcrm-help-dropdown" role="menu" hidden>
                    <a class="integrazo-fwcrm-help-item"
                        href="<?php echo esc_url('mailto:support@integrazo.com'); ?>"
                        role="menuitem">
                        <span class="dashicons dashicons-email integrazo-fwcrm-help-item-icon" aria-hidden="true"></span>
                        <span class="integrazo-fwcrm-help-item-text">
                            <span class="integrazo-fwcrm-help-item-title"><?php esc_html_e('Email support', 'crm-integration-freshworks-any-form'); ?></span>
                            <span class="integrazo-fwcrm-help-item-sub"><?php esc_html_e('support@integrazo.com', 'crm-integration-freshworks-any-form'); ?></span>
                        </span>
                        <button class="integrazo-fwcrm-help-copy-btn"
                            type="button"
                            data-copy="<?php echo esc_attr('support@integrazo.com'); ?>"
                            aria-label="<?php esc_attr_e('Copy email address', 'crm-integration-freshworks-any-form'); ?>"
                            title="<?php esc_attr_e('Copy', 'crm-integration-freshworks-any-form'); ?>">
                            <svg class="integrazo-fwcrm-copy-icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                            </svg>
                            <svg class="integrazo-fwcrm-check-icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                        </button>
                    </a>
                    <a class="integrazo-fwcrm-help-item"
                        href="<?php echo esc_url('https://integrazo.com/pages/contact'); ?>"
                        target="_blank" rel="noopener noreferrer"
                        role="menuitem">
                        <span class="dashicons dashicons-format-chat integrazo-fwcrm-help-item-icon" aria-hidden="true"></span>
                        <span class="integrazo-fwcrm-help-item-text">
                            <span class="integrazo-fwcrm-help-item-title"><?php esc_html_e('Contact support', 'crm-integration-freshworks-any-form'); ?></span>
                            <span class="integrazo-fwcrm-help-item-sub"><?php esc_html_e('Submit a support request', 'crm-integration-freshworks-any-form'); ?></span>
                        </span>
                    </a>
                    <a class="integrazo-fwcrm-help-item"
                        href="<?php echo esc_url('https://integrazo.com/pages/request-feature'); ?>"
                        target="_blank" rel="noopener noreferrer"
                        role="menuitem">
                        <span class="dashicons dashicons-lightbulb integrazo-fwcrm-help-item-icon" aria-hidden="true"></span>
                        <span class="integrazo-fwcrm-help-item-text">
                            <span class="integrazo-fwcrm-help-item-title"><?php esc_html_e('Request a feature', 'crm-integration-freshworks-any-form'); ?></span>
                            <span class="integrazo-fwcrm-help-item-sub"><?php esc_html_e('Suggest an idea or improvement', 'crm-integration-freshworks-any-form'); ?></span>
                        </span>
                    </a>
                    <div class="integrazo-fwcrm-help-version">
                        <?php printf(
                            /* translators: %s: plugin version number */
                            esc_html__('Version %s', 'crm-integration-freshworks-any-form'),
                            esc_html(INTEGRAZO_FWCRM_FORM_VERSION)
                        ); ?>
                    </div>
                </div>
            </div>
             <div class="integrazo_fwcrm_form-logo-container">
            </div>
            <p><span class="integrazo_fwcrm_form-main-message">Freshsales CRM Integration</span></p>
        </div>

        <div id="integrazo_fwcrm_form-plugin-tabs">

            <?php foreach ($tab_links as $tab => $label) : ?>
                <a id="integrazo_fwcrm_form-tab-<?php echo esc_attr($tab); ?>"
                    href="?page=<?php echo esc_attr($plugin_slug); ?>&tab=<?php echo esc_attr($tab); ?>"
                    class="integrazo_fwcrm_form-tab">
                    <div><?php echo esc_html($label); ?></div>
                </a>
            <?php endforeach; ?>
        </div>
        <!-- <button style="position: absolute;right: 35px;">Help Doc</button> -->
        <!-- <div class="alignleft actions" style="position: absolute;right: 50px;">
            <a href="javascript:void(0);" class="button">
                <?php esc_html_e('Help Doc', 'crm-integration-freshworks-any-form'); ?>
            </a>
        </div> -->
        <div id="integrazo_fwcrm_form-tab-content">
            <?php
            if (file_exists($tab_file)) {
                include $tab_file;
            } else {
                echo '<p>' . esc_html__('Tab content not found.', 'crm-integration-freshworks-any-form') . '</p>';
            }
    ?>
        </div>



    </div>
<?php
}
?>