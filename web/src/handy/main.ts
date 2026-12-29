import '../lib/styles/tokens.css';
import './styles.css';
import { mount } from 'svelte';
import App from './App.svelte';
import { bigScreen } from './big-screen';
import { countScan } from './count';
import { keepOffline } from './offline';

function start(): void {
  const early = document.querySelector('.erst');
  mount(App, { target: document.getElementById('app')! });
  // Erst jetzt: Scheitert der Start, bleibt der feste Inhalt aus index.html stehen.
  early?.remove();
  countScan();
  void keepOffline();
}

const instead = await bigScreen();
if (instead === null) start();
else location.replace(instead);
