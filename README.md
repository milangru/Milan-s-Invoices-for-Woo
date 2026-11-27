# Milan's Invoices for Woo

Automatically generates, attaches, and manages branded PDF invoices for WooCommerce orders.

## Installation

This repository already includes a fully built `vendor/` folder — Dompdf and its dependencies are ready to
go, nothing needs to be installed or compiled.

1. Copy this folder into `wp-content/plugins/milans-invoices-for-woo/`.
2. Activate the plugin in **Plugins > Installed Plugins**. Activation automatically creates
   `wp-content/uploads/milan-invoices/` with a hardening `.htaccess` (`Deny from all` / `Options -Indexes`)
   and an empty `index.php`, so files in that folder can never be listed or accessed directly by URL —
   all downloads go through the nonce- and capability-protected `admin-post.php` handler.
3. Go to **WooCommerce > Milan's Invoices** and fill in:
    - Company Name, Company Address, Tax/VAT ID, Bank Account details.
    - Invoice Header / Footer (WYSIWYG). Supported placeholders:
      `{order_number}`, `{order_date}`, `{customer_name}`, `{total_amount}`.

If you ever need to rebuild `vendor/` yourself (e.g. after upgrading Dompdf), see "Build notes" below —
that section is developer/maintainer reference, not something you need for normal use of this repo.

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
  path used for real invoices — so what you see is exactly what customers will get. Click "Refresh
  Preview" and the panel reflects whatever is currently in the form, **including unsaved changes**
  (the visual editor content is synced first). The current form values are POSTed to the nonce- and
  capability-protected `admin-post.php` preview handler, applied as a temporary in-memory override of the
  saved settings for that single request, and discarded afterwards — nothing is written to the database or
  to disk until you click "Save Settings".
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
assets/js/settings-preview.js            Refresh Preview: syncs form values (incl. TinyMCE) and POSTs them to the preview iframe
```

## Build notes

_The following is maintainer/developer reference — for rebuilding `vendor/` after a future Dompdf upgrade,
or for understanding why the code and `vendor/` folder look the way they do. Not needed for normal use._

**Why a `VERSION` file check matters.** `Dompdf\Options::__construct()` unconditionally reads a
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
step that a developer runs once per release, on their own machine, before the
`vendor/` folder ever gets packaged or committed — the shipped plugin itself never writes to its own
directory at runtime. If that file is ever missing on a deployed site regardless, `render_pdf_bytes()`
catches the resulting error and returns a clear, actionable `WP_Error` instead of crashing.

The `vendor/` folder committed to this repo already has a correct `VERSION` file matching the currently
installed Dompdf version (`v3.1.6`), so nothing needs doing right now. If you upgrade Dompdf later, rebuild
`vendor/` from scratch (see "Rebuild vendor/ from scratch" below), then re-check whether a `VERSION` file is
still needed for the new version — never hardcode a version string, since it'll silently go stale and get
flagged as an "out of date library" by WordPress.org's Plugin Check the next time you upgrade:

```bash
composer show dompdf/dompdf   # confirm the exact installed version first
echo "<version from above>" > vendor/dompdf/dompdf/VERSION   # only if generating a PDF throws
                                                                # "Uncaught ValueError: Path cannot be empty"
```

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

This repo's `vendor/` is already the clean, submission-ready build (verified: no Strauss/dev-toolchain
leftovers, correct Dompdf `v3.1.6`, no inline `<script>` tags — see "Rebuild vendor/ from scratch" below
only if that ever changes). If/when submitting to the WordPress.org repository, commit `vendor/` as-is into
the SVN `trunk/` — WP.org doesn't run build steps, so it needs to already be built.

**Rebuild `vendor/` from scratch if it's ever built again from an older `composer.json`.** An earlier,
abandoned version of this plugin's `composer.json` required `brianhenryie/strauss` for namespace-scoping. A
plain `composer install` under that old `composer.json` would pull in that whole dev toolchain (Strauss
itself, `composer/composer`, `symfony/console`, `seld/jsonlint`, `justinrainbow/json-schema`,
`nikic/php-parser`, PHPUnit test folders inside other packages, etc.) — none of which belongs in a
WordPress.org submission, and Plugin Check will flag every one of them ("Not permitted files" /
"Included Unneeded Folders"). The current `composer.json` has no `require-dev` entries at all, so if you
ever need to rebuild:

```bash
rm -rf vendor composer.lock
composer install --no-dev --optimize-autoloader
```

A `.distignore` file is included as a second line of defense for `wp dist-archive`, but doesn't help if
you're zipping the folder manually or committing directly to SVN — always rebuild `vendor/` fresh rather
than reusing an old one, and never merge a new zip's files over an old, un-deleted plugin folder.

**Plugin header requirements.** `Author URI` must resolve (200, not 404) — point it at somewhere that
actually exists, e.g. a GitHub profile, not an unpublished GitHub Pages site. Since this plugin's slug
matches a WooCommerce-adjacent naming pattern, WP.org's automated check also expects a
`Requires Plugins: woocommerce` header (in addition to the existing informal `WC requires at least`
header, which isn't the same thing and doesn't replace it).

## Regenerating the .pot file

Once WP-CLI is available in your environment you can regenerate an up-to-date template with:

```bash
wp i18n make-pot . languages/milans-invoices-for-woo.pot --domain=milans-invoices-for-woo
```
