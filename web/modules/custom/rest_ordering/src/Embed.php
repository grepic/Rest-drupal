<?php
/**
 * Booking and ordering widgets placed on the page (OpenTable, Resy, Tock,
 * SevenRooms, Toast, Square, ChowNow, Olo). Only https addresses on these
 * services' own domains are framed, so an editor cannot embed another site.
 * Plain PHP, unit tested, shared with rest-drupal and mirrored in rest-next.
 *
 * @package Drupal\rest_ordering
 */

namespace Drupal\rest_ordering;

final class Embed {

	/** Registrable domain => service name. */
	public const HOSTS = array(
		'opentable.com'   => 'OpenTable',
		'resy.com'        => 'Resy',
		'exploretock.com' => 'Tock',
		'sevenrooms.com'  => 'SevenRooms',
		'toasttab.com'    => 'Toast',
		'square.site'     => 'Square',
		'squareup.com'    => 'Square',
		'chownow.com'     => 'ChowNow',
		'olo.com'         => 'Olo',
		'yelp.com'        => 'Yelp',
		'waitwhile.com'   => 'Waitwhile',
	);

	/** The service name for an embeddable address, or '' when it may not be framed. */
	public static function service( string $url ): string {
		$parts = self::parse( $url );
		if ( ! $parts || 'https' !== $parts['scheme'] || isset( $parts['user'] ) || isset( $parts['port'] ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] );
		foreach ( self::HOSTS as $domain => $name ) {
			if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * parse_url that refuses addresses with spaces, backslashes or control characters.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function parse( string $url ): ?array {
		if ( '' === $url || preg_match( '/[\s\\\\\x00-\x1f]/', $url ) ) {
			return null;
		}
		$p = parse_url( $url );
		if ( ! is_array( $p ) || empty( $p['scheme'] ) || empty( $p['host'] ) ) {
			return null;
		}
		$p['scheme'] = strtolower( $p['scheme'] );
		return $p;
	}
}
