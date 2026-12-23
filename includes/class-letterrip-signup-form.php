<?php
/**
 * The public signup form: one renderer for the block and the shortcode
 * [letterrip_signup]. The notification prints above the form.
 * Public text is third person or imperative.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Signup_Form {

	const SHORTCODE = 'letterrip_signup';
	const DEFAULT_INLINE = array( 'first_name', 'last_name' );
	const FIELD_SHORTCODE = 'letterrip_signup_field';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_fields' ) );
	}

	public static function register() {
		add_shortcode( 'letterrip_signup', array( __CLASS__, 'shortcode' ) );
		add_shortcode( self::FIELD_SHORTCODE, array( __CLASS__, 'field_shortcode' ) );
		register_block_type( LETTERRIP_PATH . 'block', array( 'render_callback' => array( __CLASS__, 'block' ) ) );
	}

	public static function editor_fields() {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'letterrip/signup' );
		if ( $type && $type->editor_script_handles ) {
			$fields = array(
				'standard' => self::standard_labels(),
				'custom'   => (object) LetterRip_Custom_Fields::definitions(),
				'required' => LetterRip_Custom_Fields::required_fields(),
			);
			$fields = wp_json_encode( $fields, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
			wp_add_inline_script( $type->editor_script_handles[0], 'window.letterripSignupFields = ' . $fields . ';', 'before' );
		}
	}

	/** [letterrip_signup_field name="first_name"] marks where one input goes inside [letterrip_signup]. */
	public static function field_shortcode( $atts ) {
		$name = sanitize_key( $atts['name'] ?? '' );
		return $name ? '<!--letterrip:' . $name . '-->' : '';
	}

	public static function shortcode( $atts, $content = '' ) {
		// Shortcodes need the same styles that WordPress loads for the signup block.
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'letterrip/signup' );
		if ( $type ) {
			foreach ( $type->style_handles as $handle ) {
				wp_enqueue_style( $handle );
			}
		}
		$atts = shortcode_atts(
			array(
				'first_name' => '',
				'last_name'  => '',
				'phone'      => '',
				'button'     => '',
				'tags'       => '',
				'layout'     => '',
				'fields'     => '',
				'topic_choices' => '',
				'consent'    => '',
				'redirect'   => '',
			),
			(array) $atts,
			self::SHORTCODE
		);
		$template = trim( (string) $content ) ? do_shortcode( shortcode_unautop( (string) $content ) ) : '';
		$order    = preg_match_all( '/<!--letterrip:([a-z0-9_]+)-->/', $template, $m ) ? $m[1] : self::keys( $atts['fields'] );
		$out      = LetterRip_Signup_Rules::normalize_atts( $atts );
		if ( $order ) {
			$out['order']         = $order;
			$out['fields']        = array_values( array_intersect( $order, array_keys( LetterRip_Signup_Rules::optional_fields() ) ) );
			$out['custom_fields'] = array_values( array_diff( $order, array_keys( self::standard_labels() ), array( 'button', 'topics', 'consent' ) ) );
		}
		if ( ! empty( $m[0] ) ) {
			$out['template'] = $template;
		}
		if ( 'inline' === $atts['layout'] ) {
			$out['labels_inside'] = true;
			$out['one_row']       = true;
		}
		$out['choices']  = LetterRip_Rules::normalize_tags( $atts['topic_choices'] );
		$out['consent']  = array_values( array_filter( array_map( 'trim', explode( '|', wp_strip_all_tags( $atts['consent'] ) ) ) ) );
		$out['redirect'] = wp_validate_redirect( esc_url_raw( $atts['redirect'] ), '' );
		return self::render( $out, 'shortcode' );
	}

	/** A comma list of field keys. */
	private static function keys( $list ) {
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', explode( ',', (string) $list ) ) ) ) );
	}

	/** The signed topic choices, consent wording, and destination a form carries. A changed value is ignored. */
	public static function form_options( array $request ) {
		$none = array(
			'choices'  => '',
			'consent'  => array(),
			'redirect' => '',
		);
		if ( ! isset( $request['rn_form'], $request['rn_form_signature'] ) || ! is_string( $request['rn_form'] ) || ! is_string( $request['rn_form_signature'] )
			|| ! hash_equals( self::field_signature( 'form:' . $request['rn_form'] ), $request['rn_form_signature'] ) ) {
			return $none;
		}
		$data = json_decode( $request['rn_form'], true );
		return is_array( $data ) ? array_merge( $none, $data ) : $none;
	}

	public static function block( $attributes ) {
		$attributes = (array) $attributes;
		$atts = LetterRip_Signup_Rules::normalize_atts( $attributes );
		$keys = isset( $attributes['custom_fields'] ) && is_array( $attributes['custom_fields'] ) ? $attributes['custom_fields'] : array();
		foreach ( array_keys( LetterRip_Custom_Fields::DEFAULTS ) as $key ) {
			if ( ! empty( $attributes[ $key ] ) && LetterRip_Signup_Rules::truthy( $attributes[ $key ] ) ) {
				$keys[] = $key;
			}
		}
		$atts['custom_fields'] = array_filter( $keys, array( LetterRip_Field_Validation::class, 'valid_key' ) );
		if ( isset( $attributes['field_rows'] ) && is_array( $attributes['field_rows'] ) ) {
			$atts['field_rows'] = $attributes['field_rows'];
		} else {
			// Earlier blocks selected fields for a single inline row.
			$keys = isset( $attributes['inline_fields'] ) && is_array( $attributes['inline_fields'] ) ? $attributes['inline_fields'] : self::DEFAULT_INLINE;
			$atts['field_rows'] = array_fill_keys( array_filter( $keys, 'is_string' ), 1 );
		}
		if ( isset( $attributes['button_field'] ) && is_string( $attributes['button_field'] ) ) {
			$atts['button_field'] = $attributes['button_field'];
		}
		return '<div ' . get_block_wrapper_attributes() . '>' . self::render( $atts, 'block' ) . '</div>';
	}

	private static function standard_labels() {
		$keys = array( 'email' => true ) + LetterRip_Signup_Rules::optional_fields();
		return array_intersect_key( LetterRip_Custom_Fields::core_labels(), $keys );
	}

	private static function selected_definitions( array $keys ) {
		$keys = array_filter( $keys, array( LetterRip_Field_Validation::class, 'valid_key' ) );
		return $keys ? array_intersect_key( LetterRip_Custom_Fields::definitions(), array_flip( $keys ) ) : array();
	}

	private static function field_signature( $fields ) {
		return hash_hmac( 'sha256', get_current_blog_id() . ':' . $fields, wp_salt( 'nonce' ) );
	}

	/** Guest forms can only submit fields selected in a rendered block. */
	/** The signed page and topics a form carries: array( post => int, tags => string ). A changed value is ignored. */
	public static function context( array $request ) {
		$none = array(
			'post' => 0,
			'tags' => '',
		);
		if ( ! isset( $request['rn_ctx'], $request['rn_ctx_signature'] ) || ! is_string( $request['rn_ctx'] ) || ! is_string( $request['rn_ctx_signature'] )
			|| ! hash_equals( self::field_signature( 'ctx:' . $request['rn_ctx'] ), $request['rn_ctx_signature'] ) ) {
			return $none;
		}
		$parts = explode( '|', $request['rn_ctx'], 2 );
		return array(
			'post' => absint( $parts[0] ),
			'tags' => LetterRip_Rules::normalize_tags( isset( $parts[1] ) ? $parts[1] : '' ),
		);
	}

	public static function submitted_values( array $request ) {
		if ( ! isset( $request['rn_fields'], $request['rn_fields_signature'], $request['custom_fields'] )
			|| ! is_string( $request['rn_fields'] ) || ! is_string( $request['rn_fields_signature'] ) || ! is_array( $request['custom_fields'] )
			|| ! hash_equals( self::field_signature( $request['rn_fields'] ), $request['rn_fields_signature'] ) ) {
			return array();
		}
		$definitions = self::selected_definitions( explode( ',', $request['rn_fields'] ) );
		$values = array_filter( array_intersect_key( $request['custom_fields'], $definitions ), 'is_string' );
		return array_filter( $values, static function ( $value ) { return '' !== sanitize_text_field( $value ); } );
	}

	/** The notification for a signup answer in the address, or ''. Only signup codes show on a public page. */
	public static function notice_html( array $get ) {
		$code = isset( $get[ LetterRip_Notices::PARAM ] ) ? sanitize_key( $get[ LetterRip_Notices::PARAM ] ) : '';
		if ( 0 !== strpos( $code, 'signup_' ) ) {
			return '';
		}
		$n = LetterRip_Notices::plain( $code );
		if ( ! $n ) {
			return '';
		}
		return '<div class="notice notice-' . esc_attr( $n['type'] ) . '" role="status"><p>' . esc_html( $n['text'] ) . '</p></div>';
	}

	public static function render( array $atts, $source ) {
		static $n = 0;
		++$n;
		$labels = self::standard_labels();
		$required = LetterRip_Custom_Fields::required_fields();
		if ( count( $required ) > 1 ) {
			LetterRip_Field_Validation::enqueue();
		}
		$out    = '<div' . ( 1 === $n ? ' id="letterrip-newsletter-signup"' : '' ) . ' class="letterrip-newsletter-signup">';
		$out   .= self::notice_html( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a message only, nothing is changed.
		$out   .= '<form class="letterrip-newsletter-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$out   .= '<input type="hidden" name="action" value="' . esc_attr( LetterRip_Signup::ACTION ) . '">';
		$out   .= '<input type="hidden" name="rn_source" value="' . esc_attr( $source ) . '">';
		if ( is_user_logged_in() ) {
			$out .= wp_nonce_field( LetterRip_Signup::NONCE, '_wpnonce', false, false );
		}
		$ctx = (int) get_the_ID() . '|' . ( isset( $atts['tags'] ) ? LetterRip_Rules::normalize_tags( $atts['tags'] ) : '' );
		if ( '0|' !== $ctx ) {
			$out .= '<input type="hidden" name="rn_ctx" value="' . esc_attr( $ctx ) . '">';
			$out .= '<input type="hidden" name="rn_ctx_signature" value="' . esc_attr( self::field_signature( 'ctx:' . $ctx ) ) . '">';
		}
		$options = array(
			'choices'  => $atts['choices'] ?? '',
			'consent'  => $atts['consent'] ?? array(),
			'redirect' => $atts['redirect'] ?? '',
		);
		if ( array_filter( $options ) ) {
			$json = wp_json_encode( $options );
			$out .= '<input type="hidden" name="rn_form" value="' . esc_attr( $json ) . '">';
			$out .= '<input type="hidden" name="rn_form_signature" value="' . esc_attr( self::field_signature( 'form:' . $json ) ) . '">';
		}
		$selected = array_fill_keys( $atts['custom_fields'] ?? array(), true );
		$custom = array_intersect_key( LetterRip_Custom_Fields::definitions(), $selected + $required );
		if ( $custom ) {
			$fields = implode( ',', array_keys( $custom ) );
			$out .= '<input type="hidden" name="rn_fields" value="' . esc_attr( $fields ) . '">';
			$out .= '<input type="hidden" name="rn_fields_signature" value="' . esc_attr( self::field_signature( $fields ) ) . '">';
		}
		$inside = ! empty( $atts['labels_inside'] );
		$inputs = array(
			'email' => self::input( 'rn-email-' . $n, 'email', $labels['email'], 'email', 'email', $inside, true ),
		);
		$kind = array(
			'first_name' => array( 'text', 'given-name' ),
			'last_name'  => array( 'text', 'family-name' ),
			'phone'      => array( 'tel', 'tel' ),
		);
		foreach ( array_intersect_key( $kind, array_fill_keys( $atts['fields'], true ) + $required ) as $key => $type ) {
			$inputs[ $key ] = self::input( 'rn-' . $key . '-' . $n, $key, $labels[ $key ], $type[0], $type[1], $inside, isset( $required[ $key ] ) );
		}
		foreach ( $custom as $key => $label ) {
			$inputs[ $key ] = self::input( 'rn-custom-' . $key . '-' . $n, 'custom_fields[' . $key . ']', $label, 'text', 'off', $inside, isset( $required[ $key ] ) );
		}
		if ( $options['choices'] ) {
			$boxes = '';
			foreach ( array_map( 'trim', explode( ',', $options['choices'] ) ) as $topic ) {
				$boxes .= '<label><input type="checkbox" name="rn_topics[]" value="' . esc_attr( $topic ) . '"> ' . esc_html( $topic ) . '</label> ';
			}
			$inputs['topics'] = '<fieldset class="letterrip-signup-topics"><legend>' . esc_html__( 'Topics', 'letterrip' ) . '</legend>' . $boxes . '</fieldset>';
		}
		if ( $options['consent'] ) {
			$boxes = '';
			foreach ( $options['consent'] as $i => $wording ) {
				$boxes .= '<p><label><input type="checkbox" name="rn_consent[]" value="' . (int) $i . '" required> ' . esc_html( $wording ) . '</label></p>';
			}
			$inputs['consent'] = '<div class="letterrip-signup-consent">' . $boxes . '</div>';
		}
		if ( ! empty( $atts['order'] ) ) {
			// Email, required fields, topics, and consent stay even when the list leaves them out.
			$listed = array_intersect_key( array_merge( array_flip( $atts['order'] ), $inputs ), $inputs, array_flip( $atts['order'] ) );
			if ( ! isset( $listed['email'] ) ) {
				$listed = array( 'email' => $inputs['email'] ) + $listed;
			}
			$inputs = $listed + $inputs;
		}
		if ( ! empty( $atts['one_row'] ) ) {
			$row                  = array_values( array_diff( array_keys( $inputs ), array( 'topics', 'consent' ) ) );
			$atts['field_rows']   = array_fill_keys( $row, 1 );
			// The button stays with the fields, not after the topic and consent boxes.
			$atts['button_field'] = end( $row );
		}
		$button = '<p class="letterrip-signup-button"><button type="submit">' . esc_html( $atts['button'] ) . '</button></p>';
		// A null target preserves the earlier automatic placement on the last row.
		$target = $atts['button_field'] ?? ( empty( $atts['button_inline'] ) ? '' : null );
		$inline = null === $target || isset( $inputs[ $target ] );
		if ( isset( $atts['template'] ) ) {
			$inline = true;
			$out   .= self::fill_template( $atts['template'], $inputs, $button );
		} else {
			$out .= self::render_rows( $inputs, $atts['field_rows'] ?? array(), $inline ? $button : '', $target );
		}
		$out .= '<div style="position:absolute;left:-9999px;" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'letterrip' ) . '<input type="text" name="' . esc_attr( LetterRip_Signup_Rules::HONEYPOT ) . '" tabindex="-1" autocomplete="off"></label></div>';
		$out .= $inline ? '' : $button;
		$out .= '</form></div>';
		return $out;
	}

	/** Put each input at its marker. Anything the author left out follows, with the button last. */
	private static function fill_template( $template, array $inputs, $button ) {
		$parts = $inputs + array( 'button' => $button );
		$used  = array();
		$html  = preg_replace_callback(
			'/<!--letterrip:([a-z0-9_]+)-->/',
			static function ( $m ) use ( $parts, &$used ) {
				if ( isset( $used[ $m[1] ] ) || ! isset( $parts[ $m[1] ] ) ) {
					return '';
				}
				$used[ $m[1] ] = true;
				return $parts[ $m[1] ];
			},
			$template
		);
		return '<div class="letterrip-signup-fields">' . $html . implode( '', array_diff_key( $parts, $used ) ) . '</div>';
	}

	/** Render numbered rows in order while keeping the positions of standalone fields. */
	private static function render_rows( array $inputs, array $field_rows, $inline_button, $target ) {
		$rows = array();
		foreach ( $inputs as $key => $input ) {
			$group = $field_rows[ $key ] ?? 0;
			$grouped = is_int( $group ) && $group > 0;
			$row = $grouped ? $group : $key;
			if ( ! isset( $rows[ $row ] ) ) {
				$rows[ $row ] = array( '', $grouped );
			}
			$rows[ $row ][0] .= $input;
			if ( $key === $target ) {
				$rows[ $row ][0] .= $inline_button;
				$rows[ $row ][1] = true;
			}
		}
		$order = array_keys( $rows );
		$numbered = array_filter( $order, 'is_int' );
		sort( $numbered, SORT_NUMERIC );
		$index = 0;
		foreach ( $order as $position => $row ) {
			if ( is_int( $row ) ) {
				$order[ $position ] = $numbered[ $index++ ];
			}
		}
		if ( null === $target ) {
			$last = end( $order );
			$rows[ $last ][0] .= $inline_button;
			$rows[ $last ][1] = true;
		}
		$out = '<div class="letterrip-signup-fields">';
		foreach ( $order as $row ) {
			list( $html, $is_inline ) = $rows[ $row ];
			$out .= $is_inline ? '<div class="letterrip-signup-inline">' . $html . '</div>' : $html;
		}
		return $out . '</div>';
	}

	private static function input( $id, $name, $label, $type, $autocomplete, $inside, $required = false ) {
		if ( $required && 'email' !== $name ) {
			$label = LetterRip_Field_Validation::required_label( $label );
		}
		return '<p class="letterrip-signup-field"><label for="' . esc_attr( $id ) . '"' . ( $inside ? ' class="letterrip-signup-label-hidden"' : '' ) . '>' . esc_html( $label ) . '</label>'
			. ( $inside ? '' : '<br>' ) . '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" autocomplete="' . esc_attr( $autocomplete ) . '"'
			. ( $inside ? ' placeholder="' . esc_attr( $label ) . '"' : '' ) . ( $required ? ' required data-letterrip-required' : '' ) . '></p>';
	}

}
