import { spawnSync } from 'node:child_process';

export default function cleanup() {
    const result = spawnSync(process.env.SILVERRUN_PHP ?? 'php', ['tests/browser/fixture.php', 'drop'], {
        env: {
            ...process.env, APP_ENV: 'testing', DB_CONNECTION: 'mariadb', DB_DATABASE: process.env.SILVERRUN_BROWSER_DATABASE,
            DB_URL: '', DB_USERNAME: 'root', DB_PASSWORD: '',
        },
        stdio: 'ignore',
    });
    if (result.status !== 0) throw new Error('Basis data sementara pengujian browser gagal dibersihkan.');
}
