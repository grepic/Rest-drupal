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

Built for US restaurants by default (USD, the 9 major allergens, 12-hour clock); switch the market at Configuration → Restaurant market.

| Module | What it adds |
|---|---|
| rest_security (required) | Security headers, no generator tag |
| rest_venues | Locations: address, hours ("Mon–Thu 11am–10pm" or 24-hour), contacts, cuisine, price range, accessibility, map, video, social links; "Open now · closes 10 PM" on the venue page, with holiday hours from Notices |
| rest_menus | Brunch, lunch, dinner, happy hour, kids, dessert, drinks, catering, daily and seasonal menus with served times, PDF and dates from/to; only current menus show |
| rest_reservations | One phone-friendly form at `/reservation` for tables, gift cards, private events, catering and apartments; honeypot and timing instead of CAPTCHA; email to the venue and guest; requests kept unpublished; `POST /api/rest/requests?_format=json` for a headless frontend |
| rest_vouchers | Gift cards (eGift or physical) with amount, validity and a balance link, sold through your Toast, Square or Clover page or the form |
| rest_spaces | Private dining and buyouts: capacity, size, amenities, price or food and beverage minimum, floor plan |
| rest_apartments | Apartments: guests, beds, size, amenities, price, booking link |
| rest_dishes | Dishes on a menu page grouped by section, with price, portion, calories, the 9 US major allergens ("Contains: milk, wheat") or the 14 EU ones, diet labels, the raw-food advisory and the allergy notice; optional nutrition facts; guest filter (leave out peanuts, show only vegan), dishes without allergen data left out |
| rest_events | Events (tastings, live music) with an events page and an upcoming list on the venue |
| rest_notices | Holiday hours and closures: banner on every page, list on the venue, special opening hours in structured data |
| rest_ordering | Own online ordering first (Toast, Square, ChowNow, Olo), then DoorDash, Uber Eats, Grubhub and ezCater; pickup hours, curbside, delivery note; outside booking (OpenTable, Resy, Tock, SevenRooms, Yelp) and waitlist; booking and ordering widgets in the page, framed only from those services' own https domains |
| rest_catering | Catering packages: serves, price per person or tray, minimum, lead time, order link or catering inquiry |
| rest_team | Chef and team pages at /team, "Meet the team" on venue pages, Person structured data |
| rest_faq | Guest questions at /faq and "Good to know" on venue pages, FAQPage structured data |
| rest_press | Press mentions and awards at /press, awards in the Restaurant structured data |
| rest_reviews | "Review us" links to Google, Yelp, Tripadvisor, OpenTable and guest quotes that publish only with consent |
| rest_loyalty | Rewards program block with a Join link to your POS loyalty (Toast, Square, Thanx, Punchh) |
| rest_jobs | Job offers with JobPosting structured data |
| rest_seo | Meta description, Open Graph, JSON-LD: Restaurant with opening hours read from plain text, Menu with USD prices and calories, OrderAction, cuisine and price range, Event, JobPosting, Organization; a search check on the venue form; automatic titles with the content type, description and canonical link where missing, share image made from the title, X cards, breadcrumbs, /sitemap.xml with every language, and a Search and sharing box on node forms |
| rest_media | Alt text drafted on save from the file name (or an AI service, optional), Content → Alt text to check for automatic alt text, missing alt text and videos that need captions |
| rest_performance | Page cache for visitors (5 minutes), dynamic cache, BigPipe, CSS and JS aggregation, WebP for every image style, image fields shown through the large style |
| rest_newsletter | Sign-up with topics, double opt-in, one-click unsubscribe, CSV export, webhook to Mailchimp or Ecomail; `POST /api/rest/subscribe?_format=json` for a headless frontend |
| rest_analytics | Google Analytics 4 with Consent Mode v2 and a consent banner |
| rest_multilingual | Translatable content (Spanish added), language switcher, hreflang |

Recipes: `rest_base`, `rest_single_restaurant`, `rest_restaurant_group`,
`rest_bar_and_events`, `rest_full` (everything on), `rest_headless` (read-only JSON:API for the Next.js front end).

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
pro mobil, dárkové karty, catering, soukromé akce a apartmány, jídla s cenami,
kaloriemi a alergeny (9 hlavních US alergenů nebo 14 EU), akce, mimořádná otevírací doba,
vlastní objednávky a rozvoz (DoorDash, Uber Eats, Grubhub, ezCater), rezervace přes OpenTable, Resy nebo Tock, recenze, věrnostní program,
nabídky práce, newsletter, analytika se souhlasem, více jazyků a SEO se
strukturovanými daty. Každou funkci zapnete nebo vypnete jako modul. Každý podnik má na
své stránce stejné sekce ve stejném pořadí.

## Designy

Šablona má 4 designy se stejným HTML, v css/designs.css. Vybírají se v Vzhled → Nastavení → (téma) → Design; recepty nastaví výchozí design podle typu webu. Barvy a písma odpovídají Next.js šabloně a splňují kontrast WCAG 2.1 AA.
