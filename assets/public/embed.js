/**
 * Liberonda Forms videos and maps: loaded from their site only after a click. Without this script the
 * click opens them there.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).embed = function ( form ) {
	'use strict';

	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest?.( '[data-lbf-embed]' );
		if ( ! link || link.closest( '[data-lbf-form]' )?.dataset.lbfForm !== form.id || event.ctrlKey || event.metaKey || event.shiftKey ) {
			return;
		}
		event.preventDefault();
		const { lbfEmbed: kind, lbfSrc: src, lbfTitle: title } = link.dataset;
		const file = 'file' === kind;
		const node = document.createElement( file ? 'video' : 'iframe' );
		node.src = src;
		node.tabIndex = -1;
		if ( file ) {
			node.controls = true;
			node.autoplay = true;
			node.setAttribute( 'aria-label', title );
		} else {
			node.title = title;
			// YouTube asks who shows the video; the address of the page stays here.
			node.referrerPolicy = 'strict-origin-when-cross-origin';
			node.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media';
			node.allowFullscreen = true;
		}
		link.parentElement.replaceChildren( node );
		node.focus();
	} );
};
