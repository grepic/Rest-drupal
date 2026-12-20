<?php
/**
 * Turns opening hours written for people ("Po–Pá 11:00–23:00",
 * "Mon-Fri 11-23", "Denně 8:00–19:00", "Mon thru Fri 11am–10pm",
 * "Weekends 10:30 AM - 3 PM") into schema.org
 * OpeningHoursSpecification. Plain PHP, unit tested, shared with rest-drupal.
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
		'tues'      => 1,
		'thur'      => 3,
		'thurs'     => 3,
	);

	/** Day groups US menus use. */
	private const GROUPS = array(
		'weekdays' => array( 0, 1, 2, 3, 4 ),
		'weekends' => array( 5, 6 ),
		'weekend'  => array( 5, 6 ),
	);

	private const T = '(?:\d{1,2}(?:[:.]\d{2})?\s*(?:a\.?m\.?|p\.?m\.?|a|p)?|noon|midnight)';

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
		$t = trim( $t );
		if ( 'noon' === $t ) {
			return '12:00';
		}
		if ( 'midnight' === $t ) {
			return '00:00';
		}
		if ( ! preg_match( '/^(\d{1,2})(?:[:.](\d{2}))?\s*(a\.?m\.?|p\.?m\.?|a|p)?$/', $t, $m ) ) {
			return null;
		}
		$h    = (int) $m[1];
		$i    = (int) ( $m[2] ?? 0 );
		$ampm = isset( $m[3] ) ? $m[3][0] : '';
		if ( '' !== $ampm ) {
			if ( $h < 1 || $h > 12 ) {
				return null;
			}
			$h = ( 12 === $h ? 0 : $h ) + ( 'p' === $ampm ? 12 : 0 );
		}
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
			if ( ! preg_match( '/(' . self::T . ')\s*(?:-|to|until)\s*(' . self::T . ')\s*$/', $line, $tm, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			$opens  = self::time( $tm[1][0] );
			$closes = self::time( $tm[2][0] );
			$days   = trim( substr( $line, 0, $tm[0][1] ), " :\t" );
			if ( ! $opens || ! $closes ) {
				continue;
			}
			$idx  = array();
			$days = preg_replace( '/\s+(thru|through|to)\s+/', '-', $days );
			if ( preg_match( '/^(denne|daily|kazdy den|every ?day|7 days( a week)?|open daily)$/', $days ) || '' === $days ) {
				$idx = range( 0, 6 );
			} else {
				foreach ( preg_split( '/\s*[,;&]\s*|\s+a\s+|\s+and\s+/', $days ) as $part ) {
					if ( isset( self::GROUPS[ $part ] ) ) {
						$idx = array_merge( $idx, self::GROUPS[ $part ] );
						continue;
					}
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

	/** "23:30" => 1410. */
	private static function minutes( string $hm ): int {
		list( $h, $i ) = array_map( 'intval', explode( ':', $hm ) );
		return $h * 60 + $i;
	}

	/**
	 * Opening intervals per weekday (0 = Monday) in minutes from midnight.
	 * A close at or before the opening time runs past midnight (closes + 1440).
	 *
	 * @return array<int,array<int,array{0:int,1:int}>>
	 */
	public static function intervals( string $text ): array {
		$out = array_fill( 0, 7, array() );
		foreach ( self::parse( $text ) as $spec ) {
			$o = self::minutes( $spec['opens'] );
			$c = self::minutes( $spec['closes'] );
			if ( $c <= $o ) {
				$c += 1440;
			}
			foreach ( $spec['dayOfWeek'] as $day ) {
				$out[ (int) array_search( $day, self::DAYS, true ) ][] = array( $o, $c );
			}
		}
		foreach ( $out as &$list ) {
			usort( $list, static fn( $a, $b ) => $a[0] <=> $b[0] );
		}
		return $out;
	}

	/**
	 * Whether the venue is open at $now, and when it closes or next opens.
	 * $today overrides today's hours (holidays): ['closed' => true] or ['opens' => '10:00', 'closes' => '15:00'].
	 *
	 * @return array{known:bool,open:bool,until:string,next:string,in_days:int}
	 */
	public static function status( string $text, \DateTimeImmutable $now, ?array $today = null ): array {
		$days = self::intervals( $text );
		if ( ! array_filter( $days ) && null === $today ) {
			return array(
				'known'   => false,
				'open'    => false,
				'until'   => '',
				'next'    => '',
				'in_days' => 0,
			);
		}
		$dow = ( (int) $now->format( 'N' ) ) - 1;
		$min = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
		if ( null !== $today ) {
			$days[ $dow ] = ! empty( $today['closed'] ) || empty( $today['opens'] ) || empty( $today['closes'] ) ? array() : array( array( self::minutes( $today['opens'] ), self::minutes( $today['closes'] ) <= self::minutes( $today['opens'] ) ? self::minutes( $today['closes'] ) + 1440 : self::minutes( $today['closes'] ) ) );
		}
		$fmt = static fn( int $m ): string => sprintf( '%02d:%02d', intdiv( $m % 1440, 60 ), $m % 60 );
		// Still open from last night.
		foreach ( $days[ ( $dow + 6 ) % 7 ] as $iv ) {
			if ( $iv[1] > 1440 && $min < $iv[1] - 1440 ) {
				return array(
					'known'   => true,
					'open'    => true,
					'until'   => $fmt( $iv[1] ),
					'next'    => '',
					'in_days' => 0,
				);
			}
		}
		foreach ( $days[ $dow ] as $iv ) {
			if ( $min >= $iv[0] && $min < $iv[1] ) {
				return array(
					'known'   => true,
					'open'    => true,
					'until'   => $fmt( $iv[1] ),
					'next'    => '',
					'in_days' => 0,
				);
			}
		}
		for ( $add = 0; $add < 8; $add++ ) {
			foreach ( $days[ ( $dow + $add ) % 7 ] as $iv ) {
				if ( $add > 0 || $iv[0] > $min ) {
					return array(
						'known'   => true,
						'open'    => false,
						'until'   => '',
						'next'    => $fmt( $iv[0] ),
						'in_days' => $add,
					);
				}
			}
		}
		return array(
			'known'   => true,
			'open'    => false,
			'until'   => '',
			'next'    => '',
			'in_days' => 0,
		);
	}
}
