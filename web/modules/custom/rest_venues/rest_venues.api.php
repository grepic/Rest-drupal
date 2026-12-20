<?php

/**
 * @file
 * Hooks provided by Rest Venues.
 */

/**
 * Adds a section to every venue page.
 *
 * Sections are sorted by weight and get the same heading on every venue:
 * holiday hours 0, delivery 15, menus 10, booking 20, events 25,
 * vouchers 30, venue hire 40, apartments 50, other venues 100.
 *
 * @return array
 *   Keyed by section id: ['weight' => int, 'title' => string, 'content' => array].
 */
function hook_rest_venue_sections(\Drupal\node\NodeInterface $venue): array {
  return [];
}

/**
 * Changes the sections of a venue page, e.g. to replace the booking form.
 */
function hook_rest_venue_sections_alter(array &$sections, \Drupal\node\NodeInterface $venue): void {
}
