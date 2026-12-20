<?php
/**
 * EU allergens (Regulation 1169/2011, Annex II) and diet tags.
 * Plain PHP, unit tested, shared with rest-wordpress.
 *
 * @package Drupal\rest_dishes
 */

namespace Drupal\rest_dishes;

final class Allergens {

	/** Number => [Czech, English]. */
	public const LIST = array(
		1  => array( 'Obiloviny obsahující lepek', 'Cereals containing gluten' ),
		2  => array( 'Korýši', 'Crustaceans' ),
		3  => array( 'Vejce', 'Eggs' ),
		4  => array( 'Ryby', 'Fish' ),
		5  => array( 'Arašídy', 'Peanuts' ),
		6  => array( 'Sója', 'Soybeans' ),
		7  => array( 'Mléko', 'Milk' ),
		8  => array( 'Skořápkové plody', 'Nuts' ),
		9  => array( 'Celer', 'Celery' ),
		10 => array( 'Hořčice', 'Mustard' ),
		11 => array( 'Sezam', 'Sesame' ),
		12 => array( 'Oxid siřičitý a siřičitany', 'Sulphites' ),
		13 => array( 'Vlčí bob', 'Lupin' ),
		14 => array( 'Měkkýši', 'Molluscs' ),
	);

	public const DIETS = array(
		'vegan'        => array( 'Veganské', 'Vegan', 'VeganDiet' ),
		'vegetarian'   => array( 'Vegetariánské', 'Vegetarian', 'VegetarianDiet' ),
		'gluten_free'  => array( 'Bez lepku', 'Gluten free', 'GlutenFreeDiet' ),
		'lactose_free' => array( 'Bez laktózy', 'Lactose free', 'LowLactoseDiet' ),
		'spicy'        => array( 'Pálivé', 'Spicy', '' ),
	);

	/**
	 * Allergen numbers from free text such as "1, 3,7" or "1a,7".
	 *
	 * @return int[]
	 */
	public static function parse( string $text ): array {
		preg_match_all( '/\d+/', $text, $m );
		$nums = array_filter( array_map( 'intval', $m[0] ), static fn( $n ) => isset( self::LIST[ $n ] ) );
		$nums = array_values( array_unique( $nums ) );
		sort( $nums );
		return $nums;
	}

	/** @return string[] Known diet keys from "vegan, spicy". */
	public static function diets( string $text ): array {
		$keys = array_map( static fn( $k ) => str_replace( array( '-', ' ' ), '_', strtolower( trim( $k ) ) ), explode( ',', $text ) );
		return array_values( array_intersect( array_keys( self::DIETS ), $keys ) );
	}

	/** Label in Czech (0) or English (1). */
	public static function label( int $n, int $lang = 0 ): string {
		return self::LIST[ $n ][ $lang ] ?? '';
	}
}
