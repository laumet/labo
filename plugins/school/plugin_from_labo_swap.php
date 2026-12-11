<?php
// requests of the plugin school (to_do = plugin_job, plugin = school, modules/labo_actions.php), the logged-in user:
//   plugin_job = open_person  person (id), box (students, team, externs) => the page of the person to open in a splash:
//                             JSON {label, detail, index (page_<id> or module id), module, filters} (directory.php),
//                             checked like a result of the search (module of the user, row in its scope)
//   plugin_job = new_person   box => the page of the box to open empty in a splash, with a new row (directory.php
//                             labo_school_new_person), if the user can add a row to its module
require_once __DIR__ . '/directory.php';
require_once __DIR__ . '/schedule_functions.php';
require_once __DIR__ . '/../../modules/inc/save_related.php';

function school_schedule_reply (array $data) {
	$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
	exit($json === false ? 'ko-school.schedule.error.generic' : 'ok-' . $json);
}

function school_schedule_fail ($error) {
	exit('ko-school.schedule.error.' . $error);
}

function school_schedule_run ($job, $callback) {
	try {
		$callback();
	} catch (Throwable $error) {
		labo_log('database', 'School schedule request failed.', array('job' => $job, 'error' => $error->getMessage()));
		school_schedule_fail('generic');
	}
}

function school_schedule_positive_id ($name) {
	return isset($_POST[$name]) && is_string($_POST[$name]) && ctype_digit($_POST[$name]) && (int) $_POST[$name] > 0
		? (int) $_POST[$name] : null;
}

function school_schedule_optional_positive_id ($name) {
	if (!isset($_POST[$name]) || $_POST[$name] === '') {
		return null;
	}
	$id = school_schedule_positive_id($name);
	return $id === null ? false : $id;
}

function school_schedule_save_row ($db, $table, $row_id, array $values, $module) {
	$generator_id = school_schedule_module_id($db, $module);
	if ($generator_id === null) {
		throw new RuntimeException('Schedule module is missing.');
	}
	$db->beginTransaction();
	try {
		$id = labo_save_related($db, $table, $row_id, $values, $generator_id);
		if (!is_int($id)) {
			$db->rollBack();
			labo_audit_release($db);
			return $id;
		}
		$db->commit();
		labo_audit_release($db);
		return $id;
	} catch (Throwable $error) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		labo_audit_release($db);
		throw $error;
	}
}

function school_schedule_admin_get ($db) {
	if (!school_schedule_can_admin($db)) {
		school_schedule_fail('access');
	}
	$site_id = school_schedule_positive_id('site_id');
	if ($site_id === null) {
		school_schedule_fail('invalid');
	}
	$d = $db->prepare('SELECT id FROM school_site WHERE id = :id AND logical_delete = 0');
	$d->execute(array('id' => $site_id));
	if (!$d->fetchColumn()) {
		school_schedule_fail('not_found');
	}
	school_schedule_seed_defaults($db, $site_id);
	$d = $db->prepare('SELECT id, weekday, block_type, template_slot, TIME_FORMAT(start_time, "%H:%i") AS start_time, TIME_FORMAT(end_time, "%H:%i") AS end_time
		FROM school_schedule_period WHERE site_id = :site_id AND weekday = 1 AND logical_delete = 0 ORDER BY start_time, id');
	$d->execute(array('site_id' => $site_id));
	$periods = $d->fetchAll(PDO::FETCH_ASSOC);
	$d = $db->prepare('SELECT COALESCE(MAX(template_slot), 0) + 1 FROM school_schedule_period WHERE site_id = :site_id');
	$d->execute(array('site_id' => $site_id));
	school_schedule_reply(array('periods' => $periods, 'next_template_slot' => (int) $d->fetchColumn()));
}

function school_schedule_seed_defaults ($db, $site_id) {
	$generator_id = school_schedule_module_id($db, 'school_schedule_admin');
	if ($generator_id === null) {
		throw new RuntimeException('Schedule module is missing.');
	}
	$db->beginTransaction();
	try {
		$d = $db->prepare('SELECT id FROM school_site WHERE id = :id AND logical_delete = 0 FOR UPDATE');
		$d->execute(array('id' => $site_id));
		if (!$d->fetchColumn()) {
			$db->rollBack();
			return;
		}
		$d = $db->prepare('SELECT COUNT(*) FROM school_schedule_period WHERE site_id = :site_id');
		$d->execute(array('site_id' => $site_id));
		if ((int) $d->fetchColumn() > 0) {
			$db->commit();
			return;
		}
		foreach (range(1, 5) as $weekday) {
			$minute = 7 * 60 + 45;
			$template_slot = 0;
			foreach (school_schedule_default_blocks() as $block) {
				$template_slot++;
				$start = school_schedule_time_string($minute);
				$minute += $block['minutes'];
				$id = labo_save_related($db, 'school_schedule_period', null, array(
					'site_id' => $site_id,
					'weekday' => $weekday,
					'block_type' => $block['type'],
					'template_slot' => $template_slot,
					'start_time' => $start,
					'end_time' => school_schedule_time_string($minute)
				), $generator_id);
				if (!is_int($id)) {
					throw new RuntimeException('A default schedule block could not be saved: ' . $id);
				}
			}
		}
		$db->commit();
		labo_audit_release($db);
	} catch (Throwable $error) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		labo_audit_release($db);
		throw $error;
	}
}

