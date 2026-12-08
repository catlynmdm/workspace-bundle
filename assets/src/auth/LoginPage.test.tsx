import { fireEvent, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it } from 'vitest';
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

  it('shows the demo account and fills the form with it', () => {
    bootstrap.demoLogin = { username: 'demouser', password: 'secret' };
    page();
    fireEvent.click(screen.getByText('Demo account'));
    expect(screen.getByRole('textbox', { name: 'Username' })).toHaveValue('demouser');
    expect(document.getElementById('login-password')).toHaveValue('secret');
  });
});
