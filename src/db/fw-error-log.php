<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

// Check if the class already exists to avoid redeclaration.
if (!class_exists('integrazo_fwcrm_form_ErrorLog')) {

    class integrazo_fwcrm_form_ErrorLog
    {
        private $wpdb;
        private $table_name;

        public function __construct()
        {
            global $wpdb;
            $this->wpdb = $wpdb;
            // $this->table_name = $this->get_table_name();
            // $this->create_table(); // Uncomment if you want to create the table automatically
            $this->table_name = $wpdb->get_blog_prefix() . 'integrazo_fwcrm_form_error_log';
        }

        // Determine the correct table name based on multisite or single-site
        // private function get_table_name()
        // {
        //     return $this->wpdb->prefix . 'integrazo_fwcrm_form_error_log';
        // }

        /**
         * Recursively sanitize data before persisting it to the database.
         *
         * Applies sanitize_text_field() to every scalar value in the structure.
         * This prevents stored XSS by stripping tags / encoding control chars
         * from any user-supplied data (form_data, api_response, etc.) before
         * it is JSON-encoded and stored in the error log table.
         *
         * @param mixed $data Scalar, array, or object to sanitize.
         * @return mixed Sanitized data with the same structure.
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

        // Function to create the error log table with the specified columns allowing NULL values
        public function create_table()
        {
            global $wpdb;

            $charset_collate = $wpdb->get_charset_collate();
            $field_mapping_table = $wpdb->get_blog_prefix() . "integrazo_fwcrm_form_field_mapping";

            $sql = "CREATE TABLE IF NOT EXISTS {$this->table_name} (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                integration_id BIGINT UNSIGNED NOT NULL, -- Foreign key referencing field_mapping table
                error_type VARCHAR(100) NOT NULL, -- Type of error with increased length
                form_data JSON NOT NULL, -- Form data at the time of error
                crm_data JSON NOT NULL, -- CRM data at the time of error
                api_response JSON NULL, -- API response, allows NULL values
                crm_record_id VARCHAR(255) NULL, -- CRM record ID, allows NULL values
                retry_count INT DEFAULT 0 NOT NULL, -- Number of retry attempts
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, -- Created time
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, -- Auto-updating timestamp for last update
                FOREIGN KEY (integration_id) REFERENCES $field_mapping_table(integration_id) ON DELETE CASCADE
            ) $charset_collate;";

            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
        }

        // Function to drop the table
        public function drop_table()
        {
            global $wpdb;

            // Ensure table exists before attempting to drop
            $table_name = esc_sql($this->table_name);

            // Use $wpdb->query directly for DROP TABLE with sanitized table name.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
            $result = $wpdb->query("DROP TABLE IF EXISTS " . esc_sql($this->table_name));

            if ($result === false) {
                return new WP_Error('drop_table_error', __('Failed to drop table.', 'crm-integration-freshworks-any-form'), $wpdb->last_error);
            }

            return true;
        }
        // Add a new error log entry
        public function add_error_log($integration_id, $error_type, $form_data, $crm_data, $api_response = null, $retry_count = 0, $crm_record_id = null)
        {
            // Sanitize all user-influenced inputs before persisting to the DB.
            // This is defense-in-depth: the JS layer also escapes on output,
            // but stripping unsafe content here ensures stored data is clean
            // regardless of where it is later rendered.
            $error_type    = is_string($error_type) ? sanitize_text_field($error_type) : $error_type;
            $crm_record_id = is_string($crm_record_id) ? sanitize_text_field($crm_record_id) : $crm_record_id;
            $form_data     = is_array($form_data) ? $this->sanitize_recursive($form_data) : $form_data;
            $crm_data      = is_array($crm_data) ? $this->sanitize_recursive($crm_data) : $crm_data;
            $api_response  = is_array($api_response) ? $this->sanitize_recursive($api_response) : $api_response;

            // Encode data fields to JSON if they are arrays
            $form_data_json = is_array($form_data) ? wp_json_encode($form_data) : $form_data;
            $crm_data_json = is_array($crm_data) ? wp_json_encode($crm_data) : $crm_data;
            $api_response_json = is_array($api_response) ? wp_json_encode($api_response) : $api_response;

            // Insert the new error log entry
            $result = $this->wpdb->insert(
                $this->table_name,
                [
                    'integration_id' => $integration_id,
                    'error_type' => $error_type,
                    'form_data' => $form_data_json,
                    'crm_data' => $crm_data_json,
                    'api_response' => $api_response_json,
                    'crm_record_id' => $crm_record_id,
                    'retry_count' => $retry_count
                ],
                [
                    '%d', // integration_id (integer)
                    '%s', // error_type (string)
                    '%s', // form_data (JSON string)
                    '%s', // crm_data (JSON string)
                    '%s', // api_response (nullable JSON string)
                    '%s', // crm_record_id (nullable string)
                    '%d'  // retry_count (integer)
                ]
            );

            if ($result === false) {
                return false;
            }
            integrazo_fwcrm_form_send_error_log_details_email_by_log_id($this->wpdb->insert_id);
            return $this->wpdb->insert_id;
        }

        public function update_error_log($log_id, $code, $form_data, $crm_data, $api_response = null, $crm_record_id = null, $retry_count = 0)
        {
            // Sanitize all user-influenced inputs before persisting to the DB.
            $code          = is_string($code) ? sanitize_text_field($code) : $code;
            $crm_record_id = is_string($crm_record_id) ? sanitize_text_field($crm_record_id) : $crm_record_id;
            $form_data     = is_array($form_data) ? $this->sanitize_recursive($form_data) : $form_data;
            $crm_data      = is_array($crm_data) ? $this->sanitize_recursive($crm_data) : $crm_data;
            $api_response  = is_array($api_response) ? $this->sanitize_recursive($api_response) : $api_response;

            // Encode data fields to JSON if they are arrays
            $form_data_json = is_array($form_data) ? wp_json_encode($form_data) : $form_data;
            $crm_data_json = is_array($crm_data) ? wp_json_encode($crm_data) : $crm_data;
            $api_response_json = is_array($api_response) ? wp_json_encode($api_response) : $api_response;

            // Update the existing error log entry
            $result = $this->wpdb->update(
                $this->table_name,
                [
                    'error_type'     => $code,
                    'form_data'      => $form_data_json,
                    'crm_data'       => $crm_data_json,
                    'api_response'   => $api_response_json,
                    'crm_record_id'  => $crm_record_id,
                    'retry_count'    => $retry_count + 1, // Increment retry count by 1
                    'updated_at'     => current_time('mysql') // Update timestamp
                ],
                ['id' => $log_id], // Where condition
                [
                    '%s', // error_type (string)
                    '%s', // form_data (JSON string)
                    '%s', // crm_data (JSON string)
                    '%s', // api_response (nullable JSON string)
                    '%s', // crm_record_id (nullable string)
                    '%d', // retry_count (integer)
                    '%s'  // updated_at (datetime)
                ],
                ['%d'] // id (integer)
            );

            return $result !== false;
        }




        // Retrieve an error log by ID
        public function get_error_log($id)
        {
            global $wpdb;

            // Sanitize the table name to ensure it’s safe.
            $table_name = esc_sql($this->table_name);

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $result = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_name} WHERE id = %d", intval($id)), OBJECT);

            // Decode the JSON fields if available
            if ($result) {
                $result->form_data = json_decode($result->form_data, true);
                $result->crm_data = json_decode($result->crm_data, true);
                $result->api_response = json_decode($result->api_response, true);
            }

            return $result;
        }

        // Delete an error log by ID
        public function delete_error_log($id)
        {
            return $this->wpdb->delete(
                $this->table_name,
                ['id' => $id],
                ['%d']
            ) !== false;
        }
        // Delete all error logs
        public function delete_all_error_logs()
        {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            return $this->wpdb->query("DELETE FROM {$this->table_name}") !== false;
        }

        // Retrieve all error logs
        public function get_all_error_logs()
        {
            $results = $this->wpdb->get_results("SELECT * FROM " . esc_sql($this->table_name), OBJECT);

            // Decode the JSON fields for each result
            foreach ($results as &$result) {
                $result->form_data = json_decode($result->form_data, true);
                $result->crm_data = json_decode($result->crm_data, true);
                $result->api_response = json_decode($result->api_response, true);
            }

            return $results;
        }
        public function get_all_error_logs_with_timefilter($time_filter = '')
        {
            global $wpdb;

            // Sanitize the table name to ensure it’s safe
            $table_name = esc_sql($this->table_name);

            // Add WHERE clause based on the time filter
            $sql = "SELECT * FROM {$table_name}";
            if ($time_filter) {
                $conditions = [];
                $current_date = current_time('Y-m-d'); // WordPress current date

                switch ($time_filter) {
                    case 'today':
                        $conditions[] = "DATE(created_at) = CURDATE()";
                        break;
                    case 'yesterday':
                        $conditions[] = "DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)";
                        break;
                    case 'last_7_days':
                        $conditions[] = "created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                        break;
                    case 'last_30_days':
                        $conditions[] = "created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                        break;
                }

                if (!empty($conditions)) {
                    $sql .= ' WHERE ' . implode(' AND ', $conditions);
                }
            }

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $results = $wpdb->get_results($sql, OBJECT);

            // Decode the JSON fields for each result
            foreach ($results as &$result) {
                $result->form_data = json_decode($result->form_data, true);
                $result->crm_data = json_decode($result->crm_data, true);
                $result->api_response = json_decode($result->api_response, true);
            }

            return $results;
        }

        public function get_unique_error_types()
        {
            global $wpdb;

            // Sanitize the table name
            $table_name = esc_sql($this->table_name);

            // Prepare and execute the query to fetch distinct error_type values
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_col("SELECT DISTINCT error_type FROM {$table_name}");

            // Return the results as an array
            return $results ? $results : [];
        }

        public function get_unique_integration_ids()
        {
            global $wpdb;

            // Sanitize the table name
            $table_name = esc_sql($this->table_name);

            // Prepare and execute the query to fetch distinct integration_id values
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_col("SELECT DISTINCT integration_id FROM {$table_name}");

            // Return the results as an array
            return $results ? $results : [];
        }
    }
    $integrazo_fwcrm_form_errorLogDBInstance = new integrazo_fwcrm_form_ErrorLog();
}
