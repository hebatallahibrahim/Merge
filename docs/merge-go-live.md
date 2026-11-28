# Merge go-live runbook

How the live Water Wells (WMS) data and the live CRS data move into this app, which runs both modules on one domain and one database.

Rehearsed on 28 November 2026. The rehearsal used a read-only dump of the live WMS database and the CRS backup of 25 November 2026. Both were loaded into a local MariaDB 10.4; live runs MariaDB 11.8. Timings below are from that rehearsal.

## Before the day

- **Domain.** The client sets up the new domain and its database. It isn't named yet.
- **Code.** This repository's `main` must include everything live WMS runs. In the rehearsal, live ran WMS `feat/top-menu` (`8562550`), three commits ahead of what this repo had. They were merged in on 28 November. Check again on the day: `git log` on the live server against this repo.
- **Assets.** Build `public/build` elsewhere, because the server has no Node. It now includes the CRS panel theme.
- **CRS files.** Copy the CRS server's `storage/app/public` (avatars, attachments) into this app's `storage/app/public`. This step wasn't rehearsed.
- **Decisions the client still owes:**
  1. On an email that exists in both systems, the wells sign-in wins. In the rehearsal no emails clashed: live WMS has 1 account and the CRS has 8.
  2. The single live WMS account (an Administrator) gets no CRS role automatically. Say who should open both modules.
  3. The CRS `super_admin` role lacks `View:UserManagement`. This comes from the CRS data, and `/crs/user-management` returns 403 until it's granted.

## On the day

1. **Freeze both systems.** No data entry in the CRS or the WMS from here on.
2. **Back up both.**
   - Run `mysqldump` of the live WMS database and keep it in `~/backups/wms/`.
   - Make a new CRS backup from the CRS Backup page.
3. **Load the WMS data** into the new database, if it isn't the same one. Dumps from MariaDB 11.8 start with a `/*M!999999\- enable the sandbox mode */` line, which older clients reject. Strip it.
4. **Deploy this app**, then run:
   - `php artisan migrate --force` (8 s). It adds the CRS tables, the merged users and the well link.
   - `php artisan crs:import-dump <crs-backup.sql> --fresh` (30 s). It loads the CRS data, merges accounts by email and links wells to their programmes (693 of 705 in the rehearsal).
   - `php artisan optimize:clear && php artisan optimize`
5. **Check** with the queries below.
6. **Don't start a queue worker.** Live holds 61 `PushProjectUpdateToVirtuous` jobs (14 Oct to 15 Nov 2026). Integrations are phase two, so turn the Virtuous push off before any worker runs.
7. **Open both modules** and click through. The rehearsal loaded all 51 panel pages; the only failure was the 403 in decision 3.

Running `crs:import-dump --fresh` a second time is safe. It replaces the CRS rows and keeps what the wells side wrote to the shared `notifications` and `activity_log` tables. A failed run rolls back completely.

## Checks

```sql
-- every well kept, and linked where its code names a CRS programme
select count(*), sum(crs_project_id is not null) from projects;           -- 705, 693
-- no link points at a missing programme
select count(*) from projects p left join crs_projects c on c.id = p.crs_project_id
 where p.crs_project_id is not null and c.id is null;                      -- 0
-- CRS data in
select count(*) from crs_projects;                                         -- 2018
select count(*) from users;                                                -- WMS users + new CRS users
```

In the rehearsal, a column-by-column comparison against the untouched dump found no change to any well, payment, donation, contract, partner, stage history, document, engineering stage, notification or user. The only addition was the new link column.

The 12 unlinked wells all have older-style IDs (`PAK-DW-2026-0001`, `AFG-CW-2024-0024`, ...). Wells the WMS numbered itself are linked by hand, because the two systems number apart (see `tools/crs/README.md`).

## Going back

The old WMS and CRS keep running on their own domains, untouched, until the switch is accepted. To go back, point people at the old addresses again. Data entered in the new app after go-live would have to be re-entered there.