function school_schedule_period_save ($db) {
	if (!school_schedule_can_admin($db, true)) {
		school_schedule_fail('access');
	}
	$site_id = school_schedule_positive_id('site_id');
	$period_id = school_schedule_optional_positive_id('period_id');
	$template_slot = school_schedule_positive_id('template_slot');
	$block_type = isset($_POST['block_type']) && is_string($_POST['block_type']) ? $_POST['block_type'] : 'lesson';
	$start = isset($_POST['start_time']) && is_string($_POST['start_time']) ? $_POST['start_time'] : '';
	$end = isset($_POST['end_time']) && is_string($_POST['end_time']) ? $_POST['end_time'] : '';
	if ($site_id === null || $period_id === false || $template_slot === null
		|| !in_array($block_type, school_schedule_block_types(), true)
		|| !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $start)
		|| !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $end) || $start >= $end) {
		school_schedule_fail('invalid');
	}
	$d = $db->prepare('SELECT id FROM school_site WHERE id = :id AND logical_delete = 0');
	$d->execute(array('id' => $site_id));
	if (!$d->fetchColumn()) {
		school_schedule_fail('not_found');
	}
	if ($period_id !== null) {
		$d = $db->prepare('SELECT site_id, weekday, template_slot FROM school_schedule_period WHERE id = :id AND logical_delete = 0');
		$d->execute(array('id' => $period_id));
		$current = $d->fetch(PDO::FETCH_ASSOC);
		if (!$current) {
			school_schedule_fail('not_found');
		}
		if ((int) $current['site_id'] !== $site_id || (int) $current['weekday'] !== 1 || (int) $current['template_slot'] !== $template_slot) {
			school_schedule_fail('invalid');
		}
	} else {
		$d = $db->prepare('SELECT COALESCE(MAX(template_slot), 0) + 1 FROM school_schedule_period WHERE site_id = :site_id');
		$d->execute(array('site_id' => $site_id));
		if ($template_slot !== (int) $d->fetchColumn()) {
			school_schedule_fail('invalid');
		}
	}
	$result = school_schedule_period_group_save($db, $site_id, $template_slot, $period_id === null, $block_type, $start, $end);
	if ($result === 'overlap') {
		school_schedule_fail('overlap');
	}
	if ($result === 'not_found') {
		school_schedule_fail('not_found');
	}
	if ($result === 'invalid') {
		school_schedule_fail('invalid');
	}
	if ($result !== true) {
		school_schedule_fail('save');
	}
	school_schedule_reply(array('saved' => true));
}

