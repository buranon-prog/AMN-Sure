#!/usr/bin/env bash
# ติดตั้งไลบรารีสร้าง PDF (mPDF) ลงโฟลเดอร์ vendor/ แล้วตัดส่วนที่ไม่ใช้ออก (เหลือราว 10 MB)
# โฮสต์ cPanel ไม่ต้องมี composer — build.sh เรียกสคริปต์นี้แล้วใส่ vendor/ ลงไฟล์ zip ให้
# composer.json ตั้ง platform เป็น PHP 7.4 เพื่อให้ได้ไลบรารีที่รันได้ทั้ง PHP 7.4 – 8.x
set -euo pipefail
cd "$(dirname "$0")/.."
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader -q
find vendor -name .git -type d -prune -exec rm -rf {} +
# ฟอนต์: เหลือ Garuda (ไทย) + DejaVu Sans Condensed (สัญลักษณ์ ☐ ☑)
find vendor/mpdf/mpdf/ttfonts -type f ! -name 'Garuda.ttf' ! -name 'Garuda-Bold.ttf' ! -name 'DejaVuSansCondensed.ttf' ! -name 'DejaVuSansCondensed-Bold.ttf' -delete
rm -rf vendor/mpdf/mpdf/tests vendor/mpdf/mpdf/utils vendor/mpdf/mpdf/tmp vendor/setasign/fpdi/tests vendor/setasign/fpdi/local-tests vendor/setasign/fpdi/scratches vendor/setasign/fpdi/vendor-bin \
  vendor/paragonie/random_compat/tests vendor/myclabs/deep-copy/tests vendor/myclabs/deep-copy/doc vendor/psr/http-message/docs
find vendor -maxdepth 3 \( -name 'phpunit.xml*' -o -name 'phpstan*' -o -name 'phpcs.xml*' -o -name 'ruleset.xml' -o -name 'AGENTS.md' \) -delete
# เปิดผ่านเว็บตรง ๆ ไม่ได้
cat > vendor/.htaccess <<'HT'
<IfModule mod_authz_core.c>
  Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
  Order allow,deny
  Deny from all
</IfModule>
HT
du -sh vendor
