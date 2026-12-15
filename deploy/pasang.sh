#!/usr/bin/env bash
#
# SIGAP Vidatra, pemasangan di VPS srv1.vidatra.sch.id (Ubuntu 24.04) yang dipakai bersama Folder Kerja SPI
# (TOR Bagian 6, Hari 1 dan 14; NF-01, NF-02, NF-04; log deviasi 15-12). Jalankan oleh Admin IT dengan sudo dari
# salinan repositori MILIK ROOT di luar /var/www/sigap (skrip ini menolak dijalankan dari folder aplikasi, karena
# isinya bisa diubah pengguna sigap):
#
#   sudo LETSENCRYPT_EMAIL=admin-it@vidatra.sch.id bash /root/sigap-pasang/deploy/pasang.sh
#
# Aman dijalankan ulang: yang sudah ada dilewati, .env yang sudah ada tidak pernah diubah. Milik SPI tidak disentuh:
# nginx.conf global, vhost lain, pool PHP-FPM lain, program Supervisor dan cron SPI, clamd.conf, Redis, dan pengaturan
# global MySQL. Nginx tidak pernah dihentikan; setiap perubahan diuji dengan nginx -t sebelum reload. Bagian bersama
# hanya diperiksa; yang perlu ditindaklanjuti dicetak di akhir.

set -euo pipefail

APP_USER=sigap
APP_DIR=/var/www/sigap
CONFIG_DIR=/etc/sigap
DOMAIN=sigap.vidatra.sch.id
REPOSITORY=${REPOSITORY:-git@github.com:Yayasan-Vidatra/sigap-vidatra.git}
BRANCH=${BRANCH:-main}
PHP_VERSION=8.3
DB_NAME=sigap_vidatra
DB_USER=sigap
DB_RESTORE_NAME=sigap_vidatra_uji_pulih
LETSENCRYPT_EMAIL=${LETSENCRYPT_EMAIL:-}
ACME_ROOT=/var/www/letsencrypt
FPM_POOL=/etc/php/${PHP_VERSION}/fpm/pool.d/sigap.conf
NGINX_SITE=/etc/nginx/sites-available/sigap
NGINX_DEFAULT=/etc/nginx/sites-available/sigap-default
CERT=/etc/letsencrypt/live/${DOMAIN}/fullchain.pem
SUMBER=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

WARNINGS=()

step() { printf '\n==> %s\n' "$1"; }
warn() { WARNINGS+=("$1"); printf '    PERHATIAN: %s\n' "$1"; }
fail() { printf '\nGAGAL: %s\n' "$1" >&2; exit 1; }
as_app() { sudo -u "$APP_USER" -H bash -c "umask 027; cd '$APP_DIR' && $1"; }

# Ganti atau tambahkan KUNCI=nilai di .env yang BARU dibuat skrip ini.
set_env() {
    local key=$1 value=$2 file=$APP_DIR/.env
    if grep -q "^${key}=" "$file"; then
        sed -i "s|^${key}=.*|${key}=${value}|" "$file"
    else
        printf '%s=%s\n' "$key" "$value" >> "$file"
    fi
}

# Pasang berkas konfigurasi Nginx milik SIGAP, uji, lalu reload. Bila nginx -t gagal, berkas lama dikembalikan
# (atau tautan baru dilepas) agar konfigurasi bersama SPI tetap lolos uji dan Nginx tetap berjalan.
pasang_nginx() {
    local sumber=$1 tujuan=$2 tautan cadangan= hasil_uji
    tautan=/etc/nginx/sites-enabled/$(basename "$2")
    hasil_uji=$(mktemp)
    if [[ -f $tujuan ]]; then
        cadangan=$(mktemp)
        cp -p "$tujuan" "$cadangan"
    fi
    install -m 644 "$sumber" "$tujuan"
    ln -sfn "$tujuan" "$tautan"
    if ! nginx -t 2> "$hasil_uji"; then
        if [[ -n $cadangan ]]; then
            install -m 644 "$cadangan" "$tujuan"
        else
            rm -f "$tautan" "$tujuan"
        fi
        cat "$hasil_uji" >&2
        fail "nginx -t gagal untuk ${tujuan}; konfigurasi SIGAP sebelumnya dikembalikan, Nginx tidak di-reload."
    fi
    rm -f "$hasil_uji" ${cadangan:+"$cadangan"}
    systemctl reload nginx
}

