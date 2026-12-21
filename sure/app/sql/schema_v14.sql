-- AMN SURE รุ่น 14 (2.12): แผน MA ของเครื่อง — จำนวนครั้ง + วันนัดแต่ละครั้ง (ประมาณไว้ก่อน → ยืนยัน / เลื่อนกับลูกค้า) + ผู้รับผิดชอบ
-- แจ้งเตือนผู้รับผิดชอบล่วงหน้า 7 วัน · เก็บแยกจากตารางเครื่อง (ฟิลด์ของตารางเครื่องตามสเปกหัวข้อ 9 ไม่เปลี่ยน)

CREATE TABLE IF NOT EXISTS sure_ma_plans (
  dev VARCHAR(9) NOT NULL PRIMARY KEY,                   -- รหัสเครื่อง
  ma_from DATE NOT NULL,                                 -- เริ่มสัญญา MA
  ma_to DATE NOT NULL,                                   -- MA ถึงวันที่
  visits INT NOT NULL,                                   -- MA ทั้งหมดกี่ครั้ง
  owner_id CHAR(36) NULL,                                -- ผู้รับผิดชอบ (ได้แจ้งเตือน)
  note VARCHAR(255) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  KEY ix_maplan_owner (owner_id),
  CONSTRAINT fk_maplan_dev FOREIGN KEY (dev) REFERENCES sure_devices (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_maplan_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sure_ma_visits (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  dev VARCHAR(9) NOT NULL,
  seq INT NOT NULL,                                      -- ครั้งที่
  plan_date DATE NOT NULL,                               -- วันนัด (ปัจจุบัน)
  est_date DATE NOT NULL,                                -- วันที่ระบบประมาณไว้ตอนวางแผน
  confirmed TINYINT(1) NOT NULL DEFAULT 0,               -- ยืนยันวันกับลูกค้าแล้ว
  moved INT NOT NULL DEFAULT 0,                          -- เลื่อนไปแล้วกี่ครั้ง
  done_date DATE NULL,                                   -- เข้า MA แล้ว
  note VARCHAR(255) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  UNIQUE KEY ux_ma_visit (dev, seq),
  KEY ix_ma_date (plan_date),
  CONSTRAINT fk_mavisit_plan FOREIGN KEY (dev) REFERENCES sure_ma_plans (dev) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
