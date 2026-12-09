import { fireEvent, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { bootstrap } from '../bootstrap';
import { renderUi } from '../test/render';
import { LoginPage } from './LoginPage';

const page = () =>
  renderUi(
    <MemoryRouter>
      <LoginPage />
    </MemoryRouter>,
  );

describe('LoginPage demo account', () => {
  afterEach(() => {
    bootstrap.demoLogin = undefined;
  });

  it('shows nothing without a demo account', () => {
    page();
    expect(screen.queryByText('Demo account')).not.toBeInTheDocument();
  });

  it('signs in with the demo account in one click', async () => {
    bootstrap.demoLogin = { username: 'demouser', password: 'secret' };
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockResolvedValue(new Response(JSON.stringify({ error: 'invalid_credentials' }), { status: 401 }));
    page();
    expect(screen.getByText('Demo account')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Sign in as demo user' }));
    expect(screen.getByRole('textbox', { name: 'Username' })).toHaveValue('demouser');
    await waitFor(() => expect(fetchMock).toHaveBeenCalled());
    const body = JSON.parse(String(fetchMock.mock.calls[0][1]?.body));
    expect(body).toMatchObject({ username: 'demouser', password: 'secret' });
    fetchMock.mockRestore();
  });
});
