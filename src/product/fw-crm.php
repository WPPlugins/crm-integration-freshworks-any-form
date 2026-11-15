<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

// Check if the class already exists to avoid redeclaration.
if (!class_exists('integrazo_fwcrm_form_API')) {
    class integrazo_fwcrm_form_API
    {
        /** Option: account_id => [time, reason] for connections whose API key Freshsales rejected (HTTP 401). */
        const OPT_INVALID_KEY = 'integrazo_fwcrm_form_invalid_key';

        private $api_key;
        private $instance_url;
        private $account_id = 0;
        private $module_action = array("contacts" => "contact", "sales_accounts" => "sales_account");
        private $unique_identifier = array("contacts" => "emails", "sales_accounts" => "name");
        private $file_target = array("contacts" => "Contact", "sales_accounts" => "SalesAccount");

        /** Connections already known (in this request) to be flagged / not flagged, so the option is read once. */
        private static $flag_cache = null;

        public function __construct($instance_url = null, $api_key = null, $account_id = 0)
        {
            $this->instance_url = $instance_url ? rtrim($instance_url, '/') : null; // Set to null if not provided
            $this->api_key = $api_key; // Set to null if not provided
            $this->account_id = (int) $account_id;
        }
        // Method to retrieve module_action for a specific module
        public function getModuleAction($module_name)
        {
            return $this->module_action[$module_name] ?? null;
        }
        private function create_error_response($error_code)
        {
            return [
                'data' => [
                    [
                        'status' => 'error',
                        'code' => $error_code,
                    ],
                ],
            ];
        }
        // Helper function to get headers
        private function get_headers()
        {
            return [
                'Authorization' => 'Token token=' . $this->api_key,
                'Content-Type' => 'application/json',
            ];
        }

        /**
         * Is this a usable Freshsales account address for a NEW or EDITED connection? https only, no user/password/port,
         * host under a Freshworks domain (xxx.myfreshworks.com, or the older xxx.freshsales.io).
         *
         * @param string $url Address as typed.
         * @return string The address without a trailing slash, or '' when it is not acceptable.
         */
        public static function validate_instance_url($url)
        {
            $url   = rtrim(trim((string) $url), '/');
            $parts = wp_parse_url($url);
            if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
                return '';
            }
            if ('https' !== strtolower($parts['scheme']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['query']) || isset($parts['fragment'])) {
                return '';
            }
            $host = strtolower($parts['host']);
            foreach (['.myfreshworks.com', '.freshsales.io'] as $suffix) {
                $len = strlen($suffix);
                if (strlen($host) > $len && substr($host, -$len) === $suffix) {
                    return $url;
                }
            }
            return '';
        }

        /** Can a request be sent to the stored address at all (http(s), a host, no user/password)? Older connections keep working. */
        private function base_is_usable()
        {
            $parts = wp_parse_url((string) $this->instance_url);
            return is_array($parts) && !empty($parts['host']) && !empty($parts['scheme'])
                && in_array(strtolower($parts['scheme']), ['http', 'https'], true) && !isset($parts['user']) && !isset($parts['pass']);
        }

        /** Connections whose API key was rejected: account_id => [time, reason]. */
        public static function invalid_key_flags()
        {
            if (null === self::$flag_cache) {
                $flags = get_option(self::OPT_INVALID_KEY, []);
                self::$flag_cache = is_array($flags) ? $flags : [];
            }
            return self::$flag_cache;
        }

        public static function is_key_flagged($account_id)
        {
            $flags = self::invalid_key_flags();
            return isset($flags[(int) $account_id]);
        }

        /** Forget the flag of a connection (key replaced, connection deleted, or a request worked again). */
        public static function clear_key_flag($account_id)
        {
            $flags = self::invalid_key_flags();
            if (isset($flags[(int) $account_id])) {
                unset($flags[(int) $account_id]);
                self::$flag_cache = $flags;
                if (empty($flags)) {
                    delete_option(self::OPT_INVALID_KEY);
                } else {
                    update_option(self::OPT_INVALID_KEY, $flags, false);
                }
            }
        }

        /** Remember (and notice) that Freshsales answered 401 for this connection. */
        private function flag_invalid_key($reason = 'unauthorized')
        {
            if ($this->account_id < 1 || self::is_key_flagged($this->account_id)) {
                return;
            }
            $flags = self::invalid_key_flags();
            $flags[$this->account_id] = [time(), $reason];
            self::$flag_cache = $flags;
            update_option(self::OPT_INVALID_KEY, $flags, false);
        }

        /**
         * Turns a wp_remote_* result into the decoded body, noting what the status means:
         * 401 flags the connection's key as invalid (and the body gets code INVALID_API_KEY), 429 gets code RATE_LIMIT,
         * a good answer clears the flag. The body is otherwise returned exactly as Freshsales sent it.
         *
         * @return array|null
         */
        private function handle_response($response)
        {
            $status = (int) wp_remote_retrieve_response_code($response);
            $body   = json_decode(wp_remote_retrieve_body($response), true);

            if (401 === $status || 403 === $status) {
                $this->flag_invalid_key(401 === $status ? 'unauthorized' : 'forbidden');
                $body = is_array($body) ? $body : [];
                $body['code'] = 401 === $status ? 'INVALID_API_KEY' : 'FORBIDDEN';
            } elseif (429 === $status) {
                $body = is_array($body) ? $body : [];
                $body['code'] = 'RATE_LIMIT';
            } elseif ($status >= 200 && $status < 300 && $this->account_id > 0 && self::is_key_flagged($this->account_id)) {
                self::clear_key_flag($this->account_id);
            }
            return $body;
        }

        // Function to get fields of a specific module
        public function check_authentication($module_name)
        {
            try {
                if (!$this->base_is_usable()) {
                    return ['error' => __('The account URL is not valid. Use the address of your Freshsales account, for example https://yourcompany.myfreshworks.com.', 'crm-integration-freshworks-any-form')];
                }
                $url = $this->instance_url . "/crm/sales/api/settings/" . rawurlencode($module_name) . "/fields";

                $response = wp_remote_get($url, [
                    'headers' => $this->get_headers(),
                    'timeout' => 60,
                ]);

                if (is_wp_error($response)) {
                    return ['error' => __('Connection failed: Unable to connect to the Freshworks CRM server. Please try again.', 'crm-integration-freshworks-any-form')];
                }

                $status_code = (int) wp_remote_retrieve_response_code($response);
                $body = json_decode(wp_remote_retrieve_body($response), true);

                if (401 === $status_code) {
                    return ['error' => __('Freshsales rejected the API key. Check that the key is correct and belongs to this account.', 'crm-integration-freshworks-any-form')];
                }
                if (403 === $status_code) {
                    $this->flag_invalid_key('forbidden');
                    return ['error' => __('Freshsales refused access (HTTP 403). Check that the API key belongs to a user who may use the API.', 'crm-integration-freshworks-any-form')];
                }
                if (404 === $status_code) {
                    return ['error' => __('Freshsales account not found. Check the account URL.', 'crm-integration-freshworks-any-form')];
                }
                if (429 === $status_code) {
                    return ['error' => __('Freshsales rate limit reached. Please try again in a few minutes.', 'crm-integration-freshworks-any-form')];
                }

                return $body;
            } catch (Throwable $e) {
                return ['error' => 'Connection failed: Unable to connect to the Freshworks CRM server. Please try again.'];
            }
        }
        // Function to get fields of a specific module
        public function get_module_fields($module_name)
        {
            try {
                if (!$this->base_is_usable()) {
                    return $this->create_error_response('INVALID_DATA');
                }
                $url = $this->instance_url . "/crm/sales/api/settings/" . rawurlencode($module_name) . "/fields";

                $response = wp_remote_get($url, [
                    'headers' => $this->get_headers(),
                    'timeout' => 60,
                ]);

                if (is_wp_error($response)) {
                    return $this->create_error_response('NETWORK_ISSUE');
                }

                return $this->handle_response($response);
            } catch (Throwable $e) {
                return $this->create_error_response('INVALID_DATA');
            }
        }


        // Function to add a record to a specific module
        public function add_module_record($module_name, $record_data)
        {
            try {
                if (!$this->base_is_usable()) {
                    return $this->create_error_response('INVALID_DATA');
                }
                $url = $this->instance_url . "/crm/sales/api/" . rawurlencode($module_name);
                $temp = wp_json_encode([$this->module_action[$module_name] => $record_data]);
                $response = wp_remote_post($url, [
                    'headers' => $this->get_headers(),
                    'body' => $temp,
                    'timeout' => 60,
                ]);

                if (is_wp_error($response)) {
                    return $this->create_error_response('NETWORK_ISSUE');
                }

                return $this->handle_response($response);
            } catch (Throwable $e) {
                return $this->create_error_response('INVALID_DATA');
            }
        }

        public function upsert_module_record($module_name, $record_data)
        {
            try {
                if (!$this->base_is_usable()) {
                    return $this->create_error_response('INVALID_DATA');
                }
                // Construct the API URL
                $url = $this->instance_url . "/crm/sales/api/" . rawurlencode($module_name) . '/upsert';
                // Prepare the body with unique_identifier and module data
                $body_data = [
                    'unique_identifier' => [
                        $this->unique_identifier[$module_name] => $record_data[$this->unique_identifier[$module_name]] ?? null
                    ],
                    $this->module_action[$module_name] => $record_data
                ];
                $body = wp_json_encode($body_data);

                // Send the POST request
                $response = wp_remote_post($url, [
                    'headers' => $this->get_headers(),
                    'body' => $body,
                    'timeout' => 60,
                ]);

                if (is_wp_error($response)) {
                    return $this->create_error_response('NETWORK_ISSUE');
                }

                return $this->handle_response($response);
            } catch (Throwable $e) {
                return $this->create_error_response('INVALID_DATA');
            }
        }

        // Function to get account details by ID
        public function get_account_id($s_tag)
        {
            try {
                if (!$this->base_is_usable()) {
                    return null;
                }
                // Page through the search results (25 per page) until the name is found or the results end, so a name
                // that is not among the first 25 matches is still found. A safety limit of 20 pages (500 matches) applies.
                for ($page = 1; $page <= 20; $page++) {
                    $url = $this->instance_url . "/crm/sales/api/search?" . http_build_query(array(
                        'q'        => sanitize_text_field($s_tag),
                        'include'  => 'sales_account',
                        'per_page' => 25,
                        'page'     => $page,
                    ));

                    // Send the GET request
                    $response = wp_remote_get($url, [
                        'headers' => $this->get_headers(),
                        'timeout' => 60,
                    ]);

                    // Handle errors
                    if (is_wp_error($response)) {
                        return null;
                    }

                    // Retrieve the body
                    $body = $this->handle_response($response);
                    if (!is_array($body) || empty($body)) {
                        break;
                    }

                    // Validate and iterate over the data
                    foreach ($body as $record) {
                        if (is_array($record) && isset($record['name']) && strtolower(trim($record['name'])) === strtolower(trim($s_tag))) {
                            return sanitize_text_field($record['id']);
                        }
                    }
                    if (count($body) < 25) {
                        break; // the last page
                    }
                }

                // Return an error if no match is found or data is invalid
                return null;
            } catch (Throwable $e) {
                return null;
            }
        }

        /**
         * The real path of an existing file that lies inside the uploads directory; otherwise null. Blocks ../ tricks,
         * symlink escapes, directories, NUL bytes and anything that is not a local file (a URL is never fetched).
         *
         * @param mixed $path Path from the form handler.
         * @return string|null
         */
        public static function existing_upload_file($path)
        {
            if (!is_string($path) || '' === $path || strpos($path, "\0") !== false) {
                return null;
            }
            $upload = wp_get_upload_dir();
            if (!empty($upload['error']) || empty($upload['basedir'])) {
                return null;
            }
            $real = realpath($path);
            $root = realpath($upload['basedir']);
            if (false === $real || false === $root || !is_file($real)) {
                return null;
            }
            $real = wp_normalize_path($real);
            $root = trailingslashit(wp_normalize_path($root));
            if (stripos($real, $root) !== 0) {
                return null;
            }
            return $real;
        }

        /**
         * Adds a note to a record through the Freshsales Notes API (POST /crm/sales/api/notes).
         *
         * @return bool True when Freshsales accepted the note.
         */
        public function add_note($module_name, $record_id, $text)
        {
            try {
                $types = ['contacts' => 'Contact', 'sales_accounts' => 'SalesAccount', 'deals' => 'Deal'];
                if (!$this->base_is_usable() || !isset($types[$module_name]) || '' === trim((string) $text) || '' === (string) $record_id) {
                    return false;
                }
                $response = wp_remote_post($this->instance_url . '/crm/sales/api/notes', [
                    'headers' => $this->get_headers(),
                    'body'    => wp_json_encode(['note' => [
                        'description'     => (string) $text,
                        'targetable_type' => $types[$module_name],
                        'targetable_id'   => is_numeric($record_id) ? (int) $record_id : (string) $record_id,
                    ]]),
                    'timeout' => 60,
                ]);
                if (is_wp_error($response)) {
                    return false;
                }
                $reply = $this->handle_response($response);
                $code  = (int) wp_remote_retrieve_response_code($response);
                return $code >= 200 && $code < 300 && is_array($reply) && !empty($reply['note']['id']);
            } catch (Throwable $e) {
                return false;
            }
        }

        /**
         * Uploads a file to a record.
         *
         * @return array|null The decoded reply, or null when the file is not a local file inside the uploads directory
         *                    or the request failed.
         */
        public function attach_file_to_fw($file_path, $record_id, $module_name)
        {

            try {
                if (!$this->base_is_usable()) {
                    return null;
                }
                $file_path = self::existing_upload_file($file_path);
                if (null === $file_path || !isset($this->file_target[$module_name])) {
                    return null;
                }
                $target_module = $this->file_target[$module_name];
                global $wp_filesystem;

                if (!function_exists('WP_Filesystem')) {
                    require_once(ABSPATH . 'wp-admin/includes/file.php');
                }
                WP_Filesystem();

                $url = $this->instance_url . '/crm/sales/api/documents';

                $file_content = $wp_filesystem->get_contents($file_path);
                if (false === $file_content) {
                    return null;
                }
                $boundary = wp_generate_password(24);
                $file_name = str_replace(['"', "\r", "\n"], '', basename($file_path));
                $mime = function_exists('mime_content_type') ? mime_content_type($file_path) : false;
                if (!$mime) {
                    $mime = 'application/octet-stream';
                }

                // Create multipart body
                $body = '';
                $body .= "--$boundary\r\n";
                $body .= 'Content-Disposition: form-data; name="file"; filename="' . $file_name . '"' . "\r\n";
                $body .= 'Content-Type: ' . $mime . "\r\n\r\n";
                $body .= $file_content . "\r\n";
                $body .= "--$boundary\r\n";
                $body .= 'Content-Disposition: form-data; name="file_name"' . "\r\n\r\n";
                $body .= $file_name . "\r\n";
                $body .= "--$boundary\r\n";
                $body .= 'Content-Disposition: form-data; name="is_shared"' . "\r\n\r\n";
                $body .= "true\r\n";
                $body .= "--$boundary\r\n";
                $body .= 'Content-Disposition: form-data; name="targetable_id"' . "\r\n\r\n";
                $body .= sanitize_text_field($record_id) . "\r\n";
                $body .= "--$boundary\r\n";
                $body .= 'Content-Disposition: form-data; name="targetable_type"' . "\r\n\r\n";
                $body .= $target_module . "\r\n"; // Ensure correct value
                $body .= "--$boundary--\r\n";

                $headers = [
                    'Authorization' => 'Token token=' . $this->api_key,
                    'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
                ];

                $response = wp_remote_post($url, [
                    'headers' => $headers,
                    'body'    => $body,
                    'timeout' => 60,
                ]);

                if (is_wp_error($response)) {
                    return null;
                }

                return $this->handle_response($response);
            } catch (Throwable $e) {
                return null;
            }
        }
    }
    $integrazo_fwcrm_form_api_Instance = new integrazo_fwcrm_form_API();
}
