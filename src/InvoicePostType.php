<?php declare(strict_types=1);

namespace Juslintek\Invoices;

defined('ABSPATH') || exit;

/**
 * Invoice custom post type, creation helper and printable HTML renderer.
 */
final class InvoicePostType {

    public const POST_TYPE = 'jltek_invoice';
    public const STATUSES  = ['draft', 'sent', 'paid', 'overdue'];

    public const META_CLIENT_NAME  = '_juslintek_invoice_client_name';
    public const META_CLIENT_EMAIL = '_juslintek_invoice_client_email';
    public const META_ITEMS        = '_juslintek_invoice_items';
    public const META_STATUS       = '_juslintek_invoice_status';
    public const META_DUE_DATE     = '_juslintek_invoice_due_date';
    public const META_CURRENCY     = '_juslintek_invoice_currency';
    public const META_TOTAL        = '_juslintek_invoice_total';

    /** Register the CPT and its meta. */
    public static function register(): void {
        register_post_type(self::POST_TYPE, [
            'labels'       => [
                'name'          => __('Invoices', 'juslintek-invoices'),
                'singular_name' => __('Invoice', 'juslintek-invoices'),
            ],
            'public'       => false,
            'show_ui'      => true,
            'show_in_rest' => false,
            'menu_icon'    => 'dashicons-media-text',
            'supports'     => ['title', 'custom-fields'],
        ]);

        $auth_callback = static function ($allowed = false, string $meta_key = '', $object_id = 0): bool {
            unset($allowed, $meta_key);
            $post_id = (int) $object_id;
            return $post_id > 0 ? current_user_can('edit_post', $post_id) : current_user_can('edit_posts');
        };

        $meta_schemas = [
            self::META_CLIENT_NAME  => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            self::META_CLIENT_EMAIL => ['type' => 'string', 'sanitize_callback' => 'sanitize_email'],
            self::META_ITEMS        => ['type' => 'string', 'sanitize_callback' => [__CLASS__, 'sanitizeItems']],
            self::META_STATUS       => ['type' => 'string', 'sanitize_callback' => [__CLASS__, 'sanitizeStatus']],
            self::META_DUE_DATE     => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            self::META_CURRENCY     => ['type' => 'string', 'sanitize_callback' => [Settings::class, 'sanitize_currency']],
            self::META_TOTAL        => ['type' => 'number', 'sanitize_callback' => [__CLASS__, 'sanitizeTotal']],
        ];

        foreach ($meta_schemas as $key => $schema) {
            register_post_meta(self::POST_TYPE, $key, [
                'type'              => $schema['type'],
                'single'            => true,
                'show_in_rest'      => false,
                'sanitize_callback' => $schema['sanitize_callback'],
                'auth_callback'     => $auth_callback,
            ]);
        }
    }

