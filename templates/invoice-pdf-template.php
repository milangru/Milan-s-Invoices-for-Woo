<?php
/**
 * Invoice PDF template rendered by Dompdf.
 *
 * Available variables (set in Milan_Invoices_PDF::render_pdf_bytes()):
 *
 * @var WC_Order $order           The order being invoiced.
 * @var array    $settings        Seller settings (company info, header/footer content).
 * @var string   $invoice_number  Invoice number, e.g. INV-1042.
 *
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- this file is
 * always include()'d from inside Milan_Invoices_PDF::render_pdf_bytes(), so every variable below is local
 * to that method call, not a genuine WordPress global; PHPCS can't see that when scanning the file in
 * isolation.
 *
 * @package Milan_Invoices_Woo
 */

defined( 'ABSPATH' ) || exit;

if ( ! isset( $order ) || ! $order instanceof WC_Order ) {
	return;
}

$header_html = Milan_Invoices_Settings::replace_placeholders( $settings['header_content'], $order );
$footer_html = Milan_Invoices_Settings::replace_placeholders( $settings['footer_content'], $order );

$billing_address = $order->get_formatted_billing_address();
$currency_args    = array( 'currency' => $order->get_currency() );
$row_index        = 0;

$invoice_date_raw = $order->get_meta( Milan_Invoices_PDF::META_DATE, true );
$invoice_date     = $invoice_date_raw ? new WC_DateTime( $invoice_date_raw, wp_timezone() ) : new WC_DateTime();

?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_locale() ); ?>">
<head>
	<meta charset="UTF-8" />
	<title><?php echo esc_html( $invoice_number ); ?></title>
	<style>
		@page {
			margin: 36px 40px 60px 40px;
		}

		* {
			box-sizing: border-box;
		}

		body {
			font-family: "DejaVu Sans", sans-serif;
			font-size: 10.5px;
			line-height: 1.5;
			color: #2b2f36;
		}

		.accent-bar {
			height: 6px;
			background: #24475f;
			margin: -36px -40px 22px -40px;
		}

		.header-block {
			margin-bottom: 14px;
		}

		/* ---------- Top: company / invoice title ---------- */
		table.top-table {
			width: 100%;
			border-collapse: collapse;
			margin-bottom: 22px;
		}
		table.top-table td {
			vertical-align: top;
			padding: 0;
		}
		.company-name {
			font-size: 16px;
			font-weight: bold;
			color: #1a1d21;
			margin-bottom: 4px;
		}
		.company-meta {
			font-size: 9.5px;
			color: #5a6270;
			line-height: 1.6;
		}
		.invoice-heading {
			text-align: right;
		}
		.invoice-heading .invoice-label {
			font-size: 24px;
			font-weight: bold;
			letter-spacing: 1px;
			color: #24475f;
			text-transform: uppercase;
			margin-bottom: 2px;
		}
		.invoice-heading .invoice-number {
			font-size: 12px;
			color: #5a6270;
			margin-bottom: 10px;
		}
		.invoice-heading .meta-row {
			font-size: 9.5px;
			color: #3a3f47;
		}
		.invoice-heading .meta-row .meta-label {
			color: #8a929e;
			text-transform: uppercase;
			font-size: 8.5px;
			letter-spacing: 0.4px;
		}

		/* ---------- Bill To / order meta boxes ---------- */
		table.info-table {
			width: 100%;
			border-collapse: collapse;
			margin-bottom: 26px;
		}
		table.info-table td {
			width: 50%;
			vertical-align: top;
			padding: 12px 16px;
			background: #f5f6f8;
		}
		table.info-table td.info-cell-right {
			border-left: 1px solid #ffffff;
		}
		.info-label {
			font-size: 8.5px;
			font-weight: bold;
			letter-spacing: 0.6px;
			text-transform: uppercase;
			color: #8a929e;
			margin-bottom: 6px;
		}
		.info-block strong {
			color: #1a1d21;
			font-size: 11px;
		}
		.info-block .muted {
			color: #5a6270;
		}

		/* ---------- Items table ---------- */
		table.items-table {
			width: 100%;
			border-collapse: collapse;
			margin-bottom: 4px;
		}
		table.items-table thead th {
			background: #24475f;
			color: #ffffff;
			text-align: left;
			padding: 8px 10px;
			font-size: 8.5px;
			letter-spacing: 0.5px;
			text-transform: uppercase;
			font-weight: bold;
		}
		table.items-table thead th.col-right {
			text-align: right;
		}
		table.items-table tbody td {
			padding: 9px 10px;
			border-bottom: 1px solid #e6e8eb;
			vertical-align: middle;
			font-size: 10px;
		}
		table.items-table tbody tr.row-alt td {
			background: #f8f9fa;
		}
		table.items-table td.col-right {
			text-align: right;
			white-space: nowrap;
		}
		table.items-table img.product-thumb {
			width: 34px;
			height: 34px;
			object-fit: cover;
			border: 1px solid #e6e8eb;
		}
		table.items-table a {
			color: #24475f;
			text-decoration: none;
			font-weight: bold;
		}
		table.items-table .product-name-cell {
			font-weight: bold;
			color: #1a1d21;
		}

		/* ---------- Totals ---------- */
		table.totals-table {
			width: 45%;
			margin-left: 55%;
			border-collapse: collapse;
			margin-top: 14px;
			margin-bottom: 6px;
		}
		table.totals-table td {
			padding: 5px 10px;
			font-size: 10px;
			color: #3a3f47;
		}
		table.totals-table td.totals-value {
			text-align: right;
			white-space: nowrap;
		}
		table.totals-table tr.grand-total td {
			font-weight: bold;
			font-size: 13px;
			color: #ffffff;
			background: #24475f;
			padding: 10px;
		}
		table.totals-table tr.grand-total td:first-child {
			border-radius: 0;
		}

		/* ---------- Footer ---------- */
		.footer-block {
			margin-top: 34px;
			padding-top: 14px;
			border-top: 1px solid #e6e8eb;
			font-size: 9.5px;
			color: #5a6270;
			line-height: 1.6;
		}
		.bank-box {
			margin-top: 16px;
			padding: 10px 14px;
			background: #f5f6f8;
			font-size: 9.5px;
			color: #3a3f47;
		}
		.bank-box .info-label {
			margin-bottom: 4px;
		}
		.invoice-footer-note {
			margin-top: 24px;
			text-align: center;
			font-size: 8.5px;
			color: #a3aab5;
		}
	</style>
