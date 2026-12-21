<?php
// สร้างตาราง + ข้อมูลตั้งต้น (รายการตัวเลือกหัวข้อ 10, VAT 7%) + บัญชีผู้ใช้

/** สร้างตารางทั้งหมดจาก app/sql/schema.sql + schema_v4.sql (ระบบภายในองค์กร) + รุ่น 5 */
function install_schema(PDO $pdo): void
{
    run_sql_file($pdo, APP_DIR . '/sql/schema.sql');
    run_sql_file($pdo, APP_DIR . '/sql/schema_v4.sql');
    schema_v5_apply($pdo);
    run_sql_file($pdo, APP_DIR . '/sql/schema_v6.sql');
    run_sql_file($pdo, APP_DIR . '/sql/schema_v7.sql');
    schema_v8_apply($pdo);
    schema_v10_apply($pdo);
    run_sql_file($pdo, APP_DIR . '/sql/schema_v11.sql');
    schema_v12_apply($pdo);
    run_sql_file($pdo, APP_DIR . '/sql/schema_v13.sql');
    run_sql_file($pdo, APP_DIR . '/sql/schema_v14.sql');
    run_sql_file($pdo, APP_DIR . '/sql/schema_v15.sql');
    run_sql_file($pdo, APP_DIR . '/sql/schema_v16.sql');
}

/**
 * รุ่น 12 (2.10): ขั้น Service Engineer ก่อน Cost sheet — SE กรอกรายการอุปกรณ์ / อะไหล่ / ปรับสภาพ (ไม่มีราคา) แล้วกดส่ง
 * งานเดิมที่ส่งไปทำ Cost sheet แล้ว ข้ามขั้นนี้ (ถือว่าส่งแล้ว)
 */
function schema_v12_apply(PDO $pdo): void
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sure_inspections' AND column_name = 'se_submitted_at'");
    $st->execute();
    if ((int) $st->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE sure_inspections ADD COLUMN se_submitted_at DATETIME NULL AFTER sent_by, ADD COLUMN se_submitted_by CHAR(36) NULL AFTER se_submitted_at,
            ADD COLUMN se_note TEXT NULL AFTER se_submitted_by, ADD CONSTRAINT fk_insp_sesubmit FOREIGN KEY (se_submitted_by) REFERENCES users (id) ON DELETE SET NULL');
        $pdo->exec('UPDATE sure_inspections SET se_submitted_at = sent_at, se_submitted_by = sent_by WHERE sent_at IS NOT NULL');
    }
    run_sql_file($pdo, APP_DIR . '/sql/schema_v12.sql');
}

/**
 * รุ่น 10 (2.8): สถานะงานรายคน — ทุกคนในงาน (เจ้าของ + ผู้รับผิดชอบร่วม) กด "บันทึกงาน" (รับทราบ) แล้วกด "เสร็จแล้ว" เอง
 * งานเสร็จเมื่อทุกคนกดเสร็จครบ · ตารางวันหยุดบริษัท + ผู้ดูแลวันหยุด
 * งานเดิม: สถานะเดิมถือเป็นของทุกคนในงาน · งานที่สร้างเองถือว่ารับทราบแล้ว
 */
