<?php
// bar on top of LABO (included by modules/labo_page.php):
// logo (width of the menu) | plugin buttons | modules of the open page | search | see as | date of the content | languages | log out
// search: only if a plugin offers one (modules/inc/search_functions.php, js/search.js); on a phone a magnifier
// modules and see as are filled by js/script.js labSetContent(), empty if the content has none
// phone (main.css, max-width 700px): favicon (back to the homepage) | plugins | modules | settings button,
// see as, languages and log out in the panel of the settings button (#bar_settings_panel, display: contents on a screen)
?>
<div id="labo_bar">
	<div id="bar_left">
		<img class="bar_logo" src="<?php echo labo_brand_url(labo_brand('logo')); ?>" alt="<?php echo labo_brand_html('name'); ?>" />
		<img class="bar_favicon" src="<?php echo labo_brand_url('icons/favicon.svg'); ?>" alt="<?php echo labo_brand_html('name'); ?>" />
	</div>
<?php
// hook: buttons of the plugins, before the modules of the page (no div if no plugin writes a button)
ob_start();
runPlugins('labo_menu_top.php');
$bar_plugins = trim(ob_get_clean());
if ($bar_plugins !== '') {
	echo '	<div id="bar_plugins">' . $bar_plugins . '</div>' . "\n";
}
?>
	<div id="bar_modules_box">
		<span class="bar_scroll bar_scroll_left" aria-hidden="true"></span>
		<div id="bar_modules"></div>
		<span class="bar_scroll bar_scroll_right" aria-hidden="true"></span>
	</div>
<?php
require_once __DIR__ . '/search_functions.php';
if (labo_search_available($db, realpath(__DIR__ . '/../..'))) {
?>
	<div id="bar_search">
		<button type="button" id="bar_search_open" aria-expanded="false" aria-controls="bar_search_input" title="<?php echo labo_t('search.open'); ?>" data-i18n-title="search.open"></button>
		<input type="search" id="bar_search_input" autocomplete="off" spellcheck="false" maxlength="<?php echo LABO_SEARCH_MAX_LENGTH; ?>" role="combobox" aria-expanded="false" aria-controls="bar_search_results"
			placeholder="<?php echo labo_t('search.placeholder'); ?>" data-i18n-placeholder="search.placeholder" aria-label="<?php echo labo_t('search.open'); ?>" />
		<div id="bar_search_results" role="listbox" hidden></div>
	</div>
<?php } ?>
	<button type="button" id="bar_settings" aria-expanded="false" aria-controls="bar_settings_panel" title="<?php echo labo_t('bar.settings'); ?>" data-i18n-title="bar.settings"></button>
	<div id="bar_settings_panel">
		<div id="bar_see_as"></div>
<?php
// date the content is shown at (js/view_date.js, inc/basis_functions.php labo_view_date): the date when it is not today
$bar_view_date = labo_view_date();
?>
		<div id="bar_view_date" data-date="<?php echo $bar_view_date; ?>" data-today="<?php echo date('Y-m-d'); ?>">
			<button type="button" class="view_date_button" aria-expanded="false" aria-controls="view_date_panel" title="<?php echo labo_t('view_date.button'); ?>" data-i18n-title="view_date.button">
				<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M3.5 10h17M8 3v4M16 3v4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="15" r="1.6" fill="currentColor"/></svg>
				<span class="view_date_label"></span>
			</button>
			<div class="view_date_panel" id="view_date_panel" hidden>
				<label><span data-i18n="view_date.label"><?php echo labo_t('view_date.label'); ?></span> <input type="date" class="view_date_input" value="<?php echo $bar_view_date; ?>" min="1900-01-01" max="2199-12-31"></label>
				<div class="view_date_steps">
					<button type="button" class="view_date_step" data-step="-1" data-i18n="view_date.last_semester"><?php echo labo_t('view_date.last_semester'); ?></button>
					<button type="button" class="view_date_step" data-step="1" data-i18n="view_date.next_semester"><?php echo labo_t('view_date.next_semester'); ?></button>
				</div>
				<button type="button" class="view_date_today" data-i18n="view_date.today"><?php echo labo_t('view_date.today'); ?></button>
				<p class="view_date_help" data-i18n="view_date.help"><?php echo labo_t('view_date.help'); ?></p>
			</div>
		</div>
<?php include __DIR__ . '/../../inc/lang_switcher.php'; ?>
		<a id="bar_exit" href="<?php echo labo_url('?page=deconnexion'); ?>" title="<?php echo labo_t('bar.logout'); ?>" data-i18n-title="bar.logout"><exit></exit><span class="bar_exit_text" data-i18n="bar.logout"><?php echo labo_t('bar.logout'); ?></span></a>
	</div>
</div>
