<?php
// bar on top of LABO (included by modules/labo_page.php):
// logo + plugin buttons | modules of the open page | see as | languages | log out
// modules and see as are filled by js/script.js labSetContent(), empty if the content has none
?>
<div id="labo_bar">
	<div id="bar_left">
		<img class="bar_logo" src="<?php echo labo_brand_url(labo_brand('logo')); ?>" alt="<?php echo labo_brand_html('name'); ?>" />
		<div id="bar_plugins">
<?php
// hook: buttons of the plugins (the logo gives them its place)
runPlugins('labo_menu_top.php');
?>
		</div>
	</div>
	<div id="bar_modules"></div>
	<div id="bar_see_as"></div>
<?php include __DIR__ . '/../../inc/lang_switcher.php'; ?>
	<a id="bar_exit" href="<?php echo labo_url('?page=deconnexion'); ?>" title="<?php echo labo_t('bar.logout'); ?>" data-i18n-title="bar.logout"><exit></exit></a>
</div>
