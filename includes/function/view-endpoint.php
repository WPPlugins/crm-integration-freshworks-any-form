<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/*
 * Server-side support for loading an admin view (tab) without a full page load.
 *
 * Two pieces:
 *  1. integrazo_fwcrm_form_view_data() / integrazo_fwcrm_form_view_vars() / integrazo_fwcrm_form_view_halt(): what the tab templates call instead of
 *     wp_localize_script() / wp_add_inline_script() / exit. On a normal page load they do exactly what the old calls
 *     did. While a view is being rendered for the AJAX endpoint they collect the data so it can be returned in the
 *     JSON reply instead.
 *  2. The integrazo_fwcrm_form_load_view AJAX endpoint, which renders a tab with the same templates and returns
 *     {html, data, vars, ...}.
 *
 * Nothing in the page calls the endpoint yet (the router is a later step): every page behaves as a normal page load.
 */

/**
 * Thrown by integrazo_fwcrm_form_view_halt() while a view is captured for the endpoint.
 */
class integrazo_fwcrm_form_View_Halt extends Exception
{
}

/**
 * True while the AJAX endpoint is rendering a view (never on a normal page load).
 *
 * @return bool
 */
function integrazo_fwcrm_form_view_capture_active()
{
    return isset($GLOBALS['integrazo_fwcrm_form_view_capture']) && is_array($GLOBALS['integrazo_fwcrm_form_view_capture']);
}

/**
 * Hands data to a script. Normal page load: wp_localize_script(), unchanged. Endpoint render: the object is collected
 * into the JSON reply instead.
 *
 * @param string $handle      Script handle the data belongs to.
 * @param string $object_name JavaScript object name.
 * @param mixed  $data        Data (same shape wp_localize_script would get).
 * @return bool
 */
function integrazo_fwcrm_form_view_data($handle, $object_name, $data)
{
    if (integrazo_fwcrm_form_view_capture_active()) {
        $GLOBALS['integrazo_fwcrm_form_view_capture']['data'][$object_name] = $data;
        return true;
    }

    return wp_localize_script($handle, $object_name, $data);
}

/**
 * Hands plain page variables to the scripts. Normal page load: a dummy script handle with an inline
 * `var name = value;` block (what the templates built by hand before). Endpoint render: collected into the reply.
 *
 * @param string $handle Dummy script handle to attach the inline block to.
 * @param array  $vars   Variable name => value.
 */
function integrazo_fwcrm_form_view_vars($handle, array $vars)
{
    if (integrazo_fwcrm_form_view_capture_active()) {
        foreach ($vars as $name => $value) {
            $GLOBALS['integrazo_fwcrm_form_view_capture']['vars'][$name] = $value;
        }
        return;
    }

    $statements = [];
    foreach ($vars as $name => $value) {
        $statements[] = 'var ' . $name . ' = ' . wp_json_encode($value) . ';';
    }
    $js = "\n            " . implode("\n            ", $statements) . "\n            ";

    // Register a dummy script handle to attach the inline script
    wp_register_script($handle, false, ['jquery'], '1.0', true);
    wp_enqueue_script($handle);

    // Add the inline JavaScript
    wp_add_inline_script($handle, $js);
}

/**
 * Stops rendering the current view. Normal page load: exit. Endpoint render: throws so the endpoint can return what was
 * collected.
 *
 * @throws integrazo_fwcrm_form_View_Halt While a view is captured.
 */
function integrazo_fwcrm_form_view_halt()
{
    if (integrazo_fwcrm_form_view_capture_active()) {
        $GLOBALS['integrazo_fwcrm_form_view_capture']['halted'] = true;
        throw new integrazo_fwcrm_form_View_Halt();
    }

    exit;
}

/**
 * wp_die() handler used only while the endpoint renders a view: the tab templates call wp_die() for a bad nonce, which
 * would otherwise answer an AJAX request with a bare "-1".
 *
 * @param string|WP_Error $message Error message.
 */
function integrazo_fwcrm_form_view_die_handler($message)
{
    if (is_wp_error($message)) {
        $message = $message->get_error_message();
    }

    // Discard the part of the view that was already rendered into the buffer.
    $level = isset($GLOBALS['integrazo_fwcrm_form_view_capture']['ob_level']) ? (int) $GLOBALS['integrazo_fwcrm_form_view_capture']['ob_level'] : 0;
    while (ob_get_level() > $level) {
        ob_end_clean();
    }

    status_header(403);
    header('Content-Type: application/json; charset=' . get_option('blog_charset'));
    echo wp_json_encode([
        'success' => false,
        'data'    => ['message' => wp_strip_all_tags((string) $message)],
    ]);
    die();
}

