Plugin school
=============

People of a school (staff, children, guardians) with their sensitive data.
Built on the protections of the core of the application (readme.txt of the
project): scope on writes ("Scope of the writes"), encryption of the _enc
columns ("Encryption"), audit log, content history, columns per role and
ROLE=> values ("Columns per role").

Files: generator_rows.json (tables, modules and pages of the plugin), search.php
(search of the top bar), directory.php, page_persons.php, page_schedule_*.php,
schedule_functions.php, schedule.css, schedule.js, scripts.php and
plugin_from_labo_swap.php (directory and schedule actions), save_*.php (save
actions of the modules showing two tables), .htaccess (folder closed to the
web), this readme.

Installation
------------

Module "Plugins" (super-admins): the plan of the plugin school, Install.
- the table person is created with its keys (user_id unique, foreign key to
  users, index on the names); an existing table person is kept as it is;
- the module "Persons" (text_id person) is added. An installation made before
  the plugin already has this module as a line of the application: Install
  takes it over ("will be taken over by the plugin"), then updates it like
  a line of the plugin. Its page and its rights are kept;
- the school_* tables (with their keys), their modules and the pages
  Students, Educational team, School settings and Persons are added;
- the recurring lesson periods, lessons, student schedules and Schedule page are
  added;
- page_with_modules: put a new module on a page and give its rights on the
  page "Modules and rights".

Person
------

