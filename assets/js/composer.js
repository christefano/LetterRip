/* global jQuery, wp */
( function ( $ ) {
	'use strict';

	const root = document.getElementById( 'letterrip-composer' );
	if ( ! root ) {
		return;
	}
	const list = root.querySelector( '.letterrip-blocks' );
	const store = root.querySelector( '[name="blocks"]' );
	const status = root.querySelector( '[role="status"]' );
	const undo = root.querySelector( '[data-do="undo"]' );
	const tinymce = JSON.parse( root.dataset.tinymce );
	let next = 0;
	let removed = null;

	const area = ( block ) => block.querySelector( '.letterrip-block-editor' );

	function open( block ) {
		const text = area( block );
		if ( ! text ) {
			return;
		}
		text.id = text.id || 'letterrip-block-' + ( ++next );
		wp.editor.initialize( text.id, {
			tinymce: Object.assign( {}, tinymce ),
			quicktags: true,
			mediaButtons: block.dataset.type === 'text',
		} );
	}

	// An editor frame goes blank when it moves in the page, so it is closed first. Closing saves its text.
	function close( block ) {
		const text = area( block );
		if ( text && text.id ) {
			text.value = wp.editor.getContent( text.id );
			wp.editor.remove( text.id );
		}
	}

	function say( message, canUndo ) {
		status.textContent = message;
		undo.hidden = ! canUndo;
	}

	function position( block ) {
		const all = Array.from( list.children );
		say( root.dataset.moved.replace( '%1$s', all.indexOf( block ) + 1 ).replace( '%2$s', all.length ), false );
	}

	function move( block, before ) {
		close( block );
		list.insertBefore( block, before );
		open( block );
		position( block );
	}

	root.addEventListener( 'click', function ( event ) {
		const add = event.target.closest( '[data-add]' );
		if ( add ) {
			const block = root.querySelector( 'template[data-type="' + add.dataset.add + '"]' ).content.firstElementChild.cloneNode( true );
			list.appendChild( block );
			open( block );
			position( block );
			const first = block.querySelector( 'input, select' );
			if ( first ) {
				first.focus();
			}
			return;
		}
		const button = event.target.closest( '[data-do]' );
		if ( ! button ) {
			return;
		}
		if ( button === undo ) {
			if ( removed ) {
				list.insertBefore( removed.block, removed.before && removed.before.parentNode === list ? removed.before : null );
				open( removed.block );
				position( removed.block );
				removed = null;
			}
			return;
		}
		const block = button.closest( '.letterrip-block' );
		if ( button.dataset.do === 'up' && block.previousElementSibling ) {
			move( block, block.previousElementSibling );
			button.focus();
		} else if ( button.dataset.do === 'down' && block.nextElementSibling ) {
			move( block, block.nextElementSibling.nextElementSibling );
			button.focus();
		} else if ( button.dataset.do === 'remove' ) {
			close( block );
			removed = { block: block, before: block.nextElementSibling };
			block.remove();
			say( root.dataset.removed, true );
			undo.focus();
		}
	} );

	root.closest( 'form' ).addEventListener( 'submit', function () {
		store.value = JSON.stringify( Array.from( list.children ).map( function ( block ) {
			const data = { type: block.dataset.type };
			block.querySelectorAll( '[data-key]' ).forEach( function ( field ) {
				data[ field.dataset.key ] = field.id && field === area( block ) ? wp.editor.getContent( field.id ) : field.value;
			} );
			return data;
		} ) );
	} );

	$( function () {
		Array.from( list.children ).forEach( open );
		$( list ).sortable( {
			handle: '.letterrip-block-handle',
			axis: 'y',
			tolerance: 'pointer', // Blocks differ a lot in height, so the pointer decides and not the overlap.
			placeholder: 'letterrip-block-placeholder',
			start: function ( event, ui ) {
				close( ui.item[ 0 ] );
				$( list ).sortable( 'refreshPositions' ); // The block got shorter without its editor.
			},
			stop: function ( event, ui ) {
				open( ui.item[ 0 ] );
				position( ui.item[ 0 ] );
			},
		} );
	} );
}( jQuery ) );
