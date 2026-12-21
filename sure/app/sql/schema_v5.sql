-- AMN SURE schema รุ่น 5 (เวอร์ชัน 2.1): โควตาวันลา + ผู้รับผิดชอบร่วมในงาน
-- ทุกคำสั่งเป็น CREATE TABLE IF NOT EXISTS — รันซ้ำได้ ไม่แตะข้อมูลเดิม
-- (คอลัมน์ผู้รับเรื่อง / Sales Co ของงาน Inspect เพิ่มด้วย PHP ใน schema_v5_apply() เพราะต้องตรวจว่ามีอยู่แล้วหรือยัง)

-- โควตาวันลารายคนต่อปี (ไม่มีแถว = ใช้โควตาเริ่มต้นของบริษัทใน sure_settings: leave_quota_default)
CREATE TABLE IF NOT EXISTS hr_leave_quotas (
  user_id CHAR(36) NOT NULL,
  year SMALLINT NOT NULL,
  type VARCHAR(100) NOT NULL,                            -- ตรงกับรายการตัวเลือก leavetype
  days DECIMAL(5,1) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  PRIMARY KEY (user_id, year, type),
  CONSTRAINT fk_quota_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ผู้รับผิดชอบร่วมของงาน (เจ้าของงานอยู่ที่ hr_tasks.user_id)
CREATE TABLE IF NOT EXISTS hr_task_members (
  task_id BIGINT NOT NULL,
  user_id CHAR(36) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (task_id, user_id),
  KEY ix_taskmem_user (user_id),
  CONSTRAINT fk_taskmem_task FOREIGN KEY (task_id) REFERENCES hr_tasks (id) ON DELETE CASCADE,
  CONSTRAINT fk_taskmem_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
