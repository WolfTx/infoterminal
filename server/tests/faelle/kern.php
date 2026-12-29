<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Clock;
use Infoterminal\IniFile;
use Infoterminal\Settings;
use Infoterminal\Storage;
use Infoterminal\Text;
use RuntimeException;

/** Einstellungen mit der echten Vorlage und einer eigenen server.ini */
$settings = static function (string $own, string $secrets = ''): Settings {
    $dir = Suite::dir();
    file_put_contents("$dir/server.ini", $own);
    file_put_contents("$dir/geheim.ini", $secrets);
    return Settings::load(__DIR__ . '/../../server.beispiel.ini', $dir);
};

test('Einstellungen: ohne eigene Datei gelten die Werte der Vorlage', static function (): void {
    $settings = Settings::load(__DIR__ . '/../../server.beispiel.ini', Suite::dir());
    same(90.0, $settings->number('terminal', 'zeitlimit_sekunden', 10, 3600));
    same(true, $settings->flag('allgemein', 'demo'));
    same(false, $settings->flag('allgemein', 'markierungen'));
    same('06:30', $settings->time('terminal', 'betrieb_von'));
    same('', $settings->url('allgemein', 'oeffentliche_adresse'));
    same('', $settings->secret('geraeteschluessel'));
    same([], $settings->problems());
});

test('Einstellungen: eigene Werte, Schreibweisen und Kommentare', static function () use ($settings): void {
    $own = $settings("\xEF\xBB\xBF; Windows-Datei mit BOM\r\n[Allgemein]\r\noeffentliche_adresse = \"https://beispiel.it/\" ; ohne Schrägstrich\r\n"
        . "demo = NEIN\r\nmarkierungen=an # ja\r\n[terminal]\r\nzeitlimit_sekunden = 120 ; Sekunden\r\ngroesse = 1,25\r\nbetrieb_von = 7:05\r\nbetrieb_bis = '24:00'\r\n");
    same('https://beispiel.it', $own->url('allgemein', 'oeffentliche_adresse'));
    same(false, $own->flag('allgemein', 'demo'));
    same(true, $own->flag('allgemein', 'markierungen'));
    same(120.0, $own->number('terminal', 'zeitlimit_sekunden', 10, 3600));
    same(1.25, $own->number('terminal', 'groesse', 0.5, 4));
    same('07:05', $own->time('terminal', 'betrieb_von'));
    same('00:00', $own->time('terminal', 'betrieb_bis'));
    same([], $own->problems());
});

test('Einstellungen: ein Tippfehler kostet nur die eine Zeile und wird gemeldet', static function () use ($settings): void {
    $own = $settings("[fernsehen]\naktiv = nein\nstream_de = \"https://unvollstaendig\nlautstaerke_start = laut\n(kaputt\naktive = ja\n");
    same(false, $own->flag('fernsehen', 'aktiv'), 'die richtige Zeile gilt weiter');
    same('https://sender.example/live/programm.m3u8', $own->url('fernsehen', 'stream_de'));
    same(30.0, $own->number('fernsehen', 'lautstaerke_start', 0, 100));
    same([
        'server.ini, Zeile 3 ist nicht lesbar',
        'server.ini, Zeile 5 ist nicht lesbar',
        'server.ini: Schlüssel "aktive" im Abschnitt [fernsehen] ist unbekannt',
        'server.ini: "laut" ist für "lautstaerke_start" im Abschnitt [fernsehen] nicht zulässig, es gilt der Standardwert',
    ], $own->problems());
});

test('Einstellungen: Werte außerhalb der Grenzen fallen auf die Vorlage zurück', static function () use ($settings): void {
    $own = $settings("[terminal]\nzeitlimit_sekunden = 0\nruhezustand = disko\nbetrieb_von = 25:00\n[allgemein]\noeffentliche_adresse = \"javascript:alert(1)\"\ndemo = vielleicht\n");
    same(90.0, $own->number('terminal', 'zeitlimit_sekunden', 10, 3600));
    same('fernsehen', $own->choice('terminal', 'ruhezustand', 'fernsehen', 'bilder', 'wechsel'));
    same('06:30', $own->time('terminal', 'betrieb_von'));
    same('', $own->url('allgemein', 'oeffentliche_adresse'));
    same(true, $own->flag('allgemein', 'demo'));
    same(5, count($own->problems()));
});

