( function () {
	'use strict';

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( form && form.hasAttribute && form.hasAttribute( 'data-letterrip-confirm' ) ) {
			var message = form.getAttribute( 'data-letterrip-confirm' );
			if ( ! window.confirm( message ) ) { // eslint-disable-line no-alert
				e.preventDefault();
			}
		}
	} );

	document.addEventListener( 'click', function ( e ) {
		// Matches a confirm-guarded link and a confirm-guarded submit button.
		var el = e.target.closest ? e.target.closest( 'a[data-letterrip-confirm], button[data-letterrip-confirm]' ) : null;
		if ( ! el ) {
			return;
		}
		var message = el.getAttribute( 'data-letterrip-confirm' );
		if ( ! window.confirm( message ) ) { // eslint-disable-line no-alert
			e.preventDefault();
		}
	} );
}() );
