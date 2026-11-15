<?php
if (! defined('ABSPATH')) {
    exit;
}

$integrazo_fwcrm_form_upgrade_url = INTEGRAZO_FWCRM_FORM_PRODUCT_URL;
$integrazo_fwcrm_form_license_url = admin_url('admin.php?page=crm-integration-freshworks-any-form&tab=settings&menu=license');

// One flat list. For 'free' / 'premium' use the markers 'tick' / 'cross' (a green check badge / a red close badge)
// or a plain text value. Whether a row "differs" is computed from the two values, so the "Differences only"
// toggle can never drift from what the table shows. The split follows the real gates in the code: premium Freshsales
// contact fields and custom fields (integrazo_fwcrm_form_FieldMapping::get_pro_feature_reasons()) and Resync from Logs.
$integrazo_fwcrm_form_premium_features = [
    [
        'name'    => __('Freshsales connections', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Freshsales accounts (address and API key) you can connect.', 'crm-integration-freshworks-any-form'),
        'free'    => __('Unlimited', 'crm-integration-freshworks-any-form'),
        'premium' => __('Unlimited', 'crm-integration-freshworks-any-form'),
    ],
    [
        'name'    => __('Form integrations', 'crm-integration-freshworks-any-form'),
        'desc'    => __('How many forms you can send to Freshsales contacts and accounts.', 'crm-integration-freshworks-any-form'),
        'free'    => __('Unlimited', 'crm-integration-freshworks-any-form'),
        'premium' => __('Unlimited', 'crm-integration-freshworks-any-form'),
    ],
    [
        'name'    => __('Supported form plugins', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Contact Form 7, WPForms, Gravity Forms, Formidable and Elementor.', 'crm-integration-freshworks-any-form'),
        'free'    => __('All plugins', 'crm-integration-freshworks-any-form'),
        'premium' => __('All plugins', 'crm-integration-freshworks-any-form'),
    ],
    [
        'name'    => __('Contacts & Accounts', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Send submissions to the Contacts or the Accounts module.', 'crm-integration-freshworks-any-form'),
        'free'    => 'tick',
        'premium' => 'tick',
    ],
    [
        'name'    => __('Standard & system fields', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Map the standard Freshsales fields plus page URL, entry time, UTM values and location.', 'crm-integration-freshworks-any-form'),
        'free'    => 'tick',
        'premium' => 'tick',
    ],
    [
        'name'    => __('Custom values', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Send a fixed value, optionally with form-field tokens, instead of a single field.', 'crm-integration-freshworks-any-form'),
        'free'    => 'tick',
        'premium' => 'tick',
    ],
    [
        'name'    => __('Add new record only', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Always add the submission as a new record.', 'crm-integration-freshworks-any-form'),
        'free'    => 'tick',
        'premium' => 'tick',
    ],
    [
        'name'    => __('Add or update (upsert)', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Update the record if it already exists (matched by email for contacts, by name for accounts) instead of adding a new one.', 'crm-integration-freshworks-any-form'),
        'free'    => 'cross',
        'premium' => 'tick',
    ],
    [
        'name'    => __('Premium fields', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Advanced Freshsales fields (phone, job title, city, country, owner, lifecycle stage and more) that are only available in the premium version.', 'crm-integration-freshworks-any-form'),
        'free'    => 'cross',
        'premium' => 'tick',
    ],
    [
        'name'    => __('Freshsales custom fields', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Map form fields to the custom fields you created in Freshsales.', 'crm-integration-freshworks-any-form'),
        'free'    => 'cross',
        'premium' => 'tick',
    ],
    [
        'name'    => __('Tags', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Add tags to the record.', 'crm-integration-freshworks-any-form'),
        'free'    => 'cross',
        'premium' => 'tick',
    ],
    [
        'name'    => __('File attachments', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Attach files uploaded in the form to the Freshsales record.', 'crm-integration-freshworks-any-form'),
        'free'    => 'cross',
        'premium' => 'tick',
    ],
    [
        'name'    => __('Logs & email alerts', 'crm-integration-freshworks-any-form'),
        'desc'    => __('See every entry sent, find failed ones and get an email when a submission fails.', 'crm-integration-freshworks-any-form'),
        'free'    => 'tick',
        'premium' => 'tick',
    ],
    [
        'name'    => __('Resync from Logs', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Send failed entries to Freshsales again, one by one or in bulk, without re-submitting the form.', 'crm-integration-freshworks-any-form'),
        'free'    => 'cross',
        'premium' => 'tick',
    ],
    [
        'name'    => __('Priority support', 'crm-integration-freshworks-any-form'),
        'desc'    => __('Faster answers from the plugin team.', 'crm-integration-freshworks-any-form'),
        'free'    => 'cross',
        'premium' => 'tick',
    ],
];


/**
 * Prints one Free / Premium cell: 'tick' and 'cross' become a green check badge / a red close badge, anything
 * else is shown as plain text.
 *
 * @param string $value  'tick', 'cross' or a display string.
 * @param string $column 'free' or 'premium' (picks the badge colour).
 */
$integrazo_fwcrm_form_render_premium_cell = function ($value, $column) {
    if ('tick' === $value) {
        printf(
            '<span class="integrazo_fwcrm_form-premium-check integrazo_fwcrm_form-premium-check--%s" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"></path></svg></span><span class="screen-reader-text">%s</span>',
            esc_attr($column),
            esc_html__('Included', 'crm-integration-freshworks-any-form')
        );
        return;
    }

    if ('cross' === $value) {
        printf(
            '<span class="integrazo_fwcrm_form-premium-cross" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg></span><span class="screen-reader-text">%s</span>',
            esc_html__('Not included', 'crm-integration-freshworks-any-form')
        );
        return;
    }

    printf(
        '<span class="integrazo_fwcrm_form-premium-value integrazo_fwcrm_form-premium-value--%s">%s</span>',
        esc_attr($column),
        esc_html($value)
    );
};
?>
<div id="integrazo_fwcrm_form-content-premium" class="integrazo_fwcrm_form-tab-content">

    <div class="integrazo_fwcrm_form-premium-hero">
        <?php if ($session) : ?>
            <h2 class="integrazo_fwcrm_form-premium-hero__title"><?php esc_html_e('You are on Premium', 'crm-integration-freshworks-any-form'); ?></h2>
            <p class="integrazo_fwcrm_form-premium-hero__text"><?php esc_html_e('Thank you for supporting the plugin. Every Pro feature below is unlocked on this site.', 'crm-integration-freshworks-any-form'); ?></p>
        <?php else : ?>
            <h2 class="integrazo_fwcrm_form-premium-hero__title"><?php esc_html_e('Upgrade to Premium for More Power!', 'crm-integration-freshworks-any-form'); ?></h2>
            <p class="integrazo_fwcrm_form-premium-hero__text"><?php esc_html_e('The free version has everything to get started. Upgrading unlocks premium and custom Freshsales fields, tags, attachments, the Add or update action and resync.', 'crm-integration-freshworks-any-form'); ?></p>
            <a href="<?php echo esc_url($integrazo_fwcrm_form_upgrade_url); ?>" target="_blank" rel="noopener noreferrer" class="integrazo_fwcrm_form-btn-primary">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"></path></svg>
                <?php esc_html_e('Upgrade to Premium', 'crm-integration-freshworks-any-form'); ?>
            </a>
        <?php endif; ?>
    </div>

    <div class="integrazo_fwcrm_form-premium-compare">
        <div class="integrazo_fwcrm_form-premium-compare__header">
            <h2 class="integrazo_fwcrm_form-premium-compare__title"><?php esc_html_e('Free vs Premium', 'crm-integration-freshworks-any-form'); ?></h2>
            <div class="integrazo_fwcrm_form-premium-toggle" role="tablist">
                <button type="button" class="integrazo_fwcrm_form-premium-toggle__btn is-active" data-filter="all" role="tab" aria-selected="true">
                    <?php esc_html_e('All features', 'crm-integration-freshworks-any-form'); ?>
                </button>
                <button type="button" class="integrazo_fwcrm_form-premium-toggle__btn" data-filter="diff" role="tab" aria-selected="false">
                    <?php esc_html_e('Differences only', 'crm-integration-freshworks-any-form'); ?>
                </button>
            </div>
        </div>

        <div class="integrazo_fwcrm_form-premium-compare__table-wrap">
            <table class="integrazo_fwcrm_form-premium-compare__table">
                <thead>
                    <tr>
                        <th class="integrazo_fwcrm_form-premium-compare__col-feature"><?php esc_html_e('Feature', 'crm-integration-freshworks-any-form'); ?></th>
                        <th>
                            <?php esc_html_e('Free', 'crm-integration-freshworks-any-form'); ?>
                            <?php if (!$session) : ?>
                                <span class="integrazo_fwcrm_form-premium-compare__current"><?php esc_html_e('Current plan', 'crm-integration-freshworks-any-form'); ?></span>
                            <?php endif; ?>
                        </th>
                        <th class="integrazo_fwcrm_form-premium-compare__col-premium">
                            <?php esc_html_e('Premium', 'crm-integration-freshworks-any-form'); ?>
                            <?php if ($session) : ?>
                                <span class="integrazo_fwcrm_form-premium-compare__current"><?php esc_html_e('Current plan', 'crm-integration-freshworks-any-form'); ?></span>
                            <?php endif; ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($integrazo_fwcrm_form_premium_features as $integrazo_fwcrm_form_feature) :
                        $integrazo_fwcrm_form_is_diff = ($integrazo_fwcrm_form_feature['free'] !== $integrazo_fwcrm_form_feature['premium']);
                        ?>
                        <tr class="integrazo_fwcrm_form-premium-compare__row" data-diff="<?php echo $integrazo_fwcrm_form_is_diff ? '1' : '0'; ?>">
                            <td class="integrazo_fwcrm_form-premium-compare__feature">
                                <span class="integrazo_fwcrm_form-premium-compare__feature-name"><?php echo esc_html($integrazo_fwcrm_form_feature['name']); ?></span>
                                <span class="integrazo_fwcrm_form-premium-compare__feature-desc"><?php echo esc_html($integrazo_fwcrm_form_feature['desc']); ?></span>
                            </td>
                            <td><?php $integrazo_fwcrm_form_render_premium_cell($integrazo_fwcrm_form_feature['free'], 'free'); ?></td>
                            <td><?php $integrazo_fwcrm_form_render_premium_cell($integrazo_fwcrm_form_feature['premium'], 'premium'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="integrazo_fwcrm_form-premium-compare__empty" hidden><?php esc_html_e('Free already matches Premium on every feature.', 'crm-integration-freshworks-any-form'); ?></p>
        </div>

        <p class="integrazo_fwcrm_form-premium-compare__license">
            <?php esc_html_e('Already purchased?', 'crm-integration-freshworks-any-form'); ?>
            <a href="<?php echo esc_url($integrazo_fwcrm_form_license_url); ?>"><?php esc_html_e('Enter your license key', 'crm-integration-freshworks-any-form'); ?></a>
        </p>
    </div>
</div>
