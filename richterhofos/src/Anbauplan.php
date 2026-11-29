<?php

declare(strict_types=1);

namespace Drupal\richterhofos;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\Cache;

/**
 * Anbauplan: was im kommenden Jahr auf welchem Feld stehen soll.
 *
 * Gespeichert in der Datenbank (Key-Value-Sammlung „richterhofos_anbauplan“,
 * Schlüssel = Jahr). Wert: [Feld-ID => ['kultur' => …, 'notiz' => …]].
 * Damit ist der Plan in jeder Datenbanksicherung enthalten.
 */
class Anbauplan {

  const SAMMLUNG = 'richterhofos_anbauplan';
  const CACHE_TAG = 'richterhofos_anbauplan';

  /**
   * Wortteile mehrjähriger Kulturen – werden vom Vorjahr übernommen.
   */
  const MEHRJAEHRIG = [
    'dauergrün', 'grünland', 'wiese', 'weide', 'egart', 'mähwiese', 'hutweide',
    'klee', 'luzerne', 'ackerfutter', 'feldfutter', 'blühfläche', 'biodiversität',
  ];

  /**
   * Wortteile von Kulturen, die im Herbst gesät werden (für die Ernte im
   * folgenden Sommer).
   */
  const HERBST = ['winter', 'triticale', 'dinkel', 'roggen', 'emmer', 'einkorn'];

  /**
   * Anbauzeitpunkte. Der Plan gilt immer für das Erntejahr.
   */
  const ANBAU = ['herbst', 'fruehjahr', 'mehrjaehrig'];

  /**
   * Vorschläge im Eingabefeld (dazu kommen alle Pflanzenarten aus farmOS).
   */
  const VORSCHLAEGE = [
    'Dauergrünland', 'Kleegras', 'Luzerne', 'Rotklee', 'Wechselwiese',
    'Silomais', 'Körnermais', 'Winterweizen', 'Wintergerste', 'Sommergerste',
    'Triticale', 'Winterroggen', 'Hafer', 'Dinkel', 'Winterraps', 'Sojabohne',
    'Ackerbohne', 'Erbse', 'Sonnenblume', 'Zuckerrübe', 'Kartoffel',
    'Zwischenfrucht', 'Blühfläche', 'Brache',
  ];

  /**
   * Das Jahr, das standardmäßig geplant wird (nächstes Jahr).
   */
  public static function planjahr(): int {
    return (int) date('Y') + 1;
  }

  /**
   * Jahre, die geplant werden können.
   */
  public static function planjahre(): array {
    $jetzt = (int) date('Y');
    return [$jetzt, $jetzt + 1, $jetzt + 2];
  }

  public static function laden(int $jahr): array {
    $plan = \Drupal::keyValue(self::SAMMLUNG)->get((string) $jahr, []);
    return is_array($plan) ? $plan : [];
  }

  public static function speichern(int $jahr, array $plan): void {
    \Drupal::keyValue(self::SAMMLUNG)->set((string) $jahr, $plan);
    Cache::invalidateTags([self::CACHE_TAG]);
  }

  public static function gibtEs(int $jahr): bool {
    return \Drupal::keyValue(self::SAMMLUNG)->has((string) $jahr);
  }

