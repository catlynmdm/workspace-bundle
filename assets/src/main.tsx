import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { isSignedIn } from './bootstrap';
import { GuestApp } from './auth/GuestApp';
import './design/tokens.css';
import './design/app.css';
import './design/auth.css';

// After a deploy the old chunk files are gone; load the page once more to get the new build.
window.addEventListener('vite:preloadError', (event) => {
  const key = 'catlyn-workspace-reloaded';
  if (sessionStorage.getItem(key)) return;
  sessionStorage.setItem(key, '1');
  event.preventDefault();
  location.reload();
});

const root = createRoot(document.getElementById('root')!);

// signed out, only the login pages load; the workspace is a chunk of its own
if (!isSignedIn()) {
  root.render(
    <StrictMode>
      <GuestApp />
    </StrictMode>,
  );
} else {
  import('./App').then(({ renderApp }) => renderApp(root));
}
