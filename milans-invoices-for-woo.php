<?php
/**
 * Plugin Name:       Milan's Invoices for Woo
 * Plugin URI:        https://github.com/milangru/Milan-s-Invoices-for-Woo
 * Description:       Automatically generates, attaches, and manages branded PDF invoices for WooCommerce orders.
 * Version:           1.0.1
 * Author:            Milan Grujić
 * Author URI:        https://github.com/milangru
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       milans-invoices-for-woo
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.1
 * WC tested up to:    11.3
 *
 * @package Milan_Invoices_Woo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Core plugin constants.
 */
define( 'MILAN_INV_VERSION', '1.0.1' );
define( 'MILAN_INV_FILE', __FILE__ );
define( 'MILAN_INV_PATH', plugin_dir_path( __FILE__ ) );
define( 'MILAN_INV_URL', plugin_dir_url( __FILE__ ) );
define( 'MILAN_INV_BASENAME', plugin_basename( __FILE__ ) );
define( 'MILAN_INV_UPLOAD_DIRNAME', 'milans-invoices-for-woo' );

/**
 * Declare HPOS (High-Performance Order Storage) compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				MILAN_INV_FILE,
				true
			);
		}
	}
);

/**
 * Main plugin bootstrap class.
 */
final class Milan_Invoices_Woo {

	/**
	 * Singleton instance.
	 *
	 * @var Milan_Invoices_Woo|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Milan_Invoices_Woo
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
		register_activation_hook( MILAN_INV_FILE, array( __CLASS__, 'activate' ) );
	}

	/**
	 * Initialize the plugin after all plugins are loaded.
	 */
	public function init() {

		if ( ! $this->is_woocommerce_active() ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		// Note: no load_plugin_textdomain() call here — WordPress.org
		// automatically loads translations for hosted plugins using the
		// plugin slug since WP 4.6, so calling it manually is discouraged.

		$this->load_dependencies();

		// Boot modules.
		new Milan_Invoices_Settings();
		new Milan_Invoices_PDF();
		new Milan_Invoices_Trigger();
		new Milan_Invoices_Admin_Order();
	}

	/**
	 * Check WooCommerce is active.
	 *
	 * @return bool
	 */
	private function is_woocommerce_active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Admin notice when WooCommerce is missing.
	 */
	public function woocommerce_missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( "Milan's Invoices for Woo requires WooCommerce to be installed and active.", 'milans-invoices-for-woo' );
		echo '</p></div>';
	}

	/**
	 * Load required class files and Composer autoloader.
	 */
	private function load_dependencies() {

		// Dompdf itself is loaded lazily by Milan_Invoices_PDF only when a PDF
		// autoloader (falling back to vendor/autoload.php in local dev).
		require_once MILAN_INV_PATH . 'includes/class-milan-settings.php';
		require_once MILAN_INV_PATH . 'includes/class-milan-pdf.php';
		require_once MILAN_INV_PATH . 'includes/class-milan-trigger.php';
		require_once MILAN_INV_PATH . 'includes/class-milan-admin-order.php';
	}

	/**
	 * Activation routine: create secure upload directory.
	 */
	public static function activate() {

		$upload_dir = wp_upload_dir();
		$target_dir = trailingslashit( $upload_dir['basedir'] ) . MILAN_INV_UPLOAD_DIRNAME;

		if ( ! file_exists( $target_dir ) ) {
			wp_mkdir_p( $target_dir );
		}

		// Block directory listing / direct indexing.
		$htaccess_path = trailingslashit( $target_dir ) . '.htaccess';
		if ( ! file_exists( $htaccess_path ) ) {
			$htaccess_content = "Options -Indexes\n" .
				"<IfModule mod_authz_core.c>\n" .
				"\tRequire all denied\n" .
				"</IfModule>\n" .
				"<IfModule !mod_authz_core.c>\n" .
				"\tDeny from all\n" .
				"</IfModule>\n";
			file_put_contents( $htaccess_path, $htaccess_content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		// Empty index.php as an additional layer of protection.
		$index_path = trailingslashit( $target_dir ) . 'index.php';
		if ( ! file_exists( $index_path ) ) {
			file_put_contents( $index_path, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}
}

Milan_Invoices_Woo::instance();
