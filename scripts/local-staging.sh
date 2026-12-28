#!/usr/bin/env bash
# A separate Attendly copy for phone tests, on this computer. See docs/staging.md.
#   create        build it from the last commit, with its own database, secrets and invented people
#   cert <ip>     private HTTPS certificate for this computer's Wi-Fi address (30 days)
#   start [ip]    start it; without an address only this computer can open it
#   stop | remove
set -euo pipefail

SRC="$(cd "$(dirname "$0")/.." && pwd)"
S="${STAGING_DIR:-$HOME/attendly-staging}"
X=/c/xampp
PORT=8443
DBPORT=3398
W="$(cygpath -m "$S")"
OPENSSL="$X/apache/bin/openssl.exe"
export OPENSSL_CONF=C:/xampp/apache/conf/openssl.cnf
unset APP_ENV APP_KEY DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD

die() { echo "$*" >&2; exit 1; }
secret() { "$OPENSSL" rand -hex "$1"; }
root_sql() { "$X/mysql/bin/mysql.exe" --defaults-file="$W/root.cnf" "$@"; }
db_up() { root_sql -e 'select 1' >/dev/null 2>&1; }

start_db() {
    db_up && return
    "$X/mysql/bin/mysqld.exe" --no-defaults --datadir="$W/db" --port=$DBPORT --bind-address=127.0.0.1 > "$S/logs/db.log" 2>&1 &
    for _ in $(seq 40); do db_up && return; sleep 0.5; done
    die "The staging database did not start. See $S/logs/db.log"
}

create() {
    [ -e "$S" ] && die "$S already exists. Run remove first."
    mkdir -p "$S/app" "$S/logs" "$S/tls"

    # Git holds no .env, uploads or database dumps, so none can be copied.
    git -C "$SRC" archive "${STAGING_REF:-HEAD}" | tar -x -C "$S/app"
    cp -r "$SRC/public/build" "$S/app/public/build"
    mkdir -p "$S/app/storage/framework/"{cache/data,sessions,views} "$S/app/storage/logs" "$S/app/bootstrap/cache"
    # Same packages as here, development ones included. Only public/ is served.
    robocopy "$(cygpath -w "$SRC/vendor")" "$(cygpath -w "$S/app/vendor")" //E //MT:16 //NFL //NDL //NJH //NJS //NP > /dev/null || [ $? -lt 8 ]

    local root_pw db_pw; root_pw=$(secret 16); db_pw=$(secret 16)
    "$X/mysql/bin/mysql_install_db.exe" --datadir="$W/db" --password="$root_pw" > "$S/logs/install.log" 2>&1
    printf '[client]\nhost=127.0.0.1\nport=%s\nuser=root\npassword=%s\n' $DBPORT "$root_pw" > "$S/root.cnf"
    start_db
    root_sql -e "create database attendly_staging character set utf8mb4 collate utf8mb4_unicode_ci;
        create user 'attendly_staging'@'127.0.0.1' identified by '$db_pw', 'attendly_staging'@'localhost' identified by '$db_pw';
        grant all on attendly_staging.* to 'attendly_staging'@'127.0.0.1'; grant all on attendly_staging.* to 'attendly_staging'@'localhost'"

    cat > "$S/app/.env" <<ENV
APP_NAME="Attendly Staging"
APP_ENV=staging
APP_KEY=base64:$("$OPENSSL" rand -base64 32)
APP_DEBUG=false
APP_URL=https://127.0.0.1:$PORT
APP_TIMEZONE=Asia/Kolkata
LOG_CHANNEL=single
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=$DBPORT
DB_DATABASE=attendly_staging
DB_USERNAME=attendly_staging
DB_PASSWORD=$db_pw
SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
# Email is off: messages are discarded.
MAIL_MAILER=array
MAIL_FROM_ADDRESS=noreply@staging.invalid
PROFILE_BLOCK_LEAVE=true
ADMIN_EMAIL=admin@staging.invalid
ENV
    local pw; pw="Stg-$(secret 6)"
    (cd "$S/app" && php artisan package:discover --quiet && php artisan migrate --force --quiet \
        && STAGING_PASSWORD="$pw" ADMIN_PASSWORD="$pw" php artisan db:seed --class=StagingSeeder --force --quiet)
    {
        echo "Staging accounts (invented people). One password for all: $pw"
        printf '%s@staging.invalid\n' asha ravi maya hr admin
    } > "$S/accounts.txt"
    cert 127.0.0.1
    echo "Created in $S. Accounts: $S/accounts.txt"
}

