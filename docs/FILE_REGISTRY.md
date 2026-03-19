# Project Structure (Tree)

```text
miniPoject/
|-- .zencoder/
|-- .zenflow/
|-- assets/
|   `-- css/
|       `-- style.css
|-- database/
|   `-- fusion_stock.sql
|-- docs/
|   |-- ARCHIVE_JOBS.md
|   |-- FILE_REGISTRY.md
|   |-- DB_SCALE_GUIDE.md
|   |-- PERFORMANCE_TUNING.md
|   `-- README_3ROLES.md
|-- public/                         # route wrappers (web entry)
|   |-- index.php
|   |-- login.php
|   |-- logout.php
|   |-- admin_dashboard.php
|   |-- admin_receive_device.php
|   |-- adminReceviceDevice.php
|   |-- admin_send_to_service.php
|   |-- admin_receive_from_service.php
|   |-- admin_close_job.php
|   |-- admin_view_repairs.php
|   |-- admin_customer_devices.php
|   |-- admin_get_repair_details.php
|   |-- admin_borrow.php
|   |-- admin_parts.php
|   |-- admin_items.php
|   |-- admin_return_history.php
|   |-- admin_send_to_serve.php
|   |-- stock_dashboard.php
|   |-- stock_parts.php
|   |-- stock_devices.php
|   |-- stock_approve_requests.php
|   |-- stock_add_machine.php
|   |-- stock_reports.php
|   |-- stock.php
|   |-- service_dashboard.php
|   |-- service_repairs.php
|   |-- service_request_parts.php
|   |-- service_get_repair_details.php
|   |-- serve_dashboard.php
|   |-- serve_repairs.php
|   |-- serve_request_parts.php
|   |-- serve_parts.php
|   |-- serve_items.php
|   |-- borrow.php
|   |-- return.php
|   |-- history.php
|   `-- update_repair_detail.php
|-- src/
|   |-- auth/
|   |   `-- auth_check.php
|   |-- config/
|   |   `-- config.php
|   |-- helpers/
|   |   `-- date_helper.php
|   |-- components/
|   |   |-- head.php
|   |   |-- popup.php
|   |   `-- navbars/
|   |       |-- admin_navbar.php
|   |       |-- stock_navbar.php
|   |       |-- service_navbar.php
|   |       |-- serve_navbar.php
|   |       `-- navbar.php
|   `-- pages/                      # real page logic
|       |-- admin/
|       |   |-- admin_dashboard.php
|       |   |-- admin_receive_device.php
|       |   |-- adminReceviceDevice.php
|       |   |-- admin_send_to_service.php
|       |   |-- admin_receive_from_service.php
|       |   |-- admin_close_job.php
|       |   |-- admin_view_repairs.php
|       |   |-- admin_customer_devices.php
|       |   |-- admin_get_repair_details.php
|       |   |-- admin_borrow.php
|       |   |-- admin_parts.php
|       |   |-- admin_items.php
|       |   |-- admin_return_history.php
|       |   `-- admin_send_to_serve.php
|       |-- stock/
|       |   |-- stock_dashboard.php
|       |   |-- stock_parts.php
|       |   |-- stock_devices.php
|       |   |-- stock_approve_requests.php
|       |   |-- stock_add_machine.php
|       |   |-- stock_reports.php
|       |   `-- stock.php
|       |-- service/
|       |   |-- service_dashboard.php
|       |   |-- service_repairs.php
|       |   |-- service_request_parts.php
|       |   |-- service_get_repair_details.php
|       |   |-- serve_dashboard.php
|       |   |-- serve_repairs.php
|       |   |-- serve_request_parts.php
|       |   |-- serve_parts.php
|       |   |-- serve_items.php
|       |   `-- update_repair_detail.php
|       `-- common/
|           |-- index.php
|           |-- login.php
|           |-- logout.php
|           |-- borrow.php
|           |-- return.php
|           `-- history.php
|-- scripts/
|   |-- seed_real_test_data.php
|   `-- archive_old_jobs.php
|-- tests/
|   |-- README.md
|   `-- run_smoke.php
|-- uploads/
|   |-- .htaccess
|   |-- device_images/
|   `-- *.jpg / *.jfif / ...
`-- index.php                       # redirects to public/index.php
```

## Notes
- `public/` is the web entry layer.
- `src/pages/` contains real page logic split by role (`admin`, `stock`, `service`, `common`).
- Legacy shim files in `src/pages` were removed.
