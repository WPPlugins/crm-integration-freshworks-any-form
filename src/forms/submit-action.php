<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

// Check if the class already exists to avoid redeclaration.
if (!class_exists('integrazo_fwcrm_form_FormSubmit')) {
    class integrazo_fwcrm_form_FormSubmit
    {
        // Module execution order, same approach as the Zoho CRM plugin: parent objects first. Unknown modules run last (99).
        private $module_priority = [
            'sales_accounts' => 1,
            'contacts' => 2,
            'deals' => 3,
        ];

        private function sort_by_module_priority($field_mapping_list)
        {
            if (!is_array($field_mapping_list)) {
                return $field_mapping_list;
            }
            usort($field_mapping_list, function ($a, $b) {
                $priority_a = $this->module_priority[$a->module_name] ?? 99;
                $priority_b = $this->module_priority[$b->module_name] ?? 99;
                if ($priority_a !== $priority_b) {
                    return $priority_a - $priority_b;
                }
                // Tie: integration_id ascending, so the order is stable on PHP 7 and 8.
                return (int) $a->integration_id - (int) $b->integration_id;
            });
            return $field_mapping_list;
        }

        public function __construct()
        {
            // Hook for Contact Form 7 submissions
            add_action('wpcf7_mail_sent', [$this, 'process_cf7_submission']);

            // Hook for WPForms submissions
            add_action('wpforms_process_complete', [$this, 'process_wpforms_submission'], 10, 4);

            // Hook for Gravity Forms submissions
            add_action('gform_after_submission', [$this, 'process_gravityform_submission'], 10, 2);

            // Add the Formidable Forms submission hook
            add_action('frm_after_create_entry', [$this, 'process_formidable_submission'], 10, 2);

            // Add Everest Forms submission hook
            add_action('elementor_pro/forms/new_record', [$this, 'process_elementor_form_submission'], 10, 2);
        }

        /**
         * Recursively sanitize user-supplied form data before it is logged
         * or passed to downstream consumers. Strips tags and dangerous chars
         * from every scalar value while preserving the data structure.
         *
         * @param mixed $data Scalar, array, or object.
         * @return mixed Sanitized copy with the same shape.
         */
        private function sanitize_recursive($data)
        {
            if (is_array($data)) {
                $sanitized = [];
                foreach ($data as $key => $value) {
                    $clean_key = is_string($key) ? sanitize_text_field($key) : $key;
                    $sanitized[$clean_key] = $this->sanitize_recursive($value);
                }
                return $sanitized;
            }

            if (is_object($data)) {
                $sanitized = new stdClass();
                foreach (get_object_vars($data) as $key => $value) {
                    $clean_key = is_string($key) ? sanitize_text_field($key) : $key;
                    $sanitized->$clean_key = $this->sanitize_recursive($value);
                }
                return $sanitized;
            }

            if (is_string($data)) {
                return sanitize_text_field($data);
            }

            // Numbers, booleans, null — return as-is.
            return $data;
        }

        /**
         * Licence handling that belongs to every form submission: the independent licence re-check (when due, after the
         * visitor's response) and, without a valid licence, the pause of integrations that use Pro features.
         */
        private function license_sweep($field_mapping_db)
        {
            integrazo_fwcrm_form_License_Check::maybe_run('submission');
            if (!integrazo_fwcrm_form_is_valid_key()) {
                $field_mapping_db->block_field_mapping();
            }
        }

        /**
         * Local files (inside the uploads directory) for a value mapped to "attachment": a path, a URL under the uploads
         * URL, a list of them, a JSON array of URLs (Gravity Forms), a newline list (WPForms) or a comma list (Elementor).
         * Nothing is ever fetched from a URL; anything that is not an existing file in uploads is dropped.
         *
         * @param mixed $value Value from the form handler.
         * @return string[]
         */
        private function resolve_upload_paths($value)
        {
            $found = [];
            if (is_array($value)) {
                foreach ($value as $item) {
                    $found = array_merge($found, $this->resolve_upload_paths($item));
                }
                return array_values(array_unique($found));
            }
            if (!is_string($value)) {
                return [];
            }
            $value = trim($value);
            // A Gravity Forms post image is "url|:|title|:|caption|:|description": the file is the part before the first |:|.
            if (false !== strpos($value, '|:|')) {
                $value = trim(explode('|:|', $value, 2)[0]);
            }
            if ('' === $value) {
                return [];
            }
            if ('[' === $value[0]) {
                $json = json_decode($value, true);
                if (is_array($json)) {
                    return $this->resolve_upload_paths($json);
                }
            }
            $single = $this->resolve_one_upload($value);
            if (null !== $single) {
                return [$single];
            }
            foreach (preg_split('/\r\n|\r|\n|\s,\s|,/', $value) as $token) {
                $path = $this->resolve_one_upload(trim($token));
                if (null !== $path) {
                    $found[] = $path;
                }
            }
            return array_values(array_unique($found));
        }

        /**
         * Local files of the upload fields of the submission being processed: field key => string[] of real paths inside
         * the uploads directory. The form values themselves stay as the form plugin gave them (text mappings and the
         * Logs show what they always showed); only the attachment mapping uses these paths.
         */
        private $upload_paths = [];

        /**
         * Local file paths of a WPForms file-upload field: value_raw[n]['value'] (modern field) or the newline-separated
         * 'value' (classic field). Only files inside the uploads directory are returned; nothing is fetched from a URL.
         *
         * @param array $field One entry of the $fields array given to wpforms_process_complete.
         * @return string[]
         */
        private function wpforms_upload_local_paths($field)
        {
            $urls = [];
            if (!empty($field['value_raw']) && is_array($field['value_raw'])) {
                foreach ($field['value_raw'] as $file) {
                    if (is_array($file) && !empty($file['value'])) {
                        $urls[] = (string) $file['value'];
                    }
                }
            }
            if (empty($urls) && !empty($field['value']) && is_string($field['value'])) {
                $urls = preg_split('/\r\n|\r|\n/', $field['value']);
            }
            $paths = [];
            foreach ($urls as $url) {
                $path = $this->upload_url_to_local_path(trim((string) $url));
                if (null !== $path) {
                    $paths[] = $path;
                }
            }
            return $paths;
        }

        /**
         * Local paths of an Elementor Pro upload field. Prefers raw_value (the file paths Elementor stores, joined by
         * " , "); falls back to converting the URLs in value. Only files inside the uploads directory are returned.
         *
         * @return string[]
         */
        private function elementor_upload_local_paths($field)
        {
            $paths = [];
            $raw   = isset($field['raw_value']) ? $field['raw_value'] : '';
            $raw   = is_array($raw) ? $raw : explode(',', (string) $raw);
            foreach ($raw as $path) {
                $path = integrazo_fwcrm_form_API::existing_upload_file(trim((string) $path));
                if (null !== $path) {
                    $paths[] = $path;
                }
            }
            if (!empty($paths)) {
                return $paths;
            }
            $value = isset($field['value']) ? $field['value'] : '';
            $urls  = is_array($value) ? $value : explode(',', (string) $value);
            foreach ($urls as $url) {
                $path = $this->upload_url_to_local_path(trim((string) $url));
                if (null !== $path) {
                    $paths[] = $path;
                }
            }
            return $paths;
        }

        /**
         * Path of a Formidable Forms file (attachment id). Images keep using their original file; every other file type
         * (PDF, documents...) uses the attached file.
         *
         * @return string|false
         */
        private function formidable_file_path($attachment_id)
        {
            $attachment_id = (int) $attachment_id;
            if ($attachment_id <= 0) {
                return false;
            }
            $path = wp_get_original_image_path($attachment_id);
            if (!$path) {
                $path = get_attached_file($attachment_id);
            }
            return $path ? $path : false;
        }

        /** One path or URL to the real file in the uploads directory, or null. */
        private function resolve_one_upload($item)
        {
            if ('' === $item) {
                return null;
            }
            $path = integrazo_fwcrm_form_API::existing_upload_file($item);
            return null !== $path ? $path : $this->upload_url_to_local_path($item);
        }

        /** Maps a URL under the uploads base URL to the real file in the uploads directory, or null. */
        private function upload_url_to_local_path($url)
        {
            $upload = wp_get_upload_dir();
            if (!empty($upload['error']) || empty($upload['baseurl']) || empty($upload['basedir'])) {
                return null;
            }
            // Ignore the scheme (http/https) and any query string or fragment.
            $url      = preg_replace('/[?#].*$/', '', preg_replace('#^https?:#i', '', $url));
            $base_url = rtrim(preg_replace('#^https?:#i', '', $upload['baseurl']), '/') . '/';
            if (stripos($url, $base_url) !== 0) {
                return null;
            }
            $relative = rawurldecode(substr($url, strlen($base_url)));
            if ('' === $relative || strpos($relative, "\0") !== false) {
                return null;
            }
            return integrazo_fwcrm_form_API::existing_upload_file(wp_normalize_path($upload['basedir']) . '/' . $relative);
        }

        /** The error code of an API reply: top-level "code", else the one inside create_error_response(), else null. */
        private function error_code_of($response)
        {
            if (is_array($response)) {
                if (isset($response['code']) && is_string($response['code'])) {
                    return $response['code'];
                }
                if (isset($response['data'][0]['code']) && is_string($response['data'][0]['code'])) {
                    return $response['data'][0]['code'];
                }
            }
            return null;
        }

        private function create_error_response($error_code, $api_response = null)
        {
            return [
                'data' => [
                    [
                        'status' => 'error',
                        'code' => $error_code,
                        'api_response' => $api_response !== null ? $api_response : null,
                    ],
                ],
            ];
        }

        // Main processing function for form submissions
        public function process_form_submission($data, $crm_data, $field_mapping_details, $apply_filter = true)
        {
            try {
                // Filters: a submission that does not match the integration's conditions is not sent (it is logged as skipped).
                if ($apply_filter && !$this->is_test_run && !$this->passes_filter($data, $field_mapping_details)) {
                    return ['skipped_by_filter' => true];
                }
                // Retrieve account details and access token
                $integrazo_fwcrm_form_accountDBInstance = new integrazo_fwcrm_form_Account_Table();
                $account_id = $field_mapping_details->account_id;
                $account_details = $integrazo_fwcrm_form_accountDBInstance->get_single_account_data($account_id);
                if ($account_details) {
                    $instance = new integrazo_fwcrm_form_API($account_details["instance_url"], $account_details["api_key"], $account_id);

                    // Perform the CRM action based on record_action setting
                    return $this->handle_crm_action($instance, $crm_data, $field_mapping_details);
                }

                return $this->create_error_response('ACCOUNT_NOT_FOUND');
            } catch (Throwable $e) {
                return $this->create_error_response('INVALID_DATA');
            }
        }

        // Function to process Contact Form 7 submissions
        public function process_cf7_submission($contact_form)
        {
            $integrazo_fwcrm_form_fieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();

            try {
                // Retrieve form ID and group ID
                $form_id = $contact_form->id();
                $form_group_id = 1; // Adjust if needed

                // Get the submission instance
                $submission = WPCF7_Submission::get_instance();
                if ($submission) {
                    $this->license_sweep($integrazo_fwcrm_form_fieldMappingDBInstance);
                    // Fetch field mappings from the database
                    $field_mapping_list = $integrazo_fwcrm_form_fieldMappingDBInstance->get_mapping_by_id($form_id, $form_group_id);

                    // Retrieve submitted form data
                    $form_data = $submission->get_posted_data();
                    $uploaded_files = $submission->uploaded_files();

                    // Include uploaded file paths in form data
                    if (!empty($uploaded_files)) {
                        foreach ($uploaded_files as $field_name => $file_path) {
                            if (isset($form_data[$field_name])) {
                                $form_data[$field_name] = $file_path;
                            }
                        }
                    }
                    // Process each field mapping
                    if (!empty($field_mapping_list)) {
                        $field_mapping_list = $this->sort_by_module_priority($field_mapping_list);
                        foreach ($field_mapping_list as $field_mapping_details) {
                            if ((int)$field_mapping_details->integration_status === 1) {
                                // Map form data to CRM format
                                $crm_data = $this->map_form_data_to_crm($form_data, $field_mapping_details, "contact_form_7");
                                // Process form submission and check response
                                $response = $this->process_form_submission($form_data, $crm_data, $field_mapping_details);
                                // Log errors if needed
                                $this->check_and_add_error_log($response, $form_data, $crm_data, $field_mapping_details);
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                // Log the error for debugging
            }
        }

        // Function to process WPForms submissions
        public function process_wpforms_submission($fields, $entry, $form_data, $entry_id)
        {
            $integrazo_fwcrm_form_fieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();
            $this->upload_paths = [];

            try {
                // Retrieve form ID and mapping
                $form_id = $form_data['id'] ?? null;
                $form_group_id = 2; // Adjust as needed
                $this->license_sweep($integrazo_fwcrm_form_fieldMappingDBInstance);
                $field_mapping_list = $integrazo_fwcrm_form_fieldMappingDBInstance->get_mapping_by_id($form_id, $form_group_id);

                // Prepare form data for CRM
                $form_data_to_map = [];
                foreach ($fields as $field) {
                    // Ensure 'id' and 'value' keys exist
                    if (isset($field['id']) && isset($field['value'])) {
                        $form_data_to_map[$field['id']] = $field['value'];
                        if ((isset($field['type']) ? $field['type'] : '') === 'file-upload') {
                            $local_paths = $this->wpforms_upload_local_paths($field);
                            if (!empty($local_paths)) {
                                $this->upload_paths[$field['id']] = $local_paths;
                            }
                        }
                    }
                }

                // Process each field mapping
                if (!empty($field_mapping_list)) {
                    $field_mapping_list = $this->sort_by_module_priority($field_mapping_list);
                    foreach ($field_mapping_list as $field_mapping_details) {
                        if ((int) $field_mapping_details->integration_status === 1) {
                            // Map form data to CRM format
                            $crm_data = $this->map_form_data_to_crm(
                                $form_data_to_map,
                                $field_mapping_details,
                                "wpforms"
                            );

                            // Submit data to CRM and handle response
                            $response = $this->process_form_submission(
                                $form_data_to_map,
                                $crm_data,
                                $field_mapping_details
                            );

                            // Log errors if the submission fails
                            $this->check_and_add_error_log(
                                $response,
                                $form_data_to_map,
                                $crm_data,
                                $field_mapping_details
                            );
                        }
                    }
                }
            } catch (Throwable $e) {
                // Log the error for debugging purposes
            }
        }

        // Function to process Gravity Forms submissions
        public function process_gravityform_submission($entry, $form)
        {
            $integrazo_fwcrm_form_fieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();

            try {
                // Retrieve form ID and mapping
                $form_id = $form['id'] ?? null;
                $form_group_id = 3; // Adjust as needed for Gravity Forms
                $this->license_sweep($integrazo_fwcrm_form_fieldMappingDBInstance);
                $field_mapping_list = $integrazo_fwcrm_form_fieldMappingDBInstance->get_mapping_by_id($form_id, $form_group_id);

                // Check if mappings exist
                if (!empty($field_mapping_list)) {
                    // Prepare form data for CRM
                    $form_data = [];

                    foreach ($form['fields'] as $field) {
                        $field_id = $field->id;

                        if (!empty($field->inputs) && is_array($field->inputs)) {
                            foreach ($field->inputs as $input) {
                                $input_id = $input['id'];
                                $input_value = rgar($entry, $input_id); // Retrieve input value

                                if ($input_value !== null) {
                                    $form_data[$input_id] = $input_value;
                                }
                            }
                        } elseif ($field->type === 'fileupload') {
                            // Handle file upload fields
                            if (isset($entry[$field->id]) && !empty($entry[$field->id])) {
                                $file_path = $entry[$field->id];
                                $form_data[$field->id] = $file_path;
                            }
                        } else {
                            // Handle regular fields
                            $field_value = rgar($entry, $field_id); // Retrieve field value

                            if ($field_value !== null) {
                                $form_data[$field->id] = $field_value;
                            }
                        }
                    }

                    // Process each field mapping
                    $field_mapping_list = $this->sort_by_module_priority($field_mapping_list);
                    foreach ($field_mapping_list as $field_mapping_details) {
                        if ((int) $field_mapping_details->integration_status === 1) {
                            // Map form data to CRM format
                            $crm_data = $this->map_form_data_to_crm(
                                $form_data,
                                $field_mapping_details,
                                "gravity_forms"
                            );

                            // Submit data to CRM and handle response
                            $response = $this->process_form_submission(
                                $form_data,
                                $crm_data,
                                $field_mapping_details
                            );

                            // Log errors if the submission fails
                            $this->check_and_add_error_log(
                                $response,
                                $form_data,
                                $crm_data,
                                $field_mapping_details
                            );
                        }
                    }
                }
            } catch (Throwable $e) {
                // Log the error for debugging
            }
        }
        /**
         * Process Formidable Forms submission.
         *
         * @param int $entry_id The ID of the submitted entry.
         * @param array $form The form object data.
         */
        public function process_formidable_submission($entry_id, $form_id)
        {
            $integrazo_fwcrm_form_fieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();
            try {
                // Retrieve form object using the form ID
                $form = FrmForm::getOne($form_id);
                if (!$form) {
                    throw new Exception('Formidable form not found for ID: ' . $form_id);
                }

                // Retrieve form group ID and mapping
                $form_group_id = 5; // Adjust group ID for Formidable Forms
                $this->license_sweep($integrazo_fwcrm_form_fieldMappingDBInstance);
                $field_mapping_list = $integrazo_fwcrm_form_fieldMappingDBInstance->get_mapping_by_id($form_id, $form_group_id);

                // Get entry data
                $entry_data = FrmEntry::getOne($entry_id, true);
                $form_data = [];

                if (!empty($entry_data->metas)) {
                    foreach ($entry_data->metas as $field_id => $field_value) {
                        // Get field object to fetch the field name and type
                        $field_object = FrmField::getOne($field_id);

                        if ($field_object && isset($field_object->name)) {
                            // Handle file fields
                            if ($field_object->type === 'file') {
                                if (is_array($field_value)) {
                                    foreach ($field_value as $file) {
                                        $file_path = $this->formidable_file_path($file);
                                        if ($file_path) {
                                            $form_data[$field_id][] = $file_path; // Append file path to an array
                                        }
                                    }
                                } elseif (is_string($field_value) || is_int($field_value)) {
                                    $file_path = $this->formidable_file_path($field_value);
                                    if ($file_path) {
                                        $form_data[$field_id] = $file_path; // Assign single file path
                                    }
                                }
                            }
                            // Handle non-file fields
                            else {
                                if (is_array($field_value) && array_keys($field_value) !== range(0, count($field_value) - 1)) {
                                    foreach ($field_value as $key => $value) {
                                        $form_data[$field_id . "_" . $key] = $value; // Use key for array items
                                    }
                                } else {
                                    $form_data[$field_id] = $field_value; // Assign single value
                                }
                            }
                        }
                    }
                }

                // Process each field mapping
                if (!empty($field_mapping_list)) {
                    $field_mapping_list = $this->sort_by_module_priority($field_mapping_list);
                    foreach ($field_mapping_list as $field_mapping_details) {
                        if ((int) $field_mapping_details->integration_status === 1) {
                            // Map form data to CRM format
                            $crm_data = $this->map_form_data_to_crm(
                                $form_data,
                                $field_mapping_details,
                                "formidable_forms"
                            );

                            // Submit data to CRM and handle response
                            $response = $this->process_form_submission(
                                $form_data,
                                $crm_data,
                                $field_mapping_details
                            );

                            // Log errors if the submission fails
                            $this->check_and_add_error_log(
                                $response,
                                $form_data,
                                $crm_data,
                                $field_mapping_details
                            );
                        }
                    }
                }
            } catch (Throwable $e) {
                // Log the error for debugging purposes
            }
        }

        /**
         * Process Elementor form submissions.
         *
         * @param \ElementorPro\Modules\Forms\Classes\Ajax_Handler $record The form submission record.
         * @param \ElementorPro\Modules\Forms\Classes\Form $handler The form handler.
         */
        public function process_elementor_form_submission($record, $handler)
        {
            $integrazo_fwcrm_form_Field_MappingDBInstance = new integrazo_fwcrm_form_FieldMapping();
            $this->upload_paths = [];

            try {
                // --- Build combined form ID: {postId}_{widgetId}
                $form_widget_id = (string) $record->get_form_settings('id');
                $form_post_id   = (int) $record->get_form_settings('form_post_id');
                if ($form_post_id <= 0 || $form_widget_id === '') {
                    return;
                }
                $form_id       = $form_post_id . '_' . $form_widget_id;
                $form_group_id = 7; // Elementor Forms group
                // --- License/session check
                $this->license_sweep($integrazo_fwcrm_form_Field_MappingDBInstance);

                // --- Get mapping rows for this form
                $field_mapping_list = $integrazo_fwcrm_form_Field_MappingDBInstance->get_mapping_by_id($form_id, $form_group_id);
                // Global Widget fallback
                if (empty($field_mapping_list)) {
                    $field_mapping_list = $integrazo_fwcrm_form_Field_MappingDBInstance->get_mapping_by_post_id_prefix($form_post_id, $form_group_id);
                }
                if (empty($field_mapping_list)) {
                    return; // nothing to do
                }

                // --- Read form fields and submitted values
                $form_data = [];

                // Definitions from form settings (builder-time)
                $form_fields = $record->get_form_settings('form_fields');
                $form_fields = is_array($form_fields) ? $form_fields : [];

                // Build map: custom_id => _id (to normalize submitted keys)
                $custom_id_map = [];
                foreach ($form_fields as $field_def) {
                    if (is_array($field_def) && isset($field_def['custom_id'], $field_def['_id'])) {
                        $custom_id_map[(string) $field_def['custom_id']] = (string) $field_def['_id'];
                    }
                }

                // Submitted runtime values
                $raw_fields = $record->get('fields'); // ElementorPro\Forms\Record stores submitted fields here
                $raw_fields = is_array($raw_fields) ? $raw_fields : [];
                foreach ($raw_fields as $id => $field) {
                    if (! is_array($field)) {
                        continue;
                    }

                    $value = $field['value'] ?? '';
                    $type  = $field['type']  ?? '';

                    // Normalize key to builder _id if we have custom_id
                    $field_key = isset($custom_id_map[$id]) ? $custom_id_map[$id] : (string) $id;

                    if ($type === 'upload') {
                        // Elementor may give array or CSV; normalize to array of paths
                        if (is_array($value)) {
                            $paths = array_map('strval', $value);
                        } else {
                            $paths = array_map('trim', explode(',', (string) $value));
                            $paths = array_filter($paths, static function ($p) {
                                return $p !== '';
                            });
                        }
                        $form_data[$field_key] = array_values($paths);
                        // raw_value holds Elementor's own file paths: preferred over the URLs for the attachment.
                        $local_paths = $this->elementor_upload_local_paths($field);
                        if (!empty($local_paths)) {
                            $this->upload_paths[$field_key] = $local_paths;
                        }
                    } else {
                        // Scalar value as string
                        if (is_array($value)) {
                            // For checkbox/multi-select, implode safely
                            $form_data[$field_key] = implode(', ', array_map('strval', $value));
                        } else {
                            $form_data[$field_key] = (string) $value;
                        }
                    }
                }

                // --- Process each active mapping
                $field_mapping_list = $this->sort_by_module_priority($field_mapping_list);
                foreach ($field_mapping_list as $field_mapping_details) {
                    if ((int) $field_mapping_details->integration_status !== 1) {
                        continue;
                    }

                    // Build CRM payload and send
                    $crm_data = $this->map_form_data_to_crm($form_data, $field_mapping_details, 'elementor_forms');

                    $response = $this->process_form_submission($form_data, $crm_data, $field_mapping_details);
                    // Log errors if any
                    $this->check_and_add_error_log($response, $form_data, $crm_data, $field_mapping_details);
                }
            } catch (Throwable $e) {
                // Optional debug:
                return;
            }
        }


        /**
         * The wizard's "Test run": maps the sample values with the mapping as it is on screen and sends ONE real record the
         * way a submission does. Nothing is written to the Logs.
         *
         * @param array  $form_data             Sample values (field => value).
         * @param object $field_mapping_details Needs account_id, module_name, record_action and field_mapping (JSON text).
         * @return array The same response shape as process_form_submission().
         */
        public function run_test($form_data, $field_mapping_details)
        {
            $this->is_test_run = true;
            $crm_data = $this->map_form_data_to_crm((array) $form_data, $field_mapping_details, 'test_run');
            $this->last_test_payload = $crm_data;
            if (empty($crm_data)) {
                return $this->create_error_response('NO_DATA');
            }
            return $this->process_form_submission((array) $form_data, $crm_data, $field_mapping_details);
        }

        /** True while run_test() runs: a test record ignores the filters. */
        private $is_test_run = false;

        /** What the last run_test() mapped and sent to Freshsales (shown in the Test run result). */
        private $last_test_payload = [];

        public function get_last_test_payload()
        {
            return $this->last_test_payload;
        }

        // Include other existing methods here (e.g., process_form_submission, check_and_add_error_log, etc.)

        // Error logging function
        private function check_and_add_error_log($response, $form_data, $crm_data, $field_mapping_details)
        {
            if (is_array($response) && !empty($response['skipped_by_filter'])) {
                return; // already logged as skipped by the filter
            }
            $integrazo_fwcrm_form_errorLogDBInstance = new integrazo_fwcrm_form_ErrorLog();
            $integrazo_fwcrm_form_api_Instance = new integrazo_fwcrm_form_API();

            // Retrieve the module action
            $module_name = $field_mapping_details->module_name ?? '';
            $module_action = $integrazo_fwcrm_form_api_Instance->getModuleAction($module_name);

            // Check if the response contains the expected module action and ID
            if (!isset($response[$module_action]) || !isset($response[$module_action]['id'])) {
                $code = $this->error_code_of($response) ?? 'API_RESPONSE_ISSUE';
                $crm_record_id = $response[$module_action]['id'] ?? '';

                // Sanitize user-supplied data before persisting to the error log.
                // This is a first line of defense — the DB layer also sanitizes
                // and the JS layer escapes on output, providing defense in depth.
                $safe_form_data = is_array($form_data) ? $this->sanitize_recursive($form_data) : $form_data;
                $safe_crm_data  = is_array($crm_data) ? $this->sanitize_recursive($crm_data) : $crm_data;
                $safe_response  = is_array($response) ? $this->sanitize_recursive($response) : $response;
                $code           = is_string($code) ? sanitize_text_field($code) : $code;
                $crm_record_id  = is_string($crm_record_id) ? sanitize_text_field($crm_record_id) : $crm_record_id;

                // Add error log to the database
                $integrazo_fwcrm_form_errorLogDBInstance->add_error_log(
                    $field_mapping_details->integration_id,
                    $code,
                    $safe_form_data,
                    $safe_crm_data,
                    $safe_response,
                    0, // Retry count is set to 0
                    $crm_record_id
                );
            } else {
                // The record was sent: logged too (status SUCCESS), so the Logs show Success as well as Failed.
                $integrazo_fwcrm_form_errorLogDBInstance->add_error_log(
                    $field_mapping_details->integration_id,
                    integrazo_fwcrm_form_ErrorLog::STATUS_SUCCESS,
                    is_array($form_data) ? $this->sanitize_recursive($form_data) : $form_data,
                    is_array($crm_data) ? $this->sanitize_recursive($crm_data) : $crm_data,
                    is_array($response) ? $this->sanitize_recursive($response) : $response,
                    0,
                    sanitize_text_field((string) $response[$module_action]['id'])
                );
            }
        }


        // Map form data to CRM structure based on field mappings
        private function map_form_data_to_crm($data, $field_mapping, $form_type)
        {
            $integrazo_fwcrm_form_accountDBInstance = new integrazo_fwcrm_form_Account_Table();

            $field_mapping_raw = $field_mapping->field_mapping;
            $field_mapping_json = json_decode($field_mapping_raw, true);
            $crm_data = [];
            try {
                $account_details = $integrazo_fwcrm_form_accountDBInstance->get_single_account_data($field_mapping->account_id);
                $instance = new integrazo_fwcrm_form_API($account_details["instance_url"], $account_details["api_key"], $field_mapping->account_id);

                // Check if any data_type is dropdown or multi_select_dropdown
                $requires_module_fields = false;
                foreach ($field_mapping_json as $mapping_info) {
                    if (isset($mapping_info['data_type']) && in_array($mapping_info['data_type'], ['dropdown', 'multi_select_dropdown'], true)) {
                        $requires_module_fields = true;
                        break;
                    }
                }

                // Call get_module_fields only if required
                if ($requires_module_fields) {
                    $field_response = $instance->get_module_fields($field_mapping->module_name);
                }
                foreach ($field_mapping_json as $crm_key => $mapping_info) {
                    if ($crm_key === "attachment") {
                        try {
                            $final_attachment_path_list = [];
                            if (is_array($mapping_info)) {
                                foreach ($mapping_info as $attach_field_name) {
                                    $file_path = $data[$attach_field_name] ?? null;

                                    if (!empty($this->upload_paths[$attach_field_name])) {
                                        // Files the form handler already resolved to real paths inside the uploads directory.
                                        $final_attachment_path_list = array_merge($final_attachment_path_list, $this->upload_paths[$attach_field_name]);
                                    } elseif ($file_path !== null) {
                                        if (is_array($file_path) || is_string($file_path)) {
                                            // Local files inside the uploads directory only (a URL becomes its file; nothing is fetched).
                                            $final_attachment_path_list = array_merge($final_attachment_path_list, $this->resolve_upload_paths($file_path));
                                        }
                                    }
                                }

                                if (!empty($final_attachment_path_list)) {
                                    $crm_data[$crm_key] = $final_attachment_path_list;
                                }
                            }
                        } catch (Throwable $e) {
                            // Log attachment processing error if necessary
                        }
                        continue;
                    }

                    if ($crm_key === 'note') {
                        // Sent after the record exists, through the Notes API (handle_crm_action); ${field} placeholders are filled here.
                        $note_text = is_array($mapping_info) ? trim($this->resolve_placeholders((string) ($mapping_info['field_value'] ?? ''), $data)) : '';
                        if ($note_text !== '') {
                            $crm_data['note_text'] = $note_text;
                        }
                        continue;
                    }

                    if ($crm_key === 'tags' && is_array($mapping_info) && !isset($mapping_info['field_type'])) {
                        // Tags typed in the wizard: a list of strings, each may hold ${field} placeholders.
                        $tag_list = [];
                        foreach ($mapping_info as $tag_value) {
                            $resolved_tag = trim($this->resolve_placeholders((string) $tag_value, $data));
                            if ($resolved_tag !== '') {
                                $tag_list[] = $resolved_tag;
                            }
                        }
                        if (!empty($tag_list)) {
                            $crm_data['tags'] = array_values(array_unique($tag_list));
                        }
                        continue;
                    }

                    $field_type = $mapping_info['field_type'] ?? null;
                    $field_value = $mapping_info['field_value'] ?? null;
                    $data_type = $mapping_info['data_type'] ?? null;

                    $value = null;

                    if ($field_type === 'form field') {
                        if (strpos((string) $field_value, "integrazo_fwcrm_form_") !== false) {
                            $value = $this->systemFieldsValue($field_value);
                        } else {
                            $value = $data[$field_value] ?? null;
                        }
                    } elseif ($field_type === 'custom field') {
                        // A fixed text; ${field} placeholders are filled with the submitted values.
                        $value = $this->resolve_placeholders((string) $field_value, $data);
                    }

                    if ($value !== null) {
                        switch ($data_type) {
                            case 'dropdown':
                                try {
                                    if (strpos($crm_key, "cf_") === false) {
                                        foreach ($field_response["fields"] as $field) {
                                            if (!empty($field['choices'])) {
                                                foreach ($field['choices'] as $choice) {
                                                    if ($choice["value"] === $value) {
                                                        $crm_data[$crm_key] = $choice["id"];
                                                    }
                                                }
                                            }
                                        }
                                    } else {
                                        $crm_data[$crm_key] = $value;
                                    }
                                } catch (Throwable $e) {
                                    // Log dropdown processing error if necessary
                                }
                                break;

                            case 'multi_select_dropdown':
                                try {
                                    if (strpos($crm_key, "cf_") === false) {
                                        $final_multi_select_Value = [];
                                        foreach ($field_response["fields"] as $field) {
                                            if (!empty($field['choices'])) {
                                                foreach ($field['choices'] as $choice) {
                                                    if (is_string($value)) {
                                                        $splitValues = explode(",", $value);
                                                        foreach ($splitValues as $splitValue) {
                                                            if (trim($choice["value"]) === trim($splitValue)) {
                                                                $final_multi_select_Value[] = $choice["id"];
                                                            }
                                                        }
                                                    } elseif (is_array($value)) {
                                                        foreach ($value as $splitValue) {
                                                            if ($choice["value"] === $splitValue) {
                                                                $final_multi_select_Value[] = $choice["id"];
                                                            }
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                        $crm_data[$crm_key] = implode(';', $final_multi_select_Value);
                                    } else {
                                        $crm_data[$crm_key] = is_array($value) ? implode(';', $value) : $value;
                                    }
                                } catch (Throwable $e) {
                                    // Log multi-select processing error if necessary
                                }
                                break;

                            case 'checkbox':
                                try {
                                    $crm_data[$crm_key] = (bool) in_array(strtolower((string)$value), ['yes', 'on', 'true', '1'], true);
                                } catch (Throwable $e) {
                                    // Log checkbox processing error if necessary
                                }
                                break;

                            default:
                                try {
                                    $crm_data[$crm_key] = is_array($value) ? implode(', ', $value) : (string)$value;
                                } catch (Throwable $e) {
                                    // Log default processing error if necessary
                                }
                                break;
                        }
                    }
                }

                $custom_fields = [];
                foreach ($crm_data as $key => $value) {
                    if (strpos($key, 'cf_') === 0) {
                        $custom_fields[$key] = $value;
                        unset($crm_data[$key]);
                    } elseif ($key === 'sales_accounts') {
                        unset($crm_data[$key]);
                        $account_id = $instance->get_account_id($value);

                        if (is_numeric($account_id) && $account_id > 0) {
                            $crm_data["sales_accounts"] = [["id" => $account_id, "is_primary" => true]];
                        } else {
                            $crm_data["sales_account"] = ["name" => sanitize_text_field($value)];
                        }
                    }
                }

                if (!empty($custom_fields)) {
                    $crm_data['custom_field'] = $custom_fields;
                }
                return $crm_data;
            } catch (Throwable $e) {
                // Log main processing error if necessary
                return $crm_data;
            }
        }




        private function handle_crm_action($fw_crm_instance, $crm_data, $field_mapping_details)
        {
            try {
                $module_name = $field_mapping_details->module_name;
                $record_action = $field_mapping_details->record_action;
                $response = null;
                // Handle attachments
                $attachment_path_list = $crm_data["attachment"] ?? null;
                if (!empty($attachment_path_list)) {
                    unset($crm_data["attachment"]);
                    // Logs saved before 2.0.0 hold URLs: turn them into their files in uploads (idempotent for paths).
                    $attachment_path_list = $this->resolve_upload_paths($attachment_path_list);
                }
                // The note goes through the Notes API once the record exists.
                $note_text = isset($crm_data['note_text']) && is_string($crm_data['note_text']) ? $crm_data['note_text'] : '';
                unset($crm_data['note_text']);
                // Process record actions
                if ($record_action === "add_ignore_existing") {
                    $response = $fw_crm_instance->add_module_record($module_name, $crm_data);
                } else {
                    $response = $fw_crm_instance->upsert_module_record($module_name, $crm_data);
                }
                // Check if $response is null
                if ($response === null) {
                    return $this->create_error_response('API_RESPONSE_EMPTY');
                }
                // A rejected key, the rate limit or a network problem: say so in the Logs instead of a generic code.
                $known_code = $this->error_code_of($response);
                if (in_array($known_code, ['INVALID_API_KEY', 'FORBIDDEN', 'RATE_LIMIT', 'NETWORK_ISSUE'], true)) {
                    return $this->create_error_response($known_code, $response);
                }

                // Retrieve module action for the provided module name
                $module_action = $fw_crm_instance->getModuleAction($module_name);
                // Log the module action for debugging
                if (!is_array($response)) {
                    return $this->create_error_response('API_RESPONSE_ISSUE', $response);
                }
                // Check if the response is an array and contains the expected structure
                if (!isset($response[$module_action]['id'])) {
                    return $this->create_error_response('API_RESPONSE_ISSUE', $response);
                }

                $crm_record_id = $response[$module_action]['id'] ?? null;
                if (!$crm_record_id) {
                    return $this->create_error_response('API_RESPONSE_ISSUE', $response);
                }
                // Handle attachments
                if (!empty($attachment_path_list)) {
                    // Every file is uploaded on its own; what happened to each one is kept in the response, so the Logs show a
                    // file that did not arrive (the record itself was sent, so the entry is still a success).
                    $attachment_report = [];
                    foreach ($attachment_path_list as $file_path) {
                        $temp     = $fw_crm_instance->attach_file_to_fw($file_path, $crm_record_id, $module_name);
                        $attached = is_array($temp) && !isset($temp['code']) && !isset($temp['errors']);
                        $entry    = [
                            'file'   => is_string($file_path) ? basename($file_path) : '',
                            'status' => $attached ? 'attached' : 'failed',
                        ];
                        if (!$attached) {
                            $entry['code'] = (is_array($temp) && isset($temp['code']) && is_string($temp['code'])) ? $temp['code'] : 'UPLOAD_FAILED';
                        }
                        $attachment_report[] = $entry;
                    }
                    if (is_array($response)) {
                        $response['attachments'] = $attachment_report;
                    }
                }

                // The note: a failure is shown on the (successful) row; the record id stays, and a Success row is never resynced.
                if ('' !== $note_text && is_array($response)) {
                    $response['note'] = $fw_crm_instance->add_note($module_name, $crm_record_id, $note_text)
                        ? ['status' => 'added']
                        : ['status' => 'failed', 'code' => 'NOTE_FAILED'];
                }

                return $response;
            } catch (Throwable $e) {
                return $this->create_error_response('INVALID_DATA');
            }
        }
        /**
         * Runs the integration's filter conditions on a submission. A submission the filter keeps out is not sent to Zoho,
         * but it is written to the Logs (status "Skipped", code FILTER_NOT_MATCHED) so it is clear why nothing arrived.
         *
         * @return int 1 when the submission may be sent, 0 when the filter blocked it.
         */
        private function passes_filter($form_data, $field_mapping_details)
        {
            if (1 === $this->filter_criteria($form_data, $field_mapping_details->filter_criteria)) {
                return 1;
            }

            try {
                $conditions = json_decode((string) $field_mapping_details->filter_criteria, true);
                $response   = [
                    'data' => [
                        [
                            'status'  => 'skipped',
                            'code'    => integrazo_fwcrm_form_ErrorLog::STATUS_FILTERED,
                            'message' => __('Not sent to Freshsales: this form entry did not match the filter conditions of the integration.', 'crm-integration-freshworks-any-form'),
                            'details' => ['filter_criteria' => is_array($conditions) ? $conditions : []],
                        ],
                    ],
                ];
                (new integrazo_fwcrm_form_ErrorLog())->add_error_log(
                    $field_mapping_details->integration_id,
                    integrazo_fwcrm_form_ErrorLog::STATUS_FILTERED,
                    is_array($form_data) ? $form_data : [],
                    [],
                    $response
                );
            } catch (Throwable $e) {
                // Logging must never break the form submission.
            }
            return 0;
        }

        // Used by resync for a logged entry the filter kept out: nothing was mapped for it then, so map it now.
        public function map_logged_entry_to_crm($data, $field_mapping)
        {
            return $this->map_form_data_to_crm(is_array($data) ? $data : [], $field_mapping, 'resync');
        }

        public function filter_criteria($form_data, $conditions_raw)
        {
            if (!isset($conditions_raw) || empty($conditions_raw)) {
                return 1; // No conditions to evaluate
            }
            // Decode conditions JSON into an array
            $conditions = json_decode($conditions_raw, true);

            $and_list = []; // To store AND groups
            $or_list = []; // To store OR groups
            $current_and_group = []; // Temporary AND group

            // Step 1: Group conditions into AND and OR lists
            foreach ($conditions as $condition) {
                $logic = $condition['logic'] ?? null;

                // Add condition to the current AND group
                $current_and_group[] = $condition;

                // Finalize the current group if logic is OR or null
                if ($logic === 'OR' || $logic === null) {
                    // Add the current AND group to the OR list
                    $or_list[] = $current_and_group;
                    $current_and_group = []; // Reset for the next group
                }
            }
            // Ensure any remaining conditions are added as a group
            if (!empty($current_and_group)) {
                $or_list[] = $current_and_group;
            }

            // Step 2: Evaluate AND groups within each OR group
            $or_results = []; // Store the results of OR groups

            foreach ($or_list as $and_group) {
                $and_result = true; // Initialize for AND evaluation

                foreach ($and_group as $condition) {
                    $field = $condition['field'] ?? null;
                    $cond = $condition['condition'] ?? null;
                    $value = $condition['value'] ?? null;

                    // If the field is missing in form data, treat as false
                    if (!isset($form_data[$field])) {
                        $current_result = false;
                    } else {
                        $form_value = $form_data[$field];
                        // Evaluate the condition
                        switch ($cond) {
                            case 'contains':
                                $current_result = strpos($form_value, $value) !== false;
                                break;

                            case 'not_contains':
                                $current_result = strpos($form_value, $value) === false;
                                break;

                            case 'starts_with':
                                $current_result = strpos($form_value, $value) === 0;
                                break;

                            case 'ends_with':
                                $current_result = substr($form_value, -strlen($value)) === $value;
                                break;

                            case 'equals':
                                // Handle type-insensitive comparison
                                if (is_numeric($form_value) && is_numeric($value)) {
                                    $current_result = (float)$form_value == (float)$value; // Compare as numbers
                                } else {
                                    $current_result = $form_value == $value; // Loose comparison
                                }
                                break;

                            case 'not_equals':
                                // Handle type-insensitive comparison
                                if (is_numeric($form_value) && is_numeric($value)) {
                                    $current_result = (float)$form_value != (float)$value; // Compare as numbers
                                } else {
                                    $current_result = $form_value != $value; // Loose comparison
                                }
                                break;

                            case 'greater_than':
                                // Check if inputs are numeric, convert strings to numbers if necessary
                                if (is_numeric($form_value) && is_numeric($value)) {
                                    $current_result = (float)$form_value > (float)$value;
                                } else {
                                    $current_result = false; // Invalid comparison for non-numeric values
                                }
                                break;

                            case 'less_than':
                                // Check if inputs are numeric, convert strings to numbers if necessary
                                if (is_numeric($form_value) && is_numeric($value)) {
                                    $current_result = (float)$form_value < (float)$value;
                                } else {
                                    $current_result = false; // Invalid comparison for non-numeric values
                                }
                                break;

                            case 'is_empty':
                                $current_result = empty($form_value) && $form_value !== '0'; // Consider empty but not the string "0"
                                break;

                            case 'is_not_empty':
                                $current_result = !empty($form_value) || $form_value === '0'; // Consider non-empty including the string "0"
                                break;

                            default:
                                $current_result = false; // Unsupported condition
                                break;
                        }
                    }

                    // Combine results within the AND group
                    $and_result = $and_result && $current_result;

                    // If any condition fails, short-circuit the AND group
                    if (!$and_result) {
                        break;
                    }
                }

                // Store the result of this AND group in the OR results
                $or_results[] = $and_result;
            }

            // Step 3: Combine all OR group results
            $final_result = false;
            foreach ($or_results as $result) {
                $final_result = $final_result || $result;

                // If any OR group passes, short-circuit the evaluation
                if ($final_result) {
                    break;
                }
            }

            return $final_result ? 1 : 0;
        }

        // Replaces ${field_name} placeholders in a template with the matching submitted value.
        private function resolve_placeholders($template, $data)
        {
            $value = (string) $template;
            if (preg_match_all('/\$\{(.*?)\}/', $value, $matches) && !empty($matches[1])) {
                foreach ($matches[1] as $field_name) {
                    if (isset($data[$field_name])) {
                        $field_data  = $data[$field_name];
                        $replacement = is_array($field_data) ? implode(', ', $field_data) : (string) $field_data;
                        $value       = str_replace('${' . $field_name . '}', $replacement, $value);
                    }
                }
            }
            return $value;
        }

        private function systemFieldsValue($field_value)
        {
            try {
                // Retrieve the referrer URL
                $page_url = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : null;

                // Parse the query parameters from the referrer URL, if available
                $query_params = [];
                if ($page_url) {
                    $url_components = wp_parse_url($page_url);
                    parse_str($url_components['query'] ?? '', $query_params);
                }

                switch ($field_value) {
                    case 'integrazo_fwcrm_form_entry_added_time':
                        return gmdate('Y-m-d H:i:s'); // Current date and time
                    case 'integrazo_fwcrm_form_utm_source':
                        return sanitize_text_field($query_params['utm_source'] ?? null); // Retrieve and sanitize UTM source
                    case 'integrazo_fwcrm_form_utm_medium':
                        return sanitize_text_field($query_params['utm_medium'] ?? null); // Retrieve and sanitize UTM medium
                    case 'integrazo_fwcrm_form_utm_campaign':
                        return sanitize_text_field($query_params['utm_campaign'] ?? null); // Retrieve and sanitize UTM campaign
                    case 'integrazo_fwcrm_form_utm_term':
                        return sanitize_text_field($query_params['utm_term'] ?? null); // Retrieve and sanitize UTM term
                    case 'integrazo_fwcrm_form_utm_content':
                        return sanitize_text_field($query_params['utm_content'] ?? null); // Retrieve and sanitize UTM content
                    case 'integrazo_fwcrm_form_page_url':
                        return esc_url($page_url); // Return the sanitized referrer URL
                    case 'integrazo_fwcrm_form_city':
                        return $this->get_user_location()['city']; // Get city from user location
                    case 'integrazo_fwcrm_form_state':
                        return $this->get_user_location()['state']; // Get state from user location
                    case 'integrazo_fwcrm_form_country':
                        return $this->get_user_location()['country']; // Get country from user location
                    default:
                        return null; // Return null for unrecognized keys
                }
            } catch (Throwable $e) {
                // Log the error for debugging
                return null; // Return null on error
            }
        }

        private function get_user_location()
        {
            try {
                // Retrieve the user's IP address from various headers
                if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
                    $ip = filter_var(wp_unslash($_SERVER['HTTP_CLIENT_IP']), FILTER_VALIDATE_IP);
                } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                    // Sanitize the input before further processing
                    $forwarded_for = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
                    // Split the sanitized string into an array
                    $ip_list = array_map('sanitize_text_field', explode(',', $forwarded_for));
                    // Validate and use the first valid IP
                    $ip = isset($ip_list[0]) ? filter_var(trim($ip_list[0]), FILTER_VALIDATE_IP) : false;
                } elseif (!empty($_SERVER['HTTP_X_FORWARDED'])) {
                    $ip = filter_var(wp_unslash($_SERVER['HTTP_X_FORWARDED']), FILTER_VALIDATE_IP);
                } elseif (!empty($_SERVER['HTTP_X_CLUSTER_CLIENT_IP'])) {
                    $ip = filter_var(wp_unslash($_SERVER['HTTP_X_CLUSTER_CLIENT_IP']), FILTER_VALIDATE_IP);
                } elseif (!empty($_SERVER['HTTP_FORWARDED_FOR'])) {
                    $ip = filter_var(wp_unslash($_SERVER['HTTP_FORWARDED_FOR']), FILTER_VALIDATE_IP);
                } elseif (!empty($_SERVER['HTTP_FORWARDED'])) {
                    $ip = filter_var(wp_unslash($_SERVER['HTTP_FORWARDED']), FILTER_VALIDATE_IP);
                } else {
                    $ip = filter_var(wp_unslash($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), FILTER_VALIDATE_IP); // Fallback to REMOTE_ADDR
                }

                // Sanitize the IP address
                $ip = sanitize_text_field($ip);

                // Handle localhost or dummy IPs
                if ($ip === '127.0.0.1' || $ip === '::1' || $ip === '0.0.0.0') {
                    $ip = '8.8.8.8'; // Use a public IP for testing
                }

                // Validate the IP address
                if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                    return [
                        'city' => null,
                        'state' => null,
                        'country' => null,
                    ];
                }

                $geo_data = [];
                $url = "https://ip-api.com/json/{$ip}";
                $response = wp_remote_get($url, ['timeout' => 5]);

                if (!is_wp_error($response)) {
                    $data = json_decode(wp_remote_retrieve_body($response), true);
                    if ($data && $data['status'] === 'success') {
                        $geo_data = [
                            'city' => $data['city'] ?? null,
                            'state' => $data['regionName'] ?? null,
                            'country' => $data['country'] ?? null,
                        ];
                    }
                }

                // Return the geolocation data
                return [
                    'city' => sanitize_text_field($geo_data['city'] ?? null),
                    'state' => sanitize_text_field($geo_data['state'] ?? null),
                    'country' => sanitize_text_field($geo_data['country'] ?? null),
                ];
            } catch (Throwable $e) {
                // Return empty values on any failure
                return [
                    'city' => null,
                    'state' => null,
                    'country' => null,
                ];
            }
        }
    }
    $integrazo_fwcrm_form_formSubmit = new integrazo_fwcrm_form_FormSubmit();
}