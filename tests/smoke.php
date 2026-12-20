<?php

/**
 * @file
 * Smoke test for the restaurant starter. Run with: drush php:script tests/smoke.php
 */

declare(strict_types=1);

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\node\Entity\Node;
use Symfony\Component\HttpFoundation\Request;

$checks = 0;
$failures = 0;
$ok = static function (bool $cond, string $label) use (&$checks, &$failures): void {
  $checks++;
  if (!$cond) {
    $failures++;
    echo "FAIL: $label\n";
  }
};

$etm = \Drupal::entityTypeManager();

// 1. Content model.
$types = ['rest_venue', 'rest_menu', 'rest_voucher', 'rest_space', 'rest_apartment', 'rest_request'];
foreach ($types as $t) {
  $ok((bool) $etm->getStorage('node_type')->load($t), "node type $t");
}
foreach (['field_venue_hours', 'field_menu_valid_to', 'field_space_capacity_seated', 'field_apartment_booking_url', 'field_request_email'] as $f) {
  $ok((bool) $etm->getStorage('field_storage_config')->load("node.$f"), "field $f");
}
$ok((bool) $etm->getStorage('view')->load('rest_venue'), 'venue listing view');
$ok(!$etm->getStorage('view')->load('rest_request'), 'no public listing of reservations');

// 2. Config schema of everything the modules created.
$checker = new class {
  use SchemaCheckTrait;

  public function run(string $name, array $data): bool|array {
    return $this->checkConfigSchema(\Drupal::service('config.typed'), $name, $data);
  }

};
foreach (\Drupal::configFactory()->listAll() as $name) {
  if (preg_match('/(rest_|field_(venue|menu|voucher|space|apartment|request)_)/', $name)) {
    $result = $checker->run($name, \Drupal::config($name)->get());
    $ok($result === TRUE, "config schema: $name " . (is_array($result) ? json_encode(array_slice($result, 0, 3)) : ''));
  }
}

// 3. Sample content.
$mk = static function (array $v): Node {
  $n = Node::create($v + ['status' => 1, 'uid' => 1]);
  $n->save();
  return $n;
};
$bistro = $mk(['type' => 'rest_venue', 'title' => 'Bistro Nord', 'field_venue_address' => "Main St 1\nPrague", 'field_venue_tagline' => 'French bistro', 'field_venue_reservation_email' => 'book@bistro.test', 'field_venue_hours' => 'Mon–Fri 11–23']);
$bar = $mk(['type' => 'rest_venue', 'title' => 'Wine Bar Süd', 'field_venue_address' => 'Side St 2', 'field_venue_tagline' => 'Natural wines']);
$today = date('Y-m-d');
$mk(['type' => 'rest_menu', 'title' => 'Today', 'field_menu_kind' => 'daily', 'field_menu_valid_from' => $today, 'field_menu_valid_to' => $today, 'field_menu_venue' => $bistro->id()]);
$mk(['type' => 'rest_menu', 'title' => 'Old daily', 'field_menu_kind' => 'daily', 'field_menu_valid_from' => '2000-01-01', 'field_menu_valid_to' => '2000-01-01', 'field_menu_venue' => $bistro->id()]);
$mk(['type' => 'rest_menu', 'title' => 'Main menu', 'field_menu_kind' => 'a_la_carte']);
$mk(['type' => 'rest_menu', 'title' => 'Bar menu', 'field_menu_kind' => 'drinks', 'field_menu_venue' => $bar->id()]);
$mk(['type' => 'rest_voucher', 'title' => 'Dinner for two', 'field_voucher_price' => '2 000 Kč']);
$mk(['type' => 'rest_space', 'title' => 'Cellar', 'field_space_capacity_seated' => 40, 'field_space_capacity_standing' => 80, 'field_space_amenities' => "Projector\nBar", 'field_space_venue' => $bistro->id()]);
$mk(['type' => 'rest_apartment', 'title' => 'Loft', 'field_apartment_guests' => 3, 'field_apartment_price' => '3 200 Kč']);

