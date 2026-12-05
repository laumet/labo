Plugin school
=============

People of a school (staff, children, guardians) with their sensitive data.
Built on the protections of the core of the application (readme.txt of the
project): scope on writes ("Scope of the writes"), encryption of the _enc
columns ("Encryption"), audit log, content history, columns per role and
ROLE=> values ("Columns per role").

Files: generator_rows.json (tables and modules of the plugin), this readme.

Installation
------------

Module "Plugins" (super-admins): the plan of the plugin school, Install.
- the table person is created with its keys (user_id unique, foreign key to
  users, index on the names); an existing table person is kept as it is;
- the module "Persons" (text_id person) is added. An installation made before
  the plugin already has this module as a line of the application: Install
  takes it over ("will be taken over by the plugin"), then updates it like
  a line of the plugin. Its page and its rights are kept;
- the school_* tables (with their keys) and their 13 modules are added;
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
