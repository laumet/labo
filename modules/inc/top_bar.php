<?php
// bar on top of LABO (included by modules/labo_page.php):
// logo (width of the menu) | plugin buttons | modules of the open page | see as | languages | log out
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
	<button type="button" id="bar_settings" aria-expanded="false" aria-controls="bar_settings_panel" title="<?php echo labo_t('bar.settings'); ?>" data-i18n-title="bar.settings"></button>
	<div id="bar_settings_panel">
		<div id="bar_see_as"></div>
<?php include __DIR__ . '/../../inc/lang_switcher.php'; ?>
		<a id="bar_exit" href="<?php echo labo_url('?page=deconnexion'); ?>" title="<?php echo labo_t('bar.logout'); ?>" data-i18n-title="bar.logout"><exit></exit><span class="bar_exit_text" data-i18n="bar.logout"><?php echo labo_t('bar.logout'); ?></span></a>
	</div>
</div>
