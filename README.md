# Milan's Invoices for Woo

Automatically generates, attaches, and manages branded PDF invoices for WooCommerce orders.

## Installation

1. Copy this folder into `wp-content/plugins/milans-invoices-for-woo/`.
2. Install the Dompdf dependency (required — the plugin will show an admin error if missing):
    ```bash
    cd wp-content/plugins/milans-invoices-for-woo
    composer install --no-dev --optimize-autoloader
    ```
3. **One-time build step — see "Build notes" below before skipping this.** After `composer install`,
   run:
    ```bash
    echo "2.0.8" > vendor/dompdf/dompdf/VERSION
    ```
    This only needs to be done once per `vendor/` build (i.e. once per release you package), on your own
    machine — never at runtime, and never as code shipped inside the plugin. See "Build notes" for why.
4. Activate the plugin in **Plugins > Installed Plugins**. Activation automatically creates
   `wp-content/uploads/milan-invoices/` with a hardening `.htaccess` (`Deny from all` / `Options -Indexes`)
   and an empty `index.php`, so files in that folder can never be listed or accessed directly by URL —
   all downloads go through the nonce- and capability-protected `admin-post.php` handler.
5. Go to **WooCommerce > Milan's Invoices** and fill in:
    - Company Name, Company Address, Tax/VAT ID, Bank Account details.
    - Invoice Header / Footer (WYSIWYG). Supported placeholders:
      `{order_number}`, `{order_date}`, `{customer_name}`, `{total_amount}`.

## How it works

- When an order transitions to **Processing**, the plugin checks order meta `_milan_invoice_generated`.
  If it's empty, a PDF is rendered via Dompdf and saved as `INV-{order_number}-{order_id}.pdf` inside the
  secured uploads folder. The meta flag prevents any duplicate generation on subsequent status changes.
- The generated PDF is attached to the WooCommerce **"Customer Processing Order"** email
  (`customer_processing_order`), the built-in **"Email invoice / order details to customer"** order action
  (`customer_invoice` — the one triggered manually from the order screen's "Order actions" dropdown), and
  the **"Customer Completed Order"** email (`customer_completed_order`).
- **WooCommerce > Milan's Invoices** includes a live PDF preview panel alongside the settings form. It
  renders your most recently created order through the actual invoice template and Dompdf — the same code
  path used for real invoices — so what you see is exactly what customers will get. Save your settings, then
  click "Refresh Preview" to see the changes reflected.
- Admins get a **Milan's Invoice** metabox on the single order screen (works with both HPOS and legacy
  post-based orders) showing status, invoice number, a **Download PDF** button, and a nonce-protected
  **Regenerate Invoice** button.
- Customers see a **Download PDF Invoice** button next to Processing/Completed orders under
  **My Account > Orders**. Downloads are streamed with `readfile()` only after verifying the requester is
  either an admin (`manage_woocommerce`) or the order's own customer, and after validating the resolved
  file path stays inside the secured invoices directory.

## File structure

```
milan-invoices-for-woo.php              Bootstrap, activation hook, HPOS compatibility declaration
composer.json                            Requires dompdf/dompdf
readme.txt                               WordPress.org-format readme (required for Plugin Check / SVN)
includes/class-milan-settings.php        Settings screen (seller info + wp_editor header/footer + preview)
includes/class-milan-pdf.php             Dompdf rendering engine, file paths, invoice meta helpers
includes/class-milan-trigger.php         Status hook, email attachment, My Account button, secure download
includes/class-milan-admin-order.php     HPOS-compatible order metabox (download/regenerate)
templates/invoice-pdf-template.php       HTML invoice layout used by Dompdf
languages/milans-invoices-for-woo.pot         Translation template (text domain: milans-invoices-for-woo)
```

## Build notes

**Why the manual `VERSION` file step exists.** `Dompdf\Options::__construct()` unconditionally reads a
`VERSION` file at its own package root with no existence check:

```php
$versionFile = realpath(__DIR__ . '/../VERSION');
if (($version = file_get_contents($versionFile)) !== false) { ... }
```

but the Composer/Packagist distribution of `dompdf/dompdf` doesn't actually ship that file. `realpath()` on
the missing path returns `false`, which casts to an empty string, and PHP 8.1+ throws `Uncaught ValueError:
Path cannot be empty` out of `file_get_contents('')` — inside Dompdf's own constructor, before this plugin
(or any calling code) gets a chance to do anything. This is a real dompdf packaging quirk, confirmed present
in other, unrelated WooCommerce PDF plugins bundling a plain, unmodified Dompdf — nothing specific to this
plugin's own code.

**Why there's no `bin/` build script doing this automatically.** An earlier version of this plugin shipped
a small PHP script that created the missing file automatically after `composer install`. WordPress.org's
Plugin Check tool (correctly) flags that as a `PluginDirectoryWrite` violation: plugin folders are wiped on
every update, so code that writes into its own plugin directory is against WP.org guidelines even if, as
here, it would only ever actually run during local development via Composer — Plugin Check has no way to
know that distinction from static analysis of the shipped files, and the underlying principle (don't ship
files that CAN write into the plugin directory) is worth following anyway. So this is now a one-time manual
step (see "Installation" above) that a developer runs once per release, on their own machine, before the
`vendor/` folder ever gets packaged or committed — the shipped plugin itself never writes to its own
directory at runtime. If that file is ever missing on a deployed site regardless, `render_pdf_bytes()`
catches the resulting error and returns a clear, actionable `WP_Error` instead of crashing.

**Why Dompdf isn't namespace-scoped.** Dompdf is bundled here as-is, without namespace-prefixing. An earlier
version of this plugin tried scoping it under a private namespace (via a tool called Strauss) so it could
never collide with another plugin bundling a different Dompdf version — but dompdf's own source code picks
several of its internal classes by building class names as plain strings at runtime (e.g.
`$class = "Dompdf\\Adapter\\PDFLib";` in `CanvasFactory.php`, and the same pattern in php-font-lib's
`Font.php`) rather than through static references a scoping tool can safely rewrite. That makes complete,
reliable scoping impractical to maintain for a single-developer plugin, and matches what other popular
WooCommerce PDF invoice plugins do — bundle Dompdf directly and accept the (in practice fairly rare) risk of
a version mismatch with another actively-bundling plugin.

## WordPress.org submission notes

If/when this plugin is submitted to the WordPress.org repository, commit `vendor/` into the SVN `trunk/`
(after running `composer install --no-dev --optimize-autoloader`) rather than relying on Composer running at
install time — WP.org doesn't run build steps.

## Regenerating the .pot file

Once WP-CLI is available in your environment you can regenerate an up-to-date template with:

```bash
wp i18n make-pot . languages/milans-invoices-for-woo.pot --domain=milans-invoices-for-woo
```