function school_schedule_period_group_save ($db, $site_id, $template_slot, $is_new, $block_type, $start, $end) {
	$generator_id = school_schedule_module_id($db, 'school_schedule_admin');
	if ($generator_id === null) {
		throw new RuntimeException('Schedule module is missing.');
	}
	$db->beginTransaction();
	try {
		$d = $db->prepare('SELECT id FROM school_site WHERE id = :id AND logical_delete = 0 FOR UPDATE');
		$d->execute(array('id' => $site_id));
		if (!$d->fetchColumn()) {
			$db->rollBack();
			return 'not_found';
		}
		$d = $db->prepare('SELECT COALESCE(MAX(template_slot), 0) + 1 FROM school_schedule_period WHERE site_id = :site_id');
		$d->execute(array('site_id' => $site_id));
		$next_slot = (int) $d->fetchColumn();
		$d = $db->prepare('SELECT id FROM school_schedule_period WHERE site_id = :site_id AND template_slot = :template_slot AND logical_delete = 0');
		$d->execute(array('site_id' => $site_id, 'template_slot' => $template_slot));
		$existing = $d->fetchAll(PDO::FETCH_COLUMN);
		if (($is_new && $template_slot !== $next_slot) || (!$is_new && count($existing) === 0)) {
			$db->rollBack();
			return $is_new ? 'invalid' : 'not_found';
		}
		foreach (range(1, 5) as $weekday) {
			$d = $db->prepare('SELECT id FROM school_schedule_period
				WHERE site_id = :site_id AND weekday = :weekday AND template_slot = :template_slot AND logical_delete = 0 LIMIT 1');
			$d->execute(array('site_id' => $site_id, 'weekday' => $weekday, 'template_slot' => $template_slot));
			$row_id = $d->fetchColumn();
			$d = $db->prepare('SELECT id FROM school_schedule_period
				WHERE site_id = :site_id AND weekday = :weekday AND logical_delete = 0
					AND id <> :period_id AND start_time < :end_time AND end_time > :start_time LIMIT 1');
			$d->execute(array(
				'site_id' => $site_id,
				'weekday' => $weekday,
				'period_id' => $row_id === false ? 0 : (int) $row_id,
				'end_time' => $end . ':00',
				'start_time' => $start . ':00'
			));
			if ($d->fetchColumn()) {
				$db->rollBack();
				labo_audit_release($db);
				return 'overlap';
			}
			$id = labo_save_related($db, 'school_schedule_period', $row_id === false ? null : (int) $row_id, array(
				'site_id' => $site_id,
				'weekday' => $weekday,
				'template_slot' => $template_slot,
				'block_type' => $block_type,
				'start_time' => $start . ':00',
				'end_time' => $end . ':00'
			), $generator_id);
			if (!is_int($id)) {
				$db->rollBack();
				labo_audit_release($db);
				return 'save';
			}
		}
		$db->commit();
		labo_audit_release($db);
		return true;
	} catch (Throwable $error) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		labo_audit_release($db);
		throw $error;
	}
}

function school_schedule_period_delete ($db) {
	if (!school_schedule_can_admin($db, true, true)) {
		school_schedule_fail('access');
	}
	$site_id = school_schedule_positive_id('site_id');
	$period_id = school_schedule_positive_id('period_id');
	if ($site_id === null || $period_id === null) {
		school_schedule_fail('invalid');
	}
	$d = $db->prepare('SELECT site_id, weekday, template_slot FROM school_schedule_period WHERE id = :id AND logical_delete = 0');
	$d->execute(array('id' => $period_id));
	$current = $d->fetch(PDO::FETCH_ASSOC);
	if (!$current) {
		school_schedule_fail('not_found');
	}
	if ((int) $current['site_id'] !== $site_id || (int) $current['weekday'] !== 1 || (int) $current['template_slot'] < 1) {
		school_schedule_fail('invalid');
	}
	$result = school_schedule_period_group_delete($db, $site_id, (int) $current['template_slot']);
	if ($result === 'not_found') {
		school_schedule_fail('not_found');
	}
	if ($result !== true) {
		school_schedule_fail('save');
	}
	school_schedule_reply(array('deleted' => true));
}

function school_schedule_period_group_delete ($db, $site_id, $template_slot) {
	$generator_id = school_schedule_module_id($db, 'school_schedule_admin');
	if ($generator_id === null) {
		throw new RuntimeException('Schedule module is missing.');
	}
	$db->beginTransaction();
	try {
		$d = $db->prepare('SELECT id FROM school_site WHERE id = :site_id AND logical_delete = 0 FOR UPDATE');
		$d->execute(array('site_id' => $site_id));
		if (!$d->fetchColumn()) {
			$db->rollBack();
			return 'not_found';
		}
		$d = $db->prepare('SELECT id FROM school_schedule_period WHERE site_id = :site_id AND template_slot = :template_slot AND logical_delete = 0');
		$d->execute(array('site_id' => $site_id, 'template_slot' => $template_slot));
		$ids = array_map('intval', $d->fetchAll(PDO::FETCH_COLUMN));
		if (count($ids) === 0) {
			$db->rollBack();
			return 'not_found';
		}
		foreach ($ids as $id) {
			$saved = labo_save_related($db, 'school_schedule_period', $id, array('logical_delete' => 1), $generator_id);
			if (!is_int($saved)) {
				$db->rollBack();
				labo_audit_release($db);
				return 'save';
			}
		}
		$db->commit();
		labo_audit_release($db);
		return true;
	} catch (Throwable $error) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		labo_audit_release($db);
		throw $error;
	}
}

