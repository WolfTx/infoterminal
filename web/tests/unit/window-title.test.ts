import { expect, it } from 'vitest';
import { windowTitle } from '../../src/handy/window-title';

it('nennt Überschrift, Thema und Hotel in der Sprache des Gastes', () => {
  expect(windowTitle('Plima-Schluchtenweg', 'wandern', 'de')).toBe('Plima-Schluchtenweg · Wandern · Berghotel Muster');
  expect(windowTitle('Camera 201', 'zimmer', 'it')).toBe('Camera 201 · Camere · Berghotel Muster');
});

it('nennt nichts doppelt', () => {
  expect(windowTitle('Hiking', 'wandern', 'en')).toBe('Hiking · Berghotel Muster');
  expect(windowTitle('Willkommen im Berghotel Muster', null, 'de')).toBe('Berghotel Muster');
});

it('lässt weg, was auf der Seite nur den Umbruch regelt', () => {
  expect(windowTitle('Verkehrs\u00admeldungen vom 1.\u00a0Mai, E\u2011Bike', 'verkehr', 'de')).toBe('Verkehrsmeldungen vom 1. Mai, E-Bike · Verkehr & Panne · Berghotel Muster');
});
