// Konfigurasi Tailwind panel admin (dulu inline di header.php). Build: npm run build:admin-css
const path = require('path');
// fast-glob butuh garis miring biasa, juga di Windows
const admin = (p) => path.join(__dirname, '..', 'backend', 'admin', p).split(path.sep).join('/');
module.exports = {
  content: [admin('**/*.php'), '!' + admin('berita_preview.php'), admin('assets/admin-ui.js')],
  theme: {
    extend: {
      fontFamily: {
        sans: ['"Public Sans"', 'system-ui', '-apple-system', 'sans-serif'],
        mono: ['"IBM Plex Mono"', 'ui-monospace', 'monospace'],
      },
      colors: {
        navy: { DEFAULT: '#0A1E42', dark: '#061530', light: '#132C5B' },
        gold: { DEFAULT: '#B8901F', light: '#E8C766' },
        surface: { DEFAULT: '#FFFFFF', bg: '#F5F6F8', muted: '#FAFBFC' },
        border: { DEFAULT: '#E4E7EC', subtle: '#F0F2F5' },
      },
      borderRadius: { DEFAULT: '8px', sm: '6px', md: '8px', lg: '8px', xl: '8px', '2xl': '8px' },
    },
  },
};
