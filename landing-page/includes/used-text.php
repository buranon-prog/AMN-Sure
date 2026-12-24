<?php
require_once __DIR__ . '/content.php';

/**
 * ข้อความทั้งหมดของหน้าเครื่องมือแพทย์มือสอง (used-equipment.php) และหน้ารายละเอียดเครื่อง (product.php)
 * แอดมินแก้ได้ที่ admin/used-page-edit.php ค่าที่แก้เก็บในตาราง site_content
 * ถ้ายังไม่เคยแก้หรือเว้นว่าง จะใช้ข้อความตั้งต้น (default) ด้านล่าง
 *
 * {จำนวน} {เบอร์} {คำค้น} คือจุดที่ระบบเติมค่าให้เอง
 * 'max' คือความยาวสูงสุดของข้อความบนปุ่ม 'long' คือช่องพิมพ์หลายบรรทัด
 * 'from' คือข้อความที่หน้าแรกมีอยู่แล้ว ถ้าไม่ได้แก้ที่นี่จะใช้ตามหน้าแรก ถ้าแก้ที่นี่จะเปลี่ยนเฉพาะหน้ามือสอง
 */
function ueTextSections(): array {
    return [
        'เบอร์โทรและอีเมล' => [
            'note' => 'ใช้กับทุกปุ่มโทรและอีเมลในหน้ามือสองและหน้ารายละเอียดเครื่อง ถ้าไม่แก้ที่นี่จะใช้ตามหน้าแรก ถ้าแก้จะเปลี่ยนเฉพาะหน้ามือสอง',
            'fields' => [
                'ue_phone' => ['from' => 'contact_phone', 'type' => 'tel', 'max' => 40, 'label' => 'เบอร์โทร', 'hint' => 'ใส่เบอร์เดียว ลูกค้ากดปุ่มแล้วจะโทรออกเบอร์นี้ทันที', 'default' => '081-235-4316'],
                'ue_email' => ['from' => 'contact_email', 'type' => 'email', 'label' => 'อีเมล', 'default' => 'sure@amnsure.co.th'],
                'ue_call_button' => ['max' => 40, 'label' => 'ข้อความบนปุ่มโทร', 'hint' => '{เบอร์} คือเบอร์โทรในช่องด้านบน ระบบเติมให้เอง', 'default' => 'โทร {เบอร์}'],
            ],
        ],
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
        'ช่องค้นหาและยี่ห้อ' => [
            'note' => 'แสดงเมื่อมีเครื่องพร้อมขายตั้งแต่ 5 เครื่อง',
            'fields' => [
                'ue_search_label' => ['label' => 'ชื่อช่องค้นหา', 'default' => 'ค้นหาชื่อเครื่อง ยี่ห้อ หรือรุ่น'],
                'ue_brand_label' => ['label' => 'คำเหนือปุ่มยี่ห้อ', 'default' => 'ยี่ห้อ'],
                'ue_brand_all' => ['max' => 40, 'label' => 'ปุ่มแสดงทุกยี่ห้อ', 'default' => 'ทั้งหมด'],
                'ue_none_heading' => ['label' => 'หัวข้อเมื่อค้นหาไม่เจอ', 'hint' => '{คำค้น} คือคำที่ลูกค้าพิมพ์ค้นหา ระบบเติมให้เอง', 'default' => 'ไม่พบเครื่องที่ตรงกับ “{คำค้น}”'],
                'ue_none_body' => ['label' => 'คำแนะนำเมื่อค้นหาไม่เจอ', 'long' => true, 'default' => 'ลองใช้คำที่สั้นลง หรือแจ้งรุ่นที่ต้องการไว้ให้ทีมงานติดต่อกลับ'],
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
                'ue_sold_badge' => ['max' => 40, 'label' => 'ป้ายบนเครื่องที่ขายแล้ว', 'default' => 'ขายแล้ว'],
                'ue_sold_more' => ['label' => 'ลิงก์ดูเพิ่ม (แสดงเมื่อขายแล้วเกิน 6 เครื่อง)', 'hint' => '{จำนวน} คือจำนวนที่เหลือ ระบบเติมให้เอง', 'default' => 'ดูเครื่องที่ขายไปแล้วอีก {จำนวน} เครื่อง'],
            ],
        ],
        'ทำไมต้อง SURE' => [
            'note' => 'ถ้าไม่แก้ที่นี่จะใช้ตามหน้าแรก ถ้าแก้จะเปลี่ยนเฉพาะหน้ามือสองและหน้ารายละเอียดเครื่อง',
            'fields' => [
                'ue_why_heading' => ['from' => 'why_heading', 'label' => 'หัวข้อ', 'default' => 'ทำไมต้อง SURE'],
                'ue_why_1_title' => ['from' => 'why_1_title', 'label' => 'ข้อ 1 หัวข้อ', 'default' => 'มาตรฐาน'],
                'ue_why_1_body' => ['from' => 'why_1_body', 'long' => true, 'label' => 'ข้อ 1 คำอธิบาย', 'default' => 'ตรวจสอบคุณภาพทุกชิ้นตามมาตรฐานสากล'],
                'ue_why_2_title' => ['from' => 'why_2_title', 'label' => 'ข้อ 2 หัวข้อ', 'default' => 'ราคายุติธรรม'],
                'ue_why_2_body' => ['from' => 'why_2_body', 'long' => true, 'label' => 'ข้อ 2 คำอธิบาย', 'default' => 'ประเมินราคาโปร่งใส คุ้มค่าทุกการลงทุน'],
                'ue_why_3_title' => ['from' => 'why_3_title', 'label' => 'ข้อ 3 หัวข้อ', 'default' => 'บริการรวดเร็ว'],
                'ue_why_3_body' => ['from' => 'why_3_body', 'long' => true, 'label' => 'ข้อ 3 คำอธิบาย', 'default' => 'ทีมงานดูแลและตอบกลับอย่างรวดเร็วทันใจ'],
                'ue_why_4_title' => ['from' => 'why_4_title', 'label' => 'ข้อ 4 หัวข้อ', 'default' => 'ซื่อสัตย์โปร่งใส'],
                'ue_why_4_body' => ['from' => 'why_4_body', 'long' => true, 'label' => 'ข้อ 4 คำอธิบาย', 'default' => 'ดำเนินธุรกิจด้วยความจริงใจตรวจสอบได้'],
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
                'ue_spec_brand' => ['label' => 'ชื่อแถวในตาราง: ยี่ห้อ', 'default' => 'ยี่ห้อ'],
                'ue_spec_model' => ['label' => 'ชื่อแถวในตาราง: รุ่น', 'default' => 'รุ่น'],
                'ue_spec_condition' => ['label' => 'ชื่อแถวในตาราง: สภาพ', 'default' => 'สภาพเครื่อง'],
                'ue_missing_heading' => ['label' => 'หัวข้อเมื่อเปิดเครื่องที่ถูกลบไปแล้ว', 'default' => 'ไม่พบรายการสินค้านี้'],
                'ue_missing_body' => ['label' => 'คำอธิบายเมื่อเปิดเครื่องที่ถูกลบไปแล้ว', 'long' => true, 'default' => 'สินค้าอาจถูกลบหรือขายไปแล้ว ดูเครื่องอื่นที่พร้อมขาย หรือโทรถามทีมงานได้'],
            ],
        ],
        'หน้าต่างกรอกข้อมูลลูกค้า' => [
            'note' => 'เปิดขึ้นเมื่อลูกค้ากดปุ่มขอราคา หรือปุ่มแจ้งรุ่นที่ต้องการ',
            'fields' => [
                'ue_form_lead' => ['label' => 'คำอธิบายด้านบน', 'long' => true, 'default' => 'ฝากชื่อและเบอร์โทรไว้ ทีมงานจะติดต่อกลับโดยเร็วที่สุด'],
                'ue_label_product' => ['label' => 'ชื่อช่อง: เครื่องที่สนใจ (ขอราคา)', 'default' => 'เครื่องที่สนใจ'],
                'ue_label_product_request' => ['label' => 'ชื่อช่อง: เครื่องที่มองหา (แจ้งรุ่น)', 'default' => 'เครื่องหรือรุ่นที่มองหา'],
                'ue_label_name' => ['label' => 'ชื่อช่อง: ชื่อลูกค้า', 'default' => 'ชื่อ-นามสกุล'],
                'ue_label_phone' => ['label' => 'ชื่อช่อง: เบอร์โทรลูกค้า', 'default' => 'เบอร์โทรศัพท์'],
                'ue_label_clinic' => ['label' => 'ชื่อช่อง: คลินิก', 'default' => 'ชื่อคลินิกหรือสถานพยาบาล (ไม่บังคับ)'],
                'ue_error_name' => ['label' => 'คำเตือนเมื่อไม่กรอกชื่อ', 'default' => 'กรอกชื่อ เพื่อให้ทีมงานติดต่อได้ถูกคน'],
                'ue_error_phone' => ['label' => 'คำเตือนเมื่อไม่กรอกเบอร์', 'default' => 'กรอกเบอร์โทรศัพท์ เช่น 081-234-5678'],
                'ue_error_send' => ['label' => 'คำเตือนเมื่อส่งไม่สำเร็จ', 'long' => true, 'default' => 'ส่งข้อมูลไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วกดส่งอีกครั้ง หรือโทรหาทีมงานตามเบอร์ด้านล่าง'],
                'ue_form_send_ask' => ['max' => 40, 'label' => 'ปุ่มส่ง (ขอราคา)', 'default' => 'ส่งคำขอราคา'],
                'ue_form_done_ask' => ['label' => 'หัวข้อหลังส่งสำเร็จ (ขอราคา)', 'default' => 'ส่งคำขอราคาแล้ว'],
                'ue_form_send_request' => ['max' => 40, 'label' => 'ปุ่มส่ง (แจ้งรุ่น)', 'default' => 'ส่งรุ่นที่ต้องการ'],
                'ue_form_done_request' => ['label' => 'หัวข้อหลังส่งสำเร็จ (แจ้งรุ่น)', 'default' => 'ส่งรุ่นที่ต้องการแล้ว'],
                'ue_form_done_body' => ['label' => 'ข้อความหลังส่งสำเร็จ', 'long' => true, 'hint' => '{เบอร์} คือเบอร์ที่ลูกค้ากรอก ระบบเติมให้เอง', 'default' => 'ทีมงานจะติดต่อกลับที่เบอร์ {เบอร์} โดยเร็วที่สุด'],
                'ue_form_direct' => ['label' => 'คำหน้าเบอร์โทรด้านล่าง', 'default' => 'ติดต่อทันที โทร'],
                'ue_form_line' => ['label' => 'ลิงก์แสดง QR LINE', 'default' => 'แสดง QR Code เพิ่มเพื่อน LINE'],
            ],
        ],
        'เมนูด้านบนและบรรทัดล่างสุด' => [
            'note' => 'เฉพาะในหน้ามือสองและหน้ารายละเอียดเครื่อง เมนูของหน้าแรกไม่เปลี่ยน',
            'fields' => [
                'ue_menu_home' => ['max' => 25, 'label' => 'เมนูที่ 1 (ไปหน้าแรก)', 'default' => 'หน้าแรก'],
                'ue_menu_used' => ['max' => 25, 'label' => 'เมนูที่ 2 (หน้ามือสอง)', 'default' => 'เครื่องมือแพทย์มือสอง'],
                'ue_menu_contact' => ['max' => 25, 'label' => 'เมนูที่ 3 (ไปส่วนติดต่อในหน้าแรก)', 'default' => 'ติดต่อเรา'],
                'ue_footer' => ['label' => 'ข้อความล่างสุด (หลังเครื่องหมาย © และปี)', 'default' => 'AMN SURE. All rights reserved.'],
            ],
        ],
    ];
}