function schema_v10_apply(PDO $pdo): void
{
    $has = function (string $table, string $col) use ($pdo): bool {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
        $st->execute([$table, $col]);
        return (int) $st->fetchColumn() > 0;
    };
    if (!$has('hr_tasks', 'owner_ack_at')) {
        $pdo->exec('ALTER TABLE hr_tasks ADD COLUMN owner_ack_at DATETIME NULL AFTER status, ADD COLUMN owner_done_at DATETIME NULL AFTER owner_ack_at');
        $pdo->exec("UPDATE hr_tasks SET owner_ack_at = COALESCE(done_at, updated_at), owner_done_at = COALESCE(done_at, updated_at) WHERE status = 'done'");
        $pdo->exec("UPDATE hr_tasks SET owner_ack_at = updated_at WHERE status = 'doing'");
        $pdo->exec('UPDATE hr_tasks SET owner_ack_at = created_at WHERE owner_ack_at IS NULL AND created_by = user_id');
    }
    if (!$has('hr_task_members', 'ack_at')) {
        $pdo->exec('ALTER TABLE hr_task_members ADD COLUMN ack_at DATETIME NULL, ADD COLUMN done_at DATETIME NULL');
        $pdo->exec("UPDATE hr_task_members m JOIN hr_tasks t ON t.id = m.task_id SET m.ack_at = COALESCE(t.done_at, t.updated_at), m.done_at = COALESCE(t.done_at, t.updated_at) WHERE t.status = 'done'");
        $pdo->exec("UPDATE hr_task_members m JOIN hr_tasks t ON t.id = m.task_id SET m.ack_at = t.updated_at WHERE t.status = 'doing'");
        $pdo->exec('UPDATE hr_task_members m JOIN hr_tasks t ON t.id = m.task_id SET m.ack_at = m.created_at WHERE m.ack_at IS NULL AND t.created_by = m.user_id');
        $pdo->exec("UPDATE hr_tasks SET status = 'doing' WHERE status = 'todo' AND (owner_ack_at IS NOT NULL OR EXISTS (SELECT 1 FROM hr_task_members m WHERE m.task_id = hr_tasks.id AND m.ack_at IS NOT NULL))");
    }
    run_sql_file($pdo, APP_DIR . '/sql/schema_v10.sql');
}

/** รุ่น 8 (2.7): ส่งงาน Inspect ไปทำ Cost sheet เป็นขั้นแยก (sent_at / sent_by) — งานเดิมที่แนบลิงก์แล้วถือว่าส่งแล้ว */
function schema_v8_apply(PDO $pdo): void
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sure_inspections' AND column_name = 'sent_at'");
    $st->execute();
    if ((int) $st->fetchColumn() > 0) return;
    $pdo->exec('ALTER TABLE sure_inspections ADD COLUMN sent_at DATETIME NULL AFTER drive_link, ADD COLUMN sent_by CHAR(36) NULL AFTER sent_at,
        ADD KEY ix_insp_sent (sent_at), ADD CONSTRAINT fk_insp_sentby FOREIGN KEY (sent_by) REFERENCES users (id) ON DELETE SET NULL');
    $pdo->exec("UPDATE sure_inspections SET sent_at = COALESCE(updated_at, created_at) WHERE drive_link IS NOT NULL AND drive_link <> ''");
}

/** รุ่น 5 (2.1): ผู้รับเรื่อง + Sales Co ของงาน Inspect (เพิ่มคอลัมน์ ไม่แก้ข้อมูลเดิม) + ตารางโควตาวันลา / ผู้รับผิดชอบร่วม */
function schema_v5_apply(PDO $pdo): void
{
    $has = function (string $col) use ($pdo): bool {
        $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sure_inspections' AND column_name = ?");
        $st->execute([$col]);
        return (int) $st->fetchColumn() > 0;
    };
    if (!$has('receiver_id')) {
        $pdo->exec('ALTER TABLE sure_inspections ADD COLUMN receiver_id CHAR(36) NULL AFTER note,
            ADD KEY ix_insp_receiver (receiver_id), ADD CONSTRAINT fk_insp_receiver FOREIGN KEY (receiver_id) REFERENCES users (id) ON DELETE SET NULL');
        // งานเดิม: ผู้รับเรื่อง = ผู้บันทึกรับแจ้ง
        $pdo->exec('UPDATE sure_inspections i JOIN users u ON u.id = i.created_by SET i.receiver_id = i.created_by WHERE i.receiver_id IS NULL');
    }
    if (!$has('salesco_id')) {
        $pdo->exec('ALTER TABLE sure_inspections ADD COLUMN salesco_id CHAR(36) NULL AFTER receiver_id,
            ADD KEY ix_insp_salesco (salesco_id), ADD CONSTRAINT fk_insp_salesco FOREIGN KEY (salesco_id) REFERENCES users (id) ON DELETE SET NULL');
    }
    run_sql_file($pdo, APP_DIR . '/sql/schema_v5.sql');
}

/** โควตาวันลาเริ่มต้น (ต่อปี) ตามขั้นต่ำของกฎหมายแรงงาน — GM แก้ได้ที่หน้า การลา */
function leave_quota_seed(): array
{
    return ['ลากิจ' => 3, 'ลาป่วย' => 30, 'ลาพักร้อน (Holiday)' => 6];
}

function seed_v5_data(): void
{
    if (setting('leave_quota_default') === null) setting_set('leave_quota_default', json_encode(leave_quota_seed(), JSON_UNESCAPED_UNICODE));
}

function run_sql_file(PDO $pdo, string $file): void
{
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file));
    $sql = preg_replace('/\s--\s.*$/m', '', $sql);
    foreach (preg_split('/;\s*$/m', $sql) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt !== '') $pdo->exec($stmt);
    }
}

