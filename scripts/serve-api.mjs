// Starts the Laravel API on http://localhost:8000 with OPcache on, for this process only.
//
// Without OPcache PHP compiles Laravel's files again on every request: about 240 ms per
// request on this machine, against about 25 ms with it. XAMPP ships OPcache but leaves it
// off in php.ini; this script turns it on without touching php.ini (other projects keep
// their settings). Timestamps are checked on every request, so code changes show at once.
import { execFileSync, spawn } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const php = process.env.PHP_BINARY || 'php';
const host = 'localhost'; // never 127.0.0.1: the React app shares the session cookie by host name
const port = process.env.API_PORT || '8000';

const modules = execFileSync(php, ['-m'], { encoding: 'utf8' });
const opcache = [
    ...(modules.includes('Zend OPcache') ? [] : ['-d', 'zend_extension=opcache']),
    '-d', 'opcache.enable=1',
    '-d', 'opcache.enable_cli=1',
    '-d', 'opcache.memory_consumption=256',
    '-d', 'opcache.max_accelerated_files=20000',
    '-d', 'opcache.validate_timestamps=1',
    '-d', 'opcache.revalidate_freq=0',
];

const server = join(root, 'backend/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
console.log(`Laravel API on http://${host}:${port} (OPcache on)`);

const child = spawn(php, [...opcache, '-S', `${host}:${port}`, server], { cwd: join(root, 'backend/public'), stdio: 'inherit' });
child.on('exit', (code) => process.exit(code ?? 0));
for (const signal of ['SIGINT', 'SIGTERM']) {
    process.on(signal, () => child.kill(signal));
}