/**
 * Filter callback: swaps in the JSON wp_die() handler while a view renders.
 *
 * @return string Function name.
 */
function integrazo_fwcrm_form_view_die_handler_callback()
{
    return 'integrazo_fwcrm_form_view_die_handler';
}

/**
 * Includes a tab template with the variables the templates expect. Shared by the full page (admin.php) and the
 * endpoint, so both render from an identical scope.
 *
 * @param string $tab_file                          Absolute path to the tab template.
 * @param object $integrazo_fwcrm_form_accountDBInstance       Account table.
 * @param object $integrazo_fwcrm_form_FormGroupIDInstance   Form group table.
 * @param object $integrazo_fwcrm_form_FieldMappingDBInstance Field mapping table.
 * @param bool   $session                           Whether a valid licence is active.
 */
function integrazo_fwcrm_form_include_tab($tab_file, $integrazo_fwcrm_form_accountDBInstance, $integrazo_fwcrm_form_FormGroupIDInstance, $integrazo_fwcrm_form_FieldMappingDBInstance, $session)
{
    include $tab_file;
}

/**
 * Drops a one-time notice (a transient) once it has been read for display. A silent prefetch of a view only peeks: the
 * notice stays, so it is still shown when the view is really opened.
 *
 * @param string $transient Transient name.
 */
function integrazo_fwcrm_form_forget_notice($transient)
{
    if (!empty($GLOBALS['integrazo_fwcrm_form_view_peek'])) {
        return;
    }
    delete_transient($transient);
}

/**
 * The same for a one-time notice kept in an option.
 *
 * @param string $option Option name.
 */
function integrazo_fwcrm_form_forget_option_notice($option)
{
    if (!empty($GLOBALS['integrazo_fwcrm_form_view_peek'])) {
        return;
    }
    delete_option($option);
}

/**
 * The views the endpoint can render, and the template of each (a destructive action - delete, resync - can never be
 * triggered through it).
 *
 * @return string[] View => template file name.
 */
function integrazo_fwcrm_form_view_templates()
{
    return [
        'setup'    => 'setup-tab.php',
        'errorlog' => 'errorlog-tab.php',
        'settings' => 'settings-tab.php',
        'premium'  => 'premium-tab.php',
    ];
}

/**
 * Nonces the page keeps in scripts, handed out fresh with every view so a view that stays open never holds a stale one.
 *
 * @return array<string,string>
 */
function integrazo_fwcrm_form_view_nonces()
{
    return [
        'field_mapping' => wp_create_nonce('field_mapping_nonce'),
        'view'          => wp_create_nonce('integrazo_fwcrm_form_view'),
        'error_log'     => wp_create_nonce('integrazo_fwcrm_form_error_log_nonce'),
        'logs_signature' => wp_create_nonce('integrazo_fwcrm_form_logs_signature'),
        'actions'        => integrazo_fwcrm_form_action_nonces(),
    ];
}

/**
 * The URL context of a view, built only from what the endpoint honours. The templates read their context from the URL
 * ($_GET), so the same keys the tab URLs use are accepted, each sanitized like the template reads it.
 *
 * @param string $view Allowed view name.
 * @return array
 */
