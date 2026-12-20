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

== Changelog ==

= 0.1.0 =
* In development.
* New: Media → Document Library screen with a status header.
* New: the stable link: `?perfdocs_doc=<id>` serves a document's current version safely, counts downloads (not managers, bots or HEAD requests) and keeps earlier versions private.
* New: the document edit screen: add a file and versions, make a version current, remove a superseded file.
* Fix: a backslash in a document's description is kept as typed (it was lost on save).
* Fix: a crafted upload form whose fields are arrays is refused as "didn't finish", without a PHP warning.
