<?php
// PERSON: a human being (worker, child, guardian...), apart from the account used to log in (table users, unchanged)
//   person.user_id -> users.id: the account of the person, if he has one (one account for one person at most)
//   columns ending with _enc: encrypted (inc/crypto_functions.php, key LABO_ENC_KEY); views of the module written
//   in the audit log (inc/audit_functions.php: a table with encrypted columns is sensitive)
//   erased_on: right to be forgotten, date the personal data was erased (the line stays for the links)
// installed by the first setup (account/inc/first_setup.php) and maintenance/upgrade_person_audit.php
// readme: "Person"
require_once __DIR__ . '/audit_functions.php';

const LABO_PERSON_TABLE = 'person';
// columns of the person table after the base columns (same as the table base, account/inc/first_setup.php)
const LABO_PERSON_COLUMNS = '
	lastname VARCHAR(100) NULL DEFAULT NULL,
	firstname VARCHAR(100) NULL DEFAULT NULL,
	gender VARCHAR(10) NULL DEFAULT NULL,
	birth_date_enc TEXT NULL,
	email_private_enc TEXT NULL,
	phone_home_enc TEXT NULL,
	phone_mobile_enc TEXT NULL,
	street_enc TEXT NULL,
	postcode VARCHAR(10) NULL DEFAULT NULL,
	city VARCHAR(100) NULL DEFAULT NULL,
	user_id INT(11) NULL DEFAULT NULL,
	erased_on DATETIME NULL DEFAULT NULL,
';

// $base_columns: LABO_BASE_COLUMNS (account/inc/first_setup.php)
function labo_person_table_sql ($base_columns) {
	return 'CREATE TABLE IF NOT EXISTS ' . LABO_PERSON_TABLE . ' (' . $base_columns . LABO_PERSON_COLUMNS . '
		PRIMARY KEY (id),
		UNIQUE KEY user_id (user_id),
		KEY lastname (lastname, firstname),
		CONSTRAINT person_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
}

// display of the module person
function labo_person_display () {
	$l = function ($en, $fr, $de) { return array('en' => $en, 'fr' => $fr, 'de' => $de); };
	$entries = array(
		array('column_name' => 'lastname', 'label' => $l('Last name', 'Nom', 'Name'), 'phone' => true,
			'input' => array('type' => 'text', 'attributes' => array('required' => ''))),
		array('column_name' => 'firstname', 'label' => $l('First name', 'Prénom', 'Vorname'), 'phone' => true, 'input' => array('type' => 'text')),
		array('column_name' => 'gender', 'label' => $l('Gender', 'Genre', 'Geschlecht'), 'input' => array('type' => 'select', 'options' => array(
			'0' => array('value' => '', 'text' => ''),
			'1' => array('value' => 'f', 'text' => $l('Female', 'Féminin', 'Weiblich')),
			'2' => array('value' => 'm', 'text' => $l('Male', 'Masculin', 'Männlich')),
			'3' => array('value' => 'x', 'text' => $l('Other', 'Autre', 'Divers'))
		))),
		array('column_name' => 'birth_date_enc', 'label' => $l('Birth date', 'Date de naissance', 'Geburtsdatum'),
			'input' => array('type' => 'text', 'width' => '8em', 'attributes' => array('placeholder' => 'dd.mm.yyyy'))),
		array('column_name' => 'email_private_enc', 'label' => $l('Private e-mail', 'E-mail privé', 'Private E-Mail'), 'input' => array('type' => 'text')),
		array('column_name' => 'phone_home_enc', 'label' => $l('Home phone', 'Tél. fixe', 'Tel. Festnetz'), 'input' => array('type' => 'tel')),
		array('column_name' => 'phone_mobile_enc', 'label' => $l('Mobile phone', 'Tél. mobile', 'Tel. Mobil'), 'input' => array('type' => 'tel')),
		array('column_name' => 'street_enc', 'label' => $l('Street', 'Rue', 'Strasse'), 'input' => array('type' => 'text')),
		array('column_name' => 'postcode', 'label' => $l('Postcode', 'NPA', 'PLZ'), 'input' => array('type' => 'text', 'width' => '5em')),
		array('column_name' => 'city', 'label' => $l('City', 'Commune', 'Gemeinde'), 'input' => array('type' => 'text')),
		array('column_name' => 'user_id', 'label' => $l('Account', 'Compte', 'Konto'), 'input' => array('type' => 'db_selector',
			'table' => 'users', 'value_on' => 'id', 'option_text_on' => 'username', 'order' => 'username ASC', 'null_allowed' => '')),
		array('column_name' => 'erased_on', 'label' => $l('Erased on', 'Effacé le', 'Gelöscht am'), 'input' => array('type' => 'display'))
	);
	$display = array();
	foreach ($entries as $i => $entry) {
		$display[(string) ($i + 1)] = $entry;
	}
	return $display;
}

