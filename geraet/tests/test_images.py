import os
import random
import unittest
from unittest import mock

from support import PICTURE, FolderTest

from infoterminal import images
from infoterminal.images import BadImage, clean


class CleanTest(unittest.TestCase):
    def test_metadata_is_removed(self):
        self.assertIn(b"Testkamera", PICTURE)
        self.assertIn(b"Testkommentar", PICTURE)
        cleaned = clean(PICTURE + b"Anhang hinter dem Bild")
        self.assertEqual((cleaned.width, cleaned.height), (160, 120))
        for secret in (b"Testkamera", b"Testkommentar", b"Exif", b"Anhang"):
            self.assertNotIn(secret, cleaned.data)
        self.assertEqual(clean(cleaned.data).data, cleaned.data)

    def test_broken_answers_are_refused(self):
        for text, data in (("leer", b""), ("HTML", b"\n<html>Anmeldung"), ("PNG", b"\x89PNG\r\n"),
                           ("unvollständig", PICTURE[:-2]), ("unvollständig", PICTURE[: len(PICTURE) // 2]),
                           ("beschädigt", b"\xff\xd8" + b"Unsinn" * 9), ("beschädigt", b"\xff\xd8\xff\xd9")):
            with self.subTest(text=text, size=len(data)), self.assertRaisesRegex(BadImage, text):
                clean(data)

    def test_random_damage_never_crashes(self):
        chance = random.Random(1)
        for _ in range(500):
            data = bytearray(PICTURE[: chance.randrange(len(PICTURE))] if chance.random() < 0.3 else PICTURE)
            for _ in range(5):
                if data:
                    data[chance.randrange(len(data))] = chance.randrange(256)
            try:
                clean(bytes(data))
            except BadImage:
                pass


class PrepareTest(FolderTest):
    def only(self, wanted: str | None) -> None:
        """Lässt nur eines der drei Werkzeuge gelten."""
        for name in ("_with_pillow", "_with_ffmpeg", "_with_imagemagick"):
            if name != wanted:
                patched = mock.patch.object(images, name, lambda data: [])
                patched.start()
                self.addCleanup(patched.stop)

    def test_every_tool_shrinks_and_cleans(self):
        with mock.patch.multiple(images, BIG=150, SMALL=60, _MIN_SIDE=10):
            for name in ("_with_pillow", "_with_ffmpeg", "_with_imagemagick"):
                with self.subTest(name):
                    if not getattr(images, name)(PICTURE):
                        self.skipTest("Werkzeug fehlt")
                    big, small = (clean(data) for data in getattr(images, name)(PICTURE))
                    self.assertEqual((big.width, small.width), (150, 60))
                    self.assertIn(big.height, (112, 113))
                    self.assertNotIn(b"Testkamera", big.data + small.data)

    def test_small_picture_is_not_enlarged(self):
        big, small = images.prepare(PICTURE)
        self.assertEqual((big.width, small.width), (160, 160))

    def test_without_tools_the_cleaned_original_goes_out(self):
        self.only(None)
        big, small = images.prepare(PICTURE)
        self.assertEqual(big, clean(PICTURE))
        self.assertEqual(small, big)

    def test_failing_tool_is_skipped(self):
        self.only("_with_ffmpeg")
        (self.folder / "ffmpeg").write_text("#!/bin/sh\necho Kaputt >&2; exit 1\n")
        (self.folder / "ffmpeg").chmod(0o755)
        os.environ["PATH"] = f"{self.folder}:{os.environ['PATH']}"
        with self.assertLogs("infoterminal", "WARNING") as logged:
            big, _ = images.prepare(PICTURE)
        self.assertEqual(big, clean(PICTURE))
        self.assertIn("Kaputt", logged.output[0])


if __name__ == "__main__":
    unittest.main()
