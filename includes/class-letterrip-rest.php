<?php
/**
 * Subscriber REST API: add, update, and unsubscribe contacts from other software.
 * Adding runs the signup form's own path, so an opted-out or bounced address is
 * never subscribed again without a confirmation from its inbox. See docs/SPEC.md.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Rest {

	const ROUTE_NAMESPACE = 'letterrip/v1';
	const SOURCE          = 'rest_api';
	/** Requests one account may make in one window. */
	const RATE_LIMIT  = 60;
	const RATE_WINDOW = MINUTE_IN_SECONDS;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		$text   = array( 'type' => 'string' );
		$fields = array(
			'first_name'    => $text,
			'last_name'     => $text,
			'phone'         => $text,
			'tags'          => array(
				'type'  => 'array',
				'items' => $text,
			),
			'custom_fields' => array(
				'type'                 => 'object',
				'additionalProperties' => $text,
			),
		);
		$email  = array(
			'type'   => 'string',
			'format' => 'email',
		);
		$id     = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		self::route( '/subscribers', 'POST', 'add', array( 'email' => $email + array( 'required' => true ) ) + $fields );
		self::route( '/subscribers/unsubscribe', 'POST', 'unsubscribe', array( 'email' => $email, 'id' => $id ) );
		self::route( '/subscribers/(?P<id>[0-9]+)', 'POST, PUT, PATCH', 'update', array( 'id' => $id, 'email' => $email ) + $fields );
	}

	private static function route( $path, $methods, $handler, array $args ) {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			$path,
			array(
				'methods'             => $methods,
				'permission_callback' => array( __CLASS__, 'permitted' ),
				'args'                => $args,
				'callback'            => static function ( $request ) use ( $handler ) {
					$wait = self::throttled();
					return $wait ? $wait : call_user_func( array( __CLASS__, $handler ), $request );
				},
			)
		);
	}

	public static function permitted() {
		/**
		 * The capability an account needs to use the subscriber REST API.
		 *
		 * @param string $capability Default manage_options.
		 */
		if ( current_user_can( (string) apply_filters( 'letterrip_rest_capability', LetterRip_Actions::CAP ) ) ) {
			return true;
		}
		return new \WP_Error( 'letterrip_forbidden', __( 'This account can’t manage subscribers.', 'letterrip' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/** Count this request against the account. A 429 response once the window is full, otherwise null. */
	private static function throttled() {
		$scope = 'rest_' . get_current_user_id();
		$key   = 'letterrip_' . $scope;
		$left  = self::RATE_WINDOW;
		// The lock keeps parallel requests from reading the same count.
		$locked = LetterRip_Lock::acquire( $scope, 2 );
		if ( $locked ) {
			$window = get_transient( $key );
			$window = is_array( $window ) && $window['until'] > time() ? $window : array(
				'until' => time() + self::RATE_WINDOW,
				'count' => 0,
			);
			$left   = max( 1, $window['until'] - time() );
			$full   = $window['count'] >= self::RATE_LIMIT;
			if ( ! $full ) {
				++$window['count'];
				set_transient( $key, $window, $left );
			}
			LetterRip_Lock::release( $scope );
			if ( ! $full ) {
				return null;
			}
		}
		$response = rest_convert_error_to_response( self::error( 'rate_limited', __( 'Too many requests. Wait and try again.', 'letterrip' ), 429 ) );
		$response->header( 'Retry-After', (string) $left );
		return $response;
	}

	private static function error( $code, $message, $status ) {
		return new \WP_Error( 'letterrip_' . $code, $message, array( 'status' => $status ) );
	}

	/** Text fields and tags from the request. Only the ones that were sent. */
	private static function fields( $request ) {
		$out = array();
		foreach ( array_keys( LetterRip_Signup_Rules::optional_fields() ) as $key ) {
			if ( null !== $request[ $key ] ) {
				$out[ $key ] = $request[ $key ];
			}
		}
		if ( null !== $request['tags'] ) {
			$out['tags'] = implode( ',', array_map( 'sanitize_text_field', $request['tags'] ) );
		}
		return $out;
	}

	/** Custom field values from the request, or an error for a field the site does not have. */
	private static function values( $request ) {
		$values = (array) $request['custom_fields'];
		return LetterRip_Field_Validation::valid_values( $values, LetterRip_Custom_Fields::definitions() )
			? $values
			: self::error( 'unknown_field', __( 'A custom field in the request does not exist on this site.', 'letterrip' ), 400 );
	}

	/** What a caller may see. Built key by key, so the token and the note never leave the site. */
	private static function shape( array $row ) {
		return array(
			'id'            => (int) $row['id'],
			'email'         => $row['email'],
			'first_name'    => $row['first_name'],
			'last_name'     => $row['last_name'],
			'phone'         => $row['phone'],
			'tags'          => LetterRip_Rules::tag_list( $row['tags'] ),
			'custom_fields' => (object) LetterRip_Custom_Fields::values( $row, LetterRip_Custom_Fields::definitions() ),
			'status'        => $row['status'],
		);
	}

	private static function answer( $result, $id, $status = 200 ) {
		return new \WP_REST_Response(
			array(
				'result'     => $result,
				'subscriber' => self::shape( LetterRip_Subscribers::get( $id ) ),
			),
			$status
		);
	}

	public static function add( $request ) {
		$email  = LetterRip_Rules::normalize_email( $request['email'] );
		$values = self::values( $request );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		if ( '' === $email ) {
			return self::error( 'invalid_email', __( 'The email address is not valid.', 'letterrip' ), 400 );
		}
		$fields         = array( 'email' => $email ) + self::fields( $request );
		$fields['tags'] = LetterRip_Settings::signup_tag() . ',' . ( $fields['tags'] ?? '' );
		$done           = LetterRip_Signup::subscribe( $fields, $values, self::SOURCE );
		$row            = $done['id'] ? LetterRip_Subscribers::get( $done['id'] ) : null;
		if ( ! $row ) {
			return self::error( 'not_saved', __( 'The subscriber could not be saved.', 'letterrip' ), 500 );
		}
		if ( LetterRip_Rules::STATUS_BOUNCED === $row['status'] ) {
			return self::error( 'bounced', __( 'That address has bounced. It was not subscribed, and no email was sent.', 'letterrip' ), 409 );
		}
		$new = in_array( $done['plan'], array( 'create', 'create_subscribed' ), true );
		if ( LetterRip_Rules::STATUS_SUBSCRIBED === $row['status'] ) {
			$result = 'none' === $done['plan'] ? 'already_subscribed' : 'subscribed';
		} else {
			$result = $done['mailed'] ? 'confirmation_sent' : 'confirmation_pending';
		}
		return self::answer( $result, $done['id'], $new ? 201 : 200 );
	}

	public static function update( $request ) {
		$row = LetterRip_Subscribers::get( $request['id'] );
		if ( ! $row ) {
			return self::missing();
		}
		if ( null !== $request['email'] && LetterRip_Rules::normalize_email( $request['email'] ) !== $row['email'] ) {
			return self::error( 'email_locked', __( 'The API can’t change an email address. The subscriber changes it on the preferences page.', 'letterrip' ), 400 );
		}
		$values = self::values( $request );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		$code = LetterRip_Custom_Fields::update_subscriber( (int) $row['id'], self::fields( $request ) + $row, $values, $row['email'] );
		if ( 0 !== strpos( $code, 'subscriber_saved' ) ) {
			return self::error( 'not_saved', __( 'The subscriber could not be saved.', 'letterrip' ), 500 );
		}
		return self::answer( 'updated', (int) $row['id'] );
	}

	public static function unsubscribe( $request ) {
		if ( ( null === $request['email'] ) === ( null === $request['id'] ) ) {
			return self::error( 'invalid_request', __( 'Send either an email or an id.', 'letterrip' ), 400 );
		}
		$row = null !== $request['id'] ? LetterRip_Subscribers::get( $request['id'] ) : LetterRip_Subscribers::find_by_email( LetterRip_Rules::normalize_email( $request['email'] ) );
		if ( ! $row ) {
			return self::missing();
		}
		if ( 'unsubscribed' !== LetterRip_Unsubscribe::process( $row['token'] ) ) {
			return self::error( 'not_saved', __( 'The subscriber could not be saved.', 'letterrip' ), 500 );
		}
		return self::answer( 'unsubscribed', (int) $row['id'] );
	}

	private static function missing() {
		return self::error( 'not_found', __( 'That subscriber was not found.', 'letterrip' ), 404 );
	}
}
