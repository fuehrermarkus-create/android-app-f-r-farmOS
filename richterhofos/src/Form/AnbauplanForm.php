<?php

declare(strict_types=1);

namespace Drupal\richterhofos\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\richterhofos\Anbauplan;
use Drupal\richterhofos\Aufzeichnung;
use Drupal\richterhofos\Hof;

/**
 * /kulturen/plan/{jahr} – Anbauplan für ein Jahr eingeben.
 */
class AnbauplanForm extends FormBase {

  public function getFormId(): string {
    return 'richterhofos_anbauplan_form';
  }

  public function titel($jahr = 0): string {
    return 'Anbauplan ' . $this->jahr($jahr);
  }

  protected function jahr($jahr): int {
    $jahr = (int) $jahr;
    return in_array($jahr, Anbauplan::planjahre(), TRUE) ? $jahr : Anbauplan::planjahr();
  }

  public function buildForm(array $form, FormStateInterface $form_state, $jahr = 0): array {
    $jahr = $this->jahr($jahr);
    $form_state->set('jahr', $jahr);
    $felder = Hof::felder();
    $plan = Anbauplan::zeilen($jahr, $felder);
    $vorjahr = Anbauplan::stand($jahr - 1);
    $neu = !Anbauplan::gibtEs($jahr);

    $form['#attached']['library'][] = 'richterhofos/anbauplan';
    $form['#attributes']['class'][] = 'rh-anbauplan';
    $form['#cache'] = ['tags' => ['asset_list', 'plant_type', Anbauplan::CACHE_TAG]];
    $form['#attached']['drupalSettings']['richterhofosAnbau'] = [
      'herbst' => Anbauplan::HERBST,
      'mehrjaehrig' => Anbauplan::MEHRJAEHRIG,
    ];

    $form['reiter'] = self::reiter($jahr);
    $form['hinweis'] = [
      '#markup' => '<div class="rh-erntejahr"><strong>Erntejahr ' . $jahr . '</strong>: '
        . '🍂 im <b>Herbst ' . ($jahr - 1) . '</b> gesät (Wintergetreide, Winterraps …) · '
        . '🌱 im <b>Frühjahr ' . $jahr . '</b> gesät (Mais, Soja, Sommergetreide …) · '
        . '♾ <b>mehrjährig</b> (Grünland, Klee, Luzerne).</div>'
        . '<p class="rh-hinweis">Trag je Feld ein, was ' . $jahr . ' geerntet wird. Die Spalte „Anbau“ füllt sich nach der Kultur von selbst und lässt sich ändern. '
        . 'Im Herbst schon gesätes Wintergetreide ist eingetragen (blau). '
        . ($neu ? 'Mehrjährige Kulturen aus ' . ($jahr - 1) . ' sind übernommen (gelb) – überschreiben, wenn umgebrochen wird. ' : '')
        . 'Mehrere Felder auf einmal: links anhaken, oben Kultur eintragen, „Für markierte eintragen“.</p>',
    ];

    $form['sammel'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['rh-sammel']],
      'kultur' => [
        '#type' => 'textfield',
        '#title' => 'Kultur für markierte Felder',
        '#size' => 24,
        '#attributes' => ['list' => 'rh-kulturen', 'autocomplete' => 'off', 'class' => ['rh-sammel-kultur']],
        '#suffix' => Markup::create(Anbauplan::datalist()),
      ],
      'setzen' => ['#markup' => Markup::create(
        '<button type="button" class="button rh-sammel-setzen">Für markierte eintragen</button>'
        . '<button type="button" class="button rh-sammel-vorjahr" title="Leere Felder mit der Kultur des Vorjahres füllen">Leere aus ' . ($jahr - 1) . ' übernehmen</button>'
      )],
    ];

    $form['felder'] = [
      '#type' => 'table',
      '#header' => [
        ['data' => Markup::create('<input type="checkbox" class="rh-alle-felder" title="Alle markieren">'), 'class' => ['rh-spalte-wahl']],
        'Feld', 'Hektar', 'Vorjahr ' . ($jahr - 1), 'Kultur (Ernte ' . $jahr . ')', 'Anbau', 'Sorte / Notiz',
      ],
      '#empty' => 'Noch keine Felder in farmOS.',
      '#attributes' => ['class' => ['rh-tabelle', 'rh-plantabelle']],
      '#tree' => TRUE,
    ];
    foreach ($felder as $id => $feld) {
      $vj = $vorjahr[$id] ?? '';
      $zeile = $plan[$id];
      $kultur = $zeile['kultur'];
      $uebernommen = $zeile['quelle'] === 'vorjahr';
      $gesaet = $zeile['quelle'] === 'gesaet';
      $ha = Aufzeichnung::feldgroesse($feld);
      $form['felder'][$id] = [
        '#attributes' => ['class' => array_filter([$uebernommen ? 'rh-uebernommen' : '', $gesaet ? 'rh-gesaet' : ''])],
        'wahl' => [
          '#type' => 'checkbox',
          '#title' => 'markieren',
          '#title_display' => 'invisible',
          '#attributes' => ['class' => ['rh-feld-wahl']],
        ],
        'feld' => ['#markup' => '<strong>' . Html::escape((string) $feld->label()) . '</strong>'],
        'ha' => ['#markup' => '<span class="rh-ha" data-ha="' . ($ha ?? 0) . '">' . Aufzeichnung::z($ha) . '</span>'],
        'vorjahr' => ['#markup' => $vj !== ''
          ? '<span class="rh-vorjahr rh-kmarke rh-kmarke--blass ' . Anbauplan::farbe($vj) . '" data-kultur="' . Html::escape($vj) . '">' . Html::escape($vj) . '</span>'
          : '<span class="rh-leer">–</span>',
        ],
        'kultur' => [
          '#type' => 'textfield',
          '#title' => 'Kultur ' . $jahr,
          '#title_display' => 'invisible',
          '#default_value' => $kultur,
          '#size' => 22,
          '#maxlength' => 80,
          '#attributes' => ['list' => 'rh-kulturen', 'autocomplete' => 'off', 'class' => ['rh-plan-kultur']],
          '#description' => $uebernommen ? 'aus ' . ($jahr - 1) . ' übernommen' : ($gesaet ? 'schon gesät' : NULL),
        ],
        'anbau' => [
          '#type' => 'select',
          '#title' => 'Anbau',
          '#title_display' => 'invisible',
          '#options' => Anbauplan::anbauOptionen($jahr),
          '#empty_option' => '–',
          '#empty_value' => '',
          '#default_value' => $zeile['anbau'],
          '#attributes' => ['class' => ['rh-plan-anbau']],
        ],
        'notiz' => [
          '#type' => 'textfield',
          '#title' => 'Notiz',
          '#title_display' => 'invisible',
          '#default_value' => $zeile['notiz'],
          '#size' => 18,
          '#maxlength' => 120,
        ],
      ];
    }