step 'Memeriksa server dan salinan skrip'
[[ $EUID -eq 0 ]] || fail 'Jalankan dengan sudo.'
[[ $SUMBER != "$APP_DIR" && $SUMBER != "$APP_DIR"/* ]] \
    || fail "Jangan jalankan dari ${APP_DIR}: berkasnya bisa diubah pengguna ${APP_USER}. Pakai salinan milik root, misalnya /root/sigap-pasang."
if [[ $(stat -c %U "$SUMBER") != root ]] || find "$SUMBER" \( ! -user root -o -perm /022 \) -print -quit | grep -q .; then
    fail "Salinan ${SUMBER} harus milik root dan tidak bisa ditulis pengguna lain (chown -R root:root; chmod -R go-w)."
fi
# shellcheck disable=SC1091
. /etc/os-release
[[ ${VERSION_ID:-} == "24.04" ]] || warn "Skrip ini disiapkan untuk Ubuntu 24.04; server ini ${PRETTY_NAME:-tidak dikenal}."

step 'Memasang paket yang belum ada (paket yang sudah terpasang tidak diubah)'
packages=(
    nginx supervisor certbot restic clamav-daemon clamav-freshclam clamdscan libimage-exiftool-perl ffmpeg git unzip
    composer "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-mbstring"
    "php${PHP_VERSION}-xml" "php${PHP_VERSION}-zip" "php${PHP_VERSION}-bcmath" "php${PHP_VERSION}-intl"
    "php${PHP_VERSION}-curl" "php${PHP_VERSION}-gd"
)
missing=()
for package in "${packages[@]}"; do
    dpkg-query -W -f='${Status}' "$package" 2> /dev/null | grep -q 'install ok installed' || missing+=("$package")
done
if ((${#missing[@]} > 0)); then
    echo "    Dipasang: ${missing[*]}"
    apt-get update -q
    DEBIAN_FRONTEND=noninteractive apt-get install -y -q "${missing[@]}"
else
    echo '    Semua paket sudah ada.'
fi

mysql_version=$(mysqld --version 2> /dev/null || true)
grep -qi mariadb <<< "$mysql_version" \
    && fail "Server memakai MariaDB (${mysql_version}). SIGAP di server ini memakai MySQL 8 bersama Folder Kerja SPI."
grep -Eq 'Ver 8\.' <<< "$mysql_version" \
    || fail "MySQL 8 dibutuhkan (terdeteksi: ${mysql_version:-tidak ada}). MySQL dipasang bersama Folder Kerja SPI; skrip ini tidak memasangnya."
node_major=$(node --version 2> /dev/null | sed -E 's/^v([0-9]+).*/\1/' || true)
[[ -n $node_major && $node_major -ge 20 ]] \
    || fail "Node.js 20 atau lebih baru dibutuhkan untuk build aset (sekarang: ${node_major:-tidak ada}). Node 22 dari NodeSource sudah dipakai SPI; pastikan perintah node tersedia untuk semua pengguna."

step 'Memeriksa konfigurasi bersama (tidak diubah)'
systemctl is-active --quiet nginx || fail 'Nginx tidak berjalan. Skrip ini tidak menyalakan atau menghentikan Nginx bersama; periksa bersama pengelola SPI.'
systemctl is-active --quiet clamav-daemon || warn 'clamav-daemon tidak berjalan; lampiran akan tertahan "menunggu pindai" sampai clamd berjalan.'

# Batas clamd minimal 105M (video 100 MB). Nilai tanpa satuan = byte.
ukuran_mb() {
    local nilai=${1^^}
    case $nilai in
        *G) echo $((${nilai%G} * 1024)) ;;
        *M) echo "${nilai%M}" ;;
        *K) echo $((${nilai%K} / 1024)) ;;
        *) echo $((nilai / 1048576)) ;;
    esac
}
clamd_conf=/etc/clamav/clamd.conf
for setting in StreamMaxLength MaxFileSize MaxScanSize; do
    nilai=$(awk -v k="$setting" 'tolower($1) == tolower(k) {print $2}' "$clamd_conf" 2> /dev/null | tail -n1)
    if [[ -z $nilai ]] || (($(ukuran_mb "$nilai") < 105)); then
        warn "ClamAV: ${setting} di ${clamd_conf} ${nilai:-belum diatur} (< 105M). Ubah bersama pengelola SPI, lalu restart clamav-daemon."
    fi
