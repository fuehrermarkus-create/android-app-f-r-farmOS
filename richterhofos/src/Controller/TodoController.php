<?php

declare(strict_types=1);

namespace Drupal\richterhofos\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Url;
use Drupal\richterhofos\Hof;
use Drupal\richterhofos\Todo;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * /todo – To-Do-Liste zum Abhaken.
 */
class TodoController extends ControllerBase {

  public function seite(): array {
    $filter = (string) $this->getRequest()->query->get('wer', '');
    $liste = Todo::liste();
    $ich = (int) $this->currentUser()->id();

    // Filter-Chips: alle, mir zugeteilt, je Person, niemand bestimmt.
    $je = [];
    $niemand = 0;
    $mir = 0;
    foreach ($liste['offen'] as $t) {
      if (!$t['wer']) {
        $niemand++;
      }
      foreach ($t['wer_ids'] ?: [] as $uid) {
        $je[$uid] = ($je[$uid] ?? 0) + 1;
      }
      if ($t['wer'] && !$t['wer_ids']) {
        $je['n:' . $t['wer']] = ($je['n:' . $t['wer']] ?? 0) + 1;
      }
      if (in_array($ich, $t['wer_ids'], TRUE)) {
        $mir++;
      }
    }
    $personen = Todo::personen();
    $chips = [['wert' => '', 'text' => 'Alle offenen', 'n' => count($liste['offen'])]];
    if ($mir) {
      $chips[] = ['wert' => 'ich', 'text' => 'Mir zugeteilt', 'n' => $mir];
    }
    foreach ($je as $k => $n) {
      $name = is_int($k) ? ($personen[$k] ?? 'Benutzer ' . $k) : substr((string) $k, 2);
      if (is_int($k) && $k === $ich) {
        continue;
      }
      $chips[] = ['wert' => (string) $k, 'text' => $name, 'n' => $n];
    }
    if ($niemand) {
      $chips[] = ['wert' => '-', 'text' => 'niemand bestimmt', 'n' => $niemand];
    }

    $passt = function (array $t) use ($filter, $ich): bool {
      return match (TRUE) {
        $filter === '' => TRUE,
        $filter === 'ich' => in_array($ich, $t['wer_ids'], TRUE),
        $filter === '-' => $t['wer'] === '',
        str_starts_with($filter, 'n:') => $t['wer'] === substr($filter, 2) && !$t['wer_ids'],
        default => in_array((int) $filter, $t['wer_ids'], TRUE),
      };
    };
    $offen = array_values(array_filter($liste['offen'], $passt));

    $kann_anlegen = $this->entityTypeManager()->getAccessControlHandler('log')->createAccess(Todo::ART);

    return [
      '#attached' => ['library' => ['richterhofos/todo']],
      '#cache' => ['tags' => ['log_list', 'user_list'], 'contexts' => ['url.query_args', 'user']],
      'neu' => $kann_anlegen
        ? ['#type' => 'container', '#attributes' => ['class' => ['rh-todo-karte']], 'form' => $this->formBuilder()->getForm('Drupal\richterhofos\Form\TodoForm')]
        : [],
      'chips' => [
        '#type' => 'inline_template',
        '#template' => '<nav class="rh-chips" aria-label="Nach Person filtern">{% for c in chips %}'
          . '<a class="rh-chip{{ filter == c.wert ? \' is-aktiv\' }}" href="?wer={{ c.wert|url_encode }}">{{ c.text }} <b>{{ c.n }}</b></a>{% endfor %}'
          . '<button type="button" class="rh-chip rh-drucken">Drucken</button></nav>',
        '#context' => ['chips' => $chips, 'filter' => $filter],
      ],
      'offen' => [
        '#type' => 'inline_template',
        '#template' => '<section class="rh-todos"><h2>Offen <span class="rh-todos__zahl">{{ offen|length }}</span></h2>'
          . '{% if offen %}<ul class="rh-todoliste">{% for t in offen %}'
          . '<li class="rh-todo{{ t.ueberfaellig ? \' is-ueberfaellig\' }}">'
          . '{% if t.haken %}<a class="rh-haken" href="{{ t.haken }}" title="Abhaken" aria-label="Abhaken: {{ t.text }}"></a>{% else %}<span class="rh-haken"></span>{% endif %}'
          . '<div class="rh-todo__inhalt"><span class="rh-todo__text">{{ t.text }}</span>'
          . '<span class="rh-todo__info">{% if t.wer %}<span class="rh-todo__wer">👤 {{ t.wer }}</span>{% endif %}'
          . '{% if t.faellig %}<span class="rh-todo__faellig">📅 bis {{ t.faellig_text }}{% if t.ueberfaellig %} – überfällig{% endif %}</span>{% endif %}'
          . '{% if t.notiz %}<span class="rh-todo__notiz">{{ t.notiz }}</span>{% endif %}</span></div>'
          . '{% if t.bearbeiten %}<a class="rh-todo__bearbeiten" href="{{ t.bearbeiten }}" title="Bearbeiten oder löschen">✎</a>{% endif %}'
          . '</li>{% endfor %}</ul>'
          . '{% else %}<p class="rh-leer">{{ filter ? \'Für diese Auswahl ist nichts offen.\' : \'Nichts offen – alles erledigt ✓\' }}</p>{% endif %}</section>',
        '#context' => ['offen' => array_map([$this, 'zeile'], $offen), 'filter' => $filter],
      ],
      'erledigt' => [
        '#type' => 'inline_template',
        '#template' => '{% if erledigt %}<details class="rh-todos rh-todos--erledigt"><summary>Erledigt ({{ erledigt|length }}, die letzten)</summary><ul class="rh-todoliste">{% for t in erledigt %}'
          . '<li class="rh-todo is-erledigt">'
          . '{% if t.haken %}<a class="rh-haken is-an" href="{{ t.haken }}" title="Wieder öffnen" aria-label="Wieder öffnen: {{ t.text }}"></a>{% else %}<span class="rh-haken is-an"></span>{% endif %}'
          . '<div class="rh-todo__inhalt"><span class="rh-todo__text">{{ t.text }}</span>'
          . '<span class="rh-todo__info">erledigt {{ t.datum }}{% if t.wer %} · 👤 {{ t.wer }}{% endif %}</span></div>'
          . '{% if t.bearbeiten %}<a class="rh-todo__bearbeiten" href="{{ t.bearbeiten }}" title="Bearbeiten oder löschen">✎</a>{% endif %}'
          . '</li>{% endfor %}</ul></details>{% endif %}',
        '#context' => ['erledigt' => array_map([$this, 'zeile'], $liste['erledigt'])],
      ],
    ];
  }

