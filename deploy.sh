#!/usr/bin/env bash
# Vcloud-Kitbox Contracts Portal — install / upgrade on Ubuntu 24.04 (a new Contabo VPS, or the Vcloud-Kitbox Books server).
#
# From GitHub (recommended):
#   First install, as root on the server:
#     curl -fsSL -o /root/vck-deploy.sh https://raw.githubusercontent.com/<OWNER>/vck-portal/main/deploy.sh   # public repo, or copy it over with scp
#     bash /root/vck-deploy.sh portal.kitbox.cloud admin@kitbox.cloud git@github.com:<OWNER>/vck-portal.git
#   The first run prints a deploy key: add it to the repository (Settings → Deploy keys, read-only), then run the same command again.
#   Upgrade later (pulls the latest main):
#     bash /var/www/vck-portal/deploy.sh portal.kitbox.cloud
#
# From a zip instead: put vck-portal.zip next to this script and leave out the repository argument.
#
set -euo pipefail

# run from a temporary copy, so pulling new code over this file cannot disturb the running script
if [ "${VCK_REEXEC:-}" != 1 ]; then
  export VCK_ZIP="$(cd "$(dirname "$0")" && pwd)/vck-portal.zip"
  cp "$0" /tmp/vck-deploy.$$.sh
  VCK_REEXEC=1 exec bash /tmp/vck-deploy.$$.sh "$@"
fi

DOMAIN="${1:-portal.kitbox.cloud}"
ADMIN_EMAIL="${2:-admin@kitbox.cloud}"
REPO_FILE=/root/.vck-portal-repo
REPO="${3:-$(cat "$REPO_FILE" 2>/dev/null || true)}"
BRANCH="${4:-main}"
DEPLOY_KEY=/root/.ssh/vck_portal_deploy
APP_DIR=/var/www/vck-portal
ZIP="${VCK_ZIP}"
DB_NAME=vck_portal
DB_USER=vck_portal
CREDS=/root/vck-portal-credentials.txt
export DEBIAN_FRONTEND=noninteractive
export LC_ALL=C.UTF-8 LANG=C.UTF-8 LANGUAGE=   # avoids "perl: warning: Setting locale failed" when connecting from a Mac

