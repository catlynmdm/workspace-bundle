import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Built into the bundle's public/ dir and served via assets:install.
export default defineConfig({
  plugins: [react()],
  base: '/bundles/catlynworkspace/build/',
  build: {
    outDir: '../public/build',
    emptyOutDir: true,
    manifest: true,
    sourcemap: false,
    rolldownOptions: { input: 'src/main.tsx' },
  },
});
