/* global jQuery, tinymce */
( function ( $ ) {
	'use strict';

	var source = document.getElementById( 'rn-problem' );
	if ( ! source ) {
		return;
	}
	var kind = source.dataset.kind;
	var where = source.dataset.where;
	var index = parseInt( source.dataset.index, 10 ) || 0;
	var tag = source.dataset.tag;

	function fromSubject() {
		var subject = document.getElementById( 'rn-subject' );
		if ( subject ) {
			subject.focus();
			var at = subject.value.indexOf( '{' + tag + '}' );
			if ( at > -1 ) {
				subject.setSelectionRange( at, at + tag.length + 2 );
			}
		}
	}

	function textNodeWith( node, needle ) {
		var walker = node.ownerDocument.createTreeWalker( node, 4 );
		while ( walker.nextNode() ) {
			if ( walker.currentNode.nodeValue.indexOf( needle ) > -1 ) {
				return walker.currentNode;
			}
		}
		return null;
	}

	function select( editor ) {
		var body = editor.getBody();
		var el = null;
		if ( 'link' === kind ) {
			el = editor.dom.select( 'a' )[ index ];
		} else if ( 'image' === kind ) {
			el = editor.dom.select( 'img' )[ index ];
		} else if ( 'tag' === kind ) {
			el = textNodeWith( body, '{' + tag + '}' );
		}
		if ( ! el ) {
			return;
		}
		editor.focus();
		if ( 3 === el.nodeType ) {
			var range = editor.getDoc().createRange();
			var at = el.nodeValue.indexOf( '{' + tag + '}' );
			range.setStart( el, at );
			range.setEnd( el, at + tag.length + 2 );
			editor.selection.setRng( range );
			el = el.parentNode;
		} else {
			editor.selection.select( el );
		}
		if ( el.scrollIntoView ) {
			el.scrollIntoView( { block: 'center' } );
		}
	}

	if ( 'subject' === where ) {
		$( fromSubject );
		return;
	}

	$( function () {
		if ( typeof tinymce === 'undefined' ) {
			return;
		}
		var id = 'letterrip_newsletter_body';
		var existing = tinymce.get( id );
		if ( existing && existing.initialized ) {
			select( existing );
			return;
		}
		tinymce.on( 'AddEditor', function ( e ) {
			if ( e.editor.id === id ) {
				e.editor.on( 'init', function () {
					select( e.editor );
				} );
			}
		} );
	} );
}( jQuery ) );
