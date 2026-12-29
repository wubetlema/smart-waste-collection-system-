# Database backup and restore

The database contains user accounts, reports, collection history, routes, and
audit records. Back it up on a schedule and verify restores regularly.

---

## Automated daily backup

The application ships a built-in `db:backup` Artisan command. It:

- Runs `mysqldump` with `--single-transaction` (non-blocking on InnoDB).
- Encrypts the dump with AES-256-CBC before writing it to disk.
- Writes to `storage/app/backups/` — outside `public/` and outside the Git
  repository.
- Prunes backups older than the configured retention window.
- Logs success and failure through Laravel's standard log channel.

The scheduler fires this command every day at 02:00. The scheduler itself
requires one cron entry on the server:

```
* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
```

---

## Required environment variables

Add these to `.env` before the first backup runs. Never commit `.env` to Git.

```env
# 32-character random key — generate once and store in your secrets manager:
#   php artisan tinker --execute "echo \Illuminate\Support\Str::random(32);"
BACKUP_ENCRYPTION_KEY=your-32-character-random-key-here

# Days to keep backups (default 30)
BACKUP_RETENTION_DAYS=30

# Override if mysqldump is not on the system PATH
# MYSQLDUMP_PATH=/usr/bin/mysqldump

# Override if you want backups on a separate mount or network share
# BACKUP_DISK_ROOT=/mnt/backups/smartwaste
```

> Store `BACKUP_ENCRYPTION_KEY` separately from the backup files themselves.
> A key stored next to the backup it protects provides no meaningful protection.
> Use a password manager, secrets manager, or offline key store.

---

## Manual backup

Run a backup at any time:

```bash
php artisan db:backup
```

Validate configuration without writing any files:

```bash
php artisan db:backup --dry-run
```

Backups are written to the `backups` disk. The default path is
`backend/storage/app/backups/smartwaste_YYYYMMDD_HHMMSS.sql.enc`.

---

## Backup storage

The `backups` filesystem disk is configured in `config/filesystems.php`. It
points to `storage/app/backups/` by default. This directory is:

- Inside `storage/`, which is excluded from the web root.
- Not reachable via any public URL.
- Not tracked by Git (`.gitignore` excludes `storage/`).

For production, override `BACKUP_DISK_ROOT` to a path on a separate disk,
network share, or object storage mount. Keeping backups on the same disk as the
application reduces their value: a disk failure or ransomware event would
destroy both simultaneously.

---

## Restore procedure

### Step 1 — Decrypt the backup

```bash
php artisan db:backup --decrypt=smartwaste_YYYYMMDD_HHMMSS.sql.enc
```

This writes `smartwaste_YYYYMMDD_HHMMSS.sql` alongside the encrypted file on
the `backups` disk. The decrypted file is uncompressed SQL — delete it after
the restore is confirmed.

### Step 2 — Import into a restore database

Always restore into a separate, empty database first. Never import directly
over the live production database without validating the dump.

```bash
# Create the restore target
mysql -u root -p -e "CREATE DATABASE smartwaste_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# Import
mysql -u root -p smartwaste_restore < /path/to/backups/smartwaste_YYYYMMDD_HHMMSS.sql
```

### Step 3 — Verify the restore

Check that expected tables and recent rows are present:

```sql
USE smartwaste_restore;
SHOW TABLES;
SELECT COUNT(*) FROM users;
SELECT COUNT(*) FROM reports;
SELECT MAX(created_at) FROM audit_logs;
```

### Step 4 — Promote (if replacing production)

Only after verification, rename or swap the databases:

```sql
-- Rename approach (MySQL 8.0+, adjust to your procedure)
RENAME TABLE smartwaste_kombolcha.users   TO smartwaste_restore.users_bak;
-- or take the application offline, drop the live schema, rename restore to live
```

Delete the unencrypted `.sql` file when finished:

```bash
rm /path/to/backups/smartwaste_YYYYMMDD_HHMMSS.sql
```

---

## Restoration testing

The restore procedure above should be run against a recent backup:

- **Before every major schema migration** (run `php artisan migrate --pretend`
  first, then test restore to confirm rollback is possible).
- **At least once per quarter** as a scheduled drill.
- **Immediately after any change to the backup configuration or key**.

Record the result of each test: date, backup file used, row counts verified,
and the person who ran it. Keep the log outside the application repository.

---

## Recovery of accidentally deleted records

The application writes an audit log entry for every significant deletion.
Locate the event in `audit_logs`:

```sql
SELECT * FROM audit_logs
WHERE event LIKE '%delete%' OR event LIKE '%destroy%'
ORDER BY created_at DESC
LIMIT 50;
```

The `old_values` column contains a JSON snapshot of the row taken before the
delete. You can reconstruct the original values from that snapshot.

If the audit log does not contain the row, restore from the most recent backup
that pre-dates the deletion, extract the affected rows, and re-insert them into
the production database using the restore procedure above but targeting only the
relevant table.

---

## Retention policy

| Frequency | Copies kept | How |
|---|---|---|
| Daily | 30 (default) | Automatic — `BACKUP_RETENTION_DAYS=30` |
| Weekly | Recommended: keep one per week for 3 months | Copy one daily backup to a separate `weekly/` path each Monday |
| Monthly | Recommended: keep one per month for 1 year | Copy one weekly backup to a separate `monthly/` path on the 1st |

The built-in command only manages daily retention automatically. Weekly and
monthly archiving must be implemented at the server or object-storage policy
level (e.g. S3 lifecycle rules, a cron script that moves files).

---

## Operational checklist

- [ ] `BACKUP_ENCRYPTION_KEY` is set in `.env` and stored in a secrets manager.
- [ ] The encryption key is stored separately from the backup files.
- [ ] Cron entry for `php artisan schedule:run` is active on the server.
- [ ] Backup directory is not under `public/` and not committed to Git.
- [ ] Laravel log is monitored for `db:backup` failure entries.
- [ ] A restore drill has been run against a recent backup and the result was recorded.
- [ ] Demo accounts (`admin@smartwaste.et`, collectors, citizens) do not exist in the production database.
