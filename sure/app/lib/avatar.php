<?php
// รูปโปรไฟล์ของพนักงาน (2.4) — เจ้าของอัปโหลดเองที่หน้า ข้อมูลพนักงาน (GM ช่วยเปลี่ยนให้ได้)
// เก็บใน sure_files (owner_type = 'avatar', owner_id = user id) · ย่อเป็นสี่เหลี่ยมจัตุรัส 400px JPEG ถ้าโฮสต์มี GD
// (เข้ารหัสรูปใหม่ = ข้อมูล EXIF เช่นพิกัด GPS ในรูปถูกตัดทิ้ง) · ทุกคนที่เข้าสู่ระบบเห็นรูปโปรไฟล์ของกันและกันได้

const AVATAR_PX = 400;

/** รูปล่าสุดของแต่ละคน [user_id => file id] (จำไว้ตลอด request) */
function avatar_map(bool $reset = false): array
{
    static $map = null;
    if ($reset) $map = null;
    if ($map === null) {
        $map = [];
        try {
            foreach (all("SELECT owner_id, MAX(id) AS fid FROM sure_files WHERE owner_type = 'avatar' GROUP BY owner_id") as $r) $map[$r['owner_id']] = (int) $r['fid'];
        } catch (PDOException $e) {
            $map = [];
        }
    }
    return $map;
}

function avatar_url(?string $uid): ?string
{
    $fid = $uid ? (avatar_map()[$uid] ?? null) : null;
    return $fid ? url('hr.avatar', ['u' => $uid, 'v' => $fid]) : null;
}

/** รูปโปรไฟล์ หรือตัวอักษรแรกของชื่อถ้ายังไม่มีรูป */
function avatar_html(?string $uid, ?string $name, string $class = ''): string
{
    $src = avatar_url($uid);
    $initial = mb_strtoupper(mb_substr(trim((string) $name), 0, 1)) ?: '?';
    return '<span class="avatar' . ($class !== '' ? ' ' . e($class) : '') . ($src ? ' has-img' : '') . '" aria-hidden="true">'
        . ($src ? '<img src="' . e($src) . '" alt="" loading="lazy" decoding="async">' : e($initial)) . '</span>';
}

/** อัปโหลด/เปลี่ยนรูปได้: เจ้าของบัญชี หรือ GM */
function avatar_can_edit(string $uid): bool
{
    return current_user_id() !== null && ($uid === current_user_id() || is_gm());
}

function avatar_save(string $uid, string $field = 'photo'): array
{
    if (!avatar_can_edit($uid)) throw new ForbiddenError('เปลี่ยนรูปโปรไฟล์ได้เฉพาะเจ้าของบัญชี');
    if (!val('SELECT id FROM users WHERE id = ?', [$uid])) throw new NotFoundError('ไม่พบผู้ใช้');
    $old = all("SELECT * FROM sure_files WHERE owner_type = 'avatar' AND owner_id = ?", [$uid]);
    $f = file_store_upload($field, 'avatar', $uid, 'avatar', true);
    avatar_square(file_path($f));
    clearstatcache();
    q('UPDATE sure_files SET size = ? WHERE id = ?', [(int) filesize(file_path($f)), $f['id']]);
    foreach ($old as $o) file_delete($o);
    avatar_map(true);
    return $f;
}

/** ใช้ใน automated test (ไฟล์จาก path แทน $_FILES) */
function avatar_save_path(string $uid, string $path, string $name): array
{
    if (!avatar_can_edit($uid)) throw new ForbiddenError('เปลี่ยนรูปโปรไฟล์ได้เฉพาะเจ้าของบัญชี');
    $old = all("SELECT * FROM sure_files WHERE owner_type = 'avatar' AND owner_id = ?", [$uid]);
    $f = file_store_path($path, $name, 'avatar', $uid, 'avatar', true);
    avatar_square(file_path($f));
    foreach ($old as $o) file_delete($o);
    avatar_map(true);
    return $f;
}

function avatar_delete(string $uid): void
{
    if (!avatar_can_edit($uid)) throw new ForbiddenError('ลบรูปโปรไฟล์ได้เฉพาะเจ้าของบัญชี');
    foreach (all("SELECT * FROM sure_files WHERE owner_type = 'avatar' AND owner_id = ?", [$uid]) as $o) file_delete($o);
    avatar_map(true);
}

/** ครอปกลางภาพเป็นสี่เหลี่ยมจัตุรัส AVATAR_PX (ไฟล์เป็น JPEG แล้วจาก image_shrink) · ไม่มี GD = ใช้ภาพเดิม (CSS ครอปให้ตอนแสดง) */
function avatar_square(string $path): void
{
    if (!function_exists('imagecreatefromjpeg') || !function_exists('imagecreatetruecolor')) return;
    $im = @imagecreatefromjpeg($path);
    if (!$im) return;
    $w = imagesx($im);
    $h = imagesy($im);
    $side = min($w, $h);
    $size = min(AVATAR_PX, $side);
    $out = imagecreatetruecolor($size, $size);
    imagecopyresampled($out, $im, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 2), $size, $size, $side, $side);
    imagejpeg($out, $path, 86);
    imagedestroy($im);
    imagedestroy($out);
}

/** ไฟล์รูปโปรไฟล์สำหรับแสดง (ทุกคนที่เข้าสู่ระบบ) */
function avatar_require(string $uid): array
{
    if (!current_user()) throw new ForbiddenError('กรุณาเข้าสู่ระบบ');
    $f = one("SELECT * FROM sure_files WHERE owner_type = 'avatar' AND owner_id = ? ORDER BY id DESC LIMIT 1", [$uid]);
    if (!$f) throw new NotFoundError('ไม่มีรูปโปรไฟล์');
    return $f;
}
