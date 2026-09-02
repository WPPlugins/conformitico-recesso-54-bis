/* Recesso 54-bis — Annex I.B print trigger */
( function () {
	'use strict';

	var btn = document.querySelector( '.r54b-annex-b-print' );
	if ( ! btn ) {
		return;
	}
	btn.addEventListener( 'click', function () {
		window.print();
	} );
} )();
