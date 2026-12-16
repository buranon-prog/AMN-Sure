-- AMN SURE รุ่น 11 (2.9): ความต้องการของลูกค้า (เครื่องมือสอง) — Sales เก็บว่าลูกค้าอยากได้เครื่องอะไร ให้บริษัทช่วยหา
-- ผู้บันทึกที่ GM แต่งตั้ง (ตั้งค่าเครื่องมือสอง) เพิ่ม/แก้/ลบได้ · ทุกคนที่เข้าสู่ระบบเห็น

CREATE TABLE IF NOT EXISTS sure_demands (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sales_name VARCHAR(120) NOT NULL,                      -- Sales ที่รับผิดชอบ (Sales ของ AMN — พิมพ์เอง)
  clinic VARCHAR(190) NOT NULL,                          -- คลินิก / โรงพยาบาลที่สนใจ
  device VARCHAR(190) NOT NULL,                          -- เครื่องที่สนใจ
  budget DECIMAL(14,2) NULL,                             -- งบประมาณ (บาท)
  conditions TEXT NULL,                                  -- เงื่อนไขเพิ่มเติม
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  KEY ix_demand_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ผู้บันทึกความต้องการลูกค้า (GM แต่งตั้ง · GM ทำได้เสมอ) — แยกจากตำแหน่งงาน Inspect จึงไม่ได้สิทธิ์งาน Inspect ไปด้วย
CREATE TABLE IF NOT EXISTS sure_demand_admins (
  user_id CHAR(36) NOT NULL PRIMARY KEY,
  created_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  CONSTRAINT fk_demandadmin_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
