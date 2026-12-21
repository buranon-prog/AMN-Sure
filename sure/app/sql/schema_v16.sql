-- AMN SURE รุ่น 16 (2.15): ตั้งค่า SURE (GM) — GM เลือกคนสำหรับงานในหมวด SURE ที่ต้องกำหนดสิทธิ์ (role)
-- role 'ma' = ผู้ดูแลนัด MA: เห็นเมนู "นัด MA" + แผน MA ในหน้าเครื่อง · GM เลือกเป็นผู้รับผิดชอบได้ · ไม่ได้เลือก = ซ่อน

CREATE TABLE IF NOT EXISTS sure_role_members (
  role VARCHAR(30) NOT NULL,
  user_id CHAR(36) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  PRIMARY KEY (role, user_id),
  KEY ix_surerole_user (user_id),
  CONSTRAINT fk_surerole_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ผู้รับผิดชอบแผน MA เดิม (2.12–2.14) ยังเห็นนัด MA ต่อ
INSERT IGNORE INTO sure_role_members (role, user_id, created_at) SELECT 'ma', owner_id, NOW(6) FROM sure_ma_plans WHERE owner_id IS NOT NULL;
INSERT IGNORE INTO sure_role_members (role, user_id, created_at) SELECT 'ma', user_id, NOW(6) FROM sure_ma_members;
