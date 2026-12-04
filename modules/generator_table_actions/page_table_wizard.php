<?php
// module without table (file_include = table_wizard): the table wizard, a creation tool of LABO, super-admins only
// included by defineContent (modules/inc/constructor_swap_functions.php)
// steps and checks in the page: modules/js/table_wizard.js; plan and creation: modules/inc/table_wizard.php
require_once __DIR__ . '/../inc/page_modules.php';
require_once __DIR__ . '/../inc/table_wizard_functions.php';

// real role of the logged-in user (never "see as")
if (!in_array('sa', labo_session_user_roles(), true)) {
	exit('ko-not_authorised (table wizard)');
}
if (empty($_SESSION['wizard_token'])) {
	$_SESSION['wizard_token'] = bin2hex(random_bytes(32));
}
$wz_ctx = labo_wizard_context($db);
$h = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
// text of the interface, changed by the language switcher (data-i18n, js/labo_basis.js)
$t = function ($key, $tag = 'span', $attributes = '') use ($h) {
	return '<' . $tag . ' data-i18n="' . $h($key) . '"' . $attributes . '>' . labo_t($key) . '</' . $tag . '>';
};
// one input per language (plain text when the same everywhere, js/table_wizard.js labWizardLangValue)
$langs = function ($class) use ($h) {
	$html = '<span class="wizard_langs ' . $h($class) . '">';
	foreach (LABO_LANGS as $lang) {
		$html .= '<input type="text" lang="' . $h($lang) . '" placeholder="' . $h(strtoupper($lang)) . '" title="' . $h(strtoupper($lang)) . '" maxlength="255">';
	}
	return $html . '</span>';
};