</head>
<body>

	<div class="accent-bar"></div>

	<?php if ( ! empty( $header_html ) ) : ?>
		<div class="header-block">
			<?php echo wp_kses_post( $header_html ); ?>
		</div>
	<?php endif; ?>

	<table class="top-table">
		<tr>
			<td style="width: 55%;">
				<div class="company-name"><?php echo esc_html( $settings['company_name'] ); ?></div>
				<div class="company-meta">
					<?php echo nl2br( esc_html( $settings['company_address'] ) ); ?>
					<?php if ( ! empty( $settings['tax_id'] ) ) : ?>
						<br /><?php esc_html_e( 'Tax/VAT ID:', 'milans-invoices-for-woo' ); ?> <?php echo esc_html( $settings['tax_id'] ); ?>
					<?php endif; ?>
				</div>
			</td>
			<td style="width: 45%;" class="invoice-heading">
				<div class="invoice-label"><?php esc_html_e( 'Invoice', 'milans-invoices-for-woo' ); ?></div>
				<div class="invoice-number">#<?php echo esc_html( $invoice_number ); ?></div>
				<div class="meta-row">
					<span class="meta-label"><?php esc_html_e( 'Order Date', 'milans-invoices-for-woo' ); ?>:</span>
					<?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?>
				</div>
				<div class="meta-row">
					<span class="meta-label"><?php esc_html_e( 'Invoice Date', 'milans-invoices-for-woo' ); ?>:</span>
					<?php echo esc_html( wc_format_datetime( $invoice_date ) ); ?>
				</div>
				<div class="meta-row">
					<span class="meta-label"><?php esc_html_e( 'Payment Method', 'milans-invoices-for-woo' ); ?>:</span>
					<?php echo esc_html( $order->get_payment_method_title() ); ?>
				</div>
			</td>
		</tr>
	</table>

	<table class="info-table">
		<tr>
			<td>
				<div class="info-label"><?php esc_html_e( 'Bill To', 'milans-invoices-for-woo' ); ?></div>
				<div class="info-block">
					<strong><?php echo esc_html( trim( $order->get_formatted_billing_full_name() ) ); ?></strong><br />
					<span class="muted"><?php echo wp_kses_post( $billing_address ); ?></span>
					<?php if ( $order->get_billing_email() ) : ?>
						<br /><span class="muted"><?php echo esc_html( $order->get_billing_email() ); ?></span>
					<?php endif; ?>
					<?php if ( $order->get_billing_phone() ) : ?>
						<br /><span class="muted"><?php echo esc_html( $order->get_billing_phone() ); ?></span>
					<?php endif; ?>
				</div>
			</td>
			<td class="info-cell-right">
				<div class="info-label"><?php esc_html_e( 'Order Summary', 'milans-invoices-for-woo' ); ?></div>
				<div class="info-block">
					<strong>#<?php echo esc_html( $order->get_order_number() ); ?></strong><br />
					<span class="muted">
						<?php
						/* translators: %d: number of items in the order. */
						echo esc_html( sprintf( _n( '%d item', '%d items', count( $order->get_items() ), 'milans-invoices-for-woo' ), count( $order->get_items() ) ) );
						?>
					</span>
					<?php if ( ! empty( $settings['bank_account'] ) ) : ?>
						<br /><br />
						<span class="muted"><?php esc_html_e( 'Bank Account:', 'milans-invoices-for-woo' ); ?></span><br />
						<?php echo nl2br( esc_html( $settings['bank_account'] ) ); ?>
					<?php endif; ?>
				</div>
			</td>
		</tr>
	</table>

	<table class="items-table">
		<thead>
			<tr>
				<th style="width: 44px;"><?php esc_html_e( 'Image', 'milans-invoices-for-woo' ); ?></th>
				<th><?php esc_html_e( 'Product', 'milans-invoices-for-woo' ); ?></th>
				<th class="col-right" style="width: 60px;"><?php esc_html_e( 'Qty', 'milans-invoices-for-woo' ); ?></th>
				<th class="col-right" style="width: 90px;"><?php esc_html_e( 'Price', 'milans-invoices-for-woo' ); ?></th>
				<th class="col-right" style="width: 90px;"><?php esc_html_e( 'Total', 'milans-invoices-for-woo' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $order->get_items() as $item ) : ?>
				<?php
				$product     = $item->get_product();
				$product_url = $product ? $product->get_permalink() : '';
				$thumb_url   = $product ? wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ) : '';
				$quantity    = $item->get_quantity();
				$line_total  = $order->get_line_total( $item, false, false );
				$unit_price  = $quantity ? ( $line_total / $quantity ) : $line_total;
				$row_index++;
				$row_class  = ( 0 === $row_index % 2 ) ? 'row-alt' : '';
				?>
				<tr class="<?php echo esc_attr( $row_class ); ?>">
					<td>
						<?php if ( $thumb_url ) : ?>
							<img class="product-thumb" src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr( $item->get_name() ); ?>" />
						<?php endif; ?>
					</td>
					<td class="product-name-cell">
						<?php if ( $product_url ) : ?>
							<a href="<?php echo esc_url( $product_url ); ?>"><?php echo esc_html( $item->get_name() ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $item->get_name() ); ?>
						<?php endif; ?>
					</td>
					<td class="col-right"><?php echo esc_html( $quantity ); ?></td>
					<td class="col-right"><?php echo wp_kses_post( wc_price( $unit_price, $currency_args ) ); ?></td>
					<td class="col-right"><?php echo wp_kses_post( wc_price( $line_total, $currency_args ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<table class="totals-table">
		<tr>
			<td><?php esc_html_e( 'Subtotal', 'milans-invoices-for-woo' ); ?></td>
			<td class="totals-value"><?php echo wp_kses_post( wc_price( $order->get_subtotal(), $currency_args ) ); ?></td>
		</tr>
		<?php if ( (float) $order->get_total_shipping() > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Shipping', 'milans-invoices-for-woo' ); ?></td>
				<td class="totals-value"><?php echo wp_kses_post( wc_price( $order->get_total_shipping(), $currency_args ) ); ?></td>
			</tr>
		<?php endif; ?>
		<?php if ( (float) $order->get_total_discount() > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Discount', 'milans-invoices-for-woo' ); ?></td>
				<td class="totals-value">-<?php echo wp_kses_post( wc_price( $order->get_total_discount(), $currency_args ) ); ?></td>
			</tr>
		<?php endif; ?>
		<?php if ( (float) $order->get_total_tax() > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Tax', 'milans-invoices-for-woo' ); ?></td>
				<td class="totals-value"><?php echo wp_kses_post( wc_price( $order->get_total_tax(), $currency_args ) ); ?></td>
			</tr>
		<?php endif; ?>
		<tr class="grand-total">
			<td><?php esc_html_e( 'Total', 'milans-invoices-for-woo' ); ?></td>
			<td class="totals-value"><?php echo wp_kses_post( wc_price( $order->get_total(), $currency_args ) ); ?></td>
		</tr>
	</table>

	<?php if ( ! empty( $footer_html ) ) : ?>
		<div class="footer-block">
			<?php echo wp_kses_post( $footer_html ); ?>
		</div>
	<?php endif; ?>

	<div class="invoice-footer-note">
		<?php
		printf(
			/* translators: 1: invoice number, 2: company name. */
			esc_html__( 'Invoice %1$s — %2$s', 'milans-invoices-for-woo' ),
			esc_html( $invoice_number ),
			esc_html( $settings['company_name'] )
		);
		?>
	</div>

</body>
</html>
