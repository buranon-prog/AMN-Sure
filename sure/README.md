# AMN SURE — ลูกค้า · สาขา · เครื่อง · การขาย · บริการ (+ เครื่องมือสอง · HR · LINE)

ระบบตามสเปก `SURE-ClaudeCode-Prompt.md` สร้างเป็น **PHP + MySQL** เพื่อวางบน cPanel subdomain `crmsure.amnsure.co.th`
วิธีติดตั้ง/อัปเดตบนโฮสต์: [`INSTALL-TH.md`](./INSTALL-TH.md)

**เวอร์ชัน 2.0** เพิ่มงานภายในองค์กร (schema รุ่น 4 — `app/sql/schema_v4.sql`):
- **งาน Inspect** เครื่องมือสอง `SURE-INS###/ปี` 4 ขั้น (รับเรื่อง → ข้อมูลเครื่อง → ตรวจหลังบ้าน → ตรวจหน้างาน) · สิทธิ์โมดูล `INSPECT` แยกจาก `SURE`
- **Cost sheet** ตามแบบ `Cost_Sheet_SURE.xlsx` ครบทุกหัวข้อ (ประเมิน vs จริง) → กดอนุมัติในระบบ (ใส่ราคาขาย) → PDF (mPDF, ฟอนต์ Garuda) รายเครื่อง/รวม/ZIP มีช่องลงชื่อ → พิมพ์ให้ผู้บริหารเซ็นแล้ว**อัปโหลดเอกสารที่เซ็นกลับ** (`sure_files` purpose `signed`) → สร้างเครื่อง + ต้นทุนใน SURE — Manager เท่านั้น
  (2.0.2 เลิกวาดลายเซ็นบนจอ: ตาราง `user_signatures` / คอลัมน์ `signature` คงไว้แต่ไม่ใช้)
- **HR**: ข้อมูลพนักงาน ตำแหน่ง ประวัติ เอกสาร · การลา (GM อนุมัติ) · งาน & ปฏิทินรายคน · Dashboard รายเดือน/ปี + Goal/KPI · ทุกคนเห็นของตัวเอง GM เห็นทุกคน
- **แจ้งเตือน**: ตาราง `notifications` (หน้าแรก + กระดิ่ง) + `cron.php` รายวัน + LINE Messaging API ของ OA บริษัท (`line-webhook.php` ผูกบัญชีด้วยรหัส)
  — **LINE พักไว้**: เปิดด้วย `'line_oa' => true` ใน `app/config.php` (`line_feature()`) · ปิด = ไม่มีเมนู/การ์ด, webhook 404, ไม่ส่งออก
- **2.1 (schema รุ่น 5 — `app/sql/schema_v5.sql` + `schema_v5_apply()`)**: คอลัมน์ผู้ลงงาน Inspect (`receiver_id` / `salesco_id` / `engineer_id`) ·
  โควตาวันลา (`hr_leave_quotas` + `leave_quota_default` ใน `sure_settings`, `hr_leave_balance()`) · ผู้รับผิดชอบร่วม (`hr_task_members`) ·
  อัปเดตอัตโนมัติ `?r=live` (`app/lib/live.php`: แจ้งเตือนใหม่ + รหัสความเปลี่ยนแปลงของหน้า) — คำขอแบบนี้และการโหลดหน้าใหม่อัตโนมัติ (`&_live=1`) ตั้ง `$GLOBALS['__PASSIVE']` จึงไม่ยืดเวลา idle
- **2.2 (schema รุ่น 6 — `app/sql/schema_v6.sql`)**: ผู้รับผิดชอบงาน Inspect **ประจำตำแหน่ง** `insp_role_members` (receiver / salesco / engineer, หลายคนต่อตำแหน่ง, GM ตั้งด้วย `insp_set_roles()`) —
  คนในตำแหน่งใดก็ได้ `can_view_inspect()` = `can_edit_inspect()` (2.2.1: ไม่แบ่งขั้น กรอกได้ทุกขั้น) และแจ้งเตือนตามตำแหน่ง (`insp_notify_role()`) จนกว่าจะถูกเอาออก ·
  คนที่ไม่อยู่ในตำแหน่ง (2.3.2) เห็นแค่แคตตาล็อกเครื่อง `insp_catalog()` (เลือกเฉพาะคอลัมน์ code / device_name / brand / model / year_made ของงาน `INSP_DONE_STATUSES` ที่ยังไม่ขาย) · รายละเอียดงาน `insp_require_visible()` เฉพาะผู้รับผิดชอบ — สิทธิ์โมดูล `INSPECT` ใน `user_permissions` เลิกใช้ (แถวเดิมคงไว้ ไม่มีผล) · ค่า `insp_default_*` ของ 2.1 ย้ายเป็นตำแหน่งตอนอัปเกรด ·
  Manager ลบงานที่ลงผิดได้ `insp_delete()` (ลบงานล่าสุดของปี → รหัสกลับมาใช้ เพราะรหัสถัดไป = MAX(seq)+1)
