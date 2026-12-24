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

Dev site (`http://localhost:8888`), a real Chrome, 1280 px and 390 px wide, logged out and as admin. Documents were added with `wp performant-docs add` (a PDF, published; a `.docx`, members only; both with no category or type), and a page holding the shortcode was created.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Library on a page (F4/F5) | Table with search box, category, type and sort controls and a Search button; one row; the title column wraps onto three lines because the theme's content column is narrow; the filter labels sit at different heights; nothing moved while loading. | Each row is a card with labelled fields, and the filters stack in a column. "Categories" and "Type" print their labels with nothing under them when the document has none. The theme's search button floats over the card. |
| Download by stable link (F2) | Navigating to `?perfdocs_doc=5` started a file download (the navigation was aborted by the browser, as it is for a download). The library counted it ("1 download counted"). | Not repeated. |
| Our screen under Media (F6) | Header line "2 documents published. 1 download counted.", counts, buttons, "Folder protection: Not checked yet", "Add several at once", "Most downloaded". Nothing cut off. The bulk form's Categories and Document types fields are empty with no explanation when none exist. | Not captured. |
| Edit a document (F1) | Not captured at this width. | Every box fits and reads in order. **The Versions table is wider than its box: the last column ("Actions") sits outside the box edge.** Filed as #131. |
| Add a version, make current, remove a file; "Check now"; bulk add by browser | **Not done by hand.** Covered by `versions.spec.ts`, `bulk-add.spec.ts`, `screen.spec.ts`. | Not done. |
| Deactivate, uninstall by hand | **Not done by hand** (the dev site was kept for the other checks). Covered by `UninstallTest` and `tests/e2e/org/lifecycle.spec.ts`. | n/a |
| Logged-in-subscriber view, multisite | Not done by hand; `permissions.spec.ts`, `MultisiteTest`. | n/a |

## Found

1. **Versions table overflows its box at 390 px** on the document edit screen. Filed as #131.
2. Cosmetic, not filed: empty "Categories" and "Type" labels on the mobile card; the filter form is unstyled (it follows the theme, as designed) and its labels misalign at 1280 px.

## Not checked

- Lines not read (list at the top).
- No Playwright script was written; the pass was done in the browser by hand with the screenshots described above (not committed).
- No document with categories, types, several versions, a very long title or markup in the title was added by hand.
- Non-English locale, RTL, the block editor insertion, Site Health and Copy diagnostics screens by hand.
- Performance budgets by hand (the gate's budget step is the evidence).
