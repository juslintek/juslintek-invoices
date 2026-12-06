<?php
/**
 * Plugin Name: Juslintek Invoices
 * Plugin URI: https://github.com/juslintek/juslintek-invoices
 * Description: Invoicing with line items, auto-recalculated totals, printable PDF-ready output, and multi-currency support.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Author: Linas Jusys
 * Author URI: https://github.com/juslintek
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: juslintek-invoices
 */

defined('ABSPATH') || exit;

define('JUSLINTEK_INVOICE_VERSION', '1.0.0');
define('JUSLINTEK_INVOICE_FILE', __FILE__);
define('JUSLINTEK_INVOICE_DIR', plugin_dir_path(__FILE__));
define('JUSLINTEK_INVOICE_URL', plugin_dir_url(__FILE__));

require_once __DIR__ . '/autoload.php';

add_action('init', [\Juslintek\Invoices\InvoicePostType::class, 'register']);

// Invoice editing meta boxes.
add_action('add_meta_boxes', [\Juslintek\Invoices\MetaBox::class, 'register']);
add_action('save_post_' . \Juslintek\Invoices\InvoicePostType::POST_TYPE, [\Juslintek\Invoices\MetaBox::class, 'save']);

// Admin settings + printable invoice view.
add_action('admin_menu', [\Juslintek\Invoices\Settings::class, 'register_menu']);
add_action('admin_init', [\Juslintek\Invoices\Settings::class, 'register_settings']);
\Juslintek\Invoices\Settings::register_actions();

add_action('plugins_loaded', function () {
    if (defined('WP_CLI') && WP_CLI) {
        \WP_CLI::add_command('juslintek-invoice', \Juslintek\Invoices\CLI\InvoiceCommand::class);
    }
});
