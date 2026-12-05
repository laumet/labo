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

Planned (not built yet)
-----------------------

Tables, all with the base columns:
- structure: school_year (label, start, end, current), school_site,
  school_class (name, site, year, language de / fr / bilingual),
  school_function (teacher, assistant, educator, psychologist..., text per
  language);
- staff: school_staff (1 per person: visa, professional e-mail and phone,
  language, culture, arrival date, charter signed on, extract of the criminal
  record: only the date checked and the date it is valid until),
  school_position (site, function, % of the post; an open post is a post
  without current engagement, computed), school_engagement (staff, post,
  start, end = fixed term, salary_class_enc, contract status, %),
  school_assignment (staff x class x year: lessons, class teacher %, hours
  with children, hours without, EJC hours, meetings);
- the totals and percentages are computed (view school_workload_v), never
  stored;
- children and families: school_child (person), school_enrolment (child x
  class x year), school_guardian (child <-> person: relation, parental
  authority, contact order; a parent who is also a teacher stays one person);
- very sensitive, in their own tables and modules only: school_psych_record
  (child, author, date, content_enc: psychologists only), school_family_note
  (content_enc: direction and psychologists);
- bus (routes, drivers, stops): later, if needed.

Rights (rows: request_where of the modules; columns: "roles" in display):
- direction: everything except the content of the psychological records;
- secretariat: persons, children, guardians, enrolments, staff contacts; not
  the salary, the extract, the psychological records and family notes;
- HR: staff, posts, engagements (salary class), charter, extract;
- teacher, assistant, educator: the children and guardian contacts of their
  classes (school_assignment of their person, current year); their own
  workload, read only;
- psychologist: psychological records and family notes;
- parents (if they get an account later): their children only.

Open questions: Kultur / culture (what it holds), the column Enseignant·e,
the EJC formulas, who sees the salary class, do parents log in, scope of the
psychologist (children of their sites or assigned cases).