  /**
   * Ist das eine mehrjährige Kultur (Grünland, Klee, Luzerne …)?
   */
  public static function istMehrjaehrig(?string $kultur): bool {
    $k = mb_strtolower(trim((string) $kultur));
    if ($k === '') {
      return FALSE;
    }
    foreach (self::MEHRJAEHRIG as $teil) {
      if (str_contains($k, $teil)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Was im Jahr $jahr auf jedem Feld steht bzw. stand: [Feld-ID => Kultur].
   *
   * Laufendes Jahr: aktive Kulturen aus farmOS; fehlt dort etwas, hilft ein
   * gespeicherter Plan für dieses Jahr, danach die Markierung Blühfläche.
   * Künftige Jahre: nur der Plan.
   */
  public static function stand(int $jahr): array {
    $plan = array_map(fn($z) => (string) ($z['kultur'] ?? ''), self::laden($jahr));
    $plan = array_filter($plan, fn($k) => $k !== '');
    if ($jahr > (int) date('Y')) {
      return $plan;
    }
    $stand = [];
    foreach (self::pflanzen() as $id => $kulturen) {
      $kulturen = array_filter($kulturen, fn($k) => $k['erntejahr'] <= $jahr);
      $arten = array_values(array_unique(array_column($kulturen, 'art')));
      if ($arten) {
        $stand[$id] = implode(', ', $arten);
      }
    }
    $stand += $plan;
    foreach (Hof::bluehflaechen() as $id) {
      $stand[$id] ??= 'Blühfläche';
    }
    $stand += self::nutzungJeFeld();
    return $stand;
  }

  /**
   * Grünland laut Feldnotiz (z. B. „Nutzungsart G – Grünland“ aus dem
   * Mehrfachantrag-Import) → [Feld-ID => 'Dauergrünland'].
   */
  public static function nutzungJeFeld(?array $felder = NULL): array {
    $ergebnis = [];
    foreach ($felder ?? Hof::felder() as $id => $feld) {
      $notiz = $feld->hasField('notes') ? (string) $feld->get('notes')->value : '';
      if (preg_match('/Nutzungsart\s*G\b|Dauergrünland|Grünland/iu', strip_tags($notiz))) {
        $ergebnis[$id] = 'Dauergrünland';
      }
    }
    return $ergebnis;
  }

  /**
   * CSS-Klasse für die Farbe einer Kultur.
   */
  public static function farbe(?string $kultur): string {
    $k = mb_strtolower(trim((string) $kultur));
    $gruppen = [
      'klee' => ['klee', 'luzerne', 'ackerfutter', 'feldfutter'],
      'gras' => ['grünland', 'wiese', 'weide', 'egart', 'gras'],
      'mais' => ['mais'],
      'getreide' => ['weizen', 'gerste', 'roggen', 'triticale', 'hafer', 'dinkel', 'getreide', 'emmer'],
      'oel' => ['raps', 'sonnenblume', 'lein', 'mohn', 'kürbis'],
      'leguminose' => ['soja', 'bohne', 'erbse', 'linse', 'lupine'],
      'hack' => ['rübe', 'kartoffel', 'erdäpfel', 'gemüse'],
      'blueh' => ['blüh', 'biodivers'],
      'brache' => ['brache', 'zwischenfrucht', 'begrünung'],
    ];
    if ($k === '') {
      return 'rh-k-offen';
    }
    foreach ($gruppen as $klasse => $teile) {
      foreach ($teile as $t) {
        if (str_contains($k, $t)) {
          return 'rh-k-' . $klasse;
        }
      }
    }
    return 'rh-k-x' . (crc32($k) % 4);
  }

  /**
   * Farbige Marke für eine Kultur (HTML).
   */
  public static function marke(?string $kultur, string $zusatz = ''): string {
    $kultur = trim((string) $kultur);
    if ($kultur === '') {
      return '<span class="rh-kmarke rh-k-offen">noch offen</span>';
    }
    return '<span class="rh-kmarke ' . self::farbe($kultur) . '">' . Html::escape($kultur) . '</span>' . $zusatz;
  }

  /**
   * Vorschlag für das Planjahr: mehrjährige Kulturen aus dem Vorjahr.
   */
  public static function uebernahme(int $jahr): array {
    return array_filter(self::stand($jahr - 1), [self::class, 'istMehrjaehrig']);
  }

  /**
   * Anbauzeitpunkt raten: mehrjährig, Herbst (Wintergetreide …) oder Frühjahr.
   */
  public static function anbauzeit(?string $kultur): string {
    $k = mb_strtolower(trim((string) $kultur));
    if ($k === '') {
      return '';
    }
    if (self::istMehrjaehrig($k)) {
      return 'mehrjaehrig';
    }
    foreach (self::HERBST as $teil) {
      if (str_contains($k, $teil)) {
        return 'herbst';
      }
    }
    return 'fruehjahr';
  }

  /**
   * „Herbst 2026“, „Frühjahr 2027“ oder „mehrjährig“ für das Erntejahr $jahr.
   */
  public static function anbauText(?string $anbau, int $jahr, bool $symbol = FALSE): string {
    $texte = [
      'herbst' => ['🍂', 'Herbst ' . ($jahr - 1)],
      'fruehjahr' => ['🌱', 'Frühjahr ' . $jahr],
      'mehrjaehrig' => ['♾', 'mehrjährig'],
    ];
    if (!isset($texte[(string) $anbau])) {
      return '';
    }
    return ($symbol ? $texte[$anbau][0] . ' ' : '') . $texte[$anbau][1];
  }

  /**
   * Optionen für die Auswahl „Anbau“.
   */
  public static function anbauOptionen(int $jahr): array {
    $o = [];
    foreach (self::ANBAU as $a) {
      $o[$a] = self::anbauText($a, $jahr, TRUE);
    }
    return $o;
  }

  /**
   * Aktive Kulturen in farmOS je Feld, mit Erntejahr.
   *
   * Herbstkulturen (Wintergetreide, Winterraps …), die ab Juli gesät wurden,
   * gehören zur Ernte im nächsten Jahr.
   */
  public static function pflanzen(): array {
    static $cache = NULL;
    if ($cache !== NULL) {
      return $cache;
    }
    $jetzt = (int) date('Y');
    $cache = [];
    foreach (Hof::kulturenJeFeld() as $id => $kulturen) {
      foreach ($kulturen as $k) {
        $seit = $k['seit'] ?? NULL;
        $jahr = $seit ? (int) date('Y', $seit) : $jetzt;
        if ($seit && (int) date('n', $seit) >= 7 && self::anbauzeit($k['art']) === 'herbst') {
          $jahr++;
        }
        $k['erntejahr'] = min($jahr, $jetzt + 1);
        $cache[$id][] = $k;
      }
    }
    return $cache;
  }

  /**
   * Im Herbst schon gesäte Kulturen für das Erntejahr $jahr: [Feld-ID => Kultur].
   */
  public static function herbstsaaten(int $jahr): array {
    $ergebnis = [];
    foreach (self::pflanzen() as $id => $kulturen) {
      $arten = array_unique(array_column(array_filter($kulturen, fn($k) => $k['erntejahr'] === $jahr && $jahr > (int) date('Y')), 'art'));
      if ($arten) {
        $ergebnis[$id] = implode(', ', $arten);
      }
    }
    return $ergebnis;
  }

  /**
   * Der Plan, wie er gilt: [Feld-ID => kultur, anbau, notiz, quelle].
   *
   * Quelle: plan (gespeichert), gesaet (im Herbst schon gesät),
   * vorjahr (mehrjährig übernommen, nur solange nichts gespeichert ist), leer.
   */
  public static function zeilen(int $jahr, array $felder): array {
    $gespeichert = self::laden($jahr);
    $da = self::gibtEs($jahr);
    $gesaet = self::herbstsaaten($jahr);
    $vorjahr = self::stand($jahr - 1);
    $zeilen = [];
    foreach ($felder as $id => $feld) {
      $g = $gespeichert[$id] ?? [];
      $kultur = trim((string) ($g['kultur'] ?? ''));
      $z = ['kultur' => '', 'anbau' => '', 'notiz' => (string) ($g['notiz'] ?? ''), 'quelle' => 'leer'];
      if ($kultur !== '') {
        $z['kultur'] = $kultur;
        $z['anbau'] = in_array($g['anbau'] ?? '', self::ANBAU, TRUE) ? $g['anbau'] : self::anbauzeit($kultur);
        $z['quelle'] = 'plan';
      }
      elseif (isset($gesaet[$id])) {
        $z['kultur'] = $gesaet[$id];
        $z['anbau'] = 'herbst';
        $z['quelle'] = 'gesaet';
      }
      elseif (!$da && self::istMehrjaehrig($vorjahr[$id] ?? '')) {
        $z['kultur'] = $vorjahr[$id];
        $z['anbau'] = 'mehrjaehrig';
        $z['quelle'] = 'vorjahr';
      }
      $zeilen[$id] = $z;
    }
    return $zeilen;
  }

  /**
   * Alle bekannten Kulturnamen für die Auswahlliste.
   */
  public static function vorschlaege(): array {
    $namen = self::VORSCHLAEGE;
    try {
      $ids = \Drupal::entityQuery('taxonomy_term')->accessCheck(FALSE)->condition('vid', 'plant_type')->execute();
      foreach (\Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadMultiple($ids) as $t) {
        $namen[] = (string) $t->label();
      }
    }
    catch (\Throwable $e) {
    }
    $namen = array_values(array_unique(array_filter(array_map('trim', $namen))));
    sort($namen, SORT_NATURAL | SORT_FLAG_CASE);
    return $namen;
  }

  public static function datalist(string $id = 'rh-kulturen'): string {
    $optionen = array_map(fn($n) => '<option value="' . Html::escape($n) . '">', self::vorschlaege());
    return '<datalist id="' . $id . '">' . implode('', $optionen) . '</datalist>';
  }

  /**
   * Zusammenfassung „Flächen je Kultur“ als Tabelle.
   *
   * @param array $zuordnung
   *   [Feld-ID => Kultur].
   * @param array $felder
   *   Alle aktiven Felder [ID => Asset].
   */
  public static function zusammenfassung(array $zuordnung, array $felder, string $titel, ?array $anbau = NULL, int $jahr = 0): array {
    $je = [];
    $je_anbau = [];
    $offen = ['n' => 0, 'ha' => 0.0];
    $gesamt_ha = 0.0;
    $ohne_groesse = 0;
    foreach ($felder as $id => $feld) {
      $ha = Aufzeichnung::feldgroesse($feld);
      if ($ha === NULL) {
        $ohne_groesse++;
      }
      $gesamt_ha += (float) $ha;
      $kultur = trim((string) ($zuordnung[$id] ?? ''));
      if ($kultur === '') {
        $offen['n']++;
        $offen['ha'] += (float) $ha;
        continue;
      }
      $je[$kultur]['n'] = ($je[$kultur]['n'] ?? 0) + 1;
      $je[$kultur]['ha'] = ($je[$kultur]['ha'] ?? 0.0) + (float) $ha;
      if ($anbau !== NULL) {
        $a = $anbau[$id] ?? '' ?: self::anbauzeit($kultur);
        $je[$kultur]['anbau'][$a] = TRUE;
        $je_anbau[$a]['n'] = ($je_anbau[$a]['n'] ?? 0) + 1;
        $je_anbau[$a]['ha'] = ($je_anbau[$a]['ha'] ?? 0.0) + (float) $ha;
      }
    }
    uksort($je, fn($a, $b) => ($je[$b]['ha'] <=> $je[$a]['ha']) ?: strnatcasecmp($a, $b));

    $mitAnbau = $anbau !== NULL;
    $prozent = fn(float $h) => $gesamt_ha > 0 ? Aufzeichnung::z($h * 100 / $gesamt_ha, 1) . ' %' : '';
    $zeile = function (array $erste, string $anbauText, int $n, float $h, array $klasse = []) use ($mitAnbau, $prozent) {
      $z = [$erste];
      if ($mitAnbau) {
        $z[] = ['data' => $anbauText, 'class' => $klasse];
      }
      $z[] = ['data' => $n, 'class' => array_merge(['rh-zahl-r'], $klasse)];
      $z[] = ['data' => Aufzeichnung::z($h), 'class' => array_merge(['rh-zahl-r'], $klasse)];
      $z[] = ['data' => $prozent($h), 'class' => array_merge(['rh-zahl-r'], $klasse)];
      return $z;
    };

    $zeilen = [];
    $mehr = ['n' => 0, 'ha' => 0.0];
    foreach ($je as $kultur => $w) {
      $m = self::istMehrjaehrig($kultur);
      if ($m) {
        $mehr['n'] += $w['n'];
        $mehr['ha'] += $w['ha'];
      }
      $text = implode(', ', array_map(fn($x) => self::anbauText($x, $jahr, TRUE), array_keys($w['anbau'] ?? [])));
      $zeilen[] = $zeile(['data' => ['#markup' => self::marke($kultur, $m && !$mitAnbau ? ' <small class="rh-mehrj">mehrjährig</small>' : '')]], $text, $w['n'], $w['ha']);
    }
    if ($offen['n']) {
      $zeilen[] = $zeile(['data' => ['#markup' => self::marke('')]], '', $offen['n'], $offen['ha']);
    }

    $kopf = $mitAnbau ? ['Kultur', 'Anbau', 'Flächen', 'Hektar', 'Anteil'] : ['Kultur', 'Flächen', 'Hektar', 'Anteil'];
    $gesamt = $zeile(['data' => 'Gesamt (' . count($je) . ' Kulturen)'], '', count($felder), $gesamt_ha);
    $fuss = [array_map(fn($c) => $c + ['header' => TRUE], $gesamt)];
    if ($mitAnbau) {
      foreach (self::ANBAU as $x) {
        if (!empty($je_anbau[$x]['n'])) {
          $name = ['herbst' => 'davon Herbstanbau ' . ($jahr - 1), 'fruehjahr' => 'davon Frühjahrsanbau ' . $jahr, 'mehrjaehrig' => 'davon mehrjährig'][$x];
          $fuss[] = $zeile(['data' => $name, 'class' => ['rh-davon']], self::anbauText($x, $jahr, TRUE), $je_anbau[$x]['n'], $je_anbau[$x]['ha'], ['rh-davon']);
        }
      }
    }
    elseif ($mehr['n'] && $mehr['n'] < count($felder) - $offen['n']) {
      $fuss[] = $zeile(['data' => 'davon mehrjährig', 'class' => ['rh-davon']], '', $mehr['n'], $mehr['ha'], ['rh-davon']);
    }

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['rh-zusammenfassung']],
      'titel' => ['#markup' => '<h2>' . Html::escape($titel) . '</h2>'],
      'tabelle' => [
        '#type' => 'table',
        '#header' => $kopf,
        '#rows' => $zeilen,
        '#footer' => $fuss,
        '#empty' => 'Noch keine Felder.',
        '#attributes' => ['class' => ['rh-tabelle', 'rh-summen']],
      ],
      'hinweis' => $ohne_groesse ? ['#markup' => '<p class="rh-hinweis">' . $ohne_groesse . ' Feld(er) ohne Flächenangabe – Hektar sind dort mit 0 gezählt.</p>'] : [],
    ];
  }

}