- **2.3**: หน้าตาใหม่ (โทนเดียวกับหน้าเข้าสู่ระบบ, ไอคอนเมนูเป็น SVG sprite ใน `layout.php`, ฟอนต์ IBM Plex Sans Thai ใน `assets/fonts/` — SIL OFL 1.1, `assets/fonts/OFL.txt`) · ตัดข้อความอธิบายที่ยาวเกิน · ไม่เปลี่ยนฐานข้อมูล
- **2.4**: รูปโปรไฟล์ `app/lib/avatar.php` (sure_files owner_type `avatar`, ครอปสี่เหลี่ยม 400px ด้วย GD = ตัด EXIF, `avatar_html()` ใช้ทั่วระบบ, route `hr.avatar` เก็บแคช 1 วันตาม `?v=file id`) · แบนเนอร์หน้าแรก ไอคอนแจ้งเตือน (`notif_icon()`), แถบเมนูล่างบนมือถือ · ไม่เปลี่ยนฐานข้อมูล
- **2.4.1**: Manager / GM ไม่อยู่ในระบบ HR — `hr_people()` / ภาพรวมพนักงาน / ใบลา เฉพาะ role EMPLOYEE · `hr_require_staff()` กันการตั้งโควตา / KPI / ประวัติ / เอกสาร / ยื่นใบลาของ Manager · สั่งงานยังใช้ `hr_member_options()` (ทุกคน)
- **2.5**: ปุ่มลัดหน้าแรก · `tr[data-href]` กดทั้งแถว · `table.cards` + `td[data-label]` เป็นการ์ดบนมือถือ · ตัวกรองพับ (`data-filter-toggle`) · flash หายเอง / ปุ่ม loading / `/` โฟกัสค้นหา (app.js) · แก้ตัวกรองสถานะ Inspect "ทั้งหมด" (`status=all`)
- **2.15 (schema รุ่น 16 — `app/sql/schema_v16.sql`)**: ตั้งค่า SURE (GM) `?r=settings.sure` — `app/lib/sure_roles.php`: ตาราง `sure_role_members (role, user_id)` + `SURE_ROLES` (เพิ่ม role ใหม่ได้โดยไม่เปลี่ยนฐานข้อมูล) · `sure_role_save()` (GM เท่านั้น) ·
  role `ma`: `can_ma()` = GM + ผู้ดูแลนัด MA — คุมเมนู / หน้า `ma` / การ์ดแผน MA ใน `t_edit` / หน้าแรก / ปฏิทิน · `ma_staff_options()` = ตัวเลือกผู้รับผิดชอบ · `ma_plan_save()` เปลี่ยนผู้รับผิดชอบได้เฉพาะ GM ·
  `ma_unassign()` ถอดคนที่เอาออกจากทุกแผน · ไม่มีผู้รับผิดชอบ → แจ้ง GM (`ma_gm_ids()`) · อัปเกรดใส่ผู้รับผิดชอบแผนเดิมเป็นผู้ดูแลนัด MA
- **2.14 (schema รุ่น 15 — `app/sql/schema_v15.sql`)**: `sure_ma_members` (ผู้รับผิดชอบร่วมของแผน MA, FK ไป `sure_ma_plans` / `users` CASCADE) — `ma_members()`, `ma_people()` (หลัก + ร่วม), `ma_person_sql()` ·
  `ma_can_visit()` / `ma_upcoming()` / `ma_between()` / `ma_cron()` / `ma_is_owner()` / `c_ma_index` ใช้ทุกคนในแผน · `ma_plan_save()` รับ `members[]` (ตรวจกับ `hr_member_options()`, ตัดผู้รับผิดชอบหลักออก) แจ้งเฉพาะคนที่เพิ่งถูกเลือก · `ma_visit_move()` แจ้งทุกคนยกเว้นคนเลื่อน
