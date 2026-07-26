<?php
/**
 * Handles order-status triggers, email attachment, and customer downloads.
 *
 * @package Milan_Invoices_Woo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Milan_Invoices_Trigger
 */
class Milan_Invoices_Trigger {

	const DOWNLOAD_ACTION = 'milan_inv_download';
	const NONCE_ACTION    = 'milan_inv_download_nonce';

	/**
	 * Constructor - wire up hooks.
	 */
	public function __construct() {
		add_action( 'woocommerce_order_status_processing', array( $this, 'maybe_generate_invoice' ), 10, 1 );
		add_filter( 'woocommerce_email_attachments', array( $this, 'attach_invoice_to_email' ), 10, 3 );

		add_action( 'woocommerce_my_account_my_orders_actions', array( $this, 'add_my_account_download_button' ), 10, 2 );

		add_action( 'admin_post_' . self::DOWNLOAD_ACTION, array( $this, 'handle_download' ) );
		add_action( 'admin_post_nopriv_' . self::DOWNLOAD_ACTION, array( $this, 'handle_unauthenticated' ) );
	}

	/**
	 * Generate the invoice when an order moves into "processing", once only.
	 *
	 * @param int $order_id Order ID.
	 */
	public function maybe_generate_invoice( $order_id ) {

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Prevent duplication: only generate if not already generated.
		if ( $order->get_meta( Milan_Invoices_PDF::META_GENERATED, true ) ) {
			return;
		}

		$result = Milan_Invoices_PDF::generate_invoice( $order, false );

		if ( is_wp_error( $result ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate diagnostic logging; this hook has no UI to surface the failure otherwise.
			error_log( sprintf( "Milan's Invoices for Woo: automatic invoice generation failed for order #%d on processing — %s", $order_id, $result->get_error_message() ) );
		}
	}

	/**
	 * Email IDs that should get the invoice PDF attached.
	 *
	 * - customer_processing_order: sent automatically when an order moves to
	 *   Processing.
	 * - customer_invoice: WooCommerce's built-in "Email invoice / order
	 *   details to customer" order action — the one triggered manually from
	 *   the order screen's "Order actions" dropdown.
	 * - customer_completed_order: sent automatically when an order is marked
	 *   Completed.
	 *
	 * @var string[]
	 */
	const INVOICE_EMAIL_IDS = array(
		'customer_processing_order',
		'customer_invoice',
		'customer_completed_order',
	);

	/**
	 * Attach the generated PDF invoice to relevant customer-facing order emails.
	 *
	 * @param array         $attachments Existing attachments.
	 * @param string        $email_id    Email identifier.
	 * @param WC_Order|mixed $order      Order object (or other object for non-order emails).
	 * @return array
	 */
	public function attach_invoice_to_email( $attachments, $email_id, $order ) {

		if ( ! in_array( $email_id, self::INVOICE_EMAIL_IDS, true ) ) {
			return $attachments;
		}

		if ( ! $order instanceof WC_Order ) {
			return $attachments;
		}

		// Ensure invoice exists (generate on the fly if the hook order differs).
		if ( ! Milan_Invoices_PDF::invoice_exists( $order ) ) {
			Milan_Invoices_PDF::generate_invoice( $order, false );
		}

		$path = $order->get_meta( Milan_Invoices_PDF::META_PATH, true );

		if ( $path && file_exists( $path ) ) {
			$attachments[] = $path;
		}

		return $attachments;
	}

	/**
	 * Add a "Download PDF Invoice" button to My Account > Orders list.
	 *
	 * @param array    $actions Existing actions.
	 * @param WC_Order $order   Order object.
	 * @return array
	 */
	public function add_my_account_download_button( $actions, $order ) {

		if ( ! $order instanceof WC_Order ) {
			return $actions;
		}

		if ( ! $order->has_status( array( 'processing', 'completed' ) ) ) {
			return $actions;
		}

		if ( ! Milan_Invoices_PDF::invoice_exists( $order ) ) {
			return $actions;
		}

		$actions['milan_invoice_download'] = array(
			'url'  => $this->get_download_url( $order ),
			'name' => __( 'Download PDF Invoice', 'milans-invoices-for-woo' ),
		);

		return $actions;
	}

	/**
	 * Build a secure, nonce-protected download URL for a given order.
	 *
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	public function get_download_url( $order ) {

		$url = add_query_arg(
			array(
				'action'   => self::DOWNLOAD_ACTION,
				'order_id' => $order->get_id(),
			),
			admin_url( 'admin-post.php' )
		);

		return wp_nonce_url( $url, self::NONCE_ACTION . '_' . $order->get_id(), '_wpnonce' );
	}

	/**
	 * Handle unauthenticated download attempts.
	 */
	public function handle_unauthenticated() {
		wp_die(
			esc_html__( 'You must be logged in to download this invoice.', 'milans-invoices-for-woo' ),
			esc_html__( 'Access denied', 'milans-invoices-for-woo' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * Securely stream the invoice PDF to admins or the order's own customer.
	 */
	public function handle_download() {

		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! $order_id || ! wp_verify_nonce( $nonce, self::NONCE_ACTION . '_' . $order_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'milans-invoices-for-woo' ), '', array( 'response' => 403 ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Invoice not found.', 'milans-invoices-for-woo' ), '', array( 'response' => 404 ) );
		}

		// Strict capability check: current user must be an admin OR the order's own customer.
		$current_user_id = get_current_user_id();
		$is_owner        = $current_user_id && $order->get_customer_id() === $current_user_id;
		$is_admin        = current_user_can( 'manage_woocommerce' );

		if ( ! $is_owner && ! $is_admin ) {
			wp_die( esc_html__( 'You do not have permission to access this invoice.', 'milans-invoices-for-woo' ), '', array( 'response' => 403 ) );
		}

		if ( ! Milan_Invoices_PDF::invoice_exists( $order ) ) {
			$generated = Milan_Invoices_PDF::generate_invoice( $order, false );
			if ( is_wp_error( $generated ) ) {
				wp_die( esc_html( $generated->get_error_message() ), '', array( 'response' => 500 ) );
			}
		}

		$filepath = $order->get_meta( Milan_Invoices_PDF::META_PATH, true );

		// Validate the resolved path stays within the secure invoices directory.
		$real_base = realpath( Milan_Invoices_PDF::get_upload_dir() );
		$real_file = realpath( $filepath );

		if ( ! $real_file || ! $real_base || 0 !== strpos( $real_file, $real_base ) || ! file_exists( $real_file ) ) {
			wp_die( esc_html__( 'Invoice file could not be located.', 'milans-invoices-for-woo' ), '', array( 'response' => 404 ) );
		}

		$filename = Milan_Invoices_PDF::get_invoice_number( $order ) . '.pdf';

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . filesize( $real_file ) );

		readfile( $real_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a locally-generated PDF for direct download; WP_Filesystem has no equivalent chunked-output method.
		exit;
	}
}
