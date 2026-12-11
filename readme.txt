LABO installation notes
=======================

Database configuration
----------------------

The application connects to MySQL from core/connect_db.php. The connection
does not contain database credentials in the PHP source. It reads these
environment variables:

	DB_HOST    MySQL server hostname
	DB_NAME    Database name
	DB_USER    Database username
	DB_PASS    Database password

Configure these variables in the hosting control panel or in the server
configuration. For Apache, the virtual host configuration can contain:

	SetEnv DB_HOST "your-database-host"
	SetEnv DB_NAME "your-database-name"
	SetEnv DB_USER "your-database-user"
	SetEnv DB_PASS "your-database-password"

For PHP-FPM, use the pool configuration instead:

	env[DB_HOST] = your-database-host
	env[DB_NAME] = your-database-name
	env[DB_USER] = your-database-user
	env[DB_PASS] = your-database-password

Restart or reload the relevant web service after changing its configuration.
The exact location and interface depend on the hosting provider.

Encrypted columns (names ending with _enc) need one more variable, set the
same way: LABO_ENC_KEY (php maintenance/enc_key.php, section "Encryption").

Localhost setup (Ubuntu 24.04, Apache, MariaDB 10.11)
-------------------------------------------------------

This is the local setup prepared for development. Apache uses mod_php on this
machine, so do not create or configure a PHP-FPM directory for this setup.

1. Generate a strong password in a terminal:

	openssl rand -hex 32

Keep the generated value available for the database and Apache steps below.
Do not paste it into this README or commit it to the project.

2. Open a MariaDB administrator session:

	sudo mariadb

Create the database and dedicated application account, replacing
PASTE_GENERATED_PASSWORD with the password generated above:

	CREATE DATABASE IF NOT EXISTS `LABO`
	  CHARACTER SET utf8mb4
	  COLLATE utf8mb4_unicode_ci;

	CREATE USER 'labo_app'@'localhost'
	  IDENTIFIED BY 'PASTE_GENERATED_PASSWORD';

	GRANT ALL PRIVILEGES ON `LABO`.* TO 'labo_app'@'localhost';

These commands are for the initial setup. If the user already exists, change
its password with ALTER USER instead of running CREATE USER again. No FLUSH
PRIVILEGES is required after CREATE USER or GRANT.

The utf8mb4_unicode_ci collation is used because MariaDB 10.11 does not
provide MySQL's utf8mb4_0900_ai_ci collation.

Folder layout
-------------

LABO has exactly three entry points, all in the project root:

	index.php       html pages: the LABO application (modules/labo_page.php)
	                for logged-in users, otherwise the login page
	                (account/account_page.php)
	labo_swap.php   ajax requests (POST, action in to_do): the account
	                actions listed in LABO_ACCOUNT_ACTIONS and set_lang are
	                public, every other action requires a logged-in user
	                (account/account_actions.php, inc/set_lang.php,
	                modules/labo_actions.php)
	file_swap.php   files, logged-in users only (modules/file_download.php)

The root .htaccess refuses every other PHP file, so all other PHP files are
included by an entry point and are never called from the web. Rules:
- a new ajax action goes into labo_swap.php: in the public list only if it
  must work without login, otherwise in modules/labo_actions.php;
- never name a file index.php, labo_swap.php or file_swap.php in a sub-folder;
- build links with labo_url() in PHP and labRootUrl, labSwapUrl and
  labFileUrl in JS, never with paths relative to the current page;
- private folders (core/, default/, inc/, logs/, cache/, tmp folders) also
  have their own .htaccess with "Require all denied" (Apache 2.4 syntax).

Account pages live in account/, the LABO application in modules/, and shared
site helpers and assets live in inc/, css/, default/, branding/ and js/. The
module database include at modules/inc/connect_db.php loads
core/connect_db.php; never write database credentials in a project file.

3. Edit the active Apache virtual host:

	sudoedit /etc/apache2/sites-available/000-default.conf

This machine's active localhost virtual host is 000-default.conf. Put these
directives inside its existing <VirtualHost *:80> block, replacing the
password placeholder with the same generated password:

	SetEnv DB_HOST "localhost"
	SetEnv DB_NAME "LABO"
	SetEnv DB_USER "labo_app"
	SetEnv DB_PASS "PASTE_GENERATED_PASSWORD"

Save the file, then validate and reload Apache:

	sudo apachectl configtest
	sudo systemctl reload apache2

Proceed only if configtest reports Syntax OK. The project must be served by
this Apache virtual host for these variables to be available to its PHP code.
On this machine Apache's current DocumentRoot is /var/www/html, while the
workspace is under /home/laurent/kDrive/WWW/html/LABO. Configure an Apache
Alias/virtual host or a suitable link before expecting localhost to serve this
workspace; the PHP code being present on disk does not make it web-accessible.

Apache runs as www-data on this host. Make the logs directory writable by that
account without making it world-writable:

	sudo chgrp www-data logs
	sudo chmod 770 logs

4. Test the application through http://localhost. If the connection fails,
check logs/database.log and /var/log/apache2/error.log. Do not create a
public PHP page that prints environment variables or database credentials.

Important: PHP cannot permanently set server environment variables with
putenv(). Any values set with putenv() apply only to the current request.
Do not use a publicly accessible installer to collect or store the database
password.

5. Before the first opening, choose the data management mode in
default/labo_settings.json (see "Data management mode" below). The default is
single_generator_per_page.

6. First opening: create the first administrator. While the users table does
not exist, the login page accepts only the installation account:

	user name: admin
	password:  aaBB11%%

This opens the create account form (no e-mail check, no school domain
check). Enter your first name, last name, e-mail address and a password. When
you save this form, the basis tables are created (account/inc/first_setup.php):

	base       model for new tables (CREATE TABLE new_table LIKE base)
	generator  LABO blocs; first lines: GENERATOR (edit this table),
	           Statuts (edit the roles), Utilisateurs (list of the users);
	           column icon: see "Icons of the generator lines"
	roles      first line: super-admin (sa, level 100)
	users      created last; your account gets roles "sa", max_level 100;
	           column settings: personal display settings (see "User settings")

As soon as the users table exists, the installation account no longer works.
If you stop before saving, nothing is created and the installation account
still works. If saving fails halfway, saving again completes the missing
tables without duplicating their first lines.

The installation password is stored only as a hash in
account/inc/first_setup.php. Because it is written in this README, finish the
first opening as soon as the database is ready, especially on a public
server: until then, anyone who knows it can create the first administrator.

Two-factor authentication is off for this first administrator
(two_factors_authentication = 0), so a mail server is not needed to log in.
Recommendation: once sending mail works (or the Microsoft sign-in is in
place), switch it on for every administrator account:

	UPDATE users SET two_factors_authentication = 1 WHERE roles = 'sa';

Note: the super-admin role has two_factors_authentication = 1, and editing a
user in LABO copies the value of its roles to the user. Editing your account
in LABO therefore switches two-factor authentication on: check that mail
sending works before doing so.

Plugins
-------

Each folder of plugins/ is a plugin; LABO includes its files at fixed hooks
(runPlugins / requireOncePlugins in inc/basis_functions.php), for example:

	index_request.php   index.php, before the page is chosen
	connect_top.php     login panel, above the form

Microsoft sign-in: plugins/MicrosoftConnection, see its own readme.txt
(plugins/MicrosoftConnection/readme.txt) for installation.

Branding (name, logo, icons, colors)
------------------------------------

Everything to change for a new project is in branding/, see
branding/readme.txt.

Plugins with generator rows
---------------------------

A plugin can bring its own tables and generator rows in the file
plugins/my_project/generator_rows.json:

	{
	  "tables": {
	    "orders": { "title": "VARCHAR(255) NULL", "amount": "DECIMAL(10,2) DEFAULT 0" }
	  },
	  "rows": {
	    "orders_list": {
	      "title": "Orders", "table_name": "orders", "user_type": "sa",
	      "can_edit": 1, "can_add": 1,
	      "display": { "1": { "column_name": "title", "label": "Title", "input": { "type": "text" } } }
	    }
	  }
	}

Nothing is installed automatically. A super-admin (sa) opens the module
"Plugins", checks the plan and clicks Install:
- missing tables are created (with the base columns); existing tables are
  never changed or deleted;
- "orders_list" is the fixed id of the row: don't change it later;
- a row you edited in LABO is replaced only if you tick its box;
- Uninstall hides the rows; nothing is deleted. Install shows them again;
- in page_with_modules, choose the page and the rights of the new rows, or let
  the plugin bring its pages (below).

