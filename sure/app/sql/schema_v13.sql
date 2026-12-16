-- AMN SURE รุ่น 13 (2.11): คนที่ GM เลือกเฉพาะงาน
-- sure_cost_members = ผู้รับผิดชอบ Cost sheet (Manager หลายคน) — เห็น / ใส่ราคา / อนุมัติ · Manager คนอื่นไม่เห็น Cost sheet (GM เห็นเสมอ)
-- sure_se_members   = ผู้กรอก Cost sheet (Service Engineer) — แยกจากตำแหน่งผู้รับผิดชอบงาน Inspect

CREATE TABLE IF NOT EXISTS sure_cost_members (
  user_id CHAR(36) NOT NULL PRIMARY KEY,
  created_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  CONSTRAINT fk_costmember_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sure_se_members (
  user_id CHAR(36) NOT NULL PRIMARY KEY,
  created_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  CONSTRAINT fk_semember_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
