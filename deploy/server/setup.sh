#!/usr/bin/env bash
# Prepares an Amazon Linux 2023 server for AMANA: nginx, PHP, MariaDB, HTTPS, the queue worker, the scheduler and
# backups. Started by "node deploy/deploy.mjs setup". Run it again after a change in deploy/server or in config.env;
# the .env file, the database and the uploaded files stay as they are.
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
PHP=php8.4
MARIADB=mariadb114

say() { printf '\n==> %s\n' "$*"; }
warn() { printf 'NOTE: %s\n' "$*" >&2; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || die "Run it with sudo."
[[ -f $HERE/amana.conf ]] || die "Start it from your computer: node deploy/deploy.mjs setup"
# shellcheck source=/dev/null
source /etc/os-release
[[ $ID == amzn && $VERSION_ID == 2023* ]] || die "This needs Amazon Linux 2023, and the server runs $PRETTY_NAME."
# shellcheck source=/dev/null
source "$HERE/amana.conf" # SITE_DOMAIN, API_DOMAIN, SITE_ALIASES, SESSION_DOMAIN, LETSENCRYPT_EMAIL, INSTALL_DATABASE, APP_DIR, BACKUP_DIR, BACKUP_S3

SHARED=$APP_DIR/shared

random() { od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'; }

# Copies a file of deploy/server with the values of this server in it.
render() {
    sed -e "s|{{SITE_DOMAIN}}|$SITE_DOMAIN|g" -e "s|{{API_DOMAIN}}|$API_DOMAIN|g" \
        -e "s|{{SITE_ALIASES}}|$SITE_ALIASES|g" -e "s|{{SESSION_DOMAIN}}|$SESSION_DOMAIN|g" \
        -e "s|{{APP_DIR}}|$APP_DIR|g" "$HERE/$1"
}

say "Installing packages"
packages=(nginx "$PHP"-{fpm,cli,opcache,mysqlnd,mbstring,xml,gd,bcmath,intl,zip,sodium,process} certbot tar gzip)
if [[ $INSTALL_DATABASE == yes ]]; then packages+=("$MARIADB-server"); fi
dnf install -y "${packages[@]}" ||
    die "A package is missing. Update the server first: sudo dnf upgrade -y --releasever=latest && sudo reboot"
# After PHP, or dnf could choose another PHP version for it.
dnf install -y composer

# Composer and MariaDB need more than a 1 GB server has.
if [[ $(awk '/MemTotal/ {print $2}' /proc/meminfo) -lt 1900000 && -z $(swapon --show --noheadings) ]]; then
    say "Adding 2 GB of swap"
    if [[ ! -e /swapfile ]]; then
        dd if=/dev/zero of=/swapfile bs=1M count=2048 status=none
        chmod 600 /swapfile
        mkswap /swapfile >/dev/null
    fi
    swapon /swapfile
    grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >>/etc/fstab
fi

say "Creating the amana user and folders"
id amana &>/dev/null || useradd --system --create-home --home-dir /var/lib/amana --shell /sbin/nologin amana
install -d -m 755 "$APP_DIR" "$APP_DIR/releases" "$SHARED" /var/www/letsencrypt
install -d -m 755 -o amana -g amana "$SHARED"/storage{,/app,/app/public,/framework}
# Certificates, check photos, sessions and logs: not for nginx or any other user.
install -d -m 700 -o amana -g amana "$SHARED"/storage/{app/private,logs,framework/cache,framework/cache/data,framework/sessions,framework/views}
install -d -m 700 "$BACKUP_DIR"

if [[ $INSTALL_DATABASE == yes ]]; then
    say "Starting MariaDB"
    cat >/etc/my.cnf.d/zz-amana.cnf <<'CNF'
[mysqld]
# Only programs on this server can reach the database.
bind-address = 127.0.0.1
CNF
    systemctl enable mariadb
    systemctl restart mariadb
fi

if [[ ! -s $SHARED/.env ]]; then
    say "Writing $SHARED/.env"
    password=$(random 24)
    if [[ $INSTALL_DATABASE == yes ]]; then
        mariadb <<SQL
CREATE DATABASE IF NOT EXISTS amana CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE OR REPLACE USER 'amana'@'localhost' IDENTIFIED BY '$password';
GRANT ALL PRIVILEGES ON amana.* TO 'amana'@'localhost';
SQL
    fi
    key=$(php -r 'echo "base64:".base64_encode(random_bytes(32));')
    install -m 640 -o root -g amana /dev/null "$SHARED/.env"
    render env.production | sed -e "s|{{APP_KEY}}|$key|" -e "s|{{DB_PASSWORD}}|$password|" >"$SHARED/.env"
    if [[ $INSTALL_DATABASE != yes ]]; then
        sed -i -e 's|^DB_CONNECTION=.*|DB_CONNECTION=mysql|' -e 's|^\(DB_HOST\|DB_SOCKET\|DB_PASSWORD\)=.*|\1=|' "$SHARED/.env"
    fi
fi

say "Configuring PHP"
install -m 644 "$HERE/php/99-amana.ini" /etc/php.d/99-amana.ini
render php/amana-pool.conf >/etc/php-fpm.d/amana.conf
echo '; Not used: the site runs in the pool of amana.conf.' >/etc/php-fpm.d/www.conf
# A reload waits for the requests that are running.
sed -i 's|^;*\s*process_control_timeout\s*=.*|process_control_timeout = 30s|' /etc/php-fpm.conf
php-fpm -t
systemctl enable php-fpm
systemctl restart php-fpm

say "Installing the amana command, the queue worker, the scheduler and the backups"
install -m 755 "$HERE/amana" /usr/local/bin/amana
install -m 644 "$HERE/amana.conf" /etc/amana.conf
for unit in "$HERE"/systemd/*; do
    render "systemd/$(basename "$unit")" >"/etc/systemd/system/$(basename "$unit")"
done
systemctl daemon-reload
systemctl enable --now amana-schedule.timer amana-backup.timer
systemctl enable amana-queue

say "Configuring nginx"
render nginx/site-headers.inc >/etc/nginx/amana-site-headers.inc
render nginx/http.conf >/etc/nginx/conf.d/amana-http.conf
systemctl enable nginx

install_https() {
    if [[ -n $SITE_ALIASES ]]; then
        render nginx/https.conf >/etc/nginx/conf.d/amana-https.conf
    else
        render nginx/https.conf | sed '/^#ALIASES/,$d' >/etc/nginx/conf.d/amana-https.conf
    fi
}

certificate=/etc/letsencrypt/live/amana/fullchain.pem
if [[ -e $certificate ]]; then install_https; fi
nginx -t
systemctl restart nginx

say "Requesting the HTTPS certificate"
# Asking before the DNS records are right fails, and Let's Encrypt only allows a few failures per hour.
address=$(curl -fsS -4 -m 10 https://checkip.amazonaws.com || true)
domains=()
ready=yes
read -ra names <<<"$SITE_DOMAIN $API_DOMAIN $SITE_ALIASES"
for name in "${names[@]}"; do
    domains+=(-d "$name")
    if ! getent ahostsv4 "$name" | awk '{print $1}' | grep -qxF "$address"; then
        warn "$name does not point to this server yet. Make an A record: $name -> $address"
        ready=no
    fi
done

if [[ $ready == yes ]]; then
    # Does nothing when the certificate already covers these names and is not about to expire.
    certbot certonly --webroot -w /var/www/letsencrypt --cert-name amana "${domains[@]}" \
        --email "$LETSENCRYPT_EMAIL" --agree-tos --no-eff-email --non-interactive --keep-until-expiring --renew-with-new-domains \
        --deploy-hook 'systemctl reload nginx'
    systemctl enable --now certbot-renew.timer
    install_https
    nginx -t
    systemctl reload nginx
fi

say "The server is ready"
if [[ $ready == no ]]; then warn "There is no new certificate: correct the DNS records above and run the setup again."; fi
if grep -q '^MAIL_MAILER=log' "$SHARED/.env"; then warn "No email is sent until you fill in MAIL_* in $SHARED/.env."; fi
if [[ $INSTALL_DATABASE != yes ]]; then warn "Fill in DB_* in $SHARED/.env before the first release."; fi
echo "Settings: sudo nano $SHARED/.env   (then: sudo amana reload)"
echo "Next, on your computer: node deploy/deploy.mjs"
