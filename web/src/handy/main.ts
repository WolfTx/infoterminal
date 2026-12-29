import '../lib/styles/tokens.css';
import './styles.css';
import { mount } from 'svelte';
import App from './App.svelte';
import { countScan } from './count';
import { keepOffline } from './offline';

const early = document.querySelector('.erst');
mount(App, { target: document.getElementById('app')! });
// Erst jetzt: Scheitert der Start, bleibt der feste Inhalt aus index.html stehen.
early?.remove();
countScan();
void keepOffline();