$titles = array_map(static fn($n) => $n->label(), rest_menus_current((int) $bistro->id()));
sort($titles);
$ok($titles === ['Main menu', 'Today'], 'current menus for venue: ' . json_encode($titles));

// 4. Venue page: same sections in the same order.
$build = $etm->getViewBuilder('node')->view($bistro, 'full');
$html = (string) \Drupal::service('renderer')->renderInIsolation($build);
$order = [];
foreach (['Menus', 'Book a table', 'Gift cards', 'Private dining & events', 'Stay with us', 'Discover our other venues'] as $h) {
  $pos = strpos($html, ">$h</h2>");
  $ok($pos !== FALSE, "venue section: $h");
  $order[] = $pos;
}
$sorted = $order;
sort($sorted);
$ok($order === $sorted, 'venue sections in fixed order');
$ok(str_contains($html, 'Wine Bar Süd') && str_contains($html, '40 seated'), 'other venues and capacity shown');
$ok(!str_contains($html, 'Old daily') && !str_contains($html, 'Bar menu'), 'past and other venue menus hidden');
$ok(str_contains($html, 'name="website"') && str_contains($html, 'autocomplete="email"'), 'reservation form with honeypot');

// 5. Submitting a request stores it unpublished and emails venue and guest.
\Drupal::configFactory()->getEditable('system.mail')->set('interface.default', 'test_mail_collector')->save();
\Drupal::state()->set('system.test_mail_collector', []);
$handler = \Drupal::service('rest_reservations.handler');
$bad = $handler->submit(['type' => 'table', 'name' => '', 'email' => 'x']);
$ok(!$bad['ok'] && isset($bad['errors']['name'], $bad['errors']['email'], $bad['errors']['consent']), 'invalid request rejected');
$good = $handler->submit([
  'type' => 'table', 'name' => 'Jana', 'email' => 'jana@example.cz', 'date' => date('Y-m-d', time() + 86400), 'time' => '19:00',
  'people' => '4', 'venue' => (string) $bistro->id(), 'consent' => '1', 'started' => (string) (time() - 30),
]);
$ok($good['ok'] && !empty($good['id']), 'valid request accepted');
$req = Node::load($good['id']);
$ok($req && !$req->isPublished() && $req->get('field_request_status')->value === 'new' && (int) $req->get('field_request_venue')->target_id === (int) $bistro->id(), 'request stored unpublished');
$mails = \Drupal::state()->get('system.test_mail_collector', []);
$ok(count($mails) === 2 && $mails[0]['to'] === 'book@bistro.test' && $mails[1]['to'] === 'jana@example.cz', 'emails to venue and guest');
$spam = $handler->submit(['website' => 'x', 'type' => 'table', 'name' => 'Bot', 'email' => 'b@b.cz', 'date' => '2099-01-01', 'time' => '10:00', 'people' => '2', 'consent' => '1']);
$ok($spam['ok'] && empty($spam['id']), 'spam silently dropped');
$ok(!\Drupal\node\Entity\Node::load($good['id'])->access('view', \Drupal\user\Entity\User::getAnonymousUser()), 'anonymous cannot view requests');

// 6. JSON endpoint.
$kernel = \Drupal::service('http_kernel');
$r = Request::create('/api/rest/requests?_format=json', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['name' => '']));
$res = $kernel->handle($r);
$ok($res->getStatusCode() === 422 && isset(json_decode((string) $res->getContent(), TRUE)['errors']['name']), 'API validates: ' . $res->getStatusCode());

// 7. Switching a feature off is blocked while it has content, then works.
$reasons = \Drupal::service('module_installer')->validateUninstall(['rest_apartments']);
$ok(!empty($reasons['rest_apartments']), 'uninstall blocked while apartments exist');
foreach ($etm->getStorage('node')->loadByProperties(['type' => 'rest_apartment']) as $n) {
  $n->delete();
}
\Drupal::service('module_installer')->uninstall(['rest_apartments']);
$ok(!$etm->getStorage('node_type')->load('rest_apartment'), 'apartments removed with its module');
\Drupal::service('module_installer')->install(['rest_apartments']);
$ok((bool) $etm->getStorage('node_type')->load('rest_apartment'), 'apartments back after switching on');

