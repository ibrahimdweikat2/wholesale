// Installs AMANA on an Amazon Linux 2023 server. Two ways:
//   on the server itself, from a git clone: bash deploy/here.sh [command], which starts this file
//   from your own computer (Windows, macOS or Linux), uploading over SSH: node deploy/deploy.mjs [command]
//
//   node deploy/deploy.mjs setup      prepare the server (once, and after a change in deploy/server or config.env)
//   node deploy/deploy.mjs            build the React app, install both apps and switch to them
//   node deploy/deploy.mjs rollback   go back to the previous release
//   node deploy/deploy.mjs pack       only build the package, to look at what it holds (nothing is installed)
//
// The steps on the server are in deploy/server: setup.sh and the "amana" command.
import { execFileSync, spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '..');
const build = join(here, '.build');

const say = (text) => console.log(`\n==> ${text}`);
const fail = (text) => {
    console.error(`\nERROR: ${text}`);
    process.exit(1);
};

/** Runs a program with its output on the screen, and stops when it fails. */
function run(program, args, options = {}) {
    const { error, status } = spawnSync(program, args, { stdio: 'inherit', ...options });
    if (error) fail(`${program} did not start: ${error.message}`);
    if (status !== 0) fail(`${program} failed (exit code ${status}).`);
}

