<?php
/**
 * Pre-send checks for one issue. Pure about the issue text (check()), plus the
 * panel shown above the Send button. Unresolved merge tags and broken links
 * block a send. A missing alt text is only a warning.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Presend {

	const MERGE_TAGS = array( 'first_name', 'last_name', 'unsubscribe_url', 'confirm_url', 'preferences_url', 'years_subscribed' );

	/** The merge tags a message may carry. Later features add their own through the filter. @return string[] */
	public static function known_tags() {
		return (array) apply_filters( 'letterrip_merge_tags', self::MERGE_TAGS );
	}

	/**
	 * Problems in the subject and body.
	 *
	 * @return array<int, array{kind: string, level: string, excerpt: string, index: int, where: string, tag: string}> Level is "block" or "warn".
	 */
	public static function check( array $row ) {
		$out   = array();
		$known = self::known_tags();
		foreach ( array(
			'subject' => (string) ( $row['subject'] ?? '' ),
			'body'    => (string) ( $row['body'] ?? '' ),
		) as $where => $text ) {
			if ( preg_match_all( '/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $text, $m ) ) {
				foreach ( array_unique( $m[1] ) as $tag ) {
					if ( ! in_array( $tag, $known, true ) ) {
						$out[] = array(
							'kind'    => 'tag',
							'level'   => 'block',
							'excerpt' => '{' . $tag . '}',
							'index'   => 0,
							'where'   => $where,
							'tag'     => $tag,
						);
					}
				}
			}
		}
		$body = (string) ( $row['body'] ?? '' );
		if ( preg_match_all( '/<a\b[^>]*>/i', $body, $m ) ) {
			foreach ( $m[0] as $i => $tag_html ) {
				if ( ! preg_match( '/\shref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag_html, $h ) ) {
					continue; // An anchor with no href is a target, not a link.
				}
				$href = trim( html_entity_decode( '' !== $h[1] ? $h[1] : ( $h[2] ?? '' ), ENT_QUOTES, 'UTF-8' ) );
				if ( self::bad_href( $href ) ) {
					$out[] = array(
						'kind'    => 'link',
						'level'   => 'block',
						'excerpt' => '' === $href ? __( '(empty link)', 'letterrip' ) : mb_substr( $href, 0, 80 ),
						'index'   => $i,
						'where'   => 'body',
						'tag'     => '',
					);
				}
			}
		}
		if ( preg_match_all( '/<img\b[^>]*>/i', $body, $m ) ) {
			foreach ( $m[0] as $i => $img ) {
				if ( ! preg_match( '/\salt\s*=\s*(?:"([^"]*[^"\s][^"]*)"|\'([^\']*[^\'\s][^\']*)\')/i', $img ) ) {
					preg_match( '/\ssrc\s*=\s*["\']([^"\']*)["\']/i', $img, $s );
					$out[] = array(
						'kind'    => 'image',
						'level'   => 'warn',
						'excerpt' => isset( $s[1] ) ? wp_basename( $s[1] ) : __( '(no source)', 'letterrip' ),
						'index'   => $i,
						'where'   => 'body',
						'tag'     => '',
					);
				}
			}
		}
		return $out;
	}

	/** True for an empty link, "#", or a scheme other than http, https, and mailto. A merge tag link is checked as a tag. */
	public static function bad_href( $href ) {
		$href = trim( (string) $href );
		if ( '' === $href || '#' === $href ) {
			return true;
		}
		if ( 0 === strpos( $href, '{' ) ) {
			return false;
		}
		if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $href, $m ) ) {
			return ! in_array( strtolower( $m[1] ), array( 'http', 'https', 'mailto' ), true );
		}
		return false;
	}

	/** True when any problem stops a send. */
	public static function blocks( array $problems ) {
		foreach ( $problems as $p ) {
			if ( 'block' === $p['level'] ) {
				return true;
			}
		}
		return false;
	}

	/** Counts of the addresses an issue leaves out. @return array<string, int|string> */
	public static function left_out( array $row ) {
		$status = LetterRip_Subscribers::count_by_status();
		$all    = (int) $status[ LetterRip_Rules::STATUS_SUBSCRIBED ];
		$tag    = (string) ( $row['target_tag'] ?? '' );
		$skip   = (string) ( $row['exclude_tag'] ?? '' );
		return array(
			'unsubscribed' => (int) $status[ LetterRip_Rules::STATUS_UNSUBSCRIBED ],
			'bounced'      => (int) $status[ LetterRip_Rules::STATUS_BOUNCED ],
			'pending'      => (int) $status[ LetterRip_Rules::STATUS_PENDING ],
			'imported'     => (int) $status[ LetterRip_Rules::STATUS_IMPORTED ],
			'missing_tag'  => '' === $tag ? 0 : $all - LetterRip_Subscribers::count_subscribed( $tag ),
			'carrying_tag' => '' === $skip ? 0 : $all - LetterRip_Subscribers::count_subscribed( '', $skip ),
			'paused'       => LetterRip_Subscribers::count_subscribed( $tag, $skip ) - LetterRip_Subscribers::count_receiving( $tag, $skip ),
			'tag'          => $tag,
			'except_tag'   => $skip,
		);
	}

	/** The panel above the Send button. Echo-ready, escaped. */
	public static function panel_html( array $row ) {
		$problems = self::check( $row );
		$html     = '<div id="letterrip-presend" style="max-width:680px;margin:16px 0;"><h3>' . esc_html__( 'Checks before sending', 'letterrip' ) . '</h3>';
		$count    = in_array( $row['status'], array( 'draft', 'scheduled' ), true ) ? LetterRip_Batch::recipient_count( (string) $row['target_tag'], (string) ( $row['exclude_tag'] ?? '' ) ) : (int) $row['recipient_count'];
		$html    .= '<p>' . esc_html( sprintf( /* translators: %d: subscribers */ _n( 'Recipients: %d subscriber.', 'Recipients: %d subscribers.', $count, 'letterrip' ), $count ) );
		if ( 'scheduled' === $row['status'] && ! empty( $row['send_at'] ) ) {
			$html .= ' ' . esc_html( sprintf( /* translators: %s: date and time with time zone */ __( 'Scheduled for %s.', 'letterrip' ), LetterRip_Schedule::label( $row['send_at'] ) ) );
		}
		$html .= '</p>';
		if ( ! $problems ) {
			$html .= '<p>' . esc_html__( 'No problems found in the subject, links, or images.', 'letterrip' ) . '</p>';
		} else {
			$blocked = self::blocks( $problems );
			$html   .= '<div class="notice notice-' . ( $blocked ? 'error' : 'warning' ) . ' inline"><p>' . esc_html( $blocked ? __( 'Fix these problems before sending.', 'letterrip' ) : __( 'These do not stop a send.', 'letterrip' ) ) . '</p></div><ol>';
			foreach ( $problems as $n => $p ) {
				$html .= '<li>' . esc_html( self::describe( $p ) ) . ' ';
				if ( 'draft' === $row['status'] ) {
					$html .= '<a href="' . esc_url(
						LetterRip_Admin::url(
							array(
								'tab'     => 'newsletters',
								'nl'      => 'edit',
								'id'      => (int) $row['id'],
								'problem' => $n,
							)
						)
					) . '">' . esc_html__( 'Edit newsletter', 'letterrip' ) . '</a>';
				}
				$html .= '</li>';
			}
			$html .= '</ol>';
		}
		$html .= self::left_out_html( $row ) . '</div>';
		return $html;
	}

	public static function describe( array $p ) {
		switch ( $p['kind'] ) {
			case 'tag':
				/* translators: 1: merge tag, 2: subject or message */
				return sprintf( __( 'Unknown merge tag %1$s in the %2$s.', 'letterrip' ), $p['excerpt'], 'subject' === $p['where'] ? __( 'subject', 'letterrip' ) : __( 'message', 'letterrip' ) );
			case 'link':
				/* translators: %s: the link address */
				return sprintf( __( 'Broken link: %s', 'letterrip' ), $p['excerpt'] );
			default:
				/* translators: %s: image file name */
				return sprintf( __( 'Image without alt text: %s', 'letterrip' ), $p['excerpt'] );
		}
	}

	protected static function left_out_html( array $row ) {
		$c    = self::left_out( $row );
		$list = '';
		$link = static function ( $args, $text ) {
			return '<a href="' . esc_url( LetterRip_Admin::url( array_merge( array( 'tab' => 'subscribers' ), $args ) ) ) . '">' . esc_html( $text ) . '</a>';
		};
		foreach ( array(
			'unsubscribed' => __( 'Unsubscribed', 'letterrip' ),
			'bounced'      => __( 'Bounced', 'letterrip' ),
			'pending'      => __( 'Pending confirmation', 'letterrip' ),
			'imported'     => __( 'Imported without consent', 'letterrip' ),
		) as $status => $label ) {
			$list .= '<li>' . $link( array( 'status' => $status ), $label ) . ': ' . (int) $c[ $status ] . '</li>';
		}
		if ( '' !== $c['tag'] ) {
			/* translators: %s: tag */
			$list .= '<li>' . $link( array( 'status' => 'subscribed' ), sprintf( __( 'Subscribed, missing the tag %s', 'letterrip' ), $c['tag'] ) ) . ': ' . (int) $c['missing_tag'] . '</li>';
		}
		if ( '' !== $c['except_tag'] ) {
			/* translators: %s: tag */
			$list .= '<li>' . $link(
				array(
					'status' => 'subscribed',
					'tag'    => $c['except_tag'],
				),
				/* translators: %s: tag */
				sprintf( __( 'Subscribed, carrying the tag %s', 'letterrip' ), $c['except_tag'] )
			) . ': ' . (int) $c['carrying_tag'] . '</li>';
		}
		$list .= '<li>' . esc_html__( 'Paused delivery', 'letterrip' ) . ': ' . (int) $c['paused'] . '</li>';
		return '<h4>' . esc_html__( 'Left out of this send', 'letterrip' ) . '</h4><ul style="list-style:disc;margin-left:20px;">' . $list . '</ul>';
	}
}
