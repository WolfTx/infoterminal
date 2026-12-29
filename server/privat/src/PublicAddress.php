<?php

declare(strict_types=1);

namespace Infoterminal;

use Infoterminal\Device\Hotspot;

/**
 * Adresse, unter der Gäste die Seiten am eigenen Handy öffnen, z. B. https://berghotel-muster.example oder
 * http://192.168.1.20:8085, ohne Schrägstrich am Ende. Sie steht in den QR-Codes und im Kalender.
 * Leer, solange das Gerät in keinem Netz ist: Dann findet es auch kein Handy.
 */
final class PublicAddress
{
    /** @param int $port Port, über den die laufende Anfrage kam */
    public static function of(App $app, int $port): string
    {
        return $app->settings()->url('allgemein', 'oeffentliche_adresse')
            ?: (new Hotspot($app))->address() ?? self::homeAddress($port);
    }

    /**
     * Adresse dieses Geräts im Hausnetz, für die Vorführung.
     *
     * Ein UDP-Socket „verbindet“ sich mit einer Adresse, die es nicht gibt (192.0.2.1 ist für
     * Beispiele reserviert). Gesendet wird dabei nichts, aber das Betriebssystem wählt die
     * Netzwerkkarte und damit die Adresse, unter der Handys im selben Netz das Gerät finden.
     * Der Rechnername taugt dafür nicht: Er zeigt oft auf 127.0.1.1.
     */
    private static function homeAddress(int $port): string
    {
        $socket = @stream_socket_client('udp://192.0.2.1:9', $code, $message, 1);
        $address = $socket === false ? '' : (string) stream_socket_get_name($socket, false);
        $ip = strstr($address, ':', true) ?: self::localNetworkIp(net_get_interfaces() ?: []);
        return $ip === null ? '' : 'http://' . $ip . ($port === 80 ? '' : ":$port");
    }

    /**
     * Ohne Weg ins Internet, z. B. im eigenen Vorführ-WLAN, bleibt nur die Liste der Netzwerkkarten.
     *
     * @param array<array> $interfaces wie von net_get_interfaces()
     */
    public static function localNetworkIp(array $interfaces): ?string
    {
        foreach ($interfaces as $name => $interface) {
            // Interne Netze von Containern und virtuellen Maschinen erreicht kein Handy.
            if (!($interface['up'] ?? false) || preg_match('/^(lo|docker|br-|veth|virbr|tun|tap|wg)/', (string) $name)) {
                continue;
            }
            foreach ($interface['unicast'] ?? [] as $entry) {
                $ip = $entry['address'] ?? '';
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !str_starts_with($ip, '169.254.')) {
                    return $ip;
                }
            }
        }
        return null;
    }
}