test('Einstellungen: Kennwort-Hashes kommen unverändert an und stehen in keiner Meldung', static function () use ($settings): void {
    $hash = password_hash('geheim;"#', PASSWORD_BCRYPT, ['cost' => 4]);
    $argon = '$argon2id$v=19$m=65536,t=4,p=1$c2FsdHNhbHQ$aGFzaA';
    $own = $settings('', "; Schlüssel\ngeraeteschluessel = \"" . str_repeat('ab', 32) . "\"\nverwaltung_kennwort = \"$hash\"\nstatus_kennwort = $argon\nkaputt \"$hash\n");
    same(str_repeat('ab', 32), $own->secret('geraeteschluessel'));
    same($hash, $own->secret('verwaltung_kennwort'));
    same($argon, $own->secret('status_kennwort'));
    same(['geheim.ini, Zeile 5 ist nicht lesbar'], $own->problems());
});

test('Einstellungen: jeder Schlüssel der Vorlage ist lesbar', static function (): void {
    $template = IniFile::load(__DIR__ . '/../../server.beispiel.ini');
    same([], $template->problems);
    ok(count($template->values, COUNT_RECURSIVE) > 30, 'Vorlage enthält ihre Schlüssel');
});

test('Einstellungen: fehlt die Vorlage, ist das ein Fehler im Bau', static function (): void {
    throws(RuntimeException::class, static fn () => Settings::load('/gibt/es/nicht.ini', '/auch/nicht'), 'Vorlage');
});

test('Ablage: schreiben und lesen, Ordner entstehen von selbst', static function (): void {
    $storage = new Storage(Suite::dir() . '/neu/tief');
    same(null, $storage->read('x.json'));
    $storage->write('sub/x.json', ['text' => 'Grüße / „Ä“', 'zahl' => 5.3]);
    same(['text' => 'Grüße / „Ä“', 'zahl' => 5.3], $storage->read('sub/x.json'));
    same([], glob($storage->path('sub/*.neu')), 'keine Nebendateien übrig');
    ok($storage->isWritable(), 'beschreibbar');
});

test('Ablage: beschädigte und leere Dateien zählen als fehlend', static function (): void {
    $dir = Suite::dir();
    $storage = new Storage($dir);
    $log = ini_set('error_log', '/dev/null');
    foreach (['', '{"a":', 'null', '"text"', "\0\0\0"] as $broken) {
        file_put_contents("$dir/x.json", $broken);
        same(null, $storage->read('x.json'), json_encode($broken));
    }
    file_put_contents("$dir/x.json", '{"von Hand": kaputt}');
    same(['neu' => 1], $storage->update('x.json', static fn (?array $old): array => ['neu' => $old === null ? 1 : 2]));
    same('{"von Hand": kaputt}', file_get_contents("$dir/x.json.defekt"), 'der kaputte Inhalt bleibt erhalten');
    ini_set('error_log', (string) $log);
});

test('Ablage: Vertrauliches liest nur der Server, auch die Sicherungskopie', static function (): void {
    $dir = Suite::dir();
    $storage = new Storage($dir);
    $mode = static fn (string $name): string => sprintf('%04o', fileperms("$dir/$name") & 0777);
    $old = umask(0022);
    $log = ini_set('error_log', '/dev/null');
    file_put_contents("$dir/sitzungen.json", '{"von Hand": kaputt}');
    $storage->update('sitzungen.json', static fn (): array => ['neu' => 1]);
    $storage->write('wlan.json', ['name' => 'Gast']);
    $storage->write('hinweis.json', ['text' => []]);
    ini_set('error_log', (string) $log);
    same(['0600', '0600', '0600', '0644'], array_map($mode, ['sitzungen.json', 'sitzungen.json.defekt', 'wlan.json', 'hinweis.json']));
    same(0022, umask($old), 'die Vorgabe des Systems gilt danach wieder');
});

test('Ablage: ohne Schreibrecht gibt es eine Meldung statt halber Dateien', static function (): void {
    if (posix_geteuid() === 0) {
        throw new Skipped('root darf überall schreiben');
    }
    $dir = Suite::dir();
    $storage = new Storage($dir);
    $storage->write('x.json', ['alt' => true]);
    chmod($dir, 0555);
    throws(RuntimeException::class, static fn () => $storage->write('x.json', ['neu' => true]), 'x.json');
    same(['alt' => true], $storage->read('x.json'));
    same(false, $storage->isWritable());
    chmod($dir, 0775);
});

test('Ablage: gleichzeitige Änderungen gehen nicht verloren', static function (): void {
    $dir = Suite::dir();
    $code = 'require $argv[1]; $s = new Infoterminal\Storage($argv[2]);'
        . 'for ($i = 0; $i < 40; $i++) $s->update("zahl.json", fn ($old) => ["n" => ($old["n"] ?? 0) + 1]);';
    $workers = [];
    for ($i = 0; $i < 8; $i++) {
        $workers[] = new Process([PHP_BINARY, '-r', $code, __DIR__ . '/../../privat/pfade.php', $dir]);
    }
    foreach ($workers as $worker) {
        $worker->output();
    }
    same(['n' => 320], (new Storage($dir))->read('zahl.json'));
});