/** deploy/config.env, checked: these values end up in shell scripts and nginx files on the server. */
function readConfig() {
    const file = join(here, 'config.env');
    if (!existsSync(file)) fail('Copy deploy/config.example.env to deploy/config.env and fill it in.');

    const config = {};
    for (const line of readFileSync(file, 'utf8').split(/\r?\n/)) {
        const match = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$/);
        if (match) config[match[1]] = match[2].replace(/^(["'])(.*)\1$/, '$2');
    }

    const local = process.env.AMANA_HERE === '1'; // Set by here.sh: this is the server.

    const domain = /^(?=.{4,253}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/;
    const rules = {
        ...(local ? {} : { SSH_HOST: /^[A-Za-z0-9][A-Za-z0-9.:-]*$/, SSH_USER: /^[a-z_][a-z0-9_-]*$/, SSH_KEY: /./ }),
        SITE_DOMAIN: domain,
        API_DOMAIN: domain,
        LETSENCRYPT_EMAIL: /^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/,
        INSTALL_DATABASE: /^(yes|no)$/,
    };
    for (const [key, rule] of Object.entries(rules)) {
        if (!rule.test(config[key] ?? '')) fail(`${key} in deploy/config.env is empty or not valid.`);
    }
    config.aliases = (config.SITE_ALIASES ?? '').split(/[\s,]+/).filter(Boolean);
    const wrong = config.aliases.find((name) => !domain.test(name));
    if (wrong) fail(`SITE_ALIASES in deploy/config.env: "${wrong}" is not a domain.`);
    if (!/^(s3:\/\/[a-z0-9][a-z0-9.-]+(\/[A-Za-z0-9._\/-]*)?)?$/.test(config.BACKUP_S3 ?? '')) fail('BACKUP_S3 in deploy/config.env is not valid.');
    if (config.SITE_DOMAIN === config.API_DOMAIN) fail('SITE_DOMAIN and API_DOMAIN must be two different names.');

    config.local = local;
    if (!local) {
        config.SSH_KEY = config.SSH_KEY.replace(/^~(?=[\\/])/, homedir());
        if (!existsSync(config.SSH_KEY)) fail(`There is no key file at ${config.SSH_KEY} (SSH_KEY in deploy/config.env).`);
    }

    // The session cookie is shared by the part of the name that both have: example.com + api.example.com → .example.com
    const a = config.SITE_DOMAIN.split('.').reverse();
    const b = config.API_DOMAIN.split('.').reverse();
    let same = 0;
    while (same < a.length && a[same] === b[same]) same++;
    if (same < 2) fail('SITE_DOMAIN and API_DOMAIN must share a parent domain, or nobody can stay signed in.');
    config.SESSION_DOMAIN = `.${a.slice(0, same).reverse().join('.')}`;

    return config;
}

const sshOptions = (config) => ['-i', config.SSH_KEY, '-o', 'StrictHostKeyChecking=accept-new', '-o', 'ServerAliveInterval=30'];
/** Runs a command on the server, in the folder that holds the uploaded files. */
const onServer = (config, command) =>
    config.local
        ? run('bash', ['-c', command], { cwd: build })
        : run('ssh', [...sshOptions(config), `${config.SSH_USER}@${config.SSH_HOST}`, command]);
// Relative names only: some versions of scp and tar take the "C:" of a Windows path for a server name.
function upload(config, name) {
    if (config.local) return; // It is already here.
    run('scp', [...sshOptions(config), name, `${config.SSH_USER}@${config.SSH_HOST}:${name}`], { cwd: build });
}

function emptyBuild() {
    rmSync(build, { recursive: true, force: true });
    mkdirSync(build, { recursive: true });
}

function setup(config) {
    emptyBuild();
    const folder = join(build, 'amana-setup');
    cpSync(join(here, 'server'), folder, { recursive: true });

    const values = {
        SITE_DOMAIN: config.SITE_DOMAIN,
        API_DOMAIN: config.API_DOMAIN,
        SITE_ALIASES: config.aliases.join(' '),
        SESSION_DOMAIN: config.SESSION_DOMAIN,
        LETSENCRYPT_EMAIL: config.LETSENCRYPT_EMAIL,
        INSTALL_DATABASE: config.INSTALL_DATABASE,
        APP_DIR: '/var/www/amana',
        BACKUP_DIR: '/var/backups/amana',
        BACKUP_S3: (config.BACKUP_S3 ?? '').replace(/\/+$/, ''),
    };
    writeFileSync(join(folder, 'amana.conf'), Object.entries(values).map(([key, value]) => `${key}='${value}'\n`).join(''));

    run('tar', ['-czf', 'amana-setup.tgz', 'amana-setup'], { cwd: build });
    say('Preparing the server');
    upload(config, 'amana-setup.tgz');
    onServer(config, 'rm -rf amana-setup && tar -xzf amana-setup.tgz && sudo bash amana-setup/setup.sh');
}

/** Builds deploy/.build/amana-release.tgz: the Laravel code, the built React app and a note of what it is. */
function pack(config) {
    emptyBuild();
    const folder = join(build, 'release');

    say('Building the React app');
    if (config.local) {
        // After every git pull, the packages of the new version.
        run('npm ci --no-audit --no-fund', [], { cwd: join(root, 'frontend'), shell: true });
    } else if (!existsSync(join(root, 'frontend/node_modules'))) {
        fail('Run "npm install" in frontend/ first.');
    }
    run('npm run build -- --outDir ../deploy/.build/release/frontend --emptyOutDir', [], {
        cwd: join(root, 'frontend'),
        shell: true,
        env: { ...process.env, VITE_API_URL: `https://${config.API_DOMAIN}`, VITE_APP_NAME: 'AMANA' },
    });

    say('Collecting the Laravel code');
    const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 });
    // The files of the working folder that git does not ignore. So never .env, the local database, vendor or uploads.
    const files = git('ls-files', '-z', '--cached', '--others', '--exclude-standard', '--', 'backend')
        .split('\0')
        .filter((file) => file && !/^backend\/(tests\/|storage\/|phpunit\.xml|phpstan\.neon|pint\.json|\.env)/.test(file))
        .filter((file) => existsSync(join(root, file)));
    const secret = files.find((file) => /(^|\/)\.env|\.(sqlite\d?|sql|pem|key)$/i.test(file));
    if (secret) fail(`${secret} looks like a secret or a database and is not in .gitignore. Nothing was installed.`);
    for (const file of files) cpSync(join(root, file), join(folder, file));

    const changed = git('status', '--porcelain').trim() !== '';
    const commit = git('rev-parse', '--short', 'HEAD').trim() + (changed ? ' + uncommitted changes' : '');
    writeFileSync(join(folder, 'REVISION'), `${commit}\n${new Date().toISOString()}\n`);
    if (changed) console.log('NOTE: this version contains changes that are not committed in git.');

    run('tar', ['-czf', '../amana-release.tgz', 'backend', 'frontend', 'REVISION'], { cwd: folder });
    console.log(`${files.length} Laravel files, ${(statSync(join(build, 'amana-release.tgz')).size / 1024 / 1024).toFixed(1)} MB in all, commit ${commit}`);
}

const command = process.argv[2] ?? 'release';
const commands = {
    setup,
    pack,
    release(config) {
        pack(config);
        if (!config.local) say(`Uploading to ${config.SSH_HOST}`);
        upload(config, 'amana-release.tgz');
        onServer(config, 'sudo amana release "$PWD/amana-release.tgz"');
    },
    rollback(config) {
        emptyBuild();
        onServer(config, 'sudo amana rollback');
    },
};
if (!Object.hasOwn(commands, command)) fail(`Unknown command "${command}". Use setup, release, rollback or pack.`);
commands[command](readConfig());
