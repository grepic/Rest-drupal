<?php

declare(strict_types=1);

namespace Drupal\rest_reservations\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\rest_reservations\Request;
use Drupal\rest_reservations\RequestHandler;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reservation and inquiry form. Works without JavaScript.
 */
final class ReservationForm extends FormBase {

  private RequestHandler $handler;

  public static function create(ContainerInterface $container): static {
    $form = new static();
    $form->handler = $container->get('rest_reservations.handler');
    return $form;
  }

  public function getFormId(): string {
    return 'rest_reservation_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?int $venue = NULL): array {
    $query = $this->getRequest()->query;
    $type = in_array($query->get('type'), Request::TYPES, TRUE) ? $query->get('type') : 'table';
    $venue = $venue ?: (int) $query->get('venue');
    $venues = function_exists('rest_venues_all') ? rest_venues_all() : [];

    $form['#attributes']['class'][] = 'rest-request';
    $form['#attributes']['novalidate'] = 'novalidate';
    $form['type'] = [
      '#type' => 'select',
      '#title' => $this->t('I would like'),
      '#options' => RequestHandler::typeLabels(),
      '#default_value' => $type,
    ];
    if (count($venues) > 1) {
      $form['venue'] = [
        '#type' => 'select',
        '#title' => $this->t('Venue'),
        '#options' => array_map(static fn($v) => $v->label(), $venues),
        '#default_value' => $venue ?: array_key_first($venues),
      ];
    }
    else {
      $form['venue'] = ['#type' => 'value', '#value' => $venue ?: (int) array_key_first($venues)];
    }
    $form['item'] = ['#type' => 'value', '#value' => (int) $query->get('item')];
    $form['when'] = ['#type' => 'container', '#attributes' => ['class' => ['rest-row']]];
    $form['when']['date'] = ['#type' => 'date', '#title' => $this->t('Date'), '#attributes' => ['min' => date('Y-m-d')]];
    $form['when']['time'] = ['#type' => 'textfield', '#title' => $this->t('Time'), '#default_value' => '19:00', '#size' => 5, '#attributes' => ['type' => 'time', 'step' => 900]];
    $form['when']['people'] = ['#type' => 'number', '#title' => $this->t('Guests'), '#default_value' => 2, '#min' => 1, '#max' => 200];
    $form['name'] = ['#type' => 'textfield', '#title' => $this->t('Name'), '#attributes' => ['autocomplete' => 'name']];
    $form['email'] = ['#type' => 'email', '#title' => $this->t('Email'), '#attributes' => ['autocomplete' => 'email']];
    $form['phone'] = ['#type' => 'tel', '#title' => $this->t('Phone'), '#attributes' => ['autocomplete' => 'tel']];
    $form['message'] = ['#type' => 'textarea', '#title' => $this->t('Message (optional)'), '#rows' => 3];
    $form['consent'] = ['#type' => 'checkbox', '#title' => $this->t('I agree that you keep my details to handle this request.')];
    $form['website'] = ['#type' => 'textfield', '#title' => 'Website', '#attributes' => ['autocomplete' => 'off', 'tabindex' => '-1'], '#wrapper_attributes' => ['class' => ['rest-hp'], 'aria-hidden' => 'true']];
    $form['started'] = ['#type' => 'hidden', '#value' => (string) \Drupal::time()->getRequestTime()];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Send request'), '#attributes' => ['class' => ['rest-button']]];
    $form['#cache']['max-age'] = 0;
    return $form;
  }

  private function input(FormStateInterface $form_state): array {
    $values = $form_state->getValues();
    $values['started'] = $form_state->getUserInput()['started'] ?? '';
    $values['website'] = $form_state->getUserInput()['website'] ?? '';
    return $values;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $now = \Drupal::time()->getRequestTime();
    $today = (new \DateTimeImmutable('@' . $now))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d');
    foreach (Request::validate($this->input($form_state), $now, $today)['errors'] as $field => $code) {
      $form_state->setErrorByName($field, RequestHandler::errorText($code));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->handler->submit($this->input($form_state));
    $this->messenger()->addStatus($this->t('Thank you, we have your request. We will confirm by email or phone. It is not confirmed until you hear from us.'));
    $form_state->setRedirectUrl(Url::fromRoute('<current>'));
  }

}
