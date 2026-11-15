let isFilterVisible = false;

const INTEGRAZO_FWCRM_FORM_FILTER_ADD_ICON = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="M12 5v14"></path></svg>';
const INTEGRAZO_FWCRM_FORM_FILTER_REMOVE_ICON = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path></svg>';

// File uploads (incl. a Gravity post image) have nothing to compare in a filter: they are not offered in the field list.
function integrazo_fwcrm_form_isFilterFileType(type) {
    return /file|upload|post_image/i.test(String(type || ''));
}

function integrazo_fwcrm_form_skinFilterSelect(selectEl, placeholder) {
    const { __ } = wp.i18n;
    if (window.integrazo_fwcrm_form_skin_select) {
        window.integrazo_fwcrm_form_skin_select(selectEl, { placeholder: placeholder, searchPlaceholder: __('Search…', 'crm-integration-freshworks-any-form') });
    }
}

function integrazo_fwcrm_form_addList_to_filter() {
    const { __ } = wp.i18n;
    integrazo_fwcrm_form_clearAll();
    // Determine the fields source
    const fields = cf7Fields && cf7Fields.length > 0 ? cf7Fields : (typeof formFieldList !== 'undefined' ? formFieldList : []);

    if (!fields || fields.length === 0) {
        return;
    }

    // Target the <select> element
    const selectElement = document.querySelector('.integrazo_fwcrm_form-setup-filter-field');

    if (!selectElement) {
        return;
    }

    // Populate the <select> with additional options
    fields.forEach(row => {
        const value = row[0].toString();
        const displayName = row[1];

        // Skip rows where value starts with "integrazo_fwcrm_form_"
        const rowType = Array.isArray(row) ? row[2] : (row && row.type);
        if (!value.startsWith("integrazo_fwcrm_form_") && !integrazo_fwcrm_form_isFilterFileType(rowType)) {
            // Check if the option already exists
            const existingOption = Array.from(selectElement.options).find(option => option.value === value);

            if (!existingOption) {
                const option = document.createElement('option');
                option.value = value; // Set the value
                option.textContent = displayName; // Set the display text
                selectElement.appendChild(option); // Add the option to the <select>
            }
        }
    });

    integrazo_fwcrm_form_skinFilterSelect(selectElement, __('Select field', 'crm-integration-freshworks-any-form'));
}



function integrazo_fwcrm_form_setFilterVisible(visible) {
    const filterContent = document.querySelector('.integrazo_fwcrm_form-setup-filter-content');
    const toggle = document.getElementById('integrazo_fwcrm_form-setup-filter-toggle');
    if (filterContent) {
        filterContent.style.display = visible ? 'block' : 'none';
    }
    if (toggle) {
        toggle.checked = visible;
    }
    isFilterVisible = visible;
}

function integrazo_fwcrm_form_toggleFilterArea() {
    integrazo_fwcrm_form_setFilterVisible(!isFilterVisible);
}

