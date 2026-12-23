<?php
/**
 * HTML designs for campaign emails. Text starters and confirmation emails use
 * their own rendering paths.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Email_Layout {

	const DEFAULT_LAYOUT = 'journal';
	const BULLETIN       = 'bulletin';
	const CONTENT_WIDTH  = 568;
	const SERIF          = 'Georgia,Times New Roman,serif';
	const SANS           = 'Arial,Helvetica,sans-serif';
	const MONO           = 'Courier New,monospace';

	public static function labels() {
		return array(
			self::DEFAULT_LAYOUT => __( 'Journal', 'letterrip' ),
			self::BULLETIN       => __( 'Bulletin', 'letterrip' ),
			'letter'             => __( 'Letter', 'letterrip' ),
			'card'               => __( 'Card', 'letterrip' ),
			'dispatch'           => __( 'Dispatch', 'letterrip' ),
			'ledger'             => __( 'Ledger', 'letterrip' ),
			'night-edition'      => __( 'Night Edition', 'letterrip' ),
			'program'            => __( 'Program', 'letterrip' ),
			'field-notes'        => __( 'Field Notes', 'letterrip' ),
			'postcard'           => __( 'Postcard', 'letterrip' ),
		);
	}

	public static function clean( $layout ) {
		$legacy = array(
			'club-journal'        => self::DEFAULT_LAYOUT,
			'tournament-bulletin' => self::BULLETIN,
			'club-letter'         => 'letter',
			'match-card'          => 'card',
			'club-ledger'         => 'ledger',
			'tournament-program'  => 'program',
		);
		if ( ! is_string( $layout ) ) {
			return self::DEFAULT_LAYOUT;
		}
		$layout = $legacy[ $layout ] ?? $layout;
		return '' === $layout || isset( self::designs()[ $layout ] ) ? $layout : self::DEFAULT_LAYOUT;
	}

	/** Canvas, paper, body text, link, footer background, and heading font. */
	private static function designs() {
		return array(
			self::DEFAULT_LAYOUT => array( '#f3f1eb', '#fbf9f3', '#565d5f', '#594019', '#eae7de', self::SERIF ),
			self::BULLETIN       => array( '#e7eef1', '#ffffff', '#142a3b', '#125863', '#eaf3f2', self::SANS ),
			'letter'             => array( '#eceff1', '#ffffff', '#222a31', '#374c66', '#f0f3f7', self::SERIF ),
			'card'               => array( '#f2e6ec', '#ffffff', '#2e1926', '#77234c', '#f8edf3', self::SANS ),
			'dispatch'           => array( '#e6edff', '#ffffff', '#121f43', '#203f9f', '#edf1fc', self::SANS ),
			'ledger'             => array( '#e6ede7', '#f9fcf8', '#172c20', '#285738', '#e9f0e9', self::MONO ),
			'night-edition'      => array( '#13131a', '#232130', '#f3edf9', '#dec3fb', '#2c2538', self::SERIF ),
			'program'            => array( '#f9ede3', '#fffdf8', '#371c13', '#923717', '#f8e9db', self::SERIF ),
			'field-notes'        => array( '#e8eee8', '#ffffff', '#20382d', '#28604e', '#eff5f0', self::SERIF ),
			'postcard'           => array( '#ebe9f3', '#fffefd', '#251c45', '#594085', '#f0ebf7', self::SANS ),
		);
	}

	public static function clean_footer( $html ) {
		return wp_kses(
			$html,
			array(
				'p'      => array(),
				'br'     => array(),
				'strong' => array(),
				'b'      => array(),
				'em'     => array(),
				'i'      => array(),
				'a'      => array(
					'href'  => true,
					'title' => true,
				),
			)
		);
	}

	/** Inline styles are the default. The media query only enhances narrow screens. */
	public static function render( $layout, $site, $subject, $body, $footer, $pixel = '' ) {
		$layout = self::clean( $layout ) ?: self::DEFAULT_LAYOUT;
		list( $canvas, $paper, $ink, $link, $footer_bg, $heading ) = self::designs()[ $layout ];
		$font   = self::SANS;
		$lang   = esc_attr( str_replace( '_', '-', get_bloginfo( 'language' ) ) );
		$site   = esc_html( $site );
		$title  = esc_html( wp_strip_all_tags( $subject ) );
		$header = self::header( $layout, $site, $title, $heading );
		$body   = self::style_content( $body, $link, $heading, $paper );
		$footer = self::style_content( $footer, $link, $heading, $paper );

		ob_start();
		require LETTERRIP_PATH . 'templates/email-layout.php';
		return ob_get_clean();
	}

	/** Each masthead keeps one reading order and one headline at every width. */
	private static function header( $layout, $site, $title, $font ) {
		$headline = '<h1 class="rn-title" style="margin:0;font-family:' . $font . ';font-size:44px;line-height:1.1;overflow-wrap:anywhere;">' . $title . '</h1>';
		$brand    = '<p style="margin:0;font-family:' . self::SANS . ';font-size:14px;line-height:1.4;font-weight:bold;">' . $site . '</p>';
		$gap      = '<div style="height:15px;font-size:0;line-height:0;">&nbsp;</div>';

		switch ( $layout ) {
			case self::BULLETIN:
				$mark   = '<table role="presentation" cellspacing="0" cellpadding="0" aria-hidden="true"><tr>'
					. '<td width="9" height="9" bgcolor="#91cdbf" style="font-size:0;line-height:0;">&nbsp;</td><td width="9" bgcolor="#324f5d" style="font-size:0;line-height:0;">&nbsp;</td></tr><tr>'
					. '<td width="9" height="9" bgcolor="#324f5d" style="font-size:0;line-height:0;">&nbsp;</td><td width="9" bgcolor="#91cdbf" style="font-size:0;line-height:0;">&nbsp;</td></tr></table>';
				$lockup = '<table role="presentation" cellspacing="0" cellpadding="0"><tr><td valign="middle">' . $mark
					. '</td><td valign="middle" style="padding-left:8px;color:#b9e4da;">' . $brand . '</td></tr></table>';
				return self::header_row( '#122a3a', '#ffffff', 'left', 'padding:24px 36px 29px;border-bottom:5px solid #91cdbf;', $lockup . $gap . $headline );

			case 'letter':
				return self::header_row( '#ffffff', '#222a31', 'left', 'padding:34px 36px 12px;border-top:2px solid #798da6;', $headline . $gap . '<div style="color:#374c66;">' . $brand . '</div>' );

			case 'card':
				$card = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#4f1f39"><tr><td align="center" style="padding:25px 18px;border:3px double #d397b2;color:#ffffff;">' . $brand . $gap . $headline . '</td></tr></table>';
				return self::header_row( '#ffffff', '#2e1926', 'center', 'padding:22px 36px 0;', $card );

			case 'dispatch':
				return self::header_row( '#203f9f', '#ffffff', 'left', 'padding:24px 36px 26px;border-left:9px solid #91aafb;', '<div style="letter-spacing:1.2px;text-transform:uppercase;">' . $brand . '</div>' . $gap . $headline );

			case 'ledger':
				$ledger = '<p style="margin:0 0 17px;padding-bottom:10px;border-bottom:1px solid #7d9b85;font: bold 14px/1.4 ' . self::MONO . ';text-transform:uppercase;">' . $site . '</p>';
				return self::header_row( '#f9fcf8', '#172c20', 'left', 'padding:25px 36px 14px;border-top:6px double #426c51;border-bottom:1px solid #7d9b85;', $ledger . $headline );

			case 'night-edition':
				$signature = '<div style="margin-top:18px;color:#dec3fb;">' . $brand . '</div>';
				return self::header_row( '#232130', '#f3edf9', 'center', 'padding:40px 36px 20px;border-top:3px solid #c6a0eb;', $headline . $signature );

			case 'program':
				$banner = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" bgcolor="#682b16" style="padding:10px 13px;color:#ffffff;">' . $brand
					. '</td></tr><tr><td align="center" bgcolor="#f0d7b4" style="padding:21px 14px;color:#371c13;">' . $headline . '</td></tr></table>';
				return self::header_row( '#fffdf8', '#371c13', 'center', 'padding:20px 36px 0;', $banner );

			case 'field-notes':
				$note = '<div style="border-left:4px solid #4a8267;padding-left:16px;color:#20382d;">' . $brand . $gap . $headline . '</div>';
				return self::header_row( '#eff5f0', '#20382d', 'left', 'padding:23px 36px 24px;', $note );

			case 'postcard':
				return self::header_row( '#e5daf5', '#251c45', 'right', 'padding:27px 36px 30px;border-right:10px solid #7256a0;', $headline . $gap . $brand );

			default:
				$masthead      = '<p style="margin:0 0 17px;font-family:' . self::SERIF . ';font-size:19px;font-weight:bold;">' . $site . '</p>';
				$rule          = '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td height="1" bgcolor="#cca054" style="font-size:0;line-height:0;">&nbsp;</td></tr></table>';
				$journal_title = '<div style="margin-top:24px;color:#000000;">' . $headline . '</div>';
				return self::header_row( '#fbf9f3', '#565d5f', 'center', 'padding:23px 36px 0;border-top:5px solid #cca054;', $masthead . $rule . $journal_title );
		}
	}

	private static function header_row( $background, $ink, $align, $style, $html ) {
		return '<tr><td class="rn-inset rn-email-header" align="' . $align . '" bgcolor="' . $background
			. '" style="color:' . $ink . ';font-family:' . self::SANS . ';' . $style . '">' . $html . '</td></tr>';
	}

	/** Expand the caption markup inserted by Add Media without running arbitrary shortcodes. */
	public static function captions( $html ) {
		return preg_replace_callback(
			'/' . get_shortcode_regex( array( 'caption', 'wp_caption' ) ) . '/s',
			static function ( $match ) {
				if ( '[' === $match[1] && ']' === ( $match[6] ?? '' ) ) {
					return substr( $match[0], 1, -1 );
				}
				return wp_kses_post( img_caption_shortcode( shortcode_parse_atts( $match[3] ), ( $match[5] ?? '' ) ) );
			},
			$html
		);
	}

	private static function content_styles( $link, $heading ) {
		return array(
			'A'          => 'color:' . $link . ';text-decoration:underline;',
			'P'          => 'margin:0 0 14px;',
			'UL'         => 'margin:0 0 16px;padding-left:24px;',
			'OL'         => 'margin:0 0 16px;padding-left:24px;',
			'H1'         => 'margin:18px 0 8px;font: bold 26px/1.2 ' . $heading . ';',
			'H2'         => 'margin:18px 0 8px;font: bold 26px/1.2 ' . $heading . ';',
			'H3'         => 'margin:16px 0 6px;font: bold 21px/1.25 ' . $heading . ';',
			'FIGCAPTION' => 'margin:6px 0 14px;font-size:13px;line-height:1.45;',
		);
	}

	public static function editor_css( $layout ) {
		$css = 'img {max-width:100%;height:auto;}';
		if ( '' === $layout ) {
			return $css;
		}
		$design = self::designs()[ self::clean( $layout ) ];
		foreach ( self::content_styles( $design[3], $design[5] ) as $tag => $style ) {
			$css .= 'body.mce-content-body ' . strtolower( $tag ) . '{' . $style . '}';
		}
		return $css;
	}

	public static function footer_link_color( $layout ) {
		$layout = self::clean( $layout );
		return '' === $layout ? '#475569' : self::designs()[ $layout ][3];
	}

	private static function style_content( $html, $link, $heading, $paper ) {
		$styles = self::content_styles( $link, $heading );
		$tags   = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$tag   = $tags->get_tag();
			$style = (string) $tags->get_attribute( 'style' );
			if ( 'IMG' === $tag ) {
				self::style_image( $tags, $style );
			} elseif ( $tags->has_class( 'wp-caption' ) ) {
				$alignment = self::alignment( $tags );
				$max_width = in_array( $alignment, array( 'left', 'right' ), true ) ? '220px' : '100%';
				$tags->set_attribute( 'style', rtrim( $style, '; ' ) . ';' . self::placement( $alignment ) . 'max-width:' . $max_width . ';font-size:13px;line-height:1.45;' );
			} elseif ( $tags->has_class( 'letterrip-button' ) ) {
				$tags->set_attribute( 'bgcolor', $link );
				$tags->set_attribute( 'style', $style . ';background-color:' . $link . ';' );
			} elseif ( $tags->has_class( 'letterrip-button-link' ) ) {
				$tags->set_attribute( 'style', $style . ';color:' . $paper . ';' );
			} elseif ( isset( $styles[ $tag ] ) ) {
				$tags->set_attribute( 'style', $styles[ $tag ] . $style );
			}
		}
		return $tags->get_updated_html();
	}

	private static function alignment( \WP_HTML_Tag_Processor $tags ) {
		foreach ( array( 'left', 'right', 'center' ) as $side ) {
			if ( $tags->has_class( 'align' . $side ) ) {
				return $side;
			}
		}
		return 'none';
	}

	private static function placement( $align ) {
		return array(
			'none'   => 'display:block;margin:0 0 16px;',
			'center' => 'display:block;margin:0 auto 16px;',
			'left'   => 'display:block;float:left;margin:0 16px 12px 0;',
			'right'  => 'display:block;float:right;margin:0 0 12px 16px;',
		)[ $align ];
	}

	private static function style_image( \WP_HTML_Tag_Processor $tags, $style ) {
		$width     = filter_var( $tags->get_attribute( 'width' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		$align     = self::alignment( $tags );
		$max_width = in_array( $align, array( 'left', 'right' ), true ) ? 220 : self::CONTENT_WIDTH;
		if ( $width ) {
			$width = min( $width, $max_width );
			$tags->set_attribute( 'width', (string) $width );
			$style = rtrim( $style, '; ' ) . ';width:' . $width . 'px;';
		} elseif ( 220 === $max_width ) {
			$style = rtrim( $style, '; ' ) . ';width:220px;';
		}
		$tags->remove_attribute( 'height' );
		$tags->remove_attribute( 'loading' );
		$tags->set_attribute( 'style', ltrim( rtrim( $style, '; ' ) . ';' . self::placement( $align ) . 'max-width:100%;height:auto;border:0;', ';' ) );
	}
}
