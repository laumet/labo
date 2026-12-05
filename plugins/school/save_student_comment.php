<?php
// save action of the module Comments of the page Students (school_student_comments, table school_child_comment):
// everyone with the module can add a comment; its author (logged-in user, never a "see as" user) is written by the
// server and never changed; only the author can change a comment; included by save_row.php before the write
$sc_me = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : 0;
if ($update) {
	$sc_d = $db->prepare('SELECT author_user_id FROM school_child_comment WHERE id = :id');
	$sc_d->execute(array('id' => $_POST['row_id']));
	if ((int) $sc_d->fetchColumn() !== $sc_me || $sc_me === 0) {
		exit('ko-comment_not_yours');
	}
	unset($_POST['author_user_id']);
} else {
	$inputs[] = array('column_name' => 'author_user_id', 'input' => array('type' => 'hidden'));
	$_POST['author_user_id'] = $sc_me;
}
