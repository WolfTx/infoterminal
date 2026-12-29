import socket
import threading
import unittest
from collections.abc import Iterator
from contextlib import contextmanager
from datetime import datetime, timedelta, timezone
from unittest import mock

from support import GERAET, PICTURE, PORT, FolderTest, serving

from kamera_nachbilden import Camera as FakeCamera

from infoterminal import webcam
from infoterminal.api import ApiError
from infoterminal.files import read_json, write_json
from infoterminal.images import clean
from infoterminal.webcam import Camera, CameraError, SamplePictures, Shot, WebcamBridge

URL = f"http://127.0.0.1:{PORT}/cgi-bin/bild.cgi?kanal=1&art=0"


class DigestTest(unittest.TestCase):
    CHALLENGE = ('Digest realm="http-auth@example.org", qop="auth, auth-int", algorithm=%s, '
                 'nonce="7ypf/xlj9XXwfDPEoM4URrv/xwf94BcCAzFZH4GiTo0v", '
                 'opaque="FQhe/qaU925kfnzjCev0ciny7QMkPqMAFRtzCUYo5tdS"')

    def test_examples_from_rfc_7616(self):
        for algorithm, response in (("MD5", "8ca523f5e9506fed4657c9700eebdbec"),
                                    ("SHA-256", "753927fa0e85d155564e2e272a28d1802ca10daf4496794697cf8db5856cb6c1")):
            ((_, details),) = webcam.parse_challenges([self.CHALLENGE % algorithm])
            header = webcam.digest_authorization(details, "Mufasa", "Circle of Life", "/dir/index.html",
                                                 cnonce="f2/wE4q74E6zIJEtWaHKaf5wv/H5QzzpXusqGemxURZJ")
            self.assertIn(f'response="{response}"', header)

    def test_example_from_rfc_2069_without_qop(self):
        details = {"realm": "testrealm@host.com", "nonce": "dcd98b7102dd2f0e8b11d0f600bfb0c093"}
        header = webcam.digest_authorization(details, "Mufasa", "CircleOfLife", "/dir/index.html")
        # Nachgerechnet mit: md5(md5(benutzer:bereich:kennwort):nonce:md5(GET:/dir/index.html))
        self.assertIn('response="1949323746fe6a43ef61f9606e7febea"', header)
        self.assertNotIn("cnonce", header)

    def test_several_offers_in_one_line(self):
        offers = webcam.parse_challenges(['Digest realm="a, b", nonce="x", algorithm=MD5, Basic realm="c"', "Bearer"])
        self.assertEqual([scheme for scheme, _ in offers], ["digest", "basic", "bearer"])
        self.assertEqual(offers[0][1]["realm"], "a, b")

    def test_unknown_procedure_is_refused(self):
        for details in ({"nonce": "x", "algorithm": "NEU"}, {"nonce": "x", "qop": "auth-int"}, {}):
            with self.subTest(details), self.assertRaisesRegex(CameraError, "nicht vorgesehen"):
                webcam.digest_authorization(details, "a", "b", "/")


