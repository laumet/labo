<?php
function school_schedule_block_types () {
	return array(
		'before_school',
		'lesson',
		'short_break',
		'long_break',
		'midday_break',
		'meal_break',
		'after_school'
	);
}

function school_schedule_ensure_schema ($db) {
	$lock = $db->query('SELECT GET_LOCK("labo_school_schedule_schema", 10)')->fetchColumn();
	if ((int) $lock !== 1) {
		throw new RuntimeException('Could not lock School schedule schema migration.');
	}
	try {
		$d = $db->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = "school_schedule_period"');
		$d->execute();
		$columns = $d->fetchAll(PDO::FETCH_COLUMN);
		if (!in_array('block_type', $columns, true)) {
			$db->exec("ALTER TABLE school_schedule_period ADD COLUMN block_type VARCHAR(32) NOT NULL DEFAULT 'lesson' AFTER weekday");
		}
		if (!in_array('template_slot', $columns, true)) {
			$db->exec('ALTER TABLE school_schedule_period ADD COLUMN template_slot INT NULL DEFAULT NULL AFTER block_type');
		}
		$periods = $db->query('SELECT id, site_id, weekday, template_slot FROM school_schedule_period WHERE logical_delete = 0 ORDER BY site_id, weekday, start_time, id')->fetchAll(PDO::FETCH_ASSOC);
		$slots = array();
		$update = $db->prepare('UPDATE school_schedule_period SET template_slot = :slot WHERE id = :id');
		foreach ($periods as $period) {
			$key = (int) $period['site_id'] . ':' . (int) $period['weekday'];
			$slot = $period['template_slot'] === null ? 0 : (int) $period['template_slot'];
			if ($slot > 0) {
				$slots[$key] = max(isset($slots[$key]) ? $slots[$key] : 0, $slot);
				continue;
			}
			$slots[$key] = isset($slots[$key]) ? $slots[$key] + 1 : 1;
			$update->execute(array('slot' => $slots[$key], 'id' => (int) $period['id']));
		}
	} finally {
		$db->query('SELECT RELEASE_LOCK("labo_school_schedule_schema")');
	}
}

function school_schedule_has_role ($role) {
	return isset($_SESSION['roles']) && is_array($_SESSION['roles']) && in_array($role, $_SESSION['roles'], true);
}

function school_schedule_can_delete_page_module ($selector) {
	if (!function_exists('labo_page_mode') || !labo_page_mode()) {
		return true;
	}
	return is_array($selector) && !empty($selector['can_delete']);
}

function school_schedule_module_allowed ($db, $text_id, $write = false, $delete = false) {
	$d = $db->prepare('SELECT id, user_type, can_delete FROM generator WHERE text_id = :text_id AND source_plugin = "school" AND logical_delete = 0 LIMIT 1');
	$d->execute(array('text_id' => $text_id));
	$module = $d->fetch(PDO::FETCH_ASSOC);
	if (!$module) {
		return false;
	}
	if (function_exists('labo_page_mode') && labo_page_mode()) {
		$rights = isset($_SESSION['authorized'][(int) $module['id']]) ? $_SESSION['authorized'][(int) $module['id']] : null;
		return is_array($rights)
			&& (!$write || (!empty($rights['can_edit']) && !empty($rights['can_add'])))
			&& (!$delete || !empty($rights['can_delete']));
	}
	return (school_schedule_has_role((string) $module['user_type']) || school_schedule_has_role('sa'))
		&& (!$delete || (int) $module['can_delete'] > 0);
}

function school_schedule_can_edit_page_module ($selector) {
	if (!function_exists('labo_page_mode') || !labo_page_mode()) {
		return true;
	}
	return is_array($selector) && !empty($selector['can_edit']) && !empty($selector['can_add']);
}

function school_schedule_can_admin ($db, $write = false, $delete = false) {
	return (school_schedule_has_role('ad') || school_schedule_has_role('sa'))
		&& school_schedule_module_allowed($db, 'school_schedule_admin', $write, $delete);
}

function school_schedule_can_teach ($db, $write = false) {
	return (school_schedule_has_role('te') || school_schedule_has_role('sa'))
		&& school_schedule_module_allowed($db, 'school_schedule_teacher', $write);
}

