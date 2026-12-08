<?php
// LABO application page, included by index.php when a user is logged in, never called directly
chdir(__DIR__);

error_reporting(E_ALL);
ini_set('display_errors', '0');
// exit("fini fertig");

if (!isset($_SESSION['roles'])) {
    $_SESSION['state'] = 'unconnected';
}

if (!isset($_SESSION['user']) || !isset($_SESSION['user']['username']) || !isset($_SESSION['roles']) || !$_SESSION['roles'])
{
    header('Location: ' . labo_url());
    exit();
} else {

    $_SESSION['authorized'] = false;

    require_once __DIR__ . '/inc/connect_db.php';

    require_once __DIR__ . '/../inc/basis_functions.php';

    require_once __DIR__ . "/inc/constructor.php";
    
    include __DIR__ . '/../inc/site_default.php';

    include __DIR__ . '/inc/labo_head.php';

    runPlugins('labo_head.php');
?>
<div id="sessid" sessid="<?php echo session_id(); ?>"></div>
<?php include __DIR__ . '/inc/top_bar.php'; ?>
    <!-- <install></install> -->
    <!-- <page mode="menu">
    </page> -->
    
<page>
    <splashanchor class="hidden">
        <splashcloser></splashcloser>
        <splashbg></splashbg>
        <splashcontainer></splashcontainer>
    </splashanchor>
    <!-- before the menu: when the menu is hidden (setting menu_width -1), the resizer becomes the hooker and hides it (css ~) -->
    <div id="menu_resizer"<?php echo labo_user_setting('menu_width') === -1.0 ? ' class="hooker"' : ''; ?> title="<?php echo labo_t('bar.menu_resize'); ?>" data-i18n-title="bar.menu_resize"></div>
    <menu>
<?php
    // page_with_modules: one menu entry per page (modules/inc/page_menu.php)
    if (labo_page_mode()) {
        include __DIR__ . '/inc/page_menu.php';
    } else {
?>
        <tabs<?php 
            // tab visible only when more of 1
            if (count($roles) == 1) {
                echo ' class="hidden"';
            }
            ?>> <!-- HTML -->
            <!-- php -->
            <?php
                foreach ($roles as $role) {
                    $role_title = count($roles) > 2 ? $role['role_short_name_display'] : $role['role_name'];
                    echo '<tab ';
                    if (count($roles) == 1) { echo ' class="hidden" '; }
                    echo 'level="' . $role['id'] . '" role="' . $role['role_short_name'] . '" >' . $role_title . '</tab>';
                }
            ?>
        </tabs>
        <spaces>
            <!--php? -->
<?php
            /*
            echo '<pre>';
            var_dump($blocs);
            echo '</pre>';
            */
            // section 999 or more: bottom section of the menu, written after spaces (labo_menu_is_bottom)
            $bottom_blocs = array();
            if (is_array($blocs)) {
                $bottom_blocs = array_values(array_filter($blocs, function ($b) { return labo_menu_is_bottom($b['section']); }));
                $blocs = array_values(array_filter($blocs, function ($b) { return !labo_menu_is_bottom($b['section']); }));
            }
            if (is_array($blocs) && count($blocs) > 0) {
            $previous_section = $blocs[0]['section'];
            $previous_user_type = $blocs[0]['user_type'];
            $active_table = true;
            $active_role = $blocs[0]['user_type'];

            // each role start with access to homepage of role
            echo '<section role="' . $blocs[0]['user_type'] . '" >';
            echo '<bloc index="homepage_' . $blocs[0]['user_type'] . '" role="' . $blocs[0]['user_type'] . '" title="ACCUEIL - ' . $blocs[0]['role_name'] . '">' . labo_menu_bloc_content('ACCUEIL - ' . $blocs[0]['role_name'], labo_url('modules/icons/home.svg')) . '</bloc>';
            echo '</section>';

            echo '<section role="' . $blocs[0]['user_type'] . '">';
            foreach ($blocs as $b) {
                $display_bloc = true;
                if ($_SESSION['roles']['max_level'] < 90 && $b['conditional_display'] != null && $b['conditional_display'] != '' && $b['conditional_display'] != 'null') {
                    $display_bloc = checkDisplay($b['conditional_display']);
                }

                $section = $b['section'];
                $user_type = $b['user_type'];
                if ($display_bloc == true && ($section != $previous_section || $user_type != $previous_user_type)) {
                    echo '</section>';
                    
                    // each role start with access to homepage of role => check if role changes
                    if ($user_type != $previous_user_type) {
                        echo '<section role="' . $b['user_type'] . '"';
                        if ($b['user_type'] == $active_role) {
                            echo ' activerole';
                        }
                        echo ' >';
                        echo '<bloc index="homepage_' . $b['user_type'] . '" role="' . $b['user_type'] . '" title="ACCUEIL - ' . $b['role_name'] . '">' . labo_menu_bloc_content('ACCUEIL - ' . $b['role_name'], labo_url('modules/icons/home.svg')) . '</bloc>';
                        echo '</section>';
                    }

                    echo '<section role="' . $b['user_type'] . '"';
                    if ($b['user_type'] == $active_role) {
                        echo ' activerole';
                    }
                    echo ' >';

                    $previous_section = $section;
                    $previous_user_type = $user_type;
                }

                if ($display_bloc == true) {
                    echo '<bloc index="' . $b['id'] . '" role="' . $b['user_type'] . '" ';
                    
                    if ($active_table) {
                        echo 'activetable ';
                        $active_table = false;
                    }
                    
                    echo 'title="' . htmlspecialchars(strip_tags(labo_text($b['title'])), ENT_QUOTES, 'UTF-8') . '"' . labo_text_attr($b['title'], 'title') . '>' . labo_menu_bloc_content(labo_text($b['title']), (string) $b['icon'], '', labo_text_attr($b['title'])) . '</bloc>';
                }
            }
            echo "</section>";
            } else {
            // no bloc to display: still give each role/menu its ACCUEIL homepage link
            $first_role = true;
            foreach ($roles as $role) {
                echo '<section role="' . $role['role_short_name'] . '"';
                // mark first role as active so its section is visible even before JS runs
                if ($first_role) {
                    echo ' activerole';
                    $first_role = false;
                }
                echo ' >';
                echo '<bloc index="homepage_' . $role['role_short_name'] . '" role="' . $role['role_short_name'] . '" title="ACCUEIL - ' . $role['role_name'] . '">' . labo_menu_bloc_content('ACCUEIL - ' . $role['role_name'], labo_url('modules/icons/home.svg')) . '</bloc>';
                echo '</section>';
            }
            }
?>
        </spaces>
<?php
        // bottom section: one section per role, shown with the tab of the role (activeRole in js/script.js)
        if (count($bottom_blocs) > 0) {
            $first_role = isset($blocs[0]) ? $blocs[0]['user_type'] : $bottom_blocs[0]['user_type'];
            $bottom_by_role = array();
            foreach ($bottom_blocs as $b) {
                if ($_SESSION['roles']['max_level'] < 90 && $b['conditional_display'] != null && $b['conditional_display'] != '' && $b['conditional_display'] != 'null' && !checkDisplay($b['conditional_display'])) {
                    continue;
                }
                $bottom_by_role[$b['user_type']][] = $b;
            }
            if (count($bottom_by_role) > 0) {
                echo '        <menubottom>';
                foreach ($bottom_by_role as $role_type => $role_blocs) {
                    echo '<section role="' . $role_type . '"' . ($role_type == $first_role ? ' activerole' : '') . '>';
                    foreach ($role_blocs as $b) {
                        echo '<bloc index="' . $b['id'] . '" role="' . $b['user_type'] . '" title="' . htmlspecialchars(strip_tags(labo_text($b['title'])), ENT_QUOTES, 'UTF-8') . '"' . labo_text_attr($b['title'], 'title') . '>' . labo_menu_bloc_content(labo_text($b['title']), (string) $b['icon'], '', labo_text_attr($b['title'])) . '</bloc>';
                    }
                    echo '</section>';
                }
                echo '</menubottom>' . "\n";
            }
        }
    }
    runPlugins('labo_menu_end.php');
?>            
    </menu>
    <editor>
    </editor>
</page>
<?php
    // super-admin (real roles, never "see as"): the delete button offers "delete as an entry error" (js/script.js)
    $labo_sa = false;
    foreach (isset($_SESSION['roles']) && is_array($_SESSION['roles']) ? $_SESSION['roles'] : array() as $k => $r) {
        if ($k !== 'max_level' && $r === 'sa') { $labo_sa = true; }
    }
    echo '<script>const laboSuperAdmin = ' . ($labo_sa ? 'true' : 'false') . ';</script>' . "\n";
    include __DIR__ . '/inc/labo_scripts.php';

    runPlugins('scripts.php');

    include __DIR__ . '/inc/labo_footer.php';
}