# Deploying AMANA on an EC2 server (Amazon Linux 2023)

Without Docker, next to another program if there is one. You connect to the server, clone the project with git and run one script.
(To upload from your own computer instead, see [the end](#from-your-own-computer-instead).)

## Where the files go

| Folder on the server | What it is | Who changes it |
|---|---|---|
| `/var/www/wholesale` | **Your git clone.** The source code and `deploy/config.env` | You, with `git pull` |
| `/var/www/amana` | The installed site | **Only the script.** Never put files here yourself |
| `/var/www/amana/shared/.env` | Settings and secrets of the site (email, Stripe, database) | You, with `nano` |
| `/var/www/amana/shared/storage` | Uploaded photos, certificates, logs | The site |
| `/var/backups/amana` | Backups | The script |

nginx never serves the clone. It serves `/var/www/amana/current`, the version that the script built last.

## First time

Run everything as `ec2-user`, **without** `sudo` unless it is written here.

### 1. Check the server

```bash
cat /etc/os-release | head -3      # must say Amazon Linux 2023
sudo dnf install -y git
```

In the AWS console: the security group must allow ports **80** and **443** from anywhere, and the address of the server must be an
**Elastic IP**. A name of sslip.io contains the address, so when the address changes, the site has another name.

### 2. Let the server read the private repository

```bash
ssh-keygen -t ed25519 -N "" -f ~/.ssh/id_ed25519
cat ~/.ssh/id_ed25519.pub
```

Copy the line it prints to GitHub → the repository → **Settings → Deploy keys → Add deploy key**. Leave "Allow write access" off.
(When `ssh-keygen` says that the file exists already, answer `n` and use the key that is there.)

### 3. Clone into /var/www/wholesale

```bash
sudo mkdir -p /var/www/wholesale
sudo chown ec2-user: /var/www/wholesale
git clone https://github.com/ibrahimdweikat2/wholesale.git /var/www/wholesale
cd /var/www/wholesale
```

The first time, git asks whether to trust GitHub. Answer `yes` when the fingerprint is
`SHA256:+DiY3wvvV6TuJJhbpZisF/zLDA0zPMSvHdkr4UvCOqU`.

### 4. Fill in the settings

```bash
cp deploy/config.example.env deploy/config.env
nano deploy/config.env
```

Without a domain, use names of [sslip.io](https://sslip.io). They work at once, with nothing to register. When
`13.48.132.165.sslip.io` is already the address of another program, put a word in front of it:

```
SITE_DOMAIN=amana.13.48.132.165.sslip.io
API_DOMAIN=api.amana.13.48.132.165.sslip.io
LETSENCRYPT_EMAIL=<your email address>
```

Leave the rest as it is. In nano: Ctrl+O and Enter to save, Ctrl+X to leave.

### 5. Prepare the server, then install the site

```bash
bash deploy/here.sh setup      # once
bash deploy/here.sh            # builds and installs the site, a few minutes
```

### 6. Make the owner's account

```bash
sudo amana artisan admin:invite you@example.com "Your Name"
```

Open the link it prints and choose a password. Then enter the store details, the payment details and the **sales tax rates** in
Admin → Settings, and add the categories, brands and products: the database starts empty. To start from the sample catalog of the design
instead (placeholder prices), run this once, before adding anything: `sudo amana artisan db:seed --force`

### 7. Email and Stripe

```bash
sudo nano /var/www/amana/shared/.env
sudo amana reload                      # after every change in .env
```

- **Email.** Until this is filled in nothing is sent, so stores cannot verify their address. Without a domain, a Gmail account works for
  a start: turn on 2-step verification, make an *app password* in the Google account, and set

  ```
  MAIL_MAILER=smtp
  MAIL_HOST=smtp.gmail.com
  MAIL_PORT=587
  MAIL_USERNAME=<address>@gmail.com
  MAIL_PASSWORD=<the app password, without spaces>
  MAIL_FROM_ADDRESS=<address>@gmail.com
  ```

- **Stripe.** Follow the checklist in the [README](../README.md#card-payments). The webhook is `https://<API_DOMAIN>/stripe/webhook`.
- **APP_KEY.** It encrypts the EINs. Run `sudo amana backup-password` once and choose a password: from then on every full backup holds the key,
  locked with it. Keep the password in a password manager. Without it, a new server cannot read the EINs in a backup.

## Every new version

After `git push` on your computer, on the server:

```bash
cd /var/www/wholesale
git pull
bash deploy/here.sh
```

It builds the React app, installs the PHP packages, backs up and updates the database, and switches. Visitors keep the old version until
the new one is ready. If a step fails, nothing is switched. If the new version does not answer after the switch, the old one comes back
by itself.

| Command | |
|---|---|
| `bash deploy/here.sh rollback` | Go back to the previous version. Database changes are **not** undone |
| `bash deploy/here.sh setup` | After a change in `deploy/server` or `deploy/config.env` |
| `sudo amana reload` | Apply a change in `.env` |
| `sudo amana backup` | Back up now |
| `sudo amana backup-password` | Choose the password that locks the APP_KEY in the backups |
| `sudo amana restore` | Put a backup back |
| `sudo amana artisan queue:failed` | Emails that could not be sent (`queue:retry all` sends them again) |
| `sudo journalctl -u amana-queue -n 50` | What the queue worker did |
| `systemctl list-timers` | Scheduler and certificate renewal |

Logs: `sudo ls /var/www/amana/shared/storage/logs` (Laravel, PHP) and `/var/log/nginx/error.log`.

## Another program on the server

`setup` looks first. When something does not fit, it stops **before** changing anything and says why.

- **nginx:** gets extra files, `/etc/nginx/conf.d/zz-amana-*.conf`. The other site keeps its files, its certificate and its place as the
  default site. If nginx does not accept the new files, they are removed again.
- **PHP:** the version that is there is used when it is 8.3 or newer. AMANA has its own processes, user and limits.
- **Database:** a MariaDB or MySQL that is running gets one more database and user, both named `amana`. Its settings do not change.
- **Node:** `here.sh` keeps its own copy in `~/.amana-node`. The Node of the other program does not change.
- Services are reloaded, not restarted.

| Message | What to do |
|---|---|
| `Port 80 is used by "httpd"` (or `docker-proxy`, `node`…) | The other program has its own web server there. The two must share one nginx: that has to be arranged first |
| `Your other program uses PHP 8.2` | Amazon Linux cannot have two PHP versions. Update that program to 8.3 or newer, or use another server |
| `The database server does not let root in` | `sudo nano /root/.my.cnf`, with the three lines `[client]`, `user=root` and `password=<root password of the database>`. Then `sudo chmod 600 /root/.my.cnf` |
| `Not all files here are yours` | The clone was made with sudo. Run the `chown` command that it prints |

## When something goes wrong

| What you see | What to do |
|---|---|
| dnf does not know a package | `sudo dnf upgrade -y --releasever=latest`. This also updates the packages of your other program |
| `does not point to this server` | The names in `config.env` must contain the public address of this server |
| The browser cannot connect | Ports 80 and 443 in the security group |
| Signed out at once, or error 419 | The addresses in `.env` must be those of `config.env`, see below |
| `The new release does not answer` | The old version is live again. Read the newest file in `shared/storage/logs` |
| The React build stops with `Killed` | Too little memory: use a server with 2 GB or more |

## Later: your own domain

1. Make `A` records for the store and the API to the Elastic IP, for example `example.com` and `api.example.com`.
2. Change `SITE_DOMAIN` and `API_DOMAIN` in `deploy/config.env`, then `bash deploy/here.sh setup`.
3. `setup` does not change an existing `.env`. Change these lines there: `APP_URL`, `FRONTEND_URL`, `CORS_ALLOWED_ORIGINS`,
   `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN` (`.example.com`) and `MAIL_FROM_ADDRESS`. Then `sudo amana reload`.
4. `bash deploy/here.sh`, because the address of the API is built into the React app.

## Backups

**Nothing is backed up by itself**, except the database before each update. The super admin makes a backup with the button on Admin → Backups
(or you, with `sudo amana backup`): the database and the uploaded files go to `/var/backups/amana`. The 5 newest are kept, and the 5 newest of updates.
They are on the same disk as the site: download them, set `BACKUP_S3` in `config.env`, or turn on EBS snapshots, so that losing the server does not lose
them too.

A server from before 21 December 2026 needs `bash deploy/here.sh setup` once. It stops the nightly backup and makes the button work. To see what a
backup did: `sudo journalctl -u amana-backup -n 50`.

**To restore:** `sudo amana restore`. It empties the database before it puts the backup in: over the tables of a newer version, the updates that the
backup misses could not run. Lost the server? See [A new server](COMMANDS.md#12-a-new-server-once).

**The APP_KEY** is in `files-<time>.tar.gz` as `app-key.enc` (AES-256, PBKDF2 with 600,000 rounds). To open it by hand:

```bash
tar -xzf files-<time>.tar.gz app-key.enc
openssl enc -d -aes-256-cbc -md sha256 -pbkdf2 -iter 600000 -in app-key.enc
```

## From your own computer instead

Fill in `SSH_HOST`, `SSH_USER` and `SSH_KEY` in `deploy/config.env` on your computer, and use `node deploy/deploy.mjs` in place of
`bash deploy/here.sh`, with the same commands. It also uploads changes that are not committed. On Windows, ssh refuses a key that other
users can read:

```powershell
icacls $HOME\.ssh\amana.pem /inheritance:r /grant:r "$($env:USERNAME):(R)"
```

## The files in this folder

| File | What it is |
|---|---|
| `COMMANDS.md` | Every command and what it is for |
| `START-OVER.md` | Delete all data on the server and begin with an empty site |
| `config.example.env` | Copy it to `config.env` (not committed) |
| `here.sh` | The script you run on the server |
| `deploy.mjs` | Builds the package. Started by `here.sh`, or on your own computer |
| `server/setup.sh` | Prepares the server |
| `server/amana` | Becomes the `amana` command |
| `server/env.production` | The first version of `.env` |
| `server/nginx`, `server/php`, `server/systemd` | Configuration files |

To use RDS instead of a database on the server: set `INSTALL_DATABASE=no` before the first setup, and fill in `DB_*` in `.env` before the first
install. RDS makes its own backups; `amana backup` then only covers the uploaded files.
