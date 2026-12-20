// Runs an artisan command in backend/, for example: node scripts/artisan.mjs webpush:vapid
//
// On Windows, PHP does not find the openssl.cnf that comes with it, and without that file it cannot make the keys
// that encrypt notifications. This points PHP to it, for this process only.
import { execFileSync, spawn } from 'node:child_process';
import { existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const backend = join(dirname(fileURLToPath(import.meta.url)), '../backend');
const php = process.env.PHP_BINARY || 'php';
const env = { ...process.env };

if (process.platform === 'win32' && !env.OPENSSL_CONF) {
    const folder = dirname(execFileSync(php, ['-r', 'echo PHP_BINARY;'], { encoding: 'utf8' }));
    const config = join(folder, 'extras/ssl/openssl.cnf');
    if (existsSync(config)) env.OPENSSL_CONF = config;
}

const child = spawn(php, ['artisan', ...process.argv.slice(2)], { cwd: backend, env, stdio: 'inherit' });
child.on('exit', (code) => process.exit(code ?? 0));
for (const signal of ['SIGINT', 'SIGTERM']) {
    process.on(signal, () => child.kill(signal));
}
