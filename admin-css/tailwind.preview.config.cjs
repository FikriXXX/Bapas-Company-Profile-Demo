// Konfigurasi Tailwind halaman pratinjau berita (dulu inline di berita_preview.php).
const path = require('path');
module.exports = {
  content: [path.join(__dirname, '..', 'backend', 'admin', 'berita_preview.php').split(path.sep).join('/')],
  theme: {
    extend: {
      fontFamily: { sans: ['"Public Sans"', 'sans-serif'] },
      colors: { primary: '#0A1E42', secondary: '#B8901F' },
    },
  },
};
