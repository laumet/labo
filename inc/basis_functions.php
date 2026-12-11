<?php
require_once __DIR__ . '/../core/timezone.php'; // date_default_timezone_set before any date
function runPlugins ($file_name) {
    if (is_null($file_name)) { return false; }

    global $db;
    $path = __DIR__ . '/../';
    $plugins = scandir($path . 'plugins');
    if (is_countable($plugins) && count($plugins) > 2) {
        for ($i_p = 2; $i_p < count($plugins); $i_p++) {
            if (is_file($path . 'plugins/' . $plugins[$i_p] . '/' . $file_name)) {
                include $path . 'plugins/' . $plugins[$i_p] . '/' . $file_name;
            }
        }
    }
    return true;
}

function requireOncePlugins ($file_name) {
    if (is_null($file_name)) { return false; }

    global $db;
    $path = __DIR__ . '/../';
    $plugins = scandir($path . 'plugins');
    if (is_countable($plugins) && count($plugins) > 2) {
        for ($i_p = 2; $i_p < count($plugins); $i_p++) {
            if (is_file($path . 'plugins/' . $plugins[$i_p] . '/' . $file_name)) {
                require_once $path . 'plugins/' . $plugins[$i_p] . '/' . $file_name;
            }
        }
    }
    return true;
}

function getPluginsRepositories ($file_name) {
    if (is_null($file_name)) { return false; }

    $path = __DIR__ . '/../';
    $repo_list = [];

    $plugins = scandir($path . 'plugins');
    if (is_countable($plugins) && count($plugins) > 2) {
        for ($i_p = 2; $i_p < count($plugins); $i_p++) {
            if (is_file($path . 'plugins/' . $plugins[$i_p] . '/' . $file_name)) {
                $repo_list[] = $plugins[$i_p];
            }
        }
    }
    return $repo_list;
}

// FILE GALERY FONCTIONS /////////////////////////////////////////
function fileList ($fileList, $display = 'both', $path = '', $plugins = false) {
    global $db;

    $display = $display == null ? 'both' : $display;

    // define content to display
    $db_query_array = array(
        'from' => 'files',
        'inner_join' => [],
        'where' => ['logical_delete = 0'],
        'order' => [],
    );
    $db_query_values = array();

    // prepare content
    $fl = '';
    
    // get all files
    if ($fileList != null && $fileList != '' &&strlen($fileList) > 0) {

        $files_ids = explode(',', $fileList);
        $in = '';
        $i = 0;
        foreach($files_ids as $v) {
            if (strlen($in) > 0) {$in .= ', '; }
            $in .= ':f' . $i;
            $db_query_values['f' . $i] = $v;
            $i++;
        }
        $db_query_array['where'][] = 'id in (' . $in . ')';        
        

        // run (if existing) plugin "get_file_galery_edit_list_db_query"
        $plugins = getPluginsRepositories('get_file_galery_edit_list_db_query.php');
        if (is_countable($plugins)) {
            foreach($plugins as $p) {
                include __DIR__ . '/../plugins/' . $p . '/get_file_galery_edit_list_db_query.php';
            }
        }

        // create request
        $string_request = 'SELECT * FROM ' . $db_query_array['from'];

        if (count($db_query_array['inner_join']) > 0) {
            // if adding inner_join from plugin => write "INNER JOIN ..."
            foreach($db_query_array['inner_join'] as $v) {
                $string_request .= ' ' . $v;
            }
        }
        if (count($db_query_array['where']) > 0) {
            $where = ' WHERE';
            foreach($db_query_array['where'] as $v) {
                $where .= strlen($where) > 6 ? ' AND' : '';
                $where .= ' ' . $v;
            }
            $string_request .= $where;
        }
           if (count($db_query_array['order']) > 0) {
            $order_by = ' ORDER BY';
            foreach($db_query_array['order'] as $v) {
                $order_by .= strlen($where) > 9 ? ' ,' : '';
                $order_by .= ' ' . $v;
            }
            $string_request .= $order_by;
        }

        // execute request
        $d_request = $db->prepare($string_request);
        if (!$d_request->execute($db_query_values)) {
            $fl = 'Problème rencontré...';
        }
       
        $request = $d_request->fetchAll(PDO::FETCH_ASSOC);
        if (is_countable($request) && count($request) > 0) {
            foreach($request as $v) {
                $selected = false;
                $fl .= '<fileelement data-id="' . $v['id'] . '" ';
                $fl .= $selected ? 'selected ' : '';
                $fl .= '>';
                $thumb = $v['thumbnail'] != 'doc' ? 'data:image/jpeg;base64,' . $v['thumbnail'] : 'icons/doc.svg';
                $filename = $v['download_name'] != null && $v['download_name'] != '' ? $v['download_name'] : $v['file_name'];
                $fl .= '<img src=' . $thumb . '>';
                $fl .= '<a href="' . labo_url('file_swap.php') . '?f=' . $v['id'] . '" target="_blank" >' . $filename . '</a>';
                $fl .= '</fileelement>';
            }
        }
    }
    return $fl;
}

