import { pixelsPerRem } from '../lib/map/model';

/** So lange nach einem Tipp, der etwas ausgelöst hat, darf keine wirksame Berührung beginnen, in Millisekunden. */
const PAUSE = 500;
/** Setzen zwei Finger in diesem Abstand auf, gilt das als gleichzeitig, in Millisekunden. */
const TOGETHER = 500;
/** So viele Finger gleichzeitig sind eine Hand und kein Tipp. */
const HAND = 3;
/** Wer länger neben einem anderen Finger aufliegt, ruht dort nur, in Millisekunden. */
const RESTING = 1000;
/** Weiter gerutscht ist es für den Browser kein Klick mehr, in Pixeln. Er rollt dann, was sich in diese Richtung rollen lässt. */
const SLOP = 15;
/** Ab 650 Millisekunden Druck meldet der Browser keinen Klick mehr, sondern bietet sein Menü an. Das hier liegt sicher darunter. */
const LONG = 500;
/** Hat eine Liste vor so kurzer Zeit noch gerollt, gleitet sie, und der Finger hält sie nur an, in Millisekunden. */
const GLIDING = 200;
/** So lange nach dem Abheben kann der Klick des Browsers noch kommen, in Millisekunden. */
const SETTLE = 50;

export interface Point {
  x: number;
  y: number;
}

/** Worauf ein Finger zeigt */
export interface Target {
  /** Schaltfläche; null, wo es nichts anzutippen gibt */
  button: HTMLElement | null;
  /** Schaltfläche, die man absichtlich schnell hintereinander tippt (`data-schnell`) */
  quick: boolean;
  /** Karte: Dort ziehen und zoomen zwei Finger. */
  map: Element | null;
}

/** Wo und wann ein Finger aufsetzt */
export interface Contact extends Target, Point {
  at: number;
  /** pointerId; der Klick des Browsers trägt dieselbe. */
  pointer: number;
  /** So weit darf er rutschen, in Pixeln. */
  reach: number;
  /** Was unter ihm rollt, wenn er um so viel zieht */
  rolls: (dx: number, dy: number) => Element | null;
}

interface Finger extends Contact {
  /** kann ein Tipp sein, auch wenn der Browser keinen Klick meldet */
  tap: boolean;
  /** weiter gerutscht, als der Browser es einem Klick zugesteht */
  slipped: boolean;
  /** lag zugleich mit einem anderen auf */
  company: boolean;
  /** hat schon gewirkt oder kam in der Pause: Er löst nichts mehr aus. */
  spent: boolean;
}

const distance = (a: Point, b: Point) => Math.hypot(a.x - b.x, a.y - b.y);

/** Jetzt, auf derselben Uhr wie die Zeitstempel der Berührungen */
const eventTime = () => new Event('').timeStamp;

/**
 * Entscheidet für das ganze Terminal, welche Berührung etwas auslöst. Schaltflächen reagieren wie
 * überall auf Klicks und müssen von alldem nichts wissen.
 *
 * Ein Doppeltipp wirkt einmal: Der zweite Tipp träfe sonst, was der erste gerade erst unter den
 * Finger gebracht hat. Und es zählt auch der Tipp, für den der Browser keinen Klick meldet, weil der
 * Finger mehr als 15 Pixel gerutscht ist (bei 4K auf 65 Zoll 6 mm), lange drückt oder daneben eine
 * Hand aufliegt.
 *
 * Bei der Maus zählt vom Doppelklick nur der erste Klick. Das hilft auch, wenn sich ein Touchrahmen als
 * Maus ausgibt. Die Tastatur geht an alldem vorbei.
 */
export class Taps {
  #down = new Map<number, Finger>();
  /** die letzten zehn, auch schon abgehobene: Ist das Gerät beschäftigt, kommt ihr Klick erst, wenn der nächste schon aufliegt. */
  #recent: Finger[] = [];
  /** Pause nach dem letzten Tipp; quick: Er galt einer Schaltfläche für schnelles Tippen. */
  #pause = { until: 0, quick: false };
  /** was zuletzt gerollt ist */
  #rolled: { box: Node; at: number } | null = null;

  constructor(private readonly now = eventTime) {}