function integrazo_fwcrm_form_addFilter(element) {
    const { __ } = wp.i18n;
    const filterGroup = element.closest('.integrazo_fwcrm_form-setup-filter-group');
    const filterRow = filterGroup.querySelector('.integrazo_fwcrm_form-setup-filter-row').cloneNode(true);

    // The clone carries over the skin UI's markup/dataset flag but not its
    // event listeners - strip it so each select gets a fresh, working skin.
    filterRow.querySelectorAll('.integrazo_fwcrm_form-skin-combo').forEach(el => el.remove());
    filterRow.querySelectorAll('select').forEach(sel => {
        delete sel.dataset.integrazo_fwcrm_formSkinned;
        sel.classList.remove('integrazo_fwcrm_form-skin-native');
        sel.style.display = '';
    });

    // Reset the values of the cloned row and clear any red borders
    filterRow.querySelectorAll('.integrazo_fwcrm_form-setup-filter-field, .integrazo_fwcrm_form-setup-filter-condition, .integrazo_fwcrm_form-setup-filter-value').forEach(input => {
        input.value = "";
        input.style.border = ""; // Clear the red border
        if (input.tagName === "SELECT") {
            input.selectedIndex = 0;
        }
    });

    // Clear red borders from all rows' inputs and selects
    filterGroup.querySelectorAll('input, select').forEach(el => {
        el.style.border = ""; // Remove red border
    });
    filterGroup.querySelectorAll('.integrazo_fwcrm_form-skin-combo').forEach(el => el.classList.remove('integrazo_fwcrm_form-skin-error'));

    // Add logic dropdown between rows
    const logicRow = document.createElement('div');
    logicRow.classList.add('integrazo_fwcrm_form-setup-filter-logic-row');
    logicRow.innerHTML = `
        <select class="integrazo_fwcrm_form-setup-filter-logic-select integrazo_fwcrm_form-input">
            <option value="AND">AND</option>
            <option value="OR">OR</option>
        </select>
    `;

    // Append the new filter row and logic row
    const lastRow = element.closest('.integrazo_fwcrm_form-setup-filter-row');
    lastRow.after(logicRow, filterRow);

    integrazo_fwcrm_form_skinFilterSelect(filterRow.querySelector('.integrazo_fwcrm_form-setup-filter-field'), __('Select field', 'crm-integration-freshworks-any-form'));
    integrazo_fwcrm_form_skinFilterSelect(filterRow.querySelector('.integrazo_fwcrm_form-setup-filter-condition'), __('Choose condition', 'crm-integration-freshworks-any-form'));
}


function integrazo_fwcrm_form_removeFilter(element) {
    const { __ } = wp.i18n;
    const filterGroup = element.closest('.integrazo_fwcrm_form-setup-filter-group');
    const filterRow = element.closest('.integrazo_fwcrm_form-setup-filter-row');

    if (filterGroup.querySelectorAll('.integrazo_fwcrm_form-setup-filter-row').length > 1) {
        const logicRow = filterRow.previousElementSibling?.classList.contains('integrazo_fwcrm_form-setup-filter-logic-row')
            ? filterRow.previousElementSibling
            : filterRow.nextElementSibling?.classList.contains('integrazo_fwcrm_form-setup-filter-logic-row')
            ? filterRow.nextElementSibling
            : null;

        // Remove logic row if it exists
        if (logicRow) logicRow.remove();
        filterRow.remove();
    } else {
        if (window.integrazo_fwcrm_form_alerts) {
            window.integrazo_fwcrm_form_alerts.show({ type: 'failed', message: __('At least one filter is required.', 'crm-integration-freshworks-any-form') });
        }
    }
}

