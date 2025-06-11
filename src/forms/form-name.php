<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit; // Prevent direct access to the file.
}

// Check if the class already exists to avoid redeclaration.
if (!class_exists('integrazo_fwcrm_form_FormNames')) {
    class integrazo_fwcrm_form_FormNames
    {
        // Constructor for loading required dependencies, if any
        public function __construct()
        {
            // Add any necessary initialization here
        }

        /**
         * Retrieves the name of a Contact Form 7 form by form ID.
         */
        public function getContactForm7Name($form_id)
        {
            $form = get_post($form_id);
            return ($form && $form->post_type === 'wpcf7_contact_form') ? $form->post_title : __('Unknown Form', 'crm-integration-freshworks-any-form');
        }

        /**
         * Retrieves the name of a WPForms form by form ID.
         */
        public function getWPFormsName($form_id)
        {
            $form = wpforms()->form->get($form_id);
            return $form ? $form->post_title : __('Unknown Form', 'crm-integration-freshworks-any-form');
        }

        /**
         * Retrieves the name of a Gravity Forms form by form ID.
         */
        public function getGravityFormsName($form_id)
        {
            if (class_exists('GFAPI')) {
                $form = \GFAPI::get_form($form_id);
                return $form ? $form['title'] : __('Unknown Form', 'crm-integration-freshworks-any-form');
            }
            return __('Gravity Forms not found', 'crm-integration-freshworks-any-form');
        }

        /**
         * Retrieves the name of a Ninja Forms form by form ID.
         */
        public function getNinjaFormsName($form_id)
        {
            // if (function_exists('Ninja_Forms')) {
            //     $form = Ninja_Forms()->form($form_id);
            //     return $form ? $form->get_setting('title') : __('Unknown Form', 'crm-integration-freshworks-any-form');
            // }
            return __('Ninja Forms not found', 'crm-integration-freshworks-any-form');
        }

        /**
         * Retrieves the name of a Formidable Forms form by form ID.
         */
        public function getFormidableFormsName($form_id)
        {
            if (class_exists('FrmForm')) {
                $form = \FrmForm::getOne($form_id);
                return $form ? $form->name : __('Unknown Form', 'crm-integration-freshworks-any-form');
            }
            return __('Formidable Forms not found', 'crm-integration-freshworks-any-form');
        }

        /**
         * Retrieves the name of an Everest Forms form by form ID.
         */
        public function getEverestFormsName($form_id)
        {
            // Query for the specific Everest Form post
            $args = [
                'p'              => $form_id, // The specific post ID to retrieve
                'post_type'      => 'everest_form',
                'post_status'    => 'publish', // Ensure it's a published form
            ];

            $forms_query = new WP_Query($args);

            // Check if the form exists
            if ($forms_query->have_posts()) {
                $forms_query->the_post(); // Set up post data for the form
                $form_name = get_the_title();
                wp_reset_postdata(); // Reset post data
                return $form_name;
            }

            // Return default message if no form is found
            return __('Unknown Form', 'crm-integration-freshworks-any-form');
        }


        /**
         * Retrieves the name of an Elementor Form by form ID.
         */
        /* public function getElementorFormName($form_id)
        {
            global $wpdb;

            // Query to fetch Elementor form data and associated page titles
            $query = "
        SELECT m.post_id, m.meta_value, p.post_title
        FROM {$wpdb->postmeta} m
        INNER JOIN {$wpdb->posts} p ON m.post_id = p.ID
        WHERE m.meta_key = '_elementor_data' AND p.post_status = 'publish'
    ";
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $results = $wpdb->get_results($query, ARRAY_A);

            if ($results) {
                foreach ($results as $result) {
                    $form_elements = json_decode($result['meta_value'], true); // Decode JSON

                    if (is_array($form_elements)) {
                        foreach ($form_elements as $element_group) {
                            if (is_array($element_group)) {
                                foreach ($element_group['elements'] ?? [] as $element) {
                                    if (is_array($element) && isset($element['id'], $element['settings']['form_name'])) {
                                        // Match the form ID
                                        if ($element['id'] === $form_id) {
                                            return $element['settings']['form_name'] . " - " . $result['post_title'];
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

            return __('Unknown Form', 'crm-integration-freshworks-any-form');
        }*/

        public function getElementorFormName($form_id)
        {
            // Return empty string by default
            $form_name = '';

            // ✅ Check if Elementor Pro class exists
            if (! class_exists('\ElementorPro\Modules\Forms\Submissions\Database\Repositories\Form_Snapshot_Repository')) {
                return $form_name;
            }

            try {
                $formsnaps = \ElementorPro\Modules\Forms\Submissions\Database\Repositories\Form_Snapshot_Repository::instance()->all();

                foreach ($formsnaps as $form) {
                    if ($form->id === $form_id) {
                        $page_title = get_the_title($form->post_id);
                        $form_name = $form->name . ' - ' . $page_title;
                        break; // Found → exit loop
                    }
                }

                return $form_name;
            } catch (Throwable $e) {
                return $form_name; // return empty string if error
            }
        }



        /**
         * Retrieves the form name based on the form type ID and form ID.
         */
        public function getFormName($form_type, $form_id)
        {
            switch ($form_type) {
                case 1:
                    return $this->getContactForm7Name($form_id);
                case 2:
                    return $this->getWPFormsName($form_id);
                case 3:
                    return $this->getGravityFormsName($form_id);
                case 4:
                    return $this->getNinjaFormsName($form_id);
                case 5:
                    return $this->getFormidableFormsName($form_id);
                case 6:
                    return $this->getEverestFormsName($form_id);
                case 7:
                    return $this->getElementorFormName($form_id);
                default:
                    return __('Unknown Form Type', 'crm-integration-freshworks-any-form');
            }
        }
    }
    $integrazo_fwcrm_form_formNamesInstance = new integrazo_fwcrm_form_FormNames();
}
