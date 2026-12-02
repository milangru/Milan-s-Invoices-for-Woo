<?php
/**
 * Handles PDF invoice generation via Dompdf.
 *
 * @package Milan_Invoices_Woo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Milan_Invoices_PDF
 */
class Milan_Invoices_PDF {

	const META_GENERATED = '_milan_invoice_generated';
	const META_FILE      = '_milan_invoice_file';
	/**
	 * Legacy meta (absolute path) written by 1.0.0. Read only for migration.
	 */
	const META_PATH      = '_milan_invoice_path';
	const META_NUMBER    = '_milan_invoice_number';
	const META_TOKEN     = '_milan_invoice_token';
	const META_DATE      = '_milan_invoice_date';

	/**
	 * Constructor - currently no direct hooks; used as a service class.
	 */
	public function __construct() {
		// Intentionally left blank; class is used as a stateless service.
	}

	/**
	 * Get the secure base upload directory for invoices, creating it if needed.
	 *
	 * @return string Absolute filesystem path with trailing slash.
	 */
	public static function get_upload_dir() {

		$upload_dir = wp_upload_dir();
		$target_dir = trailingslashit( $upload_dir['basedir'] ) . MILAN_INV_UPLOAD_DIRNAME;

		if ( ! file_exists( $target_dir ) ) {
			wp_mkdir_p( $target_dir );
		}

		$htaccess_path = trailingslashit( $target_dir ) . '.htaccess';
		if ( ! file_exists( $htaccess_path ) ) {
			$htaccess_content = "Options -Indexes\n" .
				"<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n" .
				"<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n";
			file_put_contents( $htaccess_path, $htaccess_content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
        $index_path = trailingslashit( $target_dir ) . 'index.php';
		if ( ! file_exists( $index_path ) ) {
			file_put_contents( $index_path, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		return trailingslashit( $target_dir );
	}

	/**
	 * Load the Composer autoloader for the bundled Dompdf library.
	 *
	 * Dompdf is bundled as-is (not namespace-prefixed). An earlier version of
	 * this plugin tried scoping it under a custom namespace via Strauss to
	 * guard against another plugin bundling a different Dompdf version, but
	 * dompdf's own source code picks several of its internal classes by
	 * building class names as plain strings at runtime (e.g.
	 * `$class = "Dompdf\\Adapter\\PDFLib";` in CanvasFactory.php, and the
	 * same pattern in php-font-lib's Font.php) rather than through static
	 * references a namespace-scoping tool can rewrite. That makes safe,
	 * complete scoping impractical to maintain here, and matches what other
	 * popular WooCommerce PDF invoice plugins do — bundle Dompdf directly.
	 */
	private static function load_vendor_autoloader() {

		$composer_autoload = MILAN_INV_PATH . 'vendor/autoload.php';

		if ( file_exists( $composer_autoload ) ) {
			require_once $composer_autoload;
		}
	}

	/**
	 * Build the invoice number for an order, e.g. INV-1042.
	 *
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	public static function get_invoice_number( $order ) {
		return 'INV-' . $order->get_order_number();
	}

	/**
	 * Build the absolute filesystem path for an order's invoice PDF.
	 *
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	public static function get_invoice_filepath( $order ) {

		// Per-order random token so filenames can't be guessed. Stored once and
		// reused, so regenerating an invoice overwrites the same file.
		$token = $order->get_meta( self::META_TOKEN, true );
		if ( ! $token ) {
			$token = wp_generate_password( 20, false, false );
			$order->update_meta_data( self::META_TOKEN, $token );
			$order->save_meta_data();
		}

		$filename = sanitize_file_name( self::get_invoice_number( $order ) . '-' . $order->get_id() . '-' . $token . '.pdf' );
		return self::get_upload_dir() . $filename;
	}

	/**
	 * Resolve the invoice PDF for an order to an absolute path.
	 *
	 * Only the file name is stored in order meta, and it is always resolved
	 * against the current uploads directory, so moving the site does not
	 * break existing invoices. Invoices created by 1.0.0 (absolute path,
	 * guessable file name) are moved to the protected folder under a
	 * tokenised file name the first time they are accessed.
	 *
	 * @param WC_Order $order Order object.
	 * @return string Absolute path, or an empty string if there is no invoice file.
	 */
	public static function get_invoice_file( $order ) {

		if ( ! $order instanceof WC_Order ) {
			return '';
		}

		if ( '' === $order->get_meta( self::META_GENERATED, true ) ) {
			return '';
		}

		$file = $order->get_meta( self::META_FILE, true );
		if ( $file ) {
			$path = self::get_upload_dir() . basename( $file );
			return file_exists( $path ) ? $path : '';
		}

		return self::migrate_legacy_file( $order );
	}

	/**
	 * Move an invoice stored by 1.0.0 to the tokenised file name.
	 *
	 * @param WC_Order $order Order object.
	 * @return string New absolute path, or an empty string.
	 */
	private static function migrate_legacy_file( $order ) {

		$legacy = $order->get_meta( self::META_PATH, true );
		if ( ! $legacy || ! file_exists( $legacy ) ) {
			return '';
		}

		$uploads   = wp_upload_dir();
		$base      = realpath( $uploads['basedir'] );
		$real      = realpath( $legacy );
		if ( ! $base || ! $real || 0 !== strpos( $real, trailingslashit( $base ) ) ) {
			return '';
		}

		$target = self::get_invoice_filepath( $order );
		if ( ! copy( $real, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- one-off migration inside the uploads directory.
			return '';
		}

		$order->update_meta_data( self::META_FILE, basename( $target ) );
		$order->delete_meta_data( self::META_PATH );
		$order->save_meta_data();

		if ( realpath( $target ) !== $real ) {
			wp_delete_file( $real );
		}

		return $target;
	}

	/**
	 * Whether an invoice has already been generated for this order.
	 *
	 * @param WC_Order $order Order object.
	 * @return bool
	 */
	public static function invoice_exists( $order ) {
		return '' !== self::get_invoice_file( $order );
	}

	/**
	 * Generate (or regenerate) the PDF invoice for an order.
	 *
	 * @param WC_Order $order Order object.
	 * @param bool     $force Force regeneration even if one already exists.
	 * @return string|WP_Error Absolute file path on success, WP_Error on failure.
	 */
	public static function generate_invoice( $order, $force = false ) {

		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'milan_inv_invalid_order', __( 'Invalid order supplied.', 'milans-invoices-for-woo' ) );
		}

		if ( ! $force ) {
			$existing = self::get_invoice_file( $order );
			if ( '' !== $existing ) {
				return $existing;
			}
		}


		// Remember the original invoice date: set once, never overwritten, so
		// regenerating an invoice keeps its original issue date. Invoices made
		// before this field existed reuse their stored generation date.
		if ( ! $order->get_meta( self::META_DATE, true ) ) {
			$existing = $order->get_meta( self::META_GENERATED, true );
			$order->update_meta_data( self::META_DATE, $existing ? $existing : current_time( 'mysql' ) );
		}

		$output = self::render_pdf_bytes( $order );

		if ( is_wp_error( $output ) ) {
			return $output;
		}

		$filepath = self::get_invoice_filepath( $order );
		$written  = file_put_contents( $filepath, $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		if ( false === $written ) {
			return new WP_Error( 'milan_inv_write_failed', __( 'Could not write the PDF invoice file to disk.', 'milans-invoices-for-woo' ) );
		}

		$order->update_meta_data( self::META_GENERATED, current_time( 'mysql' ) );
		// An invoice created by 1.0.0 may still have a guessable file name: remove it.
		$legacy = $order->get_meta( self::META_PATH, true );
		if ( $legacy && file_exists( $legacy ) ) {
			$uploads = wp_upload_dir();
			$base    = realpath( $uploads['basedir'] );
			$real    = realpath( $legacy );
			if ( $base && $real && 0 === strpos( $real, trailingslashit( $base ) ) && realpath( $filepath ) !== $real ) {
				wp_delete_file( $real );
			}
		}

		$order->update_meta_data( self::META_FILE, basename( $filepath ) );
		$order->delete_meta_data( self::META_PATH );
		$order->update_meta_data( self::META_NUMBER, self::get_invoice_number( $order ) );
		$order->save();

		return $filepath;
	}

	/**
	 * Render an order to raw PDF bytes using the current invoice template and
	 * settings, without persisting anything to disk or order meta. Used both
	 * by generate_invoice() (which then writes the result to disk) and by the
	 * settings-page live preview (which streams the result directly to the
	 * browser and discards it).
	 *
	 * @param WC_Order $order Order object.
	 * @return string|WP_Error Raw PDF binary data on success, WP_Error on failure.
	 */
	public static function render_pdf_bytes( $order ) {

		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'milan_inv_invalid_order', __( 'Invalid order supplied.', 'milans-invoices-for-woo' ) );
		}

		self::load_vendor_autoloader();

		if ( ! class_exists( '\\Dompdf\\Dompdf' ) ) {
			return new WP_Error(
				'milan_inv_missing_dompdf',
				__( 'Dompdf library is missing. Run "composer install" in the plugin directory.', 'milans-invoices-for-woo' )
			);
		}

		// Dompdf\Options::__construct() unconditionally reads a VERSION file at
		// its own package root with no existence check:
		//     $versionFile = realpath(__DIR__ . '/../VERSION');
		//     if (($version = file_get_contents($versionFile)) !== false) { ... }
		// but the Composer/Packagist distribution of dompdf/dompdf doesn't
		// actually ship that file — realpath() on the missing path returns
		// false, which casts to an empty string, and PHP 8.1+ throws
		// "Uncaught ValueError: Path cannot be empty" out of
		// file_get_contents(''). This is a real dompdf packaging quirk (see
		// README.md's "Build notes" section), not something this plugin can
		// or should fix at runtime — WordPress.org plugin guidelines prohibit
		// writing into the plugin's own directory (it's wiped on every
		// update), so unlike an earlier version of this file, we don't try to
		// create the missing file here. Instead, the required build step
		// (documented in README.md) creates it once, before the plugin is
		// packaged/deployed, and the try/catch below turns the ValueError
		// into a clear, actionable WP_Error if that step was ever skipped.
		$dompdf_version_file = MILAN_INV_PATH . 'vendor/dompdf/dompdf/VERSION';
		if ( is_dir( dirname( $dompdf_version_file ) ) && ! file_exists( $dompdf_version_file ) ) {
			return new WP_Error(
				'milan_inv_missing_version_file',
				__( 'Dompdf is missing its VERSION file. Run the build step described in README.md ("Build notes") before deploying this plugin.', 'milans-invoices-for-woo' )
			);
		}

		$template_path = self::locate_template();
		if ( ! file_exists( $template_path ) ) {
			return new WP_Error( 'milan_inv_missing_template', __( 'Invoice PDF template file is missing.', 'milans-invoices-for-woo' ) );
		}

		$settings       = Milan_Invoices_Settings::get_settings();
		$invoice_number = self::get_invoice_number( $order );

		// Render the template into HTML.
		ob_start();
		include $template_path;
		$html = ob_get_clean();

		try {
			// Point Dompdf at our own writable, persistent directory for fonts
			// rather than relying on vendor/dompdf/dompdf/lib/fonts, since some
			// hosts ship read-only vendor directories and dompdf needs to write
			// its font-family cache file there.
			$font_dir = self::get_upload_dir() . 'dompdf-fonts/';
			if ( ! file_exists( $font_dir ) ) {
				wp_mkdir_p( $font_dir );
			}

			$uploads = wp_upload_dir();

			$options = new \Dompdf\Options();
			// No remote fetching: images from the uploads directory are mapped to
			// local paths below, which avoids server-side request forgery via
			// user-editable header/footer HTML.
			$options->set( 'isRemoteEnabled', false );
			$options->set( 'isHtml5ParserEnabled', true );
			$options->set( 'defaultFont', 'DejaVu Sans' );
			$options->set( 'fontDir', $font_dir );
			$options->set( 'fontCache', $font_dir );
			$options->set( 'tempDir', get_temp_dir() );
			$options->set(
				'chroot',
				array_filter(
					array(
						realpath( $uploads['basedir'] ),
						realpath( MILAN_INV_PATH . 'vendor/dompdf/dompdf' ), // dompdf's own bundled resources (default images, css reset, etc).
					)
				)
			);

			$dompdf = new \Dompdf\Dompdf( $options );
			$dompdf->setPaper( 'A4', 'portrait' );
			$dompdf->loadHtml( self::localize_upload_urls( $html ), 'UTF-8' );
			$dompdf->render();

			return $dompdf->output();
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate diagnostic logging for a caught PDF-generation failure.
			error_log( sprintf( "Milan's Invoices for Woo: PDF generation failed for order #%d — %s", $order->get_id(), $e->getMessage() ) );
			return new WP_Error( 'milan_inv_dompdf_exception', $e->getMessage() );
		}
	}

	/**
	 * Replace URLs that point into the uploads directory with local file
	 * paths, so Dompdf can load logos and product images without remote
	 * requests. URLs outside the uploads directory are left untouched (and
	 * will not load, because remote access is disabled).
	 *
	 * @param string $html Rendered invoice HTML.
	 * @return string
	 */
	private static function localize_upload_urls( $html ) {

		$uploads = wp_upload_dir();
		$basedir = realpath( $uploads['basedir'] );
		if ( ! $basedir || empty( $uploads['baseurl'] ) ) {
			return $html;
		}

		$baseurl = untrailingslashit( $uploads['baseurl'] );
		$search  = array(
			set_url_scheme( $baseurl, 'https' ),
			set_url_scheme( $baseurl, 'http' ),
			preg_replace( '#^https?:#', '', $baseurl ),
		);

		return str_replace( $search, 'file://' . untrailingslashit( $basedir ), $html );
	}

	/**
	 * Locate the invoice template file (allows theme override).
	 *
	 * @return string
	 */
	public static function locate_template() {

		$theme_override = locate_template( 'milan-invoices/invoice-pdf-template.php' );
		if ( $theme_override ) {
			return $theme_override;
		}

		return MILAN_INV_PATH . 'templates/invoice-pdf-template.php';
	}
}
