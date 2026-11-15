<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Independent licence re-check.
 *
 * integrazo_fwcrm_form_is_valid_key() only reads the stored expiry value; nothing there proves the value came from the
 * licence server. This class does not trust it: now and then it asks the licence server (validate_key, read-only, it
 * does not change the site's licence usage) whether the saved request key is still good, and removes Pro when the
 * server says it is not. No WP-Cron: it runs only when something already happens on the site - the plugin's admin page
 * and a form submission - and only when it is due.
 *
 *  - No request key but a Pro value is stored   -> the user is asked to re-enter the key; after a 7-day grace period the
 *                                                  stored licence is removed (local check, no API call).
 *  - Request key and the check is due           -> validate_key:
 *      valid              the stored expiry and plan are replaced by the server's; next check in 10 days
 *      expired/not_found  while the stored licence is still in date it takes TWO such answers, at least a day apart, to
 *                         remove it; a licence already past its date is removed at once. The request key stays; next
 *                         check in 10 days
 *      anything else      nothing changes; next try in 1 day
 *
 * "Removed" also pauses every integration that uses a Pro feature; a later valid answer or key activation switches
 * those integrations back on.
 *
 * The whole check can be switched off with: add_filter('integrazo_fwcrm_form_license_recheck_enabled', '__return_false');
 */
class integrazo_fwcrm_form_License_Check
{
    const ENDPOINT     = 'https://www.zohoapis.in/creator/custom/plugcrux/validate_key?publickey=32gYRTSjGgMW4q0jnfUyND6vQ';
    const PRODUCT_CODE = '9019077656805';

    const OPT_LAST    = 'integrazo_fwcrm_form_license_last_check';
    const OPT_NEXT    = 'integrazo_fwcrm_form_license_next_check';
    const OPT_RESULT  = 'integrazo_fwcrm_form_license_last_result';
    const OPT_NOTICE  = 'integrazo_fwcrm_form_license_removed_notice'; // 'removed' | 'reenter'
    const OPT_LOCK    = 'integrazo_fwcrm_form_license_check_lock';
    const OPT_STRIKES = 'integrazo_fwcrm_form_license_strikes';        // first "expired / not_found" answer
    const OPT_GRACE   = 'integrazo_fwcrm_form_license_grace';          // when a licence without request key was first noticed

    /** Seconds the lock is held, so concurrent requests make a single API call. */
    const LOCK_TTL = 60;

    /** Seconds the API call may take on the plugin's admin page. */
    const TIMEOUT_ADMIN = 10;

    /** Seconds the API call may take after a form submission (it runs after the visitor's response). */
    const TIMEOUT_SUBMISSION = 5;

    /** Days a licence without request key stays active while the user is asked to re-enter the key. */
    const GRACE_DAYS = 7;

    /** Every option this class writes (the licence options themselves are not listed: they are not ours to clear). */
    public static function option_names()
    {
        return [self::OPT_LAST, self::OPT_NEXT, self::OPT_RESULT, self::OPT_NOTICE, self::OPT_LOCK, self::OPT_STRIKES, self::OPT_GRACE];
    }

    /** Set once the check was looked at in this request. */
    private static $ran = false;

    /**
     * Entry point of both triggers. Cheap when nothing is due; once per request.
     *
     * @param string $context 'admin' (the call is made now) or 'submission' (the call is made at the end of the request,
     *                        after the response has been sent where possible).
     */
    public static function maybe_run($context = 'admin')
    {
        if (self::$ran) {
            return;
        }
        self::$ran = true;

        try {
            if (!apply_filters('integrazo_fwcrm_form_license_recheck_enabled', true)) {
                return;
            }

            $request_key = trim((string) get_option('integrazo_fwcrm_form_request_key', ''));

            if ('' === $request_key) {
                self::handle_missing_request_key();
                return;
            }
            delete_option(self::OPT_GRACE);
            if ('reenter' === get_option(self::OPT_NOTICE, '')) {
                delete_option(self::OPT_NOTICE);
            }

            $next = self::fresh_option(self::OPT_NEXT);
            if (null === $next || '' === $next) {
                // First time after the update: do not ask the server at once; spread the first check over 1-5 days.
                update_option(self::OPT_NEXT, time() + wp_rand(DAY_IN_SECONDS, 5 * DAY_IN_SECONDS), false);
                return;
            }
            if (time() < (int) $next) {
                return; // not due
            }

            if ('submission' === $context) {
                register_shutdown_function([__CLASS__, 'run_after_response']);
                return;
            }
            self::run_check($request_key, self::TIMEOUT_ADMIN);
        } catch (Throwable $e) {
            // A failing check must never break the page or a form submission.
            return;
        }
    }

    /** Shutdown function of a form submission: lets the visitor's response go first, then makes the check. */
    public static function run_after_response()
    {
        try {
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            ignore_user_abort(true);
            $request_key = trim((string) get_option('integrazo_fwcrm_form_request_key', ''));
            if ('' !== $request_key) {
                self::run_check($request_key, self::TIMEOUT_SUBMISSION);
            }
        } catch (Throwable $e) {
            return;
        }
    }

    /** After a successful manual activation: the next check is 10 days away, the notice goes, paused integrations come back. */
    public static function on_activated()
    {
        self::save_state('valid', 10 * DAY_IN_SECONDS);
        delete_option(self::OPT_NOTICE);
        delete_option(self::OPT_STRIKES);
        delete_option(self::OPT_GRACE);
        if (integrazo_fwcrm_form_is_valid_key()) {
            (new integrazo_fwcrm_form_FieldMapping())->restore_paused();
        }
    }

    /** Forget everything this class stored (uninstall, plugin deactivation, licence deactivated by the user). */
    public static function clear()
    {
        foreach (self::option_names() as $name) {
            delete_option($name);
        }
    }

    /** A Pro value is stored but the request key it was issued for is not: ask for the key, remove after the grace period. */
    private static function handle_missing_request_key()
    {
        if (!self::stored_license_looks_valid()) {
            delete_option(self::OPT_GRACE);
            return;
        }
        $since = (int) self::fresh_option(self::OPT_GRACE);
        if ($since <= 0) {
            update_option(self::OPT_GRACE, time(), false);
            update_option(self::OPT_NOTICE, 'reenter', false);
            return;
        }
        if (time() - $since >= self::GRACE_DAYS * DAY_IN_SECONDS) {
            self::remove_license(true);
            delete_option(self::OPT_GRACE);
            self::save_state('tampered', null);
        } else {
            update_option(self::OPT_NOTICE, 'reenter', false);
        }
    }

    private static function run_check($request_key, $timeout)
    {
        if (!self::take_lock()) {
            return; // another request is already checking
        }
        // The request that held the lock may just have finished: look at the database, not at the cache.
        if (time() < (int) self::fresh_option(self::OPT_NEXT)) {
            return;
        }
        self::check($request_key, $timeout);
    }

    private static function check($request_key, $timeout)
    {
        $reply = self::call_server($request_key, $timeout);

        if (null === $reply) {
            self::save_state('error', DAY_IN_SECONDS); // change nothing, try again tomorrow
            return;
        }

        $status = $reply['status'];

        if ('valid' === $status) {
            $session_key = isset($reply['session_key']) ? sanitize_text_field((string) $reply['session_key']) : '';
            if (!self::session_key_is_sane($session_key)) {
                self::save_state('error', DAY_IN_SECONDS); // "valid" without a usable expiry: not trusted
                return;
            }
            update_option('integrazo_fwcrm_form_session_key', $session_key);
            $plan = isset($reply['plan']) ? sanitize_text_field((string) $reply['plan']) : '';
            if ('' !== $plan) {
                update_option('integrazo_fwcrm_form_session_plan', $plan); // never blanked by a reply without a plan
            }
            delete_option(self::OPT_NOTICE);
            delete_option(self::OPT_STRIKES);
            self::save_state('valid', 10 * DAY_IN_SECONDS);
            (new integrazo_fwcrm_form_FieldMapping())->restore_paused();
            return;
        }

        // expired or not_found
        if (self::stored_license_looks_valid()) {
            // The stored licence is still in date: one negative answer is not enough, it must be confirmed a day later.
            $first      = get_option(self::OPT_STRIKES, []);
            $first_time = (is_array($first) && isset($first['time'])) ? (int) $first['time'] : 0;
            if ($first_time <= 0 || time() - $first_time < DAY_IN_SECONDS) {
                if ($first_time <= 0) {
                    update_option(self::OPT_STRIKES, ['status' => $status, 'time' => time()], false);
                }
                self::save_state($status . '_unconfirmed', DAY_IN_SECONDS);
                return;
            }
        }
        self::remove_license(false);
        delete_option(self::OPT_STRIKES);
        self::save_state($status, 10 * DAY_IN_SECONDS);
    }

    /**
     * Pro off: the stored licence goes (the request key stays, so the user can renew) and every integration that
     * uses a Pro feature is paused. $always_notice: show the notice even if nothing was stored.
     */
    private static function remove_license($always_notice)
    {
        $had = '' !== (string) get_option('integrazo_fwcrm_form_session_key', '') || '' !== (string) get_option('integrazo_fwcrm_form_session_plan', '');
        delete_option('integrazo_fwcrm_form_session_key');
        delete_option('integrazo_fwcrm_form_session_plan');
        (new integrazo_fwcrm_form_FieldMapping())->block_field_mapping();
        if ($had || $always_notice) {
            update_option(self::OPT_NOTICE, 'removed', false);
        }
    }

    /**
     * Same request as request_key (method, JSON body, "code" value), to the validate_key endpoint.
     *
     * @return array|null The result (with a known "status") or null: timeout, network error, bad reply, code other than 3000,
     *                    status "error" or missing.
     */
    private static function call_server($request_key, $timeout)
    {
        if (!function_exists('get_plugin_data')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php'; // not loaded on the front end (form submissions)
        }
        $plugin_data = get_plugin_data(INTEGRAZO_FWCRM_FORM_PLUGIN_FILE, false, false);

        $body = [
            'request_key'  => sanitize_text_field($request_key),
            'code'         => self::PRODUCT_CODE,
            'otherDetails' => [
                'site_url'       => esc_url(home_url()) ?: 'unknown',
                'plugin_version' => !empty($plugin_data['Version']) ? sanitize_text_field($plugin_data['Version']) : 'unknown',
                'plugin_name'    => !empty($plugin_data['Name']) ? sanitize_text_field($plugin_data['Name']) : 'unknown',
                'php_version'    => phpversion() ?: 'unknown',
                'wp_version'     => get_bloginfo('version') ?: 'unknown',
            ],
        ];

        $response = wp_remote_post(self::ENDPOINT, [
            'body'    => wp_json_encode($body),
            'timeout' => $timeout,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
        ]);
        if (is_wp_error($response)) {
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) || !isset($data['code']) || 3000 !== (int) $data['code'] || empty($data['result']) || !is_array($data['result'])) {
            return null;
        }
        $status = isset($data['result']['status']) && is_string($data['result']['status']) ? $data['result']['status'] : '';
        if (!in_array($status, ['valid', 'expired', 'not_found'], true)) {
            return null; // "error", missing or unknown
        }
        $data['result']['status'] = $status;
        return $data['result'];
    }

    /**
     * A usable licence value from the server: base64 of a number of milliseconds that is in the future and looks like
     * milliseconds (not seconds, not nonsense). Anything else is not stored.
     */
    private static function session_key_is_sane($session_key)
    {
        if ('' === $session_key) {
            return false;
        }
        $decoded = base64_decode($session_key, true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the stored value's format (not obfuscation of code); kept for compatibility.
        if (false === $decoded || !is_numeric($decoded)) {
            return false;
        }
        $ms = (float) $decoded;
        return $ms >= 1.0e12 && $ms <= 1.0e14 && $ms > microtime(true) * 1000;
    }

    /** Is a Pro value stored and in date? Read here on its own, not through integrazo_fwcrm_form_is_valid_key(). */
    private static function stored_license_looks_valid()
    {
        $stored = get_option('integrazo_fwcrm_form_session_key', '');
        if (!is_string($stored) || '' === $stored) {
            return false;
        }
        $decoded = base64_decode($stored, true); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the stored value's format (not obfuscation of code); kept for compatibility.
        return false !== $decoded && is_numeric($decoded) && (float) $decoded > microtime(true) * 1000;
    }

    private static function save_state($result, $next_in)
    {
        update_option(self::OPT_LAST, time(), false);
        update_option(self::OPT_RESULT, sanitize_key($result), false);
        if (null !== $next_in) {
            update_option(self::OPT_NEXT, time() + (int) $next_in, false);
        }
    }

    /** An option read straight from the database: no cache, so a concurrent request's write is seen. */
    private static function fresh_option($name)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name));
    }

    /**
     * A 60 second lock held in an option rather than a transient: taking it is one INSERT (a unique option name) or one
     * compare-and-swap UPDATE of an expired lock, so exactly one request wins.
     */
    private static function take_lock()
    {
        global $wpdb;
        $now  = time();
        $held = (int) self::fresh_option(self::OPT_LOCK);

        if ($held > $now) {
            return false;
        }
        if ($held > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $won = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) ($now + self::LOCK_TTL), self::OPT_LOCK, (string) $held));
            wp_cache_delete(self::OPT_LOCK, 'options');
            return 1 === (int) $won;
        }
        return (bool) add_option(self::OPT_LOCK, (string) ($now + self::LOCK_TTL), '', 'no');
    }
}
