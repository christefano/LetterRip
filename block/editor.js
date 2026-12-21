( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var config = window.letterripSignupFields || {};
	var standard = config.standard || {
		email: __( 'Email address', 'letterrip' ),
		first_name: __( 'First name', 'letterrip' ),
		last_name: __( 'Last name', 'letterrip' ),
		phone: __( 'Phone number', 'letterrip' )
	};
	var optional = Object.keys( standard ).filter( function ( key ) { return key !== 'email'; } );
	var legacyKeys = [ 'chesscom_username', 'lichess_username' ];
	var definitions = config.custom || {};
	var required = config.required || { email: true };
	var labels = Object.assign( {}, definitions, standard );
	var fieldKeys = Object.keys( standard ).concat( Object.keys( definitions ) );

	wp.blocks.registerBlockType( 'letterrip/signup', {
		edit: function ( props ) {
			var a = props.attributes;
			var blockProps = wp.blockEditor.useBlockProps();
			var custom = Object.keys( definitions ).filter( function ( key ) {
				return ( a.custom_fields || [] ).indexOf( key ) !== -1 ||
					( legacyKeys.indexOf( key ) !== -1 && a[ key ] );
			} );
			function toggle( key, label, checked, onChange ) {
				return el( wp.components.ToggleControl, { key: key, label: label, checked: !! checked, onChange: onChange } );
			}
			function attrToggle( key, label ) {
				return toggle( key, label, a[ key ], function ( checked ) {
					var next = {};
					next[ key ] = checked;
					props.setAttributes( next );
				} );
			}
			function previewField( key, label, type ) {
				if ( key !== 'email' && Object.prototype.hasOwnProperty.call( required, key ) ) {
					/* translators: %s is the field label. */
					label = sprintf( __( '%s (required)', 'letterrip' ), label.replace( /\s*\(optional\)\s*$/i, '' ) );
				}
				return el( 'p', { key: key, className: 'letterrip-signup-field' },
					! a.labels_inside && el( 'span', null, label ),
					! a.labels_inside && el( 'br' ),
					el( 'input', { type: type, readOnly: true, tabIndex: -1, placeholder: a.labels_inside ? label : undefined, 'aria-label': label } )
				);
			}
			var choices = optional.filter( function ( key ) {
				return ! required[ key ];
			} ).map( function ( key ) {
				return attrToggle( key, standard[ key ] );
			} ).concat( Object.keys( definitions ).filter( function ( key ) {
				return ! Object.prototype.hasOwnProperty.call( required, key );
			} ).map( function ( key ) {
				return toggle( key, definitions[ key ], custom.indexOf( key ) !== -1, function ( checked ) {
					var next = { custom_fields: custom.filter( function ( item ) { return item !== key; } ) };
					if ( checked ) {
						next.custom_fields.push( key );
					}
					if ( legacyKeys.indexOf( key ) !== -1 && a[ key ] ) {
						next[ key ] = false;
					}
					props.setAttributes( next );
				} );
			} ) );
			var visible = fieldKeys.filter( function ( key ) {
				return Object.prototype.hasOwnProperty.call( required, key ) ||
					( optional.indexOf( key ) !== -1 ? a[ key ] : custom.indexOf( key ) !== -1 );
			} );
			function previewInput( key ) {
				var type = key === 'email' ? 'email' : ( key === 'phone' ? 'tel' : 'text' );
				return previewField( key, labels[ key ], type );
			}

			var fieldRows = {};
			if ( a.field_rows ) {
				fieldKeys.forEach( function ( key ) {
					var number = a.field_rows[ key ];
					if ( Number.isInteger( number ) && number > 0 ) {
						fieldRows[ key ] = number;
					}
				} );
			} else {
				( a.inline_fields || [ 'first_name', 'last_name' ] ).forEach( function ( key ) {
					if ( fieldKeys.indexOf( key ) !== -1 ) {
						fieldRows[ key ] = 1;
					}
				} );
			}
			var assigned = Object.values( fieldRows );
			var nextRow = 1;
			while ( assigned.indexOf( nextRow ) !== -1 ) {
				nextRow++;
			}
			var rowNumbers = Array.from( new Set( assigned.concat( nextRow ) ) ).sort( function ( a, b ) { return a - b; } );
			var rowOptions = [ { label: __( 'Own row', 'letterrip' ), value: '' } ].concat( rowNumbers.map( function ( number ) {
				return { label: sprintf( __( 'Inline row %d', 'letterrip' ), number ), value: String( number ) };
			} ) );
			var rowChoices = fieldKeys.map( function ( key ) {
				return el( wp.components.SelectControl, {
					key: key,
					label: labels[ key ],
					value: Number.isInteger( fieldRows[ key ] ) ? String( fieldRows[ key ] ) : '',
					options: rowOptions,
					onChange: function ( value ) {
						var next = Object.assign( {}, fieldRows );
						if ( value ) {
							next[ key ] = Number( value );
						} else {
							delete next[ key ];
						}
						props.setAttributes( { field_rows: next } );
					}
				} );
			} );
			var automaticButton = typeof a.button_field !== 'string' && a.button_inline;
			var buttonTarget = typeof a.button_field === 'string' ? a.button_field : '';
			var inlineButton = automaticButton || visible.indexOf( buttonTarget ) !== -1;
			var buttonOptions = [ { label: __( 'Below the fields', 'letterrip' ), value: '' } ];
			if ( automaticButton ) {
				buttonOptions.push( { label: __( 'Last row (automatic)', 'letterrip' ), value: 'legacy-auto' } );
			}
			fieldKeys.forEach( function ( key ) {
				/* translators: %s is a field label. */
				buttonOptions.push( { label: sprintf( __( 'Beside %s', 'letterrip' ), labels[ key ] ), value: key } );
			} );
			var button = el( 'p', { key: 'button', className: 'letterrip-signup-button' }, el( 'button', { type: 'button', tabIndex: -1 }, a.button || __( 'Subscribe', 'letterrip' ) ) );
			var rows = new Map();
			visible.forEach( function ( key ) {
				var grouped = Number.isInteger( fieldRows[ key ] );
				var id = grouped ? fieldRows[ key ] : key;
				if ( ! rows.has( id ) ) {
					rows.set( id, { inputs: [], inline: grouped } );
				}
				var row = rows.get( id );
				row.inputs.push( previewInput( key ) );
				if ( key === buttonTarget ) {
					row.inputs.push( button );
					row.inline = true;
				}
			} );
			var order = Array.from( rows.keys() );
			var numbered = order.filter( Number.isInteger ).sort( function ( a, b ) { return a - b; } );
			var index = 0;
			var orderedRows = order.map( function ( key ) {
				var row = Number.isInteger( key ) ? numbered[ index++ ] : key;
				return [ row, rows.get( row ) ];
			} );
			if ( automaticButton ) {
				var last = orderedRows[ orderedRows.length - 1 ][1];
				last.inputs.push( button );
				last.inline = true;
			}
			var preview = orderedRows.map( function ( pair ) {
				return pair[1].inline ? el( 'div', { key: pair[0], className: 'letterrip-signup-inline' }, pair[1].inputs ) : pair[1].inputs[0];
			} );
			return el( 'div', blockProps,
				el( wp.blockEditor.InspectorControls, null,
					el( wp.components.PanelBody, { title: __( 'Optional fields', 'letterrip' ) }, choices ),
					el( wp.components.PanelBody, { title: __( 'Layout', 'letterrip' ), initialOpen: true },
						el( 'fieldset', null,
							el( 'legend', null, __( 'Field rows', 'letterrip' ) ),
							el( 'p', null, __( 'Assign fields to the same inline row to place them side by side.', 'letterrip' ) ),
							rowChoices
						),
						attrToggle( 'labels_inside', __( 'Show labels inside fields', 'letterrip' ) ),
						el( wp.components.SelectControl, {
							label: __( 'Subscribe button placement', 'letterrip' ),
							options: buttonOptions,
							value: automaticButton ? 'legacy-auto' : buttonTarget,
							onChange: function ( value ) { props.setAttributes( { button_field: value } ); }
						} ),
						el( wp.components.TextControl, {
							label: __( 'Button label', 'letterrip' ),
							value: a.button,
							onChange: function ( v ) { props.setAttributes( { button: v } ); }
						} )
					)
				),
				el( 'div', { className: 'letterrip-signup-fields' }, preview ),
				! inlineButton && button
			);
		},
		save: function () { return null; }
	} );
}( window.wp ) );
