<?php
// Kleiner Ersatz für den Server, damit die Tests des Geräts ohne ihn und ohne Netz laufen.
// Antwortet wie im Bauplan vereinbart und hebt auf, was das Gerät schickt.
declare(strict_types=1);

$data = getenv('INFOTERMINAL_DATEN');
$secrets = parse_ini_file(getenv('INFOTERMINAL_KONFIG') . '/geheim.ini');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

function answer(mixed $value, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($value);
    exit;
}

function needKey(array $secrets): void
{
    if (!hash_equals($secrets['geraeteschluessel'], $_SERVER['HTTP_X_GERAETESCHLUESSEL'] ?? '')) {
        answer(['fehler' => 'Kein Zugang'], 403);
    }
}

switch ($path) {
    case '/api/gesund':
        $full = is_file("$data/test-platte-voll");
        answer(['ok' => !$full, 'version' => '0.1.0-nachbau'], $full ? 503 : 200);
    case '/api/konfiguration':
        $lan = json_decode((string) @file_get_contents("$data/hausnetz.json"), true);
        answer(['basisAdresse' => $lan['adresse'] ?? 'http://192.0.2.20:8085', 'betriebszeiten' => null]);
    case '/api/wetter':
        answer(['stand' => date('c', time() - 600), 'veraltet' => false, 'quellen' => [], 'daten' => []]);
    case '/api/veranstaltungen':
        answer(['stand' => date('c', time() - 10800), 'veraltet' => true, 'quellen' => [], 'daten' => []]);
    case '/api/lebenszeichen':
        needKey($secrets);
        if ($post) {
            file_put_contents("$data/test-lebenszeichen.json", file_get_contents('php://input'));
            answer(['ok' => true]);
        }
        $file = "$data/test-lebenszeichen.json";
        $state = json_decode((string) @file_get_contents($file), true)['zustand'] ?? null;
        answer(['alterSekunden' => is_file($file) ? time() - filemtime($file) : null, 'zustand' => $state]);
    case '/api/meldung':
        needKey($secrets);
        file_put_contents("$data/test-meldung.json", file_get_contents('php://input'));
        answer(['ok' => true]);
    case '/api/webcam':
        if (!$post) {
            answer(['stand' => null, 'veraltet' => false, 'quellen' => [], 'daten' => null]);
        }
        needKey($secrets);
        foreach (['bild', 'klein'] as $name) {
            move_uploaded_file($_FILES[$name]['tmp_name'], "$data/test-$name.jpg");
        }
        file_put_contents("$data/test-webcam.json", json_encode($_POST));
        answer(['ok' => true]);
    case '/terminal':
        header('Content-Type: text/html; charset=utf-8');
        readfile(__DIR__ . '/terminal.html');
        exit;
}
answer(['fehler' => 'Diese Adresse gibt es nicht'], 404);
