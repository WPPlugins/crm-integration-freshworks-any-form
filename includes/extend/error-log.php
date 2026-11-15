<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

// Check if the class already exists to avoid redeclaration.
if (!class_exists('integrazo_fwcrm_form_ErrorLog_Extend')) {

    class integrazo_fwcrm_form_ErrorLog_Extend extends WP_List_Table
    {
        /** @var array The page of logs shown (result of integrazo_fwcrm_form_ErrorLog::get_error_logs_page()). */
        private $log_page = [];

        /** @var array The filters in the address (status, integration, message, time, sort, search, page, per_page). */
        private $filters = [];

        public function __construct()
        {
            parent::__construct([
                'singular' => __('Error Log', 'crm-integration-freshworks-any-form'),
                'plural'   => __('Error Logs', 'crm-integration-freshworks-any-form'),
                'ajax'     => false,
            ]);
        }

        public function get_columns()
        {
            return [
                'cb'                => '<input type="checkbox" />',
                'sno'               => __('#', 'crm-integration-freshworks-any-form'),
                'status_icon'       => __('Status', 'crm-integration-freshworks-any-form'),
                'integration_name'  => __('Integration', 'crm-integration-freshworks-any-form'),
                'error_type'        => __('Message', 'crm-integration-freshworks-any-form'),
                'retry_count'       => __('Retries', 'crm-integration-freshworks-any-form'),
                'updated_at'        => __('When', 'crm-integration-freshworks-any-form'),
                'action'            => __('Actions', 'crm-integration-freshworks-any-form'),
            ];
        }

        /**
         * The filters of the address, each one checked against what is allowed (anything else is ignored).
         * Reading them changes nothing, so no nonce is needed; the actions below have their own.
         *
         * @return array
         */
        public static function read_filters()
        {
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters of a list.
            $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : 'all';
            $status = in_array($status, ['all', 'success', 'failed', 'skipped', 'test'], true) ? $status : 'all';

            $time = isset($_GET['time']) ? sanitize_key(wp_unslash($_GET['time'])) : '';
            $time = in_array($time, ['today', 'yesterday', 'last_7_days', 'last_30_days'], true) ? $time : '';

            $sort = isset($_GET['sort']) ? sanitize_key(wp_unslash($_GET['sort'])) : 'newest';
            $sort = in_array($sort, ['newest', 'oldest', 'most_retries'], true) ? $sort : 'newest';

            $per_page = isset($_GET['per_page']) ? absint(wp_unslash($_GET['per_page'])) : integrazo_fwcrm_form_ErrorLog::DEFAULT_PER_PAGE;
            $per_page = in_array($per_page, [10, 20, 50, 100], true) ? $per_page : integrazo_fwcrm_form_ErrorLog::DEFAULT_PER_PAGE;

            return [
                'status'      => $status,
                'integration' => isset($_GET['integration']) ? absint(wp_unslash($_GET['integration'])) : 0,
                'message'     => isset($_GET['message']) ? sanitize_text_field(wp_unslash($_GET['message'])) : '',
                'time'        => $time,
                'sort'        => $sort,
                'search'      => isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '',
                'page'        => isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1,
                'per_page'    => $per_page,
            ];
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
        }

        /**
         * One page of logs, filtered, sorted and paged in SQL (nothing else is loaded). A submitted bulk action
         * (resync / delete) is processed first, exactly as before.
         */
        public function prepare_items()
        {
            // Security check: Verify the nonce if the form was submitted
            if (isset($_POST['integrazo_fwcrm_form_error_log_form_action_nonce'])) {
                $nonce = sanitize_text_field(wp_unslash($_POST['integrazo_fwcrm_form_error_log_form_action_nonce']));
                if (!wp_verify_nonce($nonce, 'integrazo_fwcrm_form_error_log_form_action')) {
                    wp_die(esc_html__('Security check failed. Please try again.', 'crm-integration-freshworks-any-form'));
                }
            }

            $this->process_bulk_action(); // Process bulk actions (delete/resync)
            $this->_column_headers = [$this->get_columns(), [], []];

            $this->filters  = self::read_filters();
            $this->log_page = (new integrazo_fwcrm_form_ErrorLog())->get_error_logs_page([
                'page'        => $this->filters['page'],
                'per_page'    => $this->filters['per_page'],
                'integration' => $this->filters['integration'],
                'message'     => $this->filters['message'],
                'status'      => $this->filters['status'],
                'time'        => $this->filters['time'],
                'sort'        => $this->filters['sort'],
                'search'      => $this->filters['search'],
            ]);
            $this->items = $this->log_page['items'];
        }

        protected function column_cb($item)
        {
            return sprintf(
                '<input type="checkbox" name="log_ids[]" value="%s" class="integrazo_fwcrm_form-logs-row-checkbox" aria-label="%s" />',
                esc_attr($item->id),
                esc_attr__('Select this log', 'crm-integration-freshworks-any-form')
            );
        }

        protected function column_integration_name($item)
        {
            $integration_id   = isset($item->integration_id) ? intval($item->integration_id) : 0;
            $integration_name = isset($item->integration_name) ? $item->integration_name : null; // from the page query (JOIN)

            if (!$integration_name) {
                return esc_html__('N/A', 'crm-integration-freshworks-any-form');
            }

            // The same edit address and nonce the Setup list uses.
            $edit_url = add_query_arg([
                'page'     => 'crm-integration-freshworks-any-form',
                'tab'      => 'setup',
                'action'   => 'edit',
                'setup_id' => $integration_id,
                '_wpnonce' => wp_create_nonce('edit_setup_nonce'),
            ], admin_url('admin.php'));

            return sprintf(
                '<a href="%1$s" class="integrazo_fwcrm_form-logs-integration-link" title="%3$s">%2$s</a>',
                esc_url($edit_url),
                esc_html($integration_name),
                esc_attr($integration_name)
            );
        }

        protected function column_error_type($item)
        {
            $error_type  = isset($item->error_type) ? $item->error_type : __('Unknown', 'crm-integration-freshworks-any-form');
            $badge_class = 'integrazo_fwcrm_form-badge integrazo_fwcrm_form-logs-code-badge';
            if (integrazo_fwcrm_form_ErrorLog::STATUS_TEST === $error_type) {
                // A test run: green when Freshsales created the record, red when it did not.
                $badge_class .= !empty($item->crm_record_id) ? ' integrazo_fwcrm_form-logs-code-badge--success' : ' integrazo_fwcrm_form-logs-code-badge--fail';
            } elseif (integrazo_fwcrm_form_ErrorLog::STATUS_SUCCESS === $error_type) {
                $badge_class .= ' integrazo_fwcrm_form-logs-code-badge--success';
            } elseif (integrazo_fwcrm_form_ErrorLog::STATUS_FILTERED === $error_type) {
                $badge_class .= ' integrazo_fwcrm_form-logs-code-badge--skipped';
            }
            // Only the code; the details are in the View popup.
            return sprintf('<span class="%1$s">%2$s</span>', esc_attr($badge_class), esc_html($error_type));
        }

        protected function column_retry_count($item)
        {
            $type = isset($item->error_type) ? $item->error_type : '';
            if (integrazo_fwcrm_form_ErrorLog::STATUS_FILTERED === $type || integrazo_fwcrm_form_ErrorLog::STATUS_TEST === $type) {
                return '&mdash;'; // the filter kept it out, or it was a test run: nothing to retry
            }
            if (integrazo_fwcrm_form_ErrorLog::STATUS_SUCCESS === $type && (int) (isset($item->retry_count) ? $item->retry_count : 0) < 1) {
                return '&mdash;'; // it went through the first time
            }
            return isset($item->retry_count) ? esc_html($item->retry_count) : '0';
        }

        /** The time of a log in the site's timezone (the stored text is the database server's clock). */
        protected function column_updated_at($item)
        {
            $timestamp = integrazo_fwcrm_form_row_timestamp($item, 'updated_at');
            if (!$timestamp) {
                return esc_html__('Not available', 'crm-integration-freshworks-any-form');
            }
            return esc_html(integrazo_fwcrm_form_format_timestamp($timestamp));
        }

        protected function column_action($item)
        {
            $session = integrazo_fwcrm_form_is_valid_key();
            $log_id  = isset($item->id) ? intval($item->id) : 0;

            // The same single-row addresses and nonces the table has always used.
            $resync_url = add_query_arg([
                'page'     => 'crm-integration-freshworks-any-form',
                'tab'      => 'errorlog',
                'action'   => 'integrazo_fwcrm_form_resync',
                'log_id'   => $log_id,
                '_wpnonce' => wp_create_nonce('resync_error_log_' . $log_id),
            ], admin_url('admin.php'));

            $delete_url = add_query_arg([
                'page'      => 'crm-integration-freshworks-any-form',
                'tab'       => 'errorlog',
                'de_log_id' => $log_id,
                '_wpnonce'  => wp_create_nonce('delete_error_log_' . $log_id),
            ], admin_url('admin.php'));

            $view_btn = sprintf(
                '<button type="button" class="integrazo_fwcrm_form-logs-action-view" data-log-id="%1$d"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle></svg>%2$s</button>',
                $log_id,
                esc_html__('View', 'crm-integration-freshworks-any-form')
            );

            // The Resync button is on every row, as in the reference (the server decides what a resync does for the entry).
            $resync_icon = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"></path><path d="M21 3v5h-5"></path><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"></path><path d="M8 16H3v5"></path></svg>';
            if ($session) {
                $resync_link = sprintf(
                    '<a href="%1$s" class="integrazo_fwcrm_form-setup-action-edit integrazo_fwcrm_form-logs-resync-btn">%3$s%2$s</a>',
                    esc_url($resync_url),
                    esc_html__('Resync', 'crm-integration-freshworks-any-form'),
                    $resync_icon // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup above.
                );
            } else {
                // Free: looks the same and can be clicked; it explains that Resync is a premium feature.
                $resync_link = sprintf(
                    '<button type="button" class="integrazo_fwcrm_form-setup-action-edit integrazo_fwcrm_form-logs-resync-btn" data-pro-resync="1">%2$s%1$s</button>',
                    esc_html__('Resync', 'crm-integration-freshworks-any-form'),
                    $resync_icon // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup above.
                );
            }

            // Delete is an icon-only button (its name is the tooltip and the screen-reader label).
            $delete_link = sprintf(
                '<a href="%1$s" class="integrazo_fwcrm_form-setup-action-delete integrazo_fwcrm_form-logs-delete-btn" data-confirm="%2$s" title="%3$s" aria-label="%3$s"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></a>',
                esc_url($delete_url),
                esc_attr__('Are you sure you want to delete this error log?', 'crm-integration-freshworks-any-form'),
                esc_attr__('Delete', 'crm-integration-freshworks-any-form')
            );

            return '<div class="integrazo_fwcrm_form-row-actions">' . $view_btn . $resync_link . $delete_link . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped above.
        }

        public function get_bulk_actions()
        {
            return [
                'resync' => __('Resync', 'crm-integration-freshworks-any-form'),
                'delete' => __('Delete', 'crm-integration-freshworks-any-form'),
            ];
        }

        /** The message of a bulk action goes to the same transients the single-row actions use; the page shows them as toasts. */
        public function process_bulk_action()
        {
            if (isset($_POST['integrazo_fwcrm_form_error_log_form_action_nonce'])) {
                $nonce = sanitize_text_field(wp_unslash($_POST['integrazo_fwcrm_form_error_log_form_action_nonce']));
                if (!wp_verify_nonce($nonce, 'integrazo_fwcrm_form_error_log_form_action')) {
                    wp_die(esc_html__('Security check failed. Please try again.', 'crm-integration-freshworks-any-form'));
                }
            }

            $action  = $this->current_action();
            $log_ids = isset($_REQUEST['log_ids']) ? array_map('intval', (array) wp_unslash($_REQUEST['log_ids'])) : [];

            if ('delete' === $action) {
                if (!current_user_can('manage_options')) {
                    return;
                }
                // The deletion is the shared function (the AJAX bulk delete calls the same one).
                $integrazo_fwcrm_form_delete_result = integrazo_fwcrm_form_bulk_delete_logs($log_ids);
                set_transient('integrazo_fwcrm_form_error_log_success', $integrazo_fwcrm_form_delete_result['message'], 300);
                return;
            }

            if ('resync' === $action) {
                if (!integrazo_fwcrm_form_is_valid_key()) {
                    set_transient('integrazo_fwcrm_form_error_log_fail', __('Upgrade to Pro to use the bulk resync option.', 'crm-integration-freshworks-any-form'), 300);
                    return;
                }
                integrazo_fwcrm_form_bulk_resync($log_ids); // Sets integrazo_fwcrm_form_error_log_success / _fail itself.
            }
        }

        public function no_items()
        {
            esc_html_e('No logs found.', 'crm-integration-freshworks-any-form');
        }

        /** The address of the Logs tab with the current filters, changed by $changes (a null value removes a filter). */
        private function url_with(array $changes)
        {
            $args = [
                'page'        => 'crm-integration-freshworks-any-form',
                'tab'         => 'errorlog',
                'status'      => 'all' === $this->filters['status'] ? null : $this->filters['status'],
                'integration' => $this->filters['integration'] ? $this->filters['integration'] : null,
                'message'     => '' === $this->filters['message'] ? null : $this->filters['message'],
                'time'        => '' === $this->filters['time'] ? null : $this->filters['time'],
                'sort'        => 'newest' === $this->filters['sort'] ? null : $this->filters['sort'],
                's'           => '' === $this->filters['search'] ? null : $this->filters['search'],
                'per_page'    => integrazo_fwcrm_form_ErrorLog::DEFAULT_PER_PAGE === $this->filters['per_page'] ? null : $this->filters['per_page'],
                'paged'       => null,
            ];
            $args = array_filter(array_merge($args, $changes), function ($value) {
                return null !== $value;
            });
            return add_query_arg($args, admin_url('admin.php'));
        }

        /**
         * Renders the filter bar, bulk bar, table and pagination footer. The filter controls are plain links and
         * a small script (integrazo_fwcrm_form-logs.js) that opens the address with the chosen filters.
         */
        public function display()
        {
            $items   = $this->items;
            $session = integrazo_fwcrm_form_is_valid_key();
            $filters = $this->filters;

            $db               = new integrazo_fwcrm_form_ErrorLog();
            $error_type_list  = $db->get_unique_error_types();
            $integration_list = $db->get_integrations_with_logs();
            $status_counts    = $db->count_by_status($filters);

            $total       = (int) (isset($this->log_page['total']) ? $this->log_page['total'] : 0);
            $page        = (int) (isset($this->log_page['page']) ? $this->log_page['page'] : 1);
            $pages       = (int) (isset($this->log_page['pages']) ? $this->log_page['pages'] : 1);
            $per_page    = (int) (isset($this->log_page['per_page']) ? $this->log_page['per_page'] : $filters['per_page']);
            $first       = $total ? (($page - 1) * $per_page) + 1 : 0;
            $last        = min($total, $page * $per_page);
            $is_filtered = 'all' !== $filters['status'] || $filters['integration'] || '' !== $filters['message'] || '' !== $filters['time'] || '' !== $filters['search'];
            ?>
            <div class="integrazo_fwcrm_form-setup-filterbar" id="integrazo_fwcrm_form-logs-filterbar"
                data-base-url="<?php echo esc_url(admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=errorlog')); ?>">
                <div class="integrazo_fwcrm_form-setup-search integrazo_fwcrm_form-search-input-wrap">
                    <span class="integrazo_fwcrm_form-search-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.3-4.3"></path></svg>
                    </span>
                    <input type="search" id="integrazo_fwcrm_form-logs-search" class="integrazo_fwcrm_form-input"
                        value="<?php echo esc_attr($filters['search']); ?>"
                        placeholder="<?php esc_attr_e('Search by integration or message…', 'crm-integration-freshworks-any-form'); ?>">
                </div>
                <div class="integrazo_fwcrm_form-setup-status-filters" role="group" aria-label="<?php esc_attr_e('Filter by status', 'crm-integration-freshworks-any-form'); ?>">
                    <?php
                    $status_pills = [
                        'all'     => [__('All', 'crm-integration-freshworks-any-form'), ''],
                        'success' => [__('Success', 'crm-integration-freshworks-any-form'), 'integrazo_fwcrm_form-status-dot-active'],
                        'failed'  => [__('Failed', 'crm-integration-freshworks-any-form'), 'integrazo_fwcrm_form-status-dot-failed'],
                        'skipped' => [__('Skipped', 'crm-integration-freshworks-any-form'), 'integrazo_fwcrm_form-status-dot-skipped'],
                        'test'    => [__('Test', 'crm-integration-freshworks-any-form'), ''],
                    ];
                    foreach ($status_pills as $key => $pill) :
                        ?>
                        <button type="button" class="integrazo_fwcrm_form-status-pill" data-href="<?php echo esc_url($this->url_with(['status' => 'all' === $key ? null : $key])); ?>" data-logs-status="<?php echo esc_attr($key); ?>" aria-pressed="<?php echo $filters['status'] === $key ? 'true' : 'false'; ?>"<?php echo 'skipped' === $key ? ' title="' . esc_attr__('Entries kept out by the integration filter conditions: not sent to Freshsales, nothing went wrong.', 'crm-integration-freshworks-any-form') . '"' : ''; ?>>
                            <?php if ($pill[1]) : ?><span class="integrazo_fwcrm_form-status-dot <?php echo esc_attr($pill[1]); ?>"></span><?php endif; ?>
                            <?php echo esc_html($pill[0]); ?>
                            <span class="integrazo_fwcrm_form-status-pill-count"><?php echo esc_html($status_counts[$key]); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
                <?php
                $message_options = ['all' => __('All messages', 'crm-integration-freshworks-any-form')];
                foreach ($error_type_list as $error_type) {
                    $message_options[(string) $error_type] = (string) $error_type;
                }
                integrazo_fwcrm_form_render_filter_dropdown('integrazo_fwcrm_form-logs-message-dropdown', $message_options, '' === $filters['message'] || !isset($message_options[$filters['message']]) ? 'all' : $filters['message']);

                $integration_options = ['all' => __('All integrations', 'crm-integration-freshworks-any-form')];
                foreach ($integration_list as $integration_row) {
                    $integration_options[(string) $integration_row->integration_id] = (string) $integration_row->integration_name;
                }
                integrazo_fwcrm_form_render_filter_dropdown('integrazo_fwcrm_form-logs-integration-dropdown', $integration_options, isset($integration_options[(string) $filters['integration']]) ? (string) $filters['integration'] : 'all');

                integrazo_fwcrm_form_render_filter_dropdown('integrazo_fwcrm_form-logs-time-dropdown', [
                    'all'          => __('All time', 'crm-integration-freshworks-any-form'),
                    'today'        => __('Today', 'crm-integration-freshworks-any-form'),
                    'yesterday'    => __('Yesterday', 'crm-integration-freshworks-any-form'),
                    'last_7_days'  => __('Last 7 days', 'crm-integration-freshworks-any-form'),
                    'last_30_days' => __('Last 30 days', 'crm-integration-freshworks-any-form'),
                ], '' === $filters['time'] ? 'all' : $filters['time']);

                integrazo_fwcrm_form_render_filter_dropdown('integrazo_fwcrm_form-logs-sort-dropdown', [
                    'newest'       => __('Newest', 'crm-integration-freshworks-any-form'),
                    'oldest'       => __('Oldest', 'crm-integration-freshworks-any-form'),
                    'most_retries' => __('Most retries', 'crm-integration-freshworks-any-form'),
                ], $filters['sort']);
                ?>
            </div>

            <div class="integrazo_fwcrm_form-bulkbar integrazo_fwcrm_form-hidden" id="integrazo_fwcrm_form-logs-bulkbar">
                <span class="integrazo_fwcrm_form-bulkbar-count" id="integrazo_fwcrm_form-logs-selected-count"></span>
                <?php if ($session) : ?>
                    <button type="submit" name="action" value="resync" class="integrazo_fwcrm_form-bulkbar-btn">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"></path><path d="M21 3v5h-5"></path><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"></path><path d="M8 16H3v5"></path></svg>
                        <?php esc_html_e('Resync', 'crm-integration-freshworks-any-form'); ?>
                    </button>
                <?php else : ?>
                    <button type="button" class="integrazo_fwcrm_form-bulkbar-btn" data-pro-resync="1">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"></path><path d="M21 3v5h-5"></path><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"></path><path d="M8 16H3v5"></path></svg>
                        <?php esc_html_e('Resync', 'crm-integration-freshworks-any-form'); ?>
                    </button>
                <?php endif; ?>
                <button type="submit" name="action" value="delete" class="integrazo_fwcrm_form-bulkbar-btn integrazo_fwcrm_form-bulkbar-btn-danger" data-confirm="<?php esc_attr_e('Delete the selected error logs? This action cannot be undone.', 'crm-integration-freshworks-any-form'); ?>">
                    <?php esc_html_e('Delete', 'crm-integration-freshworks-any-form'); ?>
                </button>
                <button type="button" class="integrazo_fwcrm_form-bulkbar-clear" id="integrazo_fwcrm_form-logs-bulkbar-clear" title="<?php esc_attr_e('Clear selection', 'crm-integration-freshworks-any-form'); ?>" aria-label="<?php esc_attr_e('Clear selection', 'crm-integration-freshworks-any-form'); ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>
                </button>
            </div>

            <div class="integrazo_fwcrm_form-setup-table-card">
                <div class="integrazo_fwcrm_form-setup-table-scroll">
                <table class="integrazo_fwcrm_form-setup-table-list">
                    <thead>
                        <tr>
                            <th class="integrazo_fwcrm_form-col-checkbox"><input type="checkbox" id="integrazo_fwcrm_form-logs-select-all" aria-label="<?php esc_attr_e('Select all', 'crm-integration-freshworks-any-form'); ?>" /></th>
                            <th class="integrazo_fwcrm_form-col-sno"><?php esc_html_e('#', 'crm-integration-freshworks-any-form'); ?></th>
                            <th><?php esc_html_e('Status', 'crm-integration-freshworks-any-form'); ?></th>
                            <th><?php esc_html_e('Integration', 'crm-integration-freshworks-any-form'); ?></th>
                            <th><?php esc_html_e('Message', 'crm-integration-freshworks-any-form'); ?></th>
                            <th><?php esc_html_e('Retries', 'crm-integration-freshworks-any-form'); ?></th>
                            <th><?php esc_html_e('When', 'crm-integration-freshworks-any-form'); ?></th>
                            <th class="integrazo_fwcrm_form-col-actions"><?php esc_html_e('Actions', 'crm-integration-freshworks-any-form'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="integrazo_fwcrm_form-logs-table-body">
                        <?php if (empty($items)) : ?>
                            <tr class="integrazo_fwcrm_form-setup-no-items">
                                <td colspan="8"><?php echo $is_filtered ? esc_html__('No logs match your filters.', 'crm-integration-freshworks-any-form') : esc_html__('No logs found.', 'crm-integration-freshworks-any-form'); ?></td>
                            </tr>
                        <?php else :
                            $sno = ($page - 1) * $per_page;
                            foreach ($items as $item) :
                                $sno++;
                                $message_code = isset($item->error_type) ? $item->error_type : '';
                                $is_ok        = integrazo_fwcrm_form_ErrorLog::STATUS_SUCCESS === $message_code;
                                $is_skipped   = integrazo_fwcrm_form_ErrorLog::STATUS_FILTERED === $message_code;
                                $is_test      = integrazo_fwcrm_form_ErrorLog::STATUS_TEST === $message_code;
                                if ($is_test) {
                                    // A test run shows what happened: the tick when Freshsales created the record (its id is kept in the log),
                                    // the cross when it did not (for example the email already exists).
                                    $is_ok = !empty($item->crm_record_id);
                                }
                                ?>
                            <tr data-status="<?php echo $is_test ? 'test' : ($is_ok ? 'success' : ($is_skipped ? 'skipped' : 'failed')); ?>">
                                <td class="integrazo_fwcrm_form-col-checkbox"><?php echo $this->column_cb($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td class="integrazo_fwcrm_form-col-sno"><?php echo esc_html($sno); ?></td>
                                <td>
                                    <span class="integrazo_fwcrm_form-log-status <?php echo $is_ok ? 'integrazo_fwcrm_form-log-status--ok' : ($is_skipped ? 'integrazo_fwcrm_form-log-status--skipped' : 'integrazo_fwcrm_form-log-status--fail'); ?>" title="<?php echo $is_test ? ($is_ok ? esc_attr__('Test run: record added', 'crm-integration-freshworks-any-form') : esc_attr__('Test run: failed', 'crm-integration-freshworks-any-form')) : ($is_ok ? esc_attr__('Success', 'crm-integration-freshworks-any-form') : ($is_skipped ? esc_attr__('Skipped by filter', 'crm-integration-freshworks-any-form') : esc_attr__('Failed', 'crm-integration-freshworks-any-form'))); ?>">
                                        <?php echo $is_skipped ? '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"></path></svg>' : ($is_ok ? '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>' : '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?>
                                        <span class="screen-reader-text"><?php echo $is_test ? ($is_ok ? esc_html__('Test run: record added', 'crm-integration-freshworks-any-form') : esc_html__('Test run: failed', 'crm-integration-freshworks-any-form')) : ($is_ok ? esc_html__('Success', 'crm-integration-freshworks-any-form') : ($is_skipped ? esc_html__('Skipped by filter', 'crm-integration-freshworks-any-form') : esc_html__('Failed', 'crm-integration-freshworks-any-form'))); ?></span>
                                    </span>
                                </td>
                                <td><?php echo $this->column_integration_name($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_error_type($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_retry_count($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_updated_at($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td class="integrazo_fwcrm_form-col-actions"><?php echo $this->column_action($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                            </tr>
                            <?php endforeach;
                        endif; ?>
                    </tbody>
                </table>
                </div>

                <div class="integrazo_fwcrm_form-setup-footer">
                    <div class="integrazo_fwcrm_form-setup-footer-left">
                        <span id="integrazo_fwcrm_form-logs-showing-text">
                            <?php
                            echo $total
                                ? esc_html(sprintf(
                                    /* translators: 1: first row number, 2: last row number, 3: total number of logs */
                                    __('Showing %1$s–%2$s of %3$s logs', 'crm-integration-freshworks-any-form'),
                                    $first,
                                    $last,
                                    $total
                                ))
                                : esc_html__('No logs found.', 'crm-integration-freshworks-any-form');
                            ?>
                        </span>
                    </div>
                    <div class="integrazo_fwcrm_form-setup-footer-right">
                        <?php
                        integrazo_fwcrm_form_render_filter_dropdown('integrazo_fwcrm_form-logs-per-page', [
                            '10'  => __('10 / page', 'crm-integration-freshworks-any-form'),
                            '20'  => __('20 / page', 'crm-integration-freshworks-any-form'),
                            '50'  => __('50 / page', 'crm-integration-freshworks-any-form'),
                            '100' => __('100 / page', 'crm-integration-freshworks-any-form'),
                        ], (string) $per_page, 'up');
                        ?>
                        <nav class="integrazo_fwcrm_form-setup-pager" id="integrazo_fwcrm_form-logs-pager" aria-label="<?php esc_attr_e('Pagination', 'crm-integration-freshworks-any-form'); ?>">
                            <?php if ($page > 1) : ?>
                                <a class="integrazo_fwcrm_form-pager-btn" href="<?php echo esc_url($this->url_with(['paged' => $page - 1])); ?>" aria-label="<?php esc_attr_e('Previous page', 'crm-integration-freshworks-any-form'); ?>">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                </a>
                            <?php else : ?>
                                <span class="integrazo_fwcrm_form-pager-btn is-disabled" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"></path></svg></span>
                            <?php endif; ?>
                            <span class="integrazo_fwcrm_form-pager-pages">
                                <?php
                                // A window of pages around the current one (with the first and last), so a long log stays short.
                                $shown = array_unique(array_filter([1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $pages], function ($n) use ($pages) {
                                    return $n >= 1 && $n <= $pages;
                                }));
                                sort($shown);
                                $previous = 0;
                                foreach ($shown as $n) :
                                    if ($previous && $n - $previous > 1) :
                                        ?>
                                        <span class="integrazo_fwcrm_form-pager-gap" aria-hidden="true">…</span>
                                    <?php endif; ?>
                                    <a class="integrazo_fwcrm_form-pager-page" href="<?php echo esc_url($this->url_with(['paged' => $n])); ?>" aria-current="<?php echo $n === $page ? 'true' : 'false'; ?>"><?php echo esc_html($n); ?></a>
                                    <?php
                                    $previous = $n;
                                endforeach;
                                ?>
                            </span>
                            <?php if ($page < $pages) : ?>
                                <a class="integrazo_fwcrm_form-pager-btn" href="<?php echo esc_url($this->url_with(['paged' => $page + 1])); ?>" aria-label="<?php esc_attr_e('Next page', 'crm-integration-freshworks-any-form'); ?>">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                                </a>
                            <?php else : ?>
                                <span class="integrazo_fwcrm_form-pager-btn is-disabled" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"></path></svg></span>
                            <?php endif; ?>
                        </nav>
                    </div>
                </div>
            </div>
            <?php
        }
    }
}
