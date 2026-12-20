<?php

declare(strict_types=1);

namespace Drupal\rest_core\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\rest_core\Market;

/**
 * The market the site serves: currency, allergen system and clock.
 */
final class MarketForm extends ConfigFormBase {

  public function getFormId(): string {
    return 'rest_core_market';
  }

  protected function getEditableConfigNames(): array {
    return ['rest_core.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['market'] = [
      '#type' => 'radios',
      '#title' => $this->t('Market'),
      '#default_value' => $this->config('rest_core.settings')->get('market') ?: 'us',
      '#options' => [
        'us' => $this->t('United States: USD, the 9 major allergens, 12-hour clock'),
        'eu' => $this->t('Europe: EUR, the 14 EU allergens, 24-hour clock'),
        'cz' => $this->t('Czech Republic: CZK, the 14 EU allergens, 24-hour clock'),
      ],
    ];
    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $v = (string) $form_state->getValue('market');
    $this->config('rest_core.settings')->set('market', isset(Market::MARKETS[$v]) ? $v : 'us')->save();
    parent::submitForm($form, $form_state);
  }

}
