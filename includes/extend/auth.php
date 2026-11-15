<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

// Check if the class already exists to avoid redeclaration.
if (!class_exists('integrazo_fwcrm_form_Accounts_Extend')) {

    class integrazo_fwcrm_form_Accounts_Extend extends WP_List_Table
    {
        public function __construct()
        {
            parent::__construct([
                'singular' => __('Connection', 'crm-integration-freshworks-any-form'),
                'plural'   => __('Connections', 'crm-integration-freshworks-any-form'),
                'ajax'     => false,
            ]);
        }

        public function get_columns()
        {
            return [
                'sno'           => __('#', 'crm-integration-freshworks-any-form'),
                'account_name'  => __('Connection', 'crm-integration-freshworks-any-form'),
                'service_name'  => __('Service', 'crm-integration-freshworks-any-form'),
                'domain'        => __('Domain', 'crm-integration-freshworks-any-form'),
                'status'        => __('Status', 'crm-integration-freshworks-any-form'),
                'used_by'       => __('Used by', 'crm-integration-freshworks-any-form'),
                'modified_time' => __('Modified', 'crm-integration-freshworks-any-form'),
                'action'        => __('Actions', 'crm-integration-freshworks-any-form'),
            ];
        }

        public function prepare_items()
        {
            $this->_column_headers = [$this->get_columns(), [], []];

            $account_items = (new integrazo_fwcrm_form_Account_Table())->get_account_data();
            $this->items   = (is_array($account_items) && !empty($account_items)) ? $account_items : [];
        }

        protected function column_account_name($item)
        {
            $name = isset($item['account_name']) && '' !== $item['account_name'] ? $item['account_name'] : __('No name', 'crm-integration-freshworks-any-form');

            return sprintf(
                '<span class="integrazo_fwcrm_form-form-cell"><span class="integrazo_fwcrm_form-setup-truncate" title="%1$s">%1$s</span></span>',
                esc_attr($name)
            );
        }

        /** The Freshworks product of the connection (a badge; this plugin has one product). */
        protected function column_service_name($item)
        {
            return '<span class="integrazo_fwcrm_form-badge integrazo_fwcrm_form-conn-badge integrazo_fwcrm_form-badge-zoho">' . esc_html__('Freshworks CRM', 'crm-integration-freshworks-any-form') . '</span>';
        }

        /** The host of the account address (the full address is the cell's tooltip). */
        protected function column_domain($item)
        {
            $url  = isset($item['instance_url']) ? (string) $item['instance_url'] : '';
            $host = wp_parse_url($url, PHP_URL_HOST);

            return sprintf(
                '<span class="integrazo_fwcrm_form-setup-truncate" title="%1$s">%2$s</span>',
                esc_attr($url),
                esc_html($host ? $host : $url)
            );
        }

        /**
         * "Invalid API key" badge (Freshsales answered 401 for this connection's key), then the "Test connection" button;
         * its result is shown as a toast after a real check.
         */
        protected function column_status($item)
        {
            $account_id = isset($item['account_id']) ? (int) $item['account_id'] : 0;
            $badge      = ($account_id && integrazo_fwcrm_form_API::is_key_flagged($account_id))
                ? '<span class="integrazo_fwcrm_form-reconnect-badge" title="' . esc_attr__('Freshsales no longer accepts the API key of this connection. Edit the connection and enter a valid key.', 'crm-integration-freshworks-any-form') . '">' . esc_html__('Invalid API key', 'crm-integration-freshworks-any-form') . '</span> '
                : '';

            return $badge . sprintf(
                '<button type="button" class="integrazo_fwcrm_form-conn-test-btn" data-account-id="%1$d" data-label="%2$s">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><path d="m9 11 3 3L22 4"></path></svg>
                    <span class="integrazo_fwcrm_form-conn-test-label">%2$s</span>
                </button>',
                $account_id,
                esc_html__('Test connection', 'crm-integration-freshworks-any-form')
            );
        }

        /** The number of integrations that send through the connection ($used_by comes from display(): one query for all rows). */
        protected function column_used_by($item, $used_by = 0)
        {
            return esc_html(sprintf(
                /* translators: %d: number of integrations that use this connection */
                _n('%d integration', '%d integrations', $used_by, 'crm-integration-freshworks-any-form'),
                $used_by
            ));
        }

        /**
         * When the connection was last changed (renamed, reconnected...), with the time so it is clear how recent it is.
         * Falls back to the date it was added.
         */
        protected function column_modified_time($item)
        {
            $row = (object) $item;
            $ts  = integrazo_fwcrm_form_row_timestamp($row, 'modified_time');
            if (!$ts) {
                $ts = integrazo_fwcrm_form_row_timestamp($row, 'added_time');
            }
            if (!$ts) {
                return esc_html__('Not available', 'crm-integration-freshworks-any-form');
            }

            return sprintf(
                '<span class="integrazo_fwcrm_form-modified-cell" title="%1$s"><span class="integrazo_fwcrm_form-modified-date">%2$s</span><span class="integrazo_fwcrm_form-modified-time">%3$s</span></span>',
                esc_attr(integrazo_fwcrm_form_format_timestamp($ts)),
                esc_html(wp_date('d M Y', $ts)),
                esc_html(
                    sprintf(
                        /* translators: 1: time of day, 2: how long ago (e.g. "5 mins") */
                        __('%1$s · %2$s ago', 'crm-integration-freshworks-any-form'),
                        wp_date(get_option('time_format'), $ts),
                        integrazo_fwcrm_form_time_ago($ts)
                    )
                )
            );
        }

        protected function column_action($item, $used_by = 0)
        {
            $account_id = isset($item['account_id']) ? (int) $item['account_id'] : 0;

            // The same Edit and Delete addresses and nonces the Accounts tab has always used (Delete is the old address on tab=accounts).
            $edit_url = add_query_arg([
                'page'      => 'crm-integration-freshworks-any-form',
                'tab'       => 'settings',
                'menu'      => 'connections',
                'ac_action' => 'edit',
                'ac_id'     => $account_id,
                '_wpnonce'  => wp_create_nonce('integrazo_fwcrm_form_edit_account_nonce'),
            ], admin_url('admin.php'));

            $delete_url = add_query_arg([
                'page'      => 'crm-integration-freshworks-any-form',
                'tab'       => 'accounts',
                'ac_action' => 'delete',
                'ac_id'     => $account_id,
                '_wpnonce'  => wp_create_nonce('integrazo_fwcrm_form_delete_account_' . $account_id),
            ], admin_url('admin.php'));

            if ($used_by > 0) {
                $delete_confirm = sprintf(
                    /* translators: %d: number of integrations using this connection */
                    _n(
                        'This connection is used by %d integration. Removing it will also delete that integration and its logs. This action cannot be undone. Continue?',
                        'This connection is used by %d integrations. Removing it will also delete those integrations and their logs. This action cannot be undone. Continue?',
                        $used_by,
                        'crm-integration-freshworks-any-form'
                    ),
                    $used_by
                );
            } else {
                $delete_confirm = __('Deleting this connection will also remove its integrations and error logs. This action cannot be undone.', 'crm-integration-freshworks-any-form');
            }

            return sprintf(
                '<div class="integrazo_fwcrm_form-row-actions">
                    <a href="%1$s" class="integrazo_fwcrm_form-setup-action-edit" data-account-id="%3$d" data-account-name="%4$s" data-domain="%11$s"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"></path></svg>%2$s</a>
                    <button type="button" class="integrazo_fwcrm_form-row-menu-btn"
                        data-account-id="%3$d"
                        data-account-name="%4$s"
                        data-domain="%11$s"
                        data-delete-url="%5$s"
                        data-delete-confirm="%6$s"
                        data-edit-url="%1$s"
                        aria-haspopup="true" aria-expanded="false" aria-label="%7$s">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"></circle><circle cx="12" cy="12" r="2"></circle><circle cx="19" cy="12" r="2"></circle></svg>
                    </button>
                </div>',
                esc_url($edit_url),
                esc_html__('Edit', 'crm-integration-freshworks-any-form'),
                $account_id,
                esc_attr(isset($item['account_name']) ? $item['account_name'] : ''),
                esc_url($delete_url),
                esc_attr($delete_confirm),
                esc_attr__('More options', 'crm-integration-freshworks-any-form'),
                '',
                esc_attr__('Enter a new API key for this connection', 'crm-integration-freshworks-any-form'),
                esc_html__('Edit key', 'crm-integration-freshworks-any-form'),
                esc_attr(isset($item['instance_url']) ? $item['instance_url'] : '')
            );
        }

        public function no_items()
        {
            esc_html_e('No connections yet.', 'crm-integration-freshworks-any-form');
        }

        /** The table card with paging (a site usually has a handful of connections; the footer pages them on the screen). */
        public function display()
        {
            $items = $this->items;

            // "Used by" for every row from one read of the integrations.
            $usage_counts = [];
            foreach ((array) (new integrazo_fwcrm_form_FieldMapping())->get_all_mappings() as $mapping) {
                $mapped_account = (int) $mapping->account_id;
                $usage_counts[$mapped_account] = (isset($usage_counts[$mapped_account]) ? $usage_counts[$mapped_account] : 0) + 1;
            }
            ?>
            <?php // Without the router (or when the AJAX request fails) Rename is sent as a plain form post; the card carries what that needs. ?>
            <div class="integrazo_fwcrm_form-setup-table-card" id="integrazo_fwcrm_form-connections-card"
                data-fb-url="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                data-fb-rename="<?php echo esc_attr(integrazo_fwcrm_form_fallback_nonce('connection_rename')); ?>">
                <div class="integrazo_fwcrm_form-setup-table-scroll">
                <table class="integrazo_fwcrm_form-setup-table-list">
                    <thead>
                        <tr>
                            <?php foreach ($this->get_columns() as $key => $label) : ?>
                                <th class="<?php echo 'sno' === $key ? 'integrazo_fwcrm_form-col-sno' : ('action' === $key ? 'integrazo_fwcrm_form-col-actions' : ''); ?>"><?php echo esc_html($label); ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody id="integrazo_fwcrm_form-connections-table-body">
                        <?php if (empty($items)) : ?>
                            <tr class="integrazo_fwcrm_form-setup-no-items">
                                <td colspan="8"><?php $this->no_items(); ?></td>
                            </tr>
                        <?php else : $sno = 1; foreach ($items as $item) :
                            $used_by = isset($usage_counts[(int) (isset($item['account_id']) ? $item['account_id'] : 0)]) ? $usage_counts[(int) $item['account_id']] : 0;
                            ?>
                            <tr>
                                <td class="integrazo_fwcrm_form-col-sno"><?php echo esc_html($sno++); ?></td>
                                <td><?php echo $this->column_account_name($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_service_name($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_domain($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_status($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_used_by($item, $used_by); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_modified_time($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td class="integrazo_fwcrm_form-col-actions"><?php echo $this->column_action($item, $used_by); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
                </div>

                <?php if (!empty($items)) : ?>
                    <div class="integrazo_fwcrm_form-setup-footer">
                        <div class="integrazo_fwcrm_form-setup-footer-left">
                            <span id="integrazo_fwcrm_form-connections-showing-text"></span>
                        </div>
                        <div class="integrazo_fwcrm_form-setup-footer-right">
                            <?php
                            integrazo_fwcrm_form_render_filter_dropdown('integrazo_fwcrm_form-connections-per-page', [
                                '10'  => __('10 / page', 'crm-integration-freshworks-any-form'),
                                '20'  => __('20 / page', 'crm-integration-freshworks-any-form'),
                                '50'  => __('50 / page', 'crm-integration-freshworks-any-form'),
                                '100' => __('100 / page', 'crm-integration-freshworks-any-form'),
                            ], '10', 'up');
                            ?>
                            <div class="integrazo_fwcrm_form-setup-pager" id="integrazo_fwcrm_form-connections-pager">
                                <button type="button" class="integrazo_fwcrm_form-pager-btn" id="integrazo_fwcrm_form-connections-prev" aria-label="<?php esc_attr_e('Previous page', 'crm-integration-freshworks-any-form'); ?>">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"></path></svg>
                                </button>
                                <span id="integrazo_fwcrm_form-connections-pages" class="integrazo_fwcrm_form-pager-pages"></span>
                                <button type="button" class="integrazo_fwcrm_form-pager-btn" id="integrazo_fwcrm_form-connections-next" aria-label="<?php esc_attr_e('Next page', 'crm-integration-freshworks-any-form'); ?>">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"></path></svg>
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="integrazo_fwcrm_form-row-menu-panel" id="integrazo_fwcrm_form-connections-row-menu" hidden>
                <button type="button" class="integrazo_fwcrm_form-row-menu-item" data-row-action="rename">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg>
                    <?php esc_html_e('Rename', 'crm-integration-freshworks-any-form'); ?>
                </button>
                <div class="integrazo_fwcrm_form-row-menu-divider"></div>
                <button type="button" class="integrazo_fwcrm_form-row-menu-item integrazo_fwcrm_form-row-menu-item-danger" data-row-action="delete">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                    <?php esc_html_e('Remove connection', 'crm-integration-freshworks-any-form'); ?>
                </button>
            </div>
            <?php
        }
    }
}