class CameraTest(FolderTest):
    @contextmanager
    def fake(self, **options) -> Iterator[list[str]]:
        """Nachgestellte Kamera mit zwei Bildern; liefert ihr Protokoll."""
        folder, log = self.folder / "bilder", []
        folder.mkdir(exist_ok=True)
        (folder / "1.jpg").write_bytes(PICTURE)
        (folder / "2.jpg").write_bytes(PICTURE + b"zwei")
        note = mock.patch("kamera_nachbilden.Handler.log_message", lambda _, text, *values: log.append(text % values))
        with serving(FakeCamera(("127.0.0.1", PORT), folder, **options)), note:
            yield log

    def test_pictures_in_turn(self):
        with self.fake():
            camera = Camera(URL)
            self.assertEqual([len(camera.fetch().data) - len(PICTURE) for _ in range(3)], [0, 4, 0])

    def test_basic_and_digest(self):
        for auth, algorithm in (("basic", "MD5"), ("digest", "MD5"), ("digest", "SHA-256")):
            with self.subTest(auth + algorithm), \
                    self.fake(auth=auth, algorithm=algorithm, user="küche", password='ge"h:eim'):
                self.assertEqual(Camera(URL, auth, "küche", 'ge"h:eim').fetch().data, PICTURE)

    def test_wrong_password_is_tried_only_once(self):
        """Viele Kameras sperren das Konto nach wenigen Fehlversuchen."""
        with self.fake(auth="digest", user="a", password="b") as log, \
                self.assertRaisesRegex(CameraError, "Benutzer oder Kennwort") as caught:
            Camera(URL, "digest", "a", "falsch").fetch()
        self.assertGreaterEqual(caught.exception.wait, 1800)
        self.assertEqual(len(log), 2, "eine Frage, ein Anmeldeversuch")

    def test_wrong_kind_of_login_is_named(self):
        with self.fake(auth="digest"), self.assertRaisesRegex(CameraError, "Anmeldung digest; .* anmeldung = keine"):
            Camera(URL).fetch()

    def test_no_answer(self):
        with self.assertRaisesRegex(CameraError, "nicht erreichbar"):
            Camera(URL).fetch()

    def test_dripping_camera_does_not_block(self):
        with socket.create_server(("127.0.0.1", PORT)) as listener, mock.patch.object(webcam, "TIMEOUT", 0.3):
            def drip():
                connection, _ = listener.accept()
                connection.recv(2000)
                connection.sendall(b"HTTP/1.0 200 OK\r\n\r\n")
                try:
                    while not done.wait(0.05):
                        connection.sendall(b"\xff")
                except OSError:
                    pass
                connection.close()
            done = threading.Event()
            thread = threading.Thread(target=drip)
            thread.start()
            with self.assertRaisesRegex(CameraError, "Zeitüberschreitung"):
                Camera(URL).fetch()
            done.set()
            thread.join()

    def test_time_of_the_picture(self):
        old = datetime.now(timezone.utc) - timedelta(days=3)
        now = datetime.now(timezone.utc)
        self.assertEqual(webcam.taken_at(Shot(b"", old), foreign=True), old)
        for shot, foreign in ((Shot(b"", old), False), (Shot(b"", None), True),
                              (Shot(b"", now + timedelta(days=1)), True), (Shot(b"", now - timedelta(days=900)), True)):
            self.assertLess(abs(webcam.taken_at(shot, foreign) - now), timedelta(seconds=5))


class SampleTest(FolderTest):
    def test_shipped_pictures(self):
        """Gleiches Format, damit der Tagesverlauf nicht springt, und nichts, was über Ort oder Gerät verrät."""
        for season in ("winter", "sommer"):
            files = sorted((GERAET / "beispielbilder" / season).iterdir())
            self.assertTrue(2 <= len(files) <= 4, files)
            for file in files:
                with self.subTest(file.name):
                    data = file.read_bytes()
                    picture = clean(data)
                    self.assertEqual((picture.width, picture.height), (1920, 1080))
                    self.assertEqual(picture.data, data, "enthält Metadaten")

    def test_in_turn_and_by_season(self):
        for month, season in ((12, "winter"), (3, "winter"), (4, "sommer"), (11, "sommer")):
            with self.subTest(month):
                files = sorted((GERAET / "beispielbilder" / season).iterdir())
                pictures = SamplePictures(self.paths.sample_pictures, clock=lambda: datetime(2026, month, 1))
                shots = [pictures.fetch() for _ in range(len(files) + 1)]
                self.assertEqual([shot.data for shot in shots], [file.read_bytes() for file in [*files, files[0]]])
                self.assertEqual(len({shot.credit for shot in shots}), 1, "sonst gibt es keinen gemeinsamen Verlauf")

    def test_missing_pictures(self):
        with self.assertRaisesRegex(CameraError, "unvollständig"):
            SamplePictures(self.folder).fetch()

    def test_only_without_any_camera(self):
        self.assertTrue(self.configure().shows_samples)
        remote = '[anzeige]\nadresse = "https://example.org/terminal"\n'
        for text, expected in (
                ('[webcam]\nadresse = "http://192.0.2.7/bild.jpg"', False), ('[webcam]\nfremde_quelle = "Bergbahn"', False),
                ("[webcam]\nbeispielbilder = nein", False), ("[webcam]\naktiv = nein", False),
                ("[webcam]\nbeispielbilder = ja", True), (remote, False), (remote + "[webcam]\nbeispielbilder = auto", False),
                (remote + "[webcam]\nbeispielbilder = ja", True),
                (remote + '[webcam]\nbeispielbilder = ja\nadresse = "http://192.0.2.7/bild.jpg"', False)):
            with self.subTest(text):
                self.paths.device_ini.unlink()
                self.assertEqual(self.configure(text + "\n").shows_samples, expected)


class FakeApi:
    def __init__(self):
        self.uploads = []
        self.error = None

    def upload(self, path, fields, images):
        if self.error:
            raise self.error
        self.uploads.append((path, fields, images))


