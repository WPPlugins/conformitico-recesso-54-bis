/**
 * Tab switcher for the Recesso 54-bis settings page.
 *
 * Progressive enhancement: all panels live in a single <form> and are visible
 * by default. This script marks the container as enhanced (CSS then hides the
 * inactive panels) and toggles the active tab. With JavaScript disabled every
 * section simply stacks vertically and still saves correctly.
 */
( function () {
	'use strict';

	function activate( key, tabs, panels ) {
		tabs.forEach( function ( tab ) {
			tab.classList.toggle( 'nav-tab-active', tab.getAttribute( 'data-tab' ) === key );
		} );
		panels.forEach( function ( panel ) {
			panel.classList.toggle( 'is-active', panel.getAttribute( 'data-tab' ) === key );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var container = document.querySelector( '.r54b-settings-tabs' );

		if ( ! container ) {
			return;
		}

		var tabs   = Array.prototype.slice.call( container.querySelectorAll( '.nav-tab' ) );
		var panels = Array.prototype.slice.call( container.querySelectorAll( '.r54b-tab-panel' ) );

		if ( ! tabs.length || ! panels.length ) {
			return;
		}

		container.classList.add( 'r54b-tabs-enabled' );

		var keys    = tabs.map( function ( tab ) { return tab.getAttribute( 'data-tab' ); } );
		var initial = ( window.location.hash || '' ).replace( '#r54b-tab-', '' );

		if ( keys.indexOf( initial ) === -1 ) {
			initial = keys[ 0 ];
		}

		activate( initial, tabs, panels );

		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				var key = tab.getAttribute( 'data-tab' );
				activate( key, tabs, panels );

				if ( window.history && window.history.replaceState ) {
					window.history.replaceState( null, '', '#r54b-tab-' + key );
				}
			} );
		} );
	} );
} )();
