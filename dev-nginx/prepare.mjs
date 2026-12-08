// dev-nginx/prepare.mjs - menyiapkan uji lokal nginx + php-fpm + mysql.
// Hanya MEMBACA berkas produksi; semua keluaran ada di dev-nginx/ (di-.gitignore).
//   node dev-nginx/prepare.mjs [--clean]
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(here, '..');
const www = path.join(here, 'www');
const rnd = (n) => crypto.randomBytes(n);

if (process.argv.includes('--clean')) fs.rmSync(www, { recursive: true, force: true });

// 1. nginx: turunkan dari backend/nginx.conf.example
let conf = fs.readFileSync(path.join(root, 'backend', 'nginx.conf.example'), 'utf8');
const second = conf.indexOf('server {', conf.indexOf('server {') + 1); // buang blok redirect :80
if (second < 0) throw new Error('Blok server HTTPS tidak ditemukan di nginx.conf.example');
conf = conf.slice(second)
  .replace(/^[ \t]*listen 443 ssl http2;[ \t]*$/m, '    listen 80;')
  .replace(/^[ \t]*listen \[::\]:443.*\r?\n/m, '')
  .replace(/^[ \t]*ssl_[a-z_]+ .*\r?\n/gm, '')
  .replace(/^[ \t]*server_name .*$/m, '    server_name localhost;')
  .replace(/^(\s*)include snippets\/fastcgi-php\.conf;/gm, '$1fastcgi_index index.php;')
  .replace(/fastcgi_pass unix:[^;]+;/g, 'fastcgi_pass php:9000;');
fs.writeFileSync(path.join(here, 'nginx', 'default.conf'),
  '# DIHASILKAN dari backend/nginx.conf.example oleh prepare.mjs. Jangan diedit.\n' + conf);

// 2. php.ini
fs.copyFileSync(path.join(root, 'backend', 'php.ini.example'), path.join(here, 'php', '99-bapas.ini'));

// 3. webroot = backend + hasil build frontend (sama seperti penempatan di produksi)
// Kunci/rahasia dan log asli tidak ikut disalin; uji memakai rahasia acak di www/.env
const skip = new Set(['backups', 'node_modules', '.env', 'security_keys.php', 'logs', 'storage']);
fs.cpSync(path.join(root, 'backend'), www, {
  recursive: true,
  filter: (src) => !skip.has(path.basename(src)),
});
const dist = path.join(root, 'frontend', 'dist');
if (fs.existsSync(dist)) fs.cpSync(dist, www, { recursive: true });
else console.warn('PERINGATAN: frontend/dist belum ada. Jalankan "npm run build" lalu ulangi.');
for (const d of ['logs', 'storage', 'uploads']) {
  fs.mkdirSync(path.join(www, d), { recursive: true });
  try { fs.chmodSync(path.join(www, d), 0o777); } catch { /* Windows */ }
}

// 4. rahasia acak khusus uji lokal (tidak pernah masuk repo)
const composeEnv = path.join(here, '.env');
if (!fs.existsSync(composeEnv)) {
  const dbPass = rnd(16).toString('hex');
  fs.writeFileSync(composeEnv,
    `MYSQL_DATABASE=bapas_db\nMYSQL_USER=bapas_app\nMYSQL_PASSWORD=${dbPass}\nMYSQL_ROOT_PASSWORD=${rnd(16).toString('hex')}\n`);
}
const kv = Object.fromEntries(fs.readFileSync(composeEnv, 'utf8').trim().split('\n').map((l) => l.split('=')));
const appEnv = path.join(www, '.env');
if (!fs.existsSync(appEnv)) {
  fs.writeFileSync(appEnv,
    `APP_ENV=production\nAPP_DEBUG=false\nDB_HOST=mysql\nDB_PORT=3306\nDB_NAME=${kv.MYSQL_DATABASE}\n` +
    `DB_USER=${kv.MYSQL_USER}\nDB_PASS=${kv.MYSQL_PASSWORD}\n` +
    `SESSION_COOKIE_SECURE=false\n` + // uji lokal lewat HTTP; di produksi JANGAN diisi (bawaan: Secure)
    `APP_ENCRYPTION_KEY=${rnd(32).toString('base64')}\nCSRF_SECRET=${rnd(16).toString('hex')}\n`);
}
console.log('Siap. Lanjut: docker compose -f dev-nginx/docker-compose.yml up -d --build');