// languages available on the site (a lang/xx.json file must exist for each)
const LABO_LANGS = array('en', 'fr', 'de');

// keys of a closed json (display: "input": {"type": "json", "keys": ...}), opened with one field per key
// keys: a list ["code", "label"] or a text "code, label"; a name starting with @ is an external list (labo_json_key_list),
// e.g. "@langs" => en, fr, de; lists and names can be mixed: ["code", "@langs"]
function labo_json_keys ($keys) {
    if (is_string($keys)) { $keys = explode(',', $keys); }
    if (!is_array($keys)) { return array(); }
    $result = array();
    foreach ($keys as $key) {
        if (!is_string($key) && !is_int($key)) { continue; }
        $key = trim((string) $key);
        if ($key === '') { continue; }
        if ($key[0] !== '@') {
            $result[] = $key;
            continue;
        }
        $list = labo_json_key_list(substr($key, 1));
        if ($list === null) {
            if (function_exists('labo_log')) {
                labo_log('core', 'Unknown key list of a json input.', array('list' => $key));
            }
            continue;
        }
        foreach ($list as $item) { $result[] = (string) $item; }
    }
    return array_values(array_unique($result));
}

// external lists of keys for the closed json: add a case to offer a new list
function labo_json_key_list ($name) {
    switch ($name) {
        case 'langs' : return LABO_LANGS;
    }
    return null;
}

// TRANSLATED TEXTS of the configuration (label, placeholder of the display, titles of modules and pages)
// a plain text, or one text per language: {"fr": "Niveau", "en": "Level", "de": "Stufe"}
// (an array of a decoded display, or a JSON text saved in a column by the inputs lang_text / closed json)

// texts per language of a value, null for a plain text (only an object with at least one key of LABO_LANGS)
function labo_text_langs ($value) {
    if (is_string($value) && strlen($value) > 1 && $value[0] === '{') {
        $value = json_decode($value, true);
    }
    if (!is_array($value) || !$value) { return null; }
    $langs = array();
    foreach ($value as $lang => $text) {
        if (!is_string($lang) || !is_scalar($text)) { return null; }
        if (in_array($lang, LABO_LANGS, true)) { $langs[$lang] = (string) $text; }
    }
    return $langs ? $langs : null;
}

// text in the language of the page; missing (or empty): english, then the first text given
function labo_text ($value) {
    $langs = labo_text_langs($value);
    if ($langs === null) {
        return is_scalar($value) ? (string) $value : '';
    }
    $lang = labo_lang();
    if (isset($langs[$lang]) && $langs[$lang] !== '') { return $langs[$lang]; }
    if (isset($langs['en']) && $langs['en'] !== '') { return $langs['en']; }
    foreach ($langs as $text) {
        if ($text !== '') { return $text; }
    }
    return '';
}

// attribute of an element showing a translated text, so the language switcher changes it without reload (labTranslate,
// js/labo_basis.js): data-lang-text (content), data-lang-placeholder, data-lang-title; '' for a plain text
function labo_text_attr ($value, $target = 'text') {
    $langs = labo_text_langs($value);
    if ($langs === null) { return ''; }
    return ' data-lang-' . $target . '="' . htmlspecialchars(json_encode($langs), ENT_QUOTES, 'UTF-8') . '"';
}

// define the language of the page: session, then browser language, then english
function labo_lang () {

    if (isset($_SESSION['lang']) && in_array($_SESSION['lang'], LABO_LANGS)) {
        return $_SESSION['lang'];
    }

    if (isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
        foreach (explode(',', $_SERVER['HTTP_ACCEPT_LANGUAGE']) as $l) {
            $l = strtolower(substr(trim($l), 0, 2));
            if (in_array($l, LABO_LANGS)) {
                return $l;
            }
        }
    }

    return 'en';
}

// texts of a language from lang/xx.json (loaded once per request)
function labo_texts ($lang) {
    static $texts = array();

    if (!isset($texts[$lang])) {
        $texts[$lang] = array();
        $file = __DIR__ . '/../lang/' . $lang . '.json';
        if (in_array($lang, LABO_LANGS) && is_file($file)) {
            $content = json_decode(file_get_contents($file), true);
            if (is_array($content)) {
                // {name}: name of the project (branding/branding.json)
                $texts[$lang] = str_replace('{name}', labo_brand('name'), $content);
            }
        }
    }

    return $texts[$lang];
}

