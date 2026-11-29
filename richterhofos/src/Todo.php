<?php

declare(strict_types=1);

namespace Drupal\richterhofos;

use Drupal\Core\Entity\EntityInterface;

/**
 * To-Do-Liste: einfache Aufgaben zum Abhaken (Browser und App).
 *
 * Ein To-Do ist ein farmOS-Eintrag der Art „activity“ (Arbeit) mit der
 * Kategorie „To-Do“. Text = Name, offen/erledigt = Status pending/done,
 * verantwortlich = Feld „owner“ (Zuständig). Im Feld „data“ steht zusätzlich
 * {"richterhof":{"todo":{"wer":"Name","faellig":"2026-12-05"}}}, damit die App
 * Name und Fälligkeit auch ohne Benutzerliste anzeigen kann.
 */
class Todo {

  const KATEGORIE = 'To-Do';
  const ART = 'activity';

  public static function kategorie(): EntityInterface {
    return Hof::begriff('log_category', self::KATEGORIE);
  }

  /**
   * To-Dos laden: offene alle, erledigte die letzten $erledigt.
   *
   * @return array
   *   ['offen' => [...], 'erledigt' => [...]], je Eintrag ein Array (siehe lesen()).
   */
  public static function liste(int $erledigt = 30): array {
    $speicher = Hof::etm()->getStorage('log');
    $kat = self::kategorie()->id();
    $basis = fn() => $speicher->getQuery()->accessCheck(TRUE)
      ->condition('type', self::ART)
      ->condition('category', $kat);
    $offen_ids = $basis()->condition('status', 'pending')->execute();
    $offen = $offen_ids ? $speicher->loadMultiple($offen_ids) : [];
    $fertig = $erledigt > 0 ? $speicher->loadMultiple($basis()->condition('status', 'pending', '<>')
      ->sort('timestamp', 'DESC')->range(0, $erledigt)->execute()) : [];
    $offen = array_map([self::class, 'lesen'], $offen);
    usort($offen, fn($a, $b) => [$a['faellig'] ?? '9999', $a['zeit']] <=> [$b['faellig'] ?? '9999', $b['zeit']]);
    return ['offen' => $offen, 'erledigt' => array_values(array_map([self::class, 'lesen'], $fertig))];
  }

  public static function lesen(EntityInterface $log): array {
    $data = json_decode((string) ($log->hasField('data') ? $log->get('data')->value : ''), TRUE);
    $todo = is_array($data) ? ($data['richterhof']['todo'] ?? []) : [];
    $wer = [];
    $wer_ids = [];
    if ($log->hasField('owner')) {
      foreach ($log->get('owner')->referencedEntities() as $u) {
        $wer[] = $u->getDisplayName();
        $wer_ids[] = (int) $u->id();
      }
    }
    if (!$wer && !empty($todo['wer'])) {
      $wer[] = (string) $todo['wer'];
    }
    $faellig = !empty($todo['faellig']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $todo['faellig']) ? $todo['faellig'] : NULL;
    return [
      'id' => (int) $log->id(),
      'text' => (string) $log->label(),
      'wer' => implode(', ', $wer),
      'wer_ids' => $wer_ids,
      'faellig' => $faellig,
      'ueberfaellig' => $faellig !== NULL && $faellig < date('Y-m-d'),
      'zeit' => (int) $log->get('timestamp')->value,
      'offen' => $log->get('status')->value === 'pending',
      'notiz' => $log->hasField('notes') ? trim(strip_tags((string) $log->get('notes')->value)) : '',
      'log' => $log,
    ];
  }

  /**
   * Personen für die Auswahl „Wer?“: [uid => Name].
   */
  public static function personen(): array {
    $speicher = Hof::etm()->getStorage('user');
    $ids = $speicher->getQuery()->accessCheck(FALSE)->condition('status', 1)->condition('uid', 0, '>')->execute();
    $namen = [];
    foreach ($speicher->loadMultiple($ids) as $u) {
      $namen[(int) $u->id()] = $u->getDisplayName();
    }
    natcasesort($namen);
    return $namen;
  }

  public static function anlegen(string $text, ?int $uid, ?string $faellig, string $notiz = ''): EntityInterface {
    $person = $uid ? Hof::etm()->getStorage('user')->load($uid) : NULL;
    $werte = [
      'type' => self::ART,
      'name' => mb_substr(trim($text), 0, 255),
      'timestamp' => $faellig ? strtotime($faellig . ' 12:00') : \Drupal::time()->getRequestTime(),
      'status' => 'pending',
      'category' => [self::kategorie()->id()],
    ];
    if ($person) {
      $werte['owner'] = [$person->id()];
    }
    if (trim($notiz) !== '') {
      $werte['notes'] = ['value' => trim($notiz), 'format' => 'default'];
    }
    $log = Hof::etm()->getStorage('log')->create($werte);
    if ($log->hasField('data')) {
      $log->set('data', json_encode(['richterhof' => ['todo' => [
        'wer' => $person ? $person->getDisplayName() : NULL,
        'faellig' => $faellig ?: NULL,
      ]]], JSON_UNESCAPED_UNICODE));
    }
    $log->save();
    return $log;
  }

  /**
   * Abhaken oder wieder öffnen. Erledigt: Zeitpunkt = jetzt (wie in der App).
   */
  public static function setzen(EntityInterface $log, bool $erledigt): void {
    $log->set('status', $erledigt ? 'done' : 'pending');
    if ($erledigt) {
      $log->set('timestamp', \Drupal::time()->getRequestTime());
    }
    else {
      $info = self::lesen($log);
      if ($info['faellig']) {
        $log->set('timestamp', strtotime($info['faellig'] . ' 12:00'));
      }
    }
    $log->save();
  }

  /**
   * Ist das ein To-Do?
   */
  public static function ist(EntityInterface $log): bool {
    if ($log->bundle() !== self::ART || !$log->hasField('category')) {
      return FALSE;
    }
    foreach ($log->get('category')->referencedEntities() as $t) {
      if ($t->label() === self::KATEGORIE) {
        return TRUE;
      }
    }
    return FALSE;
  }

}