function integrazo_fwcrm_form_clearAll() {
    const { __ } = wp.i18n;
    const fields = cf7Fields && cf7Fields.length > 0 ? cf7Fields : (typeof formFieldList !== 'undefined' ? formFieldList : []);

    if (!fields || fields.length === 0) {
        return;
    }
    const filterGroupContainer = document.getElementById('integrazo_fwcrm_form-setup-filter-group-container');

    // Reset filter container to only one row
    const $filterGroup = document.createElement('div');
    $filterGroup.className = 'integrazo_fwcrm_form-setup-filter-group';
    const $filterRow = document.createElement('div');
    $filterRow.className = 'integrazo_fwcrm_form-setup-filter-row';

    const $fieldSelect = document.createElement('select');
    $fieldSelect.className = 'integrazo_fwcrm_form-setup-filter-field';
    const $defaultOpt = document.createElement('option');
    $defaultOpt.value = '';
    $defaultOpt.disabled = true;
    $defaultOpt.selected = true;
    $defaultOpt.textContent = __('Select Field', 'crm-integration-freshworks-any-form');
    $fieldSelect.appendChild($defaultOpt);
    fields.filter(field => !field[0].toString().startsWith('integrazo_fwcrm_form_') && !integrazo_fwcrm_form_isFilterFileType(field[2])).forEach(field => {
        const opt = document.createElement('option');
        opt.value = field[0];
        opt.textContent = field[1];
        $fieldSelect.appendChild(opt);
    });

    const $condSelect = document.createElement('select');
    $condSelect.className = 'integrazo_fwcrm_form-setup-filter-condition';
    [
        ['', __('Choose Condition', 'crm-integration-freshworks-any-form'), true],
        ['contains', __('Contains', 'crm-integration-freshworks-any-form')],
        ['not_contains', __('Does Not Contain', 'crm-integration-freshworks-any-form')],
        ['equals', __('Equals', 'crm-integration-freshworks-any-form')],
        ['not_equals', __('Does Not Equal', 'crm-integration-freshworks-any-form')],
        ['starts_with', __('Starts With', 'crm-integration-freshworks-any-form')],
        ['ends_with', __('Ends With', 'crm-integration-freshworks-any-form')],
        ['greater_than', __('Greater Than', 'crm-integration-freshworks-any-form')],
        ['less_than', __('Less Than', 'crm-integration-freshworks-any-form')],
        ['is_empty', __('Is Empty', 'crm-integration-freshworks-any-form')],
        ['is_not_empty', __('Is Not Empty', 'crm-integration-freshworks-any-form')],
    ].forEach(([val, label, disabled]) => {
        const opt = document.createElement('option');
        opt.value = val;
        opt.textContent = label;
        if (disabled) { opt.disabled = true; opt.selected = true; }
        $condSelect.appendChild(opt);
    });

    const $valueInput = document.createElement('input');
    $valueInput.type = 'text';
    $valueInput.className = 'integrazo_fwcrm_form-setup-filter-value';
    $valueInput.placeholder = __('Enter value', 'crm-integration-freshworks-any-form');

    const $actions = document.createElement('div');
    $actions.className = 'integrazo_fwcrm_form-setup-filter-actions';
    const $addBtn = document.createElement('button');
    $addBtn.type = 'button';
    $addBtn.className = 'integrazo_fwcrm_form-setup-filter-add-icon';
    $addBtn.title = __('Add condition', 'crm-integration-freshworks-any-form');
    $addBtn.innerHTML = INTEGRAZO_FWCRM_FORM_FILTER_ADD_ICON;
    const $removeBtn = document.createElement('button');
    $removeBtn.type = 'button';
    $removeBtn.className = 'integrazo_fwcrm_form-setup-filter-close-icon';
    $removeBtn.title = __('Remove condition', 'crm-integration-freshworks-any-form');
    $removeBtn.innerHTML = INTEGRAZO_FWCRM_FORM_FILTER_REMOVE_ICON;
    $actions.appendChild($addBtn);
    $actions.appendChild($removeBtn);

    $filterRow.appendChild($fieldSelect);
    $filterRow.appendChild($condSelect);
    $filterRow.appendChild($valueInput);
    $filterRow.appendChild($actions);
    $filterGroup.appendChild($filterRow);

    filterGroupContainer.innerHTML = '';
    filterGroupContainer.appendChild($filterGroup);

    integrazo_fwcrm_form_skinFilterSelect($fieldSelect, __('Select field', 'crm-integration-freshworks-any-form'));
    integrazo_fwcrm_form_skinFilterSelect($condSelect, __('Choose condition', 'crm-integration-freshworks-any-form'));
}