// the kind of a schedule posted (class, student, teacher), or null
function school_schedule_posted_kind () {
	$kind = isset($_POST['kind']) && is_string($_POST['kind']) ? $_POST['kind'] : '';
	return in_array($kind, array('class', 'student', 'teacher'), true) ? $kind : null;
}

// ids posted as an array (name[]): an empty list when none, null when one is not a positive id
function school_schedule_posted_ids ($name) {
	if (!isset($_POST[$name])) {
		return array();
	}
	if (!is_array($_POST[$name])) {
		return null;
	}
	$ids = array();
	foreach ($_POST[$name] as $value) {
		if (!is_string($value) || !ctype_digit($value) || (int) $value < 1) {
			return null;
		}
		$ids[] = (int) $value;
	}
	return array_values(array_unique($ids));
}

// the site must be one of the user's, the lists are those of the user on it
function school_schedule_site_scope ($db, $site_id) {
	$admin = school_schedule_has_role('sa');
	$allowed_sites = array_map(function ($site) { return (int) $site['id']; }, school_schedule_sites($db, $admin));
	if (!in_array($site_id, $allowed_sites, true)) {
		school_schedule_fail('access');
	}
	return school_schedule_scope($db, $site_id, $admin);
}

// the schedule asked (class, student or teacher) with its lessons: the user must see it in the lists of the site
function school_schedule_entity_context ($db, $site_id, $kind, $entity_id) {
	$scope = school_schedule_site_scope($db, $site_id);
	$list = $kind === 'class' ? $scope['classes'] : ($kind === 'student' ? $scope['students'] : $scope['teachers']);
	if (!school_schedule_in_list($list, $entity_id)) {
		school_schedule_fail('access');
	}
	// the classes the lessons of this schedule can be given (the class of the schedule, or the classes of the student or teacher)
	$own = $kind === 'class' ? array((int) $entity_id)
		: ($kind === 'student' ? school_schedule_child_class_ids($db, $entity_id) : school_schedule_staff_class_ids($db, $entity_id));
	$classes = array_values(array_filter($scope['classes'], function ($class) use ($own) {
		return in_array($class['id'], $own, true);
	}));
	return array(
		'scope' => $scope,
		'classes' => $classes,
		'editable' => school_schedule_can_teach($db, true) && school_schedule_entity_editable($db, $kind, $entity_id, $scope),
		'lessons' => school_schedule_lessons($db, $site_id, $kind, $entity_id)
	);
}

// the lesson posted, linked directly to the schedule (the only ones it may change or remove), or a not found
function school_schedule_direct_lesson (array $context, $lesson_id) {
	foreach ($context['lessons'] as $lesson) {
		if ($lesson['id'] === $lesson_id && $lesson['direct']) {
			return $lesson;
		}
	}
	school_schedule_fail('not_found');
}

