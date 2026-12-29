/**
 * ReactWoo AI Insights admin: progressive enhancement only.
 *
 * The "Delete all data" button is disabled until the confirmation box is ticked. Without JavaScript the button is
 * live, the browser still requires the box (required attribute), and the server refuses a request without it.
 */
( function () {
	'use strict';

	document.querySelectorAll( '[data-rwai-delete]' ).forEach( function ( form ) {
		var box = form.querySelector( '[data-rwai-confirm]' );
		var button = form.querySelector( '[data-rwai-delete-button]' );
		var hint = form.querySelector( '[data-rwai-delete-hint]' );
		if ( ! box || ! button ) {
			return;
		}
		function sync() {
			button.disabled = ! box.checked;
			if ( hint ) {
				hint.hidden = box.checked;
			}
		}
		box.addEventListener( 'change', sync );
		sync();
	} );
} )();
