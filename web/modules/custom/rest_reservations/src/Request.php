<?php
/**
 * Validates a reservation or inquiry. Plain PHP with no WordPress calls, so
 * it is unit-tested on its own and shared with the Drupal starter.
 *
 * @package Drupal\rest_reservations
 */

namespace Drupal\rest_reservations;

final class Request {

	public const TYPES = array( 'table', 'voucher', 'rental', 'catering', 'apartment', 'other' );

	/** Minimum seconds between showing the form and sending it. */
	public const MIN_SECONDS = 3;

	/**
	 * @param array<string,mixed> $in      Raw input.
	 * @param int                 $now     Unix time.
	 * @param string              $today   Y-m-d in the venue's time zone.
	 * @return array{data: array<string,string>, errors: array<string,string>, spam: bool}
	 */
	public static function validate( array $in, int $now, string $today ): array {
		$s = static fn( string $k, int $max = 200 ): string => mb_substr( trim( preg_replace( '/\s+/u', ' ', (string) ( $in[ $k ] ?? '' ) ) ), 0, $max );

		$data = array(
			'type'    => in_array( $in['type'] ?? '', self::TYPES, true ) ? (string) $in['type'] : 'table',
			'name'    => $s( 'name', 120 ),
			'email'   => $s( 'email', 190 ),
			'phone'   => $s( 'phone', 40 ),
			'date'    => $s( 'date', 10 ),
			'time'    => $s( 'time', 5 ),
			'people'  => $s( 'people', 4 ),
			'venue'   => (string) max( 0, (int) ( $in['venue'] ?? 0 ) ),
			'item'    => (string) max( 0, (int) ( $in['item'] ?? 0 ) ),
			'message' => mb_substr( trim( (string) ( $in['message'] ?? '' ) ), 0, 2000 ),
			'consent' => empty( $in['consent'] ) ? '' : '1',
		);

		$errors = array();
		if ( '' === $data['name'] ) {
			$errors['name'] = 'name_required';
		}
		if ( ! filter_var( $data['email'], FILTER_VALIDATE_EMAIL ) ) {
			$errors['email'] = 'email_invalid';
		}
		if ( '' !== $data['phone'] && ! preg_match( '/^\+?[\d\s().\/-]{6,}$/', $data['phone'] ) ) {
			$errors['phone'] = 'phone_invalid';
		}
		$needs_date = in_array( $data['type'], array( 'table', 'rental', 'catering', 'apartment' ), true );
		if ( $needs_date ) {
			$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $data['date'] );
			if ( ! $d || $d->format( 'Y-m-d' ) !== $data['date'] ) {
				$errors['date'] = 'date_invalid';
			} elseif ( $data['date'] < $today ) {
				$errors['date'] = 'date_past';
			}
		}
		if ( 'table' === $data['type'] ) {
			if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $data['time'] ) ) {
				$errors['time'] = 'time_invalid';
			}
			$p = (int) $data['people'];
			if ( $p < 1 || $p > 200 ) {
				$errors['people'] = 'people_invalid';
			}
		}
		if ( '1' !== $data['consent'] ) {
			$errors['consent'] = 'consent_required';
		}

		// Honeypot and a minimum fill-in time stop most bots without a CAPTCHA.
		$started = (int) ( $in['started'] ?? 0 );
		$spam    = '' !== trim( (string) ( $in['website'] ?? '' ) ) || ( $started > 0 && $now - $started < self::MIN_SECONDS );

		return array(
			'data'   => $data,
			'errors' => $errors,
			'spam'   => $spam,
		);
	}
}