# The signing key is deleted at once, so nobody can use it to imitate other sites.
cert() {
    local ip="${1:?Give this computer\'s Wi-Fi address}" t="$W/tls" ca
    [[ "$ip" =~ ^(127|10|192\.168|172\.(1[6-9]|2[0-9]|3[01]))\.[0-9.]+$ ]] || die "Only private network addresses are allowed."
    cat > "$S/tls/x.cnf" <<CNF
[req]
distinguished_name=dn
[dn]
[ca]
basicConstraints=critical,CA:TRUE,pathlen:0
keyUsage=critical,keyCertSign
nameConstraints=critical,permitted;IP:127.0.0.1/255.255.255.255,permitted;IP:$ip/255.255.255.255,permitted;DNS:localhost
subjectKeyIdentifier=hash
[leaf]
basicConstraints=critical,CA:FALSE
keyUsage=critical,digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth
subjectAltName=DNS:localhost,IP:127.0.0.1,IP:$ip
CNF
    export MSYS_NO_PATHCONV=1
    "$OPENSSL" req -x509 -newkey rsa:2048 -nodes -sha256 -days 30 -subj "/CN=Attendly Staging Test CA" -config "$t/x.cnf" -extensions ca -keyout "$t/ca.key" -out "$t/ca.crt" 2>/dev/null
    "$OPENSSL" req -newkey rsa:2048 -nodes -subj "/CN=Attendly Staging" -config "$t/x.cnf" -keyout "$t/site.key" -out "$t/site.csr" 2>/dev/null
    "$OPENSSL" x509 -req -sha256 -days 30 -in "$t/site.csr" -CA "$t/ca.crt" -CAkey "$t/ca.key" -CAcreateserial -extfile "$t/x.cnf" -extensions leaf -out "$t/site.crt" 2>/dev/null
    unset MSYS_NO_PATHCONV
    rm -f "$S/tls/"{ca.key,ca.srl,site.csr,x.cnf}
    "$OPENSSL" verify -CAfile "$t/ca.crt" "$t/site.crt"
}

start() {
    local ip="${1:-127.0.0.1}" listen="Listen 127.0.0.1:$PORT"
    [ -f "$S/httpd.pid" ] && die "Already started. Run stop first."
    [ "$ip" = 127.0.0.1 ] || listen+=$'\n'"Listen $ip:$PORT"
    if [ "$ip" != 127.0.0.1 ]; then
        powershell -NoProfile -ExecutionPolicy Bypass -File "$(cygpath -w "$SRC/scripts/staging-firewall.ps1")" check -Address "$ip" \
            || die "Not started: the network isolation is not in place. See docs/staging.md."
    fi
    "$OPENSSL" x509 -in "$W/tls/site.crt" -noout -text | grep -q "IP Address:$ip" || die "Run: cert $ip"
    sed -i "s#^APP_URL=.*#APP_URL=https://$ip:$PORT#" "$S/app/.env"
    start_db
    # Threaded Apache can lose .env values when requests overlap, so read them once here.
    (cd "$S/app" && php artisan config:cache --quiet)
    cat > "$S/httpd.conf" <<CONF
ServerRoot "C:/xampp/apache"
$listen
ServerName $ip:$PORT
PidFile "$W/httpd.pid"
ErrorLog "$W/logs/web-error.log"
LogLevel warn
ServerTokens Prod
TraceEnable Off
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule dir_module modules/mod_dir.so
LoadModule env_module modules/mod_env.so
LoadModule mime_module modules/mod_mime.so
LoadModule negotiation_module modules/mod_negotiation.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule headers_module modules/mod_headers.so
LoadModule socache_shmcb_module modules/mod_socache_shmcb.so
LoadModule ssl_module modules/mod_ssl.so
LoadModule log_config_module modules/mod_log_config.so
LoadFile "C:/xampp/php83/php8ts.dll"
LoadModule php_module "C:/xampp/php83/php8apache2_4.dll"
PHPIniDir "C:/xampp/php83"
TypesConfig conf/mime.types
LogFormat "%t %h %>s %m %U" short
CustomLog "$W/logs/web.log" short
DocumentRoot "$W/app/public"
<Directory />
    AllowOverride None
    Require all denied
</Directory>
<Directory "$W/app/public">
    AllowOverride All
    Options -Indexes
    DirectoryIndex index.php
    # This computer and its own Wi-Fi network only
    Require ip 127.0.0.1 ${ip%.*}.0/24
</Directory>
<FilesMatch "\.php$">
    SetHandler application/x-httpd-php
</FilesMatch>
Header always set X-Robots-Tag "noindex, nofollow"
SSLEngine on
SSLProtocol -all +TLSv1.2 +TLSv1.3
SSLSessionCache none
SSLCertificateFile "$W/tls/site.crt"
SSLCertificateKeyFile "$W/tls/site.key"
CONF
    "$X/apache/bin/httpd.exe" -t -f "$W/httpd.conf"
    "$X/apache/bin/httpd.exe" -f "$W/httpd.conf" > "$S/logs/web-start.log" 2>&1 &
    for _ in $(seq 20); do [ -f "$S/httpd.pid" ] && break; sleep 0.5; done
    # Make the first visits here, one by one. On Windows, visitors who arrive together
    # while a page template is first prepared can get an error page.
    curl -sk --retry 5 --retry-connrefused -o /dev/null "https://127.0.0.1:$PORT/login" || die "Staging does not answer. See $S/logs."
    curl -sk -o /dev/null "https://127.0.0.1:$PORT/storage/none"
    echo "Open https://$ip:$PORT"
}

stop() {
    if [ -f "$S/httpd.pid" ]; then
        taskkill //F //T //PID "$(tr -d '\r\n' < "$S/httpd.pid")" > /dev/null || true
        rm -f "$S/httpd.pid"
    fi
    ! db_up || "$X/mysql/bin/mysqladmin.exe" --defaults-file="$W/root.cnf" shutdown
    echo "Stopped."
}

remove() {
    [ -f "$S/app/.env" ] && grep -q '^APP_ENV=staging' "$S/app/.env" || die "$S is not a staging copy."
    stop; sleep 3
    rm -rf "$S"
    echo "Removed $S. Also delete the test certificate from each phone."
}

case "${1:-}" in
    create|cert|start|stop|remove) "$@" ;;
    *) sed -n 2,7p "$0"; exit 1 ;;
esac
