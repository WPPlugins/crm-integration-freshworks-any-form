<?php
// Exit if accessed directly to ensure security.
if (!defined('ABSPATH')) {
    exit;
}

$integrazo_fwcrm_form_logs_has_any = (new integrazo_fwcrm_form_ErrorLog())->count_by_status();
$integrazo_fwcrm_form_logs_has_any = (int) $integrazo_fwcrm_form_logs_has_any['all'] > 0;
?>
<div id="integrazo_fwcrm_form-content-errorlog" class="integrazo_fwcrm_form-tab-content">

    <div class="integrazo_fwcrm_form-setup-title-row">
        <div>
            <div class="integrazo_fwcrm_form-page-heading-row">
                <span class="integrazo_fwcrm_form-page-heading-bar" aria-hidden="true"></span>
                <h1 class="integrazo_fwcrm_form-page-title"><?php esc_html_e('Logs', 'crm-integration-freshworks-any-form'); ?></h1>
            </div>
            <p class="integrazo_fwcrm_form-page-subtitle"><?php esc_html_e('A log of every form entry sent to Freshsales, with the result of each.', 'crm-integration-freshworks-any-form'); ?></p>
        </div>
        <div class="integrazo_fwcrm_form-logs-head-actions">
            <!-- On demand only: loads the newest logs again (integrazo_fwcrm_form-logs.js); nothing refreshes by itself. -->
            <button type="button" id="integrazo_fwcrm_form-logs-refresh-btn" class="integrazo_fwcrm_form-btn-secondary"><?php esc_html_e('Refresh', 'crm-integration-freshworks-any-form'); ?></button>
        <?php if ($integrazo_fwcrm_form_logs_has_any) : ?>
                <!-- The same button (name, value and nonce) the Logs table has always had. -->
                <button type="submit" form="error-log-form" name="bulk_delete_all" value="delete_all" id="integrazo_fwcrm_form-logs-clear-btn" class="integrazo_fwcrm_form-logs-clear-btn"
                    data-confirm="<?php esc_attr_e('Every log entry is deleted, and failed records can no longer be resynced. This action cannot be undone.', 'crm-integration-freshworks-any-form'); ?>"
                    data-confirm-title="<?php esc_attr_e('Clear all logs?', 'crm-integration-freshworks-any-form'); ?>"
                    data-ok-label="<?php esc_attr_e('Clear all', 'crm-integration-freshworks-any-form'); ?>">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                    <?php esc_html_e('Clear All Logs', 'crm-integration-freshworks-any-form'); ?>
                </button>
        <?php endif; ?>
        </div>
    </div>

    <form id="error-log-form" method="post" action="">
        <?php
        // Add a nonce field for security
        wp_nonce_field('integrazo_fwcrm_form_error_log_form_action', 'integrazo_fwcrm_form_error_log_form_action_nonce');
        ?>
        <input type="hidden" name="page" value="crm-integration-freshworks-any-form">
        <input type="hidden" name="tab" value="errorlog">
        <?php
        // Prepare the table first: it also processes a submitted bulk action, so the messages below are read after it.
        $integrazo_fwcrm_form_error_log_table = new integrazo_fwcrm_form_ErrorLog_Extend();
        $integrazo_fwcrm_form_error_log_table->prepare_items();

        // The saved / deleted / resynced message is shown as a toast instead of a WordPress admin notice.
        $integrazo_fwcrm_form_errorlog_toast   = null;
        $integrazo_fwcrm_form_errorlog_success = get_transient('integrazo_fwcrm_form_error_log_success');
        if ($integrazo_fwcrm_form_errorlog_success) {
            $integrazo_fwcrm_form_errorlog_toast = ['type' => 'success', 'message' => $integrazo_fwcrm_form_errorlog_success];
            integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_error_log_success');
        }
        $integrazo_fwcrm_form_errorlog_fail = get_transient('integrazo_fwcrm_form_error_log_fail');
        if ($integrazo_fwcrm_form_errorlog_fail) {
            // A failure outranks a success message (a bulk resync can set both).
            $integrazo_fwcrm_form_errorlog_toast = ['type' => 'failed', 'message' => $integrazo_fwcrm_form_errorlog_fail];
            integrazo_fwcrm_form_forget_notice('integrazo_fwcrm_form_error_log_fail');
        }
        if ($integrazo_fwcrm_form_errorlog_toast) {
            integrazo_fwcrm_form_view_data('integrazo_fwcrm_form-logs-js', 'integrazo_fwcrm_form_logs_notice', $integrazo_fwcrm_form_errorlog_toast);
        }

        $integrazo_fwcrm_form_error_log_table->display();
        ?>
    </form>

</div>

<div id="integrazo_fwcrm_form-error-overlay" class="integrazo_fwcrm_form-error-overlay">
    <div class="integrazo_fwcrm_form-error-modal" role="dialog" aria-modal="true" aria-labelledby="integrazo_fwcrm_form-error-title">
        <button type="button" class="integrazo_fwcrm_form-error-close" id="integrazo_fwcrm_form-error-close-btn" aria-label="<?php esc_attr_e('Close', 'crm-integration-freshworks-any-form'); ?>">&times;</button>
        <div id="integrazo_fwcrm_form-error-content"></div>
    </div>
</div>
