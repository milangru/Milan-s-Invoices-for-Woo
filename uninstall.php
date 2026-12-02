<?php
/**
 * Uninstall routine. Removes plugin data only if the site owner opted in
 * under WooCommerce > Milan's Invoices > Data.
 *
 * @package Milan_Invoices_Woo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$milan_inv_settings = get_option( 'milan_inv_settings', array() );

if ( empty( $milan_inv_settings['delete_data'] ) ) {
	return;
}

// 1. Invoice order meta (needs WooCommerce to be loaded; skipped otherwise).
if ( function_exists( 'wc_get_orders' ) ) {
	$milan_inv_meta_keys = array(
		'_milan_invoice_generated',
		'_milan_invoice_file',
		'_milan_invoice_path',
		'_milan_invoice_number',
		'_milan_invoice_token',
		'_milan_invoice_date',
	);

	for ( $milan_inv_pass = 0; $milan_inv_pass < 1000; $milan_inv_pass++ ) {
		$milan_inv_ids = wc_get_orders(
			array(
				'limit'      => 100,
				'return'     => 'ids',
				'type'       => 'shop_order',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one-off uninstall cleanup.
					array(
						'key'     => '_milan_invoice_token',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		if ( empty( $milan_inv_ids ) ) {
			break;
		}

		foreach ( $milan_inv_ids as $milan_inv_id ) {
			$milan_inv_order = wc_get_order( $milan_inv_id );
			if ( ! $milan_inv_order ) {
				continue;
			}
			foreach ( $milan_inv_meta_keys as $milan_inv_key ) {
				$milan_inv_order->delete_meta_data( $milan_inv_key );
			}
			$milan_inv_order->save_meta_data();
		}
	}
}

// 2. Invoice PDFs and the protected folder inside uploads.
$milan_inv_uploads = wp_upload_dir();
$milan_inv_dir     = trailingslashit( $milan_inv_uploads['basedir'] ) . 'milans-invoices-for-woo';

if ( is_dir( $milan_inv_dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		$wp_filesystem->delete( $milan_inv_dir, true );
	}
}

// 3. Settings.
delete_option( 'milan_inv_settings' );