  press(id: number, contact: Contact): void {
    const others = [...this.#down.values()];
    const together = others.filter((other) => contact.at - other.at < TOGETHER);
    const stops = this.#rolled !== null && contact.at - this.#rolled.at < GLIDING && this.#rolled.box.contains(contact.button);
    const finger: Finger = {
      ...contact,
      // Von zweien zugleich zählt der erste.
      tap: contact.button !== null && !stops && !together.some((other) => other.tap),
      slipped: false,
      company: others.length > 0,
      spent: contact.at < this.#pause.until && !(this.#pause.quick && contact.quick),
    };
    for (const other of others) {
      other.company = true;
      if (finger.map && other.map === finger.map) finger.tap = other.tap = false;
    }
    if (together.length + 1 >= HAND) for (const one of [finger, ...together]) one.tap = false;
    this.#down.set(id, finger);
    this.#recent = [...this.#recent.slice(-9), finger];
  }

  move(id: number, to: Point): void {
    const finger = this.#down.get(id);
    if (!finger || distance(finger, to) <= SLOP) return;
    if (distance(finger, to) > finger.reach) finger.tap = false;
    if (finger.slipped) return;
    finger.slipped = true;
    // Wer rollt, tippt nicht, und wer dabei daneben aufliegt, auch nicht.
    const rolled = finger.rolls(to.x - finger.x, to.y - finger.y);
    if (rolled) for (const one of this.#down.values()) if (rolled.contains(one.button)) one.tap = false;
  }

  /** Etwas rollt, mit dem Finger oder von selbst weiter. */
  roll(box: Node, at: number): void {
    this.#rolled = { box, at };
  }

  /** Ein Finger hebt ab. Zurück kommt er nur, wenn es ein Tipp sein kann, für den der Browser keinen Klick meldet. */
  lift(id: number, at: number): Finger | null {
    const finger = this.#down.get(id);
    this.#down.delete(id);
    if (!finger?.tap) return null;
    const held = at - finger.at;
    if (finger.company) return held < RESTING ? finger : null;
    return finger.slipped || held > LONG ? finger : null;
  }

  /** Kurz nach dem Abheben: Darf er wirken, oder hat der Browser doch noch einen Klick gemeldet? */
  settle(finger: Finger): boolean {
    return this.#spend(finger, finger);
  }

  /** Der Browser meldet einen Klick. Darf er wirken? */
  click(pointer: number, target: Target): boolean {
    const finger = this.#recent.find((one) => one.pointer === pointer);
    return finger === undefined || this.#spend(finger, target);
  }

  #spend(finger: Finger, { button, quick }: Target): boolean {
    if (finger.spent) return false;
    finger.spent = true;
    if (!button) return true;
    // Auch wer schon aufgesetzt hat, bevor das hier ankam, löst nichts mehr aus.
    for (const other of this.#recent) if (!(quick && other.quick)) other.spent = true;
    // Die Pause zählt erst ab da, wo das Gerät den Tipp verarbeitet hat. Vorher sieht niemand, was er ausgelöst hat.
    const pause = (this.#pause = { until: Infinity, quick });
    setTimeout(() => (pause.until = this.now() + PAUSE));
    return true;
  }

  start(): () => void {
    const stop = new AbortController();
    const quietly = { capture: true, passive: true, signal: stop.signal };

    let pointers: number[] = [];
    /** Kommt unmittelbar vor touchstart, einmal für jeden Finger, der aufsetzt. */
    const pointed = ({ pointerId, pointerType }: PointerEvent) => {
      if (pointerType === 'touch') pointers.push(pointerId);
    };
    const pressed = (event: TouchEvent) => {
      // Verschwindet eine Schaltfläche unter dem Finger, erfährt das Fenster nicht mehr, dass er abhebt.
      const present = new Set([...event.touches].map((touch) => touch.identifier));
      for (const id of this.#down.keys()) if (!present.has(id)) this.#down.delete(id);
      for (const [i, { identifier, target, clientX: x, clientY: y }] of [...event.changedTouches].entries()) {
        const rolls = (dx: number, dy: number) => rolling(target as Element, dx, dy);
        const pointer = pointers.at(i - event.changedTouches.length) ?? -1;
        this.press(identifier, { ...targetOf(target), x, y, at: event.timeStamp, pointer, reach: pixelsPerRem(), rolls });
      }
      pointers = [];
    };
    const moved = (event: TouchEvent) => {
      for (const { identifier, clientX: x, clientY: y } of event.changedTouches) this.move(identifier, { x, y });
    };
    const lifted = (event: TouchEvent) => {
      for (const { identifier, clientX, clientY } of event.changedTouches) {
        const finger = this.lift(identifier, event.timeStamp);
        const button = finger?.button;
        if (!button?.contains(document.elementFromPoint(clientX, clientY))) continue;
        setTimeout(() => {
          if (this.settle(finger!)) button.click();
        }, SETTLE);
      }
    };
    const cancelled = (event: TouchEvent) => {
      for (const { identifier } of event.changedTouches) this.#down.delete(identifier);
    };
    const rolled = (event: Event) => this.roll(event.target as Node, event.timeStamp);
    /** Wer lange drückt, meint einen Tipp und nicht das Menü des Browsers. */
    const pressedLong = (event: PointerEvent) => {
      if (event.pointerType === 'touch') event.preventDefault();
    };
    const clicked = (event: PointerEvent) => {
      const target = targetOf(event.target!);
      if (event.pointerType === 'touch' ? this.click(event.pointerId, target) : event.detail < 2 || target.quick) return;
      event.preventDefault();
      event.stopImmediatePropagation();
    };

    addEventListener('pointerdown', pointed, quietly);
    addEventListener('touchstart', pressed, quietly);
    addEventListener('touchmove', moved, quietly);
    addEventListener('touchend', lifted, quietly);
    addEventListener('touchcancel', cancelled, quietly);
    addEventListener('scroll', rolled, quietly);
    addEventListener('contextmenu', pressedLong, { capture: true, signal: stop.signal });
    addEventListener('click', clicked, { capture: true, signal: stop.signal });
    return () => stop.abort();
  }
}

const MAP = '.maplibregl-map';

function targetOf(node: EventTarget): Target {
  const element = node as Element;
  const button = element.closest<HTMLElement>('button:enabled');
  return { button, quick: button?.dataset.schnell !== undefined, map: element.closest(MAP) };
}

/** Was der Browser rollt, wenn der Finger in diese Richtung zieht. Die Karte geht in jede. */
function rolling(on: Element, dx: number, dy: number): Element | null {
  const across = Math.abs(dx) > Math.abs(dy);
  for (let box: Element | null = on; box; box = box.parentElement) {
    if (box.matches(MAP)) return box;
    const { overflowX, overflowY } = getComputedStyle(box);
    if (!/auto|scroll/.test(across ? overflowX : overflowY)) continue;
    const before = across ? box.scrollLeft : box.scrollTop;
    const after = (across ? box.scrollWidth - box.clientWidth : box.scrollHeight - box.clientHeight) - before;
    if (((across ? dx : dy) < 0 ? after : before) >= 1) return box;
  }
  return null;
}

export const taps = new Taps();
