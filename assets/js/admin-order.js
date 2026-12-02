/**
 * Confirmation dialog for the "Regenerate Invoice" button in the order metabox.
 *
 * @package Milan_Invoices_Woo
 */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( '.milan-inv-regenerate' ) : null;
		if ( ! link ) {
			return;
		}
		var message = link.getAttribute( 'data-confirm' );
		if ( message && ! window.confirm( message ) ) {
			event.preventDefault();
		}
	} );
} )();