    /**
     * Sanitise line items JSON/array.
     *
     * @param mixed $value Raw items JSON or array.
     */
    public static function sanitizeItems($value): string {
        $items = is_array($value) ? $value : json_decode((string) $value, true);
        if (! is_array($items)) {
            return '[]';
        }
        $clean = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $clean[] = [
                'desc'  => sanitize_text_field((string) ($item['desc'] ?? '')),
                'qty'   => (float) ($item['qty'] ?? 1),
                'price' => (float) ($item['price'] ?? 0),
            ];
        }
        return (string) wp_json_encode($clean);
    }

    /**
     * Sanitise invoice status slug.
     *
     * @param mixed $value Raw status value.
     */
    public static function sanitizeStatus($value): string {
        $status = sanitize_key((string) $value);
        return in_array($status, self::STATUSES, true) ? $status : 'draft';
    }

    /**
     * Sanitise invoice float total to 2 decimal places.
     *
     * @param mixed $value Raw total value.
     */
    public static function sanitizeTotal($value): float {
        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }
        $cleaned = preg_replace('/[^0-9.\-]/', '', sanitize_text_field((string) $value));
        return is_numeric($cleaned) ? round((float) $cleaned, 2) : 0.0;
    }

    /** Create an invoice from a data array; returns the new post ID. */
    public static function create(array $data): int {
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        $total = array_sum(array_map(
            static fn($i) => (float) ($i['qty'] ?? 1) * (float) ($i['price'] ?? 0),
            $items
        ));
        $number = 'INV-' . gmdate('Ymd') . '-' . wp_rand(100, 999);

        $id = wp_insert_post([
            'post_type'   => self::POST_TYPE,
            'post_title'  => $number,
            'post_status' => 'publish',
            'meta_input'  => [
                self::META_CLIENT_NAME  => sanitize_text_field((string) ($data['client'] ?? '')),
                self::META_CLIENT_EMAIL => sanitize_email((string) ($data['email'] ?? '')),
                self::META_ITEMS        => self::sanitizeItems(array_values($items)),
                self::META_TOTAL        => self::sanitizeTotal($total),
                self::META_STATUS       => 'draft',
                self::META_DUE_DATE     => sanitize_text_field((string) ($data['due'] ?? gmdate('Y-m-d', strtotime('+30 days')))),
                self::META_CURRENCY     => Settings::sanitize_currency((string) ($data['currency'] ?? Settings::defaultCurrency())),
            ],
        ]);

        return is_wp_error($id) ? 0 : (int) $id;
    }

    /** Decode the stored line items for an invoice. */
    public static function items(int $invoiceId): array {
        $raw  = (string) get_post_meta($invoiceId, self::META_ITEMS, true);
        $data = json_decode($raw !== '' ? $raw : '[]', true);
        return is_array($data) ? $data : [];
    }

    /** Build printable invoice HTML (escaped, safe to echo via wp_kses_post). */
    public static function generateHTML(int $invoiceId): string {
        $inv = get_post($invoiceId);
        if (! $inv || $inv->post_type !== self::POST_TYPE) {
            return '';
        }

        $items    = self::items($invoiceId);
        $total    = (float) get_post_meta($invoiceId, self::META_TOTAL, true);
        $client   = (string) get_post_meta($invoiceId, self::META_CLIENT_NAME, true);
        $due      = (string) get_post_meta($invoiceId, self::META_DUE_DATE, true);
        $currency = (string) get_post_meta($invoiceId, self::META_CURRENCY, true);
        $currency = $currency !== '' ? $currency : 'USD';
        $business = Settings::businessName();

        $html  = '<div style="font-family:system-ui;max-width:700px;margin:0 auto;padding:40px">';
        if ($business !== '') {
            $html .= '<p style="font-weight:700;font-size:1.1em;margin:0 0 8px">' . esc_html($business) . '</p>';
        }
        $html .= '<h1 style="margin:0">' . esc_html($inv->post_title) . '</h1>';
        $html .= '<p>' . esc_html__('Client:', 'juslintek-invoices') . ' <strong>' . esc_html($client) . '</strong> | ' . esc_html__('Due:', 'juslintek-invoices') . ' ' . esc_html($due) . '</p>';
        $html .= '<table style="width:100%;border-collapse:collapse;margin:20px 0"><thead><tr>';
        $html .= '<th style="text-align:left;border-bottom:2px solid #000;padding:8px">' . esc_html__('Item', 'juslintek-invoices') . '</th>';
        $html .= '<th style="text-align:right;border-bottom:2px solid #000;padding:8px">' . esc_html__('Qty', 'juslintek-invoices') . '</th>';
        $html .= '<th style="text-align:right;border-bottom:2px solid #000;padding:8px">' . esc_html__('Price', 'juslintek-invoices') . '</th>';
        $html .= '<th style="text-align:right;border-bottom:2px solid #000;padding:8px">' . esc_html__('Total', 'juslintek-invoices') . '</th>';
        $html .= '</tr></thead><tbody>';

        foreach ($items as $item) {
            $qty       = (float) ($item['qty'] ?? 1);
            $price     = (float) ($item['price'] ?? 0);
            $lineTotal = $qty * $price;
            $html     .= '<tr>';
            $html     .= '<td style="padding:8px;border-bottom:1px solid #eee">' . esc_html((string) ($item['desc'] ?? '')) . '</td>';
            $html     .= '<td style="text-align:right;padding:8px;border-bottom:1px solid #eee">' . esc_html(number_format_i18n($qty)) . '</td>';
            $html     .= '<td style="text-align:right;padding:8px;border-bottom:1px solid #eee">' . esc_html(number_format($price, 2)) . '</td>';
            $html     .= '<td style="text-align:right;padding:8px;border-bottom:1px solid #eee">' . esc_html(number_format($lineTotal, 2)) . '</td>';
            $html     .= '</tr>';
        }

        $html .= '</tbody></table>';
        $html .= '<p style="text-align:right;font-size:1.5em;font-weight:700">' . esc_html__('Total:', 'juslintek-invoices') . ' ' . esc_html($currency . ' ' . number_format($total, 2)) . '</p>';
        $html .= '</div>';

        return $html;
    }
}