class BridgeTest(FolderTest):
    def bridge(self, extra: str = "") -> WebcamBridge:
        settings = self.configure(f'[webcam]\nadresse = "{URL}"\nalle_minuten = 5\n{extra}')
        self.api = FakeApi()
        bridge = WebcamBridge(self.paths, settings, "", self.api)
        self.shots = []
        bridge._camera.fetch = lambda: self.shots.pop(0) if self.shots else self.fail("Kamera zu oft gefragt")
        return bridge

    def state(self):
        return read_json(webcam.state_file(self.paths))

    def test_uploads_what_the_server_expects(self):
        bridge = self.bridge()
        self.shots = [Shot(PICTURE, None)]
        self.assertEqual(bridge.run(), 300)
        ((path, fields, images),) = self.api.uploads
        self.assertEqual(path, "/api/webcam")
        self.assertEqual(set(images), {"bild", "klein"})
        self.assertEqual((fields["fremde_quelle"], fields["titel"]), ("", ""))
        self.assertNotIn("beispiel", fields)
        self.assertIsNotNone(datetime.fromisoformat(fields["aufgenommen"]).tzinfo)
        self.assertIsNone(self.state()["fehler"])

    def test_foreign_camera_keeps_its_name(self):
        bridge = self.bridge('fremde_quelle = "Zufritt, Beispielkamera"\n')
        self.shots = [Shot(PICTURE, None)]
        bridge.run()
        self.assertEqual(self.api.uploads[0][1]["titel"], "Zufritt, Beispielkamera")
        self.assertEqual(self.api.uploads[0][1]["fremde_quelle"], "Zufritt, Beispielkamera")

    def test_samples_keep_the_rhythm_of_a_camera(self):
        self.api = FakeApi()
        bridge = WebcamBridge(self.paths, self.configure("[webcam]\nalle_minuten = 5\n"), "", self.api)
        self.assertEqual([bridge.run() for _ in range(2)], [300, 300])
        (_, first, images), (_, second, others) = self.api.uploads
        self.assertEqual((first["beispiel"], first["fremde_quelle"]), ("1", ""))
        self.assertLess(datetime.now().astimezone() - datetime.fromisoformat(first["aufgenommen"]), timedelta(seconds=30))
        self.assertEqual({**first, "aufgenommen": ""}, {**second, "aufgenommen": ""})
        self.assertNotEqual(images["bild"], others["bild"])

    def test_frozen_camera_is_not_reported_as_new(self):
        bridge = self.bridge()
        self.shots = [Shot(PICTURE, None)] * 3
        with self.assertLogs("infoterminal", "INFO") as logged:
            for _ in range(3):
                self.assertEqual(bridge.run(), 300)
        self.assertEqual(len(self.api.uploads), 1)
        self.assertEqual(len([line for line in logged.output if "dasselbe Bild" in line]), 1)

    def test_a_camera_that_is_back_is_no_longer_reported(self):
        """Auch dann nicht, wenn sie noch dasselbe Bild zeigt wie vor dem Ausfall."""
        bridge = self.bridge()
        answers = iter([Shot(PICTURE, None), CameraError("Zeitüberschreitung"), Shot(PICTURE, None)])

        def fetch() -> Shot:
            if isinstance(answer := next(answers), Exception):
                raise answer
            return answer

        bridge._camera.fetch = fetch
        with self.assertLogs("infoterminal", "INFO"):
            bridge.run()
            write_json(webcam.state_file(self.paths), {**self.state(), "bild": "2026-12-23T08:00:00+01:00"})
            bridge.run()
            self.assertEqual(self.state()["fehler"], "Zeitüberschreitung")
            bridge.run()
        self.assertIsNone(self.state()["fehler"])
        self.assertEqual(self.state()["bild"], "2026-12-23T08:00:00+01:00", "das Bild ist deshalb nicht neuer")
        self.assertEqual(len(self.api.uploads), 1)

    def test_errors_wait_longer_each_time(self):
        bridge = self.bridge()
        self.api.error = ApiError("weg")
        pauses = []
        with self.assertLogs("infoterminal", "WARNING") as logged:
            for _ in range(9):
                self.shots = [Shot(PICTURE, None)]
                pauses.append(bridge.run())
        self.assertEqual(pauses, [30, 60, 120, 240, 480, 960, 1800, 1800, 1800])
        self.assertEqual(len(logged.output), 1, "dieselbe Meldung nur einmal")
        self.assertEqual(self.state()["fehler"], "weg")
        self.api.error = None
        self.shots = [Shot(PICTURE, None)]
        self.assertEqual(bridge.run(), 300, "danach wieder im gewohnten Takt")

    def test_garbage_is_not_uploaded(self):
        bridge = self.bridge()
        self.shots = [Shot(b"<html>Anmeldung</html>", None)]
        with self.assertLogs("infoterminal", "WARNING"):
            self.assertEqual(bridge.run(), 30)
        self.assertEqual(self.api.uploads, [])


if __name__ == "__main__":
    unittest.main()
