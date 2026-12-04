# CRS port tools

The CRS (Baitulmaal programmes) is still developed in its own repository. These scripts bring its code into this app as the `App\Crs` module (panel at `/crs`).

## Syncing later CRS changes

1. Pull the latest CRS into a separate folder.
2. Delete what the port wrote last time: `app/Crs`, `resources/views/crs`, `resources/views/components/crs` and `public/crs-assets`.
3. Run `php tools/crs/port-crs.php <crs-folder> .`
4. Review `git diff`, then run the tests.

The script copies the CRS code and rewrites it on the way in. It moves classes into the `App\Crs` namespace, renames the `projects` table to `crs_projects`, and moves the panel to `/crs`. Each targeted patch must match, or the script stops. When it stops, the CRS has changed the code around that patch, so update the patch to fit.

### Outside the script

Some CRS changes need hand edits here, because the files are this app's own:
- **Routes.** The CRS routes outside its panel are kept in `routes/crs.php`, with `/admin` changed to `/crs`. Add any new ones there.
- **Packages and Vite.** New npm packages go into `package.json`, and new Vite entries into `vite.config.js` (CRS ones under `resources/js/crs`). The Excel preview (`attachment-workbook.js`, from CRS `f08b341`) needed both: the `xlsx` package from the SheetJS CDN, and its own entry.
- **`bootstrap/app.php`** stays this app's own.

The last sync was CRS `778b3df` (4 December 2026), with WMS at `a84dc52`. CRS migrations since the last sync go into one migration here (`2026_12_04_000200_bring_crs_schema_to_778b3df.php` is the example).

## Accounts

Both modules share one `users` table and one model, `App\Models\User`. The script doesn't copy the CRS `app/Models/User.php`. It writes a stub that makes `App\Crs\Models\User` an alias of `App\Models\User`.

The CRS user behaviour (roles, avatar, comment relations, activity log) lives in `app/Models/Concerns/HasCrsAccount.php`. If the CRS changes its User model, the script prints a note. Bring the change into that trait by hand, then update `CRS_USER_SHA1`.

Sign-in is shared: the CRS panel has no login page of its own, and guests go to `/login`. Patches also cover the CRS Users screen. Deleting a user there only takes away their CRS access when they also open the wells. Name, email and password are locked for anyone who doesn't run both modules' accounts.

## Wells

A well can point at the CRS programme that paid for it (`projects.crs_project_id`). The link is set on the well, in the wells module only. The CRS shows a programme's wells read-only.

- Wells brought over from the CRS keep the programme's code (`CODE` or `CODE-1`, `CODE-2`, ...), so they are linked automatically when saved. `php artisan wells:link-crs` links older ones, and `crs:import-dump` runs it too.
- Wells the wells module numbered itself are linked by hand, on the well. The two systems number apart, so the same code can name different work.
- Patches add the hooks from `App\Platform\Wells\CrsProgrammeWells` to the CRS: the Wells column and the "Has wells" filter on the programmes list, and the Wells section in the programme window and on the edit page. The `wells` relation is declared in `AppServiceProvider`, not in the CRS model.

## Schema

`gen-crs-migration.php <schema.sql>` prints Blueprint code from the CREATE TABLE statements in a CRS backup. It was used to write `database/migrations/2026_11_26_000001_create_crs_tables.php`. If the CRS adds a migration, add a new migration here for that change. Don't edit the shipped one.

## Data

`php artisan crs:import-dump <backup.sql> --fresh` loads a CRS backup (the CRS Backup page format) into the CRS tables.

CRS accounts are merged into `users` by email. A wells account with the same email keeps its name, password and wells role, and gains the CRS roles. Every CRS user reference (comments, roles, notifications, the activity log) is moved to the merged ID. A row whose CRS user no longer exists is cleared, or left out when the column can't be empty. The command prints how many.

`--files=<crs>/storage/app` also copies the CRS uploads:
- discussion attachments, which keep their programme IDs;
- avatars, moved to the user's merged ID together with `avatar_path`, because the CRS only shows an avatar whose path names the user's own ID;
- the programme import template.

At the end the command runs `wells:renumber-shared`, `wells:link-crs` and `merge:grant-access`. See `docs/merge-go-live.md`.

## Numbering

Programmes and wells share one running number per year, as the CRS always had across its programme types (`App\Platform\ProgrammeNumbers`). A patch points the CRS `ProjectCode::nextSequence` at it, and the wells `ProjectIdGenerator` uses it too. `wells:renumber-shared` gives a new number to any well the wells module numbered before the merge with a number the CRS had already used.
