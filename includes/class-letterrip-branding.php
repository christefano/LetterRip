<?php
/**
 * Display names for standalone and Ryō Chess installations.
 *
 * @package LetterRip
 */

namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Branding {

	public static function ryochess_active() {
		return defined( 'RYOCHESS_CAPABILITY' ) || class_exists( 'Ryochess_Admin' );
	}

	public static function name() {
		return self::ryochess_active() ? __( 'Newsletters', 'letterrip' ) : __( 'LetterRip', 'letterrip' );
	}

	public static function plugin_names( array $plugins ) {
		$file = LETTERRIP_BASENAME;
		if ( isset( $plugins[ $file ] ) && self::ryochess_active() ) {
			$plugins[ $file ]['Name']  = self::name();
			$plugins[ $file ]['Title'] = self::name();
		}
		return $plugins;
	}

	/** Use the same plugin name in the Site Health Info screen and its copyable report. */
	public static function debug_information( array $info ) {
		$section = 'wp-plugins-active';
		if ( ! self::ryochess_active() || ! isset( $info[ $section ]['fields']['LetterRip'] ) ) {
			return $info;
		}
		$fields          = $info[ $section ]['fields'];
		$name            = self::name();
		$key             = $name;
		for ( $suffix = 2; isset( $fields[ $key ] ); ++$suffix ) {
			$key = sprintf( '%s (%d)', $name, $suffix );
		}
		$fields[ $key ]          = $fields['LetterRip'];
		$fields[ $key ]['label'] = $name;
		unset( $fields['LetterRip'] );
		$info[ $section ]['fields'] = $fields;
		return $info;
	}
}
