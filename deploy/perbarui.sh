#!/usr/bin/env bash
#
# SIGAP Vidatra, pembaruan di VPS bersama Folder Kerja SPI (pola update.sh SPI). Dijalankan sebagai pengguna sigap,
# tanpa sudo di dalam skrip dan tanpa reload PHP-FPM:
#
#   sudo -u sigap bash /var/www/sigap/deploy/perbarui.sh
#   sudo -u sigap env SEED_DATA_INDUK=1 bash /var/www/sigap/deploy/perbarui.sh   # pemasangan pertama saja
#
# Aplikasi masuk mode pemeliharaan selama pembaruan. Pool PHP-FPM sigap memakai opcache.validate_timestamps=1 dengan
# revalidate_freq=2, jadi kode baru terbaca paling lambat 2 detik setelah berkasnya berubah. Worker antrean
# dijalankan ulang agar tidak menjalankan kode lama. Bila satu langkah gagal, aplikasi tetap dalam mode pemeliharaan
# sampai diperbaiki.
#
# Seeder: KontenPublikSeeder setiap kali (hanya mengisi FAQ dan Kebijakan Privasi yang belum ada). UnitSeeder dan
# KategoriSeeder hanya dengan SEED_DATA_INDUK=1, karena unit dan kategori yang diganti nama atau dihapus di
# Pengaturan akan dibuat ulang oleh seeder. AkunUjiSeeder (akun uji) tidak pernah dijalankan di server.

set -euo pipefail

APP_USER=sigap
APP_DIR=/var/www/sigap
BRANCH=${BRANCH:-main}

step() { printf '\n==> %s\n' "$1"; }
fail() { printf '\nGAGAL: %s\n' "$1" >&2; exit 1; }

[[ $(id -un) == "$APP_USER" ]] || fail "Jalankan sebagai pengguna ${APP_USER}: sudo -u ${APP_USER} bash $0"
umask 027
# npm dan composer menyimpan cache di rumah sigap, bukan rumah Admin IT yang menjalankan sudo.
HOME=$(getent passwd "$APP_USER" | cut -d: -f6)
export HOME
cd "$APP_DIR"

node_major=$(node --version 2> /dev/null | sed -E 's/^v([0-9]+).*/\1/' || true)
[[ -n $node_major && $node_major -ge 20 ]] || fail 'Node.js 20 atau lebih baru dibutuhkan untuk build aset.'
git diff --quiet && git diff --cached --quiet || fail 'Ada perubahan lokal di folder aplikasi; server tidak boleh diubah langsung.'

git fetch --quiet origin "$BRANCH"
# Pemasangan pertama belum punya aset build, jadi tetap dijalankan walau kode sudah terbaru.
if [[ $(git rev-parse HEAD) == $(git rev-parse "origin/${BRANCH}") && -f public/build/manifest.json && ${FORCE:-0} != 1 && ${SEED_DATA_INDUK:-0} != 1 ]]; then
    echo "Sudah versi terbaru ($(git rev-parse --short HEAD)). FORCE=1 untuk tetap menjalankan langkah pembaruan."
    exit 0
fi

step 'Mode pemeliharaan'
php artisan down --retry=15
trap 'printf "\nPembaruan berhenti. Aplikasi tetap dalam mode pemeliharaan; perbaiki lalu jalankan php artisan up.\n" >&2' ERR

step "Kode ${BRANCH}"
git merge --ff-only --quiet "origin/${BRANCH}"
echo "    Sekarang di $(git log -1 --format='%h %s')"

step 'Dependensi dan aset'
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --quiet
npm ci --no-audit --no-fund --silent
npm run build --silent

step 'Migrasi, data referensi, dan cache'
php artisan migrate --force
if [[ ${SEED_DATA_INDUK:-0} == 1 ]]; then
    php artisan db:seed --class=UnitSeeder --force
    php artisan db:seed --class=KategoriSeeder --force
fi
php artisan db:seed --class=KontenPublikSeeder --force
php artisan optimize
php artisan filament:optimize

step 'Worker antrean memuat kode baru'
php artisan queue:restart

php artisan up
trap - ERR
echo
echo "Selesai: $(git log -1 --format='%h %s')"
