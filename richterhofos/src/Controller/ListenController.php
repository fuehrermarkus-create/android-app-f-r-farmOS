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
    $build['termine'] = [
      '#type' => 'inline_template',
      '#template' => '<h2 class="rh-abschnitt">Wann wird gesät? <small>Erntejahr {{ jahr }}</small></h2><div class="rh-termine">{% for b in bloecke %}'
        . '<a class="rh-termin {{ b.klasse }}{{ b.aktiv ? \' is-aktiv\' }}" href="{{ b.url }}">'
        . '<span class="rh-termin__titel">{{ b.titel }}</span><span class="rh-termin__unter">{{ b.unter }}</span>'
        . '<span class="rh-termin__zahl"><b>{{ b.n }}</b> {{ b.n == 1 ? \'Feld\' : \'Felder\' }} · <b>{{ b.ha }}</b> ha</span>'
        . '<span class="rh-termin__kulturen">{{ b.kulturen ?: \'noch nichts geplant\' }}</span></a>{% endfor %}</div>'
        . '{% if anbau %}<p><a class="rh-chip" href="?jahr={{ jahr }}">× Filter aufheben – alle Felder zeigen</a></p>{% endif %}',
      '#context' => ['jahr' => $jahr, 'bloecke' => $bloecke, 'anbau' => $anbau_filter],
    ];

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
    $nutzung = Anbauplan::nutzungJeFeld($felder);
    foreach ($felder as $id => $feld) {
      if (empty($kulturen[$id])) {
        if (isset($nutzung[$id])) {
          $je_art[$nutzung[$id]] = ($je_art[$nutzung[$id]] ?? 0) + 1;
          continue;
        }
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
      if (!$hier && isset($nutzung[$id])) {
        $arten = [$nutzung[$id]];
      }
      $ist_blueh = isset($blueh[(string) $id]);
      if ($filter === '-' && $arten) {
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
          ['data' => ['#markup' => implode(' ', array_map([Anbauplan::class, 'marke'], $arten))]],
          ['data' => ['#markup' => implode('<br>', $namen)]],
          implode(', ', array_unique($seit)),
          ['data' => $schalter],
        ];
      }
      else {
        $zeilen[] = [
          ['data' => $feldzelle, 'class' => ['rh-feld']],
          ['data' => ['#markup' => $arten ? Anbauplan::marke($arten[0]) . ' <small class="rh-mehrj">laut Mehrfachantrag</small>' : '<span class="rh-leer">–</span>']],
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
   * /kulturen?jahr=2027 – Anbauplan ansehen: Kacheln je Kultur, Tabelle je Feld.
   */
  protected function plan(int $jahr, string $filter): array {
    $felder = Hof::felder();
    $plan = Anbauplan::zeilen($jahr, $felder);
    $vorjahr = Anbauplan::stand($jahr - 1);
    $da = Anbauplan::gibtEs($jahr);
    $anbau_filter = (string) \Drupal::request()->query->get('anbau', '');
    if (!in_array($anbau_filter, Anbauplan::ANBAU, TRUE)) {
      $anbau_filter = '';
    }

    $zuordnung = array_map(fn($z) => $z['kultur'], $plan);
    $anbau = array_map(fn($z) => $z['anbau'], $plan);
    $ha = [];
    foreach ($felder as $id => $feld) {
      $ha[$id] = (float) Aufzeichnung::feldgroesse($feld);
    }
    $gesamt_ha = array_sum($ha);

    // Kacheln je Kultur.
    $je = [];
    $termine = [];
    foreach ($zuordnung as $id => $k) {
      $schluessel = $k === '' ? '-' : $k;
      $je[$schluessel]['felder'][] = (string) $felder[$id]->label();
      $je[$schluessel]['ha'] = ($je[$schluessel]['ha'] ?? 0) + $ha[$id];
      if ($k !== '') {
        $je[$k]['anbau'][$anbau[$id]] = TRUE;
        $termine[$anbau[$id]]['n'] = ($termine[$anbau[$id]]['n'] ?? 0) + 1;
        $termine[$anbau[$id]]['ha'] = ($termine[$anbau[$id]]['ha'] ?? 0) + $ha[$id];
        $termine[$anbau[$id]]['kulturen'][$k] = ($termine[$anbau[$id]]['kulturen'][$k] ?? 0) + 1;
      }
    }
    $offen = $je['-'] ?? NULL;
    unset($je['-']);
    uksort($je, fn($x, $y) => ($je[$y]['ha'] <=> $je[$x]['ha']) ?: strnatcasecmp($x, $y));
    $karten = [];
    foreach ($je as $k => $w) {
      $text = implode(' · ', array_map(fn($x) => Anbauplan::anbauText($x, $jahr, TRUE), array_keys($w['anbau'] ?? [])));
      $karten[] = $this->kachel($jahr, $k, $k, Anbauplan::farbe($k), $w, $gesamt_ha, $filter, $text);
    }
    if ($offen) {
      $karten[] = $this->kachel($jahr, '-', 'noch offen', 'rh-k-offen', $offen, $gesamt_ha, $filter, '');
    }

    $bloecke = [];
    foreach (Anbauplan::ANBAU as $x) {
      $t = $termine[$x] ?? ['n' => 0, 'ha' => 0, 'kulturen' => []];
      arsort($t['kulturen']);
      $bloecke[] = [
        'klasse' => 'rh-termin--' . $x,
        'titel' => ['herbst' => '🍂 Herbstanbau ' . ($jahr - 1), 'fruehjahr' => '🌱 Frühjahrsanbau ' . $jahr, 'mehrjaehrig' => '♾ mehrjährig'][$x],
        'unter' => ['herbst' => 'Aussaat Herbst ' . ($jahr - 1) . ', Ernte Sommer ' . $jahr, 'fruehjahr' => 'Aussaat Frühjahr ' . $jahr . ', Ernte ' . $jahr, 'mehrjaehrig' => 'bleibt stehen'][$x],
        'n' => $t['n'],
        'ha' => Aufzeichnung::z((float) $t['ha']),
        'kulturen' => implode(', ', array_map(fn($k, $n) => $k . ' ' . $n, array_keys($t['kulturen']), $t['kulturen'])),
        'aktiv' => $anbau_filter === $x,
        'url' => Url::fromRoute('richterhofos.kulturen', [], ['query' => ['jahr' => $jahr, 'anbau' => $x]])->toString(),
      ];
    }

    $geplant_n = count(array_filter($zuordnung, fn($k) => $k !== ''));
    $geplant_ha = array_sum(array_intersect_key($ha, array_filter($zuordnung, fn($k) => $k !== '')));
    $prozent = count($felder) ? (int) round($geplant_n * 100 / count($felder)) : 0;

    // Tabelle je Feld.
    $zeilen = [];
    foreach ($felder as $id => $feld) {
      $k = $zuordnung[$id];
      if (($filter === '-' && $k !== '') || ($filter !== '' && $filter !== '-' && $k !== $filter)) {
        continue;
      }
      if ($anbau_filter !== '' && $anbau[$id] !== $anbau_filter) {
        continue;
      }
      $url = Hof::link($feld);
      $vj = $vorjahr[$id] ?? '';
      $gleich = $k !== '' && mb_strtolower($k) === mb_strtolower($vj);
      $zeilen[] = [
        'data' => [
          ['data' => $url ? Link::fromTextAndUrl($feld->label(), Url::fromUserInput($url)) : $feld->label(), 'class' => ['rh-feld']],
          ['data' => Aufzeichnung::z($ha[$id] ?: NULL), 'class' => ['rh-zahl-r']],
          ['data' => ['#markup' => $vj !== '' ? '<span class="rh-kmarke rh-kmarke--blass ' . Anbauplan::farbe($vj) . '">' . Html::escape($vj) . '</span>' : '<span class="rh-leer">–</span>']],
          ['data' => ['#markup' => $gleich ? '<span class="rh-pfeil" title="bleibt gleich">＝</span>' : '<span class="rh-pfeil">→</span>'], 'class' => ['rh-pfeilzelle']],
          ['data' => ['#markup' => Anbauplan::marke($k, $plan[$id]['quelle'] === 'gesaet' ? ' <small class="rh-gesaet-marke">schon gesät</small>' : '')]],
          ['data' => Anbauplan::anbauText($anbau[$id], $jahr, TRUE), 'class' => ['rh-anbauzelle']],
          Html::escape($plan[$id]['notiz']),
        ],
        'class' => $k === '' ? ['rh-zeile-offen'] : [],
      ];
    }

    $build = [
      '#title' => 'Anbauplan ' . $jahr,
      '#attached' => ['library' => ['richterhofos/anbauplan']],
      '#cache' => ['tags' => ['asset_list', 'log_list', 'config:flag_list', Anbauplan::CACHE_TAG], 'contexts' => ['url.query_args', 'user']],
      'reiter' => AnbauplanForm::reiter($jahr),
    ];

    if (!$da) {
      $vorgeschlagen = count(array_filter($plan, fn($z) => $z['kultur'] !== ''));
      $build['hero'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['rh-planhero']],
        'text' => ['#type' => 'inline_template',
          '#template' => '<div><h2>Anbauplan {{ jahr }} ist noch nicht angelegt</h2><p>{% if v %}<strong>{{ v }} Felder</strong> sind schon eingetragen (mehrjährige Kulturen und im Herbst gesätes Wintergetreide). {% endif %}Für <strong>{{ offen }} Felder</strong> fehlt noch die Kultur. Leg fest, was {{ jahr }} wo angebaut wird – speichern, fertig.</p></div>',
          '#context' => ['jahr' => $jahr, 'v' => $vorgeschlagen, 'offen' => count($felder) - $vorgeschlagen],
        ],
        'knopf' => $this->planKnopf($jahr, 'Anbauplan ' . $jahr . ' erstellen'),
      ];
    }
    else {
      $build['kopf'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['rh-kopfzeile']],
        'hinweis' => ['#markup' => '<p class="rh-hinweis">Was ' . $jahr . ' auf welchem Feld geerntet wird – Herbstanbau ' . ($jahr - 1) . ' und Frühjahrsanbau ' . $jahr . '. Klick auf eine Kachel zeigt nur deren Felder.</p>'],
        'knoepfe' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['rh-knopfreihe']],
          'drucken' => ['#type' => 'inline_template', '#template' => '<button type="button" class="rh-knopf rh-drucken">Drucken</button>'],
          'plan' => $this->planKnopf($jahr, 'Plan bearbeiten'),
        ],
      ];
    }

    $build['fortschritt'] = [
      '#type' => 'inline_template',
      '#template' => '<div class="rh-fortschritt{{ fertig ? \' is-fertig\' }}">'
        . '<div class="rh-fortschritt__text"><strong>{{ n }} von {{ alle }} Feldern {{ da ? \'geplant\' : \'vorgeschlagen\' }}</strong> · {{ ha }} von {{ gha }} ha{% if fertig %} · ✓ alles geplant{% endif %}</div>'
        . '<div class="rh-balken rh-balken--gross"><span style="width: {{ p }}%"></span></div></div>',
      '#context' => ['n' => $geplant_n, 'alle' => count($felder), 'da' => $da, 'ha' => Aufzeichnung::z($geplant_ha), 'gha' => Aufzeichnung::z($gesamt_ha), 'p' => $prozent, 'fertig' => $geplant_n === count($felder) && $felder],
    ];

    $build['karten'] = [
      '#type' => 'inline_template',
      '#template' => '<h2 class="rh-abschnitt">Kulturen {{ jahr }}</h2><div class="rh-kulturkacheln">{% for k in karten %}'
        . '<a class="rh-kulturkachel {{ k.klasse }}{{ k.aktiv ? \' is-aktiv\' }}" href="{{ k.url }}">'
        . '<span class="rh-kulturkachel__name">{{ k.name }}{% if k.anbau %} <small>{{ k.anbau }}</small>{% endif %}</span>'
        . '<span class="rh-kulturkachel__zahl"><b>{{ k.n }}</b> {{ k.n == 1 ? \'Feld\' : \'Felder\' }} · <b>{{ k.ha }}</b> ha · {{ k.anteil }} %</span>'
        . '<span class="rh-kulturkachel__felder">{{ k.felder }}</span>'
        . '</a>{% endfor %}</div>'
        . '{% if filter %}<p><a class="rh-chip" href="?jahr={{ jahr }}">× Filter aufheben – alle Felder zeigen</a></p>{% endif %}',
      '#context' => ['jahr' => $jahr, 'karten' => $karten, 'filter' => $filter],
    ];

    $build['tabelle'] = [
      '#type' => 'table',
      '#caption' => $anbau_filter !== '' ? 'Felder: ' . Anbauplan::anbauText($anbau_filter, $jahr, TRUE) : ($filter !== '' ? 'Felder: ' . ($filter === '-' ? 'noch offen' : $filter) : 'Alle Felder'),
      '#header' => ['Feld', 'Hektar', 'Vorjahr ' . ($jahr - 1), '', 'Kultur (Ernte ' . $jahr . ')', 'Anbau', 'Sorte / Notiz'],
      '#rows' => $zeilen,
      '#empty' => 'Keine Felder gefunden.',
      '#attributes' => ['class' => ['rh-tabelle', 'rh-planansicht']],
    ];
    $build['zusammenfassung'] = Anbauplan::zusammenfassung($zuordnung, $felder, 'Zusammenfassung Erntejahr ' . $jahr . ($da ? '' : ' (Vorschlag)'), $anbau, $jahr);
    return $build;
  }

  /**
   * Daten einer Kultur-Kachel.
   */
  protected function kachel(int $jahr, string $filterwert, string $name, string $klasse, array $w, float $gesamt_ha, string $filter, string $anbau): array {
    $namen = $w['felder'];
    natcasesort($namen);
    $namen = array_values($namen);
    $text = implode(', ', array_slice($namen, 0, 8)) . (count($namen) > 8 ? ' … und ' . (count($namen) - 8) . ' weitere' : '');
    return [
      'name' => $name,
      'klasse' => $klasse,
      'n' => count($namen),
      'ha' => Aufzeichnung::z($w['ha']),
      'anteil' => $gesamt_ha > 0 ? Aufzeichnung::z($w['ha'] * 100 / $gesamt_ha, 0) : '0',
      'felder' => $text,
      'anbau' => $anbau,
      'aktiv' => $filter === $filterwert,
      'url' => Url::fromRoute('richterhofos.kulturen', [], ['query' => ['jahr' => $jahr, 'kultur' => $filterwert]])->toString(),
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
