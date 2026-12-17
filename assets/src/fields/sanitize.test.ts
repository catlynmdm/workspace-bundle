import { describe, expect, it } from 'vitest';
import { htmlText, sanitizeHtml } from './sanitize';

describe('sanitizeHtml', () => {
  it('keeps formatting', () => {
    expect(sanitizeHtml('<p>Hi <b>there</b></p>')).toBe('<p>Hi <b>there</b></p>');
  });

  it('drops handlers inside unwrapped tags', () => {
    const out = sanitizeHtml('<font><img src=x onerror=alert(1)><b onclick="x()">t</b></font>');
    expect(out).toBe('<b>t</b>');
  });

  it('drops scripts and unsafe links', () => {
    expect(sanitizeHtml('<script>alert(1)</script><a href="javascript:alert(1)">x</a>')).toBe(
      '<a target="_blank" rel="noreferrer">x</a>',
    );
    expect(sanitizeHtml('<a href="//evil.example">x</a>')).not.toContain('href');
    expect(sanitizeHtml('<a href="https://catlyn.io">x</a>')).toContain('href="https://catlyn.io"');
  });

  it('drops svg payloads', () => {
    expect(sanitizeHtml('<svg><script>alert(1)</script></svg>ok')).toBe('ok');
  });
});

describe('htmlText', () => {
  it('reads the text only', () => {
    expect(htmlText('<p> <br></p>').trim()).toBe('');
    expect(htmlText('<scr<script>ipt>x').includes('<script')).toBe(false);
  });
});