/** ค่าที่บันทึกไว้ในตาราง site_content (ว่างถ้ายังไม่เคยตั้ง) */
function ueStored(string $key): string {
    try {
        return trim(cf($key, 'th'));
    } catch (PDOException $e) {
        return '';
    }
}

/** ข้อความตั้งต้นของช่องนั้น ช่องที่มี 'from' ใช้ค่าปัจจุบันของหน้าแรกก่อน */
function ueTextDefault(string $key): string {
    static $fields = null;
    if ($fields === null) {
        $fields = [];
        foreach (ueTextSections() as $section) {
            $fields += $section['fields'];
        }
    }
    if (!isset($fields[$key])) {
        return '';
    }
    $inherited = isset($fields[$key]['from']) ? ueStored($fields[$key]['from']) : '';
    return $inherited !== '' ? $inherited : $fields[$key]['default'];
}

/** ข้อความที่แอดมินตั้งไว้ ถ้าว่างหรือยังไม่เคยตั้งให้ใช้ข้อความตั้งต้น (ค่าดิบ ยังไม่ผ่าน escape) */
function ueText(string $key): string {
    $value = ueStored($key);
    return $value !== '' ? $value : ueTextDefault($key);
}

/** ลิงก์โทรออก: ใช้เบอร์แรกที่พิมพ์ไว้ เผื่อใส่หลายเบอร์หรือมีเบอร์ต่อ */
function uePhoneHref(): string {
    preg_match('/\+?\d[\d\s().-]*/', ueText('ue_phone'), $match);
    return 'tel:' . preg_replace('/[^\d+]/', '', $match[0] ?? '');
}

function ueCallLabel(): string {
    return str_replace('{เบอร์}', ueText('ue_phone'), ueText('ue_call_button'));
}

/** สำหรับแสดงบนหน้าเว็บ: escape แล้ว ขึ้นบรรทัดใหม่ตามที่พิมพ์ และไม่ให้คำว่า "ทีมงาน" ถูกตัดกลางคำ */
function ueHtml(string $key): string {
    return str_replace('ทีมงาน', '<span class="ue-nb">ทีมงาน</span>', nl2br(h(ueText($key)), false));
}

/** ข้อความที่ JavaScript ของหน้าเว็บต้องใช้ */
function ueScriptTexts(): string {
    return json_encode([
        'ask' => ['title' => ueText('ue_ask_button'), 'send' => ueText('ue_form_send_ask'), 'done' => ueText('ue_form_done_ask'), 'product' => ueText('ue_label_product')],
        'request' => ['title' => ueText('ue_request_button'), 'send' => ueText('ue_form_send_request'), 'done' => ueText('ue_form_done_request'), 'product' => ueText('ue_label_product_request')],
        'doneBody' => ueText('ue_form_done_body'),
        'noneHeading' => ueText('ue_none_heading'),
        'sendError' => ueText('ue_error_send'),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}
