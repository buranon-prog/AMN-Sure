-- AMN SURE schema รุ่น 6 (เวอร์ชัน 2.2): ผู้รับผิดชอบงาน Inspect ประจำตำแหน่ง
-- GM ใส่คนลงตำแหน่ง (ตำแหน่งละกี่คนก็ได้) → คนในตำแหน่งทำขั้นของตัวเองได้ทุกงาน + ได้แจ้งเตือน จนกว่า GM เอาออก
CREATE TABLE IF NOT EXISTS insp_role_members (
  role VARCHAR(20) NOT NULL,                             -- receiver (ขั้น 1) | salesco (ขั้น 2) | engineer (ขั้น 3–4)
  user_id CHAR(36) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  PRIMARY KEY (role, user_id),
  KEY ix_insprole_user (user_id),
  CONSTRAINT fk_insprole_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
