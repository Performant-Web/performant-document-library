=== Performant Document Library ===
Contributors: performantweb
Tags: document library, downloads, file manager, document management, version control
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A document library for spec sheets and manuals: searchable, with versions, and one link per document that always serves the latest file.

== Description ==

It is a library for spec sheets, manuals and datasheets. Each document has one link that always serves its current version, earlier versions are kept, and a document can be limited to "Logged-in users only" or to chosen roles. A document can also have an end date ("Available until") after which it is not available, and up to five extra details (a part number, a pressure, and so on). Nothing about a visitor is stored.

= Putting it on a page =

Add the "Document Library" block, or write `[performant_document_library]`. Settings (block panel "Library", or shortcode attributes): `categories` and `types` (ids or slugs, separated by commas; empty: all), `columns` (`category,type,version,date,file`, in the order you write them), `per_page` (10 to 100, default 25), `orderby` (`title` or `date`), `search` and `filters` (`true` or `false`), `open_in_browser` (`true` or `false`), `per_page_choice` (`true` or `false`: visitors choose how many documents a page shows; the choice is kept in the address only), `detail` (`true` or `false`: the title links to the document's own view, with its description, details, download link and, for an image, the image), `layout` (`table`, `grid` or `folders`), `grid_columns` (1 to 6, default 3) and `card` (what a grid card shows, in order: `description,category,type,version,date,file,details`; default `description,file`) and `zip` (`true` or `false`: a checkbox on each document and a "Download selected (.zip)" button, up to 10 at a time; the ticks are for the page shown and are not kept across pages).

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

* `wp performant-docs list [--status=<publish|draft>] [--access=<public|members|roles>] [--format=<table|json|csv>]` lists every document that is not in the trash (2,000 at most by default), with its current version, file, size and downloads.
* `wp performant-docs add <file>... [--title=<title>] [--category=<slugs>] [--type=<slugs>] [--access=<public|members|roles>] [--role=<slugs>] [--publish] [--expires=<YYYY-MM-DD>]` adds one document per file, as drafts unless `--publish`. `--title` works with one file only; categories and types must already exist; `--role` is required with `--access=roles`.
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
* First release.
* Documents with a title, description, categories, document types and who can download: Everyone, "Logged-in users only", or chosen roles. Up to 2,000 documents.
* Versions: add a new file to a document, keep every earlier file, make an earlier version current again, or remove an earlier version's file. Up to 20 files and 200 versions per document.
* One stable link per document that always serves its current version, with downloads counted per version. Downloads can be resumed.
* An end date ("Available until") for a document; after it the document is not available.
* Up to five extra details per document (name and value).
* The Document Library block and the shortcodes `[performant_document_library]` and `[performant_document]`.
* The library on a page as a table, as a grid of cards (1 to 6 columns, with the content you choose) or as folders built from the categories; visitors can search, filter by category and type, sort, and go from page to page without the page reloading. Visitors can choose how many documents a page shows.
* A document's own view, with a preview of images, from the title (`detail="true"`).
* Download several documents as one zip file, up to 10 at a time.
* Media → Document Library: add one file or several at once, see the status of the library and its most downloaded documents, and edit each document with its versions.
* Import documents from a CSV file, or from the Media Library (the files are copied and the originals stay).
* WP-CLI commands: `list`, `add`, `add-version`, `verify`, `expiry`, `import`, `import-media` and `protection`.
* A daily clean-up removes files in the documents folder that are more than a day old and that no document version uses. It stops, and the status says so, whenever the versions list cannot be read or trusted.
* Folder check: "Check now" tells you whether your web server refuses direct requests to the documents folder, and shows the rule to add if it does not.
* Copy diagnostics on Media → Document Library, and the same lines in Tools → Site Health → Info, with no titles or file names.
* Deleting the plugin removes its documents, files and settings, unless "Keep documents and files when the plugin is deleted" is ticked.
* Works on multisite: each site has its own library.
