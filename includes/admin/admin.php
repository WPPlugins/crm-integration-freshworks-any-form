<?php
// Exit if accessed directly to ensure security.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The tabs the plugin page can show. 'accounts' is not in the navigation any more (its content lives under
 * Settings -> Connections) but stays here so an old ?tab=accounts address still resolves.
 *
 * @return string[]
 */
function integrazo_fwcrm_form_allowed_tabs()
{
    return ['accounts', 'setup', 'errorlog', 'settings', 'premium'];
}

/**
 * Old addresses keep working:
 *  - ?tab=accounts (with any extra arguments, e.g. an edit link) -> Settings -> Connections
 * Runs late so the connection-delete and OAuth-callback handlers (which also key off this page's arguments) process
 * and exit first.
 */
add_action('admin_init', 'integrazo_fwcrm_form_redirect_old_tabs', 20);
function integrazo_fwcrm_form_redirect_old_tabs()
{
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- only decides where to send the browser; nothing is saved.
    if (!isset($_GET['page']) || $_GET['page'] !== 'crm-integration-freshworks-any-form') {
        return;
    }
    if (!current_user_can('manage_options')) {
        return;
    }
    $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '';
    // phpcs:enable

    if ('accounts' === $tab) {
        $menu = 'connections';
    } else {
        return;
    }

    wp_safe_redirect(add_query_arg(['tab' => 'settings', 'menu' => $menu], remove_query_arg(['tab', 'menu'])));
    exit;
}

/**
 * This page's shell reads as a self-contained app, so other plugins' admin notices (update nags, upsells...) look out
 * of place here. On this plugin's page only, drop any notice that is not one of ours; every other admin page is
 * unaffected.
 */
add_action('current_screen', 'integrazo_fwcrm_form_hide_foreign_admin_notices');
function integrazo_fwcrm_form_hide_foreign_admin_notices($screen)
{
    if (!$screen || $screen->id !== 'toplevel_page_crm-integration-freshworks-any-form') {
        return;
    }

    add_action('admin_notices', 'integrazo_fwcrm_form_remove_foreign_admin_notices', -9999);
    add_action('all_admin_notices', 'integrazo_fwcrm_form_remove_foreign_admin_notices', -9999);
}

function integrazo_fwcrm_form_remove_foreign_admin_notices()
{
    global $wp_filter;

    foreach (['admin_notices', 'all_admin_notices'] as $hook) {
        if (empty($wp_filter[$hook]) || empty($wp_filter[$hook]->callbacks)) {
            continue;
        }

        foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $callback) {
                if (!integrazo_fwcrm_form_is_own_notice_callback($callback['function'])) {
                    remove_action($hook, $callback['function'], $priority);
                }
            }
        }
    }
}

/**
 * Identifies this plugin's own notice callbacks by name/class prefix, so integrazo_fwcrm_form_remove_foreign_admin_notices() can
 * keep them and drop everything else.
 */