// 8. Dishes, events, holiday hours, delivery, jobs, SEO.
foreach (['rest_dish', 'rest_event', 'rest_notice', 'rest_job'] as $t) {
  $ok((bool) $etm->getStorage('node_type')->load($t), "node type $t");
}
foreach (['field_venue_order_online', 'field_venue_order_doordash', 'field_venue_order_ubereats', 'field_venue_order_grubhub', 'field_venue_waitlist_url', 'field_venue_curbside', 'field_venue_booking_url', 'field_venue_pickup_hours', 'field_dish_allergens', 'field_notice_banner'] as $f) {
  $ok((bool) $etm->getStorage('field_storage_config')->load("node.$f"), "field $f");
}
$ok(!$etm->getStorage('view')->load('rest_dish') && !$etm->getStorage('view')->load('rest_notice'), 'no listing of dishes or notices');
$ok((bool) $etm->getStorage('view')->load('rest_event'), 'events listing');
$main = current($etm->getStorage('node')->loadByProperties(['type' => 'rest_menu', 'title' => 'Main menu']));
$mk(['type' => 'rest_dish', 'title' => 'Svíčková', 'field_dish_menu' => $main->id(), 'field_dish_section' => 'Mains', 'field_dish_price' => '289 Kč', 'field_dish_portion' => '150 g', 'field_dish_allergens' => '1, 3, 7, 9', 'field_dish_weight' => 2]);
$mk(['type' => 'rest_dish', 'title' => 'Garlic soup', 'field_dish_menu' => $main->id(), 'field_dish_section' => 'Soups', 'field_dish_price' => '79 Kč', 'field_dish_diet' => 'vegetarian', 'field_dish_allergens' => '1, 7', 'field_dish_weight' => 1]);
$groups = rest_dishes_for_menu((int) $main->id());
$ok(array_keys($groups) === ['Soups', 'Mains'], 'dishes grouped in order: ' . json_encode(array_keys($groups)));
// A Czech site keeps the 14 EU allergens as numbers with a legend.
\Drupal::configFactory()->getEditable('rest_core.settings')->set('market', 'cz')->save();
$html = (string) \Drupal::service('renderer')->renderInIsolation($etm->getViewBuilder('node')->view($main, 'full'));
$ok(str_contains($html, 'Svíčková') && str_contains($html, '289 Kč') && str_contains($html, '1, 3, 7, 9') && str_contains($html, 'Celery'), 'EU market: dishes, prices and allergen legend');
\Drupal::configFactory()->getEditable('rest_core.settings')->set('market', 'us')->save();
$ok(rest_core_market()['currency'] === 'USD', 'US market by default');
$dinner = $mk(['type' => 'rest_menu', 'title' => 'Dinner', 'field_menu_kind' => 'dinner', 'field_menu_served' => 'Daily 5–10pm']);
$mk(['type' => 'rest_dish', 'title' => 'Tuna tartare', 'field_dish_menu' => $dinner->id(), 'field_dish_section' => 'Raw bar', 'field_dish_price' => '$18', 'field_dish_allergens' => 'fish, soy, sesame', 'field_dish_calories' => 420, 'field_dish_raw' => 1, 'field_dish_diet' => 'dairy_free']);
$html = (string) \Drupal::service('renderer')->renderInIsolation($etm->getViewBuilder('node')->view($dinner, 'full'));
$ok(str_contains($html, 'Contains: Fish, Soy, Sesame') && str_contains($html, 'Tuna tartare*') && str_contains($html, '420 cal') && str_contains($html, 'Dairy free'), 'US menu: allergens as words, raw mark, calories, diet');
$ok(str_contains($html, 'undercooked') && str_contains($html, '2,000 calories a day') && str_contains($html, 'food allergy') && !str_contains($html, 'Celery'), 'US menu: advisories, no EU legend');
$item = rest_seo_graph($dinner, FALSE)[0]['hasMenuSection'][0]['hasMenuItem'][0] ?? [];
$ok(($item['offers']['price'] ?? '') === '18.00' && ($item['offers']['priceCurrency'] ?? '') === 'USD' && ($item['nutrition']['calories'] ?? '') === '420 calories', 'US menu structured data: USD and calories');

