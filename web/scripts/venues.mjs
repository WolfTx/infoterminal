/** Ausflugsziele mit einem Haus oder einer Anlage. „Latsch: Menhir und Kirchen“ oder eine Schlucht ist keine Ortsangabe. */
const BUILT = ['kirche', 'burg', 'museum', 'sport'];

/**
 * Bekannte Orte mit Namen und Koordinaten, alle aus den Inhalten. Damit nennt der Server Veranstaltungen beim
 * Namen, von denen die Quelle nur weiß, wo sie liegen (RegionEvents.php).
 */
export function venues({ haus, touren, fahrplaene, sehenswertes }) {
  const titled = [...fahrplaene.bahnen, ...sehenswertes.orte.filter((place) => BUILT.includes(place.art))];
  return [haus.kontakt, ...touren.flatMap((tour) => tour.einkehr), ...titled.map((place) => ({ ...place, name: place.titel }))]
    .filter((place) => place.lat !== undefined && place.lon !== undefined)
    .map(({ name, lat, lon }) => ({ name: typeof name === 'string' ? { de: name, it: name, en: name } : name, lat, lon }));
}
