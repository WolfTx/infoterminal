import { describe, expect, it } from 'vitest';
import { endSpace } from '../../src/terminal/ui/strip';

describe('Ende der Auswahlreihe', () => {
  // fünf Karten zu 480 px mit 16 px Abstand
  const starts = [0, 496, 992, 1488, 1984];
  const full = 2464;

  it('lässt vorne eine ganze Karte beginnen statt den Rest der vorigen', () => {
    const width = 1200;
    const leftmost = full + endSpace(starts, full, width) - width;
    expect(leftmost).toBe(1488);
  });

  it('gilt auch für zwei Reihen', () => {
    expect(endSpace([0, 190, 380, 0, 190, 380], 600, 260)).toBe(380 - 340);
  });

  it('fügt nichts an, wenn schon eine Karte vorne beginnt oder alles nebeneinander passt', () => {
    expect(endSpace(starts, full, full - 992)).toBe(0);
    expect(endSpace(starts, full, 2464)).toBe(0);
    expect(endSpace(starts, full, 3000)).toBe(0);
  });

  it('fügt nichts an, wenn schon die letzte Karte breiter ist als der Bildschirm', () => {
    expect(endSpace(starts, full, 300)).toBe(0);
  });
});