function integrazo_fwcrm_form_is_own_notice_callback($function)
{
    if (is_string($function)) {
        return stripos($function, 'integrazo_fwcrm_form_') === 0 || stripos($function, 'INTEGRAZO_FWCRM_FORM_') === 0;
    }

    if (is_array($function) && isset($function[0]) && is_object($function[0])) {
        return stripos(get_class($function[0]), 'IAFWZCAI') === 0;
    }

    // Anonymous closures cannot be identified by name; this plugin does not register any of its own that way.
    return false;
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

    // Shell tokens, page wrapper and the global alert / confirm styles. Enqueued first so the other styles can rely on
    // its CSS variables.
    $shell_css_path = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'assets/css/integrazo_fwcrm_form-shell.css';
    if (file_exists($shell_css_path)) {
        wp_enqueue_style('integrazo_fwcrm_form-shell-css', INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/css/integrazo_fwcrm_form-shell.css', [], filemtime($shell_css_path));
    }

    // The view registry (bind-once handlers and per-view inits): every script that belongs to a view loads after it.
    $views_js_path = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'assets/js/integrazo_fwcrm_form-views.js';
    if (file_exists($views_js_path)) {
        wp_enqueue_script('integrazo_fwcrm_form-views-js', INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/js/integrazo_fwcrm_form-views.js', [], filemtime($views_js_path), true);
    }

    // Shell components: toast alerts, confirm dialog and custom dropdown (all strings via wp.i18n).
    foreach (['alerts', 'confirm', 'dropdown'] as $shell_script) {
        $shell_js_path = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . "assets/js/integrazo_fwcrm_form-{$shell_script}.js";
        if (file_exists($shell_js_path)) {
            wp_enqueue_script("integrazo_fwcrm_form-{$shell_script}-js", INTEGRAZO_FWCRM_FORM_PLUGIN_URL . "assets/js/integrazo_fwcrm_form-{$shell_script}.js", ['jquery', 'wp-i18n'], filemtime($shell_js_path), true);
            wp_set_script_translations("integrazo_fwcrm_form-{$shell_script}-js", 'crm-integration-freshworks-any-form');
        }
    }

    // The redesigned screens: Setup list, Logs, Settings and Go Premium. Each has its own style sheet (they build on the
    // shell tokens and on the Setup list styles) and script (alerts, confirm dialog and dropdown load first).
    $screen_deps = ['integrazo_fwcrm_form-views-js', 'integrazo_fwcrm_form-alerts-js', 'integrazo_fwcrm_form-confirm-js', 'integrazo_fwcrm_form-dropdown-js', 'wp-i18n'];
    $screens = [
        'setup'    => ['css' => 'integrazo_fwcrm_form-setup',    'css_deps' => ['integrazo_fwcrm_form-shell-css'], 'js' => 'integrazo_fwcrm_form-setup'],
        'settings' => ['css' => 'integrazo_fwcrm_form-settings', 'css_deps' => ['integrazo_fwcrm_form-setup-css'], 'js' => 'integrazo_fwcrm_form-settings'],
        'logs'     => ['css' => 'integrazo_fwcrm_form-logs',     'css_deps' => ['integrazo_fwcrm_form-setup-css'], 'js' => 'integrazo_fwcrm_form-logs'],
        'premium'  => ['css' => 'premium',            'css_deps' => ['integrazo_fwcrm_form-shell-css'], 'js' => 'integrazo_fwcrm_form-premium'],
    ];
    foreach ($screens as $screen => $files) {
        $css_path = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . "assets/css/{$files['css']}.css";
        if (file_exists($css_path)) {
            wp_enqueue_style("integrazo_fwcrm_form-{$screen}-css", INTEGRAZO_FWCRM_FORM_PLUGIN_URL . "assets/css/{$files['css']}.css", $files['css_deps'], filemtime($css_path));
        }
        $js_path = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . "assets/js/{$files['js']}.js";
        if (file_exists($js_path)) {
            wp_enqueue_script("integrazo_fwcrm_form-{$screen}-js", INTEGRAZO_FWCRM_FORM_PLUGIN_URL . "assets/js/{$files['js']}.js", $screen_deps, filemtime($js_path), true);
            wp_set_script_translations("integrazo_fwcrm_form-{$screen}-js", 'crm-integration-freshworks-any-form');
        }
    }

    // Define assets for CSS and JS with busting versioning (the older screens' own styles and scripts: the wizard,
    // field mapping and the log details popup).
    $assets = [
        'css' => ['home', 'auth', 'help', 'error-log'],
        'js' => ['home', 'help', 'error-log', 'reconnect']
    ];
    // The Add / Edit wizard (the full-page one).
    $assets['css'] = array_merge($assets['css'], ['setup-filter', 'setup-fm', 'integrazo_fwcrm_form-wizard']);
    $assets['js']  = array_merge($assets['js'], ['integrazo_fwcrm_form-select-skin', 'setup-filter', 'setup-fm', 'integrazo_fwcrm_form-wizard', 'integrazo_fwcrm_form-wizard-extra', 'integrazo_fwcrm_form-testrun', 'integrazo_fwcrm_form-wizard-conn']);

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
                wp_enqueue_style($handle, $path, ['integrazo_fwcrm_form-shell-css'], $ver);
            } else {
                // error-log.js (the log details popup) uses wp.i18n like the new screens.
                $i18n_files = ['error-log', 'integrazo_fwcrm_form-select-skin', 'setup-filter', 'setup-fm', 'integrazo_fwcrm_form-wizard', 'integrazo_fwcrm_form-wizard-extra', 'integrazo_fwcrm_form-testrun', 'integrazo_fwcrm_form-wizard-conn'];
                $deps       = in_array($file, $i18n_files, true) ? ['jquery', 'wp-i18n', 'integrazo_fwcrm_form-alerts-js'] : ['jquery'];
                // The scripts of the views register with the view registry, so it has to be there first.
                $deps[] = 'integrazo_fwcrm_form-views-js';
                wp_enqueue_script($handle, $path, $deps, $ver, true);
            }
        }
    }
    foreach (['error-log', 'integrazo_fwcrm_form-select-skin', 'setup-filter', 'setup-fm', 'integrazo_fwcrm_form-wizard', 'integrazo_fwcrm_form-wizard-extra', 'integrazo_fwcrm_form-testrun', 'integrazo_fwcrm_form-wizard-conn'] as $i18n_file) {
        wp_set_script_translations("integrazo_fwcrm_form-{$i18n_file}-js", 'crm-integration-freshworks-any-form');
    }

    // Localize JavaScript variables for `setup-fm.js`.
    wp_localize_script('integrazo_fwcrm_form-setup-fm-js', 'integrazo_fwcrm_form_field_mapping', [
        'ajax_url' => admin_url('admin-ajax.php'), // WordPress AJAX URL
        'field_mapping_nonce' => wp_create_nonce('field_mapping_nonce') // Nonce for security
    ]);

    // What the new wizard needs to know: whether the licence is valid (premium fields are locked without it) and where
    // the Go Premium tab is.
    wp_localize_script('integrazo_fwcrm_form-integrazo_fwcrm_form-wizard-js', 'integrazo_fwcrm_form_wizard', [
        'is_pro'      => (bool) integrazo_fwcrm_form_is_valid_key(),
        'premium_url' => admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=premium'),
    ]);

    // Localize JavaScript variables for `error-log.js`.
    wp_localize_script('integrazo_fwcrm_form-error-log-js', 'integrazo_fwcrm_form_error_log', [
        'ajax_url' => admin_url('admin-ajax.php'), // WordPress AJAX URL
        'error_log_nonce' => wp_create_nonce('integrazo_fwcrm_form_error_log_nonce'), // Nonce for security
        'premium_url' => admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=premium'),
        'upgrade_url' => INTEGRAZO_FWCRM_FORM_PRODUCT_URL // the Resync "Pro feature" popup
    ]);

    // Localize JavaScript variables for `reconnect.js`.
    wp_localize_script('integrazo_fwcrm_form-reconnect-js', 'integrazo_fwcrm_form_reconnect', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('integrazo_fwcrm_form_reconnect_nonce')
    ]);

    // The router (tabs, sub-tabs, Add / Edit / Back and Save without a page load) and its in-memory view cache.
    // Switch it off with: add_filter('integrazo_fwcrm_form_enable_spa_router', '__return_false'); - then none of this is loaded and
    // every link is an ordinary page load, exactly as before.
    integrazo_fwcrm_form_enqueue_router();
}

