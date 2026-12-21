( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;

	wp.blocks.registerBlockType( 'letterrip/archive', {
		edit: function ( props ) {
			var blockProps = wp.blockEditor.useBlockProps();
			var count = props.attributes.count || 10;
			return el(
				wp.element.Fragment,
				null,
				el(
					wp.blockEditor.InspectorControls,
					null,
					el(
						wp.components.PanelBody,
						{ title: __( 'Archive', 'letterrip' ) },
						el( wp.components.RangeControl, {
							label: __( 'Newsletters to show', 'letterrip' ),
							value: count,
							min: 1,
							max: 50,
							onChange: function ( value ) {
								props.setAttributes( { count: value } );
							}
						} )
					)
				),
				el( 'div', blockProps, el( 'p', null, __( 'The list of newsletters published on the web appears here.', 'letterrip' ) ) )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
