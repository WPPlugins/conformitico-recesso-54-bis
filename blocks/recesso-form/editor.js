/**
 * Editor script for the conformitico/recesso-form dynamic block.
 *
 * Written in plain ES5 with the wp.* globals so the plugin ships without a
 * build step. The block is server-rendered: the editor shows a live preview
 * via ServerSideRender and the front-end markup is produced in PHP.
 */
( function ( blocks, element, serverSideRender, blockEditor ) {
	'use strict';

	var el = element.createElement;
	var useBlockProps = blockEditor.useBlockProps;

	blocks.registerBlockType( 'conformitico/recesso-form', {
		edit: function () {
			return el(
				'div',
				useBlockProps(),
				el( serverSideRender, { block: 'conformitico/recesso-form' } )
			);
		},
		save: function () {
			// Dynamic block: rendered in PHP.
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.serverSideRender, window.wp.blockEditor );
