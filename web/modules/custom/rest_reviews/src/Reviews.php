<?php
/**
 * Review platform links. Plain PHP, unit tested, shared with rest-drupal.
 *
 * @package Drupal\rest_reviews
 */

namespace Drupal\rest_reviews;

final class Reviews {

	/** Field key => [platform name, allowed hosts]. */
	public const PLATFORMS = array(
		'review_google'      => array( 'Google', array( 'g.page', 'google.com', 'maps.app.goo.gl', 'search.google.com', 'www.google.com', 'maps.google.com' ) ),
		'review_yelp'        => array( 'Yelp', array( 'yelp.com', 'www.yelp.com', 'm.yelp.com' ) ),
		'review_tripadvisor' => array( 'Tripadvisor', array( 'tripadvisor.com', 'www.tripadvisor.com' ) ),
		'review_opentable'   => array( 'OpenTable', array( 'opentable.com', 'www.opentable.com' ) ),
	);

	/**
	 * Links whose host belongs to the platform; others are dropped so a typo cannot send guests elsewhere.
	 *
	 * @param array<string,string> $values Field key => URL.
	 * @return array<int,array{name:string,url:string}>
	 */
	public static function links( array $values ): array {
		$out = array();
		foreach ( self::PLATFORMS as $key => list( $name, $hosts ) ) {
			$url = trim( (string) ( $values[ $key ] ?? '' ) );
			if ( ! preg_match( '#^https://#i', $url ) ) {
				continue;
			}
			$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
			if ( in_array( $host, $hosts, true ) ) {
				$out[] = array(
					'name' => $name,
					'url'  => $url,
				);
			}
		}
		return $out;
	}
}
