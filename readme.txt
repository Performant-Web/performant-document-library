=== Performant Document Library ===
Tags: document library, downloads, file manager, document management, version control
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A document library for spec sheets and manuals: searchable, with versions, and one link per document that always serves the latest file.

== Description ==

Performant Document Library is in development and not yet released.

It is a library for spec sheets, manuals and datasheets. Each document has one link that always serves its current version, earlier versions are kept, and a document can be limited to "Logged-in users only". Nothing about a visitor is stored.

= Putting it on a page =

Add the "Document Library" block, or write `[performant_document_library]`. Settings (block panel "Library", or shortcode attributes): `categories` and `types` (ids or slugs, separated by commas; empty: all), `columns` (`category,type,version,date,file`, in the order you write them), `per_page` (10 to 100, default 25), `orderby` (`title` or `date`), `search` and `filters` (`true` or `false`), `open_in_browser` (`true` or `false`), `per_page_choice` (`true` or `false`: visitors choose how many documents a page shows; the choice is kept in the address only), `layout` (`table`, `grid` or `folders`), `grid_columns` (1 to 6, default 3) and `card` (what a grid card shows, in order: `description,category,type,version,date,file,details`; default `description,file`) and `zip` (`true` or `false`: a checkbox on each document and a "Download selected (.zip)" button, up to 10 at a time; the ticks are for the page shown and are not kept across pages).

`[performant_document id="123"]` prints a link to one document, "Title (PDF, 1.2 MB)", or the words you give in `text="…"`. It prints nothing when the document isn't listed for the visitor.

If you deactivate the plugin, the block prints nothing, a shortcode prints its own text, and a stable link shows the front page.

== Installation ==

1. Install and activate the plugin.
2. Open Media → Document Library and press "Add document" (or "Add several at once").
3. Put the "Document Library" block, or `[performant_document_library]`, on a page.

== Frequently Asked Questions ==

= How do I get help? =

Open Media → Document Library, press Copy under Copy diagnostics, and paste the block into your support request. It holds versions and counts, never your documents' titles or files. The same lines are in Tools → Site Health → Info.

= What does deleting the plugin remove? =