done
clamd_socket=$(awk 'tolower($1) == "localsocket" {print $2}' "$clamd_conf" 2> /dev/null | tail -n1)
[[ -n $clamd_socket ]] || warn "ClamAV: LocalSocket tidak ada di ${clamd_conf}; clamdscan --fdpass membutuhkan soket Unix."

grep -RhsEq '^[[:space:]]*bind-address[[:space:]]*=[[:space:]]*127\.0\.0\.1' /etc/mysql/ \
    || warn 'MySQL: bind-address bukan 127.0.0.1; basis data tidak boleh bisa diakses dari internet.'
# Migrasi SIGAP membuat trigger log audit hanya-tambah. Dengan binary log aktif, MySQL 8 menolak CREATE TRIGGER oleh
# pengguna tanpa SUPER kecuali log_bin_trust_function_creators=1. Itu pengaturan global bersama SPI: hanya dilaporkan.
read -r log_bin trust < <(mysql -N -e 'SELECT @@log_bin, @@log_bin_trust_function_creators') || true
if [[ $log_bin == 1 && $trust == 0 ]]; then
    warn "MySQL: binary log aktif dan log_bin_trust_function_creators=0, sehingga migrasi trigger log audit SIGAP dan uji pemulihan akan gagal (galat 1419). Setelah disepakati dengan pengelola SPI: sudo mysql -e \"SET PERSIST log_bin_trust_function_creators = 1\" (tanpa restart)."
fi
ufw status 2> /dev/null | grep -q 'Status: active' \
    || warn 'Firewall ufw tidak aktif. TOR Bagian 6 meminta hanya port 80, 443, dan SSH; atur bersama pengelola SPI (skrip ini tidak mengubah firewall bersama).'
sshd -T 2> /dev/null | grep -qx 'passwordauthentication no' \
    || warn "SSH masih menerima kata sandi; set 'PasswordAuthentication no' (SSH hanya dengan kunci, TOR Bagian 6)."

step "Pengguna sistem ${APP_USER} dan folder"
id "$APP_USER" > /dev/null 2>&1 \
    || useradd --system --create-home --home-dir "/home/${APP_USER}" --shell /usr/sbin/nologin "$APP_USER"
if id -nG "$APP_USER" | tr ' ' '\n' | grep -Eqx 'sudo|admin|adm|www-data|spi'; then
    fail "Pengguna ${APP_USER} masuk grup $(id -nG "$APP_USER"); keluarkan dari grup sudo/admin/adm/www-data/spi."
fi
# Pemilik sigap, grup www-data agar Nginx bisa membaca public/; pengguna lain (termasuk spi) tidak bisa masuk.
install -d -o "$APP_USER" -g www-data -m 2750 "$APP_DIR"
# Rahasia: root:sigap 0750. Aplikasi bisa membaca kunci lampiran, tetapi tidak bisa mengganti berkas di sini;
# cadangan.env dan kredensialnya root 0600 karena dibaca skrip root.
install -d -o root -g "$APP_USER" -m 0750 "$CONFIG_DIR"
install -d -o root -g root -m 0755 "$ACME_ROOT"

step 'Kode aplikasi (deploy key GitHub baca saja)'
deploy_key=/home/${APP_USER}/.ssh/id_ed25519
if [[ ! -f $deploy_key ]]; then
    sudo -u "$APP_USER" -H bash -c "install -d -m 0700 ~/.ssh && ssh-keygen -q -t ed25519 -N '' -C 'sigap-vidatra-deploy@${HOSTNAME}' -f ${deploy_key}"
