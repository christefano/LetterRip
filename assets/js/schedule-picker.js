/* global jQuery */
// Replace the browser's date and time field with the WordPress date picker and a time field.
// The form still posts send_at as YYYY-MM-DDTHH:MM.
jQuery( function ( $ ) {
	const field = document.getElementById( 'rn-send-at' );
	if ( ! field || ! $.fn.datepicker ) {
		return;
	}
	const parts = field.value.split( 'T' );
	const date = $( '<input type="text" id="rn-send-date" required autocomplete="off" pattern="\\d{4}-\\d{2}-\\d{2}" size="12">' ).val( parts[0] );
	const time = $( '<input type="time" id="rn-send-time" required>' ).val( parts[1] );
	const data = $( field ).data();
	date.attr( { 'aria-label': data.dateLabel, 'aria-describedby': 'rn-schedule-zone' } );
	time.attr( { 'aria-label': data.timeLabel, 'aria-describedby': 'rn-schedule-zone' } );
	$( field ).attr( 'type', 'hidden' ).removeAttr( 'required' ).after( date, ' ', time );
	$( 'label[for="rn-send-at"]' ).attr( 'for', 'rn-send-date' );
	const sync = function () {
		field.value = date.val() + 'T' + time.val();
	};
	date.datepicker( { dateFormat: 'yy-mm-dd', onSelect: sync } );
	date.add( time ).on( 'input change', sync );
} );