Column types: INT, BIGINT, DOUBLE, DATE, DATETIME, TIME, TEXT, LONGTEXT,
VARCHAR(n), DECIMAL(n,n), with NULL / NOT NULL and DEFAULT.
Keys of a new table: "@keys" in its columns (checked, never free SQL):
	"@keys": [ {"unique": ["user_id"]}, {"index": ["lastname", "firstname"]},
	           {"foreign": "user_id", "references": "users", "on_delete": "SET NULL"} ]
(foreign: to the id of the table; on_delete SET NULL, CASCADE or RESTRICT).
A row with a text_id that a line of the application already has (made before
the plugin existed) is taken over by Install instead of added twice: it
becomes the line of the plugin, then is updated like one.
Pages (page_with_modules only): "pages" next to "rows", by slug:
	"pages": {
	  "students": { "title": {"en": "Students", "fr": "Élèves"}, "icon": "person", "tab_order": 20, "display": "2|orders_list",
	    "modules": [ "orders_list", {"row": "other_row", "title": {"en": "Title on this page"}} ] }
	}
Install creates a page that doesn't exist yet (same slug: kept as it is, its
modules never changed), with its display if given ("Display of the modules of
a page"), its modules in order (a title on the page if given)
and all the rights of the super-admins on them; the other roles get theirs on
the page "Modules and rights".
The code is in modules/inc/plugin_install.php.

Modules without table
---------------------

A generator line can show a file instead of a table: leave table_name empty
and write a name (never a path) in file_include:

	plugins           modules/generator_table_actions/page_plugins.php (LABO)
	my_project:stats  plugins/my_project/page_stats.php

The file writes its html; $db is available. Scripts: <script
type="text/labo-generator">. The module Plugins works this way. Add it to an
installation made before (with the DB_* variables):

	php maintenance/upgrade_file_include.php --dry-run
	php maintenance/upgrade_file_include.php

or run maintenance/upgrade_file_include.sql (page_with_modules).

Table wizard
------------

A creation tool of LABO (not a plugin), super-admins only: module without
table "Table wizard" (file_include table_wizard, icon table_wizard), in the
bottom section of the menu (single_generator_per_page: section 999;
page_with_modules: its own page, slug table_wizard, tab_order 1000).
Four steps:
1. name of the table (lower case letters, digits, _; not an existing table,
   not a SQL word);
2. columns: label (one per language), name (proposed from the label), kind
   of field, required. Kinds and their columns:
	text         VARCHAR(255)   input text
	textarea     TEXT           textarea
	text_editor  LONGTEXT       text editor
	number       INT            number
	decimal      DECIMAL(10,2)  number (step 0.01)
	yes_no       INT 0/1        radio No / Yes
	select       VARCHAR(100)   select (choices "value=text", one per line)
	link         INT            db_selector of another table (id, text column)
	lang_text    TEXT           text per language
	json         LONGTEXT       json
   the table is a copy of the model table base (CREATE TABLE x LIKE base,
   then ALTER TABLE x ADD COLUMN...): every table has the base columns
   (id, creation_date, modification_date, logical_delete,
   can_not_be_deleted, and any column added to base); base must have id and
   logical_delete; without base, the same columns are written by the wizard;
   required = attribute required of the field (the column accepts NULL);
3. module (optional): title, display (table / row / column), what it allows
   (edit, add, filter, delete: no / hide / for ever); page_with_modules: page
   (or a new page, last of the menu above the bottom section) and the roles
   that get these rights (module_permissions); single_generator_per_page:
   menu of a role and section;
4. check: the plan of the server (errors, SQL, display), then Create. Reload
   the page to see the new module in the menu.
The server builds and checks the plan again for the creation (never the SQL
of the page): modules/inc/table_wizard_functions.php (labo_wizard_plan,
labo_wizard_create), modules/inc/table_wizard.php (to_do table_wizard, token
of the session), page modules/generator_table_actions/page_table_wizard.php,
script modules/js/table_wizard.js. The table is never changed or deleted
afterwards by the wizard: change the module in GENERATOR.
Installed by the first setup; an installation made before (with the DB_*
variables):

	php maintenance/upgrade_table_wizard.php --dry-run
	php maintenance/upgrade_table_wizard.php

Width of a field: "width" in the input of the display, a CSS length or auto
("input": {"type": "text", "width": "20vw"}; also 15em, 200px, 50%, 12ch; a
number alone is in px), field "Largeur du champ" of the visual display
editor. Written as the style of the field (before a style of its
attributes); the json and lang_text openers take it; not for checkboxes,
radios, hidden and module. No width in main.css: without "width" the field
has the width of the browser. On a phone the fields are as wide as the
screen, whatever the width (labo_input_width,
modules/inc/constructor_swap_functions.php).

Empty numbers: save_row writes NULL (not '') in a numeric or date column that
accepts NULL (an empty number field, the empty choice of a db_selector): in
strict mode MySQL refuses '' there and the row was not saved.

Encryption
----------

A column whose name ends with _enc (notes_enc, iban_enc...) is stored
encrypted in the database: in any table except users, nothing to declare in
the generator. inc/crypto_functions.php (loaded by core/connect_db.php):

- save_row encrypts the values of these columns, they are never written in
  clear; readings decrypt them (rows of the modules, a row, db_selector,
  db_checkboxes, checkboxes of the header);
- sodium XChaCha20-Poly1305: "enc:v1:" + base64url(nonce + cipher), a new
  nonce for each value; each value is bound to its column name (not to the
  table: modules join tables), a value copied to another column can't be
  read. An alias in request_select must keep the column name;
- '' and NULL stay as they are (an empty field is not encrypted); a value
  without "enc:v1:" (written before the column was renamed) is shown as it is
  and encrypted at its next save.

Key: env variable LABO_ENC_KEY (base64 of 32 bytes), set like the DB_*
variables, never in a file of the project nor in the db:

	php maintenance/enc_key.php                          a new key and where to set it
	LABO_ENC_KEY=... php maintenance/enc_key.php --check checks the key

LOST KEY = LOST DATA: keep a copy in a safe place. Never change the key of a
database with encrypted values. Without key (or with another key, or a value
changed in the db) the field shows 🔒 and is disabled, a 🔒 posted is never
saved, and a row with an encrypted value is refused (ko-enc_key_missing,
logs/security.log).

Searching (each value has its own cipher, SQL can't compare it):
- in the browser: the filter and the sorter of the page work on the
  decrypted values;
- on the server: the rows are read, decrypted, then compared in PHP. The
  filter of an input module on an encrypted column works this way (exact
  value); code of a project uses labo_enc_filter_rows($rows, $column, $value)
  (exact) or labo_enc_search_rows($rows, $column, $text) (contains, case
  ignored) on rows decrypted by labo_decrypt_rows. Every row read is
  decrypted: limit the rows with a condition on clear columns first
  (request_where of the module: dates, a group...);
- never in SQL: no WHERE, ORDER BY, JOIN, UNIQUE or index on the column.
What an encrypted column can't do:
- yes / no and links (compared and joined): the table wizard refuses them;
- be sent to the AI: its text is never in a prompt nor in the chips of an AI
  field, and its opener has no translate button.
Table wizard: option Encrypted of a column (adds _enc to the name, column
TEXT or LONGTEXT: the cipher is longer than the value).
Plugins reading a table themselves (pdf: define_content.php of the project)
decrypt the rows with labo_decrypt_rows($rows).
Not yet: blind index (exact search in SQL on an encrypted column, without
reading the rows).

Icons of the generator lines
----------------------------

Column icon of the generator (after title): a name, never a path, as for
save_include and file_include (letters, digits, _ and -; spaces around it and
the extension .svg are accepted). Only svg files; a name without file is
written in logs/core.log ("Icon not found."):

	settings        modules/icons/settings.svg     (LABO lines)
	my_project:x    plugins/my_project/icons/x.svg (lines of a plugin)

LABO lines take their icon in modules/icons/, with the icons of the interface
(save, edit, exit...). A plugin keeps its icons in its own icons/ folder, with
its other files (as pdf and table_export already do). Prefer one-colour svg: they can then be coloured by
css (mask) like the icons of the top bar.

Menu: the icon is shown on the right of the title, before the arrow
(labo_menu_bloc_content in modules/inc/page_modules.php), coloured like the
text (css mask). In page_with_modules, a menu entry is a page: its icon is
the column icon of the pages table (same names: settings, plugin:x; the page
Administration gets settings at the first opening); a page without icon takes
the icon of its first module (page_modules position) that has one.

Bottom section of the menu: entries always visible under the others (e.g.
settings), the entries above scroll when the menu is full. No column of its
own, a value of 999 or more (LABO_MENU_BOTTOM, modules/inc/page_modules.php):

	page_with_modules          pages.tab_order >= 999 (kept in tab_order order)
	single_generator_per_page  generator.section >= 999 (one bottom section
	                           per role, shown with the tab of the role)

Display of the modules of a page
--------------------------------

page_with_modules: column pages.display (field "Affichage des modules" of the
module Pages), "mode|complement" (labo_page_display, modules/inc/page_modules.php):

	empty or 1             tabs: one tab per module in the top bar (default)
	2                      sections, all open
	2|first                sections, the first one open
	2|none                 sections, all closed
	2|module,module        sections, only these open (text_id or generator id)
	another value          tabs (a mode to come is read as tabs until it exists)

The field of the module Pages is a select of the first four choices
(labo_page_display_field, account/inc/first_setup.php); a list of modules
written in the database stays as an option of its own (marked ⚠️), never
overwritten.

Sections: the modules one under the other, each one a title line (its title on
the page) that opens and closes it (click, enter or space). Only the open
modules are loaded with the page (and written in the audit log as viewed); a
closed one is loaded when it is opened (get_content of the module with
labo_page: same rights and filters). The sections a user opens or closes stay
so for the session (sessionStorage page_sections_page_<id>, sent as POST
sections), also in a page splash. One "see as" for the page. A page opened by
the search opens the section of the row found.
Files: modules/inc/get_content.php, js/script.js (labSections*,
labSectionToggle, labSectionLoad), js/module_splash.js, css (pagesections).
Plugins: "display" in "pages" of generator_rows.json (e.g. "2|my_identity").
Existing installation: task "Display of the modules of a page" of the page
Maintenance, or
	php maintenance/upgrade_page_display.php [--dry-run]
(column pages.display and its field in the module Pages, a text field of the
first version becomes the select; without the column, every page shows tabs).
Run it without "dry run": a dry run only says what would be done.

Pages not in the menu (page_with_modules): pages.tab_order below 0
(labo_menu_is_hidden). The page stays a page of the users who have its modules
(rights, session authorizations), but has no entry in the menu: it is opened
over the content, in a splash, by another page (e.g. the directory of the
persons of the plugin school) or by the search (see "Page in a splash"). Homepage:
modules/icons/home.svg. Without icon, the narrow menu (only the icons, see
"User settings") shows the first two letters of the title.

PHP: labo_icon_file($name) gives the file (null if the name is not valid or
the file is missing), labo_icon_url($name) its web address ('' if none).
In the generator_rows.json of a plugin, "icon" is checked at Install (icon
not found => the plugin can't be installed); an empty icon doesn't change
the fingerprint of the rows installed before the column.

Existing installation (development): add the column by hand

	ALTER TABLE generator ADD COLUMN icon VARCHAR(100) NULL DEFAULT NULL AFTER title;

and the field in the display of the GENERATOR line (column_name icon, type
text), or let php maintenance/upgrade_generator_display.php add it.

Top bar
-------

modules/inc/top_bar.php: logo (width of the menu), plugin buttons (hook
labo_menu_top.php, left out when no plugin writes one),
modules of the open page, search (only if a plugin offers one, see "Search of
the top bar"), see as, languages, log out.
The module tabs have no scrollbar: when some are hidden, the side where they
are fades out and shows an arrow (click: move the tabs); the mouse wheel over
the tabs moves them (Ctrl + wheel zooms the bar), js/script.js
labBarModulesScroll.

Field access (restricted fields)
--------------------------------

A plugin can hide one field of one row from some users (plugin confidential:
plugins/confidential/readme.txt). modules/inc/field_access.php:
- read: labo_field_access_mask (defineContent, defineRow) asks the plugins
  (plugins/<name>/field_access.php, labo_field_access_<name>($db, $viewer,
  $cells), cells "table:row:column"); a hidden field gets
  LABO_FIELD_RESTRICTED, createInput shows "🔒 restricted" (text
  field_restricted), read only, with no input: it is never sent back. Each
  field has data-field="table:row:column" (and data-field-access="hidden" or
  "restricted") for the plugins;
- write: labo_field_access_writable (save_row.php, save_related.php): a field
  the logged-in user can't see is never written;
- a joined column gives the stored field it shows, in its display entry:
	"source": {"table": "person", "row": "person_id"}
  ("row": the column of the module row with the id of the source row;
  "column" if the source column has another name);
- super-admins see every field; a "see as" preview shows what the user
  previewed sees; a module filtered on a hidden field doesn't show the row.

Search of the top bar
---------------------

A field before "see as" and the languages (a magnifier on a phone) that finds
rows and opens the page that shows them. Files: modules/inc/search_functions.php,
modules/inc/search.php (to_do = search), js/search.js; the page is loaded by
js/script.js setTable with the filters of the result (labSearchTake,
labSearchShown); a page not in the menu (pages.tab_order < 0) opens in a
splash ("Page in a splash").
- the rows come from the plugins: plugins/<name>/search.php defines
  labo_search_<name>($db, $q), a list of results (label, detail, module: text_id
  of the module of the row, row: its id, filters: text_id => [column, value]
  for the modules of the page). Used only when the lines of the plugin are
  installed (generator.source_plugin); the field is not shown without one;
- 2 characters or more, after a pause; words: each one must be found
  (labo_search_words gives them escaped for LIKE); at most 20 results;
- rights: a result is kept only if the user has the module (session
  authorizations) and the row is one the module shows to the user (scope:
  request_where, request_values, row_scope.php). Asked to the server at each
  search, never a list of names sent in advance: a user only finds the rows
  they may see. The search is not written in the audit log; the page opened
  is, as any view;
- page opened: page_with_modules, the first page of the menu with the module
  of the row; single_generator_per_page, the module. Each module of the page
  with a filter shows only its rows (a filter on a column the module doesn't
  show is refused, labo_content_filter_column), the tab of the module of the
  row is shown, a bar "Shown only: ..." has a button "Show all"; the page
  loaded again (a new row saved) stays filtered, on the tab of the user; a new
  row of a filtered module gets the value of its filter (e.g. the child);
- a result can give targets (modules in order of preference) instead of
  module and row: the first one the user can open is used;
- encrypted columns can't be searched.
Example: plugins/school/search.php (persons as child, staff, guardian).

Events of the page (event delegation)
-------------------------------------

The scripts of the modules don't attach listeners to each element any more
(it is migrated step by step): modules/js/labo_events.js puts ONE listener per
type of event on document and routes the event by CSS selector, from the
element where it happened up to its parents (like the bubbling):

	labOn('input', 'row input', (el, e) => { ... });   // el: element matching the selector

The content loaded later (rows, splashes) works without attaching anything
and nothing is attached twice. labRoutesCount() (console) lists the routes.
Rules:
- the event must bubble: focusin / focusout instead of focus / blur; a
  synthetic event needs new Event('change', { bubbles: true });
- a handler calling e.stopPropagation() stops the routing; an element
  listener calling e.stopPropagation() hides the event from the routes;
- frequent or temporary events (mousemove of a resize, keys of an open
  splash) stay on their element.
Migrated (js/script.js, below setEditor):
- the fields of the rows (input / keyup / change => the row is marked to be
  saved, the limits of the number inputs) and the groups of checkboxes;
- the filters and the sorter: they work only on the rows of their own module;
- the buttons of the editor and of the rows with a function="..." attribute
  (add, save, edit, editrow, refresh, remove, restore, .other_buttons...):
  the function named is called with the button, only in the editor and the
  splash; the global splashcloser and the top bar keep their own listeners;
- the .expandable blocks (a button inside doesn't toggle the block);
- the menu (tabs of the roles, blocs), the see as selectors, the tabs of the
  modules of a page (top bar) and the tabs inside a module;
- the header inputs "complete all" (they fill the rows of their own module);
- the edit icons of the openers, the buttons "generate with AI" and the
  translate buttons (js/field_opener.js);
- the visual display editor (js/generator-display-editor.js): buttons,
  controls, drag and drop of the fields, raw JSON. Its state stays in the
  closures of each editor, given to the routes by properties of the elements
  (labClick, labInput, labChange, labDrop, labRawInput, labRawUpdate); the
  routes are registered at the first editor (the file is loaded in the head,
  before labo_events.js).
- the files of the gallery splash (select / unselect) and the {column}
  chips of the prompt splash of an input ai;
- the buttons of the input module, of the module splashes and of their tabs
  (js/module_splash.js);
- the move of the splashes by their title bar (js/splash_move.js);
- the plugins: pdf and table_export through their buttons
  (class="other_buttons" function="..."), mail with labOn.
Kept on their element (one element, window / document, or only while a
splash is open): the global splashcloser, the arrows of the module tabs, the
menu resizer, the keys and buttons of the splashes, the internal events of
the text editor (Quill), the document listeners of the zoom and of the
language switcher, the forms of the account pages (pages without
labo_events.js).

Plugins: don't attach listeners to the elements either.
- a button calling a function of the plugin: class="other_buttons" and
  function="myFunction" (called with the button, in the editor and the
  splash), see plugins/pdf/editing_tools.php;
- any other event: labOn(type, selector, handler) in the scripts.php of the
  plugin (loaded after modules/js/labo_events.js), see plugins/mail/scripts.php;
  a selector specific to the plugin (an id or a class with its name), and
  scoped to splashcontainer for the elements of its splash.

Radio buttons: their name is unique in the page (column_row_token: two
modules can show the same column of the same row id, and a radio group is all
the radios of the page with the same name); their column is in the attribute
column, read by saveRow.

User settings
-------------

Personal display settings of each user, saved for ever for the user on the
server (same choice on every browser and device):

	menu_width   width of the menu and of the left part of the top bar, in vw
	             (10 to 50, default 20 in modules/css/main.css: --menu-w)
	             0 = only the icons (--menu-icons-w, 4rem)
	             -1 = menu hidden (the bar keeps the icons width)
	menu_zoom    zoom of the bar and the menu (0.5 to 2, default 1: --menu-zoom)
	module_zoom  zoom of each module: {"generator id": zoom} (0.5 to 2)

How it works:
- The user drags the right border of the menu (#menu_resizer, between the menu
  and the content, also beside the logo). Double-click: back to the default.
- Dragged narrower than the titles need (10vw, at least 144px), the menu
  snaps to its icons: titles and arrows hidden, icons centered, and in the
  bar the favicon (branding/icons/favicon.svg) replaces the logo. Done by css
  container queries on menu and #bar_left (max-width: 6rem), not by a class.
- Dragged narrower than the icons (--menu-icons-w), the menu disappears: the
  resizer becomes a hooker (class hooker), a small tab on the left edge in the
  middle of the height. Drag it to the right to get the menu back, or click it
  (back to the icons). The bar doesn't change: #bar_left keeps the icons width
  (--bar-left-w, which follows --menu-w in the other states). The resizer is
  written before <menu> in modules/labo_page.php, so that css hides the menu
  with #menu_resizer.hooker ~ menu, already when the page loads.
- modules/js/script.js (labMenuResizer) changes --menu-w on the body while
  dragging and, when the mouse is released, sends to_do=save_settings with a
  JSON object, e.g. {"menu_width": 24.5} ({"menu_width": null} = default).
- modules/inc/save_settings.php accepts only the keys of LABO_USER_SETTINGS
  (inc/basis_functions.php) and checks their limits, keeps the other settings
  of the user, writes users.settings (JSON) and updates the session.
- At login, connect_user() (account/inc/account_functions.php) loads the
  settings in $_SESSION['user']['settings'].
- modules/inc/labo_head.php writes them in the head of the page
  (labo_user_settings_css: <style>body {--menu-w: 24.5vw;}</style>), so the
  page opens at the right width, without jump. No localStorage.
- Every width that depends on the menu uses var(--menu-w) (menu, #bar_left by --bar-left-w,
  editor margin, contentcontainer): never write a fixed width for them, also
  not in a css_include of a generator line (a min-width on menu breaks it).

Zoom: Ctrl (Cmd on Mac) + mouse wheel (touchpad pinch too), or + - 0, zoom
only the zone under the mouse, never the whole page (js/script.js labZoom,
steps 50 to 200 %, a badge shows the value):
- over the bar or the menu: the bar and the menu together (--menu-zoom):
  --bar and --menu-icons-w grow with it, #labo_bar, #bar_left and menu
  divide their lengths by the zoom to keep their place;
- over the editor: the module under the mouse, else the module shown, each
  module with its own value (<module index="id"> in page_with_modules, the
  wrapper of the editor in single_generator_per_page). The zooms are css
  rules in <style id="module_zoom_style"> (labo_module_zoom_rules), written
  in the head at load and by js after a change. The boxes fixed on the
  screen inside a module (contentcontainer) divide their lengths by --z (the
  zoom inside a module, 1 elsewhere), the tools (editingtools.global, row
  counter, pdf button) are zoomed back to 1.
Ctrl + 0 on a zone already at 100 % is left to the browser: it resets a zoom
of the whole page made before (browser menu).

To add a setting: add its key and limits to LABO_USER_SETTINGS, read it with
labo_user_setting('key', $default) or output it in labo_user_settings_css(),
and send it from js with to_do=save_settings.

Translated texts (input lang_text) and the opener
-------------------------------------------------

In the display of a generator line, "input": {"type": "lang_text"} makes a
text translated in every language of LABO (lang/*.json). The column keeps:
- a plain text: the same in every language (old values stay valid);
- or a JSON object, e.g. {"fr": "Administration", "en": "Admin"}; a missing
  language shows English, then the first language given.
The same text in every language is saved as plain text; all empty saves ''.

The inputs json (textarea.json_editor) and lang_text are shown closed: a
preview of the value (for lang_text the text of the page language and the
languages filled, e.g. EN FR DE) and the edit icon (modules/icons/edit.svg,
none when the field can't be edited). The icon opens a splash with a copy of
the value:
- lang_text: one row per language;
- json: the JSON indented, checked while typing;
- json of generator.display: the visual editor of the fields.
Top right of the splash:
- reset (reset.svg): back to the value at the opening;
- valid (valid.svg, or Ctrl + Enter): writes the value in the field, the row
  is marked to be saved (save button); refused when the JSON is not valid;
- close (close.svg, Escape or a click outside): nothing is changed.
Closed json: the param "keys" of an input json fixes the keys, the splash shows
one text field per key:

	"input": {"type": "json", "keys": ["code", "label"]}
	"input": {"type": "json", "keys": "code, label"}
	"input": {"type": "json", "keys": "@langs"}           => en, fr, de
	"input": {"type": "json", "keys": ["code", "@langs"]} => code, en, fr, de

A name starting with @ is an external list, read on the server by
labo_json_key_list() (inc/basis_functions.php): @langs is LABO_LANGS, the
languages of LABO. To offer another list, add a case there. An unknown list is
left out and logged (channel core).
Every key is saved, empty ones as "" (all empty saves ''); keys of the value
that are not in the list are kept.
Change of type text => closed json: the values already saved stay plain text
in the database. A plain text (or any value that is not a JSON object) is
converted automatically: its text in every key ("Page 2" => {"en": "Page 2",
"fr": "Page 2", "de": "Page 2"}). This happens when the field is opened (saved
with valid), or when its row is saved for another column. The rows never
opened or saved stay plain text until then. A free json (no keys) that is not
valid is saved as it is and shown in red.
The visual editor of the display offers the param ("Clés fixes") for the type
json.

Code: modules/js/field_opener.js (called by setEditor in js/script.js), the
inputs json and lang_text in modules/inc/constructor_swap_functions.php.
Translated params of the display and translated titles: "label" and the
"placeholder" of the inputs (text, number, json...) take a plain text or one
text per language:

	"label": {"fr": "Niveau", "en": "Level", "de": "Stufe"}

Options are translated the same way:
- select: "options": [{"value": "row", "text": {"fr": "ligne", "en": "row"}}]
- radio: "content": [{"fr": "non", "en": "off"}, "on"] (or {"key": {...}})
- db_selector: "placeholder" / "null_allowed" and the "content" of
  "last_options"
- db_selector (option_text_on) and db_checkboxes (text_on, title_on): the
  texts read in the database, when the column holds a translated JSON (saved
  by lang_text or a closed json @langs), e.g. roles.role_name.
- display and display_on_db: a value of the row (display) or a column read in
  content_table (display_on_db, "content_display": ["code", "_space",
  "title"]) holding a translated JSON is shown in the language of the page
  (labo_display_text); plain values as before. display_on_db reads the
  encrypted columns (_enc) in clear.
A checkbox has no text of its own: its label is translated as above.
The titles of the generator lines (module tabs, h1, menu in single mode) and
of the pages (menu) are read the same way: a JSON text saved there by an input
lang_text or a closed json @langs is shown in the language of the page.
Missing or empty language: English, then the first text given. An object
without any key of LABO_LANGS is not a translation (shown as before).
Server: labo_text($value) gives the text, labo_text_attr($value, 'text' |
'placeholder' | 'title') writes the attribute data-lang-text /
data-lang-placeholder / data-lang-title with all the texts, so the language
switcher changes them without reload (labTranslate, js/labo_basis.js).
The visual editor of the display shows one input per language for "Libellé
affiché", "Texte indicatif" and the texts of the select and radio options (order of LABO_LANGS: en, fr, de; the same text
everywhere is saved as plain text).

Scope of the writes
-------------------

A row can only be written if it is one of the rows the module shows to the
user (modules/inc/row_scope.php, labo_row_in_scope): the same request_from,
request_where and request_values as the module, the "SESSION=>" values of
the logged-in user. So the scope written in request_where (own class, own
children...) holds on the server for the writes too, not only for what is
shown:
- save_row: an update needs a row in the scope before, and still in the
  scope after the write; an insert must give a row in the scope. Both in a
  transaction: out of the scope, the write is rolled back;
- delete_row, restore_row: the row must be in the scope.
Refused: ko-not_authorised (row scope), written in logs/security.log
("Write out of the scope of the module refused."). A write during a "see as"
preview is checked with the logged-in user (the identity of the write).
Plugin modules (table_name /plugins/...) check their own writes.
Example, a teacher sees and writes only the children of his classes:
	request_where   tb.class_id IN (SELECT class_id FROM school_assignment a
	                JOIN person p ON p.id = a.person_id WHERE p.user_id = :me)
	request_values  {"me": "SESSION=>user|id"}
Rows per role: a value "ROLE=>xx" of request_values is 1 if the user has the
role xx, else 0. The headmistress (di) sees all the children, the teachers
those of their classes:
	request_where   (:is_di = 1 OR tb.class_id IN (SELECT class_id FROM
	                school_assignment a JOIN person p ON p.id = a.person_id
	                WHERE p.user_id = :me))
	request_values  {"is_di": "ROLE=>di", "me": "SESSION=>user|id"}
The writes follow (same request_where). "ROLE=>" also works in the
request_values of an input (db_selector...). A "see as" preview uses the roles
of the user previewed; the writes, the roles of the logged-in user.

Date of the content: the button next to "see as" (calendar, js/view_date.js)
sets the date the content is shown at, for the session (to_do = view_date,
labo_view_date in inc/basis_functions.php; today by default). A value
"VIEW_DATE=>" of request_values is that date (Y-m-d); one placeholder per use
(native prepares). "VIEW_DATE_ALL=>" is 1 only in the check of a write
(modules/inc/row_scope.php), else 0: the module shows the rows of the date, a
row of another date can still be saved (a child who arrives next year, added
today), e.g. the children at school on that date:
	request_where   (:va = 1 OR :vd BETWEEN COALESCE(tb.entry_date,
	                '1000-01-01') AND COALESCE(tb.leaving_date, '9999-12-31'))
	request_values  {"va": "VIEW_DATE_ALL=>", "vd": "VIEW_DATE=>"}
Such a row saved: save_row.php sends X-Labo-Other-Date, the browser says it is
saved and shown from its date (a page opened to add a person closes).
A past date is read only: the modules have no edit, add or delete, save_row,
delete_row and restore_row answer ko-view_date.refused, and labo_audit refuses
the data writes (insert, update, delete, restore), so a plugin write is rolled
back. Today and future dates can be edited (e.g. the next school year). The bar
shows the date when it is not today (green: future, red: past, read only).
The panel of the button also has "Last semester" and "Next semester": the first
day of the semester before / after the one of the date shown (semesters from
1 August and from 1 February, js/view_date.js SEMESTER_MONTHS).

Columns per role
----------------

An entry of display can be kept for some roles:
	{"column_name": "salary_class", "label": "Classe", "roles": ["di", "rh"], ...}
The other users don't get the column at all: not in the header, the rows,
the form, the filter or the sorter (removed on the server,
labo_display_for_roles, modules/inc/constructor_swap_functions.php), and
save_row doesn't write it for them. No "roles" or an empty list: everybody.
Super-admins (sa) see every column; a "see as" preview uses the roles of the
user previewed. Visual editor of the display: field "Rôles qui voient la
colonne" (short names separated by commas). The PDF plugin makes its content
with its own files (plugin_pdf_params): they don't read display, so check
there what they print.

Modules matrix
--------------

Page "Modules and rights" (page_with_modules), bottom section of the menu,
super-admins only: every module (generator line) on one line, without creating
the link rows by hand.
- Pages: the pages the module is on; "+ page" adds it (page_modules, last
  position of the page), × removes it (logical_delete).
- One column group per role: view, edit, add, delete (module_permissions).
  Edit, add or delete give view too; removing view removes them all. A right
  the generator line itself doesn't allow (can_edit / can_add / can_delete)
  is shown pale: it has no effect.
- Each change is saved at once, in a transaction with its audit line.
- The super-admins keep the view of this page (else nobody could open it).
- A module on no page has its name in orange: nobody sees it in the menu.
The menu shows the changes when the application is loaded again. Position
and tab title of a module on a page: module "Modules des pages".
Installed by the first setup; existing installation: task "Modules and rights
page" of the page Maintenance, or
	php maintenance/upgrade_modules_matrix.php [--dry-run]

Maintenance
-----------

The scripts of the folder maintenance/ can be run from LABO, without typing
the DB password on a command line: page Maintenance, bottom section of the
menu, super-admins only (real role, never "see as"). The tasks use the DB
connection and the LABO_ENC_KEY of the web server.
- Simulate (--dry-run): says what would be done, writes nothing; Run asks a
  confirmation. Each run is written in the audit log (action maintenance).
- tasks: upgrade_file_include, upgrade_generator_display, upgrade_save_include,
  upgrade_table_wizard, upgrade_audit_log, upgrade_maintenance_page,
  upgrade_modules_matrix, upgrade_logs_module, upgrade_roles_display,
  upgrade_content_history, upgrade_audit_view, upgrade_page_display,
  history_purge (with the days
  to keep), audit_check (with the anchor of the last check), enc_key --check (the key is
  never shown; a new key is made on the command line only).
The work of each task is in maintenance/maintenance_tasks.php; the scripts of
the folder run the same functions from the command line (same options).
The first setup adds the page. Installation without it, either:
- command line: php maintenance/upgrade_maintenance_page.php
- or in LABO: a GENERATOR line with file_include = maintenance, user_type sa,
  section 999 (single_generator_per_page); in page_with_modules also a page
  (tab_order 1001: bottom section), the module on it (Pages - modules) and
  the rights of sa (Module rights).

Logs
----

Module "Logs" on the page Maintenance, super-admins only (real role, never
"see as"): the log files of logs/ (core/logger.php, one JSON line per event:
database, security, audit, auth, plugin, core), read only.
- File, number of lines (100, 500, 2000), text (case ignored): newest line
  first; time (UTC), message, details (context). The request id is shown on
  hover of the time.
- Only the end of a file is read (4 MB, 16 MB with a text): "only the end
  of the file was read" says older lines exist; a more precise text goes
  further back.
- Only the files *.log of logs/ (names a-z, 0-9, _ -), never a path sent by
  the browser. Each reading is written in the audit log (action maintenance,
  "logs: file").
Files: modules/inc/logs_functions.php, modules/inc/logs.php (to_do logs),
modules/generator_table_actions/page_logs.php, modules/js/logs.js.
The first setup adds it; existing installation: task "Logs module" of the
page Maintenance, or
	php maintenance/upgrade_logs_module.php [--dry-run]

Short name of a role
--------------------

In the module Statuts, the short name (role_short_name: the value kept in
users.roles and in the rights) is given when the role is added, then locked:
a change would cut the users from their role. The display of the field:
	"input": {"type": "text", "editable_on_new": true, "attributes": {"disabled": "",
	          "required": "", "pattern": "[a-z][a-z0-9_]{0,19}"}}
- "editable_on_new" (any input): the field disabled is open in the new row,
  and save_row writes it only on an insert.
- "pattern" (any input): checked by save_row too, the whole value
  (ko-invalid_value). No comma possible: users.roles is a list separated by
  commas.
Before, the field was disabled everywhere, never written, and adding a role
failed (logs/database.log: "Field 'role_short_name' doesn't have a default
value"). Existing installation: task "Short name of a new role" of the page
Maintenance, or
	php maintenance/upgrade_roles_display.php [--dry-run]

Person
------

The table person and the module Persons are in the plugin school
(plugins/school/readme.txt), installed by the module Plugins.

Audit log
---------

Table audit_log (inc/audit_functions.php): who did what, when, on which row.
Never a value: only the names of the columns changed. One line:
creation_date, actor_user_id (logged-in user), see_as_user_id (during a "see
as" preview), action, generator_id, table_name, row_id, columns_changed,
ip_hash (keyed hash of the IP with a sub-key of LABO_ENC_KEY; NULL without the
key), prev_hash, hash.
Actions:
- login_ok, login_failed (actor: the account if the username is known; the
  username typed and the password are never written), logout;
- view, view_row: opening a module (list) or a row of a sensitive module, a
  module whose table has an encrypted column (name ending with _enc);
- insert, update, delete, restore: in the transaction of the write; if the
  line can't be written, the write is cancelled (ko-audit_failed). An update
  lists only the columns whose value changes (encrypted ones compared in
  clear); delete / restore: logical_delete (or nothing for a physical delete);
- export (plugin table_export: made in the browser, which sends to_do
  audit_event with the number of rows: columns_changed "rows:12"), pdf;
- see_as: content asked in a "see as" preview;
- person_erase: reserved for the erasure of a person (maintenance script to come).
Rights changes (module_permissions, roles, users.roles, page_modules) are the
insert / update / delete lines of these tables.
Without the table audit_log (installation not upgraded), the events go to
logs/audit.log.

Hash chain: each line keeps the hash of the line before (prev_hash) and the
hash of its own fields and prev_hash. A line changed, removed or inserted
afterwards breaks the chain:
	DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php maintenance/audit_check.php [--anchor=id:hash]
(exit code 1 if broken). A log emptied or written again from its start is a
valid chain: keep out of the db the anchor printed at each check (id and hash
of the last line) and give it to the next check.

Append only, manual SQL (by an administrator of MariaDB, not the app user).
Rights given on the whole database (GRANT ... ON db.*) cover audit_log too, so
the lines are protected by triggers, that refuse UPDATE and DELETE for every
user:
	CREATE TRIGGER audit_log_no_update BEFORE UPDATE ON audit_log FOR EACH ROW
		SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log is append only';
	CREATE TRIGGER audit_log_no_delete BEFORE DELETE ON audit_log FOR EACH ROW
		SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log is append only';
The app user must not be able to remove them: no TRIGGER right (GRANT ALL
gives it) and no SUPER. Rights of the app user that LABO needs (the table
wizard creates and changes tables):
	GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP,
		REFERENCES ON labo_db.* TO 'labo_app'@'localhost';
DROP and TRUNCATE of audit_log stay possible with these rights: the anchor of
audit_check.php finds them.
The values of the changes are not in audit_log: see "Content history".

Content history
---------------

Table content_history (inc/history_functions.php): the values before and after
each write of a row, to follow the evolution of the content and find an old
value again. One line per write: creation_date, actor_user_id, see_as_user_id,
action (insert, update, delete, restore), generator_id, table_name, row_id,
changes = {"column": {"old": ..., "new": ...}} for the columns whose value
changed only (id, creation_date, modification_date not kept).
- Written in the transaction of the write, with its audit line: if it can't
  be written, the write is cancelled (ko-audit_failed). The rows are read in
  the db before and after the write (SELECT ... FOR UPDATE): what is kept is
  what was really written.
- Writes: save_row (insert, update), delete_row (physical delete: the whole
  row is kept as old values; logical delete: logical_delete 0 -> 1),
  restore_row, the page Modules and rights (page_modules,
  module_permissions). An update that changes nothing writes no line.
- Encrypted columns (_enc): the cipher of the table is kept, never the clear
  value; read with LABO_ENC_KEY, like the table (🔒 without the key). An
  encrypted value saved again with the same value is not a change.
- Columns whose name has password, secret or token: only "changed", never the
  values.
- Writes made outside LABO (SQL by hand, plugins writing their own tables) are
  not in it.
Read: tab "Audit log" of the page Maintenance, button "History" of a line.
Kept until purged: task "Purge of the content history" of the page
Maintenance (lines older than N days, 30 at least, with a dry run), or
	php maintenance/history_purge.php --days=3650 [--dry-run]
Right to be forgotten: labo_history_erase_row($db, $table, $row_id) removes the
history of a row (its audit lines stay: they hold no value); to call from the
erasure of a person (maintenance script to come).
The app user needs DELETE on content_history for the purge (given by the
GRANT above). Installed by the first setup; existing installation: task
"Content history" of the page Maintenance, or
	php maintenance/upgrade_content_history.php [--dry-run]

Audit log tab
-------------

Tab "Audit log" of the page Maintenance, super-admins only (real role, never
"see as"; modules/inc/audit_view_functions.php, modules/inc/audit_view.php,
modules/js/audit_view.js): the lines of audit_log, newest first, with the
names of the users and the module. Filters: action, table, row, user (actor
or user previewed by "see as"), dates, number of lines (100, 500, 2000).
"History" on a line of a write shows the content history of its row (all the
changes of the row, newest first: column, before, after); each opening is
written in the audit log (view_row, "content history"), the values being
personal data. Read only. Installed by the first setup; existing
installation: task "Audit log tab" of the page Maintenance, or
	php maintenance/upgrade_audit_view.php [--dry-run]

Time zone
---------

The dates written by PHP (audit log, content history, logs) and the dates of
the db (DEFAULT CURRENT_TIMESTAMP, NOW()) are on the same clock
(core/timezone.php, loaded first by core/logger.php and inc/basis_functions.php):
- PHP: date_default_timezone_set(), zone of the env variable LABO_TIMEZONE
  (e.g. Europe/Paris), Europe/Zurich without it or with an unknown zone;
- db: each connection gets the offset of this zone (SET time_zone = '+01:00',
  '+02:00' in summer; core/connect_db.php), whatever the zone of the server.
Before, PHP wrote in UTC and the db in the zone of its server: the audit
lines could be one or two hours away from the rows they tell about. Dates
already written are not changed.

Movable splashes
----------------

The splash of a module (input module) and the splash of a field (json,
lang_text, prompt of an input ai) are moved by their title bar (mouse, pen or
finger; js/splash_move.js). From the first move their background is removed:
the page around is seen and can be used (scroll, other fields, menu), the
splash stays above it. The buttons of the bar keep their click; the bar stays
on the screen. Double-click on the bar: back to the middle, with the
background. A reduced module splash comes back where it was.

Phone (screens up to 700px)
---------------------------

modules/css/main.css, section PHONE (one media query, max-width: 700px; the
application head has the viewport meta):
- the menu is closed: the hooker at the left (#menu_resizer, no drag, no
  saved width or zoom on a phone) opens it over the page, 75% of the width;
  a choice, a click out of it or Escape closes it. Its entries are also tiles (icon, title under it) under the content of the homepage, the
  bottom section of the menu in the sand color, the roles first when there
  are several (single_generator_per_page). The tiles are built from the menu
  (js/script.js labHomeTiles): a tile clicks its entry, so the rights, the
  order and the translations are those of the menu;
- the bar: favicon (a click goes back to the homepage, also on a screen),
  plugin buttons, modules of the page (scrolled with the finger), settings
  button (see as, languages, log out in its panel, closed by a click out of
  it or Escape). On a screen the panel is display: contents, the bar is
  unchanged.
- editor: the page scrolls (the content box is no more fixed on the screen),
  fields as wide as the screen; row and column modes: the fields under each
  other, the tools of a row at its bottom right;
- table mode: a list of the phone columns, the entries of the display with
  "phone": true (checkbox "Colonne sur téléphone" of the visual display
  editor), else the first two columns shown (labo_phone_columns, attribute
  phone of the header). A tap on a row opens it as a card, the row itself
  with a label above each field (the text of the header): save, delete and
  the other tools at the bottom, close at the top right (or Escape); a new
  row opens in its card; a row not saved is underlined in the list. The
  cells get the attribute and the label from the header by their position
  (js/script.js labPhoneRow, also for the rows added or refreshed later).

Input module (a module in a splash)
-----------------------------------

A button in a row opens another module, already existing, in a splash, with
only its rows linked to this row (e.g. a list of students with a few columns
and a button opening the module "student card" with everything about the
student):

	{"column_name": "id", "label": "Fiche",
	 "input": {"type": "module", "module": "student_card", "on": "id", "text": {"fr": "Ouvrir", "en": "Open"}}}

- column_name: the column of THIS row giving the value (id, or e.g.
  class_id to open the class of the student); never saved by save_row;
- module: id or text_id of the generator line opened;
- on: column of the table of the module opened that must equal the value
  (default id); only id or a column shown by that module (its display) is
  accepted, a column of a join (not of its table) can't be used;
- text: text of the button, plain or one per language (default: the title
  of the module opened).
No button when the value is empty or when the user can't view the module
opened (page_with_modules: the module must be on one of the user's pages,
with module_permissions; single_generator_per_page: a module of the menu of
the user). The module opened keeps all its rules: request_where (the filter
is added, never replaces it), rights of the user, see as of the module of the
button.
The splash (js/module_splash.js): the module works as in the editor (edit,
save, add, openers, AI, another input module inside...), title of the module
in the head; top right its global buttons (add, save all), reduce and close.
- reduce: the splash is hidden and a tab goes to the bottom of the screen with
  the texts of the first two fields of the module (first row, empty fields
  skipped); click on the tab: the splash again; its cross: closed;
- close (in the head or the cross of the tab): asks a confirmation when rows
  are modified and not saved;
- several splashes can be open or reduced; the same button again shows its
  splash (no second copy).
Server: to_do get_content with module_splash, filter_on, filter_value
(labo_module_splash_content, labo_content_filter_column in
modules/inc/constructor_swap_functions.php); page_with_modules: the <module>
of the splash gets a page of the user showing it, for its row actions.

Page in a splash: labPageSplashOpen(res) (js/module_splash.js) opens a whole
page, its modules filtered on a row: res is a result of the search (index
page_<id>, filters, module, label, detail). Used by the search for a page that
is not in the menu, and by plugins (directory of the persons, plugin school).
- head: the label (e.g. the name of the person) and the detail, the module
  tabs of the page (the tab of the module of the row first), reduce, close;
  reduced, the tab of the dock shows the label;
- a new row of a filtered module gets the value of the filter; a new row saved
  loads the splash again, on the same tab;
- one splash per row found; the same row again shows its splash.
Server: to_do get_content of the page with POST filters, as a page opened by
the search (rights of the page and of each module, row scope).

Assist services (translation by a plugin)
-----------------------------------------

LABO defines the services, the rights, the limits and the buttons; a plugin
gives the work (an AI API or anything else). Services known: translate,
generate (input ai).

Input ai: a field filled by the AI, shown as text, textarea or number, with
the button "generate with AI" (modules/icons/ai.svg) next to it:

	"input": {"type": "ai", "as": "textarea",
	          "prompt": {"fr": "Décris {name} en deux phrases.", "en": "Describe {name} in two sentences."},
	          "edit_prompt": true}

- as: text (default, one line), textarea, number (the first number of the
  answer is kept);
- prompt: optional, plain text or one per language; {column} is replaced by
  the CURRENT value of that column in the row (even not saved yet): the text
  of the option chosen for a select, the text in the page language for a
  translated field;
- edit_prompt: true => a splash shows the prompt before generating, the user
  can change it and insert the fields of the row ({column}) by clicking them;
  without prompt the splash is always shown (the user writes the prompt);
  with a prompt and no edit_prompt, the click generates directly (a value
  already there is replaced after a confirmation).
The answer is written in the language of the page and replaces the value;
the row is marked to be saved (nothing is saved automatically). No button
when the field can't be edited or when the service is not available.
The prompt is built in the page and sent to the server: it is limited like
the other services (roles, max_length, number of calls).

Button: the translate icon (modules/icons/translate.svg) appears only when a
plugin gives the service AND the user is allowed:
- in the splash of a lang_text or a closed json with languages (top right);
- after each group of language inputs of the visual display editor (labels,
  placeholders, options).
It fills the EMPTY languages from the field selected (last focused), else the
language of the page, else the first filled one. Nothing is saved: check, then
valid and save the row as usual.

Provider given with LABO: plugins/ai (any OpenAI-compatible API, e.g.
Infomaniak AI Tools), configured by the server variables AI_API_URL,
AI_API_TOKEN and AI_MODEL, see plugins/ai/readme.txt.

Another provider plugin: plugins/my_plugin/assist_provider.php

	<?php
	// no API key => no registration, the buttons stay hidden
	if (getenv('MY_AI_TOKEN') === false) { return; }
	labo_assist_register('translate', 'my_plugin_translate', 'My provider');
	function my_plugin_translate ($text, $from, $to) {
		// $text: the text, $from: 'fr', $to: array('en', 'de')
		// return array('en' => '...', 'de' => '...'); throw an exception on failure
	}
	// service generate (input ai):
	// labo_assist_register('generate', 'my_plugin_generate', 'My provider');
	// function my_plugin_generate ($prompt, $format, $lang) { return 'value'; }
	//   $format: text, textarea or number; $lang: language of the answer (page)

The first plugin registering a service is used. Keep the API key out of the
project files (environment variable of the server, like the database).

Server: to_do=assist (modules/inc/assist.php), helpers in
modules/inc/assist_functions.php. Checks: a provider exists, the real roles of
the user, the size of the text, the number of calls (counted in the session).
Settings (optional), default/labo_settings.json:

	"assist": {"roles": ["sa", "ad"], "limit": 30, "period": 600, "max_length": 2000}

roles: real roles allowed (default sa, ad), limit: calls per user in period
seconds, max_length: characters sent at most.
Every call is logged in the channel plugin: service, provider, user id, size,
languages, duration, error. The texts are never logged. Only the text being
translated is sent to the provider.

Save actions
------------

The column save_include of the generator names the code to run before a row
is saved. It is a name, never a path:

	users              modules/generator_table_actions/save_users.php (LABO)
	my_project:orders  plugins/my_project/save_orders.php

Only files whose name starts with save_ can be run this way. Close plugins/my_project to the web
with a .htaccess "Require all denied". An installation made before this rule:

	php maintenance/upgrade_save_include.php --dry-run
	php maintenance/upgrade_save_include.php

(with the DB_* variables, see the top of the script)

Save actions writing other tables: a module can show the columns of two
tables (request_from joins the other one, e.g. a person and its child line).
Its save action takes the fields of the other table out of the inputs
(labo_save_take_field: only a field the user may edit, never one hidden by the
roles or read only) and defines
	$save_after_write = function ($db, $written_id, $update) { ... return true; };
save_row.php calls it in the transaction of the row, just after the row is
written and before its scope check: it writes the other table with
labo_save_related($db, $table, $row_id or null, $values, $generator_id) (only
its columns, _enc encrypted, empty date or number NULL, audit log and content
history) and returns true, or a ko- answer and nothing is written.
modules/inc/save_related.php; examples: plugins/school/save_*.php.

Modules writing several tables: what a module displays is what it writes, at
any depth of its joins, with the rights of the module. A field of another
table is written in its own row when its display entry gives its source with
a link:
	"source": {"table": "school_child", "row": "child_id",
		"link": {"column": "person_id", "to": "person"},
		"create": "always", "delete": "instead"}
- table: the table of the field; row: the column of the module row
  (request_select alias) holding the id of its row; column: the column of the
  table if it is not the column_name of the entry;
- link "to": the new row points to the row of "to" (the table of the module or
  another source) and is written after it; link "held_by" + "column": the row
  of held_by points to the new row (written first, then held_by is updated);
- create: "always" (a new module row always gets this row) or "if_filled"
  (default);
- delete: "with" (deleted with the module row) or "instead" (this row is
  deleted, not the row of the module: e.g. the child line, not the person);
  always logical.
Entries of the same table give the same row and link (checked: a module with
invalid sources saves nothing, ko-request_not_valid (sources), and a log). An
entry with a source and no link is read only (field access) or written by a
save action. The writes happen in the transaction of the module row, after
it, with labo_save_related (columns per role, field access, encryption, audit,
history); the ids of the rows are read again on the server (labo_module_row),
never taken from the browser. modules/inc/save_sources.php.

Duplicate warning: before a new row is written (a module or labo_save_related),
the plugins say if it looks like existing rows: plugins/<name>/duplicates.php
defines labo_duplicates_<name>($db, $table, $values) and returns a list of
array('label', 'detail' (text or per language)). The save answers
ko-duplicates|<json>; the browser shows the list and saves again with
labo_confirm_duplicates=1 if the user confirms. modules/inc/duplicates.php;
example: plugins/school/duplicates.php (same last and first name).

Delete as an entry error (super-admins): the delete button of a saved row
asks "delete" or "entry error: delete with everything linked". The second
deletes logically, in one transaction, the row and every row pointing to it
(foreign keys of the database, any depth), plus the rows of the same table it
points to that nothing else uses (a guardian created with a duplicate child;
the parent of another child is kept). A preview lists the rows deleted and
kept first. Refused if a table pointing to the set has no logical_delete or
over 500 rows. Every row gets an audit line "delete" with a token
cascade:<hex>; restoring one of them (super-admin) restores the whole set.
modules/inc/delete_cascade.php.

Several views of the same row: the splashes leave the page under them usable,
so a row can be open twice (the page and a splash). A saved row sends only
the fields changed since it was shown or last saved (js/script.js
labInputChanged: value against the html default; hidden inputs and rich text
always sent); a new row sends everything. After a save, the server sends in
the header X-Labo-Modules the modules showing a table written (the module
row, its sources, its save action: save_related.php labo_modules_showing);
those open elsewhere on the screen are loaded again, or, if they have unsaved
changes, get a note "changed elsewhere" with a button to load them again.
The field editor (js/field_opener.js) refuses to validate when its field is
no longer on the page (its module loaded again) and keeps the work.

Security save: the changes not saved yet are kept in the session of the
server (never in the browser: personal and encrypted data), written while
the user types (a pause of 1.5 s), before a click in the menu and when the
page is hidden or left (sendBeacon). Leaving the page (reload, close) with
rows not saved shows the prompt of the browser. When a content is shown, a
note on a module with kept changes offers Restore (the values go back into
the fields, the rows still have to be saved; a new row is added again) or
Delete. A save or a delete of the row removes its draft; the logout empties
the session. At most 100 rows and 2 MB per session.
modules/inc/drafts.php, modules/js/drafts.js.

Sign-in rules
-------------

- A sign-in (password or Microsoft) opens LABO only for a line of the users
  table with at least one role that exists in the roles table. An account
  whose roles are all unknown (e.g. "me", given by the
  self-registration) or "none" (all roles unchecked) is refused: "no access".
- Every failed attempt (unknown user, wrong password or code, no access)
  empties the session and gives a new session id: nothing is kept from it.
  An unknown user and a wrong password get the same message.
- New accounts get the role "none" by default. Installations made before this
  change still have the old default "me"; change it with:

	ALTER TABLE users ALTER roles SET DEFAULT 'none';

  and find the accounts without any existing role with:

	SELECT id, username, roles FROM users
	WHERE roles NOT IN (SELECT role_short_name FROM roles);

  (accounts with several roles, e.g. "sa,pa", are listed too: check them.)

Data management mode
--------------------

LABO builds its menu and its pages in one of two modes. The mode is set in
default/labo_settings.json BEFORE the first opening:

	{ "data_management_mode": "single_generator_per_page" }

	single_generator_per_page  (default) one line of the generator table is
	                           one menu entry, shown to the role of its
	                           user_type (the original LABO behaviour)
	page_with_modules          a page (table pages) groups one or more lines
	                           of the generator table (modules); the menu
	                           shows one entry per page, and each role sees
	                           only the modules it is allowed to view

The first opening saves the mode in the table labo_settings. From then on the
mode is fixed: if the file and the saved mode differ, LABO refuses to work
(message data_mode_mismatch) instead of guessing. The mode is never inferred
from the content of the database. A missing file or value means
single_generator_per_page; an unknown value is refused (data_mode_invalid).
Installations made before this setting existed have no labo_settings table:
they run as single_generator_per_page, and page_with_modules is refused until
they are migrated (data_mode_not_installed).

Tables created by the first opening (account/inc/first_setup.php):

	both modes          base, labo_settings, generator, roles, users
	page_with_modules   also pages, page_modules, module_permissions

	pages               id, slug (unique), title, icon, tab_order, enabled
	page_modules        page_id -> pages, generator_id -> generator,
	                    position, title (optional, replaces the generator
	                    title on the page); unique (page_id, generator_id)
	module_permissions  role_id -> roles, generator_id -> generator,
	                    can_view, can_edit, can_add, can_delete;
	                    unique (role_id, generator_id)

All tables use utf8mb4 / utf8mb4_unicode_ci and the base columns (id, dates,
logical_delete, can_not_be_deleted). The first opening only uses CREATE TABLE
IF NOT EXISTS and INSERT IGNORE: running it again never drops or overwrites
data. In page_with_modules it also creates the page "Administration" with the
modules GENERATOR, Statuts, Utilisateurs, Pages, Modules des pages and
Permissions des modules, with all rights for the role sa.

Rights in page_with_modules (modules/inc/page_modules.php):
- a page is in the menu if one of the user's roles can view one of its modules;
- opening a page shows only the modules the user can view; with several
  modules, each one is a tab (same headertab tabs as form_complement
  headertabs), and the open tab is remembered for the page;
- can_edit and can_add: one of the user's roles has the right in
  module_permissions AND the generator line allows it (can_edit / can_add);
- can_delete: one of the user's roles has the right => the can_delete value of
  the generator line (1 delete, 2 logical delete);
- the user's real roles are used: sa or ad get no implicit right, every right
  is a line of module_permissions;
- these rights are checked on the server for every read and write
  (modules/inc/check_hability.php, defineContent, defineRow, defineEmptyRow,
  save_row.php, delete_row.php, restore_row.php); hiding something in the page
  is not an authorization;
- module rights don't give access to every row or column: the rows stay limited
  by the request of the generator line (request_where) and the columns by its
  display.

"See as" (levels 90 and more) is a preview: it changes the data shown, never
the rights. Rights always come from the logged-in user, and a row saved during
a preview is logged (logs/audit.log) with the id of the logged-in user and the
id of the previewed user.

Migrating an existing installation to page_with_modules (manual, explicit,
nothing is reinterpreted automatically):

1. Back up the database (mysqldump).
2. Create the tables labo_settings, pages, page_modules and module_permissions
   with the CREATE TABLE statements of labo_basis_tables_sql() in
   account/inc/first_setup.php (they use IF NOT EXISTS).
3. Create the pages and choose which generator lines go on which page:

	INSERT INTO pages (slug, title, tab_order) VALUES ('students', 'Students', 1);
	INSERT INTO page_modules (page_id, generator_id, position) VALUES (1, 12, 1), (1, 15, 2);

4. Give the rights. To keep the rights of single_generator_per_page (a role
   sees the generator lines whose user_type is its short name):

	INSERT IGNORE INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete)
	SELECT r.id, g.id, 1, g.can_edit, g.can_add, IF(g.can_delete > 0, 1, 0)
	FROM generator AS g INNER JOIN roles AS r ON r.role_short_name = g.user_type
	WHERE g.page = 'labo' AND g.logical_delete = 0;

   In single_generator_per_page, sa and ad also saw the lines of the other
   roles: add their lines to module_permissions if they must keep this.
5. Save the mode, then change default/labo_settings.json to the same value
   (in between, LABO refuses to work with data_mode_mismatch):

	INSERT INTO labo_settings (can_not_be_deleted, setting_key, setting_value)
	VALUES (1, 'data_management_mode', 'page_with_modules');

To go back, set both values to single_generator_per_page; the page tables can
stay, they are not used in this mode.

Tests
-----

	php tests/run_tests.php

Runs without database (the installer is tested against a fake database): modes
and their resolution, tables chosen by the installer, menu grouping, permission
checks. The tests folder is refused from the web.

	LABO_TEST_DB_HOST=127.0.0.1 LABO_TEST_DB_NAME=LABO_..._TEST \
	LABO_TEST_DB_USER=... LABO_TEST_DB_PASS=... php tests/run_db_tests.php

Runs the installer of both modes against a real MariaDB TEST database (its
name must contain TEST; its LABO tables are emptied before and after): tables,
foreign keys, rerun safety, mode protection, menu and rights, and the manual
migration above. Add LABO_TEST_DB_READONLY=LABO to also read the mode of an
existing installation (read only). Never point LABO_TEST_DB_NAME to a real
database; give the credentials only as environment variables.

Logs
----

Application events are written as JSON Lines, with one JSON object per line.
The current database connection failures are written to:

	logs/database.log

PHP's native errors are written to:

	logs/php_errors.log

Application code can write a categorized event by including core/logger.php
and calling labo_log() with an allowed channel:

	require_once __DIR__ . '/core/logger.php';
	labo_log('security', 'Rejected request.', array('reason' => 'invalid token'));

Allowed channels are core, database, security, audit, auth, and plugin. Each
channel writes to logs/<channel>.log. Entries include a timestamp and request
identifier. Add context only when it is safe and useful for diagnosis.

Never log passwords, access tokens, session identifiers, full request bodies,
or sensitive personal/medical data. Prefer internal record IDs and event
metadata. Restrict filesystem access to the PHP/web-server user and trusted
administrators. The PHP/web-server user must have write permission to logs/.

The supplied logs/.htaccess denies direct access when Apache honors per-folder
access files. Nginx does not read .htaccess; configure an equivalent deny rule
in the Nginx server configuration. For production, storing logs outside the
public web root is safer. Rotate logs and define an appropriate retention
period so files cannot grow indefinitely.

Generated *.log files are excluded by logs/.gitignore; do not commit logs or
credentials to the repository.

Security
--------

Never commit database credentials, logs, or server configuration files to the
repository. Rotate any password that was previously stored in source code.
Use a separate database user with only the permissions required by LABO.

Testing
-------

Check the PHP file syntax from the LABO directory:

	php -l core/connect_db.php

Then test the application through the web server. A missing variable or
failed connection returns a generic error to the visitor; the event is
written to logs/database.log. Native PHP errors go to logs/php_errors.log.
