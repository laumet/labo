<?php
// TIME ZONE of the application: dates written by PHP (audit log, content history, logs) and by the db (DEFAULT
// CURRENT_TIMESTAMP, NOW()) on the same clock; env LABO_TIMEZONE (e.g. Europe/Paris), default Europe/Zurich
// the db connection gets the offset of this zone (core/connect_db.php, labo_db_time_zone)
// readme: "Time zone"
const LABO_TIMEZONE_DEFAULT = 'Europe/Zurich';

function labo_timezone_name () {
	$tz = getenv('LABO_TIMEZONE');
	return is_string($tz) && $tz !== '' && in_array($tz, timezone_identifiers_list(), true) ? $tz : LABO_TIMEZONE_DEFAULT;
}

// offset of the zone now, for SET time_zone (no time zone tables needed in MariaDB): +01:00, +02:00 in summer
function labo_db_time_zone () {
	return date('P');
}

date_default_timezone_set(labo_timezone_name());
