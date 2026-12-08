import { spawn, execSync } from 'child_process';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const backendDir = path.resolve(__dirname, '../backend');

function findPhpBinary() {
  try {
    execSync('php -v', { stdio: 'ignore' });
    return 'php';
  } catch {
    const knownPaths = [
      'C:\\xampp\\php\\php.exe',
      'D:\\xampp\\php\\php.exe',
      'C:\\laragon\\bin\\php\\current\\php.exe'
    ];
    for (const p of knownPaths) {
      if (fs.existsSync(p)) return p;
    }
  }
  return null;
}

const phpBinary = findPhpBinary();
if (!phpBinary) {
  console.error('\x1b[31m[PHP Error] PHP tidak ditemukan di sistem / XAMPP. Pastikan PHP terpasang.\x1b[0m');
  process.exit(1);
}

console.log(`\x1b[32m[Backend PHP] Menjalankan server di http://127.0.0.1:8000 dari folder: ${backendDir}\x1b[0m`);

// Router blocks config/, backups/, logs/, scripts/ and dotfiles because
// the PHP built-in server does not honour backend/.htaccess.
const routerFile = path.resolve(__dirname, 'php-router.php');

// shell: false so paths with spaces are passed safely as single arguments.
const phpProcess = spawn(phpBinary, ['-S', '127.0.0.1:8000', routerFile], {
  cwd: backendDir,
  stdio: 'inherit',
  shell: false
});

phpProcess.on('error', (err) => {
  console.error('\x1b[31m[Backend PHP Error]\x1b[0m', err);
});

phpProcess.on('close', (code) => {
  console.log(`[Backend PHP] Server berhenti dengan kode ${code}`);
});

process.on('SIGINT', () => {
  phpProcess.kill('SIGINT');
  process.exit();
});

process.on('SIGTERM', () => {
  phpProcess.kill('SIGTERM');
  process.exit();
});