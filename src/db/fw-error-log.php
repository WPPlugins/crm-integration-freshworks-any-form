<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

// Check if the class already exists to avoid redeclaration.
if (!class_exists('integrazo_fwcrm_form_ErrorLog')) {

    class integrazo_fwcrm_form_ErrorLog
    {
        /** Status of a record that was sent to Freshsales. */
        const STATUS_SUCCESS = 'SUCCESS';

        /** Status of an entry that was kept out by a filter (nothing was sent). */
        const STATUS_FILTERED = 'FILTER_NOT_MATCHED';

        /** Status of a Test run from the wizard (a real record was sent from sample values; it is not a form submission). */
        const STATUS_TEST = 'TEST_RUN';

        /** The time columns as true UTC timestamps too (see includes/function/datetime.php). */
        const TIME_COLUMNS = 'UNIX_TIMESTAMP(created_at) AS created_at_ts, UNIX_TIMESTAMP(updated_at) AS updated_at_ts';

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

            // Insert the new error log entry. DB errors must never be printed: in an AJAX reply they would break the JSON.
            $previous_show_errors = $this->wpdb->hide_errors();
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

            if ($previous_show_errors) {
                $this->wpdb->show_errors();
            }
            if ($result === false) {
                return false;
            }
            // A successful, filtered-out or test entry is only logged, never emailed about.
            if ($error_type != self::STATUS_SUCCESS && $error_type != self::STATUS_FILTERED && $error_type != self::STATUS_TEST) {
                integrazo_fwcrm_form_send_error_log_details_email_by_log_id($this->wpdb->insert_id);
            }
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

            $time_columns = self::TIME_COLUMNS; // a fixed constant, not user input
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $result = $wpdb->get_row($wpdb->prepare("SELECT *, {$time_columns} FROM {$table_name} WHERE id = %d", intval($id)), OBJECT);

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

        /** Page sizes the Logs table accepts (20 is what the current table shows). */
        const PER_PAGE_OPTIONS = [10, 20, 25, 50, 100];
        const DEFAULT_PER_PAGE = 20;

        /**
         * One page of logs, filtered and sorted in SQL (nothing else is loaded). The integration name comes from the
         * same query (JOIN), and only the columns the table shows are read - the saved form / Freshsales data of a log is
         * fetched on demand (get_error_log()) when a row is opened or resynced.
         *
         * @param array $args page, per_page, integration (id), message (exact error type), status (all|success|failed|skipped),
         *                    time (today|yesterday|last_7_days|last_30_days), sort (newest|oldest|most_retries),
         *                    search (text found in the integration name or the message / error code).
         *                    Every value is validated here; anything unknown is ignored.
         * @return array{items:array,total:int,page:int,per_page:int,pages:int}
         */
        public function get_error_logs_page($args = [])
        {
            $per_page    = (isset($args['per_page']) && in_array((int) $args['per_page'], self::PER_PAGE_OPTIONS, true)) ? (int) $args['per_page'] : self::DEFAULT_PER_PAGE;
            $page        = max(1, (int) (isset($args['page']) ? $args['page'] : 1));
            $message     = (string) (isset($args['message']) ? $args['message'] : '');
            $integration = (int) (isset($args['integration']) ? $args['integration'] : 0);
            $status      = (string) (isset($args['status']) ? $args['status'] : 'all');
            $time        = (string) (isset($args['time']) ? $args['time'] : '');
            $sort        = (string) (isset($args['sort']) ? $args['sort'] : 'newest');
            $search      = trim((string) (isset($args['search']) ? $args['search'] : ''));

            list($mapping, $where, $params) = $this->build_log_filters($message, $integration, $status, $time, $search, true);

            // Only these fixed clauses ever reach the ORDER BY.
            $orders = [
                'newest'       => 'l.updated_at DESC, l.id DESC',
                'oldest'       => 'l.updated_at ASC, l.id ASC',
                'most_retries' => 'l.retry_count DESC, l.updated_at DESC, l.id DESC',
            ];
            $order_by = isset($orders[$sort]) ? $orders[$sort] : $orders['newest'];

            $from = esc_sql($this->table_name) . " l LEFT JOIN {$mapping} m ON m.integration_id = l.integration_id WHERE " . implode(' AND ', $where); // only fixed clauses with %s / %d placeholders

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $from is the escaped table names plus fixed clauses with %s/%d placeholders (build_log_filters); every user value goes through $params; ORDER BY from a fixed whitelist; LIMIT/OFFSET via %d
            $count_sql = "SELECT COUNT(*) FROM {$from}";
            $total     = (int) $this->wpdb->get_var($params ? $this->wpdb->prepare($count_sql, $params) : $count_sql);
            $pages     = max(1, (int) ceil($total / $per_page));
            $page      = min($page, $pages);
            $offset    = ($page - 1) * $per_page;

            $sql   = "SELECT l.id, l.integration_id, l.error_type, l.api_response, l.crm_record_id, l.retry_count, l.created_at, l.updated_at, " . self::TIME_COLUMNS_L . ", m.integration_name FROM {$from} ORDER BY {$order_by} LIMIT %d OFFSET %d";
            $items = $this->wpdb->get_results($this->wpdb->prepare($sql, array_merge($params, [$per_page, $offset])), OBJECT);
            // phpcs:enable

            $items = is_array($items) ? $items : [];
            foreach ($items as $item) {
                $item->api_response = json_decode((string) $item->api_response, true);
            }

            return ['items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $per_page, 'pages' => $pages];
        }

        /** The time columns of the aliased log table (l) as true UTC timestamps (see includes/function/datetime.php). */
        const TIME_COLUMNS_L = 'UNIX_TIMESTAMP(l.created_at) AS created_at_ts, UNIX_TIMESTAMP(l.updated_at) AS updated_at_ts';

        /**
         * The WHERE clauses of the logs list (message, integration, status, time, search), as prepared placeholders + values.
         * One place for the list and the status counts, so they can never disagree. $with_status false leaves the status
         * out (the pills count every status).
         *
         * @return array{0:string,1:array,2:array} Mapping table name, clauses, values.
         */
        private function build_log_filters($message, $integration, $status, $time, $search, $with_status)
        {
            $mapping = esc_sql($this->wpdb->get_blog_prefix() . 'integrazo_fwcrm_form_field_mapping');
            $where   = ['1=1'];
            $params  = [];

            if ('' !== $message && 'all' !== $message) {
                $where[]  = 'l.error_type = %s';
                $params[] = $message;
            }
            if ($integration > 0) {
                $where[]  = 'l.integration_id = %d';
                $params[] = $integration;
            }
            if (!$with_status) {
                // The status pills count every status: no status clause.
            } elseif ('success' === $status) {
                $where[]  = 'l.error_type = %s';
                $params[] = self::STATUS_SUCCESS;
            } elseif ('failed' === $status) {
                $where[]  = 'l.error_type NOT IN (%s, %s, %s)';
                $params[] = self::STATUS_SUCCESS;
                $params[] = self::STATUS_FILTERED;
                $params[] = self::STATUS_TEST;
            } elseif ('skipped' === $status) {
                $where[]  = 'l.error_type = %s';
                $params[] = self::STATUS_FILTERED;
            } elseif ('test' === $status) {
                $where[]  = 'l.error_type = %s';
                $params[] = self::STATUS_TEST;
            }

            if ('' !== $search) {
                $like     = '%' . $this->wpdb->esc_like($search) . '%';
                $where[]  = '(m.integration_name LIKE %s OR l.error_type LIKE %s)';
                $params[] = $like;
                $params[] = $like;
            }

            // The same four time filters (and the same SQL) the table has always used.
            $today = current_time('Y-m-d');
            switch ($time) {
                case 'today':
                    $where[]  = 'DATE(l.created_at) = %s';
                    $params[] = $today;
                    break;
                case 'yesterday':
                    $where[]  = 'DATE(l.created_at) = DATE_SUB(%s, INTERVAL 1 DAY)';
                    $params[] = $today;
                    break;
                case 'last_7_days':
                    $where[]  = 'l.created_at >= DATE_SUB(%s, INTERVAL 7 DAY)';
                    $params[] = $today;
                    break;
                case 'last_30_days':
                    $where[]  = 'l.created_at >= DATE_SUB(%s, INTERVAL 30 DAY)';
                    $params[] = $today;
                    break;
            }

            return [$mapping, $where, $params];
        }

        /**
         * Number of logs per status for the Status pills, filtered exactly like the list (integration, message, time, search;
         * the status itself is not applied). Without $args: every log.
         *
         * @param array $args Same keys as get_error_logs_page().
         * @return array{all:int,success:int,failed:int,skipped:int,test:int}
         */
        public function count_by_status($args = [])
        {
            $message     = (string) (isset($args['message']) ? $args['message'] : '');
            $integration = (int) (isset($args['integration']) ? $args['integration'] : 0);
            $time        = (string) (isset($args['time']) ? $args['time'] : '');
            $search      = trim((string) (isset($args['search']) ? $args['search'] : ''));

            list($mapping, $where, $params) = $this->build_log_filters($message, $integration, 'all', $time, $search, false);
            $from = esc_sql($this->table_name) . " l LEFT JOIN {$mapping} m ON m.integration_id = l.integration_id WHERE " . implode(' AND ', $where); // only fixed clauses with %s / %d placeholders

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- extra placeholders live inside $from; their values are in $params
            $row     =$this->wpdb->get_row($this->wpdb->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(l.error_type = %s), 0) AS ok, COALESCE(SUM(l.error_type = %s), 0) AS skipped, COALESCE(SUM(l.error_type = %s), 0) AS test FROM {$from}", array_merge([self::STATUS_SUCCESS, self::STATUS_FILTERED, self::STATUS_TEST], $params)), ARRAY_A);
            $all     = (int) (isset($row['total']) ? $row['total'] : 0);
            $ok      = (int) (isset($row['ok']) ? $row['ok'] : 0);
            $skipped = (int) (isset($row['skipped']) ? $row['skipped'] : 0);
            $test    = (int) (isset($row['test']) ? $row['test'] : 0);
            return ['all' => $all, 'success' => $ok, 'failed' => $all - $ok - $skipped - $test, 'skipped' => $skipped, 'test' => $test];
        }

        /**
         * A cheap fingerprint of the logs table (no row data is read). It changes whenever a log is added, deleted
         * (also when an integration is deleted) or updated (resync / retry), so a view can tell whether it is still current.
         *
         * @return string
         */
        public function get_signature()
        {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $this->wpdb->get_row("SELECT COUNT(*) AS total, COALESCE(MAX(id), 0) AS max_id, COALESCE(MAX(updated_at), '') AS max_updated, COALESCE(SUM(retry_count), 0) AS retries FROM {$this->table_name}", ARRAY_A);
            return md5(implode('|', is_array($row) ? $row : []));
        }

        /**
         * The integrations that have logs, with their names, in one query (for the integration filter).
         *
         * @return array<int,object> Objects with integration_id and integration_name.
         */
        public function get_integrations_with_logs()
        {
            $mapping = esc_sql($this->wpdb->get_blog_prefix() . 'integrazo_fwcrm_form_field_mapping');
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $this->wpdb->get_results("SELECT DISTINCT l.integration_id, m.integration_name FROM {$this->table_name} l INNER JOIN {$mapping} m ON m.integration_id = l.integration_id ORDER BY m.integration_name ASC", OBJECT);
            return is_array($rows) ? $rows : [];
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
