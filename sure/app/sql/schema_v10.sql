-- AMN SURE รุ่น 10 (2.8): วันหยุดประจำปีของบริษัท + ผู้ดูแลวันหยุดที่ GM แต่งตั้ง
-- (สถานะงานรายคน: ALTER คอลัมน์ใน schema_v10_apply ของ app/lib/seed.php)

CREATE TABLE IF NOT EXISTS hr_holidays (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  holiday_date DATE NOT NULL,
  name VARCHAR(190) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  updated_by CHAR(36) NULL,
  UNIQUE KEY ux_holiday_date (holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- พนักงานที่ GM ให้เพิ่ม/แก้วันหยุดในปฏิทินได้ (GM ทำได้เสมอ)
CREATE TABLE IF NOT EXISTS hr_holiday_admins (
  user_id CHAR(36) NOT NULL PRIMARY KEY,
  created_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL,
  CONSTRAINT fk_holadmin_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
