<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Renders a custom dropdown (button + popover list) instead of a native <select>: wp-admin's own `select` styling
 * wins over a plain <select> by specificity. Shared by the Setup, Logs and Connections lists for their
 * filter / sort / rows-per-page controls. The value shown lives in `data-value` and is read by integrazo_fwcrm_form-dropdown.js.
 *
 * @param string               $id       Element id.
 * @param array<string,string> $options  value => label.
 * @param string               $selected Selected value.
 * @param string               $align    'down' (default) or 'up' (the panel opens upward).
 */
function integrazo_fwcrm_form_render_filter_dropdown($id, $options, $selected, $align = 'down')
{
    $selected_label = isset($options[$selected]) ? $options[$selected] : reset($options); // numeric ids are array keys: compared as text below
    $panel_class    = 'integrazo_fwcrm_form-dropdown-panel' . ($align === 'up' ? ' integrazo_fwcrm_form-dropdown-panel-up' : '');
    $dropdown_class = 'integrazo_fwcrm_form-dropdown' . ($align === 'up' ? ' integrazo_fwcrm_form-dropdown-small' : '');
    ?>
    <div class="<?php echo esc_attr($dropdown_class); ?>" id="<?php echo esc_attr($id); ?>" data-value="<?php echo esc_attr($selected); ?>">
        <button type="button" class="integrazo_fwcrm_form-dropdown-btn" aria-haspopup="listbox" aria-expanded="false">
            <span class="integrazo_fwcrm_form-dropdown-btn-label"><?php echo esc_html($selected_label); ?></span>
            <span class="integrazo_fwcrm_form-dropdown-chevron" aria-hidden="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"></path></svg>
            </span>
        </button>
        <div class="<?php echo esc_attr($panel_class); ?>" role="listbox" hidden>
            <?php foreach ($options as $value => $label) : ?>
                <button type="button" class="integrazo_fwcrm_form-dropdown-option<?php echo (string) $value === (string) $selected ? ' is-selected' : ''; ?>" data-value="<?php echo esc_attr($value); ?>" data-label="<?php echo esc_attr($label); ?>" role="option" aria-selected="<?php echo (string) $value === (string) $selected ? 'true' : 'false'; ?>">
                    <span><?php echo esc_html($label); ?></span>
                    <span class="integrazo_fwcrm_form-dropdown-check" aria-hidden="true">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg>
                    </span>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

/**
 * The form plugin of an integration, for the Setup list: its name, a short slug for filtering and its logo
 * (shipped in assets/img/plugin/; a text badge is used for a plugin without one).
 *
 * @param int|string $form_group_id Form plugin id (integrazo_fwcrm_form_IdMapping).
 * @return array{type:string,slug:string,abbr:string,icon_url:string}
 */
function integrazo_fwcrm_form_form_badge($form_group_id)
{
    $form_type = (new integrazo_fwcrm_form_IdMapping())->get_plugin_name_by_id($form_group_id);

    $badges = [
        'Contact Form 7'   => ['cf7', 'CF7', 'contact_form_7.png'],
        'WP Forms'         => ['wpforms', 'WPF', 'wp_form.png'],
        'Formidable Forms' => ['formidable', 'FF', 'formidable_form.png'],
        'Gravity Forms'    => ['gravity', 'GF', 'gravity_form.png'],
        'Elementor Form'   => ['elementor', 'EL', 'elementor_form.png'],
    ];

    if (isset($badges[$form_type])) {
        list($slug, $abbr, $icon_file) = $badges[$form_type];
        $icon_path = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'assets/img/plugin/' . $icon_file;
        $icon_url  = file_exists($icon_path) ? INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/img/plugin/' . $icon_file : '';
    } else {
        $slug     = 'other';
        $abbr     = strtoupper(substr((string) $form_type, 0, 2));
        $icon_url = '';
    }

    return ['type' => (string) $form_type, 'slug' => $slug, 'abbr' => $abbr, 'icon_url' => $icon_url];
}

/**
 * Display name of a Freshsales module (the integration's module_name column holds the API name).
 *
 * @param string $module_name API name of the module: contacts or sales_accounts.
 * @return string
 */
function integrazo_fwcrm_form_module_label($module_name)
{
    $labels = [
        'contacts'       => __('Contacts', 'crm-integration-freshworks-any-form'),
        'sales_accounts' => __('Accounts', 'crm-integration-freshworks-any-form'),
    ];
    $key = (string) $module_name;
    return isset($labels[$key]) ? $labels[$key] : $key;
}
/**
 * The page title block every tab starts with (accent bar, title, subtitle) and, on the right, optional action buttons.
 *
 * @param string $title        Already translated title.
 * @param string $subtitle     Already translated subtitle.
 * @param string $actions_html Trusted HTML for the right-hand side (buttons built with esc_* by the caller).
 */
function integrazo_fwcrm_form_render_page_heading($title, $subtitle, $actions_html = '')
{
    ?>
    <div class="integrazo_fwcrm_form-setup-title-row">
        <div>
            <div class="integrazo_fwcrm_form-page-heading-row">
                <span class="integrazo_fwcrm_form-page-heading-bar" aria-hidden="true"></span>
                <h1 class="integrazo_fwcrm_form-page-title"><?php echo esc_html($title); ?></h1>
            </div>
            <p class="integrazo_fwcrm_form-page-subtitle"><?php echo esc_html($subtitle); ?></p>
        </div>
        <?php echo $actions_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by the caller with esc_*() functions. ?>
    </div>
    <?php
}
