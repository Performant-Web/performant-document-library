# Release read: v0.1 against SPEC

Commit read: `8533365`. Date: 2026-12-24. Read by an AI agent session, once, for the v0.1 release.

## How far the read went

Read line by line: `src/Rest.php`, `src/Front/Download.php`, `uninstall.php`, the main file, the form handlers named below. Searched by pattern across all of `src/`: every `$wpdb` call, every capability or nonce check, every route and `admin_post_` hook, every output call in `src/Front/LibraryTable.php`. **Not read line by line:** `Versions.php`, `Upload.php`, `Store.php`, `Cli.php`, `Lifecycle.php`, `Status.php`, `Query.php`, `Library.php`, `Embed.php`, `BulkAdd.php`, `Screen.php`, `Core/*`, `DocumentEditor.php` past its first 120 lines. A second read of those is still open.

## Security look

| Entry point | Capability | Nonce | Input | Output / SQL | Seen |
| --- | --- | --- | --- | --- | --- |
| `GET performant-docs/v1/documents` (public) | none, by design | none, read-only | every parameter checked by `Rest::refuse()` (digits only, fixed lists, 100-character search, `per_page` 10 to 100) | rows rendered by `LibraryTable` with `esc_html`, `esc_attr`, `esc_url` | read |
| `GET performant-docs/v1/status` | `DocumentType::capability()`; 401 logged out, 403 otherwise | n/a | none | counts only | read |
| Stable link `?perfdocs_doc=` | F2 table in `Download::decide()` | none, read-only | id must match `^[1-9][0-9]*$`; `v` likewise | headers built from the stored row; `nosniff` on every 200; `inline` only for PDF and raster images | read |
| `admin_post` bulk add, version make-current and remove, "Check now", "Keep data" | checked in each handler (`current_user_can` and `wp_verify_nonce`); `nopriv` variants refuse | yes | seen in `BulkAdd`, `Screen`, `DocumentEditor` (`verified()`, version handlers) | prepared statements throughout (grep) | handler headers read, bodies not all |
| Document edit form (meta boxes) | `verified()`: nonce plus capability | `perfdocs_editor_<id>` | text fields cut to length, description cleaned | | first 120 lines read |
| WP-CLI `performant-docs` (list, add, add-version, verify, protection) | WP-CLI runs as the server user by design | n/a | | bounded by the caps | registration read, bodies not |
| Uninstall | `uninstall.php` loads only when requirements are met, then `Lifecycle::uninstall()` | n/a | | `perfdocs_keep_data` read with a prepared query; options deleted by prefix with `esc_like` | read |

No SQL found that is built from request input without `prepare()`; the `phpcs:ignore` lines on `$wpdb` calls are table names or placeholders lists built by the caller. Multisite: `Lifecycle` walks sites in pages of 100 (read at the table-name line only); `MultisiteTest` exists and runs in the gate.

## "Must never": what proves each

The proof column names the test file SPEC §12 assigns. That the file exists and the gate passes was checked; each assertion was not re-read except where noted.

| # | Rule | What proves it |
| --- | --- | --- |
| 1 | No stored name or file address shown | `tests/e2e/leak.spec.ts`, `StoreTest` (`test_put_copies_under_a_random_name...`, `test_two_puts_give_different_names`). Read: `Download::send` never redirects to a file; headers carry only the cleaned file name. |
| 2 | No file to someone who may not have it | `DownloadTest` (18 tests), `tests/e2e/download.spec.ts`. Read: `decide()` returns 404 for non-published or `v` requests from non-managers, 302 to login for members documents when logged out. |
| 3 | Nothing stored about a visitor | `CounterTest::test_count_is_one_update_and_only_downloads_change`, `tests/e2e/privacy.spec.ts`. Read: `Counter::count` called with ids only. |
| 4 | No version lost | `VersionsTest`, `CleanupTest`, `UninstallTest`, `StoreTest::test_delete_refuses_names_it_did_not_make`, `test_delete_keeps_a_file_named_with_a_trailing_newline`. |
| 5 | No broken link | `tests/e2e/permalinks.spec.ts`, `versions.spec.ts`. Link is `home_url( '/?perfdocs_doc=<id>' )` (`Download::link`), independent of permalinks. |
| 6 | Nothing uploaded is run | `UploadTest` (17 tests), `DownloadTest`. Read: `Content-Type` from `Upload::type_for`, `INLINE_TYPES` is pdf and raster only. |
| 7 | No unbounded work | `tests/e2e/budgets-large.spec.ts`, `large-file.spec.ts`; `Download::stream` reads 64 KB chunks; REST `per_page` capped at 100. |
| 8 | Contact nothing | `tests/e2e/org/no-outbound.spec.ts`. Seen by hand: loading the plugin's screen and editor requested nothing off the site from our code (the one failed request was WordPress's own admin-bar avatar on gravatar.com, which the sandbox can't resolve). |

