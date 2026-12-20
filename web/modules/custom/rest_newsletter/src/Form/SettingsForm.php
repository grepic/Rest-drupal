<?php

declare(strict_types=1);

namespace Drupal\rest_newsletter\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Topics, webhook, subscriber count and CSV export.
 */
final class SettingsForm extends ConfigFormBase {

  protected function getEditableConfigNames(): array {
    return ['rest_newsletter.settings'];
  }

  public function getFormId(): string {
    return 'rest_newsletter_settings';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $c = $this->config('rest_newsletter.settings');
    $count = count(\Drupal::service('rest_newsletter.manager')->confirmed());
    $form['count'] = [
      '#type' => 'item',
      '#markup' => $this->formatPlural($count, '1 confirmed subscriber.', '@count confirmed subscribers.'),
      'export' => ['#type' => 'link', '#title' => $this->t('Download CSV'), '#url' => Url::fromRoute('rest_newsletter.export'), '#attributes' => ['class' => ['button']]],
    ];
    $form['lists'] = ['#type' => 'textarea', '#title' => $this->t('Topics (one "key | Label" per line)'), '#default_value' => $c->get('lists')];
    $form['webhook'] = ['#type' => 'url', '#title' => $this->t('Webhook for your mailing tool (optional, https)'), '#default_value' => $c->get('webhook')];
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $url = trim((string) $form_state->getValue('webhook'));
    if ($url !== '' && !str_starts_with($url, 'https://')) {
      $form_state->setErrorByName('webhook', $this->t('The webhook must use https.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('rest_newsletter.settings')
      ->set('lists', (string) $form_state->getValue('lists'))
      ->set('webhook', trim((string) $form_state->getValue('webhook')))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
