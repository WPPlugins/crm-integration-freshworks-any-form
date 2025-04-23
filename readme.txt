=== Integration for Freshsales – Contact Form 7, WPForms, Elementor, Gravity Forms & More ===
Contributors: plugcrux, padmadev, integrazo 
Tags: freshsales crm integration, freshworks crm integration, freshsales integration, contact form 7 freshsales, gravity forms freshsales
Requires at least: 5.2
Tested up to: 6.8
Requires PHP: 7.0
Stable tag: 1.0.5
License: GPLv2 or later  
License URI: https://www.gnu.org/licenses/gpl-2.0.html

One plugin for integrating Contact Form 7, WPForms, Elementor Forms, Gravity Forms, and Formidable Forms with Freshsales CRM (by Freshworks).

== Description ==

This plugin allows you to connect Freshsales CRM with all major WordPress contact form plugins. Automatically create accounts and leads in Freshsales CRM (by Freshworks) from form submissions without writing any code.

Supports:
- Contact Form 7
- WPForms
- Elementor Forms
- Gravity Forms
- Formidable Forms

Key benefits:
- Real-time syncing to Freshsales CRM
- Multi-account and multi-form support
- Custom field mapping for Freshsales
- Error logging and resubmission handling

== Features ==

Authentication  
Securely connect your Freshsales CRM (Freshworks CRM) account in a few easy steps. Supports multiple accounts.

Custom Field Mapping  
Map any form field—including custom fields—to Freshsales CRM for full control over data syncing.

Error Log and Resync  
Automatically log failed submissions and retry later with complete error details.

All-in-One Integration  
Connect multiple WordPress form plugins to Freshsales CRM from a single plugin dashboard.

== Installation ==

Automatic Installation  
1. Go to Plugins > Add New in your WordPress dashboard.  
2. Search for **Integrazo** and find this plugin.  
3. Click Install and then Activate.  
4. Go to the plugin settings to connect your Freshsales CRM account.

Manual Installation  
1. Upload the plugin ZIP file via Plugins > Add New > Upload Plugin.  
2. Activate the plugin.  
3. Complete setup in the plugin settings.

== Screenshots ==
1. Connect Account  
2. Map Fields  
3. Detailed Logs  
4. Settings Page    

== Frequently Asked Questions ==

= Which WordPress forms support Freshsales CRM integration? =  
This plugin offers complete Freshsales CRM integration with major WordPress form plugins. It enables automatic creation of contacts, deals, or tickets in Freshsales from form submissions. Supported form builders include:

