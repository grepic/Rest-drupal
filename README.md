# rest-drupal

Modular Drupal 11 starter for restaurants, bars, cafés and venue groups. Every
feature is its own module; a recipe picks the set for a kind of site.

*Česky níže.*

## How it works

- **rest_core** builds each feature's content model from its
  `*.rest_model.yml` (content type, fields, displays, listing page) and removes
  it again when the module is uninstalled. Uninstall is blocked while content
  exists.
- **rest_venues** gives every venue page the same sections in the same order.
  Other modules add their section through `hook_rest_venue_sections()`:
  menus, booking, gift vouchers, venue hire, apartments, other venues.
- **rest_base** is a quiet theme with booking and voucher buttons in the
  sticky header.

| Module | What it adds |
|---|---|
| rest_security (required) | Security headers, no generator tag |
| rest_venues | Venues: address, hours, contacts, map, video, social links |
| rest_menus | À la carte, daily, drinks, seasonal menus with PDF and dates from/to; only current menus show |
| rest_reservations | One phone-friendly form at `/reservation` for tables, vouchers, venue hire and apartments; honeypot and timing instead of CAPTCHA; email to the venue and guest; requests kept unpublished; `POST /api/rest/requests?_format=json` for a headless frontend |
| rest_vouchers | Gift vouchers with price and validity |
| rest_spaces | Venue hire: capacity, size, amenities, price, floor plan |
| rest_apartments | Apartments: guests, beds, size, amenities, price, booking link |

Recipes: `rest_base`, `rest_single_restaurant`, `rest_restaurant_group`,
`rest_bar_and_events`.

## Quick start

```bash
composer install
vendor/bin/drush site:install minimal --db-url=sqlite://sites/default/files/.ht.sqlite -y
vendor/bin/drush recipe ../recipes/rest_restaurant_group
vendor/bin/drush rest:features
```

## Tests

`tests/run.sh` installs a throwaway SQLite site, applies the restaurant group
recipe and runs `tests/smoke.php` (content model, config schema, current
menus, venue page sections and their order, reservation storage and emails,
spam trap, JSON endpoint, feature switch off and on). CI runs it on PHP 8.3
and 8.4.

---

## Česky

Modulární Drupal 11 šablona pro restaurace, bary, kavárny a skupiny podniků:
podniky, menu (i denní a PDF), rezervace a poptávky jedním formulářem vhodným
pro mobil, dárkové poukazy, pronájem prostor a apartmány. Každý podnik má na
své stránce stejné sekce ve stejném pořadí.
