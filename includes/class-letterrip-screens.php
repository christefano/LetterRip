<?php
/**
 * Newsletter screens: the tabs, the editor, and the preview panel. Output
 * only; every button posts to an admin-post route in LetterRip_Admin.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Screens {

	public static function render( $tab ) {
		$nl = isset( $_GET['nl'] ) ? sanitize_key( wp_unslash( $_GET['nl'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a screen choice, no change is made.
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		switch ( $tab ) {
			case 'subscribers':
				LetterRip_Screen_Subscribers::subscribers();
				break;
			case 'fields':
				LetterRip_Screen_Tools::fields();
				break;
			case 'templates':
				LetterRip_Screen_Tools::templates();
				break;
			case 'import':
				LetterRip_Screen_Tools::import();
				break;
			case 'settings':
				LetterRip_Settings::render();
				break;
			default:
				if ( 'edit' === $nl ) {
					LetterRip_Screen_Newsletters::editor( $id );
				} elseif ( 'preview' === $nl ) {
					LetterRip_Screen_Newsletters::preview( $id );
				} else {
					LetterRip_Screen_Newsletters::newsletters();
				}
		}
	}

	public static function form_open( $action, $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attributes from this file.
		echo '<input type="hidden" name="action" value="letterrip_newsletter_' . esc_attr( $action ) . '">';
		wp_nonce_field( LetterRip_Actions::nonce_name( $action ) );
	}

}
