<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

// Check if the class already exists to avoid redeclaration.
if (!class_exists('integrazo_fwcrm_form_Setup_Extend')) {

    class integrazo_fwcrm_form_Setup_Extend extends WP_List_Table
    {
        public function __construct()
        {
            parent::__construct([
                'singular' => __('Form Integration', 'crm-integration-freshworks-any-form'),
                'plural'   => __('Form Integrations', 'crm-integration-freshworks-any-form'),
                'ajax'     => false,
            ]);
        }

        public function get_columns()
        {
            return [
                'integration_name'   => __('Integration', 'crm-integration-freshworks-any-form'),
                'form'               => __('Form', 'crm-integration-freshworks-any-form'),
                'sends_to'           => __('Sends to', 'crm-integration-freshworks-any-form'),
                'integration_status' => __('Status', 'crm-integration-freshworks-any-form'),
                'added_time'         => __('Modified', 'crm-integration-freshworks-any-form'),
                'action'             => __('Actions', 'crm-integration-freshworks-any-form'),
            ];
        }

        /**
         * Loads every integration (no server-side slicing) so the filter bar, status counts and pagination in
         * display() all work in the browser (integrazo_fwcrm_form-setup.js) without any new request.
         */
        public function prepare_items()
        {
            $this->_column_headers = [$this->get_columns(), [], []];

            $data = (new integrazo_fwcrm_form_FieldMapping())->get_all_mappings();
            $data = is_array($data) ? $data : [];

            // Default order: recently modified first.
            usort($data, function ($a, $b) {
                return integrazo_fwcrm_form_row_timestamp($b, 'updated_at') <=> integrazo_fwcrm_form_row_timestamp($a, 'updated_at');
            });

            $this->items = $data;
        }

        protected function column_integration_name($item)
        {
            // Long names are cut with an ellipsis; the full name shows on hover.
            $name = sprintf(
                '<span class="integrazo_fwcrm_form-setup-truncate" title="%1$s">%2$s</span>',
                esc_attr($item->integration_name),
                esc_html($item->integration_name)
            );

            // Freshsales rejected the API key of its connection: a warning icon, with the reason in the shared hover
            // tooltip (same one as the Pro lock icon).
            $account_id = (int) $item->account_id;
            $account    = $account_id ? (new integrazo_fwcrm_form_Account_Table())->get_single_account_data($account_id) : null;
            if ($account_id && $account && integrazo_fwcrm_form_API::is_key_flagged($account_id)) {
                $tip   = __('The API key of this integration\'s Freshsales connection was rejected. New form entries are not sent to Freshsales until you enter a valid key in Settings → Connections.', 'crm-integration-freshworks-any-form');
                $name .= sprintf(
                    ' <span class="integrazo_fwcrm_form-pro-lock integrazo_fwcrm_form-reconnect-flag" tabindex="0" role="img" aria-label="%1$s" data-tooltip="%1$s"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"></path><path d="M12 9v4"></path><path d="M12 17h.01"></path></svg></span>',
                    esc_attr($tip)
                );
            }

            return $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the name is escaped above, the icon markup is built with esc_attr().
        }

        protected function column_form($item)
        {
            $badge     = integrazo_fwcrm_form_form_badge($item->form_group_id);
            $form_name = (new integrazo_fwcrm_form_FormNames())->getFormName((int) $item->form_group_id, $item->form_id);

            if ($badge['icon_url']) {
                $icon_html = sprintf(
                    '<span class="integrazo_fwcrm_form-form-icon-wrap" title="%1$s"><img class="integrazo_fwcrm_form-form-icon" src="%2$s" alt="%1$s" width="18" height="18"></span>',
                    esc_attr($badge['type']),
                    esc_url($badge['icon_url'])
                );
            } else {
                $icon_html = sprintf(
                    '<span class="integrazo_fwcrm_form-form-badge integrazo_fwcrm_form-form-badge-%1$s" title="%2$s">%3$s</span>',
                    esc_attr($badge['slug']),
                    esc_attr($badge['type']),
                    esc_html($badge['abbr'])
                );
            }

            return sprintf(
                '<span class="integrazo_fwcrm_form-form-cell">%1$s<span class="integrazo_fwcrm_form-setup-truncate" title="%2$s">%2$s</span></span>',
                $icon_html,
                esc_attr($form_name)
            );
        }

        protected function column_sends_to($item)
        {
            // module_name holds the Freshsales module (contacts or sales_accounts).
            $target = integrazo_fwcrm_form_module_label($item->module_name);

            return sprintf(
                '<span class="integrazo_fwcrm_form-setup-truncate" title="%3$s">%1$s &rarr; %2$s</span>',
                esc_html__('Freshsales', 'crm-integration-freshworks-any-form'),
                esc_html($target),
                esc_attr(__('Freshsales', 'crm-integration-freshworks-any-form') . ' → ' . $target)
            );
        }

        protected function column_added_time($item)
        {
            $modified_ts = integrazo_fwcrm_form_row_timestamp($item, 'updated_at');
            if (!$modified_ts) {
                return esc_html__('Not available', 'crm-integration-freshworks-any-form');
            }

            return sprintf(
                /* translators: %s: human-readable time difference, e.g. "2 days" */
                esc_html__('%s ago', 'crm-integration-freshworks-any-form'),
                esc_html(integrazo_fwcrm_form_time_ago($modified_ts))
            );
        }

        protected function column_integration_status($item)
        {
            // Premium features in use without a valid licence: the integration is paused and its switch is locked,
            // with a lock icon that says why.
            $tip = '';
            if (!integrazo_fwcrm_form_is_valid_key()) {
                $reasons = integrazo_fwcrm_form_FieldMapping::get_pro_feature_reasons($item->field_mapping, $item->record_action, (int) $item->integration_id);
                if (!empty($reasons)) {
                    $tip = integrazo_fwcrm_form_FieldMapping::pro_block_message($reasons);
                }
            }
            $is_locked = '' !== $tip;

            $lock = '';
            if ($is_locked) {
                $lock = sprintf(
                    '<span class="integrazo_fwcrm_form-pro-lock" tabindex="0" role="img" aria-label="%1$s" data-tooltip="%1$s"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg></span>',
                    esc_attr($tip)
                );
            }

            return sprintf(
                '<div class="integrazo_fwcrm_form-status-cell">
                    <label class="integrazo_fwcrm_form-setup-toggle-switch%1$s">
                        <input type="checkbox" class="integrazo_fwcrm_form-setup-toggle-input" %2$s%3$s data-integration-id="%4$d" aria-label="%5$s">
                        <span class="integrazo_fwcrm_form-setup-toggle-slider"></span>
                    </label>%6$s
                </div>',
                $is_locked ? ' is-pro-locked' : '',
                ($item->integration_status == 1) ? 'checked' : '',
                $is_locked ? ' disabled' : '',
                (int) $item->integration_id,
                esc_attr__('Active', 'crm-integration-freshworks-any-form'),
                $lock // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_attr().
            );
        }

        protected function column_action($item)
        {
            // The same address and nonce the list has always used for Edit and Delete.
            $edit_url = add_query_arg(
                [
                    'page'     => 'crm-integration-freshworks-any-form',
                    'tab'      => 'setup',
                    'action'   => 'edit',
                    'setup_id' => $item->integration_id,
                    '_wpnonce' => wp_create_nonce('edit_setup_nonce'),
                ],
                admin_url('admin.php')
            );

            $delete_url = add_query_arg(
                [
                    'page'     => 'crm-integration-freshworks-any-form',
                    'tab'      => 'setup',
                    'action'   => 'delete',
                    'setup_id' => $item->integration_id,
                    '_wpnonce' => wp_create_nonce('delete_setup_nonce'),
                ],
                admin_url('admin.php')
            );

            // Opens the Logs tab with this integration already chosen in its filter.
            $view_logs_url = add_query_arg(
                [
                    'page'        => 'crm-integration-freshworks-any-form',
                    'tab'         => 'errorlog',
                    'integration' => $item->integration_id,
                ],
                admin_url('admin.php')
            );

            $delete_confirm = __('Are you sure you want to delete this integration?', 'crm-integration-freshworks-any-form')
                . "\n\n"
                . __('Warning: Deleting this integration will also remove its logs. This action is irreversible. Do you want to continue?', 'crm-integration-freshworks-any-form');

            return sprintf(
                '<div class="integrazo_fwcrm_form-row-actions">
                    <a href="%1$s" class="integrazo_fwcrm_form-setup-action-edit"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg>%2$s</a>
                    <button type="button" class="integrazo_fwcrm_form-row-menu-btn"
                        data-integration-id="%3$d"
                        data-integration-name="%4$s"
                        data-delete-url="%5$s"
                        data-delete-confirm="%6$s"
                        data-view-logs-url="%7$s"
                        aria-haspopup="true" aria-expanded="false" aria-label="%8$s">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"></circle><circle cx="12" cy="12" r="2"></circle><circle cx="19" cy="12" r="2"></circle></svg>
                    </button>
                </div>',
                esc_url($edit_url),
                esc_html__('Edit', 'crm-integration-freshworks-any-form'),
                (int) $item->integration_id,
                esc_attr($item->integration_name),
                esc_url($delete_url),
                esc_attr($delete_confirm),
                esc_url($view_logs_url),
                esc_attr__('More options', 'crm-integration-freshworks-any-form')
            );
        }

        public function no_items()
        {
            esc_html_e('No integrations found.', 'crm-integration-freshworks-any-form');
        }

        /**
         * Renders the filter bar, table and pagination footer. Filtering, sorting and paging run in the browser
         * (integrazo_fwcrm_form-setup.js) over the full set of rows rendered here.
         */
        public function display()
        {
            $items        = $this->items;
            $total        = count($items);
            $active_count = 0;
            $plugins      = []; // slug => name of the form plugins in use, for the filter
            foreach ($items as $item) {
                if ($item->integration_status == 1) {
                    $active_count++;
                }
                $badge = integrazo_fwcrm_form_form_badge($item->form_group_id);
                if ('' !== $badge['type']) {
                    $plugins[$badge['slug']] = $badge['type'];
                }
            }
            $paused_count = $total - $active_count;
            ?>
            <div class="integrazo_fwcrm_form-setup-filterbar">
                <div class="integrazo_fwcrm_form-setup-search integrazo_fwcrm_form-search-input-wrap">
                    <span class="integrazo_fwcrm_form-search-icon" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.3-4.3"></path></svg>
                    </span>
                    <input type="search" id="integrazo_fwcrm_form-setup-search" class="integrazo_fwcrm_form-input"
                        placeholder="<?php esc_attr_e('Search integrations or forms…', 'crm-integration-freshworks-any-form'); ?>">
                </div>
                <div class="integrazo_fwcrm_form-setup-status-filters" role="group" aria-label="<?php esc_attr_e('Filter by status', 'crm-integration-freshworks-any-form'); ?>">
                    <button type="button" class="integrazo_fwcrm_form-status-pill" data-status-filter="all" aria-pressed="true">
                        <?php esc_html_e('All', 'crm-integration-freshworks-any-form'); ?>
                        <span class="integrazo_fwcrm_form-status-pill-count"><?php echo esc_html($total); ?></span>
                    </button>
                    <button type="button" class="integrazo_fwcrm_form-status-pill" data-status-filter="1" aria-pressed="false">
                        <span class="integrazo_fwcrm_form-status-dot integrazo_fwcrm_form-status-dot-active"></span>
                        <?php esc_html_e('Active', 'crm-integration-freshworks-any-form'); ?>
                        <span class="integrazo_fwcrm_form-status-pill-count"><?php echo esc_html($active_count); ?></span>
                    </button>
                    <button type="button" class="integrazo_fwcrm_form-status-pill" data-status-filter="0" aria-pressed="false">
                        <span class="integrazo_fwcrm_form-status-dot integrazo_fwcrm_form-status-dot-paused"></span>
                        <?php esc_html_e('Paused', 'crm-integration-freshworks-any-form'); ?>
                        <span class="integrazo_fwcrm_form-status-pill-count"><?php echo esc_html($paused_count); ?></span>
                    </button>
                </div>
                <?php
                // Form plugin filter (replaces the CRM plugin's "All services"): only the plugins that are in use.
                if (count($plugins) > 1) {
                    integrazo_fwcrm_form_render_filter_dropdown('integrazo_fwcrm_form-setup-plugin-dropdown', array_merge(['all' => __('All form plugins', 'crm-integration-freshworks-any-form')], $plugins), 'all');
                }

                integrazo_fwcrm_form_render_filter_dropdown('integrazo_fwcrm_form-setup-sort-dropdown', [
                    'modified_desc' => __('Recently modified', 'crm-integration-freshworks-any-form'),
                    'name_asc'      => __('Integration name A–Z', 'crm-integration-freshworks-any-form'),
                    'name_desc'     => __('Integration name Z–A', 'crm-integration-freshworks-any-form'),
                    'form_asc'      => __('Form name A–Z', 'crm-integration-freshworks-any-form'),
                    'form_desc'     => __('Form name Z–A', 'crm-integration-freshworks-any-form'),
                ], 'modified_desc');
                ?>
            </div>

            <?php
            // Bulk bar of the list: Activate / Pause / Delete the ticked integrations. Without the router (or when the AJAX
            // request fails) the same action is sent as a plain form post, so the table card carries what that needs.
            ?>
            <div class="integrazo_fwcrm_form-bulkbar integrazo_fwcrm_form-hidden" id="integrazo_fwcrm_form-setup-bulkbar">
                <span class="integrazo_fwcrm_form-bulkbar-count" id="integrazo_fwcrm_form-setup-selected-count"></span>
                <button type="button" class="integrazo_fwcrm_form-bulkbar-btn" data-bulk-action="activate">
                    <span class="integrazo_fwcrm_form-status-dot integrazo_fwcrm_form-status-dot-active"></span>
                    <?php esc_html_e('Activate', 'crm-integration-freshworks-any-form'); ?>
                </button>
                <button type="button" class="integrazo_fwcrm_form-bulkbar-btn" data-bulk-action="pause">
                    <span class="integrazo_fwcrm_form-status-dot integrazo_fwcrm_form-status-dot-paused"></span>
                    <?php esc_html_e('Pause', 'crm-integration-freshworks-any-form'); ?>
                </button>
                <button type="button" class="integrazo_fwcrm_form-bulkbar-btn integrazo_fwcrm_form-bulkbar-btn-danger" data-bulk-action="delete"
                    data-confirm="<?php esc_attr_e('Delete the selected integrations? Their logs are deleted too. This action cannot be undone.', 'crm-integration-freshworks-any-form'); ?>">
                    <?php esc_html_e('Delete', 'crm-integration-freshworks-any-form'); ?>
                </button>
                <button type="button" class="integrazo_fwcrm_form-bulkbar-clear" id="integrazo_fwcrm_form-setup-bulkbar-clear" title="<?php esc_attr_e('Clear selection', 'crm-integration-freshworks-any-form'); ?>" aria-label="<?php esc_attr_e('Clear selection', 'crm-integration-freshworks-any-form'); ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>
                </button>
            </div>

            <div class="integrazo_fwcrm_form-setup-table-card" id="integrazo_fwcrm_form-setup-card"
                data-fb-url="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                data-fb-bulk="<?php echo esc_attr(integrazo_fwcrm_form_fallback_nonce('integration_bulk')); ?>"
                data-fb-rename="<?php echo esc_attr(integrazo_fwcrm_form_fallback_nonce('integration_rename')); ?>"
                data-fb-duplicate="<?php echo esc_attr(integrazo_fwcrm_form_fallback_nonce('integration_duplicate')); ?>">
                <div class="integrazo_fwcrm_form-setup-table-scroll">
                <table class="integrazo_fwcrm_form-setup-table-list">
                    <thead>
                        <tr>
                            <th class="integrazo_fwcrm_form-col-checkbox"><input type="checkbox" id="integrazo_fwcrm_form-setup-select-all" aria-label="<?php esc_attr_e('Select all', 'crm-integration-freshworks-any-form'); ?>" /></th>
                            <th class="integrazo_fwcrm_form-col-sno"><?php esc_html_e('#', 'crm-integration-freshworks-any-form'); ?></th>
                            <th><?php esc_html_e('Integration', 'crm-integration-freshworks-any-form'); ?></th>
                            <th><?php esc_html_e('Form', 'crm-integration-freshworks-any-form'); ?></th>
                            <th><?php esc_html_e('Sends to', 'crm-integration-freshworks-any-form'); ?></th>
                            <th><?php esc_html_e('Status', 'crm-integration-freshworks-any-form'); ?></th>
                            <th><?php esc_html_e('Modified', 'crm-integration-freshworks-any-form'); ?></th>
                            <th class="integrazo_fwcrm_form-col-actions"><?php esc_html_e('Actions', 'crm-integration-freshworks-any-form'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="integrazo_fwcrm_form-setup-table-body">
                        <?php if (empty($items)) : ?>
                            <tr class="integrazo_fwcrm_form-setup-no-items">
                                <td colspan="8"><?php $this->no_items(); ?></td>
                            </tr>
                        <?php else : $sno = 1; foreach ($items as $item) : ?>
                            <?php
                            $badge       = integrazo_fwcrm_form_form_badge($item->form_group_id);
                            $form_name   = (new integrazo_fwcrm_form_FormNames())->getFormName((int) $item->form_group_id, $item->form_id);
                            $modified_ts = integrazo_fwcrm_form_row_timestamp($item, 'updated_at');
                            ?>
                            <tr
                                data-status="<?php echo esc_attr($item->integration_status); ?>"
                                data-plugin="<?php echo esc_attr($badge['slug']); ?>"
                                data-name="<?php echo esc_attr(strtolower($item->integration_name)); ?>"
                                data-form-name="<?php echo esc_attr(strtolower((string) $form_name)); ?>"
                                data-modified-ts="<?php echo esc_attr($modified_ts); ?>"
                            >
                                <td class="integrazo_fwcrm_form-col-checkbox"><input type="checkbox" class="integrazo_fwcrm_form-setup-row-checkbox" value="<?php echo esc_attr($item->integration_id); ?>" aria-label="<?php esc_attr_e('Select row', 'crm-integration-freshworks-any-form'); ?>" /></td>
                                <td class="integrazo_fwcrm_form-col-sno"><?php echo esc_html($sno++); ?></td>
                                <td><?php echo $this->column_integration_name($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_form($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_sends_to($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_integration_status($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td><?php echo $this->column_added_time($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                                <td class="integrazo_fwcrm_form-col-actions"><?php echo $this->column_action($item); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the column_*() methods escape their own output. ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
                </div>

                <div class="integrazo_fwcrm_form-setup-footer">
                    <div class="integrazo_fwcrm_form-setup-footer-left">
                        <span id="integrazo_fwcrm_form-setup-showing-text"></span>
                    </div>
                    <div class="integrazo_fwcrm_form-setup-footer-right">
                        <?php
                        integrazo_fwcrm_form_render_filter_dropdown('integrazo_fwcrm_form-setup-per-page', [
                            '10'  => __('10 / page', 'crm-integration-freshworks-any-form'),
                            '20'  => __('20 / page', 'crm-integration-freshworks-any-form'),
                            '50'  => __('50 / page', 'crm-integration-freshworks-any-form'),
                            '100' => __('100 / page', 'crm-integration-freshworks-any-form'),
                        ], '10', 'up');
                        ?>
                        <div class="integrazo_fwcrm_form-setup-pager" id="integrazo_fwcrm_form-setup-pager">
                            <button type="button" class="integrazo_fwcrm_form-pager-btn" id="integrazo_fwcrm_form-setup-prev" aria-label="<?php esc_attr_e('Previous page', 'crm-integration-freshworks-any-form'); ?>">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"></path></svg>
                            </button>
                            <span id="integrazo_fwcrm_form-setup-pages" class="integrazo_fwcrm_form-pager-pages"></span>
                            <button type="button" class="integrazo_fwcrm_form-pager-btn" id="integrazo_fwcrm_form-setup-next" aria-label="<?php esc_attr_e('Next page', 'crm-integration-freshworks-any-form'); ?>">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"></path></svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="integrazo_fwcrm_form-row-menu-panel" id="integrazo_fwcrm_form-setup-row-menu" hidden>
                <button type="button" class="integrazo_fwcrm_form-row-menu-item" data-row-action="rename">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg>
                    <?php esc_html_e('Rename', 'crm-integration-freshworks-any-form'); ?>
                </button>
                <button type="button" class="integrazo_fwcrm_form-row-menu-item" data-row-action="duplicate">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                    <?php esc_html_e('Duplicate', 'crm-integration-freshworks-any-form'); ?>
                </button>
                <a href="#" class="integrazo_fwcrm_form-row-menu-item" data-row-action="view_logs">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"></path><path d="M14 2v6h6"></path><path d="M16 13H8"></path><path d="M16 17H8"></path></svg>
                    <?php esc_html_e('View logs', 'crm-integration-freshworks-any-form'); ?>
                </a>
                <div class="integrazo_fwcrm_form-row-menu-divider"></div>
                <button type="button" class="integrazo_fwcrm_form-row-menu-item integrazo_fwcrm_form-row-menu-item-danger" data-row-action="delete">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                    <?php esc_html_e('Delete', 'crm-integration-freshworks-any-form'); ?>
                </button>
            </div>
            <?php
        }
    }
}
