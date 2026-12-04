<?php
include __DIR__ . '/../../inc/head_basis_start.php';
?>
		<!-- phone: the width of the device, main.css "PHONE" below 700px -->
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title><?php echo labo_brand_html('name'); ?></title>
		
		<base href="<?php echo labo_url('modules/'); ?>">

		<link rel="stylesheet" href="../css/labo_basis.css?a=0">
		<link rel="stylesheet" href="css/main.css?a=32">
		<link rel="stylesheet" href="<?php echo labo_brand_url('colors_labo.css'); ?>">
		<?php echo labo_user_settings_css(); ?>
		<?php
		// assist services the user can use (buttons of js/field_opener.js), modules/inc/assist_functions.php
		require_once __DIR__ . '/assist_functions.php';
		$assist_services = labo_assist_available();
		if ($assist_services) {
			echo '<meta name="labo-assist" content="' . htmlspecialchars(implode(' ', $assist_services), ENT_QUOTES, 'UTF-8') . '">';
		}
		?>


		<script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js"></script>
		<script src="third_party/quill/quill-image-resize-module/quill-resize-module.min.js"></script>
		<script src="js/generator-display-editor.js?a=13"></script>
<?php
include __DIR__ . '/../../inc/head_basis_end.php';
?>