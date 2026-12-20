<?php
/**
 * Newsletter helpers (pure PHP, unit tested, shared with the other templates):
 * list definitions and signed confirm/unsubscribe tokens.
 *
 * @package Drupal\rest_newsletter
 */

namespace Drupal\rest_newsletter;

final class Newsletter {

	/**
	 * Lists from "key | Label" lines.
	 *
	 * @return array<string,string>
	 */
	public static function lists( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$key   = preg_replace( '/[^a-z0-9_-]/', '', strtolower( $parts[0] ) );
			if ( '' !== $key ) {
				$out[ $key ] = $parts[1] ?? $parts[0];
			}
		}
		return $out;
	}

	/** Keeps only known list keys. */
	public static function pick( array $wanted, array $lists ): array {
		return array_values( array_intersect( array_map( 'strval', $wanted ), array_keys( $lists ) ) );
	}

	public static function token( string $action, string $email, string $secret ): string {
		return substr( hash_hmac( 'sha256', $action . '|' . strtolower( $email ), $secret ), 0, 32 );
	}

	public static function verify( string $action, string $email, string $token, string $secret ): bool {
		return '' !== $token && hash_equals( self::token( $action, $email, $secret ), $token );
	}
}
