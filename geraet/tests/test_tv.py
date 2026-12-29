import json
import unittest
from datetime import datetime, time, timedelta
from unittest import mock

from support import FolderTest

from infoterminal import tv
from infoterminal.files import read_json
from infoterminal.tv import Tv, TvError, TvSchedule, planned


class FakeTv(FolderTest):
    """Mit dem nachgestellten cec-client aus tests/nachbau."""

    def setUp(self):
        super().setUp()
        self.slept = []
        self.tv = Tv(self.paths, sleep=self.slept.append)
        self.set()

    def set(self, adapter="da", power="standby", obeys=True):
        self.write("cec.json", {"adapter": adapter, "strom": power, "gehorcht": obeys})

    def sent(self) -> list[str]:
        """Alle Befehle seit dem letzten Aufruf."""
        lines = self.lines("cec.log")
        (self.folder / "cec.log").unlink(missing_ok=True)
        return lines


class TvTest(FakeTv):
    def test_states(self):
        for power, state in {"on": tv.ON, "standby": tv.OFF, "in transition from standby to on": tv.ON,
                             "in transition from on to standby": tv.OFF, "unknown": tv.UNKNOWN}.items():
            self.set(power=power)
            self.assertEqual(self.tv.state(), state, power)

    def test_switching_on_also_selects_our_input(self):
        self.assertEqual(self.tv.switch(tv.ON), tv.ON)
        self.assertEqual(self.sent(), ["on 0", "as", "pow 0"])
        self.assertEqual(self.slept, [tv.WAKE_SECONDS])

    def test_switching_off(self):
        self.set(power="on")
        self.assertEqual(self.tv.switch(tv.OFF), tv.OFF)
        self.assertEqual(self.sent(), ["standby 0", "pow 0"])

    def test_problems_are_explained(self):
        for adapter, text in {"fehlt": "Kein CEC-Adapter", "belegt": "Gruppe dialout"}.items():
            self.set(adapter=adapter)
            with self.assertRaisesRegex(TvError, text):
                self.tv.state()
        with mock.patch("shutil.which", lambda name: None), self.assertRaisesRegex(TvError, "apt install cec-utils"):
            self.tv.state()

    def test_hanging_adapter(self):
        self.set(adapter="haengt")
        real = tv.process.run_tool
        with mock.patch.object(tv.process, "run_tool", lambda *a, timeout, **k: real(*a, timeout=0.3, **k)):
            with self.assertRaisesRegex(TvError, "antwortet nicht"):
                self.tv.state()


class PlanTest(unittest.TestCase):
    def test_plan(self):
        day = datetime(2026, 12, 23)
        for clock, wish, since in (("05:00", tv.OFF, "22T23:00"), ("06:30", tv.ON, "23T06:30"),
                                   ("22:59", tv.ON, "23T06:30"), ("23:00", tv.OFF, "23T23:00")):
            moment = datetime.combine(day, time.fromisoformat(clock))
            found = planned(moment, time(6, 30), time(23, 0))
            self.assertEqual((found[0], found[1].strftime("%dT%H:%M")), (wish, since), clock)

    def test_without_plan_always_on(self):
        for on, off in ((None, None), (time(7), None), (time(7), time(7))):
            self.assertEqual(planned(datetime(2026, 12, 23, 3), on, off)[0], tv.ON)


class ScheduleTest(FakeTv):
    def setUp(self):
        super().setUp()
        self.moment = datetime(2026, 12, 23, 6, 25)
        settings = self.configure("[fernseher]\ncec = ja\n")
        self.schedule = TvSchedule(self.paths, settings, self.tv, clock=lambda: self.moment)

    def until(self, clock: str) -> None:
        """Lässt den Dienst jede Minute laufen, bis zu dieser Uhrzeit."""
        end = datetime.combine(self.moment.date(), time.fromisoformat(clock))
        end += timedelta(days=end <= self.moment)
        while self.moment < end:
            self.assertEqual(self.schedule.run(), 60)
            self.moment += timedelta(minutes=1)

    def power(self) -> str:
        return json.loads((self.folder / "cec.json").read_text())["strom"]

    def by_hand(self, wish: str) -> None:
        with mock.patch.object(tv, "datetime", mock.Mock(now=lambda: self.moment)):
            tv.remember_manual(self.paths, wish)
        self.set(power="on" if wish == tv.ON else "standby")

    def test_a_whole_day(self):
        self.until("06:30")
        self.assertEqual(self.power(), "standby")
        self.sent()
        self.until("06:31")
        self.assertEqual(self.sent(), ["pow 0", "on 0", "as", "pow 0"])
        self.until("06:51")
        self.assertEqual(self.sent(), ["pow 0"] * 2, "nur alle zehn Minuten, solange er an ist")
        self.moment = self.moment.replace(hour=22, minute=58)
        self.until("23:00")
        self.assertEqual(self.sent(), ["pow 0"])
        self.until("23:01")
        self.assertEqual(self.sent(), ["pow 0", "standby 0", "pow 0"])
        self.until("06:30")
        self.assertEqual(self.sent(), [], "nachts herrscht Ruhe")

    def test_energy_saver_switched_it_off(self):
        """Nach der EU-Vorgabe schalten sich Fernseher nach einigen Stunden selbst ab."""
        self.until("07:00")
        self.set(power="standby")
        self.until("07:12")
        self.assertEqual(self.power(), "on")

    def test_switched_off_by_hand_stays_off_until_the_next_morning(self):
        self.until("07:00")
        self.by_hand(tv.OFF)
        self.until("06:30")
        self.assertEqual(self.power(), "standby")
        self.until("06:32")
        self.assertEqual(self.power(), "on")

    def test_switched_on_at_night_by_remote_control(self):
        self.moment = self.moment.replace(hour=23)
        self.until("23:30")
        self.set(power="on")
        self.until("06:00")
        self.assertEqual(self.power(), "on", "nicht dagegen ankämpfen")

    def test_restart_at_night_does_not_switch_again(self):
        self.moment = self.moment.replace(hour=23)
        self.until("23:30")
        self.sent()
        self.schedule = TvSchedule(self.paths, self.configure(), self.tv, clock=lambda: self.moment)
        self.until("23:59")
        self.assertEqual(self.sent(), [])

    def test_tv_that_does_not_follow(self):
        self.set(power="standby", obeys=False)
        self.moment = datetime(2026, 12, 23, 9, 0)
        with self.assertLogs("infoterminal", "WARNING") as logged:
            self.until("10:00")
        self.assertEqual(len(logged.output), 1)
        self.assertEqual(self.sent().count("on 0"), 6, "alle zehn Minuten ein Versuch")
        self.assertEqual(read_json(tv.state_file(self.paths))["fehler"], "Der Fernseher geht nicht an.")

    def test_missing_adapter_is_reported_and_picked_up_again(self):
        self.set(adapter="fehlt")
        self.moment = datetime(2026, 12, 23, 9, 0)
        with self.assertLogs("infoterminal", "WARNING"):
            self.until("09:05")
        self.set(power="standby")
        self.until("09:15")
        self.assertEqual(self.power(), "on")
        self.assertIsNone(read_json(tv.state_file(self.paths))["fehler"])


if __name__ == "__main__":
    unittest.main()