fi
sudo -u "$APP_USER" -H bash -c 'ssh-keygen -F github.com > /dev/null || ssh-keyscan -t ed25519 github.com >> ~/.ssh/known_hosts 2> /dev/null'
if [[ ! -d $APP_DIR/.git ]]; then
    [[ -z $(ls -A "$APP_DIR") ]] || fail "${APP_DIR} sudah berisi berkas tetapi bukan repositori git; periksa manual."
    if ! sudo -u "$APP_USER" -H bash -c "umask 027; git clone --quiet --branch '$BRANCH' '$REPOSITORY' '$APP_DIR'"; then
        echo
        echo 'Tambahkan kunci publik berikut sebagai Deploy key (tanpa izin tulis) di GitHub:'
        echo '  github.com/Yayasan-Vidatra/sigap-vidatra > Settings > Deploy keys > Add deploy key'
        echo
        cat "${deploy_key}.pub"
        fail 'Clone gagal. Setelah deploy key ditambahkan, jalankan ulang skrip ini.'
    fi
fi

step "Basis data MySQL ${DB_NAME} dan ${DB_RESTORE_NAME}"
db_password=
if ! mysql -N -e "SELECT 1 FROM mysql.user WHERE user = '${DB_USER}' AND host = 'localhost'" | grep -q 1; then
    db_password=$(openssl rand -base64 33 | tr -d '/+=' | cut -c1-40)
    mysql -e "CREATE USER '${DB_USER}'@'localhost' IDENTIFIED BY '${db_password}'"
fi
mysql -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
# Hak hanya di basis data aplikasi dan basis data uji pemulihan (sigap-uji-pemulihan membuat dan menghapusnya).
mysql -e "GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost'; GRANT ALL PRIVILEGES ON \`${DB_RESTORE_NAME}\`.* TO '${DB_USER}'@'localhost'"
if [[ -n $db_password ]]; then
    install -o root -g root -m 0600 /dev/null "$CONFIG_DIR/mysql-cadangan.cnf"
    printf '[client]\nuser=%s\npassword=%s\n' "$DB_USER" "$db_password" > "$CONFIG_DIR/mysql-cadangan.cnf"
elif [[ ! -f $CONFIG_DIR/mysql-cadangan.cnf ]]; then
    warn "Pengguna MySQL ${DB_USER} sudah ada; buat ${CONFIG_DIR}/mysql-cadangan.cnf ([client] user=/password=, root 0600) untuk cadangan."
fi

step '.env awal (hanya bila belum ada; .env yang sudah ada tidak diubah)'
if [[ ! -f $APP_DIR/.env ]]; then
    install -o "$APP_USER" -g "$APP_USER" -m 0600 "$APP_DIR/.env.example" "$APP_DIR/.env"
    set_env APP_NAME '"SIGAP Vidatra"'
    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL "https://${DOMAIN}"
    set_env LOG_STACK daily
    set_env LOG_LEVEL info
    set_env DB_CONNECTION mysql
    set_env DB_HOST localhost
    set_env DB_PORT 3306
    set_env DB_DATABASE "$DB_NAME"
    set_env DB_USERNAME "$DB_USER"
    [[ -n $db_password ]] && set_env DB_PASSWORD "$db_password"
    set_env SESSION_SECURE_COOKIE true
    set_env QUEUE_CONNECTION database
    set_env LAMPIRAN_PEMINDAI alat
    set_env LAMPIRAN_PEMBERSIH_METADATA alat
    set_env LAMPIRAN_KUNCI_BERKAS "${CONFIG_DIR}/lampiran.key"
    set_env ALTCHA_HMAC_KEY "$(openssl rand -hex 32)"
    # Relay SMTP Google Workspace tanpa kredensial (izin berdasarkan IP server), sama dengan pola SPI.
    set_env MAIL_MAILER smtp
    set_env MAIL_SCHEME smtp
    set_env MAIL_HOST smtp-relay.gmail.com
    set_env MAIL_PORT 587
    set_env MAIL_USERNAME null
    set_env MAIL_PASSWORD null
    set_env MAIL_EHLO_DOMAIN vidatra.sch.id
    set_env MAIL_FROM_ADDRESS noreply-sigap@vidatra.sch.id
    set_env MAIL_FROM_NAME '"SIGAP Vidatra"'
    # Kunci enkripsi lampiran WBS dibuat sekali, di luar folder aplikasi dan di luar cadangan.
    if [[ ! -f $CONFIG_DIR/lampiran.key ]]; then
        install -o root -g "$APP_USER" -m 0440 /dev/null "$CONFIG_DIR/lampiran.key"
        openssl rand -base64 32 > "$CONFIG_DIR/lampiran.key"
        warn "Kunci lampiran WBS baru dibuat di ${CONFIG_DIR}/lampiran.key. Simpan salinannya pada pemegang kendali ganda di luar VPS; tanpa kunci ini lampiran WBS tidak bisa dibuka atau dipulihkan."
    fi