$mk(['type' => 'rest_event', 'title' => 'Wine tasting', 'field_event_venue' => $bistro->id(), 'field_event_start' => gmdate('Y-m-d\TH:i:s', time() + 7 * 86400), 'field_event_price' => '590 Kč']);
$mk(['type' => 'rest_event', 'title' => 'Past jazz night', 'field_event_venue' => $bistro->id(), 'field_event_start' => '2001-01-01T19:00:00']);
$ok(array_values(array_map(static fn($e) => $e->label(), rest_events_upcoming((int) $bistro->id()))) === ['Wine tasting'], 'only upcoming events');
$mk(['type' => 'rest_notice', 'title' => 'Closed for Christmas Eve', 'field_notice_from' => $today, 'field_notice_closed' => 1, 'field_notice_banner' => 1]);
$ok(count(rest_notices_active((int) $bistro->id())) === 1, 'notice for all venues applies to the venue');
$top = [];
rest_notices_page_top($top);
$ok(str_contains((string) \Drupal::service('renderer')->renderInIsolation($top), 'Closed for Christmas Eve'), 'banner on every page');

$bistro->set('field_venue_order_online', 'https://order.toasttab.com/online/bistro')->set('field_venue_order_doordash', 'https://www.doordash.com/store/bistro-1')->set('field_venue_curbside', 1)->set('field_venue_pickup_hours', 'Daily 11am–9pm')->save();
$build = $etm->getViewBuilder('node')->view($bistro, 'full');
$html = (string) \Drupal::service('renderer')->renderInIsolation($build);
foreach (['Holiday hours', 'Order pickup and delivery', 'Coming up'] as $h) {
  $ok(str_contains($html, ">$h</h2>"), "venue section: $h");
}
$ok(strpos($html, '>Holiday hours</h2>') < strpos($html, '>Menus</h2>') && strpos($html, '>Coming up</h2>') < strpos($html, '>Gift cards</h2>'), 'new sections in place');
$ok(str_contains($html, 'Order online for pickup') && str_contains($html, 'Delivery with DoorDash') && strpos($html, 'Order online for pickup') < strpos($html, 'Delivery with DoorDash') && str_contains($html, 'Curbside pickup available.') && str_contains($html, 'Wine tasting') && str_contains($html, 'name="website"'), 'own ordering first, then DoorDash; curbside; event and booking form');
$g = rest_seo_graph($bistro, FALSE)[0];
$ok(($g['potentialAction']['@type'] ?? '') === 'OrderAction' && count($g['potentialAction']['target']) === 2, 'OrderAction in structured data');
$bistro->set('field_venue_booking_url', 'https://booking.example/bistro')->save();
$html = (string) \Drupal::service('renderer')->renderInIsolation($etm->getViewBuilder('node')->view($bistro, 'full'));
$ok(str_contains($html, 'https://booking.example/bistro') && !str_contains($html, 'name="website"'), 'outside booking link replaces the form');
$ok((rest_seo_graph($bistro, FALSE)[0]['acceptsReservations'] ?? '') === 'https://booking.example/bistro', 'booking link in structured data');

