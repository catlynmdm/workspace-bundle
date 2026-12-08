import { describe, expect, it } from 'vitest';
import { fileSize, rangeSelect, tileMeta } from './format';

describe('asset formatting', () => {
  it('labels sizes like the PoC', () => {
    expect(fileSize(0)).toBe('0 KB');
    expect(fileSize(369050)).toBe('360.4 KB');
    expect(fileSize(1677722)).toBe('1.6 MB');
    expect(tileMeta('jpg', 1677722)).toBe('JPG · 1.6 MB');
    expect(tileMeta('', 2048)).toBe('FILE · 2.0 KB');
  });

  it('selects ranges with shift and toggles single items', () => {
    const order = [1, 2, 3, 4, 5];
    expect([...rangeSelect(order, new Set(), null, 3)]).toEqual([3]);
    expect([...rangeSelect(order, new Set([3]), null, 3)]).toEqual([]);
    expect([...rangeSelect(order, new Set([2]), 2, 4)].sort()).toEqual([2, 3, 4]);
    expect([...rangeSelect(order, new Set(), 5, 4)].sort()).toEqual([4, 5]);
  });
});
