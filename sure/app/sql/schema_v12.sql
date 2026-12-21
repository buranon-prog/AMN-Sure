-- AMN SURE รุ่น 12 (2.10): รายการที่ Service Engineer กรอกก่อนทำ Cost sheet (ไม่มีราคา)
-- เก็บแยกจาก sure_cost_items — Manager เริ่ม Cost sheet แล้วระบบคัดลอกไปเป็นรายการตั้งต้นให้ใส่ราคา
-- (คอลัมน์ se_submitted_at / se_submitted_by / se_note ของ sure_inspections เพิ่มใน schema_v12_apply)

CREATE TABLE IF NOT EXISTS sure_se_items (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inspection_id INT NOT NULL,
  section VARCHAR(10) NOT NULL,                          -- acc | part | refurb (หมวดเดียวกับ Cost sheet)
  sort INT NOT NULL DEFAULT 0,
  name VARCHAR(255) NOT NULL,
  spec VARCHAR(255) NULL,                                -- ยี่ห้อ/รุ่น/Part No. · Part No./รายละเอียด · รายละเอียดงาน
  qty DECIMAL(10,2) NULL,
  flag VARCHAR(30) NULL,
  contractor VARCHAR(190) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  KEY ix_seitem_insp (inspection_id, section, sort),
  CONSTRAINT fk_seitem_insp FOREIGN KEY (inspection_id) REFERENCES sure_inspections (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
