<?php
// roles are in checkboxes
// the roles input of the Utilisateurs display can be disabled (save_row.php skips disabled inputs): the roles checked
// here are added to the saved columns at the end, so that roles, max_level and two_factors_authentication stay together
$roles_sent = isset($_POST['roles']);
if (isset($_POST['roles']) && $_POST['roles'] != null && $_POST['roles'] != '') {
	// we need to explode roles to define max_level
	$in_values = '';
	$incomming_roles = explode(',', $_POST['roles']);
	
	// get all roles to make security control :
	// abort if non existent role is submitted,
	// abort if higher role is submitted
	$d_roles = $db->prepare('SELECT role_short_name, level, two_factors_authentication FROM roles');
	$d_roles->execute();
	$roles = [];
	$levels = [];
	while ($role = $d_roles->fetch()) {
		$roles[] = $role['role_short_name'];
		$levels[$role['role_short_name']] = $role['level'];
	}

	// set max_level of roles and check if two-factor-authentication is required
	$two_fa = 0;
	foreach($incomming_roles as $k => $r) {
		if (!in_array($r, $roles)) {
			exit('ko-non_existent_role');
		} else if ($levels[$r] > $_SESSION['roles']['max_level']) {
			exit('ko-role_level_submitted_to_high_for_user');
		}
		
		if (strlen($in_values > 0)) {
			$in_values .= ', ';
		}
		$in_values .= ':iv' . $k;
		$in_values_tab['iv' . $k] = $r;
	}

	$d_max_level = $db->prepare('SELECT MAX(level) AS max_level, MAX(two_factors_authentication) as two_factors_authentication FROM roles WHERE role_short_name IN (' . $in_values . ')');
	$d_max_level->execute($in_values_tab);
	$max_level = $d_max_level->fetch(PDO::FETCH_ASSOC);

	if ($max_level) {
		$_POST['max_level'] = $max_level['max_level'];
		$_POST['two_factors_authentication'] = $max_level['two_factors_authentication'];
	} else {
		$_POST['max_level'] = 0;
		$_POST['two_factors_authentication'] = 0;
	}
} else if ($roles_sent) {
	// all roles unchecked: no access
	$_POST['roles'] = 'none';
	$_POST['max_level'] = '-1';
	$_POST['two_factors_authentication'] = 0;
}

// saved only when the form sent the roles (a form without roles keeps the roles and level of the user)
if ($roles_sent) {
	$inputs[] = ['column_name' => 'roles'];
	$inputs[] = ['column_name' => 'max_level'];
	$inputs[] = ['column_name' => 'two_factors_authentication'];
}

// new user created in this module: the password column is required, but the administrator doesn't choose it
// the hash of random bytes nobody knows: the user signs in with Microsoft (plugin MicrosoftConnection) or sets a
// password with "forgotten password"; always replaced here, so a password sent with the form is never saved
if (strpos($_POST['row_id'], 'new_row') !== false) {
	$_POST['password'] = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
	$inputs[] = ['column_name' => 'password'];
}

// the username (e-mail address) is unique: refused with a message instead of a database error
if (isset($_POST['username']) && is_string($_POST['username']) && $_POST['username'] !== '') {
	$d_same_username = $db->prepare('SELECT id FROM users WHERE username = :username AND id <> :id');
	$d_same_username->execute(array(
		'username' => $_POST['username'],
		'id' => strpos($_POST['row_id'], 'new_row') !== false ? 0 : (int) $_POST['row_id']
	));
	$same_username = $d_same_username->fetchColumn();
	$d_same_username->closeCursor();
	if ($same_username !== false) {
		exit('ko-user_exists');
	}
}