test('Ablage: Leser sehen während des Schreibens nie eine halbe Datei', static function (): void {
    $dir = Suite::dir();
    $code = 'require $argv[1]; $s = new Infoterminal\Storage($argv[2]); $end = microtime(true) + 0.6;'
        . 'for ($i = 0; microtime(true) < $end; $i++) $s->write("x.json", array_fill(0, 3000, "Wert $i"));';
    $writer = new Process([PHP_BINARY, '-r', $code, __DIR__ . '/../../privat/pfade.php', $dir]);
    $storage = new Storage($dir);
    $seen = [];
    $end = microtime(true) + 0.7;
    while (microtime(true) < $end) {
        $data = $storage->read('x.json');
        if ($data !== null) {
            same(1, count(array_unique($data)), 'ein Stand aus einem Guss');
            $seen[$data[0]] = true;
        }
    }
    $writer->output();
    ok(count($seen) > 3, 'mehrere Stände gesehen: ' . count($seen));
});

test('Uhr: Kalendertage und Zeitumstellung', static function (): void {
    same('2027-03-28', Clock::shiftDay('2027-03-27', 1));
    same('2027-03-29', Clock::shiftDay('2027-03-28', 1), 'Tag der Umstellung auf Sommerzeit');
    same('2026-12-31', Clock::shiftDay('2027-01-01', -1));
    same('2026-12-24', Clock::day('2026-12-24'));
    same(null, Clock::day('2026-02-30'));
    same(null, Clock::day("2026-12-24\n"), 'ein Zeilenumbruch dahinter käme sonst bis in eine Kopfzeile');
    same(null, Clock::day('heute'));
    same(null, Clock::parse('now'), 'nur echte Zeitangaben');
    same(null, Clock::parse('2026-12-23Tkaputt'));
    same(null, Clock::parse('2026-12-23T'), 'ohne Uhrzeit läse PHP das T als Zeitzone, und es wäre 8 Uhr');
    same('2026-07-01T13:00:00+02:00', Clock::iso(Clock::parse('2026-07-01T11:00:00Z')));
    same('2026-12-23T11:00:00+01:00', Clock::iso(Clock::parse('2026-12-23T11:00')), 'ohne Zusatz gilt Ortszeit');
});

test('Texte: HTML wird zu sauberen Absätzen', static function (): void {
    same([], Text::paragraphs(null));
    same([], Text::paragraphs('<p>&nbsp;</p><ul><li></li></ul>'));
    same(['Eintritt < 5 € & frei', 'Zweiter Absatz mit fett.'], Text::paragraphs("<p>Eintritt &lt; 5 &euro; &amp; frei</p>\r\n<p>Zweiter\nAbsatz mit <b>fett</b>.</p>"));
    same(['Zeile 1', 'Zeile 2', '– Punkt', '– noch einer'], Text::paragraphs('Zeile 1<br/>Zeile 2<ul><li>Punkt</li><li>noch&nbsp;einer</li></ul>'));
    same(['a b'], Text::paragraphs('<style>p{color:red}</style><script>alert("x")</script><!-- weg -->a&amp;nbsp;b'), 'doppelt kodiert, Skripte weg');
    same(['Größe: 3 < 4 Personen'], Text::paragraphs('Gr&ouml;&szlig;e: 3 < 4 Personen'));
    same(['Schneeschuhwandern'], Text::paragraphs("Schnee\u{AD}schuh\u{200B}wandern"), 'unsichtbare Trennzeichen');
});

test('Texte: Zahlen, Uhrzeiten, Sprachwahl', static function (): void {
    same(-0.7, Text::number('-0.7'));
    same(null, Text::number('--'));
    same(null, Text::number(''));
    same('08:30', Text::time('8:30'));
    same('08:30', Text::time('08:30:00'));
    same(null, Text::time('24:10'));
    same(['ciao', 'it'], Text::pick(['de' => 'hallo', 'it' => 'ciao'], 'it'));
    same(['hallo', 'de'], Text::pick(['de' => 'hallo', 'it' => ' '], 'it'));
    same(['ciao', 'it'], Text::pick(['de' => '', 'it' => 'ciao'], 'en'));
    same(null, Text::pick('kaputt', 'de'));
    same('0', Text::line(' 0 '));
});
