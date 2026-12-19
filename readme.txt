=== WP Notes ===
Contributors: andrusi4ka
Tags: notes, admin, dashboard, documentation, team
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 5.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Internal notes inside the WordPress admin: a note per admin screen or one global note, with a rich text editor, images and per-note edit rights.

== Description ==

WP Notes adds a "WP Notes" menu and admin bar entries for writing notes that stay inside the admin area: instructions for editors, process reminders, technical comments.

* A note for the current admin screen, or a global note shown on every admin screen.
* Notes show as collapsible cards at the top of the screen; the collapsed height can be set per note.
* Rich text editor: headings, lists, quotes, code blocks with highlighting and a copy button, links, colours, images (upload or paste, resizable).
* Ten colour themes per note.
* Edit rights per note: only the author, or anyone with access (administrators can always edit).
* "All Notes" page, export of all notes to one HTML file, download of a note as Markdown.
* Interface in English or Norwegian, following the site / user language.

Uses users with the `edit_pages` capability (editors and administrators).

Reports to Relevant: once a day, and when one of Relevant's plugins is installed, updated, switched on or off or deleted, the site tells Relevant AS its address, its WordPress and PHP versions, the plugin's version and the newer one WordPress offers, how many users of each role have access, and the role (never the name) of the user behind the change; also what the plugin says of itself: its description, author, requirements, latest changes and the pictures of its README. This is how Relevant knows where a fix is needed. Relevant can ask the site to report or to update the plugin. Nothing runs on the site's own pages.

Bundles [Quill](https://quilljs.com/) 1.3.7 (BSD-3-Clause), [highlight.js](https://highlightjs.org/) 11.11.1 (BSD-3-Clause), quill-image-resize-module 3.0.0 (MIT) and [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) 5 (MIT).

== Installation ==

1. Download `wp-notes.zip` from the latest release on https://github.com/Andrusi4ka/WP-Notes/releases.
2. In WordPress go to Plugins > Add New > Upload Plugin and upload the zip, then activate it.
3. Use "WP Notes" in the admin bar to add a note to the current screen or a global note.

Later versions are offered under Plugins like any other update.

== Frequently Asked Questions ==

= Where is the data kept? =

Notes are in the `{prefix}wp_notes` database table. Images uploaded into notes are in the plugin's own `storage/uploads` folder; they are kept when the plugin is updated. Deleting the plugin removes both.

= Where do updates come from? =

From this plugin's GitHub releases. The plugin header's "Update URI" stops WordPress from offering a wordpress.org plugin of the same folder name.

== Changelog ==

= 5.3.0 =
* Reports to Relevant: the site tells Relevant AS which version of WP Notes it has and when it is installed, updated, switched on or off or deleted, so Relevant knows where an update is needed, and can update it from afar. No names and no notes are sent; what is sent is listed in the plugin's description. Notes work as before.
* Updates: the site reads one small file of the latest release instead of asking GitHub's API, which allows few requests from one server. No more "Could not determine if updates are available" (HTTP status code: 403) where many sites or plugins share a server. This update itself may still meet it once: try again an hour later.
* The plugin's author is now Relevant AS (https://relevant.no/).

= 5.2.0 =
* Updates from GitHub releases, shown under Plugins like any other update.
* Uploaded images are kept when the plugin is updated (or a newer zip is uploaded over it).
* Note images are relinked when the plugin has moved to another folder.
* The database table is checked once after install or update instead of on every request.
* Image uploads accept JPEG, PNG, GIF and WebP only.
* Code cleanup.

= 5.1.0 =
* Last version before GitHub releases.
