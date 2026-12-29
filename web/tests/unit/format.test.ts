import { describe, expect, it } from 'vitest';
import { addDays, dayToDate, degrees, duration, isoDay, longDate, number, shortDate, time } from '../../src/lib/format';

describe('format', () => {
  it('schreibt Datum und Uhrzeit in der Zeitzone Südtirols', () => {
    const date = new Date('2026-12-31T23:30:00Z');
    expect(time(date, 'de')).toBe('00:30');
    expect(isoDay(date)).toBe('2027-01-01');
    expect(longDate(date, 'de')).toBe('Freitag, 1.\u00a0Jänner');
    expect(longDate(date, 'it')).toBe('venerdì 1°\u00a0gennaio');
    expect(longDate(date, 'en')).toBe('Friday 1\u00a0January');
  });

  it('trifft den richtigen Kalendertag auch rund um die Zeitumstellung', () => {
    for (const day of ['2026-03-29', '2026-10-25', '2027-03-28']) expect(isoDay(dayToDate(day))).toBe(day);
    expect(addDays('2027-03-27', 1)).toBe('2027-03-28');
    expect(addDays('2027-03-28', 1)).toBe('2027-03-29');
    expect(addDays('2026-10-26', -1)).toBe('2026-10-25');
    expect(addDays('2026-12-31', 1)).toBe('2027-01-01');
  });

  it('kürzt Datumsangaben je Sprache', () => {
    const day = dayToDate('2026-12-24');
    expect(shortDate(day, 'de')).toBe('Do 24.12.');
    expect(shortDate(day, 'en')).toBe('Thu 24 Dec');
    expect(shortDate(day, 'it')).toBe('gio 24/12');
    expect(longDate('2027-01-11T11:00:00Z', 'it')).toBe('lunedì 11\u00a0gennaio');
  });

  it('schreibt Temperaturen mit echtem Minus und ohne −0', () => {
    expect(degrees(-0.4)).toBe('0°');
    expect(degrees(-3.6)).toBe('−4°');
    expect(degrees(12.5)).toBe('13°');
  });

  it('schreibt Dauer und Zahlen', () => {
    expect(duration(45)).toBe('45 min');
    expect(duration(120)).toBe('2 h');
    expect(duration(150)).toBe('2 h 30 min');
    expect(number(2388, 'de')).toBe('2.388');
    expect(number(7.25, 'de', 1)).toBe('7,3');
    expect(number(2388, 'en')).toBe('2,388');
  });
});
