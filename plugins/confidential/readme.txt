Plugin confidential
===================

One field of one row seen only by the roles and users chosen. Example: the
address of a mother known only by the administration; the others see
"🔒 restricted" in its place.

Installation
------------

Module "Plugins" (super-admins): plan of the plugin confidential, Install.
- tables confidential_holder (users with the pass) and confidential_field
  (the restricted fields);
- page Confidential (page_with_modules, bottom of the menu): Holders of the
  confidential pass (add or remove a holder) and Restricted fields (list, read
  only). Rights for the super-admins.

Use
---

- A super-admin gives the pass: page Confidential, Holders, add the user
  (written in the audit log, like every change).
- A holder sees a lock on the field under the mouse (or right click on the
  field): "Who can see this field?", the roles, then the users (with a
  filter), checkboxes. Save: only the roles and users checked see the field.
  Remove the restriction: everybody sees it again (the restriction is deleted
  logically, its history stays).
- Who always sees every field: the super-admins and the holders of the pass.
  A restricted field they see has a red edge on its left.
- The others see "🔒 restricted": read only, never sent back when the row is
  saved, never written by them (the value stays as it is).
- The restriction belongs to the stored field (table, row, column): the
  street of a person is restricted in every module that shows it (Persons, the
  guardians of each child...), when the module gives the source of its joined
  columns ("source" in display, readme of the project "Field access").
- A "see as" preview shows what the user previewed sees.

Limits
------

- Lists that name rows (choices of a db_selector, the search of the top bar,
  the titles of other tables) are not filtered: restrict addresses, phones,
  dates, notes; restricting a last name hides the field, not the name in the
  lists that show it.
- The content history of the Audit log tab (super-admins) shows the values.
- A module filtered on a restricted field doesn't show the row to a user who
  can't see the field.

Files
-----

generator_rows.json (tables, modules, page), confidential_functions.php,
field_access.php (answer to the core, modules/inc/field_access.php),
plugin_from_labo_swap.php (get / save of a restriction, holders only, with a
token), scripts.php (lock and window, holders only), .htaccess (folder closed
to the web).
