# SPEC: Performant Document Library

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-document-library` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | business-sites |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-document-library.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfdocs_` (options, hooks, table, post type, taxonomies, meta); REST `performant-docs/v1`; namespace `Performant\DocumentLibrary`; CLI `wp performant-docs` |

## 1. One-liner

A document library for spec sheets and manuals: searchable, with versions, and one link per document that always serves the latest file.

(136 characters.)

## 2. The problem and who has it

A manufacturer or service firm publishes spec sheets, manuals and certificates. The files change: revision C replaces revision B, and every page, email and dealer that linked to the old file now points at the wrong one or at nothing. Some files are for dealers only, and the uploads folder serves any file to anyone who has its address.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Marketing or product person at a manufacturer | Put the documents on the site, grouped by product and type, and replace a file when it is revised | Upload the new revision once; every link serves it; the old revision is still there if it is needed |
| Site visitor, dealer or installer | Find the right document and get the file | Type a product name or part number, filter by type, press Download; no form, no account for public files |
| Agency or developer | Add a library to a client site without a slow page or a file left open | Nothing loads on pages without the library; a file can't be fetched around the checks |

## 3. Evidence: the pains we fix

From 257 one- and two-star reviews of the category's top plugins, keyword-tagged, 4% from the last 24 months (factory research, 2026-12-06), and the pages read on the dates in §16. This category's users are mostly content (1–2★ share 6%), and many of the reviews are old, so the pains are few and specific.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | The parts that make a list of files a library cost extra: listing by category, filter dropdowns, file size and type columns, adding many files at once, versions | Download Monitor review [Expected a Category list](https://wordpress.org/support/topic/expected-a-category-list/) (2022-12-27; its page lists the table of files among the paid extensions); Document Library Lite review [Free version useless](https://wordpress.org/support/topic/free-version-useless-39/) (2025-10-22) and its [page](https://wordpress.org/plugins/document-library-lite), which lists these under the paid version | All of it is in v0.1 (F1, F3, F4) |
| P2 | A file marked private can still be fetched by its address | Memphis Documents Library thread [Private files openly downloadable](https://wordpress.org/support/topic/private-files-openly-downloadable/) (2020-08-03: the direct link still downloaded the file, "bypassing all the restrictions"); WP Document Revisions' [page](https://wordpress.org/plugins/wp-document-revisions/) says that by default the web server could serve a file directly to anyone who learns its name; WooCommerce's [guide](https://developer.woocommerce.com/docs/code-snippets/using_nginx_server_to_protect_your_uploads_directory/) says NGINX never reads the `.htaccess` file such protection relies on | A file's stored name is never shown (Must never 1), files have random names outside the Media Library, and every download goes through one checked link (Must never 1 and 2, F2); the screen tells the owner whether the server also refuses the folder (F6) |
| P3 | Replacing a file changes its address, or loses the old file | [Enable Media Replace](https://wordpress.org/plugins/enable-media-replace) has 600,000+ active installs for replacing a file under the same name; version control is in Document Library Pro's Advanced plan ([plans](https://barn2.com/kb/document-library-pro-plans/)) | One stable link per document that always serves the current version; every earlier version is kept (Must never 4 and 5, F1, F2) |
| P4 | Downloads stop working after an update or a permalink change (47% of the low-star reviews are crash or "stopped working" reports) | Download Monitor thread [All downloads suddenly not working](https://wordpress.org/support/topic/all-downloads-suddenly-not-working-says-oops-that-page-cant-be-found/) (2015-09-03; the reply suggests re-saving permalinks); Download Manager review [Completely broke our website](https://wordpress.org/support/topic/completely-broke-our-website) (2014-12-05) | The stable link needs no rewrite rule and works with every permalink setting; a missing file shows on our screen with its fix (Must never 5, F2, F6) |
| P5 | Billing and licensing complaints (48% of the low-star reviews) | factory research, theme counts | No account, no card, no key; nothing in the plugin stops working (STANDARDS N6, N11); one submenu and no notices (N1 to N3) |

## 4. Competitors and our angle

The plugins that list and serve documents. The three largest plugins in the factory research for this category (PDF Embedder, DearFlip, EmbedPress) show one file inside a page; they are not libraries, and §7 says why this product has no viewer.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Download Manager](https://wordpress.org/plugins/download-manager/) | 90,000+ | "3 days ago" on the page read 2026-12-19 (2026-11-26 in the API on 12-06) | 4.1/5 (1,008: 737 five-star, 44, 25, 33, 169 one-star; 20% are 1–2★) | The broadest free feature list: categories, access by role, passwords, a terms lock, download limits, download logs, widgets, a file manager | Built for selling and controlling downloads, with many screens and options; its page does not mention versions of a file; requires WordPress 5.3, no PHP version stated |
| [Download Monitor](https://wordpress.org/plugins/download-monitor/) | 80,000+ | "4 weeks ago" on the page read 2026-12-19 | 4.5/5 (526: 436, 31, 9, 9, 41; 10% are 1–2★) | Simple: add a file, place a download button, count downloads | One "Download Button" block; a searchable table of files, access limits, a separate download page and the email and form locks are paid extensions |
| [Document Library Lite](https://wordpress.org/plugins/document-library-lite) | 4,000+ | "2 days ago" on a page copy dated 2026-12-18 | 4.1/5 (12: 9, 0, 0, 1, 2; 25% are 1–2★) | The closest product: a searchable, sortable table or grid of documents with categories | Files sit in the Media Library; there is a shortcode but no block; versions, private libraries, filter dropdowns, file size and type columns and bulk upload are in the paid version |
| [WP Document Revisions](https://wordpress.org/plugins/wp-document-revisions/) | 2,000+ | "2 weeks ago" on a page copy dated 2026-12-16 | 3.7/5 (23: 11, 5, 1, 2, 4; 26% are 1–2★) | Free version control: every revision kept, a permanent link that serves the latest, check-out locks, workflow states | Made for a team editing drafts; blocking direct access to the files is off by default and Apache-only; it includes optional AI-written revision summaries |

**Our angle in one sentence:** the library for a firm's published documents: versions and a link that never breaks are free, a file can't be fetched around the checks, and nothing about a visitor is stored.

This is a well-served category. We do not try to match the leaders on selling, locking or team workflow; we do one job, a public or dealer-facing library, simply and safely.

**Parity with the closest competitor's free version** (Document Library Lite, page copy of 2026-12-18 read 2026-12-19; the description only, the plugin was not installed).

| Their free version | Ours | Where |
| --- | --- | --- |
| A document library in a table layout | v0.1 | F4 |
| A grid layout with 1 to 6 columns and a choice of card content | later | §7 |
| Documents of any file type, with title, description and other data | v0.1 for the file types listed in F1, more through a filter; script and program files never | F1 |
| Search box that filters without a page load | v0.1 | F4 |
| Sortable table | v0.1: by title or newest | F4 |
| Columns: ID, image, title, content, date, categories, download button | v0.1: title, description, categories, types, version, date, file type and size, download; no ID or image column | F4 |
| List all files, or only a category or a status | v0.1: all, or chosen categories and types; only published documents are ever listed | F5 |
| Six download link styles (buttons, icons, text) | v0.1: one link that follows the theme, with a filter for its markup | F4, §9 |
| Click a category in a row to filter by it | v0.1: category and type dropdowns above the table | F4 |
| Documents per page, and visitors can change it | v0.1: set on the block, 10 to 100; the visitor's own choice later | F5 |
| Lazy load for long lists | v0.1 by design: each page of the list is fetched when asked for, 100 rows at most | F4 |
| Custom sort order | v0.1: title or newest | F5 |
| Lightbox for featured images | not doing: documents have no image | — |
| A settings page with global options and per-list overrides | v0.1: options on each block or shortcode; no settings page | F5 |
| Shortcode `[doc_library]` | v0.1: a shortcode and a block | F5 |
| A Documents section in the admin and a Documents tab in the Media Library | v0.1: one submenu under Media; files are kept out of the Media Library on purpose | F1, Must never 1 |
| A Document Library page created automatically | not doing: the owner places the block; the empty state says how | F6 |
| Responsive on any screen | v0.1 | F4 |
| Categories | v0.1, plus document types | F1 |
| *Paid version:* bulk upload | v0.1: add several files at once, and from the command line | F3, F6 |
| *Paid version:* version control | v0.1 | F1, F2 |
| *Paid version:* filter dropdowns; file size and type columns | v0.1 | F4 |
| *Paid version:* private libraries by password, role or user | v0.1: "Logged-in users only" per document; by role in v0.2 (F9); by user later; by password not doing (#196) (see Parity, v0.2 below) | F1, F2 |
| *Paid version:* CSV import, importing Media Library files, folders layout, a page per document, multi-file zip download, document preview, custom fields, document expiry | later (v0.2: see Parity, v0.2 below) | §7 |
| *Paid version:* audio and video players | not doing (#197): Must never 6 stands | §7 |
| *Paid version:* files hosted on Dropbox, Google Drive or Office 365 | not doing: files stay on the site | §7 |
| *Paid version:* lead capture before download | not doing (v1) | §7 |

**Parity, v0.2** (the same source and date as above; each row is a row of the table above that says *later*, written as a feature. The v0.1 rows are unchanged.)

| Their version | Ours | Where |
| --- | --- | --- |
| A grid layout with 1 to 6 columns and a choice of card content | **v0.2** | F7 |
| *Paid version:* folders layout | **v0.2**: categories shown as folders | F7 |
| Documents per page, and visitors can change it | **v0.2**: the visitor's own choice, kept in the address only | F8 |
| *Paid version:* private libraries by role | **v0.2**: a document can be limited to chosen roles | F9 |
| *Paid version:* private libraries by user, or by password | by user: later, not yet (roles cover it, F9); by password: not doing in the free plugin (needs visitor state, Must never 3). Lead, 2026-12-26 (#196) | — |
| *Paid version:* a page per document | **v0.2**: a document's own view inside the library's page, with no new post type or address | F10 |
| *Paid version:* document preview | **v0.2**: a raster image is shown in the document's view; a PDF opens in the browser's own viewer | F10 |
| *Paid version:* multi-file zip download | **v0.2** | F11 |
| Resumable downloads (`Range`) | **v0.2** | F12 |
| *Paid version:* document expiry | **v0.2** | F13 |
| *Paid version:* custom fields | **v0.2**: up to 5 name and value pairs per document | F14 |
| *Paid version:* CSV import, importing Media Library files | **v0.2**: from the command line (CSV) and on our screen (Media Library) | F15 |
| *Paid version:* audio and video players | not doing: Must never 6 stands. Lead, 2026-12-26 (#197) | — |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Document Library |
| Tags (up to 5) | document library, downloads, file manager, document management, version control |
| Other phrases for the readme | technical data sheet library; spec sheet downloads; pdf library; manuals and datasheets; document versions; replace a file without breaking links; protected downloads |

How these were chosen: the closest plugins are named "Document Library", "Download Manager" and "Download Monitor"; "document library" says what it is and was free as a slug (factory research). Volumes were not measured (METHOD.md, known limits).

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 3 means there is no log of who downloaded a file. Download Manager's free version lists download logs of "who, what, when, where" on its page; Document Library Lite's page offers no counts at all. Ours counts totals.

1. **Show, print or redirect to a file's own address** (the leak rule; every other mention points here). What keeps a file private is its *stored name* (the `stored_name` value, `<32 hexadecimal characters>.bin`), so that is the string that must never appear: no response body and no response header, to anyone, contains a stored name. The folder's name is not secret (it is the plugin's slug, and our script's address contains it), and the folder's path may be shown to a manager (Copy diagnostics, the folder check's rule). No request is ever redirected to an address under the uploads folder, and files are not Media Library attachments. *The leak test:* the lab keeps a list of every stored name created during the suite and a log of every response the suite produced, as logged-out visitor, subscriber and administrator: front-end pages, feeds, sitemaps, both REST routes, every stable-link answer, our screen, WordPress's document list and edit screens, Copy diagnostics and Site Health, and the output of every WP-CLI command. It searches for the 32-hexadecimal part of each stored name, with or without `.bin`, so a name with its ending cut off still counts as a leak. Probe names (F6) are not stored names: a probe file exists for one request and its name is never printed, so the test does not search for them. The test passes when no stored name's 32-hexadecimal part is found in any of them and no `Location` header points under the uploads folder.
2. **Serve a file to someone who may not have it,** by any route: a draft or trashed document or a version that is not the current one (managers apart), or a "Logged-in users only" document for a visitor who is not logged in (F2's table, one test per line).
3. **Store anything about a visitor.** No IP address, user agent, user id, referrer, email address or cookie is stored or set. A download is counted as a whole number on the version, and nothing else is written (database diff test).
4. **Lose a version.** Uploading a new version never overwrites or deletes an earlier one. A version's file is deleted only when the owner presses "Remove file" and confirms, deletes the document permanently, or uninstalls without "Keep data" (§14), or when WordPress empties a document from the trash, `EMPTY_TRASH_DAYS` (30 by default) after the owner trashed it, which is a permanent delete. The daily clean-up (F6) deletes only files that no version row names. **A read that fails is never taken to mean "no row names this file":** when the versions table is missing, a query on it returns a database error, or the table doesn't match the documents (a document that has had a current version has no `current` row), every deletion path deletes nothing: the clean-up holds and shows why on our screen, a permanent delete leaves the files and rows in place, and uninstall with an unreadable "Keep data" setting deletes nothing. `Store` deletes only a name that matches `^[0-9a-f]{32}\.bin$` or `^probe-[0-9a-f]{32}\.txt$`, so an empty or damaged `stored_name` can never point at the folder or another file.
5. **Break a link.** A document's stable link stays the same and keeps working when a version is added, the title is edited, a version is made current again, or the site's permalink setting changes, plain permalinks included.
6. **Run or interpret an uploaded file.** Files are stored under random names ending `.bin`, never included or executed, and served with a type from our own list and `X-Content-Type-Options: nosniff`. The refused extensions and types are exactly F1's never-allowed list, whatever a filter adds; the 19 base mappings can't be changed by a filter. Only PDFs and raster images are ever sent for showing in the browser; everything else is sent as a download.
7. **Do unbounded work** (STANDARDS N8). Documents and versions have caps (§9), and trashed documents count toward the document cap until they are deleted; the library and its REST route are paged, 100 rows at most; a file is streamed, never read into memory; clean-up runs in batches. Two lists are not paged and are bounded by the caps instead: the Versions table on the edit screen (200 rows at most) and `wp performant-docs list` (every document that is not trashed, 2,000 at most by default). Uninstall is the one loop that is not resumable; §14 says why.
8. **Contact anything.** No outside host is ever contacted. The one request the site makes is to itself, when the owner presses "Check now" (F6).

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Documents with a title, description, categories, document types, and "Everyone" or "Logged-in users only" | yes, up to 2,000 |
| Versions: upload a new file, every earlier one kept, make an earlier one current again, remove a file | yes, 20 files kept per document |
| A stable link per document that always serves the current version, through a checked request | yes |
| The library on a page: table, search, category and type filters, sort, pages | yes |
| Add several files at once | yes |
| Download totals per version and per document | yes |
| A check of whether the web server refuses the documents folder | yes |
| WP-CLI, Copy diagnostics, Site Health info | yes |

The plugin does the whole job of publishing a library of documents for one site, and all of it is free: no account, no card, no key.

**Not doing (v1), and why:**
- **Asking a visitor for an email address, or anything else, before a download.** That stores visitors' personal data: it needs a consent box, a list the owner can read, an export and an eraser, and its own design. v0.1 asks a visitor for nothing.
- **A log of who downloaded what** (Must never 3). Totals answer "is this document used".
- **Showing a PDF inside the page (a viewer).** This plugin links to the file. With "open in the browser" on, the visitor's browser shows a PDF with its own viewer. The `perfdocs_row_link` filter lets another plugin change what the link does.
- **Files on Dropbox, Google Drive or another service:** files stay on the site (Must never 8).
- **Old versions offered to visitors.** Visitors get the current version; earlier ones are for the owner. Offered to visitors later if support asks for it.
- **Access by user; a page per document; search inside files; handing files to the web server (`X-Sendfile`, `X-Accel-Redirect`):** each is a parity row marked later or a known limit; added from support requests. (Access by role, the grid and folder layouts, CSV and Media Library import, the zip, expiry dates and resumable downloads are in the v0.2 table below and ship in this release, so they are not listed here.)
- **Selling files, licences, download limits per user:** a different product.

**Scope in v0.2.** Everything in the v0.1 table stays. v0.2 adds, all free, each one marked **v0.2** (the planner files its issues once SPEC.md merges; they do not wait for the v0.1 release):

| Capability | In v0.2 |
| --- | --- |
| A grid layout (1 to 6 columns, a choice of card content) and a folders layout built from the categories | **v0.2**, F7 |
| The visitor chooses how many documents a page shows | **v0.2**, F8 |
| Access limited to chosen roles | **v0.2**, F9 |
| A document's own view in the library page, with a preview of images | **v0.2**, F10 |
| Download several documents as one zip | **v0.2**, F11 |
| Resumable downloads (`Range`) | **v0.2**, F12 |
| An end date after which a document is not available | **v0.2**, F13 |
| Up to 5 extra name and value details per document | **v0.2**, F14 |
| Import from a CSV file (command line) and from the Media Library (our screen) | **v0.2**, F15 |

**Not in v0.2** (each stays on the "not doing" or "later" list above; the reason is in the pull request that added v0.2):
- Access by user: later, not yet (roles cover it, F9). Access by password: not doing in the free plugin (stores visitor state, Must never 3). Lead, 2026-12-26 (#196).
- Audio and video players: not doing (would send audio and video for showing in the browser, which Must never 6 forbids). Lead, 2026-12-26 (#197).
- Search inside files (needs a text-extraction library).
- Handing files to the web server (`X-Sendfile`, `X-Accel-Redirect`): the file's path would travel in a response header (Must never 1).
- Old versions offered to visitors: v0.1 says "if support asks for it"; no request has been recorded.

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\DocumentLibrary`, under `src/`; the front-end script and style under `assets/`), its empty and error states, and what it leaves out. Capability for every admin screen, action and the admin REST route: `manage_options` (filter `perfdocs_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, `DocumentType`, `Versions`, `Store`, `Upload`, `Documents`, the editor (F1), the stable link with `Counter` (F2), the document-library lab (§12), and a bare `Admin\Screen` with `Status`: the submenu, the status header's two red lines and its green and grey lines (so F1's empty state and §14's failures have a place), and the "All documents" and "Add document" buttons, which are the route to the editor. Milestone 2: the library on a page: `Front\Query`, `Front\Library`, `Front\Embed`, `Rest`'s public route, `assets/library.js` (F4, F5). Milestone 3: the rest of the screen: the header's two amber lines (F2's missing-files box is ticked here), the counts, "Most downloaded", "Add several at once", the folder check and the daily clean-up (F3, F6). Milestone 4: WP-CLI, Copy diagnostics, Site Health, the multisite suite (F6, §11). Open question §15.1 touches milestone 3 (the rule shown by the folder check); §15.2 touches milestone 1 (the large-file test of F2).

**Words used below.**
- A *document* is a post of type `perfdocs_doc`: a title, a description, categories, document types, an access level, and its versions.
- A *version* is one uploaded file of a document: one row in the versions table and, while it is kept, one stored file. Its *number* is 1, 2, 3… in upload order within the document and is never reused.
- A version's *state* is one stored value: `current`, `superseded` or `removed` (table in F1). A *kept* version is `current` or `superseded`: it still has its file.
- The *current version* is the one visitors get. A published document always has exactly one.
- The *stable link* of a document is `<home URL>/?perfdocs_doc=<post id>`, for example `https://example.com/?perfdocs_doc=123`.
- The *store* is the folder `performant-document-library/` inside the site's uploads folder (`wp_upload_dir()['basedir']`), where the files are. A kept version's *stored name* is its file's name there, held in the row's `stored_name`; it is random and never shown (Must never 1).
- A document's *status* is WordPress's post status. Only `publish` is *published*. `trash` is *trashed*. Every other status (`draft`, `pending`, `future`, `private`, `auto-draft`) is treated as a *draft*: not listed, and its stable link answers 404 to anyone but a manager.
- A *manager* is a user with the capability above. *The owner* means a manager.
- *Logged in* means `is_user_logged_in()`: any logged-in user, on multisite whether or not they are a member of this site.
- A document is *listed* for a visitor when it is published and either its access is `public`, or the visitor is logged in.

**F1 Documents and versions.** Code: `DocumentType` (post type, taxonomies, meta), `Versions` (the table), `Store` (the folder), `Upload` (checking one file), `Documents` (the operations below; the editor, "Add several at once" and WP-CLI all call it), `Admin\DocumentEditor` (the save, the publishing rules, the version actions, the list columns) and `Admin\EditorBoxes` (what the two meta boxes draw).

A document is a post of type `perfdocs_doc`: not public, not queryable on the front end, no archive and no page of its own, `show_ui` on, `show_in_menu` off, `show_in_rest` off (so the edit screen is the classic one with our meta boxes), supports the title only, no revisions. The list and edit screens are WordPress's own, reached from our screen (F6). The taxonomies are `perfdocs_category` (hierarchical, labelled "Categories") and `perfdocs_type` (flat, labelled "Document types"), each with WordPress's own box on the edit screen; a document may have any number of each.

| Field | Stored in | Rules |
| --- | --- | --- |
| Title | the post title | required: a document published without a title is saved as a draft, with "Enter a title." |
| Description | the post content | plain text, 1,000 characters at most (longer text is cut to 1,000 when saved); tags are stripped |
| Who can download | meta `_perfdocs_access` | `public` ("Everyone", the default) or `members` ("Logged-in users only"); every document has this meta from the moment it is created. Everywhere access is read, a value that is not exactly `public` (absent included) is treated as `members` |
| Search text | the post excerpt | written by the plugin, never typed: the current version's file name, a space, and its label. This is what lets WordPress's own search find a part number in a file name |
| Date of the current version | meta `_perfdocs_date` | written by the plugin: the current version's date as `YYYY-MM-DD`; used for "newest" sorting |

The edit screen has two meta boxes of ours. **Document:** the description, "Who can download", and, once the document has been saved, its stable link in a read-only field with a Copy button. **File and versions:**
- *Current version* (shown when there is one): its label, date and note, each editable and saved with the document.
- *Upload a new version:* a file field, a label (text, 40 characters; left empty, it becomes the version's number as text, "3"), a date (default: today in the site's time zone) and a note (200 characters; only managers ever see notes). A longer label or note is cut to its limit when saved, here, in "Add several at once" and in WP-CLI. Under the file field: "Maximum file size: <the host's upload limit>." That limit is `wp_max_upload_size()`, the smaller of PHP's `upload_max_filesize` and `post_max_size`. A save larger than `post_max_size` reaches WordPress with an empty form, and WordPress's own handling of that applies (the edits of that save are lost); this is a known limit, and the line under the file field is the warning.
- *Versions:* a table of every version, newest first: number, label, date, file name, size, state, downloads, and its actions.

| Stored state | Label | When | Actions for a manager |
| --- | --- | --- | --- |
| `current` | Current | the newest upload, or the version "Make current" was last pressed on | Download |
| `superseded` | Superseded | another version became current after it | Download, Make current, Remove file |
| `removed` | File removed | the owner removed its file; the row, its number and its download count stay | none |

A kept version whose file is not in the store, or can't be read, shows "File missing" beside its state (and is entered in the missing list, F6). When the edit screen finds a version of the missing list whose file is present and readable again (put back by hand), it takes it off the list.

*Saving with a file chosen* (`Documents::add_version`). The chosen file is handled first, before the publishing rule below: it runs in the `wp_insert_post_data` filter, where the post already has its id (a new document has its `auto-draft` id), so a document published with its first file stays published. The checks run in this order; the first failure stops it, nothing is stored, and the document is otherwise saved normally with the message shown in our meta box. When the save was a publish, the refused file leaves the document with no kept version, so the publishing rule then saves it as a draft and both messages are shown, the file's first:

| # | Check (`Upload`) | Message |
| --- | --- | --- |
| 1 | PHP reported the file as too large (`UPLOAD_ERR_INI_SIZE`, `UPLOAD_ERR_FORM_SIZE`), or it is larger than `wp_max_upload_size()` | "The file is larger than this site allows (<limit>)." |
| 2 | any other PHP upload error | "The upload didn't finish. Try again." |
| 3 | the file is 0 bytes | "The file is empty." |
| 4 | its extension is not in the allowed list | "This file type isn't allowed: .<extension>" |
| 5 | `wp_check_filetype_and_ext()` with the allowed list does not confirm the extension and type | "The file's content doesn't match its name (.<extension>)." |
| 6 | the document already has 20 kept versions | "This document keeps 20 files at most. Remove an older version's file first." |
| 7 | the document has had 200 versions | "This document has had 200 versions. Create a new document." |
| 8 | its SHA-256 equals the current version's, and the current version's file is in the store (when that file is missing, this check is skipped, so the same file can be uploaded again) | "This file is identical to the current version." |
| 9 | the store can't be written, the file can't be moved into it, or the row can't be inserted (the file just written is deleted again) | "The version could not be saved (<reason>)." where the reason is one of our own codes: `store_not_writable`, `move_failed`, `insert_failed`. The same code is recorded as a failure in the event log. A raw PHP or database message is never shown or logged here, because it could hold a stored name |

The allowed list is extension to type, taken from WordPress's own `wp_get_mime_types()`: `pdf`, `doc`, `docx`, `xls`, `xlsx`, `ppt`, `pptx`, `odt`, `ods`, `odp`, `txt`, `csv`, `rtf`, `zip`, `png`, `jpg`, `jpeg`, `gif`, `webp` (the 19 base mappings). The filter `perfdocs_allowed_types` may only add new extensions: whatever it returns for a base extension is ignored, and the base type is used. Never allowed, whatever the filter returns, the *never-allowed list*: the extensions `php`, `phtml`, `phar`, `html`, `htm`, `shtml`, `xhtml`, `xht`, `xml`, `xsl`, `js`, `mjs`, `svg`, `svgz`, `swf`, `exe`, `com`, `dll`, `msi`, `jar`, `sh`, `bat`, `cmd`, `ps1`, `vbs`, `py`, `pl`, `cgi`, `asp`, `aspx`, `jsp`, `htaccess`, and any extension beginning `php`; and any added extension whose type is `text/html`, `application/xhtml+xml`, `image/svg+xml`, `text/xml`, `application/xml`, or contains `javascript`. An added entry that breaks either rule is dropped. On a host without PHP's `fileinfo` extension, check 5 can only compare the name (WordPress's function falls back to it); Copy diagnostics then says "fileinfo: missing".

When every check passes: the file is moved into the store under a new random name (32 hexadecimal characters from `random_bytes`, plus `.bin`); a row is inserted with the next number, state `current`, the label, date, note, the cleaned file name, type, extension, size and SHA-256; the earlier current version becomes `superseded`; the excerpt and `_perfdocs_date` are rewritten. The same applies in "Add several at once" (F3) and WP-CLI (F6), where a file is copied rather than moved.

*The cleaned file name* (`file_name`) is the uploaded name with our own cleaning, not `sanitize_file_name()`: only the part after the last `/` or `\`; control characters (below U+0020, and U+007F) removed; spaces at either end removed; cut to 191 characters; and `document.<extension>` when nothing is left before the extension. Nothing else changes: spaces, quotes, dots and letters of any script stay, so `report.php.pdf` and `Übersicht – Größen "v2".pdf` are kept exactly. The name is never used as a path: it is printed escaped, and sent in `Content-Disposition` (F2).

*Publishing.* A document saved as published or scheduled (`publish`, `future`) with no kept version is saved as a draft, with "Add a file before publishing." So a published document always has a current version. WordPress's own visibility choices are not used: on our edit screen the Publish box's "Visibility" line is hidden, and on every save the post's password is emptied and a `private` status is saved as `draft`, with "Use 'Who can download' to limit a document." A password on the post would protect nothing, because the stable link does not read it.

*Version actions.* Each is a POST to `admin-post.php` with its own nonce (§9), and returns to the edit screen with a message in our meta box. After the capability and nonce, the handler reads the version's row and refuses unless the row exists, belongs to the document the request names, and is in the state the action needs (`superseded` for Make current and Remove file); a refusal, or a database error on that read, changes nothing and returns with "This version can't be changed." So the current version's file can never be removed, even by a crafted request.
- **Make current** (on a `superseded` version): it becomes `current`, the current one becomes `superseded`, the excerpt and `_perfdocs_date` are rewritten. Numbers never change. Refused with "This version's file is missing." when its file is not in the store.
- **Remove file** (on a `superseded` version): the edit screen first shows, in our meta box, "Remove the file of version <number> (<label>, <size>)? This can't be undone." with "Remove file" and "Cancel". Confirmed: the file is deleted, the state becomes `removed`, `stored_name` is emptied. The current version has no such action: to take a document offline, switch it to draft or move it to the trash.
- **Download** (kept versions): the stable link with `&v=<number>` (F2).

*Trash and delete.* Trashing a document keeps its rows and files; restoring brings it back with the status it had before (the `wp_untrash_post_status` filter returns the earlier status for our post type, so a published document comes back published). Deleting it permanently, by the owner or by WordPress emptying the trash after `EMPTY_TRASH_DAYS`, deletes its files, then its rows (on `before_delete_post`). When reading its rows returns a database error, nothing is deleted: the files and rows stay (the rows still name the files, so the clean-up keeps them), one failure is recorded in the event log (document id, `delete_read_failed`), and the post itself is deleted as WordPress does.

*Caps.* At 2,000 documents (every document that is not an `auto-draft`, whatever its status, trashed ones included until they are deleted; filter `perfdocs_max_documents`, at least 1), "Add New" shows no editor, only "2,000 documents is the limit. Trashed documents count until the trash is emptied." with the fix; "Add several at once" and WP-CLI refuse more. 20 kept versions per document (filter `perfdocs_max_versions`; a value outside 1 to 100 is moved to the nearest end) and 200 version numbers per document.

*Messages* reach the redirected edit screen through a transient `perfdocs_notice_<user id>` (60 seconds), shown once, inside our meta box (CORE C3's scoped notice). A message that arises where there is no meta box (Quick Edit or Bulk Edit on WordPress's document list publishing a document without a file, or setting a password or `private`) is shown instead as a scoped notice (C3) at the top of WordPress's document list screen on its next load. It is never shown anywhere else.

- [ ] Given a new document with the title "Series A pump datasheet" and the file `AB-1234-datasheet.pdf` (a real PDF) with label "Rev A", when it is published, then one row exists with number 1, state `current`, label "Rev A", `file_name` `AB-1234-datasheet.pdf`, `ext` `pdf`, the file's size and SHA-256; the store holds exactly one new file whose name matches `^[0-9a-f]{32}\.bin$`; the excerpt is "AB-1234-datasheet.pdf Rev A".
- [ ] Given that document, when `AB-1234-datasheet-c.pdf` (different content) is uploaded with label "Rev C", then version 2 is `current`, version 1 is `superseded`, both files are in the store, and the excerpt is "AB-1234-datasheet-c.pdf Rev C".
- [ ] Given that document, when "Make current" is pressed on version 1, then version 1 is `current`, version 2 is `superseded`, and the numbers are unchanged.
- [ ] Given version 2 is `superseded`, when "Remove file" is pressed and confirmed, then its file is gone from the store, its row has state `removed` and an empty `stored_name`, and its download count is unchanged; pressing "Cancel" instead changes nothing.
- [ ] Given a file named `evil.pdf` whose content is PHP source, then it is refused with message 5; given `page.php`, with message 4; given a 0-byte `empty.pdf`, with message 3; in each case the store and the table are unchanged.
- [ ] Given the filter `perfdocs_allowed_types` adds `svg`, when `logo.svg` is uploaded, then it is still refused with message 4. Given the filter maps `pdf` to `text/html` and adds `xyz` as `text/html`, then a PDF is still served as `application/pdf`, and `notes.xyz` is refused with message 4.
- [ ] Given a crafted "Remove file" request for the current version, for a version of another document, or for a version id that doesn't exist, then nothing changes and the message is "This version can't be changed."
- [ ] Given a document with 20 kept versions, when a 21st file is uploaded, then message 6 is shown and nothing is stored; after "Remove file" on one version, the same upload succeeds as the next number.
- [ ] Given the current version's own file is uploaded again, then message 8 is shown and no version is added.
- [ ] Given a document is published with no file, or with no title, then it is saved as a draft with the matching message. Given a new document is published with `page.php` as its only file, then it is a draft and both message 4 and "Add a file before publishing." are shown, in that order.
- [ ] Given a published document is saved with a post password, or as `private`, through a crafted request, then its password is empty afterwards, and the `private` one is a draft.
- [ ] Given a published document is trashed and restored, then it is published again and its stable link answers 200.
- [ ] Given a document with 3 kept versions is deleted permanently, then its 3 files are gone from the store and its rows from the table; given it is only trashed, then all 3 files and rows remain; given the lab makes the read of its rows fail, then it is deleted permanently, all 3 files and rows remain, and one `delete_read_failed` failure is in the event log.
- [ ] Empty state (no document outside the trash): our screen says "No documents yet. Add one, or add several files at once." with both buttons (F6).

**F2 The stable link: serving a file safely.** Code: `Front\Download` (the request), `Counter` (whether to count, and the count), `Store`, `Versions`. This is the only way a file leaves the site.

*What starts it.* On every request, `Front\Download` looks for `perfdocs_doc` in the query string, on `init` at priority 20. When it is absent it does nothing more: no query, no file read. When it is present, the request is ours, whatever path it was sent to, and it ends in one of the lines below. The first matching line decides:

| # | Condition | Answer |
| --- | --- | --- |
| 1 | the method is not GET or HEAD | 405 with `Allow: GET, HEAD` |
| 2 | `perfdocs_doc` is not a whole number above 0, or no post of type `perfdocs_doc` has that id | 404 |
| 3 | the document is not published (a draft in the sense above, or trashed), and the requester is not a manager | 404 |
| 4 | `v` is present and the requester is not a manager | 404 |
| 5 | `v` is present and no kept version of the document has that number | 404 |
| 6 | the document's `_perfdocs_access` is anything but exactly `public` (`members`, absent, or any other value), and the requester is not logged in (in the sense above) | 302 to `wp_login_url( <the stable link> )`, so that logging in returns to the file |
| 7 | the document has no current version (a manager asking for a draft without a file) | 404 |
| 8 | the version's file is not in the store or can't be read | 404. When the version is not yet in the missing list (F6) and the list has room, it is entered and one failure is recorded in the event log (document id, version number, `file_missing`); otherwise nothing is written, so repeated requests add nothing |
| 9 | `If-None-Match` equals the version's `ETag` | 304, no body |
| 10 | otherwise | 200 with the file (HEAD: the headers only) |

Every 404 is the same: `wp_die()` with status 404 and the text "This document is not available." It never says why.

*On every answer* once `perfdocs_doc` is present (200, 302, 304, 404 and 405 alike), the request defines `DONOTCACHEPAGE` and sends `Cache-Control: private, no-cache` before anything else, so no page cache stores a refusal (a 404 for a draft that is published later, or a logged-out 404 that would stop line 8 from being logged).

*The version served* is the one `v` names (managers only), otherwise the current version.

*Headers on 200:* `Content-Type` from the allowed list for the row's extension (`application/octet-stream` when the extension is no longer in the list); `Content-Length`, the file's size on disk at the moment it is sent (not the row's `size`, so a file changed on disk is still sent whole); `Content-Disposition`; `ETag: "<the row's SHA-256>"`; `Cache-Control: private, no-cache`; `X-Content-Type-Options: nosniff`; `Accept-Ranges: bytes` (F12); and `X-Robots-Tag: noindex` when the document's access is `members` or `v` was used. No header carries the stored name (Must never 1).

`Content-Disposition` is `attachment` with the row's `file_name` twice, as RFC 6266 describes: first `filename="<ASCII copy>"`, then `filename*=UTF-8''<the name through PHP's rawurlencode()>`. The ASCII copy is the name with each character (not byte) outside U+0020 to U+007E, each double quote and each backslash replaced by one `_`. It is `inline` instead only when the request has `view=1` **and** the extension is `pdf`, `png`, `jpg`, `jpeg`, `gif` or `webp`.

*The body* is streamed: output buffers are closed, PHP's time limit is lifted with `set_time_limit(0)` where the host allows it (a large file on a slow connection is not cut off by PHP; if the host still cuts it, the request was already counted), and the file is sent in 64 KB chunks, then the request ends. A `Range` header is answered as F12 describes; without one, the whole file is sent.

*Counting* (`Counter`). A request is counted when line 10 applies and none of these does, the first matching line deciding: the method is HEAD; the requester is a manager; the `User-Agent` header is empty or contains `bot`, `crawl`, `spider` or `slurp` in any letter case; the filter `perfdocs_count_download` returns false. Counting is one statement, `UPDATE … SET downloads = downloads + 1 WHERE id = <version id>`, run before the body is sent, so a download the visitor abandons is still counted. The action `perfdocs_downloaded` fires immediately after that UPDATE, before the body is sent. The user agent is read and thrown away. A document's total is the sum of its versions' counts, removed versions included. The counts are requests for a file, not people.

- [ ] Given the published, public document 123 whose current version is number 2 (`b.pdf`, SHA-256 X) and whose version 1 is `superseded`, when a logged-out browser requests `/?perfdocs_doc=123`, then the answer is 200, the body's SHA-256 is X, `Content-Disposition` starts with `attachment` and names `b.pdf`, exactly one UPDATE of ours ran, version 2's count rose by 1 and version 1's did not change.
- [ ] Given a third version is then uploaded, when the same address is requested, then the new file is served, and the address did not change.
- [ ] Given the site's permalink setting is changed from "Post name" to "Plain" and back, then `/?perfdocs_doc=123` answers 200 in both.
- [ ] Given a logged-out request for `/?perfdocs_doc=123&v=1`, then 404; given the same request from an administrator, then 200 with version 1's file and no count.
- [ ] Given a `members` document, when a logged-out browser requests its stable link, then the answer is 302 to the login address with the stable link as `redirect_to`; when a logged-in subscriber requests it, then 200 with `X-Robots-Tag: noindex`.
- [ ] Given a draft document and a trashed one, when a logged-out browser requests each stable link, then both answer 404 with "This document is not available.", `Cache-Control: private, no-cache`, and `DONOTCACHEPAGE` defined; the 302 and 405 answers carry the same header.
- [ ] Given a version's file is replaced by hand with a larger file, when its stable link is requested, then `Content-Length` is the new file's size, the whole file is sent, and the `ETag` is still the row's SHA-256.
- [ ] Given a current version's file has been deleted from the store by hand, when its stable link is requested three times, then each answer is 404, exactly one failure entry is in the event log, the version is in the missing list once, and our screen's status header shows the missing-files line.
- [ ] Given that document, when the same file is uploaded again, then check 8 is skipped and it becomes the next version, `current`.
- [ ] Given the `ETag` of a first answer, when the request is repeated with it in `If-None-Match`, then 304 with no body and the count unchanged.
- [ ] Given a request with the user agent `Mozilla/5.0 (compatible; Googlebot/2.1)`, then 200 with the file and the count unchanged; given a HEAD request, then 200 with `Content-Length` and no body and the count unchanged; given a POST, then 405.
- [ ] Given `view=1` on a PDF, then `Content-Disposition` starts with `inline`; given `view=1` on a `.docx`, then it starts with `attachment`.
- [ ] Given a version whose `file_name` is `Übersicht – Größen "v2".pdf`, then the header is exactly `attachment; filename="_bersicht _ Gr__en _v2_.pdf"; filename*=UTF-8''%C3%9Cbersicht%20%E2%80%93%20Gr%C3%B6%C3%9Fen%20%22v2%22.pdf`.
- [ ] Given a real PDF uploaded as `report.php.pdf`, then its row's `file_name` is `report.php.pdf`, its stored name ends `.bin`, and it is served as `application/pdf` with `filename="report.php.pdf"`.
- [ ] The leak test of Must never 1 passes.
- [ ] Given the lab's web server (Apache), when a stored file's own address is requested directly, then the answer is 403.

**F3 Add several at once.** Code: `Admin\BulkAdd`, `Documents`, `Upload`. On our screen (F6): a form with a file field that takes several files, the category checkboxes, the document type checkboxes, "Who can download" (default "Everyone"), and "Publish them now" (unticked). Under the file field: "Up to <n> files at a time, <size> each." where n is PHP's `max_file_uploads` and the size is the host's upload limit. Submitting it (a POST to `admin-post.php`, done within that request, no background job) makes one document per file: the title is the file name without its extension, with `-` and `_` turned into spaces; version 1 with label "1" and today's date; the chosen categories, types and access; a draft, or published when the box is ticked. Each file goes through F1's checks 1 to 5 and 9, and the document cap. The screen then says "<a> added, <r> refused." and lists each refused file with its message. When the whole request was larger than PHP's `post_max_size`, PHP throws the form's body away. So the form's `action` and its nonce are in the form's address (`admin-post.php?action=perfdocs_bulk_add&_wpnonce=…`), not in the body: the handler checks the capability and the nonce as usual, then, finding no files and a `CONTENT_LENGTH` larger than `post_max_size`, says "The files together are larger than this site allows in one upload (<post_max_size>). Add fewer at a time." and adds nothing.

PHP also keeps only the first `max_file_uploads` files of a submission and drops the rest without an error. A small inline script of `Admin\BulkAdd`, on our screen only, puts the number of chosen files in a hidden field `perfdocs_chosen` when the form is sent. When that number is larger than the number of files that arrived, the result adds "<k> files were not received: this site accepts <n> at a time. Add them again." ("1 file was not received" when k is 1) Without JavaScript, the line under the file field is the only warning (a known limit).

- [ ] Given three files, `pump-a.pdf`, `valve_b.docx` and `notes.php`, with category "Pumps" ticked and "Publish them now" unticked, when the form is submitted, then two draft documents exist, titled "pump a" and "valve b", each in "Pumps" with one `current` version, and the screen says "2 added, 1 refused." with `notes.php` and message 4.
- [ ] Given "Publish them now" is ticked, then the added documents are published and their stable links answer 200.
- [ ] Given 1,999 documents exist and two valid files are submitted, then one document is added and the other file is listed as refused with the cap message, "2,000 documents is the limit. Trashed documents count until the trash is emptied."
- [ ] Given a subscriber, a logged-out request, or a manager's request without the nonce, then nothing is added and the answer is 403.
- [ ] Given a submission larger than `post_max_size` (the lab sets it to 1 MB and sends 2 MB), then the screen shows the `post_max_size` message and nothing is added.
- [ ] Given `max_file_uploads` is 2 and 3 valid files are chosen with JavaScript on, then 2 documents are added and the screen also says "1 file was not received: this site accepts 2 at a time. Add them again."

**F4 The library on a page.** Code: `Front\Query` (which documents a visitor gets), `Front\Library` (the markup and its states), `assets/library.js`, `assets/library.css`. The page is rendered by the server and works without JavaScript; the script only saves a page load.

*What is printed*, on a page with the block or shortcode (F5): a form (method GET, to the page itself) with a search field labelled "Search documents", a "All categories" select, an "All types" select, a "Sort by" select ("Title", "Newest"; it starts at the block's `orderby`) and a Search button; then a results region with `aria-live="polite"` holding a count line ("Showing 1–25 of 132 documents"), the table, and "Previous" and "Next" links with "Page 2 of 6" between them.

*The table.* One row per document. The first column is the title with the description under it; the last is the link. Between them, the columns the block asks for, in its order: `category` (names, comma-separated), `type`, `version` (the current version's label), `date` (the current version's date in the site's date format), `file` (the extension in capitals and the size, "PDF, 1.2 MB"). On a narrow screen each row stacks into a card, with each cell's column name before it (CSS only); a cell with no value is left out of the card, so no column name stands alone, while the wide table keeps every cell so its columns line up. The link is `<a href="<stable link>">Download</a>` with `aria-label="Download <title> (PDF, 1.2 MB)"`. With the block's `open_in_browser` on, the link of a PDF or raster image is the stable link plus `&view=1`, reads "Open", and opens in the same tab; other types stay "Download". The filter `perfdocs_row_link` receives the link's HTML and the row's data (id, title, extension, size, stable link) and returns the HTML to print. The row's data has no file path.

*Which documents* (`Front\Query`). A `WP_Query` for published `perfdocs_doc` posts, narrowed in this order: the block's own `categories` and `types`; the visitor's access (a logged-out visitor gets only `_perfdocs_access` = `public`); the chosen category (its child categories included) and the chosen type, both when both are chosen; the search words (WordPress's own search over the title, the description and the search text of F1; trimmed, 100 characters at most). Sorted by title A to Z, or, for "Newest", by `_perfdocs_date` newest first and then title. `per_page` rows a page (the block's setting, 10 to 100). The two selects list only terms that have a published document, within the block's own `categories` and `types`; a category that holds only "Logged-in users only" documents is therefore offered to a logged-out visitor and gives the "No documents match" state.

*The address.* The form's fields are `dl_s`, `dl_cat` and `dl_type` (term ids), `dl_sort` (`title` or `date`) and `dl_page`, so a filtered list has an address that can be shared. Without JavaScript, the form and the page links are ordinary requests for the page. With it, the script sends the same values to `GET performant-docs/v1/documents` (§9), with the block's own settings and, when the page was rendered for a logged-in user, the REST nonce; it puts the returned HTML into the results region and updates the address bar with `history.replaceState`. It runs when the form is submitted, when a select changes, and when a page link is pressed; never while typing. Two libraries on one page each keep their own results with JavaScript; without it they share the address's values (a known limit).

| State | Shown |
| --- | --- |
| No listed document exists for this visitor within the block's categories and types, and nothing is searched or chosen | "No documents are available yet." and no form |
| A search or a choice matches nothing | the form, and "No documents match. Clear the search to see all documents." with a "Clear" link to the page without `dl_` values |
| The script is waiting for an answer | the results region has `aria-busy="true"` and reads "Loading documents…" |
| The REST request fails (any status but 200, or no answer) | the script submits the form as an ordinary page request |
| `dl_page` is beyond the last page | the last page |
| An unknown `dl_sort`, or a `dl_cat` or `dl_type` that is not a term of ours | ignored, as if absent |

- [ ] Given the fixture (§12: 8 public and 1 `members` document published, 2 drafts, 1 trashed) and a logged-out visitor, when a page with the block is loaded, then the count line reads "Showing 1–8 of 8 documents", sorted by title, and neither the `members` document, the drafts nor the trashed document appears anywhere in the page's HTML.
- [ ] Given the same page and a logged-in subscriber, then the count line reads "Showing 1–9 of 9 documents".
- [ ] Given a logged-out visitor chooses "Pumps", then 5 documents are listed (3 in "Pumps", 2 in its child "Series A"); "Series A": 2; "Valves": 3; "Pumps" with type "Manual": 2.
- [ ] Given a logged-out visitor searches "ab-1234", then exactly 1 document is listed, the one whose current file is `AB-1234-datasheet.pdf`.
- [ ] Given a search for "zzzz", then the "No documents match" state is shown, and "Clear" returns to all 8.
- [ ] Given "Newest" is chosen, then the first row is the document with the latest current-version date.
- [ ] Given the large fixture (2,000 public documents) and `per_page` 25, then the count line on page 80 reads "Showing 1,976–2,000 of 2,000 documents", and `dl_page=81` shows page 80.
- [ ] Given JavaScript is off, then the search, both selects, the sort and the page links all work as page requests and give the same rows.
- [ ] Given the REST route answers 403 (a security plugin refusing logged-out REST requests, simulated by the lab), when Search is pressed, then the page reloads with the search applied.
- [ ] Given `open_in_browser` is on, then a PDF's link ends `&view=1` and reads "Open", and a `.docx` link is unchanged.
- [ ] Given keyboard-only use and a screen reader (axe-core: no serious or critical violations), then the form, every link and the page links are reachable in order, and new results are announced.

**F5 Putting it on a page.** Code: `Front\Embed`: the block `performant/document-library` (rendered by the server; the editor shows the same render), the shortcode `[performant_document_library]` with the same settings, and the shortcode `[performant_document id="123"]`.

| Setting | Values | Default |
| --- | --- | --- |
| `categories` | category ids or slugs, comma-separated: only these and their children | all |
| `types` | document type ids or slugs | all |
| `columns` | any of `category`, `type`, `version`, `date`, `file`, in the order to show | all five, in that order |
| `per_page` | 10 to 100; a value outside is moved to the nearest end | 25 |
| `orderby` | `title` or `date` | `title` |
| `search` | `1` or `0`: show the search field | `1` |
| `filters` | `1` or `0`: show the two selects | `1` |
| `open_in_browser` | `1` or `0` | `0` |

`[performant_document id="123"]` prints one link to that document's stable link, reading "<title> (PDF, 1.2 MB)", or the shortcode's `text` when given; it prints nothing when the document is not listed for the visitor. It needs no script or style.

Styles and the script are enqueued only on a request that renders the library block or shortcode. The CSS is scoped to the library's container and uses the theme's fonts and colours.

- [ ] Given a page without the block or either shortcode, then the page has no markup, style or script of ours and +0 queries.
- [ ] Given the block with `categories` set to "Valves", then only its 3 public documents can be found by a logged-out visitor, and the category select offers only "Valves".
- [ ] Given `columns="file,date"`, then the table has exactly the title, file, date and link columns, in that order.
- [ ] Given `per_page="500"` on the large fixture, then the first page has 100 rows and the count line reads "Showing 1–100 of 2,000 documents".
- [ ] Given `[performant_document id="123"]` for a public document, then one link to `/?perfdocs_doc=123` is printed; for a `members` document and a logged-out visitor, nothing is printed.
- [ ] Given the block in a block theme, the shortcode in Elementor's shortcode widget and in the classic editor, then the library renders and searches in each.

**F6 Screen, status, folder check, WP-CLI.** Code: `Admin\Screen` (CORE C3), `Status`, `ProtectionCheck`, `Jobs`, `Rest`, `Cli`. Media → Document Library, one screen, rendered by the server, with no tabs and no settings.

- **Status header** (`Status`), the first matching line:

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | the versions table could not be created | "The plugin's table could not be created: <database error>" (the database's own message for the failed `CREATE TABLE`, kept in `table_error`) | creation succeeds (tried on each visit) |
| red | the store does not exist and can't be created, or can't be written | "The documents folder can't be written. Ask your host to make the uploads folder writable." | it can be written (tried on each visit) |
| amber | the daily clean-up was held (`cleanup_held` is set; Background work below) | "The daily clean-up deleted nothing on <date>: <reason>. No file will be deleted until the table can be read and matches the documents again. Restore the plugin's table from a backup, or ask your host." The reason is "the plugin's table is missing" (`table_missing`), "the plugin's table could not be read" (`read_failed`) or "the plugin's table has no current version for a document that had one" (`table_untrusted`) | a later run of the clean-up is not held |
| amber | the missing list is not empty | "<n> files are missing from the documents folder. Open each document, upload the file again as a new version, then remove the version marked 'File missing'." with links to the first 10 documents | the list is empty |
| amber | the document cap is reached | "2,000 documents is the limit. Trashed documents count until the trash is emptied." with the fix (the `perfdocs_max_documents` filter) | the count is under the cap |
| green | at least one document exists outside the trash (any status but `trash` and `auto-draft`; drafts only gives "0 documents published") | "<n> documents published. <m> downloads counted." | — |
| grey | otherwise (no document outside the trash) | the F1 empty state | — |

*The missing list* is part of the option `perfdocs_state`: version ids, 50 at most. A version enters it when F2's line 8 applies, or when the edit screen finds a kept version's file absent or unreadable. Once it holds 50, no further version is entered, and the header's `<n>` reads "50 or more". A version leaves it when it is no longer kept, when its document is deleted, when the edit screen finds its file present and readable again (F1), or when `wp performant-docs verify` runs: `verify` replaces the list with the first 50 versions it found `missing` (a file that is absent or can't be read). A version `verify` reports as `changed` (the file is there but its SHA-256 differs from the row's) is printed for the owner and nothing more: it does not enter the list, and its stable link still serves the file.

- **Documents:** counts (published, drafts, "Logged-in users only"), and buttons: All documents and Add document (WordPress's own screens for the post type), Categories, Document types. On the All documents list, our columns are: categories, document types, who can download, current version (label and date), file (type and size, or "No file"), downloads (the document's total).
- **Add several at once:** F3.
- **Most downloaded:** the 10 published documents with the highest totals above 0, each with its total, and the line "Counts are requests for a file, not people. Nothing about a visitor is stored." Drafts and trashed documents are not in it. With no published document counted yet, it says "No downloads counted yet."
- **Folder protection** (`ProtectionCheck`): one line with the stored state, and a "Check now" button.

| Stored state | Shown |
| --- | --- |
| `unchecked` (the default) | "Not checked yet." |
| `blocked` | "Your web server refuses direct requests to the documents folder. Checked <date>." |
| `open` | "Your web server would hand over a file from the documents folder to someone who knew its exact address. Those addresses are random, 32 characters long and never shown, so documents can still only be reached through their links. To close this as well, add this rule to your server's configuration:" followed by the rule (§15.1) and "Checked <date>." |
| `unknown` | "The check could not reach this site from itself: <error>. Try again, or ask your host." The error is the transport error's own code and message (for example "http_request_failed: Operation timed out"); it is shown here and not written to the event log |

"Check now" (a POST to `admin-post.php`) writes a file `probe-<32 hexadecimal characters>.txt` holding a second random 32-character token into the store, requests its own address once (`wp_remote_get`, 5-second timeout, no redirects followed), and deletes the file whatever the answer. A 200 answer whose body contains the token gives `open`; a transport error gives `unknown`; anything else gives `blocked`. The request does not go through CORE C7, which refuses addresses on the site's own machine; `ProtectionCheck` records it in the event log itself (host, status, milliseconds). Nothing else in the plugin makes a request.

- **Foot of the screen:** "Keep documents and files when the plugin is deleted" (off; a POST to `admin-post.php`), with the line "When this is off, deleting the plugin deletes every document and every uploaded file." And Copy diagnostics (CORE C8), also in Site Health → Info: document counts by status and access; version rows by state; the total size of kept files; the store's path relative to the uploads folder and whether it can be written; the folder protection state and its date; the number of missing files; the host's upload limit and `max_file_uploads`; whether `fileinfo` is loaded; the caps in force. Event-log lines carry ids, numbers, our own reason codes and, for the folder check, the site's host name: no titles, no file names, no stored names, no raw error text, and nothing about a visitor.

WP-CLI (a person at the shell counts as the owner):
- `wp performant-docs list [--status=<publish|draft>] [--access=<public|members>] [--format=<table|json|csv>]`: every document that is not trashed (2,000 at most by default); `--status=draft` means every draft status in the sense of the words above (`draft`, `pending`, `future`, `private`), never trashed ones; columns `id`, `title`, `status`, `access`, `version` (the current number), `label`, `date`, `file`, `size`, `downloads`.
- `wp performant-docs add <file>... [--title=<title>] [--category=<slugs>] [--type=<slugs>] [--access=<public|members>] [--publish]`: one document per file, as F3 but with F1's checks 3 to 5 and 9 (checks 1 and 2 are about browser uploads, so a local file is limited only by the disk, as in `add-version`), and the document cap; `--title` only with one file; drafts unless `--publish`.
- `wp performant-docs add-version <id> <file> [--label=<label>] [--date=<YYYY-MM-DD>] [--note=<note>]`: F1's checks 3 to 9.
- `wp performant-docs verify [--format=<table|json|csv>]`: for every kept version, one at a time, checks that the file is in the store and can be read, and that its SHA-256 equals the row's; prints each that fails (`id`, `document`, `number`, `problem`: `missing` for absent or unreadable, or `changed`); rewrites the missing list.
- `wp performant-docs protection`: runs the folder check and prints the state.
- Exit codes: 0 when the command finished with nothing wrong (`verify` found no problem; every file of `add` was added; `protection` gave `blocked` or `open`). 1 when it finished or stopped with a problem: a file refused by F1's checks (the others are still added, and each refusal is printed), a file that can't be read, `verify` finding any problem, `protection` giving `unknown`, the table or store unusable. 2 for a value we check and refuse before doing anything: an unknown `--format`, `--status` or `--access`; a `--date` that is not a real date; an `<id>` that is not a document; a file path that doesn't exist; `--title` with more than one file; a `--category` or `--type` slug that is not an existing term (terms are never created from the command line). WP-CLI's own argument errors exit 1 before our code runs.

**Background work.** One job, `CleanupJob` (CORE C5), once a day: it deletes files in the store that are more than 24 hours old, that no version row names, and whose names match `^[0-9a-f]{32}\.bin$` or `^probe-[0-9a-f]{32}\.txt$` (an upload cut short, a probe left behind), 500 files or 20 seconds per batch, and records how many it removed. It never touches a file a row names, the two guard files, or anything else someone put in the folder.

*Before it deletes anything* (Must never 4), at the start of every batch, in this order: (1) the versions table exists; (2) one query finds whether any `perfdocs_doc` post, of any status, that has `_perfdocs_date` (so it has had a current version) has no `current` row; (3) one query reads which of the batch's candidate names a row holds (`SELECT stored_name … WHERE stored_name IN (…)`). After each query it checks `$wpdb->last_error`, because `get_col()` returns an empty list on a database error. When (1) fails (`table_missing`), any query errs (`read_failed`), or (2) finds such a document (`table_untrusted`), the run stops at once and that batch deletes nothing; the job records one failure in the event log with the reason code, and sets `cleanup_held` (the reason and the time) in `perfdocs_state`, which shows the amber line of the status header. The next daily run tries again; a run that is not held clears `cleanup_held`. A file whose age can't be read is skipped. It also rewrites a guard file that has gone missing. Idle, the plugin costs one scheduled event a day. Nothing else runs in the background, and there is nothing to cancel.

- [ ] Given a subscriber, then our screen answers 403 (WordPress's own refusal), every `admin-post.php` action of ours answers 403 and changes nothing, and `GET /status` answers 403. Given a logged-out request, then our screen answers 302 to the login page, every action answers 403 and changes nothing, and `GET /status` answers 401.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given the lab answers the probe request with 200 and the token, when "Check now" is pressed, then the state is `open`, exactly one request was made, to the site's own host, and no probe file remains; given a 403 answer, `blocked`; given a transport error, `unknown`.
- [ ] Given activation and a visit to our screen without pressing "Check now", then no request of any kind was made.
- [ ] Given three files in the store that no row names, `<32 hex>.bin` 25 hours old, `<32 hex>.bin` 1 hour old and `notes.txt` 25 hours old, and a deleted `.htaccess`, when `CleanupJob` runs, then only the first is deleted, `.htaccess` is back, and `index.php` and every file named by a row are untouched.
- [ ] Given the fixture plus three unnamed `<32 hex>.bin` files 25 hours old, when `CleanupJob` runs (a) after the versions table is dropped, (b) with the lab making the lookup query return a database error, and (c) after the table is emptied while its documents remain, then in each case no file in the store is deleted, exactly one failure is in the event log with `table_missing`, `read_failed` or `table_untrusted`, and the status header shows the clean-up line; when the table is put back and the job runs again, only the three unnamed files are deleted and the line is gone.
- [ ] Given the fixture, when `CleanupJob` runs, then no file named by a row is deleted (every fixture file's SHA-256 is unchanged).
- [ ] Given `wp performant-docs verify` on the fixture after one kept file is deleted by hand, then it prints that version with `missing` and exits 1; on the untouched fixture it exits 0.
- [ ] Given `wp performant-docs add a.pdf b.pdf --title=X`, then nothing is added and the exit code is 2.
- [ ] Given only drafts exist, then the status header is green and reads "0 documents published. 0 downloads counted." and "Most downloaded" says "No downloads counted yet."
- [ ] Given a file of the missing list is put back by hand, when its document's edit screen is opened, then it leaves the missing list and the amber line goes when the list is empty.

### v0.2 flows (F7 to F15)

Everything above is v0.1 and does not change. The flows below are **v0.2**; each continues the numbering, keeps the rules of §6, and where it extends a v0.1 table it says which line it adds. v0.2 is done when every v0.2 box is ticked. Words used above keep their meaning, with two additions: a document is *expired* when its end date (F13) has passed, and a document is *listed* for a visitor when it is published, not expired, and allowed for that visitor (F9). A page with `layout`, `detail`, `zip` and the other new settings set to their defaults looks and works as it did in v0.1.

**v0.2 build order.** Milestone 5, the rules every later feature relies on: `Access` (F9), `Expiry` (F13) and `ExtraDetails` (F14), with their fields in the editor, their lines in `Front\Query` and `Front\Download`, and the diagnostics lines. Milestone 6: `Front\Download`'s `Range` answers (F12), `Front\LibraryCards` (F7) and the visitor's page size (F8). Milestone 7: the document's view, `Front\Detail` (F10), and `Front\ZipDownload` (F11). Milestone 8: `Importer` and `Admin\MediaImport` (F15), then a pass that checks the v0.2 budgets (§10) and the edge cases (§12) on the large fixture. v0.2 issues do not wait for a release.

**F7 Grid and folders layouts.** Code: `Front\LibraryCards` (the card grid and the folders), `Front\Library`, `Front\Query`, `Front\Embed`, `assets/library.css`. New settings of the block and the shortcode (F5), all optional:

| Setting | Values | Default |
| --- | --- | --- |
| `layout` | `table` (F4), `grid` or `folders` | `table` |
| `grid_columns` | 1 to 6; a value outside is moved to the nearest end. Used by `grid` and `folders` | 3 |
| `card` | any of `description`, `category`, `type`, `version`, `date`, `file`, `details` (F14), in the order to show | `description,file` |

*Grid.* The form, the count line, the results region and the page links are F4's, unchanged; only the table is replaced by a list of cards, one per document, in the same order. A card holds the title, then the chosen `card` content, then the same link as the table's (same `perfdocs_row_link` filter, same `open_in_browser` rule, same `aria-label`). The columns are CSS only: `grid_columns` across on a wide screen, 2 under 782 px and 1 under 480 px. A cell with no value is left out of the card.

*Folders.* A *folder* is a category. With no search words and no `dl_cat`, the results region shows the block's top-level categories (the block's `categories` setting, or every top-level category) as folders, each with its name and "<n> documents" (the listed documents in it and in its child categories, counted once each), then, under them, the listed documents that have no category, as the table. In a chosen category (`dl_cat`), it shows a path ("All documents / Pumps / Series A", each part but the last a link), the category's child categories as folders, then the listed documents that are in this category itself, as the table. A folder with no listed document for this visitor is not shown. With search words, the layout shows a flat result across every category, as the table, with the path "All documents"; the "All categories" select is not shown in this layout, because the folders do that job; the type select, the sort and the page size still are. Folder links are ordinary `?dl_cat=<id>` addresses, so they work without JavaScript and can be shared. The counts come from one read of at most 2,000 listed document ids and one read of their terms, not one query per folder.

| State | Shown |
| --- | --- |
| `layout` is not one of the three | `table` |
| A grid or folders library has no listed document | F4's "No documents are available yet." |
| A folder has no listed document in it or below it for this visitor (a direct `dl_cat` for it) | F4's "No documents match" state |
| Search words and `layout=folders` | the flat result and its path, as above |

- [ ] Given the fixture, `layout="grid"` and `grid_columns="2"`, when a logged-out visitor loads the page, then 8 cards are in the results region, in title order, each with a Download link to its stable link, and the count line reads "Showing 1–8 of 8 documents".
- [ ] Given `grid_columns="9"` and `grid_columns="0"`, then the grid uses 6 and 1 columns.
- [ ] Given `card="file,date"`, then each card holds the title, the file line and the date, in that order, and no description.
- [ ] Given `layout="folders"` and a logged-out visitor, then the folders "Pumps" (5 documents, its child "Series A" included) and "Valves" (3) are shown, and no `members` document is counted; given a logged-in subscriber, "Valves" reads "4 documents".
- [ ] Given the visitor presses "Pumps", then the path "All documents / Pumps", the folder "Series A" (2) and the 3 documents in "Pumps" itself are shown; given "Series A", 2 documents and no folders.
- [ ] Given a search for "ab-1234" in the folders layout, then one document is listed with the path "All documents", and no folder.
- [ ] Given JavaScript is off, then every folder link and every page link works as a page request and gives the same results.
- [ ] Given the large fixture (2,000 documents) in each layout, then the first render stays inside §10's v0.2 budget.
- [ ] Given axe-core on each layout, then there is no serious or critical violation, and a folder's link reads its name and count.

**F8 The visitor chooses how many documents a page shows.** Code: `Front\Library`, `Front\Query`, `Rest`, `assets/library.js`. A new setting, `per_page_choice` (`1` or `0`, default `0`). When it is `1`, the form of F4 has a "Documents per page" select with the values 10, 25, 50 and 100 and the block's own `per_page` (so 5 values at most, no duplicates, in order). The choice is the form field `dl_per` and `per` in the REST route; it is part of the address and is kept nowhere else: no cookie, no storage of the browser, no user meta (Must never 3). A value that is not one of the select's values is ignored, as if absent. Changing the select runs the search like the other selects (F4), and starts again at page 1.

- [ ] Given `per_page_choice="1"` and `per_page="25"` on the large fixture, then the select offers 10, 25, 50 and 100, and `dl_per=50` shows "Showing 1–50 of 2,000 documents" and 40 pages.
- [ ] Given `dl_per=7`, then the block's 25 is used; given `per_page_choice="0"` and `dl_per=50`, then `dl_per` is ignored.
- [ ] Given `per_page="10"`, then the select offers 10, 25, 50 and 100 once each.
- [ ] Given the choice is made, then no cookie is set, nothing is written to the browser's storage and no row is written to the database.
- [ ] Given `GET /documents?per=500`, then 400 `perfdocs_bad_request` naming `per`.

**F9 Access by role.** Code: `Access` (the one rule: may this requester have this document), `Admin\DocumentEditor`, `Admin\EditorBoxes`, `Admin\BulkAdd`, `Front\Query`, `Front\Download`, `Cli`. In v0.1 "Who can download" has two values; v0.2 adds a third, `roles` ("Chosen roles"): the document can be downloaded only by a logged-in user who has at least one of the chosen roles on this site. The value is stored as `_perfdocs_access` = `roles`, and the chosen role slugs as one meta row each under `_perfdocs_role`. A site that goes back to v0.1 reads `roles` as "not exactly `public`", so as `members`, which is the stricter reading that v0.1 already guarantees.

| Who | Result |
| --- | --- |
| a manager | always allowed, for every access value |
| a logged-out visitor | not allowed (F2 line 6's redirect to the login page applies to `roles` too) |
| a logged-in user with one of the chosen roles on this site | allowed |
| a logged-in user with none of them, including a user on a multisite network who is not a member of this site | not allowed |
| any user, when no role is stored, or every stored role slug has been deleted from the site | not allowed; managers only |

*The edit screen.* "Who can download" gets the third choice "Chosen roles", and a list of the site's roles (WordPress's own role names, `wp_roles()`) as checkboxes, shown when it is chosen (and always printed, so it works without JavaScript). Saving "Chosen roles" with no role ticked keeps the earlier access and shows "Choose at least one role." A stored role that no longer exists is listed as "<slug> (no longer exists)". The document list's "who can download" column reads "Roles: Editor, Shop manager". "Add several at once" (F3) gets the same choice and checkboxes. WP-CLI takes `--access=roles` with `--role=<slugs>` (each must be an existing role, else exit 2; `--access=roles` without `--role` exits 2), and `list --access=roles` filters.

*Where the rule applies.* `Access` is the only place that decides it; `Front\Query` (the list, both selects' terms, the folder counts, the zip, the document's view) and `Front\Download` both call it. **F2 gets one line, between its lines 6 and 7:** *6b. the access is `roles`, the requester is logged in, and has none of the roles and is not a manager: 404.* A document of this kind is listed for a logged-in user with a role, and for nobody else. `Front\Query` adds it with one nested meta clause, so the query count does not change. `X-Robots-Tag: noindex` is sent for `roles` as for `members`.

- [ ] Given a published document with access `roles` and the role `editor`, when a logged-out browser requests its stable link, then 302 to the login address; when a subscriber does, then 404 "This document is not available."; when an editor does, then 200 with the file and `X-Robots-Tag: noindex`; when an administrator does, then 200 and no count.
- [ ] Given that document and a logged-out visitor, a subscriber and an editor, when the library page is loaded, then it is listed for the editor only, and its title is in the page's HTML for nobody else.
- [ ] Given that document, then it is not counted in the folder numbers, not in the zip, and not in the document's view for the subscriber (F7, F10, F11).
- [ ] Given a document saved as "Chosen roles" with nothing ticked, then its earlier access is kept and "Choose at least one role." is shown.
- [ ] Given the role `editor` is removed from the site, then the document answers 404 to every non-manager and the editor screen shows "editor (no longer exists)".
- [ ] Given a multisite user who is not a member of the site, then the document answers 404 to them.
- [ ] Given a crafted save with `_perfdocs_access` set to `roles` and a slug that is not a string of letters, digits, `_` and `-`, then that slug is dropped.
- [ ] Given `wp performant-docs add a.pdf --access=roles`, then nothing is added and the exit code is 2.
- [ ] Given the leak test of Must never 1 runs over every new answer of this flow, then it passes.

**F10 A document's own view, with a preview.** Code: `Front\Detail`, `Front\Library`, `Front\Embed`. This is the "page per document" without a new post type, address or rewrite rule: the document's view is the library's own page with `dl_doc=<post id>` added. A new setting, `detail` (`1` or `0`, default `0`). When it is `1`, each title in the table and the cards links to the page with `dl_doc=<id>`, and the document's view replaces the list for that request. The document's stable link and Must never 5 are untouched, and the download link is still the stable link.

*What the view shows:* the title; the full description; the categories and the types; the current version's label, date, and the file's extension and size; the extra details (F14); the download link (the same markup, filter and `open_in_browser` rule as F4's row); a preview, below; and "Back to the list" (the same page with the other `dl_` values and no `dl_doc`). Earlier versions and notes are never shown.

*The preview.* For a raster image (`png`, `jpg`, `jpeg`, `gif`, `webp`), an `<img>` whose source is the stable link plus `&view=1`, with `alt` the title, `loading="lazy"` and the file's own limits (no resizing). For a PDF, nothing is embedded: the "Open" link of F4 is shown, since the plugin has no viewer (§7). Other types have no preview. The preview goes through F2, so it follows the same checks and is not counted twice (`Counter` counts an image request like any other; a visitor who opens the view and downloads makes two requests, a known limit that the "counts are requests" line already states).

| State | Shown |
| --- | --- |
| `dl_doc` is not a whole number, or not a document of ours | the library's list, as if absent |
| The document is not listed for this visitor (draft, trashed, expired, not allowed) | "This document is not available." and "Back to the list"; the page sends `noindex` (`wp_robots`) and the same words for every reason |
| The document has no current version | as "not available" |
| The current version's file is missing | the view without the preview, and the download link as in F4 (the link itself answers 404, F2 line 8) |
| `detail` is `0` and `dl_doc` is in the address | ignored; the list is shown |

The view is one server render with no script. It adds one `WP_Query` by id and the document's terms and meta; the page title and the address of the page are the page's own (a known limit: the page does not take the document's title).

- [ ] Given `detail="1"`, when a logged-out visitor presses the title "Series A pump datasheet", then the page shows its full description, its categories, "AB-1234-datasheet.pdf" metadata as extension and size, the Download link, and "Back to the list", and no earlier version.
- [ ] Given a PNG document, then the view holds an `<img>` whose source ends `&view=1` and that answers 200 with `Content-Disposition: inline`; given a PDF, then no `<img>` and no `<iframe>`, `<embed>` or `<object>`, and the "Open" link; given a `.docx`, no preview.
- [ ] Given `dl_doc` for a draft, a trashed document, an expired one, a `members` one (logged out) and a `roles` one (wrong role), then each shows "This document is not available." with the same words, and no title, file name or description of that document is in the page's HTML.
- [ ] Given "Back to the list" after a search, then the search words and page are kept.
- [ ] Given `detail="0"` and `dl_doc=123`, then the list is shown.
- [ ] Given a title containing `<script>`, then it is printed escaped in the view.
- [ ] Given axe-core on the view, then there is no serious or critical violation.

**F11 Download several documents as one zip.** Code: `Front\ZipDownload` (the request and the writer), `Access`, `Counter`, `Front\Library`, `Front\LibraryTable`, `Front\LibraryCards`. A new setting, `zip` (`1` or `0`, default `0`). When it is `1`, each row or card has a checkbox "Select <title>", and under the results there is a button "Download selected (.zip)". The checkboxes belong to a second form (the HTML `form` attribute), a GET to the home URL with `perfdocs_zip[]=<id>` for each ticked one, so it works without JavaScript and does not send the search form's fields. The same request can be written `?perfdocs_zip=12,34,56`.

*The request.* On `init` at priority 20, next to F2's check: when `perfdocs_zip` is in the query string and `perfdocs_doc` is not, the request is ours. Every answer defines `DONOTCACHEPAGE` and sends `Cache-Control: private, no-cache`, as F2's. It is decided by the first matching line:

| # | Condition | Answer |
| --- | --- | --- |
| 1 | the method is not GET or HEAD | 405 with `Allow: GET, HEAD` |
| 2 | the list is empty, has more than 10 ids, or an id is not a whole number above 0 (duplicates are dropped first) | 404 |
| 3 | any id fails F2's lines 2, 3, 6b and 7 for this requester, or is expired (F13) and the requester is not a manager, or is not a published document, or `v` is in the address | 404, the same for all: one refused document refuses the whole zip, so the answer never says which |
| 4 | any document's access is not `public` and the requester is not logged in | 302 to `wp_login_url( <this address> )` |
| 5 | any current version's file is not in the store or can't be read | 404; each such version is entered in the missing list and the event log as F2's line 8 does |
| 6 | the files together are larger than the limit (500 MB; filter `perfdocs_zip_max_bytes`, moved to between 1 MB and 1,000 MB) | 404 |
| 7 | otherwise | 200 with the zip (HEAD: the headers only) |

(Line 3 is checked before line 4 for every document, so a logged-out visitor learns nothing about a document that is a draft; F2's line 6 rule, that a logged-out requester may learn that a `members` document exists at an id, is the one thing line 4 keeps.)

*The zip.* Written by plain PHP, with no `ZipArchive` and no library, in the "stored" method (no compression), so no temporary file is made and no memory grows with the files: for each document in the order requested, the current version's file under its cleaned `file_name` (a second file of the same name becomes `name (2).ext`, then `(3)`), with the UTF-8 name flag set. Each file's CRC-32 is read in one pass (`hash_file('crc32b')`) before its bytes are sent in 64 KB chunks, so the whole length is known and `Content-Length` is exact. The limit of line 6 keeps the whole zip under 4 GB, so ZIP64 is never needed. Headers: `Content-Type: application/zip`, `Content-Disposition: attachment; filename="documents.zip"`, `X-Content-Type-Options: nosniff`, `X-Robots-Tag: noindex`, `Accept-Ranges: none`, and no `ETag`; a `Range` header is ignored. A file that changes size between the checksum and the sending breaks the zip (the connection is closed short); that is a known limit. No header or entry name carries a stored name.

*Counting:* each document's current version is counted once, by `Counter`'s rules (a manager, HEAD or a crawler is not counted; the filter `perfdocs_count_download` is asked per version), by one UPDATE per version before the body is sent. `perfdocs_downloaded` fires once per counted version.

| State | Shown |
| --- | --- |
| `zip` is `1` and nothing is ticked and the button is pressed | the request answers line 2's 404 page; the script-free form also has "Tick at least one document." as the button's `title`; with JavaScript the button is disabled until one is ticked |
| More than 10 are ticked | with JavaScript the 11th box can't be ticked and a line says "Up to 10 documents at a time."; without it, line 2's 404 |
| The zip is refused by line 3 | "This document is not available." (F2's page) |

- [ ] Given three public documents are ticked and the button is pressed, when the request is made, then 200 `application/zip`, `Content-Length` equals the bytes received, the zip lists the three `file_name`s, each entry's CRC-32 and bytes match the stored files, and each version's count rose by 1.
- [ ] Given two documents with the same file name, then the second entry is `name (2).ext`.
- [ ] Given one of three documents is a draft, a trashed one, an expired one, or a `roles` one the requester lacks, then the whole answer is 404 and no count changed; given a logged-out request that includes a `members` document, then 302 to the login address.
- [ ] Given 11 ids, an id `0`, an id of another post type, and a `v` in the address, then each answers 404.
- [ ] Given files together over the limit (the lab lowers it to 1 MB), then 404.
- [ ] Given a HEAD request, then the headers only and no count; given a POST, 405; given a crawler's user agent, the zip and no count.
- [ ] Given a 400 MB total under PHP's 64 MB memory limit (nightly), then the zip is sent whole and the request's peak memory stays under 8 MB.
- [ ] Given a file removed from the store by hand, then 404, one `file_missing` failure for it, and the missing list holds it once.
- [ ] Given the leak test of Must never 1 over the zip's headers and entry names, then it passes.

**F12 Resumable downloads (`Range`).** Code: `Front\Download`, `Counter`. F2 ignored `Range` and said `Accept-Ranges: none`. In v0.2 the file answer of F2's line 10 supports one byte range, so a browser or download tool can resume an interrupted download. Everything else in F2 (lines 1 to 9, the headers, `nosniff`, `Content-Disposition`, the `ETag`) is unchanged.

| Request | Answer |
| --- | --- |
| no `Range` header, or one that is not a `bytes=` range | 200 and the whole file, as F2; `Accept-Ranges: bytes` |
| `Range: bytes=<a>-<b>`, `bytes=<a>-` or `bytes=-<n>` that lies at least partly inside the file | 206 with `Content-Range: bytes <a>-<b>/<size>`, `Content-Length` of the part, the part streamed in 64 KB chunks (a `b` past the end is cut to the end) |
| a range that starts at or after the end of the file, or `bytes=-0` | 416 with `Content-Range: bytes */<size>`, no body |
| more than one range (`bytes=0-9,20-29`) | ignored; 200 with the whole file |
| `If-Range` that does not equal the `ETag` | the `Range` is ignored; 200 with the whole file |

*Counting.* A request counts (by `Counter`'s other rules, F2) when it has no `Range` header, or its range starts at byte 0, or it asks for the last `n` bytes with `n` at least the file's size; so a resumed download (a range that starts later) adds nothing and the first request of a download adds 1. A 416 is not counted. The `ETag` and the 304 (line 9) come first, as before. The headers `X-Robots-Tag` and `Content-Disposition` are the same on 206. The zip (F11) ignores `Range`.

- [ ] Given a file of 1,000 bytes, when `Range: bytes=0-99` is requested, then 206, `Content-Range: bytes 0-99/1000`, 100 bytes of the file, and the count rose by 1; when `bytes=500-` is requested, then 206 with the last 500 bytes and the count unchanged.
- [ ] Given `bytes=-200`, then the last 200 bytes; given `bytes=900-5000`, then bytes 900 to 999; given `bytes=1000-` and `bytes=-0`, then 416 with `Content-Range: bytes */1000`, nothing counted.
- [ ] Given `bytes=0-9,20-29`, then 200 and the whole file; given `If-Range` with a wrong `ETag`, then 200 and the whole file.
- [ ] Given the `ETag` in `If-None-Match` and a `Range`, then 304, as F2's line 9.
- [ ] Given a draft, a `members` document and a `roles` document, then each refusal of F2 is the same with a `Range` header (404, 302, 404) and no part of the file is sent.
- [ ] Given the 128 MB file and `Range: bytes=100000000-`, then 206 with the right bytes under PHP's 64 MB memory limit.
- [ ] Given every 206 and 416, then no header or body holds a stored name.

**F13 End date (expiry).** Code: `Expiry` (the one rule: is this document expired today), `Admin\DocumentEditor`, `Admin\EditorBoxes`, `Front\Query`, `Front\Download`, `Status`, `Cli`. In the Document box, a field "Available until" (a date, empty by default: no end). It is stored as meta `_perfdocs_expires` (`YYYY-MM-DD`), absent when empty. The last day is included: a document is *expired* from the start of the next day in the site's time zone (`wp_date()`). An expired document stays published and keeps its versions, files and counts (Must never 4: nothing is deleted); it is only not available to visitors.

*Where it applies.* `Front\Query` leaves expired documents out, with one meta clause that accepts "no `_perfdocs_expires`" or "a date that is today or later", and the document counts of the folders (F7), the view (F10) and the zip (F11) use the same query. **F2 gets one line, between its lines 3 and 4:** *3b. the document is expired and the requester is not a manager: 404.* A manager still gets the file (and the counts do not change, as for any manager). A saved date that is not a real date is dropped with "That end date isn't a real date." A date in the past is allowed and saved with "This date has passed: visitors can't download this document." in the box.

*What the owner sees.* The document list gets the value in a column "Available until" ("No end", the date, or "Expired <date>"); the edit box shows the same. The screen's Documents counts add "<n> expired" when there are any (published and past the date). The status header's lines are unchanged. Diagnostics adds the number of expired documents. WP-CLI: `wp performant-docs expiry <id> --date=<YYYY-MM-DD>` sets it, `wp performant-docs expiry <id> --clear` removes it; `add` takes `--expires=<YYYY-MM-DD>`; `list` gets one more column, `expires`, at the end. An unreal `--date`, `--expires` or an `<id>` that is not a document exits 2.

*Page caches.* A page cache may keep a library page that still lists a document after its end date, until the cache expires. The link itself then answers 404, which no cache stores (F2). This is a known limit; the readme says so.

| State | Shown |
| --- | --- |
| Empty | the box shows "No end date"; the list column says "No end" |
| Date passed | "Expired <date>" in the list and the box, and the notice at save |
| Not a real date | cleared, with the message above |
| Not a manager | the field is not shown; a crafted save of `_perfdocs_expires` by a non-manager is ignored (the capability is checked as for every save) |

- [ ] Given a published public document with "Available until" yesterday, when a logged-out visitor requests its stable link, then 404 "This document is not available."; when an administrator does, then 200 and no count; the document is still `publish` and all its files are in the store.
- [ ] Given today's date as the end date, then the document is still available all day and is expired at the start of the next day in the site's time zone (the lab sets the document's date to yesterday and tomorrow, so no test depends on the clock).
- [ ] Given an expired document and a logged-out visitor, then it is not in the library page's HTML, not in the folder counts, not in the zip and not in the view; given a manager, the owner's screen still lists it with "Expired <date>".
- [ ] Given the end date is cleared, then the document is listed and served again, and the stable link never changed (Must never 5).
- [ ] Given `2026-02-30` or `tomorrow`, then the date is dropped with the message.
- [ ] Given a subscriber's crafted save of `_perfdocs_expires`, then nothing changes.
- [ ] Given `wp performant-docs expiry 123 --date=2027-01-31`, then it is set and exit 0; given `--date=2027-13-01` or an unknown id, exit 2 and nothing changed; given `--clear`, it is removed.
- [ ] Given a document with no `_perfdocs_expires` meta (every v0.1 document), then it is listed and served exactly as in v0.1 and no migration ran (§14).

**F14 Extra details (custom fields).** Code: `ExtraDetails` (clean, read and write the pairs), `Admin\DocumentEditor`, `Admin\EditorBoxes`, `Documents`, `Front\LibraryTable`, `Front\LibraryCards`, `Front\Detail`, `Importer`. Each document can hold up to 5 *details*: a name (40 characters) and a value (200 characters), both plain text with tags stripped; longer text is cut when saved, as a label is (F1). They are stored in one meta, `_perfdocs_extra`, as JSON; they hold no personal data (they are what the owner types about a document: "Part number", "AB-1234"). The Document box has 5 rows of two fields, headed "Extra details"; a row with an empty name or an empty value is dropped; two rows with the same name (any letter case) keep the first.

*Where they show.* A column `details` for the table (the five of F4 plus this one; the default `columns` stays the five of F5, so nothing changes for a v0.1 page), the card content `details` (F7) and the document's view (F10): each pair as "Name: value", escaped, one per line, the names in the order saved. They are part of the search text: `Documents` rewrites the excerpt after every save to the file name, a space, the label and then each detail's value, each after a space; a document with no details has the excerpt of F1, unchanged, so a v0.1 test is unaffected. The values are never used as a path, a header or a link.

| State | Shown |
| --- | --- |
| No details on any listed document of a table | the `details` column is left out of the table and the cards |
| A document with none, in a list that has the column | an empty cell (left out of its card) |
| More than 5 rows, or a crafted save with more | the first 5 are kept |

- [ ] Given a document with the details "Part number: AB-1234" and "Pressure: 10 bar" and `columns="details"`, then its row shows both pairs, one per line, and a document with none shows an empty cell.
- [ ] Given a search for "10 bar", then that document is listed; given a search for "Pressure", then it is not (names are not searched; only values are).
- [ ] Given a name `<b>x</b>` and a value `<script>`, then they are stored with tags stripped and printed escaped.
- [ ] Given a name of 60 characters and a value of 300, then they are cut to 40 and 200.
- [ ] Given 7 rows are posted, then 5 are kept; given two rows named "Part" and "part", then the first is kept.
- [ ] Given a document with no details, then its excerpt is exactly what F1 writes.
- [ ] Given a detail's value is a 32-hexadecimal string, then it is stored and shown (it is not a stored name; Must never 1's test searches the stored names of the store only).

**F15 Import: a CSV file and the Media Library.** Code: `Importer` (one row or one attachment to a document, through `Documents` and `Upload`), `Admin\MediaImport` (the part of our screen and its action), `Cli`. Both ways copy files; neither deletes, moves or changes the original, and neither asks anything of another host (Must never 8).

*CSV, from the command line.* `wp performant-docs import <csv> [--dry-run] [--publish]`. A person at the shell counts as the owner. The CSV is UTF-8 with a header row; at most 500 rows (more is refused whole, exit 2, so the work is bounded, Must never 7); a field may be quoted. Columns, in any order: `file` (required), `title`, `description`, `categories` and `types` (slugs separated by `|`), `access` (`public`, `members`, `roles`), `roles` (slugs separated by `|`), `expires` (`YYYY-MM-DD`), `label`, `date` (`YYYY-MM-DD`), `note`, `publish` (`1` or `0`), and up to 5 columns named `detail:<name>`. An unknown column is ignored with a warning. One row makes one document, with F1's checks 3 to 5 and 9 and the document cap, as `add` does. The `file` is a path *relative to the CSV's own folder*: an absolute path, a path with `..`, or one that, after `realpath()`, is not inside that folder, is refused for that row ("The file is outside the import folder."). A category, type or role slug that doesn't exist, an unreal date and an unknown `access` refuse that row (terms are never created, as for `add`). The title defaults to F3's rule. `--publish` publishes every row that has no `publish` value. Each row is done on its own: a refused row is printed with its line number and message and the others are still added. `--dry-run` runs every check, adds nothing and prints what would happen. Running the same CSV twice adds the documents twice (a known limit; the output says "<a> added" so the owner sees it).

*The Media Library, on our screen.* A section "Import from the Media Library" on our screen (F6), below "Add several at once". It lists the Media Library's attachments whose extension is in the allowed list (F1), newest first, 20 a page, with a search box (WordPress's own attachment search), each with a checkbox, its title, extension and size. "Copy to the library" (a POST to `admin-post.php`, action `perfdocs_import_media`, nonce `perfdocs_import_media`; capability and nonce as every action) takes up to 20 ticked attachments, the category and type checkboxes, "Who can download" (with roles, F9) and "Publish them now", as F3; one document per attachment, done in that request, with the title from the attachment's title, the description from its description (tags stripped, cut to 1,000), version 1 labelled "1" and today's date. Each file is read from `get_attached_file()`, and refused unless its real path is inside the uploads folder and not inside our store ("This file isn't in the uploads folder."); then F1's checks 3 to 5 and 9 and the cap apply. The screen says "<a> added, <r> refused." with each refused file and its message, as F3. It says, above the list: "Files are copied. The original stays in the Media Library, where anyone who knows its address can still open it. Delete it there once you've checked the copy." WP-CLI: `wp performant-docs import-media <attachment-id>... [--category=<slugs>] [--type=<slugs>] [--access=<public|members|roles>] [--role=<slugs>] [--publish]`, with the same checks and exit codes as `add` (an id that is not an attachment, or an unknown slug, exits 2).

| State | Shown |
| --- | --- |
| The Media Library has no attachment of an allowed type | "No files in the Media Library can be imported." and no form |
| A search matches nothing | "No files match." |
| More than 20 ticked (a crafted request) | nothing imported; "Choose up to 20 files at a time." |
| Nothing ticked | "Tick at least one file." |
| A subscriber, or a logged-out request, or no nonce | 403, nothing added (as F3) |
| CSV unreadable, or no `file` column, or over 500 rows | exit 2, nothing added |

- [ ] Given a CSV with three rows (a PDF with title, description, category "Pumps", type "Manual", access `members`; a `.docx` with `expires=2027-01-31`; a `notes.php`), when `wp performant-docs import list.csv` runs, then two documents are added as drafts with those values and one `current` version each, `notes.php` is refused with message 4 and its line number, and the exit code is 1.
- [ ] Given `--dry-run`, then nothing is added and the output lists what would be.
- [ ] Given a `file` of `../secret.pdf`, `/etc/passwd`, or a symlink that leaves the folder, then that row is refused with "The file is outside the import folder." and nothing is copied.
- [ ] Given a `categories` slug that doesn't exist, an unreal date, or `access=roles` with no `roles`, then that row is refused and the others are added.
- [ ] Given 501 rows, or a file with no `file` column, then exit 2 and nothing is added.
- [ ] Given a CSV with `detail:Part number` and `detail:Pressure`, then the document has both details (F14); given six `detail:` columns, then the sixth is ignored with a warning.
- [ ] Given three attachments (a PDF, a `.docx`, a `.svg`) ticked on our screen with "Pumps" and "Publish them now" ticked, then two documents are published in "Pumps", the `.svg` is refused with message 4, the attachments are unchanged and still in the Media Library, and the screen says "2 added, 1 refused."
- [ ] Given an attachment whose file is outside the uploads folder (the lab points one there), then it is refused with "This file isn't in the uploads folder."
- [ ] Given 21 ticked ids in a crafted request, then nothing is imported and the message is shown; given a subscriber, a logged-out request, or no nonce, then 403 and nothing is added.
- [ ] Given the 2,000-document cap, then a row or an attachment past it is refused with the cap message.
- [ ] Given every import, then no request to any host was made, the store holds only `<32 hex>.bin` files and the two guard files, and the leak test of Must never 1 passes over the screen and the command's output.

## 9. Design

- **Components** (22, one job each; CORE excluded): `DocumentType` (post type, taxonomies, meta registration and sanitising, capability mapping), `Versions` (the table: read, insert, change state, counts), `Store` (the folder: create it with its guard files, write, open, delete, list), `Upload` (check one uploaded or local file), `Documents` (add a version, make current, remove a file, delete a document's files; keeps the excerpt and date meta in step), `Admin\DocumentEditor` (the save, the publishing rules, the version actions, the list columns), `Admin\EditorBoxes` (the two meta boxes' HTML, the inline CSS and Copy script), `Admin\BulkAdd` (the form and its handler), `Front\Download` (the stable-link request), `Counter` (the counting rule and the count), `Front\Query` (the documents a visitor gets), `Front\Library` (the form, page links and states), `Front\LibraryTable` (the table and its link), `Front\Embed` (the block and the two shortcodes; enqueues assets), `assets/library.js` (fetch and swap the results), `ProtectionCheck` (the probe), `Jobs` (the `CleanupJob` definition on CORE C5), `Admin\Screen` (the one screen and its `admin-post.php` actions), `Status` (header, Site Health, diagnostics content), `Rest` (the two routes), `Cli`, `Lifecycle` (activation, migrations, per-site set-up, uninstall, privacy text). `assets/library.css` belongs to `Front\Library`.
- **Added in v0.2** (the v0.1 list above does not change; 22 components in v0.1, 30 with these). New components, one job each: `Access` (the one rule for who may have a document: public, logged in, chosen roles; F9), `Expiry` (whether a document has expired today; F13), `ExtraDetails` (clean, read and write a document's extra details; F14), `Front\LibraryCards` (the card grid and the folders; F7), `Front\Detail` (a document's own view and its preview; F10), `Front\ZipDownload` (the zip request and its writer; F11), `Importer` (one CSV row or one attachment into a document; F15) and `Admin\MediaImport` (the Media Library section of our screen and its action; F15). Changed components: `Front\Download` (the `Range` answers and F2's lines 3b and 6b), `Counter` (the range rule), `Front\Query` (access by role, expiry, the visitor's page size, folder counts), `Front\Library` and `Front\LibraryTable` (the layout switch, the zip checkboxes, the links to the view), `Front\Embed` (the new settings), `assets/library.js` and `assets/library.css`, `Admin\DocumentEditor` and `Admin\EditorBoxes` (access by role, the end date, the extra details), `Admin\BulkAdd` (the roles choice), `Admin\Screen` (the Media Library section), `Status` (the new diagnostics lines), `Rest` (the new parameters) and `Cli` (the new commands). CORE: no new part is used, and no third-party library is bundled.
- **Data added in v0.2.** Nothing new is created, so no migration runs and uninstall is unchanged: every item is post meta of a document, which uninstall already deletes with the document (and "Keep data" already keeps).

| Stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Access by role | meta `_perfdocs_access` = `roles`, and one meta row `_perfdocs_role` per chosen role slug | none | yes unless "Keep data" (with the document) |
| End date | meta `_perfdocs_expires`, `YYYY-MM-DD`, absent when there is none | absent | yes unless "Keep data" (with the document) |
| Extra details | meta `_perfdocs_extra`, JSON, 5 pairs at most | absent | yes unless "Keep data" (with the document) |

There are still no cookies, no user meta, no new option and no new table. The visitor's page size (F8), the layout, the view and the zip's selection live in the address only.
- **REST, v0.2.** `GET /documents` takes the new values `per` (a whole number; one of the select's values), `layout`, `grid_columns`, `card`, `detail`, `zip`, `per_page_choice` (the block's settings, like `columns`), and returns the same `html`, `total` and `pages`. A bad value gets the same 400 `perfdocs_bad_request` naming it: `per` outside 10 to 100, an unknown `layout` or card item, `grid_columns` that is not a whole number. `GET /status` adds `expired` (a count). There is no new route; the zip and the view are page requests.
- **Admin actions, v0.2.** One more, with the same rules (capability, own nonce, 403 for both failures, the `nopriv` twin giving the same 403): `perfdocs_import_media`, nonce `perfdocs_import_media`, F15. `perfdocs_bulk_add` takes the roles choice in its body, as it takes the access choice.
- **Hooks for developers, v0.2.** Filters: `perfdocs_zip_max_bytes( int $bytes )` (F11; moved to between 1 MB and 1,000 MB). `perfdocs_row_link` (F4) is also used by the cards. Actions: `perfdocs_downloaded` also fires once per counted version of a zip. `perfdocs_labels` covers every new front-end string.
- **Diagnostics, v0.2** (Copy diagnostics and Site Health): documents by access now include `roles`; the number of expired documents; the number of documents with an end date; the zip limit in force. No role slug, title or file name is included.
- **Component → flows map, v0.2.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Access.php`, `src/Expiry.php`, `src/ExtraDetails.php` | F9, F13, F14 (and every flow that lists or serves) | administrator, editor, subscriber, logged-out visitor |
| `src/Front/LibraryCards.php` | F7 | logged-out visitor, subscriber |
| `src/Front/Detail.php` | F10 | logged-out visitor, subscriber |
| `src/Front/ZipDownload.php` | F11 | logged-out visitor, subscriber, administrator |
| `src/Importer.php`, `src/Admin/MediaImport.php` | F15 | administrator, shell user, subscriber (refused) |
- **CORE:** C1, C3, C4, C5, C6, C8, C12, C13. C2 is not used: there are no settings. C7 is not used: the only request is the folder check's, to the site itself. Until the shared CORE package exists, the CORE parts this repo uses are built under `src/Core/` (namespace `Performant\DocumentLibrary\Core`), as CORE.md's Packaging section describes, so the folder can be swapped for the extracted package later. `Core\Events` (C6) is the first: `record`, `failure`, `recent`, `clear`; one option `perfdocs_events`, not autoloaded; 30 days and 1,000 entries; a context holds only integers and short plain strings (lowercase, no 32 hexadecimal characters in a row), anything else is stored as `dropped`. `Core\Diagnostics` (C8) is the second: `environment`, `events`, `text`, `render`; the plugin's own lines are in `DiagnosticFields` (reached through `Status::diagnostics()`), shown on the screen and in Site Health → Info. No third-party library is bundled.
- **Files.** The store is `<uploads>/performant-document-library/`, created on activation with two guard files: an `index.php` (empty apart from a comment) and an `.htaccess` that denies all requests (`Require all denied` inside `<IfModule mod_authz_core.c>`, and `Deny from all` inside `<IfModule !mod_authz_core.c>`). `Store` creates the folder again, and rewrites either guard file when it is missing, on every upload, every visit to our screen and every `CleanupJob` run. Every version's file is `<32 hexadecimal characters>.bin`; the only other files of ours are the two guard files and, for the length of one folder check, a probe (`probe-<32 hexadecimal characters>.txt`). No path is ever built from user input: the stored name comes from the row.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Documents | posts of type `perfdocs_doc` with the meta `_perfdocs_access` and `_perfdocs_date`; terms of `perfdocs_category` and `perfdocs_type` | none | yes unless "Keep data" |
| Versions and download counts | table `{prefix}perfdocs_versions`; 20 kept versions and 200 numbers per document, 2,000 documents | empty | yes unless "Keep data" |
| The files | the store | the two guard files | yes, the folder and everything in it, unless "Keep data" |
| Schema version | option `perfdocs_db_version` (autoload on; CORE C12) | set on activation | yes unless "Keep data" (a kept table needs it, so a later version's migrations know its schema) |
| Run state: `protection` (the state), `protection_checked` (a time), `missing` (version ids, 50 at most), `table_error` (the last database error on creating the table), `cleanup_held` (the reason code and time of the last held clean-up, F6) | option `perfdocs_state` (autoload off; one array) | `protection` is `unchecked`; the rest empty | yes |
| Keep data on uninstall | option `perfdocs_keep_data` (autoload off) | off | yes unless "Keep data" (kept, so a reinstalled plugin still keeps the files on its next uninstall) |
| A message for the next screen | transient `perfdocs_notice_<user id>`, 60 seconds | none | yes |
| Job state | CORE C5 | none | yes |
| Event log | CORE C6, 30 days, cap 1,000 | empty | yes unless "Keep data" |

Table `{prefix}perfdocs_versions`: `id` BIGINT UNSIGNED, auto-increment, primary key; `doc_id` BIGINT UNSIGNED; `number` SMALLINT UNSIGNED; `state` VARCHAR(12) (`current`, `superseded`, `removed`); `label` VARCHAR(40); `version_date` DATE; `note` VARCHAR(200); `file_name` VARCHAR(191); `stored_name` CHAR(36), empty once removed; `ext` VARCHAR(10); `mime` VARCHAR(100); `size` BIGINT UNSIGNED (bytes); `sha256` CHAR(64); `downloads` INT UNSIGNED, default 0; `created` DATETIME (UTC). Indexes: unique (`doc_id`, `number`), for a document's versions in order; (`doc_id`, `state`), for the current versions of the documents on a list page and for the totals per document; (`stored_name`), for the clean-up's "does a row name this file". The two whole-table sums (the header's total, the ten most downloaded) read at most 400,000 short rows and run only on our screen.

There are no cookies, no user meta and no table of visitors.

- **REST**, under `performant-docs/v1`; errors use CORE C4's shape. The screens are rendered by the server.

| Method and path | Who | Does | Refuses with |
| --- | --- | --- | --- |
| `GET /documents` | anyone | F4's results for the visitor: `{ "html": "<the results region's content>", "total": 132, "pages": 6 }`. Takes `s`, `cat`, `type`, `sort`, `page`, and the block's `categories`, `types`, `columns`, `per_page`, `open_in_browser` | 400 `perfdocs_bad_request` naming the value: `s` over 100 characters, `per_page` outside 10 to 100, an unknown `sort` or column, an id that is not a whole number |
| `GET /status` | managers (REST nonce) | the status header's colour and text, the counts, the total downloads, the folder protection state and date, the number of missing files | 401 or 403 |

The public route only reads, and returns only what the page itself would show that visitor. The block's own `categories` and `types` are a way to lay out a page, not a lock: access is decided per document.

- **Admin actions**, each a POST to `admin-post.php` that checks the capability and its own nonce, answers 403 ("You are not allowed to do this.") when either fails, and redirects back with a message. Each is registered for logged-out requests too (`admin_post_nopriv_<action>`), only to give that same 403:

| Action | Nonce | Does |
| --- | --- | --- |
| `perfdocs_bulk_add` | `perfdocs_bulk_add` | F3; the action and nonce are in the form's address, not its body, so an over-size submission still reaches the handler (F3) |
| `perfdocs_make_current` | `perfdocs_version_<version id>` | F1 |
| `perfdocs_remove_version` | `perfdocs_version_<version id>` | F1; removes only when `confirm=1` is sent, otherwise shows the confirmation |
| `perfdocs_check_protection` | `perfdocs_check_protection` | F6 |
| `perfdocs_keep_data` | `perfdocs_keep_data` | sets or clears the option |

Saving a document, with or without a file, is WordPress's own post save, with its nonce; the edit form is given `enctype="multipart/form-data"` through `post_edit_form_tag`.

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfdocs_capability`; `perfdocs_max_documents`; `perfdocs_max_versions`; `perfdocs_allowed_types( array $extension_to_type )`; `perfdocs_count_download( bool $count, int $document_id, int $version_id )`; `perfdocs_row_link( string $html, array $row )`; `perfdocs_labels( array $labels )` (every front-end string). Actions: `perfdocs_version_added( int $document_id, int $version_id )`; `perfdocs_downloaded( int $document_id, int $version_id )`, fired immediately after a counted download's UPDATE and before the body is sent, with nothing about the visitor.
- **Admin UI.** One submenu, Media → Document Library (STANDARDS N2); the post type and its taxonomies have no menu of their own. No dashboard widget, no admin-bar item, no notice outside our screen and the document screens. No email is ever sent.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/DocumentType.php`, `src/Admin/DocumentEditor.php`, `src/Admin/EditorBoxes.php` | F1 | administrator |
| `src/Versions.php`, `src/Store.php`, `src/Upload.php`, `src/Documents.php` | F1, F2, F3, F6 (WP-CLI, clean-up) | administrator, shell user |
| `src/Admin/BulkAdd.php` | F3 | administrator, subscriber (refused) |
| `src/Front/Download.php`, `src/Counter.php` | F2 | logged-out visitor, subscriber, administrator |
| `src/Front/Query.php`, `src/Front/Library.php`, `assets/library.js`, `assets/library.css` | F4 | logged-out visitor, subscriber |
| `src/Front/Embed.php` | F5 | logged-out visitor, administrator (editor preview) |
| `src/ProtectionCheck.php` | F6 | administrator |
| `src/Jobs.php` | F6 (clean-up) | administrator |
| `src/Admin/Screen.php`, `src/Status.php` | F6, F3 | administrator, subscriber (refused) |
| `src/Rest.php` | F4, F6 | logged-out visitor, subscriber, administrator |
| `src/Cli.php` | F6 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

## 10. Performance budget

"Queries of ours" are those the perf mu-plugin counts for calls made from our namespace, WordPress's own post, meta and term queries included when our call causes them.

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page without the library (active vs inactive) | +0 queries, and no script, style or markup of ours (PR gate); time judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| Any request without `perfdocs_doc` | the download handler adds 0 queries and reads no file | the same check |
| A page with the library, first render | 10 queries of ours or fewer, whatever the number of rows; `library.js` 3 KB or less and `library.css` 3 KB or less, gzipped; no request to another host | a test on that page with the small fixture's 8 rows on every PR, and with 25 and 100 rows of the large fixture nightly; the build's size check |
| `GET /documents`, 25 rows | 10 queries of ours or fewer; under 200 ms server time at 2,000 documents (nightly) | large product fixture |
| The stable-link request (the request where the product does its job) | 4 queries of ours or fewer (the post, its meta, the version row, the count); the file is streamed: a 128 MB file is served with PHP's memory limit at 64 MB (nightly) | a test on that request; the nightly large-file test |
| Saving a document with a new version | 8 queries of ours or fewer beyond WordPress's own save; no HTTP request | a test on the save request |
| "Add several at once" | every file of the submission is handled in that one request; no job or scheduled event is created | a test with 3 files: 3 documents exist when the request returns, and the scheduled events are unchanged |
| Our screen | 12 queries of ours or fewer; under 300 ms (nightly) | large product fixture |
| `CleanupJob` | 500 files or 20 seconds per batch | job runner test |
| Autoloaded options | `perfdocs_db_version` only, under 100 bytes | autoload test (STANDARDS §4.3) |

The small fixture is the 12 documents of §12; the large one is 2,000 published public documents with 3 versions each (6,000 rows, each file a few bytes).


**Budgets, v0.2.** The rows above hold unchanged for a page that uses none of the new settings. The new ones:

| Context | Budget | How measured |
| --- | --- | --- |
| A page with the library using the grid layout, the visitor's page size, access by role, expiry or extra details | still 10 queries of ours or fewer, whatever the number of rows; `library.js` and `library.css` each 4 KB or less gzipped (the v0.1 limit of 3 KB holds for a page that uses none of them, which loads the same files, so the 4 KB is the new ceiling of both); no request to another host | the small fixture and the v0.2 fixture on every PR; 25 and 100 rows nightly |
| A page with the folders layout | 12 queries of ours or fewer: the list's, and two for the folder counts (one read of at most 2,000 ids, one of their terms) | the same, and the large fixture nightly |
| A document's view (F10) | 8 queries of ours or fewer; no script | a test on that page |
| The zip request (F11), 10 documents | 14 queries of ours or fewer (the posts and their meta in one query each, the versions in one, one UPDATE per counted version); a 400 MB total is sent with PHP's memory limit at 64 MB and peak memory under 8 MB (nightly) | a test on that request; the nightly large-file test |
| A `Range` request (F12) | the same 4 queries of ours as the whole-file request; the file is read from the range's start only | a test on that request |
| Our screen with the Media Library section | 14 queries of ours or fewer (one `WP_Query` of 20 attachments and its meta); under 300 ms (nightly) | large product fixture, with 2,000 attachments |
| `wp performant-docs import`, 500 rows | one row at a time; memory does not grow with the number of rows | a CLI test with 500 rows |
| Any request without `perfdocs_doc` or `perfdocs_zip` | the download handler adds 0 queries and reads no file | the same check as v0.1 |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside the factory conflict set, plus LiteSpeed Cache with page caching on: a cached library page shows the logged-out list; the stable link is never cached (`Cache-Control: private, no-cache` and `DONOTCACHEPAGE`), so counts and access checks always run.
- A site whose REST API refuses logged-out requests: the library still works, through page requests (F4).
- Themes and builders: a block theme, a classic theme, Elementor (shortcode widget), and Oxygen (shortcode; checked by hand at release, QUALITY.md §7, not in CI).
- Web servers: Apache and LiteSpeed read the store's `.htaccess`. NGINX does not; there the files are protected by their random names and by never being shown, and the folder check says so with the rule to add (F6). The dev environment is Apache; NGINX is checked by hand at release.
- Multisite: supported, each site with its own documents, table and store (each site has its own uploads folder). The table and store for a new site are created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` runs the same per-site set-up as activation (the table, the store with its guard files, `perfdocs_db_version`, `perfdocs_state`, and scheduling `CleanupJob`) the first time our screen is opened or a WP-CLI command of ours runs there with no `perfdocs_db_version`. Until then that site has no documents, so there is nothing to serve.
- Editors: the block in the block editor; the shortcodes in the classic editor and builders.
- WooCommerce: nothing specific.

## 12. Tests that prove it

**The document-library lab.** The sandbox has no network, and the plugin needs none. A dev-only mu-plugin provides: answers to the folder check's request through `pre_http_request` (200 with the token, 403, a transport error); a switch that makes the REST API refuse logged-out requests; a switch that makes a chosen query on the versions table return a database error (through the `query` filter), for the failed-read tests of Must never 4; and, for the leak test of Must never 1, a list of every stored name created and a log of every response and WP-CLI output the suite produces. The product fixture `tests/fixtures/documents` creates 12 documents with small files of known SHA-256:

- 8 published, `public`: 3 in the category "Pumps", 2 in its child "Series A", 3 in "Valves"; 5 of type "Spec sheet" and 3 of type "Manual" (2 of the manuals in "Pumps", 1 in "Valves"). One of them is "Series A pump datasheet" with 3 versions, the current one `AB-1234-datasheet.pdf`. Between them the files are a PDF, a `.docx`, an `.xlsx`, a `.zip` and a `.png`, and one is named `Übersicht – Größen "v2".pdf`.
- 1 published, `members`, in "Valves", type "Spec sheet".
- 2 drafts and 1 trashed document, each with one version.

The large fixture is in §10.

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1, F3, F4 | PHPUnit `DocumentsTest`, `UploadTest`, `QueryTest`; Playwright `library.spec`, `bulk-add.spec` | every F1, F3 and F4 criterion; no licence code is in the build |
| P2, Must never 1 | Playwright `leak.spec` with the response log; PHPUnit `StoreTest` | the leak test of Must never 1 passes; a direct request for a stored file answers 403 in the lab; every stored name matches the random pattern |
| P2, Must never 2, F2 | PHPUnit `DownloadTest`; Playwright `download.spec` | every line of F2's table, as logged-out, subscriber and administrator |
| P3, Must never 4 and 5 | PHPUnit `DocumentsTest`, `CleanupTest`, `UninstallTest`; Playwright `versions.spec` | the stable link serves each new current version; earlier files stay until "Remove file" is confirmed; the current version's file can't be removed by any request; the link survives a title edit and a permalink change |
| Must never 4, failed reads | PHPUnit `CleanupTest`, `DocumentsTest`, `UninstallTest` | with the versions table dropped, a query erroring, or the table emptied while its documents remain, the clean-up deletes no file and shows the held line; a permanent delete whose row read errs deletes no file; an uninstall whose "Keep data" read errs deletes nothing; `Store` refuses to delete an empty name or one outside the two patterns |
| P4 | Playwright `permalinks.spec`; PHPUnit `StatusTest` | the link answers 200 under plain and pretty permalinks; a missing file shows in the status header |
| P5 | the org pain suite (`tests/e2e/org/`); `fresh-install.spec` | one submenu, no notices, no promotion; nothing asks for an account, a key or a card |
| Must never 3 | PHPUnit `CounterTest`; Playwright `privacy.spec` | after 5 downloads by 2 browsers, the only database change is `downloads` rising by 5 on one row; no cookie of ours is set; no table, option or meta holds an IP address or user agent |
| Must never 6 | PHPUnit `UploadTest`, `DownloadTest` | the refused types stay refused through the filter; `nosniff` on every 200; `inline` only for PDF and raster images |
| Must never 7 | large fixture, nightly | every budget of §10 at 2,000 documents; the caps hold; the 128 MB file is served under a 64 MB memory limit |
| Must never 8 | the org pain suite's outbound check; `fresh-install.spec` | no request on activation, on any screen, on any front-end page or in any job; exactly one, to the site itself, on "Check now" |
| F5 | Playwright `embed.spec` | every F5 criterion; two libraries on one page; the three editors |
| F6 | Playwright `screen.spec`, `permissions.spec`; PHPUnit `StatusTest`, `ProtectionCheckTest`, `CleanupTest`, `CliTest` | the status-header table; the three check results; 401 and 403 answers; exit codes |
| §14 | upgrade and uninstall suites (CORE C12, C14) | the leftover scan is empty after uninstall: no documents, terms, table, options, transients or folder; with "Keep data", documents, terms, table, files, `perfdocs_db_version` and `perfdocs_keep_data` remain; a file someone else put in the store is gone after an uninstall without "Keep data" |

Edge cases to test, each with its expected result: an upload whose name is `..\..\x/plan.pdf` (the row's `file_name` is `plan.pdf`); two uploads in the same second (two different stored names); a title containing `<script>` (printed escaped in the table and the link's label); a category renamed (the next page render shows the new name); a parent category chosen (its children's documents are listed); a document whose only version is current (no "Remove file" action is offered); "Make current" on a version whose file is missing (refused with its message); a site installed in a subdirectory (the stable link uses the home URL and works); the 2,001st document (refused with the cap message), also when 10 of the 2,000 are in the trash; a `per_page` of 5 on the shortcode with the large fixture (10 rows a page); the plugin deactivated (the block prints nothing, a shortcode prints its own text, and a stable link shows the site's front page, as WordPress does for any unknown value in the address; the readme says so); the job runner on Action Scheduler and on plain WP-Cron.


**Tests for v0.2.** The v0.1 lab and fixture above stay as they are, and the v0.1 tests use the v0.1 fixture alone. The v0.2 fixture `tests/fixtures/documents-v02` is made on top of it by its own helper and adds: 1 published document with access `roles` for the role `editor`, in "Valves"; 1 published public document whose end date is yesterday; 1 published public document whose end date is tomorrow, with the extra details "Part number: AB-1234" and "Pressure: 10 bar"; and 3 Media Library attachments (a PDF, a `.docx`, a `.svg`) plus 1 attachment whose file is outside the uploads folder. Three users: a subscriber, an editor and an administrator. The lab adds a way to set a document's end date relative to today (so no test depends on the clock) and to set `perfdocs_zip_max_bytes`. Two new fixtures in the large set: one 400 MB file for the zip test, and the 128 MB file of v0.1 for `Range`.

| Flow | Test (type, file) | Passes when |
| --- | --- | --- |
| F7 | PHPUnit `LibraryCardsTest`; Playwright `layouts.spec` | every F7 criterion, with and without JavaScript; axe-core clean |
| F8 | PHPUnit `QueryTest`; Playwright `library.spec` | every F8 criterion; no cookie, no storage, no database write |
| F9, Must never 2 | PHPUnit `AccessTest`, `DownloadTest`, `QueryTest`; Playwright `roles.spec` | every F9 criterion as logged-out, subscriber, editor and administrator; a table test for the rule (the five rows of F9's table, and F2's lines 6 and 6b) |
| F10 | PHPUnit `DetailTest`; Playwright `detail.spec` | every F10 criterion; the "not available" words are identical for every reason |
| F11, Must never 2 and 7 | PHPUnit `ZipDownloadTest`; Playwright `zip.spec`; nightly large-file | every F11 line and criterion; a refused document refuses the whole zip; the zip opens and every CRC-32 matches; the 400 MB zip under a 64 MB limit |
| F12 | PHPUnit `RangeTest`; Playwright `download.spec`; nightly large-file | every F12 row; the counts; 206 under a 64 MB limit |
| F13 | PHPUnit `ExpiryTest`, `QueryTest`, `CliTest`; Playwright `expiry.spec` | every F13 criterion; a v0.1 document with no end date behaves as before |
| F14 | PHPUnit `ExtraDetailsTest`, `QueryTest` | every F14 criterion; the excerpt of a document without details is F1's |
| F15 | PHPUnit `ImporterTest`, `CliTest`; Playwright `media-import.spec` | every F15 criterion; path escapes refused; no outside request |
| Must never 1 | `leak.spec` extended to every new answer | no stored name in any answer of F9 to F15, the zip's entry names included |
| Must never 3 | `privacy.spec` extended | after the new flows, the only database change is `downloads` rising; no cookie, no browser storage; no new table, option or user meta |
| Must never 7 | large fixture, nightly | every §10 v0.2 budget; the zip, folder counts and imports stay bounded |
| Must never 8 | the outbound check | no request in any v0.2 flow |
| §14 | upgrade and uninstall suites | upgrading from v0.1 runs no migration and keeps every document, listed and served as before; uninstall's leftover scan is empty with the new meta in place |

Edge cases to test, each with its expected result: a `members` v0.1 document is still `members` after the upgrade; a document set to "Chosen roles" and then the plugin downgraded to v0.1 is treated as `members`; the zip with the same document ticked twice (once); the zip's file name for a `file_name` of `Übersicht – Größen "v2".pdf` (UTF-8 flag, name kept); a `Range` header with a negative number or letters (ignored, whole file); a folder whose only documents are expired (not shown); `layout="folders"` with `categories` set to a child category (that child is the top level of the block); `dl_doc` and `dl_cat` together (the view wins); an end date on a document in the trash (kept, and the trash behaviour of F1 is unchanged); an import CSV with a byte-order mark, with Windows line endings, and with a quoted comma.

## 13. Privacy, security and outside connections

- **Requests to other hosts: none, ever.** No font, script, map, CDN or service; nothing is sent to us. The readme's "External services" section says there are none.
- **One request to the site itself:** the folder check, when a manager presses "Check now" (or runs `wp performant-docs protection`). It fetches a throw-away text file from the store to see whether the web server hands it over.
- **Personal data stored: none.** A download adds 1 to a number. No IP address, user agent, user id, referrer or email address is stored; no cookie is set; whether a visitor is logged in is read from WordPress's own login, and nothing is written. No exporter or eraser is needed. `Lifecycle` registers privacy-policy text (CORE C13): "This site's document library counts how many times each file is requested. It stores nothing about who requested it."
- **Security beyond STANDARDS §3:**
  - Files never leave by any route but F2, which checks the document's status and access on every request. Its refusals are the one 404 that never says why, except two that F2's table states: the redirect to the login page for a "Logged-in users only" document (so a logged-out requester can learn that such a document exists at an id, and nothing else about it), and 405 for a wrong method.
  - Uploads are accepted only from managers, checked by content as well as name, stored under random names with no executable extension in a folder with guard files, and never run. The download name is the cleaned file name (F1), sent only inside `Content-Disposition` and never used as a path.
  - `inline` is limited to PDFs and raster images and always sent with `nosniff`, so an uploaded file can't run as a page on the site's address.
  - The public REST route and the stable link are read-only apart from the count, and take only numbers, a search string of 100 characters at most and values from fixed lists.
  - Titles, descriptions, labels and file names are escaped wherever they are printed.
- **v0.2 and privacy.** The new flows add no personal data: access by role reads the visitor's WordPress roles and writes nothing; the visitor's page size, layout, view and zip selection are in the address only; the zip counts as downloads do (Must never 3); extra details are what the owner types about a document. No cookie, no browser storage, no outside request is added, and the privacy-policy text of CORE C13 is unchanged. The zip and the `Range` answers go through the same checks as F2. The import commands read files only from the CSV's own folder (resolved, and refused if outside it) or from the Media Library inside the uploads folder, and never run or interpret them (Must never 6). The one new thing a reader should know is in the readme: a Media Library original stays reachable at its own address after it is copied (F15).

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the versions table, creates the store with its guard files, sets `perfdocs_db_version`, registers the post type and taxonomies, schedules `CleanupJob`. Makes no request and shows no notice. A failure to create the table or the store shows on our screen (the status header's red lines), never as a fatal error.
- **Upgrade:** versioned, idempotent migrations keyed on `perfdocs_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** unschedules `CleanupJob`. Keeps every document, version and file. While the plugin is off, the block prints nothing, a shortcode prints its own text, and a stable link shows the site's front page (the readme says so); the files are still protected by their folder and names.
- **Uninstall:** first reads `perfdocs_keep_data`; when that read returns a database error, uninstall deletes nothing and stops (Must never 4). Otherwise it deletes the documents (posts and meta), the terms of both taxonomies, the versions table, the store folder and everything in it (other files someone put there included), every option and transient, and the scheduled job. With "Keep documents and files when the plugin is deleted" ticked, the documents, terms, table, files, event log, `perfdocs_db_version` and `perfdocs_keep_data` stay, and reinstalling brings the library back as it was. *The one exception to STANDARDS N8:* uninstall runs in one request and can't be resumed, because WordPress runs `uninstall.php` once and the plugin's code is gone afterwards, so there is no later run to resume in. It deletes files document by document and raises its time limit with `set_time_limit(0)` where the host allows; the readme names the folder, so an owner can remove anything a cut-short uninstall left.
- **Multisite:** as §11; uninstall walks the sites 100 at a time.
- **v0.2 upgrade:** no migration. Every v0.2 value is post meta that is absent on a v0.1 document, and absent means what v0.1 meant (no end date, no extra details, access as stored). `perfdocs_db_version` is not changed by v0.2. Uninstall and "Keep data" are unchanged (§9, Data added in v0.2).

## 15. Open questions

1. **The exact NGINX rule shown for the `open` state** was not tested: the dev environment is Apache. The intended form is a `location` block matching `/performant-document-library/` under the uploads folder with `deny all;`, covering multisite's per-site uploads folders. *Written with the folder-check issue (milestone 3); it is confirmed by hand on an NGINX host at release (QUALITY.md §7).* **Recorded (folder-check issue):** the rule shown is `location ~* ^<uploads URL path, regex-quoted>/(sites/[0-9]+/)?performant-document-library/ { deny all; }`, anchored to the uploads path so it never matches the plugin's own `assets/` address. Still to be confirmed by hand.
2. **Streaming under each test stack.** Whether closing output buffers and switching off `zlib.output_compression` is enough for `readfile()` to stream on the three matrix stacks, without a proxy or PHP buffering the whole file, is confirmed by the nightly 128 MB test. *The developer, in the first stable-link issue (milestone 1); if a stack buffers, the fix is recorded here.* **Recorded so far (stable-link issue):** `zlib.output_compression` is not switched off by the plugin, because the WordPress.org readiness rules forbid `ini_set()`; a host that compresses PHP output must exclude the stable link itself. The nightly test shows whether a stack needs that. `readfile()` is not used: PHP maps the whole file and writes it to the output layer in one call, so with an output buffer present memory grew with the file (an 8 MB file raised peak memory by about 15 MB in PHPUnit). The body is sent in 64 KB chunks after closing every output buffer; the same test then stays under 2 MB. The 128 MB file under a 64 MB limit on the three stacks is still the nightly test's to confirm. **Recorded (large-file test, #87):** on the dev stack `tests/e2e/large-file.spec.ts` passes: the whole 134,217,728 bytes arrive with the row's SHA-256 under `memory_limit` 64M, and the request's peak memory is 3,776,328 bytes (about 3.6 MB). The nightly matrix confirms the other two stacks.
3. **The zip's limits, 10 documents and 500 MB, are starting values.** Nothing in SPEC.md or the research says what visitors need; they are bounded by Must never 7, and `perfdocs_zip_max_bytes` moves the second. *The developer, in the zip issue (milestone 7): keep them unless the nightly large-file test shows a stack that can't hold them; record the result here.* **Recorded (zip request issue):** kept: 10 documents and 500 MB, with the limit clamped to 1 to 1,000 MB. The PHPUnit tests show the zip's size and bytes are exact; the 400 MB nightly test is a separate issue and still to confirm the stacks. **Recorded (v0.2 budgets, #174):** on the dev stack `tests/e2e/large-file.spec.ts` sends the zip of four 100 MB documents (419,430,400 bytes of files) under `memory_limit` 64M: the bytes received equal `Content-Length`, each entry's CRC-32 matches its file, and the request's peak memory is 3,843,432 bytes (about 3.7 MB, under the 8 MB budget) with 8 queries of ours. The limits stay as they are; the nightly matrix confirms the other two stacks.
4. **The folders layout counts.** The counts of F7 read at most 2,000 listed ids, which fits the document cap; whether two queries are enough on the large fixture inside the 12-query budget is confirmed by the nightly run. *The developer, in the folders issue (milestone 6).* **Recorded (v0.2 budgets, #174):** at 2,000 documents (`tests/e2e/budgets-large.spec.ts`, median of 3) the folders layout's top level takes 6 queries of ours, within 12. Inside one category it took 13, one over the budget (#205). The category clause read its term by id from the database; it now uses the cached term's taxonomy id, and the same measure gives 12, within the budget (the mark is removed; the PR's sandbox run of the spec measured 12 at 2,000 documents). The other v0.2 pages at 2,000 documents: grid at 25 and 100 rows 9, the visitor's page size at 25 and 100 rows 9, `GET /documents?layout=grid&per_page=25` 7, and our screen with 2,000 attachments 12 queries of ours in 84 ms.
5. **A raster image's preview in the document's view (F10)** is requested through F2, so it is counted as a download; whether to leave it uncounted is the owner's question once the first users say what the counts are for. Until then it is counted, and the readme says so.

## 16. Sources

- Document Library Lite: https://wordpress.org/plugins/document-library-lite (version 1.3.3, installs, ratings by star, requirements WordPress 6.1 and PHP 7.4, free features, the paid version's features and plan names; read 2026-12-19 from a page copy dated 2026-12-18). No price is shown on the page.
- Document Library Pro plans: https://barn2.com/kb/document-library-pro-plans/ (Advanced adds access by user, role or password, document versions, expiry and lead capture; no prices shown; read 2026-12-19).
- Download Manager: https://wordpress.org/plugins/download-manager/ (version 3.3.82, installs, ratings by star, requires WordPress 5.3, free features, paid add-ons; read 2026-12-19). Last-updated 2026-11-26 from the factory research (API, 2026-12-06). No price is shown on the page.
- Download Monitor: https://wordpress.org/plugins/download-monitor/ (version 5.3.10, installs, ratings by star, requirements WordPress 6.4 and PHP 7.4, the one block, the paid extensions; read 2026-12-19). No price is shown on the page.
- WP Document Revisions: https://wordpress.org/plugins/wp-document-revisions/ (version 5.8.6, installs, ratings by star, features, file storage and its FAQ on direct access; read 2026-12-19 from a page copy dated 2026-12-16).
- PDF Embedder: https://wordpress.org/plugins/pdf-embedder/ (version 5.0.2, 300,000+ installs, 4.7/5 from 535 ratings; a viewer for one PDF, with no library, categories or versions; read 2026-12-19 from a page copy dated 2026-12-18). DearFlip and EmbedPress were not re-read; their figures are in the factory research (2026-12-06).
- Enable Media Replace: https://wordpress.org/plugins/enable-media-replace (version 5.0.1, 600,000+ installs, its two replace modes; read 2026-12-19).
- Reviews and threads, each read 2026-12-19: https://wordpress.org/support/topic/expected-a-category-list/ ; https://wordpress.org/support/topic/free-version-useless-39/ ; https://wordpress.org/support/topic/private-files-openly-downloadable/ ; https://wordpress.org/support/topic/all-downloads-suddenly-not-working-says-oops-that-page-cant-be-found/ ; https://wordpress.org/support/topic/completely-broke-our-website
- Low-star review themes (257 reviews; billing or licensing 48%, crash or performance 47%, support 33%): factory `research/performant-document-library.md` (2026-12-06).
- NGINX and `.htaccess`: https://developer.woocommerce.com/docs/code-snippets/using_nginx_server_to_protect_your_uploads_directory/ (NGINX never reads `.htaccess`; an `internal` or deny rule is needed) and https://woocommerce.com/document/digital-downloadable-product-handling/ (serving files through PHP; `.htaccess` protection is not guaranteed on every server); read 2026-12-19.
- Apache's `Require all denied` (allowed in `.htaccess`; available since 2.3): https://httpd.apache.org/docs/2.4/mod/mod_authz_core.html (read 2026-12-19).
- `wp_check_filetype_and_ext()` (checks a file's real type with `fileinfo`, returns false for the extension and type on a mismatch, falls back to the name when it can't tell): https://developer.wordpress.org/reference/functions/wp_check_filetype_and_ext/ (read 2026-12-19).
- `Content-Disposition` (`attachment`, `inline`, `filename` and `filename*`): RFC 6266, https://rfc-editor.org/rfc/rfc6266 (read 2026-12-19).