- **2.13** (ไม่เปลี่ยนฐานข้อมูล): ดีไซน์เดียวกันทั้งคอมพิวเตอร์และแอป — `layout.php` ใส่ไอคอนเมนูให้ `.page-head` แรกของหน้า (`has-ic` / `.ph-ic`) · ส่วน CSS "2.13" (โทเคน `--r-card` / `--grad-brand` / `--grad-deep`) ·
  `rec_badges()` (ป้ายสถานะ ใช้ร่วมหน้าดูข้อมูล + การ์ดมือถือ) · `table/list`, `inspect/list`, `cost/list` มี `ul.m-list` (มือถือ) คู่กับตาราง `.list-wrap` (คอมพิวเตอร์) · ตัวกรอง SURE `form.filters.fold` (`open` เมื่อมีตัวกรอง) · ปฏิทิน `.cal-agenda` + `details.ev-more`
- **2.12 (schema รุ่น 14 — `app/sql/schema_v14.sql`)**: แผน MA `app/lib/ma.php` + `app/controllers/ma.php` — `sure_ma_plans` (PK = รหัสเครื่อง, `ma_from` / `ma_to` / `visits` / `owner_id`) · `sure_ma_visits` (`seq`, `plan_date`, `est_date` = วันที่ประมาณ, `confirmed`, `moved`, `done_date`) ·
  `ma_estimate()` เว้นระยะเท่า ๆ กัน · `ma_plan_save()` คงวันของครั้งที่เข้าแล้ว / ยืนยันแล้ว · `ma_visit_move()` เปลี่ยนวันต้อง `confirmed=1` · `ma_cron()` (ใน `cron_daily()`) แจ้งเมื่อเหลือ ≤ `MA_REMIND_DAYS` (7) วัน กันแจ้งซ้ำด้วย dedupe `ma:id:plan_date:uid` ·
  สิทธิ์: วางแผน = `can_edit_sure()` · ยืนยัน/เลื่อน/เข้าแล้ว = `ma_can_visit()` (แก้ SURE ได้ หรือผู้รับผิดชอบ) · หน้า `?r=ma` (นัดของฉัน / ทุกเครื่อง) · ปฏิทิน `hr_calendar()` event `ma` ·
  ตาราง SURE: `t_edit()` แสดง `table/view` (หน้าดูข้อมูล: `view_value_html()`, `rec_quick_actions()`, `rec_related()`) — ฟอร์มเมื่อ `&mode=edit` และแก้ได้ · ค้นหาทุกอย่าง `?r=search&q=` (`global_search()` + `search/all`) · แผ่นค้นหา `#search-sheet` (app.js `data-search-open`) ·
  `viewport-fit=cover` + `env(safe-area-inset-*)` (แอปบนหน้าจอโฮม iPhone) · `hr_leave_delete()` (GM) · ตัวกรองพับเฉพาะฟอร์มที่มี `data-filter-toggle`
- **2.11 (schema รุ่น 13 — `app/sql/schema_v13.sql`)**: `sure_cost_members` (Manager หลายคน, `cost_members()` / `cost_members_set()`, ตั้งต้นจาก setting `cost_approver_id` ด้วย `cost_members_seed()`) — `can_cost()` / `require_cost()` แทน `require_manager()` ในทุกส่วนของ Cost sheet, `is_cost_approver()` = `can_cost()`, แจ้งเตือนผ่าน `notify_cost_people()` ·
  `sure_se_members` (`se_members()` / `se_members_set()`) — `can_se_cost()` = ผู้กรอกที่เลือก + `can_cost()` (ไม่ใช้ตำแหน่ง engineer ของงาน Inspect แล้ว) · ตาราง T: เลือกลิงก์ Cost sheet ได้เฉพาะ `can_cost()`
- **2.10 (schema รุ่น 12 — `schema_v12_apply()` + `app/sql/schema_v12.sql`)**: ขั้น Service Engineer ก่อน Cost sheet — สถานะ Inspect ใหม่ `se` (ส่งแล้ว ยังไม่มี `se_submitted_at`) ·
  `app/lib/secost.php` + หน้า `?r=secost` (`can_se_cost()` = ตำแหน่ง engineer + Manager): รายการเก็บใน `sure_se_items` (ไม่มีคอลัมน์ราคา, FK ไป `sure_inspections`) · `se_submit()` แจ้ง Manager ·
  `cost_start()` ต้องผ่านขั้น SE แล้วคัดลอกรายการด้วย `se_copy_to_cost()` (ราคาว่าง · ไม่มีงานปรับสภาพ → ใส่รายการเริ่มต้น) · งานที่ส่งแล้วก่อนอัปเกรด `se_submitted_at = sent_at` (ข้ามขั้นนี้)