// 8b. Catering, reviews, rewards (US).
$cat = $mk(['type' => 'rest_catering', 'title' => 'Taco bar', 'field_catering_serves' => '10–12 people', 'field_catering_price' => '$18 per person', 'field_catering_lead_time' => '48 hours']);
$quote = $mk(['type' => 'rest_review', 'title' => 'Best brunch in town', 'field_review_guest' => 'Ana P.', 'field_review_venue' => $bistro->id()]);
$ok(!$quote->isPublished(), 'guest quote without consent stays unpublished');
$quote->set('field_review_consent', 1)->setPublished()->save();
$ok($quote->isPublished(), 'guest quote with consent can be published');
$bistro->set('field_venue_review_google', 'https://g.page/r/abc/review')->set('field_venue_review_yelp', 'https://phish.example/yelp')->save();
\Drupal::configFactory()->getEditable('rest_loyalty.settings')->set('url', 'https://bistro.toasttab.com/rewards')->set('text', 'Earn a point for every dollar.')->save();
$html = (string) \Drupal::service('renderer')->renderInIsolation($etm->getViewBuilder('node')->view($bistro, 'full'));
$ok(str_contains($html, '>Catering</h2>') && str_contains($html, 'Serves 10–12 people') && str_contains($html, 'Ask about catering'), 'catering section with inquiry');
$ok(str_contains($html, 'Ana P.') && str_contains($html, 'Review us on Google') && !str_contains($html, 'phish.example'), 'quotes and review links only to the platforms');
$ok(str_contains($html, 'Join and start earning'), 'rewards program block');
$ok(in_array('https://g.page/r/abc/review', rest_seo_graph($bistro, FALSE)[0]['sameAs'] ?? [], TRUE), 'review page in sameAs');

$job = $mk(['type' => 'rest_job', 'title' => 'Cook', 'field_job_venue' => $bistro->id(), 'field_job_employment' => 'FULL_TIME']);
$bistro->set('field_venue_hours', "Mon thru Fri 11am–11pm\nSat noon–11pm")->set('field_venue_cuisine', 'New American, Seafood')->set('field_venue_price_range', '$$')->save();
$graph = rest_seo_graph($bistro, FALSE);
$ok(($graph[0]['@type'] ?? '') === 'Restaurant' && count($graph[0]['openingHoursSpecification'] ?? []) === 2 && !empty($graph[0]['specialOpeningHoursSpecification']), 'Restaurant structured data with opening and holiday hours');
$ok(($graph[0]['openingHoursSpecification'][1]['opens'] ?? '') === '12:00' && ($graph[0]['servesCuisine'] ?? []) === ['New American', 'Seafood'] && ($graph[0]['priceRange'] ?? '') === '$$', 'US hours, cuisine and price range');
$menuGraph = rest_seo_graph($main, FALSE);
$ok(($menuGraph[0]['hasMenuSection'][1]['hasMenuItem'][0]['offers']['price'] ?? '') === '289.00', 'Menu structured data with prices');
$ok((rest_seo_graph($job, FALSE)[0]['@type'] ?? '') === 'JobPosting', 'JobPosting structured data');
$front = rest_seo_graph(NULL, TRUE);
$ok(($front[0]['@type'] ?? '') === 'Organization' && count($front[0]['subOrganization']) === 2, 'Organization with venues on the front page');
$ok(in_array('Fill in the phone number.', rest_seo_check($bistro), TRUE) && !in_array('Fill in the address.', rest_seo_check($bistro), TRUE), 'search check lists what is missing');