function school_schedule_get ($db) {
	if (!school_schedule_can_teach($db)) {
		school_schedule_fail('access');
	}
	$site_id = school_schedule_positive_id('site_id');
	if ($site_id === null) {
		school_schedule_fail('invalid');
	}
	$kind = school_schedule_posted_kind();
	if ($kind === null) {
		school_schedule_reply(array('lists' => school_schedule_site_scope($db, $site_id)));
	}
	$entity_id = school_schedule_positive_id('entity_id');
	if ($entity_id === null) {
		school_schedule_fail('invalid');
	}
	$context = school_schedule_entity_context($db, $site_id, $kind, $entity_id);
	$d = $db->prepare('SELECT id, weekday, block_type, template_slot, TIME_FORMAT(start_time, "%H:%i") AS start_time, TIME_FORMAT(end_time, "%H:%i") AS end_time
		FROM school_schedule_period WHERE site_id = :site_id AND logical_delete = 0 ORDER BY weekday, start_time, id');
	$d->execute(array('site_id' => $site_id));
	$periods = array_map(function ($period) {
		return array('id' => (int) $period['id'], 'weekday' => (int) $period['weekday'], 'block_type' => (string) $period['block_type'],
			'template_slot' => (int) $period['template_slot'], 'start_time' => $period['start_time'], 'end_time' => $period['end_time']);
	}, $d->fetchAll(PDO::FETCH_ASSOC));
	$selected = array();
	if ($kind === 'student') {
		$d = $db->prepare('SELECT schedule.period_id
			FROM school_child_schedule schedule
			JOIN school_schedule_period period ON period.id = schedule.period_id AND period.site_id = :site_id AND period.logical_delete = 0 AND period.block_type = "lesson"
			WHERE schedule.child_id = :child_id AND schedule.logical_delete = 0');
		$d->execute(array('site_id' => $site_id, 'child_id' => $entity_id));
		$selected = array_map('intval', $d->fetchAll(PDO::FETCH_COLUMN));
	}
	school_schedule_reply(array('lists' => $context['scope'], 'classes' => $context['classes'], 'editable' => $context['editable'], 'periods' => $periods,
		'lessons' => $context['lessons'], 'selected' => $selected));
}

// the lesson and its links in one transaction: the row, then the students and teachers (a link removed is a logical delete,
// added again the same row comes back); each write with its audit line. The id of the lesson, or a ko- text.
function school_schedule_lesson_write ($db, $lesson_id, array $values, array $student_ids, array $teacher_ids) {
	$generator_id = school_schedule_module_id($db, 'school_schedule_teacher');
	if ($generator_id === null) {
		throw new RuntimeException('Schedule module is missing.');
	}
	$db->beginTransaction();
	try {
		$id = labo_save_related($db, 'school_lesson', $lesson_id, $values, $generator_id);
		if (!is_int($id)) {
			$db->rollBack();
			labo_audit_release($db);
			return $id;
		}
		$written = school_schedule_link_write($db, 'school_lesson_student', 'child_id', $id, $student_ids, $generator_id);
		if ($written === true) {
			$written = school_schedule_link_write($db, 'school_lesson_teacher', 'staff_id', $id, $teacher_ids, $generator_id);
		}
		if ($written !== true) {
			$db->rollBack();
			labo_audit_release($db);
			return $written;
		}
		$db->commit();
		labo_audit_release($db);
		return $id;
	} catch (Throwable $error) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}
		labo_audit_release($db);
		throw $error;
	}
}

// links of a lesson (students or teachers): the ids wanted are linked, the others unlinked; true, or a ko- text
function school_schedule_link_write ($db, $table, $column, $lesson_id, array $ids, $generator_id) {
	$d = $db->prepare('SELECT id, ' . $column . ' AS target, logical_delete FROM ' . $table . ' WHERE lesson_id = :lesson_id');
	$d->execute(array('lesson_id' => $lesson_id));
	$rows = array();
	foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $row) {
		$rows[(int) $row['target']] = $row;
	}
	foreach ($ids as $target) {
		if (isset($rows[$target]) && (int) $rows[$target]['logical_delete'] === 0) {
			continue;
		}
		$written = isset($rows[$target])
			? labo_save_related($db, $table, (int) $rows[$target]['id'], array('logical_delete' => 0), $generator_id)
			: labo_save_related($db, $table, null, array('lesson_id' => $lesson_id, $column => $target), $generator_id);
		if (!is_int($written)) {
			return $written;
		}
	}
	foreach ($rows as $target => $row) {
		if (!in_array($target, $ids, true) && (int) $row['logical_delete'] === 0) {
			$written = labo_save_related($db, $table, (int) $row['id'], array('logical_delete' => 1), $generator_id);
			if (!is_int($written)) {
				return $written;
			}
		}
	}
	return true;
}

