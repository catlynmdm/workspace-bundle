import { act, fireEvent, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { renderUi } from '../test/render';
import { groupItems, Sidebar } from './Sidebar';
import { useSidebar } from './useSidebar';
import { brokenRules } from '../auth/PasswordRules';

const menu = {
  sections: [
    { id: 'overview', items: [{ id: 'dashboard', label: 'nav.dashboard', path: '/', icon: 'dashboard' }] },
    {
      id: 'products',
      items: [
        { id: 'class:Product', label: 'Product', path: '/classes/Product', icon: 'class', count: 1000 },
        { id: 'class:Device', label: 'Device', path: '/classes/Device', icon: 'class', count: 40 },
      ],
    },
    { id: 'shop', items: [{ id: 'shopify', label: 'Shopify', href: 'https://example.test', icon: 'integrations' }] },
  ],
};

function Harness() {
  const s = useSidebar();
  return (
    <MemoryRouter initialEntries={['/classes/Device']}>
      <Sidebar collapsed={s.collapsed} mobile={s.mobile} open={s.drawerOpen} suffix="" onToggle={s.toggle} onNavigate={() => undefined} />
    </MemoryRouter>
  );
}

describe('sidebar', () => {
  afterEach(() => vi.unstubAllGlobals());

  function setup(width = 1440) {
    Object.defineProperty(window, 'innerWidth', { value: width, configurable: true });
    const calls: { url: string; method: string; body?: string }[] = [];
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
        const url = String(input);
        calls.push({ url, method: init?.method ?? 'GET', body: init?.body as string | undefined });
        const body = url.endsWith('/menu') ? menu : { value: null };
        return new Response(JSON.stringify(body), { headers: { 'content-type': 'application/json' } });
      }),
    );
    renderUi(<Harness />);
    return calls;
  }

  it('shows the sections and items the server sends, any class', async () => {
    setup();
    expect(await screen.findByRole('link', { name: /Device/ })).toHaveClass('active');
    expect(screen.getByText('Product management')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Dashboard/ })).not.toHaveClass('active');
    expect(screen.getByText('1,000')).toBeInTheDocument();
    // a section a bundle added keeps its id as heading; href items are plain links
    expect(screen.getByText('shop')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Shopify/ })).toHaveAttribute('href', 'https://example.test');
  });

  it('collapses with the [ key and saves the choice', async () => {
    const calls = setup();
    await screen.findByText('Product management');
    act(() => {
      fireEvent.keyDown(window, { key: '[' });
    });
    expect(screen.queryByText('Product management')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Expand sidebar/ })).toHaveAttribute('aria-expanded', 'false');
    // labels move to aria-label for icon-only links
    expect(screen.getByRole('link', { name: 'Device' })).toBeInTheDocument();
    await waitFor(() => expect(calls.some((c) => c.method === 'PUT' && c.url.endsWith('/preferences/sidebar'))).toBe(true));
    expect(JSON.parse(calls.find((c) => c.method === 'PUT')!.body!)).toEqual({ value: 'collapsed' });
  });

  it('ignores [ while typing', async () => {
    setup();
    await screen.findByText('Product management');
    const input = document.createElement('input');
    document.body.appendChild(input);
    fireEvent.keyDown(input, { key: '[' });
    expect(screen.getByText('Product management')).toBeInTheDocument();
    input.remove();
  });
});

describe('narrow windows', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('start collapsed without touching the saved choice', async () => {
    Object.defineProperty(window, 'innerWidth', { value: 1000, configurable: true });
    const fetchMock = vi.fn(async (_input: RequestInfo | URL) => new Response(JSON.stringify(menu), { headers: { 'content-type': 'application/json' } }));
    vi.stubGlobal('fetch', fetchMock);
    renderUi(<Harness />);
    expect(await screen.findByRole('link', { name: 'Device' })).toBeInTheDocument();
    expect(screen.queryByText('Product management')).not.toBeInTheDocument();
    expect(fetchMock.mock.calls.every((c) => !String(c[0]).includes('/preferences'))).toBe(true);
  });
});

describe('password rules', () => {
  it('matches the default policy', () => {
    expect(brokenRules('short')).toEqual(['min_length', 'uppercase', 'digit']);
    expect(brokenRules('Longenough1')).toEqual([]);
    expect(brokenRules('Admin-password1', 'admin')).toEqual(['username']);
  });
});

describe('class groups', () => {
  it('folds the entries of one group where its first entry stands', () => {
    const items = [
      { id: 'a', label: 'Category', group: 'Catalog' },
      { id: 'b', label: 'Device' },
      { id: 'c', label: 'Product', group: 'Catalog' },
      { id: 'd', label: 'Assets' },
    ];
    expect(groupItems(items)).toEqual([
      { group: 'Catalog', items: [items[0], items[2]] },
      { item: items[1] },
      { item: items[3] },
    ]);
  });
});
