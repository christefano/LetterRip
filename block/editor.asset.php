<?php
// No build step: the editor script uses the wp.* globals, so the dependencies are listed here.
return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
	'version'      => filemtime( __DIR__ . '/editor.js' ),
);