function school_schedule_lesson_save ($db) {
	if (!school_schedule_can_teach($db, true)) {
		school_schedule_fail('access');
	}
	$site_id = school_schedule_positive_id('site_id');
	$kind = school_schedule_posted_kind();
	$entity_id = school_schedule_positive_id('entity_id');
	$lesson_id = school_schedule_optional_positive_id('lesson_id');
	$period_id = school_schedule_positive_id('period_id');
	$class_id = school_schedule_optional_positive_id('class_id');
	$student_ids = school_schedule_posted_ids('student_ids');
	$teacher_ids = school_schedule_posted_ids('teacher_ids');
	$content = isset($_POST['content']) && is_string($_POST['content']) ? trim($_POST['content']) : '';
	if ($site_id === null || $kind === null || $entity_id === null || $lesson_id === false || $period_id === null
		|| $class_id === false || $student_ids === null || $teacher_ids === null || mb_strlen($content) > 255) {
		school_schedule_fail('lesson');
	}
	$context = school_schedule_entity_context($db, $site_id, $kind, $entity_id);
	if (!$context['editable']) {
		school_schedule_fail('access');
	}
	$current = $lesson_id === null ? null : school_schedule_direct_lesson($context, $lesson_id);
	$d = $db->prepare('SELECT id FROM school_schedule_period WHERE id = :id AND site_id = :site_id AND block_type = "lesson" AND logical_delete = 0');
	$d->execute(array('id' => $period_id, 'site_id' => $site_id));
	if (!$d->fetchColumn()) {
		school_schedule_fail('not_found');
	}
	if ($class_id !== null && !school_schedule_in_list($context['scope']['classes'], $class_id)) {
		school_schedule_fail('not_found');
	}
	// a student or teacher already linked to the lesson stays allowed (it may be outside the lists of the user)
	$current_students = $current === null ? array() : array_column($current['students'], 'id');
	$current_teachers = $current === null ? array() : array_column($current['teachers'], 'id');
	foreach ($student_ids as $child) {
		if (!in_array($child, $current_students, true) && !school_schedule_in_list($context['scope']['students'], $child)) {
			school_schedule_fail('access');
		}
	}
	foreach ($teacher_ids as $staff) {
		if (!in_array($staff, $current_teachers, true) && !school_schedule_in_list($context['scope']['teachers'], $staff)) {
			school_schedule_fail('access');
		}
	}
	// the lesson stays in the schedule it was saved from
	$linked = $kind === 'class' ? $class_id === $entity_id
		: ($kind === 'student' ? in_array($entity_id, $student_ids, true) : in_array($entity_id, $teacher_ids, true));
	if (!$linked) {
		school_schedule_fail('lesson');
	}
	$written = school_schedule_lesson_write($db, $current === null ? null : $current['id'], array(
		'period_id' => $period_id,
		'class_id' => $class_id,
		'content' => $content === '' ? null : $content
	), $student_ids, $teacher_ids);
	if (!is_int($written)) {
		school_schedule_fail('save');
	}
	school_schedule_reply(array('saved' => true));
}

function school_schedule_lesson_delete ($db) {
	if (!school_schedule_can_teach($db, true)) {
		school_schedule_fail('access');
	}
	$site_id = school_schedule_positive_id('site_id');
	$kind = school_schedule_posted_kind();
	$entity_id = school_schedule_positive_id('entity_id');
	$lesson_id = school_schedule_positive_id('lesson_id');
	if ($site_id === null || $kind === null || $entity_id === null || $lesson_id === null) {
		school_schedule_fail('lesson');
	}
	$context = school_schedule_entity_context($db, $site_id, $kind, $entity_id);
	if (!$context['editable']) {
		school_schedule_fail('access');
	}
	$current = school_schedule_direct_lesson($context, $lesson_id);
	$written = school_schedule_save_row($db, 'school_lesson', $current['id'], array('logical_delete' => 1), 'school_schedule_teacher');
	if (!is_int($written)) {
		school_schedule_fail('save');
	}
	school_schedule_reply(array('deleted' => true));
}

