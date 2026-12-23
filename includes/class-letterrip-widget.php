<?php
/**
 * Signup widgets for classic theme sidebars and footers.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Widget extends \WP_Widget {

	public function __construct() {
		parent::__construct( 'letterrip_signup', __( 'LetterRip newsletter signup', 'letterrip' ), array( 'description' => __( 'A signup form for the site newsletter.', 'letterrip' ) ) );
	}

	public static function register() {
		register_widget( __CLASS__ );
	}

	public function widget( $args, $instance ) {
		$compact = 'compact' === ( $instance['layout'] ?? 'full' );
		$atts    = LetterRip_Signup_Rules::normalize_atts(
			array(
				'first_name'    => ! $compact,
				'last_name'     => ! $compact,
				'labels_inside' => $compact,
			)
		);
		$atts['one_row'] = $compact;
		$type            = \WP_Block_Type_Registry::get_instance()->get_registered( 'letterrip/signup' );
		foreach ( $type ? $type->style_handles : array() as $handle ) {
			wp_enqueue_style( $handle );
		}
		$title = apply_filters( 'widget_title', $instance['title'] ?? '', $instance, $this->id_base );
		echo $args['before_widget'] . ( $title ? $args['before_title'] . esc_html( $title ) . $args['after_title'] : '' ) . LetterRip_Signup_Form::render( $atts, 'widget' ) . $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sidebar markup and render() escape their own values.
	}

	public function form( $instance ) {
		$layout = $instance['layout'] ?? 'full';
		printf( '<p><label for="%1$s">%2$s</label><input class="widefat" type="text" id="%1$s" name="%3$s" value="%4$s"></p>', esc_attr( $this->get_field_id( 'title' ) ), esc_html__( 'Title', 'letterrip' ), esc_attr( $this->get_field_name( 'title' ) ), esc_attr( $instance['title'] ?? '' ) );
		printf( '<p><label for="%1$s">%2$s</label><select class="widefat" id="%1$s" name="%3$s"><option value="full"%4$s>%5$s</option><option value="compact"%6$s>%7$s</option></select></p>', esc_attr( $this->get_field_id( 'layout' ) ), esc_html__( 'Layout', 'letterrip' ), esc_attr( $this->get_field_name( 'layout' ) ), selected( $layout, 'full', false ), esc_html__( 'Full (name and email)', 'letterrip' ), selected( $layout, 'compact', false ), esc_html__( 'Compact (email only)', 'letterrip' ) );
	}

	public function update( $new_instance, $old_instance ) {
		return array(
			'title'  => sanitize_text_field( $new_instance['title'] ?? '' ),
			'layout' => 'compact' === ( $new_instance['layout'] ?? '' ) ? 'compact' : 'full',
		);
	}
}
