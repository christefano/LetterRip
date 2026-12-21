( function () {
	'use strict';

	const selector = '[data-letterrip-required]';

	document.addEventListener( 'input', function ( event ) {
		if ( event.target.matches( selector ) ) {
			event.target.setCustomValidity( '' );
		}
	} );

	document.addEventListener( 'submit', function ( event ) {
		const form = event.target;
		const blank = Array.from( form.querySelectorAll( selector ) ).find( function ( field ) {
			return field.value.trim() === '';
		} );
		if ( blank ) {
			event.preventDefault();
			blank.setCustomValidity( letterripRequiredFields.message );
			blank.reportValidity();
		}
	} );
}() );
