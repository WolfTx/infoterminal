<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

/**
 * Kleiner Bau wie dist/ (oeffentlich/, privat/), mit eigenen Inhalten, Einstellungen und
 * aufgezeichneten Quellen. Darauf laufen der Router und ein echter Apache mit der echten .htaccess.
 *
 * Eigene Inhalte, weil die gebauten im Quellbaum sich mit jeder Änderung des Hotels ändern.
 */
final class Site
{
    public const DEVICE_KEY = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
    public const VERSION = '9.8.7';
    /** Bekannte Orte, wie der Bau der Inhalte sie in inhalte-server.json schreibt */
    public const PLACES = [
        ['name' => ['de' => 'Hotel Waldheim', 'it' => 'Hotel Waldheim', 'en' => 'Hotel Waldheim'], 'lat' => 46.5342, 'lon' => 10.75065],
        ['name' => ['de' => 'Biathlonzentrum Martell', 'it' => 'Centro biathlon Martello', 'en' => 'Martell biathlon centre'], 'lat' => 46.51619, 'lon' => 10.72704],
    ];

    /** Fremde Webcams, wie der Bau sie in inhalte-server.json schreibt; „kalterersee“ ist in der Aufzeichnung abgeschaltet */
    public const CAMERAS = ['langenferner', 'trafoi', 'tisenjoch', 'kalterersee', 'meran'];

    private const PAGES = [
        'index.html' => '<!doctype html><title>Handy</title>',
        'terminal.html' => '<!doctype html><title>Terminal</title>',
        'assets/app-1a2b3c4d.js' => 'export {};',
        'assets/stil-1a2b3c4d.css' => 'body{}',
        'assets/.versteckt' => 'VERSTECKT',
        'bilder/haus-1a2b3c4d-480.webp' => 'RIFF',
        'schriften/inter.woff2' => 'wOF2',
        'logo/logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>',
        'touren/tal.gpx' => '<gpx/>',
        'sw.js' => '// Service Worker',
        'sw-terminal.js' => '// Service Worker des Terminals',
        '.env' => 'VERSTECKT',
        '.well-known/acme-challenge/nachweis' => 'Nachweis für das Zertifikat',
        'index.html.bak' => 'VERSTECKT',
    ];

    private static ?string $dir = null;
    private static bool $router = false;
    private static bool $apache = false;

