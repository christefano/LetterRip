<?php
/**
 * The block composer. Blocks are saved as JSON next to the message, and each save
 * turns them into the HTML in the body column, so everything that sends or checks a
 * newsletter reads the body as before. See docs/SPEC.md.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Blocks {

	const MAX     = 60;
	const ALIGN   = array( 'left', 'center', 'right' );
	const URL_TAG = '/\A\{(?:unsubscribe_url|confirm_url|preferences_url)\}\z/';

	public static function types() {
		return array(
			'text'   => __( 'Text', 'letterrip' ),
			'button' => __( 'Button', 'letterrip' ),
			'posts'  => __( 'Posts', 'letterrip' ),
			'events' => __( 'Events', 'letterrip' ),
			'rss'    => __( 'RSS feed', 'letterrip' ),
			'social' => __( 'Social links', 'letterrip' ),
			'footer' => __( 'Footer text', 'letterrip' ),
		);
	}

	private static function networks() {
		return array(
			'website'   => __( 'Website', 'letterrip' ),
			'facebook'  => 'Facebook',
			'instagram' => 'Instagram',
			'youtube'   => 'YouTube',
			'x'         => 'X',
			'bluesky'   => 'Bluesky',
			'mastodon'  => 'Mastodon',
			'linkedin'  => 'LinkedIn',
			'tiktok'    => 'TikTok',
			'discord'   => 'Discord',
		);
	}

	/** Every setting a block type has, with its starting value. */
	private static function defaults( $type ) {
		$all = array(
			'text'   => array( 'html' => '' ),
			'button' => array(
				'label' => '',
				'url'   => '',
				'align' => 'left',
			),
			'posts'  => array(
				'heading' => __( 'New on the site', 'letterrip' ),
				'count'   => 5,
				'days'    => 30,
			),
			'events' => array(
				'heading' => __( 'Coming up', 'letterrip' ),
				'count'   => 5,
				'days'    => 30,
			),
			'rss'    => array(
				'heading' => '',
				'url'     => '',
				'count'   => 5,
			),
			'social' => array_fill_keys( array_keys( self::networks() ), '' ),
			'footer' => array( 'html' => '' ),
		);
		return $all[ $type ];
	}

	/** Saved blocks as a list. Empty for an HTML draft. */
	public static function decode( $json ) {
		$blocks = json_decode( (string) $json, true );
		return is_array( $blocks ) ? array_values( array_filter( $blocks, 'is_array' ) ) : array();
	}

	/** An HTML message as one text block, for the switch from the standard editor. */
	public static function from_html( $html ) {
		return '' === trim( (string) $html ) ? array() : array(
			array(
				'type' => 'text',
				'html' => wpautop( (string) $html ),
			),
		);
	}

	/** Keep known blocks and settings only. @return array[] */
	public static function clean( $json ) {
		$out = array();
		foreach ( self::decode( $json ) as $block ) {
			$type = isset( $block['type'] ) && is_string( $block['type'] ) ? $block['type'] : '';
			if ( ! isset( self::types()[ $type ] ) || count( $out ) >= self::MAX ) {
				continue;
			}
			$clean = array( 'type' => $type );
			foreach ( self::defaults( $type ) as $key => $default ) {
				$value         = isset( $block[ $key ] ) && is_scalar( $block[ $key ] ) ? (string) $block[ $key ] : (string) $default;
				$clean[ $key ] = self::clean_value( $type, $key, $value );
			}
			$out[] = $clean;
		}
		return $out;
	}

	private static function clean_value( $type, $key, $value ) {
		if ( 'html' === $key ) {
			return 'footer' === $type ? LetterRip_Email_Layout::clean_footer( $value ) : LetterRip_Store::clean_body( $value );
		}
		if ( 'count' === $key ) {
			return min( 20, max( 1, (int) $value ) );
		}
		if ( 'days' === $key ) {
			return min( 365, max( 1, (int) $value ) );
		}
		if ( 'align' === $key ) {
			return in_array( $value, self::ALIGN, true ) ? $value : 'left';
		}
		if ( 'label' === $key || 'heading' === $key ) {
			return sanitize_text_field( $value );
		}
		$value = trim( $value ); // Every other setting is an address.
		if ( 'button' === $type && preg_match( self::URL_TAG, $value ) ) {
			return $value;
		}
		return esc_url_raw( $value, 'button' === $type ? array( 'http', 'https', 'mailto' ) : array( 'http', 'https' ) );
	}

	/**
	 * Turn blocks into the message HTML.
	 *
	 * @param array[] $blocks Cleaned blocks. A feed block gets its items, for a later save that can't read the feed.
	 * @param array[] $before The blocks saved last time.
	 * @param bool    $failed Set to true when a feed could not be read.
	 */
	public static function render( array &$blocks, array $before = array(), &$failed = false ) {
		$out = array();
		foreach ( $blocks as &$block ) {
			switch ( $block['type'] ) {
				case 'text':
					$html = wpautop( $block['html'] );
					break;
				case 'footer':
					$html = '' === trim( $block['html'] ) ? '' : '<div style="font-size:13px;line-height:1.55;">' . wpautop( $block['html'] ) . '</div>';
					break;
				case 'button':
					$html = self::button( $block );
					break;
				case 'social':
					$html = self::social( $block );
					break;
				case 'posts':
					$html = self::items( $block['heading'], LetterRip_Content::posts( $block['count'], $block['days'] ) );
					break;
				case 'events':
					$html = self::items( $block['heading'], LetterRip_Content::events( $block['count'], $block['days'] ) );
					break;
				default:
					$html = self::feed( $block, $before, $failed );
			}
			$out[] = trim( $html );
		}
		unset( $block );
		return implode( "\n\n", array_filter( $out, 'strlen' ) );
	}

	private static function items( $heading, array $items ) {
		if ( ! $items ) {
			return '';
		}
		return ( '' === $heading ? '' : '<h2>' . esc_html( $heading ) . "</h2>\n" ) . implode( "\n", array_map( array( LetterRip_Content::class, 'item_html' ), $items ) );
	}

	private static function feed( array &$block, array $before, &$failed ) {
		$block['items'] = '';
		if ( '' === $block['url'] ) {
			return '';
		}
		$items = LetterRip_Content::feed( $block['url'], $block['count'] );
		if ( is_wp_error( $items ) ) {
			$failed = true;
			foreach ( $before as $old ) {
				if ( 'rss' === ( $old['type'] ?? '' ) && $block['url'] === ( $old['url'] ?? '' ) ) {
					$block['items'] = (string) ( $old['items'] ?? '' );
				}
			}
		} else {
			// Text from another site must not fill in a reader's personal links.
			$block['items'] = str_replace( '{', '&#123;', self::items( '', $items ) );
		}
		return '' === $block['items'] || '' === $block['heading'] ? $block['items'] : '<h2>' . esc_html( $block['heading'] ) . "</h2>\n" . $block['items'];
	}

	/** A table cell holds the color, because some mail programs ignore padding on a link. The layout sets its own colors on top. */
	private static function button( array $block ) {
		if ( '' === $block['label'] || '' === $block['url'] ) {
			return '';
		}
		$url = preg_match( self::URL_TAG, $block['url'] ) ? $block['url'] : esc_url( $block['url'], array( 'http', 'https', 'mailto' ) );
		return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="' . esc_attr( $block['align'] ) . '" style="padding:4px 0 18px;">'
			. '<table role="presentation" cellspacing="0" cellpadding="0"><tr><td class="letterrip-button" bgcolor="#1e3a5f" style="padding:12px 22px;border-radius:4px;background-color:#1e3a5f;">'
			. '<a class="letterrip-button-link" href="' . $url . '" style="color:#ffffff;font-weight:bold;text-decoration:none;">' . esc_html( $block['label'] ) . '</a>'
			. '</td></tr></table></td></tr></table>';
	}

	private static function social( array $block ) {
		$links = array();
		foreach ( self::networks() as $key => $label ) {
			if ( '' !== $block[ $key ] ) {
				$links[] = '<a href="' . esc_url( $block[ $key ] ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		return $links ? '<p>' . implode( ' | ', $links ) . '</p>' : '';
	}

	/** One line for each block, for the compare screen. */
	public static function summary( $json ) {
		$lines = array();
		foreach ( self::decode( $json ) as $block ) {
			$type = $block['type'] ?? '';
			unset( $block['type'], $block['items'] );
			$lines[] = ( self::types()[ $type ] ?? $type ) . ': ' . implode( ', ', array_filter( array_map( static function ( $value ) { return trim( wp_strip_all_tags( (string) $value ) ); }, $block ), 'strlen' ) );
		}
		return implode( "\n", $lines );
	}

	private static function input( $type, $key, $label, $value, $more = '' ) {
		return '<p><label>' . esc_html( $label ) . '<br><input type="' . esc_attr( $type ) . '" class="' . ( 'number' === $type ? 'small-text' : 'regular-text' ) . '" data-key="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '"' . $more . '></label></p>';
	}

	/** The settings of one block. Escaped. */
	private static function settings_html( $type, array $data ) {
		if ( 'text' === $type || 'footer' === $type ) {
			return '<textarea class="letterrip-block-editor" data-key="html" rows="' . ( 'text' === $type ? 10 : 4 ) . '" aria-label="' . esc_attr( self::types()[ $type ] ) . '">' . esc_textarea( wpautop( $data['html'] ) ) . '</textarea>';
		}
		if ( 'button' === $type ) {
			$names = array(
				'left'   => __( 'Left', 'letterrip' ),
				'center' => __( 'Center', 'letterrip' ),
				'right'  => __( 'Right', 'letterrip' ),
			);
			$out   = self::input( 'text', 'label', __( 'Button text', 'letterrip' ), $data['label'], ' required' )
				. self::input( 'text', 'url', __( 'Link', 'letterrip' ), $data['url'], ' required inputmode="url" placeholder="https://"' )
				. '<p><label>' . esc_html__( 'Alignment', 'letterrip' ) . '<br><select data-key="align">';
			foreach ( $names as $value => $label ) {
				$out .= '<option value="' . esc_attr( $value ) . '"' . selected( $data['align'], $value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			return $out . '</select></label></p>';
		}
		if ( 'social' === $type ) {
			$out = '<p class="description">' . esc_html__( 'Enter the addresses to show. Blank ones are left out.', 'letterrip' ) . '</p><div class="letterrip-block-grid">';
			foreach ( self::networks() as $key => $label ) {
				$out .= self::input( 'url', $key, $label, $data[ $key ], ' placeholder="https://"' );
			}
			return $out . '</div>';
		}
		$out = self::input( 'text', 'heading', __( 'Heading (optional)', 'letterrip' ), $data['heading'] );
		if ( 'rss' === $type ) {
			$out .= self::input( 'url', 'url', __( 'Feed address', 'letterrip' ), $data['url'], ' required placeholder="https://"' );
		}
		$out .= self::input( 'number', 'count', __( 'Number of items', 'letterrip' ), $data['count'], ' min="1" max="20"' );
		if ( 'rss' !== $type ) {
			$out .= self::input( 'number', 'days', 'posts' === $type ? __( 'Days to look back', 'letterrip' ) : __( 'Days to look ahead', 'letterrip' ), $data['days'], ' min="1" max="365"' );
		}
		return $out . '<p class="description">' . esc_html__( 'The list is updated each time you save.', 'letterrip' ) . '</p>';
	}

	private static function block_html( $type, array $data = array() ) {
		$label = self::types()[ $type ];
		$out   = '<li class="letterrip-block" data-type="' . esc_attr( $type ) . '"><div class="letterrip-block-bar"><span class="letterrip-block-handle dashicons dashicons-move" aria-hidden="true"></span><strong>' . esc_html( $label ) . '</strong><span class="letterrip-block-buttons">';
		foreach ( array(
			'up'     => __( 'Move up', 'letterrip' ),
			'down'   => __( 'Move down', 'letterrip' ),
			'remove' => __( 'Remove', 'letterrip' ),
		) as $do => $text ) {
			$out .= '<button type="button" class="button button-small" data-do="' . esc_attr( $do ) . '" aria-label="' . esc_attr( $text . ': ' . $label ) . '">' . esc_html( $text ) . '</button> ';
		}
		return $out . '</span></div><div class="letterrip-block-settings">' . self::settings_html( $type, $data + self::defaults( $type ) ) . '</div></li>';
	}

	/** The composer inside the newsletter form. */
	public static function render_composer( array $blocks ) {
		wp_enqueue_media();
		wp_enqueue_editor();
		wp_enqueue_script( 'letterrip-composer', LETTERRIP_URL . 'assets/js/composer.js', array( 'jquery-ui-sortable', 'editor' ), filemtime( LETTERRIP_PATH . 'assets/js/composer.js' ), true );
		wp_enqueue_style( 'letterrip-composer', LETTERRIP_URL . 'assets/css/composer.css', array( 'dashicons' ), filemtime( LETTERRIP_PATH . 'assets/css/composer.css' ) );
		$settings = LetterRip_Screens::editor_settings( 'body', 10, false, true );
		$tinymce  = array( 'wpautop' => false ) + ( is_array( $settings['tinymce'] ) ? $settings['tinymce'] : array() );
		$html     = '';
		foreach ( $blocks as $block ) {
			$html .= self::block_html( $block['type'], $block );
		}
		/* translators: 1: position of the block, 2: number of blocks */
		$moved = __( 'Moved to position %1$s of %2$s.', 'letterrip' );
		echo '<div id="letterrip-composer" data-tinymce="' . esc_attr( wp_json_encode( $tinymce ) ) . '" data-moved="' . esc_attr( $moved ) . '" data-removed="' . esc_attr__( 'Block removed.', 'letterrip' ) . '">';
		echo '<textarea name="blocks" hidden>' . esc_textarea( wp_json_encode( $blocks ) ) . '</textarea>';
		echo '<ol class="letterrip-blocks">' . $html . '</ol>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in block_html().
		echo '<p class="letterrip-composer-status"><span role="status"></span> <button type="button" class="button-link" data-do="undo" hidden>' . esc_html__( 'Undo', 'letterrip' ) . '</button></p>';
		echo '<div class="letterrip-composer-add" role="group" aria-label="' . esc_attr__( 'Add a block', 'letterrip' ) . '"><strong>' . esc_html__( 'Add a block', 'letterrip' ) . '</strong> ';
		foreach ( self::types() as $type => $label ) {
			if ( 'events' === $type && ! LetterRip_Content::events_available() ) {
				continue;
			}
			echo '<button type="button" class="button" data-add="' . esc_attr( $type ) . '">' . esc_html( $label ) . '</button><template data-type="' . esc_attr( $type ) . '">' . self::block_html( $type ) . '</template> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in block_html().
		}
		echo '</div></div>';
	}

	/** The link between the two editors. */
	public static function switch_link( $id, $template, $composer ) {
		$url = LetterRip_Admin::url(
			array(
				'tab'      => 'newsletters',
				'nl'       => 'edit',
				'composer' => $composer ? 0 : 1,
			) + ( $id ? array( 'id' => (int) $id ) : array( 'template' => $template ) )
		);
		echo '<p><a href="' . esc_url( $url ) . '">' . esc_html( $composer ? __( 'Use the standard editor', 'letterrip' ) : __( 'Use the block composer', 'letterrip' ) ) . '</a> <span class="description">';
		echo esc_html( $composer ? __( 'Save your changes first. Saving in the standard editor turns the blocks into one HTML message.', 'letterrip' ) : __( 'Save your changes first. The message becomes a text block, and you can add buttons, posts, and feeds around it.', 'letterrip' ) );
		echo '</span></p>';
	}
}