- **2.9 (schema รุ่น 11 — `app/sql/schema_v11.sql`)**: `remember_after_login()` จำเฉพาะการเปิดหน้า (`Sec-Fetch-Dest: document` / `Accept` ไม่ใช่รูป) และ `after_login_target_ok()` ตัดรูปโปรไฟล์ / ไฟล์ / PDF / export / `&dl=1` (เดิมรูปโปรไฟล์ที่หน้าเก่าโหลดตอนหลุดจากระบบ จำทับหน้าที่เปิด) ·
  ความต้องการลูกค้า `app/lib/demand.php` (`sure_demands`, ผู้บันทึก `sure_demand_admins` แยกจาก `insp_role_members` จึงไม่ได้สิทธิ์ Inspect, หน้า `?r=demand` ทุกคนเห็น, `can_manage_demands()` = ผู้บันทึก + GM)
- **2.8 (schema รุ่น 10 — `schema_v10_apply()` + `app/sql/schema_v10.sql`)**: cookie ของ session มีอายุ = `session_idle_minutes()` (`session_cookie_seconds()`) ต่ออายุทุก 5 นาทีที่ใช้งาน (`session_cookie_refresh()`) — iOS ลบ cookie ชั่วคราวเมื่อปิดแอป ·
  จดจำเครื่อง 30 วัน (`auth_tokens` purpose `device`, cookie `__Host-AMNSURETD` = `id.secret`, HMAC ผูก `session_version` → รีเซ็ตรหัส / ปิดบัญชี / GM สั่งออกทุกเครื่องยกเลิกเอง, `trusted_devices_revoke()` ทุกจุดที่เพิ่ม session_version + GM kick, สูงสุด 10 เครื่องต่อคน) — ข้ามเฉพาะรหัสทางอีเมล รหัสผ่านยังต้องใส่ ·
  `logout_fresh()` เริ่ม session ใหม่หลังระบบให้ออกเอง (หน้าเข้าสู่ระบบถัดไปมี CSRF ที่ใช้ได้ + จำหน้าเดิมได้) ·
  งาน: สถานะรายคน `hr_tasks.owner_ack_at/owner_done_at` + `hr_task_members.ack_at/done_at`, `hr_task_mark()` (ack / done / undo), `hr_tasks.status` = สถานะรวม (`hr_task_refresh()`: ทุกคนเสร็จ = done), metrics นับรายคน ·
  `cron_daily()`: `due_today` + `holiday_tomorrow` และแจ้งเฉพาะคนที่ยังไม่เสร็จ · `cron_web_tick()` ทำงานรายวันจากหน้าเว็บ (ครั้งแรกของวันหลัง 07:00, จองด้วย `sure_settings.cron_web_day`) ·
  วันหยุด `hr_holidays` + `hr_holiday_admins` (`can_manage_holidays()`, หน้า `hr.holidays`), `weekdays_between()` ไม่นับวันหยุด
- **2.7.1**: `approved_price` = ราคารวม VAT (`cost_price_ex_vat()` ใช้คิดกำไร / ราคาตั้งขาย D ก่อน VAT, schema รุ่น 9 แปลง listprice ที่คัดลอกจาก Cost sheet) · แคตตาล็อกใช้ราคาที่อนุมัติตรง ๆ · `a[data-download]` บน iOS / แอปหน้าจอโฮม: fetch แล้ว `navigator.share({files})` (แชร์ไม่ได้ → เปิด inline แท็บใหม่) · `file_send(..., $downloadName)`
- **2.7**: งาน Inspect ขั้น 4 แยก "บันทึก" กับ "ส่งไปทำ Cost sheet" (`sent_at` / `sent_by`, schema รุ่น 8, `insp_send()` ต้องกรอก `INSP_STEP4_FIELDS` ครบ, สถานะใหม่ `onsite`) · `is_cost_approver()` รวม GM · แคตตาล็อกแสดงราคารวม VAT · PDF ใช้ฟอนต์ `app/fonts/IBMPlexSansThai-*.ttf` (แปลงจาก WOFF ของ @ibm/plex-sans-thai, ล้าง lookup flag UseMarkFilteringSet ที่ mPDF ไม่รองรับ) + `use_kwt` + footer เลขหน้า + ลายเซ็นผู้อนุมัติ 2 คน · HR `inspections_done` นับตาม `sent_at`
- **2.6**: Web Push (`app/lib/push.php`: RFC 8291 aes128gcm + VAPID ES256 ด้วย openssl ล้วน, PHP 7.4+, ตาราง `push_subscriptions` schema รุ่น 7, ส่งหลังตอบหน้าเว็บผ่าน shutdown + `fastcgi_finish_request`, ปลายทาง allowlist กัน SSRF, `config['push_test_hosts']` สำหรับ test) · `sw.js` + `manifest.webmanifest` + `assets/icons/*` (`pwa_head()`) · `notifications.go` + กลับหน้าเดิมหลังเข้าสู่ระบบ (`remember_after_login`) · HSTS
  · Inspect: ผู้รับผิดชอบล็อกหลังครบ 4 ขั้น (`insp_locked`) · `insp_delete` = GM + `insp_renumber_after` · Cost sheet ล็อกเมื่อมีเอกสารเซ็น (`cost_is_signed`, เลิก `cost_reopen`) · PDF หลังเซ็น = เอกสารที่เซ็น (`cost_pdf_add_signed` ผ่าน FPDI) · ต้นทุนเครื่องลิงก์ Cost sheet (`cost_save_device_cost`)
  · แคตตาล็อก `?r=catalog` ทุกคน + ราคาเบื้องต้น · HR: Manager กลับมาในหน้า HR แต่ไม่นับ KPI / วันลา (`hr_staff_people`) · ไอคอน duotone
  · test: `tests/push_sink.php` (บริการ Web Push จำลอง — `SURE_PUSH_SINK`, `SURE_PUSH_SINK_DIR`)