else
    [[ -n $db_password ]] && warn "Pengguna MySQL ${DB_USER} baru dibuat tetapi .env sudah ada; isi DB_PASSWORD di .env (sandi ada di ${CONFIG_DIR}/mysql-cadangan.cnf)."
    for key in LAMPIRAN_PEMINDAI=alat LAMPIRAN_PEMBERSIH_METADATA=alat APP_ENV=production APP_DEBUG=false SESSION_SECURE_COOKIE=true; do
        grep -qx "$key" "$APP_DIR/.env" || warn ".env yang sudah ada belum berisi ${key}; ubah manual bila perlu."
    done
fi

step 'Dependensi PHP, APP_KEY, dan izin folder'
as_app 'composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --quiet'
grep -q '^APP_KEY=base64:' "$APP_DIR/.env" || as_app 'php artisan key:generate --force'
# Berkas, log, cache konfigurasi (berisi rahasia), dan folder sementara hanya untuk pengguna sigap.
install -d -o "$APP_USER" -g "$APP_USER" -m 0700 "$APP_DIR/storage/tmp"
chmod 0700 "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

step 'Pemindaian ClamAV lewat clamd yang sudah berjalan'
uji=$APP_DIR/storage/tmp/uji-clamd.txt
sudo -u "$APP_USER" bash -c "echo 'uji clamd SIGAP' > '$uji'"
if ! sudo -u "$APP_USER" clamdscan --fdpass --no-summary "$uji" > /dev/null 2>&1; then
    warn "clamdscan --fdpass sebagai ${APP_USER} gagal; pastikan clamav-daemon berjalan dan soket ${clamd_socket:-clamd} bisa dipakai pengguna lain (LocalSocketMode 666 di clamd.conf, bawaan Ubuntu)."
fi
rm -f "$uji"

step "Pool PHP-FPM ${FPM_POOL}"
install -m 644 "$SUMBER/php-fpm/sigap.conf" "$FPM_POOL"
"php-fpm${PHP_VERSION}" -t 2> /dev/null || { rm -f "$FPM_POOL"; fail "php-fpm${PHP_VERSION} -t gagal; pool SIGAP dilepas, pool lain tidak berubah."; }
systemctl reload "php${PHP_VERSION}-fpm"

step "Nginx ${DOMAIN} (tanpa menghentikan Nginx)"
install -m 644 "$SUMBER/nginx/fastcgi-sigap.conf" /etc/nginx/snippets/fastcgi-sigap.conf
if [[ ! -f $CERT ]]; then
    # Tahap 1: hanya port 80 dengan jalur ACME (bagian sigap.conf sebelum penanda HTTPS).
    sementara=$(mktemp)
    awk '/^# --- HTTPS ---/ {exit} {print}' "$SUMBER/nginx/sigap.conf" > "$sementara"
    pasang_nginx "$sementara" "$NGINX_SITE"
    rm -f "$sementara"
    akun=(--register-unsafely-without-email)
    [[ -n $LETSENCRYPT_EMAIL ]] && akun=(-m "$LETSENCRYPT_EMAIL")
    certbot certonly --webroot -w "$ACME_ROOT" -d "$DOMAIN" --non-interactive --agree-tos --no-eff-email "${akun[@]}" \
        --deploy-hook 'nginx -t && systemctl reload nginx' \
        || fail "Let's Encrypt gagal; pastikan A record ${DOMAIN} sudah mengarah ke server ini lalu jalankan ulang skrip. Situs lain tetap berjalan."