function integrazo_fwcrm_form_readFilterConditions() {
    const filterGroup = document.querySelector('.integrazo_fwcrm_form-setup-filter-group');
    const filterRows = filterGroup.querySelectorAll('.integrazo_fwcrm_form-setup-filter-row');
    const logicRows = filterGroup.querySelectorAll('.integrazo_fwcrm_form-setup-filter-logic-row');

    const result = [];
    let hasErrors = false; // Track if any errors occur
    
    // Check if there is exactly one row
    if (filterRows.length === 1) {
        const row = filterRows[0];
        const fieldElement = row.querySelector('.integrazo_fwcrm_form-setup-filter-field');
        const conditionElement = row.querySelector('.integrazo_fwcrm_form-setup-filter-condition');
        const valueElement = row.querySelector('.integrazo_fwcrm_form-setup-filter-value');

        const field = fieldElement ? fieldElement.value.trim() : null;
        const condition = conditionElement ? conditionElement.value.trim() : null;
        const value = valueElement ? valueElement.value.trim() : '';

        // If the single row is completely empty, return an empty array
        if (!field && !condition && !value) {
            return null;
        }
    }

    // Iterate through filter rows and logic rows
    filterRows.forEach((row, index) => {
        const fieldElement = row.querySelector('.integrazo_fwcrm_form-setup-filter-field');
        const conditionElement = row.querySelector('.integrazo_fwcrm_form-setup-filter-condition');
        const valueElement = row.querySelector('.integrazo_fwcrm_form-setup-filter-value');

        const field = fieldElement ? fieldElement.value.trim() : null;
        const condition = conditionElement ? conditionElement.value.trim() : null;
        const value = valueElement ? valueElement.value.trim() : '';

        // Highlight missing fields (the select itself is hidden once
        // skinned, so the error is mirrored onto the visible skin button).
        if (!field) {
            if (window.integrazo_fwcrm_form_skin_set_error) { window.integrazo_fwcrm_form_skin_set_error(fieldElement, true); } else { fieldElement.style.border = '0.5px solid red'; }
            hasErrors = true;
        } else if (window.integrazo_fwcrm_form_skin_set_error) {
            window.integrazo_fwcrm_form_skin_set_error(fieldElement, false);
        } else {
            fieldElement.style.border = '';
        }

        if (!condition) {
            if (window.integrazo_fwcrm_form_skin_set_error) { window.integrazo_fwcrm_form_skin_set_error(conditionElement, true); } else { conditionElement.style.border = '0.5px solid red'; }
            hasErrors = true;
        } else if (window.integrazo_fwcrm_form_skin_set_error) {
            window.integrazo_fwcrm_form_skin_set_error(conditionElement, false);
        } else {
            conditionElement.style.border = '';
        }

        if (!value) {
            valueElement.style.border = '0.5px solid red';
            hasErrors = true;
        } else {
            valueElement.style.border = '';
        }

        // Determine logic value for this row (if not the last row)
        let logic = null;
        if (index < logicRows.length) {
            const logicSelect = logicRows[index].querySelector('.integrazo_fwcrm_form-setup-filter-logic-select');
            logic = logicSelect ? logicSelect.value.trim() : null;

            // Highlight missing logic
            if (!logic) {
                logicSelect.style.border = '0.5px solid red';
                hasErrors = true;
            } else {
                logicSelect.style.border = '';
            }
        }

        // Add valid row to the result
        if (field && condition && value) {
            result.push({
                field,
                condition,
                value,
                logic,
            });
        }
    });

    // If any errors exist, return false
    if (hasErrors) {
        return false;
    }

    // Return the valid result if no errors
    return result;
}





