<?php
// menu of the data management mode page_with_modules (included by modules/labo_page.php)
// one hidden tab and one section, so that js/script.js opens the first entry as in single_generator_per_page
// $blocs: pages of the logged-in user (labo_define_pages_menu)
// homepage only for a role that exists in the roles table (display_roles, modules/inc/constructor.php defineRoles):
// the server refuses the homepage of an unknown role (check_hability.php)
$home_roles = array_values(array_intersect(labo_session_user_roles(), isset($_SESSION['display_roles']) && is_array($_SESSION['display_roles']) ? $_SESSION['display_roles'] : array()));
$home_role = count($home_roles) > 0 ? $home_roles[0] : '';

// menu entry of a page
// translated title (pages.title saved by lang_text or a closed json): text of the page language, the others for the switcher
function labo_page_menu_bloc ($page) {
    $page_title = htmlspecialchars(labo_text($page['title']), ENT_QUOTES, 'UTF-8');
    $langs = labo_text_langs($page['title']);
    $escaped = $langs ? array_map(function ($t) { return htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); }, $langs) : null;
    return '<bloc index="page_' . (int) $page['id'] . '" role="pages" title="' . $page_title . '"' . labo_text_attr($langs, 'title') . '>'
        . labo_menu_bloc_content($page_title, $page['icon'], '', labo_text_attr($escaped)) . '</bloc>';
}
?>
        <tabs class="hidden">
            <tab class="hidden" role="pages"><?php echo labo_t('menu.pages'); ?></tab>
        </tabs>
        <spaces>
            <section role="pages" activerole>
<?php
if ($home_role !== '') {
    echo '<bloc index="homepage_' . htmlspecialchars($home_role, ENT_QUOTES, 'UTF-8') . '" role="pages" title="' . labo_t('menu.homepage') . '" data-i18n-title="menu.homepage">' . labo_menu_bloc_content(labo_t('menu.homepage'), labo_url('modules/icons/home.svg'), 'menu.homepage') . '</bloc>';
}
$bottom_pages = array();
foreach ($blocs as $page) {
    // tab_order below 0: not in the menu, the page is opened from another one (splash of a person, plugin school;
    // labo_menu_is_hidden, modules/inc/page_modules.php)
    if (labo_menu_is_hidden($page['order'])) {
        continue;
    }
    // tab_order 999 or more: bottom section (labo_menu_is_bottom, modules/inc/page_modules.php)
    if (labo_menu_is_bottom($page['order'])) {
        $bottom_pages[] = $page;
        continue;
    }
    echo labo_page_menu_bloc($page);
}
?>
            </section>
        </spaces>
<?php
if (count($bottom_pages) > 0) {
    echo '        <menubottom><section role="pages" activerole>';
    foreach ($bottom_pages as $page) {
        echo labo_page_menu_bloc($page);
    }
    echo '</section></menubottom>' . "\n";
}
?>
