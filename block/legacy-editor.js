( function ( blocks ) {
	var signup = blocks.getBlockType( 'letterrip/signup' );
	blocks.registerBlockType( 'ryochess/newsletter-signup', {
		edit: signup.edit,
		save: signup.save
	} );
}( window.wp.blocks ) );
