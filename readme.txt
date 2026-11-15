=== Integration for Freshsales – Contact Form 7, WPForms, Elementor, Gravity Forms and More ===
Contributors: plugcrux, padmadev, integrazo
Tags: freshsales, freshworks, contact form 7, wpforms, elementor forms
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect Contact Form 7, WPForms, Elementor Forms, Gravity Forms, and more form submissions with Freshsales CRM.

== Description ==

This plugin sends form submissions from Contact Form 7, WPForms, Elementor Forms, Gravity Forms, and Formidable Forms to Freshsales CRM (by Freshworks).

When a visitor submits a form, the plugin can create or update records (Contacts or Accounts) in your Freshsales account. This reduces manual data entry and keeps your Freshsales data in sync with your website forms.

Supported form plugins:

- [Contact Form 7](https://wordpress.org/plugins/contact-form-7/)
- [WPForms](https://wordpress.org/plugins/wpforms-lite/)
- [Elementor Forms](https://wordpress.org/plugins/elementor/)
- [Gravity Forms](https://www.gravityforms.com/)
- [Formidable Forms](https://wordpress.org/plugins/formidable/)

https://www.youtube.com/watch?v=y_aV8g73uW8

== Authentication ==

To connect your Freshsales account:

1. Go to Settings > Connections in the plugin.
2. Click Add Connection.
3. Enter a name for the connection (for example, "Main Freshsales account").
4. Enter your account domain (for example, `https://yourcompany.myfreshworks.com`).
5. Enter your Freshsales API key (in Freshsales: your profile > Settings > API Settings).
6. Click Save & test. The key is checked right away.

The API key is never shown again after it is saved. To change it, click Edit on the connection and enter the new key; leave the key box empty to keep the saved one. If Freshsales stops accepting a key, the connection is marked "Invalid API key" and a notice is shown until you enter a valid key.

== Add Integration ==

To create a new integration:

1. Go to the Setup page and click Add Integration.
2. Step 1 - Form & module: enter a name, choose the form, the Freshsales connection and the module (Contacts or Accounts). You can test the connection here.
3. Step 2 - Field mapping: map form fields to Freshsales fields. Optional "Additional details" let you add tags and file attachments.
4. Step 3 - Record action & save: choose whether to always add a new record or to add or update. Use Test run to send one real record, then save.

== Logs ==

The Logs page shows every form entry sent to Freshsales and its result.

- Success - the record was created or updated.
- Failed - Freshsales did not accept the entry. Open the entry to see the request, the response and advice on what to do.

You can filter by status, integration, message and date, search, delete entries, and resync failed entries one by one or in bulk.

== Settings ==

- Connections - add, edit, rename, test and remove Freshsales connections.
- Notifications - email alerts when a submission fails, and when the plugin is deactivated.
- General - delete all plugin data when the plugin is uninstalled.
- License - activate or deactivate a license key.

== External services ==

This plugin connects to the services below. Nothing is sent until you connect a Freshsales account; each service is used only for the purpose given.

= 1. Freshworks CRM (Freshsales) =

What it is: the CRM your form entries are sent to.

Where: the Freshsales account domain you enter for each connection (for example https://yourcompany.myfreshworks.com, or an older yourcompany.freshsales.io address). Each connection talks only to its own domain.

What is sent, and when:

- When you save or test a connection, and when you open the Add / Edit integration screen: your API key (in the request header) and a request for the fields of the Contacts or Accounts module.
- When a form is submitted (and when you resync a log entry or run a Test run): the form values you mapped to Freshsales fields, tags, and any files from the form's upload fields that you chose to attach.
- While an integration maps an account name: a search request for an existing account with that name.

Freshworks Terms of Service: https://www.freshworks.com/terms/
Freshworks Privacy Policy: https://www.freshworks.com/privacy/

= 2. Integrazo license service (Pro license key) =

What it is: the service that validates Pro license keys. It is a custom API hosted on Zoho Creator (www.zohoapis.in). It is used only if you enter a Pro license key (to activate, deactivate or validate it).

Service provider: Integrazo, https://integrazo.com
Terms of Service: https://integrazo.com/policies/terms-of-service
Privacy Policy: https://integrazo.com/policies/privacy-policy

= 3. ip-api.com (visitor location, optional) =

What it is: a geolocation service. It is used only if an integration maps the "City", "State" or "Country" system fields to a Freshsales field.

What is sent, and when: the IP address of the visitor who submits that form, at the time of the submission. The city, region and country that come back are sent to Freshsales with the record.

Terms of Service and Privacy Policy: https://ip-api.com/docs/legal

= 4. Deactivation feedback form (Zoho Creator) =

What it is: a short feedback form shown in a pop-up when you click Deactivate on the Plugins screen. It is a Zoho Creator form (creatorapp.zohopublic.in) loaded in a frame, and only after you click Deactivate. Nothing is sent unless you fill in and submit the form; you can skip it with the Deactivate button.

What is sent, if you submit the form: your answers, and the plugin name (crm-integration-freshworks-any-form).

== Privacy and Data Handling ==

- Form submission data is sent from your WordPress site to Freshsales through its API, using the account domain and API key you entered.
- Your API key is stored in your WordPress database and is not shown again after saving.
- See "External services" above for every other service the plugin can contact and what is sent.
- No form submission data is sent to Integrazo.

== Free and Paid Features ==

The plugin is available in a free version with optional paid features.

Free version includes:

- Unlimited Freshsales connections
- Unlimited form integrations for Contact Form 7, WPForms, Elementor Forms, Gravity Forms and Formidable Forms
- Contacts and Accounts modules
- Standard fields, custom values and system fields (page URL, entry time, UTM values, location)
- "Always add as a new record" action
- Test run, Logs and email alerts for failed entries

Paid version adds:

- "Add or update" action (updates the record if it already exists)
- Premium Freshsales fields
- Freshsales custom fields
- Tags
- File attachments
- Resync of failed entries from the Logs

Upgrade now: https://integrazo.com/products/freshworks-crm-integration-with-any-form

== Features Overview ==

- Connect Freshsales to supported form plugins
- Several Freshsales connections, each with its own domain and API key
- Map form fields to Freshsales fields, including custom fields, tags and attachments
- Real-time sending of form submissions to Freshsales
- Logs with status, request and response details
- Resync of failed entries
- Optional email alerts for failed entries and for plugin deactivation

== Installation ==

Automatic installation
1. Go to Plugins > Add New in your WordPress dashboard.
2. In the search bar, type Integrazo and locate this plugin.
3. Click Install and then Activate.
4. Go to Settings > Connections to connect your Freshsales account.

Manual installation
1. Upload the plugin ZIP file via Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Go to the plugin's Settings > Connections and complete the setup.

== Screenshots ==

1. Connect Freshsales
2. Set up integration
3. Map form fields
4. Add details and filters
5. Notification settings
6. Submission logs

== Frequently Asked Questions ==

= Which WordPress form plugins does this support? =

Contact Form 7, WPForms, Elementor Forms, Gravity Forms and Formidable Forms.

= Where do I find my API key and account domain? =

In Freshsales, open your profile > Settings > API Settings. The domain is the address you use to open Freshsales, for example https://yourcompany.myfreshworks.com.

= Which modules can I send to? =

Contacts and Accounts.

= Can I map custom fields in Freshsales? =

Yes. Custom fields of the chosen module are listed in the field mapping (paid feature).

= What happens if a submission cannot be sent to Freshsales? =

It is recorded in the Logs with the answer from Freshsales. You can resync it later (paid feature). If Freshsales no longer accepts your API key, the connection is marked "Invalid API key" until you enter a valid one.

= Why was the same contact added twice? =

With "Always add as a new record" every submission is sent as a new record. Use "Add or update" (paid feature) to update an existing record instead. Freshsales may need about a minute before a record it just created can be found again.

= Do I need a Freshsales account? =

Yes, you need an active Freshsales account to send data from your WordPress site.

= Is data transfer secure? =

Requests go to your Freshsales domain over HTTPS using your API key. Use HTTPS on your own site as well.

= Are file attachments sent from my form? =

Yes (paid feature). Only files that the form stores in the WordPress uploads folder are attached.

== Changelog ==

= 2.0.0 =
* New: Redesigned admin with Setup, Logs and Settings screens that update without reloading the page.
* New: Full-page wizard to add and edit integrations, with Test connection, Refresh fields and Test run.
* New: Additional details for tags and file attachments, including several attachment fields.
* New: Connections tab with Test connection, an "Invalid API key" alert and a masked API key.
* New: Success entries are recorded in the Logs, with All, Success and Failed views.
* New: Rename, duplicate (the copy starts paused) and bulk actions for integrations and connections.
* New: Optional email alert when the plugin is deactivated.
* Improved: No limit on the number of connections and integrations.
* Improved: Your existing connections, integrations, mappings and logs work as before.
* Improved: Files are attached from the WordPress uploads folder for every supported form plugin.
* Improved: Faster Logs, times shown in your site's timezone, PHP 7.4 compatibility, security and translation support.

= 1.0.18 =
* Checked: Tested and confirmed compatible with WordPress 7.1.

= 1.0.17 =
* Fixed: Missing spacing between the add (+) and remove (−) buttons in the field mapping table.

= 1.0.16 =
* Security: Hardened admin AJAX endpoints with proper capability checks.
* Security: Added input validation for admin tab navigation.
* Security: Improved data sanitization and output escaping across admin views.
* Fixed: Error log time filter now works correctly.
* Fixed: Integration field mapping data no longer gets corrupted on save.
* Checked: Tested and confirmed compatible with WordPress 7.0.

= 1.0.15 =
* Security: Added ABSPATH check to prevent direct file access across missing files.
* Fixed: License expiry notice now displays correctly for all expired licenses,
  regardless of how long ago the license expired.

= 1.0.14 =
* Fixed: Settings link in Plugins page now uses admin_url() for improved compatibility.
* Improved: Code hardening with stricter output escaping in admin views.
* Checked: Tested and confirmed compatible with WordPress 6.9.1.

= 1.0.13 =
* Improved: Readme content clarity and wording for better understanding of supported forms and Freshsales CRM integrations.
* Updated: Short description to clearly mention support for other form submissions.
* Improved: Minor UI text refinements across admin pages.

= 1.0.12 =
* Changed: Replaced transient-based account authentication storage with WordPress options for improved reliability.
* Improved: Account authentication flow stability during Zoho OAuth redirects.
* Improved: Better handling of authentication errors and session recovery.
* Improved: Data sanitization and validation in the Accounts and Setup pages.
* Fixed: Edge cases where account data could be lost during browser refresh or delayed redirects.

= 1.0.11 =
* Checked: Plugin tested and confirmed compatible with WordPress 6.9
* Updated: "Tested up to" value updated to 6.9 in readme.txt

= 1.0.10 =
* Updated: Readme file revised to follow WordPress.org guidelines.
* Updated: Description, tags, and sections simplified for clarity and compliance.

= 1.0.9 =
* Changed: Elementor Forms integration flow updated for smoother setup
* Improved: Better results and reliability when mapping Elementor form fields

= 1.0.8 =  
* Added: New FAQ about disabling specific integrations  
* Fixed: All error notices shown by WP error log or debug mode  
* Checked: Plugin tested with latest WordPress 6.8 and works fine 

= 1.0.7 =  
**Fixed:** Elementor Forms field-loading issue

= 1.0.6 =  
**Added:** Improved validation and sanitization  
**Fixed:** Fixed issue causing a blank page when selecting a list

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

- https://integrazo.com/pages/contact?utm_source=readme&utm_medium=support_link&utm_campaign=freshworks_integration  
- https://integrazo.com/pages/request-feature?utm_source=readme&utm_medium=feature_link&utm_campaign=freshworks_integration  

Website: https://integrazo.com/  
Email: support@integrazo.com  

== Additional Notes ==

This plugin works on each site of a WordPress multisite network (activate it per site) and has been tested for compatibility with recent WordPress versions.