    public static function dir(): string
    {
        if (self::$dir !== null) {
            return self::$dir;
        }
        $dir = Suite::dir();
        $server = dirname(__DIR__);
        self::copy("$server/oeffentlich", "$dir/oeffentlich");
        foreach (['.htaccess', 'src', 'vorlagen', 'bin', 'pfade.php'] as $name) {
            self::copy("$server/privat/$name", "$dir/privat/$name");
        }
        // Wie werkzeuge/hochladen.sh
        foreach (['konfig', 'daten'] as $name) {
            self::copy("$server/privat/.htaccess", "$dir/$name/.htaccess");
        }
        self::copy("$server/server.beispiel.ini", "$dir/privat/server.beispiel.ini");
        self::copy("$server/tests/aufzeichnungen", "$dir/aufzeichnungen");
        foreach (self::PAGES as $name => $content) {
            self::write("$dir/oeffentlich/$name", $content);
        }
        self::write("$dir/oeffentlich/karten/tal.pmtiles", self::map());
        // Lang genug zum Packen; ganz kurze Antworten schickt Apache, wie sie sind.
        foreach (['inhalte/de.json', 'app.webmanifest', 'karten/schrift/noto/0-255.pbf'] as $name) {
            self::write("$dir/oeffentlich/$name", json_encode(['text' => str_repeat('Tal ', 500)]));
        }
        self::write("$dir/privat/version.txt", self::VERSION . "\n");
        self::write("$dir/privat/inhalte-server.json", json_encode([
            'haus' => ['name' => 'Berghotel Muster', 'anschrift' => 'Musterweg 1, 39020 Martell', 'domain' => 'berghotel-muster.example'],
            'haltestellen' => ['gand' => ['name' => 'Gand', 'efa' => 'it:22021:3398', 'art' => 'bus']],
            'bahnen' => ['st-martin' => 'smgpoi5e2cdb1f3438e8861894c7c5619b56ae', 'tarscher-alm' => 'smgpoi9c6d7b88aac1b6639a63d7e07e0f0052'],
            'orte' => self::PLACES,
            'webcams' => self::CAMERAS,
        ]));
        self::write("$dir/privat/nur-terminal/de.json", json_encode([
            ['id' => 'wlan', 'symbol' => 'wifi', 'titel' => 'WLAN', 'textHtml' => '<p>Kostenlos.</p>', 'stand' => 'belegt'],
        ]));
        self::write("$dir/konfig/server.ini", "[fernsehen]\naktiv = ja\nlautstaerke_start = 90\n");
        self::write("$dir/konfig/geheim.ini", 'geraeteschluessel = "' . self::DEVICE_KEY . '"');
        self::write("$dir/daten/wlan.json", '{"name":"Gast","passwort":"nur-im-haus","art":"WPA"}');
        self::write("$dir/daten/hinweis.json", '{"text":{"de":"Heute kein Abendessen","it":"Oggi niente cena","en":""},"bis":"2026-12-23T21:00"}');
        self::write("$dir/daten/webcam/aktuell.json", json_encode([
            'titel' => 'Webcam Berghotel Muster', 'fremdeQuelle' => null, 'aufgenommen' => '2026-12-23T11:45:00+01:00',
            'gross' => ['datei' => '20261223T104500Z-00000000-gross', 'breite' => 1920, 'hoehe' => 1080],
            'klein' => ['datei' => '20261223T104500Z-00000000-klein', 'breite' => 1280, 'hoehe' => 720],
            'verlauf' => [['zeit' => '2026-12-23T11:35:00+01:00', 'datei' => '20261223T103500Z-00000000-klein']],
        ]));
        self::write("$dir/daten/eigene-termine.json", json_encode([
            ['id' => 'grillabend', 'titel' => ['de' => 'Grillabend'], 'text' => ['de' => ''], 'ort' => 'Terrasse', 'datum' => '2026-12-23', 'von' => '18:30', 'bis' => null, 'wiederholung' => 'woechentlich', 'wochentage' => [3], 'bisDatum' => null],
        ]));
        return self::$dir = $dir;
    }

    /** 100 KB; jedes Wort aus vier Bytes nennt seine eigene Nummer, so ist jeder Ausschnitt prüfbar. */
    public static function map(): string
    {
        return pack('N*', ...range(0, 25_599));
    }

    /** Eingebauter PHP-Server mit entwicklung/router.php */
    public static function router(): int
    {
        $port = port(0);
        if (!self::$router) {
            requireFreePort($port);
            $dir = self::dir();
            // Das Gerät gibt dieselben Werte beim Start mit.
            $options = [];
            foreach (self::phpSettings('api') as $name => $value) {
                array_push($options, '-d', "$name=$value");
            }
            (new Process(
                [PHP_BINARY, ...$options, '-S', "127.0.0.1:$port", '-t', "$dir/oeffentlich", dirname(__DIR__) . '/entwicklung/router.php'],
                self::environment() + ['PHP_CLI_SERVER_WORKERS' => '6'],
                "$dir/php.txt",
            ))->waitForPort($port);
            self::$router = true;
        }
        return $port;
    }

