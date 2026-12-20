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
  holiday hours, menus, delivery, booking, events, gift vouchers, venue hire,
  apartments, other venues. `hook_rest_venue_sections_alter()` can replace a
  section (rest_ordering swaps the booking form for an outside booking link).
- A module can add fields to another module's content type with
  `extends: true` in its model file; the fields go when the module goes.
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
| rest_dishes | Dishes on a menu page grouped by section, with price, portion, the 14 EU allergens, diet labels and an allergen legend |
| rest_events | Events (tastings, live music) with an events page and an upcoming list on the venue |
| rest_notices | Holiday hours and closures: banner on every page, list on the venue, special opening hours in structured data |
| rest_ordering | Wolt, Foodora, Bolt Food and own e-shop links, takeaway hours, outside table booking (Restu, Reservio, TheFork) |
| rest_jobs | Job offers with JobPosting structured data |
| rest_seo | Meta description, Open Graph, JSON-LD: Restaurant with opening hours read from plain text, Menu with prices, Event, JobPosting, Organization; a search check on the venue form |
| rest_newsletter | Sign-up with topics, double opt-in, one-click unsubscribe, CSV export, webhook to Mailchimp or Ecomail; `POST /api/rest/subscribe?_format=json` for a headless frontend |
| rest_analytics | Google Analytics 4 with Consent Mode v2 and a consent banner |
| rest_multilingual | Translatable content (English and German added), language switcher, hreflang |

Recipes: `rest_base`, `rest_single_restaurant`, `rest_restaurant_group`,
`rest_bar_and_events`, `rest_full` (everything on).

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
spam trap, JSON endpoint, feature switch off and on, dishes and allergens,
events, holiday hours, delivery links, outside booking, structured data,
newsletter, languages), then applies `rest_full` on top. CI runs it on PHP 8.3
and 8.4.

---

## Česky

Modulární Drupal 11 šablona pro restaurace, bary, kavárny a skupiny podniků:
podniky, menu (i denní a PDF), rezervace a poptávky jedním formulářem vhodným
pro mobil, dárkové poukazy, pronájem prostor a apartmány, jídla s cenami
a alergeny, akce, mimořádná otevírací doba, rozvoz (Wolt, Foodora, Bolt Food),
nabídky práce, newsletter, analytika se souhlasem, více jazyků a SEO se
strukturovanými daty. Každou funkci zapnete nebo vypnete jako modul. Každý podnik má na
své stránce stejné sekce ve stejném pořadí.
