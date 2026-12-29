<?php

declare(strict_types=1);

namespace Infoterminal\Television;

use Infoterminal\Live\UnusableAnswer;

/** HLS-Wiedergabeliste (RFC 8216), so weit sie das Relais verstehen muss: Wo stehen Adressen, und worauf zeigen sie? */
final class Playlist
{
    /**
     * Ersetzt jede Adresse in der Liste.
     *
     * @param string $url woher die Liste stammt; darauf beziehen sich ihre Adressen
     * @param callable(string $url, bool $isPlaylist): string $replace bekommt die vollständige Adresse
     * @throws UnusableAnswer wenn der Text keine Wiedergabeliste ist
     */
    public static function rewrite(string $text, string $url, callable $replace): string
    {
        if (!str_starts_with($text, '#EXTM3U')) {
            throw new UnusableAnswer('Antwort ist keine Wiedergabeliste');
        }
        // Eine Übersicht verweist auf weitere Listen (Bildqualitäten, Tonspuren), jede andere Liste
        // auf Segmente, Schlüssel und Kopfdaten.
        $isOverview = str_contains($text, '#EXT-X-STREAM-INF');
        $new = static fn (string $address): string => $replace(self::resolve($address, $url), $isOverview);
        $inTag = static fn (array $match): string => 'URI="' . $new($match[1]) . '"';
        $lines = array_map(static fn (string $line): string => match (true) {
            $line === '' => '',
            $line[0] === '#' => preg_replace_callback('/\bURI="([^"]*)"/', $inTag, $line),
            default => $new($line),
        }, array_map('trim', preg_split('/\R/', $text)));
        return implode("\n", $lines);
    }

    /** Vollständige Adresse zu einer, die sich auf $base bezieht (RFC 3986, Abschnitt 5) */
    public static function resolve(string $address, string $base): string
    {
        if (!preg_match('~^(https?):(//[^/?#]+)([^?#]*)~i', $base, $part)) {
            throw new UnusableAnswer('Adresse der Wiedergabeliste ist unbrauchbar');
        }
        [, $scheme, $host, $path] = $part;
        $address = explode('#', $address, 2)[0];
        [$target, $query] = explode('?', $address, 2) + ['', null];
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $address)) {
            return $address;
        }
        if (str_starts_with($address, '//')) {
            return "$scheme:$address";
        }
        if ($target === '') {
            $target = $path;
        } elseif ($target[0] !== '/') {
            $target = substr($path, 0, (int) strrpos($path, '/')) . "/$target";
        }
        $steps = [];
        foreach (explode('/', substr($target, 1)) as $step) {
            if ($step === '..') {
                array_pop($steps);
            } elseif ($step !== '.') {
                $steps[] = $step;
            }
        }
        return "$scheme:$host/" . implode('/', $steps) . ($query === null ? '' : "?$query");
    }
}
