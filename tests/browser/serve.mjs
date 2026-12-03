import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';

const php = process.env.SILVERRUN_PHP ?? 'php';
const database = process.env.SILVERRUN_BROWSER_DATABASE;
if (!/^silverrun_test_e2e_[0-9a-f]{10}$/.test(database ?? '')) throw new Error('Database QA browser belum diatur.');
const env = {
    ...process.env,
    APP_ENV: 'testing', APP_DEBUG: 'false', APP_URL: 'http://127.0.0.1:8181',
    DB_CONNECTION: 'mariadb', DB_DATABASE: database, DB_URL: '', DB_USERNAME: 'root', DB_PASSWORD: '',
    SESSION_DRIVER: 'database', SESSION_COOKIE: 'silverrun_browser_test', BCRYPT_ROUNDS: '4',
    BROADCAST_CONNECTION: 'reverb', REVERB_APP_ID: database, REVERB_APP_KEY: randomBytes(12).toString('hex'),
    REVERB_APP_SECRET: randomBytes(24).toString('hex'), REVERB_HOST: '127.0.0.1', REVERB_PORT: '8090', REVERB_SCHEME: 'http',
    REVERB_ALLOWED_ORIGINS: '127.0.0.1', REVERB_BROWSER_HOST: '127.0.0.1',
};
function setup(args) {
    const result = spawnSync(php, args, { env, stdio: 'inherit' });
    if (result.status !== 0) process.exit(result.status ?? 1);
}
setup(['tests/browser/fixture.php', 'create']);
setup(['artisan', 'migrate', '--force', '--no-interaction']);
setup(['tests/browser/fixture.php', 'seed']);
const websocket = spawn(php, ['artisan', 'reverb:start', '--host=127.0.0.1', '--port=8090'], { env, stdio: 'inherit' });
const http = spawn(php, ['-d', 'display_errors=0', '-S', '127.0.0.1:8181', '-t', 'public', 'tests/browser/router.php'], { env, stdio: 'inherit' });
let closed = false;
function close() {
    if (closed) return;
    closed = true;
    websocket.kill();
    http.kill();
    spawnSync(php, ['tests/browser/fixture.php', 'drop'], { env, stdio: 'ignore' });
}
process.on('SIGINT', () => { close(); process.exit(0); });
process.on('SIGTERM', () => { close(); process.exit(0); });
http.on('exit', code => { close(); process.exit(code ?? 1); });
websocket.on('exit', code => { close(); process.exit(code ?? 1); });