// text of a key in the page language, english as fallback, the key itself if missing (escaped for html)
function labo_t ($key) {
    $texts = labo_texts(labo_lang());
    if (!isset($texts[$key])) {
        $texts = labo_texts('en');
    }
    $text = isset($texts[$key]) ? $texts[$key] : $key;

    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// features that can be switched on (true) or off (false) in default/features.json
// values used when the file or a key is missing
const LABO_FEATURES_DEFAULT = array(
    'create_account' => false,
    'forgotten_password' => true,
    'lang_switcher' => true
);

function labo_feature ($name) {
    static $features = null;

    if ($features === null) {
        $features = LABO_FEATURES_DEFAULT;
        $file = __DIR__ . '/../default/features.json';
        if (is_file($file)) {
            $content = json_decode(file_get_contents($file), true);
            if (is_array($content)) {
                // only known features, only true/false values
                foreach (LABO_FEATURES_DEFAULT as $k => $v) {
                    if (isset($content[$k]) && is_bool($content[$k])) {
                        $features[$k] = $content[$k];
                    }
                }
            }
        }
    }

    return isset($features[$name]) && $features[$name] === true;
}

// url of the project root (where the entry points index.php, labo_swap.php and file_swap.php are), with an optional path
function labo_url ($path = '') {
    return rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/' . $path;
}

// branding of the project: folder branding/ (see branding/readme.txt)
// values used when the file or a value is missing
const LABO_BRAND_DEFAULT = array(
    'name' => 'LABO',
    'description' => '',
    'contact_email' => '',
    'logo' => 'logo.svg',
    'logo_login' => 'logo_login.svg',
    'theme_color' => '#ffffff',
    'background_color' => '#ffffff'
);

function labo_brand_settings ($file) {
    $brand = LABO_BRAND_DEFAULT;
    $content = is_file($file) ? json_decode(file_get_contents($file), true) : null;
    foreach ($brand as $k => $default) {
        if (is_array($content) && isset($content[$k]) && is_string($content[$k])) {
            // no line breaks: the name is also used in mail subjects
            $brand[$k] = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $content[$k]));
        }
    }
    foreach (array('logo', 'logo_login') as $k) {
        // a file name, never a path
        if (!preg_match('/^[A-Za-z0-9_-][A-Za-z0-9_.-]*$/D', $brand[$k])) {
            $brand[$k] = LABO_BRAND_DEFAULT[$k];
        }
    }
    if ($brand['name'] === '') {
        $brand['name'] = LABO_BRAND_DEFAULT['name'];
    }
    return $brand;
}

// value of branding.json, not escaped
function labo_brand ($key) {
    static $brand = null;
    if ($brand === null) {
        $brand = labo_brand_settings(__DIR__ . '/../branding/branding.json');
    }
    return $brand[$key];
}

// value of branding.json, escaped for html
function labo_brand_html ($key) {
    return htmlspecialchars(labo_brand($key), ENT_QUOTES, 'UTF-8');
}

// url of a file of branding/, with its date: a changed file is loaded at once
function labo_brand_url ($file) {
    $path = __DIR__ . '/../branding/' . $file;
    return labo_url('branding/' . $file) . (is_file($path) ? '?v=' . filemtime($path) : '');
}

// icons and manifest, for the head of every page
function labo_brand_head () {
    // project name, also read by js/labo_basis.js for the texts
    $h = '<meta name="application-name" content="' . labo_brand_html('name') . '">' . "\n";
    $h .= '<link rel="icon" type="image/x-icon" href="' . labo_brand_url('icons/favicon.ico') . '">' . "\n";
    $h .= '<link rel="apple-touch-icon" sizes="180x180" href="' . labo_brand_url('icons/apple-touch-icon.png') . '">' . "\n";
    $h .= '<link rel="icon" type="image/png" sizes="32x32" href="' . labo_brand_url('icons/favicon-32x32.png') . '">' . "\n";
    $h .= '<link rel="icon" type="image/png" sizes="16x16" href="' . labo_brand_url('icons/favicon-16x16.png') . '">' . "\n";
    return $h . '<link rel="manifest" href="' . labo_url('index.php?page=manifest') . '">' . "\n";
}

