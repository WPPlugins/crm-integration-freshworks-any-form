<?php
// Exit if accessed directly to ensure security.
if (!defined('ABSPATH')) {
    exit;
}

/*
 * Add / Edit integration: the full-page, three-step wizard (shared by setup-new.php and setup-existing.php).
 *
 * Expects: $integrazo_fwcrm_form_wizard_mode ('add' or 'edit'), $integrazo_fwcrm_form_integration_name, $integrazo_fwcrm_form_form_value,
 * $integrazo_fwcrm_form_account_id, $integrazo_fwcrm_form_module_name, $integrazo_fwcrm_form_record_action (edit only),
 * $integrazo_fwcrm_form_form_group_list, $integrazo_fwcrm_form_account_group_list and $session (licence valid).
 *
 * The ids and names are the ones the old screens used (setup-fm.js builds the save request from them):
 * #integrazo_fwcrm_form-setup-integrationName, -formName, -accountName, -moduleName, the radios named crm_action and the
 * rows of #integrazo_fwcrm_form-setup-fieldMapping-table.
 */
$integrazo_fwcrm_form_wizard_edit      = isset($integrazo_fwcrm_form_wizard_mode) && 'edit' === $integrazo_fwcrm_form_wizard_mode;
$integrazo_fwcrm_form_wizard_back_url  = admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=setup');
$integrazo_fwcrm_form_connections_url  = admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=connections');
$integrazo_fwcrm_form_sel_form         = isset($integrazo_fwcrm_form_form_value) ? (string) $integrazo_fwcrm_form_form_value : '';
$integrazo_fwcrm_form_sel_account      = isset($integrazo_fwcrm_form_account_id) ? (string) $integrazo_fwcrm_form_account_id : '';
$integrazo_fwcrm_form_sel_module       = isset($integrazo_fwcrm_form_module_name) ? (string) $integrazo_fwcrm_form_module_name : '';
$integrazo_fwcrm_form_accounts_for_ui  = is_array($integrazo_fwcrm_form_account_group_list) ? $integrazo_fwcrm_form_account_group_list : [];
// "Add or update" is a Pro action.
$integrazo_fwcrm_form_sel_action       = isset($integrazo_fwcrm_form_record_action) ? (string) $integrazo_fwcrm_form_record_action : 'add_ignore_existing';
$integrazo_fwcrm_form_action_locked    = empty($session);
$integrazo_fwcrm_form_modules          = [
    'contacts'       => __('Contacts', 'crm-integration-freshworks-any-form'),
    'sales_accounts' => __('Accounts', 'crm-integration-freshworks-any-form'),
];
?>
<!-- Add/Edit integration: full-page 3-step wizard. -->
<div id="integrazo_fwcrm_form-setup-popupOverlay" class="integrazo_fwcrm_form-setup-popup-overlay" data-mode="<?php echo $integrazo_fwcrm_form_wizard_edit ? 'edit' : 'add'; ?>">
    <div class="integrazo_fwcrm_form-setup-popup-content integrazo_fwcrm_form-wizard">

        <div class="integrazo_fwcrm_form-wizard-topbar">
            <button type="button" class="integrazo_fwcrm_form-wizard-back-link" id="integrazo_fwcrm_form-wizard-back-btn" data-back-url="<?php echo esc_url($integrazo_fwcrm_form_wizard_back_url); ?>">
                &larr; <?php esc_html_e('Back to Setup', 'crm-integration-freshworks-any-form'); ?>
            </button>
        </div>

        <div class="integrazo_fwcrm_form-wizard-card">
            <div class="integrazo_fwcrm_form-wizard-stepper" role="list">
                <div class="integrazo_fwcrm_form-wizard-step integrazo_fwcrm_form-wizard-step-active" role="listitem" data-wizard-step-indicator="1" aria-current="step" tabindex="0">
                    <span class="integrazo_fwcrm_form-wizard-step-num">1</span>
                    <span class="integrazo_fwcrm_form-wizard-step-text">
                        <span class="integrazo_fwcrm_form-wizard-step-eyebrow"><?php esc_html_e('Step 1', 'crm-integration-freshworks-any-form'); ?></span>
                        <span class="integrazo_fwcrm_form-wizard-step-title"><?php esc_html_e('Form & module', 'crm-integration-freshworks-any-form'); ?></span>
                    </span>
                </div>
                <span class="integrazo_fwcrm_form-wizard-step-line"></span>
                <div class="integrazo_fwcrm_form-wizard-step" role="listitem" data-wizard-step-indicator="2" aria-current="false" tabindex="-1">
                    <span class="integrazo_fwcrm_form-wizard-step-num">2</span>
                    <span class="integrazo_fwcrm_form-wizard-step-text">
                        <span class="integrazo_fwcrm_form-wizard-step-eyebrow"><?php esc_html_e('Step 2', 'crm-integration-freshworks-any-form'); ?></span>
                        <span class="integrazo_fwcrm_form-wizard-step-title"><?php esc_html_e('Field mapping', 'crm-integration-freshworks-any-form'); ?></span>
                    </span>
                </div>
                <span class="integrazo_fwcrm_form-wizard-step-line"></span>
                <div class="integrazo_fwcrm_form-wizard-step" role="listitem" data-wizard-step-indicator="3" aria-current="false" tabindex="-1">
                    <span class="integrazo_fwcrm_form-wizard-step-num">3</span>
                    <span class="integrazo_fwcrm_form-wizard-step-text">
                        <span class="integrazo_fwcrm_form-wizard-step-eyebrow"><?php esc_html_e('Step 3', 'crm-integration-freshworks-any-form'); ?></span>
                        <span class="integrazo_fwcrm_form-wizard-step-title"><?php esc_html_e('Record action & save', 'crm-integration-freshworks-any-form'); ?></span>
                    </span>
                </div>
            </div>

            <!-- STEP 1: Form & module -->
            <div class="integrazo_fwcrm_form-wizard-panel" data-wizard-panel="1">
                <h2 class="integrazo_fwcrm_form-wizard-panel-title" data-wizard-heading tabindex="-1">
                    <?php echo $integrazo_fwcrm_form_wizard_edit ? esc_html__('Edit integration', 'crm-integration-freshworks-any-form') : esc_html__('Add integration', 'crm-integration-freshworks-any-form'); ?>
                </h2>
                <div class="integrazo_fwcrm_form-wizard-step1-card">
                    <div class="integrazo_fwcrm_form-wizard-field">
                        <label class="integrazo_fwcrm_form-wizard-field-label" for="integrazo_fwcrm_form-setup-integrationName">
                            <?php esc_html_e('Integration name', 'crm-integration-freshworks-any-form'); ?> <span class="integrazo_fwcrm_form-required">*</span>
                            <span class="integrazo_fwcrm_form-help-icon-wrapper">
                                <span class="integrazo_fwcrm_form-help-icon">?</span>
                                <div class="integrazo_fwcrm_form-help-tooltip"><p><?php esc_html_e('A unique name to identify this integration.', 'crm-integration-freshworks-any-form'); ?></p></div>
                            </span>
                        </label>
                        <input type="text" class="integrazo_fwcrm_form-input" id="integrazo_fwcrm_form-setup-integrationName" placeholder="<?php esc_attr_e('Enter integration name', 'crm-integration-freshworks-any-form'); ?>" value="<?php echo esc_attr($integrazo_fwcrm_form_integration_name); ?>">
                    </div>

                    <div class="integrazo_fwcrm_form-wizard-field">
                        <label class="integrazo_fwcrm_form-wizard-field-label" for="integrazo_fwcrm_form-setup-formName">
                            <?php esc_html_e('Select form', 'crm-integration-freshworks-any-form'); ?> <span class="integrazo_fwcrm_form-required">*</span>
                            <span class="integrazo_fwcrm_form-help-icon-wrapper">
                                <span class="integrazo_fwcrm_form-help-icon">?</span>
                                <div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('Select a form to integrate with Freshsales for data syncing.', 'crm-integration-freshworks-any-form'); ?></span></div>
                            </span>
                        </label>
                        <select name="formName" class="integrazo_fwcrm_form-input" id="integrazo_fwcrm_form-setup-formName">
                            <option value=""><?php esc_html_e('Select', 'crm-integration-freshworks-any-form'); ?></option>
                            <?php foreach ($integrazo_fwcrm_form_form_group_list as $integrazo_fwcrm_form_group_id => $integrazo_fwcrm_form_group_data) : ?>
                                <optgroup label="<?php echo esc_attr($integrazo_fwcrm_form_group_data['form_group_name']); ?>">
                                    <?php foreach ($integrazo_fwcrm_form_group_data['forms'] as $integrazo_fwcrm_form_form) : ?>
                                        <option value="<?php echo esc_attr($integrazo_fwcrm_form_group_id . '_' . $integrazo_fwcrm_form_form['id']); ?>" <?php selected($integrazo_fwcrm_form_sel_form, $integrazo_fwcrm_form_group_id . '_' . $integrazo_fwcrm_form_form['id']); ?>>
                                            <?php echo esc_html($integrazo_fwcrm_form_form['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="integrazo_fwcrm_form-wizard-field">
                        <label class="integrazo_fwcrm_form-wizard-field-label" for="integrazo_fwcrm_form-setup-accountName">
                            <?php esc_html_e('Freshsales connection', 'crm-integration-freshworks-any-form'); ?> <span class="integrazo_fwcrm_form-required">*</span>
                            <span class="integrazo_fwcrm_form-help-icon-wrapper">
                                <span class="integrazo_fwcrm_form-help-icon">?</span>
                                <div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('Select the Freshsales account to push data.', 'crm-integration-freshworks-any-form'); ?></span></div>
                            </span>
                        </label>
                        <select name="accountName" class="integrazo_fwcrm_form-input" id="integrazo_fwcrm_form-setup-accountName"
                            data-add-label="<?php esc_attr_e('Add new connection', 'crm-integration-freshworks-any-form'); ?>"
                            data-logo-url="<?php echo esc_url(INTEGRAZO_FWCRM_FORM_PLUGIN_URL . 'assets/img/freshsales-logo.png'); ?>"
                            data-placeholder="<?php echo esc_attr(empty($integrazo_fwcrm_form_accounts_for_ui) ? __('No connections yet', 'crm-integration-freshworks-any-form') : __('Select a connection', 'crm-integration-freshworks-any-form')); ?>">
                            <option value=""><?php esc_html_e('Select', 'crm-integration-freshworks-any-form'); ?></option>
                            <?php foreach ($integrazo_fwcrm_form_accounts_for_ui as $integrazo_fwcrm_form_account) : ?>
                                <?php
                                $integrazo_fwcrm_form_ac_id = isset($integrazo_fwcrm_form_account['account_id']) ? $integrazo_fwcrm_form_account['account_id'] : '';
                                $integrazo_fwcrm_form_ac_host = wp_parse_url(isset($integrazo_fwcrm_form_account['instance_url']) ? $integrazo_fwcrm_form_account['instance_url'] : '', PHP_URL_HOST);
                                // "Edit key" leads to the edit popup of this connection (the same address and nonce Settings uses).
                                $integrazo_fwcrm_form_ac_edit_url = add_query_arg([
                                    'page'      => 'crm-integration-freshworks-any-form',
                                    'tab'       => 'settings',
                                    'menu'      => 'connections',
                                    'ac_action' => 'edit',
                                    'ac_id'     => $integrazo_fwcrm_form_ac_id,
                                    '_wpnonce'  => wp_create_nonce('integrazo_fwcrm_form_edit_account_nonce'),
                                ], admin_url('admin.php'));
                                ?>
                                <option value="<?php echo esc_attr($integrazo_fwcrm_form_ac_id); ?>" data-sub="<?php echo esc_attr((string) $integrazo_fwcrm_form_ac_host); ?>" data-edit-url="<?php echo esc_url($integrazo_fwcrm_form_ac_edit_url); ?>" data-name="<?php echo esc_attr(isset($integrazo_fwcrm_form_account['account_name']) ? $integrazo_fwcrm_form_account['account_name'] : ''); ?>" data-domain="<?php echo esc_attr(isset($integrazo_fwcrm_form_account['instance_url']) ? $integrazo_fwcrm_form_account['instance_url'] : ''); ?>" <?php selected($integrazo_fwcrm_form_sel_account, (string) $integrazo_fwcrm_form_ac_id); ?>>
                                    <?php echo esc_html(isset($integrazo_fwcrm_form_account['account_name']) ? $integrazo_fwcrm_form_account['account_name'] : ''); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <!-- Shown once a connection is picked. -->
                        <div class="integrazo_fwcrm_form-conn-actions<?php echo '' === $integrazo_fwcrm_form_sel_account ? ' integrazo_fwcrm_form-hidden' : ''; ?>" id="integrazo_fwcrm_form-conn-actions">
                            <button type="button" class="integrazo_fwcrm_form-conn-action" id="integrazo_fwcrm_form-conn-test-btn">
                                <svg class="integrazo_fwcrm_form-conn-action-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><path d="m9 11 3 3L22 4"></path></svg>
                                <span class="integrazo_fwcrm_form-conn-spinner" aria-hidden="true"></span>
                                <span><?php esc_html_e('Test connection', 'crm-integration-freshworks-any-form'); ?></span>
                            </button>
                            <span class="integrazo_fwcrm_form-conn-action-sep"></span>
                            <button type="button" class="integrazo_fwcrm_form-conn-action" id="integrazo_fwcrm_form-conn-reconnect-btn">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"></path></svg>
                                <span><?php esc_html_e('Edit connection', 'crm-integration-freshworks-any-form'); ?></span>
                            </button>
                            <span class="integrazo_fwcrm_form-conn-action-sep"></span>
                            <button type="button" class="integrazo_fwcrm_form-conn-action" id="integrazo_fwcrm_form-conn-refresh-btn" title="<?php esc_attr_e('Load the fields of the chosen module again from Freshsales', 'crm-integration-freshworks-any-form'); ?>">
                                <svg class="integrazo_fwcrm_form-conn-action-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"></path><path d="M21 3v5h-5"></path></svg>
                                <span class="integrazo_fwcrm_form-conn-spinner" aria-hidden="true"></span>
                                <span><?php esc_html_e('Refresh fields', 'crm-integration-freshworks-any-form'); ?></span>
                            </button>
                            <span class="integrazo_fwcrm_form-help-icon-wrapper integrazo_fwcrm_form-conn-refresh-help">
                                <span class="integrazo_fwcrm_form-help-icon">?</span>
                                <div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('The Freshsales fields are loaded from your account when you choose a module. If you added or changed a field in Freshsales and it does not show up here, click Refresh fields.', 'crm-integration-freshworks-any-form'); ?></span></div>
                            </span>
                        </div>

                        <?php if (!empty($integrazo_fwcrm_form_conn_issue)) : ?>
                            <div class="integrazo_fwcrm_form-conn-issue" id="integrazo_fwcrm_form-conn-issue" role="alert">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path></svg>
                                <span><?php echo esc_html($integrazo_fwcrm_form_conn_issue); ?></span>
                            </div>
                        <?php endif; ?>
                        <?php if (empty($integrazo_fwcrm_form_accounts_for_ui)) : ?>
                            <div class="integrazo_fwcrm_form-conn-empty-hint">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4"></path><path d="M12 8h.01"></path></svg>
                                <span><?php esc_html_e('No Freshsales account connected yet.', 'crm-integration-freshworks-any-form'); ?></span>
                                <a href="#" id="integrazo_fwcrm_form-conn-empty-add"><?php esc_html_e('Add connection', 'crm-integration-freshworks-any-form'); ?></a>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="integrazo_fwcrm_form-wizard-field">
                        <label class="integrazo_fwcrm_form-wizard-field-label" for="integrazo_fwcrm_form-setup-moduleName">
                            <?php esc_html_e('Module', 'crm-integration-freshworks-any-form'); ?> <span class="integrazo_fwcrm_form-required">*</span>
                            <span class="integrazo_fwcrm_form-help-icon-wrapper">
                                <span class="integrazo_fwcrm_form-help-icon">?</span>
                                <div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('Choose the module in Freshsales to store the submitted data: Contacts or Accounts.', 'crm-integration-freshworks-any-form'); ?></span></div>
                            </span>
                        </label>
                        <select name="moduleName" class="integrazo_fwcrm_form-input" id="integrazo_fwcrm_form-setup-moduleName" data-disabled-placeholder="<?php esc_attr_e('Choose a connection first', 'crm-integration-freshworks-any-form'); ?>">
                            <option value=""><?php esc_html_e('Select', 'crm-integration-freshworks-any-form'); ?></option>
                            <?php foreach ($integrazo_fwcrm_form_modules as $integrazo_fwcrm_form_module_value => $integrazo_fwcrm_form_module_label) : ?>
                                <option value="<?php echo esc_attr($integrazo_fwcrm_form_module_value); ?>" <?php selected($integrazo_fwcrm_form_sel_module, $integrazo_fwcrm_form_module_value); ?>>
                                    <?php echo esc_html($integrazo_fwcrm_form_module_label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="integrazo_fwcrm_form-wizard-footer">
                    <span></span>
                    <div class="integrazo_fwcrm_form-wizard-continue-wrap">
                        <span class="integrazo_fwcrm_form-wizard-continue-hint" id="integrazo_fwcrm_form-wizard-continue-hint"><?php esc_html_e('Fill in all fields to continue', 'crm-integration-freshworks-any-form'); ?></span>
                        <button type="button" class="integrazo_fwcrm_form-btn-primary" id="integrazo_fwcrm_form-wizard-continue-1" disabled>
                            <?php esc_html_e('Continue', 'crm-integration-freshworks-any-form'); ?> &rarr;
                        </button>
                    </div>
                </div>
            </div>

            <div id="integrazo_fwcrm_form-setup-fieldMapping-area" class="integrazo_fwcrm_form-hidden">

                <!-- STEP 2: Field mapping -->
                <div class="integrazo_fwcrm_form-wizard-panel integrazo_fwcrm_form-hidden" data-wizard-panel="2">
                    <h2 class="integrazo_fwcrm_form-wizard-panel-title" data-wizard-heading tabindex="-1"><?php esc_html_e('Field mapping', 'crm-integration-freshworks-any-form'); ?></h2>
                    <div id="integrazo_fwcrm_form-setup-fieldMapping" class="integrazo_fwcrm_form-fm-card">
                        <table id="integrazo_fwcrm_form-setup-fieldMapping-table" class="integrazo_fwcrm_form-fm-table">
                            <thead>
                                <tr>
                                    <th class="integrazo_fwcrm_form-setup-th"><?php esc_html_e('Form field', 'crm-integration-freshworks-any-form'); ?></th>
                                    <th class="integrazo_fwcrm_form-setup-th"><?php esc_html_e('Freshsales field', 'crm-integration-freshworks-any-form'); ?></th>
                                    <th class="integrazo_fwcrm_form-setup-th integrazo_fwcrm_form-setup-th-spacer"></th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                        <?php // "+ Add field": always at the end of the rows (adds one empty row and focuses it). ?>
                        <div class="integrazo_fwcrm_form-fm-addrow">
                            <button type="button" class="integrazo_fwcrm_form-btn-secondary integrazo_fwcrm_form-fm-add-field" id="integrazo_fwcrm_form-fm-add-field">+ <?php esc_html_e('Add field', 'crm-integration-freshworks-any-form'); ?></button>
                        </div>
                    </div>
                    <!-- Additional details: Tags and Attachment (premium). Saved into the same field_mapping keys as before. -->
                    <div class="integrazo_fwcrm_form-addl-details" id="integrazo_fwcrm_form-setup-addl-details">
                        <div class="integrazo_fwcrm_form-addl-details-header">
                            <span class="integrazo_fwcrm_form-addl-details-title"><?php esc_html_e('Additional details', 'crm-integration-freshworks-any-form'); ?></span>
                            <span class="integrazo_fwcrm_form-help-icon-wrapper">
                                <span class="integrazo_fwcrm_form-help-icon">?</span>
                                <div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('Optional extras sent with each record: a note, tags and file attachments. Premium feature.', 'crm-integration-freshworks-any-form'); ?></span></div>
                            </span>
                            <?php if (empty($session)) : ?><span class="integrazo_fwcrm_form-pro-badge">PRO</span><?php endif; ?>
                            <span class="integrazo_fwcrm_form-addl-details-spacer"></span>
                            <label class="integrazo_fwcrm_form-setup-toggle-switch">
                                <input type="checkbox" id="integrazo_fwcrm_form-setup-addl-toggle" class="integrazo_fwcrm_form-setup-toggle-input" aria-label="<?php esc_attr_e('Additional details', 'crm-integration-freshworks-any-form'); ?>">
                                <span class="integrazo_fwcrm_form-setup-toggle-slider"></span>
                            </label>
                        </div>
                        <div class="integrazo_fwcrm_form-addl-details-body integrazo_fwcrm_form-hidden" id="integrazo_fwcrm_form-setup-addl-body">
                            <div class="integrazo_fwcrm_form-addl-row">
                                <div class="integrazo_fwcrm_form-addl-col<?php echo empty($session) ? ' integrazo_fwcrm_form-addl-col-locked' : ''; ?>" data-addl-item="recent_note">
                                    <span class="integrazo_fwcrm_form-addl-label">
                                        <?php esc_html_e('Note', 'crm-integration-freshworks-any-form'); ?>
                                        <span class="integrazo_fwcrm_form-help-icon-wrapper">
                                            <span class="integrazo_fwcrm_form-help-icon">?</span>
                                            <div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('Add a note to include additional information or context for the Freshsales record.', 'crm-integration-freshworks-any-form'); ?></span></div>
                                        </span>
                                    </span>
                                    <textarea id="integrazo_fwcrm_form-setup-note" name="noteContent" class="integrazo_fwcrm_form-input integrazo_fwcrm_form-addl-textarea" rows="4" placeholder="<?php esc_attr_e('Enter your note here', 'crm-integration-freshworks-any-form'); ?>" <?php disabled(empty($session)); ?>></textarea>
                                    <button type="button" class="integrazo_fwcrm_form-insert-field-btn" data-target="integrazo_fwcrm_form-setup-note" <?php disabled(empty($session)); ?>>{} <?php esc_html_e('Insert form field', 'crm-integration-freshworks-any-form'); ?></button>
                                </div>
                            </div>
                            <div class="integrazo_fwcrm_form-addl-row">
                                <div class="integrazo_fwcrm_form-addl-col<?php echo empty($session) ? ' integrazo_fwcrm_form-addl-col-locked' : ''; ?>" data-addl-item="tags">
                                    <span class="integrazo_fwcrm_form-addl-label">
                                        <?php esc_html_e('Tags', 'crm-integration-freshworks-any-form'); ?>
                                        <span class="integrazo_fwcrm_form-help-icon-wrapper">
                                            <span class="integrazo_fwcrm_form-help-icon">?</span>
                                            <div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('Added to the Freshsales record so you can filter these records later. Type a tag, or use {} to insert a form field.', 'crm-integration-freshworks-any-form'); ?></span></div>
                                        </span>
                                    </span>
                                    <div class="integrazo_fwcrm_form-attach-rows integrazo_fwcrm_form-tag-rows" id="integrazo_fwcrm_form-setup-tags-rows" data-placeholder="<?php esc_attr_e('Type a tag', 'crm-integration-freshworks-any-form'); ?>"></div>
                                </div>
                            </div>
                            <div class="integrazo_fwcrm_form-addl-row">
                                <div class="integrazo_fwcrm_form-addl-col<?php echo empty($session) ? ' integrazo_fwcrm_form-addl-col-locked' : ''; ?>" data-addl-item="attachment">
                                    <span class="integrazo_fwcrm_form-addl-label">
                                        <?php esc_html_e('Attachment', 'crm-integration-freshworks-any-form'); ?>
                                        <span class="integrazo_fwcrm_form-help-icon-wrapper">
                                            <span class="integrazo_fwcrm_form-help-icon">?</span>
                                            <div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('Files uploaded in the form are attached to the record. Use + to add another file upload field. Each field can be picked only once. The form must keep its uploads in the WordPress uploads folder.', 'crm-integration-freshworks-any-form'); ?></span></div>
                                        </span>
                                    </span>
                                    <div class="integrazo_fwcrm_form-attach-rows" id="integrazo_fwcrm_form-setup-attach-combo" data-placeholder="<?php esc_attr_e('Select a file upload field', 'crm-integration-freshworks-any-form'); ?>"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="integrazo_fwcrm_form-wizard-footer">
                        <button type="button" class="integrazo_fwcrm_form-btn-secondary" data-wizard-back="1">&larr; <?php esc_html_e('Back', 'crm-integration-freshworks-any-form'); ?></button>
                        <div class="integrazo_fwcrm_form-wizard-continue-wrap">
                            <span class="integrazo_fwcrm_form-wizard-continue-hint" id="integrazo_fwcrm_form-wizard-continue-hint-2"><?php esc_html_e('Fill in all field mapping to continue', 'crm-integration-freshworks-any-form'); ?></span>
                            <button type="button" class="integrazo_fwcrm_form-btn-primary" id="integrazo_fwcrm_form-wizard-continue-2" disabled><?php esc_html_e('Continue', 'crm-integration-freshworks-any-form'); ?> &rarr;</button>
                        </div>
                    </div>
                </div>

                <!-- STEP 3: Record action & save -->
                <div class="integrazo_fwcrm_form-wizard-panel integrazo_fwcrm_form-hidden" data-wizard-panel="3">
                    <h2 class="integrazo_fwcrm_form-wizard-panel-title" data-wizard-heading tabindex="-1"><?php esc_html_e('Record action & filters', 'crm-integration-freshworks-any-form'); ?></h2>

                    <!-- Action -->
                    <div class="integrazo_fwcrm_form-action-card-outer">
                        <div class="integrazo_fwcrm_form-action-card-header">
                            <span class="integrazo_fwcrm_form-action-card-title"><?php esc_html_e('Record action', 'crm-integration-freshworks-any-form'); ?></span>
                            <span class="integrazo_fwcrm_form-help-icon-wrapper">
                                <span class="integrazo_fwcrm_form-help-icon">?</span>
                                <div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('Choose how to process form submissions in Freshsales, such as creating new records or updating existing ones.', 'crm-integration-freshworks-any-form'); ?></span></div>
                            </span>
                        </div>
                        <div class="integrazo_fwcrm_form-action-card-body">
                            <div class="integrazo_fwcrm_form-action-radios">
                                <?php
                                $integrazo_fwcrm_form_action_rows = [
                                    ['value' => 'add_ignore_existing', 'title' => __('Always add as a new record', 'crm-integration-freshworks-any-form'), 'desc' => __('Ignores existing records and creates a new one every time.', 'crm-integration-freshworks-any-form'), 'pro' => false],
                                    ['value' => 'add_or_update', 'title' => __('Add or update', 'crm-integration-freshworks-any-form'), 'desc' => __('Creates a new record, or updates it if a match already exists.', 'crm-integration-freshworks-any-form'), 'pro' => true],
                                ];
                                foreach ($integrazo_fwcrm_form_action_rows as $integrazo_fwcrm_form_row) :
                                    $integrazo_fwcrm_form_row_disabled = $integrazo_fwcrm_form_row['pro'] && $integrazo_fwcrm_form_action_locked;
                                    $integrazo_fwcrm_form_row_checked  = ('add_or_update' === $integrazo_fwcrm_form_sel_action) ? 'add_or_update' === $integrazo_fwcrm_form_row['value'] : 'add_ignore_existing' === $integrazo_fwcrm_form_row['value'];
                                    ?>
                                    <label class="integrazo_fwcrm_form-action-card <?php echo $integrazo_fwcrm_form_row_disabled ? 'integrazo_fwcrm_form-action-card-disabled' : ''; ?>"<?php echo $integrazo_fwcrm_form_row_disabled ? ' title="' . esc_attr__('This option is available in the premium version', 'crm-integration-freshworks-any-form') . '"' : ''; ?>>
                                        <input type="radio" name="crm_action" value="<?php echo esc_attr($integrazo_fwcrm_form_row['value']); ?>"<?php checked($integrazo_fwcrm_form_row_checked); ?><?php disabled($integrazo_fwcrm_form_row_disabled); ?>>
                                        <span class="integrazo_fwcrm_form-action-dot" aria-hidden="true"></span>
                                        <span class="integrazo_fwcrm_form-action-text">
                                            <span class="integrazo_fwcrm_form-action-title"><?php echo esc_html($integrazo_fwcrm_form_row['title']); ?></span>
                                            <span class="integrazo_fwcrm_form-action-desc"><?php echo esc_html($integrazo_fwcrm_form_row['desc']); ?></span>
                                        </span>
                                        <?php if ($integrazo_fwcrm_form_row_disabled) : ?>
                                            <span class="integrazo_fwcrm_form-pro-badge">PRO</span>
                                        <?php endif; ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Filter Container -->
                    <div class="integrazo_fwcrm_form-filters-card">
                        <div class="integrazo_fwcrm_form-filters-card-header">
                            <span class="integrazo_fwcrm_form-filters-card-title"><?php esc_html_e('Filters', 'crm-integration-freshworks-any-form'); ?></span>
                            <span class="integrazo_fwcrm_form-help-icon-wrapper">
                                <span class="integrazo_fwcrm_form-help-icon">?</span>
                                <div class="integrazo_fwcrm_form-help-tooltip"><span><?php esc_html_e('Only send a submission to Freshsales when it matches these conditions.', 'crm-integration-freshworks-any-form'); ?></span></div>
                            </span>
                            <span class="integrazo_fwcrm_form-addl-details-spacer"></span>
                            <label class="integrazo_fwcrm_form-setup-toggle-switch">
                                <input type="checkbox" id="integrazo_fwcrm_form-setup-filter-toggle" class="integrazo_fwcrm_form-setup-toggle-input" aria-label="<?php esc_attr_e('Filters', 'crm-integration-freshworks-any-form'); ?>">
                                <span class="integrazo_fwcrm_form-setup-toggle-slider"></span>
                            </label>
                        </div>

                        <div class="integrazo_fwcrm_form-setup-filter-content integrazo_fwcrm_form-hidden">
                            <div class="integrazo_fwcrm_form-setup-filter-clear-all"><?php esc_html_e('Clear all', 'crm-integration-freshworks-any-form'); ?></div>
                            <div class="integrazo_fwcrm_form-filter-columns-label">
                                <span><?php esc_html_e('Form field', 'crm-integration-freshworks-any-form'); ?></span>
                                <span><?php esc_html_e('Condition', 'crm-integration-freshworks-any-form'); ?></span>
                                <span><?php esc_html_e('Value', 'crm-integration-freshworks-any-form'); ?></span>
                                <span></span>
                            </div>
                            <div id="integrazo_fwcrm_form-setup-filter-group-container" class="integrazo_fwcrm_form-setup-filter-group-container">
                                <div class="integrazo_fwcrm_form-setup-filter-group">
                                    <div class="integrazo_fwcrm_form-setup-filter-row">
                                        <select class="integrazo_fwcrm_form-setup-filter-field">
                                            <option value="" disabled selected><?php esc_html_e('Select Field', 'crm-integration-freshworks-any-form'); ?></option>
                                        </select>
                                        <select class="integrazo_fwcrm_form-setup-filter-condition">
                                            <option value="" disabled selected><?php esc_html_e('Choose Condition', 'crm-integration-freshworks-any-form'); ?></option>
                                            <option value="contains"><?php esc_html_e('Contains', 'crm-integration-freshworks-any-form'); ?></option>
                                            <option value="not_contains"><?php esc_html_e('Does Not Contain', 'crm-integration-freshworks-any-form'); ?></option>
                                            <option value="equals"><?php esc_html_e('Equals', 'crm-integration-freshworks-any-form'); ?></option>
                                            <option value="not_equals"><?php esc_html_e('Does Not Equal', 'crm-integration-freshworks-any-form'); ?></option>
                                            <option value="starts_with"><?php esc_html_e('Starts With', 'crm-integration-freshworks-any-form'); ?></option>
                                            <option value="ends_with"><?php esc_html_e('Ends With', 'crm-integration-freshworks-any-form'); ?></option>
                                            <option value="greater_than"><?php esc_html_e('Greater Than', 'crm-integration-freshworks-any-form'); ?></option>
                                            <option value="less_than"><?php esc_html_e('Less Than', 'crm-integration-freshworks-any-form'); ?></option>
                                            <option value="is_empty"><?php esc_html_e('Is Empty', 'crm-integration-freshworks-any-form'); ?></option>
                                            <option value="is_not_empty"><?php esc_html_e('Is Not Empty', 'crm-integration-freshworks-any-form'); ?></option>
                                        </select>
                                        <input type="text" class="integrazo_fwcrm_form-setup-filter-value" placeholder="<?php esc_attr_e('Enter value', 'crm-integration-freshworks-any-form'); ?>" />
                                        <div class="integrazo_fwcrm_form-setup-filter-actions">
                                            <button class="integrazo_fwcrm_form-setup-filter-add-icon" type="button" title="<?php esc_attr_e('Add condition', 'crm-integration-freshworks-any-form'); ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="M12 5v14"></path></svg></button>
                                            <button class="integrazo_fwcrm_form-setup-filter-close-icon" type="button" title="<?php esc_attr_e('Remove condition', 'crm-integration-freshworks-any-form'); ?>"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path></svg></button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="integrazo_fwcrm_form-wizard-footer">
                        <button type="button" class="integrazo_fwcrm_form-btn-secondary" data-wizard-back="2">&larr; <?php esc_html_e('Back', 'crm-integration-freshworks-any-form'); ?></button>
                        <div class="integrazo_fwcrm_form-wizard-continue-wrap">
                            <span class="integrazo_fwcrm_form-wizard-continue-hint integrazo_fwcrm_form-save-hint" id="integrazo_fwcrm_form-save-hint" role="status" hidden data-msg-filter="<?php esc_attr_e('Filters are not filled. Fill in the field, condition and value of every filter, or turn Filters off.', 'crm-integration-freshworks-any-form'); ?>"></span>
                            <button type="button" class="integrazo_fwcrm_form-btn-secondary" id="integrazo_fwcrm_form-setup-test-btn" disabled><?php esc_html_e('Test run', 'crm-integration-freshworks-any-form'); ?></button>
                            <button type="button" class="integrazo_fwcrm_form-btn-primary" id="integrazo_fwcrm_form-setup-save-btn">
                                <?php esc_html_e('Save Integration', 'crm-integration-freshworks-any-form'); ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
// The "Add connection" popup of this screen (Step 1 -> "+ Add new connection" and Edit connection).
include plugin_dir_path(__FILE__) . 'setup-connection-modal.php';
