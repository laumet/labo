<?php
// MicrosoftConnection plugin, included at the top of the login panel (account/pages/connect.php)
// the button is shown only when the tenant is configured in the server variables
require_once __DIR__ . '/ms_functions.php';

$ms_error = isset($_SESSION[LABO_MS_SESSION_ERROR]) ? $_SESSION[LABO_MS_SESSION_ERROR] : null;
unset($_SESSION[LABO_MS_SESSION_ERROR]);

if (labo_ms_config() !== null) {
?>
<div class="ms_connection">
	<a class="ms_connection_button" href="<?php echo htmlspecialchars(labo_url('?microsoft_connection=start'), ENT_QUOTES, 'UTF-8'); ?>">
		<svg width="21" height="21" viewBox="0 0 21 21" aria-hidden="true"><rect x="1" y="1" width="9" height="9" fill="#f25022"/><rect x="11" y="1" width="9" height="9" fill="#7fba00"/><rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/></svg>
		<span data-i18n="ms_connection.button"><?php echo labo_ms_t('ms_connection.button'); ?></span>
	</a>
<?php if ($ms_error !== null) { ?>
	<p class="ms_connection_error" role="alert" data-i18n="<?php echo htmlspecialchars($ms_error, ENT_QUOTES, 'UTF-8'); ?>"><?php echo labo_ms_t($ms_error); ?></p>
<?php } ?>
	<p class="ms_connection_or" data-i18n="ms_connection.or"><?php echo labo_ms_t('ms_connection.or'); ?></p>
</div>
<style>
	.ms_connection {display: flex; flex-direction: column; align-items: stretch; gap: 0.75em; margin-bottom: 1em;}
	.ms_connection_button {display: flex; align-items: center; justify-content: center; gap: 12px; height: 41px; padding: 0 12px; border: 1px solid #8c8c8c; background: #fff; color: #5e5e5e; font-family: "Segoe UI", system-ui, sans-serif; font-weight: 600; font-size: 15px; text-decoration: none; cursor: pointer;}
	.ms_connection_button:hover {background: #f3f3f3;}
	.ms_connection_button:focus-visible {outline: 2px solid #0067b8; outline-offset: 2px;}
	.ms_connection_error {color: #b00020; margin: 0;}
	.ms_connection_or {display: flex; align-items: center; gap: 0.75em; margin: 0; color: #767676;}
	.ms_connection_or::before, .ms_connection_or::after {content: ""; flex: 1; border-top: 1px solid #d0d0d0;}
</style>
<?php
} else if ($ms_error !== null) {
	// sign-in tried while the configuration was removed: still explain why
?>
<p class="ms_connection_error" role="alert" style="color: #b00020;" data-i18n="<?php echo htmlspecialchars($ms_error, ENT_QUOTES, 'UTF-8'); ?>"><?php echo labo_ms_t($ms_error); ?></p>
<?php
}

// texts of the plugin for the language switcher (js/labo_basis.js reloads only the shared lang/xx.json files,
// and the plugin folder is closed to the web): all languages written in the page, added after each reload
$ms_js_texts = array();
foreach (LABO_LANGS as $ms_l) {
	$ms_js_texts[$ms_l] = labo_ms_texts($ms_l);
}
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
	const msTexts = <?php echo json_encode($ms_js_texts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
	if (typeof labLoadLang !== 'function') { return; }
	const labLoadLangShared = labLoadLang;
	labLoadLang = function (l) {
		return labLoadLangShared(l).then(function () {
			Object.assign(koTexts, msTexts.en || {}, msTexts[l] || {});
		});
	};
	Object.assign(koTexts, msTexts.en || {}, msTexts[labLang] || {});
});
</script>