/** ค่าตั้งต้นของระบบภายในองค์กร (เวอร์ชัน 2.0): รายการตัวเลือกใหม่ + ผู้อนุมัติ cost sheet */
function seed_v4_data(): void
{
    $now = now6();
    foreach (['leavetype', 'doccat'] as $list) {
        foreach (option_seed()[$list] as $i => $v) {
            q('INSERT IGNORE INTO sure_options (list_key, value, sort, is_system, created_at, updated_at) VALUES (?, ?, ?, 0, ?, ?)', [$list, $v, ($i + 1) * 10, $now, $now]);
        }
    }
    if (setting('cost_approver_id') === null) {
        $id = val('SELECT id FROM users WHERE email = ? AND role = ? AND active = 1', [COST_APPROVER_EMAIL, ROLE_MANAGER]);
        if ($id) setting_set('cost_approver_id', $id);
    }
    cost_members_seed();
    options_reset();
}

/** 2.11: ผู้อนุมัติ Cost sheet เดิม (คนเดียว) → ผู้รับผิดชอบ Cost sheet คนแรก (เมื่อยังไม่มีใครในรายชื่อ) */
function cost_members_seed(): void
{
    try {
        if ((int) val('SELECT COUNT(*) FROM sure_cost_members') > 0) return;
    } catch (PDOException $e) {
        return; // ยังไม่มีตาราง (อัปเกรดจากรุ่นเก่ามาก — ทำตอนถึงรุ่น 13)
    }
    $id = setting('cost_approver_id');
    if ($id && val('SELECT id FROM users WHERE id = ? AND role = ? AND active = 1', [$id, ROLE_MANAGER])) {
        q('INSERT IGNORE INTO sure_cost_members (user_id, created_at, created_by) VALUES (?, ?, NULL)', [$id, now6()]);
    }
    unset($GLOBALS['__COST_MEMBERS']);
}

