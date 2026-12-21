( function () {
	'use strict';

	const form = document.getElementById( 'letterrip-subscribers-form' );
	if ( ! form ) {
		return;
	}
	let messages = {};
	try {
		messages = JSON.parse( form.dataset.letterripBulkConfirm || '{}' );
	} catch ( error ) {
		messages = {};
	}

	form.addEventListener( 'submit', function ( event ) {
		const button = event.submitter;
		const selector = button && button.id === 'doaction2' ? 'bulk-action-selector-bottom' : 'bulk-action-selector-top';
		const select = document.getElementById( selector );
		const action = select ? select.value : '';
		if ( ! action || action === '-1' ) {
			return;
		}
		if ( ! form.querySelector( 'tbody .check-column input:checked' ) ) {
			event.stopImmediatePropagation();
			return;
		}
		if ( messages[ action ] && ! window.confirm( messages[ action ] ) ) { // eslint-disable-line no-alert
			event.preventDefault();
		}
	}, true );
}() );