    /** Eigener Apache ohne Rechte, mit der .htaccess des Webspace */
    public static function apache(): int
    {
        $port = port(2);
        if (self::$apache) {
            return $port;
        }
        $modules = '/usr/lib/apache2/modules';
        $php = glob("$modules/libphp*.so");
        if (!is_executable('/usr/sbin/apache2') || $php === []) {
            throw new Skipped('Apache mit PHP-Modul ist nicht installiert');
        }
        requireFreePort($port);
        $dir = self::dir();
        mkdir("$dir/apache");
        $load = '';
        foreach (['mpm_prefork', 'authz_core', 'mime', 'dir', 'env', 'filter', 'deflate', 'brotli', 'headers', 'rewrite', 'setenvif', 'cgi'] as $module) {
            // Manche Module sind je nach Paket schon fest eingebaut.
            $load .= is_file("$modules/mod_$module.so") ? "LoadModule {$module}_module $modules/mod_$module.so\n" : '';
        }
        $environment = '';
        foreach (self::environment() as $name => $value) {
            $environment .= "SetEnv $name \"$value\"\n";
        }
        $folders = '';
        foreach (['api', 'verwaltung'] as $folder) {
            $folders .= "<Directory \"$dir/oeffentlich/$folder\">\n";
            foreach (self::phpSettings($folder) as $name => $value) {
                $folders .= "php_value $name $value\n";
            }
            $folders .= "</Directory>\n";
        }
        file_put_contents("$dir/apache/httpd.conf", <<<CONF
            ServerRoot "$dir/apache"
            ServerName 127.0.0.1
            Listen 127.0.0.1:$port
            DefaultRuntimeDir "$dir/apache"
            PidFile "$dir/apache/pid"
            ErrorLog "$dir/apache/fehler.txt"
            {$load}LoadModule php_module $php[0]
            StartServers 4
            MaxRequestWorkers 8
            TypesConfig /etc/mime.types
            {$environment}# Der ungünstigste Webspace: PHP schreibt Fehler in die Antwort, solange es niemand abstellt.
            php_value display_errors 1
            php_value display_startup_errors 1
            <VirtualHost *:$port>
                ServerName 127.0.0.1:80
                DocumentRoot "$dir/oeffentlich"
            </VirtualHost>
            # Diese Domain zeigt versehentlich eine Ebene zu hoch.
            <VirtualHost *:$port>
                ServerName falscher-ordner.it
                DocumentRoot "$dir"
            </VirtualHost>
            <Directory "/">
                Require all denied
            </Directory>
            <Directory "$dir">
                AllowOverride All
                Require all granted
            </Directory>
            # Auf dem Webspace packt Brotli mit, eingeschaltet für den ganzen Server.
            <IfModule mod_brotli.c>
                AddOutputFilterByType BROTLI_COMPRESS text/html text/css text/javascript application/json
            </IfModule>
            # Von einem Programm nimmt Apache die Kopfzeilen anders entgegen als von seinem PHP-Modul, nämlich so
            # wie auf dem Webspace.
            <Directory "$dir/oeffentlich/api">
                Options +ExecCGI
                AddHandler cgi-script .cgi
            </Directory>
            {$folders}<FilesMatch "\\.php$">
                SetHandler application/x-httpd-php
            </FilesMatch>
            CONF);
        // Beim Beenden schickt Apache das Signal an seine ganze Prozessgruppe. Ohne eigene Gruppe
        // (setsid) risse er den Testlauf mit.
        (new Process(['setsid', '/usr/sbin/apache2', '-DFOREGROUND', '-f', "$dir/apache/httpd.conf"], [], "$dir/apache/fehler.txt"))->waitForPort($port);
        self::$apache = true;
        return $port;
    }

    /**
     * Einstellungen aus oeffentlich/$folder/.user.ini. Diese Datei liest nur PHP über FastCGI wie auf dem
     * Webspace; der Router und dieser Apache bekommen die Werte deshalb beim Start.
     *
     * @return array<string, string>
     */
    private static function phpSettings(string $folder): array
    {
        return parse_ini_file(self::dir() . "/oeffentlich/$folder/.user.ini", false, INI_SCANNER_RAW);
    }

    /** @return array<string, string> */
    private static function environment(): array
    {
        $dir = self::dir();
        return [
            'INFOTERMINAL_KONFIG' => "$dir/konfig",
            'INFOTERMINAL_DATEN' => "$dir/daten",
            'INFOTERMINAL_AUFZEICHNUNG' => "$dir/aufzeichnungen",
        ];
    }

    private static function write(string $path, string $content): void
    {
        is_dir(dirname($path)) || mkdir(dirname($path), 0775, true);
        file_put_contents($path, $content);
        // Einer Datei, die erst vor einer Sekunde entstand, gibt Apache nur eine schwache Kennung.
        touch($path, time() - 3600);
    }

    private static function copy(string $from, string $to): void
    {
        if (is_dir($from)) {
            is_dir($to) || mkdir($to, 0775, true);
            foreach (array_diff(scandir($from), ['.', '..']) as $name) {
                self::copy("$from/$name", "$to/$name");
            }
        } else {
            self::write($to, file_get_contents($from));
        }
    }
}
