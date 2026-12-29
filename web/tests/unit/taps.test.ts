import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { Taps, type Contact } from '../../src/terminal/taps';

const spot = { x: 100, y: 100 };
type Spot = Omit<Contact, 'at' | 'pointer'>;
/** Eine Schaltfläche, auf der ein Finger aufsetzen kann. Ein Tipp darf 32 Pixel rutschen, wie bei 4K. */
const button = (more: Partial<Contact> = {}): Spot => ({ button: {} as HTMLElement, quick: false, map: null, ...spot, reach: 32, rolls: () => null, ...more });
const nothing = button({ button: null });
/** Liste, in der die Schaltfläche liegt */
const list = { contains: () => true } as unknown as Element;

let taps: Taps;
let now: number;
/** pointerId des zuletzt aufgesetzten Fingers */
let pointer = 0;
const wait = (ms: number) => {
  vi.advanceTimersByTime(0);
  now += ms;
  vi.advanceTimersByTime(ms);
};
const press = (id: number, on: Spot) => taps.press(id, { ...on, at: now, pointer: (pointer += 1) });
/** Gewöhnlicher Tipp, für den der Browser einen Klick meldet. Hat er gewirkt? */
const tap = (on: Spot) => {
  press(0, on);
  wait(60);
  expect(taps.lift(0, now), 'Der Klick kommt vom Browser').toBeNull();
  return taps.click(pointer, on);
};
/** Ein Finger hebt ab, ohne dass der Browser etwas meldet. Zählt es trotzdem? */
const lift = (id: number) => {
  const finger = taps.lift(id, now);
  wait(50);
  return finger !== null && taps.settle(finger);
};

beforeEach(() => {
  vi.useFakeTimers();
  taps = new Taps(() => now);
  now = 10_000;
});
afterEach(() => void vi.useRealTimers());

describe('Schnelle Folge', () => {
  it('lässt von einem Doppeltipp nur den ersten wirken, auch auf einer anderen Schaltfläche', () => {
    for (const gap of [60, 190, 430]) {
      expect(tap(button())).toBe(true);
      wait(gap);
      expect(tap(button()), `${gap} ms danach`).toBe(false);
      wait(1000);
    }
  });

  it('nimmt danach wieder jeden Tipp an', () => {
    expect(tap(button())).toBe(true);
    wait(520);
    expect(tap(button())).toBe(true);
  });

  it('misst am Aufsetzen: Wer in der Pause aufsetzt und lange drückt, löst nichts aus', () => {
    tap(button());
    wait(300);
    press(0, button());
    wait(900);
    taps.lift(0, now);
    expect(taps.click(pointer, button())).toBe(false);
  });

  it('zählt bei Lautstärke, Zoom und Pfeilen jeden Tipp', () => {
    const louder = button({ quick: true });
    expect([1, 2, 3, 4].map(() => { wait(60); return tap(louder); })).toEqual([true, true, true, true]);
  });

  it('schützt aber auch sie vor der zweiten Hälfte eines Doppeltipps und das Übrige vor ihnen', () => {
    expect(tap(button())).toBe(true);
    wait(100);
    expect(tap(button({ quick: true }))).toBe(false);
    wait(1000);
    expect(tap(button({ quick: true }))).toBe(true);
    wait(100);
    expect(tap(button())).toBe(false);
  });

  it('lässt den zweiten Tipp auch dann aus, wenn das Gerät lange an der neuen Seite baut', () => {
    press(0, button());
    taps.lift(0, now);
    expect(taps.click(pointer, button())).toBe(true);
    now += 900; // So lange kommt kein Zeitgeber an die Reihe.
    press(0, button());
    taps.lift(0, now);
    expect(taps.click(pointer, button())).toBe(false);
  });

  it('richtet sich danach, wann der Finger aufgesetzt hat, auch wenn das Gerät es erst später erfährt', () => {
    tap(button());
    wait(700);
    taps.press(0, { ...button(), at: now - 400, pointer: (pointer += 1) });
    expect(taps.click(pointer, button())).toBe(false);
  });

  it('ordnet Klicks richtig zu, die auf einem beschäftigten Gerät erst nach dem nächsten Tipp eintreffen', () => {
    /** Zwei Tipps auf dieselbe Schaltfläche. Beim ersten Klick liegt der zweite Finger noch auf oder ist schon wieder weg. */
    const late = (on: Spot, still: boolean) => {
      const pointers = [1, 2].map((id) => {
        press(id, on);
        wait(50);
        if (id === 1 || !still) taps.lift(id, now);
        wait(100);
        return pointer;
      });
      return pointers.map((one) => taps.click(one, on));
    };
    for (const still of [true, false]) {
      expect(late(button(), still)).toEqual([true, false]);
      taps = new Taps(() => now);
      expect(late(button({ quick: true }), still)).toEqual([true, true]);
      taps = new Taps(() => now);
    }
  });

  it('sperrt nach einem Tipp ins Leere nichts', () => {
    tap(nothing);
    wait(80);
    expect(tap(button())).toBe(true);
  });
});