The table person holds the human beings (worker, child, guardian...), apart
from the accounts (table users, unchanged):
- clear: lastname, firstname, gender (f, m, x), postcode, city (searched,
  sorted and joined in SQL: an encrypted column can't be);
- encrypted: birth_date_enc, email_private_enc, phone_home_enc,
  phone_mobile_enc, street_enc;
- user_id: the account of the person, if there is one (unique: one person for
  one account; foreign key to users, set to NULL if the account is deleted).
  The account of the logged-in user gives their person:
	SELECT id FROM person WHERE user_id = :me   {"me": "SESSION=>user|id"}
- erased_on: right to be forgotten, date the personal data was erased (the
  line stays, for the links of other tables). To erase: blank the personal
  columns, set erased_on, and remove the content history of the row
  (labo_history_erase_row, inc/history_functions.php). Script to come.
Module "Persons": super-admins, logical delete; the other roles get their
rights in the application. Its views are written in the audit log (a table
with encrypted columns is sensitive).

School tables and modules
-------------------------

All with the base columns; one module per table (super-admins, logical delete,
labels in en / fr / de); foreign keys RESTRICT: a line still used can't be
deleted. Dates: input "date" (date picker of the browser, saved YYYY-MM-DD).
- structure: school_year (label unique, start_date, end_date, is_current),
  school_site (name unique, street, postcode, city), school_function (code
  unique, name: text per language, e.g. teacher, assistant, educator,
  psychologist), school_class (name, year, site, language de / fr /
  bilingual; name unique in a year);
- staff: school_staff (one per person: visa unique, professional e-mail and
  phone, language, arrival date, charter signed on, extract of the criminal
  record: only the date checked and the date it is valid until,
  culture_responsible: yes / no, responsible of the culture domain, receives
  its information),
  school_qualification (staff, kind training / diploma, title, institution,
  date): replaces the column Enseignant·e / Lehrperson of the sheet,
  school_position (label, site, function, % of the post; an open post is a
  post without current engagement, to compute),
  school_engagement (staff, post, start, end: fixed term, empty: permanent,
  %, salary_class_enc, contract sent / signed / filed, and the workload:
  lessons, class teacher %, hours with the children, hours without the
  children, EJC hours, meeting hours),
  school_assignment (staff x class x function, unique: who works in which
  class, the scope of the teachers; the year is the one of the class; no
  hours);
- children and families: school_child (one per person, entry, leaving),
  school_enrolment (child x class, unique), school_guardian (child x person,
  unique: relation, parental authority, contact order; a parent who is also
  a teacher stays one person);
- school_child_staff (child x staff x function, e.g. psychologist, from,
  until): who works with a child; no psychological content stored.
Not built: the totals and percentages of an engagement (Nb leçons %, Total
en %, Total coll. socio-péd. h, Pourcentage coll. classe %, Total EJC h, EJC
pourcentage %, Total coll. et EJC %, Total tout %): computed, never stored,
formulas to give; bus (routes, drivers, stops): later, if needed.

Pages
-----

Created by Install (page_with_modules) with the rights of the super-admins;
give the other roles theirs on the page "Modules and rights". A page already
there (same slug) is kept as it is.
In the menu:
- Persons (persons): the directory of the persons (module school_persons);
- Date of the content (button next to "see as"): every school module follows
  it (request_where with "VIEW_DATE=>"): children by entry / leaving date,
  classes, enrolments and assignments by the dates of the school year,
  engagements, adult referents, staff (arrival), qualifications (obtained),
  guardians (child at school), comments (written before the date); years,
  sites, functions and posts always shown. Classes opens on the year of the date.
  A person or a row of another date can be added (VIEW_DATE_ALL=>): e.g. a
  child who arrives next year, added today, is saved and shown from his entry
  date; the search of the Classes page finds the children of the class's year.
- Classes (classes): the classes of a school year (module school_classes,
  page_classes.php, classes_functions.php, classes.js); a class or "Add a
  class" opens three columns: identity (name, site and its address), the
  educational team (school_assignment, with the function) and the children
  (school_enrolment), each with a search field in its title to add someone.
  Rights of the module: edit (name, site, function), add (class, member),
  delete (class without members, member removed = logical delete);
- Bottom menu, School administration (school_settings): the daily timetable,
  years, sites, classes, functions, posts, enrolments, and the plain modules
  children and staff (guardians are edited on each pupil's page, module
  school_student_guardians).
- Schedule (schedule): a site, then a selector (teachers, students) and the
  classes beside it; the lessons of the schedule chosen (text, class, students,
  teachers) and the presence of a student (see Schedule below).
Not in the menu (tab_order below 0), opened over the directory or by the
search, for one person:
- Students (students): Identity, Parents and legal guardians, Adult
  referents, Comments; in sections ("display": "2|first":
  Identity open, the others show their title line and are loaded when
  opened);
- Educational team (educational_team): Identity, Training and diplomas,
  Engagements, Class assignments;
- Persons (person): the module Persons, super-admins only (erasing a
  person, duplicates).
Only the super-admins have the module Persons: everything the other users
need is edited on Students and Educational team.
An installation made before the directory: Install adds the module and the
page Persons (persons); set the tab_order of the pages students,
educational_team and person below 0 (e.g. -20, -21, -31) in the module Pages,
choose "Sections, the first open" in the display of the page students,
and give the roles the module "Persons" (school_persons) on "Modules and
rights".

Schedule
--------

The Schedule page is recurring weekly, not a calendar of dated attendance.
The bottom-menu page "School administration" contains the school settings
(including sites) and the daily timetable. The daily timetable module is for
administrators (role "ad") and super-admins, subject to module rights. It
defines one daily template per school site; edits are synchronized across
Monday to Friday, so the administrator does not have to enter the same times
five times. On the first opening for a site with no schedule history, the
plugin creates this template: 15 minutes before lessons, eight 45-minute
lessons starting at 08:00, four 5-minute breaks, two 15-minute breaks,
15 minutes after the morning lessons, a 105-minute meal break, and 15 minutes
after school. Blocks on the same day and site cannot overlap. The schedule
type and template-slot columns are added automatically the first time a
schedule page is opened; existing periods remain lessons. On an existing
page-with-modules installation, opening the existing Daily timetable entry
once moves its admin module into School administration; reload the app to see
the combined bottom-menu page. Removing a block leaves its history in place.

Teachers use the role code "te" (the plugin does not create that role). Link
the teacher's user account to their person, create their staff record and
assign them to classes in the current school year.

The Schedule page (module school_schedule_teacher, file page_schedule_teacher.php,
schedule.js, plugin_from_labo_swap.php: schedule_get, schedule_lesson_save,
schedule_lesson_delete, schedule_teacher_toggle): a site, then a selector
(teachers, students of the teacher's classes) with the classes of the site
beside it. Blank until a schedule is chosen. A schedule shows one row per block
of the daily template and one column per weekday.
- A lesson is in one lesson period: a text (255 characters), a class (optional),
  one or more students and one or more teachers (tables school_lesson,
  school_lesson_student, school_lesson_teacher; a link removed is a logical
  delete). "Remove lesson" is a logical delete of the lesson.
- An empty lesson cell has an edit button at its bottom right (no text, no
  time). A lesson already in a cell has its own edit button, at the bottom right
  of the lesson. Both open the splash of a field (modules/js/field_opener.js,
  classes lab_opener_*, movable by its title bar; schedule.js openEditor) with
  all the content of the lesson: the text (255 characters), the class (the class
  of the schedule, or the classes of the student or teacher), and checkboxes of
  the teachers and of the students of that class. The class members come from
  the lists of the scope (school_schedule_members): a member outside the lists is
  not sent to the browser. Ctrl+Enter or the validate icon saves; Escape or the
  close icon leaves the lesson as it was.
- A class, a student or a teacher shows the lessons linked to it; a student or
  a teacher also shows the lessons of their class of the current year, read only
  there ("From the class").
- Rights (the super-admin edits everything): a teacher edits the schedule of
  their own (teacher), of a class they are assigned to, and of a student of their
  classes. A lesson is saved from the schedule being edited and must stay linked
  to it. The students and teachers offered are those of the site (students: those
  of the teacher's classes); a student or teacher already on a lesson stays there
  even when outside these lists. A write needs the module's edit and add rights;
  a removal needs the same rights (the module has no delete right).
- Presence: on a lesson block of a student's schedule, the button "at school /
  not scheduled" is the weekly presence of the student (school_child_schedule);
  it is not the lesson and is unchanged.

The standard Schedule page shows the daily template across the weekdays.
Presence is a weekly student-specific record, not a record of actual daily
attendance.

In page_with_modules mode, grant the "ad" role view, edit, add and delete
rights for "School administration" (school_schedule_admin), and grant the
"te" role view, edit and add rights for "Student schedule"
(school_schedule_teacher) in Modules and rights. The Schedule page is created
by the plugin update; if it already exists, add the modules to it and set
those rights manually. The "te" role is not created by this plugin. Install
(super-admins) adds the three lesson tables.

Directory of the persons
------------------------

Page Persons (module school_persons, file page_persons.php): three boxes that
open and close (remembered for the session), one square per person (LAST
NAME, first name), and a select with all of them:
- Students: the children of the module Identity of Students (else Children);
- Educational team: the staff of the module Identity of the team (else Staff);
- Externs: the guardians of the module Parents and legal guardians (else
  Guardians) and the persons of the module Persons; never a child or a staff
  member.
A box is shown only if the user has one of its modules; the persons are those
of the scope of the module (request_where; labo_scope_ids, one query per
module). Names only are sent with the page.
A square or the select opens the page of the person in a splash over the
directory (readme of the project, "Page in a splash"): plugin_job
open_person (plugin_from_labo_swap.php) gives the page and its filters, the
same as the search, checked by the core (module of the user, row in its
scope). The splash can be reduced to the dock at the bottom of the screen and
opened again; several persons can be open. A guardian opens the page Students
of their child, tab Parents and legal guardians, with their own name.

Modules showing two tables, one save and one transaction:
- Identity of the students (school_student_identity, table person joined to
  school_child): the person fields, entry and leaving dates, the class (read
  only: last enrolment). The dates are written in school_child by their
  "source" with a link (readme of the project "Modules writing several
  tables"): a new person always gets their child line; a delete (if the
  module allows it) deletes the child line, never the person. Erasing:
  Persons;
- Identity of the team (school_team_identity, person joined to school_staff):
  the person fields and the staff fields, written the same way in
  school_staff (a new person always gets their staff line);
- Parents and legal guardians (school_student_guardians, school_guardian with
  the person of the guardian): new link without a guardian chosen => a new
  person (a last name is needed); an existing guardian chosen (the parent of a
  sibling) => the link only; changing a link updates the person of the
  guardian (a parent of two children: changed once for both). The list of
  existing guardians shows only people who are already guardians;
  save_student_guardian.php;
- Comments (school_student_comments, table school_child_comment: child,
  comment_enc, author_user_id): everyone with the module adds comments; the
  author (logged-in user) and the date are written by the server; only the
  author can change a comment; no delete; newest first;
  save_student_comment.php.

Duplicate warning (duplicates.php, readme of the project "Duplicate warning"):
a new person (Persons, Identity, a new guardian) with the last and first name
of an existing person (case and accents ignored) is not saved at once: the
user sees who exists (birth date, pupil and class, staff and visa, guardian
of ...) and saves anyway or cancels. A child entered twice can then be removed
by a super-admin with "delete as an entry error" (the person, the child line,
the links, the guardians created with it and used by no one else).
On a page opened by the search, a new guardian, referent or comment gets the
child of the page.
The joined columns give their source ("source" in display): with the plugin
confidential, the address of a guardian restricted in Persons is restricted in
the guardians of each child too.

Search of the top bar
---------------------

search.php (readme of the project, "Search of the top bar"): persons by last
name and first name, the staff also by visa; one result per role:
- child (with their last class): the page Students (module Identity; else
  the page with the module Children), filtered on the child;
- staff: the page Educational team (module Identity; else the module Staff),
  filtered on the staff member;
- guardian ("Guardian of ..."): the page Students of the child, tab Parents
  and legal guardians;
- a person without these roles: the module Persons.
The page of the person opens in a splash (the pages of a person are not in
the menu), as from the directory. An erased person (erased_on) is never
found.

Rights (rows: request_where of the modules; columns: "roles" in display):
- direction: everything;
- secretariat: persons, children, guardians, enrolments, staff contacts; not
  the engagements (salary class), the extract;
- HR: staff, qualifications, posts, engagements, charter, extract;
- who sees the salary class (in school_engagement): decided later;
- teacher, assistant, educator: the children and guardian contacts of their
  classes (school_assignment of their person, current year); their own
  engagements, read only;
- psychologist: the children they are linked to (school_child_staff);
- parents and children may log in later (an account linked to their person,
  person.user_id): parents their children only (school_guardian), a child
  their own data; nothing to build now, the model allows it.

Decisions (2026-12-05):
- Kultur / culture: a checkbox of the staff member (culture_responsible);
- column Enseignant·e / Lehrperson: removed, qualifications (training,
  diplomas) instead;
- EJC and all the workload columns: belong to the engagement, not to the
  class assignment;
- salary class: in the engagement, who sees it decided later;
- parents and children: may log in later;
- psychologists: only linked to children (who works with the child).

Still open: the formulas of the totals of an engagement (how many lessons or
hours make 100 %, how the totals add up).
