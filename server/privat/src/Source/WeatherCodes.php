<?php

declare(strict_types=1);

namespace Infoterminal\Source;

/**
 * Bezeichnungen der Wettercodes des Landeswetterdienstes (Buchstaben a–z).
 *
 * Der Open Data Hub liefert sie nur in der Sprache der Anfrage, und auf Englisch holprig
 * („Dull, slightly snowfall“). Mit dieser Tabelle genügt ein Abruf für alle Sprachen.
 *
 * Deutsch und Italienisch sind der Wortlaut des Dienstes (Wetterarchiv im Open Data Hub,
 * Oktober 2025 bis Juli 2026). Dort kamen i, m, p, s und v–z nicht vor; i, m und p sind nach
 * demselben Muster gebildet, s stammt aus dem Landeswetterbericht, v–z sind nach den amtlichen
 * Symbolbildern icon_22 bis icon_26 benannt.
 */
final class WeatherCodes
{
    private const NAMES = [
        'a' => ['de' => 'Wolkenlos', 'it' => 'Sereno', 'en' => 'Clear'],
        'b' => ['de' => 'Heiter', 'it' => 'Poco nuvoloso', 'en' => 'Partly cloudy'],
        'c' => ['de' => 'Wolkig', 'it' => 'Nuvoloso', 'en' => 'Cloudy'],
        'd' => ['de' => 'Stark bewölkt', 'it' => 'Molto nuvoloso', 'en' => 'Very cloudy'],
        'e' => ['de' => 'Bedeckt', 'it' => 'Coperto', 'en' => 'Overcast'],
        'f' => ['de' => 'Wolkig, mäßiger Regen', 'it' => 'Nuvoloso, piogge moderate', 'en' => 'Cloudy, moderate rain'],
        'g' => ['de' => 'Wolkig, starker Regen', 'it' => 'Nuvoloso, piogge intense', 'en' => 'Cloudy, heavy rain'],
        'h' => ['de' => 'Bedeckt, mäßiger Regen', 'it' => 'Coperto, piogge moderate', 'en' => 'Overcast, moderate rain'],
        'i' => ['de' => 'Bedeckt, starker Regen', 'it' => 'Coperto, piogge intense', 'en' => 'Overcast, heavy rain'],
        'j' => ['de' => 'Bedeckt, leichter Regen', 'it' => 'Coperto, piogge deboli', 'en' => 'Overcast, light rain'],
        'k' => ['de' => 'Durchscheinende Bewölkung', 'it' => 'Nuvolosità translucida', 'en' => 'Thin cloud'],
        'l' => ['de' => 'Wolkig, leichter Schneefall', 'it' => 'Nuvoloso, nevicate deboli', 'en' => 'Cloudy, light snow'],
        'm' => ['de' => 'Wolkig, starker Schneefall', 'it' => 'Nuvoloso, nevicate intense', 'en' => 'Cloudy, heavy snow'],
        'n' => ['de' => 'Bedeckt, leichter Schneefall', 'it' => 'Coperto, nevicate deboli', 'en' => 'Overcast, light snow'],
        'o' => ['de' => 'Bedeckt, mäßiger Schneefall', 'it' => 'Coperto, nevicate moderate', 'en' => 'Overcast, moderate snow'],
        'p' => ['de' => 'Bedeckt, starker Schneefall', 'it' => 'Coperto, nevicate intense', 'en' => 'Overcast, heavy snow'],
        'q' => ['de' => 'Wolkig, Schneeregen', 'it' => 'Nuvoloso, pioggia e neve', 'en' => 'Cloudy, sleet'],
        'r' => ['de' => 'Bedeckt, Schneeregen', 'it' => 'Coperto, pioggia e neve', 'en' => 'Overcast, sleet'],
        's' => ['de' => 'Hochnebel', 'it' => 'Nebbia alta', 'en' => 'High fog'],
        't' => ['de' => 'Nebel', 'it' => 'Nebbia', 'en' => 'Fog'],
        'u' => ['de' => 'Wolkig, Gewitter mit mäßigen Schauern', 'it' => 'Nuvoloso, temporali con moderati rovesci', 'en' => 'Cloudy, thunderstorms with moderate showers'],
        'v' => ['de' => 'Bedeckt, Gewitter mit starken Schauern', 'it' => 'Coperto, temporali con forti rovesci', 'en' => 'Overcast, thunderstorms with heavy showers'],
        'w' => ['de' => 'Wolkig, Gewitter mit Schneeregen', 'it' => 'Nuvoloso, temporali con pioggia e neve', 'en' => 'Cloudy, thunderstorms with sleet'],
        'x' => ['de' => 'Bedeckt, Gewitter mit Schneeregen', 'it' => 'Coperto, temporali con pioggia e neve', 'en' => 'Overcast, thunderstorms with sleet'],
        'y' => ['de' => 'Wolkig, Gewitter mit Schneefall', 'it' => 'Nuvoloso, temporali con nevicate', 'en' => 'Cloudy, thunderstorms with snow'],
        'z' => ['de' => 'Bedeckt, Gewitter mit Schneefall', 'it' => 'Coperto, temporali con nevicate', 'en' => 'Overcast, thunderstorms with snow'],
    ];

    /** @param string $fallback Text der Quelle, falls sie einen neuen Code einführt */
    public static function name(string $code, string $lang, string $fallback): string
    {
        return self::NAMES[$code][$lang] ?? $fallback;
    }
}
