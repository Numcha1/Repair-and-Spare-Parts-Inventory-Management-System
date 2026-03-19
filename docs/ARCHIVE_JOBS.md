# Archive Old Jobs

Archive old closed jobs from main tables to archive tables to reduce load.

## What gets archived

- `customer_devices` -> `customer_devices_archive`
- `repairs` -> `repairs_archive`
- `device_images` -> `device_images_archive`
- `part_requests` -> `part_requests_archive` (if table exists)

Rows are selected from `customer_devices` where:
- `status = 'closed'`
- `COALESCE(customer_return_date, received_date, DATE(created_at)) < cutoff_date`

Default cutoff is 6 months.

## Script

- `scripts/archive_old_jobs.php`

The script is safe for repeated runs and works in batches (transaction per batch).

## Run command

From `C:\xampp\htdocs\miniPoject`:

```bat
run_archive --dry-run
run_archive --months=6 --batch=200
```

Or run PHP directly from project root (`miniPoject/miniPoject`):

```powershell
C:\xampp\php\php.exe scripts\archive_old_jobs.php --dry-run
C:\xampp\php\php.exe scripts\archive_old_jobs.php --months=6 --batch=200
```

## Useful options

- `--months=N` default `6`
- `--batch=N` default `200`
- `--max-batches=N` default `0` (unlimited)
- `--dry-run` preview only

## Recommended schedule

Run monthly:

1. `run_archive --dry-run`
2. Validate counts
3. `run_archive --months=6 --batch=200`

## Notes

- Archive tables are auto-created if missing.
- Script verifies copied rows before deleting from main tables.
- Service notification tables are cleaned automatically by FK cascade when related repairs/devices are deleted.
