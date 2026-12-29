import { describe, expect, it } from 'vitest';
import { withLinks } from '../../src/lib/legal/links';

describe('withLinks', () => {
  it('verlinkt Mail und Webseite', () => {
    expect(withLinks('<li>E-Mail: info@berghotel-muster.example</li>')).toBe('<li>E-Mail: <a href="mailto:info@berghotel-muster.example">info@berghotel-muster.example</a></li>');
    expect(withLinks('<br>www.t-wolf.it</p>')).toBe('<br><a href="https://www.t-wolf.it" target="_blank" rel="noopener">www.t-wolf.it</a></p>');
  });

  it('lässt den Punkt am Satzende draußen', () => {
    expect(withLinks('Schreiben Sie an info@berghotel-muster.example.')).toMatch(/<\/a>\.$/);
    expect(withLinks('00187 Rom, www.garanteprivacy.it.')).toMatch(/www\.garanteprivacy\.it<\/a>\.$/);
  });

  it('fasst sonst nichts an', () => {
    const text = '<h2>Technik</h2><p>MwSt.-Nr. IT03289650214, Art. 6 Abs. 1 lit. f DSGVO, Powered by T-Wolf.it</p>';
    expect(withLinks(text)).toBe(text);
  });
});
