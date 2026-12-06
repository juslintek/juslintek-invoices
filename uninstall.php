<?php
/**
 * Uninstall juslintek-invoices.
 *
 * Removes all plugin options, invoice posts, and post meta cleanly on SQLite and MySQL.
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Remove plugin options (current and legacy prefixes).
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s ESCAPE '!' OR option_name LIKE %s ESCAPE '!'",
        'juslintek!_invoice!_%',
        'gratis!_invoice!_%'
    )
);

// Remove custom post type data and associated post meta via WordPress API.
do {
    $juslintek_invoice_post_ids = get_posts([
        'post_type'      => ['jltek_invoice', 'gratis_invoice'],
        'post_status'    => 'any',
        'posts_per_page' => 100,
        'fields'         => 'ids',
        'no_found_rows'  => true,
    ]);
    $juslintek_invoice_batch_count = count($juslintek_invoice_post_ids);
    foreach ($juslintek_invoice_post_ids as $juslintek_invoice_post_id) {
        wp_delete_post((int) $juslintek_invoice_post_id, true);
    }
} while (100 === $juslintek_invoice_batch_count);
