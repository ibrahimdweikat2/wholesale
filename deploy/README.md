# Deploying AMANA to Amazon Linux 2023

One EC2 server runs everything, without Docker: nginx, PHP 8.4 (PHP-FPM), MariaDB 11.4, the queue worker, the scheduler,
HTTPS from Let's Encrypt and a nightly backup. You upload from your own computer over SSH, so no git remote is needed.

| File | What it is |
|---|---|
| `config.example.env` | Copy it to `config.env` (not committed): server address, key file, domains |
| `deploy.mjs` | Runs on your computer: prepares the server, builds and uploads, rolls back |
| `server/setup.sh` | Runs on the server: installs and configures everything. Safe to run again |
| `server/amana` | Becomes the `amana` command on the server: releases, rollback, backup, artisan |
| `server/env.production` | The first version of the server's `.env` |
| `server/nginx`, `server/php`, `server/systemd` | Configuration files |

## First time

### 1. Create the server (AWS console, EC2)

- Image **Amazon Linux 2023** (not Amazon Linux 2), type `t3.small` (2 GB) or larger, disk 20 GB or more.
- Create a key pair and keep the `.pem` file, for example as `~/.ssh/amana.pem`.
- Security group: port **22** from your own IP only, ports **80** and **443** from anywhere. Nothing else.
- Allocate an **Elastic IP** and associate it with the server. Without it the address changes when the server is stopped.

On Windows, ssh refuses a key that other users can read. In PowerShell:

```powershell
icacls $HOME\.ssh\amana.pem /inheritance:r /grant:r "$($env:USERNAME):(R)"
```

### 2. Point the domain to it

Make an `A` record to the Elastic IP for each name, for example `example.com`, `www.example.com` and `api.example.com`.
The store and the API need two names with the same parent domain, because they share the sign-in cookie.

### 3. Prepare the server

```bash
cp deploy/config.example.env deploy/config.env      # then fill it in
node deploy/deploy.mjs setup
```

If the DNS records are not ready yet, setup finishes without HTTPS and says which names are wrong. Run it again later.

### 4. Upload the site

```bash
npm test                      # recommended
node deploy/deploy.mjs
```

It builds the React app for your API domain, uploads it with the Laravel code, installs the PHP packages, updates the
database and switches over. It uploads the files of your working folder, **also changes that are not committed**. Never
uploaded: `.env`, the local database, uploaded files, `vendor`, tests.

### 5. Finish the settings

```bash
ssh -i ~/.ssh/amana.pem ec2-user@<elastic-ip>
sudo amana artisan admin:invite you@example.com "Your Name"    # prints the link for the first super admin
sudo nano /var/www/amana/shared/.env                           # MAIL_* and STRIPE_*
sudo amana reload                                              # applies the .env file
```

- **Email.** Until `MAIL_*` is filled in nothing is sent, so stores cannot verify their address. With Amazon SES: verify the
  domain, leave the sandbox, create SMTP credentials.
- **Stripe.** Follow the checklist in the [README](../README.md#card-payments). The webhook is `https://<api-domain>/stripe/webhook`.
- **APP_KEY.** Copy it from `.env` to a safe place outside the server. It encrypts the EINs; a backup cannot be read without it.
- **The shop.** The database starts empty. Enter the store details, payment details and the **sales tax rates** in
  Admin → Settings, then the categories, brands and products. To start from the sample catalog of the design instead
  (placeholder prices), run this once on the empty database: `sudo amana artisan db:seed --force`.

## Every new version

```bash
node deploy/deploy.mjs
```

Visitors keep the old version until the new one is ready. If an install step fails, nothing is switched. If the new version
does not answer after the switch, the old one comes back by itself. The database is backed up before each update.

| On your computer | |
|---|---|
| `node deploy/deploy.mjs rollback` | Go back to the previous version. Database changes are **not** undone |
| `node deploy/deploy.mjs setup` | After a change in `deploy/server` or `config.env` |
| `node deploy/deploy.mjs pack` | Only build `deploy/.build/amana-release.tgz`, to look inside |

| On the server | |
|---|---|
| `sudo amana artisan queue:failed` | Emails that could not be sent (`queue:retry all` sends them again) |
| `sudo amana reload` | Apply a change in `.env` |
| `sudo amana backup` | Back up now |
| `sudo journalctl -u amana-queue -n 50` | The queue worker |
| `systemctl list-timers 'amana-*' certbot-renew.timer` | Scheduler, backup and certificate renewal |

Logs: `/var/www/amana/shared/storage/logs` (Laravel, PHP) and `/var/log/nginx/error.log`.

## Backups

Every night at 07:30 UTC the database and the uploaded files (photos, certificates, checks) go to `/var/backups/amana`, kept for
14 days. These are on the same disk as the site. Set `BACKUP_S3` in `config.env`, or turn on EBS snapshots, so that losing the
server does not lose them too. To restore:

```bash
sudo systemctl stop amana-queue amana-schedule.timer
sudo sh -c 'gunzip -c /var/backups/amana/database-<time>.sql.gz | mariadb amana'
sudo tar -xzf /var/backups/amana/files-<time>.tar.gz -C /var/www/amana/shared/storage
sudo systemctl start amana-queue amana-schedule.timer
```

## Where things are on the server

```
/var/www/amana/
  current  -> releases/<time>      the live version (previous -> the one before)
  releases/<time>/{backend,frontend}    the last 5 versions
  shared/.env                      settings and secrets
  shared/storage/                  uploaded files and logs, shared by all versions
```

## Using RDS instead of MariaDB on the server

Set `INSTALL_DATABASE=no` before the first setup, create an RDS MySQL 8 database in the same VPC that only this server may reach,
and fill in `DB_*` in the server's `.env` before the first upload. RDS makes its own backups; `amana backup` then only covers the
uploaded files.

## When something goes wrong

| What you see | What to do |
|---|---|
| `A package is missing` in setup | `sudo dnf upgrade -y --releasever=latest && sudo reboot`, then setup again |
| `does not point to this server yet` | Correct the `A` record, wait for DNS, then setup again |
| Signed out at once, or error 419 | `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS` and `CORS_ALLOWED_ORIGINS` in `.env` must match the domains. Then `sudo amana reload` |
| `The new release does not answer` | The old version is live again. Read the newest file in `shared/storage/logs` |
| A new outside script or image is blocked | Add its address to the Content-Security-Policy in `server/nginx/site-headers.inc`, then setup again |
