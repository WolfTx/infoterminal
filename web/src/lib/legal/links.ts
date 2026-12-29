/**
 * Macht Mail- und Webadressen in Impressum und Datenschutz antippbar, nur für das Handy. In den
 * Inhalten stehen sie als Text, weil am Terminal nichts nach draußen führt.
 */
export function withLinks(html: string): string {
  return html
    .replace(/[\w.-]+@[\w-]+\.[a-z]+/g, '<a href="mailto:$&">$&</a>')
    .replace(/www\.[\w.-]+\.[a-z]+/g, '<a href="https://$&" target="_blank" rel="noopener">$&</a>');
}
