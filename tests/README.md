# Smoke Tests

## Purpose

`run_smoke.php` is a non-destructive CLI smoke test for core repair flow.

It checks:
- Database connection and required tables
- Create test device + test repair (`pending`)
- Notification sync and read state
- Service claim flow (`received` -> `sent_to_service`)
- Repair completion flow (`completed` + device `repaired`)
- Activity log insert/query

At the end, it automatically cleans up test data.

## Run

From project root (`miniPoject/miniPoject`):

```powershell
C:\xampp\php\php.exe tests\run_smoke.php
```

## Notes

- Make sure MySQL is running and database `fusion_stock` is available.
- This test writes temporary rows during execution, then deletes them in cleanup.
- Exit code:
  - `0` = pass
  - `1` = fail
