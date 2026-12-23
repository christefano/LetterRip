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
			case 'reports':
				LetterRip_Screen_Tools::reports();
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
				} elseif ( 'revision' === $nl ) {
					LetterRip_Revisions::screen( $id, isset( $_GET['rev'] ) ? (int) $_GET['rev'] : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only comparison.
				} elseif ( 'preview' === $nl || 'view' === $nl ) {
					LetterRip_Screen_Newsletters::preview( $id, 'view' === $nl );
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

	/**
	 * The settings every LetterRip message editor uses. Images can be dragged and resized.
	 * Pasted pictures are refused, because mail apps drop inline image data.
	 *
	 * @param string $textarea_name The posted field name.
	 * @param int    $rows          Editor height.
	 * @param bool   $compact       A short footer or settings editor.
	 * @param bool   $media         Show Add Media.
	 */
	public static function editor_settings( $textarea_name, $rows, $compact = false, $media = false ) {
		$tinymce = array(
			'toolbar1'          => $compact ? 'bold,italic,link,unlink,undo,redo' : 'formatselect,bold,italic,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink,undo,redo,wp_adv',
			'object_resizing'   => true,
			'paste_data_images' => false,
			'content_style'     => 'img { max-width: 100%; height: auto; cursor: move; }',
		);
		if ( ! $compact ) {
			$tinymce['toolbar2'] = 'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,wp_help';
		}
		return array(
			'textarea_name' => $textarea_name,
			'textarea_rows' => $rows,
			'media_buttons' => $media,
			'teeny'         => $compact,
			'tinymce'       => $tinymce,
		);
	}
}
