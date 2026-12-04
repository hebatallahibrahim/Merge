# Merge go-live runbook

How the live Water Wells (WMS) data and the live CRS data move into this app, which runs both modules on one domain and one database.

Rehearsed on 28 November 2026. The rehearsal used a read-only dump of the live WMS database and the CRS backup of 25 November 2026. Both were loaded into a local MariaDB 10.4; live runs MariaDB 11.8. Timings below are from that rehearsal.

## Before the day

- **Domain.** `baitulmaalprograms.opdev.ai` (named 28 November 2026). Set `APP_URL=https://baitulmaalprograms.opdev.ai` and create its database. Point the domain at the app's `public` folder, with HTTPS.
- **Addresses.** Water Wells is at `/wells` and the CRS at `/crs`, with one sign-in at `/wells/login`. Every old `/admin/...` address (bookmarks, emails, notifications already sent) is sent on to the same page under `/wells`.
- **Code.** This repository's `main` must include everything live WMS runs. In the rehearsal, live ran WMS `feat/top-menu` (`8562550`), three commits ahead of what this repo had. They were merged in on 28 November. Check again on the day: `git log` on the live server against this repo.
- **Assets.** Build `public/build` elsewhere, because the server has no Node. It now includes the CRS panel theme and the CRS Excel preview (`xlsx` package).
- **CRS code.** The CRS developer is still working. Last synced at CRS `778b3df` (4 December 2026), and WMS at `a84dc52` (live WMS that day). Sync again just before the day (see `tools/crs/README.md`) and compare with what live CRS runs.
- **CRS files.** The live CRS is at `~/domains/touristella.com/public_html/baitulmaal`. Only three folders under its `storage/app` hold files that the data points at:
  - `private/user-avatars`
  - `private/program-discussions`
  - `templates`

  On 28 November that came to 797 KB, and every file the live data named was present. Leave behind `backups` (140 MB of the CRS's own database backups, full of personal data), `livewire-tmp`, the logs, and `public` (leftover import files). The import copies the files itself; see `--files` below.
- **Donor email.** Donor Care's "Send email" goes to real donors straight away, through the app's mail settings (`MAIL_*` in `.env`), not a queue. Before go-live, agree the sending address and name with the client, set `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`, and send one email to a staff address. The template wording in `App\Domain\Donation\Support\DonorEmailTemplates` is a first draft for the client to replace.
- **Decisions taken on 28 November 2026:**
  1. On an email that exists in both systems, the wells sign-in (name and password) wins, and the account keeps its CRS roles. In the rehearsal no emails clashed: live WMS has 1 account and the CRS has 8.
  2. Everyone in the CRS also opens Water Wells with the matching role: `super_admin` and `admin` become Administrator, `programs_operation` becomes Operations, and `compliance_manager` becomes Viewer. The admins are the same people on both sides, so a wells Administrator also becomes CRS `super_admin`. See `App\Platform\GrantMergedAccess`.
  3. `super_admin` gets `View:UserManagement`. The CRS data lacks it, so `/crs/user-management` returned 403 even to super admins.
  4. One numbering system, as in the CRS: one running number per year shared by programmes and wells (`App\Platform\ProgrammeNumbers`). Before the merge the wells module gave out P-IH-WSH-2026-00437 to 00439 while the CRS already held those numbers (P-IH-HCR-2026-00437, P-IH-EDU-2026-00438 and 00439). Those wells get new numbers; in the rehearsal they became 00520 to 00522. Each well's field history keeps its old code. Tell Donor Care, since donors may have been sent the old codes.

## On the day

1. **Freeze both systems.** No data entry in the CRS or the WMS from here on.
2. **Back up both.**
   - Run `mysqldump` of the live WMS database and keep it in `~/backups/wms/`.
   - Make a new CRS backup from the CRS Backup page.
3. **Load the WMS data** into the new database, if it isn't the same one. Dumps from MariaDB 11.8 start with a `/*M!999999\- enable the sandbox mode */` line, which older clients reject. Strip it.
4. **Deploy this app**, then run:
   - `php artisan migrate --force` (8 s). It adds the CRS tables, the merged users and the well link.
   - `php artisan crs:import-dump <crs-backup.sql> --fresh --files=<crs>/storage/app` (30 s). It does all of the following:
     - loads the CRS data;
     - merges accounts by email;
     - copies the CRS files, moving each avatar to its user's new ID (CRS user 8 became user 7 in the rehearsal);
     - renumbers wells whose number a CRS programme already holds (decision 4, `wells:renumber-shared`);
     - links wells to their programmes (693 of 705 in the rehearsal);
     - applies decisions 2 and 3 (`merge:grant-access`), after which all 9 accounts opened both modules.

     The CRS folder must be readable from the new app. On the same server, give its path; otherwise copy the three folders across first.
   - `php artisan wms:lifecycle-sync --backfill`, unless the WMS dump already has every well's phase (live WMS ran it on 2 December 2026). Without it the Phase, Sub-Phase and Step columns on the wells list stay empty; it took a few seconds for 706 wells on the test copy.
   - `php artisan optimize:clear && php artisan optimize`
5. **Check** with the queries below.
6. **Virtuous stays off.** Phase one goes live without Virtuous (client, 28 November 2026). Leave `VIRTUOUS_PUSH_ENABLED` unset or false. Live holds 61 `PushProjectUpdateToVirtuous` jobs (14 Oct to 15 Nov 2026), queued before the switch existed. With the push off, a queue worker finishes them without calling Virtuous. Nothing new is queued.
7. **Open both modules** and click through. In the rehearsal, all 51 panel pages loaded and the avatar showed under its new ID.

Running `crs:import-dump --fresh` a second time is safe:
- It replaces the CRS rows and keeps what the wells side wrote to the shared `notifications` and `activity_log` tables.
- It applies the access decisions again, which its reload of the CRS roles would otherwise undo.
- A failed run rolls back completely. A mistyped `--files` folder stops the run before anything is loaded.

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
