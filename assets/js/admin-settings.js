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

		// Optional accent colour field (wp-color-picker, a jQuery plugin).
		if ( window.jQuery && window.jQuery.fn && window.jQuery.fn.wpColorPicker ) {
			window.jQuery( '.r54b-color-field' ).wpColorPicker();
		}

		var keys    = tabs.map( function ( tab ) { return tab.getAttribute( 'data-tab' ); } );
		var initial = ( window.location.hash || '' ).replace( '#r54b-tab-', '' );

		if ( keys.indexOf( initial ) === -1 ) {
			initial = keys[ 0 ];
		}

		activate( initial, tabs, panels );

		// Links inside a panel that point to another tab (data-r54b-goto="<key>").
		container.addEventListener( 'click', function ( event ) {
			var link = event.target.closest ? event.target.closest( 'a[data-r54b-goto]' ) : null;

			if ( ! link ) {
				return;
			}

			var key = link.getAttribute( 'data-r54b-goto' );

			if ( keys.indexOf( key ) === -1 ) {
				return;
			}

			event.preventDefault();
			activate( key, tabs, panels );

			if ( window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', '#r54b-tab-' + key );
			}

			container.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		} );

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