// 9. Newsletter, analytics, languages.
$nl = \Drupal::service('rest_newsletter.manager');
\Drupal::state()->set('system.test_mail_collector', []);
$ok($nl->subscribe('host@example.cz', ['news', 'menu']) === '', 'newsletter sign-up accepted');
$row = $nl->find('host@example.cz');
$ok($row && $row['status'] === 'pending' && count(\Drupal::state()->get('system.test_mail_collector', [])) === 1, 'confirm email sent');
$ok(array_keys($nl->lists()) === ['news', 'menu', 'offers'], 'restaurant newsletter topics');
$api = \Drupal\rest_newsletter\Controller\ApiController::create(\Drupal::getContainer());
$res = $api->subscribe(Request::create('/api/rest/subscribe', 'POST', [], [], [], [], json_encode(['email' => 'guest@example.cz', 'lists' => ['menu']])));
$ok($res->getStatusCode() === 422 && str_contains((string) $res->getContent(), 'consent_required'), 'API sign-up needs consent');
$res = $api->subscribe(Request::create('/api/rest/subscribe', 'POST', [], [], [], [], json_encode(['email' => 'guest@example.cz', 'lists' => ['menu'], 'consent' => '1'])));
$ok($res->getStatusCode() === 201 && ($nl->find('guest@example.cz')['status'] ?? '') === 'pending', 'API sign-up stored as pending');
$ok(\Drupal::config('rest_analytics.settings')->get('consent') === 'banner', 'analytics waits for consent');
$langs = array_keys(\Drupal::languageManager()->getLanguages());
$ok(in_array('es', $langs, TRUE) && count($langs) >= 2, 'Spanish added: ' . implode(',', $langs));
$ok(\Drupal::service('content_translation.manager')->isEnabled('node', 'rest_dish') && !\Drupal::service('content_translation.manager')->isEnabled('node', 'rest_request'), 'dishes translatable, reservations not');

// 10. Guest tools: menu filter, nutrition, open now, widgets, team, FAQ, press.
$filterMenu = $mk(['type' => 'rest_menu', 'title' => 'Filter test menu']);
$mk(['type' => 'rest_dish', 'title' => 'Peanut noodles', 'field_dish_menu' => $filterMenu->id(), 'field_dish_price' => '$16', 'field_dish_allergens' => 'peanuts, wheat, soy', 'field_dish_diet' => 'vegan']);
$mk(['type' => 'rest_dish', 'title' => 'Garden salad', 'field_dish_menu' => $filterMenu->id(), 'field_dish_price' => '$12', 'field_dish_allergens' => 'none', 'field_dish_diet' => 'vegan, gluten_free', 'field_dish_sodium' => '310', 'field_dish_protein' => '4.5']);
$mk(['type' => 'rest_dish', 'title' => 'Mystery special', 'field_dish_menu' => $filterMenu->id(), 'field_dish_price' => '$20']);
$names = static fn(array $g): array => array_map(static fn($n) => $n->label(), array_merge(...array_values($g)));
$ok($names(rest_dishes_for_menu((int) $filterMenu->id(), ['peanuts'])) === ['Garden salad'], 'allergen filter leaves out unknown and matching dishes');
$ok(count(rest_dishes_for_menu((int) $filterMenu->id(), [], ['vegan'])) === 1 && count($names(rest_dishes_for_menu((int) $filterMenu->id(), [], ['vegan']))) === 2, 'diet filter');
\Drupal::requestStack()->push(Request::create('/menu', 'GET', ['avoid' => ['peanuts', 'bogus']]));
$html = (string) \Drupal::service('renderer')->renderInIsolation(rest_dishes_build((int) $filterMenu->id(), TRUE));
\Drupal::requestStack()->pop();
$ok(str_contains($html, 'Garden salad') && !str_contains($html, 'Peanut noodles') && str_contains($html, 'value="peanuts" checked') && str_contains($html, 'without allergen information'), 'menu filter form and result');
$ok(str_contains($html, '310 mg') && str_contains($html, '4.5 g'), 'nutrition facts');
$salad = current($etm->getStorage('node')->loadByProperties(['type' => 'rest_dish', 'title' => 'Garden salad']));
$ok((rest_dishes_nutrition_schema($salad)['sodiumContent'] ?? '') === '310 mg', 'NutritionInformation');
$ok(\Drupal\rest_dishes\Allergens::fits('', 'vegan', ['peanuts'], []) === FALSE, 'no allergen data is not safe');

