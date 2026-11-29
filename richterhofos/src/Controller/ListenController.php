<?php

declare(strict_types=1);

namespace Drupal\richterhofos\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\richterhofos\Anbauplan;
use Drupal\richterhofos\Aufzeichnung;
use Drupal\richterhofos\Form\AnbauplanForm;
use Drupal\richterhofos\Hof;
use Drupal\taxonomy\TermInterface;

/**
 * Listen-Übersicht und „Was wächst wo“.
 */
class ListenController extends ControllerBase {

  /**
   * /listen – alle Listen mit Fortschritt.
   */
  public function uebersicht(): array {
    $build = [
      '#attached' => ['library' => ['richterhofos/listen']],
      '#cache' => ['tags' => ['log_list', 'taxonomy_term_list'], 'contexts' => ['user']],
      'kopf' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['rh-kopfzeile']],
        'text' => ['#markup' => '<p class="rh-hinweis">Listen siehst du auch in der App. Häkchen, die du hier oder am Handy setzt, werden abgeglichen.</p>'],
      ],
    ];
    $neu = Url::fromRoute('richterhofos.liste_neu');
    if ($neu->access()) {
      $build['kopf']['neu'] = Link::fromTextAndUrl('+ Neue Liste', $neu)->toRenderable() + [
        '#attributes' => ['class' => ['rh-knopf', 'rh-knopf--haupt']],
      ];
    }

    $karten = [];
    foreach (Hof::listen() as $term) {
      $info = Hof::listenInfo($term);
      $eintraege = Hof::listenEintraege($term);
      $gesamt = count($eintraege);
      $fertig = count(array_filter($eintraege, fn($l) => $l->get('status')->value !== 'pending'));
      $prozent = $gesamt ? (int) round($fertig * 100 / $gesamt) : 0;
      $arbeit = $info['arbeit'] ? Hof::arbeiten()[$info['arbeit']][0] : '';
      $karten[] = [
        'url' => Url::fromRoute('richterhofos.liste', ['taxonomy_term' => $term->id()])->toString(),
        'name' => $info['name'],
        'arbeit' => $arbeit,
        'prozent' => $prozent,
        'fertig' => $fertig,
        'gesamt' => $gesamt,
      ];
    }
    $build['karten'] = [
      '#type' => 'inline_template',
      '#template' => '{% if karten %}<div class="rh-listenraster">{% for k in karten %}'
        . '<a class="rh-listenkarte" href="{{ k.url }}">'
        . '<span class="rh-listenkarte__titel">{{ k.name }}</span>'
        . '{% if k.arbeit %}<span class="rh-marke">{{ k.arbeit }}</span>{% endif %}'
        . '<span class="rh-balken"><span style="width: {{ k.prozent }}%"></span></span>'
        . '<span class="rh-listenkarte__zahl">{{ k.fertig }} von {{ k.gesamt }} Feldern erledigt</span>'
        . '</a>{% endfor %}</div>'
        . '{% else %}<p class="rh-leer">Noch keine Listen. Lege mit „+ Neue Liste“ die erste an, z. B. „Silo erster Schnitt“.</p>{% endif %}',
      '#context' => ['karten' => $karten],
    ];
    return $build;
  }

  /**
   * Titel einer Liste.
   */
  public function titel(TermInterface $taxonomy_term): string {
    return Hof::listenInfo($taxonomy_term)['name'] ?: 'Liste';
  }

  /**
   * /kulturen – welche Frucht steht auf welchem Feld.
   */
  public function kulturen(): array {
    $request = \Drupal::request();
    $filter = (string) $request->query->get('kultur', '');
    $jahr = (int) $request->query->get('jahr', 0);
    if (in_array($jahr, Anbauplan::planjahre(), TRUE)) {
      return $this->plan($jahr, $filter);
    }
    $kulturen = Hof::kulturenJeFeld();
    $felder = Hof::felder();

    // Zusammenfassung je Kulturart.
    $je_art = [];
    $leer = 0;
    foreach ($felder as $id => $feld) {
      if (empty($kulturen[$id])) {
        $leer++;
        continue;
      }
      foreach (array_unique(array_column($kulturen[$id], 'art')) as $art) {
        $je_art[$art] = ($je_art[$art] ?? 0) + 1;
      }
    }
    ksort($je_art, SORT_NATURAL | SORT_FLAG_CASE);
    $blueh = array_flip(Hof::bluehflaechen());

    $chips = [
      '#type' => 'inline_template',
      '#template' => '<nav class="rh-chips" aria-label="Nach Kultur filtern">'
        . '<a class="rh-chip{{ filter == \'\' ? \' is-aktiv\' }}" href="?">Alle <b>{{ alle }}</b></a>'
        . '{% for art, n in arten %}<a class="rh-chip{{ filter == art ? \' is-aktiv\' }}" href="?kultur={{ art|url_encode }}">{{ art }} <b>{{ n }}</b></a>{% endfor %}'
        . '{% if leer %}<a class="rh-chip{{ filter == \'-\' ? \' is-aktiv\' }}" href="?kultur=-">ohne Kultur <b>{{ leer }}</b></a>{% endif %}'
        . '{% if blueh %}<a class="rh-chip rh-chip--blueh{{ filter == \'bluehflaeche\' ? \' is-aktiv\' }}" href="?kultur=bluehflaeche">🌼 Blühflächen <b>{{ blueh }}</b></a>{% endif %}'
        . '<button type="button" class="rh-chip rh-drucken">Drucken</button></nav>',
      '#context' => ['filter' => $filter, 'alle' => count($felder), 'arten' => $je_art, 'leer' => $leer, 'blueh' => count(array_intersect_key($blueh, $felder))],
    ];

    $zeilen = [];
    foreach ($felder as $id => $feld) {
      $hier = $kulturen[$id] ?? [];
      $arten = array_unique(array_column($hier, 'art'));
      $ist_blueh = isset($blueh[(string) $id]);
      if ($filter === '-' && $hier) {
        continue;
      }
      if ($filter === 'bluehflaeche') {
        if (!$ist_blueh) {
          continue;
        }
      }
      elseif ($filter !== '' && $filter !== '-' && !in_array($filter, $arten, TRUE)) {
        continue;
      }
      $url = Hof::link($feld);
      $feldzelle = $url ? Link::fromTextAndUrl($feld->label(), Url::fromUserInput($url)) : $feld->label();
      $schalter = $this->bluehSchalter($feld, $ist_blueh, $filter);
      if ($hier) {
        $namen = [];
        $seit = [];
        foreach ($hier as $k) {
          $namen[] = $k['url']
            ? '<a href="' . $k['url'] . '">' . Html::escape($k['name']) . '</a>'
            : Html::escape($k['name']);
          if ($k['seit']) {
            $seit[] = Hof::datum($k['seit']);
          }
        }
        $zeilen[] = [
          ['data' => $feldzelle, 'class' => ['rh-feld']],
          ['data' => ['#markup' => '<span class="rh-marke">' . Html::escape(implode(', ', $arten)) . '</span>']],
          ['data' => ['#markup' => implode('<br>', $namen)]],
          implode(', ', array_unique($seit)),
          ['data' => $schalter],
        ];
      }
      else {
        $zeilen[] = [
          ['data' => $feldzelle, 'class' => ['rh-feld']],
          ['data' => ['#markup' => '<span class="rh-leer">–</span>']],
          '',
          '',
          ['data' => $schalter],
        ];
      }
    }

    $planjahr = Anbauplan::planjahr();
    return [
      '#attached' => ['library' => ['richterhofos/anbauplan']],
      '#cache' => ['tags' => ['asset_list', 'log_list', 'config:flag_list', Anbauplan::CACHE_TAG], 'contexts' => ['url.query_args', 'user']],
      'reiter' => AnbauplanForm::reiter(NULL),
      'kopf' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['rh-kopfzeile']],
        'hinweis' => ['#markup' => '<p class="rh-hinweis">Kulturen entstehen bei „Aussaat“ (App oder Feldarbeit). Geerntete oder beendete Kulturen archivieren, dann verschwinden sie hier. Was nächstes Jahr wo steht, legst du im Anbauplan fest.</p>'],
        'plan' => $this->planKnopf($planjahr, Anbauplan::gibtEs($planjahr) ? 'Anbauplan ' . $planjahr : '+ Anbauplan ' . $planjahr),
      ],
      'chips' => $chips,
      'tabelle' => [
        '#type' => 'table',
        '#header' => ['Feld', 'Frucht', 'Kultur', 'Seit', 'Blühfläche'],
        '#rows' => $zeilen,
        '#empty' => 'Keine Felder gefunden.',
        '#attributes' => ['class' => ['rh-tabelle']],
      ],
      'zusammenfassung' => Anbauplan::zusammenfassung(Anbauplan::stand((int) date('Y')), $felder, 'Zusammenfassung ' . date('Y')),
    ];
  }

  /**
   * /kulturen?jahr=2027 – Anbauplan ansehen.
   */
  protected function plan(int $jahr, string $filter): array {
    $felder = Hof::felder();
    $gespeichert = Anbauplan::laden($jahr);
    $vorjahr = Anbauplan::stand($jahr - 1);
    $vorschlag = Anbauplan::uebernahme($jahr);
    $da = Anbauplan::gibtEs($jahr);

    $zuordnung = [];
    foreach ($felder as $id => $feld) {
      $k = (string) ($gespeichert[$id]['kultur'] ?? '');
      if (!$da && isset($vorschlag[$id])) {
        $k = $vorschlag[$id];
      }
      $zuordnung[$id] = $k;
    }

    $je = [];
    foreach ($zuordnung as $k) {
      if ($k !== '') {
        $je[$k] = ($je[$k] ?? 0) + 1;
      }
    }
    ksort($je, SORT_NATURAL | SORT_FLAG_CASE);
    $leer = count(array_filter($zuordnung, fn($k) => $k === ''));

    $zeilen = [];
    foreach ($felder as $id => $feld) {
      $k = $zuordnung[$id];
      if ($filter === '-' && $k !== '') {
        continue;
      }
      if ($filter !== '' && $filter !== '-' && $k !== $filter) {
        continue;
      }
      $url = Hof::link($feld);
      $vj = $vorjahr[$id] ?? '';
      $wechsel = $k !== '' && $vj !== '' && mb_strtolower($k) !== mb_strtolower($vj);
      $zeilen[] = [
        ['data' => $url ? Link::fromTextAndUrl($feld->label(), Url::fromUserInput($url)) : $feld->label(), 'class' => ['rh-feld']],
        ['data' => Aufzeichnung::z(Aufzeichnung::feldgroesse($feld)), 'class' => ['rh-zahl-r']],
        ['data' => ['#markup' => $vj !== '' ? Html::escape($vj) : '<span class="rh-leer">–</span>']],
        ['data' => ['#markup' => $k !== ''
          ? '<span class="rh-marke">' . Html::escape($k) . '</span>' . (Anbauplan::istMehrjaehrig($k) && !$wechsel && $vj !== '' ? ' <small class="rh-mehrj">bleibt</small>' : '')
          : '<span class="rh-leer">noch offen</span>',
        ]],
        Html::escape((string) ($gespeichert[$id]['notiz'] ?? '')),
      ];
    }

    $chips = [
      '#type' => 'inline_template',
      '#template' => '<nav class="rh-chips" aria-label="Nach Kultur filtern">'
        . '<a class="rh-chip{{ filter == \'\' ? \' is-aktiv\' }}" href="?jahr={{ jahr }}">Alle <b>{{ alle }}</b></a>'
        . '{% for art, n in arten %}<a class="rh-chip{{ filter == art ? \' is-aktiv\' }}" href="?jahr={{ jahr }}&amp;kultur={{ art|url_encode }}">{{ art }} <b>{{ n }}</b></a>{% endfor %}'
        . '{% if leer %}<a class="rh-chip{{ filter == \'-\' ? \' is-aktiv\' }}" href="?jahr={{ jahr }}&amp;kultur=-">noch offen <b>{{ leer }}</b></a>{% endif %}'
        . '<button type="button" class="rh-chip rh-drucken">Drucken</button></nav>',
      '#context' => ['jahr' => $jahr, 'filter' => $filter, 'alle' => count($felder), 'arten' => $je, 'leer' => $leer],
    ];

    return [
      '#title' => 'Anbauplan ' . $jahr,
      '#attached' => ['library' => ['richterhofos/anbauplan']],
      '#cache' => ['tags' => ['asset_list', 'log_list', 'config:flag_list', Anbauplan::CACHE_TAG], 'contexts' => ['url.query_args', 'user']],
      'reiter' => AnbauplanForm::reiter($jahr),
      'kopf' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['rh-kopfzeile']],
        'hinweis' => ['#markup' => '<p class="rh-hinweis">' . ($da
          ? 'Geplant: was ' . $jahr . ' auf welchem Feld stehen soll.'
          : 'Für ' . $jahr . ' ist noch nichts gespeichert. Mehrjährige Kulturen aus ' . ($jahr - 1) . ' sind schon vorgeschlagen.') . '</p>'],
        'plan' => $this->planKnopf($jahr, $da ? 'Plan bearbeiten' : '+ Anbauplan ' . $jahr . ' erstellen'),
      ],
      'chips' => $chips,
      'tabelle' => [
        '#type' => 'table',
        '#header' => ['Feld', 'Hektar', 'Vorjahr ' . ($jahr - 1), 'Kultur ' . $jahr, 'Sorte / Notiz'],
        '#rows' => $zeilen,
        '#empty' => 'Keine Felder gefunden.',
        '#attributes' => ['class' => ['rh-tabelle']],
      ],
      'zusammenfassung' => Anbauplan::zusammenfassung($zuordnung, $felder, 'Zusammenfassung Anbauplan ' . $jahr . ($da ? '' : ' (Vorschlag)')),
    ];
  }

  protected function planKnopf(int $jahr, string $text): array {
    $url = Url::fromRoute('richterhofos.anbauplan', ['jahr' => $jahr]);
    if (!$url->access()) {
      return [];
    }
    return Link::fromTextAndUrl($text, $url)->toRenderable() + [
      '#attributes' => ['class' => ['rh-knopf', 'rh-knopf--haupt']],
    ];
  }

  /**
   * Knopf in der Spalte „Blühfläche“: zeigt den Stand und schaltet ihn um.
   */
  protected function bluehSchalter($feld, bool $an, string $filter): array {
    $url = Url::fromRoute('richterhofos.bluehflaeche', ['asset' => $feld->id()], ['query' => ['kultur' => $filter]]);
    if (!$url->access()) {
      return ['#markup' => $an ? '🌼' : ''];
    }
    return Link::fromTextAndUrl($an ? '🌼 ja' : '+ markieren', $url)->toRenderable() + [
      '#attributes' => [
        'class' => ['rh-blueh', $an ? 'is-an' : 'is-aus'],
        'title' => $an ? 'Markierung Blühfläche entfernen' : 'Als Blühfläche markieren',
      ],
    ];
  }

  /**
   * Markierung „Blühfläche“ eines Felds umschalten und zurück zur Liste.
   */
  public function bluehflaecheUmschalten(\Drupal\Core\Entity\EntityInterface $asset) {
    Hof::bluehflaecheAnlegen();
    $an = !Hof::istBluehflaeche($asset);
    Hof::setzeBluehflaeche($asset, $an);
    $this->messenger()->addStatus($asset->label() . ($an ? ' ist jetzt als Blühfläche markiert.' : ' ist keine Blühfläche mehr.'));
    $kultur = (string) \Drupal::request()->query->get('kultur', '');
    $ziel = Url::fromRoute('richterhofos.kulturen', [], $kultur !== '' ? ['query' => ['kultur' => $kultur]] : []);
    return new \Symfony\Component\HttpFoundation\RedirectResponse($ziel->toString());
  }

}
