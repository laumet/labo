<?php
// field access of the plugin confidential (modules/inc/field_access.php): the restricted cells among the cells asked,
// and those the viewer can't see (holders of the pass see them all)
require_once __DIR__ . '/confidential_functions.php';

function labo_field_access_confidential ($db, array $viewer, array $keys) {
	$out = array('restricted' => array(), 'hidden' => array());
	if (!labo_confidential_ready($db)) {
		return $out;
	}
	$asked = array_flip($keys);
	$by_table = array();
	foreach ($keys as $key) {
		$c = labo_confidential_cell($key);
		if ($c !== null) {
			$by_table[$c['table']][$c['row']] = true;
		}
	}
	$holder = labo_confidential_is_holder($db, $viewer['id']);
	foreach ($by_table as $table => $ids) {
		foreach (array_chunk(array_keys($ids), 500) as $chunk) {
			$values = array('t' => $table);
			$in = array();
			foreach ($chunk as $i => $id) {
				$in[] = ':r' . $i;
				$values['r' . $i] = $id;
			}
			$d = $db->prepare('SELECT row_id, column_name, allowed_roles, allowed_users FROM confidential_field
				WHERE logical_delete = 0 AND table_name = :t AND row_id IN (' . implode(', ', $in) . ')');
			$d->execute($values);
			foreach ($d->fetchAll(PDO::FETCH_ASSOC) as $f) {
				$key = $table . ':' . (int) $f['row_id'] . ':' . $f['column_name'];
				if (!isset($asked[$key])) {
					continue;
				}
				$out['restricted'][] = $key;
				if (!$holder && !labo_confidential_allowed($f, $viewer)) {
					$out['hidden'][] = $key;
				}
			}
		}
	}
	return $out;
}
