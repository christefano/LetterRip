<?php
/** Site-scoped text fields, subscriber values, and archived handle backfill. */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Custom_Fields {
	const DEFINITIONS = 'letterrip_custom_field_definitions';
	const CORE_LABELS = 'letterrip_custom_core_labels';
	const REQUIRED = 'letterrip_custom_required_fields';
	const VALUE_PREFIX = 'letterrip_custom_values_';
	const ARCHIVE_PREFIX = 'letterrip_custom_archive_';
	const DELETED_LEGACY = 'letterrip_custom_legacy_deleted';
	const BACKFILL = 'letterrip_custom_backfill_cursor';
	const DEFAULTS = array( 'chesscom_username' => 'Chess.com username', 'lichess_username' => 'Lichess username' );
	const LOCK = 'custom_fields';

	/** Private, non-autoloaded options bypass WordPress caches during transactions. */
	private static function read( $name, array $default = array() ) {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name ) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Could not read newsletter custom fields.' );
		}
		return null === $value ? $default : (array) maybe_unserialize( $value );
	}

	private static function write( $name, array $value ) {
		global $wpdb;
		return false !== $wpdb->query(
			$wpdb->prepare( "INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $wpdb->options, $name, maybe_serialize( $value ) )
		);
	}

	public static function definitions() {
		return self::read( self::DEFINITIONS, self::DEFAULTS );
	}

	public static function core_labels() {
		return array_replace( LetterRip_Subscriber_Form::default_labels(), self::read( self::CORE_LABELS ) );
	}

	public static function required_fields() {
		return array( 'email' => true ) + self::read( self::REQUIRED );
	}

	private static function save_requirement( $key, $required ) {
		if ( null === $required || 'email' === $key ) {
			return true;
		}
		$fields = self::read( self::REQUIRED );
		$updated = $fields;
		if ( $required ) {
			$updated[ $key ] = true;
		} else {
			unset( $updated[ $key ] );
		}
		return $updated === $fields || self::write( self::REQUIRED, $updated );
	}

	/** Run multi-row changes on transactional tables, with one writer per site. */
	public static function change( callable $callback, $failure, array $tables = array() ) {
		global $wpdb;
		if ( ! LetterRip_Lock::acquire( self::LOCK, 2 ) ) {
			return $failure;
		}
		$started = false;
		try {
			foreach ( array_merge( array( $wpdb->options ), $tables ) as $table ) {
				$info = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), ARRAY_A );
				if ( 'innodb' !== strtolower( $info['Engine'] ?? '' ) ) {
					return $failure;
				}
			}
			$started = false !== $wpdb->query( 'START TRANSACTION' );
			if ( ! $started ) {
				return $failure;
			}
			$result = $callback();
			if ( $failure === $result ) {
				return $failure;
			}
			if ( ! LetterRip_Lock::owns( self::LOCK ) || false === $wpdb->query( 'COMMIT' ) ) {
				return $failure;
			}
			$started = false;
			return $result;
		} catch ( \RuntimeException $e ) {
			return $failure;
		} finally {
			if ( $started ) {
				$wpdb->query( 'ROLLBACK' );
			}
			LetterRip_Lock::release( self::LOCK );
		}
	}

	public static function valid_label( $label ) {
		return is_string( $label ) && '' !== sanitize_text_field( $label );
	}

	public static function save_definition( $key, $label, $existing = false, $required = null ) {
		$core = in_array( $key, LetterRip_Subscriber_Form::EDITABLE_LABELS, true );
		if ( ! ( $core ? $existing : LetterRip_Field_Validation::valid_key( $key ) ) || ! self::valid_label( $label ) ) {
			return false;
		}
		return self::change(
			static function () use ( $key, $label, $existing, $core, $required ) {
				$label = sanitize_text_field( $label );
				if ( $core ) {
					$labels = self::read( self::CORE_LABELS );
					$labels[ $key ] = $label;
					return self::write( self::CORE_LABELS, $labels ) && self::save_requirement( $key, $required );
				}
				$defs = self::definitions();
				if ( $existing !== isset( $defs[ $key ] ) ) {
					return false;
				}
				$defs[ $key ] = $label;
				return self::write( self::DEFINITIONS, $defs ) && self::save_requirement( $key, $required );
			},
			false
		);
	}

	public static function delete_definition( $key ) {
		return self::change(
			static function () use ( $key ) {
				global $wpdb;
				$defs = self::definitions();
				if ( ! LetterRip_Field_Validation::valid_key( $key ) || isset( LetterRip_Subscriber_Form::default_labels()[ $key ] ) || ! isset( $defs[ $key ] ) ) {
					return false;
				}
				$after = 0;
				do {
					$rows = $wpdb->get_results(
						$wpdb->prepare(
							'SELECT option_id, option_name, option_value FROM %i WHERE option_id > %d AND (option_name LIKE %s OR option_name LIKE %s) ORDER BY option_id LIMIT 250',
							$wpdb->options,
							$after,
							$wpdb->esc_like( self::VALUE_PREFIX ) . '%',
							$wpdb->esc_like( self::ARCHIVE_PREFIX ) . '%'
						),
						ARRAY_A
					);
					if ( $wpdb->last_error ) {
						return false;
					}
					foreach ( $rows as $row ) {
						$after = (int) $row['option_id'];
						$values = (array) maybe_unserialize( $row['option_value'] );
						if ( array_key_exists( $key, $values ) ) {
							unset( $values[ $key ] );
							if ( ! self::write( $row['option_name'], $values ) ) {
								return false;
							}
						}
					}
				} while ( count( $rows ) === 250 );
				if ( isset( self::DEFAULTS[ $key ] ) ) {
					$deleted = self::read( self::DELETED_LEGACY );
					$deleted[ $key ] = true;
					if ( ! self::write( self::DELETED_LEGACY, $deleted ) ) {
						return false;
					}
				}
				unset( $defs[ $key ] );
				return self::write( self::DEFINITIONS, $defs ) && self::save_requirement( $key, false );
			},
			false
		);
	}

	public static function archive_option( $email ) {
		return self::ARCHIVE_PREFIX . hash( 'sha256', LetterRip_Rules::normalize_email( $email ) );
	}

	private static function legacy_values( array $row, array $defs ) {
		$defs = array_diff_key( array_intersect_key( $defs, self::DEFAULTS ), self::read( self::DELETED_LEGACY ) );
		if ( ! $defs || ! LetterRip_Legacy::state() || empty( $row['email'] ) ) {
			return array();
		}
		$archive = LetterRip_Legacy::archived_profile( $row['email'] );
		if ( is_wp_error( $archive ) ) {
			throw new \RuntimeException( 'Could not read archived newsletter custom fields.' );
		}
		if ( ! $archive ) {
			return array();
		}
		// Require the archived owner even when a materialized copy is already available.
		$copy = array_intersect_key( self::read( self::archive_option( $row['email'] ) ), $defs );
		return LetterRip_Field_Validation::merge_legacy( $row, $archive, $copy, $defs );
	}

	public static function inherited_signature( array $row, $key, $value ) {
		return hash_hmac( 'sha256', wp_json_encode( array( (int) $row['id'], $row['email'], $key, $value ) ), wp_salt( 'nonce' ) );
	}

	public static function values( array $row, array $defs, &$inherited = null ) {
		$inherited = array();
		if ( ! $defs || empty( $row['id'] ) ) {
			return array();
		}
		$explicit = array_intersect_key( self::read( self::VALUE_PREFIX . (int) $row['id'] ), $defs );
		$inherited = self::legacy_values( $row, array_diff_key( $defs, $explicit ) );
		return $explicit + $inherited;
	}

	/** The values saved for one subscriber, without inherited ones. */
	public static function stored( $id ) {
		return self::read( self::VALUE_PREFIX . (int) $id );
	}

	/** Replace every value saved for one subscriber. */
	public static function store( $id, array $values ) {
		return self::write( self::VALUE_PREFIX . (int) $id, $values );
	}

	private static function save_values( $id, array $values ) {
		$name = self::VALUE_PREFIX . (int) $id;
		$old = self::read( $name );
		$result = array_map( 'sanitize_text_field', $values ) + $old;
		return $result === $old || self::write( $name, $result );
	}

	public static function add_subscriber( array $fields, $values, $status, $source ) {
		if ( array() === $values ) {
			return LetterRip_Subscribers::add( $fields, $status, $source );
		}
		return self::change(
			static function () use ( $fields, $values, $status, $source ) {
				if ( ! LetterRip_Field_Validation::valid_values( $values, self::definitions() ) ) {
					return 0;
				}
				$id = LetterRip_Subscribers::add( $fields, $status, $source );
				return $id <= 0 || self::save_values( $id, $values ) ? $id : 0;
			},
			0,
			array( LetterRip_Subscribers::table() )
		);
	}

	public static function update_subscriber( $id, array $fields, $values, $original_email, array $signatures = array(), $merge = false ) {
		if ( ! $merge && array() === $values && '' === $original_email ) {
			return LetterRip_Subscribers::update( $id, $fields );
		}
		return self::change(
			static function () use ( $id, $fields, $values, $original_email, $signatures, $merge ) {
				global $wpdb;
				$defs = self::definitions();
				$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', LetterRip_Subscribers::table(), $id ), ARRAY_A );
				if ( $wpdb->last_error ) {
					return 'subscriber_save_failed';
				}
				if ( ! $row ) {
					return 'subscriber_missing';
				}
				if ( $row['email'] !== $original_email || ! LetterRip_Field_Validation::valid_values( $values, $defs ) ) {
					return 'subscriber_save_failed';
				}
				if ( $merge ) {
					// Keep values omitted from Add Subscriber and apply tags to the locked row.
					$fields = array_filter( $fields, static function ( $value ) { return '' !== sanitize_text_field( $value ); } ) + $row;
					$fields['email'] = $row['email'];
					$fields['tags'] = LetterRip_Rules::normalize_tags( $row['tags'] . ',' . $fields['tags'] );
				}
				$explicit = self::read( self::VALUE_PREFIX . (int) $id );
				$inherited = self::legacy_values( $row, array_diff_key( $defs, $explicit ) );
				// An unchanged inherited value keeps its provenance. Clearing it is an explicit edit.
				foreach ( $values as $key => $value ) {
					$value = sanitize_text_field( $value );
					$signature = $signatures[ $key ] ?? '';
					if ( ( isset( $inherited[ $key ] ) && $inherited[ $key ] === $value )
						|| ( '' === $value && ! isset( $explicit[ $key ] ) && ! isset( $inherited[ $key ] ) )
						|| ( is_string( $signature ) && '' !== $signature && hash_equals( self::inherited_signature( $row, $key, $value ), $signature ) ) ) {
						unset( $values[ $key ] );
					}
				}
				$code = LetterRip_Subscribers::update( $id, $fields );
				if ( 0 !== strpos( $code, 'subscriber_saved' ) ) {
					return $code;
				}
				return self::save_values( $id, $values ) ? $code : 'subscriber_save_failed';
			},
			'subscriber_save_failed',
			array( LetterRip_Subscribers::table() )
		);
	}

	/** Copy one batch, retaining ownership by normalized address rather than subscriber ID. */
	public static function backfill() {
		if ( ! LetterRip_Legacy::state() ) {
			return true;
		}
		return self::change(
			static function () {
				global $wpdb;
				$progress = self::read( self::BACKFILL );
				if ( ! empty( $progress['done'] ) ) {
					return true;
				}
				$after = $progress['after'] ?? 0;
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, email FROM %i WHERE id > %d ORDER BY id LIMIT 100', LetterRip_Subscribers::table(), $after ), ARRAY_A );
				if ( $wpdb->last_error ) {
					return false;
				}
				$defs = self::definitions();
				foreach ( $rows as $row ) {
					$after = (int) $row['id'];
					$values = self::legacy_values( $row, $defs );
					if ( $values && ! self::write( self::archive_option( $row['email'] ), $values ) ) {
						return false;
					}
				}
				return self::write( self::BACKFILL, array( 'after' => $after, 'done' => count( $rows ) < 100 ) );
			},
			false
		);
	}
}
