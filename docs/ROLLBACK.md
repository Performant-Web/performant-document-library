# Rolling back Performant Document Library

This page is for site owners and the people who run their sites. It says how to go back to an earlier plugin zip, what the plugin leaves in the database and in the uploads folder, and what deactivating stops. Each claim names the code that makes it.

## Going back to an earlier zip

- **Version 0.1.0 is the first release.** There is no earlier zip to go back to. To stop using the plugin, deactivate it (below). To remove it, delete it with the choice below.
- **For a later release:** keep the zip of the version you are on before you update. To go back, deactivate the newer version, delete it with "Keep documents and files when the plugin is deleted" ticked, and install the older zip. The documents, files and table are kept, so the older version finds them, but it reads only what it knows: for example, a document limited to chosen roles is treated as "Logged-in users only" by a version that predates roles. Check the changelog first for a schema change: the schema number is `perfdocs_db_version`, and migrations only move it up (`src/Lifecycle.php`, `migrate()`). An older version does not downgrade the schema, so do not roll back across a schema change without a backup.
- **Before any rollback, back up** the database and the `wp-content/uploads/performant-document-library/` folder (on multisite, each site's own uploads folder).

## Deactivating

Deactivating keeps everything. It only stops the plugin's work (`src/Lifecycle.php`, `deactivate()`):

- The daily clean-up is unscheduled on every site (`Core\Jobs::unschedule( 'cleanup' )`).
- The Document Library block prints nothing, a shortcode prints its own text, and a stable link (`?perfdocs_doc=<id>`) shows the front page.
- Downloads are no longer counted, the library and the Media → Document Library screen are not available, and the WP-CLI commands are not registered.
- The privacy-policy suggestion is no longer added (`Lifecycle::add_privacy_text()`). Text already saved in your privacy policy page stays as it is.
- The files are still in the uploads folder, and the folder's `.htaccess` (or NGINX rule, if you added one) still applies.

## What the plugin leaves in the database

Per site. Each item is removed by uninstall unless "Keep documents and files when the plugin is deleted" is ticked (`src/Lifecycle.php`, `uninstall_site()` and `delete_library()`):

| What | Where | Kept by deactivation | Removed by uninstall, Keep off | Removed by uninstall, Keep on |
| --- | --- | --- | --- | --- |
| Documents, their meta (access, date, end date, extra details, roles) | posts of type `perfdocs_doc`, meta `_perfdocs_*` | yes | yes | no, kept |
| Categories and document types | terms of `perfdocs_category` and `perfdocs_type` | yes | yes | no, kept |
| Versions and download counts | table `{prefix}perfdocs_versions` | yes | dropped | kept |
| Uploaded files | `wp-content/uploads/performant-document-library/` (the folder and everything in it) | yes | deleted | kept |
| Schema number | option `perfdocs_db_version` | yes | deleted | kept |
| Keep-data choice | option `perfdocs_keep_data` | yes | deleted | kept |
| Event log (30 days) | option `perfdocs_events` | yes | deleted | kept |
| Run state (protection check, missing files, held clean-up) | option `perfdocs_state` | yes | deleted | deleted |
| Job progress | option `perfdocs_jobs` | yes | deleted | deleted |
| Editor notices | transients `perfdocs_notice_*` (60 seconds) | yes | deleted | deleted |
| Scheduled clean-up | WordPress cron and Action Scheduler jobs in the `perfdocs` group | unscheduled | unscheduled | unscheduled |

Uninstall reads `perfdocs_keep_data` first. If that read fails with a database error, uninstall deletes nothing and stops (`uninstall_site()`).

On multisite, uninstall runs site by site, 100 sites at a time. Each site honours its own Keep choice.

## If an uninstall is cut short

Uninstall runs in one request. If the host stops it part way, the documents not yet deleted keep their rows in the table and their files in the uploads folder. Install the same version again and uninstall it again, or, once you have checked the table, remove the files by hand from the uploads folder. Do not drop the table by hand while documents remain: its rows are the only record of which file belongs to which document.

## Reinstalling after a Keep-on uninstall

With "Keep documents and files" ticked, a reinstalled plugin brings the library back as it was: the table, the schema number, the documents and the files are all still there (`set_up_site()` is safe to run again).