function integrazo_fwcrm_form_view_context($view)
{
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified by integrazo_fwcrm_form_ajax_load_view() before this is called.
    $context = ['page' => 'crm-integration-freshworks-any-form', 'tab' => $view];

    if (isset($_POST['menu'])) {
        $context['menu'] = sanitize_text_field(wp_unslash($_POST['menu']));
    }
    if (isset($_POST['action_view']) && 'edit' === sanitize_key(wp_unslash($_POST['action_view']))) {
        $context['action'] = 'edit';
    }
    if (isset($_POST['setup_id'])) {
        $context['setup_id'] = absint(wp_unslash($_POST['setup_id']));
    }
    if (isset($_POST['ac_action'])) {
        $context['ac_action'] = sanitize_text_field(wp_unslash($_POST['ac_action']));
    }
    if (isset($_POST['ac_id'])) {
        $context['ac_id'] = absint(wp_unslash($_POST['ac_id']));
    }
    if (isset($_POST['view_nonce'])) {
        // Verified by the template itself (edit_setup_nonce / integrazo_fwcrm_form_edit_account_nonce), as on a full page load.
        $context['_wpnonce'] = sanitize_text_field(wp_unslash($_POST['view_nonce']));
    }

    // The Logs filters (the same arguments the Logs tab URL carries; the table validates them again).
    if ('errorlog' === $view) {
        foreach (['status', 'time', 'sort'] as $key) {
            if (isset($_POST[$key])) {
                $context[$key] = sanitize_key(wp_unslash($_POST[$key]));
            }
        }
        foreach (['integration', 'paged', 'per_page'] as $key) {
            if (isset($_POST[$key])) {
                $context[$key] = absint(wp_unslash($_POST[$key]));
            }
        }
        foreach (['message', 's'] as $key) {
            if (isset($_POST[$key])) {
                $context[$key] = sanitize_text_field(wp_unslash($_POST[$key]));
            }
        }
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    return $context;
}

/**
 * AJAX: render one admin view and return it as JSON.
 *
 * Request (POST): security (nonce `integrazo_fwcrm_form_view`), view (setup|errorlog|settings|premium), optional prefetch=1 and the
 * context params that mirror the tab URL (see integrazo_fwcrm_form_view_context()).
 */
function integrazo_fwcrm_form_ajax_load_view()
{
    if (
        !isset($_POST['security']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), 'integrazo_fwcrm_form_view')
    ) {
        wp_send_json_error(['code' => 'nonce', 'message' => esc_html__('Security check failed. Please refresh the page and try again.', 'crm-integration-freshworks-any-form')], 403);
    }

    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => esc_html__('Insufficient permissions.', 'crm-integration-freshworks-any-form')], 403);
    }

    $templates = integrazo_fwcrm_form_view_templates();
    $view      = isset($_POST['view']) ? sanitize_key(wp_unslash($_POST['view'])) : 'setup';
    if (!isset($templates[$view])) {
        wp_send_json_error(['message' => esc_html__('Unknown view.', 'crm-integration-freshworks-any-form')], 400);
    }

    $tab_file = INTEGRAZO_FWCRM_FORM_PLUGIN_DIR . 'includes/admin/' . $templates[$view];
    if (!file_exists($tab_file)) {
        wp_send_json_error(['message' => esc_html__('Tab content not found.', 'crm-integration-freshworks-any-form')], 404);
    }

    $result = integrazo_fwcrm_form_render_view($view, $tab_file, integrazo_fwcrm_form_view_context($view), !empty($_POST['prefetch'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified at the top of this function.

    if ($result['failed']) {
        wp_send_json_error(['message' => esc_html__('This view could not be loaded.', 'crm-integration-freshworks-any-form')], 500);
    }

    wp_send_json_success([
        'view'      => $view,
        'html'      => $result['html'],
        'data'      => $result['data'],
        'vars'      => $result['vars'],
        'halted'    => $result['halted'],
        'session'   => $result['session'],
        'signature' => $result['signature'],
        'nonces'    => integrazo_fwcrm_form_view_nonces(),
    ]);
}
add_action('wp_ajax_integrazo_fwcrm_form_load_view', 'integrazo_fwcrm_form_ajax_load_view');

/**
 * Renders one tab template with the same set-up a full page load does, and collects what it hands over (see
 * integrazo_fwcrm_form_view_data() / integrazo_fwcrm_form_view_vars() / integrazo_fwcrm_form_view_halt()). Nothing acts: POST is emptied, the context is the
 * URL-like list given. Shared by the view endpoint and the Logs-page endpoint.
 *
 * @param string $view     Allowed view name.
 * @param string $tab_file Path of its template.
 * @param array  $context  The URL-like context (see integrazo_fwcrm_form_view_context()).
 * @param bool   $prefetch True for a silent look (one-time notices are not used up, no licence re-check).
 * @return array{html:string,data:array,vars:array,halted:bool,failed:bool,session:bool,signature:?string}
 */
function integrazo_fwcrm_form_render_view($view, $tab_file, array $context, $prefetch)
{

    // The Logs view is kept in the browser and later compared with a fingerprint. Taken before the view is rendered,
    // so a log that arrives meanwhile can only make the next check differ (one extra refresh), never be missed.
    $signature = ('errorlog' === $view) ? (new integrazo_fwcrm_form_ErrorLog())->get_signature() : null;

    // Same set-up the full page does before it includes a tab.
    $integrazo_fwcrm_form_accountDBInstance       = new integrazo_fwcrm_form_Account_Table();
    $integrazo_fwcrm_form_FormGroupIDInstance   = new integrazo_fwcrm_form_FormGroupID();
    $integrazo_fwcrm_form_FieldMappingDBInstance = new integrazo_fwcrm_form_FieldMapping();
    if (!$prefetch) {
        integrazo_fwcrm_form_License_Check::maybe_run('admin'); // independent licence re-check, only when due (a silent prefetch only looks)
    }
    $session = integrazo_fwcrm_form_is_valid_key();
    if (!$session && !$prefetch) { // a silent prefetch only looks: it never writes
        $integrazo_fwcrm_form_FieldMappingDBInstance->block_field_mapping();
    }

    // The router's silent prefetch only looks: rendering the view must not use up a one-time notice
    // (see integrazo_fwcrm_form_forget_notice()); the notice is still there when the view is really opened.
    $GLOBALS['integrazo_fwcrm_form_view_peek'] = $prefetch;

    $level = ob_get_level();

    // The templates read their context from the URL. Rebuild it from the allowed params, and restore the real request
    // afterwards. POST and REQUEST are emptied too: a view can only be shown, never act (no bulk action, no save).
    $original = [
        'get'         => $_GET, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        'post'        => $_POST, // phpcs:ignore WordPress.Security.NonceVerification.Missing
        'request'     => $_REQUEST, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        'request_uri' => isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : null, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- kept verbatim only to put it back; never output.
    ];
    $_GET     = $context;
    $_POST    = [];
    $_REQUEST = $context;
    // wp_nonce_field() and add_query_arg() read the current URL; show them the tab's own URL (as on a full page load)
    // instead of admin-ajax.php.
    $_SERVER['REQUEST_URI'] = wp_parse_url(admin_url('admin.php'), PHP_URL_PATH) . '?' . http_build_query($context);
    $GLOBALS['integrazo_fwcrm_form_view_capture'] = ['data' => [], 'vars' => [], 'halted' => false, 'ob_level' => $level];
    add_filter('wp_die_ajax_handler', 'integrazo_fwcrm_form_view_die_handler_callback');

    ob_start();
    $failed = false;
    try {
        integrazo_fwcrm_form_include_tab($tab_file, $integrazo_fwcrm_form_accountDBInstance, $integrazo_fwcrm_form_FormGroupIDInstance, $integrazo_fwcrm_form_FieldMappingDBInstance, $session);
    } catch (integrazo_fwcrm_form_View_Halt $e) {
        // Deliberate early stop: return what was collected.
        $failed = false;
    } catch (Throwable $e) {
        $failed = true;
    }
    $html = '';
    while (ob_get_level() > $level) {
        $html = ob_get_clean();
    }

    $capture = $GLOBALS['integrazo_fwcrm_form_view_capture'];
    unset($GLOBALS['integrazo_fwcrm_form_view_capture'], $GLOBALS['integrazo_fwcrm_form_view_peek']);
    remove_filter('wp_die_ajax_handler', 'integrazo_fwcrm_form_view_die_handler_callback');
    $_GET     = $original['get'];
    $_POST    = $original['post'];
    $_REQUEST = $original['request'];
    if (null === $original['request_uri']) {
        unset($_SERVER['REQUEST_URI']);
    } else {
        $_SERVER['REQUEST_URI'] = $original['request_uri'];
    }

    return [
        'html'      => $html,
        'data'      => $capture['data'],
        'vars'      => $capture['vars'],
        'halted'    => (bool) $capture['halted'],
        'failed'    => (bool) $failed,
        'session'   => (bool) $session,
        'signature' => $signature,
    ];
}

/**
 * AJAX: the Logs fingerprint (see integrazo_fwcrm_form_ErrorLog::get_signature()), one cheap query. The browser keeps the Logs view
 * and asks this before showing it again; the view is fetched again only when the fingerprint changed.
 *
 * Request (POST): security (nonce `integrazo_fwcrm_form_logs_signature`). Reply: { signature, session } - `session` lets the page notice a
 * licence change (the tabs depend on it).
 */
function integrazo_fwcrm_form_ajax_logs_signature()
{
    if (
        !isset($_POST['security']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), 'integrazo_fwcrm_form_logs_signature')
    ) {
        wp_send_json_error(['code' => 'nonce', 'message' => esc_html__('Security check failed. Please refresh the page and try again.', 'crm-integration-freshworks-any-form')], 403);
    }

    if (!current_user_can('manage_options')) {
        wp_send_json_error(['code' => 'permission', 'message' => esc_html__('Insufficient permissions.', 'crm-integration-freshworks-any-form')], 403);
    }

    wp_send_json_success([
        'signature' => (new integrazo_fwcrm_form_ErrorLog())->get_signature(),
        'session'   => (bool) integrazo_fwcrm_form_is_valid_key(),
    ]);
}
add_action('wp_ajax_integrazo_fwcrm_form_logs_signature', 'integrazo_fwcrm_form_ajax_logs_signature');

/**
 * Nonces of the "no full reload" action endpoints (Setup, Connections, Logs and Settings actions). Each endpoint has its own.
 * They are handed to the router script (and with every view), so when the router is switched off nothing carries them and the
 * old links / forms are used.
 *
 * @return array<string,string>
 */
function integrazo_fwcrm_form_action_nonces()
{
    return [
        'delete_integration'     => wp_create_nonce('integrazo_fwcrm_form_delete_integration'),
        'bulk_integration'       => wp_create_nonce('integrazo_fwcrm_form_bulk_integration'),
        'rename_integration'     => wp_create_nonce('integrazo_fwcrm_form_rename_integration'),
        'duplicate_integration'  => wp_create_nonce('integrazo_fwcrm_form_duplicate_integration'),
        'delete_connection'      => wp_create_nonce('integrazo_fwcrm_form_delete_connection'),
        'rename_connection'      => wp_create_nonce('integrazo_fwcrm_form_rename_connection'),
        'logs_signature'         => wp_create_nonce('integrazo_fwcrm_form_logs_signature'),
        'logs_page'              => wp_create_nonce('integrazo_fwcrm_form_logs_page'),
        'delete_error_log'       => wp_create_nonce('integrazo_fwcrm_form_delete_error_log'),
        'bulk_delete_error_logs' => wp_create_nonce('integrazo_fwcrm_form_bulk_delete_error_logs'),
        'delete_all_error_logs'  => wp_create_nonce('integrazo_fwcrm_form_delete_all_error_logs'),
        'resync_error_log'       => wp_create_nonce('integrazo_fwcrm_form_resync_error_log'),
        'bulk_resync_error_logs' => wp_create_nonce('integrazo_fwcrm_form_bulk_resync_error_logs'),
        'save_settings'          => wp_create_nonce('integrazo_fwcrm_form_save_settings'),
    ];
}

/**
 * First check of every action endpoint: its own nonce (POST `security`), then manage_options. Answers with the standard failure
 * reply and stops if either fails; `code` tells the browser whether to fall back to the old link / form.
 *
 * @param string $nonce_action Nonce action of the endpoint.
 */
function integrazo_fwcrm_form_ajax_guard($nonce_action)
{
    if (!isset($_POST['security']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['security'])), $nonce_action)) {
        wp_send_json_error([
            'success' => false,
            'message' => '',
            'error'   => __('Security check failed. Please refresh the page and try again.', 'crm-integration-freshworks-any-form'),
            'code'    => 'nonce',
        ]);
    }

    if (!current_user_can('manage_options')) {
        wp_send_json_error([
            'success' => false,
            'message' => '',
            'error'   => __('Insufficient permissions.', 'crm-integration-freshworks-any-form'),
            'code'    => 'permission',
        ]);
    }
}

