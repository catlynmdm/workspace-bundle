import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

const lib = (names: string) => new RegExp(`[\\\\/]node_modules[\\\\/](${names})[\\\\/]`);

// Built into the bundle's public/ dir and served via assets:install.
export default defineConfig({
  plugins: [react()],
  base: '/bundles/catlynworkspace/build/',
  build: {
    outDir: '../public/build',
    emptyOutDir: true,
    manifest: true,
    sourcemap: false,
    rolldownOptions: {
      input: 'src/main.tsx',
      output: {
        // libraries change seldom, so they get chunks of their own that stay cached between releases
        codeSplitting: {
          groups: [
            { name: 'vendor-react', test: lib('react|react-dom|scheduler|react-router|cookie|set-cookie-parser'), priority: 30 },
            {
              name: 'vendor-radix',
              test: lib('@radix-ui|@floating-ui|aria-hidden|react-remove-scroll|react-remove-scroll-bar|use-sidecar|use-callback-ref|react-style-singleton|get-nonce|detect-node-es|tslib'),
              priority: 20,
            },
            { name: 'vendor-tanstack', test: lib('@tanstack'), priority: 10 },
          ],
        },
      },
    },
  },
});
