<?php

declare(strict_types=1);

namespace App\Modules\Pos\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The till app at /pos: one HTML page, its script, style, manifest and service worker.
 * No session or cookies: the device signs in with its own till token (stored in IndexedDB).
 * The service worker keeps these files, so the till opens and sells with no internet.
 */
class TillAppController extends Controller
{
    /** Files the till may load: name => content type. */
    private const FILES = [
        'till.js' => 'application/javascript; charset=utf-8',
        'till.css' => 'text/css; charset=utf-8',
        'gst.js' => 'application/javascript; charset=utf-8',
        'db.js' => 'application/javascript; charset=utf-8',
    ];

    public function page(): Response
    {
        return response()->view('pos::till.app', ['version' => self::version(), 'texts' => self::texts()])->withHeaders($this->headers('text/html; charset=utf-8', 0));
    }

    public function asset(string $file): Response
    {
        abort_unless(isset(self::FILES[$file]), 404);

        return response((string) file_get_contents(self::path($file)), 200, $this->headers(self::FILES[$file], 300) + ['ETag' => '"'.md5_file(self::path($file)).'"']);
    }

    public function worker(): Response
    {
        $js = str_replace('__VERSION__', self::version(), (string) file_get_contents(self::path('sw.js')));

        return response($js, 200, $this->headers('application/javascript; charset=utf-8', 0) + ['Service-Worker-Allowed' => '/pos']);
    }

    public function manifest(): JsonResponse
    {
        $name = (string) (setting('site_name') ?: config('app.name'));

        return response()->json([
            'name' => $name.' POS', 'short_name' => 'POS', 'start_url' => '/pos', 'scope' => '/pos', 'display' => 'standalone',
            'background_color' => '#0f172a', 'theme_color' => '#0f172a',
            'icons' => [['src' => '/favicon.ico', 'sizes' => '64x64', 'type' => 'image/x-icon']],
        ], 200, $this->headers('application/manifest+json', 3600));
    }

    /**
     * Texts the till script shows, translated (lang/xx.json translates the till too).
     *
     * @return array<string, string>
     */
    public static function texts(): array
    {
        return [
            'walk_in' => __('Walk-in'), 'online' => __('Online'), 'offline' => __('Offline'), 'pending' => __(':count waiting to send'),
            'synced' => __('All sent'), 'last_sync' => __('Last sync :time'), 'never' => __('never'), 'not_linked' => __('This till is not linked.'),
            'wrong_code' => __('This code is wrong or has expired.'), 'need_net' => __('Linking a till needs internet.'),
            'wrong_pin' => __('Wrong PIN.'), 'no_staff' => __('No staff can sell here yet. In the back office, add staff to this store and set their PIN.'),
            'loading' => __('Getting products…'), 'cart_empty' => __('Scan or tap a product.'), 'not_found' => __('Nothing matches :code.'),
            'out_of_stock' => __('Only :stock of :name in stock here. A manager can sell more.'), 'oversell_confirm' => __(':name shows :stock in stock. Sell anyway? The stock will go below zero and needs a recount.'),
            'qty' => __('Quantity'), 'price' => __('Price (₹)'), 'discount' => __('Discount (₹)'), 'remove' => __('Remove'), 'save' => __('Save'),
            'items' => __('Items'), 'taxable' => __('Taxable value'), 'gst' => __('GST'), 'round_off' => __('Round off'), 'total' => __('Total'),
            'pay' => __('Payment'), 'due' => __('Still to pay'), 'change' => __('Change'), 'cash' => __('Cash'), 'card' => __('Card'), 'upi' => __('UPI'),
            'store_credit' => __('Store credit'), 'other' => __('Other'), 'amount' => __('Amount (₹)'), 'reference' => __('Reference (slip / UPI ref)'),
            'add_payment' => __('Add'), 'complete' => __('Complete sale'), 'customer_gstin' => __('Customer GSTIN (business bill)'),
            'customer' => __('Customer'), 'search_customer' => __('Name, phone or email'), 'no_customer' => __('Walk-in (no customer)'),
            'sales' => __('Sales on this till'), 'held' => __('Held bills'), 'resume' => __('Resume'), 'reprint' => __('Reprint'),
            'return' => __('Return'), 'void' => __('Void'), 'void_reason' => __('Why is this sale voided?'), 'reason' => __('Reason'),
            'return_title' => __('Return from :invoice'), 'restock' => __('Back to stock'), 'refund_by' => __('Refund by'),
            'make_return' => __('Refund'), 'nothing_to_return' => __('Choose what comes back.'), 'shift' => __('Shift'),
            'float' => __('Opening cash'), 'cash_sales' => __('Cash sales'), 'cash_refunds' => __('Cash refunds'), 'expected' => __('Expected in drawer'),
            'counted' => __('Counted cash (₹)'), 'difference' => __('Difference'), 'close_shift' => __('Close shift and print Z report'),
            'x_report' => __('Print X report'), 'sales_count' => __('Sales'), 'returns_count' => __('Returns'), 'by_method' => __('By payment method'),
            'sent' => __('Sent'), 'waiting' => __('Waiting to send'), 'problem' => __('Problem: :message'), 'completed' => __('Completed'),
            'voided' => __('Voided'), 'returned' => __('Returned'), 'partly_returned' => __('Partly returned'), 'invoice' => __('Tax invoice'),
            'credit_note' => __('Credit note'), 'thanks' => __('Thank you!'), 'cashier' => __('Cashier'), 'gstin' => __('GSTIN'), 'hsn' => __('HSN'),
            'z_report' => __('Z report'), 'x_report_title' => __('X report (shift so far)'), 'stock' => __('Stock'),
            'offline_locked' => __('This till has been offline for more than :hours hours. Connect to the internet to keep selling.'),
            'wiped' => __('This till was disabled in the back office. Its data was removed from this device.'),
            'no_perm' => __('Ask a manager: you do not have permission for this.'), 'held_saved' => __('Bill held.'),
            'sale_done' => __('Sale :invoice done.'), 'confirm_clear' => __('Clear this bill?'), 'needs_secure' => __('The till needs HTTPS (or localhost) to check PINs.'),
        ];
    }

    /** Changes whenever a till file changes, so every till picks up the new version on its next visit. */
    public static function version(): string
    {
        $hash = '';
        foreach ([...array_keys(self::FILES), 'sw.js'] as $file) {
            $hash .= md5_file(self::path($file));
        }
        $hash .= md5_file(dirname(__DIR__).'/Views/till/app.blade.php');

        return substr(md5($hash), 0, 10);
    }

    private static function path(string $file): string
    {
        return dirname(__DIR__).'/Resources/till/'.$file;
    }

    /** @return array<string, string> */
    private function headers(string $type, int $maxAge): array
    {
        return [
            'Content-Type' => $type,
            'Cache-Control' => $maxAge > 0 ? "public, max-age={$maxAge}" : 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: blob: https:; style-src 'self'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'",
        ];
    }
}
