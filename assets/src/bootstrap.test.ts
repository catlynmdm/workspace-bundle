import { describe, expect, it } from 'vitest';
import { safeLink, safePath, safeUrl } from './bootstrap';

describe('safePath', () => {
  it('keeps site paths only', () => {
    expect(safePath('/app')).toBe('/app');
    expect(safePath('//evil.example')).toBe('');
    expect(safePath('/\\evil.example')).toBe('');
    expect(safePath('javascript:alert(1)')).toBe('');
    expect(safePath('/a"b')).toBe('');
  });
});

describe('safeUrl', () => {
  it('allows paths and http(s) links', () => {
    expect(safeUrl('/bundles/logo.svg')).toBe('/bundles/logo.svg');
    expect(safeUrl('https://catlyn.io/demo')).toBe('https://catlyn.io/demo');
  });
  it('refuses script and data links', () => {
    expect(safeUrl('javascript:alert(1)')).toBeNull();
    expect(safeUrl(' JavaScript:alert(1)')).toBeNull();
    expect(safeUrl('data:text/html,<script>1</script>')).toBeNull();
  });
  it('allows inline images only where an image is expected', () => {
    expect(safeUrl('data:image/png;base64,AAAA', true)).toBe('data:image/png;base64,AAAA');
    expect(safeUrl('data:image/png;base64,AAAA')).toBeNull();
  });
});

describe('safeLink', () => {
  it('allows mailto: links and everything safeUrl allows', () => {
    expect(safeLink('mailto:hello@catlyn.io?subject=Catlyn%20demo%20request')).toBe('mailto:hello@catlyn.io?subject=Catlyn%20demo%20request');
    expect(safeLink('MAILTO:hello@catlyn.io')).toBe('MAILTO:hello@catlyn.io');
    expect(safeLink('https://login.example.com/sso')).toBe('https://login.example.com/sso');
    expect(safeLink('/app/login')).toBe('/app/login');
  });
  it('refuses script links, broken mailto: values and images', () => {
    expect(safeLink('javascript:alert(1)')).toBeNull();
    expect(safeLink('mailto:a@b.c"onclick="x')).toBeNull();
    expect(safeLink('mailto: a@b.c')).toBeNull();
    expect(safeLink('data:image/png;base64,AAAA')).toBeNull();
  });
  it('is not used for loaded addresses: safeUrl still refuses mailto:', () => {
    expect(safeUrl('mailto:hello@catlyn.io')).toBeNull();
  });
});
