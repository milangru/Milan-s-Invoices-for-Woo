# Milan's Invoices for Woo

Automatically generates, attaches, and manages branded PDF invoices for WooCommerce orders.

## Installation

This repository already includes a fully built `vendor/` folder: Dompdf and its dependencies are ready to go, nothing needs to be installed or compiled.

1. Copy this folder into `wp-content/plugins/milans-invoices-for-woo/`.
2. Activate the plugin in **Plugins > Installed Plugins**. Activation automatically creates `wp-content/uploads/milans-invoices-for-woo/` with a hardening `.htaccess` (`Deny from all` / `Options -Indexes`) and an empty `index.php`. All downloads go through the nonce- and capability-protected `admin-post.php` handler. The folder is protected from direct access on Apache; **on nginx you must add one rule**, see [Security](#security).
3. Go to **WooCommerce > Milan's Invoices** and fill in:
   - Company Name, Company Address, Tax/VAT ID, Bank Account details.
   - Invoice Header / Footer (WYSIWYG). Supported placeholders: `{order_number}`, `{order_date}`, `{customer_name}`, `{total_amount}`.

If you ever need to rebuild `vendor/` yourself (e.g. after upgrading Dompdf), see [Build notes](#build-notes) below. That section is developer/maintainer reference, not something you need for normal use of this repo.

## How it works

- When an order transitions to **Processing**, the plugin checks order meta `_milan_invoice_generated`. If it's empty, a PDF is rendered via Dompdf and saved as `INV-{order_number}-{order_id}-{token}.pdf` inside the secured uploads folder, where `{token}` is a random per-order string generated once and stored in order meta (`_milan_invoice_token`). The meta flag prevents duplicate generation on later status changes, and the stored token means regenerating an invoice overwrites the same file instead of creating a new one.
- The generated PDF is attached to the WooCommerce **"Customer Processing Order"** email (`customer_processing_order`), the built-in **"Email invoice / order details to customer"** order action (`customer_invoice`, triggered manually from the order screen's "Order actions" dropdown), and the **"Customer Completed Order"** email (`customer_completed_order`).
- **WooCommerce > Milan's Invoices** includes a live PDF preview panel next to the settings form. It renders your most recently created order through the actual invoice template and Dompdf, the same code path used for real invoices. Click "Refresh Preview" and the panel reflects whatever is currently in the form, **including unsaved changes** (the visual editor content is synced first). The current form values are POSTed to the nonce- and capability-protected `admin-post.php` preview handler, applied as a temporary in-memory override of the saved settings for that single request, and discarded afterwards. Nothing is written to the database or to disk until you click "Save Settings".
- Admins get a **Milan's Invoice** metabox on the single order screen (works with both HPOS and legacy post-based orders) showing status, invoice number, a **Download PDF** button, and a nonce-protected **Regenerate Invoice** button.
- Customers see a **Download PDF Invoice** button next to Processing/Completed orders under **My Account > Orders**. Downloads are streamed with `readfile()` only after verifying the requester is either an admin (`manage_woocommerce`) or the order's own customer, and after validating that the resolved file path stays inside the secured invoices directory.

## Security

Invoices live under `wp-content/uploads/milans-invoices-for-woo/` and are never served directly by the plugin. Every download goes through a nonce- and capability-protected `admin-post.php` handler, and each filename includes a random per-order token so it cannot be guessed.

On **Apache**, the folder's `.htaccess` (`Deny from all` / `Options -Indexes`) blocks direct HTTP access automatically.

On **nginx**, `.htaccess` is ignored, so add the equivalent rule inside your site's `server { ... }` block (e.g. `/etc/nginx/sites-available/your-site`), then reload nginx:

```nginx
location ^~ /wp-content/uploads/milans-invoices-for-woo/ {
    deny all;
}
```

This blocks HTTP access to the whole invoices folder, so a direct URL returns 403 even with the correct token. The plugin's own download handler is unaffected, because it reads the file from disk rather than over HTTP. The `^~` modifier matters: without it, a static-file rule such as `location ~* \.(pdf|jpg|css)$` can take over the request first.

On **multisite**, the folder is `/wp-content/uploads/sites/N/milans-invoices-for-woo/`, so use a regex location and place it above other regex rules:

```nginx
location ~ ^/wp-content/uploads/(sites/[0-9]+/)?milans-invoices-for-woo/ {
    deny all;
}
```

Verify with `curl -I https://your-site.example/wp-content/uploads/milans-invoices-for-woo/SOME-FILE.pdf`, which should return `403 Forbidden`.

## File structure

```text
milans-invoices-for-woo/
├── uninstall.php                           Optional data cleanup (opt-in)
├── milans-invoices-for-woo.php              Bootstrap, activation hook, HPOS compatibility declaration
├── composer.json                           Requires dompdf/dompdf
├── readme.txt                              WordPress.org-format readme (required for Plugin Check / SVN)
├── README.md                               This file
├── includes/
│   ├── class-milan-settings.php            Settings screen (seller info + wp_editor header/footer + preview)
│   ├── class-milan-pdf.php                 Dompdf rendering engine, file paths, invoice meta helpers
│   ├── class-milan-trigger.php             Status hook, email attachment, My Account button, secure download
│   └── class-milan-admin-order.php         HPOS-compatible order metabox (download/regenerate)
├── templates/
│   └── invoice-pdf-template.php            HTML invoice layout used by Dompdf
├── languages/
│   └── milans-invoices-for-woo.pot         Translation template (text domain: milans-invoices-for-woo)
├── assets/
│   └── js/
│       ├── admin-order.js                  Confirm dialog for "Regenerate Invoice"
│       └── settings-preview.js             Refresh Preview: syncs form values (incl. TinyMCE) and POSTs them to the preview iframe
└── vendor/                                 Pre-built Dompdf and dependencies
```

## Build notes

*The following is maintainer/developer reference, for rebuilding `vendor/` after a future Dompdf upgrade or for understanding why the code and `vendor/` folder look the way they do. Not needed for normal use.*

**Why a `VERSION` file check matters.** `Dompdf\Options::__construct()` unconditionally reads a `VERSION` file at its own package root with no existence check:

```php
$versionFile = realpath(__DIR__ . '/../VERSION');
if (($version = file_get_contents($versionFile)) !== false) { ... }
```

but the Composer/Packagist distribution of `dompdf/dompdf` doesn't ship that file. `realpath()` on the missing path returns `false`, which casts to an empty string, and PHP 8.1+ throws `Uncaught ValueError: Path cannot be empty` out of `file_get_contents('')`, inside Dompdf's own constructor, before this plugin gets a chance to do anything. This is a real Dompdf packaging quirk, not something specific to this plugin's code.

**Why there's no `bin/` build script doing this automatically.** WordPress.org's Plugin Check flags code that writes into the plugin's own directory (`PluginDirectoryWrite`), because plugin folders are wiped on every update. So creating the `VERSION` file is a one-time manual step a developer runs on their own machine before `vendor/` is packaged or committed. The shipped plugin never writes to its own directory at runtime. If the file is ever missing on a deployed site, `render_pdf_bytes()` catches the resulting error and returns a clear, actionable `WP_Error` instead of crashing.

The `vendor/` folder committed to this repo already has a correct `VERSION` file matching the installed Dompdf version (`v3.1.6`), so nothing needs doing right now. If you upgrade Dompdf later, rebuild `vendor/` from scratch (see below), then re-check whether a `VERSION` file is still needed. Never hardcode a version string in code, since it silently goes stale:

```bash
composer show dompdf/dompdf   # confirm the exact installed version first
echo "X.Y.Z" > vendor/dompdf/dompdf/VERSION   # replace X.Y.Z with the version shown above;
                                              # only if generating a PDF throws
                                              # "Uncaught ValueError: Path cannot be empty"
```

**Why Dompdf isn't namespace-scoped.** Dompdf is bundled as-is. An earlier version of this plugin tried scoping it under a private namespace (via Strauss) to avoid collisions with other plugins bundling a different Dompdf version, but Dompdf builds several internal class names as plain strings at runtime (e.g. `$class = "Dompdf\\Adapter\\PDFLib";` in `CanvasFactory.php`, and the same pattern in php-font-lib's `Font.php`), which a scoping tool can't safely rewrite. Complete, reliable scoping is impractical to maintain here, and bundling Dompdf directly matches what other popular WooCommerce PDF invoice plugins do.

## Rebuilding vendor/ from scratch

Always rebuild `vendor/` fresh rather than reusing an old one, and never merge a new zip's files over an old, un-deleted plugin folder. The current `composer.json` has no `require-dev` entries, so:

```bash
rm -rf vendor composer.lock
composer install --no-dev --optimize-autoloader
```

Then clean up and verify:

```bash
# files Plugin Check flags as unneeded
rm -f vendor/thecodingmachine/safe/generated/Exceptions/.gitkeep
rm -f vendor/dompdf/dompdf/phpunit.xml

# nothing hidden, no test configs, no dev leftovers
find vendor -name ".*" -not -name "." -not -name ".."
find vendor -type f \( -name "phpunit*.xml*" -o -name ".git*" \)
find vendor -type d \( -iname tests -o -iname test -o -iname docs -o -iname examples \)

# security and freshness checks
composer audit
composer outdated dompdf/dompdf
```

Expected packages in `vendor/`: `dompdf/dompdf`, `dompdf/php-font-lib`, `dompdf/php-svg-lib`, `masterminds/html5`, `sabberworm/php-css-parser`, `thecodingmachine/safe`, plus Composer's own autoloader. If you see `brianhenryie/strauss`, `composer/composer`, `symfony/console`, `nikic/php-parser` or PHPUnit folders, that's leftover from an abandoned old build; Plugin Check flags them ("Not permitted files" / "Included Unneeded Folders").

A `.distignore` file is included as a second line of defense for `wp dist-archive`, but it doesn't help if you zip the folder manually or commit directly to SVN.

After any Dompdf change, test invoice generation and the settings preview with Serbian characters (č, ć, š, ž, đ).

## WordPress.org submission notes

This repo's `vendor/` is the clean, submission-ready build. If/when submitting to the WordPress.org repository, commit `vendor/` as-is into the SVN `trunk/`, since WP.org doesn't run build steps. Run **Plugin Check** before every release.

- `Author URI` must resolve (HTTP 200), e.g. a GitHub profile.
- The plugin header needs `Requires Plugins: woocommerce` (in addition to the informal `WC requires at least`).
- `Version:` in the plugin header, the `MILAN_INV_VERSION` constant and `Stable tag` in `readme.txt` must be the same number.
- Screenshots (`screenshot-1.png` to `screenshot-4.png`) belong in the SVN `assets/` folder, not in `trunk/`.

## Regenerating the .pot file

With WP-CLI available you can regenerate an up-to-date template with:

```bash
wp i18n make-pot . languages/milans-invoices-for-woo.pot --domain=milans-invoices-for-woo
```