Every document, version and file, its categories and document types, and its settings, unless "Keep documents and files when the plugin is deleted" is ticked on Media → Document Library. The files are in `wp-content/uploads/performant-document-library/` (on multisite, in each site's own uploads folder), so anything a cut-short uninstall left there can be removed by hand.

= Can I manage documents from the command line? =

Yes, with WP-CLI. Whoever runs it is treated as the site's owner.

* `wp performant-docs list [--status=<publish|draft>] [--access=<public|members>] [--format=<table|json|csv>]` lists every document that is not in the trash (2,000 at most by default), with its current version, file, size and downloads.
* `wp performant-docs add <file>... [--title=<title>] [--category=<slugs>] [--type=<slugs>] [--access=<public|members>] [--publish] [--expires=<YYYY-MM-DD>]` adds one document per file, as drafts unless `--publish`. `--title` works with one file only; categories and types must already exist.
* `wp performant-docs add-version <id> <file> [--label=<label>] [--date=<YYYY-MM-DD>] [--note=<note>]` adds a new current version to a document.
* `wp performant-docs verify [--format=<table|json|csv>]` checks that every kept file is in the store and matches its SHA-256, prints each that fails (`missing` or `changed`) and exits 1 if any does. It also refreshes the list of missing files shown on the Document Library screen.
* `wp performant-docs expiry <id> (--date=<YYYY-MM-DD> | --clear)` sets or removes a document's end date ("Available until").
* `wp performant-docs import <csv> [--dry-run] [--publish]` adds one document per row of a CSV file (500 rows at most). Files are read only from the CSV's own folder. A refused row is printed with its line number; the others are still added. `--dry-run` adds nothing.
* `wp performant-docs import-media <attachment-id>... [--category=<slugs>] [--type=<slugs>] [--access=<public|members|roles>] [--role=<slugs>] [--publish]` copies Media Library files into documents. The attachments are never changed.
* `wp performant-docs protection` runs the folder check and prints `blocked`, `open` or `unknown`.

Each command ends with 0 when everything worked, 1 when something was refused (the rest is still done) and 2 when nothing was done because the command was wrong.

= Is a file still open at its old address after I import it from the Media Library? =

Yes. Importing copies the file. The original stays in the Media Library, where anyone who knows its address can still open it. Delete it there once you've checked the copy.

= Can someone download a file by guessing its address? =

No. Files are stored under random names outside the Media Library, and they are only served through each document's own link, which checks the document's status and "Who can download" on every request. The store's folder also holds a rule that tells Apache and LiteSpeed to refuse direct requests. NGINX does not read that rule; there, press Check now under Folder protection on Media → Document Library to see the rule to add.

= Does replacing a file break my links? =

No. The link `/?perfdocs_doc=<id>` stays the same and serves the current version, with every permalink setting. Earlier versions are kept, and you can make one current again from the document's edit screen.

= A page still lists a document after its end date =

A page cache may keep the page until it expires. The document's own link already answers "not available" after the end date, and no cache stores that answer.

= Are image previews counted as downloads? =

Yes. A document's own view shows an image by requesting the file through its stable link, and that request is counted like any other.

= What does it store about visitors? =

Nothing but a count per version. A download adds 1 to a number. No IP address, user agent, user id, referrer or email address is stored; no cookie is set; whether a visitor is logged in is read from WordPress's own login, and nothing is written.

= Why was my file refused? =

The message is shown with the file. Its fix:

* "The file is larger than this site allows (<limit>)." Ask your host to raise `upload_max_filesize` and `post_max_size`.
* "The upload didn't finish. Try again." Try again.
* "The file is empty." Choose a file that has content.
* "This file type isn't allowed: .<extension>" Upload a file of an allowed type, such as PDF.
* "The file's content doesn't match its name (.<extension>)." Check that the file is what its name says, or rename it to match.
* "This document keeps 20 files at most. Remove an older version's file first." Press "Remove file" on a superseded version.
* "This document has had 200 versions. Create a new document." Create a new document.
* "This file is identical to the current version." Upload a different file.
* "The version could not be saved (<reason>)." Try again. The reason is store_not_writable, move_failed or insert_failed; if it keeps happening, ask your host to check the documents folder and the database.

== External services ==

This plugin connects to no outside service and sends nothing to us or anyone else. The one request it makes is to your own site, when you press Check now under Folder protection on Media → Document Library (or run `wp performant-docs protection`), to see whether your web server hands over a file from the documents folder.

== Changelog ==

= 0.1.0 =
* New: `wp performant-docs import` adds documents from a CSV file.
* New: Import from the Media Library on Media → Document Library, and `wp performant-docs import-media`; files are copied and the originals stay.
* In development.
* New: a document's own view with a preview (`detail="true"`): the title links to a view with the description, details, download link and, for an image, the image itself; "Back to the list" returns to the list. A document that is not available says so and asks search engines not to index the address.
* New: `zip="true"` adds a checkbox to each document and a "Download selected (.zip)" button; the button waits for a tick, and 10 is the most.
* New: the access rule for documents limited to chosen roles (`_perfdocs_access` = `roles`, one `_perfdocs_role` row per role): only a logged-in user with one of those roles on this site, or a manager, gets the file, sees it in the library or in `[performant_document]`; anyone else logged in gets a 404. Choose them in the editor (a third "Who can download" choice, "Chosen roles"), in "Add several at once", and with WP-CLI `add --access=roles --role=<slugs>`.
* New: several documents can be downloaded as one zip: `?perfdocs_zip=12,34` (up to 10 documents, 500 MB; filter `perfdocs_zip_max_bytes`). One refused document refuses the whole zip, and each file counts as a download.
* New: the grid layout: `layout="grid"` shows one card a document, 1 to 6 columns, with the content you choose (`card`).
* New: the folders layout: `layout="folders"` shows categories as folders with their document counts and a path back up; search shows a flat result.
* New: downloads can be resumed: a file link answers one byte range (`Range`, `If-Range`) with a 206 or 416; a resumed download is not counted twice.
* New: visitors can choose how many documents a page shows (`per_page_choice`); the choice is kept in the address only.
* New: `wp performant-docs` has the five commands in SPEC F6 (list, add, add-version, verify, protection) and no others; the internal run methods no longer show in `wp help`.
* New: readme sections for installation, common questions and external services.
* New: the Document Library block and the shortcodes `[performant_document_library]` and `[performant_document]`; styles load only on a page that shows the library.
* New: the library filters, searches and pages without reloading the page (public route `GET performant-docs/v1/documents`); it falls back to a normal page request if the route is refused.
* New: Media → Document Library screen with a status header.
* Fix: "Add several at once" no longer prints a "Categories" or "Document types" heading with nothing under it when none exist.
* New: `GET performant-docs/v1/status` for managers (401 when logged out, 403 without the capability): the status header, the document counts, the downloads, the folder check and the missing files.
* New: the All documents list shows categories, document types, who can download, current version, file and total downloads.
* New: the status header warns about a held clean-up, missing files and the document limit; the screen shows document counts and the ten most downloaded documents.
* New: a daily clean-up removes files in the documents folder that are over a day old and that no document version uses. It stops, and the status header says so, whenever the versions table cannot be read or trusted.
* New: the stable link: `?perfdocs_doc=<id>` serves a document's current version safely, counts downloads (not managers, bots or HEAD requests) and keeps earlier versions private.
* New: the document edit screen: add a file and versions, make a version current, remove a superseded file.
* New: the foot of Media → Document Library has "Keep documents and files when the plugin is deleted" (off): when it is off, deleting the plugin deletes every document and uploaded file.
* New: Add several at once, on Media → Document Library: choose many files and get one document per file, in the categories, types and access you pick, as drafts or published.
* New: WP-CLI commands `wp performant-docs list`, `add` and `add-version`.
* New: deleting the plugin deletes the library on each site (documents, versions, files and the whole documents folder, categories, document types, settings and the scheduled job), unless that site keeps its data; if the setting can't be read, nothing is deleted.
* New: Folder protection on Media → Document Library: "Check now" tests, once and from the site to itself, whether the web server would hand over a file of the documents folder, and shows the rule to add when it would.
* New: Copy diagnostics on Media → Document Library and in Site Health → Info: versions, counts, the folder's state and the last events, with no titles or file names.
* Fix: a backslash in a document's description is kept as typed (it was lost on save).
* Fix: the library's Clear link keeps the page's own address (on plain permalinks it went to the front page), and removing a label with the `perfdocs_labels` filter no longer causes a PHP notice.
* Fix: a crafted upload form whose fields are arrays is refused as "didn't finish", without a PHP warning.
* Fix: on a phone, a library card no longer shows a column name such as "Categories" or "Type" with nothing under it.
