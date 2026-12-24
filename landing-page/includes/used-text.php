<?php
require_once __DIR__ . '/content.php';

/**
 * ข้อความทั้งหมดของหน้าเครื่องมือแพทย์มือสอง (used-equipment.php) และหน้ารายละเอียดเครื่อง (product.php)
 * แอดมินแก้ได้ที่ admin/used-page-edit.php ค่าที่แก้เก็บในตาราง site_content
 * ถ้ายังไม่เคยแก้หรือเว้นว่าง จะใช้ข้อความตั้งต้น (default) ด้านล่าง
 *
 * {จำนวน} และ {เบอร์} คือจุดที่ระบบเติมค่าให้เอง
 * 'max' คือความยาวสูงสุดของข้อความบนปุ่ม 'long' คือช่องพิมพ์หลายบรรทัด
 */
function ueTextSections(): array {
    return [
        'ส่วนบนสุดของหน้า' => [
            'note' => 'พื้นที่สีเขียวเข้มด้านบน ข้างตู้โชว์เครื่อง',
            'fields' => [
                'ue_hero_line1' => ['label' => 'หัวข้อใหญ่ บรรทัดที่ 1', 'default' => 'เครื่องมือแพทย์มือสอง'],
                'ue_hero_line2' => ['label' => 'หัวข้อใหญ่ บรรทัดที่ 2', 'default' => 'ตรวจสอบก่อนส่งมอบ'],
                'ue_hero_body' => ['label' => 'คำอธิบายใต้หัวข้อ', 'long' => true, 'default' => 'เลือกเครื่องที่เหมาะกับสถานพยาบาลของคุณ แล้วขอราคาได้ทันที ทีมงาน AMN SURE ให้คำปรึกษาตลอดการซื้อขาย'],
                'ue_hero_body_empty' => ['label' => 'คำอธิบาย ตอนที่ไม่มีเครื่องพร้อมขายเลย', 'long' => true, 'default' => 'ขณะนี้ยังไม่มีเครื่องพร้อมขาย แจ้งรุ่นที่คุณมองหาไว้ได้ ทีมงาน AMN SURE จะติดต่อกลับ'],
                'ue_hero_button' => ['max' => 40, 'label' => 'ปุ่มดูเครื่องทั้งหมด', 'hint' => '{จำนวน} คือจำนวนเครื่องที่พร้อมขาย ระบบเติมให้เอง', 'default' => 'ดูเครื่องพร้อมขาย {จำนวน} เครื่อง'],
                'ue_rail' => ['label' => 'ข้อความเหนือแถวรูปเล็ก', 'default' => 'เครื่องเข้าใหม่ กดเลือกเพื่อดูในตู้โชว์'],
            ],
        ],
        'รายการเครื่อง' => [
            'note' => 'หัวข้อและปุ่มบนการ์ดเครื่องทุกใบ',
            'fields' => [
                'ue_list_heading' => ['label' => 'หัวข้อรายการ', 'default' => 'เครื่องพร้อมขาย'],
                'ue_ask_button' => ['max' => 40, 'label' => 'ปุ่มขอราคา (ทุกจุดในหน้ามือสองและหน้ารายละเอียด)', 'default' => 'ขอราคา'],
                'ue_detail_button' => ['max' => 40, 'label' => 'ลิงก์ดูรายละเอียด', 'default' => 'ดูรายละเอียด'],
                'ue_all_button' => ['max' => 40, 'label' => 'ปุ่มดูเครื่องทั้งหมด', 'default' => 'ดูเครื่องทั้งหมด'],
            ],
        ],
        'กล่อง "ไม่เจอเครื่องที่ต้องการ"' => [
            'note' => 'กล่องสีเขียวท้ายรายการเครื่อง',
            'fields' => [
                'ue_request_heading' => ['label' => 'หัวข้อ', 'default' => 'ไม่เจอเครื่องที่ต้องการ?'],
                'ue_request_body' => ['label' => 'คำอธิบาย', 'long' => true, 'default' => 'บอกชื่อเครื่องหรือรุ่นที่มองหา ทีมงานจะติดต่อกลับ'],
                'ue_request_button' => ['max' => 40, 'label' => 'ปุ่ม', 'default' => 'แจ้งรุ่นที่ต้องการ'],
            ],
        ],
        'เครื่องที่ขายไปแล้ว' => [
            'note' => 'แสดงเมื่อมีสินค้าสถานะ "ขายแล้ว"',
            'fields' => [
                'ue_sold_heading' => ['label' => 'หัวข้อ', 'default' => 'เครื่องที่ขายไปแล้ว'],
                'ue_sold_body' => ['label' => 'คำอธิบาย', 'long' => true, 'default' => 'สนใจรุ่นเดียวกัน แจ้งทีมงานไว้ได้'],
            ],
        ],
        'ส่วนติดต่อท้ายหน้า' => [
            'note' => 'ข้อความเหนือปุ่มโทรและอีเมล',
            'fields' => [
                'ue_contact_body' => ['label' => 'คำชวนติดต่อ', 'long' => true, 'default' => 'มีคำถามก่อนตัดสินใจ คุยกับทีมงานได้โดยตรง'],
            ],
        ],
        'หน้ารายละเอียดเครื่อง' => [
            'note' => 'หน้าที่เปิดขึ้นเมื่อลูกค้ากดเข้าไปดูเครื่องแต่ละตัว',
            'fields' => [
                'ue_product_back' => ['max' => 40, 'label' => 'ลิงก์กลับ', 'default' => 'กลับไปดูเครื่องทั้งหมด'],
                'ue_product_email' => ['max' => 40, 'label' => 'ลิงก์ส่งอีเมล', 'default' => 'ส่งอีเมลสอบถาม'],
                'ue_product_sold' => ['label' => 'ข้อความเมื่อเครื่องนั้นขายแล้ว', 'long' => true, 'default' => 'เครื่องนี้ขายไปแล้ว สนใจรุ่นเดียวกัน แจ้งทีมงานไว้ได้'],
                'ue_product_desc_heading' => ['label' => 'หัวข้อรายละเอียด', 'default' => 'รายละเอียดเครื่อง'],
                'ue_product_others_heading' => ['label' => 'หัวข้อเครื่องอื่น', 'default' => 'เครื่องอื่นที่พร้อมขาย'],
            ],
        ],
        'หน้าต่างกรอกข้อมูลลูกค้า' => [
            'note' => 'เปิดขึ้นเมื่อลูกค้ากดปุ่มขอราคา หรือปุ่มแจ้งรุ่นที่ต้องการ',
            'fields' => [
                'ue_form_lead' => ['label' => 'คำอธิบายด้านบน', 'long' => true, 'default' => 'ฝากชื่อและเบอร์โทรไว้ ทีมงานจะติดต่อกลับโดยเร็วที่สุด'],
                'ue_form_send_ask' => ['max' => 40, 'label' => 'ปุ่มส่ง (ขอราคา)', 'default' => 'ส่งคำขอราคา'],
                'ue_form_done_ask' => ['label' => 'หัวข้อหลังส่งสำเร็จ (ขอราคา)', 'default' => 'ส่งคำขอราคาแล้ว'],
                'ue_form_send_request' => ['max' => 40, 'label' => 'ปุ่มส่ง (แจ้งรุ่น)', 'default' => 'ส่งรุ่นที่ต้องการ'],
                'ue_form_done_request' => ['label' => 'หัวข้อหลังส่งสำเร็จ (แจ้งรุ่น)', 'default' => 'ส่งรุ่นที่ต้องการแล้ว'],
                'ue_form_done_body' => ['label' => 'ข้อความหลังส่งสำเร็จ', 'long' => true, 'hint' => '{เบอร์} คือเบอร์ที่ลูกค้ากรอก ระบบเติมให้เอง', 'default' => 'ทีมงานจะติดต่อกลับที่เบอร์ {เบอร์} โดยเร็วที่สุด'],
            ],
        ],
    ];
}

