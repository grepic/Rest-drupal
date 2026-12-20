<?php
/**
 * Allergens and diet tags. US: the nine major food allergens (FALCPA and the
 * FASTER Act, sesame since 2023), written as words ("milk, wheat").
 * EU: the 14 allergens of Regulation 1169/2011, Annex II, written as numbers.
 * Plain PHP, unit tested, shared with rest-drupal.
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

	/** US major food allergens: key => [English, Spanish]. */
	public const US = array(
		'milk'      => array( 'Milk', 'Leche' ),
		'egg'       => array( 'Eggs', 'Huevo' ),
		'fish'      => array( 'Fish', 'Pescado' ),
		'shellfish' => array( 'Crustacean shellfish', 'Mariscos' ),
		'tree_nuts' => array( 'Tree nuts', 'Nueces' ),
		'peanuts'   => array( 'Peanuts', 'Cacahuates' ),
		'wheat'     => array( 'Wheat', 'Trigo' ),
		'soy'       => array( 'Soy', 'Soya' ),
		'sesame'    => array( 'Sesame', 'Ajonjolí' ),
	);

	private const US_ALIASES = array(
		'dairy'       => 'milk',
		'eggs'        => 'egg',
		'crustacean'  => 'shellfish',
		'crustaceans' => 'shellfish',
		'nuts'        => 'tree_nuts',
		'tree nuts'   => 'tree_nuts',
		'tree nut'    => 'tree_nuts',
		'peanut'      => 'peanuts',
		'gluten'      => 'wheat',
		'soybean'     => 'soy',
		'soybeans'    => 'soy',
		'soya'        => 'soy',
	);

	/** Key => [Czech, English, schema.org diet, Spanish]. */
	public const DIETS = array(
		'vegan'        => array( 'Veganské', 'Vegan', 'VeganDiet', 'Vegano' ),
		'vegetarian'   => array( 'Vegetariánské', 'Vegetarian', 'VegetarianDiet', 'Vegetariano' ),
		'gluten_free'  => array( 'Bez lepku', 'Gluten free', 'GlutenFreeDiet', 'Sin gluten' ),
		'lactose_free' => array( 'Bez laktózy', 'Lactose free', 'LowLactoseDiet', 'Sin lactosa' ),
		'dairy_free'   => array( 'Bez mléčných výrobků', 'Dairy free', '', 'Sin lácteos' ),
		'nut_free'     => array( 'Bez ořechů', 'Nut free', '', 'Sin nueces' ),
		'halal'        => array( 'Halal', 'Halal', 'HalalDiet', 'Halal' ),
		'kosher'       => array( 'Košer', 'Kosher', 'KosherDiet', 'Kosher' ),
		'spicy'        => array( 'Pálivé', 'Spicy', '', 'Picante' ),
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

	/**
	 * US allergen keys, in the usual order, from "Milk, eggs, tree nuts".
	 *
	 * @return string[]
	 */
	public static function us( string $text ): array {
		$found = array();
		foreach ( preg_split( '/\s*[,;\/]\s*|\s+and\s+/', strtolower( trim( $text ) ) ) as $word ) {
			$word = trim( $word, " .\t" );
			$key  = self::US_ALIASES[ $word ] ?? str_replace( ' ', '_', $word );
			if ( isset( self::US[ $key ] ) ) {
				$found[ $key ] = true;
			}
		}
		return array_values( array_filter( array_keys( self::US ), static fn( $k ) => isset( $found[ $k ] ) ) );
	}

	/** US allergen name in English (0) or Spanish (1). */
	public static function us_label( string $key, int $lang = 0 ): string {
		return self::US[ $key ][ $lang ] ?? '';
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

  /**
   * Whether a dish suits a guest who avoids some US allergens and wants some diet labels.
   *
   * A dish with no allergen information never passes an allergen filter:
   * unknown is not safe. Write "none" on a dish that was checked and has no
   * major allergens.
   *
   * @param string[] $avoid
   *   US allergen keys.
   * @param string[] $need
   *   Diet keys.
   */
  public static function fits(string $allergens, string $diet, array $avoid, array $need): bool {
    $avoid = array_values(array_intersect(array_keys(self::US), $avoid));
    if ($avoid) {
      $text = strtolower(trim($allergens));
      if ($text === '' || array_intersect($avoid, self::us($text))) {
        return FALSE;
      }
    }
    $need = array_values(array_intersect(array_keys(self::DIETS), $need));
    return !array_diff($need, self::diets($diet));
  }

}
