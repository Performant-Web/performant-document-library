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

= Putting it on a page =

Add the "Document Library" block, or write `[performant_document_library]`. Settings (block panel "Library", or shortcode attributes): `categories` and `types` (ids or slugs, separated by commas; empty: all), `columns` (`category,type,version,date,file`, in the order you write them), `per_page` (10 to 100, default 25), `orderby` (`title` or `date`), `search` and `filters` (`true` or `false`), `open_in_browser` (`true` or `false`).

`[performant_document id="123"]` prints a link to one document, "Title (PDF, 1.2 MB)", or the words you give in `text="…"`. It prints nothing when the document isn't listed for the visitor.

If you deactivate the plugin, the block prints nothing, a shortcode prints its own text, and a stable link shows the front page.

== Frequently Asked Questions ==

= How do I get help? =

Open Media → Document Library, press Copy under Copy diagnostics, and paste the block into your support request. It holds versions and counts, never your documents' titles or files. The same lines are in Tools → Site Health → Info.

= What does deleting the plugin remove? =

Every document, version and file, its categories and document types, and its settings, unless "Keep documents and files when the plugin is deleted" is ticked on Media → Document Library. The files are in `wp-content/uploads/performant-document-library/` (on multisite, in each site's own uploads folder), so anything a cut-short uninstall left there can be removed by hand.

= Can I manage documents from the command line? =

Yes, with WP-CLI. Whoever runs it is treated as the site's owner.

* `wp performant-docs list [--status=<publish|draft>] [--access=<public|members>] [--format=<table|json|csv>]` lists every document that is not in the trash (2,000 at most by default), with its current version, file, size and downloads.
* `wp performant-docs add <file>... [--title=<title>] [--category=<slugs>] [--type=<slugs>] [--access=<public|members>] [--publish]` adds one document per file, as drafts unless `--publish`. `--title` works with one file only; categories and types must already exist.
* `wp performant-docs add-version <id> <file> [--label=<label>] [--date=<YYYY-MM-DD>] [--note=<note>]` adds a new current version to a document.
* `wp performant-docs verify [--format=<table|json|csv>]` checks that every kept file is in the store and matches its SHA-256, prints each that fails (`missing` or `changed`) and exits 1 if any does. It also refreshes the list of missing files shown on the Document Library screen.
* `wp performant-docs protection` runs the folder check and prints `blocked`, `open` or `unknown`.

Each command ends with 0 when everything worked, 1 when something was refused (the rest is still done) and 2 when nothing was done because the command was wrong.

== Changelog ==

= 0.1.0 =
* In development.
* New: the Document Library block and the shortcodes `[performant_document_library]` and `[performant_document]`; styles load only on a page that shows the library.
* New: the library filters, searches and pages without reloading the page (public route `GET performant-docs/v1/documents`); it falls back to a normal page request if the route is refused.
* New: Media → Document Library screen with a status header.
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