- **2.5.1**: `cost.pdf` / `cost.pdf_all` เปิดแบบ inline เป็นค่าเริ่มต้น (`&dl=1` = attachment) และไม่ส่ง CSP กับ PDF (iPad / แอป LINE ดาวน์โหลดไฟล์แนบไม่ได้, Chrome/Safari ไม่แสดง PDF ที่ถูก CSP sandbox) · `file_send()` ไม่ใส่ sandbox ให้ PDF แบบเปิดดู · กดแถวไม่ทำงานในช่องที่มีปุ่ม
- session ไม่ใช้งาน 2 ชั่วโมงหลุด (เก็บไฟล์ session ใน `storage/sessions` ไม่ให้ GC กลางของ cPanel ลบก่อนเวลา)

## โครงสร้าง

```
sure/
  index.php                 front controller: ?r=module.action (GET → c_x_y / POST → c_x_post_y + ตรวจ CSRF)
  install.php               ตัวติดตั้งผ่านเว็บ (สร้างตาราง + ตัวเลือกหัวข้อ 10 + VAT 7% + Manager คนแรก)
  app/sql/schema.sql        ตารางธุรกิจ 8 ตาราง + sure_options/sure_settings + users/user_permissions/login_attempts
  app/lib/fields.php        ทะเบียนฟิลด์ทุกตาราง (ลำดับ + label ตรงหัวข้อ 9) · ตัวเลือกหัวข้อ 10 · 77 จังหวัด → 7 ภาค
  app/lib/compute.php       ฟิลด์อัตโนมัติทั้งหมดในหัวข้อ 6 (คำนวณตอนอ่าน ไม่เก็บในฐานข้อมูล)
  app/lib/records.php       เพิ่ม/แก้/ลบ + validation หัวข้อ 4–5 + รหัสถัดไป
  app/lib/perm.php          สิทธิ์ MANAGER / EMPLOYEE (canView, canEdit ของโมดูล SURE)
  app/lib/twofactor.php     เปิดใช้งานด้วยลิงก์ในอีเมล + รหัสยืนยัน 6 หลักทางอีเมลทุกครั้งที่เข้าสู่ระบบ
  app/lib/sessions.php      การเข้าสู่ระบบแต่ละเครื่อง (ผู้ใช้ออนไลน์) + คำสั่งของ GM
  app/lib/mailer.php        ส่งอีเมล: SMTP (SSL/STARTTLS, ไม่ต้องติดตั้ง library) · PHP mail() · ไฟล์ (dev/test)
  app/sql/schema_v4.sql     (2.0) ไฟล์แนบ, แจ้งเตือน, LINE, Inspect, Cost sheet, HR
  app/lib/inspect.php       (2.0) งาน Inspect: รหัส SURE-INS###/ปี, 4 ขั้น, สถานะ, มอบหมายช่าง
  app/lib/cost.php          (2.0) Cost sheet: สูตรคำนวณ (cost_calc), อนุมัติ/ตีกลับ/เปิดใหม่, เอกสารที่เซ็นแล้ว, PDF, รับเข้า SURE
  app/lib/hr.php            (2.0) ข้อมูลพนักงาน, เอกสาร, การลา, งาน, ปฏิทิน, ตัวเลข Dashboard, Goal/KPI
  app/lib/notify.php        (2.0) แจ้งเตือนในระบบ + ส่งต่อ LINE · cron_daily()
  app/lib/line.php          (2.0) LINE Messaging API (push/reply, ตรวจลายเซ็น webhook, รหัสผูกบัญชี)
  app/lib/files.php         (2.0) ไฟล์แนบ: ตรวจชนิดไฟล์, ย่อรูป, เก็บชื่อสุ่มใน storage/files, ส่งไฟล์หลังตรวจสิทธิ์
  line-webhook.php          (2.0) webhook ของ LINE OA — ตอบเฉพาะรหัสผูกบัญชี SURE-xxxxxx
  cron.php                  (2.0) งานรายวันจาก cPanel Cron Jobs (CLI เท่านั้น)
  vendor/                   (2.0) mPDF — สร้างด้วย tools/vendor.sh (ไม่อยู่ใน git, build.sh ใส่ลง zip ให้)
  app/controllers/table.php รายการ + ฟอร์มของ C B A D S P V T (ค้นหา/กรอง/เรียง/แบ่งหน้า)
  app/controllers/          search, profit, dashboard, settings, export, users, auth
  tools/seed-demo.php       ใส่ข้อมูลตัวอย่างหัวข้อ 11 (CLI เท่านั้น ไม่รวมในไฟล์ zip)
  tests/run.php             เกณฑ์ตรวจรับหัวข้อ 12 ข้อ 1–8 + สิทธิ์ระดับ service
  tests/http_test.php       ข้อ 9: ตรวจ payload จริงของทุกหน้า/action/export ในนามพนักงานแต่ละแบบ + ขั้นตอนยืนยันทางอีเมล
  tests/fake_smtp.php       SMTP server ปลอมสำหรับทดสอบ (เขียนอีเมลเป็นไฟล์ ไม่ส่งออกจริง)
  build.sh                  สร้าง ../dist/amnsure-sure-v<version>.zip สำหรับอัปโหลดขึ้น cPanel
```

