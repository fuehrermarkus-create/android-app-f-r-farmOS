<?php

declare(strict_types=1);

namespace Drupal\richterhofos\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\richterhofos\Todo;

/**
 * Neues To-Do: was ist zu tun, optional wer und bis wann.
 */
class TodoForm extends FormBase {

  public function getFormId(): string {
    return 'richterhofos_todo_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attributes']['class'][] = 'rh-todo-neu';
    $form['text'] = [
      '#type' => 'textfield',
      '#title' => 'Was ist zu tun?',
      '#placeholder' => 'z. B. Weidezaun Hausacker reparieren',
      '#required' => TRUE,
      '#maxlength' => 255,
      '#size' => 48,
      '#attributes' => ['autofocus' => 'autofocus', 'autocomplete' => 'off'],
    ];
    $form['wer'] = [
      '#type' => 'select',
      '#title' => 'Wer? (optional)',
      '#options' => Todo::personen(),
      '#empty_option' => '– niemand bestimmt –',
      '#empty_value' => '',
    ];
    $form['faellig'] = [
      '#type' => 'date',
      '#title' => 'Bis wann? (optional)',
    ];
    $form['notiz'] = [
      '#type' => 'textfield',
      '#title' => 'Notiz (optional)',
      '#maxlength' => 500,
      '#size' => 30,
    ];
    $form['aktionen'] = ['#type' => 'actions'];
    $form['aktionen']['speichern'] = [
      '#type' => 'submit',
      '#value' => '+ Hinzufügen',
      '#button_type' => 'primary',
    ];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $f = (string) $form_state->getValue('faellig');
    if ($f !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
      $form_state->setErrorByName('faellig', 'Bitte ein gültiges Datum wählen.');
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $uid = (int) $form_state->getValue('wer');
    $faellig = (string) $form_state->getValue('faellig');
    $log = Todo::anlegen((string) $form_state->getValue('text'), $uid ?: NULL, $faellig ?: NULL, (string) $form_state->getValue('notiz'));
    $this->messenger()->addStatus('To-Do „' . $log->label() . '“ hinzugefügt.');
    $form_state->setRedirect('richterhofos.todo', [], ['query' => array_intersect_key($this->getRequest()->query->all(), ['wer' => TRUE])]);
  }

}
