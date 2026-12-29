// Zuerst: Der Geräteschlüssel muss aus der Adresse, bevor die Navigation sie liest.
import './device';
import '../lib/styles/tokens.css';
import './styles.css';
import { mount } from 'svelte';
import App from './App.svelte';
import { reloadIfIncomplete } from './complete';

mount(App, { target: document.getElementById('app')! });
void reloadIfIncomplete();
