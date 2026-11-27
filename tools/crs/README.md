# CRS port tools

The CRS (Baitulmaal programmes) is still developed in its own repository. These scripts bring its code into this app as the `App\Crs` module (panel at `/crs`).

## Syncing later CRS changes

1. Pull the latest CRS into a separate folder.
2. Delete what the port wrote last time: `app/Crs`, `resources/views/crs`, `resources/views/components/crs` and `public/crs-assets`.
3. Run `php tools/crs/port-crs.php <crs-folder> .`
4. Review `git diff`, then run the tests.

The script copies the CRS code and rewrites it on the way in. It moves classes into the `App\Crs` namespace, renames the `projects` table to `crs_projects`, and moves the panel to `/crs`. Each targeted patch must match, or the script stops. When it stops, the CRS has changed the code around that patch, so update the patch to fit.

## Schema

`gen-crs-migration.php <schema.sql>` prints Blueprint code from the CREATE TABLE statements in a CRS backup. It was used to write `database/migrations/2026_11_26_000001_create_crs_tables.php`. If the CRS adds a migration, add a new migration here for that change. Don't edit the shipped one.

## Data

`php artisan crs:import-dump <backup.sql> --fresh` loads a CRS backup (the CRS Backup page format) into the CRS tables.
