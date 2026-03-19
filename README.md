# ระบบจัดการงานซ่อมและคลังอะไหล่ (Repair and Spare Parts Inventory Management System)

ระบบเว็บสำหรับบริหารงานซ่อมและสต็อกอะไหล่ พัฒนาด้วย PHP + MySQL เพื่อให้ทีมงานสามารถติดตามงานซ่อมได้ครบวงจร ตั้งแต่รับเครื่องไปจนปิดงาน พร้อมควบคุมการเบิกอะไหล่และการยืม-คืนอุปกรณ์

ระบบรองรับการทำงาน 3 บทบาทหลัก:
- `admin` รับงานและประสานงานซ่อม
- `service` ดำเนินการซ่อมและอัปเดตสถานะงาน
- `stock` ดูแลคลังอะไหล่และอุปกรณ์ยืม

## จุดเด่นของระบบ

- รับเครื่องลูกค้าและสร้างใบงานซ่อม
- ส่งต่องานระหว่าง Admin และ Service ได้เป็นขั้นตอน
- ติดตามสถานะงานซ่อมตั้งแต่ `received` จน `closed`
- รองรับการขอเบิกและอนุมัติอะไหล่ พร้อมตัดสต็อกอัตโนมัติ
- จัดการอุปกรณ์ยืม (ยืม/คืน)
- บันทึกประวัติการใช้งาน (Activity Log) และการแจ้งเตือน

## เทคโนโลยีที่ใช้

- PHP (mysqli)
- MySQL/MariaDB
- jQuery + DataTables
- โครงสร้างโปรเจกต์ที่ใช้งานกับ XAMPP ได้ทันที

## โครงสร้างโปรเจกต์

```text
.
|-- public/                  # ไฟล์หน้าเว็บที่เรียกใช้งานจริง
|-- src/                     # โค้ดหลักของระบบ
|-- database/fusion_stock.sql
|-- tests/run_smoke.php
|-- scripts/
|-- docs/
`-- uploads/
```

## วิธีติดตั้งแบบรวดเร็ว (XAMPP)

1. วางโปรเจกต์ไว้ที่ `C:\xampp\htdocs\`
2. เปิด `Apache` และ `MySQL` ใน XAMPP Control Panel
3. นำเข้าฐานข้อมูล:
   - เปิด `http://localhost/phpmyadmin`
   - สร้าง/เลือกฐานข้อมูลชื่อ `fusion_stock`
   - Import ไฟล์ `database/fusion_stock.sql`
4. ตรวจสอบไฟล์ตั้งค่า `src/config/config.php` ให้ตรงกับเครื่อง:
   - host: `localhost`
   - user: `root`
   - password: `` (ค่าว่างตามค่าเริ่มต้น)
   - database: `fusion_stock`
5. เข้าใช้งานระบบ:
   - `http://localhost/<your-project-folder>/`
   - ไฟล์ `index.php` ที่ root จะ redirect ไป `public/index.php`

## บัญชีเริ่มต้นสำหรับทดสอบ

| บทบาท | Username | Password |
|---|---|---|
| Admin | `admin` | `admin123` |
| Stock | `stock` | `stock123` |
| Service | `service` | `service123` |
| Service (เพิ่มเติม) | `service2` | `service123` |

## การทดสอบระบบ (Smoke Test)

รันจากโฟลเดอร์โปรเจกต์หลัก:

```powershell
C:\xampp\php\php.exe tests\run_smoke.php
```

ผลลัพธ์ที่คาดหวัง:
- `0` = ผ่าน
- `1` = ไม่ผ่าน

## สคริปต์ที่มีให้ใช้งาน

- `scripts/seed_real_test_data.php` สำหรับสร้างข้อมูลทดสอบ
- `scripts/archive_old_jobs.php` สำหรับจัดเก็บ/ย้ายงานเก่า

## เอกสารเพิ่มเติม

- `docs/README_3ROLES.md` อธิบาย workflow ตามบทบาท
- `docs/PERFORMANCE_TUNING.md` แนวทางปรับแต่งประสิทธิภาพ
- `docs/DB_SCALE_GUIDE.md` แนวทางขยายฐานข้อมูล
- `docs/ARCHIVE_JOBS.md` แนวทางจัดการงานเก่า
- `docs/FILE_REGISTRY.md` สรุปรายการไฟล์สำคัญ

## หมายเหตุ

- ระบบล็อกอินเปรียบเทียบรหัสผ่านแบบ MD5 ตามข้อมูล seed ในฐานข้อมูล
- ควรตั้งสิทธิ์โฟลเดอร์ `uploads/` ให้ Apache/PHP เขียนไฟล์ได้
