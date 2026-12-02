<?php
/**
 * Handles the WooCommerce > Milan's Invoices settings screen.
 *
 * @package Milan_Invoices_Woo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Milan_Invoices_Settings
 */
class Milan_Invoices_Settings {

	const OPTION_KEY     = 'milan_inv_settings';
	const NONCE_ACTION   = 'milan_inv_save_settings';
	const NONCE_FIELD    = 'milan_inv_settings_nonce';
	const PREVIEW_ACTION = 'milan_inv_preview';

	/**
	 * Unsaved form values used only while rendering the settings-page preview.
	 *
	 * @var array|null
	 */
	private static $preview_override = null;

	/**
	 * The admin page hook suffix returned by add_submenu_page(), used to only
	 * enqueue our JS on this specific settings screen.
	 *
	 * @var string
	 */
	private $page_hook_suffix = '';

    	/**
	 * Whether settings were saved in this request (used to show an inline
	 * notice on our own settings page instead of via admin_notices).
	 *
	 * @var bool
	 */
	private $saved = false;

	/**
	 * Constructor - wire up hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'maybe_save_settings' ) );
		add_action( 'admin_post_' . self::PREVIEW_ACTION, array( $this, 'handle_preview' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
	}

	/**
	 * Register the submenu under WooCommerce.
	 */
	public function register_menu() {
		$this->page_hook_suffix = add_submenu_page(
			'woocommerce',
			__( "Milan's Invoices", 'milans-invoices-for-woo' ),
			__( "Milan's Invoices", 'milans-invoices-for-woo' ),
			'manage_woocommerce',
			'milan-invoices-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue the preview-refresh script, only on our own settings screen.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function maybe_enqueue_assets( $hook ) {

		if ( $hook !== $this->page_hook_suffix ) {
			return;
		}

		wp_enqueue_script(
			'milan-inv-settings-preview',
			MILAN_INV_URL . 'assets/js/settings-preview.js',
			array(),
			MILAN_INV_VERSION,
			true
		);
	}

	/**
	 * Return default option values.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'company_name'    => get_bloginfo( 'name' ),
			'company_address' => '',
			'tax_id'          => '',
			'bank_account'    => '',
			'header_content'  => '',
			'footer_content'  => __( 'Thank you for your business!', 'milans-invoices-for-woo' ),
			'delete_data'     => 0,
		);
	}

	/**
	 * Get saved settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = wp_parse_args( $saved, self::get_defaults() );

		if ( null !== self::$preview_override ) {
			$settings = array_merge( $settings, self::$preview_override );
		}

		return $settings;
	}

	/**
	 * Sanitize raw (already unslashed) settings input.
	 *
	 * @param array $data Raw input, e.g. wp_unslash( $_POST ).
	 * @return array
	 */
	public static function sanitize_settings( $data ) {
		return array(
			'company_name'    => isset( $data['company_name'] ) ? sanitize_text_field( $data['company_name'] ) : '',
			'company_address' => isset( $data['company_address'] ) ? sanitize_textarea_field( $data['company_address'] ) : '',
			'tax_id'          => isset( $data['tax_id'] ) ? sanitize_text_field( $data['tax_id'] ) : '',
			'bank_account'    => isset( $data['bank_account'] ) ? sanitize_textarea_field( $data['bank_account'] ) : '',
			'header_content'  => isset( $data['header_content'] ) ? wp_kses_post( $data['header_content'] ) : '',
			'footer_content'  => isset( $data['footer_content'] ) ? wp_kses_post( $data['footer_content'] ) : '',
			'delete_data'     => empty( $data['delete_data'] ) ? 0 : 1,
		);
	}

	/**
	 * Persist settings from the form submission.
	 */
	public function maybe_save_settings() {

		if ( ! isset( $_POST['milan_inv_save'] ) ) {
			return;
		}

		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Security check failed. Please try again.', 'milans-invoices-for-woo' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'milans-invoices-for-woo' ) );
		}

		$settings = self::sanitize_settings( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field inside sanitize_settings().

				update_option( self::OPTION_KEY, $settings );

		$this->saved = true;
	}

	/**
	 * Find the best available order to use for the settings-page preview:
	 * the most recently created order in the store, of any status.
	 *
	 * @return WC_Order|null
	 */
	private function get_preview_order() {

		$orders = wc_get_orders(
			array(
				'limit'   => 1,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'objects',
			)
		);

		return ! empty( $orders ) ? $orders[0] : null;
	}

	/**
	 * Render the invoice template with the most recent real order and stream
	 * it inline to the browser — used by the "Preview Invoice" iframe on the
	 * settings screen. Nothing is written to disk or to order meta; this is
	 * a throwaway render purely for visual feedback while editing settings.
	 */
	public function handle_preview() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'milans-invoices-for-woo' ), '', array( 'response' => 403 ) );
		}

		$is_post = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];

		if ( $is_post ) {
			$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		} else {
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		}

		if ( ! wp_verify_nonce( $nonce, self::PREVIEW_ACTION ) ) {
			wp_die( esc_html__( 'Security check failed.', 'milans-invoices-for-woo' ), '', array( 'response' => 403 ) );
		}

		// POST = live preview of the current, possibly unsaved, form values.
		// GET (initial iframe load) = preview of the saved settings.
		if ( $is_post ) {
			self::$preview_override = self::sanitize_settings( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		$order = $this->get_preview_order();

		if ( ! $order ) {
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			echo '<html><body style="font-family:sans-serif;padding:40px;color:#555;">' .
				esc_html__( 'No orders exist yet — create at least one order to preview the invoice template.', 'milans-invoices-for-woo' ) .
				'</body></html>';
			exit;
		}

		$pdf_bytes = Milan_Invoices_PDF::render_pdf_bytes( $order );

		if ( is_wp_error( $pdf_bytes ) ) {
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			echo '<html><body style="font-family:sans-serif;padding:40px;color:#a94442;">' .
				esc_html__( 'Preview failed:', 'milans-invoices-for-woo' ) . ' ' .
				esc_html( $pdf_bytes->get_error_message() ) .
				'</body></html>';
			exit;
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="preview.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf_bytes ) );
		echo $pdf_bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw binary PDF data, not HTML.
		exit;
	}

	/**
	 * Build the nonce-protected preview URL used by the settings-page iframe.
	 *
	 * @return string
	 */
	private function get_preview_url() {

		$url = add_query_arg(
			array(
				'action' => self::PREVIEW_ACTION,
				't'      => time(), // Cache-bust so the iframe always re-fetches after a save.
			),
			admin_url( 'admin-post.php' )
		);

		return wp_nonce_url( $url, self::PREVIEW_ACTION, '_wpnonce' );
	}

	/**
	 * Render the settings screen markup.
	 */
	public function render_settings_page() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'milans-invoices-for-woo' ) );
		}

		$settings = self::get_settings();
		?>
		<div class="wrap milan-inv-settings">
			<h1><?php esc_html_e( "Milan's Invoices — Settings", 'milans-invoices-for-woo' ); ?></h1>

			<?php if ( $this->saved ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Invoice settings saved.', 'milans-invoices-for-woo' ); ?></p></div>
			<?php endif; ?>

			<p>

			<div style="display: flex; gap: 24px; align-items: flex-start;">
				<div style="flex: 1 1 60%; min-width: 0;">

			<form method="post" action="">
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>

				<h2><?php esc_html_e( 'Seller Information', 'milans-invoices-for-woo' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="company_name"><?php esc_html_e( 'Company Name', 'milans-invoices-for-woo' ); ?></label>
						</th>
						<td>
							<input type="text" id="company_name" name="company_name" class="regular-text"
								value="<?php echo esc_attr( $settings['company_name'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="company_address"><?php esc_html_e( 'Company Address', 'milans-invoices-for-woo' ); ?></label>
						</th>
						<td>
							<textarea id="company_address" name="company_address" class="large-text" rows="3"><?php
								echo esc_textarea( $settings['company_address'] );
							?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="tax_id"><?php esc_html_e( 'Tax / VAT ID', 'milans-invoices-for-woo' ); ?></label>
						</th>
						<td>
							<input type="text" id="tax_id" name="tax_id" class="regular-text"
								value="<?php echo esc_attr( $settings['tax_id'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="bank_account"><?php esc_html_e( 'Bank Account Details', 'milans-invoices-for-woo' ); ?></label>
						</th>
						<td>
							<textarea id="bank_account" name="bank_account" class="large-text" rows="3"><?php
								echo esc_textarea( $settings['bank_account'] );
							?></textarea>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Invoice Header', 'milans-invoices-for-woo' ); ?></h2>
				<?php
				wp_editor(
					$settings['header_content'],
					'header_content',
					array(
						'textarea_name' => 'header_content',
						'media_buttons' => true,
						'textarea_rows' => 8,
						'teeny'         => false,
					)
				);
				?>

				<h2><?php esc_html_e( 'Invoice Footer', 'milans-invoices-for-woo' ); ?></h2>
				<?php
				wp_editor(
					$settings['footer_content'],
					'footer_content',
					array(
						'textarea_name' => 'footer_content',
						'media_buttons' => true,
						'textarea_rows' => 8,
						'teeny'         => false,
					)
				);
				?>

				<h2><?php esc_html_e( 'Data', 'milans-invoices-for-woo' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'milans-invoices-for-woo' ); ?></th>
						<td>
							<label for="delete_data">
								<input type="checkbox" id="delete_data" name="delete_data" value="1" <?php checked( ! empty( $settings['delete_data'] ) ); ?> />
								<?php esc_html_e( 'Delete all plugin data (settings, invoice PDFs and invoice order meta) when the plugin is deleted', 'milans-invoices-for-woo' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Leave unchecked to keep your invoices: some jurisdictions require invoices to be retained.', 'milans-invoices-for-woo' ); ?></p>
						</td>
					</tr>
				</table>

				<p class="submit">
					<button type="submit" name="milan_inv_save" class="button button-primary">
						<?php esc_html_e( 'Save Settings', 'milans-invoices-for-woo' ); ?>
					</button>
				</p>
			</form>

				</div>

				<div style="flex: 1 1 40%; min-width: 360px; position: sticky; top: 32px;">
					<h2 style="margin-top: 0;"><?php esc_html_e( 'Invoice Preview', 'milans-invoices-for-woo' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Rendered from your most recent order. Click Refresh Preview to see your current form values before saving.', 'milans-invoices-for-woo' ); ?>
					</p>
					<p>
						<button type="button" id="milan-inv-refresh-preview" class="button">
							<?php esc_html_e( 'Refresh Preview', 'milans-invoices-for-woo' ); ?>
						</button>
					</p>
					<iframe
						id="milan-inv-preview-frame"
						name="milan-inv-preview-frame"
						src="<?php echo esc_url( $this->get_preview_url() ); ?>"
						style="width: 100%; height: 780px; border: 1px solid #dcdcde; background: #fff;"
					></iframe>

					<form id="milan-inv-preview-form" method="post" target="milan-inv-preview-frame"
						action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:none;">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::PREVIEW_ACTION ); ?>" />
						<?php wp_nonce_field( self::PREVIEW_ACTION, '_wpnonce', false ); ?>
						<input type="hidden" name="company_name" value="" />
						<textarea name="company_address"></textarea>
						<input type="hidden" name="tax_id" value="" />
						<textarea name="bank_account"></textarea>
						<textarea name="header_content"></textarea>
						<textarea name="footer_content"></textarea>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Replace supported placeholders with live order data.
	 *
	 * @param string   $content Raw content containing placeholders.
	 * @param WC_Order $order   Order object.
	 * @return string
	 */
	public static function replace_placeholders( $content, $order ) {

		if ( ! $order instanceof WC_Order ) {
			return $content;
		}

		$replacements = array(
			'{order_number}'  => $order->get_order_number(),
			'{order_date}'    => wc_format_datetime( $order->get_date_created() ),
			'{customer_name}' => trim( $order->get_formatted_billing_full_name() ),
			'{total_amount}'  => wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ),
		);

		return str_replace( array_keys( $replacements ), array_values( $replacements ), $content );
	}
}