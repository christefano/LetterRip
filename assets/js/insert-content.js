/* global tinymce */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( e ) {
		var button = e.target.closest ? e.target.closest( '[data-letterrip-insert]' ) : null;
		if ( ! button ) {
			return;
		}
		var html = button.getAttribute( 'data-letterrip-insert' );
		var editor = window.tinymce && tinymce.get( 'letterrip_newsletter_body' );
		if ( editor && ! editor.isHidden() ) {
			editor.insertContent( html );
			editor.focus();
			return;
		}
		// Text mode: insert at the cursor in the plain textarea.
		var area = document.getElementById( 'letterrip_newsletter_body' );
		if ( area ) {
			var start = area.selectionStart || 0;
			var end = area.selectionEnd || 0;
			area.value = area.value.slice( 0, start ) + html + area.value.slice( end );
			area.focus();
			area.selectionStart = area.selectionEnd = start + html.length;
		}
	} );
}() );
