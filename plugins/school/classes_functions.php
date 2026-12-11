<?php
// CLASSES, plugin school (page Classes, module school_classes, page_classes.php, classes.js): the classes of a school
// year in a list; a class (or "add a class") opens a tool in three columns:
//   identity => name, site (select) and the address of the site (shown, not written)
//   team     => the staff of the class (school_assignment, with their function); a search field in the title adds one
//   children => the children of the class (school_enrolment); a search field in the title adds one
// Requests: to_do = plugin_job, plugin = school, plugin_job = classes_* (plugin_from_labo_swap.php). Rights: those of the
// module school_classes for the user (session authorizations): view to read, edit to change a class or a function, add
// to create a class or add a member, delete to delete a class or remove a member. Writes: labo_save_related and
// labo_audit_write (audit log and content history, with the module); a member removed is a logical delete, added again
// the same row comes back (unique keys child + class, staff + class + function). Date of the content (labo_view_date):
// the year of the date shown first, the children found are those at school during the year of the class (e.g. a child
// who arrives next year, added to a class of next year while the content is of today), a past date is read only.

const SCHOOL_CLASSES_MODULE = 'school_classes';
const SCHOOL_CLASSES_SEARCH_LIMIT = 15;

function school_classes_module_id ($db) {
	$d = $db->prepare('SELECT id FROM generator WHERE text_id = :t AND source_plugin = "school" AND logical_delete = 0 LIMIT 1');
	$d->execute(array('t' => SCHOOL_CLASSES_MODULE));
	$id = $d->fetchColumn();
	return $id === false ? null : (int) $id;
}

// rights of the user for the module: array(view, edit, add, delete), all false if he doesn't have it
function school_classes_rights ($db) {
	$id = school_classes_module_id($db);
	$r = $id !== null && isset($_SESSION['authorized'][$id]) && is_array($_SESSION['authorized'][$id]) ? $_SESSION['authorized'][$id] : null;
	// a past view date is read only (inc/basis_functions.php labo_view_date)
	$write = $r !== null && !labo_view_date_read_only();
	return array(
		'view' => $r !== null,
		'edit' => $write && !empty($r['can_edit']),
		'add' => $write && !empty($r['can_add']),
		'delete' => $write && !empty($r['can_delete'])
	);
}

