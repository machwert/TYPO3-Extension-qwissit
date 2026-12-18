/**
 * Module "Qwissit", a plain script for TYPO3 11–14 (no inline handlers: the backend of 13/14 forbids them).
 * - A confirmation dialog of the page (disconnect, extend a licence, delete a set …) opens as a modal dialog in the
 *   top layer, above the whole module. The page renders it open, so it shows without JavaScript as well.
 * - Sets › Add: the search field filters "More sets of Qwissit", "Show more" shows the rest without a reload.
 *   Without the script every set is listed, "Show more" is a link.
 * - An old link to "#qwissit-import" of the area leads to the view Sets › Import.
 * - Colour of your own: the colour picker and the field with the hex value show the same colour (the field is the
 *   one that is saved, so it works without the script as well).
 * - An open menu (<details class="qw-drop">) closes on a click elsewhere or on one of its entries (a download
 *   leaves the page where it is).
 */
( function () {
	'use strict';
	function dialogs() {
		document.querySelectorAll( 'dialog.qw-dialog[open]' ).forEach( function ( dialog ) {
			if ( typeof dialog.showModal !== 'function' ) {
				return;
			}
			dialog.close();
			dialog.showModal();
			var focus = dialog.querySelector( '[autofocus]' );
			if ( focus ) {
				focus.focus();
			}
		} );
	}
	function search() {
		document.querySelectorAll( '[data-qw-search-card]' ).forEach( function ( card ) {
			var field = card.querySelector( '[data-qw-search]' );
			var more = card.querySelector( '[data-qw-more]' );
			var none = card.querySelector( '[data-qw-nomatch]' );
			var rows = Array.prototype.slice.call( card.querySelectorAll( 'tr[data-qw-name]' ) );
			var all = false;
			if ( !field || !rows.length ) {
				return;
			}
			field.hidden = false;
			function show() {
				var q = field.value.trim().toLowerCase();
				var hits = 0;
				rows.forEach( function ( row ) {
					var hit = q === '' ? ( all || !row.hasAttribute( 'data-qw-extra' ) ) : row.getAttribute( 'data-qw-name' ).indexOf( q ) !== -1;
					row.hidden = !hit;
					hits += hit ? 1 : 0;
				} );
				if ( none ) {
					none.hidden = hits > 0;
				}
				if ( more ) {
					more.parentNode.hidden = all || q !== '';
				}
			}
			field.addEventListener( 'input', show );
			if ( more ) {
				more.addEventListener( 'click', function ( event ) {
					event.preventDefault();
					all = true;
					show();
				} );
			}
		} );
	}
	function importAnchor() {
		var nav = document.querySelector( '[data-qw-import]' );
		if ( nav && window.location.hash === '#qwissit-import' ) {
			window.location.replace( nav.getAttribute( 'data-qw-import' ) );
		}
	}
	function menus() {
		document.addEventListener( 'click', function ( event ) {
			document.querySelectorAll( 'details.qw-drop[open]' ).forEach( function ( menu ) {
				if ( !menu.contains( event.target ) || ( event.target.closest && event.target.closest( 'details.qw-drop > ul a' ) ) ) {
					menu.open = false;
				}
			} );
		} );
	}
	function colours() {
		document.querySelectorAll( '.qw-colour' ).forEach( function ( box ) {
			var pick = box.querySelector( '[data-qw-pick]' );
			var hex = box.querySelector( '[data-qw-hex]' );
			if ( !pick || !hex ) {
				return;
			}
			// choosing a colour chooses "Colour of your own" as well
			var row = box.closest( '.form-check' );
			var radio = row ? row.querySelector( 'input[type=radio]' ) : null;
			var choose = function () {
				if ( radio ) {
					radio.checked = true;
				}
			};
			pick.addEventListener( 'input', function () {
				hex.value = pick.value;
				choose();
			} );
			hex.addEventListener( 'input', function () {
				choose();
				var value = hex.value.trim().replace( /^#/, '' ).toLowerCase();
				if ( /^[0-9a-f]{3}$/.test( value ) ) {
					value = value.replace( /(.)/g, '$1$1' );
				}
				if ( /^[0-9a-f]{6}$/.test( value ) ) {
					pick.value = '#' + value;
				}
			} );
		} );
	}
	function start() {
		importAnchor();
		colours();
		dialogs();
		search();
		menus();
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