/** ใส่ค่าเริ่มต้นของรายการตัวเลือกและ VAT (ข้ามรายการที่มีอยู่แล้ว) */
function seed_base_data(): void
{
    $locked = option_locked();
    $now = now6();
    foreach (option_seed() as $list => $values) {
        foreach ($values as $i => $v) {
            q('INSERT IGNORE INTO sure_options (list_key, value, sort, is_system, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$list, $v, ($i + 1) * 10, in_array($v, $locked[$list] ?? [], true) ? 1 : 0, $now, $now]);
        }
    }
    if (setting('vat_rate') === null) setting_set('vat_rate', '7');
    if (setting('schema_version') === null) setting_set('schema_version', (string) SCHEMA_VERSION);
    if (setting('app_id') === null) setting_set('app_id', APP_DB_ID);
    options_reset();
    seed_v4_data();
    seed_v5_data();
}

// ---------------------------------------------------------------- ฐานข้อมูลแยกของ AMN SURE (ไม่ปนกับเว็บหลัก / ระบบอื่นบนโฮสต์เดียวกัน)

/** เครื่องหมายใน sure_settings ว่าฐานข้อมูลนี้เป็นของ AMN SURE */
const APP_DB_ID = 'amn-sure';

/** config ชี้ไปที่ฐานข้อมูลที่ไม่ใช่ของ AMN SURE → หยุดก่อนอ่าน/สร้าง/แก้ตารางใด ๆ */
class ForeignDatabaseError extends RuntimeException {}

/**
 * ตรวจก่อนติดตั้ง: ฐานข้อมูลต้องว่างเปล่า และผู้ใช้ฐานข้อมูลต้องเข้าถึงได้เฉพาะฐานข้อมูลนี้
 * (ถ้าใช้ผู้ใช้เดียวกับเว็บหลักหรือผู้ใช้หลักของ cPanel ช่องโหว่ใด ๆ ในระบบนี้จะไปถึงข้อมูลของเว็บอื่นได้) → รายการปัญหา ว่าง = ผ่าน
 */
function db_isolation_problems(PDO $pdo): array
{
    $problems = [];
    $current = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $tables = $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name LIMIT 6')->fetchAll(PDO::FETCH_COLUMN);
    if ($tables) {
        $problems[] = 'ฐานข้อมูล ' . $current . ' มีตารางอยู่แล้ว (' . implode(', ', array_slice($tables, 0, 5)) . (count($tables) > 5 ? ', …' : '') . ')'
            . ' — ต้องใช้ฐานข้อมูลใหม่ที่ว่างเปล่าสำหรับ AMN SURE เท่านั้น ห้ามใช้ร่วมกับเว็บหลักหรือระบบอื่น';
    }
    $others = [];
    foreach ($pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN) as $name) {
        if ($name === $current || in_array(strtolower($name), ['information_schema', 'performance_schema'], true)) continue;
        $others[] = $name;
    }
    if ($others) {
        $problems[] = 'ผู้ใช้ฐานข้อมูลนี้เข้าถึงฐานข้อมูลอื่นได้ด้วย (' . implode(', ', array_slice($others, 0, 5)) . (count($others) > 5 ? ', …' : '') . ')'
            . ' — สร้างผู้ใช้ฐานข้อมูลใหม่ที่ให้สิทธิ์เฉพาะฐานข้อมูล ' . $current . ' (ห้ามใช้ผู้ใช้ของเว็บหลักหรือผู้ใช้หลักของ cPanel)';
    }
    foreach ($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
        if (preg_match('/^GRANT (.+?) ON \*\.\* TO /i', $grant, $m) && strtoupper(trim($m[1])) !== 'USAGE') {
            $problems[] = 'ผู้ใช้ฐานข้อมูลนี้มีสิทธิ์ทั้งเซิร์ฟเวอร์ (' . $m[1] . ') — ใช้ผู้ใช้ที่ให้สิทธิ์เฉพาะฐานข้อมูล ' . $current;
            break;
        }
    }
    return $problems;
}

/** ทุก request: ฐานข้อมูลใน config ต้องเป็นของ AMN SURE (กันกรณีแก้ config ไปชี้ฐานข้อมูลของเว็บหลัก/ระบบอื่น) */
function db_assert_ours(): void
{
    try {
        $id = setting('app_id');
    } catch (PDOException $e) {
        $id = false; // ไม่มีตาราง sure_settings
    }
    if ($id === APP_DB_ID) return;
    if ($id === null) {
        // ติดตั้งด้วยเวอร์ชัน 1.0.0 (ยังไม่มีเครื่องหมาย): ยอมรับเมื่อมีตารางหลักของ SURE ครบ แล้วใส่เครื่องหมาย
        $n = (int) val("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('sure_customers', 'sure_sales', 'sure_costs', 'users', 'user_permissions')");
        if ($n === 5) {
            setting_set('app_id', APP_DB_ID);
            return;
        }
    }
    throw new ForeignDatabaseError('ฐานข้อมูล ' . val('SELECT DATABASE()') . ' ไม่ใช่ฐานข้อมูลของ AMN SURE');
}

/** เวอร์ชันโครงสร้างฐานข้อมูลของโค้ดนี้ (2 = ยืนยันตัวตนทางอีเมล, 3 = GM + ผู้ใช้ออนไลน์, 4 = เครื่องมือสอง + HR + แจ้งเตือน) */
const SCHEMA_VERSION = 16;