function school_classes_years ($db) {
	return $db->query('SELECT id, label, is_current, start_date, end_date FROM school_year WHERE logical_delete = 0 ORDER BY start_date DESC, label DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
}

// year shown first: the one of the view date (labo_view_date), else the current one, else the first
function school_classes_default_year (array $years) {
	$date = labo_view_date();
	foreach ($years as $y) {
		if ($y['start_date'] !== null && $y['end_date'] !== null && $y['start_date'] <= $date && $y['end_date'] >= $date) {
			return (int) $y['id'];
		}
	}
	foreach ($years as $y) {
		if ((int) $y['is_current'] === 1) {
			return (int) $y['id'];
		}
	}
	return count($years) > 0 ? (int) $years[0]['id'] : 0;
}

// sites with their address (one line)
function school_classes_sites ($db) {
	$sites = array();
	foreach ($db->query('SELECT id, name, street, postcode, city FROM school_site WHERE logical_delete = 0 ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC) as $s) {
		$sites[] = array('id' => (int) $s['id'], 'name' => (string) $s['name'],
			'address' => trim(implode(', ', array_filter(array(trim((string) $s['street']), trim($s['postcode'] . ' ' . $s['city'])), 'strlen'))));
	}
	return $sites;
}

function school_classes_functions ($db) {
	$out = array();
	foreach ($db->query('SELECT id, code, name FROM school_function WHERE logical_delete = 0 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $f) {
		$out[] = array('id' => (int) $f['id'], 'code' => (string) $f['code'], 'name' => labo_text((string) $f['name']));
	}
	return $out;
}

// classes of a year with their site and the number of members
function school_classes_list ($db, $year_id) {
	$d = $db->prepare('SELECT c.id, c.name, s.name AS site,
			(SELECT COUNT(*) FROM school_assignment a JOIN school_staff st ON st.id = a.staff_id AND st.logical_delete = 0
				WHERE a.class_id = c.id AND a.logical_delete = 0) AS team,
			(SELECT COUNT(*) FROM school_enrolment e JOIN school_child ch ON ch.id = e.child_id AND ch.logical_delete = 0
				WHERE e.class_id = c.id AND e.logical_delete = 0) AS children
		FROM school_class c LEFT JOIN school_site s ON s.id = c.site_id
		WHERE c.year_id = :y AND c.logical_delete = 0 ORDER BY c.name, c.id');
	$d->execute(array('y' => $year_id));
	return array_map(function ($c) {
		return array('id' => (int) $c['id'], 'name' => (string) $c['name'], 'site' => (string) $c['site'], 'team' => (int) $c['team'], 'children' => (int) $c['children']);
	}, $d->fetchAll(PDO::FETCH_ASSOC));
}

function school_classes_row ($db, $class_id) {
	$d = $db->prepare('SELECT id, name, site_id, year_id FROM school_class WHERE id = :id AND logical_delete = 0');
	$d->execute(array('id' => $class_id));
	return $d->fetch(PDO::FETCH_ASSOC) ?: null;
}

function school_classes_team ($db, $class_id) {
	$d = $db->prepare('SELECT a.id, a.staff_id, a.function_id, p.lastname, p.firstname, st.visa
		FROM school_assignment a JOIN school_staff st ON st.id = a.staff_id AND st.logical_delete = 0
			JOIN person p ON p.id = st.person_id AND p.logical_delete = 0 AND p.erased_on IS NULL
		WHERE a.class_id = :c AND a.logical_delete = 0 ORDER BY a.function_id IS NULL, a.function_id, p.lastname, p.firstname, a.id');
	$d->execute(array('c' => $class_id));
	return array_map(function ($r) {
		return array('id' => (int) $r['id'], 'staff_id' => (int) $r['staff_id'], 'function_id' => $r['function_id'] === null ? null : (int) $r['function_id'],
			'name' => trim($r['lastname'] . ' ' . $r['firstname']), 'visa' => (string) $r['visa']);
	}, $d->fetchAll(PDO::FETCH_ASSOC));
}

// children of the class; other: their other classes of the same year
function school_classes_children ($db, $class_id, $year_id) {
	$d = $db->prepare('SELECT e.id, e.child_id, p.lastname, p.firstname,
			(SELECT GROUP_CONCAT(c2.name ORDER BY c2.name SEPARATOR ", ") FROM school_enrolment e2 JOIN school_class c2 ON c2.id = e2.class_id AND c2.logical_delete = 0
				WHERE e2.child_id = e.child_id AND e2.logical_delete = 0 AND c2.year_id = :y AND c2.id <> e.class_id) AS other
		FROM school_enrolment e JOIN school_child ch ON ch.id = e.child_id AND ch.logical_delete = 0
			JOIN person p ON p.id = ch.person_id AND p.logical_delete = 0 AND p.erased_on IS NULL
		WHERE e.class_id = :c AND e.logical_delete = 0 ORDER BY p.lastname, p.firstname, e.id');
	$d->execute(array('c' => $class_id, 'y' => $year_id));
	return array_map(function ($r) {
		return array('id' => (int) $r['id'], 'child_id' => (int) $r['child_id'], 'name' => trim($r['lastname'] . ' ' . $r['firstname']), 'other' => (string) $r['other']);
	}, $d->fetchAll(PDO::FETCH_ASSOC));
}

// the class with its members
function school_classes_detail ($db, $class_id) {
	$c = school_classes_row($db, $class_id);
	if ($c === null) {
		return null;
	}
	return array('id' => (int) $c['id'], 'name' => (string) $c['name'], 'site_id' => $c['site_id'] === null ? null : (int) $c['site_id'],
		'year_id' => (int) $c['year_id'], 'team' => school_classes_team($db, $class_id), 'children' => school_classes_children($db, $class_id, (int) $c['year_id']));
}

// SQL condition: every word in the last name, the first name (or the visa); placeholders w0_0...
function school_classes_words_where ($q, array $columns, array &$values) {
	$words = preg_split('/\s+/u', trim((string) $q), -1, PREG_SPLIT_NO_EMPTY);
	$words = array_slice($words, 0, 5);
	if (count($words) === 0) {
		return null;
	}
	$and = array();
	foreach ($words as $i => $w) {
		$or = array();
		foreach ($columns as $j => $c) {
			$values['w' . $i . '_' . $j] = '%' . addcslashes(mb_substr($w, 0, 50), '%_\\') . '%';
			$or[] = $c . ' LIKE :w' . $i . '_' . $j;
		}
		$and[] = '(' . implode(' OR ', $or) . ')';
	}
	return implode(' AND ', $and);
}

// search of a staff member or a child to add: id, name, detail (visa, or classes of the year), in (already in the class)
function school_classes_search ($db, $kind, $q, array $class) {
	$values = array('c' => (int) $class['id']);
	if ($kind === 'staff') {
		$where = school_classes_words_where($q, array('p.lastname', 'p.firstname', 'st.visa'), $values);
		if ($where === null) {
			return array();
		}
		$d = $db->prepare('SELECT st.id, p.lastname, p.firstname, st.visa,
				EXISTS (SELECT 1 FROM school_assignment a WHERE a.staff_id = st.id AND a.class_id = :c AND a.logical_delete = 0) AS in_class
			FROM school_staff st JOIN person p ON p.id = st.person_id AND p.logical_delete = 0 AND p.erased_on IS NULL
			WHERE st.logical_delete = 0 AND ' . $where . ' ORDER BY p.lastname, p.firstname LIMIT ' . SCHOOL_CLASSES_SEARCH_LIMIT);
		$d->execute($values);
		return array_map(function ($r) {
			return array('id' => (int) $r['id'], 'name' => trim($r['lastname'] . ' ' . $r['firstname']), 'detail' => (string) $r['visa'], 'in' => (bool) $r['in_class']);
		}, $d->fetchAll(PDO::FETCH_ASSOC));
	}
	$where = school_classes_words_where($q, array('p.lastname', 'p.firstname'), $values);
	if ($where === null) {
		return array();
	}
	$values['y'] = (int) $class['year_id'];
	// children at school during the year of the class (entry and leaving dates), e.g. those who arrive next year
	$values['ys'] = (int) $class['year_id'];
	$values['ye'] = (int) $class['year_id'];
	$d = $db->prepare('SELECT ch.id, p.lastname, p.firstname,
			(SELECT GROUP_CONCAT(c2.name ORDER BY c2.name SEPARATOR ", ") FROM school_enrolment e2 JOIN school_class c2 ON c2.id = e2.class_id AND c2.logical_delete = 0
				WHERE e2.child_id = ch.id AND e2.logical_delete = 0 AND c2.year_id = :y) AS classes,
			EXISTS (SELECT 1 FROM school_enrolment e WHERE e.child_id = ch.id AND e.class_id = :c AND e.logical_delete = 0) AS in_class
		FROM school_child ch JOIN person p ON p.id = ch.person_id AND p.logical_delete = 0 AND p.erased_on IS NULL
		WHERE ch.logical_delete = 0
			AND COALESCE(ch.entry_date, "1000-01-01") <= COALESCE((SELECT end_date FROM school_year WHERE id = :ye), "9999-12-31")
			AND COALESCE(ch.leaving_date, "9999-12-31") >= COALESCE((SELECT start_date FROM school_year WHERE id = :ys), "1000-01-01")
			AND ' . $where . ' ORDER BY p.lastname, p.firstname LIMIT ' . SCHOOL_CLASSES_SEARCH_LIMIT);
	$d->execute($values);
	return array_map(function ($r) {
		return array('id' => (int) $r['id'], 'name' => trim($r['lastname'] . ' ' . $r['firstname']), 'detail' => (string) $r['classes'], 'in' => (bool) $r['in_class']);
	}, $d->fetchAll(PDO::FETCH_ASSOC));
}

// REQUESTS ////////////////////////////////////////////////////////////////////////////////////////////////////////

function school_classes_reply (array $data) {
	$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
	exit($json === false ? 'ko-school.classes.error.generic' : 'ok-' . $json);
}

function school_classes_fail ($error) {
	exit('ko-school.classes.error.' . $error);
}

function school_classes_post_id ($name) {
	return isset($_POST[$name]) && is_string($_POST[$name]) && ctype_digit($_POST[$name]) && (int) $_POST[$name] > 0 ? (int) $_POST[$name] : null;
}

// one write with its audit line: labo_save_related in a transaction; the id, or the ko- text
function school_classes_save ($db, $table, $row_id, array $values, $module) {
	$db->beginTransaction();
	try {
		$id = labo_save_related($db, $table, $row_id, $values, $module);
		if (!is_int($id)) {
			$db->rollBack();
			labo_audit_release($db);
			return $id;
		}
		$db->commit();
		labo_audit_release($db);
		return $id;
	} catch (Throwable $e) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		labo_audit_release($db);
		throw $e;
	}
}

// logical delete (1) or restore (0) of a row, with its audit line
function school_classes_flag ($db, $table, $id, $deleted, $module) {
	return labo_audit_write($db, 'UPDATE ' . $table . ' SET logical_delete = :d WHERE id = :id', array('d' => $deleted ? 1 : 0, 'id' => $id),
		$deleted ? 'delete' : 'restore', array('generator_id' => $module, 'table' => $table, 'row_id' => $id, 'columns' => array('logical_delete')));
}

// the class posted, or the request fails
function school_classes_posted_class ($db) {
	$id = school_classes_post_id('class_id');
	$class = $id !== null ? school_classes_row($db, $id) : null;
	if ($class === null) {
		school_classes_fail('not_found');
	}
	return $class;
}

function school_classes_job ($db, $job) {
	$rights = school_classes_rights($db);
	$module = school_classes_module_id($db);
	if (!$rights['view'] || $module === null) {
		school_classes_fail('access');
	}
	try {
		switch ($job) {
			case 'classes_list':
				$year = school_classes_post_id('year_id');
				if ($year === null) {
					school_classes_fail('invalid');
				}
				school_classes_reply(array('classes' => school_classes_list($db, $year)));
				break;
			case 'classes_get':
				school_classes_reply(array('class' => school_classes_detail($db, (int) school_classes_posted_class($db)['id'])));
				break;
			case 'classes_save':
				$id = school_classes_post_id('class_id');
				if (!$rights[$id === null ? 'add' : 'edit']) {
					school_classes_fail('access');
				}
				$name = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
				$site = school_classes_post_id('site_id');
				if ($name === '' || mb_strlen($name) > 50 || $site === null) {
					school_classes_fail('name_site');
				}
				$d = $db->prepare('SELECT COUNT(*) FROM school_site WHERE id = :id AND logical_delete = 0');
				$d->execute(array('id' => $site));
				if ((int) $d->fetchColumn() === 0) {
					school_classes_fail('invalid');
				}
				$year = $id === null ? school_classes_post_id('year_id') : (int) school_classes_posted_class($db)['year_id'];
				$d = $db->prepare('SELECT COUNT(*) FROM school_year WHERE id = :id AND logical_delete = 0');
				$d->execute(array('id' => (int) $year));
				if ($year === null || (int) $d->fetchColumn() === 0) {
					school_classes_fail('invalid');
				}
				// unique name in the year (a deleted class keeps its name)
				$d = $db->prepare('SELECT COUNT(*) FROM school_class WHERE name = :n AND year_id = :y AND id <> :id');
				$d->execute(array('n' => $name, 'y' => $year, 'id' => (int) $id));
				if ((int) $d->fetchColumn() > 0) {
					school_classes_fail('name_taken');
				}
				$values = array('name' => $name, 'site_id' => $site);
				if ($id === null) {
					$values['year_id'] = $year;
				}
				$saved = school_classes_save($db, 'school_class', $id, $values, $module);
				if (!is_int($saved)) {
					school_classes_fail('generic');
				}
				school_classes_reply(array('class' => school_classes_detail($db, $saved)));
				break;
			case 'classes_delete':
				if (!$rights['delete']) {
					school_classes_fail('access');
				}
				$class = school_classes_posted_class($db);
				$detail = school_classes_detail($db, (int) $class['id']);
				if (count($detail['team']) > 0 || count($detail['children']) > 0) {
					school_classes_fail('not_empty');
				}
				if (!school_classes_flag($db, 'school_class', (int) $class['id'], true, $module)) {
					school_classes_fail('generic');
				}
				school_classes_reply(array('deleted' => (int) $class['id']));
				break;
			case 'classes_search':
				$class = school_classes_posted_class($db);
				$kind = isset($_POST['kind']) && $_POST['kind'] === 'staff' ? 'staff' : 'child';
				$q = isset($_POST['q']) && is_string($_POST['q']) ? $_POST['q'] : '';
				school_classes_reply(array('results' => school_classes_search($db, $kind, $q, $class)));
				break;
			case 'classes_member_add':
				if (!$rights['add']) {
					school_classes_fail('access');
				}
				$class = school_classes_posted_class($db);
				$member = school_classes_post_id('member_id');
				$staff = isset($_POST['kind']) && $_POST['kind'] === 'staff';
				$table = $staff ? 'school_assignment' : 'school_enrolment';
				$d = $db->prepare($staff ? 'SELECT COUNT(*) FROM school_staff WHERE id = :id AND logical_delete = 0' : 'SELECT COUNT(*) FROM school_child WHERE id = :id AND logical_delete = 0');
				$d->execute(array('id' => (int) $member));
				if ($member === null || (int) $d->fetchColumn() === 0) {
					school_classes_fail('invalid');
				}
				$values = $staff ? array('staff_id' => $member, 'class_id' => (int) $class['id']) : array('child_id' => $member, 'class_id' => (int) $class['id']);
				if ($staff) {
					// a new member of the team: teacher, unless the class has one (then no function, chosen in the list)
					$teacher = $db->query('SELECT id FROM school_function WHERE code = "teacher" AND logical_delete = 0 LIMIT 1')->fetchColumn();
					$d = $db->prepare('SELECT COUNT(*) FROM school_assignment WHERE class_id = :c AND function_id = :f AND logical_delete = 0');
					$d->execute(array('c' => (int) $class['id'], 'f' => (int) $teacher));
					$values['function_id'] = $teacher !== false && (int) $d->fetchColumn() === 0 ? (int) $teacher : null;
				}
				// already there: nothing; removed before: the row comes back
				$where = implode(' AND ', array_map(function ($c) use ($values) { return $values[$c] === null ? $c . ' IS NULL' : $c . ' = :' . $c; }, array_keys($values)));
				$d = $db->prepare('SELECT id, logical_delete FROM ' . $table . ' WHERE ' . $where . ' ORDER BY logical_delete, id LIMIT 1');
				$d->execute(array_filter($values, function ($v) { return $v !== null; }));
				$old = $d->fetch(PDO::FETCH_ASSOC);
				if ($old && (int) $old['logical_delete'] === 1) {
					if (!school_classes_flag($db, $table, (int) $old['id'], false, $module)) {
						school_classes_fail('generic');
					}
				} else if (!$old && !is_int(school_classes_save($db, $table, null, $values, $module))) {
					school_classes_fail('generic');
				}
				school_classes_reply(array('class' => school_classes_detail($db, (int) $class['id'])));
				break;
			case 'classes_member_function':
				if (!$rights['edit']) {
					school_classes_fail('access');
				}
				$class = school_classes_posted_class($db);
				$row = school_classes_post_id('row_id');
				$function = isset($_POST['function_id']) && $_POST['function_id'] === '' ? null : school_classes_post_id('function_id');
				$d = $db->prepare('SELECT staff_id FROM school_assignment WHERE id = :id AND class_id = :c AND logical_delete = 0');
				$d->execute(array('id' => (int) $row, 'c' => (int) $class['id']));
				$staff = $d->fetchColumn();
				if ($row === null || $staff === false || (isset($_POST['function_id']) && $_POST['function_id'] !== '' && $function === null)) {
					school_classes_fail('invalid');
				}
				// the same person with the same function: one row only
				$d = $db->prepare('SELECT COUNT(*) FROM school_assignment WHERE staff_id = :s AND class_id = :c AND id <> :id AND '
					. ($function === null ? 'function_id IS NULL' : 'function_id = :f'));
				$params = array('s' => (int) $staff, 'c' => (int) $class['id'], 'id' => $row);
				if ($function !== null) {
					$params['f'] = $function;
				}
				$d->execute($params);
				if ((int) $d->fetchColumn() > 0) {
					school_classes_fail('function_taken');
				}
				if (!is_int(school_classes_save($db, 'school_assignment', $row, array('function_id' => $function === null ? '' : $function), $module))) {
					school_classes_fail('generic');
				}
				school_classes_reply(array('class' => school_classes_detail($db, (int) $class['id'])));
				break;
			case 'classes_member_remove':
				if (!$rights['delete']) {
					school_classes_fail('access');
				}
				$class = school_classes_posted_class($db);
				$row = school_classes_post_id('row_id');
				$table = isset($_POST['kind']) && $_POST['kind'] === 'staff' ? 'school_assignment' : 'school_enrolment';
				$d = $db->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE id = :id AND class_id = :c AND logical_delete = 0');
				$d->execute(array('id' => (int) $row, 'c' => (int) $class['id']));
				if ($row === null || (int) $d->fetchColumn() === 0) {
					school_classes_fail('invalid');
				}
				if (!school_classes_flag($db, $table, $row, true, $module)) {
					school_classes_fail('generic');
				}
				school_classes_reply(array('class' => school_classes_detail($db, (int) $class['id'])));
				break;
			default:
				school_classes_fail('invalid');
		}
	} catch (Throwable $e) {
		labo_log('database', 'School classes request failed.', array('job' => $job, 'error' => $e->getMessage()));
		school_classes_fail('generic');
	}
}
