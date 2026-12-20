<?php

declare(strict_types=1);

namespace Drupal\rest_reservations;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\node\NodeInterface;

/**
 * Validates, stores and emails a reservation or inquiry.
 */
final class RequestHandler {

  public const ITEM_BUNDLES = ['rest_voucher', 'rest_space', 'rest_apartment'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly MailManagerInterface $mail,
    private readonly ConfigFactoryInterface $config,
    private readonly LanguageManagerInterface $languages,
    private readonly TimeInterface $time,
  ) {}

  public static function typeLabels(): array {
    return [
      'table' => t('Table'),
      'voucher' => t('Gift card'),
      'rental' => t('Private event'),
      'catering' => t('Catering'),
      'apartment' => t('Apartment'),
      'other' => t('Other'),
    ];
  }

  public static function errorText(string $code): string {
    return (string) match ($code) {
      'name_required' => t('Enter your name.'),
      'email_invalid' => t('Enter an email address like name@example.com.'),
      'phone_invalid' => t('Enter a phone number with digits only, e.g. (555) 123-4567.'),
      'date_invalid' => t('Choose a date.'),
      'date_past' => t('Choose today or a later date.'),
      'time_invalid' => t('Choose a time.'),
      'people_invalid' => t('Enter the number of guests.'),
      'consent_required' => t('Please agree so we can reply to you.'),
      default => $code,
    };
  }

  /**
   * @return array{ok: bool, errors: array<string,string>, id?: int}
   */
  public function submit(array $input): array {
    $now = $this->time->getRequestTime();
    $today = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d');
    $result = Request::validate($input, $now, $today);
    if ($result['spam']) {
      return ['ok' => TRUE, 'errors' => []];
    }
    if ($result['errors']) {
      return ['ok' => FALSE, 'errors' => $result['errors']];
    }
    $d = $result['data'];
    $nodes = $this->entityTypeManager->getStorage('node');
    $venue = $d['venue'] ? $nodes->load($d['venue']) : NULL;
    if (!$venue instanceof NodeInterface || $venue->bundle() !== 'rest_venue' || !$venue->isPublished()) {
      $venue = NULL;
    }
    $item = $d['item'] ? $nodes->load($d['item']) : NULL;
    if (!$item instanceof NodeInterface || !in_array($item->bundle(), self::ITEM_BUNDLES, TRUE) || !$item->isPublished()) {
      $item = NULL;
    }
    $types = self::typeLabels();
    $title = sprintf('%s – %s%s', $types[$d['type']], $d['name'], $d['date'] ? ' – ' . trim($d['date'] . ' ' . $d['time']) : '');
    $values = [
      'type' => 'rest_request',
      'title' => mb_substr($title, 0, 255),
      'status' => 0,
      'uid' => 0,
      'field_request_status' => 'new',
      'field_request_type' => $d['type'],
      'field_request_name' => $d['name'],
      'field_request_email' => $d['email'],
      'field_request_phone' => $d['phone'],
      'field_request_date' => $d['date'] ?: NULL,
      'field_request_time' => $d['time'],
      'field_request_people' => $d['people'] !== '' ? (int) $d['people'] : NULL,
      'field_request_venue' => $venue?->id(),
      'field_request_item' => $item ? $item->label() : '',
      'field_request_message' => $d['message'],
    ];
    $node = $nodes->create($values);
    if ($node->hasField('moderation_state')) {
      $node->set('moderation_state', 'draft');
    }
    $node->save();

    $to = $venue && !$venue->get('field_venue_reservation_email')->isEmpty()
      ? (string) $venue->get('field_venue_reservation_email')->value
      : (string) $this->config->get('system.site')->get('mail');
    $lines = array_filter([
      t('Type') . ': ' . $types[$d['type']] . ($item ? ' – ' . $item->label() : ''),
      $venue ? t('Venue') . ': ' . $venue->label() : '',
      t('Name') . ': ' . $d['name'],
      t('Email') . ': ' . $d['email'],
      $d['phone'] ? t('Phone') . ': ' . $d['phone'] : '',
      $d['date'] ? t('Date') . ': ' . trim($d['date'] . ' ' . $d['time']) : '',
      $d['people'] ? t('Guests') . ': ' . $d['people'] : '',
      $d['message'] ? "\n" . $d['message'] : '',
    ]);
    $langcode = $this->languages->getDefaultLanguage()->getId();
    $params = ['title' => $title, 'lines' => $lines, 'reply_to' => $d['email'], 'node' => $node];
    $this->mail->mail('rest_reservations', 'venue', $to, $langcode, $params, $d['email']);
    $this->mail->mail('rest_reservations', 'guest', $d['email'], $langcode, $params);
    return ['ok' => TRUE, 'errors' => [], 'id' => (int) $node->id()];
  }

}
