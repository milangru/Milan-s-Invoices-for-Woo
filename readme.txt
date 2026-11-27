=== Milan's Invoices for Woo ===
Contributors: milangru
Tags: woocommerce, invoice, pdf, orders, dompdf
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically generates, attaches, and manages branded PDF invoices for WooCommerce orders.

== Description ==

Milan's Invoices for Woo generates a branded PDF invoice the moment an order reaches the Processing
status, attaches it to the WooCommerce "Customer Processing Order" email (and to the manual "Email invoice
/ order details to customer" order action), and gives both admins and customers a secure way to download
it afterwards.

**Features**

* Automatic PDF generation on order status change to Processing, with duplicate-generation protection.
* Attaches the invoice to the relevant customer-facing WooCommerce emails automatically.
* Admin settings screen (WooCommerce > Milan's Invoices) for company details, bank account info, and a
  WYSIWYG header/footer with placeholder support ({order_number}, {order_date}, {customer_name},
  {total_amount}).
* Live invoice preview on the settings screen, rendered from your most recent real order. The preview
  reflects your current form values, so you can see changes before saving them.
* HPOS-compatible order metabox with Download / Regenerate Invoice actions.
* Customer-facing "Download PDF Invoice" button on My Account > Orders.
* Secure, capability-checked, nonce-protected downloads — invoice files are never directly browsable.
* Full i18n support (text domain: `milans-invoices-for-woo`).

**Requirements**

This plugin bundles [Dompdf](https://github.com/dompdf/dompdf) via Composer to render PDFs. See "Installation" below.

== Installation ==

1. Upload the plugin to `wp-content/plugins/milans-invoices-for-woo/`, or install it through the WordPress
   plugins screen.
2. This plugin requires its bundled PHP dependencies to be present under `vendor/`. If you're installing
   from a release zip, these are already included. If you're building from source, run
   `composer install --no-dev --optimize-autoloader` in the plugin directory first — see the plugin's
   README.md for a note on a one-time Dompdf packaging quirk to be aware of when doing this.
3. Activate the plugin through the "Plugins" screen in WordPress.
4. Go to WooCommerce > Milan's Invoices and fill in your company details, bank account, and invoice
   header/footer.

== Frequently Asked Questions ==

= Does this work with WooCommerce's High-Performance Order Storage (HPOS)? =

Yes, the plugin declares HPOS compatibility and the order metabox works with both HPOS and legacy
post-based order storage.

= Where are invoice PDFs stored? =

In `wp-content/uploads/milan-invoices/`, which is protected from direct browsing via `.htaccess` and an
empty `index.php`. Downloads are only served through a nonce-protected, capability-checked handler.

= Can customers download their own invoices? =

Yes, from My Account > Orders, for orders in Processing or Completed status once an invoice has been
generated for them.

= Does the settings preview show changes I haven't saved yet? =

Yes. Click "Refresh Preview" and the preview is rendered with whatever is currently in the form,
including the header and footer editors. Nothing is saved until you click "Save Settings".

= Why does the preview say it needs an order? =

The preview is rendered from your most recent real order, so at least one order must exist in your store.

== Screenshots ==

1. Settings screen with live invoice preview.
2. Order admin metabox with Download / Regenerate actions.

== Changelog ==

= 1.0.1 =
* New: the settings-page preview now reflects unsaved form values, including the header and footer editors. Nothing is stored until you click "Save Settings".
* Tweak: settings sanitization is now shared between saving and previewing.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.1 =
The settings preview now shows your current, unsaved changes.

= 1.0.0 =
Initial release.