function ueTextDefault(string $key): string {
    static $defaults = null;
    if ($defaults === null) {
        $defaults = [];
        foreach (ueTextSections() as $section) {
            foreach ($section['fields'] as $fieldKey => $field) {
                $defaults[$fieldKey] = $field['default'];
            }
        }
    }
    return $defaults[$key] ?? '';
}

/** ข้อความที่แอดมินตั้งไว้ ถ้าว่างหรือยังไม่เคยตั้งให้ใช้ข้อความตั้งต้น (ค่าดิบ ยังไม่ผ่าน escape) */
function ueText(string $key, string $fallback = ''): string {
    try {
        $value = trim(cf($key, 'th'));
    } catch (PDOException $e) {
        $value = '';
    }
    if ($value !== '') {
        return $value;
    }
    return $fallback !== '' ? $fallback : ueTextDefault($key);
}

/** สำหรับแสดงบนหน้าเว็บ: escape แล้ว ขึ้นบรรทัดใหม่ตามที่พิมพ์ และไม่ให้คำว่า "ทีมงาน" ถูกตัดกลางคำ */
function ueHtml(string $key): string {
    return str_replace('ทีมงาน', '<span class="ue-nb">ทีมงาน</span>', nl2br(h(ueText($key)), false));
}

/** ข้อความที่ JavaScript ในหน้าต่างขอราคาต้องใช้ */
function ueDialogTexts(): string {
    return json_encode([
        'ask' => ['title' => ueText('ue_ask_button'), 'send' => ueText('ue_form_send_ask'), 'done' => ueText('ue_form_done_ask')],
        'request' => ['title' => ueText('ue_request_button'), 'send' => ueText('ue_form_send_request'), 'done' => ueText('ue_form_done_request')],
        'doneBody' => ueText('ue_form_done_body'),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}