    $form['live'] = ['#markup' => '<div class="rh-plan-live" aria-live="polite"></div>'];

    $form['aktionen'] = ['#type' => 'actions'];
    $form['aktionen']['speichern'] = [
      '#type' => 'submit',
      '#value' => 'Anbauplan ' . $jahr . ' speichern',
      '#button_type' => 'primary',
    ];
    $form['aktionen']['ansehen'] = [
      '#type' => 'link',
      '#title' => 'Zur Übersicht',
      '#url' => Url::fromRoute('richterhofos.kulturen', [], ['query' => ['jahr' => $jahr]]),
      '#attributes' => ['class' => ['button']],
    ];

    // Zusammenfassung des gespeicherten Stands.
    $form['zusammenfassung'] = Anbauplan::zusammenfassung(array_map(fn($z) => $z['kultur'], $plan), $felder, 'Zusammenfassung Erntejahr ' . $jahr . ($neu ? ' (Vorschlag, noch nicht gespeichert)' : ''), array_map(fn($z) => $z['anbau'], $plan), $jahr);
    $form['zusammenfassung']['#weight'] = 200;

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $jahr = (int) $form_state->get('jahr');
    $plan = [];
    foreach ((array) $form_state->getValue('felder') as $id => $zeile) {
      $kultur = trim(preg_replace('/\s+/u', ' ', (string) ($zeile['kultur'] ?? '')));
      $notiz = trim((string) ($zeile['notiz'] ?? ''));
      $anbau = (string) ($zeile['anbau'] ?? '');
      if ($kultur === '' && $notiz === '') {
        continue;
      }
      if ($kultur !== '' && !in_array($anbau, Anbauplan::ANBAU, TRUE)) {
        $anbau = Anbauplan::anbauzeit($kultur);
      }
      $plan[(int) $id] = ['kultur' => $kultur, 'anbau' => $kultur === '' ? '' : $anbau, 'notiz' => $notiz];
    }
    Anbauplan::speichern($jahr, $plan);
    $n = count(array_filter($plan, fn($z) => $z['kultur'] !== ''));
    $this->messenger()->addStatus('Anbauplan ' . $jahr . ' gespeichert: ' . $n . ' Felder geplant.');
    $form_state->setRedirect('richterhofos.kulturen', [], ['query' => ['jahr' => $jahr]]);
  }

  /**
   * Reiter „Jetzt 2026“ / „Plan 2027“ … oben auf den Kulturseiten.
   *
   * @param int|null $plan
   *   Geplantes Jahr, das gerade angezeigt wird; NULL = aktueller Stand.
   */
  public static function reiter(?int $plan): array {
    $jetzt = (int) date('Y');
    $eintraege = [[
      'url' => Url::fromRoute('richterhofos.kulturen')->toString(),
      'text' => 'Jetzt ' . $jetzt,
      'aktiv' => $plan === NULL,
    ]];
    foreach (Anbauplan::planjahre() as $j) {
      // Plan fürs laufende Jahr nur zeigen, wenn es einen gibt.
      if ($j === $jetzt && !Anbauplan::gibtEs($j) && $plan !== $j) {
        continue;
      }
      $eintraege[] = [
        'url' => Url::fromRoute('richterhofos.kulturen', [], ['query' => ['jahr' => $j]])->toString(),
        'text' => 'Plan ' . $j,
        'aktiv' => $plan === $j,
        'neu' => !Anbauplan::gibtEs($j),
      ];
    }
    return [
      '#type' => 'inline_template',
      '#template' => '<nav class="rh-reiter" aria-label="Jahr">{% for e in eintraege %}<a class="rh-reiter__tab{{ e.aktiv ? \' is-aktiv\' }}{{ e.neu ? \' is-neu\' }}" href="{{ e.url }}">{{ e.text }}{% if e.neu %} <small>noch leer</small>{% endif %}</a>{% endfor %}</nav>',
      '#context' => ['eintraege' => $eintraege],
    ];
  }

}
