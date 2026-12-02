<?php
/**
 * Adds the invoice metabox to the single order admin screen (HPOS + legacy compatible).
 *
 * @package Milan_Invoices_Woo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Milan_Invoices_Admin_Order
 */
class Milan_Invoices_Admin_Order {

	const REGENERATE_ACTION = 'milan_inv_regenerate';
	const NONCE_ACTION      = 'milan_inv_regenerate_nonce';
	const ERROR_TRANSIENT   = 'milan_inv_error_';

	/**
	 * Constructor - wire up hooks.
	 */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'admin_post_' . self::REGENERATE_ACTION, array( $this, 'handle_regenerate' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'maybe_show_regenerate_notice' ) );
	}

	/**
	 * Whether the current admin screen is the order edit screen.
	 *
	 * @return bool
	 */
	private function is_order_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && $this->get_order_screen_id() === $screen->id;
	}

	/**
	 * Surface the result of a "Regenerate Invoice" action on the order edit
	 * screen only, instead of on every admin page.
	 */
	public function maybe_show_regenerate_notice() {

		if ( ! $this->is_order_screen() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag set by our own redirect in handle_regenerate(), which verified the nonce first; nothing is changed based on it.
		if ( isset( $_GET['milan_inv_regenerated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' .
				esc_html__( 'Invoice regenerated successfully.', 'milans-invoices-for-woo' ) .
				'</p></div>';
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only; the message itself comes from a per-user transient, never from the URL.
		if ( isset( $_GET['milan_inv_error'] ) ) {
			$key     = self::ERROR_TRANSIENT . get_current_user_id();
			$message = get_transient( $key );
			delete_transient( $key );
			echo '<div class="notice notice-error is-dismissible"><p>' .
				esc_html__( 'PDF generation failed.', 'milans-invoices-for-woo' ) . ' ' .
				esc_html( is_string( $message ) ? $message : '' ) .
				'</p></div>';
		}
	}

	/**
	 * Determine the correct screen ID(s) for the order edit page, HPOS or legacy.
	 *
	 * @return string
	 */
	private function get_order_screen_id() {

		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) &&
			\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return wc_get_page_screen_id( 'shop-order' );
		}

		return 'shop_order';
	}

	/**
	 * Register the metabox on the order edit screen.
	 */
	public function register_metabox() {

		add_meta_box(
			'milan-invoice-metabox',
			__( "Milan's Invoice", 'milans-invoices-for-woo' ),
			array( $this, 'render_metabox' ),
			$this->get_order_screen_id(),
			'side',
			'default'
		);
	}

	/**
	 * Enqueue the small confirm-dialog script on the order edit screen.
	 */
	public function maybe_enqueue_assets() {

		if ( ! $this->is_order_screen() ) {
			return;
		}

		wp_enqueue_script(
			'milan-inv-admin-order',
			MILAN_INV_URL . 'assets/js/admin-order.js',
			array(),
			MILAN_INV_VERSION,
			true
		);
	}

	/**
	 * Render metabox contents.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post object (legacy) or Order object (HPOS).
	 */
	public function render_metabox( $post_or_order ) {

		$order = ( $post_or_order instanceof WC_Order ) ? $post_or_order : wc_get_order( $post_or_order->ID );

		if ( ! $order ) {
			esc_html_e( 'Unable to load order.', 'milans-invoices-for-woo' );
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			esc_html_e( 'You do not have permission to manage invoices.', 'milans-invoices-for-woo' );
			return;
		}

		$exists          = Milan_Invoices_PDF::invoice_exists( $order );
		$invoice_number  = $order->get_meta( Milan_Invoices_PDF::META_NUMBER, true );
		$generated_at    = $order->get_meta( Milan_Invoices_PDF::META_GENERATED, true );

		$trigger         = new Milan_Invoices_Trigger();
		$download_url    = $exists ? $trigger->get_download_url( $order ) : '';
		$regenerate_url  = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::REGENERATE_ACTION,
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE_ACTION . '_' . $order->get_id(),
			'_wpnonce'
		);
		?>
		<div class="milan-invoice-metabox">
			<p>
				<strong><?php esc_html_e( 'Status:', 'milans-invoices-for-woo' ); ?></strong>
				<?php if ( $exists ) : ?>
					<span style="color:#2a7d2a;">&#10003; <?php esc_html_e( 'Generated', 'milans-invoices-for-woo' ); ?></span>
				<?php else : ?>
					<span style="color:#a94442;">&#10007; <?php esc_html_e( 'Not generated', 'milans-invoices-for-woo' ); ?></span>
				<?php endif; ?>
			</p>

			<?php if ( $exists ) : ?>
				<p>
					<strong><?php esc_html_e( 'Invoice Number:', 'milans-invoices-for-woo' ); ?></strong>
					<?php echo esc_html( $invoice_number ); ?>
				</p>
				<?php if ( $generated_at ) : ?>
					<p>
						<strong><?php esc_html_e( 'Generated On:', 'milans-invoices-for-woo' ); ?></strong>
						<?php echo esc_html( $generated_at ); ?>
					</p>
				<?php endif; ?>
				<p>
					<a href="<?php echo esc_url( $download_url ); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Download PDF', 'milans-invoices-for-woo' ); ?>
					</a>
				</p>
			<?php else : ?>
				<p><?php esc_html_e( 'No invoice has been generated for this order yet.', 'milans-invoices-for-woo' ); ?></p>
			<?php endif; ?>

			<p>
				<a href="<?php echo esc_url( $regenerate_url ); ?>" class="button milan-inv-regenerate"
					data-confirm="<?php echo esc_attr__( 'This will overwrite the existing invoice PDF. Continue?', 'milans-invoices-for-woo' ); ?>">
					<?php esc_html_e( 'Regenerate Invoice', 'milans-invoices-for-woo' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Handle the "Regenerate Invoice" admin action.
	 */
	public function handle_regenerate() {

		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! $order_id || ! wp_verify_nonce( $nonce, self::NONCE_ACTION . '_' . $order_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'milans-invoices-for-woo' ), '', array( 'response' => 403 ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'milans-invoices-for-woo' ), '', array( 'response' => 403 ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'milans-invoices-for-woo' ), '', array( 'response' => 404 ) );
		}

		$result = Milan_Invoices_PDF::generate_invoice( $order, true );

		$redirect = $order->get_edit_order_url();

		if ( is_wp_error( $result ) ) {
			set_transient( self::ERROR_TRANSIENT . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
			$redirect = add_query_arg( 'milan_inv_error', '1', $redirect );
		} else {
			$redirect = add_query_arg( 'milan_inv_regenerated', '1', $redirect );
		}

		wp_safe_redirect( $redirect );
		exit;
	}
}