/**
 * Sends a {success, message, error} result as the AJAX reply. A failure never carries a success text in `message`.
 *
 * @param array $result Must hold `success`; may hold `message`, `error` and extra keys.
 */
function integrazo_fwcrm_form_ajax_reply(array $result)
{
    $result = array_merge(['success' => false, 'message' => '', 'error' => ''], $result);

    if ($result['success']) {
        wp_send_json_success($result);
    }

    $result['message'] = '';
    wp_send_json_error($result);
}

/**
 * Reads a POST list of positive integer ids (the nonce is checked by integrazo_fwcrm_form_ajax_guard() before this is called).
 *
 * @param string $key POST key.
 * @return int[]
 */
function integrazo_fwcrm_form_ajax_post_ids($key)
{
    // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified in integrazo_fwcrm_form_ajax_guard(); every id is cast to a positive integer by integrazo_fwcrm_form_posints().
    return isset($_POST[$key]) ? integrazo_fwcrm_form_posints(wp_unslash($_POST[$key])) : [];
}

/**
 * The actions that have no link or form of their own in the old screens (bulk, rename, duplicate): the page falls back to a
 * plain form post to admin-post.php when the router is off or the AJAX request fails. Each action is the same shared function
 * the AJAX endpoint calls, with its own nonce; the message goes to the same one-time notices the old actions use.
 *
 * Request (POST): integrazo_fwcrm_form_do (integration_bulk | integration_rename | integration_duplicate | connection_rename), _wpnonce
 * (action `integrazo_fwcrm_form_fallback_<integrazo_fwcrm_form_do>`), the action's own fields.
 */