fi
# Tahap 2: vhost lengkap dengan blok 443.
pasang_nginx "$SUMBER/nginx/sigap.conf" "$NGINX_SITE"
# Penampung default_server hanya bila belum ada default_server lain (milik SPI atau situs bawaan tidak dihapus).
default_lain=$(grep -RlsE '^[^#]*listen[^;]*default_server' /etc/nginx/sites-enabled/ /etc/nginx/conf.d/ || true)
if grep -v 'sigap-default$' <<< "$default_lain" | grep -q .; then
    [[ -L /etc/nginx/sites-enabled/sigap-default ]] || echo '    Sudah ada default_server lain; penampung SIGAP tidak dipasang.'
else
    pasang_nginx "$SUMBER/nginx/sigap-default.conf" "$NGINX_DEFAULT"
fi

step 'Worker antrean (Supervisor), cron, skrip root, dan rotasi log'
install -m 644 "$SUMBER/supervisor/sigap-antrean.conf" /etc/supervisor/conf.d/sigap-antrean.conf
supervisorctl reread > /dev/null
# Hanya grup SIGAP; program SPI tidak ikut dimuat ulang.
supervisorctl update sigap-antrean
install -m 755 "$SUMBER/pantau/cek-kesehatan.sh" /usr/local/sbin/sigap-cek-kesehatan
install -m 755 "$SUMBER/cadangan/cadangan.sh" /usr/local/sbin/sigap-cadangan
install -m 755 "$SUMBER/cadangan/uji-pemulihan.sh" /usr/local/sbin/sigap-uji-pemulihan
install -m 644 "$SUMBER/cron/sigap" /etc/cron.d/sigap
[[ -f $CONFIG_DIR/cadangan.env ]] || install -o root -g root -m 600 "$SUMBER/cadangan/cadangan.env.example" "$CONFIG_DIR/cadangan.env"
# Log Nginx SIGAP (/var/log/nginx/sigap-*.log) sudah dirotasi /etc/logrotate.d/nginx bawaan; ini log galat FPM.
cat > /etc/logrotate.d/sigap << EOF
${APP_DIR}/storage/logs/php-fpm-error.log {
    su ${APP_USER} ${APP_USER}
    weekly
    rotate 8
    missingok
    notifempty
    compress
    delaycompress
    create 0640 ${APP_USER} ${APP_USER}
}
EOF

step 'Selesai'
if ((${#WARNINGS[@]} > 0)); then
    echo 'Perlu ditindaklanjuti:'
    printf '  - %s\n' "${WARNINGS[@]}"
fi
cat << EOF

Langkah berikutnya:
  1. Lengkapi ${APP_DIR}/.env (sudo -u ${APP_USER} nano ${APP_DIR}/.env): GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET,
     GOOGLE_REDIRECT_URI=https://${DOMAIN}/panel/sso/google/callback, SIGAP_SUREL_PENGELOLA_TI.
  2. Google Admin > Gmail > SMTP relay: izinkan IP server ini (aturan yang sama dengan SPI) dan alamat
     noreply-sigap@vidatra.sch.id.
  3. Simpan salinan ${CONFIG_DIR}/lampiran.key pada pemegang kendali ganda, di luar VPS.
  4. Isi ${CONFIG_DIR}/cadangan.env (repositori restic KHUSUS SIGAP, bukan milik SPI) dan buat
     ${CONFIG_DIR}/restic.pass (root 0600, sandi berbeda dari SPI).
  5. Pemasangan pertama (migrasi, data induk unit dan kategori, build aset):
       sudo -u ${APP_USER} env SEED_DATA_INDUK=1 bash ${APP_DIR}/deploy/perbarui.sh
     Pembaruan berikutnya: sudo -u ${APP_USER} bash ${APP_DIR}/deploy/perbarui.sh
  6. sudo supervisorctl status 'sigap-antrean:*'   (kedua worker RUNNING)
  7. sudo sigap-cadangan && sudo sigap-uji-pemulihan
  8. Pasang pemantau uptime luar ke https://${DOMAIN}/kesehatan (200 = sehat).
  9. Uji tanpa jejak: buka https://${DOMAIN}/wbs lalu pastikan /var/log/nginx/sigap-access.log tidak memuat IP.
EOF