* [Contact Form 7](https://wordpress.org/plugins/contact-form-7/) – Connect Contact Form 7 to Freshsales CRM to auto-create CRM records.  
* [WPForms](https://wordpress.org/plugins/wpforms-lite/) – Integrate WPForms with Freshsales CRM for real-time data syncing.  
* [Elementor Forms](https://wordpress.org/plugins/elementor/) – Send Elementor form submissions to Freshsales CRM automatically.  
* [Gravity Forms](https://www.gravityforms.com/) – Sync Gravity Forms entries with Freshsales CRM using custom field mapping.  
* [Formidable Forms](https://wordpress.org/plugins/formidable/) – Map Formidable Forms to Freshsales CRM fields for automatic CRM record creation.

= How to connect Contact Form 7 to Freshsales CRM? (Contact Form 7 to Freshsales Integration) =  
To set up Contact Form 7 to Freshworks CRM integration and sync form data automatically:

* Go to the plugin settings and open the **Setup** tab.  
* Select **Contact Form 7** from the supported form plugins.  
* Choose your connected **Freshsales CRM account**.  
* Map Contact Form 7 fields (name, email, etc.) to Freshsales CRM fields.  
* Save the integration to enable Contact Form 7 to Freshsales form syncing.

= How to integrate WPForms with Freshsales CRM? (WPForms to Freshsales CRM Integration) =  
To enable WPForms to Freshworks CRM integration and auto-create records:

* Open plugin settings and go to the **Setup** tab.  
* Choose **WPForms** as your form type.  
* Select your **Freshsales CRM account**.  
* Map WPForms fields (name, phone, message) to Freshsales fields.  
* Save the integration to start WPForms Freshsales form syncing.

= How to send Elementor Forms to Freshsales CRM? (Elementor to Freshsales Integration) =  
Yes, the plugin fully supports Elementor Forms Freshworks CRM integration. Follow these steps:

* Go to the plugin **Setup** section.  
* Choose **Elementor Forms** from the list of supported plugins.  
* Select the Freshsales CRM account for syncing.  
* Map Elementor fields to Freshsales CRM properties.  
* Save and enable Elementor to Freshsales form submission syncing.

= Does this plugin support Gravity Forms Freshsales CRM integration? (Gravity Forms to Freshsales CRM Sync) =  
Absolutely. You can connect Gravity Forms to Freshworks CRM with these steps:

* Open the plugin settings and navigate to the **Setup** section.  
* Select **Gravity Forms** from the plugin list.  
* Choose your connected Freshsales CRM account.  
* Map Gravity Forms fields (like name, email, phone) to Freshsales CRM fields.  
* Save the integration to begin Gravity Forms to Freshsales syncing.

= How to connect Formidable Forms with Freshsales CRM? (Formidable Forms Freshsales Integration) =  
You can sync Formidable Forms with Freshworks CRM to create contacts or deals automatically:

* Open plugin settings and access the **Setup** tab.  
* Choose **Formidable Forms** as the form plugin.  
* Select your Freshworks CRM account.  
* Map Formidable Forms fields to the matching Freshsales CRM fields.  
* Save the setup to start Formidable Forms to Freshsales integration.

= Can I map custom fields in Freshsales CRM? =  
Yes, the plugin supports advanced custom field mapping:

* You can map any form field—including Contact Form 7, WPForms, or Elementor fields—to Freshsales custom properties.  
* This allows for clean, structured CRM data and advanced automation workflows.

= What happens if a form submission fails to sync with Freshsales CRM? =  
If syncing fails:

* The failed submission will appear in the **Error Logs**.  
* You can view detailed Freshsales error messages.  
* Use the **Resync** button to retry the failed record.  
* Need help? [Contact Support](https://integrazo.com/pages/contact?utm_source=readme&utm_medium=support_link&utm_campaign=freshsales_crm_integration).

= Is a Freshsales CRM account required for this plugin to work? =  
Yes. An active Freshsales CRM account is required to connect your WordPress forms and enable syncing.

= How secure is the Freshsales CRM integration? =  
The plugin ensures security and compliance in every connection:

* Encrypted data transfer with Freshsales servers.  
* Follows GDPR-compliant data processing practices.

== Changelog ==

= 1.0.5 =
* Added: Compatibility with WordPress 6.8  
* Fixed: Removed unnecessary use of `$wpdb->prepare()` for static table names  
* Fixed: i18n violation by removing empty `__()` string in `get_columns()`

= 1.0.4 =
* Added: Copy-paste option for predefined field values (select, radio, multi-select fields)  
* Added: Review section  
* Added: Detailed documentation

= 1.0.3 =
* Improved: Security validation for plugin page URLs in the account section  
* Added: Additional Frequently Asked Questions (FAQs)  
* Updated: Refined and expanded documentation

= 1.0.2 =
* Improved: Code parameter handling  
* Removed: Error Log module

= 1.0.1 =
* Enhanced: Security measures to align with WordPress guidelines  
* Improved: Multisite compatibility for seamless integration

= 1.0.0 =
* Initial Release:  
  - Support for Contact Form 7, Gravity Forms, WPForms, Elementor Forms, and Formidable Forms  
  - Error logging and resync features  
  - Email notifications for integration failures

== Support ==
Need help or have a feature request?  

- [Contact Support](https://integrazo.com/pages/contact?utm_source=readme&utm_medium=support_link&utm_campaign=freshworks_integration)  
- [Feature Request](https://integrazo.com/pages/request-feature?utm_source=readme&utm_medium=feature_link&utm_campaign=freshworks_integration)  

**Website**: [https://integrazo.com/](https://integrazo.com/?utm_source=readme&utm_medium=website_link&utm_campaign=freshworks_integration)  
**Email**: [support@integrazo.com](mailto:support@integrazo.com)  

== Additional Notes ==
This plugin is compatible with WordPress multisite installations. Tested rigorously to ensure reliable and efficient CRM integrations.