describe('Tipp ohne Klick des Browsers', () => {
  it('zählt, wenn der Finger ein Stück rutscht, aber nicht weiter als erlaubt', () => {
    press(0, button());
    taps.move(0, { x: 120, y: 100 });
    expect(lift(0)).toBe(true);
    wait(1000);
    press(0, button());
    taps.move(0, { x: 140, y: 100 });
    taps.move(0, { x: 101, y: 100 });
    expect(lift(0), 'weit weg und wieder zurück').toBe(false);
  });

  it('zählt nicht, wenn dabei etwas rollt', () => {
    press(0, button({ rolls: (_, dy) => (dy < 0 ? list : null) }));
    taps.move(0, { x: 100, y: 82 });
    expect(lift(0)).toBe(false);
    press(0, button({ rolls: (_, dy) => (dy < 0 ? list : null) }));
    taps.move(0, { x: 100, y: 118 });
    expect(lift(0), 'Am Anfang der Liste rollt nach unten nichts').toBe(true);
  });

  it('wirkt nicht zweimal, wenn der Browser doch noch klickt', () => {
    press(0, button());
    taps.move(0, { x: 118, y: 100 });
    const finger = taps.lift(0, now)!;
    expect(taps.click(pointer, button())).toBe(true);
    expect(taps.settle(finger)).toBe(false);
    wait(1000);
    press(0, button());
    taps.move(0, { x: 118, y: 100 });
    expect(lift(0)).toBe(true);
    expect(taps.click(pointer, button())).toBe(false);
  });

  it('zählt, wenn jemand lange drückt', () => {
    for (const held of [650, 3000]) {
      press(0, button());
      wait(held);
      expect(lift(0), `${held} ms`).toBe(true);
      wait(1000);
    }
  });

  it('zählt nicht, wenn der Finger eine gleitende Liste anhält, auch wenn er danach liegen bleibt', () => {
    for (const held of [60, 900]) {
      taps.roll(list, now);
      wait(30);
      press(0, button());
      wait(held);
      expect(lift(0), `${held} ms`).toBe(false);
    }
    taps.roll(list, now);
    wait(300);
    press(0, button());
    wait(900);
    expect(lift(0), 'Sie stand schon still').toBe(true);
  });
});

describe('Mehrere Finger', () => {
  it('zählt den tippenden Finger neben einer ruhenden Hand, aber nicht die Hand, wenn sie abhebt', () => {
    press(7, button());
    wait(3000);
    press(1, button());
    wait(60);
    expect(lift(1)).toBe(true);
    wait(2000);
    expect(lift(7)).toBe(false);
  });

  it('löst mit der Hand auch dann nichts aus, wenn sie gleich nach dem Finger abhebt', () => {
    press(7, button());
    wait(600);
    press(1, button());
    wait(60);
    expect(lift(1)).toBe(true);
    expect(lift(7)).toBe(false);
  });

  it('nimmt von zwei gleichzeitigen Tipps den, der zuerst aufgesetzt hat', () => {
    press(1, button());
    wait(40);
    press(2, button());
    wait(40);
    expect(lift(2), 'der zweite hebt zuerst ab').toBe(false);
    expect(lift(1)).toBe(true);
  });

  it('löst nichts aus, wenn einer von beiden die Liste rollt, auch nicht mit dem, der still liegt', () => {
    press(1, button());
    wait(100);
    press(2, { ...nothing, rolls: () => list });
    taps.move(2, { x: 100, y: 70 });
    wait(300);
    expect([lift(1), lift(2)]).toEqual([false, false]);
  });

  it('hält drei Finger auf einmal für eine Hand', () => {
    for (const id of [1, 2, 3]) press(id, button());
    wait(80);
    expect([1, 2, 3].map((id) => lift(id))).toEqual([false, false, false]);
  });

  it('macht aus dem Zoomen mit zwei Fingern keinen Tipp auf eine Nummer der Karte', () => {
    const map = {} as Element;
    press(1, button({ map }));
    wait(600);
    press(2, { ...nothing, map });
    wait(100);
    expect([lift(1), lift(2)]).toEqual([false, false]);
    wait(1000);
    press(7, nothing);
    wait(600);
    press(1, button({ map }));
    wait(60);
    expect(lift(1), 'Hand neben der Karte').toBe(true);
  });
});
