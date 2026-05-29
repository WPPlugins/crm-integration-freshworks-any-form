<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Sanitize and validate the setup ID from the GET request
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$integrazo_fwcrm_form_setup_id = isset($_GET['setup_id']) ? intval($_GET['setup_id']) : 0;
// Fetch integration details using the sanitized setup ID
$integrazo_fwcrm_form_integration_details = $integrazo_fwcrm_form_fieldMappingDBInstance->get_mapping($integrazo_fwcrm_form_setup_id);

if ($integrazo_fwcrm_form_integration_details) {
    $integrazo_fwcrm_form_formFieldsInstance = new integrazo_fwcrm_form_FormFields();
    try {
        //
        $integrazo_fwcrm_form_integration_name = $integrazo_fwcrm_form_integration_details->integration_name;
        $integrazo_fwcrm_form_module_name = $integrazo_fwcrm_form_integration_details->module_name;
        $integrazo_fwcrm_form_record_action = $integrazo_fwcrm_form_integration_details->record_action;
        $integrazo_fwcrm_form_field_mapping_json = $integrazo_fwcrm_form_integration_details->field_mapping;
        $integrazo_fwcrm_form_form_group_id = (int)$integrazo_fwcrm_form_integration_details->form_group_id;
        $integrazo_fwcrm_form_form_id = (string)$integrazo_fwcrm_form_integration_details->form_id;

        $integrazo_fwcrm_form_form_value = $integrazo_fwcrm_form_form_group_id . '_' . $integrazo_fwcrm_form_form_id;
        $integrazo_fwcrm_form_account_id =  $integrazo_fwcrm_form_integration_details->account_id;
        $integrazo_fwcrm_form_form_fields = $integrazo_fwcrm_form_formFieldsInstance->getFormFields($integrazo_fwcrm_form_form_group_id, $integrazo_fwcrm_form_form_id);
        // Retrieve account details and access token
        $integrazo_fwcrm_form_account_details = $integrazo_fwcrm_form_accountDBInstance->get_single_account_data($integrazo_fwcrm_form_account_id);

        if ($integrazo_fwcrm_form_account_details) {
            $integrazo_fwcrm_form_instance = new integrazo_fwcrm_form_API($integrazo_fwcrm_form_account_details["instance_url"], $integrazo_fwcrm_form_account_details["api_key"]);
            $integrazo_fwcrm_form_crm_field_list = $integrazo_fwcrm_form_instance->get_module_fields($integrazo_fwcrm_form_module_name);
            //
            if (isset($integrazo_fwcrm_form_crm_field_list['error'])) {
                $integrazo_fwcrm_form_error_message = $integrazo_fwcrm_form_crm_field_list['error'];
                // Escape the error message for JavaScript
                $integrazo_fwcrm_form_escaped_error_message = addslashes($integrazo_fwcrm_form_error_message);
                // Output the JavaScript alert and redirect
                echo '<script type="text/javascript">
                alert("' . esc_js($integrazo_fwcrm_form_escaped_error_message) . '");
                window.location.href = "admin.php?page=crm-integration-freshworks-any-form&tab=setup";
            </script>';
                exit; // Ensure no further PHP code runs after the redirect
            }
            // Assuming $integrazo_fwcrm_form_crm_field_list is fetched from $integrazo_fwcrm_form_instance->get_module_fields($module_api_name)
            $integrazo_fwcrm_form_crm_field_list = integrazo_fwcrm_form_categorizeCrmFields($integrazo_fwcrm_form_crm_field_list);
        }
        // Output the script

        wp_add_inline_script(
            'integrazo_fwcrm_form-setup-fm-js',
            'var setupID = ' . wp_json_encode( $integrazo_fwcrm_form_setup_id ) . ';' .
            'var formFieldList = ' . wp_json_encode( $integrazo_fwcrm_form_form_fields ) . ';' .
            'var crmFieldList = ' . wp_json_encode( $integrazo_fwcrm_form_crm_field_list ) . ';' .
            'var existingFieldMapping = ' . wp_json_encode( $integrazo_fwcrm_form_field_mapping_json ) . ';' .
            'var record_action = ' . wp_json_encode( $integrazo_fwcrm_form_record_action ) . ';' .
            'jQuery(document).ready(function($){' .
                '$("#integrazo_fwcrm_form-setup-popupOverlay").toggleClass("show");' .
                'setExistingMapping();' .
            '});',
            'before'
        );




?>
        <!-- Setup Popup Overlay -->
        <div id="integrazo_fwcrm_form-setup-popupOverlay" class="integrazo_fwcrm_form-setup-popup-overlay">
            <div class="integrazo_fwcrm_form-setup-popup-content">
                <!-- Close Button -->
                <span class="integrazo_fwcrm_form-setup-close" onclick="window.location.href='<?php echo esc_url(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=setup')); ?>'">&times;</span>

                <h3 class="integrazo_fwcrm_form-setup-popup-title">
                    <?php esc_html_e('Edit Integration', 'crm-integration-freshworks-any-form'); ?>
                </h3>

                <div class="integrazo_fwcrm_form-setup-menu">
                    <table class="integrazo_fwcrm_form-setup-table">
                        <!-- Integration Name -->
                        <tr class="integrazo_fwcrm_form-setup-row">
                            <td class="integrazo_fwcrm_form-setup-title"><?php esc_html_e('Integration Name:', 'crm-integration-freshworks-any-form'); ?>
                                <div class="integrazo_fwcrm_form-help-icon-wrapper">
                                    <span class="integrazo_fwcrm_form-help-icon">?</span>
                                    <div class="integrazo_fwcrm_form-help-tooltip">
                                        <p>A unique name to identify this integration.</p>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <input type="text" class="integrazo_fwcrm_form-setup-input" id="integrazo_fwcrm_form-setup-integrationName" placeholder="Enter integration name" value="<?php echo esc_attr($integrazo_fwcrm_form_integration_name); ?>">
                            </td>
                        </tr>

                        <!-- Form Name -->
                        <tr class="integrazo_fwcrm_form-setup-row">
                            <td class="integrazo_fwcrm_form-setup-title"><?php esc_html_e('Select Form:', 'crm-integration-freshworks-any-form'); ?>
                                <div class="integrazo_fwcrm_form-help-icon-wrapper">
                                    <span class="integrazo_fwcrm_form-help-icon">?</span>
                                    <div class="integrazo_fwcrm_form-help-tooltip">
                                        <span>Select a form to integrate with Freshworks CRM for data syncing.</span>
                                    </div>
                                </div>
                            </td>

                            <td>
                                <select name="formName" class="integrazo_fwcrm_form-setup-input" id="integrazo_fwcrm_form-setup-formName" onchange="integrazo_fwcrm_form_handleFormChange()">
                                    <option value=""><?php esc_html_e('Select', 'crm-integration-freshworks-any-form'); ?></option>
                                    <?php foreach ($integrazo_fwcrm_form_form_group_list as $integrazo_fwcrm_form_group_id => $integrazo_fwcrm_form_group_data): ?>
                                        <optgroup label="<?php echo esc_attr($integrazo_fwcrm_form_group_data['form_group_name']); ?>">
                                            <?php foreach ($integrazo_fwcrm_form_group_data['forms'] as $integrazo_fwcrm_form_form): ?>
                                                <option value="<?php echo esc_attr($integrazo_fwcrm_form_group_id . '_' . $integrazo_fwcrm_form_form['id']); ?>" <?php echo selected($integrazo_fwcrm_form_form_value, $integrazo_fwcrm_form_group_id . '_' . $integrazo_fwcrm_form_form['id'], false); ?>>
                                                    <?php echo esc_html($integrazo_fwcrm_form_form['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>

                        <!-- Account Name -->
                        <tr class="integrazo_fwcrm_form-setup-row">
                            <td class="integrazo_fwcrm_form-setup-title"><?php esc_html_e('Select Account:', 'crm-integration-freshworks-any-form'); ?>
                                <div class="integrazo_fwcrm_form-help-icon-wrapper">
                                    <span class="integrazo_fwcrm_form-help-icon">?</span>
                                    <div class="integrazo_fwcrm_form-help-tooltip">
                                        <span>
                                            Select the Freshworks CRM account to push data.</span>
                                    </div>
                                </div>
                            </td>

                            <td>
                                <select name="accountName" class="integrazo_fwcrm_form-setup-input" id="integrazo_fwcrm_form-setup-accountName" onchange="integrazo_fwcrm_form_handleAccountChange()">
                                    <option value=""><?php esc_html_e('Select', 'crm-integration-freshworks-any-form'); ?></option>
                                    <?php
                                    // Iterate through the account list and add options
                                    foreach ($integrazo_fwcrm_form_account_group_list as $integrazo_fwcrm_form_account): ?>
                                        <option value="<?php echo esc_attr($integrazo_fwcrm_form_account['account_id']); ?>" <?php echo selected($integrazo_fwcrm_form_account['account_id'], $integrazo_fwcrm_form_account_id, false); ?>>
                                            <?php echo esc_html($integrazo_fwcrm_form_account['account_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>


                            </td>
                        </tr>

                        <!-- Module Name -->
                        <tr class="integrazo_fwcrm_form-setup-row">
                            <td class="integrazo_fwcrm_form-setup-title"><?php esc_html_e('Select Module:', 'crm-integration-freshworks-any-form'); ?>
                                <div class="integrazo_fwcrm_form-help-icon-wrapper">
                                    <span class="integrazo_fwcrm_form-help-icon">?</span>
                                    <div class="integrazo_fwcrm_form-help-tooltip">
                                        <span>Choose the module in Freshworks CRM to store the submitted data.</span>
                                    </div>
                                </div>
                            </td>

                            <td>
                                <select name="moduleName" class="integrazo_fwcrm_form-setup-input" id="integrazo_fwcrm_form-setup-moduleName" onchange="integrazo_fwcrm_form_handleModuleChange()">
                                    <option value=""><?php esc_html_e('Select', 'crm-integration-freshworks-any-form'); ?></option>
                                    <option value="contacts" <?php echo selected('contacts', $integrazo_fwcrm_form_module_name, false); ?>><?php esc_html_e('Leads', 'crm-integration-freshworks-any-form'); ?></option>
                                    <option value="sales_accounts" <?php echo selected('sales_accounts', $integrazo_fwcrm_form_module_name, false); ?>><?php esc_html_e('Accounts', 'crm-integration-freshworks-any-form'); ?></option>
                                </select>


                            </td>
                        </tr>

                    </table>
                </div>

                <!-- Alert Text -->
                <div class="integrazo_fwcrm_form-setup-loading-text" style="display:none;">
                    <p></p>

                </div>
                <div id="integrazo_fwcrm_form-setup-fieldMapping-area">
                    <!-- Field Mapping -->
                    <div id="integrazo_fwcrm_form-setup-fieldMapping" style="margin-top:30px;" class="integrazo_fwcrm_form-setup-menu">
                        <table id="integrazo_fwcrm_form-setup-fieldMapping-table" class="integrazo_fwcrm_form-setup-table">
                            <thead>
                                <tr>
                                    <th class="integrazo_fwcrm_form-setup-th" width="43%"><?php esc_html_e('Select Form Fields', 'crm-integration-freshworks-any-form'); ?>
                                        <div class="integrazo_fwcrm_form-help-icon-wrapper">
                                            <span class="integrazo_fwcrm_form-help-icon">?</span>
                                            <div class="integrazo_fwcrm_form-help-tooltip">
                                                <span>Select the form field to map with Freshworks CRM fields.</span>
                                            </div>
                                        </div>
                                    </th>
                                    <th class="integrazo_fwcrm_form-setup-th" width="43%"><?php esc_html_e('Select CRM Fields', 'crm-integration-freshworks-any-form'); ?>
                                        <div class="integrazo_fwcrm_form-help-icon-wrapper">
                                            <span class="integrazo_fwcrm_form-help-icon">?</span>
                                            <div class="integrazo_fwcrm_form-help-tooltip">
                                                <span>Choose the Freshworks CRM field to map with the selected form field.</span>
                                            </div>
                                        </div>
                                    </th>
                                    <th class="integrazo_fwcrm_form-setup-th" style="border: none; background: none;"></th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>

                    <!-- Action -->
                    <div class="integrazo_fwcrm_form-setup-action-container">
                        <div class="integrazo_fwcrm_form-setup-action-popup-container">
                            <div style="padding-left: 22px; padding-top: 20px;">
                                <div>
                                    <p class="integrazo_fwcrm_form-setup-action-heading"><?php esc_html_e('Choose an action for CRM records:', 'crm-integration-freshworks-any-form'); ?></p>
                                    <div class="integrazo_fwcrm_form-help-icon-wrapper">
                                        <span class="integrazo_fwcrm_form-help-icon">?</span>
                                        <div class="integrazo_fwcrm_form-help-tooltip">
                                            <span>Choose how to process form submissions in Freshworks CRM, such as creating new records or updating existing ones.</span>
                                        </div>
                                    </div>
                                </div>
                                <div style="padding: 9px;">
                                    <label class="integrazo_fwcrm_form-setup-action-label">
                                        <input type="radio" name="crm_action" value="add_ignore_existing">
                                        <?php esc_html_e('Always add as a new record, ignoring existing records', 'crm-integration-freshworks-any-form'); ?>
                                    </label>
                                    <label class="integrazo_fwcrm_form-setup-action-label">
                                        <input type="radio" name="crm_action" value="add_or_update">
                                        <?php esc_html_e('Add if record is not existing, or update if it already exists', 'crm-integration-freshworks-any-form'); ?>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>



                    <!-- Submit Button -->
                    <div class="integrazo_fwcrm_form-auth-button-container" id="integrazo_fwcrm_form-setup-button" style="margin-top: 40px;">
                        <button type="submit" class="integrazo_fwcrm_form-auth-button" onclick="integrazo_fwcrm_form_handleButtonClick(this)">
                            <?php esc_html_e('Save Mapping', 'crm-integration-freshworks-any-form'); ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>

<?php
    } catch (Throwable $e) {
        // Display the error in a div
    }
}
?>
