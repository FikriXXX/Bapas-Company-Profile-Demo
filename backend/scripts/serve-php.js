import { spawn, execSync } from 'child_process';
import fs from 'fs';
import { fileURLToPath } from 'url';

// Router blocks config/, backups/, logs/, scripts/ (php -S ignores .htaccess)
const routerFile = fileURLToPath(new URL('../../scripts/php-router.php', import.meta.url));
const backendDir = fileURLToPath(new URL('..', import.meta.url));

function findPhpBinary() {
  // Check if php is accessible in PATH
  try {
    execSync('php -v', { stdio: 'ignore' });
    return 'php';
  } catch {
    // Check known common locations
    const knownPaths = [
      'C:\\xampp\\php\\php.exe',
      'D:\\xampp\\php\\php.exe',
      'C:\\laragon\\bin\\php\\current\\php.exe'
    ];

    for (const p of knownPaths) {
      if (fs.existsSync(p)) {
        return p;
      }
    }
  }
  return null;
}

const phpBinary = findPhpBinary();

if (!phpBinary) {
  console.error('\x1b[31m[PHP Error] PHP tidak ditemukan di sistem atau XAMPP. Pastikan PHP atau XAMPP sudah terpasang.\x1b[0m');
  process.exit(1);
}

console.log(`\x1b[32m[PHP Server] Menjalankan server PHP di http://127.0.0.1:8000 menggunakan: ${phpBinary}\x1b[0m`);

const phpProcess = spawn(phpBinary, ['-S', '127.0.0.1:8000', routerFile], {
  cwd: backendDir,
  stdio: 'inherit',
  shell: false
});

phpProcess.on('error', (err) => {
  console.error('\x1b[31m[PHP Server Error]\x1b[0m', err);
});

phpProcess.on('close', (code) => {
  console.log(`[PHP Server] Server berhenti dengan kode ${code}`);
});

process.on('SIGINT', () => {
  phpProcess.kill('SIGINT');
  process.exit();
});

process.on('SIGTERM', () => {
  phpProcess.kill('SIGTERM');
  process.exit();
});
