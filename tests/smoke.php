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
foreach (['Menus', 'Book a table', 'Gift vouchers', 'Private events and venue hire', 'Stay with us', 'Discover our other venues'] as $h) {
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

echo "$checks checks, $failures failures\n";
if ($failures) {
  throw new \RuntimeException("$failures smoke check(s) failed.");
}
