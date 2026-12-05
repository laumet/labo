<?php
// requests of the plugin confidential (to_do = plugin_job, plugin = confidential, modules/labo_actions.php), holders of
// the pass only (the logged-in user, never "see as"):
//   plugin_job = get   field (table:row:column) => the roles and users, those allowed, restricted or not
//   plugin_job = save  field, roles (short names), users (ids), comma lists; both empty: no restriction (deleted
//                      logically). Written with the audit log and the content history (modules/inc/save_related.php)
require_once __DIR__ . '/confidential_functions.php';
require_once __DIR__ . '/../../modules/inc/save_related.php';

$cf_me = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : 0;
if (!labo_confidential_is_holder($db, $cf_me)) {
	exit('ko-not_authorised (confidential)');
}
if (!isset($_POST['token'], $_SESSION['confidential_token']) || !is_string($_POST['token']) || !hash_equals($_SESSION['confidential_token'], $_POST['token'])) {
	exit('ko-not_authorised (confidential token)');
}
$cf_cell = labo_confidential_cell(isset($_POST['field']) ? $_POST['field'] : null);
if ($cf_cell === null || in_array($cf_cell['column'], array('id', 'creation_date', 'modification_date', 'logical_delete', 'can_not_be_deleted'), true)
	|| in_array($cf_cell['table'], array('confidential_field', 'confidential_holder', 'audit_log', 'content_history'), true)) {
	exit('ko-request_not_valid (confidential field)');
}
// the field is a column of an existing row
$cf_d = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
$cf_d->execute(array('t' => $cf_cell['table'], 'c' => $cf_cell['column']));
if ((int) $cf_d->fetchColumn() !== 1) {
	exit('ko-request_not_valid (confidential column)');
}
$cf_d = $db->prepare('SELECT COUNT(*) FROM `' . $cf_cell['table'] . '` WHERE id = :id');
$cf_d->execute(array('id' => $cf_cell['row']));
if ((int) $cf_d->fetchColumn() !== 1) {
	exit('ko-request_not_valid (confidential row)');
}
$cf_d = $db->prepare('SELECT * FROM confidential_field WHERE table_name = :t AND row_id = :r AND column_name = :c');
$cf_d->execute(array('t' => $cf_cell['table'], 'r' => $cf_cell['row'], 'c' => $cf_cell['column']));
$cf_field = $cf_d->fetch(PDO::FETCH_ASSOC) ?: null;
$cf_roles = $db->query('SELECT role_short_name AS short, role_name AS name FROM roles WHERE logical_delete = 0 ORDER BY level DESC, role_name')->fetchAll(PDO::FETCH_ASSOC);
$cf_users = $db->query('SELECT id, name, lastname, username FROM users WHERE logical_delete = 0 ORDER BY lastname, name')->fetchAll(PDO::FETCH_ASSOC);

switch ($_POST['plugin_job']) {
	case 'get':
		$active = $cf_field !== null && (int) $cf_field['logical_delete'] === 0;
		$allowed_roles = $active ? labo_confidential_list($cf_field['allowed_roles']) : array();
		$allowed_users = $active ? labo_confidential_list($cf_field['allowed_users']) : array();
		exit('ok-' . json_encode(array(
			'restricted' => $active,
			'roles' => array_map(function ($r) use ($allowed_roles) {
				return array('short' => $r['short'], 'name' => labo_text($r['name']), 'checked' => in_array($r['short'], $allowed_roles, true)); }, $cf_roles),
			'users' => array_map(function ($u) use ($allowed_users) {
				return array('id' => (int) $u['id'], 'name' => trim($u['name'] . ' ' . $u['lastname']) !== '' ? trim($u['lastname'] . ' ' . $u['name']) : $u['username'],
					'checked' => in_array((string) $u['id'], $allowed_users, true)); }, $cf_users)
		), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP));
	case 'save':
		$known_roles = array_column($cf_roles, 'short');
		$known_users = array_map('strval', array_column($cf_users, 'id'));
		$roles = array_values(array_intersect(labo_confidential_list(isset($_POST['roles']) ? $_POST['roles'] : ''), $known_roles));
		$users = array_values(array_intersect(labo_confidential_list(isset($_POST['users']) ? $_POST['users'] : ''), $known_users));
		$values = array('allowed_roles' => implode(',', $roles), 'allowed_users' => implode(',', $users),
			'logical_delete' => count($roles) + count($users) > 0 ? 0 : 1);
		if ($cf_field === null && $values['logical_delete'] === 1) {
			exit('ok-done');
		}
		$gid = $db->query('SELECT id FROM generator WHERE text_id = "confidential_fields" ORDER BY id LIMIT 1')->fetchColumn();
		try {
			$db->beginTransaction();
			$written = labo_save_related($db, 'confidential_field', $cf_field !== null ? (int) $cf_field['id'] : null,
				$values + ($cf_field === null ? array('table_name' => $cf_cell['table'], 'row_id' => $cf_cell['row'], 'column_name' => $cf_cell['column']) : array()),
				$gid !== false ? (int) $gid : null);
			if (!is_int($written)) {
				$db->rollBack();
				labo_audit_release($db);
				exit($written);
			}
			$db->commit();
			labo_audit_release($db);
		} catch (PDOException $e) {
			if ($db->inTransaction()) { $db->rollBack(); }
			labo_log('database', 'Restriction of a field not saved.', array('error' => $e->getMessage()));
			exit('ko-fail_writing_in_db');
		}
		exit('ok-done');
}
exit('ko-request_not_valid (confidential job)');
