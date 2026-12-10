-- AMN SURE เวอร์ชัน 2.0 — ระบบภายในองค์กร
-- ใช้ทั้งตอนติดตั้งใหม่ (ต่อจาก schema.sql) และตอนอัปเกรดจากเวอร์ชันก่อน (schema_upgrade v3 → v4) จึงเขียนเป็น IF NOT EXISTS

-- ---------------------------------------------------------------- ไฟล์แนบ (รูปเครื่องใน cost sheet, เอกสารพนักงาน)
-- ตัวไฟล์อยู่ใน storage/files (เปิดผ่านเว็บตรง ๆ ไม่ได้) — ดาวน์โหลดผ่าน controller ที่ตรวจสิทธิ์เท่านั้น
CREATE TABLE IF NOT EXISTS sure_files (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  owner_type VARCHAR(20) NOT NULL,                       -- cost | hrdoc
  owner_id VARCHAR(36) NOT NULL,
  purpose VARCHAR(30) NOT NULL,                          -- photo_device | photo_plate | document
  title VARCHAR(190) NULL,
  category VARCHAR(100) NULL,
  stored_name CHAR(32) NOT NULL,
  orig_name VARCHAR(255) NOT NULL,
  mime VARCHAR(100) NOT NULL,
  size INT NOT NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  UNIQUE KEY uq_files_stored (stored_name),
  KEY ix_files_owner (owner_type, owner_id, purpose)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- แจ้งเตือน (หน้าแรก + LINE OA)
CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  kind VARCHAR(30) NOT NULL,
  title VARCHAR(255) NOT NULL,
  body TEXT NULL,
  link VARCHAR(255) NULL,                                -- query string ภายในระบบ เช่น ?r=hr.tasks
  dedupe_key VARCHAR(120) NULL,                          -- กันแจ้งซ้ำ (เตือนงานใกล้ครบกำหนดวันละครั้ง)
  created_at DATETIME(6) NOT NULL,
  read_at DATETIME NULL,
  line_status VARCHAR(10) NULL,                          -- sent | failed | NULL = ไม่ได้ส่ง
  line_error VARCHAR(255) NULL,
  UNIQUE KEY uq_notif_dedupe (dedupe_key),
  KEY ix_notif_user (user_id, read_at, created_at),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- บัญชี LINE ของผู้ใช้ (ผูกด้วยรหัสที่ผู้ใช้ส่งเข้าแชท LINE OA)
CREATE TABLE IF NOT EXISTS line_links (
  user_id CHAR(36) NOT NULL PRIMARY KEY,
  line_user_id VARCHAR(64) NULL,
  code VARCHAR(16) NULL,
  code_expires DATETIME NULL,
  linked_at DATETIME NULL,
  UNIQUE KEY uq_line_user (line_user_id),
  UNIQUE KEY uq_line_code (code),
  CONSTRAINT fk_line_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ลายเซ็นของผู้อนุมัติ (วาดบนจอ เก็บเป็นรูป PNG แบบ data URL)
-- ไม่ได้ใช้แล้วตั้งแต่ 2.0.2 (ลายเซ็นเซ็นบน PDF ที่พิมพ์ออกมา) — คงไว้ให้โครงสร้างเหมือนกันทั้งระบบที่ติดตั้งใหม่และที่อัปเดต
CREATE TABLE IF NOT EXISTS user_signatures (
  user_id CHAR(36) NOT NULL PRIMARY KEY,
  image MEDIUMTEXT NOT NULL,
  updated_at DATETIME NOT NULL,
  CONSTRAINT fk_sig_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- เครื่องมือสอง: รับแจ้ง Inspect
CREATE TABLE IF NOT EXISTS sure_inspections (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL,                             -- SURE-INS001/2026
  year SMALLINT NOT NULL,
  seq INT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'received',
  received_date DATE NOT NULL,
  clinic VARCHAR(190) NOT NULL,
  contact_name VARCHAR(190) NULL,
  phone VARCHAR(50) NOT NULL,
  cust VARCHAR(7) NULL,
  note TEXT NULL,
  -- ข้อมูลเครื่อง (Sales Co)
  site VARCHAR(190) NULL,
  amn_no VARCHAR(50) NULL,
  serial VARCHAR(100) NULL,
  device_name VARCHAR(190) NULL,
  brand VARCHAR(100) NULL,
  model VARCHAR(100) NULL,
  year_made VARCHAR(20) NULL,
  -- ตรวจข้อมูลหลังบ้าน (Service Engineer)
  engineer_id CHAR(36) NULL,
  backend_condition TEXT NULL,
  backend_history TEXT NULL,
  visit_date DATE NULL,
  -- ตรวจหน้างาน (Service Engineer)
  onsite_date DATE NULL,
  onsite_condition TEXT NULL,
  onsite_history TEXT NULL,
  drive_link VARCHAR(500) NULL,
  cancelled_at DATETIME NULL,
  cancel_reason VARCHAR(255) NULL,
  device_id VARCHAR(9) NULL,                             -- เครื่องในตาราง D หลังรับเข้า SURE
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  UNIQUE KEY uq_insp_code (code),
  UNIQUE KEY uq_insp_seq (year, seq),
  KEY ix_insp_status (status),
  KEY ix_insp_engineer (engineer_id, visit_date),
  CONSTRAINT fk_insp_engineer FOREIGN KEY (engineer_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_insp_cust FOREIGN KEY (cust) REFERENCES sure_customers (id) ON DELETE SET NULL,
  CONSTRAINT fk_insp_device FOREIGN KEY (device_id) REFERENCES sure_devices (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Cost sheet (Manager / GM เท่านั้น) — หัวข้อตามไฟล์ Cost_Sheet_SURE.xlsx
CREATE TABLE IF NOT EXISTS sure_cost_sheets (
  inspection_id INT NOT NULL PRIMARY KEY,
  status VARCHAR(20) NOT NULL DEFAULT 'draft',           -- draft | submitted | approved
  -- 1) ข้อมูลเครื่องมือแพทย์
  device_name VARCHAR(190) NULL,
  brand VARCHAR(100) NULL,
  model VARCHAR(100) NULL,
  amn VARCHAR(50) NULL,
  serial VARCHAR(100) NULL,
  year_made VARCHAR(20) NULL,
  cond VARCHAR(30) NULL,
  source VARCHAR(190) NULL,
  assess_date DATE NULL,
  assessors VARCHAR(190) NULL,
  cond_note TEXT NULL,
  -- 2) ราคาสินค้า / ต้นทุนจัดซื้อ
  buy_est DECIMAL(14,2) NULL, buy_real DECIMAL(14,2) NULL, buy_note VARCHAR(255) NULL,
  ship_est DECIMAL(14,2) NULL, ship_real DECIMAL(14,2) NULL, ship_note VARCHAR(255) NULL,
  tax_est DECIMAL(14,2) NULL, tax_real DECIMAL(14,2) NULL, tax_note VARCHAR(255) NULL,
  -- 6) สรุปช่วงต้นทุนและราคาขายประเมิน (ส่วนที่กรอกเอง)
  labor_est DECIMAL(14,2) NULL, labor_real DECIMAL(14,2) NULL,
  other_est DECIMAL(14,2) NULL, other_real DECIMAL(14,2) NULL,
  margin_est DECIMAL(7,2) NULL, margin_real DECIMAL(7,2) NULL,
  -- 8) ผลการประเมิน
  market_low DECIMAL(14,2) NULL, market_mid DECIMAL(14,2) NULL, market_high DECIMAL(14,2) NULL,
  target_price DECIMAL(14,2) NULL,
  repair_time VARCHAR(190) NULL,
  risks VARCHAR(255) NULL,
  recommend VARCHAR(30) NULL,
  -- การอนุมัติ
  submitted_at DATETIME NULL,
  submitted_by CHAR(36) NULL,
  approved_at DATETIME NULL,
  approved_by CHAR(36) NULL,
  approved_price DECIMAL(14,2) NULL,
  approve_note VARCHAR(255) NULL,
  signature MEDIUMTEXT NULL,                             -- ไม่ได้ใช้แล้วตั้งแต่ 2.0.2 (เซ็นบนกระดาษ) · เป็น NULL เสมอ
  snapshot LONGTEXT NULL,                                -- ตัวเลขประเมินทั้งหมด ณ เวลาที่อนุมัติ (JSON)
  reject_note VARCHAR(255) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  KEY ix_cost_status (status),
  CONSTRAINT fk_cost_insp FOREIGN KEY (inspection_id) REFERENCES sure_inspections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- รายการพิมพ์เอง: 3) อุปกรณ์ที่ต้องเพิ่ม (acc) · 4) อะไหล่และงานซ่อม (part) · 5) ค่าปรับสภาพ (refurb)
