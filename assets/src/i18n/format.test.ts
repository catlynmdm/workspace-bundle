import { describe, expect, it } from 'vitest';
import { format } from './format';

describe('format', () => {
  it('fills values and picks a word by the count', () => {
    expect(format('{u} {u|user|users} · {p} {p|permission|permissions}', { u: 1, p: 5 })).toBe('1 user · 5 permissions');
    expect(format('{n} {n|file|files}', { n: 0 })).toBe('0 files');
    expect(format('{count} {count|record|records}', { count: '1,000' })).toBe('1,000 records');
    expect(format('{count} {count|record|records}', { count: '1' })).toBe('1 record');
  });

  it('reads counts formatted for any language', () => {
    expect(format('{count} {count|Datensatz|Datensätze}', { count: '1.000' })).toBe('1.000 Datensätze');
    expect(format('{count} {count|record|records}', { count: '1\u202f000' })).toBe('1\u202f000 records');
  });

  it('follows the plural rule of the language', () => {
    expect(format('{n} {n|fichier|fichiers}', { n: 0 }, 'fr')).toBe('0 fichier');
    expect(format('{n} {n|file|files}', { n: 0 }, 'en')).toBe('0 files');
    expect(format('{n} {n|oggetto|oggetti}', { n: 1 }, 'it')).toBe('1 oggetto');
  });

  it('leaves unknown placeholders alone', () => {
    expect(format('Hello {name}', {})).toBe('Hello {name}');
  });
});
