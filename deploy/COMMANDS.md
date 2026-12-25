# AMANA: every command and what it is for

The explanations behind these commands are in [README.md](README.md). Replace what is written in CAPITALS or as `you@example.com`.

| | |
|---|---|
| Site | https://amana.13.48.132.165.sslip.io |
| Sign in | https://amana.13.48.132.165.sslip.io/login |
| API | https://api.amana.13.48.132.165.sslip.io |
| The code on the server | `/var/www/wholesale` (the git clone) |
| The installed site | `/var/www/amana` (only the script writes here) |
| Settings and passwords | `/var/www/amana/shared/.env` |
| Backups | `/var/backups/amana` |

**Contents:** [Publish a change](#1-publish-a-change) · [Accounts](#2-accounts) · [Settings, email, Stripe](#3-settings-email-and-stripe) ·
[Is everything running?](#4-is-everything-running) · [Errors](#5-find-an-error) · [Emails](#6-emails-that-were-not-sent) ·
[Backup](#7-backup-and-restore) · [Database](#8-database-and-catalog) · [HTTPS and nginx](#9-https-and-nginx) · [Disk and memory](#10-disk-and-memory) ·
[On your computer](#11-on-your-own-computer) · [New server](#12-a-new-server-once) · [Never run these](#13-never-run-these)

Sections 2 to 10 are for the server, in the EC2 window, as `ec2-user`.

## 1. Publish a change

**On your computer**, in `E:\wholepay`:

```bash
# See which files changed
git status

# Choose all of them for the next commit (look at the list above first)
git add -A

# Save them as one version, with a note of what you did
git commit -m "WHAT YOU CHANGED"

# Send it to GitHub
git push
```

**On the server:**

```bash
# Go to the code and get the new version from GitHub
cd /var/www/wholesale
git pull

# Build it and switch the site to it (a few minutes, the site stays online)
bash deploy/here.sh
```

Other commands for versions:

```bash
# Go back to the version before. The database stays as it is
bash deploy/here.sh rollback

# Only after a change in deploy/server or deploy/config.env: update the settings of the server
bash deploy/here.sh setup

# Which version is live now, and when it was built
cat /var/www/amana/current/REVISION

# The last 5 versions in the code on the server
git log --oneline -5
```

When `git pull` says *"Your local changes would be overwritten"*, a file was edited on the server itself:

```bash
# See which file
git status --short

# Throw away the edit on the server and take the file of GitHub (example: setup.sh)
git restore deploy/server/setup.sh
git pull
```

## 2. Accounts

```bash
# Who can sign in as admin, and which invitations are still open
sudo mysql --defaults-file=/etc/amana-mysql.cnf amana -e "SELECT name, email, role, admin_scope FROM users WHERE role IN ('admin','super_admin'); SELECT email AS invited_not_opened, role, admin_scope, expires_at FROM team_invitations WHERE company_id IS NULL AND accepted_at IS NULL;"
```

The three commands below print a link. Open it within 7 days and choose a password. Whoever has the link gets the account, so keep it private.

```bash
# Super admin: everything, also Appearance
sudo amana artisan admin:invite you@example.com "YOUR NAME"

# Admin: everything except Appearance and super admins
sudo amana artisan tinker --execute='echo frontend_url("/invitations/".App\Models\TeamInvitation::issue(["email" => "you@example.com", "name" => "THEIR NAME", "role" => App\Enums\Role::Admin]));'

# Admin who only packs orders
sudo amana artisan tinker --execute='echo frontend_url("/invitations/".App\Models\TeamInvitation::issue(["email" => "you@example.com", "name" => "THEIR NAME", "role" => App\Enums\Role::Admin, "admin_scope" => App\Enums\AdminScope::Packing]));'
```

Once email works, invite people in **Admin → Settings** instead.

```bash
# Forgot the password, and email does not work yet: prints a link to choose a new one (valid for 60 minutes)
sudo amana artisan tinker --execute='$u = App\Models\User::where("email", "you@example.com")->firstOrFail(); echo frontend_url("/reset-password/".Password::createToken($u)."?email=".urlencode($u->email));'

# "Too many wrong passwords": opens the account again without waiting 15 minutes
sudo amana artisan account:unlock you@example.com
```

## 3. Settings, email and Stripe

```bash
# Open the settings: MAIL_* for email, STRIPE_* for cards. Ctrl+O and Enter saves, Ctrl+X leaves
sudo nano /var/www/amana/shared/.env

# Apply them. Needed after every change in that file
sudo amana reload

# Send a test email. It prints the error when the settings are wrong
sudo amana artisan tinker --execute='Mail::raw("Email from the server works.", fn ($m) => $m->to("you@example.com")->subject("AMANA test"));'

# Show the encryption key, to keep a copy outside the server. Show it to nobody
sudo grep '^APP_KEY=' /var/www/amana/shared/.env
```

While `MAIL_MAILER=log` is in the file, the test email goes nowhere. The values for Gmail and Stripe are in [README.md, step 7](README.md#7-email-and-stripe).

## 4. Is everything running?

```bash
# The API and its database: must print 200
curl -s -o /dev/null -w "%{http_code}\n" https://api.amana.13.48.132.165.sslip.io/api/session

# The services: must print "active" four times (use mariadb in place of mysqld on a server with MariaDB)
systemctl is-active nginx php-fpm mysqld amana-queue

# The planned work (scheduler, certificate) and when it runs next
systemctl list-timers --no-pager

# What the scheduler does, and when
sudo amana artisan schedule:list

# Restart the worker that sends the emails
sudo systemctl restart amana-queue

# Are the settings safe for a live store? Says what to correct. Also runs at the end of every "bash deploy/here.sh"
sudo amana artisan security:check

# Who tried things they should not: wrong passwords, the back office, orders of other stores (--days=30 for a month)
sudo amana artisan security:report

# Close the shop for a moment (the API answers 503), and open it again
sudo amana artisan down
sudo amana artisan up
```

Run `sudo amana artisan up` before `bash deploy/here.sh`: a new version that answers 503 is taken back.

## 5. Find an error

```bash
# The newest errors of the site. "No such file" means that there were none yet
sudo sh -c 'tail -n 100 "$(ls -t /var/www/amana/shared/storage/logs/laravel-*.log | head -n 1)"'

# Follow them live while you try something in the browser. Ctrl+C stops
sudo sh -c 'tail -f "$(ls -t /var/www/amana/shared/storage/logs/laravel-*.log | head -n 1)"'

# Errors of PHP itself
sudo tail -n 50 /var/www/amana/shared/storage/logs/php-error.log

# Errors of nginx (502, 504, uploads that are too large)
sudo tail -n 50 /var/log/nginx/error.log

# What the email worker and the scheduler did
sudo journalctl -u amana-queue -n 50 --no-pager
sudo journalctl -u amana-schedule -n 50 --no-pager
```

## 6. Emails that were not sent

```bash
# List them, with the reason
sudo amana artisan queue:failed

# Send all of them again, after you corrected the settings
sudo amana artisan queue:retry all

# Delete the list. These emails are then never sent
sudo amana artisan queue:flush
```

## 7. Backup and restore

Backups are made by hand: the super admin on Admin → Backups, or here. The 5 newest are kept. Before an update the database is backed up by itself.

```bash
# Once: choose the password that locks the APP_KEY in the backups. Keep it in a password manager
sudo amana backup-password

# Make one now (database and uploaded files)
sudo amana backup

# What the last one did, when it failed
sudo journalctl -u amana-backup -n 50 --no-pager

# List the backups
sudo ls -lh /var/backups/amana
```

Restore. This **replaces** the data of now: what happened after the backup is gone from the site, also orders. A card payment stays in
Stripe, so compare the last days there.

```bash
# Shows the backups, asks which one, and asks you to write RESTORE
sudo amana restore
```

It checks the files first, saves the data of now, closes the store for about a minute and installs the updates that the backup does not have
yet. It ends with `DONE` and the command that undoes it. When it stops halfway the store stays closed, and it says what to run.

Is only the new version bad, and the data right? Then you need no backup: `bash deploy/here.sh rollback`.

## 8. Database and catalog

```bash
# Open the database. "exit" leaves. Changes here are final, so make a backup first
sudo mysql --defaults-file=/etc/amana-mysql.cnf amana

# Which database updates were installed (a new version installs them by itself)
sudo amana artisan migrate:status
```

Add the starter catalog: 7 categories, 11 brands and one product of each category. It only adds what is missing.

```bash
cd /var/www/wholesale
sudo amana backup

# The categories, brands and products
sudo mysql --defaults-file=/etc/amana-mysql.cnf amana < deploy/catalog/catalog.sql

# Their photos, and the right owner for them
sudo cp -rn deploy/catalog/images/. /var/www/amana/shared/storage/app/public/
sudo chown -R amana:amana /var/www/amana/shared/storage/app/public
```

## 9. HTTPS and nginx

```bash
# Which certificates there are and until when. They renew by themselves
sudo certbot certificates

# Try the renewal without changing anything
sudo certbot renew --cert-name amana --dry-run

# Check the nginx files, and load them only when they are right
sudo nginx -t && sudo systemctl reload nginx
```

nginx is shared with the other program on this server: use `reload`, not `restart`.

## 10. Disk and memory

```bash
# Free space on the disk. The setup needs at least 3 GB
df -h /

# The largest folders
sudo du -xh --max-depth=2 /var | sort -h | tail -n 15

# Make room safely: old system logs and downloaded packages
sudo journalctl --vacuum-size=200M
sudo dnf clean all

# Free memory and swap
free -h
```

After you made the volume larger in the AWS console (make a snapshot first):

```bash
# Look at the names of the disk and the partition
lsblk

# Give the new space to the partition, then to the file system
sudo growpart /dev/nvme0n1 1
sudo xfs_growfs -d /
```

## 11. On your own computer

In `E:\wholepay`:

```bash
# Once, after a fresh clone: install the packages
npm install
npm run setup

# Start everything: API, email worker and site on http://localhost:5173. Ctrl+C stops
npm run dev
```

In `backend`:

```bash
# Run the tests
php artisan test

# Correct the formatting of the PHP code
composer lint

# Update the local database after new migrations, without losing data
php artisan migrate

# ERASES the local database and fills it with the sample data again
php artisan migrate:fresh --seed
```

In `frontend`:

```bash
# Check that the site still builds, before you publish it
npm run build
```

The accounts for trying things locally are in the [project README](../README.md#demo-accounts). They do not exist on the server.

## 12. A new server (once)

```bash
# Git, and a folder of your own for the code
sudo dnf install -y git
sudo mkdir -p /var/www/wholesale
sudo chown ec2-user: /var/www/wholesale

# Get the code (a private repository needs a deploy key and the git@ address: README, step 2)
git clone https://github.com/ibrahimdweikat2/wholesale.git /var/www/wholesale
cd /var/www/wholesale

# Make the settings file and fill in the addresses and your email
cp deploy/config.example.env deploy/config.env
nano deploy/config.env

# Prepare the server: nginx, PHP, database, HTTPS, backups
bash deploy/here.sh setup

# Build and install the site
bash deploy/here.sh

# Make the owner's account (not when you put a backup back: the accounts are in it)
sudo amana artisan admin:invite you@example.com "YOUR NAME"
```

**Is the old server lost?** Put the backup back after the site is installed. You need both files that you downloaded from Admin → Backups, with
the same time in their names. On your computer, in PowerShell, with the key file (.pem) of the new server:

```powershell
scp -i $HOME\.ssh\amana.pem $HOME\Downloads\amana-database-TIME.sql.gz $HOME\Downloads\amana-files-TIME.tar.gz ec2-user@ADDRESS:
```

On the server:

```bash
sudo mv ~/amana-*.gz /var/backups/amana/

# It asks for the backup password, because the new server has another APP_KEY
sudo amana restore

# The new server does not know the password yet
sudo amana backup-password
```

Email and Stripe are not in a backup: fill them in again in `/var/www/amana/shared/.env`, then `sudo amana reload`.

## 13. Never run these

| Command | Why |
|---|---|
| `sudo git pull`, `sudo bash deploy/here.sh` | The files then belong to root and the next version stops. Both work without `sudo` |
| `sudo rm -rf /var/www/amana` | Deletes the photos, the resale certificates and the settings. The old versions there are removed by themselves |
| `sudo amana artisan key:generate` | With another key, the EINs of the stores cannot be read again |
| `sudo amana artisan migrate:fresh`, `db:wipe` | Made to delete all data. The site refuses them on the server. To begin with an empty site on purpose: [START-OVER.md](START-OVER.md) |
| `sudo dnf upgrade` without a snapshot | Also updates nginx, PHP and the database of the other program |
