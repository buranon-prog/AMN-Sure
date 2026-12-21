-- AMN SURE รุ่น 15 (2.14): ผู้รับผิดชอบร่วมของแผน MA (เช่น Sales Co ที่ประสานลูกค้ากับช่าง)
-- ได้แจ้งเตือนเหมือนผู้รับผิดชอบหลัก · ยืนยัน / เลื่อนวัน / บันทึกเข้า MA ได้ · เห็นในนัด MA ของฉัน ปฏิทิน หน้าแรก

CREATE TABLE IF NOT EXISTS sure_ma_members (
  dev VARCHAR(9) NOT NULL,
  user_id CHAR(36) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  PRIMARY KEY (dev, user_id),
  KEY ix_mamember_user (user_id),
  CONSTRAINT fk_mamember_plan FOREIGN KEY (dev) REFERENCES sure_ma_plans (dev) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_mamember_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
