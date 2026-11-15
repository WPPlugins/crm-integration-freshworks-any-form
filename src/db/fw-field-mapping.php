<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

// Check if the class already exists to avoid redeclaration.
if (!class_exists('integrazo_fwcrm_form_FieldMapping')) {

    class integrazo_fwcrm_form_FieldMapping
    {
        private $wpdb;
        private $table_name;

        public function __construct()
        {
            global $wpdb;
            $this->wpdb = $wpdb;
            // $this->table_name = $this->get_table_name();
            $this->table_name = $wpdb->get_blog_prefix() . 'integrazo_fwcrm_form_field_mapping';
        }

        // Determine the correct table name based on multisite or single-site
        // private function get_table_name()
        // {
        //     // Each site will have its own table with the site-specific prefix
        //     return $this->wpdb->prefix . 'integrazo_fwcrm_form_field_mapping';
        // }

        // Function to create the table without the `site_id` column
        public function create_table()
        {
            global $wpdb;

            $charset_collate = $wpdb->get_charset_collate();
            $account_table = $wpdb->get_blog_prefix() . "integrazo_fwcrm_form_account_details";

            $sql = "CREATE TABLE IF NOT EXISTS {$this->table_name} (
                integration_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                integration_name VARCHAR(255) NOT NULL, -- Integration name
                form_group_id INT NOT NULL, -- Form group ID
                form_id VARCHAR(255) NOT NULL, -- Form ID
                account_id BIGINT(20) UNSIGNED NOT NULL, -- Account ID, foreign key
                module_name VARCHAR(255) NOT NULL, -- Module name
                field_mapping JSON NOT NULL, -- JSON field mapping
                record_action VARCHAR(255) NOT NULL, -- Record action details
                filter_criteria JSON NULL, -- Filter conditions (NULL = no filter)
                integration_status TINYINT(1) DEFAULT 1, -- Status (1 = active, 0 = inactive)
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, -- Created time
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, -- Last updated time
                FOREIGN KEY (account_id) REFERENCES $account_table(account_id) ON DELETE CASCADE
            ) $charset_collate;";

            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
        }

        /**
         * Adds the filter_criteria column to a table created before filters existed (runs once per site, from admin_init).
         */
        public static function ensure_filter_column()
        {
            global $wpdb;
            if ('1' === get_option('integrazo_fwcrm_form_filter_column')) {
                return;
            }
            $table = $wpdb->get_blog_prefix() . 'integrazo_fwcrm_form_field_mapping';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $exists = $wpdb->get_var("SHOW TABLES LIKE '" . esc_sql($table) . "'");
            if (!$exists) {
                return;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $column = $wpdb->get_var("SHOW COLUMNS FROM `" . esc_sql($table) . "` LIKE 'filter_criteria'");
            if (!$column) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-time schema upgrade (ALTER TABLE), a write that must not be cached
                $wpdb->query("ALTER TABLE `" . esc_sql($table) . "` ADD COLUMN filter_criteria JSON NULL AFTER record_action");
            }
            update_option('integrazo_fwcrm_form_filter_column', '1', false);
        }




        // Function to drop the table
        public function drop_table()
        {
            global $wpdb;

            // Ensure table exists before attempting to drop
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
            $result = $wpdb->query("DROP TABLE IF EXISTS " . esc_sql($this->table_name));

            if ($result === false) {
                return new WP_Error('drop_table_error', __('Failed to drop table.', 'crm-integration-freshworks-any-form'), $wpdb->last_error);
            }

            return true;
        }
        // Create a new mapping with JSON field encoding
        public function create_mapping($integration_name, $form_group_id, $form_id, $account_id, $module_name, $record_action, $field_mapping, $filter_criteria = null)
        {
            global $wpdb;

            // Ensure field_mapping is JSON-encoded if it’s an array
            $field_mapping_json = is_array($field_mapping) ? wp_json_encode($field_mapping) : $field_mapping;

            // Prepare data for insertion
            $data = [
                'integration_name' => sanitize_text_field($integration_name), // Sanitize integration_name
                'form_group_id'    => intval($form_group_id), // Ensure form_group_id is an integer
                'form_id'          => sanitize_text_field($form_id), // Ensure form_id is an integer
                'account_id'       => intval($account_id), // Ensure account_id is an integer
                'module_name'      => sanitize_text_field($module_name), // Sanitize module_name
                'record_action'    => sanitize_text_field($record_action), // Sanitize record_action
                'field_mapping'    => $field_mapping_json,
                'filter_criteria'  => ($filter_criteria !== null && $filter_criteria !== '') ? sanitize_text_field($filter_criteria) : null
            ];

            // Prepare data formats
            $formats = [
                '%s', // integration_name (string)
                '%d', // form_group_id (integer)
                '%s', // form_id (integer)
                '%d', // account_id (integer)
                '%s', // module_name (string)
                '%s', // record_action (string)
                '%s', // field_mapping (JSON string)
                '%s' // filter_criteria (JSON string or null)
            ];

            // Insert data into the database
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $result = $wpdb->insert($this->table_name, $data, $formats);

            // Check for errors and return the insert ID or WP_Error
            if ($result === false) {
                return new WP_Error('db_insert_error', __('Failed to create mapping.', 'crm-integration-freshworks-any-form'), $wpdb->last_error);
            }
            return $wpdb->insert_id;
        }



        // Update an existing mapping with JSON field encoding
        public function update_mapping($integration_id, $integration_name, $form_group_id, $form_id, $account_id, $module_name, $record_action, $field_mapping, $filter_criteria = null)
        {
            global $wpdb;

            // Ensure field_mapping is JSON-encoded if it’s an array
            $field_mapping_json = is_array($field_mapping) ? wp_json_encode($field_mapping) : $field_mapping;

            // Prepare data for update
            $data = [
                'integration_name' => sanitize_text_field($integration_name), // Sanitize integration_name
                'form_group_id'    => intval($form_group_id), // Ensure form_group_id is an integer
                'form_id'          => sanitize_text_field($form_id), // Ensure form_id is an integer
                'account_id'       => intval($account_id), // Ensure account_id is an integer
                'module_name'      => sanitize_text_field($module_name), // Sanitize module_name
                'record_action'    => sanitize_text_field($record_action), // Sanitize record_action
                'field_mapping'    => $field_mapping_json,
                'filter_criteria'  => ($filter_criteria !== null && $filter_criteria !== '') ? sanitize_text_field($filter_criteria) : null
            ];

            // Prepare data formats
            $formats = [
                '%s', // integration_name (string)
                '%d', // form_group_id (integer)
                '%s', // form_id (integer)
                '%d', // account_id (integer)
                '%s', // module_name (string)
                '%s', // record_action (string)
                '%s', // field_mapping (JSON string)
                '%s' // filter_criteria (JSON string or null)
            ];

            // Update condition
            $where = ['integration_id' => intval($integration_id)];
            $where_format = ['%d']; // integration_id format

            // Perform the update
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->update(
                $this->table_name,
                $data,
                $where,
                $formats,
                $where_format
            );

            // Return true if update was successful, false otherwise
            if ($result === false) {
                return new WP_Error('db_update_error', __('Failed to update mapping.', 'crm-integration-freshworks-any-form'), $wpdb->last_error);
            }
            $this->paused_forget($integration_id);

            return $wpdb->rows_affected > 0; // Return true if rows were updated, false if no rows were affected
        }


        // Function to update the integration status
        public function update_integration_status($integration_id, $status)
        {
            // Ensure $new_status is either 0 or 1 to represent false or true
            $new_status = $status ? 1 : 0;

            // Update the integration status for the given integration_id
            $result = $this->wpdb->update(
                $this->table_name,
                ['integration_status' => $new_status],
                ['integration_id' => $integration_id],
                ['%d'], // Format for the value being updated
                ['%d']  // Format for the where clause
            );

            $this->paused_forget($integration_id);

            // Check if the update was successful and return true/false
            return $result !== false;
        }


        // Retrieve and decode JSON mapping
        public function get_mapping($integration_id)
        {
            global $wpdb;

            // Sanitize the table name.
            $table_name = esc_sql($this->table_name);

            // Fetch the row from the database.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            // $result = $wpdb->get_row(
            //     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            //     $wpdb->prepare(
            //         "SELECT * FROM {$table_name} WHERE integration_id = %d",
            //         $integration_id
            //     ),
            //     OBJECT // Change to ARRAY_A if you prefer an associative array.
            // );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $result = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_name} WHERE integration_id = %d", intval($integration_id)), OBJECT);

            // Check if the result exists and decode the JSON field
            if ($result && isset($result->field_mapping)) {
                $result->field_mapping = json_decode($result->field_mapping, true);
            }

            return $result;
        }


        // Retrieve all mappings and decode JSON field
        public function get_all_mappings()
        {
            global $wpdb;

            // Sanitize the table name
            $table_name = esc_sql($this->table_name);

            // Construct the query using the sanitized table name
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $results = $wpdb->get_results("SELECT * FROM {$table_name}", OBJECT);

            // Decode the JSON field for each result if it exists
            if (!empty($results)) {
                foreach ($results as &$result) {
                    if (!empty($result->field_mapping)) {
                        $result->field_mapping = json_decode($result->field_mapping, true);
                    }
                }
            }

            return $results;
        }



        // Retrieve mapping based on form_id and form_group_id
        public function get_mapping_by_id($form_id, $form_group_id)
        {
            global $wpdb;

            // Sanitize the table name.
            $table_name = esc_sql($this->table_name);

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $result = $wpdb->get_results(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT * FROM {$table_name} WHERE form_id = %s AND form_group_id = %d ORDER BY integration_id ASC",
                    sanitize_text_field($form_id),
                    intval($form_group_id)
                ),
                OBJECT
            );

            // Check if the result exists and decode the JSON field
            if ($result && isset($result->field_mapping)) {
                $result->field_mapping = json_decode($result->field_mapping, true);
            }

            return $result;
        }
        public function get_mapping_by_post_id_prefix($form_post_id, $form_group_id)
        {
            global $wpdb;
            $table_name = esc_sql($this->table_name);

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $result = $wpdb->get_results(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT * FROM {$table_name} WHERE form_id LIKE %s AND form_group_id = %d",
                    $wpdb->esc_like($form_post_id) . '_%',
                    intval($form_group_id)
                ),
                OBJECT
            );
            // Check if the result exists and decode the JSON field
            if ($result && isset($result->field_mapping)) {
                $result->field_mapping = json_decode($result->field_mapping, true);
            }

            return $result;
        }
        // Retrieve total count of mappings
        public function getFieldMappingTotalCount()
        {
            global $wpdb;

            // Sanitize the table name.
            $table_name = esc_sql($this->table_name);

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $count = $wpdb->get_var("SELECT COUNT(*) FROM {$table_name}");


            return (int) $count;
        }

        // Delete a mapping based on integration_id
        public function delete_mapping($integration_id)
        {
            // Delete the record from the database
            $deleted = $this->wpdb->delete(
                $this->table_name,
                [
                    'integration_id' => $integration_id // Condition to match the specific record to delete
                ],
                [
                    '%d' // integration_id (integer for the WHERE clause)
                ]
            );

            $this->paused_forget($integration_id);

            // Return true if deletion was successful, false otherwise
            return ($deleted !== false);
        }
        public function get_integration_name($integration_id)
        {
            global $wpdb;

            // Sanitize the table name.
            $table_name = esc_sql($this->table_name);

            // Query the database for the integration name based on the integration_id.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            // $integration_name = $wpdb->get_var(
            //     // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            //     $wpdb->prepare(
            //         "SELECT integration_name FROM {$table_name} WHERE integration_id = %d",
            //         $integration_id
            //     )
            // );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $integration_name = $wpdb->get_var($wpdb->prepare("SELECT integration_name FROM {$table_name} WHERE integration_id = %d", intval($integration_id)));

            // Return the integration name, or null if it doesn't exist
            return $integration_name ? $integration_name : null;
        }

        /** Option holding the ids of integrations the licence sweep switched off (restored when a licence is activated). */
        const OPT_PAUSED = 'integrazo_fwcrm_form_license_paused';

        /** Pseudo mapping key for a record action other than "add (ignore existing)". */
        const KEY_RECORD_ACTION = '@record_action';

        /**
         * The Pro features an integration uses - THE one place that decides "is this a Pro integration".
         * Used by the Setup list (lock icon), the toggle gate, the pause sweep and (through free_pro_blocked()) the save.
         *
         * Pro: a record action other than "add (ignore existing)", premium fields, custom (cf_*) fields, tags, attachments.
         * Standard fields, custom values and system fields are free. Every Pro feature counts, new or already saved.
         *
         * @param string|array|null $mapping        The field_mapping as stored (JSON string) or already decoded.
         * @param string|null       $record_action  The integration's record action (null = do not look at it).
         * @param int               $integration_id Saved integration (kept for the shared signature: every key counts).
         * @return array<int,array{type:string,name:string,key:string}> Empty when nothing Pro is used.
         */
        public static function get_pro_feature_reasons($mapping, $record_action = null, $integration_id = 0)
        {
            if (is_string($mapping)) {
                $mapping = json_decode($mapping, true);
            }
            $premium = integrazo_fwcrm_form_getPremiumFields();
            $reasons = [];

            if (null !== $record_action && 'add_ignore_existing' !== (string) $record_action) {
                $reasons[] = ['type' => 'record_action', 'name' => (string) $record_action, 'key' => self::KEY_RECORD_ACTION];
            }
            if (!is_array($mapping)) {
                return $reasons;
            }
            foreach ($mapping as $key => $value) {
                $key = (string) $key;
                // Additional details (attachment, tags, note): the section on with nothing in it is not a Pro feature.
                if ('attachment' === $key || 'tags' === $key) {
                    $has_value = false;
                    if (is_array($value) && array_key_exists('field_value', $value)) {
                        $has_value = is_scalar($value['field_value']) && '' !== trim((string) $value['field_value']); // an older tags save: { field_type, field_value, data_type }
                    } elseif (is_array($value)) {
                        foreach ($value as $item) {
                            if (is_scalar($item) && '' !== trim((string) $item)) {
                                $has_value = true;
                                break;
                            }
                        }
                    }
                    if (!$has_value) {
                        continue;
                    }
                } elseif (('recent_note' === $key || 'note' === $key) && (!is_array($value) || '' === trim((string) (isset($value['field_value']) && is_scalar($value['field_value']) ? $value['field_value'] : '')))) {
                    continue;
                }
                if ('attachment' === $key || 'tags' === $key || 'note' === $key) {
                    $reasons[] = ['type' => $key, 'name' => $key, 'key' => $key];
                } elseif (strpos($key, 'cf_') === 0) {
                    $reasons[] = ['type' => 'custom', 'name' => substr($key, 3), 'key' => $key];
                } elseif (in_array($key, $premium, true)) {
                    $reasons[] = ['type' => 'premium', 'name' => $key, 'key' => $key];
                }
            }
            return $reasons;
        }

        /**
         * What a Free site must refuse when an integration is saved: every Pro feature of the mapping and record action being
         * saved (new or already saved). Removing one is always allowed, because only what is being saved is looked at.
         *
         * @param string|array|null $new_mapping    The mapping being saved.
         * @param string|null       $new_action     The record action being saved.
         * @param string|array|null $old_mapping    The mapping saved so far (null for a new integration).
         * @param string|null       $old_action     The record action saved so far.
         * @param int               $integration_id Saved integration (0 for a new one).
         * @return array<int,array{type:string,name:string,key:string}> Empty when the save is allowed.
         */
        public static function free_pro_blocked($new_mapping, $new_action, $old_mapping, $old_action, $integration_id = 0)
        {
            $new = is_string($new_mapping) ? json_decode($new_mapping, true) : $new_mapping;
            return self::get_pro_feature_reasons($new, $new_action, 0);
        }

        /** The reasons as readable text for a message, e.g. "tags, attachment, custom field: site". */
        public static function describe_pro_reasons($reasons)
        {
            $names = [];
            foreach ((array) $reasons as $reason) {
                if ('custom' === $reason['type']) {
                    /* translators: %s: name of a custom field */
                    $names[] = sprintf(__('custom field: %s', 'crm-integration-freshworks-any-form'), $reason['name']);
                } elseif ('record_action' === $reason['type']) {
                    $names[] = __('Add or update (upsert)', 'crm-integration-freshworks-any-form');
                } else {
                    $names[] = $reason['name'];
                }
            }
            return implode(', ', $names);
        }

        /** Message shown when a Free site tries to save an integration with Pro features that are added or changed. */
        public static function pro_required_message($reasons)
        {
            /* translators: %s: list of Pro features, e.g. "tags, attachment" */
            return sprintf(__('Premium and custom Freshsales fields, tags, attachments and the "Add or update" action are Pro features. Activate your Pro license to use them (%s).', 'crm-integration-freshworks-any-form'), self::describe_pro_reasons($reasons));
        }

        /** Message shown when an integration that uses Pro features cannot be switched on without a valid license (also the lock tooltip). */
        public static function pro_block_message($reasons)
        {
            /* translators: %s: comma-separated Pro features the integration uses */
            return sprintf(__('This integration uses Pro features (%s), but your license has expired or been deactivated. Activate your license key to enable it.', 'crm-integration-freshworks-any-form'), self::describe_pro_reasons($reasons));
        }

        /**
         * Switches off the active integrations that use Pro features (called when the licence is not valid, and on plugin
         * deactivation). Only the status changes: the mapping and every other setting are kept, and the last-modified time
         * is not touched. The switched-off ids are remembered so a later licence activation can switch them back on.
         * (There is no limit on the number of Free integrations.)
         */
        public function block_field_mapping()
        {
            global $wpdb;
            $table_name = esc_sql($this->table_name);

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results("SELECT integration_id, record_action, field_mapping FROM {$table_name} WHERE integration_status = 1");
            if (empty($rows)) {
                return;
            }

            $paused = [];
            foreach ($rows as $row) {
                if (empty(self::get_pro_feature_reasons($row->field_mapping, $row->record_action, (int) $row->integration_id))) {
                    continue;
                }
                // "updated_at = updated_at" keeps the last-modified time as it was.
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $done = $wpdb->query($wpdb->prepare("UPDATE {$table_name} SET integration_status = 0, updated_at = updated_at WHERE integration_id = %d AND integration_status = 1", (int) $row->integration_id));
                if ($done) {
                    $paused[] = (int) $row->integration_id;
                }
            }

            if (!empty($paused)) {
                $this->paused_add($paused);
            }
        }

        /** Ids of the integrations the sweep switched off. */
        public function paused_ids()
        {
            $ids = get_option(self::OPT_PAUSED, []);
            return is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : [];
        }

        public function paused_add($ids)
        {
            $all = array_values(array_unique(array_merge($this->paused_ids(), array_map('intval', (array) $ids))));
            update_option(self::OPT_PAUSED, $all, false);
        }

        /** The user changed, switched or deleted this integration: it is no longer "switched off by the licence". */
        public function paused_forget($integration_id)
        {
            $ids = $this->paused_ids();
            if (!in_array((int) $integration_id, $ids, true)) {
                return;
            }
            $ids = array_values(array_diff($ids, [(int) $integration_id]));
            if (empty($ids)) {
                delete_option(self::OPT_PAUSED);
            } else {
                update_option(self::OPT_PAUSED, $ids, false);
            }
        }

        /**
         * Switches back on the integrations the sweep switched off, but only those that are still off, then forgets them.
         * Settings are never changed and the last-modified time is kept. Called after a licence key is activated.
         *
         * @return int Number of integrations switched back on.
         */
        public function restore_paused()
        {
            global $wpdb;
            $ids = $this->paused_ids();
            if (empty($ids)) {
                return 0;
            }
            $table_name = esc_sql($this->table_name);
            $restored   = 0;
            foreach ($ids as $id) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $done = $wpdb->query($wpdb->prepare("UPDATE {$table_name} SET integration_status = 1, updated_at = updated_at WHERE integration_id = %d AND integration_status = 0", (int) $id));
                if ($done) {
                    $restored++;
                }
            }
            delete_option(self::OPT_PAUSED);
            return $restored;
        }

        /**
         * Changes only the name of an integration (nothing else is read or written).
         *
         * @param int    $integration_id Integration id.
         * @param string $integration_name New name (already trimmed).
         * @return bool True when the integration exists and now has that name.
         */
        public function rename_mapping($integration_id, $integration_name)
        {
            global $wpdb;

            $integration_id = intval($integration_id);
            if ($integration_id < 1 || null === $this->get_integration_name($integration_id)) {
                return false;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->update(
                $this->table_name,
                ['integration_name' => sanitize_text_field($integration_name)],
                ['integration_id' => $integration_id],
                ['%s'],
                ['%d']
            );

            return false !== $result; // 0 rows = the name was already that one
        }

        /**
         * Copies an integration row as it is stored: the field mapping is copied byte for byte (not decoded and encoded
         * again), and so are the form, connection, module and record action.
         *
         * @param int    $integration_id Source integration id.
         * @param string $new_name       Name of the copy.
         * @param int    $status         0 or 1: whether the copy is switched on.
         * @return int|WP_Error New integration id.
         */
        public function duplicate_mapping($integration_id, $new_name, $status)
        {
            global $wpdb;

            $table_name = esc_sql($this->table_name);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_name} WHERE integration_id = %d", intval($integration_id)), ARRAY_A);
            if (!$row) {
                return new WP_Error('not_found', __('Integration not found.', 'crm-integration-freshworks-any-form'));
            }

            $data = [
                'integration_name'   => sanitize_text_field($new_name),
                'form_group_id'      => (int) $row['form_group_id'],
                'form_id'            => $row['form_id'],
                'account_id'         => (int) $row['account_id'],
                'module_name'        => $row['module_name'],
                'field_mapping'      => $row['field_mapping'],
                'record_action'      => $row['record_action'],
                'filter_criteria'    => (isset($row['filter_criteria']) && '' !== $row['filter_criteria']) ? $row['filter_criteria'] : null,
                'integration_status' => $status ? 1 : 0,
            ];
            $formats = ['%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%d'];

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $result = $wpdb->insert($this->table_name, $data, $formats);
            if (false === $result) {
                return new WP_Error('db_insert_error', __('Failed to create mapping.', 'crm-integration-freshworks-any-form'), $wpdb->last_error);
            }

            return (int) $wpdb->insert_id;
        }

        /** Number of integrations that use a connection (account). */
        public function count_for_account($account_id)
        {
            global $wpdb;
            $table_name = esc_sql($this->table_name);
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_name} WHERE account_id = %d", (int) $account_id));
        }
    }
    $integrazo_fwcrm_form_fieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();
}