function school_schedule_teacher_toggle ($db) {
	if (!school_schedule_can_teach($db, true)) {
		school_schedule_fail('access');
	}
	$site_id = school_schedule_positive_id('site_id');
	$child_id = school_schedule_positive_id('child_id');
	$period_id = school_schedule_positive_id('period_id');
	$present = isset($_POST['present']) && is_string($_POST['present']) ? $_POST['present'] : '';
	if ($site_id === null || $child_id === null || $period_id === null || !in_array($present, array('0', '1'), true)) {
		school_schedule_fail('invalid');
	}
	$admin = school_schedule_has_role('sa');
	$sites = array_map(function ($site) { return (int) $site['id']; }, school_schedule_sites($db, $admin));
	if (!in_array($site_id, $sites, true) || !school_schedule_child_allowed($db, $child_id, $site_id, $admin)) {
		school_schedule_fail('access');
	}
	$d = $db->prepare('SELECT id FROM school_schedule_period WHERE id = :id AND site_id = :site_id AND logical_delete = 0 AND block_type = "lesson"');
	$d->execute(array('id' => $period_id, 'site_id' => $site_id));
	if (!$d->fetchColumn()) {
		school_schedule_fail('not_found');
	}
	$d = $db->prepare('SELECT id, logical_delete FROM school_child_schedule WHERE child_id = :child_id AND period_id = :period_id LIMIT 1');
	$d->execute(array('child_id' => $child_id, 'period_id' => $period_id));
	$current = $d->fetch(PDO::FETCH_ASSOC);
	if ($current) {
		$row_id = (int) $current['id'];
		$current_present = (int) $current['logical_delete'] === 0;
		if ($current_present !== ($present === '1')) {
			$written = school_schedule_save_row($db, 'school_child_schedule', $row_id, array('logical_delete' => $present === '1' ? 0 : 1), 'school_schedule_teacher');
			if (!is_int($written)) {
				school_schedule_fail('save');
			}
		}
	} elseif ($present === '1') {
		$written = school_schedule_save_row($db, 'school_child_schedule', null, array(
			'child_id' => $child_id, 'period_id' => $period_id
		), 'school_schedule_teacher');
		if (!is_int($written)) {
			school_schedule_fail('save');
		}
	}
	school_schedule_reply(array('selected' => $present === '1'));
}

// page Classes (classes_functions.php): plugin_job = classes_list, classes_get, classes_save, classes_delete,
// classes_search, classes_member_add, classes_member_function, classes_member_remove
if (isset($_POST['plugin_job']) && is_string($_POST['plugin_job']) && strpos($_POST['plugin_job'], 'classes_') === 0) {
	require_once __DIR__ . '/classes_functions.php';
	school_classes_job($db, $_POST['plugin_job']);
}

switch (isset($_POST['plugin_job']) ? $_POST['plugin_job'] : '') {
	case 'open_person':
		$sd_person = isset($_POST['person']) && is_string($_POST['person']) && ctype_digit($_POST['person']) ? (int) $_POST['person'] : 0;
		$sd_box = isset($_POST['box']) && in_array($_POST['box'], LABO_SCHOOL_BOXES, true) ? $_POST['box'] : '';
		if ($sd_person === 0 || $sd_box === '') {
			exit('ko-request_not_valid');
		}
		$sd_target = labo_school_open_person($db, $sd_person, $sd_box);
		if ($sd_target === null) {
			exit('ko-not_authorised (open person)');
		}
		exit('ok-' . json_encode($sd_target, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP));
	case 'new_person':
		$sd_box = isset($_POST['box']) && in_array($_POST['box'], LABO_SCHOOL_BOXES, true) ? $_POST['box'] : '';
		$sd_target = $sd_box !== '' ? labo_school_new_person($db, $sd_box) : null;
		if ($sd_target === null) {
			exit('ko-not_authorised (new person)');
		}
		exit('ok-' . json_encode($sd_target, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP));
	case 'schedule_admin_get':
		school_schedule_run('schedule_admin_get', function () use ($db) { school_schedule_admin_get($db); });
		break;
	case 'schedule_period_save':
		school_schedule_run('schedule_period_save', function () use ($db) { school_schedule_period_save($db); });
		break;
	case 'schedule_period_delete':
		school_schedule_run('schedule_period_delete', function () use ($db) { school_schedule_period_delete($db); });
		break;
	case 'schedule_get':
		school_schedule_run('schedule_get', function () use ($db) { school_schedule_get($db); });
		break;
	case 'schedule_lesson_save':
		school_schedule_run('schedule_lesson_save', function () use ($db) { school_schedule_lesson_save($db); });
		break;
	case 'schedule_lesson_delete':
		school_schedule_run('schedule_lesson_delete', function () use ($db) { school_schedule_lesson_delete($db); });
		break;
	case 'schedule_teacher_toggle':
		school_schedule_run('schedule_teacher_toggle', function () use ($db) { school_schedule_teacher_toggle($db); });
		break;
	default:
		exit('ko-request_not_valid');
}