// what the script needs: tables and their columns (links), roles, pages, mode
$wz_client = array(
	'page_mode' => $wz_ctx['page_mode'],
	'types' => array_keys(LABO_WIZARD_FIELDS),
	'base_columns' => labo_wizard_base_columns($wz_ctx),
	'model_table' => LABO_WIZARD_MODEL_TABLE,
	'enc_types' => array_keys(LABO_WIZARD_ENC_FIELDS),
	'enc_key' => $wz_ctx['enc_key'],
	'tables' => $wz_ctx['tables']
);
?>
<div id="labo_table_wizard" data-token="<?php echo $h($_SESSION['wizard_token']); ?>">
	<script type="application/json" class="wizard_context"><?php echo str_replace('</', '<\/', json_encode($wz_client, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></script>
	<ol class="wizard_steps">
		<li data-step="1" class="active"><?php echo $t('wizard.step.table'); ?></li>
		<li data-step="2"><?php echo $t('wizard.step.columns'); ?></li>
		<li data-step="3"><?php echo $t('wizard.step.module'); ?></li>
		<li data-step="4"><?php echo $t('wizard.step.check'); ?></li>
	</ol>

	<div class="wizard_step" data-step="1">
		<?php echo $t('wizard.table.help', 'p', ' class="wizard_help"'); ?>
		<label class="wizard_field"><?php echo $t('wizard.table.name'); ?>
			<input type="text" class="wizard_table" maxlength="63" autocomplete="off" spellcheck="false" placeholder="students"></label>
		<?php echo $t('wizard.table.rules', 'p', ' class="wizard_hint"'); ?>
		<p class="wizard_status" role="alert"></p>
	</div>

	<div class="wizard_step" data-step="2" hidden>
		<?php echo $t('wizard.columns.help', 'p', ' class="wizard_help"'); ?>
		<p class="wizard_hint"><?php echo $t('wizard.columns.base'); ?> <code><?php echo $h(implode(', ', labo_wizard_base_columns($wz_ctx))); ?></code></p>
		<div class="wizard_columns"></div>
		<?php echo $t('wizard.columns.enc_no_key', 'p', ' class="wizard_hint wizard_enc_warning" role="alert" hidden'); ?>
		<button type="button" class="wizard_add_column"><?php echo $t('wizard.columns.add'); ?></button>
		<p class="wizard_status" role="alert"></p>
	</div>

	<div class="wizard_step" data-step="3" hidden>
		<label class="wizard_check"><input type="checkbox" class="wizard_module_create" checked> <?php echo $t('wizard.module.create'); ?></label>
		<div class="wizard_module">
			<label class="wizard_field"><?php echo $t('wizard.module.title'); ?> <?php echo $langs('wizard_module_title'); ?></label>
			<label class="wizard_field"><?php echo $t('wizard.module.form'); ?>
				<select class="wizard_module_form">
					<option value="table" data-i18n="wizard.module.form_table"><?php echo labo_t('wizard.module.form_table'); ?></option>
					<option value="row" data-i18n="wizard.module.form_row"><?php echo labo_t('wizard.module.form_row'); ?></option>
					<option value="column" data-i18n="wizard.module.form_column"><?php echo labo_t('wizard.module.form_column'); ?></option>
				</select></label>
			<div class="wizard_field"><?php echo $t('wizard.module.rights'); ?>
				<label class="wizard_check"><input type="checkbox" class="wizard_module_edit" checked> <?php echo $t('wizard.module.can_edit'); ?></label>
				<label class="wizard_check"><input type="checkbox" class="wizard_module_add" checked> <?php echo $t('wizard.module.can_add'); ?></label>
				<label class="wizard_check"><input type="checkbox" class="wizard_module_filter" checked> <?php echo $t('wizard.module.can_filter'); ?></label>
				<label class="wizard_check"><?php echo $t('wizard.module.can_delete'); ?>
					<select class="wizard_module_delete">
						<option value="0" data-i18n="wizard.module.delete_no"><?php echo labo_t('wizard.module.delete_no'); ?></option>
						<option value="2" data-i18n="wizard.module.delete_logical" selected><?php echo labo_t('wizard.module.delete_logical'); ?></option>
						<option value="1" data-i18n="wizard.module.delete_yes"><?php echo labo_t('wizard.module.delete_yes'); ?></option>
					</select></label>
			</div>
<?php if ($wz_ctx['page_mode']) { ?>
			<label class="wizard_field"><?php echo $t('wizard.module.page'); ?>
				<select class="wizard_module_page">
					<option value="new" data-i18n="wizard.module.page_new"><?php echo labo_t('wizard.module.page_new'); ?></option>
<?php foreach ($wz_ctx['pages'] as $page_id => $page_title) { ?>
					<option value="<?php echo (int) $page_id; ?>"<?php echo labo_text_attr($page_title); ?>><?php echo $h(labo_text($page_title)); ?></option>
<?php } ?>
				</select></label>
			<label class="wizard_field wizard_new_page"><?php echo $t('wizard.module.page_title'); ?> <?php echo $langs('wizard_page_title'); ?></label>
			<div class="wizard_field"><?php echo $t('wizard.module.roles'); ?>
<?php foreach ($wz_ctx['roles'] as $role_id => $role) { ?>
				<label class="wizard_check"><input type="checkbox" class="wizard_module_role" value="<?php echo (int) $role_id; ?>"<?php echo $role['short'] === 'sa' ? ' checked' : ''; ?>> <?php echo $h($role['name'] . ' (' . $role['short'] . ')'); ?></label>
<?php } ?>
			</div>
<?php } else { ?>
			<label class="wizard_field"><?php echo $t('wizard.module.role'); ?>
				<select class="wizard_module_user_type">
<?php foreach ($wz_ctx['roles'] as $role) { ?>
					<option value="<?php echo $h($role['short']); ?>"<?php echo $role['short'] === 'sa' ? ' selected' : ''; ?>><?php echo $h($role['name'] . ' (' . $role['short'] . ')'); ?></option>
<?php } ?>
				</select></label>
			<label class="wizard_field"><?php echo $t('wizard.module.section'); ?>
				<input type="number" class="wizard_module_section" min="1" max="998" value="10"></label>
<?php } ?>
		</div>
	</div>

	<div class="wizard_step" data-step="4" hidden>
		<div class="wizard_errors" role="alert"></div>
		<div class="wizard_summary"></div>
		<details class="wizard_details"><summary><?php echo $t('wizard.check.sql'); ?></summary><pre class="wizard_sql"></pre></details>
		<details class="wizard_details"><summary><?php echo $t('wizard.check.display'); ?></summary><pre class="wizard_display"></pre></details>
		<button type="button" class="wizard_create"><?php echo $t('wizard.check.create'); ?></button>
		<div class="wizard_result"></div>
	</div>

	<div class="wizard_nav">
		<button type="button" class="wizard_prev" hidden><?php echo $t('wizard.prev'); ?></button>
		<button type="button" class="wizard_next"><?php echo $t('wizard.next'); ?></button>
	</div>
</div>
<script type="text/labo-generator">labTableWizardSetup();</script>
