/**
 * Refreshes the invoice preview iframe on WooCommerce > Milan's Invoices.
 *
 * Cache-busts the iframe's `t` query arg with the current timestamp so the
 * browser always re-fetches the preview instead of showing a stale cached
 * version, without a full page reload.
 *
 * @package Milan_Invoices_Woo
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var button = document.getElementById( 'milan-inv-refresh-preview' );
		var frame  = document.getElementById( 'milan-inv-preview-frame' );

		if ( ! button || ! frame ) {
			return;
		}

		button.addEventListener( 'click', function () {
			var src = frame.getAttribute( 'src' );
			if ( ! src ) {
				return;
			}
			frame.setAttribute( 'src', src.replace( /([?&])t=\d+/, '$1t=' + Date.now() ) );
		} );
	} );
} )();
