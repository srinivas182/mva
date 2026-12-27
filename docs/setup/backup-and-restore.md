# Backup and restore (Sprint 15A)

## What is backed up, and where
| What | How | Where | Kept |
| --- | --- | --- | --- |
| Database (PostgreSQL) | Managed database: daily snapshots and point-in-time recovery | Database provider | Per provider plan (at least 7 days) |
| Database (our own copy) | `php artisan mva:backup` every night at 2:10 am IST (`pg_dump`, custom format) | `BACKUP_DISK` (S3 bucket in an Indian region in production) | Newest 14, plus one a week for 8 weeks |
| Uploads (OMR photos, contributions, 3D models, offline packs) | Bucket versioning on | Same S3 bucket region | 30 days of old versions |
| Database (off-site copy, Sprint 26D) | The same encrypted file, copied to `BACKUP_OFFSITE_DISK` | An S3 bucket in a **separate account** with Object Lock (compliance mode) | The lock period (35 days suggested): nobody, including this server, can delete or change it |
| Secrets (`.env`, `APP_KEY`, `BACKUP_KEY`) | Not in any backup. Keep them in the team password manager | — | — |

`APP_KEY` must be the same after a restore: integration keys and other encrypted fields cannot be read without it.

## Encryption and the off-site copy (Sprint 26D)
- **Backups are encrypted** before they leave the server, with their own key: libsodium secretstream (XChaCha20-Poly1305), every 1 MB authenticated. Make the key once with `php artisan mva:backup-key` and put it in `BACKUP_KEY` and in the password manager. Without it, no backup can be opened, so keep two copies held by different people.
- **Off-site, undeletable:**
  1. Create a bucket in a separate cloud account, in Mumbai, with Object Lock on (compliance mode, 35 days) and versioning.
  2. Give MVA a key that can only `PutObject` to it, then set `BACKUP_OFFSITE_DISK=offsite` and the `OFFSITE_*` variables.
  3. Ransomware, or someone with this server's keys, can then neither delete nor encrypt those copies.
  A failed off-site copy alerts HQ (HQ → Security), and the local backup still counts.
- **The weekly drill decrypts the backup too**, so it proves the key works as well as the file.

## Restore drill
- **Automatic:** every Sunday at 4:20 am IST, `mva:backup-verify` downloads the latest backup and checks its checksum. It then reads the backup back: for PostgreSQL it lists the archive and checks that every table is present; on SQLite it runs an integrity check and compares row counts.
- **Result:** shown on HQ → System health. A failed drill turns the Backups check red.
- **Manual:** HQ → System health → "Run restore drill".

## Full restore (PostgreSQL), step by step
1. **Stop writes.** Run `php artisan down`, then stop the queue workers and the scheduler.
2. **Prefer the managed snapshot.** If the provider's point-in-time recovery covers the time you need, use it: it is faster and loses less data. Stop here.
3. **Otherwise, start from MVA's own backup.** Download the newest file from the backup disk (`backups/mva-YYYYMMDD-HHMMSS.dump.enc`), or from the off-site bucket if the backup disk was lost.
4. **Check the file:** `sha256sum` it and compare with the value shown on HQ → System health. Then decrypt it: `php artisan mva:backup-decrypt mva-….dump.enc mva-….dump` (needs `BACKUP_KEY`).
5. **Create an empty database** and restore into it:
   `pg_restore --no-owner --no-privileges -h HOST -U USER -d NEW_DB mva-….dump`
6. **Point the app at the new database** (`DB_DATABASE`), then run `php artisan migrate --force`. This adds any newer migrations.
7. **Bring the app back:** `php artisan up`, then start the queue workers and the scheduler. Check that HQ → System health is green.
8. **Tell students on the WhatsApp channel** if any data from after the backup was lost. Their phones re-send offline progress the next time they connect.

## Practise it
Run a full restore into a scratch database once before the pilot and once a term. Write down the date and how long it took in `docs/sprints`.