หน้าจอ (route) ↔ สเปกหัวข้อ 7: `?r=customers` `branches` `followups` `devices` `sales` `payments` `services` (+ `.new` / `.edit&id=`),
`search` (/sure/search), `costs` (/sure/costs), `profit` (/sure/profit), `dashboard` (/sure/dashboard), `settings` (/sure/settings),
`export`, `users` (/admin/users), `gm` (ผู้ใช้ออนไลน์ — GM เท่านั้น)
· 2.0: `home`, `notifications`, `inspect` (`.new` `.view&id=`), `cost` (`.edit&id=` `.pdf` `.pdf_all` `.settings` `.signature`),
`hr` (`.tasks` `.leave` `.employee` `.team`), `line` (ตั้งค่า LINE — GM)

**ชื่อหน้า/ช่องฟอร์มต้องไม่ชนรายการไฟล์ระบบของไฟร์วอลล์โฮสต์** (ModSecurity + OWASP CRS rule 930120) — เช่น `?r=hr.profile` เคยถูกบล็อก 403 เพราะมี `.profile`
`tests/run.php` ตรวจทุกชื่อกับ `tests/waf-lfi-os-files.txt` ให้อัตโนมัติ

## สิทธิ์ (สเปกหัวข้อ 3)

| | Manager | พนักงาน canView | พนักงาน canEdit | พนักงานไม่มีสิทธิ์ SURE |
|---|---|---|---|---|
| ตาราง C B A D S P V + ค้นหา + export | ✔ | ดู | ดู + เพิ่ม/แก้ไข | ✘ |
| ต้นทุนเครื่อง, กำไรรายการขาย, สรุป, ฟิลด์ "Manager เท่านั้น" | ✔ | ✘ | ✘ | ✘ |
| รายการตัวเลือก + VAT | แก้ได้ | ดูอย่างเดียว | ดูอย่างเดียว | ✘ |
| ลบแถว, จัดการบัญชีผู้ใช้ | ✔ | ✘ | ✘ | ✘ |

2.0: **งาน Inspect** ใช้สิทธิ์โมดูล `INSPECT` (ดู / แก้ไข) ตั้งแยกต่อคน — Manager ได้เสมอ ·
**Cost sheet** Manager เท่านั้น อนุมัติได้เฉพาะผู้อนุมัติที่ GM ตั้ง (`cost_approver_id` ใน `sure_settings`, เริ่มต้น `COST_APPROVER_EMAIL`) ·
**HR** ทุกคนเห็นของตัวเอง GM เห็นทุกคน (`hr_can_see()`) · หน้า ตั้งค่า LINE / ตั้งค่าเครื่องมือสอง / ภาพรวมทุกคน — GM

