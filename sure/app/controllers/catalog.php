<?php
// แคตตาล็อกเครื่อง — ทุกคนที่เข้าสู่ระบบเปิดได้ (พนักงาน ผู้รับผิดชอบ Inspect Manager GM)
// เครื่องที่ตรวจเสร็จแล้วและยังขายได้ + ราคาขายเบื้องต้น (ไม่มีข้อมูลลูกค้า / สภาพ / ต้นทุน)

function c_catalog_index(): void
{
    require_inspect_view();
    $q = (string) get('q', '');
    $price = (string) get('price', '');
    if (!in_array($price, ['', '0', '1'], true)) $price = '';
    render('inspect/catalog', ['title' => 'แคตตาล็อกเครื่อง', 'rows' => insp_catalog(['q' => $q, 'price' => $price]), 'q' => $q, 'price' => $price, 'vat' => vat_rate() * 100]);
}
