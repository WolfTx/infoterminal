// Zuerst: Der Geräteschlüssel muss aus der Adresse, bevor die Navigation sie liest.
import { device } from './device';
import '../lib/styles/tokens.css';
import './styles.css';
import { mount } from 'svelte';
import App from './App.svelte';
import { reloadIfIncomplete } from './complete';
import { fitPhone } from './phone-view';

// Am Gerät im Haus steht die Bilddiagonale in der Adresse, und mit zwei Fingern vergrößern soll dort niemand.
if (!device.kiosk && device.inches === null) fitPhone();
mount(App, { target: document.getElementById('app')! });
void reloadIfIncomplete();