function school_schedule_module_id ($db, $text_id) {
	$d = $db->prepare('SELECT id FROM generator WHERE text_id = :text_id AND source_plugin = "school" AND logical_delete = 0 LIMIT 1');
	$d->execute(array('text_id' => $text_id));
	$id = $d->fetchColumn();
	return $id === false ? null : (int) $id;
}

function school_schedule_sites ($db, $admin) {
	if ($admin) {
		return $db->query('SELECT id, name FROM school_site WHERE logical_delete = 0 ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC);
	}
	if (!isset($_SESSION['user']['id'])) {
		return array();
	}
	$d = $db->prepare('SELECT DISTINCT sc_site.id, sc_site.name
		FROM school_assignment a
		JOIN school_staff sc_staff ON sc_staff.id = a.staff_id AND sc_staff.logical_delete = 0
		JOIN person sc_teacher ON sc_teacher.id = sc_staff.person_id AND sc_teacher.user_id = :user_id AND sc_teacher.logical_delete = 0
		JOIN school_class sc_class ON sc_class.id = a.class_id AND sc_class.logical_delete = 0
		JOIN school_year sc_year ON sc_year.id = sc_class.year_id AND sc_year.logical_delete = 0 AND sc_year.is_current = 1
		JOIN school_site sc_site ON sc_site.id = sc_class.site_id AND sc_site.logical_delete = 0
		WHERE a.logical_delete = 0
		ORDER BY sc_site.name, sc_site.id');
	$d->execute(array('user_id' => (int) $_SESSION['user']['id']));
	return $d->fetchAll(PDO::FETCH_ASSOC);
}

function school_schedule_students ($db, $site_id, $admin) {
	if ($admin) {
		$d = $db->prepare('SELECT DISTINCT sc_child.id, sc_person.firstname, sc_person.lastname
			FROM school_child sc_child
			JOIN person sc_person ON sc_person.id = sc_child.person_id AND sc_person.logical_delete = 0 AND sc_person.erased_on IS NULL
			JOIN school_enrolment sc_enrolment ON sc_enrolment.child_id = sc_child.id AND sc_enrolment.logical_delete = 0
			JOIN school_class sc_class ON sc_class.id = sc_enrolment.class_id AND sc_class.logical_delete = 0 AND sc_class.site_id = :site_id
			JOIN school_year sc_year ON sc_year.id = sc_class.year_id AND sc_year.logical_delete = 0 AND sc_year.is_current = 1
			WHERE sc_child.logical_delete = 0
			ORDER BY sc_person.lastname, sc_person.firstname, sc_child.id');
		$d->execute(array('site_id' => $site_id));
		return $d->fetchAll(PDO::FETCH_ASSOC);
	}
	if (!isset($_SESSION['user']['id'])) {
		return array();
	}
	$d = $db->prepare('SELECT DISTINCT sc_child.id, sc_person.firstname, sc_person.lastname
		FROM school_assignment a
		JOIN school_staff sc_staff ON sc_staff.id = a.staff_id AND sc_staff.logical_delete = 0
		JOIN person sc_teacher ON sc_teacher.id = sc_staff.person_id AND sc_teacher.user_id = :user_id AND sc_teacher.logical_delete = 0
		JOIN school_class sc_class ON sc_class.id = a.class_id AND sc_class.logical_delete = 0 AND sc_class.site_id = :site_id
		JOIN school_year sc_year ON sc_year.id = sc_class.year_id AND sc_year.logical_delete = 0 AND sc_year.is_current = 1
		JOIN school_enrolment sc_enrolment ON sc_enrolment.class_id = sc_class.id AND sc_enrolment.logical_delete = 0
		JOIN school_child sc_child ON sc_child.id = sc_enrolment.child_id AND sc_child.logical_delete = 0
		JOIN person sc_person ON sc_person.id = sc_child.person_id AND sc_person.logical_delete = 0 AND sc_person.erased_on IS NULL
		WHERE a.logical_delete = 0
		ORDER BY sc_person.lastname, sc_person.firstname, sc_child.id');
	$d->execute(array('user_id' => (int) $_SESSION['user']['id'], 'site_id' => $site_id));
	return $d->fetchAll(PDO::FETCH_ASSOC);
}

function school_schedule_child_allowed ($db, $child_id, $site_id, $admin) {
	foreach (school_schedule_students($db, $site_id, $admin) as $student) {
		if ((int) $student['id'] === (int) $child_id) {
			return true;
		}
	}
	return false;
}

// the lessons of a site: one lesson = one period, a text, a class (optional), students and teachers. A schedule is the one
// of a class, a student or a teacher: the lessons linked to it (direct), and for a student or a teacher the lessons of
// their class of the current year (not direct: read only from here, edited on the schedule of the class).
// Rights: the super-admin edits every schedule; a teacher (te) the schedule of their own, of a class they are assigned
// to, and of a student of their classes (school_schedule_entity_editable).
function school_schedule_self_staff_id ($db) {
	if (!isset($_SESSION['user']['id'])) {
		return null;
	}
	$d = $db->prepare('SELECT sc_staff.id FROM school_staff sc_staff
		JOIN person sc_person ON sc_person.id = sc_staff.person_id AND sc_person.user_id = :user_id AND sc_person.logical_delete = 0
		WHERE sc_staff.logical_delete = 0 LIMIT 1');
	$d->execute(array('user_id' => (int) $_SESSION['user']['id']));
	$id = $d->fetchColumn();
	return $id === false ? null : (int) $id;
}

// id and label ("LAST First") of persons rows (id, firstname, lastname)
function school_schedule_labels (array $rows) {
	return array_map(function ($row) {
		return array('id' => (int) $row['id'], 'label' => trim($row['lastname'] . ' ' . $row['firstname']));
	}, $rows);
}

function school_schedule_classes ($db, $site_id) {
	$d = $db->prepare('SELECT sc_class.id, sc_class.name FROM school_class sc_class
		JOIN school_year sc_year ON sc_year.id = sc_class.year_id AND sc_year.logical_delete = 0 AND sc_year.is_current = 1
		WHERE sc_class.site_id = :site_id AND sc_class.logical_delete = 0
		ORDER BY sc_class.name, sc_class.id');
	$d->execute(array('site_id' => $site_id));
	return array_map(function ($class) {
		return array('id' => (int) $class['id'], 'name' => (string) $class['name']);
	}, $d->fetchAll(PDO::FETCH_ASSOC));
}

// staff with a class of the site this year, and the logged-in user
function school_schedule_teachers ($db, $site_id) {
	$d = $db->prepare('SELECT DISTINCT sc_staff.id, sc_person.firstname, sc_person.lastname
		FROM school_staff sc_staff
		JOIN person sc_person ON sc_person.id = sc_staff.person_id AND sc_person.logical_delete = 0 AND sc_person.erased_on IS NULL
		WHERE sc_staff.logical_delete = 0 AND (sc_staff.id IN (
				SELECT a.staff_id FROM school_assignment a
				JOIN school_class sc_class ON sc_class.id = a.class_id AND sc_class.logical_delete = 0 AND sc_class.site_id = :site_id
				JOIN school_year sc_year ON sc_year.id = sc_class.year_id AND sc_year.logical_delete = 0 AND sc_year.is_current = 1
				WHERE a.logical_delete = 0)
			OR sc_person.user_id = :user_id)
		ORDER BY sc_person.lastname, sc_person.firstname, sc_staff.id');
	$d->execute(array('site_id' => $site_id, 'user_id' => isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : 0));
	return school_schedule_labels($d->fetchAll(PDO::FETCH_ASSOC));
}

// classes of the current year a teacher is assigned to
function school_schedule_staff_class_ids ($db, $staff_id) {
	if ($staff_id === null) {
		return array();
	}
	$d = $db->prepare('SELECT DISTINCT a.class_id FROM school_assignment a
		JOIN school_class sc_class ON sc_class.id = a.class_id AND sc_class.logical_delete = 0
		JOIN school_year sc_year ON sc_year.id = sc_class.year_id AND sc_year.logical_delete = 0 AND sc_year.is_current = 1
		WHERE a.staff_id = :staff_id AND a.logical_delete = 0');
	$d->execute(array('staff_id' => $staff_id));
	return array_map('intval', $d->fetchAll(PDO::FETCH_COLUMN));
}

// classes of the current year a student is enrolled in
function school_schedule_child_class_ids ($db, $child_id) {
	$d = $db->prepare('SELECT DISTINCT sc_enrolment.class_id FROM school_enrolment sc_enrolment
		JOIN school_class sc_class ON sc_class.id = sc_enrolment.class_id AND sc_class.logical_delete = 0
		JOIN school_year sc_year ON sc_year.id = sc_class.year_id AND sc_year.logical_delete = 0 AND sc_year.is_current = 1
		WHERE sc_enrolment.child_id = :child_id AND sc_enrolment.logical_delete = 0');
	$d->execute(array('child_id' => $child_id));
	return array_map('intval', $d->fetchAll(PDO::FETCH_COLUMN));
}

// the lists a user sees on a site: classes, students (the students of their classes), teachers, and the members of each
// class (the teachers and students of the lists only: a student of another class is not sent to the browser)
function school_schedule_scope ($db, $site_id, $admin) {
	$students = school_schedule_labels(school_schedule_students($db, $site_id, $admin));
	$teachers = school_schedule_teachers($db, $site_id);
	return array(
		'classes' => school_schedule_classes($db, $site_id),
		'students' => $students,
		'teachers' => $teachers,
		'members' => school_schedule_members($db, $site_id, $students, $teachers)
	);
}

// per class of the site (current year): the teachers assigned to it and the students enrolled in it, within the lists
function school_schedule_members ($db, $site_id, array $students, array $teachers) {
	$d = $db->prepare('SELECT a.class_id, sc_staff.id, sc_person.firstname, sc_person.lastname
		FROM school_assignment a
		JOIN school_staff sc_staff ON sc_staff.id = a.staff_id AND sc_staff.logical_delete = 0
		JOIN person sc_person ON sc_person.id = sc_staff.person_id AND sc_person.logical_delete = 0
		JOIN school_class sc_class ON sc_class.id = a.class_id AND sc_class.logical_delete = 0 AND sc_class.site_id = :site_id
		JOIN school_year sc_year ON sc_year.id = sc_class.year_id AND sc_year.logical_delete = 0 AND sc_year.is_current = 1
		WHERE a.logical_delete = 0
		ORDER BY sc_person.lastname, sc_person.firstname, sc_staff.id');
	$d->execute(array('site_id' => $site_id));
	$members = array();
	foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $row) {
		if (school_schedule_in_list($teachers, $row['id'])) {
			$members[(int) $row['class_id']]['teachers'][] = school_schedule_labels(array($row))[0];
		}
	}
	$d = $db->prepare('SELECT sc_enrolment.class_id, sc_child.id, sc_person.firstname, sc_person.lastname
		FROM school_enrolment sc_enrolment
		JOIN school_child sc_child ON sc_child.id = sc_enrolment.child_id AND sc_child.logical_delete = 0
		JOIN person sc_person ON sc_person.id = sc_child.person_id AND sc_person.logical_delete = 0 AND sc_person.erased_on IS NULL
		JOIN school_class sc_class ON sc_class.id = sc_enrolment.class_id AND sc_class.logical_delete = 0 AND sc_class.site_id = :site_id
		JOIN school_year sc_year ON sc_year.id = sc_class.year_id AND sc_year.logical_delete = 0 AND sc_year.is_current = 1
		WHERE sc_enrolment.logical_delete = 0
		ORDER BY sc_person.lastname, sc_person.firstname, sc_child.id');
	$d->execute(array('site_id' => $site_id));
	foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $row) {
		if (school_schedule_in_list($students, $row['id'])) {
			$members[(int) $row['class_id']]['students'][] = school_schedule_labels(array($row))[0];
		}
	}
	$out = array();
	foreach (school_schedule_classes($db, $site_id) as $class) {
		$out[] = array(
			'class_id' => $class['id'],
			'teachers' => isset($members[$class['id']]['teachers']) ? $members[$class['id']]['teachers'] : array(),
			'students' => isset($members[$class['id']]['students']) ? $members[$class['id']]['students'] : array()
		);
	}
	return $out;
}

function school_schedule_in_list (array $list, $id) {
	foreach ($list as $item) {
		if ((int) $item['id'] === (int) $id) {
			return true;
		}
	}
	return false;
}

// the logged-in user may change the schedule of this class, student or teacher (the lists are those of the scope)
function school_schedule_entity_editable ($db, $kind, $entity_id, array $scope) {
	if (school_schedule_has_role('sa')) {
		return true;
	}
	$self = school_schedule_self_staff_id($db);
	if ($kind === 'teacher') {
		return $self === $entity_id;
	}
	if ($kind === 'class') {
		return in_array($entity_id, school_schedule_staff_class_ids($db, $self), true);
	}
	return school_schedule_in_list($scope['students'], $entity_id);
}

// lessons of the site seen from a schedule: each with its class (or null), students, teachers, and direct (linked to the
// schedule itself, editable there) or not (the lesson of the class of a student or a teacher, read only)
function school_schedule_lessons ($db, $site_id, $kind, $entity_id) {
	$d = $db->prepare('SELECT sc_lesson.id, sc_lesson.period_id, sc_lesson.content, sc_class.id AS class_id, sc_class.name AS class_name
		FROM school_lesson sc_lesson
		JOIN school_schedule_period sc_period ON sc_period.id = sc_lesson.period_id AND sc_period.site_id = :site_id AND sc_period.logical_delete = 0
		LEFT JOIN school_class sc_class ON sc_class.id = sc_lesson.class_id AND sc_class.logical_delete = 0
		WHERE sc_lesson.logical_delete = 0
		ORDER BY sc_period.weekday, sc_period.start_time, sc_lesson.id');
	$d->execute(array('site_id' => $site_id));
	$lessons = array();
	foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $row) {
		$lessons[(int) $row['id']] = array(
			'id' => (int) $row['id'],
			'period_id' => (int) $row['period_id'],
			'content' => (string) $row['content'],
			'class' => $row['class_id'] === null ? null : array('id' => (int) $row['class_id'], 'name' => (string) $row['class_name']),
			'students' => array(),
			'teachers' => array(),
			'direct' => false
		);
	}
	// the links of the lessons of the site (a link to a lesson of another site is not in $lessons)
	$links = array(
		'students' => 'SELECT sc_link.lesson_id, sc_child.id, sc_person.firstname, sc_person.lastname
			FROM school_lesson_student sc_link
			JOIN school_lesson sc_lesson ON sc_lesson.id = sc_link.lesson_id AND sc_lesson.logical_delete = 0
			JOIN school_child sc_child ON sc_child.id = sc_link.child_id AND sc_child.logical_delete = 0
			JOIN person sc_person ON sc_person.id = sc_child.person_id AND sc_person.logical_delete = 0
			WHERE sc_link.logical_delete = 0
			ORDER BY sc_person.lastname, sc_person.firstname, sc_child.id',
		'teachers' => 'SELECT sc_link.lesson_id, sc_staff.id, sc_person.firstname, sc_person.lastname
			FROM school_lesson_teacher sc_link
			JOIN school_lesson sc_lesson ON sc_lesson.id = sc_link.lesson_id AND sc_lesson.logical_delete = 0
			JOIN school_staff sc_staff ON sc_staff.id = sc_link.staff_id AND sc_staff.logical_delete = 0
			JOIN person sc_person ON sc_person.id = sc_staff.person_id AND sc_person.logical_delete = 0
			WHERE sc_link.logical_delete = 0
			ORDER BY sc_person.lastname, sc_person.firstname, sc_staff.id'
	);
	foreach ($links as $name => $sql) {
		foreach ($db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
			if (isset($lessons[(int) $row['lesson_id']])) {
				$lessons[(int) $row['lesson_id']][$name][] = school_schedule_labels(array($row))[0];
			}
		}
	}
	$own = $kind === 'student' ? school_schedule_child_class_ids($db, $entity_id)
		: ($kind === 'teacher' ? school_schedule_staff_class_ids($db, $entity_id) : array());
	$shown = array();
	foreach ($lessons as $lesson) {
		$class_id = $lesson['class'] === null ? null : $lesson['class']['id'];
		if ($kind === 'class') {
			$direct = $class_id === (int) $entity_id;
		} else {
			$direct = in_array((int) $entity_id, array_column($lesson[$kind === 'student' ? 'students' : 'teachers'], 'id'), true);
		}
		if ($direct || ($class_id !== null && in_array($class_id, $own, true))) {
			$lesson['direct'] = $direct;
			$shown[] = $lesson;
		}
	}
	return $shown;
}

function school_schedule_render_assets () {
	$css = file_get_contents(__DIR__ . '/schedule.css');
	$js = file_get_contents(__DIR__ . '/schedule.js');
	if ($css === false || $js === false) {
		throw new RuntimeException('School schedule assets could not be loaded.');
	}
	echo '<style>' . $css . '</style><script type="text/labo-generator">' . str_ireplace('</script', '<\/script', $js) . '</script>';
}

function school_schedule_ensure_admin_page ($db) {
	if (!function_exists('labo_page_mode') || !labo_page_mode()) {
		return;
	}
	$db->beginTransaction();
	try {
		$admin_id = school_schedule_module_id($db, 'school_schedule_admin');
		$teacher_id = school_schedule_module_id($db, 'school_schedule_teacher');
		if ($admin_id === null || $teacher_id === null) {
			throw new RuntimeException('Schedule modules are missing.');
		}
		$admin_title = '{"en":"School administration","fr":"Administration de l\'école","de":"Schulverwaltung"}';
		$admin_page = $db->prepare('SELECT id FROM pages WHERE slug = "school_settings" AND logical_delete = 0 LIMIT 1');
		$admin_page->execute();
		$admin_page_id = $admin_page->fetchColumn();
		if ($admin_page_id === false) {
			$db->prepare('INSERT INTO pages (slug, title, icon, tab_order) VALUES ("school_settings", :title, NULL, 999)')
				->execute(array('title' => $admin_title));
			$admin_page_id = $db->lastInsertId();
		}
		$admin_page_id = (int) $admin_page_id;
		$db->prepare('UPDATE pages SET title = :title, tab_order = 999 WHERE id = :id')
			->execute(array('title' => $admin_title, 'id' => $admin_page_id));
		$db->prepare('INSERT IGNORE INTO page_modules (page_id, generator_id, position, title)
			SELECT :page_id, :generator_id, COALESCE(MIN(position), 1) - 1, NULL FROM page_modules WHERE page_id = :existing_page')
			->execute(array('page_id' => $admin_page_id, 'generator_id' => $admin_id, 'existing_page' => $admin_page_id));
		$db->prepare('DELETE FROM page_modules WHERE generator_id = :generator_id AND page_id IN
			(SELECT id FROM pages WHERE slug IN ("schedule_admin", "schedule"))')
			->execute(array('generator_id' => $admin_id));
		$db->prepare('UPDATE pages SET tab_order = -1 WHERE slug = "schedule_admin" AND logical_delete = 0
			AND NOT EXISTS (SELECT 1 FROM page_modules WHERE page_modules.page_id = pages.id)')
			->execute();
		$standard_page = $db->prepare('SELECT id FROM pages WHERE slug = "schedule" AND logical_delete = 0 LIMIT 1');
		$standard_page->execute();
		$standard_page_id = $standard_page->fetchColumn();
		if ($standard_page_id !== false) {
			$standard_page_id = (int) $standard_page_id;
			$db->prepare('UPDATE pages SET tab_order = 20 WHERE id = :id AND tab_order >= 999')->execute(array('id' => $standard_page_id));
			$db->prepare('DELETE FROM page_modules WHERE page_id = :page_id AND generator_id = :generator_id')
				->execute(array('page_id' => $standard_page_id, 'generator_id' => $admin_id));
			$db->prepare('INSERT IGNORE INTO page_modules (page_id, generator_id, position, title)
				SELECT :page_id, :generator_id, COALESCE(MAX(position), 0) + 1, NULL FROM page_modules WHERE page_id = :existing_page')
				->execute(array('page_id' => $standard_page_id, 'generator_id' => $teacher_id, 'existing_page' => $standard_page_id));
		}
		$db->commit();
	} catch (Throwable $error) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		throw $error;
	}
}

function school_schedule_time_string ($minutes) {
	return sprintf('%02d:%02d:00', (int) floor($minutes / 60), $minutes % 60);
}

function school_schedule_default_blocks () {
	return array(
		array('type' => 'before_school', 'minutes' => 15),
		array('type' => 'lesson', 'minutes' => 45),
		array('type' => 'short_break', 'minutes' => 5),
		array('type' => 'lesson', 'minutes' => 45),
		array('type' => 'long_break', 'minutes' => 15),
		array('type' => 'lesson', 'minutes' => 45),
		array('type' => 'short_break', 'minutes' => 5),
		array('type' => 'lesson', 'minutes' => 45),
		array('type' => 'midday_break', 'minutes' => 15),
		array('type' => 'meal_break', 'minutes' => 105),
		array('type' => 'lesson', 'minutes' => 45),
		array('type' => 'short_break', 'minutes' => 5),
		array('type' => 'lesson', 'minutes' => 45),
		array('type' => 'long_break', 'minutes' => 15),
		array('type' => 'lesson', 'minutes' => 45),
		array('type' => 'short_break', 'minutes' => 5),
		array('type' => 'lesson', 'minutes' => 45),
		array('type' => 'after_school', 'minutes' => 15)
	);
}