/**
 * อัปเกรดฐานข้อมูลของระบบที่ติดตั้งไว้แล้วให้ตรงกับโค้ดเวอร์ชันนี้ (รันอัตโนมัติ ครั้งเดียว)
 * v1 → v2: เพิ่ม users.activated_at + ตาราง auth_tokens · บัญชีเดิมที่มีรหัสผ่านอยู่แล้วถือว่าเปิดใช้งานแล้ว
 * v2 → v3: เพิ่ม users.is_gm + ตาราง user_sessions · ตั้งบัญชี GM_EMAIL (ถ้ามี) เป็น GM
 * v3 → v4: ตาราง Inspect / Cost sheet / HR / แจ้งเตือน / LINE (schema_v4.sql) · ผู้อนุมัติ cost sheet = COST_APPROVER_EMAIL
 */
function schema_upgrade(): void
{
    db_assert_ours();
    $v = (int) (setting('schema_version') ?? 1);
    if ($v >= SCHEMA_VERSION) return;
    if ($v < 2) {
        $has = (int) val("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'activated_at'");
        if (!$has) db()->exec('ALTER TABLE users ADD COLUMN activated_at DATETIME NULL AFTER last_login_at');
        db()->exec("CREATE TABLE IF NOT EXISTS auth_tokens (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  purpose VARCHAR(20) NOT NULL,
  secret_hash CHAR(64) NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_auth_tokens_user (user_id, purpose, created_at),
  KEY ix_auth_tokens_hash (secret_hash),
  CONSTRAINT fk_auth_tokens_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        q('UPDATE users SET activated_at = created_at WHERE activated_at IS NULL');
    }
    if ($v < 3) {
        $has = (int) val("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'is_gm'");
        if (!$has) db()->exec('ALTER TABLE users ADD COLUMN is_gm TINYINT(1) NOT NULL DEFAULT 0 AFTER role');
        db()->exec("CREATE TABLE IF NOT EXISTS user_sessions (
  id CHAR(32) NOT NULL PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  last_seen_at DATETIME NOT NULL,
  ended_at DATETIME NULL,
  end_reason VARCHAR(20) NULL,
  KEY ix_user_sessions_user (user_id, ended_at),
  KEY ix_user_sessions_seen (last_seen_at),
  CONSTRAINT fk_user_sessions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        if (!(int) val('SELECT COUNT(*) FROM users WHERE is_gm = 1')) {
            q('UPDATE users SET is_gm = 1 WHERE email = ? AND role = ?', [GM_EMAIL, ROLE_MANAGER]);
        }
    }
    if ($v < 4) {
        run_sql_file(db(), APP_DIR . '/sql/schema_v4.sql');
        seed_v4_data();
    }
    if ($v < 5) {
        schema_v5_apply(db());
        seed_v5_data();
        // สถานะงาน Inspect: การมีชื่อช่างไม่นับเป็นขั้น 3 แล้ว (ช่างกรอกนัดวัน / สภาพ = ขั้น 3) — คำนวณสถานะใหม่จากข้อมูลเดิม
        foreach (all('SELECT id FROM sure_inspections') as $r) insp_refresh_status((int) $r['id']);
    }
    if ($v < 6) {
        run_sql_file(db(), APP_DIR . '/sql/schema_v6.sql');
        // 2.1 ตั้ง "ผู้รับผิดชอบเริ่มต้น" ไว้ → ย้ายเป็นผู้รับผิดชอบประจำตำแหน่ง
        foreach (['salesco' => 'insp_default_salesco', 'engineer' => 'insp_default_engineer'] as $role => $key) {
            $uid = setting($key);
            if ($uid && val('SELECT id FROM users WHERE id = ? AND active = 1', [$uid])) {
                q('INSERT IGNORE INTO insp_role_members (role, user_id, created_at) VALUES (?, ?, ?)', [$role, $uid, now6()]);
            }
            if ($uid !== null) q('DELETE FROM sure_settings WHERE setting_key = ?', [$key]);
        }
    }
    if ($v < 7) {
        run_sql_file(db(), APP_DIR . '/sql/schema_v7.sql'); // 2.6: แจ้งเตือนบนมือถือ (Web Push)
    }
    if ($v < 8) {
        schema_v8_apply(db()); // 2.7: ส่งงาน Inspect ไป Cost sheet เป็นขั้นแยก
        foreach (all('SELECT id FROM sure_inspections') as $r) insp_refresh_status((int) $r['id']);
    }
    if ($v < 9) {
        // 2.7.1: ราคาขายที่อนุมัติใน Cost sheet = ราคารวม VAT · ราคาตั้งขายของเครื่องใน SURE (ใช้คิด GP กับต้นทุน) เก็บแบบก่อน VAT
        // → แปลงเฉพาะเครื่องที่ราคาตั้งขายยังเป็นค่าที่คัดลอกมาจาก Cost sheet (ไม่แตะราคาที่แก้เองใน SURE)
        $lp = fcol(tdef('D')['fields']['listprice'], 'listprice');
        foreach (all("SELECT i.device_id, c.approved_price FROM sure_inspections i JOIN sure_cost_sheets c ON c.inspection_id = i.id
                      WHERE i.device_id IS NOT NULL AND c.status = 'approved' AND c.approved_price IS NOT NULL") as $r) {
            q("UPDATE sure_devices SET `$lp` = ? WHERE id = ? AND `$lp` = ?", [fmt2(cost_price_ex_vat($r['approved_price'])), $r['device_id'], $r['approved_price']]);
        }
    }
    if ($v < 10) {
        schema_v10_apply(db()); // 2.8: สถานะงานรายคน + วันหยุดบริษัท
    }
    if ($v < 11) {
        run_sql_file(db(), APP_DIR . '/sql/schema_v11.sql'); // 2.9: ความต้องการของลูกค้า
    }
    if ($v < 12) {
        schema_v12_apply(db()); // 2.10: ขั้น Service Engineer ก่อน Cost sheet
    }
    if ($v < 13) {
        // 2.11: ผู้รับผิดชอบ Cost sheet หลายคน (เริ่มจากผู้อนุมัติเดิม) + ผู้กรอก Cost sheet (Service Engineer) แยกจากตำแหน่งงาน Inspect (เริ่มว่าง)
        run_sql_file(db(), APP_DIR . '/sql/schema_v13.sql');
        cost_members_seed();
    }
    if ($v < 14) {
        run_sql_file(db(), APP_DIR . '/sql/schema_v14.sql'); // 2.12: แผน MA ของเครื่อง
    }
    if ($v < 15) {
        run_sql_file(db(), APP_DIR . '/sql/schema_v15.sql'); // 2.14: ผู้รับผิดชอบร่วมของแผน MA
    }
    if ($v < 16) {
        run_sql_file(db(), APP_DIR . '/sql/schema_v16.sql'); // 2.15: ตั้งค่า SURE (GM) — ผู้ดูแลนัด MA
    }
    setting_set('schema_version', (string) SCHEMA_VERSION);
}

function valid_username(string $u): bool
{
    return (bool) preg_match('/^[a-z0-9._-]{2,60}$/', $u);
}

/** สร้างผู้ใช้ (ใช้ทั้งตัวติดตั้งและหน้าจัดการผู้ใช้) คืน id */
function create_user_raw(string $username, ?string $email, string $name, string $password, string $role, bool $canView, bool $canEdit, bool $mustChange = true): string
{
    $id = uuid();
    db_insert('users', [
        'id' => $id,
        'username' => $username,
        'email' => $email,
        'name' => $name,
        'role' => $role,
        'active' => 1,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'must_change_password' => $mustChange ? 1 : 0,
        'session_version' => 1,
        'activated_at' => now(),
    ]);
    set_user_permission($id, $canView, $canEdit);
    return $id;
}

function set_user_permission(string $userId, bool $canView, bool $canEdit, string $module = SURE_MODULE): void
{
    $now = now6();
    $uid = current_user_id();
    q('INSERT INTO user_permissions (user_id, module, can_view, can_edit, created_at, updated_at, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE can_view = VALUES(can_view), can_edit = VALUES(can_edit), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)',
        [$userId, $module, $canView ? 1 : 0, ($canView && $canEdit) ? 1 : 0, $now, $now, $uid, $uid]);
}