function integrazo_fwcrm_form_createFilterUI(filterList) {
    const { __ } = wp.i18n;
    try {
        // Parse the string into a JavaScript object
        if (typeof filterList === 'string') {
            filterList = JSON.parse(filterList);
        }

        // Ensure filterList is now an array
        if (!Array.isArray(filterList)) {
            return;
        }

        const filterGroupContainer = document.querySelector('.integrazo_fwcrm_form-setup-filter-group');
        const filterTemplate = document.querySelector('.integrazo_fwcrm_form-setup-filter-row');

        if (!filterGroupContainer || !filterTemplate) {
            return;
        }
        // Clone the template row including the options
        const rowTemplate = filterTemplate.cloneNode(true);
        rowTemplate.style.display = ''; // Make the row visible
        // Strip any skin UI the template already picked up - each clone
        // below gets its own fresh skin instead (see integrazo_fwcrm_form_addFilter()).
        rowTemplate.querySelectorAll('.integrazo_fwcrm_form-skin-combo').forEach(el => el.remove());
        rowTemplate.querySelectorAll('select').forEach(sel => {
            delete sel.dataset.integrazo_fwcrm_formSkinned;
            sel.classList.remove('integrazo_fwcrm_form-skin-native');
            sel.style.display = '';
        });

        // Ensure dropdown options are cloned
        const fieldSelectTemplate = rowTemplate.querySelector('.integrazo_fwcrm_form-setup-filter-field');
        const conditionSelectTemplate = rowTemplate.querySelector('.integrazo_fwcrm_form-setup-filter-condition');

        // Clear existing UI
        filterGroupContainer.innerHTML = '';

        // Use the cloned template for all rows
        filterList.forEach((filter, index) => {
            const filterRow = rowTemplate.cloneNode(true); // Clone the row template

            // Manually clone and append options for the first dropdown
            const fieldSelect = filterRow.querySelector('.integrazo_fwcrm_form-setup-filter-field');
            if (fieldSelectTemplate && fieldSelect) {
                fieldSelect.innerHTML = fieldSelectTemplate.innerHTML; // Copy options
                // A saved condition on a field the list does not offer (a file upload): kept, so the saved filter is not lost.
                if (filter.field && !Array.from(fieldSelect.options).some(o => o.value === String(filter.field))) {
                    const known = (typeof cf7Fields !== 'undefined' ? cf7Fields : []).find(r => String(r[0]) === String(filter.field));
                    const extra = document.createElement('option');
                    extra.value = filter.field;
                    extra.textContent = known ? known[1] : filter.field;
                    fieldSelect.appendChild(extra);
                }
                fieldSelect.value = filter.field || '';
            }

            // Manually clone and append options for the second dropdown
            const conditionSelect = filterRow.querySelector('.integrazo_fwcrm_form-setup-filter-condition');
            if (conditionSelectTemplate && conditionSelect) {
                conditionSelect.innerHTML = conditionSelectTemplate.innerHTML; // Copy options
                conditionSelect.value = filter.condition || '';
            }

            // Populate value input
            const valueInput = filterRow.querySelector('.integrazo_fwcrm_form-setup-filter-value');
            if (valueInput) {
                valueInput.value = filter.value || '';
            }

            // Add the updated row to the container
            filterGroupContainer.appendChild(filterRow);

            integrazo_fwcrm_form_skinFilterSelect(fieldSelect, __('Select field', 'crm-integration-freshworks-any-form'));
            integrazo_fwcrm_form_skinFilterSelect(conditionSelect, __('Choose condition', 'crm-integration-freshworks-any-form'));

            // Add logic row if not the last filter
            if (index < filterList.length - 1) {
                const logicRow = document.createElement('div');
                logicRow.className = 'integrazo_fwcrm_form-setup-filter-logic-row';
                logicRow.innerHTML = `
                    <select class="integrazo_fwcrm_form-setup-filter-logic-select integrazo_fwcrm_form-input">
                        <option value="AND" ${filter.logic === 'AND' ? 'selected' : ''}>AND</option>
                        <option value="OR" ${filter.logic === 'OR' ? 'selected' : ''}>OR</option>
                    </select>
                `;
                filterGroupContainer.appendChild(logicRow);
            }
            integrazo_fwcrm_form_setFilterVisible(true);
        });
    } catch (error) {
        // Invalid or missing filter data: nothing to restore.
    }
}

// Delegated click handling for the filter builder (covers the server-rendered
// row and any rows added/cloned later by integrazo_fwcrm_form_addFilter/integrazo_fwcrm_form_clearAll).
document.addEventListener('click', function (e) {
    var addBtn = e.target.closest('.integrazo_fwcrm_form-setup-filter-add-icon');
    if (addBtn) {
        integrazo_fwcrm_form_addFilter(addBtn);
        return;
    }

    var removeBtn = e.target.closest('.integrazo_fwcrm_form-setup-filter-close-icon');
    if (removeBtn) {
        integrazo_fwcrm_form_removeFilter(removeBtn);
        return;
    }

    var clearAllBtn = e.target.closest('.integrazo_fwcrm_form-setup-filter-clear-all');
    if (clearAllBtn) {
        integrazo_fwcrm_form_clearAll();
    }
});

// Filters card: a toggle switch (matching the design) shows/hides the
// filter builder instead of the old collapsible-arrow header.
document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'integrazo_fwcrm_form-setup-filter-toggle') {
        integrazo_fwcrm_form_setFilterVisible(e.target.checked);
    }
});

// Per-view init (safe to call again): the two handlers above are bind-once
// (delegated, bound when this file loads). All that is per view is the "is the
// filter builder showing" flag, which must follow the toggle of the view that
// is on the page (a new view starts with the toggle off).
function integrazo_fwcrm_form_initSetupFilter() {
    const toggle = document.getElementById('integrazo_fwcrm_form-setup-filter-toggle');
    isFilterVisible = !!(toggle && toggle.checked);
}

if (window.integrazo_fwcrm_form_views) {
    window.integrazo_fwcrm_form_views.register('setup_filter', integrazo_fwcrm_form_initSetupFilter);
}

