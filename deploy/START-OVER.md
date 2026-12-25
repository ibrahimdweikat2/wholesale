# Start over with an empty site

Publishes the newest version, deletes **all data** on the server and makes a new super admin. Every other command is in
[COMMANDS.md](COMMANDS.md).

| Deleted for good | Stays |
|---|---|
| The whole database: accounts, stores, orders, payments, products, settings, tax rates | `/var/www/amana/shared/.env`: email, Stripe, `APP_KEY` |
| Uploaded photos, resale certificates and check photos | The installed site and the version before it |
| The logs of the site | HTTPS certificate, nginx and PHP settings |
| Every backup in `/var/backups/amana` | The other program on the server and its database |
| | The backup password (`/etc/amana-backup.pass`) |

Copies on S3, EBS snapshots and payments in the Stripe dashboard are not touched either.

## 1. Send the code to GitHub

On your computer, in `E:\wholepay`:

```bash
git status
git add -A
git commit -m "WHAT YOU CHANGED"
git push

# Remember this number, for step 2
git log --oneline -1
```

Steps 2 to 5 are for the server, in the EC2 window, as `ec2-user`. Write `sudo` only where it is written here.

## 2. Publish the new version

```bash
cd /var/www/wholesale
git pull

# Must print the same number as on your computer
git log --oneline -1

# Update nginx: it has new security headers and a limit for requests since 24 December 2026
bash deploy/here.sh setup

# Build it and switch the site to it
bash deploy/here.sh
```

It must end with `Release ... is live`. If it does not, stop here and correct that first. Nothing is deleted yet.

## 3. Look at what will be deleted

```bash
# How much there is
sudo mysql --defaults-file=/etc/amana-mysql.cnf amana -e "SELECT (SELECT COUNT(*) FROM companies) AS stores, (SELECT COUNT(*) FROM orders) AS orders, (SELECT COUNT(*) FROM payments) AS payments, (SELECT COUNT(*) FROM products) AS products;"

# The backups
sudo ls -lh /var/backups/amana

# When this is not empty, there are also copies on S3. Delete those in the AWS console
grep BACKUP_S3 /etc/amana.conf
```

Are there real orders or payments? Then make a backup (`sudo amana backup`) and download it from Admin → Backups before you go on.

## 4. Delete everything

**This cannot be undone.** Paste the whole block at once:

```bash
sudo bash -euo pipefail <<'EOF'
S=/var/www/amana/shared/storage
B=/var/backups/amana
[[ -d $S/app/public && -d $B ]]
cd /

# Close the shop and stop what writes to the database
amana artisan down </dev/null
systemctl stop amana-queue amana-schedule.timer amana-schedule.service amana-backup.path amana-backup.service

# The database
mysql --defaults-file=/etc/amana-mysql.cnf -e "DROP DATABASE IF EXISTS amana; CREATE DATABASE amana CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" </dev/null

# Uploaded files, cache, logs and backups
find "$S/app" -mindepth 2 -delete
find "$S/framework/cache/data" "$S/framework/sessions" -mindepth 1 -delete
find "$S/logs" -type f -exec truncate -s 0 {} +
find "$B" -mindepth 1 -delete

# Empty tables, and open again
amana artisan migrate --force </dev/null
systemctl start amana-queue amana-schedule.timer amana-backup.path
amana artisan up </dev/null
amana reload </dev/null
echo "DONE: everything is empty and the site is running"
EOF
```

It must end with `DONE`. Without that line it stopped at the first error, and the shop may still be closed. Correct the error and paste
the block again: it can run more than once. To only open the shop again:

```bash
sudo systemctl start amana-queue amana-schedule.timer amana-backup.path
sudo amana artisan up
```

## 5. Make the super admin

```bash
sudo amana artisan admin:invite you@example.com "YOUR NAME"
```

Open the link it prints within 7 days and choose a password. Whoever has the link becomes super admin, so keep it private.

Then look at the security settings. Every line must say `OK`:

```bash
sudo amana artisan security:check
```

## 6. Fill the site in Admin

1. **Settings:** store details, payment details and the **sales tax rates**. They were deleted too.
2. **Categories**, then **brands**, then **products**.
3. **The three category pictures of the home page.** They belong to a category, so they do not come by themselves. Make the categories
   `Perfume`, `Lip Gloss` and `Hair Beads`. Then run this on the server, before you add a picture to the home page yourself (it does
   nothing when there is one already):

   ```bash
   sudo amana artisan db:seed --class=HomePicturesSeeder --force
   ```

4. **A first backup**, when the catalog is ready: Admin → Backups. There is none left after step 4.
