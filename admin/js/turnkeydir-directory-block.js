/**
 * Editor registration for the turnkeydir/directory anchor block.
 *
 * Build-less: uses the wp.* globals provided by WordPress core (no npm/JSX
 * build step ships in the plugin). The block renders nothing on the front end
 * (the directory page template draws the real UI in its place) — in the
 * editor it shows a fixed placeholder so the owner knows where the directory
 * listings appear and can add their own blocks above or below it.
 */
( function ( blocks, element, blockEditor, i18n ) {
	'use strict';

	if ( ! blocks || ! element ) {
		return;
	}

	var el = element.createElement;
	var useBlockProps = blockEditor && blockEditor.useBlockProps ? blockEditor.useBlockProps : null;
	var __ = i18n && i18n.__ ? i18n.__ : function ( s ) { return s; };

	blocks.registerBlockType( 'turnkeydir/directory', {
		apiVersion: 3,
		title: __( 'Directory Listings', 'turnkey-directories' ),
		description: __( 'The TurnKey directory search and listings render here. Add blocks above or below this one to personalise the page — this block stays fixed.', 'turnkey-directories' ),
		icon: 'location-alt',
		category: 'widgets',
		keywords: [ 'directory', 'listings', 'search', 'turnkey' ],
		supports: { html: false, multiple: false, reusable: false },

		edit: function () {
			var style = {
				border: '2px dashed #1A5BFA',
				borderRadius: '10px',
				padding: '28px 24px',
				textAlign: 'center',
				background: '#f4f8ff',
				color: '#1A5BFA',
				fontWeight: 600,
				fontSize: '15px'
			};
			var props = useBlockProps ? useBlockProps( { style: style, className: 'tkd-directory-block-placeholder' } ) : { style: style, className: 'tkd-directory-block-placeholder' };

			return el(
				'div',
				props,
				// Inline SVG, not a dashicon: since WP 7.1 the editor canvas is
				// always an iframe, and the dashicons stylesheet is not loaded
				// inside it.
				el( 'svg', {
					xmlns: 'http://www.w3.org/2000/svg',
					viewBox: '0 0 24 24',
					width: 26,
					height: 26,
					fill: 'none',
					stroke: 'currentColor',
					strokeWidth: 2,
					strokeLinecap: 'round',
					strokeLinejoin: 'round',
					'aria-hidden': 'true',
					focusable: 'false',
					style: { display: 'block', margin: '0 auto 8px' }
				},
					el( 'path', { d: 'M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z' } ),
					el( 'circle', { cx: 12, cy: 10, r: 3 } )
				),
				__( 'Your directory search & listings appear here', 'turnkey-directories' ),
				el(
					'div',
					{ style: { fontWeight: 400, fontSize: '13px', marginTop: '6px', color: '#5a6b8c' } },
					__( 'Add blocks above or below to personalise this page.', 'turnkey-directories' )
				)
			);
		},

		// Dynamic block — server renders it (as an empty positional marker),
		// so the saved markup is just the self-closing block delimiter.
		save: function () {
			return null;
		}
	} );
} )( window.wp && window.wp.blocks, window.wp && window.wp.element, window.wp && window.wp.blockEditor, window.wp && window.wp.i18n );
