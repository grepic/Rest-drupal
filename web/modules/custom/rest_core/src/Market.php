<?php
/**
 * Market defaults: currency, allergen system, clock and language.
 * Plain PHP, unit tested, shared with rest-drupal and rest-next.
 *
 * @package Drupal\rest_core
 */

namespace Drupal\rest_core;

final class Market {

	public const MARKETS = array(
		'us' => array(
			'currency'  => 'USD',
			'allergens' => 'us',
			'clock'     => 12,
			'locale'    => 'en_US',
		),
		'eu' => array(
			'currency'  => 'EUR',
			'allergens' => 'eu',
			'clock'     => 24,
			'locale'    => 'en_GB',
		),
		'cz' => array(
			'currency'  => 'CZK',
			'allergens' => 'eu',
			'clock'     => 24,
			'locale'    => 'cs_CZ',
		),
	);

	/** @return array{currency:string,allergens:string,clock:int,locale:string} */
	public static function get( string $code ): array {
		return self::MARKETS[ $code ] ?? self::MARKETS['us'];
	}

	/** "$18", "18.50", "$1,290" -> "18.00", "18.50", "1290.00"; "" when there is no number. */
	public static function price_number( string $price ): string {
		$p = preg_replace( '/[^\d.,]/', '', $price );
		if ( '' === $p ) {
			return '';
		}
		if ( preg_match( '/,\d{2}$/', $p ) && ! str_contains( $p, '.' ) ) {
			$p = str_replace( ',', '.', $p );
		}
		$p = str_replace( ',', '', $p );
		return is_numeric( $p ) ? number_format( (float) $p, 2, '.', '' ) : '';
	}
}
