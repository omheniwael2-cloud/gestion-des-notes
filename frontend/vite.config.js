import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// Port 3000 = FRONTEND_URL du .env du backend (CORS)
export default defineConfig({
  plugins: [react()],
  server: { port: 3000, strictPort: true },
});