// web app manifest (name and icons of the installed app)
function labo_brand_manifest () {
    $icons = array();
    foreach (array('192x192', '512x512') as $size) {
        $icons[] = array('src' => labo_brand_url('icons/android-chrome-' . $size . '.png'), 'sizes' => $size, 'type' => 'image/png');
    }
    return array(
        'name' => labo_brand('name'), 'short_name' => labo_brand('name'), 'icons' => $icons, 'start_url' => labo_url(), 'scope' => labo_url(),
        'theme_color' => labo_brand('theme_color'), 'background_color' => labo_brand('background_color'), 'display' => 'standalone'
    );
}

// true when a user is logged in (same check for pages, ajax actions and files)
function labo_is_connected () {
    return isset($_SESSION['user']) &&
        isset($_SESSION['user']['username']) &&
        isset($_SESSION['roles']) &&
        $_SESSION['roles'];
}

// personal display settings of a user (users.settings, JSON), loaded in the session at login
// each key has a check: a value that does not pass it is refused when saved and ignored when read
//   menu_width: width of the menu and of the left part of the top bar, in vw (default in main.css: 20)
//               0 = only the icons (--menu-icons-w in main.css)
//               -1 = menu hidden, a hooker on the left brings it back; the bar keeps the icons width
//   menu_zoom: zoom of the bar and the menu (Ctrl + wheel or Ctrl + - 0 over them), 1 = 100 %
//   module_zoom: zoom of each module (Ctrl + wheel or Ctrl + - 0 over the editor): {"generator id": zoom}
// 'also': values accepted out of min-max; 'map': a value per generator id (at most 'max_keys')
const LABO_USER_SETTINGS = array(
    'menu_width' => array('min' => 10, 'max' => 50, 'also' => array(0, -1)),
    'menu_zoom' => array('min' => 0.5, 'max' => 2),
    'module_zoom' => array('min' => 0.5, 'max' => 2, 'map' => true, 'max_keys' => 500)
);

// valid number for a rule, or null
function labo_user_setting_number ($rule, $value) {
    if (!is_numeric($value)) {
        return null;
    }
    $value = round((float) $value, 2);
    if (isset($rule['also']) && in_array($value, $rule['also'])) {
        return $value;
    }
    return $value >= $rule['min'] && $value <= $rule['max'] ? $value : null;
}

// valid value of a setting, or null (unknown key or value out of range)
// map: only the entries with a generator id (digits) and a valid number are kept, null if none
function labo_user_setting_clean ($key, $value) {
    if (!isset(LABO_USER_SETTINGS[$key])) {
        return null;
    }
    $rule = LABO_USER_SETTINGS[$key];
    if (empty($rule['map'])) {
        return labo_user_setting_number($rule, $value);
    }
    if (!is_array($value)) {
        return null;
    }
    $map = array();
    foreach ($value as $id => $number) {
        $number = labo_user_setting_number($rule, $number);
        if (preg_match('/^[0-9]{1,11}$/D', (string) $id) && $number !== null && count($map) < $rule['max_keys']) {
            $map[(string) $id] = $number;
        }
    }
    return $map ? $map : null;
}

// settings read from the JSON of the users table, only the valid ones are kept
function labo_user_settings_decode ($json) {
    $settings = array();
    $data = is_string($json) ? json_decode($json, true) : null;
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            $clean = labo_user_setting_clean($key, $value);
            if ($clean !== null) {
                $settings[$key] = $clean;
            }
        }
    }
    return $settings;
}

// setting of the connected user, or $default when not set
function labo_user_setting ($key, $default = null) {
    return isset($_SESSION['user']['settings'][$key]) ? $_SESSION['user']['settings'][$key] : $default;
}

// css rules of the module zooms: <module index="id"> (page_with_modules), <wrapper content="id"> (single_generator_per_page)
// also written by js/script.js (labModuleZoom) in the same <style id="module_zoom_style"> after a change
function labo_module_zoom_rules ($map) {
    $css = '';
    foreach ($map as $id => $zoom) {
        $css .= 'module[index="' . (int) $id . '"], editor > wrapper[content="' . (int) $id . '"] {--module-zoom: ' . (float) $zoom . ';}';
    }
    return $css;
}