/**
 * Whether the single-page router is on (filter `integrazo_fwcrm_form_enable_spa_router`, default on).
 *
 * @return bool
 */
function integrazo_fwcrm_form_router_enabled()
{
    return (bool) apply_filters('integrazo_fwcrm_form_enable_spa_router', true);
}

/**
 * Enqueue the view cache and the router, and hand the router what it needs. Only on the plugin's page, only when the
 * filter allows it.
 */
function integrazo_fwcrm_form_enqueue_router()
{
    $router_js_path = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'assets/js/integrazo_fwcrm_form-router.js';
    $state_js_path  = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'assets/js/integrazo_fwcrm_form-state.js';
    if (!integrazo_fwcrm_form_router_enabled() || !file_exists($router_js_path) || !file_exists($state_js_path)) {
        return;
    }

    wp_enqueue_script('integrazo_fwcrm_form-state-js', INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/js/integrazo_fwcrm_form-state.js', [], filemtime($state_js_path), true);
    // Loads after every script of the views, so the helpers they look for (wizard dirty check, Settings sub-tabs) exist.
    $router_deps = ['integrazo_fwcrm_form-views-js', 'integrazo_fwcrm_form-state-js', 'integrazo_fwcrm_form-alerts-js', 'integrazo_fwcrm_form-confirm-js', 'wp-i18n'];
    foreach (['integrazo_fwcrm_form-setup-js', 'integrazo_fwcrm_form-logs-js', 'integrazo_fwcrm_form-settings-js', 'integrazo_fwcrm_form-premium-js', 'integrazo_fwcrm_form-integrazo_fwcrm_form-wizard-js', 'integrazo_fwcrm_form-integrazo_fwcrm_form-wizard-extra-js', 'integrazo_fwcrm_form-setup-filter-js', 'integrazo_fwcrm_form-setup-fm-js'] as $view_script) {
        if (wp_script_is($view_script, 'enqueued')) {
            $router_deps[] = $view_script;
        }
    }
    wp_enqueue_script('integrazo_fwcrm_form-router-js', INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/js/integrazo_fwcrm_form-router.js', $router_deps, filemtime($router_js_path), true);
    wp_set_script_translations('integrazo_fwcrm_form-router-js', 'crm-integration-freshworks-any-form');
    wp_localize_script('integrazo_fwcrm_form-router-js', 'integrazo_fwcrm_form_router', [
        'ajax_url'      => admin_url('admin-ajax.php'),
        'admin_url'     => admin_url('admin.php'),
        'page'          => 'crm-integration-freshworks-any-form',
        'views'         => array_keys(integrazo_fwcrm_form_view_templates()),
        'nonce'         => wp_create_nonce('integrazo_fwcrm_form_view'),
        'action_nonces' => integrazo_fwcrm_form_action_nonces(),
        'session'       => (bool) integrazo_fwcrm_form_is_valid_key(),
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
            'integrazo_fwcrm_form-deactivate-popup-css',
            INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/css/deactivate-popup.css',
            [],
            filemtime($css_file)
        );
    }

    if (file_exists($js_file)) {
        wp_enqueue_script(
            'integrazo_fwcrm_form-deactivate-popup-js',
            INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/js/deactivate-popup.js',
            ['wp-i18n'],
            filemtime($js_file),
            true
        );
        wp_set_script_translations('integrazo_fwcrm_form-deactivate-popup-js', 'crm-integration-freshworks-any-form');
        wp_localize_script('integrazo_fwcrm_form-deactivate-popup-js', 'integrazo_fwcrm_form_deactivate', [
            'plugin_basename' => plugin_basename(INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'crm-integration-freshworks-any-form.php'),
        ]);
    }
}


/**
 * Small inline SVG shown before each top-nav tab label.
 */
function integrazo_fwcrm_form_tab_icon($tab)
{
    $paths = [
        // sliders
        'setup'    => '<path d="M21 4h-7"/><path d="M10 4H3"/><path d="M21 12h-9"/><path d="M8 12H3"/><path d="M21 20h-5"/><path d="M12 20H3"/><path d="M14 2v4"/><path d="M8 10v4"/><path d="M16 18v4"/>',
        // file with lines
        'errorlog' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/>',
        // gear
        'settings' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        // crown
        'premium'  => '<path d="m2 4 3 12h14l3-12-6 7-4-7-4 7-6-7z"/><path d="M5 20h14"/>',
    ];
    if (!isset($paths[$tab])) {
        return '';
    }
    return '<svg class="integrazo_fwcrm_form-tab-icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $paths[$tab] . '</svg>';
}

/**
 * Callback function to display the content of the plugin's main page.
 */
function integrazo_fwcrm_form_generate_page_content()
{
    $plugin_slug = 'crm-integration-freshworks-any-form';
    // Initialize account table and retrieve the total account count
    $integrazo_fwcrm_form_accountDBInstance  = new integrazo_fwcrm_form_Account_Table();
    $integrazo_fwcrm_form_FormGroupIDInstance = new integrazo_fwcrm_form_FormGroupID();
    $integrazo_fwcrm_form_FieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();
    integrazo_fwcrm_form_License_Check::maybe_run('admin'); // independent licence re-check, only when it is due
    $session = integrazo_fwcrm_form_is_valid_key();
    // 'accounts' is intentionally left out of the visible nav (its content belongs under Settings -> Connections) but
    // stays allowed so an old ?tab=accounts address keeps resolving.
    $tab_links = [
        'setup'    => __('Setup', 'crm-integration-freshworks-any-form'),
        'errorlog' => __('Logs', 'crm-integration-freshworks-any-form'),
        'settings' => __('Settings', 'crm-integration-freshworks-any-form'),
    ];
    if (!$session) {
        $tab_links['premium'] = __('Go Premium', 'crm-integration-freshworks-any-form');
        $integrazo_fwcrm_form_FieldMappingDBInstance->block_field_mapping();
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $raw_tab     = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'setup';
    $current_tab = in_array($raw_tab, integrazo_fwcrm_form_allowed_tabs(), true) ? $raw_tab : 'setup';
    $tab_file    = plugin_dir_path(__FILE__) . "{$current_tab}-tab.php";
    ?>

    <div class="wrap integrazo_fwcrm_form-app">
        <div class="integrazo_fwcrm_form-shell-header">
            <div id="integrazo_fwcrm_form-plugin-tabs" class="integrazo_fwcrm_form-shell-tabs">
                <img class="integrazo_fwcrm_form-shell-logo" src="<?php echo esc_url(add_query_arg('ver', INTEGRAZO_FWCRM_FORM_VERSION, INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/img/logo.png')); ?>" alt="<?php esc_attr_e('Integrazo', 'crm-integration-freshworks-any-form'); ?>" width="30" height="30">
                <?php foreach ($tab_links as $tab => $label) : ?>
                    <a id="integrazo_fwcrm_form-tab-<?php echo esc_attr($tab); ?>"
                        href="?page=<?php echo esc_attr($plugin_slug); ?>&tab=<?php echo esc_attr($tab); ?><?php echo $tab === 'settings' ? '&menu=connections' : ''; ?>"
                        class="integrazo_fwcrm_form-tab">
                        <?php echo integrazo_fwcrm_form_tab_icon($tab); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG ?>
                        <span><?php echo esc_html($label); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="integrazo_fwcrm_form-shell-header-right">
                <div class="integrazo_fwcrm_form-help-wrap">
                    <button class="integrazo_fwcrm_form-help-btn" id="integrazo_fwcrm_form-help-btn" type="button"
                        aria-label="<?php esc_attr_e('Help', 'crm-integration-freshworks-any-form'); ?>"
                        aria-expanded="false" aria-haspopup="true">
                        <svg class="integrazo_fwcrm_form-help-btn-icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"/>
                            <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
                            <circle cx="12" cy="17" r=".5" fill="currentColor"/>
                        </svg>
                        <span class="integrazo_fwcrm_form-help-btn-label"><?php esc_html_e('Help', 'crm-integration-freshworks-any-form'); ?></span>
                    </button>
                    <div class="integrazo_fwcrm_form-help-dropdown" id="integrazo_fwcrm_form-help-dropdown" role="menu" hidden>
                        <a class="integrazo_fwcrm_form-help-item"
                            href="<?php echo esc_url('mailto:support@integrazo.com'); ?>"
                            role="menuitem">
                            <span class="dashicons dashicons-email integrazo_fwcrm_form-help-item-icon" aria-hidden="true"></span>
                            <span class="integrazo_fwcrm_form-help-item-text">
                                <span class="integrazo_fwcrm_form-help-item-title"><?php esc_html_e('Email support', 'crm-integration-freshworks-any-form'); ?></span>
                                <span class="integrazo_fwcrm_form-help-item-sub"><?php esc_html_e('support@integrazo.com', 'crm-integration-freshworks-any-form'); ?></span>
                            </span>
                            <button class="integrazo_fwcrm_form-help-copy-btn"
                                type="button"
                                data-copy="<?php echo esc_attr('support@integrazo.com'); ?>"
                                aria-label="<?php esc_attr_e('Copy email address', 'crm-integration-freshworks-any-form'); ?>"
                                title="<?php esc_attr_e('Copy', 'crm-integration-freshworks-any-form'); ?>">
                                <svg class="integrazo_fwcrm_form-copy-icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                </svg>
                                <svg class="integrazo_fwcrm_form-check-icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="20 6 9 17 4 12"></polyline>
                                </svg>
                            </button>
                        </a>
                        <a class="integrazo_fwcrm_form-help-item"
                            href="<?php echo esc_url('https://integrazo.com/pages/contact'); ?>"
                            target="_blank" rel="noopener noreferrer"
                            role="menuitem">
                            <span class="dashicons dashicons-format-chat integrazo_fwcrm_form-help-item-icon" aria-hidden="true"></span>
                            <span class="integrazo_fwcrm_form-help-item-text">
                                <span class="integrazo_fwcrm_form-help-item-title"><?php esc_html_e('Contact support', 'crm-integration-freshworks-any-form'); ?></span>
                                <span class="integrazo_fwcrm_form-help-item-sub"><?php esc_html_e('Submit a support request', 'crm-integration-freshworks-any-form'); ?></span>
                            </span>
                        </a>
                        <a class="integrazo_fwcrm_form-help-item"
                            href="<?php echo esc_url('https://integrazo.com/pages/contact'); ?>"
                            target="_blank" rel="noopener noreferrer"
                            role="menuitem">
                            <span class="dashicons dashicons-warning integrazo_fwcrm_form-help-item-icon" aria-hidden="true"></span>
                            <span class="integrazo_fwcrm_form-help-item-text">
                                <span class="integrazo_fwcrm_form-help-item-title"><?php esc_html_e('Report a bug', 'crm-integration-freshworks-any-form'); ?></span>
                                <span class="integrazo_fwcrm_form-help-item-sub"><?php esc_html_e('Tell us what went wrong', 'crm-integration-freshworks-any-form'); ?></span>
                            </span>
                        </a>
                        <a class="integrazo_fwcrm_form-help-item"
                            href="<?php echo esc_url('https://integrazo.com/pages/contact'); ?>"
                            target="_blank" rel="noopener noreferrer"
                            role="menuitem">
                            <span class="dashicons dashicons-video-alt3 integrazo_fwcrm_form-help-item-icon" aria-hidden="true"></span>
                            <span class="integrazo_fwcrm_form-help-item-text">
                                <span class="integrazo_fwcrm_form-help-item-title"><?php esc_html_e('Request a demo', 'crm-integration-freshworks-any-form'); ?></span>
                                <span class="integrazo_fwcrm_form-help-item-sub"><?php esc_html_e('Book a walkthrough with our team', 'crm-integration-freshworks-any-form'); ?></span>
                            </span>
                        </a>
                        <a class="integrazo_fwcrm_form-help-item"
                            href="<?php echo esc_url('https://integrazo.com/pages/request-feature'); ?>"
                            target="_blank" rel="noopener noreferrer"
                            role="menuitem">
                            <span class="dashicons dashicons-lightbulb integrazo_fwcrm_form-help-item-icon" aria-hidden="true"></span>
                            <span class="integrazo_fwcrm_form-help-item-text">
                                <span class="integrazo_fwcrm_form-help-item-title"><?php esc_html_e('Request a feature', 'crm-integration-freshworks-any-form'); ?></span>
                                <span class="integrazo_fwcrm_form-help-item-sub"><?php esc_html_e('Suggest an idea or improvement', 'crm-integration-freshworks-any-form'); ?></span>
                            </span>
                        </a>
                        <div class="integrazo_fwcrm_form-help-version">
                            <?php printf(
                                /* translators: %s: plugin version number */
                                esc_html__('Version %s', 'crm-integration-freshworks-any-form'),
                                esc_html(INTEGRAZO_FWCRM_FORM_VERSION)
                            ); ?>
                        </div>
                    </div>
                </div>
                <span class="integrazo_fwcrm_form-shell-divider" aria-hidden="true"></span>
                <div class="integrazo_fwcrm_form-shell-brand">
                    <span class="integrazo_fwcrm_form-shell-brand-logo" aria-hidden="true"></span>
                    <span class="integrazo_fwcrm_form-shell-brand-text">
                        <span class="integrazo_fwcrm_form-shell-brand-name"><?php esc_html_e('Freshsales', 'crm-integration-freshworks-any-form'); ?></span>
                        <span class="integrazo_fwcrm_form-shell-brand-by"><?php esc_html_e('by Integrazo', 'crm-integration-freshworks-any-form'); ?></span>
                    </span>
                </div>
            </div>
        </div>

        <?php
        integrazo_fwcrm_form_license_expiry_notice(); // Own-style banners, pinned under the header on every tab.
        integrazo_fwcrm_form_license_removed_notice();
        integrazo_fwcrm_form_license_check_notice();
        integrazo_fwcrm_form_reconnect_notice();
        ?>

        <div class="integrazo_fwcrm_form-shell-body">
            <div id="integrazo_fwcrm_form-tab-content">
                <?php
                if (file_exists($tab_file)) {
                    integrazo_fwcrm_form_include_tab($tab_file, $integrazo_fwcrm_form_accountDBInstance, $integrazo_fwcrm_form_FormGroupIDInstance, $integrazo_fwcrm_form_FieldMappingDBInstance, $session);
                } else {
                    echo '<p>' . esc_html__('Tab content not found.', 'crm-integration-freshworks-any-form') . '</p>';
                }
                ?>
            </div>
        </div>

        <div id="integrazo_fwcrm_form-alerts-root" class="integrazo_fwcrm_form-alerts-stack" aria-live="polite"></div>

        <!-- Shared confirm dialog (replaces window.confirm(); see integrazo_fwcrm_form-confirm.js). -->
        <div id="integrazo_fwcrm_form-confirm-overlay" class="integrazo_fwcrm_form-confirm-overlay">
            <div class="integrazo_fwcrm_form-confirm-box" role="alertdialog" aria-modal="true" aria-labelledby="integrazo_fwcrm_form-confirm-title">
                <span class="integrazo_fwcrm_form-confirm-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path></svg>
                </span>
                <p class="integrazo_fwcrm_form-confirm-title" id="integrazo_fwcrm_form-confirm-title"></p>
                <p class="integrazo_fwcrm_form-confirm-body" id="integrazo_fwcrm_form-confirm-body"></p>
                <input type="text" class="integrazo_fwcrm_form-input integrazo_fwcrm_form-confirm-input" id="integrazo_fwcrm_form-confirm-input" hidden>
                <div class="integrazo_fwcrm_form-confirm-actions">
                    <button type="button" class="integrazo_fwcrm_form-btn-secondary" id="integrazo_fwcrm_form-confirm-cancel"><?php esc_html_e('Cancel', 'crm-integration-freshworks-any-form'); ?></button>
                    <button type="button" class="integrazo_fwcrm_form-btn-danger" id="integrazo_fwcrm_form-confirm-ok"><?php esc_html_e('Confirm', 'crm-integration-freshworks-any-form'); ?></button>
                </div>
            </div>
        </div>
    </div>
<?php
}