การกรองทำที่ server: เมื่อผู้ใช้ไม่ใช่ Manager `ds()` จะ **ไม่ query ตาราง `sure_costs` เลย** ไม่คำนวณฟิลด์ Manager
และตัดฟิลด์ `mgr` ทิ้งอีกชั้นก่อนส่งให้หน้าเว็บ/ค้นหา/เรียง/export (`tests/run.php` พิสูจน์โดยซ่อนตารางต้นทุนแล้วคำนวณข้อมูลพนักงานได้ครบ)
หน้าค้นหาลูกค้าแสดง "สรุปกับ SURE" ให้พนักงานได้ตามสเปก 7.2

## เข้าสู่ระบบ + ยืนยันทางอีเมล

- **สมัครเองไม่ได้**: Manager สร้างบัญชีด้วยอีเมล (ตัวติดตั้งสร้าง Manager 2 คนที่กำหนดไว้ใน `INSTALL_MANAGERS` ของ `install.php`)
  ระบบส่ง **ลิงก์เปิดใช้งาน** (ใช้ครั้งเดียว 48 ชม.) → ผู้ใช้ตั้งรหัสผ่านเอง · ขอลิงก์ใหม่ได้ที่หน้า "เข้าใช้ครั้งแรก" (เฉพาะบัญชีที่ยังไม่เปิดใช้)
- **ทุกครั้งที่เข้าสู่ระบบ**: อีเมล + รหัสผ่าน → **รหัส 6 หลักทางอีเมล** (10 นาที, ผิดได้ 5 ครั้ง, ส่งใหม่ได้ทุก 60 วินาที สูงสุด 5 ครั้ง)
  รหัสผ่านหรือรหัสยืนยันผิดรวมกัน 5 ครั้ง / 15 นาที → ล็อกบัญชี 15 นาที (20 ครั้งต่อ IP)
- **GM** (`users.is_gm`, คนเดียว — Manager 1 ในตัวติดตั้ง / อัปเกรดตั้ง `GM_EMAIL` ให้): หน้า `?r=gm` ดูผู้ใช้ออนไลน์ (ตาราง `user_sessions`
  1 แถวต่อการเข้าสู่ระบบ 1 เครื่อง อัปเดตเวลาใช้งานไม่เกินนาทีละครั้ง) · ให้ออกจากระบบรายเครื่อง/ทุกเครื่อง · ปิด-เปิด · ปลดล็อกบัญชีของทุกคน
  · Manager คนอื่นแก้/ปิด/รีเซ็ตบัญชี GM ไม่ได้ (`app/lib/sessions.php`, `app/controllers/gm.php`)
- ลืมรหัสผ่าน: Manager กด "ส่งลิงก์ตั้งรหัสผ่านใหม่" (รหัสเดิมใช้ไม่ได้ทันที + หลุดทุกเครื่อง) — ไม่มีการรีเซ็ตเองทางอีเมล
- เก็บเฉพาะ HMAC ของลิงก์/รหัส (`app_key` ใน config) ในตาราง `auth_tokens` · ลิงก์สร้างจาก `base_url` ใน config ไม่ใช้ Host header
- `app/config.php`: `base_url`, `app_key`, `mail` (ดู `app/lib/mailer.php`), `email_2fa` (false = ปิดชั่วคราวเมื่ออีเมลเสีย)
- **ฐานข้อมูลแยก**: `install.php` ไม่ยอมติดตั้งถ้าฐานข้อมูลมีตารางอยู่แล้ว หรือผู้ใช้ฐานข้อมูลเข้าถึงฐานข้อมูลอื่น/มีสิทธิ์ทั้งเซิร์ฟเวอร์ (`db_isolation_problems()`)
  · ทุก request ตรวจเครื่องหมาย `app_id` ใน `sure_settings` ก่อนแตะตาราง (`db_assert_ours()`) — config ชี้ฐานข้อมูลอื่น → หยุด (503)
  · cookie `__Host-AMNSURESESS` (https) ผูกกับ subdomain นี้อย่างเดียว
- ระบบที่ติดตั้งเวอร์ชัน 1.0.0 ไว้แล้ว: ฐานข้อมูลอัปเกรดเองครั้งแรกที่เปิดหน้าเว็บ (`schema_upgrade()`) — ต้องเพิ่มค่าใน config เอง (INSTALL-TH.md)

## Seed ข้อมูลตัวอย่าง (dev/ทดสอบเท่านั้น)

```bash
php tools/seed-demo.php <อีเมล Manager>
```

