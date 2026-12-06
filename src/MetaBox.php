<?php declare(strict_types=1);

namespace Juslintek\Invoices;

defined('ABSPATH') || exit;

/**
 * Invoice editing meta box (client details, line items, status).
 */
final class MetaBox {

    private const NONCE = 'juslintek_invoice_meta';

    /** Register the meta box on the invoice CPT. */
    public static function register(): void {
        add_meta_box(
            'juslintek_invoice_details',
            __('Invoice Details', 'juslintek-invoices'),
            [__CLASS__, 'render'],
            InvoicePostType::POST_TYPE,
            'normal',
            'high'
        );
    }

    /** Render the meta box fields. */
    public static function render(\WP_Post $post): void {
        wp_nonce_field(self::NONCE, self::NONCE);

        $client   = (string) get_post_meta($post->ID, InvoicePostType::META_CLIENT_NAME, true);
        $email    = (string) get_post_meta($post->ID, InvoicePostType::META_CLIENT_EMAIL, true);
        $items    = (string) get_post_meta($post->ID, InvoicePostType::META_ITEMS, true);
        $status   = (string) get_post_meta($post->ID, InvoicePostType::META_STATUS, true);
        $due      = (string) get_post_meta($post->ID, InvoicePostType::META_DUE_DATE, true);
        $currency = (string) get_post_meta($post->ID, InvoicePostType::META_CURRENCY, true);
        $currency = $currency !== '' ? $currency : Settings::defaultCurrency();

        echo '<table class="form-table" role="presentation"><tbody>';

        echo '<tr><th scope="row"><label for="juslintek_invoice_client">' . esc_html__('Client name', 'juslintek-invoices') . '</label></th><td>';
        echo '<input type="text" id="juslintek_invoice_client" class="regular-text" name="juslintek_invoice_client" value="' . esc_attr($client) . '">';
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="juslintek_invoice_email">' . esc_html__('Client email', 'juslintek-invoices') . '</label></th><td>';
        echo '<input type="email" id="juslintek_invoice_email" class="regular-text" name="juslintek_invoice_email" value="' . esc_attr($email) . '">';
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="juslintek_invoice_status">' . esc_html__('Status', 'juslintek-invoices') . '</label></th><td>';
        echo '<select id="juslintek_invoice_status" name="juslintek_invoice_status">';
        foreach (InvoicePostType::STATUSES as $slug) {
            echo '<option value="' . esc_attr($slug) . '"' . selected($status, $slug, false) . '>' . esc_html(ucfirst($slug)) . '</option>';
        }
        echo '</select></td></tr>';

        echo '<tr><th scope="row"><label for="juslintek_invoice_due">' . esc_html__('Due date', 'juslintek-invoices') . '</label></th><td>';
        echo '<input type="date" id="juslintek_invoice_due" name="juslintek_invoice_due" value="' . esc_attr($due) . '">';
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="juslintek_invoice_currency">' . esc_html__('Currency', 'juslintek-invoices') . '</label></th><td>';
        echo '<input type="text" id="juslintek_invoice_currency" class="small-text" name="juslintek_invoice_currency" value="' . esc_attr($currency) . '" maxlength="3">';
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="juslintek_invoice_items">' . esc_html__('Line items (JSON)', 'juslintek-invoices') . '</label></th><td>';
        echo '<textarea id="juslintek_invoice_items" class="large-text code" rows="6" name="juslintek_invoice_items">' . esc_textarea($items) . '</textarea>';
        echo '<p class="description">' . esc_html__('Array of {"desc":"...","qty":1,"price":0} objects. Total recalculates on save.', 'juslintek-invoices') . '</p>';
        echo '</td></tr>';

        echo '</tbody></table>';

        if ($post->post_status === 'publish') {
            $url = wp_nonce_url(
                add_query_arg(['action' => 'juslintek_invoice_print', 'invoice' => $post->ID], admin_url('admin-post.php')),
                'juslintek_invoice_print'
            );
            echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url($url) . '">' . esc_html__('Open printable invoice', 'juslintek-invoices') . '</a></p>';
        }
    }

    /** Persist the meta box fields. */
    public static function save(int $post_id): void {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (! isset($_POST[self::NONCE]) || ! wp_verify_nonce(sanitize_key(wp_unslash($_POST[self::NONCE])), self::NONCE)) {
            return;
        }
        if (! current_user_can('edit_post', $post_id)) {
            return;
        }

        // Nonce + capability verified above; each field sanitised below.
        update_post_meta($post_id, InvoicePostType::META_CLIENT_NAME, sanitize_text_field(wp_unslash($_POST['juslintek_invoice_client'] ?? '')));
        update_post_meta($post_id, InvoicePostType::META_CLIENT_EMAIL, sanitize_email(wp_unslash($_POST['juslintek_invoice_email'] ?? '')));
        update_post_meta($post_id, InvoicePostType::META_DUE_DATE, sanitize_text_field(wp_unslash($_POST['juslintek_invoice_due'] ?? '')));

        $status = InvoicePostType::sanitizeStatus(sanitize_key(wp_unslash($_POST['juslintek_invoice_status'] ?? 'draft')));
        update_post_meta($post_id, InvoicePostType::META_STATUS, $status);

        $currency = Settings::sanitize_currency(sanitize_text_field(wp_unslash($_POST['juslintek_invoice_currency'] ?? 'USD')));
        update_post_meta($post_id, InvoicePostType::META_CURRENCY, $currency);

        $raw_items = isset($_POST['juslintek_invoice_items']) ? sanitize_textarea_field(wp_unslash($_POST['juslintek_invoice_items'])) : '[]';
        $items     = json_decode($raw_items, true);
        $items     = is_array($items) ? array_values($items) : [];
        $clean     = [];
        $total     = 0.0;
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $qty     = (float) ($item['qty'] ?? 1);
            $price   = (float) ($item['price'] ?? 0);
            $clean[] = [
                'desc'  => sanitize_text_field((string) ($item['desc'] ?? '')),
                'qty'   => $qty,
                'price' => $price,
            ];
            $total  += $qty * $price;
        }
        update_post_meta($post_id, InvoicePostType::META_ITEMS, wp_json_encode($clean));
        update_post_meta($post_id, InvoicePostType::META_TOTAL, InvoicePostType::sanitizeTotal($total));
    }
}