CREATE TABLE IF NOT EXISTS sure_cost_items (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inspection_id INT NOT NULL,
  section VARCHAR(10) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  name VARCHAR(255) NOT NULL,
  spec VARCHAR(255) NULL,                                -- ยี่ห้อ/รุ่น/Part No. · Part No./รายละเอียด · รายละเอียดงาน
  qty DECIMAL(10,2) NULL,
  est DECIMAL(14,2) NULL,                                -- acc/part = ราคาประเมินต่อหน่วย · refurb = ราคาประเมิน
  real_amount DECIMAL(14,2) NULL,                        -- ราคาจริง (บาท) ทั้งรายการ
  flag VARCHAR(30) NULL,                                 -- สถานะ / ความจำเป็น
  contractor VARCHAR(190) NULL,                          -- refurb: ผู้รับผิดชอบ/ผู้รับจ้าง
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  KEY ix_costitem_sheet (inspection_id, section, sort),
  CONSTRAINT fk_costitem_sheet FOREIGN KEY (inspection_id) REFERENCES sure_cost_sheets (inspection_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ประวัติการส่งอนุมัติ / อนุมัติ / ตีกลับ / เปิดแก้ไขใหม่ (ไม่ลบ ไม่แก้)
CREATE TABLE IF NOT EXISTS sure_cost_log (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inspection_id INT NOT NULL,
  action VARCHAR(20) NOT NULL,
  user_id CHAR(36) NULL,
  note VARCHAR(255) NULL,
  amount DECIMAL(14,2) NULL,
  created_at DATETIME(6) NOT NULL,
  KEY ix_costlog_sheet (inspection_id, created_at),
  CONSTRAINT fk_costlog_sheet FOREIGN KEY (inspection_id) REFERENCES sure_inspections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- HR (GM เห็นทุกคน · คนอื่นเห็นเฉพาะของตัวเอง)
CREATE TABLE IF NOT EXISTS hr_profiles (
  user_id CHAR(36) NOT NULL PRIMARY KEY,
  emp_code VARCHAR(30) NULL,
  nickname VARCHAR(100) NULL,
  position VARCHAR(190) NULL,
  department VARCHAR(190) NULL,
  start_date DATE NULL,
  phone VARCHAR(50) NULL,
  emergency VARCHAR(255) NULL,
  staff_name VARCHAR(190) NULL,                          -- ชื่อในรายการ "พนักงาน" ของ SURE (ใช้ดึงยอดขาย/งานบริการเข้า KPI)
  note TEXT NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  CONSTRAINT fk_hrprof_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_history (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  event_date DATE NOT NULL,
  title VARCHAR(190) NOT NULL,
  detail TEXT NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  KEY ix_hrhist_user (user_id, event_date),
  CONSTRAINT fk_hrhist_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_leaves (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  type VARCHAR(100) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  days DECIMAL(5,1) NOT NULL,
  reason TEXT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',         -- pending | approved | rejected | cancelled
  decided_by CHAR(36) NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  KEY ix_leave_user (user_id, start_date),
  KEY ix_leave_status (status),
  CONSTRAINT fk_leave_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_tasks (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id CHAR(36) NOT NULL,                             -- ผู้รับผิดชอบงาน (created_by = ผู้สั่งงาน)
  title VARCHAR(190) NOT NULL,
  detail TEXT NULL,
  due_date DATE NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'todo',            -- todo | doing | done
  done_at DATETIME NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  KEY ix_task_user (user_id, due_date),
  KEY ix_task_due (status, due_date),
  CONSTRAINT fk_task_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hr_goals (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  period VARCHAR(7) NOT NULL,                            -- 2026 (ทั้งปี) หรือ 2026-12 (รายเดือน)
  title VARCHAR(190) NOT NULL,
  metric VARCHAR(30) NOT NULL,                           -- ตัวชี้วัดที่ดึงจากระบบ หรือ manual
  target DECIMAL(14,2) NOT NULL,
  actual_manual DECIMAL(14,2) NULL,
  unit VARCHAR(30) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  KEY ix_goal_user (user_id, period),
  CONSTRAINT fk_goal_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