  /**
   * Daten einer Zeile für die Vorlage.
   */
  public function zeile(array $t): array {
    $log = $t['log'];
    $query = array_intersect_key($this->getRequest()->query->all(), ['wer' => TRUE]);
    $haken = Url::fromRoute('richterhofos.todo_umschalten', ['log' => $t['id']], ['query' => $query]);
    $bearbeiten = $log->toUrl('edit-form');
    return [
      'text' => $t['text'],
      'wer' => $t['wer'],
      'faellig' => $t['faellig'],
      'faellig_text' => $t['faellig'] ? date('d.m.Y', strtotime($t['faellig'])) : '',
      'ueberfaellig' => $t['ueberfaellig'],
      'notiz' => $t['notiz'],
      'datum' => Hof::datum($t['zeit']),
      'haken' => $haken->access() ? $haken->toString() : NULL,
      'bearbeiten' => $bearbeiten->access() ? $bearbeiten->toString() : NULL,
    ];
  }

  /**
   * Abhaken / wieder öffnen und zurück zur Liste.
   */
  public function umschalten(EntityInterface $log): RedirectResponse {
    if (!Todo::ist($log)) {
      throw new NotFoundHttpException();
    }
    $erledigt = $log->get('status')->value === 'pending';
    Todo::setzen($log, $erledigt);
    $this->messenger()->addStatus(($erledigt ? '✓ Erledigt: ' : 'Wieder offen: ') . $log->label());
    $query = array_intersect_key($this->getRequest()->query->all(), ['wer' => TRUE]);
    $ziel = Url::fromRoute('richterhofos.todo', [], ['query' => $query]);
    return new RedirectResponse($ziel->toString());
  }

}
