# Performance Tuning Notes

## สิ่งที่ปรับแล้ว

1. ลดอาการเปลี่ยนหน้าช้าเพราะ `session lock` จาก SSE
- ปลดล็อก session ใน `service_notifications_api.php` ด้วย `session_write_close()`

2. ลดงานฐานข้อมูลหนักที่รันซ้ำทุกรีเฟรช
- ใส่ cache เวลาให้ schema check / notification sync ใน `service_notification_helper.php`
- ลดการ sync legacy queue ให้รันเป็นช่วงเวลา ไม่รันทุกครั้ง

3. ลด query ซ้ำ (N+1)
- หน้า `service_queue.php` และ `service_repairs.php` เปลี่ยนเป็น `LEFT JOIN device_brands` ครั้งเดียว
- หน้า `service_dashboard.php` รวมหลาย `COUNT` เป็น query เดียว (`SUM(CASE WHEN...)`)

4. เปิด Slow Query Log (MariaDB)
- ไฟล์ตั้งค่า: `C:\xampp\mysql\bin\my.ini`
- ค่าใช้งาน:
  - `slow_query_log=1`
  - `slow_query_log_file="C:/xampp/mysql/data/mysql-slow.log"`
  - `long_query_time=1`
  - `log_output=FILE`
  - `min_examined_row_limit=100`

5. เปิด OPcache (PHP)
- ไฟล์ตั้งค่า: `C:\xampp\php\php.ini`
- ค่าใช้งาน:
  - `zend_extension=opcache`
  - `opcache.enable=1`
  - `opcache.memory_consumption=128`
  - `opcache.max_accelerated_files=10000`
  - `opcache.revalidate_freq=2`

6. ย้าย DataTables/jQuery มา local asset
- ลดผลกระทบจากอินเทอร์เน็ต/ CDN ช้า
- ใช้งานผ่าน `src/components/head.php`
- ไฟล์หลัก:
  - `assets/vendor/jquery/jquery-3.6.0.min.js`
  - `assets/vendor/datatables/jquery.dataTables.min.js`
  - `assets/vendor/datatables/jquery.dataTables.min.css`
  - `assets/vendor/datatables/th.json`

7. เพิ่ม index สำหรับข้อมูลจำนวนมาก
- `repairs(sent_date)` -> `idx_repairs_sent_date`
- `customer_devices(received_date)` -> `idx_customer_devices_received_date`
- `device_images(device_id, upload_order)` -> `idx_device_images_device_order`

8. แก้ข้อความเพี้ยน (mojibake) ที่พบ
- แก้ไฟล์ `src/pages/admin/admin_send_to_serve.php`

## ไฟล์ backup config ที่สร้างไว้

- `C:\xampp\mysql\bin\my.ini.bak_slowlog`
- `C:\xampp\php\php.ini.bak_opcache`

## วิธีตรวจอาการช้าต่อจากนี้

1. เปิดไฟล์ `C:\xampp\mysql\data\mysql-slow.log`
2. หา query ที่ใช้เวลาสูงหรือถูกเรียกถี่
3. จูน query/เพิ่ม index ตาม query ที่เจอจริง

