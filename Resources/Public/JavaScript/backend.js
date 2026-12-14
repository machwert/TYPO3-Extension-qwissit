/**
 * Module "Qwissit": a confirmation dialog of the page (disconnect, extend a licence) opens as a modal dialog in the
 * top layer, above the whole module. The page renders it open, so it shows without JavaScript as well.
 */
( function () {
	'use strict';
	function open() {
		document.querySelectorAll( 'dialog.qw-dialog[open]' ).forEach( function ( dialog ) {
			if ( typeof dialog.showModal !== 'function' ) {
				return;
			}
			dialog.close();
			dialog.showModal();
		} );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', open );
	} else {
		open();
	}
}() );