## Parity table, v0.1 rows

Each row is the SPEC §7/§8 flow it points at, with the spec that SPEC §12 names for it. Rows marked "seen" were also used by hand.

| Row | Proof |
| --- | --- |
| Table layout; search; sortable; columns; filters; responsive | `library.spec.ts`, `LibraryTest`, `QueryTest`; table and filter form seen at 1280 and 390 px |
| File types per F1, script files never | `UploadTest` |
| List all or chosen categories and types; only published | `QueryTest`, `EmbedTest`, `embed.spec.ts`; a "Logged-in users only" document was absent for a logged-out visitor (seen) |
| One download link, filter for markup | `LibraryTest`, `DownloadTest`; link seen |
| Documents per page 10 to 100 | `RestTest`, `EmbedTest` |
| Lazy loading by page | `RestTest`, `library.spec.ts` |
| Shortcode and block | `EmbedTest`, `embed.spec.ts`; the shortcode is `[performant_document_library]` (seen working) |
| One submenu under Media, no Media Library attachments | `tests/e2e/org/menus.spec.ts`, `StoreTest`; seen under Media |
| Categories and types | `DocumentTypeTest`; the editor boxes were seen |
| Bulk add, and from the command line | `BulkAddTest`, `bulk-add.spec.ts`, `CliTest`; CLI `add` seen working with two files |
| Version control | `VersionsTest`, `versions.spec.ts`; Versions table seen |
| Filter dropdowns; file size and type columns | `QueryTest`, `LibraryTest`; seen ("PDF, 198.0 B") |
| "Logged-in users only" per document | `DownloadTest`, `download.spec.ts` |
| Folder check, WP-CLI, Copy diagnostics, Site Health | `ProtectionCheckTest`, `StatusTest`, `DiagnosticsTest`, `CliTest`, `screen.spec.ts`; the folder check section was seen ("Not checked yet"), **not pressed** |

## Used by hand

