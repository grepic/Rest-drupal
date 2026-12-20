<?php

declare(strict_types=1);

namespace Drupal\rest_newsletter;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\PrivateKey;
use Drupal\Core\Site\Settings;
use Drupal\Core\Url;
use GuzzleHttp\ClientInterface;

/**
 * Stores subscribers, sends confirm emails and calls the webhook.
 */
final class Manager {

  public const TABLE = 'rest_newsletter_subscriber';

  public function __construct(
    private readonly Connection $db,
    private readonly ConfigFactoryInterface $config,
    private readonly MailManagerInterface $mail,
    private readonly ClientInterface $http,
    private readonly TimeInterface $time,
    private readonly PrivateKey $privateKey,
  ) {}

  public function lists(): array {
    return Newsletter::lists((string) $this->config->get('rest_newsletter.settings')->get('lists'));
  }

  private function secret(): string {
    return $this->privateKey->get() . Settings::getHashSalt() . 'rest_newsletter';
  }

  public function link(string $action, string $email): string {
    return Url::fromRoute('rest_newsletter.link', ['action' => $action], [
      'absolute' => TRUE,
      'query' => ['e' => $email, 't' => Newsletter::token($action, $email, $this->secret())],
    ])->toString();
  }

  public function verify(string $action, string $email, string $token): bool {
    return Newsletter::verify($action, $email, $token, $this->secret());
  }

  public function find(string $email): ?array {
    $row = $this->db->select(self::TABLE, 's')->fields('s')->condition('email', strtolower($email))->execute()->fetchAssoc();
    return $row ?: NULL;
  }

  /**
   * Starts a subscription. Returns '' or an error code.
   */
  public function subscribe(string $email, array $wanted): string {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      return 'email';
    }
    $lists = Newsletter::pick($wanted, $this->lists());
    if (!$lists) {
      return 'lists';
    }
    $row = $this->find($email);
    $this->db->merge(self::TABLE)->key('email', $email)
      ->insertFields(['email' => $email, 'lists' => implode(',', $lists), 'status' => 'pending', 'created' => $this->time->getRequestTime()])
      ->updateFields(['lists' => implode(',', $lists)])
      ->execute();
    if (!$row || $row['status'] !== 'confirmed') {
      $this->mail->mail('rest_newsletter', 'confirm', $email, \Drupal::languageManager()->getDefaultLanguage()->getId(), ['url' => $this->link('confirm', $email)]);
    }
    return '';
  }

  public function setStatus(string $email, string $status): ?array {
    $row = $this->find($email);
    if (!$row) {
      return NULL;
    }
    $fields = ['status' => $status];
    if ($status === 'confirmed') {
      $fields['confirmed'] = $this->time->getRequestTime();
    }
    $this->db->update(self::TABLE)->fields($fields)->condition('id', $row['id'])->execute();
    $this->webhook($status === 'confirmed' ? 'subscribed' : 'unsubscribed', $email, $status === 'confirmed' ? array_filter(explode(',', $row['lists'])) : []);
    return $row;
  }

  public function confirmed(): array {
    return $this->db->select(self::TABLE, 's')->fields('s', ['email', 'lists', 'confirmed'])->condition('status', 'confirmed')->orderBy('email')->execute()->fetchAll(\PDO::FETCH_ASSOC);
  }

  private function webhook(string $event, string $email, array $lists): void {
    $url = (string) $this->config->get('rest_newsletter.settings')->get('webhook');
    if (!str_starts_with($url, 'https://')) {
      return;
    }
    try {
      $this->http->request('POST', $url, ['timeout' => 5, 'json' => ['event' => $event, 'email' => $email, 'lists' => array_values($lists)]]);
    }
    catch (\Throwable $e) {
      \Drupal::logger('rest_newsletter')->warning('Webhook failed: @m', ['@m' => $e->getMessage()]);
    }
  }

}
