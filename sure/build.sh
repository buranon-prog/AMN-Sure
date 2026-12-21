#!/usr/bin/env bash
# สร้างไฟล์ zip สำหรับอัปโหลดขึ้น cPanel (แตกไฟล์ใน public_html/crmsure.amnsure.co.th)
# ไม่รวม: tests/, tools/ (ข้อมูลตัวอย่าง), app/config.php, log/session/ไฟล์แนบในเครื่อง, README.md, สคริปต์นี้
# รวม: vendor/ (ไลบรารีสร้าง PDF) — ติดตั้งด้วย tools/vendor.sh ถ้ายังไม่มี
set -euo pipefail
cd "$(dirname "$0")"
[ -f vendor/autoload.php ] || tools/vendor.sh
VERSION=$(php -r 'define("APP_DIR","app"); preg_match("/APP_VERSION\x27, \x27([^\x27]+)/", file_get_contents("app/bootstrap.php"), $m); echo $m[1];')
OUT_DIR="../dist"
OUT="$OUT_DIR/amnsure-sure-v$VERSION.zip"
mkdir -p "$OUT_DIR"
rm -f "$OUT"
STAGE=$(mktemp -d)
trap 'rm -rf "$STAGE"' EXIT
rsync -a \
  --exclude '/.htaccess' \
  --exclude 'tests/' --exclude 'tools/' --exclude 'app/config.php' --exclude 'build.sh' --exclude '.gitignore' --exclude 'README.md' \
  --exclude 'storage/logs/*' --exclude 'storage/sessions/' --exclude 'storage/files/' --exclude 'storage/tmp/' \
  --exclude 'composer.json' --exclude 'composer.lock' \
  ./ "$STAGE/"
cp storage/logs/index.html "$STAGE/storage/logs/index.html"
# .htaccess ของโฟลเดอร์หลักไม่อยู่ในไฟล์ zip (cPanel MultiPHP เก็บเวอร์ชัน PHP ไว้ในไฟล์นี้ — แตกไฟล์ทับแล้ว PHP จะเปลี่ยน)
# ส่งเป็นแม่แบบ: install.php สร้าง/ต่อท้ายให้ตอนติดตั้ง และ index.php สร้างคืนถ้าไฟล์หายไป
cp .htaccess "$STAGE/app/htaccess-root.txt"
# สิทธิ์มาตรฐานของโฮสต์: โฟลเดอร์ 755 ไฟล์ 644 (ไม่พาสิทธิ์จากเครื่องที่ build ติดไปด้วย)
find "$STAGE" -type d -exec chmod 755 {} +
find "$STAGE" -type f -exec chmod 644 {} +
(cd "$STAGE" && zip -qr -X "$OLDPWD/$OUT" . )
echo "สร้างแล้ว: $OUT ($(du -h "$OUT" | cut -f1))"
unzip -l "$OUT" | tail -1
