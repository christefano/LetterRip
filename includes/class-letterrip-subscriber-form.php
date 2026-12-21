<?php
/**
 * The subscriber fields shared by the Add and Edit forms. The Tags field uses
 * WordPress's own tag suggest script (tags-suggest, built on jQuery UI
 * Autocomplete), the same one the post Tags box uses. Only the source of the
 * suggestions is ours: the tags already on the list.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Subscriber_Form {
	const EDITABLE_LABELS = array( 'email', 'first_name', 'last_name', 'phone' );

	public static function default_labels() {
		return array(
			'email'      => __( 'Email address', 'letterrip' ),
			'first_name' => __( 'First name', 'letterrip' ),
			'last_name'  => __( 'Last name', 'letterrip' ),
			'phone'      => __( 'Phone number', 'letterrip' ),
			'note'       => __( 'Note', 'letterrip' ),
			'tags'       => __( 'Tags (comma list)', 'letterrip' ),
			'consent'    => __( 'Consent', 'letterrip' ),
		);
	}

	/** Editable subscriber record keys and labels. Consent is handled by the Add form. */
	public static function fields() {
		$labels = LetterRip_Custom_Fields::core_labels();
		return array(
			'email'      => array( $labels['email'], 'email' ),
			'first_name' => array( $labels['first_name'], 'text' ),
			'last_name'  => array( $labels['last_name'], 'text' ),
			'phone'      => array( $labels['phone'], 'text' ),
			'note'       => array( $labels['note'], 'textarea' ),
			'tags'       => array( $labels['tags'], 'tags' ),
		);
	}

	/** Table rows for every field. $v holds the current values. */
	public static function rows( array $v = array() ) {
		$required = LetterRip_Custom_Fields::required_fields();
		if ( count( $required ) > 1 ) {
			LetterRip_Field_Validation::enqueue();
		}
		foreach ( self::fields() as $key => $f ) {
			$val = isset( $v[ $key ] ) ? (string) $v[ $key ] : '';
			$label = isset( $required[ $key ] ) && 'email' !== $key ? LetterRip_Field_Validation::required_label( $f[0] ) : $f[0];
			echo '<tr><th scope="row"><label for="rn-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( 'textarea' === $f[1] ) {
				printf( '<textarea id="rn-%1$s" class="large-text" rows="3" name="%1$s">%2$s</textarea>', esc_attr( $key ), esc_textarea( $val ) );
			} else {
				printf(
					'<input id="rn-%1$s" class="regular-text%2$s" type="%3$s" name="%1$s" value="%4$s"%5$s>',
					esc_attr( $key ),
					'tags' === $f[1] ? ' letterrip-tags-input' : '',
					'tags' === $f[1] ? 'text' : esc_attr( $f[1] ),
					esc_attr( $val ),
					isset( $required[ $key ] ) ? ' required data-letterrip-required' : ( 'tags' === $f[1] ? ' autocomplete="off"' : '' )
				);
			}
			echo '</td></tr>';
		}
		$defs = LetterRip_Custom_Fields::definitions();
		$values = LetterRip_Custom_Fields::values( $v, $defs, $inherited );
		if ( ! empty( $v['id'] ) ) {
			echo '<tr hidden><td colspan="2"><input type="hidden" name="field_email" value="' . esc_attr( $v['email'] ) . '"></td></tr>';
		}
		foreach ( $defs as $key => $label ) {
			printf(
				'<tr><th scope="row"><label for="rn-custom-%1$s">%2$s</label></th><td><input id="rn-custom-%1$s" name="custom_fields[%1$s]" class="regular-text" type="text" value="%3$s"%4$s>',
				esc_attr( $key ),
				esc_html( isset( $required[ $key ] ) ? LetterRip_Field_Validation::required_label( $label ) : $label ),
				esc_attr( $values[ $key ] ?? '' ),
				isset( $required[ $key ] ) ? ' required data-letterrip-required' : ''
			);
			if ( isset( $inherited[ $key ] ) ) {
				echo '<input type="hidden" name="field_inherited[' . esc_attr( $key ) . ']" value="' . esc_attr( LetterRip_Custom_Fields::inherited_signature( $v, $key, $inherited[ $key ] ) ) . '">';
			}
			echo '</td></tr>';
		}
	}

	/** Load WordPress's tag suggest on the Tags input, fed with the tags already in use. */
	public static function enqueue() {
		wp_enqueue_script( 'tags-suggest' );
		$tags = array_keys( LetterRip_Subscribers::tag_counts() );
		wp_add_inline_script( 'tags-suggest', 'jQuery(function($){var tags=' . wp_json_encode( $tags ) . ';$(".letterrip-tags-input").wpTagsSuggest({minLength:1,source:function(request,response){var parts=request.term.split(/,\s*/),term=parts.pop().toLowerCase(),used=$.map(parts,function(t){return t.toLowerCase();}),out=[];$.each(tags,function(i,t){var l=t.toLowerCase();if(term!==""&&l.indexOf(term)!==-1&&$.inArray(l,used)===-1){out.push({id:i+1,name:t});}});response(out.slice(0,20));}});});' );
	}
}