// inline css for the settings of the connected user, printed in the head of the LABO page
function labo_user_settings_css () {
    $css = '';
    $width = labo_user_setting('menu_width');
    if ($width !== null) {
        if ($width == -1) {
            $css .= '--menu-w: 0px; --bar-left-w: var(--menu-icons-w);';
        } else {
            $css .= '--menu-w: ' . ($width == 0 ? 'var(--menu-icons-w)' : $width . 'vw') . ';';
        }
    }
    $menu_zoom = labo_user_setting('menu_zoom');
    if ($menu_zoom !== null) {
        $css .= '--menu-zoom: ' . $menu_zoom . ';';
    }
    $html = $css === '' ? '' : '<style>body {' . $css . '}</style>';
    // always written: js updates it and reads the saved zooms from data-zooms
    $zooms = labo_user_setting('module_zoom', array());
    $html .= '<style id="module_zoom_style" data-zooms="' . htmlspecialchars(json_encode((object) $zooms), ENT_QUOTES, 'UTF-8') . '">' . labo_module_zoom_rules($zooms) . '</style>';
    return $html;
}

// data management mode, chosen in default/labo_settings.json BEFORE the first setup (see readme.txt)
//   single_generator_per_page: one generator line = one menu page (legacy, default)
//   page_with_modules: a page (table pages) groups several generator lines (modules)
// the first setup saves the mode in the table labo_settings; afterwards both values must stay identical
const LABO_DATA_MODES = array('single_generator_per_page', 'page_with_modules');
const LABO_DATA_MODE_DEFAULT = 'single_generator_per_page';

// mode written in the settings file: default if the file or the value is missing, null if the value is unknown
function labo_configured_data_mode ($file = null) {
    $file = $file === null ? __DIR__ . '/../default/labo_settings.json' : $file;
    if (!is_file($file)) {
        return LABO_DATA_MODE_DEFAULT;
    }
    $settings = json_decode(file_get_contents($file), true);
    if (!is_array($settings)) {
        return null;
    }
    if (!isset($settings['data_management_mode'])) {
        return LABO_DATA_MODE_DEFAULT;
    }
    return in_array($settings['data_management_mode'], LABO_DATA_MODES, true) ? $settings['data_management_mode'] : null;
}

// mode to use, from the settings file and the mode saved at installation (null: installed before this setting existed)
// returns array(mode, error key); the mode is never guessed from the content of the database
function labo_resolve_data_mode ($configured, $installed) {
    if ($configured === null) {
        return array(null, 'data_mode_invalid');
    }
    if ($installed === null) {
        // installation older than the setting: it is a single_generator_per_page installation
        return $configured === LABO_DATA_MODE_DEFAULT ? array($configured, null) : array(null, 'data_mode_not_installed');
    }
    if (!in_array($installed, LABO_DATA_MODES, true)) {
        return array(null, 'data_mode_invalid');
    }
    if ($installed !== $configured) {
        return array(null, 'data_mode_mismatch');
    }
    return array($installed, null);
}

// mode saved in the database at installation (null if not saved)
function labo_installed_data_mode ($db) {
    try {
        $d_mode = $db->prepare('SELECT setting_value FROM labo_settings WHERE setting_key = :k AND logical_delete = 0');
        $d_mode->execute(array('k' => 'data_management_mode'));
        $mode = $d_mode->fetchColumn();
        return $mode === false ? null : $mode;
    } catch (PDOException $e) {
        // 42S02: no labo_settings table => installation older than the setting
        if ($e->getCode() === '42S02') {
            return null;
        }
        throw $e;
    }
}

// mode of the running LABO (stops the request if the settings file and the installation disagree)
function labo_data_mode () {
    static $mode = null;
    global $db;

    if ($mode === null) {
        list($resolved, $error) = labo_resolve_data_mode(labo_configured_data_mode(), labo_installed_data_mode($db));
        if ($error !== null) {
            if (function_exists('labo_log')) {
                labo_log('core', 'Data management mode problem.', array('error' => $error));
            }
            exit('ko-' . $error);
        }
        $mode = $resolved;
    }
    return $mode;
}

function labo_page_mode () {
    return labo_data_mode() === 'page_with_modules';
}

// VIEW DATE: the date the content is shown at (button next to "see as", modules/js/view_date.js, to_do = view_date):
// session labo_view_date (Y-m-d), today if none. Modules use it in request_where through the request value
// "VIEW_DATE=>" (stringToSession). A past date is read only: no edit, add or delete in the modules
// (labo_apply_module_rights, defineContent), the write actions refused (labo_actions.php) and no data write logged
// (labo_audit refuses insert, update, delete and restore, so the write is rolled back)
function labo_view_date_valid ($date) {
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
        return false;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date && $date >= '1900-01-01' && $date <= '2199-12-31';
}

function labo_view_date () {
    $date = isset($_SESSION['labo_view_date']) ? $_SESSION['labo_view_date'] : '';
    return labo_view_date_valid($date) ? $date : date('Y-m-d');
}

function labo_view_date_read_only () {
    return labo_view_date() < date('Y-m-d');
}

