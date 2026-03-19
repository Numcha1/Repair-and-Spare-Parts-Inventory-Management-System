# ระบบจัดการซ่อมเครื่อง 3 ฝั่ง

## โครงสร้างระบบ

### 1. Admin (รับงาน/ประสานงาน)
**หน้าที่:**
- ✅ รับเครื่องลูกค้าเข้าระบบ (สร้างใบรับงาน)
- ✅ ส่งงานให้ Service
- ✅ รับงานกลับจาก Service
- ✅ ปิดงาน/ส่งคืนลูกค้า
- ✅ ดูสถานะทุกงาน

**ไฟล์:**
- `admin_dashboard.php` - แดชบอร์ด
- `admin_receive_device.php` - รับเครื่องลูกค้า
- `admin_send_to_service.php` - ส่งงานให้ Service
- `admin_receive_from_service.php` - รับงานกลับจาก Service
- `admin_close_job.php` - ปิดงาน/ส่งคืนลูกค้า
- `admin_view_repairs.php` - ดูสถานะทุกงาน
- `admin_customer_devices.php` - รายการเครื่องลูกค้า

### 2. Stock (คลัง/อะไหล่/เครื่องยืม)
**หน้าที่:**
- ✅ เพิ่ม/ปรับจำนวนอะไหล่ (Tumtec / INNO)
- ✅ จัดการเครื่องยืม (ปล่อยยืม/รับคืน)
- ✅ อนุมัติการเบิกอะไหล่
- ✅ ดูรายงานสต๊อกคงเหลือ + เบิกออก/รับเข้า

**ไฟล์:**
- `stock_dashboard.php` - แดชบอร์ด
- `stock_parts.php` - จัดการอะไหล่
- `stock_approve_requests.php` - อนุมัติเบิกอะไหล่
- `stock_devices.php` - จัดการเครื่องยืม
- `stock_reports.php` - รายงานสต๊อก

**จุดสำคัญ:** Stock เป็นคนคุมของ เพื่อกันยอดเพี้ยน

### 3. Service (ช่างซ่อม)
**หน้าที่:**
- ✅ เห็นเฉพาะงานที่ถูกส่งให้ตัวเอง/ทีม
- ✅ อัปเดตสถานะงานซ่อม (กำลังซ่อม/รออะไหล่/เสร็จแล้ว)
- ✅ ขอเบิกอะไหล่ (Request) สำหรับงานนั้น
- ✅ บันทึกผลซ่อม/สรุปอาการ

**ไฟล์:**
- `service_dashboard.php` - แดชบอร์ด
- `service_repairs.php` - งานซ่อมของฉัน
- `service_request_parts.php` - ขอเบิกอะไหล่

**จุดสำคัญ:** Service "ขอเบิก" ได้ แต่ Stock เป็นคนตัดสต๊อกจริง

## ฐานข้อมูล

ใช้ไฟล์ `database/fusion_stock.sql` เพื่อสร้างฐานข้อมูลใหม่

**Roles:**
- `admin` - ผู้ดูแลระบบ/รับงาน
- `stock` - เจ้าหน้าที่คลัง
- `service` - ช่างซ่อม

**ผู้ใช้เริ่มต้น:**
- Admin: `admin` / `admin123`
- Stock: `stock` / `stock123`
- Service: `service` / `service123`

## การทำงานของระบบ

### Flow การซ่อม:
1. **Admin** รับเครื่องลูกค้า → สถานะ: `received`
2. **Admin** ส่งงานให้ **Service** → สถานะ: `sent_to_service`
3. **Service** อัปเดตสถานะ → `pending` → `in_progress` → `waiting_parts` (ถ้าต้องอะไหล่) → `completed`
4. **Service** ขอเบิกอะไหล่ → **Stock** อนุมัติ → ตัดสต๊อก
5. **Admin** รับงานกลับจาก **Service** → สถานะ: `repaired`
6. **Admin** ปิดงาน/ส่งคืนลูกค้า → สถานะ: `closed`

### Flow การเบิกอะไหล่:
1. **Service** ขอเบิกอะไหล่ (Request) → สถานะ: `pending`
2. **Stock** ตรวจสอบสต๊อก → อนุมัติ/ปฏิเสธ
3. ถ้าอนุมัติ → ตัดสต๊อกอัตโนมัติ + บันทึกประวัติ

### Flow การยืมเครื่อง:
1. **Stock** ปล่อยยืมเครื่อง → สถานะ: `Borrowed`
2. **Stock** รับคืนเครื่อง → สถานะ: `Available`

## ไฟล์สำคัญ

- `database/fusion_stock.sql` - สคริปต์สร้างฐานข้อมูล
- `src/components/popup.php` - Component สำหรับแสดง PopUp
- `src/auth/auth_check.php` - ตรวจสอบสิทธิ์การเข้าถึง
- `src/config/config.php` - การตั้งค่าฐานข้อมูล
