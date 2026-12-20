<?php
/**
 * Turns opening hours written for people ("Po–Pá 11:00–23:00",
 * "Mon-Fri 11-23", "Denně 8:00–19:00") into schema.org
 * OpeningHoursSpecification. Plain PHP, unit tested, shared with rest-wordpress.
 *
 * @package Drupal\rest_seo
 */

namespace Drupal\rest_seo;

final class OpeningHours {

	private const DAYS = array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' );

	private const TOKENS = array(
		'po'        => 0,
		'pondeli'   => 0,
		'mo'        => 0,
		'mon'       => 0,
		'monday'    => 0,
		'ut'        => 1,
		'utery'     => 1,
		'tu'        => 1,
		'tue'       => 1,
		'tuesday'   => 1,
		'st'        => 2,
		'streda'    => 2,
		'we'        => 2,
		'wed'       => 2,
		'wednesday' => 2,
		'ct'        => 3,
		'ctvrtek'   => 3,
		'th'        => 3,
		'thu'       => 3,
		'thursday'  => 3,
		'pa'        => 4,
		'patek'     => 4,
		'fr'        => 4,
		'fri'       => 4,
		'friday'    => 4,
		'so'        => 5,
		'sobota'    => 5,
		'sa'        => 5,
		'sat'       => 5,
		'saturday'  => 5,
		'ne'        => 6,
		'nedele'    => 6,
		'su'        => 6,
		'sun'       => 6,
		'sunday'    => 6,
	);

	private static function fold( string $s ): string {
		$s = strtolower(
			strtr(
				$s,
				array(
					'Á' => 'a',
					'á' => 'a',
					'Č' => 'c',
					'č' => 'c',
					'É' => 'e',
					'é' => 'e',
					'Ě' => 'e',
					'ě' => 'e',
					'Í' => 'i',
					'í' => 'i',
					'Ř' => 'r',
					'ř' => 'r',
					'Š' => 's',
					'š' => 's',
					'Ú' => 'u',
					'ú' => 'u',
					'Ů' => 'u',
					'ů' => 'u',
					'Ý' => 'y',
					'ý' => 'y',
					'Ž' => 'z',
					'ž' => 'z',
					'Ť' => 't',
					'ť' => 't',
					'Ď' => 'd',
					'ď' => 'd',
					'Ň' => 'n',
					'ň' => 'n',
				)
			)
		);
		return preg_replace( '/[–—]/u', '-', $s );
	}

	private static function time( string $t ): ?string {
		if ( ! preg_match( '/^(\d{1,2})(?:[:.](\d{2}))?$/', $t, $m ) ) {
			return null;
		}
		$h = (int) $m[1];
		$i = (int) ( $m[2] ?? 0 );
		return $h <= 24 && $i < 60 ? sprintf( '%02d:%02d', 24 === $h ? 0 : $h, $i ) : null;
	}

	/**
	 * @return array<int,array{dayOfWeek:string[],opens:string,closes:string}>
	 */
	public static function parse( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$line = trim( self::fold( $line ) );
			if ( '' === $line || preg_match( '/zavreno|closed/', $line ) ) {
				continue;
			}
			if ( ! preg_match( '/(\d{1,2}(?:[:.]\d{2})?)\s*-\s*(\d{1,2}(?:[:.]\d{2})?)\s*$/', $line, $tm, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			$opens  = self::time( $tm[1][0] );
			$closes = self::time( $tm[2][0] );
			$days   = trim( substr( $line, 0, $tm[0][1] ), " :\t" );
			if ( ! $opens || ! $closes ) {
				continue;
			}
			$idx = array();
			if ( preg_match( '/^(denne|daily|kazdy den|every day)$/', $days ) || '' === $days ) {
				$idx = range( 0, 6 );
			} else {
				foreach ( preg_split( '/\s*[,;]\s*|\s+a\s+|\s+and\s+/', $days ) as $part ) {
					$range = array_map( 'trim', explode( '-', $part ) );
					$a     = self::TOKENS[ rtrim( $range[0], '.' ) ] ?? null;
					$b     = isset( $range[1] ) ? ( self::TOKENS[ rtrim( $range[1], '.' ) ] ?? null ) : $a;
					if ( null === $a || null === $b ) {
						continue 2;
					}
					$i = $a;
					while ( true ) {
						$idx[] = $i;
						if ( $i === $b ) {
							break;
						}
						$i = ( $i + 1 ) % 7; 
					}
				}
			}
			$idx   = array_values( array_unique( $idx ) );
			$out[] = array(
				'dayOfWeek' => array_map( static fn( $i ) => self::DAYS[ $i ], $idx ),
				'opens'     => $opens,
				'closes'    => $closes,
			);
		}
		return $out;
	}

	/** As schema.org nodes. */
	public static function schema( string $text ): array {
		return array_map(
			static fn( $s ) => array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => array_map( static fn( $d ) => 'https://schema.org/' . $d, $s['dayOfWeek'] ),
				'opens'     => $s['opens'],
				'closes'    => $s['closes'],
			),
			self::parse( $text )
		);
	}
}
