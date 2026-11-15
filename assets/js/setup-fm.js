/**
 * Add / Edit integration wizard: the logic layer (Freshsales requests, field mapping rows, saving).
 *
 * The request the Save button sends is the one the old screen sent, field for field: the same keys, in the same order
 * (action, integration_name, form_value, account_id, module_api_name, field_mapping, record_action, setup_id, action_key,
 * security), built from the same elements (#integrazo_fwcrm_form-setup-integrationName / -formName / -accountName /
 * -moduleName, the radios named crm_action and the rows of #integrazo_fwcrm_form-setup-fieldMapping-table). The steps, the
 * stepper and the buttons are in integrazo_fwcrm_form-wizard.js.
 */
// Bind-once: every handler on the document is attached the first time and never again (the views are swapped in and
// out of the page; the document stays).
function integrazo_fwcrm_form_once(key, fn) {
    if (window.integrazo_fwcrm_form_views) {
        window.integrazo_fwcrm_form_views.once(key, fn);
        return;
    }
    window.integrazo_fwcrm_form_onceKeys = window.integrazo_fwcrm_form_onceKeys || {};
    if (!window.integrazo_fwcrm_form_onceKeys[key]) {
        window.integrazo_fwcrm_form_onceKeys[key] = true;
        fn();
    }
}

// A skinned <select> is followed by its visible combo (.integrazo_fwcrm_form-skin-combo); anything added next to the
// select must go after that combo, and must never be mistaken for it.
window.integrazo_fwcrm_form_skinAnchor = function (select) {
    var next = select && select.nextElementSibling;
    return (next && next.classList.contains('integrazo_fwcrm_form-skin-combo')) ? jQuery(next) : jQuery(select);
};

