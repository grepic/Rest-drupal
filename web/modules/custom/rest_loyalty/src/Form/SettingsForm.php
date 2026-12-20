<?php

declare(strict_types=1);

namespace Drupal\rest_loyalty\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Rewards program settings.
 */
final class SettingsForm extends ConfigFormBase {

  public function getFormId(): string {
    return 'rest_loyalty_settings';
  }

  protected function getEditableConfigNames(): array {
    return ['rest_loyalty.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $c = $this->config('rest_loyalty.settings');
    $form['name'] = ['#type' => 'textfield', '#title' => $this->t('Program name'), '#default_value' => $c->get('name')];
    $form['text'] = ['#type' => 'textarea', '#title' => $this->t('What guests get'), '#default_value' => $c->get('text')];
    $form['url'] = ['#type' => 'url', '#title' => $this->t('Join link (https)'), '#default_value' => $c->get('url')];
    $form['terms_url'] = ['#type' => 'url', '#title' => $this->t('Program terms link (https)'), '#default_value' => $c->get('terms_url')];
    return parent::buildForm($form, $form_state);
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach (['url', 'terms_url'] as $key) {
      $v = trim((string) $form_state->getValue($key));
      if ($v !== '' && !str_starts_with($v, 'https://')) {
        $form_state->setErrorByName($key, $this->t('Use an https address.'));
      }
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('rest_loyalty.settings')
      ->set('name', trim((string) $form_state->getValue('name')))
      ->set('text', trim((string) $form_state->getValue('text')))
      ->set('url', trim((string) $form_state->getValue('url')))
      ->set('terms_url', trim((string) $form_state->getValue('terms_url')))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
