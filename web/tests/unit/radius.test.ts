import { beforeEach, describe, expect, it } from 'vitest';
import { adoptRadius, cameraRadius, eventRadius, radiusIsNarrowed, radiusQuery, resetRadius } from '../../src/lib/radius.svelte';

const at = (entfernung: number | null) => ({ entfernung });

describe('Umkreis', () => {
  beforeEach(resetRadius);

  it('zeigt zuerst alles und lässt den Gast einschränken', () => {
    const items = [at(9), at(20), at(21), at(40), at(null)];
    expect(eventRadius.within(items)).toEqual(items);
    eventRadius.value = 20;
    expect(eventRadius.within(items)).toEqual([at(9), at(20), at(null)]);
    expect(eventRadius.counts(items)).toEqual([2, 3, 4, 5]);
  });

  it('lässt Unbrauchbares nicht still verschwinden', () => {
    const broken = [{}] as unknown as { entfernung: number }[];
    expect(eventRadius.within(broken)).toEqual(broken);
  });

  it('gilt für Termine und Webcams getrennt, und der nächste Gast fängt neu an', () => {
    cameraRadius.value = 25;
    expect([eventRadius.narrowed, cameraRadius.narrowed, radiusIsNarrowed()]).toEqual([false, true, true]);
    resetRadius();
    expect([cameraRadius.value, radiusIsNarrowed()]).toEqual([100, false]);
  });

  it('reist im QR-Code mit, aber nur eingeschränkt und nur zur passenden Seite', () => {
    expect(radiusQuery('veranstaltungen')).toBe('');
    eventRadius.value = 10;
    expect([radiusQuery('veranstaltungen'), radiusQuery('wetter'), radiusQuery('wandern'), radiusQuery(null)]).toEqual(['&umkreis=10', '', '', '']);
  });

  it('übernimmt aus der Adresse nur Stufen, die es gibt', () => {
    adoptRadius('veranstaltungen', '30');
    adoptRadius('wetter', '30');
    expect([eventRadius.value, cameraRadius.value]).toEqual([30, 100]);
    for (const wrong of [null, '', '0', '500', 'alles']) adoptRadius('veranstaltungen', wrong);
    adoptRadius('wandern', '10');
    expect(eventRadius.value).toBe(30);
  });
});