say()  { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
warn() { printf '\n\033[1;33m!!  %s\033[0m\n' "$*"; }
[ "$(id -u)" = 0 ] || { echo "Run as root (sudo -i first)."; exit 1; }
if [ -z "$REPO" ]; then
  [ -f "$ZIP" ] || { echo "Give the GitHub repository (git@github.com:<OWNER>/vck-portal.git) as the 3rd argument, or put vck-portal.zip next to this script."; exit 1; }
fi
. /etc/os-release; [ "${VERSION_ID:-}" = "24.04" ] || warn "Tested on Ubuntu 24.04; this is ${PRETTY_NAME:-unknown}."

if [ -n "$REPO" ]; then
  # read-only deploy key for this repository (GitHub: Settings → Deploy keys)
  command -v git >/dev/null || { apt-get update -qq && apt-get install -y -qq git >/dev/null; }
  mkdir -p /root/.ssh && chmod 700 /root/.ssh
  [ -f "$DEPLOY_KEY" ] || ssh-keygen -q -t ed25519 -N '' -C "vck-portal deploy $(hostname)" -f "$DEPLOY_KEY"
  grep -q '^github.com ' /root/.ssh/known_hosts 2>/dev/null || ssh-keyscan -t ed25519,rsa github.com >> /root/.ssh/known_hosts 2>/dev/null
  export GIT_SSH_COMMAND="ssh -i $DEPLOY_KEY -o IdentitiesOnly=yes"
  if [[ "$REPO" == git@* || "$REPO" == ssh://* ]] && ! git ls-remote "$REPO" "$BRANCH" >/dev/null 2>&1; then
    echo
    echo "This server cannot read $REPO yet. On GitHub open the repository → Settings → Deploy keys → Add deploy key,"
    echo "title \"$(hostname) portal\", leave \"Allow write access\" OFF, and paste this key:"
    echo
    cat "$DEPLOY_KEY.pub"
    echo
    echo "Then run the same command again."
    exit 0
  fi
  echo "$REPO" > "$REPO_FILE"
fi

say "1/9 System packages (PHP 8.3, MySQL, Nginx)"
timedatectl set-timezone Africa/Lagos || true
apt-get update -qq
apt-get install -y -qq nginx mysql-server unzip git curl ufw cron certbot python3-certbot-nginx \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath \
  dnsutils fail2ban unattended-upgrades rsync >/dev/null
if ! command -v composer >/dev/null; then
  curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
  php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer --quiet
fi
sed -i 's/^upload_max_filesize.*/upload_max_filesize = 25M/; s/^post_max_size.*/post_max_size = 200M/; s/^max_execution_time.*/max_execution_time = 300/' /etc/php/8.3/fpm/php.ini
systemctl enable --now mysql php8.3-fpm nginx cron >/dev/null

say "2/9 Database"
FIRST_INSTALL=0
if [ ! -f "$APP_DIR/.env" ]; then
  FIRST_INSTALL=1
  DB_PASS="$(openssl rand -base64 24 | tr -dc 'A-Za-z0-9' | head -c 28)"
  mysql -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
            CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
            ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
            GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost'; FLUSH PRIVILEGES;"
fi

say "3/9 Application files"
TMP="$(mktemp -d)"
if [ -n "$REPO" ]; then
  git clone -q --depth 1 --branch "$BRANCH" "$REPO" "$TMP/vck-portal"
  echo "    $(git -C "$TMP/vck-portal" log -1 --format='%h %s (%cr)')"
  git -C "$TMP/vck-portal" rev-parse --short HEAD > "$TMP/vck-portal/REVISION"
  rm -rf "$TMP/vck-portal/.git"
else
  unzip -q "$ZIP" -d "$TMP"
fi
mkdir -p "$APP_DIR"
if [ "$FIRST_INSTALL" = 0 ]; then
  (cd "$APP_DIR" && sudo -u www-data php artisan down --retry=30 >/dev/null 2>&1 || true)
  # whatever happens next, never leave the site on the maintenance page
  trap 'rc=$?; (cd "$APP_DIR" && sudo -u www-data php artisan up >/dev/null 2>&1 || rm -f "$APP_DIR/storage/framework/down"); [ $rc -ne 0 ] && echo "!! Upgrade stopped at the step above (exit $rc). Site is back up on the previous data; paste the output above to Claude."' EXIT
fi
# replace code, keep storage/ (uploads, logs) and .env
rsync -a --delete --exclude='/storage/' --exclude='/bootstrap/cache/*.php' --exclude='/.env' --exclude='/vendor/' --exclude='/public/storage' "$TMP/vck-portal/" "$APP_DIR/"
mkdir -p "$APP_DIR/storage"
rsync -a --ignore-existing "$TMP/vck-portal/storage/" "$APP_DIR/storage/"
mkdir -p "$APP_DIR"/storage/{logs,app/private,app/public,framework/{cache/data,sessions,views,testing}} "$APP_DIR/bootstrap/cache"
rm -rf "$TMP"
chown -R www-data:www-data "$APP_DIR"
cd "$APP_DIR"

say "4/9 PHP dependencies"
sudo -u www-data COMPOSER_HOME=/tmp/composer-www composer install --no-dev --optimize-autoloader --no-interaction --quiet

say "5/9 Configuration"
if [ "$FIRST_INSTALL" = 1 ]; then
  ADMIN_PASS="$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | head -c 16)"
  sudo -u www-data cp .env.example .env
  set_env() { sudo -u www-data sed -i "s|^$1=.*|$1=$2|" .env; grep -q "^$1=" .env || echo "$1=$2" | sudo -u www-data tee -a .env >/dev/null; }
  set_env APP_URL "https://$DOMAIN"
  set_env APP_ENV production
  set_env APP_DEBUG false
  set_env DB_CONNECTION mysql
  set_env DB_HOST 127.0.0.1
  set_env DB_DATABASE "$DB_NAME"
  set_env DB_USERNAME "$DB_USER"
  set_env DB_PASSWORD "$DB_PASS"
  set_env SESSION_SECURE_COOKIE true
  # Email stays in the log until SMTP details are filled in (see DEPLOY-STEPS.txt)
  set_env MAIL_MAILER log
  sudo -u www-data php artisan key:generate --force --quiet
fi

# settings added in later releases
grep -q '^BREVO_API_KEY=' .env || printf '\n# Brevo email API (MAIL_MAILER=brevo); MAIL_FROM_ADDRESS must be a verified Brevo sender\nBREVO_API_KEY=\n' | sudo -u www-data tee -a .env >/dev/null
grep -q '^VCLOUD_BOOKS_TOKEN=' .env || printf '\n# Vcloud-Kitbox Books (Settings → API & Webhooks there)\nVCLOUD_BOOKS_URL=https://books.kitbox.cloud\nVCLOUD_BOOKS_TOKEN=\nVCLOUD_BOOKS_WEBHOOK_SECRET=\n' | sudo -u www-data tee -a .env >/dev/null
grep -q '^PAYSTACK_SECRET_KEY=' .env || printf '\n# Paystack: the same secret key as Vcloud-Kitbox Books\nPAYSTACK_SECRET_KEY=\nPAYSTACK_PUBLIC_KEY=\n' | sudo -u www-data tee -a .env >/dev/null

say "6/9 Database tables"
if [ "$FIRST_INSTALL" = 1 ]; then
  sudo -u www-data php artisan migrate --force --no-interaction
  sudo -u www-data php artisan portal:admin "$ADMIN_EMAIL" "Administrator" --password="$ADMIN_PASS" >/dev/null
else
  sudo -u www-data php artisan migrate --force --no-interaction          # upgrades keep all data
fi
if [ "$FIRST_INSTALL" = 1 ]; then
  umask 077
  cat > "$CREDS" <<EOF
Vcloud-Kitbox Contracts Portal — created $(date)
URL:            https://$DOMAIN
Admin email:    $ADMIN_EMAIL
Admin password: $ADMIN_PASS   (sign in, set up two-factor, then change it with Forgot Your Password)
MySQL:          database $DB_NAME, user $DB_USER, password $DB_PASS
EOF
fi
# Contract documents are kept encrypted on disk with FILES_KEY, made once here.
# Keep a copy in your password manager: without it the files cannot be opened, even from a backup.
if ! grep -qE '^FILES_KEY=base64:' .env; then
  sudo -u www-data sed -i '/^FILES_KEY=/d' .env
  echo "FILES_KEY=base64:$(openssl rand -base64 32)" | sudo -u www-data tee -a .env >/dev/null
  echo "    File encryption key made (FILES_KEY in .env). Save a copy in your password manager:  grep FILES_KEY $(pwd)/.env"
fi
sudo -u www-data php artisan config:clear --quiet 2>/dev/null || true
sudo -u www-data php artisan storage:link --quiet 2>/dev/null || true
sudo -u www-data php artisan optimize --quiet

say "7/9 Web server"
if [ -f /etc/nginx/sites-available/vck-portal ]; then
  echo "Keeping the existing Nginx site (it holds the HTTPS settings certbot added)."
else
cat > /etc/nginx/sites-available/vck-portal <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;
    root $APP_DIR/public;
    index index.php;
    client_max_body_size 200M;
    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    location ~ \.php\$ { include snippets/fastcgi-php.conf; fastcgi_pass unix:/run/php/php8.3-fpm.sock; fastcgi_read_timeout 300; }
    location ~ /\.(?!well-known) { deny all; }
}
EOF
fi
grep -q fastcgi_read_timeout /etc/nginx/sites-available/vck-portal && sed -i 's/fastcgi_read_timeout [0-9]*;/fastcgi_read_timeout 300;/' /etc/nginx/sites-available/vck-portal
ln -sf /etc/nginx/sites-available/vck-portal /etc/nginx/sites-enabled/vck-portal
[ "$(ls /etc/nginx/sites-enabled | wc -l)" -gt 1 ] && rm -f /etc/nginx/sites-enabled/default || true
nginx -t -q && systemctl reload nginx php8.3-fpm

say "8/9 Scheduler, backups, firewall"
echo "* * * * * www-data cd $APP_DIR && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/vck-portal
mkdir -p /var/backups/vck-portal && chmod 700 /var/backups/vck-portal
cat > /etc/cron.daily/vck-portal-backup <<EOF
#!/bin/sh
# nightly database + uploads backup, kept 14 days (copy /var/backups/vck-portal to Contabo Object Storage with your existing routine)
D=\$(date +%F)
mysqldump --single-transaction $DB_NAME | gzip > /var/backups/vck-portal/db-\$D.sql.gz
tar -czf /var/backups/vck-portal/files-\$D.tar.gz -C $APP_DIR storage/app
find /var/backups/vck-portal -type f -mtime +14 -delete
EOF
chmod 755 /etc/cron.daily/vck-portal-backup
SSH_PORT="$( (sshd -T 2>/dev/null || true) | awk '/^port /{p=$2} END{print p}' )"; SSH_PORT="${SSH_PORT:-22}"
ufw allow "$SSH_PORT"/tcp >/dev/null; ufw allow 80/tcp >/dev/null; ufw allow 443/tcp >/dev/null; ufw --force enable >/dev/null

say "Hardening: SSH keys only, fail2ban, automatic security updates"
if [ -s /root/.ssh/authorized_keys ]; then
  # 01- sorts before Contabo's 50-cloud-init.conf, and sshd keeps the first value it reads
  printf '%s\n' 'PasswordAuthentication no' 'KbdInteractiveAuthentication no' 'PermitRootLogin prohibit-password' 'MaxAuthTries 4' \
    > /etc/ssh/sshd_config.d/01-books-hardening.conf
  if sshd -t; then
    systemctl reload ssh 2>/dev/null || systemctl reload sshd
    echo "SSH: password login off, key login on."
  else
    rm -f /etc/ssh/sshd_config.d/01-books-hardening.conf
    warn "SSH config test failed — left SSH unchanged."
  fi
else
  warn "No SSH key in /root/.ssh/authorized_keys — password login left ON. Run ssh-copy-id from your Mac, then re-run this script."
fi
# never lock out the person deploying (several keys in their agent count as failed tries)
ADMIN_IP="${SSH_CLIENT%% *}"
printf '[DEFAULT]\nignoreip = 127.0.0.1/8 ::1 %s\n\n[sshd]\nenabled = true\nport = %s\nmaxretry = 8\nfindtime = 10m\nbantime = 1h\n' "$ADMIN_IP" "$SSH_PORT" > /etc/fail2ban/jail.d/vck-portal.conf
systemctl enable fail2ban >/dev/null 2>&1; systemctl restart fail2ban
sleep 2; [ -n "$ADMIN_IP" ] && fail2ban-client set sshd unbanip "$ADMIN_IP" >/dev/null 2>&1 || true
dpkg-reconfigure -f noninteractive unattended-upgrades >/dev/null 2>&1 || true

say "9/9 HTTPS certificate"
SERVER_IP="$(curl -s4 --max-time 10 https://api.ipify.org || hostname -I | awk '{print $1}')"
DNS_IP="$( (dig +short A "$DOMAIN" || true) | tail -1)"
if [ -d "/etc/letsencrypt/live/$DOMAIN" ]; then
  echo "HTTPS certificate already in place (renews automatically)."
elif [ "$DNS_IP" = "$SERVER_IP" ]; then
  certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos -m "$ADMIN_EMAIL" --redirect -q && echo "HTTPS enabled."
else
  warn "$DOMAIN points to '${DNS_IP:-nothing}', not this server ($SERVER_IP). Add a DNS A record $DOMAIN → $SERVER_IP, wait a few minutes, then run:
     certbot --nginx -d $DOMAIN --agree-tos -m $ADMIN_EMAIL --redirect"
fi

sudo -u www-data php artisan up >/dev/null 2>&1 || true
say "Done."
if [ "$FIRST_INSTALL" = 1 ]; then
  echo; cat "$CREDS"; echo; echo "(Saved to $CREDS — readable by root only.)"
else
  echo "Upgraded to $(cat "$APP_DIR/REVISION" 2>/dev/null || echo 'the new code'). Database migrated; settings, documents and users kept."
fi
