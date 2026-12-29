<?php

declare(strict_types=1);

/**
 * Router für den eingebauten PHP-Server. Bildet oeffentlich/.htaccess nach, damit sich das
 * Terminal auf dem Gerät genauso verhält wie auf dem Webspace:
 *
 *   php -S 127.0.0.1:8085 -t dist/oeffentlich server/entwicklung/router.php
 *
 * Statische Dateien liefert er selbst aus. Der eingebaute Server kennt weder Teilabrufe
 * (Range), ohne die sich die Karte nicht öffnen lässt, noch Cache-Kopfzeilen.
 *
 * Fehlt api/ oder verwaltung/ im DocumentRoot, gilt der Quellbaum daneben. So genügt beim
 * Entwickeln der Oberfläche irgendein Ordner als DocumentRoot.
 */

const CONTENT_TYPES = [
    'css' => 'text/css; charset=utf-8',
    'geojson' => 'application/geo+json',
    'gpx' => 'application/gpx+xml',
    'html' => 'text/html; charset=utf-8',
    'ico' => 'image/vnd.microsoft.icon',
    'jpg' => 'image/jpeg',
    'js' => 'text/javascript; charset=utf-8',
    'json' => 'application/json; charset=utf-8',
    'mjs' => 'text/javascript; charset=utf-8',
    'mp4' => 'video/mp4',
    'pbf' => 'application/x-protobuf',
    'pmtiles' => 'application/vnd.pmtiles',
    'png' => 'image/png',
    'svg' => 'image/svg+xml; charset=utf-8',
    'txt' => 'text/plain; charset=utf-8',
    'webmanifest' => 'application/manifest+json; charset=utf-8',
    'webp' => 'image/webp',
    'woff2' => 'font/woff2',
];

const CONTENT_SECURITY_POLICY = "default-src 'self'; connect-src 'self' https://sender.example; "
    . "media-src 'self' blob: https://sender.example; img-src 'self' data: blob:; worker-src 'self' blob:; "
    . "style-src 'self' 'unsafe-inline'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

(static function (): void {
    $root = realpath($_SERVER['DOCUMENT_ROOT']);
    $path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);

    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');

    if (preg_match('~^/(api|verwaltung)$~D', $path)) {
        // Wie Apache bei jedem Ordner: Ohne den Schrägstrich führten Verweise auf der Seite daneben.
        $query = $_SERVER['QUERY_STRING'] ?? '';
        header("Location: $path/" . ($query === '' ? '' : "?$query"), true, 301);
        return;
    }
    if (preg_match('~^/(api|verwaltung)/~', $path, $match) && !is_file("$root/$match[1]/index.php")) {
        $root = realpath(__DIR__ . '/../oeffentlich') ?: $root;
    }
    $file = publicFile($root, $path);
    if ($file === null && $match !== []) {
        $script = "/$match[1]/index.php";
        if (!is_file($root . $script)) {
            fail(404);
            return;
        }
        $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $script;
        $_SERVER['SCRIPT_FILENAME'] = $root . $script;
        require $root . $script;
        return;
    }
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        fail(405);
        return;
    }
    if (preg_match('~^/terminal/?$~', $path)) {
        $file = publicFile($root, '/terminal.html');
    } elseif ($file === null && !preg_match('~\.[A-Za-z0-9]+$~', $path)) {
        $file = publicFile($root, '/index.html');
    }
    $file === null ? fail(404) : sendFile($file, substr($file, strlen($root)));
})();

/** Datei im DocumentRoot oder null; nie eine PHP-Datei, nichts Verstecktes, keine Sicherung, nichts außerhalb. */
function publicFile(string $root, string $path): ?string
{
    if (str_contains($path, "\0") || preg_match('#/\.|~$|\.(php|bak|ini|log|orig|sql|swp)$#i', $path)) {
        return null;
    }
    $file = realpath($root . $path);
    return $file !== false && is_file($file) && str_starts_with($file, $root . '/') ? $file : null;
}

function fail(int $status): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $status === 405 ? "Diese Methode ist hier nicht möglich.\n" : "Diese Adresse gibt es nicht.\n";
}

function sendFile(string $file, string $path): void
{
    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $size = filesize($file);
    $modified = filemtime($file);
    // Muss eine starke Kennung sein (ohne W/): Der Kartenleser erkennt daran, dass die Karte
    // zwischen zwei Teilabrufen ausgetauscht wurde.
    $etag = sprintf('"%x-%x"', $size, $modified);

    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $modified) . ' GMT');
    header('Accept-Ranges: bytes');
    header('Cache-Control: ' . match (true) {
        str_starts_with($path, '/assets/'), str_starts_with($path, '/bilder/') => 'public, max-age=31536000, immutable',
        in_array($extension, ['woff2', 'webp', 'png', 'jpg', 'svg', 'ico', 'pbf'], true) => 'public, max-age=86400',
        default => 'no-cache',
    });
    if ($extension === 'html') {
        header('Content-Security-Policy: ' . CONTENT_SECURITY_POLICY);
    }
    if (isUnchanged($etag, $modified)) {
        http_response_code(304);
        return;
    }
    header('Content-Type: ' . (CONTENT_TYPES[$extension] ?? 'application/octet-stream'));

    [$start, $length] = requestedRange($size, $etag, $modified);
    if ($start === null) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        header('Content-Length: 0');
        return;
    }
    if ($length < $size) {
        http_response_code(206);
        header(sprintf('Content-Range: bytes %d-%d/%d', $start, $start + $length - 1, $size));
    }
    header('Content-Length: ' . $length);
    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
        return;
    }
    $handle = fopen($file, 'rb');
    fseek($handle, $start);
    // In Stücken, damit eine große Karte nicht ganz in den Speicher muss.
    while ($length > 0 && !connection_aborted() && ($chunk = fread($handle, min($length, 262_144))) !== false && $chunk !== '') {
        echo $chunk;
        flush();
        $length -= strlen($chunk);
    }
    fclose($handle);
}

function isUnchanged(string $etag, int $modified): bool
{
    $known = $_SERVER['HTTP_IF_NONE_MATCH'] ?? null;
    if ($known !== null) {
        return trim($known) === '*' || in_array($etag, preg_split('/\s*,\s*/', trim(str_replace('W/', '', $known))), true);
    }
    $since = strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '');
    return $since !== false && $modified <= $since;
}

/** @return array{int|null, int} Beginn und Länge; Beginn null = der Bereich liegt außerhalb der Datei */
function requestedRange(int $size, string $etag, int $modified): array
{
    $condition = $_SERVER['HTTP_IF_RANGE'] ?? null;
    if ($condition !== null && $condition !== $etag && strtotime($condition) !== $modified) {
        return [0, $size]; // Die Datei hat sich geändert, Teile passen nicht mehr zusammen.
    }
    // Mehrere Bereiche auf einmal darf ein Server übergehen; dann kommt die ganze Datei.
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $match) || $match[1] . $match[2] === '') {
        return [0, $size];
    }
    if ($match[1] === '') { // "bytes=-500": die letzten 500 Bytes
        $length = min((int) $match[2], $size);
        return $length === 0 ? [null, 0] : [$size - $length, $length];
    }
    $start = (int) $match[1];
    $end = $match[2] === '' ? $size - 1 : min((int) $match[2], $size - 1);
    if ($match[2] !== '' && (int) $match[2] < $start) {
        return [0, $size]; // unsinnige Angabe, wird wie keine behandelt
    }
    return $start >= $size ? [null, 0] : [$start, $end - $start + 1];
}
