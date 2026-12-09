<?php
// ไฟล์แนบ: รูปเครื่องใน cost sheet และเอกสารพนักงาน
// ตัวไฟล์เก็บใน storage/files/<ชื่อสุ่ม> (โฟลเดอร์ storage เปิดผ่านเว็บไม่ได้) — ส่งให้ผู้ใช้ผ่าน file_send() หลังตรวจสิทธิ์แล้วเท่านั้น

const FILE_MAX_BYTES = 10 * 1024 * 1024;
const FILE_IMAGE_MAX_PX = 1600;

function files_dir(): string
{
    $dir = STORAGE_DIR . '/files';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    return $dir;
}

function file_path(array $f): string
{
    return files_dir() . '/' . $f['stored_name'];
}

/** ชนิดไฟล์ที่รับ [mime => นามสกุล] */
function file_allowed_types(bool $imagesOnly): array
{
    $img = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if ($imagesOnly) return $img;
    return $img + [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/zip' => 'zip',
    ];
}

function file_detect_mime(string $path, string $origName): string
{
    $mime = '';
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string) finfo_file($fi, $path);
        finfo_close($fi);
    } elseif (($info = @getimagesize($path)) !== false) {
        $mime = $info['mime'];
    }
    // ไฟล์ Office รุ่นใหม่เป็น zip — finfo บางเครื่องตอบ application/zip
    if ($mime === 'application/zip' || $mime === 'application/octet-stream') {
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $office = ['docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        if (isset($office[$ext])) $mime = $office[$ext];
    }
    return $mime;
}

/**
 * รับไฟล์จาก $_FILES[$field] แล้วบันทึก คืนแถว sure_files
 * รูปภาพถูกย่อให้ด้านยาวไม่เกิน 1600px และแปลงเป็น JPEG (ถ้าโฮสต์มี GD) เพื่อให้ PDF ไม่ใหญ่เกิน
 */
function file_store_upload(string $field, string $ownerType, string $ownerId, string $purpose, bool $imagesOnly, array $meta = []): array
{
    $up = $_FILES[$field] ?? null;
    if (!$up || ($up['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new AppError('กรุณาเลือกไฟล์');
    if ($up['error'] === UPLOAD_ERR_INI_SIZE || $up['error'] === UPLOAD_ERR_FORM_SIZE) throw new AppError('ไฟล์ใหญ่เกินกำหนดของโฮสต์');
    if ($up['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) throw new AppError('อัปโหลดไฟล์ไม่สำเร็จ กรุณาลองใหม่');
    return file_store_path($up['tmp_name'], (string) $up['name'], $ownerType, $ownerId, $purpose, $imagesOnly, $meta, true);
}

/** บันทึกไฟล์จาก path (ใช้กับไฟล์อัปโหลด และใน automated test) */
function file_store_path(string $tmp, string $origName, string $ownerType, string $ownerId, string $purpose, bool $imagesOnly, array $meta = [], bool $uploaded = false): array
{
    $size = (int) filesize($tmp);
    if ($size <= 0) throw new AppError('ไฟล์ว่างเปล่า');
    if ($size > FILE_MAX_BYTES) throw new AppError('ไฟล์ใหญ่เกิน 10 MB');
    $mime = file_detect_mime($tmp, $origName);
    $types = file_allowed_types($imagesOnly);
    if (!isset($types[$mime])) {
        throw new AppError($imagesOnly ? 'รับเฉพาะรูปภาพ JPG / PNG / WEBP' : 'ชนิดไฟล์นี้อัปโหลดไม่ได้ (รับ PDF, รูปภาพ, Word, Excel, ZIP)');
    }
    $stored = bin2hex(random_bytes(16));
    $dest = files_dir() . '/' . $stored;
    if (strpos($mime, 'image/') === 0 && image_shrink($tmp, $dest, $mime)) {
        $mime = 'image/jpeg';
        $size = (int) filesize($dest);
        $origName = preg_replace('/\.[A-Za-z0-9]+$/', '', $origName) . '.jpg';
    } else {
        $ok = $uploaded ? move_uploaded_file($tmp, $dest) : copy($tmp, $dest);
        if (!$ok) throw new AppError('บันทึกไฟล์ไม่ได้ — ตรวจสิทธิ์เขียนโฟลเดอร์ storage');
    }
    @chmod($dest, 0640);
    $id = db_insert('sure_files', [
        'owner_type' => $ownerType, 'owner_id' => $ownerId, 'purpose' => $purpose,
        'title' => $meta['title'] ?? null, 'category' => $meta['category'] ?? null,
        'stored_name' => $stored, 'orig_name' => mb_substr(basename(str_replace('\\', '/', $origName)), 0, 255), 'mime' => $mime, 'size' => $size,
    ]);
    return one('SELECT * FROM sure_files WHERE id = ?', [$id]);
}

/** ย่อรูปเป็น JPEG ด้านยาวไม่เกิน FILE_IMAGE_MAX_PX · คืน false ถ้าโฮสต์ไม่มี GD หรืออ่านรูปไม่ได้ */
function image_shrink(string $src, string $dest, string $mime): bool
{
    if (!function_exists('imagecreatetruecolor')) return false;
    $loader = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'][$mime] ?? null;
    if (!$loader || !function_exists($loader)) return false;
    $im = @$loader($src);
    if (!$im) return false;
    $w = imagesx($im);
    $h = imagesy($im);
    $scale = min(1, FILE_IMAGE_MAX_PX / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = imagejpeg($out, $dest, 85);
    imagedestroy($im);
    imagedestroy($out);
    return $ok;
}

function file_find(int $id): ?array
{
    return one('SELECT * FROM sure_files WHERE id = ?', [$id]);
}

function file_delete(array $f): void
{
    q('DELETE FROM sure_files WHERE id = ?', [$f['id']]);
    @unlink(file_path($f));
}

/** ส่งไฟล์ให้เบราว์เซอร์ (เรียกหลังตรวจสิทธิ์แล้วเท่านั้น) · $inline = แสดงในเบราว์เซอร์ (รูปภาพ / PDF) */
function file_send(array $f, bool $inline = false, int $cacheSeconds = 0, ?string $downloadName = null): void
{
    $path = file_path($f);
    if (!is_file($path)) throw new NotFoundError('ไม่พบไฟล์');
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . $f['mime']);
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    // ไฟล์ที่ผู้ใช้อัปโหลด: กันสคริปต์ด้วย CSP sandbox — ยกเว้น PDF ที่เปิดดูในเบราว์เซอร์ (Chrome / Safari ไม่ยอมแสดง PDF ในหน้าที่ถูก sandbox)
    if ($inline && $f['mime'] === 'application/pdf') header_remove('Content-Security-Policy');
    else header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
    $name = $downloadName ?? $f['orig_name'];
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    header('Cache-Control: ' . ($cacheSeconds > 0 ? 'private, max-age=' . $cacheSeconds : 'private, no-store'));
    readfile($path);
    exit;
}

function human_size(int $bytes): string
{
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 1) . ' MB';
    return number_format(max(1, (int) round($bytes / 1024))) . ' KB';
}
