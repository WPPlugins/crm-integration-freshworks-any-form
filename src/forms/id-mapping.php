<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

// Check if the class already exists to avoid redeclaration.
if (!class_exists('integrazo_fwcrm_form_IdMapping')) {
    class integrazo_fwcrm_form_IdMapping
    {
        // Return the map of plugin IDs and their corresponding names
        public function get_plugin_id_map()
        {
            return [
                1 => 'Contact Form 7',
                2 => 'WP Forms',
                3 => 'Gravity Forms',
                4 => 'Ninja Forms',
                5 => 'Formidable Forms',
                6 => 'Everest Forms',
                7 => 'Elementor Form'
            ];
        }

        public function get_plugin_method_map()
        {
            return [
                1 => 'getContactForm7Forms',
                2 => 'getWPFormsForms',
                3 => 'getGravityFormsForms',
                4 => 'getNinjaFormsForms',
                5 => 'getFormidableFormsForms',
                6 => 'getEverestFormsForms',
                7 => 'getElementorForms'
            ];
        }

        public function get_plugin_option_map()
        {
            return [
                1 => 'integrazo_fwcrm_form_contactforms_mapping',
                2 => 'integrazo_fwcrm_form_wpforms_mapping',
                3 => 'integrazo_fwcrm_form_gravityforms_mapping',
                4 => 'integrazo_fwcrm_form_ninjaforms_mapping',
                5 => 'integrazo_fwcrm_form_formidableforms_mapping',
                6 => 'integrazo_fwcrm_form_everestforms_mapping',
                7 => 'integrazo_fwcrm_form_elementorforms_mapping'
            ];
        }

        // Get plugin name by its ID
        public function get_plugin_name_by_id($plugin_id)
        {
            $name_map = $this->get_plugin_id_map();
            return $name_map[$plugin_id] ?? null;  // Return null if not found
        }

        // Get plugin method by its ID
        public function get_plugin_method_by_id($plugin_id)
        {
            $method_map = $this->get_plugin_method_map();
            return $method_map[$plugin_id] ?? null;  // Return null if not found
        }

        // Get plugin option by its ID
        public function get_plugin_option_by_id($plugin_id)
        {
            $option_map = $this->get_plugin_option_map();
            return $option_map[$plugin_id] ?? null;  // Return null if not found
        }

        // Get plugin ID by its name
        public function get_plugin_id_by_name($plugin_name)
        {
            $name_map = array_flip($this->get_plugin_id_map());
            return $name_map[$plugin_name] ?? null;  // Return null if not found
        }

        // Get plugin ID by its method name
        public function get_plugin_id_by_method($method_name)
        {
            $method_map = array_flip($this->get_plugin_method_map());
            return $method_map[$method_name] ?? null;  // Return null if not found
        }

        // Get plugin ID by its option name
        public function get_plugin_id_by_option($option_name)
        {
            $option_map = array_flip($this->get_plugin_option_map());
            return $option_map[$option_name] ?? null;  // Return null if not found
        }

        // Call the method dynamically by plugin ID
        public function call_plugin_method($plugin_id, $formInstance)
        {
            $method_map = $this->get_plugin_method_map();

            if (isset($method_map[$plugin_id])) {
                $method_name = $method_map[$plugin_id];

                // Dynamically call the method
                if (method_exists($formInstance, $method_name)) {
                    return $formInstance->$method_name();  // Call the method on the form instance
                } else {
                    return "Method does not exist.";
                }
            }

            return "Invalid plugin ID.";
        }
    }
    $integrazo_fwcrm_form_idMappingInstance = new integrazo_fwcrm_form_IdMapping();
}