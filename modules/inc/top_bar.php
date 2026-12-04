<?php
// bar on top of LABO (included by modules/labo_page.php):
// logo (width of the menu) | plugin buttons | modules of the open page | see as | languages | log out
// modules and see as are filled by js/script.js labSetContent(), empty if the content has none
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
	<div id="bar_see_as"></div>
<?php include __DIR__ . '/../../inc/lang_switcher.php'; ?>
	<a id="bar_exit" href="<?php echo labo_url('?page=deconnexion'); ?>" title="<?php echo labo_t('bar.logout'); ?>" data-i18n-title="bar.logout"><exit></exit></a>
</div>
