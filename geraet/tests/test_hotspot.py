import json
import os
import shutil
import unittest
from unittest import mock

from support import FAKES, FolderTest

from infoterminal import hotspot, network
from infoterminal.files import read_json, write_json
from infoterminal.hotspot import NAME, HotspotError

HOME = {"art": "wifi", "zustand": "connected", "ap": "yes", "uuid": "uuid-daheim"}


class HotspotTest(FolderTest):
    """Mit dem nachgestellten nmcli aus tests/nachbau, nie mit dem echten WLAN."""

    def setUp(self):
        super().setUp()
        self.assertEqual(shutil.which("nmcli"), str(FAKES / "nmcli"))
        patched = mock.patch.object(hotspot.time, "sleep", lambda seconds: None)
        patched.start()
        self.addCleanup(patched.stop)
        self.set()

    def set(self, **changes):
        self.write("nmcli.json", {
            "laeuft": True, "funk": "enabled", "schalter": False, "adresse": True, "fehler": "",
            "karten": {"eno1": {"art": "ethernet", "zustand": "connected", "ap": "", "uuid": "uuid-kabel"},
                       "wlp1s0": HOME},
            "profile": {"Kabel": "uuid-kabel", "Daheim: 5 GHz": "uuid-daheim"}, **changes})

    @property
    def machine(self):
        return json.loads((self.folder / "nmcli.json").read_text())

    def test_on_and_off_again(self):
        before = self.machine
        self.assertIsNone(hotspot.status(self.paths))
        found = hotspot.switch_on(self.paths, 8085)
        self.assertEqual((found.device, found.name, found.address), ("wlp1s0", NAME, "http://10.42.0.1:8085"))
        self.assertEqual(self.machine["karten"]["wlp1s0"]["uuid"], "hotspot")
        self.assertEqual(self.machine["karten"]["eno1"], before["karten"]["eno1"], "das Kabel bleibt unberührt")
        self.assertEqual(read_json(self.paths.lan_file), {
            "adresse": "http://10.42.0.1:8085", "wlan": {"name": NAME, "passwort": found.password}})
        self.assertEqual(self.paths.lan_file.stat().st_mode & 0o777, 0o600)
        self.assertEqual(hotspot.status(self.paths), found)
        self.assertTrue(hotspot.left_on(self.paths))

        self.assertEqual(hotspot.switch_off(self.paths), [])
        self.assertEqual(self.machine, before, "alles wie vorher")
        self.assertFalse(self.paths.lan_file.exists())
        self.assertFalse(hotspot.left_on(self.paths))

    def test_a_new_password_each_time(self):
        first = hotspot.switch_on(self.paths, 8085).password
        hotspot.switch_off(self.paths)
        self.assertNotEqual(hotspot.switch_on(self.paths, 8085).password, first)
        self.assertGreaterEqual(len(first), 8)

    def test_radio_was_off(self):
        self.set(funk="disabled", karten={"wlp1s0": {**HOME, "zustand": "unavailable", "uuid": ""}})
        hotspot.switch_on(self.paths, 8085)
        self.assertEqual(self.machine["funk"], "enabled")
        hotspot.switch_off(self.paths)
        self.assertEqual(self.machine["funk"], "disabled")

    def test_airplane_mode(self):
        self.set(funk="disabled", schalter=True, karten={"wlp1s0": {**HOME, "zustand": "unavailable", "uuid": ""}})
        with self.assertRaisesRegex(HotspotError, "Flugmodus"):
            hotspot.switch_on(self.paths, 8085)
        self.assertEqual(self.machine["funk"], "disabled")

    def test_failure_restores_the_connection(self):
        for changes, text in ((dict(fehler="Connection activation failed: Not authorized to share connections via wifi."),
                               "darf das WLAN nicht umschalten"),
                              (dict(fehler="Connection activation failed: IP configuration could not be reserved"),
                               "dnsmasq-base"),
                              (dict(adresse=False), "keine Adresse")):
            with self.subTest(text):
                self.set(**changes)
                before = self.machine
                with self.assertRaisesRegex(HotspotError, text):
                    hotspot.switch_on(self.paths, 8085)
                self.assertEqual(self.machine, before)
                self.assertFalse(self.paths.lan_file.exists())
                self.assertFalse(hotspot.left_on(self.paths))

    def test_unsuitable_computers(self):
        for changes, text in ((dict(karten={}), "Keine WLAN-Karte"), (dict(laeuft=False), "NetworkManager läuft nicht"),
                              (dict(karten={"wlp1s0": {**HOME, "ap": "no"}}), "kann kein eigenes WLAN")):
            with self.subTest(text):
                self.set(**changes)
                with self.assertRaisesRegex(HotspotError, text):
                    hotspot.switch_on(self.paths, 8085)
        os.environ["PATH"] = str(self.folder)
        with self.assertRaisesRegex(HotspotError, "network-manager"):
            hotspot.switch_on(self.paths, 8085)

    def test_previous_network_is_gone(self):
        hotspot.switch_on(self.paths, 8085)
        machine = self.machine
        del machine["profile"]["Daheim: 5 GHz"]
        self.write("nmcli.json", machine)
        (problem,) = hotspot.switch_off(self.paths)
        self.assertIn("unknown connection", problem)
        self.assertFalse(hotspot.left_on(self.paths))

    def test_after_a_hard_abort(self):
        """Abgeschossen, als das WLAN schon umgeschaltet, aber noch keine Adresse da war."""
        before = self.machine
        with mock.patch.object(hotspot, "_wait_for_address", side_effect=KeyboardInterrupt), \
                mock.patch.object(hotspot, "switch_off"), self.assertRaises(KeyboardInterrupt):
            hotspot.switch_on(self.paths, 8085)
        self.assertTrue(hotspot.left_on(self.paths))
        hotspot.switch_on(self.paths, 8085)
        self.assertEqual(hotspot.switch_off(self.paths), [])
        self.assertEqual(self.machine, before)

    def test_address_follows_the_server(self):
        self.assertFalse(hotspot.match_server(self.paths, 8085))
        self.assertFalse(self.paths.lan_file.exists())
        write_json(self.paths.lan_file, {"adresse": "http://10.42.0.1:8085", "wlan": {}})
        with mock.patch.object(network, "addresses", lambda: ["10.42.0.1"]):
            self.assertFalse(hotspot.match_server(self.paths, 8095))
        self.assertEqual(read_json(self.paths.lan_file), {"adresse": "http://10.42.0.1:8095", "wlan": {}})
        with mock.patch.object(network, "addresses", lambda: ["192.168.1.20"]):
            self.assertTrue(hotspot.match_server(self.paths, 8095))
            self.assertFalse(hotspot.match_server(self.paths, 8095))


class NetworkTest(unittest.TestCase):
    def test_only_addresses_phones_can_reach(self):
        def interface(name, *addresses):
            return {"ifname": name, "addr_info": [{"family": "inet", "local": address} for address in addresses]}

        answer = json.dumps([interface("eno1", "192.168.1.20"), interface("docker0", "172.17.0.1"), {},
                             interface("wg0", "10.9.0.2"), interface("wlp1s0", "10.42.0.1"),
                             interface("br-1a2b", "172.18.0.1")])
        with mock.patch.object(network.subprocess, "run", lambda *a, **k: mock.Mock(stdout=answer)), \
                mock.patch.object(network, "_route_address", lambda: "10.42.0.1"):
            self.assertEqual(network.addresses(), ["10.42.0.1", "192.168.1.20"])

    def test_without_tool(self):
        with mock.patch.object(network.subprocess, "run", mock.Mock(side_effect=FileNotFoundError)):
            self.assertEqual(network.addresses(), [])


if __name__ == "__main__":
    unittest.main()
