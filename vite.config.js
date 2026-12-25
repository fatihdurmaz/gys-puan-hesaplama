import { defineConfig } from 'vite'

const php = 'http://127.0.0.1:8000'

export default defineConfig({
  // Allow deployment at either the domain root or a subdirectory.
  base: './',
  build: { rollupOptions: { input: ['index.html', 'tercih.html'] } },
  // `npm run php` serves these during development.
  server: { proxy: { '/tercih.php': php, '/panel.php': php } },
})
