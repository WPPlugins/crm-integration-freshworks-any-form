<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/*
 * Dates and times shown in the admin.
 *
 * The plugin's tables fill their time columns with MySQL's CURRENT_TIMESTAMP, which is the database server's own
 * session timezone, not the site timezone and not UTC. The queries therefore also select UNIX_TIMESTAMP(column)
 * (a true UTC timestamp); wp_date() then formats it in the site timezone. Stored values are not touched.
 */

/**
 * True UTC Unix timestamp of a date-time column of one of the plugin's rows.
 *
 * @param object|array $row    Database row.
 * @param string       $column Column name, e.g. 'created_at'.
 * @return int Unix timestamp, or 0 if the row has no usable date.
 */
function integrazo_fwcrm_form_row_timestamp($row, $column)
{
    $key = $column . '_ts';
    if (is_array($row)) {
        $ready = isset($row[$key]) ? $row[$key] : null;
        $raw   = isset($row[$column]) ? $row[$column] : '';
    } else {
        $ready = isset($row->$key) ? $row->$key : null;
        $raw   = isset($row->$column) ? $row->$column : '';
    }
    if (null !== $ready && '' !== $ready) {
        return max(0, (int) $ready);
    }

    if (empty($raw) || !is_string($raw)) {
        return 0;
    }

    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    return max(0, (int) $wpdb->get_var($wpdb->prepare('SELECT UNIX_TIMESTAMP(%s)', $raw)));
}

/**
 * A timestamp as a date and time in the site's timezone, in the site's date/time format.
 *
 * @param int $timestamp UTC Unix timestamp.
 * @return string Empty string for 0.
 */
function integrazo_fwcrm_form_format_timestamp($timestamp)
{
    $timestamp = (int) $timestamp;
    if ($timestamp <= 0) {
        return '';
    }

    return wp_date(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);
}

/**
 * "5 mins", "2 hours"... since a timestamp.
 *
 * @param int $timestamp UTC Unix timestamp.
 * @return string
 */
function integrazo_fwcrm_form_time_ago($timestamp)
{
    return human_time_diff((int) $timestamp, time());
}