ใส่ข้อมูลหัวข้อ 11 ผ่าน validation เดียวกับหน้าเว็บ · ปฏิเสธถ้าเรียกผ่านเว็บ หรือมีข้อมูลลูกค้า/เครื่อง/การขายอยู่แล้ว
`tools/` ถูกปิดด้วย `.htaccess` และไม่รวมอยู่ในไฟล์ zip สำหรับ production

## รันบนเครื่องตัวเอง + tests

```bash
# ต้องมี PHP 7.4+ (pdo_mysql, mbstring) และ MySQL/MariaDB
php -S 127.0.0.1:8090 -t sure                      # เปิด http://127.0.0.1:8090/install.php แล้วติดตั้ง
php sure/tools/seed-demo.php <อีเมล Manager>       # ข้อมูลตัวอย่าง

cp sure/tests/config.test.sample.php sure/tests/config.test.php   # ใส่ฐานข้อมูลทดสอบว่าง ๆ (+ isolated_db ถ้ามี)
php sure/tests/run.php                             # ข้อ 1–8 + สิทธิ์ (ล้างฐานข้อมูลทดสอบทุกครั้ง)
# ข้อ 9 + ยืนยันทางอีเมล ผ่าน HTTP (ต้อง seed ก่อน) — server ต้องส่งอีเมลเป็นไฟล์ ('mail' => ['transport' => 'file', 'dir' => …])
# หรือผ่าน SMTP ปลอม: php sure/tests/fake_smtp.php 2526 /tmp/mail plain  แล้วตั้ง SMTP host 127.0.0.1 port 2526 encryption none
php sure/tests/http_test.php http://127.0.0.1:8090 <อีเมล Manager> <รหัส> <โฟลเดอร์อีเมล>
# 2.0: ใช้บัญชี GM เพื่อทดสอบหน้า HR/LINE/อนุมัติ Cost sheet ด้วย · ส่วน PDF ต้องมี vendor/ (sure/tools/vendor.sh) และ pdftotext
# LINE ทดสอบกับ server ปลอม tests/fake_line.php (run.php เปิดให้เอง — ไม่ส่งออกไป api.line.me จริง)
# รันซ้ำได้ แต่ทุกครั้งมาจาก IP เดียวกัน: เกินราว 5 รอบใน 15 นาทีจะติดล็อกต่อ IP (ล้างตาราง login_attempts ในฐานข้อมูล dev ได้)
```

## จุดที่ต่างจากสเปกตามตัวอักษร (ตัดสินใจแล้ว — ระบุไว้ใน PR)

1. **Stack**: สเปกหัวข้อ 0 ให้ใช้ Next.js + Prisma ของ repo แต่ผู้ใช้ต้องการวางบน cPanel subdomain + MySQL ของ cPanel
   ซึ่งยังไม่ยืนยันว่ารองรับ Node.js จึงสร้างเป็น PHP + MySQL (แบบเดียวกับ `crm/`) ไม่แตะโค้ด Next.js เดิม
2. **ตารางระบบสิทธิ์**: `users`, `user_permissions` (module `SURE`, can_view, can_edit), `login_attempts`, `auth_tokens` (ลิงก์/รหัสยืนยันทางอีเมล), `user_sessions` (ผู้ใช้ออนไลน์)
   — แทน RBAC ของ Next.js ที่สเปกอ้างถึง (ไม่ใช่ข้อมูลธุรกิจ) · ไม่มีตาราง audit log แยก (สเปกกำหนดเฉพาะ audit fields 4 ตัวในทุกตาราง)
   · การยืนยันทางอีเมลเพิ่มตามคำขอของเจ้าของหลังสเปก (สเปกเดิมใช้รหัสผ่านอย่างเดียว และให้ Manager ตั้งรหัสชั่วคราว)
3. **ชื่อคอลัมน์**: `by` → `by_name`, `usage` → `usage_info`, `close` → `close_date` (คำสงวนของ MySQL) — label และ field_key ในโค้ดยังเป็นตามสเปก
4. **GP % รวม** (หน้าสรุป/หน้ากำไร) = กำไรขั้นต้นรวม ÷ ยอดขายรวม (ไม่รวมยกเลิก) · ยอดขาย/กำไร/GP % บนหน้าสรุปนับเฉพาะ "ปีที่สรุป"
   ส่วน ยอดค้างชำระรวม / มูลค่าสต็อก / ประกันใกล้หมด / งานค้าง / นัดติดตาม เป็นค่าปัจจุบันทั้งระบบ
5. **ระยะประกัน 0 เดือน** ถือเป็น "ไม่ระบุประกัน" เหมือนช่องว่าง
