#!/usr/bin/env bash
# Prepares an Amazon Linux 2023 server for AMANA: nginx, PHP, MariaDB, HTTPS, the queue worker, the live updates, the
# scheduler and backups. Started by "bash deploy/here.sh setup" or "node deploy/deploy.mjs setup". Run it again after a change in
# deploy/server or in config.env; the .env file only gets settings that it does not have yet, and the database and the
# uploaded files stay as they are.
#
# The server may already run another program. So this looks first, uses the nginx, PHP and database that are there,
# only adds files of its own (their names start with amana or zz-amana), and reloads services instead of restarting them.
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

say() { printf '\n==> %s\n' "$*"; }
warn() { printf 'NOTE: %s\n' "$*" >&2; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || die "Run it with sudo."
[[ -f $HERE/amana.conf ]] || die "Do not start this file itself. Use: bash deploy/here.sh setup"
# shellcheck source=/dev/null
source /etc/os-release
[[ $ID == amzn && $VERSION_ID == 2023* ]] || die "This needs Amazon Linux 2023, and the server runs $PRETTY_NAME."
# shellcheck source=/dev/null
source "$HERE/amana.conf" # SITE_DOMAIN, API_DOMAIN, SITE_ALIASES, SESSION_DOMAIN, LETSENCRYPT_EMAIL, INSTALL_DATABASE, APP_DIR, BACKUP_DIR, BACKUP_S3

SHARED=$APP_DIR/shared
DB_LOGIN=/etc/amana-mysql.cnf
NGINX_USER=nginx
REVERB_PORT=8090

random() { od -An -N "$1" -tx1 /dev/urandom | tr -d ' \n'; }
active() { systemctl is-active --quiet "$1"; }
at_least() { [[ $(printf '%s\n%s\n' "$2" "$1" | sort -V | head -n 1) == "$2" ]]; } # at_least 8.4 8.3 → yes

# Copies a file of deploy/server with the values of this server in it.
render() {
    sed -e "s|{{SITE_DOMAIN}}|$SITE_DOMAIN|g" -e "s|{{API_DOMAIN}}|$API_DOMAIN|g" \
        -e "s|{{SITE_ALIASES}}|$SITE_ALIASES|g" -e "s|{{SESSION_DOMAIN}}|$SESSION_DOMAIN|g" \
        -e "s|{{NGINX_USER}}|$NGINX_USER|g" -e "s|{{APP_DIR}}|$APP_DIR|g" -e "s|{{REVERB_PORT}}|$REVERB_PORT|g" "$HERE/$1"
}

# ---------------------------------------------------------------- look first, change nothing
say "Looking at what is already on this server"

for port in 80 443; do
    owner=$(ss -Hltnp "sport = :$port" | grep -oP 'users:\(\("\K[^"]+' | sort -u | head -n 1 || true)
    if [[ -n $owner && $owner != nginx ]]; then
        die "Port $port is used by \"$owner\". AMANA needs nginx there, next to your other program. Nothing was changed."
    fi
done
if active nginx; then
    nginx -t 2>/dev/null || die "The nginx configuration of this server has an error already (sudo nginx -t). Correct it first. Nothing was changed."
    echo "nginx is running: AMANA is added as another site"
fi

PHP=php8.4
fresh_php=yes
if command -v php >/dev/null; then
    version=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
    package=$(rpm -qf --qf '%{NAME}\n' "$(readlink -f "$(command -v php)")" 2>/dev/null | head -n 1 || true)
    [[ $package == php*-cli ]] || die "PHP $version is here, but not from the packages of Amazon Linux. Nothing was changed."
    at_least "$version" 8.3 || die "Your other program uses PHP $version. AMANA needs 8.3 or newer, and Amazon Linux cannot have two versions. Nothing was changed."
    PHP=${package%-cli}
    if [[ -e /usr/sbin/php-fpm ]]; then fresh_php=no; fi
    echo "PHP $version is installed: AMANA uses it, with its own settings"
fi

fresh_database=no
if [[ $INSTALL_DATABASE == yes ]]; then
    if active mariadb || active mysqld || active mysql; then
        echo "A database server is running: AMANA gets its own database and user in it"
    else
        fresh_database=yes
        # The server part must be of the same version as a client that is already there.
        MARIADB=$(rpm -qa --qf '%{NAME}\n' 'mariadb*' | grep -xE 'mariadb[0-9]+' | head -n 1 || true)
        MARIADB=${MARIADB:-mariadb114}
    fi
fi

# As root, with the password of /root/.my.cnf when the server asks for one.
sql() { "$(command -v mariadb || command -v mysql)" --batch --skip-column-names "$@"; }
if [[ $INSTALL_DATABASE == yes && $fresh_database == no && ! -s $SHARED/.env ]]; then
    sql -e 'SELECT 1' >/dev/null 2>&1 ||
        die "The database server does not let root in. Put its root password in /root/.my.cnf (README, Another program on the server). Nothing was changed."
    if [[ $(sql -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'amana'") != 0 ]]; then
        die "There is already a database named amana with tables in it. Nothing was changed."
    fi
fi

free_mb=$(df -Pm / | awk 'NR == 2 {print $4}')
[[ $free_mb -ge 3000 ]] || die "Only $free_mb MB of disk is free, and AMANA needs about 3 GB. Nothing was changed."

# ---------------------------------------------------------------- install
say "Installing packages"
packages=(nginx "$PHP"-{fpm,cli,mysqlnd,mbstring,xml,gd,bcmath,intl,zip,sodium,process} tar gzip)
# Since 8.5 OPcache is part of PHP itself.
if ! at_least "${PHP#php}" 8.5; then packages+=("$PHP-opcache"); fi
if [[ $fresh_database == yes ]]; then packages+=("$MARIADB-server"); fi
if ! command -v certbot >/dev/null; then packages+=(certbot); fi
dnf install -y "${packages[@]}" ||
    die "dnf could not install the packages (see above). If it does not know a package, update the server: sudo dnf upgrade -y --releasever=latest"
# After PHP, or dnf could choose another PHP version for it.
dnf install -y composer

# Composer, the React build and the database need more than a small server has.
if [[ $(awk '/MemTotal/ {print $2}' /proc/meminfo) -lt 1900000 && -z $(swapon --show --noheadings) ]]; then
    if [[ $free_mb -ge 6000 ]]; then
        say "Adding 2 GB of swap"
        if [[ ! -e /swapfile ]]; then
            dd if=/dev/zero of=/swapfile bs=1M count=2048 status=none
            chmod 600 /swapfile
            mkswap /swapfile >/dev/null
        fi
        swapon /swapfile
        grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >>/etc/fstab
    else
        warn "This server has little memory and no room for swap. Building the React app may stop halfway."
    fi
fi

say "Creating the amana user and folders"
id amana &>/dev/null || useradd --system --create-home --home-dir /var/lib/amana --shell /sbin/nologin amana
install -d -m 755 "$APP_DIR" "$APP_DIR/releases" "$SHARED" /var/www/letsencrypt
install -d -m 755 -o amana -g amana "$SHARED"/storage{,/app,/app/public,/framework}
# Certificates, check photos, sessions and logs: not for nginx or any other user.
install -d -m 700 -o amana -g amana "$SHARED"/storage/{app/private,logs,framework/cache,framework/cache/data,framework/sessions,framework/views}
install -d -m 700 "$BACKUP_DIR"

if [[ $fresh_database == yes ]]; then
    say "Starting MariaDB"
    cat >/etc/my.cnf.d/zz-amana.cnf <<'CNF'
[mysqld]
# Only programs on this server can reach the database, through its socket file.
skip-networking
CNF
    systemctl enable --now mariadb
fi

if [[ ! -s $SHARED/.env ]]; then
    say "Writing $SHARED/.env"
    connection=mysql
    socket=
    password=
    if [[ $INSTALL_DATABASE == yes ]]; then
        password="A-$(random 24)-z9"
        socket=$(sql -e 'SELECT @@socket')
        if [[ $(sql -e 'SELECT VERSION()') == *MariaDB* ]]; then connection=mariadb; fi
        sql <<SQL
CREATE DATABASE IF NOT EXISTS amana CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
DROP USER IF EXISTS 'amana'@'localhost';
CREATE USER 'amana'@'localhost' IDENTIFIED BY '$password';
GRANT ALL PRIVILEGES ON amana.* TO 'amana'@'localhost';
SQL
        # For the backups.
        install -m 600 /dev/null "$DB_LOGIN"
        printf '[client]\nuser=amana\npassword=%s\nsocket=%s\n' "$password" "$socket" >"$DB_LOGIN"
    fi
    key=$(php -r 'echo "base64:".base64_encode(random_bytes(32));')
    install -m 640 -o root -g amana /dev/null "$SHARED/.env.new"
    render env.production | sed -e "s|{{APP_KEY}}|$key|" -e "s|{{DB_PASSWORD}}|$password|" \
        -e "s|^DB_CONNECTION=.*|DB_CONNECTION=$connection|" -e "s|^DB_SOCKET=.*|DB_SOCKET=$socket|" >"$SHARED/.env.new"
    mv "$SHARED/.env.new" "$SHARED/.env"
fi

# Came with a later version, so a server that runs already gets them here. The keys never change after this: with other
# ones, everybody would have to turn notifications on again.
new_settings=no
if ! grep -q '^REVERB_APP_KEY=' "$SHARED/.env"; then
    say "Adding the settings of the live updates to $SHARED/.env"
    while [[ -n $(ss -Hltn "sport = :$REVERB_PORT") ]]; do REVERB_PORT=$((REVERB_PORT + 1)); done
    cat >>"$SHARED/.env" <<ENV

# Live updates of the back office (amana-reverb). Laravel reaches it on this server, browsers through nginx.
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=amana
REVERB_APP_KEY=$(random 10)
REVERB_APP_SECRET=$(random 24)
REVERB_HOST=127.0.0.1
REVERB_PORT=$REVERB_PORT
REVERB_SCHEME=http
REVERB_PUBLIC_HOST=$API_DOMAIN
REVERB_PUBLIC_PORT=443
REVERB_PUBLIC_SCHEME=https
ENV
    new_settings=yes
fi
REVERB_PORT=$(grep -oP '^REVERB_PORT=\K[0-9]+' "$SHARED/.env") || die "REVERB_PORT in $SHARED/.env is empty."
if ! grep -q '^VAPID_PUBLIC_KEY=' "$SHARED/.env"; then
    say "Adding the keys of the notifications to $SHARED/.env"
    keys=$(php "$HERE/vapid.php")
    cat >>"$SHARED/.env" <<ENV

# Notifications on phones and computers. Keep these keys: with other ones, everybody has to turn them on again.
VAPID_SUBJECT=https://$SITE_DOMAIN
$keys
ENV
    new_settings=yes
fi

# ---------------------------------------------------------------- nginx and PHP, next to what is there
NGINX_USER=$(nginx -T 2>/dev/null | awk '$1 == "user" && !found++ {sub(/;.*/, "", $2); print $2}' || true)
NGINX_USER=${NGINX_USER:-nginx}

say "Configuring PHP"
render php/amana-pool.conf >/etc/php-fpm.d/amana.conf
if [[ $fresh_php == yes ]]; then
    echo '; Not used: the site runs in the pool of amana.conf.' >/etc/php-fpm.d/www.conf
fi
# A reload waits for the requests that are running, unless this server already has its own value.
sed -i 's|^;\s*process_control_timeout\s*=.*|process_control_timeout = 30s|' /etc/php-fpm.conf
if ! php-fpm -t; then
    rm /etc/php-fpm.d/amana.conf
    die "PHP-FPM does not accept the settings of AMANA. They were removed again."
fi
systemctl enable php-fpm
systemctl reload-or-restart php-fpm

say "Installing the amana command, the queue worker, the live updates, the scheduler and the backups"
install -m 755 "$HERE/amana" /usr/local/bin/amana
# On some systems sudo does not look in /usr/local/bin.
ln -sfn /usr/local/bin/amana /usr/bin/amana
install -m 644 "$HERE/amana.conf" /etc/amana.conf
for unit in "$HERE"/systemd/*; do
    render "systemd/$(basename "$unit")" >"/etc/systemd/system/$(basename "$unit")"
done
systemctl daemon-reload
systemctl enable --now amana-schedule.timer amana-backup.timer
systemctl enable amana-queue amana-reverb

say "Configuring nginx"
SITES=/etc/nginx/conf.d
certificate=/etc/letsencrypt/live/amana/fullchain.pem

https_site() {
    # "http2 on" exists since nginx 1.25.1. The last part is only for SITE_ALIASES.
    render nginx/https.conf |
        if at_least "$(nginx -v 2>&1 | grep -oE '[0-9]+(\.[0-9]+)+')" 1.25.1; then cat; else sed '/^ *http2 on;$/d'; fi |
        if [[ -n $SITE_ALIASES ]]; then cat; else sed '/^#ALIASES/,$d'; fi
}

# Writes the site files and loads them. The names start with zz: nginx sends unknown addresses to the first site it
# reads, and that must stay your other program. When nginx refuses the files, the old ones come back.
install_sites() {
    local old
    old=$(mktemp -d)
    cp -a "$SITES"/zz-amana-*.conf /etc/nginx/amana-*.inc "$old" 2>/dev/null || true

    render nginx/site-headers.inc >/etc/nginx/amana-site-headers.inc
    render nginx/ssl.inc >/etc/nginx/amana-ssl.inc
    render nginx/http.conf >"$SITES/zz-amana-http.conf"
    if [[ -e $certificate ]]; then https_site >"$SITES/zz-amana-https.conf"; fi

    if ! nginx -t; then
        rm -f "$SITES"/zz-amana-*.conf /etc/nginx/amana-*.inc
        cp -a "$old"/*.conf "$SITES" 2>/dev/null || true
        cp -a "$old"/*.inc /etc/nginx 2>/dev/null || true
        die "nginx does not accept the AMANA site (see above). It was removed again, and your other sites were not touched."
    fi
    nginx -T 2>/dev/null | grep -F "server_name $SITE_DOMAIN" >/dev/null ||
        die "nginx does not read the files in $SITES. Add this line to the http block of /etc/nginx/nginx.conf: include /etc/nginx/conf.d/*.conf;"
    systemctl enable nginx
    systemctl reload-or-restart nginx
}
install_sites

# ---------------------------------------------------------------- HTTPS
say "Requesting the HTTPS certificate"
# Asking before the names are right fails, and Let's Encrypt only allows a few failures per hour.
address=$(curl -fsS -4 -m 10 https://checkip.amazonaws.com || true)
domains=()
ready=yes
read -ra names <<<"$SITE_DOMAIN $API_DOMAIN $SITE_ALIASES"
for name in "${names[@]}"; do
    domains+=(-d "$name")
    if ! getent ahostsv4 "$name" | awk '{print $1}' | grep -xF "$address" >/dev/null; then
        warn "$name does not point to this server (its address is $address)."
        ready=no
    fi
done

if [[ $ready == yes ]]; then
    # Does nothing when the certificate already covers these names and is not about to expire.
    certbot certonly --webroot -w /var/www/letsencrypt --cert-name amana "${domains[@]}" \
        --email "$LETSENCRYPT_EMAIL" --agree-tos --no-eff-email --non-interactive --keep-until-expiring --renew-with-new-domains \
        --deploy-hook 'systemctl reload nginx'
    if systemctl cat certbot-renew.timer &>/dev/null; then
        systemctl enable --now certbot-renew.timer
    else
        warn "certbot was installed in another way. Make sure that it runs \"certbot renew\" every day, or HTTPS stops after 90 days."
    fi
    install_sites
fi

# The site that runs now reads its settings from a cache.
if [[ $new_settings == yes && -e $APP_DIR/current/backend/config/reverb.php ]]; then /usr/local/bin/amana reload; fi

say "The server is ready"
if [[ $ready == no ]]; then warn "There is no new certificate: correct the names above and run the setup again."; fi
if grep -q '^MAIL_MAILER=log' "$SHARED/.env"; then warn "No email is sent until you fill in MAIL_* in $SHARED/.env."; fi
if [[ $INSTALL_DATABASE != yes ]]; then warn "Fill in DB_* in $SHARED/.env before the first release."; fi
echo "Settings: sudo nano $SHARED/.env   (then: sudo amana reload)"
echo "Next, the site itself: bash deploy/here.sh   (or, from your own computer: node deploy/deploy.mjs)"
