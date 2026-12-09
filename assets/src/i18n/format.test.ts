import { describe, expect, it } from 'vitest';
import { format } from './format';

describe('format', () => {
  it('fills values and picks a word by the count', () => {
    expect(format('{u} {u|user|users} · {p} {p|permission|permissions}', { u: 1, p: 5 })).toBe('1 user · 5 permissions');
    expect(format('{n} {n|file|files}', { n: 0 })).toBe('0 files');
    expect(format('{count} {count|record|records}', { count: '1,000' })).toBe('1,000 records');
    expect(format('{count} {count|record|records}', { count: '1' })).toBe('1 record');
  });

  it('leaves unknown placeholders alone', () => {
    expect(format('Hello {name}', {})).toBe('Hello {name}');
  });
});