function integrazo_fwcrm_form_handle_fallback_action()
{
    $do = isset($_POST['integrazo_fwcrm_form_do']) ? sanitize_key(wp_unslash($_POST['integrazo_fwcrm_form_do'])) : '';
    $known = ['integration_bulk', 'integration_rename', 'integration_duplicate', 'connection_rename'];
    if (!in_array($do, $known, true)) {
        wp_die(esc_html__('Unknown action.', 'crm-integration-freshworks-any-form'));
    }
    if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'integrazo_fwcrm_form_fallback_' . $do)) {
        wp_die(esc_html__('Security check failed.', 'crm-integration-freshworks-any-form'));
    }
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Insufficient permissions.', 'crm-integration-freshworks-any-form'));
    }

    $id   = isset($_POST['id']) ? integrazo_fwcrm_form_posint(wp_unslash($_POST['id'])) : 0; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to a positive integer.
    $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
    switch ($do) {
        case 'integration_bulk':
            $bulk   = isset($_POST['bulk_action']) ? sanitize_key(wp_unslash($_POST['bulk_action'])) : '';
            $result = integrazo_fwcrm_form_bulk_integration_action($bulk, integrazo_fwcrm_form_ajax_post_ids('ids'));
            break;
        case 'integration_rename':
            $result = integrazo_fwcrm_form_rename_integration($id, $name);
            break;
        case 'integration_duplicate':
            $result = integrazo_fwcrm_form_duplicate_integration($id, $name);
            break;
        default:
            $result = integrazo_fwcrm_form_rename_connection($id, $name);
    }

    if ('connection_rename' === $do) {
        if ($result['success']) {
            set_transient('integrazo_fwcrm_form_account_message', $result['message'], 300);
        } else {
            set_transient('integrazo_fwcrm_form_account_error', $result['error'], 300);
        }
        $url = admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=connections');
    } else {
        // The Setup list shows the message as a toast: a failure is told as a plain sentence in the same notice.
        set_transient($result['success'] ? 'integrazo_fwcrm_form_setup_message' : 'integrazo_fwcrm_form_setup_fail', $result['success'] ? $result['message'] : $result['error'], 300);
        $url = admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=setup');
    }
    wp_safe_redirect($url);
    exit;
}
add_action('admin_post_integrazo_fwcrm_form_fallback_action', 'integrazo_fwcrm_form_handle_fallback_action');

/**
 * The nonce a fallback form carries for one of the actions above.
 *
 * @param string $do Action key.
 * @return string
 */
function integrazo_fwcrm_form_fallback_nonce($do)
{
    return wp_create_nonce('integrazo_fwcrm_form_fallback_' . $do);
}

/**
 * A positive integer id from a request value: 0 for anything else (a negative number is not turned into a positive one).
 *
 * @param mixed $value Raw value.
 * @return int
 */
function integrazo_fwcrm_form_posint($value)
{
    $int = is_scalar($value) ? intval($value) : 0;

    return $int > 0 ? $int : 0;
}

/**
 * A list of positive integer ids, without duplicates and without anything that is not one.
 *
 * @param mixed $values Raw list.
 * @return int[]
 */
function integrazo_fwcrm_form_posints($values)
{
    return array_values(array_unique(array_filter(array_map('integrazo_fwcrm_form_posint', (array) $values))));
}
