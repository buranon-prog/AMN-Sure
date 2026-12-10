-- AMN SURE schema รุ่น 7 (เวอร์ชัน 2.6): แจ้งเตือนบนมือถือ / คอม (Web Push)
-- 1 แถว = 1 เครื่อง (เบราว์เซอร์ / แอปที่เพิ่มไว้บนหน้าจอโฮม) ของผู้ใช้ 1 คน · ไม่ผูกกับ session (หลุดจากระบบแล้วยังได้รับแจ้งเตือน)
CREATE TABLE IF NOT EXISTS push_subscriptions (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  endpoint_hash CHAR(64) NOT NULL,                       -- sha256 ของ endpoint (ใช้ทำ unique)
  endpoint VARCHAR(1000) NOT NULL,                       -- ปลายทางของบริการ Web Push (Google / Apple / Mozilla / Microsoft)
  p256dh VARCHAR(100) NOT NULL,                          -- กุญแจสาธารณะของเครื่อง (base64url)
  auth VARCHAR(40) NOT NULL,                             -- auth secret ของเครื่อง (base64url)
  user_id CHAR(36) NOT NULL,
  user_agent VARCHAR(255) NULL,
  fail_count INT NOT NULL DEFAULT 0,
  last_ok_at DATETIME NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_push_endpoint (endpoint_hash),
  KEY ix_push_user (user_id),
  CONSTRAINT fk_push_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
