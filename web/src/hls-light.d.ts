// hls.js liefert für die schlanke Ausgabe keine eigenen Typen; sie hat dieselbe Oberfläche.
declare module 'hls.js/light' {
  export * from 'hls.js';
  export { default } from 'hls.js';
}
