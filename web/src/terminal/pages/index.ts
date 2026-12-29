import { Pages } from '../../lib/pages.svelte';

export const pages = new Pages({
  wetter: () => import('./WeatherPage.svelte'),
  veranstaltungen: () => import('./EventsPage.svelte'),
  wandern: () => import('./HikingPage.svelte'),
  radfahren: () => import('./CyclingPage.svelte'),
  sehenswertes: () => import('./PlacesPage.svelte'),
  fahrplaene: () => import('./TimetablePage.svelte'),
  guestpass: () => import('./GuestPassPage.svelte'),
  verkehr: () => import('./TrafficPage.svelte'),
  haus: () => import('./HousePage.svelte'),
  zimmer: () => import('./RoomsPage.svelte'),
  kosmetik: () => import('./BeautyPage.svelte'),
  reiterhof: () => import('./RidingPage.svelte'),
  fernsehen: () => import('./TvPage.svelte'),
  impressum: () => import('./ImprintPage.svelte'),
  datenschutz: () => import('./PrivacyPage.svelte'),
  quellen: () => import('./SourcesPage.svelte'),
});