function integrazo_fwcrm_form_escapeHtml(str) {
    if (str === null || str === undefined) {
        return '';
    }
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

integrazo_fwcrm_form_once('setup-fm.remove-row', function () {
    jQuery(document).on("click", ".remove-row", function () {
        jQuery(this).closest("tr").remove();
        integrazo_fwcrm_form_updateOptions();
        document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-mapping-changed'));
    });
});

// Per-view init (safe to call again): skins the static selects of the wizard that is on the page. A wizard that was
// already prepared is left alone.
function integrazo_fwcrm_form_initSetupFm() {
    const { __ } = wp.i18n;
    var overlay = document.getElementById('integrazo_fwcrm_form-setup-popupOverlay');
    if (overlay && window.integrazo_fwcrm_form_views && !window.integrazo_fwcrm_form_views.fresh(overlay, 'setup-fm')) {
        return;
    }
    // Skin the wizard's static selects (built in PHP) with the searchable dropdown.
    if (window.integrazo_fwcrm_form_skin_select) {
        var form = document.getElementById('integrazo_fwcrm_form-setup-formName');
        var account = document.getElementById('integrazo_fwcrm_form-setup-accountName');
        var module = document.getElementById('integrazo_fwcrm_form-setup-moduleName');
        if (form) {
            window.integrazo_fwcrm_form_skin_select(form, { placeholder: __('Select a form', 'crm-integration-freshworks-any-form'), searchPlaceholder: __('Search forms…', 'crm-integration-freshworks-any-form') });
        }
        if (account) {
            window.integrazo_fwcrm_form_skin_select(account, { placeholder: __('Select a connection', 'crm-integration-freshworks-any-form'), searchPlaceholder: __('Search connections…', 'crm-integration-freshworks-any-form') });
        }
        if (module) {
            window.integrazo_fwcrm_form_skin_select(module, { placeholder: __('Select a module', 'crm-integration-freshworks-any-form'), searchPlaceholder: __('Search modules…', 'crm-integration-freshworks-any-form') });
        }
    }
}

if (window.integrazo_fwcrm_form_views) {
    window.integrazo_fwcrm_form_views.register('setup_fm', integrazo_fwcrm_form_initSetupFm);
}
jQuery(document).ready(integrazo_fwcrm_form_initSetupFm);

/** A short message to the person: a toast when the alerts component is there. */
function integrazo_fwcrm_form_notify(type, message) {
    if (!message) {
        return;
    }
    if (window.integrazo_fwcrm_form_alerts) {
        window.integrazo_fwcrm_form_alerts.show({ type: type, message: message });
    }
}

// The Add button (and the Edit page on load) shows the wizard in place of the Setup list.
function integrazo_fwcrm_form_showIntegrationForm() {
    jQuery("#integrazo_fwcrm_form-setup-popupOverlay").toggleClass("show");
    jQuery("#integrazo_fwcrm_form-setup-listing").toggleClass("integrazo_fwcrm_form-hidden");
    document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-wizard-toggled'));
}

// Shows the wizard in place of the Setup list. Unlike the toggle above it can be called twice without hiding it again.
function integrazo_fwcrm_form_openIntegrationForm() {
    jQuery("#integrazo_fwcrm_form-setup-popupOverlay").addClass("show");
    jQuery("#integrazo_fwcrm_form-setup-listing").addClass("integrazo_fwcrm_form-hidden");
    document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-wizard-toggled'));
}

// Freshsales fields that are set in "Additional details" (integrazo_fwcrm_form-wizard-extra.js), not in the mapping rows.
const INTEGRAZO_FWCRM_FORM_ADDL_KEYS = ['recent_note', 'note', 'tags', 'attachment'];

// The Freshsales fields of the chosen module: [name, label, type, system_mandatory, group, allowed (not locked), choices].
var productFields = [];
// The form's fields: [key, label, type, source].
var cf7Fields = [];

// ---------------------------------------------------------------------------------------------------------------
// Connection issues (a Freshsales read failed, for example the API key was rejected): said next to the connection,
// under Test connection / Edit connection, in one box that is updated in place.
// ---------------------------------------------------------------------------------------------------------------
function integrazo_fwcrm_form_showConnectionIssue(message) {
    const { __ } = wp.i18n;
    const field = jQuery('#integrazo_fwcrm_form-conn-actions').parent();
    if (!field.length) {
        integrazo_fwcrm_form_notify('failed', message);
        return;
    }
    let box = jQuery('#integrazo_fwcrm_form-conn-issue');
    if (!box.length) {
        box = jQuery('<div class="integrazo_fwcrm_form-conn-issue" id="integrazo_fwcrm_form-conn-issue" role="alert"><span></span></div>');
        field.append(box);
    }
    box.find('span').last().text(message + ' ' + __('If the problem continues, click Edit connection above and check the API key.', 'crm-integration-freshworks-any-form'));
}

function integrazo_fwcrm_form_clearConnectionIssue() {
    jQuery('#integrazo_fwcrm_form-conn-issue').remove();
}

// ---------------------------------------------------------------------------------------------------------------
// Form / connection / module
// ---------------------------------------------------------------------------------------------------------------

// Form, connection and module can be picked in any order. A new pick only invalidates the field mapping (it depends on the
// form's fields and the module's fields), so the mapping is rebuilt once all three are chosen; the other picks are kept.
function integrazo_fwcrm_form_handleFormChange() {
    jQuery('#integrazo_fwcrm_form-setup-fieldMapping-table tbody').empty();
    integrazo_fwcrm_form_setFieldsLoading(false, false);
    if (jQuery('#integrazo_fwcrm_form-setup-formName').val() && jQuery('#integrazo_fwcrm_form-setup-accountName').val() && jQuery('#integrazo_fwcrm_form-setup-moduleName').val()) {
        integrazo_fwcrm_form_handleModuleChange();
    }
}

// The connection changed. (The modules are the same for every connection - Contacts and Accounts - so nothing is loaded
// here; the fields are asked for once connection, form and module are all chosen.) `onDone(ok)` runs when it has finished.
function integrazo_fwcrm_form_handleAccountChange(onDone) {
    integrazo_fwcrm_form_clearConnectionIssue();
    document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-connection-changed'));
    jQuery('#integrazo_fwcrm_form-setup-fieldMapping-table tbody').empty();
    integrazo_fwcrm_form_setFieldsLoading(false, false);

    if (!jQuery('#integrazo_fwcrm_form-setup-accountName').val()) {
        if (onDone) { onDone(false); }
        return;
    }
    if (jQuery('#integrazo_fwcrm_form-setup-formName').val() && jQuery('#integrazo_fwcrm_form-setup-moduleName').val()) {
        integrazo_fwcrm_form_handleModuleChange();
    } else if (jQuery('#integrazo_fwcrm_form-setup-moduleName').val()) {
        // The form is not chosen yet: start loading the Freshsales fields now.
        integrazo_fwcrm_form_prefetchFields(jQuery('#integrazo_fwcrm_form-setup-accountName').val(), jQuery('#integrazo_fwcrm_form-setup-moduleName').val(), '');
    }
    if (onDone) { onDone(true); }
}

// ---------------------------------------------------------------------------------------------------------------
// Field mapping rows
// ---------------------------------------------------------------------------------------------------------------
var integrazo_fwcrm_form_fieldRequestId = 0;
// The connection|form|module whose fields are on their way: the same pick arriving twice while that request is still
// running (a repeated change event) must not send a second one.
var integrazo_fwcrm_form_fieldsInFlightKey = '';

// Whether the step 2 fields are being fetched. When a fetch ends (or is dropped) "integrazo_fwcrm_form-fields-done" fires, so
// step 1's Continue button knows when it may go on.
window.integrazo_fwcrm_form_fieldsLoading = false;
function integrazo_fwcrm_form_setFieldsLoading(isLoading, ok) {
    window.integrazo_fwcrm_form_fieldsLoading = isLoading;
    if (!isLoading) {
        document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-fields-done', { detail: { ok: !!ok } }));
    }
}

// "Refresh fields": asks Freshsales for the fields again (the same request as picking the module).
function integrazo_fwcrm_form_forceFieldsReload() {
    integrazo_fwcrm_form_fieldsInFlightKey = '';
    integrazo_fwcrm_form_cacheForget(jQuery('#integrazo_fwcrm_form-setup-accountName').val(), jQuery('#integrazo_fwcrm_form-setup-moduleName').val(), jQuery('#integrazo_fwcrm_form-setup-formName').val());
    integrazo_fwcrm_form_handleModuleChange();
    if (!window.integrazo_fwcrm_form_fieldsLoading) {
        // Nothing was asked for (not everything is chosen yet): the refresh is over at once.
        integrazo_fwcrm_form_setFieldsLoading(false, false);
    }
}

// File-upload form fields (CF7 file, WPForms file-upload, Gravity fileupload / post_image, Formidable file, Elementor upload).
// They cannot be sent as a value, so the mapping dropdowns do not list them (Additional details > Attachment does).
function integrazo_fwcrm_form_isFileFieldType(type) {
    return /file|upload|post_image/i.test(String(type || ''));
}

// The form fields a saved mapping already uses: a file field stays in the list only if the mapping uses it.
function integrazo_fwcrm_form_usedFormFieldKeys() {
    const used = {};
    if (typeof existingFieldMapping !== 'undefined' && existingFieldMapping && typeof existingFieldMapping === 'object') {
        Object.keys(existingFieldMapping).forEach((k) => {
            const info = existingFieldMapping[k];
            if (k !== 'attachment' && info && typeof info.field_value === 'string') {
                used[info.field_value] = true;
            }
        });
    }
    return used;
}

function integrazo_fwcrm_form_buildCf7Select() {
    const { __ } = wp.i18n;
    const $select = jQuery('<select class="integrazo_fwcrm_form-fm-setup-select cf7-select">');
    $select.append(jQuery('<option>').val('').text(__('Select', 'crm-integration-freshworks-any-form')));
    // "Custom value" comes first, so people notice they can type a fixed value instead of picking a form field;
    // then the form's own fields, then the system fields.
    const $customGroup = jQuery('<optgroup>').attr('label', __('Custom Value', 'crm-integration-freshworks-any-form'));
    cf7Fields.filter(f => f[0] === 'integrazo_fwcrm_form_custom_value').forEach(f => {
        $customGroup.append(jQuery('<option>').val(f[0]).text(f[1]));
    });
    $select.append($customGroup);
    const $formGroup = jQuery('<optgroup>').attr('label', __('Form Fields', 'crm-integration-freshworks-any-form'));
    const usedKeys = integrazo_fwcrm_form_usedFormFieldKeys();
    cf7Fields.filter(f => f[3] !== 'custom' && (!integrazo_fwcrm_form_isFileFieldType(f[2]) || usedKeys[f[0]])).forEach(f => {
        $formGroup.append(jQuery('<option>').val(f[0]).text(f[1]));
    });
    $select.append($formGroup);
    const $sysGroup = jQuery('<optgroup>').attr('label', __('System Fields', 'crm-integration-freshworks-any-form'));
    cf7Fields.filter(f => f[3] === 'custom' && f[0] !== 'integrazo_fwcrm_form_custom_value').forEach(f => {
        $sysGroup.append(jQuery('<option>').val(f[0]).text(f[1]));
    });
    $select.append($sysGroup);
    if (window.integrazo_fwcrm_form_skin_select) {
        window.integrazo_fwcrm_form_skin_select($select.get(0), { placeholder: __('Select form field', 'crm-integration-freshworks-any-form'), searchPlaceholder: __('Search fields…', 'crm-integration-freshworks-any-form') });
    }
    return $select;
}

// The Freshsales field dropdown of a row. Fields of the premium kinds (premium, custom, tags, attachment) are marked
// data-pro: without a licence they are locked in the dropdown (the server refuses them as well).
function integrazo_fwcrm_form_buildProductSelect() {
    const { __ } = wp.i18n;
    const $select = jQuery('<select class="integrazo_fwcrm_form-fm-setup-select product-fields-select">');
    $select.append(jQuery('<option>').val('').text(__('Select', 'crm-integration-freshworks-any-form')));
    const groups = { 'General Fields': [], 'Custom Fields': [], 'Premium Fields': [] };
    // The group names come from the server as keys; these are the labels shown.
    const groupLabels = {
        'General Fields': __('General Fields', 'crm-integration-freshworks-any-form'),
        'Custom Fields': __('Custom Fields', 'crm-integration-freshworks-any-form'),
        'Premium Fields': __('Premium Fields', 'crm-integration-freshworks-any-form')
    };
    productFields.forEach(f => { if (groups[f[4]] && !INTEGRAZO_FWCRM_FORM_ADDL_KEYS.includes(f[0])) groups[f[4]].push(f); });
    Object.keys(groups).forEach(label => {
        const fields = groups[label];
        if (fields.length === 0) {
            return;
        }
        const $g = jQuery('<optgroup>').attr('label', groupLabels[label] || label);
        fields.forEach(f => {
            const $o = jQuery('<option>').val(f[0]).text(f[1]).attr('data-type', f[2]).attr('data-sub', f[2]);
            if (!f[5]) {
                $o.attr('data-pro', '');
            }
            $g.append($o);
        });
        $select.append($g);
    });
    if (window.integrazo_fwcrm_form_skin_select) {
        window.integrazo_fwcrm_form_skin_select($select.get(0), { placeholder: __('Select Freshsales field', 'crm-integration-freshworks-any-form'), searchPlaceholder: __('Search fields…', 'crm-integration-freshworks-any-form') });
    }
    return $select;
}

// Small inline icons for the row buttons.
function integrazo_fwcrm_form_fmIcon(name) {
    switch (name) {
        case 'plus':
            return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"></path><path d="M12 5v14"></path></svg>';
        case 'minus':
            return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"></path></svg>';
        case 'lock':
            return '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>';
        default:
            return '';
    }
}

// One mandatory row (e.g. Email, Name): the Freshsales side is a locked display with a "Required" badge, never changed
// or removed. Used by the fresh load and by integrazo_fwcrm_form_setExistingMapping().
function integrazo_fwcrm_form_buildMandatoryRow(productField) {
    const { __ } = wp.i18n;
    const $cf7Td = jQuery('<td class="integrazo_fwcrm_form-setup-td">').append(integrazo_fwcrm_form_buildCf7Select());
    const $mandatorySelect = jQuery('<select class="integrazo_fwcrm_form-fm-setup-select product-fields-select">')
        .attr({ title: __('Mandatory field', 'crm-integration-freshworks-any-form'), disabled: true, 'data-badge': __('Required', 'crm-integration-freshworks-any-form') });
    $mandatorySelect.append(jQuery('<option>').val(productField[0]).text(productField[1]).attr('data-type', productField[2]).attr('data-sub', productField[2]));
    if (window.integrazo_fwcrm_form_skin_select) {
        window.integrazo_fwcrm_form_skin_select($mandatorySelect.get(0), {});
    }
    const $productTd = jQuery('<td class="integrazo_fwcrm_form-setup-td">').attr('data-ref', 'mandatory').append($mandatorySelect);
    const $btnTd = jQuery('<td class="integrazo_fwcrm_form-setup-td integrazo_fwcrm_form-fm-td-actions">')
        .append(jQuery('<button type="button" class="add-row integrazo_fwcrm_form-fm-icon-btn">').attr('title', __('Add a row below', 'crm-integration-freshworks-any-form')).html(integrazo_fwcrm_form_fmIcon('plus')).prop('disabled', true))
        .append(jQuery('<span class="integrazo_fwcrm_form-fm-icon-btn integrazo_fwcrm_form-fm-icon-btn-locked">').html(integrazo_fwcrm_form_fmIcon('lock')).attr('title', __('Mandatory field, not able to remove', 'crm-integration-freshworks-any-form')));
    return jQuery('<tr class="integrazo_fwcrm_form-fm-row">').append($cf7Td).append($productTd).append($btnTd);
}

function integrazo_fwcrm_form_buildFreeRow() {
    const { __ } = wp.i18n;
    const $btnTd = jQuery('<td class="integrazo_fwcrm_form-setup-td integrazo_fwcrm_form-fm-td-actions">')
        .append(jQuery('<button type="button" class="add-row integrazo_fwcrm_form-fm-icon-btn">').attr('title', __('Add a row below', 'crm-integration-freshworks-any-form')).html(integrazo_fwcrm_form_fmIcon('plus')))
        .append(jQuery('<button type="button" class="remove-row integrazo_fwcrm_form-fm-icon-btn integrazo_fwcrm_form-fm-icon-btn-danger">').attr('title', __('Remove this row', 'crm-integration-freshworks-any-form')).html(integrazo_fwcrm_form_fmIcon('minus')));
    return jQuery('<tr class="integrazo_fwcrm_form-fm-row">')
        .append(jQuery('<td class="integrazo_fwcrm_form-setup-td">').append(integrazo_fwcrm_form_buildCf7Select()))
        .append(jQuery('<td class="integrazo_fwcrm_form-setup-td">').append(integrazo_fwcrm_form_buildProductSelect()))
        .append($btnTd);
}

function integrazo_fwcrm_form_addRow(event) {
    // Insert the new row immediately after the current row where the add button was clicked
    jQuery(event.currentTarget).closest('tr').after(integrazo_fwcrm_form_buildFreeRow());
    // Reapply the disable function for each row's field select
    integrazo_fwcrm_form_updateOptions();
    document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-mapping-changed'));
}

// "+ Add field" under the rows: one empty row at the end, and its first dropdown is focused. It is always there (Add and Edit).
function integrazo_fwcrm_form_addFieldAtEnd() {
    const { __ } = wp.i18n;
    if (!Array.isArray(productFields) || !productFields.length) {
        integrazo_fwcrm_form_notify('failed', __('Please choose a form, a connection and a module first.', 'crm-integration-freshworks-any-form'));
        return;
    }
    integrazo_fwcrm_form_addRowWithoutEvent();
    const $row = jQuery("#integrazo_fwcrm_form-setup-fieldMapping-table tbody tr").last();
    document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-mapping-changed'));
    $row.find('.integrazo_fwcrm_form-skin-btn, select').first().trigger('focus');
}

function integrazo_fwcrm_form_addRowWithoutEvent() {
    const $newRow = integrazo_fwcrm_form_buildFreeRow();
    // Insert the new row as the last row if there are existing rows; otherwise, add it as the first row
    const tableBody = jQuery("#integrazo_fwcrm_form-setup-fieldMapping-table tbody");
    if (tableBody.find('tr').length > 0) {
        tableBody.append($newRow); // Add as last row
    } else {
        tableBody.prepend($newRow); // Add as first row if no rows exist
    }
    // Reapply the disable function for each row's field select
    integrazo_fwcrm_form_updateOptions();
}

// Function to update field options based on selections
function integrazo_fwcrm_form_updateOptions() {
    let selectedProductFields = [];

    // Get all selected values from each row
    jQuery(".product-fields-select").each(function () {
        let selectedValue = jQuery(this).val();
        if (selectedValue && selectedValue !== "attachment") {
            selectedProductFields.push(selectedValue);
        }
    });

    // Disable selected fields in each dropdown
    jQuery(".product-fields-select").each(function () {
        let currentDropdown = jQuery(this); // Reference to the current dropdown

        currentDropdown.find("option").each(function () {
            let optionValue = this.value; // Get the value of the current option
            let matchingField = productFields.find(field => field[0] === optionValue);
            if (matchingField) {
                if (!matchingField[5]) {
                    // Premium kinds without a licence: locked (the dropdown shows a PRO badge)
                    jQuery(this).attr("disabled", true).attr('data-pro', '');
                } else if (
                    selectedProductFields.includes(this.value) &&
                    this.value !== currentDropdown.val()
                ) {
                    // Already chosen in another row
                    jQuery(this).attr("disabled", true);
                } else {
                    jQuery(this).removeAttr("disabled");
                }
            }
        });
    });
    document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-options-updated'));
}

// Attach event listener to dynamically handle selection changes and add row
integrazo_fwcrm_form_once('setup-fm.mapping-rows', function () {
    jQuery(document).on("change", ".product-fields-select", function () {
        integrazo_fwcrm_form_showAllowedValues(this);
        integrazo_fwcrm_form_updateOptions();
        document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-mapping-changed'));
    });
    // "Custom value" in the form-field dropdown shows a text box for the fixed value (placed after the skinned combo).
    jQuery(document).on("change", ".cf7-select", function () {
        const { __ } = wp.i18n;
        const $anchor = window.integrazo_fwcrm_form_skinAnchor(this);
        if (jQuery(this).val() === "integrazo_fwcrm_form_custom_value") {
            if (!$anchor.nextAll('.integrazo_fwcrm_form-setup-fm-custom-wrap').length) {
                // Same editor as the Zoho plugin: a textarea plus the "{} Insert form field" button (${field} at the cursor).
                const $wrap = jQuery(
                    '<div class="integrazo_fwcrm_form-setup-fm-custom-wrap">' +
                        '<textarea class="integrazo_fwcrm_form-setup-fm-custom-input" rows="3"></textarea>' +
                        '<div class="integrazo_fwcrm_form-custom-insert">' +
                            '<button type="button" class="integrazo_fwcrm_form-insert-field-btn"></button>' +
                        '</div>' +
                    '</div>'
                );
                $wrap.find('textarea').attr('placeholder', __('Type a value. Insert form fields like ${Your Name}', 'crm-integration-freshworks-any-form'));
                $wrap.find('button').text('{} ' + __('Insert form field', 'crm-integration-freshworks-any-form'));
                $anchor.after($wrap);
            }
        } else {
            $anchor.nextAll('.integrazo_fwcrm_form-setup-fm-custom-wrap').remove();
        }
        document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-mapping-changed'));
    });
    jQuery(document).on("input", ".integrazo_fwcrm_form-setup-fm-custom-input", function () {
        document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-mapping-changed'));
    });
    jQuery(document).on("click", ".add-row", integrazo_fwcrm_form_addRow);
    jQuery(document).on("click", "#integrazo_fwcrm_form-fm-add-field", integrazo_fwcrm_form_addFieldAtEnd);
});

// A Freshsales field with a fixed list of choices shows an info icon next to its dropdown; hovering it lists the
// choices, clicking one copies it.
function integrazo_fwcrm_form_showAllowedValues(select) {
    const { __ } = wp.i18n;
    const $select = jQuery(select);
    const selectedValue = ($select.val() || '').trim();

    // Same as the Zoho plugin: the icon sits inside the dropdown's box (positioned past its right edge by CSS), so the
    // dropdown keeps its place and the row stays on one line.
    $select.parent().find('.info-icon, .popup-message').remove();

    // The Email field (Contacts) has no default values to offer (its Work / Personal / Other list is not a value to copy).
    if (selectedValue === 'emails') {
        return;
    }

    const field =productFields.find(f => Array.isArray(f) && f[0] === selectedValue);
    const values = field && Array.isArray(field[field.length - 1]) ? field[field.length - 1] : [];
    if (!values.length) {
        return;
    }

    const $numberList = jQuery('<div class="number-list">');
    values.forEach(item => {
        $numberList.append(jQuery('<div class="copy-item">').attr('data-text', item.value).text(item.value).append(' <span class="copy-icon">📋</span>'));
    });
    const $icon = jQuery('<span class="info-icon" tabindex="0" role="img"></span>')
        .attr('aria-label', __('Allowed values', 'crm-integration-freshworks-any-form'))
        .html('<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M12 16v-4"></path><path d="M12 8h.01"></path></svg>');
    const $popup = jQuery('<div class="popup-message"><p style="padding:2px;margin:0px;"><strong></strong><span></span></p></div>').hide();
    $popup.find('strong').text(__('Allowed Values:', 'crm-integration-freshworks-any-form'));
    $popup.find('span').text(' ' + __('Click to copy and use.', 'crm-integration-freshworks-any-form'));
    $popup.append($numberList);

    const $combo = $select.parent().children('.integrazo_fwcrm_form-skin-combo').first();
    if ($combo.length) {
        $combo.append($icon);
    } else {
        $select.after($icon);
    }
    $icon.after($popup);

    $icon.on('mouseenter focus', function () {
        const off = $icon.offset();
        $popup.stop(true, true).fadeIn(200);
        $popup.css({
            position: 'fixed',
            top: off.top + $icon.outerHeight() - jQuery(window).scrollTop() + 5 + 'px',
            left: (off.left + $icon.outerWidth() / 2) - ($popup.outerWidth() / 2) + 'px',
            minWidth: '150px',
            maxWidth: '300px',
            zIndex: 9999,
            textAlign: 'center'
        });
    });
    $popup.on('mouseenter', function () { $popup.stop(true, true).fadeIn(200); });
    $icon.add($popup).on('mouseleave blur', function () {
        setTimeout(function () {
            if (!$popup.is(':hover') && !$icon.is(':hover')) { $popup.fadeOut(200); }
        }, 300);
    });
}

integrazo_fwcrm_form_once('setup-fm.copy-item', function () {
    jQuery(document).on('click', '.copy-item', function () {
        const { __ } = wp.i18n;
        const text = jQuery(this).attr('data-text');
        const done = () => integrazo_fwcrm_form_notify('success', __('Copied to the clipboard.', 'crm-integration-freshworks-any-form'));
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else {
            const temp = jQuery('<input>');
            jQuery('body').append(temp);
            temp.val(text).select();
            document.execCommand('copy');
            temp.remove();
            done();
        }
    });
});

// The Freshsales fields list as the rows use it: [name, label, type, system_mandatory, group, allowed, choices].
function integrazo_fwcrm_form_readCrmFields(crm_fields) {
    return crm_fields.map(field => [
        field.name,
        field.label,
        field.type,
        field.system_mandatory,
        field.integrazo_fwcrm_form_group,
        field.integrazo_fwcrm_form_session,
        field.choices
    ]);
}

// ---------------------------------------------------------------------------------------------------------------
// Fields cache + background prefetch. The Freshsales fields of a connection/module and the fields of a form are kept for
// a few minutes, so a second pick (or Continue after the prefetch) needs no request. A prefetch only fills the cache - it
// never touches the screen - so a late answer can never overwrite a newer pick.
// ---------------------------------------------------------------------------------------------------------------
const INTEGRAZO_FWCRM_FORM_FIELDS_TTL = 10 * 60 * 1000;
var integrazo_fwcrm_form_crmFieldsCache = {};
var integrazo_fwcrm_form_formFieldsCache = {};
var integrazo_fwcrm_form_prefetching = {};

function integrazo_fwcrm_form_cacheGet(store, key) {
    const hit = store[key];
    if (hit && Date.now() - hit.time < INTEGRAZO_FWCRM_FORM_FIELDS_TTL) {
        return hit.value;
    }
    delete store[key];
    return null;
}

function integrazo_fwcrm_form_cacheSet(store, key, value) {
    store[key] = { time: Date.now(), value: value };
}

// "Refresh fields" must really ask Freshsales again.
function integrazo_fwcrm_form_cacheForget(accountId, moduleValue, formValue) {
    delete integrazo_fwcrm_form_crmFieldsCache[accountId + '|' + moduleValue];
    delete integrazo_fwcrm_form_formFieldsCache[formValue];
}

// Asks for the fields as soon as connection and module are chosen (the form may still be missing). Fills the cache only.
function integrazo_fwcrm_form_prefetchFields(accountId, moduleValue, formValue, onDone) {
    const crmKey = accountId + '|' + moduleValue;
    const needForm = !!formValue && null === integrazo_fwcrm_form_cacheGet(integrazo_fwcrm_form_formFieldsCache, formValue);
    if (!accountId || !moduleValue || (null !== integrazo_fwcrm_form_cacheGet(integrazo_fwcrm_form_crmFieldsCache, crmKey) && !needForm)) {
        return;
    }
    const inFlightKey = crmKey + '|' + (needForm ? formValue : '');
    if (integrazo_fwcrm_form_prefetching[inFlightKey]) {
        if (onDone) { integrazo_fwcrm_form_prefetching[inFlightKey].always(onDone); }
        return;
    }
    const xhr = jQuery.ajax({
        url: integrazo_fwcrm_form_field_mapping.ajax_url,
        type: 'POST',
        data: {
            action: 'integrazo_fwcrm_form_handle_request',
            account_id: accountId,
            form_value: needForm ? formValue : '',
            module_api_name: moduleValue,
            action_key: 'get_field',
            security: integrazo_fwcrm_form_field_mapping.field_mapping_nonce
        }
    });
    integrazo_fwcrm_form_prefetching[inFlightKey] = xhr;
    xhr.done(function (response) {
        if (response && response.success && response.data) {
            integrazo_fwcrm_form_cacheSet(integrazo_fwcrm_form_crmFieldsCache, crmKey, response.data.crm_fields.fields);
            if (needForm) {
                integrazo_fwcrm_form_cacheSet(integrazo_fwcrm_form_formFieldsCache, formValue, response.data.form_fields);
            }
        }
    }).always(function () {
        delete integrazo_fwcrm_form_prefetching[inFlightKey];
    });
    if (onDone) { xhr.always(onDone); }
}

// Puts the fields on the screen: the product fields, the form fields and a row for each mandatory field.
function integrazo_fwcrm_form_applyFields(crm_fields, form_fields) {
    integrazo_fwcrm_form_clearConnectionIssue();
    productFields = integrazo_fwcrm_form_readCrmFields(crm_fields);
    // Only the system mandatory fields get a row of their own to start with
    const mandatoryProductFields = crm_fields
        .filter(field => field.system_mandatory)
        .map(field => [
            field.name,
            field.label,
            field.type,
            field.system_mandatory
        ]);
    cf7Fields = form_fields.map(field => [
        field.key,
        field.label,
        field.type,
        field.source,
    ]);
    if (window.integrazo_fwcrm_form_addl) {
        window.integrazo_fwcrm_form_addl.reset(); // Additional details: its dropdowns need the fields just loaded
    }
    // Filters: the form fields are the choices of the Field dropdown
    if (typeof integrazo_fwcrm_form_addList_to_filter === 'function') {
        integrazo_fwcrm_form_addList_to_filter();
    }
    // A row for each mandatory field
    mandatoryProductFields.forEach(productField => {
        jQuery("#integrazo_fwcrm_form-setup-fieldMapping-table tbody").append(integrazo_fwcrm_form_buildMandatoryRow(productField));
        jQuery("#integrazo_fwcrm_form-setup-fieldMapping-table tbody tr:last-child .product-fields-select").trigger("change");
    });
    // Enable the "add" button only for the last row
    jQuery("#integrazo_fwcrm_form-setup-fieldMapping-table tbody tr:last-child .add-row").prop("disabled", false);
    integrazo_fwcrm_form_updateOptions();
}

// Loads the fields of the chosen module and the form (the same request as always) once connection, form and module are
// all chosen, and builds the mandatory rows. Cached fields are used at once.
function integrazo_fwcrm_form_handleModuleChange() {
    const { __ } = wp.i18n;
    const resetFields = () => {
        jQuery('#integrazo_fwcrm_form-setup-fieldMapping-table tbody').empty();
        if (window.integrazo_fwcrm_form_addl) {
            window.integrazo_fwcrm_form_addl.reset();
        }
    };

    const moduleValue = jQuery('#integrazo_fwcrm_form-setup-moduleName').val();
    const formValue = jQuery('#integrazo_fwcrm_form-setup-formName').val();
    const accountId = jQuery('#integrazo_fwcrm_form-setup-accountName').val();

    const fieldsRequestKey = [accountId, formValue, moduleValue].join('|');
    if (moduleValue && formValue && accountId && integrazo_fwcrm_form_fieldsInFlightKey === fieldsRequestKey) {
        return; // this exact request is already running; its answer fills the mapping
    }

    resetFields();
    if (!moduleValue || !formValue || !accountId) {
        ++integrazo_fwcrm_form_fieldRequestId; // drop any in-flight response
        integrazo_fwcrm_form_fieldsInFlightKey = '';
        integrazo_fwcrm_form_setFieldsLoading(false, false);
        // Connection and module are enough to start loading the Freshsales fields in the background.
        if (accountId && moduleValue) {
            integrazo_fwcrm_form_prefetchFields(accountId, moduleValue, formValue);
        }
        return;
    }

    const requestId = ++integrazo_fwcrm_form_fieldRequestId;

    // Both answers are already here (an earlier pick or the prefetch): Step 2 is ready at once.
    const cachedCrm = integrazo_fwcrm_form_cacheGet(integrazo_fwcrm_form_crmFieldsCache, accountId + '|' + moduleValue);
    const cachedForm = integrazo_fwcrm_form_cacheGet(integrazo_fwcrm_form_formFieldsCache, formValue);
    if (cachedCrm && cachedForm) {
        integrazo_fwcrm_form_applyFields(cachedCrm, cachedForm);
        integrazo_fwcrm_form_setFieldsLoading(false, true);
        return;
    }

    // A prefetch for this connection and module is still running: wait for it instead of asking twice.
    const pendingKey = accountId + '|' + moduleValue + '|';
    const pending = Object.keys(integrazo_fwcrm_form_prefetching).filter(k => k.indexOf(pendingKey) === 0);
    if (pending.length) {
        integrazo_fwcrm_form_fieldsInFlightKey = fieldsRequestKey;
        integrazo_fwcrm_form_setFieldsLoading(true);
        integrazo_fwcrm_form_prefetching[pending[0]].always(function () {
            if (requestId !== integrazo_fwcrm_form_fieldRequestId) {
                return; // another pick came in meanwhile
            }
            integrazo_fwcrm_form_fieldsInFlightKey = '';
            const crmNow = integrazo_fwcrm_form_cacheGet(integrazo_fwcrm_form_crmFieldsCache, accountId + '|' + moduleValue);
            const formNow = integrazo_fwcrm_form_cacheGet(integrazo_fwcrm_form_formFieldsCache, formValue);
            if (crmNow && formNow) {
                integrazo_fwcrm_form_applyFields(crmNow, formNow);
                integrazo_fwcrm_form_setFieldsLoading(false, true);
            } else {
                integrazo_fwcrm_form_handleModuleChange(); // the prefetch did not bring both: ask normally
            }
        });
        return;
    }

    integrazo_fwcrm_form_fieldsInFlightKey = fieldsRequestKey;
    integrazo_fwcrm_form_setFieldsLoading(true);

    jQuery.ajax({
        url: integrazo_fwcrm_form_field_mapping.ajax_url,
        type: 'POST',
        complete: function () {
            if (requestId === integrazo_fwcrm_form_fieldRequestId) {
                integrazo_fwcrm_form_fieldsInFlightKey = '';
            }
        },
        data: {
            action: 'integrazo_fwcrm_form_handle_request',
            account_id: accountId,
            form_value: formValue,
            module_api_name: moduleValue,
            action_key: "get_field",
            security: integrazo_fwcrm_form_field_mapping.field_mapping_nonce
        },
        success: function (response) {
            if (requestId !== integrazo_fwcrm_form_fieldRequestId) {
                return; // a stale answer from an earlier pick
            }
            if (response.success) {
                const crm_fields = response.data.crm_fields.fields;
                const form_fields = response.data.form_fields;
                integrazo_fwcrm_form_cacheSet(integrazo_fwcrm_form_crmFieldsCache, accountId + '|' + moduleValue, crm_fields);
                integrazo_fwcrm_form_cacheSet(integrazo_fwcrm_form_formFieldsCache, formValue, form_fields);
                integrazo_fwcrm_form_applyFields(crm_fields, form_fields);
                integrazo_fwcrm_form_setFieldsLoading(false, true);
            } else {
                resetFields();
                integrazo_fwcrm_form_setFieldsLoading(false, false);
                integrazo_fwcrm_form_showConnectionIssue(response.data.error);
            }
        },
        error: function () {
            if (requestId !== integrazo_fwcrm_form_fieldRequestId) {
                return;
            }
            resetFields();
            integrazo_fwcrm_form_setFieldsLoading(false, false);
            integrazo_fwcrm_form_notify('failed', __('A network error occurred. Please check your connection or try again later.', 'crm-integration-freshworks-any-form'));
        }
    });
}

// ---------------------------------------------------------------------------------------------------------------
// Saving
// ---------------------------------------------------------------------------------------------------------------

// The Save button while the integration is being saved: it and Back are blocked and it says "Saving…". `false`
// puts everything back (a failed save).
function integrazo_fwcrm_form_setSaving(button, isSaving) {
    const { __ } = wp.i18n;
    var panel = document.querySelector('.integrazo_fwcrm_form-wizard-panel[data-wizard-panel="3"]');
    var others = panel ? panel.querySelectorAll('[data-wizard-back]') : [];
    if (isSaving) {
        button.dataset.label = button.innerHTML;
        button.textContent = __('Saving…', 'crm-integration-freshworks-any-form');
        button.disabled = true;
        button.classList.add('integrazo_fwcrm_form-loading');
        button.setAttribute('aria-busy', 'true');
        others.forEach(function (b) { b.disabled = true; });
        return;
    }
    button.classList.remove('integrazo_fwcrm_form-loading');
    button.removeAttribute('aria-busy');
    if (button.dataset.label) {
        button.innerHTML = button.dataset.label;
    }
    others.forEach(function (b) { b.disabled = false; });
    if (typeof window.integrazo_fwcrm_form_syncStep3 === 'function') {
        window.integrazo_fwcrm_form_syncStep3();
    } else {
        button.disabled = false;
    }
}

// Marks a select that is not filled in (a skinned select shows it on its visible button).
function integrazo_fwcrm_form_markError(select, hasError) {
    if (window.integrazo_fwcrm_form_skin_set_error) {
        window.integrazo_fwcrm_form_skin_set_error(select, hasError);
    } else if (hasError) {
        select.setAttribute('style', 'border: 1px solid #ff00005e !important; box-shadow: 0 0 1px #ff00005e !important;');
    } else {
        select.removeAttribute('style');
    }
}

function integrazo_fwcrm_form_handleButtonClick(button) {
    const { __, sprintf } = wp.i18n;

    // A premium feature that is still in use cannot be saved on a Free site (the Save button is off; this stops a
    // click that got past it, and the server refuses the save as well).
    const proInUse = typeof window.integrazo_fwcrm_form_getProInUse === 'function' ? window.integrazo_fwcrm_form_getProInUse() : [];
    if (proInUse.length) {
        /* translators: %s: comma-separated premium features still in use */
        integrazo_fwcrm_form_notify('failed', sprintf(__('To save, remove the premium features still in use: %s.', 'crm-integration-freshworks-any-form'), proInUse.join(', ')));
        return;
    }

    integrazo_fwcrm_form_setSaving(button, true);
    let allFieldsFilled = true; // Flag to track if all fields are filled
    let fieldMapping = {}; // Object to store the JSON structure
    // Loop through each row in the table
    jQuery("#integrazo_fwcrm_form-setup-fieldMapping-table tbody tr").each(function () {
        // Get the select elements for Form Fields and Freshsales Fields
        let formFieldSelect = jQuery(this).find(".cf7-select");
        let crmFieldSelect = jQuery(this).find(".product-fields-select");

        // Check if formFieldSelect is "custom value" and requires an additional input
        let customInput = jQuery(this).find(".integrazo_fwcrm_form-setup-fm-custom-input");

        // Check if the current cell is marked as mandatory
        let crmFieldTd = crmFieldSelect.closest('td');

        // Validate Form Field select
        if (formFieldSelect.val() === "") {
            integrazo_fwcrm_form_markError(formFieldSelect.get(0), true);
            allFieldsFilled = false;
        } else {
            integrazo_fwcrm_form_markError(formFieldSelect.get(0), false);
        }

        // Check for "custom value" and validate the custom input field
        if (formFieldSelect.val() === "integrazo_fwcrm_form_custom_value" && customInput.length && customInput.val().trim() === "") {
            customInput.addClass('integrazo_fwcrm_form-input-error');
            allFieldsFilled = false;
        } else {
            customInput.removeClass('integrazo_fwcrm_form-input-error');
        }

        // Validate the Freshsales field select
        if (crmFieldSelect.val() === "") {
            integrazo_fwcrm_form_markError(crmFieldSelect.get(0), true);
            allFieldsFilled = false;
        } else if (crmFieldTd.data('ref') !== 'mandatory') {
            integrazo_fwcrm_form_markError(crmFieldSelect.get(0), false);
        }
    });

    // Additional details: a custom value must have its text
    if (window.integrazo_fwcrm_form_addl && window.integrazo_fwcrm_form_addl.incomplete(true)) {
        allFieldsFilled = false;
    }

    // If any field is empty, show an alert message
    if (allFieldsFilled) {

        // Loop through each row again to create the JSON structure
        jQuery("#integrazo_fwcrm_form-setup-fieldMapping-table tbody tr").each(function () {
            let formFieldSelect = jQuery(this).find(".cf7-select");
            let crmFieldSelect = jQuery(this).find(".product-fields-select");
            let customInput = jQuery(this).find(".integrazo_fwcrm_form-setup-fm-custom-input");

            let crmFieldKey = crmFieldSelect.val();
            let crmFieldType = crmFieldSelect.find("option:selected").data("type"); // Get the data-type attribute
            let fieldType = formFieldSelect.val() === "integrazo_fwcrm_form_custom_value" ? "custom field" : "form field";
            let fieldValue = formFieldSelect.val() === "integrazo_fwcrm_form_custom_value" ? customInput.val().trim() : formFieldSelect.val();

            if (crmFieldKey) {
                if (crmFieldKey === "attachment") {
                    // If key is "attachment", handle it as a list of values
                    if (!fieldMapping[crmFieldKey]) {
                        fieldMapping[crmFieldKey] = []; // Initialize as an empty list
                    }
                    // Add only the field_value to the list
                    fieldMapping[crmFieldKey].push(fieldValue);
                } else {
                    fieldMapping[crmFieldKey] = {
                        field_type: fieldType,
                        field_value: fieldValue,
                        data_type: crmFieldType // Add data-type to the mapping
                    };
                }
            }
        });
        // Additional details (Tags, Attachment) are added to the mapping; a value that was not changed is the saved one
        // untouched. The keys then follow the order of the saved mapping (new keys last), so saving an old integration
        // without a change writes the same text again.
        if (window.integrazo_fwcrm_form_addl) {
            Object.assign(fieldMapping, window.integrazo_fwcrm_form_addl.collect());
        }
        const savedOrder = (typeof setupID !== 'undefined' && setupID && typeof existingFieldMapping !== 'undefined' && existingFieldMapping) ? Object.keys(existingFieldMapping) : [];
        if (savedOrder.length) {
            const ordered = {};
            savedOrder.forEach((key) => {
                if (Object.prototype.hasOwnProperty.call(fieldMapping, key)) {
                    ordered[key] = fieldMapping[key];
                }
            });
            Object.keys(fieldMapping).forEach((key) => {
                if (!Object.prototype.hasOwnProperty.call(ordered, key)) {
                    ordered[key] = fieldMapping[key];
                }
            });
            fieldMapping = ordered;
        }
        // The Filters switch gates the whole builder: off means no filter, whatever is still typed in the rows.
        var filterToggleOn = jQuery('#integrazo_fwcrm_form-setup-filter-toggle').is(':checked');
        var filterCriteria_ = filterToggleOn ? integrazo_fwcrm_form_readFilterConditions() : null;
        if (filterCriteria_ === false) {
            integrazo_fwcrm_form_notify('failed', __('Filters are not filled. Fill in the field, condition and value of every filter, or turn Filters off.', 'crm-integration-freshworks-any-form'));
            integrazo_fwcrm_form_setSaving(button, false);
            return;
        }
        if (Array.isArray(filterCriteria_)) {
            filterCriteria_ = JSON.stringify(filterCriteria_);
        }
        var jsonOutput = JSON.stringify(fieldMapping, null, 2);
        var formName = jQuery('#integrazo_fwcrm_form-setup-formName').val();
        var accountName = jQuery('#integrazo_fwcrm_form-setup-accountName').val();
        var moduleName = jQuery('#integrazo_fwcrm_form-setup-moduleName').val();
        var actonName = jQuery('input[name="crm_action"]:checked').val();
        var integrationName = jQuery("#integrazo_fwcrm_form-setup-integrationName").val();
        if (integrationName == "" || integrationName == null) {
            jQuery("#integrazo_fwcrm_form-setup-integrationName").addClass('integrazo_fwcrm_form-input-error');
            integrazo_fwcrm_form_notify('failed', __('Some required fields are missing. Please fill in the fields highlighted in red and try saving again.', 'crm-integration-freshworks-any-form'));
            integrazo_fwcrm_form_setSaving(button, false);
            return;
        } else {
            jQuery("#integrazo_fwcrm_form-setup-integrationName").removeClass('integrazo_fwcrm_form-input-error');
        }
        //
        jQuery.ajax({
            url: integrazo_fwcrm_form_field_mapping.ajax_url, // WordPress AJAX URL
            type: 'POST',
            data: {
                action: 'integrazo_fwcrm_form_handle_request', // Action name registered in PHP
                integration_name: integrationName,
                form_value: formName,
                account_id: accountName,               // Data to send to PHP
                module_api_name: moduleName,
                field_mapping: jsonOutput,
                record_action: actonName,
                filter_Criteria: filterCriteria_,
                setup_id: typeof setupID !== 'undefined' ? setupID : null,       // Corrected key name to match convention
                action_key: "save_mapping",
                security: integrazo_fwcrm_form_field_mapping.field_mapping_nonce // Send nonce for security
            },
            success: function (response) {
                if (response.success) {
                    // The router (when it is on) returns to the Setup list in place; the saved notice shows with it.
                    if (window.integrazo_fwcrm_form_router_api && window.integrazo_fwcrm_form_router_api.afterSave()) {
                        return;
                    }
                    // Get the current URL
                    let url = new URL(window.location.href);

                    // Remove the specific parameters
                    url.searchParams.delete('action');
                    url.searchParams.delete('setup_id');
                    url.searchParams.delete('_wpnonce');

                    // Reload the page with the updated URL
                    integrazo_fwcrm_form_goTo(url.href);
                } else {
                    integrazo_fwcrm_form_setSaving(button, false);
                    integrazo_fwcrm_form_notify('failed', response.data.error);
                }
            },
            error: function () {
                integrazo_fwcrm_form_setSaving(button, false);
                integrazo_fwcrm_form_notify('failed', __('A network error occurred. Please check your connection or try again later.', 'crm-integration-freshworks-any-form'));
            }
        });
    } else {
        integrazo_fwcrm_form_setSaving(button, false);
        integrazo_fwcrm_form_notify('failed', __('Some required fields are missing. Please fill in the fields highlighted in red and try saving again.', 'crm-integration-freshworks-any-form'));
    }
}

// All page changes of the wizard go through here (a test can replace window.integrazo_fwcrm_form_navigate).
function integrazo_fwcrm_form_goTo(url) {
    if (typeof window.integrazo_fwcrm_form_navigate === 'function') {
        window.integrazo_fwcrm_form_navigate(url);
        return;
    }
    window.location.href = url;
}

// Still used by older markup; the Setup list switches integrations on and off in integrazo_fwcrm_form-setup.js.
function integrazo_fwcrm_form_toggleIntegrationStatus(integrationId, checkbox) {
    // Determine the new status based on the current checkbox state
    const isActive = checkbox.checked;

    jQuery.ajax({
        url: integrazo_fwcrm_form_field_mapping.ajax_url, // WordPress AJAX URL
        type: 'POST',
        data: {
            action: 'integrazo_fwcrm_form_integration_status', // Action name registered in PHP
            integration_id: integrationId, // Pass the integration ID
            integration_status: isActive, // Send the current status
            security: integrazo_fwcrm_form_field_mapping.field_mapping_nonce // Send nonce for security
        },
        success: function (response) {
            // The server refused (for example a premium integration on the Free version): undo the switch and say why.
            if (response && response.success === false) {
                checkbox.checked = !isActive;
                integrazo_fwcrm_form_notify('failed', response.data && response.data.message ? response.data.message : wp.i18n.__('The integration status could not be changed.', 'crm-integration-freshworks-any-form'));
            }
        },
        error: function () {
            checkbox.checked = !isActive;
        }
    });
}

// ---------------------------------------------------------------------------------------------------------------
// Edit: the saved mapping is put back on the screen (the data comes from the server in the page).
// ---------------------------------------------------------------------------------------------------------------
function integrazo_fwcrm_form_setExistingMapping() {
    const crm_fields = crmFieldList.fields;
    productFields = integrazo_fwcrm_form_readCrmFields(crm_fields);
    // Only the system mandatory fields get a row of their own to start with
    const mandatoryProductFields = crm_fields
        .filter(field => field.system_mandatory)
        .map(field => [
            field.name,
            field.label,
            field.type,
            field.system_mandatory
        ]);
    // Load form fields
    cf7Fields = formFieldList.map(field => [
        field.key,
        field.label,
        field.type,
        field.source,
    ]);
    // A row for each mandatory field
    mandatoryProductFields.forEach(productField => {
        const $newRow = integrazo_fwcrm_form_buildMandatoryRow(productField);
        jQuery("#integrazo_fwcrm_form-setup-fieldMapping-table tbody").append($newRow);
        $newRow.find(".product-fields-select").trigger("change");
    });
    // Enable the "add" button only for the last row
    jQuery("#integrazo_fwcrm_form-setup-fieldMapping-table tbody tr:last-child .add-row").prop("disabled", false);

    // Puts a saved value into a row's form-field dropdown (a custom value gets its text box).
    const fillFormField = ($formSelect, fieldType, fieldValue) => {
        if (fieldType === 'custom field') {
            $formSelect.val("integrazo_fwcrm_form_custom_value").trigger('change'); // builds the text box under the dropdown
            $formSelect.closest('td').find('.integrazo_fwcrm_form-setup-fm-custom-input').val(fieldValue || '');
        } else {
            $formSelect.val(fieldValue);
        }
    };

    Object.keys(existingFieldMapping).forEach((crmFields) => {
        if (INTEGRAZO_FWCRM_FORM_ADDL_KEYS.includes(crmFields)) {
            return; // shown in Additional details
        }
        const fieldType = existingFieldMapping[crmFields].field_type || '';
        const fieldValue = existingFieldMapping[crmFields].field_value || '';
        // Check if the field is mandatory
        const isMandatory = productFields.some(field => field[0] === crmFields && field[3]);

        if (isMandatory) {
            jQuery('.integrazo_fwcrm_form-fm-setup-select.product-fields-select').each(function () {
                // Check if the current select element has crmFields as the selected value
                if (jQuery(this).val() === crmFields) {
                    // The form-field select of the same row
                    fillFormField(jQuery(this).closest('tr').find('.integrazo_fwcrm_form-fm-setup-select.cf7-select'), fieldType, fieldValue);
                }
            });
        } else {
            // A saved field that is not mandatory gets a row of its own
            integrazo_fwcrm_form_addRowWithoutEvent();
            const lastRow = jQuery("#integrazo_fwcrm_form-setup-fieldMapping-table tbody").find('tr').last();
            lastRow.find('.product-fields-select').val(crmFields).trigger("change");
            fillFormField(lastRow.find('.cf7-select'), fieldType, fieldValue);
        }
    });
    // Tags and Attachment are in Additional details; it opens when the integration saved any of them.
    if (window.integrazo_fwcrm_form_addl) {
        window.integrazo_fwcrm_form_addl.load(existingFieldMapping);
    }
    // Filters: the Field dropdown, then the saved conditions
    if (typeof integrazo_fwcrm_form_addList_to_filter === 'function') {
        integrazo_fwcrm_form_addList_to_filter();
        if (typeof filterCriteria !== 'undefined' && filterCriteria) {
            integrazo_fwcrm_form_createFilterUI(filterCriteria);
        }
    }
    integrazo_fwcrm_form_updateOptions();
    integrazo_fwcrm_form_refreshSkins();
    document.dispatchEvent(new CustomEvent('integrazo_fwcrm_form-mapping-changed'));
    integrazo_fwcrm_form_setFieldsLoading(false, true);
}

// A value set in code with .val() does not tell the skinned dropdowns; their visible labels are brought up to date.
function integrazo_fwcrm_form_refreshSkins() {
    if (!window.integrazo_fwcrm_form_skin_refresh) {
        return;
    }
    jQuery('#integrazo_fwcrm_form-setup-popupOverlay select').each(function () {
        if (this.dataset.integrazo_fwcrm_formSkinned === '1') {
            window.integrazo_fwcrm_form_skin_refresh(this);
        }
    });
}
