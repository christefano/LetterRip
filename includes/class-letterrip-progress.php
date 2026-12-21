<?php
/**
 * Newsletter progress and server-side pause controls.
 *
 * @package LetterRip
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Progress {
	public static function render( $id ) {
		$row = LetterRip_Store::get( $id );
		if ( ! $row || 'sending' !== $row['status'] ) {
			return '';
		}
		$sent   = (int) $row['sent_count'];
		$total  = (int) $row['recipient_count'];
		$paused = ! empty( $row['paused'] );
		$label  = $paused ? __( 'Sending paused', 'letterrip' ) : __( 'Sending in the background', 'letterrip' );
		$out    = '<h3>' . esc_html( $label ) . '</h3><p><label for="letterrip-progress">';
		/* translators: 1: messages accepted for delivery, 2: initial audience count. */
		$out .= esc_html( sprintf( __( 'Sent %1$d of %2$d', 'letterrip' ), $sent, $total ) );
		$out .= '</label><br><progress id="letterrip-progress" max="' . max( 1, $total ) . '" value="' . min( $sent, max( 1, $total ) ) . '"></progress></p>';
		$out .= '<p><a href="' . esc_url(
			LetterRip_Admin::url(
				array(
					'nl' => 'preview',
					'id' => $id,
				)
			)
		) . '">' . esc_html__( 'Refresh progress', 'letterrip' ) . '</a></p>';
		$out .= self::form( 'send_state', $id, $paused ? __( 'Resume sending', 'letterrip' ) : __( 'Pause sending', 'letterrip' ), $paused ? 'resume' : 'pause' );
		if ( ! $paused ) {
			$out .= self::form( 'send', $id, __( 'Continue sending now', 'letterrip' ) );
		}
		return $out;
	}

	private static function form( $action, $id, $label, $state = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. wp_nonce_field( LetterRip_Actions::nonce_name( $action ), '_wpnonce', false, false )
			. '<input type="hidden" name="action" value="letterrip_newsletter_' . esc_attr( $action ) . '">'
			. '<input type="hidden" name="id" value="' . (int) $id . '">'
			. '<input type="hidden" name="state" value="' . esc_attr( $state ) . '">'
			. '<p><button class="button" type="submit">' . esc_html( $label ) . '</button></p></form>';
	}
}