$tz = new \DateTimeZone('America/Chicago');
$hours = "Mon thru Thu 11am–10pm\nFri & Sat 11 AM - 1 AM";
$st = \Drupal\rest_seo\OpeningHours::status($hours, new \DateTimeImmutable('2027-01-04 12:00', $tz));
$ok($st['open'] && $st['until'] === '22:00', 'open now until 10 PM');
$st = \Drupal\rest_seo\OpeningHours::status($hours, new \DateTimeImmutable('2027-01-09 00:30', $tz));
$ok($st['open'] && $st['until'] === '01:00', 'still open after midnight');
$ok(rest_venues_clock('22:00') === '10 PM' && rest_venues_clock('09:30') === '9:30 AM', 'US clock');
$allDay = $mk(['type' => 'rest_venue', 'title' => 'All Day Diner', 'field_venue_hours' => 'Daily 12am-11:59pm', 'field_venue_booking_embed' => 'https://www.opentable.com/widget/reservation/loader?rid=1', 'field_venue_order_embed' => 'https://evil.example/order']);
$ok(str_starts_with(rest_venues_open_label(\Drupal\rest_seo\OpeningHours::status('Daily 12am-11:59pm', new \DateTimeImmutable('2027-01-04 12:00', $tz))), 'Open now') && rest_venues_open_status($allDay)['known'], 'open now label');
$ok(rest_venues_open_label(\Drupal\rest_seo\OpeningHours::status($hours, new \DateTimeImmutable('2027-01-04 22:30', $tz))) === 'Closed · opens 11 AM tomorrow', 'closed label with next opening');
$html = (string) \Drupal::service('renderer')->renderInIsolation($etm->getViewBuilder('node')->view($allDay, 'full'));
$ok(str_contains($html, 'rest-open-now'), 'open now on the venue page');
$ok(str_contains($html, '<iframe src="https://www.opentable.com/widget/reservation/loader?rid=1"') && str_contains($html, 'sandbox=') && !str_contains($html, 'evil.example'), 'booking widget framed only from the booking service');
$ok(\Drupal\rest_ordering\Embed::service('https://resy.com.evil.com/') === '' && \Drupal\rest_ordering\Embed::service('https://widgets.resy.com/') === 'Resy', 'widget hosts');

foreach (['rest_person', 'rest_faq', 'rest_press'] as $t) {
  $ok((bool) $etm->getStorage('node_type')->load($t), "node type $t");
}
$chef = $mk(['type' => 'rest_person', 'title' => 'Alex Rivera', 'field_person_role' => 'Executive Chef', 'field_person_venue' => $allDay->id(), 'field_person_awards' => "Best New Chef (2025)\n", 'field_person_instagram' => 'https://evil.example/x']);
$p = rest_team_jsonld($chef);
$ok(($p['jobTitle'] ?? '') === 'Executive Chef' && ($p['award'] ?? []) === ['Best New Chef (2025)'] && !isset($p['sameAs']), 'Person structured data');
$mk(['type' => 'rest_faq', 'title' => 'Is there parking?', 'field_faq_topic' => 'Parking', 'field_rest_body' => ['value' => '<p>Free lot behind the building.</p>', 'format' => 'basic_html']]);
$faq = rest_faq_jsonld(rest_faq_items());
$ok($faq['@type'] === 'FAQPage' && ($faq['mainEntity'][0]['acceptedAnswer']['text'] ?? '') === 'Free lot behind the building.', 'FAQPage structured data');
$mk(['type' => 'rest_press', 'title' => 'Bib Gourmand', 'field_press_kind' => 'award', 'field_press_outlet' => 'Example Guide', 'field_press_venue' => $allDay->id()]);
$g = rest_seo_graph($allDay, FALSE);
$ok(($g[0]['award'] ?? []) === ['Bib Gourmand (Example Guide)'], 'awards in Restaurant structured data');
$html = (string) \Drupal::service('renderer')->renderInIsolation($etm->getViewBuilder('node')->view($allDay, 'full'));
$ok(str_contains($html, 'Meet the team') && str_contains($html, 'Alex Rivera') && str_contains($html, 'Is there parking?'), 'team and FAQ on the venue page');
foreach (['/team', '/faq', '/press'] as $path) {
  $res = \Drupal::service('http_kernel')->handle(Request::create($path));
  $ok($res->getStatusCode() === 200, "$path listing");
}