// generator line of the module person (super-admins; other roles: rights given in LABO)
function labo_person_generator_line () {
	require_once __DIR__ . '/../modules/inc/plugin_install.php'; // LABO_PLUGIN_ROW_DEFAULTS
	return array_merge(LABO_PLUGIN_ROW_DEFAULTS, array(
		'text_id' => 'person', 'can_not_be_deleted' => 1,
		'title' => '{"en":"Persons","fr":"Personnes","de":"Personen"}', 'icon' => 'person',
		'table_name' => LABO_PERSON_TABLE, 'user_type' => 'sa', 'form' => 'table', 'section' => 1, 'position_in_section' => 1,
		'request_select' => '*', 'request_order' => 'lastname ASC, firstname ASC',
		'display' => json_encode(labo_person_display(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
		'can_edit' => 1, 'can_add' => 1, 'can_delete' => 2, 'can_filter' => 1
	));
}

// page_with_modules: page of the module
const LABO_PERSON_PAGE = array('slug' => 'person', 'title' => '{"en":"Persons","fr":"Personnes","de":"Personen"}', 'icon' => 'person', 'tab_order' => 100);

// installs audit_log, person and the module person (first setup, maintenance/upgrade_person_audit.php; safe to run again)
// $page_mode: null = mode of the installation; returns what was done: array of texts
function labo_person_audit_install ($db, $base_columns, $dry_run = false, $page_mode = null) {
	require_once __DIR__ . '/../modules/inc/plugin_install.php'; // labo_plugin_table_columns
	$page_mode = $page_mode === null ? labo_page_mode() : $page_mode;
	$done = array();
	$exists = function ($table) use ($db) {
		$d = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
		$d->execute(array('t' => $table));
		return (int) $d->fetchColumn() > 0;
	};

	foreach (array(LABO_AUDIT_TABLE => labo_audit_table_sql(), LABO_PERSON_TABLE => labo_person_table_sql($base_columns)) as $table => $sql) {
		if ($exists($table)) {
			$done[] = 'table ' . $table . ': already there';
		} else {
			$done[] = 'table ' . $table . ': ' . ($dry_run ? 'would be created' : 'created');
			if (!$dry_run) {
				$db->exec($sql);
			}
		}
	}
	labo_audit_table_exists($db, true);

	$id = $db->query('SELECT id FROM generator WHERE text_id = "person" ORDER BY id LIMIT 1')->fetchColumn();
	if ($id === false) {
		$done[] = 'generator line Persons: ' . ($dry_run ? 'would be added' : 'added');
		if (!$dry_run) {
			$line = array_intersect_key(labo_person_generator_line(), array_flip(labo_plugin_table_columns($db, 'generator')));
			$keys = array_keys($line);
			$db->prepare('INSERT INTO generator (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')')->execute($line);
			$id = $db->lastInsertId();
		}
	} else {
		$done[] = 'generator line Persons: already there';
	}
	if (!$page_mode) {
		return $done;
	}
	$page_id = $db->query('SELECT id FROM pages WHERE slug = "' . LABO_PERSON_PAGE['slug'] . '"')->fetchColumn();
	if ($page_id === false) {
		$done[] = 'page Persons: ' . ($dry_run ? 'would be added' : 'added');
		if (!$dry_run) {
			$page = array_intersect_key(LABO_PERSON_PAGE + array('can_not_be_deleted' => 1, 'enabled' => 1), array_flip(labo_plugin_table_columns($db, 'pages')));
			$keys = array_keys($page);
			$db->prepare('INSERT INTO pages (' . implode(', ', $keys) . ') VALUES (:' . implode(', :', $keys) . ')')->execute($page);
			$page_id = $db->lastInsertId();
		}
	} else {
		$done[] = 'page Persons: already there';
	}
	$role_id = $db->query('SELECT id FROM roles WHERE role_short_name = "sa"')->fetchColumn();
	if ($role_id === false) {
		$done[] = 'role sa not found: give the rights of the module in LABO';
	} else if (!$dry_run) {
		$db->prepare('INSERT IGNORE INTO page_modules (page_id, generator_id, position) VALUES (:p, :g, 1)')->execute(array('p' => $page_id, 'g' => $id));
		$db->prepare('INSERT IGNORE INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete) VALUES (:r, :g, 1, 1, 1, 1)')->execute(array('r' => $role_id, 'g' => $id));
		$done[] = 'module on the page, rights of sa: ok';
	}
	return $done;
}
