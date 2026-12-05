<?php
// search of the top bar (to_do = search, js/search.js): results of the plugins the user can open, JSON
// modules/inc/search_functions.php; included by modules/labo_actions.php (logged-in user)
require_once __DIR__ . '/search_functions.php';

$search_results = labo_search_run($db, isset($_POST['q']) ? $_POST['q'] : '', realpath(__DIR__ . '/../..'));
exit('ok-' . json_encode($search_results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP));