Dev site (`http://localhost:8888`), a real Chrome, 1280 px and 390 px wide, logged out, as admin and (third pass) as a subscriber. Second pass, 2026-12-25 (issue #138), on a fresh site: documents added with `wp performant-docs add` (a 100+ character title with a category and a type; three plain ones; one members-only whose title holds `<b>`, `&`, quotes and `<script>`), a second version added with `add-version`, and a page holding the shortcode. Third pass, 2026-12-25 (#140): fresh site, documents by `wp performant-docs add`; no screenshots, measured figures from Chrome DevTools instead (the sandbox cannot upload images). Earlier screenshots were looked at, not committed.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Library on a page (F4/F5) | Table, search, category, type and sort controls. The long title wraps onto 15 lines because the theme's column is narrow (as the first pass saw); nothing overflows sideways; the members-only document is absent logged out. Logged in as admin it shows, with the markup printed as text (no bold, no script run). | Cards with labelled fields. A document with no category or type now prints no empty "Categories" or "Type" label (fixed by #137). The theme's floating search button sits over a card; it is the theme's. |
| Empty state | Third pass (#140): searched for `zzzznothing`; "No documents match. Clear the search to see all documents." with a Clear link; no sideways scroll (`scrollWidth` 1280 at a 1280 px window). The Clear link in the page after the search is the REST address, which the page script intercepts (it went back to `/library/`); the server-rendered Clear link is `/library/`. | Search for a word nothing matches: "No documents match. Clear the search to see all documents." with a Clear link. Reads well. |
| Download by stable link (F2) | First pass: started a download and counted it. | Not repeated. |
| Our screen under Media (F6) | Header line, counts, buttons, Folder protection, bulk form (now with Reports and Policy boxes), Most downloaded ("No downloads counted yet."), the keep-data box and Copy diagnostics all fit; nothing cut off. | Same sections in one column; nothing cut off; the diagnostics box scrolls inside itself. |
| "Check now" | Pressed. The notice reads "Your web server refuses direct requests to the documents folder. Checked <date>." | Seen on the same screen. |
| Edit a document (F1), with two versions | Third pass (#140), document 7 with two versions, 1280 px: the Versions table (8 columns, inside `.perfdocs-versions-scroll`) is 752 px wide in a 752 px wrapper inside a 776 px box; wrapper `scrollWidth` = `clientWidth` = 752, so there is no scrolling and nothing changed from before #135. | Every box fits and reads in order. Third pass (#140, review #136), 390 px: box `clientWidth` 366, wrapper `clientWidth` 342, wrapper `scrollWidth` 584 (table 584 px), `overflow-x: auto`. Page `scrollWidth` 390, so the page does not scroll sideways. Setting the wrapper to its far end scrolled it by 242 px (584 − 342) and the "Make current" and "Remove file" buttons then lay inside the box edge; the "State" header ends 362 px and "Actions" 583 px from the wrapper's left, so both are reached by scrolling inside the box. (#131 is fixed by #135.) |
| Deactivate, uninstall by hand | Deactivated, then `wp plugin uninstall performant-document-library --skip-delete`. Afterwards: 0 documents, 0 `perfdocs` options, no uploaded files, no tables. Reactivated; the repo folder stayed. | n/a |
| Add a version by browser, make current, remove a file; bulk add by browser | Used on a fresh document. Upload of a second file: "Version 2 added." and the Versions table lists 2 Current, 1 Superseded; the table, with "Make current" and "Remove file" buttons, fits the box. "Make current" on version 1 swapped the states. "Remove file" asks "Remove the file of version 2 (...)? This can't be undone." with Remove file and Cancel, then "The file of version 2 was removed." and the row reads "File removed". Bulk add of one PDF: "1 added, 0 refused." and the document is a draft. | Bulk add result and form seen; the Versions table at 390 px was seen on the first pass and in this one (#131). |
| Failed state (a missing or removed file on download) | Third pass (#140). (a) Version 1 of document 7 removed in the browser ("Remove the file of version 1 (1, 5 B)? This can't be undone."; row reads "File removed", no Download link). `?perfdocs_doc=7&v=1` as a visitor: 404, "This document is not available."; as administrator: the same 404 and message, plus WordPress's own debug call stack (the dev site has `WP_DEBUG` on; it names `src/Front/Download.php:192`, no stored file name, no `.bin`, no `uploads`). (b) The stored file of current version of document 5 deleted from disk by `wp eval`: `?perfdocs_doc=5` gives the same 404 and message for both. The current version of document 7 still downloaded ("gamma two"). | At 390 px the visitor page is the same short message; the administrator's page is 431 px wide only because of that debug call stack (WordPress, not ours). |
| Logged-in-subscriber view | Third pass (#140). `wp user create sub sub@example.com --role=subscriber`, logged in at `wp-login.php` in the same Chrome after logging the administrator out (not a second context; the browser tool offered none). The library page lists all three documents, "Beta members" included, no sideways scroll (`scrollWidth` 1280). `?perfdocs_doc=6` (members-only) returns the file. The removed-file document 5 returns 404. `/wp-admin/edit.php?post_type=perfdocs_document`: 403 "Sorry, you are not allowed to access this page." `GET /wp-json/performant-docs/v1/status` without a nonce: 401. | Same list as cards; `scrollWidth` 390. |
| Multisite | Skipped, sandbox refusal. `bin/dev up MULTISITE=on WP_PORT=80` is the right command (`bin/dev:142-147`; multisite needs port 80) and it starts, then stops with: "unable to get image 'mariadb:10.11': Cannot connect to the Docker daemon at unix:///var/run/docker.sock. Is the docker daemon running?" The developer's shell can't reach Docker; the dev tool only runs `up` or `reset` with `.dev.env`, which has multisite off. `MultisiteTest` runs in the gate. | n/a |

## Found

1. **Versions table overflows its box at 390 px** on the document edit screen. Filed as #131; fixed by #135 and seen working in the third pass.
2. Fixed in this pass: the bulk form printed "Categories" and "Document types" headings with nothing under them when no terms exist (`BulkAddTest`).
3. Seen, dev stack only: the post editor showed "Connection lost" after a save because the dev site's `home` is `http://localhost` while it is served on port 8888; not ours.
4. Cosmetic, not filed: the filter form is unstyled (it follows the theme, as designed) and its labels misalign at 1280 px.

## Not checked

- Lines not read (list at the top).
- No Playwright script was written; the pass was done in the browser by hand with the screenshots described above (not committed).
- Non-English locale, RTL, the block editor insertion, Site Health and Copy diagnostics screens by hand.
- Performance budgets by hand (the gate's budget step is the evidence).