// Admin experience: roles, Field UI, admin theme, interface translation.
$mh = \Drupal::moduleHandler();
foreach (['field_ui', 'views_ui', 'toolbar', 'menu_ui', 'locale'] as $m) {
  $ok($mh->moduleExists($m), "$m is on");
}
$ok(\Drupal::config('system.theme')->get('admin') === 'default_admin', 'admin theme set');
$editor = \Drupal\user\Entity\Role::load('content_editor');
$ok($editor && $editor->hasPermission('create rest_menu content') && $editor->hasPermission('edit any rest_menu content'), 'content editor can create and edit rest_menu');
$ok(\Drupal\user\Entity\Role::load('administrator') !== NULL, 'administrator role exists');

// Designs: one theme setting picks the look; every design is in designs.css.
$theme_path = \Drupal::service('extension.list.theme')->getPath('rest_base');
$designs_css = (string) file_get_contents(DRUPAL_ROOT . '/' . $theme_path . '/css/designs.css');
foreach (['calm', 'bistro', 'night', 'fresh'] as $d) {
  $ok(str_contains($designs_css, '[data-design="' . $d . '"]'), "design $d in designs.css");
}
$ok(in_array((string) \Drupal::config('rest_base.settings')->get('design'), ['calm', 'bistro', 'night', 'fresh'], TRUE), 'a design is chosen');
$vars = ['html_attributes' => new \Drupal\Core\Template\Attribute()];

if (!function_exists('rest_base_preprocess_html')) {
  require_once DRUPAL_ROOT . '/' . $theme_path . '/rest_base.theme';
}
rest_base_preprocess_html($vars);
$ok(in_array((string) $vars['html_attributes']['data-design'], ['calm', 'bistro', 'night', 'fresh'], TRUE), 'page carries data-design');

// Automatic SEO, alt text drafts and speed.
$ok(\Drupal\rest_media\AltText::fromFilename('city-hall-at-sunset.jpg') === 'City hall at sunset', 'alt draft from a file name');
$ok(\Drupal\rest_media\AltText::fromFilename('IMG_4821.jpg') === '' && \Drupal\rest_media\AltText::fromFilename('PXL_20261220_101530.jpg') === '', 'no alt draft from camera names');
$ok(mb_strlen(\Drupal\rest_seo\AutoMeta::clip(str_repeat('word ', 60))) <= 155, 'descriptions are cut at 155 characters');
$perf = \Drupal::config('system.performance');
$ok($perf->get('css.preprocess') && $perf->get('js.preprocess') && (int) $perf->get('cache.page.max_age') > 0, 'aggregation and page cache on');
$ok(\Drupal::moduleHandler()->moduleExists('page_cache') && \Drupal::moduleHandler()->moduleExists('big_pipe'), 'page cache and BigPipe on');
foreach (\Drupal::entityTypeManager()->getStorage('image_style')->loadMultiple() as $style) {
  $webp = FALSE;
  foreach ($style->getEffects() as $effect) {
    $webp = $webp || $effect->getPluginId() === 'image_convert';
  }
  $ok($webp, 'image style ' . $style->id() . ' saves WebP');
}
if (\Drupal\rest_seo\ShareImage::supported()) {
  $share = \Drupal\rest_seo\ShareImage::url('Budget hearing on February 12', 'Meeting');
  $real = \Drupal::service('file_system')->realpath('public://rest-share/' . basename(parse_url($share, PHP_URL_PATH)));
  $size = $real ? getimagesize($real) : [0, 0];
  $ok($size[0] === 1200 && $size[1] === 630, 'share image is 1200 by 630');
}
$sitemap = (new \Drupal\rest_seo\Controller\SitemapController())->build();
$ok(str_contains((string) $sitemap->getContent(), '<urlset'), 'sitemap.xml builds');

echo "$checks checks, $failures failures\n";
if ($failures) {
  throw new \RuntimeException("$failures smoke check(s) failed.");
}
